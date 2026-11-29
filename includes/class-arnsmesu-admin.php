<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-arnsmesu-admin-fields.php';
require_once __DIR__ . '/trait-arnsmesu-admin-assets.php';
require_once __DIR__ . '/trait-arnsmesu-admin-navigation.php';
require_once __DIR__ . '/trait-arnsmesu-admin-screens.php';
require_once __DIR__ . '/trait-arnsmesu-admin-sanitize.php';

final class ARNSMESU_Admin {

	use ARNSMESU_Admin_Fields;
	use ARNSMESU_Admin_Assets;
	use ARNSMESU_Admin_Navigation;
	use ARNSMESU_Admin_Screens;
	use ARNSMESU_Admin_Sanitize;

	const OPTION_KEY = 'arnsmesu_settings';
	const VERSION_OPTION_KEY = 'arnsmesu_version';
	const LEGACY_OPTION_KEY = 'arnsmesu_settings';
	const LEGACY_VERSION_OPTION_KEY = 'arnsmesu_version';
	const UNINSTALL_OPTION_KEY = 'arnsmesu_delete_data_on_uninstall';

	/**
	 * Modules of the 4.0.0 site types, each in its own folder includes/<key>/: settings key => main class.
	 * The same keys and folder files as ARNMRTVNDX_Settings::SITE_MODULES of ARN Smart Vendix:
	 * - class-files.php returns its class map (class => file under includes/, inside its own folder);
	 * - the main class has default_settings() and boot( $settings ), called on every request from
	 *   ARNSMESU_Plugin::init_conditional_modules(); boot() asks ARNSMESU_Pro_Handover::handles( <key> )
	 *   itself (the key is a handover area too) and, with the module off, registers only what must stay;
	 *   optional register_widgets( $widgets_manager ) and widget_count() for its Elementor widgets;
	 * - the class <main class>_Admin has sanitize( $raw, $previous ) (the submitted value of its key or
	 *   null when the save did not carry it, and the stored value) and tab_label() (its tab under
	 *   Smart Features, "smart-features-<key>");
	 * - views/panel.php draws that tab's panel (ARNSMESU_Tool_UI::panel_open( 'smart-features-<key>', ... ));
	 * - uninstall-list.php lists its jobs (stopped on deactivation too) and what uninstall removes.
	 * A module whose folder is missing is left out everywhere.
	 * In stage order: 4.0.0-b listings, -c bookings, -e events, donations, memberships and education,
	 * -f dining, -g commerce.
	 */
	const SITE_MODULES = array(
		'listings'    => 'ARNSMESU_Listings',
		'bookings'    => 'ARNSMESU_Bookings',
		'events'      => 'ARNSMESU_Events',
		'donations'   => 'ARNSMESU_Donations',
		'memberships' => 'ARNSMESU_Memberships',
		'education'   => 'ARNSMESU_Education',
		'dining'      => 'ARNSMESU_Dining',
		'commerce'    => 'ARNSMESU_Commerce',
	);

	/**
	 * Shared folders under includes/ that are not site-type modules but bring their classes the same way
	 * (includes/<folder>/class-files.php, class => file under includes/<folder>/): the demo installer of
	 * the setup wizard, which the site types share (4.0.0-b), and the QR tickets, scanner and entry log
	 * (gate, 4.0.0-e). A folder has no settings key and no tab; its uninstall-list.php (same format as a
	 * module's) is read on deactivation (its jobs) and on uninstall. A missing folder adds nothing.
	 */
	const CLASS_FOLDERS = array( 'setup-demo', 'gate' );

	/** @var array|null The site-type modules found in this copy (see site_modules()). */
	private static $site_modules = null;

	/** @var array|null The class map of those modules (see site_module_class_files()). */
	private static $site_module_files = null;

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
		// Before 1.3.0 automatic alt text never ran while no AI provider was chosen. The AI connection
		// now moves to ARN Free AI (WordPress AI included), so the switch is turned off once instead of
		// new uploads starting to go to an AI provider on their own; the administrator can turn it on again.
		// This runs on admin_init priority 1, before ARN Free AI removes the old provider setting.
		$old_provider = (string) ( $settings['media_ai_provider'] ?? '' );
		if ( version_compare( $installed_version, '1.3.0', '<' ) && ! empty( $settings['media_auto_alt_enabled'] ) && in_array( $old_provider, array( '', 'none' ), true ) ) {
			$settings['media_auto_alt_enabled'] = 0;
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

		// Elementor keeps the CSS it generated from widget controls, and the HTML of
		// cache-safe elements, until a page is saved. A release may change control
		// defaults, selectors or icon markup, so the stored copies are rebuilt on the
		// next view, as Elementor does after its own updates.
		if ( did_action( 'elementor/loaded' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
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

	/**
	 * sanitize_text_field() (or sanitize_textarea_field() for several lines) for free text,
	 * keeping percent signs: WordPress removes every "%" followed by two hex digits, which
	 * turns "%50 indirim" into "indirim" and "%100 pamuk" into "0 pamuk".
	 *
	 * @param mixed $value     Submitted value; anything but one text gives ''.
	 * @param bool  $multiline Keep line breaks.
	 * @return string
	 */
	public static function clean_text( $value, $multiline = false ) {
		$marker = "\u{E000}";
		$text   = str_replace( array( $marker, '%' ), array( '', $marker ), is_scalar( $value ) ? (string) $value : '' );
		$text   = $multiline ? sanitize_textarea_field( $text ) : sanitize_text_field( $text );
		return str_replace( $marker, '%', $text );
	}

	/**
	 * Takes a short lock: one row of the options table that a single INSERT IGNORE adds, as
	 * WP_Upgrader::create_lock() does (add_option() would let two requests both "add" it). A lock
	 * older than $seconds was left by a broken request and is taken over.
	 *
	 * @param string $name    Option name of the lock.
	 * @param int    $seconds Life of the lock.
	 * @return bool Whether this request holds the lock now.
	 */
	public static function take_row_lock( $name, $seconds ) {
		global $wpdb;
		for ( $attempt = 0; $attempt < 2; $attempt++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic lock row; the options cache would hide another request's row.
			if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$wpdb->options` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'no' )", $name, (string) time() ) ) ) {
				return true;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The age of the other request's lock row.
			$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `$wpdb->options` WHERE option_name = %s", $name ) );
			if ( $since > time() - (int) $seconds ) {
				return false;
			}
			// A stale lock goes only while it still holds the time read above, so two requests never both take it over.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The stale lock row.
			$wpdb->query( $wpdb->prepare( "DELETE FROM `$wpdb->options` WHERE option_name = %s AND option_value = %s", $name, (string) $since ) );
		}
		return false;
	}

	/**
	 * Takes a lock of take_row_lock(), waiting up to two seconds (20 × 100 ms) while another
	 * request holds it: requests sent at the same moment then go one after the other instead
	 * of failing.
	 *
	 * @param string $name    Option name of the lock.
	 * @param int    $seconds Life of the lock.
	 * @return bool Whether this request holds the lock now.
	 */
	public static function wait_row_lock( $name, $seconds ) {
		$held = self::take_row_lock( $name, $seconds );
		for ( $wait = 0; $wait < 20 && ! $held; $wait++ ) {
			usleep( 100000 );
			$held = self::take_row_lock( $name, $seconds );
		}
		return $held;
	}

	/**
	 * Gives a lock of take_row_lock() back.
	 *
	 * @param string $name Option name of the lock.
	 */
	public static function release_row_lock( $name ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock row of take_row_lock().
		$wpdb->query( $wpdb->prepare( "DELETE FROM `$wpdb->options` WHERE option_name = %s", $name ) );
		wp_cache_delete( $name, 'options' );
	}

	/**
	 * Get settings with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		// The defaults come from the settings schema (settings_schema()). A module that keeps its
		// settings under one key gives its own (the row's "module"); the Design System's come last.
		$defaults = array();
		foreach ( self::settings_schema() as $key => $field ) {
			$defaults[ $key ] = $field['default'];
			if ( isset( $field['module'] ) ) {
				$module_class     = $field['module'];
				$defaults[ $key ] = $module_class::default_settings();
			}
		}
		$defaults = array_merge( $defaults, ARNSMESU_Design_System::default_settings() );

		$saved = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $saved ) ) {
			$saved = get_option( self::LEGACY_OPTION_KEY, array() );
		}

		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * The settings schema: every key that has a default in get_settings() before the Design
	 * System's own (ARNSMESU_Design_System::default_settings()), in its order there, with that
	 * default and its field type. The type tells sanitize_settings() (ARNSMESU_Admin_Sanitize)
	 * how to clean a submitted value:
	 * - checkbox: 0 or 1;
	 * - text, textarea, url, email: sanitize_text_field(), sanitize_textarea_field(),
	 *   esc_url_raw(), sanitize_email(); some keys have a further rule there;
	 * - custom: a rule of its own there (lists, module settings).
	 * A row with a "module" class takes its default from that class's default_settings()
	 * (see get_settings()). The Design System cleans its own settings
	 * (ARNSMESU_Design_System::sanitize_settings()). The keys each settings page saves are
	 * listed in settings_scope_keys(). Defaults that depend on the site or the language are
	 * read on every call. The same table as ARNMRTVNDX_Settings::settings_schema() of ARN Smart
	 * Vendix (VDX-P-119 A6), with the keys of this edition.
	 *
	 * @return array<string,array> Setting key => array( 'type' => ..., 'default' => ... [, 'module' => class name] ).
	 */
	protected static function settings_schema() {
		return array(
			'global_site_name'                        => array( 'type' => 'text', 'default' => get_bloginfo( 'name' ) ),
			// Public company email, shown to visitors: empty until set, never the WordPress admin email.
			'global_site_email'                       => array( 'type' => 'email', 'default' => '' ),
			'global_site_url'                         => array( 'type' => 'url', 'default' => home_url( '/' ) ),
			'global_company_name'                     => array( 'type' => 'text', 'default' => '' ),
			'global_company_short_name'               => array( 'type' => 'text', 'default' => '' ),
			'global_company_address'                  => array( 'type' => 'textarea', 'default' => '' ),
			'global_company_phone_1'                  => array( 'type' => 'text', 'default' => '' ),
			'global_company_phone_2'                  => array( 'type' => 'text', 'default' => '' ),
			'global_company_logo'                     => array( 'type' => 'url', 'default' => '' ),
			'global_company_whatsapp'                 => array( 'type' => 'text', 'default' => '' ),
			'global_company_hours'                    => array( 'type' => 'textarea', 'default' => '' ),
			'global_company_map_url'                  => array( 'type' => 'url', 'default' => '' ),
			'global_company_legal_name'               => array( 'type' => 'text', 'default' => '' ),
			'global_company_trade_registry'           => array( 'type' => 'text', 'default' => '' ),
			'global_company_mersis_number'            => array( 'type' => 'text', 'default' => '' ),
			'global_company_chamber_number'           => array( 'type' => 'text', 'default' => '' ),
			'global_social_facebook'                  => array( 'type' => 'url', 'default' => '' ),
			'global_social_instagram'                 => array( 'type' => 'url', 'default' => '' ),
			'global_social_linkedin'                  => array( 'type' => 'url', 'default' => '' ),
			'global_social_x'                         => array( 'type' => 'url', 'default' => '' ),
			'global_social_youtube'                   => array( 'type' => 'url', 'default' => '' ),
			'global_social_tiktok'                    => array( 'type' => 'url', 'default' => '' ),
			'global_company_tax_office'               => array( 'type' => 'text', 'default' => '' ),
			'global_company_tax_number'               => array( 'type' => 'text', 'default' => '' ),
			'visibility_engine_enabled'               => array( 'type' => 'checkbox', 'default' => 0 ),
			'seo_enabled'                             => array( 'type' => 'checkbox', 'default' => 1 ),
			'analysis_enabled'                        => array( 'type' => 'checkbox', 'default' => 1 ),
			'media_intelligence_enabled'              => array( 'type' => 'checkbox', 'default' => 0 ),
			'media_auto_alt_enabled'                  => array( 'type' => 'checkbox', 'default' => 0 ),
			'comments_disable_enabled'                => array( 'type' => 'checkbox', 'default' => 0 ),
			'comments_hide_admin_menu'                => array( 'type' => 'checkbox', 'default' => 0 ),
			'comments_remove_dashboard_widgets'       => array( 'type' => 'checkbox', 'default' => 0 ),
			'quick_menu_items'                        => array( 'type' => 'custom', 'default' => array() ),
			'admin_notes'                             => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Admin_Notes',
			),
			'preview_links'                           => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Preview_Links',
			),
			'store_type_enabled'                      => array( 'type' => 'checkbox', 'default' => 0 ),
			'store_type_mode'                         => array( 'type' => 'text', 'default' => 'mixed' ),
			'store_type_allowed_product_types'        => array(
				'type'    => 'custom',
				'default' => array( 'simple', 'variable', 'grouped', 'external' ),
			),
			'store_type_prevent_variation_meta_bloat' => array( 'type' => 'checkbox', 'default' => 0 ),
			'product_identifiers'                     => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Product_Identifiers',
			),
			'woo_order_limits'                        => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Woo_Order_Limits',
			),
			'woo_discount_rules'                      => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Woo_Discount_Rules',
			),
			// Pricing Zones (VDX-D-04): only "zones" of the Multi-Currency key of ARN Smart Vendix.
			'woo_currency'                            => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Woo_Zones',
			),
			'woo_order_edit'                          => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Woo_Order_Edit',
			),
			'woo_product_shipping'                    => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Woo_Product_Shipping',
			),
			'woo_analytics'                           => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Shop_Interest',
			),
			'woo_questions'                           => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Woo_Questions',
			),
			// Invoices & Tracking (4.0.0): a key of this edition only.
			'woo_order_tools'                         => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Woo_Order_Tools',
			),
			'default_meta_title'                    => array( 'type' => 'text', 'default' => '' ),
			'default_meta_description'                => array( 'type' => 'textarea', 'default' => '' ),
			'default_robots'                          => array( 'type' => 'text', 'default' => 'index,follow' ),
			'social_meta_enabled'                     => array( 'type' => 'checkbox', 'default' => 1 ),
			'default_social_image'                    => array( 'type' => 'url', 'default' => '' ),
			'twitter_site'                            => array( 'type' => 'text', 'default' => '' ),
			'schema_enabled'                          => array( 'type' => 'checkbox', 'default' => 1 ),
			'website_schema_enabled'                  => array( 'type' => 'checkbox', 'default' => 1 ),
			'breadcrumb_schema_enabled'               => array( 'type' => 'checkbox', 'default' => 1 ),
			'organization_name'                       => array( 'type' => 'text', 'default' => '' ),
			'organization_url'                        => array( 'type' => 'url', 'default' => '' ),
			'organization_logo'                       => array( 'type' => 'url', 'default' => '' ),
			'organization_type'                       => array( 'type' => 'text', 'default' => 'Organization' ),
			'organization_phone'                      => array( 'type' => 'text', 'default' => '' ),
			'organization_email'                      => array( 'type' => 'email', 'default' => '' ),
			'organization_address'                    => array( 'type' => 'text', 'default' => '' ),
			'organization_city'                       => array( 'type' => 'text', 'default' => '' ),
			'organization_region'                     => array( 'type' => 'text', 'default' => '' ),
			'organization_postcode'                   => array( 'type' => 'text', 'default' => '' ),
			'organization_country'                    => array( 'type' => 'text', 'default' => '' ),
			'organization_legal_name'                 => array( 'type' => 'text', 'default' => '' ),
			'organization_founding_date'              => array( 'type' => 'text', 'default' => '' ),
			'organization_price_range'                => array( 'type' => 'text', 'default' => '' ),
			'organization_languages'                  => array( 'type' => 'textarea', 'default' => '' ),
			'organization_area_served'                => array( 'type' => 'textarea', 'default' => '' ),
			'organization_contact_type'               => array( 'type' => 'text', 'default' => 'customer service' ),
			'organization_contact_url'                => array( 'type' => 'url', 'default' => '' ),
			'aeo_geo_enabled'                         => array( 'type' => 'checkbox', 'default' => 1 ),
			'entity_name'                             => array( 'type' => 'text', 'default' => get_bloginfo( 'name' ) ),
			'entity_description'                      => array( 'type' => 'textarea', 'default' => get_bloginfo( 'description' ) ),
			'entity_topics'                           => array( 'type' => 'textarea', 'default' => '' ),
			'entity_same_as'                          => array( 'type' => 'textarea', 'default' => '' ),
			'default_answer_summary'                  => array( 'type' => 'textarea', 'default' => '' ),
			'speakable_enabled'                       => array( 'type' => 'checkbox', 'default' => 0 ),
			'entity_aliases'                          => array( 'type' => 'textarea', 'default' => '' ),
			'entity_expertise'                        => array( 'type' => 'textarea', 'default' => '' ),
			'entity_audience'                         => array( 'type' => 'textarea', 'default' => '' ),
			'content_author_name'                     => array( 'type' => 'text', 'default' => '' ),
			'content_author_url'                      => array( 'type' => 'url', 'default' => '' ),
			'content_reviewer_name'                   => array( 'type' => 'text', 'default' => '' ),
			'content_reviewer_url'                    => array( 'type' => 'url', 'default' => '' ),
			'sitemap_enabled'                         => array( 'type' => 'checkbox', 'default' => 1 ),
			'sitemap_post_types'                      => array( 'type' => 'custom', 'default' => array( 'post', 'page' ) ),
			'sitemap_taxonomies'                      => array( 'type' => 'custom', 'default' => array() ),
			'sitemap_users'                           => array( 'type' => 'checkbox', 'default' => 0 ),
			'sitemap_exclude_noindex'                 => array( 'type' => 'checkbox', 'default' => 1 ),
			'sitemap_excluded_ids'                    => array( 'type' => 'text', 'default' => '' ),
			'sitemap_max_urls'                        => array( 'type' => 'text', 'default' => 1000 ),
			'enabled_icon_categories'                 => array( 'type' => 'custom', 'default' => array() ),
			'my_icons'                                => array( 'type' => 'custom', 'default' => array() ),
			// ARN Utilities → Forms → Settings (scope "forms").
			'forms'                                   => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Forms',
			),
			// ARN Utilities → Smart Features → Push Notifications (scope "smart_features").
			'push'                                    => array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => 'ARNSMESU_Push',
			),
		) + self::site_module_schema();
	}

	/**
	 * The settings rows of the site-type modules in this copy: one "custom" key each (scope
	 * "smart_features"), its defaults from the module's main class.
	 *
	 * @return array<string,array>
	 */
	private static function site_module_schema() {
		$rows = array();
		foreach ( self::site_modules() as $key => $module_class ) {
			$rows[ $key ] = array(
				'type'    => 'custom',
				'default' => array(),
				'module'  => $module_class,
			);
		}
		return $rows;
	}

	/**
	 * The site-type modules (SITE_MODULES) whose folder is in this copy of the plugin.
	 *
	 * @return array<string,string> Settings key => main class.
	 */
	public static function site_modules() {
		if ( null === self::$site_modules ) {
			self::$site_modules = array();
			foreach ( self::SITE_MODULES as $key => $module_class ) {
				if ( is_file( __DIR__ . '/' . $key . '/class-files.php' ) ) {
					self::$site_modules[ $key ] = $module_class;
				}
			}
		}
		return self::$site_modules;
	}

	/**
	 * The shared class folders (CLASS_FOLDERS) in this copy.
	 *
	 * @return string[]
	 */
	public static function class_folders() {
		return array_values(
			array_filter(
				self::CLASS_FOLDERS,
				static function ( $folder ) {
					return is_file( __DIR__ . '/' . $folder . '/class-files.php' );
				}
			)
		);
	}

	/**
	 * Autoloader of the classes of the site-type modules and of the shared class folders (registered by
	 * the main plugin file while one is in this copy). Their class maps are read once per request; a
	 * row that points outside its folder is left out.
	 *
	 * @param string $class_name Requested class or trait.
	 * @return void
	 */
	public static function autoload_site_module( $class_name ) {
		if ( 0 !== strpos( $class_name, 'ARNSMESU_' ) ) {
			return;
		}
		if ( null === self::$site_module_files ) {
			self::$site_module_files = array();
			foreach ( array_merge( array_keys( self::site_modules() ), self::class_folders() ) as $key ) {
				$files = include __DIR__ . '/' . $key . '/class-files.php';
				foreach ( is_array( $files ) ? $files : array() as $module_class => $file ) {
					if ( is_string( $module_class ) && 0 === strpos( $module_class, 'ARNSMESU_' ) && is_string( $file ) && 1 === preg_match( '#^' . $key . '/[a-z0-9\-/]+\.php$#', $file ) ) {
						self::$site_module_files[ $module_class ] = $file;
					}
				}
			}
		}
		if ( isset( self::$site_module_files[ $class_name ] ) ) {
			require_once __DIR__ . '/' . self::$site_module_files[ $class_name ];
		}
	}

	/**
	 * The jobs of the site-type modules and of the shared class folders in this copy (the "cron" list
	 * of their uninstall-list.php), stopped on deactivation and on uninstall.
	 *
	 * @return string[]
	 */
	public static function site_module_jobs() {
		$jobs = array();
		foreach ( array_merge( array_keys( self::site_modules() ), self::class_folders() ) as $key ) {
			$list_file = __DIR__ . '/' . $key . '/uninstall-list.php';
			$list      = is_file( $list_file ) ? include $list_file : array();
			foreach ( isset( $list['cron'] ) && is_array( $list['cron'] ) ? $list['cron'] : array() as $hook ) {
				if ( is_string( $hook ) && 1 === preg_match( '/^(?:arnsmesu|arnvx)_[a-z0-9_]+$/', $hook ) ) {
					$jobs[] = $hook;
				}
			}
		}
		return $jobs;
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

	/**
	 * Settings screens of this plugin whose part ARN Smart Vendix can take over
	 * (ARNSMESU_Pro_Handover), keyed by view: the part, the note of the screen and
	 * the Vendix screen that runs the part meanwhile (its admin page, the tab that
	 * opens there and the link text).
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function vendix_screens() {
		$settings_note = __( 'While ARN Smart Vendix runs, these settings come from Vendix; changes made here apply once Vendix is turned off.', 'arn-smart-site-utilities-for-elementor' );
		return array(
			'company'        => array(
				'area' => 'company',
				'note' => $settings_note,
				'page' => 'arn-vendix-company',
				'tab'  => '',
				'link' => __( 'Open ARN Vendix → Company Data', 'arn-smart-site-utilities-for-elementor' ),
			),
			'design'         => array(
				'area' => 'design',
				'note' => $settings_note,
				'page' => 'arn-vendix-components',
				'tab'  => 'components-design',
				'link' => __( 'Open ARN Vendix → Smart Features → Design System', 'arn-smart-site-utilities-for-elementor' ),
			),
			// News Widgets and Search & Replace stay with this plugin: the note names the tools Vendix runs.
			'smart_features' => array(
				'area' => 'features',
				'note' => __( 'While ARN Smart Vendix runs, Disable Comments, Quick Menu, Admin Notes, Draft Preview Links and Site Banner come from Vendix; changes made to them here apply once Vendix is turned off.', 'arn-smart-site-utilities-for-elementor' ),
				'page' => 'arn-vendix-components',
				'tab'  => 'components-comments',
				'link' => __( 'Open ARN Vendix → Smart Features', 'arn-smart-site-utilities-for-elementor' ),
			),
			'woocommerce'    => array(
				'area' => 'woocommerce',
				'note' => $settings_note,
				'page' => 'arn-vendix-woocommerce',
				'tab'  => '',
				'link' => __( 'Open ARN Vendix → WooCommerce', 'arn-smart-site-utilities-for-elementor' ),
			),
			// Drawn in the General tab of AI Media; the Media Library tab has its own note.
			'media'          => array(
				'area' => 'media',
				'note' => $settings_note,
				'page' => 'arn-vendix-media',
				'tab'  => '',
				'link' => __( 'Open ARN Vendix → AI Media', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
	}

	/**
	 * The note at the top of a settings screen while ARN Smart Vendix has taken its
	 * part over: Vendix runs the part with the settings it copied, the fields here
	 * stay editable and apply again once Vendix stops running. The Vendix screen is
	 * linked when Vendix has added it to this user's admin menu. Nothing while
	 * Vendix has not named the part, and nothing for any other view.
	 *
	 * @param string $view A view of admin_views().
	 * @return void
	 */
	private static function render_handover_note( $view ) {
		$screens = self::vendix_screens();
		if ( ! isset( $screens[ $view ] ) || ! ARNSMESU_Pro_Handover::handles( $screens[ $view ]['area'] ) ) {
			return;
		}
		$screen = $screens[ $view ];
		// Empty unless the page is in this user's admin menu (Vendix registers it for manage_options).
		$url = menu_page_url( $screen['page'], false );
		if ( '' !== $url && '' !== $screen['tab'] ) {
			$url .= '#' . $screen['tab'];
		}
		?>
		<div class="arnsmesu-notice">
			<p>
				<?php echo esc_html( $screen['note'] ); ?>
				<?php if ( '' !== $url ) : ?>
					<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $screen['link'] ); ?></a>
				<?php endif; ?>
			</p>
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
				<div class="arnsmesu-product-header__meta"><span><i class="dashicons dashicons-archive" aria-hidden="true"></i>v<?php echo esc_html( ARNSMESU_VERSION ); ?></span></div>
			</header>
			<nav class="arnsmesu-product-nav" aria-label="<?php esc_attr_e( 'Site Utilities modules', 'arn-smart-site-utilities-for-elementor' ); ?>">
				<?php foreach ( $views as $view_key => $view_data ) : ?>
					<a class="<?php echo $view === $view_key ? 'is-active' : ''; ?>" href="<?php echo esc_url( self::view_url( $view_key ) ); ?>"><i class="dashicons <?php echo esc_attr( $view_data['icon'] ); ?>" aria-hidden="true"></i><span><?php echo esc_html( $view_data['label'] ); ?></span></a>
				<?php endforeach; ?>
			</nav>
			<?php // WordPress puts admin notices after this mark; the screens are not under Settings, so they print the messages of a save themselves. ?>
			<hr class="wp-header-end">
			<?php settings_errors(); ?>

			<?php if ( 'dashboard' === $view ) { self::render_dashboard( $s ); } ?>
			<?php if ( 'settings' === $view ) { self::render_system_settings( $s ); } ?>
			<?php
			if ( 'media' === $view ) {
				// AI Media holds the media library with its own filter form, so it draws its own panels and settings form.
				require ARNSMESU_PATH . 'includes/admin/views/view-media.php';
			}
			?>

			<?php if ( ! in_array( $view, array( 'dashboard', 'settings', 'media' ), true ) ) : ?>
			<?php self::render_handover_note( $view ); ?>
			<form method="post" action="options.php" class="arnsmesu-settings-form">
				<?php settings_fields( 'arnsmesu_settings_group' ); ?>
				<input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[_settings_scope]" value="<?php echo esc_attr( $view ); ?>">
				<?php self::render_section_tabs( $view ); ?>

				<?php
				$arnsmesu_view_files = array( 'company', 'design', 'icons', 'smart_features', 'woocommerce', 'visibility' );
				if ( in_array( $view, $arnsmesu_view_files, true ) ) {
					$arnsmesu_view_slug = str_replace( '_', '-', basename( $view ) );
					$arnsmesu_view_file = ARNSMESU_PATH . 'includes/admin/views/view-' . $arnsmesu_view_slug . '.php';
					if ( file_exists( $arnsmesu_view_file ) ) {
						require $arnsmesu_view_file;
					}
				}
				?>

				<?php submit_button( __( 'Save Site Utilities Settings', 'arn-smart-site-utilities-for-elementor' ) ); ?>
			</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
