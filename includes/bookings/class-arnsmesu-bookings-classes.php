<?php
/**
 * Bookings: the weekly program of group classes on the Calendar. A program row
 * says "this class every Monday at 18:00"; a daily job opens its sessions eight
 * weeks ahead (ARNSMESU_Bookings_Engine::open_session()), which visitors then
 * join. Booked counts are never carried from one week to the next: every
 * session opens empty.
 *
 * A date the site is closed on (a closing day, outside the opening hours) gets
 * no session; when a closing day is added after the session was opened, an
 * empty session is cancelled and one with attendees is marked for staff
 * (conflict) — their appointments are never cancelled silently. Such a
 * session takes no new people from the moment the closing day exists
 * (session_open(), read by the visitor's lists and by the engine's join()).
 * A session stays open when its last person leaves (the engine cancels only
 * that place). Deleting a program row cancels its empty future sessions and
 * leaves the ones with attendees to staff.
 *
 * Program rows ARN Smart Vendix wrote for its own staff or rooms are left alone.
 * The job is scheduled only while an active row on the Calendar exists.
 *
 * A departure may last several days (a tour, konaklama-d/PLAN.md d8 and H-12;
 * 4.0.0-d2): the service's departure_days and departure_end (departure(), the
 * same keys as ARN Smart Vendix) end its sessions on their last day at that
 * time (end()), and only the moment a session starts must be open (runs()); the
 * days after are the tour's own. A row of one date (save_date(): a fixed
 * departure) opens at once however far ahead it is; a weekly row keeps the
 * WEEKS ahead.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Classes {

	/** Daily job that opens the sessions ahead (this plugin's own hook, so its deactivation never stops ARN Smart Vendix's job). */
	const HOOK = 'arnsmesu_bk_classes';

	/** Weeks of sessions kept open ahead. */
	const WEEKS = 8;

	/** Most days one departure may last. */
	const MAX_DAYS = 30;

	/**
	 * Whether a service has an active program on the Calendar (then it is booked
	 * by its sessions, not by free times).
	 *
	 * @param int $service_id Service.
	 * @return bool
	 */
	public static function has_program( $service_id ) {
		global $wpdb;
		$calendar = ARNSMESU_Bookings_Calendar::id();
		if ( ! $calendar || ! ARNSMESU_Bookings_Schema::ready() ) {
			return false;
		}
		return 0 < (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE service_id = %d AND resource_ids = %s AND status = %s', ARNSMESU_Bookings_Schema::table( 'programs' ), (int) $service_id, (string) $calendar, 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Program rows on the Calendar with their service's name, by weekday and time.
	 *
	 * @return array[]
	 */
	public static function programs() {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT p.*, s.name AS service_name FROM %i p LEFT JOIN %i s ON s.id = p.service_id WHERE p.resource_ids = %s ORDER BY p.weekday, p.start_local, s.name', ARNSMESU_Bookings_Schema::table( 'programs' ), ARNSMESU_Bookings_Schema::table( 'services' ), (string) ARNSMESU_Bookings_Calendar::id() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
	}

	/**
	 * Program rows of other calendars (ARN Smart Vendix's), which this plugin does not run.
	 *
	 * @return int
	 */
	public static function others() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE resource_ids <> %s', ARNSMESU_Bookings_Schema::table( 'programs' ), (string) ARNSMESU_Bookings_Calendar::id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Adds a program row on the Calendar.
	 *
	 * @param array $input Raw fields (service_id, weekday, start, valid_from, valid_to).
	 * @return int|WP_Error Row ID.
	 */
	public static function save( array $input ) {
		global $wpdb;
		$service  = ARNSMESU_Bookings_Catalog::service( isset( $input['service_id'] ) ? absint( $input['service_id'] ) : 0 );
		$calendar = ARNSMESU_Bookings_Calendar::id();
		if ( ! $service || ! $calendar || ! ARNSMESU_Bookings_Catalog::on_calendar( (int) $service['id'] ) ) {
			return new WP_Error( 'arnsmesu_bk_program_service', __( 'Choose the class.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$weekday = isset( $input['weekday'] ) ? (int) $input['weekday'] : 0;
		$start   = isset( $input['start'] ) && is_scalar( $input['start'] ) ? trim( (string) $input['start'] ) : '';
		if ( $weekday < 1 || $weekday > 7 || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start ) ) {
			return new WP_Error( 'arnsmesu_bk_program_time', __( 'Choose the day and the start time.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$from = self::date( $input, 'valid_from' );
		$to   = self::date( $input, 'valid_to' );
		if ( null !== $from && null !== $to && $to < $from ) {
			return new WP_Error( 'arnsmesu_bk_program_dates', __( 'The last day cannot be before the first.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$now = current_time( 'mysql', true );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( 'programs' ),
			array(
				'service_id'   => (int) $service['id'],
				'resource_ids' => (string) $calendar,
				'weekday'      => $weekday,
				'start_local'  => $start . ':00',
				'valid_from'   => $from,
				'valid_to'     => $to,
				'status'       => 'active',
				'created_gmt'  => $now,
				'updated_gmt'  => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Adds a departure on one date (a tour's fixed departure): a program row on
	 * the Calendar whose first and last day are that date, opened at once however
	 * far ahead it is (generate(), which also runs the job's other rows). Deleting
	 * the row cancels its session while nobody has booked it.
	 *
	 * @param array $input Raw fields (service_id, date (Y-m-d), start).
	 * @return array|WP_Error id (the row) and session (its departure; 0 when it could not open: its
	 *                        start is outside the opening hours, or the Calendar is taken then);
	 *                        arnsmesu_bk_program_date for a date that is not one or has passed, else
	 *                        the errors of save().
	 */
	public static function save_date( array $input ) {
		$date = self::date( $input, 'date' );
		if ( null === $date || $date < wp_date( 'Y-m-d' ) ) {
			return new WP_Error( 'arnsmesu_bk_program_date', __( 'Choose the date of the departure, today or later.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );
		$id  = self::save(
			array_merge(
				$input,
				array(
					'weekday'    => (int) $day->format( 'N' ),
					'valid_from' => $date,
					'valid_to'   => $date,
				)
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		self::generate();
		self::schedule();
		$session = self::session( $id . ':' . $date );
		return array(
			'id'      => $id,
			'session' => $session && 'confirmed' === $session['status'] ? (int) $session['id'] : 0,
		);
	}

	/**
	 * Deletes a program row on the Calendar: its empty future sessions are
	 * cancelled, sessions with attendees stay for staff to handle.
	 *
	 * @param int $id Row.
	 * @return int Sessions cancelled.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$table = ARNSMESU_Bookings_Schema::table( 'programs' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d AND resource_ids = %s', $table, (int) $id, (string) ARNSMESU_Bookings_Calendar::id() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return 0;
		}
		$cancelled = 0;
		foreach ( self::future_sessions( (int) $id ) as $session ) {
			if ( 0 === (int) $session['seats_taken'] && 0 === self::attendees( (int) $session['id'] ) ) {
				$cancelled += self::cancel_session( (int) $session['id'] );
			}
		}
		$wpdb->delete( $table, array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $cancelled;
	}

	/**
	 * Opens the sessions of every active program row on the Calendar up to WEEKS
	 * ahead (a row of one date: on that date), and handles sessions whose date has
	 * been closed since.
	 *
	 * @param int|null $now Current UTC timestamp (tests).
	 * @return array opened, closed (empty sessions cancelled), flagged (sessions with attendees marked).
	 */
	public static function generate( $now = null ) {
		global $wpdb;
		$now      = null === $now ? time() : (int) $now;
		$counts   = array(
			'opened'  => 0,
			'closed'  => 0,
			'flagged' => 0,
		);
		$calendar = ARNSMESU_Bookings_Calendar::row();
		if ( ! ARNSMESU_Bookings_Schema::ready() || null === $calendar ) {
			return $counts;
		}
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s AND resource_ids = %s', ARNSMESU_Bookings_Schema::table( 'programs' ), 'active', (string) $calendar['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$zone  = ARNSMESU_Bookings_Calendar::zone( $calendar );
		$hours = ARNSMESU_Bookings_Hours::site();
		$day   = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone )->setTime( 0, 0 );
		foreach ( $rows as $row ) {
			$service = ARNSMESU_Bookings_Catalog::service( (int) $row['service_id'] );
			if ( ! $service || 'active' !== $service['status'] ) {
				continue;
			}
			foreach ( self::dates( $row, $day ) as $date ) {
				if ( (int) $date->format( 'N' ) !== (int) $row['weekday'] ) {
					continue;
				}
				$ymd = $date->format( 'Y-m-d' );
				if ( ( null !== $row['valid_from'] && $ymd < $row['valid_from'] ) || ( null !== $row['valid_to'] && $ymd > $row['valid_to'] ) ) {
					continue;
				}
				$start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $ymd . ' ' . $row['start_local'], $zone );
				if ( ! $start || $start->getTimestamp() <= $now ) {
					continue;
				}
				$key     = (int) $row['id'] . ':' . $ymd;
				$first   = (int) $start->format( 'G' ) * 60 + (int) $start->format( 'i' );
				$length  = (int) ( ( self::end( $service, $start->getTimestamp(), $zone ) - $start->getTimestamp() ) / MINUTE_IN_SECONDS );
				$open    = self::runs( ARNSMESU_Bookings_Time::open_minutes( $ymd, (int) $row['weekday'], $hours['weekly'], $hours['exceptions'] ), $first, $length );
				$session = self::session( $key );
				if ( $open ) {
					if ( $session && 'cancelled' !== $session['status'] ) {
						continue;
					}
					if ( ! is_wp_error( ARNSMESU_Bookings_Engine::open_session( (int) $service['id'], array( (int) $calendar['id'] ), $start->getTimestamp(), $key ) ) ) {
						++$counts['opened'];
					}
					continue;
				}
				if ( ! $session || 'cancelled' === $session['status'] ) {
					continue;
				}
				if ( 0 === self::attendees( (int) $session['id'] ) ) {
					$counts['closed'] += self::cancel_session( (int) $session['id'] );
				} elseif ( self::flag( (int) $session['id'] ) ) {
					++$counts['flagged'];
				}
			}
		}
		return $counts;
	}

	/**
	 * Keeps the daily job scheduled only while an active program row on the Calendar exists.
	 *
	 * @return void
	 */
	public static function schedule() {
		global $wpdb;
		$calendar = ARNSMESU_Bookings_Calendar::id();
		$active   = $calendar && ARNSMESU_Bookings_Schema::ready() && 0 < (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s AND resource_ids = %s', ARNSMESU_Bookings_Schema::table( 'programs' ), 'active', (string) $calendar ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$next     = wp_next_scheduled( self::HOOK );
		if ( $active && ! $next ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( ! $active && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * The daily job.
	 *
	 * @return void
	 */
	public static function run_from_cron() {
		self::generate();
	}

	/**
	 * Whether the site's hours (closing days included) still cover a session's
	 * time on its local day of the Calendar, as generate() reads them; a group
	 * session opened at a free time is read the same way. A session that runs past
	 * the end of its first day (a departure of several days) needs only its
	 * departure moment open (runs()).
	 *
	 * @param array $session start_utc, end_utc and start_local (local wall-clock time).
	 * @param array $memo    Hours read so far in this request part.
	 * @return bool
	 */
	public static function session_open( array $session, array &$memo ) {
		$date = substr( (string) $session['start_local'], 0, 10 );
		$day  = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, new DateTimeZone( 'UTC' ) );
		if ( ! $day ) {
			return false;
		}
		if ( ! isset( $memo['site'] ) ) {
			$memo['site'] = ARNSMESU_Bookings_Hours::site();
		}
		$first   = (int) substr( (string) $session['start_local'], 11, 2 ) * 60 + (int) substr( (string) $session['start_local'], 14, 2 );
		$minutes = (int) ( ( strtotime( $session['end_utc'] . ' UTC' ) - strtotime( $session['start_utc'] . ' UTC' ) ) / MINUTE_IN_SECONDS );
		return self::runs( ARNSMESU_Bookings_Time::open_minutes( $date, (int) $day->format( 'N' ), $memo['site']['weekly'], $memo['site']['exceptions'] ), $first, $minutes );
	}

	/* Departures of several days ---------------------------------------------- */

	/**
	 * How long a departure of a service lasts: within its day (the service's
	 * duration), or over several days to the time it ends on its last day
	 * (services.settings departure_days and departure_end, beside the other keys
	 * there; only a service booked by time).
	 *
	 * @param array $service Service row.
	 * @return array days (1 to MAX_DAYS; 1 within the day) and end (H:i on the last day, '' within the day).
	 */
	public static function departure( array $service ) {
		$saved = isset( $service['settings'] ) ? json_decode( (string) $service['settings'], true ) : array();
		$saved = is_array( $saved ) ? $saved : array();
		$days  = isset( $saved['departure_days'] ) && is_numeric( $saved['departure_days'] ) ? max( 1, min( self::MAX_DAYS, (int) $saved['departure_days'] ) ) : 1;
		$end   = isset( $saved['departure_end'] ) && is_string( $saved['departure_end'] ) && preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $saved['departure_end'] ) ? $saved['departure_end'] : '';
		if ( 'slot' !== (string) $service['unit'] || '' === $end ) {
			$days = 1;
		}
		return array(
			'days' => $days,
			'end'  => $days > 1 ? $end : '',
		);
	}

	/**
	 * The departure fields of a form, checked, as services.settings keeps them.
	 *
	 * @param array $input Raw fields: departure_days, departure_end (H:i, needed from two days on).
	 * @return array|WP_Error departure_days and departure_end; arnsmesu_bk_departure_end.
	 */
	public static function clean_departure( array $input ) {
		$days = isset( $input['departure_days'] ) && is_scalar( $input['departure_days'] ) && is_numeric( $input['departure_days'] ) ? max( 1, min( self::MAX_DAYS, (int) $input['departure_days'] ) ) : 1;
		$end  = isset( $input['departure_end'] ) && is_scalar( $input['departure_end'] ) ? trim( (string) $input['departure_end'] ) : '';
		if ( $days < 2 ) {
			return array(
				'departure_days' => 1,
				'departure_end'  => '',
			);
		}
		if ( ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end ) ) {
			return new WP_Error( 'arnsmesu_bk_departure_end', __( 'A departure of several days needs the time it ends on its last day.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'departure_days' => $days,
			'departure_end'  => $end,
		);
	}

	/**
	 * When a session of a service ends: its start plus the service's duration, or,
	 * for a departure of several days, its end time on its last local day (a
	 * two-day tour from 07:30 ends at 17:30 the next day).
	 *
	 * @param array        $service Service row.
	 * @param int          $start   Start, UTC timestamp.
	 * @param DateTimeZone $zone    Time zone of the session.
	 * @return int UTC timestamp.
	 */
	public static function end( array $service, $start, DateTimeZone $zone ) {
		$departure = self::departure( $service );
		if ( $departure['days'] < 2 ) {
			return (int) $start + (int) $service['duration'] * MINUTE_IN_SECONDS;
		}
		$last = ( new DateTimeImmutable( '@' . (int) $start ) )->setTimezone( $zone )->modify( '+' . ( $departure['days'] - 1 ) . ' days' );
		return $last->setTime( (int) substr( $departure['end'], 0, 2 ), (int) substr( $departure['end'], 3, 2 ) )->getTimestamp();
	}

	/* Helpers ------------------------------------------------------------------- */

	/**
	 * The local days generate() opens a program row on: each day of the WEEKS
	 * ahead, or, for a row of one date (save_date()), that date however far
	 * ahead it is.
	 *
	 * @param array             $row   Program row.
	 * @param DateTimeImmutable $today Today's midnight in the Calendar's time zone.
	 * @return DateTimeImmutable[]
	 */
	private static function dates( array $row, DateTimeImmutable $today ) {
		if ( null !== $row['valid_from'] && $row['valid_from'] === $row['valid_to'] ) {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $row['valid_from'], $today->getTimezone() );
			return $date && $date >= $today ? array( $date ) : array();
		}
		$dates = array();
		for ( $i = 0; $i < self::WEEKS * 7; $i++ ) {
			$dates[] = $today->modify( '+' . $i . ' days' );
		}
		return $dates;
	}

	/**
	 * Whether the open hours of a session's first day let it run: all of it while
	 * it ends within that day; only its departure moment when it runs past the
	 * end of the day (the days after are a tour's own).
	 *
	 * @param array[] $ranges  Open minute ranges of its first day.
	 * @param int     $first   Its first minute of that day.
	 * @param int     $minutes Its length in minutes.
	 * @return bool
	 */
	private static function runs( array $ranges, $first, $minutes ) {
		if ( $first + $minutes > ARNSMESU_Bookings_Time::DAY_MINUTES ) {
			return self::covers( $ranges, $first, $first + 1 );
		}
		return self::covers( $ranges, $first, $first + $minutes );
	}

	/**
	 * Whether open minute ranges cover a span.
	 *
	 * @param array[] $ranges array( start minute, end minute ) pairs.
	 * @param int     $from   First minute.
	 * @param int     $to     Last minute.
	 * @return bool
	 */
	private static function covers( array $ranges, $from, $to ) {
		foreach ( $ranges as $range ) {
			if ( $range[0] <= $from && $range[1] >= $to ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The session a program row opened for a date.
	 *
	 * @param string $key Program row and date.
	 * @return array|null id and status.
	 */
	private static function session( $key ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, status FROM %i WHERE import_source = %s AND import_id = %s', ARNSMESU_Bookings_Schema::table( 'bookings' ), 'program', $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * Future sessions of a program row.
	 *
	 * @param int $program Row.
	 * @return array[]
	 */
	private static function future_sessions( $program ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, seats_taken FROM %i WHERE import_source = %s AND import_id LIKE %s AND start_utc > %s AND status <> %s', ARNSMESU_Bookings_Schema::table( 'bookings' ), 'program', $wpdb->esc_like( $program . ':' ) . '%', gmdate( 'Y-m-d H:i:s' ), 'cancelled' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Attendees of a session that have not cancelled.
	 *
	 * @param int $session Booking id.
	 * @return int
	 */
	private static function attendees( $session ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE booking_id = %d AND status <> %s', ARNSMESU_Bookings_Schema::table( 'attendees' ), (int) $session, 'cancelled' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Cancels an empty session (it frees the Calendar).
	 *
	 * @param int $session Booking id.
	 * @return int 1 when it was cancelled now.
	 */
	private static function cancel_session( $session ) {
		global $wpdb;
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_gmt = %s WHERE id = %d AND seats_taken = 0 AND status <> %s', ARNSMESU_Bookings_Schema::table( 'bookings' ), 'cancelled', gmdate( 'Y-m-d H:i:s' ), (int) $session, 'cancelled' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return 1 === $changed ? 1 : 0;
	}

	/**
	 * Marks a session with attendees on a closed date for staff.
	 *
	 * @param int $session Booking id.
	 * @return bool Whether it was marked now.
	 */
	private static function flag( $session ) {
		global $wpdb;
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET conflict = 1, updated_gmt = %s WHERE id = %d AND conflict = 0', ARNSMESU_Bookings_Schema::table( 'bookings' ), gmdate( 'Y-m-d H:i:s' ), (int) $session ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * A date field (Y-m-d that exists), null when empty or not a date.
	 *
	 * @param array  $input Raw fields.
	 * @param string $key   Field.
	 * @return string|null
	 */
	private static function date( array $input, $key ) {
		$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return null;
		}
		return $value;
	}
}
