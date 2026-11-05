<?php
/**
 * Customer Order Changes: a new delivery address for an order.
 *
 * The form has WooCommerce's shipping address fields of the chosen country
 * (WC_Countries::get_address_fields(), with the woocommerce_shipping_fields
 * filter), limited to those the order can store. They are checked like
 * WooCommerce checks its own address form (required fields, postcode, phone,
 * province). The new address is then refused, with nothing changed, when:
 * - the order's taxes would follow other tax rates there (WooCommerce's
 *   "Calculate tax based on" and its tax rates);
 * - the order's shipping method is not offered there at the same price: the
 *   WooCommerce shipping zone of the new address is asked for its rates for
 *   the order's products, like the cart asks for them (woocommerce_package_rates
 *   included). "Free shipping" is judged by the order (its subtotal and
 *   coupons), not by the customer's cart. A method of the same kind in another
 *   zone at the same price is taken over by the order. Amounts are compared
 *   only in the store currency.
 * Otherwise the address is saved (with "Ship to the customer's billing address
 * only" the billing address too), the old and the new address go to an order
 * note and to the store by e-mail, and the customer gets a success notice.
 * The order's totals never change: there is no charge for a difference.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Edit_Address {

	/** Address parts the billing and the shipping address share. */
	const PARTS = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );

	/** @var WC_Order|null The order whose free shipping is judged while its rates are asked for. */
	private static $order = null;

	/**
	 * WooCommerce's shipping address fields of a country that the order can store.
	 *
	 * @param string   $country Country code; '' for the store's country.
	 * @param WC_Order $order   Order.
	 * @return array Field key => WooCommerce form field.
	 */
	public static function fields( $country, $order ) {
		$fields = WC()->countries->get_address_fields( $country, 'shipping_' );
		foreach ( array_keys( $fields ) as $key ) {
			if ( ! is_callable( array( $order, 'set_' . $key ) ) ) {
				unset( $fields[ $key ] );
			}
		}
		return $fields;
	}

	/**
	 * The address the order is delivered to, as form values: the shipping
	 * address, or the billing address of an order that has none.
	 *
	 * @param WC_Order $order Order.
	 * @return array Field key => value.
	 */
	public static function current_values( $order ) {
		$type   = $order->has_shipping_address() ? 'shipping' : 'billing';
		$values = array();
		foreach ( $order->get_address( $type ) as $part => $value ) {
			$values[ 'shipping_' . $part ] = (string) $value;
		}
		return $values;
	}

	/**
	 * The posted address, cleaned like WooCommerce cleans its address form.
	 *
	 * @param WC_Order $order Order.
	 * @return array Field key => value.
	 */
	public static function posted_values( $order ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- handle_form() checked the nonce; after an error the form shows the values again.
		$country = isset( $_POST['shipping_country'] ) && is_string( $_POST['shipping_country'] ) ? sanitize_text_field( wp_unslash( $_POST['shipping_country'] ) ) : '';
		$values  = array();
		foreach ( self::fields( $country, $order ) as $key => $field ) {
			$type = isset( $field['type'] ) ? $field['type'] : 'text';
			if ( 'checkbox' === $type ) {
				$values[ $key ] = isset( $_POST[ $key ] ) ? 1 : 0;
				continue;
			}
			$raw            = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned on the next line.
			$values[ $key ] = 'textarea' === $type ? wc_sanitize_textarea( $raw ) : wc_clean( $raw );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $values;
	}

	/**
	 * Changes the order's delivery address to the posted one when the rules allow it.
	 *
	 * @param WC_Order $order Order the customer may change (ARNSMESU_Woo_Order_Edit_Rules::allows()).
	 * @return bool Whether the address was changed; when not, WooCommerce notices say why.
	 */
	public static function change( $order ) {
		$values = self::validated( $order, self::posted_values( $order ) );
		if ( null === $values ) {
			return false;
		}

		if ( self::same_address( $values, self::current_values( $order ) ) ) {
			wc_add_notice( __( 'The new address is the same as the current one.', 'arn-smart-site-utilities-for-elementor' ), 'notice' );
			return false;
		}

		$refusal = '';
		$rate    = null;

		if ( self::taxes_change( $order, $values ) ) {
			$refusal = __( 'The taxes of the order would change with this address.', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$rate = self::shipping_rate( $order, self::destination( $values ) );
			if ( null === $rate ) {
				$refusal = __( 'The shipping method of the order or its price does not apply to this address.', 'arn-smart-site-utilities-for-elementor' );
			}
		}

		if ( '' !== $refusal ) {
			/* translators: %s: Why the address cannot be changed. */
			wc_add_notice( sprintf( __( '%s The address was not changed. Please contact us to change it.', 'arn-smart-site-utilities-for-elementor' ), esc_html( $refusal ) ), 'error' );
			return false;
		}

		self::save( $order, $values, $rate );
		return true;
	}

	/* Checks ---------------------------------------------------------------------- */

	/**
	 * The values with WooCommerce's formatting when every field is valid; null
	 * after adding an error notice for each field that is not.
	 *
	 * @param WC_Order $order  Order.
	 * @param array    $values Posted values.
	 * @return array|null
	 */
	private static function validated( $order, array $values ) {
		$country = isset( $values['shipping_country'] ) ? (string) $values['shipping_country'] : '';
		if ( '' === $country || ! array_key_exists( $country, WC()->countries->get_shipping_countries() ) ) {
			wc_add_notice( __( 'Please choose a country we ship to.', 'arn-smart-site-utilities-for-elementor' ), 'error' );
			return null;
		}

		$valid = true;
		foreach ( self::fields( $country, $order ) as $key => $field ) {
			$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
			$label = '<strong>' . esc_html( isset( $field['label'] ) ? $field['label'] : $key ) . '</strong>';

			if ( ! empty( $field['required'] ) && empty( $field['hidden'] ) && '' === (string) $value ) {
				/* translators: %s: Field name. */
				wc_add_notice( sprintf( __( '%s is a required field.', 'arn-smart-site-utilities-for-elementor' ), $label ), 'error' );
				$valid = false;
				continue;
			}
			if ( '' === (string) $value ) {
				continue;
			}

			$rules = isset( $field['validate'] ) ? (array) $field['validate'] : array();
			if ( in_array( 'postcode', $rules, true ) ) {
				$value = wc_format_postcode( $value, $country );
				if ( '' !== $value && ! WC_Validation::is_postcode( $value, $country ) ) {
					wc_add_notice( __( 'Please enter a valid postcode / ZIP.', 'arn-smart-site-utilities-for-elementor' ), 'error' );
					$valid = false;
				}
			}
			if ( in_array( 'phone', $rules, true ) && ! WC_Validation::is_phone( $value ) ) {
				/* translators: %s: Field name. */
				wc_add_notice( sprintf( __( '%s is not a valid phone number.', 'arn-smart-site-utilities-for-elementor' ), $label ), 'error' );
				$valid = false;
			}
			if ( 'shipping_state' === $key ) {
				$value = self::state_code( $country, $value );
				if ( null === $value ) {
					/* translators: %s: Field name. */
					wc_add_notice( sprintf( __( '%s is not valid.', 'arn-smart-site-utilities-for-elementor' ), $label ), 'error' );
					$valid = false;
				}
			}

			$values[ $key ] = $value;
		}

		return $valid ? $values : null;
	}

	/**
	 * The code of a province of a country with a province list, as WooCommerce
	 * keeps it; the value as it is for a country without a list; null when the
	 * list does not have it.
	 *
	 * @param string $country Country code.
	 * @param string $value   Submitted province.
	 * @return string|null
	 */
	private static function state_code( $country, $value ) {
		$states = WC()->countries->get_states( $country );
		if ( ! is_array( $states ) || array() === $states ) {
			return $value;
		}
		foreach ( $states as $code => $name ) {
			if ( strtoupper( (string) $code ) === strtoupper( $value ) || strtoupper( (string) $name ) === strtoupper( $value ) ) {
				return (string) $code;
			}
		}
		return null;
	}

	/**
	 * Whether two addresses are the same in every address part.
	 *
	 * @param array $new     New values.
	 * @param array $current Current values.
	 * @return bool
	 */
	private static function same_address( array $new, array $current ) {
		foreach ( $new as $key => $value ) {
			if ( (string) $value !== ( isset( $current[ $key ] ) ? (string) $current[ $key ] : '' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The new address as a shipping package destination.
	 *
	 * @param array $values Form values.
	 * @return array
	 */
	private static function destination( array $values ) {
		$to = array();
		foreach ( array( 'country', 'state', 'postcode', 'city', 'address_1', 'address_2' ) as $part ) {
			$to[ $part ] = isset( $values[ 'shipping_' . $part ] ) ? (string) $values[ 'shipping_' . $part ] : '';
		}
		$to['address'] = $to['address_1'];
		return $to;
	}

	/**
	 * Whether the order's taxes would follow other tax rates at the new address.
	 *
	 * @param WC_Order $order  Order.
	 * @param array    $values New address.
	 * @return bool
	 */
	private static function taxes_change( $order, array $values ) {
		if ( ! wc_tax_enabled() || 'base' === get_option( 'woocommerce_tax_based_on' ) || 'yes' === $order->get_meta( 'is_vat_exempt' ) ) {
			return false;
		}

		$before = self::tax_location( $order, array() );
		$after  = self::tax_location( $order, $values );
		if ( $before === $after ) {
			return false;
		}

		foreach ( array_merge( array( '' ), WC_Tax::get_tax_class_slugs() ) as $tax_class ) {
			$args = array( 'tax_class' => $tax_class );
			if ( array_keys( WC_Tax::find_rates( array_merge( $before, $args ) ) ) !== array_keys( WC_Tax::find_rates( array_merge( $after, $args ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The address the order's taxes follow ("Calculate tax based on" the
	 * shipping or the billing address), now or with the new address.
	 *
	 * @param WC_Order $order  Order.
	 * @param array    $values New address; empty for the order's own.
	 * @return array country, state, postcode, city.
	 */
	private static function tax_location( $order, array $values ) {
		$parts    = array( 'country', 'state', 'postcode', 'city' );
		$shipping = array();
		$billing  = array();
		foreach ( $parts as $part ) {
			$shipping[ $part ] = $values ? ( isset( $values[ 'shipping_' . $part ] ) ? (string) $values[ 'shipping_' . $part ] : '' ) : (string) $order->{'get_shipping_' . $part}();
			$billing[ $part ]  = $values && wc_ship_to_billing_address_only() ? $shipping[ $part ] : (string) $order->{'get_billing_' . $part}();
		}
		return 'shipping' === get_option( 'woocommerce_tax_based_on' ) && '' !== $shipping['country'] ? $shipping : $billing;
	}

	/**
	 * The rate of the new address that keeps the order's shipping method and
	 * price: the same method of the same zone first, then the same kind of
	 * method of the new zone at the same price; null when there is none.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $to    Destination.
	 * @return WC_Shipping_Rate|null
	 */
	private static function shipping_rate( $order, array $to ) {
		// A currency switcher may show this request's rates in another currency: amounts are compared in the store currency only.
		$store_currency = (string) get_option( 'woocommerce_currency' );
		if ( $order->get_currency() !== $store_currency || get_woocommerce_currency() !== $store_currency ) {
			return null;
		}

		$lines = $order->get_shipping_methods();
		$line  = reset( $lines );
		if ( ! $line instanceof WC_Order_Item_Shipping ) {
			return null;
		}

		self::$order = $order;
		add_filter( 'woocommerce_shipping_free_shipping_is_available', array( __CLASS__, 'free_shipping_available' ), 1, 3 );
		$rates = self::rates( self::package( $order, $to ) );
		remove_filter( 'woocommerce_shipping_free_shipping_is_available', array( __CLASS__, 'free_shipping_available' ), 1 );
		self::$order = null;

		$match = null;
		foreach ( $rates as $rate ) {
			if ( ! $rate instanceof WC_Shipping_Rate || $rate->get_method_id() !== $line->get_method_id() || ! self::same_amount( $rate->get_cost(), $line->get_total() ) ) {
				continue;
			}
			if ( (int) $rate->get_instance_id() === (int) $line->get_instance_id() ) {
				return $rate;
			}
			if ( null === $match ) {
				$match = $rate;
			}
		}
		return $match;
	}

	/**
	 * The order's products that need shipping, as a shipping package of the cart.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $to    Destination.
	 * @return array
	 */
	private static function package( $order, array $to ) {
		$contents = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			$product = $item->get_product();
			if ( ! $product || ! $product->needs_shipping() ) {
				continue;
			}
			$contents[ 'arnsmesu_' . $item_id ] = array(
				'key'               => 'arnsmesu_' . $item_id,
				'product_id'        => $item->get_product_id(),
				'variation_id'      => $item->get_variation_id(),
				'variation'         => array(),
				'quantity'          => $item->get_quantity(),
				'data'              => $product,
				'line_total'        => (float) $item->get_total(),
				'line_tax'          => (float) $item->get_total_tax(),
				'line_subtotal'     => (float) $item->get_subtotal(),
				'line_subtotal_tax' => (float) $item->get_subtotal_tax(),
			);
		}

		return array(
			'contents'        => $contents,
			'contents_cost'   => array_sum( wp_list_pluck( $contents, 'line_total' ) ),
			'applied_coupons' => $order->get_coupon_codes(),
			'user'            => array( 'ID' => $order->get_customer_id() ),
			'destination'     => $to,
			'cart_subtotal'   => self::displayed_subtotal( $order ),
		);
	}

	/**
	 * The shipping rates of a package, as WC_Shipping::calculate_shipping_for_package()
	 * finds them, without its cache in the customer's session. WooCommerce's list
	 * of shipping methods is reset afterwards, so the cart loads its own again.
	 *
	 * @param array $package Shipping package.
	 * @return WC_Shipping_Rate[]
	 */
	private static function rates( array $package ) {
		if ( null === WC()->cart ) {
			wc_load_cart();
		}

		$shipping = WC()->shipping();
		$rates    = array();
		foreach ( $shipping->load_shipping_methods( $package ) as $method ) {
			if ( ! $method->supports( 'shipping-zones' ) || $method->get_instance_id() ) {
				$rates = $rates + $method->get_rates_for_package( $package );
			}
		}
		$shipping->unregister_shipping_methods();

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter of the rates of a package.
		return (array) apply_filters( 'woocommerce_package_rates', $rates, $package );
	}

	/**
	 * woocommerce_shipping_free_shipping_is_available while the rates of an
	 * order are asked for: WooCommerce's rule ("A valid free shipping coupon",
	 * "A minimum order amount", either or both) with the order's coupons and
	 * subtotal instead of the cart's.
	 *
	 * @param bool                      $available Availability WooCommerce found for the cart.
	 * @param array                     $package   Shipping package.
	 * @param WC_Shipping_Method|object $method    The free shipping method.
	 * @return bool
	 */
	public static function free_shipping_available( $available, $package, $method ) {
		if ( ! self::$order instanceof WC_Order || ! $method instanceof WC_Shipping_Free_Shipping ) {
			return $available;
		}

		$order      = self::$order;
		$requires   = (string) $method->requires;
		$has_coupon = false;
		$has_amount = false;

		if ( in_array( $requires, array( 'coupon', 'either', 'both' ), true ) ) {
			foreach ( $order->get_coupon_codes() as $code ) {
				$coupon = new WC_Coupon( $code );
				if ( $coupon->get_id() && $coupon->get_free_shipping() ) {
					$has_coupon = true;
					break;
				}
			}
		}

		if ( in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) ) {
			$total = self::displayed_subtotal( $order );
			if ( 'no' === $method->ignore_discounts ) {
				$total -= (float) $order->get_discount_total();
				if ( 'incl' === get_option( 'woocommerce_tax_display_cart' ) ) {
					$total -= (float) $order->get_discount_tax();
				}
			}
			$has_amount = round( $total, wc_get_price_decimals() ) >= (float) $method->min_amount;
		}

		switch ( $requires ) {
			case 'min_amount':
				return $has_amount;
			case 'coupon':
				return $has_coupon;
			case 'both':
				return $has_amount && $has_coupon;
			case 'either':
				return $has_amount || $has_coupon;
			default:
				return true;
		}
	}

	/**
	 * The order's subtotal as the cart shows it (with tax when the cart shows prices with tax).
	 *
	 * @param WC_Order $order Order.
	 * @return float
	 */
	private static function displayed_subtotal( $order ) {
		$subtotal = (float) $order->get_subtotal();
		if ( 'incl' === get_option( 'woocommerce_tax_display_cart' ) ) {
			foreach ( $order->get_items() as $item ) {
				$subtotal += (float) $item->get_subtotal_tax();
			}
		}
		return $subtotal;
	}

	/**
	 * Whether two amounts are the same in the store's decimals.
	 *
	 * @param mixed $first  Amount.
	 * @param mixed $second Amount.
	 * @return bool
	 */
	private static function same_amount( $first, $second ) {
		$decimals = wc_get_price_decimals();
		return wc_format_decimal( (float) $first, $decimals ) === wc_format_decimal( (float) $second, $decimals );
	}

	/* The change ------------------------------------------------------------------- */

	/**
	 * Saves the new address and the shipping method of its zone, writes the
	 * order note, tells the store and the customer.
	 *
	 * @param WC_Order         $order  Order.
	 * @param array            $values New address.
	 * @param WC_Shipping_Rate $rate   Rate that keeps the shipping method and price.
	 */
	private static function save( $order, array $values, $rate ) {
		$old_address = self::one_line( self::current_values( $order ) );
		$new_address = self::one_line( $values );

		foreach ( $values as $key => $value ) {
			$order->{'set_' . $key}( $value );
		}
		// The store ships to the billing address only: the order's billing address follows.
		if ( wc_ship_to_billing_address_only() ) {
			foreach ( self::PARTS as $part ) {
				if ( isset( $values[ 'shipping_' . $part ] ) ) {
					$order->{'set_billing_' . $part}( $values[ 'shipping_' . $part ] );
				}
			}
		}

		$method_text = '';
		$lines       = $order->get_shipping_methods();
		$line        = reset( $lines );
		if ( (int) $rate->get_instance_id() !== (int) $line->get_instance_id() ) {
			$line->set_instance_id( $rate->get_instance_id() );
			$line->set_method_title( $rate->get_label() );
			/* translators: %s: Name of the shipping method. */
			$method_text = sprintf( __( 'Shipping method of the new address: %s, at the same price.', 'arn-smart-site-utilities-for-elementor' ), $rate->get_label() );
		}

		$order->save();

		/* translators: 1: Old delivery address, 2: New delivery address. */
		$note = sprintf( __( 'The customer changed the delivery address in My Account. Old address: %1$s. New address: %2$s.', 'arn-smart-site-utilities-for-elementor' ), $old_address, $new_address );
		$order->add_order_note( esc_html( trim( $note . ' ' . $method_text ) ) );

		// The "Delivery address changed" e-mail to the store, while it is on in WooCommerce → Settings → Emails.
		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails[ ARNSMESU_Woo_Order_Edit::EMAIL_KEY ] ) ) {
			$emails[ ARNSMESU_Woo_Order_Edit::EMAIL_KEY ]->trigger( $order, $old_address, $new_address, $method_text );
		}

		/* translators: %s: Order number. */
		wc_add_notice( esc_html( sprintf( __( 'The delivery address of order #%s was changed.', 'arn-smart-site-utilities-for-elementor' ), $order->get_order_number() ) ), 'success' );
	}

	/**
	 * An address of form values on one line, as WooCommerce formats addresses.
	 *
	 * @param array $values Form values.
	 * @return string
	 */
	private static function one_line( array $values ) {
		$address = array();
		foreach ( self::PARTS as $part ) {
			$address[ $part ] = isset( $values[ 'shipping_' . $part ] ) ? (string) $values[ 'shipping_' . $part ] : '';
		}
		return wp_strip_all_tags( WC()->countries->get_formatted_address( $address, ', ' ) );
	}
}
