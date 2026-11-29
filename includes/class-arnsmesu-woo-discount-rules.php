<?php
/**
 * Quantity discounts (VDX-F-038): quantity tiers of products, such as "5 or
 * more: 10% off, 10 or more: 15% off", shown on the product page and applied in
 * the cart.
 *
 * - Tiers are set in the product editor (Product data → Quantity discounts) and
 *   kept as product meta (META_TIERS, the same key in ARN Smart Vendix). A tier
 *   is a percentage off or a price per item, from a quantity of the product in
 *   the cart: all of its variations and lines together.
 * - Settings: ARN Utilities → WooCommerce → Quantity Discounts (settings key
 *   "woo_discount_rules", the same as in ARN Smart Vendix): the switch, the
 *   table or the short view on product pages, its title, and the "You save" row.
 *
 * Prices are worked out from the product's own price, so coupons apply to the
 * discounted price and the order limits count the discounted amounts. The
 * checkout refuses a cart that the tiers take to 0 (ARNSMESU_Woo_Zero_Total,
 * PZ-CC-03); saving a tier that takes a product to 0 shows a warning.
 *
 * The module is off until its switch is on (sanitize_settings() stores "_active"
 * then), and it does not start while ARN Smart Vendix runs the WooCommerce tools
 * (ARNSMESU_Pro_Handover). init() loads:
 * - -engine: the tiers and the prices of the cart;
 * - -cart (store requests): the prices in the cart, line notes, the "You save"
 *   row of the classic and block cart and checkout;
 * - -front (store pages): the tier table or the short view on product pages;
 * - -admin (wp-admin): the product data tab of the tiers.
 * Order lines keep the discount note, shown in the order screen, emails and the
 * account also when the module is off later.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Discount_Rules {

	const TOOL = 'woo_discount_rules';

	/** Product meta of the quantity tiers, shared with ARN Smart Vendix: rows of qty, type (percent or price) and value. */
	const META_TIERS = '_arnvx_discount_tiers';

	/** Order item meta: the discount of the line (label and value), shared with ARN Smart Vendix. */
	const ITEM_NOTE = '_arnvx_discount_note';

	/** Main file of ARN Smart Vendix, which reads the same tiers while it is installed. */
	const VENDIX_FILE = 'arn-vendix/arn-vendix.php';

	/** Style and script handles. */
	const STYLE  = 'arnsmesu-woo-discount-rules';
	const SCRIPT = 'arnsmesu-woo-discount-rules';

	/** Store API namespace of the cart data (extensions.arnsmesu-discount-rules). */
	const STORE_API_NAMESPACE = 'arnsmesu-discount-rules';

	const MAX_TIERS = 6;

	const TIER_TYPES = array( 'percent', 'price' );

	public static function default_settings() {
		return array(
			'enabled'     => 0,
			'display'     => 'table',
			'tier_title'  => '',
			'savings_row' => 1,
			'_active'     => 0,
		);
	}

	public static function sanitize_settings( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$title = isset( $raw['tier_title'] ) && is_scalar( $raw['tier_title'] ) ? sanitize_text_field( (string) $raw['tier_title'] ) : '';

		$settings = array(
			'enabled'     => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
			'display'     => isset( $raw['display'] ) && 'chips' === $raw['display'] ? 'chips' : 'table',
			'tier_title'  => function_exists( 'mb_substr' ) ? mb_substr( $title, 0, 80 ) : substr( $title, 0, 80 ),
			'savings_row' => ARNSMESU_Tool_UI::flag( $raw, 'savings_row' ),
		);

		// The same "_active" as ARN Smart Vendix keeps, so the settings move on to it as they are.
		$settings['_active'] = $settings['enabled'];

		return $settings;
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	/**
	 * Quantity tiers as they are saved: rows of a quantity from 2, the type
	 * (percent off or a price per item) and the value, by quantity, one row per
	 * quantity.
	 *
	 * @param mixed $rows Submitted or saved rows.
	 * @return array[]
	 */
	public static function clean_tiers( $rows ) {
		$tiers = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$qty   = isset( $row['qty'] ) && is_numeric( $row['qty'] ) ? (int) $row['qty'] : 0;
			$type  = isset( $row['type'] ) && in_array( $row['type'], self::TIER_TYPES, true ) ? $row['type'] : 'percent';
			$value = self::clean_amount( isset( $row['value'] ) ? $row['value'] : '' );

			if ( $qty < 2 || $qty > 100000 || '' === $value ) {
				continue;
			}

			if ( 'percent' === $type ) {
				$value = (string) min( 100, (float) $value );
			}

			$tiers[ $qty ] = array(
				'qty'   => $qty,
				'type'  => $type,
				'value' => $value,
			);
		}

		ksort( $tiers );

		return array_slice( array_values( $tiers ), 0, self::MAX_TIERS );
	}

	/**
	 * A percentage or a price in WooCommerce's decimal format; empty when not
	 * set or below 0.
	 *
	 * @param mixed $value Submitted or saved value.
	 * @return string
	 */
	public static function clean_amount( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return '';
		}

		$amount = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( sanitize_text_field( (string) $value ) ) : preg_replace( '/[^0-9.]/', '', (string) $value );

		return is_numeric( $amount ) && (float) $amount >= 0 ? (string) $amount : '';
	}

	/** Title of the tier table when the panel leaves it empty. */
	public static function default_title() {
		return __( 'Buy more, save more', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Loads one part of the module.
	 *
	 * @param string $part engine, cart, front, admin or blocks.
	 */
	public static function load( $part ) {
		require_once __DIR__ . '/class-arnsmesu-woo-discount-rules-' . $part . '.php';
	}

	/** Starts the module while its switch is on, WooCommerce is active and ARN Smart Vendix does not run the WooCommerce tools. */
	public static function init() {
		if ( ! class_exists( 'WooCommerce', false ) || ARNSMESU_Pro_Handover::handles( 'woocommerce' ) ) {
			return;
		}

		$settings = self::settings();

		if ( empty( $settings['_active'] ) ) {
			return;
		}

		self::load( 'engine' );

		if ( is_admin() ) {
			self::load( 'admin' );
			ARNSMESU_Woo_Discount_Rules_Admin::init();
		}

		if ( ! is_admin() || wp_doing_ajax() ) {
			self::load( 'cart' );
			ARNSMESU_Woo_Discount_Rules_Cart::init();
			self::load( 'front' );
			ARNSMESU_Woo_Discount_Rules_Front::init();
		}

		// Order lines: the order screen, emails, the order received page and the account.
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( __CLASS__, 'order_line_display' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_order_meta' ) );
	}

	/**
	 * The discount of an order line, under the line.
	 *
	 * @param array         $formatted Formatted meta.
	 * @param WC_Order_Item $item      Order item.
	 * @return array
	 */
	public static function order_line_display( $formatted, $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return $formatted;
		}

		$note = $item->get_meta( self::ITEM_NOTE );
		if ( is_array( $note ) && isset( $note['label'], $note['value'] ) ) {
			$formatted['arnsmesu_discount'] = (object) array(
				'key'           => self::ITEM_NOTE,
				'value'         => $note['value'],
				'display_key'   => esc_html( $note['label'] ),
				'display_value' => wpautop( esc_html( $note['value'] ) ),
			);
		}

		return $formatted;
	}

	/**
	 * @param string[] $keys Order item meta keys the order screen does not list.
	 * @return string[]
	 */
	public static function hidden_order_meta( $keys ) {
		$keys[] = self::ITEM_NOTE;

		return $keys;
	}

	/**
	 * Uninstall: with the full cleanup, the quantity tiers of the products (the
	 * settings go with the plugin's settings option), unless ARN Smart Vendix is
	 * installed: it keeps using the same meta. Orders keep their lines' notes.
	 *
	 * @param bool $delete_all_data Whether the administrator chose the full cleanup.
	 */
	public static function uninstall( $delete_all_data ) {
		if ( ! $delete_all_data || is_file( WP_PLUGIN_DIR . '/' . self::VENDIX_FILE ) ) {
			return;
		}

		delete_post_meta_by_key( self::META_TIERS );
	}

	/* Settings panel ------------------------------------------------------------- */

	public static function render_panel() {
		$s = self::settings();

		ARNSMESU_Tool_UI::panel_open( 'woocommerce-discount-rules', __( 'Quantity Discounts', 'arn-smart-site-utilities-for-elementor' ), __( 'Quantity tiers of products: "5 or more: -10%", shown on the product page and applied in the cart.', 'arn-smart-site-utilities-for-elementor' ) );

		if ( ! class_exists( 'WooCommerce', false ) ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'WooCommerce is not active: these features stay off until it is.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';

			// The fields need WooCommerce; saving this screen meanwhile keeps the settings as they are.
			foreach ( array_diff_key( $s, array( '_active' => 0 ) ) as $field => $value ) {
				echo '<input type="hidden" name="' . esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, $field ) ) . '" value="' . esc_attr( $value ) . '">';
			}

			ARNSMESU_Tool_UI::panel_close();
			return;
		}

		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Apply the quantity tiers of products', 'arn-smart-site-utilities-for-elementor' ), $s );
		echo '<p class="description">' . esc_html__( 'Tiers: Products → edit a product → Product data → Quantity discounts (such as 5 or more: -10%, 10 or more: a price of 11.90 each). They count all of the product\'s variations in the cart together. Coupons apply to the discounted prices.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';

		ARNSMESU_Tool_UI::select(
			self::TOOL,
			'display',
			__( 'On product pages', 'arn-smart-site-utilities-for-elementor' ),
			$s,
			array(
				'table' => __( 'A table of the tiers under the price', 'arn-smart-site-utilities-for-elementor' ),
				'chips' => __( 'A short view: one rounded label per tier', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		?>
		<div class="arnsmesu-field">
			<label><strong><?php esc_html_e( 'Title of the table', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
				<input type="text" class="regular-text" maxlength="80" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'tier_title' ) ); ?>" value="<?php echo esc_attr( $s['tier_title'] ); ?>" placeholder="<?php echo esc_attr( self::default_title() ); ?>">
			</label>
		</div>
		<?php
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'savings_row', __( '"You save" line under the subtotal of the cart and the checkout (the sum of the tier discounts)', 'arn-smart-site-utilities-for-elementor' ), $s );

		ARNSMESU_Tool_UI::panel_close();
	}
}
