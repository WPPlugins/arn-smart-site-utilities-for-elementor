<?php
/**
 * Donations: the retention of the donors' personal data (bilet-e/ONERI.md K42).
 *
 * With the setting "retention_days" above 0, a donor whose last donation is older than that many
 * days loses the name and e-mail address, and their donations the names
 * (ARNSMESU_Donations_Privacy::anonymize()); the donations stay as anonymous financial records
 * with their receipt numbers. A donor with a monthly donation made with ARN Smart Vendix keeps
 * their data (this plugin cannot see whether it still runs). No country's rule is assumed: 0 (the
 * default) keeps them. The daily job arnsmesu_don_retention runs in parts of BATCH donors, is
 * scheduled only while there is something to do, and also runs after the module is switched off.
 *
 * A donation that was started but never paid holds the donor's name for nothing: after
 * ABANDONED_DAYS the same job marks it cancelled (it never counted) and erases its names.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Retention {

	/** The daily job. */
	const HOOK = 'arnsmesu_don_retention';

	/** Donors per run. */
	const BATCH = 100;

	/** Days after which a donation that was never paid is closed and its names erased. */
	const ABANDONED_DAYS = 30;

	/**
	 * Hooks the job and keeps it scheduled while there is something to keep short (the schedule is
	 * checked on the admin path only).
	 *
	 * @param array $settings Module settings (ARNSMESU_Donations::settings()).
	 * @return void
	 */
	public static function init( array $settings ) {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}
		$next = wp_next_scheduled( self::HOOK );
		$work = (int) $settings['retention_days'] > 0 || ! empty( $settings['enabled'] );
		if ( $work && false === $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( ! $work && false !== $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * The job: closes abandoned donations and erases the donors whose last donation is older than
	 * the period.
	 *
	 * @return int Donors erased.
	 */
	public static function run() {
		global $wpdb;
		if ( ! ARNSMESU_Donations_Schema::upgrade() ) {
			return 0;
		}
		$donations = ARNSMESU_Donations_Schema::table( 'donations' );
		$abandoned = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s AND type = %s AND created_gmt < %s ORDER BY id ASC LIMIT %d', $donations, 'pending', 'one_off', gmdate( 'Y-m-d H:i:s', time() - self::ABANDONED_DAYS * DAY_IN_SECONDS ), self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, a daily job.
		foreach ( array_map( 'intval', (array) $abandoned ) as $id ) {
			if ( ARNSMESU_Donations_Ledger::end( $id, 'cancelled', array( 'pending' ) ) ) {
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET first_name = '', last_name = '', ip_hash = '' WHERE id = %d", $donations, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				ARNSMESU_Donations_Ledger::forget( $id );
			}
		}

		$days = (int) ARNSMESU_Donations::settings()['retention_days'];
		if ( $days <= 0 ) {
			return 0;
		}
		$before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$ids    = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables, a daily job.
			$wpdb->prepare(
				'SELECT p.id FROM %i AS p WHERE p.erased_gmt IS NULL AND COALESCE(p.last_paid_utc, p.created_gmt) < %s AND NOT EXISTS ( SELECT 1 FROM %i AS d WHERE d.donor_id = p.id AND ( d.created_gmt >= %s OR d.type = %s ) ) ORDER BY p.id ASC LIMIT %d',
				ARNSMESU_Donations_Schema::table( 'donors' ),
				$before,
				$donations,
				$before,
				'recurring',
				self::BATCH
			)
		);
		$erased = 0;
		foreach ( array_map( 'intval', (array) $ids ) as $donor_id ) {
			do {
				$done = ARNSMESU_Donations_Privacy::anonymize( $donor_id );
			} while ( ! $done['finished'] );
			$erased++;
		}
		return $erased;
	}
}
