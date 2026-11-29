<?php
/**
 * Gate: the scanning session (arnvx_gate_sessions; bilet-e/ONERI.md K8, K10).
 *
 * A member of staff starts a session on a device for one date. This plugin keeps one open
 * session on the site at a time: the open one holds active_slot 'site' (a unique key, so two
 * devices starting at the same moment cannot both hold it). A second device is told the door is
 * open on another device and may take it over; the first one then ends ("taken_over") and sees
 * so at its next request. Scanning is online only. A session also ends when its staff member
 * closes it, a manager ends it, the staff member loses the role, or 12 hours after the end of its
 * date. A session of the larger edition (no slot) does not scan here.
 *
 * Limits per session: RATE_PER_MINUTE requests a minute, and for typed codes CODE_FAILS unknown
 * codes in CODE_WINDOW seconds stop typed codes for CODE_BLOCK seconds.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Sessions {

	/** Mode of a ticket session. */
	const MODE_TICKETS = 'tickets';

	/** The slot of the one open session. */
	const SLOT = 'site';

	/** Hours after the end of the date when a session stops. */
	const EXPIRE_HOURS = 12;

	/** Requests of one session in a minute. */
	const RATE_PER_MINUTE = 120;

	/** Unknown typed codes that stop typed codes … */
	const CODE_FAILS = 20;

	/** … within this many seconds … */
	const CODE_WINDOW = 600;

	/** … for this many seconds. */
	const CODE_BLOCK = 300;

	/** Longest device name. */
	const DEVICE_MAX = 60;

	/**
	 * Starts the session of the site for a member of staff.
	 *
	 * @param int   $user_id Staff member.
	 * @param array $input   date (int), device (string), takeover (bool: end the open session of another device).
	 * @return array|WP_Error array( 'session' => public view ); arnvx_gate_busy (data: device,
	 *                        staff, seen) while another device holds the door.
	 */
	public static function start( $user_id, array $input ) {
		global $wpdb;
		if ( ! ARNSMESU_Gate_Schema::ready() || ! ARNSMESU_Events_Schema::ready() ) {
			return new WP_Error( 'arnvx_gate_not_ready', __( 'The door is not set up yet. An administrator opens the Events screen once.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$date_id = isset( $input['date'] ) && is_scalar( $input['date'] ) ? absint( $input['date'] ) : 0;
		$row     = $date_id ? ARNSMESU_Events_Occurrences::get( $date_id, true ) : null;
		if ( ! $row ) {
			return new WP_Error( 'arnvx_gate_dates', __( 'Choose the date you are scanning.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$expires = strtotime( $row['end_utc'] . ' UTC' ) + self::EXPIRE_HOURS * HOUR_IN_SECONDS;
		if ( $expires <= time() ) {
			return new WP_Error( 'arnvx_gate_dates', __( 'This date ended more than 12 hours ago.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$open = self::open_session();
		if ( $open && empty( $input['takeover'] ) ) {
			return self::busy( $open );
		}
		if ( $open ) {
			self::end( (int) $open['id'], 'taken_over' );
		}
		$device   = isset( $input['device'] ) && is_scalar( $input['device'] ) ? sanitize_text_field( (string) $input['device'] ) : '';
		$device   = '' !== $device ? mb_substr( $device, 0, self::DEVICE_MAX ) : __( 'Scanner', 'arn-smart-site-utilities-for-elementor' );
		$now      = gmdate( 'Y-m-d H:i:s' );
		$suppress = $wpdb->suppress_errors( true );
		$made     = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table; the unique slot lets one device hold the door.
			ARNSMESU_Gate_Schema::table( 'sessions' ),
			array(
				'staff_id'      => (int) $user_id,
				'device'        => $device,
				'mode'          => self::MODE_TICKETS,
				'scope'         => wp_json_encode(
					array(
						'dates' => array( $date_id ),
						'lanes' => array(),
					)
				),
				'active_slot'   => self::SLOT,
				'started_utc'   => $now,
				'last_seen_utc' => $now,
				'expires_utc'   => gmdate( 'Y-m-d H:i:s', $expires ),
				'created_gmt'   => $now,
				'updated_gmt'   => $now,
			)
		);
		$wpdb->suppress_errors( $suppress );
		if ( ! $made ) {
			// Another device took the door at the same moment.
			$open = self::open_session();
			return $open ? self::busy( $open ) : new WP_Error( 'arnvx_gate_session', __( 'The session could not be started. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		self::schedule_cleanup();
		return array( 'session' => self::view( self::get( (int) $wpdb->insert_id ) ) );
	}

	/**
	 * The open session of the site (an expired one is ended on the way).
	 *
	 * @return array|null
	 */
	public static function open_session() {
		global $wpdb;
		if ( ! ARNSMESU_Gate_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE active_slot = %s', ARNSMESU_Gate_Schema::table( 'sessions' ), self::SLOT ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; read fresh.
		if ( $row && strtotime( $row['expires_utc'] . ' UTC' ) <= time() ) {
			self::end( (int) $row['id'], 'expired' );
			return null;
		}
		return $row ? $row : null;
	}

	/**
	 * One session row.
	 *
	 * @param int $id Session.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		if ( (int) $id <= 0 || ! ARNSMESU_Gate_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Gate_Schema::table( 'sessions' ), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; read fresh (another device may have taken over).
		return $row ? $row : null;
	}

	/**
	 * The open session of a staff member that a request may scan with.
	 *
	 * @param int $id      Session.
	 * @param int $user_id Staff member of the request.
	 * @return array|WP_Error Session row, or arnvx_gate_session with the reason in its data.
	 */
	public static function open_for( $id, $user_id ) {
		$row = self::get( $id );
		if ( ! $row || (int) $row['staff_id'] !== (int) $user_id ) {
			return self::closed( 'unknown' );
		}
		if ( null !== $row['ended_utc'] && '' !== (string) $row['ended_utc'] ) {
			return self::closed( '' !== (string) $row['end_reason'] ? (string) $row['end_reason'] : 'closed' );
		}
		if ( strtotime( $row['expires_utc'] . ' UTC' ) <= time() ) {
			self::end( (int) $row['id'], 'expired' );
			return self::closed( 'expired' );
		}
		if ( self::MODE_TICKETS !== $row['mode'] || self::SLOT !== (string) $row['active_slot'] ) {
			return self::closed( 'unknown' );
		}
		return $row;
	}

	/**
	 * Ends a session (once) and frees the door.
	 *
	 * @param int    $id     Session.
	 * @param string $reason closed, revoked, expired or taken_over.
	 * @return bool Whether this call ended it.
	 */
	public static function end( $id, $reason = 'closed' ) {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ended_utc = %s, end_reason = %s, active_slot = NULL, updated_gmt = %s WHERE id = %d AND ended_utc IS NULL', ARNSMESU_Gate_Schema::table( 'sessions' ), $now, sanitize_key( $reason ), $now, (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the condition ends it once.
	}

	/**
	 * Ends every open session of a staff member.
	 *
	 * @param int    $user_id Staff member.
	 * @param string $reason  Reason.
	 * @return int Sessions ended.
	 */
	public static function end_all_of( $user_id, $reason ) {
		global $wpdb;
		if ( ! ARNSMESU_Gate_Schema::ready() ) {
			return 0;
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		return (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ended_utc = %s, end_reason = %s, active_slot = NULL, updated_gmt = %s WHERE staff_id = %d AND ended_utc IS NULL', ARNSMESU_Gate_Schema::table( 'sessions' ), $now, sanitize_key( $reason ), $now, (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Counts a request of a session and notes its last contact.
	 *
	 * @param int $id Session.
	 * @return bool False when the session made more than RATE_PER_MINUTE requests this minute.
	 */
	public static function touch( $id ) {
		global $wpdb;
		$table  = ARNSMESU_Gate_Schema::table( 'sessions' );
		$minute = (int) floor( time() / 60 );
		// MySQL sets the columns from left to right: rate_count reads the old rate_window.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET rate_count = IF(rate_window = %d, rate_count + 1, 1), rate_window = %d, last_seen_utc = %s WHERE id = %d', $table, $minute, $minute, gmdate( 'Y-m-d H:i:s' ), (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; one atomic counter.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT rate_count FROM %i WHERE id = %d', $table, (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $count <= self::RATE_PER_MINUTE;
	}

	/**
	 * Whether typed codes wait after too many unknown ones.
	 *
	 * @param array $row Session.
	 * @return int Seconds still to wait, 0 when typed codes are open.
	 */
	public static function code_wait( array $row ) {
		if ( empty( $row['blocked_until_utc'] ) ) {
			return 0;
		}
		return max( 0, strtotime( $row['blocked_until_utc'] . ' UTC' ) - time() );
	}

	/**
	 * Counts an unknown typed code; the CODE_FAILS-th within CODE_WINDOW stops typed codes.
	 *
	 * @param int $id Session.
	 * @return void
	 */
	public static function code_failed( $id ) {
		global $wpdb;
		$table = ARNSMESU_Gate_Schema::table( 'sessions' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$since = gmdate( 'Y-m-d H:i:s', time() - self::CODE_WINDOW );
		// Left to right: code_fails and code_fail_since both read the old code_fail_since.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET code_fails = IF(code_fail_since IS NULL OR code_fail_since < %s, 1, code_fails + 1), code_fail_since = IF(code_fail_since IS NULL OR code_fail_since < %s, %s, code_fail_since) WHERE id = %d', $table, $since, $since, $now, (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; one atomic counter.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET blocked_until_utc = %s, code_fails = 0, code_fail_since = NULL WHERE id = %d AND code_fails >= %d', $table, gmdate( 'Y-m-d H:i:s', time() + self::CODE_BLOCK ), (int) $id, self::CODE_FAILS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * The date of a session.
	 *
	 * @param array $row Session.
	 * @return int[] Date ids (one).
	 */
	public static function dates( array $row ) {
		$scope = json_decode( (string) $row['scope'], true );
		return is_array( $scope ) && isset( $scope['dates'] ) && is_array( $scope['dates'] ) ? array_values( array_map( 'intval', $scope['dates'] ) ) : array();
	}

	/**
	 * What the scanner page gets of a session.
	 *
	 * @param array|null $row Session.
	 * @return array
	 */
	public static function view( $row ) {
		if ( ! $row ) {
			return array();
		}
		return array(
			'id'      => (int) $row['id'],
			'device'  => (string) $row['device'],
			'dates'   => self::dates( $row ),
			'started' => strtotime( $row['started_utc'] . ' UTC' ),
			'expires' => strtotime( $row['expires_utc'] . ' UTC' ),
		);
	}

	/**
	 * The daily cleanup: scans of dates that ended more than RETENTION_DAYS ago (not of a date
	 * postponed without a new start: it is still to come) and sessions that ended before then go,
	 * in batches; the job stops itself when nothing is left.
	 *
	 * @return void
	 */
	public static function cleanup() {
		global $wpdb;
		if ( ! ARNSMESU_Gate_Schema::ready() ) {
			wp_clear_scheduled_hook( ARNSMESU_Gate::CLEANUP_HOOK );
			return;
		}
		$before = gmdate( 'Y-m-d H:i:s', time() - ARNSMESU_Gate::RETENTION_DAYS * DAY_IN_SECONDS );
		$scans  = ARNSMESU_Gate_Schema::table( 'scans' );
		$ended  = array();
		if ( ARNSMESU_Events_Schema::ready() ) {
			$ended = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE end_utc < %s AND status <> %s ORDER BY id ASC LIMIT 200', ARNSMESU_Events_Schema::table( 'occurrences' ), $before, 'postponed' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		foreach ( (array) $ended as $date_id ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE occurrence_id = %d LIMIT 2000', $scans, (int) $date_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, in batches.
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE occurrence_id = 0 AND arrived_utc < %s LIMIT 2000', $scans, $before ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, in batches.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_utc < %s LIMIT 2000', ARNSMESU_Gate_Schema::table( 'sessions' ), $before ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, in batches.
		$left = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', ARNSMESU_Gate_Schema::table( 'sessions' ) ) ) + (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $scans ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		if ( 0 === $left ) {
			wp_clear_scheduled_hook( ARNSMESU_Gate::CLEANUP_HOOK );
		}
	}

	/**
	 * Sets the daily cleanup when it is not set.
	 *
	 * @return void
	 */
	private static function schedule_cleanup() {
		if ( ! wp_next_scheduled( ARNSMESU_Gate::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', ARNSMESU_Gate::CLEANUP_HOOK );
		}
	}

	/**
	 * The answer while another device holds the door.
	 *
	 * @param array $open The open session.
	 * @return WP_Error
	 */
	private static function busy( array $open ) {
		$staff = get_userdata( (int) $open['staff_id'] );
		return new WP_Error(
			'arnvx_gate_busy',
			__( 'This door is open on another device.', 'arn-smart-site-utilities-for-elementor' ),
			array(
				'device' => (string) $open['device'],
				'staff'  => $staff ? $staff->display_name : '',
				'seen'   => strtotime( $open['last_seen_utc'] . ' UTC' ),
			)
		);
	}

	/**
	 * The error of a session that cannot scan.
	 *
	 * @param string $reason closed, revoked, expired, taken_over or unknown.
	 * @return WP_Error
	 */
	private static function closed( $reason ) {
		$texts = array(
			'taken_over' => __( 'This door was opened on another device.', 'arn-smart-site-utilities-for-elementor' ),
			'revoked'    => __( 'A manager ended this session.', 'arn-smart-site-utilities-for-elementor' ),
			'expired'    => __( 'This session has expired.', 'arn-smart-site-utilities-for-elementor' ),
		);
		return new WP_Error( 'arnvx_gate_session', isset( $texts[ $reason ] ) ? $texts[ $reason ] : __( 'This session has ended. Start a new one.', 'arn-smart-site-utilities-for-elementor' ), array( 'reason' => $reason ) );
	}
}
