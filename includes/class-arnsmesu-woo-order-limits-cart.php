<?php
/**
 * Order limits in the store (VDX-F-039): quantity fields, add to cart, cart
 * updates, the cart and the checkout.
 *
 * Quantity fields: WooCommerce's product quantity filters
 * (woocommerce_quantity_input_min / _max / _step) give a product its minimum,
 * maximum and multiple. They reach the product page, the Add to Cart with
 * Options block, the variation data of the variation form and the Store API's
 * quantity limits of products and cart lines, which the Cart and Checkout blocks
 * and the product blocks use. The classic cart prints its fields with a minimum
 * of 0 (WooCommerce's own): woocommerce_quantity_input_args raises it to the
 * product's minimum. The add to cart buttons of product lists add the minimum.
 * Before WooCommerce 10.1 the variation data does not go through those filters:
 * woocommerce_available_variation gives it the maximum.
 * A variable product's limits count all of its variations together, so its
 * fields keep a minimum of 1 and no multiple; their maximum is the product's.
 * The maximum of a field is also the lowest maximum quantity of the product's
 * categories and of the cart.
 *
 * Checks:
 * - adding to the cart (woocommerce_add_to_cart_validation: the product form,
 *   AJAX add to cart and the Store API) and changing a quantity
 *   (woocommerce_update_cart_validation in the classic cart,
 *   woocommerce_store_api_cart_item_quantity_validation in the blocks) refuse a
 *   quantity above a maximum of the product, a category or the cart; minimums,
 *   multiples and amounts can still change while the customer shops;
 * - woocommerce_check_cart_items checks every limit in the classic cart and
 *   checkout and when the checkout is placed; the Store API runs it too while it
 *   builds the cart's errors and before it places an order, so the Cart and
 *   Checkout blocks show the same messages and refuse the order. The classic
 *   cart hides its "Proceed to checkout" button meanwhile.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Limits_Cart {

	/** @var array<int,array> Limits of products by product ID, for this request. */
	private static $products = array();

	/** @var array<int,int[]> Categories of products (with their parent categories) by product ID, for this request. */
	private static $product_categories = array();

	/** @var array<int,array> Limits of categories by term ID, for this request. */
	private static $categories = array();

	public static function init() {
		add_filter( 'woocommerce_quantity_input_min', array( __CLASS__, 'quantity_min' ), 20, 2 );
		add_filter( 'woocommerce_quantity_input_max', array( __CLASS__, 'quantity_max' ), 20, 2 );
		add_filter( 'woocommerce_quantity_input_step', array( __CLASS__, 'quantity_step' ), 20, 2 );
		add_filter( 'woocommerce_quantity_input_args', array( __CLASS__, 'quantity_args' ), 20, 2 );
		add_filter( 'woocommerce_loop_add_to_cart_args', array( __CLASS__, 'loop_args' ), 20, 2 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_data' ), 20, 3 );

		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add_to_cart' ), 30, 4 );
		add_filter( 'woocommerce_update_cart_validation', array( __CLASS__, 'validate_cart_update' ), 30, 4 );
		add_filter( 'woocommerce_store_api_cart_item_quantity_validation', array( __CLASS__, 'validate_store_api_quantity' ), 10, 4 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart_items' ), 20 );
	}

	/* Limits --------------------------------------------------------------------- */

	/**
	 * The limits of a product (ARNSMESU_Woo_Order_Limits::clean_rule()).
	 *
	 * @param int $product_id Product ID; for a variation, its parent's.
	 * @return array{min:int,max:int,step:int}
	 */
	public static function product_rule( $product_id ) {
		$product_id = absint( $product_id );

		if ( ! isset( self::$products[ $product_id ] ) ) {
			$product = $product_id ? wc_get_product( $product_id ) : null;

			if ( $product instanceof WC_Product ) {
				$rule = ARNSMESU_Woo_Order_Limits::clean_rule(
					$product->get_meta( ARNSMESU_Woo_Order_Limits::META_MIN_QTY ),
					$product->get_meta( ARNSMESU_Woo_Order_Limits::META_MAX_QTY ),
					$product->get_meta( ARNSMESU_Woo_Order_Limits::META_STEP )
				);
			} else {
				$rule = ARNSMESU_Woo_Order_Limits::clean_rule( 0, 0, 1 );
			}

			self::$products[ $product_id ] = $rule;
		}

		return self::$products[ $product_id ];
	}

	/**
	 * The limits of a product category: quantities and amounts; 0 for no limit.
	 *
	 * @param int $term_id Category ID.
	 * @return array{min_qty:int,max_qty:int,min_amount:float,max_amount:float}
	 */
	public static function category_rule( $term_id ) {
		$term_id = absint( $term_id );

		if ( ! isset( self::$categories[ $term_id ] ) ) {
			$min_qty    = ARNSMESU_Woo_Order_Limits::clean_quantity( get_term_meta( $term_id, ARNSMESU_Woo_Order_Limits::META_MIN_QTY, true ) );
			$max_qty    = ARNSMESU_Woo_Order_Limits::clean_quantity( get_term_meta( $term_id, ARNSMESU_Woo_Order_Limits::META_MAX_QTY, true ) );
			$min_amount = (float) ARNSMESU_Woo_Order_Limits::clean_amount( get_term_meta( $term_id, ARNSMESU_Woo_Order_Limits::META_MIN_AMOUNT, true ) );
			$max_amount = (float) ARNSMESU_Woo_Order_Limits::clean_amount( get_term_meta( $term_id, ARNSMESU_Woo_Order_Limits::META_MAX_AMOUNT, true ) );

			self::$categories[ $term_id ] = array(
				'min_qty'    => $min_qty,
				'max_qty'    => $max_qty && $max_qty < $min_qty ? $min_qty : $max_qty,
				'min_amount' => $min_amount,
				'max_amount' => $max_amount && $max_amount < $min_amount ? $min_amount : $max_amount,
			);
		}

		return self::$categories[ $term_id ];
	}

	/**
	 * The limits of the whole cart (the panel settings), in the same form as
	 * category_rule().
	 *
	 * @return array{min_qty:int,max_qty:int,min_amount:float,max_amount:float}
	 */
	public static function cart_rule() {
		$settings = ARNSMESU_Woo_Order_Limits::settings();

		return array(
			'min_qty'    => ARNSMESU_Woo_Order_Limits::clean_quantity( $settings['min_qty'] ),
			'max_qty'    => ARNSMESU_Woo_Order_Limits::clean_quantity( $settings['max_qty'] ),
			'min_amount' => (float) ARNSMESU_Woo_Order_Limits::clean_amount( $settings['min_amount'] ),
			'max_amount' => (float) ARNSMESU_Woo_Order_Limits::clean_amount( $settings['max_amount'] ),
		);
	}

	/**
	 * The categories a product counts in: its own and their parent categories.
	 *
	 * @param int $product_id Product ID; for a variation, its parent's.
	 * @return int[]
	 */
	private static function product_categories( $product_id ) {
		$product_id = absint( $product_id );

		if ( ! isset( self::$product_categories[ $product_id ] ) ) {
			$term_ids = array();

			foreach ( wc_get_product_term_ids( $product_id, 'product_cat' ) as $term_id ) {
				$term_ids[] = (int) $term_id;

				foreach ( get_ancestors( (int) $term_id, 'product_cat', 'taxonomy' ) as $ancestor_id ) {
					$term_ids[] = (int) $ancestor_id;
				}
			}

			self::$product_categories[ $product_id ] = array_values( array_unique( $term_ids ) );
		}

		return self::$product_categories[ $product_id ];
	}

	/**
	 * Whether a product's limits count all of its variations together: a variable
	 * product and its variations.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	private static function counts_together( $product ) {
		return $product instanceof WC_Product_Variable || $product instanceof WC_Product_Variation;
	}

	/**
	 * The product whose limits apply: the parent of a variation, the product
	 * itself otherwise.
	 *
	 * @param WC_Product $product Product.
	 * @return int
	 */
	private static function owner_id( $product ) {
		return $product instanceof WC_Product_Variation ? (int) $product->get_parent_id() : (int) $product->get_id();
	}

	/**
	 * The largest quantity one cart line of a product can have: the lowest
	 * maximum of the product, its categories and the cart; 0 for none.
	 *
	 * @param WC_Product $product Product.
	 * @return int
	 */
	private static function line_max( $product ) {
		$owner  = self::owner_id( $product );
		$limits = array( self::product_rule( $owner )['max'] );

		foreach ( self::product_categories( $owner ) as $term_id ) {
			$limits[] = self::category_rule( $term_id )['max_qty'];
		}

		$limits[] = self::cart_rule()['max_qty'];
		$limits   = array_filter( $limits );

		return $limits ? (int) min( $limits ) : 0;
	}

	/* Quantity fields -------------------------------------------------------------- */

	/**
	 * @param int|float       $min     Minimum quantity.
	 * @param WC_Product|null $product Product.
	 * @return int|float
	 */
	public static function quantity_min( $min, $product ) {
		if ( ! $product instanceof WC_Product || self::counts_together( $product ) ) {
			return $min;
		}

		$rule = self::product_rule( $product->get_id() );

		return $rule['min'] > (float) $min ? $rule['min'] : $min;
	}

	/**
	 * @param int|float       $max     Maximum quantity, -1 or empty for none.
	 * @param WC_Product|null $product Product.
	 * @return int|float
	 */
	public static function quantity_max( $max, $product ) {
		if ( ! $product instanceof WC_Product ) {
			return $max;
		}

		$limit = self::line_max( $product );

		if ( ! $limit ) {
			return $max;
		}

		return (float) $max > 0 ? min( (float) $max, $limit ) : $limit;
	}

	/**
	 * @param int|float       $step    Quantity step.
	 * @param WC_Product|null $product Product.
	 * @return int|float
	 */
	public static function quantity_step( $step, $product ) {
		if ( ! $product instanceof WC_Product || self::counts_together( $product ) ) {
			return $step;
		}

		$rule = self::product_rule( $product->get_id() );

		return $rule['step'] > 1 ? $rule['step'] : $step;
	}

	/**
	 * The classic cart gives its fields a minimum of 0: a product with a minimum
	 * gets it there too (the line is removed with its remove link). A field
	 * printed elsewhere with a value below its minimum starts at the minimum.
	 *
	 * @param array           $args    Quantity field arguments.
	 * @param WC_Product|null $product Product.
	 * @return array
	 */
	public static function quantity_args( $args, $product ) {
		if ( ! is_array( $args ) || ! $product instanceof WC_Product ) {
			return $args;
		}

		$in_cart = isset( $args['input_name'] ) && 0 === strpos( (string) $args['input_name'], 'cart[' );

		if ( $in_cart ) {
			if ( ! self::counts_together( $product ) && ! $product->is_sold_individually() ) {
				$rule = self::product_rule( $product->get_id() );

				if ( $rule['min'] > ( isset( $args['min_value'] ) ? (float) $args['min_value'] : 0 ) ) {
					$args['min_value'] = $rule['min'];
				}
			}

			return $args;
		}

		if ( isset( $args['input_value'], $args['min_value'] ) && '' !== $args['input_value'] && (float) $args['input_value'] < (float) $args['min_value'] ) {
			$args['input_value'] = $args['min_value'];
		}

		return $args;
	}

	/**
	 * The add to cart button of a product list adds the product's minimum.
	 *
	 * @param array      $args    Button arguments.
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function loop_args( $args, $product ) {
		if ( ! is_array( $args ) || ! $product instanceof WC_Product || self::counts_together( $product ) ) {
			return $args;
		}

		$rule     = self::product_rule( $product->get_id() );
		$quantity = isset( $args['quantity'] ) ? (float) $args['quantity'] : 1;

		if ( $rule['min'] > $quantity ) {
			$args['quantity'] = $rule['min'];
		}

		return $args;
	}

	/**
	 * The variation data of the variation form: before WooCommerce 10.1 its
	 * max_qty is the variation's stock, without the product quantity filters. A
	 * maximum the data already keeps (from those filters, or a lower stock) stays.
	 *
	 * @param array      $data      Variation data.
	 * @param WC_Product $product   Variable product.
	 * @param WC_Product $variation Variation.
	 * @return array
	 */
	public static function variation_data( $data, $product, $variation ) {
		if ( ! is_array( $data ) || ! $variation instanceof WC_Product ) {
			return $data;
		}

		$limit   = self::line_max( $variation );
		$current = isset( $data['max_qty'] ) ? (float) $data['max_qty'] : 0;

		if ( $limit && ( $current <= 0 || $current > $limit ) ) {
			$data['max_qty'] = $limit;
		}

		return $data;
	}

	/* Checks ------------------------------------------------------------------------ */

	/**
	 * Adding to the cart: refused when it would take the product, one of its
	 * categories or the cart above a maximum quantity.
	 *
	 * @param bool      $passed       Whether the earlier checks passed.
	 * @param int       $product_id   Product ID (the parent of a variation).
	 * @param int|float $quantity     Quantity added.
	 * @param int       $variation_id Variation ID, 0 for none.
	 * @return bool
	 */
	public static function validate_add_to_cart( $passed, $product_id, $quantity, $variation_id = 0 ) {
		if ( ! $passed || ! WC()->cart ) {
			return $passed;
		}

		$product = wc_get_product( $variation_id ? $variation_id : $product_id );

		if ( ! $product instanceof WC_Product ) {
			return $passed;
		}

		$message = self::max_error( WC()->cart, $product, (float) $quantity );

		if ( '' === $message ) {
			return $passed;
		}

		wc_add_notice( $message, 'error' );

		return false;
	}

	/**
	 * A new quantity in the classic cart: refused above a maximum quantity.
	 *
	 * @param bool      $passed        Whether the earlier checks passed.
	 * @param string    $cart_item_key Cart line key.
	 * @param array     $values        Cart line.
	 * @param int|float $quantity      New quantity.
	 * @return bool
	 */
	public static function validate_cart_update( $passed, $cart_item_key, $values, $quantity ) {
		if ( ! $passed || ! WC()->cart || ! isset( $values['data'] ) || ! $values['data'] instanceof WC_Product ) {
			return $passed;
		}

		$current = isset( $values['quantity'] ) ? (float) $values['quantity'] : 0;
		$message = self::max_error( WC()->cart, $values['data'], (float) $quantity - $current );

		if ( '' === $message ) {
			return $passed;
		}

		wc_add_notice( $message, 'error' );

		return false;
	}

	/**
	 * A new quantity of a cart line in the Cart block (Store API, WooCommerce
	 * 11.2 and later): refused above a maximum quantity.
	 *
	 * @param true|WP_Error $valid     Result so far.
	 * @param int|float     $quantity  New quantity of the line.
	 * @param WC_Product    $product   Product of the line.
	 * @param array         $cart_item Cart line, with its quantity before the change.
	 * @return true|WP_Error
	 */
	public static function validate_store_api_quantity( $valid, $quantity, $product, $cart_item ) {
		if ( is_wp_error( $valid ) || ! $product instanceof WC_Product || ! WC()->cart ) {
			return $valid;
		}

		$current = isset( $cart_item['quantity'] ) ? (float) $cart_item['quantity'] : 0;
		$message = self::max_error( WC()->cart, $product, (float) $quantity - $current );

		return '' === $message ? $valid : new WP_Error( 'arnsmesu_order_limits', $message );
	}

	/**
	 * Every limit, in the classic cart and checkout, when an order is placed and
	 * in the Store API's cart check.
	 */
	public static function check_cart_items() {
		$cart = WC()->cart;

		if ( ! $cart || $cart->is_empty() ) {
			return;
		}

		$errors = self::cart_errors( $cart );

		foreach ( $errors as $message ) {
			if ( ! wc_has_notice( $message, 'error' ) ) {
				wc_add_notice( $message, 'error' );
			}
		}

		// The classic cart offers no way to the checkout while the cart is outside a limit.
		if ( $errors && is_cart() ) {
			remove_action( 'woocommerce_proceed_to_checkout', 'woocommerce_button_proceed_to_checkout', 20 );
		}
	}

	/**
	 * The messages of every limit the cart is outside of: products, then
	 * categories, then the cart. A cart without a line that counts (only payment
	 * lines, for example) has no limit to meet.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return string[]
	 */
	public static function cart_errors( $cart ) {
		$tally  = self::tally( $cart );
		$errors = array();

		if ( ! $tally['products'] ) {
			return $errors;
		}

		foreach ( $tally['products'] as $product_id => $line ) {
			$rule  = self::product_rule( $product_id );
			$label = self::product_label( $line['product'] );

			if ( $rule['min'] && $line['qty'] < $rule['min'] ) {
				$errors[] = self::message( 'min_qty', $label, self::quantity_text( $rule['min'] ), self::quantity_text( $line['qty'] ) );
			} elseif ( $rule['max'] && $line['qty'] > $rule['max'] ) {
				$errors[] = self::message( 'max_qty', $label, self::quantity_text( $rule['max'] ), self::quantity_text( $line['qty'] ) );
			} elseif ( $rule['step'] > 1 && ! self::is_multiple( $line['qty'], $rule['step'] ) ) {
				$errors[] = self::message( 'step', $label, self::quantity_text( $rule['step'] ), self::quantity_text( $line['qty'] ) );
			}
		}

		foreach ( $tally['categories'] as $term_id => $line ) {
			$term = get_term( $term_id, 'product_cat' );

			if ( ! $term instanceof WP_Term ) {
				continue;
			}

			/* translators: %s: Product category name. */
			$label  = sprintf( __( 'Products from the "%s" category', 'arn-smart-site-utilities-for-elementor' ), esc_html( $term->name ) );
			$errors = array_merge( $errors, self::total_errors( self::category_rule( $term_id ), $label, $line['qty'], $line['amount'] ) );
		}

		return array_merge( $errors, self::total_errors( self::cart_rule(), __( 'Your order', 'arn-smart-site-utilities-for-elementor' ), $tally['qty'], $tally['amount'] ) );
	}

	/**
	 * The messages of the quantity and amount limits of a category or the cart.
	 *
	 * @param array  $rule   Limits (category_rule(), cart_rule()).
	 * @param string $label  What the limits are for, ready for HTML.
	 * @param float  $qty    Quantity in the cart.
	 * @param float  $amount Amount in the cart.
	 * @return string[]
	 */
	private static function total_errors( $rule, $label, $qty, $amount ) {
		$errors = array();

		if ( $rule['min_qty'] && $qty < $rule['min_qty'] ) {
			$errors[] = self::message( 'min_qty', $label, self::quantity_text( $rule['min_qty'] ), self::quantity_text( $qty ) );
		} elseif ( $rule['max_qty'] && $qty > $rule['max_qty'] ) {
			$errors[] = self::message( 'max_qty', $label, self::quantity_text( $rule['max_qty'] ), self::quantity_text( $qty ) );
		}

		$decimals = wc_get_price_decimals();
		$amount   = round( $amount, $decimals );
		$minimum  = round( $rule['min_amount'], $decimals );
		$maximum  = round( $rule['max_amount'], $decimals );

		if ( $minimum && $amount < $minimum ) {
			$errors[] = self::message( 'min_amount', $label, wc_price( $minimum ), wc_price( $amount ) );
		} elseif ( $maximum && $amount > $maximum ) {
			$errors[] = self::message( 'max_amount', $label, wc_price( $maximum ), wc_price( $amount ) );
		}

		return $errors;
	}

	/**
	 * The message when a change would take the product, one of its categories or
	 * the cart above a maximum quantity; empty when it would not.
	 *
	 * @param WC_Cart    $cart    Cart before the change.
	 * @param WC_Product $product Product whose quantity changes.
	 * @param float      $delta   Quantity added (negative for less).
	 * @return string
	 */
	private static function max_error( $cart, $product, $delta ) {
		if ( $delta <= 0 ) {
			return '';
		}

		$tally = self::tally( $cart );
		$owner = self::owner_id( $product );
		$rule  = self::product_rule( $owner );
		$have  = isset( $tally['products'][ $owner ] ) ? $tally['products'][ $owner ]['qty'] : 0;

		if ( $rule['max'] && $have + $delta > $rule['max'] ) {
			return self::message( 'max_change', self::product_label( $product ), self::quantity_text( $rule['max'] ), self::quantity_text( $have + $delta ) );
		}

		foreach ( self::product_categories( $owner ) as $term_id ) {
			$category = self::category_rule( $term_id );
			$have     = isset( $tally['categories'][ $term_id ] ) ? $tally['categories'][ $term_id ]['qty'] : 0;
			$term     = get_term( $term_id, 'product_cat' );

			if ( $category['max_qty'] && $have + $delta > $category['max_qty'] && $term instanceof WP_Term ) {
				/* translators: %s: Product category name. */
				$label = sprintf( __( 'Products from the "%s" category', 'arn-smart-site-utilities-for-elementor' ), esc_html( $term->name ) );

				return self::message( 'max_change', $label, self::quantity_text( $category['max_qty'] ), self::quantity_text( $have + $delta ) );
			}
		}

		$cart_rule = self::cart_rule();

		if ( $cart_rule['max_qty'] && $tally['qty'] + $delta > $cart_rule['max_qty'] ) {
			return self::message( 'max_change', __( 'Your order', 'arn-smart-site-utilities-for-elementor' ), self::quantity_text( $cart_rule['max_qty'] ), self::quantity_text( $tally['qty'] + $delta ) );
		}

		return '';
	}

	/**
	 * What the cart holds as the limits count it:
	 * - products: product ID (a variation's parent) => quantity and a product;
	 * - categories: term ID => quantity and amount (parent categories included);
	 * - qty, amount: the whole cart.
	 * Amounts are each line's total after coupon discounts, with its tax when the
	 * cart shows prices with tax; shipping and fees are not cart lines.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return array
	 */
	private static function tally( $cart ) {
		$with_tax = $cart->display_prices_including_tax();
		$tally    = array(
			'products'   => array(),
			'categories' => array(),
			'qty'        => 0.0,
			'amount'     => 0.0,
		);

		foreach ( $cart->get_cart() as $item ) {
			if ( ! self::counts_item( $item ) ) {
				continue;
			}

			$product_id = (int) $item['product_id'];
			$qty        = (float) $item['quantity'];
			$amount     = ( isset( $item['line_total'] ) ? (float) $item['line_total'] : 0.0 ) + ( $with_tax && isset( $item['line_tax'] ) ? (float) $item['line_tax'] : 0.0 );

			if ( ! isset( $tally['products'][ $product_id ] ) ) {
				$tally['products'][ $product_id ] = array(
					'qty'     => 0.0,
					'product' => $item['data'],
				);
			}
			$tally['products'][ $product_id ]['qty'] += $qty;

			foreach ( self::product_categories( $product_id ) as $term_id ) {
				if ( ! isset( $tally['categories'][ $term_id ] ) ) {
					$tally['categories'][ $term_id ] = array(
						'qty'    => 0.0,
						'amount' => 0.0,
					);
				}
				$tally['categories'][ $term_id ]['qty']    += $qty;
				$tally['categories'][ $term_id ]['amount'] += $amount;
			}

			$tally['qty']    += $qty;
			$tally['amount'] += $amount;
		}

		return $tally;
	}

	/**
	 * Whether a cart line counts for the limits: every product line, unless
	 * another part of this plugin leaves it out (the payment lines of
	 * ARNSMESU_Payments).
	 *
	 * @param array $item Cart line.
	 * @return bool
	 */
	private static function counts_item( $item ) {
		if ( ! isset( $item['data'], $item['product_id'], $item['quantity'] ) || ! $item['data'] instanceof WC_Product ) {
			return false;
		}

		/**
		 * Whether a cart line counts for the order limits.
		 *
		 * @since 4.0.0
		 *
		 * @param bool  $counts Whether it counts.
		 * @param array $item   Cart line.
		 */
		return (bool) apply_filters( 'arnsmesu/woo_order_limits/counts_item', true, $item );
	}

	/* Messages ---------------------------------------------------------------------- */

	/**
	 * A product as the messages name it, ready for HTML.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return string
	 */
	private static function product_label( $product ) {
		$name = esc_html( wp_strip_all_tags( $product->get_title() ) );

		if ( self::counts_together( $product ) ) {
			/* translators: %s: Name of a variable product, whose limits count all of its variations together. */
			return sprintf( __( '"%s" (all options together)', 'arn-smart-site-utilities-for-elementor' ), $name );
		}

		/* translators: %s: Product name. */
		return sprintf( __( '"%s"', 'arn-smart-site-utilities-for-elementor' ), $name );
	}

	/**
	 * One message.
	 *
	 * @param string $kind  min_qty, max_qty, step, min_amount, max_amount or max_change.
	 * @param string $label What the limit is for (a product, a category or the order), ready for HTML.
	 * @param string $limit The limit, ready for HTML.
	 * @param string $have  What the cart has (or would have), ready for HTML.
	 * @return string
	 */
	private static function message( $kind, $label, $limit, $have ) {
		switch ( $kind ) {
			case 'min_qty':
				/* translators: 1: What the limit is for: a product name in quotes, Products from the "…" category, or Your order. 2: Minimum quantity. 3: Quantity in the cart. */
				$text = __( '%1$s: the minimum order quantity is %2$s, and your cart has %3$s.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'max_qty':
				/* translators: 1: What the limit is for: a product name in quotes, Products from the "…" category, or Your order. 2: Maximum quantity. 3: Quantity in the cart. */
				$text = __( '%1$s: the maximum order quantity is %2$s, and your cart has %3$s.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'step':
				/* translators: 1: Product name in quotes. 2: The number the quantity must be a multiple of. 3: Quantity in the cart. */
				$text = __( '%1$s: the quantity must be a multiple of %2$s, and your cart has %3$s.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'min_amount':
				/* translators: 1: What the limit is for: Products from the "…" category, or Your order. 2: Minimum amount. 3: Amount in the cart. */
				$text = __( '%1$s: the minimum order amount is %2$s, and your cart has %3$s.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'max_amount':
				/* translators: 1: What the limit is for: Products from the "…" category, or Your order. 2: Maximum amount. 3: Amount in the cart. */
				$text = __( '%1$s: the maximum order amount is %2$s, and your cart has %3$s.', 'arn-smart-site-utilities-for-elementor' );
				break;
			default:
				/* translators: 1: What the limit is for: a product name in quotes, Products from the "…" category, or Your order. 2: Maximum quantity. 3: Quantity the cart would have after adding or changing a product. */
				$text = __( '%1$s: the maximum order quantity is %2$s. With this change your cart would have %3$s.', 'arn-smart-site-utilities-for-elementor' );
		}

		return sprintf( $text, $label, $limit, $have );
	}

	/**
	 * A quantity for the messages.
	 *
	 * @param float $quantity Quantity.
	 * @return string
	 */
	private static function quantity_text( $quantity ) {
		$quantity = (float) $quantity;

		return number_format_i18n( $quantity, floor( $quantity ) === $quantity ? 0 : 2 );
	}

	/**
	 * Whether a quantity is a multiple of a step (with a tolerance for decimal quantities).
	 *
	 * @param float $quantity Quantity.
	 * @param int   $step     Step.
	 * @return bool
	 */
	private static function is_multiple( $quantity, $step ) {
		$ratio = (float) $quantity / $step;

		return abs( $ratio - round( $ratio ) ) < 0.0001;
	}
}
