<?php
/**
 * Listings CSV import (VDX-F-074): the images of imported listings.
 *
 * A cell names an image by an attachment ID of this site, by an address of this site (both
 * are used as they are: never copied, never changed) or by a remote address. A remote
 * image is fetched only by an import that an administrator started, one image at a time
 * inside the time of a step:
 *
 *   address   http or https, no user name or password, port 80, 443 or 8080, no SVG path;
 *   host      a name with a dot (not "localhost", not a number form of an IP such as
 *             2130706433 or 0x7f.1) or an IP address. Every address the name resolves to
 *             must be public: loopback, private, link-local, shared (CGNAT), documentation,
 *             multicast and reserved IPv4 ranges and every IPv6 address outside global
 *             unicast 2000::/3 (unique local, link-local, IPv4-mapped …) plus 6to4 and
 *             Teredo are refused. With the cURL transport the request goes to the checked
 *             address only (no second DNS answer);
 *   redirects followed one by one, at most 3, each new address checked again;
 *   size      a streamed cap (10 MB by default) and the total of the import (2 GB);
 *   content   read from the bytes: JPEG, PNG, GIF or WebP only, never SVG; the extension of
 *             the address must agree; the pixel count (50 megapixels) is checked before
 *             WordPress makes any smaller size; 15 seconds per image.
 *
 * The limits can be changed for an import on its mapping screen; the address and content
 * rules cannot. An attachment keeps the SHA-1 of its source address (SRC_META), so an
 * address is fetched once and a later import reuses the attachment.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Import_Media {

	/** Attachment meta: SHA-1 of the address the image came from. */
	const SRC_META = '_arnsmesu_lst_import_src';

	/** Image types an import keeps: MIME type => file extension. */
	const TYPES = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
	);

	/** Image extensions of an address and their MIME type. */
	const EXTENSIONS = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'jpe'  => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
	);

	/** Ports a remote image may come from (as wp_http_validate_url()). */
	const PORTS = array( 80, 443, 8080 );

	/** Most redirects of one image. */
	const MAX_REDIRECTS = 3;

	/** Longest address. */
	const MAX_URL = 2000;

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

	/** … without these parts of it (Teredo, benchmarking and ORCHID, documentation, 6to4). */
	const BLOCKED_V6 = array(
		'2001::/32',
		'2001:2::/48',
		'2001:10::/28',
		'2001:20::/28',
		'2001:db8::/32',
		'2002::/16',
	);

	/* Limits ------------------------------------------------------------------------- */

	/**
	 * The default limits (user decision 2026-11-23: 10 MB, 50 megapixels, 20 images per
	 * listing, 2 GB per import, 15 seconds per image).
	 *
	 * @return array image_mb, megapixels, per_listing, run_gb, timeout.
	 */
	public static function default_limits() {
		return array(
			'image_mb'    => 10,
			'megapixels'  => 50,
			'per_listing' => 20,
			'run_gb'      => 2,
			'timeout'     => 15,
		);
	}

	/**
	 * Limits cleaned and kept inside sane bounds; a missing one takes its default.
	 *
	 * @param array $raw Submitted or stored limits.
	 * @return array See default_limits().
	 */
	public static function sanitize_limits( array $raw ) {
		$limits = self::default_limits();
		$bounds = array(
			'image_mb'    => array( 1, 50 ),
			'megapixels'  => array( 1, 200 ),
			'per_listing' => array( 1, 100 ),
			'run_gb'      => array( 0.1, 20 ),
			'timeout'     => array( 5, 15 ),
		);
		foreach ( $bounds as $key => $range ) {
			if ( isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
				$value          = 'run_gb' === $key ? round( (float) $raw[ $key ], 1 ) : (int) $raw[ $key ];
				$limits[ $key ] = max( $range[0], min( $range[1], $value ) );
			}
		}

		return $limits;
	}

	/* Sources --------------------------------------------------------------------------- */

	/**
	 * What an image cell is, without fetching anything.
	 *
	 * @param string $source Attachment ID or address.
	 * @return array kind ('id', 'local', 'remote' or 'bad'), id (attachment to use; 0 when
	 *               none yet), url, host, code (problem code; '' when fine).
	 */
	public static function classify( $source ) {
		$source = trim( (string) $source );
		$result = array(
			'kind' => 'bad',
			'id'   => 0,
			'url'  => '',
			'host' => '',
			'code' => 'image_source',
		);
		if ( preg_match( '/^\d+$/', $source ) ) {
			$result['kind'] = 'id';
			$result['id']   = self::image_attachment( (int) $source );
			$result['code'] = $result['id'] > 0 ? '' : 'image_missing';
			return $result;
		}
		$host = strtolower( trim( (string) wp_parse_url( $source, PHP_URL_HOST ), '[]' ) );
		if ( '' === $host ) {
			return $result;
		}
		$result['url']  = $source;
		$result['host'] = $host;
		if ( self::is_site_host( $host ) ) {
			// This site's own files are linked, never fetched.
			$result['kind'] = 'local';
			$result['id']   = self::local_attachment( $source );
			$result['code'] = $result['id'] > 0 ? '' : 'image_missing';
			return $result;
		}
		$checked = self::check_address( $source, false );
		if ( is_wp_error( $checked ) ) {
			$result['code'] = $checked->get_error_code();
			return $result;
		}
		$result['kind'] = 'remote';
		$result['id']   = self::imported_attachment( $source );
		$result['code'] = '';

		return $result;
	}

	/**
	 * Whether a host is this site's (its home, its WordPress or its uploads address).
	 *
	 * @param string $host Host in lower case.
	 * @return bool
	 */
	private static function is_site_host( $host ) {
		$uploads = wp_get_upload_dir();
		$hosts   = array(
			strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
			strtolower( (string) wp_parse_url( site_url(), PHP_URL_HOST ) ),
			strtolower( (string) wp_parse_url( (string) $uploads['baseurl'], PHP_URL_HOST ) ),
		);

		return in_array( (string) $host, $hosts, true );
	}

	/**
	 * An attachment of this site that is an image of an allowed type.
	 *
	 * @param int $id Attachment ID.
	 * @return int The ID; 0 when it is not such an image.
	 */
	public static function image_attachment( $id ) {
		$id = (int) $id;

		return $id > 0 && 'attachment' === get_post_type( $id ) && isset( self::TYPES[ (string) get_post_mime_type( $id ) ] ) ? $id : 0;
	}

	/**
	 * The image attachment of an address of this site's uploads: the file itself, or a
	 * smaller size or the "-scaled" copy WordPress made of it.
	 *
	 * @param string $url Address.
	 * @return int 0 when none.
	 */
	public static function local_attachment( $url ) {
		$url = (string) strtok( (string) $url, '?#' );
		$id  = self::image_attachment( (int) attachment_url_to_postid( $url ) );
		if ( $id > 0 ) {
			return $id;
		}
		$original = (string) preg_replace( '/-(\d+x\d+|scaled)(\.[A-Za-z0-9]+)$/', '$2', $url );
		if ( $original !== $url ) {
			$id = self::image_attachment( (int) attachment_url_to_postid( $original ) );
		}
		if ( 0 === $id ) {
			$scaled = (string) preg_replace( '/(\.[A-Za-z0-9]+)$/', '-scaled$1', $original );
			$id     = self::image_attachment( (int) attachment_url_to_postid( $scaled ) );
		}

		return $id;
	}

	/**
	 * The attachment an earlier import made from the same address.
	 *
	 * @param string $url Address as the cell gave it.
	 * @return int 0 when none.
	 */
	public static function imported_attachment( $url ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One indexed lookup per remote image of an import.
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = 'attachment' ORDER BY m.post_id ASC LIMIT 1", self::SRC_META, sha1( (string) $url ) ) );

		return self::image_attachment( $id );
	}

	/* Address checks --------------------------------------------------------------------- */

	/**
	 * Checks a remote address before a request: its form, and (with $resolve) every address
	 * its host resolves to.
	 *
	 * @param string $url     Address.
	 * @param bool   $resolve Whether to resolve the host now.
	 * @return array|WP_Error url, host, port, ips (public addresses; empty without $resolve),
	 *                        or the problem code (image_address, image_scheme, image_port,
	 *                        image_svg, image_host, image_blocked, image_dns).
	 */
	public static function check_address( $url, $resolve = true ) {
		$url = trim( (string) $url );
		if ( '' === $url || strlen( $url ) > self::MAX_URL || preg_match( '/[\x00-\x20\x7F]/', $url ) ) {
			return new WP_Error( 'image_address' );
		}
		$parts  = wp_parse_url( $url );
		$scheme = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = is_array( $parts ) && isset( $parts['host'] ) ? strtolower( trim( (string) $parts['host'], '[]' ) ) : '';
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) {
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
	 * Whether a host name may be fetched: letters, digits, dashes and dots with at least
	 * one dot, not "localhost" or a name under it, not a number form of an IP address.
	 *
	 * @param string $host Host in lower case.
	 * @return bool
	 */
	public static function host_name_ok( $host ) {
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
	 * The addresses of a host: IPv4 from gethostbynamel(), IPv6 from dns_get_record() where
	 * PHP has it. The filter arnsmesu/listings/import/resolve may give the list instead (tests,
	 * sites with a resolver of their own); the addresses it gives are checked like any other.
	 *
	 * @param string $host Host name.
	 * @return string[]
	 */
	public static function resolve( $host ) {
		/**
		 * The addresses a host resolves to for an image of a listings import; null resolves
		 * with DNS.
		 *
		 * @param string[]|null $ips  Addresses.
		 * @param string        $host Host name.
		 */
		$ips = apply_filters( 'arnsmesu/listings/import/resolve', null, (string) $host );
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
	public static function ip_allowed( $ip ) {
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
	public static function in_range( $ip, $range ) {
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

	/* Fetching ----------------------------------------------------------------------------- */

	/**
	 * Fetches a remote image and makes it an attachment of a listing.
	 *
	 * @param string $url       Address as the cell gave it.
	 * @param int    $post_id   Listing the attachment belongs to.
	 * @param int    $owner     Author of the attachment (the listing's owner).
	 * @param array  $limits    sanitize_limits() of the import.
	 * @param int    $run_bytes Bytes the import fetched so far.
	 * @param int    $timeout   Seconds this request may take (at most the limit).
	 * @return array|WP_Error id, bytes; or a problem code (image_*; image_retry when the time
	 *                        left in the step was too short for the image).
	 */
	public static function fetch( $url, $post_id, $owner, array $limits, $run_bytes, $timeout ) {
		$limits  = self::sanitize_limits( $limits );
		$max     = (int) $limits['image_mb'] * MB_IN_BYTES;
		$run_max = (int) round( (float) $limits['run_gb'] * GB_IN_BYTES );
		$timeout = max( 1, min( (int) $limits['timeout'], (int) $timeout ) );
		if ( (int) $run_bytes >= $run_max ) {
			return new WP_Error( 'image_total' );
		}

		$download = self::download( $url, $max, $timeout );
		if ( is_wp_error( $download ) ) {
			if ( 'image_timeout' === $download->get_error_code() ) {
				return new WP_Error( $timeout < (int) $limits['timeout'] ? 'image_retry' : 'image_http' );
			}
			return $download;
		}
		$file      = $download['file'];
		$extension = self::check_file( $file, $download['url'], $max, (int) $limits['megapixels'] );
		if ( is_wp_error( $extension ) ) {
			wp_delete_file( $file );
			return $extension;
		}
		$bytes = (int) filesize( $file );
		if ( (int) $run_bytes + $bytes > $run_max ) {
			wp_delete_file( $file );
			return new WP_Error( 'image_total' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$name = sanitize_file_name( (string) pathinfo( (string) wp_parse_url( $download['url'], PHP_URL_PATH ), PATHINFO_FILENAME ) );
		$name = ( '' !== $name ? substr( $name, 0, 80 ) : 'listing-image-' . substr( sha1( (string) $url ), 0, 8 ) ) . '.' . $extension;
		$id   = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $file,
			),
			(int) $post_id,
			null,
			array(
				'post_author' => (int) $owner,
			)
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $file );
			return new WP_Error( 'image_store' );
		}
		update_post_meta( (int) $id, self::SRC_META, sha1( (string) $url ) );

		return array(
			'id'    => (int) $id,
			'bytes' => $bytes,
		);
	}

	/**
	 * Downloads a remote file into a temporary file under the address rules of this class:
	 * every address (the first and each redirect) checked and resolved, the request sent to
	 * the checked address, the body capped at $max bytes (one byte more is kept, so a larger
	 * body is seen).
	 *
	 * @param string $url     Address.
	 * @param int    $max     Largest body in bytes.
	 * @param int    $timeout Seconds.
	 * @return array|WP_Error file (temporary; the caller deletes it), url (final address); or a
	 *                        problem code (address codes, image_redirect, image_http, image_timeout).
	 */
	public static function download( $url, $max, $timeout ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$current = (string) $url;
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$checked = self::check_address( $current );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$file     = wp_tempnam( 'arnsmesu-import' );
			$response = self::request( $checked, $file, $max, $timeout );
			if ( is_wp_error( $response ) ) {
				wp_delete_file( $file );
				return new WP_Error( false !== stripos( $response->get_error_message(), 'timed out' ) ? 'image_timeout' : 'image_http' );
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
				return new WP_Error( 'image_http' );
			}
			$length = wp_remote_retrieve_header( $response, 'content-length' );
			if ( is_numeric( $length ) && (int) $length > $max ) {
				wp_delete_file( $file );
				return new WP_Error( 'image_size' );
			}

			return array(
				'file' => $file,
				'url'  => $current,
			);
		}

		return new WP_Error( 'image_redirect' );
	}

	/**
	 * One GET request without following redirects, streamed into a file and, with the cURL
	 * transport, sent to the checked address only.
	 *
	 * @param array  $checked check_address() of the address.
	 * @param string $file    File to stream into.
	 * @param int    $max     Largest body in bytes.
	 * @param int    $timeout Seconds.
	 * @return array|WP_Error Response.
	 */
	private static function request( array $checked, $file, $max, $timeout ) {
		$ip  = (string) $checked['ips'][0];
		$pin = static function ( $handle, $args, $url ) use ( $checked, $ip ) {
			if ( $url !== $checked['url'] || ! defined( 'CURLOPT_RESOLVE' ) ) {
				return;
			}
			$address = false !== strpos( $ip, ':' ) ? '[' . $ip . ']' : $ip;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Sends the request to the address that was checked (no DNS rebinding).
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
					'Accept' => 'image/jpeg, image/png, image/gif, image/webp',
				),
			)
		);
		remove_action( 'http_api_curl', $pin, 10 );

		return $response;
	}

	/**
	 * Checks a fetched file: size, real type (never SVG), the extension of its address,
	 * readable dimensions and the pixel limit.
	 *
	 * @param string $file       Downloaded file.
	 * @param string $url        Final address.
	 * @param int    $max        Largest size in bytes.
	 * @param int    $megapixels Largest pixel count in millions.
	 * @return string|WP_Error The file extension to keep, or why the file is refused.
	 */
	private static function check_file( $file, $url, $max, $megapixels ) {
		$size = is_file( $file ) ? (int) filesize( $file ) : 0;
		if ( $size > (int) $max ) {
			return new WP_Error( 'image_size' );
		}
		if ( $size < 1 ) {
			return new WP_Error( 'image_type' );
		}
		$start = (string) file_get_contents( $file, false, null, 0, 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The first bytes of a local temporary file.
		if ( preg_match( '/^(\xEF\xBB\xBF)?\s*</', $start ) || false !== stripos( $start, '<svg' ) ) {
			return new WP_Error( 'image_svg' );
		}
		$mime = (string) wp_get_image_mime( $file );
		if ( ! isset( self::TYPES[ $mime ] ) ) {
			return new WP_Error( 'image_type' );
		}
		$extension = strtolower( (string) pathinfo( (string) wp_parse_url( (string) $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		if ( isset( self::EXTENSIONS[ $extension ] ) && self::EXTENSIONS[ $extension ] !== $mime ) {
			return new WP_Error( 'image_mismatch' );
		}
		$dimensions = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken image is refused below.
		if ( ! is_array( $dimensions ) || (int) $dimensions[0] < 1 || (int) $dimensions[1] < 1 ) {
			return new WP_Error( 'image_type' );
		}
		if ( (float) $dimensions[0] * (float) $dimensions[1] > (float) $megapixels * 1000000 ) {
			return new WP_Error( 'image_pixels' );
		}

		return self::TYPES[ $mime ];
	}
}
