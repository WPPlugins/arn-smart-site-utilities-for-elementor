<?php
/**
 * Gate: the scanner page (bilet-e/ONERI.md K9, K10, K44).
 *
 * A front-end document of its own at /ticket-gate/ (a rewrite rule; without pretty permalinks
 * /?arnsmesu_gate=page): no theme, noindex, never cached, for logged-in users with
 * arnvx_scan_tickets only (others go to the login form and come back). Its stylesheet and scripts
 * load on this page only. One screen for a phone: start the door's session (date), scan, the last
 * 20 results; a second device is asked whether to take the door over.
 *
 * The camera needs a secure context (HTTPS, or localhost): the page says so. The script reads QR
 * codes with the browser's BarcodeDetector where there is one, otherwise with jsQR (Apache-2.0,
 * assets/js/vendor/jsqr) in a Web Worker (gate-decoder.js). Without a camera: the typed code, or a
 * USB or Bluetooth reader that types the QR text and Enter into the same field. Online only.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Scanner {

	/** The address of the page. */
	const SLUG = 'ticket-gate';

	/** Query variable of the page. */
	const QUERY_VAR = 'arnsmesu_gate';

	/** Days ahead the start form offers dates. */
	const DAYS_AHEAD = 14;

	/** Handle of the page's stylesheet and script. */
	const HANDLE = 'arnsmesu-gate-scanner';

	/**
	 * Hooks of the page (ARNSMESU_Gate::boot()).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ), 20 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
	}

	/**
	 * init: the rewrite rule; written once for a manager when it is missing from the stored rules.
	 *
	 * @return void
	 */
	public static function rewrite() {
		add_rewrite_rule( '^' . self::SLUG . '/?$', 'index.php?' . self::QUERY_VAR . '=page', 'top' );
		if ( is_admin() && current_user_can( 'manage_options' ) && ! self::rules_present() ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * query_vars: the page's variable.
	 *
	 * @param array $vars Public query variables.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * The address of the scanner page.
	 *
	 * @return string
	 */
	public static function url() {
		return '' !== (string) get_option( 'permalink_structure' ) ? home_url( '/' . self::SLUG . '/' ) : add_query_arg( self::QUERY_VAR, 'page', home_url( '/' ) );
	}

	/**
	 * template_redirect: the page.
	 *
	 * @return void
	 */
	public static function maybe_render() {
		if ( 'page' !== (string) get_query_var( self::QUERY_VAR ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		$state = 'ready';
		if ( ! ARNSMESU_Gate_Roles::can_scan() ) {
			$state = 'denied';
			status_header( 403 );
		} elseif ( ! ARNSMESU_Gate_Schema::ready() || ! ARNSMESU_Events_Schema::ready() ) {
			$state = 'not_ready';
		}
		// The page is a document of its own: its template prints the registered files.
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/gate-scanner.css', array(), ARNSMESU_VERSION );
		wp_register_script( self::HANDLE, ARNSMESU_URL . 'assets/js/gate-scanner.js', array(), ARNSMESU_VERSION, true );
		$arnsmesu_gate = array(
			'state'  => $state,
			'config' => 'ready' === $state ? self::config() : array(),
			'assets' => self::assets(),
		);
		include dirname( __DIR__, 2 ) . '/templates/gate/scanner.php';
		exit;
	}

	/**
	 * The files the page's script loads itself (its decoding worker), with their version.
	 *
	 * @return string[] worker, decoder => address.
	 */
	public static function assets() {
		$files = array(
			'worker'  => 'js/gate-decoder.js',
			'decoder' => 'js/vendor/jsqr/jsQR.js',
		);
		$urls  = array();
		foreach ( $files as $key => $file ) {
			$urls[ $key ] = add_query_arg( 'ver', ARNSMESU_VERSION, ARNSMESU_URL . 'assets/' . $file );
		}
		return $urls;
	}

	/**
	 * What the page's script gets.
	 *
	 * @return array
	 */
	private static function config() {
		return array(
			'rest'   => esc_url_raw( rest_url( ARNSMESU_Gate_Rest::REST_NAMESPACE . '/gate/' ) ),
			'nonce'  => wp_create_nonce( 'wp_rest' ),
			'undo'   => ARNSMESU_Events::can_manage(),
			'secure' => is_ssl() || in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ),
			'dates'  => self::dates(),
			'text'   => self::texts(),
		);
	}

	/**
	 * The dates a session can be started for: not cancelled, not ended more than 12 hours ago,
	 * starting within DAYS_AHEAD days.
	 *
	 * @return array[] id, event, label.
	 */
	private static function dates() {
		global $wpdb;
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status <> %s AND end_utc > %s AND start_utc < %s ORDER BY start_utc ASC, id ASC LIMIT 50', ARNSMESU_Events_Schema::table( 'occurrences' ), 'cancelled', gmdate( 'Y-m-d H:i:s', time() - ARNSMESU_Gate_Sessions::EXPIRE_HOURS * HOUR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', time() + self::DAYS_AHEAD * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$dates = array();
		foreach ( $rows as $row ) {
			$dates[] = array(
				'id'    => (int) $row['id'],
				'event' => wp_strip_all_tags( get_the_title( (int) $row['event_id'] ) ),
				'label' => ARNSMESU_Events_Occurrences::label( $row ),
			);
		}
		return $dates;
	}

	/**
	 * The words of the page's script (results and messages; the page itself prints its labels).
	 *
	 * @return array
	 */
	private static function texts() {
		return array(
			'results'      => array(
				'ok'              => array( __( 'Valid', 'arn-smart-site-utilities-for-elementor' ), __( 'Let them in.', 'arn-smart-site-utilities-for-elementor' ) ),
				'used'            => array( __( 'Already used', 'arn-smart-site-utilities-for-elementor' ), __( 'This ticket was scanned before.', 'arn-smart-site-utilities-for-elementor' ) ),
				'cancelled'       => array( __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ), __( 'This ticket was cancelled.', 'arn-smart-site-utilities-for-elementor' ) ),
				'event_cancelled' => array( __( 'Date cancelled', 'arn-smart-site-utilities-for-elementor' ), __( 'This date of the event is cancelled.', 'arn-smart-site-utilities-for-elementor' ) ),
				'replaced'        => array( __( 'Replaced', 'arn-smart-site-utilities-for-elementor' ), __( 'This ticket was reissued. Ask for the newest ticket e-mail.', 'arn-smart-site-utilities-for-elementor' ) ),
				'wrong_event'     => array( __( 'Other event', 'arn-smart-site-utilities-for-elementor' ), __( 'This ticket is for another event or date.', 'arn-smart-site-utilities-for-elementor' ) ),
				'too_early'       => array( __( 'Too early', 'arn-smart-site-utilities-for-elementor' ), __( 'The door is not open for this date yet.', 'arn-smart-site-utilities-for-elementor' ) ),
				'unknown'         => array( __( 'Not valid', 'arn-smart-site-utilities-for-elementor' ), __( 'This is not a ticket of this site.', 'arn-smart-site-utilities-for-elementor' ) ),
				'pending'         => array( __( 'Checking', 'arn-smart-site-utilities-for-elementor' ), __( 'This scan is still being checked.', 'arn-smart-site-utilities-for-elementor' ) ),
			),
			'used_at'      => /* translators: 1: time, 2: device name. */ __( 'Scanned at %1$s on %2$s.', 'arn-smart-site-utilities-for-elementor' ),
			'party'        => /* translators: 1: tickets of the order already in, 2: tickets of the order. */ __( '%1$d of %2$d of this order are in.', 'arn-smart-site-utilities-for-elementor' ),
			'busy'         => /* translators: 1: device name, 2: staff member, 3: time of the last contact. */ __( 'Open on "%1$s" (%2$s), last contact at %3$s.', 'arn-smart-site-utilities-for-elementor' ),
			'online'       => __( 'Online', 'arn-smart-site-utilities-for-elementor' ),
			'offline'      => __( 'No connection', 'arn-smart-site-utilities-for-elementor' ),
			'no_network'   => __( 'No connection. Scans need the internet; try again in a moment.', 'arn-smart-site-utilities-for-elementor' ),
			'no_camera'    => __( 'The camera is not available. Allow the camera for this site, or type the code below.', 'arn-smart-site-utilities-for-elementor' ),
			'insecure'     => __( 'The camera needs a secure (HTTPS) address. Type the code below or use a USB reader.', 'arn-smart-site-utilities-for-elementor' ),
			'camera_on'    => __( 'Point the camera at the QR code of the ticket.', 'arn-smart-site-utilities-for-elementor' ),
			'camera_off'   => __( 'Camera off', 'arn-smart-site-utilities-for-elementor' ),
			'session_gone' => __( 'This session has ended. Start a new one.', 'arn-smart-site-utilities-for-elementor' ),
			'error'        => __( 'Something went wrong. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
			'reload'       => __( 'The page was open too long. It reloads now.', 'arn-smart-site-utilities-for-elementor' ),
			'choose_date'  => __( 'Choose the date you are scanning.', 'arn-smart-site-utilities-for-elementor' ),
			'undone'       => __( 'Check-in taken back.', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * Whether the stored rewrite rules have the page.
	 *
	 * @return bool
	 */
	private static function rules_present() {
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) || ! $rules ) {
			// Plain addresses (no rules at all) need no flush.
			return '' === (string) get_option( 'permalink_structure' );
		}
		return isset( $rules[ '^' . self::SLUG . '/?$' ] );
	}
}
