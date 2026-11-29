<?php
/**
 * Forms (VDX-F-050): the table of the form entries.
 *
 * {prefix}arnvx_form_entries keeps one row per message sent with an ARN Form
 * widget. ARN Smart Vendix keeps its entries in the same table with the same
 * columns, so the entries stay where they are when a site moves from this
 * plugin to Vendix (and back):
 *
 * - form_key: "<post ID>:<Elementor element ID>" of the widget; post_id is its
 *   post (a page or a template) for the filters of the list;
 * - form_type, form_name: the template of the form and its name when it was sent;
 * - status: new, read or spam (spam is kept for ARNSMESU_Forms::SPAM_DAYS days);
 * - spam_reason: why a message was taken for spam (honeypot, too-fast, duplicate);
 * - email: the sender's e-mail address (lower case), for the personal data tools;
 * - fields: JSON list of the fields as sent: name, label, type and value;
 * - page_url: the page the form was sent from;
 * - ip_hash: keyed hash of the sender's network address (never the address
 *   itself; empty while the setting is off), for the rate limit;
 * - content_hash: hash of the form and its values, for the duplicate window;
 * - created_gmt: when it was sent;
 * - notify_status, notified_to (version 2): the notification e-mail: sent,
 *   failed (wp_mail() refused it), off (the widget sends none) or spam, and the
 *   recipient it went (or should have gone) to; empty for entries of version 1.
 * - lang (version 3, VDX-D-03): on a site with WPML or Polylang the language of
 *   the page the message was sent from (a language code: en, pt-br); empty
 *   without one and for entries of earlier versions.
 * - expires_gmt: only in the table of ARN Smart Vendix 4.0.0 (its schema 4,
 *   DEFAULT NULL), a keeping time a form gave its entries. This plugin does not
 *   make it; while the column is there it writes it for a form that Vendix gave
 *   such a time (its other rows get NULL) and its cleanup keeps that time
 *   (ARNSMESU_Forms_Submit, ARNSMESU_Forms_Entries).
 *
 * The table is created and upgraded only on the admin path (admin_init of an
 * administrator, under a lock); a visitor request never runs dbDelta. Until the
 * schema of this release is in place, ready() is false and the form answers
 * that it cannot take messages yet.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Schema {

	const DB_OPTION    = 'arnsmesu_forms_db';
	const DB_VERSION   = '3';
	const LOCK         = 'arnsmesu_forms_db_lock';
	const LOCK_SECONDS = 300;

	/** Table name without the site prefix; the same table as in ARN Smart Vendix. */
	const ENTRIES = 'arnvx_form_entries';

	/** The schema version option of ARN Smart Vendix, which uses the same table. */
	const PRO_DB_OPTION = 'arnvx_forms_db';

	/** The option of the key ARN Smart Vendix 4.0.0 encrypts values of the table with (ARNSMESU_Forms_Sealed). */
	const PRO_KEY_OPTION = 'arnvx_forms_key';

	/**
	 * Full name of the entries table.
	 *
	 * @return string
	 */
	public static function entries_table() {
		global $wpdb;
		return $wpdb->prefix . self::ENTRIES;
	}

	/**
	 * Whether the table of this release exists. install() writes the version as an
	 * autoloaded option, so it is read from the autoloaded options without a query.
	 *
	 * @return bool
	 */
	public static function ready() {
		$options = wp_load_alloptions();
		return isset( $options[ self::DB_OPTION ] ) && self::DB_VERSION === $options[ self::DB_OPTION ];
	}

	/**
	 * Creates or upgrades the table once for an administrator on the admin path,
	 * while no other request does the same.
	 *
	 * @return void
	 */
	public static function admin_upgrade() {
		if ( self::ready() || ! current_user_can( ARNSMESU_Forms::CAP ) ) {
			return;
		}
		if ( ! self::take_lock() ) {
			return;
		}
		self::install();
		ARNSMESU_Admin::release_row_lock( self::LOCK );
	}

	/**
	 * One upgrade at a time (an atomic lock row, ARNSMESU_Admin::take_row_lock()); a lock left
	 * by a broken request expires after LOCK_SECONDS.
	 *
	 * @return bool
	 */
	private static function take_lock() {
		return ARNSMESU_Admin::take_row_lock( self::LOCK, self::LOCK_SECONDS );
	}

	/**
	 * Creates or upgrades the table (admin path only, see admin_upgrade()).
	 *
	 * @return bool Whether the table exists afterwards.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::entries_table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
form_key varchar(80) NOT NULL,
post_id bigint(20) unsigned NOT NULL DEFAULT 0,
form_type varchar(20) NOT NULL DEFAULT 'contact',
form_name varchar(190) NOT NULL DEFAULT '',
status varchar(10) NOT NULL DEFAULT 'new',
spam_reason varchar(40) NOT NULL DEFAULT '',
email varchar(190) NOT NULL DEFAULT '',
fields longtext NOT NULL,
page_url text NOT NULL,
ip_hash char(64) NOT NULL DEFAULT '',
content_hash char(64) NOT NULL DEFAULT '',
created_gmt datetime NOT NULL,
notify_status varchar(10) NOT NULL DEFAULT '',
notified_to varchar(1000) NOT NULL DEFAULT '',
lang varchar(20) NOT NULL DEFAULT '',
PRIMARY KEY  (id),
KEY form_created (form_key,created_gmt),
KEY status_created (status,created_gmt),
KEY ip_created (ip_hash,created_gmt),
KEY content_created (content_hash,created_gmt),
KEY email (email),
KEY created_gmt (created_gmt)
) {$charset};"
		);

		$ready = self::table_exists( $table );
		if ( $ready ) {
			update_option( self::DB_OPTION, self::DB_VERSION, true );
		}
		return $ready;
	}

	/**
	 * @param string $table Full table name.
	 * @return bool
	 */
	public static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check on the admin path.
	}

	/**
	 * Uninstall: the cleanup event, its daily check and the note of the forms
	 * refused for their encrypted fields (ARNSMESU_Forms_Sealed) always go; with full
	 * cleanup the schema options go too, and the entries table unless ARN Smart
	 * Vendix still keeps it (the same table, see the file comment). The key ARN
	 * Smart Vendix 4.0.0 encrypted values of the table with goes with the table:
	 * without the table it opens nothing.
	 *
	 * @param bool $delete_all_data Whether the administrator chose full cleanup.
	 * @return void
	 */
	public static function uninstall( $delete_all_data ) {
		global $wpdb;
		wp_unschedule_hook( ARNSMESU_Forms::CRON_CLEANUP );
		delete_transient( ARNSMESU_Forms::CLEANUP_CHECKED );
		delete_option( ARNSMESU_Forms::REFUSED_OPTION );
		if ( ! $delete_all_data ) {
			return;
		}
		delete_option( self::DB_OPTION );
		delete_option( self::LOCK );
		if ( false === get_option( self::PRO_DB_OPTION, false ) ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::entries_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Full cleanup on uninstall drops the plugin's own table.
			delete_option( self::PRO_KEY_OPTION );
		}
	}
}
