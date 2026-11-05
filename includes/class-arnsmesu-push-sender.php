<?php
/**
 * Push Notifications (VDX-F-056): the requests to the browsers' push services
 * (RFC 8030) and the check of their addresses.
 *
 * A subscription's endpoint is an address the visitor's browser gave; the site
 * posts to it later from a job. So that nobody can make the site post to other
 * addresses (server-side request forgery), an endpoint is taken and used only
 * when it is https on port 443, names a host (not an IP address) and that host
 * belongs to a known push service (HOSTS, extended with the
 * arnsmesu_push_endpoint_hosts filter). Redirects are not followed.
 *
 * The requests of a group go out in parallel with WordPress's bundled
 * WpOrg\Requests\Requests::request_multiple() (cURL; without cURL Requests
 * sends them one after the other). Like wp_remote_post(), each request first
 * passes the pre_http_request filter and the WP_HTTP_BLOCK_EXTERNAL check, and
 * goes through the proxy of wp-config.php when one is set.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Sender {

	/**
	 * Push service hosts (the host itself or a subdomain): Chrome, Chromium Edge,
	 * Opera, Samsung Internet and Brave (FCM); Firefox; Safari on macOS, iPhone
	 * and iPad; the old Edge.
	 */
	const HOSTS = array( 'googleapis.com', 'mozilla.com', 'push.apple.com', 'notify.windows.com' );

	/** Most requests sent at once. */
	const BATCH = 50;

	/** Seconds to connect, and for the whole request. */
	const CONNECT_TIMEOUT = 5;
	const TIMEOUT         = 10;

	/** Longest endpoint address (the column's size). */
	const MAX_ENDPOINT = 1000;

	/**
	 * The push service hosts endpoints may use.
	 *
	 * @return string[]
	 */
	public static function hosts() {
		/**
		 * Hosts of push services whose endpoints the site takes (a host or its subdomains).
		 *
		 * @param string[] $hosts Hosts.
		 */
		$hosts = (array) apply_filters( 'arnsmesu_push_endpoint_hosts', self::HOSTS );
		return array_values( array_filter( array_map( 'strtolower', array_map( 'strval', $hosts ) ) ) );
	}

	/**
	 * Whether an endpoint may be stored and posted to (see the file comment).
	 *
	 * @param mixed $endpoint Address.
	 * @return bool
	 */
	public static function endpoint_allowed( $endpoint ) {
		if ( ! is_string( $endpoint ) || '' === $endpoint || strlen( $endpoint ) > self::MAX_ENDPOINT || 1 === preg_match( '/[\s\x00-\x1f\x7f\\\\]/', $endpoint ) ) {
			return false;
		}
		$parts = wp_parse_url( $endpoint );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || 'https' !== strtolower( $parts['scheme'] ) ) {
			return false;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		if ( false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) || 1 !== preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
			return false;
		}
		foreach ( self::hosts() as $allowed ) {
			if ( $host === $allowed || substr( $host, -strlen( '.' . $allowed ) ) === '.' . $allowed ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The rough browser class of a subscription, from its endpoint's host.
	 *
	 * @param string $endpoint Endpoint address.
	 * @return string chrome, firefox, safari, edge or other.
	 */
	public static function browser_of_endpoint( $endpoint ) {
		$host = strtolower( (string) wp_parse_url( $endpoint, PHP_URL_HOST ) );
		$map  = array(
			'googleapis.com'     => 'chrome',
			'mozilla.com'        => 'firefox',
			'push.apple.com'     => 'safari',
			'notify.windows.com' => 'edge',
		);
		foreach ( $map as $suffix => $browser ) {
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				return $browser;
			}
		}
		return 'other';
	}

	/**
	 * Whether the requests of a group go out in parallel (cURL); the admin
	 * screen says "slow sending" otherwise.
	 *
	 * @return bool
	 */
	public static function parallel() {
		return function_exists( 'curl_multi_init' ) && \WpOrg\Requests\Transport\Curl::test( array( 'ssl' => true ) );
	}

	/**
	 * Sends a group of requests (at most BATCH) and reads their answers.
	 *
	 * @param array $requests Key (the subscription ID) => array( endpoint, headers, body ).
	 * @return array Key => array( code: HTTP status, 0 for no answer; retry_after: seconds or 0; host ).
	 */
	public static function send( array $requests ) {
		$results  = array();
		$multiple = array();
		$http     = _wp_http_get_object();
		$agent    = 'ARN-Smart-Site-Utilities/' . ARNSMESU_VERSION . '; ' . home_url( '/' );
		foreach ( $requests as $key => $request ) {
			$url  = (string) $request['endpoint'];
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( ! self::endpoint_allowed( $url ) ) {
				$results[ $key ] = self::result( 0, 0, $host );
				continue;
			}
			$args = array(
				'method'      => 'POST',
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'user-agent'  => $agent,
				'blocking'    => true,
				'headers'     => $request['headers'],
				'body'        => $request['body'],
				'sslverify'   => true,
			);
			/** This filter is documented in wp-includes/class-wp-http.php */
			$pre = apply_filters( 'pre_http_request', false, $args, $url ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, as wp_remote_post() runs it.
			if ( false !== $pre ) {
				$results[ $key ] = is_wp_error( $pre ) || ! is_array( $pre )
					? self::result( 0, 0, $host )
					: self::result( (int) wp_remote_retrieve_response_code( $pre ), self::retry_after( wp_remote_retrieve_header( $pre, 'retry-after' ) ), $host );
				continue;
			}
			// After pre_http_request, as in WP_Http::request().
			if ( $http->block_request( $url ) ) {
				$results[ $key ] = self::result( 0, 0, $host );
				continue;
			}
			$multiple[ $key ] = array(
				'url'     => $url,
				'headers' => $request['headers'],
				'data'    => $request['body'],
				'type'    => \WpOrg\Requests\Requests::POST,
				'options' => self::proxy_options( $url ),
			);
		}
		if ( ! $multiple ) {
			return $results;
		}
		$responses = \WpOrg\Requests\Requests::request_multiple(
			$multiple,
			array(
				'timeout'          => self::TIMEOUT,
				'connect_timeout'  => self::CONNECT_TIMEOUT,
				'follow_redirects' => false,
				'useragent'        => $agent,
				'verify'           => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
			)
		);
		foreach ( $multiple as $key => $request ) {
			$host     = strtolower( (string) wp_parse_url( $request['url'], PHP_URL_HOST ) );
			$response = isset( $responses[ $key ] ) ? $responses[ $key ] : null;
			if ( $response instanceof \WpOrg\Requests\Response ) {
				$retry           = isset( $response->headers['retry-after'] ) ? $response->headers['retry-after'] : '';
				$results[ $key ] = self::result( (int) $response->status_code, self::retry_after( $retry ), $host );
			} else {
				// A \WpOrg\Requests\Exception: no connection, a time-out, a TLS error.
				$results[ $key ] = self::result( 0, 0, $host );
			}
		}
		return $results;
	}

	/**
	 * The proxy of wp-config.php (WP_PROXY_HOST), as wp_remote_post() uses it.
	 *
	 * @param string $url Address.
	 * @return array Request options.
	 */
	private static function proxy_options( $url ) {
		$proxy = new WP_HTTP_Proxy();
		if ( ! $proxy->is_enabled() || ! $proxy->send_through_proxy( $url ) ) {
			return array();
		}
		$address = $proxy->host() . ':' . $proxy->port();
		return array(
			'proxy' => new \WpOrg\Requests\Proxy\Http( $proxy->use_authentication() ? array( $address, $proxy->username(), $proxy->password() ) : $address ),
		);
	}

	/**
	 * @param int    $code        HTTP status, 0 for no answer.
	 * @param int    $retry_after Seconds.
	 * @param string $host        Host of the push service.
	 * @return array
	 */
	private static function result( $code, $retry_after, $host ) {
		return array(
			'code'        => (int) $code,
			'retry_after' => (int) $retry_after,
			'host'        => (string) $host,
		);
	}

	/**
	 * Seconds of a Retry-After header (seconds or an HTTP date); 0 when none.
	 *
	 * @param mixed $value Header value.
	 * @return int
	 */
	private static function retry_after( $value ) {
		$value = is_array( $value ) ? (string) reset( $value ) : trim( (string) $value );
		if ( '' === $value ) {
			return 0;
		}
		if ( ctype_digit( $value ) ) {
			return (int) $value;
		}
		$time = strtotime( $value );
		return false === $time ? 0 : max( 0, $time - time() );
	}
}
