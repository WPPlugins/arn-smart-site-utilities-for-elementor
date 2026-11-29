<?php
/**
 * Navigation of the Site Utilities settings screens (VDX-F-019, as VDX-P-119 in Vendix):
 * the list of screens, their addresses and the secondary section tabs. ARNSMESU_Admin uses
 * this trait; add_menu() and render_page() read admin_views(), the views call
 * self::render_section_tabs().
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ARNSMESU_Admin_Navigation {

	/** Primary product navigation used by every Site Utilities admin view. */
	private static function admin_views() {
		return array(
			'dashboard'  => array( 'slug' => 'arn-smart-site-utilities-for-elementor', 'label' => __( 'Dashboard', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'Site Utilities Dashboard', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Manage essential Elementor tools, company information, media and visibility from one workspace.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-dashboard' ),
			'company'    => array( 'slug' => 'arn-smart-site-utilities-for-elementor-company', 'label' => __( 'Company Data', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'Global Company Information', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Maintain reusable company, contact, legal and social information.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-building' ),
			'design'     => array( 'slug' => 'arn-smart-site-utilities-for-elementor-design', 'label' => __( 'Design System', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'Design System', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Set the brand colors and the body and heading fonts once for ARN widgets and layouts.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-art' ),
			'icons'      => array( 'slug' => 'arn-smart-site-utilities-for-elementor-icons', 'label' => __( 'Icon Manager', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'Icon Manager', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Control the icon libraries available to Site Utilities widgets.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-star-filled' ),
			'smart_features' => array( 'slug' => 'arn-smart-site-utilities-for-elementor-smart-features', 'label' => __( 'Smart Features', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'Smart Features', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Site-wide utilities: comment control, admin menu shortcuts, admin notes, draft preview links, a site banner and database search & replace.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-screenoptions' ),
			'woocommerce' => array( 'slug' => 'arn-smart-site-utilities-for-elementor-woocommerce', 'label' => __( 'WooCommerce', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'WooCommerce', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Match WooCommerce\'s product fields and identifiers to how your store actually operates.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-store' ),
			'media'      => array( 'slug' => 'arn-smart-site-utilities-for-elementor-media', 'label' => __( 'AI Media', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'AI Media Intelligence', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Prepare review-first media metadata, with AI through Settings → ARN Free AI.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-superhero-alt' ),
			'visibility' => array( 'slug' => 'arn-smart-site-utilities-for-elementor-visibility', 'label' => __( 'SEO & Visibility', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'SEO & Visibility', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Control search metadata, Schema, sitemaps and answer visibility.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-chart-line' ),
			'settings'   => array( 'slug' => 'arn-smart-site-utilities-for-elementor-settings', 'label' => __( 'Settings', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'Utilities Settings', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Review installation status, compatibility and data lifecycle preferences.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-admin-generic' ),
		);
	}

	private static function view_url( $view, $fragment = '' ) {
		$views = self::admin_views();
		$slug = isset( $views[ $view ]['slug'] ) ? $views[ $view ]['slug'] : $views['dashboard']['slug'];
		$url = add_query_arg( array( 'page' => $slug ), admin_url( 'admin.php' ) );
		return $fragment ? $url . '#' . sanitize_html_class( $fragment ) : $url;
	}

	/**
	 * Render the shared secondary navigation used inside modular settings pages.
	 * $active names the tab that starts open; the first tab when empty or unknown.
	 */
	private static function render_section_tabs( $view, $active = '' ) {
		$groups = array(
			'company' => array(
				array( 'value' => 'company-information', 'panel' => 'arnsmesu-panel-company-information', 'label' => __( 'Company Information', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'company-legal', 'panel' => 'arnsmesu-panel-company-legal', 'label' => __( 'Legal Information', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'company-social', 'panel' => 'arnsmesu-panel-company-social', 'label' => __( 'Social Media', 'arn-smart-site-utilities-for-elementor' ) ),
			),
			'smart_features' => array(
				array( 'value' => 'smart-features-comments', 'panel' => 'arnsmesu-panel-smart-features-comments', 'label' => __( 'Disable Comments', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'smart-features-quick-menu', 'panel' => 'arnsmesu-panel-smart-features-quick-menu', 'label' => __( 'Quick Menu', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'smart-features-admin-notes', 'panel' => 'arnsmesu-panel-smart-features-admin-notes', 'label' => __( 'Admin Notes', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'smart-features-preview-links', 'panel' => 'arnsmesu-panel-smart-features-preview-links', 'label' => __( 'Draft Preview Links', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'smart-features-site-banner', 'panel' => 'arnsmesu-panel-smart-features-site-banner', 'label' => __( 'Site Banner', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'smart-features-news', 'panel' => 'arnsmesu-panel-smart-features-news', 'label' => __( 'News Widgets', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'smart-features-push', 'panel' => 'arnsmesu-panel-smart-features-push', 'label' => __( 'Push Notifications', 'arn-smart-site-utilities-for-elementor' ) ),
			),
			'woocommerce' => array(
				array( 'value' => 'woocommerce-store-type', 'panel' => 'arnsmesu-panel-woocommerce-store-type', 'label' => __( 'Store Type', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'woocommerce-product-identifiers', 'panel' => 'arnsmesu-panel-woocommerce-product-identifiers', 'label' => __( 'Product Identifiers & Cost', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'woocommerce-order-limits', 'panel' => 'arnsmesu-panel-woocommerce-order-limits', 'label' => __( 'Order Limits', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'woocommerce-discount-rules', 'panel' => 'arnsmesu-panel-woocommerce-discount-rules', 'label' => __( 'Quantity Discounts', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'woocommerce-pricing-zones', 'panel' => 'arnsmesu-panel-woocommerce-pricing-zones', 'label' => __( 'Pricing Zones', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'woocommerce-order-edit', 'panel' => 'arnsmesu-panel-woocommerce-order-edit', 'label' => __( 'Customer Order Changes', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'woocommerce-order-tools', 'panel' => 'arnsmesu-panel-woocommerce-order-tools', 'label' => __( 'Invoices & Tracking', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'woocommerce-product-shipping', 'panel' => 'arnsmesu-panel-woocommerce-product-shipping', 'label' => __( 'Shipping on the Product Page', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'woocommerce-product-interest', 'panel' => 'arnsmesu-panel-woocommerce-product-interest', 'label' => __( 'Product Interest', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'woocommerce-questions', 'panel' => 'arnsmesu-panel-woocommerce-questions', 'label' => __( 'Product Questions', 'arn-smart-site-utilities-for-elementor' ) ),
			),
			'media' => array(
				array( 'value' => 'media-general', 'panel' => 'arnsmesu-media-panel-general', 'label' => __( 'General', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'media-library', 'panel' => 'arnsmesu-media-panel-library', 'label' => __( 'Media Library', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'media-provider', 'panel' => 'arnsmesu-media-panel-provider', 'label' => __( 'AI Connection', 'arn-smart-site-utilities-for-elementor' ) ),
			),
			'visibility' => array(
				array( 'value' => 'visibility-seo', 'panel' => 'arnsmesu-visibility-panel-seo', 'label' => __( 'SEO & Analysis', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'visibility-sitemap', 'panel' => 'arnsmesu-visibility-panel-sitemap', 'label' => __( 'Sitemap', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'visibility-schema', 'panel' => 'arnsmesu-visibility-panel-schema', 'label' => __( 'Schema', 'arn-smart-site-utilities-for-elementor' ) ),
			),
		);
		// Search & Replace writes to the database directly: administrators only, super admins on a multisite.
		if ( ARNSMESU_Search_Replace::user_allowed() ) {
			$groups['smart_features'][] = array( 'value' => 'smart-features-search-replace', 'panel' => 'arnsmesu-panel-smart-features-search-replace', 'label' => __( 'Search & Replace', 'arn-smart-site-utilities-for-elementor' ) );
		}
		// The site-type modules in this copy (ARNSMESU_Admin::SITE_MODULES): a tab each.
		foreach ( self::site_modules() as $site_module_key => $site_module_class ) {
			$site_module_admin          = $site_module_class . '_Admin';
			$groups['smart_features'][] = array( 'value' => 'smart-features-' . $site_module_key, 'panel' => 'arnsmesu-panel-smart-features-' . $site_module_key, 'label' => $site_module_admin::tab_label() );
		}
		if ( empty( $groups[ $view ] ) ) {
			return;
		}
		$selected = 0;
		foreach ( $groups[ $view ] as $index => $tab ) {
			if ( '' !== $active && $active === $tab['value'] ) {
				$selected = $index;
			}
		}
		?>
		<nav class="arnsmesu-section-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'arn-smart-site-utilities-for-elementor' ); ?>" data-arnsmesu-tablist="<?php echo esc_attr( $view ); ?>">
			<?php foreach ( $groups[ $view ] as $index => $tab ) : ?>
				<button id="arnsmesu-section-tab-<?php echo esc_attr( $tab['value'] ); ?>" type="button" role="tab" aria-controls="<?php echo esc_attr( $tab['panel'] ); ?>" aria-selected="<?php echo $selected === $index ? 'true' : 'false'; ?>" tabindex="<?php echo $selected === $index ? '0' : '-1'; ?>" class="<?php echo $selected === $index ? 'is-active' : ''; ?>" data-arnsmesu-tab-value="<?php echo esc_attr( $tab['value'] ); ?>"><?php echo esc_html( $tab['label'] ); ?></button>
			<?php endforeach; ?>
		</nav>
		<?php
	}
}
