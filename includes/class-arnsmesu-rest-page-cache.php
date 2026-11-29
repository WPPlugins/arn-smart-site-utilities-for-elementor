<?php
/**
 * Page caches and the REST answers of this plugin (PZ-WK-48).
 *
 * Every answer of the plugin's REST routes says in its Cache-Control header whether
 * a shared cache may keep it, and for how long: the live search keeps its prices to
 * the visitor's own browser ("private"), bookings and forms answer "no-store".
 * LiteSpeed Cache does not read that header: with its "Cache REST API" setting (on
 * by default) it keeps a GET answer of the REST API for every visitor without a
 * login for its REST TTL (a week by default), unless the request tells it otherwise
 * through its own actions or the DONOTCACHEPAGE constant.
 *
 * serve() (rest_pre_serve_request) passes the answer's own header on to the page
 * caches, for the plugin's namespaces only and only for GET and HEAD (no page cache
 * keeps the other methods):
 *
 * - no-store, no-cache or private, or no lifetime for a shared cache (no
 *   Cache-Control header, max-age=0): not kept. DONOTCACHEPAGE, which LiteSpeed
 *   Cache and the other page cache plugins read, and litespeed_control_set_nocache.
 * - a lifetime (s-maxage, else max-age): kept that long. litespeed_control_set_ttl.
 *
 * The method is the HTTP request's, the one a page cache looks at: ?_method= and
 * X-HTTP-Method-Override make WordPress run a GET as another method (or answer that
 * the route lacks it), and that answer would be kept under the address of the GET.
 *
 * Without LiteSpeed Cache its actions have no listener. The headers the browser gets
 * do not change.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Rest_Page_Cache {

	/** The REST namespaces of the plugin. */
	const NAMESPACES = array( 'arnsmesu/v1', 'arn-smart-site-utilities-for-elementor/v1' );

	/** The reason LiteSpeed Cache writes in its debug log. */
	const REASON = 'ARN Smart Site Utilities: the Cache-Control of the REST answer';

	/**
	 * rest_pre_serve_request: tells the page caches what the Cache-Control header of an
	 * answer of the plugin allows. The answer itself is not changed.
	 *
	 * @param bool             $served  Whether the request has been served already.
	 * @param WP_HTTP_Response $result  The answer.
	 * @param WP_REST_Request  $request The request.
	 * @return bool $served as it came.
	 */
	public static function serve( $served, $result, $request ) {
		if ( ! $result instanceof WP_HTTP_Response || ! $request instanceof WP_REST_Request ) {
			return $served;
		}
		if ( ! in_array( self::method( $request ), array( 'GET', 'HEAD' ), true ) || ! self::is_own_route( $request->get_route() ) ) {
			return $served;
		}

		$lifetime = self::lifetime( self::cache_control( $result->get_headers() ) );
		if ( $lifetime > 0 ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own action.
			do_action( 'litespeed_control_set_ttl', $lifetime, self::REASON );
			return $served;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant that page cache plugins read.
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own action.
		do_action( 'litespeed_control_set_nocache', self::REASON );
		return $served;
	}

	/**
	 * How long a shared cache may keep an answer, by its Cache-Control header.
	 *
	 * @param string $cache_control Value of the header; '' without one.
	 * @return int Seconds: s-maxage, else max-age. 0 when a shared cache must not keep
	 *             it: no-store, no-cache, private, max-age=0 or no lifetime at all.
	 */
	public static function lifetime( $cache_control ) {
		$max_age  = 0;
		$s_maxage = null;
		foreach ( explode( ',', strtolower( (string) $cache_control ) ) as $directive ) {
			$parts = explode( '=', $directive, 2 );
			$name  = trim( $parts[0] );
			$value = isset( $parts[1] ) ? trim( $parts[1], " \t\"" ) : '';
			if ( in_array( $name, array( 'no-store', 'no-cache', 'private' ), true ) ) {
				return 0;
			}
			if ( 'max-age' === $name && ctype_digit( $value ) ) {
				$max_age = (int) $value;
			} elseif ( 's-maxage' === $name && ctype_digit( $value ) ) {
				$s_maxage = (int) $value;
			}
		}
		return null === $s_maxage ? $max_age : $s_maxage;
	}

	/**
	 * The method of the request as a page cache sees it: the HTTP request's, not the
	 * one ?_method= or X-HTTP-Method-Override gives WordPress. Without an HTTP request
	 * (WP-CLI, a test) the REST request's own.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return string In upper case, as GET.
	 */
	private static function method( WP_REST_Request $request ) {
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ) {
			return strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
		}
		return strtoupper( (string) $request->get_method() );
	}

	/**
	 * Whether a route belongs to a namespace of the plugin.
	 *
	 * @param string $route Route of the request, as /arnsmesu/v1/live-search.
	 * @return bool
	 */
	private static function is_own_route( $route ) {
		foreach ( self::NAMESPACES as $namespace ) {
			$base = '/' . $namespace;
			if ( $base === $route || 0 === strpos( (string) $route, $base . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The Cache-Control header of an answer, whatever the case of its name.
	 *
	 * @param array $headers Headers of the answer.
	 * @return string '' without one.
	 */
	private static function cache_control( array $headers ) {
		foreach ( $headers as $name => $value ) {
			if ( 'cache-control' === strtolower( (string) $name ) && is_scalar( $value ) ) {
				return (string) $value;
			}
		}
		return '';
	}
}
