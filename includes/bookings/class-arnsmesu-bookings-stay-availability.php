<?php
/**
 * Bookings: free nights and days of stay and rental units (konaklama-d/PLAN.md d1, d2, H-3 and H-6).
 *
 * A unit is one resource whose identical units are its quantity ("Deluxe
 * double, 8 rooms"). A stay's session runs from its check-in moment to its
 * check-out moment (start_utc / end_utc), on the unit's local wall clock (its
 * own time zone, else the site's):
 * - night: check-in on a date at the unit's check-in time (its settings, else
 *   the site's, default 15:00), check-out on a later date at its check-out
 *   time (default 11:00); the nights are the check-in date and the dates up to
 *   the day before check-out, so a daylight saving change never adds or loses
 *   one, and a check-out and a check-in on the same day never overlap;
 * - day: pickup and return at the times the guest chooses, inside the site's
 *   opening hours of their dates (ARNSMESU_Bookings_Hours, the one calendar of
 *   this plugin); the days are counted on the wall clock in 24-hour steps, a
 *   return up to grace_minutes late counting no extra day.
 * The occupied range (booking_resources) runs on after check-out for the
 * unit's buffer_days (whole days, at the check-out time) and, for a day unit,
 * by the plan's buffers in minutes.
 *
 * A night or day is free while the occupancy rows that overlap it are fewer
 * than the unit's quantity: the engine's rule (ARNSMESU_Bookings_Engine::busy()
 * and ARNSMESU_Bookings_Time::max_overlap()), read fresh, never from a page
 * cache. A whole-day closing of the site (and one ARN Smart Vendix left on the
 * unit or its location) closes the nights and days it covers; no_checkin and
 * no_checkout dates close only the start or the end of a stay. The engine's
 * lock decides the last unit (ARNSMESU_Bookings_Engine::reserve()); offered()
 * is the engine's own check of a visitor's dates.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Stay_Availability {

	/** Most dates one calendar request covers. */
	const MAX_CALENDAR_DAYS = 93;

	/** Exception kinds that close the nights and days they cover (whole days only). */
	const CLOSING = array( 'off', 'holiday', 'block' );

	/* Ranges -------------------------------------------------------------------- */

	/**
	 * The session of a stay or rental for its dates.
	 *
	 * @param array $service  Service row (unit night or day).
	 * @param array $resource Resource row.
	 * @param array $dates    night: checkin and checkout (Y-m-d); day: pickup and return (Y-m-d H:i).
	 * @return array|WP_Error {
	 *     @type string   $unit        night or day.
	 *     @type string   $zone        Time zone name.
	 *     @type string   $checkin     Local date of the start (Y-m-d).
	 *     @type string   $checkout    Local date of the end (Y-m-d).
	 *     @type int      $count       Nights or days.
	 *     @type string[] $dates       Each night's date (the date it starts on) or each rental day's.
	 *     @type int      $start       Check-in or pickup, UTC timestamp.
	 *     @type int      $end         Check-out or return, UTC timestamp.
	 *     @type int      $block_start Start of the occupied range, UTC timestamp.
	 *     @type int      $block_end   End of the occupied range (buffers included), UTC timestamp.
	 *     @type string   $start_local Y-m-d H:i.
	 *     @type string   $end_local   Y-m-d H:i.
	 * }
	 */
	public static function range( array $service, array $resource, array $dates ) {
		$unit     = (string) $service['unit'];
		$zone     = ARNSMESU_Bookings_Calendar::zone( $resource );
		$settings = ARNSMESU_Bookings_Stay::settings( $resource );
		$wrong    = new WP_Error( 'bookings_dates', __( 'Please choose valid dates.', 'arn-smart-site-utilities-for-elementor' ) );

		if ( 'night' === $unit ) {
			$checkin  = self::date( isset( $dates['checkin'] ) ? $dates['checkin'] : '' );
			$checkout = self::date( isset( $dates['checkout'] ) ? $dates['checkout'] : '' );
			if ( '' === $checkin || '' === $checkout || $checkout <= $checkin ) {
				return $wrong;
			}
			$count = self::days_between( $checkin, $checkout );
			if ( $count > ARNSMESU_Bookings_Rates::MAX_NIGHTS ) {
				return $wrong;
			}
			$nights = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$nights[] = self::add_days( $checkin, $i );
			}
			$start = self::moment( $checkin, $settings['checkin'], $zone );
			$end   = self::moment( $checkout, $settings['checkout'], $zone );
			return array(
				'unit'        => 'night',
				'zone'        => $zone->getName(),
				'checkin'     => $checkin,
				'checkout'    => $checkout,
				'count'       => $count,
				'dates'       => $nights,
				'start'       => $start,
				'end'         => $end,
				'block_start' => $start,
				'block_end'   => self::moment( self::add_days( $checkout, (int) $settings['buffer_days'] ), $settings['checkout'], $zone ),
				'start_local' => $checkin . ' ' . $settings['checkin'],
				'end_local'   => $checkout . ' ' . $settings['checkout'],
			);
		}

		if ( 'day' === $unit ) {
			$pickup = self::local_minute( isset( $dates['pickup'] ) ? $dates['pickup'] : '', $zone );
			$return = self::local_minute( isset( $dates['return'] ) ? $dates['return'] : '', $zone );
			if ( null === $pickup || null === $return || $return <= $pickup ) {
				return $wrong;
			}
			$picked   = $pickup->format( 'Y-m-d H:i' );
			$returned = $return->format( 'Y-m-d H:i' );
			// Days on the wall clock, so a daylight saving change neither adds nor removes one.
			$minutes = (int) ( ( strtotime( $returned . ':00 UTC' ) - strtotime( $picked . ':00 UTC' ) ) / MINUTE_IN_SECONDS );
			$count   = intdiv( $minutes, ARNSMESU_Bookings_Time::DAY_MINUTES );
			if ( $minutes % ARNSMESU_Bookings_Time::DAY_MINUTES > (int) $settings['grace_minutes'] || 0 === $count ) {
				++$count;
			}
			if ( $count > ARNSMESU_Bookings_Rates::MAX_NIGHTS ) {
				return $wrong;
			}
			$days = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$days[] = self::add_days( $pickup->format( 'Y-m-d' ), $i );
			}
			$after = self::moment( self::add_days( $return->format( 'Y-m-d' ), (int) $settings['buffer_days'] ), $return->format( 'H:i' ), $zone );
			return array(
				'unit'        => 'day',
				'zone'        => $zone->getName(),
				'checkin'     => $pickup->format( 'Y-m-d' ),
				'checkout'    => $return->format( 'Y-m-d' ),
				'count'       => $count,
				'dates'       => $days,
				'start'       => $pickup->getTimestamp(),
				'end'         => $return->getTimestamp(),
				'block_start' => $pickup->getTimestamp() - (int) $service['buffer_before'] * MINUTE_IN_SECONDS,
				'block_end'   => $after + (int) $service['buffer_after'] * MINUTE_IN_SECONDS,
				'start_local' => $picked,
				'end_local'   => $returned,
			);
		}

		return new WP_Error( 'bookings_service', __( 'This service cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * The range of a session from its moments (the engine's check of a visitor's
	 * booking): the moments must be the unit's own (check-in and check-out times
	 * for a night unit).
	 *
	 * @param array $service  Service row.
	 * @param array $resource Resource row.
	 * @param int   $start    UTC timestamp.
	 * @param int   $end      UTC timestamp.
	 * @return array|WP_Error range().
	 */
	public static function range_from_times( array $service, array $resource, $start, $end ) {
		$zone  = ARNSMESU_Bookings_Calendar::zone( $resource );
		$from  = ( new DateTimeImmutable( '@' . (int) $start ) )->setTimezone( $zone );
		$to    = ( new DateTimeImmutable( '@' . (int) $end ) )->setTimezone( $zone );
		$dates = 'night' === (string) $service['unit']
			? array(
				'checkin'  => $from->format( 'Y-m-d' ),
				'checkout' => $to->format( 'Y-m-d' ),
			)
			: array(
				'pickup' => $from->format( 'Y-m-d H:i' ),
				'return' => $to->format( 'Y-m-d H:i' ),
			);
		$range = self::range( $service, $resource, $dates );
		if ( ! is_wp_error( $range ) && ( (int) $start !== $range['start'] || (int) $end !== $range['end'] ) ) {
			return new WP_Error( 'bookings_dates', __( 'Please choose valid dates.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $range;
	}

	/* Checks -------------------------------------------------------------------- */

	/**
	 * Whether a visitor may ask for a stay's dates: notice and days ahead (the
	 * plan's), closed nights or days, no check-in and no check-out dates, and for
	 * a day unit the site's opening hours at pickup and return. The guests and
	 * the free units are checked apart (ARNSMESU_Bookings_Stay::check_guests(), free_units()).
	 *
	 * @param array      $service    Service row.
	 * @param array      $resource   Resource row.
	 * @param array      $range      range().
	 * @param array|null $exceptions The unit's exception rows (exceptions()); null reads them.
	 * @param int|null   $now        Current UTC timestamp (tests).
	 * @return true|WP_Error bookings_too_soon, bookings_too_far, bookings_closed, bookings_no_checkin,
	 *                       bookings_no_checkout or bookings_hours.
	 */
	public static function check( array $service, array $resource, array $range, $exceptions = null, $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$zone = ARNSMESU_Bookings_Time::zone( (string) $range['zone'] );
		$zone = null === $zone ? wp_timezone() : $zone;
		if ( $range['start'] < $now + (int) $service['min_notice'] * MINUTE_IN_SECONDS ) {
			return new WP_Error( 'bookings_too_soon', __( 'These dates start too soon to be booked online.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $range['checkin'] > self::last_date( $service, $zone, $now ) ) {
			return new WP_Error( 'bookings_too_far', __( 'These dates are too far ahead to be booked yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		if ( null === $exceptions ) {
			$read       = self::exceptions( array( $resource ), $range['checkin'], $range['checkout'] );
			$exceptions = isset( $read[ (int) $resource['id'] ] ) ? $read[ (int) $resource['id'] ] : array();
		}
		foreach ( $range['dates'] as $date ) {
			if ( self::has( $exceptions, $date, self::CLOSING ) ) {
				return new WP_Error( 'bookings_closed', __( 'Some of these dates are not available.', 'arn-smart-site-utilities-for-elementor' ) );
			}
		}
		if ( self::has( $exceptions, $range['checkin'], array( 'no_checkin' ) ) ) {
			return new WP_Error( 'bookings_no_checkin', 'night' === $range['unit'] ? __( 'There is no check-in on this date.', 'arn-smart-site-utilities-for-elementor' ) : __( 'There is no pickup on this date.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( self::has( $exceptions, $range['checkout'], array( 'no_checkout' ) ) ) {
			return new WP_Error( 'bookings_no_checkout', 'night' === $range['unit'] ? __( 'There is no check-out on this date.', 'arn-smart-site-utilities-for-elementor' ) : __( 'There is no return on this date.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		if ( 'day' === $range['unit'] ) {
			$hours = ARNSMESU_Bookings_Hours::site();
			foreach ( array( $range['start_local'], $range['end_local'] ) as $moment ) {
				if ( ! self::open_at( $moment, $hours ) ) {
					return new WP_Error( 'bookings_hours', __( 'Pickup and return are possible only during opening hours.', 'arn-smart-site-utilities-for-elementor' ) );
				}
			}
		}
		return true;
	}

	/**
	 * Whether a visitor may book a session of a stay plan (the engine's check,
	 * ARNSMESU_Bookings_Engine::reserve()): the moments are the unit's and
	 * check() passes. Free units are the lock's.
	 *
	 * @param array $service  Service row.
	 * @param array $resource Main resource row.
	 * @param int   $start    UTC timestamp.
	 * @param int   $end      UTC timestamp.
	 * @return bool
	 */
	public static function offered( array $service, array $resource, $start, $end ) {
		$range = self::range_from_times( $service, $resource, $start, $end );
		return ! is_wp_error( $range ) && true === self::check( $service, $resource, $range );
	}

	/**
	 * Identical units free for the whole occupied range of a stay (0: none).
	 *
	 * @param array      $resource Resource row.
	 * @param array      $range    range().
	 * @param array|null $busy     The unit's busy blocks over the range (busy_many()); null reads them.
	 * @return int
	 */
	public static function free_units( array $resource, array $range, $busy = null ) {
		if ( null === $busy ) {
			$busy = ARNSMESU_Bookings_Engine::busy( (int) $resource['id'], $range['block_start'], $range['block_end'] );
		}
		$taken = ARNSMESU_Bookings_Time::max_overlap( $busy, $range['block_start'], $range['block_end'] );
		return max( 0, max( 1, (int) $resource['quantity'] ) - $taken );
	}

	/* Calendar and search ------------------------------------------------------- */

	/**
	 * The availability calendar of a unit for a plan: one row per local date (at
	 * most MAX_CALENDAR_DAYS), read in three queries (busy blocks, exceptions, rates).
	 *
	 * @param array  $service   Service row (unit night or day).
	 * @param array  $resource  Resource row.
	 * @param string $from_date First local date (Y-m-d).
	 * @param string $to_date   Last local date (Y-m-d, inclusive).
	 * @param int    $adults    Adults (the shape of ARN Smart Vendix's call; no person prices here).
	 * @param int    $children  Children.
	 * @return array[]|WP_Error Date => row: date, free (units free that night or day; 0 when closed),
	 *                          closed, checkin (a stay may start), checkout (a stay may end),
	 *                          price (that night or day), min (shortest stay from that date: 1).
	 */
	public static function calendar( array $service, array $resource, $from_date, $to_date, $adults = 1, $children = 0 ) {
		$from = self::date( $from_date );
		$to   = self::date( $to_date );
		if ( '' === $from || '' === $to || $to < $from || self::days_between( $from, $to ) >= self::MAX_CALENDAR_DAYS || ! in_array( (string) $service['unit'], ARNSMESU_Bookings_Stay::UNITS, true ) ) {
			return new WP_Error( 'bookings_dates', __( 'Please choose valid dates.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$unit     = (string) $service['unit'];
		$zone     = ARNSMESU_Bookings_Calendar::zone( $resource );
		$settings = ARNSMESU_Bookings_Stay::settings( $resource );
		$quantity = max( 1, (int) $resource['quantity'] );
		$buffer   = (int) $settings['buffer_days'];
		$after    = self::add_days( $to, 1 + $buffer );
		$busy     = ARNSMESU_Bookings_Engine::busy( (int) $resource['id'], self::moment( $from, '00:00', $zone ), self::moment( self::add_days( $after, 1 ), '00:00', $zone ) );
		$read     = self::exceptions( array( $resource ), $from, self::add_days( $to, 1 ) );
		$rows     = isset( $read[ (int) $resource['id'] ] ) ? $read[ (int) $resource['id'] ] : array();
		$rules    = ARNSMESU_Bookings_Rates::rules( array( (int) $resource['id'] ), array( (int) $service['id'] ) );
		$now      = time();
		$earliest = $now + (int) $service['min_notice'] * MINUTE_IN_SECONDS;
		$last     = self::last_date( $service, $zone, $now );

		$days = array();
		for ( $date = $from; $date <= $to; $date = self::add_days( $date, 1 ) ) {
			$next = self::add_days( $date, 1 );
			if ( 'night' === $unit ) {
				$window = array( self::moment( $date, $settings['checkin'], $zone ), self::moment( $next, $settings['checkout'], $zone ) );
				$starts = $window[0];
			} else {
				$window = array( self::moment( $date, '00:00', $zone ), self::moment( $next, '00:00', $zone ) );
				$starts = $window[1] - 1;
			}
			$closed = self::has( $rows, $date, self::CLOSING );
			$free   = $closed ? 0 : max( 0, $quantity - ARNSMESU_Bookings_Time::max_overlap( $busy, $window[0], $window[1] ) );
			// A stay that ends here keeps the unit empty for the buffer days after it.
			$out_ok = ! self::has( $rows, $date, array( 'no_checkout' ) );
			if ( $out_ok && $buffer > 0 ) {
				$out_at = 'night' === $unit ? self::moment( $date, $settings['checkout'], $zone ) : $window[0];
				$out_ok = ARNSMESU_Bookings_Time::max_overlap( $busy, $out_at, self::moment( self::add_days( $date, $buffer ), 'night' === $unit ? $settings['checkout'] : '00:00', $zone ) ) < $quantity;
			}

			$days[ $date ] = array(
				'date'     => $date,
				'free'     => $free,
				'closed'   => $closed,
				'checkin'  => $free > 0 && $starts >= $earliest && $date <= $last && ! self::has( $rows, $date, array( 'no_checkin' ) ),
				'checkout' => $out_ok,
				'price'    => ARNSMESU_Bookings_Rates::date_price( $service, $resource, $unit, $date, $rules, $adults, $children ),
				'min'      => 1,
			);
		}
		return $days;
	}

	/**
	 * Units that can be booked for the same dates and guests, with their price:
	 * every active plan of the unit (night or day) linked to an active unit of a
	 * kind that allows it. The busy blocks of all units, their exceptions and
	 * their rates are read in one query each.
	 *
	 * @param array $args {
	 *     @type string $unit         night (default) or day.
	 *     @type string $checkin      Y-m-d (night).
	 *     @type string $checkout     Y-m-d (night).
	 *     @type string $pickup       Y-m-d H:i (day).
	 *     @type string $return       Y-m-d H:i (day).
	 *     @type int    $adults       Adults (default 1).
	 *     @type int    $children     Children (default 0).
	 *     @type int    $service_id   Only this plan (0: all).
	 *     @type int[]  $resource_ids Only these units (empty: all).
	 *     @type string $kind         Only this resource kind ('' : all).
	 *     @type bool   $public       Only public plans (default true; the visitor's search).
	 * }
	 * @return array[] Offers by total, then the units' order: resource_id, resource (name), kind,
	 *                 post_id, service_id, service (name), request (the site takes requests),
	 *                 free (units free), range (range()) and price (ARNSMESU_Bookings_Stay::price()).
	 */
	public static function search( array $args ) {
		global $wpdb;
		$args = array_merge(
			array(
				'unit'         => 'night',
				'checkin'      => '',
				'checkout'     => '',
				'pickup'       => '',
				'return'       => '',
				'adults'       => 1,
				'children'     => 0,
				'service_id'   => 0,
				'resource_ids' => array(),
				'kind'         => '',
				'public'       => true,
			),
			$args
		);
		$unit  = in_array( $args['unit'], ARNSMESU_Bookings_Stay::UNITS, true ) ? $args['unit'] : 'night';
		$kinds = ARNSMESU_Bookings_Catalog::kinds_for_unit( $unit );
		if ( '' !== (string) $args['kind'] ) {
			$kinds = array_values( array_intersect( $kinds, array( (string) $args['kind'] ) ) );
		}
		if ( ! ARNSMESU_Bookings_Schema::ready() || ! $kinds ) {
			return array();
		}

		$marks = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		$pairs = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; a search is never cached.
			$wpdb->prepare(
				"SELECT s.id AS pair_service, r.id AS pair_resource FROM %i s INNER JOIN %i l ON l.service_id = s.id INNER JOIN %i r ON r.id = l.resource_id
				WHERE s.status = %s AND s.unit = %s AND r.status = %s AND r.kind IN ( {$marks} ) AND ( %d = 0 OR s.visibility = %s ) AND ( %d = 0 OR s.id = %d )
				ORDER BY r.sort ASC, r.id ASC, s.sort ASC, s.id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge(
					array(
						ARNSMESU_Bookings_Schema::table( 'services' ),
						ARNSMESU_Bookings_Schema::table( 'resource_services' ),
						ARNSMESU_Bookings_Schema::table( 'resources' ),
						'active',
						$unit,
						'active',
					),
					$kinds,
					array(
						$args['public'] ? 1 : 0,
						'public',
						absint( $args['service_id'] ),
						absint( $args['service_id'] ),
					)
				)
			),
			ARRAY_A
		);
		$only  = array_filter( array_map( 'absint', (array) $args['resource_ids'] ) );
		$found = array();
		foreach ( $pairs as $pair ) {
			if ( ! $only || in_array( (int) $pair['pair_resource'], $only, true ) ) {
				$found[] = array( (int) $pair['pair_service'], (int) $pair['pair_resource'] );
			}
		}
		if ( ! $found ) {
			return array();
		}

		$services  = self::rows_by_id( 'services', array_unique( array_column( $found, 0 ) ) );
		$resources = self::rows_by_id( 'resources', array_unique( array_column( $found, 1 ) ) );
		$dates     = 'night' === $unit ? array(
			'checkin'  => $args['checkin'],
			'checkout' => $args['checkout'],
		) : array(
			'pickup' => $args['pickup'],
			'return' => $args['return'],
		);

		$ranges = array();
		$first  = PHP_INT_MAX;
		$last   = 0;
		$days   = array( '9999-12-31', '0000-01-01' );
		foreach ( $found as $pair ) {
			$range = self::range( $services[ $pair[0] ], $resources[ $pair[1] ], $dates );
			if ( is_wp_error( $range ) ) {
				continue;
			}
			$ranges[ $pair[0] . ':' . $pair[1] ] = $range;
			$first                               = min( $first, $range['block_start'] );
			$last                                = max( $last, $range['block_end'] );
			$days                                = array( min( $days[0], $range['checkin'] ), max( $days[1], $range['checkout'] ) );
		}
		if ( ! $ranges ) {
			return array();
		}
		$busy       = ARNSMESU_Bookings_Engine::busy_many( array_keys( $resources ), $first, $last );
		$exceptions = self::exceptions( array_values( $resources ), $days[0], $days[1] );
		$rules      = ARNSMESU_Bookings_Rates::rules( array_keys( $resources ), array_keys( $services ) );
		$request    = 'request' === ARNSMESU_Bookings_Stay::mode();

		$offers = array();
		foreach ( $found as $pair ) {
			$key = $pair[0] . ':' . $pair[1];
			if ( ! isset( $ranges[ $key ] ) ) {
				continue;
			}
			$service  = $services[ $pair[0] ];
			$resource = $resources[ $pair[1] ];
			$range    = $ranges[ $key ];
			$rows     = isset( $exceptions[ $pair[1] ] ) ? $exceptions[ $pair[1] ] : array();
			if ( true !== self::check( $service, $resource, $range, $rows ) || true !== ARNSMESU_Bookings_Stay::check_guests( $resource, $args['adults'], $args['children'] ) ) {
				continue;
			}
			$free = self::free_units( $resource, $range, isset( $busy[ $pair[1] ] ) ? $busy[ $pair[1] ] : array() );
			if ( $free < 1 ) {
				continue;
			}
			$offers[] = array(
				'resource_id' => (int) $resource['id'],
				'resource'    => (string) $resource['name'],
				'kind'        => (string) $resource['kind'],
				'post_id'     => (int) $resource['post_id'],
				'service_id'  => (int) $service['id'],
				'service'     => (string) $service['name'],
				'request'     => $request,
				'free'        => $free,
				'range'       => $range,
				'price'       => ARNSMESU_Bookings_Stay::price( $service, $resource, $range, $args['adults'], $args['children'], $rules ),
			);
		}
		// By total; the units' own order stays for the same total (a stable sort on PHP 7.4 too).
		$order = array_flip( array_keys( $offers ) );
		uksort(
			$offers,
			static function ( $a, $b ) use ( $offers, $order ) {
				$diff = $offers[ $a ]['price']['total'] <=> $offers[ $b ]['price']['total'];
				return 0 !== $diff ? $diff : $order[ $a ] <=> $order[ $b ];
			}
		);
		return array_values( $offers );
	}

	/* Reading ------------------------------------------------------------------- */

	/**
	 * Exceptions that apply to some units between two dates, in one query: the
	 * site's (the one calendar of this plugin), and those ARN Smart Vendix left on
	 * each unit or its location; closings, no check-in and no check-out dates.
	 *
	 * @param array[] $resources Resource rows.
	 * @param string  $from      First date (Y-m-d).
	 * @param string  $to        Last date (Y-m-d).
	 * @return array<int,array[]> Resource id => rows: date_from, date_to, kind, whole (no times).
	 */
	public static function exceptions( array $resources, $from, $to ) {
		global $wpdb;
		$units     = array( 0 );
		$locations = array( 0 );
		foreach ( $resources as $resource ) {
			$units[]     = (int) $resource['id'];
			$locations[] = (int) $resource['location_id'];
		}
		$units     = array_values( array_unique( $units ) );
		$locations = array_values( array_unique( $locations ) );
		$kinds     = array_merge( self::CLOSING, ARNSMESU_Bookings_Time::STAY_RULES );
		$u_marks   = implode( ',', array_fill( 0, count( $units ), '%d' ) );
		$l_marks   = implode( ',', array_fill( 0, count( $locations ), '%d' ) );
		$k_marks   = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		$rows      = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; availability is read fresh.
			$wpdb->prepare(
				"SELECT owner_type, owner_id, date_from, date_to, start_local, kind FROM %i
				WHERE date_to >= %s AND date_from <= %s AND kind IN ( {$k_marks} )
				AND ( ( owner_type = %s AND owner_id = 0 ) OR ( owner_type = %s AND owner_id IN ( {$u_marks} ) ) OR ( owner_type = %s AND owner_id IN ( {$l_marks} ) ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge(
					array( ARNSMESU_Bookings_Schema::table( 'exceptions' ), (string) $from, (string) $to ),
					$kinds,
					array( 'site', 'resource' ),
					$units,
					array( 'location' ),
					$locations
				)
			),
			ARRAY_A
		);

		$by_resource = array();
		foreach ( $resources as $resource ) {
			$id                 = (int) $resource['id'];
			$by_resource[ $id ] = array();
			foreach ( $rows as $row ) {
				$owner = (int) $row['owner_id'];
				$mine  = 'site' === $row['owner_type']
					|| ( 'resource' === $row['owner_type'] && $owner === $id )
					|| ( 'location' === $row['owner_type'] && $owner && $owner === (int) $resource['location_id'] );
				if ( $mine ) {
					$by_resource[ $id ][] = array(
						'date_from' => (string) $row['date_from'],
						'date_to'   => (string) $row['date_to'],
						'kind'      => (string) $row['kind'],
						'whole'     => null === $row['start_local'],
					);
				}
			}
		}
		return $by_resource;
	}

	/* Helpers ------------------------------------------------------------------- */

	/**
	 * Whether an exception of the given kinds covers a date (closings only as whole days).
	 *
	 * @param array[]  $rows  Rows of exceptions().
	 * @param string   $date  Y-m-d.
	 * @param string[] $kinds Kinds.
	 * @return bool
	 */
	private static function has( array $rows, $date, array $kinds ) {
		foreach ( $rows as $row ) {
			if ( ! in_array( $row['kind'], $kinds, true ) || $date < $row['date_from'] || $date > $row['date_to'] ) {
				continue;
			}
			if ( $row['whole'] || in_array( $row['kind'], ARNSMESU_Bookings_Time::STAY_RULES, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a local moment lies inside the open hours of its date.
	 *
	 * @param string $moment Y-m-d H:i.
	 * @param array  $hours  ARNSMESU_Bookings_Hours::site().
	 * @return bool
	 */
	private static function open_at( $moment, array $hours ) {
		$date   = substr( $moment, 0, 10 );
		$minute = (int) substr( $moment, 11, 2 ) * 60 + (int) substr( $moment, 14, 2 );
		$day    = (int) gmdate( 'N', (int) strtotime( $date . ' 00:00:00 UTC' ) );
		foreach ( ARNSMESU_Bookings_Time::open_minutes( $date, $day, $hours['weekly'], $hours['exceptions'] ) as $range ) {
			if ( $minute >= $range[0] && $minute <= $range[1] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Last local check-in date a plan may be booked for (its days ahead; FAR_DAYS without a limit).
	 *
	 * @param array        $service Service row.
	 * @param DateTimeZone $zone    Time zone.
	 * @param int          $now     UTC timestamp.
	 * @return string Y-m-d
	 */
	private static function last_date( array $service, DateTimeZone $zone, $now ) {
		$days = (int) $service['max_ahead_days'] > 0 ? (int) $service['max_ahead_days'] : ARNSMESU_Bookings_Availability::FAR_DAYS;
		return ( new DateTimeImmutable( '@' . ( (int) $now + $days * DAY_IN_SECONDS ) ) )->setTimezone( $zone )->format( 'Y-m-d' );
	}

	/**
	 * Rows of a table by id.
	 *
	 * @param string $table services|resources.
	 * @param int[]  $ids   Ids.
	 * @return array<int,array>
	 */
	private static function rows_by_id( $table, array $ids ) {
		global $wpdb;
		$ids   = array_values( array_map( 'intval', $ids ) );
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id IN ( {$marks} )", array_merge( array( ARNSMESU_Bookings_Schema::table( $table ) ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; placeholders only.
		$by_id = array();
		foreach ( $rows as $row ) {
			$by_id[ (int) $row['id'] ] = $row;
		}
		return $by_id;
	}

	/**
	 * UTC timestamp of a local wall-clock time on a date (a time that does not
	 * exist on that date, at a spring-forward change, moves to the next that does).
	 *
	 * @param string       $date  Y-m-d.
	 * @param string       $clock H:i.
	 * @param DateTimeZone $zone  Time zone.
	 * @return int
	 */
	private static function moment( $date, $clock, DateTimeZone $zone ) {
		return ( new DateTimeImmutable( $date . ' ' . $clock, $zone ) )->getTimestamp();
	}

	/**
	 * A local date and time to the minute that exists in the time zone, or null.
	 *
	 * @param mixed        $value Y-m-d H:i.
	 * @param DateTimeZone $zone  Time zone.
	 * @return DateTimeImmutable|null
	 */
	private static function local_minute( $value, DateTimeZone $zone ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} (?:[01]\d|2[0-3]):[0-5]\d$/', $value ) ) {
			return null;
		}
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value, $zone );
		return ( $moment && $moment->format( 'Y-m-d H:i' ) === $value ) ? $moment : null;
	}

	/**
	 * A date that exists (Y-m-d), '' otherwise.
	 *
	 * @param mixed $value Raw date.
	 * @return string
	 */
	private static function date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * A date some days later.
	 *
	 * @param string $date Y-m-d.
	 * @param int    $days Days.
	 * @return string Y-m-d
	 */
	private static function add_days( $date, $days ) {
		return gmdate( 'Y-m-d', (int) strtotime( $date . ' 00:00:00 UTC' ) + (int) $days * DAY_IN_SECONDS );
	}

	/**
	 * Calendar days from one date to another.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return int
	 */
	private static function days_between( $from, $to ) {
		return (int) round( ( strtotime( $to . ' 00:00:00 UTC' ) - strtotime( $from . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
	}
}
