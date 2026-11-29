<?php
/**
 * Bookings: free start times of a service for the visitor, on the one Calendar.
 *
 * A service is offered while it is active, public, booked by the minute ("slot")
 * and given by the Calendar (ARNSMESU_Bookings_Calendar). Its start times come
 * from the site's weekly hours and closing days (ARNSMESU_Bookings_Hours), the
 * Calendar's busy blocks (ARNSMESU_Bookings_Engine::busy()) and
 * ARNSMESU_Bookings_Time::slots() with the service's length, buffers, notice and
 * days ahead and the Calendar's grid of start times, on the local days of the
 * Calendar's time zone (the site's). The engine checks a visitor's start with
 * offered() under the same rules; its lock then decides the busy blocks.
 *
 * A group service (more than one place) also lists its confirmed sessions on the
 * Calendar that have free seats; the visitor joins one
 * (ARNSMESU_Bookings_Engine::join()). A seat whose payment hold ran out counts
 * as free (join() gives it back first), and a session whose time a closing day
 * added later closed (ARNSMESU_Bookings_Classes::session_open()) is not listed.
 * A session's time wins over a new session at the same start. A group service
 * with a weekly program (ARNSMESU_Bookings_Classes::has_program()) offers only
 * its sessions; so does a service whose departures last several days
 * (ARNSMESU_Bookings_Classes::departure()).
 *
 * Staff, rooms and equipment that ARN Smart Vendix left in the tables are not
 * offered here: their services and sessions wait for Vendix.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Availability {

	/** Days ahead the visitor may look when a service sets no limit. */
	const FAR_DAYS = 365;

	/**
	 * Active public services the Calendar gives.
	 *
	 * @return array[] Service rows, in the services' order.
	 */
	public static function services() {
		global $wpdb;
		$calendar = ARNSMESU_Bookings_Calendar::id();
		if ( ! $calendar || ! ARNSMESU_Bookings_Schema::ready() ) {
			return array();
		}
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				'SELECT s.* FROM %i s WHERE s.status = %s AND s.visibility = %s AND s.unit = %s AND s.duration > 0
				AND EXISTS ( SELECT 1 FROM %i l INNER JOIN %i r ON r.id = l.resource_id WHERE l.service_id = s.id AND r.id = %d AND r.status = %s )
				ORDER BY s.sort ASC, s.name ASC, s.id ASC',
				ARNSMESU_Bookings_Schema::table( 'services' ),
				'active',
				'public',
				'slot',
				ARNSMESU_Bookings_Schema::table( 'resource_services' ),
				ARNSMESU_Bookings_Schema::table( 'resources' ),
				$calendar,
				'active'
			),
			ARRAY_A
		);
		return (array) $rows;
	}

	/**
	 * One service a visitor can book.
	 *
	 * @param int $service_id Service.
	 * @return array|null Service row.
	 */
	public static function service( $service_id ) {
		$service_id = absint( $service_id );
		if ( ! $service_id ) {
			return null;
		}
		foreach ( self::services() as $row ) {
			if ( $service_id === (int) $row['id'] ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Last local date a service may be booked on, seen from today in a time zone.
	 *
	 * @param array        $service Service row.
	 * @param DateTimeZone $zone    Time zone.
	 * @return string Y-m-d
	 */
	public static function last_date( array $service, DateTimeZone $zone ) {
		$days = (int) $service['max_ahead_days'] > 0 ? (int) $service['max_ahead_days'] : self::FAR_DAYS;
		return ( new DateTimeImmutable( '@' . ( time() + $days * DAY_IN_SECONDS ) ) )->setTimezone( $zone )->format( 'Y-m-d' );
	}

	/**
	 * Free start times of a service over local dates of the Calendar.
	 *
	 * @param array  $service   Service row (service()).
	 * @param string $from_date First local date, Y-m-d.
	 * @param string $to_date   Last local date, Y-m-d (inclusive).
	 * @return array[] Rows by start time: start (UTC timestamp), local (Y-m-d H:i),
	 *                 session (a group session to join, or 0) and seats (places left).
	 */
	public static function slots( array $service, $from_date, $to_date ) {
		$calendar = ARNSMESU_Bookings_Calendar::row();
		if ( null === $calendar || 'active' !== $calendar['status'] ) {
			return array();
		}
		$zone   = ARNSMESU_Bookings_Calendar::zone( $calendar );
		$places = max( 1, (int) $service['capacity'] );
		$found  = array();

		// A weekly program gives the sessions; no new session opens at a free time.
		if ( ! self::program_only( $service ) ) {
			foreach ( self::resource_slots( $service, $calendar, $zone, $from_date, $to_date, true ) as $start => $slot ) {
				$found[ $start ] = array(
					'start'   => $start,
					'local'   => $slot['local'],
					'session' => 0,
					'seats'   => $places,
				);
			}
		}

		if ( $places > 1 ) {
			$first = self::midnight( $from_date, $zone );
			$last  = self::midnight( $to_date, $zone );
			if ( null !== $first && null !== $last ) {
				foreach ( self::sessions( $service, (int) $calendar['id'], $first, $last + DAY_IN_SECONDS ) as $session ) {
					$found[ $session['start'] ] = $session;
				}
			}
		}

		ksort( $found );
		return $found;
	}

	/**
	 * Whether a new booking may start at a time: a free time of the Calendar.
	 *
	 * @param array $service Service row (service()).
	 * @param int   $start   UTC timestamp.
	 * @return bool
	 */
	public static function free_at( array $service, $start ) {
		$calendar = ARNSMESU_Bookings_Calendar::row();
		if ( null === $calendar || 'active' !== $calendar['status'] || self::program_only( $service ) ) {
			return false;
		}
		$zone = ARNSMESU_Bookings_Calendar::zone( $calendar );
		$date = self::local_date( (int) $start, $zone );
		return isset( self::resource_slots( $service, $calendar, $zone, $date, $date, true )[ (int) $start ] );
	}

	/**
	 * A confirmed group session on the Calendar at a start that still has a seat and may be booked now.
	 *
	 * @param array $service Service row (service()).
	 * @param int   $start   UTC timestamp.
	 * @return int Session (booking id) or 0.
	 */
	public static function session_at( array $service, $start ) {
		$calendar = ARNSMESU_Bookings_Calendar::id();
		if ( (int) $service['capacity'] < 2 || ! $calendar ) {
			return 0;
		}
		$sessions = self::sessions( $service, $calendar, (int) $start, (int) $start + 1 );
		return $sessions ? (int) reset( $sessions )['session'] : 0;
	}

	/**
	 * Whether a start is one of the start times every resource offers on that
	 * local day: hours, closing days, notice, days ahead and grid. Busy blocks are
	 * left to the engine's check under its lock.
	 *
	 * @param array        $service   Service row.
	 * @param array[]      $resources Resource rows.
	 * @param int          $start     UTC timestamp.
	 * @param DateTimeZone $zone      Time zone of the booking.
	 * @return bool
	 */
	public static function offered( array $service, array $resources, $start, DateTimeZone $zone ) {
		$date = self::local_date( (int) $start, $zone );
		foreach ( $resources as $resource ) {
			if ( ! isset( self::resource_slots( $service, $resource, $zone, $date, $date, false )[ (int) $start ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a group service runs only the sessions of its weekly program; a
	 * departure of several days is always opened by staff (ARNSMESU_Bookings_Classes::departure()).
	 *
	 * @param array $service Service row.
	 * @return bool
	 */
	private static function program_only( array $service ) {
		return ARNSMESU_Bookings_Classes::departure( $service )['days'] > 1
			|| ( (int) $service['capacity'] > 1 && ARNSMESU_Bookings_Classes::has_program( (int) $service['id'] ) );
	}

	/**
	 * Start times of one resource for a service (ARNSMESU_Bookings_Time::slots()) with the site's hours.
	 *
	 * @param array        $service   Service row.
	 * @param array        $resource  Resource row.
	 * @param DateTimeZone $zone      Time zone of the booking.
	 * @param string       $from_date First local date.
	 * @param string       $to_date   Last local date.
	 * @param bool         $with_busy Leave out the times its busy blocks take.
	 * @return array[] Slots by start time.
	 */
	private static function resource_slots( array $service, array $resource, DateTimeZone $zone, $from_date, $to_date, $with_busy ) {
		$hours = ARNSMESU_Bookings_Hours::site();
		$args  = array(
			'timezone'       => $zone->getName(),
			'from_date'      => $from_date,
			'to_date'        => $to_date,
			'weekly'         => $hours['weekly'],
			'exceptions'     => $hours['exceptions'],
			'quantity'       => max( 1, (int) $resource['quantity'] ),
			'duration'       => (int) $service['duration'],
			'buffer_before'  => (int) $service['buffer_before'],
			'buffer_after'   => (int) $service['buffer_after'],
			'step'           => ARNSMESU_Bookings_Calendar::step( $resource ),
			'now'            => time(),
			'min_notice'     => (int) $service['min_notice'],
			'max_ahead_days' => (int) $service['max_ahead_days'],
		);
		if ( $with_busy ) {
			$first = self::midnight( $from_date, $zone );
			$last  = self::midnight( $to_date, $zone );
			if ( null === $first || null === $last ) {
				return array();
			}
			// A day either side: buffers and a time zone change may reach over the dates.
			$args['busy'] = ARNSMESU_Bookings_Engine::busy( (int) $resource['id'], $first - DAY_IN_SECONDS, $last + 2 * DAY_IN_SECONDS );
		}

		$keyed = array();
		foreach ( ARNSMESU_Bookings_Time::slots( $args ) as $slot ) {
			$keyed[ (int) $slot['start'] ] = $slot;
		}
		return $keyed;
	}

	/**
	 * Confirmed sessions of a group service on the Calendar with free seats that
	 * start in [from, to) and may be booked now (notice and days ahead), while
	 * the site's hours cover them. Seats whose payment hold ran out count as free.
	 *
	 * @param array $service  Service row.
	 * @param int   $calendar Calendar id.
	 * @param int   $from     UTC timestamp.
	 * @param int   $to       UTC timestamp.
	 * @return array[] Rows by start time, in the shape of slots().
	 */
	private static function sessions( array $service, $calendar, $from, $to ) {
		global $wpdb;
		$now      = time();
		$earliest = max( (int) $from, $now + (int) $service['min_notice'] * MINUTE_IN_SECONDS );
		$latest   = (int) $service['max_ahead_days'] > 0 ? min( (int) $to, $now + (int) $service['max_ahead_days'] * DAY_IN_SECONDS + 1 ) : (int) $to;
		if ( $earliest >= $latest ) {
			return array();
		}
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; seats change with every booking.
			$wpdb->prepare(
				'SELECT b.id, b.start_utc, b.end_utc, b.start_local, b.seats_capacity - b.seats_taken + COALESCE( ( SELECT SUM( a.seats ) FROM %i a WHERE a.booking_id = b.id AND a.status = %s AND a.pay_state = %s AND a.created_gmt <= %s AND ( a.seat_hold_utc IS NULL OR a.seat_hold_utc <= %s ) ), 0 ) AS seats
				FROM %i b INNER JOIN %i r ON r.booking_id = b.id AND r.resource_id = %d
				WHERE b.service_id = %d AND b.status = %s AND b.start_utc >= %s AND b.start_utc < %s
				ORDER BY b.start_utc ASC, b.id ASC',
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				'booked',
				'pending',
				gmdate( 'Y-m-d H:i:s', $now - ARNSMESU_Bookings_Engine::HOLD_MINUTES * MINUTE_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', $now ),
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				ARNSMESU_Bookings_Schema::table( 'booking_resources' ),
				(int) $calendar,
				(int) $service['id'],
				'confirmed',
				gmdate( 'Y-m-d H:i:s', $earliest ),
				gmdate( 'Y-m-d H:i:s', $latest )
			),
			ARRAY_A
		);

		$sessions = array();
		$hours    = array();
		foreach ( (array) $rows as $row ) {
			$start = (int) strtotime( $row['start_utc'] . ' UTC' );
			if ( isset( $sessions[ $start ] ) || (int) $row['seats'] < 1 || ! ARNSMESU_Bookings_Classes::session_open( $row, $hours ) ) {
				continue;
			}
			$sessions[ $start ] = array(
				'start'   => $start,
				'local'   => substr( (string) $row['start_local'], 0, 16 ),
				'session' => (int) $row['id'],
				'seats'   => max( 0, (int) $row['seats'] ),
			);
		}
		return $sessions;
	}

	/**
	 * Local date of a UTC timestamp.
	 *
	 * @param int          $time UTC timestamp.
	 * @param DateTimeZone $zone Time zone.
	 * @return string Y-m-d
	 */
	private static function local_date( $time, DateTimeZone $zone ) {
		return ( new DateTimeImmutable( '@' . (int) $time ) )->setTimezone( $zone )->format( 'Y-m-d' );
	}

	/**
	 * UTC timestamp of a local date's midnight, or null for a date that is not valid.
	 *
	 * @param string       $date Y-m-d.
	 * @param DateTimeZone $zone Time zone.
	 * @return int|null
	 */
	private static function midnight( $date, DateTimeZone $zone ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return null;
		}
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $zone );
		return ( $day && $day->format( 'Y-m-d' ) === $date ) ? $day->getTimestamp() : null;
	}
}
