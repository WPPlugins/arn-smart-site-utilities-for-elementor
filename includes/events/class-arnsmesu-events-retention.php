<?php
/**
 * Events: the retention of the tickets' personal data (bilet-e/ONERI.md K42).
 *
 * With the setting "retention_days" above 0, the names, e-mail addresses and phones of the
 * orders and tickets of a date are erased that many days after the date ended
 * (ARNSMESU_Events_Privacy::anonymize()); the tickets stay as nameless numbers. No
 * country's rule is assumed: 0 (the default) keeps them. The daily job arnsmesu_tk_retention
 * runs in parts of BATCH orders and is scheduled only while a period is set; it also runs
 * after the module is switched off.
 *
 * An erasure asked before the event (ARNSMESU_Events_Privacy kept the tickets and marked
 * them, erase_after_event) is done by its own job arnsmesu_tk_erase right after the date ends,
 * whatever the period: a single event at the earliest end of the marked data, scheduled
 * again while marks remain; on the admin path an hourly check schedules it again when a
 * deactivation of the other edition cleared it.
 *
 * A date postponed without a new start has not ended, whatever its old end: both jobs leave its
 * data until it has a new date (ARNSMESU_Events_Status::postpone() schedules the erasure then).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Retention {

	/** The daily job. */
	const HOOK = 'arnsmesu_tk_retention';

	/** The job of the erasures asked before an event. */
	const DEFERRED_HOOK = 'arnsmesu_tk_erase';

	/** Transient of the hourly check that the job of the marked data is scheduled. */
	const CHECK = 'arnvx_tk_erase_check';

	/** Orders per run. */
	const BATCH = 200;

	/**
	 * Hooks the job and keeps it scheduled while a period is set (the schedule is checked
	 * on the admin path only).
	 *
	 * @param array $settings Module settings (ARNSMESU_Events::settings()).
	 * @return void
	 */
	public static function init( array $settings ) {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( self::DEFERRED_HOOK, array( __CLASS__, 'run_deferred' ) );
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}
		$next = wp_next_scheduled( self::HOOK );
		if ( (int) $settings['retention_days'] > 0 && false === $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		} elseif ( (int) $settings['retention_days'] <= 0 && false !== $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
		// A deactivation clears arnsmesu_tk_erase: marked data gets its job back, checked once an hour.
		if ( false === wp_next_scheduled( self::DEFERRED_HOOK ) && false === get_transient( self::CHECK ) && ARNSMESU_Events_Schema::ready() ) {
			set_transient( self::CHECK, 1, HOUR_IN_SECONDS );
			self::schedule_deferred();
		}
	}

	/**
	 * The job: erases the personal data of orders whose date ended more than the period ago.
	 *
	 * @return int Orders erased.
	 */
	public static function run() {
		global $wpdb;
		$days = (int) ARNSMESU_Events::settings()['retention_days'];
		if ( $days <= 0 || ! ARNSMESU_Events_Schema::upgrade() ) {
			return 0;
		}
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables, a daily job.
			$wpdb->prepare(
				'SELECT o.id FROM %i o INNER JOIN %i d ON d.id = o.occurrence_id WHERE o.erased_gmt IS NULL AND d.end_utc < %s AND d.status <> %s ORDER BY o.id ASC LIMIT %d',
				ARNSMESU_Events_Schema::table( 'orders' ),
				ARNSMESU_Events_Schema::table( 'occurrences' ),
				gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
				'postponed',
				self::BATCH
			)
		);
		$erased = 0;
		foreach ( (array) $ids as $id ) {
			$erased += ARNSMESU_Events_Privacy::anonymize( (int) $id ) ? 1 : 0;
		}
		// A full part: the rest goes in a run soon after, not a day later.
		if ( count( (array) $ids ) === self::BATCH ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::HOOK );
		}
		return $erased;
	}

	/**
	 * The job arnsmesu_tk_erase: erases the marked orders and tickets whose date has ended, then
	 * comes back for the next marked date.
	 *
	 * @return int Orders and tickets erased.
	 */
	public static function run_deferred() {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::upgrade() ) {
			return 0;
		}
		$orders  = ARNSMESU_Events_Schema::table( 'orders' );
		$dates   = ARNSMESU_Events_Schema::table( 'occurrences' );
		$tickets = ARNSMESU_Events_Schema::table( 'tickets' );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$erased  = 0;
		$ids     = $wpdb->get_col( $wpdb->prepare( 'SELECT o.id FROM %i o INNER JOIN %i d ON d.id = o.occurrence_id WHERE o.erase_after_event = 1 AND o.erased_gmt IS NULL AND d.end_utc < %s AND d.status <> %s ORDER BY o.id ASC LIMIT %d', $orders, $dates, $now, 'postponed', self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables, a job.
		foreach ( (array) $ids as $id ) {
			$erased += ARNSMESU_Events_Privacy::anonymize( (int) $id ) ? 1 : 0;
		}
		$held = $wpdb->get_results( $wpdb->prepare( 'SELECT t.id, t.order_id FROM %i t INNER JOIN %i o ON o.id = t.order_id INNER JOIN %i d ON d.id = o.occurrence_id WHERE t.erase_after_event = 1 AND d.end_utc < %s AND d.status <> %s ORDER BY t.id ASC LIMIT %d', $tickets, $orders, $dates, $now, 'postponed', self::BATCH ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables, a job.
		foreach ( (array) $held as $ticket ) {
			$erased += ARNSMESU_Events_Privacy::anonymize_holder( (int) $ticket['order_id'], '', array( (int) $ticket['id'] ) ) ? 1 : 0;
		}
		self::schedule_deferred( count( (array) $ids ) === self::BATCH || count( (array) $held ) === self::BATCH );
		return $erased;
	}

	/**
	 * Schedules arnsmesu_tk_erase at the earliest end of the marked data (unless it runs earlier).
	 *
	 * @param bool $soon A part was full: the rest in a few minutes.
	 * @return void
	 */
	public static function schedule_deferred( $soon = false ) {
		global $wpdb;
		$orders  = ARNSMESU_Events_Schema::table( 'orders' );
		$dates   = ARNSMESU_Events_Schema::table( 'occurrences' );
		$tickets = ARNSMESU_Events_Schema::table( 'tickets' );
		$ends    = array(
			$wpdb->get_var( $wpdb->prepare( 'SELECT MIN( d.end_utc ) FROM %i o INNER JOIN %i d ON d.id = o.occurrence_id WHERE o.erase_after_event = 1 AND o.erased_gmt IS NULL AND d.status <> %s', $orders, $dates, 'postponed' ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->get_var( $wpdb->prepare( 'SELECT MIN( d.end_utc ) FROM %i t INNER JOIN %i o ON o.id = t.order_id INNER JOIN %i d ON d.id = o.occurrence_id WHERE t.erase_after_event = 1 AND d.status <> %s', $tickets, $orders, $dates, 'postponed' ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		);
		$ends = array_filter( $ends );
		if ( ! $ends ) {
			return;
		}
		$at   = $soon ? time() + 5 * MINUTE_IN_SECONDS : max( time() + MINUTE_IN_SECONDS, strtotime( min( $ends ) . ' UTC' ) + 5 * MINUTE_IN_SECONDS );
		$next = wp_next_scheduled( self::DEFERRED_HOOK );
		if ( false === $next || $next > $at ) {
			wp_schedule_single_event( $at, self::DEFERRED_HOOK );
		}
	}
}
