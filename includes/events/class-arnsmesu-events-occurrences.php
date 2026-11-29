<?php
/**
 * Events: the dates of an event (arnvx_tk_occurrences; bilet-e/ONERI.md K4).
 *
 * A single event has one date row, written from the event's fields whenever the event in
 * the default language is saved (sync()): the start and end as local wall-clock time with
 * the time zone, and in UTC. Tickets and places belong to the date row, so a new time of
 * the same row moves every ticket with it (a postponement, ARNSMESU_Events_Status). The
 * recurring events of ARN Smart Vendix open more rows from a rule; this plugin keeps them.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Occurrences {

	/** Statuses of a date. */
	const STATUSES = array( 'scheduled', 'cancelled', 'postponed' );

	/** @var array[] Rows read in this request, by id. */
	private static $rows = array();

	/**
	 * Writes the date row of a single event from its fields (save_post of the type).
	 *
	 * @param int $post_id Event post.
	 * @return int The date row, 0 when the event has no start or the tables are missing.
	 */
	public static function sync( $post_id ) {
		global $wpdb;
		$post_id = (int) $post_id;
		if ( ARNSMESU_Events_Post_Types::original_id( $post_id ) !== $post_id || ! ARNSMESU_Events_Schema::upgrade() ) {
			return 0;
		}
		$start = ARNSMESU_Events_Post_Types::clean_local( get_post_meta( $post_id, ARNSMESU_Events_Post_Types::META_START, true ) );
		if ( '' === $start ) {
			return 0;
		}
		$end     = ARNSMESU_Events_Post_Types::clean_local( get_post_meta( $post_id, ARNSMESU_Events_Post_Types::META_END, true ) );
		$all_day = '1' === (string) get_post_meta( $post_id, ARNSMESU_Events_Post_Types::META_ALL_DAY, true );
		$zone    = ARNSMESU_Events_Post_Types::zone( $post_id );
		$times   = self::times( $start, $end, $all_day, $zone );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$table   = ARNSMESU_Events_Schema::table( 'occurrences' );
		$row     = array(
			'start_utc'   => $times['start_utc'],
			'end_utc'     => $times['end_utc'],
			'start_local' => $times['start_local'],
			'end_local'   => $times['end_local'],
			'timezone'    => $zone->getName(),
			'all_day'     => $all_day ? 1 : 0,
			'updated_gmt' => $now,
		);

		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE event_id = %d ORDER BY id ASC LIMIT 1', $table, $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} else {
			$wpdb->insert( $table, array_merge( $row, array( 'event_id' => $post_id, 'status' => 'scheduled', 'created_gmt' => $now ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$id = (int) $wpdb->insert_id;
		}
		unset( self::$rows[ $id ] );
		if ( $id ) {
			ARNSMESU_Events_Stock::sync( $id, $post_id );
		}
		return $id;
	}

	/**
	 * Start and end of a date in UTC and local time. An end before the start (or none)
	 * is the start; a whole-day date runs from midnight to the end of its last day.
	 *
	 * @param string       $start   Local start "Y-m-d H:i".
	 * @param string       $end     Local end "Y-m-d H:i" or ''.
	 * @param bool         $all_day Whole day.
	 * @param DateTimeZone $zone    Time zone.
	 * @return string[] start_utc, end_utc, start_local, end_local ("Y-m-d H:i:s").
	 */
	public static function times( $start, $end, $all_day, DateTimeZone $zone ) {
		$from = new DateTimeImmutable( $start, $zone );
		$to   = '' !== $end ? new DateTimeImmutable( $end, $zone ) : $from;
		if ( $all_day ) {
			$from = $from->setTime( 0, 0 );
			$to   = $to->setTime( 23, 59, 59 );
		}
		if ( $to < $from ) {
			$to = $all_day ? $from->setTime( 23, 59, 59 ) : $from;
		}
		$utc = new DateTimeZone( 'UTC' );
		return array(
			'start_utc'   => $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'end_utc'     => $to->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'start_local' => $from->format( 'Y-m-d H:i:s' ),
			'end_local'   => $to->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * One date row.
	 *
	 * @param int  $id    Date.
	 * @param bool $fresh Read past this request's copy.
	 * @return array|null
	 */
	public static function get( $id, $fresh = false ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 || ! ARNSMESU_Events_Schema::ready() ) {
			return null;
		}
		if ( $fresh || ! array_key_exists( $id, self::$rows ) ) {
			self::$rows[ $id ] = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Events_Schema::table( 'occurrences' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		return self::$rows[ $id ] ? self::$rows[ $id ] : null;
	}

	/**
	 * Forgets this request's copy of a date (after a change).
	 *
	 * @param int $id Date.
	 * @return void
	 */
	public static function forget( $id ) {
		unset( self::$rows[ (int) $id ] );
	}

	/**
	 * The dates of an event, earliest first.
	 *
	 * @param int $post_id Event post (any language).
	 * @return array[]
	 */
	public static function for_event( $post_id ) {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::ready() ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE event_id = %d ORDER BY start_utc ASC, id ASC', ARNSMESU_Events_Schema::table( 'occurrences' ), ARNSMESU_Events_Post_Types::original_id( $post_id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		foreach ( (array) $rows as $row ) {
			self::$rows[ (int) $row['id'] ] = $row;
		}
		return (array) $rows;
	}

	/**
	 * The date an event page offers: the first one that has not ended, else the last one.
	 *
	 * @param int $post_id Event post (any language).
	 * @return array|null
	 */
	public static function current( $post_id ) {
		$rows = self::for_event( $post_id );
		$now  = gmdate( 'Y-m-d H:i:s' );
		foreach ( $rows as $row ) {
			if ( $row['end_utc'] >= $now ) {
				return $row;
			}
		}
		return $rows ? end( $rows ) : null;
	}

	/**
	 * Whether a date has started.
	 *
	 * @param array $row Date.
	 * @return bool
	 */
	public static function started( array $row ) {
		return strtotime( $row['start_utc'] . ' UTC' ) <= time();
	}

	/**
	 * Whether a date has ended. A date postponed without a new start has not: it is still to come,
	 * whatever its old end.
	 *
	 * @param array $row Date.
	 * @return bool
	 */
	public static function ended( array $row ) {
		return 'postponed' !== (string) $row['status'] && strtotime( $row['end_utc'] . ' UTC' ) < time();
	}

	/**
	 * The time zone of a date.
	 *
	 * @param array $row Date.
	 * @return DateTimeZone
	 */
	public static function zone( array $row ) {
		$name = (string) $row['timezone'];
		return '' !== $name && in_array( $name, timezone_identifiers_list(), true ) ? new DateTimeZone( $name ) : wp_timezone();
	}

	/**
	 * A date as the site writes it ("12 May 2027, 19:30 – 22:00"; only the day for a whole day).
	 *
	 * @param array $row Date.
	 * @return string
	 */
	public static function label( array $row ) {
		$zone  = self::zone( $row );
		$start = strtotime( $row['start_utc'] . ' UTC' );
		$end   = strtotime( $row['end_utc'] . ' UTC' );
		$date  = (string) get_option( 'date_format' );
		$time  = (string) get_option( 'time_format' );
		if ( ! empty( $row['all_day'] ) ) {
			$first = wp_date( $date, $start, $zone );
			$last  = wp_date( $date, $end, $zone );
			return $first === $last ? $first : $first . ' – ' . $last;
		}
		$text = wp_date( $date . ', ' . $time, $start, $zone );
		if ( $end > $start ) {
			$same  = wp_date( 'Y-m-d', $start, $zone ) === wp_date( 'Y-m-d', $end, $zone );
			$text .= ' – ' . wp_date( $same ? $time : $date . ', ' . $time, $end, $zone );
		}
		return $text;
	}
}
