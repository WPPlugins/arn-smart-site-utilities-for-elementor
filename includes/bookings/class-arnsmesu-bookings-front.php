<?php
/**
 * Bookings: the visitor's booking form (shortcode [arnsmesu_booking] and the
 * "ARN Appointment Booking" Elementor widget, ARNSMESU_Elementor_Booking).
 *
 * Both draw templates/bookings/booking-form.php: the service, then the date, the
 * time and the visitor's details, then the confirmation. The services are
 * written into the page, so the form shows without a request;
 * assets/js/bookings-front.js reads the free times and books through
 * ARNSMESU_Bookings_Rest.
 *
 * The stylesheet and the script load only where a form is drawn: the shortcode
 * enqueues them when it renders (in the head when the page's content holds the
 * shortcode), the widget names them as its dependencies. Signed-in visitors'
 * pages get the REST nonce, so the booking is made as their account; nothing
 * personal is written into the page.
 *
 * Hooked by ARNSMESU_Bookings::boot() while the module is on.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Front {

	const HANDLE    = 'arnsmesu-booking';
	const SHORTCODE = 'arnsmesu_booking';

	/**
	 * Address arguments a link to the booking page may carry (the class
	 * timetable's "Book this class"; assets/js/bookings-front.js reads both).
	 * Prefixed, so a post type or taxonomy named "service" never takes the
	 * request over (WordPress would answer 404); ARN Smart Vendix reads the same
	 * names, so the links keep working after a move to it.
	 */
	const ARG_SERVICE = 'arnvx_service';
	const ARG_START   = 'arnvx_start';

	/** @var int Forms drawn in this request (unique ids). */
	private static $count = 0;

	/** Hooks the shortcode and the assets. */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_for_content' ), 20 );
	}

	/** Registers the stylesheet and the script (loaded only where a form is drawn). */
	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/bookings-front.css', array(), ARNSMESU_VERSION );
		wp_register_script( self::HANDLE, ARNSMESU_URL . 'assets/js/bookings-front.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuBooking',
			array(
				'slots' => ARNSMESU_Forms::language_url( rest_url( ARNSMESU_Bookings_Rest::REST_NAMESPACE . ARNSMESU_Bookings_Rest::ROUTE_SLOTS ) ),
				'book'  => ARNSMESU_Forms::language_url( rest_url( ARNSMESU_Bookings_Rest::REST_NAMESPACE . ARNSMESU_Bookings_Rest::ROUTE_BOOK ) ),
				// Only a signed-in visitor's page carries a nonce; guests' pages may be cached.
				'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'texts' => array(
					'loading'  => __( 'Looking for free times…', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %d: number of free times. */
					'found'    => __( '%d free times. Choose a day.', 'arn-smart-site-utilities-for-elementor' ),
					'none'     => __( 'No free times on these dates.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: 1: number of free times, 2: day. */
					'day'      => __( '%1$d free times on %2$s.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: the first day with a free time. */
					'first'    => __( 'Go to the first free day: %s', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: the last day the search for a free day looked at. */
					'further'  => __( 'No free day up to %s. Look further', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: the last day that can be booked. */
					'noneLast' => __( 'No free times on these dates or on any later day up to %s, the last day that can be booked.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: 1: a day of the month calendar (weekday, day, month and year), 2: number of free times on it. */
					'monthDay' => __( '%1$s, %2$d free times', 'arn-smart-site-utilities-for-elementor' ),
					// The names of the parts of the day the times are grouped by.
					'parts'    => array(
						'morning'   => __( 'Morning', 'arn-smart-site-utilities-for-elementor' ),
						'afternoon' => __( 'Afternoon', 'arn-smart-site-utilities-for-elementor' ),
						'evening'   => __( 'Evening', 'arn-smart-site-utilities-for-elementor' ),
					),
					/* translators: %d: number of places left in a group session. */
					'seats'    => __( '%d places left', 'arn-smart-site-utilities-for-elementor' ),
					'sending'  => __( 'Booking…', 'arn-smart-site-utilities-for-elementor' ),
					'failed'   => __( 'Something went wrong. Please check your connection and try again.', 'arn-smart-site-utilities-for-elementor' ),
					'required' => __( 'This field is required.', 'arn-smart-site-utilities-for-elementor' ),
					'email'    => __( 'Enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ),
					'consent'  => __( 'Please accept the privacy notice to book.', 'arn-smart-site-utilities-for-elementor' ),
					'time'     => __( 'Please choose a time.', 'arn-smart-site-utilities-for-elementor' ),
					'invalid'  => __( 'Please check the marked fields.', 'arn-smart-site-utilities-for-elementor' ),
					'pay'      => __( 'Continue to payment', 'arn-smart-site-utilities-for-elementor' ),
					'manage'   => __( 'See or cancel your appointment', 'arn-smart-site-utilities-for-elementor' ),
					// The same link of a tour's booking.
					'tourLink' => __( 'See or cancel your booking', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
	}

	/** wp_enqueue_scripts (late): a page whose content holds the shortcode gets the assets in the head. */
	public static function enqueue_for_content() {
		$post = get_post();
		if ( is_singular() && $post && has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) {
			self::enqueue();
		}
	}

	/** Enqueues the form's assets (registered first when the request has not registered them yet). */
	public static function enqueue() {
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * [arnsmesu_booking service="" view=""]: a service id (empty: the visitor chooses) and how
	 * the dates show ("month": a month calendar; anything else: the days, two weeks at a time).
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'service' => '',
				'view'    => '',
			),
			$atts,
			self::SHORTCODE
		);
		return self::render(
			array(
				'service' => absint( $atts['service'] ),
				'view'    => (string) $atts['view'],
			)
		);
	}

	/**
	 * The booking form as HTML (the shortcode); output() prints it.
	 *
	 * @param array $args See output().
	 * @return string
	 */
	public static function render( array $args ) {
		ob_start();
		self::output( $args );
		return (string) ob_get_clean();
	}

	/**
	 * Prints the booking form (the Elementor widget); the template escapes every value.
	 *
	 * @param array $args {
	 *     @type int    $service Service id (0: the visitor chooses).
	 *     @type bool   $address Take the service from the page address (ARG_SERVICE: an id)
	 *                           where the form leaves it open. With ARG_START (a UTC start, the
	 *                           class timetable's link) the script then chooses that time among
	 *                           the free times of the service.
	 *     @type string $heading Heading ('' for none). The widget's default, "Book an appointment",
	 *                           is "Book a tour" for a tour.
	 *     @type string $button  Text of the booking button ('' for the default: "Book appointment",
	 *                           "Book" for a tour).
	 *     @type string $view    How the dates show: "month" for a month calendar (one request of free
	 *                           times per month); anything else for the days with free times, two
	 *                           weeks at a time (the default).
	 * }
	 * @return void
	 */
	public static function output( array $args ) {
		$args = array_merge(
			array(
				'service' => 0,
				'address' => false,
				'heading' => '',
				'button'  => '',
				'view'    => 'days',
			),
			$args
		);
		if ( $args['address'] && ! (int) $args['service'] ) {
			$service = self::address_id( self::ARG_SERVICE );
			// A service that cannot be booked online is ignored.
			if ( $service && ARNSMESU_Bookings_Availability::service( $service ) ) {
				$args['service'] = $service;
			}
		}

		$services = ARNSMESU_Bookings_Rest::catalog( (int) $args['service'] );
		if ( ! $services ) {
			// Visitors see nothing; an editor sees why the form is missing.
			if ( current_user_can( 'edit_posts' ) ) {
				echo '<p class="arnsmesu-booking-missing">' . esc_html__( 'Appointment booking: no active public service of the calendar can be booked online yet.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			}
			return;
		}

		self::enqueue();
		++self::$count;

		// A tour and its departures are a "booking" (catalog()'s kind): a form of tours only says so, a list of both kinds carries both texts.
		$kinds   = array_values( array_unique( wp_list_pluck( $services, 'kind' ) ) );
		$wording = 1 === count( $kinds ) ? $kinds[0] : 'mixed';
		$custom  = '' !== trim( (string) $args['button'] );
		// The widget's default heading follows the service as the button does; a heading of the page's own stays.
		$heading = (string) $args['heading'];

		$arnsmesu_booking = array(
			'id'           => 'arnsmesu-booking-' . self::$count,
			'services'     => $services,
			'fixed'        => (int) $args['service'] ? $services[0] : null,
			'heading'      => $heading,
			'tour_heading' => __( 'Book an appointment', 'arn-smart-site-utilities-for-elementor' ) === $heading ? __( 'Book a tour', 'arn-smart-site-utilities-for-elementor' ) : $heading,
			'wording'      => $wording,
			'button'       => $custom ? (string) $args['button'] : ( 'tour' === $wording ? __( 'Book', 'arn-smart-site-utilities-for-elementor' ) : __( 'Book appointment', 'arn-smart-site-utilities-for-elementor' ) ),
			// The default button of a tour chosen in a list of both kinds ('' for none).
			'tour_label'   => ! $custom && 'mixed' === $wording ? __( 'Book', 'arn-smart-site-utilities-for-elementor' ) : '',
			'privacy'      => get_privacy_policy_url(),
			'honeypot'     => ARNSMESU_Bookings_Rest::HONEYPOT,
			'view'         => 'month' === $args['view'] ? 'month' : 'days',
			// The month calendar's weekday names from the site's first day of the week (none for the list of days).
			'weekdays'     => 'month' === $args['view'] ? self::weekdays() : array(),
		);

		include dirname( __DIR__, 2 ) . '/templates/bookings/booking-form.php';
	}

	/**
	 * The weekdays of the month calendar's columns, from the site's first day of the week.
	 *
	 * @return array[] Seven of { day: 0 Sunday … 6 Saturday, short, long }.
	 */
	private static function weekdays() {
		global $wp_locale;
		$first = (int) get_option( 'start_of_week', 1 );
		$days  = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$name   = $wp_locale->get_weekday( ( $first + $i ) % 7 );
			$days[] = array(
				'day'   => ( $first + $i ) % 7,
				'short' => $wp_locale->get_weekday_abbrev( $name ),
				'long'  => $name,
			);
		}
		return $days;
	}

	/**
	 * An id of the page address.
	 *
	 * @param string $name Query argument.
	 * @return int 0 when it is missing or not a number.
	 */
	private static function address_id( $name ) {
		// Only chooses what the form shows first; nothing is changed, so no nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$value = isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) ) : '';
		return ctype_digit( $value ) ? absint( $value ) : 0;
	}
}
