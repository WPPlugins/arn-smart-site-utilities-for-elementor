<?php
/**
 * Gate: the door tables (bilet-e/ONERI.md K7, K10; PLAN.md section 3, schema arnvx_gate_schema 1).
 *
 * One set of {prefix}arnvx_gate_* tables, the same in this plugin and in ARN Smart Vendix (a site
 * that moves from one to the other keeps its door log):
 * - sessions: one row per scanning device and staff member: the scope (dates, and in Pro the
 *   ticket types of its lane), the mode (tickets; members in wave e6), start, last contact,
 *   end and why, the hash of the offline sync token and when the session expires. active_slot
 *   is 'site' for the one open session of this plugin (a unique key: two devices can
 *   never both hold it) and NULL otherwise;
 * - scans: one row per scan: the ticket (or member, wave e6), its date, the result, the
 *   session and staff member, the time on the device and on arrival, whether it was decided
 *   offline. client_ref is the device's id of a scan, unique per session: a scan sent twice
 *   (a slow answer, a sync retried) is decided once. No name or e-mail is written here.
 * A later schema only adds columns and keys.
 *
 * The tables are made on the admin path under a lock (admin_upgrade()), like the ticket
 * tables; ready() compares an autoloaded option, no query.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Schema {

	const DB_OPTION    = 'arnvx_gate_schema';
	const DB_VERSION   = '1';
	const LOCK         = 'arnvx_gate_schema_lock';
	const LOCK_SECONDS = 300;

	/** Table names without the site prefix, by short name. */
	const TABLES = array(
		'sessions' => 'arnvx_gate_sessions',
		'scans'    => 'arnvx_gate_scans',
	);

	/**
	 * Full name of one table.
	 *
	 * @param string $name Short name (a key of TABLES).
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . self::TABLES[ $name ];
	}

	/**
	 * Whether the tables of this release exist (an autoloaded option, no query).
	 *
	 * @return bool
	 */
	public static function ready() {
		return self::is_current( (string) get_option( self::DB_OPTION, '' ) );
	}

	/**
	 * Whether a stored schema version is this release's or a later one. ARN Smart Vendix
	 * keeps the same tables and may keep them at a higher version (its own columns and tables
	 * added); this plugin uses them as they are and never writes the version back down.
	 *
	 * @param string $stored The stored version ('' when the tables were never made).
	 * @return bool
	 */
	private static function is_current( $stored ) {
		return '' !== $stored && version_compare( $stored, self::DB_VERSION, '>=' );
	}

	/**
	 * Creates or upgrades the tables once for a manager on the admin path, while no other
	 * request does the same.
	 *
	 * @return void
	 */
	public static function admin_upgrade() {
		if ( self::ready() || ! ARNSMESU_Events::can_manage() || ! self::take_lock() ) {
			return;
		}
		self::install();
		delete_option( self::LOCK );
	}

	/**
	 * Creates or upgrades the tables (admin path only).
	 *
	 * @return bool Whether every table exists afterwards.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		foreach ( self::definitions() as $name => $columns ) {
			$table = self::table( $name );
			dbDelta( "CREATE TABLE {$table} (\n{$columns}\n) {$collate};" );
		}

		foreach ( array_keys( self::TABLES ) as $name ) {
			$table = self::table( $name );
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check on the admin path.
				return false;
			}
		}
		if ( ! self::is_current( self::stored_version() ) ) {
			update_option( self::DB_OPTION, self::DB_VERSION, true );
		}
		return true;
	}

	/**
	 * Drops the tables and forgets their version (tests; the uninstaller drops them by name).
	 *
	 * @return void
	 */
	public static function drop() {
		global $wpdb;
		foreach ( array_keys( self::TABLES ) as $name ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Tests and full cleanup.
		}
		delete_option( self::DB_OPTION );
		delete_option( self::LOCK );
	}

	/**
	 * Takes the upgrade lock (an option with the time), or a lock left by a request that stopped.
	 *
	 * @return bool
	 */
	private static function take_lock() {
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			if ( (int) get_option( self::LOCK ) > time() - self::LOCK_SECONDS ) {
				return false;
			}
			update_option( self::LOCK, time(), false );
		}
		return true;
	}

	/**
	 * The schema version as stored now, read past every cache (ARN Smart Vendix may have just written it).
	 *
	 * @return string
	 */
	private static function stored_version() {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::DB_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The value another request may have written a moment ago.
	}

	/**
	 * Column lists for dbDelta (one column per line, two spaces after PRIMARY KEY).
	 *
	 * @return string[] Short table name => column and key lines.
	 */
	private static function definitions() {
		return array(
			'sessions' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
device varchar(60) NOT NULL DEFAULT '',
mode varchar(10) NOT NULL DEFAULT 'tickets',
scope longtext NULL,
active_slot varchar(20) DEFAULT NULL,
started_utc datetime NOT NULL,
last_seen_utc datetime NOT NULL,
ended_utc datetime DEFAULT NULL,
end_reason varchar(20) NOT NULL DEFAULT '',
expires_utc datetime NOT NULL,
sync_hash char(64) NOT NULL DEFAULT '',
code_fails smallint(5) unsigned NOT NULL DEFAULT 0,
code_fail_since datetime DEFAULT NULL,
blocked_until_utc datetime DEFAULT NULL,
rate_window int(10) unsigned NOT NULL DEFAULT 0,
rate_count int(10) unsigned NOT NULL DEFAULT 0,
created_gmt datetime NOT NULL,
updated_gmt datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY active_slot (active_slot),
KEY staff_open (staff_id,ended_utc),
KEY expires_utc (expires_utc)",
			'scans'    => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
session_id bigint(20) unsigned NOT NULL DEFAULT 0,
staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
mode varchar(10) NOT NULL DEFAULT 'tickets',
ticket_id bigint(20) unsigned NOT NULL DEFAULT 0,
member_id bigint(20) unsigned NOT NULL DEFAULT 0,
occurrence_id bigint(20) unsigned NOT NULL DEFAULT 0,
result varchar(24) NOT NULL DEFAULT '',
source varchar(10) NOT NULL DEFAULT 'qr',
offline tinyint(1) unsigned NOT NULL DEFAULT 0,
client_ref varchar(32) DEFAULT NULL,
scanned_utc datetime NOT NULL,
arrived_utc datetime NOT NULL,
created_gmt datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY session_ref (session_id,client_ref),
KEY occurrence_result (occurrence_id,result),
KEY ticket_id (ticket_id),
KEY arrived_utc (arrived_utc)",
		);
	}
}
