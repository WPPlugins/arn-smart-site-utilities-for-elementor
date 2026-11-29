<?php
/**
 * Memberships: members-only content (bilet-e/ONERI.md K27).
 *
 * A post or page says who reads it (_arnvx_ms_access): everyone (no meta) or members ("members":
 * any membership that gives access now, ARNSMESU_Memberships::has_access()). A rule of ARN Smart
 * Vendix for the members of some plans ("plans", _arnvx_ms_plans) is stricter than this plugin
 * can tell: here any member reads such a post, and the box on its edit screen keeps the rule as it
 * is unless the editor chooses "Everyone". Those who may read it: members, people who may edit it
 * and editors of other people's posts.
 *
 * Everyone else gets, in place of the text, the post's own excerpt (never one made from the text)
 * and a box with the links to join and to log in, and the post stays out of:
 * - lists: every WP_Query that is not the request of the post itself (search, archives, the wp/v2
 *   collections and search, the live results of ARN Header Search, other plugins' widgets) through
 *   pre_get_posts; feeds and embeds (of the post itself too) for everyone, as a feed reader or an
 *   embedding site is never logged in;
 * - the REST answer of the post and of each of its comments (wp/v2/<type>/<id>, wp/v2/comments/<id>:
 *   401, 403 when logged in), its oEmbed answer, the previous and next post links and its comments
 *   (the comments feed of the site for everyone);
 * - sitemaps (WordPress's, which this plugin's sitemap settings filter, and Yoast's) for everyone;
 * - Elementor's rendering of the post's builder content elsewhere (a Template widget, the
 *   [elementor-template] shortcode, a loop item) for those who may not read it.
 *
 * For everyone, this plugin makes no text from it (arnsmesu/content/is_restricted): no meta or
 * JSON-LD description and no notification text; its written excerpt and the SEO description typed
 * in its box still show.
 *
 * The page of a members-only post is noindex. Its page changes with who is logged in, so a page
 * cache must not keep it: DONOTCACHEPAGE and no-cache headers go out for a member who reads it; the
 * box of the others is the same for every visitor and may be cached.
 *
 * The posts with a rule are kept in an autoloaded option (post ID => type and plans), the same as
 * ARN Smart Vendix's, so a request without members-only content costs no query; the option follows
 * the rule meta however it is written (meta_hooks(): the box, a translation, a copy, an import)
 * and is built again from the meta when it is missing. WooCommerce products take no rule (the
 * Store API answers their text).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships_Access {

	/** Post meta: who reads the post (members, or plans from ARN Smart Vendix; none for everyone). */
	const META = '_arnvx_ms_access';

	/** Post meta: the plans of a "plans" rule (plan IDs; written by ARN Smart Vendix). */
	const META_PLANS = '_arnvx_ms_plans';

	/** Option (autoloaded): post ID => array( 'type' => post type, 'plans' => plan IDs, empty for any member ). */
	const OPTION = 'arnvx_ms_restricted';

	/** Nonce action and field of the box. */
	const NONCE = 'arnsmesu_ms_access';

	/** @var bool Whether the hooks are added. */
	private static $started = false;

	/** @var int[]|null Posts the current visitor may not read (per request). */
	private static $hidden = null;

	/**
	 * The gate's hooks (the module is on, or a post still has a rule: switching the module off does
	 * not open members-only content).
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$started ) {
			return;
		}
		self::$started = true;

		add_action( 'pre_get_posts', array( __CLASS__, 'exclude_from_query' ) );
		add_filter( 'get_previous_post_where', array( __CLASS__, 'adjacent_where' ) );
		add_filter( 'get_next_post_where', array( __CLASS__, 'adjacent_where' ) );
		add_action( 'pre_get_comments', array( __CLASS__, 'exclude_comments' ) );
		add_filter( 'comment_feed_where', array( __CLASS__, 'comment_feed_where' ) );
		add_filter( 'comments_open', array( __CLASS__, 'comments_open' ), 20, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_args' ), 30, 2 );
		add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( __CLASS__, 'sitemap_ids' ) );
		add_filter( 'oembed_request_post_id', array( __CLASS__, 'oembed_post_id' ) );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'rest_item' ), 10, 3 );
		// After every filter that builds the text (Elementor's builder output at 9, shortcodes at 11).
		add_filter( 'the_content', array( __CLASS__, 'gate_content' ), 9999 );
		// After wp_trim_excerpt (10), which makes an excerpt from the text.
		add_filter( 'get_the_excerpt', array( __CLASS__, 'gate_excerpt' ), 11, 2 );
		add_filter( 'elementor/frontend/builder_content_data', array( __CLASS__, 'elementor_data' ), 10, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'template_redirect', array( __CLASS__, 'single_request' ) );
		// Text this plugin makes from a post: meta and JSON-LD description, notifications (ARNSMESU_Meta::content_restricted()).
		add_filter( 'arnsmesu/content/is_restricted', array( __CLASS__, 'content_restricted' ), 10, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'forget_post' ) );
	}

	/**
	 * Hooks of the box on the edit screens (admin, module on).
	 *
	 * @return void
	 */
	public static function admin_init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'save_box' ), 10, 2 );
	}

	/* Rules ------------------------------------------------------------------------------- */

	/**
	 * The post types a rule may be set on: public types, not media, not WooCommerce products.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		// WooCommerce products are sold through their own APIs (the Store API answers their text to everyone).
		unset( $types['attachment'], $types['product'], $types[ ARNSMESU_Memberships_Plans::POST_TYPE ] );
		return array_values( $types );
	}

	/**
	 * Hooks that keep the list in step with the rule meta however it is written (the box, a
	 * translation plugin, a copy or an import), whether the module is on or off.
	 *
	 * @return void
	 */
	public static function meta_hooks() {
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 3 );
		}
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'maybe_rebuild' ) );
		}
	}

	/**
	 * added_post_meta, updated_post_meta, deleted_post_meta: a rule meta changed.
	 *
	 * @param int|int[] $meta_ids Meta IDs.
	 * @param int       $post_id  Post.
	 * @param string    $key      Meta key.
	 * @return void
	 */
	public static function meta_changed( $meta_ids, $post_id, $key ) {
		if ( self::META === $key || self::META_PLANS === $key ) {
			self::refresh( (int) $post_id );
		}
	}

	/**
	 * admin_init: a site whose list option is missing (a first start, or a reinstall after the data
	 * was deleted while the posts kept their rules) builds it once from the rule meta, for a manager.
	 *
	 * @return void
	 */
	public static function maybe_rebuild() {
		if ( false === get_option( self::OPTION, false ) && ARNSMESU_Memberships::can_manage() ) {
			self::rebuild();
		}
	}

	/**
	 * The posts with a rule. The list is written autoloaded, so a site without it asks no query
	 * (get_option() would ask the database for the missing option on every request; the module's
	 * start asks this on every request, also while the module is off).
	 *
	 * @return array<int,array{type:string,plans:int[]}>
	 */
	public static function restricted() {
		if ( ! array_key_exists( self::OPTION, wp_load_alloptions() ) ) {
			return array();
		}
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * A post's rule.
	 *
	 * @param int $post_id Post.
	 * @return array|null array( 'type', 'plans' ), null for everyone.
	 */
	public static function rule( $post_id ) {
		$list = self::restricted();
		return isset( $list[ (int) $post_id ] ) && is_array( $list[ (int) $post_id ] ) ? $list[ (int) $post_id ] : null;
	}

	/**
	 * arnsmesu/content/is_restricted: a post with a rule is kept for members, so no description or
	 * notification text is made from its text, for every visitor. A true already given stays true.
	 * While ARN Smart Vendix takes this module over, this gate does not start and Vendix answers
	 * (ARNSMESU_Meta::content_restricted() asks ARNMRTVNDX_Meta::content_restricted()).
	 *
	 * @param bool $restricted Whether the post is already kept for members.
	 * @param int  $post_id    Post.
	 * @return bool
	 */
	public static function content_restricted( $restricted, $post_id ) {
		return (bool) $restricted || null !== self::rule( (int) $post_id );
	}

	/**
	 * Sets a post's rule and keeps the list in step (the box and the tests). "members" on a post
	 * whose rule names plans (ARN Smart Vendix) keeps that rule.
	 *
	 * @param int    $post_id Post.
	 * @param string $mode    '' (everyone) or members.
	 * @return void
	 */
	public static function set_rule( $post_id, $mode ) {
		$post_id = (int) $post_id;
		if ( 'members' === $mode ) {
			if ( 'plans' !== get_post_meta( $post_id, self::META, true ) ) {
				update_post_meta( $post_id, self::META, 'members' );
			}
		} else {
			delete_post_meta( $post_id, self::META );
			delete_post_meta( $post_id, self::META_PLANS );
		}
		self::refresh( $post_id );
	}

	/**
	 * Keeps the list in step with one post's meta. A missing list is built from every post's meta
	 * first, so it never holds this post alone.
	 *
	 * @param int $post_id Post.
	 * @return void
	 */
	public static function refresh( $post_id ) {
		if ( false === get_option( self::OPTION, false ) ) {
			self::rebuild();
			return;
		}
		$post_id = (int) $post_id;
		$list    = self::restricted();
		$entry   = self::entry( $post_id );
		if ( null !== $entry ) {
			if ( isset( $list[ $post_id ] ) && $entry === $list[ $post_id ] ) {
				return;
			}
			$list[ $post_id ] = $entry;
		} elseif ( isset( $list[ $post_id ] ) ) {
			unset( $list[ $post_id ] );
		} else {
			return;
		}
		ksort( $list );
		update_option( self::OPTION, $list, true );
		self::$hidden = null;
	}

	/**
	 * The list entry of a post's meta (the plans of a rule of ARN Smart Vendix are kept as they are).
	 *
	 * @param int $post_id Post.
	 * @return array|null
	 */
	private static function entry( $post_id ) {
		$mode = (string) get_post_meta( $post_id, self::META, true );
		$type = (string) get_post_type( $post_id );
		if ( ( 'members' !== $mode && 'plans' !== $mode ) || '' === $type ) {
			return null;
		}
		return array(
			'type'  => $type,
			'plans' => 'plans' === $mode ? array_values( array_filter( array_map( 'absint', (array) get_post_meta( $post_id, self::META_PLANS, true ) ) ) ) : array(),
		);
	}

	/**
	 * Makes the list again from the posts' rules (the list option is missing: an uninstall that
	 * deleted the data removed the list but not the rules, which are content). The option is always
	 * written, also empty, so it is not built again.
	 *
	 * @return void
	 */
	public static function rebuild() {
		global $wpdb;
		$ids  = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key = %s AND meta_value IN (%s, %s) ORDER BY post_id ASC LIMIT 5000', $wpdb->postmeta, self::META, 'members', 'plans' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Rare: a missing list, or the tables made for the first time.
		$list = array();
		foreach ( array_map( 'intval', (array) $ids ) as $post_id ) {
			$entry = self::entry( $post_id );
			if ( null !== $entry ) {
				$list[ $post_id ] = $entry;
			}
		}
		ksort( $list );
		update_option( self::OPTION, $list, true );
		self::$hidden = null;
	}

	/**
	 * deleted_post: a deleted post leaves the list.
	 *
	 * @param int $post_id Post.
	 * @return void
	 */
	public static function forget_post( $post_id ) {
		$list = self::restricted();
		if ( isset( $list[ (int) $post_id ] ) ) {
			unset( $list[ (int) $post_id ] );
			update_option( self::OPTION, $list, true );
			self::$hidden = null;
		}
	}

	/* Who reads ------------------------------------------------------------------------------ */

	/**
	 * Whether the current visitor may read a post: it has no rule, or the visitor is a member, may
	 * edit it or edits other people's posts.
	 *
	 * @param int $post_id Post.
	 * @return bool
	 */
	public static function can_read( $post_id ) {
		if ( null === self::rule( $post_id ) ) {
			return true;
		}
		if ( current_user_can( 'edit_others_posts' ) || current_user_can( 'edit_post', (int) $post_id ) ) {
			return true;
		}
		return ARNSMESU_Memberships::has_access( get_current_user_id() );
	}

	/**
	 * The posts with a rule that the current visitor may not read (per request; forgotten when the
	 * user changes).
	 *
	 * @return int[]
	 */
	public static function hidden_ids() {
		$list = self::restricted();
		if ( ! $list ) {
			return array();
		}
		if ( null === self::$hidden ) {
			$hidden = array();
			foreach ( array_keys( $list ) as $post_id ) {
				if ( ! self::can_read( (int) $post_id ) ) {
					$hidden[] = (int) $post_id;
				}
			}
			self::$hidden = $hidden;
			add_action( 'set_current_user', array( __CLASS__, 'forget_viewer' ) );
		}
		return self::$hidden;
	}

	/**
	 * set_current_user: the visitor changed (a login in this request, a test).
	 *
	 * @return void
	 */
	public static function forget_viewer() {
		self::$hidden = null;
	}

	/**
	 * A post__not_in list with the given posts added.
	 *
	 * @param mixed $current Current post__not_in.
	 * @param int[] $ids     Posts.
	 * @return int[]
	 */
	private static function without( $current, array $ids ) {
		return array_values( array_unique( array_merge( wp_parse_id_list( $current ), $ids ) ) );
	}

	/**
	 * WP_Query arguments that leave the given posts out. WordPress reads only one of "p",
	 * "post__in" and "post__not_in" (in that order), so a query for one post that is such a post
	 * finds nothing, a post__in list loses them (a list of nothing but such posts lists nothing: an
	 * empty post__in would list everything) and any other query gets them in post__not_in.
	 *
	 * @param array $vars WP_Query arguments.
	 * @param int[] $ids  Posts.
	 * @return array
	 */
	private static function leave_out( array $vars, array $ids ) {
		foreach ( array( 'p', 'page_id' ) as $key ) {
			if ( empty( $vars[ $key ] ) ) {
				continue;
			}
			if ( in_array( (int) $vars[ $key ], $ids, true ) ) {
				$vars[ $key ]     = 0;
				$vars['post__in'] = array( 0 );
			}
			return $vars;
		}
		$in = isset( $vars['post__in'] ) ? wp_parse_id_list( $vars['post__in'] ) : array();
		if ( $in ) {
			$kept             = array_values( array_diff( $in, $ids ) );
			$vars['post__in'] = $kept ? $kept : array( 0 );
			return $vars;
		}
		$vars['post__not_in'] = self::without( isset( $vars['post__not_in'] ) ? $vars['post__not_in'] : array(), $ids ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Only the members-only posts, a short list.
		return $vars;
	}

	/* Lists ------------------------------------------------------------------------------------ */

	/**
	 * pre_get_posts: a query that may list a members-only post leaves it out for a visitor who may
	 * not read it, a feed or an embed for everyone. The request of the post itself keeps it (the
	 * gate shows its box), except as a feed or an embed.
	 *
	 * @param WP_Query $query Query.
	 * @return void
	 */
	public static function exclude_from_query( $query ) {
		$list = self::restricted();
		if ( ! $list || ! $query instanceof WP_Query ) {
			return;
		}
		$everyone = $query->is_feed() || $query->is_embed();
		if ( ! $everyone && $query->is_singular() ) {
			return;
		}
		$ids = $everyone ? array_map( 'intval', array_keys( $list ) ) : self::hidden_ids();
		if ( ! $ids ) {
			return;
		}
		$types = array();
		foreach ( $ids as $post_id ) {
			$types[ $list[ $post_id ]['type'] ] = true;
		}
		if ( ! self::may_list( $query, array_keys( $types ) ) ) {
			return;
		}
		$query->query_vars = self::leave_out( $query->query_vars, $ids );
	}

	/**
	 * Whether a query may return posts of the given types: "any", an empty type on a search, an
	 * archive, a feed, an embed or the posts page (WordPress picks the types then), or a named type.
	 *
	 * @param WP_Query $query Query.
	 * @param string[] $types Post types.
	 * @return bool
	 */
	private static function may_list( WP_Query $query, array $types ) {
		$asked = $query->get( 'post_type' );
		if ( 'any' === $asked ) {
			return true;
		}
		if ( empty( $asked ) ) {
			return $query->is_search() || $query->is_archive() || $query->is_feed() || $query->is_embed() || $query->is_home() || in_array( 'post', $types, true );
		}
		return (bool) array_intersect( (array) $asked, $types );
	}

	/**
	 * get_previous_post_where, get_next_post_where: no link to a post the visitor may not read.
	 *
	 * @param string $where WHERE clause of the adjacent post query.
	 * @return string
	 */
	public static function adjacent_where( $where ) {
		$ids = self::hidden_ids();
		if ( ! $ids ) {
			return $where;
		}
		return $where . ' AND p.ID NOT IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')';
	}

	/**
	 * pre_get_comments: the comments of posts the visitor may not read stay out (the post's own
	 * page, recent comments, wp/v2/comments).
	 *
	 * @param WP_Comment_Query $query Query.
	 * @return void
	 */
	public static function exclude_comments( $query ) {
		$ids = self::hidden_ids();
		if ( ! $ids || ! $query instanceof WP_Comment_Query ) {
			return;
		}
		$query->query_vars['post__not_in'] = self::without( isset( $query->query_vars['post__not_in'] ) ? $query->query_vars['post__not_in'] : array(), $ids );
	}

	/**
	 * comment_feed_where: the comments feed of the site (its own query, not a comment query) leaves
	 * the comments of every members-only post out for everyone.
	 *
	 * @param string $where WHERE clause of the comments feed.
	 * @return string
	 */
	public static function comment_feed_where( $where ) {
		global $wpdb;
		$ids = array_map( 'intval', array_keys( self::restricted() ) );
		if ( ! $ids ) {
			return $where;
		}
		return $where . " AND {$wpdb->comments}.comment_post_ID NOT IN (" . implode( ',', $ids ) . ')';
	}

	/**
	 * comments_open: no comment form on a members-only post for a visitor who may not read it.
	 *
	 * @param bool $open    Whether comments are open.
	 * @param int  $post_id Post ID.
	 * @return bool
	 */
	public static function comments_open( $open, $post_id ) {
		return $open && self::can_read( (int) $post_id );
	}

	/**
	 * wp_sitemaps_posts_query_args (after this plugin's sitemap settings at 20): members-only posts
	 * are never in the sitemap of their type.
	 *
	 * @param array  $args      WP_Query arguments.
	 * @param string $post_type Post type of the sitemap.
	 * @return array
	 */
	public static function sitemap_args( $args, $post_type ) {
		$ids = array();
		foreach ( self::restricted() as $post_id => $entry ) {
			if ( (string) $post_type === $entry['type'] ) {
				$ids[] = (int) $post_id;
			}
		}
		if ( ! $ids || ! is_array( $args ) ) {
			return $args;
		}
		return self::leave_out( $args, $ids );
	}

	/**
	 * wpseo_exclude_from_sitemap_by_post_ids: Yoast SEO's sitemaps leave them out too.
	 *
	 * @param mixed $ids Post IDs Yoast leaves out.
	 * @return int[]
	 */
	public static function sitemap_ids( $ids ) {
		return self::without( is_array( $ids ) ? $ids : array(), array_map( 'intval', array_keys( self::restricted() ) ) );
	}

	/**
	 * oembed_request_post_id: no embed of a members-only post (the oEmbed answer is 404); an
	 * embedding site shows its card to everyone.
	 *
	 * @param int $post_id Post ID of the embedded address.
	 * @return int
	 */
	public static function oembed_post_id( $post_id ) {
		return $post_id && null !== self::rule( (int) $post_id ) ? 0 : $post_id;
	}

	/**
	 * rest_request_before_callbacks: a request of the posts endpoints about one members-only post
	 * (wp/v2/<type>/<id>, also as an embed of another answer), or of the comments endpoint about one
	 * of its comments (wp/v2/comments/<id>), gets 401 (403 when logged in) before its callback runs,
	 * for a visitor who may not read it. Collections leave such posts and comments out already
	 * (exclude_from_query(), exclude_comments()).
	 *
	 * @param mixed           $response Null, or the error an earlier check gave.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function rest_item( $response, $handler, $request ) {
		if ( null !== $response || ! $request instanceof WP_REST_Request || ! isset( $handler['callback'] ) || ! is_array( $handler['callback'] ) ) {
			return $response;
		}
		$id = (int) $request->get_param( 'id' );
		if ( $id && $handler['callback'][0] instanceof WP_REST_Comments_Controller ) {
			// One comment (wp/v2/comments/<id>): the comment of a members-only post.
			$comment = get_comment( $id );
			$id      = $comment instanceof WP_Comment ? (int) $comment->comment_post_ID : 0;
		} elseif ( ! $handler['callback'][0] instanceof WP_REST_Posts_Controller ) {
			return $response;
		}
		if ( ! $id || null === self::rule( $id ) ) {
			return $response;
		}
		if ( ! self::can_read( $id ) ) {
			return new WP_Error( 'arnsmesu_ms_members_only', __( 'This content is for members.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return $response;
	}

	/* The post itself ---------------------------------------------------------------------------- */

	/**
	 * the_content: the text of a members-only post only for those who may read it; the others get
	 * its excerpt and the box (teaser()). Also in feeds and REST answers, which print the text
	 * through this filter.
	 *
	 * @param string $content Text.
	 * @return string
	 */
	public static function gate_content( $content ) {
		$post = get_post();
		if ( ! $post instanceof WP_Post || self::can_read( $post->ID ) ) {
			return $content;
		}
		return self::teaser( $post );
	}

	/**
	 * get_the_excerpt: only the post's own excerpt for those who may not read it, never one
	 * WordPress made from the text.
	 *
	 * @param string           $excerpt Excerpt.
	 * @param WP_Post|int|null $post    Post.
	 * @return string
	 */
	public static function gate_excerpt( $excerpt, $post = null ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post || self::can_read( $post->ID ) ) {
			return $excerpt;
		}
		return wp_strip_all_tags( (string) $post->post_excerpt );
	}

	/**
	 * elementor/frontend/builder_content_data: Elementor draws no element of a members-only post's
	 * builder content for a visitor who may not read it (a Template widget, the
	 * [elementor-template] shortcode or a loop item that shows the post elsewhere). On the post's
	 * own page the_content gives the box instead.
	 *
	 * @param mixed $data    Elements of the post.
	 * @param int   $post_id Post.
	 * @return mixed
	 */
	public static function elementor_data( $data, $post_id ) {
		return $post_id && ! self::can_read( (int) $post_id ) ? array() : $data;
	}

	/**
	 * What a visitor who may not read a members-only post sees in its place.
	 *
	 * @param WP_Post $post Post.
	 * @return string HTML.
	 */
	public static function teaser( WP_Post $post ) {
		$excerpt = trim( wp_strip_all_tags( (string) $post->post_excerpt ) );
		$html    = '<div class="arnsmesu-ms-gate">';
		if ( '' !== $excerpt ) {
			$html .= '<p class="arnsmesu-ms-gate__excerpt">' . esc_html( $excerpt ) . '</p>';
		}
		$html .= '<p class="arnsmesu-ms-gate__notice"><strong>' . esc_html__( 'This content is for members.', 'arn-smart-site-utilities-for-elementor' ) . '</strong> ';
		$html .= esc_html( is_user_logged_in() ? __( 'Become a member to read it.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Join or log in to read it.', 'arn-smart-site-utilities-for-elementor' ) ) . '</p>';
		$links = self::links( $post );
		if ( $links ) {
			$html .= '<p class="arnsmesu-ms-gate__actions">';
			foreach ( $links as $link ) {
				$html .= '<a class="arnsmesu-ms-gate__link" href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['text'] ) . '</a> ';
			}
			$html = rtrim( $html ) . '</p>';
		}
		$html .= '</div>';

		/**
		 * What a visitor who may not read a members-only post sees in place of its text.
		 *
		 * @since 4.0.0
		 *
		 * @param string  $html Escaped HTML: the post's excerpt, the notice and the links.
		 * @param WP_Post $post Post.
		 */
		return (string) apply_filters( 'arnsmesu/memberships/teaser', $html, $post );
	}

	/**
	 * The links of the box: the sign-up page of the settings (join), and the login (back to the
	 * post) for a visitor.
	 *
	 * @param WP_Post $post Post.
	 * @return array<int,array{url:string,text:string}>
	 */
	private static function links( WP_Post $post ) {
		$links = array();
		$join  = ARNSMESU_Memberships::join_url();
		if ( '' !== $join ) {
			$links[] = array(
				'url'  => $join,
				'text' => __( 'Become a member', 'arn-smart-site-utilities-for-elementor' ),
			);
		}
		if ( ! is_user_logged_in() ) {
			$links[] = array(
				'url'  => wp_login_url( (string) get_permalink( $post ) ),
				'text' => __( 'Log in', 'arn-smart-site-utilities-for-elementor' ),
			);
		}
		return $links;
	}

	/**
	 * wp_robots: the page of a members-only post is not indexed (visitors and search engines see
	 * only its excerpt).
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( is_singular() && null !== self::rule( (int) get_queried_object_id() ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * template_redirect on the page of a members-only post: the full post is never kept by a page
	 * cache (only for a visitor who reads it); the box of the others gets its stylesheet.
	 *
	 * @return void
	 */
	public static function single_request() {
		$post = is_singular() ? get_queried_object() : null;
		if ( ! $post instanceof WP_Post || null === self::rule( $post->ID ) ) {
			return;
		}
		if ( self::can_read( $post->ID ) ) {
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			return;
		}
		add_action( 'wp_enqueue_scripts', array( 'ARNSMESU_Memberships', 'enqueue_style' ) );
	}

	/* The box on the edit screens ------------------------------------------------------------------- */

	/**
	 * add_meta_boxes: the box "Who can read this" on public post types.
	 *
	 * @param string $post_type Post type.
	 * @return void
	 */
	public static function add_box( $post_type ) {
		if ( ! in_array( $post_type, self::post_types(), true ) ) {
			return;
		}
		add_meta_box( 'arnsmesu-ms-access', __( 'Who can read this', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_box' ), $post_type, 'side', 'default' );
	}

	/**
	 * The box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_box( $post ) {
		$mode = (string) get_post_meta( $post->ID, self::META, true );
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Who can read this', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
			<p><label><input type="radio" name="arnsmesu_ms_access" value="" <?php checked( '', $mode ); ?>> <?php esc_html_e( 'Everyone', 'arn-smart-site-utilities-for-elementor' ); ?></label></p>
			<p><label><input type="radio" name="arnsmesu_ms_access" value="members" <?php checked( in_array( $mode, array( 'members', 'plans' ), true ) ); ?>> <?php esc_html_e( 'Members', 'arn-smart-site-utilities-for-elementor' ); ?></label></p>
		</fieldset>
		<?php if ( 'plans' === $mode ) : ?>
			<p class="description"><?php esc_html_e( 'ARN Smart Vendix limited this to the members of some plans. That rule is kept; here every member reads it.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Others see the excerpt and a box to join or log in. The text stays out of search, feeds, sitemaps, embeds and the REST API.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
	}

	/**
	 * save_post: writes the box (nonce, edit_post; not on autosaves and revisions).
	 *
	 * @param int     $post_id Post.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_box( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::NONCE . '_nonce' ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$mode = isset( $_POST['arnsmesu_ms_access'] ) ? sanitize_key( wp_unslash( $_POST['arnsmesu_ms_access'] ) ) : '';
		self::set_rule( (int) $post_id, 'members' === $mode ? 'members' : '' );
	}
}
