<?php
/**
 * Bookings: the visitor's side of transfers (konaklama-d/PLAN.md d10 and 7.2;
 * 4.0.0-d2, Free): the "ARN Transfer Booking" Elementor widget
 * (arnsmesu-transfer-booking, ARNSMESU_Elementor_Transfer_Booking) and its assets.
 *
 * The widget asks where from and where to (a place leads only to the places a
 * route joins it to), the pickup date and time and the passengers; then the
 * route's price and whether a vehicle is free (GET arnsmesu/v1/bookings/transfers,
 * read out through an aria-live region), or, for a group larger than the price
 * covers, that the office answers with the vehicle and the price; the guest's
 * details; the booking or the request (POST arnsmesu/v1/bookings/transfers/book;
 * templates/bookings/transfer-booking.php). The return is booked as a second
 * trip. The control keys and the address arguments (arnvx_from, arnvx_to,
 * arnvx_date, arnvx_time, arnvx_people) are those of ARN Smart Vendix's
 * transfer widget, which draws the elements built here after a move.
 *
 * The stylesheet and the script (assets/css/bookings-transfer.css,
 * assets/js/bookings-transfer.js, no jQuery) load only where the widget is drawn.
 *
 * A group's transfer the office priced on accepting its request is paid by the
 * link of its confirmation e-mail (pay_link()): its management link with PAY_ARG.
 * Opened, it makes the sale service's purchase link in the guest's own request
 * (its nonce is the visitor's, which a link made by staff could not be) and goes
 * on to the checkout (pay()); a link with nothing to pay shows the management page.
 *
 * Hooked by ARNSMESU_Bookings::boot() while the module runs here; the widget
 * comes with ARNSMESU_Bookings::register_widgets().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Transfer_Front {

	/** Handle of the stylesheet and the script. */
	const HANDLE = 'arnsmesu-transfer';

	/** Address arguments (ARN Smart Vendix's names): places (keys), pickup date and time, passengers. */
	const ARG_FROM   = 'arnvx_from';
	const ARG_TO     = 'arnvx_to';
	const ARG_DATE   = 'arnvx_date';
	const ARG_TIME   = 'arnvx_time';
	const ARG_PEOPLE = 'arnvx_people';

	/** Pickup time when the address names none. */
	const DEFAULT_TIME = '10:00';

	/** Address argument of a priced transfer's payment link, beside the management link's own (not a widget's ARG_*). */
	const PAY_ARG = 'arnsmesu_trip_pay';

	/** Widget file => class (outside the class map: the widget base is loaded when they register). */
	const WIDGETS = array(
		'class-arnsmesu-elementor-transfer-booking.php' => 'ARNSMESU_Elementor_Transfer_Booking',
	);

	/** @var int Widgets drawn in this request (unique ids). */
	private static $count = 0;

	/** Hooks the routes, the assets and the payment link (before the management page, priority 5). */
	public static function init() {
		add_action( 'rest_api_init', array( 'ARNSMESU_Bookings_Transfer_Rest', 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'pay' ), 4 );
	}

	/**
	 * The payment link of a transfer the office priced on accepting its request:
	 * its management link (the same token) with PAY_ARG; '' while nothing waits
	 * for a payment online (ARNSMESU_Bookings_Transfer::payable()).
	 *
	 * @param int    $attendee_id Attendee.
	 * @param string $manage      Its management link (ARNSMESU_Bookings_Manage::new_link()).
	 * @return string
	 */
	public static function pay_link( $attendee_id, $manage ) {
		return ARNSMESU_Bookings_Transfer::payable( $attendee_id ) ? add_query_arg( self::PAY_ARG, '1', $manage ) : '';
	}

	/**
	 * Where a payment link leads: the purchase link of the place, made now for this
	 * visitor; '' when the token does not open the place or nothing waits for a payment.
	 *
	 * @param int    $attendee_id Attendee.
	 * @param string $token       Token of the link.
	 * @return string
	 */
	public static function pay_target( $attendee_id, $token ) {
		if ( null === ARNSMESU_Bookings_Manage::find( $attendee_id, $token ) || ! ARNSMESU_Bookings_Transfer::payable( $attendee_id ) ) {
			return '';
		}
		return ARNSMESU_Bookings_Payments::purchase_url( $attendee_id );
	}

	/**
	 * template_redirect (priority 4): a payment link goes on to the checkout; any
	 * other request, and a link with nothing to pay, is left to the management page.
	 *
	 * @return void
	 */
	public static function pay() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The token is the credential; the purchase link carries its own nonce.
		if ( ! isset( $_GET[ self::PAY_ARG ], $_GET[ ARNSMESU_Bookings_Manage::ARG_ID ], $_GET[ ARNSMESU_Bookings_Manage::ARG_KEY ] ) || ! is_scalar( $_GET[ ARNSMESU_Bookings_Manage::ARG_ID ] ) || ! is_string( $_GET[ ARNSMESU_Bookings_Manage::ARG_KEY ] ) ) {
			return;
		}
		$target = self::pay_target( absint( $_GET[ ARNSMESU_Bookings_Manage::ARG_ID ] ), sanitize_text_field( wp_unslash( $_GET[ ARNSMESU_Bookings_Manage::ARG_KEY ] ) ) );
		// phpcs:enable
		if ( '' === $target ) {
			return;
		}
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		foreach ( ARNSMESU_Bookings_Manage::headers() as $name => $value ) {
			header( $name . ': ' . $value );
		}
		wp_safe_redirect( $target );
		exit;
	}

	/** Registers the stylesheet and the script (loaded only where the widget is drawn). */
	public static function register_assets() {
		$route = static function ( $path ) {
			return ARNSMESU_Forms::language_url( rest_url( ARNSMESU_Bookings_Rest::REST_NAMESPACE . $path ) );
		};
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/bookings-transfer.css', array(), ARNSMESU_VERSION );
		wp_register_script( self::HANDLE, ARNSMESU_URL . 'assets/js/bookings-transfer.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuTransfer',
			array(
				'options' => $route( ARNSMESU_Bookings_Transfer_Rest::ROUTE_LIST ),
				'book'    => $route( ARNSMESU_Bookings_Transfer_Rest::ROUTE_BOOK ),
				// Only a signed-in visitor's page carries a nonce; guests' pages may be cached.
				'nonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'texts'   => array(
					'choose'   => __( 'Choose where from and where to, the date and the time to see the price.', 'arn-smart-site-utilities-for-elementor' ),
					'loading'  => __( 'Looking for a free vehicle…', 'arn-smart-site-utilities-for-elementor' ),
					'failed'   => __( 'Something went wrong. Please check your connection and try again.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: total price. */
					'total'    => __( 'Total: %s', 'arn-smart-site-utilities-for-elementor' ),
					'group'    => __( 'For a group this size we answer your request with the vehicle and the price.', 'arn-smart-site-utilities-for-elementor' ),
					'sending'  => __( 'Booking…', 'arn-smart-site-utilities-for-elementor' ),
					'required' => __( 'This field is required.', 'arn-smart-site-utilities-for-elementor' ),
					'email'    => __( 'Enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ),
					'consent'  => __( 'Please accept the privacy notice to book.', 'arn-smart-site-utilities-for-elementor' ),
					'date'     => __( 'Please choose the date and the time.', 'arn-smart-site-utilities-for-elementor' ),
					'noRoute'  => __( 'Please choose a trip that can be booked.', 'arn-smart-site-utilities-for-elementor' ),
					'invalid'  => __( 'Please check the marked fields.', 'arn-smart-site-utilities-for-elementor' ),
					'pay'      => __( 'Continue to payment', 'arn-smart-site-utilities-for-elementor' ),
					'manage'   => __( 'See or cancel your booking', 'arn-smart-site-utilities-for-elementor' ),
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

	/**
	 * The transfer widget (ARNSMESU_Bookings::register_widgets(), once Elementor's widget base is loaded).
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
	 * The places, the pickup date and time and the passengers of the page address.
	 *
	 * @return array from, to (place keys or ''), date (Y-m-d or ''), time (H:i), people (0: none named).
	 */
	public static function address() {
		$read = static function ( $name ) {
			// Only fills the widget; nothing is changed, so no nonce.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) ) : '';
		};
		$date = $read( self::ARG_DATE );
		$day  = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		$time = ARNSMESU_Bookings_Stay::clock( $read( self::ARG_TIME ) );
		$size = $read( self::ARG_PEOPLE );
		return array(
			'from'   => preg_match( '/^[lt][0-9a-f]{1,20}$/', $read( self::ARG_FROM ) ) ? $read( self::ARG_FROM ) : '',
			'to'     => preg_match( '/^[lt][0-9a-f]{1,20}$/', $read( self::ARG_TO ) ) ? $read( self::ARG_TO ) : '',
			'date'   => $day && $day->format( 'Y-m-d' ) === $date ? $date : '',
			'time'   => '' === $time ? self::DEFAULT_TIME : $time,
			'people' => ctype_digit( $size ) ? max( 1, min( ARNSMESU_Bookings_Transfer::MAX_PEOPLE, (int) $size ) ) : 0,
		);
	}

	/**
	 * Prints the transfer booking form (the widget); the template escapes every value.
	 *
	 * @param array $args {
	 *     @type string $heading Heading ('' for none).
	 *     @type string $button  Text of the booking button ('' for the default).
	 *     @type string $request Text of the button of a request ('' for the default).
	 * }
	 */
	public static function booking( array $args ) {
		$args   = array_merge(
			array(
				'heading' => '',
				'button'  => '',
				'request' => '',
			),
			$args
		);
		$routes = ARNSMESU_Bookings_Schema::ready() ? ARNSMESU_Bookings_Transfer::bookable() : array();
		if ( ! $routes ) {
			if ( current_user_can( 'edit_posts' ) ) {
				echo '<p class="arnsmesu-transfer-missing">' . esc_html__( 'Transfer booking: no active route with a vehicle and a public trip service can be booked online yet.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			}
			return;
		}
		$known  = ARNSMESU_Bookings_Routes::places( wp_list_pluck( $routes, 'route' ) );
		$values = self::address();

		self::enqueue();
		$arnsmesu_transfer = array(
			'id'       => 'arnsmesu-transfer-' . ( ++self::$count ),
			'places'   => $known['places'],
			'links'    => $known['links'],
			'values'   => $values,
			'people'   => $values['people'] ? $values['people'] : 1,
			'today'    => wp_date( 'Y-m-d', null, ARNSMESU_Bookings_Calendar::zone( $routes[0]['resource'] ) ),
			'heading'  => (string) $args['heading'],
			'button'   => '' !== trim( (string) $args['button'] ) ? (string) $args['button'] : __( 'Book transfer', 'arn-smart-site-utilities-for-elementor' ),
			'request'  => '' !== trim( (string) $args['request'] ) ? (string) $args['request'] : __( 'Send request', 'arn-smart-site-utilities-for-elementor' ),
			'mode'     => ARNSMESU_Bookings_Stay::mode(),
			'privacy'  => get_privacy_policy_url(),
			'honeypot' => ARNSMESU_Bookings_Rest::HONEYPOT,
		);
		include dirname( __DIR__, 2 ) . '/templates/bookings/transfer-booking.php';
	}
}
