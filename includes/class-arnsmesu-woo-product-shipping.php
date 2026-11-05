<?php
/**
 * Shipping on the product page (VDX-F-044): under "Add to cart" a box where
 * the customer sees the shipping methods and their costs for the product.
 *
 * Settings key "woo_product_shipping" (Site Utilities → WooCommerce → Shipping
 * on the Product Page), off by default. sanitize_settings() stores "_active"
 * while the switch is on; the plugin calls init() only then, with WooCommerce
 * active, and not while ARN Smart Vendix runs the WooCommerce tools
 * (ARNSMESU_Pro_Handover, "woocommerce"). Vendix keeps the same settings under
 * the same key.
 *
 * The box comes after WooCommerce's add to cart form
 * (woocommerce_after_add_to_cart_form). It shows only on the page of a product
 * that is shipped: not for virtual or downloadable products, grouped and
 * external products, or while WooCommerce's shipping is off. The page itself
 * carries no address and no cost, so it can be cached: the script
 * (assets/js/woo-product-shipping.js) asks WooCommerce's wc-ajax endpoint
 * (AJAX) for them, on load only when the visitor has a WooCommerce session, is
 * logged in or entered an address in the box before (a mark in the browser's
 * localStorage, never the address; see the script). The answer is worked out by class-arnsmesu-woo-product-shipping-rates.php,
 * which loads only for that request. Styles in assets/css/woo-product-shipping.css.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Product_Shipping {

	const TOOL = 'woo_product_shipping';

	/** wc-ajax action of the shipping answer (WC_AJAX::get_endpoint()). */
	const AJAX = 'arnsmesu_product_shipping';

	/** Handle of the stylesheet and of the script. */
	const HANDLE = 'arnsmesu-woo-product-shipping';

	public static function default_settings() {
		return array(
			'enabled' => 0,
			'_active' => 0,
		);
	}

	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		// The switch is not on the screen while WooCommerce is off: then the saved settings stay as they are.
		if ( empty( $raw['fields_present'] ) ) {
			return self::settings();
		}

		$enabled = ARNSMESU_Tool_UI::flag( $raw, 'enabled' );

		return array(
			'enabled' => $enabled,
			'_active' => $enabled,
		);
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	/** Nothing starts while ARN Smart Vendix runs the WooCommerce tools. */
	public static function init() {
		if ( ! class_exists( 'WooCommerce', false ) || ARNSMESU_Pro_Handover::handles( 'woocommerce' ) ) {
			return;
		}

		// wc-ajax requests are store front requests.
		add_action( 'wc_ajax_' . self::AJAX, array( __CLASS__, 'answer' ) );

		if ( is_admin() ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'render_box' ) );
	}

	/**
	 * Whether a product gets the box: a product that is shipped, while WooCommerce ships.
	 *
	 * @param WC_Product|mixed $product Product.
	 * @return bool
	 */
	public static function ships( $product ) {
		return $product instanceof WC_Product
			&& wc_shipping_enabled()
			&& ! $product->is_type( array( 'grouped', 'external' ) )
			&& $product->needs_shipping();
	}

	/** The product of the product page, when it gets the box. */
	private static function page_product() {
		if ( ! is_product() ) {
			return null;
		}
		$product = wc_get_product( get_queried_object_id() );
		return self::ships( $product ) ? $product : null;
	}

	/** The stylesheet and the script, on the page of a product that gets the box. */
	public static function enqueue_assets() {
		if ( null === self::page_product() ) {
			return;
		}

		wp_enqueue_style( self::HANDLE, ARNSMESU_URL . 'assets/css/woo-product-shipping.css', array(), ARNSMESU_VERSION );
		// WooCommerce's country and province script, as on its own shipping calculator.
		wp_enqueue_script( 'wc-country-select' );
		wp_enqueue_script(
			self::HANDLE,
			ARNSMESU_URL . 'assets/js/woo-product-shipping.js',
			array( 'jquery', 'wc-country-select' ),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			self::HANDLE,
			'arnsmesuProductShipping',
			array(
				'url'         => WC_AJAX::get_endpoint( self::AJAX ),
				'shipping'    => __( 'Shipping', 'arn-smart-site-utilities-for-elementor' ),
				'enter'       => __( 'Enter your address to see the options', 'arn-smart-site-utilities-for-elementor' ),
				'change'      => __( 'Change', 'arn-smart-site-utilities-for-elementor' ),
				'choose'      => __( 'Choose an option first.', 'arn-smart-site-utilities-for-elementor' ),
				'calculating' => __( 'Calculating…', 'arn-smart-site-utilities-for-elementor' ),
				'failed'      => __( 'The shipping cost could not be calculated. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	/** woocommerce_after_add_to_cart_form: the box under the form, on the product page only. */
	public static function render_box() {
		global $product;

		$page_product = self::page_product();
		if ( null === $page_product || ! $product instanceof WC_Product || $product->get_id() !== $page_product->get_id() ) {
			return;
		}

		$id = 'arnsmesu-ship-' . $product->get_id();
		?>
		<div class="arnsmesu-ship" data-arnsmesu-ship data-product="<?php echo esc_attr( $product->get_id() ); ?>" data-variable="<?php echo esc_attr( $product->is_type( 'variable' ) ? '1' : '0' ); ?>" hidden>
			<div class="arnsmesu-ship__head">
				<strong class="arnsmesu-ship__title" data-arnsmesu-ship-title><?php esc_html_e( 'Shipping', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
				<button type="button" class="arnsmesu-ship__toggle" data-arnsmesu-ship-toggle aria-expanded="false" aria-controls="<?php echo esc_attr( $id . '-form' ); ?>"><?php esc_html_e( 'Enter your address to see the options', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</div>
			<div class="arnsmesu-ship__body">
				<form class="arnsmesu-ship__form" id="<?php echo esc_attr( $id . '-form' ); ?>" data-arnsmesu-ship-form hidden>
					<?php self::address_fields(); ?>
					<p class="arnsmesu-ship__actions">
						<button type="submit" class="button"><?php esc_html_e( 'Calculate shipping', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					</p>
				</form>
				<div class="arnsmesu-ship__result" data-arnsmesu-ship-result aria-live="polite"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * The fields of WooCommerce's shipping calculator (cart/shipping-calculator.php):
	 * its field names, so its country script switches the provinces, and its
	 * labels for every country ("Country / Region", "State / County",
	 * "Postcode / ZIP"); the store's country first while the page does not know
	 * the customer's.
	 */
	private static function address_fields() {
		$countries = WC()->countries->get_shipping_countries();
		$country   = WC()->countries->get_base_country();
		$country   = isset( $countries[ $country ] ) ? $country : (string) key( $countries );
		$states    = WC()->countries->get_states( $country );
		?>
		<p class="form-row arnsmesu-ship__full" id="calc_shipping_country_field">
			<label for="calc_shipping_country"><?php esc_html_e( 'Country / Region', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<select name="calc_shipping_country" id="calc_shipping_country" class="country_to_state country_select" rel="calc_shipping_state" autocomplete="shipping country">
				<?php foreach ( $countries as $code => $name ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $country, $code ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="form-row" id="calc_shipping_state_field">
			<label for="calc_shipping_state"><?php esc_html_e( 'State / County', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<?php if ( is_array( $states ) && array() !== $states ) : ?>
				<select name="calc_shipping_state" id="calc_shipping_state" class="state_select" autocomplete="shipping address-level1">
					<option value=""><?php esc_html_e( 'Select an option…', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					<?php foreach ( $states as $code => $name ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php elseif ( is_array( $states ) ) : ?>
				<input type="hidden" name="calc_shipping_state" id="calc_shipping_state" value="">
			<?php else : ?>
				<input type="text" class="input-text" name="calc_shipping_state" id="calc_shipping_state" value="" autocomplete="shipping address-level1">
			<?php endif; ?>
		</p>
		<p class="form-row" id="calc_shipping_postcode_field">
			<label for="calc_shipping_postcode"><?php esc_html_e( 'Postcode / ZIP', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input type="text" class="input-text" name="calc_shipping_postcode" id="calc_shipping_postcode" value="" autocomplete="shipping postal-code">
		</p>
		<?php
	}

	/** wc-ajax: the shipping answer for the product (class-arnsmesu-woo-product-shipping-rates.php). */
	public static function answer() {
		require_once __DIR__ . '/class-arnsmesu-woo-product-shipping-rates.php';
		ARNSMESU_Woo_Product_Shipping_Rates::answer();
	}

	/* Settings panel ------------------------------------------------------------- */

	public static function render_panel() {
		ARNSMESU_Tool_UI::panel_open( 'woocommerce-product-shipping', __( 'Shipping on the Product Page', 'arn-smart-site-utilities-for-elementor' ), __( 'Under "Add to cart", customers see the shipping methods and costs of the product for their address.', 'arn-smart-site-utilities-for-elementor' ) );

		if ( ! class_exists( 'WooCommerce', false ) ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'WooCommerce is not active: these features stay off until it is.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
			ARNSMESU_Tool_UI::panel_close();
			return;
		}

		$s = self::settings();
		?>
		<input type="hidden" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'fields_present' ) ); ?>" value="1">
		<?php
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Show the shipping costs on the product page', 'arn-smart-site-utilities-for-elementor' ), $s );
		echo '<p class="description">' . esc_html__( 'The costs come from your WooCommerce shipping zones and methods for the product, the chosen option and the quantity on the page; the cart may change them. The address the customer enters is used in the cart as well.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'The box shows only for products that are shipped (not for virtual, downloadable, grouped or external products). The page stays cacheable: the costs are asked for with a small request.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';

		ARNSMESU_Tool_UI::panel_close();
	}
}
