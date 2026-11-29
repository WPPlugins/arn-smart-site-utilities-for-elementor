<?php
/**
 * Quantity discounts in wp-admin (VDX-F-038): the "Quantity discounts" tab of
 * the product data box, where a product gets its quantity tiers (from a
 * quantity, a percentage off or a price per item). The tiers are saved with
 * WooCommerce's product form, which checks its own nonce and the user's
 * capability before woocommerce_admin_process_product_object, and are cleaned
 * by ARNSMESU_Woo_Discount_Rules::clean_tiers(). The meta key is ARN Smart
 * Vendix's too. A tier that takes the product to 0 (100 % off, a price per
 * item of 0) shows a warning after the save (PZ-CC-03).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Discount_Rules_Admin {

	/** Name of the tier rows in the product form. */
	const FIELD = 'arnsmesu_discount_tiers';

	/** ID of the product data panel. */
	const PANEL = 'arnsmesu_discount_tiers_data';

	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'product_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'product_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
	}

	/**
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public static function product_tab( $tabs ) {
		$tabs['arnsmesu_discount_tiers'] = array(
			'label'    => __( 'Quantity discounts', 'arn-smart-site-utilities-for-elementor' ),
			'target'   => self::PANEL,
			'class'    => array( 'hide_if_grouped', 'hide_if_external' ),
			'priority' => 65,
		);

		return $tabs;
	}

	/** The tier rows of the product. */
	public static function product_panel() {
		global $product_object;

		$tiers = $product_object instanceof WC_Product ? ARNSMESU_Woo_Discount_Rules::clean_tiers( $product_object->get_meta( ARNSMESU_Woo_Discount_Rules::META_TIERS ) ) : array();
		$types = array(
			'percent' => __( 'Discount (%)', 'arn-smart-site-utilities-for-elementor' ),
			'price'   => __( 'Price per item', 'arn-smart-site-utilities-for-elementor' ),
		);
		?>
		<div id="<?php echo esc_attr( self::PANEL ); ?>" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<p class="form-field"><?php esc_html_e( 'From a quantity of this product in the cart (all of its variations together), each item costs less: a percentage off, or a price per item entered as product prices are. Leave a row empty to remove it. The tiers apply while Quantity Discounts is on (ARN Utilities → WooCommerce).', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php for ( $index = 0; $index < ARNSMESU_Woo_Discount_Rules::MAX_TIERS; $index++ ) : ?>
					<?php
					$tier = isset( $tiers[ $index ] ) ? $tiers[ $index ] : array(
						'qty'   => '',
						'type'  => 'percent',
						'value' => '',
					);
					$name = self::FIELD . '[' . $index . ']';
					?>
					<p class="form-field arnsmesu-discount-tier">
						<label for="<?php echo esc_attr( self::FIELD . '-' . $index . '-qty' ); ?>">
							<?php
							/* translators: %d: Number of the tier row. */
							echo esc_html( sprintf( __( 'Tier %d', 'arn-smart-site-utilities-for-elementor' ), $index + 1 ) );
							?>
						</label>
						<input type="number" min="2" max="100000" step="1" class="short" id="<?php echo esc_attr( self::FIELD . '-' . $index . '-qty' ); ?>" name="<?php echo esc_attr( $name ); ?>[qty]" value="<?php echo esc_attr( $tier['qty'] ); ?>" placeholder="<?php esc_attr_e( 'From quantity', 'arn-smart-site-utilities-for-elementor' ); ?>" aria-label="<?php esc_attr_e( 'From quantity', 'arn-smart-site-utilities-for-elementor' ); ?>">
						<select name="<?php echo esc_attr( $name ); ?>[type]" aria-label="<?php esc_attr_e( 'Discount type', 'arn-smart-site-utilities-for-elementor' ); ?>">
							<?php foreach ( $types as $value => $text ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $tier['type'], $value ); ?>><?php echo esc_html( $text ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" inputmode="decimal" class="short wc_input_price" name="<?php echo esc_attr( $name ); ?>[value]" value="<?php echo esc_attr( '' === (string) $tier['value'] ? '' : wc_format_localized_decimal( $tier['value'] ) ); ?>" placeholder="<?php esc_attr_e( 'Percentage or price', 'arn-smart-site-utilities-for-elementor' ); ?>" aria-label="<?php esc_attr_e( 'Percentage or price', 'arn-smart-site-utilities-for-elementor' ); ?>">
					</p>
				<?php endfor; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Saves the tiers with the product; WooCommerce has checked the product
	 * form's nonce and the edit capability before this action. A form without
	 * the rows leaves the saved tiers as they are.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save_product( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked by WooCommerce (woocommerce_meta_nonce) before woocommerce_admin_process_product_object; clean_tiers() sanitizes every value.
		if ( ! isset( $_POST[ self::FIELD ] ) || ! is_array( $_POST[ self::FIELD ] ) ) {
			return;
		}

		$tiers = ARNSMESU_Woo_Discount_Rules::clean_tiers( wp_unslash( $_POST[ self::FIELD ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( $tiers ) {
			$product->update_meta_data( ARNSMESU_Woo_Discount_Rules::META_TIERS, $tiers );
		} else {
			$product->delete_meta_data( ARNSMESU_Woo_Discount_Rules::META_TIERS );
		}

		// A tier of 100 % off or a price per item of 0 takes the product to 0: the checkout refuses a cart that the
		// quantity discounts take to 0 (ARNSMESU_Woo_Zero_Total), so the product screen says so after the save.
		foreach ( $tiers as $tier ) {
			if ( ( 'percent' === $tier['type'] && (float) $tier['value'] >= 100 ) || ( 'price' === $tier['type'] && (float) $tier['value'] <= 0 ) ) {
				/* translators: %d: Quantity from which the tier applies. */
				WC_Admin_Meta_Boxes::add_error( sprintf( __( 'The quantity discount from %d items takes the price of this product to 0. The checkout refuses a cart that the quantity discounts take to 0.', 'arn-smart-site-utilities-for-elementor' ), $tier['qty'] ) );
				break;
			}
		}
	}
}
