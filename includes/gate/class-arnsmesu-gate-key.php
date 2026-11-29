<?php
/**
 * Gate (4.0.0-e, bilet-e/ONERI.md K6): the key that signs the QR tickets and member cards.
 *
 * 32 random bytes of the site, kept apart from ARN Form's key: a lost forms key does not
 * touch the tickets and the other way round. Sources, in order:
 * - the constant ARNVX_GATE_KEY in wp-config.php (64 hex characters, or the base64 of
 *   32 bytes): a copy of the database alone then cannot make tickets;
 * - the option arnvx_gate_key (64 hex characters, autoload off), made on the first need
 *   with one atomic INSERT IGNORE: of two requests at the same moment the first one's
 *   key is kept and both use it.
 *
 * The option has the same name and shape in ARN Smart Vendix (ARNMRTVNDX_Gate_Key), so a ticket
 * made by one edition passes the other one's gate. The key never changes: a stored value
 * of another shape is not replaced (every ticket signed with it would stop passing).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Key {

	/** Option of the key (64 hex characters, autoload off). */
	const OPTION = 'arnvx_gate_key';

	/** Constant of wp-config.php that replaces the option. */
	const CONSTANT = 'ARNVX_GATE_KEY';

	/** @var string[] Key of each site in this request, by site id. */
	private static $keys = array();

	/**
	 * The key of the current site; made and stored on the first call when there is none.
	 *
	 * @return string 32 bytes, or '' when no key could be read or stored.
	 */
	public static function get() {
		$site = get_current_blog_id();
		if ( isset( self::$keys[ $site ] ) ) {
			return self::$keys[ $site ];
		}
		if ( defined( self::CONSTANT ) ) {
			$key = self::parse( constant( self::CONSTANT ) );
		} else {
			$hex = get_option( self::OPTION );
			if ( false === $hex ) {
				$hex = self::create();
			}
			$key = is_string( $hex ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $hex ) ? (string) hex2bin( $hex ) : '';
		}
		if ( '' !== $key ) {
			self::$keys[ $site ] = $key;
		}
		return $key;
	}

	/**
	 * Where the key comes from, for the settings screen.
	 *
	 * @return string constant, constant-invalid, option, option-invalid or none.
	 */
	public static function source() {
		if ( defined( self::CONSTANT ) ) {
			return '' !== self::parse( constant( self::CONSTANT ) ) ? 'constant' : 'constant-invalid';
		}
		$hex = get_option( self::OPTION );
		if ( false === $hex ) {
			return 'none';
		}
		return is_string( $hex ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $hex ) ? 'option' : 'option-invalid';
	}

	/**
	 * Forgets the keys read in this request (tests, a switch of site).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$keys = array();
	}

	/**
	 * The key of the constant: 64 hex characters, or the base64 of 32 bytes.
	 *
	 * @param mixed $value Value of the constant.
	 * @return string 32 bytes, or ''.
	 */
	private static function parse( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( $value );
		if ( 1 === preg_match( '/^[A-Fa-f0-9]{64}$/D', $value ) ) {
			return (string) hex2bin( $value );
		}
		$raw = base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The documented shape of the constant.
		return false !== $raw && 32 === strlen( $raw ) ? $raw : '';
	}

	/**
	 * Stores a new random key unless one is there and returns the stored one: the atomic
	 * INSERT IGNORE keeps the key of the first of two requests at the same moment.
	 *
	 * @return string|false The stored value, false when none could be stored.
	 */
	private static function create() {
		global $wpdb;
		try {
			$candidate = bin2hex( random_bytes( 32 ) );
		} catch ( Exception $exception ) {
			return false;
		}
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic insert into the core options table (autoload off); the option caches are cleared below.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $wpdb->options, self::OPTION, $candidate ) );
		$wpdb->suppress_errors( $suppress );
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A cached "no such option" can outlive a concurrent insert; this one read takes the database value.
		$stored = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::OPTION ) );
		return null === $stored ? false : (string) $stored;
	}
}
