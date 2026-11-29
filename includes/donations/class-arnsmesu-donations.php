<?php
/**
 * Donations (4.0.0-e, bilet-e/ONERI.md K21–K25, K41, K42): one campaign with a goal and an end,
 * one-off donations with suggested and free amounts, anonymous gifts, numbered e-mail receipts
 * with a printable receipt page, donations recorded by hand, the campaign totals and the personal
 * data tools.
 *
 * The module is a site-type module (ARNSMESU_Admin::SITE_MODULES, key "donations"): the plugin
 * loads its classes from class-files.php and calls boot() on every request (init 1). Settings
 * live in arnsmesu_settings[donations] (scope smart_features, defaults in settings-defaults.php).
 *
 * While ARN Smart Vendix runs its own donations module (handover area "donations",
 * ARNSMESU_Pro_Handover::handles()), this copy starts nothing: Vendix takes the campaigns over
 * under its own post type, keeps the same tables, receipt numbers, payment kind and receipt
 * links, runs its own job, and draws this plugin's widget
 * and shortcode under their names. Otherwise these are registered whether the module is on or
 * off: the capability arnvx_manage_donations for administrators, the personal data tools and the
 * retention job, the payment kind "donation" and its events (a donation that waits for its
 * payment still finishes), the receipt page of an e-mail link and the Donations screen;
 * everything else only while it is on: the campaign type and its one-campaign rule, the
 * donation form and its REST route, the campaign editor.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations {

	/** Key of the module settings in the arnsmesu_settings option. */
	const TOOL = 'donations';

	/** Who manages the campaign and the donations (administrators have it through grant_cap()). */
	const CAP = 'arnvx_manage_donations';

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
		$module = self::settings( $settings );
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_cap' ), 10, 1 );
		ARNSMESU_Donations_Privacy::register();
		// Personal data past its retention period is erased after the module is switched off too.
		ARNSMESU_Donations_Retention::init( $module );
		// A donation that waits for its payment still finishes: paid, failed, cancelled or refunded.
		if ( class_exists( 'WooCommerce', false ) ) {
			ARNSMESU_Donations_Payments::init( self::enabled( $settings ) );
		}
		if ( is_admin() ) {
			ARNSMESU_Donations_Admin::init();
		} else {
			// The receipt link of an e-mail keeps working while the module is off.
			ARNSMESU_Donations_Receipts::init_page();
		}
		// Undo setup keeps a sample campaign that received donations (also once the module is switched off).
		add_filter( 'arnsmesu/setup/keep_post', array( 'ARNSMESU_Donations_Demo', 'keep_post' ), 10, 3 );
		if ( ! self::enabled( $settings ) ) {
			// A page that kept the shortcode shows nothing rather than the raw tag.
			add_shortcode( ARNSMESU_Donations_Form::SHORTCODE, '__return_empty_string' );
			return;
		}
		add_action( 'init', array( 'ARNSMESU_Donations_Post_Types', 'register' ) );
		add_filter( 'wp_insert_post_data', array( 'ARNSMESU_Donations_Post_Types', 'one_campaign' ), 10, 2 );
		add_action( 'rest_api_init', array( 'ARNSMESU_Donations_Rest', 'register_routes' ) );
		if ( is_admin() ) {
			ARNSMESU_Donations_Post_Types::admin_init();
			ARNSMESU_Donations_Editor::init();
			add_action( 'admin_init', array( 'ARNSMESU_Donations_Schema', 'admin_upgrade' ) );
		} else {
			ARNSMESU_Donations_Form::init();
		}
	}

	/**
	 * The "ARN Donation Form" Elementor widget, while the module runs here. It goes with the
	 * module's own handover area ("donations"), not with "widgets_400": ARN Smart Vendix draws it
	 * under this name only while its donations module runs.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register_widgets( $widgets_manager ) {
		if ( ! self::runs_here() ) {
			return;
		}
		// The widget base is loaded at this point (ARNSMESU_Plugin::register_elementor_widgets()).
		require_once __DIR__ . '/widgets/class-arnsmesu-elementor-donation-form.php';
		$widgets_manager->register( new ARNSMESU_Elementor_Donation_Form() );
	}

	/**
	 * Widgets of the module for the dashboard count: the form widget while the module runs here.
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
	 * Whether this copy runs the module now: switched on and not run by ARN Smart Vendix.
	 *
	 * @return bool
	 */
	public static function runs_here() {
		return self::enabled( ARNSMESU_Admin::get_settings() ) && ! ARNSMESU_Pro_Handover::handles( self::TOOL );
	}

	/**
	 * The defaults of arnsmesu_settings['donations'] (the settings schema reads them).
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
	 * Whether the current user manages donations.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::CAP ) || current_user_can( 'manage_options' );
	}

	/**
	 * user_has_cap: administrators (manage_options) manage donations without a role change; a
	 * role plugin may give arnvx_manage_donations to other roles.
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
	 * The currency of new donations (the store's; '' without a store).
	 *
	 * @return string
	 */
	public static function currency() {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
	}
}
