<?php
/**
 * Plugin Name: ARN Smart Site Utilities for Elementor
 * Plugin URI: https://arnsmart.com/vendix/
 * Description: Essential Elementor site utilities, centralized company data, SEO visibility tools and AI-assisted media workflows.
 * Version: 1.0.0
 * Author: ARN Smart
 * Author URI: https://arnsmart.com/
 * Text Domain: arn-smart-site-utilities-for-elementor
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: elementor
 * License: GPLv2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARNSMESU_VERSION', '1.0.0' );
define( 'ARNSMESU_FILE', __FILE__ );
define( 'ARNSMESU_PATH', plugin_dir_path( __FILE__ ) );
define( 'ARNSMESU_URL', plugin_dir_url( __FILE__ ) );
define( 'ARNSMESU_BASENAME', plugin_basename( __FILE__ ) );
define( 'ARNSMESU_SLUG', 'arn-smart-site-utilities-for-elementor' );

require_once ARNSMESU_PATH . 'includes/class-arnsmesu-admin.php';

final class ARNSMESU_Plugin {
	/** @var bool */
	private static $runtime_files_loaded = false;

	/** Load the public Free runtime. */
	private static function load_runtime_files() {
		if ( self::$runtime_files_loaded ) {
			return;
		}

		$files = array(
			'class-arnsmesu-ai-media.php',
			'class-arnsmesu-media-transaction.php',
			'class-arnsmesu-media-intelligence.php',
			'class-arnsmesu-frontend.php',
			'class-arnsmesu-meta.php',
			'class-arnsmesu-structured-data.php',
			'class-arnsmesu-sitemap.php',
			'class-arnsmesu-content-source-resolver.php',
			'class-arnsmesu-content-analyzer.php',
			'class-arnsmesu-global-company-information.php',
			'class-arnsmesu-elementor-dynamic-tags.php',
			'class-arnsmesu-icon-library.php',
			'class-arnsmesu-text-support.php',
			'trait-arnsmesu-elementor-section-heading.php',
		);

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

		add_action( 'init', array( __CLASS__, 'init_conditional_modules' ), 1 );

		ARNSMESU_Global_Company_Information::init();
		ARNSMESU_Elementor_Dynamic_Tags::init();
		ARNSMESU_Icon_Library::init();
		ARNSMESU_Text_Support::init();

		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'register_elementor_category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_elementor_widgets' ) );
	}

	/** Initialize settings-dependent modules only after translations are ready. */
	public static function init_conditional_modules() {
		$settings = ARNSMESU_Admin::get_settings();
		if ( ARNSMESU_Admin::visibility_engine_enabled() ) {
			ARNSMESU_Meta::init();
			ARNSMESU_Structured_Data::init();
			ARNSMESU_Sitemap::init();
			ARNSMESU_Content_Analyzer::init();
		}
		if ( ! empty( $settings['media_intelligence_enabled'] ) ) {
			ARNSMESU_Media_Intelligence::init();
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

	/**
	 * Register Elementor widgets only when Elementor is active.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register_elementor_widgets( $widgets_manager ) {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return;
		}

		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-widget-base.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-list-block.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-feature-block.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-responsive-image.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-faq.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-advanced-heading.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-navigation-widgets.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-button.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-functional-widgets.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-company-content.php';
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-site-widgets.php';

		$widgets_manager->register( new ARNSMESU_Elementor_Advanced_Heading() );
		$widgets_manager->register( new ARNSMESU_Elementor_Business_Hours() );
		$widgets_manager->register( new ARNSMESU_Elementor_Button() );
		$widgets_manager->register( new ARNSMESU_Elementor_Company_Information() );
		$widgets_manager->register( new ARNSMESU_Elementor_FAQ() );
		$widgets_manager->register( new ARNSMESU_Elementor_Feature_Block() );
		$widgets_manager->register( new ARNSMESU_Elementor_Get_In_Touch() );
		$widgets_manager->register( new ARNSMESU_Elementor_Icon_Heading() );
		$widgets_manager->register( new ARNSMESU_Elementor_List_Block() );
		$widgets_manager->register( new ARNSMESU_Elementor_Navigation_Menu() );
		$widgets_manager->register( new ARNSMESU_Elementor_Header_Search() );
		$widgets_manager->register( new ARNSMESU_Elementor_Header_Tools() );
		$widgets_manager->register( new ARNSMESU_Elementor_Responsive_Image() );
		$widgets_manager->register( new ARNSMESU_Elementor_Site_Logo() );
		$widgets_manager->register( new ARNSMESU_Elementor_Smart_Text_Editor() );
	}
}

register_activation_hook( ARNSMESU_FILE, array( 'ARNSMESU_Admin', 'upgrade_to_current_version' ) );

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

ARNSMESU_Plugin::init();
