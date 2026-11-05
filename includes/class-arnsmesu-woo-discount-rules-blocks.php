<?php
/**
 * Quantity discounts: the script of the "You save" row in the Cart and Checkout
 * blocks, as a WooCommerce Blocks integration (VDX-F-038).
 *
 * WooCommerce adds the script handles of a block's integrations to that block's
 * own front-end script, so this script loads only on pages that render the Cart
 * or Checkout block. It reads the amount from the Store API cart data
 * (ARNSMESU_Woo_Discount_Rules_Cart::store_api_data()). Loaded only from the
 * woocommerce_blocks_{cart,checkout}_block_registration actions, where the
 * integration interface exists.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Discount_Rules_Blocks implements Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface {

	const NAME   = 'arnsmesu-discount-rules';
	const HANDLE = 'arnsmesu-woo-discount-rules-blocks';

	public function get_name() {
		return self::NAME;
	}

	public function initialize() {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}

		wp_register_script(
			self::HANDLE,
			ARNSMESU_URL . 'assets/js/woo-discount-rules-blocks.js',
			array( 'wp-element', 'wp-plugins', 'wc-blocks-checkout' ),
			ARNSMESU_VERSION,
			true
		);
	}

	public function get_script_handles() {
		return array( self::HANDLE );
	}

	public function get_editor_script_handles() {
		return array();
	}

	public function get_script_data() {
		return array();
	}
}
