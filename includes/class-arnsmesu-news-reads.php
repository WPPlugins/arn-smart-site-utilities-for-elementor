<?php
/**
 * Reads of news posts (VDX-F-040): how often each post is read and how many
 * readers read it to the end, per day, without cookies or personal data.
 *
 * The browser (assets/js/news-reads.js) counts a post once per session and,
 * when the reader leaves the page, sends one beacon with the tenth of the text
 * reached and the reading seconds; a reader who comes back and reads further
 * sends one more, which moves the reader. The counts go to the daily table
 * {prefix}arnvx_read_stats with one INSERT … ON DUPLICATE KEY UPDATE per beacon.
 * The table, its columns and the meaning of each are those of ARN Smart Vendix,
 * so its reading analytics keep these days when it takes the news over.
 *
 * The table is created on the admin path, never on a visitor request; days
 * older than the keeping time are removed by a cron event planned only while
 * the table has rows. It runs while the News Widgets switch and "Count reads"
 * are on (ARNSMESU_News::init()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_News_Reads {

	/** Table and schema option shared with ARN Smart Vendix (the same days continue there). */
	const TABLE      = 'arnvx_read_stats';
	const DB_OPTION  = 'arnvx_read_db';
	const DB_VERSION = '1';

	const CRON = 'arnsmesu_read_stats_cleanup';
	const AJAX = 'arnsmesu_news_read';

	/** A reader who reached the end counts as having read it after this many seconds. */
	const FINISH_SECONDS = 10;

	/** Reading time of one view is counted up to this many seconds. */
	const MAX_SECONDS = 1800;

	/** Reader states: 0 … 9 the tenth of the text reached, FINISHED the end. */
	const FINISHED = 10;

	const COUNTERS = array( 'views', 'timed', 'finished', 'read_time', 'left_0', 'left_1', 'left_2', 'left_3', 'left_4', 'left_5', 'left_6', 'left_7', 'left_8', 'left_9' );

	/** One cleanup query removes at most this many days; one run stops after this many seconds. */
	const CLEANUP_DAYS   = 31;
	const CLEANUP_BUDGET = 10;

	/** The marks the reading is measured between. */
	const READ_START = '<span class="arnsmesu-read-mark" data-arnvx-read="start" aria-hidden="true"></span>';
	const READ_END   = '<span class="arnsmesu-read-mark" data-arnvx-read="end" aria-hidden="true"></span>';

	/** @var array|null Sums of the posts of the list screen, read with the first cell. */
	private static $list_totals = null;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'cleanup' ) );
		if ( self::is_beacon() ) {
			self::handle_beacon();
		}
		if ( is_admin() ) {
			if ( ! wp_doing_ajax() ) {
				add_action( 'admin_init', array( __CLASS__, 'admin_maintenance' ) );
				add_action( 'current_screen', array( __CLASS__, 'screen' ) );
			}
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	/* Posts list column ---------------------------------------------------------- */

	/** The "Reads (30 days)" column of the posts list, sortable. */
	public static function screen( $screen ) {
		if ( ! $screen instanceof WP_Screen || 'edit' !== $screen->base || 'post' !== $screen->post_type ) {
			return;
		}
		add_filter( 'manage_post_posts_columns', array( __CLASS__, 'column' ) );
		add_action( 'manage_post_posts_custom_column', array( __CLASS__, 'cell' ), 10, 2 );
		add_filter( 'manage_edit-post_sortable_columns', array( __CLASS__, 'sortable' ) );
		add_filter( 'posts_clauses', array( __CLASS__, 'order' ), 10, 2 );
	}

	public static function column( $columns ) {
		$columns['arnsmesu_reads'] = __( 'Reads (30 days)', 'arn-smart-site-utilities-for-elementor' );
		return $columns;
	}

	public static function sortable( $columns ) {
		$columns['arnsmesu_reads'] = 'arnsmesu_reads';
		return $columns;
	}

	/** "12,480 · 61% read"; the sums of the whole page come from one query. */
	public static function cell( $column, $post_id ) {
		if ( 'arnsmesu_reads' !== $column ) {
			return;
		}
		if ( null === self::$list_totals ) {
			global $wp_query;
			$ids               = $wp_query instanceof WP_Query ? wp_list_pluck( (array) $wp_query->posts, 'ID' ) : array();
			self::$list_totals = self::post_totals( $ids, wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), wp_date( 'Y-m-d' ) );
		}
		$sums = isset( self::$list_totals[ $post_id ] ) ? self::$list_totals[ $post_id ] : null;
		if ( ! $sums || ! $sums['views'] ) {
			echo '<span class="description">' . esc_html__( 'No reads yet', 'arn-smart-site-utilities-for-elementor' ) . '</span>';
			return;
		}
		echo esc_html( number_format_i18n( $sums['views'] ) );
		/* translators: %s: share of the readers who read to the end, e.g. "61%" */
		echo ' <span class="description">· ' . esc_html( sprintf( __( '%s read', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( 100 * $sums['finish_rate'] ) . '%' ) ) . '</span>';
	}

	/** Orders the posts list by the reads of the last 30 days when asked; unread posts last. */
	public static function order( $clauses, $query ) {
		global $wpdb;
		if ( ! $query instanceof WP_Query || ! $query->is_main_query() || 'arnsmesu_reads' !== $query->get( 'orderby' ) ) {
			return $clauses;
		}
		$order              = 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC';
		$clauses['join']   .= $wpdb->prepare(
			" LEFT JOIN (SELECT post_id, SUM(views) AS arnsmesu_reads FROM %i WHERE day >= %s GROUP BY post_id) arnsmesu_r ON arnsmesu_r.post_id = {$wpdb->posts}.ID",
			self::table(),
			wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS )
		);
		$clauses['orderby'] = "COALESCE(arnsmesu_r.arnsmesu_reads, 0) {$order}, {$wpdb->posts}.post_date DESC";
		return $clauses;
	}

	/* Table ------------------------------------------------------------------ */

	/** Create or upgrade the table (admin path only). */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$tenths  = '';
		for ( $tenth = 0; $tenth < 10; $tenth++ ) {
			$tenths .= "left_{$tenth} int(10) unsigned NOT NULL DEFAULT 0,\n";
		}
		dbDelta(
			"CREATE TABLE {$table} (
post_id bigint(20) unsigned NOT NULL,
day date NOT NULL,
views int(10) unsigned NOT NULL DEFAULT 0,
timed int(10) unsigned NOT NULL DEFAULT 0,
finished int(10) unsigned NOT NULL DEFAULT 0,
read_time int(10) unsigned NOT NULL DEFAULT 0,
{$tenths}PRIMARY KEY  (post_id,day),
KEY day (day)
) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, true );
	}

	/** The table of this release, and the cleanup planned when rows exist. */
	public static function admin_maintenance() {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::install();
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			self::schedule_next();
		}
	}

	/**
	 * Uninstall: the table and its schema option, unless ARN Smart Vendix is
	 * installed (it keeps reading the same days), and the cleanup event.
	 */
	public static function uninstall() {
		global $wpdb;
		wp_clear_scheduled_hook( self::CRON );
		if ( is_file( WP_PLUGIN_DIR . '/arn-vendix/arn-vendix.php' ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own table.
		delete_option( self::DB_OPTION );
	}

	/* Beacon ----------------------------------------------------------------- */

	/** The reading script on a published post. */
	public static function enqueue() {
		if ( ! is_singular( 'post' ) || is_preview() || current_user_can( 'edit_posts' ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! self::countable( $post ) ) {
			return;
		}
		wp_enqueue_script( 'arnsmesu-news-reads', ARNSMESU_URL . 'assets/js/news-reads.js', array(), ARNSMESU_VERSION, true );
		$config = wp_json_encode(
			array(
				'url'        => admin_url( 'admin-ajax.php' ),
				'action'     => self::AJAX,
				'post'       => (int) $post->ID,
				'finish'     => self::FINISH_SECONDS,
				'maxSeconds' => self::MAX_SECONDS,
			)
		);
		wp_add_inline_script( 'arnsmesu-news-reads', 'window.arnsmesuNewsReads = ' . $config . ';', 'before' );
		add_filter( 'the_content', array( __CLASS__, 'mark_content' ), 20 );
	}

	/** The marks around the content of the post being read, once per page. */
	public static function mark_content( $content ) {
		if ( ! in_the_loop() || ! is_main_query() || (int) get_the_ID() !== (int) get_queried_object_id() ) {
			return $content;
		}
		remove_filter( 'the_content', array( __CLASS__, 'mark_content' ), 20 );
		return self::READ_START . $content . self::READ_END;
	}

	/** A published post without a password. */
	public static function countable( WP_Post $post ) {
		return 'post' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password;
	}

	/** Whether this is the beacon's admin-ajax request (answered on init, before the wp-admin files load). */
	private static function is_beacon() {
		if ( ! wp_doing_ajax() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing like admin-ajax.php; the public counter has no nonce (cached pages).
		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
		return self::AJAX === $action;
	}

	/**
	 * Answers the beacon: "post", "s" the reader's state, "t" the reading
	 * seconds, and on a later beacon of the same page view "p", the state
	 * reported before. A public write: cached pages cannot carry a fresh nonce;
	 * it changes one post's row of today and reaches nothing else.
	 */
	private static function handle_beacon() {
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex' );
			send_nosniff_header();
			nocache_headers();
		}
		$fields = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Public counter; cached pages cannot carry a fresh nonce.
		foreach ( array( 'post', 's', 't', 'p' ) as $name ) {
			if ( isset( $_POST[ $name ] ) ) {
				$fields[ $name ] = is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : null;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$read  = self::fields( $fields );
		$post  = $read ? get_post( $read['post'] ) : null;
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( ! $post || ! self::countable( $post ) || self::is_bot( $agent ) ) {
			wp_send_json_error( null, 400 );
		}
		if ( current_user_can( 'edit_posts' ) ) {
			wp_send_json_success( array( 'counted' => false ) );
		}
		if ( isset( $read['p'] ) ) {
			wp_send_json_success( array( 'counted' => self::add_more( $read['post'], $read['p'], $read['s'], $read['t'] ) ) );
		}
		self::add_read( $read['post'], $read['s'], $read['t'] );
		wp_send_json_success( array( 'counted' => true ) );
	}

	/**
	 * Valid beacon fields as numbers, null otherwise.
	 *
	 * @param array $fields post, s, t and p as posted.
	 * @return array|null
	 */
	public static function fields( array $fields ) {
		$read = array();
		foreach ( array( 'post', 's', 't', 'p' ) as $name ) {
			if ( ! array_key_exists( $name, $fields ) ) {
				continue;
			}
			if ( ! is_string( $fields[ $name ] ) || ! preg_match( '/^\d{1,19}$/', $fields[ $name ] ) ) {
				return null;
			}
			$read[ $name ] = (int) $fields[ $name ];
		}
		if ( empty( $read['post'] ) || ! isset( $read['s'], $read['t'] ) || $read['s'] > self::FINISHED || ( isset( $read['p'] ) && $read['p'] > $read['s'] ) ) {
			return null;
		}
		$read['t'] = min( self::MAX_SECONDS, $read['t'] );
		return $read;
	}

	/** Search engine bots, link previews, monitors and headless browsers. */
	public static function is_bot( $agent ) {
		return '' === $agent || (bool) preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|pingdom|monitor/i', $agent );
	}

	/* Writing ---------------------------------------------------------------- */

	/**
	 * Counts a view with its reading data.
	 *
	 * @param int $post_id Post.
	 * @param int $state   0 … 9 the tenth reached, FINISHED the end.
	 * @param int $seconds Reading seconds.
	 * @return bool Whether the row was written.
	 */
	public static function add_read( $post_id, $state, $seconds ) {
		global $wpdb;
		$counts = array_fill_keys( self::COUNTERS, 0 );
		$counts['views']     = 1;
		$counts['timed']     = 1;
		$counts['read_time'] = min( self::MAX_SECONDS, max( 0, (int) $seconds ) );
		$counts[ self::state_column( $state ) ] = 1;
		$columns   = implode( ', ', self::COUNTERS );
		$additions = array();
		foreach ( self::COUNTERS as $counter ) {
			$additions[] = "{$counter} = {$counter} + VALUES({$counter})";
		}
		$updates  = implode( ', ', $additions );
		$values   = array_merge( array( self::table(), (int) $post_id, wp_date( 'Y-m-d' ) ), array_values( $counts ) );
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table (%i); the column names are the fixed COUNTERS and every value goes to prepare().
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (post_id, day, {$columns}) VALUES (%d, %s, " . implode( ', ', array_fill( 0, count( self::COUNTERS ), '%d' ) ) . ") ON DUPLICATE KEY UPDATE {$updates}",
				$values
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$wpdb->suppress_errors( $suppress );
		return false !== $result;
	}

	/**
	 * A reader who came back reads further: moves the reader from the state
	 * reported before to the new one and adds the new seconds, in today's row,
	 * only while it holds a reader in the state before.
	 *
	 * @param int $post_id Post.
	 * @param int $from    State reported before.
	 * @param int $state   New state.
	 * @param int $seconds Seconds since the last beacon.
	 * @return bool Whether a row changed.
	 */
	public static function add_more( $post_id, $from, $state, $seconds ) {
		global $wpdb;
		$seconds  = min( self::MAX_SECONDS, max( 0, (int) $seconds ) );
		$day      = wp_date( 'Y-m-d' );
		$suppress = $wpdb->suppress_errors( true );
		if ( $state === $from ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic counter update of the own table.
			$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET read_time = read_time + %d WHERE post_id = %d AND day = %s', self::table(), $seconds, $post_id, $day ) );
		} else {
			$old = self::state_column( $from );
			$new = self::state_column( $state );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Atomic counter update of the own table; the column names come from state_column()'s fixed list.
			$changed = $wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET {$old} = {$old} - 1, {$new} = {$new} + 1, read_time = read_time + %d WHERE post_id = %d AND day = %s AND {$old} > 0",
					self::table(),
					$seconds,
					$post_id,
					$day
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		}
		$wpdb->suppress_errors( $suppress );
		return (bool) $changed;
	}

	private static function state_column( $state ) {
		return self::FINISHED === (int) $state ? 'finished' : 'left_' . max( 0, min( 9, (int) $state ) );
	}

	/* Reading ---------------------------------------------------------------- */

	/**
	 * Reads and readers who finished, per post, between two site-time days.
	 *
	 * @param int[]  $post_ids Posts.
	 * @param string $from     Y-m-d.
	 * @param string $to       Y-m-d.
	 * @return array<int,array{views:int,finish_rate:float}>
	 */
	public static function post_totals( array $post_ids, $from, $to ) {
		global $wpdb;
		$post_ids = array_values( array_filter( array_map( 'absint', $post_ids ) ) );
		if ( ! $post_ids ) {
			return array();
		}
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin statistics of the own table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT post_id, SUM(views) AS views, SUM(timed) AS timed, SUM(finished) AS finished FROM %i WHERE post_id IN (' . implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) ) . ') AND day BETWEEN %s AND %s GROUP BY post_id',
				array_merge( array( self::table() ), $post_ids, array( $from, $to ) )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->suppress_errors( $suppress );
		$totals = array();
		foreach ( (array) $rows as $row ) {
			$totals[ (int) $row->post_id ] = array(
				'views'       => (int) $row->views,
				'finish_rate' => (int) $row->timed ? (float) $row->finished / (int) $row->timed : 0.0,
			);
		}
		return $totals;
	}

	/* Keeping time ------------------------------------------------------------ */

	/** The first day that is kept (site time). */
	public static function cutoff() {
		$days = ARNSMESU_News::settings()['stats_days'];
		$days = max( 30, min( 1825, (int) $days ) );
		return wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	}

	private static function oldest() {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$oldest   = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, no input.
		$wpdb->suppress_errors( $suppress );
		return $oldest ? (string) $oldest : '';
	}

	/** The cron event: removes the expired days, a month per query, for at most CLEANUP_BUDGET seconds. */
	public static function cleanup() {
		global $wpdb;
		$cutoff   = self::cutoff();
		$started  = microtime( true );
		$suppress = $wpdb->suppress_errors( true );
		do {
			$oldest = self::oldest();
			if ( '' === $oldest || $oldest >= $cutoff ) {
				break;
			}
			$until = gmdate( 'Y-m-d', strtotime( $oldest . ' +' . self::CLEANUP_DAYS . ' days' ) );
			$until = $until < $cutoff ? $until : $cutoff;
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), $until ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} while ( microtime( true ) - $started < self::CLEANUP_BUDGET );
		$wpdb->suppress_errors( $suppress );
		self::schedule_next();
	}

	/** Plans the next cleanup: in five minutes while expired days remain, on the day the oldest row expires otherwise, none for an empty table. */
	public static function schedule_next() {
		wp_clear_scheduled_hook( self::CRON );
		$oldest = self::oldest();
		if ( '' === $oldest ) {
			return;
		}
		if ( $oldest < self::cutoff() ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::CRON );
			return;
		}
		$days = max( 30, min( 1825, (int) ARNSMESU_News::settings()['stats_days'] ) );
		try {
			$expires = ( new DateTimeImmutable( $oldest . ' 00:10', wp_timezone() ) )->modify( '+' . $days . ' days' );
		} catch ( Exception $error ) {
			return;
		}
		wp_schedule_single_event( max( time() + MINUTE_IN_SECONDS, $expires->getTimestamp() ), self::CRON );
	}
}
