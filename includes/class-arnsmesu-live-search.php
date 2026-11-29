<?php
/**
 * Live search results of ARN Header Search ("Live results", VDX-F-067).
 *
 * The REST endpoint GET arnsmesu/v1/live-search answers the script of a search
 * form (assets/js/live-search.js) with results from WordPress's own search. A
 * GET request works with page caches and needs no nonce (a nonce in a cached
 * page goes stale); the visitor's browser may keep an answer for
 * CACHE_SECONDS, shared caches (a CDN) may not, because a price can depend on
 * the visitor (pricing zones, currency). It is a public read of public content: only published
 * content without a password, and products that WooCommerce's catalog
 * visibility shows in the search. Every argument has a validate_callback; a
 * list where one value belongs, an unknown content type or a number out of
 * range is answered with 400.
 * An encoded or HTML search text is turned into plain text; nothing of it is
 * reflected as HTML.
 *
 * One WP_Query per content type, products first, then posts, then pages, until
 * the limit is reached. The endpoint address carries the page's language. Each
 * query keeps its filters on, so WPML applies the request's language; Polylang
 * does not filter a REST answer, so the query of a type it translates names the
 * language itself (query_args()). A result is
 * plain data the script prints with textContent: id, type, title, url, image
 * and price_html (only WooCommerce's own price HTML, through wp_kses() with post
 * HTML and the <bdi> of each amount: ARNSMESU_Text_Support::price_allowed_html()).
 *
 * Nothing runs until a widget asks for the live results: init() only adds the
 * route, and the script and style load with the widget (enqueue_assets()).
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Live_Search {

	const ROUTE_NAMESPACE = 'arnsmesu/v1';
	const ROUTE           = '/live-search';

	/** Script and style handle (assets/js/live-search.js, assets/css/live-search.css). */
	const HANDLE = 'arnsmesu-live-search';

	/** Attribute of a search form the script turns into a live search (ARN Header Search draws it); its value is form_config() as JSON. */
	const FORM_ATTRIBUTE = 'data-arnsmesu-live-search';

	/** Search text: characters after trimming. */
	const MAX_QUERY = 100;

	/** Results of one request; the widget's own number is 3 to MAX_LIMIT. */
	const MIN_LIMIT = 3;
	const MAX_LIMIT = 20;

	/** Shortest search the script sends: lowest and highest setting. */
	const MIN_CHARS = 1;
	const MAX_CHARS = 5;

	/** The time a visitor's browser may keep an answer. */
	const CACHE_SECONDS = 300;

	/** Content types, in the order of the list. */
	const TYPE_ORDER = array( 'product', 'post', 'page' );

	/** The catalog visibility term of products hidden from the search. */
	const HIDDEN_TERM = 'exclude-from-search';

	/** Adds the route; the rest waits for a request or a widget. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * The plugin's settings of the live results: live_search_limit (default 8)
	 * and live_search_min_chars (default 2), within their ranges.
	 *
	 * @return array{limit:int,min_chars:int}
	 */
	public static function settings() {
		$settings  = ARNSMESU_Admin::get_settings();
		$limit     = isset( $settings['live_search_limit'] ) ? (int) $settings['live_search_limit'] : 8;
		$min_chars = isset( $settings['live_search_min_chars'] ) ? (int) $settings['live_search_min_chars'] : 2;
		return array(
			'limit'     => $limit >= self::MIN_LIMIT && $limit <= self::MAX_LIMIT ? $limit : 8,
			'min_chars' => $min_chars >= self::MIN_CHARS && $min_chars <= self::MAX_CHARS ? $min_chars : 2,
		);
	}

	/**
	 * The content types the live results list: products while WooCommerce
	 * runs, posts and pages.
	 *
	 * @return string[]
	 */
	public static function types() {
		$types = array();
		foreach ( self::TYPE_ORDER as $type ) {
			if ( 'product' === $type && ! class_exists( 'WooCommerce', false ) ) {
				continue;
			}
			if ( post_type_exists( $type ) ) {
				$types[] = $type;
			}
		}
		return $types;
	}

	/* Route ---------------------------------------------------------------------- */

	/** rest_api_init. */
	public static function register_routes() {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'search' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'                              => array(
						'required'          => true,
						'validate_callback' => array( __CLASS__, 'validate_query' ),
					),
					'limit'                          => array(
						'validate_callback' => array( __CLASS__, 'validate_limit' ),
					),
					'types'                          => array(
						'validate_callback' => array( __CLASS__, 'validate_types' ),
					),
					ARNSMESU_Multilingual::REQUEST_ARG => array(
						'validate_callback' => array( __CLASS__, 'validate_language' ),
					),
				),
			)
		);
	}

	/**
	 * The refusal of one argument (WordPress answers 400, rest_invalid_param).
	 *
	 * @param string $message What is wrong.
	 * @return WP_Error
	 */
	private static function invalid( $message ) {
		return new WP_Error( 'rest_invalid_param', $message, array( 'status' => 400 ) );
	}

	/**
	 * The search text as plain text: entities decoded, tags and line breaks
	 * removed, spaces joined.
	 *
	 * @param mixed $value Submitted text.
	 * @return string '' for anything but one text.
	 */
	public static function clean_query( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$text = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = ARNSMESU_Admin::clean_text( wp_strip_all_tags( $text ) );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Characters of a text.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/**
	 * q: one text of 1 to MAX_QUERY characters once it is plain text.
	 *
	 * @param mixed $value Submitted value.
	 * @return true|WP_Error
	 */
	public static function validate_query( $value ) {
		if ( ! is_string( $value ) ) {
			return self::invalid( 'q must be one text.' );
		}
		$length = self::length( self::clean_query( $value ) );
		if ( $length < 1 || $length > self::MAX_QUERY ) {
			return self::invalid( 'q must have 1 to 100 characters.' );
		}
		return true;
	}

	/**
	 * limit: a whole number from 1 to MAX_LIMIT.
	 *
	 * @param mixed $value Submitted value.
	 * @return true|WP_Error
	 */
	public static function validate_limit( $value ) {
		if ( is_int( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) || ! ctype_digit( $value ) || (int) $value < 1 || (int) $value > self::MAX_LIMIT ) {
			return self::invalid( 'limit must be a whole number from 1 to 20.' );
		}
		return true;
	}

	/**
	 * types: a comma-separated list of the content types the live results list
	 * ("product" alone for ARN Header Search's "Search WooCommerce Products").
	 *
	 * @param mixed $value Submitted value.
	 * @return true|WP_Error
	 */
	public static function validate_types( $value ) {
		if ( ! is_string( $value ) ) {
			return self::invalid( 'types must be one comma-separated text.' );
		}
		$types = self::split_types( $value );
		if ( ! $types || array_diff( $types, self::types() ) ) {
			return self::invalid( 'types has an unknown content type.' );
		}
		return true;
	}

	/**
	 * The names of a comma-separated list of types.
	 *
	 * @param string $value List.
	 * @return string[]
	 */
	private static function split_types( $value ) {
		$types = array();
		foreach ( explode( ',', $value ) as $type ) {
			$type = trim( $type );
			if ( '' !== $type ) {
				$types[] = $type;
			}
		}
		return array_values( array_unique( $types ) );
	}

	/**
	 * The language parameter: one language code. A code the site does not have
	 * is ignored (ARNSMESU_Multilingual::request_language()).
	 *
	 * @param mixed $value Submitted value.
	 * @return true|WP_Error
	 */
	public static function validate_language( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^[A-Za-z]{2,3}(?:[_-][A-Za-z0-9]{2,8})*$/', $value ) ) {
			return self::invalid( 'The language must be one language code.' );
		}
		return true;
	}

	/**
	 * GET arnsmesu/v1/live-search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response { query, total, groups, all_url }.
	 */
	public static function search( WP_REST_Request $request ) {
		ARNSMESU_Multilingual::use_request_language( $request );
		// Prices in the visitor's pricing zone, as on the store pages (VDX-D-04).
		ARNSMESU_Woo_Zones::live_search_answer();

		$settings = self::settings();
		$text     = self::clean_query( $request->get_param( 'q' ) );
		$limit    = null === $request->get_param( 'limit' ) ? $settings['limit'] : (int) $request->get_param( 'limit' );
		$types    = null === $request->get_param( 'types' ) ? self::types() : self::split_types( (string) $request->get_param( 'types' ) );
		$found    = self::query( $text, $types, $limit );

		$response = new WP_REST_Response(
			array(
				'query'   => $text,
				'total'   => $found['total'],
				'groups'  => $found['groups'],
				'all_url' => $found['all_url'],
			),
			200
		);
		// A zone the visitor picks changes the prices of the same address at once: nothing is kept while zones price the store.
		$response->header( 'Cache-Control', is_user_logged_in() || ARNSMESU_Woo_Zones::applies() ? 'private, no-store' : 'private, max-age=' . self::CACHE_SECONDS );
		$response->header( 'X-Robots-Tag', 'noindex' );
		return $response;
	}

	/* Results ---------------------------------------------------------------------- */

	/**
	 * Live results from WordPress's own search.
	 *
	 * @param string   $text  Search words (plain text).
	 * @param string[] $types Content types.
	 * @param int      $limit Results.
	 * @return array{total:int,groups:array,all_url:string}
	 */
	public static function query( $text, array $types, $limit ) {
		$left  = max( 1, (int) $limit );
		$posts = array();
		foreach ( self::ordered_types( $types ) as $type ) {
			if ( $left < 1 ) {
				break;
			}
			$query = new WP_Query( self::query_args( $text, $type, $left ) );
			foreach ( $query->posts as $post ) {
				$posts[] = $post;
			}
			$left -= count( $query->posts );
		}

		return array(
			'total'   => count( $posts ),
			'groups'  => self::groups( $posts ),
			'all_url' => self::all_url( $text, $types ),
		);
	}

	/**
	 * The WP_Query of one content type.
	 *
	 * @param string $text  Search words.
	 * @param string $type  Content type.
	 * @param int    $count Results wanted.
	 * @return array
	 */
	private static function query_args( $text, $type, $count ) {
		$query = array(
			's'                   => $text,
			'post_type'           => $type,
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => $count,
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'suppress_filters'    => false,
		);
		if ( 'product' === $type ) {
			$query['tax_query'] = self::product_tax_query(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The catalog visibility of WooCommerce, as its own product search applies it.
		}
		// Polylang filters the queries of pages by language, not those of a REST answer: the language of
		// a translated type goes in the query (its "lang" query variable). WPML filters them itself.
		$language = self::polylang_language( $type );
		if ( '' !== $language ) {
			$query['lang'] = $language;
		}
		return $query;
	}

	/**
	 * Polylang's current language (the request's, use_request_language()) for a
	 * content type Polylang translates; '' otherwise.
	 *
	 * @param string $type Content type.
	 * @return string
	 */
	private static function polylang_language( $type ) {
		if ( 'polylang' !== ARNSMESU_Multilingual::plugin() || ! function_exists( 'pll_is_translated_post_type' ) || ! pll_is_translated_post_type( $type ) ) {
			return '';
		}
		$language = pll_current_language( 'slug' );
		return is_string( $language ) ? $language : '';
	}

	/**
	 * Products hidden from the search stay out.
	 *
	 * @return array
	 */
	private static function product_tax_query() {
		return array(
			'relation' => 'AND',
			array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( self::HIDDEN_TERM ),
				'operator' => 'NOT IN',
			),
		);
	}

	/**
	 * The given types in the order of the list: products, posts, pages.
	 *
	 * @param string[] $types Content types.
	 * @return string[]
	 */
	private static function ordered_types( array $types ) {
		return array_values( array_intersect( self::TYPE_ORDER, $types ) );
	}

	/**
	 * The posts by content type, in the order of the list.
	 *
	 * @param WP_Post[] $posts Posts in their order.
	 * @return array<int,array{type:string,label:string,items:array}>
	 */
	private static function groups( array $posts ) {
		$by_type = array();
		foreach ( $posts as $post ) {
			$by_type[ $post->post_type ][] = self::item( $post );
		}

		$groups = array();
		foreach ( self::ordered_types( array_keys( $by_type ) ) as $type ) {
			$groups[] = array(
				'type'  => $type,
				'label' => self::type_label( $type ),
				'items' => $by_type[ $type ],
			);
		}
		return $groups;
	}

	/**
	 * The plural name of a content type ("Products"), as plain text.
	 *
	 * @param string $type Content type.
	 * @return string
	 */
	public static function type_label( $type ) {
		$object = get_post_type_object( $type );
		return $object ? self::plain( $object->labels->name ) : $type;
	}

	/**
	 * One result.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public static function item( WP_Post $post ) {
		$product = 'product' === $post->post_type && function_exists( 'wc_get_product' ) ? wc_get_product( $post ) : null;
		$product = $product instanceof WC_Product ? $product : null;

		return array(
			'id'         => (int) $post->ID,
			'type'       => $post->post_type,
			'title'      => self::plain( get_the_title( $post ) ),
			'url'        => (string) get_permalink( $post ),
			'image'      => self::image( $post ),
			// WooCommerce's <bdi> around each amount stays: it keeps the currency symbol on its side on right-to-left pages.
			'price_html' => $product ? wp_kses( $product->get_price_html(), ARNSMESU_Text_Support::price_allowed_html() ) : '',
		);
	}

	/**
	 * Address of the featured image: WooCommerce's gallery thumbnail for
	 * products, the thumbnail for other content, '' without an image.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function image( WP_Post $post ) {
		$size = 'product' === $post->post_type && has_image_size( 'woocommerce_gallery_thumbnail' ) ? 'woocommerce_gallery_thumbnail' : 'thumbnail';
		$url  = get_the_post_thumbnail_url( $post, $size );
		return $url ? (string) $url : '';
	}

	/**
	 * A text as plain text: entities decoded and tags removed (the script
	 * prints it with textContent).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain( $text ) {
		// Tags go before entities are decoded: a stored "&lt;5kg" is text, not the start of a tag.
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The "All results" address: WordPress's search for the words, with
	 * post_type=product when only products were searched, on the home address of
	 * the request's language (Polylang's home address is not filtered in a REST
	 * answer: pll_home_url(); WPML filters home_url() itself).
	 *
	 * @param string   $text  Search words.
	 * @param string[] $types Content types searched.
	 * @return string
	 */
	public static function all_url( $text, array $types ) {
		$args = array( 's' => rawurlencode( $text ) );
		if ( array( 'product' ) === array_values( $types ) ) {
			$args['post_type'] = 'product';
		}
		$home = 'polylang' === ARNSMESU_Multilingual::plugin() && function_exists( 'pll_home_url' ) ? pll_home_url() : home_url( '/' );
		return esc_url_raw( add_query_arg( $args, $home ) );
	}

	/* Assets ------------------------------------------------------------------------- */

	/** Registers the script and the style of the live results. */
	public static function register_assets() {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/live-search.css', array(), ARNSMESU_VERSION );
		wp_register_script(
			self::HANDLE,
			ARNSMESU_URL . 'assets/js/live-search.js',
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Enqueues the live results for a form on the page (ARN Header Search with
	 * "Live results" on). A form drawn after the head gets its style in the
	 * footer.
	 */
	public static function enqueue_assets() {
		self::register_assets();
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * The live results of an ARN Header Search: form_config() and the assets
	 * while its "Live results" is on, null otherwise (the form stays as it was).
	 *
	 * @param array $widget_settings Widget settings ("live_search" and those of form_config()).
	 * @return array|null
	 */
	public static function widget_config( array $widget_settings ) {
		if ( ! isset( $widget_settings['live_search'] ) || 'yes' !== $widget_settings['live_search'] ) {
			return null;
		}
		$config = self::form_config( $widget_settings );
		if ( ! $config['types'] ) {
			return null;
		}
		self::enqueue_assets();
		return $config;
	}

	/**
	 * The assets ARN Header Search needs in Elementor's preview, where widgets
	 * are drawn after the page has loaded its scripts. On the site the form
	 * enqueues them itself (widget_config()).
	 *
	 * @return string[]
	 */
	public static function editor_depends() {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->preview ) || ! \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			return array();
		}
		self::register_assets();
		return array( self::HANDLE );
	}

	/**
	 * What the script of one search form reads (the FORM_ATTRIBUTE as JSON).
	 *
	 * Widget settings: "products_only" ("yes": products only) and "live_limit"
	 * (3–20); missing ones take the plugin's settings. The script adds q and
	 * limit to the endpoint address, which carries types=product for a
	 * products-only form and the language.
	 *
	 * @param array $widget_settings Settings of the widget that draws the form.
	 * @return array
	 */
	public static function form_config( array $widget_settings ) {
		$settings = self::settings();
		$limit    = isset( $widget_settings['live_limit'] ) && is_scalar( $widget_settings['live_limit'] ) ? (int) $widget_settings['live_limit'] : 0;
		$products = isset( $widget_settings['products_only'] ) && 'yes' === $widget_settings['products_only'] && in_array( 'product', self::types(), true );
		$endpoint = rest_url( self::ROUTE_NAMESPACE . self::ROUTE );
		if ( $products ) {
			$endpoint = add_query_arg( 'types', 'product', $endpoint );
		}
		// One string for each count a form can show (1 to MAX_LIMIT), so every language gets its own plural form.
		$results = array();
		for ( $count = 1; $count <= self::MAX_LIMIT; $count++ ) {
			/* translators: %d: number of results. */
			$results[ $count ] = _n( '%d result', '%d results', $count, 'arn-smart-site-utilities-for-elementor' );
		}

		$config = array(
			'endpoint' => ARNSMESU_Multilingual::request_url( $endpoint ),
			'minChars' => $settings['min_chars'],
			'limit'    => $limit >= self::MIN_LIMIT && $limit <= self::MAX_LIMIT ? $limit : $settings['limit'],
			'types'    => $products ? array( 'product' ) : self::types(),
			'i18n'     => array(
				'label'       => __( 'Search suggestions', 'arn-smart-site-utilities-for-elementor' ),
				'searching'   => __( 'Searching…', 'arn-smart-site-utilities-for-elementor' ),
				'noResults'   => __( 'No results', 'arn-smart-site-utilities-for-elementor' ),
				'results'     => $results,
				'allResults'  => __( 'All results', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		$filtered = apply_filters( 'arnsmesu/live_search/form_config', $config, $widget_settings );
		return is_array( $filtered ) ? $filtered : $config;
	}
}
