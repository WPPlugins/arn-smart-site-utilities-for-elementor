<?php
/**
 * Gate: one scan at the door (bilet-e/ONERI.md K7).
 *
 * The server's order: the shape of the text and its signature (ARNSMESU_Gate_Token, a
 * constant-time compare) → the ticket by its uid (or a typed code by its hash) → the QR version
 * → the ticket's status → the session's date → the date's status and the hour the door opens →
 * one conditional UPDATE:
 *
 *   UPDATE … SET checked_in_utc, checked_in_by, checked_in_session
 *   WHERE id = … AND status = 'valid' AND checked_in_utc IS NULL AND qr_ver = …
 *
 * One affected row lets the person in; none means a check-in (or a cancellation or reissue) came
 * first, and the row is read again to say why. A scan that carries the device's id (client_ref)
 * is reserved in the scan log first (unique per session), so a scan the device sent twice is
 * decided once. Every scan is written to arnvx_gate_scans without name or e-mail.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Checkin {

	/** Results the server gives. */
	const RESULTS = array( 'ok', 'used', 'cancelled', 'event_cancelled', 'replaced', 'wrong_event', 'too_early', 'unknown' );

	/** Seconds after which a reserved scan that never got its result may be decided by a retry. */
	const STALE_SECONDS = 60;

	/**
	 * One scan of a session.
	 *
	 * @param array  $session Session row that may scan (ARNSMESU_Gate_Sessions::open_for()).
	 * @param string $input   Scanned QR text or typed code.
	 * @param array  $args    source (qr|code), ref (the device's id of the scan, '' for none).
	 * @return array result, ref, scan, and what the door shows (see answer()).
	 */
	public static function scan( array $session, $input, array $args = array() ) {
		$source  = isset( $args['source'] ) && 'code' === $args['source'] ? 'code' : 'qr';
		$ref     = isset( $args['ref'] ) && is_string( $args['ref'] ) && 1 === preg_match( '/^[A-Za-z0-9_-]{8,32}$/D', $args['ref'] ) ? $args['ref'] : '';
		$scan_id = 0;
		if ( '' !== $ref ) {
			$scan_id = self::reserve( $session, $ref, $source );
			if ( ! $scan_id ) {
				return self::stored( $session, $ref );
			}
		}
		list( $ticket, $ver ) = self::find( $session, (string) $input, $source );
		$result               = self::check( $session, $ticket, $ver );
		if ( '' === $result ) {
			$result = self::admit( $session, $ticket, $ver );
		}
		$scan_id = self::log( $session, $scan_id, $ticket, $result, $source, $ref );
		if ( 'code' === $source && 'unknown' === $result ) {
			ARNSMESU_Gate_Sessions::code_failed( (int) $session['id'] );
		}
		return self::answer( $result, $ticket, $scan_id, $ref );
	}

	/**
	 * Takes back a wrong check-in (a manager of events; written to the log as "undone").
	 *
	 * @param int $ticket_id  Ticket.
	 * @param int $user_id    Manager.
	 * @param int $session_id Session of the manager, 0 from the dashboard.
	 * @return bool Whether the ticket was checked in and is not now.
	 */
	public static function undo( $ticket_id, $user_id, $session_id = 0 ) {
		global $wpdb;
		$ticket = ARNSMESU_Events_Tickets::get( (int) $ticket_id );
		if ( ! $ticket ) {
			return false;
		}
		$now  = gmdate( 'Y-m-d H:i:s' );
		$done = 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET checked_in_utc = NULL, checked_in_by = 0, checked_in_session = 0, updated_gmt = %s WHERE id = %d AND checked_in_utc IS NOT NULL', ARNSMESU_Events_Schema::table( 'tickets' ), $now, (int) $ticket_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; conditional.
		if ( $done ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				ARNSMESU_Gate_Schema::table( 'scans' ),
				array(
					'session_id'    => (int) $session_id,
					'staff_id'      => (int) $user_id,
					'mode'          => ARNSMESU_Gate_Sessions::MODE_TICKETS,
					'ticket_id'     => (int) $ticket_id,
					'occurrence_id' => (int) $ticket['occurrence_id'],
					'result'        => 'undone',
					'source'        => 'staff',
					'scanned_utc'   => $now,
					'arrived_utc'   => $now,
					'created_gmt'   => $now,
				)
			);
		}
		return $done;
	}

	/**
	 * The ticket of a scanned text or typed code.
	 *
	 * @param array  $session Session.
	 * @param string $input   Text or code.
	 * @param string $source  qr or code.
	 * @return array array( ticket row or null, QR version of the text or null for a code ).
	 */
	private static function find( array $session, $input, $source ) {
		global $wpdb;
		$table = ARNSMESU_Events_Schema::table( 'tickets' );
		if ( 'code' === $source ) {
			$hash = ARNSMESU_Gate_Token::code_hash( $input );
			if ( '' === $hash ) {
				return array( null, null );
			}
			$rows  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE code_hash = %s ORDER BY id ASC LIMIT 5', $table, $hash ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; fresh row at the door.
			$dates = ARNSMESU_Gate_Sessions::dates( $session );
			foreach ( $rows as $row ) {
				if ( in_array( (int) $row['occurrence_id'], $dates, true ) ) {
					return array( $row, null );
				}
			}
			return array( $rows ? $rows[0] : null, null );
		}
		$parsed = ARNSMESU_Gate_Token::parse( $input, ARNSMESU_Gate_Token::TICKET );
		if ( is_wp_error( $parsed ) ) {
			return array( null, null );
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE uid = %s', $table, $parsed['uid'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; fresh row at the door.
		// The column's collation may ignore case; the signed id must match exactly.
		if ( ! $row || ! hash_equals( (string) $row['uid'], $parsed['uid'] ) ) {
			return array( null, null );
		}
		return array( $row, (int) $parsed['ver'] );
	}

	/**
	 * Everything before the UPDATE.
	 *
	 * @param array      $session Session.
	 * @param array|null $ticket  Ticket.
	 * @param int|null   $ver     QR version of the text (null for a typed code).
	 * @return string The result that stops the person, '' when the UPDATE decides.
	 */
	private static function check( array $session, $ticket, $ver ) {
		if ( ! $ticket ) {
			return 'unknown';
		}
		if ( null !== $ver && (int) $ticket['qr_ver'] !== $ver ) {
			return $ver < (int) $ticket['qr_ver'] ? 'replaced' : 'unknown';
		}
		if ( 'valid' !== $ticket['status'] ) {
			return 'cancelled';
		}
		if ( ! in_array( (int) $ticket['occurrence_id'], ARNSMESU_Gate_Sessions::dates( $session ), true ) ) {
			return 'wrong_event';
		}
		$date = ARNSMESU_Events_Occurrences::get( (int) $ticket['occurrence_id'], true );
		if ( ! $date ) {
			return 'unknown';
		}
		if ( 'cancelled' === $date['status'] ) {
			return 'event_cancelled';
		}
		$settings = ARNSMESU_Events::settings();
		if ( time() < strtotime( $date['start_utc'] . ' UTC' ) - max( 0, (int) $settings['early_minutes'] ) * MINUTE_IN_SECONDS ) {
			return 'too_early';
		}
		return null !== $ticket['checked_in_utc'] && '' !== (string) $ticket['checked_in_utc'] ? 'used' : '';
	}

	/**
	 * The conditional UPDATE, and the reason when it changed no row.
	 *
	 * @param array    $session Session.
	 * @param array    $ticket  Ticket as read before.
	 * @param int|null $ver     QR version of the text (null for a typed code: the version read).
	 * @return string ok, used, cancelled, replaced or unknown.
	 */
	private static function admit( array $session, array $ticket, $ver ) {
		global $wpdb;
		$table   = ARNSMESU_Events_Schema::table( 'tickets' );
		$version = null === $ver ? (int) $ticket['qr_ver'] : (int) $ver;
		$now     = gmdate( 'Y-m-d H:i:s' );
		$changed = (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET checked_in_utc = %s, checked_in_by = %d, checked_in_session = %d, updated_gmt = %s WHERE id = %d AND status = %s AND checked_in_utc IS NULL AND qr_ver = %d', $table, $now, (int) $session['staff_id'], (int) $session['id'], $now, (int) $ticket['id'], 'valid', $version ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the one conditional UPDATE that lets a person in.
		if ( 1 === $changed ) {
			return 'ok';
		}
		$fresh = $wpdb->get_row( $wpdb->prepare( 'SELECT status, qr_ver, checked_in_utc FROM %i WHERE id = %d', $table, (int) $ticket['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the row as the winner left it.
		if ( ! $fresh ) {
			return 'unknown';
		}
		if ( null !== $fresh['checked_in_utc'] && '' !== (string) $fresh['checked_in_utc'] ) {
			return 'used';
		}
		if ( 'valid' !== $fresh['status'] ) {
			return 'cancelled';
		}
		return (int) $fresh['qr_ver'] !== $version ? 'replaced' : 'unknown';
	}

	/**
	 * Reserves a scan of the device in the log before it is decided.
	 *
	 * @param array  $session Session.
	 * @param string $ref     The device's id of the scan.
	 * @param string $source  qr or code.
	 * @return int Scan id, 0 when another request has it.
	 */
	private static function reserve( array $session, $ref, $source ) {
		global $wpdb;
		$table    = ARNSMESU_Gate_Schema::table( 'scans' );
		$now      = gmdate( 'Y-m-d H:i:s' );
		$stale    = gmdate( 'Y-m-d H:i:s', time() - self::STALE_SECONDS );
		$suppress = $wpdb->suppress_errors( true );
		$made     = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table; the unique key (session_id, client_ref) lets one request reserve.
			$table,
			array(
				'session_id'  => (int) $session['id'],
				'staff_id'    => (int) $session['staff_id'],
				'mode'        => ARNSMESU_Gate_Sessions::MODE_TICKETS,
				'result'      => 'pending',
				'source'      => $source,
				'client_ref'  => $ref,
				'scanned_utc' => $now,
				'arrived_utc' => $now,
				'created_gmt' => $now,
			)
		);
		$wpdb->suppress_errors( $suppress );
		if ( $made ) {
			return (int) $wpdb->insert_id;
		}
		// A reservation whose request stopped before deciding may be taken over by a retry, once.
		$old = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE session_id = %d AND client_ref = %s AND result = %s AND created_gmt < %s', $table, (int) $session['id'], $ref, 'pending', $stale ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $old && 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET created_gmt = %s WHERE id = %d AND result = %s AND created_gmt < %s', $table, $now, (int) $old, 'pending', $stale ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; conditional.
			return (int) $old;
		}
		return 0;
	}

	/**
	 * The answer of a scan that another request decided (or is deciding).
	 *
	 * @param array  $session Session.
	 * @param string $ref     The device's id of the scan.
	 * @return array
	 */
	private static function stored( array $session, $ref ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, ticket_id, result FROM %i WHERE session_id = %d AND client_ref = %s', ARNSMESU_Gate_Schema::table( 'scans' ), (int) $session['id'], $ref ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $row || 'pending' === $row['result'] ) {
			return array(
				'result' => 'pending',
				'ref'    => $ref,
				'scan'   => $row ? (int) $row['id'] : 0,
			);
		}
		$ticket = (int) $row['ticket_id'] ? ARNSMESU_Events_Tickets::get( (int) $row['ticket_id'] ) : null;
		return self::answer( (string) $row['result'], $ticket, (int) $row['id'], $ref );
	}

	/**
	 * Writes the scan to the log (the reserved row, or a new one).
	 *
	 * @param array      $session Session.
	 * @param int        $scan_id Reserved scan, 0 for none.
	 * @param array|null $ticket  Ticket.
	 * @param string     $result  Result.
	 * @param string     $source  qr or code.
	 * @param string     $ref     The device's id of the scan.
	 * @return int Scan id.
	 */
	private static function log( array $session, $scan_id, $ticket, $result, $source, $ref ) {
		global $wpdb;
		$table  = ARNSMESU_Gate_Schema::table( 'scans' );
		$fields = array(
			'ticket_id'     => $ticket ? (int) $ticket['id'] : 0,
			'occurrence_id' => $ticket ? (int) $ticket['occurrence_id'] : 0,
			'result'        => $result,
		);
		if ( $scan_id ) {
			$wpdb->update( $table, $fields, array( 'id' => (int) $scan_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return (int) $scan_id;
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			$table,
			array_merge(
				$fields,
				array(
					'session_id'  => (int) $session['id'],
					'staff_id'    => (int) $session['staff_id'],
					'mode'        => ARNSMESU_Gate_Sessions::MODE_TICKETS,
					'source'      => $source,
					'client_ref'  => '' !== $ref ? $ref : null,
					'scanned_utc' => $now,
					'arrived_utc' => $now,
					'created_gmt' => $now,
				)
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * What the door shows of a scan.
	 *
	 * @param string     $result  Result.
	 * @param array|null $ticket  Ticket.
	 * @param int        $scan_id Scan.
	 * @param string     $ref     The device's id of the scan.
	 * @return array result, ref, scan, ticket (id), type, name, event, date, used_at, used_by, party.
	 */
	private static function answer( $result, $ticket, $scan_id, $ref ) {
		global $wpdb;
		$answer = array(
			'result' => $result,
			'ref'    => $ref,
			'scan'   => (int) $scan_id,
		);
		if ( ! $ticket ) {
			return $answer;
		}
		$answer['ticket'] = (int) $ticket['id'];
		$answer['type']   = (string) $ticket['type_name'];
		$answer['name']   = (string) $ticket['holder_name'];
		$date             = ARNSMESU_Events_Occurrences::get( (int) $ticket['occurrence_id'] );
		if ( $date ) {
			$answer['date']  = ARNSMESU_Events_Occurrences::label( $date );
			$answer['event'] = wp_strip_all_tags( get_the_title( (int) $date['event_id'] ) );
		}
		$fresh = ARNSMESU_Events_Tickets::get( (int) $ticket['id'] );
		if ( $fresh && 'used' === $result && ! empty( $fresh['checked_in_utc'] ) ) {
			$answer['used_at'] = wp_date( (string) get_option( 'time_format' ), strtotime( $fresh['checked_in_utc'] . ' UTC' ) );
			$by                = ARNSMESU_Gate_Sessions::get( (int) $fresh['checked_in_session'] );
			$answer['used_by'] = $by ? (string) $by['device'] : '';
		}
		if ( $fresh && (int) $fresh['order_id'] ) {
			$party = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total, SUM(checked_in_utc IS NOT NULL) AS checked FROM %i WHERE order_id = %d AND status = %s', ARNSMESU_Events_Schema::table( 'tickets' ), (int) $fresh['order_id'], 'valid' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( $party && (int) $party['total'] > 1 ) {
				$answer['party'] = array(
					'in' => (int) $party['checked'],
					'of' => (int) $party['total'],
				);
			}
		}
		return $answer;
	}
}
