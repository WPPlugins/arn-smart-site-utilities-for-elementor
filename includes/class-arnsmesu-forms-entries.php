<?php
/**
 * Forms (VDX-F-050): the entries of the forms — storing, reading, filtering,
 * status, deletion and the keeping time.
 *
 * The list screen (ARN Utilities → Forms → Entries) reads with query(), counts(),
 * forms() and months(), shows one entry with get(), and changes them with set_status() and
 * delete() (ARNSMESU_Forms_Actions checks the user and the nonce first).
 *
 * Keeping time: spam goes after ARNSMESU_Forms::SPAM_DAYS days, every other
 * entry after the "retention_days" setting (0 keeps them). One cron event does
 * it, planned only while there are entries: at the time the oldest one expires,
 * and again five minutes later while a time-boxed run left expired ones. A
 * submission plans it when none is planned (or brings a later one forward).
 * 4.0.0: an entry that got a keeping time of its own from its form in ARN Smart
 * Vendix (the column expires_gmt of its schema 4) is deleted at that time, not
 * after the setting. This plugin writes the column only for a form that Vendix
 * gave such a time (ARNSMESU_Forms_Submit), and reads and writes it only while
 * the table has it; its other rows get NULL, which follows the setting. Once a
 * day an admin page plans the event again from the table (check_cleanup()): a
 * run that came while Vendix ran the forms found no handler and was dropped.
 *
 * Encrypted values (4.0.0, ARNSMESU_Forms_Sealed): decode() gives every reader
 * the placeholder in their place, never the stored value.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Entries {

	const STATUSES = array( 'new', 'read', 'spam' );

	/** At most this many entries per page of the list. */
	const PER_PAGE_MAX = 200;

	/** One cleanup query removes at most this many entries; one run stops after this many seconds. */
	const CLEANUP_BATCH  = 500;
	const CLEANUP_BUDGET = 10;

	/* Writing ---------------------------------------------------------------- */

	/**
	 * Stores an entry (ARNSMESU_Forms_Submit).
	 *
	 * @param array $entry Columns of the table; fields as a list; expires_gmt '' (or
	 *                     missing) for the setting, a time only while the table has
	 *                     the column (has_expiry()).
	 * @return int Entry ID, 0 when it could not be stored.
	 */
	public static function insert( array $entry ) {
		global $wpdb;
		$columns = array(
			'form_key'     => $entry['form_key'],
			'post_id'      => $entry['post_id'],
			'form_type'    => $entry['form_type'],
			'form_name'    => $entry['form_name'],
			'status'       => $entry['status'],
			'spam_reason'  => $entry['spam_reason'],
			'email'        => $entry['email'],
			'fields'       => wp_json_encode( $entry['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'page_url'     => $entry['page_url'],
			'ip_hash'      => $entry['ip_hash'],
			'content_hash' => $entry['content_hash'],
			'created_gmt'  => $entry['created_gmt'],
			'notify_status' => isset( $entry['notify_status'] ) ? $entry['notify_status'] : '',
			'notified_to'   => '',
			'lang'          => isset( $entry['lang'] ) ? substr( (string) $entry['lang'], 0, 20 ) : '',
		);
		$formats = array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' );
		if ( isset( $entry['expires_gmt'] ) && '' !== (string) $entry['expires_gmt'] ) {
			$columns['expires_gmt'] = (string) $entry['expires_gmt'];
			$formats[]              = '%s';
		}
		$stored = $wpdb->insert( ARNSMESU_Forms_Schema::entries_table(), $columns, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The own table; insert() prepares the values.
		return $stored ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Keeps what became of the notification e-mail of an entry.
	 *
	 * @param int      $id     Entry ID.
	 * @param string   $status sent | failed | off.
	 * @param string[] $to     Recipients.
	 * @return void
	 */
	public static function set_notification( $id, $status, array $to ) {
		global $wpdb;
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The own table; update() prepares the values.
			ARNSMESU_Forms_Schema::entries_table(),
			array(
				'notify_status' => sanitize_key( $status ),
				'notified_to'   => mb_substr( implode( ', ', array_filter( array_map( 'sanitize_email', $to ) ) ), 0, 1000 ),
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * What became of the notification of an entry, in words ('' for entries of version 1).
	 *
	 * @param array $entry Entry (decode()).
	 * @return string
	 */
	public static function notification_text( array $entry ) {
		switch ( $entry['notify_status'] ) {
			case 'sent':
				/* translators: %s: E-mail address. */
				return sprintf( __( 'sent to %s', 'arn-smart-site-utilities-for-elementor' ), $entry['notified_to'] );
			case 'failed':
				/* translators: %s: E-mail address. */
				return sprintf( __( 'could not be sent to %s', 'arn-smart-site-utilities-for-elementor' ), $entry['notified_to'] );
			case 'off':
				return __( 'off for this form', 'arn-smart-site-utilities-for-elementor' );
			case 'spam':
				return __( 'not sent (spam)', 'arn-smart-site-utilities-for-elementor' );
		}
		return '';
	}

	/**
	 * How many entries of the last days have a notification that could not be sent (wp_mail() refused it), for
	 * the warning of the Forms screen (01-22).
	 *
	 * @param int $days Days back from now.
	 * @return int
	 */
	public static function failed_notifications( $days ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE notify_status = %s AND created_gmt >= %s', ARNSMESU_Forms_Schema::entries_table(), 'failed', gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The own table.
	}

	/**
	 * Sets the status of entries. A spam reason stays only on spam: an entry a
	 * person marks as spam gets "manual" (spam already keeps its own reason).
	 *
	 * @param int[]  $ids    Entry IDs.
	 * @param string $status new | read | spam.
	 * @return int Entries changed.
	 */
	public static function set_status( array $ids, $status ) {
		global $wpdb;
		$ids = self::ids( $ids );
		if ( ! $ids || ! in_array( $status, self::STATUSES, true ) ) {
			return 0;
		}
		$table = ARNSMESU_Forms_Schema::entries_table();
		$marks = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The own table; $marks holds only %d placeholders, every value goes to prepare() in one array.
		if ( 'spam' === $status ) {
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'spam', spam_reason = 'manual' WHERE status <> 'spam' AND id IN ({$marks})", array_merge( array( $table ), $ids ) ) );
		} else {
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = %s, spam_reason = '' WHERE id IN ({$marks})", array_merge( array( $table, $status ), $ids ) ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		if ( 'spam' === $status && $changed ) {
			self::plan_cleanup( true );
		}
		return (int) $changed;
	}

	/**
	 * Deletes entries.
	 *
	 * @param int[] $ids Entry IDs.
	 * @return int Entries deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = self::ids( $ids );
		if ( ! $ids ) {
			return 0;
		}
		$marks = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The own table; $marks holds only %d placeholders.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$marks})", array_merge( array( ARNSMESU_Forms_Schema::entries_table() ), $ids ) ) );
	}

	/* Reading ---------------------------------------------------------------- */

	/**
	 * A page of entries.
	 *
	 * @param array $args {
	 *     @type string $form_key Only this form.
	 *     @type int    $post_id  Only the forms of this post.
	 *     @type string $status   new | read | spam; "any" for all; '' (default) for all but spam.
	 *     @type string $language Only the entries sent in this language (a language code).
	 *     @type string $from     First day, Y-m-d in site time.
	 *     @type string $to       Last day, Y-m-d in site time.
	 *     @type string $search   Text in the e-mail address or the values.
	 *     @type int    $per_page Entries per page (1–PER_PAGE_MAX, default 20).
	 *     @type int    $page     Page, from 1.
	 *     @type string $order    desc (newest first, default) | asc.
	 * }
	 * @return array{items:array[],total:int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'form_key' => '',
				'post_id'  => 0,
				'status'   => '',
				'language' => '',
				'from'     => '',
				'to'       => '',
				'search'   => '',
				'per_page' => 20,
				'page'     => 1,
				'order'    => 'desc',
			)
		);

		$where  = array();
		$values = array( ARNSMESU_Forms_Schema::entries_table() );
		if ( '' !== (string) $args['form_key'] ) {
			$where[]  = 'form_key = %s';
			$values[] = (string) $args['form_key'];
		}
		if ( absint( $args['post_id'] ) ) {
			$where[]  = 'post_id = %d';
			$values[] = absint( $args['post_id'] );
		}
		if ( in_array( $args['status'], self::STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$values[] = $args['status'];
		} elseif ( 'any' !== $args['status'] ) {
			$where[] = "status <> 'spam'";
		}
		if ( '' !== (string) $args['language'] ) {
			$where[]  = 'lang = %s';
			$values[] = (string) $args['language'];
		}
		$from = self::day( $args['from'] );
		if ( '' !== $from ) {
			$where[]  = 'created_gmt >= %s';
			$values[] = get_gmt_from_date( $from . ' 00:00:00' );
		}
		$to = self::day( $args['to'] );
		if ( '' !== $to ) {
			$where[]  = 'created_gmt <= %s';
			$values[] = get_gmt_from_date( $to . ' 23:59:59' );
		}
		$search = is_string( $args['search'] ) ? trim( $args['search'] ) : '';
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '( email LIKE %s OR fields LIKE %s )';
			$values[] = $like;
			$values[] = $like;
		}

		$where_sql = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';
		$order     = 'asc' === strtolower( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$per_page  = max( 1, min( self::PER_PAGE_MAX, (int) $args['per_page'] ) );
		$offset    = ( max( 1, (int) $args['page'] ) - 1 ) * $per_page;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The own table; $where_sql holds only fixed conditions with placeholders, $order is ASC or DESC, every value goes to prepare() in one array.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i {$where_sql}", $values ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i {$where_sql} ORDER BY created_gmt {$order}, id {$order} LIMIT %d OFFSET %d",
				array_merge( $values, array( $per_page, $offset ) )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array(
			'items' => array_map( array( __CLASS__, 'decode' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * One entry.
	 *
	 * @param int $id Entry ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Forms_Schema::entries_table(), absint( $id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The own table.
		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Entries per status.
	 *
	 * @param string $form_key Only this form, or '' for all.
	 * @return array{new:int,read:int,spam:int}
	 */
	public static function counts( $form_key = '' ) {
		global $wpdb;
		$counts = array_fill_keys( self::STATUSES, 0 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The own table.
		if ( '' !== (string) $form_key ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS entries FROM %i WHERE form_key = %s GROUP BY status', ARNSMESU_Forms_Schema::entries_table(), (string) $form_key ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS entries FROM %i GROUP BY status', ARNSMESU_Forms_Schema::entries_table() ), ARRAY_A );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( (array) $rows as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] = (int) $row['entries'];
			}
		}
		return $counts;
	}

	/**
	 * The forms that have entries (not spam), the one with the newest entry first:
	 * for the form filter of the list.
	 *
	 * @return array<int,array{form_key:string,post_id:int,form_name:string,entries:int}>
	 */
	public static function forms() {
		global $wpdb;
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT form_key, MAX(post_id) AS post_id, MAX(form_name) AS form_name, COUNT(*) AS entries, MAX(created_gmt) AS newest FROM %i WHERE status <> 'spam' GROUP BY form_key ORDER BY newest DESC", ARNSMESU_Forms_Schema::entries_table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The own table.
		$forms = array();
		foreach ( (array) $rows as $row ) {
			$forms[] = array(
				'form_key'  => (string) $row['form_key'],
				'post_id'   => (int) $row['post_id'],
				'form_name' => (string) $row['form_name'],
				'entries'   => (int) $row['entries'],
			);
		}
		return $forms;
	}

	/**
	 * The months that have entries in site time, newest first ("Y-m"): the date
	 * filter of the list, which filters by site-time days. The hours are read in
	 * GMT and moved to site time, so an entry near the end of a month is in the
	 * month the list shows it in.
	 *
	 * @return string[]
	 */
	public static function months() {
		global $wpdb;
		$hours  = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT SUBSTR(created_gmt, 1, 13) AS hour FROM %i ORDER BY hour DESC', ARNSMESU_Forms_Schema::entries_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The own table.
		$months = array();
		foreach ( $hours as $hour ) {
			$months[ get_date_from_gmt( $hour . ':00:00', 'Y-m' ) ] = true;
		}
		return array_keys( $months );
	}

	/**
	 * Entries of an e-mail address, oldest first (personal data tools).
	 *
	 * @param string $email  E-mail address.
	 * @param int    $limit  Entries.
	 * @param int    $offset Entries to skip.
	 * @return array[]
	 */
	public static function by_email( $email, $limit, $offset = 0 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d', ARNSMESU_Forms_Schema::entries_table(), strtolower( (string) $email ), (int) $limit, (int) $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The own table (index email).
		return array_map( array( __CLASS__, 'decode' ), (array) $rows );
	}

	/**
	 * Deletes up to $limit entries of an e-mail address (personal data tools).
	 *
	 * @param string $email E-mail address.
	 * @param int    $limit Entries.
	 * @return int Entries deleted.
	 */
	public static function delete_by_email( $email, $limit ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d', ARNSMESU_Forms_Schema::entries_table(), strtolower( (string) $email ), (int) $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The own table (index email).
		return self::delete( (array) $ids );
	}

	/* Keeping time ------------------------------------------------------------ */

	/**
	 * After a stored message: plans the cleanup for the time this entry expires
	 * when none is planned, or brings a later one forward.
	 *
	 * @param bool $spam      Whether the entry is spam.
	 * @param int  $form_days The form's own keeping time in days, kept as the entry's expires_gmt (0: the setting).
	 * @return void
	 */
	public static function plan_cleanup( $spam, $form_days = 0 ) {
		$form_days = (int) $form_days;
		if ( $spam ) {
			// Spam goes after SPAM_DAYS, or earlier when its form keeps entries for a shorter time.
			$days = $form_days > 0 ? min( $form_days, ARNSMESU_Forms::SPAM_DAYS ) : ARNSMESU_Forms::SPAM_DAYS;
		} elseif ( $form_days > 0 ) {
			$days = $form_days;
		} else {
			$settings = ARNSMESU_Forms::settings();
			$days     = (int) $settings['retention_days'];
		}
		if ( $days <= 0 ) {
			return;
		}
		$due     = time() + $days * DAY_IN_SECONDS + 10 * MINUTE_IN_SECONDS;
		$planned = wp_next_scheduled( ARNSMESU_Forms::CRON_CLEANUP );
		if ( false !== $planned && $planned <= $due ) {
			return;
		}
		wp_clear_scheduled_hook( ARNSMESU_Forms::CRON_CLEANUP );
		wp_schedule_single_event( $due, ARNSMESU_Forms::CRON_CLEANUP );
	}

	/**
	 * The cron event: removes expired spam, then the entries past their own
	 * expires_gmt (while the table has the column), then the other entries older
	 * than the keeping time, CLEANUP_BATCH at a time, for at most CLEANUP_BUDGET
	 * seconds, then plans the next run.
	 *
	 * @return void
	 */
	public static function cleanup() {
		global $wpdb;
		$table       = ARNSMESU_Forms_Schema::entries_table();
		$settings    = ARNSMESU_Forms::settings();
		$retention   = (int) $settings['retention_days'];
		$expiry      = self::has_expiry();
		$now         = gmdate( 'Y-m-d H:i:s' );
		$spam_before = gmdate( 'Y-m-d H:i:s', time() - ARNSMESU_Forms::SPAM_DAYS * DAY_IN_SECONDS );
		$kept_before = $retention > 0 ? gmdate( 'Y-m-d H:i:s', time() - $retention * DAY_IN_SECONDS ) : '';
		$started     = microtime( true );
		$suppress    = $wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup of the own table (cron).
		do {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'spam' AND created_gmt < %s ORDER BY id ASC LIMIT %d", $table, $spam_before, self::CLEANUP_BATCH ) );
			if ( ! $ids && $expiry ) {
				// The keeping time an entry got from its form (index expires_gmt); NULL never matches.
				$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE expires_gmt < %s ORDER BY id ASC LIMIT %d', $table, $now, self::CLEANUP_BATCH ) );
			}
			if ( ! $ids && '' !== $kept_before ) {
				if ( $expiry ) {
					// An entry with a keeping time of its own keeps it, shorter or longer than the setting.
					$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE expires_gmt IS NULL AND created_gmt < %s ORDER BY id ASC LIMIT %d', $table, $kept_before, self::CLEANUP_BATCH ) );
				} else {
					$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE created_gmt < %s ORDER BY id ASC LIMIT %d', $table, $kept_before, self::CLEANUP_BATCH ) );
				}
			}
			if ( ! $ids ) {
				break;
			}
			self::delete( $ids );
		} while ( microtime( true ) - $started < self::CLEANUP_BUDGET );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->suppress_errors( $suppress );
		self::schedule_next( $retention );
	}

	/**
	 * Plans the next cleanup: when the first entry expires (oldest spam, the
	 * nearest expires_gmt while the table has the column, the oldest entry of the
	 * keeping time; ten minutes after), in five minutes while expired entries
	 * remain, none for an empty table.
	 *
	 * @param int|null $retention Keeping time in days (null: the saved setting).
	 * @return void
	 */
	public static function schedule_next( $retention = null ) {
		global $wpdb;
		wp_clear_scheduled_hook( ARNSMESU_Forms::CRON_CLEANUP );
		if ( null === $retention ) {
			$settings  = ARNSMESU_Forms::settings();
			$retention = (int) $settings['retention_days'];
		}
		$table       = ARNSMESU_Forms_Schema::entries_table();
		$expiry      = self::has_expiry();
		$next_expiry = null;
		$oldest      = null;
		$suppress    = $wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The own table, no input.
		$oldest_spam = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(created_gmt) FROM %i WHERE status = 'spam'", $table ) );
		if ( $expiry ) {
			$next_expiry = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(expires_gmt) FROM %i', $table ) );
		}
		if ( $retention > 0 && $expiry ) {
			$oldest = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(created_gmt) FROM %i WHERE status <> 'spam' AND expires_gmt IS NULL", $table ) );
		} elseif ( $retention > 0 ) {
			$oldest = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(created_gmt) FROM %i WHERE status <> 'spam'", $table ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->suppress_errors( $suppress );

		$due = array();
		if ( $oldest_spam ) {
			$due[] = strtotime( $oldest_spam . ' UTC' ) + ARNSMESU_Forms::SPAM_DAYS * DAY_IN_SECONDS;
		}
		if ( $next_expiry ) {
			$due[] = strtotime( $next_expiry . ' UTC' );
		}
		if ( $oldest ) {
			$due[] = strtotime( $oldest . ' UTC' ) + $retention * DAY_IN_SECONDS;
		}
		if ( ! $due ) {
			return;
		}
		$next = min( $due );
		wp_schedule_single_event( $next <= time() ? time() + 5 * MINUTE_IN_SECONDS : $next + 10 * MINUTE_IN_SECONDS, ARNSMESU_Forms::CRON_CLEANUP );
	}

	/**
	 * admin_init, at most once a day (ARNSMESU_Forms::CLEANUP_CHECKED): plans the
	 * cleanup again from the table (schedule_next()). While ARN Smart Vendix ran
	 * the forms, a planned run found no handler and was dropped, and a submission
	 * plans only when none is planned or a later one is: without this, an entry
	 * past its own expires_gmt would wait for the next message, or for ever.
	 *
	 * @return void
	 */
	public static function check_cleanup() {
		if ( ! ARNSMESU_Forms_Schema::ready() || false !== get_transient( ARNSMESU_Forms::CLEANUP_CHECKED ) ) {
			return;
		}
		set_transient( ARNSMESU_Forms::CLEANUP_CHECKED, 1, DAY_IN_SECONDS );
		self::schedule_next();
	}

	/**
	 * Whether the entries table has the column expires_gmt of ARN Smart Vendix's
	 * schema 4. Asked by the cleanup (the cron event, a new keeping time, the
	 * daily check) and by a submission of a form with a keeping time of its own,
	 * never on another visitor request.
	 *
	 * @return bool
	 */
	public static function has_expiry() {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check of the own table on the cleanup path.
		$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', ARNSMESU_Forms_Schema::entries_table(), 'expires_gmt' ) );
		$wpdb->suppress_errors( $suppress );
		return ! empty( $columns );
	}

	/* Helpers ---------------------------------------------------------------- */

	/**
	 * An entry as the screens and tools read it (the hashes stay inside). An
	 * encrypted value is the placeholder of ARNSMESU_Forms_Sealed, never the
	 * stored one.
	 *
	 * @param array $row Table row.
	 * @return array
	 */
	private static function decode( array $row ) {
		$fields = json_decode( (string) $row['fields'], true );
		return array(
			'id'          => (int) $row['id'],
			'form_key'    => (string) $row['form_key'],
			'post_id'     => (int) $row['post_id'],
			'form_type'   => (string) $row['form_type'],
			'form_name'   => (string) $row['form_name'],
			'status'      => (string) $row['status'],
			'spam_reason' => (string) $row['spam_reason'],
			'email'       => (string) $row['email'],
			'fields'      => is_array( $fields ) ? ARNSMESU_Forms_Sealed::mask( $fields ) : array(),
			'page_url'    => (string) $row['page_url'],
			'created_gmt' => (string) $row['created_gmt'],
			'notify_status' => (string) $row['notify_status'],
			'notified_to'   => (string) $row['notified_to'],
			'lang'          => (string) $row['lang'],
			// The keeping time an entry got from its form in ARN Smart Vendix; '' without one.
			'expires_gmt'   => isset( $row['expires_gmt'] ) ? (string) $row['expires_gmt'] : '',
		);
	}

	/**
	 * Positive entry IDs, each once.
	 *
	 * @param array $ids IDs.
	 * @return int[]
	 */
	private static function ids( array $ids ) {
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * A day "Y-m-d" that exists, or ''.
	 *
	 * @param mixed $day Day.
	 * @return string
	 */
	private static function day( $day ) {
		if ( ! is_string( $day ) || ! preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $day, $parts ) ) {
			return '';
		}
		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ? $day : '';
	}
}
