<?php
/**
 * Education: the retention of the students' personal data (bilet-e/ONERI.md K42).
 *
 * With the setting "retention_days" above 0, an enrolment loses the student's name and e-mail
 * address (ARNSMESU_Education_Privacy::anonymize()) that many days after it ended: after it was
 * cancelled or closed, after its intake's end date (its start date when it has no end), or after
 * its payment for a course without intakes. The enrolment stays as an anonymous record. No
 * country's rule is assumed: 0 (the default) keeps them.
 *
 * An enrolment that was started but never paid holds the student's name for nothing: after
 * ABANDONED_DAYS the same job closes it ("expired"; one cancelled by a failed payment stays
 * cancelled) and erases its name and e-mail address, whatever the setting.
 *
 * The daily job arnsmesu_ed_retention runs in parts of BATCH
 * enrolments within a time budget, is scheduled only while there is something to do (the module
 * on, or a retention period), and also runs after the module is switched off.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Retention {

	/** The daily job. */
	const HOOK = 'arnsmesu_ed_retention';

	/** Enrolments per part. */
	const BATCH = 100;

	/** Seconds one run may work. */
	const BUDGET = 20;

	/** Days after which an enrolment that was never paid is closed and its names erased. */
	const ABANDONED_DAYS = 30;

	/**
	 * Hooks the job and keeps it scheduled while there is something to keep short (the schedule is
	 * checked on the admin path only).
	 *
	 * @param array $settings Module settings (ARNSMESU_Education::settings()).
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
	 * The job: closes abandoned enrolments and erases the students whose enrolment ended longer
	 * ago than the period.
	 *
	 * @return int Enrolments erased.
	 */
	public static function run() {
		global $wpdb;
		if ( ! ARNSMESU_Education_Schema::upgrade() ) {
			return 0;
		}
		$table  = ARNSMESU_Education_Schema::table( 'enrollments' );
		$until  = time() + self::BUDGET;
		$erased = 0;

		$before = gmdate( 'Y-m-d H:i:s', time() - self::ABANDONED_DAYS * DAY_IN_SECONDS );
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ('pending', 'cancelled') AND paid_utc IS NULL AND erased_gmt IS NULL AND created_gmt < %s ORDER BY id ASC LIMIT %d", $table, $before, self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, a daily job.
			foreach ( array_map( 'intval', (array) $ids ) as $id ) {
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'expired', ended_gmt = %s WHERE id = %d AND status = 'pending' AND paid_utc IS NULL", $table, ARNSMESU_Education::now(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; a payment that came first keeps the row.
				if ( self::still_unpaid( $id ) ) {
					ARNSMESU_Education_Privacy::anonymize( $id );
					$erased++;
				}
			}
		} while ( count( (array) $ids ) === self::BATCH && time() < $until );

		$days = (int) ARNSMESU_Education::settings()['retention_days'];
		if ( $days <= 0 ) {
			return $erased;
		}
		$before = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		while ( time() < $until ) {
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables, a daily job.
				$wpdb->prepare(
					"SELECT e.id FROM %i AS e LEFT JOIN %i AS i ON i.id = e.intake_id WHERE e.erased_gmt IS NULL AND e.status <> 'pending' AND COALESCE(e.ended_gmt, CAST(i.end_date AS DATETIME), CAST(i.start_date AS DATETIME), e.paid_utc, e.created_gmt) < %s ORDER BY e.id ASC LIMIT %d",
					$table,
					ARNSMESU_Education_Schema::table( 'intakes' ),
					$before,
					self::BATCH
				)
			);
			foreach ( array_map( 'intval', (array) $ids ) as $id ) {
				ARNSMESU_Education_Privacy::anonymize( $id );
				$erased++;
			}
			if ( count( (array) $ids ) < self::BATCH ) {
				break;
			}
		}
		return $erased;
	}

	/**
	 * Whether an enrolment is still unpaid (read past the request's copy).
	 *
	 * @param int $id Enrolment.
	 * @return bool
	 */
	private static function still_unpaid( $id ) {
		$row = ARNSMESU_Education_Enrollments::get( $id, true );
		return is_array( $row ) && null === $row['paid_utc'] && in_array( $row['status'], array( 'expired', 'cancelled' ), true );
	}
}
