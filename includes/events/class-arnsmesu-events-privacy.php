<?php
/**
 * Events: the personal data exporter and eraser of the tickets ("arnsmesu-tickets";
 * bilet-e/ONERI.md K41), registered whether the module is on or off.
 *
 * A person is found as the buyer of an order (its e-mail address, or the account the buyer
 * was signed in with) and as the holder of a ticket (the ticket's e-mail address).
 * - Export: a buyer's order whole (event, date, status, total, name, e-mail, phone and its
 *   tickets); of another buyer's order only the person's own tickets. The QR codes are not
 *   exported.
 * - Erase: for a date that has ended, a buyer's order loses the buyer's name, e-mail
 *   address, phone and address hash and its tickets their holders; a holder's own tickets
 *   lose the holder's name, e-mail address and fields, the buyer stays. The tickets stay as
 *   nameless numbers for the counts. For a date still to come the ticket is part of the
 *   contract (entry to the event): it is kept (items_retained, with a message) and marked
 *   (erase_after_event); the job arnsmesu_tk_erase erases it right after the date ends,
 *   whatever the retention setting (ARNSMESU_Events_Retention::run_deferred()).
 * Messages never name the person.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Privacy {

	/** Id of the exporter and the eraser. */
	const ID = 'arnsmesu-tickets';

	/** Orders per page of the exporter and the eraser. */
	const PER_PAGE = 50;

	/**
	 * Registers the exporter, the eraser and the privacy policy text.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * wp_privacy_personal_data_exporters.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'ARN Smart Site Utilities event tickets', 'arn-smart-site-utilities-for-elementor' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * wp_privacy_personal_data_erasers.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'ARN Smart Site Utilities event tickets', 'arn-smart-site-utilities-for-elementor' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * The suggested privacy policy text.
	 *
	 * @return void
	 */
	public static function policy_text() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'ARN Smart Site Utilities event tickets', 'arn-smart-site-utilities-for-elementor' ),
				wp_kses_post( wpautop( __( 'When you get tickets or register for an event, we keep your name, e-mail address and the tickets (event, date, ticket type, check-in at the door) to send you the tickets and let you in. The QR code of a ticket holds no personal data. Your connection address is kept only as a keyed hash, to limit misuse of the ticket form.', 'arn-smart-site-utilities-for-elementor' ) ) )
			);
		}
	}

	/**
	 * Exporter.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (from 1).
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$email = self::clean_email( $email );
		$user  = '' === $email ? false : get_user_by( 'email', $email );
		$items = array();
		$found = self::orders( $email, $page );
		foreach ( $found as $order ) {
			$buyer = self::is_buyer( $order, $email, $user );
			$date  = ARNSMESU_Events_Occurrences::get( (int) $order['occurrence_id'] );
			$data  = array(
				array(
					'name'  => __( 'Event', 'arn-smart-site-utilities-for-elementor' ),
					'value' => wp_strip_all_tags( get_the_title( (int) $order['event_id'] ) ),
				),
				array(
					'name'  => __( 'Date', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $date ? ARNSMESU_Events_Occurrences::label( $date ) : '',
				),
			);
			if ( $buyer ) {
				$data[] = array(
					'name'  => __( 'Order status', 'arn-smart-site-utilities-for-elementor' ),
					'value' => (string) $order['status'],
				);
				$data[] = array(
					'name'  => __( 'Total', 'arn-smart-site-utilities-for-elementor' ),
					'value' => (string) (float) $order['total'] . ' ' . (string) $order['currency'],
				);
				$data[] = array(
					'name'  => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
					'value' => (string) $order['buyer_name'],
				);
				$data[] = array(
					'name'  => __( 'E-mail', 'arn-smart-site-utilities-for-elementor' ),
					'value' => (string) $order['buyer_email'],
				);
				if ( '' !== (string) $order['buyer_phone'] ) {
					$data[] = array(
						'name'  => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
						'value' => (string) $order['buyer_phone'],
					);
				}
			}
			foreach ( ARNSMESU_Events_Tickets::for_order( (int) $order['id'] ) as $number => $ticket ) {
				if ( ! $buyer && strtolower( (string) $ticket['holder_email'] ) !== $email ) {
					continue;
				}
				$data[] = array(
					/* translators: %d: ticket number in the order. */
					'name'  => sprintf( __( 'Ticket %d', 'arn-smart-site-utilities-for-elementor' ), $number + 1 ),
					'value' => implode( ', ', array_filter( array( (string) $ticket['type_name'], (string) $ticket['holder_name'], (string) $ticket['holder_email'], (string) $ticket['status'], empty( $ticket['checked_in_utc'] ) ? '' : __( 'checked in', 'arn-smart-site-utilities-for-elementor' ) . ' ' . $ticket['checked_in_utc'] . ' UTC' ), 'strlen' ) ),
				);
			}
			$items[] = array(
				'group_id'    => 'arnvx-tickets',
				'group_label' => __( 'Event tickets', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-tk-order-' . (int) $order['id'],
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => count( $found ) < self::PER_PAGE,
		);
	}

	/**
	 * Eraser.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (from 1; erased orders leave the list, so every call reads the first page).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		$email   = self::clean_email( $email );
		$user    = '' === $email ? false : get_user_by( 'email', $email );
		$removed = false;
		$found   = self::orders( $email, 1, 'erasable' );
		foreach ( $found as $order ) {
			$erased  = self::is_buyer( $order, $email, $user ) ? self::anonymize( (int) $order['id'] ) : self::anonymize_holder( (int) $order['id'], $email );
			$removed = $erased || $removed;
		}
		$retained = (bool) self::orders( $email, 1, 'kept' );
		if ( $retained ) {
			self::defer( $email, $user );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $retained ? array( __( 'Tickets of events still to come were kept: they are the entry to the event. Their names and e-mail addresses are erased right after the event.', 'arn-smart-site-utilities-for-elementor' ) ) : array(),
			'done'           => count( $found ) < self::PER_PAGE,
		);
	}

	/**
	 * Erases the personal data of an order and its tickets (the eraser for a buyer, the
	 * retention jobs).
	 *
	 * @param int $order_id Order.
	 * @return bool Whether anything was erased.
	 */
	public static function anonymize( $order_id ) {
		global $wpdb;
		$now     = gmdate( 'Y-m-d H:i:s' );
		$orders  = $wpdb->query( $wpdb->prepare( "UPDATE %i SET buyer_name = '', buyer_email = '', buyer_phone = '', ip_hash = '', erase_after_event = 0, erased_gmt = %s, updated_gmt = %s WHERE id = %d AND erased_gmt IS NULL", ARNSMESU_Events_Schema::table( 'orders' ), $now, $now, (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$tickets = $wpdb->query( $wpdb->prepare( "UPDATE %i SET holder_name = '', holder_email = '', extra_fields = NULL, erase_after_event = 0, updated_gmt = %s WHERE order_id = %d AND ( holder_name <> '' OR holder_email <> '' OR extra_fields IS NOT NULL )", ARNSMESU_Events_Schema::table( 'tickets' ), $now, (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		ARNSMESU_Events_Orders::forget( $order_id );
		return (int) $orders > 0 || (int) $tickets > 0;
	}

	/**
	 * Erases a holder's own tickets of an order (name, e-mail address, fields); the buyer and
	 * the other tickets stay.
	 *
	 * @param int    $order_id Order.
	 * @param string $email    The holder's e-mail address ('' with $ticket_ids).
	 * @param int[]  $ticket_ids Tickets by id instead of by address (the deferred erasure).
	 * @return bool Whether anything was erased.
	 */
	public static function anonymize_holder( $order_id, $email, array $ticket_ids = array() ) {
		global $wpdb;
		$table = ARNSMESU_Events_Schema::table( 'tickets' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		if ( $ticket_ids ) {
			$ids  = array_map( 'intval', $ticket_ids );
			$done = $wpdb->query( $wpdb->prepare( "UPDATE %i SET holder_name = '', holder_email = '', extra_fields = NULL, erase_after_event = 0, updated_gmt = %s WHERE order_id = %d AND id IN ( " . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )', array_merge( array( $table, $now, (int) $order_id ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built here; own table.
		} else {
			$done = $wpdb->query( $wpdb->prepare( "UPDATE %i SET holder_name = '', holder_email = '', extra_fields = NULL, erase_after_event = 0, updated_gmt = %s WHERE order_id = %d AND holder_email = %s", $table, $now, (int) $order_id, (string) $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		return (int) $done > 0;
	}

	/**
	 * Marks the kept data of a person for erasure right after its date ends (a buyer's orders
	 * whole, a holder's own tickets) and schedules the job for the earliest end.
	 *
	 * @param string       $email E-mail address.
	 * @param WP_User|bool $user  Account of the address.
	 * @return void
	 */
	private static function defer( $email, $user ) {
		global $wpdb;
		$orders  = ARNSMESU_Events_Schema::table( 'orders' );
		$dates   = ARNSMESU_Events_Schema::table( 'occurrences' );
		$tickets = ARNSMESU_Events_Schema::table( 'tickets' );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$wpdb->query( $wpdb->prepare( "UPDATE %i o INNER JOIN %i d ON d.id = o.occurrence_id SET o.erase_after_event = 1 WHERE ( o.buyer_email = %s OR o.user_id = %d ) AND o.erased_gmt IS NULL AND o.status IN ( 'paid', 'free', 'pending' ) AND d.end_utc >= %s", $orders, $dates, $email, $user ? (int) $user->ID : -1, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		$wpdb->query( $wpdb->prepare( "UPDATE %i t INNER JOIN %i o ON o.id = t.order_id INNER JOIN %i d ON d.id = o.occurrence_id SET t.erase_after_event = 1 WHERE t.holder_email = %s AND o.status IN ( 'paid', 'free', 'pending' ) AND d.end_utc >= %s", $tickets, $orders, $dates, $email, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		ARNSMESU_Events_Retention::schedule_deferred();
	}

	/**
	 * Whether the person is the buyer of an order (its e-mail address or account).
	 *
	 * @param array        $order Order.
	 * @param string       $email E-mail address.
	 * @param WP_User|bool $user  Account of the address.
	 * @return bool
	 */
	private static function is_buyer( array $order, $email, $user ) {
		return ( '' !== $email && strtolower( (string) $order['buyer_email'] ) === $email ) || ( $user && (int) $order['user_id'] === (int) $user->ID );
	}

	/**
	 * An e-mail address as the tables keep it.
	 *
	 * @param string $email E-mail address.
	 * @return string
	 */
	private static function clean_email( $email ) {
		return strtolower( trim( (string) $email ) );
	}

	/**
	 * The orders of an e-mail address: the buyer's address, the account's orders, and the
	 * orders of tickets that name it.
	 *
	 * @param string $email E-mail address (cleaned).
	 * @param int    $page  Page (from 1).
	 * @param string $which all (the exporter); erasable (not erased yet, and its date has
	 *                      ended or it holds no valid ticket); kept (not erased, a valid or
	 *                      held ticket of a date still to come).
	 * @return array[]
	 */
	private static function orders( $email, $page, $which = 'all' ) {
		global $wpdb;
		if ( '' === $email || ! ARNSMESU_Events_Schema::ready() ) {
			return array();
		}
		$user   = get_user_by( 'email', $email );
		$where  = '( o.buyer_email = %s OR o.user_id = %d OR o.id IN ( SELECT t.order_id FROM %i t WHERE t.holder_email = %s ) )';
		$values = array( ARNSMESU_Events_Schema::table( 'orders' ), ARNSMESU_Events_Schema::table( 'occurrences' ), $email, $user ? (int) $user->ID : -1, ARNSMESU_Events_Schema::table( 'tickets' ), $email );
		$live   = "o.status IN ( 'paid', 'free', 'pending' ) AND d.end_utc >= %s";
		if ( 'erasable' === $which ) {
			$where   .= ' AND o.erased_gmt IS NULL AND NOT ( d.id IS NOT NULL AND ' . $live . ' )';
			$values[] = gmdate( 'Y-m-d H:i:s' );
		} elseif ( 'kept' === $which ) {
			$where   .= ' AND o.erased_gmt IS NULL AND ' . $live;
			$values[] = gmdate( 'Y-m-d H:i:s' );
		}
		$values[] = self::PER_PAGE;
		$values[] = ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT o.* FROM %i o LEFT JOIN %i d ON d.id = o.occurrence_id WHERE ' . $where . ' ORDER BY o.id ASC LIMIT %d OFFSET %d', $values ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above; own tables.
	}
}
