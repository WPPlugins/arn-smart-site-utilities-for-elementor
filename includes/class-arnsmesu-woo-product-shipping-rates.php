<?php
/**
 * Shipping on the product page: the answer of the wc-ajax request.
 *
 * The request (POST) names the product, the chosen variation and the quantity
 * on the page, and with "calculate" the address of the form: country, state
 * and postcode. Without "calculate" the address is the one WooCommerce keeps
 * for the customer: one calculated in the cart or in this box, or the saved
 * shipping address of a logged-in customer; a visitor without one gets
 * "known": false and the box stays closed.
 *
 * A calculated address is checked like WooCommerce's shipping calculator
 * checks it and kept the same way (WC_Customer::set_shipping_location(),
 * "calculated shipping", woocommerce_calculated_shipping), so the cart opens
 * with it. The cart itself does not change.
 *
 * The costs are those of one shipping package of this product alone: the
 * WooCommerce shipping zone of the address and its methods, with
 * woocommerce_package_rates as in the cart, without the cart's cache in the
 * session. "Free shipping" is judged by this package, not by the cart. Costs
 * show as the cart shows them (with or without tax).
 *
 * The request needs no nonce: it reads costs and keeps an address only in the
 * visitor's own WooCommerce session, as the cart's shipping calculator does,
 * and the product page may come from a page cache, where a nonce would be
 * stale. Its input is bounded: one published product, a quantity within what
 * it can be bought in, a country the store ships to.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Product_Shipping_Rates {

	/** Shipping methods where the customer picks the order up. */
	const PICKUP_METHODS = array( 'local_pickup', 'pickup_location' );

	/** Largest quantity asked for, when the product sets no limit of its own. */
	const MAX_QUANTITY = 9999;

	/** Longest postcode kept. */
	const MAX_POSTCODE = 20;

	/** @var float|null Cost of the package while its rates are asked for: free shipping is judged by it. */
	private static $package_total = null;

	/** Sends the JSON answer and ends the request. */
	public static function answer() {
		wc_nocache_headers();

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			wp_send_json( array( 'error' => 'method' ), 405 );
		}

		wp_send_json( self::result() );
	}

	/**
	 * The answer, plain text only (the script writes it with textContent):
	 * known (whether an address is known), title, address (country, state,
	 * postcode for the form) and result: kind "rates" with rates (name and
	 * cost of each) and notes, or kind "error" or "note" with a message.
	 *
	 * @return array
	 */
	public static function result() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- No nonce: see the file comment.
		$product_id   = isset( $_POST['product'] ) && is_scalar( $_POST['product'] ) ? absint( $_POST['product'] ) : 0;
		$variation_id = isset( $_POST['variation'] ) && is_scalar( $_POST['variation'] ) ? absint( $_POST['variation'] ) : 0;
		$quantity     = isset( $_POST['quantity'] ) && is_scalar( $_POST['quantity'] ) ? wc_stock_amount( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) : 1;
		$calculate    = ! empty( $_POST['calculate'] );
		$posted       = array(
			'country'  => self::posted_text( 'country' ),
			'state'    => self::posted_text( 'state' ),
			'postcode' => self::posted_text( 'postcode' ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$product = wc_get_product( $product_id );
		if ( ! ARNSMESU_Woo_Product_Shipping::ships( $product ) || 'publish' !== $product->get_status() || ! $product->is_purchasable() ) {
			return self::message( false, '', 'error', __( 'This product cannot be shipped.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		if ( $calculate ) {
			$address = self::checked_address( $posted );
			if ( is_wp_error( $address ) ) {
				return self::message( false, '', 'error', $address->get_error_message() );
			}
			self::keep_address( $address );
		} else {
			$address = self::known_address();
			if ( null === $address ) {
				return array( 'known' => false );
			}
		}

		$title = self::title( $address );

		$item = $product;
		if ( $product->is_type( 'variable' ) ) {
			$item = wc_get_product( $variation_id );
			if ( ! $item instanceof WC_Product_Variation || $item->get_parent_id() !== $product->get_id() ) {
				return self::message( true, $title, 'note', __( 'Choose an option first.', 'arn-smart-site-utilities-for-elementor' ), $address );
			}
			if ( ! $item->needs_shipping() ) {
				return self::message( true, $title, 'note', __( 'This option is not shipped.', 'arn-smart-site-utilities-for-elementor' ), $address );
			}
		}

		$max      = $item->get_max_purchase_quantity();
		$quantity = max( 1, min( $max > 0 ? $max : self::MAX_QUANTITY, (int) $quantity ) );

		return array(
			'known'   => true,
			'title'   => $title,
			'result'  => self::costs( $item, $quantity, $address ),
			'address' => $address,
		);
	}

	/**
	 * A posted text field, cleaned.
	 *
	 * @param string $key Field name.
	 * @return string
	 */
	private static function posted_text( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- No nonce: see the file comment.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * A result with one message instead of costs.
	 *
	 * @param bool   $known   Whether an address is known.
	 * @param string $title   Title of the box.
	 * @param string $kind    error or note.
	 * @param string $text    Message.
	 * @param array  $address Address of the form.
	 * @return array
	 */
	private static function message( $known, $title, $kind, $text, array $address = array() ) {
		return array(
			'known'   => $known,
			'title'   => $title,
			'result'  => self::notice( $kind, $text ),
			'address' => $address,
		);
	}

	/**
	 * A result of one message.
	 *
	 * @param string $kind error or note.
	 * @param string $text Message.
	 * @return array
	 */
	private static function notice( $kind, $text ) {
		return array(
			'kind'    => $kind,
			'message' => $text,
		);
	}

	/**
	 * An amount as plain text in the store's currency format (wc_price() without its markup).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function price_text( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/* The address ------------------------------------------------------------------ */

	/**
	 * The posted address as WooCommerce's shipping calculator checks it.
	 *
	 * @param array $posted country, state, postcode.
	 * @return array|WP_Error country, state, postcode.
	 */
	private static function checked_address( array $posted ) {
		$country = strtoupper( $posted['country'] );
		if ( ! array_key_exists( $country, WC()->countries->get_shipping_countries() ) ) {
			return new WP_Error( 'country', __( 'Choose a country / region we ship to.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$state  = $posted['state'];
		$states = WC()->countries->get_states( $country );
		if ( is_array( $states ) && array() !== $states ) {
			$code = '';
			foreach ( $states as $key => $name ) {
				if ( strtoupper( (string) $key ) === strtoupper( $state ) || strtoupper( (string) $name ) === strtoupper( $state ) ) {
					$code = (string) $key;
					break;
				}
			}
			if ( '' !== $state && '' === $code ) {
				return new WP_Error( 'state', __( 'Choose a state from the list.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$state = $code;
		} elseif ( is_array( $states ) ) {
			$state = '';
		}

		$postcode = wc_format_postcode( substr( $posted['postcode'], 0, self::MAX_POSTCODE ), $country );
		if ( '' !== $postcode && ! WC_Validation::is_postcode( $postcode, $country ) ) {
			return new WP_Error( 'postcode', __( 'Please enter a valid postcode / ZIP.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		return array(
			'country'  => $country,
			'state'    => $state,
			'postcode' => $postcode,
		);
	}

	/**
	 * Keeps the address for the customer as the cart's shipping calculator does
	 * (WC_Shortcode_Cart::calculate_shipping()), so the cart opens with it.
	 *
	 * @param array $address country, state, postcode.
	 */
	private static function keep_address( array $address ) {
		$customer = WC()->customer;
		if ( ! $customer instanceof WC_Customer ) {
			return;
		}

		if ( WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}

		// The box has no city field: a city entered in the cart stays while the country and the state stay.
		$same_area = static function ( $country, $state ) use ( $address ) {
			return $country === $address['country'] && $state === $address['state'];
		};
		if ( ! $customer->get_billing_first_name() ) {
			$city = $same_area( $customer->get_billing_country(), $customer->get_billing_state() ) ? $customer->get_billing_city() : '';
			$customer->set_billing_location( $address['country'], $address['state'], $address['postcode'], $city );
		}
		$city = $same_area( $customer->get_shipping_country(), $customer->get_shipping_state() ) ? $customer->get_shipping_city() : '';
		$customer->set_shipping_location( $address['country'], $address['state'], $address['postcode'], $city );
		$customer->set_calculated_shipping( true );
		$customer->save();

		/** This action is documented in WooCommerce's WC_Shortcode_Cart::calculate_shipping(). */
		do_action( 'woocommerce_calculated_shipping' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's action after a shipping address is calculated.
	}

	/**
	 * The address WooCommerce keeps for the customer: one calculated in the cart
	 * or in the box, or a logged-in customer's saved shipping address; null for
	 * none (a guest's default country is not an address).
	 *
	 * @return array|null country, state, postcode.
	 */
	private static function known_address() {
		$customer = WC()->customer;
		if ( ! $customer instanceof WC_Customer ) {
			return null;
		}

		// The session fills in the store's (or the visitor's guessed) country by default: only a calculated address counts.
		if ( ! $customer->has_calculated_shipping() ) {
			if ( ! is_user_logged_in() ) {
				return null;
			}
			// The shipping address saved in the account, as WooCommerce keeps it (without the session's defaults).
			$customer = new WC_Customer( get_current_user_id() );
			if ( '' === $customer->get_shipping_postcode() && '' === $customer->get_shipping_state() && '' === $customer->get_shipping_city() ) {
				return null;
			}
		}

		if ( '' === $customer->get_shipping_country() ) {
			return null;
		}

		return array(
			'country'  => $customer->get_shipping_country(),
			'state'    => $customer->get_shipping_state(),
			'postcode' => $customer->get_shipping_postcode(),
		);
	}

	/**
	 * "Shipping to <province or country>, <postcode>".
	 *
	 * @param array $address country, state, postcode.
	 * @return string
	 */
	private static function title( array $address ) {
		$states = WC()->countries->get_states( $address['country'] );
		$names  = WC()->countries->get_countries();
		$place  = is_array( $states ) && isset( $states[ $address['state'] ] ) ? $states[ $address['state'] ] : '';
		if ( '' === $place ) {
			$place = '' !== $address['state'] ? $address['state'] : ( isset( $names[ $address['country'] ] ) ? $names[ $address['country'] ] : $address['country'] );
		}
		$parts = array_filter( array( html_entity_decode( $place, ENT_QUOTES, 'UTF-8' ), $address['postcode'] ), 'strlen' );

		/* translators: %s: Province or country, and postcode, of the delivery address. */
		return sprintf( __( 'Shipping to %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $parts ) );
	}

	/* The costs ---------------------------------------------------------------------- */

	/**
	 * The methods and costs for the product at the address.
	 *
	 * @param WC_Product $product  Product or variation.
	 * @param int        $quantity Quantity.
	 * @param array      $address  country, state, postcode.
	 * @return array kind "rates" with rates (name, cost) and notes; or kind "error" with a message.
	 */
	private static function costs( $product, $quantity, array $address ) {
		$package = self::package( $product, $quantity, $address );
		$rates   = self::rates( $package );
		if ( array() === $rates ) {
			return self::notice( 'error', __( 'We do not ship to this address.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$list = array();
		foreach ( $rates as $rate ) {
			$list[] = array(
				'name' => html_entity_decode( wp_strip_all_tags( $rate->get_label() ), ENT_QUOTES, 'UTF-8' ),
				'cost' => self::cost_text( $rate ),
			);
		}

		$notes = array();
		$free  = self::free_shipping_minimum( $package, $rates );
		if ( null !== $free ) {
			/* translators: %s: Minimum order amount for free shipping, with the currency. */
			$notes[] = sprintf( __( 'Free shipping on orders over %s.', 'arn-smart-site-utilities-for-elementor' ), self::price_text( $free ) );
		}
		/* translators: %s: Number of items the cost is for. */
		$notes[] = sprintf( _n( 'The cost is for %s item; the cart may change it.', 'The cost is for %s items; the cart may change it.', $quantity, 'arn-smart-site-utilities-for-elementor' ), wc_stock_amount( $quantity ) );

		return array(
			'kind'  => 'rates',
			'rates' => $list,
			'notes' => implode( ' ', $notes ),
		);
	}

	/**
	 * The product alone as a shipping package of the cart.
	 *
	 * @param WC_Product $product  Product or variation.
	 * @param int        $quantity Quantity.
	 * @param array      $address  country, state, postcode.
	 * @return array
	 */
	private static function package( $product, $quantity, array $address ) {
		$total = (float) wc_get_price_excluding_tax( $product, array( 'qty' => $quantity ) );
		$tax   = (float) wc_get_price_including_tax( $product, array( 'qty' => $quantity ) ) - $total;
		$key   = 'arnsmesu_' . $product->get_id();

		return array(
			'contents'        => array(
				$key => array(
					'key'               => $key,
					'product_id'        => $product->get_parent_id() ? $product->get_parent_id() : $product->get_id(),
					'variation_id'      => $product->get_parent_id() ? $product->get_id() : 0,
					'variation'         => $product->is_type( 'variation' ) ? $product->get_variation_attributes() : array(),
					'quantity'          => $quantity,
					'data'              => $product,
					'line_total'        => $total,
					'line_tax'          => $tax,
					'line_subtotal'     => $total,
					'line_subtotal_tax' => $tax,
				),
			),
			'contents_cost'   => $total,
			'applied_coupons' => array(),
			'user'            => array( 'ID' => get_current_user_id() ),
			'destination'     => array(
				'country'   => $address['country'],
				'state'     => $address['state'],
				'postcode'  => $address['postcode'],
				'city'      => '',
				'address'   => '',
				'address_1' => '',
				'address_2' => '',
			),
			'cart_subtotal'   => self::displayed( $total, $tax ),
		);
	}

	/**
	 * An amount as the cart shows it: with tax when the cart shows prices with tax.
	 *
	 * @param float $amount Amount without tax.
	 * @param float $tax    Its tax.
	 * @return float
	 */
	private static function displayed( $amount, $tax ) {
		$with_tax = WC()->cart ? WC()->cart->display_prices_including_tax() : 'incl' === get_option( 'woocommerce_tax_display_cart' );
		return $with_tax ? $amount + $tax : $amount;
	}

	/**
	 * The rates of a package as WC_Shipping::calculate_shipping_for_package()
	 * finds them, without its cache in the customer's session, with "Hide
	 * shipping rates when free shipping is available". WooCommerce's list of
	 * shipping methods is reset afterwards, so the cart loads its own again.
	 *
	 * @param array $package Shipping package.
	 * @return WC_Shipping_Rate[]
	 */
	private static function rates( array $package ) {
		$shipping = WC()->shipping();
		$rates    = array();

		self::$package_total = (float) $package['cart_subtotal'];
		add_filter( 'woocommerce_shipping_free_shipping_is_available', array( __CLASS__, 'free_shipping_available' ), 1, 3 );
		foreach ( $shipping->load_shipping_methods( $package ) as $method ) {
			if ( ! $method->supports( 'shipping-zones' ) || $method->get_instance_id() ) {
				$rates = $rates + $method->get_rates_for_package( $package );
			}
		}
		remove_filter( 'woocommerce_shipping_free_shipping_is_available', array( __CLASS__, 'free_shipping_available' ), 1 );
		self::$package_total = null;
		$shipping->unregister_shipping_methods();

		if ( 'yes' === get_option( 'woocommerce_shipping_hide_rates_when_free', 'no' ) ) {
			$free = array();
			foreach ( $rates as $id => $rate ) {
				if ( 'free_shipping' === $rate->get_method_id() || in_array( $rate->get_method_id(), self::PICKUP_METHODS, true ) ) {
					$free[ $id ] = $rate;
				}
			}
			foreach ( $free as $rate ) {
				if ( 'free_shipping' === $rate->get_method_id() ) {
					$rates = $free;
					break;
				}
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter of the rates of a package.
		$rates = (array) apply_filters( 'woocommerce_package_rates', $rates, $package );

		return array_filter(
			$rates,
			static function ( $rate ) {
				return $rate instanceof WC_Shipping_Rate;
			}
		);
	}

	/**
	 * woocommerce_shipping_free_shipping_is_available while the rates of the
	 * product are asked for: WooCommerce's rule with this package's cost instead
	 * of the cart's subtotal, and without the cart's coupons.
	 *
	 * @param bool                      $available Availability WooCommerce found for the cart.
	 * @param array                     $package   Shipping package.
	 * @param WC_Shipping_Method|object $method    The free shipping method.
	 * @return bool
	 */
	public static function free_shipping_available( $available, $package, $method ) {
		if ( null === self::$package_total || ! $method instanceof WC_Shipping_Free_Shipping ) {
			return $available;
		}

		switch ( (string) $method->requires ) {
			case 'min_amount':
			case 'either':
				return round( self::$package_total, wc_get_price_decimals() ) >= (float) $method->min_amount;
			case 'coupon':
			case 'both':
				return false;
			default:
				return true;
		}
	}

	/**
	 * The cost of a rate as the cart shows it; "Free" for none.
	 *
	 * @param WC_Shipping_Rate $rate Rate.
	 * @return string Plain text.
	 */
	private static function cost_text( $rate ) {
		$cost = self::displayed( (float) $rate->get_cost(), (float) array_sum( $rate->get_taxes() ) );
		return $cost > 0 ? self::price_text( $cost ) : __( 'Free', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The order amount from which the zone's "Free shipping" applies, while this
	 * product alone does not reach it; null when the zone has no such minimum or
	 * free shipping is already among the rates.
	 *
	 * @param array              $package Shipping package.
	 * @param WC_Shipping_Rate[] $rates   Rates found.
	 * @return float|null
	 */
	private static function free_shipping_minimum( array $package, array $rates ) {
		foreach ( $rates as $rate ) {
			if ( 'free_shipping' === $rate->get_method_id() ) {
				return null;
			}
		}

		$minimum = null;
		foreach ( WC_Shipping_Zones::get_zone_matching_package( $package )->get_shipping_methods( true ) as $method ) {
			if ( ! $method instanceof WC_Shipping_Free_Shipping || ! in_array( (string) $method->requires, array( 'min_amount', 'either' ), true ) || (float) $method->min_amount <= 0 ) {
				continue;
			}
			$minimum = null === $minimum ? (float) $method->min_amount : min( $minimum, (float) $method->min_amount );
		}
		return $minimum;
	}
}
