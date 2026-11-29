<?php
/**
 * Listings (VDX-F-072 b, package LF2): the Elementor widgets of the module. Each widget is a
 * thin wrapper around a shortcode of ARNSMESU_Listings_Frontend, so the same output works
 * without Elementor.
 *
 * ARNSMESU_Plugin::register_elementor_widgets() calls ARNSMESU_Listings::register_widgets(),
 * which calls register(); ARNSMESU_Listings::widget_count() counts WIDGETS for the dashboard.
 * The widget classes extend Elementor's widget base, so their files are loaded here, after
 * Elementor and ARNSMESU_Elementor_Widget_Base, and are not in class-files.php.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widgets {

	/** Widget class => file (relative to includes/listings/), in registration order. */
	const WIDGETS = array(
		'ARNSMESU_Listings_Widget_Search'     => 'widgets/class-arnsmesu-listings-widget-search.php',
		'ARNSMESU_Listings_Widget_Results'    => 'widgets/class-arnsmesu-listings-widget-results.php',
		'ARNSMESU_Listings_Widget_Map'        => 'widgets/class-arnsmesu-listings-widget-map.php',
		'ARNSMESU_Listings_Widget_Favorites'  => 'widgets/class-arnsmesu-listings-widget-favorites.php',
		'ARNSMESU_Listings_Widget_Compare'    => 'widgets/class-arnsmesu-listings-widget-compare.php',
		'ARNSMESU_Listings_Widget_Terms'      => 'widgets/class-arnsmesu-listings-widget-terms.php',
		'ARNSMESU_Listings_Widget_Details'    => 'widgets/class-arnsmesu-listings-widget-details.php',
		'ARNSMESU_Listings_Widget_Calculator' => 'widgets/class-arnsmesu-listings-widget-calculator.php',
		'ARNSMESU_Listings_Widget_Submit'     => 'widgets/class-arnsmesu-listings-widget-submit.php',
		'ARNSMESU_Listings_Widget_Dashboard'  => 'widgets/class-arnsmesu-listings-widget-dashboard.php',
		'ARNSMESU_Listings_Widget_Contact'    => 'widgets/class-arnsmesu-listings-widget-contact.php',
	);

	/**
	 * Registers the widgets while the module runs (Elementor and the plugin's widget base
	 * are loaded).
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register( $widgets_manager ) {
		if ( ! ARNSMESU_Listings::enabled() || ! class_exists( 'ARNSMESU_Elementor_Widget_Base', false ) ) {
			return;
		}
		require_once __DIR__ . '/widgets/class-arnsmesu-listings-widget.php';
		foreach ( self::WIDGETS as $class_name => $file ) {
			require_once __DIR__ . '/' . $file;
			$widgets_manager->register( new $class_name() );
		}
	}

	/**
	 * Listing types for a widget's type control: '' (automatic) and the active types.
	 *
	 * @return array<string,string>
	 */
	public static function type_options() {
		$options = array(
			'' => __( 'Automatic (the page’s listings)', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( array_keys( ARNSMESU_Listings::types() ) as $post_type ) {
			$object                = get_post_type_object( $post_type );
			$options[ $post_type ] = $object ? $object->labels->name : $post_type;
		}
		return $options;
	}

	/**
	 * Taxonomies of the active types for the term cards widget.
	 *
	 * @return array<string,string>
	 */
	public static function taxonomy_options() {
		$options = array();
		foreach ( array_keys( ARNSMESU_Listings::types() ) as $post_type ) {
			foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
				$options[ $taxonomy->name ] = $taxonomy->labels->name;
			}
		}
		return $options;
	}
}
