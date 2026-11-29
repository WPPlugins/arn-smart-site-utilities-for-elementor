<?php
/**
 * Bookings: the public class timetable (the "ARN Class Timetable" Elementor widget,
 * ARNSMESU_Elementor_Booking_Timetable, arnsmesu-booking-timetable).
 *
 * It lists only real sessions: the ones the weekly program opened on the Calendar
 * (ARNSMESU_Bookings_Classes, ARNSMESU_Bookings_Engine::open_session(); their rows
 * carry import_source "program"), confirmed, of active public group services. Two
 * views:
 * - week: this week and next week from the site's first day of the week, seven
 *   day columns where there is room, else one day at a time with day tabs (no
 *   sideways scrolling); a class filter;
 * - today: today's sessions that have not started yet, up to a number of rows,
 *   and a link to the full timetable.
 * A session shows its class, start and end and the spaces left; a full one
 * "Full". A seat whose payment hold ran out counts as a space, and a session the
 * site's hours no longer cover (a closing day added later) is not listed, as the
 * booking form reads them (ARNSMESU_Bookings_Classes::session_open()). A session
 * stands on the day of its own wall clock (start_local in its
 * time zone), so a summer time change never moves it; the weeks and "today" are
 * the site's (wp_timezone(), start_of_week).
 *
 * Choosing a session opens a dialog with its facts and "Book this class": a link
 * to the booking page of the widget with the service and its UTC start
 * (ARNSMESU_Bookings_Front::ARG_SERVICE, ARG_START).
 * The booking widget there, with "Service from the link" on, takes the service
 * (ARNSMESU_Bookings_Front), and its script chooses that day and time once the
 * free times are in (assets/js/bookings-front.js): the session is booked through
 * the one booking flow (ARNSMESU_Bookings_Rest::book() joins it).
 *
 * Both weeks are drawn on the server: the timetable shows at the first paint, the
 * week change needs no request and the page works without JavaScript. Spaces
 * change with every booking and a page cache may keep the page, so the script
 * asks GET arnsmesu/v1/bookings/timetable?sessions=<ids> for the current spaces
 * once the page has loaded (never cached, no personal data) and updates them; a
 * session cancelled since is taken away. Nothing here is cached.
 *
 * The stylesheet and the script load only where the widget is drawn.
 *
 * Hooked by ARNSMESU_Bookings::boot() while the module is on; the widget comes with
 * ARNSMESU_Bookings::register_widgets().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Timetable {

	/** Handle of the stylesheet and the script; also the widget's name. */
	const HANDLE = 'arnsmesu-booking-timetable';

	/** Route of the current spaces (namespace ARNSMESU_Bookings_Rest::REST_NAMESPACE). */
	const ROUTE_SPACES = '/bookings/timetable';

	/** Most sessions one spaces request answers for. */
	const MAX_SESSIONS = 100;

	/** Most rows of the today view. */
	const MAX_ROWS = 50;

	/** Import source of the sessions a program opened. */
	const SOURCE = 'program';

	/** @var int Timetables drawn in this request (unique ids). */
	private static $count = 0;

	/** Hooks the route and the assets. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
	}

	/** rest_api_init: GET bookings/timetable. */
	public static function register_routes() {
		register_rest_route(
			ARNSMESU_Bookings_Rest::REST_NAMESPACE,
			self::ROUTE_SPACES,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_spaces' ),
				// Public on purpose: the spaces the timetable shows, no personal data.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * GET bookings/timetable?sessions=1,2,3: { ok, sessions: { id: { seats, state, book } } }
	 * for the sessions that are still listed (see spaces()).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_spaces( WP_REST_Request $request ) {
		$response = new WP_REST_Response(
			array(
				'ok'       => true,
				'sessions' => (object) self::spaces( self::ids( $request->get_param( 'sessions' ) ) ),
			),
			200
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** Registers the stylesheet and the script (loaded only where the widget is drawn). */
	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/bookings-timetable.css', array(), ARNSMESU_VERSION );
		wp_register_script( self::HANDLE, ARNSMESU_URL . 'assets/js/bookings-timetable.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuTimetable',
			array(
				'spaces' => ARNSMESU_Forms::language_url( rest_url( ARNSMESU_Bookings_Rest::REST_NAMESPACE . self::ROUTE_SPACES ) ),
				'chunk'  => self::MAX_SESSIONS,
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
	 * The widget's texts and their defaults. {n}, {class}, {day}, {start} and {end} are
	 * filled in. The keys are the ones of ARN Smart Vendix's timetable.
	 *
	 * @return array<string,string>
	 */
	public static function default_texts() {
		return array(
			'this_week'          => __( 'This week', 'arn-smart-site-utilities-for-elementor' ),
			'next_week'          => __( 'Next week', 'arn-smart-site-utilities-for-elementor' ),
			'class_filter_label' => __( 'Class', 'arn-smart-site-utilities-for-elementor' ),
			'all_classes'        => __( 'All classes', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: Spaces left in a class; {n} is the number, keep it as it is. */
			'spaces'             => __( '{n} spaces', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: One space left in a class; {n} is the number, keep it as it is. */
			'spaces_one'         => __( '{n} space', 'arn-smart-site-utilities-for-elementor' ),
			'full_text'          => __( 'Full', 'arn-smart-site-utilities-for-elementor' ),
			'past_text'          => __( 'Finished', 'arn-smart-site-utilities-for-elementor' ),
			'dialog_button'      => __( 'Book this class', 'arn-smart-site-utilities-for-elementor' ),
			'dialog_payment'     => __( 'Pays for one class.', 'arn-smart-site-utilities-for-elementor' ),
			'closed_text'        => __( 'Online booking for this class has closed.', 'arn-smart-site-utilities-for-elementor' ),
			'close_text'         => __( 'Close', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: Text a screen reader reads for a class; keep the words in braces as they are. */
			'screen_reader_row'  => __( '{class}, {day} {start} to {end}, {n} spaces left.', 'arn-smart-site-utilities-for-elementor' ),
			'empty'              => __( 'No classes match. Choose another class.', 'arn-smart-site-utilities-for-elementor' ),
			'empty_day'          => __( 'No classes on this day.', 'arn-smart-site-utilities-for-elementor' ),
			'empty_today'        => __( 'No classes today. See the full week.', 'arn-smart-site-utilities-for-elementor' ),
			'link_text'          => __( 'Full week', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/* Output ----------------------------------------------------------------------------------- */

	/**
	 * The timetable as HTML; output() prints it.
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
	 * Prints the timetable (the Elementor widget); the template escapes every value.
	 *
	 * @param array $args {
	 *     @type string $view      week or today.
	 *     @type int    $max_rows  Rows of the today view.
	 *     @type array  $link      Link of the today view (url, is_external, nofollow).
	 *     @type string $book_page Address of the page with the booking form ('' for none: no book button).
	 *     @type array  $texts     Texts over default_texts() (an empty text keeps the default).
	 *     @type int    $now       UTC timestamp (tests; default now).
	 * }
	 * @return void
	 */
	public static function output( array $args ) {
		$args  = array_merge(
			array(
				'view'      => 'week',
				'max_rows'  => 6,
				'link'      => array(),
				'book_page' => '',
				'texts'     => array(),
				'now'       => null,
			),
			$args
		);
		$now   = null === $args['now'] ? time() : (int) $args['now'];
		$view  = 'today' === $args['view'] ? 'today' : 'week';
		$texts = self::default_texts();
		foreach ( $texts as $key => $default ) {
			if ( isset( $args['texts'][ $key ] ) && is_scalar( $args['texts'][ $key ] ) && '' !== trim( (string) $args['texts'][ $key ] ) ) {
				$texts[ $key ] = (string) $args['texts'][ $key ];
			}
		}
		if ( ! ARNSMESU_Bookings_Schema::ready() || ! ARNSMESU_Bookings_Calendar::id() ) {
			// Visitors see nothing; an editor sees why the timetable is missing.
			if ( current_user_can( 'edit_posts' ) ) {
				echo '<p class="arnsmesu-timetable__notice">' . esc_html__( 'Class timetable: the appointment calendar is not set up yet.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			}
			return;
		}

		self::enqueue();
		++self::$count;
		$book_page = esc_url_raw( (string) $args['book_page'] );
		$today     = self::today( $now );

		$arnsmesu_timetable = array(
			'id'       => 'arnsmesu-timetable-' . self::$count,
			'view'     => $view,
			'texts'    => $texts,
			'today'    => $today,
			'weeks'    => array(),
			'sessions' => array(),
			'classes'  => array(),
			'link'     => self::link( $args['link'], $texts['link_text'] ),
			// The editor's hint when the dialog cannot offer the booking ('' for visitors).
			'notice'   => '' === $book_page && current_user_can( 'edit_posts' ) ? __( 'Class timetable: choose the booking page in the widget to offer "Book this class".', 'arn-smart-site-utilities-for-elementor' ) : '',
		);

		if ( 'today' === $view ) {
			$rows = array();
			foreach ( self::sessions( $today, $today, $now ) as $session ) {
				if ( 'past' !== $session['state'] ) {
					$rows[] = self::display( $session, $texts, $book_page );
				}
			}
			$arnsmesu_timetable['sessions'] = array_slice( $rows, 0, max( 1, min( self::MAX_ROWS, (int) $args['max_rows'] ) ) );
		} else {
			foreach ( array( 0, 1 ) as $offset ) {
				$dates    = self::week_dates( $offset, $now );
				$by_day   = array_fill_keys( $dates, array() );
				$sessions = self::sessions( reset( $dates ), end( $dates ), $now );
				foreach ( $sessions as $session ) {
					$by_day[ $session['date'] ][] = self::display( $session, $texts, $book_page );
					$arnsmesu_timetable['classes'][ $session['service'] ] = $session['class'];
				}
				$days = array();
				foreach ( $by_day as $date => $list ) {
					$days[] = array(
						'date'     => $date,
						/* translators: Day of a timetable column, see https://www.php.net/manual/datetime.format.php */
						'title'    => self::date_label( $date, _x( 'l', 'timetable day', 'arn-smart-site-utilities-for-elementor' ) ),
						/* translators: Date under the day of a timetable column, see https://www.php.net/manual/datetime.format.php */
						'label'    => self::date_label( $date, _x( 'j M', 'timetable date', 'arn-smart-site-utilities-for-elementor' ) ),
						/* translators: Day on a timetable day tab, see https://www.php.net/manual/datetime.format.php */
						'short'    => self::date_label( $date, _x( 'D', 'timetable day tab', 'arn-smart-site-utilities-for-elementor' ) ),
						'number'   => self::date_label( $date, 'j' ),
						'sessions' => $list,
					);
				}
				$arnsmesu_timetable['weeks'][] = array(
					'title'    => 0 === $offset ? $texts['this_week'] : $texts['next_week'],
					'days'     => $days,
					// The day a narrow timetable shows first: today in this week, else the first day.
					'selected' => 0 === $offset && in_array( $today, $dates, true ) ? $today : reset( $dates ),
					'count'    => count( $sessions ),
				);
			}
			asort( $arnsmesu_timetable['classes'], SORT_NATURAL | SORT_FLAG_CASE );
		}

		include dirname( __DIR__, 2 ) . '/templates/bookings/timetable.php';
	}

	/* Sessions --------------------------------------------------------------------------------- */

	/**
	 * The program's sessions on local dates, by their local start.
	 *
	 * @param string $from First local date, Y-m-d.
	 * @param string $to   Last local date, Y-m-d (inclusive).
	 * @param int    $now  UTC timestamp.
	 * @return array[] See prepare().
	 */
	public static function sessions( $from, $to, $now ) {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() || ! self::is_date( $from ) || ! self::is_date( $to ) || $to < $from ) {
			return array();
		}
		$after = self::add_days( $to, 1 );
		$query = self::query( (int) $now );
		// The UTC start narrows the rows on its index (a day either side covers every time zone); the local start decides the day.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; spaces change with every booking.
			$wpdb->prepare(
				$query['sql'] . ' AND b.start_utc >= %s AND b.start_utc < %s AND b.start_local >= %s AND b.start_local < %s ORDER BY b.start_local ASC, s.name ASC, b.id ASC', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- query() holds placeholders only.
				array_merge(
					$query['values'],
					array(
						self::add_days( $from, -1 ) . ' 00:00:00',
						self::add_days( $after, 1 ) . ' 00:00:00',
						$from . ' 00:00:00',
						$after . ' 00:00:00',
					)
				)
			),
			ARRAY_A
		);
		return self::prepare( (array) $rows, (int) $now );
	}

	/**
	 * The current spaces of sessions that are still listed (a cancelled one is left out).
	 *
	 * @param int[]    $ids Session (booking) ids.
	 * @param int|null $now UTC timestamp (tests; default now).
	 * @return array<int,array> id => seats (left), state (open, full, past), book (booked online now).
	 */
	public static function spaces( array $ids, $now = null ) {
		global $wpdb;
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, self::MAX_SESSIONS );
		if ( ! $ids || ! ARNSMESU_Bookings_Schema::ready() ) {
			return array();
		}
		$now   = null === $now ? time() : (int) $now;
		$query = self::query( $now );
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; spaces change with every booking.
			$wpdb->prepare(
				$query['sql'] . " AND b.id IN ( {$marks} )", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge( $query['values'], $ids )
			),
			ARRAY_A
		);
		$spaces = array();
		foreach ( self::prepare( (array) $rows, $now ) as $session ) {
			$spaces[ $session['id'] ] = array(
				'seats' => $session['seats'],
				'state' => $session['state'],
				'book'  => $session['book'],
			);
		}
		return $spaces;
	}

	/**
	 * The local dates of a week from the site's first day of the week.
	 *
	 * @param int $offset 0 this week, 1 next week.
	 * @param int $now    UTC timestamp.
	 * @return string[] Seven Y-m-d dates.
	 */
	public static function week_dates( $offset, $now ) {
		$today = self::today( $now );
		$first = (int) get_option( 'start_of_week', 1 );
		$back  = ( (int) gmdate( 'w', self::noon( $today ) ) - $first + 7 ) % 7;
		$start = self::add_days( $today, 7 * (int) $offset - $back );
		$dates = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$dates[] = self::add_days( $start, $i );
		}
		return $dates;
	}

	/**
	 * Today's date in the site's time zone.
	 *
	 * @param int $now UTC timestamp.
	 * @return string Y-m-d
	 */
	public static function today( $now ) {
		return ( new DateTimeImmutable( '@' . (int) $now ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	}

	/**
	 * The select of the listed sessions: the program's on the Calendar, confirmed, of active
	 * public group services by the minute, with the seats left (a seat whose payment hold
	 * ran out by now counts as free, as the booking form counts it).
	 *
	 * @param int $now UTC timestamp.
	 * @return array sql (with placeholders) and values.
	 */
	private static function query( $now ) {
		return array(
			'sql'    => 'SELECT b.id, b.service_id, b.start_utc, b.end_utc, b.start_local, b.timezone,
				b.seats_capacity - b.seats_taken + COALESCE( ( SELECT SUM( a.seats ) FROM %i a WHERE a.booking_id = b.id AND a.status = %s AND a.pay_state = %s AND a.created_gmt <= %s AND ( a.seat_hold_utc IS NULL OR a.seat_hold_utc <= %s ) ), 0 ) AS seats,
				s.name, s.price, s.min_notice, s.max_ahead_days
				FROM %i b INNER JOIN %i s ON s.id = b.service_id INNER JOIN %i r ON r.booking_id = b.id AND r.resource_id = %d
				WHERE b.status = %s AND b.import_source = %s AND s.status = %s AND s.unit = %s AND s.capacity > 1 AND s.visibility = %s',
			'values' => array(
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				'booked',
				'pending',
				gmdate( 'Y-m-d H:i:s', (int) $now - ARNSMESU_Bookings_Engine::HOLD_MINUTES * MINUTE_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', (int) $now ),
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				ARNSMESU_Bookings_Schema::table( 'services' ),
				ARNSMESU_Bookings_Schema::table( 'booking_resources' ),
				ARNSMESU_Bookings_Calendar::id(),
				'confirmed',
				self::SOURCE,
				'active',
				'slot',
				'public',
			),
		);
	}

	/**
	 * Session rows with their state.
	 *
	 * A session the site's hours no longer cover (a closing day added later) is left out
	 * (ARNSMESU_Bookings_Classes::session_open()). A session is booked online now ("book")
	 * when its service can be booked by a visitor (ARNSMESU_Bookings_Availability::services()),
	 * it lies within the service's notice and days ahead, and it has a space — the same rules
	 * the booking form offers it by.
	 *
	 * @param array[] $rows Rows of query().
	 * @param int     $now  UTC timestamp.
	 * @return array[] id, service, class, start, end, date (local Y-m-d), zone, seats (left),
	 *                 state (open, full, past), book, pay (paid online).
	 */
	private static function prepare( array $rows, $now ) {
		if ( ! $rows ) {
			return array();
		}
		$bookable = array();
		foreach ( ARNSMESU_Bookings_Availability::services() as $service ) {
			$bookable[ (int) $service['id'] ] = true;
		}
		$paid  = ARNSMESU_Bookings_Payments::active();
		$hours = array();
		$list  = array();
		foreach ( $rows as $row ) {
			if ( ! ARNSMESU_Bookings_Classes::session_open( $row, $hours ) ) {
				continue;
			}
			$service_id = (int) $row['service_id'];
			$start      = (int) strtotime( $row['start_utc'] . ' UTC' );
			$seats      = max( 0, (int) $row['seats'] );
			$state      = $start <= $now ? 'past' : ( $seats > 0 ? 'open' : 'full' );
			$latest     = (int) $row['max_ahead_days'] > 0 ? $now + (int) $row['max_ahead_days'] * DAY_IN_SECONDS : PHP_INT_MAX;
			$list[]     = array(
				'id'      => (int) $row['id'],
				'service' => $service_id,
				'class'   => (string) $row['name'],
				'start'   => $start,
				'end'     => (int) strtotime( $row['end_utc'] . ' UTC' ),
				'date'    => substr( (string) $row['start_local'], 0, 10 ),
				'zone'    => self::zone( (string) $row['timezone'] ),
				'seats'   => $seats,
				'state'   => $state,
				'book'    => isset( $bookable[ $service_id ] ) && 'open' === $state && $start >= $now + (int) $row['min_notice'] * MINUTE_IN_SECONDS && $start <= $latest,
				'pay'     => $paid && (float) $row['price'] > 0,
			);
		}
		return $list;
	}

	/**
	 * A session as the template draws it.
	 *
	 * @param array  $session   See prepare().
	 * @param array  $texts     Texts.
	 * @param string $book_page Address of the booking page ('' for none).
	 * @return array The session with time, when, sr (the screen-reader text with {n} left for
	 *               the spaces) and url (the booking link, '' for none).
	 */
	private static function display( array $session, array $texts, $book_page ) {
		$format = (string) get_option( 'time_format' );
		$start  = wp_date( $format, $session['start'], $session['zone'] );
		$end    = wp_date( $format, $session['end'], $session['zone'] );
		/* translators: 1: start time, 2: end time of a class. */
		$time = sprintf( _x( '%1$s–%2$s', 'timetable time range', 'arn-smart-site-utilities-for-elementor' ), $start, $end );
		/* translators: Day of a class for screen readers and its dialog, see https://www.php.net/manual/datetime.format.php */
		$day = self::date_label( $session['date'], _x( 'l j F', 'timetable day of a class', 'arn-smart-site-utilities-for-elementor' ) );
		$url = '';
		if ( '' !== $book_page ) {
			$url = add_query_arg(
				array(
					ARNSMESU_Bookings_Front::ARG_SERVICE => $session['service'],
					ARNSMESU_Bookings_Front::ARG_START   => $session['start'],
				),
				$book_page
			);
		}
		return array_merge(
			$session,
			array(
				'time' => $time,
				/* translators: 1: day of a class, 2: its time range. */
				'when' => sprintf( _x( '%1$s · %2$s', 'timetable day and time of a class', 'arn-smart-site-utilities-for-elementor' ), $day, $time ),
				'sr'   => self::row_text(
					$texts['screen_reader_row'],
					array(
						'class' => $session['class'],
						'day'   => $day,
						'start' => $start,
						'end'   => $end,
						// The free edition has no coach or room: a text that names them drops them.
						'coach' => '',
						'room'  => '',
					)
				),
				'url'  => $url,
			)
		);
	}

	/**
	 * The screen-reader text of a session with {n} left for the spaces. A part without a
	 * value goes with its own words ("with {coach}, ", "{room}, "), so the sentence stays whole.
	 *
	 * @param string $template Text with {class}, {day}, {start}, {end}, {n} (and {coach}, {room}).
	 * @param array  $values   Values by name.
	 * @return string
	 */
	private static function row_text( $template, array $values ) {
		$pairs = array();
		foreach ( $values as $key => $value ) {
			if ( '' === $value ) {
				$template = (string) preg_replace( '/(?:\bwith\s+)?\{' . $key . '\}\s*,?\s*/u', '', $template );
				continue;
			}
			$pairs[ '{' . $key . '}' ] = $value;
		}
		// One pass: a class named with braces is not read as a part.
		return strtr( $template, $pairs );
	}

	/**
	 * The state text of a session: its spaces, full, finished.
	 *
	 * @param array $session Session (state, seats).
	 * @param array $texts   Texts.
	 * @return string
	 */
	public static function state_text( array $session, array $texts ) {
		if ( 'past' === $session['state'] ) {
			return $texts['past_text'];
		}
		if ( 'full' === $session['state'] ) {
			return $texts['full_text'];
		}
		return str_replace( '{n}', (string) (int) $session['seats'], 1 === (int) $session['seats'] ? $texts['spaces_one'] : $texts['spaces'] );
	}

	/**
	 * The full screen-reader text of a session: the row text with its spaces, then its state
	 * when it is not open (assets/js/bookings-timetable.js builds the same).
	 *
	 * @param array $session Session of display().
	 * @param array $texts   Texts.
	 * @return string
	 */
	public static function screen_reader_text( array $session, array $texts ) {
		$text = str_replace( '{n}', (string) (int) $session['seats'], $session['sr'] );
		if ( 'open' !== $session['state'] ) {
			$text .= ' ' . self::state_text( $session, $texts );
		}
		return $text;
	}

	/**
	 * The link of the today view.
	 *
	 * @param mixed  $link Elementor URL control value.
	 * @param string $text Link text.
	 * @return array url ('' for none), text, external, nofollow.
	 */
	private static function link( $link, $text ) {
		$link = is_array( $link ) ? $link : array();
		return array(
			'url'      => isset( $link['url'] ) && is_string( $link['url'] ) ? esc_url_raw( $link['url'] ) : '',
			'text'     => $text,
			'external' => ! empty( $link['is_external'] ),
			'nofollow' => ! empty( $link['nofollow'] ),
		);
	}

	/* Helpers ---------------------------------------------------------------------------------- */

	/**
	 * Session ids of a request: "1,2,3" or a list.
	 *
	 * @param mixed $value Sent value.
	 * @return int[]
	 */
	private static function ids( $value ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		$ids = array();
		foreach ( is_array( $value ) ? $value : array() as $id ) {
			if ( is_scalar( $id ) && ctype_digit( trim( (string) $id ) ) ) {
				$ids[] = (int) trim( (string) $id );
			}
		}
		return $ids;
	}

	/**
	 * A date in a format of the site's language (day and month names are translated).
	 *
	 * @param string $date   Y-m-d.
	 * @param string $format Date format.
	 * @return string
	 */
	private static function date_label( $date, $format ) {
		return wp_date( $format, self::noon( $date ), new DateTimeZone( 'UTC' ) );
	}

	/**
	 * Noon of a date in UTC (a date's weekday and name without summer time).
	 *
	 * @param string $date Y-m-d.
	 * @return int
	 */
	private static function noon( $date ) {
		return ( new DateTimeImmutable( $date . ' 12:00:00', new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	}

	/**
	 * A date some days later (or earlier).
	 *
	 * @param string $date Y-m-d.
	 * @param int    $days Days to add.
	 * @return string Y-m-d
	 */
	private static function add_days( $date, $days ) {
		return gmdate( 'Y-m-d', self::noon( $date ) + (int) $days * DAY_IN_SECONDS );
	}

	/**
	 * Whether a value is a date that exists (Y-m-d).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_date( $value ) {
		return is_string( $value ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	/**
	 * The time zone of a session (its own; the site's when it has none).
	 *
	 * @param string $name Time zone name or offset.
	 * @return DateTimeZone
	 */
	private static function zone( $name ) {
		$zone = ARNSMESU_Bookings_Time::zone( $name );
		return null === $zone ? wp_timezone() : $zone;
	}
}
