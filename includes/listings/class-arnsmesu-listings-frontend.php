<?php
/**
 * Listings (VDX-F-072 b, package LF2): the listings on the site's pages — shortcodes (the
 * Elementor widgets of ARNSMESU_Listings_Widgets print the same), the Vendix theme's single
 * and archive locations, the details block under a listing's content in other themes, the
 * templates and the assets.
 *
 * Shortcodes: [arnsmesu_listing_search type="" action=""] (action: page | archive; empty: the
 * page when it shows results, else the type's archive), [arnsmesu_listing_results type=""
 * per_page="12" heading="h3"], [arnsmesu_listing_map type=""], [arnsmesu_listing_favorites],
 * [arnsmesu_listing_compare], [arnsmesu_listing_terms taxonomy="" parent="" limit="24"
 * hide_empty="1"], [arnsmesu_listing_details id=""], [arnsmesu_listing_calculator
 * mode="mortgage|finance" price=""]. A type left empty is the request's lf_type, the archive or
 * listing being shown, else the first active type. While the module is off they print nothing.
 *
 * Templates: templates/listings/<name>.php, which a theme replaces with
 * arn-smart-site-utilities-for-elementor/listings/<name>.php (the child theme first). Each gets
 * its data in one array, $arnsmesu_listing (keys at the top of each template).
 *
 * Vendix theme: vendix_theme/location prints the module's own layout for a listing (single:
 * title and details with the content) and a listing archive (search, results, map) while no
 * other plugin and no Elementor Theme Builder layout takes the location. Other themes: the
 * details block follows the content of a listing (the_content, main query, once), unless the
 * content already holds it.
 *
 * Assets (registered on wp_enqueue_scripts priority 5; enqueued by the blocks that need them):
 * HANDLE (listings.css and listings.js) and MAP_HANDLE (listings-map.js). The stylesheet is put
 * in the head on listing pages and on pages whose content has one of the shortcodes.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Frontend {

	/** Style and script handle of the listings blocks. */
	const HANDLE = 'arnsmesu-listings';

	/** Script handle of the map. */
	const MAP_HANDLE = 'arnsmesu-listings-map';

	/** Shortcode => block. */
	const SHORTCODES = array(
		'arnsmesu_listing_search'     => 'search',
		'arnsmesu_listing_results'    => 'results',
		'arnsmesu_listing_map'        => 'map',
		'arnsmesu_listing_favorites'  => 'favorites',
		'arnsmesu_listing_compare'    => 'compare',
		'arnsmesu_listing_terms'      => 'terms',
		'arnsmesu_listing_details'    => 'details',
		'arnsmesu_listing_calculator' => 'calculator',
	);

	/** Templates of templates/listings/. */
	const TEMPLATES = array( 'search', 'search-control', 'results', 'card', 'details', 'map', 'compare', 'terms', 'calculator', 'archive', 'single', 'report', 'appeal', 'complaint', 'apply', 'submit', 'dashboard', 'contact', 'manage' );

	/** Filters shown before "More filters". */
	const VISIBLE_FILTERS = 4;

	/** @var array<int,bool> Listings whose details block this request printed. */
	private static $printed = array();

	/** @var bool Whether the post content is being printed by the module's own layout. */
	private static $in_content = false;

	/**
	 * Every request: the shortcodes (empty while the module is off), and the rest of the
	 * front end when the module runs (arnsmesu/listings/boot).
	 *
	 * @return void
	 */
	public static function boot() {
		foreach ( array_keys( self::SHORTCODES ) as $tag ) {
			add_shortcode( $tag, array( __CLASS__, 'shortcode' ) );
		}
		add_action( 'arnsmesu/listings/boot', array( __CLASS__, 'start' ) );
	}

	/**
	 * arnsmesu/listings/boot: assets, theme locations and the details after the content.
	 *
	 * @return void
	 */
	public static function start() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_early' ), 20 );
		add_filter( 'vendix_theme/location', array( __CLASS__, 'theme_location' ), 20, 2 );
		add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
	}

	/* Shortcodes ---------------------------------------------------------------------------- */

	/**
	 * Every shortcode of the module.
	 *
	 * @param array|string $atts    Attributes.
	 * @param string|null  $content Enclosed content (unused).
	 * @param string       $tag     Shortcode.
	 * @return string
	 */
	public static function shortcode( $atts, $content = null, $tag = '' ) {
		return self::render( (string) $tag, is_array( $atts ) ? $atts : array() );
	}

	/**
	 * A block by its shortcode (also the widgets' output); '' while the module is off.
	 *
	 * @param string $tag  Shortcode of SHORTCODES.
	 * @param array  $atts Attributes.
	 * @return string
	 */
	public static function render( $tag, array $atts ) {
		if ( ! isset( self::SHORTCODES[ $tag ] ) || ! ARNSMESU_Listings::enabled() || array() === ARNSMESU_Listings::types() ) {
			return '';
		}
		switch ( self::SHORTCODES[ $tag ] ) {
			case 'search':
				return self::search_block( $atts );
			case 'results':
				return self::results_block( $atts );
			case 'map':
				return self::map_block( $atts );
			case 'favorites':
				return self::favorites_block();
			case 'compare':
				return self::compare_block();
			case 'terms':
				return self::terms_block( $atts );
			case 'details':
				return self::details_shortcode( $atts );
		}
		return self::calculator_block( $atts );
	}

	/**
	 * An attribute as text.
	 *
	 * @param array  $atts    Attributes.
	 * @param string $name    Name.
	 * @param string $default Value when missing.
	 * @return string
	 */
	private static function att( array $atts, $name, $default = '' ) {
		return isset( $atts[ $name ] ) && is_scalar( $atts[ $name ] ) ? trim( (string) $atts[ $name ] ) : $default;
	}

	/**
	 * The listing type of a block: the attribute, the request's lf_type, the listing or
	 * archive being shown, else the first active type.
	 *
	 * @param string $requested Attribute value.
	 * @return string '' when no type is active.
	 */
	public static function resolve_type( $requested ) {
		$types = ARNSMESU_Listings::types();
		if ( isset( $types[ $requested ] ) ) {
			return $requested;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public search parameter.
		$asked = isset( $_GET[ ARNSMESU_Listings_Query::PREFIX . 'type' ] ) && is_string( $_GET[ ARNSMESU_Listings_Query::PREFIX . 'type' ] ) ? sanitize_key( wp_unslash( $_GET[ ARNSMESU_Listings_Query::PREFIX . 'type' ] ) ) : '';
		if ( isset( $types[ $asked ] ) ) {
			return $asked;
		}
		if ( isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof WP_Query ) {
			$archive = ARNSMESU_Listings_Query::archive_type( $GLOBALS['wp_query'] );
			if ( '' !== $archive ) {
				return $archive;
			}
			$queried = get_queried_object();
			if ( $queried instanceof WP_Post && isset( $types[ $queried->post_type ] ) ) {
				return $queried->post_type;
			}
		}
		$keys = array_keys( $types );
		return array() !== $keys ? $keys[0] : '';
	}

	/**
	 * The address of this request without the module's search parameters (lf_*).
	 *
	 * @return string
	 */
	public static function current_url() {
		$home = wp_parse_url( home_url( '/' ) );
		$base = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$vars = array();
		wp_parse_str( (string) wp_parse_url( $uri, PHP_URL_QUERY ), $vars );
		foreach ( array_keys( $vars ) as $key ) {
			if ( 0 === strpos( (string) $key, ARNSMESU_Listings_Query::PREFIX ) ) {
				unset( $vars[ $key ] );
			}
		}
		$url = $base . ( '' !== $path ? $path : '/' );
		return array() !== $vars ? add_query_arg( urlencode_deep( $vars ), $url ) : $url;
	}

	/**
	 * An address without its query and fragment (the action of a GET form).
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function without_query( $url ) {
		return (string) preg_replace( '/[?#].*$/', '', $url );
	}

	/**
	 * Hidden fields that keep the query arguments of a form's address (a GET form drops them),
	 * e.g. page_id of plain permalinks.
	 *
	 * @param string $url Form address.
	 * @return array<string,string>
	 */
	private static function hidden_fields( $url ) {
		$vars   = array();
		$hidden = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $vars );
		foreach ( $vars as $key => $value ) {
			if ( is_scalar( $value ) && 0 !== strpos( (string) $key, ARNSMESU_Listings_Query::PREFIX ) ) {
				$hidden[ (string) $key ] = (string) $value;
			}
		}
		return $hidden;
	}

	/**
	 * A search's arguments as hidden fields (lists as several fields named with []).
	 *
	 * @param array $args Request arguments (ARNSMESU_Listings_Query::request_args()).
	 * @return array[] Each: name, value.
	 */
	private static function hidden_list( array $args ) {
		$fields = array();
		foreach ( $args as $name => $value ) {
			foreach ( (array) $value as $item ) {
				$fields[] = array(
					'name'  => is_array( $value ) ? $name . '[]' : $name,
					'value' => (string) $item,
				);
			}
		}
		return $fields;
	}

	/**
	 * Whether the page being shown has a results block (shortcode or Elementor widget).
	 *
	 * @return bool
	 */
	private static function page_has_results() {
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		if ( false !== strpos( $post->post_content, '[arnsmesu_listing_results' ) ) {
			return true;
		}
		$data = get_post_meta( $post->ID, '_elementor_data', true );
		return is_string( $data ) && false !== strpos( $data, 'arnsmesu-listing-results' );
	}

	/* Blocks ----------------------------------------------------------------------------------- */

	/**
	 * The search form.
	 *
	 * @param array $atts type, action (page | archive | '').
	 * @return string
	 */
	public static function search_block( array $atts ) {
		$type = self::resolve_type( self::att( $atts, 'type' ) );
		if ( '' === $type ) {
			return '';
		}
		$target  = self::att( $atts, 'action' );
		$archive = (string) get_post_type_archive_link( $type );
		$action  = self::current_url();
		if ( '' !== $archive && 'page' !== $target ) {
			// On a listing archive (a term archive too: the search covers the whole type with
			// the term chosen) and on a page without results, the search goes to the archive.
			$on_archive = '' !== ARNSMESU_Listings_Query::archive_type( $GLOBALS['wp_query'] );
			if ( 'archive' === $target || $on_archive || ! self::page_has_results() ) {
				$action = $archive;
			}
		}
		$params = ARNSMESU_Listings_Query::params( $type );
		$hidden = self::hidden_fields( $action );
		if ( $action !== $archive ) {
			$hidden[ ARNSMESU_Listings_Query::PREFIX . 'type' ] = $type;
		}
		if ( 'newest' !== $params['sort'] ) {
			$hidden[ ARNSMESU_Listings_Query::PREFIX . 'sort' ] = $params['sort'];
		}
		$controls = self::controls( $type, $params );
		$more     = array_slice( $controls, self::VISIBLE_FILTERS );
		self::enqueue();
		return self::template(
			'search',
			array(
				'type'      => $type,
				'id'        => ARNSMESU_Listings_Render::uid( 'arnsmesu-lst-search' ),
				'action'    => self::without_query( $action ),
				'hidden'    => self::hidden_list( $hidden ),
				'keyword'   => $params['q'],
				'controls'  => array_slice( $controls, 0, self::VISIBLE_FILTERS ),
				'more'      => $more,
				'more_open' => array() !== wp_list_filter( $more, array( 'active' => true ) ),
				'reset'     => $action,
			)
		);
	}

	/**
	 * The form controls of a type's filters with the request's values (search template).
	 * Each: mode (select | multi | range | toggle | keyword | dependent), label, name, id, value,
	 * options (value => label), unit, active; dependent adds child_name, child_id, child_label,
	 * child_value, child_options and tree (make slug => list of array( slug, name )).
	 *
	 * @param string $type   Post type.
	 * @param array  $params Search.
	 * @return array[]
	 */
	public static function controls( $type, array $params ) {
		$controls = array();
		$current  = '' !== ARNSMESU_Listings_Query::archive_type( $GLOBALS['wp_query'] ) ? get_queried_object() : null;
		foreach ( ARNSMESU_Listings_Query::filters( $type ) as $filter ) {
			$value   = isset( $params['values'][ $filter['key'] ] ) ? $params['values'][ $filter['key'] ] : null;
			$control = array(
				'mode'    => $filter['mode'],
				'label'   => $filter['label'],
				'name'    => $filter['name'],
				'id'      => ARNSMESU_Listings_Render::uid( 'arnsmesu-lst-f' ),
				'value'   => $value,
				'options' => array(),
				'unit'    => '',
				'active'  => null !== $value,
			);
			if ( 'tax' === $filter['kind'] ) {
				if ( null === $value && $current instanceof WP_Term && $current->taxonomy === $filter['taxonomy'] ) {
					// A term archive: its term is chosen.
					$value            = 'multi' === $filter['mode'] ? array( $current->slug ) : $current->slug;
					$control['value'] = $value;
				}
				$control = $filter['dependent'] ? self::dependent_control( $control, $filter, $value ) : self::term_control( $control, $filter );
			} elseif ( 'state' === $filter['kind'] ) {
				$profile            = ARNSMESU_Listings::profile( $type );
				$states             = ARNSMESU_Listings_Status::states();
				$control['options'] = array( 'available' => __( 'Available', 'arn-smart-site-utilities-for-elementor' ) );
				foreach ( $profile['states'] as $state ) {
					$control['options'][ $state ] = $states[ $state ];
				}
				if ( 'select' === $filter['mode'] && is_array( $value ) ) {
					$control['value'] = reset( $value );
				}
			} else {
				$field = $filter['field'];
				if ( 'range' === $filter['mode'] ) {
					$control['unit'] = isset( $field['unit'] ) ? ARNSMESU_Listings_Fields::unit_label( $field['unit'] ) : '';
				} elseif ( in_array( $filter['mode'], array( 'select', 'multi' ), true ) ) {
					if ( isset( $field['choices'] ) && is_array( $field['choices'] ) && array() !== $field['choices'] ) {
						$control['options'] = array_map( 'strval', $field['choices'] );
					} else {
						foreach ( ARNSMESU_Listings_Query::distinct_values( $type, $filter ) as $option ) {
							$control['options'][ $option ] = 'number' === $field['type'] ? number_format_i18n( (float) $option, false !== strpos( $option, '.' ) ? 2 : 0 ) : $option;
						}
					}
				}
			}
			$controls[] = $control;
		}
		return $controls;
	}

	/**
	 * Options of a taxonomy filter: terms with published listings, children indented.
	 *
	 * @param array $control Control.
	 * @param array $filter  Filter.
	 * @return array
	 */
	private static function term_control( array $control, array $filter ) {
		$terms = self::terms_of( $filter['taxonomy'] );
		$tree  = array();
		foreach ( $terms as $term ) {
			$tree[ (int) $term->parent ][] = $term;
		}
		$add = static function ( $parent, $depth ) use ( &$add, &$control, $tree ) {
			foreach ( isset( $tree[ $parent ] ) ? $tree[ $parent ] : array() as $term ) {
				$control['options'][ $term->slug ] = str_repeat( '– ', $depth ) . $term->name;
				$add( (int) $term->term_id, $depth + 1 );
			}
		};
		$add( 0, 0 );
		return $control;
	}

	/**
	 * The make and model selects of the profile's "make_tax" taxonomy: makes are its top
	 * terms, models their children; the model list follows the chosen make (listings.js swaps
	 * it from "tree"; without the script it follows after the form is sent).
	 *
	 * @param array             $control Control.
	 * @param array             $filter  Filter.
	 * @param array|string|null $value   array( term, child ), a term archive's slug or null.
	 * @return array
	 */
	private static function dependent_control( array $control, array $filter, $value ) {
		$make  = is_array( $value ) ? $value['term'] : ( is_string( $value ) ? $value : '' );
		$model = is_array( $value ) ? $value['child'] : '';
		$ids   = array();
		$tree  = array();
		foreach ( self::terms_of( $filter['taxonomy'] ) as $term ) {
			$ids[ (int) $term->term_id ] = $term;
		}
		foreach ( $ids as $term ) {
			if ( 0 === (int) $term->parent ) {
				$control['options'][ $term->slug ] = $term->name;
			} elseif ( isset( $ids[ (int) $term->parent ] ) && 0 === (int) $ids[ (int) $term->parent ]->parent ) {
				$tree[ $ids[ (int) $term->parent ]->slug ][] = array( $term->slug, $term->name );
			}
		}
		if ( '' !== $make && ! isset( $control['options'][ $make ] ) ) {
			// A model's archive: its make is chosen.
			foreach ( $tree as $parent => $children ) {
				if ( in_array( $make, wp_list_pluck( $children, 0 ), true ) ) {
					$model = $make;
					$make  = $parent;
				}
			}
		}
		$control['mode']          = 'dependent';
		$control['value']         = $make;
		$control['child_name']    = $filter['name'] . '_child';
		$control['child_id']      = $control['id'] . '-child';
		$control['child_label']   = __( 'Model', 'arn-smart-site-utilities-for-elementor' );
		$control['child_value']   = $model;
		$control['child_options'] = array();
		foreach ( isset( $tree[ $make ] ) ? $tree[ $make ] : array() as $child ) {
			$control['child_options'][ $child[0] ] = $child[1];
		}
		$control['tree'] = $tree;
		if ( get_taxonomy( $filter['taxonomy'] )->labels->singular_name === $control['label'] ) {
			// The taxonomy's own name is "Make or Model"; a label of the profile stays.
			$control['label'] = __( 'Make', 'arn-smart-site-utilities-for-elementor' );
		}
		return $control;
	}

	/**
	 * Terms of a taxonomy that have published listings (counts with their children), by name.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return WP_Term[]
	 */
	private static function terms_of( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'pad_counts' => true,
				'orderby'    => 'name',
				'number'     => 500,
			)
		);
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * The results of a search (its own query; lf_page pages).
	 *
	 * @param array $atts type, per_page, heading.
	 * @return string
	 */
	public static function results_block( array $atts ) {
		$type = self::resolve_type( self::att( $atts, 'type' ) );
		if ( '' === $type ) {
			return '';
		}
		$params   = ARNSMESU_Listings_Query::params( $type );
		$per_page = (int) self::att( $atts, 'per_page', '12' );
		$query    = ARNSMESU_Listings_Query::run( $type, $params, $per_page > 0 ? $per_page : 12 );
		$base     = add_query_arg( urlencode_deep( ARNSMESU_Listings_Query::request_args( $params ) ), self::current_url() );
		return self::results_html(
			$type,
			$query,
			$params,
			static function ( $page ) use ( $base ) {
				return $page > 1 ? add_query_arg( ARNSMESU_Listings_Query::PREFIX . 'page', $page, $base ) : $base;
			},
			self::att( $atts, 'heading', 'h3' )
		);
	}

	/**
	 * Results of a query (templates/listings/results.php): count, order, cards, page links.
	 *
	 * @param string   $type    Post type.
	 * @param WP_Query $query   Query that ran.
	 * @param array    $params  Search.
	 * @param callable $link    function( int $page ): string URL.
	 * @param string   $heading Card heading tag.
	 * @return string
	 */
	public static function results_html( $type, WP_Query $query, array $params, $link, $heading ) {
		$found  = (int) $query->found_posts;
		$action = self::current_url();
		self::enqueue();
		return self::template(
			'results',
			array(
				'type'    => $type,
				'id'      => ARNSMESU_Listings_Render::uid( 'arnsmesu-lst-results' ),
				'found'   => $found,
				/* translators: %s: number of listings. */
				'count'   => sprintf( _n( '%s listing found', '%s listings found', $found, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $found ) ),
				'sorts'   => ARNSMESU_Listings_Query::sorts( $type ),
				'sort'    => $params['sort'],
				'action'  => self::without_query( $action ),
				'hidden'  => self::hidden_list( array_merge( self::hidden_fields( $action ), ARNSMESU_Listings_Query::request_args( $params, false, false ) ) ),
				'grid'    => ARNSMESU_Listings_Render::grid( $query->posts, array( 'heading' => $heading ) ),
				'pages'   => ARNSMESU_Listings_Render::pages( max( 1, (int) $query->get( 'paged' ) ), (int) $query->max_num_pages, $link ),
			)
		);
	}

	/**
	 * The map of a search's listings with coordinates (at most 200).
	 *
	 * @param array $atts type.
	 * @return string
	 */
	public static function map_block( array $atts ) {
		$type    = self::resolve_type( self::att( $atts, 'type' ) );
		$profile = '' !== $type ? ARNSMESU_Listings::profile( $type ) : null;
		if ( null === $profile ) {
			return '';
		}
		$params = ARNSMESU_Listings_Query::params( $type );
		$ids    = ARNSMESU_Listings_Query::located_ids( $type, $params, ARNSMESU_Listings_Map::MAX_MARKERS );
		return ARNSMESU_Listings_Map::render( ARNSMESU_Listings_Map::markers( $ids ), __( 'Map of the listings found', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * The saved listings: a signed-in user's from the site, a visitor's from the browser
	 * (listings.js loads their cards).
	 *
	 * @return string
	 */
	public static function favorites_block() {
		self::enqueue();
		$settings = ARNSMESU_Listings::settings();
		$user_id  = get_current_user_id();
		$empty    = '<p class="arnsmesu-lst-empty" data-arnsmesu-empty>' . esc_html__( 'You have no saved listings yet.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		if ( $user_id < 1 && empty( $settings['favorites']['guests'] ) ) {
			return '<div class="arnsmesu-lst arnsmesu-lst-favorites"><p class="arnsmesu-lst-empty"><a href="' . esc_url( wp_login_url( self::current_url() ) ) . '">' . esc_html__( 'Sign in to see your saved listings.', 'arn-smart-site-utilities-for-elementor' ) . '</a></p></div>';
		}
		if ( $user_id < 1 ) {
			return '<div class="arnsmesu-lst arnsmesu-lst-favorites" data-arnsmesu-favorites="browser"><div class="arnsmesu-lst-favorites__list" data-arnsmesu-target></div>' . $empty . '</div>';
		}
		$lists = ARNSMESU_Listings_Favorites::lists( $user_id );
		$posts = ARNSMESU_Listings_Favorites::posts( array_reverse( $lists['favorites'] ), 'favorites' );
		$grid  = ARNSMESU_Listings_Render::grid( $posts );
		return '<div class="arnsmesu-lst arnsmesu-lst-favorites" data-arnsmesu-favorites="site"><div class="arnsmesu-lst-favorites__list" data-arnsmesu-target>' . $grid . '</div>' . ( '' === $grid ? $empty : '' ) . '</div>';
	}

	/**
	 * The comparison: a signed-in user's table from the site, a visitor's from the browser
	 * (listings.js loads it).
	 *
	 * @return string
	 */
	public static function compare_block() {
		self::enqueue();
		$user_id = get_current_user_id();
		$table   = '';
		if ( $user_id > 0 ) {
			$lists = ARNSMESU_Listings_Favorites::lists( $user_id );
			$table = ARNSMESU_Listings_Render::compare_table( ARNSMESU_Listings_Favorites::posts( ARNSMESU_Listings_Favorites::clean_list( $lists['compare'], 'compare' ), 'compare' ) );
		}
		$empty = '<p class="arnsmesu-lst-empty" data-arnsmesu-empty>' . esc_html__( 'Choose Compare on two or more listings to see them side by side.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		return '<div class="arnsmesu-lst arnsmesu-lst-comparison" data-arnsmesu-compare="' . ( $user_id > 0 ? 'site' : 'browser' ) . '"><div class="arnsmesu-lst-comparison__table" data-arnsmesu-target>' . $table . '</div>' . ( '' === $table ? $empty : '' ) . '</div>';
	}

	/**
	 * Term cards of a listing taxonomy with their live number of published listings.
	 *
	 * @param array $atts taxonomy, parent (slug), limit, hide_empty, heading.
	 * @return string
	 */
	public static function terms_block( array $atts ) {
		$taxonomy = sanitize_key( self::att( $atts, 'taxonomy' ) );
		$object   = get_taxonomy( $taxonomy );
		$types    = $object ? array_values( array_intersect( (array) $object->object_type, array_keys( ARNSMESU_Listings::types() ) ) ) : array();
		if ( array() === $types ) {
			return '';
		}
		$parent = 0;
		if ( '' !== self::att( $atts, 'parent' ) ) {
			$term   = get_term_by( 'slug', sanitize_title( self::att( $atts, 'parent' ) ), $taxonomy );
			$parent = $term instanceof WP_Term ? (int) $term->term_id : -1;
		}
		if ( $parent < 0 ) {
			return '';
		}
		$limit = (int) self::att( $atts, 'limit', '24' );
		// All terms: WordPress adds the children's listings to a count only for children in the result.
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => '0' !== self::att( $atts, 'hide_empty', '1' ),
				'pad_counts' => true,
				'orderby'    => 'name',
			)
		);
		$terms = is_array( $terms ) ? wp_list_filter( $terms, array( 'parent' => $parent ) ) : array();
		if ( array() === $terms ) {
			return '';
		}
		$archive = (string) get_post_type_archive_link( $types[0] );
		$items   = array();
		foreach ( array_slice( $terms, 0, max( 1, min( 100, $limit > 0 ? $limit : 24 ) ) ) as $term ) {
			$url = '';
			if ( $object->public ) {
				$link = get_term_link( $term );
				$url  = is_string( $link ) ? $link : '';
			} elseif ( '' !== $archive ) {
				$url = add_query_arg( ARNSMESU_Listings_Query::PREFIX . 'tax_' . $taxonomy, rawurlencode( $term->slug ), $archive );
			}
			$items[] = array(
				'name'  => $term->name,
				'url'   => $url,
				'count' => (int) $term->count,
				/* translators: %s: number of listings. */
				'text'  => sprintf( _n( '%s listing', '%s listings', (int) $term->count, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( (int) $term->count ) ),
			);
		}
		self::enqueue();
		$heading = self::att( $atts, 'heading', 'h3' );
		return self::template(
			'terms',
			array(
				'taxonomy' => $taxonomy,
				'heading'  => in_array( $heading, array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $heading : 'h3',
				'items'    => $items,
			)
		);
	}

	/**
	 * [arnsmesu_listing_details]: the details of the listing being shown, or of id="" when it
	 * may be read.
	 *
	 * @param array $atts id.
	 * @return string
	 */
	public static function details_shortcode( array $atts ) {
		$id   = absint( self::att( $atts, 'id' ) );
		$post = $id ? get_post( $id ) : get_post();
		if ( ! $post instanceof WP_Post || ! ARNSMESU_Listings::is_listing( $post ) ) {
			return '';
		}
		if ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post->ID ) ) {
			return '';
		}
		return self::details_block( $post );
	}

	/**
	 * The details block of a listing, marked as printed (no second one after the content).
	 *
	 * @param WP_Post $post Listing.
	 * @param array   $args ARNSMESU_Listings_Render::details() arguments.
	 * @return string
	 */
	public static function details_block( WP_Post $post, array $args = array() ) {
		self::$printed[ $post->ID ] = true;
		self::enqueue();
		return ARNSMESU_Listings_Render::details( $post, $args );
	}

	/**
	 * Prints the listing's content inside the module's own single layout.
	 *
	 * @return void
	 */
	public static function print_content() {
		self::$in_content = true;
		the_content();
		self::$in_content = false;
	}

	/**
	 * A mortgage or vehicle finance calculator (works in the browser; nothing is sent).
	 *
	 * @param array $atts mode (mortgage | finance), price, heading.
	 * @return string
	 */
	public static function calculator_block( array $atts ) {
		$mode  = 'finance' === self::att( $atts, 'mode' ) ? 'finance' : 'mortgage';
		$price = self::att( $atts, 'price' );
		if ( ! is_numeric( $price ) && is_singular() ) {
			$post  = get_queried_object();
			$price = $post instanceof WP_Post ? (string) ARNSMESU_Listings::field( $post->ID, 'price' ) : '';
		}
		$price   = is_numeric( $price ) && (float) $price > 0 ? (string) round( (float) $price, 2 ) : '';
		$heading = self::att( $atts, 'heading', 'h2' );
		self::enqueue();
		return self::template(
			'calculator',
			array(
				'mode'     => $mode,
				'id'       => ARNSMESU_Listings_Render::uid( 'arnsmesu-lst-calc' ),
				'heading'  => in_array( $heading, array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $heading : 'h2',
				'currency' => ARNSMESU_Listings::currency(),
				'price'    => $price,
				'down'     => '' !== $price ? (string) round( (float) $price * ( 'finance' === $mode ? 0.1 : 0.2 ) ) : '',
				'rate'     => 'finance' === $mode ? '7.9' : '6.5',
				'term'     => 'finance' === $mode ? '60' : '30',
			)
		);
	}

	/* Theme integration -------------------------------------------------------------------------- */

	/**
	 * vendix_theme/location: the module's own layout of a listing (single) and of a listing
	 * archive, unless a layout was printed or an Elementor Theme Builder layout takes it.
	 *
	 * @param bool   $printed  Whether a layout was printed.
	 * @param string $location header, footer, single or archive.
	 * @return bool
	 */
	public static function theme_location( $printed, $location ) {
		if ( $printed || ! in_array( $location, array( 'single', 'archive' ), true ) ) {
			return $printed;
		}
		if ( function_exists( 'elementor_location_exits' ) && elementor_location_exits( $location, true ) ) {
			return $printed;
		}
		if ( 'single' === $location ) {
			if ( ! is_singular( array_keys( ARNSMESU_Listings::types() ) ) ) {
				return $printed;
			}
			echo self::template( 'single', array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its output.
			return true;
		}
		$type = ARNSMESU_Listings_Query::archive_type( $GLOBALS['wp_query'] );
		if ( '' === $type ) {
			return $printed;
		}
		echo self::archive_html( $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its output.
		return true;
	}

	/**
	 * A listing archive of the main query (templates/listings/archive.php): title, search
	 * form, results with the archive's own paging, then the map.
	 *
	 * @param string $type Post type.
	 * @return string
	 */
	public static function archive_html( $type ) {
		global $wp_query;
		$params  = ARNSMESU_Listings_Query::params( $type );
		$profile = ARNSMESU_Listings::profile( $type );
		$map     = '';
		if ( ! empty( $profile['map'] ) ) {
			$map = self::map_block( array( 'type' => $type ) );
		}
		return self::template(
			'archive',
			array(
				'type'        => $type,
				'title'       => get_the_archive_title(),
				'description' => get_the_archive_description(),
				'search'      => self::search_block( array( 'type' => $type ) ),
				'results'     => self::results_html(
					$type,
					$wp_query,
					$params,
					static function ( $page ) {
						return get_pagenum_link( $page );
					},
					'h2'
				),
				'map'         => $map,
			)
		);
	}

	/**
	 * the_content: the details block after a listing's content (main query, once).
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function content( $content ) {
		if ( self::$in_content || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post instanceof WP_Post || (int) $post->ID !== (int) get_queried_object_id() || isset( self::$printed[ $post->ID ] ) || ! ARNSMESU_Listings::is_listing( $post ) ) {
			return $content;
		}
		if ( false !== strpos( (string) $content, 'arnsmesu-lst-details' ) ) {
			return $content;
		}
		return $content . self::details_block( $post );
	}

	/* Templates and assets ------------------------------------------------------------------------ */

	/**
	 * A template of templates/listings/, or the theme's copy.
	 *
	 * @param string $name Template name (TEMPLATES).
	 * @param array  $data Data, given to the template as $arnsmesu_listing.
	 * @return string
	 */
	public static function template( $name, array $data ) {
		if ( ! in_array( $name, self::TEMPLATES, true ) ) {
			return '';
		}
		$file = locate_template( array( 'arn-smart-site-utilities-for-elementor/listings/' . $name . '.php' ) );
		if ( '' === $file ) {
			$file = ARNSMESU_PATH . 'templates/listings/' . $name . '.php';
		}
		return self::include_template( $file, $data );
	}

	/**
	 * Runs a template file with its data.
	 *
	 * @param string $arnsmesu_file    Template file.
	 * @param array  $arnsmesu_listing Data of the template.
	 * @return string
	 */
	private static function include_template( $arnsmesu_file, array $arnsmesu_listing ) {
		ob_start();
		include $arnsmesu_file;
		return (string) ob_get_clean();
	}

	/**
	 * wp_enqueue_scripts (priority 5): registers the stylesheet and scripts.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_Listings::asset_url( 'css/listings.css' ), array(), ARNSMESU_VERSION );
		wp_register_script(
			self::HANDLE,
			ARNSMESU_Listings::asset_url( 'js/listings.js' ),
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			self::MAP_HANDLE,
			ARNSMESU_Listings::asset_url( 'js/listings-map.js' ),
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( self::HANDLE, 'window.arnsmesuListings = ' . wp_json_encode( self::script_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
	}

	/**
	 * Settings and texts of listings.js.
	 *
	 * @return array
	 */
	private static function script_data() {
		$settings  = ARNSMESU_Listings::settings();
		$logged_in = is_user_logged_in();
		return array(
			'rest'       => esc_url_raw( rest_url( ARNSMESU_Listings::rest_namespace() . '/listings/' ) ),
			'nonce'      => $logged_in ? wp_create_nonce( 'wp_rest' ) : '',
			'loggedIn'   => $logged_in,
			'guests'     => ! empty( $settings['favorites']['guests'] ),
			'compareMax' => ARNSMESU_Listings_Favorites::compare_max(),
			'storageKey' => ARNSMESU_Listings_Favorites::STORAGE_KEY,
			'loginUrl'   => wp_login_url( self::current_url() ),
			'lists'      => $logged_in ? ARNSMESU_Listings_Favorites::lists( get_current_user_id() ) : null,
			'text'       => array(
				'saved'       => __( 'Saved.', 'arn-smart-site-utilities-for-elementor' ),
				'unsaved'     => __( 'Removed from your saved listings.', 'arn-smart-site-utilities-for-elementor' ),
				'compared'    => __( 'Added to the comparison.', 'arn-smart-site-utilities-for-elementor' ),
				'uncompared'  => __( 'Removed from the comparison.', 'arn-smart-site-utilities-for-elementor' ),
				'compareFull' => __( 'The comparison is full. Remove a listing first.', 'arn-smart-site-utilities-for-elementor' ),
				'compareType' => __( 'You can compare listings of one kind at a time. Clear the comparison first.', 'arn-smart-site-utilities-for-elementor' ),
				'listFull'    => __( 'Your saved listings are full. Remove one first.', 'arn-smart-site-utilities-for-elementor' ),
				'failed'      => __( 'That did not work. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: 1: number of the photo, 2: number of photos. */
				'photo'       => __( 'Photo %1$d of %2$d', 'arn-smart-site-utilities-for-elementor' ),
				'monthly'     => __( 'Monthly payment', 'arn-smart-site-utilities-for-elementor' ),
				'interest'    => __( 'Total interest', 'arn-smart-site-utilities-for-elementor' ),
				'total'       => __( 'Total paid', 'arn-smart-site-utilities-for-elementor' ),
				'invalid'     => __( 'Enter a price, a down payment below it, a rate of 0 or more and a term.', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
	}

	/**
	 * Enqueues the listings assets for a block printed in this request (registers them first
	 * when the block prints before wp_enqueue_scripts, e.g. in REST).
	 *
	 * @param bool $map Also the map script.
	 * @return void
	 */
	public static function enqueue( $map = false ) {
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
		if ( $map ) {
			wp_enqueue_script( self::MAP_HANDLE );
		}
	}

	/**
	 * wp_enqueue_scripts (priority 20): the stylesheet in the head of listing pages and of
	 * pages whose content has a shortcode of the module, so the blocks do not jump.
	 *
	 * @return void
	 */
	public static function enqueue_early() {
		$needed = is_singular( array_keys( ARNSMESU_Listings::types() ) ) || '' !== ARNSMESU_Listings_Query::archive_type( $GLOBALS['wp_query'] );
		if ( ! $needed && is_singular() ) {
			$post   = get_queried_object();
			$needed = $post instanceof WP_Post && false !== strpos( $post->post_content, '[arnsmesu_listing_' );
		}
		if ( $needed ) {
			wp_enqueue_style( self::HANDLE );
		}
	}
}
