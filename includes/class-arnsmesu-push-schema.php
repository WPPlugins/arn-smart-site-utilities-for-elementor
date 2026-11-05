<?php
/**
 * Push Notifications (VDX-F-056): the tables.
 *
 * {prefix}arnvx_push_subscriptions, one row per browser subscription:
 * - endpoint, endpoint_hash: the push service address and its SHA-256 (unique;
 *   the address is too long for an index);
 * - p256dh, auth: the browser's public key and auth secret (base64url);
 * - provider: webpush (ARN Smart Vendix also keeps Firebase registrations, fcm);
 * - lang: the language the reader subscribed in; browser, device: rough
 *   classes (no browser string, no network address is kept);
 * - user_id: the signed-in user who subscribed with a REST nonce, else 0;
 * - fail_count: temporary failures in a row (ARNSMESU_Push_Queue::MAX_FAILS removes it);
 * - created_gmt, seen_gmt: subscribed, last sync (at most daily).
 *
 * {prefix}arnvx_push_messages, one row per notification: kind, source (post
 * ID), texts, link, image, audience (JSON), urgency, TTL, Topic header,
 * status, times, the job's cursor and lock, and the counters (targeted,
 * accepted, failed, removed, clicks). No row ties a message to a subscriber.
 *
 * ARN Smart Vendix keeps its subscribers and messages in the same two tables
 * with the same columns (and adds a topics table of its own) under its own
 * version option (PRO_DB_OPTION), so subscribers and messages stay where they
 * are when a site moves between the editions. The tables are made only on the
 * admin path (ARNSMESU_Push::admin_setup(), under a lock); ready() reads the
 * autoloaded version without a query.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Schema {

	const DB_OPTION    = 'arnsmesu_push_db';
	const DB_VERSION   = '1';
	const LOCK         = 'arnsmesu_push_db_lock';
	const LOCK_SECONDS = 300;

	/** Table names without the site prefix; the same tables as in ARN Smart Vendix. */
	const SUBSCRIPTIONS = 'arnvx_push_subscriptions';
	const MESSAGES      = 'arnvx_push_messages';

	/** The schema version option of ARN Smart Vendix, which uses the same tables. */
	const PRO_DB_OPTION = 'arnvx_push_db';

	/** Post meta of the push notifications (both editions), removed with the shared tables. */
	const META_KEYS = array( '_arnvx_push_send', '_arnvx_push_title', '_arnvx_push_text', '_arnvx_push_message', '_arnvx_push_breaking', '_arnvx_push_note' );

	/**
	 * @return string Full name of the subscriptions table.
	 */
	public static function subscriptions_table() {
		global $wpdb;
		return $wpdb->prefix . self::SUBSCRIPTIONS;
	}

	/**
	 * @return string Full name of the messages table.
	 */
	public static function messages_table() {
		global $wpdb;
		return $wpdb->prefix . self::MESSAGES;
	}

	/**
	 * Whether the tables of this release exist (the autoloaded version, no query).
	 *
	 * @return bool
	 */
	public static function ready() {
		$options = wp_load_alloptions();
		return isset( $options[ self::DB_OPTION ] ) && self::DB_VERSION === $options[ self::DB_OPTION ];
	}

	/**
	 * Creates or upgrades the tables once for an administrator on the admin
	 * path, while no other request does the same.
	 *
	 * @return bool Whether this request made them.
	 */
	public static function admin_upgrade() {
		if ( self::ready() || ! current_user_can( ARNSMESU_Push::CAP ) || ! self::take_lock() ) {
			return false;
		}
		$made = self::install();
		delete_option( self::LOCK );
		return $made;
	}

	/**
	 * One upgrade at a time; a lock left by a broken request expires after LOCK_SECONDS.
	 *
	 * @return bool
	 */
	private static function take_lock() {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		if ( (int) get_option( self::LOCK ) > time() - self::LOCK_SECONDS ) {
			return false;
		}
		delete_option( self::LOCK );
		return add_option( self::LOCK, time(), '', false );
	}

	/**
	 * Creates or upgrades the tables (admin path only, see admin_upgrade()).
	 * The definitions are those of ARN Smart Vendix, character for character.
	 *
	 * @return bool Whether both tables exist afterwards.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$subscriptions = self::subscriptions_table();
		$messages      = self::messages_table();
		$charset       = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$subscriptions} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
endpoint varchar(1000) NOT NULL,
endpoint_hash char(64) NOT NULL,
p256dh varchar(100) NOT NULL,
auth varchar(32) NOT NULL,
provider varchar(10) NOT NULL DEFAULT 'webpush',
lang varchar(20) NOT NULL DEFAULT '',
browser varchar(12) NOT NULL DEFAULT 'other',
device varchar(8) NOT NULL DEFAULT 'desktop',
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
fail_count tinyint(3) unsigned NOT NULL DEFAULT 0,
created_gmt datetime NOT NULL,
seen_gmt datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY endpoint_hash (endpoint_hash),
KEY lang_id (lang,id),
KEY user_id (user_id),
KEY created_gmt (created_gmt),
KEY seen_gmt (seen_gmt)
) {$charset};
CREATE TABLE {$messages} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
kind varchar(12) NOT NULL,
source_id bigint(20) unsigned NOT NULL DEFAULT 0,
title varchar(190) NOT NULL DEFAULT '',
body varchar(400) NOT NULL DEFAULT '',
url text NOT NULL,
image text NOT NULL,
audience text NOT NULL,
urgency varchar(8) NOT NULL DEFAULT 'normal',
ttl int(10) unsigned NOT NULL DEFAULT 0,
topic varchar(32) NOT NULL DEFAULT '',
status varchar(10) NOT NULL DEFAULT 'queued',
scheduled_gmt datetime NOT NULL,
started_gmt datetime DEFAULT NULL,
finished_gmt datetime DEFAULT NULL,
created_gmt datetime NOT NULL,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
cursor_id bigint(20) unsigned NOT NULL DEFAULT 0,
lock_until datetime DEFAULT NULL,
total int(10) unsigned NOT NULL DEFAULT 0,
accepted int(10) unsigned NOT NULL DEFAULT 0,
failed int(10) unsigned NOT NULL DEFAULT 0,
removed int(10) unsigned NOT NULL DEFAULT 0,
clicks int(10) unsigned NOT NULL DEFAULT 0,
error varchar(190) NOT NULL DEFAULT '',
PRIMARY KEY  (id),
KEY status_scheduled (status,scheduled_gmt),
KEY kind_source (kind,source_id),
KEY created_gmt (created_gmt)
) {$charset};"
		);

		$ready = self::table_exists( $subscriptions ) && self::table_exists( $messages );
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
	 * Deletes subscriptions (ARN Smart Vendix removes the topics they leave behind).
	 *
	 * @param int[] $ids Subscription IDs.
	 * @return int Rows deleted.
	 */
	public static function delete_subscriptions( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( self::subscriptions_table() ), $ids ) ) );
	}

	/**
	 * Uninstall: the planned jobs always go; with full cleanup the schema
	 * options go too, and the shared tables, the VAPID key and the post meta
	 * unless ARN Smart Vendix still keeps them (PRO_DB_OPTION).
	 *
	 * @param bool $delete_all_data Whether the administrator chose full cleanup.
	 * @return void
	 */
	public static function uninstall( $delete_all_data ) {
		global $wpdb;
		foreach ( array( ARNSMESU_Push::CRON_SEND, ARNSMESU_Push::CRON_CLEANUP ) as $hook ) {
			wp_unschedule_hook( $hook );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook );
			}
		}
		if ( ! $delete_all_data ) {
			return;
		}
		delete_option( self::DB_OPTION );
		delete_option( self::LOCK );
		if ( false !== get_option( self::PRO_DB_OPTION, false ) ) {
			return;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Full cleanup on uninstall drops the plugin's own tables.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::subscriptions_table() ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::messages_table() ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		// ARNSMESU_Push_Crypto::VAPID_OPTION and PUBLIC_OPTION (uninstall.php does not load that file).
		delete_option( 'arnvx_push_vapid' );
		delete_option( 'arnvx_push_vapid_public' );
		foreach ( self::META_KEYS as $meta_key ) {
			delete_post_meta_by_key( $meta_key );
		}
	}
}
