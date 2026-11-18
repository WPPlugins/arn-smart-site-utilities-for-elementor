<?php
/**
 * Push Notifications (VDX-F-056): a subscribe box and browser notifications
 * for new posts, sent from the site itself with Web Push (VAPID, RFC 8291
 * encryption, RFC 8030 requests). No account and no third-party notification
 * service: each notification goes encrypted to the push service of the
 * visitor's browser.
 *
 * Files of the module, loaded by load() where they are used:
 *   ARNSMESU_Push           settings, boot, keys and addresses (this file)
 *   ARNSMESU_Push_Schema    the subscriptions and messages tables
 *   ARNSMESU_Push_Crypto    VAPID keys, RFC 8291 encryption, the VAPID JWT
 *   ARNSMESU_Push_Sender    the requests to the push services, endpoint checks
 *   ARNSMESU_Push_Queue     messages, the sending job, cleanup
 *   ARNSMESU_Push_Rest      subscribe, unsubscribe, sync, click and test routes
 *   ARNSMESU_Push_Worker    the service worker and the web app manifest
 *   ARNSMESU_Push_Privacy   personal data export and erasure, policy text
 *   ARNSMESU_Push_Front     the subscribe box and its assets
 *   ARNSMESU_Push_Triggers  the new post notification and the post screen box
 *   ARNSMESU_Push_Admin     ARN Utilities → Smart Features → Push Notifications
 *
 * Off by default. While off, init() only reads the settings (and draws the
 * settings section): no asset, inline script, REST route, sending job or query
 * argument; once the tables exist, the personal data exporter and eraser and the
 * retention cleanup stay registered. While on, a visitor request runs no query.
 *
 * ARN Smart Vendix keeps its subscribers and messages in the same tables,
 * under the same VAPID key, service worker address and settings keys. While
 * it runs the push notifications it names "push" on arnsmesu_pro_takes_over
 * and this module does not start.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push {

	const TOOL = 'push';

	/** Who may change the settings and send tests. */
	const CAP = 'manage_options';

	/** REST namespace of the routes. */
	const REST_NAMESPACE = 'arnsmesu/v1';

	/**
	 * Query arguments of the service worker and of the web app manifest (value
	 * "1"), at the site's root; the same as in ARN Smart Vendix, so the
	 * browsers' registrations stay when a site moves between the editions.
	 */
	const SW_QUERY       = 'arnvx_push_sw';
	const MANIFEST_QUERY = 'arnvx_push_manifest';

	/** The path under the site's root the service worker is registered for; no page lives there. */
	const SCOPE_PATH = 'arnvx-push/';

	/** Jobs: sending (argument: the message ID) and cleanup. */
	const CRON_SEND    = 'arnsmesu_push_send';
	const CRON_CLEANUP = 'arnsmesu_push_cleanup';

	/** Post meta of the post screen (registered by ARNSMESU_Push_Triggers; the same names in ARN Smart Vendix). */
	const META_SEND    = '_arnvx_push_send';
	const META_TITLE   = '_arnvx_push_title';
	const META_TEXT    = '_arnvx_push_text';
	const META_MESSAGE = '_arnvx_push_message';

	/** Files of the module's parts (load()); a part lists the parts it needs first. */
	const PARTS = array(
		'schema'   => array( 'class-arnsmesu-push-schema.php' ),
		'crypto'   => array( 'class-arnsmesu-push-crypto.php' ),
		'sender'   => array( 'class-arnsmesu-push-crypto.php', 'class-arnsmesu-push-sender.php' ),
		'queue'    => array( 'class-arnsmesu-push-schema.php', 'class-arnsmesu-push-crypto.php', 'class-arnsmesu-push-sender.php', 'class-arnsmesu-push-queue.php' ),
		'rest'     => array( 'class-arnsmesu-push-schema.php', 'class-arnsmesu-push-crypto.php', 'class-arnsmesu-push-sender.php', 'class-arnsmesu-push-queue.php', 'class-arnsmesu-push-rest.php' ),
		'worker'   => array( 'class-arnsmesu-push-worker.php' ),
		'privacy'  => array( 'class-arnsmesu-push-schema.php', 'class-arnsmesu-push-privacy.php' ),
		'front'    => array( 'class-arnsmesu-push-front.php' ),
		'triggers' => array( 'class-arnsmesu-push-triggers.php' ),
		'admin'    => array( 'class-arnsmesu-push-admin.php' ),
	);

	/** Choices of the select settings: setting => allowed values (the first is the default). */
	const CHOICES = array(
		'box_layout' => array( 'card', 'bar' ),
		'show_on'    => array( 'all', 'posts', 'posts_pages', 'pages' ),
	);

	/** Most pages of a page list. */
	const MAX_PAGES = 200;

	/* Settings --------------------------------------------------------------- */

	/**
	 * The settings of the module (settings key "push", the same keys and
	 * formats as in ARN Smart Vendix).
	 *
	 * - box_title, box_text, box_allow, box_later: '' shows the translatable default;
	 * - show_on: all, posts, posts_pages or pages (only show_pages); hide_pages never;
	 * - subject: the VAPID contact, '' for the site's https address, else the admin's mailto:.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'enabled'           => 0,
			'box_layout'        => 'card',
			'box_title'         => '',
			'box_text'          => '',
			'box_allow'         => '',
			'box_later'         => '',
			'delay'             => 8,
			'min_views'         => 2,
			'scroll'            => 0,
			'dismiss_days'      => 7,
			'show_on'           => 'all',
			'show_pages'        => array(),
			'hide_pages'        => array(),
			'new_posts'         => 1,
			'new_posts_default' => 1,
			'subject'           => '',
			'manifest'          => 1,
			'retention_days'    => 365,
		);
	}

	/**
	 * Cleans the submitted settings. The Smart Features switch alone (with
	 * "_panel") changes only the switch.
	 *
	 * @param mixed $raw Submitted settings of the module.
	 * @return array
	 */
	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		if ( ! empty( $raw['_panel'] ) ) {
			$saved            = self::settings();
			$saved['enabled'] = ARNSMESU_Tool_UI::flag( $raw, 'enabled' );
			return $saved;
		}
		$clean = array(
			'enabled'           => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
			'box_title'         => self::clean_text( $raw, 'box_title', 80 ),
			'box_text'          => self::clean_text( $raw, 'box_text', 180 ),
			'box_allow'         => self::clean_text( $raw, 'box_allow', 30 ),
			'box_later'         => self::clean_text( $raw, 'box_later', 30 ),
			'delay'             => self::bounded_int( $raw, 'delay', 8, 0, 600 ),
			'min_views'         => self::bounded_int( $raw, 'min_views', 2, 1, 20 ),
			'scroll'            => self::bounded_int( $raw, 'scroll', 0, 0, 100 ),
			'dismiss_days'      => self::bounded_int( $raw, 'dismiss_days', 7, 1, 365 ),
			'show_pages'        => self::clean_ids( $raw, 'show_pages' ),
			'hide_pages'        => self::clean_ids( $raw, 'hide_pages' ),
			'new_posts'         => ARNSMESU_Tool_UI::flag( $raw, 'new_posts' ),
			'new_posts_default' => ARNSMESU_Tool_UI::flag( $raw, 'new_posts_default' ),
			'subject'           => self::clean_subject( isset( $raw['subject'] ) ? $raw['subject'] : '' ),
			'manifest'          => ARNSMESU_Tool_UI::flag( $raw, 'manifest' ),
			'retention_days'    => self::bounded_int( $raw, 'retention_days', 365, 30, 3650 ),
		);
		foreach ( self::CHOICES as $key => $allowed ) {
			$value         = isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? sanitize_key( $raw[ $key ] ) : '';
			$clean[ $key ] = in_array( $value, $allowed, true ) ? $value : $allowed[0];
		}
		return $clean;
	}

	/**
	 * Saved settings over the defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	/**
	 * Whether the module is turned on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$settings = self::settings();
		return ! empty( $settings['enabled'] );
	}

	/**
	 * Whether the module can take subscribers on this request: its tables are
	 * made, the site has a key and PHP has the functions of Web Push. Read
	 * without a query and without loading a part: the autoloaded schema version
	 * (ARNSMESU_Push_Schema::DB_OPTION) and the public key. admin_setup() makes
	 * a key only where ARNSMESU_Push_Crypto::supported() holds.
	 *
	 * @return bool
	 */
	public static function ready() {
		// ARNSMESU_Push_Schema::DB_OPTION and DB_VERSION, read here so a page does not load that file.
		$options = wp_load_alloptions();
		return isset( $options['arnsmesu_push_db'] )
			&& '1' === $options['arnsmesu_push_db']
			&& '' !== self::public_key()
			&& function_exists( 'openssl_pkey_derive' )
			&& function_exists( 'hash_hkdf' );
	}

	/* Keys and addresses ----------------------------------------------------- */

	/**
	 * The site's VAPID public key (base64url): the wp-config.php constant, else
	 * the autoloaded copy of the stored key; '' before one is made.
	 *
	 * @return string
	 */
	public static function public_key() {
		if ( defined( 'ARNVX_PUSH_VAPID_PUBLIC' ) && defined( 'ARNVX_PUSH_VAPID_PRIVATE' ) ) {
			return (string) ARNVX_PUSH_VAPID_PUBLIC;
		}
		// ARNSMESU_Push_Crypto::PUBLIC_OPTION, read here so a page does not load that file.
		$options = wp_load_alloptions();
		return isset( $options['arnvx_push_vapid_public'] ) ? (string) $options['arnvx_push_vapid_public'] : '';
	}

	/**
	 * The site's home address without the filters of multilingual plugins, so
	 * one worker serves every language folder. The scheme follows the request.
	 *
	 * @return string Without the trailing slash.
	 */
	private static function home() {
		return untrailingslashit( set_url_scheme( (string) get_option( 'home' ) ) );
	}

	/**
	 * The address of the service worker (assets/js/push-sw.js, served by ARNSMESU_Push_Worker).
	 *
	 * @return string
	 */
	public static function sw_url() {
		return self::home() . '/?' . self::SW_QUERY . '=1';
	}

	/**
	 * The scope the service worker is registered for.
	 *
	 * @return string
	 */
	public static function sw_scope() {
		return self::home() . '/' . self::SCOPE_PATH;
	}

	/**
	 * The address of the web app manifest.
	 *
	 * @return string
	 */
	public static function manifest_url() {
		return self::home() . '/?' . self::MANIFEST_QUERY . '=1';
	}

	/**
	 * The base address of the routes, with the trailing slash ("…/wp-json/arnsmesu/v1/push/").
	 *
	 * @return string
	 */
	public static function rest_base() {
		return rest_url( self::REST_NAMESPACE . '/push/' );
	}

	/**
	 * The VAPID contact sent to the push services: the setting, else the site's
	 * https address, else the admin's mailto: address.
	 *
	 * @return string
	 */
	public static function subject() {
		$settings = self::settings();
		if ( '' !== $settings['subject'] ) {
			return (string) $settings['subject'];
		}
		$home = (string) get_option( 'home' );
		if ( 0 === strpos( $home, 'https://' ) ) {
			return untrailingslashit( $home );
		}
		return 'mailto:' . sanitize_email( (string) get_option( 'admin_email' ) );
	}

	/* Boot ------------------------------------------------------------------- */

	/**
	 * Loads the files of a part of the module (PARTS).
	 *
	 * @param string $part Key of PARTS.
	 * @return void
	 */
	public static function load( $part ) {
		foreach ( self::PARTS[ $part ] as $file ) {
			require_once __DIR__ . '/' . $file;
		}
	}

	/**
	 * Hooks of the module (ARNSMESU_Plugin::init_conditional_modules(), init
	 * priority 1). Nothing starts while ARN Smart Vendix runs the push
	 * notifications. The callbacks of this class load the part they need first.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ARNSMESU_Pro_Handover::handles( 'push' ) ) {
			return;
		}
		// The settings section, where the module is turned on: there while the module is off.
		if ( is_admin() ) {
			self::load( 'admin' );
			ARNSMESU_Push_Admin::init();
		}
		// Subscriptions stay in the tables while the module is off (uninstall removes them):
		// their personal data export and erase and the retention cleanup keep working.
		// ARNSMESU_Push_Schema::DB_OPTION and DB_VERSION, read here so a page does not load that file.
		$options = wp_load_alloptions();
		if ( isset( $options['arnsmesu_push_db'] ) && '1' === $options['arnsmesu_push_db'] ) {
			add_action( self::CRON_CLEANUP, array( __CLASS__, 'cleanup_job' ) );
			add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
			add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		}
		if ( ! self::enabled() ) {
			return;
		}

		add_action( self::CRON_SEND, array( __CLASS__, 'send_job' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		if ( is_admin() && ! wp_doing_ajax() ) {
			add_action( 'admin_init', array( __CLASS__, 'admin_setup' ) );
		}

		if ( ! self::ready() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only whether the argument is present; the worker reads nothing else.
		if ( isset( $_GET[ self::SW_QUERY ] ) || isset( $_GET[ self::MANIFEST_QUERY ] ) ) {
			self::load( 'worker' );
			ARNSMESU_Push_Worker::maybe_serve();
		}
		self::load( 'front' );
		ARNSMESU_Push_Front::init();
		self::load( 'triggers' );
		ARNSMESU_Push_Triggers::init();
	}

	/**
	 * The Smart Features section (ARNSMESU_Push_Admin).
	 *
	 * @return void
	 */
	public static function render_panel() {
		self::load( 'admin' );
		ARNSMESU_Push_Admin::render_panel();
	}

	/**
	 * admin_init: the tables, the site's key pair and the suggested policy text
	 * (admin path only), and the messages a stopped job left behind once the
	 * tables are made.
	 *
	 * @return void
	 */
	public static function admin_setup() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		self::load( 'schema' );
		if ( ARNSMESU_Push_Schema::admin_upgrade() ) {
			self::load( 'queue' );
			ARNSMESU_Push_Queue::requeue_stalled();
		}
		if ( '' === self::public_key() ) {
			self::load( 'crypto' );
			if ( ARNSMESU_Push_Crypto::supported() ) {
				ARNSMESU_Push_Crypto::ensure_keys();
			}
		}
		self::load( 'privacy' );
		ARNSMESU_Push_Privacy::policy_text();
	}

	/**
	 * The sending job.
	 *
	 * @param int $message_id Message ID.
	 * @return void
	 */
	public static function send_job( $message_id ) {
		self::load( 'queue' );
		ARNSMESU_Push_Queue::run( (int) $message_id );
	}

	/**
	 * The cleanup job.
	 *
	 * @return void
	 */
	public static function cleanup_job() {
		self::load( 'queue' );
		ARNSMESU_Push_Queue::cleanup();
	}

	/**
	 * rest_api_init.
	 *
	 * @return void
	 */
	public static function register_routes() {
		self::load( 'rest' );
		ARNSMESU_Push_Rest::register_routes();
	}

	/**
	 * wp_privacy_personal_data_exporters.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		self::load( 'privacy' );
		return ARNSMESU_Push_Privacy::register_exporter( $exporters );
	}

	/**
	 * wp_privacy_personal_data_erasers.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		self::load( 'privacy' );
		return ARNSMESU_Push_Privacy::register_eraser( $erasers );
	}

	/* Cleaning helpers -------------------------------------------------------- */

	/**
	 * A whole number of a submitted array inside its range; the default when it is missing.
	 *
	 * @param array  $raw     Submitted values.
	 * @param string $field   Key.
	 * @param int    $default Default.
	 * @param int    $min     Smallest.
	 * @param int    $max     Largest.
	 * @return int
	 */
	private static function bounded_int( array $raw, $field, $default, $min, $max ) {
		$value = isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) ? absint( $raw[ $field ] ) : $default;
		return max( $min, min( $max, $value ) );
	}

	/**
	 * A one-line text of a submitted array, cut to a length; "%50" is kept (ARNSMESU_Admin::clean_text()).
	 *
	 * @param array  $raw   Submitted values.
	 * @param string $field Key.
	 * @param int    $max   Characters.
	 * @return string
	 */
	private static function clean_text( array $raw, $field, $max ) {
		$text = isset( $raw[ $field ] ) && is_string( $raw[ $field ] ) ? ARNSMESU_Admin::clean_text( $raw[ $field ] ) : '';
		return mb_substr( $text, 0, $max );
	}

	/**
	 * Page IDs of a submitted list.
	 *
	 * @param array  $raw   Submitted values.
	 * @param string $field Key.
	 * @return int[]
	 */
	private static function clean_ids( array $raw, $field ) {
		$ids = isset( $raw[ $field ] ) && is_array( $raw[ $field ] ) ? array_map( 'absint', $raw[ $field ] ) : array();
		return array_slice( array_values( array_unique( array_filter( $ids ) ) ), 0, self::MAX_PAGES );
	}

	/**
	 * The VAPID contact: '' (automatic), an https address or a mailto: address.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	private static function clean_subject( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( 0 === stripos( $value, 'mailto:' ) ) {
			$email = sanitize_email( substr( $value, 7 ) );
			return is_email( $email ) ? 'mailto:' . $email : '';
		}
		$url = esc_url_raw( $value, array( 'https' ) );
		return '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) ? untrailingslashit( $url ) : '';
	}
}
