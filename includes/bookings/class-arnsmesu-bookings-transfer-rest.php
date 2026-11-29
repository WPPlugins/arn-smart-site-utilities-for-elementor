<?php
/**
 * Bookings: the visitor's REST routes of transfers (namespace arnsmesu/v1;
 * konaklama-d/PLAN.md d10 and 7.2; 4.0.0-d2, Free). Times are local to the
 * vehicle, else the site (Y-m-d H:i); places are the keys of
 * ARNSMESU_Bookings_Routes::place_key(). The answers have the fields of ARN
 * Smart Vendix's routes (arnvx/v1/bookings/transfers).
 *
 *   GET  /bookings/transfers        from, to, pickup, people
 *        { ok, places: [ { key, label } ], links: { from key: [ to keys ] } }       without from and to
 *        { ok, people, bags, message, options: [ { route, reverse, vehicle, max_people, max_bags, fits,
 *          request, payment, available, code, message, leg, lines: [ { label, amount } ], total,
 *          total_text } ] }                                                          with them
 *        One option: the route's price. A group larger than it covers (fits false) sends a request
 *        with no price (request true, total 0).
 *   POST /bookings/transfers/book   route, reverse, pickup, people, name, email, phone, consent,
 *                                   elapsed, arnsmesu_hp
 *        200 { ok, status: "confirmed" | "requested", message, when, manage_url }
 *        200 { ok, status: "payment", message, when, checkout_url }
 *        400 { ok: false, code: "invalid", message, errors: { field: message } }   (date, people, details)
 *        400 { ok: false, code: "rejected", message }   honeypot or sent too fast
 *        404 { ok: false, code: "route", message }      no such bookable route
 *        409 { ok: false, code: "taken", message }      the vehicle is not (or no longer) free at the time
 *        429 { ok: false, code: "rate", message }
 *        503 { ok: false, code: "unavailable", message }
 *
 * Every answer carries Cache-Control: no-store. The booking route has the
 * protections of the appointment route (ARNSMESU_Bookings_Rest: honeypot,
 * shortest fill time, rate limit, checked details, no hint whether an e-mail
 * address is known). The form takes no address, flight number or note: this
 * plugin does not encrypt, so the office asks for them in its answer. The
 * engine decides the last vehicle under its lock (ARNSMESU_Bookings_Transfer::book()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Transfer_Rest {

	const ROUTE_LIST = '/bookings/transfers';
	const ROUTE_BOOK = '/bookings/transfers/book';

	/** Engine codes of a time the visitor may not choose (the form marks the date). */
	const DATE_CODES = array( 'bookings_dates', 'bookings_too_soon', 'bookings_too_far', 'bookings_closed', 'bookings_hours' );

	/** Engine codes of a vehicle that is no longer free. */
	const TAKEN_CODES = array( 'bookings_taken', 'bookings_busy', 'bookings_time' );

	/** rest_api_init. */
	public static function register_routes() {
		$routes = array(
			self::ROUTE_LIST => array( WP_REST_Server::READABLE, 'rest_list' ),
			self::ROUTE_BOOK => array( WP_REST_Server::CREATABLE, 'rest_book' ),
		);
		foreach ( $routes as $route => $handler ) {
			register_rest_route(
				ARNSMESU_Bookings_Rest::REST_NAMESPACE,
				$route,
				array(
					'methods'             => $handler[0],
					'callback'            => array( __CLASS__, $handler[1] ),
					// Public on purpose: routes, free vehicles and prices carry no personal data; book() does the checks.
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/**
	 * GET transfers.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_list( WP_REST_Request $request ) {
		return self::respond( self::options( $request->get_params() ) );
	}

	/**
	 * POST transfers/book.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_book( WP_REST_Request $request ) {
		return self::respond( self::book( $request->get_params() ) );
	}

	/* Places and options ------------------------------------------------------------- */

	/**
	 * The places, or the route between two places with its price and whether it
	 * can be booked at the time (the testable part of rest_list()).
	 *
	 * @param array $input from, to, pickup, people.
	 * @return array{status:int,body:array}
	 */
	public static function options( array $input ) {
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return self::answer( 'unavailable', 503 );
		}
		$from = self::text( $input, 'from' );
		$to   = self::text( $input, 'to' );
		if ( '' === $from || '' === $to ) {
			$known = ARNSMESU_Bookings_Routes::places( wp_list_pluck( ARNSMESU_Bookings_Transfer::bookable(), 'route' ) );
			$list  = array();
			foreach ( $known['places'] as $key => $label ) {
				$list[] = array(
					'key'   => (string) $key,
					'label' => $label,
				);
			}
			return array(
				'status' => 200,
				'body'   => array(
					'ok'     => true,
					'places' => $list,
					'links'  => (object) $known['links'],
				),
			);
		}

		$pickup = self::pickup( $input );
		if ( '' === $pickup ) {
			return self::answer( 'invalid', 400, array( 'errors' => array( 'date' => self::message( 'date' ) ) ) );
		}
		$people  = self::people( $input );
		$request = 'request' === ARNSMESU_Bookings_Stay::mode();
		$options = array();
		foreach ( ARNSMESU_Bookings_Transfer::options( $from, $to, $people, 0 ) as $option ) {
			$quote = ARNSMESU_Bookings_Transfer::quote(
				array(
					'route_id'   => (int) $option['route']['id'],
					'reverse'    => $option['reverse'],
					'service_id' => (int) $option['service']['id'],
					'pickup'     => $pickup,
					'people'     => $people,
					'source'     => 'front',
				)
			);
			if ( is_wp_error( $quote ) ) {
				if ( 'bookings_dates' === $quote->get_error_code() ) {
					return self::answer( 'invalid', 400, array( 'errors' => array( 'date' => $quote->get_error_message() ) ) );
				}
				continue;
			}
			$group     = (bool) $quote['group'];
			$total     = $group ? 0.0 : (float) $quote['total'];
			$options[] = array(
				'route'      => (int) $option['route']['id'],
				'reverse'    => (bool) $option['reverse'],
				'vehicle'    => (string) $option['resource']['name'],
				'max_people' => (int) $option['route']['max_people'],
				'max_bags'   => (int) $option['route']['max_bags'],
				'fits'       => ! $group,
				'request'    => $group || $request,
				'payment'    => ! $group && ! $request && $total > 0 && ARNSMESU_Bookings_Payments::active(),
				'available'  => (bool) $quote['available'],
				'code'       => (string) $quote['code'],
				'message'    => 'bookings_taken' === $quote['code'] ? self::message( 'taken' ) : (string) $quote['message'],
				'leg'        => (string) $quote['leg'],
				'lines'      => $group ? array() : ARNSMESU_Bookings_Transfer::breakdown( $quote['price'] ),
				'total'      => $total,
				'total_text' => $group ? '' : ARNSMESU_Bookings_Stay_Rest::money( $total ),
			);
		}
		$message = __( 'No route joins these places.', 'arn-smart-site-utilities-for-elementor' );
		if ( $options ) {
			$message = $options[0]['fits'] ? __( 'The price of the trip is shown below.', 'arn-smart-site-utilities-for-elementor' ) : __( 'For a group this size we answer your request with the vehicle and the price.', 'arn-smart-site-utilities-for-elementor' );
		}
		return array(
			'status' => 200,
			'body'   => array(
				'ok'      => true,
				'people'  => $people,
				'bags'    => 0,
				'message' => $message,
				'options' => $options,
			),
		);
	}

	/* Booking ----------------------------------------------------------------------------- */

	/**
	 * Checks and books one trip (the testable part of rest_book()).
	 *
	 * @param array $input Request fields (see the file comment).
	 * @return array{status:int,body:array}
	 */
	public static function book( array $input ) {
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return self::answer( 'unavailable', 503 );
		}
		if ( ! ARNSMESU_Bookings_Rest::rate_ok() ) {
			return self::answer( 'rate', 429 );
		}
		if ( ARNSMESU_Bookings_Rest::is_spam( $input ) ) {
			return self::answer( 'rejected', 400 );
		}
		$pickup = self::pickup( $input );
		if ( '' === $pickup ) {
			return self::answer( 'invalid', 400, array( 'errors' => array( 'date' => self::message( 'date' ) ) ) );
		}
		$trip  = array(
			'route_id' => isset( $input['route'] ) && is_scalar( $input['route'] ) ? absint( $input['route'] ) : 0,
			'reverse'  => isset( $input['reverse'] ) && is_scalar( $input['reverse'] ) && in_array( strtolower( (string) $input['reverse'] ), array( '1', 'true', 'yes' ), true ),
			'pickup'   => $pickup,
			'people'   => self::people( $input ),
		);
		$quote = ARNSMESU_Bookings_Transfer::quote( array_merge( $trip, array( 'source' => 'front' ) ) );
		if ( is_wp_error( $quote ) ) {
			return self::refusal( $quote );
		}

		$checked = ARNSMESU_Bookings_Rest::details( $input );
		$values  = $checked['values'];
		$errors  = $checked['errors'];
		if ( ! $quote['available'] && 'bookings_taken' !== $quote['code'] ) {
			$errors[ self::field_of( $quote['code'] ) ] = $quote['message'];
		}
		if ( $errors ) {
			return self::answer( 'invalid', 400, array( 'errors' => $errors ) );
		}
		if ( ! $quote['available'] ) {
			return self::answer( 'taken', 409 );
		}

		if ( ! ARNSMESU_Bookings_Rest::rate_take() ) {
			return self::answer( 'rate', 429 );
		}
		$context = array(
			'source' => 'front',
			'notify' => true,
		);
		$known   = ARNSMESU_Bookings_Clients::ids_for_email( $values['email'] );
		$client  = ARNSMESU_Bookings_Clients::find_or_create(
			array(
				'first_name' => $values['first_name'],
				'last_name'  => $values['last_name'],
				'email'      => $values['email'],
				'phone'      => $values['phone'],
				'user_id'    => get_current_user_id(),
			),
			$context
		);
		if ( is_wp_error( $client ) ) {
			return self::answer( 'error', 500 );
		}

		$made = ARNSMESU_Bookings_Transfer::book(
			array_merge(
				$trip,
				array(
					'service_id' => $quote['service_id'],
					'client_id'  => (int) $client,
				)
			),
			$context
		);
		if ( is_wp_error( $made ) ) {
			// A client made by this request for a trip it did not get is not kept.
			if ( ! in_array( $client, $known, true ) ) {
				ARNSMESU_Bookings_Rest::forget_new_client( $client );
			}
			if ( in_array( $made->get_error_code(), self::TAKEN_CODES, true ) ) {
				return self::answer( 'taken', 409 );
			}
			if ( in_array( $made->get_error_code(), self::DATE_CODES, true ) || 'bookings_guests' === $made->get_error_code() ) {
				return self::answer( 'invalid', 400, array( 'errors' => array( self::field_of( $made->get_error_code() ) => $made->get_error_message() ) ) );
			}
			return self::answer( 'error', 500 );
		}

		ARNSMESU_Bookings_Rest::keep_consent( $made['attendee_id'] );
		$trip_text = ARNSMESU_Bookings_Transfer::summary( (int) $made['attendee_id'] );
		/* translators: 1: where the transfer starts, 2: where it ends, 3: pickup date and time. */
		$when = sprintf( __( '%1$s → %2$s, %3$s', 'arn-smart-site-utilities-for-elementor' ), null === $trip_text ? '' : $trip_text['from'], null === $trip_text ? '' : $trip_text['to'], mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $made['range']['start_local'] . ':00' ) );

		if ( 'payment' === $made['status'] ) {
			$checkout = ARNSMESU_Bookings_Payments::purchase_url( $made['attendee_id'] );
			if ( '' === $checkout ) {
				ARNSMESU_Bookings_Engine::release_unpaid( $made['attendee_id'], $context );
				return self::answer( 'unavailable', 503 );
			}
			return array(
				'status' => 200,
				'body'   => array(
					'ok'           => true,
					'status'       => 'payment',
					'message'      => self::message( 'payment' ),
					'when'         => $when,
					'checkout_url' => $checkout,
				),
			);
		}

		$manage = null !== ARNSMESU_Bookings_Manage::find( $made['attendee_id'], $made['token'] ) ? ARNSMESU_Bookings_Manage::url( $made['attendee_id'], $made['token'] ) : '';
		if ( 'requested' === $made['status'] ) {
			$hours   = max( 1, min( 168, (int) ARNSMESU_Bookings_Stay::module()['request_hold_hours'] ) );
			$message = $made['group']
				/* translators: %d: hours the vehicle is held for the request. */
				? sprintf( _n( 'Your request has been sent. We will answer by e-mail with the vehicle and the price for your group; a vehicle is held for you for the next %d hour.', 'Your request has been sent. We will answer by e-mail with the vehicle and the price for your group; a vehicle is held for you for the next %d hours.', $hours, 'arn-smart-site-utilities-for-elementor' ), $hours )
				/* translators: %d: hours the vehicle is held for the request. */
				: sprintf( _n( 'Your request has been sent. Nothing is booked or charged yet: we will answer by e-mail, and the vehicle is held for you for the next %d hour.', 'Your request has been sent. Nothing is booked or charged yet: we will answer by e-mail, and the vehicle is held for you for the next %d hours.', $hours, 'arn-smart-site-utilities-for-elementor' ), $hours );
		} else {
			$message = self::message( 'confirmed' );
		}
		return array(
			'status' => 200,
			'body'   => array(
				'ok'         => true,
				'status'     => 'requested' === $made['status'] ? 'requested' : 'confirmed',
				'message'    => $message,
				'when'       => $when,
				'manage_url' => $manage,
			),
		);
	}

	/* Request values ---------------------------------------------------------------------- */

	/**
	 * The pickup of a request (Y-m-d H:i), '' when it is not one.
	 *
	 * @param array $input Request fields.
	 * @return string
	 */
	private static function pickup( array $input ) {
		$value = self::text( $input, 'pickup' );
		return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value ) ? $value : '';
	}

	/**
	 * Passengers of a request (at least 1).
	 *
	 * @param array $input Request fields.
	 * @return int
	 */
	private static function people( array $input ) {
		$people = isset( $input['people'] ) && is_scalar( $input['people'] ) && is_numeric( $input['people'] ) ? (int) $input['people'] : 1;
		return max( 1, min( ARNSMESU_Bookings_Transfer::MAX_PEOPLE, $people ) );
	}

	/**
	 * A plain text field of a request.
	 *
	 * @param array  $input Request fields.
	 * @param string $key   Field.
	 * @return string
	 */
	private static function text( array $input, $key ) {
		return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( sanitize_text_field( (string) $input[ $key ] ) ) : '';
	}

	/**
	 * The form field an engine code belongs to.
	 *
	 * @param string $code Engine code.
	 * @return string people or date.
	 */
	private static function field_of( $code ) {
		return 'bookings_guests' === $code ? 'people' : 'date';
	}

	/**
	 * The answer to an engine error of a quote.
	 *
	 * @param WP_Error $error Error.
	 * @return array{status:int,body:array}
	 */
	private static function refusal( WP_Error $error ) {
		if ( in_array( $error->get_error_code(), array( 'bookings_route', 'bookings_service', 'bookings_resource' ), true ) ) {
			return self::answer( 'route', 404 );
		}
		if ( 'bookings_dates' === $error->get_error_code() ) {
			return self::answer( 'invalid', 400, array( 'errors' => array( 'date' => $error->get_error_message() ) ) );
		}
		return self::answer( 'unavailable', 503 );
	}

	/* Answers ----------------------------------------------------------------------------- */

	/**
	 * A REST answer that is never cached.
	 *
	 * @param array $result status and body.
	 * @return WP_REST_Response
	 */
	private static function respond( array $result ) {
		$response = new WP_REST_Response( $result['body'], $result['status'] );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * A refusal.
	 *
	 * @param string $code   Code (see the file comment).
	 * @param int    $status HTTP status.
	 * @param array  $extra  More fields.
	 * @return array{status:int,body:array}
	 */
	private static function answer( $code, $status, array $extra = array() ) {
		return array(
			'status' => (int) $status,
			'body'   => array_merge(
				array(
					'ok'      => false,
					'code'    => $code,
					'message' => self::message( $code ),
				),
				$extra
			),
		);
	}

	/**
	 * Text of an answer.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	private static function message( $code ) {
		switch ( $code ) {
			case 'confirmed':
				return __( 'Your transfer is booked. We have sent the details and a link to manage it to your e-mail address.', 'arn-smart-site-utilities-for-elementor' );
			case 'payment':
				/* translators: %d: minutes the vehicle is held for the payment. */
				return sprintf( __( 'The vehicle is held for you for %d minutes. Please complete the payment to confirm your transfer.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Engine::HOLD_MINUTES );
			case 'invalid':
				return __( 'Please check the marked fields.', 'arn-smart-site-utilities-for-elementor' );
			case 'rejected':
				return __( 'Your booking could not be sent. Please wait a moment and try again.', 'arn-smart-site-utilities-for-elementor' );
			case 'route':
				return __( 'This transfer cannot be booked online.', 'arn-smart-site-utilities-for-elementor' );
			case 'taken':
				return __( 'No vehicle is free at this time any more. Please choose another time.', 'arn-smart-site-utilities-for-elementor' );
			case 'rate':
				return __( 'Too many booking attempts. Please wait a few minutes and try again.', 'arn-smart-site-utilities-for-elementor' );
			case 'unavailable':
				return __( 'Online booking is not available right now. Please try again later.', 'arn-smart-site-utilities-for-elementor' );
			case 'date':
				return __( 'Please choose a valid date and time.', 'arn-smart-site-utilities-for-elementor' );
		}
		return __( 'The booking could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' );
	}
}
