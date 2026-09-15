<?php
/**
 * ARN icon library integration for Elementor.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Icon_Library {

	const TAB_NAME = 'arn-icons';
	const TAB_PREFIX = 'arn-smart-site-utilities-for-elementor-icons-';

	/** Register the Elementor library and its stylesheet. */
	public static function init() {
		// Run last so stale ARN Smart Core tabs cannot remain beside Site Utilities tabs.
		add_filter( 'elementor/icons_manager/additional_tabs', array( __CLASS__, 'register_tab' ), 999 );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'enqueue_styles' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( __CLASS__, 'enqueue_editor_script' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_styles' ) );
		add_action( 'wp_ajax_arnsmesu_elementor_icons', array( __CLASS__, 'serve_elementor_icons' ) );
	}

	public static function catalog( $group = 'all' ) {
		static $catalogs = array();
		$group = 'all' === $group ? 'all' : sanitize_key( $group );
		if ( isset( $catalogs[ $group ] ) ) { return $catalogs[ $group ]; }

		$core = self::read_catalog_file( 'core' );
		if ( 'core' === $group ) {
			$catalogs[ $group ] = $core;
			return $catalogs[ $group ];
		}

		$catalog = $core;
		$catalog['categories'] = array();
		$groups = 'all' === $group ? self::pack_groups() : array( $group );
		foreach ( $groups as $pack_group ) {
			$pack = self::read_catalog_file( $pack_group );
			if ( isset( $pack['categories'] ) && is_array( $pack['categories'] ) ) {
				$catalog['categories'] = array_merge( $catalog['categories'], $pack['categories'] );
			}
		}

		$catalogs[ $group ] = $catalog;
		return $catalogs[ $group ];
	}

	private static function read_catalog_file( $group ) {
		$file = ARNSMESU_PATH . 'assets/icons/icon-catalog-' . sanitize_key( $group ) . '.json';
		$data = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return is_array( $data ) ? $data : array();
	}

	public static function pack_groups() {
		return array( 'essential' );
	}

	public static function category_slugs() {
		static $slugs = null;
		if ( null !== $slugs ) { return $slugs; }
		$catalog = self::catalog( 'core' );
		$slugs = array_keys( isset( $catalog['categories'] ) && is_array( $catalog['categories'] ) ? $catalog['categories'] : array() );
		return $slugs;
	}

	/**
	 * Registered icon style handles, with the legacy core handle first.
	 *
	 * Frontend widgets only request packs enabled in Site Utilities settings (plus packs
	 * containing individually saved My Icons). The Elementor editor may request
	 * every pack because its picker must be able to preview the full catalog.
	 *
	 * @param bool $all Include every registered pack.
	 * @return string[]
	 */
	public static function style_handles( $all = false ) {
		static $frontend_handles = null;
		if ( $all ) {
			return array_merge( array( 'arnsmesu-icons' ), array_map( function ( $group ) { return 'arnsmesu-icons-' . $group; }, self::pack_groups() ) );
		}
		if ( null !== $frontend_handles ) {
			return $frontend_handles;
		}

		$settings = ARNSMESU_Admin::get_settings();
		$groups   = array();
		foreach ( isset( $settings['enabled_icon_categories'] ) ? (array) $settings['enabled_icon_categories'] : array() as $slug ) {
			$groups[] = self::group_for_category( sanitize_key( $slug ) );
		}

		$my_icons = array_fill_keys( isset( $settings['my_icons'] ) ? (array) $settings['my_icons'] : array(), true );
		if ( $my_icons ) {
			foreach ( self::pack_groups() as $group ) {
				$catalog = self::read_catalog_file( $group );
				foreach ( isset( $catalog['categories'] ) ? (array) $catalog['categories'] : array() as $category ) {
					foreach ( isset( $category['icons'] ) ? (array) $category['icons'] : array() as $icon ) {
						if ( ! empty( $icon['id'] ) && isset( $my_icons[ $icon['id'] ] ) ) {
							$groups[] = $group;
							break 2;
						}
					}
				}
			}
		}

		$handles = array( 'arnsmesu-icons' );
		foreach ( array_unique( array_intersect( self::pack_groups(), $groups ) ) as $group ) {
			$handles[] = 'arnsmesu-icons-' . $group;
		}
		$frontend_handles = $handles;
		return $frontend_handles;
	}

	private static function pack_map() {
		static $map = null;
		if ( null !== $map ) { return $map; }
		$file = ARNSMESU_PATH . 'assets/icons/icon-pack-map.json';
		$map  = is_readable( $file ) ? json_decode( file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return is_array( $map ) ? $map : array();
	}

	private static function group_for_category( $slug ) {
		$map = self::pack_map();
		return isset( $map[ $slug ] ) ? sanitize_key( $map[ $slug ] ) : 'industries';
	}

	private static function stylesheet_url( $group = 'core' ) {
		return ARNSMESU_URL . 'assets/css/icons-' . sanitize_key( $group ) . '.css';
	}

	public static function icon_ids() {
		static $ids = null;
		if ( null !== $ids ) { return $ids; }
		$catalog = self::catalog();
		$ids = isset( $catalog['default_icons'] ) ? (array) $catalog['default_icons'] : array();
		foreach ( isset( $catalog['categories'] ) ? (array) $catalog['categories'] : array() as $category ) {
			foreach ( isset( $category['icons'] ) ? (array) $category['icons'] : array() as $icon ) {
				if ( ! empty( $icon['id'] ) ) { $ids[] = $icon['id']; }
			}
		}
		return array_values( array_unique( $ids ) );
	}

	public static function enabled_icons() {
		$catalog = self::catalog();
		$settings = ARNSMESU_Admin::get_settings();
		$icons = isset( $catalog['default_icons'] ) ? (array) $catalog['default_icons'] : array();
		$icons = array_merge( $icons, isset( $settings['my_icons'] ) ? (array) $settings['my_icons'] : array() );
		foreach ( isset( $settings['enabled_icon_categories'] ) ? (array) $settings['enabled_icon_categories'] : array() as $slug ) {
			foreach ( isset( $catalog['categories'][ $slug ]['icons'] ) ? (array) $catalog['categories'][ $slug ]['icons'] : array() as $icon ) {
				$icons[] = $icon['id'];
			}
		}
		return array_values( array_unique( array_intersect( $icons, self::icon_ids() ) ) );
	}

	/** Return clean display labels for the icons available in the editor. */
	public static function enabled_icon_labels() {
		$catalog = self::catalog();
		$enabled = array_fill_keys( self::enabled_icons(), true );
		$labels  = array();

		foreach ( isset( $catalog['categories'] ) ? (array) $catalog['categories'] : array() as $category ) {
			foreach ( isset( $category['icons'] ) ? (array) $category['icons'] : array() as $icon ) {
				$id = isset( $icon['id'] ) ? (string) $icon['id'] : '';
				if ( $id && isset( $enabled[ $id ] ) ) {
					$labels[ $id ] = ! empty( $icon['label'] ) ? (string) $icon['label'] : ucwords( str_replace( '-', ' ', $id ) );
				}
			}
		}

		return $labels;
	}

	public static function serve_elementor_icons() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to access this icon library.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
		check_ajax_referer( 'arnsmesu_icons' );
		$settings = ARNSMESU_Admin::get_settings();
		$library  = isset( $_GET['library'] ) ? sanitize_key( wp_unslash( $_GET['library'] ) ) : 'default';
		$catalog  = 'default' === $library ? self::catalog( 'core' ) : self::catalog( self::group_for_category( $library ) );
		$icons    = array();

		if ( 'default' === $library ) {
			$icons = array_merge(
				isset( $catalog['default_icons'] ) ? (array) $catalog['default_icons'] : array(),
				isset( $settings['my_icons'] ) ? (array) $settings['my_icons'] : array()
			);
		} elseif ( in_array( $library, isset( $settings['enabled_icon_categories'] ) ? (array) $settings['enabled_icon_categories'] : array(), true ) && isset( $catalog['categories'][ $library ]['icons'] ) ) {
			foreach ( (array) $catalog['categories'][ $library ]['icons'] as $icon ) {
				if ( ! empty( $icon['id'] ) ) { $icons[] = $icon['id']; }
			}
		}

		wp_send_json( array( 'icons' => array_values( array_unique( array_intersect( $icons, self::icon_ids() ) ) ) ) );
	}

	/** Register, but do not globally enqueue, the frontend asset. */
	public static function register_styles() {
		wp_register_style( 'arnsmesu-icons', self::stylesheet_url(), array(), ARNSMESU_VERSION );
		foreach ( self::pack_groups() as $group ) {
			wp_register_style( 'arnsmesu-icons-' . $group, self::stylesheet_url( $group ), array( 'arnsmesu-icons' ), ARNSMESU_VERSION );
		}
	}

	/** The editor picker previews the active ARN selection. */
	public static function enqueue_styles() {
		self::register_styles();
		foreach ( self::style_handles( true ) as $handle ) {
			wp_enqueue_style( $handle );
		}
	}

	/** Keep dynamically re-rendered Elementor library rows unique. */
	public static function enqueue_editor_script() {
		wp_enqueue_script(
			'arn-smart-site-utilities-for-elementor-icon-picker',
			ARNSMESU_URL . 'assets/js/elementor-icon-picker.js',
			array(),
			ARNSMESU_VERSION,
			true
		);
		wp_localize_script(
			'arn-smart-site-utilities-for-elementor-icon-picker',
			'arnsmesuIconPicker',
			array( 'labels' => self::enabled_icon_labels() )
		);
	}

	/**
	 * Add the complete ARN Icons catalog without replacing native libraries.
	 *
	 * @param array $tabs Existing icon tabs.
	 * @return array
	 */
	public static function register_tab( $tabs ) {
		// Remove category tabs registered by ARN Smart Core or an older Site Utilities build.
		// The base `arn-icons` name is deliberately reused for saved-page compatibility.
		foreach ( array_keys( $tabs ) as $tab_name ) {
			if ( self::TAB_NAME !== $tab_name && ( 0 === strpos( $tab_name, self::TAB_NAME . '-' ) || 0 === strpos( $tab_name, self::TAB_PREFIX ) ) ) {
				unset( $tabs[ $tab_name ] );
			}
		}

		$all_style_urls = array_map( array( __CLASS__, 'stylesheet_url' ), array_merge( array( 'core' ), self::pack_groups() ) );

		$tabs[ self::TAB_NAME ] = array(
			'name'          => self::TAB_NAME,
			'label'         => __( 'ARN Site Utilities Icons', 'arn-smart-site-utilities-for-elementor' ),
			'url'           => self::stylesheet_url(),
			'enqueue'       => $all_style_urls,
			'prefix'        => 'arn-icon-',
			'displayPrefix' => 'arn-icon',
			'labelIcon'     => 'arn-smart-site-utilities-for-elementor-mark',
			'ver'           => ARNSMESU_VERSION,
			'fetchJson'     => add_query_arg( array( 'action' => 'arnsmesu_elementor_icons', 'library' => 'default', '_ajax_nonce' => wp_create_nonce( 'arnsmesu_icons' ) ), admin_url( 'admin-ajax.php' ) ),
			'native'        => false,
		);

		$catalog  = self::catalog( 'core' );
		$settings = ARNSMESU_Admin::get_settings();
		$enabled_categories = array_values(
			array_unique(
				array_map(
					'sanitize_key',
					isset( $settings['enabled_icon_categories'] ) ? (array) $settings['enabled_icon_categories'] : array()
				)
			)
		);
		foreach ( $enabled_categories as $slug ) {
			if ( empty( $catalog['categories'][ $slug ] ) ) { continue; }
			$name = self::TAB_PREFIX . $slug;
			$group_url = self::stylesheet_url( self::group_for_category( $slug ) );
			$tabs[ $name ] = array(
				'name'          => $name,
				/* translators: %s: icon category name. */
				'label'         => sprintf( __( 'ARN Site Utilities — %s', 'arn-smart-site-utilities-for-elementor' ), $catalog['categories'][ $slug ]['label'] ),
				'url'           => $group_url,
				'enqueue'       => array( self::stylesheet_url(), $group_url ),
				'prefix'        => 'arn-icon-',
				'displayPrefix' => 'arn-icon',
				'labelIcon'     => 'arn-smart-site-utilities-for-elementor-mark',
				'ver'           => ARNSMESU_VERSION,
				'fetchJson'     => add_query_arg( array( 'action' => 'arnsmesu_elementor_icons', 'library' => $slug, '_ajax_nonce' => wp_create_nonce( 'arnsmesu_icons' ) ), admin_url( 'admin-ajax.php' ) ),
				'native'        => false,
			);
		}

		return $tabs;
	}
}
