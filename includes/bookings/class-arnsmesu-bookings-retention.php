<?php
/**
 * Bookings: retention of personal data.
 *
 * With a retention period set (days, counted from the end of the appointment,
 * never from an import date), a daily cron job:
 * - removes the notes, form fields, management links and message log of
 *   appointments that ended before the cut-off, also for returning clients,
 *   and the internal note ARN Smart Vendix's import may have written on such
 *   an appointment (bookings.note_internal);
 * - removes message log rows past their own expires_gmt (set from the period
 *   when the message was logged; also rows whose place no longer exists);
 * - forgets clients whose every appointment ended before the cut-off (the
 *   eraser's forget_client(): appointment rows stay without personal data).
 * The job is hooked whether the module is on or off (like the personal data
 * tools), so data past its period is still erased after the module is switched
 * off; it is scheduled only while a period is set, works in time-budgeted
 * batches and sends nothing. No period is assumed for any country: 0 keeps data.
 * The consent of the booking, stay and transfer forms names the same period
 * (consent_text()); without one it promises no erasing.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Retention {

	const HOOK    = 'arnsmesu_bk_retention';
	const BATCH   = 200;
	const SECONDS = 20;

	/**
	 * Hooks the job and, on the admin path, keeps it scheduled: called by
	 * ARNSMESU_Bookings::boot() whether the module is on or off.
	 *
	 * @param array $module Module settings (ARNSMESU_Bookings::settings()).
	 */
	public static function init( array $module ) {
		add_action( self::HOOK, array( __CLASS__, 'run_from_cron' ) );
		if ( is_admin() ) {
			$days = (int) $module['retention_days'];
			add_action(
				'admin_init',
				static function () use ( $days ) {
					self::schedule( $days );
				}
			);
		}
	}

	/**
	 * Keeps the daily job scheduled only while a retention period is set (admin path).
	 *
	 * @param int $days Retention period in days (0: none).
	 */
	public static function schedule( $days ) {
		$next = wp_next_scheduled( self::HOOK );
		if ( (int) $days > 0 && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( (int) $days < 1 && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/** The cron job: reads the period from the settings. */
	public static function run_from_cron() {
		self::run( self::days() );
	}

	/**
	 * The retention period of the settings: the one value the job erases by and the
	 * booking forms' consent text names.
	 *
	 * @return int Days after the end of an appointment or booking (0: data is kept).
	 */
	public static function days() {
		$settings = ARNSMESU_Bookings::settings( ARNSMESU_Admin::get_settings() );
		return max( 0, (int) $settings['retention_days'] );
	}

	/**
	 * The sentence the consent of a booking form adds while a retention period is set
	 * (days()): when the details of the appointment or booking are erased. Without a
	 * period the form promises no erasing ('').
	 *
	 * @param string $kind appointment, or booking (a tour, a stay, a rental, a ride).
	 * @return string Plain text.
	 */
	public static function consent_text( $kind ) {
		$days = self::days();
		if ( $days < 1 ) {
			return '';
		}
		if ( 'booking' === $kind ) {
			/* translators: %s: number of days. */
			return sprintf( _n( 'Your details for this booking are erased %s day after it ends.', 'Your details for this booking are erased %s days after it ends.', $days, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $days ) );
		}
		/* translators: %s: number of days. */
		return sprintf( _n( 'Your details for this appointment are erased %s day after it ends.', 'Your details for this appointment are erased %s days after it ends.', $days, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $days ) );
	}

	/**
	 * Removes personal data older than the period.
	 *
	 * @param int      $days Retention period in days.
	 * @param int|null $now  Current UTC timestamp (tests).
	 * @return int Clients forgotten.
	 */
	public static function run( $days, $now = null ) {
		global $wpdb;
		$days = (int) $days;
		if ( $days < 1 || ! ARNSMESU_Bookings_Schema::ready() ) {
			return 0;
		}

		$now      = null === $now ? time() : (int) $now;
		$cutoff   = gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
		$stamp    = gmdate( 'Y-m-d H:i:s', $now );
		$people   = ARNSMESU_Bookings_Schema::table( 'attendees' );
		$bookings = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$clients  = ARNSMESU_Bookings_Schema::table( 'clients' );

		// Old appointments of every client, including those who still come.
		$wpdb->query( $wpdb->prepare( 'DELETE m FROM %i m INNER JOIN %i a ON a.id = m.attendee_id INNER JOIN %i b ON b.id = a.booking_id WHERE b.end_utc < %s', ARNSMESU_Bookings_Schema::table( 'messages' ), $people, $bookings, $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		$wpdb->query( $wpdb->prepare( "UPDATE %i a INNER JOIN %i b ON b.id = a.booking_id SET a.note = NULL, a.fields = NULL, a.token_hash = '', a.remind_at_utc = NULL, a.updated_gmt = %s WHERE b.end_utc < %s AND ( a.note IS NOT NULL OR a.fields IS NOT NULL OR a.token_hash <> '' )", $people, $bookings, $stamp, $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET note_internal = NULL, updated_gmt = %s WHERE end_utc < %s AND note_internal IS NOT NULL', $bookings, $stamp, $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.

		// Message log rows past their own expiry.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_gmt IS NOT NULL AND expires_gmt < %s', ARNSMESU_Bookings_Schema::table( 'messages' ), $stamp ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, indexed column.

		// Clients with no appointment that ends after the cut-off.
		$forgotten = 0;
		$until     = time() + self::SECONDS;
		do {
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
				$wpdb->prepare(
					"SELECT c.id FROM %i c
					WHERE ( c.email <> '' OR c.phone <> '' OR c.first_name <> '' OR c.last_name <> '' OR c.note IS NOT NULL )
					AND EXISTS ( SELECT 1 FROM %i a WHERE a.client_id = c.id )
					AND NOT EXISTS ( SELECT 1 FROM %i a2 INNER JOIN %i b ON b.id = a2.booking_id WHERE a2.client_id = c.id AND b.end_utc >= %s )
					ORDER BY c.id ASC LIMIT %d",
					$clients,
					$people,
					$people,
					$bookings,
					$cutoff,
					self::BATCH
				)
			);
			foreach ( (array) $ids as $id ) {
				ARNSMESU_Bookings_Privacy::forget_client( (int) $id );
				$forgotten++;
			}
		} while ( count( (array) $ids ) === self::BATCH && time() < $until );

		return $forgotten;
	}
}
