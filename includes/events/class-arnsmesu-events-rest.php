<?php
/**
 * Events: the REST routes of the ticket box and the ticket page (arnsmesu/v1; bilet-e/ONERI.md
 * K5, K11).
 *
 * POST /arnsmesu/v1/tickets/hold      occurrence, counts {type key: count}, name, email,
 *                                  arnsmesu_tk_hp (honeypot), elapsed (seconds the form was open)
 *      200 { ok: true, redirect }  the payment link of the held order
 * POST /arnsmesu/v1/tickets/register  the same fields, for free tickets
 *      200 { ok: true, page }      the ticket page (the tickets are e-mailed too)
 * POST /arnsmesu/v1/tickets/resend    order, key (the page token)
 *      200 { ok: true, message }
 * Refusals: { ok: false, code, message } with 400 (a closed date, a wrong count), 409 (not
 * enough places) or 429 (rate limits); the permissions refuse with { code, message, data }:
 * 400 "rejected" (spam) and 403 "tickets_resend_gone" (another page token). Answers are never
 * cached.
 *
 * The routes are open to visitors: a person's order needs no account. What stands in for a
 * nonce on a public form (guests' pages may be cached): the permission is_person() (a honeypot
 * field and the shortest fill time measured in the browser, MIN_SECONDS), the rate limits of
 * ARNSMESU_Events_Orders, and for the resend the permission holds_page() (the page token) and
 * its own limit. A signed-in visitor's request carries the REST nonce (cookie authentication).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Rest {

	const REST_NAMESPACE = 'arnsmesu/v1';
	const ROUTE_HOLD     = '/tickets/hold';
	const ROUTE_REGISTER = '/tickets/register';
	const ROUTE_RESEND   = '/tickets/resend';

	/** Name of the honeypot field: hidden from people, filled by bots. */
	const HONEYPOT = 'arnsmesu_tk_hp';

	/** Shortest time in seconds between showing the form and sending it. */
	const MIN_SECONDS = 3;

	/**
	 * Registers the routes (rest_api_init, while the module is on).
	 *
	 * @return void
	 */
	public static function register_routes() {
		foreach ( array( self::ROUTE_HOLD => 'hold', self::ROUTE_REGISTER => 'register' ) as $route => $callback ) {
			register_rest_route(
				self::REST_NAMESPACE,
				$route,
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, $callback ),
					'permission_callback' => array( __CLASS__, 'is_person' ),
					'args'                => array(
						'occurrence' => array(
							'type'     => 'integer',
							'required' => true,
						),
						'counts'     => array(
							'type'     => 'object',
							'required' => true,
						),
						'name'       => array(
							'type'     => 'string',
							'required' => true,
						),
						'email'      => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				)
			);
		}
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_RESEND,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'resend' ),
				'permission_callback' => array( __CLASS__, 'holds_page' ),
				'args'                => array(
					'order' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'key'   => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Permission of tickets/hold and tickets/register: a person's form, guests included. A
	 * filled honeypot or a form sent faster than the shortest time (is_spam()) is refused with
	 * 400 "rejected".
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function is_person( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		if ( self::is_spam( $request ) ) {
			return new WP_Error(
				'rejected',
				__( 'Your request could not be sent. Please wait a moment and try again.', 'arn-smart-site-utilities-for-elementor' ),
				array( 'status' => 400 )
			);
		}
		return true;
	}

	/**
	 * Permission of tickets/resend: the holder of the order's ticket page token. Another token
	 * is refused with 403.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function holds_page( WP_REST_Request $request ) {
		if ( null === ARNSMESU_Events_Page::find( (int) $request->get_param( 'order' ), (string) $request->get_param( 'key' ) ) ) {
			return new WP_Error(
				'tickets_resend_gone',
				__( 'These tickets cannot be sent again.', 'arn-smart-site-utilities-for-elementor' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * POST tickets/hold: holds the places of a paid order and answers with its payment link.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function hold( WP_REST_Request $request ) {
		return self::order( $request, true );
	}

	/**
	 * POST tickets/register: registers for free tickets and answers with the ticket page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function register( WP_REST_Request $request ) {
		return self::order( $request, false );
	}

	/**
	 * POST tickets/resend: the ticket e-mail again for the holder of a page token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function resend( WP_REST_Request $request ) {
		$sent = ARNSMESU_Events_Emails::resend_to_buyer( (int) $request->get_param( 'order' ), (string) $request->get_param( 'key' ) );
		if ( is_wp_error( $sent ) ) {
			return self::refuse( $sent );
		}
		return self::respond(
			200,
			array(
				'ok'      => true,
				'message' => __( 'The e-mail with your tickets is on its way.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	/**
	 * The two order routes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param bool            $paid    tickets/hold.
	 * @return WP_REST_Response
	 */
	private static function order( WP_REST_Request $request, $paid ) {
		ARNSMESU_Forms::use_request_language( $request );
		$counts = $request->get_param( 'counts' );
		$made   = ARNSMESU_Events_Orders::create(
			(int) $request->get_param( 'occurrence' ),
			is_array( $counts ) ? $counts : array(),
			array(
				'name'  => $request->get_param( 'name' ),
				'email' => $request->get_param( 'email' ),
				'phone' => $request->get_param( 'phone' ),
			),
			$paid
		);
		if ( is_wp_error( $made ) ) {
			return self::refuse( $made );
		}
		$body = array( 'ok' => true );
		if ( $paid ) {
			$body['redirect'] = $made['redirect'];
		} else {
			$body['page'] = $made['page'];
		}
		return self::respond( 200, $body );
	}

	/**
	 * Why a request is not a person's order: the honeypot is filled, or it was sent faster
	 * than the shortest time (or without the form's timer).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function is_spam( WP_REST_Request $request ) {
		$trap = $request->get_param( self::HONEYPOT );
		if ( null !== $trap && ( ! is_scalar( $trap ) || '' !== trim( (string) $trap ) ) ) {
			return true;
		}
		$elapsed = $request->get_param( 'elapsed' );
		return ! is_numeric( $elapsed ) || (float) $elapsed < self::MIN_SECONDS;
	}

	/**
	 * A refusal with its HTTP status.
	 *
	 * @param WP_Error $error Error.
	 * @return WP_REST_Response
	 */
	private static function refuse( WP_Error $error ) {
		$code   = $error->get_error_code();
		$status = 400;
		if ( 'tickets_sold_out' === $code ) {
			$status = 409;
		} elseif ( in_array( $code, array( 'tickets_rate', 'tickets_resend_rate' ), true ) ) {
			$status = 429;
		} elseif ( in_array( $code, array( 'tickets_unavailable', 'tickets_resend_failed' ), true ) ) {
			$status = 503;
		}
		return self::respond(
			$status,
			array(
				'ok'      => false,
				'code'    => $code,
				'message' => $error->get_error_message(),
			)
		);
	}

	/**
	 * A REST answer that is never cached.
	 *
	 * @param int   $status HTTP status.
	 * @param array $body   Body.
	 * @return WP_REST_Response
	 */
	private static function respond( $status, array $body ) {
		$response = new WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
