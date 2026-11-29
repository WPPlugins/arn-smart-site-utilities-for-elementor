<?php
/**
 * The plugin's own secret key of the site.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A 32-byte random key that this site creates once and keeps in a non-autoloaded option.
 * Preview link tokens, push click signatures, form address hashes and question form
 * tokens use keys derived from it, so the plugin never reads WordPress's authentication
 * keys and salts. Each site of a network has its own key.
 */
final class ARNSMESU_Site_Key {

	const OPTION = 'arnsmesu_site_key';

	/** Keys already read in this request, by site ID. */
	private static $keys = array();

	/**
	 * Keyed hash of a value for one use, so different uses never share a key.
	 *
	 * @param string $purpose Name of the use, e.g. 'preview-link'.
	 * @param string $value   Value to hash.
	 * @return string Hex SHA-256 HMAC (64 characters).
	 * @throws Exception When no random key can be created or stored.
	 */
	public static function hash( $purpose, $value ) {
		$key = hash_hmac( 'sha256', 'arnsmesu|' . $purpose, self::key(), true );
		return hash_hmac( 'sha256', (string) $value, $key );
	}

	/**
	 * The site's key; created on first use. The insert keeps the first key when two requests
	 * create one at the same moment, and both then use the stored one.
	 *
	 * @return string Binary 32-byte key.
	 * @throws Exception When no random key can be created or stored.
	 */
	private static function key() {
		$site = get_current_blog_id();
		if ( isset( self::$keys[ $site ] ) ) {
			return self::$keys[ $site ];
		}

		$key = self::decode( get_option( self::OPTION, '' ) );
		if ( '' === $key ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- INSERT IGNORE keeps a key that a concurrent request stored first; add_option() would overwrite it.
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, %s )', $wpdb->options, self::OPTION, base64_encode( random_bytes( 32 ) ), 'no' ) );
			wp_cache_delete( self::OPTION, 'options' );
			$missing = wp_cache_get( 'notoptions', 'options' );
			if ( is_array( $missing ) && isset( $missing[ self::OPTION ] ) ) {
				unset( $missing[ self::OPTION ] );
				wp_cache_set( 'notoptions', $missing, 'options' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The key just stored must be read uncached.
			$key = self::decode( $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::OPTION ) ) );
			if ( '' === $key ) {
				throw new Exception( 'The site key of ARN Smart Site Utilities for Elementor could not be stored.' );
			}
		}

		self::$keys[ $site ] = $key;
		return $key;
	}

	/**
	 * @param mixed $stored Stored option value.
	 * @return string Binary 32-byte key, or '' when the value is not one.
	 */
	private static function decode( $stored ) {
		$key = is_string( $stored ) ? base64_decode( $stored, true ) : false;
		return is_string( $key ) && 32 === strlen( $key ) ? $key : '';
	}
}
