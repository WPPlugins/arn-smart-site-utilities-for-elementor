<?php
/**
 * Bookings: the appointment rows the setup wizard writes for the demo of a site
 * type on the one Calendar (the Calendar's grid of start times, the site's
 * opening hours, the services, the group classes with their weekly timetable
 * and a sample closing day), and their removal by Undo setup.
 *
 * The site type files (includes/setup-types/) name the step "bookings_setup"
 * with the callback ARNSMESU_Setup_Wizard_Bookings::apply; the data of each demo
 * is in includes/bookings/setup/ (generated, the same generator as ARN Smart
 * Vendix's). Services and closing days carry import_source "setup", the demo's
 * own key as import_id and the run in arnvx_bk_import_runs; import_hash keeps
 * what was written. The opening hours are written only while the site has none;
 * the run keeps their hash and the Calendar's earlier grid. Undo setup removes
 * only what the undone apply wrote (the runs with its backup time) and nobody
 * changed since (and no appointment or class uses); the Calendar itself stays.
 * A second apply keeps the rows it finds.
 *
 * A weekly class row (programs, ARNSMESU_Bookings_Classes) opens its sessions at
 * the apply, eight weeks ahead, and the daily job keeps them open. Undo setup
 * removes the row with the sessions nobody booked, as ARN Smart Vendix does: a
 * session with an attendee stays for staff, and so does its class.
 *
 * The step also puts the booking form on the type's booking page when this
 * apply made the page (Undo setup removes that page with the others).
 *
 * The travel demos (4.0.0-d, data "kind" stays or tours): a stay demo writes its
 * units (resources of kind unit, vehicle or boat with their stock and their stay
 * settings in resources.settings), a rate plan of unit night or day for each and
 * its two prices (the rates rows of ARNSMESU_Bookings_Rates::save_prices(): base
 * and weekend); a tour demo writes its tours as group classes of the Calendar with
 * their weekly departures. The site's stay mode and times come from the type's
 * feature "bookings". A transfer demo (data "kind" transfers) writes its vehicle
 * classes and its trip service as a stay demo writes units and plans, then the
 * one price of each route (write_routes()). Undo setup removes units, prices and
 * routes as it removes services; the demo's unit and tour pages are linked to
 * their rows (link_post()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard_Bookings {

	/** import_source of the rows the wizard writes. */
	const SOURCE = 'setup';

	/**
	 * Site type => variant ('' for the type itself) => demo data file in setup/. Restaurant & Cafe
	 * (4.0.0-f): only the full-service restaurant takes table reservations; the cafe and the
	 * takeaway variants have none.
	 */
	const DEMOS = array(
		'healthcare'         => array(
			''         => 'healthcare-clinic',
			'hospital' => 'healthcare-hospital',
			'practice' => 'healthcare-practice',
		),
		'law'                => array(
			''     => 'law-firm',
			'solo' => 'law-solo',
		),
		'fitness-beauty'     => array(
			''       => 'fitness-beauty-gym',
			'beauty' => 'fitness-beauty-beauty',
		),
		'portfolio-creative' => array(
			'' => 'portfolio-creative-photography',
		),
		'restaurant'         => array(
			'' => 'restaurant-full-service',
		),
		'travel'             => array(
			''             => 'travel-hotel',
			'guesthouse'   => 'travel-holiday-home',
			'tours'        => 'travel-tours',
			'car-rental'   => 'travel-car-rental',
			'boat-charter' => 'travel-boat-charter',
			'transfer'     => 'travel-transfer',
		),
	);

	/** Site type => key of its booking page (includes/setup-types/); the step puts the booking form on it. */
	const BOOKING_PAGES = array(
		'healthcare'         => 'book',
		'law'                => 'request-consultation',
		'fitness-beauty'     => 'book',
		'portfolio-creative' => 'book-a-shoot',
		'restaurant'         => 'book-a-table',
	);

	/** Run states: the apply that wrote the rows can still be undone, a later apply replaced its backup, Undo setup ran. */
	const APPLIED = 'applied';
	const KEPT    = 'kept';
	const UNDONE  = 'undone';

	/** Hooks of the wizard (registered whether or not the module is on: an apply may switch it on). */
	public static function register() {
		add_action( 'arnsmesu/setup/applied', array( __CLASS__, 'applied' ), 10, 2 );
		add_action( 'arnsmesu/setup/undone', array( __CLASS__, 'undone' ) );
	}

	/**
	 * The demo of a site type and variant.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant ('' for the type itself).
	 * @return string Demo key, '' when the type has no appointment data.
	 */
	public static function demo( $type, $variant ) {
		return isset( self::DEMOS[ $type ][ $variant ] ) ? self::DEMOS[ $type ][ $variant ] : '';
	}

	/**
	 * The appointment data of a demo (includes/bookings/setup/<demo>.php).
	 *
	 * @param string $demo Demo key from demo().
	 * @return array|null
	 */
	public static function data( $demo ) {
		$known = array();
		foreach ( self::DEMOS as $variants ) {
			$known = array_merge( $known, array_values( $variants ) );
		}
		if ( '' === $demo || ! in_array( $demo, $known, true ) ) {
			return null;
		}
		$data = include __DIR__ . '/setup/' . $demo . '.php';
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Apply step "bookings_setup": writes the demo's grid, opening hours,
	 * services and closing days on the Calendar.
	 *
	 * @param array $state Setup state (ARNSMESU_Setup_Wizard_Store::state()).
	 * @return array|WP_Error label and notes.
	 */
	public static function apply( array $state ) {
		$demo = self::demo( (string) $state['type'], (string) $state['variant'] );
		$data = self::data( $demo );
		if ( ! $data ) {
			return array(
				'label' => __( 'This site type has no appointment services to add.', 'arn-smart-site-utilities-for-elementor' ),
				'notes' => array(),
			);
		}
		ARNSMESU_Bookings_Schema::admin_upgrade();
		$calendar = ARNSMESU_Bookings_Calendar::ensure();
		if ( ! $calendar ) {
			return new WP_Error( 'arnsmesu_bk_setup_tables', __( 'The appointment tables could not be created. Check that the database user may create tables, then apply the setup again.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$backup  = ARNSMESU_Setup_Wizard_Store::backup();
		$created = $backup ? (int) $backup['created'] : 0;
		$run     = self::start_run( $demo, $created );
		if ( ! $run ) {
			return new WP_Error( 'arnsmesu_bk_setup_run', __( 'The appointment services could not be added.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$options = array(
			'demo'   => $demo,
			'backup' => $created,
		);
		$notes   = array();

		$step = isset( $data['settings']['step'] ) ? (int) $data['settings']['step'] : 0;
		if ( $step ) {
			$options['step_before'] = ARNSMESU_Bookings_Calendar::step();
			ARNSMESU_Bookings_Calendar::save_step( $step );
			$options['step'] = ARNSMESU_Bookings_Calendar::step();
		}

		if ( ARNSMESU_Bookings_Catalog::site_hours() ) {
			$notes[] = __( 'The calendar kept the opening hours it had; the demo\'s hours were not written.', 'arn-smart-site-utilities-for-elementor' );
		} else {
			self::write_hours( isset( $data['hours'] ) ? $data['hours'] : array() );
			$options['hours'] = self::hours_hash();
		}

		$counts   = array(
			'resources' => 0,
			'services'  => 0,
			'rates'     => 0,
			'programs'  => 0,
			'closures'  => 0,
			'routes'    => 0,
		);
		$kind     = isset( $data['kind'] ) ? (string) $data['kind'] : '';
		$units    = in_array( $kind, array( 'stays', 'transfers' ), true );
		$services = array();
		if ( $units ) {
			// A transfer's vehicle classes and trip service are written as a stay's units and plans.
			$counts = array_merge( $counts, self::write_stays( $demo, $run, $data ) );
		}
		if ( 'transfers' === $kind ) {
			$counts['routes'] = self::write_routes( $demo, $run, $data );
		}
		foreach ( $units ? array() : ( isset( $data['services'] ) ? $data['services'] : array() ) as $key => $service ) {
			$services[ $key ] = self::write_service( $demo, $run, $key, $service, $calendar, $data['settings'] );
			++$counts['services'];
		}
		foreach ( isset( $data['programs'] ) ? $data['programs'] : array() as $key => $program ) {
			if ( empty( $services[ $program['service'] ] ) ) {
				continue;
			}
			self::write_program( $demo, $run, $key, $program, $services[ $program['service'] ], $calendar, isset( $data['weeks'] ) ? (int) $data['weeks'] : 0 );
			++$counts['programs'];
		}
		foreach ( isset( $data['closures'] ) ? $data['closures'] : array() as $index => $closure ) {
			self::write_closure( $demo, $run, $index, $closure );
			++$counts['closures'];
		}
		self::finish_run( $run, $counts, $options );

		if ( $counts['programs'] ) {
			// The sessions open now; the daily job keeps them open ahead.
			ARNSMESU_Bookings_Classes::generate();
			ARNSMESU_Bookings_Classes::schedule();
			if ( 'tours' === $kind ) {
				/* translators: %d: number of weekly departure times. */
				$notes[] = sprintf( _n( '%d weekly departure time is on the timetable; its departures open eight weeks ahead.', '%d weekly departure times are on the timetable; their departures open eight weeks ahead.', $counts['programs'], 'arn-smart-site-utilities-for-elementor' ), $counts['programs'] );
			} else {
				/* translators: %d: number of weekly classes. */
				$notes[] = sprintf( _n( '%d weekly class is on the timetable; its sessions open eight weeks ahead.', '%d weekly classes are on the timetable; their sessions open eight weeks ahead.', $counts['programs'], 'arn-smart-site-utilities-for-elementor' ), $counts['programs'] );
			}
		}
		if ( $counts['rates'] ) {
			$notes[] = __( 'The prices are examples: edit them before publishing (Appointments → Stays and rentals).', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $counts['routes'] ) {
			$notes[] = __( 'The route prices are examples: edit them before publishing (Appointments → Transfers).', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $units && 'book' === ARNSMESU_Bookings_Stay::mode() && ! class_exists( 'WooCommerce', false ) ) {
			// ARN Smart Vendix's demo plans ask first without WooCommerce; here the site's stay mode decides, so the owner is told.
			$notes[] = __( 'WooCommerce is not active, so guests book at once without paying online. To have bookings arrive as requests that you accept or decline, choose it in Smart Features → Appointments; to take payments online, activate WooCommerce.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $counts['closures'] ) {
			$notes[] = __( 'A sample closing day was added to the calendar. Change or delete it in the opening hours.', 'arn-smart-site-utilities-for-elementor' );
		}
		$page = self::place_booking_form( (string) $state['type'], $created );
		if ( $page ) {
			/* translators: %s: page title. */
			$notes[] = sprintf( __( 'The booking form is on the "%s" page.', 'arn-smart-site-utilities-for-elementor' ), get_the_title( $page ) );
		}
		return array(
			'label' => self::label( $kind, $counts ),
			'notes' => $notes,
		);
	}

	/**
	 * The line of the step: appointments, stays and rentals, tours or transfers.
	 *
	 * @param string $kind   The data's kind: '' (appointments), stays, tours or transfers.
	 * @param array  $counts What was written.
	 * @return string
	 */
	private static function label( $kind, array $counts ) {
		if ( 'transfers' === $kind ) {
			return sprintf(
				/* translators: 1: number of vehicle classes, 2: number of route prices. */
				__( 'Transfers: %1$s and %2$s.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: number of vehicle classes. */
				sprintf( _n( '%d vehicle class', '%d vehicle classes', $counts['resources'], 'arn-smart-site-utilities-for-elementor' ), $counts['resources'] ),
				/* translators: %d: number of route prices. */
				sprintf( _n( '%d route price', '%d route prices', $counts['routes'], 'arn-smart-site-utilities-for-elementor' ), $counts['routes'] )
			);
		}
		if ( 'stays' === $kind ) {
			return sprintf(
				/* translators: 1: number of units, 2: number of rate plans, 3: number of prices. */
				__( 'Stays and rentals: %1$s, %2$s and %3$s.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: number of rooms, cottages, cars or boats to book. */
				sprintf( _n( '%d unit', '%d units', $counts['resources'], 'arn-smart-site-utilities-for-elementor' ), $counts['resources'] ),
				/* translators: %d: number of rate plans. */
				sprintf( _n( '%d rate plan', '%d rate plans', $counts['services'], 'arn-smart-site-utilities-for-elementor' ), $counts['services'] ),
				/* translators: %d: number of base and weekend prices. */
				sprintf( _n( '%d price', '%d prices', $counts['rates'], 'arn-smart-site-utilities-for-elementor' ), $counts['rates'] )
			);
		}
		if ( 'tours' === $kind ) {
			/* translators: %d: number of tours. */
			return sprintf( _n( 'Tours: %d tour on the calendar with its departure times.', 'Tours: %d tours on the calendar with their departure times.', $counts['services'], 'arn-smart-site-utilities-for-elementor' ), $counts['services'] );
		}
		/* translators: %d: number of services. */
		return sprintf( _n( 'Appointments: %d service on the calendar with its opening hours.', 'Appointments: %d services on the calendar with its opening hours.', $counts['services'], 'arn-smart-site-utilities-for-elementor' ), $counts['services'] );
	}

	/**
	 * Links a row this setup wrote to a page of the demo (a unit or a tour to its
	 * page: resources.post_id, services.post_id). A row nobody changed since keeps
	 * an up-to-date hash, so Undo setup still removes it
	 * (ARNSMESU_Bookings_Catalog::link_post()).
	 *
	 * @param string $table     Short table name: resources or services.
	 * @param string $import_id The demo's key of the row.
	 * @param int    $post_id   Post ID, 0 for no post.
	 * @return bool Whether the setup wrote such a row and it now points to the post.
	 */
	public static function link_post( $table, $import_id, $post_id ) {
		$id = self::find( $table, $import_id );
		return $id && ARNSMESU_Bookings_Catalog::link_post( (string) $table, (int) $id, (int) $post_id );
	}

	/**
	 * Clears the links of a demo's rows to pages that no longer exist (Undo setup
	 * deleted the demo's posts first; link_post()).
	 *
	 * @param string $demo Demo key.
	 * @return void
	 */
	public static function unlink_deleted( $demo ) {
		global $wpdb;
		foreach ( array( 'resources', 'services' ) as $table ) {
			$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT r.import_id FROM %i r LEFT JOIN %i p ON p.ID = r.post_id WHERE r.import_source = %s AND r.import_id LIKE %s AND r.post_id > 0 AND p.ID IS NULL', ARNSMESU_Bookings_Schema::table( $table ), $wpdb->posts, self::SOURCE, $wpdb->esc_like( $demo . ':' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			foreach ( $rows as $import_id ) {
				self::link_post( $table, (string) $import_id, 0 );
			}
		}
	}

	/**
	 * After a whole apply: the runs of earlier applies can no longer be undone
	 * (Undo setup only undoes the last apply), so their rows stay.
	 *
	 * @param array $state  Setup state.
	 * @param array $backup Backup of this apply.
	 * @return void
	 */
	public static function applied( $state, $backup ) {
		if ( ! ARNSMESU_Bookings_Schema::ready() || ! is_array( $backup ) || empty( $backup['created'] ) ) {
			return;
		}
		foreach ( self::runs( self::APPLIED ) as $run ) {
			if ( (int) $backup['created'] !== (int) $run['options']['backup'] ) {
				self::set_run_state( $run['id'], self::KEPT );
			}
		}
	}

	/**
	 * After Undo setup: what the undone apply wrote goes, except what was changed
	 * since or is used by an appointment or a class. Only the runs of that apply
	 * (its backup time) are undone: the runs of an earlier apply that finished and
	 * those of ARN Smart Vendix's wizard, which writes to the same tables, stay.
	 *
	 * @param array $summary ARNSMESU_Setup_Wizard_Apply::undo_summary() of the undone apply.
	 * @return void
	 */
	public static function undone( $summary ) {
		$created = is_array( $summary ) && isset( $summary['created'] ) ? (int) $summary['created'] : 0;
		if ( $created < 1 || ! ARNSMESU_Bookings_Schema::ready() ) {
			return;
		}
		foreach ( self::runs( self::APPLIED ) as $run ) {
			if ( $created !== (int) $run['options']['backup'] ) {
				continue;
			}
			self::remove_run( $run );
			self::set_run_state( $run['id'], self::UNDONE );
		}
		// The daily job of the classes stops when no weekly class row is left.
		ARNSMESU_Bookings_Classes::schedule();
	}

	/**
	 * Puts the booking form at the top of the site type's booking page, when
	 * this apply made that page and it has no booking form yet. A page the site
	 * already had is never changed.
	 *
	 * @param string $type    Site type.
	 * @param int    $created The apply's backup time (the mark on the pages it made).
	 * @return int Page ID, 0 when nothing was placed.
	 */
	private static function place_booking_form( $type, $created ) {
		if ( ! $created || ! isset( self::BOOKING_PAGES[ $type ] ) ) {
			return 0;
		}
		$page = ARNSMESU_Setup_Wizard_Pages::existing( self::BOOKING_PAGES[ $type ] );
		if ( ! $page || (int) get_post_meta( $page, ARNSMESU_Setup_Wizard_Pages::META, true ) !== $created ) {
			return 0;
		}
		$data = (string) get_post_meta( $page, '_elementor_data', true );
		if ( '' === $data ) {
			$content = (string) get_post_field( 'post_content', $page );
			if ( false !== strpos( $content, '[' . ARNSMESU_Bookings_Front::SHORTCODE ) ) {
				return 0;
			}
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $page,
						'post_content' => '<!-- wp:shortcode -->[' . ARNSMESU_Bookings_Front::SHORTCODE . ']<!-- /wp:shortcode -->' . "\n\n" . $content,
					)
				)
			);
			return $page;
		}
		$elements = json_decode( $data, true );
		if ( ! is_array( $elements ) || false !== strpos( $data, '"widgetType":"arnsmesu-booking"' ) ) {
			return 0;
		}
		array_unshift(
			$elements,
			array(
				'id'       => self::element_id(),
				'elType'   => 'container',
				'settings' => array(),
				'elements' => array(
					array(
						'id'         => self::element_id(),
						'elType'     => 'widget',
						'widgetType' => 'arnsmesu-booking',
						'settings'   => array(),
						'elements'   => array(),
					),
				),
			)
		);
		update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
		return $page;
	}

	/**
	 * A new Elementor element ID (seven hexadecimal characters, as Elementor makes them).
	 *
	 * @return string
	 */
	private static function element_id() {
		return dechex( wp_rand( 0x1000000, 0xfffffff ) );
	}

	/* Writing ------------------------------------------------------------------- */

	/**
	 * The demo's opening hours as the site's weekly hours.
	 *
	 * @param array $hours work and breaks rows (weekday, from, to).
	 * @return void
	 */
	private static function write_hours( array $hours ) {
		global $wpdb;
		$kinds = array(
			'work'   => 'work',
			'breaks' => 'break',
		);
		foreach ( $kinds as $list => $kind ) {
			foreach ( isset( $hours[ $list ] ) ? $hours[ $list ] : array() as $row ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
					ARNSMESU_Bookings_Schema::table( 'schedules' ),
					array(
						'owner_type'  => 'site',
						'owner_id'    => 0,
						'weekday'     => (int) $row[0],
						'start_local' => self::clock( $row[1] ),
						'end_local'   => self::clock( $row[2] ),
						'kind'        => $kind,
					),
					array( '%s', '%d', '%d', '%s', '%s', '%s' )
				);
			}
		}
	}

	/**
	 * The units, rate plans and prices of a stay demo, each found again by its key
	 * (a second apply writes nothing twice).
	 *
	 * @param string $demo Demo key.
	 * @param int    $run  Run.
	 * @param array  $data Demo data (resources, services, rates, stay, settings).
	 * @return array Counts: resources, services, rates.
	 */
	private static function write_stays( $demo, $run, array $data ) {
		global $wpdb;
		$counts = array(
			'resources' => 0,
			'services'  => 0,
			'rates'     => 0,
		);
		$ids    = array();
		$units  = array();
		foreach ( $data['resources'] as $key => $resource ) {
			$ids[ $key ] = self::find( 'resources', $demo . ':resource:' . $key );
			if ( ! $ids[ $key ] ) {
				$ids[ $key ] = self::insert(
					'resources',
					array(
						'kind'     => $resource['kind'],
						'name'     => $resource['name'],
						'quantity' => isset( $resource['quantity'] ) ? (int) $resource['quantity'] : 1,
						'settings' => wp_json_encode( (object) ( isset( $resource['stay'] ) ? array_merge( isset( $data['stay'] ) ? $data['stay'] : array(), $resource['stay'] ) : array() ) ),
						'status'   => 'active',
					),
					$demo . ':resource:' . $key,
					$run
				);
				self::stamp( 'resources', $ids[ $key ] );
			}
			++$counts['resources'];
		}
		foreach ( $data['services'] as $key => $plan ) {
			$resources = array_intersect_key( $ids, array_flip( $plan['resources'] ) );
			if ( ! $resources ) {
				continue;
			}
			foreach ( $plan['resources'] as $resource ) {
				$units[ $resource ] = $plan['unit'];
			}
			++$counts['services'];
			if ( self::find( 'services', $demo . ':service:' . $key ) ) {
				continue;
			}
			$id = self::insert(
				'services',
				array(
					'unit'           => $plan['unit'],
					'name'           => $plan['name'],
					'duration'       => 60,
					'buffer_after'   => isset( $plan['buffer_after'] ) ? (int) $plan['buffer_after'] : 0,
					'price'          => (float) $plan['price'],
					'min_notice'     => (int) $data['settings']['min_notice'],
					'max_ahead_days' => (int) $data['settings']['max_ahead_days'],
					'cancel_until'   => (int) $data['settings']['cancel_until'],
				),
				$demo . ':service:' . $key,
				$run
			);
			foreach ( $resources as $resource ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
					ARNSMESU_Bookings_Schema::table( 'resource_services' ),
					array(
						'resource_id' => (int) $resource,
						'service_id'  => $id,
					),
					array( '%d', '%d' )
				);
			}
			self::stamp( 'services', $id );
		}
		foreach ( isset( $data['rates'] ) ? $data['rates'] : array() as $key => $rate ) {
			if ( empty( $ids[ $rate['resource'] ] ) ) {
				continue;
			}
			++$counts['rates'];
			if ( self::find( 'rates', $demo . ':rate:' . $key ) ) {
				continue;
			}
			// The two prices of the Stays screen (ARNSMESU_Bookings_Rates::save_prices()): the weekend's days follow the unit's plan.
			$weekend = ! empty( $rate['weekend'] );
			$unit    = isset( $units[ $rate['resource'] ] ) ? $units[ $rate['resource'] ] : 'night';
			$id      = self::insert(
				'rates',
				array(
					'resource_id' => (int) $ids[ $rate['resource'] ],
					'name'        => $weekend ? __( 'Weekend price', 'arn-smart-site-utilities-for-elementor' ) : __( 'Base price', 'arn-smart-site-utilities-for-elementor' ),
					'weekdays'    => $weekend ? implode( ',', ARNSMESU_Bookings_Rates::weekend_days( $unit ) ) : '',
					'price'       => (float) $rate['price'],
					'status'      => 'active',
				),
				$demo . ':rate:' . $key,
				$run
			);
			self::stamp( 'rates', $id );
		}
		return $counts;
	}

	/**
	 * A transfer's route prices (the rows of ARNSMESU_Bookings_Routes::save()): one price per
	 * route between two named places, driven both ways by the vehicle class of the demo.
	 *
	 * @param string $demo Demo key.
	 * @param int    $run  Run.
	 * @param array  $data Demo data (routes: resource, from, to, price, max_people, duration, sort).
	 * @return int Routes of the demo on the site.
	 */
	private static function write_routes( $demo, $run, array $data ) {
		$count = 0;
		foreach ( isset( $data['routes'] ) ? $data['routes'] : array() as $key => $route ) {
			$vehicle = self::find( 'resources', $demo . ':resource:' . $route['resource'] );
			if ( ! $vehicle ) {
				continue;
			}
			++$count;
			if ( self::find( 'routes', $demo . ':route:' . $key ) ) {
				continue;
			}
			$id = self::insert(
				'routes',
				array(
					'name'        => '',
					'origin'      => $route['from'],
					'destination' => $route['to'],
					'resource_id' => $vehicle,
					'price'       => (float) $route['price'],
					'max_people'  => (int) $route['max_people'],
					'duration'    => (int) $route['duration'],
					'settings'    => wp_json_encode( array( 'both_ways' => true ) ),
					'sort'        => (int) $route['sort'],
					'status'      => 'active',
				),
				$demo . ':route:' . $key,
				$run
			);
			self::stamp( 'routes', $id );
		}
		return $count;
	}

	/**
	 * One service, given by the Calendar.
	 *
	 * @param string $demo     Demo key.
	 * @param int    $run      Run.
	 * @param string $key      Key in the demo.
	 * @param array  $service  name, duration, buffers, price; settings (services.settings: a tour's
	 *                         departure_days and departure_end).
	 * @param int    $calendar Calendar ID.
	 * @param array  $settings Demo settings (notice, booking ahead, cancelling).
	 * @return int Service ID (the one an earlier apply wrote, if any).
	 */
	private static function write_service( $demo, $run, $key, array $service, $calendar, array $settings ) {
		$found = self::find( 'services', $demo . ':service:' . $key );
		if ( $found ) {
			return $found;
		}
		$id = self::insert(
			'services',
			array(
				'name'           => $service['name'],
				'duration'       => (int) $service['duration'],
				'buffer_before'  => isset( $service['buffer_before'] ) ? (int) $service['buffer_before'] : 0,
				'buffer_after'   => isset( $service['buffer_after'] ) ? (int) $service['buffer_after'] : 0,
				'capacity'       => isset( $service['capacity'] ) ? (int) $service['capacity'] : 1,
				'price'          => isset( $service['price'] ) ? (float) $service['price'] : 0,
				'min_notice'     => (int) $settings['min_notice'],
				'max_ahead_days' => (int) $settings['max_ahead_days'],
				'cancel_until'   => (int) $settings['cancel_until'],
				'settings'       => isset( $service['settings'] ) ? wp_json_encode( $service['settings'] ) : null,
			),
			$demo . ':service:' . $key,
			$run
		);
		ARNSMESU_Bookings_Catalog::link( $id, $calendar );
		self::stamp( 'services', $id );
		return $id;
	}

	/**
	 * A weekly class row on the Calendar, from today for the demo's weeks; a fixed
	 * departure ("date": days from today) is a row of that one day, on its weekday,
	 * as ARNSMESU_Bookings_Classes::save_date() writes it.
	 *
	 * @param string $demo     Demo key.
	 * @param int    $run      Run.
	 * @param string $key      Key in the demo.
	 * @param array  $program  weekday or date, start (H:i).
	 * @param int    $service  Service ID of the class.
	 * @param int    $calendar Calendar ID.
	 * @param int    $weeks    Weeks the row runs, 0 for no end.
	 * @return void
	 */
	private static function write_program( $demo, $run, $key, array $program, $service, $calendar, $weeks ) {
		if ( self::find( 'programs', $demo . ':program:' . $key ) ) {
			return;
		}
		$from = new DateTimeImmutable( 'today', wp_timezone() );
		$to   = $weeks > 0 ? $from->modify( '+' . ( $weeks * 7 ) . ' days' )->format( 'Y-m-d' ) : null;
		if ( isset( $program['date'] ) ) {
			$from               = $from->modify( '+' . (int) $program['date'] . ' days' );
			$to                 = $from->format( 'Y-m-d' );
			$program['weekday'] = (int) $from->format( 'N' );
		}
		$id = self::insert(
			'programs',
			array(
				'service_id'   => (int) $service,
				'resource_ids' => (string) (int) $calendar,
				'weekday'      => (int) $program['weekday'],
				'start_local'  => self::clock( $program['start'] ),
				'valid_from'   => $from->format( 'Y-m-d' ),
				'valid_to'     => $to,
				'status'       => 'active',
			),
			$demo . ':program:' . $key,
			$run
		);
		self::stamp( 'programs', $id );
	}

	/**
	 * A sample closing day of the site, counted from today.
	 *
	 * @param string $demo    Demo key.
	 * @param int    $run     Run.
	 * @param int    $index   Its place in the demo's list.
	 * @param array  $closure days, from and to (part of a day), label.
	 * @return void
	 */
	private static function write_closure( $demo, $run, $index, array $closure ) {
		if ( self::find( 'exceptions', $demo . ':closure:' . $index ) ) {
			return;
		}
		$date = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '+' . (int) $closure['days'] . ' days' )->format( 'Y-m-d' );
		$id   = self::insert(
			'exceptions',
			array(
				'owner_type'  => 'site',
				'owner_id'    => 0,
				'date_from'   => $date,
				'date_to'     => $date,
				'start_local' => isset( $closure['from'] ) ? self::clock( $closure['from'] ) : null,
				'end_local'   => isset( $closure['to'] ) ? self::clock( $closure['to'] ) : null,
				'kind'        => 'off',
				'label'       => $closure['label'],
			),
			$demo . ':closure:' . $index,
			$run
		);
		self::stamp( 'exceptions', $id );
	}

	/**
	 * Inserts a row with its setup marks and times.
	 *
	 * @param string $table     Short table name.
	 * @param array  $values    Column => value.
	 * @param string $import_id The demo's key of the row.
	 * @param int    $run       Run.
	 * @return int Row ID.
	 */
	private static function insert( $table, array $values, $import_id, $run ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( $table ),
			array_merge(
				$values,
				array(
					'import_source' => self::SOURCE,
					'import_id'     => $import_id,
					'import_run'    => (int) $run,
					'created_gmt'   => $now,
					'updated_gmt'   => $now,
				)
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Keeps the hash of a row as written (with its service links), so Undo setup
	 * sees whether it was changed.
	 *
	 * @param string $table Short table name.
	 * @param int    $id    Row ID.
	 * @return void
	 */
	public static function stamp( $table, $id ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( $table ),
			array( 'import_hash' => self::hash( $table, $id ) ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/* Undo ---------------------------------------------------------------------- */

	/**
	 * Removes what one run wrote that is unchanged and unused: prices, weekly class
	 * rows (with their sessions nobody booked), route prices no booking uses,
	 * services, units, closing days, the opening hours (while they are as written)
	 * and the Calendar's grid (back to the one before, while it is as written). A
	 * unit with a booking, a closing, a price or a route left on it (changed or
	 * added later) stays.
	 *
	 * @param array $run id and options.
	 * @return void
	 */
	private static function remove_run( array $run ) {
		global $wpdb;
		foreach ( self::run_rows( 'rates', $run['id'] ) as $id ) {
			if ( self::unchanged( 'rates', $id ) ) {
				$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'rates' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			}
		}
		foreach ( self::run_rows( 'programs', $run['id'] ) as $id ) {
			if ( self::unchanged( 'programs', $id ) ) {
				self::remove_program( $id );
			}
		}
		foreach ( self::run_rows( 'routes', $run['id'] ) as $id ) {
			// A route a booking uses stays (ARNSMESU_Bookings_Routes::delete() would only switch it off).
			$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE route_id = %d', ARNSMESU_Bookings_Schema::table( 'attendees' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( ! $used && self::unchanged( 'routes', $id ) ) {
				$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'routes' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			}
		}
		foreach ( self::run_rows( 'services', $run['id'] ) as $id ) {
			$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE service_id = %d', ARNSMESU_Bookings_Schema::table( 'bookings' ), $id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE service_id = %d', ARNSMESU_Bookings_Schema::table( 'programs' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( ! $used && self::unchanged( 'services', $id ) ) {
				$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'resource_services' ), array( 'service_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'services' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			}
		}
		foreach ( self::run_rows( 'resources', $run['id'] ) as $id ) {
			$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resource_id = %d', ARNSMESU_Bookings_Schema::table( 'booking_resources' ), $id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resource_id = %d', ARNSMESU_Bookings_Schema::table( 'rates' ), $id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resource_id = %d', ARNSMESU_Bookings_Schema::table( 'routes' ), $id ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				+ (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE owner_type = %s AND owner_id = %d', ARNSMESU_Bookings_Schema::table( 'exceptions' ), 'resource', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( ! $used && self::unchanged( 'resources', $id ) ) {
				$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'resource_services' ), array( 'resource_id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'resources' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			}
		}
		foreach ( self::run_rows( 'exceptions', $run['id'] ) as $id ) {
			if ( self::unchanged( 'exceptions', $id ) ) {
				$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'exceptions' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			}
		}
		if ( isset( $run['options']['hours'] ) && hash_equals( (string) $run['options']['hours'], self::hours_hash() ) ) {
			$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				ARNSMESU_Bookings_Schema::table( 'schedules' ),
				array(
					'owner_type' => 'site',
					'owner_id'   => 0,
				),
				array( '%s', '%d' )
			);
		}
		if ( isset( $run['options']['step'], $run['options']['step_before'] ) && ARNSMESU_Bookings_Calendar::step() === (int) $run['options']['step'] && (int) $run['options']['step_before'] > 0 ) {
			ARNSMESU_Bookings_Calendar::save_step( (int) $run['options']['step_before'] );
		}
	}

	/**
	 * Removes a weekly class row and the sessions it opened that nobody booked: a
	 * session with an attendee (one who cancelled too) stays for staff.
	 *
	 * @param int $id Row.
	 * @return void
	 */
	private static function remove_program( $id ) {
		global $wpdb;
		$bookings = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$sessions = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE import_source = %s AND import_id LIKE %s', $bookings, 'program', $wpdb->esc_like( $id . ':' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		foreach ( array_map( 'intval', $sessions ) as $session ) {
			$attendees = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE booking_id = %d', ARNSMESU_Bookings_Schema::table( 'attendees' ), $session ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( $attendees ) {
				continue;
			}
			$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'booking_resources' ), array( 'booking_id' => $session ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$wpdb->delete( $bookings, array( 'id' => $session ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'programs' ), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Whether a row is as the wizard wrote it.
	 *
	 * @param string $table Short table name.
	 * @param int    $id    Row ID.
	 * @return bool
	 */
	public static function unchanged( $table, $id ) {
		global $wpdb;
		$stored = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT import_hash FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( $table ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return '' !== $stored && hash_equals( $stored, self::hash( $table, $id ) );
	}

	/**
	 * Hash of a row's own columns with its service links (no IDs of the row
	 * itself, no times of writing).
	 *
	 * @param string $table Short table name.
	 * @param int    $id    Row ID.
	 * @return string 40 hex characters.
	 */
	private static function hash( $table, $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( $table ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $row ) {
			return '';
		}
		unset( $row['id'], $row['import_hash'], $row['created_gmt'], $row['updated_gmt'] );
		$parts = array( $row );
		if ( 'services' === $table ) {
			$parts[] = $wpdb->get_results( $wpdb->prepare( 'SELECT resource_id, price, duration, capacity FROM %i WHERE service_id = %d ORDER BY resource_id', ARNSMESU_Bookings_Schema::table( 'resource_services' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		return sha1( (string) wp_json_encode( $parts ) );
	}

	/**
	 * Hash of the site's weekly hours as stored now.
	 *
	 * @return string 40 hex characters.
	 */
	private static function hours_hash() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT weekday, start_local, end_local, kind, valid_from, valid_to FROM %i WHERE owner_type = %s AND owner_id = 0 ORDER BY weekday, start_local, end_local, kind', ARNSMESU_Bookings_Schema::table( 'schedules' ), 'site' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return sha1( (string) wp_json_encode( $rows ) );
	}

	/* Runs and lookups --------------------------------------------------------- */

	/**
	 * Starts the run of this apply.
	 *
	 * @param string $demo    Demo key.
	 * @param int    $created The apply's backup time (its mark on everything it made).
	 * @return int Run ID, 0 when it could not be written.
	 */
	private static function start_run( $demo, $created ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( 'import_runs' ),
			array(
				'source'      => self::SOURCE,
				'state'       => self::APPLIED,
				'user_id'     => get_current_user_id(),
				'started_gmt' => current_time( 'mysql', true ),
				'options'     => wp_json_encode(
					array(
						'demo'   => $demo,
						'backup' => (int) $created,
					)
				),
			),
			array( '%s', '%s', '%d', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Writes the counts and the undo information of a run when it ends.
	 *
	 * @param int   $run     Run.
	 * @param array $counts  What was written.
	 * @param array $options demo, backup, and hours and step when this run wrote them.
	 * @return void
	 */
	private static function finish_run( $run, array $counts, array $options ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'import_runs' ),
			array(
				'finished_gmt' => current_time( 'mysql', true ),
				'counts'       => wp_json_encode( $counts ),
				'options'      => wp_json_encode( $options ),
			),
			array( 'id' => (int) $run ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Setup runs in one state.
	 *
	 * @param string $state Run state.
	 * @return array[] id and options.
	 */
	private static function runs( $state ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, options FROM %i WHERE source = %s AND state = %s ORDER BY id', ARNSMESU_Bookings_Schema::table( 'import_runs' ), self::SOURCE, $state ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$runs = array();
		foreach ( $rows as $row ) {
			$options = json_decode( (string) $row['options'], true );
			$options = is_array( $options ) ? $options : array();
			$runs[]  = array(
				'id'      => (int) $row['id'],
				'options' => array_merge( array( 'backup' => 0 ), $options ),
			);
		}
		return $runs;
	}

	/**
	 * Sets the state of a run.
	 *
	 * @param int    $run   Run.
	 * @param string $state New state.
	 * @return void
	 */
	private static function set_run_state( $run, $state ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'import_runs' ),
			array( 'state' => $state ),
			array( 'id' => (int) $run ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * IDs of the rows a run wrote in one table.
	 *
	 * @param string $table Short table name.
	 * @param int    $run   Run.
	 * @return int[]
	 */
	private static function run_rows( $table, $run ) {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE import_source = %s AND import_run = %d', ARNSMESU_Bookings_Schema::table( $table ), self::SOURCE, $run ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * The row an earlier apply wrote for a key.
	 *
	 * @param string $table     Short table name.
	 * @param string $import_id The demo's key of the row.
	 * @return int Row ID, 0 when there is none.
	 */
	private static function find( $table, $import_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE import_source = %s AND import_id = %s', ARNSMESU_Bookings_Schema::table( $table ), self::SOURCE, $import_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * A clock time of the data (H:i) for a TIME column; the end of a day is 23:59:59.
	 *
	 * @param string $time H:i.
	 * @return string H:i:s.
	 */
	private static function clock( $time ) {
		return '24:00' === $time ? '23:59:59' : $time . ':00';
	}
}
