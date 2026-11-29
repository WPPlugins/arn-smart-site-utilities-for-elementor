<?php
/**
 * Screens of Site Utilities drawn without a view file (VDX-F-019, as VDX-P-119 in Vendix):
 * the dashboard, the Settings screen with the uninstall preference and the Quick Menu link
 * row of the Smart Features screen. ARNSMESU_Admin uses this trait; render_page() and
 * view-smart-features.php call them.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ARNSMESU_Admin_Screens {

	private static function any_product_identifier_enabled( $settings ) {
		foreach ( (array) ( $settings['product_identifiers'] ?? array() ) as $row ) {
			if ( ! empty( $row['enabled'] ) ) { return true; }
		}
		return false;
	}

	/** Render the compact product overview approved for the 2.9 admin shell. */
	private static function render_dashboard( $s ) {
		$foundations = array(
			array( __( 'Company Information', 'arn-smart-site-utilities-for-elementor' ), '' !== trim( (string) $s['global_company_name'] ), self::view_url( 'company' ) ),
			array( __( 'Essential Widgets', 'arn-smart-site-utilities-for-elementor' ), true, admin_url( 'edit.php?post_type=page' ) ),
		);
		// The setup wizard (ARN Utilities → Setup) first: Setup until it was applied.
		if ( class_exists( 'ARNSMESU_Setup_Wizard', false ) ) {
			array_unshift( $foundations, ARNSMESU_Setup_Wizard::foundation_item() );
		}
		$modules = array(
			array( 'design', 'dashicons-art', __( 'Design System', 'arn-smart-site-utilities-for-elementor' ), __( 'Brand colors and fonts for ARN widgets and layouts.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['design_system_enabled'] ) ),
			array( 'icons', 'dashicons-star-filled', __( 'Icon Manager', 'arn-smart-site-utilities-for-elementor' ), __( 'Browse and manage icon libraries.', 'arn-smart-site-utilities-for-elementor' ), true ),
			array( 'smart_features', 'dashicons-testimonial', __( 'Disable Comments', 'arn-smart-site-utilities-for-elementor' ), __( 'Turn off new comments without deleting existing ones.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['comments_disable_enabled'] ), 'smart-features-comments' ),
			array( 'smart_features', 'dashicons-external', __( 'Quick Menu', 'arn-smart-site-utilities-for-elementor' ), __( 'No-code admin menu shortcuts to filtered lists.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['quick_menu_items'] ), 'smart-features-quick-menu' ),
			array( 'smart_features', 'dashicons-sticky', __( 'Admin Notes', 'arn-smart-site-utilities-for-elementor' ), __( 'Colorful notes between administrators on the Dashboard.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['admin_notes']['enabled'] ), 'smart-features-admin-notes' ),
			array( 'smart_features', 'dashicons-visibility', __( 'Draft Preview Links', 'arn-smart-site-utilities-for-elementor' ), __( 'Share unpublished content with an expiring link.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['preview_links']['enabled'] ), 'smart-features-preview-links' ),
			array( 'smart_features', 'dashicons-format-image', __( 'Site Banner', 'arn-smart-site-utilities-for-elementor' ), __( 'One image banner with a link, placed with a shortcode.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['site_banner']['enabled'] ), 'smart-features-site-banner' ),
			array( 'smart_features', 'dashicons-media-document', __( 'News Widgets', 'arn-smart-site-utilities-for-elementor' ), __( 'Widgets for news and magazine pages.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['newspaper']['enabled'] ), 'smart-features-news' ),
			array( 'woocommerce', 'dashicons-store', __( 'Store Type', 'arn-smart-site-utilities-for-elementor' ), __( 'Match WooCommerce fields to how the store operates.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['store_type_enabled'] ), 'woocommerce-store-type' ),
			array( 'woocommerce', 'dashicons-tag', __( 'Product Identifiers & Cost', 'arn-smart-site-utilities-for-elementor' ), __( 'MPN, GTIN, GTIP, Manufacturer, Supplier, and internal Cost, Shipping & Other Costs.', 'arn-smart-site-utilities-for-elementor' ), self::any_product_identifier_enabled( $s ), 'woocommerce-product-identifiers' ),
			// The store modules of 3.0.0 (VDX-F-057), each with its own tab on the WooCommerce screen.
			array( 'woocommerce', 'dashicons-cart', __( 'Order Limits', 'arn-smart-site-utilities-for-elementor' ), __( 'Quantity limits per product and category, amount limits per cart.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['woo_order_limits']['enabled'] ), 'woocommerce-order-limits' ),
			array( 'woocommerce', 'dashicons-money-alt', __( 'Quantity Discounts', 'arn-smart-site-utilities-for-elementor' ), __( 'Lower prices when customers buy more of a product.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['woo_discount_rules']['enabled'] ), 'woocommerce-discount-rules' ),
			array( 'woocommerce', 'dashicons-admin-site-alt3', __( 'Pricing Zones', 'arn-smart-site-utilities-for-elementor' ), __( 'Prices per group of countries, changed by a percentage.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['woo_currency']['zones']['enabled'] ), 'woocommerce-pricing-zones' ),
			array( 'woocommerce', 'dashicons-edit-page', __( 'Customer Order Changes', 'arn-smart-site-utilities-for-elementor' ), __( 'Customers change the delivery address or cancel an order before it ships.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['woo_order_edit']['_active'] ), 'woocommerce-order-edit' ),
			array( 'woocommerce', 'dashicons-media-text', __( 'Invoices & Tracking', 'arn-smart-site-utilities-for-elementor' ), __( 'Numbered invoices, a tracking number per order and checkout steps.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['woo_order_tools']['_active'] ), 'woocommerce-order-tools' ),
			array( 'woocommerce', 'dashicons-car', __( 'Shipping on the Product Page', 'arn-smart-site-utilities-for-elementor' ), __( 'Shipping methods and costs under "Add to cart".', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['woo_product_shipping']['_active'] ), 'woocommerce-product-shipping' ),
			array( 'woocommerce', 'dashicons-format-chat', __( 'Product Questions', 'arn-smart-site-utilities-for-elementor' ), __( 'Customers ask about a product; answered questions show on its page.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['woo_questions']['enabled'] ), 'woocommerce-questions' ),
			array( 'woocommerce', 'dashicons-chart-bar', __( 'Product Interest', 'arn-smart-site-utilities-for-elementor' ), __( 'Product views and adds to cart, counted without cookies.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['woo_analytics']['enabled'] ), 'woocommerce-product-interest' ),
			array( 'media', 'dashicons-superhero-alt', __( 'AI Media Intelligence', 'arn-smart-site-utilities-for-elementor' ), __( 'Optimize media metadata with AI.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['media_intelligence_enabled'] ) ),
			array( 'visibility', 'dashicons-chart-line', __( 'SEO & Visibility', 'arn-smart-site-utilities-for-elementor' ), __( 'Manage search and structured data.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['visibility_engine_enabled'] ) ),
			array( 'company', 'dashicons-building', __( 'Global Company Information', 'arn-smart-site-utilities-for-elementor' ), __( 'Reuse company details site-wide.', 'arn-smart-site-utilities-for-elementor' ), '' !== trim( (string) $s['global_company_name'] ) ),
		);
		if ( ARNSMESU_Search_Replace::user_allowed() ) {
			// After the other Smart Features (Design System, Icon Manager, four tools, Site Banner).
			array_splice( $modules, 7, 0, array( array( 'smart_features', 'dashicons-update', __( 'Search & Replace', 'arn-smart-site-utilities-for-elementor' ), __( 'Change an address or text across the database, with preview and undo.', 'arn-smart-site-utilities-for-elementor' ), true, 'smart-features-search-replace' ) ) );
		}
		// The Active Modules card counts the cards of the Modules list that are on: the list is its only source (12-03).
		$active = count( array_filter( array_column( $modules, 4 ) ) );
		// The widgets Elementor gets from this plugin in this request.
		$widget_count = ARNSMESU_Plugin::elementor_widget_count();
		if ( ! did_action( 'elementor/loaded' ) ) {
			$widget_note = __( 'Activate Elementor', 'arn-smart-site-utilities-for-elementor' );
		} elseif ( ARNSMESU_Pro_Handover::handles( 'widgets' ) ) {
			$widget_note = __( 'Drawn by ARN Smart Vendix', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$widget_note = __( 'Ready to use', 'arn-smart-site-utilities-for-elementor' );
		}
		// The Design System card shows whether the palette and typography reach the site (a fifth value: a status card).
		// While ARN Smart Vendix has taken the Design System over, the site gets them from Vendix, not from this plugin.
		$design_by_vendix = ARNSMESU_Pro_Handover::handles( 'design' );
		$design_system_on = ! empty( $s['design_system_enabled'] ) && ! $design_by_vendix;
		if ( $design_by_vendix ) {
			$design_system_status = __( 'Managed by Vendix', 'arn-smart-site-utilities-for-elementor' );
		} elseif ( $design_system_on ) {
			$design_system_status = __( 'Active', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$design_system_status = __( 'Inactive', 'arn-smart-site-utilities-for-elementor' );
		}
		?>
		<div class="arnsmesu-dashboard">
			<div class="arnsmesu-summary-grid">
				<?php foreach ( array(
					array( 'dashicons-grid-view', number_format_i18n( $widget_count ), __( 'Widgets', 'arn-smart-site-utilities-for-elementor' ), $widget_note ),
					array( 'dashicons-building', __( 'Company Data', 'arn-smart-site-utilities-for-elementor' ), __( 'Global content', 'arn-smart-site-utilities-for-elementor' ), __( 'Reusable information', 'arn-smart-site-utilities-for-elementor' ) ),
					array( 'dashicons-art', __( 'Design System', 'arn-smart-site-utilities-for-elementor' ), $design_system_status, __( 'Typography & colors', 'arn-smart-site-utilities-for-elementor' ), $design_system_on ),
					array( 'dashicons-admin-plugins', __( 'Active Modules', 'arn-smart-site-utilities-for-elementor' ), (string) $active, __( 'Enabled systems', 'arn-smart-site-utilities-for-elementor' ) ),
				) as $card ) : ?>
				<div class="arnsmesu-summary-card"><i class="dashicons <?php echo esc_attr( $card[0] ); ?>"></i><div><strong><?php echo esc_html( $card[1] ); ?></strong><b<?php if ( isset( $card[4] ) ) : ?> class="arnsmesu-summary-status<?php echo $card[4] ? ' is-active' : ''; ?>"<?php endif; ?>><?php echo esc_html( $card[2] ); ?></b><small><?php echo esc_html( $card[3] ); ?></small></div></div>
				<?php endforeach; ?>
			</div>
			<div class="arnsmesu-dashboard-grid">
				<section class="arnsmesu-dashboard-card"><h2><?php esc_html_e( 'Site Foundation', 'arn-smart-site-utilities-for-elementor' ); ?></h2><div class="arnsmesu-foundation-list"><?php foreach ( $foundations as $item ) : ?><a href="<?php echo esc_url( $item[2] ); ?>"><span><?php echo esc_html( $item[0] ); ?></span><i></i><em class="<?php echo $item[1] ? 'is-complete' : ''; ?>"><?php echo $item[1] ? esc_html__( 'Complete', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Setup', 'arn-smart-site-utilities-for-elementor' ); ?></em></a><?php endforeach; ?></div></section>
				<section class="arnsmesu-dashboard-card"><h2><?php esc_html_e( 'Quick Actions', 'arn-smart-site-utilities-for-elementor' ); ?></h2><div class="arnsmesu-quick-actions"><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><i class="dashicons dashicons-welcome-widgets-menus"></i><span><?php esc_html_e( 'Open Elementor Pages', 'arn-smart-site-utilities-for-elementor' ); ?></span></a><a href="<?php echo esc_url( self::view_url( 'company' ) ); ?>"><i class="dashicons dashicons-building"></i><span><?php esc_html_e( 'Manage Company Data', 'arn-smart-site-utilities-for-elementor' ); ?></span></a><a href="<?php echo esc_url( self::view_url( 'media' ) ); ?>"><i class="dashicons dashicons-format-image"></i><span><?php esc_html_e( 'Review Media', 'arn-smart-site-utilities-for-elementor' ); ?></span></a><a href="<?php echo esc_url( self::view_url( 'visibility' ) ); ?>"><i class="dashicons dashicons-chart-line"></i><span><?php esc_html_e( 'Configure SEO', 'arn-smart-site-utilities-for-elementor' ); ?></span></a></div></section>
			</div>
			<section class="arnsmesu-dashboard-card arnsmesu-modules-card"><h2><?php esc_html_e( 'Modules', 'arn-smart-site-utilities-for-elementor' ); ?></h2><div class="arnsmesu-module-grid"><?php foreach ( $modules as $module ) : ?><article><i class="dashicons <?php echo esc_attr( $module[1] ); ?>"></i><div><strong><?php echo esc_html( $module[2] ); ?></strong><p><?php echo esc_html( $module[3] ); ?></p><span class="<?php echo $module[4] ? 'is-active' : ''; ?>"><?php echo $module[4] ? esc_html__( 'Active', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Inactive', 'arn-smart-site-utilities-for-elementor' ); ?></span></div><a href="<?php echo esc_url( self::view_url( $module[0], isset( $module[5] ) ? $module[5] : '' ) ); ?>"><?php esc_html_e( 'Manage', 'arn-smart-site-utilities-for-elementor' ); ?> <b aria-hidden="true">›</b></a></article><?php endforeach; ?></div></section>
		</div>
		<?php
	}

	private static function render_system_settings( $s ) {
		unset( $s );
		?>
		<div class="arnsmesu-settings-view">
			<section id="arnsmesu-settings-panel-general" role="tabpanel" aria-labelledby="arnsmesu-section-tab-settings-general">
				<div class="arnsmesu-system-grid">
					<section class="arnsmesu-dashboard-card"><h2><?php esc_html_e( 'Installation Status', 'arn-smart-site-utilities-for-elementor' ); ?></h2><dl><div><dt><?php esc_html_e( 'Site Utilities version', 'arn-smart-site-utilities-for-elementor' ); ?></dt><dd><?php echo esc_html( ARNSMESU_VERSION ); ?></dd></div><div><dt><?php esc_html_e( 'WordPress', 'arn-smart-site-utilities-for-elementor' ); ?></dt><dd><?php echo esc_html( get_bloginfo( 'version' ) ); ?></dd></div><div><dt><?php esc_html_e( 'PHP', 'arn-smart-site-utilities-for-elementor' ); ?></dt><dd><?php echo esc_html( PHP_VERSION ); ?></dd></div><div><dt><?php esc_html_e( 'Elementor', 'arn-smart-site-utilities-for-elementor' ); ?></dt><dd><?php echo defined( 'ELEMENTOR_VERSION' ) ? esc_html( ELEMENTOR_VERSION ) : esc_html__( 'Not detected', 'arn-smart-site-utilities-for-elementor' ); ?></dd></div></dl></section>
					<section class="arnsmesu-dashboard-card"><h2><?php esc_html_e( 'Module Ownership', 'arn-smart-site-utilities-for-elementor' ); ?></h2><p><?php esc_html_e( 'Company Data, Icon Manager, AI Media and SEO & Visibility are managed from their own pages.', 'arn-smart-site-utilities-for-elementor' ); ?></p><a class="button button-primary" href="<?php echo esc_url( self::view_url( 'company' ) ); ?>"><?php esc_html_e( 'Open Company Data', 'arn-smart-site-utilities-for-elementor' ); ?></a></section>
					<section class="arnsmesu-dashboard-card arnsmesu-uninstall-card">
						<h2><?php esc_html_e( 'Data & Uninstall', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
						<p><?php esc_html_e( 'Deactivating the plugin never deletes settings or authored content.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<form method="post" action="options.php">
							<?php settings_fields( 'arnsmesu_uninstall_group' ); ?>
							<input type="hidden" name="<?php echo esc_attr( self::UNINSTALL_OPTION_KEY ); ?>" value="0">
							<label class="arnsmesu-uninstall-choice" for="arnsmesu-delete-data-on-uninstall">
								<input id="arnsmesu-delete-data-on-uninstall" type="checkbox" name="<?php echo esc_attr( self::UNINSTALL_OPTION_KEY ); ?>" value="1" <?php checked( (bool) get_option( self::UNINSTALL_OPTION_KEY, 0 ) ); ?>>
								<span><strong><?php esc_html_e( 'Delete all Site Utilities data when the plugin is permanently uninstalled', 'arn-smart-site-utilities-for-elementor' ); ?></strong><small><?php esc_html_e( 'This removes Site Utilities settings, logs, analysis metadata, Header & Footer layouts and admin notes, and also customer data that cannot be restored: form entries, push subscribers and keys, product questions, quantity tiers, order limits, read and product interest counts and correction notes, except the data that an installed ARN Smart Vendix uses too. The shared ARN Free AI settings, keys and usage are removed too, but only when no other installed ARN Free plugin still uses them. WordPress deactivation alone does not trigger cleanup.', 'arn-smart-site-utilities-for-elementor' ); ?></small></span>
							</label>
							<?php submit_button( __( 'Save Uninstall Preference', 'arn-smart-site-utilities-for-elementor' ), 'secondary', 'submit', false ); ?>
						</form>
					</section>
				</div>
			</section>
		</div>
		<?php
	}

	/** Render one editable Quick Menu link row (existing item, or a blank row when $is_new is true). */
	private static function render_quick_menu_row( $index, $item, $is_new ) {
		$item = wp_parse_args(
			$item,
			array(
				'id' => '', 'active' => $is_new ? 1 : 0, 'group_label' => '', 'group_icon' => 'dashicons-list-view',
				'group_position' => '', 'label' => '', 'post_type' => 'product', 'post_status' => 'all',
				'taxonomy' => '', 'term' => '', 'stock_status' => '', 'product_type' => '', 'extra_query' => array(),
				'capability' => 'read', 'new_tab' => 0,
			)
		);
		$name = self::OPTION_KEY . '[quick_menu_items][' . esc_attr( $index ) . ']';
		$extra_query_string = '';
		foreach ( (array) $item['extra_query'] as $k => $v ) { $extra_query_string .= ( $extra_query_string ? '&' : '' ) . $k . '=' . $v; }
		$capabilities = array( 'read' => __( 'Any logged-in user (read)', 'arn-smart-site-utilities-for-elementor' ), 'edit_posts' => __( 'Can edit posts', 'arn-smart-site-utilities-for-elementor' ), 'edit_products' => __( 'Can edit products', 'arn-smart-site-utilities-for-elementor' ), 'manage_woocommerce' => __( 'Can manage WooCommerce', 'arn-smart-site-utilities-for-elementor' ), 'manage_options' => __( 'Administrator', 'arn-smart-site-utilities-for-elementor' ) );
		?>
		<fieldset class="arnsmesu-qm-row<?php echo $is_new ? ' arnsmesu-qm-row--new' : ''; ?>">
			<legend>
				<?php if ( $is_new ) : ?>
					<strong><?php esc_html_e( 'New link', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
				<?php else : ?>
					<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[active]" value="1" <?php checked( ! empty( $item['active'] ) ); ?>> <strong><?php echo esc_html( $item['label'] ? $item['label'] : __( '(untitled link)', 'arn-smart-site-utilities-for-elementor' ) ); ?></strong></label>
				<?php endif; ?>
			</legend>
			<div class="arnsmesu-qm-row-actions">
				<?php if ( $is_new ) : ?>
					<button type="button" class="arnsmesu-qm-remove" data-arnsmesu-qm-js-remove><?php esc_html_e( 'Remove', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<?php else : ?>
					<label class="arnsmesu-qm-remove"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[_remove]" value="1"> <?php esc_html_e( 'Remove on save', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<?php endif; ?>
			</div>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( $item['id'] ); ?>">
			<?php if ( $is_new ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[active]" value="1">
			<?php endif; ?>
			<div class="arnsmesu-qm-grid">
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Link label', 'arn-smart-site-utilities-for-elementor' ); ?></label><input type="text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $item['label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Citroen In Stock', 'arn-smart-site-utilities-for-elementor' ); ?>"></div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Parent menu name', 'arn-smart-site-utilities-for-elementor' ); ?></label><input type="text" name="<?php echo esc_attr( $name ); ?>[group_label]" value="<?php echo esc_attr( $item['group_label'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Stock — leave empty for its own top-level menu', 'arn-smart-site-utilities-for-elementor' ); ?>"></div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Parent menu icon', 'arn-smart-site-utilities-for-elementor' ); ?></label><input type="text" name="<?php echo esc_attr( $name ); ?>[group_icon]" value="<?php echo esc_attr( $item['group_icon'] ); ?>" placeholder="dashicons-archive"></div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Parent menu position', 'arn-smart-site-utilities-for-elementor' ); ?></label><input type="number" name="<?php echo esc_attr( $name ); ?>[group_position]" value="<?php echo esc_attr( $item['group_position'] ); ?>" placeholder="<?php esc_attr_e( 'default', 'arn-smart-site-utilities-for-elementor' ); ?>"></div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Content type', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<select name="<?php echo esc_attr( $name ); ?>[post_type]">
						<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type => $object ) : ?>
							<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $item['post_type'], $type ); ?>><?php echo esc_html( $object->labels->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Post status', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<select name="<?php echo esc_attr( $name ); ?>[post_status]">
						<?php foreach ( array( 'all' => __( 'All', 'arn-smart-site-utilities-for-elementor' ), 'publish' => __( 'Published', 'arn-smart-site-utilities-for-elementor' ), 'draft' => __( 'Draft', 'arn-smart-site-utilities-for-elementor' ), 'pending' => __( 'Pending', 'arn-smart-site-utilities-for-elementor' ), 'private' => __( 'Private', 'arn-smart-site-utilities-for-elementor' ), 'future' => __( 'Scheduled', 'arn-smart-site-utilities-for-elementor' ), 'trash' => __( 'Trash', 'arn-smart-site-utilities-for-elementor' ) ) as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $item['post_status'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Taxonomy (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<select name="<?php echo esc_attr( $name ); ?>[taxonomy]">
						<option value=""><?php esc_html_e( '— None —', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax => $object ) : ?>
							<option value="<?php echo esc_attr( $tax ); ?>" <?php selected( $item['taxonomy'], $tax ); ?>><?php echo esc_html( $object->labels->name ); ?> <code><?php echo esc_html( $tax ); ?></code></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Term slug (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></label><input type="text" name="<?php echo esc_attr( $name ); ?>[term]" value="<?php echo esc_attr( $item['term'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. citroen', 'arn-smart-site-utilities-for-elementor' ); ?>"></div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Stock status (WooCommerce)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<select name="<?php echo esc_attr( $name ); ?>[stock_status]">
						<option value=""><?php esc_html_e( '— Any —', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="instock" <?php selected( $item['stock_status'], 'instock' ); ?>><?php esc_html_e( 'In stock', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="outofstock" <?php selected( $item['stock_status'], 'outofstock' ); ?>><?php esc_html_e( 'Out of stock', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="onbackorder" <?php selected( $item['stock_status'], 'onbackorder' ); ?>><?php esc_html_e( 'On backorder', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					</select>
				</div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Product type (WooCommerce)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<select name="<?php echo esc_attr( $name ); ?>[product_type]">
						<option value=""><?php esc_html_e( '— Any —', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="simple" <?php selected( $item['product_type'], 'simple' ); ?>><?php esc_html_e( 'Simple', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="variable" <?php selected( $item['product_type'], 'variable' ); ?>><?php esc_html_e( 'Variable', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="grouped" <?php selected( $item['product_type'], 'grouped' ); ?>><?php esc_html_e( 'Grouped', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="external" <?php selected( $item['product_type'], 'external' ); ?>><?php esc_html_e( 'External/Affiliate', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					</select>
				</div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Extra filters (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></label><input type="text" name="<?php echo esc_attr( $name ); ?>[extra_query]" value="<?php echo esc_attr( $extra_query_string ); ?>" placeholder="product_brand=citroen&paged=1"></div>
				<div class="arnsmesu-field"><label><?php esc_html_e( 'Required capability', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<select name="<?php echo esc_attr( $name ); ?>[capability]">
						<?php foreach ( $capabilities as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $item['capability'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="arnsmesu-field arnsmesu-toggle-field"><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[new_tab]" value="1" <?php checked( ! empty( $item['new_tab'] ) ); ?>> <span><?php esc_html_e( 'Open in a new tab', 'arn-smart-site-utilities-for-elementor' ); ?></span></label></div>
			</div>
			<?php if ( ! $is_new ) : ?>
				<p class="description"><code><?php echo esc_html( str_replace( admin_url(), '/wp-admin/', ARNSMESU_Quick_Menu::build_url( $item ) ) ); ?></code></p>
			<?php endif; ?>
		</fieldset>
		<?php
	}
}
