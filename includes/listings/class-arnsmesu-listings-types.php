<?php
/**
 * Listings (VDX-F-072 b): registers the active listing types, their taxonomies and the
 * meta of their fields and of the module (init priority 15), keeps the ordering meta of
 * every listing and refreshes the rewrite rules after the set of types changed.
 *
 * Terms of the definitions are not inserted here: the setup wizard and the demo content
 * add them. A taxonomy shared by several types of the same or of another family (Areas,
 * re_location) is registered once for every active type that uses it.
 *
 * Rewrite rules: the option REWRITE_OPTION holds a fingerprint of the active types, their
 * addresses and their taxonomies' addresses. On an admin request (admin_init) a changed
 * fingerprint flushes the rules once; visitors' requests never flush.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Types {

	/** Fingerprint of the registered types of the last rewrite flush. */
	const REWRITE_OPTION = 'arnsmesu_listings_rewrite';

	/** Priority on init: after the plugins that register types on init 10. */
	const PRIORITY = 15;

	/**
	 * Hooks while the module runs. When the module starts after that point of init (the
	 * setup wizard turning it on), the types are registered at once.
	 *
	 * @return void
	 */
	public static function boot() {
		global $wp_filter;
		$late = did_action( 'init' ) && ( ! doing_action( 'init' ) || $wp_filter['init']->current_priority() >= self::PRIORITY );
		if ( $late ) {
			self::register();
		} else {
			add_action( 'init', array( __CLASS__, 'register' ), self::PRIORITY );
		}
		add_action( 'wp_after_insert_post', array( __CLASS__, 'order_meta' ), 10, 2 );
	}

	/**
	 * Registers the active types, their taxonomies and meta.
	 *
	 * @return void
	 */
	public static function register() {
		$taxonomies = array();
		foreach ( array_keys( ARNSMESU_Listings::types() ) as $post_type ) {
			$definition = ARNSMESU_Listings::definition( $post_type );
			register_post_type( $post_type, self::post_type_args( $definition['post_type'] ) );
			self::register_meta( $post_type, $definition['fields'] );
			foreach ( $definition['taxonomies'] as $taxonomy => $taxonomy_definition ) {
				if ( ! isset( $taxonomies[ $taxonomy ] ) ) {
					$taxonomies[ $taxonomy ] = array(
						'definition' => $taxonomy_definition,
						'types'      => array(),
					);
				}
				$taxonomies[ $taxonomy ]['types'][] = $post_type;
			}
		}
		foreach ( $taxonomies as $taxonomy => $data ) {
			register_taxonomy( $taxonomy, $data['types'], self::taxonomy_args( $data['definition'] ) );
		}
	}

	/**
	 * Arguments of register_post_type() for a type definition.
	 *
	 * @param array $type The definition's "post_type".
	 * @return array
	 */
	private static function post_type_args( array $type ) {
		$plural   = $type['plural'];
		$singular = $type['singular'];
		$public   = ! empty( $type['public'] );
		// A type listed under another type's menu (agents under properties) while that type is on.
		$menu = true;
		if ( '' !== $type['menu'] && null !== ARNSMESU_Listings::profile( $type['menu'] ) ) {
			$menu = 'edit.php?post_type=' . $type['menu'];
		}
		return array(
			'labels'              => array(
				'name'               => $plural,
				'singular_name'      => $singular,
				'menu_name'          => $plural,
				/* translators: %s: plural name of a listing type, e.g. Listings. */
				'all_items'          => sprintf( __( 'All %s', 'arn-smart-site-utilities-for-elementor' ), $plural ),
				/* translators: %s: singular name of a listing type, e.g. Listing. */
				'add_new_item'       => sprintf( __( 'Add New %s', 'arn-smart-site-utilities-for-elementor' ), $singular ),
				/* translators: %s: singular name of a listing type, e.g. Listing. */
				'edit_item'          => sprintf( __( 'Edit %s', 'arn-smart-site-utilities-for-elementor' ), $singular ),
				/* translators: %s: singular name of a listing type, e.g. Listing. */
				'new_item'           => sprintf( __( 'New %s', 'arn-smart-site-utilities-for-elementor' ), $singular ),
				/* translators: %s: singular name of a listing type, e.g. Listing. */
				'view_item'          => sprintf( __( 'View %s', 'arn-smart-site-utilities-for-elementor' ), $singular ),
				/* translators: %s: plural name of a listing type, e.g. Listings. */
				'view_items'         => sprintf( __( 'View %s', 'arn-smart-site-utilities-for-elementor' ), $plural ),
				/* translators: %s: plural name of a listing type, e.g. Listings. */
				'search_items'       => sprintf( __( 'Search %s', 'arn-smart-site-utilities-for-elementor' ), $plural ),
				/* translators: %s: plural name of a listing type, e.g. Listings. */
				'not_found'          => sprintf( __( 'No %s found.', 'arn-smart-site-utilities-for-elementor' ), $plural ),
				/* translators: %s: plural name of a listing type, e.g. Listings. */
				'not_found_in_trash' => sprintf( __( 'No %s found in Trash.', 'arn-smart-site-utilities-for-elementor' ), $plural ),
			),
			'public'              => $public,
			'publicly_queryable'  => $public,
			'exclude_from_search' => ! $public,
			'show_in_nav_menus'   => $public,
			'show_ui'             => true,
			'show_in_menu'        => $menu,
			'show_in_rest'        => true,
			'menu_icon'           => $type['icon'],
			'has_archive'         => $public && ! empty( $type['archive'] ) ? $type['slug'] : false,
			'rewrite'             => $public ? array(
				'slug'       => $type['slug'],
				'with_front' => false,
			) : false,
			'supports'            => $type['supports'],
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		);
	}

	/**
	 * Arguments of register_taxonomy() for a taxonomy definition.
	 *
	 * @param array $taxonomy Taxonomy definition.
	 * @return array
	 */
	private static function taxonomy_args( array $taxonomy ) {
		$plural   = $taxonomy['plural'];
		$singular = $taxonomy['singular'];
		$public   = ! empty( $taxonomy['public'] );
		$labels   = array(
			'name'          => $plural,
			'singular_name' => $singular,
			'menu_name'     => $plural,
			/* translators: %s: plural name of a taxonomy, e.g. Locations. */
			'all_items'     => sprintf( __( 'All %s', 'arn-smart-site-utilities-for-elementor' ), $plural ),
			/* translators: %s: singular name of a taxonomy, e.g. Location. */
			'edit_item'     => sprintf( __( 'Edit %s', 'arn-smart-site-utilities-for-elementor' ), $singular ),
			/* translators: %s: singular name of a taxonomy, e.g. Location. */
			'view_item'     => sprintf( __( 'View %s', 'arn-smart-site-utilities-for-elementor' ), $singular ),
			/* translators: %s: singular name of a taxonomy, e.g. Location. */
			'update_item'   => sprintf( __( 'Update %s', 'arn-smart-site-utilities-for-elementor' ), $singular ),
			/* translators: %s: singular name of a taxonomy, e.g. Location. */
			'add_new_item'  => sprintf( __( 'Add New %s', 'arn-smart-site-utilities-for-elementor' ), $singular ),
			/* translators: %s: singular name of a taxonomy, e.g. Location. */
			'new_item_name' => sprintf( __( 'New %s Name', 'arn-smart-site-utilities-for-elementor' ), $singular ),
			/* translators: %s: plural name of a taxonomy, e.g. Locations. */
			'search_items'  => sprintf( __( 'Search %s', 'arn-smart-site-utilities-for-elementor' ), $plural ),
			/* translators: %s: plural name of a taxonomy, e.g. Locations. */
			'not_found'     => sprintf( __( 'No %s found.', 'arn-smart-site-utilities-for-elementor' ), $plural ),
		);
		if ( ! empty( $taxonomy['hierarchical'] ) ) {
			/* translators: %s: singular name of a taxonomy, e.g. Location. */
			$labels['parent_item'] = sprintf( __( 'Parent %s', 'arn-smart-site-utilities-for-elementor' ), $singular );
		}
		return array(
			'labels'             => $labels,
			'hierarchical'       => ! empty( $taxonomy['hierarchical'] ),
			'public'             => $public,
			'publicly_queryable' => $public,
			'show_in_nav_menus'  => $public,
			'show_ui'            => true,
			'show_admin_column'  => ! empty( $taxonomy['column'] ),
			'show_in_rest'       => true,
			'rewrite'            => $public ? array(
				'slug'       => $taxonomy['slug'],
				'with_front' => false,
			) : false,
		);
	}

	/**
	 * Registers the meta of a type's fields (cleaned by their field type) and of the
	 * module; none of it is shown in REST (phones and e-mails stay where the field allows).
	 * Who may edit the post may edit its fields; the module's own keys only who may also edit
	 * the posts of others of the type (can_edit_module_meta()).
	 *
	 * @param string $post_type Post type.
	 * @param array  $fields    Field definitions.
	 * @return void
	 */
	private static function register_meta( $post_type, array $fields ) {
		foreach ( $fields as $key => $field ) {
			register_post_meta(
				$post_type,
				$key,
				array(
					'type'              => 'choices' === $field['type'] ? 'array' : 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => array( 'ARNSMESU_Listings_Fields', 'sanitize_meta' ),
					'auth_callback'     => array( 'ARNSMESU_Listings_Fields', 'can_edit_meta' ),
				)
			);
		}
		foreach ( self::module_meta() as $key => $callback ) {
			register_post_meta(
				$post_type,
				$key,
				array(
					'type'              => 'absint' === $callback ? 'integer' : 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => $callback,
					'auth_callback'     => array( __CLASS__, 'can_edit_module_meta' ),
				)
			);
		}
	}

	/**
	 * The auth callback of the module's own meta keys (module_meta()): who may edit the post
	 * and the posts of others of its type. Owners never write these values themselves (the
	 * module does), so an owner cannot mark a listing paid or featured or move its expiry
	 * through the meta APIs (XML-RPC custom fields, the Custom Fields box).
	 *
	 * @param bool   $allowed  Allowed so far.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post ID.
	 * @param int    $user_id  User ID.
	 * @return bool
	 */
	public static function can_edit_module_meta( $allowed, $meta_key, $post_id, $user_id ) {
		$object = get_post_type_object( (string) get_post_type( (int) $post_id ) );
		return $object && user_can( (int) $user_id, 'edit_post', (int) $post_id ) && user_can( (int) $user_id, $object->cap->edit_others_posts );
	}

	/**
	 * The module's own meta keys of a listing and how each is cleaned.
	 *
	 * @return array<string,callable>
	 */
	public static function module_meta() {
		return array(
			ARNSMESU_Listings_Status::META_STATE    => 'sanitize_key',
			ARNSMESU_Listings_Status::META_STATE_AT => 'absint',
			ARNSMESU_Listings_Expiry::META_EXPIRES  => 'absint',
			ARNSMESU_Listings_Expiry::META_REMINDED => 'absint',
			ARNSMESU_Listings::META_RANK            => 'absint',
			ARNSMESU_Listings::META_SORT            => 'absint',
			ARNSMESU_Listings::META_SOURCE          => 'sanitize_text_field',
			ARNSMESU_Listings::META_GUEST_EMAIL     => 'sanitize_email',
			ARNSMESU_Listings::META_GUEST_KEY       => array( __CLASS__, 'clean_hash' ),
			ARNSMESU_Listings::META_REJECT_REASON   => 'sanitize_textarea_field',
			ARNSMESU_Listings_Payments::META_PAID   => 'sanitize_key',
		);
	}

	/**
	 * A stored manage key hash: 64 hex characters or ''.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_hash( $value ) {
		$value = is_scalar( $value ) ? strtolower( (string) $value ) : '';
		return preg_match( '/^[a-f0-9]{64}$/', $value ) ? $value : '';
	}

	/**
	 * wp_after_insert_post: every listing has its rank (0 unless featured) and, once
	 * published, its time for "newest" first, so ordering by them never drops a listing.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function order_meta( $post_id, $post ) {
		if ( ! ARNSMESU_Listings::is_listing( $post ) ) {
			return;
		}
		if ( ! metadata_exists( 'post', $post_id, ARNSMESU_Listings::META_RANK ) ) {
			add_post_meta( $post_id, ARNSMESU_Listings::META_RANK, 0, true );
		}
		if ( 'publish' === $post->post_status && ! metadata_exists( 'post', $post_id, ARNSMESU_Listings::META_SORT ) ) {
			add_post_meta( $post_id, ARNSMESU_Listings::META_SORT, (int) get_post_time( 'U', true, $post ), true );
		}
	}

	/* Rewrite rules ------------------------------------------------------------ */

	/**
	 * Fingerprint of the active types and their addresses; '' when none is active.
	 *
	 * @return string
	 */
	public static function signature() {
		$parts = array();
		foreach ( array_keys( ARNSMESU_Listings::types() ) as $post_type ) {
			$definition = ARNSMESU_Listings::definition( $post_type );
			$parts[]    = $post_type . ':' . $definition['post_type']['slug'] . ':' . (int) $definition['post_type']['public'] . ':' . (int) $definition['post_type']['archive'];
			foreach ( $definition['taxonomies'] as $taxonomy => $taxonomy_definition ) {
				$parts[] = $taxonomy . ':' . $taxonomy_definition['slug'];
			}
		}
		return $parts ? md5( implode( '|', $parts ) ) : '';
	}

	/**
	 * admin_init: flushes the rewrite rules once after the set of types changed.
	 *
	 * @return void
	 */
	public static function maybe_flush() {
		$signature = self::signature();
		if ( (string) get_option( self::REWRITE_OPTION, '' ) === $signature ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( self::REWRITE_OPTION, $signature, true );
	}
}
