<?php
/**
 * Events (4.0.0-e, bilet-e/ONERI.md K1–K13, K41–K44): events with one ticket type (paid or
 * free registration), places and sold out, the QR ticket e-mail and page, the event list and
 * calendar, the attendee list and its CSV.
 *
 * The module is a site-type module (ARNSMESU_Admin::SITE_MODULES, key "events"): the plugin
 * loads its classes from class-files.php and calls boot() on every request (init 1).
 * Settings live in arnsmesu_settings[events] (scope smart_features, defaults in
 * settings-defaults.php).
 *
 * While ARN Smart Vendix runs its own events module (handover area "events",
 * ARNSMESU_Pro_Handover::handles()), this copy starts nothing: Vendix takes the events and
 * their terms over under its own post type and taxonomies, keeps the same tables, ticket key
 * and ticket page links, runs its own jobs, and draws this plugin's widgets and
 * shortcodes under their names. Otherwise these are registered whether the module is on or
 * off: the capability arnvx_manage_events for administrators, the personal data tools and
 * the retention job, the jobs that let holds go and send the notice e-mails, the payment
 * events of orders still waiting for their payment, the buyer's ticket page, the Events screen
 * and, once the ticket tables exist, the door (ARNSMESU_Gate: scanner page, gate routes, door staff); everything else only while it is on: the content type, the ticket box and the
 * event list, the REST routes, the event editor, the calendar file and the event schema.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events {

	/** Key of the module settings in the arnsmesu_settings option. */
	const TOOL = 'events';

	/** Who manages events and attendees (administrators have it through grant_cap()). */
	const CAP = 'arnvx_manage_events';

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
		ARNSMESU_Events_Privacy::register();
		// Personal data past its retention period is erased after the module is switched off too.
		ARNSMESU_Events_Retention::init( $module );
		add_action( ARNSMESU_Events_Orders::HOLD_HOOK, array( 'ARNSMESU_Events_Orders', 'run_holds' ) );
		add_action( ARNSMESU_Events_Status::HOOK, array( 'ARNSMESU_Events_Status', 'run' ) );
		// An order held before the module was switched off still finishes: paid, cancelled or refunded.
		if ( class_exists( 'WooCommerce', false ) ) {
			ARNSMESU_Events_Orders::init_payments( self::enabled( $settings ) );
		}
		if ( is_admin() ) {
			ARNSMESU_Events_Admin::init();
		} else {
			// The link of a ticket e-mail keeps working while the module is off.
			ARNSMESU_Events_Page::init();
		}
		// The door (gate folder): the scanner keeps working while sales are off, once the ticket tables exist.
		ARNSMESU_Gate::boot( self::enabled( $settings ) );
		// Undo setup keeps a sample event that sold (also once the module is switched off).
		add_filter( 'arnsmesu/setup/keep_post', array( 'ARNSMESU_Events_Demo', 'keep_post' ), 10, 3 );
		if ( ! self::enabled( $settings ) ) {
			// A page that kept a shortcode shows nothing rather than the raw tag.
			add_shortcode( ARNSMESU_Events_Front::SHORTCODE, '__return_empty_string' );
			add_shortcode( ARNSMESU_Events_Calendar::SHORTCODE, '__return_empty_string' );
			return;
		}
		add_action( 'init', array( 'ARNSMESU_Events_Post_Types', 'register' ) );
		add_action( 'rest_api_init', array( 'ARNSMESU_Events_Rest', 'register_routes' ) );
		add_filter( 'arnsmesu_schema_graph', array( 'ARNSMESU_Events_Schema_Org', 'graph' ), 20, 2 );
		if ( is_admin() ) {
			ARNSMESU_Events_Post_Types::admin_init();
			ARNSMESU_Events_Editor::init();
			add_action( 'admin_init', array( 'ARNSMESU_Events_Schema', 'admin_upgrade' ) );
		} else {
			ARNSMESU_Events_Front::init();
			ARNSMESU_Events_Calendar::init();
			ARNSMESU_Events_Ics::init();
		}
	}

	/**
	 * The "ARN Event Tickets" and "ARN Event List" Elementor widgets, while the module runs
	 * here. They go with the module's own handover area ("events"), not with "widgets_400":
	 * ARN Smart Vendix draws them under these names only while its events module runs.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register_widgets( $widgets_manager ) {
		if ( ! self::runs_here() ) {
			return;
		}
		// The widget base is loaded at this point (ARNSMESU_Plugin::register_elementor_widgets()).
		require_once __DIR__ . '/widgets/class-arnsmesu-elementor-event-tickets.php';
		require_once __DIR__ . '/widgets/class-arnsmesu-elementor-event-list.php';
		$widgets_manager->register( new ARNSMESU_Elementor_Event_Tickets() );
		$widgets_manager->register( new ARNSMESU_Elementor_Event_List() );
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
	 * The defaults of arnsmesu_settings['events'] (the settings schema reads them).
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
	 * Whether the current user manages events.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::CAP ) || current_user_can( 'manage_options' );
	}

	/**
	 * user_has_cap: administrators (manage_options) manage events without a role change; a
	 * role plugin may give arnvx_manage_events to other roles.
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
}
