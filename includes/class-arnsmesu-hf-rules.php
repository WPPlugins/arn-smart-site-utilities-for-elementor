<?php
/**
 * Header & Footer Builder: where a layout shows.
 *
 * Rules are short strings:
 *   entire · front · blog · search · 404
 *   singular:<post type> · archive:<post type>
 *   post:<id> · term:<id>
 *   woo:shop · woo:product · woo:cart · woo:checkout · woo:account
 *
 * The most specific matching rule wins (weights below); an exclude rule that
 * matches takes the layout out of the page. On a tie the layout edited last wins.
 *
 * A header or footer chosen on a single page (PAGE_META, VDX-F-054) comes
 * before the rules there: a published layout of that type, or "none" for no
 * layout. Any other value leaves the page to the rules.
 *
 * Multilingual sites (WPML, Polylang; VDX-D-03, user decision 2026-11-05): rules
 * are written with the originals in the default language. post: and term:
 * compare the queried page or term together with its original, so a rule written
 * with the original matches its translations and a rule written with a
 * translation keeps matching it; a translated page without a choice of its own
 * takes the choice of its original. The layout printed is the translation of the
 * chosen one in the visitor's language (ARNSMESU_HF::translation()). Without a
 * multilingual plugin every rule answers as before.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_HF_Rules {

	const WEIGHTS = array(
		'post'     => 100,
		'front'    => 90,
		'search'   => 80,
		'404'      => 80,
		'woo'      => 70,
		'term'     => 60,
		'blog'     => 55,
		'singular' => 50,
		'archive'  => 40,
		'entire'   => 10,
	);

	/** Post meta of the layout chosen on a page, per type: a layout ID or PAGE_NONE. */
	const PAGE_META = array(
		'header' => '_arnsmesu_hf_header',
		'footer' => '_arnsmesu_hf_footer',
	);

	/** Page choice: no layout of the type on this page. */
	const PAGE_NONE = 'none';

	/** @var array<string,array|null> Chosen layout per type for this request. */
	private static $chosen = array();

	/** Rules kept only when they have a known form. */
	public static function sanitize( $raw ) {
		$out = array(
			'include' => array(),
			'exclude' => array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Display rule list, not a query argument.
		);
		foreach ( array( 'include', 'exclude' ) as $list ) {
			foreach ( isset( $raw[ $list ] ) && is_array( $raw[ $list ] ) ? $raw[ $list ] : array() as $rule ) {
				$rule = is_string( $rule ) ? strtolower( trim( $rule ) ) : '';
				if ( preg_match( '/^(?:entire|front|blog|search|404|woo:(?:shop|product|cart|checkout|account)|(?:singular|archive):[a-z0-9_-]{1,20}|(?:post|term):\d{1,12})$/', $rule ) ) {
					$out[ $list ][] = $rule;
				}
			}
			$out[ $list ] = array_values( array_unique( $out[ $list ] ) );
		}
		return $out;
	}

	/** Weight of a rule on the current request, 0 when it does not match. */
	public static function weight( $rule ) {
		$parts = explode( ':', $rule, 2 );
		$kind  = $parts[0];
		$arg   = isset( $parts[1] ) ? $parts[1] : '';
		$match = false;
		switch ( $kind ) {
			case 'entire':
				$match = true;
				break;
			case 'front':
				$match = is_front_page();
				break;
			case 'blog':
				$match = is_home();
				break;
			case 'search':
				$match = is_search();
				break;
			case '404':
				$match = is_404();
				break;
			case 'singular':
				$match = is_singular( $arg );
				break;
			case 'archive':
				$match = is_post_type_archive( $arg ) || ( 'post' === $arg && ( is_category() || is_tag() || is_date() || is_author() ) );
				break;
			case 'post':
				$match = in_array( (int) $arg, self::page_ids(), true );
				break;
			case 'term':
				$match = ( is_category() || is_tag() || is_tax() ) && in_array( (int) $arg, self::queried_ids(), true );
				break;
			case 'woo':
				$checks = array(
					'shop'     => 'is_shop',
					'product'  => 'is_product',
					'cart'     => 'is_cart',
					'checkout' => 'is_checkout',
					'account'  => 'is_account_page',
				);
				$match  = isset( $checks[ $arg ] ) && function_exists( $checks[ $arg ] ) && call_user_func( $checks[ $arg ] );
				break;
		}
		return $match && isset( self::WEIGHTS[ $kind ] ) ? self::WEIGHTS[ $kind ] : 0;
	}

	/**
	 * The published layout of a type for this request:
	 * array( 'id' => post ID, 'rule' => winning rule ) or null. On a multilingual
	 * site the ID is that of the layout printed: the translation of the chosen
	 * original in the visitor's language when there is one.
	 */
	public static function choose( $type ) {
		if ( array_key_exists( $type, self::$chosen ) ) {
			return self::$chosen[ $type ];
		}
		// Published layouts with a model only; read from the autoloaded index, not from the posts.
		$index  = ARNSMESU_HF::index( $type );
		$page   = self::page_choice( $type, $index );
		$chosen = false !== $page ? $page : self::best( $index );
		if ( $chosen ) {
			$chosen['id'] = ARNSMESU_HF::translation( $chosen['id'] );
		}
		self::$chosen[ $type ] = $chosen;
		return self::$chosen[ $type ];
	}

	/**
	 * The layout of the display rules for this request:
	 * array( 'id' => post ID, 'rule' => winning rule, 'weight' => its weight ) or null.
	 *
	 * @param array $index Published layouts of a type, newest edit first.
	 * @return array|null
	 */
	private static function best( array $index ) {
		$best = null;
		foreach ( $index as $layout ) {
			$rules = self::sanitize( isset( $layout['rules'] ) ? $layout['rules'] : array() );
			foreach ( $rules['exclude'] as $rule ) {
				if ( self::weight( $rule ) > 0 ) {
					continue 2;
				}
			}
			$weight = 0;
			$winner = '';
			foreach ( $rules['include'] as $rule ) {
				$current = self::weight( $rule );
				if ( $current > $weight ) {
					$weight = $current;
					$winner = $rule;
				}
			}
			// Layouts come newest first, so on a tie the first one found stays.
			if ( $weight > 0 && ( null === $best || $weight > $best['weight'] ) ) {
				$best = array(
					'id'     => (int) $layout['id'],
					'rule'   => $winner,
					'weight' => $weight,
				);
			}
		}
		return $best;
	}

	/**
	 * The layout the display rules choose for a single post on its own page,
	 * without a choice saved on the post: the edit screens name it ("By display
	 * rules (now: …)"). The main query stands for that page while the rules are
	 * weighed and is put back after.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $type header or footer.
	 * @return array|null array( 'id' => layout ID, 'rule' => …, 'weight' => … ) or null.
	 */
	public static function rules_choice_for( WP_Post $post, $type ) {
		global $wp_query, $wp_the_query;
		$saved = array( $wp_query, $wp_the_query );
		$query = 'page' === $post->post_type ? array( 'page_id' => $post->ID ) : array(
			'p'         => $post->ID,
			'post_type' => $post->post_type,
		);

		$wp_query     = new WP_Query( $query + array( 'post_status' => 'any' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back below.
		$wp_the_query = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back below.
		$best         = self::best( ARNSMESU_HF::index( $type ) );
		list( $wp_query, $wp_the_query ) = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The request's own queries.
		return $best;
	}

	/**
	 * The layout chosen on the page of this request (PAGE_META, page_id()):
	 * array( 'id' => layout ID, 'rule' => 'post:<page ID>' ), null for "none",
	 * or false when the page leaves it to the display rules. The rule names the
	 * page, as a layout set for one page does (names_page()).
	 *
	 * @param string $type  header or footer.
	 * @param array  $index Published layouts of the type (ARNSMESU_HF::index()).
	 * @return array|null|false
	 */
	private static function page_choice( $type, array $index ) {
		$page_id = self::page_id();
		if ( ! isset( self::PAGE_META[ $type ] ) || ! $page_id ) {
			return false;
		}
		$value = self::page_value( $page_id, $type );
		if ( self::PAGE_NONE === $value ) {
			return null;
		}
		if ( ! ctype_digit( $value ) ) {
			return false;
		}
		// The index holds the originals: a page that chose a translation chose its original.
		$layout_id = self::original( (int) $value, ARNSMESU_HF::POST_TYPE );
		foreach ( $index as $layout ) {
			if ( (int) $layout['id'] === $layout_id ) {
				return array(
					'id'   => $layout_id,
					'rule' => 'post:' . $page_id,
				);
			}
		}
		// A layout that is unpublished, deleted or of the other type.
		return false;
	}

	/**
	 * The choice of a type saved on a page (PAGE_META). On a multilingual site a
	 * translation without a choice of its own has the choice of its original.
	 *
	 * @param int    $page_id Page ID.
	 * @param string $type    header or footer.
	 * @return string
	 */
	private static function page_value( $page_id, $type ) {
		$value = (string) get_post_meta( $page_id, self::PAGE_META[ $type ], true );
		if ( '' !== $value ) {
			return $value;
		}
		$original = self::original( $page_id, (string) get_post_type( $page_id ) );
		return $original !== $page_id ? (string) get_post_meta( $original, self::PAGE_META[ $type ], true ) : $value;
	}

	/**
	 * The original of a post or term in the default language; the ID itself
	 * without a multilingual plugin or a translation in that language.
	 *
	 * @param int    $id   Post or term ID.
	 * @param string $type Post type or taxonomy.
	 * @return int
	 */
	private static function original( $id, $type ) {
		return class_exists( 'ARNSMESU_Multilingual' ) ? ARNSMESU_Multilingual::original_id( $id, $type ) : (int) $id;
	}

	/**
	 * The page that stands for this request: a single post or page, and the two
	 * lists that are pages of their own, the Posts page (Settings → Reading) and
	 * WooCommerce's Shop page; 0 for any other request. Its header and footer
	 * choice and a post:<id> rule apply there, and so do the SEO box
	 * (ARNSMESU_Meta) and the page lists of the push box.
	 *
	 * @return int
	 */
	public static function page_id() {
		if ( is_singular() ) {
			return (int) get_queried_object_id();
		}
		if ( is_home() && ! is_front_page() ) {
			return (int) get_option( 'page_for_posts' );
		}
		if ( function_exists( 'is_shop' ) && function_exists( 'wc_get_page_id' ) && is_shop() ) {
			return max( 0, (int) wc_get_page_id( 'shop' ) );
		}
		return 0;
	}

	/** page_id() and, on a multilingual site, its original. */
	private static function page_ids() {
		$id = self::page_id();
		if ( ! $id ) {
			return array();
		}
		return array_values( array_unique( array( $id, self::original( $id, (string) get_post_type( $id ) ) ) ) );
	}

	/**
	 * The queried post or term of the request with its original.
	 *
	 * @return int[]
	 */
	private static function queried_ids() {
		$object = get_queried_object();
		$id     = (int) get_queried_object_id();
		if ( $object instanceof WP_Post ) {
			return array_values( array_unique( array( $id, self::original( $id, $object->post_type ) ) ) );
		}
		if ( $object instanceof WP_Term ) {
			return array_values( array_unique( array( $id, self::original( $id, $object->taxonomy ) ) ) );
		}
		return array( $id );
	}

	/**
	 * Whether a rule names one page rather than a group of pages: a WooCommerce
	 * page such as woo:checkout, or a single page (post:<id>). The plain checkout
	 * of the Vendix theme keeps out what broad rules place there.
	 *
	 * @param string $rule Rule string.
	 * @return bool
	 */
	public static function names_page( $rule ) {
		$parts = explode( ':', (string) $rule, 2 );
		return in_array( $parts[0], array( 'woo', 'post' ), true );
	}

	/** Readable name of a rule for the screen and the admin bar. */
	public static function label( $rule ) {
		$parts = explode( ':', $rule, 2 );
		$arg   = isset( $parts[1] ) ? $parts[1] : '';
		switch ( $parts[0] ) {
			case 'entire':
				return __( 'Entire site', 'arn-smart-site-utilities-for-elementor' );
			case 'front':
				return __( 'Front page', 'arn-smart-site-utilities-for-elementor' );
			case 'blog':
				return __( 'Blog page', 'arn-smart-site-utilities-for-elementor' );
			case 'search':
				return __( 'Search results', 'arn-smart-site-utilities-for-elementor' );
			case '404':
				return __( '404 page', 'arn-smart-site-utilities-for-elementor' );
			case 'singular':
				$object = get_post_type_object( $arg );
				/* translators: %s: post type name. */
				return sprintf( __( 'Single: %s', 'arn-smart-site-utilities-for-elementor' ), $object ? $object->labels->name : $arg );
			case 'archive':
				$object = get_post_type_object( $arg );
				/* translators: %s: post type name. */
				return sprintf( __( 'Archive: %s', 'arn-smart-site-utilities-for-elementor' ), $object ? $object->labels->name : $arg );
			case 'post':
				/* translators: %s: post title. */
				return sprintf( __( 'Page: %s', 'arn-smart-site-utilities-for-elementor' ), get_the_title( (int) $arg ) );
			case 'term':
				$term = get_term( (int) $arg );
				/* translators: %s: term name. */
				return sprintf( __( 'Category or tag: %s', 'arn-smart-site-utilities-for-elementor' ), $term && ! is_wp_error( $term ) ? $term->name : '#' . $arg );
			case 'woo':
				$names = array(
					'shop'     => __( 'Shop', 'arn-smart-site-utilities-for-elementor' ),
					'product'  => __( 'Product pages', 'arn-smart-site-utilities-for-elementor' ),
					'cart'     => __( 'Cart', 'arn-smart-site-utilities-for-elementor' ),
					'checkout' => __( 'Checkout', 'arn-smart-site-utilities-for-elementor' ),
					'account'  => __( 'My account', 'arn-smart-site-utilities-for-elementor' ),
				);
				return isset( $names[ $arg ] ) ? 'WooCommerce: ' . $names[ $arg ] : $rule;
		}
		return $rule;
	}

	/** Location choices for the builder screen (without single pages and terms, which the condition picker searches). */
	public static function choices() {
		$out = array(
			'entire' => self::label( 'entire' ),
			'front'  => self::label( 'front' ),
			'blog'   => self::label( 'blog' ),
			'search' => self::label( 'search' ),
			'404'    => self::label( '404' ),
		);
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type => $object ) {
			// Media, Elementor templates and Elementor's Floating Elements have no page a visitor browses.
			if ( in_array( $type, array( 'attachment', 'elementor_library', 'e-floating-buttons' ), true ) ) {
				continue;
			}
			$out[ 'singular:' . $type ] = self::label( 'singular:' . $type );
			if ( 'post' === $type || $object->has_archive ) {
				$out[ 'archive:' . $type ] = self::label( 'archive:' . $type );
			}
		}
		if ( class_exists( 'WooCommerce' ) ) {
			foreach ( array( 'shop', 'product', 'cart', 'checkout', 'account' ) as $page ) {
				$out[ 'woo:' . $page ] = self::label( 'woo:' . $page );
			}
		}
		return $out;
	}
}
