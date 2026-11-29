<?php
/** Real stock relative to an explicit merchant target; no inferred initial inventory. @package ARN_Smart_Elementor_Site_Utilities */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
final class ARNSMESU_Commerce_Stock {
	const META = '_arnvx_cx_stock_reference';
	const NONCE = 'arnsmesu_cx_stock_nonce';
	const FIELD = 'arnsmesu_cx_stock_reference';

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );
		add_filter( 'woocommerce_get_stock_html', array( __CLASS__, 'html' ), 30, 2 );
		add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
	}

	/**
	 * Catalogs and embedded quick views need the bar style before an AJAX variation arrives.
	 * The checkout (with its order received and order pay pages) shows no stock line and stays plain (PZ-WK-20).
	 */
	public static function assets() {
		if ( self::enabled() && ! ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
			wp_enqueue_style( 'arnsmesu-commerce-front', ARNSMESU_URL . 'assets/css/commerce-front.css', array(), ARNSMESU_VERSION );
		}
	}

	public static function enabled() {
		$s = ARNSMESU_Commerce::settings();
		return class_exists( 'WooCommerce' ) && ! empty( $s['enabled'] ) && ! empty( $s['stock_bar'] ) && ! ARNSMESU_Pro_Handover::handles( 'commerce' );
	}

	public static function clean( $raw ) {
		if ( ! is_scalar( $raw ) || ! preg_match( '/^\d{1,7}(?:\.\d{1,6})?$/D', (string) $raw ) || (float) $raw > 1000000 ) {
			return null;
		}
		return wc_format_decimal( $raw, 6, true );
	}

	public static function data( $product ) {
		if ( ! self::enabled() || ! $product instanceof WC_Product || ! $product->managing_stock() || ! $product->is_in_stock() || $product->is_on_backorder() ) {
			return null;
		}
		// The carrier part of the sale service loads only while that service runs here; where ARN Smart Vendix runs its own ("payments"), its private carriers stop at the status.
		if ( ! $product->is_type( 'simple' ) || 'publish' !== $product->get_status() || ! $product->is_visible() || get_post_field( 'post_password', $product->get_id() ) || ARNSMESU_Meta::content_restricted( $product->get_id() ) || ( class_exists( 'ARNSMESU_Payments_Carrier' ) && ARNSMESU_Payments_Carrier::is_carrier( $product ) ) ) {
			return null;
		}
		$quantity = $product->get_stock_quantity();
		$reference = self::clean( $product->get_meta( self::META ) );
		if ( ! is_numeric( $quantity ) || ! is_finite( (float) $quantity ) || (float) $quantity <= 0 || null === $reference || (float) $reference <= 0 || (float) $quantity > (float) $reference ) {
			return null;
		}
		$format = get_option( 'woocommerce_stock_format', '' );
		if ( 'no_amount' === $format || ( 'low_amount' === $format && (float) $quantity > (float) wc_get_low_stock_amount( $product ) ) ) {
			return null;
		}
		return array( 'quantity' => wc_format_decimal( $quantity, 6, true ), 'reference' => $reference );
	}

	public static function html( $html, $product ) {
		if ( false !== strpos( $html, 'arnsmesu-stock-level' ) || is_admin() && ! wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_cart() || is_checkout() || is_account_page() ) {
			return $html;
		}
		$data = self::data( $product );
		if ( ! $data ) {
			return $html;
		}
		self::assets();
		/* translators: 1: Current real stock, 2: Merchant stocking target. */
		$label = sprintf( __( '%1$s in stock; stocking target %2$s', 'arn-smart-site-utilities-for-elementor' ), $data['quantity'], $data['reference'] );
		return $html . '<progress class="arnsmesu-stock-level" value="' . esc_attr( $data['quantity'] ) . '" max="' . esc_attr( $data['reference'] ) . '" aria-label="' . esc_attr( $label ) . '">' . esc_html( $label ) . '</progress>';
	}

	public static function field() {
		global $product_object;
		if ( ! self::enabled() || ! $product_object instanceof WC_Product || ! $product_object->is_type( 'simple' ) ) {
			return;
		}
		woocommerce_wp_text_input( array( 'id' => self::FIELD, 'label' => __( 'Stock bar reference', 'arn-smart-site-utilities-for-elementor' ), 'type' => 'number', 'value' => $product_object->get_meta( self::META ), 'custom_attributes' => array( 'min' => '0', 'max' => '1000000', 'step' => 'any' ), 'description' => __( 'Your stocking target for the bar. Zero disables it. WooCommerce stock visibility is respected.', 'arn-smart-site-utilities-for-elementor' ) ) );
		echo '<input type="hidden" name="' . esc_attr( self::NONCE ) . '" value="' . esc_attr( wp_create_nonce( 'arnsmesu_cx_stock_' . $product_object->get_id() ) ) . '">';
	}

	public static function save_value( $product, $raw, $nonce, $owner_id ) {
		if ( ! self::enabled() || ! $product instanceof WC_Product || ! $product->is_type( 'simple' ) || ! current_user_can( 'edit_post', $product->get_id() ) || ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'arnsmesu_cx_stock_' . $owner_id ) ) {
			return false;
		}
		$value = '' === $raw ? '0' : self::clean( $raw );
		if ( null === $value ) {
			return false;
		}
		(float) $value > 0 ? $product->update_meta_data( self::META, $value ) : $product->delete_meta_data( self::META );
		return true;
	}

	public static function save( $product ) {
		if ( isset( $_POST[ self::FIELD ] ) ) {
			self::save_value( $product, wp_unslash( $_POST[ self::FIELD ] ), $_POST[ self::NONCE ] ?? '', $product->get_id() );
		}
	}

}
