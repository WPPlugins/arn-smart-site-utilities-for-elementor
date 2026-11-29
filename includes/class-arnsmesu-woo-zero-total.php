<?php
/**
 * Zero total guard (PZ-CC-03, 4.0.0): the checkout refuses a cart that this
 * plugin's own price changes take from a positive amount to zero.
 *
 * This plugin changes prices with Quantity Discounts (the price a tier gives
 * the cart lines) and Pricing Zones (the prices of the visitor's zone). A tier
 * of 100 % off, a price per item of 0, or a zone whose price change and
 * rounding take a cheap product to 0 would otherwise give the products away:
 * WooCommerce places an order of 0 without a payment. A cart is refused when
 * all of these hold:
 * - its total (shipping, fees and tax included) is zero or below;
 * - one of those changes itself took a positive price to zero or below: the
 *   price Quantity Discounts gave a line, or the zone price of a product with a
 *   price of its own;
 * - the products after those changes, before any coupon (the cart's subtotal),
 *   come to zero or below.
 * Left alone: a cart with a total to pay (shipping or a fee), products that cost
 * nothing, a WooCommerce coupon of the store owner (a 100 % coupon on its own,
 * or next to a discount of this plugin that leaves the products above zero) and
 * a line that other code takes to zero after a discount of this plugin that
 * leaves it above zero (such as the free trial of a subscription plugin). The
 * conversion and rounding of a multi-currency plugin are not price changes of
 * this plugin; the pricing zones step aside while such a plugin shows another
 * currency (ARNSMESU_Woo_Zones::applies()), and a tier is judged by the price it
 * gives, in the store currency.
 *
 * The check runs where WooCommerce checks the cart: woocommerce_check_cart_items
 * (the classic cart and checkout pages, and placing a classic order) and
 * woocommerce_store_api_cart_errors (the Store API's cart errors and its
 * checkout, which the Cart and Checkout blocks use; error code ERROR). The
 * customer reads why the order cannot be placed; a store manager also reads
 * which feature took the cart to zero. The classic cart hides its "Proceed to
 * checkout" button meanwhile. The plugin's boot loads this file and calls
 * init() while Quantity Discounts or Pricing Zones is on with WooCommerce, and
 * not while ARN Smart Vendix runs the WooCommerce tools (it checks the same
 * tiers and zones itself).
 *
 * The filter arnsmesu/woo_zero_total/block (true by default) lets such a cart
 * through when it answers false, for every cart or for one.
 *
 * Saving a quantity tier or a pricing zone that takes a product to zero shows a
 * warning in wp-admin (ARNSMESU_Woo_Discount_Rules_Admin::save_product(),
 * ARNSMESU_Woo_Zones::sanitize_settings()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Zero_Total {

	/** Store API error code of a refused cart. */
	const ERROR = 'arnsmesu_zero_total';

	/** The checks of the cart: the classic cart and checkout, and the Store API. */
	public static function init() {
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart_items' ), 30 );
		add_action( 'woocommerce_store_api_cart_errors', array( __CLASS__, 'store_api_errors' ), 10, 2 );
	}

	/**
	 * woocommerce_check_cart_items: the classic cart and checkout, and placing a
	 * classic order.
	 */
	public static function check_cart_items() {
		$cart    = WC()->cart;
		$sources = $cart instanceof WC_Cart ? self::refused( $cart ) : array();

		if ( ! $sources ) {
			return;
		}

		$message = esc_html( self::message( $sources ) );

		if ( ! wc_has_notice( $message, 'error' ) ) {
			wc_add_notice( $message, 'error' );
		}

		// The classic cart offers no way to the checkout while the order cannot be placed.
		if ( is_cart() ) {
			remove_action( 'woocommerce_proceed_to_checkout', 'woocommerce_button_proceed_to_checkout', 20 );
		}
	}

	/**
	 * woocommerce_store_api_cart_errors: the cart errors of the Store API, and
	 * its checkout, which stops before the order is placed.
	 *
	 * @param WP_Error $errors Errors of the cart.
	 * @param WC_Cart  $cart   Cart.
	 */
	public static function store_api_errors( $errors, $cart ) {
		$sources = $errors instanceof WP_Error && $cart instanceof WC_Cart ? self::refused( $cart ) : array();

		if ( $sources ) {
			$errors->add( self::ERROR, self::message( $sources ) );
		}
	}

	/**
	 * Whether the checkout refuses the cart: its total is zero or below, one of
	 * this plugin's price changes took a positive price to zero, and the products
	 * after those changes (before any coupon) come to zero or below.
	 *
	 * @param WC_Cart $cart Cart, with its totals calculated.
	 * @return string[] What lowered the cart (sources()); empty when the cart is not refused.
	 */
	public static function refused( WC_Cart $cart ) {
		$decimals = wc_get_price_decimals();

		if ( $cart->is_empty() || round( (float) $cart->get_total( 'edit' ), $decimals ) > 0 ) {
			return array();
		}

		$sources = self::sources( $cart );

		if ( ! $sources || round( (float) $cart->get_subtotal(), $decimals ) > 0 ) {
			return array();
		}

		/**
		 * Whether the checkout refuses a cart that this plugin's own price changes
		 * (Quantity Discounts, a pricing zone) take to zero. False lets it through.
		 *
		 * @since 4.0.0
		 *
		 * @param bool     $block   True by default.
		 * @param WC_Cart  $cart    Cart.
		 * @param string[] $sources What lowered the cart: quantity_discounts, zone.
		 */
		return apply_filters( 'arnsmesu/woo_zero_total/block', true, $cart, $sources ) ? $sources : array();
	}

	/**
	 * This plugin's price changes that took a positive price to zero or below,
	 * judged by the price the plugin itself works out, not by the line's last
	 * price (other code, such as the free trial of a subscription plugin, may take
	 * a line to zero after a discount of this plugin): quantity_discounts (the
	 * price a tier gave a line) and zone (the zone price of a product with a price
	 * of its own). A module that is off changes nothing: Quantity Discounts leaves
	 * its engine unloaded, a zone applies only while Pricing Zones is on.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return string[]
	 */
	public static function sources( WC_Cart $cart ) {
		$sources  = array();
		$decimals = wc_get_price_decimals();
		$tiers    = class_exists( 'ARNSMESU_Woo_Discount_Rules_Engine', false );
		$zone     = ARNSMESU_Woo_Zones::current();

		foreach ( $cart->get_cart() as $key => $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;

			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$applied = $tiers ? ARNSMESU_Woo_Discount_Rules_Engine::applied( $key ) : null;

			if ( $applied && (float) $applied['regular'] > 0 && round( (float) $applied['price'], $decimals ) <= 0 ) {
				$sources['quantity_discounts'] = true;
			}

			if ( $zone && self::zone_zeroed( $product, $zone, $decimals ) ) {
				$sources['zone'] = true;
			}
		}

		return array_keys( $sources );
	}

	/**
	 * Whether a zone takes a product with a saved price above zero to a price of
	 * zero or below (the zone's price change and rounding).
	 *
	 * @param WC_Product $product  Product of a cart line.
	 * @param array      $zone     The visitor's zone.
	 * @param int        $decimals Price decimals.
	 * @return bool
	 */
	private static function zone_zeroed( WC_Product $product, array $zone, $decimals ) {
		$data   = $product->get_data();
		$own    = isset( $data['price'] ) ? (string) $data['price'] : '';
		$prices = ARNSMESU_Woo_Zones::prices( $product, $zone );

		return '' !== $own && '' !== $prices['price'] && (float) $own > 0 && round( (float) $prices['price'], $decimals ) <= 0;
	}

	/**
	 * What the customer reads; a store manager also reads which feature took the
	 * cart to zero.
	 *
	 * @param string[] $sources What lowered the cart (sources()).
	 * @return string Plain text.
	 */
	public static function message( array $sources ) {
		$message = __( 'This order cannot be placed: the store\'s discounts take its total to zero. Please contact us to complete your order.', 'arn-smart-site-utilities-for-elementor' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return $message;
		}

		$names = array(
			'quantity_discounts' => __( 'Quantity Discounts', 'arn-smart-site-utilities-for-elementor' ),
			'zone'               => __( 'the pricing zone', 'arn-smart-site-utilities-for-elementor' ),
		);
		$found = array();

		foreach ( $sources as $source ) {
			if ( isset( $names[ $source ] ) ) {
				$found[] = $names[ $source ];
			}
		}

		/* translators: %s: Features of this plugin, such as "Quantity Discounts and the pricing zone". */
		return $message . ' ' . sprintf( __( 'Store managers only: %s took this cart from a positive amount to zero. Check those settings.', 'arn-smart-site-utilities-for-elementor' ), wp_sprintf( '%l', $found ) );
	}
}
