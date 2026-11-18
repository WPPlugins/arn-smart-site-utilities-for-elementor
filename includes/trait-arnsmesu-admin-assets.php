<?php
/**
 * Assets of the Site Utilities settings screens and of the post editor (VDX-F-019, as
 * VDX-P-119 in Vendix): the admin styles and scripts and their localized data.
 * ARNSMESU_Admin uses this trait; init() hooks enqueue_assets() to admin_enqueue_scripts.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ARNSMESU_Admin_Assets {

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
			$interactive_pages = array( 'arn-smart-site-utilities-for-elementor-company', 'arn-smart-site-utilities-for-elementor-design', 'arn-smart-site-utilities-for-elementor-icons', 'arn-smart-site-utilities-for-elementor-smart-features', 'arn-smart-site-utilities-for-elementor-woocommerce', 'arn-smart-site-utilities-for-elementor-media', 'arn-smart-site-utilities-for-elementor-visibility', 'arn-smart-site-utilities-for-elementor-settings' );
			$uses_media_library = in_array( $page_slug, array( 'arn-smart-site-utilities-for-elementor-company', 'arn-smart-site-utilities-for-elementor-smart-features', 'arn-smart-site-utilities-for-elementor-visibility' ), true );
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
				wp_localize_script(
					'arnsmesu-admin',
					'arnsmesuAdmin',
					array(
						'text' => array(
							'chooseImage'  => __( 'Choose Image', 'arn-smart-site-utilities-for-elementor' ),
							'chooseVideo'  => __( 'Choose Video', 'arn-smart-site-utilities-for-elementor' ),
							'useFile'      => __( 'Use this file', 'arn-smart-site-utilities-for-elementor' ),
							'defaultIcons' => __( 'Default Icons', 'arn-smart-site-utilities-for-elementor' ),
							/* translators: %s: number of the default icons. */
							'defaultCount' => __( 'Default Icons (%s)', 'arn-smart-site-utilities-for-elementor' ),
							/* translators: %s: number of icons. */
							'iconCount'    => __( '%s icons', 'arn-smart-site-utilities-for-elementor' ),
							/* translators: %s: number of icons. */
							'defaultHelp'  => __( '%s icons — included by default.', 'arn-smart-site-utilities-for-elementor' ),
							/* translators: %s: number of icons. */
							'categoryHelp' => __( '%s icons — select only what this website needs.', 'arn-smart-site-utilities-for-elementor' ),
							/* translators: 1: number of icons shown, 2: number of matching icons. */
							'showing'      => __( 'Showing %1$s of %2$s icons — scroll to load more', 'arn-smart-site-utilities-for-elementor' ),
							'noMatch'      => __( 'No matching icons', 'arn-smart-site-utilities-for-elementor' ),
							'loadingPack'  => __( 'Loading icon pack…', 'arn-smart-site-utilities-for-elementor' ),
							'packFailed'   => __( 'The icon pack could not be loaded.', 'arn-smart-site-utilities-for-elementor' ),
							'catalogFailed' => __( 'The icon catalog could not be loaded.', 'arn-smart-site-utilities-for-elementor' ),
						),
					)
				);
			}
			if ( 'arn-smart-site-utilities-for-elementor-smart-features' === $page_slug && ARNSMESU_Search_Replace::user_allowed() ) {
				wp_enqueue_style( 'arnsmesu-tools', ARNSMESU_URL . 'assets/css/tools.css', array(), ARNSMESU_VERSION );
				wp_enqueue_script( 'arnsmesu-search-replace', ARNSMESU_URL . 'assets/js/search-replace.js', array(), ARNSMESU_VERSION, true );
				wp_localize_script( 'arnsmesu-search-replace', 'arnsmesuSearchReplace', ARNSMESU_Search_Replace::script_data() );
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
					'stale'     => __( 'Save or update the page to refresh the complete server-side score.', 'arn-smart-site-utilities-for-elementor' ),
				),
			) );
		}
	}
}
