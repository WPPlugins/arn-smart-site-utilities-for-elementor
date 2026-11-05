<?php
/**
 * Quantity discounts in the cart and at checkout (VDX-F-038).
 *
 * - Prices: ARNSMESU_Woo_Discount_Rules_Engine::apply() on
 *   woocommerce_before_calculate_totals and when the cart is read from the
 *   session without a calculation of the totals (session_prices()). The classic
 *   cart and the mini cart show the price before the tier struck through; the
 *   Cart and Checkout blocks show it from the Store API's regular and sale
 *   prices.
 * - Line notes ("Quantity discount: 10% off") are cart item data, which classic
 *   and block carts show under the line, green and small (NOTE_CLASS); order
 *   lines keep them (ARNSMESU_Woo_Discount_Rules::ITEM_NOTE).
 * - "You save": a row before the order total of the classic cart and checkout,
 *   and the same row in the blocks' order meta slot (Store API data
 *   extensions.arnsmesu-discount-rules, read by assets/js/woo-discount-rules-blocks.js).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Discount_Rules_Cart {

	/** Class of the note under the lines, green and small (assets/css/woo-discount-rules.css). */
	const NOTE_CLASS = 'arnsmesu-dr-note';

	/** @var int Calculations of the totals in this request before the cart was read from the session. */
	private static $calculations = 0;

	public static function init() {
		add_action( 'woocommerce_before_calculate_totals', array( 'ARNSMESU_Woo_Discount_Rules_Engine', 'apply' ), 20 );
		add_action( 'woocommerce_load_cart_from_session', array( __CLASS__, 'session_start' ) );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'session_prices' ), 20 );
		add_filter( 'woocommerce_cart_item_price', array( __CLASS__, 'item_price' ), 20, 3 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_meta' ), 10, 2 );

		$settings = ARNSMESU_Woo_Discount_Rules::settings();

		if ( ! empty( $settings['savings_row'] ) ) {
			add_action( 'woocommerce_cart_totals_before_order_total', array( __CLASS__, 'savings_row' ) );
			add_action( 'woocommerce_review_order_before_order_total', array( __CLASS__, 'savings_row' ) );
			self::register_store_api_data();
			// The block script loads only where WooCommerce renders the Cart or Checkout block.
			add_action( 'woocommerce_blocks_cart_block_registration', array( __CLASS__, 'register_block_integration' ) );
			add_action( 'woocommerce_blocks_checkout_block_registration', array( __CLASS__, 'register_block_integration' ) );
		}
	}

	/** The cart is about to be read from the session: the calculations of the totals so far. */
	public static function session_start() {
		self::$calculations = did_action( 'woocommerce_before_calculate_totals' );
	}

	/**
	 * The prices of a cart read from the session, for the mini cart, which shows
	 * them without calculating the totals. When the totals were calculated while
	 * the cart was read (product option extensions such as PPOM do that), the
	 * tiers are already set, with the option prices those extensions add on top
	 * of them afterwards: the prices stay as they are.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function session_prices( $cart ) {
		if ( did_action( 'woocommerce_before_calculate_totals' ) > self::$calculations ) {
			return;
		}

		ARNSMESU_Woo_Discount_Rules_Engine::apply( $cart );
	}

	/**
	 * The price of a discounted line in the classic cart and the mini cart: the
	 * price before the tier struck through. What extensions add to the price
	 * after the tier (product option prices) is in both prices.
	 *
	 * @param string $html      Price HTML.
	 * @param array  $cart_item Cart line.
	 * @param string $key       Cart item key.
	 * @return string
	 */
	public static function item_price( $html, $cart_item, $key ) {
		$line = ARNSMESU_Woo_Discount_Rules_Engine::applied( $key );

		if ( ! $line || ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
			return $html;
		}

		$price = (float) $cart_item['data']->get_price( 'edit' );
		$added = $price - $line['price'];

		return wc_format_sale_price( ARNSMESU_Woo_Discount_Rules_Engine::cart_price( $cart_item['data'], $line['regular'] + $added ), ARNSMESU_Woo_Discount_Rules_Engine::cart_price( $cart_item['data'], $price ) );
	}

	/**
	 * The note of a discounted line, under the line in classic and block carts.
	 *
	 * @param array $item_data Item data.
	 * @param array $cart_item Cart line.
	 * @return array
	 */
	public static function item_data( $item_data, $cart_item ) {
		$line = isset( $cart_item['key'] ) ? ARNSMESU_Woo_Discount_Rules_Engine::applied( $cart_item['key'] ) : null;

		if ( $line ) {
			$item_data[] = array(
				'key'       => $line['label'],
				'value'     => $line['value'],
				// The classic cart names the row after its label (dl.variation, dt/dd.variation-<label>), a text a translation sets: the value carries the class.
				'display'   => '<span class="' . self::NOTE_CLASS . '">' . esc_html( $line['value'] ) . '</span>',
				// The Cart and Checkout blocks give the row the className of the line data.
				'className' => 'wc-block-components-product-details__' . self::NOTE_CLASS,
			);
		}

		return $item_data;
	}

	/**
	 * Order lines keep the discount note.
	 *
	 * @param WC_Order_Item_Product $item Order line.
	 * @param string                $key  Cart item key.
	 */
	public static function order_line_meta( $item, $key ) {
		$line = ARNSMESU_Woo_Discount_Rules_Engine::applied( $key );

		if ( $line ) {
			$item->add_meta_data(
				ARNSMESU_Woo_Discount_Rules::ITEM_NOTE,
				array(
					'label' => $line['label'],
					'value' => $line['value'],
				),
				true
			);
		}
	}

	/** The "You save" row before the order total of the classic cart and checkout. */
	public static function savings_row() {
		$saved = WC()->cart ? ARNSMESU_Woo_Discount_Rules_Engine::savings( WC()->cart ) : 0;

		if ( $saved <= 0 ) {
			return;
		}

		printf(
			'<tr class="arnsmesu-dr-saved"><th>%1$s</th><td data-title="%2$s">%3$s</td></tr>',
			esc_html__( 'You save', 'arn-smart-site-utilities-for-elementor' ),
			esc_attr__( 'You save', 'arn-smart-site-utilities-for-elementor' ),
			wp_kses( wc_price( $saved ), ARNSMESU_Text_Support::price_allowed_html() )
		);
	}

	/** "You save" in the Store API cart response, which the Cart and Checkout blocks read. */
	private static function register_store_api_data() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'cart',
				'namespace'       => ARNSMESU_Woo_Discount_Rules::STORE_API_NAMESPACE,
				'data_callback'   => array( __CLASS__, 'store_api_data' ),
				'schema_callback' => array( __CLASS__, 'store_api_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	public static function store_api_data() {
		$saved = WC()->cart ? ARNSMESU_Woo_Discount_Rules_Engine::savings( WC()->cart ) : 0;

		return array(
			'label'  => __( 'You save', 'arn-smart-site-utilities-for-elementor' ),
			'amount' => $saved > 0 ? html_entity_decode( wp_strip_all_tags( wc_price( $saved ) ), ENT_QUOTES, 'UTF-8' ) : null,
		);
	}

	public static function store_api_schema() {
		$text = array(
			'type'     => array( 'string', 'null' ),
			'context'  => array( 'view', 'edit' ),
			'readonly' => true,
		);

		return array(
			'label'  => array_merge( $text, array( 'description' => __( 'Label of the savings row.', 'arn-smart-site-utilities-for-elementor' ) ) ),
			'amount' => array_merge( $text, array( 'description' => __( 'What the tiers save, formatted, or null without savings.', 'arn-smart-site-utilities-for-elementor' ) ) ),
		);
	}

	/**
	 * Registers the block script with the Cart or Checkout block.
	 *
	 * @param Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry $registry Integration registry of the block.
	 */
	public static function register_block_integration( $registry ) {
		ARNSMESU_Woo_Discount_Rules::load( 'blocks' );

		if ( ! $registry->is_registered( ARNSMESU_Woo_Discount_Rules_Blocks::NAME ) ) {
			$registry->register( new ARNSMESU_Woo_Discount_Rules_Blocks() );
		}
	}
}
