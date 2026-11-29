<?php
/**
 * Bookings: the one calendar of this plugin.
 *
 * The free edition books on a single resource named "Calendar" (kind staff, one
 * at a time); every service it saves is given by it, and its hours are the
 * site's weekly hours and closing days. The row lives in the shared resources
 * table, so ARN Smart Vendix sees it as a staff member after a move. Its id is
 * kept in an option of this plugin; the row is made the first time the
 * Appointments screen or the setup wizard needs it (admin path only).
 *
 * When the tables already hold other staff, rooms or equipment (data of ARN Smart
 * Vendix), they are left as they are: this plugin offers and books times on the
 * Calendar only, and the screen says so.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Calendar {

	/** Option: id of the Calendar resource (autoloaded; read by every booking request). */
	const OPTION = 'arnsmesu_bookings_calendar';

	/** Start times every this many minutes on a new Calendar (H2-3). */
	const DEFAULT_STEP = 15;

	/**
	 * Id of the Calendar, 0 before it is made.
	 *
	 * @return int
	 */
	public static function id() {
		return absint( get_option( self::OPTION, 0 ) );
	}

	/**
	 * The Calendar's resource row, or null while it does not exist.
	 *
	 * @return array|null
	 */
	public static function row() {
		global $wpdb;
		$id = self::id();
		if ( ! $id || ! ARNSMESU_Bookings_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'resources' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/**
	 * Makes the Calendar when it does not exist yet (and switches it on when it was
	 * switched off elsewhere): the admin path and the setup wizard only.
	 *
	 * @return int Calendar id, 0 while the tables are not ready.
	 */
	public static function ensure() {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return 0;
		}
		$table = ARNSMESU_Bookings_Schema::table( 'resources' );
		$row   = self::row();
		if ( $row ) {
			if ( 'active' !== $row['status'] ) {
				$wpdb->update( $table, array( 'status' => 'active', 'updated_gmt' => current_time( 'mysql', true ) ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			}
			return (int) $row['id'];
		}
		$now  = current_time( 'mysql', true );
		$done = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			$table,
			array(
				'kind'        => 'staff',
				'name'        => __( 'Calendar', 'arn-smart-site-utilities-for-elementor' ),
				'capacity'    => 1,
				'quantity'    => 1,
				'status'      => 'active',
				'settings'    => wp_json_encode( array( 'step' => self::DEFAULT_STEP ) ),
				'created_gmt' => $now,
				'updated_gmt' => $now,
			)
		);
		if ( false === $done ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		update_option( self::OPTION, $id, true );
		return $id;
	}

	/**
	 * The Calendar's grid of start times in minutes (0: the service's length).
	 *
	 * @param array|null $row Calendar row (row() when null).
	 * @return int
	 */
	public static function step( $row = null ) {
		$row      = null === $row ? self::row() : $row;
		$settings = $row ? json_decode( (string) $row['settings'], true ) : null;
		return is_array( $settings ) && ! empty( $settings['step'] ) ? (int) $settings['step'] : 0;
	}

	/**
	 * Saves the grid of start times.
	 *
	 * @param int $step Minutes (5–240).
	 * @return void
	 */
	public static function save_step( $step ) {
		global $wpdb;
		$row = self::row();
		if ( ! $row ) {
			return;
		}
		$settings         = json_decode( (string) $row['settings'], true );
		$settings         = is_array( $settings ) ? $settings : array();
		$settings['step'] = max( 5, min( 240, (int) $step ) );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'resources' ),
			array(
				'settings'    => wp_json_encode( $settings ),
				'updated_gmt' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $row['id'] )
		);
	}

	/**
	 * Time zone of the Calendar: its own when it has one (set by ARN Smart Vendix), else the site's.
	 *
	 * @param array|null $row Calendar row (row() when null).
	 * @return DateTimeZone
	 */
	public static function zone( $row = null ) {
		$row  = null === $row ? self::row() : $row;
		$zone = $row ? ARNSMESU_Bookings_Time::zone( (string) $row['timezone'] ) : null;
		return null === $zone ? wp_timezone() : $zone;
	}

	/**
	 * Resources in the tables other than the Calendar (staff, rooms or equipment of ARN Smart Vendix).
	 *
	 * @return int
	 */
	public static function others() {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id <> %d', ARNSMESU_Bookings_Schema::table( 'resources' ), self::id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}
}
