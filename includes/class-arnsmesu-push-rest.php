<?php
/**
 * Push Notifications (VDX-F-056): the REST routes (namespace arnsmesu/v1;
 * ARN Smart Vendix answers the same routes while it runs the push notifications).
 *
 *   POST /push/subscriptions          anyone: a subscription, or the same endpoint again
 *        { endpoint, keys: { p256dh, auth }, encoding, lang }
 *        201 { ok: true } new, 200 { ok: true } updated; 400 invalid, 413 too large,
 *        429 too many new subscriptions, 503 not set up
 *   POST /push/subscriptions/delete   the subscription's browser: { endpoint, auth } → 200 | 404
 *   POST /push/subscriptions/sync     the subscription's browser: { endpoint, auth, lang,
 *        old_endpoint, old_auth, keys } → 200 | 404 (subscribe again)
 *   POST /push/click                  anyone: { m, k } → 204 | 400
 *   POST /push/test                   manage_options (REST nonce): a test notification
 *        to the current user's subscriptions → 201 { ok: true, id } | 404 none
 *
 * The visitor routes take no nonce: the subscribe box is on cached pages, where
 * a printed nonce is older than its life. What protects them: a body limit, the
 * endpoint check of ARNSMESU_Push_Sender (known push services only), a P-256
 * point and a 16-byte auth secret, and a site-wide limit of new subscriptions
 * per minute counted from the table (no option, no transient). Deleting and
 * syncing need the subscription's auth secret, which only its browser knows.
 * A signed-in user is tied to the subscription only when the request carries
 * a valid REST nonce. No network address and no browser string is kept.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Rest {

	/** Largest request body, in bytes. */
	const MAX_BODY = 4096;

	/** New subscriptions a minute, site-wide (arnsmesu_push_rate_limit). */
	const RATE_LIMIT = 120;

	/** A sync writes seen_gmt at most this often. */
	const SEEN_EVERY = DAY_IN_SECONDS;

	/**
	 * rest_api_init.
	 *
	 * @return void
	 */
	public static function register_routes() {
		$routes = array(
			'/push/subscriptions'        => 'subscribe',
			'/push/subscriptions/delete' => 'unsubscribe',
			'/push/subscriptions/sync'   => 'sync',
			'/push/click'                => 'click',
		);
		foreach ( $routes as $route => $callback ) {
			register_rest_route(
				ARNSMESU_Push::REST_NAMESPACE,
				$route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, $callback ),
					// Public on purpose (see the file comment); the callbacks do the checks.
					'permission_callback' => '__return_true',
				)
			);
		}
		register_rest_route(
			ARNSMESU_Push::REST_NAMESPACE,
			'/push/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'test' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
	}

	/**
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( ARNSMESU_Push::CAP );
	}

	/* Routes ------------------------------------------------------------------ */

	/**
	 * POST /push/subscriptions.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function subscribe( WP_REST_Request $request ) {
		global $wpdb;
		$check = self::precheck( $request );
		if ( $check ) {
			return $check;
		}
		$params = self::params( $request );
		$input  = self::subscription_input( $params );
		if ( is_string( $input ) ) {
			return self::answer( 400, $input );
		}
		$table    = ARNSMESU_Push_Schema::subscriptions_table();
		$existing = self::find( $input['endpoint'] );
		if ( $existing ) {
			// The same endpoint again (a browser that subscribed twice): only its own browser may change it.
			if ( ! hash_equals( (string) $existing['auth'], $input['auth'] ) ) {
				return self::answer( 400, 'auth' );
			}
			$fields = array(
				'p256dh'   => $input['p256dh'],
				'lang'     => $input['lang'],
				'seen_gmt' => gmdate( 'Y-m-d H:i:s' ),
			);
			if ( get_current_user_id() ) {
				$fields['user_id'] = get_current_user_id();
			}
			$wpdb->update( $table, $fields, array( 'id' => (int) $existing['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			return self::answer( 200 );
		}
		if ( ! self::rate_ok() ) {
			return self::answer( 429, 'rate' );
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table.
		$stored = $wpdb->insert(
			$table,
			array(
				'endpoint'      => $input['endpoint'],
				'endpoint_hash' => hash( 'sha256', $input['endpoint'] ),
				'p256dh'        => $input['p256dh'],
				'auth'          => $input['auth'],
				'provider'      => 'webpush',
				'lang'          => $input['lang'],
				'browser'       => self::browser( $input['endpoint'] ),
				'device'        => self::device(),
				'user_id'       => get_current_user_id(),
				'fail_count'    => 0,
				'created_gmt'   => $now,
				'seen_gmt'      => $now,
			)
		);
		if ( ! $stored ) {
			return self::answer( 500, 'error' );
		}
		$id = (int) $wpdb->insert_id;
		ARNSMESU_Push_Queue::plan_cleanup();
		/**
		 * A browser subscribed to push notifications.
		 *
		 * @param int $id Subscription ID.
		 */
		do_action( 'arnsmesu_push_subscribed', $id );
		return self::answer( 201 );
	}

	/**
	 * POST /push/subscriptions/delete.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function unsubscribe( WP_REST_Request $request ) {
		$check = self::precheck( $request );
		if ( $check ) {
			return $check;
		}
		$params = self::params( $request );
		$row    = self::owned( isset( $params['endpoint'] ) ? $params['endpoint'] : '', isset( $params['auth'] ) ? $params['auth'] : '' );
		if ( ! $row ) {
			return self::answer( 404, 'not_found' );
		}
		ARNSMESU_Push_Schema::delete_subscriptions( array( (int) $row['id'] ) );
		/**
		 * A browser left push notifications.
		 *
		 * @param int $id Subscription ID (deleted).
		 */
		do_action( 'arnsmesu_push_unsubscribed', (int) $row['id'] );
		return self::answer( 200 );
	}

	/**
	 * POST /push/subscriptions/sync: the browser is still subscribed (seen_gmt),
	 * its endpoint changed (old_endpoint and old_auth, with the new keys), or
	 * its language changed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function sync( WP_REST_Request $request ) {
		global $wpdb;
		$check = self::precheck( $request );
		if ( $check ) {
			return $check;
		}
		$params = self::params( $request );
		$table  = ARNSMESU_Push_Schema::subscriptions_table();
		if ( isset( $params['old_endpoint'] ) ) {
			$row = self::owned( $params['old_endpoint'], isset( $params['old_auth'] ) ? $params['old_auth'] : '' );
			if ( ! $row ) {
				return self::answer( 404, 'not_found' );
			}
			$input = self::subscription_input( $params );
			if ( is_string( $input ) ) {
				return self::answer( 400, $input );
			}
			$taken = self::find( $input['endpoint'] );
			if ( $taken && (int) $taken['id'] !== (int) $row['id'] ) {
				// The new endpoint is subscribed already: the old row goes.
				ARNSMESU_Push_Schema::delete_subscriptions( array( (int) $row['id'] ) );
				return self::answer( 200 );
			}
			$fields = array(
				'endpoint'      => $input['endpoint'],
				'endpoint_hash' => hash( 'sha256', $input['endpoint'] ),
				'p256dh'        => $input['p256dh'],
				'auth'          => $input['auth'],
				'browser'       => self::browser( $input['endpoint'] ),
				'fail_count'    => 0,
				'seen_gmt'      => gmdate( 'Y-m-d H:i:s' ),
			);
			// The service worker sends no language: the subscription keeps its own.
			if ( isset( $params['lang'] ) ) {
				$fields['lang'] = $input['lang'];
			}
			$wpdb->update( $table, $fields, array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			return self::answer( 200 );
		}

		$row = self::owned( isset( $params['endpoint'] ) ? $params['endpoint'] : '', isset( $params['auth'] ) ? $params['auth'] : '' );
		if ( ! $row ) {
			return self::answer( 404, 'not_found' );
		}
		$lang = self::language( $params );
		if ( '' === $lang ) {
			return self::answer( 400, 'lang' );
		}
		$fields = array();
		if ( isset( $params['lang'] ) ) {
			$fields['lang'] = $lang;
		}
		if ( strtotime( $row['seen_gmt'] . ' UTC' ) < time() - self::SEEN_EVERY ) {
			$fields['seen_gmt'] = gmdate( 'Y-m-d H:i:s' );
		}
		if ( $fields ) {
			$wpdb->update( $table, $fields, array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		}
		return self::answer( 200 );
	}

	/**
	 * POST /push/click: one click of a notification (no subscriber is named).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function click( WP_REST_Request $request ) {
		global $wpdb;
		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY ) {
			return self::answer( 413, 'too_large' );
		}
		$params = self::params( $request );
		$id     = isset( $params['m'] ) && is_numeric( $params['m'] ) ? (int) $params['m'] : 0;
		$key    = isset( $params['k'] ) && is_string( $params['k'] ) ? $params['k'] : '';
		if ( $id <= 0 || ! ARNSMESU_Push_Schema::ready() || ! hash_equals( ARNSMESU_Push_Queue::click_key( $id ), $key ) ) {
			return self::answer( 400, 'invalid' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; one atomic counter.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET clicks = clicks + 1 WHERE id = %d AND clicks < accepted', ARNSMESU_Push_Schema::messages_table(), $id ) );
		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /push/test: a test notification to the current user's subscriptions.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function test( WP_REST_Request $request ) {
		global $wpdb;
		if ( ! ARNSMESU_Push_Schema::ready() ) {
			return self::answer( 503, 'unavailable' );
		}
		$user_id = get_current_user_id();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d', ARNSMESU_Push_Schema::subscriptions_table(), $user_id ) );
		if ( ! $count ) {
			return self::answer( 404, 'no_subscription' );
		}
		$params = self::params( $request );
		$id     = ARNSMESU_Push_Queue::enqueue(
			array(
				'kind'       => 'test',
				'title'      => isset( $params['title'] ) && is_string( $params['title'] ) && '' !== trim( $params['title'] ) ? $params['title'] : __( 'Test notification', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %s: site name */
				'body'       => isset( $params['body'] ) && is_string( $params['body'] ) && '' !== trim( $params['body'] ) ? $params['body'] : sprintf( __( 'Notifications from %s work in this browser.', 'arn-smart-site-utilities-for-elementor' ), get_bloginfo( 'name' ) ),
				'url'        => home_url( '/' ),
				'audience'   => array( 'user_ids' => array( $user_id ) ),
				'created_by' => $user_id,
			)
		);
		if ( is_wp_error( $id ) ) {
			return self::answer( 500, $id->get_error_code() );
		}
		$response = self::answer( 201 );
		$response->set_data(
			array(
				'ok' => true,
				'id' => $id,
			)
		);
		return $response;
	}

	/* Input ------------------------------------------------------------------- */

	/**
	 * The answer to a request that is too large or comes before the tables.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|null
	 */
	private static function precheck( WP_REST_Request $request ) {
		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY ) {
			return self::answer( 413, 'too_large' );
		}
		if ( ! ARNSMESU_Push::ready() || ! ARNSMESU_Push_Schema::ready() ) {
			return self::answer( 503, 'unavailable' );
		}
		return null;
	}

	/**
	 * The body's fields (JSON, else form fields).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function params( WP_REST_Request $request ) {
		$json = $request->get_json_params();
		return is_array( $json ) ? $json : $request->get_body_params();
	}

	/**
	 * The checked fields of a subscription: endpoint, keys and language.
	 *
	 * @param array $params Body fields.
	 * @return array|string The fields, or the code of what is wrong.
	 */
	private static function subscription_input( array $params ) {
		$endpoint = isset( $params['endpoint'] ) && is_string( $params['endpoint'] ) ? $params['endpoint'] : '';
		if ( ! ARNSMESU_Push_Sender::endpoint_allowed( $endpoint ) ) {
			return 'endpoint';
		}
		if ( isset( $params['encoding'] ) && 'aes128gcm' !== $params['encoding'] ) {
			return 'encoding';
		}
		$keys   = isset( $params['keys'] ) && is_array( $params['keys'] ) ? $params['keys'] : array();
		$p256dh = isset( $keys['p256dh'] ) && is_string( $keys['p256dh'] ) ? ARNSMESU_Push_Crypto::b64u_decode( $keys['p256dh'] ) : false;
		$auth   = isset( $keys['auth'] ) && is_string( $keys['auth'] ) ? ARNSMESU_Push_Crypto::b64u_decode( $keys['auth'] ) : false;
		if ( false === $p256dh || 65 !== strlen( $p256dh ) || ! ARNSMESU_Push_Crypto::valid_public_point( $p256dh ) ) {
			return 'p256dh';
		}
		if ( false === $auth || 16 !== strlen( $auth ) ) {
			return 'auth';
		}
		$lang = self::language( $params );
		if ( '' === $lang ) {
			return 'lang';
		}
		return array(
			'endpoint' => $endpoint,
			'p256dh'   => ARNSMESU_Push_Crypto::b64u_encode( $p256dh ),
			'auth'     => ARNSMESU_Push_Crypto::b64u_encode( $auth ),
			'lang'     => $lang,
		);
	}

	/**
	 * The language of a body; the language of the page when none is sent.
	 *
	 * @param array $params Body fields.
	 * @return string '' when it is not a language code.
	 */
	private static function language( array $params ) {
		$lang = isset( $params['lang'] ) && is_string( $params['lang'] ) && '' !== $params['lang'] ? $params['lang'] : self::site_language();
		if ( strlen( $lang ) > 20 || 1 !== preg_match( '/^[A-Za-z]{2,3}(?:[_-][A-Za-z0-9]{2,8}){0,2}$/', $lang ) ) {
			return '';
		}
		// A multilingual site keeps language codes (en, not en_US), as its plugin names its languages.
		if ( class_exists( 'ARNSMESU_Multilingual' ) && ARNSMESU_Multilingual::active() && '' !== ARNSMESU_Multilingual::normalize( $lang ) ) {
			$lang = ARNSMESU_Multilingual::normalize( $lang );
		}
		return $lang;
	}

	/* Rows -------------------------------------------------------------------- */

	/**
	 * The subscription of an endpoint.
	 *
	 * @param string $endpoint Endpoint address.
	 * @return array|null
	 */
	private static function find( $endpoint ) {
		global $wpdb;
		if ( ! is_string( $endpoint ) || '' === $endpoint ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, auth, seen_gmt FROM %i WHERE endpoint_hash = %s', ARNSMESU_Push_Schema::subscriptions_table(), hash( 'sha256', $endpoint ) ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * The subscription of an endpoint when the auth secret proves the browser.
	 *
	 * @param mixed $endpoint Endpoint address.
	 * @param mixed $auth     base64url auth secret.
	 * @return array|null
	 */
	private static function owned( $endpoint, $auth ) {
		$row = is_string( $endpoint ) ? self::find( $endpoint ) : null;
		if ( ! $row || ! is_string( $auth ) || '' === $auth ) {
			return null;
		}
		$decoded = ARNSMESU_Push_Crypto::b64u_decode( $auth );
		return false !== $decoded && hash_equals( (string) $row['auth'], ARNSMESU_Push_Crypto::b64u_encode( $decoded ) ) ? $row : null;
	}

	/**
	 * Fewer new subscriptions than the limit in the last minute.
	 *
	 * @return bool
	 */
	private static function rate_ok() {
		global $wpdb;
		/**
		 * New push subscriptions the site takes a minute.
		 *
		 * @param int $limit Subscriptions.
		 */
		$limit = (int) apply_filters( 'arnsmesu_push_rate_limit', self::RATE_LIMIT );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; the created_gmt index.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_gmt >= %s', ARNSMESU_Push_Schema::subscriptions_table(), gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS ) ) );
		return $count < $limit;
	}

	/**
	 * The language of the page the reader subscribed on: the multilingual
	 * plugin's (ARNSMESU_Multilingual, Polylang first), else the site's locale.
	 *
	 * @return string
	 */
	private static function site_language() {
		$lang = class_exists( 'ARNSMESU_Multilingual' ) ? ARNSMESU_Multilingual::current_language() : '';
		return '' !== $lang ? $lang : get_locale();
	}

	/**
	 * The rough browser class: the browser string of the request (read, never
	 * kept), else the push service.
	 *
	 * @param string $endpoint Endpoint address.
	 * @return string
	 */
	private static function browser( $endpoint ) {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$tests = array(
			'edge'    => '/\bEdg(?:e|A|iOS)?\//',
			'firefox' => '/\b(?:Firefox|FxiOS)\//',
			'chrome'  => '/\b(?:Chrome|CriOS)\//',
			'safari'  => '/\bVersion\/[\d.]+.*Safari\//',
		);
		foreach ( $tests as $browser => $pattern ) {
			if ( 1 === preg_match( $pattern, $agent ) ) {
				return $browser;
			}
		}
		return ARNSMESU_Push_Sender::browser_of_endpoint( $endpoint );
	}

	/**
	 * The device class of the request's browser string: mobile or desktop.
	 *
	 * @return string
	 */
	private static function device() {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return 1 === preg_match( '/Mobi|Android|iPhone|iPad|iPod/i', $agent ) ? 'mobile' : 'desktop';
	}

	/**
	 * A JSON answer: { ok } with the code of what went wrong.
	 *
	 * @param int    $status HTTP status.
	 * @param string $code   Error code.
	 * @return WP_REST_Response
	 */
	private static function answer( $status, $code = '' ) {
		$body = array( 'ok' => $status < 300 );
		if ( '' !== $code ) {
			$body['code'] = $code;
		}
		$response = new WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
