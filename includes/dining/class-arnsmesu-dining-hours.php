<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1b): the ordering hours of the store — one place that
 * says whether orders are taken now, when they open next and which pickup times a day has.
 *
 * Settings (arnsmesu_settings['dining'], the same keys as ARN Smart Vendix):
 *   hours         ISO weekday 1–7 => up to two ranges array( 'from' => 'HH:MM', 'to' => 'HH:MM' );
 *                 a day that is not listed is closed. A "to" before "from" runs past midnight
 *                 (22:00–02:00 is open until 02:00 of the next day), the way the serving hours
 *                 of a menu work. No range on any day: the hours are not used and orders are
 *                 taken at any time but on closed dates (pickup "as soon as possible" only).
 *   closed_dates  Y-m-d dates the store is closed (at most 60; past dates are dropped on save).
 *                 A range belongs to the day it starts on, so a closed date closes the ranges
 *                 that start on it.
 *   prep_minutes  minutes the kitchen needs (5–240): the first pickup time is the first
 *                 15-minute step after it.
 *   days_ahead    days after today a pickup time may be chosen for (0–14).
 * Times are in the site's time zone (wp_timezone()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Hours {

	/** Minutes between two pickup times. */
	const STEP = 15;

	/** Most ranges of one day. */
	const RANGES = 2;

	/** Most closed dates. */
	const MAX_CLOSED = 60;

	/** Shortest and longest preparation time, in minutes. */
	const PREP_MIN = 5;
	const PREP_MAX = 240;

	/** Most days after today a pickup time may be chosen for. */
	const DAYS_AHEAD_MAX = 14;

	/** Days next_open() looks ahead (every closed date and a week after them). */
	const SEARCH_DAYS = 67;

	/* Settings ------------------------------------------------------------------------- */

	/**
	 * Cleans the hours setting: ISO weekday => at most two ranges of valid "HH:MM" times;
	 * a range without both times or with the same time twice is left out, and so is a day
	 * without ranges.
	 *
	 * @param mixed $raw Submitted hours (the panel's hours[day][index][from|to]).
	 * @return array
	 */
	public static function sanitize_hours( $raw ) {
		$hours = array();
		if ( ! is_array( $raw ) ) {
			return $hours;
		}
		for ( $day = 1; $day <= 7; $day++ ) {
			$ranges = isset( $raw[ $day ] ) && is_array( $raw[ $day ] ) ? $raw[ $day ] : array();
			$clean  = array();
			foreach ( $ranges as $range ) {
				if ( ! is_array( $range ) || count( $clean ) >= self::RANGES ) {
					continue;
				}
				$from = self::time( isset( $range['from'] ) ? $range['from'] : '' );
				$to   = self::time( isset( $range['to'] ) ? $range['to'] : '' );
				if ( '' === $from || '' === $to || $from === $to ) {
					continue;
				}
				$clean[] = array(
					'from' => $from,
					'to'   => $to,
				);
			}
			if ( array() !== $clean ) {
				$hours[ $day ] = $clean;
			}
		}
		return $hours;
	}

	/**
	 * Cleans the closed dates: valid Y-m-d dates from today on, once each, in order, at
	 * most MAX_CLOSED.
	 *
	 * @param mixed $raw A list, or a text with one date per line (commas also separate).
	 * @return string[]
	 */
	public static function sanitize_closed_dates( $raw ) {
		if ( is_scalar( $raw ) ) {
			$raw = preg_split( '/[\s,]+/', (string) $raw );
		}
		$today = self::today()->format( 'Y-m-d' );
		$dates = array();
		foreach ( is_array( $raw ) ? $raw : array() as $value ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			$date  = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
			if ( false === $date || $date->format( 'Y-m-d' ) !== $value || $value < $today ) {
				continue;
			}
			$dates[ $value ] = $value;
		}
		ksort( $dates );
		return array_slice( array_values( $dates ), 0, self::MAX_CLOSED );
	}

	/**
	 * A time of day "HH:MM" (24 hours), '' when it is not one.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function time( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( 1 !== preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $match ) ) {
			return '';
		}
		return sprintf( '%02d:%s', (int) $match[1], $match[2] );
	}

	/**
	 * The cleaned hours of the settings.
	 *
	 * @return array
	 */
	private static function hours() {
		return self::sanitize_hours( ARNSMESU_Dining::setting( 'hours' ) );
	}

	/**
	 * Whether ordering hours are set (a range on at least one day).
	 *
	 * @return bool
	 */
	public static function has_hours() {
		return array() !== self::hours();
	}

	/**
	 * The preparation time of the settings, in minutes.
	 *
	 * @return int
	 */
	public static function prep_minutes() {
		return max( self::PREP_MIN, min( self::PREP_MAX, (int) ARNSMESU_Dining::setting( 'prep_minutes' ) ) );
	}

	/**
	 * The number of days after today of the settings.
	 *
	 * @return int
	 */
	public static function days_ahead() {
		return max( 0, min( self::DAYS_AHEAD_MAX, (int) ARNSMESU_Dining::setting( 'days_ahead' ) ) );
	}

	/* Calculation ------------------------------------------------------------------------ */

	/**
	 * Whether orders are taken at a moment.
	 *
	 * @param int|null $now Unix time, null for now.
	 * @return bool
	 */
	public static function open_now( $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$today = self::day_of( $now );
		if ( ! self::has_hours() ) {
			return ! self::closed( $today );
		}
		foreach ( array( $today->modify( '-1 day' ), $today ) as $day ) {
			foreach ( self::ranges( $day ) as $range ) {
				if ( $now >= $range[0] && $now < $range[1] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The moment orders open next: now while they are open, else the start of the next range
	 * (without hours: midnight of the next day that is not closed) within SEARCH_DAYS days;
	 * null when there is none.
	 *
	 * @param int|null $now Unix time, null for now.
	 * @return DateTimeImmutable|null In the site's time zone.
	 */
	public static function next_open( $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( self::open_now( $now ) ) {
			return self::moment( $now );
		}
		$day = self::day_of( $now );
		for ( $index = 0; $index <= self::SEARCH_DAYS; $index++ ) {
			if ( ! self::has_hours() && $index > 0 && ! self::closed( $day ) ) {
				return $day;
			}
			foreach ( self::ranges( $day ) as $range ) {
				if ( $range[0] > $now ) {
					return self::moment( $range[0] );
				}
			}
			$day = $day->modify( '+1 day' );
		}
		return null;
	}

	/**
	 * Whether a day is one of the closed dates.
	 *
	 * @param DateTimeImmutable $day The day.
	 * @return bool
	 */
	private static function closed( DateTimeImmutable $day ) {
		return in_array( $day->format( 'Y-m-d' ), (array) ARNSMESU_Dining::setting( 'closed_dates' ), true );
	}

	/**
	 * The pickup times of a day: every STEP minutes inside its ranges (and the part after
	 * midnight of the day before's ranges), from the first step after the preparation time.
	 * Empty for a closed day, a day before today and without hours.
	 *
	 * @param string   $date Y-m-d.
	 * @param int|null $now  Unix time, null for now.
	 * @return string[] Times "HH:MM" in order.
	 */
	public static function pickup_slots( $date, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date, wp_timezone() );
		if ( false === $day || $day->format( 'Y-m-d' ) !== $date ) {
			return array();
		}
		$step     = self::STEP * MINUTE_IN_SECONDS;
		$earliest = $now + self::prep_minutes() * MINUTE_IN_SECONDS;
		$slots    = array();
		foreach ( array( $day->modify( '-1 day' ), $day ) as $source ) {
			foreach ( self::ranges( $source ) as $range ) {
				$time = (int) ( ceil( max( $range[0], $earliest ) / $step ) * $step );
				for ( ; $time < $range[1]; $time += $step ) {
					$moment = self::moment( $time );
					if ( $moment->format( 'Y-m-d' ) === $date ) {
						$slots[ $moment->format( 'H:i' ) ] = true;
					}
				}
			}
		}
		$slots = array_keys( $slots );
		sort( $slots );
		return $slots;
	}

	/**
	 * The ranges that start on a day, as Unix times array( start, end ); none on a closed
	 * date.
	 *
	 * @param DateTimeImmutable $day Midnight of the day, in the site's time zone.
	 * @return array[]
	 */
	private static function ranges( DateTimeImmutable $day ) {
		$hours  = self::hours();
		$number = (int) $day->format( 'N' );
		if ( ! isset( $hours[ $number ] ) || self::closed( $day ) ) {
			return array();
		}
		$ranges = array();
		foreach ( $hours[ $number ] as $range ) {
			$start    = self::at( $day, $range['from'] );
			$end      = self::at( $range['to'] > $range['from'] ? $day : $day->modify( '+1 day' ), $range['to'] );
			$ranges[] = array( $start->getTimestamp(), $end->getTimestamp() );
		}
		usort(
			$ranges,
			static function ( $a, $b ) {
				return $a[0] - $b[0];
			}
		);
		return $ranges;
	}

	/* Dates ------------------------------------------------------------------------------------ */

	/**
	 * A time of a day.
	 *
	 * @param DateTimeImmutable $day  Midnight of the day.
	 * @param string            $time "HH:MM".
	 * @return DateTimeImmutable
	 */
	private static function at( DateTimeImmutable $day, $time ) {
		$parts = explode( ':', $time );
		return $day->setTime( (int) $parts[0], (int) $parts[1] );
	}

	/**
	 * A Unix time in the site's time zone.
	 *
	 * @param int $time Unix time.
	 * @return DateTimeImmutable
	 */
	public static function moment( $time ) {
		return ( new DateTimeImmutable( '@' . (int) $time ) )->setTimezone( wp_timezone() );
	}

	/**
	 * Midnight of the day of a Unix time, in the site's time zone.
	 *
	 * @param int $time Unix time.
	 * @return DateTimeImmutable
	 */
	private static function day_of( $time ) {
		return self::moment( $time )->setTime( 0, 0 );
	}

	/**
	 * Midnight of today, in the site's time zone.
	 *
	 * @return DateTimeImmutable
	 */
	public static function today() {
		return self::day_of( time() );
	}

	/**
	 * A moment for guests: "Today, 12:30", "Tomorrow, 12:30" or the site's date and time.
	 *
	 * @param DateTimeImmutable $moment Moment.
	 * @param int|null          $now    Unix time, null for now.
	 * @return string
	 */
	public static function label( DateTimeImmutable $moment, $now = null ) {
		$today = self::day_of( null === $now ? time() : (int) $now );
		$date  = $moment->format( 'Y-m-d' );
		$time  = wp_date( (string) get_option( 'time_format' ), $moment->getTimestamp() );
		if ( $date === $today->format( 'Y-m-d' ) ) {
			/* translators: %s: a time, e.g. 12:30. */
			return sprintf( __( 'Today, %s', 'arn-smart-site-utilities-for-elementor' ), $time );
		}
		if ( $date === $today->modify( '+1 day' )->format( 'Y-m-d' ) ) {
			/* translators: %s: a time, e.g. 12:30. */
			return sprintf( __( 'Tomorrow, %s', 'arn-smart-site-utilities-for-elementor' ), $time );
		}
		/* translators: 1: a date, 2: a time. */
		return sprintf( __( '%1$s, %2$s', 'arn-smart-site-utilities-for-elementor' ), wp_date( (string) get_option( 'date_format' ), $moment->getTimestamp() ), $time );
	}
}
