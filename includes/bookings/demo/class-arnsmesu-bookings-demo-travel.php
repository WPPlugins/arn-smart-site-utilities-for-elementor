<?php
/**
 * Bookings demo (VDX-F-077, 4.0.0-d): the travel demos of the bookings writer (includes/bookings/
 * demo/writer.php; the installer is ARNSMESU_Setup_Demo). The same six demos as ARN Smart
 * Vendix's, at the level this plugin sets up (the Free tier of the demo plans):
 *
 * - setup(): the unit or tour post type of the demo (tr_unit, tr_tour) and its features taxonomy,
 *   registered by the bookings module (ARNSMESU_Bookings_Unit_Posts) with the plan's names;
 *   fields() names their fields (the gallery is a gallery of the demo's images);
 * - record(): a unit or tour page is linked to the rows the step "bookings_setup" wrote under its
 *   tr_booking_id (ARNSMESU_Setup_Wizard_Bookings::link_post()), so the Stay widgets and the
 *   page's booking form find its unit or service; undo() takes the post types away and clears
 *   the links of the rows that stay; a page somebody booked through since is the site's: Undo
 *   setup keeps it, and its post type with it (keep_post());
 * - part(): the travel parts of the pages (ARNSMESU_Setup_Demo_Pages puts the section's heading
 *   above them):
 *   - "tr-search": the Stay search (night or day as the demo books) leading to the plan's
 *     results page, with the plan's hero image after it; for the tours a button to their list;
 *   - "tr-results": the Stay results with the plan's texts (a total that names no {price} gets
 *     it); for the tours the tour pages in ARN Content Grid;
 *   - "tr-calendar": one availability calendar per unit, each with a button to its page;
 *   - "tr-departures": the class timetable of the departures the weekly timetable opened, and the
 *     booking form on the same page, which its "Book" fills;
 *   - "tr-rates": the base and weekend price of the demo's units in a table (as at install); for
 *     a transfer the one price of each route the setup wrote, with the plan's notes; a table
 *     scrolls sideways on a narrow screen (scroll_box());
 *   - "tr-transfer": the Transfer booking widget, after the plan's line for groups;
 *   - "tr-policy": the plan's blocks, the cancellation block from the plan's booking settings;
 *   - "tr-map": the site owner's address with a link to its map address, from Company Data
 *     (a transfer's zones by name); no map is loaded;
 *   - "tr-manage": the cancellation rule the e-mail's management link follows;
 * - dining_part(): the in-room dining menu of the Dining module (4.0.0-f), given by its writer
 *   while the module is there.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Demo_Travel {

	/** The stay widgets (ARNSMESU_Bookings_Stay_Front::WIDGETS). */
	const SEARCH   = 'arnsmesu-stay-search';
	const RESULTS  = 'arnsmesu-stay-results';
	const CALENDAR = 'arnsmesu-stay-calendar';

	/** The booking form and the class timetable of the Calendar. */
	const BOOKING   = 'arnsmesu-booking';
	const TIMETABLE = 'arnsmesu-booking-timetable';

	/** The transfer booking widget (ARNSMESU_Bookings_Transfer_Front). */
	const TRANSFER = 'arnsmesu-transfer-booking';

	/** The field that names a record's unit or tour in the setup data. */
	const BOOKING_FIELD = 'tr_booking_id';

	/** The writer of the Dining module that gives the room service parts. */
	const DINING_WRITER = 'ARNSMESU_Dining_Demo';

	/* Content model and records ---------------------------------------------------------------- */

	/**
	 * Writer "setup" of a travel demo: its unit or tour type and the type's taxonomy, set up and
	 * registered now. Null for any other demo (ARNSMESU_Bookings_Demo::setup() goes on).
	 *
	 * @param array $context Step context (ARNSMESU_Setup_Demo::context()).
	 * @return array|null types and taxonomies.
	 */
	public static function setup( array $context ) {
		$model = isset( $context['data']['content_model'] ) && is_array( $context['data']['content_model'] ) ? $context['data']['content_model'] : array();
		$types = array();
		foreach ( isset( $model['types'] ) ? (array) $model['types'] : array() as $type ) {
			if ( ! is_array( $type ) || ! isset( $type['key'] ) || ! in_array( $type['key'], ARNSMESU_Bookings_Unit_Posts::TYPES, true ) ) {
				continue;
			}
			$types[ $type['key'] ] = array(
				'plural'   => (string) $type['plural'],
				'singular' => (string) $type['singular'],
				'slug'     => (string) $type['slug'],
				'taxonomy' => array(),
			);
			foreach ( isset( $model['taxonomies'] ) ? (array) $model['taxonomies'] : array() as $taxonomy ) {
				if ( is_array( $taxonomy ) && isset( $taxonomy['types'] ) && in_array( $type['key'], (array) $taxonomy['types'], true ) ) {
					$types[ $type['key'] ]['taxonomy'] = array_intersect_key( $taxonomy, array_flip( array( 'key', 'plural', 'singular', 'slug' ) ) );
					break;
				}
			}
		}
		if ( ! $types ) {
			return null;
		}
		$keys       = ARNSMESU_Bookings_Unit_Posts::add( $types );
		$taxonomies = array();
		foreach ( $keys as $key ) {
			if ( $types[ $key ]['taxonomy'] && taxonomy_exists( $types[ $key ]['taxonomy']['key'] ) ) {
				$taxonomies[] = $types[ $key ]['taxonomy']['key'];
			}
		}
		return array(
			'types'      => $keys,
			'taxonomies' => $taxonomies,
		);
	}

	/**
	 * Writer "fields": the fields of a unit or tour type as the plan's content model names them.
	 *
	 * @param string $post_type Post type.
	 * @param array  $context   Step context.
	 * @return array<string,array> Field key => definition (type).
	 */
	public static function fields( $post_type, array $context ) {
		$fields = array();
		$groups = isset( $context['data']['content_model']['groups'] ) ? (array) $context['data']['content_model']['groups'] : array();
		foreach ( $groups as $group ) {
			if ( ! is_array( $group ) || ! isset( $group['types'] ) || ! in_array( $post_type, (array) $group['types'], true ) ) {
				continue;
			}
			foreach ( isset( $group['fields'] ) ? (array) $group['fields'] : array() as $field ) {
				if ( is_array( $field ) && ! empty( $field['key'] ) && ! empty( $field['type'] ) ) {
					$fields[ (string) $field['key'] ] = array( 'type' => (string) $field['type'] );
				}
			}
		}
		return $fields;
	}

	/**
	 * Writer "records": links a unit or tour page to the unit and rate plan (or the tour's
	 * service) the setup wrote under its tr_booking_id.
	 *
	 * @param int   $post_id Post made.
	 * @param array $record  Plan record.
	 * @param array $context Step context.
	 * @return void
	 */
	public static function record( $post_id, array $record, array $context ) {
		$key  = isset( $record['fields'][ self::BOOKING_FIELD ] ) && is_string( $record['fields'][ self::BOOKING_FIELD ] ) ? $record['fields'][ self::BOOKING_FIELD ] : '';
		$demo = self::setup_demo( $context );
		if ( '' === $key || '' === $demo || ! ARNSMESU_Bookings_Schema::ready() ) {
			return;
		}
		ARNSMESU_Setup_Wizard_Bookings::link_post( 'resources', $demo . ':resource:' . $key, (int) $post_id );
		ARNSMESU_Setup_Wizard_Bookings::link_post( 'services', $demo . ':service:' . $key, (int) $post_id );
	}

	/**
	 * Writer "undo" (Undo setup of an apply of a travel demo, after its posts were deleted): its
	 * post types go but a type that still has posts (a sample unit Undo setup kept because the
	 * site owner changed it, or the owner's own), and the rows that stay no longer point to the
	 * deleted pages.
	 *
	 * @param array $journal ARNSMESU_Setup_Demo::install() of the undone apply.
	 * @return void
	 */
	public static function undo( $journal ) {
		$types = is_array( $journal ) && isset( $journal['types'] ) ? array_intersect( (array) $journal['types'], ARNSMESU_Bookings_Unit_Posts::TYPES ) : array();
		$types = array_filter( $types, array( __CLASS__, 'unused_type' ) );
		if ( $types ) {
			ARNSMESU_Bookings_Unit_Posts::remove( $types );
		}
		$demo = is_array( $journal ) && isset( $journal['demo'] ) ? (string) $journal['demo'] : '';
		if ( '' !== $demo && ARNSMESU_Bookings_Schema::ready() ) {
			ARNSMESU_Setup_Wizard_Bookings::unlink_deleted( $demo );
		}
	}

	/**
	 * Filter "arnsmesu/setup/keep_post" (ARNSMESU_Setup_Wizard_Apply::keeps()): Undo setup keeps a
	 * sample unit or tour page somebody booked through since the apply (VDX-P-278): an appointment
	 * of the unit or the rate plan (the tour's service) the page is linked to (record()) that has an
	 * attendee or is not a session the weekly timetable opened. The appointments stay either way;
	 * the page stays with them.
	 *
	 * @param bool   $keep    Whether another module keeps the post.
	 * @param int    $post_id Post the setup made.
	 * @param string $kind    Backup kind.
	 * @return bool
	 */
	public static function keep_post( $keep, $post_id, $kind ) {
		global $wpdb;
		if ( $keep || ARNSMESU_Setup_Demo::KIND_RECORDS !== $kind || ! in_array( get_post_type( $post_id ), ARNSMESU_Bookings_Unit_Posts::TYPES, true ) || ! ARNSMESU_Bookings_Schema::ready() ) {
			return $keep;
		}
		$bookings  = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$attendees = ARNSMESU_Bookings_Schema::table( 'attendees' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; Undo setup only.
		$service = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT b.id FROM %i b INNER JOIN %i s ON s.id = b.service_id WHERE s.post_id = %d AND ( b.import_source IS NULL OR b.import_source NOT IN ( %s, %s ) OR EXISTS ( SELECT 1 FROM %i a WHERE a.booking_id = b.id ) ) LIMIT 1',
				$bookings,
				ARNSMESU_Bookings_Schema::table( 'services' ),
				(int) $post_id,
				ARNSMESU_Setup_Wizard_Bookings::SOURCE,
				'program',
				$attendees
			)
		);
		if ( null !== $service ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; Undo setup only.
		$resource = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT b.id FROM %i r INNER JOIN %i br ON br.resource_id = r.id INNER JOIN %i b ON b.id = br.booking_id WHERE r.post_id = %d AND ( b.import_source IS NULL OR b.import_source NOT IN ( %s, %s ) OR EXISTS ( SELECT 1 FROM %i a WHERE a.booking_id = b.id ) ) LIMIT 1',
				ARNSMESU_Bookings_Schema::table( 'resources' ),
				ARNSMESU_Bookings_Schema::table( 'booking_resources' ),
				$bookings,
				(int) $post_id,
				ARNSMESU_Setup_Wizard_Bookings::SOURCE,
				'program',
				$attendees
			)
		);
		return null !== $resource;
	}

	/**
	 * Whether a unit or tour type has no post left but in the Trash and auto-drafts (Undo setup
	 * may take it away: its pages would otherwise vanish from the screens and the site).
	 *
	 * @param string $post_type Post type key.
	 * @return bool
	 */
	private static function unused_type( $post_type ) {
		$posts = get_posts(
			array(
				'post_type'   => (string) $post_type,
				'post_status' => 'any',
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		return ! $posts;
	}

	/* Parts ------------------------------------------------------------------------------------ */

	/**
	 * Writer "parts": the elements of a travel part.
	 *
	 * @param array $section Plan section.
	 * @param array $texts   Plan texts.
	 * @param array $context Pages context (ARNSMESU_Setup_Demo_Pages).
	 * @return array|null Elementor elements; null when the part cannot be built.
	 */
	public static function part( array $section, array $texts, array $context ) {
		$settings = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
		switch ( substr( (string) $section['free_source'], 4 ) ) {
			case 'tr-search':
				return self::search( $settings, $texts, $context );
			case 'tr-results':
				return self::results( $settings, $texts, $context );
			case 'tr-calendar':
				return self::calendars( $settings, $context );
			case 'tr-departures':
				return self::departures( $texts, $context );
			case 'tr-rates':
				return 'trip' === self::unit( $context ) ? self::route_prices( $settings, $texts, $context ) : self::rates( $context );
			case 'tr-policy':
				return self::policy( $texts, $context );
			case 'tr-map':
				return self::map( $settings, $texts, $context );
			case 'tr-manage':
				return self::manage( $context );
			case 'tr-transfer':
				return self::transfer( $settings, $texts, $context );
		}
		return null;
	}

	/**
	 * Writer "parts" of the in-room dining menu: the Dining module's writer builds it while the
	 * module is there; without it the part is not available.
	 *
	 * @param array $section Plan section.
	 * @param array $texts   Plan texts.
	 * @param array $context Pages context.
	 * @return array|null
	 */
	public static function dining_part( array $section, array $texts, array $context ) {
		if ( ! is_callable( array( self::DINING_WRITER, 'part' ) ) ) {
			return null;
		}
		return call_user_func( array( self::DINING_WRITER, 'part' ), $section, $texts, $context );
	}

	/**
	 * The search: the Stay search for the demo's unit, or for the tours a button to their list;
	 * then the plan's hero image.
	 *
	 * @param array $settings Plan settings of the part.
	 * @param array $texts    Plan texts.
	 * @param array $context  Pages context.
	 * @return array|null
	 */
	private static function search( array $settings, array $texts, array $context ) {
		$results  = isset( $settings['results_page'] ) ? self::page_link( (string) $settings['results_page'], $context ) : '';
		$elements = array();
		if ( 'departure' === self::unit( $context ) ) {
			// The list of the tours needs no search above it: there the part adds nothing.
			if ( '' === $results || '' === self::item( $texts, 'button' ) ) {
				return array();
			}
			$elements[] = ARNSMESU_Setup_Demo_Pages::button( self::item( $texts, 'button' ), $results, 'solid' );
		} else {
			$search     = isset( $context['data']['booking_settings']['search']['defaults'] ) ? (array) $context['data']['booking_settings']['search']['defaults'] : array();
			$elements[] = ARNSMESU_Setup_Demo_Pages::widget(
				self::SEARCH,
				array(
					'unit'         => self::stay_unit( $context ),
					'results_page' => ARNSMESU_Setup_Demo_Pages::url_control( $results ),
					'show_kind'    => '',
					'adults'       => isset( $search['adults'] ) ? max( 1, (int) $search['adults'] ) : 2,
					'heading'      => '',
					'description'  => '',
					'button_text'  => self::item( $texts, 'button' ),
				)
			);
		}
		if ( ! empty( $settings['background_image'] ) && isset( $context['images'][ (string) $settings['background_image'] ] ) ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::image( (string) $settings['background_image'], $context );
		}
		return $elements;
	}

	/**
	 * The results: the Stay results with the plan's texts, or the tour pages in ARN Content Grid.
	 *
	 * @param array $settings Plan settings of the part.
	 * @param array $texts    Plan texts.
	 * @param array $context  Pages context.
	 * @return array|null
	 */
	private static function results( array $settings, array $texts, array $context ) {
		if ( 'departure' === self::unit( $context ) ) {
			return array(
				ARNSMESU_Setup_Demo_Pages::widget(
					'arnsmesu-content-grid',
					array(
						'post_type' => ARNSMESU_Setup_Demo_Pages::post_type_of( $settings, $context ),
						'count'     => 12,
						'layout'    => 'cards',
						'excerpt'   => 'yes',
						'columns'   => '3',
					)
				),
			);
		}
		$day   = 'day' === self::stay_unit( $context );
		$total = self::item( $texts, 'price_label' );
		if ( '' !== $total && false === strpos( $total, '{price}' ) ) {
			/* translators: %s: a total's label from the demo, such as "Total for {nights} nights". */
			$total = sprintf( __( '%s: {price}', 'arn-smart-site-utilities-for-elementor' ), $total );
		}
		$named = array(
			'empty'          => self::item( $texts, 'empty' ),
			'button'         => self::item( $texts, 'button' ),
			'button_request' => self::item( $texts, 'button_request' ),
		);
		// The plan writes the day units' totals with {days}: they are the widget's day texts.
		$named[ $day ? 'price_day' : 'price_label' ] = $total;
		$named[ $day ? 'from_day' : 'from_label' ]   = self::item( $texts, 'from_label' );

		$widget = array(
			'unit'       => $day ? 'day' : 'night',
			'kind'       => '',
			'show_image' => 'yes',
		);
		// A text the plan leaves out keeps the widget's own.
		$widget += array_filter(
			$named,
			static function ( $value ) {
				return '' !== $value;
			}
		);
		return array( ARNSMESU_Setup_Demo_Pages::widget( self::RESULTS, $widget ) );
	}

	/**
	 * One availability calendar per unit, each under the unit's name with a button to its page.
	 *
	 * @param array $settings Plan settings of the part.
	 * @param array $context  Pages context.
	 * @return array|null
	 */
	private static function calendars( array $settings, array $context ) {
		$months   = isset( $settings['months'] ) ? max( 1, min( ARNSMESU_Bookings_Stay_Rest::MAX_MONTHS, (int) $settings['months'] ) ) : 2;
		$button   = self::results_text( 'button_request', $context );
		$button   = '' !== $button ? $button : self::results_text( 'button', $context );
		$elements = array();
		foreach ( self::unit_rows( $context ) as $row ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::widget(
				self::CALENDAR,
				array(
					'resource' => (string) (int) $row['id'],
					'months'   => $months,
					'select'   => '',
					'heading'  => (string) $row['name'],
				)
			);
			$page = (int) $row['post_id'] ? (string) get_permalink( (int) $row['post_id'] ) : '';
			if ( '' !== $page && '' !== $button ) {
				$elements[] = ARNSMESU_Setup_Demo_Pages::button( $button, $page, 'outline' );
			}
		}
		return $elements ? $elements : null;
	}

	/**
	 * The departures: the class timetable (week view) and the booking form under it, which the
	 * timetable's "Book" fills on this page.
	 *
	 * @param array $texts   Plan texts.
	 * @param array $context Pages context.
	 * @return array|null
	 */
	private static function departures( array $texts, array $context ) {
		$page = isset( $context['pages'][ $context['page'] ] ) ? (string) get_permalink( $context['pages'][ $context['page'] ] ) : '';
		if ( '' === $page ) {
			return null;
		}
		$named  = array(
			'class_filter_label' => __( 'Tour', 'arn-smart-site-utilities-for-elementor' ),
			'all_classes'        => __( 'All tours', 'arn-smart-site-utilities-for-elementor' ),
			'full_text'          => self::item( $texts, 'full_label' ),
			'dialog_button'      => self::item( $texts, 'button' ),
		);
		$widget = array(
			'view'      => 'week',
			'book_page' => ARNSMESU_Setup_Demo_Pages::url_control( $page ),
		);
		$widget += array_filter(
			$named,
			static function ( $value ) {
				return '' !== $value;
			}
		);
		return array(
			ARNSMESU_Setup_Demo_Pages::widget( self::TIMETABLE, $widget ),
			ARNSMESU_Setup_Demo_Pages::widget(
				self::BOOKING,
				array(
					'service'      => '0',
					'from_address' => 'yes',
					'heading'      => '',
					'button_text'  => '',
				)
			),
		);
	}

	/**
	 * The base and weekend price of every unit in a table.
	 *
	 * @param array $context Pages context.
	 * @return array|null
	 */
	private static function rates( array $context ) {
		$rows = '';
		foreach ( self::unit_rows( $context ) as $row ) {
			$plans  = ARNSMESU_Bookings_Stay::plans( (int) $row['id'], false );
			$day    = $plans && 'day' === $plans[0]['unit'];
			$prices = ARNSMESU_Bookings_Rates::prices( (int) $row['id'] );
			$cells  = array();
			foreach ( array( 'base', 'weekend' ) as $part ) {
				if ( null === $prices[ $part ] ) {
					$cells[] = '';
				} elseif ( $day ) {
					/* translators: %s: price of a day. */
					$cells[] = sprintf( __( '%s per day', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Stay_Rest::money( (float) $prices[ $part ] ) );
				} else {
					/* translators: %s: price of a night. */
					$cells[] = sprintf( __( '%s per night', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Stay_Rest::money( (float) $prices[ $part ] ) );
				}
			}
			$rows .= '<tr><th scope="row">' . esc_html( (string) $row['name'] ) . '</th><td>' . esc_html( $cells[0] ) . '</td><td>' . esc_html( $cells[1] ) . '</td></tr>';
		}
		if ( '' === $rows ) {
			return null;
		}
		$html = '<table><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Unit', 'arn-smart-site-utilities-for-elementor' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Base price', 'arn-smart-site-utilities-for-elementor' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Weekend price', 'arn-smart-site-utilities-for-elementor' ) . '</th>'
			. '</tr></thead><tbody>' . $rows . '</tbody></table>';
		return array( ARNSMESU_Setup_Demo_Pages::text( self::scroll_box( __( 'Prices', 'arn-smart-site-utilities-for-elementor' ), $html ) ) );
	}

	/**
	 * A transfer's route prices: one row per route of the plan the setup wrote (for "airport
	 * routes" only those with the airport at one end) with its one price per trip, each way;
	 * then the plan's notes.
	 *
	 * @param array $settings Plan settings of the part.
	 * @param array $texts    Plan texts.
	 * @param array $context  Pages context.
	 * @return array|null
	 */
	private static function route_prices( array $settings, array $texts, array $context ) {
		global $wpdb;
		$demo    = self::setup_demo( $context );
		$data    = ARNSMESU_Setup_Wizard_Bookings::data( $demo );
		$plan    = isset( $context['data']['booking_settings'] ) && is_array( $context['data']['booking_settings'] ) ? $context['data']['booking_settings'] : array();
		$airport = array();
		if ( 'airport routes' === self::item( $settings, 'routes' ) ) {
			foreach ( isset( $plan['zones'] ) ? (array) $plan['zones'] : array() as $zone ) {
				if ( is_array( $zone ) && ! empty( $zone['is_airport'] ) && isset( $zone['id'] ) ) {
					$airport[] = (string) $zone['id'];
				}
			}
		}
		$rows = '';
		foreach ( $data && isset( $plan['routes'] ) && ARNSMESU_Bookings_Schema::ready() ? (array) $plan['routes'] : array() as $route ) {
			if ( ! is_array( $route ) || ! isset( $route['id'], $route['from'], $route['to'] ) ) {
				continue;
			}
			if ( $airport && ! array_intersect( array( (string) $route['from'], (string) $route['to'] ), $airport ) ) {
				continue;
			}
			// The setup's key of a route price is the plan's route and the vehicle class ("airport-downtown-sedan").
			foreach ( isset( $data['routes'] ) ? $data['routes'] : array() as $key => $price ) {
				if ( $route['id'] . '-' . $price['resource'] !== $key ) {
					continue;
				}
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE import_source = %s AND import_id = %s', ARNSMESU_Bookings_Schema::table( 'routes' ), ARNSMESU_Setup_Wizard_Bookings::SOURCE, $demo . ':route:' . $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, once at install.
				if ( ! is_array( $row ) || 'active' !== $row['status'] ) {
					continue;
				}
				/* translators: 1: where a route starts, 2: where it ends. */
				$name  = sprintf( __( '%1$s – %2$s', 'arn-smart-site-utilities-for-elementor' ), $row['origin'], $row['destination'] );
				$rows .= '<tr><th scope="row">' . esc_html( $name ) . '</th><td>' . esc_html( ARNSMESU_Bookings_Stay_Rest::money( (float) $row['price'] ) ) . '</td></tr>';
			}
		}
		if ( '' === $rows ) {
			return null;
		}
		$html = '<table><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Route', 'arn-smart-site-utilities-for-elementor' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Price per trip', 'arn-smart-site-utilities-for-elementor' ) . '</th>'
			. '</tr></thead><tbody>' . $rows . '</tbody></table>';
		return array( ARNSMESU_Setup_Demo_Pages::text( self::scroll_box( __( 'Route prices', 'arn-smart-site-utilities-for-elementor' ), $html ) . self::lines_html( isset( $texts['notes'] ) ? (array) $texts['notes'] : array() ) ) );
	}

	/**
	 * A transfer's booking: the plan's line for groups (a larger group sends a request in this
	 * edition), the Transfer booking widget and the plan's hero image. The widget books in one
	 * form, so its own button texts stay (the plan's "See the price" and "Continue" name steps it
	 * does not have).
	 *
	 * @param array $settings Plan settings of the part.
	 * @param array $texts    Plan texts.
	 * @param array $context  Pages context.
	 * @return array
	 */
	private static function transfer( array $settings, array $texts, array $context ) {
		$elements = array();
		$group    = self::lines_html( array( self::item( $texts, 'group_request' ) ) );
		if ( '' !== $group ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::text( $group );
		}
		$elements[] = ARNSMESU_Setup_Demo_Pages::widget( self::TRANSFER, array( 'heading' => '' ) );
		if ( ! empty( $settings['background_image'] ) && isset( $context['images'][ (string) $settings['background_image'] ] ) ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::image( (string) $settings['background_image'], $context );
		}
		return $elements;
	}

	/**
	 * The rules of a policies page: each block's title and text, the cancellation block with the
	 * demo's own rule.
	 *
	 * @param array $texts   Plan texts.
	 * @param array $context Pages context.
	 * @return array|null
	 */
	private static function policy( array $texts, array $context ) {
		$html = '';
		foreach ( isset( $texts['blocks'] ) && is_array( $texts['blocks'] ) ? $texts['blocks'] : array() as $block ) {
			if ( ! is_array( $block ) || '' === self::item( $block, 'title' ) ) {
				continue;
			}
			$text = 'booking_settings.cancellation' === self::item( $block, 'source' ) ? self::cancellation( $context ) : self::item( $block, 'text' );
			if ( '' === $text ) {
				continue;
			}
			$html .= '<h3>' . esc_html( self::item( $block, 'title' ) ) . '</h3><p>' . esc_html( $text ) . '</p>';
		}
		return '' === $html ? null : array( ARNSMESU_Setup_Demo_Pages::text( $html ) );
	}

	/**
	 * The demo's cancellation rule ('' when the plan has none).
	 *
	 * @param array $context Pages context.
	 * @return string
	 */
	private static function cancellation( array $context ) {
		$rules = isset( $context['data']['booking_settings']['cancellation'] ) && is_array( $context['data']['booking_settings']['cancellation'] ) ? $context['data']['booking_settings']['cancellation'] : array();
		return self::item( $rules, 'text' );
	}

	/**
	 * The place: the site owner's address (or a transfer's zones by name) and a link to its map
	 * address with the plan's button text (both from Company Data, ARNSMESU_Setup_Demo_Company;
	 * nothing without them: the demo's place is made up, and the pages step says so).
	 *
	 * @param array $settings Plan settings of the part.
	 * @param array $texts    Plan texts.
	 * @param array $context  Pages context.
	 * @return array
	 */
	private static function map( array $settings, array $texts, array $context ) {
		$company = isset( $context['data']['company'] ) && is_array( $context['data']['company'] ) ? $context['data']['company'] : array();
		$markers = isset( $settings['markers'] ) ? implode( ' ', array_map( 'strval', (array) $settings['markers'] ) ) : '';
		$lines   = array();
		if ( 0 === strpos( $markers, 'zones' ) ) {
			foreach ( isset( $context['data']['booking_settings']['zones'] ) ? (array) $context['data']['booking_settings']['zones'] : array() as $zone ) {
				if ( is_array( $zone ) && '' !== self::item( $zone, 'label' ) ) {
					$lines[] = self::item( $zone, 'label' );
				}
			}
		} elseif ( isset( $company['address'] ) && is_string( $company['address'] ) && '' !== trim( $company['address'] ) ) {
			$lines[] = implode( ', ', array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $company['address'] ) ), 'strlen' ) );
		}
		$elements = array();
		$html     = self::lines_html( $lines );
		if ( '' !== $html ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::text( $html );
		}
		if ( ! empty( $company['map']['url'] ) && '' !== self::item( $texts, 'button' ) ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::button( self::item( $texts, 'button' ), (string) $company['map']['url'], 'outline' );
		}
		return $elements;
	}

	/**
	 * The management page: the cancellation rule its link follows.
	 *
	 * @param array $context Pages context.
	 * @return array|null
	 */
	private static function manage( array $context ) {
		$html = self::lines_html( array( self::cancellation( $context ) ) );
		return '' === $html ? null : array( ARNSMESU_Setup_Demo_Pages::text( $html ) );
	}

	/* Plan data and rows ----------------------------------------------------------------------- */

	/**
	 * The demo of the step "bookings_setup" whose rows the installer's demo uses ('' for none).
	 *
	 * @param array $context Step or pages context.
	 * @return string
	 */
	private static function setup_demo( array $context ) {
		$state = isset( $context['state'] ) && is_array( $context['state'] ) ? $context['state'] : array();
		return ARNSMESU_Setup_Wizard_Bookings::demo( isset( $state['type'] ) ? (string) $state['type'] : '', isset( $state['variant'] ) ? (string) $state['variant'] : '' );
	}

	/**
	 * The demo's unit of booking (booking_settings.unit): night, day, departure or trip.
	 *
	 * @param array $context Pages context.
	 * @return string
	 */
	private static function unit( array $context ) {
		return isset( $context['data']['booking_settings']['unit'] ) ? (string) $context['data']['booking_settings']['unit'] : 'night';
	}

	/**
	 * The unit the stay widgets of the demo book by: day or night.
	 *
	 * @param array $context Pages context.
	 * @return string
	 */
	private static function stay_unit( array $context ) {
		return 'day' === self::unit( $context ) ? 'day' : 'night';
	}

	/**
	 * The active units the setup wrote for the demo, in the order of its data.
	 *
	 * @param array $context Pages context.
	 * @return array[] resources rows.
	 */
	private static function unit_rows( array $context ) {
		global $wpdb;
		$demo = self::setup_demo( $context );
		$data = ARNSMESU_Setup_Wizard_Bookings::data( $demo );
		$rows = array();
		if ( ! $data || ! isset( $data['resources'] ) || ! ARNSMESU_Bookings_Schema::ready() ) {
			return $rows;
		}
		foreach ( array_keys( $data['resources'] ) as $key ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE import_source = %s AND import_id = %s', ARNSMESU_Bookings_Schema::table( 'resources' ), ARNSMESU_Setup_Wizard_Bookings::SOURCE, $demo . ':resource:' . $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, once at install.
			if ( is_array( $row ) && 'active' === $row['status'] ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * A text of the demo's results part ('' when it has none).
	 *
	 * @param string $key     Text key.
	 * @param array  $context Pages context.
	 * @return string
	 */
	private static function results_text( $key, array $context ) {
		foreach ( isset( $context['data']['pages'] ) ? (array) $context['data']['pages'] : array() as $page ) {
			foreach ( is_array( $page ) && isset( $page['sections'] ) ? (array) $page['sections'] : array() as $section ) {
				if ( is_array( $section ) && isset( $section['free_source'] ) && 'new:tr-results' === $section['free_source'] ) {
					return self::item( isset( $section['texts'] ) && is_array( $section['texts'] ) ? $section['texts'] : array(), $key );
				}
			}
		}
		return '';
	}

	/**
	 * The address of a page the demo made or uses, by its key ('' when there is none).
	 *
	 * @param string $key     Page key.
	 * @param array  $context Pages context.
	 * @return string
	 */
	private static function page_link( $key, array $context ) {
		$key = sanitize_key( $key );
		return '' !== $key && ! empty( $context['pages'][ $key ] ) ? (string) get_permalink( $context['pages'][ $key ] ) : '';
	}

	/**
	 * Lines as paragraphs (empty lines left out).
	 *
	 * @param string[] $lines Lines.
	 * @return string Escaped HTML; '' for none.
	 */
	private static function lines_html( array $lines ) {
		$html = '';
		foreach ( $lines as $line ) {
			if ( is_string( $line ) && '' !== trim( $line ) ) {
				$html .= '<p>' . esc_html( trim( $line ) ) . '</p>';
			}
		}
		return $html;
	}

	/**
	 * A table in a box of its own that scrolls sideways on a narrow screen, so the theme does not
	 * cut its last columns off. The page is demo content, where the module's stylesheet may not
	 * load, so the box carries its own style; it is a named region that takes the focus, so the
	 * keyboard scrolls it too.
	 *
	 * @param string $label Name of the region (plain text).
	 * @param string $table Escaped table HTML.
	 * @return string Escaped HTML.
	 */
	private static function scroll_box( $label, $table ) {
		return '<div role="region" aria-label="' . esc_attr( $label ) . '" tabindex="0" style="overflow-x:auto">' . $table . '</div>';
	}

	/**
	 * A text of a plan item.
	 *
	 * @param array  $item Plan item.
	 * @param string $key  Text key.
	 * @return string
	 */
	private static function item( array $item, $key ) {
		return isset( $item[ $key ] ) && is_string( $item[ $key ] ) ? $item[ $key ] : '';
	}
}
