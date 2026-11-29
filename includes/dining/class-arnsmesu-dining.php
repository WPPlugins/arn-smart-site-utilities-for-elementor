<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a, f1b, f2a): a restaurant or cafe menu made of
 * WooCommerce products — menus and sections, allergens and diets, option groups with extras
 * and a note per dish, the menu page (shortcode and Elementor widget) with filters, a print
 * view and schema.org Menu data; ordering hours with a pickup time at checkout, a delivery
 * minimum and a switch that pauses orders (ARNSMESU_Dining_Hours, _Pickup, _Orders); the
 * kitchen's list of menu orders with a tone for new ones, an 80 mm receipt and "Complete"
 * (ARNSMESU_Dining_Order_List); the one QR code of the menu, which holds a fixed address of the
 * site (ARNSMESU_Dining_Qr); Products → Import menu, which adds new dishes from a menu CSV file and
 * menus from the product categories (ARNSMESU_Dining_Import).
 *
 * Data (the same keys as ARN Smart Vendix, so a site that moves on keeps everything in place):
 * the taxonomies arnvx_menu, arnvx_allergen and arnvx_diet of products with their term meta
 * (ARNSMESU_Dining_Terms), the product meta _arnvx_dn_options and _arnvx_dn_may_contain
 * (ARNSMESU_Dining_Options) and the cart line data arnvx_dn (ARNSMESU_Dining_Cart).
 *
 * Settings: arnsmesu_settings['dining'] (default_settings()), saved from Smart Features → Menu
 * & Orders through ARNSMESU_Dining_Admin::sanitize().
 *
 * Boot: the module is the "dining" site-type module of ARNSMESU_Admin::SITE_MODULES. The plugin
 * loads its classes from class-files.php and ARNSMESU_Plugin::init_conditional_modules() calls
 * boot() on init priority 1. boot() always adds the cron event that removes the files left by
 * checks of the menu import (ARNSMESU_Dining_Import::hooks()). While ARN Smart Vendix does not
 * run the module ("dining" on arnsmesu_pro_takes_over), boot() always adds the shortcode (empty
 * while the module is off)
 * and, with WooCommerce active, the cart prices of lines that carry options; while the switch
 * is on and WooCommerce is active it starts the rest (taxonomies, product tab, menu page,
 * routes, front end) and fires arnsmesu/dining/boot. boot() may be called again in the same
 * request with new settings (the setup wizard turning the module on); the parts then start
 * once.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining {

	/** Settings key and handover area. */
	const KEY = 'dining';

	/** @var bool Whether boot() ran. */
	private static $booted = false;

	/** @var bool Whether the parts of the running module were started. */
	private static $started = false;

	/** @var array|null Settings of this request (settings()). */
	private static $settings = null;

	/* Boot -------------------------------------------------------------------- */

	/**
	 * Starts the module (init priority 1).
	 *
	 * @param array $settings The plugin's settings (ARNSMESU_Admin::get_settings()).
	 * @return void
	 */
	public static function boot( array $settings ) {
		$saved          = isset( $settings[ self::KEY ] ) && is_array( $settings[ self::KEY ] ) ? $settings[ self::KEY ] : array();
		self::$settings = self::with_defaults( $saved );

		// The files left by checks of the menu import are removed also while ARN Smart Vendix runs the module.
		ARNSMESU_Dining_Import::hooks();

		if ( ARNSMESU_Pro_Handover::handles( self::KEY ) ) {
			return;
		}

		if ( ! self::$booted ) {
			self::$booted = true;
			add_action( 'add_option_' . ARNSMESU_Admin::OPTION_KEY, array( __CLASS__, 'settings_saved' ) );
			add_action( 'update_option_' . ARNSMESU_Admin::OPTION_KEY, array( __CLASS__, 'settings_saved' ) );
			ARNSMESU_Dining_Front::boot();
			if ( self::woo_active() ) {
				// Lines that carry options keep their server price also while the module is off.
				ARNSMESU_Dining_Cart::boot();
			}
		}

		if ( self::$started || ! self::enabled() ) {
			return;
		}
		self::$started = true;
		ARNSMESU_Dining_Terms::boot();
		ARNSMESU_Dining_Options::boot();
		ARNSMESU_Dining_Rest::boot();
		ARNSMESU_Dining_Orders::boot();
		ARNSMESU_Dining_Pickup::boot();
		ARNSMESU_Dining_Qr::boot();
		ARNSMESU_Dining_Front::start();
		if ( is_admin() ) {
			ARNSMESU_Dining_Product::boot();
			ARNSMESU_Dining_Menu_Admin::boot();
			ARNSMESU_Dining_Order_List::boot();
			ARNSMESU_Dining_Import::boot();
		}

		/**
		 * The Menu & Orders module runs: later waves and other code add their hooks here.
		 */
		do_action( 'arnsmesu/dining/boot' );
	}

	/**
	 * Whether boot() ran in this request.
	 *
	 * @return bool
	 */
	public static function booted() {
		return self::$booted;
	}

	/* Elementor widgets -------------------------------------------------------- */

	/**
	 * Registers the Menu widget (ARNSMESU_Plugin::register_elementor_widgets(), after Elementor
	 * and the plugin's widget base are loaded) while the switch is on and ARN Smart Vendix does
	 * not run the module. Without WooCommerce the widget shows its empty state.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register_widgets( $widgets_manager ) {
		if ( ! self::switched_on() || ! class_exists( 'ARNSMESU_Elementor_Widget_Base', false ) ) {
			return;
		}
		require_once __DIR__ . '/widgets/class-arnsmesu-dining-widget-menu.php';
		$widgets_manager->register( new ARNSMESU_Dining_Widget_Menu() );
	}

	/**
	 * The number of widgets register_widgets() registers in this request (the dashboard's
	 * widget count), without loading the widget class.
	 *
	 * @return int
	 */
	public static function widget_count() {
		return self::switched_on() ? 1 : 0;
	}

	/* Settings ---------------------------------------------------------------- */

	/**
	 * The default of arnsmesu_settings['dining'].
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'enabled'         => 0,
			// Shown under every menu; the site owner edits it. Empty: no notice.
			'allergen_notice' => __( 'Please tell our staff about any allergies before you order. Dishes are prepared in a kitchen that handles all major allergens.', 'arn-smart-site-utilities-for-elementor' ),
			// A note per dish ("no onions") in the cart.
			'notes'           => 1,
			'note_max'        => 140,
			// Option groups and extras of the dishes.
			'options'         => 1,
			// The page that shows the menu (0: none chosen).
			'menu_page'       => 0,
			// "Print menu" link and print view.
			'print'           => 1,
			// Ordering hours: ISO weekday => up to two ranges (from, to); none: orders at any time.
			'hours'           => array(),
			// Y-m-d dates the store is closed.
			'closed_dates'    => array(),
			// Minutes the kitchen needs before the first pickup time.
			'prep_minutes'    => 20,
			// Days after today a pickup time may be chosen for.
			'days_ahead'      => 2,
			// Smallest subtotal of a delivery order with dishes of the menu ("0": none).
			'min_delivery'    => '0',
		);
	}

	/**
	 * Saved values over the defaults; keys the defaults do not have are left out.
	 *
	 * @param array $saved Saved values.
	 * @return array
	 */
	private static function with_defaults( array $saved ) {
		$defaults = self::default_settings();
		return array_merge( $defaults, array_intersect_key( $saved, $defaults ) );
	}

	/**
	 * Settings of the module: the saved values over the defaults (memoised).
	 *
	 * @return array
	 */
	public static function settings() {
		if ( null === self::$settings ) {
			$all            = ARNSMESU_Admin::get_settings();
			self::$settings = self::with_defaults( isset( $all[ self::KEY ] ) && is_array( $all[ self::KEY ] ) ? $all[ self::KEY ] : array() );
		}
		return self::$settings;
	}

	/**
	 * After the plugin's settings were saved: the next read takes the new values.
	 *
	 * @return void
	 */
	public static function settings_saved() {
		self::$settings = null;
	}

	/**
	 * Whether WooCommerce is active (the dishes are its products).
	 *
	 * @return bool
	 */
	public static function woo_active() {
		return class_exists( 'WooCommerce', false );
	}

	/**
	 * Whether the module's switch is on and ARN Smart Vendix does not run the module; the
	 * widget and the shortcode then print the menu, or their empty state without WooCommerce.
	 *
	 * @return bool
	 */
	public static function switched_on() {
		$settings = self::settings();
		return ! empty( $settings['enabled'] ) && ! ARNSMESU_Pro_Handover::handles( self::KEY );
	}

	/**
	 * Whether the module runs: its switch is on, WooCommerce is active and ARN Smart Vendix
	 * does not run the module.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return self::switched_on() && self::woo_active();
	}

	/**
	 * A setting of the module.
	 *
	 * @param string $key Key of default_settings().
	 * @return mixed
	 */
	public static function setting( $key ) {
		$settings = self::settings();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/* Shared values ------------------------------------------------------------ */

	/**
	 * The REST namespace of the module's routes (routes under /dining/…).
	 *
	 * @return string
	 */
	public static function rest_namespace() {
		return 'arnsmesu/v1';
	}

	/**
	 * Address of a file of the plugin's assets folder.
	 *
	 * @param string $file Path inside assets/, e.g. js/dining.js.
	 * @return string
	 */
	public static function asset_url( $file ) {
		return ARNSMESU_URL . 'assets/' . ltrim( $file, '/' );
	}

	/**
	 * A text cut to a number of characters (multibyte safe).
	 *
	 * @param string $text   Text.
	 * @param int    $length Most characters.
	 * @return string
	 */
	public static function cut( $text, $length ) {
		$text = (string) $text;
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
	}
}
