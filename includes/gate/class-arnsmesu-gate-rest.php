<?php
/**
 * Gate: the REST routes of the scanner (arnsmesu/v1/gate/*; bilet-e/ONERI.md K2, K7–K10).
 *
 * Every route needs a logged-in user with arnvx_scan_tickets and the REST nonce of the scanner
 * page (WordPress's cookie check: without the nonce the request has no user).
 * - POST gate/session        start the door's session: date, device, takeover; 409
 *                            arnvx_gate_busy (device, staff, last contact) while another device
 *                            holds the door and takeover is not set.
 * - POST gate/session/end    end the caller's session.
 * - GET  gate/session        whether the caller's session is still open (?session=).
 * - POST gate/scan           one scan: session, text (QR) or code (typed), ref.
 * - POST gate/undo           take back a check-in (arnvx_manage_events).
 * Answers are never cached.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Rest {

	const REST_NAMESPACE = 'arnsmesu/v1';

	/**
	 * rest_api_init: the routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		$session = array(
			'session' => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/gate/session',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'start' ),
					'permission_callback' => array( __CLASS__, 'can_scan' ),
					'args'                => array(
						'date'     => array(
							'type'     => 'integer',
							'required' => true,
						),
						'device'   => array(
							'type'    => 'string',
							'default' => '',
						),
						'takeover' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'status' ),
					'permission_callback' => array( __CLASS__, 'can_scan' ),
					'args'                => $session,
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/gate/session/end',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'end' ),
				'permission_callback' => array( __CLASS__, 'can_scan' ),
				'args'                => $session,
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/gate/scan',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'scan' ),
				'permission_callback' => array( __CLASS__, 'can_scan' ),
				'args'                => array_merge(
					$session,
					array(
						'text' => array(
							'type'    => 'string',
							'default' => '',
						),
						'code' => array(
							'type'    => 'string',
							'default' => '',
						),
						'ref'  => array(
							'type'    => 'string',
							'default' => '',
						),
					)
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/gate/undo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'undo' ),
				'permission_callback' => array( 'ARNSMESU_Events', 'can_manage' ),
				'args'                => array(
					'ticket'  => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'session' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
			)
		);
	}

	/**
	 * Permission: a logged-in user who scans tickets (the nonce makes the cookie count).
	 *
	 * @return bool
	 */
	public static function can_scan() {
		return is_user_logged_in() && ARNSMESU_Gate_Roles::can_scan();
	}

	/**
	 * POST gate/session.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function start( WP_REST_Request $request ) {
		$made = ARNSMESU_Gate_Sessions::start(
			get_current_user_id(),
			array(
				'date'     => (int) $request['date'],
				'device'   => (string) $request['device'],
				'takeover' => (bool) $request['takeover'],
			)
		);
		if ( is_wp_error( $made ) ) {
			return self::error( $made, 'arnvx_gate_busy' === $made->get_error_code() ? 409 : 400 );
		}
		return self::respond( 201, $made );
	}

	/**
	 * GET gate/session: whether the caller's session is open.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function status( WP_REST_Request $request ) {
		$row = ARNSMESU_Gate_Sessions::open_for( (int) $request['session'], get_current_user_id() );
		if ( is_wp_error( $row ) ) {
			return self::error( $row, 409 );
		}
		return self::respond( 200, array( 'session' => ARNSMESU_Gate_Sessions::view( $row ) ) );
	}

	/**
	 * POST gate/session/end.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function end( WP_REST_Request $request ) {
		$row = ARNSMESU_Gate_Sessions::get( (int) $request['session'] );
		if ( ! $row || (int) $row['staff_id'] !== get_current_user_id() ) {
			return self::error( new WP_Error( 'arnvx_gate_session', __( 'This session has ended. Start a new one.', 'arn-smart-site-utilities-for-elementor' ), array( 'reason' => 'unknown' ) ), 409 );
		}
		ARNSMESU_Gate_Sessions::end( (int) $row['id'], 'closed' );
		return self::respond( 200, array( 'ended' => true ) );
	}

	/**
	 * POST gate/scan.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function scan( WP_REST_Request $request ) {
		$row = ARNSMESU_Gate_Sessions::open_for( (int) $request['session'], get_current_user_id() );
		if ( is_wp_error( $row ) ) {
			return self::error( $row, 409 );
		}
		if ( ! ARNSMESU_Gate_Sessions::touch( (int) $row['id'] ) ) {
			return self::error( new WP_Error( 'arnvx_gate_rate', __( 'Too many scans in a minute. Wait a moment.', 'arn-smart-site-utilities-for-elementor' ) ), 429 );
		}
		$code = trim( (string) $request['code'] );
		$wait = '' !== $code ? ARNSMESU_Gate_Sessions::code_wait( $row ) : 0;
		if ( $wait > 0 ) {
			return self::error( new WP_Error( 'arnvx_gate_code_wait', __( 'Too many unknown codes. Typed codes wait a few minutes; QR codes still work.', 'arn-smart-site-utilities-for-elementor' ), array( 'wait' => $wait ) ), 429 );
		}
		$answer = ARNSMESU_Gate_Checkin::scan(
			$row,
			'' !== $code ? $code : (string) $request['text'],
			array(
				'source' => '' !== $code ? 'code' : 'qr',
				'ref'    => (string) $request['ref'],
			)
		);
		return self::respond( 200, $answer );
	}

	/**
	 * POST gate/undo.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function undo( WP_REST_Request $request ) {
		$session = (int) $request['session'];
		if ( $session && is_wp_error( ARNSMESU_Gate_Sessions::open_for( $session, get_current_user_id() ) ) ) {
			$session = 0;
		}
		return self::respond( 200, array( 'undone' => ARNSMESU_Gate_Checkin::undo( (int) $request['ticket'], get_current_user_id(), $session ) ) );
	}

	/**
	 * A WP_Error as an uncached answer, with its data.
	 *
	 * @param WP_Error $error  Error.
	 * @param int      $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function error( WP_Error $error, $status ) {
		$data = (array) $error->get_error_data();
		unset( $data['status'] );
		return self::respond(
			$status,
			array_merge(
				$data,
				array(
					'code'    => $error->get_error_code(),
					'message' => $error->get_error_message(),
				)
			)
		);
	}

	/**
	 * An uncached answer.
	 *
	 * @param int   $status HTTP status.
	 * @param array $body   Body.
	 * @return WP_REST_Response
	 */
	private static function respond( $status, array $body ) {
		$response = new WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
}
