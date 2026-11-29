<?php
/**
 * Donations: protection against card testing and spam (bilet-e/ONERI.md K25).
 *
 * Small donations made in bulk are how stolen cards are tried out. Before a donation row is
 * made (the form's REST route):
 * - a filled honeypot field or a form sent faster than MIN_SECONDS is refused;
 * - an address (a keyed hash of it, never the address; an IPv6 address by its /64 network) may
 *   start RATE_LIMIT donations in RATE_WINDOW seconds, an e-mail address EMAIL_LIMIT in an hour;
 * - an address or an e-mail address with FAILED_LIMIT failed payments in the last hour waits
 *   until the hour has passed;
 * - the least amount (the setting "min_amount", and the campaign's own) is checked by the form.
 * The payment gateway's own protections stay in place.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Abuse {

	/** Name of the honeypot field: hidden from people, filled by bots. */
	const HONEYPOT = 'arnsmesu_don_hp';

	/** Shortest time in seconds between showing the form and sending it. */
	const MIN_SECONDS = 3;

	/** Donations one address may start within RATE_WINDOW seconds. */
	const RATE_LIMIT = 5;

	/** Seconds the address limit counts. */
	const RATE_WINDOW = 600;

	/** Without an address all visitors share one count: this many times the limit. */
	const SHARED_FACTOR = 10;

	/** Donations one e-mail address may start within an hour. */
	const EMAIL_LIMIT = 5;

	/** Failed payments in an hour after which an address or e-mail address waits. */
	const FAILED_LIMIT = 3;

	/**
	 * Whether a request is not a person's form: the honeypot is filled, or it was sent faster
	 * than the shortest time (or without the form's timer).
	 *
	 * @param mixed $trap    The honeypot field.
	 * @param mixed $elapsed Seconds the form was open.
	 * @return bool
	 */
	public static function is_spam( $trap, $elapsed ) {
		if ( null !== $trap && ( ! is_scalar( $trap ) || '' !== trim( (string) $trap ) ) ) {
			return true;
		}
		return ! is_numeric( $elapsed ) || (float) $elapsed < self::MIN_SECONDS;
	}

	/**
	 * Whether the visitor's address and the e-mail address may start another donation.
	 *
	 * @param string $email E-mail address (normalized).
	 * @return true|WP_Error
	 */
	public static function check( $email ) {
		global $wpdb;
		$table = ARNSMESU_Donations_Schema::table( 'donations' );
		$hash  = self::ip_hash();
		$limit = 'shared' === $hash ? self::RATE_LIMIT * self::SHARED_FACTOR : self::RATE_LIMIT;
		$hour  = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		$by_ip = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ip_hash = %s AND created_gmt >= %s', $table, $hash, gmdate( 'Y-m-d H:i:s', time() - self::RATE_WINDOW ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; counts change with every donation.
		if ( $by_ip >= $limit ) {
			return self::refusal();
		}
		$failed_limit = 'shared' === $hash ? self::FAILED_LIMIT * self::SHARED_FACTOR : self::FAILED_LIMIT;
		$failed_ip    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ip_hash = %s AND status = %s AND updated_gmt >= %s', $table, $hash, 'failed', $hour ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $failed_ip >= $failed_limit ) {
			return self::refusal( true );
		}
		$donor = ARNSMESU_Donations_Donors::by_email( $email );
		if ( $donor ) {
			$by_email = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE donor_id = %d AND created_gmt >= %s', $table, (int) $donor['id'], $hour ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( $by_email >= self::EMAIL_LIMIT ) {
				return self::refusal();
			}
			$failed_email = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE donor_id = %d AND status = %s AND updated_gmt >= %s', $table, (int) $donor['id'], 'failed', $hour ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( $failed_email >= self::FAILED_LIMIT ) {
				return self::refusal( true );
			}
		}
		return true;
	}

	/**
	 * The refusal of a limit.
	 *
	 * @param bool $failed After failed payments.
	 * @return WP_Error
	 */
	private static function refusal( $failed = false ) {
		return $failed
			? new WP_Error( 'donations_failed_rate', __( 'Several payments from your connection did not go through. Please wait an hour and try again.', 'arn-smart-site-utilities-for-elementor' ) )
			: new WP_Error( 'donations_rate', __( 'Too many donations from your connection. Please wait a few minutes and try again.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * A keyed hash of the visitor's address (an IPv6 address by its /64 network), never the
	 * address; "shared" without one.
	 *
	 * @return string
	 */
	public static function ip_hash() {
		$ip = ARNSMESU_Forms::client_ip();
		if ( '' === $ip ) {
			return 'shared';
		}
		return substr( ARNSMESU_Site_Key::hash( 'donations-address', ARNSMESU_Forms::rate_network( $ip ) ), 0, 32 );
	}
}
