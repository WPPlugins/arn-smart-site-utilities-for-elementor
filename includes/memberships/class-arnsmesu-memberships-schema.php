<?php
/**
 * Memberships: the membership tables (bilet-e/ONERI.md K26; PLAN.md section 3, schema 1).
 *
 * One set of {prefix}arnvx_ms_* tables, the same in this plugin and in ARN Smart Vendix (same
 * columns, keys and schema version) so a site keeps its members when it moves from one plugin to
 * the other. This plugin makes all five and writes the members only (no card, visit, volunteer or
 * shift; the other columns are kept as they are):
 * - members: one row per account and plan (UNIQUE user_plan "<user>:<plan>", emptied when the row
 *   is made anonymous; a member who joins the same plan again keeps the row), with the status
 *   (pending, active, past_due, cancelled, expired), where it came from (purchase, admin, import,
 *   free), the start and the end (expires_utc; NULL: no end), the WooCommerce order and line of
 *   the last one-off payment and the member number;
 * - visits, volunteers, shifts, shift_signups: ARN Smart Vendix's member desk, volunteers and
 *   shifts.
 * Statuses are columns, never post statuses; every main table has created_gmt, updated_gmt and
 * the import marks (import_source, import_id, import_run, import_hash, unique per source). A
 * later schema only adds columns and keys: none is dropped or renamed.
 *
 * The tables are made on the admin path under a lock (admin_upgrade()); until the tables of this
 * release exist ready() is false (an autoloaded option compared, no query). Tables of an older
 * release are upgraded, under the same lock and once, by the first request that needs them
 * (upgrade()); no request makes them for the first time outside the admin path.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships_Schema {

	const DB_OPTION    = 'arnvx_ms_schema';
	const DB_VERSION   = '1';
	const LOCK         = 'arnvx_ms_schema_lock';
	const LOCK_SECONDS = 300;

	/** Seconds upgrade() waits for an upgrade another request is running. */
	const WAIT_SECONDS = 20;

	/** Table names without the site prefix, by short name. */
	const TABLES = array(
		'members'       => 'arnvx_ms_members',
		'visits'        => 'arnvx_ms_visits',
		'volunteers'    => 'arnvx_ms_volunteers',
		'shifts'        => 'arnvx_ms_shifts',
		'shift_signups' => 'arnvx_ms_shift_signups',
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
	 * Creates or upgrades the tables once for a manager on the admin path, while no other request
	 * does the same. Tables made for the first time also rebuild the list of members-only posts
	 * from their rules (an uninstall that deleted the data removes the list, not the posts' rules).
	 *
	 * @return void
	 */
	public static function admin_upgrade() {
		if ( self::ready() || ! ARNSMESU_Memberships::can_manage() || ! self::take_lock() ) {
			return;
		}
		$first = '' === (string) get_option( self::DB_OPTION, '' );
		self::install();
		delete_option( self::LOCK );
		if ( $first ) {
			ARNSMESU_Memberships_Access::rebuild();
		}
	}

	/**
	 * Upgrades the tables of an older release on the first request that needs them (a payment
	 * event, a sign-up, a job), under admin_upgrade()'s lock; a request that finds another one
	 * upgrading waits for it (WAIT_SECONDS). Tables that were never made are left to the admin path.
	 *
	 * @return bool Whether the tables of this release exist now.
	 */
	public static function upgrade() {
		if ( self::ready() ) {
			return true;
		}
		if ( '' === (string) get_option( self::DB_OPTION, '' ) ) {
			return false;
		}
		if ( self::take_lock() ) {
			self::install();
			delete_option( self::LOCK );
			return self::ready();
		}
		$until = time() + self::WAIT_SECONDS;
		while ( time() < $until ) {
			usleep( 250000 );
			if ( self::is_current( self::stored_version() ) ) {
				// The other request finished: this request's option cache follows.
				wp_cache_delete( 'alloptions', 'options' );
				wp_cache_delete( self::DB_OPTION, 'options' );
				return self::ready();
			}
		}
		return false;
	}

	/**
	 * Creates or upgrades the tables (admin path and upgrade() only).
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
		} else {
			// Another request may have written it while this one upgraded too: this request's option cache follows.
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( self::DB_OPTION, 'options' );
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
	 * The schema version as stored now, read past every cache (another request may have just written it).
	 *
	 * @return string
	 */
	private static function stored_version() {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::DB_OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The value another request may have written a moment ago.
	}

	/**
	 * Column lists for dbDelta (one column per line, two spaces after PRIMARY KEY). ARN Smart
	 * Vendix keeps the same lists: change both together.
	 *
	 * @return string[] Short table name => column and key lines.
	 */
	private static function definitions() {
		$import  = "import_source varchar(20) DEFAULT NULL,\nimport_id varchar(64) DEFAULT NULL,\nimport_run bigint(20) unsigned DEFAULT NULL,\nimport_hash char(40) DEFAULT NULL,";
		$stamps  = "created_gmt datetime NOT NULL,\nupdated_gmt datetime NOT NULL,";
		$imports = "UNIQUE KEY import_ref (import_source,import_id),\nKEY import_run (import_run)";

		return array(
			'members'       => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
user_plan varchar(41) DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT 'pending',
source varchar(20) NOT NULL DEFAULT 'purchase',
started_utc datetime DEFAULT NULL,
expires_utc datetime DEFAULT NULL,
agreement_id bigint(20) unsigned NOT NULL DEFAULT 0,
wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
wc_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
member_no varchar(20) NOT NULL DEFAULT '',
card_uid char(22) DEFAULT NULL,
card_ver smallint(5) unsigned NOT NULL DEFAULT 1,
code_hash char(64) NOT NULL DEFAULT '',
directory tinyint(1) unsigned NOT NULL DEFAULT 0,
last_visit_utc datetime DEFAULT NULL,
note longtext NULL,
cancelled_utc datetime DEFAULT NULL,
ended_utc datetime DEFAULT NULL,
erased_gmt datetime DEFAULT NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
UNIQUE KEY user_plan (user_plan),
UNIQUE KEY card_uid (card_uid),
KEY user_id (user_id),
KEY plan_status (plan_id,status),
KEY status_expires (status,expires_utc),
KEY agreement_id (agreement_id),
KEY wc_item_id (wc_item_id),
KEY code_hash (code_hash),
KEY ended_utc (ended_utc),
{$imports}",
			'visits'        => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
member_id bigint(20) unsigned NOT NULL DEFAULT 0,
plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
visited_utc datetime NOT NULL,
place varchar(60) NOT NULL DEFAULT '',
staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
session_id bigint(20) unsigned NOT NULL DEFAULT 0,
result varchar(10) NOT NULL DEFAULT 'ok',
created_gmt datetime NOT NULL,
PRIMARY KEY  (id),
KEY member_time (member_id,visited_utc),
KEY visited_utc (visited_utc)",
			'volunteers'    => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
email varchar(190) DEFAULT NULL,
name varchar(190) NOT NULL DEFAULT '',
phone varchar(40) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'applied',
skills text NULL,
note longtext NULL,
erased_gmt datetime DEFAULT NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
UNIQUE KEY email (email),
KEY user_id (user_id),
KEY status (status),
{$imports}",
			'shifts'        => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
title varchar(190) NOT NULL DEFAULT '',
place varchar(190) NOT NULL DEFAULT '',
start_utc datetime NOT NULL,
end_utc datetime NOT NULL,
start_local datetime DEFAULT NULL,
timezone varchar(64) NOT NULL DEFAULT '',
cap int(10) unsigned DEFAULT NULL,
taken int(10) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'open',
reminded tinyint(1) unsigned NOT NULL DEFAULT 0,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY status_start (status,start_utc),
{$imports}",
			'shift_signups' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
shift_id bigint(20) unsigned NOT NULL DEFAULT 0,
volunteer_id bigint(20) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'signed',
hours decimal(6,2) NOT NULL DEFAULT 0,
{$stamps}
PRIMARY KEY  (id),
UNIQUE KEY shift_volunteer (shift_id,volunteer_id),
KEY volunteer_status (volunteer_id,status)",
		);
	}
}
