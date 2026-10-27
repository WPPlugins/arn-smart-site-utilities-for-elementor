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
	 * Published layouts the front end may show, per type, newest edit first:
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
				)
			);
			foreach ( $posts as $post ) {
				if ( ! self::model( $post->ID ) ) {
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
			$result     = wp_update_post( $data, true );
		} else {
			$result = wp_insert_post( $data, true );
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

	/** Every layout of a type (published and drafts), newest first. */
	public static function layouts( $type = '' ) {
		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => array( 'publish', 'draft' ),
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
}
