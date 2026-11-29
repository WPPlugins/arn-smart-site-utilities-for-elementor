<?php
/**
 * Settings sanitizing of Site Utilities (VDX-F-019, as VDX-P-119 in Vendix): the uninstall
 * preference, the settings form with its Quick Menu rows and the option keys of every
 * settings page (scope). ARNSMESU_Admin uses this trait; register_settings() names
 * ARNSMESU_Admin::sanitize_settings.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ARNSMESU_Admin_Sanitize {

	/** Normalize the explicit permanent-data-removal preference. */
	public static function sanitize_uninstall_preference( $value ) {
		// Only the checkbox's own value turns permanent removal on; "no", "false" or a list do not.
		return ( is_scalar( $value ) && '1' === (string) $value ) ? 1 : 0;
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $input Raw values.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$previous_settings = get_option( self::OPTION_KEY, array() );
		$previous_settings = is_array( $previous_settings ) ? $previous_settings : array();
		// Every settings form names its section. A form save (options.php) without a section in text,
		// or with no settings at all, is not one of them: it changes nothing. Code that writes the whole
		// option (setup wizard, Pro handover) sends no section and rebuilds every setting, as before.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checked the nonce of this group.
		$form_save = isset( $_POST['option_page'] ) && 'arnsmesu_settings_group' === $_POST['option_page'];
		if ( $form_save && ( ! is_array( $input ) || ! isset( $input['_settings_scope'] ) || ! is_string( $input['_settings_scope'] ) || '' === sanitize_key( $input['_settings_scope'] ) ) ) {
			add_settings_error( self::OPTION_KEY, 'invalid_settings_scope', __( 'The settings section could not be verified. No Site Utilities settings were changed.', 'arn-smart-site-utilities-for-elementor' ), 'error' );
			return $previous_settings;
		}
		$input = is_array( $input ) ? $input : array();
		$scope = isset( $input['_settings_scope'] ) && is_string( $input['_settings_scope'] ) ? sanitize_key( $input['_settings_scope'] ) : '';
		unset( $input['_settings_scope'] );

		$schema = self::settings_schema();
		$output = array();

		// Every setting by its field type in the settings schema (ARNSMESU_Admin::settings_schema()).
		// A "custom" setting has a rule of its own further down; the Design System cleans its own settings.
		foreach ( $schema as $key => $field ) {
			$value = isset( $input[ $key ] ) ? $input[ $key ] : '';
			// A list where the field has one value (only a hand-made request) counts as an empty field,
			// also for the rules below that read the request (sitemap_excluded_ids, sitemap_max_urls).
			if ( ! is_scalar( $value ) && in_array( $field['type'], array( 'text', 'textarea', 'url', 'email' ), true ) ) {
				$value         = '';
				$input[ $key ] = '';
			}

			switch ( $field['type'] ) {
				case 'checkbox':
					$output[ $key ] = empty( $value ) ? 0 : 1;
					break;
				case 'text':
					$output[ $key ] = sanitize_text_field( $value );
					break;
				case 'textarea':
					$output[ $key ] = sanitize_textarea_field( $value );
					break;
				case 'url':
					$output[ $key ] = esc_url_raw( $value );
					break;
				case 'email':
					$output[ $key ] = sanitize_email( $value );
					break;
			}
		}

		$output['entity_same_as'] = implode( "\n", ARNSMESU_Meta::lines( $output['entity_same_as'], true ) );
		$output['twitter_site'] = $output['twitter_site'] ? '@' . ltrim( $output['twitter_site'], '@' ) : '';
		$output['organization_country'] = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $output['organization_country'] ), 0, 2 ) );
		if ( $output['organization_founding_date'] && ! preg_match( '/^\d{4}(?:-(?:0[1-9]|1[0-2])(?:-(?:0[1-9]|[12]\d|3[01]))?)?$/', $output['organization_founding_date'] ) ) {
			$output['organization_founding_date'] = '';
			add_settings_error( self::OPTION_KEY, 'invalid_founding_date', __( 'Founding date was not saved. Use YYYY, YYYY-MM or YYYY-MM-DD.', 'arn-smart-site-utilities-for-elementor' ), 'warning' );
		}

		$allowed_robots = array( 'index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow' );
		if ( ! in_array( $output['default_robots'], $allowed_robots, true ) ) {
			$output['default_robots'] = 'index,follow';
		}

		if ( ! $scope || 'visibility' === $scope ) {
			$output['sitemap_post_types'] = array_values( array_intersect( array_map( 'sanitize_key', isset( $input['sitemap_post_types'] ) ? (array) $input['sitemap_post_types'] : array() ), array_keys( ARNSMESU_Sitemap::eligible_post_types() ) ) );
			$output['sitemap_taxonomies'] = array_values( array_intersect( array_map( 'sanitize_key', isset( $input['sitemap_taxonomies'] ) ? (array) $input['sitemap_taxonomies'] : array() ), array_keys( ARNSMESU_Sitemap::eligible_taxonomies() ) ) );
			$output['sitemap_excluded_ids'] = implode( ',', ARNSMESU_Sitemap::excluded_ids( isset( $input['sitemap_excluded_ids'] ) ? $input['sitemap_excluded_ids'] : '' ) );
			$output['sitemap_max_urls'] = max( 100, min( 2000, absint( isset( $input['sitemap_max_urls'] ) ? $input['sitemap_max_urls'] : 1000 ) ) );
		}
		if ( ! $scope || 'icons' === $scope ) {
			$output['enabled_icon_categories'] = array_values( array_unique( array_intersect( array_map( 'sanitize_key', isset( $input['enabled_icon_categories'] ) ? (array) $input['enabled_icon_categories'] : array() ), ARNSMESU_Icon_Library::category_slugs() ) ) );
			$output['my_icons'] = array_values( array_unique( array_intersect( array_map( 'sanitize_key', isset( $input['my_icons'] ) ? (array) $input['my_icons'] : array() ), ARNSMESU_Icon_Library::icon_ids() ) ) );
		}
		if ( ! $scope || 'smart_features' === $scope ) {
			$output['quick_menu_items'] = self::sanitize_quick_menu_items( isset( $input['quick_menu_items'] ) ? $input['quick_menu_items'] : array() );
			$output['admin_notes']      = ARNSMESU_Admin_Notes::sanitize_settings( isset( $input['admin_notes'] ) ? $input['admin_notes'] : array() );
			$output['preview_links']    = ARNSMESU_Preview_Links::sanitize_settings( isset( $input['preview_links'] ) ? $input['preview_links'] : array() );
			$output['site_banner']      = ARNSMESU_Site_Banner::sanitize_settings( isset( $input['site_banner'] ) ? $input['site_banner'] : array() );
			$output['newspaper']        = ARNSMESU_News::sanitize_settings( isset( $input['newspaper'] ) ? $input['newspaper'] : array() );
			$output['push']             = ARNSMESU_Push::sanitize_settings( isset( $input['push'] ) ? $input['push'] : array() );
			// Site-type modules (SITE_MODULES): each cleans its own key; it gets null when the save did not carry it.
			foreach ( self::site_modules() as $site_module_key => $site_module_class ) {
				$site_module_admin          = $site_module_class . '_Admin';
				$output[ $site_module_key ] = $site_module_admin::sanitize(
					isset( $input[ $site_module_key ] ) ? $input[ $site_module_key ] : null,
					isset( $previous_settings[ $site_module_key ] ) && is_array( $previous_settings[ $site_module_key ] ) ? $previous_settings[ $site_module_key ] : array()
				);
			}
		}
		if ( ! $scope || 'design' === $scope ) {
			$output = array_merge( $output, ARNSMESU_Design_System::sanitize_settings( $input ) );
		}
		if ( ! $scope || 'woocommerce' === $scope ) {
			$output['store_type_mode'] = in_array( $output['store_type_mode'], array( 'mixed', 'physical', 'virtual', 'digital' ), true ) ? $output['store_type_mode'] : 'mixed';
			$output['store_type_allowed_product_types'] = array_values( array_intersect( array_map( 'sanitize_key', isset( $input['store_type_allowed_product_types'] ) ? (array) $input['store_type_allowed_product_types'] : array() ), array( 'simple', 'variable', 'grouped', 'external' ) ) );
			if ( ! $output['store_type_allowed_product_types'] ) { $output['store_type_allowed_product_types'] = array( 'simple' ); }
			$output['product_identifiers'] = ARNSMESU_Product_Identifiers::sanitize_settings( isset( $input['product_identifiers'] ) ? $input['product_identifiers'] : array() );
			$output['woo_order_limits']     = ARNSMESU_Woo_Order_Limits::sanitize_settings( isset( $input['woo_order_limits'] ) ? $input['woo_order_limits'] : array() );
			$output['woo_discount_rules']   = ARNSMESU_Woo_Discount_Rules::sanitize_settings( isset( $input['woo_discount_rules'] ) ? $input['woo_discount_rules'] : array() );
			$output['woo_currency']         = ARNSMESU_Woo_Zones::sanitize_settings( isset( $input['woo_currency'] ) ? $input['woo_currency'] : array() );
			$output['woo_order_edit']       = ARNSMESU_Woo_Order_Edit::sanitize_settings( isset( $input['woo_order_edit'] ) ? $input['woo_order_edit'] : array() );
			$output['woo_product_shipping'] = ARNSMESU_Woo_Product_Shipping::sanitize_settings( isset( $input['woo_product_shipping'] ) ? $input['woo_product_shipping'] : array() );
			$output['woo_analytics']        = ARNSMESU_Shop_Interest::sanitize_settings( isset( $input['woo_analytics'] ) ? $input['woo_analytics'] : array() );
			$output['woo_questions']        = ARNSMESU_Woo_Questions::sanitize_settings( isset( $input['woo_questions'] ) ? $input['woo_questions'] : array() );
			$output['woo_order_tools']      = ARNSMESU_Woo_Order_Tools::sanitize_settings( isset( $input['woo_order_tools'] ) ? $input['woo_order_tools'] : array() );
		}
		if ( ! $scope || 'forms' === $scope ) {
			$output['forms'] = ARNSMESU_Forms::sanitize_settings( isset( $input['forms'] ) ? $input['forms'] : array() );
		}

		$scope_keys = self::settings_scope_keys( $scope );
		if ( $scope_keys ) {
			return array_merge( $previous_settings, array_intersect_key( $output, array_fill_keys( $scope_keys, true ) ) );
		}
		if ( $scope ) {
			add_settings_error( self::OPTION_KEY, 'invalid_settings_scope', __( 'The settings section could not be verified. No Site Utilities settings were changed.', 'arn-smart-site-utilities-for-elementor' ), 'error' );
			return $previous_settings;
		}

		return $output;
	}

	/** Normalize the repeatable Quick Menu rows submitted from the settings form. */
	private static function sanitize_quick_menu_items( $raw_items ) {
		$items = array();
		$order = 0;
		$allowed_stock = array( '', 'instock', 'outofstock', 'onbackorder' );
		$allowed_product_types = array( '', 'simple', 'variable', 'grouped', 'external' );
		$allowed_capabilities = array( 'read', 'edit_posts', 'edit_products', 'manage_woocommerce', 'manage_options' );
		$blocked_query_keys = array( 'page', 'post_type', 'post_status', 'stock_status', 'product_type', 'action', 'action2', '_wpnonce', '_wp_http_referer' );

		foreach ( (array) $raw_items as $raw ) {
			if ( ! is_array( $raw ) || ! empty( $raw['_remove'] ) ) {
				continue;
			}
			// options.php has already unslashed the form; a list where one text belongs is dropped (no PHP 8 TypeError).
			$label = isset( $raw['label'] ) && is_string( $raw['label'] ) ? sanitize_text_field( $raw['label'] ) : '';
			if ( '' === trim( $label ) ) {
				continue;
			}
			$id = ( ! empty( $raw['id'] ) && is_string( $raw['id'] ) && preg_match( '/^qm_[a-z0-9]{6,20}$/', $raw['id'] ) ) ? $raw['id'] : ( 'qm_' . substr( md5( wp_generate_password( 16, false ) ), 0, 12 ) );

			$post_type = isset( $raw['post_type'] ) ? sanitize_key( $raw['post_type'] ) : 'product';
			if ( ! post_type_exists( $post_type ) ) { $post_type = 'product'; }

			$post_status = isset( $raw['post_status'] ) ? sanitize_key( $raw['post_status'] ) : 'all';

			$taxonomy = isset( $raw['taxonomy'] ) ? sanitize_key( $raw['taxonomy'] ) : '';
			if ( $taxonomy && ! taxonomy_exists( $taxonomy ) ) { $taxonomy = ''; }
			$term = ( $taxonomy && ! empty( $raw['term'] ) && is_string( $raw['term'] ) ) ? sanitize_title( $raw['term'] ) : '';

			$stock_status = isset( $raw['stock_status'] ) ? sanitize_key( $raw['stock_status'] ) : '';
			if ( ! in_array( $stock_status, $allowed_stock, true ) ) { $stock_status = ''; }

			$product_type = isset( $raw['product_type'] ) ? sanitize_key( $raw['product_type'] ) : '';
			if ( ! in_array( $product_type, $allowed_product_types, true ) ) { $product_type = ''; }

			$capability = isset( $raw['capability'] ) ? sanitize_key( $raw['capability'] ) : 'read';
			if ( ! in_array( $capability, $allowed_capabilities, true ) ) { $capability = 'read'; }

			$extra_query = array();
			if ( ! empty( $raw['extra_query'] ) && is_string( $raw['extra_query'] ) ) {
				parse_str( sanitize_text_field( $raw['extra_query'] ), $parsed );
				foreach ( (array) $parsed as $key => $value ) {
					$key = sanitize_key( $key );
					if ( '' === $key || in_array( $key, $blocked_query_keys, true ) || is_array( $value ) ) { continue; }
					$extra_query[ $key ] = sanitize_text_field( $value );
				}
			}

			$items[] = array(
				'id'             => $id,
				'active'         => empty( $raw['active'] ) ? 0 : 1,
				'group_label'    => isset( $raw['group_label'] ) && is_string( $raw['group_label'] ) ? sanitize_text_field( $raw['group_label'] ) : '',
				'group_icon'     => ! empty( $raw['group_icon'] ) && is_string( $raw['group_icon'] ) ? sanitize_html_class( $raw['group_icon'] ) : 'dashicons-list-view',
				'group_position' => ( isset( $raw['group_position'] ) && '' !== $raw['group_position'] ) ? absint( $raw['group_position'] ) : '',
				'label'          => $label,
				'post_type'      => $post_type,
				'post_status'    => $post_status,
				'taxonomy'       => $taxonomy,
				'term'           => $term,
				'stock_status'   => $stock_status,
				'product_type'   => $product_type,
				'extra_query'    => $extra_query,
				'capability'     => $capability,
				'new_tab'        => empty( $raw['new_tab'] ) ? 0 : 1,
				'order'          => $order++,
			);
		}

		return $items;
	}

	/** Return the option keys owned by one independently rendered admin page (the setup wizard writes by the same scopes). */
	public static function settings_scope_keys( $scope ) {
		$groups = array(
			'company' => array(
				'global_site_name', 'global_site_email', 'global_site_url', 'global_company_name', 'global_company_short_name',
				'global_company_address', 'global_company_phone_1', 'global_company_phone_2', 'global_company_logo',
				'global_company_whatsapp', 'global_company_hours', 'global_company_map_url', 'global_company_legal_name',
				'global_company_tax_office', 'global_company_tax_number', 'global_company_trade_registry',
				'global_company_mersis_number', 'global_company_chamber_number', 'global_social_facebook',
				'global_social_instagram', 'global_social_linkedin', 'global_social_x', 'global_social_youtube', 'global_social_tiktok',
			),
			'design' => ARNSMESU_Design_System::setting_keys(),
			'icons' => array( 'enabled_icon_categories', 'my_icons' ),
			'smart_features' => array(
				'comments_disable_enabled',
				'comments_hide_admin_menu', 'comments_remove_dashboard_widgets', 'quick_menu_items',
				'admin_notes', 'preview_links', 'site_banner', 'newspaper', 'push',
			),
			'woocommerce' => array(
				'store_type_enabled', 'store_type_mode', 'store_type_allowed_product_types', 'store_type_prevent_variation_meta_bloat',
				'product_identifiers', 'woo_order_limits', 'woo_discount_rules', 'woo_order_edit', 'woo_product_shipping', 'woo_analytics',
				'woo_questions', 'woo_currency', 'woo_order_tools',
			),
			'media' => array( 'media_intelligence_enabled', 'media_auto_alt_enabled' ),
			'forms' => array( 'forms' ),
			'visibility' => array(
				'visibility_engine_enabled', 'seo_enabled', 'schema_enabled', 'website_schema_enabled',
				'breadcrumb_schema_enabled', 'social_meta_enabled', 'analysis_enabled', 'sitemap_enabled',
				'sitemap_users', 'sitemap_exclude_noindex', 'sitemap_post_types', 'sitemap_taxonomies', 'sitemap_excluded_ids',
				'sitemap_max_urls', 'default_meta_title', 'default_meta_description', 'default_robots', 'default_social_image',
				'twitter_site', 'organization_name', 'organization_url', 'organization_logo', 'organization_type',
				'organization_phone', 'organization_email', 'organization_address', 'organization_city', 'organization_region',
				'organization_postcode', 'organization_country', 'organization_legal_name', 'organization_founding_date',
				'organization_price_range', 'organization_languages', 'organization_area_served', 'organization_contact_type',
				'organization_contact_url',
			),
		);
		// The site-type modules in this copy (SITE_MODULES): one key each, saved with Smart Features.
		$groups['smart_features'] = array_merge( $groups['smart_features'], array_keys( self::site_modules() ) );

		return isset( $groups[ $scope ] ) ? $groups[ $scope ] : array();
	}
}
