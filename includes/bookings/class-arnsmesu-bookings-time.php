<?php
/**
 * Bookings: free start times from weekly hours, exceptions and busy blocks.
 *
 * Weekly hours and exceptions are wall-clock times of their owner's time
 * zone ("Monday 09:00-17:00" stays 09:00-17:00 across a daylight saving
 * change). Every candidate start is made on the local wall-clock grid and
 * turned into a UTC timestamp for that day; a local time that does not exist
 * (spring forward) is skipped, a local time that happens twice (fall back) is
 * taken at its first occurrence. Durations are real elapsed minutes.
 *
 * The class has no WordPress or database dependency: the engine passes the
 * rows it read, and the same max_overlap() decides a free place both here and
 * under the engine's lock.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Time {

	/** Minutes in a day; an end of "24:00" is the end of the day. */
	const DAY_MINUTES = 1440;

	/**
	 * Exception kinds that only say on which dates a stay may not start or end
	 * (4.0.0-d, ARNSMESU_Bookings_Stay_Availability); they close no time.
	 */
	const STAY_RULES = array( 'no_checkin', 'no_checkout' );

	/**
	 * Free start times of one resource (or one group of identical units) for one service.
	 *
	 * @param array $args {
	 *     @type string $timezone       IANA name (Europe/Istanbul) or an offset (+03:00).
	 *     @type string $from_date      First local date, Y-m-d.
	 *     @type string $to_date        Last local date, Y-m-d (inclusive).
	 *     @type array  $weekly         Rows: weekday (1 Monday … 7 Sunday), start and end (H:i), kind (work|break).
	 *     @type array  $exceptions     Rows: date_from, date_to (Y-m-d), start and end (H:i or '' for the whole day), kind (off|holiday|block|open).
	 *     @type array  $busy           Occupied blocks: start and end, UTC timestamps, buffers already included.
	 *     @type int    $quantity       Identical units of the resource (1 for a person).
	 *     @type int    $duration       Service length in minutes.
	 *     @type int    $buffer_before  Minutes kept free before.
	 *     @type int    $buffer_after   Minutes kept free after.
	 *     @type int    $step           Grid of start times in minutes (default: the duration).
	 *     @type int    $now            Current UTC timestamp.
	 *     @type int    $min_notice     Minutes between now and the earliest start.
	 *     @type int    $max_ahead_days Days ahead a start may be (0: no limit).
	 * }
	 * @return array[] Rows: start and end (UTC timestamps), local (Y-m-d H:i).
	 */
	public static function slots( array $args ) {
		$args = array_merge(
			array(
				'timezone'       => 'UTC',
				'from_date'      => '',
				'to_date'        => '',
				'weekly'         => array(),
				'exceptions'     => array(),
				'busy'           => array(),
				'quantity'       => 1,
				'duration'       => 0,
				'buffer_before'  => 0,
				'buffer_after'   => 0,
				'step'           => 0,
				'now'            => 0,
				'min_notice'     => 0,
				'max_ahead_days' => 0,
			),
			$args
		);

		$zone     = self::zone( $args['timezone'] );
		$duration = max( 0, (int) $args['duration'] );
		$step     = (int) $args['step'] > 0 ? (int) $args['step'] : $duration;
		$quantity = max( 1, (int) $args['quantity'] );
		$before   = max( 0, (int) $args['buffer_before'] ) * 60;
		$after    = max( 0, (int) $args['buffer_after'] ) * 60;
		$earliest = (int) $args['now'] + max( 0, (int) $args['min_notice'] ) * 60;
		$latest   = (int) $args['max_ahead_days'] > 0 ? (int) $args['now'] + (int) $args['max_ahead_days'] * self::DAY_MINUTES * 60 : PHP_INT_MAX;

		$day  = self::date( $args['from_date'], $zone );
		$last = self::date( $args['to_date'], $zone );
		if ( null === $zone || null === $day || null === $last || $duration < 1 || $step < 1 ) {
			return array();
		}

		$slots = array();
		while ( $day <= $last ) {
			$date = $day->format( 'Y-m-d' );
			foreach ( self::open_minutes( $date, (int) $day->format( 'N' ), $args['weekly'], $args['exceptions'] ) as $range ) {
				$range_end = self::local_timestamp( $date, $range[1], $zone, false );
				for ( $minute = $range[0]; $minute + $duration <= $range[1]; $minute += $step ) {
					$start = self::local_timestamp( $date, $minute, $zone, true );
					if ( null === $start ) {
						continue;
					}
					$end = $start + $duration * 60;
					if ( $end > $range_end || $start < $earliest || $start > $latest ) {
						continue;
					}
					if ( self::max_overlap( $args['busy'], $start - $before, $end + $after ) >= $quantity ) {
						continue;
					}
					$slots[] = array(
						'start' => $start,
						'end'   => $end,
						'local' => $date . ' ' . self::clock( $minute ),
					);
				}
			}
			$day = $day->modify( '+1 day' );
		}
		return $slots;
	}

	/**
	 * Largest number of busy blocks that are occupied at the same moment inside [from, to).
	 *
	 * @param array $busy Rows with start and end (UTC timestamps).
	 * @param int   $from Start of the window.
	 * @param int   $to   End of the window.
	 * @return int
	 */
	public static function max_overlap( array $busy, $from, $to ) {
		$edges = array();
		foreach ( $busy as $block ) {
			$start = max( (int) $block['start'], (int) $from );
			$end   = min( (int) $block['end'], (int) $to );
			if ( $start < $end ) {
				$edges[] = array( $start, 1 );
				$edges[] = array( $end, -1 );
			}
		}
		// An end and a start at the same moment do not overlap: ends are counted first.
		usort(
			$edges,
			static function ( $a, $b ) {
				return $a[0] === $b[0] ? $a[1] - $b[1] : $a[0] - $b[0];
			}
		);

		$current = 0;
		$most    = 0;
		foreach ( $edges as $edge ) {
			$current += $edge[1];
			$most     = max( $most, $current );
		}
		return $most;
	}

	/**
	 * Open local minute ranges of one date.
	 *
	 * Special "open" exceptions replace the weekly hours of their dates; "off",
	 * "holiday" and "block" remove their part (the whole day when they have no times);
	 * the stay rules (STAY_RULES) change nothing here.
	 *
	 * @param string $date       Y-m-d.
	 * @param int    $weekday    1 (Monday) … 7 (Sunday).
	 * @param array  $weekly     Weekly rows.
	 * @param array  $exceptions Exception rows.
	 * @return array[] array( start minute, end minute ) pairs, sorted.
	 */
	public static function open_minutes( $date, $weekday, array $weekly, array $exceptions ) {
		$open     = array();
		$special  = array();
		$closed   = array();
		$covering = array();
		foreach ( $exceptions as $row ) {
			if ( in_array( $row['kind'], self::STAY_RULES, true ) ) {
				continue;
			}
			if ( $date >= (string) $row['date_from'] && $date <= (string) $row['date_to'] ) {
				$covering[] = $row;
			}
		}

		foreach ( $covering as $row ) {
			$range = self::range( $row['start'] ?? '', $row['end'] ?? '' );
			if ( 'open' === $row['kind'] ) {
				if ( null !== $range ) {
					$special[] = $range;
				}
				continue;
			}
			$closed[] = null === $range ? array( 0, self::DAY_MINUTES ) : $range;
		}

		if ( $special ) {
			$open = $special;
		} else {
			foreach ( $weekly as $row ) {
				$range = self::range( $row['start'], $row['end'] );
				if ( null === $range || (int) $row['weekday'] !== (int) $weekday ) {
					continue;
				}
				if ( 'break' === $row['kind'] ) {
					$closed[] = $range;
				} else {
					$open[] = $range;
				}
			}
		}

		foreach ( $closed as $cut ) {
			$open = self::subtract( $open, $cut );
		}
		usort(
			$open,
			static function ( $a, $b ) {
				return $a[0] - $b[0];
			}
		);
		return $open;
	}

	/**
	 * Removes one range from a list of ranges.
	 *
	 * @param array[] $ranges array( start, end ) pairs.
	 * @param array   $cut    array( start, end ).
	 * @return array[]
	 */
	private static function subtract( array $ranges, array $cut ) {
		$left = array();
		foreach ( $ranges as $range ) {
			if ( $cut[1] <= $range[0] || $cut[0] >= $range[1] ) {
				$left[] = $range;
				continue;
			}
			if ( $cut[0] > $range[0] ) {
				$left[] = array( $range[0], $cut[0] );
			}
			if ( $cut[1] < $range[1] ) {
				$left[] = array( $cut[1], $range[1] );
			}
		}
		return $left;
	}

	/**
	 * A start and an end clock (H:i) as minutes of the day; null when either is missing or the range is empty.
	 *
	 * @param string $start H:i.
	 * @param string $end   H:i ("24:00" allowed).
	 * @return array|null
	 */
	private static function range( $start, $end ) {
		$from = self::minutes( $start );
		$to   = self::minutes( $end );
		if ( null === $from || null === $to || $from >= $to ) {
			return null;
		}
		return array( $from, $to );
	}

	/**
	 * A clock (H:i or H:i:s) as minutes of the day.
	 *
	 * @param string $clock Clock text.
	 * @return int|null
	 */
	private static function minutes( $clock ) {
		if ( ! is_string( $clock ) || ! preg_match( '/^([01]\d|2[0-4]):([0-5]\d)(?::[0-5]\d)?$/', $clock, $parts ) ) {
			return null;
		}
		$minutes = (int) $parts[1] * 60 + (int) $parts[2];
		return $minutes <= self::DAY_MINUTES ? $minutes : null;
	}

	/**
	 * Minutes of the day as a clock.
	 *
	 * @param int $minutes Minutes of the day.
	 * @return string H:i
	 */
	private static function clock( $minutes ) {
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * UTC timestamp of a local wall-clock minute on a date.
	 *
	 * @param string       $date   Y-m-d.
	 * @param int          $minute Minutes of the day (1440: the next midnight).
	 * @param DateTimeZone $zone   Owner's time zone.
	 * @param bool         $exact  Return null when the wall-clock time does not exist on that date (spring forward).
	 * @return int|null
	 */
	private static function local_timestamp( $date, $minute, DateTimeZone $zone, $exact ) {
		$day   = new DateTimeImmutable( $date . ' 00:00', $zone );
		$extra = $minute >= self::DAY_MINUTES ? 1 : 0;
		$clock = self::clock( $minute - $extra * self::DAY_MINUTES );
		if ( $extra ) {
			$day = $day->modify( '+1 day' );
		}

		$wanted = $day->format( 'Y-m-d' ) . ' ' . $clock;
		$moment = new DateTimeImmutable( $wanted, $zone );
		if ( $exact && $moment->format( 'Y-m-d H:i' ) !== $wanted ) {
			return null;
		}
		return $moment->getTimestamp();
	}

	/**
	 * A local date at midnight, or null.
	 *
	 * @param string            $date Y-m-d.
	 * @param DateTimeZone|null $zone Time zone.
	 * @return DateTimeImmutable|null
	 */
	private static function date( $date, $zone ) {
		if ( null === $zone || ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return null;
		}
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $zone );
		return ( $day && $day->format( 'Y-m-d' ) === $date ) ? $day : null;
	}

	/**
	 * A time zone from an IANA name or an offset; null when it is not valid.
	 *
	 * @param string $name Time zone name.
	 * @return DateTimeZone|null
	 */
	public static function zone( $name ) {
		if ( ! is_string( $name ) || '' === $name ) {
			return null;
		}
		try {
			return new DateTimeZone( $name );
		} catch ( Exception $e ) {
			return null;
		}
	}
}
