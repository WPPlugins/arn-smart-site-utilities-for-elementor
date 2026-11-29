<?php
/**
 * Product Questions: the table {prefix}arnvx_questions, shared with ARN Smart
 * Vendix under the same name and schema version (DB_OPTION).
 *
 * One row per question: the product, the question, the asker's name, e-mail
 * address (lower case, never published) and account, the status (WAITING for
 * an answer, ANSWERED and shown, SPAM, TRASH), the answer with who answered and
 * when, and when the answer was e-mailed (once). The table holds product data,
 * so it does not depend on how WooCommerce stores orders. Schema 2 added the
 * language of the page the question was asked on (lang; WPML and Polylang, ''
 * on a single-language site and in the rows of schema 1), in which the answer
 * is e-mailed (VDX-D-03).
 *
 * The table is created only on the admin path (admin_upgrade(), under a lock);
 * a visitor, AJAX or REST request never runs dbDelta, and until it exists
 * ready() is false and the module shows no tab. The number of answered
 * questions of a product is read with one indexed query and kept in the object
 * cache until the product's questions change.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Questions_Store {

	const DB_OPTION    = 'arnvx_questions_db';
	const DB_VERSION   = '2';
	const LOCK         = 'arnvx_questions_lock';
	const LOCK_SECONDS = 300;

	const WAITING  = 'waiting';
	const ANSWERED = 'answered';
	const SPAM     = 'spam';
	const TRASH    = 'trash';

	/** Questions waiting for an answer per e-mail address, at most. */
	const MAX_WAITING_PER_EMAIL = 20;

	const CACHE_GROUP = 'arnvx_questions';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'arnvx_questions';
	}

	private static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** Whether the table of this release exists (an autoloaded option, no query). */
	public static function ready() {
		return self::DB_VERSION === get_option( self::DB_OPTION );
	}

	/* Schema ----------------------------------------------------------------- */

	/**
	 * admin_init of wp-admin pages (not admin-ajax): creates or upgrades the
	 * table once, while no other request does the same.
	 */
	public static function admin_upgrade() {
		if ( self::ready() || ! ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) {
			return;
		}
		if ( ! self::take_lock() ) {
			return;
		}
		self::install();
		ARNSMESU_Admin::release_row_lock( self::LOCK );
	}

	/** One upgrade at a time (an atomic lock row, ARNSMESU_Admin::take_row_lock()); a lock left by a broken request expires after LOCK_SECONDS. */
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

		$table = self::table();

		// The e-mail column has the length of wp_users.user_email.
		dbDelta(
			"CREATE TABLE {$table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
product_id bigint(20) unsigned NOT NULL,
question text NOT NULL,
author_name varchar(100) NOT NULL DEFAULT '',
author_email varchar(100) NOT NULL DEFAULT '',
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
lang varchar(20) NOT NULL DEFAULT '',
status varchar(12) NOT NULL DEFAULT 'waiting',
answer text DEFAULT NULL,
answered_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_gmt datetime NOT NULL,
answered_gmt datetime DEFAULT NULL,
notified_gmt datetime DEFAULT NULL,
PRIMARY KEY  (id),
KEY product_status (product_id,status,answered_gmt),
KEY status_created (status,created_gmt),
KEY author_email (author_email)
) {$wpdb->get_charset_collate()};"
		);

		$ready = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check on the admin path.
		if ( $ready ) {
			update_option( self::DB_OPTION, self::DB_VERSION, true );
		}
		return $ready;
	}

	/* Questions -------------------------------------------------------------- */

	/**
	 * Stores a new question, with the language of the request on a multilingual site.
	 *
	 * @param int    $product_id Product.
	 * @param string $question   Question (plain text).
	 * @param string $name       Asker's name.
	 * @param string $email      Asker's valid e-mail address.
	 * @param int    $user_id    Logged-in customer, 0 for a visitor.
	 * @param string $status     WAITING, or SPAM for a question the checks caught.
	 * @return array{code:string,id:int} code added, exists (the same question of the same address), limit
	 *                                   or error; id of the new question, 0 without one.
	 */
	public static function add( $product_id, $question, $name, $email, $user_id, $status ) {
		global $wpdb;

		$refused = static function ( $code ) {
			return array(
				'code' => $code,
				'id'   => 0,
			);
		};

		if ( ! self::ready() ) {
			return $refused( 'error' );
		}

		$table = self::table();
		$email = strtolower( $email );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the request must see the current rows.
		$same = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE product_id = %d AND author_email = %s AND question = %s AND status <> %s LIMIT 1', $table, $product_id, $email, $question, self::TRASH ) );
		if ( null !== $same ) {
			return $refused( 'exists' );
		}
		$waiting = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE author_email = %s AND status = %s', $table, $email, self::WAITING ) );
		if ( $waiting >= self::MAX_WAITING_PER_EMAIL ) {
			return $refused( 'limit' );
		}

		$done = $wpdb->insert(
			$table,
			array(
				'product_id'   => $product_id,
				'question'     => $question,
				'author_name'  => $name,
				'author_email' => $email,
				'user_id'      => $user_id,
				'lang'         => class_exists( 'ARNSMESU_Multilingual' ) ? ARNSMESU_Multilingual::current_language() : '',
				'status'       => $status,
				'created_gmt'  => self::now(),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( false === $done ) {
			return $refused( 'error' );
		}

		return array(
			'code' => 'added',
			'id'   => (int) $wpdb->insert_id,
		);
	}

	/**
	 * @param int $id Question ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		if ( ! self::ready() ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Answered questions of a product, newest answer first.
	 *
	 * @param int $product_id Product.
	 * @param int $limit      Rows at most.
	 * @param int $offset     Rows skipped.
	 * @return object[] id, question, author_name, answer, answered_gmt.
	 */
	public static function answered( $product_id, $limit, $offset = 0 ) {
		global $wpdb;
		if ( ! self::ready() ) {
			return array();
		}
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, question, author_name, answer, answered_gmt FROM %i WHERE product_id = %d AND status = %s ORDER BY answered_gmt DESC, id DESC LIMIT %d OFFSET %d', self::table(), $product_id, self::ANSWERED, $limit, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, one indexed query per page of the tab.
	}

	/**
	 * Number of answered questions of a product: one indexed query, kept in the
	 * object cache until the product's questions change.
	 *
	 * @param int $product_id Product.
	 * @return int
	 */
	public static function count_answered( $product_id ) {
		global $wpdb;

		$product_id = (int) $product_id;
		if ( $product_id <= 0 || ! self::ready() ) {
			return 0;
		}

		$cached = wp_cache_get( 'answered_' . $product_id, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE product_id = %d AND status = %s', self::table(), $product_id, self::ANSWERED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; cached below.
		wp_cache_set( 'answered_' . $product_id, $count, self::CACHE_GROUP, DAY_IN_SECONDS );

		return $count;
	}

	/** @param int $product_id Product whose questions changed. */
	public static function forget( $product_id ) {
		wp_cache_delete( 'answered_' . (int) $product_id, self::CACHE_GROUP );
	}

	/* Store owner's screen ------------------------------------------------------------ */

	/**
	 * Questions per status.
	 *
	 * @return array<string,int> Every status => questions.
	 */
	public static function counts() {
		global $wpdb;

		$counts = array_fill_keys( array( self::WAITING, self::ANSWERED, self::SPAM, self::TRASH ), 0 );
		if ( ! self::ready() ) {
			return $counts;
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS questions FROM %i GROUP BY status', self::table() ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, store owner's screen.
			if ( isset( $counts[ $row->status ] ) ) {
				$counts[ $row->status ] = (int) $row->questions;
			}
		}
		return $counts;
	}

	/**
	 * Statuses of a view of the screen: '' (All) is waiting and answered.
	 *
	 * @param string $view '' or a status.
	 * @return string[]
	 */
	private static function statuses( $view ) {
		return '' === $view ? array( self::WAITING, self::ANSWERED ) : array( $view );
	}

	/**
	 * Questions of a view, the newest first.
	 *
	 * @param string $view       '' (All) or a status.
	 * @param int    $product_id Only this product; 0 for all.
	 * @param int    $limit      Rows at most.
	 * @param int    $offset     Rows skipped.
	 * @return object[]
	 */
	public static function rows( $view, $product_id, $limit, $offset ) {
		global $wpdb;
		if ( ! self::ready() ) {
			return array();
		}
		$statuses = self::statuses( $view );
		$in       = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$where    = $product_id > 0 ? ' AND product_id = %d' : '';
		$product  = $product_id > 0 ? array( (int) $product_id ) : array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table; $in and $where hold only placeholders; the values come as one array_merge().
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status IN ({$in}){$where} ORDER BY created_gmt DESC, id DESC LIMIT %d OFFSET %d", array_merge( array( self::table() ), $statuses, $product, array( $limit, $offset ) ) ) );
	}

	/**
	 * Number of questions of a view.
	 *
	 * @param string $view       '' (All) or a status.
	 * @param int    $product_id Only this product; 0 for all.
	 * @return int
	 */
	public static function count_rows( $view, $product_id ) {
		global $wpdb;
		if ( ! self::ready() ) {
			return 0;
		}
		$statuses = self::statuses( $view );
		$in       = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$where    = $product_id > 0 ? ' AND product_id = %d' : '';
		$product  = $product_id > 0 ? array( (int) $product_id ) : array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table; $in and $where hold only placeholders; the values come as one array_merge().
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ({$in}){$where}", array_merge( array( self::table() ), $statuses, $product ) ) );
	}

	/**
	 * Publishes or changes the answer of a question. The time of the first
	 * answer stays when the answer is changed later.
	 *
	 * @param object $row     The question.
	 * @param string $answer  Answer (plain text).
	 * @param int    $user_id Who answered.
	 * @return bool
	 */
	public static function answer( $row, $answer, $user_id ) {
		global $wpdb;
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET answer = %s, status = %s, answered_by = %d, answered_gmt = COALESCE( answered_gmt, %s ) WHERE id = %d', self::table(), $answer, self::ANSWERED, $user_id, self::now(), $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		self::forget( $row->product_id );
		return false !== $done;
	}

	/**
	 * Marks the answer of a question as e-mailed before the e-mail is sent; only
	 * one request can do this, so the asker never gets it twice.
	 *
	 * @param int $id Question ID.
	 * @return bool Whether this call took it.
	 */
	public static function claim_notice( $id ) {
		global $wpdb;
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET notified_gmt = %s WHERE id = %d AND notified_gmt IS NULL', self::table(), self::now(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return 1 === (int) $changed;
	}

	/**
	 * Gives a question a new status.
	 *
	 * @param object $row    The question.
	 * @param string $status New status.
	 * @return bool
	 */
	public static function set_status( $row, $status ) {
		global $wpdb;
		$done = $wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => (int) $row->id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		self::forget( $row->product_id );
		return false !== $done;
	}

	/**
	 * Deletes a question for good.
	 *
	 * @param object $row The question.
	 */
	public static function delete( $row ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $row->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		self::forget( $row->product_id );
	}

	/**
	 * Deletes every question of a status for good (Empty Spam, Empty Trash).
	 *
	 * @param string $status SPAM or TRASH.
	 * @return int Questions deleted.
	 */
	public static function empty_status( $status ) {
		global $wpdb;
		$table    = self::table();
		$products = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT product_id FROM %i WHERE status = %s', $table, $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$removed  = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE status = %s', $table, $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		foreach ( $products as $product_id ) {
			self::forget( $product_id );
		}
		return (int) $removed;
	}

	/**
	 * Deletes the questions of a deleted product.
	 *
	 * @param int $product_id Product.
	 */
	public static function delete_product( $product_id ) {
		global $wpdb;
		if ( ! self::ready() ) {
			return;
		}
		$wpdb->delete( self::table(), array( 'product_id' => (int) $product_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		self::forget( $product_id );
	}

	/** Whether the table holds any question (the module keeps its screen and data tools while it does). */
	public static function has_data() {
		global $wpdb;
		if ( ! self::ready() ) {
			return false;
		}
		$suppress = $wpdb->suppress_errors( true );
		$found    = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i LIMIT 1', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, settings save only.
		$wpdb->suppress_errors( $suppress );
		return null !== $found;
	}

	/* Personal data --------------------------------------------------------------------- */

	/**
	 * Questions of an e-mail address for the personal data exporter.
	 *
	 * @param string $email E-mail address.
	 * @return object[]
	 */
	public static function rows_for_email( $email ) {
		global $wpdb;
		if ( ! self::ready() ) {
			return array();
		}
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE author_email = %s ORDER BY id ASC', self::table(), strtolower( $email ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, privacy export.
	}

	/**
	 * The personal data eraser: answered questions stay on the product without
	 * the asker's name, address and account; the others are deleted.
	 *
	 * @param string $email E-mail address.
	 * @return int Questions deleted or made anonymous.
	 */
	public static function erase_email( $email ) {
		global $wpdb;
		if ( ! self::ready() ) {
			return 0;
		}
		$table = self::table();
		$email = strtolower( $email );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, privacy eraser.
		$products  = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT product_id FROM %i WHERE author_email = %s', $table, $email ) );
		$anonymous = $wpdb->query( $wpdb->prepare( "UPDATE %i SET author_name = '', author_email = '', user_id = 0 WHERE author_email = %s AND status = %s", $table, $email, self::ANSWERED ) );
		$deleted   = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE author_email = %s', $table, $email ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $products as $product_id ) {
			self::forget( $product_id );
		}
		return (int) $anonymous + (int) $deleted;
	}
}
