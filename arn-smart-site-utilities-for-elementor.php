<?php
/**
 * Plugin Name: ARN Smart AI-Powered Site Utilities for Elementor
 * Plugin URI: https://arnsmart.com/vendix/
 * Description: Essential Elementor site utilities, centralized company data, SEO visibility tools and AI-assisted media workflows.
 * Version: 3.1.1
 * Author: ARN Smart
 * Author URI: https://arnsmart.com/
 * Text Domain: arn-smart-site-utilities-for-elementor
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: elementor
 * Elementor tested up to: 4.4.1
 * License: GPLv2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARNSMESU_VERSION', '3.1.1' );
define( 'ARNSMESU_FILE', __FILE__ );
define( 'ARNSMESU_PATH', plugin_dir_path( __FILE__ ) );
define( 'ARNSMESU_URL', plugin_dir_url( __FILE__ ) );
define( 'ARNSMESU_BASENAME', plugin_basename( __FILE__ ) );
define( 'ARNSMESU_SLUG', 'arn-smart-site-utilities-for-elementor' );

/**
 * Loads the translations bundled in the languages folder. A language pack installed
 * from WordPress.org takes precedence. Priority 0 runs before the plugin's own init work.
 */
function arnsmesu_load_textdomain() {
	load_plugin_textdomain( 'arn-smart-site-utilities-for-elementor', false, dirname( ARNSMESU_BASENAME ) . '/languages' );
}
add_action( 'init', 'arnsmesu_load_textdomain', 0 );

require_once ARNSMESU_PATH . 'includes/class-arnsmesu-admin.php';
// ARN Free AI: the AI connection shared by ARN Free plugins (Settings → ARN Free AI); the highest bundled copy runs.
require_once ARNSMESU_PATH . 'includes/arn-free-ai/loader.php';

final class ARNSMESU_Plugin {
	/** @var bool */
	private static $runtime_files_loaded = false;

	/** Load the public Free runtime. */
	private static function load_runtime_files() {
		if ( self::$runtime_files_loaded ) {
			return;
		}

		$files = array(
			'class-arnsmesu-pro-handover.php',
			'class-arnsmesu-vendix-theme.php',
			'class-arnsmesu-google-fonts.php',
			'class-arnsmesu-design-system.php',
			'class-arnsmesu-site-banner.php',
			'class-arnsmesu-news.php',
			'class-arnsmesu-ai-media.php',
			'class-arnsmesu-media-transaction.php',
			'class-arnsmesu-media-intelligence.php',
			'class-arnsmesu-frontend.php',
			'class-arnsmesu-meta.php',
			'class-arnsmesu-structured-data.php',
			'class-arnsmesu-breadcrumb-trail.php',
			'class-arnsmesu-sitemap.php',
			'class-arnsmesu-content-source-resolver.php',
			'class-arnsmesu-content-analyzer.php',
			'class-arnsmesu-global-company-information.php',
			'class-arnsmesu-elementor-dynamic-tags.php',
			'class-arnsmesu-icon-library.php',
			'class-arnsmesu-text-support.php',
			// Multilingual sites (VDX-D-03): the WPML and Polylang helper.
			'class-arnsmesu-multilingual.php',
			'class-arnsmesu-multilingual-ids.php',
			'trait-arnsmesu-elementor-section-heading.php',
			'class-arnsmesu-comments.php',
			'class-arnsmesu-quick-menu.php',
			'class-arnsmesu-store-type.php',
			'class-arnsmesu-product-identifiers.php',
			'class-arnsmesu-woo-order-limits.php',
			'class-arnsmesu-woo-discount-rules.php',
			'class-arnsmesu-woo-zones.php',
			'class-arnsmesu-woo-order-edit.php',
			'class-arnsmesu-woo-product-shipping.php',
			'class-arnsmesu-woo-questions.php',
			'class-arnsmesu-shop-interest.php',
			'class-arnsmesu-tool-ui.php',
			'class-arnsmesu-admin-notes.php',
			'class-arnsmesu-preview-links.php',
			'class-arnsmesu-social-preview.php',
			'class-arnsmesu-hf.php',
			'class-arnsmesu-hf-model.php',
			'class-arnsmesu-hf-rules.php',
			'class-arnsmesu-hf-render.php',
			'class-arnsmesu-hf-front.php',
			// Forms: the ARN Form widget, its entries and e-mail; the other files of the module load with its hooks (ARNSMESU_Forms::autoload()).
			'class-arnsmesu-forms.php',
			// Push Notifications: settings and boot; the other files of the module load where they are used (ARNSMESU_Push::load()).
			'class-arnsmesu-push.php',
			// Live results of ARN Header Search (VDX-F-067): its REST route; the script and style load with the widget.
			'class-arnsmesu-live-search.php',
		);
		// Search & Replace, the Header & Footer screens, the setup wizard and the move of the old AI settings only answer wp-admin requests (screens, admin-ajax, admin-post).
		if ( is_admin() ) {
			$files[] = 'class-arnsmesu-replace-engine.php';
			$files[] = 'class-arnsmesu-search-replace.php';
			$files[] = 'class-arnsmesu-hf-admin.php';
			$files[] = 'class-arnsmesu-condition-picker.php';
			$files[] = 'class-arnsmesu-setup-wizard.php';
			$files[] = 'class-arnsmesu-ai-migration.php';
		}

		foreach ( $files as $file ) {
			require_once ARNSMESU_PATH . 'includes/' . $file;
		}

		self::$runtime_files_loaded = true;
	}

	/**
	 * Boot plugin modules.
	 *
	 * @return void
	 */
	public static function init() {
		self::load_runtime_files();
		ARNSMESU_Admin::init();
		ARNSMESU_Frontend::init();

		add_action( 'init', array( __CLASS__, 'register_ai' ), 0 );
		add_action( 'init', array( __CLASS__, 'init_conditional_modules' ), 1 );

		ARNSMESU_Pro_Handover::init();
		ARNSMESU_Design_System::init();
		ARNSMESU_Breadcrumb_Trail::init();
		ARNSMESU_Icon_Library::init();
		ARNSMESU_Text_Support::init();
		ARNSMESU_Live_Search::init();

		// Header & Footer Builder: layouts, the front-end output and the ARN Utilities → Header & Footer screens.
		ARNSMESU_HF::init();
		ARNSMESU_HF_Front::init();
		// The search of the condition picker of the Header & Footer display rules: REST requests only, the class loads with one.
		add_action(
			'rest_api_init',
			static function () {
				require_once ARNSMESU_PATH . 'includes/class-arnsmesu-condition-picker.php';
				ARNSMESU_Condition_Picker::register_routes();
			}
		);
		if ( is_admin() ) {
			ARNSMESU_HF_Admin::init();
			// ARN Utilities → Setup; its engine loads only for its own requests.
			ARNSMESU_Setup_Wizard::init();
		}

		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'register_elementor_category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor_widgets' ) );
	}

	/**
	 * Registers the media AI with ARN Free AI.
	 *
	 * Runs first on init: the feature label is translated, and WordPress 6.7+ reports
	 * translations loaded before init. ARN Free AI reads its registered plugins only
	 * later (admin screens, requests); its loader is required while this file loads.
	 * The old AI settings of this plugin are offered for the one-time move only on
	 * wp-admin screens and form posts (ARN Free AI never moves them during AJAX) and
	 * only while they are still stored.
	 *
	 * @return void
	 */
	public static function register_ai() {
		$args = array(
			'label'        => 'ARN Smart Site Utilities for Elementor',
			'version'      => ARNSMESU_VERSION,
			'features'     => array(
				'media' => __( 'Media suggestions', 'arn-smart-site-utilities-for-elementor' ),
			),
			'capabilities' => array( 'text', 'image' ),
		);
		if ( is_admin() && ! wp_doing_ajax() && ARNSMESU_AI_Migration::has_legacy_data() ) {
			$args['migration'] = array( 'ARNSMESU_AI_Migration', 'legacy' );
		}

		arn_free_ai_register( 'vendix', $args );
	}

	/**
	 * Initialize settings-dependent modules only after translations are ready.
	 *
	 * Runs on init priority 1: ARN Smart Vendix names the parts it has taken over
	 * (ARNSMESU_Pro_Handover) on init priority 0, so every module that Vendix can
	 * take over starts here, never while this plugin loads.
	 *
	 * @return void
	 */
	public static function init_conditional_modules() {
		// Multilingual sites (VDX-D-03): WPML and Polylang; hooks nothing on a single-language site.
		ARNSMESU_Multilingual::init();
		$settings = ARNSMESU_Admin::get_settings();
		// The AEO / GEO / AIO answer and source blocks are no longer part of this edition. Their tags stay
		// registered (rendering nothing), also while the Visibility Engine is off, so content that still
		// contains them does not print raw shortcode text; ARN Smart Vendix answers them while it runs the SEO part.
		if ( ! ARNSMESU_Pro_Handover::handles( 'seo' ) ) {
			add_shortcode( 'arnsmesu_answer_summary', '__return_empty_string' );
			add_shortcode( 'arnsmesu_sources', '__return_empty_string' );
		}
		// While ARN Smart Vendix prints the SEO output from this plugin's fields, this plugin prints none.
		if ( ARNSMESU_Admin::visibility_engine_enabled() && ! ARNSMESU_Pro_Handover::handles( 'seo' ) ) {
			ARNSMESU_Meta::init();
			ARNSMESU_Structured_Data::init();
			ARNSMESU_Sitemap::init();
			ARNSMESU_Content_Analyzer::init();
			ARNSMESU_Social_Preview::init();
		}
		// While ARN Smart Vendix runs the company data, the tools, the WooCommerce tools or
		// Media Intelligence with the settings it copied from this plugin, this plugin starts
		// none of that part, so nothing runs twice.
		if ( ! ARNSMESU_Pro_Handover::handles( 'company' ) ) {
			// The company shortcodes are registered on init priority 20.
			ARNSMESU_Global_Company_Information::init();
			ARNSMESU_Elementor_Dynamic_Tags::init();
		}
		if ( ! ARNSMESU_Pro_Handover::handles( 'features' ) ) {
			ARNSMESU_Quick_Menu::init();
			ARNSMESU_Site_Banner::init();
			// Each tool below does nothing until its own switch is turned on.
			ARNSMESU_Admin_Notes::init();
			ARNSMESU_Preview_Links::init();
			if ( ! empty( $settings['comments_disable_enabled'] ) ) {
				ARNSMESU_Comments::init();
			}
		}
		// Search & Replace has no switch: it only answers its own admin requests.
		if ( is_admin() ) {
			ARNSMESU_Search_Replace::init();
		}
		// The forms have no switch either; while ARN Smart Vendix runs them ("forms"), init() starts nothing.
		ARNSMESU_Forms::init();
		// Push Notifications (VDX-F-056): off by default; while ARN Smart Vendix runs them ("push"), init() starts nothing.
		ARNSMESU_Push::init();
		if ( ! empty( $settings['media_intelligence_enabled'] ) && ! ARNSMESU_Pro_Handover::handles( 'media' ) ) {
			ARNSMESU_Media_Intelligence::init();
		}
		if ( ! ARNSMESU_Pro_Handover::handles( 'woocommerce' ) ) {
			// Store Type and Product Identifiers work on WooCommerce products: like the other store modules, only with WooCommerce.
			$woocommerce = class_exists( 'WooCommerce' );
			if ( $woocommerce && ! empty( $settings['store_type_enabled'] ) ) {
				ARNSMESU_Store_Type::init();
			}
			$pi_settings = $woocommerce && isset( $settings['product_identifiers'] ) ? (array) $settings['product_identifiers'] : array();
			foreach ( $pi_settings as $pi_field ) {
				if ( ! empty( $pi_field['enabled'] ) ) {
					ARNSMESU_Product_Identifiers::init();
					break;
				}
			}
			// Order Limits and Quantity Discounts check their switch, WooCommerce and the handover themselves.
			ARNSMESU_Woo_Order_Limits::init();
			ARNSMESU_Woo_Discount_Rules::init();
			// Pricing Zones (VDX-D-04) checks its switch, WooCommerce and the handover itself.
			ARNSMESU_Woo_Zones::init();
			$order_edit = isset( $settings['woo_order_edit'] ) ? (array) $settings['woo_order_edit'] : array();
			if ( ! empty( $order_edit['_active'] ) && class_exists( 'WooCommerce', false ) ) {
				ARNSMESU_Woo_Order_Edit::init();
			}
			$product_shipping = isset( $settings['woo_product_shipping'] ) ? (array) $settings['woo_product_shipping'] : array();
			if ( ! empty( $product_shipping['_active'] ) && class_exists( 'WooCommerce', false ) ) {
				ARNSMESU_Woo_Product_Shipping::init();
			}
			if ( ARNSMESU_Shop_Interest::enabled() ) {
				ARNSMESU_Shop_Interest::init();
			}
			// Product Questions (VDX-F-043) checks its "_active", WooCommerce and the handover itself.
			ARNSMESU_Woo_Questions::init();
			// WooCommerce's notices keep the <bdi> of each amount, so right-to-left pages keep the symbol on its side
			// in the notices of the store tools too (user decision 2026-11-05).
			if ( class_exists( 'WooCommerce', false ) ) {
				add_filter( 'woocommerce_kses_notice_allowed_tags', array( 'ARNSMESU_Text_Support', 'notice_allowed_tags' ) );
			}
		}
		// News: the reads and the corrections of posts while the News Widgets switch is on and ARN Smart Vendix does not run its newspaper module.
		if ( ARNSMESU_News::enabled() && ! ARNSMESU_Pro_Handover::handles( 'news' ) ) {
			ARNSMESU_News::init();
		} elseif ( ! ARNSMESU_Pro_Handover::handles( 'news' ) ) {
			// With News Widgets off, corrections already in posts print nothing instead of the raw shortcode text.
			add_shortcode( 'arnsmesu_corrections', '__return_empty_string' );
		}
	}

	public static function register_elementor_category( $elements_manager ) {
		$elements_manager->add_category(
			'arn-smart-site-utilities',
			array(
				'title' => __( 'ARN Smart Site Utilities', 'arn-smart-site-utilities-for-elementor' ),
				'icon'  => 'eicon-apps',
			),
			0
		);
	}

	/** Files register_elementor_widgets() loads, the widget base first. */
	const ELEMENTOR_WIDGET_FILES = array(
		'class-arnsmesu-elementor-widget-base.php',
		'class-arnsmesu-elementor-list-block.php',
		'class-arnsmesu-elementor-feature-block.php',
		'class-arnsmesu-elementor-responsive-image.php',
		'class-arnsmesu-elementor-faq.php',
		'class-arnsmesu-elementor-advanced-heading.php',
		'class-arnsmesu-elementor-navigation-widgets.php',
		'class-arnsmesu-elementor-button.php',
		'class-arnsmesu-elementor-functional-widgets.php',
		'class-arnsmesu-elementor-company-content.php',
		'class-arnsmesu-elementor-site-widgets.php',
		'class-arnsmesu-elementor-counter.php',
		'class-arnsmesu-elementor-cta-container.php',
		'class-arnsmesu-elementor-content-widgets.php',
		'class-arnsmesu-elementor-testimonials.php',
		'class-arnsmesu-elementor-logo-carousel.php',
		'class-arnsmesu-elementor-hero.php',
		'class-arnsmesu-elementor-corporate-widgets.php',
		'class-arnsmesu-elementor-rating-badge.php',
		'class-arnsmesu-elementor-announcement-bar.php',
		'class-arnsmesu-elementor-release-notes.php',
	);

	/**
	 * Elementor widgets register_elementor_widgets() registers, in registration
	 * order; the files above define them. elementor_widget_count() counts them for
	 * the dashboard.
	 */
	const ELEMENTOR_WIDGETS = array(
		'ARNSMESU_Elementor_Advanced_Heading',
		'ARNSMESU_Elementor_Announcement_Bar',
		'ARNSMESU_Elementor_Breadcrumbs',
		'ARNSMESU_Elementor_Business_Hours',
		'ARNSMESU_Elementor_Button',
		'ARNSMESU_Elementor_Company_Information',
		'ARNSMESU_Elementor_Contact_Cards',
		'ARNSMESU_Elementor_Content_Grid',
		'ARNSMESU_Elementor_Counter',
		'ARNSMESU_Elementor_CTA_Container',
		'ARNSMESU_Elementor_FAQ',
		'ARNSMESU_Elementor_Feature_Block',
		'ARNSMESU_Elementor_Get_In_Touch',
		'ARNSMESU_Elementor_Hero',
		'ARNSMESU_Elementor_Icon_Heading',
		'ARNSMESU_Elementor_List_Block',
		'ARNSMESU_Elementor_Logo_Carousel',
		'ARNSMESU_Elementor_Navigation_Menu',
		'ARNSMESU_Elementor_Header_Search',
		'ARNSMESU_Elementor_Header_Tools',
		'ARNSMESU_Elementor_Pricing_Table',
		'ARNSMESU_Elementor_Process_Timeline',
		'ARNSMESU_Elementor_Rating_Badge',
		'ARNSMESU_Elementor_Release_Notes',
		'ARNSMESU_Elementor_Responsive_Image',
		'ARNSMESU_Elementor_Site_Logo',
		'ARNSMESU_Elementor_Smart_Text_Editor',
		'ARNSMESU_Elementor_Team_Members',
		'ARNSMESU_Elementor_Testimonials',
	);

	/**
	 * Register Elementor widgets only when Elementor is active, and only while ARN
	 * Smart Vendix does not draw them itself (ARNSMESU_Pro_Handover). The news
	 * widgets need their switch (ARNSMESU_News); Vendix draws them only while its
	 * newspaper module runs ("news"), so they can stay here when it takes the others.
	 * The ARN Form widget comes with the forms module (ARNSMESU_Forms), which Vendix
	 * takes over on its own ("forms"); its file loads through the module's autoload.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register_elementor_widgets( $widgets_manager ) {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return;
		}
		$base  = ! ARNSMESU_Pro_Handover::handles( 'widgets' );
		$news  = ARNSMESU_News::enabled() && ! ARNSMESU_Pro_Handover::handles( 'news' );
		$forms = ! ARNSMESU_Pro_Handover::handles( 'forms' );
		if ( ! $base && ! $news && ! $forms ) {
			return;
		}

		$files = $base ? self::ELEMENTOR_WIDGET_FILES : array( 'class-arnsmesu-elementor-widget-base.php' );
		if ( $news ) {
			$files = array_merge( $files, ARNSMESU_News::FILES );
		}
		foreach ( $files as $file ) {
			require_once ARNSMESU_PATH . 'includes/' . $file;
		}
		// The ARN Form widget's class loads through the module's autoload, registered only while the module runs.
		$forms = $forms && class_exists( 'ARNSMESU_Forms_Widget' );

		$classes = array_merge(
			$base ? self::ELEMENTOR_WIDGETS : array(),
			$news ? ARNSMESU_News::WIDGETS : array(),
			$forms ? array( 'ARNSMESU_Forms_Widget' ) : array()
		);
		foreach ( $classes as $class ) {
			$widgets_manager->register( new $class() );
		}
	}

	/**
	 * Number of Elementor widgets register_elementor_widgets() registers in this
	 * request, without loading Elementor or a widget class (the dashboard). 0
	 * without Elementor; with ARN Smart Vendix drawing them, the same widgets.
	 * The news widgets count while their switch is on; the ARN Form widget always.
	 *
	 * @return int
	 */
	public static function elementor_widget_count() {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return 0;
		}

		return count( self::ELEMENTOR_WIDGETS ) + 1 + ( ARNSMESU_News::enabled() ? count( ARNSMESU_News::WIDGETS ) : 0 );
	}
}

register_activation_hook( ARNSMESU_FILE, array( 'ARNSMESU_Admin', 'upgrade_to_current_version' ) );
// After the first activation the setup wizard opens once (it loads for wp-admin only, not for WP-CLI).
register_activation_hook(
	ARNSMESU_FILE,
	static function () {
		if ( class_exists( 'ARNSMESU_Setup_Wizard', false ) ) {
			ARNSMESU_Setup_Wizard::flag_redirect();
		}
	}
);

/**
 * Stop background work without deleting user configuration.
 *
 * @return void
 */
function arnsmesu_deactivate_plugin() {
	$cron = _get_cron_array();
	foreach ( $cron as $timestamp => $hooks ) {
		if ( empty( $hooks['arnsmesu_media_auto_alt'] ) ) {
			continue;
		}
		foreach ( $hooks['arnsmesu_media_auto_alt'] as $event ) {
			wp_unschedule_event( (int) $timestamp, 'arnsmesu_media_auto_alt', (array) ( $event['args'] ?? array() ) );
		}
	}
}
register_deactivation_hook( ARNSMESU_FILE, 'arnsmesu_deactivate_plugin' );

/**
 * wpmu_drop_tables: a site deleted from a network takes its tables with it
 * (the Search & Replace log, form entries, push subscribers, questions and counts).
 * WordPress drops only the tables this filter names; uninstall reaches existing sites only.
 *
 * @param string[] $tables Tables WordPress drops.
 * @return string[]
 */
function arnsmesu_drop_site_tables( $tables ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The table list of the site being deleted.
	$own = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'arnvx_' ) . '%' ) );
	$own[] = $wpdb->prefix . 'arnsmesu_replace_log';
	return array_values( array_unique( array_merge( (array) $tables, $own ) ) );
}
add_filter( 'wpmu_drop_tables', 'arnsmesu_drop_site_tables' );

ARNSMESU_Plugin::init();
