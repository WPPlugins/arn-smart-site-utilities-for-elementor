<?php
/**
 * Quantity discounts: the tiers of products and the prices of the cart
 * (VDX-F-038).
 *
 * apply() works out the cart on woocommerce_before_calculate_totals (and when
 * the cart is read from the session, so the mini cart shows the same prices):
 * each line takes the tier its product's whole quantity in the cart reaches
 * (variations and lines together) and that tier's price becomes the line's
 * product price (set_price()); a line without a tier keeps its own price. The
 * price a product had before the module changed it is kept for the request, so
 * the totals can be calculated again and again. Prices are worked out from the
 * product's own price ("edit" context; in a pricing zone the zone's price,
 * ARNSMESU_Woo_Zones::base_price()). Product option extensions add their
 * option prices on top of the discounted price (PPOM after the other extensions
 * priced the product), so the tier is taken off the product's price only and the
 * options keep their full price. Everything is read once per request.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Discount_Rules_Engine {

	/** @var SplObjectStorage|null Price of each cart product before the module changed it, for this request: zone (ID, '' for none), price, other (another code had set it). */
	private static $bases = null;

	/** @var array<string,array> The discount of each cart line of the last calculation, by cart item key. */
	private static $applied = array();

	/** @var array<int,array[]> Quantity tiers by product ID, for this request. */
	private static $tiers = array();

	/**
	 * The quantity tiers of a product.
	 *
	 * @param int $product_id Product ID; for a variation, its parent's.
	 * @return array[]
	 */
	public static function product_tiers( $product_id ) {
		$product_id = absint( $product_id );

		if ( ! isset( self::$tiers[ $product_id ] ) ) {
			$product                    = $product_id ? wc_get_product( $product_id ) : null;
			self::$tiers[ $product_id ] = $product instanceof WC_Product ? ARNSMESU_Woo_Discount_Rules::clean_tiers( $product->get_meta( ARNSMESU_Woo_Discount_Rules::META_TIERS ) ) : array();
		}

		return self::$tiers[ $product_id ];
	}

	/**
	 * The product whose tiers count: the parent of a variation.
	 *
	 * @param WC_Product $product Product.
	 * @return int
	 */
	public static function owner_id( $product ) {
		return $product instanceof WC_Product_Variation ? (int) $product->get_parent_id() : (int) $product->get_id();
	}

	/**
	 * Whether a cart line takes discounts: a product with a quantity, unless
	 * another part of this plugin leaves it out.
	 *
	 * @param array $item Cart line.
	 * @return bool
	 */
	public static function counts_line( $item ) {
		if ( ! is_array( $item ) || ! isset( $item['data'], $item['product_id'], $item['quantity'] ) || ! $item['data'] instanceof WC_Product || (float) $item['quantity'] <= 0 ) {
			return false;
		}

		/**
		 * Whether a cart line takes part in the Quantity Discounts. Other parts of this
		 * plugin answer false for lines whose price they own (4.0.0: the payment lines
		 * of ARNSMESU_Payments, which take no discount unless their kind allows it).
		 *
		 * @since 4.0.0
		 *
		 * @param bool  $counts Whether the line counts.
		 * @param array $item   Cart line.
		 */
		return (bool) apply_filters( 'arnsmesu/woo_discount_rules/counts_line', true, $item );
	}

	/**
	 * The price of a cart product before the module changed it: its own price
	 * (in a pricing zone the zone's price, VDX-D-04) the first time the module
	 * meets it in this request. When the visitor's zone changes later in the
	 * request (a new country at checkout), the price is taken again from the
	 * product's saved prices in the new zone; a price other code had set before
	 * the module met the product is kept.
	 *
	 * @param WC_Product $product Product of a cart line.
	 * @return float
	 */
	public static function base_price( $product ) {
		if ( null === self::$bases ) {
			self::$bases = new SplObjectStorage();
		}

		$zone = ARNSMESU_Woo_Zones::current();
		$zone = $zone ? (string) $zone['id'] : '';

		if ( ! isset( self::$bases[ $product ] ) ) {
			self::$bases[ $product ] = array(
				'zone'  => $zone,
				'price' => (float) ARNSMESU_Woo_Zones::base_price( $product ),
				'other' => array_key_exists( 'price', $product->get_changes() ),
			);
		} elseif ( $zone !== self::$bases[ $product ]['zone'] && ! self::$bases[ $product ]['other'] ) {
			self::$bases[ $product ] = array(
				'zone'  => $zone,
				'price' => (float) ARNSMESU_Woo_Zones::saved_price( $product ),
				'other' => false,
			);
		}

		return (float) self::$bases[ $product ]['price'];
	}

	/**
	 * A price after a tier; never above the price itself.
	 *
	 * @param string $type  percent or price (price per item).
	 * @param string $value The discount.
	 * @param float  $base  Price.
	 * @return float
	 */
	public static function price_for( $type, $value, $base ) {
		$value = (float) $value;
		$price = 'percent' === $type ? $base * ( 100 - min( 100, $value ) ) / 100 : $value;

		return max( 0.0, min( $base, $price ) );
	}

	/**
	 * The tier of a quantity: the last tier it reaches.
	 *
	 * @param array[] $tiers Tiers of a product.
	 * @param float   $qty   Quantity.
	 * @return array|null
	 */
	public static function tier_for( array $tiers, $qty ) {
		$found = null;

		foreach ( $tiers as $tier ) {
			if ( $qty >= $tier['qty'] ) {
				$found = $tier;
			}
		}

		return $found;
	}

	/* The cart ------------------------------------------------------------------------ */

	/**
	 * Works out the tiers of the cart and gives each line its price.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function apply( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		$lines         = array();
		$totals        = array();
		self::$applied = array();

		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! self::counts_line( $item ) ) {
				continue;
			}

			$owner            = (int) $item['product_id'];
			$lines[ $key ]    = array(
				'owner' => $owner,
				'qty'   => (float) $item['quantity'],
				'base'  => self::base_price( $item['data'] ),
				'data'  => $item['data'],
			);
			$totals[ $owner ] = ( isset( $totals[ $owner ] ) ? $totals[ $owner ] : 0 ) + (float) $item['quantity'];
		}

		foreach ( $lines as $key => $line ) {
			$tier  = self::tier_for( self::product_tiers( $line['owner'] ), $totals[ $line['owner'] ] );
			$price = $tier ? self::price_for( $tier['type'], $tier['value'], $line['base'] ) : $line['base'];

			if ( $price >= $line['base'] ) {
				$line['data']->set_price( $line['base'] );
				continue;
			}

			$line['data']->set_price( $price );
			self::$applied[ $key ] = array(
				'regular' => $line['base'],
				'price'   => $price,
				'qty'     => $line['qty'],
				'label'   => __( 'Quantity discount', 'arn-smart-site-utilities-for-elementor' ),
				'value'   => self::discount_text( $tier['type'], $tier['value'], $line['data'] ),
			);
		}
	}

	/**
	 * The discount of a cart line of the last calculation: regular and price
	 * (per item), qty, label and value; null without one.
	 *
	 * @param string $key Cart item key.
	 * @return array|null
	 */
	public static function applied( $key ) {
		return isset( self::$applied[ $key ] ) ? self::$applied[ $key ] : null;
	}

	/**
	 * What the tiers of the cart save, as the cart shows amounts (with or
	 * without tax).
	 *
	 * @param WC_Cart $cart Cart.
	 * @return float
	 */
	public static function savings( $cart ) {
		$total = 0.0;

		foreach ( $cart->get_cart() as $key => $item ) {
			if ( isset( self::$applied[ $key ], $item['data'] ) && $item['data'] instanceof WC_Product ) {
				$line   = self::$applied[ $key ];
				$total += self::cart_price( $item['data'], ( $line['regular'] - $line['price'] ) * $line['qty'] );
			}
		}

		return round( $total, wc_get_price_decimals() );
	}

	/**
	 * A product price or amount as the cart shows prices (tax).
	 *
	 * @param WC_Product $product Product.
	 * @param float      $price   Price, entered as product prices are.
	 * @return float
	 */
	public static function cart_price( $product, $price ) {
		$args = array(
			'price' => $price,
			'qty'   => 1,
		);

		return (float) ( WC()->cart && WC()->cart->display_prices_including_tax() ? wc_get_price_including_tax( $product, $args ) : wc_get_price_excluding_tax( $product, $args ) );
	}

	/**
	 * A product price as the shop shows prices (tax).
	 *
	 * @param WC_Product $product Product.
	 * @param float      $price   Price.
	 * @return float
	 */
	public static function shop_price( $product, $price ) {
		return (float) wc_get_price_to_display( $product, array( 'price' => $price ) );
	}

	/**
	 * A tier in words: "10% off" or "€11.90 each".
	 *
	 * @param string     $type    percent or price.
	 * @param string     $value   The discount.
	 * @param WC_Product $product Product of the line.
	 * @return string
	 */
	public static function discount_text( $type, $value, $product ) {
		if ( 'percent' === $type ) {
			/* translators: %s: Percentage number, such as 10. */
			return sprintf( __( '%s%% off', 'arn-smart-site-utilities-for-elementor' ), wc_format_localized_decimal( $value ) );
		}

		$amount = html_entity_decode( wp_strip_all_tags( wc_price( self::cart_price( $product, (float) $value ) ) ), ENT_QUOTES, 'UTF-8' );

		/* translators: %s: Price per item, such as €11.90. */
		return sprintf( __( '%s each', 'arn-smart-site-utilities-for-elementor' ), $amount );
	}

	/**
	 * The rows of a product's tier table: the quantities, the price per item and
	 * the percentage saved. The first row is the price without a tier.
	 *
	 * @param array[] $tiers Tiers.
	 * @param float   $base  Price of the product.
	 * @return array[]
	 */
	public static function tier_rows( array $tiers, $base ) {
		if ( ! $tiers ) {
			return array();
		}

		$rows = array(
			array(
				'min'     => 1,
				'max'     => $tiers[0]['qty'] - 1,
				'price'   => (float) $base,
				'percent' => 0,
			),
		);

		foreach ( $tiers as $index => $tier ) {
			$price  = self::price_for( $tier['type'], $tier['value'], $base );
			$rows[] = array(
				'min'     => $tier['qty'],
				'max'     => isset( $tiers[ $index + 1 ] ) ? $tiers[ $index + 1 ]['qty'] - 1 : 0,
				'price'   => $price,
				'percent' => $base > 0 ? (int) round( ( 1 - $price / $base ) * 100 ) : 0,
			);
		}

		return $rows;
	}
}
