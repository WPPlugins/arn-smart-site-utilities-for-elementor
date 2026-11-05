<?php
/**
 * Order limits (VDX-F-039): a minimum and a maximum quantity, "sold in multiples
 * of" and a minimum and a maximum amount, for products, product categories and
 * the whole cart.
 *
 * - Product limits (minimum, maximum, multiple) are set in the product editor
 *   (Product data → Inventory) and kept as product meta. A variable product's
 *   limits count all of its variations in the cart together; there are no limits
 *   per variation.
 * - Category limits (minimum and maximum quantity and amount of the category's
 *   products in the cart, the products of its sub-categories included) are set on
 *   the category screen and kept as term meta.
 * - Cart limits (minimum and maximum number of items and order amount) are the
 *   settings of the panel: ARN Utilities → WooCommerce → Order Limits (settings
 *   key "woo_order_limits").
 * The meta keys (META_*) and the settings are the same in ARN Smart Vendix, so
 * the limits stay when a store moves on to it.
 *
 * Amounts count the products as the cart shows them: with or without tax as
 * WooCommerce displays cart prices, after coupon discounts, without shipping and
 * fees, from each cart line's own totals. They are entered in the store
 * currency.
 *
 * The module is off until its switch is on (sanitize_settings() stores
 * "_active" then), and it does not start while ARN Smart Vendix runs the
 * WooCommerce tools (ARNSMESU_Pro_Handover). init() loads:
 * - class-arnsmesu-woo-order-limits-admin.php in wp-admin: the product and
 *   category fields;
 * - class-arnsmesu-woo-order-limits-cart.php on store requests (admin-ajax,
 *   wc-ajax and the Store API included): the quantity fields, the add to cart and
 *   cart update checks, and the check of the cart and the checkout.
 * Nothing is enqueued: the module works through WooCommerce's quantity fields
 * and notices.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Limits {

	const TOOL = 'woo_order_limits';

	/** Product meta (product limits) and product category term meta (category limits), shared with ARN Smart Vendix. */
	const META_MIN_QTY    = '_arnvx_order_limits_min_qty';
	const META_MAX_QTY    = '_arnvx_order_limits_max_qty';
	const META_STEP       = '_arnvx_order_limits_step';
	const META_MIN_AMOUNT = '_arnvx_order_limits_min_amount';
	const META_MAX_AMOUNT = '_arnvx_order_limits_max_amount';

	/** Largest quantity a limit can have. */
	const MAX_QUANTITY = 1000000;

	/** Main file of ARN Smart Vendix, which reads the same meta while it is installed. */
	const VENDIX_FILE = 'arn-vendix/arn-vendix.php';

	public static function default_settings() {
		return array(
			'enabled'    => 0,
			'min_qty'    => 0,
			'max_qty'    => 0,
			'min_amount' => '',
			'max_amount' => '',
			'_active'    => 0,
		);
	}

	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		$settings = array(
			'enabled' => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
			'min_qty' => self::clean_quantity( isset( $raw['min_qty'] ) ? $raw['min_qty'] : 0 ),
			'max_qty' => self::clean_quantity( isset( $raw['max_qty'] ) ? $raw['max_qty'] : 0 ),
		);

		// A maximum below the minimum is raised to it.
		if ( $settings['max_qty'] && $settings['max_qty'] < $settings['min_qty'] ) {
			$settings['max_qty'] = $settings['min_qty'];
		}

		$settings['min_amount'] = self::clean_amount( isset( $raw['min_amount'] ) ? $raw['min_amount'] : '' );
		$settings['max_amount'] = self::clean_amount( isset( $raw['max_amount'] ) ? $raw['max_amount'] : '' );

		if ( '' !== $settings['min_amount'] && '' !== $settings['max_amount'] && (float) $settings['max_amount'] < (float) $settings['min_amount'] ) {
			$settings['max_amount'] = $settings['min_amount'];
		}

		// The same "_active" as ARN Smart Vendix keeps, so the settings move on to it as they are.
		$settings['_active'] = $settings['enabled'];

		return $settings;
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	/**
	 * A quantity limit: a whole number from 0 (no limit) to MAX_QUANTITY.
	 *
	 * @param mixed $value Submitted or saved value.
	 * @return int
	 */
	public static function clean_quantity( $value ) {
		if ( ! is_scalar( $value ) || ! is_numeric( trim( (string) $value ) ) ) {
			return 0;
		}

		return (int) min( self::MAX_QUANTITY, max( 0, floor( (float) $value ) ) );
	}

	/**
	 * An amount limit in WooCommerce's decimal format (the store's decimal
	 * separator becomes a point); empty for no limit, also for 0 or less.
	 *
	 * @param mixed $value Submitted or saved value.
	 * @return string
	 */
	public static function clean_amount( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
			return '';
		}

		$amount = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( sanitize_text_field( (string) $value ) ) : preg_replace( '/[^0-9.]/', '', (string) $value );

		return is_numeric( $amount ) && (float) $amount > 0 ? (string) $amount : '';
	}

	/**
	 * The limits of a product: the minimum and the maximum become multiples of
	 * the step (the minimum is at least one step, so the quantity field can only
	 * offer whole multiples), and a maximum below the minimum is raised to it.
	 * 0 means no limit; a step of 1 means any quantity.
	 *
	 * @param mixed $min  Minimum quantity.
	 * @param mixed $max  Maximum quantity.
	 * @param mixed $step Sold in multiples of.
	 * @return array{min:int,max:int,step:int}
	 */
	public static function clean_rule( $min, $max, $step ) {
		$min  = self::clean_quantity( $min );
		$max  = self::clean_quantity( $max );
		$step = max( 1, self::clean_quantity( $step ) );

		if ( $step > 1 ) {
			$min = max( $step, (int) ( ceil( $min / $step ) * $step ) );

			if ( $max ) {
				$max = max( $step, (int) ( floor( $max / $step ) * $step ) );
			}
		}

		if ( $max && $max < $min ) {
			$max = $min;
		}

		return array(
			'min'  => $min,
			'max'  => $max,
			'step' => $step,
		);
	}

	/** The store currency, in which the amounts are entered. */
	public static function store_currency() {
		return (string) get_option( 'woocommerce_currency', '' );
	}

	/**
	 * Loads one part of the module.
	 *
	 * @param string $part admin or cart.
	 */
	public static function load( $part ) {
		require_once __DIR__ . '/class-arnsmesu-woo-order-limits-' . $part . '.php';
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

		if ( is_admin() ) {
			self::load( 'admin' );
			ARNSMESU_Woo_Order_Limits_Admin::init();
		}

		if ( ! is_admin() || wp_doing_ajax() ) {
			self::load( 'cart' );
			ARNSMESU_Woo_Order_Limits_Cart::init();
		}
	}

	/**
	 * Uninstall: with the full cleanup, the limits of the products and the
	 * categories (the settings go with the plugin's settings option), unless
	 * ARN Smart Vendix is installed: it keeps using the same meta.
	 *
	 * @param bool $delete_all_data Whether the administrator chose the full cleanup.
	 */
	public static function uninstall( $delete_all_data ) {
		if ( ! $delete_all_data || is_file( WP_PLUGIN_DIR . '/' . self::VENDIX_FILE ) ) {
			return;
		}

		foreach ( array( self::META_MIN_QTY, self::META_MAX_QTY, self::META_STEP ) as $product_meta ) {
			delete_post_meta_by_key( $product_meta );
		}

		foreach ( array( self::META_MIN_QTY, self::META_MAX_QTY, self::META_MIN_AMOUNT, self::META_MAX_AMOUNT ) as $category_meta ) {
			delete_metadata( 'term', 0, $category_meta, '', true );
		}
	}

	/* Settings panel ------------------------------------------------------------- */

	public static function render_panel() {
		$s = self::settings();

		ARNSMESU_Tool_UI::panel_open( 'woocommerce-order-limits', __( 'Order Limits', 'arn-smart-site-utilities-for-elementor' ), __( 'Minimum and maximum quantities and amounts for products, categories and the whole cart, checked in the cart and at checkout.', 'arn-smart-site-utilities-for-elementor' ) );

		if ( ! class_exists( 'WooCommerce', false ) ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'WooCommerce is not active: these features stay off until it is.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';

			// The fields need WooCommerce; saving this screen meanwhile keeps the settings as they are.
			foreach ( array_diff_key( $s, array( '_active' => 0 ) ) as $field => $value ) {
				echo '<input type="hidden" name="' . esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, $field ) ) . '" value="' . esc_attr( $value ) . '">';
			}

			ARNSMESU_Tool_UI::panel_close();
			return;
		}

		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Apply the order limits: the cart limits below and the limits set on products and categories', 'arn-smart-site-utilities-for-elementor' ), $s );
		echo '<p class="description">' . esc_html__( 'Product limits: Products → edit a product → Product data → Inventory (minimum, maximum, sold in multiples of). Category limits: Products → Categories → edit a category (the quantity and the amount of its products in the cart, sub-categories included).', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'For a variable product, the limits count all of its variations in the cart together (such as 3 red and 3 blue for a minimum of 6); there are no limits per variation.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';

		echo '<h3>' . esc_html__( 'Cart limits', 'arn-smart-site-utilities-for-elementor' ) . '</h3>';
		self::quantity_field( 'min_qty', __( 'Minimum number of items in the cart', 'arn-smart-site-utilities-for-elementor' ), $s, __( '0 for no minimum.', 'arn-smart-site-utilities-for-elementor' ) );
		self::quantity_field( 'max_qty', __( 'Maximum number of items in the cart', 'arn-smart-site-utilities-for-elementor' ), $s, __( '0 for no maximum.', 'arn-smart-site-utilities-for-elementor' ) );
		self::amount_field( 'min_amount', __( 'Minimum order amount', 'arn-smart-site-utilities-for-elementor' ), $s );
		self::amount_field( 'max_amount', __( 'Maximum order amount', 'arn-smart-site-utilities-for-elementor' ), $s );

		$currency = self::store_currency();
		/* translators: %s: Store currency code, such as EUR. */
		$amounts = sprintf( __( 'Amounts count the products as the cart shows them: with or without tax as WooCommerce displays cart prices (WooCommerce → Settings → Tax), after coupon discounts, without shipping and fees. Enter them in the store currency (%s).', 'arn-smart-site-utilities-for-elementor' ), '' !== $currency ? $currency : '—' );
		echo '<p class="description">' . esc_html( $amounts ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Customers can add products up to the maximums. The cart and the checkout say what is missing or too much, in the classic and the block cart and checkout alike, and the order cannot be placed until the cart is within every limit. Leave a field empty for no limit.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';

		ARNSMESU_Tool_UI::panel_close();
	}

	/**
	 * A quantity field.
	 *
	 * @param string $field  Field key.
	 * @param string $label  Label.
	 * @param array  $values Settings.
	 * @param string $help   Description.
	 */
	private static function quantity_field( $field, $label, $values, $help ) {
		?>
		<div class="arnsmesu-field">
			<label><strong><?php echo esc_html( $label ); ?></strong>
				<input type="number" min="0" max="<?php echo esc_attr( self::MAX_QUANTITY ); ?>" step="1" class="small-text" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, $field ) ); ?>" value="<?php echo esc_attr( $values[ $field ] ); ?>">
			</label>
			<p class="description"><?php echo esc_html( $help ); ?></p>
		</div>
		<?php
	}

	/**
	 * An amount field in the store's decimal format.
	 *
	 * @param string $field  Field key.
	 * @param string $label  Label.
	 * @param array  $values Settings.
	 */
	private static function amount_field( $field, $label, $values ) {
		$value = '' === (string) $values[ $field ] ? '' : wc_format_localized_decimal( $values[ $field ] );
		?>
		<div class="arnsmesu-field">
			<label><strong><?php echo esc_html( $label ); ?></strong>
				<input type="text" inputmode="decimal" class="small-text" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, $field ) ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( wc_format_localized_decimal( '0' ) ); ?>">
			</label>
		</div>
		<?php
	}
}
