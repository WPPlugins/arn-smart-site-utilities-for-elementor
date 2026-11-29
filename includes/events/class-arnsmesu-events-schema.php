<?php
/**
 * Events: the ticket tables (bilet-e/ONERI.md K4, K13; PLAN.md section 3, schema 1).
 *
 * One set of {prefix}arnvx_tk_* tables, the same in this plugin and ARN Smart Vendix so a site keeps
 * its tickets when it moves from one to the other:
 * - occurrences: the dates of an event (one row for a single event; a recurring event of
 *   ARN Smart Vendix opens more), times in UTC and as local wall-clock time with the time zone,
 *   the date's status (scheduled, cancelled, postponed) and the queue of its notice
 *   e-mail to the ticket holders;
 * - stock: places per date and ticket type (type_key '' is the event's whole pool), cap
 *   NULL for no limit, taken = sold + held;
 * - orders: the buyer's order (the object of the payment kind "ticket"), with its lines
 *   (type, count, unit price at the moment of the hold), the hold and its status;
 * - tickets: one row per person, with the random id of the QR (uid), its version and the
 *   hashes of the QR text and the typed code.
 * Statuses are columns, never post statuses; every main table has created_gmt,
 * updated_gmt and the import marks (import_source, import_id, import_run, import_hash,
 * unique per source). A later schema only adds columns and keys: none is ever dropped or
 * renamed, so an update keeps every ticket and attendee.
 *
 * The tables are made on the admin path under a lock (admin_upgrade()); until the tables of
 * this release exist ready() is false (an autoloaded option compared, no query). Tables of
 * an older release are upgraded, under the same lock and once, by the first request that
 * needs them (upgrade()); no request makes them for the first time outside the admin path.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Schema {

	const DB_OPTION    = 'arnvx_tk_schema';
	const DB_VERSION   = '1';
	const LOCK         = 'arnvx_tk_schema_lock';
	const LOCK_SECONDS = 300;

	/** Seconds upgrade() waits for an upgrade another request is running. */
	const WAIT_SECONDS = 20;

	/** Table names without the site prefix, by short name. */
	const TABLES = array(
		'occurrences' => 'arnvx_tk_occurrences',
		'stock'       => 'arnvx_tk_stock',
		'orders'      => 'arnvx_tk_orders',
		'tickets'     => 'arnvx_tk_tickets',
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
		return self::is_current( self::autoloaded() );
	}

	/**
	 * The schema version as the autoloaded options of this request have it ('' when it is not
	 * there). install() and ARN Smart Vendix write it autoloaded, so this asks no query, also on
	 * a site that never made the tables (get_option() would ask the database for the missing
	 * option on every request; the module's start asks ready() on every request, also while the
	 * module is off).
	 *
	 * @return string
	 */
	private static function autoloaded() {
		$options = wp_load_alloptions();
		return isset( $options[ self::DB_OPTION ] ) ? (string) $options[ self::DB_OPTION ] : '';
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
	 * Creates or upgrades the tables once for a manager on the admin path, while no other request does the same.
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
	 * Upgrades the tables of an older release on the first request that needs them (a
	 * payment event, a visitor's order, a job), under admin_upgrade()'s lock; a request that
	 * finds another one upgrading waits for it (WAIT_SECONDS). Tables that were never made
	 * are left to the admin path.
	 *
	 * @return bool Whether the tables of this release exist now.
	 */
	public static function upgrade() {
		if ( self::ready() ) {
			return true;
		}
		if ( '' === self::autoloaded() ) {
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
	 * Column lists for dbDelta (one column per line, two spaces after PRIMARY KEY).
	 *
	 * @return string[] Short table name => column and key lines.
	 */
	private static function definitions() {
		$import  = "import_source varchar(20) DEFAULT NULL,\nimport_id varchar(64) DEFAULT NULL,\nimport_run bigint(20) unsigned DEFAULT NULL,\nimport_hash char(40) DEFAULT NULL,";
		$stamps  = "created_gmt datetime NOT NULL,\nupdated_gmt datetime NOT NULL,";
		$imports = "UNIQUE KEY import_ref (import_source,import_id),\nKEY import_run (import_run)";

		return array(
			'occurrences' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
event_id bigint(20) unsigned NOT NULL DEFAULT 0,
start_utc datetime NOT NULL,
end_utc datetime NOT NULL,
start_local datetime NOT NULL,
end_local datetime NOT NULL,
timezone varchar(64) NOT NULL DEFAULT '',
all_day tinyint(1) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'scheduled',
previous_start_utc datetime DEFAULT NULL,
notice_kind varchar(20) NOT NULL DEFAULT '',
notice_subject text NULL,
notice_body longtext NULL,
notice_after bigint(20) unsigned NOT NULL DEFAULT 0,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY event_start (event_id,start_utc),
KEY start_utc (start_utc),
KEY notice_kind (notice_kind),
{$imports}",
			'stock'       => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
occurrence_id bigint(20) unsigned NOT NULL DEFAULT 0,
type_key varchar(64) NOT NULL DEFAULT '',
cap int(10) unsigned DEFAULT NULL,
taken int(10) unsigned NOT NULL DEFAULT 0,
updated_gmt datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY occurrence_type (occurrence_id,type_key)",
			'orders'      => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
occurrence_id bigint(20) unsigned NOT NULL DEFAULT 0,
event_id bigint(20) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'pending',
order_lines longtext NULL,
quantity int(10) unsigned NOT NULL DEFAULT 0,
total decimal(19,4) NOT NULL DEFAULT 0,
currency varchar(10) NOT NULL DEFAULT '',
buyer_name varchar(190) NOT NULL DEFAULT '',
buyer_email varchar(190) NOT NULL DEFAULT '',
buyer_phone varchar(40) NOT NULL DEFAULT '',
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
hold_until_utc datetime DEFAULT NULL,
wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
wc_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
token_hash char(64) NOT NULL DEFAULT '',
ip_hash char(32) NOT NULL DEFAULT '',
lang varchar(20) NOT NULL DEFAULT '',
paid_gmt datetime DEFAULT NULL,
resent_gmt datetime DEFAULT NULL,
erased_gmt datetime DEFAULT NULL,
erase_after_event tinyint(1) unsigned NOT NULL DEFAULT 0,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY occurrence_status (occurrence_id,status),
KEY status_hold (status,hold_until_utc),
KEY buyer_email (buyer_email),
KEY user_id (user_id),
KEY ip_created (ip_hash,created_gmt),
KEY wc_order_id (wc_order_id),
KEY erase_after_event (erase_after_event),
{$imports}",
			'tickets'     => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
order_id bigint(20) unsigned NOT NULL DEFAULT 0,
occurrence_id bigint(20) unsigned NOT NULL DEFAULT 0,
event_id bigint(20) unsigned NOT NULL DEFAULT 0,
type_key varchar(64) NOT NULL DEFAULT '',
type_name varchar(190) NOT NULL DEFAULT '',
uid char(22) NOT NULL,
qr_ver smallint(5) unsigned NOT NULL DEFAULT 1,
qr_hash char(64) NOT NULL DEFAULT '',
code_hash char(64) NOT NULL DEFAULT '',
holder_name varchar(190) NOT NULL DEFAULT '',
holder_email varchar(190) NOT NULL DEFAULT '',
extra_fields longtext NULL,
status varchar(20) NOT NULL DEFAULT 'valid',
request varchar(20) NOT NULL DEFAULT 'none',
checked_in_utc datetime DEFAULT NULL,
checked_in_by bigint(20) unsigned NOT NULL DEFAULT 0,
checked_in_session bigint(20) unsigned NOT NULL DEFAULT 0,
legacy_hash varchar(64) DEFAULT NULL,
erase_after_event tinyint(1) unsigned NOT NULL DEFAULT 0,
{$import}
{$stamps}
PRIMARY KEY  (id),
UNIQUE KEY uid (uid),
KEY order_id (order_id),
KEY occurrence_status (occurrence_id,status),
KEY code_hash (code_hash),
KEY qr_hash (qr_hash),
KEY holder_email (holder_email),
KEY legacy_hash (legacy_hash),
KEY erase_after_event (erase_after_event),
{$imports}",
		);
	}
}
