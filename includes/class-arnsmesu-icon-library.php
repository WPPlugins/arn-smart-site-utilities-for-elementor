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

	/** Stylesheet with the rule every icon shares (icons-base.css); the only icon CSS of a front end page. */
	const BASE_HANDLE = 'arnsmesu-icons-base';

	/** Class of the ARN mark on the icon picker tabs (icons-core.css). */
	const LABEL_ICON = 'arn-smart-elementor-site-utilities-mark';

	/** Register the Elementor library and its stylesheet. */
	public static function init() {
		// Run last so stale ARN Smart Core tabs cannot remain beside Site Utilities tabs.
		add_filter( 'elementor/icons_manager/additional_tabs', array( __CLASS__, 'register_tab' ), 999 );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'enqueue_styles' ) );
		add_action( 'elementor/editor/after_enqueue_scripts', array( __CLASS__, 'enqueue_editor_script' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_styles' ) );
		// After Elementor registers a stylesheet for each icon tab (priority 10).
		add_action( 'elementor/frontend/after_register_styles', array( __CLASS__, 'register_frontend_tab_styles' ), 20 );
		add_action( 'wp_ajax_arnsmesu_elementor_icons', array( __CLASS__, 'serve_elementor_icons' ) );
		if ( ! is_admin() ) {
			add_filter( 'pre_option_elementor_element_cache_ttl', array( __CLASS__, 'element_cache_until_upgrade' ) );
		}
	}

	/**
	 * Elementor's element cache keeps the HTML of widgets (24 hours by default).
	 * HTML cached by an older release can lack what this release prints, such as
	 * the SVG address of each ARN icon (render_icon(), 1.4.0). The upgrade of a
	 * release clears Elementor's caches on the first wp-admin request
	 * (ARNSMESU_Admin::upgrade_to_current_version()); until it has run, a front
	 * end page does not use the element cache. The same guard as Vendix
	 * (VDX-P-117), for every release.
	 *
	 * @param mixed $value Value of the pre_option_ filter (false reads the option).
	 * @return mixed
	 */
	public static function element_cache_until_upgrade( $value ) {
		$installed = (string) get_option( ARNSMESU_Admin::VERSION_OPTION_KEY, '0.0.0' );
		return version_compare( $installed, ARNSMESU_VERSION, '>=' ) ? $value : 'disable';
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
	 * Icon style handles.
	 *
	 * On the front end every icon carries its own SVG address (render_icon()),
	 * so widgets need only the shared `.arn-icon` rule, whatever icons and packs
	 * they use. The Elementor editor, its preview and the Icons screen draw
	 * icons by class name and load every pack.
	 *
	 * @param bool $all The shared rule and every pack stylesheet.
	 * @return string[]
	 */
	public static function style_handles( $all = false ) {
		if ( ! $all ) {
			return array( self::BASE_HANDLE );
		}
		$packs = array_map(
			function ( $group ) {
				return 'arnsmesu-icons-' . $group;
			},
			self::pack_groups()
		);
		return array_merge( array( self::BASE_HANDLE, 'arnsmesu-icons' ), $packs );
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

	private static function base_stylesheet_url() {
		return ARNSMESU_URL . 'assets/css/icons-base.css';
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

	/** Register, but do not globally enqueue, the icon stylesheets. */
	public static function register_styles() {
		wp_register_style( self::BASE_HANDLE, self::base_stylesheet_url(), array(), ARNSMESU_VERSION );
		wp_register_style( 'arnsmesu-icons', self::stylesheet_url(), array( self::BASE_HANDLE ), ARNSMESU_VERSION );
		foreach ( self::pack_groups() as $group ) {
			wp_register_style( 'arnsmesu-icons-' . $group, self::stylesheet_url( $group ), array( 'arnsmesu-icons' ), ARNSMESU_VERSION );
		}
	}

	/**
	 * Elementor loads a library's `url` and `enqueue` stylesheets itself when the
	 * icon picker opens or an icon control shows a saved icon. It skips that
	 * while its Font Awesome migration is pending, so only then are all ARN packs
	 * (about 5.2 MB of CSS: the drawings are written in them) preloaded into the
	 * editor document.
	 */
	public static function enqueue_styles() {
		if ( class_exists( '\Elementor\Icons_Manager' ) && \Elementor\Icons_Manager::is_migration_allowed() ) {
			return;
		}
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
	 * In the admin (the Elementor editor and its AJAX requests) the tabs are the
	 * picker: the default tab and the enabled categories, each with the stylesheets
	 * that draw its icons by class name. Elsewhere (front end and editor preview)
	 * the tabs only render saved icons; see frontend_tabs().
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

		if ( ! is_admin() ) {
			return array_merge( $tabs, self::frontend_tabs() );
		}

		$base_url       = self::base_stylesheet_url();
		$all_style_urls = array_merge(
			array( $base_url ),
			array_map( array( __CLASS__, 'stylesheet_url' ), array_merge( array( 'core' ), self::pack_groups() ) )
		);

		$tabs[ self::TAB_NAME ] = array(
			'name'            => self::TAB_NAME,
			'label'           => __( 'ARN Site Utilities Icons', 'arn-smart-site-utilities-for-elementor' ),
			'url'             => self::stylesheet_url(),
			'enqueue'         => $all_style_urls,
			'prefix'          => 'arn-icon-',
			'displayPrefix'   => 'arn-icon',
			'labelIcon'       => self::LABEL_ICON,
			'ver'             => ARNSMESU_VERSION,
			'fetchJson'       => add_query_arg( array( 'action' => 'arnsmesu_elementor_icons', 'library' => 'default', '_ajax_nonce' => wp_create_nonce( 'arnsmesu_icons' ) ), admin_url( 'admin-ajax.php' ) ),
			'native'          => false,
			'render_callback' => array( __CLASS__, 'render_icon' ),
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
				'name'            => $name,
				/* translators: %s: icon category name. */
				'label'           => sprintf( __( 'ARN Site Utilities — %s', 'arn-smart-site-utilities-for-elementor' ), $catalog['categories'][ $slug ]['label'] ),
				'url'             => $group_url,
				'enqueue'         => array( $base_url, self::stylesheet_url(), $group_url ),
				'prefix'          => 'arn-icon-',
				'displayPrefix'   => 'arn-icon',
				'labelIcon'       => self::LABEL_ICON,
				'ver'             => ARNSMESU_VERSION,
				'fetchJson'       => add_query_arg( array( 'action' => 'arnsmesu_elementor_icons', 'library' => $slug, '_ajax_nonce' => wp_create_nonce( 'arnsmesu_icons' ) ), admin_url( 'admin-ajax.php' ) ),
				'native'          => false,
				'render_callback' => array( __CLASS__, 'render_icon' ),
			);
		}

		return $tabs;
	}

	/**
	 * The ARN tabs outside the admin. They only render saved icons, so there is
	 * one for every category, enabled or not (a page keeps showing an icon of a
	 * category that was turned off later). Their stylesheet is the shared rule;
	 * register_frontend_tab_styles() makes all of them one file. Built from the
	 * small category → pack map, without the catalogs, labels or nonces.
	 *
	 * @return array
	 */
	private static function frontend_tabs() {
		static $tabs = null;
		if ( null !== $tabs ) {
			return $tabs;
		}

		$tabs  = array();
		$names = array( self::TAB_NAME );
		foreach ( array_keys( self::pack_map() ) as $slug ) {
			$names[] = self::TAB_PREFIX . sanitize_key( $slug );
		}
		foreach ( $names as $name ) {
			$tabs[ $name ] = array(
				'name'            => $name,
				'label'           => $name,
				'url'             => self::base_stylesheet_url(),
				'enqueue'         => array(),
				'prefix'          => 'arn-icon-',
				'displayPrefix'   => 'arn-icon',
				'labelIcon'       => self::LABEL_ICON,
				'ver'             => ARNSMESU_VERSION,
				'native'          => false,
				'render_callback' => array( __CLASS__, 'render_icon' ),
			);
		}
		return $tabs;
	}

	/**
	 * Elementor registers a stylesheet for each icon tab and enqueues it on pages
	 * that use an icon of that tab. On the front end every ARN tab needs the same
	 * small file, so their handles become aliases of the shared handle: one
	 * stylesheet however many tabs and ARN widgets a page uses.
	 *
	 * @return void
	 */
	public static function register_frontend_tab_styles() {
		if ( is_admin() ) {
			return;
		}
		foreach ( array_keys( self::frontend_tabs() ) as $name ) {
			wp_deregister_style( 'elementor-icons-' . $name );
			wp_register_style( 'elementor-icons-' . $name, false, array( self::BASE_HANDLE ), ARNSMESU_VERSION );
		}
	}

	/**
	 * Elementor's render_callback of the ARN tabs: the markup Elementor draws for a
	 * font icon (`<i class="arn-icon arn-icon-…">`) with the icon's SVG on the
	 * element as a data: address, so the page needs no icon stylesheet but the
	 * shared rule and loads no icon file. HTML kept by a cache and served from
	 * another address of the site (www or not, a moved domain) draws the same.
	 *
	 * @param array  $icon       Elementor icon value: value (classes) and library.
	 * @param array  $attributes Attributes of the icon element.
	 * @param string $tag        Icon element.
	 * @return string
	 */
	public static function render_icon( $icon, $attributes = array(), $tag = 'i' ) {
		$value = isset( $icon['value'] ) && is_string( $icon['value'] ) ? $icon['value'] : '';

		if ( empty( $attributes['class'] ) ) {
			$attributes['class'] = $value;
		} elseif ( is_array( $attributes['class'] ) ) {
			$attributes['class'][] = $value;
		} else {
			$attributes['class'] .= ' ' . $value;
		}

		$svg = self::svg_url( self::icon_id( $value ) );
		if ( '' !== $svg ) {
			$property            = '--arn-icon-svg: url("' . $svg . '")';
			$attributes['style'] = empty( $attributes['style'] ) ? $property : rtrim( (string) $attributes['style'], '; ' ) . '; ' . $property;
		}

		// Elementor enqueues the tab stylesheet in the head; this covers icons printed
		// where it does not, and Elementor's element cache keeps the handle with the HTML.
		if ( wp_style_is( self::BASE_HANDLE, 'registered' ) ) {
			wp_enqueue_style( self::BASE_HANDLE );
		}

		$tag = tag_escape( $tag );
		return '<' . $tag . ' ' . \Elementor\Utils::render_html_attributes( $attributes ) . '></' . $tag . '>';
	}

	/**
	 * The icon id of an Elementor value such as `arn-icon arn-icon-shield-check`.
	 *
	 * @param string $value Icon classes.
	 * @return string '' when the value names no ARN icon.
	 */
	public static function icon_id( $value ) {
		if ( ! preg_match_all( '/(?:^|\s)arn-icon-([a-z0-9-]+)/', (string) $value, $matches ) ) {
			return '';
		}
		foreach ( $matches[1] as $id ) {
			// `arn-icon-mask` is a style class of older builds, not an icon.
			if ( 'mask' !== $id ) {
				return $id;
			}
		}
		return '';
	}

	/**
	 * Address of an icon's SVG for `--arn-icon-svg`: a data: URI with the icon's
	 * drawing, or the data: URI the icon stylesheets write for an icon drawn inline.
	 *
	 * @param string $id Icon id.
	 * @return string '' for an unknown icon.
	 */
	public static function svg_url( $id ) {
		$source = self::svg_source( $id );
		if ( ! is_array( $source ) ) {
			return $source;
		}
		$svg = self::read_drawing( $source );
		if ( '' === $svg ) {
			return '';
		}
		// White space shrinks to single spaces; what a url("…") and a data: URI cannot hold as it is gets percent-encoded.
		return 'data:image/svg+xml,' . strtr(
			(string) preg_replace( '/\s+/', ' ', $svg ),
			array(
				'%' => '%25',
				'#' => '%23',
				'<' => '%3C',
				'>' => '%3E',
				'{' => '%7B',
				'}' => '%7D',
				'"' => '%22',
			)
		);
	}

	/**
	 * Where an icon's SVG is, as the icon stylesheets say. Most icons are the
	 * drawing of their own name in the sprite of its category
	 * (assets/icons/sprites/<category>.svg; <category>.json gives the byte offset
	 * and length of each drawing in it). assets/icons/icon-svg-map.json (written by
	 * tools/build-icon-sprites.js with the sprites) lists the others: icons that
	 * share another icon's drawing (`<name>.svg`) and icons drawn inline; and the
	 * categories that have a sprite. The indexes read are kept for the request.
	 *
	 * @param string $id Icon id.
	 * @return string|array '' for an unknown icon, the data: URI of an icon drawn
	 *                      inline, or the sprite file, byte offset and length of
	 *                      the icon's drawing.
	 */
	private static function svg_source( $id ) {
		static $map = null;
		static $indexes = array();
		$id = (string) $id;
		if ( '' === $id || ! preg_match( '/^[a-z0-9-]+$/', $id ) ) {
			return '';
		}
		if ( null === $map ) {
			$file = ARNSMESU_PATH . 'assets/icons/icon-svg-map.json';
			$data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Plugin file.
			$map  = array(
				'files'   => isset( $data['files'] ) && is_array( $data['files'] ) ? $data['files'] : array(),
				'inline'  => isset( $data['inline'] ) && is_array( $data['inline'] ) ? $data['inline'] : array(),
				'sprites' => isset( $data['sprites'] ) && is_array( $data['sprites'] ) ? $data['sprites'] : array(),
			);
		}
		if ( isset( $map['inline'][ $id ] ) ) {
			return (string) $map['inline'][ $id ];
		}

		$name     = isset( $map['files'][ $id ] ) ? basename( (string) $map['files'][ $id ], '.svg' ) : $id;
		$category = self::drawing_category( $name, $map['sprites'] );
		if ( '' === $category ) {
			return '';
		}
		if ( ! isset( $indexes[ $category ] ) ) {
			$file                 = ARNSMESU_PATH . 'assets/icons/sprites/' . $category . '.json';
			$data                 = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Plugin file.
			$indexes[ $category ] = is_array( $data ) ? $data : array();
		}
		if ( ! isset( $indexes[ $category ][ $name ][0], $indexes[ $category ][ $name ][1] ) ) {
			return '';
		}
		return array(
			ARNSMESU_PATH . 'assets/icons/sprites/' . $category . '.svg',
			(int) $indexes[ $category ][ $name ][0],
			(int) $indexes[ $category ][ $name ][1],
		);
	}

	/**
	 * The category of a drawing: the longest `pack-<category>-` start of its name
	 * among the categories that have a sprite. (icon-pack-map.json names only the
	 * category of the icon picker; the default icons come from many more.)
	 *
	 * @param string $name       Drawing name (an icon id).
	 * @param array  $categories The categories that have a sprite (icon-svg-map.json).
	 * @return string '' when the name has no category.
	 */
	private static function drawing_category( $name, array $categories ) {
		$category = '';
		foreach ( $categories as $slug ) {
			$slug = (string) $slug;
			if ( strlen( $slug ) > strlen( $category ) && 0 === strpos( $name, 'pack-' . $slug . '-' ) ) {
				$category = $slug;
			}
		}
		return $category;
	}

	/**
	 * A drawing as its file in icon-source/ has it: the sprite's copy carries
	 * y="…" (its row in the sprite), which is taken out.
	 *
	 * @param array $place Sprite file, byte offset and length (svg_source()).
	 * @return string '' when the sprite cannot be read there.
	 */
	private static function read_drawing( array $place ) {
		list( $file, $offset, $length ) = $place;
		$handle = is_readable( $file ) ? fopen( $file, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Plugin file, read only.
		if ( false === $handle ) {
			return '';
		}
		$svg = 0 === fseek( $handle, $offset ) && $length > 0 ? (string) fread( $handle, $length ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Plugin file, read only.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Plugin file, read only.
		if ( strlen( $svg ) !== $length ) {
			return '';
		}
		$svg = (string) preg_replace( '/^<svg y="\d+"/', '<svg', $svg, 1, $found );
		return 1 === $found ? $svg : '';
	}
}
