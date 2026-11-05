<?php
/**
 * Order limits in wp-admin (VDX-F-039): the fields of products (Product data →
 * Inventory) and of product categories (the add and edit category screens).
 *
 * Products save with WooCommerce's product form, which checks its own nonce and
 * the user's capability before woocommerce_admin_process_product_object.
 * Categories check this module's nonce and the edit_term capability. The values
 * are cleaned like the settings (ARNSMESU_Woo_Order_Limits::clean_rule(),
 * clean_quantity(), clean_amount()); an empty limit is removed.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Limits_Admin {

	const NONCE       = 'arnsmesu_order_limits';
	const NONCE_FIELD = 'arnsmesu_order_limits_nonce';

	public static function init() {
		add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );

		add_action( 'product_cat_add_form_fields', array( __CLASS__, 'add_category_fields' ) );
		add_action( 'product_cat_edit_form_fields', array( __CLASS__, 'edit_category_fields' ) );
		add_action( 'created_product_cat', array( __CLASS__, 'save_category' ) );
		add_action( 'edited_product_cat', array( __CLASS__, 'save_category' ) );
	}

	/* Products ------------------------------------------------------------------- */

	/** The product fields, in their own group of the Inventory tab (not for grouped and external products). */
	public static function product_fields() {
		global $product_object;

		$values = array(
			ARNSMESU_Woo_Order_Limits::META_MIN_QTY => '',
			ARNSMESU_Woo_Order_Limits::META_MAX_QTY => '',
			ARNSMESU_Woo_Order_Limits::META_STEP    => '',
		);

		if ( $product_object instanceof WC_Product ) {
			foreach ( array_keys( $values ) as $meta_key ) {
				$saved               = ARNSMESU_Woo_Order_Limits::clean_quantity( $product_object->get_meta( $meta_key ) );
				$values[ $meta_key ] = $saved ? (string) $saved : '';
			}
		}

		$fields = array(
			ARNSMESU_Woo_Order_Limits::META_MIN_QTY => array(
				'label'       => __( 'Minimum quantity', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'The least a customer can order of this product in one order. Empty for no minimum.', 'arn-smart-site-utilities-for-elementor' ),
			),
			ARNSMESU_Woo_Order_Limits::META_MAX_QTY => array(
				'label'       => __( 'Maximum quantity', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'The most a customer can order of this product in one order. Empty for no maximum.', 'arn-smart-site-utilities-for-elementor' ),
			),
			ARNSMESU_Woo_Order_Limits::META_STEP    => array(
				'label'       => __( 'Sold in multiples of', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'The quantity must be a multiple of this number, such as 6 for a box of six. The minimum and the maximum are rounded to it. Empty for any quantity.', 'arn-smart-site-utilities-for-elementor' ),
			),
		);

		echo '<div class="options_group hide_if_grouped hide_if_external">';
		echo '<p class="form-field"><strong>' . esc_html__( 'Order limits', 'arn-smart-site-utilities-for-elementor' ) . '</strong></p>';

		foreach ( $fields as $meta_key => $field ) {
			woocommerce_wp_text_input(
				array(
					'id'                => $meta_key,
					'label'             => $field['label'],
					'type'              => 'number',
					'value'             => $values[ $meta_key ],
					'placeholder'       => __( 'No limit', 'arn-smart-site-utilities-for-elementor' ),
					'desc_tip'          => true,
					'description'       => $field['description'],
					'custom_attributes' => array(
						'min'  => '0',
						'max'  => (string) ARNSMESU_Woo_Order_Limits::MAX_QUANTITY,
						'step' => '1',
					),
				)
			);
		}

		echo '<p class="form-field description">' . esc_html__( 'For a variable product, these limits count all of its variations in the cart together; there are no limits per variation. They apply while Order Limits is on (ARN Utilities → WooCommerce).', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Saves the product's limits with the product; WooCommerce has checked the
	 * product form's nonce and the edit capability before this action. A form
	 * without these fields leaves the saved limits as they are.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save_product( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked by WooCommerce (woocommerce_meta_nonce) before woocommerce_admin_process_product_object.
		if ( ! isset( $_POST[ ARNSMESU_Woo_Order_Limits::META_MIN_QTY ], $_POST[ ARNSMESU_Woo_Order_Limits::META_MAX_QTY ], $_POST[ ARNSMESU_Woo_Order_Limits::META_STEP ] ) ) {
			return;
		}

		$rule = ARNSMESU_Woo_Order_Limits::clean_rule(
			sanitize_text_field( wp_unslash( $_POST[ ARNSMESU_Woo_Order_Limits::META_MIN_QTY ] ) ),
			sanitize_text_field( wp_unslash( $_POST[ ARNSMESU_Woo_Order_Limits::META_MAX_QTY ] ) ),
			sanitize_text_field( wp_unslash( $_POST[ ARNSMESU_Woo_Order_Limits::META_STEP ] ) )
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$values = array(
			ARNSMESU_Woo_Order_Limits::META_MIN_QTY => $rule['min'],
			ARNSMESU_Woo_Order_Limits::META_MAX_QTY => $rule['max'],
			ARNSMESU_Woo_Order_Limits::META_STEP    => $rule['step'] > 1 ? $rule['step'] : 0,
		);

		foreach ( $values as $meta_key => $value ) {
			if ( $value ) {
				$product->update_meta_data( $meta_key, $value );
			} else {
				$product->delete_meta_data( $meta_key );
			}
		}
	}

	/* Product categories --------------------------------------------------------- */

	/**
	 * The category fields: meta key => label, and whether it is an amount.
	 *
	 * @return array<string,array{label:string,amount:bool}>
	 */
	private static function category_fields() {
		$symbol = html_entity_decode( get_woocommerce_currency_symbol( ARNSMESU_Woo_Order_Limits::store_currency() ), ENT_QUOTES, 'UTF-8' );

		return array(
			ARNSMESU_Woo_Order_Limits::META_MIN_QTY    => array(
				'label'  => __( 'Minimum quantity', 'arn-smart-site-utilities-for-elementor' ),
				'amount' => false,
			),
			ARNSMESU_Woo_Order_Limits::META_MAX_QTY    => array(
				'label'  => __( 'Maximum quantity', 'arn-smart-site-utilities-for-elementor' ),
				'amount' => false,
			),
			ARNSMESU_Woo_Order_Limits::META_MIN_AMOUNT => array(
				/* translators: %s: Store currency symbol. */
				'label'  => sprintf( __( 'Minimum amount (%s)', 'arn-smart-site-utilities-for-elementor' ), $symbol ),
				'amount' => true,
			),
			ARNSMESU_Woo_Order_Limits::META_MAX_AMOUNT => array(
				/* translators: %s: Store currency symbol. */
				'label'  => sprintf( __( 'Maximum amount (%s)', 'arn-smart-site-utilities-for-elementor' ), $symbol ),
				'amount' => true,
			),
		);
	}

	/** What the category limits count, under the fields. */
	private static function category_help() {
		return __( 'Order limits: the quantity and the amount of this category\'s products in the cart, the products of its sub-categories included. Amounts count as the cart shows them, after coupon discounts and without shipping. Empty for no limit. They apply while Order Limits is on (ARN Utilities → WooCommerce).', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * One input of the category screens.
	 *
	 * @param string $meta_key Meta key, also the field name and ID.
	 * @param array  $field    Label and kind (category_fields()).
	 * @param string $value    Saved value, empty for none.
	 */
	private static function category_input( $meta_key, $field, $value ) {
		if ( $field['amount'] ) {
			printf(
				'<input type="text" inputmode="decimal" class="small-text" id="%1$s" name="%1$s" value="%2$s" placeholder="%3$s">',
				esc_attr( $meta_key ),
				esc_attr( '' === $value ? '' : wc_format_localized_decimal( $value ) ),
				esc_attr__( 'No limit', 'arn-smart-site-utilities-for-elementor' )
			);
			return;
		}

		printf(
			'<input type="number" min="0" max="%1$d" step="1" class="small-text" id="%2$s" name="%2$s" value="%3$s" placeholder="%4$s">',
			(int) ARNSMESU_Woo_Order_Limits::MAX_QUANTITY,
			esc_attr( $meta_key ),
			esc_attr( $value ),
			esc_attr__( 'No limit', 'arn-smart-site-utilities-for-elementor' )
		);
	}

	/** Fields on the "Add new category" form. */
	public static function add_category_fields() {
		wp_nonce_field( self::NONCE, self::NONCE_FIELD, false );

		foreach ( self::category_fields() as $meta_key => $field ) {
			?>
			<div class="form-field term-arnsmesu-order-limits-wrap">
				<label for="<?php echo esc_attr( $meta_key ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
				<?php self::category_input( $meta_key, $field, '' ); ?>
			</div>
			<?php
		}

		echo '<p class="description">' . esc_html( self::category_help() ) . '</p>';
	}

	/**
	 * Fields on the "Edit category" screen.
	 *
	 * @param WP_Term $term Category being edited.
	 */
	public static function edit_category_fields( $term ) {
		$fields = self::category_fields();
		$last   = array_key_last( $fields );

		foreach ( $fields as $meta_key => $field ) {
			$saved = get_term_meta( $term->term_id, $meta_key, true );
			$value = $field['amount'] ? ARNSMESU_Woo_Order_Limits::clean_amount( $saved ) : (string) ARNSMESU_Woo_Order_Limits::clean_quantity( $saved );
			?>
			<tr class="form-field term-arnsmesu-order-limits-wrap">
				<th scope="row"><label for="<?php echo esc_attr( $meta_key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
				<td>
					<?php
					self::category_input( $meta_key, $field, '0' === $value ? '' : $value );

					if ( $meta_key === $last ) {
						wp_nonce_field( self::NONCE, self::NONCE_FIELD, false );
						echo '<p class="description">' . esc_html( self::category_help() ) . '</p>';
					}
					?>
				</td>
			</tr>
			<?php
		}
	}

	/**
	 * Saves a category's limits (created_product_cat / edited_product_cat). A
	 * maximum below the minimum is raised to it.
	 *
	 * @param int $term_id Category ID.
	 */
	public static function save_category( $term_id ) {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		$values = array();
		foreach ( self::category_fields() as $meta_key => $field ) {
			$raw                 = isset( $_POST[ $meta_key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $meta_key ] ) ) : '';
			$values[ $meta_key ] = $field['amount'] ? ARNSMESU_Woo_Order_Limits::clean_amount( $raw ) : ARNSMESU_Woo_Order_Limits::clean_quantity( $raw );
		}

		$min_qty = ARNSMESU_Woo_Order_Limits::META_MIN_QTY;
		$max_qty = ARNSMESU_Woo_Order_Limits::META_MAX_QTY;
		if ( $values[ $max_qty ] && $values[ $max_qty ] < $values[ $min_qty ] ) {
			$values[ $max_qty ] = $values[ $min_qty ];
		}

		$min_amount = ARNSMESU_Woo_Order_Limits::META_MIN_AMOUNT;
		$max_amount = ARNSMESU_Woo_Order_Limits::META_MAX_AMOUNT;
		if ( '' !== $values[ $min_amount ] && '' !== $values[ $max_amount ] && (float) $values[ $max_amount ] < (float) $values[ $min_amount ] ) {
			$values[ $max_amount ] = $values[ $min_amount ];
		}

		foreach ( $values as $meta_key => $value ) {
			if ( $value ) {
				update_term_meta( $term_id, $meta_key, $value );
			} else {
				delete_term_meta( $term_id, $meta_key );
			}
		}
	}
}
