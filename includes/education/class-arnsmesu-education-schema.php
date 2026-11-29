<?php
/**
 * Education: the education tables (bilet-e/ONERI.md K3, K30; PLAN.md section 3, schema 1).
 *
 * One set of {prefix}arnvx_ed_* tables, the same in this plugin and in ARN Smart Vendix (same
 * columns and keys) so a site keeps its intakes and enrolments when it moves from one plugin to
 * the other. ARN Smart Vendix keeps them at schema 2 (its lesson progress table added), which
 * this plugin counts as ready and never writes back down. This plugin makes all six tables of
 * schema 1 and writes two of them; the columns it does not write are kept as they are:
 * - intakes: the dated runs of a course (the post of the default language) with their label,
 *   dates, schedule text, price and status; this plugin writes no capacity (cap 0), no waiting
 *   list and no early-bird price (ARNSMESU_Education_Intakes);
 * - enrollments: a student's place in a course or an intake, bought in full through the sale
 *   service (source "purchase", plan "full"), with its status, the price stored when the
 *   enrolment started, the currency and the WooCommerce order and line
 *   (ARNSMESU_Education_Enrollments);
 * - applications, documents, consents and waitlist: the other edition's applications with their
 *   documents and consents, and its waiting lists; this plugin never writes them.
 * Statuses are columns, never post statuses; the main tables have created_gmt, updated_gmt and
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

final class ARNSMESU_Education_Schema {

	const DB_OPTION    = 'arnvx_ed_schema';
	const DB_VERSION   = '1';
	const LOCK         = 'arnvx_ed_schema_lock';
	const LOCK_SECONDS = 300;

	/** Seconds upgrade() waits for an upgrade another request is running. */
	const WAIT_SECONDS = 20;

	/** Table names without the site prefix, by short name. */
	const TABLES = array(
		'intakes'      => 'arnvx_ed_intakes',
		'applications' => 'arnvx_ed_applications',
		'documents'    => 'arnvx_ed_documents',
		'consents'     => 'arnvx_ed_consents',
		'waitlist'     => 'arnvx_ed_waitlist',
		'enrollments'  => 'arnvx_ed_enrollments',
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
		if ( self::ready() || ! ARNSMESU_Education::can_manage() || ! self::take_lock() ) {
			return;
		}
		self::install();
		delete_option( self::LOCK );
	}

	/**
	 * Upgrades the tables of an older release on the first request that needs them (a payment
	 * event, an enrolment, a job), under admin_upgrade()'s lock; a request that finds another
	 * one upgrading waits for it (WAIT_SECONDS). Tables that were never made are left to the
	 * admin path.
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
	 * Column lists for dbDelta (one column per line, two spaces after PRIMARY KEY), line for line
	 * the same as ARN Smart Vendix's.
	 *
	 * @return string[] Short table name => column and key lines.
	 */
	private static function definitions() {
		$import  = "import_source varchar(20) DEFAULT NULL,\nimport_id varchar(64) DEFAULT NULL,\nimport_run bigint(20) unsigned DEFAULT NULL,\nimport_hash char(40) DEFAULT NULL,";
		$stamps  = "created_gmt datetime NOT NULL,\nupdated_gmt datetime NOT NULL,";
		$imports = "UNIQUE KEY import_ref (import_source,import_id),\nKEY import_run (import_run)";

		return array(
			'intakes'      => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
course_id bigint(20) unsigned NOT NULL DEFAULT 0,
label varchar(190) NOT NULL DEFAULT '',
start_date date DEFAULT NULL,
end_date date DEFAULT NULL,
schedule text NULL,
cap int(10) unsigned NOT NULL DEFAULT 0,
taken int(10) unsigned NOT NULL DEFAULT 0,
waitlist tinyint(1) unsigned NOT NULL DEFAULT 0,
price decimal(19,4) DEFAULT NULL,
early_price decimal(19,4) DEFAULT NULL,
early_until date DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT 'open',
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY course_status (course_id,status),
KEY start_date (start_date),
{$imports}",
			'applications' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
course_id bigint(20) unsigned NOT NULL DEFAULT 0,
intake_id bigint(20) unsigned NOT NULL DEFAULT 0,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
email varchar(190) NOT NULL DEFAULT '',
email_verified_gmt datetime DEFAULT NULL,
student_name varchar(190) NOT NULL DEFAULT '',
student_email varchar(190) NOT NULL DEFAULT '',
student_dob text NULL,
minor tinyint(1) unsigned NOT NULL DEFAULT 0,
guardian_name varchar(190) NOT NULL DEFAULT '',
guardian_email varchar(190) NOT NULL DEFAULT '',
answers longtext NULL,
status varchar(20) NOT NULL DEFAULT 'received',
history longtext NULL,
note longtext NULL,
token_hash char(64) NOT NULL DEFAULT '',
enrollment_id bigint(20) unsigned NOT NULL DEFAULT 0,
decided_gmt datetime DEFAULT NULL,
lang varchar(20) NOT NULL DEFAULT '',
ip_hash char(32) NOT NULL DEFAULT '',
erased_gmt datetime DEFAULT NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY course_status (course_id,status),
KEY intake_status (intake_id,status),
KEY user_id (user_id),
KEY email (email),
KEY student_email (student_email),
KEY guardian_email (guardian_email),
KEY token_hash (token_hash),
KEY decided_gmt (decided_gmt),
KEY ip_created (ip_hash,created_gmt),
{$imports}",
			'documents'    => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
application_id bigint(20) unsigned NOT NULL DEFAULT 0,
doc_type varchar(64) NOT NULL DEFAULT '',
file varchar(255) NOT NULL DEFAULT '',
file_name text NULL,
mime varchar(100) NOT NULL DEFAULT '',
size bigint(20) unsigned NOT NULL DEFAULT 0,
deleted_gmt datetime DEFAULT NULL,
{$stamps}
PRIMARY KEY  (id),
KEY application_id (application_id)",
			'consents'     => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
application_id bigint(20) unsigned NOT NULL DEFAULT 0,
guardian_name varchar(190) NOT NULL DEFAULT '',
guardian_email varchar(190) NOT NULL DEFAULT '',
token_hash char(64) NOT NULL DEFAULT '',
token_expires_gmt datetime DEFAULT NULL,
withdraw_hash char(64) NOT NULL DEFAULT '',
result varchar(20) NOT NULL DEFAULT 'pending',
signed_name varchar(190) NOT NULL DEFAULT '',
text_version char(12) NOT NULL DEFAULT '',
verified_gmt datetime DEFAULT NULL,
decided_gmt datetime DEFAULT NULL,
ip_hash char(32) NOT NULL DEFAULT '',
reminders tinyint(3) unsigned NOT NULL DEFAULT 0,
reminded_gmt datetime DEFAULT NULL,
erased_gmt datetime DEFAULT NULL,
{$stamps}
PRIMARY KEY  (id),
UNIQUE KEY application_id (application_id),
KEY guardian_email (guardian_email),
KEY token_hash (token_hash),
KEY withdraw_hash (withdraw_hash),
KEY result_created (result,created_gmt)",
			'waitlist'     => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
intake_id bigint(20) unsigned NOT NULL DEFAULT 0,
application_id bigint(20) unsigned NOT NULL DEFAULT 0,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
email varchar(190) NOT NULL DEFAULT '',
student_name varchar(190) NOT NULL DEFAULT '',
status varchar(20) NOT NULL DEFAULT 'waiting',
offer_hash char(64) NOT NULL DEFAULT '',
offer_until datetime DEFAULT NULL,
enrollment_id bigint(20) unsigned NOT NULL DEFAULT 0,
erased_gmt datetime DEFAULT NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY intake_status (intake_id,status,id),
KEY application_id (application_id),
KEY email (email),
KEY offer_hash (offer_hash),
KEY offer_until (offer_until),
{$imports}",
			'enrollments'  => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
course_id bigint(20) unsigned NOT NULL DEFAULT 0,
intake_id bigint(20) unsigned NOT NULL DEFAULT 0,
application_id bigint(20) unsigned NOT NULL DEFAULT 0,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
email varchar(190) NOT NULL DEFAULT '',
student_name varchar(190) NOT NULL DEFAULT '',
guardian_email varchar(190) NOT NULL DEFAULT '',
source varchar(20) NOT NULL DEFAULT 'purchase',
status varchar(20) NOT NULL DEFAULT 'pending',
plan varchar(20) NOT NULL DEFAULT 'full',
price decimal(19,4) NOT NULL DEFAULT 0,
currency varchar(10) NOT NULL DEFAULT '',
early tinyint(1) unsigned NOT NULL DEFAULT 0,
sibling_percent decimal(5,2) NOT NULL DEFAULT 0,
seat_held tinyint(1) unsigned NOT NULL DEFAULT 0,
hold_until datetime DEFAULT NULL,
waitlist_id bigint(20) unsigned NOT NULL DEFAULT 0,
agreement_id bigint(20) unsigned DEFAULT NULL,
wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
wc_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
paid_utc datetime DEFAULT NULL,
ended_gmt datetime DEFAULT NULL,
lang varchar(20) NOT NULL DEFAULT '',
erased_gmt datetime DEFAULT NULL,
{$import}
{$stamps}
PRIMARY KEY  (id),
KEY course_intake (course_id,intake_id,status),
KEY intake_status (intake_id,status),
KEY application_id (application_id),
KEY user_id (user_id),
KEY email (email),
KEY guardian_email (guardian_email),
KEY hold_until (hold_until),
KEY agreement_id (agreement_id),
KEY wc_item_id (wc_item_id),
{$imports}",
		);
	}
}
