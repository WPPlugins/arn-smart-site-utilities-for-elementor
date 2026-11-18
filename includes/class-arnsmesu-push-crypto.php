<?php
/**
 * Push Notifications (VDX-F-056): the cryptography of Web Push, with PHP's
 * openssl and hash functions only (PHP 7.4 and later, no library).
 *
 * - The site's VAPID key pair (RFC 8292): one P-256 key per site. The
 *   ARNVX_PUSH_VAPID_PUBLIC and ARNVX_PUSH_VAPID_PRIVATE constants of
 *   wp-config.php win over the stored pair. The pair is stored in the
 *   VAPID_OPTION option (not autoloaded); its public key is mirrored in the
 *   autoloaded PUBLIC_OPTION, so a page reads it without a query
 *   (ARNSMESU_Push::public_key()). The private key is never shown or sent.
 *   ARN Smart Vendix uses the same two options: the edition that runs first
 *   makes the pair, the other one uses it.
 * - A new key is made from 32 random bytes in a SEC1 structure, which OpenSSL
 *   completes with its public point when it loads it. openssl_pkey_new() and
 *   openssl_pkey_export() are not used: they need an openssl.cnf that some
 *   Windows builds of PHP do not have.
 * - Message encryption (RFC 8291, the aes128gcm content coding of RFC 8188):
 *   a new sender key and salt for every message and subscriber, one record,
 *   no padding.
 * - The VAPID JWT (ES256): OpenSSL signs in DER, the JWT carries r||s.
 * - payload(): the notification JSON the service worker reads (assets/js/push-sw.js).
 *
 * Everything but keys() and ensure_keys() works without WordPress
 * (tests/push-crypto-test.php).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Crypto {

	/** The stored key pair: array( public, private, created ), base64url; not autoloaded. */
	const VAPID_OPTION = 'arnvx_push_vapid';

	/** The public key alone, autoloaded, for the pages. */
	const PUBLIC_OPTION = 'arnvx_push_vapid_public';

	/** wp-config.php constants that win over the stored pair. */
	const CONSTANT_PUBLIC  = 'ARNVX_PUSH_VAPID_PUBLIC';
	const CONSTANT_PRIVATE = 'ARNVX_PUSH_VAPID_PRIVATE';

	/** Seconds a VAPID JWT is valid (RFC 8292 allows at most 24 hours). */
	const JWT_LIFETIME = 43200;

	/** Record size written in the header; push services take at least 4096 bytes. */
	const RECORD_SIZE = 4096;

	/** Largest notification JSON, in bytes; with the header and the tag it stays inside one record. */
	const MAX_PAYLOAD = 3000;

	/** The title and the text of a notification are cut to these many characters. */
	const MAX_TITLE = 80;
	const MAX_TEXT  = 180;

	/** Order of the P-256 curve: a private scalar is below it and not zero. */
	const CURVE_ORDER = 'ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551';

	/** DER of SubjectPublicKeyInfo (id-ecPublicKey, prime256v1) before the 65-byte point. */
	const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

	/** SEC1 ECPrivateKey: before the scalar; after it with the public point; after it without. */
	const SEC1_PREFIX           = '30770201010420';
	const SEC1_PUBLIC_INFIX     = 'a00a06082a8648ce3d030107a144034200';
	const SEC1_SHORT_PREFIX     = '30310201010420';
	const SEC1_SHORT_PARAMETERS = 'a00a06082a8648ce3d030107';

	/** @var bool|null Memo of supported(). */
	private static $supported = null;

	/* Support and encoding --------------------------------------------------- */

	/**
	 * Whether this PHP can send Web Push: ECDH, HKDF and AES-128-GCM.
	 *
	 * @return bool
	 */
	public static function supported() {
		if ( null === self::$supported ) {
			self::$supported = function_exists( 'openssl_pkey_derive' )
				&& function_exists( 'openssl_pkey_get_private' )
				&& function_exists( 'hash_hkdf' )
				&& in_array( 'aes-128-gcm', openssl_get_cipher_methods(), true );
		}
		return self::$supported;
	}

	/**
	 * @param string $bytes Binary string.
	 * @return string base64url without padding.
	 */
	public static function b64u_encode( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}

	/**
	 * @param string $text base64url text (padding not needed).
	 * @return string|false The bytes, or false for an empty or invalid text.
	 */
	public static function b64u_decode( $text ) {
		if ( ! is_string( $text ) || '' === $text || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/', $text ) ) {
			return false;
		}
		$padding = strlen( $text ) % 4;
		if ( 1 === $padding ) {
			return false;
		}
		if ( $padding ) {
			$text .= str_repeat( '=', 4 - $padding );
		}
		return base64_decode( strtr( $text, '-_', '+/' ), true );
	}

	/* Keys ------------------------------------------------------------------- */

	/**
	 * A new P-256 key from 32 random bytes (see the file comment).
	 *
	 * @return resource|OpenSSLAsymmetricKey|false
	 */
	public static function new_key() {
		$order = hex2bin( self::CURVE_ORDER );
		do {
			$scalar = random_bytes( 32 );
		} while ( strcmp( $scalar, $order ) >= 0 || str_repeat( "\0", 32 ) === $scalar );
		return self::private_key_from_raw( $scalar );
	}

	/**
	 * An OpenSSL private key from its raw scalar, with or without its public point.
	 *
	 * @param string $scalar 32 bytes.
	 * @param string $point  The 65-byte public point, or '' to let OpenSSL compute it.
	 * @return resource|OpenSSLAsymmetricKey|false
	 */
	public static function private_key_from_raw( $scalar, $point = '' ) {
		if ( ! is_string( $scalar ) || 32 !== strlen( $scalar ) ) {
			return false;
		}
		if ( '' !== $point ) {
			if ( ! is_string( $point ) || 65 !== strlen( $point ) ) {
				return false;
			}
			$der = hex2bin( self::SEC1_PREFIX ) . $scalar . hex2bin( self::SEC1_PUBLIC_INFIX ) . $point;
		} else {
			$der = hex2bin( self::SEC1_SHORT_PREFIX ) . $scalar . hex2bin( self::SEC1_SHORT_PARAMETERS );
		}
		return openssl_pkey_get_private( self::pem( $der, 'EC PRIVATE KEY' ) );
	}

	/**
	 * An OpenSSL public key from a raw uncompressed P-256 point. OpenSSL refuses
	 * a point that is not on the curve.
	 *
	 * @param string $point 65 bytes, 0x04 || x || y.
	 * @return resource|OpenSSLAsymmetricKey|false
	 */
	public static function public_key_from_raw( $point ) {
		if ( ! is_string( $point ) || 65 !== strlen( $point ) || "\x04" !== $point[0] ) {
			return false;
		}
		return openssl_pkey_get_public( self::pem( hex2bin( self::SPKI_PREFIX ) . $point, 'PUBLIC KEY' ) );
	}

	/**
	 * Whether a subscriber's p256dh key is a usable P-256 point.
	 *
	 * @param string $point Raw bytes.
	 * @return bool
	 */
	public static function valid_public_point( $point ) {
		$key = self::public_key_from_raw( $point );
		if ( false === $key ) {
			self::clear_errors();
			return false;
		}
		$details = openssl_pkey_get_details( $key );
		return is_array( $details ) && isset( $details['ec']['curve_name'] ) && 'prime256v1' === $details['ec']['curve_name'];
	}

	/**
	 * The raw public point of a key.
	 *
	 * @param resource|OpenSSLAsymmetricKey $key Key.
	 * @return string 65 bytes.
	 */
	public static function raw_public( $key ) {
		$details = openssl_pkey_get_details( $key );
		return "\x04" . str_pad( $details['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $details['ec']['y'], 32, "\0", STR_PAD_LEFT );
	}

	/**
	 * The raw private scalar of a key.
	 *
	 * @param resource|OpenSSLAsymmetricKey $key Private key.
	 * @return string 32 bytes.
	 */
	public static function raw_private( $key ) {
		$details = openssl_pkey_get_details( $key );
		return str_pad( $details['ec']['d'], 32, "\0", STR_PAD_LEFT );
	}

	/**
	 * A new VAPID key pair.
	 *
	 * @return array{public:string,private:string}|false base64url keys.
	 */
	public static function generate_keys() {
		$key = self::new_key();
		if ( false === $key ) {
			self::clear_errors();
			return false;
		}
		return array(
			'public'  => self::b64u_encode( self::raw_public( $key ) ),
			'private' => self::b64u_encode( self::raw_private( $key ) ),
		);
	}

	/**
	 * The site's key pair: the wp-config.php constants, else the stored pair
	 * (one query: the option is not autoloaded). Only the sending job and the
	 * admin screens read it.
	 *
	 * @return array{public:string,private:string}|null
	 */
	public static function keys() {
		if ( defined( self::CONSTANT_PUBLIC ) && defined( self::CONSTANT_PRIVATE ) ) {
			return array(
				'public'  => (string) constant( self::CONSTANT_PUBLIC ),
				'private' => (string) constant( self::CONSTANT_PRIVATE ),
			);
		}
		$stored = get_option( self::VAPID_OPTION, null );
		if ( ! is_array( $stored ) || empty( $stored['public'] ) || empty( $stored['private'] ) ) {
			return null;
		}
		return array(
			'public'  => (string) $stored['public'],
			'private' => (string) $stored['private'],
		);
	}

	/**
	 * Makes the site's key pair once (admin path): nothing while the constants
	 * are set or a pair is stored, which may be the other edition's. The pair is
	 * stored with one INSERT IGNORE: when another request stored one first, that
	 * pair is kept and read back from the database (add_option() would overwrite
	 * it once WordPress's "no such option" cache answered). The public mirror is
	 * written again when it differs from the pair.
	 *
	 * @return bool Whether the site has a key pair afterwards.
	 */
	public static function ensure_keys() {
		global $wpdb;
		if ( defined( self::CONSTANT_PUBLIC ) && defined( self::CONSTANT_PRIVATE ) ) {
			return true;
		}
		$keys = self::keys();
		if ( null === $keys ) {
			$pair = self::generate_keys();
			if ( false === $pair ) {
				return false;
			}
			$pair['created'] = time();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One atomic insert; the options cache is cleared below.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO `$wpdb->options` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'no' )", self::VAPID_OPTION, maybe_serialize( $pair ) ) );
			wp_cache_delete( self::VAPID_OPTION, 'options' );
			$missing = wp_cache_get( 'notoptions', 'options' );
			if ( is_array( $missing ) && isset( $missing[ self::VAPID_OPTION ] ) ) {
				unset( $missing[ self::VAPID_OPTION ] );
				wp_cache_set( 'notoptions', $missing, 'options' );
			}
			$keys = self::keys();
			if ( null === $keys ) {
				return false;
			}
		}
		if ( get_option( self::PUBLIC_OPTION ) !== $keys['public'] ) {
			update_option( self::PUBLIC_OPTION, $keys['public'], true );
		}
		return true;
	}

	/* Encryption (RFC 8291) --------------------------------------------------- */

	/**
	 * Encrypts a message for one subscriber.
	 *
	 * @param string                             $plaintext   The notification JSON.
	 * @param string                             $ua_public   The subscriber's p256dh point (65 bytes).
	 * @param string                             $auth_secret The subscriber's auth secret (16 bytes).
	 * @param resource|OpenSSLAsymmetricKey|null $sender_key  The sender's key; a new one when null (always, but for the test vector).
	 * @param string|null                        $salt        16 bytes; new when null.
	 * @return string|false The request body, or false.
	 */
	public static function encrypt( $plaintext, $ua_public, $auth_secret, $sender_key = null, $salt = null ) {
		// One record: header (86) + text + delimiter (1) + tag (16) inside RECORD_SIZE.
		if ( ! is_string( $auth_secret ) || 16 !== strlen( $auth_secret ) || strlen( $plaintext ) > self::RECORD_SIZE - 103 ) {
			return false;
		}
		$ua_key = self::public_key_from_raw( $ua_public );
		if ( false === $ua_key ) {
			self::clear_errors();
			return false;
		}
		$sender_key = null === $sender_key ? self::new_key() : $sender_key;
		$salt       = null === $salt ? random_bytes( 16 ) : $salt;
		if ( false === $sender_key ) {
			self::clear_errors();
			return false;
		}
		$as_public = self::raw_public( $sender_key );
		// The P-256 shared secret is 32 bytes; PHP 8.5 deprecates the length argument.
		$ecdh = openssl_pkey_derive( $ua_key, $sender_key );
		if ( false === $ecdh || 32 !== strlen( $ecdh ) ) {
			self::clear_errors();
			return false;
		}
		$ikm   = hash_hkdf( 'sha256', $ecdh, 32, "WebPush: info\0" . $ua_public . $as_public, $auth_secret );
		$cek   = hash_hkdf( 'sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt );
		$nonce = hash_hkdf( 'sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt );
		$tag   = '';
		// 0x02: the delimiter of the last (here the only) record.
		$cipher = openssl_encrypt( $plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16 );
		if ( false === $cipher ) {
			self::clear_errors();
			return false;
		}
		return $salt . pack( 'N', self::RECORD_SIZE ) . chr( strlen( $as_public ) ) . $as_public . $cipher . $tag;
	}

	/* VAPID (RFC 8292) -------------------------------------------------------- */

	/**
	 * The audience of a push service: the origin of the endpoint.
	 *
	 * @param string $endpoint Endpoint address.
	 * @return string
	 */
	public static function audience( $endpoint ) {
		$parts = parse_url( $endpoint ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Works without WordPress (tests).
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$origin = strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] );
		if ( isset( $parts['port'] ) && ! ( 'https' === strtolower( $parts['scheme'] ) && 443 === (int) $parts['port'] ) && ! ( 'http' === strtolower( $parts['scheme'] ) && 80 === (int) $parts['port'] ) ) {
			$origin .= ':' . (int) $parts['port'];
		}
		return $origin;
	}

	/**
	 * A VAPID JWT for one push service.
	 *
	 * @param string $audience Origin of the push service.
	 * @param string $subject  https address or mailto: of the site.
	 * @param int    $expires  Unix time.
	 * @param array  $keys     The site's key pair (base64url).
	 * @return string|false
	 */
	public static function vapid_jwt( $audience, $subject, $expires, array $keys ) {
		$scalar = isset( $keys['private'] ) ? self::b64u_decode( $keys['private'] ) : false;
		$point  = isset( $keys['public'] ) ? self::b64u_decode( $keys['public'] ) : false;
		if ( false === $scalar || false === $point ) {
			return false;
		}
		$key = self::private_key_from_raw( $scalar, $point );
		if ( false === $key ) {
			self::clear_errors();
			return false;
		}
		$header = self::b64u_encode( '{"typ":"JWT","alg":"ES256"}' );
		$claims = self::b64u_encode(
			(string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Works without WordPress (tests).
				array(
					'aud' => (string) $audience,
					'exp' => (int) $expires,
					'sub' => (string) $subject,
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$der = '';
		if ( ! openssl_sign( $header . '.' . $claims, $der, $key, OPENSSL_ALGO_SHA256 ) ) {
			self::clear_errors();
			return false;
		}
		$signature = self::der_to_jose( $der );
		return false === $signature ? false : $header . '.' . $claims . '.' . self::b64u_encode( $signature );
	}

	/**
	 * The Authorization header of a push request: "vapid t=<JWT>, k=<public key>".
	 *
	 * @param string $endpoint Endpoint address.
	 * @param string $subject  https address or mailto: of the site.
	 * @param int    $expires  Unix time.
	 * @param array  $keys     The site's key pair.
	 * @return string|false
	 */
	public static function vapid_header( $endpoint, $subject, $expires, array $keys ) {
		$jwt = self::vapid_jwt( self::audience( $endpoint ), $subject, $expires, $keys );
		return false === $jwt ? false : 'vapid t=' . $jwt . ', k=' . $keys['public'];
	}

	/**
	 * A DER ECDSA signature (SEQUENCE of two INTEGERs) as the 64 bytes r||s of JWS ES256.
	 *
	 * @param string $der DER signature.
	 * @return string|false
	 */
	public static function der_to_jose( $der ) {
		$length = strlen( $der );
		if ( $length < 8 || "\x30" !== $der[0] ) {
			return false;
		}
		$offset = 2;
		if ( ord( $der[1] ) & 0x80 ) {
			$offset += ord( $der[1] ) & 0x7f;
		}
		$out = '';
		for ( $i = 0; $i < 2; $i++ ) {
			if ( $offset + 2 > $length || "\x02" !== $der[ $offset ] ) {
				return false;
			}
			$size = ord( $der[ $offset + 1 ] );
			if ( $offset + 2 + $size > $length ) {
				return false;
			}
			$integer = ltrim( substr( $der, $offset + 2, $size ), "\0" );
			if ( strlen( $integer ) > 32 ) {
				return false;
			}
			$out    .= str_pad( $integer, 32, "\0", STR_PAD_LEFT );
			$offset += 2 + $size;
		}
		return $out;
	}

	/* The notification -------------------------------------------------------- */

	/**
	 * The notification JSON the service worker reads (assets/js/push-sw.js):
	 * m (message ID), k (click signature), title, body, url, icon, image, tag,
	 * dir, lang, requireInteraction. Empty values are left out; the title and
	 * the text are cut. Above MAX_PAYLOAD bytes the image goes, then the icon.
	 *
	 * @param array $fields Values by key.
	 * @return string|false JSON, or false when the link alone does not fit.
	 */
	public static function payload( array $fields ) {
		$data = array(
			'm'     => isset( $fields['m'] ) ? (int) $fields['m'] : 0,
			'k'     => isset( $fields['k'] ) ? (string) $fields['k'] : '',
			'title' => self::cut( isset( $fields['title'] ) ? (string) $fields['title'] : '', self::MAX_TITLE ),
			'body'  => self::cut( isset( $fields['body'] ) ? (string) $fields['body'] : '', self::MAX_TEXT ),
			'url'   => isset( $fields['url'] ) ? (string) $fields['url'] : '',
		);
		foreach ( array( 'icon', 'image', 'tag', 'dir', 'lang' ) as $key ) {
			if ( isset( $fields[ $key ] ) && '' !== (string) $fields[ $key ] ) {
				$data[ $key ] = (string) $fields[ $key ];
			}
		}
		if ( ! empty( $fields['requireInteraction'] ) ) {
			$data['requireInteraction'] = true;
		}
		foreach ( array( '', 'image', 'icon' ) as $drop ) {
			if ( '' !== $drop ) {
				unset( $data[ $drop ] );
			}
			$json = json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Works without WordPress (tests).
			if ( is_string( $json ) && strlen( $json ) <= self::MAX_PAYLOAD ) {
				return $json;
			}
		}
		return false;
	}

	/**
	 * Cuts a plain text to a number of characters, with an ellipsis.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Characters.
	 * @return string
	 */
	private static function cut( $text, $limit ) {
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) ?? $text );
		if ( preg_match_all( '/./us', $text ) <= $limit ) {
			return $text;
		}
		preg_match( '/^.{0,' . ( $limit - 1 ) . '}/us', $text, $match );
		return rtrim( $match[0] ) . '…';
	}

	/* Helpers ----------------------------------------------------------------- */

	/**
	 * @param string $der   DER bytes.
	 * @param string $label PEM label.
	 * @return string
	 */
	private static function pem( $der, $label ) {
		return "-----BEGIN {$label}-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END {$label}-----\n";
	}

	/**
	 * Empties OpenSSL's error queue after a refused key, so a later
	 * openssl_error_string() of other code does not report it.
	 *
	 * @return void
	 */
	private static function clear_errors() {
		while ( openssl_error_string() ) {
			// Nothing to do: reading removes the error.
		}
	}
}
