<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Admin {

	const OPTION_KEY = 'arnsmesu_settings';
	const VERSION_OPTION_KEY = 'arnsmesu_version';
	const LEGACY_OPTION_KEY = 'arnsmesu_settings';
	const LEGACY_VERSION_OPTION_KEY = 'arnsmesu_version';
	const UNINSTALL_OPTION_KEY = 'arnsmesu_delete_data_on_uninstall';

	/**
	 * Initialize admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'upgrade_to_current_version' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_menu_icon_styles' ) );
	}

	/** Constrain the product mark to WordPress' native menu-icon box. */
	public static function enqueue_menu_icon_styles() {
		wp_register_style( 'arnsmesu-menu-icon', false, array(), ARNSMESU_VERSION );
		wp_enqueue_style( 'arnsmesu-menu-icon' );

		$css = '
		#adminmenu .toplevel_page_arn-smart-site-utilities-for-elementor .wp-menu-image img {
			box-sizing: content-box !important;
			width: 18px !important;
			height: 18px !important;
			min-width: 18px !important;
			max-width: 18px !important;
			padding: 8px 0 0 1px !important;
			object-fit: contain !important;
		}
		#adminmenu .toplevel_page_arn-smart-site-utilities-for-elementor.current .wp-menu-image img,
		#adminmenu .toplevel_page_arn-smart-site-utilities-for-elementor.wp-has-current-submenu .wp-menu-image img {
			opacity: 1 !important;
			filter: brightness(0) invert(1) !important;
		}
		';

		wp_add_inline_style( 'arnsmesu-menu-icon', $css );
	}

	/**
	 * Apply safe, idempotent settings migrations for the installed release.
	 *
	 * The visibility master switch is deliberately persisted as disabled when
	 * upgrading from a release that did not have it. Existing explicit choices
	 * are never overwritten.
	 *
	 * @return void
	 */
	public static function upgrade_to_current_version() {
		$installed_version = (string) get_option( self::VERSION_OPTION_KEY, get_option( self::LEGACY_VERSION_OPTION_KEY, '0.0.0' ) );
		if ( version_compare( $installed_version, ARNSMESU_VERSION, '>=' ) ) {
			return;
		}

		$settings = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $settings ) ) {
			$settings = get_option( self::LEGACY_OPTION_KEY, array() );
		}
		$settings = is_array( $settings ) ? $settings : array();
		if ( ! array_key_exists( 'visibility_engine_enabled', $settings ) ) {
			$settings['visibility_engine_enabled'] = 0;
		}
		if ( class_exists( 'ARNSMESU_Icon_Library' ) ) {
			$settings['enabled_icon_categories'] = array_values(
				array_intersect(
					array_map( 'sanitize_key', isset( $settings['enabled_icon_categories'] ) ? (array) $settings['enabled_icon_categories'] : array() ),
					ARNSMESU_Icon_Library::category_slugs()
				)
			);
			$settings['my_icons'] = array_values(
				array_intersect(
					array_map( 'sanitize_key', isset( $settings['my_icons'] ) ? (array) $settings['my_icons'] : array() ),
					ARNSMESU_Icon_Library::icon_ids()
				)
			);
		}
		update_option( self::OPTION_KEY, $settings );
		update_option( self::VERSION_OPTION_KEY, ARNSMESU_VERSION );
	}

	/**
	 * Add settings page.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_menu_page(
			__( 'ARN Smart Site Utilities for Elementor', 'arn-smart-site-utilities-for-elementor' ),
			__( 'ARN Utilities', 'arn-smart-site-utilities-for-elementor' ),
			'manage_options',
			'arn-smart-site-utilities-for-elementor',
			array( __CLASS__, 'render_page' ),
			ARNSMESU_URL . 'assets/icons/vendix-ico-wh.png',
			58
		);

		// Register the parent page explicitly as the first submenu item so the
		// Dashboard remains the stable first entry in the Site Utilities menu.
		add_submenu_page(
			'arn-smart-site-utilities-for-elementor',
			__( 'ARN Smart Site Utilities for Elementor Dashboard', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Utilities Dashboard', 'arn-smart-site-utilities-for-elementor' ),
			'manage_options',
			'arn-smart-site-utilities-for-elementor',
			array( __CLASS__, 'render_page' ),
			0
		);

		foreach ( self::admin_views() as $view_key => $view_data ) {
			if ( 'dashboard' === $view_key ) {
				continue;
			}
			add_submenu_page(
				'arn-smart-site-utilities-for-elementor',
				$view_data['title'],
				$view_data['label'],
				'manage_options',
				$view_data['slug'],
				array( __CLASS__, 'render_page' )
			);
		}
	}


	/**
	 * Register plugin settings.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'arnsmesu_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => array(),
			)
		);
		register_setting(
			'arnsmesu_uninstall_group',
			self::UNINSTALL_OPTION_KEY,
			array(
				'type'              => 'boolean',
				'sanitize_callback' => array( __CLASS__, 'sanitize_uninstall_preference' ),
				'default'           => 0,
			)
		);
	}

	/** Normalize the explicit permanent-data-removal preference. */
	public static function sanitize_uninstall_preference( $value ) {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array $input Raw values.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		$scope = isset( $input['_settings_scope'] ) ? sanitize_key( $input['_settings_scope'] ) : '';
		unset( $input['_settings_scope'] );
		$previous_settings = get_option( self::OPTION_KEY, array() );
		$previous_settings = is_array( $previous_settings ) ? $previous_settings : array();

		$checkboxes = array(
			'visibility_engine_enabled',
			'seo_enabled',
			'schema_enabled',
			'aeo_geo_enabled',
			'website_schema_enabled',
			'breadcrumb_schema_enabled',
			'social_meta_enabled',
			'speakable_enabled',
			'analysis_enabled',
			'media_intelligence_enabled',
			'media_auto_alt_enabled',
			'sitemap_enabled',
			'sitemap_users',
			'sitemap_exclude_noindex',
		);

		$output = array();

		foreach ( $checkboxes as $key ) {
			$output[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$text_fields = array(
			'global_site_name',
			'global_site_email',
			'global_site_url',
			'global_company_name',
			'global_company_short_name',
			'global_company_address',
			'global_company_phone_1',
			'global_company_phone_2',
			'global_company_logo',
			'global_company_whatsapp',
			'global_company_hours',
			'global_company_map_url',
			'global_company_legal_name',
			'global_company_trade_registry',
			'global_company_mersis_number',
			'global_company_chamber_number',
			'global_social_facebook',
			'global_social_instagram',
			'global_social_linkedin',
			'global_social_x',
			'global_social_youtube',
			'global_social_tiktok',
			'global_company_tax_office',
			'global_company_tax_number',
			'default_meta_title',
			'default_meta_description',
			'default_robots',
			'organization_name',
			'organization_url',
			'organization_logo',
			'organization_type',
			'organization_phone',
			'organization_email',
			'organization_address',
			'organization_city',
			'organization_region',
			'organization_postcode',
			'organization_country',
			'entity_name',
			'entity_description',
			'entity_topics',
			'entity_same_as',
			'default_answer_summary',
			'default_social_image',
			'twitter_site',
			'organization_legal_name',
			'organization_founding_date',
			'organization_price_range',
			'organization_languages',
			'organization_area_served',
			'organization_contact_type',
			'organization_contact_url',
			'entity_aliases',
			'entity_expertise',
			'entity_audience',
			'content_author_name',
			'content_author_url',
			'content_reviewer_name',
			'content_reviewer_url',
			'sitemap_excluded_ids',
			'sitemap_max_urls',
			'media_ai_engine',
			'media_ai_provider',
			'media_ai_model',
			'media_ai_endpoint',
			'media_openai_api_key',
			'media_anthropic_api_key',
			'media_gemini_api_key',
			'media_xai_api_key',
			'media_mistral_api_key',
			'media_deepseek_api_key',
			'media_compatible_api_key',
		);

		$textarea_fields = array(
			'global_company_address', 'global_company_hours', 'default_meta_description', 'entity_description',
			'default_answer_summary', 'organization_languages', 'organization_area_served',
			'entity_topics', 'entity_same_as', 'entity_aliases', 'entity_expertise', 'entity_audience',
		);
		$url_fields = array(
			'global_site_url', 'global_company_logo', 'global_company_map_url',
			'global_social_facebook', 'global_social_instagram', 'global_social_linkedin',
			'global_social_x', 'global_social_youtube', 'global_social_tiktok',
			'organization_url', 'organization_logo', 'default_social_image', 'organization_contact_url',
			'content_author_url', 'content_reviewer_url',
			'media_ai_endpoint',
		);
		$email_fields = array( 'global_site_email', 'organization_email' );

		foreach ( $text_fields as $key ) {
			$value = isset( $input[ $key ] ) ? $input[ $key ] : '';

			if ( in_array( $key, $textarea_fields, true ) ) {
				$output[ $key ] = sanitize_textarea_field( $value );
			} elseif ( in_array( $key, $url_fields, true ) ) {
				$output[ $key ] = esc_url_raw( $value );
			} elseif ( in_array( $key, $email_fields, true ) ) {
				$output[ $key ] = sanitize_email( $value );
			} else {
				$output[ $key ] = sanitize_text_field( $value );
			}
		}
		foreach ( array( 'media_openai_api_key', 'media_anthropic_api_key', 'media_gemini_api_key', 'media_xai_api_key', 'media_mistral_api_key', 'media_deepseek_api_key', 'media_compatible_api_key' ) as $secret_key ) {
			if ( '' === $output[ $secret_key ] && ! empty( $previous_settings[ $secret_key ] ) ) { $output[ $secret_key ] = $previous_settings[ $secret_key ]; }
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
		if ( ! $scope || 'media' === $scope ) {
			if ( ! in_array( $output['media_ai_engine'], array( 'wordpress', 'vendix' ), true ) ) { $output['media_ai_engine'] = 'wordpress'; }
			$allowed_media_providers = array_keys( ARNSMESU_AI_Media::providers() );
			if ( ! in_array( $output['media_ai_provider'], $allowed_media_providers, true ) ) { $output['media_ai_provider'] = 'none'; }
		}
		if ( ! $scope || 'icons' === $scope ) {
			$output['enabled_icon_categories'] = array_values( array_unique( array_intersect( array_map( 'sanitize_key', isset( $input['enabled_icon_categories'] ) ? (array) $input['enabled_icon_categories'] : array() ), ARNSMESU_Icon_Library::category_slugs() ) ) );
			$output['my_icons'] = array_values( array_unique( array_intersect( array_map( 'sanitize_key', isset( $input['my_icons'] ) ? (array) $input['my_icons'] : array() ), ARNSMESU_Icon_Library::icon_ids() ) ) );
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

	/** Return the option keys owned by one independently rendered admin page. */
	private static function settings_scope_keys( $scope ) {
		$groups = array(
			'company' => array(
				'global_site_name', 'global_site_email', 'global_site_url', 'global_company_name', 'global_company_short_name',
				'global_company_address', 'global_company_phone_1', 'global_company_phone_2', 'global_company_logo',
				'global_company_whatsapp', 'global_company_hours', 'global_company_map_url', 'global_company_legal_name',
				'global_company_tax_office', 'global_company_tax_number', 'global_company_trade_registry',
				'global_company_mersis_number', 'global_company_chamber_number', 'global_social_facebook',
				'global_social_instagram', 'global_social_linkedin', 'global_social_x', 'global_social_youtube', 'global_social_tiktok',
			),
			'icons' => array( 'enabled_icon_categories', 'my_icons' ),
			'media' => array(
				'media_intelligence_enabled', 'media_auto_alt_enabled', 'media_ai_engine', 'media_ai_provider', 'media_ai_model', 'media_ai_endpoint',
				'media_openai_api_key', 'media_anthropic_api_key', 'media_gemini_api_key', 'media_xai_api_key',
				'media_mistral_api_key', 'media_deepseek_api_key', 'media_compatible_api_key',
			),
			'visibility' => array(
				'visibility_engine_enabled', 'seo_enabled', 'schema_enabled', 'aeo_geo_enabled', 'website_schema_enabled',
				'breadcrumb_schema_enabled', 'social_meta_enabled', 'speakable_enabled', 'analysis_enabled', 'sitemap_enabled',
				'sitemap_users', 'sitemap_exclude_noindex', 'sitemap_post_types', 'sitemap_taxonomies', 'sitemap_excluded_ids',
				'sitemap_max_urls', 'default_meta_title', 'default_meta_description', 'default_robots', 'default_social_image',
				'twitter_site', 'organization_name', 'organization_url', 'organization_logo', 'organization_type',
				'organization_phone', 'organization_email', 'organization_address', 'organization_city', 'organization_region',
				'organization_postcode', 'organization_country', 'organization_legal_name', 'organization_founding_date',
				'organization_price_range', 'organization_languages', 'organization_area_served', 'organization_contact_type',
				'organization_contact_url', 'entity_name', 'entity_description', 'entity_topics', 'entity_same_as',
				'entity_aliases', 'entity_expertise', 'entity_audience', 'default_answer_summary', 'content_author_name',
				'content_author_url', 'content_reviewer_name', 'content_reviewer_url',
			),
		);

		return isset( $groups[ $scope ] ) ? $groups[ $scope ] : array();
	}

	/**
	 * Enqueue settings assets.
	 *
	 * @param string $hook Current hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		$page_slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing.
		$admin_page_slugs = wp_list_pluck( self::admin_views(), 'slug' );
		$is_settings = in_array( $page_slug, $admin_page_slugs, true );
		$is_editor = in_array( $hook, array( 'post.php', 'post-new.php' ), true );
		if ( ! $is_settings && ! $is_editor ) { return; }
		if ( $is_editor && ! self::visibility_engine_enabled() ) { return; }
		wp_enqueue_style(
			'arnsmesu-admin',
			ARNSMESU_URL . 'assets/css/admin.css',
			array(),
			ARNSMESU_VERSION
		);
		if ( $is_settings ) {
			$interactive_pages = array( 'arn-smart-site-utilities-for-elementor-company', 'arn-smart-site-utilities-for-elementor-icons', 'arn-smart-site-utilities-for-elementor-media', 'arn-smart-site-utilities-for-elementor-visibility', 'arn-smart-site-utilities-for-elementor-settings' );
			$uses_media_library = in_array( $page_slug, array( 'arn-smart-site-utilities-for-elementor-company', 'arn-smart-site-utilities-for-elementor-visibility' ), true );
			$is_icon_manager = 'arn-smart-site-utilities-for-elementor-icons' === $page_slug;
			if ( $uses_media_library ) {
				wp_enqueue_media();
			}
			if ( $is_icon_manager ) {
				ARNSMESU_Icon_Library::register_styles();
				wp_enqueue_style( 'arnsmesu-icons' );
			}
			if ( in_array( $page_slug, $interactive_pages, true ) ) {
				wp_enqueue_script( 'arnsmesu-admin', ARNSMESU_URL . 'assets/js/admin.js', array(), ARNSMESU_VERSION, true );
			}
			if ( $is_icon_manager ) {
				$icon_settings = self::get_settings();
				$catalog_pack_urls = array();
				$catalog_pack_style_urls = array();
				foreach ( ARNSMESU_Icon_Library::pack_groups() as $catalog_group ) {
					$catalog_pack_urls[ $catalog_group ] = ARNSMESU_URL . 'assets/icons/icon-catalog-' . $catalog_group . '.json';
					$catalog_pack_style_urls[ $catalog_group ] = ARNSMESU_URL . 'assets/css/icons-' . $catalog_group . '.css';
				}
				wp_localize_script(
					'arnsmesu-admin',
					'arnsmesuIconManager',
					array(
						'catalogUrl'          => ARNSMESU_URL . 'assets/icons/icon-catalog-core.json',
						'catalogPackUrls'     => $catalog_pack_urls,
						'catalogPackStyleUrls' => $catalog_pack_style_urls,
						'optionKey'           => self::OPTION_KEY,
						'enabledCategories'   => array_values( (array) $icon_settings['enabled_icon_categories'] ),
					)
				);
			}
		}
		if ( $is_editor ) {
			wp_enqueue_script( 'arnsmesu-analysis', ARNSMESU_URL . 'assets/js/seo-analysis.js', array(), ARNSMESU_VERSION, true );
			wp_localize_script( 'arnsmesu-analysis', 'arnsmesuVisibility', array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'arnsmesu_reanalyze' ),
				'i18n'    => array(
					'analyzing' => __( 'Analyzing…', 'arn-smart-site-utilities-for-elementor' ),
					'failed'    => __( 'Analysis could not be completed.', 'arn-smart-site-utilities-for-elementor' ),
				),
			) );
		}
	}

	/**
	 * Get settings with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'global_site_name'              => get_bloginfo( 'name' ),
			'global_site_email'             => get_option( 'admin_email' ),
			'global_site_url'               => home_url( '/' ),
			'global_company_name'           => '',
			'global_company_short_name'     => '',
			'global_company_address'        => '',
			'global_company_phone_1'        => '',
			'global_company_phone_2'        => '',
			'global_company_logo'           => '',
			'global_company_whatsapp'       => '',
			'global_company_hours'          => '',
			'global_company_map_url'        => '',
			'global_company_legal_name'     => '',
			'global_company_trade_registry' => '',
			'global_company_mersis_number'  => '',
			'global_company_chamber_number' => '',
			'global_social_facebook'        => '',
			'global_social_instagram'       => '',
			'global_social_linkedin'        => '',
			'global_social_x'               => '',
			'global_social_youtube'         => '',
			'global_social_tiktok'          => '',
			'global_company_tax_office'     => '',
			'global_company_tax_number'     => '',
			'visibility_engine_enabled'  => 0,
			'seo_enabled'                => 1,
			'analysis_enabled'           => 1,
			'media_intelligence_enabled' => 0,
			'media_auto_alt_enabled'      => 0,
			'media_ai_engine'             => 'wordpress',
			'media_ai_provider'           => 'none',
			'media_ai_model'              => '',
			'media_ai_endpoint'           => '',
			'media_openai_api_key'        => '',
			'media_anthropic_api_key'     => '',
			'media_gemini_api_key'        => '',
			'media_xai_api_key'           => '',
			'media_mistral_api_key'       => '',
			'media_deepseek_api_key'      => '',
			'media_compatible_api_key'    => '',
			'default_meta_title'         => '',
			'default_meta_description'   => '',
			'default_robots'             => 'index,follow',
			'social_meta_enabled'        => 1,
			'default_social_image'       => '',
			'twitter_site'               => '',
			'schema_enabled'             => 1,
			'website_schema_enabled'     => 1,
			'breadcrumb_schema_enabled'  => 1,
			'organization_name'          => '',
			'organization_url'           => '',
			'organization_logo'          => '',
			'organization_type'          => 'Organization',
			'organization_phone'         => '',
			'organization_email'         => '',
			'organization_address'       => '',
			'organization_city'          => '',
			'organization_region'        => '',
			'organization_postcode'      => '',
			'organization_country'       => '',
			'organization_legal_name'    => '',
			'organization_founding_date' => '',
			'organization_price_range'   => '',
			'organization_languages'     => '',
			'organization_area_served'   => '',
			'organization_contact_type'  => 'customer service',
			'organization_contact_url'   => '',
			'aeo_geo_enabled'            => 1,
			'entity_name'                => get_bloginfo( 'name' ),
			'entity_description'         => get_bloginfo( 'description' ),
			'entity_topics'              => '',
			'entity_same_as'             => '',
			'default_answer_summary'     => '',
			'speakable_enabled'          => 0,
			'entity_aliases'             => '',
			'entity_expertise'           => '',
			'entity_audience'            => '',
			'content_author_name'        => '',
			'content_author_url'         => '',
			'content_reviewer_name'      => '',
			'content_reviewer_url'       => '',
			'sitemap_enabled'            => 1,
			'sitemap_post_types'         => array( 'post', 'page' ),
			'sitemap_taxonomies'         => array(),
			'sitemap_users'              => 0,
			'sitemap_exclude_noindex'    => 1,
			'sitemap_excluded_ids'       => '',
			'sitemap_max_urls'           => 1000,
			'enabled_icon_categories'    => array(),
			'my_icons'                   => array(),
		);

		$saved = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $saved ) ) {
			$saved = get_option( self::LEGACY_OPTION_KEY, array() );
		}

		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Whether ARN is explicitly allowed to manage visibility features.
	 *
	 * The master switch is intentionally off for new and upgraded installs so
	 * the plugin never assumes ownership of SEO output.
	 *
	 * @return bool
	 */
	public static function visibility_engine_enabled() {
		$settings = self::get_settings();
		return ! empty( $settings['visibility_engine_enabled'] );
	}

	/** Primary product navigation used by every Site Utilities admin view. */
	private static function admin_views() {
		return array(
			'dashboard'  => array( 'slug' => 'arn-smart-site-utilities-for-elementor', 'label' => __( 'Dashboard', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'Site Utilities Dashboard', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Manage essential Elementor tools, company information, media and visibility from one workspace.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-dashboard' ),
			'company'    => array( 'slug' => 'arn-smart-site-utilities-for-elementor-company', 'label' => __( 'Company Data', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'Global Company Information', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Maintain reusable company, contact, legal and social information.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-building' ),
			'icons'      => array( 'slug' => 'arn-smart-site-utilities-for-elementor-icons', 'label' => __( 'Icon Manager', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'Icon Manager', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Control the icon libraries available to Site Utilities widgets.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-star-filled' ),
			'media'      => array( 'slug' => 'arn-smart-site-utilities-for-elementor-media', 'label' => __( 'AI Media', 'arn-smart-site-utilities-for-elementor' ), 'title' => __( 'AI Media Intelligence', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Configure providers and prepare review-first media metadata.', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'dashicons-superhero-alt' ),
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

	/** Render the shared secondary navigation used inside modular settings pages. */
	private static function render_section_tabs( $view ) {
		$groups = array(
			'company' => array(
				array( 'value' => 'company-information', 'panel' => 'arnsmesu-panel-company-information', 'label' => __( 'Company Information', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'company-legal', 'panel' => 'arnsmesu-panel-company-legal', 'label' => __( 'Legal Information', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'company-social', 'panel' => 'arnsmesu-panel-company-social', 'label' => __( 'Social Media', 'arn-smart-site-utilities-for-elementor' ) ),
			),
			'media' => array(
				array( 'value' => 'media-general', 'panel' => 'arnsmesu-media-panel-general', 'label' => __( 'General', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'media-provider', 'panel' => 'arnsmesu-media-panel-provider', 'label' => __( 'Provider & Model', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'media-keys', 'panel' => 'arnsmesu-media-panel-keys', 'label' => __( 'API Keys', 'arn-smart-site-utilities-for-elementor' ) ),
			),
			'visibility' => array(
				array( 'value' => 'visibility-seo', 'panel' => 'arnsmesu-visibility-panel-seo', 'label' => __( 'SEO & Analysis', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'visibility-sitemap', 'panel' => 'arnsmesu-visibility-panel-sitemap', 'label' => __( 'Sitemap', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'visibility-schema', 'panel' => 'arnsmesu-visibility-panel-schema', 'label' => __( 'Schema', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'value' => 'visibility-aeogeo', 'panel' => 'arnsmesu-visibility-panel-aeogeo', 'label' => __( 'AEO / GEO / AIO', 'arn-smart-site-utilities-for-elementor' ) ),
			),
		);
		if ( empty( $groups[ $view ] ) ) {
			return;
		}
		?>
		<nav class="arnsmesu-section-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'arn-smart-site-utilities-for-elementor' ); ?>" data-arnsmesu-tablist="<?php echo esc_attr( $view ); ?>">
			<?php foreach ( $groups[ $view ] as $index => $tab ) : ?>
				<button id="arnsmesu-section-tab-<?php echo esc_attr( $tab['value'] ); ?>" type="button" role="tab" aria-controls="<?php echo esc_attr( $tab['panel'] ); ?>" aria-selected="<?php echo 0 === $index ? 'true' : 'false'; ?>" tabindex="<?php echo 0 === $index ? '0' : '-1'; ?>" class="<?php echo 0 === $index ? 'is-active' : ''; ?>" data-arnsmesu-tab-value="<?php echo esc_attr( $tab['value'] ); ?>"><?php echo esc_html( $tab['label'] ); ?></button>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/** Render the compact product overview approved for the 2.9 admin shell. */
	private static function render_dashboard( $s ) {
		$active = count( array_filter( array( $s['media_intelligence_enabled'], $s['visibility_engine_enabled'] ) ) );
		$foundations = array(
			array( __( 'Company Information', 'arn-smart-site-utilities-for-elementor' ), '' !== trim( (string) $s['global_company_name'] ), self::view_url( 'company' ) ),
			array( __( 'Essential Widgets', 'arn-smart-site-utilities-for-elementor' ), true, admin_url( 'edit.php?post_type=page' ) ),
		);
		$modules = array(
			array( 'icons', 'dashicons-star-filled', __( 'Icon Manager', 'arn-smart-site-utilities-for-elementor' ), __( 'Browse and manage icon libraries.', 'arn-smart-site-utilities-for-elementor' ), true ),
			array( 'media', 'dashicons-superhero-alt', __( 'AI Media Intelligence', 'arn-smart-site-utilities-for-elementor' ), __( 'Optimize media metadata with AI.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['media_intelligence_enabled'] ) ),
			array( 'visibility', 'dashicons-chart-line', __( 'SEO & Visibility', 'arn-smart-site-utilities-for-elementor' ), __( 'Manage search and structured data.', 'arn-smart-site-utilities-for-elementor' ), ! empty( $s['visibility_engine_enabled'] ) ),
			array( 'company', 'dashicons-building', __( 'Global Company Information', 'arn-smart-site-utilities-for-elementor' ), __( 'Reuse company details site-wide.', 'arn-smart-site-utilities-for-elementor' ), '' !== trim( (string) $s['global_company_name'] ) ),
		);
		?>
		<div class="arnsmesu-dashboard">
			<div class="arnsmesu-summary-grid">
				<?php foreach ( array(
					array( 'dashicons-grid-view', '15', __( 'Widgets', 'arn-smart-site-utilities-for-elementor' ), __( 'Ready to use', 'arn-smart-site-utilities-for-elementor' ) ),
					array( 'dashicons-building', __( 'Company Data', 'arn-smart-site-utilities-for-elementor' ), __( 'Global content', 'arn-smart-site-utilities-for-elementor' ), __( 'Reusable information', 'arn-smart-site-utilities-for-elementor' ) ),
					array( 'dashicons-update', __( 'WordPress Updates', 'arn-smart-site-utilities-for-elementor' ), __( 'Repository delivery', 'arn-smart-site-utilities-for-elementor' ), __( 'No license required', 'arn-smart-site-utilities-for-elementor' ) ),
					array( 'dashicons-admin-plugins', __( 'Active Modules', 'arn-smart-site-utilities-for-elementor' ), (string) $active, __( 'Enabled systems', 'arn-smart-site-utilities-for-elementor' ) ),
				) as $card ) : ?>
				<div class="arnsmesu-summary-card"><i class="dashicons <?php echo esc_attr( $card[0] ); ?>"></i><div><strong><?php echo esc_html( $card[1] ); ?></strong><b><?php echo esc_html( $card[2] ); ?></b><small><?php echo esc_html( $card[3] ); ?></small></div></div>
				<?php endforeach; ?>
			</div>
			<div class="arnsmesu-dashboard-grid">
				<section class="arnsmesu-dashboard-card"><h2><?php esc_html_e( 'Site Foundation', 'arn-smart-site-utilities-for-elementor' ); ?></h2><div class="arnsmesu-foundation-list"><?php foreach ( $foundations as $item ) : ?><a href="<?php echo esc_url( $item[2] ); ?>"><span><?php echo esc_html( $item[0] ); ?></span><i></i><em class="<?php echo $item[1] ? 'is-complete' : ''; ?>"><?php echo $item[1] ? esc_html__( 'Complete', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Setup', 'arn-smart-site-utilities-for-elementor' ); ?></em></a><?php endforeach; ?></div></section>
				<section class="arnsmesu-dashboard-card"><h2><?php esc_html_e( 'Quick Actions', 'arn-smart-site-utilities-for-elementor' ); ?></h2><div class="arnsmesu-quick-actions"><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><i class="dashicons dashicons-welcome-widgets-menus"></i><span><?php esc_html_e( 'Open Elementor Pages', 'arn-smart-site-utilities-for-elementor' ); ?></span></a><a href="<?php echo esc_url( self::view_url( 'company' ) ); ?>"><i class="dashicons dashicons-building"></i><span><?php esc_html_e( 'Manage Company Data', 'arn-smart-site-utilities-for-elementor' ); ?></span></a><a href="<?php echo esc_url( self::view_url( 'media' ) ); ?>"><i class="dashicons dashicons-format-image"></i><span><?php esc_html_e( 'Review Media', 'arn-smart-site-utilities-for-elementor' ); ?></span></a><a href="<?php echo esc_url( self::view_url( 'visibility' ) ); ?>"><i class="dashicons dashicons-chart-line"></i><span><?php esc_html_e( 'Configure SEO', 'arn-smart-site-utilities-for-elementor' ); ?></span></a></div></section>
			</div>
			<section class="arnsmesu-dashboard-card arnsmesu-modules-card"><h2><?php esc_html_e( 'Modules', 'arn-smart-site-utilities-for-elementor' ); ?></h2><div class="arnsmesu-module-grid"><?php foreach ( $modules as $module ) : ?><article><i class="dashicons <?php echo esc_attr( $module[1] ); ?>"></i><div><strong><?php echo esc_html( $module[2] ); ?></strong><p><?php echo esc_html( $module[3] ); ?></p><span class="<?php echo $module[4] ? 'is-active' : ''; ?>"><?php echo $module[4] ? esc_html__( 'Active', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Inactive', 'arn-smart-site-utilities-for-elementor' ); ?></span></div><a href="<?php echo esc_url( self::view_url( $module[0] ) ); ?>"><?php esc_html_e( 'Manage', 'arn-smart-site-utilities-for-elementor' ); ?> <b aria-hidden="true">›</b></a></article><?php endforeach; ?></div></section>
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
								<span><strong><?php esc_html_e( 'Delete all Site Utilities data when the plugin is permanently uninstalled', 'arn-smart-site-utilities-for-elementor' ); ?></strong><small><?php esc_html_e( 'This removes only Site Utilities settings, logs and analysis metadata. WordPress deactivation alone does not trigger cleanup.', 'arn-smart-site-utilities-for-elementor' ); ?></small></span>
							</label>
							<?php submit_button( __( 'Save Uninstall Preference', 'arn-smart-site-utilities-for-elementor' ), 'secondary', 'submit', false ); ?>
						</form>
					</section>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$s = self::get_settings();
		$views = self::admin_views();
		$page_slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'arn-smart-site-utilities-for-elementor'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing.
		$view = 'dashboard';
		foreach ( $views as $candidate_key => $candidate_data ) {
			if ( $page_slug === $candidate_data['slug'] ) {
				$view = $candidate_key;
				break;
			}
		}
		if ( isset( $_GET['view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only legacy routing.
			$legacy_view = sanitize_key( wp_unslash( $_GET['view'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only legacy routing.
			$view = isset( $views[ $legacy_view ] ) ? $legacy_view : $view;
		}
		$view = isset( $views[ $view ] ) ? $view : 'dashboard';
		?>
		<div class="wrap arnsmesu-admin arnsmesu-admin--shell" data-arnsmesu-ui-version="<?php echo esc_attr( ARNSMESU_VERSION ); ?>" data-arnsmesu-view="<?php echo esc_attr( $view ); ?>">
			<header class="arnsmesu-product-header">
				<div class="arnsmesu-product-header__brand">
					<img src="<?php echo esc_url( ARNSMESU_URL . 'assets/images/vendix-logo-white.png' ); ?>" alt="<?php esc_attr_e( 'Site Utilities by ARN Smart', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<div><h1><?php echo esc_html( $views[ $view ]['title'] ); ?></h1><p><?php echo esc_html( $views[ $view ]['description'] ); ?></p></div>
				</div>
				<div class="arnsmesu-product-header__meta"><span><i class="dashicons dashicons-shield-alt" aria-hidden="true"></i><?php esc_html_e( 'Healthy', 'arn-smart-site-utilities-for-elementor' ); ?></span><span><i class="dashicons dashicons-archive" aria-hidden="true"></i>v<?php echo esc_html( ARNSMESU_VERSION ); ?></span></div>
			</header>
			<nav class="arnsmesu-product-nav" aria-label="<?php esc_attr_e( 'Site Utilities modules', 'arn-smart-site-utilities-for-elementor' ); ?>">
				<?php foreach ( $views as $view_key => $view_data ) : ?>
					<a class="<?php echo $view === $view_key ? 'is-active' : ''; ?>" href="<?php echo esc_url( self::view_url( $view_key ) ); ?>"><i class="dashicons <?php echo esc_attr( $view_data['icon'] ); ?>" aria-hidden="true"></i><span><?php echo esc_html( $view_data['label'] ); ?></span></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( 'dashboard' === $view ) { self::render_dashboard( $s ); } ?>
			<?php if ( 'settings' === $view ) { self::render_system_settings( $s ); } ?>

			<?php if ( ! in_array( $view, array( 'dashboard', 'settings' ), true ) ) : ?>
			<form method="post" action="options.php" class="arnsmesu-settings-form">
				<?php settings_fields( 'arnsmesu_settings_group' ); ?>
				<input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[_settings_scope]" value="<?php echo esc_attr( $view ); ?>">
				<?php self::render_section_tabs( $view ); ?>

				<?php if ( 'company' === $view ) : ?>
				<section id="arnsmesu-panel-company-information" role="tabpanel" aria-labelledby="arnsmesu-section-tab-company-information" class="arnsmesu-panel" data-panel="company-information" hidden>
					<h2><?php esc_html_e( 'Company Information', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Enter shared site and company details once, then reuse them anywhere with the listed shortcodes.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::text_field( 'global_site_name', __( 'Site name', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_site_name]' ); ?>
					<?php self::text_field( 'global_site_email', __( 'Site email', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_site_mail]' ); ?>
					<?php self::text_field( 'global_site_url', __( 'Site URL', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_site_link]' ); ?>
					<?php self::text_field( 'global_company_name', __( 'Company full name', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_name]' ); ?>
					<?php self::text_field( 'global_company_short_name', __( 'Company short name', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_name_short]' ); ?>
					<?php self::textarea_field( 'global_company_address', __( 'Company address', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_address]' ); ?>
					<?php self::text_field( 'global_company_phone_1', __( 'Phone 1', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_phone]' ); ?>
					<?php self::text_field( 'global_company_phone_2', __( 'Phone 2', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional. Both numbers are returned by [arnsmesu_company_phone].', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::media_field( 'global_company_logo', __( 'Company logo', 'arn-smart-site-utilities-for-elementor' ), $s, 'image' ); ?>
					<?php self::text_field( 'global_company_whatsapp', __( 'WhatsApp number', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_whatsapp]' ); ?>
					<?php self::textarea_field( 'global_company_hours', __( 'Working hours', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_hours]' ); ?>
					<?php self::text_field( 'global_company_map_url', __( 'Map URL', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_map]' ); ?>
					<div class="arnsmesu-notice">
						<p><strong><?php esc_html_e( 'Date shortcode:', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <code>[arnsmesu_current_date]</code> <?php esc_html_e( 'uses the WordPress timezone and date format.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<p><strong><?php esc_html_e( 'Universal value:', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <code>[arnsmesu_company_value field="company_name" fallback="Fallback" format="text"]</code></p>
						<p><strong><?php esc_html_e( 'Dynamic link:', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <code>[arnsmesu_company_link type="whatsapp" label="WhatsApp"]</code></p>
					</div>
				</section>

				<section id="arnsmesu-panel-company-legal" role="tabpanel" aria-labelledby="arnsmesu-section-tab-company-legal" class="arnsmesu-panel" data-panel="company-legal" hidden>
					<h2><?php esc_html_e( 'Legal Information', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Keep legal and commercial registration details available to footers, documents and dynamic content.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::text_field( 'global_company_legal_name', __( 'Legal company name', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_legal_name]' ); ?>
					<?php self::text_field( 'global_company_tax_office', __( 'Tax office', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_tax]' ); ?>
					<?php self::text_field( 'global_company_tax_number', __( 'Tax number', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Combined with the tax office in [arnsmesu_company_tax].', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'global_company_trade_registry', __( 'Trade registry number', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_trade_registry]' ); ?>
					<?php self::text_field( 'global_company_mersis_number', __( 'MERSIS / company registry ID', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_mersis]' ); ?>
					<?php self::text_field( 'global_company_chamber_number', __( 'Chamber registration number', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_chamber]' ); ?>
				</section>

				<section id="arnsmesu-panel-company-social" role="tabpanel" aria-labelledby="arnsmesu-section-tab-company-social" class="arnsmesu-panel" data-panel="company-social" hidden>
					<h2><?php esc_html_e( 'Social Media', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Manage the official social profile URLs reused by Site Utilities widgets, templates and structured company content.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php foreach ( array( 'facebook', 'instagram', 'linkedin', 'x', 'youtube', 'tiktok' ) as $network ) : ?>
						<?php self::text_field( 'global_social_' . $network, ucfirst( $network ), $s, '[arnsmesu_company_social network="' . $network . '"]' ); ?>
					<?php endforeach; ?>
				</section>
				<?php endif; ?>

				<?php if ( 'icons' === $view ) : ?>
				<section id="arnsmesu-panel-icons" role="tabpanel" aria-labelledby="arnsmesu-tab-icons" class="arnsmesu-panel" data-panel="icons" hidden>
					<div class="arnsmesu-icon-manager" data-arnsmesu-icon-manager>
						<div class="arnsmesu-icon-manager__header">
							<div><h2><?php esc_html_e( 'ARN Smart Icon Manager', 'arn-smart-site-utilities-for-elementor' ); ?></h2><p class="description"><?php esc_html_e( 'Start with the curated default selection. Add only the individual icons or complete categories this website needs.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
							<div class="arnsmesu-icon-manager__total"><strong data-arnsmesu-active-count>0</strong><span><?php esc_html_e( 'active icons', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
						</div>
						<div class="arnsmesu-icon-manager__summary">
							<div><strong data-arnsmesu-default-count>0</strong><span><?php esc_html_e( 'Default icons', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
							<div><strong data-arnsmesu-my-count><?php echo esc_html( count( (array) $s['my_icons'] ) ); ?></strong><span><?php esc_html_e( 'My Icons', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
							<div><strong data-arnsmesu-category-count><?php echo esc_html( count( (array) $s['enabled_icon_categories'] ) ); ?></strong><span><?php esc_html_e( 'Enabled categories', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
						</div>
						<div data-arnsmesu-my-inputs><?php foreach ( (array) $s['my_icons'] as $icon_id ) : ?><input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[my_icons][]" value="<?php echo esc_attr( $icon_id ); ?>"><?php endforeach; ?></div>
						<div class="arnsmesu-icon-manager__tools">
							<input type="search" class="regular-text" placeholder="<?php esc_attr_e( 'Search categories or icons…', 'arn-smart-site-utilities-for-elementor' ); ?>" data-arnsmesu-icon-search>
							<select data-arnsmesu-category-select><option value=""><?php esc_html_e( 'Choose a category', 'arn-smart-site-utilities-for-elementor' ); ?></option></select>
							<button type="button" class="button" data-arnsmesu-clear-my><?php esc_html_e( 'Clear My Icons', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						</div>
						<div class="arnsmesu-icon-manager__body">
							<div class="arnsmesu-icon-categories" data-arnsmesu-categories aria-live="polite"></div>
							<div class="arnsmesu-icon-browser">
								<div class="arnsmesu-icon-browser__heading"><div><h3 data-arnsmesu-browser-title><?php esc_html_e( 'Select a category', 'arn-smart-site-utilities-for-elementor' ); ?></h3><p data-arnsmesu-browser-help><?php esc_html_e( 'Open a category to choose individual icons.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div><button type="button" class="button button-primary" data-arnsmesu-add-visible disabled><?php esc_html_e( 'Add Selected to My Icons', 'arn-smart-site-utilities-for-elementor' ); ?></button></div>
								<div class="arnsmesu-icon-grid" data-arnsmesu-icon-grid></div>
								<div class="arnsmesu-icon-pagination" data-arnsmesu-icon-pagination hidden><span data-arnsmesu-icon-page-status></span></div>
							</div>
						</div>
						<p class="description arnsmesu-icon-manager__footnote"><?php esc_html_e( 'Disabling a category only removes it from new selections. Icons already saved in Elementor content continue to render.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
				</section>
				<?php endif; ?>

				<?php if ( 'visibility' === $view ) : ?>
				<section id="arnsmesu-panel-visibility" class="arnsmesu-panel arnsmesu-engine<?php echo ! empty( $s['visibility_engine_enabled'] ) ? ' is-engine-enabled' : ''; ?>" data-arnsmesu-engine hidden>
					<div class="arnsmesu-engine__header">
						<div>
							<h2><?php esc_html_e( 'ARN Smart SEO & Visibility Engine', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'ARN produces no SEO metadata, Schema, analysis or sitemap changes until you explicitly enable this engine. AI Media has its own switch and can run independently.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						</div>
						<span class="arnsmesu-engine__status" data-arnsmesu-engine-status data-enabled-label="<?php esc_attr_e( 'Enabled', 'arn-smart-site-utilities-for-elementor' ); ?>" data-disabled-label="<?php esc_attr_e( 'Disabled', 'arn-smart-site-utilities-for-elementor' ); ?>"><?php echo ! empty( $s['visibility_engine_enabled'] ) ? esc_html__( 'Enabled', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Disabled', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					</div>
					<div class="arnsmesu-engine__master arnsmesu-toggle-field">
						<label for="arnsmesu-visibility-engine-enabled">
							<input id="arnsmesu-visibility-engine-enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[visibility_engine_enabled]" value="1" <?php checked( ! empty( $s['visibility_engine_enabled'] ) ); ?> data-arnsmesu-engine-toggle>
							<span><strong><?php esc_html_e( 'Enable ARN Smart SEO & Visibility Engine', 'arn-smart-site-utilities-for-elementor' ); ?></strong><small><?php esc_html_e( 'Turn this on only when ARN Smart Site Utilities for Elementor will manage the site’s visibility layer.', 'arn-smart-site-utilities-for-elementor' ); ?></small></span>
						</label>
					</div>
					<?php if ( ARNSMESU_Sitemap::external_seo_active() ) : ?>
						<div class="arnsmesu-notice arnsmesu-notice--warning"><p><strong><?php esc_html_e( 'Another SEO plugin is active.', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <?php esc_html_e( 'ARN will continue suppressing duplicate metadata, Schema and sitemap control even if this engine is enabled.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
					<?php endif; ?>

					<fieldset class="arnsmesu-engine__settings" data-arnsmesu-engine-settings>
						<legend class="screen-reader-text"><?php esc_html_e( 'SEO and visibility settings', 'arn-smart-site-utilities-for-elementor' ); ?></legend>

						<section id="arnsmesu-visibility-panel-seo" role="tabpanel" aria-labelledby="arnsmesu-section-tab-visibility-seo" class="arnsmesu-subpanel is-active">
					<h2><?php esc_html_e( 'SEO Settings', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<?php self::toggle( 'seo_enabled', __( 'Enable ARN SEO output', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'analysis_enabled', __( 'Enable SEO / GEO / AIO readiness scoring', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'social_meta_enabled', __( 'Output Open Graph and X/Twitter metadata', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php /* translators: %title% and %sitename% are literal template tokens entered by the user. */ ?>
					<?php self::text_field( 'default_meta_title', __( 'Default title template', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Use %title% and %sitename%. Leave empty for WordPress defaults.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'default_meta_description', __( 'Default meta description', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::media_field( 'default_social_image', __( 'Default social sharing image', 'arn-smart-site-utilities-for-elementor' ), $s, 'image' ); ?>
					<?php self::text_field( 'twitter_site', __( 'X/Twitter site account', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Example: @arnsmart', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<div class="arnsmesu-field">
						<label for="arnsmesu-default-robots"><?php esc_html_e( 'Default robots', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<select id="arnsmesu-default-robots" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_robots]">
							<?php foreach ( array( 'index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow' ) as $robots ) : ?>
								<option value="<?php echo esc_attr( $robots ); ?>" <?php selected( $s['default_robots'], $robots ); ?>><?php echo esc_html( $robots ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="arnsmesu-notice">
						<p><?php esc_html_e( 'Each page and post also receives an ARN SEO panel for custom title, description, canonical URL and robots directives.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
						</section>

						<section id="arnsmesu-visibility-panel-sitemap" role="tabpanel" aria-labelledby="arnsmesu-section-tab-visibility-sitemap" class="arnsmesu-subpanel" hidden>
					<h2><?php esc_html_e( 'Clean XML Sitemap', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Nothing enters the sitemap merely because a plugin registered a public post type. Select each real content source deliberately.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::toggle( 'sitemap_enabled', __( 'Enable ARN-controlled WordPress sitemap', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'sitemap_exclude_noindex', __( 'Automatically exclude noindex content', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'sitemap_users', __( 'Include author archives', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<div class="arnsmesu-field">
						<label><strong><?php esc_html_e( 'Content types included', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
						<div class="arnsmesu-check-grid">
						<?php foreach ( ARNSMESU_Sitemap::eligible_post_types() as $type => $object ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[sitemap_post_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, (array) $s['sitemap_post_types'], true ) ); ?>> <span><?php echo esc_html( $object->labels->name ); ?> <code><?php echo esc_html( $type ); ?></code></span></label>
						<?php endforeach; ?>
						</div>
					</div>
					<div class="arnsmesu-field">
						<label><strong><?php esc_html_e( 'Taxonomy archives included', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
						<div class="arnsmesu-check-grid">
						<?php foreach ( ARNSMESU_Sitemap::eligible_taxonomies() as $taxonomy => $object ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[sitemap_taxonomies][]" value="<?php echo esc_attr( $taxonomy ); ?>" <?php checked( in_array( $taxonomy, (array) $s['sitemap_taxonomies'], true ) ); ?>> <span><?php echo esc_html( $object->labels->name ); ?> <code><?php echo esc_html( $taxonomy ); ?></code></span></label>
						<?php endforeach; ?>
						</div>
					</div>
					<?php self::text_field( 'sitemap_excluded_ids', __( 'Excluded content IDs', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Comma-separated IDs. Password-protected content and builder templates are always excluded.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<div class="arnsmesu-field"><label for="arnsmesu-sitemap-max-urls"><?php esc_html_e( 'Maximum URLs per sitemap part', 'arn-smart-site-utilities-for-elementor' ); ?></label><input id="arnsmesu-sitemap-max-urls" type="number" min="100" max="2000" step="100" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[sitemap_max_urls]" value="<?php echo esc_attr( $s['sitemap_max_urls'] ); ?>"></div>
					<div class="arnsmesu-notice"><p><strong><?php esc_html_e( 'Sitemap URL:', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <code><?php echo esc_html( home_url( '/wp-sitemap.xml' ) ); ?></code></p><?php if ( ARNSMESU_Sitemap::external_seo_active() ) : ?><p><?php esc_html_e( 'Another SEO system is active. ARN keeps its analyzer available but does not take over that plugin’s sitemap output.', 'arn-smart-site-utilities-for-elementor' ); ?></p><?php endif; ?></div>
						</section>

						<section id="arnsmesu-visibility-panel-schema" role="tabpanel" aria-labelledby="arnsmesu-section-tab-visibility-schema" class="arnsmesu-subpanel" hidden>
					<h2><?php esc_html_e( 'Schema Settings', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<?php self::toggle( 'schema_enabled', __( 'Enable JSON-LD schema', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'website_schema_enabled', __( 'Output WebSite schema', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'breadcrumb_schema_enabled', __( 'Output breadcrumb schema', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_name', __( 'Organization name', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use Global Company Information.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_legal_name', __( 'Legal name', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_url', __( 'Organization URL', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use the global site URL.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::media_field( 'organization_logo', __( 'Organization logo', 'arn-smart-site-utilities-for-elementor' ), $s, 'image' ); ?>
					<?php self::text_field( 'organization_type', __( 'Schema type', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Examples: Organization, LocalBusiness, Corporation.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_phone', __( 'Phone', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use Phone 1.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_email', __( 'Email', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use the global site email.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_address', __( 'Street address', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use the global company address.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_city', __( 'City', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_region', __( 'Region', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_postcode', __( 'Postcode', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_country', __( 'Country code', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Example: SA, TR, GB.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_founding_date', __( 'Founding date', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Use YYYY or YYYY-MM-DD.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_price_range', __( 'Price range', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Useful for LocalBusiness, for example $$ or SAR 500–5000.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'organization_languages', __( 'Languages', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'One language or code per line.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'organization_area_served', __( 'Areas served', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'One city, region or country per line.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_contact_type', __( 'Contact point type', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_contact_url', __( 'Contact page URL', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
						</section>

							<section id="arnsmesu-visibility-panel-aeogeo" role="tabpanel" aria-labelledby="arnsmesu-section-tab-visibility-aeogeo" class="arnsmesu-subpanel" hidden>
					<h2><?php esc_html_e( 'AEO / GEO / AIO Foundations', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<?php self::toggle( 'aeo_geo_enabled', __( 'Enable entity and answer metadata', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'speakable_enabled', __( 'Add speakable selectors to eligible pages', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<p class="description"><?php esc_html_e( 'Speakable remains opt-in and is only emitted for article content with a visible ARN answer summary.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::text_field( 'entity_name', __( 'Primary entity name', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::textarea_field( 'entity_description', __( 'Primary entity description', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::textarea_field( 'entity_topics', __( 'Core topics', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'One topic per line.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'entity_same_as', __( 'Authority and social URLs', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'One full URL per line.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'entity_aliases', __( 'Entity aliases', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'One recognized alternate name per line.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'entity_expertise', __( 'Expertise and known-for topics', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'One specific topic per line.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'entity_audience', __( 'Primary audiences', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'One audience per line.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'default_answer_summary', __( 'Default concise answer summary', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'A short, factual summary that can be reused when a page has no custom answer block.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'content_author_name', __( 'Default expert author', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'content_author_url', __( 'Default author profile URL', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'content_reviewer_name', __( 'Default reviewer', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'content_reviewer_url', __( 'Default reviewer profile URL', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<div class="arnsmesu-notice">
						<p><?php esc_html_e( 'Pages receive fields for a concise answer, primary entity and supporting topics. These values are connected to JSON-LD output without pretending to be a complete AI ranking system.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
							</section>
						</fieldset>
				</section>
				<?php endif; ?>

				<?php if ( 'media' === $view ) : ?>
				<section id="arnsmesu-panel-media" class="arnsmesu-panel arnsmesu-standalone-media" hidden>
					<h2><?php esc_html_e( 'AI Media Intelligence', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Generate contextual filename, title, slug and image alt previews. Physical file changes always use a reversible transaction.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<section id="arnsmesu-media-panel-general" role="tabpanel" aria-labelledby="arnsmesu-section-tab-media-general" class="arnsmesu-subpanel is-active">
					<?php self::toggle( 'media_intelligence_enabled', __( 'Enable Media Intelligence admin and processing hooks', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'media_auto_alt_enabled', __( 'Automatically prepare missing alt text for new images', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<div class="arnsmesu-notice"><p><?php esc_html_e( 'Automatic alt remains review-first: decorative images are skipped and low-confidence suggestions stay in the review queue.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
					</section>
					<section id="arnsmesu-media-panel-provider" role="tabpanel" aria-labelledby="arnsmesu-section-tab-media-provider" class="arnsmesu-subpanel" hidden>
					<?php
					self::radio_field(
						'media_ai_engine',
						__( 'AI engine', 'arn-smart-site-utilities-for-elementor' ),
						$s,
						array(
							'wordpress' => __( 'WordPress AI — Use an AI provider connected through Settings → Connectors. Currently supported providers include OpenAI, Anthropic Claude, and Google Gemini.', 'arn-smart-site-utilities-for-elementor' ),
							'vendix'    => __( 'Vendix AI — Configure an AI provider directly in Vendix. Supports OpenAI, Anthropic Claude, Google Gemini, xAI Grok, Mistral, DeepSeek, and OpenAI-compatible or self-hosted endpoints.', 'arn-smart-site-utilities-for-elementor' ),
						),
						__( 'Either choice keeps media metadata suggestions review-first; nothing is written to a file or attachment without your confirmation.', 'arn-smart-site-utilities-for-elementor' )
					);
					?>
					<div class="arnsmesu-notice" data-arnsmesu-media-engine-panel="wordpress" <?php echo ( 'wordpress' !== $s['media_ai_engine'] ) ? 'hidden' : ''; ?>>
						<p>
						<?php
						if ( function_exists( 'wp_ai_client_prompt' ) ) {
							echo wp_kses_post(
								sprintf(
									/* translators: %s: "Settings → Connectors" admin link. */
									__( 'Suggestions will use the provider connected under %s. This plugin does not ask for or store an API key for this option.', 'arn-smart-site-utilities-for-elementor' ),
									'<a href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">' . esc_html__( 'Settings → Connectors', 'arn-smart-site-utilities-for-elementor' ) . '</a>'
								)
							);
						} else {
							esc_html_e( 'WordPress AI requires WordPress 7.0 or later with a connected provider. Update WordPress, or choose Vendix AI to keep using a directly configured provider.', 'arn-smart-site-utilities-for-elementor' );
						}
						?>
						</p>
					</div>
					<div data-arnsmesu-media-engine-panel="vendix" <?php echo ( 'vendix' !== $s['media_ai_engine'] ) ? 'hidden' : ''; ?>>
					<div class="arnsmesu-field"><label for="arnsmesu-media-provider"><?php esc_html_e( 'AI provider', 'arn-smart-site-utilities-for-elementor' ); ?></label><select id="arnsmesu-media-provider" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[media_ai_provider]"><?php foreach ( ARNSMESU_AI_Media::providers() as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s['media_ai_provider'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></div>
					<?php self::text_field( 'media_ai_model', __( 'Provider model ID', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Required. Enter a current model ID from the selected provider. Image input is used only by compatible models.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'media_ai_endpoint', __( 'Self-hosted / compatible endpoint', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Required only for the compatible provider. Use a complete HTTPS chat-completions endpoint.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					</div>
					</section>
					<section id="arnsmesu-media-panel-keys" role="tabpanel" aria-labelledby="arnsmesu-section-tab-media-keys" class="arnsmesu-subpanel" hidden>
					<div class="arnsmesu-notice" data-arnsmesu-media-engine-panel="wordpress" <?php echo ( 'wordpress' !== $s['media_ai_engine'] ) ? 'hidden' : ''; ?>>
						<p><?php esc_html_e( 'Not used while WordPress AI is selected — keys are managed in Settings → Connectors instead.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
					<div data-arnsmesu-media-engine-panel="vendix" <?php echo ( 'vendix' !== $s['media_ai_engine'] ) ? 'hidden' : ''; ?>>
					<h3><?php esc_html_e( 'BYOK API keys', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
					<p class="description"><?php esc_html_e( 'wp-config.php constants take priority. Stored keys are masked and are never sent to browser scripts.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::password_field( 'media_openai_api_key', 'OpenAI', $s ); ?>
					<?php self::password_field( 'media_anthropic_api_key', 'Anthropic', $s ); ?>
					<?php self::password_field( 'media_gemini_api_key', 'Google Gemini', $s ); ?>
					<?php self::password_field( 'media_xai_api_key', 'xAI', $s ); ?>
					<?php self::password_field( 'media_mistral_api_key', 'Mistral', $s ); ?>
					<?php self::password_field( 'media_deepseek_api_key', 'DeepSeek', $s ); ?>
					<?php self::password_field( 'media_compatible_api_key', __( 'Compatible endpoint', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<div class="arnsmesu-notice"><p><?php esc_html_e( 'A configured provider and model are required. Keys remain server-side and are never exposed to browser scripts.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
					</div>
				</section>
				</section>
				<?php endif; ?>

				<?php submit_button( __( 'Save Site Utilities Settings', 'arn-smart-site-utilities-for-elementor' ) ); ?>
			</form>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function toggle( $key, $label, $settings ) {
		?>
		<div class="arnsmesu-field arnsmesu-toggle-field">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?>>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
		</div>
		<?php
	}

	private static function radio_field( $key, $label, $settings, $options, $help = '' ) {
		?>
		<div class="arnsmesu-field arnsmesu-radio-field">
			<p><span class="arnsmesu-field-label"><?php echo esc_html( $label ); ?></span></p>
			<?php foreach ( $options as $value => $option_label ) : ?>
				<label class="arnsmesu-radio-option">
					<input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" data-arnsmesu-media-engine-radio <?php checked( $settings[ $key ], $value ); ?>>
					<span><?php echo esc_html( $option_label ); ?></span>
				</label>
			<?php endforeach; ?>
			<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
		</div>
		<?php
	}

	private static function text_field( $key, $label, $settings, $help = '' ) {
		$type = false !== strpos( $key, 'email' ) ? 'email' : ( false !== strpos( $key, 'url' ) ? 'url' : 'text' );
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input id="arnsmesu-<?php echo esc_attr( $key ); ?>" type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>">
			<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
		</div>
		<?php
	}

	private static function number_field( $key, $label, $settings, $min, $max ) {
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input id="arnsmesu-<?php echo esc_attr( $key ); ?>" type="number" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>">
		</div>
		<?php
	}

	private static function password_field( $key, $label, $settings ) {
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input id="arnsmesu-<?php echo esc_attr( $key ); ?>" type="password" autocomplete="new-password" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="" placeholder="<?php echo ! empty( $settings[ $key ] ) ? esc_attr__( 'Saved — enter a new key to replace', 'arn-smart-site-utilities-for-elementor' ) : esc_attr__( 'Not configured', 'arn-smart-site-utilities-for-elementor' ); ?>">
		</div>
		<?php
	}

	private static function textarea_field( $key, $label, $settings, $help = '' ) {
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<textarea id="arnsmesu-<?php echo esc_attr( $key ); ?>" rows="5" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( $settings[ $key ] ); ?></textarea>
			<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
		</div>
		<?php
	}


	private static function media_field( $key, $label, $settings, $type ) {
		?>
		<div class="arnsmesu-field arnsmesu-media-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="arnsmesu-media-row">
				<input id="arnsmesu-<?php echo esc_attr( $key ); ?>" type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>">
				<button type="button" class="button arnsmesu-media-button" data-target="arnsmesu-<?php echo esc_attr( $key ); ?>" data-type="<?php echo esc_attr( $type ); ?>"><?php esc_html_e( 'Choose Media', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" class="button arnsmesu-media-clear" data-target="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Clear', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</div>
		</div>
		<?php
	}
}
