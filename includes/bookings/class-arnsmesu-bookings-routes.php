<?php
/**
 * Bookings: transfer routes (konaklama-d/PLAN.md d10 and 7.2; 4.0.0-d2, Free).
 *
 * A route has one price per trip in this edition: where it starts and ends
 * (the name of an area such as "Airport"; a location ARN Smart Vendix set
 * stays as it is), the vehicle that drives it (a unit of a kind that may be
 * booked by the trip), its price, the most passengers the price covers (a
 * larger group sends a request), the drive time (the vehicle is held that
 * long) and whether it is driven both ways. The rows are those of ARN Smart
 * Vendix's routes table with the same columns, so they stay when the site
 * moves to ARN Smart Vendix, where a route may have a row per vehicle class
 * (the price matrix), a price per passenger and a return discount. Coming back
 * from ARN Smart Vendix, the first active row of a route is its price here,
 * the price per passenger still counted.
 *
 * A route a booking uses (attendees.route_id) is never deleted: deleting it
 * switches it off.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Routes {

	/** Longest drive time of a route, in minutes. */
	const MAX_DURATION = 1440;

	/** Most passengers a route may name. */
	const MAX_PEOPLE = 100;

	/* Reading ------------------------------------------------------------------------ */

	/**
	 * One route.
	 *
	 * @param int $id Route.
	 * @return array|null Row.
	 */
	public static function get( $id ) {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'routes' ), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * The routes in their order (sort, name, id).
	 *
	 * @param bool $active_only Only active routes.
	 * @return array[] Rows.
	 */
	public static function all( $active_only = false ) {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return array();
		}
		$table = ARNSMESU_Bookings_Schema::table( 'routes' );
		$rows  = $active_only
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY sort ASC, name ASC, id ASC', $table, 'active' ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY status = 'active' DESC, sort ASC, name ASC, id ASC", $table ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return (array) $rows;
	}

	/**
	 * Whether a route is driven both ways (its settings; yes unless they say no).
	 *
	 * @param array $route Route row.
	 * @return bool
	 */
	public static function both_ways( array $route ) {
		$settings = isset( $route['settings'] ) ? json_decode( (string) $route['settings'], true ) : array();
		return ! is_array( $settings ) || ! isset( $settings['both_ways'] ) || ! empty( $settings['both_ways'] );
	}

	/**
	 * Names of the locations ARN Smart Vendix keeps, by id (one query).
	 *
	 * @return array<int,string>
	 */
	public static function location_names() {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return array();
		}
		$names = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM %i', ARNSMESU_Bookings_Schema::table( 'locations' ) ), ARRAY_A ) as $location ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$names[ (int) $location['id'] ] = (string) $location['name'];
		}
		return $names;
	}

	/**
	 * The two ends of a route as the visitor chooses them: a key (the location's,
	 * else the area name's) and the label (the area name, else the location's name).
	 *
	 * @param array             $route Route row.
	 * @param array<int,string> $names location_names().
	 * @return array from and to: key and label each.
	 */
	public static function ends( array $route, array $names ) {
		$ends = array();
		foreach ( array(
			'from' => 'origin',
			'to'   => 'destination',
		) as $end => $column ) {
			$location     = (int) $route[ $column . '_location_id' ];
			$text         = trim( (string) $route[ $column ] );
			$ends[ $end ] = array(
				'key'   => self::place_key( $location, $text ),
				'label' => '' !== $text || ! isset( $names[ $location ] ) ? $text : $names[ $location ],
			);
		}
		return $ends;
	}

	/**
	 * The key of a place: "l<id>" for a location, else "t" and a short hash of the area name.
	 *
	 * @param int    $location_id Location (0: none).
	 * @param string $text        Area name.
	 * @return string
	 */
	public static function place_key( $location_id, $text ) {
		if ( (int) $location_id ) {
			return 'l' . (int) $location_id;
		}
		return 't' . substr( md5( mb_strtolower( trim( (string) $text ) ) ), 0, 12 );
	}

	/**
	 * A route's label: "From → To" (reversed for the way back).
	 *
	 * @param array             $route   Route row.
	 * @param array<int,string> $names   location_names().
	 * @param bool              $reverse Driven from its end to its start.
	 * @return string
	 */
	public static function label( array $route, array $names, $reverse = false ) {
		$ends = self::ends( $route, $names );
		$from = $reverse ? $ends['to']['label'] : $ends['from']['label'];
		$to   = $reverse ? $ends['from']['label'] : $ends['to']['label'];
		/* translators: 1: where a transfer starts, 2: where it ends. */
		return sprintf( __( '%1$s → %2$s', 'arn-smart-site-utilities-for-elementor' ), $from, $to );
	}

	/**
	 * The places routes start or end at, and where each one leads (both ways for
	 * a route driven both ways).
	 *
	 * @param array[] $routes Route rows.
	 * @return array places (key => label, by label) and links (from key => to keys).
	 */
	public static function places( array $routes ) {
		$names  = self::location_names();
		$places = array();
		$links  = array();
		foreach ( $routes as $route ) {
			$ends                            = self::ends( $route, $names );
			$places[ $ends['from']['key'] ]  = $ends['from']['label'];
			$places[ $ends['to']['key'] ]    = $ends['to']['label'];
			$links[ $ends['from']['key'] ][] = $ends['to']['key'];
			if ( self::both_ways( $route ) ) {
				$links[ $ends['to']['key'] ][] = $ends['from']['key'];
			}
		}
		asort( $places, SORT_NATURAL | SORT_FLAG_CASE );
		foreach ( $links as $key => $list ) {
			$links[ $key ] = array_values( array_unique( $list ) );
		}
		return array(
			'places' => $places,
			'links'  => $links,
		);
	}

	/**
	 * The routes between two places, with the way each is driven (reverse: from its end to its start).
	 *
	 * @param array[] $routes Route rows.
	 * @param string  $from   Place key.
	 * @param string  $to     Place key.
	 * @return array[] Each: route (row) and reverse (bool), in the routes' order.
	 */
	public static function between( array $routes, $from, $to ) {
		$names = self::location_names();
		$found = array();
		foreach ( $routes as $route ) {
			$ends = self::ends( $route, $names );
			if ( $ends['from']['key'] === $from && $ends['to']['key'] === $to ) {
				$found[] = array(
					'route'   => $route,
					'reverse' => false,
				);
			} elseif ( $ends['from']['key'] === $to && $ends['to']['key'] === $from && self::both_ways( $route ) ) {
				$found[] = array(
					'route'   => $route,
					'reverse' => true,
				);
			}
		}
		return $found;
	}

	/* Saving ------------------------------------------------------------------------- */

	/**
	 * Adds or changes a route: one price per trip. The columns this edition does
	 * not write (a location at an end, the price per passenger, the return
	 * discount) keep the values ARN Smart Vendix gave them.
	 *
	 * @param array $input Raw fields: name, origin, destination, resource_id, price, max_people,
	 *                     duration, both_ways, sort, status.
	 * @param int   $id    Route to change, 0 for a new one.
	 * @return int|WP_Error Route id: arnsmesu_bk_route_places, arnsmesu_bk_route_vehicle,
	 *                      arnsmesu_bk_route_duration, arnsmesu_bk_route_duplicate, arnsmesu_bk_missing,
	 *                      arnsmesu_bk_write.
	 */
	public static function save( array $input, $id = 0 ) {
		global $wpdb;
		$table = ARNSMESU_Bookings_Schema::table( 'routes' );
		$old   = $id ? self::get( $id ) : null;
		if ( $id && null === $old ) {
			return new WP_Error( 'arnsmesu_bk_missing', __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$ends = array();
		foreach ( array( 'origin', 'destination' ) as $column ) {
			$location        = null === $old ? 0 : (int) $old[ $column . '_location_id' ];
			$text            = isset( $input[ $column ] ) && is_scalar( $input[ $column ] ) ? mb_substr( sanitize_text_field( (string) $input[ $column ] ), 0, 190 ) : '';
			$ends[ $column ] = array( $location, $text );
		}
		$from = self::place_key( $ends['origin'][0], $ends['origin'][1] );
		$to   = self::place_key( $ends['destination'][0], $ends['destination'][1] );
		if ( ( ! $ends['origin'][0] && '' === $ends['origin'][1] ) || ( ! $ends['destination'][0] && '' === $ends['destination'][1] ) || $from === $to ) {
			return new WP_Error( 'arnsmesu_bk_route_places', __( 'Enter where the route starts and where it ends: two different places.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$resource = ARNSMESU_Bookings_Catalog::resource( isset( $input['resource_id'] ) ? absint( $input['resource_id'] ) : 0 );
		if ( null === $resource || ! in_array( (string) $resource['kind'], ARNSMESU_Bookings_Catalog::kinds_for_unit( ARNSMESU_Bookings_Transfer::UNIT ), true ) ) {
			return new WP_Error( 'arnsmesu_bk_route_vehicle', __( 'Choose the vehicle that drives this route.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$duration = isset( $input['duration'] ) && is_numeric( $input['duration'] ) ? (int) $input['duration'] : 0;
		if ( $duration < 5 || $duration > self::MAX_DURATION ) {
			return new WP_Error( 'arnsmesu_bk_route_duration', __( 'Enter the drive time in minutes, from 5 to 1440.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		foreach ( self::all() as $row ) {
			if ( (int) $row['id'] === (int) $id ) {
				continue;
			}
			$ends_of = self::ends( $row, array() );
			$same    = ( $ends_of['from']['key'] === $from && $ends_of['to']['key'] === $to ) || ( $ends_of['from']['key'] === $to && $ends_of['to']['key'] === $from && self::both_ways( $row ) );
			if ( $same ) {
				return new WP_Error( 'arnsmesu_bk_route_duplicate', __( 'This route already has a price.', 'arn-smart-site-utilities-for-elementor' ) );
			}
		}

		$settings = $old && $old['settings'] ? json_decode( (string) $old['settings'], true ) : array();
		$settings = is_array( $settings ) ? $settings : array();

		$settings['both_ways'] = ! empty( $input['both_ways'] );
		$values                = array(
			'name'        => isset( $input['name'] ) && is_scalar( $input['name'] ) ? mb_substr( sanitize_text_field( (string) $input['name'] ), 0, 190 ) : '',
			'origin'      => $ends['origin'][1],
			'destination' => $ends['destination'][1],
			'resource_id' => (int) $resource['id'],
			'price'       => isset( $input['price'] ) && is_numeric( $input['price'] ) ? max( 0, round( (float) $input['price'], 4 ) ) : 0,
			'max_people'  => isset( $input['max_people'] ) && is_numeric( $input['max_people'] ) ? max( 0, min( self::MAX_PEOPLE, (int) $input['max_people'] ) ) : 0,
			'duration'    => $duration,
			'settings'    => wp_json_encode( $settings ),
			'sort'        => isset( $input['sort'] ) && is_numeric( $input['sort'] ) ? (int) $input['sort'] : 0,
			'status'      => isset( $input['status'] ) && 'inactive' === $input['status'] ? 'inactive' : 'active',
			'updated_gmt' => gmdate( 'Y-m-d H:i:s' ),
		);
		if ( $id ) {
			$written = $wpdb->update( $table, $values, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return false === $written ? self::write_failed() : (int) $id;
		}
		$values['created_gmt'] = $values['updated_gmt'];
		if ( false === $wpdb->insert( $table, $values ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			return self::write_failed();
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Deletes a route; a route a booking uses is switched off instead.
	 *
	 * @param int $id Route.
	 * @return string deleted, inactive or missing.
	 */
	public static function delete( $id ) {
		global $wpdb;
		if ( null === self::get( $id ) ) {
			return 'missing';
		}
		$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE route_id = %d', ARNSMESU_Bookings_Schema::table( 'attendees' ), (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $used ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				ARNSMESU_Bookings_Schema::table( 'routes' ),
				array(
					'status'      => 'inactive',
					'updated_gmt' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( 'id' => (int) $id )
			);
			return 'inactive';
		}
		$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'routes' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return 'deleted';
	}

	/** @return WP_Error */
	private static function write_failed() {
		return new WP_Error( 'arnsmesu_bk_write', __( 'The change could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
	}
}
