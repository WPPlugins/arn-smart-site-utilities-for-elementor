<?php
/**
 * Condition picker: the search field that picks the single pages, posts and terms
 * of the Display rules of Header & Footer (the same field as in ARN Smart Vendix).
 *
 * The field asks the site as one types (REST: GET
 * arn-smart-site-utilities-for-elementor/v1/condition-picks, cookie authentication
 * with the REST nonce):
 *   pages, posts and products   by title (products also by SKU), newest first
 *   categories, tags and terms  by name, and the children of a term whose name
 *                               matches ("Sports" finds News › Sports › Football)
 *   any of them                 by its ID ("412" or "#412")
 * An empty field gives the most used terms, or the latest posts.
 *
 * Who may ask: the capability of the Header & Footer screens (edit_theme_options).
 * A user is shown only what WordPress lets that user read (read_post): drafts and
 * pending items of others with the "edit others" capability of their post type,
 * scheduled ones with "edit others" and "edit published", private ones with its
 * "read private" capability; the Trash never. The line under a page names only the
 * parents the user may read. Names come as plain text (WordPress keeps "&" in names
 * as "&amp;"); the script writes them as text.
 *
 * Saved values come with the screen under their names (names()), read for every
 * rule of the screen in a few queries (prime()). An item that no longer exists
 * shows as "Not found (#412)"; its rule stays until it is removed, since the item
 * may come back from the Trash.
 *
 * A rule keeps one value (post:12, term:31): the field holds several values and
 * the screen saves them as several rules, as the comma separated IDs before.
 *
 * Nothing of this runs for visitors: the route answers REST requests only, and
 * the script and the style load on the screen that uses them.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Condition_Picker {

	const ROUTE_NAMESPACE = 'arn-smart-site-utilities-for-elementor/v1';
	const ROUTE           = '/condition-picks';

	/** The "type" of the requests: the screen they come from, Header & Footer. */
	const HF_TYPE = 'header-footer';

	/** Results of a page, and of the most used items of an empty field. */
	const PER_PAGE  = 20;
	const MOST_USED = 8;

	/** Longest search text kept (letters), and the most terms one search orders. */
	const SEARCH_LENGTH = 100;
	const MAX_TERMS     = 500;
	const MAX_PAGE      = 1000;

	/**
	 * Kinds of the Display rules of Header & Footer: post:<ID> (every public post type
	 * but media and Elementor templates) and term:<ID> (every public taxonomy but post
	 * formats).
	 */
	const HF_KINDS = array(
		'post:' => 'hf_post',
		'term:' => 'hf_term',
	);

	/** The taxonomies whose terms a chip names without the taxonomy (the others say "Tag", "Brand"). */
	const MAIN_TAXONOMIES = array( 'category', 'product_cat' );

	/* The route ------------------------------------------------------------------ */

	public static function register_routes() {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'answer' ),
				'permission_callback' => array( __CLASS__, 'permission' ),
				'args'                => array(
					'type'   => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( self::HF_TYPE ),
					),
					'kind'   => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array_values( self::HF_KINDS ),
					),
					'search' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => array( __CLASS__, 'clean_search' ),
					),
					'page'   => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
						'maximum' => self::MAX_PAGE,
					),
				),
			)
		);
	}

	/**
	 * The capability of the Header & Footer screens (ARNSMESU_HF_Admin::CAP; that class
	 * loads for wp-admin requests only, not for REST ones). WordPress answers 401 to a
	 * visitor who is not logged in (a cookie without the REST nonce counts as that)
	 * and 403 to a user without it.
	 *
	 * @return bool
	 */
	public static function permission() {
		return current_user_can( 'edit_theme_options' );
	}

	/**
	 * The search text: without tags and line breaks, at most SEARCH_LENGTH letters.
	 *
	 * @param mixed $value Raw parameter.
	 * @return string
	 */
	public static function clean_search( $value ) {
		$text = wp_check_invalid_utf8( wp_strip_all_tags( is_string( $value ) ? $value : '' ) );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return mb_substr( $text, 0, self::SEARCH_LENGTH );
	}

	/**
	 * Results of a search (the route allows the kinds of HF_KINDS only).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function answer( WP_REST_Request $request ) {
		return rest_ensure_response( self::results( (string) $request['kind'], (string) $request['search'], (int) $request['page'] ) );
	}

	/* Searching ---------------------------------------------------------------- */

	/**
	 * A page of results:
	 *   items    array( value, label, context (beside the name on a chip), type, group,
	 *            path, status, meta, thumb )
	 *   total    how many there are; more: whether a next page has some
	 *   heading  "Most used" or "Latest" for an empty search, '' for a search
	 *
	 * @param string $kind   Kind of values: hf_post or hf_term.
	 * @param string $search Search text ('' for the most used ones).
	 * @param int    $page   Page, from 1.
	 * @return array
	 */
	public static function results( $kind, $search, $page ) {
		$search = self::clean_search( $search );
		$page   = max( 1, (int) $page );
		if ( 'hf_term' === $kind ) {
			return self::term_results( $search, $page );
		}
		return self::post_results( $search, $page );
	}

	/** The answer of a page of results. */
	private static function page_of( array $items, $total, $page, $heading ) {
		return array(
			'items'   => $items,
			'total'   => (int) $total,
			'page'    => (int) $page,
			'more'    => '' === $heading && $page * self::PER_PAGE < $total,
			'heading' => $heading,
		);
	}

	/**
	 * An ID search: "#412" asks for that ID only, "412" for that ID first and the
	 * names with these digits. array( ID or 0, whether only the ID is asked for ).
	 *
	 * @param string $search Search text.
	 * @return array{0:int,1:bool}
	 */
	private static function id_search( $search ) {
		if ( preg_match( '/^(#)?(\d{1,12})$/', $search, $match ) ) {
			return array( (int) $match[2], '#' === $match[1] );
		}
		return array( 0, false );
	}

	/** Whether a text is long enough to search names (two letters). */
	private static function searchable_text( $search ) {
		return mb_strlen( $search ) >= 2;
	}

	/** A name as plain text: WordPress keeps "&" in term and display names, and in titles saved without unfiltered_html, as "&amp;". */
	private static function plain( $name ) {
		return html_entity_decode( (string) $name, ENT_QUOTES, 'UTF-8' );
	}

	/* Terms */

	/**
	 * The taxonomies of the terms of the rules: every public taxonomy but post formats.
	 *
	 * @return string[]
	 */
	private static function taxonomies() {
		return array_values( array_diff( get_taxonomies( array( 'public' => true ) ), array( 'post_format' ) ) );
	}

	private static function term_results( $search, $page ) {
		$taxonomies = self::taxonomies();
		if ( ! $taxonomies ) {
			return self::page_of( array(), 0, $page, '' );
		}
		if ( '' === $search ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomies,
					'hide_empty' => false,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'number'     => self::MOST_USED,
				)
			);
			$total = wp_count_terms(
				array(
					'taxonomy'   => $taxonomies,
					'hide_empty' => false,
				)
			);
			return self::page_of( self::term_items( is_array( $terms ) ? $terms : array() ), is_numeric( $total ) ? (int) $total : 0, 1, __( 'Most used', 'arn-smart-site-utilities-for-elementor' ) );
		}
		// Rank of each term found: 0 the ID, 1 the name starts with the text, 2 the name has it, 3 a parent's name has it.
		$ranks             = array();
		list( $id, $only ) = self::id_search( $search );
		if ( $id ) {
			$term = get_term( $id );
			if ( $term instanceof WP_Term && in_array( $term->taxonomy, $taxonomies, true ) ) {
				$ranks[ $term->term_id ] = 0;
			}
		}
		if ( ! $only && self::searchable_text( $search ) ) {
			$named = get_terms(
				array(
					'taxonomy'   => $taxonomies,
					'hide_empty' => false,
					'name__like' => $search,
					'number'     => self::MAX_TERMS,
				)
			);
			$named = is_array( $named ) ? $named : array();
			foreach ( $named as $term ) {
				if ( ! isset( $ranks[ $term->term_id ] ) ) {
					$ranks[ $term->term_id ] = 0 === mb_stripos( $term->name, $search ) ? 1 : 2;
				}
			}
			foreach ( $named as $term ) {
				if ( ! is_taxonomy_hierarchical( $term->taxonomy ) ) {
					continue;
				}
				$children = get_term_children( $term->term_id, $term->taxonomy );
				foreach ( is_array( $children ) ? $children : array() as $child ) {
					if ( ! isset( $ranks[ (int) $child ] ) && count( $ranks ) < self::MAX_TERMS ) {
						$ranks[ (int) $child ] = 3;
					}
				}
			}
		}
		if ( ! $ranks ) {
			return self::page_of( array(), 0, $page, '' );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomies,
				'hide_empty' => false,
				'include'    => array_keys( $ranks ),
				'number'     => 0,
			)
		);
		$terms = is_array( $terms ) ? $terms : array();
		$order = array_flip( $taxonomies );
		// The taxonomies in their order (categories, then tags), then the rank, the most used and the name.
		usort(
			$terms,
			static function ( $a, $b ) use ( $ranks, $order ) {
				return array( $order[ $a->taxonomy ], $ranks[ $a->term_id ], -$a->count, $a->name ) <=> array( $order[ $b->taxonomy ], $ranks[ $b->term_id ], -$b->count, $b->name );
			}
		);
		$shown = array_slice( $terms, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
		return self::page_of( self::term_items( $shown ), count( $terms ), $page, '' );
	}

	/**
	 * Result lines of terms.
	 *
	 * @param WP_Term[] $terms Terms.
	 * @return array[]
	 */
	private static function term_items( array $terms ) {
		self::prime_term_parents( $terms );
		$items = array();
		foreach ( $terms as $term ) {
			$taxonomy = get_taxonomy( $term->taxonomy );
			$count    = (int) $term->count;
			if ( $taxonomy && in_array( 'product', (array) $taxonomy->object_type, true ) ) {
				/* translators: %s: number of products. */
				$meta = sprintf( _n( '%s product', '%s products', $count, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $count ) );
			} else {
				/* translators: %s: number of posts. */
				$meta = sprintf( _n( '%s post', '%s posts', $count, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $count ) );
			}
			$items[] = array(
				'value'   => (string) $term->term_id,
				'label'   => self::plain( $term->name ),
				'context' => self::term_context( $term ),
				'type'    => $taxonomy ? $taxonomy->labels->singular_name : $term->taxonomy,
				'group'   => $taxonomy ? $taxonomy->labels->name : $term->taxonomy,
				'path'    => self::term_path( $term ),
				'status'  => '',
				'meta'    => $meta,
				'thumb'   => '',
			);
		}
		return $items;
	}

	/** The parents of terms (and theirs) in the cache, a query a level: their names make the paths. */
	private static function prime_term_parents( array $terms ) {
		for ( $level = 0; $level < 10 && $terms; $level++ ) {
			$parents = array();
			foreach ( $terms as $term ) {
				if ( $term instanceof WP_Term && $term->parent && false === wp_cache_get( $term->parent, 'terms' ) ) {
					$parents[] = (int) $term->parent;
				}
			}
			if ( ! $parents ) {
				return;
			}
			_prime_term_caches( array_unique( $parents ), false );
			$terms = array_filter( array_map( 'get_term', array_unique( $parents ) ) );
		}
	}

	/** "News › Sports › Football" for a term with parents, '' for a term without one. */
	private static function term_path( WP_Term $term ) {
		$names = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, $term->taxonomy );
			if ( $ancestor instanceof WP_Term ) {
				$names[] = self::plain( $ancestor->name );
			}
		}
		if ( ! $names ) {
			return '';
		}
		$names[] = self::plain( $term->name );
		return implode( ' › ', $names );
	}

	/** What a chip says beside the name of a term: its parent "(News)", else "Tag" or "Brand" (nothing for a category). */
	private static function term_context( WP_Term $term ) {
		$parent = $term->parent ? get_term( $term->parent, $term->taxonomy ) : null;
		if ( $parent instanceof WP_Term ) {
			return '(' . self::plain( $parent->name ) . ')';
		}
		if ( in_array( $term->taxonomy, self::MAIN_TAXONOMIES, true ) ) {
			return '';
		}
		$taxonomy = get_taxonomy( $term->taxonomy );
		return $taxonomy ? $taxonomy->labels->singular_name : $term->taxonomy;
	}

	/* Posts */

	/**
	 * The post types of the single pages of the rules: every public post type but
	 * media and Elementor templates.
	 *
	 * @return string[]
	 */
	private static function post_types() {
		return array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment', 'elementor_library', 'e-floating-buttons' ) ) );
	}

	/**
	 * The posts of the post types the current user may read, as SQL over the posts
	 * table "p": published ones; drafts and pending ones of others with the "edit
	 * others" capability of the type, scheduled ones of others with "edit others" and
	 * "edit published" (they count as published), private ones of others with its
	 * "read private" capability (WordPress's read_post); the user's own ones. Never the
	 * Trash, auto drafts or revisions. The SQL holds only placeholders; the values come
	 * separately, in their order. array( '', array() ) without a post type.
	 *
	 * @param string[] $post_types Post types.
	 * @return array{0: string, 1: array} The SQL and its values.
	 */
	private static function readable_sql( array $post_types ) {
		$user    = get_current_user_id();
		$drafts  = "p.post_status IN ('draft', 'pending')";
		$clauses = array();
		$values  = array();
		foreach ( $post_types as $post_type ) {
			$object = get_post_type_object( $post_type );
			if ( ! $object ) {
				continue;
			}
			$others    = current_user_can( $object->cap->edit_others_posts );
			// A post type without map_meta_cap has no "edit published" capability (Elementor's floating buttons): only the user's own scheduled ones.
			$published = isset( $object->cap->edit_published_posts ) && current_user_can( $object->cap->edit_published_posts );
			$statuses  = array( "p.post_status = 'publish'" );
			$values[]  = $post_type;
			if ( $others ) {
				$statuses[] = $drafts;
			} else {
				$statuses[] = "( {$drafts} AND p.post_author = %d )";
				$values[]   = $user;
			}
			if ( $others && $published ) {
				$statuses[] = "p.post_status = 'future'";
			} else {
				$statuses[] = "( p.post_status = 'future' AND p.post_author = %d )";
				$values[]   = $user;
			}
			if ( current_user_can( $object->cap->read_private_posts ) ) {
				$statuses[] = "p.post_status = 'private'";
			} else {
				$statuses[] = "( p.post_status = 'private' AND p.post_author = %d )";
				$values[]   = $user;
			}
			$clauses[] = 'p.post_type = %s AND ( ' . implode( ' OR ', $statuses ) . ' )';
		}
		return array( $clauses ? '( ( ' . implode( ' ) OR ( ', $clauses ) . ' ) )' : '', $values );
	}

	private static function post_results( $search, $page ) {
		global $wpdb;
		list( $where, $values ) = self::readable_sql( self::post_types() );
		if ( '' === $where ) {
			return self::page_of( array(), 0, $page, '' );
		}
		$heading      = '';
		$order        = 'p.post_date DESC, p.ID DESC';
		$order_values = array();
		$limit        = self::MOST_USED;
		$offset       = 0;
		if ( '' === $search ) {
			$heading = __( 'Latest', 'arn-smart-site-utilities-for-elementor' );
		} else {
			list( $id, $only ) = self::id_search( $search );
			$matches           = array();
			if ( $id ) {
				$matches[] = 'p.ID = %d';
				$values[]  = $id;
			}
			if ( ! $only && self::searchable_text( $search ) ) {
				$like      = '%' . $wpdb->esc_like( $search ) . '%';
				$matches[] = 'p.post_title LIKE %s';
				$values[]  = $like;
				// Products also by SKU (WooCommerce).
				$matches[] = "p.ID IN ( SELECT sku.post_id FROM %i sku WHERE sku.meta_key = '_sku' AND sku.meta_value LIKE %s )";
				$values[]  = $wpdb->postmeta;
				$values[]  = $like;
			}
			if ( ! $matches ) {
				return self::page_of( array(), 0, $page, '' );
			}
			$where .= ' AND ( ' . implode( ' OR ', $matches ) . ' )';
			// The ID first, then the titles that start with the text, then the newest.
			$order        = 'CASE WHEN p.ID = %d THEN 0 WHEN p.post_title LIKE %s THEN 1 ELSE 2 END, p.post_date DESC, p.ID DESC';
			$order_values = array( $id, $wpdb->esc_like( $search ) . '%' );
			$limit        = self::PER_PAGE;
			$offset       = ( $page - 1 ) * self::PER_PAGE;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where and $order hold only fixed SQL and placeholders; every value is bound by prepare(); screens only.
		// One line more than the page tells whether there are more; a first page without more needs no count.
		$ids  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM %i p WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d", array_merge( array( $wpdb->posts ), $values, $order_values, array( $limit + 1, $offset ) ) ) ) );
		$more = count( $ids ) > $limit;
		$ids  = array_slice( $ids, 0, $limit );
		if ( '' !== $search && 0 === $offset && ! $more ) {
			$total = count( $ids );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p WHERE {$where}", array_merge( array( $wpdb->posts ), $values ) ) );
		}
		// phpcs:enable
		return self::page_of( self::post_items( $ids ), $total, '' === $search ? 1 : $page, $heading );
	}

	/**
	 * Result lines of posts; a chip names the post type beside the title ("Page").
	 *
	 * @param int[] $ids Post IDs.
	 * @return array[]
	 */
	private static function post_items( array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		_prime_post_caches( $ids, true, true );
		self::prime_post_parents( $ids );
		$items = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$object  = get_post_type_object( $post->post_type );
			$status  = 'publish' === $post->post_status ? null : get_post_status_object( $post->post_status );
			$items[] = array(
				'value'   => (string) $post->ID,
				'label'   => self::post_title( $post ),
				'context' => $object ? $object->labels->singular_name : '',
				'type'    => $object ? $object->labels->singular_name : $post->post_type,
				'group'   => '',
				'path'    => self::post_path( $post ),
				'status'  => $status ? $status->label : '',
				'meta'    => '#' . $post->ID,
				'thumb'   => 'product' === $post->post_type ? (string) get_the_post_thumbnail_url( $post, 'thumbnail' ) : '',
			);
		}
		return $items;
	}

	/** The parents of pages (and theirs) in the cache, a query a level: their titles make the paths. */
	private static function prime_post_parents( array $ids ) {
		for ( $level = 0; $level < 10 && $ids; $level++ ) {
			$parents = array();
			foreach ( $ids as $id ) {
				$post = get_post( $id );
				if ( $post && $post->post_parent ) {
					$parents[] = (int) $post->post_parent;
				}
			}
			$parents = array_unique( $parents );
			if ( ! $parents ) {
				return;
			}
			_prime_post_caches( $parents, false, false );
			$ids = $parents;
		}
	}

	/** The title of a post as written, as plain text (no "Private:" or "Protected:" before it). */
	private static function post_title( WP_Post $post ) {
		/* translators: %d: post ID. */
		return '' !== $post->post_title ? self::plain( $post->post_title ) : sprintf( __( '#%d (no title)', 'arn-smart-site-utilities-for-elementor' ), $post->ID );
	}

	/**
	 * The line under a post: the parents of a page ("About us › Team"), the SKU, the
	 * product type and the price of a product, the category and the date of a post.
	 * A parent the user may not read (a private or draft page of another user) is left
	 * out of the path.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function post_path( WP_Post $post ) {
		if ( is_post_type_hierarchical( $post->post_type ) ) {
			$titles = array();
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
				$ancestor = get_post( $ancestor_id );
				if ( $ancestor && current_user_can( 'read_post', $ancestor->ID ) ) {
					$titles[] = self::post_title( $ancestor );
				}
			}
			return $titles ? implode( ' › ', array_merge( $titles, array( self::post_title( $post ) ) ) ) : '';
		}
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			return self::product_line( $post );
		}
		$parts = array();
		if ( is_object_in_taxonomy( $post->post_type, 'category' ) ) {
			$categories = get_the_category( $post->ID );
			if ( $categories ) {
				$parts[] = self::plain( $categories[0]->name );
			}
		}
		$parts[] = get_the_date( '', $post );
		return implode( ' · ', array_filter( $parts ) );
	}

	/** "SKU KT29 · Variable product · ₺48,900.00" */
	private static function product_line( WP_Post $post ) {
		$product = wc_get_product( $post );
		if ( ! $product ) {
			return '';
		}
		$types = wc_get_product_types();
		$parts = array();
		if ( '' !== (string) $product->get_sku() ) {
			/* translators: %s: product SKU. */
			$parts[] = sprintf( __( 'SKU %s', 'arn-smart-site-utilities-for-elementor' ), $product->get_sku() );
		}
		$parts[] = isset( $types[ $product->get_type() ] ) ? $types[ $product->get_type() ] : $product->get_type();
		$parts[] = trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $product->get_price_html() ), ENT_QUOTES, 'UTF-8' ) ) );
		return implode( ' · ', array_filter( $parts ) );
	}

	/* Saved values ---------------------------------------------------------------- */

	/**
	 * The names of the values of saved rules whose values the field picks, as plain
	 * text: rule => array( label, context, missing ). An item that no longer exists (or
	 * is in the Trash) is "Not found (#412)" with missing true. The screen reads the
	 * items of its rules first (prime()).
	 *
	 * @param array $rules Include and exclude rules.
	 * @return array<string,array>
	 */
	public static function names( array $rules ) {
		$names = array();
		foreach ( array( 'include', 'exclude' ) as $list ) {
			foreach ( isset( $rules[ $list ] ) ? (array) $rules[ $list ] : array() as $rule ) {
				foreach ( self::HF_KINDS as $prefix => $kind ) {
					if ( 0 === strpos( $rule, $prefix ) && strlen( $rule ) > strlen( $prefix ) ) {
						$names[ $rule ] = self::name( $kind, (int) substr( $rule, strlen( $prefix ) ) );
						break;
					}
				}
			}
		}
		return $names;
	}

	/** The name of a saved value of a kind. */
	private static function name( $kind, $id ) {
		$label   = '';
		$context = '';
		if ( 'hf_term' === $kind ) {
			$term = get_term( $id );
			if ( $term instanceof WP_Term ) {
				$label   = self::plain( $term->name );
				$context = self::term_context( $term );
			}
		} else {
			$post = get_post( $id );
			if ( $post && 'trash' !== $post->post_status ) {
				$object  = get_post_type_object( $post->post_type );
				$label   = self::post_title( $post );
				$context = $object ? $object->labels->singular_name : '';
			}
		}
		return array(
			'label'   => '' !== $label ? $label : self::not_found( $id ),
			'context' => $context,
			'missing' => '' === $label,
		);
	}

	/**
	 * The name of a post or term a rule names that no longer exists: such a rule
	 * never matches; it stays until it is removed (the item may come back from the
	 * Trash).
	 *
	 * @param int|string $id ID the rule names.
	 * @return string
	 */
	public static function not_found( $id ) {
		/* translators: %s: ID of a post or term that no longer exists. */
		return sprintf( __( 'Not found (#%s)', 'arn-smart-site-utilities-for-elementor' ), $id );
	}

	/**
	 * Read the posts and terms (with their parents) the rules of a screen name into
	 * the caches, a query each, before their names are shown.
	 *
	 * @param array[] $rule_sets Include and exclude rules of each layout.
	 */
	public static function prime( array $rule_sets ) {
		$ids = array(
			'post' => array(),
			'term' => array(),
		);
		foreach ( $rule_sets as $rules ) {
			foreach ( array( 'include', 'exclude' ) as $list ) {
				foreach ( isset( $rules[ $list ] ) ? (array) $rules[ $list ] : array() as $rule ) {
					if ( preg_match( '/^(post|term):(\d+)$/', (string) $rule, $match ) ) {
						$ids[ $match[1] ][] = (int) $match[2];
					}
				}
			}
		}
		if ( $ids['post'] ) {
			_prime_post_caches( array_unique( $ids['post'] ), false, false );
		}
		if ( $ids['term'] ) {
			_prime_term_caches( array_unique( $ids['term'] ), false );
			self::prime_term_parents( array_filter( array_map( 'get_term', array_unique( $ids['term'] ) ) ) );
		}
	}

	/* The screens ------------------------------------------------------------------ */

	/**
	 * The style and the script of the field, with the address of the route, the REST
	 * nonce of the user, where a fresh nonce comes from (WordPress's rest-nonce action,
	 * for a page older than its nonce or a new login) and the texts. The screen's own
	 * script names "arnsmesu-condition-picker" among its dependencies.
	 */
	public static function enqueue() {
		wp_enqueue_style( 'arnsmesu-condition-picker', ARNSMESU_URL . 'assets/css/condition-picker.css', array(), ARNSMESU_VERSION );
		if ( wp_script_is( 'arnsmesu-condition-picker', 'registered' ) ) {
			return;
		}
		wp_register_script( 'arnsmesu-condition-picker', ARNSMESU_URL . 'assets/js/condition-picker.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			'arnsmesu-condition-picker',
			'arnsmesuConditionPicker',
			array(
				'url'      => rest_url( self::ROUTE_NAMESPACE . self::ROUTE ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'nonceUrl' => admin_url( 'admin-ajax.php?action=rest-nonce' ),
				'perPage'  => self::PER_PAGE,
				'kinds'    => self::kind_texts(),
				'text'     => array(
					'add'           => __( 'Add…', 'arn-smart-site-utilities-for-elementor' ),
					'searching'     => __( 'Searching…', 'arn-smart-site-utilities-for-elementor' ),
					'short'         => __( 'Type at least 2 letters.', 'arn-smart-site-utilities-for-elementor' ),
					'failed'        => __( 'The search did not work.', 'arn-smart-site-utilities-for-elementor' ),
					'failedHint'    => __( 'The server did not answer.', 'arn-smart-site-utilities-for-elementor' ),
					'retry'         => __( 'Try again', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: number of results the button shows more. */
					'more'          => __( 'Show %s more', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: 1: results shown, 2: all results. */
					'showing'       => __( 'Showing %1$s of %2$s. Type more to narrow it down.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: 1. */
					'result'        => __( '%s result', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: number of results. */
					'results'       => __( '%s results', 'arn-smart-site-utilities-for-elementor' ),
					'noResults'     => __( 'No results', 'arn-smart-site-utilities-for-elementor' ),
					'added'         => __( 'Added', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: name of the value, such as Sports. */
					'addedLive'     => __( '%s added', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: name of the value, such as Sports. */
					'removedLive'   => __( '%s removed', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: name of the value, such as Sports. */
					'remove'        => __( 'Remove %s', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: 1: name of the field, such as Categories or tags, 2: the chosen values. */
					'chosen'        => __( '%1$s, search. Chosen: %2$s.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: name of the field, such as Categories or tags. */
					'noneChosen'    => __( '%s, search. Nothing chosen yet.', 'arn-smart-site-utilities-for-elementor' ),
					'missingTitle'  => __( 'Not found: it was deleted or moved to the Trash. This condition never matches.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: ID of the item that is gone. */
					'missingRemove' => __( 'Not found, number %s. This condition never matches. Remove.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %s: ID of the item that is gone, such as #412. */
					'missingOne'    => __( '1 condition points to something that no longer exists (%s). It never matches. Remove it, or restore the item from the Trash.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: 1: number of conditions, 2: IDs of the items that are gone, such as #412, #415. */
					'missingMany'   => __( '%1$s conditions point to things that no longer exist (%2$s). They never match. Remove them, or restore the items from the Trash.', 'arn-smart-site-utilities-for-elementor' ),
					'keysMove'      => __( 'move', 'arn-smart-site-utilities-for-elementor' ),
					'keysAdd'       => __( 'add', 'arn-smart-site-utilities-for-elementor' ),
					'keysClose'     => __( 'close', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
	}

	/** The texts of each kind: the line of an empty field, the lines of no result (the screen names the field). */
	private static function kind_texts() {
		return array(
			'hf_post' => array(
				/* translators: %s: number of pages, posts and products. */
				'all'  => __( 'Type to search all %s pages, posts and products', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %s: the search text. */
				'none' => __( 'No pages or posts match “%s”.', 'arn-smart-site-utilities-for-elementor' ),
				'hint' => __( 'Check the spelling. Titles are searched; the Trash is not.', 'arn-smart-site-utilities-for-elementor' ),
			),
			'hf_term' => array(
				/* translators: %s: number of categories and tags. */
				'all'  => __( 'Type to search all %s categories and tags', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %s: the search text. */
				'none' => __( 'No categories or tags match “%s”.', 'arn-smart-site-utilities-for-elementor' ),
				'hint' => __( 'Check the spelling.', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
	}
}
