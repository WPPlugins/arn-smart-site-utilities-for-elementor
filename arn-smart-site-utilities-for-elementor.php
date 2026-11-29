<?php
/**
 * Plugin Name: ARN Smart AI-Powered Site Utilities for Elementor
 * Plugin URI: https://arnsmart.com/vendix/
 * Description: Essential Elementor site utilities, centralized company data, SEO visibility tools and AI-assisted media workflows.
 * Version: 4.0.0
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

define( 'ARNSMESU_VERSION', '4.0.0' );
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

/**
 * Tells WooCommerce that the plugin works with its order tables (HPOS) and with
 * the Cart and Checkout blocks: it reads and writes orders only through the
 * WooCommerce order API and extends the blocks through the Store API.
 * WooCommerce asks before the plugins finish loading.
 */
function arnsmesu_declare_woocommerce_compatibility() {
	if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		return;
	}
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ARNSMESU_FILE, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ARNSMESU_FILE, true );
}
add_action( 'before_woocommerce_init', 'arnsmesu_declare_woocommerce_compatibility' );

require_once ARNSMESU_PATH . 'includes/class-arnsmesu-admin.php';
// The classes of the site-type modules and of the shared class folders come from their own folders
// (ARNSMESU_Admin::SITE_MODULES, ARNSMESU_Admin::CLASS_FOLDERS).
if ( ARNSMESU_Admin::site_modules() || ARNSMESU_Admin::class_folders() ) {
	spl_autoload_register( array( 'ARNSMESU_Admin', 'autoload_site_module' ) );
}
require_once ARNSMESU_PATH . 'includes/class-arnsmesu-site-key.php';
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
			// The width and height of the images the widgets print (4.0.0); it hooks nothing while it loads.
			'class-arnsmesu-image-loading.php',
			// The first image of an ARN Hero Slider that opens the page (4.0.0); it hooks nothing while it loads.
			'class-arnsmesu-hero-preload.php',
			// QR codes of the plugin's pages (4.0.0); it hooks nothing, and its bundled encoder (includes/vendor) loads only with the first QR code.
			'class-arnsmesu-qr-code.php',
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
			// Invoices & Tracking (4.0.0): settings and boot; its invoice and tracking parts load with init() (ARNSMESU_Woo_Order_Tools::load()).
			'class-arnsmesu-woo-order-tools.php',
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
			// The site types of the setup wizard (VDX-F-072 a): the theme asks for the kept variant on every page.
			'class-arnsmesu-setup-wizard-types.php',
			// Single-price sale (4.0.0): registry and boot; the cart, order and carrier files load only while it runs (ARNSMESU_Payments::autoload()).
			'class-arnsmesu-payments.php',
		);
		// Search & Replace, the Header & Footer screens, the setup wizard, the Starter Sections and the move of the old AI settings only answer wp-admin requests (screens, admin-ajax, admin-post).
		if ( is_admin() ) {
			$files[] = 'class-arnsmesu-replace-engine.php';
			$files[] = 'class-arnsmesu-search-replace.php';
			$files[] = 'class-arnsmesu-hf-admin.php';
			$files[] = 'class-arnsmesu-condition-picker.php';
			$files[] = 'class-arnsmesu-setup-wizard.php';
			$files[] = 'class-arnsmesu-starter-sections.php';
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
		// Private uploads: keep the self-test off visitor requests.
		if ( is_admin() || wp_doing_cron() ) {
			require_once ARNSMESU_PATH . 'includes/class-arnsmesu-protected-files-check.php';
			ARNSMESU_Protected_Files_Check::init();
		}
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
		// Page caches keep a REST answer of the plugin only as its own Cache-Control allows: LiteSpeed Cache does not
		// read that header (PZ-WK-48). The class loads with a served REST answer.
		add_filter(
			'rest_pre_serve_request',
			static function ( $served, $result, $request ) {
				require_once ARNSMESU_PATH . 'includes/class-arnsmesu-rest-page-cache.php';
				return ARNSMESU_Rest_Page_Cache::serve( $served, $result, $request );
			},
			10,
			3
		);
		if ( is_admin() ) {
			ARNSMESU_HF_Admin::init();
			// ARN Utilities → Setup; its engine loads only for its own requests.
			ARNSMESU_Setup_Wizard::init();
			// ARN Utilities → Starter Sections: the wizard's sections as Elementor templates (VDX-F-092).
			ARNSMESU_Starter_Sections::init();
		}
		// Undo setup keeps what the site owner saved of the setup's posts: the editor, Elementor and the block editor
		// (REST) save in requests of their own.
		add_action( 'post_updated', array( __CLASS__, 'setup_post_saved' ), 10, 3 );
		add_action( 'attachment_updated', array( __CLASS__, 'setup_post_saved' ), 10, 3 );

		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'register_elementor_category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor_widgets' ) );
	}

	/**
	 * post_updated and attachment_updated: a signed-in user's save of a post the setup made
	 * (ARNSMESU_Setup_Wizard_Apply::owner_saved()); the setup's engine file loads only then.
	 *
	 * @param int     $post_id     Post ID.
	 * @param WP_Post $post_after  The post as saved.
	 * @param WP_Post $post_before The post before.
	 * @return void
	 */
	public static function setup_post_saved( $post_id, $post_after, $post_before ) {
		if ( get_current_user_id() < 1 ) {
			return;
		}
		if ( ! class_exists( 'ARNSMESU_Setup_Wizard_Apply', false ) ) {
			require_once ARNSMESU_PATH . 'includes/class-arnsmesu-setup-wizard-apply.php';
		}
		ARNSMESU_Setup_Wizard_Apply::owner_saved( $post_id, $post_after, $post_before );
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
			'abilities_namespace' => 'arnsmesu',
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
		// The first image of an ARN Hero Slider that opens an Elementor page: the high priority and its preload
		// for each device; ARN Smart Vendix does it for the slider while it draws this plugin's widgets.
		if ( ! ARNSMESU_Pro_Handover::handles( 'widgets' ) ) {
			add_action( 'template_redirect', array( 'ARNSMESU_Hero_Preload', 'prepare' ), 30 );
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
		// Site-type modules (ARNSMESU_Admin::SITE_MODULES): each boot() reads its own settings and asks the handover
		// for its own key; with the module off it registers only what must stay (its personal data tools, its post statuses).
		foreach ( ARNSMESU_Admin::site_modules() as $site_module_class ) {
			$site_module_class::boot( $settings );
		}
		// The Vendix theme marks the variant of the site type the setup kept (vt-variant-<variant>). ARN Smart Vendix 4.0.0
		// answers after this (priority 10) with the variant it kept and passes this one on while it kept none; a Vendix 3.x,
		// or a Vendix whose licence is not active, does not answer, so the variant is never left without an answer.
		add_filter( 'vendix_theme/site_variant', array( 'ARNSMESU_Setup_Wizard_Types', 'theme_site_variant' ), 5 );
		// Single-price sale (4.0.0): no switch; init() starts it only with WooCommerce active and while ARN Smart Vendix
		// does not run its own ("payments"), and then adds nothing until a feature registers a kind or a carrier exists.
		ARNSMESU_Payments::init();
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
			// Zero total guard (PZ-CC-03): while Quantity Discounts or Pricing Zones changes prices, the classic checkout and
			// the Store API refuse a cart these price changes take from a positive amount to zero.
			$quantity_discounts = ARNSMESU_Woo_Discount_Rules::settings();
			if ( class_exists( 'WooCommerce', false ) && ( ! empty( $quantity_discounts['_active'] ) || ARNSMESU_Woo_Zones::configured() ) ) {
				require_once ARNSMESU_PATH . 'includes/class-arnsmesu-woo-zero-total.php';
				ARNSMESU_Woo_Zero_Total::init();
			}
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
		// Invoices & Tracking (4.0.0) checks WooCommerce and its own handover area ("order_tools") itself: ARN Smart Vendix
		// takes it over apart from the other WooCommerce tools, once it reads its invoices and shipments.
		ARNSMESU_Woo_Order_Tools::init();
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
		'class-arnsmesu-elementor-app-buttons.php',
		'class-arnsmesu-elementor-plan-comparison.php',
	);

	/**
	 * Elementor widgets register_elementor_widgets() registers, in registration
	 * order; the files above define them. elementor_widget_count() counts them for
	 * the dashboard.
	 */
	const ELEMENTOR_WIDGETS = array(
		'ARNSMESU_Elementor_Advanced_Heading',
		'ARNSMESU_Elementor_Announcement_Bar',
		'ARNSMESU_Elementor_App_Buttons',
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
		'ARNSMESU_Elementor_Plan_Comparison',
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
	 * The widgets of ELEMENTOR_WIDGETS that came with 4.0.0. They go with the
	 * handover area "widgets_400", the others with "widgets": an older ARN Smart
	 * Vendix names only "widgets" and has no copy of them, so they stay here until
	 * Vendix names "widgets_400" too. A later stage that adds a widget lists it here.
	 */
	const ELEMENTOR_WIDGETS_400 = array(
		'ARNSMESU_Elementor_App_Buttons',
		'ARNSMESU_Elementor_Plan_Comparison',
	);

	/**
	 * Register Elementor widgets only when Elementor is active, and only while ARN
	 * Smart Vendix does not draw them itself (ARNSMESU_Pro_Handover): the widgets of
	 * 4.0.0 while it does not name "widgets_400", the others while it does not name
	 * "widgets". The news widgets need their switch (ARNSMESU_News); Vendix draws
	 * them only while its newspaper module runs ("news"), so they can stay here when
	 * it takes the others.
	 * The ARN Form widget comes with the forms module (ARNSMESU_Forms), which Vendix
	 * takes over on its own ("forms"); its file loads through the module's autoload.
	 * ARN Checkout Steps comes with Invoices & Tracking: with WooCommerce, while Vendix
	 * does not name "order_tools" (ARNSMESU_Woo_Order_Tools::registers_widget()).
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register_elementor_widgets( $widgets_manager ) {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return;
		}
		$base     = ! ARNSMESU_Pro_Handover::handles( 'widgets' );
		$base_400 = ! ARNSMESU_Pro_Handover::handles( 'widgets_400' );
		$news     = ARNSMESU_News::enabled() && ! ARNSMESU_Pro_Handover::handles( 'news' );
		$forms    = ! ARNSMESU_Pro_Handover::handles( 'forms' );
		$steps    = ARNSMESU_Woo_Order_Tools::registers_widget();
		// Site-type modules with widgets register them themselves (ARNSMESU_Admin::SITE_MODULES).
		$site_modules = array_filter(
			ARNSMESU_Admin::site_modules(),
			static function ( $site_module_class ) {
				return method_exists( $site_module_class, 'register_widgets' );
			}
		);
		if ( ! $base && ! $base_400 && ! $news && ! $forms && ! $steps && ! $site_modules ) {
			return;
		}

		// The widgets of 4.0.0 build on the widget files of the others (the corporate base).
		$files = $base || $base_400 ? self::ELEMENTOR_WIDGET_FILES : array( 'class-arnsmesu-elementor-widget-base.php' );
		if ( $news ) {
			$files = array_merge( $files, ARNSMESU_News::FILES );
		}
		if ( $steps ) {
			$files[] = 'class-arnsmesu-elementor-checkout-steps.php';
		}
		foreach ( $files as $file ) {
			require_once ARNSMESU_PATH . 'includes/' . $file;
		}
		// The ARN Form widget's class loads through the module's autoload, registered only while the module runs.
		$forms = $forms && class_exists( 'ARNSMESU_Forms_Widget' );

		$own = array();
		foreach ( self::ELEMENTOR_WIDGETS as $class ) {
			if ( in_array( $class, self::ELEMENTOR_WIDGETS_400, true ) ? $base_400 : $base ) {
				$own[] = $class;
			}
		}
		$classes = array_merge(
			$own,
			$news ? ARNSMESU_News::WIDGETS : array(),
			$forms ? array( 'ARNSMESU_Forms_Widget' ) : array(),
			$steps ? array( 'ARNSMESU_Elementor_Checkout_Steps' ) : array()
		);
		foreach ( $classes as $class ) {
			$widgets_manager->register( new $class() );
		}
		foreach ( $site_modules as $site_module_class ) {
			$site_module_class::register_widgets( $widgets_manager );
		}
	}

	/**
	 * Number of Elementor widgets register_elementor_widgets() registers in this
	 * request, without loading Elementor or a widget class (the dashboard). 0
	 * without Elementor; with ARN Smart Vendix drawing them, the same widgets.
	 * The news widgets count while their switch is on; the ARN Form widget always;
	 * ARN Checkout Steps with WooCommerce; a site-type module's widgets as its
	 * widget_count() says.
	 *
	 * @return int
	 */
	public static function elementor_widget_count() {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return 0;
		}

		$count = count( self::ELEMENTOR_WIDGETS ) + 1 + ( ARNSMESU_News::enabled() ? count( ARNSMESU_News::WIDGETS ) : 0 ) + ( class_exists( 'WooCommerce', false ) ? 1 : 0 );
		foreach ( ARNSMESU_Admin::site_modules() as $site_module_class ) {
			if ( method_exists( $site_module_class, 'widget_count' ) ) {
				$count += (int) $site_module_class::widget_count();
			}
		}
		return $count;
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
	// The jobs of the site-type modules and of the shared class folders (ARNSMESU_Admin::SITE_MODULES, CLASS_FOLDERS).
	foreach ( ARNSMESU_Admin::site_module_jobs() as $site_module_job ) {
		wp_clear_scheduled_hook( $site_module_job );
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
