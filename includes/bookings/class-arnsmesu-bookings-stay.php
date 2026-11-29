<?php
/**
 * Bookings: stays and rentals, the night and day part of the booking engine
 * (4.0.0-d, konaklama-d/PLAN.md d1, d2, d3, d12, H-3, H-5 and section 9, decision 10).
 *
 * A unit (a resource of a kind that is booked by the night or the day, see
 * ARNSMESU_Bookings_Catalog::resource_kinds()) is booked through a plan (a
 * service of unit night or day) linked to it. This class is the one way in for
 * every writer (the visitor's form, the stays screen):
 * - quote(): whether the dates can be booked for the guests, the units free
 *   and the price (ARNSMESU_Bookings_Stay_Availability and ARNSMESU_Bookings_Rates);
 * - book(): the same checks, then ARNSMESU_Bookings_Engine::reserve() with the
 *   check-in and check-out moments, the occupied range (buffer days included),
 *   the price and the stay's columns of the place: the same lock and the same
 *   occupancy rule as an appointment.
 * How a visitor books is one mode for the whole site (stay_mode): "book" confirms
 * the stay, or, while the single-price sale service takes payments and the stay
 * has a price, holds it as pending for HOLD_MINUTES until it is paid in full
 * (ARNSMESU_Bookings_Payments, whose checkout checks the hold again); "request"
 * writes a request that holds the unit for request_hold_hours until staff
 * accept or decline it (ARNSMESU_Bookings_Engine::accept(), decline()), never
 * paid online. There is no deposit, extra, tax or fee in this plugin.
 *
 * The price is stored on the place (attendees.price and price_lines, the same
 * breakdown ARN Smart Vendix writes), so a later change of the prices never
 * changes a booking.
 *
 * A unit's own settings (resources.settings, H-3 and H-5): check-in and
 * check-out times (else the site's, else 15:00 and 11:00), buffer days between
 * stays, most adults, children and guests, and for a day unit the minutes a
 * return may be late without a further day. Shortest and longest stays are ARN
 * Smart Vendix's.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Stay {

	/** Units this class books (trip, a transfer on a route, is ARN Smart Vendix's). */
	const UNITS = array( 'night', 'day' );

	/** How visitors book stays (the site's stay_mode). */
	const MODES = array( 'book', 'request' );

	/** A unit's settings when it and the site set none. */
	const DEFAULTS = array(
		'checkin'       => '15:00',
		'checkout'      => '11:00',
		'buffer_days'   => 0,
		'max_adults'    => 0,
		'max_children'  => 0,
		'max_guests'    => 0,
		'grace_minutes' => 60,
	);

	/** Bounds of the whole-number settings. */
	const BOUNDS = array(
		'buffer_days'   => array( 0, 30 ),
		'max_adults'    => array( 0, 50 ),
		'max_children'  => array( 0, 50 ),
		'max_guests'    => array( 0, 100 ),
		'grace_minutes' => array( 0, 720 ),
	);

	/* Units and their settings -------------------------------------------------- */

	/**
	 * The module's settings (stay_checkin, stay_checkout, stay_mode, request_hold_hours among them).
	 *
	 * @return array
	 */
	public static function module() {
		return ARNSMESU_Bookings::settings( ARNSMESU_Admin::get_settings() );
	}

	/**
	 * How visitors book stays on this site.
	 *
	 * @return string book or request.
	 */
	public static function mode() {
		$module = self::module();
		return in_array( $module['stay_mode'], self::MODES, true ) ? $module['stay_mode'] : 'book';
	}

	/**
	 * A unit's stay settings: its own, else the site's check-in and check-out
	 * times, else DEFAULTS.
	 *
	 * @param array $resource Resource row.
	 * @return array Keys of DEFAULTS (times as H:i, numbers as int).
	 */
	public static function settings( array $resource ) {
		$saved = isset( $resource['settings'] ) ? json_decode( (string) $resource['settings'], true ) : array();
		$saved = is_array( $saved ) ? $saved : array();
		$site  = self::module();

		$settings = self::DEFAULTS;
		foreach ( array( 'checkin', 'checkout' ) as $key ) {
			$own  = isset( $saved[ $key ] ) ? self::clock( $saved[ $key ] ) : '';
			$wide = self::clock( $site[ 'stay_' . $key ] );
			if ( '' !== $own ) {
				$settings[ $key ] = $own;
			} elseif ( '' !== $wide ) {
				$settings[ $key ] = $wide;
			}
		}
		foreach ( self::BOUNDS as $key => $bounds ) {
			if ( isset( $saved[ $key ] ) && is_numeric( $saved[ $key ] ) ) {
				$settings[ $key ] = max( $bounds[0], min( $bounds[1], (int) $saved[ $key ] ) );
			}
		}
		return $settings;
	}

	/**
	 * Saves a unit's stay settings (the stays screen). A key that is not given
	 * keeps its value; an empty check-in or check-out time falls back to the
	 * site's. Other keys of resources.settings (ARN Smart Vendix's) stay as they are.
	 *
	 * @param int   $resource_id Resource.
	 * @param array $input       Raw fields: keys of DEFAULTS.
	 * @return true|WP_Error arnsmesu_bk_missing, arnsmesu_bk_stay_times.
	 */
	public static function save_settings( $resource_id, array $input ) {
		global $wpdb;
		$resource = ARNSMESU_Bookings_Catalog::resource( (int) $resource_id );
		if ( null === $resource ) {
			return new WP_Error( 'arnsmesu_bk_missing', __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$saved = $resource['settings'] ? json_decode( (string) $resource['settings'], true ) : array();
		$saved = is_array( $saved ) ? $saved : array();

		foreach ( array( 'checkin', 'checkout' ) as $key ) {
			if ( ! isset( $input[ $key ] ) ) {
				continue;
			}
			$raw   = is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
			$clock = self::clock( $raw );
			if ( '' === $raw ) {
				unset( $saved[ $key ] );
			} elseif ( '' === $clock ) {
				return new WP_Error( 'arnsmesu_bk_stay_times', __( 'Enter the check-in and check-out times as hours and minutes.', 'arn-smart-site-utilities-for-elementor' ) );
			} else {
				$saved[ $key ] = $clock;
			}
		}
		foreach ( self::BOUNDS as $key => $bounds ) {
			if ( isset( $input[ $key ] ) && is_numeric( $input[ $key ] ) ) {
				$saved[ $key ] = max( $bounds[0], min( $bounds[1], (int) $input[ $key ] ) );
			}
		}

		$check = self::settings( array_merge( $resource, array( 'settings' => wp_json_encode( $saved ) ) ) );
		if ( strcmp( $check['checkout'], $check['checkin'] ) > 0 ) {
			return new WP_Error( 'arnsmesu_bk_stay_times', __( 'The check-out time must not be later than the check-in time, so a guest can leave and the next arrive on the same day.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'resources' ),
			array(
				'settings'    => wp_json_encode( $saved ),
				'updated_gmt' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $resource['id'] )
		);
		return true;
	}

	/**
	 * Active units that can be booked by a unit (night or day): of a kind that
	 * allows it, with at least one active plan of that unit linked.
	 *
	 * @param string $unit   night or day.
	 * @param bool   $public Only with a public plan (the visitor's lists).
	 * @return array[] Resource rows in their order.
	 */
	public static function units( $unit = 'night', $public = true ) {
		global $wpdb;
		$kinds = ARNSMESU_Bookings_Catalog::kinds_for_unit( (string) $unit );
		if ( ! ARNSMESU_Bookings_Schema::ready() || ! $kinds || ! in_array( $unit, self::UNITS, true ) ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				"SELECT r.* FROM %i r WHERE r.status = %s AND r.kind IN ( {$marks} )
				AND EXISTS ( SELECT 1 FROM %i l INNER JOIN %i s ON s.id = l.service_id WHERE l.resource_id = r.id AND s.status = %s AND s.unit = %s AND ( %d = 0 OR s.visibility = %s ) )
				ORDER BY r.sort ASC, r.name ASC, r.id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge(
					array( ARNSMESU_Bookings_Schema::table( 'resources' ), 'active' ),
					$kinds,
					array( ARNSMESU_Bookings_Schema::table( 'resource_services' ), ARNSMESU_Bookings_Schema::table( 'services' ), 'active', (string) $unit, $public ? 1 : 0, 'public' )
				)
			),
			ARRAY_A
		);
	}

	/**
	 * The plans a unit is booked through.
	 *
	 * @param int  $resource_id Resource.
	 * @param bool $public      Only public plans.
	 * @return array[] Service rows in their order.
	 */
	public static function plans( $resource_id, $public = true ) {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( self::UNITS ), '%s' ) );
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				"SELECT s.* FROM %i s INNER JOIN %i l ON l.service_id = s.id WHERE l.resource_id = %d AND s.status = %s AND s.unit IN ( {$marks} ) AND ( %d = 0 OR s.visibility = %s )
				ORDER BY s.sort ASC, s.name ASC, s.id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge(
					array( ARNSMESU_Bookings_Schema::table( 'services' ), ARNSMESU_Bookings_Schema::table( 'resource_services' ), (int) $resource_id, 'active' ),
					self::UNITS,
					array( $public ? 1 : 0, 'public' )
				)
			),
			ARRAY_A
		);
	}

	/* Guests and price ---------------------------------------------------------- */

	/**
	 * Whether a unit takes these guests: at least one adult, and its most
	 * adults, children and guests (0: no limit).
	 *
	 * @param array $resource Resource row.
	 * @param int   $adults   Adults.
	 * @param int   $children Children.
	 * @return true|WP_Error bookings_guests.
	 */
	public static function check_guests( array $resource, $adults, $children ) {
		$settings = self::settings( $resource );
		$adults   = (int) $adults;
		$children = (int) $children;
		$too_many = ( $settings['max_adults'] && $adults > $settings['max_adults'] )
			|| ( $settings['max_children'] && $children > $settings['max_children'] )
			|| ( $settings['max_guests'] && $adults + $children > $settings['max_guests'] );
		if ( $adults < 1 || $children < 0 || $too_many ) {
			return new WP_Error( 'bookings_guests', __( 'This unit does not take that many guests.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * The price of a stay: the base and weekend prices night by night (ARNSMESU_Bookings_Rates::quote()).
	 *
	 * @param array      $service  Service row.
	 * @param array      $resource Resource row.
	 * @param array      $range    ARNSMESU_Bookings_Stay_Availability::range().
	 * @param int        $adults   Adults.
	 * @param int        $children Children.
	 * @param array|null $rules    Rule rows already read; null reads them.
	 * @return array ARNSMESU_Bookings_Rates::quote().
	 */
	public static function price( array $service, array $resource, array $range, $adults, $children, $rules = null ) {
		return ARNSMESU_Bookings_Rates::quote( $service, $resource, $range, $adults, $children, $rules );
	}

	/* Quote and book ------------------------------------------------------------ */

	/**
	 * Whether a stay can be booked and what it costs (the visitor's form, the
	 * stays screen's preview). Unknown units, plans and dates are errors; dates
	 * that cannot be booked come back with available false and the reason.
	 *
	 * @param array $args {
	 *     @type int    $service_id  Plan.
	 *     @type int    $resource_id Unit.
	 *     @type string $checkin     Y-m-d (night).
	 *     @type string $checkout    Y-m-d (night).
	 *     @type string $pickup      Y-m-d H:i (day).
	 *     @type string $return      Y-m-d H:i (day).
	 *     @type int    $adults      Adults (default 1).
	 *     @type int    $children    Children (default 0).
	 *     @type string $source      front (default: the visitor's rules and public plans only) or admin.
	 * }
	 * @return array|WP_Error available, code ('' or the first reason's code), message, free (units
	 *                        free), range (ARNSMESU_Bookings_Stay_Availability::range()), price (price()).
	 */
	public static function quote( array $args ) {
		$args = self::request_args( $args );
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return new WP_Error( 'bookings_not_ready', __( 'Bookings are not set up yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$front = 'front' === $args['source'];
		$pair  = self::pair( (int) $args['service_id'], (int) $args['resource_id'], $front );
		if ( is_wp_error( $pair ) ) {
			return $pair;
		}
		list( $service, $resource ) = $pair;
		$range                      = ARNSMESU_Bookings_Stay_Availability::range( $service, $resource, $args );
		if ( is_wp_error( $range ) ) {
			return $range;
		}

		$price   = self::price( $service, $resource, $range, $args['adults'], $args['children'] );
		$free    = ARNSMESU_Bookings_Stay_Availability::free_units( $resource, $range );
		$problem = self::problem( $service, $resource, $range, $args, $front );
		if ( null === $problem && $free < 1 ) {
			$problem = new WP_Error( 'bookings_taken', __( 'These dates are no longer available. Please choose other dates.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'available' => null === $problem,
			'code'      => null === $problem ? '' : $problem->get_error_code(),
			'message'   => null === $problem ? '' : $problem->get_error_message(),
			'free'      => $free,
			'range'     => $range,
			'price'     => $price,
		);
	}

	/**
	 * Books a stay or a rental through the engine (ARNSMESU_Bookings_Engine::reserve()).
	 *
	 * A visitor (source "front") gets every rule (dates, guests) and only public
	 * plans, and books in the site's stay mode: a request held for
	 * request_hold_hours, or a stay held as pending for its full payment while the
	 * sale service takes payments and there is a price (payment null), else
	 * confirmed. Staff and importers book past the rules (the occupancy is still
	 * the lock's; an import may mark a conflict) and never write a request.
	 *
	 * @param array $request {
	 *     Keys of quote(), and:
	 *     @type int       $client_id      Client.
	 *     @type bool|null $payment        Hold the place for its payment (null: in the site's mode
	 *                                     "book", when the sale service is active and there is a price;
	 *                                     a visitor only).
	 *     @type string    $status         Staff only: pending or confirmed (default confirmed).
	 *     @type string    $unit_label     Free label of the unit given (room 204; information only).
	 *     @type string    $channel        Sales channel (ARNSMESU_Bookings_Engine::CHANNELS).
	 *     @type string    $external_ref   Booking number at the channel.
	 *     @type array     $import         Import only: source, id, hash.
	 *     @type bool      $allow_conflict Import only: write a conflicting booking and mark it.
	 * }
	 * @param array $context source, notify, run (ARNSMESU_Bookings_Engine).
	 * @return array|WP_Error booking_id, attendee_id, token, conflict (reserve()), and status
	 *                        (confirmed, pending, payment or requested), hold_until (UTC timestamp, 0: none),
	 *                        range and price.
	 */
	public static function book( array $request, array $context = array() ) {
		$args   = self::request_args( $request );
		$source = isset( $context['source'] ) && in_array( $context['source'], ARNSMESU_Bookings_Engine::SOURCES, true ) ? $context['source'] : 'front';
		$front  = 'front' === $source;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return new WP_Error( 'bookings_not_ready', __( 'Bookings are not set up yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$pair = self::pair( (int) $args['service_id'], (int) $args['resource_id'], $front );
		if ( is_wp_error( $pair ) ) {
			return $pair;
		}
		list( $service, $resource ) = $pair;
		$range                      = ARNSMESU_Bookings_Stay_Availability::range( $service, $resource, $args );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$price   = self::price( $service, $resource, $range, $args['adults'], $args['children'] );
		$problem = self::problem( $service, $resource, $range, $args, $front );
		if ( null !== $problem ) {
			return $problem;
		}

		// A visitor's request waits for staff and is never paid online; staff book straight away.
		$module = self::module();
		$asked  = $front && 'request' === self::mode();
		if ( $asked ) {
			$payment = false;
		} elseif ( null === $args['payment'] ) {
			$payment = $front && ARNSMESU_Bookings_Payments::active() && $price['total'] > 0;
		} else {
			$payment = (bool) $args['payment'];
		}
		$status = $payment ? 'pending' : ( ! $front && 'pending' === $args['status'] ? 'pending' : 'confirmed' );
		$hours  = max( 1, min( 168, (int) $module['request_hold_hours'] ) );

		$made = ARNSMESU_Bookings_Engine::reserve(
			array(
				'service_id'     => (int) $service['id'],
				'resource_ids'   => array( (int) $resource['id'] ),
				'start'          => $range['start'],
				'end'            => $range['end'],
				'block_start'    => $range['block_start'],
				'block_end'      => $range['block_end'],
				'client_id'      => (int) $args['client_id'],
				'seats'          => max( 1, (int) $args['adults'] + (int) $args['children'] ),
				'status'         => $status,
				'hold'           => $payment,
				'request'        => $asked,
				'hold_minutes'   => $asked ? $hours * 60 : 0,
				'allow_conflict' => ! empty( $args['allow_conflict'] ),
				'import'         => (array) $args['import'],
				'price'          => $price['total'],
				'place'          => array(
					'adults'       => (int) $args['adults'],
					'children'     => (int) $args['children'],
					'price_lines'  => self::stored_lines( $price ),
					'extras_total' => 0,
					'fees_total'   => 0,
					'unit_label'   => is_scalar( $args['unit_label'] ) ? (string) $args['unit_label'] : '',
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
			global $wpdb;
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
			)
		);
	}

	/* Summary ------------------------------------------------------------------- */

	/**
	 * A booked stay as messages, the payment line and lists show it.
	 *
	 * @param int $attendee_id Attendee.
	 * @return array|null unit, service, resource, checkin and checkout (local Y-m-d H:i), count, adults,
	 *                    children, unit_label, total, price_lines (the stored breakdown); null when the
	 *                    place is not a stay's.
	 */
	public static function summary( $attendee_id ) {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				'SELECT a.adults, a.children, a.price, a.price_lines, a.unit_label, b.start_local, b.end_local, s.name AS service, s.unit,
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
		if ( ! $row || ! in_array( (string) $row['unit'], self::UNITS, true ) ) {
			return null;
		}
		$lines = json_decode( (string) $row['price_lines'], true );
		$lines = is_array( $lines ) ? $lines : array();
		$count = isset( $lines['count'] ) ? (int) $lines['count'] : (int) round( ( strtotime( substr( $row['end_local'], 0, 10 ) . ' UTC' ) - strtotime( substr( $row['start_local'], 0, 10 ) . ' UTC' ) ) / DAY_IN_SECONDS );
		return array(
			'unit'        => (string) $row['unit'],
			'service'     => (string) $row['service'],
			'resource'    => (string) $row['resource'],
			'checkin'     => substr( (string) $row['start_local'], 0, 16 ),
			'checkout'    => substr( (string) $row['end_local'], 0, 16 ),
			'count'       => max( 1, $count ),
			'adults'      => (int) $row['adults'],
			'children'    => (int) $row['children'],
			'unit_label'  => (string) $row['unit_label'],
			'total'       => (float) $row['price'],
			'price_lines' => $lines,
		);
	}

	/**
	 * Cart and order line name of a stay: the unit, the plan and the dates, no personal data.
	 *
	 * @param int $attendee_id Attendee.
	 * @return string '' when the place is not a stay's.
	 */
	public static function line_name( $attendee_id ) {
		$stay = self::summary( $attendee_id );
		if ( null === $stay ) {
			return '';
		}
		$night  = 'night' === $stay['unit'];
		$format = $night ? get_option( 'date_format' ) : get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$what   = '' !== $stay['resource'] && $stay['resource'] !== $stay['service'] ? $stay['resource'] . ' – ' . $stay['service'] : $stay['service'];
		$length = $night
			/* translators: %d: number of nights. */
			? sprintf( _n( '%d night', '%d nights', $stay['count'], 'arn-smart-site-utilities-for-elementor' ), $stay['count'] )
			/* translators: %d: number of days. */
			: sprintf( _n( '%d day', '%d days', $stay['count'], 'arn-smart-site-utilities-for-elementor' ), $stay['count'] );
		/* translators: 1: unit and plan, 2: check-in or pickup, 3: check-out or return, 4: number of nights or days. */
		return sprintf( __( '%1$s, %2$s – %3$s (%4$s)', 'arn-smart-site-utilities-for-elementor' ), $what, mysql2date( $format, $stay['checkin'] . ':00' ), mysql2date( $format, $stay['checkout'] . ':00' ), $length );
	}

	/* Helpers ------------------------------------------------------------------- */

	/**
	 * A clock time H:i (24-hour), '' when it is not one.
	 *
	 * @param mixed $value Raw time (H:i or H:i:s).
	 * @return string
	 */
	public static function clock( $value ) {
		if ( ! is_scalar( $value ) || ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', trim( (string) $value ), $parts ) ) {
			return '';
		}
		return $parts[1] . ':' . $parts[2];
	}

	/**
	 * The request with its defaults and cleaned guests.
	 *
	 * @param array $args Raw request.
	 * @return array
	 */
	private static function request_args( array $args ) {
		$args             = array_merge(
			array(
				'service_id'     => 0,
				'resource_id'    => 0,
				'checkin'        => '',
				'checkout'       => '',
				'pickup'         => '',
				'return'         => '',
				'adults'         => 1,
				'children'       => 0,
				'source'         => 'front',
				'client_id'      => 0,
				'payment'        => null,
				'status'         => '',
				'unit_label'     => '',
				'channel'        => 'direct',
				'external_ref'   => '',
				'import'         => array(),
				'allow_conflict' => false,
			),
			$args
		);
		$args['adults']   = is_numeric( $args['adults'] ) ? max( 0, (int) $args['adults'] ) : 0;
		$args['children'] = is_numeric( $args['children'] ) ? max( 0, (int) $args['children'] ) : 0;
		return $args;
	}

	/**
	 * The plan and the unit of a request: both active, the plan of a unit this
	 * class books (public for a visitor), the unit of a kind that allows it and
	 * linked to it.
	 *
	 * @param int  $service_id  Plan.
	 * @param int  $resource_id Unit.
	 * @param bool $front       A visitor's request.
	 * @return array|WP_Error array( service row, resource row ).
	 */
	private static function pair( $service_id, $resource_id, $front ) {
		global $wpdb;
		$service  = ARNSMESU_Bookings_Catalog::service( $service_id );
		$resource = ARNSMESU_Bookings_Catalog::resource( $resource_id );
		if ( null === $service || 'active' !== $service['status'] || ! in_array( (string) $service['unit'], self::UNITS, true ) || ( $front && 'public' !== $service['visibility'] ) ) {
			return new WP_Error( 'bookings_service', __( 'This service cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$linked = null !== $resource && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resource_id = %d AND service_id = %d', ARNSMESU_Bookings_Schema::table( 'resource_services' ), (int) $resource['id'], (int) $service['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $linked || 'active' !== $resource['status'] || ! in_array( (string) $resource['kind'], ARNSMESU_Bookings_Catalog::kinds_for_unit( (string) $service['unit'] ), true ) ) {
			return new WP_Error( 'bookings_resource', __( 'This unit cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array( $service, $resource );
	}

	/**
	 * The first reason a stay cannot be booked by this writer (the occupancy aside):
	 * every rule for a visitor, only the guests' count for staff and importers.
	 *
	 * @param array $service  Service row.
	 * @param array $resource Resource row.
	 * @param array $range    Range.
	 * @param array $args     Request (request_args()).
	 * @param bool  $front    A visitor's request.
	 * @return WP_Error|null
	 */
	private static function problem( array $service, array $resource, array $range, array $args, $front ) {
		if ( ! $front ) {
			return $args['adults'] + $args['children'] < 1 ? new WP_Error( 'bookings_guests', __( 'This unit does not take that many guests.', 'arn-smart-site-utilities-for-elementor' ) ) : null;
		}
		$dates = ARNSMESU_Bookings_Stay_Availability::check( $service, $resource, $range );
		if ( true !== $dates ) {
			return $dates;
		}
		$guests = self::check_guests( $resource, $args['adults'], $args['children'] );
		return true === $guests ? null : $guests;
	}

	/**
	 * The breakdown stored on the place (attendees.price_lines, ARN Smart Vendix's shape).
	 *
	 * @param array $price price().
	 * @return array
	 */
	private static function stored_lines( array $price ) {
		return array(
			'v'            => 1,
			'unit'         => $price['unit'],
			'count'        => $price['count'],
			'currency'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'lines'        => $price['lines'],
			'extras'       => array(),
			'fees'         => array(),
			'subtotal'     => $price['subtotal'],
			'extras_total' => 0,
			'fees_total'   => 0,
			'total'        => $price['total'],
		);
	}
}
