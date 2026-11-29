<?php
/**
 * Bookings: transfers, the trip part of the booking engine (konaklama-d/PLAN.md
 * d10 and 7.2; 4.0.0-d2, Free).
 *
 * A transfer is a trip on a route (ARNSMESU_Bookings_Routes): the route's
 * vehicle (a unit of a kind that may be booked by the trip, its identical
 * vehicles in quantity) is held from the pickup time for the route's drive
 * time, with the service's buffers. The service is a service of unit "trip"
 * linked to the vehicle (its notice, days ahead, buffers and visibility); the
 * route gives the one price of a trip and the drive time. In this edition:
 * - one price per route (the first active row of a route; the price per
 *   passenger of a row ARN Smart Vendix wrote still counts);
 * - a group larger than the route's most passengers is a request with no
 *   price: staff answer with the vehicle and the price (accept_quote(): the
 *   confirmation carries it and, while the site takes bookings, a payment link);
 * - the site's mode (stay_mode: book or request) decides as for stays: a
 *   request waits for staff, a booking with a price on a store with the sale
 *   service is held as pending for its full payment, else it is confirmed;
 * - a return is booked as a second trip.
 * quote() and book() take the keys and give the answers of ARN Smart Vendix's
 * ARNMRTVNDX_Bookings_Transfer (return, extras and bags are taken and not
 * used); the place keeps the passengers (adults), the route, the stored
 * breakdown and the price, in the same columns.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Transfer {

	/** Unit of the services this class books. */
	const UNIT = 'trip';

	/** Most passengers one request may name. */
	const MAX_PEOPLE = 100;

	/** Exception kinds that close a day for transfers (whole days only). */
	const CLOSING = array( 'off', 'holiday', 'block' );

	/* Vehicles and services ------------------------------------------------------------ */

	/**
	 * The trip services a vehicle is booked through.
	 *
	 * @param int  $resource_id Vehicle.
	 * @param bool $public      Only public services.
	 * @return array[] Service rows in their order.
	 */
	public static function services( $resource_id, $public = true ) {
		global $wpdb;
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				'SELECT s.* FROM %i s INNER JOIN %i l ON l.service_id = s.id WHERE l.resource_id = %d AND s.status = %s AND s.unit = %s AND ( %d = 0 OR s.visibility = %s )
				ORDER BY s.sort ASC, s.name ASC, s.id ASC',
				ARNSMESU_Bookings_Schema::table( 'services' ),
				ARNSMESU_Bookings_Schema::table( 'resource_services' ),
				(int) $resource_id,
				'active',
				self::UNIT,
				$public ? 1 : 0,
				'public'
			),
			ARRAY_A
		);
	}

	/**
	 * The active routes that can be booked: an active vehicle of a kind that may
	 * be booked by the trip, with an active (public) trip service. Three queries.
	 *
	 * @param bool $public Only with a public service (the visitor's lists).
	 * @return array[] Each: route, service (its vehicle's first trip service) and resource, in the routes' order.
	 */
	public static function bookable( $public = true ) {
		global $wpdb;
		$routes = ARNSMESU_Bookings_Routes::all( true );
		if ( ! $routes ) {
			return array();
		}
		$kinds    = ARNSMESU_Bookings_Catalog::kinds_for_unit( self::UNIT );
		$services = array();
		$rows     = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				'SELECT l.resource_id AS link_resource, s.* FROM %i l INNER JOIN %i s ON s.id = l.service_id WHERE s.status = %s AND s.unit = %s AND ( %d = 0 OR s.visibility = %s )
				ORDER BY s.sort ASC, s.name ASC, s.id ASC',
				ARNSMESU_Bookings_Schema::table( 'resource_services' ),
				ARNSMESU_Bookings_Schema::table( 'services' ),
				'active',
				self::UNIT,
				$public ? 1 : 0,
				'public'
			),
			ARRAY_A
		);
		foreach ( $rows as $row ) {
			$resource_id = (int) $row['link_resource'];
			unset( $row['link_resource'] );
			if ( ! isset( $services[ $resource_id ] ) ) {
				$services[ $resource_id ] = $row;
			}
		}
		$resources = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s', ARNSMESU_Bookings_Schema::table( 'resources' ), 'active' ), ARRAY_A ) as $resource ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( in_array( (string) $resource['kind'], $kinds, true ) ) {
				$resources[ (int) $resource['id'] ] = $resource;
			}
		}
		$list = array();
		foreach ( $routes as $route ) {
			$id = (int) $route['resource_id'];
			if ( isset( $resources[ $id ], $services[ $id ] ) ) {
				$list[] = array(
					'route'    => $route,
					'service'  => $services[ $id ],
					'resource' => $resources[ $id ],
				);
			}
		}
		return $list;
	}

	/**
	 * The route between two places (one price per route: its first bookable row),
	 * with whether it takes the passengers (else the group sends a request).
	 *
	 * @param string $from   Place key (ARNSMESU_Bookings_Routes::place_key()).
	 * @param string $to     Place key.
	 * @param int    $people Passengers.
	 * @param int    $bags   Bags (a row of ARN Smart Vendix may limit them).
	 * @param bool   $public Only with a public service.
	 * @return array[] At most one: route, reverse, service, resource and fits.
	 */
	public static function options( $from, $to, $people, $bags, $public = true ) {
		$bookable = array();
		foreach ( self::bookable( $public ) as $item ) {
			$bookable[ (int) $item['route']['id'] ] = $item;
		}
		foreach ( ARNSMESU_Bookings_Routes::between( wp_list_pluck( $bookable, 'route' ), (string) $from, (string) $to ) as $match ) {
			$item = $bookable[ (int) $match['route']['id'] ];
			return array(
				array(
					'route'    => $item['route'],
					'reverse'  => $match['reverse'],
					'service'  => $item['service'],
					'resource' => $item['resource'],
					'fits'     => self::fits( $item['route'], $people, $bags ),
				),
			);
		}
		return array();
	}

	/**
	 * Whether a route's price covers the passengers (and the bags a row of ARN Smart Vendix limits; 0: no limit).
	 *
	 * @param array $route  Route row.
	 * @param int   $people Passengers.
	 * @param int   $bags   Bags.
	 * @return bool
	 */
	public static function fits( array $route, $people, $bags ) {
		$most_people = (int) $route['max_people'];
		$most_bags   = (int) $route['max_bags'];
		return ( ! $most_people || (int) $people <= $most_people ) && ( ! $most_bags || (int) $bags <= $most_bags );
	}

	/**
	 * The trip service of the transfer rules: the first one by its order.
	 *
	 * @return array|null Service row.
	 */
	public static function rules_service() {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE unit = %s ORDER BY sort ASC, id ASC LIMIT 1', ARNSMESU_Bookings_Schema::table( 'services' ), self::UNIT ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * Saves the transfer rules (the stays screen's transfers part): the trip
	 * service every vehicle is booked through, linked to every vehicle (a unit of
	 * a kind that may be booked by the trip).
	 *
	 * @param array $input Raw fields: name, min_notice, max_ahead_days, buffer_before, buffer_after,
	 *                     cancel_until, visibility, status.
	 * @return int|WP_Error Service id: arnsmesu_bk_route_vehicle (no vehicle yet), arnsmesu_bk_name, arnsmesu_bk_write.
	 */
	public static function save_rules( array $input ) {
		global $wpdb;
		$kinds    = ARNSMESU_Bookings_Catalog::kinds_for_unit( self::UNIT );
		$vehicles = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, kind FROM %i', ARNSMESU_Bookings_Schema::table( 'resources' ) ), ARRAY_A ) as $resource ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( in_array( (string) $resource['kind'], $kinds, true ) ) {
				$vehicles[] = (int) $resource['id'];
			}
		}
		if ( ! $vehicles ) {
			return new WP_Error( 'arnsmesu_bk_route_vehicle', __( 'Add a vehicle first: a unit of the kind Vehicle on the Stays and rentals tab.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$name = isset( $input['name'] ) && is_scalar( $input['name'] ) ? mb_substr( sanitize_text_field( (string) $input['name'] ), 0, 190 ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'arnsmesu_bk_name', __( 'Enter a name.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$number = static function ( $key, $default, $most ) use ( $input ) {
			return isset( $input[ $key ] ) && is_numeric( $input[ $key ] ) ? max( 0, min( $most, (int) $input[ $key ] ) ) : $default;
		};
		$values = array(
			'name'           => $name,
			'unit'           => self::UNIT,
			'duration'       => 60,
			'capacity'       => 1,
			'price'          => 0,
			'min_notice'     => $number( 'min_notice', 0, 43200 ),
			'max_ahead_days' => $number( 'max_ahead_days', 0, 730 ),
			'buffer_before'  => $number( 'buffer_before', 0, 240 ),
			'buffer_after'   => $number( 'buffer_after', 0, 240 ),
			'cancel_until'   => $number( 'cancel_until', 0, 43200 ),
			'visibility'     => isset( $input['visibility'] ) && 'hidden' === $input['visibility'] ? 'hidden' : 'public',
			'status'         => isset( $input['status'] ) && 'inactive' === $input['status'] ? 'inactive' : 'active',
			'updated_gmt'    => gmdate( 'Y-m-d H:i:s' ),
		);
		$table  = ARNSMESU_Bookings_Schema::table( 'services' );
		$old    = self::rules_service();
		if ( null !== $old ) {
			if ( false === $wpdb->update( $table, $values, array( 'id' => (int) $old['id'] ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				return new WP_Error( 'arnsmesu_bk_write', __( 'The entry could not be saved.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$id = (int) $old['id'];
		} else {
			$values['created_gmt'] = $values['updated_gmt'];
			if ( false === $wpdb->insert( $table, $values ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				return new WP_Error( 'arnsmesu_bk_write', __( 'The entry could not be saved.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$id = (int) $wpdb->insert_id;
		}
		foreach ( $vehicles as $vehicle ) {
			ARNSMESU_Bookings_Catalog::link( $id, $vehicle );
		}
		return $id;
	}

	/* Ranges and checks ---------------------------------------------------------------- */

	/**
	 * The session of a trip: from the pickup time for the route's drive time.
	 *
	 * @param array  $service  Service row (unit trip).
	 * @param array  $resource Vehicle row.
	 * @param array  $route    Route row.
	 * @param string $pickup   Local pickup, Y-m-d H:i (the vehicle's time zone, else the site's).
	 * @return array|WP_Error unit, zone, date, end_date, duration, start, end, block_start, block_end,
	 *                        start_local, end_local (ARNMRTVNDX_Bookings_Transfer::range()).
	 */
	public static function range( array $service, array $resource, array $route, $pickup ) {
		$zone   = ARNSMESU_Bookings_Calendar::zone( $resource );
		$moment = self::local_minute( $pickup, $zone );
		if ( null === $moment ) {
			return new WP_Error( 'bookings_dates', __( 'Please choose a valid date and time.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return self::span( $service, $moment->getTimestamp(), (int) $route['duration'], $zone );
	}

	/**
	 * Whether a visitor may ask for a trip at its time: the service's notice and
	 * days ahead, closed days, and the site's hours at pickup when the site has
	 * weekly hours (without any, transfers run around the clock).
	 *
	 * @param array    $service  Service row.
	 * @param array    $resource Vehicle row.
	 * @param array    $range    range().
	 * @param int|null $now      Current UTC timestamp (tests).
	 * @return true|WP_Error bookings_too_soon, bookings_too_far, bookings_closed or bookings_hours.
	 */
	public static function check( array $service, array $resource, array $range, $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$zone = ARNSMESU_Bookings_Time::zone( (string) $range['zone'] );
		$zone = null === $zone ? wp_timezone() : $zone;
		if ( $range['start'] < $now + (int) $service['min_notice'] * MINUTE_IN_SECONDS ) {
			return new WP_Error( 'bookings_too_soon', __( 'This pickup time is too soon to be booked online.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$days = (int) $service['max_ahead_days'] > 0 ? (int) $service['max_ahead_days'] : ARNSMESU_Bookings_Availability::FAR_DAYS;
		if ( $range['date'] > ( new DateTimeImmutable( '@' . ( $now + $days * DAY_IN_SECONDS ) ) )->setTimezone( $zone )->format( 'Y-m-d' ) ) {
			return new WP_Error( 'bookings_too_far', __( 'This date is too far ahead to be booked yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$read = ARNSMESU_Bookings_Stay_Availability::exceptions( array( $resource ), $range['date'], $range['end_date'] );
		foreach ( isset( $read[ (int) $resource['id'] ] ) ? $read[ (int) $resource['id'] ] : array() as $row ) {
			if ( $row['whole'] && in_array( $row['kind'], self::CLOSING, true ) && $row['date_from'] <= $range['end_date'] && $row['date_to'] >= $range['date'] ) {
				return new WP_Error( 'bookings_closed', __( 'Transfers do not run on this date.', 'arn-smart-site-utilities-for-elementor' ) );
			}
		}

		$hours = ARNSMESU_Bookings_Hours::site();
		if ( $hours['weekly'] && ! self::open_at( $range['start_local'], $hours ) ) {
			return new WP_Error( 'bookings_hours', __( 'Pickups are possible only during our service hours.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * Whether a visitor may book a session of a trip service (the engine's check,
	 * ARNSMESU_Bookings_Engine::reserve()): an active route of the vehicle takes
	 * exactly this long, and check() passes. Free vehicles are the lock's.
	 *
	 * @param array $service  Service row.
	 * @param array $resource Vehicle row.
	 * @param int   $start    UTC timestamp.
	 * @param int   $end      UTC timestamp.
	 * @return bool
	 */
	public static function offered( array $service, array $resource, $start, $end ) {
		$minutes = (int) round( ( (int) $end - (int) $start ) / MINUTE_IN_SECONDS );
		$driven  = false;
		foreach ( ARNSMESU_Bookings_Routes::all( true ) as $route ) {
			if ( (int) $route['resource_id'] === (int) $resource['id'] && (int) $route['duration'] === $minutes ) {
				$driven = true;
				break;
			}
		}
		if ( ! $driven || (int) $start + $minutes * MINUTE_IN_SECONDS !== (int) $end ) {
			return false;
		}
		$range = self::span( $service, (int) $start, $minutes, ARNSMESU_Bookings_Calendar::zone( $resource ) );
		return true === self::check( $service, $resource, $range );
	}

	/* Price ---------------------------------------------------------------------------- */

	/**
	 * The price of one trip: the route's price (and the price per passenger of a
	 * row ARN Smart Vendix wrote). No return discount in this edition.
	 *
	 * @param array $service  Service row.
	 * @param array $resource Vehicle row.
	 * @param array $route    Route row.
	 * @param array $range    range() of this trip.
	 * @param int   $people   Passengers.
	 * @param int   $bags     Bags.
	 * @param bool  $return   Taken for the same keys as ARN Smart Vendix's; not used.
	 * @param array $extras   Taken for the same keys as ARN Smart Vendix's; not used.
	 * @return array unit, count, lines (kind vehicle or people: name, base, people, amount), subtotal,
	 *               extras, extras_total, fees, fees_total, total, violations.
	 */
	public static function price( array $service, array $resource, array $route, array $range, $people, $bags, $return = false, array $extras = array() ) {
		$lines   = array();
		$vehicle = (float) $route['price'];
		$each    = (float) $route['person_price'];
		if ( $vehicle > 0 ) {
			$lines[] = array(
				'kind'   => 'vehicle',
				'name'   => (string) $resource['name'],
				'base'   => $vehicle,
				'people' => 0,
				'amount' => round( $vehicle, 4 ),
			);
		}
		if ( $each > 0 ) {
			$lines[] = array(
				'kind'   => 'people',
				'name'   => __( 'Passengers', 'arn-smart-site-utilities-for-elementor' ),
				'base'   => $each,
				'people' => (int) $people,
				'amount' => round( $each * (int) $people, 4 ),
			);
		}
		$total = 0.0;
		foreach ( $lines as $line ) {
			$total += $line['amount'];
		}
		return array(
			'unit'         => self::UNIT,
			'count'        => 1,
			'lines'        => $lines,
			'subtotal'     => round( $total, 4 ),
			'extras'       => array(),
			'extras_total' => 0.0,
			'fees'         => array(),
			'fees_total'   => 0.0,
			'total'        => round( $total, 4 ),
			'violations'   => array(),
		);
	}

	/**
	 * A price or a stored breakdown as lines of text: the vehicle and the passengers.
	 *
	 * @param array $price price() or a stored price_lines.
	 * @return array[] label and amount (plain text, the store's money format).
	 */
	public static function breakdown( array $price ) {
		$rows = array();
		foreach ( isset( $price['lines'] ) && is_array( $price['lines'] ) ? $price['lines'] : array() as $line ) {
			if ( ! is_array( $line ) || ! isset( $line['amount'] ) ) {
				continue;
			}
			$label = isset( $line['name'] ) && is_scalar( $line['name'] ) ? wp_strip_all_tags( (string) $line['name'] ) : '';
			if ( isset( $line['kind'] ) && 'people' === $line['kind'] ) {
				/* translators: 1: number of passengers, 2: price per passenger. */
				$label = sprintf( _n( '%1$d passenger × %2$s', '%1$d passengers × %2$s', (int) $line['people'], 'arn-smart-site-utilities-for-elementor' ), (int) $line['people'], ARNSMESU_Bookings_Stay_Rest::money( (float) $line['base'] ) );
			}
			$rows[] = array(
				'label'  => $label,
				'amount' => ARNSMESU_Bookings_Stay_Rest::money( (float) $line['amount'] ),
			);
		}
		return $rows;
	}

	/* Quote and book ------------------------------------------------------------------- */

	/**
	 * Whether a trip can be booked and what it costs (the visitor's form). An
	 * unknown route, vehicle or service, or a time that is not one, is an error.
	 *
	 * @param array $args route_id, reverse, service_id, pickup (Y-m-d H:i), people, bags, source
	 *                    (ARNMRTVNDX_Bookings_Transfer::quote(); return and extras are not used).
	 * @return array|WP_Error available, code, message, leg, group (more passengers than the price covers:
	 *                        a request), free, route_id, reverse, service_id, resource_id, range, price,
	 *                        return_range and return_price (null), total.
	 */
	public static function quote( array $args ) {
		$args = self::request_args( $args );
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return new WP_Error( 'bookings_not_ready', __( 'Bookings are not set up yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$front = 'front' === $args['source'];
		$found = self::resolve( $args, $front );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $route, $service, $resource ) = $found;
		$range                              = self::range( $service, $resource, $route, $args['pickup'] );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$price   = self::price( $service, $resource, $route, $range, $args['people'], $args['bags'] );
		$free    = ARNSMESU_Bookings_Stay_Availability::free_units( $resource, $range );
		$problem = self::problem( $service, $resource, $range, $args, $front );
		if ( null === $problem && $free < 1 ) {
			$problem = new WP_Error( 'bookings_taken', __( 'No vehicle is free at this time any more. Please choose another time.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'available'    => null === $problem,
			'code'         => null === $problem ? '' : $problem->get_error_code(),
			'message'      => null === $problem ? '' : $problem->get_error_message(),
			'leg'          => null === $problem ? '' : 'outbound',
			'group'        => ! self::fits( $route, $args['people'], $args['bags'] ),
			'free'         => $free,
			'route_id'     => (int) $route['id'],
			'reverse'      => (bool) $args['reverse'],
			'service_id'   => (int) $service['id'],
			'resource_id'  => (int) $resource['id'],
			'range'        => $range,
			'price'        => $price,
			'return_range' => null,
			'return_price' => null,
			'total'        => $price['total'],
		);
	}

	/**
	 * Books a trip through the engine (ARNSMESU_Bookings_Engine::reserve()).
	 *
	 * A visitor (source "front") gets every rule and only public services; a
	 * group larger than the route's price covers, and every trip while the site
	 * takes requests, is a request held for request_hold_hours (a group's with
	 * no price); otherwise a trip with a price is held as pending for its full
	 * payment while the sale service is active, else it is confirmed. Staff book
	 * past the rules.
	 *
	 * @param array $request Keys of quote(), and client_id, payment, status, channel, external_ref,
	 *                       import, allow_conflict (ARNMRTVNDX_Bookings_Transfer::book()).
	 * @param array $context source, notify, run (ARNSMESU_Bookings_Engine).
	 * @return array|WP_Error booking_id, attendee_id, token, conflict, status (confirmed, pending, payment
	 *                        or requested), hold_until, range, price, return (null), group_id (0), total,
	 *                        group (a group's request).
	 */
	public static function book( array $request, array $context = array() ) {
		global $wpdb;
		$args   = self::request_args( $request );
		$source = isset( $context['source'] ) && in_array( $context['source'], ARNSMESU_Bookings_Engine::SOURCES, true ) ? $context['source'] : 'front';
		$front  = 'front' === $source;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return new WP_Error( 'bookings_not_ready', __( 'Bookings are not set up yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$found = self::resolve( $args, $front );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		list( $route, $service, $resource ) = $found;
		$range                              = self::range( $service, $resource, $route, $args['pickup'] );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$problem = self::problem( $service, $resource, $range, $args, $front );
		if ( null !== $problem ) {
			return $problem;
		}
		$price = self::price( $service, $resource, $route, $range, $args['people'], $args['bags'] );
		// A group larger than the price covers waits for the office's vehicle and price.
		$group = $front && ! self::fits( $route, $args['people'], $args['bags'] );
		if ( $group ) {
			$price['lines']    = array();
			$price['subtotal'] = 0.0;
			$price['total']    = 0.0;
		}

		$module = ARNSMESU_Bookings_Stay::module();
		$asked  = $front && ( $group || 'request' === ARNSMESU_Bookings_Stay::mode() );
		if ( $asked ) {
			$payment = false;
		} elseif ( null === $args['payment'] ) {
			$payment = $front && ARNSMESU_Bookings_Payments::active() && $price['total'] > 0;
		} else {
			$payment = (bool) $args['payment'];
		}
		$status = $payment ? 'pending' : ( ! $front && 'pending' === $args['status'] ? 'pending' : 'confirmed' );
		$hours  = max( 1, min( 168, (int) $module['request_hold_hours'] ) );
		$ends   = ARNSMESU_Bookings_Routes::ends( $route, ARNSMESU_Bookings_Routes::location_names() );
		$back   = (bool) $args['reverse'];

		$made = ARNSMESU_Bookings_Engine::reserve(
			array(
				'service_id'     => (int) $service['id'],
				'resource_ids'   => array( (int) $resource['id'] ),
				'start'          => $range['start'],
				'end'            => $range['end'],
				'block_start'    => $range['block_start'],
				'block_end'      => $range['block_end'],
				'client_id'      => (int) $args['client_id'],
				'seats'          => max( 1, (int) $args['people'] ),
				'status'         => $status,
				'hold'           => $payment,
				'request'        => $asked,
				'hold_minutes'   => $asked ? $hours * 60 : 0,
				'allow_conflict' => ! empty( $args['allow_conflict'] ),
				'import'         => (array) $args['import'],
				'price'          => $price['total'],
				'place'          => array(
					'adults'             => (int) $args['people'],
					'children'           => 0,
					'bags'               => (int) $args['bags'],
					'price_lines'        => self::stored_lines( $price, $route, $ends[ $back ? 'to' : 'from' ]['label'], $ends[ $back ? 'from' : 'to' ]['label'], $group ),
					'extras_total'       => 0,
					'fees_total'         => 0,
					'route_id'           => (int) $route['id'],
					'pickup_location_id' => (int) $route[ $back ? 'destination_location_id' : 'origin_location_id' ],
					'return_location_id' => (int) $route[ $back ? 'origin_location_id' : 'destination_location_id' ],
				),
				'channel'        => is_scalar( $args['channel'] ) ? (string) $args['channel'] : 'direct',
				'external_ref'   => is_scalar( $args['external_ref'] ) ? (string) $args['external_ref'] : '',
			),
			$context
		);
		if ( is_wp_error( $made ) ) {
			return $made;
		}

		$hold = 0;
		if ( $asked || $payment ) {
			$until = $wpdb->get_var( $wpdb->prepare( 'SELECT hold_until_utc FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'bookings' ), (int) $made['booking_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$hold  = null === $until ? 0 : (int) strtotime( $until . ' UTC' );
		}
		if ( $asked ) {
			$outcome = 'requested';
		} elseif ( $payment ) {
			$outcome = 'payment';
		} else {
			$outcome = $status;
		}
		return array_merge(
			$made,
			array(
				'status'     => $outcome,
				'hold_until' => $hold,
				'range'      => $range,
				'price'      => $price,
				'return'     => null,
				'group_id'   => 0,
				'total'      => $price['total'],
				'group'      => $group,
			)
		);
	}

	/* A group's request ------------------------------------------------------------------ */

	/**
	 * Staff accept a group's transfer request with their price: the price becomes
	 * the place's (one line for the vehicle; the breakdown is marked quoted), then
	 * the request is confirmed (ARNSMESU_Bookings_Engine::accept()), whose
	 * confirmation e-mail carries the total and, while the site takes bookings,
	 * the payment link (ARNSMESU_Bookings_Transfer_Front::pay_link()). A request
	 * whose hold ran out is closed by accept() and keeps its "no price yet".
	 *
	 * @param int   $booking_id Booking of the request.
	 * @param mixed $price      The price staff entered (0 or more).
	 * @param array $context    source, notify, run.
	 * @return true|WP_Error arnsmesu_bk_trip_price, bookings_state (not a group's transfer request that
	 *                       waits for an answer), arnsmesu_bk_write, or the errors of accept().
	 */
	public static function accept_quote( $booking_id, $price, array $context = array() ) {
		global $wpdb;
		if ( ! is_scalar( $price ) || ! is_numeric( $price ) || (float) $price < 0 ) {
			return new WP_Error( 'arnsmesu_bk_trip_price', __( 'Enter the price of the transfer.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$people = ARNSMESU_Bookings_Schema::table( 'attendees' );
		$row    = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				'SELECT a.id, a.price, a.price_lines, b.hold_until_utc FROM %i a INNER JOIN %i b ON b.id = a.booking_id
				WHERE a.booking_id = %d AND a.status = %s AND b.status = %s AND b.request = 1 ORDER BY a.id ASC LIMIT 1',
				$people,
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				(int) $booking_id,
				'booked',
				'pending'
			),
			ARRAY_A
		);
		$trip   = $row ? self::summary( (int) $row['id'] ) : null;
		if ( null === $trip || ! $trip['group'] ) {
			return new WP_Error( 'bookings_state', __( 'This is not a group\'s transfer request that waits for an answer.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( null !== $row['hold_until_utc'] && strtotime( $row['hold_until_utc'] . ' UTC' ) <= time() ) {
			return ARNSMESU_Bookings_Engine::accept( (int) $booking_id, $context );
		}
		$amount            = round( (float) $price, 4 );
		$lines             = $trip['price_lines'];
		$lines['group']    = false;
		$lines['quoted']   = true;
		$lines['lines']    = array(
			array(
				'kind'   => 'vehicle',
				'name'   => '' !== $trip['resource'] ? $trip['resource'] : $trip['service'],
				'base'   => $amount,
				'people' => 0,
				'amount' => $amount,
			),
		);
		$lines['subtotal'] = $amount;
		$lines['total']    = $amount;
		$written           = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$people,
			array(
				'price'       => $amount,
				'price_lines' => wp_json_encode( $lines ),
				'updated_gmt' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $row['id'] )
		);
		if ( false === $written ) {
			return new WP_Error( 'arnsmesu_bk_write', __( 'The entry could not be saved.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$done = ARNSMESU_Bookings_Engine::accept( (int) $booking_id, $context );
		if ( is_wp_error( $done ) ) {
			// Not accepted after all: the request keeps its "no price yet".
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$people,
				array(
					'price'       => $row['price'],
					'price_lines' => $row['price_lines'],
				),
				array( 'id' => (int) $row['id'] )
			);
			return $done;
		}
		return true;
	}

	/**
	 * Whether a transfer the office priced on accepting its request (accept_quote())
	 * waits for its payment online: booked and confirmed, not paid, not started,
	 * with a price, while the site takes bookings (stay_mode "book") and the sale
	 * service is active.
	 *
	 * @param int $attendee_id Attendee.
	 * @return bool
	 */
	public static function payable( $attendee_id ) {
		global $wpdb;
		if ( 'book' !== ARNSMESU_Bookings_Stay::mode() || ! ARNSMESU_Bookings_Payments::active() ) {
			return false;
		}
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; payment rules must not read a cache.
			$wpdb->prepare(
				'SELECT a.status, a.pay_state, a.price, a.price_lines, b.status AS booking_status, b.start_utc, s.unit
				FROM %i a INNER JOIN %i b ON b.id = a.booking_id LEFT JOIN %i s ON s.id = b.service_id WHERE a.id = %d',
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				ARNSMESU_Bookings_Schema::table( 'services' ),
				(int) $attendee_id
			),
			ARRAY_A
		);
		if ( ! $row || self::UNIT !== (string) $row['unit'] || 'booked' !== $row['status'] || 'confirmed' !== $row['booking_status'] || 'none' !== $row['pay_state'] || (float) $row['price'] <= 0 || strtotime( $row['start_utc'] . ' UTC' ) <= time() ) {
			return false;
		}
		$lines = json_decode( (string) $row['price_lines'], true );
		return is_array( $lines ) && ! empty( $lines['quoted'] );
	}

	/* Summary ---------------------------------------------------------------------------- */

	/**
	 * A booked trip as messages, the payment line and lists show it.
	 *
	 * @param int $attendee_id Attendee.
	 * @return array|null unit (trip), service, resource, from, to, pickup and dropoff (local Y-m-d H:i),
	 *                    people, bags, leg, other (null), total, price_lines, group (a group's request
	 *                    without a price); null when the place is not a trip's.
	 */
	public static function summary( $attendee_id ) {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				'SELECT a.adults, a.children, a.bags, a.price, a.price_lines, a.route_id, b.start_local, b.end_local, s.name AS service, s.unit,
				( SELECT r.name FROM %i l INNER JOIN %i r ON r.id = l.resource_id WHERE l.booking_id = b.id ORDER BY l.resource_id ASC LIMIT 1 ) AS resource
				FROM %i a INNER JOIN %i b ON b.id = a.booking_id LEFT JOIN %i s ON s.id = b.service_id WHERE a.id = %d',
				ARNSMESU_Bookings_Schema::table( 'booking_resources' ),
				ARNSMESU_Bookings_Schema::table( 'resources' ),
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				ARNSMESU_Bookings_Schema::table( 'services' ),
				(int) $attendee_id
			),
			ARRAY_A
		);
		if ( ! $row || self::UNIT !== (string) $row['unit'] ) {
			return null;
		}
		$lines = json_decode( (string) $row['price_lines'], true );
		$lines = is_array( $lines ) ? $lines : array();
		$from  = isset( $lines['from'] ) ? (string) $lines['from'] : '';
		$to    = isset( $lines['to'] ) ? (string) $lines['to'] : '';
		if ( ( '' === $from || '' === $to ) && (int) $row['route_id'] ) {
			$route = ARNSMESU_Bookings_Routes::get( (int) $row['route_id'] );
			if ( null !== $route ) {
				$ends = ARNSMESU_Bookings_Routes::ends( $route, ARNSMESU_Bookings_Routes::location_names() );
				$from = $ends['from']['label'];
				$to   = $ends['to']['label'];
			}
		}
		return array(
			'unit'        => self::UNIT,
			'service'     => (string) $row['service'],
			'resource'    => (string) $row['resource'],
			'from'        => $from,
			'to'          => $to,
			'pickup'      => substr( (string) $row['start_local'], 0, 16 ),
			'dropoff'     => substr( (string) $row['end_local'], 0, 16 ),
			'people'      => (int) $row['adults'] + (int) $row['children'],
			'bags'        => (int) $row['bags'],
			'leg'         => isset( $lines['leg'] ) && 'return' === $lines['leg'] ? 'return' : 'outbound',
			'other'       => null,
			'total'       => (float) $row['price'],
			'price_lines' => $lines,
			'group'       => ! empty( $lines['group'] ),
		);
	}

	/**
	 * Cart and order line name of a trip: the vehicle, the route and the pickup, no personal data.
	 *
	 * @param int $attendee_id Attendee.
	 * @return string '' when the place is not a trip's.
	 */
	public static function line_name( $attendee_id ) {
		$trip = self::summary( $attendee_id );
		if ( null === $trip ) {
			return '';
		}
		$what = '' !== $trip['resource'] ? $trip['resource'] : $trip['service'];
		/* translators: 1: vehicle, 2: where the transfer starts, 3: where it ends, 4: pickup date and time. */
		return sprintf( __( '%1$s: %2$s → %3$s, %4$s', 'arn-smart-site-utilities-for-elementor' ), $what, $trip['from'], $trip['to'], mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $trip['pickup'] . ':00' ) );
	}

	/**
	 * The trip an error belongs to (one trip in this edition).
	 *
	 * @param WP_Error $error Error of quote() or book().
	 * @return string outbound.
	 */
	public static function leg_of( WP_Error $error ) {
		return 'outbound';
	}

	/* Helpers ------------------------------------------------------------------------------ */

	/**
	 * The request with its defaults and cleaned counts.
	 *
	 * @param array $args Raw request.
	 * @return array
	 */
	private static function request_args( array $args ) {
		$args            = array_merge(
			array(
				'route_id'       => 0,
				'reverse'        => false,
				'service_id'     => 0,
				'pickup'         => '',
				'return'         => '',
				'people'         => 1,
				'bags'           => 0,
				'extras'         => array(),
				'source'         => 'front',
				'client_id'      => 0,
				'payment'        => null,
				'status'         => '',
				'channel'        => 'direct',
				'external_ref'   => '',
				'import'         => array(),
				'allow_conflict' => false,
			),
			$args
		);
		$args['reverse'] = ! empty( $args['reverse'] );
		$args['people']  = is_numeric( $args['people'] ) ? max( 0, min( self::MAX_PEOPLE, (int) $args['people'] ) ) : 0;
		$args['bags']    = is_numeric( $args['bags'] ) ? max( 0, min( self::MAX_PEOPLE, (int) $args['bags'] ) ) : 0;
		return $args;
	}

	/**
	 * The route, the service and the vehicle of a request: an active route (driven
	 * back only when it runs both ways), its active vehicle of a kind that may be
	 * booked by the trip, and a trip service linked to it (public for a visitor).
	 *
	 * @param array $args  Request (request_args()).
	 * @param bool  $front A visitor's request.
	 * @return array|WP_Error array( route row, service row, resource row ): bookings_route, bookings_resource, bookings_service.
	 */
	private static function resolve( array $args, $front ) {
		$route = ARNSMESU_Bookings_Routes::get( (int) $args['route_id'] );
		if ( null === $route || 'active' !== $route['status'] || ( $args['reverse'] && ! ARNSMESU_Bookings_Routes::both_ways( $route ) ) ) {
			return new WP_Error( 'bookings_route', __( 'This transfer cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$resource = ARNSMESU_Bookings_Catalog::resource( (int) $route['resource_id'] );
		if ( null === $resource || 'active' !== $resource['status'] || ! in_array( (string) $resource['kind'], ARNSMESU_Bookings_Catalog::kinds_for_unit( self::UNIT ), true ) ) {
			return new WP_Error( 'bookings_resource', __( 'This vehicle cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		foreach ( self::services( (int) $resource['id'], $front ) as $service ) {
			if ( ! (int) $args['service_id'] || (int) $service['id'] === (int) $args['service_id'] ) {
				return array( $route, $service, $resource );
			}
		}
		return new WP_Error( 'bookings_service', __( 'This service cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * The first reason a trip cannot be booked by this writer (the occupancy
	 * aside): the time's rules for a visitor, only the passengers' count for staff.
	 * A group larger than the price covers is not a reason: it sends a request.
	 *
	 * @param array $service  Service row.
	 * @param array $resource Vehicle row.
	 * @param array $range    range().
	 * @param array $args     Request (request_args()).
	 * @param bool  $front    A visitor's request.
	 * @return WP_Error|null
	 */
	private static function problem( array $service, array $resource, array $range, array $args, $front ) {
		if ( $args['people'] < 1 ) {
			return new WP_Error( 'bookings_guests', __( 'Please name at least one passenger.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! $front ) {
			return null;
		}
		$checked = self::check( $service, $resource, $range );
		return true === $checked ? null : $checked;
	}

	/**
	 * The breakdown stored on a place (attendees.price_lines), with the route's ends as they were named.
	 *
	 * @param array  $price price().
	 * @param array  $route Route row.
	 * @param string $from  Where the trip starts.
	 * @param string $to    Where it ends.
	 * @param bool   $group A group's request without a price.
	 * @return array
	 */
	private static function stored_lines( array $price, array $route, $from, $to, $group ) {
		return array(
			'v'            => 1,
			'unit'         => self::UNIT,
			'count'        => 1,
			'currency'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'leg'          => 'outbound',
			'route'        => (int) $route['id'],
			'from'         => (string) $from,
			'to'           => (string) $to,
			'group'        => (bool) $group,
			'lines'        => $price['lines'],
			'extras'       => array(),
			'fees'         => array(),
			'subtotal'     => $price['subtotal'],
			'extras_total' => 0,
			'fees_total'   => 0,
			'total'        => $price['total'],
		);
	}

	/**
	 * A trip's range from its pickup moment and drive time.
	 *
	 * @param array        $service Service row.
	 * @param int          $start   Pickup, UTC timestamp.
	 * @param int          $minutes Drive time.
	 * @param DateTimeZone $zone    The vehicle's time zone.
	 * @return array range().
	 */
	private static function span( array $service, $start, $minutes, DateTimeZone $zone ) {
		$end  = (int) $start + (int) $minutes * MINUTE_IN_SECONDS;
		$from = ( new DateTimeImmutable( '@' . (int) $start ) )->setTimezone( $zone );
		$to   = ( new DateTimeImmutable( '@' . $end ) )->setTimezone( $zone );
		return array(
			'unit'        => self::UNIT,
			'zone'        => $zone->getName(),
			'date'        => $from->format( 'Y-m-d' ),
			'end_date'    => $to->format( 'Y-m-d' ),
			'duration'    => (int) $minutes,
			'start'       => (int) $start,
			'end'         => $end,
			'block_start' => (int) $start - (int) $service['buffer_before'] * MINUTE_IN_SECONDS,
			'block_end'   => $end + (int) $service['buffer_after'] * MINUTE_IN_SECONDS,
			'start_local' => $from->format( 'Y-m-d H:i' ),
			'end_local'   => $to->format( 'Y-m-d H:i' ),
		);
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
			if ( $minute >= $range[0] && $minute < $range[1] ) {
				return true;
			}
		}
		return false;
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
}
