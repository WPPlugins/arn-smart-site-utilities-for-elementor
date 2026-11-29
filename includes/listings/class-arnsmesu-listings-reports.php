<?php
/**
 * Listings (VDX-F-072 b, package LF4): report and takedown, the notice-and-action flow of the
 * EU Digital Services Act (DSA) for listings.
 *
 * - Notice (Art. 16): "Report this listing" on the listings of types whose profile turns
 *   reports on opens a form (reason, explanation, name and e-mail address, good-faith
 *   statement) that posts to REST POST /listings/report (to admin-post.php without
 *   JavaScript). Signed form token, minimum time, honeypot, a limit per network address
 *   (hashed; the hash is cleared after a day) and one open report per listing and reporter.
 *   The reporter gets a confirmation of receipt, the site a notice with the link to the
 *   report screen.
 * - Decision and statement of reasons (Art. 17): a person dismisses the report or removes
 *   the listing (status arnsmesu_removed) on a ground (illegal content, the terms of the
 *   site) with the facts and circumstances. The owner gets the statement of reasons (never
 *   who reported), every reporter the outcome.
 * - Internal complaint (Art. 20): the owner appeals from the owner dashboard (filter
 *   arnsmesu/listings/dashboard_row_actions) within the appeal period, at least six months;
 *   a person upholds or reverses the removal. A reporter whose report was dismissed
 *   complains with the signed link of the outcome mail (COMPLAINT_ARG; the form is shown on
 *   the owners' listings page, else on the listing) within the same period, once per report;
 *   a person upholds the decision or changes it (the report is opened again for a new
 *   decision), and the reporter is told.
 * - Repeat infringers (Art. 23): each removal is a strike of the owner (user option
 *   arnsmesu_listing_strikes; for a listing sent without an account, of its e-mail address in
 *   the keyed hash list OPTION_GUEST_STRIKES); enough strikes within the window suspend
 *   posting (is_suspended(), is_guest_suspended()), with a warning one strike before. Reports
 *   dismissed as manifestly unfounded can stop the reports of their sender for a while (off
 *   by default).
 *
 * Storage: the table {prefix}arnsmesu_listing_reports, made on an admin request
 * (install(); option DB_OPTION holds its version). Visitor requests never make it: a report
 * sent before it exists is refused as unavailable.
 *
 * This part starts on every request (parts.php "always") for the personal data tools and
 * is_suspended(); the report form, the routes and the screens start while the module runs
 * (arnsmesu/listings/boot). The screens of the site team are ARNSMESU_Listings_Reports_Admin.
 * The texts are examples, not legal advice.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Reports {

	/** Table of the reports, without the prefix. */
	const TABLE = 'arnsmesu_listing_reports';

	/** Option with the version of the table. */
	const DB_OPTION = 'arnsmesu_listing_reports_db';

	/** Version of the table (schema()); 2 added the reporter's complaint. */
	const DB_VERSION = '2';

	/** REST route under the namespace of the module. */
	const ROUTE = '/listings/report';

	/** admin-post.php action of a report sent without JavaScript. */
	const REPORT_ACTION = 'arnsmesu_listing_report';

	/** admin-post.php action of an owner's appeal. */
	const APPEAL_ACTION = 'arnsmesu_listing_appeal';

	/** admin-post.php action of a reporter's complaint. */
	const COMPLAINT_ACTION = 'arnsmesu_listing_complaint';

	/** Request parameter of the signed complaint link: "<report ID>.<signature>". */
	const COMPLAINT_ARG = 'arnsmesu_lst_complaint';

	/** Request parameter of a notice after a redirect (a fixed code, never user text). */
	const NOTICE_PARAM = 'arnsmesu_lst_notice';

	/** Request parameter of the listing the notice is about. */
	const POST_PARAM = 'arnsmesu_lst_post';

	/** Handle of the stylesheet and of the script. */
	const HANDLE = 'arnsmesu-listings-report';

	/** User option with the strikes of an owner (UTC timestamps of removals). */
	const OPTION_STRIKES = 'arnsmesu_listing_strikes';

	/** User option with the end of a suspension of posting (UTC timestamp). */
	const OPTION_SUSPENDED = 'arnsmesu_listing_suspended_until';

	/**
	 * Option (not autoloaded) with the strikes of the e-mail addresses of listings sent without
	 * an account: keyed hash of the address => array( strikes: timestamps within the window,
	 * until: end of a suspension ).
	 */
	const OPTION_GUEST_STRIKES = 'arnsmesu_listing_guest_strikes';

	/** Most addresses OPTION_GUEST_STRIKES keeps (the least recent go first). */
	const GUEST_MAX = 1000;

	/** Fewest characters of an explanation or an appeal. */
	const MIN_TEXT = 20;

	/** Most characters of an explanation or an appeal. */
	const MAX_TEXT = 2000;

	/** Most characters of the facts of a decision and of a note. */
	const MAX_DECISION = 5000;

	/** Most characters of a name, an e-mail address and a reference. */
	const MAX_LINE = 190;

	/** Seconds a form must be open before it is sent. */
	const MIN_SECONDS = 3;

	/** Seconds a form token stays valid. */
	const TOKEN_TTL = 86400;

	/** Reports per network address in an hour. */
	const RATE_HOUR = 5;

	/** Reports per network address in a day. */
	const RATE_DAY = 20;

	/** Reasons that need the name and e-mail address of the reporter (DSA Art. 16(2)(c)). */
	const IDENTITY_REASONS = array( 'illegal' );

	/** Grounds of a removal. */
	const GROUNDS = array( 'illegal', 'terms' );

	/** Shortest appeal period in days: the DSA asks for at least six months (Art. 20(1)). */
	const MIN_APPEAL_DAYS = 180;

	/** Rows per page of the personal data tools. */
	const PAGE_SIZE = 100;

	/* Start ---------------------------------------------------------------------------- */

	/**
	 * Every request: the personal data part; the rest while the module runs.
	 *
	 * @return void
	 */
	public static function boot() {
		ARNSMESU_Listings_Privacy::add( 'reports', __( 'Listing reports', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'export' ), array( __CLASS__, 'erase' ) );
		add_action( 'arnsmesu/listings/boot', array( __CLASS__, 'start' ) );
	}

	/**
	 * arnsmesu/listings/boot: the form, the routes, the appeal and the screens. The intake
	 * checks the "reports" switch on every call, so a change of the settings takes effect in
	 * the same request.
	 *
	 * @return void
	 */
	public static function start() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
		add_action( 'arnsmesu/listings/details_actions', array( __CLASS__, 'details_actions' ) );
		add_action( 'admin_post_' . self::REPORT_ACTION, array( __CLASS__, 'handle_report' ) );
		add_action( 'admin_post_nopriv_' . self::REPORT_ACTION, array( __CLASS__, 'handle_report' ) );
		add_filter( 'arnsmesu/listings/dashboard_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_' . self::APPEAL_ACTION, array( __CLASS__, 'handle_appeal' ) );
		add_action( 'admin_post_nopriv_' . self::APPEAL_ACTION, array( __CLASS__, 'handle_appeal' ) );
		add_action( 'admin_post_' . self::COMPLAINT_ACTION, array( __CLASS__, 'handle_complaint' ) );
		add_action( 'admin_post_nopriv_' . self::COMPLAINT_ACTION, array( __CLASS__, 'handle_complaint' ) );
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'ensure_table' ) );
			ARNSMESU_Listings_Reports_Admin::register();
		}
	}

	/**
	 * The "reports" settings of the module.
	 *
	 * @return array
	 */
	private static function config() {
		$settings = ARNSMESU_Listings::settings();
		return $settings['reports'];
	}

	/**
	 * Whether visitors can report listings (the switch of the Listings panel).
	 *
	 * @return bool
	 */
	public static function accepting() {
		$config = self::config();
		return ! empty( $config['enabled'] );
	}

	/**
	 * Whether a listing can be reported now: reports are on, its type turns the report link
	 * on and it is published.
	 *
	 * @param WP_Post|int $post Post or ID.
	 * @return bool
	 */
	public static function can_report( $post ) {
		$post = self::post( $post );
		if ( ! $post || 'publish' !== $post->post_status || ! self::accepting() ) {
			return false;
		}
		$profile = ARNSMESU_Listings::profile( $post->post_type );
		return null !== $profile && ! empty( $profile['report'] );
	}

	/**
	 * The reasons a report can give: the site's own list of the panel (one text each; the
	 * key is made from the text, so it stays while the text does), else the built-in one.
	 *
	 * @return array<string,string> Key => label.
	 */
	public static function reasons() {
		$config = self::config();
		$own    = array();
		foreach ( (array) $config['reasons'] as $label ) {
			if ( is_scalar( $label ) && '' !== trim( (string) $label ) ) {
				$own[ self::reason_key( (string) $label ) ] = (string) $label;
			}
		}
		return array() !== $own ? $own : self::builtin_reasons();
	}

	/**
	 * The key of a reason of the site's own list.
	 *
	 * @param string $label Reason text.
	 * @return string
	 */
	private static function reason_key( $label ) {
		return 'own_' . substr( md5( $label ), 0, 12 );
	}

	/**
	 * The built-in reasons. "illegal" needs the reporter's name and e-mail address; a report
	 * of child sexual abuse material does not (DSA Art. 16(2)(c)).
	 *
	 * @return array<string,string>
	 */
	public static function builtin_reasons() {
		return array(
			'illegal'       => __( 'Illegal content', 'arn-smart-site-utilities-for-elementor' ),
			'child_abuse'   => __( 'Child sexual abuse material', 'arn-smart-site-utilities-for-elementor' ),
			'fraud'         => __( 'Fraud or scam', 'arn-smart-site-utilities-for-elementor' ),
			'counterfeit'   => __( 'Counterfeit goods', 'arn-smart-site-utilities-for-elementor' ),
			'prohibited'    => __( 'Prohibited item', 'arn-smart-site-utilities-for-elementor' ),
			'misleading'    => __( 'Misleading listing', 'arn-smart-site-utilities-for-elementor' ),
			'spam'          => __( 'Duplicate or spam', 'arn-smart-site-utilities-for-elementor' ),
			'category'      => __( 'Wrong category', 'arn-smart-site-utilities-for-elementor' ),
			'personal_data' => __( 'Personal data shared without consent', 'arn-smart-site-utilities-for-elementor' ),
			'other'         => __( 'Other', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The label of a reason, the key itself when the list no longer has it.
	 *
	 * @param string $reason Reason key.
	 * @return string
	 */
	public static function reason_label( $reason ) {
		$reasons = self::reasons() + self::builtin_reasons();
		return isset( $reasons[ $reason ] ) ? $reasons[ $reason ] : (string) $reason;
	}

	/**
	 * The label of the ground of a removal.
	 *
	 * @param string $ground illegal or terms.
	 * @return string
	 */
	public static function ground_label( $ground ) {
		if ( 'illegal' === $ground ) {
			return __( 'Illegal content', 'arn-smart-site-utilities-for-elementor' );
		}
		return __( 'Incompatible with the terms and conditions of the site', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Days an owner can appeal a removal: the setting, never less than six months.
	 *
	 * @return int
	 */
	public static function appeal_days() {
		$config = self::config();
		return max( self::MIN_APPEAL_DAYS, (int) $config['appeal_days'] );
	}

	/**
	 * Manifestly unfounded reports (within the strike window) after which the reports of the
	 * same e-mail address or user are not processed; 0 turns the counter off (the default).
	 *
	 * @return int
	 */
	public static function abuse_limit() {
		$config = self::config();
		$limit  = isset( $config['abuse_limit'] ) ? (int) $config['abuse_limit'] : 0;

		/**
		 * Manifestly unfounded reports after which a reporter is stopped; 0 for never.
		 *
		 * @param int $limit Limit of the settings.
		 */
		return max( 0, (int) apply_filters( 'arnsmesu/listings/report_abuse_limit', $limit ) );
	}

	/* Table ------------------------------------------------------------------------------ */

	/**
	 * @return string Table name with the prefix.
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * CREATE TABLE statement for dbDelta(). Times are UTC. Besides the columns of the design:
	 * ground_ref (the law or the section of the terms relied on) and who decided an appeal,
	 * when, with which note (the same columns as ARN Smart Vendix's reports table); from
	 * version 2 the reporter's complaint: its text, time and status (open, upheld, changed),
	 * the decision it was about (complaint_decision), who decided it, when, with which note.
	 *
	 * @param string $charset_collate Character set and collation.
	 * @return string
	 */
	public static function schema( $charset_collate ) {
		$table = self::table();
		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
			reason varchar(40) NOT NULL DEFAULT '',
			details text NOT NULL,
			reporter_name varchar(190) NOT NULL DEFAULT '',
			reporter_email varchar(190) NOT NULL DEFAULT '',
			reporter_id bigint(20) unsigned NOT NULL DEFAULT 0,
			good_faith tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'open',
			decision varchar(20) NOT NULL DEFAULT '',
			ground varchar(20) NOT NULL DEFAULT '',
			ground_ref varchar(190) NOT NULL DEFAULT '',
			decision_text text NOT NULL,
			decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
			decided_at datetime NULL DEFAULT NULL,
			appeal_text text NOT NULL,
			appeal_at datetime NULL DEFAULT NULL,
			appeal_status varchar(20) NOT NULL DEFAULT '',
			appeal_by bigint(20) unsigned NOT NULL DEFAULT 0,
			appeal_decided_at datetime NULL DEFAULT NULL,
			appeal_note text NOT NULL,
			complaint_text text NOT NULL,
			complaint_at datetime NULL DEFAULT NULL,
			complaint_status varchar(20) NOT NULL DEFAULT '',
			complaint_decision varchar(20) NOT NULL DEFAULT '',
			complaint_by bigint(20) unsigned NOT NULL DEFAULT 0,
			complaint_decided_at datetime NULL DEFAULT NULL,
			complaint_note text NOT NULL,
			created_at datetime NOT NULL,
			ip_hash char(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY status (status),
			KEY owner_id (owner_id),
			KEY reporter_email (reporter_email),
			KEY ip_created (ip_hash,created_at)
		) {$charset_collate};";
	}

	/**
	 * Whether the table of this version was made (an autoloaded option: no query).
	 *
	 * @return bool
	 */
	public static function ready() {
		return self::DB_VERSION === (string) get_option( self::DB_OPTION, '' );
	}

	/**
	 * Makes or updates the table (admin requests only).
	 *
	 * @return bool Whether the table is ready.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( self::schema( $wpdb->get_charset_collate() ) );
		if ( ! self::table_exists() ) {
			return false;
		}
		update_option( self::DB_OPTION, self::DB_VERSION );
		return true;
	}

	/**
	 * admin_init (and the report screens, the personal data tools): the table, when it is
	 * missing or old.
	 *
	 * @return bool Whether the table is ready.
	 */
	public static function ensure_table() {
		return self::ready() || self::install();
	}

	/**
	 * Whether the table exists (the personal data tools also run while the module is off).
	 *
	 * @return bool
	 */
	private static function table_exists() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin requests only.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * One report.
	 *
	 * @param int $id Report ID.
	 * @return object|null
	 */
	public static function row( $id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ) );
		return $row ? $row : null;
	}

	/**
	 * Every report about a listing, the newest first.
	 *
	 * @param int $post_id Listing ID.
	 * @return object[]
	 */
	public static function rows_for_post( $post_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d ORDER BY id DESC", (int) $post_id ) );
	}

	/**
	 * The report that carries the last removal of a listing (and its appeal). Reports decided
	 * together share the time of the decision; the one with the highest ID carries it.
	 *
	 * @param int $post_id Listing ID.
	 * @return object|null
	 */
	public static function removal( $post_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d AND decision = %s ORDER BY decided_at DESC, id DESC LIMIT 1", (int) $post_id, 'removed' ) );
		return $row ? $row : null;
	}

	/**
	 * Reports of one listing type for the admin list: open reports, open appeals and open
	 * complaints first.
	 *
	 * @param string $post_type Post type.
	 * @param string $view      '' (all), open, dismissed, actioned, appeals or complaints.
	 * @param int    $limit     Rows.
	 * @param int    $offset    Rows to skip.
	 * @return object[]
	 */
	public static function list_rows( $post_type, $view, $limit, $offset ) {
		global $wpdb;
		$table = self::table();
		$where = self::view_where( $view );
		if ( 'appeals' === $view ) {
			$order = "( r.appeal_status = 'open' ) DESC, r.appeal_at DESC";
		} elseif ( 'complaints' === $view ) {
			$order = "( r.complaint_status = 'open' ) DESC, r.complaint_at DESC";
		} else {
			$order = "( r.status = 'open' OR r.appeal_status = 'open' OR r.complaint_status = 'open' ) DESC, r.created_at DESC";
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the view and order parts are fixed strings.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.* FROM {$table} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id WHERE p.post_type = %s{$where[0]} ORDER BY {$order}, r.id DESC LIMIT %d OFFSET %d",
				array_merge( array( (string) $post_type ), $where[1], array( max( 1, (int) $limit ), max( 0, (int) $offset ) ) )
			)
		);
		// phpcs:enable
	}

	/**
	 * Number of reports of one listing type per view.
	 *
	 * @param string $post_type Post type.
	 * @return array<string,int> '' (all), open, dismissed, actioned, appeals, complaints.
	 */
	public static function view_counts( $post_type ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, SUM( r.status = 'open' ) AS open_count, SUM( r.status = 'dismissed' ) AS dismissed_count, SUM( r.status = 'actioned' ) AS actioned_count, SUM( r.appeal_status <> '' ) AS appeal_count, SUM( r.complaint_status <> '' ) AS complaint_count FROM {$table} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id WHERE p.post_type = %s", (string) $post_type ) );
		return array(
			''           => $row ? (int) $row->total : 0,
			'open'       => $row ? (int) $row->open_count : 0,
			'dismissed'  => $row ? (int) $row->dismissed_count : 0,
			'actioned'   => $row ? (int) $row->actioned_count : 0,
			'appeals'    => $row ? (int) $row->appeal_count : 0,
			'complaints' => $row ? (int) $row->complaint_count : 0,
		);
	}

	/**
	 * The condition of a view of the admin list.
	 *
	 * @param string $view View.
	 * @return array array( SQL starting with " AND", arguments ).
	 */
	private static function view_where( $view ) {
		if ( in_array( $view, array( 'open', 'dismissed', 'actioned' ), true ) ) {
			return array( ' AND r.status = %s', array( $view ) );
		}
		if ( 'appeals' === $view ) {
			return array( " AND r.appeal_status <> ''", array() );
		}
		if ( 'complaints' === $view ) {
			return array( " AND r.complaint_status <> ''", array() );
		}
		return array( '', array() );
	}

	/* Front end ---------------------------------------------------------------------------- */

	/**
	 * The stylesheet (and the script) of the report form and of the appeal block; the job
	 * application form shares the stylesheet.
	 *
	 * @param bool $script Whether the report form is printed (it needs the script).
	 * @return void
	 */
	public static function enqueue( $script ) {
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_register_style( self::HANDLE, ARNSMESU_Listings::asset_url( 'css/listings-report.css' ), array(), ARNSMESU_VERSION );
			wp_register_script(
				self::HANDLE,
				ARNSMESU_Listings::asset_url( 'js/listings-report.js' ),
				array(),
				ARNSMESU_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		wp_enqueue_style( self::HANDLE );
		if ( $script ) {
			wp_enqueue_script( self::HANDLE );
		}
	}

	/**
	 * The single page of a listing that can be reported loads the assets in the head (the
	 * details block prints the link later in the page).
	 *
	 * @return void
	 */
	public static function enqueue_scripts() {
		if ( is_singular() && self::can_report( get_queried_object_id() ) ) {
			self::enqueue( true );
		}
	}

	/**
	 * "Report this listing" in the actions of the details block of a listing
	 * (arnsmesu/listings/details_actions).
	 *
	 * @param WP_Post|int $post Listing.
	 * @return void
	 */
	public static function details_actions( $post ) {
		$post = self::post( $post );
		if ( ! $post ) {
			return;
		}
		// The signed link of a reporter's complaint about this listing shows the complaint instead.
		$complaint = self::complaint_row_of_request();
		if ( $complaint && (int) $complaint->post_id === (int) $post->ID ) {
			echo self::complaint_view(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its output.
			return;
		}
		if ( ! self::can_report( $post ) ) {
			return;
		}
		self::enqueue( true );
		echo ARNSMESU_Listings_Frontend::template( 'report', self::form_data( $post ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its output.
	}

	/**
	 * The data of templates/listings/report.php.
	 *
	 * @param WP_Post $post Listing.
	 * @return array
	 */
	private static function form_data( WP_Post $post ) {
		$user   = wp_get_current_user();
		$member = $user->exists();
		return array(
			'post_id'     => (int) $post->ID,
			'id'          => 'arnsmesu-lst-report-' . $post->ID,
			'action'      => admin_url( 'admin-post.php' ),
			'rest'        => rest_url( ARNSMESU_Listings::rest_namespace() . self::ROUTE ),
			'rest_nonce'  => $member ? wp_create_nonce( 'wp_rest' ) : '',
			'nonce'       => $member ? wp_create_nonce( self::REPORT_ACTION ) : '',
			'token'       => self::token( $post->ID ),
			'reasons'     => self::reasons(),
			'identity'    => self::IDENTITY_REASONS,
			'name'        => $member ? (string) $user->display_name : '',
			'email'       => $member ? (string) $user->user_email : '',
			'min'         => self::MIN_TEXT,
			'max'         => self::MAX_TEXT,
			'notice'      => self::notice_for( $post->ID, self::form_notices() ),
			'privacy_url' => (string) get_privacy_policy_url(),
			'texts'       => array(
				'sending' => __( 'Sending your report…', 'arn-smart-site-utilities-for-elementor' ),
				'failed'  => __( 'Your report could not be sent. Check your connection and try again.', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
	}

	/**
	 * A signed form token: the time the form was printed and the listing, with an HMAC under the
	 * site key of this plugin (ARNSMESU_Site_Key), not WordPress' own salts.
	 *
	 * @param int      $post_id Listing ID.
	 * @param int|null $time    Time of the form; null for now.
	 * @return string
	 */
	public static function token( $post_id, $time = null ) {
		$time = null === $time ? time() : (int) $time;
		return $time . '.' . ARNSMESU_Site_Key::hash( 'listings-report', $time . '|' . (int) $post_id );
	}

	/**
	 * Seconds since a form token of a listing was made.
	 *
	 * @param string $token   Token.
	 * @param int    $post_id Listing ID.
	 * @return int -1 when the token is not valid for the listing or too old.
	 */
	private static function token_age( $token, $post_id ) {
		if ( ! preg_match( '/^(\d{1,11})\.([a-f0-9]{64})$/', (string) $token, $parts ) ) {
			return -1;
		}
		if ( ! hash_equals( ARNSMESU_Site_Key::hash( 'listings-report', $parts[1] . '|' . (int) $post_id ), $parts[2] ) ) {
			return -1;
		}
		$age = time() - (int) $parts[1];
		return $age >= 0 && $age <= self::TOKEN_TTL ? $age : -1;
	}

	/* Intake ---------------------------------------------------------------------------- */

	/**
	 * rest_api_init.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			ARNSMESU_Listings::rest_namespace(),
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_submit' ),
				// Anyone may report; submit() checks the token, the timing, the limits and the fields.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * REST POST /listings/report. A logged-in visitor sends the REST nonce (X-WP-Nonce, checked
	 * by WordPress before the user is known); every visitor sends the signed form token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_submit( WP_REST_Request $request ) {
		$result = self::submit( (array) $request->get_params(), get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$messages = self::messages();
		return new WP_REST_Response(
			array(
				'ok'      => true,
				'message' => $messages['lst_report_sent'],
			),
			201
		);
	}

	/**
	 * A report sent without JavaScript (admin-post.php): back to the listing with a notice.
	 *
	 * @return void
	 */
	public static function handle_report() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- A member's nonce is checked below; a visitor's signed token in submit().
		$input   = isset( $_POST ) && is_array( $_POST ) ? wp_unslash( $_POST ) : array();
		$post_id = isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$user_id = get_current_user_id();
		if ( $user_id > 0 && ! wp_verify_nonce( self::text( $input, '_wpnonce' ), self::REPORT_ACTION ) ) {
			$code = 'lst_report_refused';
		} else {
			$result = self::submit( $input, $user_id );
			$code   = is_wp_error( $result ) ? $result->get_error_code() : 'lst_report_sent';
		}
		$post     = $post_id > 0 ? get_post( $post_id ) : null;
		$fallback = $post && 'publish' === $post->post_status ? (string) get_permalink( $post ) : home_url( '/' );
		self::redirect_back( $code, $post_id, $fallback, '#arnsmesu-lst-report-' . $post_id );
	}

	/**
	 * Checks and stores a report, then sends the confirmation of receipt and the site notice.
	 *
	 * @param array $input   post_id, reason, details, name, email, good_faith, token, website (honeypot).
	 * @param int   $user_id Reporter (0 for a visitor).
	 * @return int|WP_Error Report ID; the error code is a notice code (lst_report_*), its data
	 *                      the HTTP status and, for wrong fields, field => message.
	 */
	public static function submit( array $input, $user_id = 0 ) {
		global $wpdb;
		$post_id = isset( $input['post_id'] ) && is_numeric( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		$post    = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post || ! self::can_report( $post ) ) {
			return self::error( 'lst_report_unavailable', 404 );
		}
		if ( '' !== self::text( $input, 'website' ) ) {
			return self::error( 'lst_report_refused', 400 );
		}
		$age = self::token_age( self::text( $input, 'token' ), $post->ID );
		if ( $age < 0 ) {
			return self::error( 'lst_report_refused', 400 );
		}
		if ( $age < self::MIN_SECONDS ) {
			return self::error( 'lst_report_too_fast', 400 );
		}
		// No table work on a visitor's request: the next admin page makes the table.
		if ( ! self::ready() ) {
			return self::error( 'lst_report_unavailable', 503 );
		}
		// The keyed hash of the sender's network (an IPv6 address counts as its /64), as the submission and contact forms count.
		$ip_hash = ARNSMESU_Listings_Submit::ip_key();
		if ( self::rate_limited( $ip_hash ) ) {
			return self::error( 'lst_report_limit', 429 );
		}

		list( $values, $errors ) = self::validate( $input );
		if ( array() !== $errors ) {
			$messages = self::messages();
			return new WP_Error(
				'lst_report_invalid',
				$messages['lst_report_invalid'],
				array(
					'status' => 400,
					'fields' => $errors,
				)
			);
		}
		$user_id = max( 0, (int) $user_id );
		if ( self::reporter_blocked( $values['email'], $user_id ) ) {
			return self::error( 'lst_report_blocked', 403 );
		}
		if ( self::has_open_report( $post->ID, $values['email'], $user_id ) ) {
			return self::error( 'lst_report_duplicate', 409 );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
		$inserted = $wpdb->insert(
			self::table(),
			array(
				'post_id'        => $post->ID,
				'owner_id'       => self::owner_user( $post ),
				'reason'         => $values['reason'],
				'details'        => $values['details'],
				'reporter_name'  => $values['name'],
				'reporter_email' => $values['email'],
				'reporter_id'    => $user_id,
				'good_faith'     => 1,
				'status'         => 'open',
				'decision'       => '',
				'ground'         => '',
				'ground_ref'     => '',
				'decision_text'  => '',
				'decided_by'     => 0,
				'appeal_text'    => '',
				'appeal_status'  => '',
				'appeal_by'      => 0,
				'appeal_note'    => '',
				'complaint_text' => '',
				'complaint_note' => '',
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
				'ip_hash'        => $ip_hash,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $inserted ) {
			return self::error( 'lst_report_unavailable', 503 );
		}
		$row = self::row( (int) $wpdb->insert_id );
		self::mail_receipt( $row, $post );
		self::mail_site_report( $row, $post );

		/**
		 * A listing was reported.
		 *
		 * @param int $report_id Report ID.
		 * @param int $post_id   Listing ID.
		 */
		do_action( 'arnsmesu/listings/reported', (int) $row->id, (int) $post->ID );

		return (int) $row->id;
	}

	/**
	 * The fields of a report, cleaned, and the messages of the wrong ones.
	 *
	 * @param array $input Submitted values.
	 * @return array array( values: reason, details, name, email; errors: field => message ).
	 */
	private static function validate( array $input ) {
		$errors  = array();
		$reasons = self::reasons();
		$reason  = sanitize_key( self::text( $input, 'reason' ) );
		if ( ! isset( $reasons[ $reason ] ) ) {
			$errors['reason'] = __( 'Choose a reason.', 'arn-smart-site-utilities-for-elementor' );
		}
		$details = trim( sanitize_textarea_field( self::text( $input, 'details' ) ) );
		$length  = self::length( $details );
		if ( $length < self::MIN_TEXT || $length > self::MAX_TEXT ) {
			/* translators: 1: fewest characters, 2: most characters. */
			$errors['details'] = sprintf( __( 'Write between %1$d and %2$d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_TEXT, self::MAX_TEXT );
		}
		$name = trim( sanitize_text_field( self::text( $input, 'name' ) ) );
		if ( self::length( $name ) > self::MAX_LINE ) {
			/* translators: %d: most characters. */
			$errors['name'] = sprintf( __( 'Use at most %d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MAX_LINE );
		}
		$given = trim( self::text( $input, 'email' ) );
		$email = sanitize_email( $given );
		if ( '' !== $given && ( ! is_email( $email ) || strlen( $email ) > self::MAX_LINE ) ) {
			$errors['email'] = __( 'Enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( in_array( $reason, self::IDENTITY_REASONS, true ) ) {
			if ( '' === $name ) {
				$errors['name'] = __( 'Enter your name: a report of illegal content needs it.', 'arn-smart-site-utilities-for-elementor' );
			}
			if ( '' === $given ) {
				$errors['email'] = __( 'Enter your e-mail address: a report of illegal content needs it.', 'arn-smart-site-utilities-for-elementor' );
			}
		}
		if ( ! in_array( self::text( $input, 'good_faith' ), array( '1', 'on', 'true', 'yes' ), true ) ) {
			$errors['good_faith'] = __( 'Confirm that your report is accurate and complete.', 'arn-smart-site-utilities-for-elementor' );
		}
		return array(
			array(
				'reason'  => $reason,
				'details' => $details,
				'name'    => $name,
				'email'   => isset( $errors['email'] ) ? '' : $email,
			),
			$errors,
		);
	}

	/**
	 * Whether a network reached the hourly or the daily limit of reports. The stored reports
	 * are the counter: nothing is written for a check.
	 *
	 * @param string $ip_hash Rate limit key of the network (ARNSMESU_Listings_Submit::ip_key());
	 *                        '' (no address) is not limited, as in ARNSMESU_Listings_Submit::rate_take().
	 * @return bool
	 */
	private static function rate_limited( $ip_hash ) {
		global $wpdb;
		if ( '' === (string) $ip_hash ) {
			return false;
		}
		$table = self::table();
		$now   = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS day_count, SUM( created_at >= %s ) AS hour_count FROM {$table} WHERE ip_hash = %s AND created_at >= %s", gmdate( 'Y-m-d H:i:s', $now - HOUR_IN_SECONDS ), (string) $ip_hash, gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS ) ) );
		return $row && ( (int) $row->hour_count >= self::RATE_HOUR || (int) $row->day_count >= self::RATE_DAY );
	}

	/**
	 * The condition that finds the reports of a reporter by e-mail address or user.
	 *
	 * @param string $email   E-mail address ('' for none).
	 * @param int    $user_id User ID (0 for none).
	 * @return array|null array( SQL, arguments ); null when neither identifies the reporter.
	 */
	private static function reporter_where( $email, $user_id ) {
		$parts = array();
		$args  = array();
		if ( '' !== (string) $email ) {
			$parts[] = 'reporter_email = %s';
			$args[]  = (string) $email;
		}
		if ( (int) $user_id > 0 ) {
			$parts[] = 'reporter_id = %d';
			$args[]  = (int) $user_id;
		}
		return array() !== $parts ? array( '( ' . implode( ' OR ', $parts ) . ' )', $args ) : null;
	}

	/**
	 * Whether the reporter has an open report about the listing.
	 *
	 * @param int    $post_id Listing ID.
	 * @param string $email   E-mail address.
	 * @param int    $user_id User ID.
	 * @return bool
	 */
	private static function has_open_report( $post_id, $email, $user_id ) {
		global $wpdb;
		$where = self::reporter_where( $email, $user_id );
		if ( null === $where ) {
			return false;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the condition is built from placeholders.
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE post_id = %d AND status = %s AND {$where[0]} LIMIT 1", array_merge( array( (int) $post_id, 'open' ), $where[1] ) ) );
	}

	/**
	 * Whether the reports of an e-mail address or user are not processed now: as many of
	 * their reports as the limit were dismissed as manifestly unfounded within the strike
	 * window (DSA Art. 23(2)). The reporter was warned in the mails of those decisions.
	 *
	 * @param string $email   E-mail address.
	 * @param int    $user_id User ID.
	 * @return bool
	 */
	public static function reporter_blocked( $email, $user_id ) {
		global $wpdb;
		$limit = self::abuse_limit();
		$where = self::reporter_where( (string) $email, (int) $user_id );
		if ( $limit < 1 || null === $where || ! self::ready() ) {
			return false;
		}
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - self::strike_days() * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the condition is built from placeholders.
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE decision = %s AND decided_at >= %s AND {$where[0]}", array_merge( array( 'unfounded', $since ), $where[1] ) ) );
		return $count >= $limit;
	}

	/**
	 * The texts of the outcomes of a report.
	 *
	 * @return array<string,string> Code => text.
	 */
	private static function messages() {
		return array(
			'lst_report_sent'        => __( 'Thank you. Your report was sent and a person will review it. If you gave your e-mail address, we sent you a confirmation.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_report_invalid'     => __( 'Your report was not sent. Check the reason, the explanation (20 to 2000 characters), your name and e-mail address (needed for illegal content) and the confirmation, then send it again.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_report_refused'     => __( 'Your report could not be sent. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_report_too_fast'    => __( 'Your report was sent too quickly. Check it and send it again.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_report_limit'       => __( 'Too many reports were sent from your connection. Try again later.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_report_duplicate'   => __( 'You already reported this listing. A person is reviewing it.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_report_blocked'     => __( 'Your reports are not processed for a time, because several of your earlier reports were manifestly unfounded.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_report_unavailable' => __( 'This listing cannot be reported right now.', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The notices of the report form after it was sent without JavaScript.
	 *
	 * @return array<string,array> Code => array( text, type ).
	 */
	private static function form_notices() {
		$notices = array();
		foreach ( self::messages() as $code => $text ) {
			$notices[ $code ] = array(
				'text' => $text,
				'type' => 'lst_report_sent' === $code ? 'success' : 'error',
			);
		}
		return $notices;
	}

	/**
	 * An error of submit() with its fixed text.
	 *
	 * @param string $code   Notice code.
	 * @param int    $status HTTP status.
	 * @return WP_Error
	 */
	private static function error( $code, $status ) {
		$messages = self::messages();
		return new WP_Error( $code, $messages[ $code ], array( 'status' => (int) $status ) );
	}

	/* Decisions ---------------------------------------------------------------------------- */

	/**
	 * Dismisses a report. The reporter is told; "manifestly unfounded" counts towards the
	 * reporter abuse limit. The caller checks the nonce and the capability.
	 *
	 * @param int    $report_id Report ID.
	 * @param string $note      Note to the reporter ('' for none).
	 * @param bool   $unfounded Whether the report was manifestly unfounded.
	 * @param int    $user_id   The person who decided.
	 * @return true|WP_Error
	 */
	public static function dismiss( $report_id, $note, $unfounded, $user_id ) {
		global $wpdb;
		$row = self::row( $report_id );
		if ( ! $row || 'open' !== $row->status ) {
			return new WP_Error( 'lst_report_not_open', __( 'This report was decided already.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$note = trim( sanitize_textarea_field( (string) $note ) );
		if ( self::length( $note ) > self::MAX_DECISION ) {
			return new WP_Error( 'lst_report_decision_invalid', __( 'The note is too long.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		// Only an open report changes: of two people deciding at once, the first wins.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$updated = $wpdb->update(
			self::table(),
			array(
				'status'        => 'dismissed',
				'decision'      => $unfounded ? 'unfounded' : 'dismissed',
				'decision_text' => $note,
				'decided_by'    => (int) $user_id,
				'decided_at'    => gmdate( 'Y-m-d H:i:s' ),
			),
			array(
				'id'     => (int) $row->id,
				'status' => 'open',
			),
			array( '%s', '%s', '%s', '%d', '%s' ),
			array( '%d', '%s' )
		);
		if ( 1 !== $updated ) {
			return new WP_Error( 'lst_report_not_open', __( 'This report was decided already.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		self::mail_outcome( self::row( $row->id ) );
		self::forget_addresses();
		return true;
	}

	/**
	 * The network address hashes serve only the daily limit: those older than a day are
	 * cleared whenever the site team decides a report.
	 *
	 * @return void
	 */
	private static function forget_addresses() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET ip_hash = '' WHERE ip_hash <> '' AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
	}

	/**
	 * Removes the listing of a report (status arnsmesu_removed). Every open report about the
	 * listing is decided with it; the owner gets the statement of reasons and a strike, every
	 * reporter the outcome. The caller checks the nonce and the capability.
	 *
	 * @param int    $report_id Report ID.
	 * @param string $ground    illegal or terms.
	 * @param string $facts     Facts and circumstances.
	 * @param string $reference The law or the section of the terms relied on ('' for none).
	 * @param int    $user_id   The person who decided.
	 * @return true|WP_Error
	 */
	public static function remove( $report_id, $ground, $facts, $reference, $user_id ) {
		global $wpdb;
		$row = self::row( $report_id );
		if ( ! $row || 'open' !== $row->status ) {
			return new WP_Error( 'lst_report_not_open', __( 'This report was decided already.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$post = get_post( (int) $row->post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'lst_report_no_listing', __( 'The listing no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$ground    = (string) $ground;
		$facts     = trim( sanitize_textarea_field( (string) $facts ) );
		$reference = trim( sanitize_text_field( (string) $reference ) );
		if ( ! in_array( $ground, self::GROUNDS, true ) || '' === $facts || self::length( $facts ) > self::MAX_DECISION || self::length( $reference ) > self::MAX_LINE ) {
			return new WP_Error( 'lst_report_decision_invalid', __( 'Choose the ground and describe the facts and circumstances.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$time     = time();
		$decision = array(
			'status'        => 'actioned',
			'decision'      => 'removed',
			'owner_id'      => self::owner_user( $post ),
			'ground'        => $ground,
			'ground_ref'    => $reference,
			'decision_text' => $facts,
			'decided_by'    => (int) $user_id,
			'decided_at'    => gmdate( 'Y-m-d H:i:s', $time ),
		);
		$formats  = array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s' );
		// The report of the decision first, only while it is open (two people deciding at once).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$claimed = $wpdb->update(
			self::table(),
			$decision,
			array(
				'id'     => (int) $row->id,
				'status' => 'open',
			),
			$formats,
			array( '%d', '%s' )
		);
		if ( 1 !== $claimed ) {
			return new WP_Error( 'lst_report_not_open', __( 'This report was decided already.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$removed = ARNSMESU_Listings_Status::STATUS_REMOVED === $post->post_status || ARNSMESU_Listings_Status::set_post_status( $post->ID, ARNSMESU_Listings_Status::STATUS_REMOVED );
		if ( ! $removed ) {
			self::reopen( (int) $row->id );
			return new WP_Error( 'lst_report_failed', __( 'The listing could not be removed.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		// The other open reports about the listing share the decision.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->update(
			self::table(),
			$decision,
			array(
				'post_id' => $post->ID,
				'status'  => 'open',
			),
			$formats,
			array( '%d', '%s' )
		);

		$post    = get_post( $post->ID );
		$decided = self::decided_together( $post->ID, $decision['decided_at'] );
		$removal = self::removal( $post->ID );
		self::mail_statement( $removal, $post );
		foreach ( $decided as $reported ) {
			self::mail_outcome( $reported );
		}
		if ( $decision['owner_id'] > 0 ) {
			self::add_strike( $decision['owner_id'], $time );
		} elseif ( self::is_guest_listing( $post->ID ) ) {
			self::add_guest_strike( (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_GUEST_EMAIL, true ), $time );
		}
		self::forget_addresses();

		/**
		 * A listing was removed after a report.
		 *
		 * @param int $post_id   Listing ID.
		 * @param int $report_id The report the decision was taken on.
		 */
		do_action( 'arnsmesu/listings/removed', (int) $post->ID, (int) $row->id );

		return true;
	}

	/**
	 * Takes a decision back: of a report whose listing could not be removed, or of a report
	 * whose dismissal a complaint changed (it waits for a new decision).
	 *
	 * @param int $report_id Report ID.
	 * @return void
	 */
	private static function reopen( $report_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'open', decision = '', ground = '', ground_ref = '', decision_text = '', decided_by = 0, decided_at = NULL WHERE id = %d", (int) $report_id ) );
	}

	/**
	 * The reports of a listing decided by one removal.
	 *
	 * @param int    $post_id    Listing ID.
	 * @param string $decided_at Time of the decision (UTC).
	 * @return object[]
	 */
	private static function decided_together( $post_id, $decided_at ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d AND decision = %s AND decided_at = %s ORDER BY id ASC", (int) $post_id, 'removed', (string) $decided_at ) );
	}

	/**
	 * The last moment an owner can appeal a removal.
	 *
	 * @param object $row Report that carries the removal.
	 * @return int Timestamp.
	 */
	public static function appeal_until( $row ) {
		return self::time_of( $row->decided_at ) + self::appeal_days() * DAY_IN_SECONDS;
	}

	/**
	 * Whether a removal can be appealed now: it is the last removal of its listing, the
	 * listing is still removed, no appeal was made and the period has not passed.
	 *
	 * @param object|null $row Report that carries the removal.
	 * @return bool
	 */
	public static function can_appeal( $row ) {
		if ( ! $row || 'removed' !== $row->decision || '' !== (string) $row->appeal_status || time() > self::appeal_until( $row ) ) {
			return false;
		}
		$post    = get_post( (int) $row->post_id );
		$current = self::removal( (int) $row->post_id );
		return $post && ARNSMESU_Listings_Status::STATUS_REMOVED === $post->post_status && $current && (int) $current->id === (int) $row->id;
	}

	/**
	 * Stores an appeal against a removal: from the owner (handle_appeal() checks the nonce
	 * and can_manage()) or recorded by the site team from an e-mail of the owner.
	 *
	 * @param int    $report_id Report that carries the removal.
	 * @param string $text      Why the listing should be restored.
	 * @return true|WP_Error
	 */
	public static function appeal( $report_id, $text ) {
		global $wpdb;
		$row = self::row( $report_id );
		if ( ! self::can_appeal( $row ) ) {
			return new WP_Error( 'lst_report_appeal_closed', __( 'This removal cannot be appealed any more.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$text   = trim( sanitize_textarea_field( (string) $text ) );
		$length = self::length( $text );
		if ( $length < self::MIN_TEXT || $length > self::MAX_TEXT ) {
			/* translators: 1: fewest characters, 2: most characters. */
			return new WP_Error( 'lst_report_appeal_short', sprintf( __( 'Write between %1$d and %2$d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_TEXT, self::MAX_TEXT ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$updated = $wpdb->update(
			self::table(),
			array(
				'appeal_text'   => $text,
				'appeal_at'     => gmdate( 'Y-m-d H:i:s' ),
				'appeal_status' => 'open',
			),
			array(
				'id'            => (int) $row->id,
				'appeal_status' => '',
			),
			array( '%s', '%s', '%s' ),
			array( '%d', '%s' )
		);
		if ( 1 !== $updated ) {
			return new WP_Error( 'lst_report_appeal_closed', __( 'This removal cannot be appealed any more.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$row  = self::row( $row->id );
		$post = get_post( (int) $row->post_id );
		self::mail_site_appeal( $row, $post );
		self::mail_appeal_receipt( $row, $post );
		return true;
	}

	/**
	 * Decides an open appeal. Upheld: the listing stays removed. Reversed: it is published
	 * again, its strike goes and a suspension the strike caused is lifted. The owner is told.
	 * The caller checks the nonce and the capability.
	 *
	 * @param int    $report_id Report that carries the removal.
	 * @param string $outcome   upheld or reversed.
	 * @param string $note      Note to the owner ('' for none).
	 * @param int    $user_id   The person who decided.
	 * @return true|WP_Error
	 */
	public static function decide_appeal( $report_id, $outcome, $note, $user_id ) {
		global $wpdb;
		$row = self::row( $report_id );
		if ( ! $row || 'open' !== $row->appeal_status ) {
			return new WP_Error( 'lst_report_not_open', __( 'This appeal was decided already.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$note = trim( sanitize_textarea_field( (string) $note ) );
		if ( ! in_array( $outcome, array( 'upheld', 'reversed' ), true ) || self::length( $note ) > self::MAX_DECISION ) {
			return new WP_Error( 'lst_report_decision_invalid', __( 'Choose the outcome of the appeal.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$claimed = $wpdb->update(
			self::table(),
			array(
				'appeal_status'     => $outcome,
				'appeal_by'         => (int) $user_id,
				'appeal_decided_at' => gmdate( 'Y-m-d H:i:s' ),
				'appeal_note'       => $note,
			),
			array(
				'id'            => (int) $row->id,
				'appeal_status' => 'open',
			),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d', '%s' )
		);
		if ( 1 !== $claimed ) {
			return new WP_Error( 'lst_report_not_open', __( 'This appeal was decided already.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'reversed' === $outcome ) {
			$post      = get_post( (int) $row->post_id );
			$published = $post && ( 'publish' === $post->post_status || ARNSMESU_Listings_Status::set_post_status( $post->ID, 'publish' ) );
			if ( ! $published ) {
				self::reopen_appeal( (int) $row->id );
				return new WP_Error( 'lst_report_failed', __( 'The listing could not be published again.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			if ( (int) $row->owner_id > 0 ) {
				self::remove_strike( (int) $row->owner_id, self::time_of( $row->decided_at ) );
			} elseif ( self::is_guest_listing( (int) $row->post_id ) ) {
				self::remove_guest_strike( (string) get_post_meta( (int) $row->post_id, ARNSMESU_Listings::META_GUEST_EMAIL, true ), self::time_of( $row->decided_at ) );
			}

			/**
			 * A removed listing was published again after an appeal.
			 *
			 * @param int $post_id Listing ID.
			 */
			do_action( 'arnsmesu/listings/restored', (int) $row->post_id );
		}
		self::mail_appeal_decision( self::row( $row->id ), get_post( (int) $row->post_id ) );
		return true;
	}

	/**
	 * Takes a decision back from an appeal whose listing could not be published again.
	 *
	 * @param int $report_id Report ID.
	 * @return void
	 */
	private static function reopen_appeal( $report_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET appeal_status = 'open', appeal_by = 0, appeal_decided_at = NULL, appeal_note = '' WHERE id = %d", (int) $report_id ) );
	}

	/* Complaints of reporters ------------------------------------------------------------------ */

	/**
	 * The last moment a reporter can complain about a decision: the appeal period, at least
	 * six months (DSA Art. 20(1)).
	 *
	 * @param object $row Decided report.
	 * @return int Timestamp.
	 */
	public static function complaint_until( $row ) {
		return self::time_of( $row->decided_at ) + self::appeal_days() * DAY_IN_SECONDS;
	}

	/**
	 * Whether the reporter can complain about the decision on a report now: it was dismissed,
	 * the reporter gave an e-mail address (the link went there), no complaint was made and the
	 * period has not passed.
	 *
	 * @param object|null $row Report.
	 * @return bool
	 */
	public static function can_complain( $row ) {
		return $row
			&& 'dismissed' === $row->status
			&& in_array( (string) $row->decision, array( 'dismissed', 'unfounded' ), true )
			&& '' === (string) $row->complaint_status
			&& is_email( (string) $row->reporter_email )
			&& time() <= self::complaint_until( $row );
	}

	/**
	 * The signature of a report's complaint link: the report, the reporter's address and the
	 * decision (a new decision or an erased address ends the link).
	 *
	 * @param object $row Report.
	 * @return string 64 hex characters.
	 */
	private static function complaint_signature( $row ) {
		return ARNSMESU_Site_Key::hash( 'listing-complaint', (int) $row->id . '|' . strtolower( (string) $row->reporter_email ) . '|' . (string) $row->decided_at );
	}

	/**
	 * The address of the complaint form of a decided report: the owners' listings page, else
	 * the published listing.
	 *
	 * @param object $row Report.
	 * @return string '' when the site has neither (the reporter replies by e-mail).
	 */
	public static function complaint_url( $row ) {
		$base = self::dashboard_url();
		if ( '' === $base && 'publish' === get_post_status( (int) $row->post_id ) ) {
			$base = (string) get_permalink( (int) $row->post_id );
		}
		return '' !== $base ? add_query_arg( self::COMPLAINT_ARG, (int) $row->id . '.' . self::complaint_signature( $row ), $base ) : '';
	}

	/**
	 * The report of a complaint link value, when its signature is valid.
	 *
	 * @param string $value "<report ID>.<signature>".
	 * @return object|null
	 */
	public static function complaint_row( $value ) {
		if ( ! preg_match( '/^(\d{1,20})\.([a-f0-9]{64})$/', (string) $value, $parts ) || ! self::ready() ) {
			return null;
		}
		$row = self::row( (int) $parts[1] );
		if ( ! $row || '' === (string) $row->reporter_email || null === $row->decided_at ) {
			return null;
		}
		return hash_equals( self::complaint_signature( $row ), $parts[2] ) ? $row : null;
	}

	/**
	 * The report of the complaint link of this request.
	 *
	 * @return object|null
	 */
	private static function complaint_row_of_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The signature itself is the proof, compared with hash_equals().
		$value = isset( $_GET[ self::COMPLAINT_ARG ] ) && is_string( $_GET[ self::COMPLAINT_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::COMPLAINT_ARG ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return '' !== $value ? self::complaint_row( $value ) : null;
	}

	/**
	 * Whether this request carries a complaint link (the owners' listings page then shows the
	 * complaint instead of the listings).
	 *
	 * @return bool
	 */
	public static function complaint_requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only whether the parameter is there.
		return isset( $_GET[ self::COMPLAINT_ARG ] );
	}

	/**
	 * Stores a reporter's complaint about the dismissal of a report (handle_complaint() checks
	 * the signed link and the nonce). One complaint per report.
	 *
	 * @param int    $report_id Report ID.
	 * @param string $text      Why the decision is wrong.
	 * @return true|WP_Error
	 */
	public static function complain( $report_id, $text ) {
		global $wpdb;
		$row = self::row( $report_id );
		if ( ! self::can_complain( $row ) ) {
			return new WP_Error( 'lst_report_complaint_closed', __( 'This decision cannot be complained about any more.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$text   = trim( sanitize_textarea_field( (string) $text ) );
		$length = self::length( $text );
		if ( $length < self::MIN_TEXT || $length > self::MAX_TEXT ) {
			/* translators: 1: fewest characters, 2: most characters. */
			return new WP_Error( 'lst_report_complaint_short', sprintf( __( 'Write between %1$d and %2$d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_TEXT, self::MAX_TEXT ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$updated = $wpdb->update(
			self::table(),
			array(
				'complaint_text'     => $text,
				'complaint_at'       => gmdate( 'Y-m-d H:i:s' ),
				'complaint_status'   => 'open',
				'complaint_decision' => (string) $row->decision,
			),
			array(
				'id'               => (int) $row->id,
				'status'           => 'dismissed',
				'complaint_status' => '',
			),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d', '%s', '%s' )
		);
		if ( 1 !== $updated ) {
			return new WP_Error( 'lst_report_complaint_closed', __( 'This decision cannot be complained about any more.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$row  = self::row( $row->id );
		$post = get_post( (int) $row->post_id );
		self::mail_site_complaint( $row, $post );
		self::mail_complaint_receipt( $row, $post );
		return true;
	}

	/**
	 * Decides an open complaint. Upheld: the dismissal stays. Changed: the report is opened
	 * again and waits for a new decision on the report screen (the reporter gets its outcome
	 * then). The reporter is told. The caller checks the nonce and the capability.
	 *
	 * @param int    $report_id Report ID.
	 * @param string $outcome   upheld or changed.
	 * @param string $note      Note to the reporter ('' for none).
	 * @param int    $user_id   The person who decided.
	 * @return true|WP_Error
	 */
	public static function decide_complaint( $report_id, $outcome, $note, $user_id ) {
		global $wpdb;
		$row = self::row( $report_id );
		if ( ! $row || 'open' !== $row->complaint_status ) {
			return new WP_Error( 'lst_report_not_open', __( 'This complaint was decided already.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$note = trim( sanitize_textarea_field( (string) $note ) );
		if ( ! in_array( $outcome, array( 'upheld', 'changed' ), true ) || self::length( $note ) > self::MAX_DECISION ) {
			return new WP_Error( 'lst_report_decision_invalid', __( 'Choose the outcome of the complaint.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'changed' === $outcome && ARNSMESU_Listings_Status::STATUS_REMOVED === get_post_status( (int) $row->post_id ) ) {
			return new WP_Error( 'lst_report_complaint_moot', __( 'The listing was removed already: uphold the decision and say so in the note.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$claimed = $wpdb->update(
			self::table(),
			array(
				'complaint_status'     => $outcome,
				'complaint_by'         => (int) $user_id,
				'complaint_decided_at' => gmdate( 'Y-m-d H:i:s' ),
				'complaint_note'       => $note,
			),
			array(
				'id'               => (int) $row->id,
				'complaint_status' => 'open',
			),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d', '%s' )
		);
		if ( 1 !== $claimed ) {
			return new WP_Error( 'lst_report_not_open', __( 'This complaint was decided already.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$decided = self::row( $row->id );
		if ( 'changed' === $outcome ) {
			self::reopen( (int) $row->id );
		}
		self::mail_complaint_decision( $decided );
		return true;
	}

	/**
	 * The complaint block of the complaint link of this request (templates/listings/complaint.php):
	 * the form while the decision can be complained about, else the state of the complaint, else
	 * that the link is no longer valid.
	 *
	 * @return string
	 */
	public static function complaint_view() {
		self::enqueue( false );
		$row  = self::complaint_row_of_request();
		$data = array(
			'id'       => 'arnsmesu-lst-complaint',
			'mode'     => 'closed',
			'listing'  => '',
			'report'   => 0,
			'decision' => '',
			'reasons'  => '',
			'decided'  => '',
			'until'    => '',
			'sent'     => '',
			'note'     => '',
			'action'   => admin_url( 'admin-post.php' ),
			'value'    => '',
			'nonce'    => '',
			'min'      => self::MIN_TEXT,
			'max'      => self::MAX_TEXT,
			'notice'   => null,
		);
		if ( ! $row ) {
			return ARNSMESU_Listings_Frontend::template( 'complaint', $data );
		}
		if ( '' !== (string) $row->complaint_status ) {
			$mode = (string) $row->complaint_status;
		} else {
			$mode = self::can_complain( $row ) ? 'form' : 'closed';
		}
		$data = array_merge(
			$data,
			array(
				'mode'     => $mode,
				'listing'  => self::listing_name( (int) $row->post_id ),
				'report'   => (int) $row->id,
				'decision' => self::decision_label( $row->decision ),
				'reasons'  => (string) $row->decision_text,
				'decided'  => self::date( self::time_of( $row->decided_at ) ),
				'until'    => self::date( self::complaint_until( $row ) ),
				'sent'     => null !== $row->complaint_at ? self::date( self::time_of( $row->complaint_at ) ) : '',
				'note'     => (string) $row->complaint_note,
				'value'    => (int) $row->id . '.' . self::complaint_signature( $row ),
				'nonce'    => wp_create_nonce( self::COMPLAINT_ACTION . '_' . $row->id ),
				'notice'   => self::notice_for( (int) $row->post_id, self::complaint_notices() ),
			)
		);
		return ARNSMESU_Listings_Frontend::template( 'complaint', $data );
	}

	/**
	 * The notices of the complaint form.
	 *
	 * @return array<string,array> Code => array( text, type ).
	 */
	private static function complaint_notices() {
		return array(
			'lst_report_complaint_sent'   => array(
				'text' => __( 'Your complaint was sent. A person will review it and tell you the decision by e-mail.', 'arn-smart-site-utilities-for-elementor' ),
				'type' => 'success',
			),
			'lst_report_complaint_short'  => array(
				/* translators: 1: fewest characters, 2: most characters. */
				'text' => sprintf( __( 'Your complaint was not sent: write between %1$d and %2$d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_TEXT, self::MAX_TEXT ),
				'type' => 'error',
			),
			'lst_report_complaint_closed' => array(
				'text' => __( 'Your complaint was not sent: this decision cannot be complained about any more.', 'arn-smart-site-utilities-for-elementor' ),
				'type' => 'error',
			),
			'lst_report_complaint_denied' => array(
				'text' => __( 'Your complaint was not sent: the form expired or the link is not valid. Open the link of the e-mail again.', 'arn-smart-site-utilities-for-elementor' ),
				'type' => 'error',
			),
		);
	}

	/**
	 * A reporter's complaint (admin-post.php): the signed link and the nonce of the report,
	 * then back to the page of the form with a notice.
	 *
	 * @return void
	 */
	public static function handle_complaint() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce of the report and the signed link are checked below.
		$value = isset( $_POST[ self::COMPLAINT_ARG ] ) && is_string( $_POST[ self::COMPLAINT_ARG ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::COMPLAINT_ARG ] ) ) : '';
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		// The text is cleaned by complain().
		$text = isset( $_POST['complaint'] ) && is_string( $_POST['complaint'] ) ? wp_unslash( $_POST['complaint'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$row  = self::complaint_row( $value );
		$code = 'lst_report_complaint_denied';
		if ( $row && wp_verify_nonce( $nonce, self::COMPLAINT_ACTION . '_' . $row->id ) ) {
			$result = self::complain( (int) $row->id, $text );
			$code   = is_wp_error( $result ) ? $result->get_error_code() : 'lst_report_complaint_sent';
		}
		$fallback = $row ? self::complaint_url( $row ) : '';
		self::redirect_back( $code, $row ? (int) $row->post_id : 0, '' !== $fallback ? $fallback : home_url( '/' ), '#arnsmesu-lst-complaint' );
	}

	/* Strikes ------------------------------------------------------------------------------ */

	/**
	 * The strike window in days.
	 *
	 * @return int
	 */
	private static function strike_days() {
		$config = self::config();
		return max( 1, (int) $config['strike_days'] );
	}

	/**
	 * Every strike of a user (UTC timestamps of removals), oldest first, read from the
	 * database (not from a cached copy) before a change.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function strikes( $user_id ) {
		wp_cache_delete( (int) $user_id, 'user_meta' );
		$strikes = array();
		foreach ( (array) get_user_option( self::OPTION_STRIKES, (int) $user_id ) as $time ) {
			if ( is_numeric( $time ) && (int) $time > 0 ) {
				$strikes[] = (int) $time;
			}
		}
		sort( $strikes );
		return $strikes;
	}

	/**
	 * The strikes of a user within the strike window.
	 *
	 * @param int $user_id User ID.
	 * @return int[]
	 */
	public static function recent_strikes( $user_id ) {
		return self::in_window( self::strikes( $user_id ) );
	}

	/**
	 * The strike times within the strike window.
	 *
	 * @param int[] $times Strike times.
	 * @return int[]
	 */
	private static function in_window( array $times ) {
		$since = time() - self::strike_days() * DAY_IN_SECONDS;
		return array_values(
			array_filter(
				array_map( 'intval', $times ),
				static function ( $time ) use ( $since ) {
					return $time >= $since;
				}
			)
		);
	}

	/**
	 * Until when a user cannot post listings.
	 *
	 * @param int $user_id User ID.
	 * @return int Timestamp; 0 when no suspension was set.
	 */
	public static function suspended_until( $user_id ) {
		return (int) $user_id > 0 ? (int) get_user_option( self::OPTION_SUSPENDED, (int) $user_id ) : 0;
	}

	/**
	 * Whether a user cannot post listings now (the submission handler asks).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_suspended( $user_id ) {
		return self::suspended_until( $user_id ) > time();
	}

	/**
	 * Lifts the suspension of a user.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function lift_suspension( $user_id ) {
		delete_user_option( (int) $user_id, self::OPTION_SUSPENDED );
	}

	/**
	 * Counts a removal against its owner. As many strikes as the setting within the window
	 * suspend posting for the suspension days and tell the owner; one strike before that the
	 * owner is warned.
	 *
	 * @param int $user_id Owner.
	 * @param int $time    Time of the removal.
	 * @return void
	 */
	private static function add_strike( $user_id, $time ) {
		$strikes   = self::strikes( $user_id );
		$strikes[] = (int) $time;
		update_user_option( $user_id, self::OPTION_STRIKES, $strikes );

		$count = count( self::recent_strikes( $user_id ) );
		$until = self::suspension_for( $count, self::suspended_until( $user_id ) );
		if ( $until > 0 ) {
			update_user_option( $user_id, self::OPTION_SUSPENDED, $until );
		}
		$user = get_userdata( (int) $user_id );
		if ( $user ) {
			self::mail_strike( (string) $user->user_email, $count, $until );
		}
	}

	/**
	 * Strikes within the window that suspend posting (the setting, at least one).
	 *
	 * @return int
	 */
	private static function strike_limit() {
		$config = self::config();
		return max( 1, (int) $config['strikes'] );
	}

	/**
	 * The suspension a number of strikes within the window leads to.
	 *
	 * @param int $count   Strikes within the window, the new one included.
	 * @param int $current End of the current suspension (0 for none).
	 * @return int End of the suspension; 0 when the strikes do not suspend (or suspensions are off).
	 */
	private static function suspension_for( $count, $current ) {
		$config = self::config();
		$days   = (int) $config['suspend_days'];
		if ( $days < 1 || $count < self::strike_limit() ) {
			return 0;
		}
		return max( time() + $days * DAY_IN_SECONDS, (int) $current );
	}

	/**
	 * Tells an owner what a new strike led to: the suspension, or a warning one strike before it.
	 *
	 * @param string $to    Owner's e-mail address.
	 * @param int    $count Strikes within the window.
	 * @param int    $until End of the suspension the strike caused (0 for none).
	 * @return void
	 */
	private static function mail_strike( $to, $count, $until ) {
		$config = self::config();
		if ( $until > 0 ) {
			self::mail_suspended( $to, $until, $count );
		} elseif ( (int) $config['suspend_days'] > 0 && $count === self::strike_limit() - 1 ) {
			self::mail_warning( $to, $count, self::strike_limit() );
		}
	}

	/**
	 * Takes back the strike of a reversed removal; a suspension lifts when the strikes left in
	 * the window are fewer than the setting.
	 *
	 * @param int $user_id Owner.
	 * @param int $time    Time of the removal.
	 * @return void
	 */
	private static function remove_strike( $user_id, $time ) {
		$strikes = self::strikes( $user_id );
		$found   = array_search( (int) $time, $strikes, true );
		if ( false === $found ) {
			return;
		}
		unset( $strikes[ $found ] );
		if ( array() !== $strikes ) {
			update_user_option( $user_id, self::OPTION_STRIKES, array_values( $strikes ) );
		} else {
			delete_user_option( $user_id, self::OPTION_STRIKES );
		}
		if ( self::is_suspended( $user_id ) && count( self::recent_strikes( $user_id ) ) < self::strike_limit() ) {
			self::lift_suspension( $user_id );
		}
	}

	/* Strikes of e-mail addresses of listings sent without an account ------------------------- */

	/**
	 * The key of an e-mail address in OPTION_GUEST_STRIKES: a keyed hash, so the list does not
	 * hold the addresses.
	 *
	 * @param string $email E-mail address.
	 * @return string '' for no valid address.
	 */
	private static function guest_key( $email ) {
		$email = sanitize_email( (string) $email );
		return is_email( $email ) ? ARNSMESU_Site_Key::hash( 'listing-guest-strikes', strtolower( $email ) ) : '';
	}

	/**
	 * Every address's entry of OPTION_GUEST_STRIKES.
	 *
	 * @param bool $fresh Read past the object cache (before a change).
	 * @return array<string,array> Key => array( strikes: int[], until: int ).
	 */
	private static function guest_entries( $fresh = false ) {
		if ( $fresh ) {
			wp_cache_delete( self::OPTION_GUEST_STRIKES, 'options' );
		}
		$entries = array();
		foreach ( (array) get_option( self::OPTION_GUEST_STRIKES, array() ) as $key => $entry ) {
			if ( is_string( $key ) && is_array( $entry ) ) {
				$entries[ $key ] = array(
					'strikes' => isset( $entry['strikes'] ) ? array_values( array_filter( array_map( 'intval', (array) $entry['strikes'] ) ) ) : array(),
					'until'   => isset( $entry['until'] ) ? (int) $entry['until'] : 0,
				);
			}
		}
		return $entries;
	}

	/**
	 * The entry of an e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @return array strikes (within the window), until.
	 */
	private static function guest_entry( $email ) {
		$key     = self::guest_key( $email );
		$entries = '' !== $key ? self::guest_entries() : array();
		$entry   = isset( $entries[ $key ] ) ? $entries[ $key ] : array(
			'strikes' => array(),
			'until'   => 0,
		);
		$entry['strikes'] = self::in_window( $entry['strikes'] );
		return $entry;
	}

	/**
	 * The strikes of an e-mail address within the window (removals of its listings).
	 *
	 * @param string $email E-mail address.
	 * @return int[]
	 */
	public static function guest_strikes( $email ) {
		$entry = self::guest_entry( $email );
		return $entry['strikes'];
	}

	/**
	 * Until when listings cannot be sent with an e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @return int Timestamp; 0 when no suspension was set.
	 */
	public static function guest_suspended_until( $email ) {
		$entry = self::guest_entry( $email );
		return $entry['until'];
	}

	/**
	 * Whether listings sent without an account with an e-mail address are refused now (the
	 * submission handler asks).
	 *
	 * @param string $email E-mail address.
	 * @return bool
	 */
	public static function is_guest_suspended( $email ) {
		return self::guest_suspended_until( $email ) > time();
	}

	/**
	 * Lifts the suspension of an e-mail address (its strikes stay).
	 *
	 * @param string $email E-mail address.
	 * @return void
	 */
	public static function lift_guest_suspension( $email ) {
		self::change_guest_entry(
			$email,
			static function ( array $entry ) {
				$entry['until'] = 0;
				return $entry;
			}
		);
	}

	/**
	 * Counts a removal against the e-mail address of a listing sent without an account, with
	 * the rules and the mails of a member's strike.
	 *
	 * @param string $email E-mail address.
	 * @param int    $time  Time of the removal.
	 * @return void
	 */
	private static function add_guest_strike( $email, $time ) {
		$count = 0;
		$until = 0;
		$done  = self::change_guest_entry(
			$email,
			static function ( array $entry ) use ( $time, &$count, &$until ) {
				$entry['strikes'][] = (int) $time;
				$count              = count( self::in_window( $entry['strikes'] ) );
				$until              = self::suspension_for( $count, $entry['until'] );
				if ( $until > 0 ) {
					$entry['until'] = $until;
				}
				return $entry;
			}
		);
		if ( $done ) {
			self::mail_strike( sanitize_email( $email ), $count, $until );
		}
	}

	/**
	 * Takes back the strike of a reversed removal from an e-mail address; its suspension lifts
	 * when the strikes left in the window are fewer than the setting.
	 *
	 * @param string $email E-mail address.
	 * @param int    $time  Time of the removal.
	 * @return void
	 */
	private static function remove_guest_strike( $email, $time ) {
		self::change_guest_entry(
			$email,
			static function ( array $entry ) use ( $time ) {
				$found = array_search( (int) $time, $entry['strikes'], true );
				if ( false !== $found ) {
					unset( $entry['strikes'][ $found ] );
				}
				if ( $entry['until'] > time() && count( self::in_window( $entry['strikes'] ) ) < self::strike_limit() ) {
					$entry['until'] = 0;
				}
				return $entry;
			}
		);
	}

	/**
	 * Changes the entry of an e-mail address under a lock and stores the list: strikes outside
	 * the window and entries with neither strikes nor a running suspension go, and only the
	 * GUEST_MAX most recent addresses stay.
	 *
	 * @param string   $email  E-mail address.
	 * @param callable $change function( array $entry ): array.
	 * @return bool Whether the address was valid.
	 */
	private static function change_guest_entry( $email, $change ) {
		$key = self::guest_key( $email );
		if ( '' === $key ) {
			return false;
		}
		$lock = 'arnsmesu_lst_lock_guest_strikes';
		$held = ARNSMESU_Admin::wait_row_lock( $lock, 10 );
		try {
			$entries         = self::guest_entries( true );
			$entries[ $key ] = call_user_func(
				$change,
				isset( $entries[ $key ] ) ? $entries[ $key ] : array(
					'strikes' => array(),
					'until'   => 0,
				)
			);
			$now  = time();
			$kept = array();
			foreach ( $entries as $entry_key => $entry ) {
				$entry['strikes'] = self::in_window( $entry['strikes'] );
				if ( array() !== $entry['strikes'] || $entry['until'] > $now ) {
					$kept[ $entry_key ] = $entry;
				}
			}
			if ( count( $kept ) > self::GUEST_MAX ) {
				uasort(
					$kept,
					static function ( $a, $b ) {
						return max( array_merge( $b['strikes'], array( $b['until'] ) ) ) <=> max( array_merge( $a['strikes'], array( $a['until'] ) ) );
					}
				);
				$kept = array_slice( $kept, 0, self::GUEST_MAX, true );
			}
			if ( array() === $kept ) {
				delete_option( self::OPTION_GUEST_STRIKES );
			} else {
				update_option( self::OPTION_GUEST_STRIKES, $kept, false );
			}
		} finally {
			if ( $held ) {
				ARNSMESU_Admin::release_row_lock( $lock );
			}
		}
		return true;
	}

	/* Appeals in the owner dashboard -------------------------------------------------------- */

	/**
	 * The removal and the appeal of a removed listing in the owner's list of listings
	 * (arnsmesu/listings/dashboard_row_actions): key "appeal", escaped HTML. Only for who may
	 * manage the listing (its owner, a valid manage link of a visitor's listing).
	 *
	 * @param array       $actions Action key => HTML.
	 * @param WP_Post|int $post    Listing.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		$actions = (array) $actions;
		$post    = self::post( $post );
		if ( ! $post || ARNSMESU_Listings_Status::STATUS_REMOVED !== $post->post_status || ! self::ready() || ! ARNSMESU_Listings::can_manage( $post ) ) {
			return $actions;
		}
		$row = self::removal( $post->ID );
		if ( ! $row ) {
			return $actions;
		}
		self::enqueue( false );
		$actions['appeal'] = ARNSMESU_Listings_Frontend::template( 'appeal', self::appeal_data( $row, $post ) );
		return $actions;
	}

	/**
	 * The data of templates/listings/appeal.php.
	 *
	 * @param object  $row  Report that carries the removal.
	 * @param WP_Post $post Listing.
	 * @return array
	 */
	private static function appeal_data( $row, WP_Post $post ) {
		if ( '' !== (string) $row->appeal_status ) {
			$mode = (string) $row->appeal_status;
		} else {
			$mode = self::can_appeal( $row ) ? 'form' : 'closed';
		}
		return array(
			'post_id'   => (int) $post->ID,
			'id'        => 'arnsmesu-lst-appeal-' . $post->ID,
			'mode'      => $mode,
			'decided'   => self::date( self::time_of( $row->decided_at ) ),
			'ground'    => self::ground_label( $row->ground ),
			'reference' => (string) $row->ground_ref,
			'facts'     => (string) $row->decision_text,
			'until'     => self::date( self::appeal_until( $row ) ),
			'appealed'  => null !== $row->appeal_at ? self::date( self::time_of( $row->appeal_at ) ) : '',
			'note'      => (string) $row->appeal_note,
			'action'    => admin_url( 'admin-post.php' ),
			'nonce'     => wp_create_nonce( self::APPEAL_ACTION . '_' . $post->ID ),
			'manage'    => self::manage_value( $post->ID ),
			'min'       => self::MIN_TEXT,
			'max'       => self::MAX_TEXT,
			'notice'    => self::notice_for( $post->ID, self::appeal_notices() ),
		);
	}

	/**
	 * The manage parameter of this request when it opens a visitor's listing with its valid
	 * key (the appeal form sends it on, so can_manage() knows the visitor again).
	 *
	 * @param int $post_id Listing ID.
	 * @return string '' when the request has no valid manage link of the listing.
	 */
	private static function manage_value( $post_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The key itself is the proof, compared with hash_equals().
		$value = isset( $_REQUEST[ ARNSMESU_Listings::MANAGE_ARG ] ) && is_string( $_REQUEST[ ARNSMESU_Listings::MANAGE_ARG ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ ARNSMESU_Listings::MANAGE_ARG ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! preg_match( '/^(\d+)\.([a-f0-9]{64})$/', $value, $parts ) || (int) $parts[1] !== (int) $post_id ) {
			return '';
		}
		$stored = (string) get_post_meta( (int) $post_id, ARNSMESU_Listings::META_GUEST_KEY, true );
		return '' !== $stored && hash_equals( $stored, ARNSMESU_Listings::guest_key_hash( $parts[2] ) ) ? $value : '';
	}

	/**
	 * The notices of the appeal form.
	 *
	 * @return array<string,array> Code => array( text, type ).
	 */
	private static function appeal_notices() {
		return array(
			'lst_report_appeal_sent'   => array(
				'text' => __( 'Your appeal was sent. A person will review it and tell you the decision by e-mail.', 'arn-smart-site-utilities-for-elementor' ),
				'type' => 'success',
			),
			'lst_report_appeal_short'  => array(
				/* translators: 1: fewest characters, 2: most characters. */
				'text' => sprintf( __( 'Your appeal was not sent: write between %1$d and %2$d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MIN_TEXT, self::MAX_TEXT ),
				'type' => 'error',
			),
			'lst_report_appeal_closed' => array(
				'text' => __( 'Your appeal was not sent: this removal cannot be appealed any more.', 'arn-smart-site-utilities-for-elementor' ),
				'type' => 'error',
			),
			'lst_report_appeal_denied' => array(
				'text' => __( 'Your appeal was not sent: the form expired or you cannot manage this listing. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ),
				'type' => 'error',
			),
		);
	}

	/**
	 * An owner's appeal (admin-post.php): nonce of the listing, can_manage(), then back to the
	 * list of listings with a notice.
	 *
	 * @return void
	 */
	public static function handle_appeal() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce of the listing is checked below.
		$post_id = isset( $_POST['post_id'] ) && is_numeric( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
		$nonce   = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		// The text is cleaned by appeal().
		$text = isset( $_POST['appeal'] ) && is_string( $_POST['appeal'] ) ? wp_unslash( $_POST['appeal'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		$code = 'lst_report_appeal_denied';
		if ( $post && wp_verify_nonce( $nonce, self::APPEAL_ACTION . '_' . $post->ID ) && ARNSMESU_Listings::can_manage( $post ) && self::ready() ) {
			$row    = self::removal( $post->ID );
			$result = $row ? self::appeal( (int) $row->id, $text ) : new WP_Error( 'lst_report_appeal_closed' );
			$code   = is_wp_error( $result ) ? $result->get_error_code() : 'lst_report_appeal_sent';
		}
		$fallback = self::dashboard_url();
		self::redirect_back( $code, $post_id, '' !== $fallback ? $fallback : home_url( '/' ), '#arnsmesu-lst-appeal-' . $post_id );
	}

	/**
	 * Redirects to the page the form was sent from (or the fallback) with a notice code.
	 *
	 * @param string $code     Notice code.
	 * @param int    $post_id  Listing ID.
	 * @param string $fallback Address when there is no referrer of this site.
	 * @param string $fragment Fragment, with "#".
	 * @return void
	 */
	private static function redirect_back( $code, $post_id, $fallback, $fragment ) {
		// wp_get_referer() gives only an address of this site, false otherwise.
		$referer = wp_get_referer();
		$back    = remove_query_arg( array( self::NOTICE_PARAM, self::POST_PARAM ), $referer ? $referer : $fallback );
		$url     = add_query_arg(
			array(
				self::NOTICE_PARAM => sanitize_key( $code ),
				self::POST_PARAM   => (int) $post_id,
			),
			$back
		);
		wp_safe_redirect( $url . $fragment );
		exit;
	}

	/**
	 * The notice of this request for a listing, from a fixed list.
	 *
	 * @param int   $post_id Listing ID.
	 * @param array $notices Code => array( text, type ).
	 * @return array|null
	 */
	private static function notice_for( $post_id, array $notices ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Picks one of the fixed texts.
		$code = isset( $_GET[ self::NOTICE_PARAM ] ) && is_string( $_GET[ self::NOTICE_PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_PARAM ] ) ) : '';
		$post = isset( $_GET[ self::POST_PARAM ] ) && is_numeric( $_GET[ self::POST_PARAM ] ) ? (int) $_GET[ self::POST_PARAM ] : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return '' !== $code && (int) $post_id === $post && isset( $notices[ $code ] ) ? $notices[ $code ] : null;
	}

	/* Mails ---------------------------------------------------------------------------- */

	/**
	 * Where the site gets reports and appeals: the address of the panel, else the
	 * administration address. Mails to reporters and owners answer to it.
	 *
	 * @return string
	 */
	public static function site_address() {
		$config = self::config();
		$notify = (string) $config['notify'];
		return is_email( $notify ) ? $notify : (string) get_option( 'admin_email' );
	}

	/**
	 * The page of the owner's listings ([arnsmesu_listing_dashboard], found by
	 * ARNSMESU_Listings_Dashboard::page_url()), where owners see their removed listings and
	 * appeal, and where the owner of a listing sent without an account asks for a new manage
	 * link.
	 *
	 * @return string '' when the site has none (the owner replies by e-mail).
	 */
	private static function dashboard_url() {
		if ( ! class_exists( 'ARNSMESU_Listings_Dashboard' ) || ! method_exists( 'ARNSMESU_Listings_Dashboard', 'page_url' ) ) {
			return '';
		}
		return esc_url_raw( (string) ARNSMESU_Listings_Dashboard::page_url( 'dashboard' ) );
	}

	/**
	 * Confirmation of receipt to the reporter (DSA Art. 16(4)), when an address was given. The
	 * address is not checked, so the mail holds only the listing, the reference and the reason:
	 * neither the reporter's text nor a name, which would let anyone send their own words with
	 * the site's name to any address.
	 *
	 * @param object  $row  Report.
	 * @param WP_Post $post Listing.
	 * @return void
	 */
	private static function mail_receipt( $row, WP_Post $post ) {
		if ( ! is_email( (string) $row->reporter_email ) ) {
			return;
		}
		$title = self::plain( $post->post_title );
		$lines = array(
			self::greeting( '' ),
			'',
			/* translators: 1: listing title, 2: date, 3: report number. */
			sprintf( __( 'We received your report about the listing "%1$s" on %2$s (reference #%3$d):', 'arn-smart-site-utilities-for-elementor' ), $title, self::date( self::time_of( $row->created_at ) ), (int) $row->id ),
			(string) get_permalink( $post ),
			'',
			/* translators: %s: reason of the report. */
			sprintf( __( 'Reason: %s', 'arn-smart-site-utilities-for-elementor' ), self::reason_label( $row->reason ) ),
			'',
			__( 'A person will review your report and tell you the decision by e-mail. No automated means are used to take the decision.', 'arn-smart-site-utilities-for-elementor' ),
		);
		ARNSMESU_Listings_Mail::send(
			(string) $row->reporter_email,
			/* translators: %s: listing title. */
			sprintf( __( 'We received your report about "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_receipt',
			array( 'reply_to' => self::site_address() )
		);
	}

	/**
	 * Notice of a new report to the site, with the link to its screen.
	 *
	 * @param object  $row  Report.
	 * @param WP_Post $post Listing.
	 * @return void
	 */
	private static function mail_site_report( $row, WP_Post $post ) {
		$title    = self::plain( $post->post_title );
		$reporter = '' !== (string) $row->reporter_name ? (string) $row->reporter_name : __( 'no name given', 'arn-smart-site-utilities-for-elementor' );
		if ( '' !== (string) $row->reporter_email ) {
			$reporter .= ' <' . $row->reporter_email . '>';
		}
		$lines = array(
			/* translators: %s: listing title. */
			sprintf( __( 'A visitor reported the listing "%s".', 'arn-smart-site-utilities-for-elementor' ), $title ),
			(string) get_permalink( $post ),
			'',
			/* translators: %s: reason of the report. */
			sprintf( __( 'Reason: %s', 'arn-smart-site-utilities-for-elementor' ), self::reason_label( $row->reason ) ),
			__( 'Explanation:', 'arn-smart-site-utilities-for-elementor' ),
			(string) $row->details,
			'',
			/* translators: %s: name and e-mail address of the reporter. */
			sprintf( __( 'Reporter: %s', 'arn-smart-site-utilities-for-elementor' ), $reporter ),
			'',
			__( 'Review the report and decide:', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Listings_Reports_Admin::page_url( $post->post_type, array( 'report' => (int) $row->id ) ),
		);
		ARNSMESU_Listings_Mail::send(
			self::site_address(),
			/* translators: %s: listing title. */
			sprintf( __( 'New report about "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_new',
			array(
				'reply_to'   => (string) $row->reporter_email,
				'reply_name' => (string) $row->reporter_name,
			)
		);
	}

	/**
	 * The outcome to a reporter (DSA Art. 16(5)): never the facts written for the owner.
	 *
	 * @param object|null $row Decided report.
	 * @return void
	 */
	private static function mail_outcome( $row ) {
		if ( ! $row || ! is_email( (string) $row->reporter_email ) ) {
			return;
		}
		$post  = get_post( (int) $row->post_id );
		$title = $post ? self::plain( $post->post_title ) : '#' . (int) $row->post_id;
		$lines = array(
			self::greeting( $row->reporter_name ),
			'',
			/* translators: 1: listing title, 2: report number. */
			sprintf( __( 'Thank you for your report about the listing "%1$s" (reference #%2$d). We reviewed it.', 'arn-smart-site-utilities-for-elementor' ), $title, (int) $row->id ),
			'',
		);
		if ( 'removed' === $row->decision ) {
			$lines[] = __( 'Decision: we removed the listing.', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$lines[] = __( 'Decision: we did not remove the listing.', 'arn-smart-site-utilities-for-elementor' );
			if ( '' !== (string) $row->decision_text ) {
				$lines[] = __( 'Our note:', 'arn-smart-site-utilities-for-elementor' );
				$lines[] = (string) $row->decision_text;
			}
			if ( 'unfounded' === $row->decision && self::abuse_limit() > 0 ) {
				$lines[] = '';
				$lines[] = __( 'We found your report manifestly unfounded. If you send manifestly unfounded reports often, we stop processing your reports for a time.', 'arn-smart-site-utilities-for-elementor' );
			}
		}
		$lines[] = __( 'The decision was taken by a person, not by automated means.', 'arn-smart-site-utilities-for-elementor' );
		$lines[] = '';
		$complaint = self::can_complain( $row ) ? self::complaint_url( $row ) : '';
		if ( '' !== $complaint ) {
			/* translators: %s: last day of the complaint period. */
			$lines[] = sprintf( __( 'If you disagree with this decision, you can complain until %s with the form on this page. A person will review your complaint and tell you the outcome:', 'arn-smart-site-utilities-for-elementor' ), self::date( self::complaint_until( $row ) ) );
			$lines[] = $complaint;
			$lines[] = __( 'You can also turn to a certified out-of-court dispute settlement body or to the courts.', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$lines[] = __( 'If you disagree with this decision, reply to this e-mail: a person will review your complaint. You can also turn to a certified out-of-court dispute settlement body or to the courts.', 'arn-smart-site-utilities-for-elementor' );
		}

		ARNSMESU_Listings_Mail::send(
			(string) $row->reporter_email,
			/* translators: %s: listing title. */
			sprintf( __( 'Decision on your report about "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_outcome',
			array( 'reply_to' => self::site_address() )
		);
	}

	/**
	 * The statement of reasons to the owner (DSA Art. 17): the decision, the ground and the
	 * reference, the facts and circumstances, that no automated means were used, and how to
	 * appeal and until when. Never who reported the listing.
	 *
	 * @param object|null $row  Report that carries the removal.
	 * @param WP_Post     $post Listing.
	 * @return void
	 */
	private static function mail_statement( $row, WP_Post $post ) {
		$to = ARNSMESU_Listings_Mail::owner_email( $post->ID );
		if ( '' === $to || ! $row ) {
			return;
		}
		$title = self::plain( $post->post_title );
		$lines = array(
			__( 'Hello,', 'arn-smart-site-utilities-for-elementor' ),
			'',
			/* translators: 1: listing title, 2: site name. */
			sprintf( __( 'We removed your listing "%1$s" from %2$s. This e-mail is the statement of reasons for this decision.', 'arn-smart-site-utilities-for-elementor' ), $title, self::site_name() ),
			'',
			/* translators: %s: date of the decision. */
			sprintf( __( 'Decision: the listing was removed on %s and is no longer shown to visitors.', 'arn-smart-site-utilities-for-elementor' ), self::date( self::time_of( $row->decided_at ) ) ),
			/* translators: %s: ground of the decision. */
			sprintf( __( 'Ground: %s', 'arn-smart-site-utilities-for-elementor' ), self::ground_label( $row->ground ) ),
		);
		if ( '' !== (string) $row->ground_ref ) {
			$lines[] = 'illegal' === $row->ground
				/* translators: %s: the law relied on. */
				? sprintf( __( 'Legal ground relied on: %s', 'arn-smart-site-utilities-for-elementor' ), $row->ground_ref )
				/* translators: %s: the section of the terms relied on. */
				: sprintf( __( 'Section of the terms relied on: %s', 'arn-smart-site-utilities-for-elementor' ), $row->ground_ref );
		}
		$lines = array_merge(
			$lines,
			array(
				'',
				__( 'Facts and circumstances:', 'arn-smart-site-utilities-for-elementor' ),
				(string) $row->decision_text,
				'',
				__( 'Automated means: none. The listing was reviewed after a report, and the decision was taken by a person, not by automated means.', 'arn-smart-site-utilities-for-elementor' ),
				'',
				__( 'Your options:', 'arn-smart-site-utilities-for-elementor' ),
			),
			self::appeal_lines( $row, $post ),
			array(
				'- ' . __( 'You can also turn to a certified out-of-court dispute settlement body or to the courts.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		ARNSMESU_Listings_Mail::send(
			$to,
			/* translators: %s: listing title. */
			sprintf( __( 'Your listing "%s" was removed', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_removed',
			array( 'reply_to' => self::site_address() )
		);
	}

	/**
	 * How the owner appeals: on the owner dashboard page (a visitor's listing: after asking
	 * for a new manage link there, as the old key cannot be recovered), else by replying to the
	 * mail (it answers to the site address).
	 *
	 * @param object  $row  Report that carries the removal.
	 * @param WP_Post $post Listing.
	 * @return string[]
	 */
	private static function appeal_lines( $row, WP_Post $post ) {
		$until = self::date( self::appeal_until( $row ) );
		$url   = self::dashboard_url();
		if ( '' === $url ) {
			/* translators: %s: last day of the appeal period. */
			return array( '- ' . sprintf( __( 'Appeal: reply to this e-mail until %s and explain why the listing should be restored. A person will review your appeal.', 'arn-smart-site-utilities-for-elementor' ), $until ) );
		}
		if ( self::is_guest_listing( $post->ID ) ) {
			return array(
				/* translators: %s: last day of the appeal period. */
				'- ' . sprintf( __( 'Appeal: until %s. Ask for a new manage link of your listing on the page below, open the listing with it and choose "Appeal". You can also reply to this e-mail. A person will review your appeal.', 'arn-smart-site-utilities-for-elementor' ), $until ),
				'  ' . $url,
			);
		}
		return array(
			/* translators: %s: last day of the appeal period. */
			'- ' . sprintf( __( 'Appeal: until %s. Open your listings on the page below, choose the removed listing and "Appeal". You can also reply to this e-mail. A person will review your appeal.', 'arn-smart-site-utilities-for-elementor' ), $until ),
			'  ' . $url,
		);
	}

	/**
	 * A new appeal to the site.
	 *
	 * @param object       $row  Report that carries the removal.
	 * @param WP_Post|null $post Listing.
	 * @return void
	 */
	private static function mail_site_appeal( $row, $post ) {
		$title = $post ? self::plain( $post->post_title ) : '#' . (int) $row->post_id;
		$lines = array(
			/* translators: %s: listing title. */
			sprintf( __( 'The owner of the removed listing "%s" appealed the removal.', 'arn-smart-site-utilities-for-elementor' ), $title ),
			'',
			__( 'Appeal:', 'arn-smart-site-utilities-for-elementor' ),
			(string) $row->appeal_text,
			'',
			__( 'A person must decide the appeal (not automated means):', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Listings_Reports_Admin::page_url( $post ? $post->post_type : '', array( 'report' => (int) $row->id ) ),
		);
		ARNSMESU_Listings_Mail::send(
			self::site_address(),
			/* translators: %s: listing title. */
			sprintf( __( 'Appeal against the removal of "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_appeal'
		);
	}

	/**
	 * Confirmation of an appeal to the owner.
	 *
	 * @param object       $row  Report that carries the removal.
	 * @param WP_Post|null $post Listing.
	 * @return void
	 */
	private static function mail_appeal_receipt( $row, $post ) {
		$to = $post ? ARNSMESU_Listings_Mail::owner_email( $post->ID ) : '';
		if ( '' === $to ) {
			return;
		}
		$title = self::plain( $post->post_title );
		$lines = array(
			__( 'Hello,', 'arn-smart-site-utilities-for-elementor' ),
			'',
			/* translators: 1: listing title, 2: date. */
			sprintf( __( 'We received your appeal against the removal of your listing "%1$s" on %2$s.', 'arn-smart-site-utilities-for-elementor' ), $title, self::date( self::time_of( $row->appeal_at ) ) ),
			__( 'A person will review it and tell you the decision by e-mail.', 'arn-smart-site-utilities-for-elementor' ),
		);
		ARNSMESU_Listings_Mail::send(
			$to,
			/* translators: %s: listing title. */
			sprintf( __( 'We received your appeal about "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_appeal_receipt',
			array( 'reply_to' => self::site_address() )
		);
	}

	/**
	 * The decision on an appeal to the owner.
	 *
	 * @param object       $row  Report that carries the removal.
	 * @param WP_Post|null $post Listing.
	 * @return void
	 */
	private static function mail_appeal_decision( $row, $post ) {
		$to = $post ? ARNSMESU_Listings_Mail::owner_email( $post->ID ) : '';
		if ( '' === $to ) {
			return;
		}
		$title = self::plain( $post->post_title );
		$lines = array(
			__( 'Hello,', 'arn-smart-site-utilities-for-elementor' ),
			'',
		);
		if ( 'reversed' === $row->appeal_status ) {
			/* translators: %s: listing title. */
			$lines[] = sprintf( __( 'We reviewed your appeal and reversed our decision: your listing "%s" is shown again.', 'arn-smart-site-utilities-for-elementor' ), $title );
			$lines[] = (string) get_permalink( $post );
		} else {
			/* translators: %s: listing title. */
			$lines[] = sprintf( __( 'We reviewed your appeal and kept our decision: your listing "%s" stays removed.', 'arn-smart-site-utilities-for-elementor' ), $title );
		}
		if ( '' !== (string) $row->appeal_note ) {
			$lines[] = '';
			$lines[] = __( 'Our note:', 'arn-smart-site-utilities-for-elementor' );
			$lines[] = (string) $row->appeal_note;
		}
		$lines[] = '';
		$lines[] = __( 'The decision on your appeal was taken by a person, not by automated means.', 'arn-smart-site-utilities-for-elementor' );
		if ( 'upheld' === $row->appeal_status ) {
			$lines[] = __( 'You can turn to a certified out-of-court dispute settlement body or to the courts.', 'arn-smart-site-utilities-for-elementor' );
		}
		ARNSMESU_Listings_Mail::send(
			$to,
			/* translators: %s: listing title. */
			sprintf( __( 'Decision on your appeal about "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_appeal_decided',
			array( 'reply_to' => self::site_address() )
		);
	}

	/**
	 * A new complaint of a reporter to the site.
	 *
	 * @param object       $row  Report with the complaint.
	 * @param WP_Post|null $post Listing.
	 * @return void
	 */
	private static function mail_site_complaint( $row, $post ) {
		$title = $post ? self::plain( $post->post_title ) : '#' . (int) $row->post_id;
		$lines = array(
			/* translators: 1: report number, 2: listing title. */
			sprintf( __( 'The reporter of report #%1$d about the listing "%2$s" complains about the decision on it.', 'arn-smart-site-utilities-for-elementor' ), (int) $row->id, $title ),
			/* translators: %s: the decision complained about. */
			sprintf( __( 'Decision: %s', 'arn-smart-site-utilities-for-elementor' ), self::decision_label( $row->complaint_decision ) ),
			'',
			__( 'Complaint:', 'arn-smart-site-utilities-for-elementor' ),
			(string) $row->complaint_text,
			'',
			__( 'A person must decide the complaint (not automated means):', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Listings_Reports_Admin::page_url( $post ? $post->post_type : '', array( 'report' => (int) $row->id ) ),
		);
		ARNSMESU_Listings_Mail::send(
			self::site_address(),
			/* translators: %s: listing title. */
			sprintf( __( 'Complaint about the decision on a report about "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_complaint',
			array(
				'reply_to'   => (string) $row->reporter_email,
				'reply_name' => (string) $row->reporter_name,
			)
		);
	}

	/**
	 * Confirmation of a complaint to the reporter.
	 *
	 * @param object       $row  Report with the complaint.
	 * @param WP_Post|null $post Listing.
	 * @return void
	 */
	private static function mail_complaint_receipt( $row, $post ) {
		if ( ! is_email( (string) $row->reporter_email ) ) {
			return;
		}
		$title = $post ? self::plain( $post->post_title ) : '#' . (int) $row->post_id;
		$lines = array(
			self::greeting( $row->reporter_name ),
			'',
			/* translators: 1: listing title, 2: report number, 3: date. */
			sprintf( __( 'We received your complaint about our decision on your report about the listing "%1$s" (reference #%2$d) on %3$s.', 'arn-smart-site-utilities-for-elementor' ), $title, (int) $row->id, self::date( self::time_of( $row->complaint_at ) ) ),
			__( 'A person will review it and tell you the decision by e-mail.', 'arn-smart-site-utilities-for-elementor' ),
		);
		ARNSMESU_Listings_Mail::send(
			(string) $row->reporter_email,
			/* translators: %s: listing title. */
			sprintf( __( 'We received your complaint about "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_complaint_receipt',
			array( 'reply_to' => self::site_address() )
		);
	}

	/**
	 * The decision on a complaint to the reporter.
	 *
	 * @param object|null $row Report with the decided complaint.
	 * @return void
	 */
	private static function mail_complaint_decision( $row ) {
		if ( ! $row || ! is_email( (string) $row->reporter_email ) ) {
			return;
		}
		$title = self::listing_name( (int) $row->post_id );
		$lines = array(
			self::greeting( $row->reporter_name ),
			'',
		);
		if ( 'changed' === $row->complaint_status ) {
			/* translators: 1: listing title, 2: report number. */
			$lines[] = sprintf( __( 'We reviewed your complaint about our decision on your report about the listing "%1$s" (reference #%2$d) and changed our decision: your report will be decided again, and we will tell you the new decision by e-mail.', 'arn-smart-site-utilities-for-elementor' ), $title, (int) $row->id );
		} else {
			/* translators: 1: listing title, 2: report number. */
			$lines[] = sprintf( __( 'We reviewed your complaint about our decision on your report about the listing "%1$s" (reference #%2$d) and kept our decision: we did not remove the listing.', 'arn-smart-site-utilities-for-elementor' ), $title, (int) $row->id );
		}
		if ( '' !== (string) $row->complaint_note ) {
			$lines[] = '';
			$lines[] = __( 'Our note:', 'arn-smart-site-utilities-for-elementor' );
			$lines[] = (string) $row->complaint_note;
		}
		$lines[] = '';
		$lines[] = __( 'The decision on your complaint was taken by a person, not by automated means.', 'arn-smart-site-utilities-for-elementor' );
		if ( 'upheld' === $row->complaint_status ) {
			$lines[] = __( 'You can turn to a certified out-of-court dispute settlement body or to the courts.', 'arn-smart-site-utilities-for-elementor' );
		}
		ARNSMESU_Listings_Mail::send(
			(string) $row->reporter_email,
			/* translators: %s: listing title. */
			sprintf( __( 'Decision on your complaint about "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'report_complaint_decided',
			array( 'reply_to' => self::site_address() )
		);
	}

	/**
	 * Warning one strike before a suspension.
	 *
	 * @param string $to    Owner's e-mail address (a member's, or the one a listing was sent with).
	 * @param int    $count Strikes within the window.
	 * @param int    $limit Strikes that suspend.
	 * @return void
	 */
	private static function mail_warning( $to, $count, $limit ) {
		if ( ! is_email( (string) $to ) ) {
			return;
		}
		$config = self::config();
		$lines  = array(
			__( 'Hello,', 'arn-smart-site-utilities-for-elementor' ),
			'',
			/* translators: 1: removals, 2: removals that suspend posting, 3: days of the window. */
			sprintf( __( '%1$d of your listings were removed within the last %3$d days. When %2$d are removed within that time, you cannot post listings for a while.', 'arn-smart-site-utilities-for-elementor' ), (int) $count, (int) $limit, self::strike_days() ),
			/* translators: %d: days of the suspension. */
			sprintf( __( 'One more removal suspends posting for %d days. Please check that your listings follow the law and the terms of the site.', 'arn-smart-site-utilities-for-elementor' ), (int) $config['suspend_days'] ),
		);
		ARNSMESU_Listings_Mail::send(
			(string) $to,
			__( 'Warning about your listings', 'arn-smart-site-utilities-for-elementor' ),
			implode( "\n", $lines ),
			'report_warning',
			array( 'reply_to' => self::site_address() )
		);
	}

	/**
	 * The suspension of posting to the owner.
	 *
	 * @param string $to    Owner's e-mail address (a member's, or the one a listing was sent with).
	 * @param int    $until End of the suspension.
	 * @param int    $count Strikes within the window.
	 * @return void
	 */
	private static function mail_suspended( $to, $until, $count ) {
		if ( ! is_email( (string) $to ) ) {
			return;
		}
		$lines = array(
			__( 'Hello,', 'arn-smart-site-utilities-for-elementor' ),
			'',
			/* translators: 1: removals, 2: days of the window, 3: date. */
			sprintf( __( 'Because %1$d of your listings were removed within %2$d days, you cannot post new listings until %3$s.', 'arn-smart-site-utilities-for-elementor' ), (int) $count, self::strike_days(), self::date( (int) $until ) ),
			__( 'This decision was taken because of removals decided by a person. If a removal is reversed on appeal, it no longer counts. If you think this suspension is wrong, reply to this e-mail.', 'arn-smart-site-utilities-for-elementor' ),
		);
		ARNSMESU_Listings_Mail::send(
			(string) $to,
			__( 'Posting of listings suspended', 'arn-smart-site-utilities-for-elementor' ),
			implode( "\n", $lines ),
			'report_suspended',
			array( 'reply_to' => self::site_address() )
		);
	}

	/* Personal data ------------------------------------------------------------------------- */

	/**
	 * Reports an e-mail address sent (with their complaints), the decisions about the listings
	 * of the member or the visitor owner with that address (without who reported them), and
	 * the removals counted against the address of listings sent without an account.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page, from 1.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$email = sanitize_email( (string) $email );
		$page  = max( 1, (int) $page );
		$guest = is_email( $email ) && 1 === $page ? self::export_guest_strikes( $email ) : array();
		if ( ! is_email( $email ) || ! self::table_exists() || ! self::ensure_table() ) {
			return array(
				'data' => $guest,
				'done' => true,
			);
		}
		$user  = get_user_by( 'email', $email );
		$where = self::person_where( $email, $user ? (int) $user->ID : 0 );
		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the condition is built from placeholders.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where[0]} ORDER BY id ASC LIMIT %d OFFSET %d", array_merge( $where[1], array( self::PAGE_SIZE, ( $page - 1 ) * self::PAGE_SIZE ) ) ) );
		$items = $guest;
		foreach ( $rows as $row ) {
			$mine = ( '' !== (string) $row->reporter_email && 0 === strcasecmp( (string) $row->reporter_email, $email ) ) || ( $user && (int) $row->reporter_id === (int) $user->ID );
			if ( $mine ) {
				$items[] = self::export_sent( $row );
			}
			if ( ! $mine || self::owned_by( $row, $email, $user ) ) {
				$items[] = self::export_decision( $row );
			}
		}
		return array(
			'data' => $items,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Export item of the removals counted against the address of listings sent without an
	 * account and of its suspension.
	 *
	 * @param string $email E-mail address.
	 * @return array[] One item, or none when the address has no entry.
	 */
	private static function export_guest_strikes( $email ) {
		$strikes = self::guest_strikes( $email );
		$until   = self::guest_suspended_until( $email );
		if ( array() === $strikes && $until <= time() ) {
			return array();
		}
		$dates = array();
		foreach ( $strikes as $time ) {
			$dates[] = self::date( $time );
		}
		$data = array(
			array(
				'name'  => __( 'Removals of listings sent with this address', 'arn-smart-site-utilities-for-elementor' ),
				'value' => array() !== $dates ? implode( ', ', $dates ) : __( 'None', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		if ( $until > time() ) {
			$data[] = array(
				'name'  => __( 'Listings cannot be sent with this address until', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::date( $until ),
			);
		}
		return array(
			array(
				'group_id'          => 'arnsmesu-listing-guest-strikes',
				'group_label'       => __( 'Removals counted against your e-mail address', 'arn-smart-site-utilities-for-elementor' ),
				'group_description' => __( 'Listings sent without an account that were removed, which can suspend sending listings with the address for a time.', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'           => 'arnsmesu-listing-guest-strikes',
				'data'              => $data,
			),
		);
	}

	/**
	 * The condition that finds the reports of a person: sent by the address or the user, or
	 * about listings the user owns or the address owns as a visitor.
	 *
	 * @param string $email   E-mail address.
	 * @param int    $user_id User ID (0 for none).
	 * @return array array( SQL, arguments ).
	 */
	private static function person_where( $email, $user_id ) {
		global $wpdb;
		$parts = array( 'reporter_email = %s' );
		$args  = array( $email );
		if ( $user_id > 0 ) {
			$parts[] = 'reporter_id = %d';
			$parts[] = 'owner_id = %d';
			$args[]  = $user_id;
			$args[]  = $user_id;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Personal data tools only.
		$guest = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", ARNSMESU_Listings::META_GUEST_EMAIL, $email ) ) );
		if ( array() !== $guest ) {
			$parts[] = 'post_id IN (' . implode( ',', array_fill( 0, count( $guest ), '%d' ) ) . ')';
			$args    = array_merge( $args, $guest );
		}
		return array( '( ' . implode( ' OR ', $parts ) . ' )', $args );
	}

	/**
	 * Whether a report is about a listing of the person (member owner or visitor address).
	 *
	 * @param object       $row   Report.
	 * @param string       $email E-mail address.
	 * @param WP_User|bool $user  Member with the address.
	 * @return bool
	 */
	private static function owned_by( $row, $email, $user ) {
		if ( $user && (int) $row->owner_id === (int) $user->ID ) {
			return true;
		}
		return 0 === strcasecmp( (string) get_post_meta( (int) $row->post_id, ARNSMESU_Listings::META_GUEST_EMAIL, true ), $email );
	}

	/**
	 * Export item of a report the person sent.
	 *
	 * @param object $row Report.
	 * @return array
	 */
	private static function export_sent( $row ) {
		$data = array(
			array(
				'name'  => __( 'Listing', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::listing_name( (int) $row->post_id ),
			),
			array(
				'name'  => __( 'Sent on', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::date( self::time_of( $row->created_at ) ),
			),
			array(
				'name'  => __( 'Reason', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::reason_label( $row->reason ),
			),
			array(
				'name'  => __( 'Explanation', 'arn-smart-site-utilities-for-elementor' ),
				'value' => (string) $row->details,
			),
			array(
				'name'  => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
				'value' => (string) $row->reporter_name,
			),
			array(
				'name'  => __( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ),
				'value' => (string) $row->reporter_email,
			),
			array(
				'name'  => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::status_label( $row ),
			),
		);
		if ( '' !== (string) $row->complaint_status ) {
			$data[] = array(
				'name'  => __( 'Complaint about the decision', 'arn-smart-site-utilities-for-elementor' ),
				'value' => (string) $row->complaint_text,
			);
			$data[] = array(
				'name'  => __( 'Complaint sent on', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::date( self::time_of( $row->complaint_at ) ),
			);
			if ( '' !== (string) $row->complaint_note ) {
				$data[] = array(
					'name'  => __( 'Note on the complaint', 'arn-smart-site-utilities-for-elementor' ),
					'value' => (string) $row->complaint_note,
				);
			}
		}
		return array(
			'group_id'          => 'arnsmesu-listing-reports-sent',
			'group_label'       => __( 'Reports you sent about listings', 'arn-smart-site-utilities-for-elementor' ),
			'group_description' => __( 'Reports of listings sent with your e-mail address or account, and their outcome.', 'arn-smart-site-utilities-for-elementor' ),
			'item_id'           => 'arnsmesu-listing-report-' . (int) $row->id,
			'data'              => $data,
		);
	}

	/**
	 * Export item of a report about the person's listing: the decision and the appeal, not
	 * who reported it.
	 *
	 * @param object $row Report.
	 * @return array
	 */
	private static function export_decision( $row ) {
		$data = array(
			array(
				'name'  => __( 'Listing', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::listing_name( (int) $row->post_id ),
			),
			array(
				'name'  => __( 'Reported on', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::date( self::time_of( $row->created_at ) ),
			),
			array(
				'name'  => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::status_label( $row ),
			),
		);
		if ( 'removed' === $row->decision ) {
			$data[] = array(
				'name'  => __( 'Ground', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::ground_label( $row->ground ) . ( '' !== (string) $row->ground_ref ? ' (' . $row->ground_ref . ')' : '' ),
			);
			$data[] = array(
				'name'  => __( 'Facts and circumstances', 'arn-smart-site-utilities-for-elementor' ),
				'value' => (string) $row->decision_text,
			);
			$data[] = array(
				'name'  => __( 'Decided on', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::date( self::time_of( $row->decided_at ) ),
			);
		}
		if ( '' !== (string) $row->appeal_status ) {
			$data[] = array(
				'name'  => __( 'Appeal', 'arn-smart-site-utilities-for-elementor' ),
				'value' => (string) $row->appeal_text,
			);
			$data[] = array(
				'name'  => __( 'Appeal sent on', 'arn-smart-site-utilities-for-elementor' ),
				'value' => self::date( self::time_of( $row->appeal_at ) ),
			);
			if ( '' !== (string) $row->appeal_note ) {
				$data[] = array(
					'name'  => __( 'Note on the appeal', 'arn-smart-site-utilities-for-elementor' ),
					'value' => (string) $row->appeal_note,
				);
			}
		}
		return array(
			'group_id'          => 'arnsmesu-listing-reports-decisions',
			'group_label'       => __( 'Reports and decisions about your listings', 'arn-smart-site-utilities-for-elementor' ),
			'group_description' => __( 'Decisions about your listings after reports, and your appeals. Who reported a listing is not included.', 'arn-smart-site-utilities-for-elementor' ),
			'item_id'           => 'arnsmesu-listing-decision-' . (int) $row->id,
			'data'              => $data,
		);
	}

	/**
	 * Takes the name, the e-mail address, the user and the network address hash of the
	 * reporter off the reports an address sent; the reports, their complaints and decisions
	 * are kept (the complaint link ends with the address). The decisions about the person's own
	 * listings are kept too. The strikes of listings sent without an account stay on their list
	 * (a keyed hash, never the address), as a member's strikes stay: an erasure request must not
	 * reset a repeat infringer (DSA Art. 23); the answer says so.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (one pass does it all).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$email  = sanitize_email( (string) $email );
		$result = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		$guest = is_email( $email ) ? self::guest_entry( $email ) : null;
		if ( null !== $guest && ( array() !== $guest['strikes'] || $guest['until'] > time() ) ) {
			$result['items_retained'] = true;
			$result['messages'][]     = __( 'The removals of listings sent with this e-mail address without an account were kept, as a keyed hash without the address: the site needs them against repeat infringements (EU Digital Services Act).', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( ! is_email( $email ) || ! self::table_exists() || ! self::ensure_table() ) {
			return $result;
		}
		$table   = self::table();
		$user    = get_user_by( 'email', $email );
		$user_id = $user ? (int) $user->ID : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		$anonymised = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET reporter_name = '', reporter_email = '', reporter_id = 0, ip_hash = '' WHERE reporter_email = %s OR ( reporter_id > 0 AND reporter_id = %d )", $email, $user_id ) );
		if ( $anonymised > 0 ) {
			$result['items_removed']  = true;
			$result['items_retained'] = true;
			$result['messages'][]     = __( 'Reports of listings sent by this person were kept without their name, e-mail address and network address: the site keeps its decisions on reports (EU Digital Services Act).', 'arn-smart-site-utilities-for-elementor' );
		}

		$where = self::person_where( $email, $user_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the condition is built from placeholders.
		$owned = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where[0]}", $where[1] ) );
		if ( $owned > 0 ) {
			$result['items_retained'] = true;
			$result['messages'][]     = __( 'Decisions about the listings of this person and their appeals were kept: the site needs them for its legal duties on reports and repeat infringements.', 'arn-smart-site-utilities-for-elementor' );
		}
		$result['messages'] = array_values( array_unique( $result['messages'] ) );
		return $result;
	}

	/* Small helpers ------------------------------------------------------------------------ */

	/**
	 * The status of a report as text.
	 *
	 * @param object $row Report.
	 * @return string
	 */
	public static function status_label( $row ) {
		$label   = self::decision_label( $row->decision );
		$appeals = array(
			'open'     => __( 'appeal waiting for a decision', 'arn-smart-site-utilities-for-elementor' ),
			'upheld'   => __( 'appeal: removal upheld', 'arn-smart-site-utilities-for-elementor' ),
			'reversed' => __( 'appeal: removal reversed', 'arn-smart-site-utilities-for-elementor' ),
		);
		if ( isset( $appeals[ (string) $row->appeal_status ] ) ) {
			$label .= '; ' . $appeals[ (string) $row->appeal_status ];
		}
		$complaints = array(
			'open'    => __( 'complaint of the reporter waiting for a decision', 'arn-smart-site-utilities-for-elementor' ),
			'upheld'  => __( 'complaint of the reporter: decision upheld', 'arn-smart-site-utilities-for-elementor' ),
			'changed' => __( 'complaint of the reporter: decision changed', 'arn-smart-site-utilities-for-elementor' ),
		);
		if ( isset( $complaints[ (string) $row->complaint_status ] ) ) {
			$label .= '; ' . $complaints[ (string) $row->complaint_status ];
		}
		return $label;
	}

	/**
	 * A decision on a report as text.
	 *
	 * @param string $decision removed, unfounded, dismissed or '' (open).
	 * @return string
	 */
	public static function decision_label( $decision ) {
		switch ( (string) $decision ) {
			case 'removed':
				return __( 'Listing removed', 'arn-smart-site-utilities-for-elementor' );
			case 'unfounded':
				return __( 'Dismissed as manifestly unfounded', 'arn-smart-site-utilities-for-elementor' );
			case 'dismissed':
				return __( 'Dismissed', 'arn-smart-site-utilities-for-elementor' );
		}
		return __( 'Open', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * A listing's title, or its number when it is gone.
	 *
	 * @param int $post_id Listing ID.
	 * @return string
	 */
	private static function listing_name( $post_id ) {
		$post = get_post( (int) $post_id );
		return $post ? self::plain( $post->post_title ) : '#' . (int) $post_id;
	}

	/**
	 * The user a removal counts against: the author, none for a listing sent by a visitor
	 * without an account (its author is the site's guest owner).
	 *
	 * @param WP_Post $post Listing.
	 * @return int
	 */
	private static function owner_user( WP_Post $post ) {
		return self::is_guest_listing( $post->ID ) ? 0 : (int) $post->post_author;
	}

	/**
	 * Whether a listing was sent by a visitor without an account (it keeps the address).
	 *
	 * @param int $post_id Listing ID.
	 * @return bool
	 */
	private static function is_guest_listing( $post_id ) {
		return (bool) is_email( (string) get_post_meta( (int) $post_id, ARNSMESU_Listings::META_GUEST_EMAIL, true ) );
	}

	/**
	 * A post from a post or a positive ID (never the global post).
	 *
	 * @param mixed $post Post or ID.
	 * @return WP_Post|null
	 */
	private static function post( $post ) {
		if ( $post instanceof WP_Post ) {
			return $post;
		}
		$post = is_numeric( $post ) && (int) $post > 0 ? get_post( (int) $post ) : null;
		return $post instanceof WP_Post ? $post : null;
	}

	/**
	 * A scalar input value as a string.
	 *
	 * @param array  $input Values.
	 * @param string $key   Key.
	 * @return string
	 */
	private static function text( array $input, $key ) {
		return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';
	}

	/**
	 * Characters of a text (multibyte).
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return (int) mb_strlen( (string) $text, 'UTF-8' );
	}

	/**
	 * A stored UTC time as a timestamp.
	 *
	 * @param string|null $datetime Y-m-d H:i:s (UTC).
	 * @return int 0 when empty.
	 */
	private static function time_of( $datetime ) {
		$time = null !== $datetime && '' !== (string) $datetime ? strtotime( $datetime . ' UTC' ) : false;
		return false === $time ? 0 : (int) $time;
	}

	/**
	 * A date in the site's format and time zone.
	 *
	 * @param int $time Timestamp.
	 * @return string
	 */
	private static function date( $time ) {
		return (string) wp_date( (string) get_option( 'date_format' ), (int) $time );
	}

	/**
	 * "Hello <name>," or "Hello,".
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function greeting( $name ) {
		/* translators: %s: name of the person. */
		return '' !== (string) $name ? sprintf( __( 'Hello %s,', 'arn-smart-site-utilities-for-elementor' ), $name ) : __( 'Hello,', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Text for a plain-text mail.
	 *
	 * @param string $text Text that may hold entities.
	 * @return string
	 */
	private static function plain( $text ) {
		return wp_specialchars_decode( (string) $text, ENT_QUOTES );
	}

	/**
	 * The site name as plain text.
	 *
	 * @return string
	 */
	private static function site_name() {
		return self::plain( (string) get_bloginfo( 'name' ) );
	}
}
