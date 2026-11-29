<?php
/**
 * Events: the tickets of an order, one row per person (arnvx_tk_tickets; bilet-e/ONERI.md
 * K4, K6).
 *
 * issue() writes them when an order becomes paid or free: for every line as many tickets
 * as its count, each with a random id (uid), QR version 1 and the hashes of its QR text and
 * typed code (ARNSMESU_Gate_Token). The QR text itself and the code are made again from
 * the key whenever they are shown; they are not stored. The holder is the buyer. Only the
 * request that moved the order issues (the order's conditional UPDATE); an order that
 * already has tickets (paid again after a cancellation) gets them back as valid instead of
 * new ones. A ticket reissued by ARN Smart Vendix keeps its higher QR version here.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Tickets {

	/** Statuses of a ticket. */
	const STATUSES = array( 'valid', 'cancelled' );

	/**
	 * Issues the tickets of a paid or free order.
	 *
	 * @param int $order_id Order.
	 * @return int Valid tickets of the order afterwards.
	 */
	public static function issue( $order_id ) {
		global $wpdb;
		$row = ARNSMESU_Events_Orders::get( $order_id, true );
		if ( ! $row || ! in_array( $row['status'], ARNSMESU_Events_Orders::ISSUED, true ) ) {
			return 0;
		}
		$table = ARNSMESU_Events_Schema::table( 'tickets' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$has   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE order_id = %d', $table, (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $has > 0 ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_gmt = %s WHERE order_id = %d AND status = %s', $table, 'valid', $now, (int) $order_id, 'cancelled' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return self::count_valid( $order_id );
		}
		foreach ( ARNSMESU_Events_Orders::lines( $row ) as $line ) {
			for ( $n = 0; $n < $line['qty']; $n++ ) {
				self::insert( $row, $line, $now );
			}
		}
		return self::count_valid( $order_id );
	}

	/**
	 * The tickets of an order, in the order they were issued.
	 *
	 * @param int $order_id Order.
	 * @return array[]
	 */
	public static function for_order( $order_id ) {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::ready() ) {
			return array();
		}
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id ASC', ARNSMESU_Events_Schema::table( 'tickets' ), (int) $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * One ticket.
	 *
	 * @param int $ticket_id Ticket.
	 * @return array|null
	 */
	public static function get( $ticket_id ) {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Events_Schema::table( 'tickets' ), (int) $ticket_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * Cancels the valid tickets of an order.
	 *
	 * @param int $order_id Order.
	 * @return int Tickets cancelled.
	 */
	public static function cancel_order( $order_id ) {
		global $wpdb;
		return (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_gmt = %s WHERE order_id = %d AND status = %s', ARNSMESU_Events_Schema::table( 'tickets' ), 'cancelled', gmdate( 'Y-m-d H:i:s' ), (int) $order_id, 'valid' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * The QR text of a ticket.
	 *
	 * @param array $ticket Ticket.
	 * @return string '' without a key.
	 */
	public static function token( array $ticket ) {
		return ARNSMESU_Gate_Token::make( ARNSMESU_Gate_Token::TICKET, (string) $ticket['uid'], (int) $ticket['qr_ver'] );
	}

	/**
	 * The typed code of a ticket, as people read it.
	 *
	 * @param array $ticket Ticket.
	 * @return string '' without a key.
	 */
	public static function code( array $ticket ) {
		return ARNSMESU_Gate_Token::display_code( ARNSMESU_Gate_Token::code( ARNSMESU_Gate_Token::TICKET, (string) $ticket['uid'], (int) $ticket['qr_ver'] ) );
	}

	/**
	 * Valid tickets of an order.
	 *
	 * @param int $order_id Order.
	 * @return int
	 */
	private static function count_valid( $order_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE order_id = %d AND status = %s', ARNSMESU_Events_Schema::table( 'tickets' ), (int) $order_id, 'valid' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Writes one ticket (a second try with a new id if the first id was taken).
	 *
	 * @param array  $order Order.
	 * @param array  $line  Order line.
	 * @param string $now   Time of the issue.
	 * @return void
	 */
	private static function insert( array $order, array $line, $now ) {
		global $wpdb;
		for ( $try = 0; $try < 2; $try++ ) {
			$uid   = ARNSMESU_Gate_Token::new_uid();
			$token = ARNSMESU_Gate_Token::make( ARNSMESU_Gate_Token::TICKET, $uid, 1 );
			$code  = ARNSMESU_Gate_Token::code( ARNSMESU_Gate_Token::TICKET, $uid, 1 );
			$made  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				ARNSMESU_Events_Schema::table( 'tickets' ),
				array(
					'order_id'      => (int) $order['id'],
					'occurrence_id' => (int) $order['occurrence_id'],
					'event_id'      => (int) $order['event_id'],
					'type_key'      => $line['type'],
					'type_name'     => substr( $line['name'], 0, 190 ),
					'uid'           => $uid,
					'qr_ver'        => 1,
					'qr_hash'       => '' === $token ? '' : ARNSMESU_Gate_Token::qr_hash( $token ),
					'code_hash'     => ARNSMESU_Gate_Token::code_hash( $code ),
					'holder_name'   => (string) $order['buyer_name'],
					'holder_email'  => (string) $order['buyer_email'],
					'status'        => 'valid',
					'created_gmt'   => $now,
					'updated_gmt'   => $now,
				)
			);
			if ( $made ) {
				return;
			}
		}
	}
}
