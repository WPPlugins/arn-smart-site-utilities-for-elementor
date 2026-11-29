<?php
/**
 * Donations: the receipt numbers (arnvx_don_sequences; bilet-e/ONERI.md K24).
 *
 * A receipt number is the prefix, the year of the payment and the number of the payment in that
 * year: DR-2026-000123. The counter of a year is one row, made before the payment's transaction
 * (ensure(), INSERT IGNORE with 0) and moved inside it by one statement that also hands the new
 * number to this connection:
 *
 *   UPDATE … SET seq = LAST_INSERT_ID(seq + 1) WHERE scope = 'receipt' AND year = 2026
 *
 * so two payments at the same moment never get the same number (the row is locked until the
 * transaction ends), and the first payment of a year gets 1. A donation gets its
 * number once, when it is paid (ARNSMESU_Donations_Ledger::mark_paid(), only while it has none);
 * a refunded donation keeps its number (its receipt then says "refunded"); the unique key on
 * receipt_no is the last guard. Changing the prefix does not restart the year's count.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Sequences {

	/** Scope of the receipt numbers. */
	const RECEIPT = 'receipt';

	/** Digits of the number part. */
	const DIGITS = 6;

	/**
	 * The next number of a scope and year (atomic).
	 *
	 * @param string $scope Scope (RECEIPT).
	 * @param int    $year  Year.
	 * @return int 0 when it failed.
	 */
	public static function next( $scope, $year ) {
		global $wpdb;
		$table = ARNSMESU_Donations_Schema::table( 'sequences' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$done  = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET seq = LAST_INSERT_ID(seq + 1), updated_gmt = %s WHERE scope = %s AND year = %d', $table, $now, (string) $scope, (int) $year ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One atomic counter of own table.
		if ( false !== $done && 0 === (int) $done && '' === (string) $wpdb->last_error ) {
			// The year's row was not made beforehand (ensure()): made here, with the first number.
			$done = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (scope, year, seq, updated_gmt) VALUES (%s, %d, LAST_INSERT_ID(1), %s) ON DUPLICATE KEY UPDATE seq = LAST_INSERT_ID(seq + 1), updated_gmt = %s', $table, (string) $scope, (int) $year, $now, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		}
		if ( false === $done || '' !== (string) $wpdb->last_error ) {
			return 0;
		}
		return (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The value this connection's statement just set.
	}

	/**
	 * Makes the counter row of a scope and year when it is missing, before a transaction takes a
	 * number (outside it): inside the transaction only the existing row is updated, so the first
	 * two payments of a year never meet on the gap of a new row.
	 *
	 * @param string $scope Scope (RECEIPT).
	 * @param int    $year  Year.
	 * @return void
	 */
	public static function ensure( $scope, $year ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (scope, year, seq, updated_gmt) VALUES (%s, %d, 0, %s)', ARNSMESU_Donations_Schema::table( 'sequences' ), (string) $scope, (int) $year, gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * A receipt number.
	 *
	 * @param string $prefix Prefix (clean_prefix()).
	 * @param int    $year   Year.
	 * @param int    $number Number in the year.
	 * @return string
	 */
	public static function format( $prefix, $year, $number ) {
		$prefix = self::clean_prefix( $prefix );
		$body   = sprintf( '%04d-%0' . self::DIGITS . 'd', (int) $year, (int) $number );
		return '' !== $prefix ? $prefix . '-' . $body : $body;
	}

	/**
	 * A prefix as it is kept: uppercase letters and digits, at most 10.
	 *
	 * @param mixed $prefix Given prefix.
	 * @return string
	 */
	public static function clean_prefix( $prefix ) {
		$prefix = is_scalar( $prefix ) ? strtoupper( (string) $prefix ) : '';
		return substr( (string) preg_replace( '/[^A-Z0-9]/', '', $prefix ), 0, 10 );
	}

	/**
	 * The receipt year of a payment time: its year in the site's time zone.
	 *
	 * @param string       $utc  Payment time (UTC, Y-m-d H:i:s).
	 * @param DateTimeZone $zone Site time zone.
	 * @return int
	 */
	public static function year_of( $utc, DateTimeZone $zone ) {
		try {
			$date = new DateTimeImmutable( (string) $utc, new DateTimeZone( 'UTC' ) );
		} catch ( Exception $e ) {
			$date = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		}
		return (int) $date->setTimezone( $zone )->format( 'Y' );
	}
}
