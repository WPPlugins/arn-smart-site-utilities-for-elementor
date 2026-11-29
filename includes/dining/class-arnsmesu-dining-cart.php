<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): options and notes of dishes in WooCommerce's cart and
 * orders.
 *
 * Cart line data arnvx_dn = array( 'choices' => group ID => choice IDs, 'note' => text,
 * 'key' => hash of both ), so the same dish with other choices is another line. A line gets
 * it from the menu page (ARNSMESU_Dining_Rest, POST dining/cart) or from the classic product
 * page, whose add-to-cart form shows the option groups and the note
 * (woocommerce_before_add_to_cart_button; checked on woocommerce_add_to_cart_validation, added
 * on woocommerce_add_cart_item_data) while the module runs.
 *
 * Prices are never taken from a request or from the cart data: on
 * woocommerce_before_calculate_totals (priority 9, before the payments service on 10 and the
 * discount rules on 20) a line's price is the dish's current price plus the current prices of
 * its choices. A line whose choice was sold out or removed leaves the cart with a notice.
 * These hooks stay while the module is off, so lines added before keep their prices.
 *
 * Display: woocommerce_get_item_data ("Extras: Cheese (+$1.00)", "Note: …"; classic and block
 * cart); order lines (woocommerce_checkout_create_order_line_item) get the same visible meta
 * and the hidden _arnvx_dn_choices (JSON of the names and prices at the time of the order)
 * and _arnvx_dn_note, which WooCommerce's e-mails and order screen show its own way.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Cart {

	/** Cart line data key. */
	const DATA = 'arnvx_dn';

	/** Order line meta: chosen options with their names and prices at the time (JSON). */
	const META_CHOICES = '_arnvx_dn_choices';

	/** Order line meta: the guest's note. */
	const META_NOTE = '_arnvx_dn_note';

	/** Field of the product form: the dish the options belong to. */
	const FIELD_PRODUCT = 'arnsmesu_dn_product';

	/** Field of the product form: choices (group ID => choice IDs). */
	const FIELD_CHOICES = 'arnsmesu_dn';

	/** Field of the product form: note. */
	const FIELD_NOTE = 'arnsmesu_dn_note';

	/** @var bool Whether the totals are being calculated (no second pass inside the first). */
	private static $calculating = false;

	/**
	 * Every request while WooCommerce is active and ARN Smart Vendix does not run the module.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'product_form' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_form' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'form_data' ), 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'calculate' ), 9 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line' ), 10, 3 );
	}

	/* Line data ------------------------------------------------------------------------- */

	/**
	 * The cart line data of cleaned choices and a note; empty when there is neither.
	 *
	 * @param array  $choices Group ID => choice IDs (ARNSMESU_Dining_Options::validate()).
	 * @param string $note    Cleaned note.
	 * @return array
	 */
	public static function line_data( array $choices, $note ) {
		if ( array() === $choices && '' === $note ) {
			return array();
		}
		return array(
			self::DATA => array(
				'choices' => $choices,
				'note'    => $note,
				'key'     => md5( (string) wp_json_encode( array( $choices, $note ) ) ),
			),
		);
	}

	/**
	 * The arnvx_dn data of a cart line, or null.
	 *
	 * @param array $item Cart line.
	 * @return array|null array( 'choices', 'note' ).
	 */
	private static function data_of( array $item ) {
		if ( empty( $item[ self::DATA ] ) || ! is_array( $item[ self::DATA ] ) ) {
			return null;
		}
		$data = $item[ self::DATA ];
		return array(
			'choices' => isset( $data['choices'] ) && is_array( $data['choices'] ) ? $data['choices'] : array(),
			'note'    => isset( $data['note'] ) && is_string( $data['note'] ) ? $data['note'] : '',
		);
	}

	/* Classic product page ------------------------------------------------------------- */

	/**
	 * woocommerce_before_add_to_cart_button: the option groups and the note of the dish.
	 *
	 * @return void
	 */
	public static function product_form() {
		global $product;
		if ( ! ARNSMESU_Dining::enabled() || ! $product instanceof WC_Product ) {
			return;
		}
		$has_options = ARNSMESU_Dining_Options::has_options( $product );
		$notes       = ! empty( ARNSMESU_Dining::setting( 'notes' ) );
		if ( ! $has_options && ! $notes ) {
			return;
		}
		ARNSMESU_Dining_Front::enqueue( false );
		ARNSMESU_Dining_Front::print_template(
			'options',
			array(
				'groups'   => $has_options ? ARNSMESU_Dining_Options::groups( $product ) : array(),
				'uid'      => 'arnsmesu-dn-p' . $product->get_id(),
				'note'     => $notes,
				'note_max' => (int) ARNSMESU_Dining::setting( 'note_max' ),
				'marker'   => $product->get_id(),
			)
		);
	}

	/**
	 * The choices and note the product form sent for a dish; null when the form of that dish
	 * was not sent.
	 *
	 * @param int $product_id Product ID (the parent of a variation).
	 * @return array|null array( 'choices', 'note' ).
	 */
	private static function posted( $product_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce's add-to-cart form has no nonce; the values are checked like any guest input.
		if ( ! isset( $_POST[ self::FIELD_PRODUCT ] ) || absint( wp_unslash( $_POST[ self::FIELD_PRODUCT ] ) ) !== (int) $product_id ) {
			return null;
		}
		$choices = array();
		if ( isset( $_POST[ self::FIELD_CHOICES ] ) && is_array( $_POST[ self::FIELD_CHOICES ] ) ) {
			foreach ( wp_unslash( $_POST[ self::FIELD_CHOICES ] ) as $group_id => $ids ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each ID is cleaned below and checked by validate().
				$choices[ sanitize_key( (string) $group_id ) ] = array_map( 'sanitize_key', array_filter( (array) $ids, 'is_scalar' ) );
			}
		}
		$note = isset( $_POST[ self::FIELD_NOTE ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ self::FIELD_NOTE ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return array(
			'choices' => $choices,
			'note'    => $note,
		);
	}

	/**
	 * woocommerce_add_to_cart_validation: a dish with options needs its form, and the choices
	 * must keep the groups' rules.
	 *
	 * @param bool $passed     Whether the line may be added.
	 * @param int  $product_id Product ID.
	 * @param int  $quantity   Quantity.
	 * @return bool
	 */
	public static function validate_form( $passed, $product_id, $quantity ) {
		if ( ! $passed || ! ARNSMESU_Dining::enabled() || ! ARNSMESU_Dining_Options::has_options( (int) $product_id ) ) {
			return $passed;
		}
		$posted = self::posted( (int) $product_id );
		if ( null === $posted ) {
			$required = false;
			foreach ( ARNSMESU_Dining_Options::groups( (int) $product_id ) as $group ) {
				$required = $required || $group['min'] > 0;
			}
			if ( $required ) {
				wc_add_notice( __( 'Please choose the options of this dish first.', 'arn-smart-site-utilities-for-elementor' ), 'error' );
				return false;
			}
			return $passed;
		}
		$valid = ARNSMESU_Dining_Options::validate( (int) $product_id, $posted['choices'] );
		if ( is_wp_error( $valid ) ) {
			wc_add_notice( $valid->get_error_message(), 'error' );
			return false;
		}
		return $passed;
	}

	/**
	 * woocommerce_add_cart_item_data: the choices and note of the product form.
	 *
	 * @param array $data       Cart line data.
	 * @param int   $product_id Product ID.
	 * @return array
	 */
	public static function form_data( $data, $product_id ) {
		$data = is_array( $data ) ? $data : array();
		if ( isset( $data[ self::DATA ] ) || ! ARNSMESU_Dining::enabled() ) {
			return $data;
		}
		$posted = self::posted( (int) $product_id );
		if ( null === $posted ) {
			return $data;
		}
		$choices = ARNSMESU_Dining_Options::has_options( (int) $product_id ) ? ARNSMESU_Dining_Options::validate( (int) $product_id, $posted['choices'] ) : array();
		if ( is_wp_error( $choices ) ) {
			// validate_form() refused it already; nothing is added to the line.
			return $data;
		}
		return array_merge( $data, self::line_data( $choices, ARNSMESU_Dining_Options::clean_note( $posted['note'] ) ) );
	}

	/* Prices --------------------------------------------------------------------------- */

	/**
	 * woocommerce_before_calculate_totals (priority 9): the price of each line with choices
	 * from the dish's current price and the current prices of its choices; a line whose choice
	 * was sold out or removed leaves the cart.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return void
	 */
	public static function calculate( $cart ) {
		if ( self::$calculating || ! $cart instanceof WC_Cart ) {
			return;
		}
		self::$calculating = true;
		foreach ( $cart->get_cart() as $key => $item ) {
			$data = self::data_of( $item );
			if ( null === $data || ! isset( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			$lines = ARNSMESU_Dining_Options::resolve( (int) $item['product_id'], $data['choices'] );
			if ( null === $lines ) {
				$name = $item['data']->get_name();
				$cart->remove_cart_item( $key );
				if ( WC()->session ) {
					wc_add_notice(
						/* translators: %s: name of a dish. */
						sprintf( __( '%s was removed from your cart because one of its choices is no longer available.', 'arn-smart-site-utilities-for-elementor' ), $name ),
						'notice'
					);
				}
				continue;
			}
			if ( array() === $lines ) {
				continue;
			}
			$fresh = wc_get_product( ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) $item['product_id'] );
			if ( ! $fresh instanceof WC_Product ) {
				continue;
			}
			$item['data']->set_price( (float) $fresh->get_price() + ARNSMESU_Dining_Options::extras( $lines ) );
		}
		self::$calculating = false;
	}

	/* Display ---------------------------------------------------------------------------- */

	/**
	 * The visible lines of chosen options and a note: label => text.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $data       array( 'choices', 'note' ).
	 * @return array[] Each: label, text.
	 */
	private static function visible_lines( $product_id, array $data ) {
		$rows  = array();
		$lines = ARNSMESU_Dining_Options::resolve( $product_id, $data['choices'] );
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			$texts = array();
			foreach ( $line['choices'] as $choice ) {
				$texts[] = (float) $choice['price'] > 0
					/* translators: 1: name of a choice, 2: its price, e.g. Cheese (+$1.00). */
					? sprintf( __( '%1$s (+%2$s)', 'arn-smart-site-utilities-for-elementor' ), $choice['name'], ARNSMESU_Dining_Options::plain_price( $choice['price'] ) )
					: $choice['name'];
			}
			$rows[] = array(
				'label' => $line['group_name'],
				'text'  => implode( ', ', $texts ),
			);
		}
		if ( '' !== $data['note'] ) {
			$rows[] = array(
				'label' => __( 'Note', 'arn-smart-site-utilities-for-elementor' ),
				'text'  => $data['note'],
			);
		}
		return $rows;
	}

	/**
	 * woocommerce_get_item_data: the chosen options and the note of a cart line.
	 *
	 * @param array $item_data Lines shown under the dish.
	 * @param array $item      Cart line.
	 * @return array
	 */
	public static function item_data( $item_data, $item ) {
		$item_data = is_array( $item_data ) ? $item_data : array();
		$data      = is_array( $item ) ? self::data_of( $item ) : null;
		if ( null === $data ) {
			return $item_data;
		}
		foreach ( self::visible_lines( (int) $item['product_id'], $data ) as $row ) {
			$item_data[] = array(
				'key'     => $row['label'],
				'value'   => $row['text'],
				'display' => esc_html( $row['text'] ),
			);
		}
		return $item_data;
	}

	/**
	 * woocommerce_checkout_create_order_line_item: the visible lines and the hidden record of
	 * the choices with their names and prices at the time, and the note.
	 *
	 * @param WC_Order_Item_Product $order_item Order line.
	 * @param string                $cart_key   Cart line key.
	 * @param array                 $item       Cart line.
	 * @return void
	 */
	public static function order_line( $order_item, $cart_key, $item ) {
		$data = is_array( $item ) ? self::data_of( $item ) : null;
		if ( null === $data || ! $order_item instanceof WC_Order_Item_Product ) {
			return;
		}
		foreach ( self::visible_lines( (int) $item['product_id'], $data ) as $row ) {
			$order_item->add_meta_data( $row['label'], $row['text'] );
		}
		$lines = ARNSMESU_Dining_Options::resolve( (int) $item['product_id'], $data['choices'] );
		if ( is_array( $lines ) && array() !== $lines ) {
			$order_item->add_meta_data( self::META_CHOICES, wp_json_encode( $lines, JSON_UNESCAPED_UNICODE ), true );
		}
		if ( '' !== $data['note'] ) {
			$order_item->add_meta_data( self::META_NOTE, $data['note'], true );
		}
	}
}
