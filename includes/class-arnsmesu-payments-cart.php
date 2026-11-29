<?php
/**
 * Single-price sale (4.0.0): the cart and the checkout.
 *
 * The purchase link (ARNSMESU_Payments::purchase_url()) is read on wp_loaded
 * (priority 15, before WooCommerce's add-to-cart handler at 20): the nonce of the
 * kind and object, the login rule, can_buy and the price are checked, the kind's
 * carrier goes into the cart with the payment data (kind, object and the mode
 * "full", never a price) and the customer goes to the checkout. One line per
 * object: a line of the same object in another mode gives way. A link that asks
 * for another mode (a part payment that ARN Smart Vendix offered) is refused:
 * this plugin takes the full price only.
 *
 * Price trust: every time the cart is loaded from the session, an item is added
 * or the totals are calculated (woocommerce_before_calculate_totals, priority 10,
 * before the Quantity Discounts at 20), the line takes its price and name from
 * ARNSMESU_Payments::quote() again; a line that can no longer be bought, has no
 * price, lost its kind or carrier, is not a full-price line, or carries no
 * payment data is removed. woocommerce_check_cart_items asks again at the
 * checkout, which the classic checkout and the Store API (Checkout block) both
 * run, and the order line records the quote of that moment
 * (woocommerce_checkout_create_order_line_item, which both checkouts call): kind,
 * object, mode, full price and the state "pending".
 *
 * Discounts: coupons skip payment lines unless the kind allows discounts
 * (woocommerce_coupon_get_items_to_apply); "arnsmesu/woo_discount_rules/counts_line"
 * answers the same way for the Quantity Discounts.
 *
 * The cart line data and the order meta have the same names as in ARN Smart
 * Vendix, so a cart or an order goes on when the other plugin takes over.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Payments_Cart {

	/** Key of the payment data in a cart line: kind, object and mode. */
	const KEY = 'arnvx_pay';

	/** Query arguments of the purchase link. */
	const ARG_KIND   = 'arnvx_pay';
	const ARG_OBJECT = 'arnvx_pay_object';
	const ARG_MODE   = 'arnvx_pay_mode';
	const ARG_NONCE  = 'arnvx_pay_nonce';

	/**
	 * The hooks of the cart, the checkout and the discounts.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'woocommerce_add_cart_item', array( __CLASS__, 'added_item' ) );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'refresh' ) );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'refresh' ), 10 );
		add_filter( 'woocommerce_cart_item_permalink', array( __CLASS__, 'item_permalink' ), 10, 2 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_items' ) );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line' ), 10, 4 );
		add_filter( 'woocommerce_coupon_get_items_to_apply', array( __CLASS__, 'coupon_items' ) );
		add_filter( 'arnsmesu/woo_discount_rules/counts_line', array( __CLASS__, 'discount_line' ), 10, 2 );

		if ( ! is_admin() ) {
			add_action( 'wp_loaded', array( __CLASS__, 'handle_entry' ), 15 );
		}
	}

	/* The purchase link -------------------------------------------------------- */

	/**
	 * wp_loaded (priority 15): a purchase link; any other request returns at once.
	 *
	 * @return void
	 */
	public static function handle_entry() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses whether this is a purchase link; entry() checks its nonce.
		if ( ! isset( $_GET[ self::ARG_KIND ] ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- entry() checks the nonce and cleans every value it reads.
		$result = self::entry( wp_unslash( $_GET ) );
		if ( $result['error'] instanceof WP_Error ) {
			// The notice needs a session that lasts until the next page.
			if ( ! WC()->session->has_session() ) {
				WC()->session->set_customer_session_cookie( true );
			}
			wc_add_notice( $result['error']->get_error_message(), 'error' );
		}
		wc_nocache_headers();
		wp_safe_redirect( $result['redirect'] );
		exit;
	}

	/**
	 * Carries out a purchase link.
	 *
	 * @param array $query Query arguments of the request (unslashed).
	 * @return array{redirect:string,error:WP_Error|null} Where to go, and why the object was not added.
	 */
	public static function entry( array $query ) {
		$kind      = isset( $query[ self::ARG_KIND ] ) && is_string( $query[ self::ARG_KIND ] ) ? sanitize_key( $query[ self::ARG_KIND ] ) : '';
		$object_id = isset( $query[ self::ARG_OBJECT ] ) && is_scalar( $query[ self::ARG_OBJECT ] ) ? absint( $query[ self::ARG_OBJECT ] ) : 0;
		$mode      = isset( $query[ self::ARG_MODE ] ) && is_string( $query[ self::ARG_MODE ] ) ? sanitize_key( $query[ self::ARG_MODE ] ) : ARNSMESU_Payments::MODE;
		$nonce     = isset( $query[ self::ARG_NONCE ] ) && is_string( $query[ self::ARG_NONCE ] ) ? sanitize_text_field( $query[ self::ARG_NONCE ] ) : '';
		$home      = home_url( '/' );
		$args      = ARNSMESU_Payments::kind( $kind );

		if ( ! $args || ! $object_id || ARNSMESU_Payments::MODE !== $mode ) {
			return array(
				'redirect' => $home,
				'error'    => new WP_Error( 'arnvx_pay_kind', __( 'This payment is not available.', 'arn-smart-site-utilities-for-elementor' ) ),
			);
		}

		$back = ARNSMESU_Payments::object_url( $kind, $object_id );
		$back = '' !== $back ? $back : $home;

		if ( ! wp_verify_nonce( $nonce, ARNSMESU_Payments::nonce_action( $kind, $object_id ) ) ) {
			return array(
				'redirect' => $back,
				'error'    => new WP_Error( 'arnvx_pay_nonce', __( 'The payment link has expired. Please open it again from the page.', 'arn-smart-site-utilities-for-elementor' ) ),
			);
		}

		if ( $args['requires_login'] && ! is_user_logged_in() ) {
			return array(
				'redirect' => wp_login_url( $back ),
				'error'    => new WP_Error( 'arnvx_pay_login', __( 'Please log in to pay for this item.', 'arn-smart-site-utilities-for-elementor' ) ),
			);
		}

		$added = self::add( $kind, $object_id );
		if ( is_wp_error( $added ) ) {
			return array(
				'redirect' => $back,
				'error'    => $added,
			);
		}

		return array(
			'redirect' => 'cart' === $args['redirect'] ? wc_get_cart_url() : wc_get_checkout_url(),
			'error'    => null,
		);
	}

	/**
	 * Puts an object into the cart of this request.
	 *
	 * @param string $kind      Kind.
	 * @param int    $object_id Object.
	 * @return string|WP_Error Cart item key.
	 */
	public static function add( $kind, $object_id ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return new WP_Error( 'arnvx_pay_cart', __( 'The cart is not available.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$object_id = absint( $object_id );

		$quote = ARNSMESU_Payments::quote( $kind, $object_id );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}
		$carrier = ARNSMESU_Payments_Carrier::ensure( $kind );
		if ( is_wp_error( $carrier ) ) {
			return $carrier;
		}

		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( ! self::is_line( $item ) || $item[ self::KEY ]['kind'] !== $kind || (int) $item[ self::KEY ]['object'] !== $object_id ) {
				continue;
			}
			if ( ARNSMESU_Payments::MODE === $item[ self::KEY ]['mode'] ) {
				return $key;
			}
			// A line of the same object in another mode (left in the session by ARN Smart Vendix) gives way.
			WC()->cart->remove_cart_item( $key );
		}

		$data = array(
			self::KEY => array(
				'kind'   => $kind,
				'object' => $object_id,
				'mode'   => ARNSMESU_Payments::MODE,
			),
		);
		$key  = WC()->cart->add_to_cart( $carrier, 1, 0, array(), $data );
		if ( ! $key ) {
			return new WP_Error( 'arnvx_pay_cart', __( 'This item could not be added to the cart.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $key;
	}

	/* Prices -------------------------------------------------------------------- */

	/**
	 * Whether a cart line carries payment data.
	 *
	 * @param mixed $item Cart line.
	 * @return bool
	 */
	public static function is_line( $item ) {
		return is_array( $item )
			&& isset( $item[ self::KEY ]['kind'], $item[ self::KEY ]['object'], $item[ self::KEY ]['mode'], $item['data'] )
			&& is_string( $item[ self::KEY ]['kind'] )
			&& $item['data'] instanceof WC_Product;
	}

	/**
	 * Prices a payment line: its product must be the carrier of its kind and the
	 * line a full-price one; the price, name and taxes come from the kind now.
	 *
	 * @param array $item Cart line.
	 * @return array|WP_Error The quote.
	 */
	private static function price_line( array $item ) {
		if ( ! self::is_line( $item ) || ARNSMESU_Payments::MODE !== $item[ self::KEY ]['mode'] ) {
			return new WP_Error( 'arnvx_pay_line', __( 'This payment is not available.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$data    = $item[ self::KEY ];
		$product = $item['data'];
		if ( (string) $product->get_meta( ARNSMESU_Payments_Carrier::META ) !== $data['kind'] ) {
			return new WP_Error( 'arnvx_pay_line', __( 'This payment is not available.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$quote = ARNSMESU_Payments::quote( $data['kind'], (int) $data['object'] );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}
		$product->set_price( $quote['price'] );
		$product->set_name( ARNSMESU_Payments::line_name( $data['kind'], (int) $data['object'] ) );
		// The kind's taxes now (the shop's choice, else the kind's, the class per object with a callback),
		// which the cart totals and the order line take.
		$product->set_tax_status( ARNSMESU_Payments::tax_status( $data['kind'] ) );
		$product->set_tax_class( ARNSMESU_Payments::tax_class( $data['kind'], (int) $data['object'] ) );
		return $quote;
	}

	/**
	 * woocommerce_add_cart_item: the new line gets its price and name at once.
	 *
	 * @param array $item Cart line.
	 * @return array
	 */
	public static function added_item( $item ) {
		if ( self::is_line( $item ) ) {
			self::price_line( $item );
		}
		return $item;
	}

	/**
	 * woocommerce_cart_loaded_from_session and woocommerce_before_calculate_totals
	 * (priority 10): every payment line is priced again; a line that cannot be,
	 * and a carrier line without payment data, leaves the cart.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return void
	 */
	public static function refresh( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			$is_line = self::is_line( $item );
			if ( ! $is_line && ! ( isset( $item['data'] ) && $item['data'] instanceof WC_Product && ARNSMESU_Payments_Carrier::is_carrier( $item['data'] ) ) ) {
				continue;
			}
			$quote = $is_line ? self::price_line( $item ) : new WP_Error( 'arnvx_pay_line', '' );
			if ( ! is_wp_error( $quote ) ) {
				continue;
			}
			$cart->remove_cart_item( $key );
			if ( $is_line ) {
				/* translators: 1: Name of the cart line, 2: Why it was removed. */
				wc_add_notice( sprintf( __( '"%1$s" was removed from your cart: %2$s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Payments::line_name( $item[ self::KEY ]['kind'], (int) $item[ self::KEY ]['object'] ), $quote->get_error_message() ), 'error' );
			}
		}
	}

	/**
	 * woocommerce_cart_item_permalink (classic cart and Store API): a payment line
	 * links to its object, not to the hidden carrier.
	 *
	 * @param string $permalink Product link.
	 * @param array  $item      Cart line.
	 * @return string
	 */
	public static function item_permalink( $permalink, $item ) {
		return self::is_line( $item ) ? ARNSMESU_Payments::object_url( $item[ self::KEY ]['kind'], (int) $item[ self::KEY ]['object'] ) : $permalink;
	}

	/**
	 * woocommerce_check_cart_items (cart page, classic checkout and the Store API's
	 * cart validation): every payment line is asked again; a refusal stops the
	 * checkout with its message.
	 *
	 * @return void
	 */
	public static function check_items() {
		if ( ! WC()->cart ) {
			return;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! self::is_line( $item ) ) {
				continue;
			}
			$quote = self::price_line( $item );
			if ( is_wp_error( $quote ) ) {
				/* translators: 1: Name of the cart line, 2: Why it cannot be paid for. */
				wc_add_notice( sprintf( __( '"%1$s" cannot be paid for: %2$s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Payments::line_name( $item[ self::KEY ]['kind'], (int) $item[ self::KEY ]['object'] ), $quote->get_error_message() ), 'error' );
			}
		}
	}

	/**
	 * woocommerce_checkout_create_order_line_item (classic checkout and Store API):
	 * the payment data of the line, from the quote of this moment. An object that
	 * can no longer be bought stops the order.
	 *
	 * @param WC_Order_Item_Product $order_item New order line.
	 * @param string                $key        Cart item key.
	 * @param array                 $item       Cart line.
	 * @param WC_Order              $order      Order.
	 * @return void
	 * @throws Exception When the object cannot be paid for now.
	 */
	public static function order_line( $order_item, $key, $item, $order ) {
		if ( ! self::is_line( $item ) || ! $order_item instanceof WC_Order_Item_Product || ! $order instanceof WC_Order ) {
			return;
		}
		$data  = $item[ self::KEY ];
		$quote = self::price_line( $item );
		if ( is_wp_error( $quote ) ) {
			throw new Exception( esc_html( $quote->get_error_message() ) );
		}

		$order_item->add_meta_data( ARNSMESU_Payments::META_KIND, $data['kind'], true );
		$order_item->add_meta_data( ARNSMESU_Payments::META_OBJECT, (int) $data['object'], true );
		$order_item->add_meta_data( ARNSMESU_Payments::META_MODE, $quote['mode'], true );
		$order_item->add_meta_data( ARNSMESU_Payments::META_FULL, wc_format_decimal( $quote['full'] ), true );
		$order_item->add_meta_data( ARNSMESU_Payments::META_STATE, ARNSMESU_Payments_Orders::PENDING, true );
		$order->update_meta_data( ARNSMESU_Payments::ORDER_META, 'yes' );
	}

	/* Discounts ----------------------------------------------------------------- */

	/**
	 * Whether a line may take a discount: every line but payment lines, and the
	 * full-price lines of kinds that allow discounts.
	 *
	 * @param mixed $line Cart line or order line.
	 * @return bool
	 */
	public static function takes_discounts( $line ) {
		if ( self::is_line( $line ) ) {
			$kind = $line[ self::KEY ]['kind'];
			$mode = $line[ self::KEY ]['mode'];
		} elseif ( $line instanceof WC_Order_Item_Product && '' !== (string) $line->get_meta( ARNSMESU_Payments::META_KIND ) ) {
			$kind = (string) $line->get_meta( ARNSMESU_Payments::META_KIND );
			$mode = (string) $line->get_meta( ARNSMESU_Payments::META_MODE );
		} else {
			return true;
		}
		$args = ARNSMESU_Payments::kind( $kind );
		return $args && $args['discounts'] && ARNSMESU_Payments::MODE === $mode;
	}

	/**
	 * woocommerce_coupon_get_items_to_apply: coupons skip payment lines that take no
	 * discount (cart coupons and coupons recalculated on an order).
	 *
	 * @param array $items Items the coupon applies to (objects with "object": the line).
	 * @return array
	 */
	public static function coupon_items( $items ) {
		if ( ! is_array( $items ) ) {
			return $items;
		}
		$kept = array();
		foreach ( $items as $item ) {
			if ( ! is_object( $item ) || ! isset( $item->object ) || self::takes_discounts( $item->object ) ) {
				$kept[] = $item;
			}
		}
		return $kept;
	}

	/**
	 * arnsmesu/woo_discount_rules/counts_line: the Quantity Discounts skip payment
	 * lines that take no discount.
	 *
	 * @param bool  $counts Whether the line takes discounts.
	 * @param array $item   Cart line.
	 * @return bool
	 */
	public static function discount_line( $counts, $item ) {
		return $counts && self::takes_discounts( $item );
	}
}
