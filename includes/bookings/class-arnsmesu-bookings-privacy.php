<?php
/**
 * Bookings: WordPress personal data export and erase.
 *
 * Registered whether the module is on or off, so a site that turned bookings off
 * can still answer a request. The client is found by e-mail and by the user who
 * has that e-mail.
 *
 * Erasing: future appointments are cancelled without any notification and their
 * time is freed; the client's name, e-mail, phone, notes (also an imported
 * internal note of a session nobody else is in), form fields, consents and the
 * message log go; past appointment rows stay without personal data as the
 * occupancy record, reported as retained. Orders of paid appointments are
 * anonymised by WooCommerce's own eraser.
 *
 * This plugin stores no encrypted values; a value ARN Smart Vendix stored
 * encrypted is exported as a fixed text (the key is Vendix's) and erased like
 * the others.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Privacy {

	const ID       = 'arnsmesu-bookings';
	const PER_PAGE = 100;

	/** Prefix of a value ARN Smart Vendix stored encrypted. */
	const SEALED = 'avf1:';

	/** Adds the exporter and the eraser. */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	/**
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'Appointments (ARN Smart Site Utilities)', 'arn-smart-site-utilities-for-elementor' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'Appointments (ARN Smart Site Utilities)', 'arn-smart-site-utilities-for-elementor' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exports the client rows and their appointments, a page of appointments at a time.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page, from 1.
	 * @return array data and done.
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$ids  = ARNSMESU_Bookings_Clients::ids_for_email( $email );
		$page = max( 1, (int) $page );
		$data = array();
		if ( ! $ids ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		if ( 1 === $page ) {
			$clients = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id IN ( {$marks} )", array_merge( array( ARNSMESU_Bookings_Schema::table( 'clients' ) ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
			foreach ( (array) $clients as $client ) {
				$data[] = array(
					'group_id'    => 'arnsmesu-booking-client',
					'group_label' => __( 'Booking client', 'arn-smart-site-utilities-for-elementor' ),
					'item_id'     => 'arnsmesu-booking-client-' . (int) $client['id'],
					'data'        => self::pairs(
						array(
							__( 'First name', 'arn-smart-site-utilities-for-elementor' )                 => $client['first_name'],
							__( 'Last name', 'arn-smart-site-utilities-for-elementor' )                  => $client['last_name'],
							__( 'E-mail', 'arn-smart-site-utilities-for-elementor' )                     => $client['email'],
							__( 'Phone', 'arn-smart-site-utilities-for-elementor' )                      => $client['phone'],
							__( 'SMS consent', 'arn-smart-site-utilities-for-elementor' )                => 'none' === $client['sms_consent'] ? '' : $client['sms_consent'],
							__( 'SMS consent changed (UTC)', 'arn-smart-site-utilities-for-elementor' )  => $client['sms_consent_gmt'],
							__( 'SMS consent given through', 'arn-smart-site-utilities-for-elementor' )  => $client['sms_consent_source'],
							__( 'Consent noted by an import', 'arn-smart-site-utilities-for-elementor' ) => $client['consent_info'],
							__( 'Note', 'arn-smart-site-utilities-for-elementor' )                       => self::shown( $client['note'] ),
						)
					),
				);
			}
		}

		// An appointment's form fields, and the internal note an import wrote on a session of this person alone.
		$offset = ( $page - 1 ) * self::PER_PAGE;
		$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; personal data tools.
			$wpdb->prepare(
				"SELECT a.id, a.seats, a.status, a.price, a.pay_state, a.note, a.fields, a.adults, a.children, a.unit_label, b.start_local, b.end_local, b.timezone, b.note_internal, s.name AS service, s.unit,
				( SELECT COUNT(*) FROM %i o WHERE o.booking_id = b.id AND o.client_id NOT IN ( {$marks} ) ) AS others
				FROM %i a INNER JOIN %i b ON b.id = a.booking_id LEFT JOIN %i s ON s.id = b.service_id
				WHERE a.client_id IN ( {$marks} ) ORDER BY a.id ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge(
					array( ARNSMESU_Bookings_Schema::table( 'attendees' ) ),
					$ids,
					array(
						ARNSMESU_Bookings_Schema::table( 'attendees' ),
						ARNSMESU_Bookings_Schema::table( 'bookings' ),
						ARNSMESU_Bookings_Schema::table( 'services' ),
					),
					$ids,
					array( self::PER_PAGE, $offset )
				)
			),
			ARRAY_A
		);
		$times = array();
		foreach ( (array) $rows as $row ) {
			$times[ (int) $row['id'] ] = $row['start_local'] . ' (' . $row['timezone'] . ')';
			// A stay or rental (4.0.0-d) also has its end, its guests and the unit it was given.
			$stay   = null !== $row['unit'] && 'slot' !== $row['unit'];
			$values = array(
				__( 'Time', 'arn-smart-site-utilities-for-elementor' )          => $times[ (int) $row['id'] ],
				__( 'Until', 'arn-smart-site-utilities-for-elementor' )         => $stay ? $row['end_local'] . ' (' . $row['timezone'] . ')' : '',
				__( 'Service', 'arn-smart-site-utilities-for-elementor' )       => (string) $row['service'],
				__( 'Places', 'arn-smart-site-utilities-for-elementor' )        => (string) $row['seats'],
				__( 'Adults', 'arn-smart-site-utilities-for-elementor' )        => (int) $row['adults'] ? (string) $row['adults'] : '',
				__( 'Children', 'arn-smart-site-utilities-for-elementor' )      => (int) $row['children'] ? (string) $row['children'] : '',
				__( 'Unit', 'arn-smart-site-utilities-for-elementor' )          => (string) $row['unit_label'],
				__( 'Status', 'arn-smart-site-utilities-for-elementor' )        => $row['status'],
				__( 'Price', 'arn-smart-site-utilities-for-elementor' )         => (float) $row['price'] > 0 ? (string) $row['price'] : '',
				__( 'Payment', 'arn-smart-site-utilities-for-elementor' )       => 'none' === $row['pay_state'] ? '' : $row['pay_state'],
				__( 'Note', 'arn-smart-site-utilities-for-elementor' )          => self::shown( $row['note'] ),
				__( 'Internal note', 'arn-smart-site-utilities-for-elementor' ) => (int) $row['others'] ? '' : self::shown( $row['note_internal'] ),
			);
			$fields                    = '' === (string) $row['fields'] ? array() : json_decode( (string) $row['fields'], true );
			foreach ( is_array( $fields ) ? $fields : array() as $key => $value ) {
				/* translators: %s: key of a form field, such as referral_source. */
				$values[ sprintf( __( 'Field: %s', 'arn-smart-site-utilities-for-elementor' ), sanitize_key( (string) $key ) ) ] = self::shown( is_scalar( $value ) ? (string) $value : '' );
			}
			$data[] = array(
				'group_id'    => 'arnsmesu-appointments',
				'group_label' => __( 'Appointments', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-appointment-' . (int) $row['id'],
				'data'        => self::pairs( $values ),
			);
		}

		// The message log of this page's appointments: what was sent, never a text or an address (none is stored).
		if ( $times ) {
			$attendee_marks = implode( ',', array_fill( 0, count( $times ), '%d' ) );
			$messages       = $wpdb->get_results( $wpdb->prepare( "SELECT id, attendee_id, channel, template, status, sent_gmt FROM %i WHERE attendee_id IN ( {$attendee_marks} ) ORDER BY id ASC", array_merge( array( ARNSMESU_Bookings_Schema::table( 'messages' ) ), array_keys( $times ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
			foreach ( (array) $messages as $message ) {
				$data[] = array(
					'group_id'          => 'arnsmesu-appointment-messages',
					'group_label'       => __( 'Appointment messages', 'arn-smart-site-utilities-for-elementor' ),
					'group_description' => __( 'Messages sent about the appointments. Their text and the address they went to are not stored.', 'arn-smart-site-utilities-for-elementor' ),
					'item_id'           => 'arnsmesu-appointment-message-' . (int) $message['id'],
					'data'              => self::pairs(
						array(
							__( 'Appointment', 'arn-smart-site-utilities-for-elementor' ) => $times[ (int) $message['attendee_id'] ],
							__( 'Channel', 'arn-smart-site-utilities-for-elementor' )     => $message['channel'],
							__( 'Message', 'arn-smart-site-utilities-for-elementor' )     => $message['template'],
							__( 'Status', 'arn-smart-site-utilities-for-elementor' )      => $message['status'],
							__( 'Sent (UTC)', 'arn-smart-site-utilities-for-elementor' )  => $message['sent_gmt'],
						)
					),
				);
			}
		}

		return array(
			'data' => $data,
			'done' => count( (array) $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * Erases the personal data of an e-mail address's clients.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (the work is done in one pass per client).
	 * @return array items_removed, items_retained, messages, done.
	 */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$ids      = ARNSMESU_Bookings_Clients::ids_for_email( $email );
		$removed  = false;
		$retained = false;
		$messages = array();
		$now      = gmdate( 'Y-m-d H:i:s' );
		$bookings = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$people   = ARNSMESU_Bookings_Schema::table( 'attendees' );

		foreach ( $ids as $client_id ) {
			// Future places: cancelled silently, seats given back, an emptied session cancelled so its time is free; a programme
			// session stays open when it empties, as the engine keeps it (its class still runs).
			$future = $wpdb->get_results( $wpdb->prepare( 'SELECT a.id, a.booking_id, a.seats FROM %i a INNER JOIN %i b ON b.id = a.booking_id WHERE a.client_id = %d AND a.status IN ( %s, %s ) AND b.start_utc > %s', $people, $bookings, $client_id, 'booked', 'waitlist', $now ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			foreach ( (array) $future as $row ) {
				$wpdb->update( $people, array( 'status' => 'cancelled', 'updated_gmt' => $now ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET seats_taken = GREATEST( seats_taken, %d ) - %d, updated_gmt = %s WHERE id = %d', $bookings, (int) $row['seats'], (int) $row['seats'], $now, (int) $row['booking_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_gmt = %s WHERE id = %d AND seats_taken = 0 AND ( import_source IS NULL OR import_source <> %s )', $bookings, 'cancelled', $now, (int) $row['booking_id'], 'program' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$removed = true;
			}
			if ( $future ) {
				$messages[] = __( 'Upcoming appointments were cancelled without notifying anyone, and their times were freed.', 'arn-smart-site-utilities-for-elementor' );
			}

			if ( self::forget_client( $client_id ) ) {
				$retained   = true;
				$messages[] = __( 'Past appointments are kept without personal data as the occupancy record.', 'arn-smart-site-utilities-for-elementor' );
			}
			$removed = true;
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => array_values( array_unique( $messages ) ),
			'done'           => true,
		);
	}

	/**
	 * Removes a client's personal data: the message log of its appointments, their
	 * notes, form fields and management links, the internal note an import wrote
	 * on its sessions (once nobody else with personal data is in the session),
	 * and the client's own details. The
	 * appointment rows stay (times, places, amounts). Used by the eraser and by the
	 * retention clean-up; future appointments are the caller's concern.
	 *
	 * @param int $client_id Client.
	 * @return bool Whether appointment rows were kept.
	 */
	public static function forget_client( $client_id ) {
		global $wpdb;
		$now    = gmdate( 'Y-m-d H:i:s' );
		$people = ARNSMESU_Bookings_Schema::table( 'attendees' );

		$attendee_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE client_id = %d', $people, (int) $client_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $attendee_ids ) {
			$marks = implode( ',', array_fill( 0, count( $attendee_ids ), '%d' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE attendee_id IN ( {$marks} )", array_merge( array( ARNSMESU_Bookings_Schema::table( 'messages' ) ), $attendee_ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET note = NULL, fields = NULL, token_hash = '', remind_at_utc = NULL, updated_gmt = %s WHERE id IN ( {$marks} )", array_merge( array( $people, $now ), $attendee_ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
			// The internal note an import wrote on a session: cleared once no other person with personal data is in it.
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
				$wpdb->prepare(
					"UPDATE %i b SET b.note_internal = NULL, b.updated_gmt = %s
					WHERE b.note_internal IS NOT NULL AND b.id IN ( SELECT a.booking_id FROM %i a WHERE a.client_id = %d )
					AND NOT EXISTS ( SELECT 1 FROM %i o INNER JOIN %i c ON c.id = o.client_id WHERE o.booking_id = b.id AND o.client_id <> %d AND ( c.email <> '' OR c.phone <> '' OR c.first_name <> '' OR c.last_name <> '' ) )",
					ARNSMESU_Bookings_Schema::table( 'bookings' ),
					$now,
					$people,
					(int) $client_id,
					$people,
					ARNSMESU_Bookings_Schema::table( 'clients' ),
					(int) $client_id
				)
			);
		}

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'clients' ),
			array(
				'user_id'            => null,
				'first_name'         => '',
				'last_name'          => '',
				'email'              => '',
				'phone'              => '',
				'phone_e164'         => '',
				'locale'             => '',
				'sms_consent'        => 'none',
				'sms_consent_gmt'    => null,
				'sms_consent_source' => '',
				'consent_info'       => null,
				'note'               => null,
				'updated_gmt'        => $now,
			),
			array( 'id' => (int) $client_id )
		);

		return (bool) $attendee_ids;
	}

	/**
	 * Name/value pairs for the export, without empty values.
	 *
	 * @param array $values Label => value.
	 * @return array[]
	 */
	private static function pairs( array $values ) {
		$pairs = array();
		foreach ( $values as $name => $value ) {
			if ( null !== $value && '' !== (string) $value ) {
				$pairs[] = array(
					'name'  => $name,
					'value' => (string) $value,
				);
			}
		}
		return $pairs;
	}

	/**
	 * A stored value as the export shows it: an encrypted one as a fixed text.
	 *
	 * @param string|null $value Stored value.
	 * @return string
	 */
	private static function shown( $value ) {
		$value = (string) $value;
		if ( 0 === strpos( $value, self::SEALED ) ) {
			return __( 'Encrypted (cannot be shown here)', 'arn-smart-site-utilities-for-elementor' );
		}
		return $value;
	}
}
