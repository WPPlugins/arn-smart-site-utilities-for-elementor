<?php
/**
 * Donations: the REST route of the donation form (bilet-e/ONERI.md K22, K25).
 *
 * POST arnsmesu/v1/donations/start: campaign, amount, first_name, last_name, email, anonymous,
 * arnsmesu_don_hp (honeypot), elapsed (seconds the form was open). Answers 200 with the payment
 * link ("redirect"), or 400 (a check failed), 429 (rate limits) or 503 (no payments or no
 * tables), with a message for the form. Answers are never cached.
 *
 * Open to guests (a donation needs no account), but only to a person's form: the permission
 * (is_person()) refuses a filled honeypot or a form sent faster than the shortest fill time
 * with 400 "rejected". A nonce cannot stand in, as guests' pages may be cached. The rate limits
 * (ARNSMESU_Donations_Abuse) follow, and every amount is checked by
 * ARNSMESU_Donations_Form::start().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Rest {

	const REST_NAMESPACE = 'arnsmesu/v1';
	const ROUTE_START    = '/donations/start';

	/** The fields the route passes to the form. */
	const FIELDS = array( 'campaign', 'amount', 'first_name', 'last_name', 'email', 'anonymous' );

	/**
	 * Registers the route (rest_api_init, while the module is on).
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_START,
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'start' ),
				'permission_callback' => array( __CLASS__, 'is_person' ),
				'args'                => array(
					'campaign' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'amount'   => array(
						'type'     => array( 'string', 'number' ),
						'required' => true,
					),
					'email'    => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Permission of donations/start: a person's form, guests included. A filled honeypot or a
	 * form sent faster than the shortest fill time (ARNSMESU_Donations_Abuse::is_spam()) is
	 * refused with 400 "rejected".
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function is_person( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		if ( ARNSMESU_Donations_Abuse::is_spam( $request->get_param( ARNSMESU_Donations_Abuse::HONEYPOT ), $request->get_param( 'elapsed' ) ) ) {
			return new WP_Error(
				'rejected',
				__( 'Your donation could not be sent. Please wait a moment and try again.', 'arn-smart-site-utilities-for-elementor' ),
				array( 'status' => 400 )
			);
		}
		return true;
	}

	/**
	 * POST donations/start: starts a donation and answers with its payment link.
	 *
	 * @param WP_REST_Request $request Request (is_person() let it through).
	 * @return WP_REST_Response
	 */
	public static function start( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		$input = array();
		foreach ( self::FIELDS as $field ) {
			$value = $request->get_param( $field );
			if ( null !== $value && is_scalar( $value ) ) {
				$input[ $field ] = $value;
			}
		}
		$started = ARNSMESU_Donations_Form::start( $input );
		if ( is_wp_error( $started ) ) {
			return self::refuse( $started );
		}
		return self::respond(
			200,
			array(
				'ok'       => true,
				'redirect' => $started['redirect'],
			)
		);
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
		if ( in_array( $code, array( 'donations_rate', 'donations_failed_rate' ), true ) ) {
			$status = 429;
		} elseif ( in_array( $code, array( 'donations_unavailable', 'donations_no_payments', 'donations_db' ), true ) ) {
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
