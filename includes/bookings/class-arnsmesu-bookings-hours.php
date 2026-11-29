<?php
/**
 * Bookings: reads the site's weekly hours and closing days (owner "site", id 0),
 * the hours of the one Calendar. Rows come back in the shape
 * ARNSMESU_Bookings_Time::slots() reads.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Hours {

	/**
	 * The site's weekly rows and closing days.
	 *
	 * @return array weekly and exceptions.
	 */
	public static function site() {
		return array(
			'weekly'     => self::weekly(),
			'exceptions' => self::exceptions(),
		);
	}

	/**
	 * Weekly rows of the site that are valid today.
	 *
	 * @return array[]
	 */
	private static function weekly() {
		global $wpdb;
		$today = gmdate( 'Y-m-d' );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$wpdb->prepare(
				'SELECT weekday, start_local, end_local, kind FROM %i WHERE owner_type = %s AND owner_id = 0 AND ( valid_from IS NULL OR valid_from <= %s ) AND ( valid_to IS NULL OR valid_to >= %s )',
				ARNSMESU_Bookings_Schema::table( 'schedules' ),
				'site',
				$today,
				$today
			),
			ARRAY_A
		);

		$weekly = array();
		foreach ( (array) $rows as $row ) {
			$weekly[] = array(
				'weekday' => (int) $row['weekday'],
				'start'   => substr( $row['start_local'], 0, 5 ),
				'end'     => self::end_clock( $row['end_local'] ),
				'kind'    => $row['kind'],
			);
		}
		return $weekly;
	}

	/**
	 * Closing days of the site that have not ended.
	 *
	 * @return array[]
	 */
	private static function exceptions() {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$wpdb->prepare(
				'SELECT date_from, date_to, start_local, end_local, kind FROM %i WHERE owner_type = %s AND owner_id = 0 AND date_to >= %s',
				ARNSMESU_Bookings_Schema::table( 'exceptions' ),
				'site',
				gmdate( 'Y-m-d', time() - DAY_IN_SECONDS )
			),
			ARRAY_A
		);

		$exceptions = array();
		foreach ( (array) $rows as $row ) {
			$exceptions[] = array(
				'date_from' => $row['date_from'],
				'date_to'   => $row['date_to'],
				'start'     => null === $row['start_local'] ? '' : substr( $row['start_local'], 0, 5 ),
				'end'       => null === $row['end_local'] ? '' : self::end_clock( $row['end_local'] ),
				'kind'      => $row['kind'],
			);
		}
		return $exceptions;
	}

	/**
	 * An end time as H:i; a TIME column cannot say 24:00 as the end of a day, so 23:59:59 is read as 24:00.
	 *
	 * @param string $time TIME value.
	 * @return string
	 */
	private static function end_clock( $time ) {
		return '23:59:59' === $time ? '24:00' : substr( $time, 0, 5 );
	}
}
