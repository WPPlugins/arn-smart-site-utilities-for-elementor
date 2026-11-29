<?php
/**
 * Files fetched from an address an administrator gave (E-10, 4.0.0-a): the download the
 * demo installer of the setup wizard shares (a demo image pack, an image of a demo), with
 * the address rules of the listing importers (4.0.0-b, ARNSMESU_Listings_Import_Media),
 * so a site without the listings module downloads the same way.
 *
 * Nothing here runs by itself: the class adds no hook and makes no request while it loads.
 * A request is made only by download() or image(), and a caller asks for one only after the
 * administrator did (the "Download" button of the demo images screen, the demo images step
 * of the setup wizard).
 *
 *   address   https (download() takes http too when its caller allows it), no user name or
 *             password, port 443, 80 or 8080, no SVG path, at most 2,000 characters;
 *   host      a name with a dot (not "localhost" or a name under it, not a number form of an
 *             IP such as 2130706433) or an IP; every address the name resolves to must be
 *             public: loopback, private, link-local, CGNAT, documentation, multicast and
 *             reserved IPv4 ranges and every IPv6 address outside global unicast 2000::/3
 *             (ULA, link-local, mapped and NAT64 addresses …) plus 6to4 and Teredo are
 *             refused. With the cURL transport the request is pinned to the checked address
 *             (no second DNS answer);
 *   redirects followed by hand, at most 3, each new address checked again (an https download
 *             stays https);
 *   size      Content-Length and a streamed cap (the caller's limit);
 *   time      the caller's timeout for each request.
 *
 * image() also checks what came: a JPEG, PNG, GIF or WebP image by its own bytes (never SVG
 * or markup), the extension of its address agreeing, at most 50 megapixels (checked before
 * WordPress makes any smaller size); then it adds the image to the Media Library with its
 * alternative text and the caller's meta (the demo installer's marker for Undo setup).
 *
 * Problems are WP_Error codes without a message; the caller says them in its own words:
 * image_address, image_scheme, image_port, image_svg, image_host, image_blocked, image_dns and
 * image_redirect (the address), download_http, download_timeout and download_size (the
 * transfer), image_type, image_mismatch, image_pixels and image_store (image() only).
 *
 * Not in the runtime files: the caller loads it where it is used (require_once ARNSMESU_PATH .
 * 'includes/class-arnsmesu-remote-file.php'). Vendix Pro has the same class
 * (ARNMRTVNDX_Remote_File).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Remote_File {

	/** Image types image() keeps: MIME type => file extension. */
	const TYPES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
	);

	/** Extensions an address may end with for each type. */
	const EXTENSIONS = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'jpe'  => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
	);

	/** Ports a file may come from (as wp_http_validate_url()). */
	const PORTS = array( 80, 443, 8080 );

	/** Most redirects of one download. */
	const MAX_REDIRECTS = 3;

	/** Longest address. */
	const MAX_URL = 2000;

	/** Largest image of image() in bytes (10 MB), also its default. */
	const IMAGE_MAX = 10485760;

	/** Seconds an image of image() may take, also its default. */
	const IMAGE_TIMEOUT = 15;

	/** Most pixels of an image of image(). */
	const IMAGE_PIXELS = 50000000;

	/** IPv4 ranges that are never fetched. */
	const BLOCKED_V4 = array(
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.88.99.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
	);

	/** IPv6: only global unicast is fetched … */
	const ALLOWED_V6 = '2000::/3';

	/** … without these parts of it (Teredo, ORCHID, documentation, 6to4). */
	const BLOCKED_V6 = array(
		'2001::/32',
		'2001:10::/28',
		'2001:20::/28',
		'2001:db8::/32',
		'2002::/16',
	);

	/* Images ----------------------------------------------------------------------------- */

	/**
	 * Download an image from an https address and add it to the Media Library.
	 *
	 * @param string $url  https address of a JPEG, PNG, GIF or WebP image.
	 * @param array  $args alt (alternative text), meta (meta key => scalar value written on the
	 *                     attachment, such as the demo installer's marker), parent (post the
	 *                     attachment belongs to, 0 for none), max (largest size in bytes, at
	 *                     most IMAGE_MAX), timeout (seconds, at most IMAGE_TIMEOUT).
	 * @return int|WP_Error Attachment ID; with a WP_Error nothing is added and no file is left.
	 */
	public static function image( $url, array $args = array() ) {
		$url = trim( (string) $url );
		if ( 0 !== strpos( strtolower( $url ), 'https://' ) ) {
			return new WP_Error( 'image_scheme' );
		}
		$args    = wp_parse_args(
			$args,
			array(
				'alt'     => '',
				'meta'    => array(),
				'parent'  => 0,
				'max'     => self::IMAGE_MAX,
				'timeout' => self::IMAGE_TIMEOUT,
			)
		);
		$max     = max( 1, min( self::IMAGE_MAX, (int) $args['max'] ) );
		$timeout = max( 1, min( self::IMAGE_TIMEOUT, (int) $args['timeout'] ) );

		$download = self::download( $url, $max, $timeout, implode( ', ', array_keys( self::TYPES ) ) );
		if ( is_wp_error( $download ) ) {
			return $download;
		}
		$extension = self::check_image( $download['file'], $download['url'] );
		if ( is_wp_error( $extension ) ) {
			wp_delete_file( $download['file'] );
			return $extension;
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$name = sanitize_file_name( (string) pathinfo( (string) wp_parse_url( $download['url'], PHP_URL_PATH ), PATHINFO_FILENAME ) );
		$name = ( '' !== $name ? substr( $name, 0, 80 ) : 'image-' . substr( sha1( $url ), 0, 8 ) ) . '.' . $extension;
		$id   = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $download['file'],
			),
			(int) $args['parent']
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $download['file'] );
			return new WP_Error( 'image_store' );
		}
		$id  = (int) $id;
		$alt = is_string( $args['alt'] ) ? sanitize_text_field( $args['alt'] ) : '';
		if ( '' !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		foreach ( is_array( $args['meta'] ) ? $args['meta'] : array() as $key => $value ) {
			if ( is_string( $key ) && preg_match( '/^[A-Za-z0-9_-]+$/', $key ) && is_scalar( $value ) ) {
				update_post_meta( $id, $key, $value );
			}
		}

		return $id;
	}

	/**
	 * Check a downloaded image: its real type from its own bytes (never SVG or markup), the
	 * extension of its address and the pixel limit.
	 *
	 * @param string $file Downloaded file (download() kept it within the size limit).
	 * @param string $url  Final address.
	 * @return string|WP_Error The file extension to keep, or why the file is refused.
	 */
	private static function check_image( $file, $url ) {
		$start = (string) file_get_contents( $file, false, null, 0, 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The first bytes of a local temporary file.
		if ( '' === $start ) {
			return new WP_Error( 'image_type' );
		}
		if ( preg_match( '/^(\xEF\xBB\xBF)?\s*</', $start ) || false !== stripos( $start, '<svg' ) ) {
			return new WP_Error( 'image_svg' );
		}
		// The type from the file's own header bytes: a known signature first (getimagesize() complains
		// about short or unknown files), then getimagesize() for the type and the size.
		if ( ! preg_match( '/^(\xFF\xD8\xFF|\x89PNG\r\n\x1A\n|GIF8[79]a|RIFF.{4}WEBP)/s', $start ) ) {
			return new WP_Error( 'image_type' );
		}
		$dimensions = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken image is refused below.
		$mime       = is_array( $dimensions ) && isset( $dimensions['mime'] ) ? (string) $dimensions['mime'] : '';
		if ( ! isset( self::TYPES[ $mime ] ) || (int) $dimensions[0] < 1 || (int) $dimensions[1] < 1 ) {
			return new WP_Error( 'image_type' );
		}
		$extension = strtolower( (string) pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		if ( isset( self::EXTENSIONS[ $extension ] ) && self::EXTENSIONS[ $extension ] !== $mime ) {
			return new WP_Error( 'image_mismatch' );
		}
		if ( (float) $dimensions[0] * (float) $dimensions[1] > self::IMAGE_PIXELS ) {
			return new WP_Error( 'image_pixels' );
		}

		return self::TYPES[ $mime ];
	}

	/* Downloads -------------------------------------------------------------------------- */

	/**
	 * Download a file into a temporary file under the address rules of this class: every
	 * address (the first and each redirect, at most 3) checked and resolved, the request
	 * pinned to the checked address, the body capped at $max bytes.
	 *
	 * @param string $url        Address.
	 * @param int    $max        Largest body in bytes.
	 * @param int    $timeout    Seconds each request may take.
	 * @param string $accept     Accept header.
	 * @param bool   $https_only Whether only https addresses are fetched (also after a redirect).
	 * @return array|WP_Error file (temporary; the caller deletes it) and url (the final address),
	 *                        or the problem (the codes in the class docblock).
	 */
	public static function download( $url, $max, $timeout, $accept = '*/*', $https_only = true ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$max     = max( 1, (int) $max );
		$timeout = max( 1, (int) $timeout );
		$current = (string) $url;
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$checked = self::check_address( $current, true, $https_only );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$file     = wp_tempnam( 'arnsmesu-remote' );
			$response = self::request( $checked, $file, $max, $timeout, (string) $accept );
			if ( is_wp_error( $response ) ) {
				wp_delete_file( $file );
				return new WP_Error( false !== stripos( $response->get_error_message(), 'timed out' ) ? 'download_timeout' : 'download_http' );
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
				wp_delete_file( $file );
				$location = (string) wp_remote_retrieve_header( $response, 'location' );
				if ( '' === $location || self::MAX_REDIRECTS === $hop ) {
					return new WP_Error( 'image_redirect' );
				}
				$current = WP_Http::make_absolute_url( $location, $current );
				continue;
			}
			if ( 200 !== $code ) {
				wp_delete_file( $file );
				return new WP_Error( 'download_http' );
			}
			// The stream keeps one byte more than the limit, so a larger body shows.
			$length = wp_remote_retrieve_header( $response, 'content-length' );
			$size   = is_file( $file ) ? (int) filesize( $file ) : 0;
			if ( ( is_numeric( $length ) && (int) $length > $max ) || $size > $max ) {
				wp_delete_file( $file );
				return new WP_Error( 'download_size' );
			}

			return array(
				'file' => $file,
				'url'  => $current,
			);
		}

		return new WP_Error( 'image_redirect' );
	}

	/**
	 * Check an address before a request: its form, and (with $resolve) every address its
	 * host resolves to.
	 *
	 * @param string $url        Address.
	 * @param bool   $resolve    Whether to resolve the host now.
	 * @param bool   $https_only Whether only https is allowed.
	 * @return array|WP_Error url, host, port, ips (public addresses, empty without $resolve), or
	 *                        image_address, image_scheme, image_port, image_svg, image_host,
	 *                        image_blocked or image_dns.
	 */
	public static function check_address( $url, $resolve = true, $https_only = true ) {
		$url = trim( (string) $url );
		if ( '' === $url || strlen( $url ) > self::MAX_URL || preg_match( '/[\x00-\x20\x7F]/', $url ) ) {
			return new WP_Error( 'image_address' );
		}
		$parts   = wp_parse_url( $url );
		$scheme  = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host    = is_array( $parts ) && isset( $parts['host'] ) ? strtolower( trim( (string) $parts['host'], '[]' ) ) : '';
		$schemes = $https_only ? array( 'https' ) : array( 'http', 'https' );
		if ( ! in_array( $scheme, $schemes, true ) || '' === $host ) {
			return new WP_Error( 'image_scheme' );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return new WP_Error( 'image_address' );
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		if ( ! in_array( $port, self::PORTS, true ) ) {
			return new WP_Error( 'image_port' );
		}
		$extension = strtolower( (string) pathinfo( isset( $parts['path'] ) ? (string) $parts['path'] : '', PATHINFO_EXTENSION ) );
		if ( in_array( $extension, array( 'svg', 'svgz' ), true ) ) {
			return new WP_Error( 'image_svg' );
		}
		$literal = false !== filter_var( $host, FILTER_VALIDATE_IP );
		if ( ! $literal && ! self::host_name_ok( $host ) ) {
			return new WP_Error( 'image_host' );
		}
		if ( $literal && ! self::ip_allowed( $host ) ) {
			return new WP_Error( 'image_blocked' );
		}

		$checked = array(
			'url'  => $url,
			'host' => $host,
			'port' => $port,
			'ips'  => array(),
		);
		if ( ! $resolve ) {
			return $checked;
		}
		$ips = $literal ? array( $host ) : self::resolve( $host );
		if ( ! $ips ) {
			return new WP_Error( 'image_dns' );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::ip_allowed( $ip ) ) {
				return new WP_Error( 'image_blocked' );
			}
		}
		$checked['ips'] = $ips;

		return $checked;
	}

	/**
	 * Whether a host name may be fetched: letters, digits, dashes and dots with at least one
	 * dot, not "localhost" or a name under it, not a number form of an IP (2130706433, 0x7f.1,
	 * 0177.0.0.1).
	 *
	 * @param string $host Host in lower case.
	 * @return bool
	 */
	private static function host_name_ok( $host ) {
		$host = rtrim( (string) $host, '.' );
		if ( strlen( $host ) > 253 || ! preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host ) ) {
			return false;
		}
		if ( 'localhost' === $host || '.localhost' === substr( $host, -10 ) ) {
			return false;
		}
		// The last label of a real name is never only digits or a hexadecimal number like "0x7f".
		$last = substr( $host, (int) strrpos( $host, '.' ) + 1 );

		return ! preg_match( '/^(\d+|0x[0-9a-f]+)$/', $last );
	}

	/**
	 * The addresses of a host: IPv4 from gethostbynamel(), IPv6 from dns_get_record() where PHP
	 * has it. The filter arnsmesu/remote_file/resolve may give the list instead (tests, sites
	 * with a resolver of their own); the addresses it gives are checked like any other.
	 *
	 * @param string $host Host name.
	 * @return string[]
	 */
	private static function resolve( $host ) {
		/**
		 * The addresses a host resolves to for a download of ARNSMESU_Remote_File; null
		 * resolves with DNS.
		 *
		 * @param string[]|null $ips  Addresses.
		 * @param string        $host Host name.
		 */
		$ips = apply_filters( 'arnsmesu/remote_file/resolve', null, (string) $host );
		if ( is_array( $ips ) ) {
			return array_values( array_filter( array_map( 'strval', array_filter( $ips, 'is_scalar' ) ) ) );
		}
		$ips  = array();
		$four = gethostbynamel( (string) $host );
		if ( is_array( $four ) ) {
			$ips = $four;
		}
		if ( function_exists( 'dns_get_record' ) && defined( 'DNS_AAAA' ) ) {
			$records = @dns_get_record( (string) $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed lookup is an empty answer.
			foreach ( is_array( $records ) ? $records : array() as $record ) {
				if ( ! empty( $record['ipv6'] ) ) {
					$ips[] = (string) $record['ipv6'];
				}
			}
		}

		return array_values( array_unique( $ips ) );
	}

	/**
	 * Whether an IP address is public.
	 *
	 * @param string $ip IPv4 or IPv6 address.
	 * @return bool
	 */
	private static function ip_allowed( $ip ) {
		$ip = trim( (string) $ip, '[] ' );
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			foreach ( self::BLOCKED_V4 as $range ) {
				if ( self::in_range( $ip, $range ) ) {
					return false;
				}
			}
			return true;
		}
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			if ( ! self::in_range( $ip, self::ALLOWED_V6 ) ) {
				return false;
			}
			foreach ( self::BLOCKED_V6 as $range ) {
				if ( self::in_range( $ip, $range ) ) {
					return false;
				}
			}
			return true;
		}

		return false;
	}

	/**
	 * Whether an address is inside a CIDR range of the same family.
	 *
	 * @param string $ip    Address.
	 * @param string $range "<address>/<bits>".
	 * @return bool
	 */
	private static function in_range( $ip, $range ) {
		list( $subnet, $bits ) = explode( '/', (string) $range );
		$address               = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A malformed address is in no range.
		$network               = @inet_pton( $subnet ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- See above.
		if ( false === $address || false === $network || strlen( $address ) !== strlen( $network ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $address, 0, $bytes ) !== substr( $network, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;

		return ( ord( $address[ $bytes ] ) & $mask ) === ( ord( $network[ $bytes ] ) & $mask );
	}

	/**
	 * One GET request without following redirects, streamed into a file and, with the cURL
	 * transport, pinned to the checked address.
	 *
	 * @param array  $checked check_address() of the address.
	 * @param string $file    File to stream into.
	 * @param int    $max     Largest body in bytes.
	 * @param int    $timeout Seconds.
	 * @param string $accept  Accept header.
	 * @return array|WP_Error Response.
	 */
	private static function request( array $checked, $file, $max, $timeout, $accept ) {
		$ip  = (string) $checked['ips'][0];
		$pin = static function ( $handle, $args, $url ) use ( $checked, $ip ) {
			if ( $url !== $checked['url'] || ! defined( 'CURLOPT_RESOLVE' ) ) {
				return;
			}
			$address = false !== strpos( $ip, ':' ) ? '[' . $ip . ']' : $ip;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Pins the request to the address that was checked (no DNS rebinding).
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $checked['host'] . ':' . $checked['port'] . ':' . $address ) );
			if ( defined( 'CURLOPT_PROTOCOLS' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- No protocol other than HTTP and HTTPS.
				curl_setopt( $handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS );
			}
		};
		add_action( 'http_api_curl', $pin, 10, 3 );
		$response = wp_safe_remote_get(
			$checked['url'],
			array(
				'timeout'             => (int) $timeout,
				'redirection'         => 0,
				'stream'              => true,
				'filename'            => $file,
				'limit_response_size' => (int) $max + 1,
				'headers'             => array(
					'Accept' => $accept,
				),
			)
		);
		remove_action( 'http_api_curl', $pin, 10 );

		return $response;
	}
}
