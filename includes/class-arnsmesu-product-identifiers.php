<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Eight independent product data fields (MPN, Barcode/GTIN, GTIP/Customs Tariff,
 * Manufacturer, Supplier, Cost, Shipping Cost, Other Costs). Every field is
 * configured on its own: whether it exists at all, whether it appears on
 * variations, in the admin list, in Quick Edit, on the frontend, and in
 * structured data, plus its label and required/optional state.
 *
 * GTIN reuses WooCommerce's own native "Global Unique ID" field when the installed
 * WooCommerce version has one (8.0+), instead of creating a second, competing field.
 *
 * Cost does the same with WooCommerce's own "Cost of goods" field while WooCommerce's
 * Cost of Goods Sold feature is on (WooCommerce → Settings → Advanced → Features;
 * WC_Product::get_cogs_value()): WooCommerce shows and saves the field, also on
 * variations, and puts the cost on each order line itself. A Cost saved
 * before stays where it is and is used while WooCommerce's field of that product is
 * empty, so no cost is lost or overwritten; it goes only when the cost is cleared in
 * WooCommerce's field. Shipping Cost and Other Costs stay fields of this plugin.
 *
 * Structured data output is skipped automatically when a dedicated SEO plugin
 * (Yoast, RankMath, SEOPress, AIOSEO, The SEO Framework) is active, to avoid two
 * conflicting Product schema blocks on the same page — matching how the Sitemap
 * module already defers to those plugins.
 *
 * Cost, Shipping Cost and Other Costs are never eligible for frontend display or
 * structured data — they are financial data for the store owner only, not public
 * product attributes, so those options are not offered for them at all (not just
 * off by default). When Cost is enabled, the product editor shows a live,
 * unsaved margin preview (selling price with an estimated tax removed, minus every
 * enabled cost field) that updates as you type; the admin list column shows the
 * same calculation computed server-side with WooCommerce's own
 * wc_get_price_excluding_tax() for the exact, authoritative figure — recalculated
 * on every page load, never stored.
 */
final class ARNSMESU_Product_Identifiers {

	/** @var array<int,WC_Product[]> Variations of the variable products of the admin list, by product ID, for this request. */
	private static $variations = array();

	public static function field_keys() {
		return array( 'mpn', 'gtin', 'gtip', 'manufacturer', 'supplier', 'cost', 'shipping_cost', 'other_costs' );
	}

	/** Static configuration for each field — not user-editable, just how the field behaves. */
	public static function field_definitions() {
		$native_gtin = method_exists( 'WC_Product', 'get_global_unique_id' );
		return array(
			'mpn'          => array(
				'default_label'     => __( 'MPN', 'arn-smart-site-utilities-for-elementor' ),
				'storage_key'       => '_arnsmesu_mpn',
				'schema_property'   => 'mpn',
				'uses_native'       => false,
				'input_type'        => 'text',
				'supports_frontend' => true,
			),
			'gtin'         => array(
				'default_label'     => __( 'Barcode / GTIN', 'arn-smart-site-utilities-for-elementor' ),
				'storage_key'       => '_arnsmesu_gtin',
				'schema_property'   => 'gtin',
				'uses_native'       => $native_gtin,
				'input_type'        => 'text',
				'supports_frontend' => true,
			),
			'gtip'         => array(
				'default_label'     => __( 'GTIP / Customs Tariff Number', 'arn-smart-site-utilities-for-elementor' ),
				'storage_key'       => '_arnsmesu_gtip',
				'schema_property'   => null, // Not a retail identifier — no Schema.org Product property exists for a customs code.
				'uses_native'       => false,
				'input_type'        => 'text',
				'supports_frontend' => true,
			),
			'manufacturer' => array(
				'default_label'     => __( 'Manufacturer', 'arn-smart-site-utilities-for-elementor' ),
				'storage_key'       => '_arnsmesu_manufacturer',
				'schema_property'   => 'manufacturer',
				'uses_native'       => false,
				'input_type'        => 'text',
				'supports_frontend' => true,
			),
			'supplier'     => array(
				'default_label'     => __( 'Supplier', 'arn-smart-site-utilities-for-elementor' ),
				'storage_key'       => '_arnsmesu_supplier',
				'schema_property'   => null, // Internal/procurement detail — not part of Schema.org's Product vocabulary.
				'uses_native'       => false,
				'input_type'        => 'text',
				'supports_frontend' => true,
			),
			'cost'         => array(
				'default_label'     => __( 'Cost', 'arn-smart-site-utilities-for-elementor' ),
				'storage_key'       => '_arnsmesu_cost',
				'schema_property'   => null, // Financial data — never appropriate for public Product schema.
				'uses_native'       => self::wc_cogs_enabled(),
				'input_type'        => 'price',
				'supports_frontend' => false, // Never shown publicly, by design — not just off by default.
			),
			'shipping_cost' => array(
				'default_label'     => __( 'Shipping Cost', 'arn-smart-site-utilities-for-elementor' ),
				'storage_key'       => '_arnsmesu_shipping_cost',
				'schema_property'   => null, // Financial data — never appropriate for public Product schema.
				'uses_native'       => false,
				'input_type'        => 'price',
				'supports_frontend' => false, // Never shown publicly, by design — not just off by default.
			),
			'other_costs'   => array(
				'default_label'     => __( 'Other Costs', 'arn-smart-site-utilities-for-elementor' ),
				'storage_key'       => '_arnsmesu_other_costs',
				'schema_property'   => null, // Financial data — never appropriate for public Product schema.
				'uses_native'       => false,
				'input_type'        => 'price',
				'supports_frontend' => false, // Never shown publicly, by design — not just off by default.
			),
		);
	}

	/** Whether WooCommerce's own Cost of Goods Sold feature is on (WooCommerce 9.5+, Settings → Advanced → Features). */
	public static function wc_cogs_enabled() {
		return method_exists( 'WC_Product', 'get_cogs_value' )
			&& class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' )
			&& \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' );
	}

	public static function default_settings() {
		$defaults = array();
		foreach ( self::field_definitions() as $key => $def ) {
			$defaults[ $key ] = array(
				'enabled'    => 0,
				'label'      => $def['default_label'],
				'variation'  => 0,
				'column'     => 0,
				'quick_edit' => 0,
				'frontend'   => 0,
				'schema'     => 0,
				'required'   => 0,
			);
		}
		return $defaults;
	}

	public static function sanitize_settings( $raw ) {
		$raw = (array) $raw;
		$output = array();
		foreach ( self::field_definitions() as $key => $def ) {
			$row = isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array();
			// options.php has already unslashed the form.
			$label = isset( $row['label'] ) && is_string( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
			$output[ $key ] = array(
				'enabled'    => empty( $row['enabled'] ) ? 0 : 1,
				'label'      => ( '' !== trim( $label ) ) ? $label : $def['default_label'],
				'variation'  => empty( $row['variation'] ) ? 0 : 1,
				'column'     => empty( $row['column'] ) ? 0 : 1,
				'quick_edit' => empty( $row['quick_edit'] ) ? 0 : 1,
				'frontend'   => ( ! empty( $def['supports_frontend'] ) && ! empty( $row['frontend'] ) ) ? 1 : 0,
				'schema'     => ( $def['schema_property'] && ! empty( $row['schema'] ) ) ? 1 : 0,
				'required'   => empty( $row['required'] ) ? 0 : 1,
			);
		}
		return $output;
	}

	/** Enabled field settings, keyed by field slug, merged with static definitions. */
	private static function active_fields() {
		$settings = ARNSMESU_Admin::get_settings();
		$stored = isset( $settings['product_identifiers'] ) ? (array) $settings['product_identifiers'] : self::default_settings();
		$fields = array();
		foreach ( self::field_definitions() as $key => $def ) {
			$row = isset( $stored[ $key ] ) ? $stored[ $key ] : array();
			if ( empty( $row['enabled'] ) ) { continue; }
			$fields[ $key ] = array_merge( $def, $row );
		}
		return $fields;
	}

	public static function init() {
		add_action( 'woocommerce_product_options_sku', array( __CLASS__, 'render_main_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_main_fields' ) );

		add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'render_variation_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation_fields' ), 10, 2 );

		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'add_admin_columns' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'render_admin_column' ), 10, 2 );
		add_filter( 'manage_edit-product_sortable_columns', array( __CLASS__, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'handle_column_sorting' ) );

		add_action( 'woocommerce_product_quick_edit_end', array( __CLASS__, 'render_quick_edit_fields' ) );
		add_action( 'woocommerce_product_quick_edit_save', array( __CLASS__, 'save_quick_edit_fields' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_quick_edit_script' ) );

		add_action( 'woocommerce_product_meta_start', array( __CLASS__, 'render_frontend_product' ) );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'render_frontend_variation' ), 10, 3 );

		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'add_structured_data' ), 10, 2 );

		add_action( 'admin_notices', array( __CLASS__, 'required_field_notice' ) );

		$active = self::active_fields();
		if ( isset( $active['cost'] ) ) {
			// Only called while WooCommerce's Cost of Goods Sold feature is on.
			add_filter( 'woocommerce_load_product_cogs_value', array( __CLASS__, 'earlier_cost' ), 10, 2 );
			add_action( 'woocommerce_before_product_object_save', array( __CLASS__, 'clear_earlier_cost' ) );
		}
	}

	/**
	 * woocommerce_load_product_cogs_value: while a product's WooCommerce cost is
	 * empty, the Cost of this plugin saved before WooCommerce's field was used.
	 *
	 * @param float|null $value   WooCommerce's saved cost.
	 * @param WC_Product $product Product or variation.
	 * @return float|null
	 */
	public static function earlier_cost( $value, $product ) {
		if ( null !== $value || ! $product instanceof WC_Product || ! $product->get_id() ) {
			return $value;
		}
		$earlier = get_post_meta( $product->get_id(), self::field_definitions()['cost']['storage_key'], true );
		return is_numeric( $earlier ) ? (float) $earlier : $value;
	}

	/**
	 * woocommerce_before_product_object_save: the cost was cleared in
	 * WooCommerce's field, so the earlier Cost of this plugin goes too (it would come
	 * back as the cost otherwise).
	 *
	 * @param WC_Product $product Product or variation being saved.
	 */
	public static function clear_earlier_cost( $product ) {
		if ( ! self::wc_cogs_enabled() || ! array_key_exists( 'cogs_value', $product->get_changes() ) || null !== $product->get_cogs_value() ) {
			return;
		}
		$product->delete_meta_data( self::field_definitions()['cost']['storage_key'] );
	}

	/** Current value for a field on a product, using the native getter when applicable. */
	private static function get_value( $product, $key, $def ) {
		if ( $def['uses_native'] && 'gtin' === $key && method_exists( $product, 'get_global_unique_id' ) ) {
			return $product->get_global_unique_id();
		}
		if ( $def['uses_native'] && 'cost' === $key ) {
			$cost = $product->get_cogs_value();
			return null === $cost ? '' : wc_format_decimal( $cost );
		}
		return $product->get_meta( $def['storage_key'], true );
	}

	private static function set_value( $product, $key, $def, $value ) {
		if ( $def['uses_native'] && 'gtin' === $key && method_exists( $product, 'set_global_unique_id' ) ) {
			$product->set_global_unique_id( $value );
			return;
		}
		if ( $def['uses_native'] && 'cost' === $key ) {
			$product->set_cogs_value( '' === $value ? null : (float) $value );
			return;
		}
		if ( '' === $value ) {
			$product->delete_meta_data( $def['storage_key'] );
		} else {
			$product->update_meta_data( $def['storage_key'], $value );
		}
	}

	/* ---------------- Main product field (General tab, after SKU) ---------------- */

	public static function render_main_fields() {
		$product_id = get_the_ID();
		$product = $product_id ? wc_get_product( $product_id ) : false;
		$active = self::active_fields();
		$cost_field_ids = array();
		foreach ( $active as $key => $field ) {
			// WooCommerce already renders its own native GTIN input on the Inventory tab — don't duplicate it here.
			if ( $field['uses_native'] && 'gtin' === $key ) { continue; }
			// Same for WooCommerce's own "Cost of goods" input on the General tab; the margin preview reads that one.
			if ( $field['uses_native'] && 'cost' === $key ) {
				$cost_field_ids[] = '_cogs_value';
				continue;
			}
			$value = $product ? self::get_value( $product, $key, $field ) : '';
			$args = array(
				'id'          => 'arnsmesu_' . $key,
				'value'       => $value,
				/* translators: %s: field label. */
				'label'       => $field['label'] . ( $field['required'] ? ' *' : '' ),
				'desc_tip'    => true,
				'description' => $field['required'] ? __( 'Required.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Optional.', 'arn-smart-site-utilities-for-elementor' ),
			);
			if ( 'price' === $field['input_type'] ) {
				$args['data_type'] = 'price'; // Renders with WooCommerce's own decimal/thousand-separator formatting, like Regular Price.
			}
			woocommerce_wp_text_input( $args );
			if ( in_array( $key, array( 'cost', 'shipping_cost', 'other_costs' ), true ) ) {
				$cost_field_ids[] = 'arnsmesu_' . $key;
			}
		}
		if ( isset( $active['cost'] ) ) {
			self::render_margin_preview( $product, $cost_field_ids );
		}
	}

	/** Live, unsaved profit-margin preview: selling price with an estimated tax removed, minus every enabled internal cost field. */
	private static function render_margin_preview( $product, $cost_field_ids ) {
		$tax_rate = 0.0;
		$prices_include_tax = function_exists( 'wc_prices_include_tax' ) && wc_prices_include_tax();
		if ( $product && function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() && class_exists( 'WC_Tax' ) ) {
			$rates = WC_Tax::get_base_tax_rates( $product->get_tax_class() );
			foreach ( (array) $rates as $rate ) {
				if ( isset( $rate['rate'] ) ) { $tax_rate += (float) $rate['rate']; }
			}
		}
		?>
		<p class="form-field arnsmesu-margin-preview-field">
			<label><?php esc_html_e( 'Estimated margin (live)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<strong id="arnsmesu-margin-preview">&mdash;</strong>
			<span class="description"><?php esc_html_e( 'Updates as you type. Selling price with an estimated tax removed, minus every internal cost field enabled above. Save the product for the exact figure — this is a live estimate only.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
		</p>
		<?php
		// Printed in the admin footer, after the fields it reads.
		wp_enqueue_script( 'arnsmesu-product-margin-preview', ARNSMESU_URL . 'assets/js/product-margin-preview.js', array(), ARNSMESU_VERSION, true );
		wp_add_inline_script(
			'arnsmesu-product-margin-preview',
			'window.arnsmesuMarginPreview = ' . wp_json_encode(
				array(
					'costIds'          => array_values( $cost_field_ids ),
					'taxRate'          => $tax_rate,
					'pricesIncludeTax' => $prices_include_tax,
				)
			) . ';',
			'before'
		);
	}

	public static function save_main_fields( $product ) {
		foreach ( self::active_fields() as $key => $field ) {
			if ( $field['uses_native'] && in_array( $key, array( 'gtin', 'cost' ), true ) ) { continue; } // WooCommerce's own field already saved this.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Runs inside woocommerce_admin_process_product_object, which WooCommerce only fires after its own product-save nonce and capability check have already passed.
			$posted = isset( $_POST[ 'arnsmesu_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'arnsmesu_' . $key ] ) ) : '';
			$raw = self::sanitize_field_value( $posted, $field );
			self::set_value( $product, $key, $field, $raw );
		}
	}

	/* ---------------- Variation field ---------------- */

	public static function render_variation_fields( $loop, $variation_data, $variation ) {
		foreach ( self::active_fields() as $key => $field ) {
			if ( empty( $field['variation'] ) ) { continue; }
			if ( $field['uses_native'] && 'cost' === $key ) { continue; } // WooCommerce renders its own cost input on each variation.
			$storage_key = $field['uses_native'] ? '_global_unique_id' : $field['storage_key'];
			$value = isset( $variation_data[ $storage_key ][0] ) ? $variation_data[ $storage_key ][0] : '';
			$args = array(
				'id'            => "arnsmesu_{$key}_{$loop}",
				'name'          => "arnsmesu_variation_{$key}[{$loop}]",
				'value'         => $value,
				'label'         => $field['label'],
				'wrapper_class' => 'form-row form-row-full',
			);
			if ( 'price' === $field['input_type'] ) {
				$args['data_type'] = 'price';
			}
			woocommerce_wp_text_input( $args );
		}
	}

	public static function save_variation_fields( $variation_id, $i ) {
		foreach ( self::active_fields() as $key => $field ) {
			if ( empty( $field['variation'] ) ) { continue; }
			if ( $field['uses_native'] && 'cost' === $key ) { continue; } // WooCommerce's own variation field already saved this.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Runs inside woocommerce_save_product_variation, which WooCommerce only fires after its own product-save nonce and capability check have already passed.
			if ( ! isset( $_POST[ "arnsmesu_variation_{$key}" ][ $i ] ) ) { continue; }
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Same WooCommerce-verified save flow as above.
			$posted = sanitize_text_field( wp_unslash( $_POST[ "arnsmesu_variation_{$key}" ][ $i ] ) );
			$raw = self::sanitize_field_value( $posted, $field );
			$variation = wc_get_product( $variation_id );
			if ( ! $variation ) { continue; }
			self::set_value( $variation, $key, $field, $raw );
			$variation->save();
		}
	}

	/** Text fields get the standard sanitizer; price-type fields use WooCommerce's own decimal parser. */
	private static function sanitize_field_value( $posted, $field ) {
		if ( 'price' === $field['input_type'] ) {
			$posted = trim( (string) $posted );
			return ( '' === $posted ) ? '' : wc_format_decimal( $posted, 2 );
		}
		return sanitize_text_field( $posted );
	}

	/* ---------------- Admin product list column ---------------- */

	public static function add_admin_columns( $columns ) {
		$new_columns = array();
		foreach ( $columns as $col_key => $col_label ) {
			$new_columns[ $col_key ] = $col_label;
			if ( 'sku' === $col_key ) {
				foreach ( self::active_fields() as $key => $field ) {
					if ( ! empty( $field['column'] ) ) {
						$new_columns[ 'arnsmesu_' . $key ] = esc_html( $field['label'] );
					}
				}
			}
		}
		return $new_columns;
	}

	public static function render_admin_column( $column, $post_id ) {
		if ( 0 !== strpos( $column, 'arnsmesu_' ) ) { return; }
		$key = substr( $column, strlen( 'arnsmesu_' ) );
		$fields = self::active_fields();
		if ( ! isset( $fields[ $key ] ) ) { return; }
		$product = wc_get_product( $post_id );
		if ( ! $product ) { return; }
		$field = $fields[ $key ];

		if ( 'cost' === $key ) {
			echo self::render_cost_column( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_cost_column() escapes its own output.
			return;
		}

		if ( 'price' === $field['input_type'] ) {
			$value = self::get_value( $product, $key, $field );
			echo ( '' !== $value ) ? wc_price( (float) $value ) : '<span class="na">&mdash;</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wc_price() escapes its own output.
			return;
		}

		$values = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( self::variations( $product ) as $variation ) {
				$value = self::get_value( $variation, $key, $field );
				if ( '' !== $value && ! in_array( $value, $values, true ) ) { $values[] = $value; }
			}
			if ( ! $values ) {
				$value = self::get_value( $product, $key, $field );
				if ( '' !== $value ) { $values[] = $value; }
			}
		} else {
			$value = self::get_value( $product, $key, $field );
			if ( '' !== $value ) { $values[] = $value; }
		}

		echo $values ? esc_html( implode( ', ', $values ) ) : '<span class="na">&mdash;</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_html() applied above; the em-dash fallback is a static string.
	}

	/**
	 * The variations of a variable product of the list, loaded once per request with their posts and
	 * meta read together (_prime_post_caches()); every column of the row uses the same objects.
	 *
	 * @param WC_Product $product Variable product.
	 * @return WC_Product[]
	 */
	private static function variations( $product ) {
		$id = $product->get_id();
		if ( ! isset( self::$variations[ $id ] ) ) {
			$ids = array_map( 'absint', $product->get_children() );
			if ( $ids ) {
				_prime_post_caches( $ids, false, true );
			}
			self::$variations[ $id ] = array();
			foreach ( $ids as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( $variation ) { self::$variations[ $id ][] = $variation; }
			}
		}
		return self::$variations[ $id ];
	}

	/** Cost column: shows the cost itself, plus a live net-profit margin — selling price with tax removed, minus cost, minus shipping cost (if tracked). Never stored, always computed fresh. */
	private static function render_cost_column( $product ) {
		$def = self::field_definitions()['cost'];
		$cost = self::get_value( $product, 'cost', $def );
		if ( $product->is_type( 'variable' ) ) {
			$costs = array();
			foreach ( self::variations( $product ) as $variation ) {
				$v_cost = self::get_value( $variation, 'cost', $def );
				if ( '' !== $v_cost ) { $costs[] = (float) $v_cost; }
			}
			if ( ! $costs ) { return '<span class="na">&mdash;</span>'; }
			$min = min( $costs );
			$max = max( $costs );
			return ( $min === $max ) ? wc_price( $min ) : wc_price( $min ) . '&ndash;' . wc_price( $max );
		}
		if ( '' === $cost ) { return '<span class="na">&mdash;</span>'; }

		$out = wc_price( (float) $cost );
		if ( ! function_exists( 'wc_get_price_excluding_tax' ) ) { return $out; }

		$active = self::active_fields();
		$extra_cost = 0.0;
		foreach ( array( 'shipping_cost', 'other_costs' ) as $extra_key ) {
			if ( ! isset( $active[ $extra_key ] ) ) { continue; }
			$extra_def = self::field_definitions()[ $extra_key ];
			$raw_extra = self::get_value( $product, $extra_key, $extra_def );
			$extra_cost += ( '' === $raw_extra ) ? 0.0 : (float) $raw_extra;
		}

		$price_excl_tax = (float) wc_get_price_excluding_tax( $product );
		if ( $price_excl_tax <= 0 ) { return $out; }

		$net_profit = $price_excl_tax - (float) $cost - $extra_cost;
		$margin = round( ( $net_profit / $price_excl_tax ) * 100, 1 );
		/* translators: %s: profit margin percentage after tax and (if tracked) shipping/other costs are removed. */
		$label = $extra_cost > 0
			? __( 'net margin after tax, shipping & other costs', 'arn-smart-site-utilities-for-elementor' )
			: __( 'margin after tax', 'arn-smart-site-utilities-for-elementor' );
		$out .= ' <span class="description">(' . esc_html( $margin ) . '% ' . esc_html( $label ) . ')</span>';
		return $out;
	}

	public static function sortable_columns( $columns ) {
		foreach ( self::active_fields() as $key => $field ) {
			if ( ! empty( $field['column'] ) && ! $field['uses_native'] ) {
				$columns[ 'arnsmesu_' . $key ] = 'arnsmesu_' . $key;
			}
		}
		return $columns;
	}

	public static function handle_column_sorting( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) { return; }
		$orderby = $query->get( 'orderby' );
		if ( 0 !== strpos( (string) $orderby, 'arnsmesu_' ) ) { return; }
		$key = substr( $orderby, strlen( 'arnsmesu_' ) );
		$fields = self::field_definitions();
		if ( ! isset( $fields[ $key ] ) ) { return; }
		$query->set( 'meta_key', $fields[ $key ]['storage_key'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin-only sortable column for a small custom field set; not a bulk-facing query.
		$query->set( 'orderby', ( 'price' === $fields[ $key ]['input_type'] ) ? 'meta_value_num' : 'meta_value' );
	}

	/* ---------------- Quick Edit ---------------- */

	/** Stash current values for every product on this list-table page as data attributes on the row so Quick Edit can prefill them client-side. */
	public static function render_quick_edit_fields() {
		foreach ( self::active_fields() as $key => $field ) {
			if ( empty( $field['quick_edit'] ) ) { continue; }
			?>
			<div class="inline-edit-group">
				<label class="alignleft">
					<span class="title"><?php echo esc_html( $field['label'] ); ?></span>
					<span class="input-text-wrap">
						<input type="text" name="arnsmesu_<?php echo esc_attr( $key ); ?>" class="text arnsmesu-qe-<?php echo esc_attr( $key ); ?>" value="">
					</span>
				</label>
			</div>
			<?php
		}
	}

	public static function save_quick_edit_fields( $product ) {
		foreach ( self::active_fields() as $key => $field ) {
			if ( empty( $field['quick_edit'] ) ) { continue; }
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Runs inside woocommerce_product_quick_edit_save, dispatched only after WordPress core's own inline-edit nonce (inlineeditnonce) has already been verified.
			if ( ! isset( $_REQUEST[ 'arnsmesu_' . $key ] ) ) { continue; }
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Same core-verified Quick Edit save flow as above.
			$posted = sanitize_text_field( wp_unslash( $_REQUEST[ 'arnsmesu_' . $key ] ) );
			$raw = self::sanitize_field_value( $posted, $field );
			self::set_value( $product, $key, $field, $raw );
			$product->save();
		}
	}

	/**
	 * admin_enqueue_scripts on the Products list: the script that fills the Quick Edit
	 * fields, with the values of the listed products (the list query has run by then).
	 *
	 * @param string $hook_suffix Admin page.
	 */
	public static function enqueue_quick_edit_script( $hook_suffix ) {
		global $typenow, $wp_query;
		if ( 'edit.php' !== $hook_suffix || 'product' !== $typenow ) { return; }
		$fields = array();
		foreach ( self::active_fields() as $key => $field ) {
			if ( ! empty( $field['quick_edit'] ) ) { $fields[ $key ] = $field; }
		}
		if ( ! $fields || empty( $wp_query->posts ) ) { return; }

		$data = array();
		foreach ( $wp_query->posts as $post ) {
			$product = wc_get_product( $post->ID );
			if ( ! $product ) { continue; }
			$row = array();
			foreach ( $fields as $key => $field ) {
				$row[ $key ] = self::get_value( $product, $key, $field );
			}
			$data[ $post->ID ] = $row;
		}
		if ( ! $data ) { return; }
		wp_enqueue_script( 'arnsmesu-product-quick-edit', ARNSMESU_URL . 'assets/js/product-quick-edit.js', array( 'inline-edit-post' ), ARNSMESU_VERSION, true );
		wp_add_inline_script( 'arnsmesu-product-quick-edit', 'window.arnsmesuQuickEdit = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/* ---------------- Frontend display ---------------- */

	/** The product's own values, every product type; a variation's own values come with the variation (render_frontend_variation()). */
	public static function render_frontend_product() {
		global $product;
		if ( ! $product instanceof WC_Product ) { return; }
		foreach ( self::active_fields() as $key => $field ) {
			if ( empty( $field['frontend'] ) ) { continue; }
			$value = self::get_value( $product, $key, $field );
			if ( '' === $value ) { continue; }
			printf(
				'<span class="arnsmesu-identifier arnsmesu-identifier--%1$s"><strong>%2$s:</strong> %3$s</span> ',
				esc_attr( $key ),
				esc_html( $field['label'] ),
				esc_html( $value )
			);
		}
	}

	public static function render_frontend_variation( $args, $product, $variation ) {
		foreach ( self::active_fields() as $key => $field ) {
			if ( empty( $field['frontend'] ) || empty( $field['variation'] ) ) { continue; }
			$value = self::get_value( $variation, $key, $field );
			if ( '' === $value ) { continue; }
			$args['variation_description'] .= sprintf(
				'<span class="arnsmesu-identifier arnsmesu-identifier--%1$s"><strong>%2$s:</strong> %3$s</span> ',
				esc_attr( $key ),
				esc_html( $field['label'] ),
				esc_html( $value )
			);
		}
		return $args;
	}

	/* ---------------- Structured data ---------------- */

	public static function add_structured_data( $markup, $product ) {
		if ( class_exists( 'ARNSMESU_Sitemap' ) && ARNSMESU_Sitemap::external_seo_active() ) {
			return $markup; // Avoid a second, conflicting Product schema block.
		}
		// WooCommerce describes one variation (its Offer, SKU and GTIN, in the product group) when the address chooses it.
		$variation = isset( $markup['inProductGroupWithID'] ) ? self::requested_variation( $product ) : null;
		foreach ( self::active_fields() as $key => $field ) {
			if ( empty( $field['schema'] ) || empty( $field['schema_property'] ) ) { continue; }
			$value = $variation ? self::get_value( $variation, $key, $field ) : '';
			// A GTIN or an MPN names one item, so the parent's is not the variation's; the manufacturer is the parent's too.
			if ( '' === $value && ( ! $variation || ! in_array( $key, array( 'gtin', 'mpn' ), true ) ) ) {
				$value = self::get_value( $product, $key, $field );
			}
			if ( '' !== $value ) {
				$markup[ $field['schema_property'] ] = $value;
			}
		}
		return $markup;
	}

	/**
	 * The variation the address chooses with every attribute, found as WooCommerce
	 * finds it for its own structured data.
	 *
	 * @param WC_Product $product Product of the page.
	 * @return WC_Product_Variation|null
	 */
	private static function requested_variation( $product ) {
		if ( ! $product instanceof WC_Product_Variable ) {
			return null;
		}
		$attributes = array();
		foreach ( array_keys( $product->get_variation_attributes() ) as $name ) {
			$key = wc_variation_attribute_name( $name );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The product address, read as WooCommerce reads it for the same markup.
			$attributes[ $key ] = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		}
		$variation = wc_get_product( WC_Data_Store::load( 'product' )->find_matching_product_variation( $product, $attributes ) );
		return $variation instanceof WC_Product_Variation ? $variation : null;
	}

	/* ---------------- Required-field notice (soft validation) ---------------- */

	public static function required_field_notice() {
		global $pagenow, $post;
		if ( 'post.php' !== $pagenow || empty( $post ) || 'product' !== $post->post_type ) { return; }
		$product = wc_get_product( $post->ID );
		if ( ! $product ) { return; }
		$missing = array();
		foreach ( self::active_fields() as $key => $field ) {
			if ( empty( $field['required'] ) ) { continue; }
			if ( '' === self::get_value( $product, $key, $field ) ) { $missing[] = $field['label']; }
		}
		if ( $missing ) {
			printf(
				'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: comma-separated list of field labels. */
						__( 'This product is missing required identifier field(s): %s.', 'arn-smart-site-utilities-for-elementor' ),
						implode( ', ', $missing )
					)
				)
			);
		}
	}
}
