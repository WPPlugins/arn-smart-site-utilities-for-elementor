<?php
/**
 * Bookings: the records staff manage on the Appointments screen — services, the
 * site's weekly hours and its closing days — with the checks every save goes
 * through.
 *
 * Every service saved here is given by the one Calendar (a link to it is added;
 * links ARN Smart Vendix made to its own staff or rooms stay). Stays and
 * rentals (4.0.0-d) have their own records: units (resources of a kind that is
 * booked by the night or the day, with their identical units in quantity) and
 * the plans they are booked through (services of unit night or day linked to
 * their unit), saved by save_unit() and save_plan(). A service an
 * appointment uses is never deleted: deleting it switches it off (status
 * "inactive"), so its appointments keep their service. Saving marks the row as
 * changed (updated_gmt), which also keeps the rows the setup wizard wrote out of
 * Undo setup (their hash no longer matches).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Catalog {

	/** Who may book a service: everyone, or only staff on the screen (members-only services are ARN Smart Vendix's). */
	const VISIBILITY = array( 'public', 'hidden' );

	/**
	 * Units a service is booked by: slot (a time of the day, appointments), night
	 * and day (stays and rentals, 4.0.0-d), trip (a transfer, ARN Smart Vendix's).
	 */
	const UNITS = array( 'slot', 'night', 'day', 'trip' );

	/** Kinds of the site's closing days: closed, and the dates a stay may not start or end on (whole days). */
	const CLOSING_KINDS = array( 'off', 'no_checkin', 'no_checkout' );

	/* Reading ------------------------------------------------------------------- */

	/**
	 * The kinds a resource may be, from one registry (konaklama-d/PLAN.md d2): the
	 * Calendar's staff and ARN Smart Vendix's room and equipment (time slots),
	 * and the stays' and rentals' unit (a room type or a rental unit with its
	 * identical units in quantity), vehicle and boat. The filter
	 * arnsmesu_bookings_resource_kinds adds or changes kinds; a kind without a
	 * label or a unit it may be booked by is left out.
	 *
	 * @return array<string,array> Kind => label, units (of UNITS) and icon (a Dashicons class), in order.
	 */
	public static function resource_kinds() {
		$kinds = array(
			'staff'     => array(
				'label' => __( 'Staff member', 'arn-smart-site-utilities-for-elementor' ),
				'units' => array( 'slot' ),
				'icon'  => 'dashicons-admin-users',
			),
			'room'      => array(
				'label' => __( 'Room', 'arn-smart-site-utilities-for-elementor' ),
				'units' => array( 'slot' ),
				'icon'  => 'dashicons-building',
			),
			'equipment' => array(
				'label' => __( 'Equipment', 'arn-smart-site-utilities-for-elementor' ),
				'units' => array( 'slot' ),
				'icon'  => 'dashicons-admin-tools',
			),
			'unit'      => array(
				'label' => __( 'Room type or rental unit', 'arn-smart-site-utilities-for-elementor' ),
				'units' => array( 'night', 'day' ),
				'icon'  => 'dashicons-admin-home',
			),
			'vehicle'   => array(
				'label' => __( 'Vehicle', 'arn-smart-site-utilities-for-elementor' ),
				'units' => array( 'day', 'trip' ),
				'icon'  => 'dashicons-car',
			),
			'boat'      => array(
				'label' => __( 'Boat', 'arn-smart-site-utilities-for-elementor' ),
				'units' => array( 'day', 'night', 'trip' ),
				'icon'  => 'dashicons-sos',
			),
		);

		$filtered = apply_filters( 'arnsmesu_bookings_resource_kinds', $kinds );
		$clean    = array();
		foreach ( is_array( $filtered ) ? $filtered : $kinds as $kind => $info ) {
			$kind  = substr( sanitize_key( (string) $kind ), 0, 20 );
			$units = is_array( $info ) && isset( $info['units'] ) ? array_values( array_intersect( self::UNITS, (array) $info['units'] ) ) : array();
			if ( '' === $kind || ! $units || ! isset( $info['label'] ) || '' === (string) $info['label'] ) {
				continue;
			}
			$clean[ $kind ] = array(
				'label' => (string) $info['label'],
				'units' => $units,
				'icon'  => isset( $info['icon'] ) ? sanitize_html_class( (string) $info['icon'] ) : '',
			);
		}
		return $clean;
	}

	/**
	 * The kinds that may give a service of one unit.
	 *
	 * @param string $unit One of UNITS.
	 * @return string[]
	 */
	public static function kinds_for_unit( $unit ) {
		$kinds = array();
		foreach ( self::resource_kinds() as $kind => $info ) {
			if ( in_array( $unit, $info['units'], true ) ) {
				$kinds[] = $kind;
			}
		}
		return $kinds;
	}

	/**
	 * Every service of one unit (the Appointments screen: time slots), active first, then by sort and name.
	 *
	 * @param string $unit One of UNITS.
	 * @return array[]
	 */
	public static function services( $unit = 'slot' ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE unit = %s ORDER BY status = 'active' DESC, sort ASC, name ASC, id ASC", ARNSMESU_Bookings_Schema::table( 'services' ), (string) $unit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * One resource.
	 *
	 * @param int $id Resource ID.
	 * @return array|null
	 */
	public static function resource( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'resources' ), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * One service.
	 *
	 * @param int $id Service ID.
	 * @return array|null
	 */
	public static function service( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'services' ), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * Whether the Calendar gives a service.
	 *
	 * @param int $service_id Service.
	 * @return bool
	 */
	public static function on_calendar( $service_id ) {
		global $wpdb;
		$calendar = ARNSMESU_Bookings_Calendar::id();
		return $calendar && 0 < (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE service_id = %d AND resource_id = %d', ARNSMESU_Bookings_Schema::table( 'resource_services' ), (int) $service_id, $calendar ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * The site's weekly rows as the screen shows them.
	 *
	 * @return array[] weekday, start and end (H:i), kind.
	 */
	public static function site_hours() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT weekday, start_local, end_local, kind FROM %i WHERE owner_type = %s AND owner_id = 0 ORDER BY weekday, kind DESC, start_local', ARNSMESU_Bookings_Schema::table( 'schedules' ), 'site' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$list = array();
		foreach ( $rows as $row ) {
			$list[] = array(
				'weekday' => (int) $row['weekday'],
				'start'   => substr( $row['start_local'], 0, 5 ),
				'end'     => '23:59:59' === $row['end_local'] ? '24:00' : substr( $row['end_local'], 0, 5 ),
				'kind'    => $row['kind'],
			);
		}
		return $list;
	}

	/**
	 * The site's closing days from today on.
	 *
	 * @return array[]
	 */
	public static function closing_days() {
		global $wpdb;
		$today = ( new DateTimeImmutable( 'today', wp_timezone() ) )->format( 'Y-m-d' );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE owner_type = %s AND owner_id = 0 AND date_to >= %s ORDER BY date_from, start_local', ARNSMESU_Bookings_Schema::table( 'exceptions' ), 'site', $today ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/* Saving -------------------------------------------------------------------- */

	/**
	 * Adds or changes a service; the Calendar gives it. How many days a departure
	 * lasts (ARNSMESU_Bookings_Classes::clean_departure()) is written only when the
	 * input names departure_days; the other keys of services.settings stay.
	 *
	 * @param array $input Raw fields (name, duration, buffer_before, buffer_after, capacity,
	 *                     price, min_notice, max_ahead_days, cancel_until, visibility, status,
	 *                     departure_days, departure_end).
	 * @param int   $id    Service to change, 0 for a new one.
	 * @return int|WP_Error Service ID.
	 */
	public static function save_service( array $input, $id = 0 ) {
		global $wpdb;
		$name = self::text( $input, 'name' );
		if ( '' === $name ) {
			return new WP_Error( 'arnsmesu_bk_name', __( 'Enter a name.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$departure = array_key_exists( 'departure_days', $input ) ? ARNSMESU_Bookings_Classes::clean_departure( $input ) : null;
		if ( is_wp_error( $departure ) ) {
			return $departure;
		}
		$calendar = ARNSMESU_Bookings_Calendar::ensure();
		if ( ! $calendar ) {
			return new WP_Error( 'arnsmesu_bk_calendar', __( 'The calendar could not be made. Check that the database user may create tables, then open this screen again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$values = array(
			'name'           => $name,
			'duration'       => self::bounded( $input, 'duration', 60, 5, 1440 ),
			'buffer_before'  => self::bounded( $input, 'buffer_before', 0, 0, 240 ),
			'buffer_after'   => self::bounded( $input, 'buffer_after', 0, 0, 240 ),
			'capacity'       => self::bounded( $input, 'capacity', 1, 1, 500 ),
			'price'          => isset( $input['price'] ) && is_numeric( $input['price'] ) ? max( 0, round( (float) $input['price'], 4 ) ) : 0,
			'min_notice'     => self::bounded( $input, 'min_notice', 0, 0, 43200 ),
			'max_ahead_days' => self::bounded( $input, 'max_ahead_days', 0, 0, 730 ),
			'cancel_until'   => self::bounded( $input, 'cancel_until', 0, 0, 43200 ),
			'visibility'     => self::choice( $input, 'visibility', self::VISIBILITY ),
			'status'         => self::choice( $input, 'status', array( 'active', 'inactive' ) ),
			'updated_gmt'    => current_time( 'mysql', true ),
		);
		$table  = ARNSMESU_Bookings_Schema::table( 'services' );
		if ( $id ) {
			$old = self::service( $id );
			if ( ! $old ) {
				return new WP_Error( 'arnsmesu_bk_missing', __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			// A stay plan is never given by the Calendar (save_plan()).
			if ( 'slot' !== (string) $old['unit'] ) {
				return new WP_Error( 'arnsmesu_bk_service_kind', __( 'This service is booked by the night or the day; change it with its unit.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			if ( null !== $departure ) {
				$settings           = $old['settings'] ? json_decode( (string) $old['settings'], true ) : array();
				$values['settings'] = wp_json_encode( array_merge( is_array( $settings ) ? $settings : array(), $departure ) );
			}
			$wpdb->update( $table, $values, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} else {
			if ( null !== $departure ) {
				$values['settings'] = wp_json_encode( $departure );
			}
			$values['created_gmt'] = $values['updated_gmt'];
			if ( false === $wpdb->insert( $table, $values ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				return new WP_Error( 'arnsmesu_bk_write', __( 'The entry could not be saved.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$id = (int) $wpdb->insert_id;
		}
		self::link( (int) $id, $calendar );
		return (int) $id;
	}

	/**
	 * Adds or changes a stay or rental unit (a resource of a kind booked by the night or the day).
	 *
	 * @param array $input Raw fields (name, kind, quantity, post_id, sort, status).
	 * @param int   $id    Unit to change, 0 for a new one.
	 * @return int|WP_Error Resource ID.
	 */
	public static function save_unit( array $input, $id = 0 ) {
		global $wpdb;
		$name = self::text( $input, 'name' );
		if ( '' === $name ) {
			return new WP_Error( 'arnsmesu_bk_name', __( 'Enter a name.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$kinds = array_values( array_unique( array_merge( self::kinds_for_unit( 'night' ), self::kinds_for_unit( 'day' ) ) ) );
		$old   = $id ? self::resource( $id ) : null;
		if ( $id && ( null === $old || ! in_array( (string) $old['kind'], $kinds, true ) ) ) {
			return new WP_Error( 'arnsmesu_bk_missing', __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$values = array(
			'kind'        => self::choice( $input, 'kind', $kinds ),
			'name'        => $name,
			'post_id'     => isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) ? absint( $input['post_id'] ) : ( $old ? (int) $old['post_id'] : 0 ),
			'quantity'    => self::bounded( $input, 'quantity', 1, 1, 500 ),
			'sort'        => self::bounded( $input, 'sort', 0, -1000, 1000 ),
			'status'      => self::choice( $input, 'status', array( 'active', 'inactive' ) ),
			'updated_gmt' => current_time( 'mysql', true ),
		);
		$table  = ARNSMESU_Bookings_Schema::table( 'resources' );
		if ( $id ) {
			$wpdb->update( $table, $values, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return (int) $id;
		}
		$values['created_gmt'] = $values['updated_gmt'];
		if ( false === $wpdb->insert( $table, $values ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			return new WP_Error( 'arnsmesu_bk_write', __( 'The entry could not be saved.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Adds or changes the plan a unit is booked through (a service of unit night
	 * or day linked to the unit). A new plan without a unit is by the night; a
	 * changed one keeps its unit. Its price is the price of a night or day that
	 * no rate covers (ARNSMESU_Bookings_Rates).
	 *
	 * @param array $input Raw fields (name, unit, resource_id, price, min_notice, max_ahead_days,
	 *                     cancel_until, visibility, status).
	 * @param int   $id    Plan to change, 0 for a new one.
	 * @return int|WP_Error Service ID.
	 */
	public static function save_plan( array $input, $id = 0 ) {
		global $wpdb;
		$name = self::text( $input, 'name' );
		if ( '' === $name ) {
			return new WP_Error( 'arnsmesu_bk_name', __( 'Enter a name.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$old = $id ? self::service( $id ) : null;
		if ( $id && ( null === $old || ! in_array( (string) $old['unit'], ARNSMESU_Bookings_Stay::UNITS, true ) ) ) {
			return new WP_Error( 'arnsmesu_bk_missing', __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$unit     = isset( $input['unit'] ) && in_array( $input['unit'], ARNSMESU_Bookings_Stay::UNITS, true ) ? (string) $input['unit'] : ( $old ? (string) $old['unit'] : 'night' );
		$resource = self::resource( isset( $input['resource_id'] ) && is_numeric( $input['resource_id'] ) ? absint( $input['resource_id'] ) : 0 );
		if ( null === $resource || ! in_array( (string) $resource['kind'], self::kinds_for_unit( $unit ), true ) ) {
			return new WP_Error( 'arnsmesu_bk_service_kind', __( 'Choose a unit that can be booked this way (by the night or by the day).', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$values = array(
			'name'           => $name,
			'unit'           => $unit,
			'price'          => isset( $input['price'] ) && is_numeric( $input['price'] ) ? max( 0, round( (float) $input['price'], 4 ) ) : 0,
			'min_notice'     => self::bounded( $input, 'min_notice', 0, 0, 43200 ),
			'max_ahead_days' => self::bounded( $input, 'max_ahead_days', 0, 0, 730 ),
			'cancel_until'   => self::bounded( $input, 'cancel_until', 0, 0, 43200 ),
			'visibility'     => self::choice( $input, 'visibility', self::VISIBILITY ),
			'status'         => self::choice( $input, 'status', array( 'active', 'inactive' ) ),
			'updated_gmt'    => current_time( 'mysql', true ),
		);
		$table  = ARNSMESU_Bookings_Schema::table( 'services' );
		if ( $id ) {
			$wpdb->update( $table, $values, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} else {
			$values['created_gmt'] = $values['updated_gmt'];
			if ( false === $wpdb->insert( $table, $values ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				return new WP_Error( 'arnsmesu_bk_write', __( 'The entry could not be saved.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$id = (int) $wpdb->insert_id;
		}
		self::link( (int) $id, (int) $resource['id'] );
		return (int) $id;
	}

	/**
	 * Lets the Calendar give a service (a link that exists already stays as it is).
	 *
	 * @param int $service_id  Service.
	 * @param int $calendar_id Calendar.
	 * @return void
	 */
	public static function link( $service_id, $calendar_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( resource_id, service_id ) VALUES ( %d, %d )', ARNSMESU_Bookings_Schema::table( 'resource_services' ), (int) $calendar_id, (int) $service_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Links a service, resource or location to a post (a unit's or a tour's page,
	 * a staff member's profile). Only post_id is written: the row's other columns
	 * and updated_gmt stay, and a row the setup wizard wrote that nobody changed
	 * keeps an up-to-date hash, so Undo setup still removes it
	 * (ARNSMESU_Setup_Wizard_Bookings::unchanged()).
	 *
	 * @param string $table   services|resources|locations.
	 * @param int    $id      Row ID.
	 * @param int    $post_id Post ID, 0 to remove the link.
	 * @return bool Whether the row exists and now points to the post (false for another table, a
	 *              missing row or post, or a failed write).
	 */
	public static function link_post( string $table, int $id, int $post_id ): bool {
		global $wpdb;
		if ( ! in_array( $table, array( 'services', 'resources', 'locations' ), true ) || $id < 1 || $post_id < 0 || ( $post_id > 0 && ! get_post( $post_id ) ) ) {
			return false;
		}
		$name    = ARNSMESU_Bookings_Schema::table( $table );
		$current = $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM %i WHERE id = %d', $name, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( null === $current ) {
			return false;
		}
		if ( $post_id === (int) $current ) {
			return true;
		}
		$keep    = class_exists( 'ARNSMESU_Setup_Wizard_Bookings' ) && ARNSMESU_Setup_Wizard_Bookings::unchanged( $table, $id );
		$written = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$name,
			array( 'post_id' => $post_id ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);
		if ( false === $written ) {
			return false;
		}
		if ( $keep ) {
			ARNSMESU_Setup_Wizard_Bookings::stamp( $table, $id );
		}
		return true;
	}

	/**
	 * Deletes a service, or switches it off while an appointment uses it.
	 *
	 * @param int $id Service ID.
	 * @return string deleted|inactive|missing.
	 */
	public static function delete_service( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( ! self::service( $id ) ) {
			return 'missing';
		}
		$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE service_id = %d', ARNSMESU_Bookings_Schema::table( 'bookings' ), $id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE service_id = %d', ARNSMESU_Bookings_Schema::table( 'programs' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$table = ARNSMESU_Bookings_Schema::table( 'services' );
		if ( $used ) {
			$wpdb->update( $table, array( 'status' => 'inactive', 'updated_gmt' => current_time( 'mysql', true ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return 'inactive';
		}
		$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'resource_services' ), array( 'service_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return 'deleted';
	}

	/**
	 * Deletes a stay or rental unit with its plan links, its own prices and its own
	 * hours and closed days (ARN Smart Vendix's), or switches it off while a booking uses it.
	 *
	 * @param int $id Unit (resource) ID.
	 * @return string deleted|inactive|missing (missing also for a resource that is not a unit).
	 */
	public static function delete_unit( $id ) {
		global $wpdb;
		$id    = (int) $id;
		$unit  = self::resource( $id );
		$kinds = array_merge( self::kinds_for_unit( 'night' ), self::kinds_for_unit( 'day' ) );
		if ( null === $unit || ! in_array( (string) $unit['kind'], $kinds, true ) ) {
			return 'missing';
		}
		$table = ARNSMESU_Bookings_Schema::table( 'resources' );
		$used  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resource_id = %d', ARNSMESU_Bookings_Schema::table( 'booking_resources' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $used ) {
			$wpdb->update( $table, array( 'status' => 'inactive', 'updated_gmt' => current_time( 'mysql', true ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return 'inactive';
		}
		$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'resource_services' ), array( 'resource_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'rates' ), array( 'resource_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		foreach ( array( 'schedules', 'exceptions' ) as $part ) {
			$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				ARNSMESU_Bookings_Schema::table( $part ),
				array(
					'owner_type' => 'resource',
					'owner_id'   => $id,
				),
				array( '%s', '%d' )
			);
		}
		$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return 'deleted';
	}

	/**
	 * Replaces the site's weekly hours (the Calendar's hours).
	 *
	 * @param array $hours Raw rows (see clean_week()).
	 * @return true|WP_Error
	 */
	public static function save_site_hours( array $hours ) {
		global $wpdb;
		$clean = self::clean_week( $hours );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$table = ARNSMESU_Bookings_Schema::table( 'schedules' );
		$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$table,
			array(
				'owner_type' => 'site',
				'owner_id'   => 0,
			),
			array( '%s', '%d' )
		);
		foreach ( $clean as $row ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				$table,
				array(
					'owner_type'  => 'site',
					'owner_id'    => 0,
					'weekday'     => $row['weekday'],
					'start_local' => $row['start'] . ':00',
					'end_local'   => '24:00' === $row['end'] ? '23:59:59' : $row['end'] . ':00',
					'kind'        => $row['kind'],
				),
				array( '%s', '%d', '%d', '%s', '%s', '%s' )
			);
		}
		return true;
	}

	/**
	 * Adds a closing day (or days, or part of a day) of the site, or a date a stay
	 * may not start or end on (kind no_checkin or no_checkout, whole days only).
	 *
	 * @param array $input Raw fields (date_from, date_to, start, end, label, kind: CLOSING_KINDS, default off).
	 * @return int|WP_Error Exception ID.
	 */
	public static function add_closing( array $input ) {
		global $wpdb;
		$from = self::date( $input, 'date_from' );
		$to   = self::date( $input, 'date_to' );
		$to   = '' === $to ? $from : $to;
		if ( '' === $from || $to < $from ) {
			return new WP_Error( 'arnsmesu_bk_off_dates', __( 'Enter a first and a last day; the last day cannot be before the first.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$start = self::clock( $input, 'start' );
		$end   = self::clock( $input, 'end' );
		if ( ( '' === $start ) !== ( '' === $end ) || ( '' !== $start && strcmp( $start, $end ) >= 0 ) ) {
			return new WP_Error( 'arnsmesu_bk_off_times', __( 'Leave both times empty for whole days, or enter a start before the end.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$kind = self::choice( $input, 'kind', self::CLOSING_KINDS );
		if ( in_array( $kind, ARNSMESU_Bookings_Time::STAY_RULES, true ) && '' !== $start ) {
			return new WP_Error( 'arnsmesu_bk_off_whole', __( 'No check-in and no check-out days are whole days: leave both times empty.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$now = current_time( 'mysql', true );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( 'exceptions' ),
			array(
				'owner_type'  => 'site',
				'owner_id'    => 0,
				'date_from'   => $from,
				'date_to'     => $to,
				'start_local' => '' === $start ? null : $start . ':00',
				'end_local'   => '' === $end ? null : ( '24:00' === $end ? '23:59:59' : $end . ':00' ),
				'kind'        => $kind,
				'label'       => self::text( $input, 'label' ),
				'created_gmt' => $now,
				'updated_gmt' => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Deletes one closing day of the site.
	 *
	 * @param int $id Exception ID.
	 * @return bool
	 */
	public static function delete_closing( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'exceptions' ),
			array(
				'id'         => (int) $id,
				'owner_type' => 'site',
			),
			array( '%d', '%s' )
		);
	}

	/* Checks -------------------------------------------------------------------- */

	/**
	 * Weekly rows from the screen: weekday => list of rows with start, end and
	 * kind (work|break). Empty rows are left out; a break must lie inside the
	 * working hours of its day, two working ranges of a day must not overlap.
	 *
	 * @param array $raw weekday (1–7) => rows.
	 * @return array[]|WP_Error weekday, start, end, kind.
	 */
	public static function clean_week( array $raw ) {
		$rows = array();
		foreach ( $raw as $weekday => $list ) {
			$weekday = (int) $weekday;
			if ( $weekday < 1 || $weekday > 7 || ! is_array( $list ) ) {
				continue;
			}
			$work   = array();
			$breaks = array();
			foreach ( $list as $row ) {
				$start = is_array( $row ) ? self::clock( $row, 'start' ) : '';
				$end   = is_array( $row ) ? self::clock( $row, 'end' ) : '';
				// A time field cannot show 24:00; it shows the end of the day as 23:59.
				$end = '23:59' === $end ? '24:00' : $end;
				if ( '' === $start && '' === $end ) {
					continue;
				}
				if ( '' === $start || '' === $end || strcmp( $start, $end ) >= 0 ) {
					/* translators: %s: day of the week. */
					return new WP_Error( 'arnsmesu_bk_hours', sprintf( __( '%s: every range needs a start before its end.', 'arn-smart-site-utilities-for-elementor' ), self::day_name( $weekday ) ) );
				}
				if ( isset( $row['kind'] ) && 'break' === $row['kind'] ) {
					$breaks[] = array( $start, $end );
				} else {
					$work[] = array( $start, $end );
				}
			}
			sort( $work );
			for ( $i = 1; $i < count( $work ); $i++ ) {
				if ( strcmp( $work[ $i ][0], $work[ $i - 1 ][1] ) < 0 ) {
					/* translators: %s: day of the week. */
					return new WP_Error( 'arnsmesu_bk_hours', sprintf( __( '%s: two opening ranges overlap.', 'arn-smart-site-utilities-for-elementor' ), self::day_name( $weekday ) ) );
				}
			}
			foreach ( $breaks as $break ) {
				$inside = false;
				foreach ( $work as $range ) {
					$inside = $inside || ( strcmp( $break[0], $range[0] ) >= 0 && strcmp( $break[1], $range[1] ) <= 0 );
				}
				if ( ! $inside ) {
					/* translators: %s: day of the week. */
					return new WP_Error( 'arnsmesu_bk_hours', sprintf( __( '%s: a break must lie inside the opening hours.', 'arn-smart-site-utilities-for-elementor' ), self::day_name( $weekday ) ) );
				}
			}
			foreach ( $work as $range ) {
				$rows[] = array(
					'weekday' => $weekday,
					'start'   => $range[0],
					'end'     => $range[1],
					'kind'    => 'work',
				);
			}
			foreach ( $breaks as $break ) {
				$rows[] = array(
					'weekday' => $weekday,
					'start'   => $break[0],
					'end'     => $break[1],
					'kind'    => 'break',
				);
			}
		}
		return $rows;
	}

	/**
	 * Name of a weekday in the site language.
	 *
	 * @param int $weekday 1 Monday … 7 Sunday.
	 * @return string
	 */
	public static function day_name( $weekday ) {
		global $wp_locale;
		return $wp_locale->get_weekday( (int) $weekday % 7 );
	}

	/* Helpers ------------------------------------------------------------------- */

	/**
	 * A one-line text of at most 190 characters.
	 *
	 * @param array  $input Raw fields.
	 * @param string $key   Field.
	 * @return string
	 */
	private static function text( array $input, $key ) {
		$text = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $input[ $key ] ) ) : '';
		return mb_substr( $text, 0, 190 );
	}

	/**
	 * A whole number inside its bounds, the default when it is missing.
	 *
	 * @param array  $input   Raw fields.
	 * @param string $key     Field.
	 * @param int    $default Default.
	 * @param int    $min     Smallest value.
	 * @param int    $max     Largest value.
	 * @return int
	 */
	private static function bounded( array $input, $key, $default, $min, $max ) {
		if ( ! isset( $input[ $key ] ) || ! is_numeric( $input[ $key ] ) ) {
			return $default;
		}
		return max( $min, min( $max, (int) $input[ $key ] ) );
	}

	/**
	 * One of a list, the first when the value is not in it.
	 *
	 * @param array    $input   Raw fields.
	 * @param string   $key     Field.
	 * @param string[] $choices Allowed values.
	 * @return string
	 */
	private static function choice( array $input, $key, array $choices ) {
		$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';
		return in_array( $value, $choices, true ) ? $value : $choices[0];
	}

	/**
	 * A clock time H:i (24:00 for the end of a day), '' when empty or not a time.
	 *
	 * @param array  $input Raw fields.
	 * @param string $key   Field.
	 * @return string
	 */
	private static function clock( array $input, $key ) {
		$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
		return preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$|^24:00$/', $value ) ? $value : '';
	}

	/**
	 * A date Y-m-d that exists, '' otherwise.
	 *
	 * @param array  $input Raw fields.
	 * @param string $key   Field.
	 * @return string
	 */
	private static function date( array $input, $key ) {
		$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return '';
		}
		return $value;
	}
}
