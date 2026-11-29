<?php
/**
 * Donations: the donation tables (bilet-e/ONERI.md K21, K22, K24; PLAN.md section 3, schema 1).
 *
 * One set of {prefix}arnvx_don_* tables, the same in this plugin and in ARN Smart Vendix (same
 * columns, keys and schema version) so a site keeps its donations, donors, totals and receipt
 * numbers when it moves from one plugin to the other. This plugin writes a subset (one-off and
 * hand-recorded donations, fund 0, no tribute, wall or address); the other columns are kept as
 * they are:
 * - donations: one row per gift, with the campaign (the post of the default language), the
 *   donor, the amount, type, method, status (pending, paid, failed, cancelled, refunded), the
 *   WooCommerce order and line, the anonymous choice, the receipt number and the mark of the
 *   donor count (counts_campaign);
 * - donors: one row per e-mail address (lowercase), with the name and the WordPress account it
 *   belongs to;
 * - totals: per campaign (fund 0: the whole campaign) the amount raised, the number of paid
 *   donations and of donors, changed only by atomic statements (ARNSMESU_Donations_Ledger) and
 *   rebuilt by ARNSMESU_Donations_Totals::rebuild();
 * - sequences: per scope and year the last number given (receipt numbers).
 * Statuses are columns, never post statuses; every main table has created_gmt, updated_gmt and
 * the import marks (import_source, import_id, import_run, import_hash, unique per source). A
 * later schema only adds columns and keys: none is dropped or renamed.
 *
 * The tables are made on the admin path under a lock (admin_upgrade()); until the tables of
 * this release exist ready() is false (an autoloaded option compared, no query). Tables of an
 * older release are upgraded, under the same lock and once, by the first request that needs
 * them (upgrade()); no request makes them for the first time outside the admin path.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Schema {

	const DB_OPTION    = 'arnvx_don_schema';
	const DB_VERSION   = '1';
	const LOCK         = 'arnvx_don_schema_lock';
	const LOCK_SECONDS = 300;

	/** Seconds upgrade() waits for an upgrade another request is running. */
	const WAIT_SECONDS = 20;

	/** Table names without the site prefix, by short name. */
	const TABLES = array(
		'donations' => 'arnvx_don_donations',
		'donors'    => 'arnvx_don_donors',
		'totals'    => 'arnvx_don_totals',
		'sequences' => 'arnvx_don_sequences',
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
	 * Creates or upgrades the tables once for a manager on the admin path, while no other request does the same.
	 *
	 * @return void
	 */
	public static function admin_upgrade() {
		if ( self::ready() || ! ARNSMESU_Donations::can_manage() || ! self::take_lock() ) {
			return;
		}
		self::install();
		delete_option( self::LOCK );
	}

	/**
	 * Upgrades the tables of an older release on the first request that needs them (a payment
	 * event, a visitor's donation, a job), under admin_upgrade()'s lock; a request that finds
	 * another one upgrading waits for it (WAIT_SECONDS). Tables that were never made are left
	 * to the admin path.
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
	 * Column lists for dbDelta (one column per line, two spaces after PRIMARY KEY).
	 *
	 * @return string[] Short table name => column and key lines.
	 */
	private static function definitions() {
		$import  = "import_source varchar(20) DEFAULT NULL,\nimport_id varchar(64) DEFAULT NULL,\nimport_run bigint(20) unsigned DEFAULT NULL,\nimport_hash char(40) DEFAULT NULL,";
		$stamps  = "created_gmt datetime NOT NULL,\nupdated_gmt datetime NOT NULL,";
		$imports = "UNIQUE KEY import_ref (import_source,import_id),\nKEY import_run (import_run)";

		return array(
			'donations' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
fund_id bigint(20) unsigned NOT NULL DEFAULT 0,
donor_id bigint(20) unsigned NOT NULL DEFAULT 0,
first_name varchar(100) NOT NULL DEFAULT '',
last_name varchar(100) NOT NULL DEFAULT '',
amount decimal(19,4) NOT NULL DEFAULT 0,
fee_amount decimal(19,4) NOT NULL DEFAULT 0,
currency varchar(10) NOT NULL DEFAULT '',
type varchar(20) NOT NULL DEFAULT 'one_off',
method varchar(20) NOT NULL DEFAULT 'woocommerce',
status varchar(20) NOT NULL DEFAULT 'pending',
wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
wc_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
agreement_id bigint(20) unsigned DEFAULT NULL,
cycle_no int(10) unsigned DEFAULT NULL,
anonymous tinyint(1) unsigned NOT NULL DEFAULT 0,
wall tinyint(1) unsigned NOT NULL DEFAULT 0,
message text NULL,
message_status varchar(20) NOT NULL DEFAULT 'none',
tribute_type varchar(20) NOT NULL DEFAULT '',
tribute_name varchar(190) NOT NULL DEFAULT '',
tribute_notify_name varchar(190) NOT NULL DEFAULT '',
tribute_notify_email varchar(190) DEFAULT NULL,
tribute_notify_text text NULL,
tribute_sent_gmt datetime DEFAULT NULL,
counts_campaign tinyint(1) unsigned NOT NULL DEFAULT 0,
counts_fund tinyint(1) unsigned NOT NULL DEFAULT 0,
receipt_no varchar(40) DEFAULT NULL,
receipt_year smallint(5) unsigned DEFAULT NULL,
receipt_sent_gmt datetime DEFAULT NULL,
paid_utc datetime DEFAULT NULL,
ended_utc datetime DEFAULT NULL,
reference varchar(190) NOT NULL DEFAULT '',
note longtext NULL,
token_hash char(64) NOT NULL DEFAULT '',
ip_hash char(32) NOT NULL DEFAULT '',
lang varchar(20) NOT NULL DEFAULT '',
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
ended_by bigint(20) unsigned NOT NULL DEFAULT 0,
erased_gmt datetime DEFAULT NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
UNIQUE KEY receipt_no (receipt_no),
UNIQUE KEY agreement_cycle (agreement_id,cycle_no),
KEY campaign_status (campaign_id,status),
KEY donor_campaign (donor_id,campaign_id,status),
KEY status_created (status,created_gmt),
KEY ip_created (ip_hash,created_gmt),
KEY wc_item_id (wc_item_id),
KEY wc_order_id (wc_order_id),
KEY paid_utc (paid_utc),
{$imports}",
			'donors'    => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
email varchar(190) DEFAULT NULL,
first_name varchar(100) NOT NULL DEFAULT '',
last_name varchar(100) NOT NULL DEFAULT '',
address longtext NULL,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
last_paid_utc datetime DEFAULT NULL,
erased_gmt datetime DEFAULT NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
UNIQUE KEY email (email),
KEY user_id (user_id),
KEY last_paid_utc (last_paid_utc),
{$imports}",
			'totals'    => 'campaign_id bigint(20) unsigned NOT NULL DEFAULT 0,
fund_id bigint(20) unsigned NOT NULL DEFAULT 0,
raised decimal(19,4) NOT NULL DEFAULT 0,
donations int(11) NOT NULL DEFAULT 0,
donors int(11) NOT NULL DEFAULT 0,
updated_gmt datetime NOT NULL,
PRIMARY KEY  (campaign_id,fund_id)',
			'sequences' => 'scope varchar(20) NOT NULL,
year smallint(5) unsigned NOT NULL DEFAULT 0,
seq int(10) unsigned NOT NULL DEFAULT 0,
updated_gmt datetime NOT NULL,
PRIMARY KEY  (scope,year)',
		);
	}
}
