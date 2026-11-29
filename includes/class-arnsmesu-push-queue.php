<?php
/**
 * Push Notifications (VDX-F-056): the messages and the sending job.
 *
 * enqueue() writes a message row and plans its job; the request that triggers
 * a notification (a post published) sends nothing itself. The job
 * (ARNSMESU_Push::CRON_SEND, Action Scheduler where it runs, else WP-Cron;
 * argument: the message ID) works in steps:
 *
 * - a lock on the row with one atomic UPDATE (lock_until), so two jobs never
 *   send the same message;
 * - up to STEP subscriptions after the row's cursor that match the audience,
 *   encrypted one by one (ARNSMESU_Push_Crypto) and sent BATCH at a time in
 *   parallel (ARNSMESU_Push_Sender); the cursor and the counters are written
 *   after every group; a step stops after BUDGET seconds and plans the next
 *   one at once;
 * - the answers: 2xx accepted; 404, 410 and 403 (a subscription made with
 *   another key) remove the subscription; 429 and 503 stop the step before
 *   that subscription and plan the next one after Retry-After (at most
 *   MAX_RETRY_AFTER); 413 fails the message; any other answer, or none, counts
 *   as failed and adds one to the subscription's fail_count (MAX_FAILS in a
 *   row remove it). The requests of a group go out together, so the
 *   subscriptions after a throttled one are sent again with the next step
 *   (counted once; the notification's tag replaces the first copy in the
 *   browser). When every request of a group to one push service is refused
 *   with 401 or 403 (at least KEY_REFUSAL_MIN), the service refuses the
 *   site's key: the message fails and no subscription is removed.
 *
 * The cleanup job runs only while the tables hold rows: old messages and
 * subscriptions not seen for the "retention_days" setting go in chunks within
 * the same time budget, and messages a stopped job left behind are planned again.
 *
 * ARN Smart Vendix sends the messages of this queue with the same columns and
 * also listens to this edition's job name, so a message queued here is sent
 * there after the move.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Queue {

	/** Subscriptions read per step, and the seconds a step may take (arnsmesu_push_step_size, arnsmesu_push_step_budget). */
	const STEP   = 200;
	const BUDGET = 20;

	/** Seconds a step holds the message's lock (beyond the budget and the request time-out). */
	const LOCK_SECONDS = 90;

	/** Temporary failures in a row that remove a subscription. */
	const MAX_FAILS = 5;

	/** Retry-After bounds, in seconds, and the wait when a 429 or 503 names none. */
	const MAX_RETRY_AFTER     = 600;
	const DEFAULT_RETRY_AFTER = 60;

	/** Refused requests of one push service in one group that mean the key is refused. */
	const KEY_REFUSAL_MIN = 3;

	/** Days the messages are kept: automatic ones, and campaigns (ARN Smart Vendix's, in the shared table). */
	const KEEP_DAYS          = 90;
	const KEEP_CAMPAIGN_DAYS = 365;

	/** Rows deleted per cleanup query. */
	const CLEAN_CHUNK = 500;

	/** A message still waiting or sending this many seconds after its time, without a lock, is planned again. */
	const STALLED_SECONDS = 600;

	/** Action Scheduler group of the jobs. */
	const GROUP = 'arn-smart-site-utilities-for-elementor';

	/** Kinds of messages of this edition: TTL in seconds and urgency when the caller gives none. */
	const KINDS = array(
		'post' => array( 21600, 'normal' ),
		'test' => array( 300, 'high' ),
	);

	/** Urgency header values (RFC 8030). */
	const URGENCIES = array( 'very-low', 'low', 'normal', 'high' );

	/** Longest TTL: four weeks. */
	const MAX_TTL = 2419200;

	/** Statuses after which a message is not sent any more. */
	const FINAL_STATUSES = array( 'sent', 'cancelled', 'failed' );

	/** Languages written right to left (the notification's dir). */
	const RTL_LANGUAGES = array( 'ar', 'arc', 'ckb', 'dv', 'fa', 'he', 'ku', 'ps', 'sd', 'ug', 'ur', 'yi' );

	/* Messages ---------------------------------------------------------------- */

	/**
	 * Writes a message and plans its job.
	 *
	 * Keys: kind (KINDS, required), source_id, title (required), body, url (an
	 * http or https address; the home page when empty), image (https only),
	 * audience (array: all | lang | user_ids), urgency, ttl, topic (RFC 8030
	 * Topic: up to 32 base64url characters; also the notification's tag),
	 * scheduled_gmt ("Y-m-d H:i:s"; now when empty), created_by.
	 *
	 * @param array $message Message.
	 * @return int|WP_Error Message ID.
	 */
	public static function enqueue( array $message ) {
		global $wpdb;
		if ( ! ARNSMESU_Push_Schema::ready() ) {
			return new WP_Error( 'arnsmesu_push_unavailable', __( 'Push notifications are not set up yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$kind = isset( $message['kind'] ) ? (string) $message['kind'] : '';
		if ( ! isset( self::KINDS[ $kind ] ) ) {
			return new WP_Error( 'arnsmesu_push_kind', __( 'Unknown kind of notification.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$title = isset( $message['title'] ) ? mb_substr( ARNSMESU_Admin::clean_text( $message['title'] ), 0, 190 ) : '';
		if ( '' === $title ) {
			return new WP_Error( 'arnsmesu_push_title', __( 'A notification needs a title.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$topic = isset( $message['topic'] ) ? (string) $message['topic'] : '';
		if ( '' !== $topic && 1 !== preg_match( '/^[A-Za-z0-9_-]{1,32}$/', $topic ) ) {
			return new WP_Error( 'arnsmesu_push_topic', __( 'The topic of a notification is up to 32 letters, digits, "-" or "_".', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$now       = time();
		$scheduled = isset( $message['scheduled_gmt'] ) && '' !== (string) $message['scheduled_gmt'] ? strtotime( (string) $message['scheduled_gmt'] . ' UTC' ) : $now;
		if ( false === $scheduled ) {
			return new WP_Error( 'arnsmesu_push_time', __( 'The time of the notification is not valid.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$urgency = isset( $message['urgency'] ) && in_array( $message['urgency'], self::URGENCIES, true ) ? $message['urgency'] : self::KINDS[ $kind ][1];
		$ttl     = isset( $message['ttl'] ) && is_numeric( $message['ttl'] ) ? max( 0, min( self::MAX_TTL, (int) $message['ttl'] ) ) : self::KINDS[ $kind ][0];
		$url     = isset( $message['url'] ) ? esc_url_raw( (string) $message['url'], array( 'http', 'https' ) ) : '';
		$image   = isset( $message['image'] ) ? esc_url_raw( (string) $message['image'], array( 'https' ) ) : '';
		$body    = isset( $message['body'] ) ? ARNSMESU_Admin::clean_text( $message['body'], true ) : '';

		$row = array(
			'kind'          => $kind,
			'source_id'     => isset( $message['source_id'] ) ? absint( $message['source_id'] ) : 0,
			'title'         => $title,
			'body'          => mb_substr( trim( preg_replace( '/\s+/u', ' ', $body ) ), 0, 400 ),
			'url'           => '' !== $url ? $url : home_url( '/' ),
			'image'         => $image,
			'audience'      => (string) wp_json_encode( self::clean_audience( isset( $message['audience'] ) ? $message['audience'] : array() ) ),
			'urgency'       => $urgency,
			'ttl'           => $ttl,
			'topic'         => $topic,
			'status'        => $scheduled > $now ? 'scheduled' : 'queued',
			'scheduled_gmt' => gmdate( 'Y-m-d H:i:s', $scheduled ),
			'created_gmt'   => gmdate( 'Y-m-d H:i:s', $now ),
			'created_by'    => isset( $message['created_by'] ) ? absint( $message['created_by'] ) : 0,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table.
		if ( false === $wpdb->insert( ARNSMESU_Push_Schema::messages_table(), $row ) ) {
			return new WP_Error( 'arnsmesu_push_store', __( 'The notification could not be saved.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$id = (int) $wpdb->insert_id;
		self::schedule( $id, $scheduled );
		self::plan_cleanup();
		return $id;
	}

	/**
	 * Cancels a message that is not sent yet and removes its job.
	 *
	 * @param int $id Message ID.
	 * @return bool Whether it was cancelled.
	 */
	public static function cancel( $id ) {
		global $wpdb;
		$id = (int) $id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; one atomic statement.
		$changed = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'cancelled', finished_gmt = %s WHERE id = %d AND status IN ('scheduled', 'queued')", ARNSMESU_Push_Schema::messages_table(), gmdate( 'Y-m-d H:i:s' ), $id ) );
		if ( ! $changed ) {
			return false;
		}
		wp_clear_scheduled_hook( ARNSMESU_Push::CRON_SEND, array( $id ) );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( ARNSMESU_Push::CRON_SEND, array( $id ), self::GROUP );
		}
		return true;
	}

	/**
	 * A message row, with its audience decoded and its numbers as integers.
	 *
	 * @param int $id Message ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Push_Schema::messages_table(), (int) $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'id', 'source_id', 'ttl', 'created_by', 'cursor_id', 'total', 'accepted', 'failed', 'removed', 'clicks' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$audience        = json_decode( (string) $row['audience'], true );
		$row['audience'] = self::clean_audience( is_array( $audience ) ? $audience : array() );
		return $row;
	}

	/**
	 * The counters of a message.
	 *
	 * @param int $id Message ID.
	 * @return array{total:int,accepted:int,failed:int,removed:int,clicks:int}|null
	 */
	public static function stats( $id ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return null;
		}
		return array(
			'total'    => $row['total'],
			'accepted' => $row['accepted'],
			'failed'   => $row['failed'],
			'removed'  => $row['removed'],
			'clicks'   => $row['clicks'],
		);
	}

	/* The job ----------------------------------------------------------------- */

	/**
	 * The sending job: one step of a message. Kinds of ARN Smart Vendix left in
	 * the shared table wait for it.
	 *
	 * @param int $id Message ID.
	 * @return void
	 */
	public static function run( $id ) {
		$id = (int) $id;
		if ( ! ARNSMESU_Push_Schema::ready() ) {
			return;
		}
		$message = self::get( $id );
		if ( ! $message || ! isset( self::KINDS[ $message['kind'] ] ) || in_array( $message['status'], self::FINAL_STATUSES, true ) || 'draft' === $message['status'] ) {
			return;
		}
		// An early job (the message was planned again for later) leaves it to the later one.
		if ( strtotime( $message['scheduled_gmt'] . ' UTC' ) > time() + 5 || ! self::lock( $id ) ) {
			return;
		}
		if ( 'post' === $message['kind'] && ! self::post_still_wanted( $message['source_id'] ) ) {
			self::finish( $id, 'cancelled' );
			return;
		}
		if ( 'sending' !== $message['status'] ) {
			$message['total'] = self::count_audience( $message );
			self::update(
				$id,
				array(
					'status'      => 'sending',
					'started_gmt' => gmdate( 'Y-m-d H:i:s' ),
					'total'       => $message['total'],
				)
			);
		}
		self::step( $message );
	}

	/**
	 * One step of a message.
	 *
	 * @param array $message Message row.
	 * @return void
	 */
	private static function step( array $message ) {
		$id    = $message['id'];
		$start = microtime( true );
		/**
		 * Subscriptions read per step of the sending job.
		 *
		 * @param int $size Subscriptions.
		 */
		$size = max( 1, (int) apply_filters( 'arnsmesu_push_step_size', self::STEP ) );
		/**
		 * Seconds a step of the sending job may take before it plans the next one.
		 *
		 * @param int $budget Seconds.
		 */
		$budget = max( 0, (int) apply_filters( 'arnsmesu_push_step_budget', self::BUDGET ) );

		$keys = ARNSMESU_Push_Crypto::keys();
		if ( null === $keys ) {
			self::finish( $id, 'failed', __( 'The site has no push key.', 'arn-smart-site-utilities-for-elementor' ) );
			return;
		}
		$rows   = self::audience_rows( $message, $message['cursor_id'], $size );
		$cursor = $message['cursor_id'];
		$vapid  = array();
		foreach ( array_chunk( $rows, ARNSMESU_Push_Sender::BATCH ) as $group ) {
			$results = ARNSMESU_Push_Sender::send( self::requests( $message, $group, $keys, $vapid ) );
			$outcome = self::apply_results( $id, $group, $results );
			$cursor  = $outcome['cursor'];
			if ( '' !== $outcome['fail'] ) {
				self::finish( $id, 'failed', $outcome['fail'] );
				return;
			}
			if ( $outcome['retry_after'] > 0 ) {
				// The lock holds the message until the wait is over, so no other job sends it earlier.
				$resume = time() + $outcome['retry_after'];
				self::update( $id, array( 'lock_until' => gmdate( 'Y-m-d H:i:s', $resume - 1 ) ) );
				self::schedule( $id, $resume );
				return;
			}
			if ( microtime( true ) - $start >= $budget && $cursor < (int) end( $rows )['id'] ) {
				self::schedule( $id, time() );
				self::unlock( $id );
				return;
			}
		}
		if ( count( $rows ) >= $size ) {
			// A full step: more subscriptions may follow.
			self::schedule( $id, time() );
			self::unlock( $id );
			return;
		}
		self::finish( $id, 'sent' );
	}

	/**
	 * The requests of a group: the notification of each subscriber, encrypted for it.
	 *
	 * @param array $message Message row.
	 * @param array $group   Subscription rows.
	 * @param array $keys    The site's key pair.
	 * @param array $vapid   Authorization headers by push service origin, kept for the step.
	 * @return array Subscription ID => array( endpoint, headers, body ).
	 */
	private static function requests( array $message, array $group, array $keys, array &$vapid ) {
		$requests = array();
		$payloads = array();
		$expires  = time() + ARNSMESU_Push_Crypto::JWT_LIFETIME;
		foreach ( $group as $row ) {
			$lang = (string) $row['lang'];
			if ( ! isset( $payloads[ $lang ] ) ) {
				$payloads[ $lang ] = ARNSMESU_Push_Crypto::payload( self::payload_fields( $message, $lang ) );
			}
			$audience = ARNSMESU_Push_Crypto::audience( $row['endpoint'] );
			if ( ! isset( $vapid[ $audience ] ) ) {
				$vapid[ $audience ] = ARNSMESU_Push_Crypto::vapid_header( $row['endpoint'], ARNSMESU_Push::subject(), $expires, $keys );
			}
			$body = false === $payloads[ $lang ] || false === $vapid[ $audience ] ? false : ARNSMESU_Push_Crypto::encrypt(
				$payloads[ $lang ],
				(string) ARNSMESU_Push_Crypto::b64u_decode( $row['p256dh'] ),
				(string) ARNSMESU_Push_Crypto::b64u_decode( $row['auth'] )
			);
			if ( false === $body ) {
				// Nothing to send: an endpoint the sender refuses counts as a failure.
				$requests[ $row['id'] ] = array(
					'endpoint' => '',
					'headers'  => array(),
					'body'     => '',
				);
				continue;
			}
			$headers = array(
				'Content-Type'     => 'application/octet-stream',
				'Content-Encoding' => 'aes128gcm',
				'TTL'              => (string) $message['ttl'],
				'Urgency'          => (string) $message['urgency'],
				'Authorization'    => $vapid[ $audience ],
			);
			if ( '' !== $message['topic'] ) {
				$headers['Topic'] = $message['topic'];
			}
			$requests[ $row['id'] ] = array(
				'endpoint' => $row['endpoint'],
				'headers'  => $headers,
				'body'     => $body,
			);
		}
		return $requests;
	}

	/**
	 * The fields of the notification JSON (ARNSMESU_Push_Crypto::payload()) for one language.
	 *
	 * @param array  $message Message row.
	 * @param string $lang    The subscriber's language.
	 * @return array
	 */
	private static function payload_fields( array $message, $lang ) {
		$code = strtolower( strtok( str_replace( '-', '_', $lang ), '_' ) );
		return array(
			'm'     => $message['id'],
			'k'     => self::click_key( $message['id'] ),
			'title' => $message['title'],
			'body'  => $message['body'],
			'url'   => $message['url'],
			'icon'  => (string) get_site_icon_url( 192 ),
			'image' => $message['image'],
			// The same tag replaces an earlier notification of the same topic.
			'tag'   => '' !== $message['topic'] ? $message['topic'] : 'arnvx-' . $message['id'],
			'dir'   => in_array( $code, self::RTL_LANGUAGES, true ) ? 'rtl' : 'ltr',
			'lang'  => str_replace( '_', '-', $lang ),
		);
	}

	/**
	 * The signature of a message's click address (the click route checks it),
	 * keyed with the site key (ARNSMESU_Site_Key).
	 *
	 * @param int $id Message ID.
	 * @return string
	 */
	public static function click_key( $id ) {
		return substr( ARNSMESU_Site_Key::hash( 'push-click', (string) (int) $id ), 0, 32 );
	}

	/**
	 * Applies the answers of a group (see the file comment) and writes the
	 * cursor and the counters.
	 *
	 * @param int   $id      Message ID.
	 * @param array $group   Subscription rows, by ID order.
	 * @param array $results Subscription ID => array( code, retry_after, host ).
	 * @return array{cursor:int,retry_after:int,fail:string}
	 */
	private static function apply_results( $id, array $group, array $results ) {
		global $wpdb;
		$outcome = array(
			'cursor'      => (int) $group[0]['id'] - 1,
			'retry_after' => 0,
			'fail'        => '',
		);
		// A push service that refuses every request of the group refuses the site's key.
		$by_host = array();
		foreach ( $results as $result ) {
			$host = $result['host'];
			if ( ! isset( $by_host[ $host ] ) ) {
				$by_host[ $host ] = array( 0, 0 );
			}
			$by_host[ $host ][0]++;
			if ( in_array( $result['code'], array( 401, 403 ), true ) ) {
				$by_host[ $host ][1]++;
			}
		}
		foreach ( $by_host as $counts ) {
			if ( $counts[1] >= self::KEY_REFUSAL_MIN && $counts[0] === $counts[1] ) {
				$outcome['fail'] = __( 'Push service refused the key', 'arn-smart-site-utilities-for-elementor' );
				return $outcome;
			}
		}

		$accepted = 0;
		$failed   = 0;
		$remove   = array();
		$reset    = array();
		$fails    = array();
		foreach ( $group as $row ) {
			$sid    = (int) $row['id'];
			$result = isset( $results[ $sid ] ) ? $results[ $sid ] : array(
				'code'        => 0,
				'retry_after' => 0,
			);
			$code   = (int) $result['code'];
			if ( 429 === $code || 503 === $code ) {
				$outcome['retry_after'] = max( 1, min( self::MAX_RETRY_AFTER, $result['retry_after'] > 0 ? (int) $result['retry_after'] : self::DEFAULT_RETRY_AFTER ) );
				break;
			}
			if ( 413 === $code ) {
				$outcome['fail'] = __( 'Push service refused the size of the notification', 'arn-smart-site-utilities-for-elementor' );
				break;
			}
			if ( $code >= 200 && $code < 300 ) {
				$accepted++;
				if ( (int) $row['fail_count'] > 0 ) {
					$reset[] = $sid;
				}
			} elseif ( in_array( $code, array( 403, 404, 410 ), true ) ) {
				$remove[] = $sid;
			} elseif ( (int) $row['fail_count'] + 1 >= self::MAX_FAILS ) {
				$remove[] = $sid;
			} else {
				$failed++;
				$fails[] = $sid;
			}
			$outcome['cursor'] = $sid;
		}

		$subscriptions = ARNSMESU_Push_Schema::subscriptions_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
		if ( $reset ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET fail_count = 0 WHERE id IN (' . implode( ',', array_fill( 0, count( $reset ), '%d' ) ) . ')', array_merge( array( $subscriptions ), $reset ) ) );
		}
		if ( $fails ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET fail_count = fail_count + 1 WHERE id IN (' . implode( ',', array_fill( 0, count( $fails ), '%d' ) ) . ')', array_merge( array( $subscriptions ), $fails ) ) );
		}
		$removed = ARNSMESU_Push_Schema::delete_subscriptions( $remove );
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET cursor_id = %d, accepted = accepted + %d, failed = failed + %d, removed = removed + %d WHERE id = %d',
				ARNSMESU_Push_Schema::messages_table(),
				max( 0, $outcome['cursor'] ),
				$accepted,
				$failed,
				$removed,
				$id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $outcome;
	}

	/**
	 * Ends the sending of a message, frees its lock and fires
	 * arnsmesu_push_message_sent( $id, $stats ) for a sent or failed message.
	 *
	 * @param int    $id     Message ID.
	 * @param string $status sent, failed or cancelled.
	 * @param string $error  Short reason of a failure.
	 * @return void
	 */
	private static function finish( $id, $status, $error = '' ) {
		self::update(
			$id,
			array(
				'status'       => $status,
				'finished_gmt' => gmdate( 'Y-m-d H:i:s' ),
				'lock_until'   => null,
				'error'        => mb_substr( $error, 0, 190 ),
			)
		);
		self::plan_cleanup();
		if ( 'cancelled' !== $status ) {
			/**
			 * The sending of a push message ended.
			 *
			 * @param int   $id    Message ID.
			 * @param array $stats total, accepted, failed, removed, clicks and status.
			 */
			do_action( 'arnsmesu_push_message_sent', $id, array_merge( (array) self::stats( $id ), array( 'status' => $status ) ) );
		}
	}

	/**
	 * Whether the post of a new post message is still to be announced: still
	 * published, without a password, and its box still ticked.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function post_still_wanted( $post_id ) {
		if ( $post_id <= 0 ) {
			return true;
		}
		$post = get_post( $post_id );
		return $post && 'publish' === $post->post_status && '' === $post->post_password && '0' !== get_post_meta( $post_id, ARNSMESU_Push::META_SEND, true );
	}

	/* Audience ---------------------------------------------------------------- */

	/**
	 * A clean audience: all (bool), lang, user_ids. Without users it is everyone.
	 *
	 * @param mixed $audience Audience.
	 * @return array
	 */
	private static function clean_audience( $audience ) {
		$audience = is_array( $audience ) ? $audience : array();
		$lang     = isset( $audience['lang'] ) && is_string( $audience['lang'] ) && 1 === preg_match( '/^[A-Za-z]{2,3}(?:[_-][A-Za-z0-9]{2,8}){0,2}$/', $audience['lang'] ) ? $audience['lang'] : '';
		$users    = isset( $audience['user_ids'] ) && is_array( $audience['user_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $audience['user_ids'] ) ) ) ) : array();
		return array(
			'all'      => ! $users,
			'lang'     => $lang,
			'user_ids' => $users,
		);
	}

	/**
	 * The WHERE clause of a message's audience.
	 *
	 * @param array $message Message row.
	 * @return string Prepared SQL.
	 */
	private static function audience_where( array $message ) {
		global $wpdb;
		$audience = $message['audience'];
		$where    = "provider = 'webpush'";
		if ( '' !== $audience['lang'] ) {
			$where .= ' AND ' . self::lang_where( $audience['lang'] );
		}
		if ( $audience['user_ids'] ) {
			$where .= ' AND user_id IN (' . implode( ',', array_map( 'intval', $audience['user_ids'] ) ) . ')';
		}
		return $where;
	}

	/**
	 * The prepared condition of an audience language. A language code (en, as
	 * WPML and Polylang name languages) also matches the locales of that language
	 * that subscriptions made before a multilingual plugin keep (en_US); a locale
	 * matches itself only.
	 *
	 * @param string $lang Language code or locale.
	 * @return string
	 */
	private static function lang_where( $lang ) {
		global $wpdb;
		if ( false !== strpos( $lang, '_' ) ) {
			return $wpdb->prepare( 'lang = %s', $lang );
		}
		return $wpdb->prepare( '(lang = %s OR lang LIKE %s)', $lang, $wpdb->esc_like( $lang . '_' ) . '%' );
	}

	/**
	 * How many subscriptions a message reaches.
	 *
	 * @param array $message Message row.
	 * @return int
	 */
	private static function count_audience( array $message ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table; audience_where() is prepared.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ', ARNSMESU_Push_Schema::subscriptions_table() ) . self::audience_where( $message ) );
	}

	/**
	 * The next subscriptions of a message after a cursor.
	 *
	 * @param array $message Message row.
	 * @param int   $after   Last subscription ID done.
	 * @param int   $limit   Rows.
	 * @return array[]
	 */
	private static function audience_rows( array $message, $after, $limit ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table; audience_where() is prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, endpoint, p256dh, auth, lang, fail_count FROM %i WHERE id > %d AND ', ARNSMESU_Push_Schema::subscriptions_table(), (int) $after ) . self::audience_where( $message ) . $wpdb->prepare( ' ORDER BY id ASC LIMIT %d', (int) $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/* Jobs, locks and rows ---------------------------------------------------- */

	/**
	 * Plans a step of a message (Action Scheduler where it runs, else WP-Cron).
	 *
	 * @param int $id   Message ID.
	 * @param int $time Unix time.
	 * @return void
	 */
	private static function schedule( $id, $time ) {
		$args = array( (int) $id );
		if ( function_exists( 'as_schedule_single_action' ) && did_action( 'action_scheduler_init' ) ) {
			as_schedule_single_action( $time, ARNSMESU_Push::CRON_SEND, $args, self::GROUP );
			return;
		}
		// WP-Cron refuses the same event twice within ten minutes: the planned one goes first.
		wp_clear_scheduled_hook( ARNSMESU_Push::CRON_SEND, $args );
		wp_schedule_single_event( $time, ARNSMESU_Push::CRON_SEND, $args );
	}

	/**
	 * Plans the cleanup job when it is not planned (it plans itself again while rows remain).
	 *
	 * @param int $delay Seconds from now.
	 * @return void
	 */
	public static function plan_cleanup( $delay = DAY_IN_SECONDS ) {
		if ( ! wp_next_scheduled( ARNSMESU_Push::CRON_CLEANUP ) ) {
			wp_schedule_single_event( time() + $delay, ARNSMESU_Push::CRON_CLEANUP );
		}
	}

	/**
	 * Takes the lock of a message with one atomic statement.
	 *
	 * @param int $id Message ID.
	 * @return bool False while another job holds it.
	 */
	private static function lock( $id ) {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; the atomic lock.
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET lock_until = %s WHERE id = %d AND (lock_until IS NULL OR lock_until < %s)', ARNSMESU_Push_Schema::messages_table(), gmdate( 'Y-m-d H:i:s', time() + self::LOCK_SECONDS ), (int) $id, $now ) );
	}

	/**
	 * @param int $id Message ID.
	 * @return void
	 */
	private static function unlock( $id ) {
		self::update( $id, array( 'lock_until' => null ) );
	}

	/**
	 * @param int   $id     Message ID.
	 * @param array $fields Columns.
	 * @return void
	 */
	private static function update( $id, array $fields ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->update( ARNSMESU_Push_Schema::messages_table(), $fields, array( 'id' => (int) $id ) );
	}

	/* Cleanup ----------------------------------------------------------------- */

	/**
	 * The cleanup job: old messages and subscriptions not seen for the keeping
	 * time; messages a stopped job left behind are planned again. Plans itself
	 * again while rows remain.
	 *
	 * @return void
	 */
	public static function cleanup() {
		global $wpdb;
		if ( ! ARNSMESU_Push_Schema::ready() ) {
			return;
		}
		$start         = microtime( true );
		$settings      = ARNSMESU_Push::settings();
		$messages      = ARNSMESU_Push_Schema::messages_table();
		$subscriptions = ARNSMESU_Push_Schema::subscriptions_table();
		$now           = time();
		$final         = "'" . implode( "','", self::FINAL_STATUSES ) . "'";
		$old_messages  = array(
			$wpdb->prepare( "SELECT id FROM %i WHERE kind <> 'campaign' AND status IN ({$final}) AND created_gmt < %s ORDER BY id LIMIT %d", $messages, gmdate( 'Y-m-d H:i:s', $now - self::KEEP_DAYS * DAY_IN_SECONDS ), self::CLEAN_CHUNK ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $final is a constant list.
			$wpdb->prepare( "SELECT id FROM %i WHERE kind = 'campaign' AND status IN ({$final}) AND created_gmt < %s ORDER BY id LIMIT %d", $messages, gmdate( 'Y-m-d H:i:s', $now - self::KEEP_CAMPAIGN_DAYS * DAY_IN_SECONDS ), self::CLEAN_CHUNK ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $final is a constant list.
		);
		// A full chunk left when the budget ran out: the job comes back soon.
		$again = false;
		foreach ( $old_messages as $select ) {
			do {
				$ids  = array_map( 'intval', (array) $wpdb->get_col( $select ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared above.
				$full = count( $ids ) >= self::CLEAN_CHUNK;
				if ( $ids ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
					$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( $messages ), $ids ) ) );
				}
			} while ( $full && microtime( true ) - $start < self::BUDGET );
			$again = $again || $full;
		}
		$seen = gmdate( 'Y-m-d H:i:s', $now - (int) $settings['retention_days'] * DAY_IN_SECONDS );
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$ids  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE seen_gmt < %s ORDER BY id LIMIT %d', $subscriptions, $seen, self::CLEAN_CHUNK ) ) );
			$full = count( $ids ) >= self::CLEAN_CHUNK;
			ARNSMESU_Push_Schema::delete_subscriptions( $ids );
		} while ( $full && microtime( true ) - $start < self::BUDGET );
		$again = $again || $full;
		self::requeue_stalled();

		if ( $again ) {
			self::plan_cleanup( 300 );
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
		$left = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT (SELECT COUNT(*) FROM %i) + (SELECT COUNT(*) FROM %i)', $messages, $subscriptions ) );
		if ( $left > 0 ) {
			self::plan_cleanup();
		}
	}

	/**
	 * Plans the job of this edition's messages still waiting or sending long
	 * after their time without a lock (a stopped job; ARN Smart Vendix's queue
	 * after a move back). A second job of a message is harmless: the lock and
	 * the cursor keep it from sending twice.
	 *
	 * @return int Messages planned again.
	 */
	public static function requeue_stalled() {
		global $wpdb;
		$now   = time();
		$kinds = array_keys( self::KINDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE kind IN (' . implode( ',', array_fill( 0, count( $kinds ), '%s' ) ) . ") AND status IN ('scheduled', 'queued', 'sending') AND scheduled_gmt < %s AND (lock_until IS NULL OR lock_until < %s) ORDER BY id LIMIT 100", array_merge( array( ARNSMESU_Push_Schema::messages_table() ), $kinds, array( gmdate( 'Y-m-d H:i:s', $now - self::STALLED_SECONDS ), gmdate( 'Y-m-d H:i:s', $now ) ) ) ) );
		foreach ( (array) $ids as $id ) {
			self::schedule( (int) $id, $now );
		}
		return count( (array) $ids );
	}
}
