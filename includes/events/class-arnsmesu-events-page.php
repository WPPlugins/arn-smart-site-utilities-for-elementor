<?php
/**
 * Events: the buyer's ticket page (bilet-e/ONERI.md K11; the management link of the
 * bookings module, randevu-c H2-7).
 *
 * Every order has a secret page token; only its SHA-256 hash is stored (token_hash). A
 * link is home_url( '/?arnvx_tk=<order>&arnvx_tk_key=<token>' ); every ticket e-mail sent
 * by the site makes a fresh token (the previous link stops working), a resend asked on the
 * page keeps the token of the page. The token stays out of the page's address: the first
 * visit of a link moves it into a short-lived cookie (path /, HttpOnly, SameSite=Lax) and
 * opens the page again at its address without the token.
 *
 * The page is a document of its own (no theme around it; printable): every valid ticket
 * with the event, date, venue, type, holder, the QR code as SVG and the typed code,
 * "Add to calendar", "Print" and "Send the e-mail again" (POST with its own nonce and the
 * token, ARNSMESU_Events_Emails::resend_to_buyer()). It is never cached or indexed and
 * sends no referrer. An order that is not paid yet, ran out or could not get its places
 * shows that instead of tickets.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Page {

	/** Query argument of the order. */
	const ARG_ORDER = 'arnvx_tk';

	/** Query argument of the token (first visit only). */
	const ARG_KEY = 'arnvx_tk_key';

	/** Cookie that keeps a link's token after its first visit ("<order>:<token>"). */
	const COOKIE = 'arnvx_tk_page';

	/** Seconds the cookie keeps the token. */
	const COOKIE_SECONDS = 3600;

	/** Nonce action of the resend button (the order id follows). */
	const NONCE = 'arnsmesu_tk_resend_';

	/**
	 * Hooks the page (front end; also while the module is off, so a link in an e-mail keeps
	 * working).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
	}

	/**
	 * Makes a fresh token for an order and returns its page link (the previous link stops working).
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	public static function new_link( $order_id ) {
		global $wpdb;
		$token = wp_generate_password( 32, false );
		$wpdb->update( ARNSMESU_Events_Schema::table( 'orders' ), array( 'token_hash' => hash( 'sha256', $token ) ), array( 'id' => (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		ARNSMESU_Events_Orders::forget( $order_id );
		return self::url( $order_id, $token );
	}

	/**
	 * The page link of an order and token.
	 *
	 * @param int    $order_id Order.
	 * @param string $token    Raw token.
	 * @return string
	 */
	public static function url( $order_id, $token ) {
		return add_query_arg(
			array(
				self::ARG_ORDER => (int) $order_id,
				self::ARG_KEY   => rawurlencode( (string) $token ),
			),
			home_url( '/' )
		);
	}

	/**
	 * The order a token opens.
	 *
	 * @param int    $order_id Order.
	 * @param string $token    Raw token.
	 * @return array|null
	 */
	public static function find( $order_id, $token ) {
		if ( ! is_string( $token ) || 1 !== preg_match( '/^[A-Za-z0-9]{32}$/D', $token ) ) {
			return null;
		}
		$row = ARNSMESU_Events_Orders::get( $order_id, true );
		if ( ! $row || '' === (string) $row['token_hash'] || ! hash_equals( (string) $row['token_hash'], hash( 'sha256', $token ) ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * template_redirect: the ticket page for /?arnvx_tk=<order>.
	 *
	 * @return void
	 */
	public static function maybe_render() {
		// The token is the authority of the page; the resend POST checks its own nonce below.
		if ( ! isset( $_GET[ self::ARG_ORDER ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$order_id = absint( wp_unslash( $_GET[ self::ARG_ORDER ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// No page cache keeps the page, nor the first visit's redirect, which leaves the link's cookie.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( isset( $_GET[ self::ARG_KEY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token = sanitize_text_field( wp_unslash( $_GET[ self::ARG_KEY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( null !== self::find( $order_id, $token ) ) {
				self::keep_token( $order_id, $token );
			}
			wp_safe_redirect( add_query_arg( self::ARG_ORDER, $order_id, home_url( '/' ) ) );
			exit;
		}
		$token = self::cookie_token( $order_id );
		$row   = self::find( $order_id, $token );

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );

		$notice = null;
		if ( $row && 'POST' === strtoupper( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			$nonce = isset( $_POST['arnsmesu_tk_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['arnsmesu_tk_nonce'] ) ) : '';
			if ( wp_verify_nonce( $nonce, self::NONCE . $order_id ) ) {
				$sent   = ARNSMESU_Events_Emails::resend_to_buyer( $order_id, $token );
				$notice = is_wp_error( $sent ) ? array( 'error', $sent->get_error_message() ) : array( 'ok', __( 'The e-mail with your tickets is on its way.', 'arn-smart-site-utilities-for-elementor' ) );
			} else {
				$notice = array( 'error', __( 'The page was open too long. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
			}
		}
		if ( ! $row ) {
			status_header( 404 );
		}
		self::render( $row, $notice );
		exit;
	}

	/**
	 * Prints the page.
	 *
	 * @param array|null $row    Order, null when the link does not open one.
	 * @param array|null $notice array( 'ok'|'error', text ) after a resend.
	 * @return void
	 */
	private static function render( $row, $notice ) {
		$data = array(
			'row'     => $row,
			'notice'  => $notice,
			'date'    => null,
			'post_id' => 0,
			'tickets' => array(),
		);
		if ( $row ) {
			$data['date']    = ARNSMESU_Events_Occurrences::get( (int) $row['occurrence_id'] );
			$data['post_id'] = ARNSMESU_Multilingual::object_id( (int) $row['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE );
			$data['tickets'] = in_array( $row['status'], ARNSMESU_Events_Orders::ISSUED, true ) ? ARNSMESU_Events_Tickets::for_order( (int) $row['id'] ) : array();
		}
		// The page is a document of its own: its template prints the registered stylesheet.
		ARNSMESU_Events_Front::register_assets();
		ARNSMESU_Events_Front::template( 'ticket-page.php', $data );
	}

	/**
	 * Moves a link's token into the cookie.
	 *
	 * @param int    $order_id Order.
	 * @param string $token    Raw token.
	 * @return void
	 */
	private static function keep_token( $order_id, $token ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			(int) $order_id . ':' . $token,
			array(
				'expires'  => time() + self::COOKIE_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * The token of the cookie when it belongs to the order.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	private static function cookie_token( $order_id ) {
		$value = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		$parts = explode( ':', $value, 2 );
		return 2 === count( $parts ) && (int) $parts[0] === (int) $order_id ? $parts[1] : '';
	}
}
