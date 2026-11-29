<?php
/**
 * Header & Footer Builder: storage.
 *
 * Layouts are posts of the arnsmesu_layout type.
 * Meta: _arnsmesu_layout_type (header|footer), _arnsmesu_hf_model (the model),
 * _arnsmesu_hf_rules (where it shows), _arnsmesu_hf_css (CSS built from the model).
 *
 * The front end never queries the layout posts: the published layouts it may show
 * (ID, type and display rules, newest edit first) are kept in one small autoloaded
 * option, rebuilt whenever a layout is saved, changes status, gets its type, model
 * or rules written later (imports) or is deleted. With no published layout the
 * option is empty and a page request runs no layout query.
 *
 * Multilingual sites (WPML, Polylang; VDX-D-03, user decisions 2026-11-05): the
 * index holds the layouts of the default language; the translation of the chosen
 * layout in the visitor's language is printed when there is one (translation()),
 * otherwise the layout with its texts from the string translation screen of the
 * plugin and its menus in that language (in_language(), strings()).
 * While WPML or Polylang runs the plugin also registers three menu locations of its
 * own: a menu element can take its menu from a theme menu location, which the
 * plugin fills with the menu of each language (menu_locations()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_HF {

	const POST_TYPE   = 'arnsmesu_layout';
	const META_TYPE   = '_arnsmesu_layout_type';
	const META_MODEL  = '_arnsmesu_hf_model';
	const META_RULES  = '_arnsmesu_hf_rules';
	const META_CSS    = '_arnsmesu_hf_css';
	const ADMIN_PAGE  = 'arn-smart-site-utilities-for-elementor-header-footer';
	const INDEX       = 'arnsmesu_hf_index';
	const INDEX_CHUNK = 100;

	/** Kinds of element fields with words or links for visitors: translated on the string translation screen. */
	const TEXT_FIELDS = array( 'text', 'textarea', 'url' );

	/** Kinds of element fields that name a menu: printed in the visitor's language. */
	const ID_FIELDS = array( 'menu' );

	/**
	 * Text fields with nothing to translate, as saved in every language: the social
	 * networks and the language list of the switch (the multilingual plugin's
	 * languages replace it).
	 */
	const SAME_IN_EVERY_LANGUAGE = array( 'social.networks', 'language.items' );

	/**
	 * The menu locations of the plugin (menu_locations()): the keys of ARN Vendix Pro, so
	 * layouts and the menus WPML or Polylang gave them stay after a move to Pro.
	 */
	const LOCATION_HEADER        = 'arnvx_hf_header';
	const LOCATION_SECOND_HEADER = 'arnvx_hf_header_2';
	const LOCATION_FOOTER        = 'arnvx_hf_footer';

	/** @var bool True while save() writes a layout; it rebuilds the index once at the end. */
	private static $saving = false;

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ), 5 );
		// Status changes (publish, draft, trash, restore), meta written after the post (imports and other
		// tools) and permanent deletes from any screen or tool.
		add_action( 'transition_post_status', array( __CLASS__, 'status_changed' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'post_deleted' ), 10, 2 );
		// The texts of the layouts on the string translation screen of WPML or Polylang.
		add_filter( 'arnsmesu_multilingual_strings', array( __CLASS__, 'strings' ) );
		add_action( 'init', array( __CLASS__, 'register_menu_locations' ), 20 );
	}

	public static function status_changed( $new_status, $old_status, $post ) {
		if ( ! self::$saving && $post instanceof WP_Post && self::POST_TYPE === $post->post_type && ( 'publish' === $new_status || 'publish' === $old_status ) ) {
			self::rebuild_index();
		}
	}

	public static function meta_changed( $meta_id, $post_id, $meta_key ) {
		if ( self::$saving || ! in_array( $meta_key, array( self::META_TYPE, self::META_MODEL, self::META_RULES ), true ) ) {
			return;
		}
		// Only published layouts are in the index; a draft's meta is read when it is published.
		if ( self::POST_TYPE === get_post_type( $post_id ) && 'publish' === get_post_status( $post_id ) ) {
			self::rebuild_index();
		}
	}

	public static function post_deleted( $post_id, $post = null ) {
		// Drafts and trashed layouts were never in the index.
		if ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status ) {
			self::rebuild_index();
		}
	}

	/**
	 * Published layouts the front end may show, per type, newest edit first (on a
	 * multilingual site those of the default language):
	 * array( 'header' => array( array( 'id' => 12, 'rules' => array( … ) ), … ), 'footer' => … ).
	 */
	public static function index( $type ) {
		$index = get_option( self::INDEX, array() );
		return is_array( $index ) && ! empty( $index[ $type ] ) ? (array) $index[ $type ] : array();
	}

	/**
	 * Rebuild the front-end index from every published layout with a model, in chunks and
	 * without an upper limit (saves, imports and other admin actions; never a page view).
	 */
	public static function rebuild_index() {
		$index = array();
		$page  = 1;
		do {
			$posts = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => self::INDEX_CHUNK,
					'paged'          => $page,
					// Newest edit first; within the same second the newer post wins.
					'orderby'        => array(
						'modified' => 'DESC',
						'ID'       => 'DESC',
					),
					'no_found_rows'  => true,
					// Every language: Polylang would keep a translated type to the current one.
					'lang'           => '',
				)
			);
			foreach ( $posts as $post ) {
				// Layouts with a model; on a multilingual site the originals, whose translations are printed (translation()).
				if ( ! self::model( $post->ID ) || ! self::is_original( $post->ID ) ) {
					continue;
				}
				$index[ self::type( $post->ID ) ][] = array(
					'id'    => (int) $post->ID,
					'rules' => self::rules( $post->ID ),
				);
			}
			$page++;
		} while ( self::INDEX_CHUNK === count( $posts ) );
		update_option( self::INDEX, $index, true );
	}

	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Headers & Footers', 'arn-smart-site-utilities-for-elementor' ),
					'singular_name' => __( 'Header or footer', 'arn-smart-site-utilities-for-elementor' ),
				),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'revisions' ),
				// Layouts do not inherit page capabilities (XML-RPC and other core paths): every
				// primitive capability of the type is the one the Header & Footer screens require.
				'capability_type'     => array( 'arnsmesu_layout', 'arnsmesu_layouts' ),
				'capabilities'        => array(
					'edit_posts'             => 'edit_theme_options',
					'edit_others_posts'      => 'edit_theme_options',
					'edit_private_posts'     => 'edit_theme_options',
					'edit_published_posts'   => 'edit_theme_options',
					'delete_posts'           => 'edit_theme_options',
					'delete_others_posts'    => 'edit_theme_options',
					'delete_private_posts'   => 'edit_theme_options',
					'delete_published_posts' => 'edit_theme_options',
					'read_private_posts'     => 'edit_theme_options',
					'publish_posts'          => 'edit_theme_options',
					'create_posts'           => 'edit_theme_options',
				),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * The plugin's menu locations, for the "Theme menu location" source of the menu elements
	 * (VDX-D-03): WPML and Polylang give a location the menu of each language, and these exist
	 * in every theme, block themes too, so a theme change does not take the menu away.
	 * Registered only while WPML or Polylang runs (user decision 2026-11-05); a single-language
	 * site gets no new locations.
	 */
	public static function register_menu_locations() {
		if ( class_exists( 'ARNSMESU_Multilingual' ) && ARNSMESU_Multilingual::active() ) {
			register_nav_menus( self::menu_locations() );
		}
	}

	/** The plugin's menu locations: key => name on Appearance → Menus. */
	public static function menu_locations() {
		return array(
			self::LOCATION_HEADER        => __( 'ARN Utilities: Header menu', 'arn-smart-site-utilities-for-elementor' ),
			self::LOCATION_SECOND_HEADER => __( 'ARN Utilities: Second header menu', 'arn-smart-site-utilities-for-elementor' ),
			self::LOCATION_FOOTER        => __( 'ARN Utilities: Footer menu', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The menu saved for a theme menu location, 0 for none. WPML and Polylang keep the menu of
	 * the default language there and give the visitor's language through
	 * get_nav_menu_locations(), so this is the menu a language without its own one shows.
	 *
	 * @param string $location Theme menu location.
	 * @return int
	 */
	public static function saved_location_menu( $location ) {
		$mods = get_option( 'theme_mods_' . get_option( 'stylesheet' ) );
		$menu = is_array( $mods ) && isset( $mods['nav_menu_locations'][ $location ] ) ? (int) $mods['nav_menu_locations'][ $location ] : 0;
		return $menu > 0 && wp_get_nav_menu_object( $menu ) ? $menu : 0;
	}

	public static function type( $post_id ) {
		return 'footer' === get_post_meta( $post_id, self::META_TYPE, true ) ? 'footer' : 'header';
	}

	/** The Header & Footer screen (list of layouts). */
	public static function list_url() {
		return admin_url( 'admin.php?page=' . self::ADMIN_PAGE );
	}

	/** The builder screen of one layout. */
	public static function edit_url( $post_id ) {
		return add_query_arg( 'layout', (int) $post_id, self::list_url() );
	}

	/** The saved model, or null when the post holds none. */
	public static function model( $post_id ) {
		$raw = get_post_meta( $post_id, self::META_MODEL, true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$model = json_decode( $raw, true );
		return is_array( $model ) ? $model : null;
	}

	public static function rules( $post_id ) {
		$raw   = get_post_meta( $post_id, self::META_RULES, true );
		$rules = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return ARNSMESU_HF_Rules::sanitize( is_array( $rules ) ? $rules : array() );
	}

	/** Marker at the start of the cached CSS: a plugin update rebuilds the CSS of every layout. */
	private static function css_marker() {
		return '/*arnsmesu-hf ' . ARNSMESU_VERSION . '*/';
	}

	/** The CSS of a layout, rebuilt when the cache is missing or older than this plugin version. */
	public static function css( $post_id ) {
		$css = get_post_meta( $post_id, self::META_CSS, true );
		if ( is_string( $css ) && 0 === strpos( $css, self::css_marker() ) ) {
			return $css;
		}
		$model = self::model( $post_id );
		if ( ! $model ) {
			return '';
		}
		$css = self::css_marker() . ARNSMESU_HF_Render::css( (string) $post_id, $model );
		update_post_meta( $post_id, self::META_CSS, wp_slash( $css ) );
		return $css;
	}

	/**
	 * Create or update a layout. The model and rules are sanitized here; the CSS
	 * cache is rebuilt. Returns the post ID or a WP_Error.
	 */
	public static function save( $post_id, $title, $type, $raw_model, $raw_rules, $status = 'publish' ) {
		$type  = 'footer' === $type ? 'footer' : 'header';
		$model = ARNSMESU_HF_Model::sanitize( $raw_model, $type );
		$rules = ARNSMESU_HF_Rules::sanitize( $raw_rules );
		$data  = array(
			'post_type'   => self::POST_TYPE,
			'post_title'  => '' !== trim( (string) $title ) ? sanitize_text_field( $title ) : ( 'footer' === $type ? __( 'Footer', 'arn-smart-site-utilities-for-elementor' ) : __( 'Header', 'arn-smart-site-utilities-for-elementor' ) ),
			'post_status' => in_array( $status, array( 'publish', 'draft' ), true ) ? $status : 'publish',
		);
		// The status and meta hooks would rebuild the index several times while the post and its meta are written.
		self::$saving = true;
		if ( $post_id ) {
			$data['ID'] = (int) $post_id;
			// wp_update_post() and wp_insert_post() unslash: wp_slash() keeps a backslash in the layout name.
			$result     = wp_update_post( wp_slash( $data ), true );
		} else {
			$result = wp_insert_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $result ) ) {
			self::$saving = false;
			return $result;
		}
		$post_id = (int) $result;
		update_post_meta( $post_id, self::META_TYPE, $type );
		update_post_meta( $post_id, self::META_MODEL, wp_slash( wp_json_encode( $model ) ) );
		update_post_meta( $post_id, self::META_RULES, wp_slash( wp_json_encode( $rules ) ) );
		self::$saving = false;
		delete_post_meta( $post_id, self::META_CSS );
		self::css( $post_id );
		self::rebuild_index();
		return $post_id;
	}

	/**
	 * Every layout of a type, newest first: published and drafts, or those in the
	 * Trash ($status 'trash', the Trash view of the list, VDX-P-231 #5).
	 */
	public static function layouts( $type = '', $status = '' ) {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'trash' === $status ? array( 'trash' ) : array( 'publish', 'draft' ),
			'posts_per_page' => 200,
			// Newest edit first; within the same second the newer post wins.
			'orderby'        => array(
				'modified' => 'DESC',
				'ID'       => 'DESC',
			),
			'no_found_rows'  => true,
		);
		if ( '' !== $type ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A few layout posts.
				array(
					'key'   => self::META_TYPE,
					'value' => $type,
				),
			);
		}
		return get_posts( $args );
	}

	/**
	 * Whether a layout is in the default language, or the site has one language:
	 * the index keeps these.
	 *
	 * @param int $post_id Layout ID.
	 * @return bool
	 */
	private static function is_original( $post_id ) {
		return ! class_exists( 'ARNSMESU_Multilingual' ) || ARNSMESU_Multilingual::is_original( $post_id );
	}

	/**
	 * The layout printed for a chosen one: its published translation with a model in
	 * the language of the request, the layout itself when there is none or the site
	 * has one language.
	 *
	 * @param int $layout_id Layout ID from the index.
	 * @return int
	 */
	public static function translation( $layout_id ) {
		$layout_id = (int) $layout_id;
		if ( ! class_exists( 'ARNSMESU_Multilingual' ) ) {
			return $layout_id;
		}
		$translated = ARNSMESU_Multilingual::object_id( $layout_id, self::POST_TYPE );
		return $translated !== $layout_id && 'publish' === get_post_status( $translated ) && self::model( $translated ) ? $translated : $layout_id;
	}

	/**
	 * A layout as the visitor's language shows it: its texts from the string
	 * translation screen of WPML or Polylang (strings()), its menus in that
	 * language. A translated HTML element is filtered with wp_kses_post(): the
	 * saved HTML was checked for the user who saved it, its translation was not.
	 * The model itself without a multilingual plugin.
	 *
	 * @param int   $layout_id Layout ID.
	 * @param array $model     Its model.
	 * @return array
	 */
	public static function in_language( $layout_id, array $model ) {
		if ( ! class_exists( 'ARNSMESU_Multilingual' ) || ! ARNSMESU_Multilingual::active() ) {
			return $model;
		}
		return self::map_fields(
			$layout_id,
			$model,
			static function ( $value, $kind, $name, $element_type ) {
				if ( 'menu' === $kind ) {
					return ARNSMESU_Multilingual::object_id( (int) $value, 'nav_menu' );
				}
				$text = ARNSMESU_Multilingual::translate( (string) $value, $name );
				return 'html' === $element_type && $text !== $value ? wp_kses_post( $text ) : $text;
			}
		);
	}

	/**
	 * The texts of the published layouts for the string translation screen of WPML
	 * or Polylang (arnsmesu_multilingual_strings): every text field of every element
	 * of a layout of the index, named hf:<layout ID>:<element type>.<element ID>.<field>,
	 * as in Vendix Pro. A translated layout keeps its own texts and is not listed.
	 * Asked on admin pages only.
	 *
	 * @param array $strings Name => array( text, multiline ).
	 * @return array
	 */
	public static function strings( $strings ) {
		$strings = (array) $strings;
		$ids     = array_map( 'intval', array_merge( wp_list_pluck( self::index( 'header' ), 'id' ), wp_list_pluck( self::index( 'footer' ), 'id' ) ) );
		update_meta_cache( 'post', $ids );
		foreach ( $ids as $layout_id ) {
			$model = self::model( $layout_id );
			if ( ! $model ) {
				continue;
			}
			self::map_fields(
				$layout_id,
				$model,
				static function ( $value, $kind, $name ) use ( &$strings ) {
					if ( in_array( $kind, self::TEXT_FIELDS, true ) ) {
						$strings[ $name ] = array( (string) $value, 'textarea' === $kind );
					}
					return $value;
				}
			);
		}
		return $strings;
	}

	/**
	 * The model with each multilingual field of its elements (multilingual_field())
	 * passed through a callback:
	 * callback( value, field kind, name on the translation screen, element type )
	 * gives the value kept.
	 *
	 * @param int      $layout_id Layout ID, a part of the names.
	 * @param array    $model     Layout model.
	 * @param callable $callback  Called for each field.
	 * @return array
	 */
	private static function map_fields( $layout_id, array $model, callable $callback ) {
		$kinds = ARNSMESU_HF_Model::field_types();
		$map   = static function ( array $elements ) use ( $layout_id, $kinds, $callback ) {
			foreach ( $elements as $index => $element ) {
				$type = $element['type'];
				foreach ( isset( $kinds[ $type ] ) ? $kinds[ $type ] : array() as $field => $kind ) {
					if ( ! isset( $element['settings'][ $field ] ) || ! self::multilingual_field( $type, $field, $kind ) ) {
						continue;
					}
					$name                                     = 'hf:' . (int) $layout_id . ':' . $type . '.' . $element['id'] . '.' . $field;
					$elements[ $index ]['settings'][ $field ] = $callback( $element['settings'][ $field ], $kind, $name, $type );
				}
			}
			return $elements;
		};
		foreach ( $model['rows'] as $row_index => $row ) {
			foreach ( $row['columns'] as $column_index => $column ) {
				$model['rows'][ $row_index ]['columns'][ $column_index ]['elements'] = $map( $column['elements'] );
			}
		}
		if ( isset( $model['aside'] ) ) {
			$model['aside'] = $map( $model['aside'] );
		}
		return $model;
	}

	/**
	 * Whether an element field changes with the visitor's language: a menu, or a
	 * text field that is not SAME_IN_EVERY_LANGUAGE.
	 *
	 * @param string $element_type Element type.
	 * @param string $field        Field name.
	 * @param string $kind         Field kind (ARNSMESU_HF_Model::field_types()).
	 * @return bool
	 */
	private static function multilingual_field( $element_type, $field, $kind ) {
		if ( in_array( $kind, self::ID_FIELDS, true ) ) {
			return true;
		}
		return in_array( $kind, self::TEXT_FIELDS, true ) && ! in_array( $element_type . '.' . $field, self::SAME_IN_EVERY_LANGUAGE, true );
	}
}
