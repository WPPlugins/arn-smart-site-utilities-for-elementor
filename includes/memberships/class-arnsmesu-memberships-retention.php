<?php
/**
 * Memberships: the daily job of the member rows (bilet-e/ONERI.md K42).
 *
 * - Active rows past their end become expired (ARNSMESU_Memberships_Members::expire_due(); the
 *   access check does not wait for it).
 * - With the setting "retention_days" above 0, a row that ended (cancelled or expired) more than
 *   that many days ago loses its personal data (ARNSMESU_Memberships_Privacy::anonymize()); it
 *   stays as an anonymous count of its plan. No country's rule is assumed: 0 (the default) keeps
 *   it.
 * The job arnsmesu_ms_retention runs in parts of BATCH rows, is
 * scheduled only while there is something to do (the module on, or a retention period), and also
 * runs after the module is switched off.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships_Retention {

	/** The daily job. */
	const HOOK = 'arnsmesu_ms_retention';

	/** Rows erased per run. */
	const BATCH = 200;

	/**
	 * Hooks the job and keeps it scheduled while there is something to do (the schedule is checked
	 * on the admin path only).
	 *
	 * @param array $settings Module settings (ARNSMESU_Memberships::settings()).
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
	 * The job: expires the rows past their end and erases the rows that ended longer ago than the
	 * period.
	 *
	 * @return int Rows erased.
	 */
	public static function run() {
		global $wpdb;
		if ( ! ARNSMESU_Memberships_Schema::upgrade() ) {
			return 0;
		}
		ARNSMESU_Memberships_Members::expire_due();

		$days = (int) ARNSMESU_Memberships::settings()['retention_days'];
		if ( $days <= 0 ) {
			return 0;
		}
		$before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$ids    = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE erased_gmt IS NULL AND status IN (%s, %s) AND ended_utc IS NOT NULL AND ended_utc < %s ORDER BY id ASC LIMIT %d', ARNSMESU_Memberships_Schema::table( 'members' ), 'cancelled', 'expired', $before, self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, a daily job.
		$erased = 0;
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			$done = ARNSMESU_Memberships_Privacy::anonymize( $id );
			if ( $done['removed'] ) {
				$erased++;
			}
		}
		return $erased;
	}
}
