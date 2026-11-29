<?php
/**
 * Gate (4.0.0-e, bilet-e/ONERI.md K6): what a QR ticket or member card holds, and its
 * code for typing in.
 *
 * - The QR text is "<prefix>.<uid>.<ver>.<mac>": the prefix VXT1 (ticket) or VXM1
 *   (member card), the holder's random id (16 random bytes, base64url, 22 characters),
 *   the version of the QR (a reissue raises it) and the first 16 bytes of
 *   HMAC-SHA256( key, "<prefix>|<uid>|<ver>" ) in base64url. About 50 characters
 *   (QR version 4 or 5, read well on a poor print). No name, e-mail, event or order
 *   number is in it: the server finds the ticket by its uid.
 * - The code for typing in is 10 characters from the same key ("<prefix>|C|<uid>|<ver>"),
 *   without the letters people mix up (0 and O, 1, I and L). It is never stored: only
 *   its SHA-256 hash (code_hash) is searched.
 * - qr_hash() is the SHA-256 of the QR text: the offline list of the gate carries only
 *   its first 16 bytes (wave e2).
 *
 * The key is ARNSMESU_Gate_Key's. ARN Smart Vendix makes and reads the same texts
 * (ARNMRTVNDX_Gate_Token), so a ticket of one edition passes the other one's gate. This
 * edition does not reissue tickets: its tickets keep QR version 1.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Token {

	/** Prefix of a ticket's QR text. */
	const TICKET = 'VXT1';

	/** Prefix of a member card's QR text (memberships, wave e6). */
	const MEMBER = 'VXM1';

	/** Characters of the typed code: digits and capitals without 0, 1, I, L and O. */
	const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

	/** Length of the typed code. */
	const CODE_LENGTH = 10;

	/** Highest QR version (the column is a smallint). */
	const MAX_VER = 65535;

	/**
	 * A new random id of a holder.
	 *
	 * @return string 22 base64url characters.
	 */
	public static function new_uid() {
		return self::base64url( random_bytes( 16 ) );
	}

	/**
	 * The QR text of a holder.
	 *
	 * @param string $prefix TICKET or MEMBER.
	 * @param string $uid    Holder id (new_uid()).
	 * @param int    $ver    Version of the QR (1 for a new ticket).
	 * @return string '' without a key or with a malformed id or version.
	 */
	public static function make( $prefix, $uid, $ver ) {
		$ver = (int) $ver;
		if ( ! self::known( $prefix ) || ! self::is_uid( $uid ) || $ver < 1 || $ver > self::MAX_VER ) {
			return '';
		}
		$mac = self::mac( $prefix, $uid, $ver );
		return '' === $mac ? '' : $prefix . '.' . $uid . '.' . $ver . '.' . $mac;
	}

	/**
	 * Reads a scanned QR text.
	 *
	 * @param string $text   Scanned text.
	 * @param string $prefix The prefix this gate takes (TICKET or MEMBER).
	 * @return array|WP_Error array( 'uid' => string, 'ver' => int ); arnvx_gate_format for
	 *                        another shape or prefix, arnvx_gate_signature for a text this
	 *                        site did not sign, arnvx_gate_key without a key.
	 */
	public static function parse( $text, $prefix ) {
		$text = trim( (string) $text );
		if ( ! self::known( $prefix ) || 1 !== preg_match( '/^(VXT1|VXM1)\.([A-Za-z0-9_-]{22})\.([1-9][0-9]{0,4})\.([A-Za-z0-9_-]{22})$/D', $text, $parts ) || $prefix !== $parts[1] ) {
			return new WP_Error( 'arnvx_gate_format', __( 'This is not a ticket of this site.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$ver = (int) $parts[3];
		if ( $ver > self::MAX_VER ) {
			return new WP_Error( 'arnvx_gate_format', __( 'This is not a ticket of this site.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$mac = self::mac( $prefix, $parts[2], $ver );
		if ( '' === $mac ) {
			return new WP_Error( 'arnvx_gate_key', __( 'The ticket key of this site is missing.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! hash_equals( $mac, $parts[4] ) ) {
			return new WP_Error( 'arnvx_gate_signature', __( 'This is not a ticket of this site.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'uid' => $parts[2],
			'ver' => $ver,
		);
	}

	/**
	 * The hash of a QR text that is stored and sent offline (qr_hash).
	 *
	 * @param string $text QR text.
	 * @return string 64 hex characters.
	 */
	public static function qr_hash( $text ) {
		return hash( 'sha256', (string) $text );
	}

	/**
	 * The typed code of a holder.
	 *
	 * @param string $prefix TICKET or MEMBER.
	 * @param string $uid    Holder id.
	 * @param int    $ver    Version of the QR.
	 * @return string CODE_LENGTH characters of ALPHABET, '' without a key.
	 */
	public static function code( $prefix, $uid, $ver ) {
		$key = ARNSMESU_Gate_Key::get();
		if ( '' === $key || ! self::known( $prefix ) || ! self::is_uid( $uid ) ) {
			return '';
		}
		$bytes = hash_hmac( 'sha256', $prefix . '|C|' . $uid . '|' . (int) $ver, $key, true );
		$base  = strlen( self::ALPHABET );
		$code  = '';
		for ( $i = 0; $i < self::CODE_LENGTH; $i++ ) {
			$code .= self::ALPHABET[ ord( $bytes[ $i ] ) % $base ];
		}
		return $code;
	}

	/**
	 * A code as people read it: two groups of five.
	 *
	 * @param string $code code() result.
	 * @return string
	 */
	public static function display_code( $code ) {
		$code = (string) $code;
		return strlen( $code ) === self::CODE_LENGTH ? substr( $code, 0, 5 ) . '-' . substr( $code, 5 ) : $code;
	}

	/**
	 * A typed code without spaces, dashes and lower case.
	 *
	 * @param string $input Typed text.
	 * @return string '' when it is not a code of CODE_LENGTH characters of ALPHABET.
	 */
	public static function normalize_code( $input ) {
		$code = strtoupper( preg_replace( '/[\s\-]+/', '', (string) $input ) );
		return 1 === preg_match( '/^[' . self::ALPHABET . ']{' . self::CODE_LENGTH . '}$/D', $code ) ? $code : '';
	}

	/**
	 * The stored hash of a code (code_hash).
	 *
	 * @param string $code Typed or made code.
	 * @return string 64 hex characters, '' for a text that is not a code.
	 */
	public static function code_hash( $code ) {
		$code = self::normalize_code( $code );
		return '' === $code ? '' : hash( 'sha256', $code );
	}

	/**
	 * Whether a text is a holder id.
	 *
	 * @param string $uid Text.
	 * @return bool
	 */
	public static function is_uid( $uid ) {
		return is_string( $uid ) && 1 === preg_match( '/^[A-Za-z0-9_-]{22}$/D', $uid );
	}

	/**
	 * The signature part of a QR text.
	 *
	 * @param string $prefix Prefix.
	 * @param string $uid    Holder id.
	 * @param int    $ver    Version.
	 * @return string 22 base64url characters, '' without a key.
	 */
	private static function mac( $prefix, $uid, $ver ) {
		$key = ARNSMESU_Gate_Key::get();
		if ( '' === $key ) {
			return '';
		}
		return self::base64url( substr( hash_hmac( 'sha256', $prefix . '|' . $uid . '|' . (int) $ver, $key, true ), 0, 16 ) );
	}

	/**
	 * Whether a prefix is one of the two this gate knows.
	 *
	 * @param string $prefix Prefix.
	 * @return bool
	 */
	private static function known( $prefix ) {
		return self::TICKET === $prefix || self::MEMBER === $prefix;
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Bytes.
	 * @return string
	 */
	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The id and signature of a QR text.
	}
}
