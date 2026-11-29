<?php
/**
 * Forms module (VDX-F-050): the ARN Form widget (contact form), its entries,
 * the notification e-mail, the spam checks and ARN Utilities → Forms.
 *
 * Files of the module (loaded by autoload() when a hook needs them):
 *   ARNSMESU_Forms             settings, boot, the sender's address hash (this file)
 *   ARNSMESU_Forms_Schema      the entries table
 *   ARNSMESU_Forms_Definition  the form of a message, read from the saved widget settings
 *   ARNSMESU_Forms_Submit      the REST submission: checks, validation, storage
 *   ARNSMESU_Forms_Notify      the notification e-mail
 *   ARNSMESU_Forms_Entries     reading, status, deletion and keeping time of the entries
 *   ARNSMESU_Forms_Privacy     personal data export and erasure
 *   ARNSMESU_Forms_Actions     the admin requests (status, deletion)
 *   ARNSMESU_Forms_Widget      the ARN Form Elementor widget (its markup; assets/js/forms-front.js sends it)
 *   ARNSMESU_Forms_Admin       ARN Utilities → Forms: Entries, Settings
 *   ARNSMESU_Forms_List_Table  the entries list of that screen
 *   ARNSMESU_Forms_Sealed      the placeholder of values ARN Smart Vendix stored encrypted, and the
 *                              notice of forms refused for fields it stores encrypted (4.0.0)
 *
 * The module has no switch: a site without an ARN Form widget pays only for the
 * hooks below, which name the other classes by string so their files load only
 * when a hook runs (a submission, the cron event, the privacy tools, an admin
 * request). Visitor requests write only when a form is sent. The widget is
 * registered by ARNSMESU_Plugin::register_elementor_widgets() while this module
 * runs; Elementor loads its stylesheet and script only on a page that shows it.
 *
 * ARN Smart Vendix keeps its entries in the same table under the same settings
 * keys. While it runs it names "forms" on arnsmesu_pro_takes_over and this
 * module does not start: the forms of this plugin are then drawn and answered
 * by Vendix, with the entries where they are.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms {

	const TOOL = 'forms';

	/** Who may read, change and delete the entries (they hold personal data). */
	const CAP = 'manage_options';

	/** Fired after a message that is not spam was stored: ( int $entry_id, array $entry, array $form ). */
	const ENTRY_SAVED = 'arnsmesu_form_entry_saved';

	/**
	 * admin-post.php actions: status and deletion of entries, sending the notification of an entry again and the
	 * test e-mail of the settings (ARNSMESU_Forms_Actions).
	 */
	const ACTION_ENTRIES   = 'arnsmesu_forms_entries';
	const ACTION_RESEND    = 'arnsmesu_forms_resend';
	const ACTION_TEST_MAIL = 'arnsmesu_forms_test_mail';

	const CRON_CLEANUP = 'arnsmesu_forms_cleanup';

	/** Transient: the cleanup was planned again from the table today (ARNSMESU_Forms_Entries::check_cleanup()). */
	const CLEANUP_CHECKED = 'arnsmesu_forms_cleanup_checked';

	/**
	 * Option (autoloaded, a few forms at most): the forms that refused a message for their fields ARN Smart
	 * Vendix stores encrypted, form key => time of the first refusal (ARNSMESU_Forms_Sealed::note_refused()).
	 */
	const REFUSED_OPTION = 'arnsmesu_forms_refused';

	/** Style and script handle of the ARN Form widget. */
	const HANDLE = 'arnsmesu-forms';

	/** Days a message taken for spam is kept (it is never e-mailed). */
	const SPAM_DAYS = 7;

	/** The rate limit counts the messages of this many seconds. */
	const RATE_WINDOW = 600;

	/* Settings --------------------------------------------------------------- */

	/**
	 * The settings of the module (settings key "forms", the same keys as in ARN
	 * Smart Vendix). "recipient" is the notification address of the widgets that
	 * name none (empty: the Company Data e-mail, else the site admin).
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'recipient'        => '',
			'retention_days'   => 365,
			'ip_hash'          => 1,
			'min_seconds'      => 3,
			'rate_limit'       => 5,
			'duplicate_window' => 1800,
		);
	}

	/**
	 * @param mixed $raw Submitted settings of the module.
	 * @return array
	 */
	public static function sanitize_settings( $raw ) {
		$raw       = is_array( $raw ) ? $raw : array();
		$previous  = self::settings();
		$recipient = isset( $raw['recipient'] ) && is_string( $raw['recipient'] ) ? sanitize_email( $raw['recipient'] ) : '';
		$days      = isset( $raw['retention_days'] ) && is_scalar( $raw['retention_days'] ) ? trim( (string) $raw['retention_days'] ) : '';
		// "0" keeps the entries until they are deleted (spam always goes after SPAM_DAYS); an empty field is the default.
		if ( '0' === $days ) {
			$retention = 0;
		} elseif ( '' === $days ) {
			$retention = 365;
		} else {
			$retention = self::bounded_int( $raw, 'retention_days', 365, 7, 3650 );
		}
		$clean = array(
			'recipient'        => '' !== $recipient && is_email( $recipient ) ? $recipient : '',
			'retention_days'   => $retention,
			'ip_hash'          => ARNSMESU_Tool_UI::flag( $raw, 'ip_hash' ),
			'min_seconds'      => self::bounded_int( $raw, 'min_seconds', 3, 0, 60 ),
			'rate_limit'       => self::bounded_int( $raw, 'rate_limit', 5, 1, 100 ),
			'duplicate_window' => self::bounded_int( $raw, 'duplicate_window', 1800, 0, DAY_IN_SECONDS ),
		);
		// A new keeping time: the cleanup is planned again for it (by ARN Smart Vendix while it runs the forms).
		if ( (int) $previous['retention_days'] !== $clean['retention_days'] && ! ARNSMESU_Pro_Handover::handles( 'forms' ) && ARNSMESU_Forms_Schema::ready() ) {
			ARNSMESU_Forms_Entries::schedule_next( $clean['retention_days'] );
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
	 * An address of the module (the form's REST route) with the current language
	 * of a multilingual site (REQUEST_ARG, ARNSMESU_Multilingual::request_url()):
	 * the request it starts answers in the language of the page it came from.
	 * Unchanged without a language.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function language_url( $url ) {
		return class_exists( 'ARNSMESU_Multilingual' ) ? ARNSMESU_Multilingual::request_url( $url ) : $url;
	}

	/**
	 * Switches a request of the module to the language its address carries
	 * (language_url()), when the site is multilingual.
	 *
	 * @param WP_REST_Request|null $request REST request; null for $_REQUEST.
	 * @return void
	 */
	public static function use_request_language( $request = null ) {
		if ( class_exists( 'ARNSMESU_Multilingual' ) ) {
			ARNSMESU_Multilingual::use_request_language( $request );
		}
	}

	/**
	 * The language a message is sent in, kept with its entry (VDX-D-03): the
	 * page's language that the form's address carries (language_url()), else
	 * the language of the form's post; '' on a site without WPML or Polylang.
	 *
	 * @param array $input   Request fields.
	 * @param int   $post_id Post of the form.
	 * @return string Language code.
	 */
	public static function entry_language( array $input, $post_id ) {
		if ( ! class_exists( 'ARNSMESU_Multilingual' ) || ! ARNSMESU_Multilingual::active() ) {
			return '';
		}
		$arg  = ARNSMESU_Multilingual::REQUEST_ARG;
		$sent = isset( $input[ $arg ] ) && is_string( $input[ $arg ] ) ? ARNSMESU_Multilingual::normalize( $input[ $arg ] ) : '';
		if ( '' !== $sent && in_array( $sent, ARNSMESU_Multilingual::languages(), true ) ) {
			return $sent;
		}
		return ARNSMESU_Multilingual::post_language( $post_id );
	}

	/**
	 * The languages of a multilingual site for the entries screen (VDX-D-03), the
	 * default first: code => name (the language's own name: WPML native_name,
	 * Polylang name) and flag (its address, '' when the plugin has none). Empty
	 * without WPML or Polylang: the screen has no language column then.
	 *
	 * @return array<string,array{name:string,flag:string}>
	 */
	public static function languages() {
		if ( ! class_exists( 'ARNSMESU_Multilingual' ) ) {
			return array();
		}
		$plugin    = ARNSMESU_Multilingual::plugin();
		$wpml      = 'wpml' === $plugin ? (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) : array(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		$languages = array();
		foreach ( ARNSMESU_Multilingual::languages() as $code ) {
			$name = '';
			$flag = '';
			if ( isset( $wpml[ $code ] ) ) {
				$name = isset( $wpml[ $code ]['native_name'] ) ? (string) $wpml[ $code ]['native_name'] : '';
				$flag = isset( $wpml[ $code ]['country_flag_url'] ) ? (string) $wpml[ $code ]['country_flag_url'] : '';
			} elseif ( 'polylang' === $plugin && function_exists( 'PLL' ) && isset( PLL()->model ) ) {
				$object = PLL()->model->get_language( $code );
				$name   = is_object( $object ) && isset( $object->name ) ? (string) $object->name : '';
				$flag   = is_object( $object ) && isset( $object->flag_url ) ? (string) $object->flag_url : '';
			}
			$languages[ $code ] = array(
				'name' => '' !== $name ? $name : strtoupper( $code ),
				'flag' => $flag,
			);
		}
		return $languages;
	}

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

	/* Boot ------------------------------------------------------------------- */

	/**
	 * Hooks of the module (ARNSMESU_Plugin::init_conditional_modules(), init
	 * priority 1). Nothing starts while ARN Smart Vendix runs the forms.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ARNSMESU_Pro_Handover::handles( 'forms' ) ) {
			return;
		}
		spl_autoload_register( array( __CLASS__, 'autoload' ) );

		add_action( 'rest_api_init', array( 'ARNSMESU_Forms_Submit', 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( self::CRON_CLEANUP, array( 'ARNSMESU_Forms_Entries', 'cleanup' ) );

		add_filter( 'wp_privacy_personal_data_exporters', array( 'ARNSMESU_Forms_Privacy', 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( 'ARNSMESU_Forms_Privacy', 'register_eraser' ) );

		if ( is_admin() ) {
			add_action( 'admin_post_' . self::ACTION_ENTRIES, array( 'ARNSMESU_Forms_Actions', 'entries' ) );
			add_action( 'admin_post_' . self::ACTION_RESEND, array( 'ARNSMESU_Forms_Actions', 'resend' ) );
			add_action( 'admin_post_' . self::ACTION_TEST_MAIL, array( 'ARNSMESU_Forms_Actions', 'test_mail' ) );
			if ( ! wp_doing_ajax() ) {
				add_action( 'admin_init', array( 'ARNSMESU_Forms_Schema', 'admin_upgrade' ) );
				// Once a day: a cleanup run dropped while ARN Smart Vendix ran the forms is planned again.
				add_action( 'admin_init', array( 'ARNSMESU_Forms_Entries', 'check_cleanup' ) );
				add_action( 'admin_init', array( 'ARNSMESU_Forms_Privacy', 'policy_text' ) );
				// A form refused messages for its fields ARN Smart Vendix stores encrypted: the editors of its page are told why.
				add_action( 'admin_notices', array( 'ARNSMESU_Forms_Sealed', 'refused_notice' ) );
				// ARN Utilities → Forms (Entries, Settings).
				add_action( 'admin_menu', array( 'ARNSMESU_Forms_Admin', 'menu' ), 20 );
			}
		}
	}

	/**
	 * Registers the widget's stylesheet and script; Elementor loads them only on
	 * a page that shows the widget (get_style_depends(), get_script_depends()).
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/forms-front.css', array(), ARNSMESU_VERSION );
		wp_register_script( self::HANDLE, ARNSMESU_URL . 'assets/js/forms-front.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuForms',
			array(
				'required'   => __( 'This field is required.', 'arn-smart-site-utilities-for-elementor' ),
				'email'      => __( 'Enter a valid email address.', 'arn-smart-site-utilities-for-elementor' ),
				'url'        => __( 'Enter a web address that starts with http:// or https://.', 'arn-smart-site-utilities-for-elementor' ),
				'acceptance' => __( 'Please tick this box to continue.', 'arn-smart-site-utilities-for-elementor' ),
				'invalid'    => __( 'Please check the marked fields.', 'arn-smart-site-utilities-for-elementor' ),
				'failed'     => __( 'Your message could not be sent. Please check your connection and try again.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	/**
	 * Loads a class of the module from its file (class-arnsmesu-forms-<part>.php).
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		if ( 0 !== strpos( $class_name, 'ARNSMESU_Forms_' ) ) {
			return;
		}
		$file = __DIR__ . '/class-' . str_replace( '_', '-', strtolower( $class_name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}

	/* The sender ------------------------------------------------------------- */

	/**
	 * The sender's network address: REMOTE_ADDR, which a site behind a proxy may
	 * replace with the arnsmesu_forms_client_ip filter. Empty when it is not an address.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = (string) apply_filters( 'arnsmesu_forms_client_ip', $ip );
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Keyed hash of the sender's network for the rate limit (rate_network()); the
	 * address itself is never stored. Empty while the "ip_hash" setting is off.
	 *
	 * @return string 64 hex characters or empty.
	 */
	public static function ip_hash() {
		$settings = self::settings();
		$ip       = self::client_ip();
		if ( empty( $settings['ip_hash'] ) || '' === $ip ) {
			return '';
		}
		return ARNSMESU_Site_Key::hash( 'forms-address', self::rate_network( $ip ) );
	}

	/**
	 * What a rate limit counts an address as: an IPv4 address itself, an IPv6 address
	 * as its /64 network. One IPv6 connection gets a whole /64, so a sender could take a
	 * new address for every message and never reach a limit of single addresses. An
	 * IPv4-mapped address (::ffff:203.0.113.9, from a dual-stack socket) is its IPv4
	 * address: every IPv4 sender would otherwise share the network ::/64.
	 *
	 * @param string $ip Network address.
	 * @return string
	 */
	public static function rate_network( $ip ) {
		$ip     = (string) $ip;
		$binary = false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $ip ) : false;
		if ( false === $binary || 16 !== strlen( $binary ) ) {
			return $ip;
		}
		if ( str_repeat( "\0", 10 ) . "\xff\xff" === substr( $binary, 0, 12 ) ) {
			return inet_ntop( substr( $binary, 12 ) );
		}
		return inet_ntop( substr( $binary, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
	}
}
