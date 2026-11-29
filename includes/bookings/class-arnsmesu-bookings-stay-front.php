<?php
/**
 * Bookings: the visitor's side of stays and rentals (konaklama-d/PLAN.md d11
 * and d12): four Elementor widgets and their assets.
 *
 * - arnsmesu-stay-search (ARNSMESU_Elementor_Stay_Search): dates and guests,
 *   sent by GET to the results page (templates/bookings/stay-search.php).
 * - arnsmesu-stay-results (ARNSMESU_Elementor_Stay_Results): the units with
 *   their "from" price, drawn on the server (no availability, so a cached
 *   page stays right); with dates in the address the script asks
 *   GET arnsmesu/v1/bookings/stays for the units free on them with the total
 *   for the stay and shows those (templates/bookings/stay-results.php).
 * - arnsmesu-stay-calendar (ARNSMESU_Elementor_Stay_Calendar): a unit's free
 *   and full dates by month (GET arnsmesu/v1/bookings/stays/calendar); its days
 *   are buttons in a grid moved with the arrow keys, and choosing a check-in
 *   and a check-out date fills the booking widget of the same unit on the page
 *   (the event arnsmesu:stay-dates; templates/bookings/stay-calendar.php).
 * - arnsmesu-stay-booking (ARNSMESU_Elementor_Stay_Booking): dates, guests, the
 *   nights and the total (GET arnsmesu/v1/bookings/stays/quote, read out
 *   through an aria-live region), the guest's details and the booking or the
 *   request (POST arnsmesu/v1/bookings/stays/book; templates/bookings/stay-booking.php).
 * Every route is ARNSMESU_Bookings_Stay_Rest's and never cached. There are no
 * extras, fees or price breakdown here (ARN Smart Vendix's): the booking form
 * shows the nights (or days) and the total.
 *
 * The unit of the calendar and the booking widget is the one chosen in the
 * widget, else the unit linked to the post shown (resources.post_id: the
 * unit's public page). Dates and guests travel in the page address under
 * prefixed names (ARG_*, the names ARN Smart Vendix reads too, so links keep
 * working after a move), so a post type or taxonomy of the same name never
 * takes the request over: the search sends them to the results page, a
 * result's link carries them to the unit's page, where the booking widget
 * starts from them. The widgets' control keys are those of ARN Smart Vendix's
 * stay widgets, which draw the elements built here after a move.
 *
 * The stylesheet and the script (assets/css/bookings-stay.css,
 * assets/js/bookings-stay.js, no jQuery) load only where one of the widgets is
 * drawn: each names them as its dependencies.
 *
 * Hooked by ARNSMESU_Bookings::boot() while the module is on; the widgets come
 * with ARNSMESU_Bookings::register_widgets().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Stay_Front {

	/** Handle of the stylesheet and the script. */
	const HANDLE = 'arnsmesu-stay';

	/** Address arguments: dates (Y-m-d), times of a rental (H:i), guests and kind of a search. */
	const ARG_CHECKIN     = 'arnvx_checkin';
	const ARG_CHECKOUT    = 'arnvx_checkout';
	const ARG_PICKUP      = 'arnvx_pickup';
	const ARG_PICKUP_TIME = 'arnvx_pickup_time';
	const ARG_RETURN      = 'arnvx_return';
	const ARG_RETURN_TIME = 'arnvx_return_time';
	const ARG_ADULTS      = 'arnvx_adults';
	const ARG_CHILDREN    = 'arnvx_children';
	const ARG_KIND        = 'arnvx_kind';

	/** Time of a pickup or a return when the address names none. */
	const DEFAULT_TIME = '10:00';

	/** Widget file => class (outside the class map: the widget base is loaded when they register). */
	const WIDGETS = array(
		'class-arnsmesu-elementor-stay-search.php'   => 'ARNSMESU_Elementor_Stay_Search',
		'class-arnsmesu-elementor-stay-results.php'  => 'ARNSMESU_Elementor_Stay_Results',
		'class-arnsmesu-elementor-stay-calendar.php' => 'ARNSMESU_Elementor_Stay_Calendar',
		'class-arnsmesu-elementor-stay-booking.php'  => 'ARNSMESU_Elementor_Stay_Booking',
	);

	/** @var int Widgets drawn in this request (unique ids). */
	private static $count = 0;

	/** Hooks the routes and the assets. */
	public static function init() {
		add_action( 'rest_api_init', array( 'ARNSMESU_Bookings_Stay_Rest', 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
	}

	/** Registers the stylesheet and the script (loaded only where a widget is drawn). */
	public static function register_assets() {
		global $wp_locale;
		$route = static function ( $path ) {
			return ARNSMESU_Forms::language_url( rest_url( ARNSMESU_Bookings_Rest::REST_NAMESPACE . $path ) );
		};
		// Short and full weekday names from the site's first day of the week.
		$first = (int) get_option( 'start_of_week', 1 );
		$short = array();
		$long  = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$name    = $wp_locale->get_weekday( ( $first + $i ) % 7 );
			$short[] = $wp_locale->get_weekday_abbrev( $name );
			$long[]  = $name;
		}
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/bookings-stay.css', array(), ARNSMESU_VERSION );
		wp_register_script( self::HANDLE, ARNSMESU_URL . 'assets/js/bookings-stay.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuStay',
			array(
				'search'       => $route( ARNSMESU_Bookings_Stay_Rest::ROUTE_SEARCH ),
				'calendar'     => $route( ARNSMESU_Bookings_Stay_Rest::ROUTE_CALENDAR ),
				'quote'        => $route( ARNSMESU_Bookings_Stay_Rest::ROUTE_QUOTE ),
				'book'         => $route( ARNSMESU_Bookings_Stay_Rest::ROUTE_BOOK ),
				// Only a signed-in visitor's page carries a nonce; guests' pages may be cached.
				'nonce'        => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'startOfWeek'  => $first,
				'weekdays'     => $short,
				'weekdaysLong' => $long,
				'texts'        => array(
					'loading'     => __( 'Looking for free dates…', 'arn-smart-site-utilities-for-elementor' ),
					'failed'      => __( 'Something went wrong. Please check your connection and try again.', 'arn-smart-site-utilities-for-elementor' ),
					'pricing'     => __( 'Working out the price…', 'arn-smart-site-utilities-for-elementor' ),
					'chooseDates' => __( 'Choose your dates to see the price.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: total price of the stay. */
					'total'       => __( 'Total: %s', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: the date chosen as check-in. */
					'pickedIn'    => __( 'Check-in %s. Now choose the check-out date.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: 1: check-in date, 2: check-out date. */
					'pickedRange' => __( 'Your dates: %1$s to %2$s. They are filled in the booking form.', 'arn-smart-site-utilities-for-elementor' ),
					// The calendar's check-out choice explained: of a stay by the night, and of a rental by the day.
					'endNight'    => array(
						/* translators: %d: the fewest nights a stay from the chosen check-in may have. */
						'minimum' => __( 'Minimum nights from this check-in: %d.', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: 1: check-in date, 2: the fewest nights from it, 3: the first check-out date that gives them. */
						'short'   => __( 'Minimum nights from %1$s: %2$d. Choose %3$s or a later check-out date.', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: %s: the first night between the chosen dates that is not free. */
						'taken'   => __( 'The night of %s is not free. Choose a check-out date up to that day.', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: %s: a date on which no stay may end. */
						'noEnd'   => __( 'A stay cannot end on %s. Choose another check-out date.', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: %d: nights between the chosen dates. */
						'count'   => __( 'Nights: %d.', 'arn-smart-site-utilities-for-elementor' ),
					),
					'endDay'      => array(
						/* translators: %d: the fewest days a rental from the chosen start may have. */
						'minimum' => __( 'Minimum days from this start: %d.', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: 1: start date, 2: the fewest days from it, 3: the first end date that gives them. */
						'short'   => __( 'Minimum days from %1$s: %2$d. Choose %3$s or a later end date.', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: %s: the first day between the chosen dates that is not free. */
						'taken'   => __( '%s is not free. Choose an end date before it.', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: %s: a date on which no rental may end. */
						'noEnd'   => __( 'A rental cannot end on %s. Choose another end date.', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: %d: days between the chosen dates, both included. */
						'count'   => __( 'Days: %d.', 'arn-smart-site-utilities-for-elementor' ),
					),
					'sending'     => __( 'Booking…', 'arn-smart-site-utilities-for-elementor' ),
					'required'    => __( 'This field is required.', 'arn-smart-site-utilities-for-elementor' ),
					'email'       => __( 'Enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ),
					'consent'     => __( 'Please accept the privacy notice to book.', 'arn-smart-site-utilities-for-elementor' ),
					'dates'       => __( 'Please choose your dates.', 'arn-smart-site-utilities-for-elementor' ),
					'invalid'     => __( 'Please check the marked fields.', 'arn-smart-site-utilities-for-elementor' ),
					'pay'         => __( 'Continue to payment', 'arn-smart-site-utilities-for-elementor' ),
					'manage'      => __( 'See or cancel your booking', 'arn-smart-site-utilities-for-elementor' ),
					// The search's range picker (bookings-stay.js rangePicker()).
					'range'       => array(
						'open'     => __( 'Choose the dates on a calendar', 'arn-smart-site-utilities-for-elementor' ),
						'previous' => __( 'Previous month', 'arn-smart-site-utilities-for-elementor' ),
						'next'     => __( 'Next month', 'arn-smart-site-utilities-for-elementor' ),
						'close'    => __( 'Close the calendar', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: 1: start date, 2: end date. */
						'picked'   => __( 'Your dates: %1$s to %2$s.', 'arn-smart-site-utilities-for-elementor' ),
					),
					// The search's guest window (bookings-stay.js guestPicker()).
					'guests'      => array(
						'label'   => __( 'Guests', 'arn-smart-site-utilities-for-elementor' ),
						/* translators: 1: adults, 2: children. */
						'summary' => __( 'Adults: %1$s, children: %2$s', 'arn-smart-site-utilities-for-elementor' ),
						'done'    => __( 'Done', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
			)
		);
	}

	/** Enqueues the assets (registered first when the request has not registered them yet). */
	public static function enqueue() {
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/* Widgets -------------------------------------------------------------------- */

	/**
	 * The four stay widgets (ARNSMESU_Bookings::register_widgets(), once Elementor's widget base is loaded).
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 */
	public static function register_widgets( $widgets_manager ) {
		foreach ( self::WIDGETS as $file => $class_name ) {
			require_once __DIR__ . '/' . $file;
			$widgets_manager->register( new $class_name() );
		}
	}

	/**
	 * Units a widget may be set to (its control): active units with a public stay plan, read only in wp-admin.
	 *
	 * @param string $empty Label of the "0" choice.
	 * @return array<string,string>
	 */
	public static function unit_options( $empty ) {
		$options = array( '0' => $empty );
		if ( ! is_admin() || ! ARNSMESU_Bookings_Schema::ready() ) {
			return $options;
		}
		foreach ( ARNSMESU_Bookings_Stay::UNITS as $unit ) {
			foreach ( ARNSMESU_Bookings_Stay::units( $unit ) as $row ) {
				$options[ (string) (int) $row['id'] ] = (string) $row['name'];
			}
		}
		return $options;
	}

	/**
	 * Kinds a search or a results list may be limited to (its control).
	 *
	 * @param string $empty Label of the "all" choice.
	 * @return array<string,string>
	 */
	public static function kind_options( $empty ) {
		$options = array( '' => $empty );
		foreach ( ARNSMESU_Bookings_Catalog::resource_kinds() as $kind => $info ) {
			if ( array_intersect( ARNSMESU_Bookings_Stay::UNITS, $info['units'] ) ) {
				$options[ $kind ] = $info['label'];
			}
		}
		return $options;
	}

	/* The address ---------------------------------------------------------------- */

	/**
	 * Dates, guests and kind of the page address (a search, a result's link).
	 *
	 * @param string $unit night or day.
	 * @return array checkin, checkout (Y-m-d or ''), pickup, return (Y-m-d or ''), pickup_time, return_time
	 *               (H:i), adults (0: none named), children, kind; dates holds the engine's keys when both are named.
	 */
	public static function address( $unit ) {
		$read  = static function ( $name ) {
			// Only fills the widgets; nothing is changed, so no nonce.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) ) : '';
		};
		$date  = static function ( $value ) {
			$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
			return $day && $day->format( 'Y-m-d' ) === $value ? $value : '';
		};
		$time  = static function ( $value ) {
			$clock = ARNSMESU_Bookings_Stay::clock( $value );
			return '' === $clock ? self::DEFAULT_TIME : $clock;
		};
		$count = static function ( $value, $min ) {
			return ctype_digit( $value ) ? max( $min, min( ARNSMESU_Bookings_Stay_Rest::MAX_GUESTS, (int) $value ) ) : 0;
		};

		$values = array(
			'checkin'     => $date( $read( self::ARG_CHECKIN ) ),
			'checkout'    => $date( $read( self::ARG_CHECKOUT ) ),
			'pickup'      => $date( $read( self::ARG_PICKUP ) ),
			'pickup_time' => $time( $read( self::ARG_PICKUP_TIME ) ),
			'return'      => $date( $read( self::ARG_RETURN ) ),
			'return_time' => $time( $read( self::ARG_RETURN_TIME ) ),
			'adults'      => $count( $read( self::ARG_ADULTS ), 1 ),
			'children'    => $count( $read( self::ARG_CHILDREN ), 0 ),
			'kind'        => sanitize_key( $read( self::ARG_KIND ) ),
			'dates'       => array(),
		);
		if ( 'day' === $unit && '' !== $values['pickup'] && '' !== $values['return'] ) {
			$values['dates'] = array(
				'pickup' => $values['pickup'] . ' ' . $values['pickup_time'],
				'return' => $values['return'] . ' ' . $values['return_time'],
			);
		} elseif ( 'night' === $unit && '' !== $values['checkin'] && '' !== $values['checkout'] ) {
			$values['dates'] = array(
				'checkin'  => $values['checkin'],
				'checkout' => $values['checkout'],
			);
		}
		return $values;
	}

	/**
	 * A unit page's address with the dates and the guests of a search.
	 *
	 * @param string $url      Page address.
	 * @param array  $dates    checkin and checkout, or pickup and return (Y-m-d H:i).
	 * @param int    $adults   Adults (0: none).
	 * @param int    $children Children.
	 * @return string
	 */
	public static function unit_url( $url, array $dates, $adults, $children ) {
		$args = array();
		if ( isset( $dates['checkin'], $dates['checkout'] ) ) {
			$args[ self::ARG_CHECKIN ]  = $dates['checkin'];
			$args[ self::ARG_CHECKOUT ] = $dates['checkout'];
		} elseif ( isset( $dates['pickup'], $dates['return'] ) ) {
			$args[ self::ARG_PICKUP ]      = substr( $dates['pickup'], 0, 10 );
			$args[ self::ARG_PICKUP_TIME ] = substr( $dates['pickup'], 11, 5 );
			$args[ self::ARG_RETURN ]      = substr( $dates['return'], 0, 10 );
			$args[ self::ARG_RETURN_TIME ] = substr( $dates['return'], 11, 5 );
		}
		if ( $adults ) {
			$args[ self::ARG_ADULTS ]   = (int) $adults;
			$args[ self::ARG_CHILDREN ] = (int) $children;
		}
		return $args ? add_query_arg( array_map( 'rawurlencode', $args ), $url ) : $url;
	}

	/* Search --------------------------------------------------------------------- */

	/**
	 * Prints the search form (the widget); the template escapes every value.
	 *
	 * @param array $args {
	 *     @type string $unit         night or day.
	 *     @type string $results_page Address of the page with the results list ('' : this page).
	 *     @type string $heading      Heading ('' for none).
	 *     @type string $description  Text under the heading.
	 *     @type string $button       Button text.
	 *     @type bool   $show_kind    Offer the kinds (when there are several).
	 *     @type int    $adults       Adults the form starts with.
	 *     @type string $layout       bar (the fields in a row that wraps) or stacked (one under another).
	 * }
	 */
	public static function search( array $args ) {
		$args   = array_merge(
			array(
				'unit'         => 'night',
				'results_page' => '',
				'heading'      => '',
				'description'  => '',
				'button'       => '',
				'show_kind'    => false,
				'adults'       => 2,
				'layout'       => 'bar',
			),
			$args
		);
		$unit   = 'day' === $args['unit'] ? 'day' : 'night';
		$action = esc_url_raw( '' !== trim( (string) $args['results_page'] ) ? (string) $args['results_page'] : (string) get_permalink() );
		$action = '' !== $action ? $action : home_url( '/' );
		// A GET form drops the query of its action: the page's own arguments (?page_id=) go as hidden fields.
		$query = array();
		wp_parse_str( (string) wp_parse_url( $action, PHP_URL_QUERY ), $query );
		$kinds = array();
		if ( $args['show_kind'] ) {
			$known = ARNSMESU_Bookings_Catalog::resource_kinds();
			foreach ( array_unique( wp_list_pluck( ARNSMESU_Bookings_Stay::units( $unit ), 'kind' ) ) as $kind ) {
				$kinds[ $kind ] = isset( $known[ $kind ] ) ? $known[ $kind ]['label'] : $kind;
			}
		}
		$values = self::address( $unit );

		self::enqueue();
		$arnsmesu_stay = array(
			'id'          => 'arnsmesu-stay-' . ( ++self::$count ),
			'unit'        => $unit,
			'action'      => strtok( $action, '?' ),
			'hidden'      => array_filter( $query, 'is_scalar' ),
			'heading'     => (string) $args['heading'],
			'description' => (string) $args['description'],
			'button'      => '' !== trim( (string) $args['button'] ) ? (string) $args['button'] : __( 'Check availability', 'arn-smart-site-utilities-for-elementor' ),
			'kinds'       => count( $kinds ) > 1 ? $kinds : array(),
			'values'      => $values,
			'adults'      => $values['adults'] ? $values['adults'] : max( 1, (int) $args['adults'] ),
			'today'       => wp_date( 'Y-m-d' ),
			'stacked'     => 'stacked' === $args['layout'],
		);
		include dirname( __DIR__, 2 ) . '/templates/bookings/stay-search.php';
	}

	/* Results -------------------------------------------------------------------- */

	/**
	 * The results list's texts and their defaults (ARN Smart Vendix's results
	 * widget has the same keys and defaults). {nights}, {days}, {price} and {n}
	 * are filled in.
	 *
	 * @return array<string,string>
	 */
	public static function result_texts() {
		return array(
			'empty'          => __( 'No unit is free for all of these dates. Try other dates or contact us: we may be able to help.', 'arn-smart-site-utilities-for-elementor' ),
			'price_label'    => __( 'Total for {nights} nights: {price}', 'arn-smart-site-utilities-for-elementor' ),
			'price_day'      => __( 'Total for {days} days: {price}', 'arn-smart-site-utilities-for-elementor' ),
			'from_label'     => __( 'From {price} per night', 'arn-smart-site-utilities-for-elementor' ),
			'from_day'       => __( 'From {price} per day', 'arn-smart-site-utilities-for-elementor' ),
			'button'         => __( 'View and book', 'arn-smart-site-utilities-for-elementor' ),
			'button_request' => __( 'View and request', 'arn-smart-site-utilities-for-elementor' ),
			'few_left'       => __( 'Only {n} left', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * Prints the results list (the widget): every unit with its "from" price;
	 * with dates in the address the script shows the free ones with their total.
	 *
	 * @param array $args {
	 *     @type string $unit       night or day.
	 *     @type string $kind       Only this kind ('' : all; the address may narrow it).
	 *     @type bool   $show_image Show the page's featured image.
	 *     @type array  $texts      result_texts() keys.
	 * }
	 */
	public static function results( array $args ) {
		$args   = array_merge(
			array(
				'unit'       => 'night',
				'kind'       => '',
				'show_image' => true,
				'texts'      => array(),
			),
			$args
		);
		$unit   = 'day' === $args['unit'] ? 'day' : 'night';
		$texts  = self::texts( self::result_texts(), (array) $args['texts'] );
		$values = self::address( $unit );
		$kind   = '' !== (string) $args['kind'] ? sanitize_key( (string) $args['kind'] ) : $values['kind'];

		$units = array();
		foreach ( ARNSMESU_Bookings_Stay::units( $unit ) as $row ) {
			if ( '' === $kind || $row['kind'] === $kind ) {
				$units[ (int) $row['id'] ] = $row;
			}
		}
		if ( ! $units ) {
			self::missing( __( 'Stay results: no active unit with a public plan can be booked online yet.', 'arn-smart-site-utilities-for-elementor' ) );
			return;
		}
		$posts = array_filter( array_map( 'intval', wp_list_pluck( $units, 'post_id' ) ) );
		if ( $posts ) {
			_prime_post_caches( array_unique( $posts ), false, true );
		}
		$from  = self::from_prices( $units, $unit );
		$cards = array();
		foreach ( $units as $id => $row ) {
			$page    = ARNSMESU_Bookings_Stay_Rest::page( (int) $row['post_id'] );
			$cards[] = array(
				'title' => null === $page ? (string) $row['name'] : get_the_title( $page ),
				'url'   => null === $page ? '' : self::unit_url( get_permalink( $page ), array(), $values['adults'], $values['children'] ),
				'image' => null !== $page && $args['show_image'] ? get_the_post_thumbnail( $page, 'medium_large', array( 'loading' => 'lazy' ) ) : '',
				'from'  => isset( $from[ $id ] ) ? str_replace( '{price}', ARNSMESU_Bookings_Stay_Rest::money( $from[ $id ] ), 'day' === $unit ? $texts['from_day'] : $texts['from_label'] ) : '',
			);
		}

		self::enqueue();
		// The search the script asks for: only with both dates in the address.
		$query = array();
		if ( $values['dates'] ) {
			$query = array_merge(
				$values['dates'],
				array(
					'unit'     => $unit,
					'adults'   => $values['adults'] ? $values['adults'] : 1,
					'children' => $values['children'],
					'kind'     => $kind,
				)
			);
		}
		$arnsmesu_stay = array(
			'id'         => 'arnsmesu-stay-' . ( ++self::$count ),
			'unit'       => $unit,
			'cards'      => $cards,
			'query'      => $query,
			'show_image' => (bool) $args['show_image'],
			'texts'      => $texts,
		);
		include dirname( __DIR__, 2 ) . '/templates/bookings/stay-results.php';
	}

	/**
	 * The lowest night (or day) price of each unit: the base and weekend prices
	 * of its rules (ARNSMESU_Bookings_Rates::rules()) and a plan's own price
	 * where no rule for every day replaces it. Two queries.
	 *
	 * @param array<int,array> $units Resource rows by id.
	 * @param string           $unit  night or day.
	 * @return array<int,float> Resource id => price (units without a price are left out).
	 */
	private static function from_prices( array $units, $unit ) {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( $units ), '%d' ) );
		$links = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				"SELECT l.resource_id, s.id, s.price FROM %i l INNER JOIN %i s ON s.id = l.service_id WHERE l.resource_id IN ( {$marks} ) AND s.status = %s AND s.visibility = %s AND s.unit = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge(
					array( ARNSMESU_Bookings_Schema::table( 'resource_services' ), ARNSMESU_Bookings_Schema::table( 'services' ) ),
					array_keys( $units ),
					array( 'active', 'public', $unit )
				)
			),
			ARRAY_A
		);
		$rules = $links ? ARNSMESU_Bookings_Rates::rules( array_keys( $units ), array_unique( array_map( 'intval', wp_list_pluck( $links, 'id' ) ) ) ) : array();
		$from  = array();
		foreach ( $links as $link ) {
			$resource_id = (int) $link['resource_id'];
			$prices      = array();
			$every_day   = false;
			foreach ( $rules as $rule ) {
				if ( ( (int) $rule['resource_id'] && (int) $rule['resource_id'] !== $resource_id ) || ( (int) $rule['service_id'] && (int) $rule['service_id'] !== (int) $link['id'] ) ) {
					continue;
				}
				$every_day = $every_day || '' === (string) $rule['weekdays'];
				if ( (float) $rule['price'] > 0 ) {
					$prices[] = (float) $rule['price'];
				}
			}
			if ( ! $every_day && (float) $link['price'] > 0 ) {
				$prices[] = (float) $link['price'];
			}
			if ( $prices ) {
				$from[ $resource_id ] = isset( $from[ $resource_id ] ) ? min( $from[ $resource_id ], min( $prices ) ) : min( $prices );
			}
		}
		return $from;
	}

	/* Calendar ------------------------------------------------------------------- */

	/**
	 * The calendar's texts and their defaults.
	 *
	 * @return array<string,string>
	 */
	public static function calendar_texts() {
		return array(
			'available'  => __( 'Available', 'arn-smart-site-utilities-for-elementor' ),
			'few'        => __( 'Few left', 'arn-smart-site-utilities-for-elementor' ),
			'full'       => __( 'Sold out', 'arn-smart-site-utilities-for-elementor' ),
			'closed'     => __( 'Closed', 'arn-smart-site-utilities-for-elementor' ),
			'no_checkin' => __( 'No check-in on this date', 'arn-smart-site-utilities-for-elementor' ),
			'previous'   => __( 'Earlier months', 'arn-smart-site-utilities-for-elementor' ),
			'next'       => __( 'Later months', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * Prints a unit's availability calendar (the widget).
	 *
	 * @param array $args {
	 *     @type int    $resource Unit (0: the unit of the post shown).
	 *     @type int    $months   Months shown at once (1-ARNSMESU_Bookings_Stay_Rest::MAX_MONTHS).
	 *     @type bool   $select   Days can be chosen to fill the booking widget of the unit on the page.
	 *     @type string $heading  Heading ('' for none).
	 *     @type array  $texts    calendar_texts() keys.
	 * }
	 */
	public static function calendar( array $args ) {
		$args     = array_merge(
			array(
				'resource' => 0,
				'months'   => 2,
				'select'   => true,
				'heading'  => '',
				'texts'    => array(),
			),
			$args
		);
		$resource = self::unit( (int) $args['resource'] );
		if ( null === $resource ) {
			self::missing( __( 'Availability calendar: choose a unit in the widget, or show it on the page of a unit that can be booked online.', 'arn-smart-site-utilities-for-elementor' ) );
			return;
		}
		$plans  = self::plans( $resource );
		$values = self::address( (string) $plans[0]['unit'] );

		self::enqueue();
		$arnsmesu_stay = array(
			'id'       => 'arnsmesu-stay-' . ( ++self::$count ),
			'resource' => (int) $resource['id'],
			'service'  => (int) $plans[0]['id'],
			'unit'     => (string) $plans[0]['unit'],
			'months'   => max( 1, min( ARNSMESU_Bookings_Stay_Rest::MAX_MONTHS, (int) $args['months'] ) ),
			'adults'   => $values['adults'] ? $values['adults'] : 1,
			'children' => $values['children'],
			'select'   => (bool) $args['select'],
			'heading'  => (string) $args['heading'],
			'texts'    => self::texts( self::calendar_texts(), (array) $args['texts'] ),
		);
		include dirname( __DIR__, 2 ) . '/templates/bookings/stay-calendar.php';
	}

	/* Booking -------------------------------------------------------------------- */

	/**
	 * Prints a unit's booking form (the widget).
	 *
	 * @param array $args {
	 *     @type int    $resource Unit (0: the unit of the post shown).
	 *     @type string $heading  Heading ('' for none).
	 *     @type string $button   Text of the booking button ('' for the default).
	 *     @type string $request  Text of the button while the site takes requests (its stay mode).
	 * }
	 */
	public static function booking( array $args ) {
		$args     = array_merge(
			array(
				'resource' => 0,
				'heading'  => '',
				'button'   => '',
				'request'  => '',
			),
			$args
		);
		$resource = self::unit( (int) $args['resource'] );
		if ( null === $resource ) {
			self::missing( __( 'Stay booking: choose a unit in the widget, or show it on the page of a unit that can be booked online.', 'arn-smart-site-utilities-for-elementor' ) );
			return;
		}
		// The site's stay mode decides for every plan whether a visitor books or asks.
		$asks  = 'request' === ARNSMESU_Bookings_Stay::mode();
		$plans = array();
		foreach ( self::plans( $resource ) as $plan ) {
			$plans[] = array(
				'id'      => (int) $plan['id'],
				'name'    => (string) $plan['name'],
				'unit'    => (string) $plan['unit'],
				'request' => $asks,
			);
		}
		// One booking form books one unit (night or day): the plans of its first plan's unit.
		$unit     = $plans[0]['unit'];
		$plans    = array_values(
			array_filter(
				$plans,
				static function ( $plan ) use ( $unit ) {
					return $plan['unit'] === $unit;
				}
			)
		);
		$settings = ARNSMESU_Bookings_Stay::settings( $resource );
		$values   = self::address( $unit );

		self::enqueue();
		$arnsmesu_stay = array(
			'id'       => 'arnsmesu-stay-' . ( ++self::$count ),
			'resource' => (int) $resource['id'],
			'unit'     => $unit,
			'plans'    => $plans,
			'settings' => $settings,
			'values'   => $values,
			'adults'   => $values['adults'] ? $values['adults'] : min( 2, $settings['max_adults'] ? $settings['max_adults'] : 2 ),
			'today'    => wp_date( 'Y-m-d', null, ARNSMESU_Bookings_Calendar::zone( $resource ) ),
			'heading'  => (string) $args['heading'],
			'button'   => '' !== trim( (string) $args['button'] ) ? (string) $args['button'] : __( 'Book now', 'arn-smart-site-utilities-for-elementor' ),
			'request'  => '' !== trim( (string) $args['request'] ) ? (string) $args['request'] : __( 'Send request', 'arn-smart-site-utilities-for-elementor' ),
			'privacy'  => get_privacy_policy_url(),
			'honeypot' => ARNSMESU_Bookings_Rest::HONEYPOT,
		);
		include dirname( __DIR__, 2 ) . '/templates/bookings/stay-booking.php';
	}

	/* Helpers -------------------------------------------------------------------- */

	/**
	 * The unit of a widget: the one chosen, else the one linked to the post shown;
	 * only an active unit with a public stay plan.
	 *
	 * @param int $resource_id Chosen unit (0: the post's).
	 * @return array|null Resource row.
	 */
	public static function unit( $resource_id ) {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return null;
		}
		if ( ! $resource_id ) {
			$post_id     = (int) get_the_ID();
			$resource_id = $post_id ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE post_id = %d AND status = %s ORDER BY id ASC LIMIT 1', ARNSMESU_Bookings_Schema::table( 'resources' ), $post_id, 'active' ) ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		$resource = $resource_id ? ARNSMESU_Bookings_Catalog::resource( $resource_id ) : null;
		return null !== $resource && 'active' === $resource['status'] && self::plans( $resource ) ? $resource : null;
	}

	/**
	 * A unit's public plans whose unit (night or day) its kind allows.
	 *
	 * @param array $resource Resource row.
	 * @return array[] Service rows in their order.
	 */
	private static function plans( array $resource ) {
		return array_values(
			array_filter(
				ARNSMESU_Bookings_Stay::plans( (int) $resource['id'] ),
				static function ( $plan ) use ( $resource ) {
					return in_array( (string) $resource['kind'], ARNSMESU_Bookings_Catalog::kinds_for_unit( (string) $plan['unit'] ), true );
				}
			)
		);
	}

	/**
	 * A widget's texts: the given ones over the defaults (an emptied text takes its default).
	 *
	 * @param array<string,string> $defaults Defaults.
	 * @param array                $given    Widget settings.
	 * @return array<string,string>
	 */
	private static function texts( array $defaults, array $given ) {
		$texts = array();
		foreach ( $defaults as $key => $default ) {
			$texts[ $key ] = isset( $given[ $key ] ) && is_scalar( $given[ $key ] ) && '' !== trim( (string) $given[ $key ] ) ? (string) $given[ $key ] : $default;
		}
		return $texts;
	}

	/**
	 * Why a widget is not drawn, for an editor only (visitors see nothing).
	 *
	 * @param string $text Reason.
	 */
	private static function missing( $text ) {
		if ( current_user_can( 'edit_posts' ) ) {
			echo '<p class="arnsmesu-stay-missing">' . esc_html( $text ) . '</p>';
		}
	}
}
