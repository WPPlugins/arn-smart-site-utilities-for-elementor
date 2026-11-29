<?php
/**
 * Donations: the donors (arnvx_don_donors; bilet-e/ONERI.md K22).
 *
 * A donor is an e-mail address, kept lowercase and trimmed, unique in the table: two forms sent
 * at the same moment with the same address make one donor (INSERT IGNORE on the unique key,
 * then the row is read back). The name of a donor is the name given with its last paid
 * donation (a pending donation, which anyone may start with any address, never changes it);
 * each donation also keeps the name it was given with, for its receipt.
 *
 * A donor is tied to a WordPress account only when the visitor is signed in to that account and
 * gives that account's own e-mail address (never by the address alone), and only once. This
 * plugin asks for no postal address (the column stays as ARN Smart Vendix left it).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Donors {

	/**
	 * An e-mail address as donors are found by: lowercase, trimmed; '' when it is not one.
	 *
	 * @param mixed $email Given address.
	 * @return string
	 */
	public static function normalize_email( $email ) {
		if ( ! is_scalar( $email ) ) {
			return '';
		}
		$email = strtolower( trim( sanitize_email( (string) $email ) ) );
		return is_email( $email ) && strlen( $email ) <= 190 ? $email : '';
	}

	/**
	 * The donor of an e-mail address, made when it is new.
	 *
	 * @param string $email      E-mail address (normalize_email()).
	 * @param string $first_name First name (kept only for a new donor).
	 * @param string $last_name  Last name (kept only for a new donor).
	 * @return int|WP_Error Donor ID.
	 */
	public static function find_or_create( $email, $first_name, $last_name ) {
		global $wpdb;
		$email = self::normalize_email( $email );
		if ( '' === $email ) {
			return new WP_Error( 'donations_email', __( 'Please enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$table = ARNSMESU_Donations_Schema::table( 'donors' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (email, first_name, last_name, created_gmt, updated_gmt) VALUES (%s, %s, %s, %s, %s)', $table, $email, self::name_part( $first_name ), self::name_part( $last_name ), $now, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the unique key makes one donor per address.
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s', $table, $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the row may be a moment old.
		if ( $id <= 0 ) {
			return new WP_Error( 'donations_db', __( 'Your donation could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		self::link_current_user( $id, $email );
		return $id;
	}

	/**
	 * Ties a donor to the signed-in visitor's account when the visitor gave that account's own
	 * address and the donor has no account yet.
	 *
	 * @param int    $donor_id Donor.
	 * @param string $email    The address given (normalized).
	 * @return void
	 */
	private static function link_current_user( $donor_id, $email ) {
		global $wpdb;
		$user = wp_get_current_user();
		if ( ! $user || ! $user->exists() || strtolower( trim( (string) $user->user_email ) ) !== $email ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET user_id = %d, updated_gmt = %s WHERE id = %d AND user_id = 0', ARNSMESU_Donations_Schema::table( 'donors' ), (int) $user->ID, gmdate( 'Y-m-d H:i:s' ), (int) $donor_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * One donor.
	 *
	 * @param int $donor_id Donor.
	 * @return array|null
	 */
	public static function get( $donor_id ) {
		global $wpdb;
		if ( (int) $donor_id <= 0 || ! ARNSMESU_Donations_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Donations_Schema::table( 'donors' ), (int) $donor_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * The donor of an account.
	 *
	 * @param int $user_id Account.
	 * @return array|null
	 */
	public static function by_user( $user_id ) {
		global $wpdb;
		if ( (int) $user_id <= 0 || ! ARNSMESU_Donations_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT 1', ARNSMESU_Donations_Schema::table( 'donors' ), (int) $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * The donor of an e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @return array|null
	 */
	public static function by_email( $email ) {
		global $wpdb;
		$email = self::normalize_email( $email );
		if ( '' === $email || ! ARNSMESU_Donations_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', ARNSMESU_Donations_Schema::table( 'donors' ), $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * A donor's name for people: first and last name.
	 *
	 * @param array $row Donor or donation (first_name, last_name).
	 * @return string
	 */
	public static function full_name( array $row ) {
		return trim( (string) $row['first_name'] . ' ' . (string) $row['last_name'] );
	}

	/**
	 * A name part as it is kept: plain text, at most 100 characters.
	 *
	 * @param mixed $name Given name.
	 * @return string
	 */
	public static function name_part( $name ) {
		if ( ! is_scalar( $name ) ) {
			return '';
		}
		$name = trim( sanitize_text_field( (string) $name ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 100 ) : substr( $name, 0, 100 );
	}

	/**
	 * A paid donation names its donor and moves the donor's last donation time (retention).
	 * Runs inside the payment's transaction (ARNSMESU_Donations_Ledger::mark_paid()).
	 *
	 * @param int    $donor_id   Donor.
	 * @param string $first_name First name of the donation.
	 * @param string $last_name  Last name of the donation.
	 * @param string $paid_utc   Payment time (UTC).
	 * @return void
	 */
	public static function touch_paid( $donor_id, $first_name, $last_name, $paid_utc ) {
		global $wpdb;
		$table = ARNSMESU_Donations_Schema::table( 'donors' );
		if ( '' !== trim( (string) $first_name . (string) $last_name ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET first_name = %s, last_name = %s WHERE id = %d AND erased_gmt IS NULL', $table, (string) $first_name, (string) $last_name, (int) $donor_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET last_paid_utc = %s, updated_gmt = %s WHERE id = %d AND ( last_paid_utc IS NULL OR last_paid_utc < %s )', $table, (string) $paid_utc, gmdate( 'Y-m-d H:i:s' ), (int) $donor_id, (string) $paid_utc ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Takes a donor's row for the open transaction (other transactions that take it wait): the
	 * payments and refunds of one donor are counted one after the other.
	 *
	 * @param int $donor_id Donor.
	 * @return void
	 */
	public static function lock( $donor_id ) {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', ARNSMESU_Donations_Schema::table( 'donors' ), (int) $donor_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Row lock of own table.
	}
}
