<?php
/**
 * Listings (VDX-F-072 b, package LF4): careers mode — applying for a job, the private
 * résumé files, the statuses of an application and the personal data tools.
 *
 * - Apply: the form on a single open job (arnsmesu/listings/details_after, after the job's
 *   details) and the shortcode [arnsmesu_job_apply id=""]: name, e-mail address, phone,
 *   cover letter, résumé (PDF, DOC, DOCX, ODT or RTF up to the "jobs.file_mb" setting) and
 *   consent. A job whose profile names an external application address or e-mail (roles
 *   apply_url, apply_method) links to it instead. The form posts (multipart) to
 *   admin-post.php?action=arnsmesu_job_apply: member nonce, signed form token with a minimum
 *   time, honeypot, five applications an hour per network address (hashed), one application
 *   per job and e-mail address a day, and the file checks (extension list,
 *   wp_check_filetype_and_ext(), the real type from fileinfo). The candidate gets a
 *   confirmation, the site (and the job's author while "jobs.resume_access" is "employer")
 *   a notice without the file.
 * - Storage: the table {prefix}arnsmesu_job_applications (made on an admin request;
 *   option DB_OPTION holds its version; visitor requests never make it). Résumés are kept
 *   in uploads/arnsmesu-private/applications/<yyyy>/<32 random hex>.<ext>; the folders get
 *   index.php, .htaccess (deny) and web.config (deny). On nginx the folder needs a deny rule
 *   of the server; the names cannot be guessed either way. A résumé is served only through
 *   admin-post.php?action=arnsmesu_application_file with a nonce and the access check of
 *   can_open_file() (administrators and editors of the job type; the job's author with
 *   "jobs.resume_access" = "employer"; the signed-in candidate who sent it), as an
 *   attachment with nosniff and no caching. Never a public address.
 * - Statuses: new → reviewed → interview → rejected / hired, changed on the
 *   "Applications" screen (ARNSMESU_Listings_Applications_Admin); the candidate is told
 *   while "jobs.notify_candidate" is on. Free keeps no retention period: applications stay
 *   until the site team or an erasure request deletes them; deleting a job for good
 *   deletes its applications and their files.
 * - Personal data: exporter and eraser by e-mail address (the eraser deletes the files); the
 *   privacy policy text is part of the module's one "Listings" entry (ARNSMESU_Listings_Privacy).
 *
 * This part starts on every request (parts.php "always") for the personal data tools, the
 * shortcode (empty while the module is off) and the clean-up of deleted jobs; the form and
 * the handlers start while the module runs (arnsmesu/listings/boot).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Applications {

	/** Table of the applications, without the prefix. */
	const TABLE = 'arnsmesu_job_applications';

	/** Option with the version of the table. */
	const DB_OPTION = 'arnsmesu_job_applications_db';

	/** Version of the table (schema()). */
	const DB_VERSION = '1';

	/** admin-post.php action of an application. */
	const APPLY_ACTION = 'arnsmesu_job_apply';

	/** admin-post.php action that serves a résumé. */
	const FILE_ACTION = 'arnsmesu_application_file';

	/** Shortcode of the application form. */
	const SHORTCODE = 'arnsmesu_job_apply';

	/** Request parameter of a notice after a redirect (a fixed code, never user text). */
	const NOTICE_PARAM = 'arnsmesu_apply_notice';

	/** Request parameter of the job the notice is about. */
	const JOB_PARAM = 'arnsmesu_apply_job';

	/** Statuses of an application, in their order. */
	const STATUSES = array( 'new', 'reviewed', 'interview', 'rejected', 'hired' );

	/** Folder of private files in the uploads folder. */
	const PRIVATE_DIR = 'arnsmesu-private';

	/** Folder of the résumés in the private folder. */
	const FILES_DIR = 'applications';

	/** Résumé extensions and their types (wp_check_filetype_and_ext()). */
	const MIMES = array(
		'pdf'  => 'application/pdf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'odt'  => 'application/vnd.oasis.opendocument.text',
		'rtf'  => 'application/rtf',
	);

	/** Real types fileinfo may give for each extension. */
	const REAL_MIMES = array(
		'pdf'  => array( 'application/pdf' ),
		'doc'  => array( 'application/msword', 'application/vnd.ms-office', 'application/x-ole-storage' ),
		'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream' ),
		'odt'  => array( 'application/vnd.oasis.opendocument.text', 'application/zip', 'application/octet-stream' ),
		'rtf'  => array( 'text/rtf', 'application/rtf', 'text/plain' ),
	);

	/** Most characters of a name or an e-mail address. */
	const MAX_LINE = 190;

	/** Most characters of a phone number. */
	const MAX_PHONE = 40;

	/** Most characters of a cover letter. */
	const MAX_MESSAGE = 5000;

	/** Seconds a form must be open before it is sent. */
	const MIN_SECONDS = 3;

	/** Seconds a form token stays valid. */
	const TOKEN_TTL = 86400;

	/** Applications per network address in an hour. */
	const RATE_HOUR = 5;

	/** Rows per page of the personal data tools. */
	const PAGE_SIZE = 50;

	/** @var array<int,bool> Jobs whose application block this request printed. */
	private static $printed = array();

	/* Start ---------------------------------------------------------------------------- */

	/**
	 * Every request: the personal data part, the shortcode and the clean-up of deleted jobs;
	 * the rest while the module runs.
	 *
	 * @return void
	 */
	public static function boot() {
		ARNSMESU_Listings_Privacy::add( 'applications', __( 'Job applications', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'export' ), array( __CLASS__, 'erase' ) );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'job_deleted' ) );
		add_action( 'arnsmesu/listings/boot', array( __CLASS__, 'start' ) );
	}

	/**
	 * arnsmesu/listings/boot: the form after a job's details, its handler, the résumé
	 * download and the screens.
	 *
	 * @return void
	 */
	public static function start() {
		add_action( 'arnsmesu/listings/details_after', array( __CLASS__, 'details_after' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_scripts' ) );
		add_action( 'admin_post_' . self::APPLY_ACTION, array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_nopriv_' . self::APPLY_ACTION, array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_' . self::FILE_ACTION, array( __CLASS__, 'handle_file' ) );
		add_action( 'admin_post_nopriv_' . self::FILE_ACTION, array( __CLASS__, 'handle_file' ) );
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'ensure_table' ) );
			ARNSMESU_Listings_Applications_Admin::register();
		}
	}

	/**
	 * The statuses and their names.
	 *
	 * @return array<string,string>
	 */
	public static function statuses() {
		return array(
			'new'       => _x( 'New', 'job application status', 'arn-smart-site-utilities-for-elementor' ),
			'reviewed'  => _x( 'Reviewed', 'job application status', 'arn-smart-site-utilities-for-elementor' ),
			'interview' => _x( 'Interview', 'job application status', 'arn-smart-site-utilities-for-elementor' ),
			'rejected'  => _x( 'Rejected', 'job application status', 'arn-smart-site-utilities-for-elementor' ),
			'hired'     => _x( 'Hired', 'job application status', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The name of a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$statuses = self::statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : (string) $status;
	}

	/**
	 * The "jobs" settings of the module.
	 *
	 * @return array
	 */
	private static function config() {
		$settings = ARNSMESU_Listings::settings();
		return $settings['jobs'];
	}

	/**
	 * Whether the authors of jobs may open the résumés and handle the applications of their
	 * own jobs.
	 *
	 * @return bool
	 */
	public static function employer_access() {
		$config = self::config();
		return 'employer' === $config['resume_access'];
	}

	/**
	 * The largest résumé in bytes.
	 *
	 * @return int
	 */
	public static function max_bytes() {
		$config = self::config();
		return max( 1, min( 10, (int) $config['file_mb'] ) ) * MB_IN_BYTES;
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
	 * CREATE TABLE statement for dbDelta(). Times are UTC; expires_at stays empty in this
	 * plugin (no retention period), it is kept for the same columns as ARN Smart Vendix.
	 *
	 * @param string $charset_collate Character set and collation.
	 * @return string
	 */
	public static function schema( $charset_collate ) {
		$table = self::table();
		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			employer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(190) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			phone varchar(40) NOT NULL DEFAULT '',
			message text NOT NULL,
			file varchar(255) NOT NULL DEFAULT '',
			file_name varchar(190) NOT NULL DEFAULT '',
			file_type varchar(100) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'new',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			expires_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY job_id (job_id),
			KEY email (email),
			KEY user_id (user_id),
			KEY expires_at (expires_at)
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
	 * admin_init (and the screens): the table, when it is missing or old.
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
	 * One application.
	 *
	 * @param int $id Application ID.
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
	 * The condition of a list of applications of one job type: the job, the status, the
	 * author of the jobs.
	 *
	 * @param string $post_type   Job type.
	 * @param int    $job_id      Job (0 for all).
	 * @param string $status      Status ('' for all).
	 * @param int    $employer_id Only jobs of this author (0 for all).
	 * @return array array( SQL after WHERE, arguments ).
	 */
	private static function list_where( $post_type, $job_id, $status, $employer_id ) {
		$parts = array( 'p.post_type = %s' );
		$args  = array( (string) $post_type );
		if ( $job_id > 0 ) {
			$parts[] = 'a.job_id = %d';
			$args[]  = (int) $job_id;
		}
		if ( in_array( $status, self::STATUSES, true ) ) {
			$parts[] = 'a.status = %s';
			$args[]  = $status;
		}
		if ( $employer_id > 0 ) {
			$parts[] = 'p.post_author = %d';
			$args[]  = (int) $employer_id;
		}
		return array( implode( ' AND ', $parts ), $args );
	}

	/**
	 * Applications for the admin list, new ones first.
	 *
	 * @param string $post_type   Job type.
	 * @param int    $job_id      Job (0 for all).
	 * @param string $status      Status ('' for all).
	 * @param int    $employer_id Only jobs of this author (0 for all).
	 * @param int    $limit       Rows.
	 * @param int    $offset      Rows to skip.
	 * @return object[]
	 */
	public static function list_rows( $post_type, $job_id, $status, $employer_id, $limit, $offset ) {
		global $wpdb;
		$table = self::table();
		$where = self::list_where( $post_type, (int) $job_id, (string) $status, (int) $employer_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the condition is built from placeholders.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT a.* FROM {$table} a INNER JOIN {$wpdb->posts} p ON p.ID = a.job_id WHERE {$where[0]} ORDER BY ( a.status = 'new' ) DESC, a.created_at DESC, a.id DESC LIMIT %d OFFSET %d", array_merge( $where[1], array( max( 1, (int) $limit ), max( 0, (int) $offset ) ) ) ) );
	}

	/**
	 * Number of applications per status.
	 *
	 * @param string $post_type   Job type.
	 * @param int    $job_id      Job (0 for all).
	 * @param int    $employer_id Only jobs of this author (0 for all).
	 * @return array<string,int> '' (all) and each status.
	 */
	public static function counts( $post_type, $job_id, $employer_id ) {
		global $wpdb;
		$table  = self::table();
		$where  = self::list_where( $post_type, (int) $job_id, '', (int) $employer_id );
		$counts = array_fill_keys( array_merge( array( '' ), self::STATUSES ), 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the condition is built from placeholders.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT a.status, COUNT(*) AS total FROM {$table} a INNER JOIN {$wpdb->posts} p ON p.ID = a.job_id WHERE {$where[0]} GROUP BY a.status", $where[1] ) );
		foreach ( $rows as $row ) {
			if ( isset( $counts[ (string) $row->status ] ) ) {
				$counts[ (string) $row->status ] = (int) $row->total;
			}
			$counts[''] += (int) $row->total;
		}
		return $counts;
	}

	/**
	 * The jobs of a type with applications, for the job filter.
	 *
	 * @param string $post_type   Job type.
	 * @param int    $employer_id Only jobs of this author (0 for all).
	 * @return array<int,string> Job ID => title.
	 */
	public static function jobs_with_applications( $post_type, $employer_id ) {
		global $wpdb;
		$table = self::table();
		$where = self::list_where( $post_type, 0, '', (int) $employer_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the condition is built from placeholders.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT p.ID, p.post_title FROM {$table} a INNER JOIN {$wpdb->posts} p ON p.ID = a.job_id WHERE {$where[0]} ORDER BY p.post_title ASC LIMIT 500", $where[1] ) );
		$jobs = array();
		foreach ( $rows as $row ) {
			$jobs[ (int) $row->ID ] = '' !== (string) $row->post_title ? (string) $row->post_title : '#' . (int) $row->ID;
		}
		return $jobs;
	}

	/* Front end ---------------------------------------------------------------------------- */

	/**
	 * wp_enqueue_scripts: the stylesheets in the head of a single job page (the form is printed
	 * later in the page).
	 *
	 * @return void
	 */
	public static function enqueue_scripts() {
		if ( is_singular() && ARNSMESU_Listings_Jobs::is_job( get_queried_object_id() ) ) {
			ARNSMESU_Listings_Reports::enqueue( false );
		}
	}

	/**
	 * arnsmesu/listings/details_after: the application block after a job's details.
	 *
	 * @param WP_Post|int $post Listing.
	 * @return void
	 */
	public static function details_after( $post ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post || ! ARNSMESU_Listings_Jobs::is_job( $post ) ) {
			return;
		}
		echo self::block( $post ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its output.
	}

	/**
	 * [arnsmesu_job_apply id=""]: the application block of a job (the job being shown when no
	 * id is given); '' while the module is off or for anything but a published job.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		if ( ! ARNSMESU_Listings::enabled() ) {
			return '';
		}
		$atts = is_array( $atts ) ? $atts : array();
		$id   = isset( $atts['id'] ) ? absint( $atts['id'] ) : 0;
		$post = $id > 0 ? get_post( $id ) : get_post();
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || ! ARNSMESU_Listings_Jobs::is_job( $post ) ) {
			return '';
		}
		return self::block( $post );
	}

	/**
	 * The application block of a job, once per request: the form, the external address, or
	 * a note that the job takes no applications.
	 *
	 * @param WP_Post $post Job.
	 * @return string
	 */
	public static function block( WP_Post $post ) {
		if ( isset( self::$printed[ $post->ID ] ) || post_password_required( $post ) ) {
			return '';
		}
		self::$printed[ $post->ID ] = true;
		ARNSMESU_Listings_Frontend::enqueue();
		ARNSMESU_Listings_Reports::enqueue( false );
		return ARNSMESU_Listings_Frontend::template( 'apply', self::form_data( $post ) );
	}

	/**
	 * The external way to apply of a job: an address (role apply_url) or an e-mail address
	 * (role apply_method), when its profile names such fields.
	 *
	 * @param int $post_id Job ID.
	 * @return array{url:string,email:string}
	 */
	public static function external( $post_id ) {
		$url   = (string) ARNSMESU_Listings::field( (int) $post_id, 'apply_url' );
		$email = sanitize_email( (string) ARNSMESU_Listings::field( (int) $post_id, 'apply_method' ) );
		return array(
			'url'   => wp_http_validate_url( $url ) ? $url : '',
			'email' => is_email( $email ) ? $email : '',
		);
	}

	/**
	 * The data of templates/listings/apply.php.
	 *
	 * @param WP_Post $post Job.
	 * @return array
	 */
	private static function form_data( WP_Post $post ) {
		$user     = wp_get_current_user();
		$member   = $user->exists();
		$external = self::external( $post->ID );
		$notice   = self::notice_for( $post->ID );
		if ( ! ARNSMESU_Listings_Jobs::is_open( $post ) ) {
			$mode = 'closed';
		} elseif ( '' !== $external['url'] || '' !== $external['email'] ) {
			$mode = 'external';
		} elseif ( null !== $notice && 'success' === $notice['type'] ) {
			$mode = 'sent';
		} else {
			$mode = 'form';
		}
		$accept = array();
		foreach ( self::MIMES as $ext => $type ) {
			$accept[] = '.' . $ext;
			$accept[] = $type;
		}
		return array(
			'job_id'      => (int) $post->ID,
			'id'          => 'arnsmesu-lst-apply-' . $post->ID,
			'mode'        => $mode,
			'title'       => self::plain( get_the_title( $post ) ),
			'action'      => admin_url( 'admin-post.php' ),
			'nonce'       => $member ? wp_create_nonce( self::APPLY_ACTION ) : '',
			'token'       => self::token( $post->ID ),
			'name'        => $member ? (string) $user->display_name : '',
			'email'       => $member ? (string) $user->user_email : '',
			'max_bytes'   => self::max_bytes(),
			'max_mb'      => (int) ( self::max_bytes() / MB_IN_BYTES ),
			'accept'      => implode( ',', $accept ),
			'max_message' => self::MAX_MESSAGE,
			'notice'      => $notice,
			'privacy_url' => (string) get_privacy_policy_url(),
			'url'         => $external['url'],
			'apply_email' => $external['email'],
		);
	}

	/**
	 * A signed form token: the time the form was printed and the job, with an HMAC under the site
	 * key of this plugin (ARNSMESU_Site_Key), not WordPress' own salts.
	 *
	 * @param int      $job_id Job ID.
	 * @param int|null $time   Time of the form; null for now.
	 * @return string
	 */
	public static function token( $job_id, $time = null ) {
		$time = null === $time ? time() : (int) $time;
		return $time . '.' . ARNSMESU_Site_Key::hash( 'listings-apply', $time . '|' . (int) $job_id );
	}

	/**
	 * Seconds since a form token of a job was made.
	 *
	 * @param string $token  Token.
	 * @param int    $job_id Job ID.
	 * @return int -1 when the token is not valid for the job or too old.
	 */
	private static function token_age( $token, $job_id ) {
		if ( ! preg_match( '/^(\d{1,11})\.([a-f0-9]{64})$/', (string) $token, $parts ) ) {
			return -1;
		}
		if ( ! hash_equals( ARNSMESU_Site_Key::hash( 'listings-apply', $parts[1] . '|' . (int) $job_id ), $parts[2] ) ) {
			return -1;
		}
		$age = time() - (int) $parts[1];
		return $age >= 0 && $age <= self::TOKEN_TTL ? $age : -1;
	}

	/* Intake ---------------------------------------------------------------------------- */

	/**
	 * The texts of the outcomes of an application.
	 *
	 * @return array<string,string> Code => text.
	 */
	public static function messages() {
		return array(
			'lst_apply_sent'         => __( 'Thank you. Your application was sent. We sent you a confirmation by e-mail.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_invalid'      => __( 'Your application was not sent. Check your name, your e-mail address, the phone number, the length of the cover letter and the consent, then send it again.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_file_missing' => __( 'Your application was not sent: add your résumé.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_file_type'    => __( 'Your application was not sent: the résumé must be a PDF, DOC, DOCX, ODT or RTF file.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_file_size'    => __( 'Your application was not sent: the résumé file is too large.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_file_failed'  => __( 'Your application was not sent: the résumé could not be saved. Try again later.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_refused'      => __( 'Your application could not be sent. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_too_fast'     => __( 'Your application was sent too quickly. Check it and send it again.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_limit'        => __( 'Too many applications were sent from your connection. Try again later.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_duplicate'    => __( 'You already applied for this job today. We will contact you.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_closed'       => __( 'This job no longer takes applications.', 'arn-smart-site-utilities-for-elementor' ),
			'lst_apply_unavailable'  => __( 'Applications cannot be sent right now. Try again later.', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * An error of submit() with its fixed text.
	 *
	 * @param string $code   Notice code.
	 * @param int    $status HTTP status.
	 * @param array  $fields Field => message, for wrong fields.
	 * @return WP_Error
	 */
	private static function error( $code, $status, array $fields = array() ) {
		$messages = self::messages();
		$data     = array( 'status' => (int) $status );
		if ( array() !== $fields ) {
			$data['fields'] = $fields;
		}
		return new WP_Error( $code, $messages[ $code ], $data );
	}

	/**
	 * An application sent from the form (admin-post.php, multipart): back to the job with a
	 * notice.
	 *
	 * @return void
	 */
	public static function handle_apply() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- A member's nonce is checked below; a visitor's signed token in submit().
		$input   = isset( $_POST ) && is_array( $_POST ) ? wp_unslash( $_POST ) : array();
		$job_id  = isset( $input['job_id'] ) && is_numeric( $input['job_id'] ) ? (int) $input['job_id'] : 0;
		$user_id = get_current_user_id();
		$length  = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		if ( array() === $input && $length > 0 ) {
			// Larger than the server takes (post_max_size): PHP dropped the whole form.
			$code   = 'lst_apply_file_size';
			$job_id = (int) url_to_postid( (string) wp_get_referer() );
		} elseif ( $user_id > 0 && ! wp_verify_nonce( self::text( $input, '_wpnonce' ), self::APPLY_ACTION ) ) {
			$code = 'lst_apply_refused';
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The upload is checked by check_file().
			$file   = isset( $_FILES['resume'] ) && is_array( $_FILES['resume'] ) ? $_FILES['resume'] : array();
			$result = self::submit( $input, $file, $user_id );
			$code   = is_wp_error( $result ) ? $result->get_error_code() : 'lst_apply_sent';
		}
		$job      = $job_id > 0 ? get_post( $job_id ) : null;
		$fallback = $job && 'publish' === $job->post_status ? (string) get_permalink( $job ) : home_url( '/' );
		$referer  = wp_get_referer();
		$back     = remove_query_arg( array( self::NOTICE_PARAM, self::JOB_PARAM ), $referer ? $referer : $fallback );
		$url      = add_query_arg(
			array(
				self::NOTICE_PARAM => sanitize_key( $code ),
				self::JOB_PARAM    => $job_id,
			),
			$back
		);
		wp_safe_redirect( $url . '#arnsmesu-lst-apply-' . $job_id );
		exit;
	}

	/**
	 * Checks and stores an application with its résumé, then sends the confirmation and the
	 * notice to the employer.
	 *
	 * @param array $input    job_id, name, email, phone, message, consent, token, website (honeypot).
	 * @param array $file     The résumé: an entry of $_FILES (name, type, tmp_name, error, size).
	 * @param int   $user_id  Candidate (0 for a visitor without an account).
	 * @param bool  $sideload Whether the file is a local file of the caller (PHP code) rather
	 *                        than an upload of this request (is_uploaded_file()).
	 * @return int|WP_Error Application ID; the error code is a notice code (lst_apply_*).
	 */
	public static function submit( array $input, array $file, $user_id = 0, $sideload = false ) {
		global $wpdb;
		$job_id = isset( $input['job_id'] ) && is_numeric( $input['job_id'] ) ? (int) $input['job_id'] : 0;
		$job    = $job_id > 0 ? get_post( $job_id ) : null;
		if ( ! $job || ! ARNSMESU_Listings_Jobs::is_open( $job ) ) {
			return self::error( 'lst_apply_closed', 404 );
		}
		$external = self::external( $job->ID );
		if ( '' !== $external['url'] || '' !== $external['email'] ) {
			return self::error( 'lst_apply_closed', 404 );
		}
		if ( '' !== self::text( $input, 'website' ) ) {
			return self::error( 'lst_apply_refused', 400 );
		}
		$age = self::token_age( self::text( $input, 'token' ), $job->ID );
		if ( $age < 0 ) {
			return self::error( 'lst_apply_refused', 400 );
		}
		if ( $age < self::MIN_SECONDS ) {
			return self::error( 'lst_apply_too_fast', 400 );
		}
		// No table work on a visitor's request: the next admin page makes the table.
		if ( ! self::ready() ) {
			return self::error( 'lst_apply_unavailable', 503 );
		}
		if ( ! self::count_attempt() ) {
			return self::error( 'lst_apply_limit', 429 );
		}

		list( $values, $errors ) = self::validate( $input );
		if ( array() !== $errors ) {
			return self::error( 'lst_apply_invalid', 400, $errors );
		}
		if ( self::is_duplicate( $job->ID, $values['email'] ) ) {
			return self::error( 'lst_apply_duplicate', 409 );
		}
		$checked = self::check_file( $file, $sideload );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$stored = self::store_file( $file['tmp_name'], $checked['ext'], $sideload );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
		$inserted = $wpdb->insert(
			self::table(),
			array(
				'job_id'      => $job->ID,
				'employer_id' => (int) $job->post_author,
				'user_id'     => max( 0, (int) $user_id ),
				'name'        => $values['name'],
				'email'       => $values['email'],
				'phone'       => $values['phone'],
				'message'     => $values['message'],
				'file'        => $stored,
				'file_name'   => $checked['name'],
				'file_type'   => $checked['type'],
				'status'      => 'new',
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		if ( ! $inserted ) {
			self::delete_file( $stored );
			return self::error( 'lst_apply_unavailable', 503 );
		}
		$row = self::row( (int) $wpdb->insert_id );
		self::mail_receipt( $row, $job );
		self::mail_employer( $row, $job );

		/**
		 * A job application was stored.
		 *
		 * @param int $application_id Application ID.
		 * @param int $job_id         Job ID.
		 */
		do_action( 'arnsmesu/listings/applied', (int) $row->id, (int) $job->ID );

		return (int) $row->id;
	}

	/**
	 * The fields of an application, cleaned, and the messages of the wrong ones.
	 *
	 * @param array $input Submitted values.
	 * @return array array( values: name, email, phone, message; errors: field => message ).
	 */
	private static function validate( array $input ) {
		$errors = array();
		$name   = trim( sanitize_text_field( self::text( $input, 'name' ) ) );
		if ( '' === $name || self::length( $name ) > self::MAX_LINE ) {
			$errors['name'] = __( 'Enter your name.', 'arn-smart-site-utilities-for-elementor' );
		}
		$email = sanitize_email( trim( self::text( $input, 'email' ) ) );
		if ( ! is_email( $email ) || strlen( $email ) > self::MAX_LINE ) {
			$errors['email'] = __( 'Enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' );
		}
		$phone = trim( sanitize_text_field( self::text( $input, 'phone' ) ) );
		if ( '' !== $phone && ( strlen( $phone ) > self::MAX_PHONE || ! preg_match( '/^[0-9+().\-\s\/]+$/', $phone ) ) ) {
			$errors['phone'] = __( 'Enter a phone number with digits, spaces and + ( ) - only.', 'arn-smart-site-utilities-for-elementor' );
		}
		$message = trim( sanitize_textarea_field( self::text( $input, 'message' ) ) );
		if ( self::length( $message ) > self::MAX_MESSAGE ) {
			/* translators: %d: most characters. */
			$errors['message'] = sprintf( __( 'Use at most %d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MAX_MESSAGE );
		}
		if ( ! in_array( self::text( $input, 'consent' ), array( '1', 'on', 'true', 'yes' ), true ) ) {
			$errors['consent'] = __( 'Agree to the handling of your application to send it.', 'arn-smart-site-utilities-for-elementor' );
		}
		return array(
			array(
				'name'    => $name,
				'email'   => $email,
				'phone'   => $phone,
				'message' => $message,
			),
			$errors,
		);
	}

	/**
	 * Counts an application of the sender's network for the hourly limit: the keyed hash of
	 * ARNSMESU_Listings_Submit::ip_key() (an IPv6 address counts as its /64), under the lock of
	 * ARNSMESU_Listings_Submit::rate_take(), as the submission and contact forms count.
	 *
	 * @return bool False when the limit was reached.
	 */
	private static function count_attempt() {
		return ARNSMESU_Listings_Submit::rate_take( 'apply-ip', ARNSMESU_Listings_Submit::ip_key(), self::RATE_HOUR, HOUR_IN_SECONDS );
	}

	/**
	 * Whether the e-mail address applied for the job within the last day.
	 *
	 * @param int    $job_id Job ID.
	 * @param string $email  E-mail address.
	 * @return bool
	 */
	private static function is_duplicate( $job_id, $email ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE job_id = %d AND email = %s AND created_at >= %s LIMIT 1", (int) $job_id, (string) $email, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
	}

	/* Files ------------------------------------------------------------------------------ */

	/**
	 * Checks a résumé: an upload of this request (or the caller's own file), not empty, not
	 * larger than the setting, an allowed extension whose content WordPress and fileinfo
	 * accept for it.
	 *
	 * @param array $file     name, tmp_name, error, size.
	 * @param bool  $sideload Whether the file is the caller's own local file.
	 * @return array|WP_Error ext, type, name (cleaned original name).
	 */
	public static function check_file( array $file, $sideload = false ) {
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_NO_FILE === $error || empty( $file['name'] ) || ! is_string( $file['name'] ) ) {
			return self::error( 'lst_apply_file_missing', 400 );
		}
		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			return self::error( 'lst_apply_file_size', 413 );
		}
		$tmp = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_file( $tmp ) || ( ! $sideload && ! is_uploaded_file( $tmp ) ) ) {
			return self::error( 'lst_apply_file_failed', 400 );
		}
		$size = (int) filesize( $tmp );
		if ( $size < 1 ) {
			return self::error( 'lst_apply_file_missing', 400 );
		}
		if ( $size > self::max_bytes() ) {
			return self::error( 'lst_apply_file_size', 413 );
		}
		$name  = sanitize_file_name( wp_basename( $file['name'] ) );
		$check = wp_check_filetype_and_ext( $tmp, $name, self::MIMES );
		$ext   = is_string( $check['ext'] ) ? strtolower( $check['ext'] ) : '';
		if ( ! isset( self::MIMES[ $ext ] ) || self::MIMES[ $ext ] !== $check['type'] || strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) !== $ext ) {
			return self::error( 'lst_apply_file_type', 415 );
		}
		if ( class_exists( 'finfo' ) ) {
			$finfo = new finfo( FILEINFO_MIME_TYPE );
			$real  = (string) $finfo->file( $tmp );
			if ( ! in_array( $real, self::REAL_MIMES[ $ext ], true ) ) {
				return self::error( 'lst_apply_file_type', 415 );
			}
		}
		if ( self::length( $name ) > self::MAX_LINE ) {
			$name = 'resume.' . $ext;
		}
		return array(
			'ext'  => $ext,
			'type' => self::MIMES[ $ext ],
			'name' => $name,
		);
	}

	/**
	 * The folder of the résumés (no trailing slash).
	 *
	 * @return string
	 */
	public static function files_dir() {
		$uploads = wp_upload_dir( null, false );
		return untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::PRIVATE_DIR . '/' . self::FILES_DIR;
	}

	/**
	 * Makes a folder of private files with its deny files (index.php, .htaccess, web.config).
	 *
	 * @param string $dir  Folder.
	 * @param bool   $deny Whether it gets .htaccess and web.config besides index.php (the
	 *                     rules of a folder hold for the folders inside it).
	 * @return bool Whether the folder is there.
	 */
	private static function protect_dir( $dir, $deny ) {
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$files = array( 'index.php' => "<?php\n// Silence is golden.\n" );
		if ( $deny ) {
			$files['.htaccess']  = "# Private files of ARN Smart Site Utilities: never served directly.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n";
			$files['web.config'] = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<security>\n\t\t\t<authorization>\n\t\t\t\t<remove users=\"*\" roles=\"\" verbs=\"\" />\n\t\t\t\t<add accessType=\"Deny\" users=\"*\" />\n\t\t\t</authorization>\n\t\t</security>\n\t</system.webServer>\n</configuration>\n";
		}
		foreach ( $files as $file => $content ) {
			if ( ! file_exists( $dir . '/' . $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A small protection file in the plugin's own folder of uploads.
				file_put_contents( $dir . '/' . $file, $content );
			}
		}
		return true;
	}

	/**
	 * Moves a checked résumé into the private folder under a random name.
	 *
	 * @param string $tmp      The uploaded (or the caller's) file.
	 * @param string $ext      Its checked extension.
	 * @param bool   $sideload Whether the file is the caller's own local file (copied).
	 * @return string|WP_Error The path inside the folder: <yyyy>/<32 hex>.<ext>.
	 */
	private static function store_file( $tmp, $ext, $sideload ) {
		$base = self::files_dir();
		$year = gmdate( 'Y' );
		if ( ! self::protect_dir( dirname( $base ), true ) || ! self::protect_dir( $base, true ) || ! self::protect_dir( $base . '/' . $year, false ) ) {
			return self::error( 'lst_apply_file_failed', 500 );
		}
		$relative = $year . '/' . bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		$target   = $base . '/' . $relative;
		// check_file() verified the PHP upload (is_uploaded_file()), its size and type; the target is a random name in the private folder.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy, Generic.PHP.ForbiddenFunctions.Found -- The caller's own file (PHP code) is copied, a validated HTTP upload moved into private storage; no public media upload is created.
		$moved = $sideload ? copy( $tmp, $target ) : move_uploaded_file( $tmp, $target );
		if ( ! $moved || ! is_file( $target ) ) {
			return self::error( 'lst_apply_file_failed', 500 );
		}
		return $relative;
	}

	/**
	 * The full path of an application's résumé, '' when the stored path is not one of the
	 * folder's own names or the file is gone.
	 *
	 * @param object $row Application.
	 * @return string
	 */
	public static function file_path( $row ) {
		$relative = (string) $row->file;
		if ( ! preg_match( '#^\d{4}/[a-f0-9]{32}\.(pdf|docx?|odt|rtf)$#', $relative ) ) {
			return '';
		}
		$path = self::files_dir() . '/' . $relative;
		return is_file( $path ) ? $path : '';
	}

	/**
	 * Deletes a résumé of the private folder.
	 *
	 * @param string $relative Path inside the folder.
	 * @return void
	 */
	private static function delete_file( $relative ) {
		$row  = (object) array( 'file' => (string) $relative );
		$path = self::file_path( $row );
		if ( '' !== $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Whether a user may open the résumé of an application: administrators and who may edit
	 * others' jobs of the type; the job's author while "jobs.resume_access" is "employer";
	 * the signed-in candidate who sent it.
	 *
	 * @param object $row     Application.
	 * @param int    $user_id User ID.
	 * @return bool
	 */
	public static function can_open_file( $row, $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! $row ) {
			return false;
		}
		if ( self::can_manage( $row, $user_id ) ) {
			return true;
		}
		return (int) $row->user_id > 0 && (int) $row->user_id === $user_id;
	}

	/**
	 * Whether a user may see and handle an application (its screen, its status, its résumé):
	 * administrators, who may edit others' jobs of the type, and the job's author while
	 * "jobs.resume_access" is "employer".
	 *
	 * @param object $row     Application.
	 * @param int    $user_id User ID.
	 * @return bool
	 */
	public static function can_manage( $row, $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! $row ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		$job    = get_post( (int) $row->job_id );
		$object = $job ? get_post_type_object( $job->post_type ) : null;
		if ( ! $object ) {
			return false;
		}
		if ( user_can( $user_id, $object->cap->edit_others_posts ) ) {
			return true;
		}
		return self::employer_access() && (int) $job->post_author === $user_id && user_can( $user_id, $object->cap->edit_posts );
	}

	/**
	 * The download address of an application's résumé for the current user (nonce of the
	 * application); '' when there is no file.
	 *
	 * @param object $row Application.
	 * @return string
	 */
	public static function file_url( $row ) {
		if ( '' === (string) $row->file ) {
			return '';
		}
		return add_query_arg(
			array(
				'action'      => self::FILE_ACTION,
				'application' => (int) $row->id,
				'_wpnonce'    => wp_create_nonce( self::FILE_ACTION . '_' . (int) $row->id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * admin-post.php?action=arnsmesu_application_file: the résumé as a download, after the
	 * nonce of the application and can_open_file().
	 *
	 * @return void
	 */
	public static function handle_file() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The nonce of the application is checked below.
		$id    = isset( $_GET['application'] ) && is_numeric( $_GET['application'] ) ? (int) $_GET['application'] : 0;
		$nonce = isset( $_GET['_wpnonce'] ) && is_string( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$user_id = get_current_user_id();
		if ( $user_id < 1 || $id < 1 || ! wp_verify_nonce( $nonce, self::FILE_ACTION . '_' . $id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to open this file.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		$row = self::ready() ? self::row( $id ) : null;
		if ( ! $row || ! self::can_open_file( $row, $user_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to open this file.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		$path = self::file_path( $row );
		if ( '' === $path || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'The file was not found.', 'arn-smart-site-utilities-for-elementor' ), 404 );
		}
		self::send_file( $path, (string) $row->file_name, (string) $row->file_type );
	}

	/**
	 * Sends a résumé as an attachment and ends the request.
	 *
	 * @param string $path Full path.
	 * @param string $name Name for the download.
	 * @param string $type Stored type.
	 * @return void
	 */
	private static function send_file( $path, $name, $type ) {
		$ext   = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$type  = in_array( $type, self::MIMES, true ) ? $type : 'application/octet-stream';
		$name  = '' !== $name ? $name : 'resume.' . $ext;
		$ascii = preg_replace( '/[^A-Za-z0-9._-]+/', '_', $name );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $type );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode( $name ) );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams the private file to an allowed user.
		readfile( $path );
		exit;
	}

	/* Statuses ----------------------------------------------------------------------------- */

	/**
	 * Changes the status of an application; the candidate is told while
	 * "jobs.notify_candidate" is on. The caller checks the nonce and can_manage().
	 *
	 * @param int    $id     Application ID.
	 * @param string $status New status.
	 * @return bool|WP_Error True when it changed, false when it had this status already.
	 */
	public static function set_status( $id, $status ) {
		global $wpdb;
		$row = self::row( $id );
		if ( ! $row ) {
			return new WP_Error( 'lst_apply_not_found', __( 'The application no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'lst_apply_status_invalid', __( 'Choose a status.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $status === $row->status ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$updated = $wpdb->update(
			self::table(),
			array(
				'status'     => $status,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array(
				'id'     => (int) $row->id,
				'status' => (string) $row->status,
			),
			array( '%s', '%s' ),
			array( '%d', '%s' )
		);
		if ( 1 !== $updated ) {
			return new WP_Error( 'lst_apply_status_changed', __( 'Someone changed this application at the same time. Check its status and try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$config = self::config();
		if ( ! empty( $config['notify_candidate'] ) ) {
			self::mail_status( self::row( $row->id ) );
		}

		/**
		 * The status of a job application changed.
		 *
		 * @param int    $application_id Application ID.
		 * @param string $status         New status.
		 * @param string $old            Previous status.
		 */
		do_action( 'arnsmesu/listings/application_status', (int) $row->id, $status, (string) $row->status );

		return true;
	}

	/**
	 * Deletes an application and its résumé.
	 *
	 * @param object $row Application.
	 * @return void
	 */
	public static function delete( $row ) {
		global $wpdb;
		self::delete_file( (string) $row->file );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->delete( self::table(), array( 'id' => (int) $row->id ), array( '%d' ) );
	}

	/**
	 * before_delete_post: a job deleted for good takes its applications and their résumés
	 * with it.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function job_deleted( $post_id ) {
		global $wpdb;
		if ( ! in_array( get_post_type( (int) $post_id ), ARNSMESU_Listings::FAMILIES['job'], true ) || ! self::ready() ) {
			return;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; the name is not user input.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, file FROM {$table} WHERE job_id = %d", (int) $post_id ) );
		foreach ( $rows as $row ) {
			self::delete( $row );
		}
	}

	/* Mails ---------------------------------------------------------------------------- */

	/**
	 * Where the site gets applications: the administration address. Mails to candidates
	 * answer to it.
	 *
	 * @return string
	 */
	private static function site_address() {
		return (string) get_option( 'admin_email' );
	}

	/**
	 * Confirmation to the candidate. The address is not checked, so the mail does not repeat
	 * the name the sender typed: no one sends their own words with the site's name to any
	 * address.
	 *
	 * @param object  $row Application.
	 * @param WP_Post $job Job.
	 * @return void
	 */
	private static function mail_receipt( $row, WP_Post $job ) {
		$title = self::plain( get_the_title( $job ) );
		$lines = array(
			__( 'Hello,', 'arn-smart-site-utilities-for-elementor' ),
			'',
			/* translators: 1: job title, 2: date, 3: application number. */
			sprintf( __( 'We received your application for "%1$s" on %2$s (reference #%3$d).', 'arn-smart-site-utilities-for-elementor' ), $title, self::date( self::time_of( $row->created_at ) ), (int) $row->id ),
			(string) get_permalink( $job ),
			'',
			__( 'We will review it and contact you. Your résumé is kept privately: only the people who handle applications can open it.', 'arn-smart-site-utilities-for-elementor' ),
		);
		ARNSMESU_Listings_Mail::send(
			(string) $row->email,
			/* translators: %s: job title. */
			sprintf( __( 'We received your application for "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'application_receipt',
			array( 'reply_to' => self::site_address() )
		);
	}

	/**
	 * Notice to the site (and to the job's author while "jobs.resume_access" is "employer"),
	 * without the résumé: the link opens the application on its screen.
	 *
	 * @param object  $row Application.
	 * @param WP_Post $job Job.
	 * @return void
	 */
	private static function mail_employer( $row, WP_Post $job ) {
		$title = self::plain( get_the_title( $job ) );
		$lines = array(
			/* translators: %s: job title. */
			sprintf( __( 'A new application arrived for "%s".', 'arn-smart-site-utilities-for-elementor' ), $title ),
			'',
			/* translators: %s: name of the candidate. */
			sprintf( __( 'Name: %s', 'arn-smart-site-utilities-for-elementor' ), (string) $row->name ),
			/* translators: %s: e-mail address of the candidate. */
			sprintf( __( 'E-mail address: %s', 'arn-smart-site-utilities-for-elementor' ), (string) $row->email ),
		);
		if ( '' !== (string) $row->phone ) {
			/* translators: %s: phone number of the candidate. */
			$lines[] = sprintf( __( 'Phone: %s', 'arn-smart-site-utilities-for-elementor' ), (string) $row->phone );
		}
		$lines[] = '';
		$lines[] = __( 'Open the application and the résumé (sign-in needed):', 'arn-smart-site-utilities-for-elementor' );
		$lines[] = ARNSMESU_Listings_Applications_Admin::page_url( $job->post_type, array( 'application' => (int) $row->id ) );

		$recipients = array( self::site_address() );
		$author     = get_userdata( (int) $job->post_author );
		if ( self::employer_access() && $author && is_email( $author->user_email ) && user_can( $author, 'edit_posts' ) ) {
			$recipients[] = (string) $author->user_email;
		}
		foreach ( array_unique( array_map( 'strtolower', $recipients ) ) as $recipient ) {
			ARNSMESU_Listings_Mail::send(
				$recipient,
				/* translators: %s: job title. */
				sprintf( __( 'New application for "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
				implode( "\n", $lines ),
				'application_new',
				array(
					'reply_to'   => (string) $row->email,
					'reply_name' => (string) $row->name,
				)
			);
		}
	}

	/**
	 * The new status of an application to the candidate.
	 *
	 * @param object|null $row Application.
	 * @return void
	 */
	private static function mail_status( $row ) {
		if ( ! $row || ! is_email( (string) $row->email ) ) {
			return;
		}
		$job   = get_post( (int) $row->job_id );
		$title = $job ? self::plain( get_the_title( $job ) ) : '#' . (int) $row->job_id;
		$texts = array(
			/* translators: %s: job title. */
			'reviewed'  => __( 'We reviewed your application for "%s".', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %s: job title. */
			'interview' => __( 'We would like to meet you for an interview about "%s". We will contact you with the details.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %s: job title. */
			'rejected'  => __( 'Thank you for your interest in "%s". We decided not to continue with your application.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %s: job title. */
			'hired'     => __( 'Congratulations: we would like to offer you the position "%s". We will contact you with the details.', 'arn-smart-site-utilities-for-elementor' ),
		);
		if ( ! isset( $texts[ $row->status ] ) ) {
			return;
		}
		$lines = array(
			/* translators: %s: name of the candidate. */
			sprintf( __( 'Hello %s,', 'arn-smart-site-utilities-for-elementor' ), (string) $row->name ),
			'',
			sprintf( $texts[ $row->status ], $title ),
			/* translators: %s: status of the application. */
			sprintf( __( 'Status of your application: %s', 'arn-smart-site-utilities-for-elementor' ), self::status_label( $row->status ) ),
		);
		ARNSMESU_Listings_Mail::send(
			(string) $row->email,
			/* translators: %s: job title. */
			sprintf( __( 'Your application for "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'application_status',
			array( 'reply_to' => self::site_address() )
		);
	}

	/* Personal data ------------------------------------------------------------------------ */

	/**
	 * The condition that finds the applications of a person: the e-mail address, or the user
	 * with that address.
	 *
	 * @param string $email E-mail address.
	 * @return array array( SQL, arguments ).
	 */
	private static function person_where( $email ) {
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			return array( '( email = %s OR user_id = %d )', array( $email, (int) $user->ID ) );
		}
		return array( 'email = %s', array( $email ) );
	}

	/**
	 * The applications an e-mail address (or its user) sent.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page, from 1.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) || ! self::table_exists() ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$table = self::table();
		$where = self::person_where( $email );
		$page  = max( 1, (int) $page );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the condition is built from placeholders.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where[0]} ORDER BY id ASC LIMIT %d OFFSET %d", array_merge( $where[1], array( self::PAGE_SIZE, ( $page - 1 ) * self::PAGE_SIZE ) ) ) );
		$items = array();
		foreach ( $rows as $row ) {
			$job     = get_post( (int) $row->job_id );
			$items[] = array(
				'group_id'          => 'arnsmesu-job-applications',
				'group_label'       => __( 'Job applications', 'arn-smart-site-utilities-for-elementor' ),
				'group_description' => __( 'Applications you sent for jobs, with the name of your résumé file.', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'           => 'arnsmesu-job-application-' . (int) $row->id,
				'data'              => array(
					array(
						'name'  => __( 'Job', 'arn-smart-site-utilities-for-elementor' ),
						'value' => $job ? self::plain( get_the_title( $job ) ) : '#' . (int) $row->job_id,
					),
					array(
						'name'  => __( 'Sent on', 'arn-smart-site-utilities-for-elementor' ),
						'value' => self::date( self::time_of( $row->created_at ) ),
					),
					array(
						'name'  => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
						'value' => (string) $row->name,
					),
					array(
						'name'  => __( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ),
						'value' => (string) $row->email,
					),
					array(
						'name'  => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
						'value' => (string) $row->phone,
					),
					array(
						'name'  => __( 'Cover letter', 'arn-smart-site-utilities-for-elementor' ),
						'value' => (string) $row->message,
					),
					array(
						'name'  => __( 'Résumé file', 'arn-smart-site-utilities-for-elementor' ),
						'value' => (string) $row->file_name,
					),
					array(
						'name'  => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
						'value' => self::status_label( (string) $row->status ),
					),
				),
			);
		}
		return array(
			'data' => $items,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Deletes the applications of an e-mail address (or its user) and their résumés.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (every call takes the next ones: erased rows leave the list).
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
		if ( ! is_email( $email ) || ! self::table_exists() ) {
			return $result;
		}
		$table = self::table();
		$where = self::person_where( $email );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Own table; the condition is built from placeholders.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, file FROM {$table} WHERE {$where[0]} ORDER BY id ASC LIMIT %d", array_merge( $where[1], array( self::PAGE_SIZE ) ) ) );
		foreach ( $rows as $row ) {
			self::delete( $row );
			$result['items_removed'] = true;
		}
		$result['done'] = count( $rows ) < self::PAGE_SIZE;
		return $result;
	}

	/* Small helpers ------------------------------------------------------------------------ */

	/**
	 * The notice of this request for a job, from the fixed texts.
	 *
	 * @param int $job_id Job ID.
	 * @return array|null array( text, type: success | error ).
	 */
	private static function notice_for( $job_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Picks one of the fixed texts.
		$code = isset( $_GET[ self::NOTICE_PARAM ] ) && is_string( $_GET[ self::NOTICE_PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_PARAM ] ) ) : '';
		$job  = isset( $_GET[ self::JOB_PARAM ] ) && is_numeric( $_GET[ self::JOB_PARAM ] ) ? (int) $_GET[ self::JOB_PARAM ] : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$messages = self::messages();
		if ( '' === $code || (int) $job_id !== $job || ! isset( $messages[ $code ] ) ) {
			return null;
		}
		return array(
			'text' => $messages[ $code ],
			'type' => 'lst_apply_sent' === $code ? 'success' : 'error',
		);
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
	public static function time_of( $datetime ) {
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
	 * Plain text (entities decoded).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		return wp_specialchars_decode( (string) $text, ENT_QUOTES );
	}
}
