<?php
/**
 * Bookings: the visitor's management link (no account needed).
 *
 * Each place has a secret token; only its SHA-256 hash is stored. A link is
 * home_url( '/?arnvx_bk=<attendee>&arnvx_key=<token>' ) — the same arguments as
 * ARN Smart Vendix, so the links in sent e-mails keep working after a move.
 * Every e-mail makes a fresh token (the previous link stops working). The page
 * shows the place and, while the service's cancellation limit allows it, a
 * cancel button (POST, nonce and token). With private messages on, the page does
 * not name the service either. The page is never cached or indexed.
 *
 * The token stays out of the page's address: the first visit of a link moves it
 * into a cookie of this site (HttpOnly, SameSite Lax, one per place, an hour;
 * the same name as ARN Smart Vendix's) and opens the page again at its address
 * without the token, so the address bar, the history and the scripts of the
 * theme (an analytics tool reading the address) never hold it; the form posts
 * to that address too. The page sends no referrer. A browser without cookies
 * sees the "link not valid" page.
 *
 * A stay or a rental (4.0.0-d) shows its check-in and check-out (a rental:
 * pickup and return), nights or days, guests and total instead of a time
 * (ARNSMESU_Bookings_Stay::summary()); a stay request that waits for staff can
 * be withdrawn there. The texts of a stay, a rental, a transfer and a tour say
 * "booking" (ARNSMESU_Bookings_Emails::booking()). A booking held for its
 * payment reads "Awaiting payment" while the hold lasts, then "no longer held";
 * while it may be paid (payable()) the page has a "Pay now" link made in the
 * guest's own visit (the payment link's nonce is the visitor's).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Manage {

	const ARG_ID  = 'arnvx_bk';
	const ARG_KEY = 'arnvx_key';
	const ACTION  = 'arnsmesu_bk_cancel';

	/** Cookie that keeps a link's token after its first visit (the attendee id follows). */
	const COOKIE = 'arnvx_bk_key_';

	/** Seconds the cookie keeps the token (an hour). */
	const COOKIE_SECONDS = 3600;

	/** @var bool Leave the service name out of the page (private messages). */
	private static $private = false;

	/**
	 * Hooks the page.
	 *
	 * @param array $settings Module settings (ARNSMESU_Bookings::settings()).
	 */
	public static function init( array $settings = array() ) {
		self::$private = ! empty( $settings['private_messages'] );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 5 );
	}

	/**
	 * A fresh management link for a place (the previous one stops working).
	 *
	 * @param int $attendee_id Attendee.
	 * @return string
	 */
	public static function new_link( $attendee_id ) {
		global $wpdb;
		$token = wp_generate_password( 32, false );
		$wpdb->update( ARNSMESU_Bookings_Schema::table( 'attendees' ), array( 'token_hash' => hash( 'sha256', $token ) ), array( 'id' => (int) $attendee_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return self::url( $attendee_id, $token );
	}

	/**
	 * Management link of a place and token.
	 *
	 * @param int    $attendee_id Attendee.
	 * @param string $token       Raw token.
	 * @return string
	 */
	public static function url( $attendee_id, $token ) {
		return add_query_arg(
			array(
				self::ARG_ID  => (int) $attendee_id,
				self::ARG_KEY => rawurlencode( (string) $token ),
			),
			home_url( '/' )
		);
	}

	/**
	 * The place a link opens, or null when the token does not match.
	 *
	 * @param int    $attendee_id Attendee.
	 * @param string $token       Raw token.
	 * @return array|null
	 */
	public static function find( $attendee_id, $token ) {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() || ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
			return null;
		}
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				'SELECT a.id, a.booking_id, a.status, a.seats, a.pay_state, a.token_hash, b.service_id, b.status AS booking_status, b.request, b.hold_until_utc, b.start_utc, b.start_local, b.timezone, s.name AS service, s.cancel_until
				FROM %i a INNER JOIN %i b ON b.id = a.booking_id LEFT JOIN %i s ON s.id = b.service_id WHERE a.id = %d',
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				ARNSMESU_Bookings_Schema::table( 'services' ),
				(int) $attendee_id
			),
			ARRAY_A
		);
		if ( ! $row || '' === $row['token_hash'] || ! hash_equals( $row['token_hash'], hash( 'sha256', $token ) ) ) {
			return null;
		}
		unset( $row['token_hash'] );
		return $row;
	}

	/**
	 * Whether the visitor may still cancel a place online.
	 *
	 * @param array    $row Place from find().
	 * @param int|null $now Current UTC timestamp (tests).
	 * @return true|WP_Error
	 */
	public static function can_cancel( array $row, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( 'booked' !== $row['status'] || ! in_array( $row['booking_status'], array( 'pending', 'confirmed' ), true ) ) {
			return new WP_Error( 'bookings_cancel_state', __( 'This appointment is no longer active.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( strtotime( $row['start_utc'] . ' UTC' ) - (int) $row['cancel_until'] * MINUTE_IN_SECONDS <= $now ) {
			return new WP_Error( 'bookings_cancel_late', __( 'This appointment can no longer be cancelled online. Please contact us.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * What a place's status reads as for the visitor. A booking held for its payment
	 * (pending, not a request, with a hold time) awaits its payment while the hold lasts;
	 * once it has passed, the place is no longer held (busy() frees it at once; this
	 * plugin has no job that cancels it).
	 *
	 * @param array $row Place from find() (status, booking_status, request, hold_until_utc, pay_state).
	 * @return string
	 */
	public static function state_label( array $row ) {
		if ( 'booked' !== $row['status'] ) {
			return __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( 'pending' === $row['booking_status'] && ! empty( $row['request'] ) ) {
			return __( 'Requested: waiting for the office to confirm', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( 'pending' === $row['booking_status'] && ! empty( $row['hold_until_utc'] ) && in_array( $row['pay_state'], array( 'none', 'pending' ), true ) ) {
			return self::held( $row['hold_until_utc'] ) ? __( 'Awaiting payment', 'arn-smart-site-utilities-for-elementor' ) : __( 'Not paid in time: no longer held', 'arn-smart-site-utilities-for-elementor' );
		}
		return __( 'Booked', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Whether a pending booking's hold still lasts.
	 *
	 * @param string|null $hold_until_utc The booking's hold_until_utc (null for none).
	 * @return bool
	 */
	private static function held( $hold_until_utc ) {
		return ! empty( $hold_until_utc ) && strtotime( $hold_until_utc . ' UTC' ) > time();
	}

	/**
	 * Whether a place can be paid online now from its page (4.0.0-d): a stay, rental or
	 * transfer held for its payment (pending, not a request) while the hold lasts, with a
	 * price not paid yet, that has not started, while the sale service is active, as its
	 * checkout allows (ARNSMESU_Bookings_Payments::can_buy()); or a transfer the office
	 * priced on accepting its request (ARNSMESU_Bookings_Transfer::payable()).
	 *
	 * @param int $attendee_id Place.
	 * @return bool
	 */
	public static function payable( $attendee_id ) {
		global $wpdb;
		if ( ARNSMESU_Bookings_Transfer::payable( $attendee_id ) ) {
			return true;
		}
		if ( ! ARNSMESU_Bookings_Payments::active() ) {
			return false;
		}
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; payment rules must not read a cache.
			$wpdb->prepare(
				'SELECT a.status, a.price, a.pay_state, b.status AS booking_status, b.request, b.hold_until_utc, b.start_utc, s.unit
				FROM %i a INNER JOIN %i b ON b.id = a.booking_id LEFT JOIN %i s ON s.id = b.service_id WHERE a.id = %d',
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				ARNSMESU_Bookings_Schema::table( 'services' ),
				(int) $attendee_id
			),
			ARRAY_A
		);
		if ( ! $row || 'slot' === (string) $row['unit'] || 'booked' !== $row['status'] || 'none' !== $row['pay_state'] || (float) $row['price'] <= 0 || strtotime( $row['start_utc'] . ' UTC' ) <= time() ) {
			return false;
		}
		return 'pending' === $row['booking_status'] && ! (int) $row['request'] && self::held( $row['hold_until_utc'] );
	}

	/**
	 * Text of the button that cancels a place or withdraws a stay request.
	 *
	 * @param array $row     Place from find() (booking_status, request).
	 * @param bool  $booking The place is a booking (ARNSMESU_Bookings_Emails::booking()), not an appointment.
	 * @return string
	 */
	public static function cancel_label( array $row, $booking = false ) {
		if ( 'pending' === $row['booking_status'] && ! empty( $row['request'] ) ) {
			return __( 'Withdraw the request', 'arn-smart-site-utilities-for-elementor' );
		}
		return $booking ? __( 'Cancel this booking', 'arn-smart-site-utilities-for-elementor' ) : __( 'Cancel this appointment', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Reads a request to the page and cancels when asked (the testable part of route()).
	 *
	 * @param array  $get    Query values.
	 * @param array  $post   Form values.
	 * @param string $method Request method.
	 * @return array row (place or null), notice (cancelled, late, inactive, invalid or empty),
	 *               stay (ARNSMESU_Bookings_Stay::summary(), null for an appointment), booking (whether
	 *               the page speaks of a booking: a stay, a rental, a transfer or a tour,
	 *               ARNSMESU_Bookings_Emails::booking()).
	 */
	public static function handle( array $get, array $post, $method ) {
		$id    = isset( $get[ self::ARG_ID ] ) ? absint( $get[ self::ARG_ID ] ) : 0;
		$token = isset( $get[ self::ARG_KEY ] ) ? sanitize_text_field( wp_unslash( $get[ self::ARG_KEY ] ) ) : '';
		$row   = self::find( $id, $token );
		if ( null === $row ) {
			return array(
				'row'     => null,
				'notice'  => 'invalid',
				'stay'    => null,
				'booking' => false,
			);
		}

		$notice = '';
		$nonce  = isset( $post['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $post['_wpnonce'] ) ) : '';
		if ( 'POST' === $method && wp_verify_nonce( $nonce, self::ACTION . '_' . $id ) ) {
			$allowed = self::can_cancel( $row );
			if ( true === $allowed ) {
				ARNSMESU_Bookings_Engine::cancel_attendee( $id, array( 'source' => 'front' ) );
				$notice = 'cancelled';
				$row    = self::find( $id, $token );
			} else {
				$notice = 'bookings_cancel_late' === $allowed->get_error_code() ? 'late' : 'inactive';
			}
		}
		$stay = ARNSMESU_Bookings_Stay::summary( $id );
		if ( self::$private ) {
			$row['service'] = '';
			if ( null !== $stay ) {
				$stay['service']  = '';
				$stay['resource'] = '';
			}
		}

		return array(
			'row'     => $row,
			'notice'  => $notice,
			'stay'    => $stay,
			'booking' => null !== $stay || ARNSMESU_Bookings_Emails::booking( $row ),
		);
	}

	/**
	 * The page's address without a token (the cookie carries it).
	 *
	 * @param int $attendee_id Attendee.
	 * @return string
	 */
	public static function page_url( $attendee_id ) {
		return add_query_arg( self::ARG_ID, (int) $attendee_id, home_url( '/' ) );
	}

	/**
	 * Headers of the page and of its first-visit redirect, besides nocache_headers().
	 *
	 * @return array<string,string> Name => value.
	 */
	public static function headers() {
		return array( 'Referrer-Policy' => 'no-referrer' );
	}

	/**
	 * Whether a request is the first visit of a link (a GET whose address carries
	 * a token that opens the place): the token then moves into the cookie.
	 *
	 * @param int    $attendee_id Attendee.
	 * @param string $token       Token of the address ('' for none).
	 * @param string $method      Request method.
	 * @return bool
	 */
	public static function moves_token( $attendee_id, $token, $method ) {
		return 'GET' === $method && '' !== $token && null !== self::find( $attendee_id, $token );
	}

	/** Shows the page for a management link inside the theme (the token's way: see the file comment). */
	public static function route() {
		if ( ! isset( $_GET[ self::ARG_ID ] ) || ! is_scalar( $_GET[ self::ARG_ID ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The token is the credential; the form below has its nonce.
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$id     = absint( $_GET[ self::ARG_ID ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		$link   = isset( $_GET[ self::ARG_KEY ] ) && is_string( $_GET[ self::ARG_KEY ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ARG_KEY ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- As above.
		$kept   = isset( $_COOKIE[ self::COOKIE . $id ] ) && is_string( $_COOKIE[ self::COOKIE . $id ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE . $id ] ) ) : '';

		nocache_headers();
		// Also the first visit's redirect, which leaves the link's cookie, is never kept by a page cache.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		foreach ( self::headers() as $name => $value ) {
			header( $name . ': ' . $value );
		}
		if ( self::moves_token( $id, $link, $method ) ) {
			setcookie(
				self::COOKIE . $id,
				$link,
				array(
					'expires'  => time() + self::COOKIE_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			wp_safe_redirect( self::page_url( $id ) );
			exit;
		}
		$state = self::handle( array( self::ARG_ID => $id, self::ARG_KEY => '' !== $link ? $link : $kept ), $_POST, $method ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle() checks the nonce before it changes anything.

		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		status_header( null === $state['row'] ? 404 : 200 );

		$arnsmesu_booking = array(
			'row'     => $state['row'],
			'notice'  => $state['notice'],
			'action'  => null === $state['row'] ? '' : self::page_url( (int) $state['row']['id'] ),
			'nonce'   => null === $state['row'] ? '' : wp_create_nonce( self::ACTION . '_' . (int) $state['row']['id'] ),
			'cancel'  => null !== $state['row'] && true === self::can_cancel( $state['row'] ),
			'stay'    => $state['stay'],
			'booking' => $state['booking'],
			// Made in this visit, so the payment link's nonce is the guest's own.
			'pay_url' => null !== $state['row'] && self::payable( (int) $state['row']['id'] ) ? ARNSMESU_Bookings_Payments::purchase_url( (int) $state['row']['id'] ) : '',
		);
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_style' ), 20 );
		get_header();
		include dirname( __DIR__, 2 ) . '/templates/bookings/manage.php';
		get_footer();
		exit;
	}

	/** wp_enqueue_scripts (late, only on the page): the booking form's styles; the page needs no script. */
	public static function enqueue_style() {
		wp_enqueue_style( ARNSMESU_Bookings_Front::HANDLE );
	}
}
