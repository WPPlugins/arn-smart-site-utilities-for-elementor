<?php
/**
 * Education (4.0.0-e, bilet-e/ONERI.md K30, K31, K41, K42): courses and their intakes (dates and
 * one price), instructors, the course page with its details, the filtered course catalogue, the
 * "Apply" link to the course application form (an ARN Form), single-price enrolment in a course
 * or an intake through the sale service, the Education screen and the personal data tools.
 *
 * The module is a site-type module (ARNSMESU_Admin::SITE_MODULES, key "education"): the plugin
 * loads its classes from class-files.php and calls boot() on every request (init 1). Settings
 * live in arnsmesu_settings[education] (scope smart_features, defaults in settings-defaults.php).
 *
 * While ARN Smart Vendix runs its own education module (handover area "education",
 * ARNSMESU_Pro_Handover::handles()), this copy starts nothing: Vendix takes the courses,
 * instructors and their terms over under its own post types and taxonomies, keeps the same
 * tables and payment kind, runs its own job, and draws this plugin's widgets and shortcodes under
 * their names. Otherwise these are registered whether the module is on or off: the capability
 * arnvx_manage_education for administrators, the personal data tools and the retention job, the
 * payment kind "course" and its events (an enrolment that waits for its payment still finishes)
 * and the Education screen; everything else only while it is on: the course and instructor types
 * and the taxonomies, the course page, the catalogue and the instructors, the enrolment form and
 * the edit boxes.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education {

	/** Key of the module settings in the arnsmesu_settings option. */
	const TOOL = 'education';

	/** Who manages courses, intakes and enrolments (administrators have it through grant_cap()). */
	const CAP = 'arnvx_manage_education';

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
		$on = self::enabled( $settings );
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_cap' ), 10, 1 );
		ARNSMESU_Education_Privacy::register();
		// Personal data past its retention period is erased after the module is switched off too.
		ARNSMESU_Education_Retention::init( self::settings( $settings ) );
		// An enrolment that waits for its payment still finishes: paid, failed, cancelled or refunded.
		if ( class_exists( 'WooCommerce', false ) ) {
			ARNSMESU_Education_Payments::init( $on );
		}
		if ( is_admin() ) {
			ARNSMESU_Education_Admin::init();
		}
		// Undo setup of the trial lesson step (an apply may switch this module on in the same run).
		ARNSMESU_Education_Trial::register();
		// Undo setup keeps a sample course that people joined (also once the module is switched off).
		add_filter( 'arnsmesu/setup/keep_post', array( 'ARNSMESU_Education_Demo', 'keep_post' ), 10, 3 );
		if ( ! $on ) {
			// A page that kept a shortcode shows nothing rather than the raw tag.
			add_shortcode( ARNSMESU_Education_Catalog::SHORTCODE, '__return_empty_string' );
			add_shortcode( ARNSMESU_Education_Instructors::SHORTCODE, '__return_empty_string' );
			return;
		}
		add_action( 'init', array( 'ARNSMESU_Education_Post_Types', 'register' ) );
		// The enrolment form posts to admin-post.php (an admin request), signed in or not.
		add_action( 'admin_post_' . ARNSMESU_Education_Front::ACTION, array( 'ARNSMESU_Education_Front', 'handle_enrol' ) );
		add_action( 'admin_post_nopriv_' . ARNSMESU_Education_Front::ACTION, array( 'ARNSMESU_Education_Front', 'handle_enrol' ) );
		if ( is_admin() ) {
			ARNSMESU_Education_Editor::init();
			ARNSMESU_Education_Trial::admin_init();
			add_action( 'admin_init', array( 'ARNSMESU_Education_Schema', 'admin_upgrade' ) );
		} else {
			ARNSMESU_Education_Front::init();
			ARNSMESU_Education_Catalog::init();
			ARNSMESU_Education_Instructors::init();
			// The trial lesson after the course box.
			ARNSMESU_Education_Trial::init();
		}
	}

	/**
	 * The "ARN Course Catalog" and "ARN Instructors" Elementor widgets, while the module runs
	 * here. They go with the module's own handover area ("education"), not with "widgets_400":
	 * ARN Smart Vendix draws them under these names only while its education module runs.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register_widgets( $widgets_manager ) {
		if ( ! self::runs_here() ) {
			return;
		}
		// The widget base is loaded at this point (ARNSMESU_Plugin::register_elementor_widgets()).
		require_once __DIR__ . '/widgets/class-arnsmesu-elementor-course-catalog.php';
		require_once __DIR__ . '/widgets/class-arnsmesu-elementor-instructors.php';
		$widgets_manager->register( new ARNSMESU_Elementor_Course_Catalog() );
		$widgets_manager->register( new ARNSMESU_Elementor_Instructors() );
	}

	/**
	 * Widgets of the module for the dashboard count: the two widgets while the module runs here.
	 *
	 * @return int
	 */
	public static function widget_count() {
		return self::runs_here() ? 2 : 0;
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
	 * Whether this copy runs the module now: switched on and not run by ARN Smart Vendix.
	 *
	 * @return bool
	 */
	public static function runs_here() {
		return self::enabled( ARNSMESU_Admin::get_settings() ) && ! ARNSMESU_Pro_Handover::handles( self::TOOL );
	}

	/**
	 * The defaults of arnsmesu_settings['education'] (the settings schema reads them).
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
	 * Whether the current user manages education.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::CAP ) || current_user_can( 'manage_options' );
	}

	/**
	 * user_has_cap: administrators (manage_options) manage education without a role change; a
	 * role plugin may give arnvx_manage_education to other roles.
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
	 * Money for people, in the store currency when WooCommerce is there (plain text, no HTML).
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency code ('' for the store's).
	 * @return string
	 */
	public static function money( $amount, $currency = '' ) {
		$amount = (float) $amount;
		if ( function_exists( 'wc_price' ) ) {
			$args = '' !== $currency ? array( 'currency' => $currency ) : array();
			return html_entity_decode( wp_strip_all_tags( wc_price( $amount, $args ) ), ENT_QUOTES, 'UTF-8' );
		}
		return number_format_i18n( $amount, 2 ) . ( '' !== $currency ? ' ' . $currency : '' );
	}

	/**
	 * Decimals of money amounts (the store's, else 2).
	 *
	 * @return int
	 */
	public static function decimals() {
		return function_exists( 'wc_get_price_decimals' ) ? max( 0, min( 4, (int) wc_get_price_decimals() ) ) : 2;
	}

	/**
	 * The currency of new enrolments (the store's; '' without a store).
	 *
	 * @return string
	 */
	public static function currency() {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
	}

	/**
	 * The current time as a MySQL UTC datetime.
	 *
	 * @return string
	 */
	public static function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
