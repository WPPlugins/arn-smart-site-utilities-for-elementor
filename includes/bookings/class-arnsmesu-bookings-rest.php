<?php
/**
 * Bookings: the visitor's REST routes (namespace arnsmesu/v1, like the ARN Form route).
 *
 *   GET  /bookings/services   service (optional id)
 *        { ok, services: [ { id, name, duration, price, group, capacity, kind } ] }
 *        price is the store's formatted text while payments are active, else ''; capacity: the
 *        most people one booking of a group service may bring (seats of a session); kind:
 *        "tour" for a tour and its departures, else "appointment" (catalog()). A tour's
 *        answers and e-mails speak of a booking, not an appointment.
 *   GET  /bookings/slots      service, from, to (local dates, Y-m-d; at most MAX_DAYS
 *                             days; default from today, DEFAULT_DAYS days)
 *        { ok, zone, from, to, earlier, later, next, searched, days: [ { date, label, slots: [ { start, time, label, seats } ] } ] }
 *        next: when these dates have no free time, the first later day that has one { date, label },
 *        looked for over at most FIRST_FREE_DAYS days (null when these dates have one, or when none was found);
 *        searched: when none was found, the last day looked at { date, label, after } (after: the
 *        day after it, where a further search may start; '' when it is the last bookable date);
 *        start is the UTC timestamp the booking sends back; time and label are local.
 *   POST /bookings/book       service, start, seats (people of a group service: 1 to its
 *                             capacity; the session must still have them), name, email,
 *                             phone, consent, elapsed (seconds the form was open),
 *                             arnsmesu_hp (honeypot)
 *        200 { ok, status: "confirmed", message, when, manage_url }
 *        200 { ok, status: "payment", message, when, checkout_url }
 *        400 { ok: false, code: "invalid", message, errors: { field: message } }
 *        400 { ok: false, code: "rejected", message }   honeypot or sent too fast
 *        404 { ok: false, code: "service", message }    no such bookable service
 *        409 { ok: false, code: "taken", message }      the time is not (or no longer) free
 *        429 { ok: false, code: "rate", message }       too many bookings from this address
 *        503 { ok: false, code: "unavailable", message } tables not made, or no checkout
 *
 * Every answer carries Cache-Control: no-store. The routes take no nonce from a
 * visitor (booking forms are on cached pages); a signed-in visitor's script sends
 * the REST nonce, so WordPress knows the user and the client is linked to that
 * account. What protects the booking route: only bookable services and offered
 * start times of the Calendar are accepted, every field is checked, a honeypot,
 * the shortest fill time measured in the browser, a rate limit per keyed hash of
 * the address (an IPv6 address by its /64 network, ARNSMESU_Forms::rate_network();
 * slots of the locks table claimed with INSERT IGNORE, only when a booking is
 * attempted, so requests at the same moment cannot pass it together) and the
 * engine's own check and lock. The answers never say whether an e-mail address is
 * known: a found client and a new one get the same answer, and a stored client's
 * details are never changed from here. The form takes no free-text note: this
 * plugin does not encrypt, and a note may hold health details. The stay and
 * rental route (ARNSMESU_Bookings_Stay_Rest) calls the same checks: details(),
 * is_spam(), rate_ok(), rate_take(), keep_consent() and forget_new_client().
 *
 * A priced service on a WooCommerce site (ARNSMESU_Bookings_Payments) is held as
 * pending for ARNSMESU_Bookings_Engine::HOLD_MINUTES, a new booking and a seat
 * in a group session alike, and the answer is the checkout address of its full
 * price; the confirmation follows the payment. Otherwise it is confirmed at
 * once and the e-mail carries the management link; the answer has the link
 * only while the token reserve() made is still the place's (the confirmation
 * e-mail makes a fresh one).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Rest {

	const REST_NAMESPACE = 'arnsmesu/v1';
	const ROUTE_SERVICES = '/bookings/services';
	const ROUTE_SLOTS    = '/bookings/slots';
	const ROUTE_BOOK     = '/bookings/book';

	/** Name of the honeypot field: hidden from people, filled by bots. */
	const HONEYPOT = 'arnsmesu_hp';

	/** Post type of a tour's page (ARNSMESU_Bookings_Unit_Posts; ARN Smart Vendix uses the same key). */
	const TOUR_POST_TYPE = 'tr_tour';

	/** Shortest time in seconds between showing the form and booking. */
	const MIN_SECONDS = 3;

	/** Bookings one address may attempt within RATE_WINDOW seconds. */
	const RATE_LIMIT = 5;

	/** Seconds the rate limit counts. */
	const RATE_WINDOW = 600;

	/** Without an address all visitors share one count: this many times the limit. */
	const SHARED_FACTOR = 10;

	/** Most days one slots request may cover. */
	const MAX_DAYS = 31;

	/** Days a slots request covers when it names no end. */
	const DEFAULT_DAYS = 14;

	/**
	 * Most days the first-free-day search of a slots request looks at after its dates (three
	 * requests' worth): a fully booked service with a long horizon stays a bounded public request.
	 */
	const FIRST_FREE_DAYS = 93;

	/** rest_api_init. */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_SERVICES,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_services' ),
				// Public on purpose: what a booking form shows.
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_SLOTS,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_slots' ),
				// Public on purpose: free times carry no personal data.
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE_BOOK,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_book' ),
				// Public on purpose (see the file comment); book() does the checks.
				'permission_callback' => '__return_true',
			)
		);
	}

	/* Routes --------------------------------------------------------------------- */

	/**
	 * GET services.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_services( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		return self::respond(
			200,
			array(
				'ok'       => true,
				'services' => self::catalog( absint( $request->get_param( 'service' ) ) ),
			)
		);
	}

	/**
	 * GET slots.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_slots( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		$result = self::slots( $request->get_params() );
		return self::respond( $result['status'], $result['body'] );
	}

	/**
	 * POST book.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_book( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		$result = self::book( $request->get_params() );
		return self::respond( $result['status'], $result['body'] );
	}

	/* Services ------------------------------------------------------------------- */

	/**
	 * Bookable services as the visitor sees them (the form's list and GET services).
	 *
	 * @param int $only One service (0: all).
	 * @return array[] id, name, duration (minutes), price (formatted text or ''), group, capacity,
	 *                 kind (tour or appointment, kind()).
	 */
	public static function catalog( $only = 0 ) {
		$rows = $only ? array_filter( array( ARNSMESU_Bookings_Availability::service( $only ) ) ) : ARNSMESU_Bookings_Availability::services();
		$list = array();
		// The services' pages in one query: kind() reads their post type.
		_prime_post_caches( array_unique( array_filter( array_map( 'absint', wp_list_pluck( $rows, 'post_id' ) ) ) ), false, false );
		foreach ( $rows as $row ) {
			$list[] = array(
				'id'       => (int) $row['id'],
				'name'     => (string) $row['name'],
				'duration' => (int) $row['duration'],
				'price'    => self::price_text( $row ),
				'group'    => (int) $row['capacity'] > 1,
				'capacity' => max( 1, (int) $row['capacity'] ),
				'kind'     => self::kind( $row ),
			);
		}
		return $list;
	}

	/**
	 * What the booking form calls a service (4.0.0-d): a tour and its departures (a departure
	 * of several days, or a tour page linked to the service) are booked as a "booking"; any
	 * other service keeps the appointment's texts. A tour is paid as a stay is
	 * (ARNSMESU_Bookings_Payments::kind_of()).
	 *
	 * @param array $service Service row.
	 * @return string tour or appointment.
	 */
	public static function kind( array $service ) {
		if ( ARNSMESU_Bookings_Classes::departure( $service )['days'] > 1 ) {
			return 'tour';
		}
		return (int) $service['post_id'] && self::TOUR_POST_TYPE === get_post_type( (int) $service['post_id'] ) ? 'tour' : 'appointment';
	}

	/**
	 * A service's price as the store writes it, while payments are active.
	 *
	 * @param array $service Service row.
	 * @return string
	 */
	private static function price_text( array $service ) {
		if ( (float) $service['price'] <= 0 || ! ARNSMESU_Bookings_Payments::active() || ! function_exists( 'wc_price' ) ) {
			return '';
		}
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( (float) $service['price'] ) ), ENT_QUOTES, 'UTF-8' ) );
	}

	/* Slots ---------------------------------------------------------------------- */

	/**
	 * Free times of a service, by local day (the testable part of rest_slots()).
	 *
	 * @param array $input service, from, to.
	 * @return array{status:int,body:array}
	 */
	public static function slots( array $input ) {
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return self::answer( 'unavailable', 503 );
		}
		$service = ARNSMESU_Bookings_Availability::service( isset( $input['service'] ) && is_scalar( $input['service'] ) ? absint( $input['service'] ) : 0 );
		if ( null === $service ) {
			return self::answer( 'service', 404 );
		}

		$zone  = ARNSMESU_Bookings_Calendar::zone();
		$today = ( new DateTimeImmutable( 'now', $zone ) )->format( 'Y-m-d' );
		$last  = ARNSMESU_Bookings_Availability::last_date( $service, $zone );
		$from  = self::date( isset( $input['from'] ) ? $input['from'] : '', $zone );
		$to    = self::date( isset( $input['to'] ) ? $input['to'] : '', $zone );
		if ( false === $from || false === $to ) {
			return self::answer( 'dates', 400 );
		}
		$from = null === $from ? $today : $from;
		$to   = null === $to ? self::add_days( $from, self::DEFAULT_DAYS - 1, $zone ) : $to;
		if ( $to < $from || self::add_days( $from, self::MAX_DAYS - 1, $zone ) < $to ) {
			return self::answer( 'dates', 400 );
		}
		// Days that have passed or lie beyond the booking window have no times.
		$from = max( $from, $today );
		$to   = min( $to, $last );

		$days = array();
		if ( $from <= $to ) {
			foreach ( ARNSMESU_Bookings_Availability::slots( $service, $from, $to ) as $slot ) {
				$date = substr( $slot['local'], 0, 10 );
				if ( ! isset( $days[ $date ] ) ) {
					$days[ $date ] = array(
						'date'  => $date,
						/* translators: Date format of a day in the booking form's list of days, see https://www.php.net/manual/datetime.format.php */
						'label' => wp_date( _x( 'D j M', 'booking form day', 'arn-smart-site-utilities-for-elementor' ), $slot['start'], $zone ),
						'slots' => array(),
					);
				}
				$days[ $date ]['slots'][] = array(
					'start' => (int) $slot['start'],
					'time'  => substr( $slot['local'], 11, 5 ),
					'label' => wp_date( (string) get_option( 'time_format' ), $slot['start'], $zone ),
					'seats' => (int) $slot['seats'],
				);
			}
		}
		ksort( $days );

		$later   = self::add_days( $to, 1, $zone );
		$earlier = self::add_days( $from, -self::DEFAULT_DAYS, $zone );
		// After dates without a free time, the first day that has one (the form's "first free day"),
		// looked for over at most FIRST_FREE_DAYS days so that a public request does bounded work.
		$next     = '';
		$searched = null;
		if ( ! $days && $later <= $last ) {
			$until = min( self::add_days( $later, self::FIRST_FREE_DAYS - 1, $zone ), $last );
			$next  = self::first_free_day( $service, $later, $until, $zone );
			if ( '' === $next ) {
				$after    = self::add_days( $until, 1, $zone );
				$searched = array(
					'date'  => $until,
					'label' => self::day_label( $until, $zone ),
					'after' => $after <= $last ? $after : '',
				);
			}
		}
		if ( '' !== $next ) {
			$next = array(
				'date'  => $next,
				'label' => self::day_label( $next, $zone ),
			);
		}
		return array(
			'status' => 200,
			'body'   => array(
				'ok'       => true,
				'zone'     => $zone->getName(),
				'from'     => $from,
				'to'       => $to,
				'earlier'  => $from > $today ? max( $today, $earlier ) : '',
				'later'    => $later <= $last ? $later : '',
				'next'     => '' === $next ? null : $next,
				'searched' => $searched,
				'days'     => array_values( $days ),
			),
		);
	}

	/**
	 * A local date as the booking form's list of days names it.
	 *
	 * @param string       $date Local date, Y-m-d.
	 * @param DateTimeZone $zone Time zone of the date.
	 * @return string
	 */
	private static function day_label( $date, DateTimeZone $zone ) {
		/* translators: Date format of a day in the booking form's list of days, see https://www.php.net/manual/datetime.format.php */
		return wp_date( _x( 'D j M', 'booking form day', 'arn-smart-site-utilities-for-elementor' ), DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' 12:00', $zone )->getTimestamp(), $zone );
	}

	/**
	 * The first local date with a free time, searched MAX_DAYS days at a time up to $last.
	 *
	 * @param array        $service Service row.
	 * @param string       $from    First local date to search, Y-m-d.
	 * @param string       $last    Last local date to search, Y-m-d (the caller keeps it within FIRST_FREE_DAYS).
	 * @param DateTimeZone $zone    Time zone of the dates.
	 * @return string Y-m-d, or '' when no day up to $last has a free time.
	 */
	private static function first_free_day( array $service, $from, $last, DateTimeZone $zone ) {
		while ( $from <= $last ) {
			$to   = min( self::add_days( $from, self::MAX_DAYS - 1, $zone ), $last );
			$free = ARNSMESU_Bookings_Availability::slots( $service, $from, $to );
			if ( $free ) {
				return min(
					array_map(
						static function ( $slot ) {
							return substr( $slot['local'], 0, 10 );
						},
						$free
					)
				);
			}
			$from = self::add_days( $to, 1, $zone );
		}
		return '';
	}

	/**
	 * A local date from the request.
	 *
	 * @param mixed        $value Sent value.
	 * @param DateTimeZone $zone  Time zone.
	 * @return string|null|false Y-m-d; null when none was sent; false when it is not a date.
	 */
	private static function date( $value, DateTimeZone $zone ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return is_string( $value ) || null === $value ? null : false;
		}
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $zone );
		return ( $day && $day->format( 'Y-m-d' ) === $value ) ? $value : false;
	}

	/**
	 * A local date some days later (or earlier).
	 *
	 * @param string       $date Y-m-d.
	 * @param int          $days Days to add.
	 * @param DateTimeZone $zone Time zone.
	 * @return string Y-m-d
	 */
	private static function add_days( $date, $days, DateTimeZone $zone ) {
		return DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $zone )->modify( sprintf( '%+d days', (int) $days ) )->format( 'Y-m-d' );
	}

	/* Booking -------------------------------------------------------------------- */

	/**
	 * Checks and books one place (the testable part of rest_book()).
	 *
	 * @param array $input Request fields (see the file comment).
	 * @return array{status:int,body:array}
	 */
	public static function book( array $input ) {
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return self::answer( 'unavailable', 503 );
		}
		if ( ! self::rate_ok() ) {
			return self::answer( 'rate', 429 );
		}
		if ( self::is_spam( $input ) ) {
			return self::answer( 'rejected', 400 );
		}
		$service = ARNSMESU_Bookings_Availability::service( isset( $input['service'] ) && is_scalar( $input['service'] ) ? absint( $input['service'] ) : 0 );
		if ( null === $service ) {
			return self::answer( 'service', 404 );
		}
		// A tour's answers speak of a booking, not an appointment.
		$kind = self::kind( $service );

		$checked = self::details( $input );
		$values  = $checked['values'];
		$errors  = $checked['errors'];
		$start   = isset( $input['start'] ) && is_scalar( $input['start'] ) && ctype_digit( (string) $input['start'] ) ? (int) $input['start'] : 0;
		if ( $start <= 0 ) {
			$errors['start'] = self::message( 'start' );
		}
		// The people of a group service (its price each); one seat for a service of one person.
		$seats    = 1;
		$capacity = max( 1, (int) $service['capacity'] );
		if ( $capacity > 1 && isset( $input['seats'] ) && is_scalar( $input['seats'] ) && '' !== (string) $input['seats'] ) {
			$seats = is_numeric( $input['seats'] ) ? (int) $input['seats'] : 0;
			if ( $seats < 1 || $seats > $capacity ) {
				/* translators: %d: most people one booking may bring. */
				$errors['seats'] = sprintf( __( 'Choose from 1 to %d people.', 'arn-smart-site-utilities-for-elementor' ), $capacity );
			}
		}
		if ( $errors ) {
			return self::answer( 'invalid', 400, array( 'errors' => $errors ) );
		}

		if ( ! self::rate_take() ) {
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

		$paid   = ARNSMESU_Bookings_Payments::active() && (float) $service['price'] > 0;
		$placed = self::place( $service, $start, $client, $paid, $context, $seats );
		if ( is_wp_error( $placed ) ) {
			// A client made by this request for a place it did not get is not kept.
			if ( ! in_array( $client, $known, true ) ) {
				self::forget_new_client( $client );
			}
			$taken = array( 'bookings_time', 'bookings_taken', 'bookings_full', 'bookings_busy', 'bookings_seats' );
			return in_array( $placed->get_error_code(), $taken, true ) ? self::answer( 'taken', 409 ) : self::answer( 'error', 500 );
		}

		self::keep_consent( $placed['attendee_id'] );
		$when = self::when( $placed['attendee_id'] );

		if ( $paid ) {
			$checkout = ARNSMESU_Bookings_Payments::purchase_url( $placed['attendee_id'] );
			if ( '' === $checkout ) {
				ARNSMESU_Bookings_Engine::release_unpaid( $placed['attendee_id'], $context );
				return self::answer( 'unavailable', 503 );
			}
			return array(
				'status' => 200,
				'body'   => array(
					'ok'           => true,
					'status'       => 'payment',
					'message'      => self::message( 'payment', $kind ),
					'when'         => $when,
					'checkout_url' => $checkout,
				),
			);
		}

		$manage = null !== ARNSMESU_Bookings_Manage::find( $placed['attendee_id'], $placed['token'] ) ? ARNSMESU_Bookings_Manage::url( $placed['attendee_id'], $placed['token'] ) : '';
		return array(
			'status' => 200,
			'body'   => array(
				'ok'         => true,
				'status'     => 'confirmed',
				'message'    => self::message( 'confirmed', $kind ),
				'when'       => $when,
				'manage_url' => $manage,
			),
		);
	}

	/**
	 * Takes the place: a seat in a group session at that start (held for its
	 * payment like a new booking when there is one to make), else a new booking
	 * on the Calendar.
	 *
	 * @param array $service Service row.
	 * @param int   $start   UTC timestamp.
	 * @param int   $client  Client.
	 * @param bool  $paid    Hold the place for its payment.
	 * @param array $context Write context.
	 * @param int   $seats   People of the place (the service's price each).
	 * @return array|WP_Error attendee_id and token.
	 */
	private static function place( array $service, $start, $client, $paid, array $context, $seats = 1 ) {
		$session = ARNSMESU_Bookings_Availability::session_at( $service, $start );
		if ( $session ) {
			return ARNSMESU_Bookings_Engine::join( $session, $client, $seats, $context, $paid );
		}
		if ( ! ARNSMESU_Bookings_Availability::free_at( $service, $start ) ) {
			return new WP_Error( 'bookings_time', __( 'This time cannot be booked.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return ARNSMESU_Bookings_Engine::reserve(
			array(
				'service_id'   => (int) $service['id'],
				'resource_ids' => array( ARNSMESU_Bookings_Calendar::id() ),
				'start'        => $start,
				'client_id'    => $client,
				'seats'        => $seats,
				'status'       => $paid ? 'pending' : 'confirmed',
				'hold'         => $paid,
			),
			$context
		);
	}

	/**
	 * Checks the visitor's details.
	 *
	 * @param array $input Request fields.
	 * @return array{values:array,errors:array<string,string>}
	 */
	public static function details( array $input ) {
		$text   = static function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
		};
		$errors = array();

		$name = $text( 'name' );
		if ( '' === $name ) {
			$errors['name'] = self::message( 'required' );
		} elseif ( mb_strlen( $name ) > 190 ) {
			$errors['name'] = self::message( 'long' );
		}
		$parts = preg_split( '/\s+/u', $name, 2 );

		$email = $text( 'email' );
		if ( '' === $email ) {
			$errors['email'] = self::message( 'required' );
		} elseif ( strlen( $email ) > 190 || ! is_email( $email ) || sanitize_email( $email ) !== $email ) {
			$errors['email'] = self::message( 'email' );
		}

		$phone = $text( 'phone' );
		if ( '' !== $phone && ( strlen( $phone ) > 40 || ! preg_match( '/^[0-9+()\-.\s\/]+$/', $phone ) || preg_match_all( '/[0-9]/', $phone ) < 3 ) ) {
			$errors['phone'] = self::message( 'phone' );
		}

		$consent = isset( $input['consent'] ) && is_scalar( $input['consent'] ) && in_array( strtolower( (string) $input['consent'] ), array( '1', 'on', 'yes', 'true' ), true );
		if ( ! $consent ) {
			$errors['consent'] = self::message( 'consent' );
		}

		return array(
			'values' => array(
				'first_name' => isset( $parts[0] ) ? $parts[0] : '',
				'last_name'  => isset( $parts[1] ) ? $parts[1] : '',
				'email'      => strtolower( $email ),
				'phone'      => $phone,
			),
			'errors' => $errors,
		);
	}

	/**
	 * Why a request is not a person's booking: the honeypot is filled, or it was
	 * sent faster than the shortest time (or without the form's timer).
	 *
	 * @param array $input Request fields.
	 * @return bool
	 */
	public static function is_spam( array $input ) {
		$trap = isset( $input[ self::HONEYPOT ] ) ? $input[ self::HONEYPOT ] : '';
		if ( ! is_scalar( $trap ) || '' !== trim( (string) $trap ) ) {
			return true;
		}
		$elapsed = isset( $input['elapsed'] ) && is_numeric( $input['elapsed'] ) ? (float) $input['elapsed'] : -1;
		return $elapsed < self::MIN_SECONDS;
	}

	/**
	 * Stores the time of the privacy consent with the place.
	 *
	 * @param int $attendee_id Attendee.
	 */
	public static function keep_consent( $attendee_id ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'attendees' ),
			array(
				'consent_gmt' => gmdate( 'Y-m-d H:i:s' ),
				'updated_gmt' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $attendee_id )
		);
	}

	/**
	 * Removes a client this request made when it got no place (only while no place uses it).
	 *
	 * @param int $client_id Client.
	 */
	public static function forget_new_client( $client_id ) {
		global $wpdb;
		$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE client_id = %d', ARNSMESU_Bookings_Schema::table( 'attendees' ), (int) $client_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $used ) {
			$wpdb->delete( ARNSMESU_Bookings_Schema::table( 'clients' ), array( 'id' => (int) $client_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
	}

	/**
	 * The local date and time of a place, as the site writes them.
	 *
	 * @param int $attendee_id Attendee.
	 * @return string
	 */
	private static function when( $attendee_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT b.start_utc, b.timezone FROM %i a INNER JOIN %i b ON b.id = a.booking_id WHERE a.id = %d', ARNSMESU_Bookings_Schema::table( 'attendees' ), ARNSMESU_Bookings_Schema::table( 'bookings' ), (int) $attendee_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		if ( ! $row ) {
			return '';
		}
		$zone = ARNSMESU_Bookings_Time::zone( (string) $row['timezone'] );
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $row['start_utc'] . ' UTC' ), null === $zone ? wp_timezone() : $zone );
	}

	/* Rate limit ------------------------------------------------------------------- */

	/**
	 * Name of the sender's count: a keyed hash of the address (never the address),
	 * of its /64 network for IPv6 (one connection holds a whole network and may
	 * take a new address for every request), or the shared count.
	 *
	 * @return string
	 */
	private static function rate_key() {
		$ip = ARNSMESU_Forms::client_ip();
		return 'arnsmesu_bk_rate_' . ( '' === $ip ? 'shared' : substr( ARNSMESU_Site_Key::hash( 'bookings-address', ARNSMESU_Forms::rate_network( $ip ) ), 0, 32 ) );
	}

	/**
	 * Bookings a count may attempt within RATE_WINDOW.
	 *
	 * @param string $key Count (rate_key()).
	 * @return int
	 */
	private static function rate_limit( $key ) {
		return 'arnsmesu_bk_rate_shared' === $key ? self::RATE_LIMIT * self::SHARED_FACTOR : self::RATE_LIMIT;
	}

	/** Whether the sender may attempt another booking (a quick read before the checks; rate_take() decides). */
	public static function rate_ok() {
		global $wpdb;
		$key  = self::rate_key();
		$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE name LIKE %s AND expires_gmt >= %s', ARNSMESU_Bookings_Schema::table( 'locks' ), $wpdb->esc_like( $key . ':' ) . '%', gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; counts change with every request.
		return $used < self::rate_limit( $key );
	}

	/**
	 * Counts one booking attempt of the sender: it takes one of the count's
	 * slots, rows of the locks table claimed with INSERT IGNORE that are free
	 * again RATE_WINDOW seconds later, so requests that come at the same moment
	 * cannot pass the limit together.
	 *
	 * @return bool Whether the attempt is within the limit.
	 */
	public static function rate_take() {
		$key = self::rate_key();
		self::forget_claims( 'arnsmesu_bk_rate_' );
		for ( $slot = 1; $slot <= self::rate_limit( $key ); $slot++ ) {
			if ( self::claim( $key . ':' . $slot, self::RATE_WINDOW ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Claims a row of the locks table for some seconds (INSERT IGNORE: of two requests only one gets it).
	 *
	 * @param string $name    Row name (at most 64 characters).
	 * @param int    $seconds Seconds until the row is free again.
	 * @return bool Whether this request claimed it.
	 */
	private static function claim( $name, $seconds ) {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( name, expires_gmt ) VALUES ( %s, %s )', ARNSMESU_Bookings_Schema::table( 'locks' ), $name, gmdate( 'Y-m-d H:i:s', time() + (int) $seconds ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the insert is the claim.
	}

	/**
	 * Removes the expired claims of one kind (rate slots).
	 *
	 * @param string $prefix Name prefix of the kind.
	 * @return void
	 */
	private static function forget_claims( $prefix ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE name LIKE %s AND expires_gmt < %s', ARNSMESU_Bookings_Schema::table( 'locks' ), $wpdb->esc_like( $prefix ) . '%', gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/* Answers ---------------------------------------------------------------------- */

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
	 * Text of an answer or a field message.
	 *
	 * @param string $code Code.
	 * @param string $kind What the service is booked as (kind()): a tour's answers speak of a booking.
	 * @return string
	 */
	private static function message( $code, $kind = 'appointment' ) {
		if ( 'tour' === $kind ) {
			switch ( $code ) {
				case 'confirmed':
					return __( 'Your booking is confirmed. We have sent the details and a link to manage it to your e-mail address.', 'arn-smart-site-utilities-for-elementor' );
				case 'payment':
					return __( 'Your place is held for 15 minutes. Please complete the payment to confirm your booking.', 'arn-smart-site-utilities-for-elementor' );
			}
		}
		switch ( $code ) {
			case 'confirmed':
				return __( 'Your appointment is booked. We have sent the details and a link to manage it to your e-mail address.', 'arn-smart-site-utilities-for-elementor' );
			case 'payment':
				return __( 'Your time is held for 15 minutes. Please complete the payment to confirm your appointment.', 'arn-smart-site-utilities-for-elementor' );
			case 'invalid':
				return __( 'Please check the marked fields.', 'arn-smart-site-utilities-for-elementor' );
			case 'rejected':
				return __( 'Your booking could not be sent. Please wait a moment and try again.', 'arn-smart-site-utilities-for-elementor' );
			case 'service':
				return __( 'This service cannot be booked online.', 'arn-smart-site-utilities-for-elementor' );
			case 'taken':
				return __( 'This time is no longer available. Please choose another time.', 'arn-smart-site-utilities-for-elementor' );
			case 'rate':
				return __( 'Too many booking attempts. Please wait a few minutes and try again.', 'arn-smart-site-utilities-for-elementor' );
			case 'unavailable':
				return __( 'Online booking is not available right now. Please try again later.', 'arn-smart-site-utilities-for-elementor' );
			case 'dates':
				return __( 'Please choose a shorter range of dates.', 'arn-smart-site-utilities-for-elementor' );
			case 'start':
				return __( 'Please choose a time.', 'arn-smart-site-utilities-for-elementor' );
			case 'required':
				return __( 'This field is required.', 'arn-smart-site-utilities-for-elementor' );
			case 'long':
				return __( 'This text is too long.', 'arn-smart-site-utilities-for-elementor' );
			case 'email':
				return __( 'Enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' );
			case 'phone':
				return __( 'Enter a valid phone number.', 'arn-smart-site-utilities-for-elementor' );
			case 'consent':
				return __( 'Please accept the privacy notice to book.', 'arn-smart-site-utilities-for-elementor' );
		}
		return __( 'The booking could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' );
	}
}
