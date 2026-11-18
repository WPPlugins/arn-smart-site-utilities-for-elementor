<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Matches WooCommerce's product editor to how the store actually operates.
 * "Physical" locks virtual/downloadable off: the product's checkboxes are removed,
 * and every save of a product or variation through WooCommerce's product objects
 * (the product editor, quick and bulk edit, the REST API, CSV imports) stores them off.
 * "Virtual"/"Digital" only change the default state offered on brand-new products —
 * existing products are never touched automatically.
 * (Free plan: mode switching only. The bulk scan-and-convert tool for already-published
 * products is a Pro feature.)
 */
final class ARNSMESU_Store_Type {

	public static function init() {
		add_filter( 'product_type_selector', array( __CLASS__, 'filter_product_types' ) );

		$settings = ARNSMESU_Admin::get_settings();
		$mode = isset( $settings['store_type_mode'] ) ? $settings['store_type_mode'] : 'mixed';

		if ( 'physical' === $mode ) {
			add_filter( 'product_type_options', array( __CLASS__, 'remove_virtual_downloadable_options' ) );
			// Products and variations are saved through their own object hooks, whatever request saves them.
			add_action( 'woocommerce_before_product_object_save', array( __CLASS__, 'force_physical_on_save' ) );
			add_action( 'woocommerce_before_product_variation_object_save', array( __CLASS__, 'force_physical_on_save' ) );
			add_action( 'add_meta_boxes', array( __CLASS__, 'hide_order_downloads_meta_box' ), 20 );
		} elseif ( in_array( $mode, array( 'virtual', 'digital' ), true ) ) {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_new_product_defaults' ), 20 );
		}

		if ( ! empty( $settings['store_type_prevent_variation_meta_bloat'] ) ) {
			add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'strip_variation_cache_meta' ) );
		}
	}

	/**
	 * Removes the core product types the store does not offer from the product type dropdown.
	 * Only the four types the setting lists are filtered: types added by other plugins stay,
	 * and the type of the existing product being edited stays, so saving it never changes its type.
	 */
	public static function filter_product_types( $product_types ) {
		$settings = ARNSMESU_Admin::get_settings();
		$allowed = isset( $settings['store_type_allowed_product_types'] ) ? (array) $settings['store_type_allowed_product_types'] : array( 'simple', 'variable', 'grouped', 'external' );
		$current = self::edited_product_type();
		foreach ( array( 'simple', 'variable', 'grouped', 'external' ) as $type ) {
			if ( $type !== $current && ! in_array( $type, $allowed, true ) ) {
				unset( $product_types[ $type ] );
			}
		}
		return $product_types;
	}

	/** Type of the existing product open in the product editor, or '' anywhere else. */
	private static function edited_product_type() {
		$post = is_admin() ? get_post() : null;
		if ( ! $post || 'product' !== $post->post_type || 'auto-draft' === $post->post_status || ! class_exists( 'WC_Product_Factory' ) ) {
			return '';
		}
		return (string) WC_Product_Factory::get_product_type( $post->ID );
	}

	public static function remove_virtual_downloadable_options( $options ) {
		unset( $options['virtual'], $options['downloadable'] );
		return $options;
	}

	/**
	 * Physical mode: a product or variation is never saved virtual or downloadable,
	 * whichever path saves it through WooCommerce's product objects.
	 *
	 * @param WC_Product $product Product or variation about to be saved.
	 */
	public static function force_physical_on_save( $product ) {
		$product->set_virtual( false );
		$product->set_downloadable( false );
	}

	/** Lossless cache fields WooCommerce regenerates on demand; safe to drop for lean simple/variable catalogs. */
	public static function strip_variation_cache_meta( $product ) {
		foreach ( self::variation_cache_meta_keys() as $key ) {
			$product->delete_meta_data( $key );
		}
	}

	public static function variation_cache_meta_keys() {
		return array(
			'_min_variation_price', '_max_variation_price',
			'_min_variation_regular_price', '_max_variation_regular_price',
			'_min_variation_sale_price', '_max_variation_sale_price',
			'_product_version',
		);
	}

	public static function hide_order_downloads_meta_box() {
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			remove_meta_box( 'woocommerce-order-downloads', wc_get_page_screen_id( 'shop-order' ), 'normal' );
		}
	}

	/** Pre-check Virtual (and, for Digital, Downloadable) only on the "Add new product" screen. */
	public static function enqueue_new_product_defaults( $hook ) {
		global $pagenow, $typenow;
		if ( 'post-new.php' !== $pagenow || 'product' !== $typenow ) { return; }
		$settings = ARNSMESU_Admin::get_settings();
		$check_downloadable = ( 'digital' === $settings['store_type_mode'] ) ? 'true' : 'false';
		$script = 'document.addEventListener("DOMContentLoaded",function(){var v=document.getElementById("_virtual");if(v&&!v.checked){v.checked=true;v.dispatchEvent(new Event("change"));}if(' . $check_downloadable . '){var d=document.getElementById("_downloadable");if(d&&!d.checked){d.checked=true;d.dispatchEvent(new Event("change"));}}});';
		wp_add_inline_script( 'wc-admin-meta-boxes', $script );
	}
}
