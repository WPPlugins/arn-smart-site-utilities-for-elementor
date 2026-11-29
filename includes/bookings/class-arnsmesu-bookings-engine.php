<?php
/**
 * Bookings: the one write path for booking a time.
 *
 * Every writer — the visitor's booking form, the admin screen, an importer and
 * the payment return — books through reserve() or join(), so they share one
 * lock and one conflict rule:
 * - a new time on resources: each resource's lock is taken in id order
 *   (MySQL GET_LOCK; when that is not available, one INSERT IGNORE row in the
 *   locks table), the occupancy rows that overlap the blocked range (buffers
 *   included) are read, and the booking is written only while fewer than the
 *   resource's identical units are busy at the same moment;
 * - a seat in an existing session (group class): one conditional UPDATE
 *   (seats_taken + n while it stays within seats_capacity), the Delivery Slots
 *   pattern.
 *
 * A pending booking holds its place until hold_until_utc (payment) or, with no
 * hold time, until staff confirm or cancel it; an expired hold is free. Its
 * order placed at the checkout makes a payment hold last at least HOLD_MINUTES
 * more, once (extend_hold()), so a payment on its way keeps the time.
 * A seat taken in a session with a payment to make (pay_state "pending") is
 * held the same way for HOLD_MINUTES from the moment it was taken
 * (attendees.created_gmt), and its order placed keeps it held as a booking's
 * (attendees.seat_hold_utc, extend_seat_hold()): it counts while the hold
 * lasts or once it is paid, and its confirmation waits for the payment
 * (place_confirmed). Its hold ran out when both moments passed. This plugin
 * keeps no job for that: the next join() of the session gives an expired
 * seat back first, and the visitor's lists count it as free.
 * A payment that arrives after its place was let go (a second try after a
 * failed payment, a late payment of a cancelled order) books the place again
 * (restore()): the same time when it is still free, else marked as a conflict
 * for staff, as confirm() does for a late payment.
 * Every write takes a context (source, notify, run); listeners send nothing
 * when notify is false, and an import never notifies.
 *
 * A programme session (import_source "program", ARNSMESU_Bookings_Classes)
 * stays open when its last person leaves: only that person's place is
 * cancelled. A visitor's seat (source "front") is taken only in a session
 * whose time is inside the site's hours (a closing day added after the
 * session was opened closes it to new people).
 *
 * Stays and rentals (4.0.0-d, konaklama-d/PLAN.md d1 and d12): a service booked
 * by the night or the day (services.unit) goes through reserve() too, under the
 * same locks and occupancy rule, on its unit instead of the Calendar; its caller
 * (ARNSMESU_Bookings_Stay::book()) gives the check-in and check-out moments, the
 * occupied range (buffer days included), the price from the rates and the
 * stay's columns of the place. The session is the party's own (its seats are
 * the guests), and a visitor's dates are checked with
 * ARNSMESU_Bookings_Stay_Availability::offered(). A stay request (the site's
 * stay mode "request") is a pending booking marked as a request and held for
 * the module's request_hold_hours; staff accept() or decline() it. This plugin
 * keeps no job for it either: a request whose hold ran out frees its unit at
 * once (busy()), and accept() or expire_requests() (the stays screen) close it.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Engine {

	/** Seconds one request waits for a resource lock. */
	const LOCK_WAIT = 5;

	/** Minutes a pending booking with a payment holds its place. */
	const HOLD_MINUTES = 15;

	/** Seconds after which a fallback lock row is taken as abandoned. */
	const LOCK_ROW_SECONDS = 30;

	/** Sources a write may come from. */
	const SOURCES = array( 'front', 'admin', 'import' );

	/** Sales channels of a booking (konaklama-d/PLAN.md H-11, the same as ARN Smart Vendix's); source stays the engine's own. */
	const CHANNELS = array( 'direct', 'airbnb', 'booking_com', 'other' );

	/** Most requests expire_requests() closes in one call. */
	const REQUESTS_BATCH = 50;

	/**
	 * Books a new time on one or more resources (this plugin passes its one
	 * Calendar for an appointment, the unit for a stay).
	 *
	 * @param array $request {
	 *     @type int    $service_id     Service.
	 *     @type int[]  $resource_ids   Resources the booking occupies (the first is the main one).
	 *     @type int    $start          Start, UTC timestamp.
	 *     @type int    $end            End, UTC timestamp (0: the service's, ARNSMESU_Bookings_Classes::end(); a stay must give it).
	 *     @type int    $block_start    Start of the occupied range (0: start - the service's buffer before).
	 *     @type int    $block_end      End of the occupied range (0: end + the service's buffer after).
	 *     @type int    $client_id      Client (0 for a block without a person).
	 *     @type int    $seats          Seats the first attendee takes (a stay: its guests).
	 *     @type string $status         pending|confirmed.
	 *     @type bool   $hold           A pending booking holds its place for hold_minutes (a payment, a request).
	 *     @type int    $hold_minutes   Minutes of the hold (0: HOLD_MINUTES, the payment's).
	 *     @type bool   $request        A stay request staff accept or decline: pending and held.
	 *     @type bool   $allow_conflict Import only: write a conflicting booking and mark it.
	 *     @type array  $import         Import only: source, id, run, hash.
	 *     @type float  $price          Price of the place (null: the service's price × seats).
	 *     @type array  $place          Stay columns of the place (place_columns()).
	 *     @type string $channel        Sales channel (CHANNELS).
	 *     @type string $external_ref   Booking number at the channel.
	 * }
	 * @param array $context source, notify, run.
	 * @return array|WP_Error booking_id, attendee_id, token (raw, for the visitor's link; never stored), conflict.
	 */
	public static function reserve( array $request, array $context = array() ) {
		global $wpdb;

		$context = self::context( $context );
		$request = array_merge(
			array(
				'service_id'     => 0,
				'resource_ids'   => array(),
				'start'          => 0,
				'end'            => 0,
				'block_start'    => 0,
				'block_end'      => 0,
				'client_id'      => 0,
				'seats'          => 1,
				'status'         => 'confirmed',
				'hold'           => false,
				'hold_minutes'   => 0,
				'request'        => false,
				'allow_conflict' => false,
				'import'         => array(),
				'price'          => null,
				'place'          => array(),
				'channel'        => 'direct',
				'external_ref'   => '',
			),
			$request
		);
		if ( $request['request'] ) {
			$request['status'] = 'pending';
			$request['hold']   = true;
		}

		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return new WP_Error( 'bookings_not_ready', __( 'Bookings are not set up yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$service = self::service( (int) $request['service_id'] );
		if ( null === $service ) {
			return new WP_Error( 'bookings_service', __( 'This service cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$ids       = array_values( array_unique( array_filter( array_map( 'absint', (array) $request['resource_ids'] ) ) ) );
		$resources = self::resources( $ids );
		if ( ! $ids || count( $resources ) !== count( $ids ) ) {
			return new WP_Error( 'bookings_resource', __( 'This time cannot be booked with the chosen staff or room.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$status = in_array( $request['status'], array( 'pending', 'confirmed' ), true ) ? $request['status'] : 'confirmed';
		$seats  = max( 1, (int) $request['seats'] );
		// A stay's session is its party's own: its seats are the guests (the unit's limits are checked by its caller).
		$stay   = 'slot' !== (string) $service['unit'];
		$places = $stay ? $seats : max( 1, (int) $service['capacity'] );
		if ( $seats > $places ) {
			return new WP_Error( 'bookings_seats', __( 'Not that many places are offered for this service.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$start       = (int) $request['start'];
		$zone        = self::zone_for( $resources[ $ids[0] ] );
		$end         = (int) $request['end'] > 0 ? (int) $request['end'] : ARNSMESU_Bookings_Classes::end( $service, $start, $zone );
		$block_start = (int) $request['block_start'] > 0 ? (int) $request['block_start'] : $start - (int) $service['buffer_before'] * MINUTE_IN_SECONDS;
		$block_end   = (int) $request['block_end'] > 0 ? (int) $request['block_end'] : $end + (int) $service['buffer_after'] * MINUTE_IN_SECONDS;
		if ( $start <= 0 || $end <= $start || $block_start > $start || $block_end < $end || ( $stay && (int) $request['end'] <= 0 ) ) {
			return new WP_Error( 'bookings_time', __( 'This time cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'front' === $context['source'] && ! self::offered( $service, $resources, $ids, $start, $end, $zone ) ) {
			return new WP_Error( 'bookings_time', __( 'This time cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$locks = self::lock( $ids );
		if ( is_wp_error( $locks ) ) {
			return $locks;
		}

		try {
			$conflict = false;
			foreach ( $resources as $id => $resource ) {
				$busy = self::busy( $id, $block_start, $block_end );
				if ( ARNSMESU_Bookings_Time::max_overlap( $busy, $block_start, $block_end ) >= max( 1, (int) $resource['quantity'] ) ) {
					$conflict = true;
					break;
				}
			}
			$may_conflict = 'import' === $context['source'] && ! empty( $request['allow_conflict'] );
			if ( $conflict && ! $may_conflict ) {
				return new WP_Error( 'bookings_taken', __( 'This time has just been booked. Please choose another time.', 'arn-smart-site-utilities-for-elementor' ) );
			}

			$now     = gmdate( 'Y-m-d H:i:s' );
			$import  = self::import_columns( $request['import'], $context );
			$minutes = (int) $request['hold_minutes'] > 0 ? (int) $request['hold_minutes'] : self::HOLD_MINUTES;
			$booking = array_merge(
				array(
					'service_id'     => (int) $service['id'],
					'start_utc'      => gmdate( 'Y-m-d H:i:s', $start ),
					'end_utc'        => gmdate( 'Y-m-d H:i:s', $end ),
					'start_local'    => self::local( $start, $zone ),
					'end_local'      => self::local( $end, $zone ),
					'timezone'       => $zone->getName(),
					'seats_capacity' => $places,
					'seats_taken'    => $seats,
					'status'         => $status,
					'hold_until_utc' => ( 'pending' === $status && $request['hold'] ) ? gmdate( 'Y-m-d H:i:s', time() + $minutes * MINUTE_IN_SECONDS ) : null,
					'request'        => $request['request'] ? 1 : 0,
					'source'         => $context['source'],
					'channel'        => in_array( $request['channel'], self::CHANNELS, true ) ? $request['channel'] : 'direct',
					'external_ref'   => substr( sanitize_text_field( (string) $request['external_ref'] ), 0, 64 ),
					'conflict'       => $conflict ? 1 : 0,
					'created_by'     => get_current_user_id(),
					'created_gmt'    => $now,
					'updated_gmt'    => $now,
				),
				$import
			);
			if ( false === $wpdb->insert( ARNSMESU_Bookings_Schema::table( 'bookings' ), $booking ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				return self::write_failed();
			}
			$booking_id = (int) $wpdb->insert_id;

			foreach ( $ids as $id ) {
				$row = array(
					'booking_id'      => $booking_id,
					'resource_id'     => $id,
					'block_start_utc' => gmdate( 'Y-m-d H:i:s', $block_start ),
					'block_end_utc'   => gmdate( 'Y-m-d H:i:s', $block_end ),
				);
				if ( false === $wpdb->insert( ARNSMESU_Bookings_Schema::table( 'booking_resources' ), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
					self::remove_booking( $booking_id );
					return self::write_failed();
				}
			}

			$place = self::place_columns( (array) $request['place'] );
			if ( null !== $request['price'] ) {
				$place['price'] = max( 0, round( (float) $request['price'], 4 ) );
			}
			$attendee = self::add_attendee( $booking_id, (int) $request['client_id'], $seats, $service, $context, $request['import'], false, $place );
			if ( is_wp_error( $attendee ) ) {
				self::remove_booking( $booking_id );
				return $attendee;
			}
		} finally {
			self::unlock( $locks );
		}

		do_action( 'arnsmesu_bookings_booked', $booking_id, $attendee['id'], $context );

		return array(
			'booking_id'  => $booking_id,
			'attendee_id' => $attendee['id'],
			'token'       => $attendee['token'],
			'conflict'    => $conflict,
		);
	}

	/**
	 * Adds a person to an existing session (group class, shared tour) while seats are left.
	 *
	 * Seats whose payment hold ran out are given back first. A visitor (source
	 * "front") joins only a session whose time is inside the site's hours. A
	 * seat with a payment to make ($hold) is written with the payment state
	 * "pending": it is held for HOLD_MINUTES (longer once its order is placed,
	 * extend_seat_hold()), and its confirmation follows its payment (confirm_place()).
	 *
	 * @param int   $booking_id Session.
	 * @param int   $client_id  Client.
	 * @param int   $seats      Seats taken.
	 * @param array $context    source, notify, run.
	 * @param bool  $hold       The seat waits for its payment.
	 * @return array|WP_Error attendee_id and token.
	 */
	public static function join( $booking_id, $client_id, $seats = 1, array $context = array(), $hold = false ) {
		global $wpdb;

		$context    = self::context( $context );
		$booking_id = (int) $booking_id;
		$seats      = max( 1, (int) $seats );
		$table      = ARNSMESU_Bookings_Schema::table( 'bookings' );
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return new WP_Error( 'bookings_not_ready', __( 'Bookings are not set up yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'front' === $context['source'] && ! self::open_to_visitors( $booking_id ) ) {
			return new WP_Error( 'bookings_full', __( 'There are no places left in this session.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		self::release_expired_seats( $booking_id );

		$taken = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic seat count on the own table.
			$wpdb->prepare(
				'UPDATE %i SET seats_taken = seats_taken + %d, updated_gmt = %s WHERE id = %d AND status = %s AND start_utc > %s AND seats_taken + %d <= seats_capacity',
				$table,
				$seats,
				gmdate( 'Y-m-d H:i:s' ),
				$booking_id,
				'confirmed',
				gmdate( 'Y-m-d H:i:s' ),
				$seats
			)
		);
		if ( 1 !== $taken ) {
			return new WP_Error( 'bookings_full', __( 'There are no places left in this session.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$booking = $wpdb->get_row( $wpdb->prepare( 'SELECT service_id FROM %i WHERE id = %d', $table, $booking_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$service = $booking ? self::service( (int) $booking['service_id'], false ) : null;
		$added   = null === $service ? self::write_failed() : self::add_attendee( $booking_id, (int) $client_id, $seats, $service, $context, array(), $hold );
		if ( is_wp_error( $added ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET seats_taken = seats_taken - %d WHERE id = %d AND seats_taken >= %d', $table, $seats, $booking_id, $seats ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Gives the seats back.
			return $added;
		}

		do_action( 'arnsmesu_bookings_joined', $booking_id, $added['id'], $context );

		return array(
			'attendee_id' => $added['id'],
			'token'       => $added['token'],
		);
	}

	/**
	 * Confirms a pending booking (its payment arrived, or staff accepted it).
	 *
	 * Under the resources' locks: while the hold lasts the time is still its own;
	 * after the hold ran out the time is checked again, and when another booking
	 * took it meanwhile the booking is still confirmed (the money is taken) but
	 * marked as a conflict for staff to solve.
	 *
	 * @param int   $booking_id Booking.
	 * @param array $context    source, notify, run.
	 * @return true|WP_Error
	 */
	public static function confirm( $booking_id, array $context = array() ) {
		global $wpdb;
		$context    = self::context( $context );
		$booking_id = (int) $booking_id;
		$table      = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$blocks     = $wpdb->get_results( $wpdb->prepare( 'SELECT resource_id, block_start_utc, block_end_utc FROM %i WHERE booking_id = %d', ARNSMESU_Bookings_Schema::table( 'booking_resources' ), $booking_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.

		$locks = self::lock( array_map( 'intval', wp_list_pluck( (array) $blocks, 'resource_id' ) ) );
		if ( is_wp_error( $locks ) ) {
			return $locks;
		}
		try {
			$booking = $wpdb->get_row( $wpdb->prepare( 'SELECT status, hold_until_utc FROM %i WHERE id = %d', $table, $booking_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read under the lock.
			if ( ! $booking ) {
				return new WP_Error( 'bookings_missing', __( 'This booking no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			if ( 'confirmed' === $booking['status'] ) {
				return true;
			}
			if ( 'pending' !== $booking['status'] ) {
				return new WP_Error( 'bookings_state', __( 'This booking cannot be confirmed any more.', 'arn-smart-site-utilities-for-elementor' ) );
			}

			$conflict = false;
			$expired  = null !== $booking['hold_until_utc'] && strtotime( $booking['hold_until_utc'] . ' UTC' ) <= time();
			if ( $expired ) {
				foreach ( (array) $blocks as $block ) {
					$from     = strtotime( $block['block_start_utc'] . ' UTC' );
					$to       = strtotime( $block['block_end_utc'] . ' UTC' );
					$quantity = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT quantity FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'resources' ), (int) $block['resource_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read under the lock.
					if ( ARNSMESU_Bookings_Time::max_overlap( self::busy( (int) $block['resource_id'], $from, $to, $booking_id ), $from, $to ) >= max( 1, $quantity ) ) {
						$conflict = true;
					}
				}
			}

			$changed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$wpdb->prepare(
					'UPDATE %i SET status = %s, hold_until_utc = NULL, conflict = GREATEST( conflict, %d ), updated_gmt = %s WHERE id = %d AND status = %s',
					$table,
					'confirmed',
					$conflict ? 1 : 0,
					gmdate( 'Y-m-d H:i:s' ),
					$booking_id,
					'pending'
				)
			);
		} finally {
			self::unlock( $locks );
		}

		// A place cancelled meanwhile (it takes no lock) may have cancelled the emptied booking.
		if ( 1 !== $changed ) {
			return new WP_Error( 'bookings_state', __( 'This booking cannot be confirmed any more.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		do_action( 'arnsmesu_bookings_status_changed', $booking_id, 'pending', 'confirmed', $context );
		return true;
	}

	/**
	 * A seat that waited for its payment in a confirmed session was paid: its
	 * own confirmation follows now (the event arnsmesu_bookings_place_confirmed).
	 *
	 * @param int   $attendee_id Attendee.
	 * @param array $context     source, notify, run.
	 * @return void
	 */
	public static function confirm_place( $attendee_id, array $context = array() ) {
		global $wpdb;
		$context = self::context( $context );
		$booking = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT booking_id FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'attendees' ), (int) $attendee_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $booking ) {
			do_action( 'arnsmesu_bookings_place_confirmed', $booking, (int) $attendee_id, $context );
		}
	}

	/**
	 * Books a place again whose payment arrived after it was let go (a second
	 * try after a failed payment, a late payment of a cancelled order). Under the
	 * booking's resource locks: in a session that is still confirmed the place
	 * takes its seats back with join()'s conditional seat update; a cancelled
	 * booking is confirmed again while its time is still free. When the seats or
	 * the time are gone the place is booked all the same (the money is taken)
	 * and its booking is marked as a conflict for staff to solve, as confirm()
	 * does for a late payment. A place whose appointment has started is not
	 * booked again.
	 *
	 * @param int   $attendee_id Attendee (cancelled).
	 * @param array $context     source, notify, run.
	 * @return string|WP_Error "booked" (free again) or "conflict" (marked for staff).
	 */
	public static function restore( $attendee_id, array $context = array() ) {
		global $wpdb;
		$context = self::context( $context );
		$table   = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$people  = ARNSMESU_Bookings_Schema::table( 'attendees' );
		$place   = $wpdb->get_row( $wpdb->prepare( 'SELECT a.booking_id, a.seats, a.status, b.start_utc FROM %i a INNER JOIN %i b ON b.id = a.booking_id WHERE a.id = %d', $people, $table, (int) $attendee_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		if ( ! $place || 'cancelled' !== $place['status'] ) {
			return new WP_Error( 'bookings_state', __( 'This place is not cancelled.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( strtotime( $place['start_utc'] . ' UTC' ) <= time() ) {
			return new WP_Error( 'bookings_past', __( 'This appointment has already started.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$booking_id = (int) $place['booking_id'];
		$seats      = max( 1, (int) $place['seats'] );
		$blocks     = $wpdb->get_results( $wpdb->prepare( 'SELECT resource_id, block_start_utc, block_end_utc FROM %i WHERE booking_id = %d', ARNSMESU_Bookings_Schema::table( 'booking_resources' ), $booking_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$locks      = self::lock( array_map( 'intval', wp_list_pluck( (array) $blocks, 'resource_id' ) ) );
		if ( is_wp_error( $locks ) ) {
			return $locks;
		}
		try {
			$now    = gmdate( 'Y-m-d H:i:s' );
			$before = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $table, $booking_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read under the lock.
			$back   = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_gmt = %s WHERE id = %d AND status = %s', $people, 'booked', $now, (int) $attendee_id, 'cancelled' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the condition is the claim.
			if ( 1 !== $back ) {
				return new WP_Error( 'bookings_state', __( 'This place is not cancelled.', 'arn-smart-site-utilities-for-elementor' ) );
			}

			$conflict = false;
			if ( 'confirmed' === $before ) {
				$conflict = 1 !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET seats_taken = seats_taken + %d, updated_gmt = %s WHERE id = %d AND status = %s AND seats_taken + %d <= seats_capacity', $table, $seats, $now, $booking_id, 'confirmed', $seats ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic seat count, under the lock.
				if ( $conflict ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE %i SET seats_taken = seats_taken + %d, conflict = 1, updated_gmt = %s WHERE id = %d', $table, $seats, $now, $booking_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, under the lock.
				}
			} else {
				foreach ( (array) $blocks as $block ) {
					$from     = strtotime( $block['block_start_utc'] . ' UTC' );
					$to       = strtotime( $block['block_end_utc'] . ' UTC' );
					$quantity = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT quantity FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'resources' ), (int) $block['resource_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read under the lock.
					if ( ARNSMESU_Bookings_Time::max_overlap( self::busy( (int) $block['resource_id'], $from, $to, $booking_id ), $from, $to ) >= max( 1, $quantity ) ) {
						$conflict = true;
					}
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, hold_until_utc = NULL, seats_taken = seats_taken + %d, conflict = GREATEST( conflict, %d ), updated_gmt = %s WHERE id = %d', $table, 'confirmed', $seats, $conflict ? 1 : 0, $now, $booking_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, under the lock.
			}
		} finally {
			self::unlock( $locks );
		}

		if ( 'confirmed' === $before ) {
			do_action( 'arnsmesu_bookings_place_confirmed', $booking_id, (int) $attendee_id, $context );
		} else {
			do_action( 'arnsmesu_bookings_status_changed', $booking_id, $before, 'confirmed', $context );
		}
		return $conflict ? 'conflict' : 'booked';
	}

	/* Stay requests ----------------------------------------------------------------- */

	/**
	 * Staff accept a stay request: it is confirmed through confirm() (under the
	 * locks). A request whose hold has run out is closed instead (its unit may
	 * be someone else's by now), and the visitor is asked to choose other dates.
	 *
	 * @param int   $booking_id Booking.
	 * @param array $context    source, notify, run.
	 * @return true|WP_Error bookings_state, bookings_expired or confirm()'s errors.
	 */
	public static function accept( $booking_id, array $context = array() ) {
		global $wpdb;
		$context    = self::context( $context );
		$booking_id = (int) $booking_id;
		$row        = $wpdb->get_row( $wpdb->prepare( 'SELECT status, request, hold_until_utc FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'bookings' ), $booking_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $row || 1 !== (int) $row['request'] || 'pending' !== $row['status'] ) {
			return new WP_Error( 'bookings_state', __( 'This request is no longer waiting for an answer.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( null !== $row['hold_until_utc'] && strtotime( $row['hold_until_utc'] . ' UTC' ) <= time() ) {
			self::close_request( $booking_id, 'expired', '', $context, time() );
			return new WP_Error( 'bookings_expired', __( 'This request ran out before it was accepted, so the guest was asked to choose other dates.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return self::confirm( $booking_id, $context );
	}

	/**
	 * Staff decline a stay request: it is cancelled and its unit is free again
	 * (the event arnsmesu_bookings_request_declined carries the reason).
	 *
	 * @param int    $booking_id Booking.
	 * @param string $reason     Reason for the guest ('' for none).
	 * @param array  $context    source, notify, run.
	 * @return true|WP_Error
	 */
	public static function decline( $booking_id, $reason = '', array $context = array() ) {
		$context = self::context( $context );
		$reason  = mb_substr( trim( sanitize_textarea_field( (string) $reason ) ), 0, 500 );
		$closed  = self::close_request( (int) $booking_id, 'declined', $reason, $context, time() );
		return is_wp_error( $closed ) ? $closed : true;
	}

	/**
	 * Closes the stay requests whose hold has run out (the stays screen calls it;
	 * this plugin keeps no job): each is cancelled under its lock with the event
	 * arnsmesu_bookings_request_expired. Their units were free from the moment
	 * the hold ran out (busy()).
	 *
	 * @param int|null $now Current UTC timestamp (tests).
	 * @return int Requests closed.
	 */
	public static function expire_requests( $now = null ) {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return 0;
		}
		$moment  = null === $now ? time() : (int) $now;
		$context = self::context(
			array(
				'source' => 'admin',
				'notify' => true,
			)
		);
		$ids     = (array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; must not come from a cache.
			$wpdb->prepare(
				'SELECT id FROM %i WHERE status = %s AND request = 1 AND hold_until_utc IS NOT NULL AND hold_until_utc <= %s ORDER BY hold_until_utc ASC, id ASC LIMIT %d',
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				'pending',
				gmdate( 'Y-m-d H:i:s', $moment ),
				self::REQUESTS_BATCH
			)
		);
		$closed  = 0;
		foreach ( $ids as $id ) {
			if ( ! is_wp_error( self::close_request( (int) $id, 'expired', '', $context, $moment ) ) ) {
				++$closed;
			}
		}
		return $closed;
	}

	/**
	 * Cancels a stay request that is still waiting, under its resources' locks:
	 * the booking and its booked places are cancelled, its unit is free again.
	 * Each place gets the event arnsmesu_bookings_request_declined (with the
	 * reason) or arnsmesu_bookings_request_expired.
	 *
	 * @param int    $booking_id Booking.
	 * @param string $why        declined, or expired (only when its hold ran out by $now).
	 * @param string $reason     Reason staff wrote ('' for none).
	 * @param array  $context    Write context (normalised).
	 * @param int    $now        Current UTC timestamp.
	 * @return int[]|WP_Error Attendees of the request.
	 */
	private static function close_request( $booking_id, $why, $reason, array $context, $now ) {
		global $wpdb;
		$table     = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$people    = ARNSMESU_Bookings_Schema::table( 'attendees' );
		$resources = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT resource_id FROM %i WHERE booking_id = %d', ARNSMESU_Bookings_Schema::table( 'booking_resources' ), (int) $booking_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.

		$locks = self::lock( $resources );
		if ( is_wp_error( $locks ) ) {
			return $locks;
		}
		try {
			$stamp = gmdate( 'Y-m-d H:i:s', (int) $now );
			if ( 'expired' === $why ) {
				$closed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, hold_until_utc = NULL, seats_taken = 0, updated_gmt = %s WHERE id = %d AND status = %s AND request = 1 AND hold_until_utc IS NOT NULL AND hold_until_utc <= %s', $table, 'cancelled', $stamp, (int) $booking_id, 'pending', $stamp ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, under the lock.
			} else {
				$closed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, hold_until_utc = NULL, seats_taken = 0, updated_gmt = %s WHERE id = %d AND status = %s AND request = 1', $table, 'cancelled', $stamp, (int) $booking_id, 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, under the lock.
			}
			if ( 1 !== $closed ) {
				return new WP_Error( 'bookings_state', __( 'This request is no longer waiting for an answer.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE booking_id = %d AND status = %s', $people, (int) $booking_id, 'booked' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read under the lock.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_gmt = %s WHERE booking_id = %d AND status = %s', $people, 'cancelled', $stamp, (int) $booking_id, 'booked' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, under the lock.
		} finally {
			self::unlock( $locks );
		}

		do_action( 'arnsmesu_bookings_status_changed', (int) $booking_id, 'pending', 'cancelled', $context );
		foreach ( $ids as $attendee_id ) {
			if ( 'expired' === $why ) {
				do_action( 'arnsmesu_bookings_request_expired', (int) $booking_id, $attendee_id, $context );
			} else {
				do_action( 'arnsmesu_bookings_request_declined', (int) $booking_id, $attendee_id, $reason, $context );
			}
		}
		return $ids;
	}

	/**
	 * Lets an unpaid place go (its order failed or was cancelled before payment).
	 * A paid place is never touched.
	 *
	 * @param int   $attendee_id Attendee.
	 * @param array $context     source, notify, run.
	 * @return bool Whether the place was let go.
	 */
	public static function release_unpaid( $attendee_id, array $context = array() ) {
		return self::cancel_attendee( $attendee_id, $context, true );
	}

	/**
	 * The order of a pending booking held for its payment was placed: its hold
	 * lasts at least HOLD_MINUTES from now, so nobody else books the time while
	 * the visitor pays at the payment provider (a card check, a wallet's page).
	 * Once only: never longer than twice HOLD_MINUTES after the booking was made,
	 * so placing the order again keeps nothing longer. A hold that ran out is not
	 * brought back (a late payment books the time again, restore()), a request or
	 * a confirmed booking is not touched and a longer hold is never shortened.
	 * The hold changes only from the value read (a conditional UPDATE).
	 *
	 * @param int      $booking_id Booking.
	 * @param int|null $now        Current UTC timestamp (tests).
	 * @return bool Whether the hold was made longer.
	 */
	public static function extend_hold( $booking_id, $now = null ) {
		global $wpdb;
		$table = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$now   = null === $now ? time() : (int) $now;
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT status, request, hold_until_utc, created_gmt FROM %i WHERE id = %d', $table, (int) $booking_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; must not come from a cache.
		if ( ! $row || 'pending' !== $row['status'] || (int) $row['request'] || null === $row['hold_until_utc'] ) {
			return false;
		}
		$held  = (int) strtotime( $row['hold_until_utc'] . ' UTC' );
		$until = min( $now + self::HOLD_MINUTES * MINUTE_IN_SECONDS, (int) strtotime( $row['created_gmt'] . ' UTC' ) + 2 * self::HOLD_MINUTES * MINUTE_IN_SECONDS );
		if ( $held <= $now || $until <= $held ) {
			return false;
		}
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET hold_until_utc = %s WHERE id = %d AND status = %s AND request = 0 AND hold_until_utc = %s', $table, gmdate( 'Y-m-d H:i:s', $until ), (int) $booking_id, 'pending', $row['hold_until_utc'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return (bool) $changed;
	}

	/**
	 * The order of a seat waiting for its payment in a session was placed: the seat
	 * is held by extend_hold()'s rule, at least HOLD_MINUTES from now, once only
	 * (never longer than twice HOLD_MINUTES after the seat was taken), never a hold
	 * that ran out (a late payment books the seat again, restore()) and never
	 * shorter. Its hold (attendees.seat_hold_utc) changes only from the value read
	 * (a conditional UPDATE), so join() letting the seat go at the same moment wins.
	 *
	 * @param int      $attendee_id Seat (attendee).
	 * @param int|null $now         Current UTC timestamp (tests).
	 * @return bool Whether the hold was made longer.
	 */
	public static function extend_seat_hold( $attendee_id, $now = null ) {
		global $wpdb;
		$people = ARNSMESU_Bookings_Schema::table( 'attendees' );
		$now    = null === $now ? time() : (int) $now;
		$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT status, pay_state, seat_hold_utc, created_gmt FROM %i WHERE id = %d', $people, (int) $attendee_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; must not come from a cache.
		if ( ! $row || 'booked' !== $row['status'] || 'pending' !== $row['pay_state'] ) {
			return false;
		}
		$taken = (int) strtotime( $row['created_gmt'] . ' UTC' );
		$held  = $taken + self::HOLD_MINUTES * MINUTE_IN_SECONDS;
		if ( null !== $row['seat_hold_utc'] ) {
			$held = max( $held, (int) strtotime( $row['seat_hold_utc'] . ' UTC' ) );
		}
		$until = min( $now + self::HOLD_MINUTES * MINUTE_IN_SECONDS, $taken + 2 * self::HOLD_MINUTES * MINUTE_IN_SECONDS );
		if ( $held <= $now || $until <= $held ) {
			return false;
		}
		if ( null === $row['seat_hold_utc'] ) {
			$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET seat_hold_utc = %s WHERE id = %d AND status = %s AND pay_state = %s AND seat_hold_utc IS NULL', $people, gmdate( 'Y-m-d H:i:s', $until ), (int) $attendee_id, 'booked', 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} else {
			$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET seat_hold_utc = %s WHERE id = %d AND status = %s AND pay_state = %s AND seat_hold_utc = %s', $people, gmdate( 'Y-m-d H:i:s', $until ), (int) $attendee_id, 'booked', 'pending', $row['seat_hold_utc'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		return (bool) $changed;
	}

	/**
	 * Cancels one place: the attendee is cancelled, the seats are given back and a
	 * session left empty is cancelled, so its time is free again; a session of
	 * the weekly programme stays open for others. Money is not touched (a refund
	 * is the store's decision).
	 *
	 * @param int   $attendee_id Attendee.
	 * @param array $context     source, notify, run.
	 * @param bool  $only_unpaid Only while nothing has been paid for the place.
	 * @return bool Whether the place was cancelled now.
	 */
	public static function cancel_attendee( $attendee_id, array $context = array(), $only_unpaid = false ) {
		global $wpdb;
		$context  = self::context( $context );
		$people   = ARNSMESU_Bookings_Schema::table( 'attendees' );
		$bookings = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$now      = gmdate( 'Y-m-d H:i:s' );
		$row      = $wpdb->get_row( $wpdb->prepare( 'SELECT booking_id, seats FROM %i WHERE id = %d', $people, (int) $attendee_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $row ) {
			return false;
		}

		if ( $only_unpaid ) {
			$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_gmt = %s WHERE id = %d AND status = %s AND pay_state IN ( %s, %s )', $people, 'cancelled', $now, (int) $attendee_id, 'booked', 'none', 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the condition keeps a paid place.
		} else {
			$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_gmt = %s WHERE id = %d AND status = %s', $people, 'cancelled', $now, (int) $attendee_id, 'booked' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		if ( 1 !== $changed ) {
			return false;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET seats_taken = GREATEST( seats_taken, %d ) - %d, updated_gmt = %s WHERE id = %d', $bookings, (int) $row['seats'], (int) $row['seats'], $now, (int) $row['booking_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$before  = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT status FROM %i WHERE id = %d', $bookings, (int) $row['booking_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$emptied = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, hold_until_utc = NULL, updated_gmt = %s WHERE id = %d AND seats_taken = 0 AND status IN ( %s, %s ) AND ( import_source IS NULL OR import_source <> %s )', $bookings, 'cancelled', $now, (int) $row['booking_id'], 'pending', 'confirmed', 'program' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.

		do_action( 'arnsmesu_bookings_cancelled', (int) $row['booking_id'], (int) $attendee_id, $context );
		if ( 1 === $emptied ) {
			do_action( 'arnsmesu_bookings_status_changed', (int) $row['booking_id'], $before, 'cancelled', $context );
		}
		return true;
	}

	/**
	 * Occupied blocks of one resource that overlap [from, to).
	 *
	 * Confirmed and completed bookings occupy; a pending one occupies while its
	 * hold lasts or, with no hold time, until staff decide; cancelled ones do not.
	 *
	 * @param int $resource_id Resource.
	 * @param int $from        UTC timestamp.
	 * @param int $to          UTC timestamp.
	 * @param int $exclude     Booking left out (the one being checked again).
	 * @return array[] Rows with start and end (UTC timestamps).
	 */
	public static function busy( $resource_id, $from, $to, $exclude = 0 ) {
		$busy = self::busy_many( array( (int) $resource_id ), $from, $to, $exclude );
		return isset( $busy[ (int) $resource_id ] ) ? $busy[ (int) $resource_id ] : array();
	}

	/**
	 * Occupied blocks of several resources that overlap [from, to), in one query
	 * (a stay search over many units), with busy()'s rule.
	 *
	 * @param int[] $resource_ids Resources.
	 * @param int   $from         UTC timestamp.
	 * @param int   $to           UTC timestamp.
	 * @param int   $exclude      Booking left out.
	 * @return array<int,array[]> Resource id => rows with start and end (UTC timestamps); a free resource has no key.
	 */
	public static function busy_many( array $resource_ids, $from, $to, $exclude = 0 ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $resource_ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$now   = gmdate( 'Y-m-d H:i:s' );
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read under the resource lock; must not come from a cache.
			$wpdb->prepare(
				"SELECT r.resource_id, r.block_start_utc, r.block_end_utc FROM %i r INNER JOIN %i b ON b.id = r.booking_id
				WHERE r.resource_id IN ( {$marks} ) AND r.booking_id <> %d AND r.block_start_utc < %s AND r.block_end_utc > %s
				AND ( b.status IN ( %s, %s ) OR ( b.status = %s AND ( b.hold_until_utc IS NULL OR b.hold_until_utc > %s ) ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge(
					array(
						ARNSMESU_Bookings_Schema::table( 'booking_resources' ),
						ARNSMESU_Bookings_Schema::table( 'bookings' ),
					),
					$ids,
					array(
						(int) $exclude,
						gmdate( 'Y-m-d H:i:s', (int) $to ),
						gmdate( 'Y-m-d H:i:s', (int) $from ),
						'confirmed',
						'completed',
						'pending',
						$now,
					)
				)
			),
			ARRAY_A
		);

		$busy = array();
		foreach ( (array) $rows as $row ) {
			$busy[ (int) $row['resource_id'] ][] = array(
				'start' => strtotime( $row['block_start_utc'] . ' UTC' ),
				'end'   => strtotime( $row['block_end_utc'] . ' UTC' ),
			);
		}
		return $busy;
	}

	/**
	 * Writes one attendee row with a fresh management token (only its hash is stored).
	 *
	 * @param int   $booking_id Session.
	 * @param int   $client_id  Client.
	 * @param int   $seats      Seats.
	 * @param array $service    Service row.
	 * @param array $context    Write context.
	 * @param array $import     Import marks.
	 * @param bool  $hold       A seat held for its payment: payment state "pending".
	 * @param array $place      Stay columns of the place and its price (place_columns(); price
	 *                          replaces the service's price × seats).
	 * @return array|WP_Error id and token.
	 */
	private static function add_attendee( $booking_id, $client_id, $seats, array $service, array $context, array $import, $hold = false, array $place = array() ) {
		global $wpdb;
		$token = wp_generate_password( 32, false );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$row   = array_merge(
			$place,
			array(
				'booking_id'  => (int) $booking_id,
				'client_id'   => (int) $client_id,
				'seats'       => (int) $seats,
				'status'      => 'booked',
				'price'       => isset( $place['price'] ) ? (float) $place['price'] : (float) $service['price'] * (int) $seats,
				'pay_state'   => $hold ? 'pending' : 'none',
				'token_hash'  => hash( 'sha256', $token ),
				'created_gmt' => $now,
				'updated_gmt' => $now,
			),
			self::import_columns( $import, $context )
		);
		if ( false === $wpdb->insert( ARNSMESU_Bookings_Schema::table( 'attendees' ), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			return self::write_failed();
		}
		return array(
			'id'    => (int) $wpdb->insert_id,
			'token' => $token,
		);
	}

	/**
	 * Whether a visitor may book a time: a time slot is one of the start times
	 * the Calendar offers (ARNSMESU_Bookings_Availability::offered()); a trip
	 * takes a route's drive time inside the transfer rules (ARNSMESU_Bookings_Transfer::offered(),
	 * 4.0.0-d2); a stay keeps its unit's dates, times and rules (ARNSMESU_Bookings_Stay_Availability::offered()).
	 *
	 * @param array        $service   Service row.
	 * @param array[]      $resources Resource rows by id.
	 * @param int[]        $ids       Resource ids, the main one first.
	 * @param int          $start     UTC timestamp.
	 * @param int          $end       UTC timestamp.
	 * @param DateTimeZone $zone      Time zone of the booking.
	 * @return bool
	 */
	private static function offered( array $service, array $resources, array $ids, $start, $end, DateTimeZone $zone ) {
		if ( 'slot' === (string) $service['unit'] ) {
			return ARNSMESU_Bookings_Availability::offered( $service, $resources, $start, $zone );
		}
		if ( ARNSMESU_Bookings_Transfer::UNIT === (string) $service['unit'] ) {
			return ARNSMESU_Bookings_Transfer::offered( $service, $resources[ $ids[0] ], $start, $end );
		}
		return ARNSMESU_Bookings_Stay_Availability::offered( $service, $resources[ $ids[0] ], $start, $end );
	}

	/**
	 * The stay columns of a place (konaklama-d/PLAN.md sections 3 and 8), cleaned:
	 * guests, the stored price breakdown and its totals, a free unit label. The
	 * columns of ARN Smart Vendix's transfers and groups (pickup and return
	 * locations, route, group) are written too when given (an import). Keys that
	 * are not given are left to the table's defaults.
	 *
	 * @param array $place adults, children, bags, price_lines (array or JSON), extras_total,
	 *                     fees_total, unit_label, pickup_location_id, return_location_id,
	 *                     route_id, group_id.
	 * @return array Columns.
	 */
	private static function place_columns( array $place ) {
		$columns = array();
		foreach ( array( 'adults', 'children', 'bags', 'pickup_location_id', 'return_location_id', 'route_id', 'group_id' ) as $key ) {
			if ( isset( $place[ $key ] ) ) {
				$columns[ $key ] = absint( $place[ $key ] );
			}
		}
		foreach ( array( 'extras_total', 'fees_total' ) as $key ) {
			if ( isset( $place[ $key ] ) ) {
				$columns[ $key ] = max( 0, round( (float) $place[ $key ], 4 ) );
			}
		}
		if ( isset( $place['price_lines'] ) ) {
			$columns['price_lines'] = is_array( $place['price_lines'] ) ? wp_json_encode( $place['price_lines'] ) : (string) $place['price_lines'];
		}
		if ( isset( $place['unit_label'] ) ) {
			$columns['unit_label'] = mb_substr( sanitize_text_field( (string) $place['unit_label'] ), 0, 64 );
		}
		return $columns;
	}

	/**
	 * Gives back the seats of a session whose payment hold ran out (join() does
	 * it before it counts the seats, so an abandoned payment never keeps a seat;
	 * a seat whose order was placed keeps its order's hold, extend_seat_hold()).
	 *
	 * @param int $booking_id Session.
	 * @return void
	 */
	private static function release_expired_seats( $booking_id ) {
		global $wpdb;
		$ids = (array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; must not come from a cache.
			$wpdb->prepare(
				'SELECT id FROM %i WHERE booking_id = %d AND status = %s AND pay_state = %s AND created_gmt <= %s AND ( seat_hold_utc IS NULL OR seat_hold_utc <= %s )',
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				(int) $booking_id,
				'booked',
				'pending',
				gmdate( 'Y-m-d H:i:s', time() - self::HOLD_MINUTES * MINUTE_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		foreach ( $ids as $id ) {
			self::cancel_attendee(
				(int) $id,
				array(
					'source' => 'admin',
					'notify' => false,
				),
				true
			);
		}
	}

	/**
	 * Whether visitors may take a seat in a session: its time is inside the site's hours.
	 *
	 * @param int $booking_id Session.
	 * @return bool
	 */
	private static function open_to_visitors( $booking_id ) {
		global $wpdb;
		$session = $wpdb->get_row( $wpdb->prepare( 'SELECT id, start_utc, end_utc, start_local FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'bookings' ), (int) $booking_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $session ) {
			return false;
		}
		$memo = array();
		return ARNSMESU_Bookings_Classes::session_open( $session, $memo );
	}

	/**
	 * Takes the locks of the given resources in id order.
	 *
	 * @param int[] $ids Resource ids.
	 * @return array[]|WP_Error Held locks (kind and name).
	 */
	private static function lock( array $ids ) {
		global $wpdb;
		sort( $ids, SORT_NUMERIC );
		$held = array();
		foreach ( $ids as $id ) {
			$name = self::lock_name( $id );
			$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $name, self::LOCK_WAIT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock.
			if ( '1' === (string) $got ) {
				$held[] = array( 'get_lock', $name );
				continue;
			}
			if ( null === $got && self::lock_row( $name ) ) {
				$held[] = array( 'row', $name );
				continue;
			}
			self::unlock( $held );
			return new WP_Error( 'bookings_busy', __( 'Another booking is being made for this time. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $held;
	}

	/**
	 * Fallback lock: one row in the locks table, taken with INSERT IGNORE; an abandoned row is taken over.
	 *
	 * @param string $name Lock name.
	 * @return bool
	 */
	private static function lock_row( $name ) {
		global $wpdb;
		$table = ARNSMESU_Bookings_Schema::table( 'locks' );
		$until = time() + self::LOCK_WAIT;
		do {
			$now = gmdate( 'Y-m-d H:i:s' );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE name = %s AND expires_gmt < %s', $table, $name, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock.
			$taken = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( name, expires_gmt ) VALUES ( %s, %s )', $table, $name, gmdate( 'Y-m-d H:i:s', time() + self::LOCK_ROW_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock.
			if ( 1 === $taken ) {
				return true;
			}
			usleep( 100000 );
		} while ( time() < $until );
		return false;
	}

	/**
	 * Gives the held locks back.
	 *
	 * @param array[] $held Locks from lock().
	 */
	private static function unlock( array $held ) {
		global $wpdb;
		foreach ( array_reverse( $held ) as $lock ) {
			if ( 'get_lock' === $lock[0] ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock[1] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock.
			} else {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE name = %s', ARNSMESU_Bookings_Schema::table( 'locks' ), $lock[1] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock.
			}
		}
	}

	/**
	 * Lock name of a resource; GET_LOCK names are shared by the whole database server, so the site's database and prefix are part of it.
	 *
	 * @param int $id Resource id.
	 * @return string At most 64 characters.
	 */
	private static function lock_name( $id ) {
		global $wpdb;
		return 'arnvx_bk_' . substr( md5( DB_NAME . '|' . $wpdb->prefix ), 0, 12 ) . '_r' . (int) $id;
	}

	/**
	 * Removes a booking that could not be written completely.
	 *
	 * @param int $booking_id Booking.
	 */
	private static function remove_booking( $booking_id ) {
		global $wpdb;
		$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'booking_resources' ), array( 'booking_id' => (int) $booking_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'bookings' ), array( 'id' => (int) $booking_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/** @return WP_Error */
	private static function write_failed() {
		return new WP_Error( 'bookings_write', __( 'The booking could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * Active service row.
	 *
	 * @param int  $id          Service.
	 * @param bool $active_only Only an active service.
	 * @return array|null
	 */
	private static function service( $id, $active_only = true ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'services' ), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $row || ( $active_only && 'active' !== $row['status'] ) || (int) $row['duration'] < 1 ) {
			return null;
		}
		return $row;
	}

	/**
	 * Active resource rows by id.
	 *
	 * @param int[] $ids Resource ids.
	 * @return array[]
	 */
	private static function resources( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'active' AND id IN ( {$marks} )", array_merge( array( ARNSMESU_Bookings_Schema::table( 'resources' ) ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
		$by_id = array();
		foreach ( (array) $rows as $row ) {
			$by_id[ (int) $row['id'] ] = $row;
		}
		return $by_id;
	}

	/**
	 * Time zone of a booking: the main resource's own, else the site's (as ARNSMESU_Bookings_Calendar::zone()).
	 *
	 * @param array $resource Main resource row.
	 * @return DateTimeZone
	 */
	private static function zone_for( array $resource ) {
		$zone = ARNSMESU_Bookings_Time::zone( (string) $resource['timezone'] );
		return null === $zone ? wp_timezone() : $zone;
	}

	/**
	 * Local wall-clock time of a UTC timestamp.
	 *
	 * @param int          $time UTC timestamp.
	 * @param DateTimeZone $zone Time zone.
	 * @return string Y-m-d H:i:s
	 */
	private static function local( $time, DateTimeZone $zone ) {
		return ( new DateTimeImmutable( '@' . (int) $time ) )->setTimezone( $zone )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Import marks for a row (only in an import context).
	 *
	 * @param array $import  source, id, run, hash.
	 * @param array $context Write context.
	 * @return array
	 */
	private static function import_columns( array $import, array $context ) {
		if ( 'import' !== $context['source'] || empty( $import['source'] ) || ! isset( $import['id'] ) ) {
			return array();
		}
		return array(
			'import_source' => substr( sanitize_key( $import['source'] ), 0, 20 ),
			'import_id'     => substr( (string) $import['id'], 0, 64 ),
			'import_run'    => (int) $context['run'],
			'import_hash'   => isset( $import['hash'] ) ? substr( (string) $import['hash'], 0, 40 ) : null,
		);
	}

	/**
	 * Normalised write context; an import never notifies.
	 *
	 * @param array $context source, notify, run.
	 * @return array
	 */
	private static function context( array $context ) {
		$context = array_merge(
			array(
				'source' => 'front',
				'notify' => true,
				'run'    => 0,
			),
			$context
		);
		if ( ! in_array( $context['source'], self::SOURCES, true ) ) {
			$context['source'] = 'front';
		}
		$context['notify'] = 'import' !== $context['source'] && (bool) $context['notify'];
		$context['run']    = (int) $context['run'];
		return $context;
	}

	/* Group class sessions ---------------------------------------------------------- */

	/**
	 * Opens an empty session of a group service from the weekly program: a
	 * confirmed booking with no attendee and no seat taken, which visitors then
	 * join(). It holds its resources (the Calendar) like any booking. The key
	 * makes it once per program row and date: opening it again answers the
	 * same session, and an empty session cancelled for a closing day that is
	 * gone again opens again while its resources are free. A departure of several
	 * days ends on its last day (ARNSMESU_Bookings_Classes::end()).
	 *
	 * @param int    $service_id   Group service.
	 * @param int[]  $resource_ids Resources (the first is the main one).
	 * @param int    $start        Start, UTC timestamp.
	 * @param string $key          Program row and date ("<program id>:<Y-m-d>").
	 * @return int|WP_Error Booking id.
	 */
	public static function open_session( $service_id, array $resource_ids, $start, $key ) {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return new WP_Error( 'bookings_not_ready', __( 'Bookings are not set up yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$table   = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$service = self::service( (int) $service_id );
		$ids     = array_values( array_unique( array_filter( array_map( 'absint', $resource_ids ) ) ) );
		$found   = self::resources( $ids );
		if ( null === $service || ! $ids || count( $found ) !== count( $ids ) ) {
			return new WP_Error( 'bookings_service', __( 'This service cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$key = substr( (string) $key, 0, 64 );

		$locks = self::lock( $ids );
		if ( is_wp_error( $locks ) ) {
			return $locks;
		}
		try {
			$open = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status, seats_taken FROM %i WHERE import_source = %s AND import_id = %s', $table, 'program', $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read under the lock.
			if ( $open && ( 'cancelled' !== $open['status'] || 0 !== (int) $open['seats_taken'] ) ) {
				return (int) $open['id'];
			}
			$start       = (int) $start;
			$zone        = self::zone_for( $found[ $ids[0] ] );
			$end         = ARNSMESU_Bookings_Classes::end( $service, $start, $zone );
			$block_start = $start - (int) $service['buffer_before'] * MINUTE_IN_SECONDS;
			$block_end   = $end + (int) $service['buffer_after'] * MINUTE_IN_SECONDS;
			foreach ( $found as $id => $resource ) {
				$busy = self::busy( $id, $block_start, $block_end, $open ? (int) $open['id'] : 0 );
				if ( ARNSMESU_Bookings_Time::max_overlap( $busy, $block_start, $block_end ) >= max( 1, (int) $resource['quantity'] ) ) {
					return new WP_Error( 'bookings_taken', __( 'This time has just been booked. Please choose another time.', 'arn-smart-site-utilities-for-elementor' ) );
				}
			}
			if ( $open ) {
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, under the lock.
					$table,
					array(
						'status'      => 'confirmed',
						'conflict'    => 0,
						'updated_gmt' => gmdate( 'Y-m-d H:i:s' ),
					),
					array( 'id' => (int) $open['id'] )
				);
				return (int) $open['id'];
			}
			$now = gmdate( 'Y-m-d H:i:s' );
			$row = array(
				'service_id'     => (int) $service['id'],
				'start_utc'      => gmdate( 'Y-m-d H:i:s', $start ),
				'end_utc'        => gmdate( 'Y-m-d H:i:s', $end ),
				'start_local'    => self::local( $start, $zone ),
				'end_local'      => self::local( $end, $zone ),
				'timezone'       => $zone->getName(),
				'seats_capacity' => max( 1, (int) $service['capacity'] ),
				'seats_taken'    => 0,
				'status'         => 'confirmed',
				'source'         => 'admin',
				'created_by'     => get_current_user_id(),
				'import_source'  => 'program',
				'import_id'      => $key,
				'created_gmt'    => $now,
				'updated_gmt'    => $now,
			);
			if ( false === $wpdb->insert( $table, $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				return self::write_failed();
			}
			$booking_id = (int) $wpdb->insert_id;
			foreach ( $ids as $id ) {
				$link = array(
					'booking_id'      => $booking_id,
					'resource_id'     => $id,
					'block_start_utc' => gmdate( 'Y-m-d H:i:s', $block_start ),
					'block_end_utc'   => gmdate( 'Y-m-d H:i:s', $block_end ),
				);
				if ( false === $wpdb->insert( ARNSMESU_Bookings_Schema::table( 'booking_resources' ), $link ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
					self::remove_booking( $booking_id );
					return self::write_failed();
				}
			}
		} finally {
			self::unlock( $locks );
		}
		return $booking_id;
	}
}
