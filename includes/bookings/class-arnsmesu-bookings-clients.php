<?php
/**
 * Bookings: clients.
 *
 * A client is a row of its own table, never a post or a WordPress account: no
 * account is created for a client; a client is only linked to a user that
 * already exists (the signed-in visitor who gave the account's address, or for
 * staff and the CSV import the user with the same e-mail). A booking from the
 * public form finds the client by e-mail but never overwrites what is stored,
 * so nobody can change another person's details by typing their address; staff
 * change details on the admin screen. A visitor who is not signed in as the
 * account never books onto a client linked to an account: they get the client
 * of the address that no account owns, so a guest's booking and payment go on
 * as any guest's and never tell that the address has an account. The CSV
 * import reuses a found client as it is.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Clients {

	/**
	 * Finds the client of an e-mail address or creates one. Staff take the first
	 * client of the address (and update it); a visitor signed in as the account
	 * whose address they gave gets the account's client of that address; any
	 * other visitor gets the client of the address that no account owns.
	 *
	 * @param array $data    first_name, last_name, email, phone, user_id (optional).
	 * @param array $context source (front|admin); only admin updates a found client.
	 * @return int|WP_Error Client id.
	 */
	public static function find_or_create( array $data, array $context = array() ) {
		global $wpdb;

		$source = isset( $context['source'] ) ? (string) $context['source'] : 'front';
		$clean  = self::clean( $data, $source );
		if ( '' === $clean['email'] ) {
			return new WP_Error( 'bookings_email', __( 'Please enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$table = ARNSMESU_Bookings_Schema::table( 'clients' );
		if ( 'admin' === $source ) {
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s ORDER BY id ASC LIMIT 1', $table, $clean['email'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} elseif ( null !== $clean['user_id'] ) {
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d AND email = %s ORDER BY id ASC LIMIT 1', $table, (int) $clean['user_id'], $clean['email'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} else {
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s AND user_id IS NULL ORDER BY id ASC LIMIT 1', $table, $clean['email'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}

		if ( $found ) {
			if ( 'admin' === $source ) {
				$update                = array_filter(
					$clean,
					static function ( $value ) {
						return '' !== $value && null !== $value;
					}
				);
				$update['updated_gmt'] = gmdate( 'Y-m-d H:i:s' );
				$wpdb->update( $table, $update, array( 'id' => $found ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			}
			return $found;
		}
		return self::insert( $clean );
	}

	/**
	 * The client of an imported booking: one with the same e-mail, else (without
	 * an e-mail) the same phone number, reused as it is; else a new one.
	 *
	 * @param array $data first_name, last_name, email, phone.
	 * @return int|WP_Error Client id.
	 */
	public static function for_import( array $data ) {
		global $wpdb;
		$clean = self::clean( $data, 'import' );
		$table = ARNSMESU_Bookings_Schema::table( 'clients' );
		$found = 0;
		if ( '' !== $clean['email'] ) {
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s ORDER BY id ASC LIMIT 1', $table, $clean['email'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} elseif ( '' !== $clean['phone'] ) {
			$found = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE email = '' AND phone = %s ORDER BY id ASC LIMIT 1", $table, $clean['phone'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		return $found ? $found : self::insert( $clean );
	}

	/**
	 * Client ids of an e-mail address and of the user who has it.
	 *
	 * @param string $email E-mail address.
	 * @return int[]
	 */
	public static function ids_for_email( $email ) {
		global $wpdb;
		$email = strtolower( sanitize_email( $email ) );
		if ( '' === $email || ! ARNSMESU_Bookings_Schema::ready() ) {
			return array();
		}
		$user    = get_user_by( 'email', $email );
		$user_id = $user ? (int) $user->ID : 0;
		$ids     = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; personal data tools.
			$wpdb->prepare(
				'SELECT id FROM %i WHERE email = %s OR ( %d > 0 AND user_id = %d ) ORDER BY id ASC',
				ARNSMESU_Bookings_Schema::table( 'clients' ),
				$email,
				$user_id,
				$user_id
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Writes a new client row.
	 *
	 * @param array $clean Cleaned fields (clean()).
	 * @return int|WP_Error Client id.
	 */
	private static function insert( array $clean ) {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$row = array_merge(
			$clean,
			array(
				'created_gmt' => $now,
				'updated_gmt' => $now,
			)
		);
		if ( false === $wpdb->insert( ARNSMESU_Bookings_Schema::table( 'clients' ), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			return new WP_Error( 'bookings_write', __( 'The booking could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Cleans the stored fields of a client. A visitor's booking is linked to a
	 * WordPress account only when the visitor is signed in as that account and
	 * gave its address (a guest must not learn that an address has an account);
	 * staff and the import link by the address.
	 *
	 * @param array  $data   Raw data.
	 * @param string $source Write source (front|admin|import).
	 * @return array
	 */
	private static function clean( array $data, $source ) {
		$email   = isset( $data['email'] ) ? strtolower( sanitize_email( $data['email'] ) ) : '';
		$phone   = isset( $data['phone'] ) ? self::phone( $data['phone'] ) : '';
		$user_id = isset( $data['user_id'] ) ? absint( $data['user_id'] ) : 0;
		if ( in_array( $source, array( 'admin', 'import' ), true ) ) {
			if ( ! $user_id && '' !== $email ) {
				$user    = get_user_by( 'email', $email );
				$user_id = $user ? (int) $user->ID : 0;
			}
		} elseif ( $user_id ) {
			$user    = get_userdata( $user_id );
			$user_id = $user && '' !== $email && strtolower( $user->user_email ) === $email && get_current_user_id() === $user_id ? $user_id : 0;
		}

		return array(
			'first_name' => isset( $data['first_name'] ) ? mb_substr( sanitize_text_field( $data['first_name'] ), 0, 190 ) : '',
			'last_name'  => isset( $data['last_name'] ) ? mb_substr( sanitize_text_field( $data['last_name'] ), 0, 190 ) : '',
			'email'      => is_email( $email ) ? $email : '',
			'phone'      => $phone,
			'phone_e164' => self::e164( $phone ),
			'user_id'    => $user_id ? $user_id : null,
		);
	}

	/**
	 * A phone number as typed, with only digits, spaces and + ( ) - . kept.
	 *
	 * @param string $phone Phone number.
	 * @return string
	 */
	private static function phone( $phone ) {
		$phone = preg_replace( '/[^0-9+()\-. ]/', '', (string) $phone );
		return substr( trim( preg_replace( '/\s+/', ' ', $phone ) ), 0, 40 );
	}

	/**
	 * E.164 form only when the number itself carries its country code (+ or 00); a country is never guessed.
	 *
	 * @param string $phone Cleaned phone number.
	 * @return string
	 */
	private static function e164( $phone ) {
		$phone = trim( (string) $phone );
		if ( 0 === strpos( $phone, '+' ) ) {
			$digits = preg_replace( '/\D/', '', $phone );
		} elseif ( 0 === strpos( $phone, '00' ) ) {
			$digits = substr( preg_replace( '/\D/', '', $phone ), 2 );
		} else {
			return '';
		}
		return ( strlen( $digits ) >= 8 && strlen( $digits ) <= 15 && '0' !== $digits[0] ) ? '+' . $digits : '';
	}
}
