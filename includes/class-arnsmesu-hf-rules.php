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
				$match = is_singular() && (int) get_queried_object_id() === (int) $arg;
				break;
			case 'term':
				$match = ( is_category() || is_tag() || is_tax() ) && (int) get_queried_object_id() === (int) $arg;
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
	 * array( 'id' => post ID, 'rule' => winning rule ) or null.
	 */
	public static function choose( $type ) {
		if ( array_key_exists( $type, self::$chosen ) ) {
			return self::$chosen[ $type ];
		}
		$best = null;
		// Published layouts with a model only; read from the autoloaded index, not from the posts.
		foreach ( ARNSMESU_HF::index( $type ) as $layout ) {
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
		self::$chosen[ $type ] = $best;
		return $best;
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
			if ( 'attachment' === $type || 'elementor_library' === $type ) {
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
