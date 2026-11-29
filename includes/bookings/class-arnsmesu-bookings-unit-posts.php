<?php
/**
 * Bookings (VDX-F-077, konaklama-d/PLAN.md 9 "Free'de birim sayfası"): the public pages of the
 * units and tours of stays and rentals. This plugin has no Dynamic Content, so the module
 * registers plain post types for them itself, under the keys ARN Smart Vendix uses with Dynamic
 * Content (tr_unit for rooms, cottages, cars, boats and vehicles; tr_tour for tours), so the
 * posts stay where they are after a move to Vendix (as the listing types do).
 *
 * - The types are those the travel demo set up (option OPTION, autoloaded: key => plural,
 *   singular and address slug, with the features taxonomy of the type); nothing is registered
 *   while the option is empty. A post type of the same key another plugin registers (ARN Smart
 *   Vendix after a move) is left to it. Registered on init (priority PRIORITY) on every request,
 *   also while ARN Smart Vendix runs the bookings module, so the pages stay reachable.
 * - A type has a title, content, featured image, excerpt and an order; its gallery is the field
 *   GALLERY_META (attachment IDs, comma-separated) and its features are terms of its taxonomy.
 * - The single page shows, under the content, the features and the gallery and, while this
 *   copy runs the module, the availability calendar and the booking form of the unit (the Stay
 *   widgets find the unit through resources.post_id) or the booking form of the tour's service
 *   (services.post_id). No template of this plugin is needed: the theme's single page is used.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Unit_Posts {

	/** Option (autoloaded): post type key => definition of the types the demo set up. */
	const OPTION = 'arnsmesu_bk_unit_types';

	/** The keys this module may register: units of stays and rentals, tours. */
	const TYPES = array( 'tr_unit', 'tr_tour' );

	/** Meta of a page's gallery: attachment IDs, comma-separated. */
	const GALLERY_META = 'tr_gallery';

	/** Priority on init: after the plugins that register their types on init 10. */
	const PRIORITY = 15;

	/** @var string[] The types this request registered (a type another plugin has is not this module's). */
	private static $registered = array();

	/**
	 * Hooks of the module (ARNSMESU_Bookings::boot()). When the module starts after that point of
	 * init (the setup wizard setting the types up), the types are registered at once.
	 *
	 * @return void
	 */
	public static function init() {
		global $wp_filter;
		$late = did_action( 'init' ) && ( ! doing_action( 'init' ) || $wp_filter['init']->current_priority() >= self::PRIORITY );
		if ( $late ) {
			self::register();
		} else {
			add_action( 'init', array( __CLASS__, 'register' ), self::PRIORITY );
		}
		add_filter( 'the_content', array( __CLASS__, 'content' ) );
	}

	/**
	 * The stored types, each with all its keys (an entry that is not well formed is left out).
	 *
	 * @return array<string,array> Key => plural, singular, slug, taxonomy (key, plural, singular, slug; or empty).
	 */
	public static function types() {
		$stored = get_option( self::OPTION, array() );
		$types  = array();
		foreach ( is_array( $stored ) ? $stored : array() as $key => $type ) {
			if ( ! in_array( $key, self::TYPES, true ) || ! is_array( $type ) || empty( $type['plural'] ) || empty( $type['singular'] ) || empty( $type['slug'] ) ) {
				continue;
			}
			$taxonomy = isset( $type['taxonomy'] ) && is_array( $type['taxonomy'] ) && ! empty( $type['taxonomy']['key'] ) && ! empty( $type['taxonomy']['plural'] ) ? $type['taxonomy'] : array();
			$types[ $key ] = array(
				'plural'   => (string) $type['plural'],
				'singular' => (string) $type['singular'],
				'slug'     => sanitize_title( (string) $type['slug'] ),
				'taxonomy' => $taxonomy ? array(
					'key'      => sanitize_key( (string) $taxonomy['key'] ),
					'plural'   => (string) $taxonomy['plural'],
					'singular' => isset( $taxonomy['singular'] ) ? (string) $taxonomy['singular'] : (string) $taxonomy['plural'],
					'slug'     => sanitize_title( isset( $taxonomy['slug'] ) ? (string) $taxonomy['slug'] : (string) $taxonomy['key'] ),
				) : array(),
			);
		}
		return $types;
	}

	/**
	 * Sets types up (the demo's content model), keeping the others, and registers them now.
	 *
	 * @param array<string,array> $types Key => plural, singular, slug, taxonomy.
	 * @return string[] The keys set up.
	 */
	public static function add( array $types ) {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( $types as $key => $type ) {
			if ( in_array( $key, self::TYPES, true ) && is_array( $type ) ) {
				$stored[ $key ] = $type;
			}
		}
		update_option( self::OPTION, $stored, true );
		self::register();
		return array_values( array_intersect( array_keys( self::types() ), array_keys( $types ) ) );
	}

	/**
	 * Takes types away (Undo setup of the demo that set them up).
	 *
	 * @param string[] $keys Post type keys.
	 * @return void
	 */
	public static function remove( array $keys ) {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? array_diff_key( $stored, array_flip( $keys ) ) : array();
		if ( $stored ) {
			update_option( self::OPTION, $stored, true );
		} else {
			delete_option( self::OPTION );
		}
	}

	/**
	 * Registers the stored types and their taxonomies (a key another plugin registered is left to it).
	 *
	 * @return void
	 */
	public static function register() {
		foreach ( self::types() as $key => $type ) {
			if ( post_type_exists( $key ) ) {
				continue;
			}
			self::$registered[] = $key;
			register_post_type(
				$key,
				array(
					'labels'          => array(
						'name'          => $type['plural'],
						'singular_name' => $type['singular'],
						'menu_name'     => $type['plural'],
						/* translators: %s: plural name of a content type, e.g. Rooms. */
						'all_items'     => sprintf( __( 'All %s', 'arn-smart-site-utilities-for-elementor' ), $type['plural'] ),
						/* translators: %s: singular name of a content type, e.g. Room. */
						'add_new_item'  => sprintf( __( 'Add New %s', 'arn-smart-site-utilities-for-elementor' ), $type['singular'] ),
						/* translators: %s: singular name of a content type, e.g. Room. */
						'edit_item'     => sprintf( __( 'Edit %s', 'arn-smart-site-utilities-for-elementor' ), $type['singular'] ),
						/* translators: %s: singular name of a content type, e.g. Room. */
						'view_item'     => sprintf( __( 'View %s', 'arn-smart-site-utilities-for-elementor' ), $type['singular'] ),
					),
					'public'          => true,
					'show_in_rest'    => true,
					'menu_icon'       => 'tr_tour' === $key ? 'dashicons-location-alt' : 'dashicons-building',
					'has_archive'     => false,
					'rewrite'         => array(
						'slug'       => $type['slug'],
						'with_front' => false,
					),
					'supports'        => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'page-attributes' ),
					'capability_type' => 'post',
					'map_meta_cap'    => true,
				)
			);
			register_post_meta(
				$key,
				self::GALLERY_META,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => array( __CLASS__, 'clean_gallery' ),
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
				)
			);
			if ( $type['taxonomy'] && ! taxonomy_exists( $type['taxonomy']['key'] ) ) {
				register_taxonomy(
					$type['taxonomy']['key'],
					array( $key ),
					array(
						'labels'            => array(
							'name'          => $type['taxonomy']['plural'],
							'singular_name' => $type['taxonomy']['singular'],
						),
						'public'            => false,
						'show_ui'           => true,
						'show_admin_column' => true,
						'show_in_rest'      => true,
						'hierarchical'      => false,
						'rewrite'           => false,
					)
				);
			}
		}
	}

	/**
	 * A stored gallery: attachment IDs, comma-separated.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_gallery( $value ) {
		$ids = is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' );
		return implode( ',', array_filter( array_map( 'absint', $ids ) ) );
	}

	/**
	 * the_content of a unit or tour page shown on its own: the features, the gallery and the way
	 * to book it.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function content( $content ) {
		$post  = get_post();
		$types = self::types();
		if ( ! $post || ! in_array( $post->post_type, self::$registered, true ) || ! isset( $types[ $post->post_type ] ) || ! is_singular( $post->post_type ) || ! in_the_loop() || ! is_main_query() || (int) get_queried_object_id() !== (int) $post->ID ) {
			return $content;
		}
		$type  = $types[ $post->post_type ];
		$html  = '';
		if ( $type['taxonomy'] ) {
			// The features are not public terms: their names only, without links.
			$terms = wp_get_post_terms( $post->ID, $type['taxonomy']['key'], array( 'fields' => 'names' ) );
			if ( is_array( $terms ) && $terms ) {
				$html .= '<p class="arnsmesu-unit__features"><strong>' . esc_html( $type['taxonomy']['plural'] ) . ':</strong> ' . esc_html( implode( ', ', $terms ) ) . '</p>';
			}
		}
		$gallery = self::clean_gallery( get_post_meta( $post->ID, self::GALLERY_META, true ) );
		if ( '' !== $gallery ) {
			$html .= gallery_shortcode(
				array(
					'ids'     => $gallery,
					'columns' => 3,
					'size'    => 'medium_large',
					'link'    => 'file',
				)
			);
		}
		if ( ARNSMESU_Bookings::runs_here() ) {
			$html .= self::booking( $post );
		}
		return $content . $html;
	}

	/**
	 * The way to book a page: a unit's calendar and Stay booking form, or the booking form of the
	 * tour's service; nothing while the page is linked to no row.
	 *
	 * @param WP_Post $post Unit or tour page.
	 * @return string HTML.
	 */
	private static function booking( WP_Post $post ) {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return '';
		}
		if ( 'tr_tour' === $post->post_type ) {
			$service = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE post_id = %d AND status = %s ORDER BY id ASC LIMIT 1', ARNSMESU_Bookings_Schema::table( 'services' ), $post->ID, 'active' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return $service ? ARNSMESU_Bookings_Front::render( array( 'service' => $service ) ) : '';
		}
		if ( null === ARNSMESU_Bookings_Stay_Front::unit( 0 ) ) {
			return '';
		}
		ob_start();
		ARNSMESU_Bookings_Stay_Front::calendar(
			array(
				'resource' => 0,
				'months'   => 2,
				'select'   => true,
			)
		);
		ARNSMESU_Bookings_Stay_Front::booking( array( 'resource' => 0 ) );
		return (string) ob_get_clean();
	}
}
