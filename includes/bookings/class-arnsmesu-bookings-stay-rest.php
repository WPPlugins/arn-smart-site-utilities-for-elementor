<?php
/**
 * Bookings: the visitor's REST routes of stays and rentals (namespace arnsmesu/v1;
 * konaklama-d/PLAN.md d11 and d12). The answers have the shape of ARN Smart
 * Vendix's routes (ARNMRTVNDX_Bookings_Stay_Rest), so its widgets read the same
 * fields after a move. Dates are local to the unit: a night unit takes checkin
 * and checkout (Y-m-d), a day unit pickup and return (Y-m-d H:i).
 *
 *   GET  /bookings/stays            unit (night or day), dates, adults, children, kind, service
 *        { ok, unit, count, adults, children, message, results: [ { resource_id, title, kind, url, image,
 *          service_id, request, free, few, count, total, total_text, each_text } ] }
 *        One result per unit (its cheapest plan for the dates), by total. url is the unit's page with the
 *        dates and guests (ARNSMESU_Bookings_Stay_Front's address arguments), '' without a public page;
 *        image: { url, width, height, alt } or null; few: a unit of several with at most FEW_LEFT free.
 *   GET  /bookings/stays/calendar   resource, service (0: the unit's first public plan), month (Y-m;
 *                                   default this month), months (1-MAX_MONTHS), adults, children
 *        { ok, unit, zone, today, earlier, later, months: [ { month, label, days: [ { date, day, state,
 *          checkin, checkout, price_text, min } ] } ] }
 *        state: past, closed, full, few or available; checkin / checkout: a stay may start / end there.
 *   GET  /bookings/stays/quote      service, resource, dates, adults, children
 *        { ok, available, code, message, request, payment, unit, count, lines: [ { label, amount } ],
 *          total, total_text }
 *        code and message: the first reason the dates cannot be booked ('' when they can). lines is
 *        one line, the nights (or days) and their price (lines()): the night-by-night breakdown, the
 *        extras and the fees are ARN Smart Vendix's.
 *   POST /bookings/stays/book       service, resource, dates, adults, children, name, email, phone,
 *                                   consent, elapsed, arnsmesu_hp
 *        200 { ok, status: "confirmed" | "requested", message, when, manage_url }
 *        200 { ok, status: "payment", message, when, checkout_url }
 *        400 { ok: false, code: "invalid", message, errors: { field: message } }   (dates, guests, details)
 *        400 { ok: false, code: "rejected", message }   honeypot or sent too fast
 *        404 { ok: false, code: "unit", message }       no such bookable unit and plan
 *        409 { ok: false, code: "taken", message }      no unit is free (any more) for the dates
 *        429 { ok: false, code: "rate", message }
 *        503 { ok: false, code: "unavailable", message }
 *
 * Every answer carries Cache-Control: no-store; free units and prices are read
 * fresh (ARNSMESU_Bookings_Stay_Availability: a few queries per request,
 * whatever the number of units). The routes take no nonce from a visitor (the
 * widgets are on cached pages); a signed-in visitor's script sends the REST
 * nonce, so the client is linked to that account. A visitor's request never
 * makes the tables (ARNSMESU_Bookings_Schema::admin_upgrade() does).
 *
 * The booking route has the protections of the appointment route
 * (ARNSMESU_Bookings_Rest, whose checks it calls): a honeypot, the shortest
 * fill time, the rate limit per keyed hash of the address, the checked details,
 * no hint whether an e-mail address is known, a client made for a stay it did
 * not get removed again; no free-text note (this plugin does not encrypt). The
 * engine decides the last unit under its lock (ARNSMESU_Bookings_Stay::book(),
 * ARNSMESU_Bookings_Engine::reserve()). How a visitor books is the site's stay
 * mode: "book" confirms the stay, or holds it as pending for its full payment
 * while the single-price sale service takes payments and the stay has a price
 * (the answer is the checkout address); "request" writes a request held for the
 * request_hold_hours setting, never paid online.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Stay_Rest {

	const ROUTE_SEARCH   = '/bookings/stays';
	const ROUTE_CALENDAR = '/bookings/stays/calendar';
	const ROUTE_QUOTE    = '/bookings/stays/quote';
	const ROUTE_BOOK     = '/bookings/stays/book';

	/** Most months one calendar request covers (ARNSMESU_Bookings_Stay_Availability::MAX_CALENDAR_DAYS). */
	const MAX_MONTHS = 3;

	/** A unit of several identical ones shows "few left" from this many free. */
	const FEW_LEFT = 2;

	/** Most adults or children one request may name. */
	const MAX_GUESTS = 100;

	/** Engine codes of dates the visitor may not choose (the form marks the dates). */
	const DATE_CODES = array(
		'bookings_dates',
		'bookings_too_soon',
		'bookings_too_far',
		'bookings_closed',
		'bookings_no_checkin',
		'bookings_no_checkout',
		'bookings_hours',
	);

	/** Engine codes of a unit that is no longer free. */
	const TAKEN_CODES = array( 'bookings_taken', 'bookings_busy', 'bookings_time' );

	/** rest_api_init. */
	public static function register_routes() {
		$routes = array(
			self::ROUTE_SEARCH   => array( WP_REST_Server::READABLE, 'rest_search' ),
			self::ROUTE_CALENDAR => array( WP_REST_Server::READABLE, 'rest_calendar' ),
			self::ROUTE_QUOTE    => array( WP_REST_Server::READABLE, 'rest_quote' ),
			self::ROUTE_BOOK     => array( WP_REST_Server::CREATABLE, 'rest_book' ),
		);
		foreach ( $routes as $route => $handler ) {
			register_rest_route(
				ARNSMESU_Bookings_Rest::REST_NAMESPACE,
				$route,
				array(
					'methods'             => $handler[0],
					'callback'            => array( __CLASS__, $handler[1] ),
					// Public on purpose: free units and prices carry no personal data; book() does the checks.
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/* Routes --------------------------------------------------------------------- */

	/**
	 * GET stays.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_search( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		return self::respond( self::search( $request->get_params() ) );
	}

	/**
	 * GET stays/calendar.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_calendar( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		return self::respond( self::calendar( $request->get_params() ) );
	}

	/**
	 * GET stays/quote.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_quote( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		return self::respond( self::quote( $request->get_params() ) );
	}

	/**
	 * POST stays/book.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_book( WP_REST_Request $request ) {
		ARNSMESU_Forms::use_request_language( $request );
		return self::respond( self::book( $request->get_params() ) );
	}

	/* Search --------------------------------------------------------------------- */

	/**
	 * Units free for the dates and guests, one per unit with its cheapest plan (the testable part of rest_search()).
	 *
	 * @param array $input unit, checkin and checkout or pickup and return, adults, children, kind, service.
	 * @return array{status:int,body:array}
	 */
	public static function search( array $input ) {
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return self::answer( 'unavailable', 503 );
		}
		$unit  = self::unit_of( $input );
		$dates = self::dates( $input, $unit );
		if ( null === $dates ) {
			return self::answer( 'dates', 400 );
		}
		list( $adults, $children ) = self::guests( $input );

		$units = array();
		foreach ( ARNSMESU_Bookings_Stay::units( $unit ) as $row ) {
			$units[ (int) $row['id'] ] = $row;
		}
		$results = array();
		if ( $units ) {
			$offers = ARNSMESU_Bookings_Stay_Availability::search(
				array_merge(
					$dates,
					array(
						'unit'         => $unit,
						'adults'       => $adults,
						'children'     => $children,
						'service_id'   => isset( $input['service'] ) && is_scalar( $input['service'] ) ? absint( $input['service'] ) : 0,
						'resource_ids' => array_keys( $units ),
						'kind'         => isset( $input['kind'] ) && is_scalar( $input['kind'] ) ? sanitize_key( (string) $input['kind'] ) : '',
					)
				)
			);
			$posts  = array_filter( wp_list_pluck( $offers, 'post_id' ) );
			if ( $posts ) {
				_prime_post_caches( array_unique( $posts ), false, true );
			}
			foreach ( $offers as $offer ) {
				$id = (int) $offer['resource_id'];
				// Offers come by total: the first one of a unit is its cheapest plan.
				if ( isset( $results[ $id ] ) || ! isset( $units[ $id ] ) ) {
					continue;
				}
				$results[ $id ] = self::result( $offer, $units[ $id ], $dates, $adults, $children );
			}
		}
		return array(
			'status' => 200,
			'body'   => array(
				'ok'       => true,
				'unit'     => $unit,
				'count'    => $results ? reset( $results )['count'] : 0,
				'adults'   => $adults,
				'children' => $children,
				/* translators: %d: number of units free for the dates. */
				'message'  => sprintf( _n( '%d unit is free for these dates.', '%d units are free for these dates.', count( $results ), 'arn-smart-site-utilities-for-elementor' ), count( $results ) ),
				'results'  => array_values( $results ),
			),
		);
	}

	/**
	 * One unit of the search as the results list shows it.
	 *
	 * @param array $offer    ARNSMESU_Bookings_Stay_Availability::search() row.
	 * @param array $resource Resource row.
	 * @param array $dates    The dates (dates()).
	 * @param int   $adults   Adults.
	 * @param int   $children Children.
	 * @return array
	 */
	private static function result( array $offer, array $resource, array $dates, $adults, $children ) {
		$page  = self::page( (int) $offer['post_id'] );
		$count = max( 1, (int) $offer['price']['count'] );
		$total = (float) $offer['price']['total'];
		return array(
			'resource_id' => (int) $offer['resource_id'],
			// Plain text: the script writes it as text.
			'title'       => null === $page ? (string) $offer['resource'] : html_entity_decode( wp_strip_all_tags( get_the_title( $page ) ), ENT_QUOTES, 'UTF-8' ),
			'kind'        => (string) $offer['kind'],
			'url'         => null === $page ? '' : ARNSMESU_Bookings_Stay_Front::unit_url( get_permalink( $page ), $dates, $adults, $children ),
			'image'       => null === $page ? null : self::image( $page ),
			'service_id'  => (int) $offer['service_id'],
			'request'     => (bool) $offer['request'],
			'free'        => (int) $offer['free'],
			'few'         => self::few( $resource, (int) $offer['free'] ),
			'count'       => $count,
			'total'       => $total,
			'total_text'  => self::money( $total ),
			'each_text'   => self::money( round( $total / $count, 2 ) ),
		);
	}

	/**
	 * Whether a unit of several shows "few left".
	 *
	 * @param array $resource Resource row.
	 * @param int   $free     Units free.
	 * @return bool
	 */
	public static function few( array $resource, $free ) {
		return (int) $resource['quantity'] > self::FEW_LEFT && $free > 0 && $free <= self::FEW_LEFT;
	}

	/**
	 * The unit's public page.
	 *
	 * @param int $post_id Post linked to the unit.
	 * @return WP_Post|null Null when there is none or it is not published.
	 */
	public static function page( $post_id ) {
		$post = $post_id ? get_post( $post_id ) : null;
		return $post instanceof WP_Post && 'publish' === $post->post_status && '' === $post->post_password ? $post : null;
	}

	/**
	 * The featured image of a unit's page for a result card.
	 *
	 * @param WP_Post $post Page.
	 * @return array|null url, width, height, alt.
	 */
	private static function image( WP_Post $post ) {
		$id     = (int) get_post_thumbnail_id( $post );
		$source = $id ? wp_get_attachment_image_src( $id, 'medium_large' ) : false;
		if ( ! $source ) {
			return null;
		}
		return array(
			'url'    => (string) $source[0],
			'width'  => (int) $source[1],
			'height' => (int) $source[2],
			'alt'    => trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) ),
		);
	}

	/* Calendar ------------------------------------------------------------------- */

	/**
	 * Free and full dates of a unit by month (the testable part of rest_calendar()).
	 *
	 * @param array $input resource, service, month (Y-m), months, adults, children.
	 * @return array{status:int,body:array}
	 */
	public static function calendar( array $input ) {
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return self::answer( 'unavailable', 503 );
		}
		$pair = self::pair( $input );
		if ( null === $pair ) {
			return self::answer( 'unit', 404 );
		}
		list( $service, $resource ) = $pair;
		list( $adults, $children )  = self::guests( $input );

		$zone   = ARNSMESU_Bookings_Calendar::zone( $resource );
		$today  = new DateTimeImmutable( 'today', $zone );
		$first  = $today->modify( 'first day of this month' );
		$last   = DateTimeImmutable::createFromFormat( '!Y-m-d', ARNSMESU_Bookings_Availability::last_date( $service, $zone ), $zone )->modify( 'first day of this month' );
		$months = isset( $input['months'] ) && is_numeric( $input['months'] ) ? max( 1, min( self::MAX_MONTHS, (int) $input['months'] ) ) : 1;
		$month  = isset( $input['month'] ) && is_string( $input['month'] ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $input['month'] . '-01', $zone ) : false;
		if ( isset( $input['month'] ) && '' !== $input['month'] && ( ! $month || $month->format( 'Y-m' ) !== $input['month'] ) ) {
			return self::answer( 'dates', 400 );
		}
		$month = $month ? max( $first, min( $last, $month ) ) : $first;
		$end   = $month->modify( '+' . ( $months - 1 ) . ' months' )->modify( 'last day of this month' );

		$days = ARNSMESU_Bookings_Stay_Availability::calendar( $service, $resource, $month->format( 'Y-m-d' ), $end->format( 'Y-m-d' ), $adults, $children );
		if ( is_wp_error( $days ) ) {
			return self::answer( 'dates', 400 );
		}
		$list = array();
		foreach ( $days as $date => $row ) {
			$key = substr( $date, 0, 7 );
			if ( ! isset( $list[ $key ] ) ) {
				$list[ $key ] = array(
					'month' => $key,
					/* translators: Date format of a month heading in the availability calendar, see https://www.php.net/manual/datetime.format.php */
					'label' => wp_date( _x( 'F Y', 'availability calendar month', 'arn-smart-site-utilities-for-elementor' ), DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $zone )->getTimestamp(), $zone ),
					'days'  => array(),
				);
			}
			$state                  = self::state( $row, $resource, $date < $today->format( 'Y-m-d' ) );
			$open                   = in_array( $state, array( 'available', 'few' ), true );
			$list[ $key ]['days'][] = array(
				'date'       => $date,
				'day'        => (int) substr( $date, 8, 2 ),
				'state'      => $state,
				'checkin'    => 'past' !== $state && (bool) $row['checkin'],
				'checkout'   => 'past' !== $state && (bool) $row['checkout'],
				'price_text' => $open && (float) $row['price'] > 0 ? self::money( (float) $row['price'] ) : '',
				'min'        => (int) $row['min'],
			);
		}
		$before = $month->modify( '-' . $months . ' months' );
		$after  = $month->modify( '+' . $months . ' months' );
		return array(
			'status' => 200,
			'body'   => array(
				'ok'      => true,
				'unit'    => (string) $service['unit'],
				'zone'    => $zone->getName(),
				'today'   => $today->format( 'Y-m-d' ),
				'earlier' => $month > $first ? max( $first, $before )->format( 'Y-m' ) : '',
				'later'   => $after <= $last ? $after->format( 'Y-m' ) : '',
				'months'  => array_values( $list ),
			),
		);
	}

	/**
	 * What a calendar date shows.
	 *
	 * @param array $row      ARNSMESU_Bookings_Stay_Availability::calendar() row.
	 * @param array $resource Resource row.
	 * @param bool  $past     The date has passed.
	 * @return string past, closed, full, few or available.
	 */
	private static function state( array $row, array $resource, $past ) {
		if ( $past ) {
			return 'past';
		}
		if ( $row['closed'] ) {
			return 'closed';
		}
		if ( (int) $row['free'] < 1 ) {
			return 'full';
		}
		return self::few( $resource, (int) $row['free'] ) ? 'few' : 'available';
	}

	/* Quote ---------------------------------------------------------------------- */

	/**
	 * Whether the dates can be booked and their price (the testable part of rest_quote()).
	 *
	 * @param array $input service, resource, dates, adults, children.
	 * @return array{status:int,body:array}
	 */
	public static function quote( array $input ) {
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return self::answer( 'unavailable', 503 );
		}
		$pair = self::pair( $input );
		if ( null === $pair ) {
			return self::answer( 'unit', 404 );
		}
		list( $service, $resource ) = $pair;
		$quote                      = self::engine_quote( $service, $resource, $input );
		if ( is_wp_error( $quote ) ) {
			return self::refusal( $quote );
		}
		$price   = $quote['price'];
		$request = 'request' === ARNSMESU_Bookings_Stay::mode();
		return array(
			'status' => 200,
			'body'   => array(
				'ok'         => true,
				'available'  => (bool) $quote['available'],
				'code'       => (string) $quote['code'],
				'message'    => 'bookings_taken' === $quote['code'] ? self::message( 'taken' ) : (string) $quote['message'],
				'request'    => $request,
				'payment'    => ! $request && $price['total'] > 0 && ARNSMESU_Bookings_Payments::active(),
				'unit'       => (string) $price['unit'],
				'count'      => (int) $price['count'],
				'lines'      => self::lines( $price ),
				'total'      => (float) $price['total'],
				'total_text' => self::money( (float) $price['total'] ),
			),
		);
	}

	/**
	 * The lines of a price as text: one line, the nights (or days) and their
	 * price. This plugin prices a stay with a base and a weekend price only;
	 * the night-by-night breakdown, the extras and the fees are ARN Smart
	 * Vendix's (ARNMRTVNDX_Bookings_Stay_Rest::breakdown()).
	 *
	 * @param array $price ARNSMESU_Bookings_Stay::price(): unit, count, total.
	 * @return array[] label and amount (plain text, the store's money format).
	 */
	public static function lines( array $price ) {
		return array(
			array(
				'label'  => self::length( isset( $price['unit'] ) ? (string) $price['unit'] : 'night', isset( $price['count'] ) ? (int) $price['count'] : 1 ),
				'amount' => self::money( isset( $price['total'] ) ? (float) $price['total'] : 0.0 ),
			),
		);
	}

	/* Booking -------------------------------------------------------------------- */

	/**
	 * Checks and books one stay or rental (the testable part of rest_book()).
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
		$pair = self::pair( $input );
		if ( null === $pair ) {
			return self::answer( 'unit', 404 );
		}
		list( $service, $resource ) = $pair;
		$quote                      = self::engine_quote( $service, $resource, $input );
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

		list( $adults, $children ) = self::guests( $input );
		$made                      = ARNSMESU_Bookings_Stay::book(
			array_merge(
				self::dates( $input, (string) $service['unit'] ),
				array(
					'service_id'  => (int) $service['id'],
					'resource_id' => (int) $resource['id'],
					'adults'      => $adults,
					'children'    => $children,
					'client_id'   => (int) $client,
				)
			),
			$context
		);
		if ( is_wp_error( $made ) ) {
			// A client made by this request for a stay it did not get is not kept.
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
		$when = self::when( $made['range'] );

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
			$module = ARNSMESU_Bookings_Stay::module();
			$hours  = max( 1, min( 168, (int) $module['request_hold_hours'] ) );
			/* translators: %d: hours the requested dates are held. */
			$message = sprintf( _n( 'Your request has been sent. Nothing is booked or charged yet: we will answer by e-mail, and nobody else can book these dates for the next %d hour.', 'Your request has been sent. Nothing is booked or charged yet: we will answer by e-mail, and nobody else can book these dates for the next %d hours.', $hours, 'arn-smart-site-utilities-for-elementor' ), $hours );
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

	/**
	 * The form field an engine code belongs to.
	 *
	 * @param string $code Engine code.
	 * @return string dates or guests.
	 */
	private static function field_of( $code ) {
		return 'bookings_guests' === $code ? 'guests' : 'dates';
	}

	/**
	 * The dates and length of a stay as the site writes them.
	 *
	 * @param array $range ARNSMESU_Bookings_Stay_Availability::range().
	 * @return string
	 */
	public static function when( array $range ) {
		$night  = 'night' === $range['unit'];
		$format = $night ? get_option( 'date_format' ) : get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		/* translators: 1: check-in or pickup, 2: check-out or return, 3: number of nights or days. */
		return sprintf( __( '%1$s – %2$s (%3$s)', 'arn-smart-site-utilities-for-elementor' ), mysql2date( $format, $range['start_local'] . ':00' ), mysql2date( $format, $range['end_local'] . ':00' ), self::length( $range['unit'], $range['count'] ) );
	}

	/**
	 * The length of a stay or a rental as text.
	 *
	 * @param string $unit  night or day.
	 * @param int    $count Nights or days.
	 * @return string "3 nights", "1 day".
	 */
	public static function length( $unit, $count ) {
		$count = max( 1, (int) $count );
		return 'day' === $unit
			/* translators: %d: number of days. */
			? sprintf( _n( '%d day', '%d days', $count, 'arn-smart-site-utilities-for-elementor' ), $count )
			/* translators: %d: number of nights. */
			: sprintf( _n( '%d night', '%d nights', $count, 'arn-smart-site-utilities-for-elementor' ), $count );
	}

	/**
	 * An amount as the store writes it (WooCommerce's format), else with two decimals.
	 *
	 * @param float $amount Amount.
	 * @return string Plain text.
	 */
	public static function money( $amount ) {
		if ( function_exists( 'wc_price' ) ) {
			return trim( html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' ) );
		}
		return number_format_i18n( (float) $amount, 2 );
	}

	/* Request values ------------------------------------------------------------- */

	/**
	 * The plan and the unit of a request: a public plan of an active unit (the unit's first public plan when none is named).
	 *
	 * @param array $input Request fields: resource, service.
	 * @return array|null array( service row, resource row ).
	 */
	private static function pair( array $input ) {
		$resource_id = isset( $input['resource'] ) && is_scalar( $input['resource'] ) ? absint( $input['resource'] ) : 0;
		$service_id  = isset( $input['service'] ) && is_scalar( $input['service'] ) ? absint( $input['service'] ) : 0;
		$resource    = $resource_id ? ARNSMESU_Bookings_Catalog::resource( $resource_id ) : null;
		if ( null === $resource || 'active' !== $resource['status'] ) {
			return null;
		}
		foreach ( ARNSMESU_Bookings_Stay::plans( $resource_id ) as $plan ) {
			if ( ( ! $service_id || (int) $plan['id'] === $service_id ) && in_array( (string) $resource['kind'], ARNSMESU_Bookings_Catalog::kinds_for_unit( (string) $plan['unit'] ), true ) ) {
				return array( $plan, $resource );
			}
		}
		return null;
	}

	/**
	 * The engine's quote for a visitor.
	 *
	 * @param array $service  Service row.
	 * @param array $resource Resource row.
	 * @param array $input    Request fields.
	 * @return array|WP_Error ARNSMESU_Bookings_Stay::quote().
	 */
	private static function engine_quote( array $service, array $resource, array $input ) {
		$dates = self::dates( $input, (string) $service['unit'] );
		if ( null === $dates ) {
			return new WP_Error( 'bookings_dates', __( 'Please choose valid dates.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		list( $adults, $children ) = self::guests( $input );
		return ARNSMESU_Bookings_Stay::quote(
			array_merge(
				$dates,
				array(
					'service_id'  => (int) $service['id'],
					'resource_id' => (int) $resource['id'],
					'adults'      => $adults,
					'children'    => $children,
					'source'      => 'front',
				)
			)
		);
	}

	/**
	 * The answer to an engine error of a quote.
	 *
	 * @param WP_Error $error Error.
	 * @return array{status:int,body:array}
	 */
	private static function refusal( WP_Error $error ) {
		if ( in_array( $error->get_error_code(), array( 'bookings_service', 'bookings_resource' ), true ) ) {
			return self::answer( 'unit', 404 );
		}
		if ( 'bookings_dates' === $error->get_error_code() ) {
			return self::answer( 'invalid', 400, array( 'errors' => array( 'dates' => $error->get_error_message() ) ) );
		}
		return self::answer( 'unavailable', 503 );
	}

	/**
	 * The unit of a request.
	 *
	 * @param array $input Request fields.
	 * @return string night or day.
	 */
	private static function unit_of( array $input ) {
		return isset( $input['unit'] ) && 'day' === $input['unit'] ? 'day' : 'night';
	}

	/**
	 * The dates of a request in the engine's keys: checkin and checkout (Y-m-d)
	 * for a night unit, pickup and return (Y-m-d H:i) for a day unit. Their order
	 * and the unit's rules are the engine's checks.
	 *
	 * @param array  $input Request fields.
	 * @param string $unit  night or day.
	 * @return array|null Null when a date is missing or malformed.
	 */
	private static function dates( array $input, $unit ) {
		$keys    = 'day' === $unit ? array( 'pickup', 'return' ) : array( 'checkin', 'checkout' );
		$pattern = 'day' === $unit ? '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/' : '/^\d{4}-\d{2}-\d{2}$/';
		$dates   = array();
		foreach ( $keys as $key ) {
			$value = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? trim( $input[ $key ] ) : '';
			if ( ! preg_match( $pattern, $value ) ) {
				return null;
			}
			$dates[ $key ] = $value;
		}
		return $dates;
	}

	/**
	 * Adults (at least 1) and children of a request.
	 *
	 * @param array $input Request fields.
	 * @return int[] array( adults, children ).
	 */
	private static function guests( array $input ) {
		$adults   = isset( $input['adults'] ) && is_scalar( $input['adults'] ) && is_numeric( $input['adults'] ) ? (int) $input['adults'] : 1;
		$children = isset( $input['children'] ) && is_scalar( $input['children'] ) && is_numeric( $input['children'] ) ? (int) $input['children'] : 0;
		return array( max( 1, min( self::MAX_GUESTS, $adults ) ), max( 0, min( self::MAX_GUESTS, $children ) ) );
	}

	/* Answers -------------------------------------------------------------------- */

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
				return __( 'Your booking is confirmed. We have sent the details and a link to manage it to your e-mail address.', 'arn-smart-site-utilities-for-elementor' );
			case 'payment':
				/* translators: %d: minutes the dates are held for the payment. */
				return sprintf( __( 'These dates are held for you for %d minutes. Please complete the payment to confirm your booking.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Engine::HOLD_MINUTES );
			case 'invalid':
				return __( 'Please check the marked fields.', 'arn-smart-site-utilities-for-elementor' );
			case 'rejected':
				return __( 'Your booking could not be sent. Please wait a moment and try again.', 'arn-smart-site-utilities-for-elementor' );
			case 'unit':
				return __( 'This unit cannot be booked online.', 'arn-smart-site-utilities-for-elementor' );
			case 'taken':
				return __( 'These dates are no longer available. Please choose other dates.', 'arn-smart-site-utilities-for-elementor' );
			case 'rate':
				return __( 'Too many booking attempts. Please wait a few minutes and try again.', 'arn-smart-site-utilities-for-elementor' );
			case 'unavailable':
				return __( 'Online booking is not available right now. Please try again later.', 'arn-smart-site-utilities-for-elementor' );
			case 'dates':
				return __( 'Please choose valid dates.', 'arn-smart-site-utilities-for-elementor' );
		}
		return __( 'The booking could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' );
	}
}
