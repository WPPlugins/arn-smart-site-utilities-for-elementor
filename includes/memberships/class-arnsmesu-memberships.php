<?php
/**
 * Memberships (4.0.0-e, bilet-e/ONERI.md K26, K27, K41, K42): member sign-up with WordPress's own
 * accounts and profile, one plan paid once for a set time (or free, or without an end) and pages
 * that only members read.
 *
 * The module is a site-type module (ARNSMESU_Admin::SITE_MODULES, key "memberships"): the plugin
 * loads its classes from class-files.php and calls boot() on every request (init 1). Settings
 * live in arnsmesu_settings[memberships] (scope smart_features, defaults in settings-defaults.php).
 *
 * While ARN Smart Vendix runs its own memberships module (handover area "memberships",
 * ARNSMESU_Pro_Handover::handles()), this copy starts nothing: Vendix takes the plans over
 * under its own post type, keeps the same tables, members-only rules and payment kind, runs its
 * own job, and draws this plugin's widget and
 * shortcode under their names. Otherwise these are registered whether the module is on or off:
 * the capability arnvx_manage_members for administrators, the personal data tools and the
 * retention job, the payment kind "membership" and its events (a membership that waits for its
 * payment still starts), the Memberships screen, the list of members-only posts kept in step with
 * their rule meta, and the members-only gate while any post still has a rule (switching the module
 * off opens no members-only content); everything else only
 * while it is on: the plan type and its one-plan rule, the sign-up and its widget, the
 * members-only box on the edit screens.
 *
 * Membership check: has_access( $user_id ). A plan rule of ARN Smart Vendix (members of some
 * plans) counts as "members" here.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships {

	/** Key of the module settings in the arnsmesu_settings option. */
	const TOOL = 'memberships';

	/** Who manages the plan and the members (administrators have it through grant_cap()). */
	const CAP = 'arnvx_manage_members';

	/** Style handle of the front end (the sign-up and the members-only box). */
	const STYLE = 'arnsmesu-memberships';

	/**
	 * Starts the module (ARNSMESU_Plugin::init_conditional_modules()).
	 *
	 * @param array $settings The settings of the plugin (ARNSMESU_Admin::get_settings()).
	 * @return void
	 */
	public static function boot( array $settings ) {
		if ( ARNSMESU_Pro_Handover::handles( self::TOOL ) ) {
			return;
		}
		$module  = self::settings( $settings );
		$enabled = self::enabled( $settings );
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_cap' ), 10, 1 );
		ARNSMESU_Memberships_Privacy::register();
		// Personal data past its retention period is erased after the module is switched off too.
		ARNSMESU_Memberships_Retention::init( $module );
		// A membership that waits for its payment still starts: paid, cancelled or refunded.
		if ( class_exists( 'WooCommerce', false ) ) {
			ARNSMESU_Memberships_Payments::init( $enabled );
		}
		if ( is_admin() ) {
			ARNSMESU_Memberships_Admin::init();
		}
		// The list of members-only posts follows their rule meta however it is written.
		ARNSMESU_Memberships_Access::meta_hooks();
		// Members-only content stays closed while a post has a rule, also with the module off.
		if ( $enabled || ARNSMESU_Memberships_Access::restricted() ) {
			ARNSMESU_Memberships_Access::init();
		}
		if ( ! $enabled ) {
			// A page that kept the shortcode shows nothing rather than the raw tag.
			add_shortcode( ARNSMESU_Memberships_Signup::SHORTCODE, '__return_empty_string' );
			return;
		}
		add_action( 'init', array( 'ARNSMESU_Memberships_Plans', 'register' ) );
		add_filter( 'wp_insert_post_data', array( 'ARNSMESU_Memberships_Plans', 'one_plan' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_style' ), 5 );
		ARNSMESU_Memberships_Signup::init();
		if ( is_admin() ) {
			ARNSMESU_Memberships_Plans::admin_init();
			ARNSMESU_Memberships_Access::admin_init();
			add_action( 'admin_init', array( 'ARNSMESU_Memberships_Schema', 'admin_upgrade' ) );
		}
	}

	/**
	 * The "ARN Member Sign-up" Elementor widget, while the module runs here. It goes with the
	 * module's own handover area ("memberships"): ARN Smart Vendix draws it under this name only
	 * while its memberships module runs.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register_widgets( $widgets_manager ) {
		if ( ! self::runs_here() ) {
			return;
		}
		// The widget base is loaded at this point (ARNSMESU_Plugin::register_elementor_widgets()).
		require_once __DIR__ . '/widgets/class-arnsmesu-elementor-member-signup.php';
		$widgets_manager->register( new ARNSMESU_Elementor_Member_Signup() );
	}

	/**
	 * Widgets of the module for the dashboard count: the sign-up widget while the module runs here.
	 *
	 * @return int
	 */
	public static function widget_count() {
		return self::runs_here() ? 1 : 0;
	}

	/**
	 * Whether the module is switched on.
	 *
	 * @param array $settings The settings of the plugin.
	 * @return bool
	 */
	public static function enabled( array $settings ) {
		return ! empty( $settings[ self::TOOL ]['enabled'] );
	}

	/**
	 * Whether the module is switched on now (the saved settings).
	 *
	 * @return bool
	 */
	public static function is_on() {
		return self::enabled( ARNSMESU_Admin::get_settings() );
	}

	/**
	 * Whether this copy runs the module now: switched on and not run by ARN Smart Vendix.
	 *
	 * @return bool
	 */
	public static function runs_here() {
		return self::is_on() && ! ARNSMESU_Pro_Handover::handles( self::TOOL );
	}

	/**
	 * The defaults of arnsmesu_settings['memberships'] (the settings schema reads them).
	 *
	 * @return array
	 */
	public static function default_settings() {
		return require __DIR__ . '/settings-defaults.php';
	}

	/**
	 * Settings of the module merged over their defaults.
	 *
	 * @param array|null $settings The settings of the plugin (null reads them).
	 * @return array
	 */
	public static function settings( $settings = null ) {
		$settings = is_array( $settings ) ? $settings : ARNSMESU_Admin::get_settings();
		$defaults = self::default_settings();
		$saved    = isset( $settings[ self::TOOL ] ) && is_array( $settings[ self::TOOL ] ) ? $settings[ self::TOOL ] : array();
		return array_merge( $defaults, array_intersect_key( $saved, $defaults ) );
	}

	/**
	 * Whether an account has a membership that gives access now: an active one before its end, or
	 * one in the grace period of a plan that renews in ARN Smart Vendix.
	 *
	 * @param int $user_id Account (0: nobody).
	 * @return bool
	 */
	public static function has_access( $user_id ) {
		$user_id = absint( $user_id );
		$access  = false;
		if ( $user_id ) {
			foreach ( ARNSMESU_Memberships_Members::for_user( $user_id ) as $row ) {
				if ( ARNSMESU_Memberships_Members::gives_access( $row ) ) {
					$access = true;
					break;
				}
			}
		}

		/**
		 * Whether an account has a membership that gives access now.
		 *
		 * @since 4.0.0
		 *
		 * @param bool $access  The memberships' answer.
		 * @param int  $user_id Account.
		 */
		return (bool) apply_filters( 'arnsmesu/memberships/has_access', $access, $user_id );
	}

	/**
	 * Whether the current user manages members.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::CAP ) || current_user_can( 'manage_options' );
	}

	/**
	 * user_has_cap: administrators (manage_options) manage members without a role change; a role
	 * plugin may give arnvx_manage_members to other roles.
	 *
	 * @param array $allcaps Capabilities of the user.
	 * @return array
	 */
	public static function grant_cap( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::CAP ] = true;
		}
		return $allcaps;
	}

	/**
	 * The address of the sign-up page (the setting), '' without one.
	 *
	 * @return string
	 */
	public static function join_url() {
		$page = absint( self::settings()['join_page'] );
		if ( ! $page || 'publish' !== get_post_status( $page ) ) {
			return '';
		}
		$url = get_permalink( ARNSMESU_Multilingual::object_id( $page, 'page' ) );
		return $url ? (string) $url : '';
	}

	/**
	 * wp_enqueue_scripts (5): the front-end stylesheet, enqueued by the parts that print.
	 *
	 * @return void
	 */
	public static function register_style() {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style( self::STYLE, ARNSMESU_URL . 'assets/css/memberships-front.css', array(), ARNSMESU_VERSION );
		}
	}

	/**
	 * Enqueues the front-end stylesheet.
	 *
	 * @return void
	 */
	public static function enqueue_style() {
		self::register_style();
		wp_enqueue_style( self::STYLE );
	}

	/**
	 * Money for people, in the store currency when WooCommerce is there (plain text, no HTML).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		$amount = (float) $amount;
		if ( function_exists( 'wc_price' ) ) {
			return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
		}
		return number_format_i18n( $amount, 2 );
	}

	/**
	 * A UTC time for people, in the site's time zone ('' for none).
	 *
	 * @param string $utc  UTC "Y-m-d H:i:s".
	 * @param bool   $time With the time of day.
	 * @return string
	 */
	public static function date( $utc, $time = false ) {
		if ( '' === (string) $utc ) {
			return '';
		}
		$stamp = strtotime( $utc . ' UTC' );
		return $stamp ? wp_date( $time ? get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) : get_option( 'date_format' ), $stamp ) : '';
	}
}
