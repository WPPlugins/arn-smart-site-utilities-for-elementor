<?php
/**
 * Bookings module (Free): start-up.
 *
 * Called on every request by the site-type module loader (ARNSMESU_Admin::SITE_MODULES,
 * ARNSMESU_Plugin::init_conditional_modules()). The demo installer of the setup wizard
 * (ARNSMESU_Setup_Demo) gets its wp-admin hooks first, on every request, as the listings
 * module gives them, and the post types of the travel demos' unit and tour pages
 * (ARNSMESU_Bookings_Unit_Posts). While ARN Smart Vendix runs its own bookings module (handover area
 * "bookings") this copy starts nothing else: Vendix keeps the same tables. Otherwise the
 * personal data tools and the retention job, the setup wizard's hooks and
 * the Appointments screen are registered whether the module is on or off; the
 * booking form, its REST routes, the e-mails, the visitor's appointment page, the
 * payment kind and the jobs only while it is on.
 *
 * Settings live in arnsmesu_settings[bookings] (scope smart_features, defaults in
 * settings-defaults.php).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings {

	/**
	 * Starts the module.
	 *
	 * @param array $settings Plugin settings.
	 */
	public static function boot( array $settings ) {
		// The demo installer's hooks (Undo setup of a demo, the "Demo images" screen), as the listings
		// module registers them (ARNSMESU_Listings_Demo::boot()), so a copy without that module keeps
		// them; register() adds them once. The shared Free bootstrap may take this over later.
		ARNSMESU_Setup_Demo::register();
		// The unit and tour pages of the travel demos stay reachable while ARN Smart Vendix runs the module.
		ARNSMESU_Bookings_Unit_Posts::init();
		if ( ARNSMESU_Pro_Handover::handles( 'bookings' ) ) {
			return;
		}
		ARNSMESU_Bookings_Privacy::register();
		// Data past its retention period is erased after the module is switched off too.
		ARNSMESU_Bookings_Retention::init( self::settings( $settings ) );
		// The setup wizard may switch the module on in the same request that writes its demo rows.
		ARNSMESU_Setup_Wizard_Bookings::register();
		// Undo setup keeps a sample unit or tour page somebody booked through (also once the module is switched off).
		add_filter( 'arnsmesu/setup/keep_post', array( 'ARNSMESU_Bookings_Demo_Travel', 'keep_post' ), 10, 3 );
		// The Appointments screen works while the module is off, so services and hours can be set up first.
		if ( is_admin() ) {
			ARNSMESU_Bookings_Admin::init();
		}
		if ( ! self::enabled( $settings ) ) {
			// A page that kept the booking shortcode shows nothing rather than the raw tag.
			add_shortcode( ARNSMESU_Bookings_Front::SHORTCODE, '__return_empty_string' );
			return;
		}
		$module = self::settings( $settings );
		add_action( ARNSMESU_Bookings_Classes::HOOK, array( 'ARNSMESU_Bookings_Classes', 'run_from_cron' ) );
		ARNSMESU_Bookings_Emails::init( $module );
		// A priced service is paid once through the single-price sale service (WooCommerce sites).
		ARNSMESU_Bookings_Payments::init();
		// The visitor's booking: REST routes, the [arnsmesu_booking] shortcode; the widget comes with register_widgets().
		add_action( 'rest_api_init', array( 'ARNSMESU_Bookings_Rest', 'register_routes' ) );
		ARNSMESU_Bookings_Front::init();
		// The class timetable: its spaces route and its assets; its widget comes with register_widgets().
		ARNSMESU_Bookings_Timetable::init();
		// Stays and rentals: their routes and assets; their four widgets come with register_widgets().
		ARNSMESU_Bookings_Stay_Front::init();
		// Transfers: their routes and assets; their widget comes with register_widgets().
		ARNSMESU_Bookings_Transfer_Front::init();
		if ( ! is_admin() ) {
			ARNSMESU_Bookings_Manage::init( $module );
		}
		if ( is_admin() ) {
			add_action( 'admin_init', array( 'ARNSMESU_Bookings_Schema', 'admin_upgrade' ) );
			add_action( 'admin_init', array( 'ARNSMESU_Bookings_Classes', 'schedule' ) );
		}
	}

	/**
	 * The "ARN Appointment Booking" and "ARN Class Timetable" Elementor widgets, the four
	 * stay widgets (ARNSMESU_Bookings_Stay_Front::WIDGETS) and the transfer widget
	 * (ARNSMESU_Bookings_Transfer_Front::WIDGETS), while the module runs here. They
	 * go with the module's own handover area ("bookings"), not with "widgets_400": ARN Smart
	 * Vendix draws them under these names only while its bookings module runs, so with that
	 * module off they stay this plugin's.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 */
	public static function register_widgets( $widgets_manager ) {
		if ( ! self::runs_here() ) {
			return;
		}
		// The widget base is loaded at this point (ARNSMESU_Plugin::register_elementor_widgets()).
		require_once __DIR__ . '/class-arnsmesu-elementor-booking.php';
		require_once __DIR__ . '/class-arnsmesu-elementor-booking-timetable.php';
		$widgets_manager->register( new ARNSMESU_Elementor_Booking() );
		$widgets_manager->register( new ARNSMESU_Elementor_Booking_Timetable() );
		ARNSMESU_Bookings_Stay_Front::register_widgets( $widgets_manager );
		ARNSMESU_Bookings_Transfer_Front::register_widgets( $widgets_manager );
	}

	/**
	 * Widgets of the module for the dashboard count: the booking, timetable, stay and transfer widgets while the module is on.
	 *
	 * @return int
	 */
	public static function widget_count() {
		return self::enabled( ARNSMESU_Admin::get_settings() ) ? 2 + count( ARNSMESU_Bookings_Stay_Front::WIDGETS ) + count( ARNSMESU_Bookings_Transfer_Front::WIDGETS ) : 0;
	}

	/**
	 * Whether the module is switched on.
	 *
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	public static function enabled( array $settings ) {
		return ! empty( $settings['bookings']['enabled'] );
	}

	/**
	 * Whether this copy runs the module now: switched on and not run by ARN Smart Vendix.
	 *
	 * @return bool
	 */
	public static function runs_here() {
		return self::enabled( ARNSMESU_Admin::get_settings() ) && ! ARNSMESU_Pro_Handover::handles( 'bookings' );
	}

	/**
	 * Defaults of arnsmesu_settings[bookings] (the settings schema reads them).
	 *
	 * @return array
	 */
	public static function default_settings() {
		return require __DIR__ . '/settings-defaults.php';
	}

	/**
	 * Settings of the module merged over their defaults.
	 *
	 * @param array $settings Plugin settings.
	 * @return array
	 */
	public static function settings( array $settings ) {
		$defaults = self::default_settings();
		$saved    = isset( $settings['bookings'] ) && is_array( $settings['bookings'] ) ? $settings['bookings'] : array();
		return array_merge( $defaults, array_intersect_key( $saved, $defaults ) );
	}
}
