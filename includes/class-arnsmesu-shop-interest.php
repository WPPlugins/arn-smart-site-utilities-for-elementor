<?php
/**
 * Product interest (VDX-F-041): views and adds to cart per product and day,
 * without cookies or personal data, and the "Interest (30 days)" column of the
 * products list. WooCommerce → Product Interest, off by default.
 *
 * - Views: the product page sends one small request after it has loaded, once
 *   per browser session (assets/js/shop-interest.js), so cached pages are
 *   counted; answered on init, before admin-ajax.php loads the wp-admin files.
 * - Adds to cart are counted in WooCommerce's own add to cart (classic, AJAX and
 *   Store API), once per add whatever the quantity; the parent of a variation.
 *
 * The counts go to {prefix}arnvx_shop_stats, the daily table of ARN Smart
 * Vendix's store analytics (its other table is made too, empty), so they stay
 * when Vendix takes over. One INSERT … ON DUPLICATE KEY UPDATE per request; the
 * tables are made on the admin path; expired days are removed by a cron event
 * planned only while the table has rows.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Shop_Interest {

	const TOOL = 'woo_analytics';

	/** Tables and schema option shared with ARN Smart Vendix. */
	const STATS_TABLE   = 'arnvx_shop_stats';
	const SOURCES_TABLE = 'arnvx_shop_sources';
	const DB_OPTION     = 'arnvx_shop_db';
	const DB_VERSION    = '1';

	const CRON = 'arnsmesu_shop_stats_cleanup';
	const AJAX = 'arnsmesu_shop_view';

	/** One cleanup query removes at most this many days; one run stops after this many seconds. */
	const CLEANUP_DAYS   = 31;
	const CLEANUP_BUDGET = 10;

	/** @var array|null Sums of the products of the list screen, read with the first cell. */
	private static $list_totals = null;

	public static function default_settings() {
		return array(
			'enabled'    => 0,
			'stats_days' => 365,
		);
	}

	public static function sanitize_settings( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		// An empty or unsent field keeps the saved period: absint( '' ) saved 30 days and the next cleanup deleted older counts.
		$days = isset( $raw['stats_days'] ) && is_scalar( $raw['stats_days'] ) && '' !== trim( (string) $raw['stats_days'] ) ? absint( $raw['stats_days'] ) : (int) self::settings()['stats_days'];
		return array(
			'enabled'    => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
			'stats_days' => max( 30, min( 1825, $days ) ),
		);
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	public static function enabled() {
		$s = self::settings();
		return ! empty( $s['enabled'] ) && class_exists( 'WooCommerce', false );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::STATS_TABLE;
	}

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'cleanup' ) );
		if ( self::is_view_request() ) {
			self::handle_view();
		}
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'added_to_cart' ), 10, 2 );
		if ( is_admin() ) {
			if ( ! wp_doing_ajax() ) {
				add_action( 'admin_init', array( __CLASS__, 'admin_maintenance' ) );
				add_action( 'current_screen', array( __CLASS__, 'screen' ) );
			}
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	/** Whether this visitor's actions are counted (not shop managers). */
	private static function tracking() {
		return ! current_user_can( 'manage_woocommerce' );
	}

	/* Tables -------------------------------------------------------------------- */

	/** Create or upgrade both tables, as ARN Smart Vendix makes them (admin path only). */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$stats   = self::table();
		$sources = $wpdb->prefix . self::SOURCES_TABLE;
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$stats} (
product_id bigint(20) unsigned NOT NULL,
day date NOT NULL,
views int(10) unsigned NOT NULL DEFAULT 0,
carts int(10) unsigned NOT NULL DEFAULT 0,
checkouts int(10) unsigned NOT NULL DEFAULT 0,
orders int(10) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (product_id,day),
KEY day (day)
) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$sources} (
product_id bigint(20) unsigned NOT NULL,
day date NOT NULL,
source tinyint(3) unsigned NOT NULL,
views int(10) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (product_id,day,source),
KEY day (day)
) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, true );
	}

	public static function admin_maintenance() {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::install();
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			self::schedule_next();
		}
	}

	/** Uninstall: the tables and their option, unless ARN Smart Vendix is installed (it reads the same days), and the cleanup event. */
	public static function uninstall() {
		global $wpdb;
		wp_clear_scheduled_hook( self::CRON );
		if ( is_file( WP_PLUGIN_DIR . '/arn-vendix/arn-vendix.php' ) ) {
			return;
		}
		foreach ( array( self::table(), $wpdb->prefix . self::SOURCES_TABLE ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops the plugin's own table.
		}
		delete_option( self::DB_OPTION );
	}

	/* Counting -------------------------------------------------------------------- */

	/** The view script on product pages. */
	public static function enqueue() {
		if ( ! is_singular( 'product' ) || is_preview() || ! self::tracking() ) {
			return;
		}
		$product = get_queried_object();
		if ( ! $product instanceof WP_Post || ! self::countable( $product ) ) {
			return;
		}
		wp_enqueue_script( 'arnsmesu-shop-interest', ARNSMESU_URL . 'assets/js/shop-interest.js', array(), ARNSMESU_VERSION, true );
		$config = wp_json_encode(
			array(
				'url'     => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX,
				'product' => (int) $product->ID,
			)
		);
		wp_add_inline_script( 'arnsmesu-shop-interest', 'window.arnsmesuShopInterest = ' . $config . ';', 'before' );
	}

	/** A published product without a password. */
	public static function countable( WP_Post $post ) {
		return 'product' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password;
	}

	private static function is_view_request() {
		if ( ! wp_doing_ajax() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing like admin-ajax.php; the public counter has no nonce (cached pages).
		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : '';
		return self::AJAX === $action;
	}

	/**
	 * Answers the view request of one published product. A public write: cached
	 * pages cannot carry a fresh nonce; it adds one view to one product's row of
	 * today and reaches nothing else.
	 */
	private static function handle_view() {
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex' );
			send_nosniff_header();
			nocache_headers();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public counter; cached pages cannot carry a fresh nonce.
		$product = isset( $_POST['product'] ) && is_string( $_POST['product'] ) ? absint( wp_unslash( $_POST['product'] ) ) : 0;
		$post    = $product ? get_post( $product ) : null;
		$agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( ! $post || ! self::countable( $post ) || '' === $agent || preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|pingdom|monitor/i', $agent ) ) {
			wp_send_json_error( null, 400 );
		}
		if ( ! self::tracking() ) {
			wp_send_json_success( array( 'counted' => false ) );
		}
		self::add( $product, 'views' );
		wp_send_json_success( array( 'counted' => true ) );
	}

	/** woocommerce_add_to_cart: one add of the product (the parent of a variation). */
	public static function added_to_cart( $cart_item_key, $product_id ) {
		if ( self::tracking() ) {
			self::add( (int) $product_id, 'carts' );
		}
	}

	/**
	 * Adds one to a counter of a product today in one query.
	 *
	 * @param int    $product_id Product.
	 * @param string $counter    views or carts.
	 * @return bool
	 */
	public static function add( $product_id, $counter ) {
		global $wpdb;
		$views    = 'views' === $counter ? 1 : 0;
		$carts    = 'carts' === $counter ? 1 : 0;
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic counter of the own table (%i).
		$result = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (product_id, day, views, carts, checkouts, orders) VALUES (%d, %s, %d, %d, 0, 0) ON DUPLICATE KEY UPDATE views = views + VALUES(views), carts = carts + VALUES(carts)', self::table(), (int) $product_id, wp_date( 'Y-m-d' ), $views, $carts ) );
		$wpdb->suppress_errors( $suppress );
		return false !== $result;
	}

	/* Products list column -------------------------------------------------------- */

	public static function screen( $screen ) {
		if ( $screen instanceof WP_Screen && 'edit' === $screen->base && 'product' === $screen->post_type ) {
			add_filter( 'manage_product_posts_columns', array( __CLASS__, 'column' ), 20 );
			add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'cell' ), 10, 2 );
		}
	}

	public static function column( $columns ) {
		$columns['arnsmesu_interest'] = __( 'Interest (30 days)', 'arn-smart-site-utilities-for-elementor' );
		return $columns;
	}

	/** "3,920 views · 402 added to cart"; the sums of the page come from one query. */
	public static function cell( $column, $post_id ) {
		if ( 'arnsmesu_interest' !== $column ) {
			return;
		}
		if ( null === self::$list_totals ) {
			global $wp_query;
			$ids               = $wp_query instanceof WP_Query ? wp_list_pluck( (array) $wp_query->posts, 'ID' ) : array();
			self::$list_totals = self::product_totals( $ids, wp_date( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), wp_date( 'Y-m-d' ) );
		}
		$sums = isset( self::$list_totals[ $post_id ] ) ? self::$list_totals[ $post_id ] : null;
		if ( ! $sums || ( ! $sums['views'] && ! $sums['carts'] ) ) {
			echo '<span class="description">' . esc_html__( 'No views yet', 'arn-smart-site-utilities-for-elementor' ) . '</span>';
			return;
		}
		/* translators: %s: number of views */
		echo esc_html( sprintf( _n( '%s view', '%s views', $sums['views'], 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $sums['views'] ) ) );
		/* translators: %s: number of adds to cart */
		echo ' <span class="description">· ' . esc_html( sprintf( __( '%s added to cart', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $sums['carts'] ) ) ) . '</span>';
	}

	/**
	 * Views and adds to cart per product between two site-time days.
	 *
	 * @param int[]  $product_ids Products.
	 * @param string $from        Y-m-d.
	 * @param string $to          Y-m-d.
	 * @return array<int,array{views:int,carts:int}>
	 */
	public static function product_totals( array $product_ids, $from, $to ) {
		global $wpdb;
		$product_ids = array_values( array_filter( array_map( 'absint', $product_ids ) ) );
		if ( ! $product_ids ) {
			return array();
		}
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin list numbers of the own table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT product_id, SUM(views) AS views, SUM(carts) AS carts FROM %i WHERE product_id IN (' . implode( ', ', array_fill( 0, count( $product_ids ), '%d' ) ) . ') AND day BETWEEN %s AND %s GROUP BY product_id',
				array_merge( array( self::table() ), $product_ids, array( $from, $to ) )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->suppress_errors( $suppress );
		$totals = array();
		foreach ( (array) $rows as $row ) {
			$totals[ (int) $row->product_id ] = array(
				'views' => (int) $row->views,
				'carts' => (int) $row->carts,
			);
		}
		return $totals;
	}

	/* Keeping time ------------------------------------------------------------------ */

	private static function cutoff() {
		$days = max( 30, min( 1825, (int) self::settings()['stats_days'] ) );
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
		$days = max( 30, min( 1825, (int) self::settings()['stats_days'] ) );
		try {
			$expires = ( new DateTimeImmutable( $oldest . ' 00:10', wp_timezone() ) )->modify( '+' . $days . ' days' );
		} catch ( Exception $error ) {
			return;
		}
		wp_schedule_single_event( max( time() + MINUTE_IN_SECONDS, $expires->getTimestamp() ), self::CRON );
	}

	/* Settings panel ----------------------------------------------------------------- */

	/** WooCommerce → Product Interest. */
	public static function render_panel() {
		$s = self::settings();
		ARNSMESU_Tool_UI::panel_open( 'woocommerce-product-interest', __( 'Product Interest', 'arn-smart-site-utilities-for-elementor' ), __( 'Views and adds to cart of each product, in the "Interest (30 days)" column of the products list.', 'arn-smart-site-utilities-for-elementor' ) );
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Count product views and adds to cart', 'arn-smart-site-utilities-for-elementor' ), $s );
		?>
		<div class="arnsmesu-field">
			<label><strong><?php esc_html_e( 'Keep daily counts for (days)', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
				<input type="number" min="30" max="1825" required name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'stats_days' ) ); ?>" value="<?php echo esc_attr( (string) $s['stats_days'] ); ?>">
			</label>
		</div>
		<div class="arnsmesu-notice"><p><?php esc_html_e( 'A product view is counted once per browser session with a small request after the page loads, so cached pages are counted too; adds to cart are counted when they happen. No cookies and no personal data are used; search engine bots and shop managers are not counted.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php
		ARNSMESU_Tool_UI::panel_close();
	}
}
