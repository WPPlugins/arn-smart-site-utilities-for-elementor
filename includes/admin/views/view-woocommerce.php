<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
( function () use ( $s ) {
?>
				<section id="arnsmesu-panel-woocommerce-store-type" role="tabpanel" aria-labelledby="arnsmesu-section-tab-woocommerce-store-type" class="arnsmesu-panel" hidden>
					<h2><?php esc_html_e( 'WooCommerce Store Type', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Match the product editor to how this store actually operates, so it stops recording data you never use.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::toggle( 'store_type_enabled', __( 'Enable Store Type control', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>

					<?php
					self::radio_field(
						'store_type_mode',
						__( 'Store mode', 'arn-smart-site-utilities-for-elementor' ),
						$s,
						array(
							'mixed'    => __( 'Mixed Store — physical, virtual and downloadable products are left alone.', 'arn-smart-site-utilities-for-elementor' ),
							'physical' => __( 'Physical Store — Virtual and Downloadable are removed from the product editor; products are kept physical.', 'arn-smart-site-utilities-for-elementor' ),
							'virtual'  => __( 'Virtual Store — new products start as Virtual (no shipping required). Existing products are not changed automatically.', 'arn-smart-site-utilities-for-elementor' ),
							'digital'  => __( 'Digital Store — new products start as Virtual and Downloadable. Existing products are not changed automatically.', 'arn-smart-site-utilities-for-elementor' ),
						)
					);
					?>

					<div class="arnsmesu-field">
						<label><strong><?php esc_html_e( 'Allowed product types', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
						<p class="description"><?php esc_html_e( 'Independent of the store mode above — this only controls which types can be chosen for new products.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<div class="arnsmesu-check-grid">
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[store_type_allowed_product_types][]" value="simple" <?php checked( in_array( 'simple', (array) $s['store_type_allowed_product_types'], true ) ); ?>> <span><?php esc_html_e( 'Simple', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[store_type_allowed_product_types][]" value="variable" <?php checked( in_array( 'variable', (array) $s['store_type_allowed_product_types'], true ) ); ?>> <span><?php esc_html_e( 'Variable', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[store_type_allowed_product_types][]" value="grouped" <?php checked( in_array( 'grouped', (array) $s['store_type_allowed_product_types'], true ) ); ?>> <span><?php esc_html_e( 'Grouped', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[store_type_allowed_product_types][]" value="external" <?php checked( in_array( 'external', (array) $s['store_type_allowed_product_types'], true ) ); ?>> <span><?php esc_html_e( 'External/Affiliate', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
						</div>
					</div>

					<?php self::toggle( 'store_type_prevent_variation_meta_bloat', __( 'Stop saving variation price-cache and version meta', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<p class="description"><?php esc_html_e( 'Drops _min/_max_variation_price, _min/_max_variation_regular_price, _min/_max_variation_sale_price and _product_version on save. WooCommerce regenerates these automatically when it needs them — they are not required for the store to function.', 'arn-smart-site-utilities-for-elementor' ); ?></p>

					<div class="arnsmesu-notice"><p><?php esc_html_e( 'This module never bulk-deletes or bulk-rewrites existing product data by itself. Store mode only applies to products you create or re-save from now on, using WooCommerce\'s own CRUD methods.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
					<div class="arnsmesu-notice"><p><?php esc_html_e( 'Want to apply this mode to products you already have? The bulk scan-and-convert tool for existing products is available in Vendix Pro.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
				</section>

				<section id="arnsmesu-panel-woocommerce-product-identifiers" role="tabpanel" aria-labelledby="arnsmesu-section-tab-woocommerce-product-identifiers" class="arnsmesu-panel" hidden>
					<h2><?php esc_html_e( 'Product Identifiers & Cost', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Every field below is independent. Turn on only what this store actually uses — a supplier field with no manufacturer field, or the reverse, is perfectly fine.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php if ( class_exists( 'ARNSMESU_Sitemap' ) && ARNSMESU_Sitemap::external_seo_active() ) : ?>
						<div class="arnsmesu-notice"><p><?php esc_html_e( 'A dedicated SEO plugin (Yoast, RankMath, SEOPress, AIOSEO or The SEO Framework) was detected. To avoid two conflicting Product schema blocks on the same page, this plugin will not add its own structured data for these fields even if "Add to structured data" is checked below — the fields themselves still work normally everywhere else.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
					<?php endif; ?>
					<?php
					$pi_settings = (array) $s['product_identifiers'];
					foreach ( ARNSMESU_Product_Identifiers::field_definitions() as $field_key => $def ) {
						$row = isset( $pi_settings[ $field_key ] ) ? $pi_settings[ $field_key ] : array();
						$name = self::OPTION_KEY . '[product_identifiers][' . esc_attr( $field_key ) . ']';
						?>
						<fieldset class="arnsmesu-qm-row">
							<legend>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( ! empty( $row['enabled'] ) ); ?>> <strong><?php echo esc_html( $def['default_label'] ); ?></strong></label>
								<?php if ( $def['uses_native'] ) : ?><span class="description"><?php echo esc_html( 'cost' === $field_key ? __( '(uses WooCommerce\'s built-in Cost of goods field — no duplicate field is created)', 'arn-smart-site-utilities-for-elementor' ) : __( '(uses WooCommerce\'s built-in Global Unique ID field — no duplicate field is created)', 'arn-smart-site-utilities-for-elementor' ) ); ?></span><?php endif; ?>
								<?php if ( ! $def['supports_frontend'] ) : ?><span class="description"><?php esc_html_e( '(internal only — never shown publicly)', 'arn-smart-site-utilities-for-elementor' ); ?></span><?php endif; ?>
							</legend>
							<div class="arnsmesu-qm-grid">
								<div class="arnsmesu-field"><label><?php esc_html_e( 'Field label', 'arn-smart-site-utilities-for-elementor' ); ?></label><input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( isset( $row['label'] ) ? $row['label'] : $def['default_label'] ); ?>"></div>
								<div class="arnsmesu-field arnsmesu-toggle-field"><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[variation]" value="1" <?php checked( ! empty( $row['variation'] ) ); ?>> <span><?php esc_html_e( 'Show on variations', 'arn-smart-site-utilities-for-elementor' ); ?></span></label></div>
								<div class="arnsmesu-field arnsmesu-toggle-field"><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[column]" value="1" <?php checked( ! empty( $row['column'] ) ); ?>> <span><?php esc_html_e( 'Show as list column', 'arn-smart-site-utilities-for-elementor' ); ?></span></label></div>
								<div class="arnsmesu-field arnsmesu-toggle-field"><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[quick_edit]" value="1" <?php checked( ! empty( $row['quick_edit'] ) ); ?>> <span><?php esc_html_e( 'Show in Quick Edit', 'arn-smart-site-utilities-for-elementor' ); ?></span></label></div>
								<?php if ( $def['supports_frontend'] ) : ?>
									<div class="arnsmesu-field arnsmesu-toggle-field"><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[frontend]" value="1" <?php checked( ! empty( $row['frontend'] ) ); ?>> <span><?php esc_html_e( 'Show on the frontend', 'arn-smart-site-utilities-for-elementor' ); ?></span></label></div>
								<?php else : ?>
									<div class="arnsmesu-field"><span class="description"><?php esc_html_e( 'Never shown on the frontend — this is financial data for you, not a public product attribute.', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
								<?php endif; ?>
								<?php if ( $def['schema_property'] ) : ?>
									<div class="arnsmesu-field arnsmesu-toggle-field"><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[schema]" value="1" <?php checked( ! empty( $row['schema'] ) ); ?>> <span><?php esc_html_e( 'Add to structured data', 'arn-smart-site-utilities-for-elementor' ); ?></span></label></div>
								<?php else : ?>
									<div class="arnsmesu-field"><span class="description"><?php esc_html_e( 'No structured data — there is no Schema.org Product property for this field.', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
								<?php endif; ?>
								<div class="arnsmesu-field arnsmesu-toggle-field"><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[required]" value="1" <?php checked( ! empty( $row['required'] ) ); ?>> <span><?php esc_html_e( 'Required (shows a reminder if left empty)', 'arn-smart-site-utilities-for-elementor' ); ?></span></label></div>
							</div>
							<?php if ( 'cost' === $field_key ) : ?>
								<p class="description"><?php esc_html_e( 'Once enabled, the product editor shows a live margin estimate as you type. The admin list column shows the exact figure — computed from the selling price with tax removed, minus Cost, minus Shipping Cost and Other Costs (if those fields are also enabled below). Calculated live, never stored.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
							<?php endif; ?>
						</fieldset>
						<?php
					}
					?>
				</section>
<?php
ARNSMESU_Woo_Order_Limits::render_panel();
ARNSMESU_Woo_Discount_Rules::render_panel();
ARNSMESU_Woo_Zones::render_panel();
ARNSMESU_Woo_Order_Edit::render_panel();
ARNSMESU_Woo_Order_Tools::render_panel();
ARNSMESU_Woo_Product_Shipping::render_panel();
ARNSMESU_Shop_Interest::render_panel();
ARNSMESU_Woo_Questions::render_panel();
} )();
