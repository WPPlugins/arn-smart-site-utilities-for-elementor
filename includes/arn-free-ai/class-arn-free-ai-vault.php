<?php
/**
 * ARN Free AI key storage: AES-256-GCM with a random key of this site (1.0.7) or, for the connection a network shares
 * with its sites, a random key of the network (1.0.8).
 *
 * Each encryption key is created with random_bytes() on the first saved API key of its scope and kept in its own
 * option, which is not autoloaded: the site key in the site's options table, the network key in the options table of
 * the network's main site. Neither depends on any WordPress authentication key or cookie, so changing those keeps the
 * saved API keys readable. A value of one scope never opens with the key of the other (own prefix, key and additional
 * data). Saved keys never leave the server: no plaintext fallback, no key in HTML, JavaScript, AJAX answers, usage
 * rows or error messages.
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

final class ARN_Free_AI_Vault { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Shared ARN Free AI library: every ARN Free plugin bundles the same copy and only the newest one loads, so the name must be identical in all of them.

	const PREFIX             = 'afa2:';
	const AAD                = 'arn-free-ai-v2';
	const KEY_OPTION         = 'arn_free_ai_vault_key';
	const NETWORK_PREFIX     = 'afn2:';
	const NETWORK_AAD        = 'arn-free-ai-network-v2';
	const NETWORK_KEY_OPTION = 'arn_free_ai_network_vault_key';
	const LEGACY_PREFIX      = 'afa1:';
	const LEGACY_AAD         = 'arn-free-ai-v1';

	/**
	 * Network keys read in this request, by network ID (1.0.8): hex values, kept only once they exist.
	 *
	 * @var string[]
	 */
	private static $network_keys = array();

	/**
	 * Whether this server can encrypt keys.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'openssl_encrypt' )
			&& function_exists( 'openssl_decrypt' )
			&& in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true );
	}

	/**
	 * The scope whose key opens the saved keys of a settings array (1.0.8): "network" for the network's connection
	 * (see ARN_Free_AI::network()), otherwise "site".
	 *
	 * @param array $settings ARN Free AI settings.
	 * @return string site or network.
	 */
	public static function scope( array $settings ) {
		return 'network' === ( $settings['scope'] ?? '' ) ? 'network' : 'site';
	}

	/**
	 * Encrypts an API key for storage.
	 *
	 * @param string $plain API key.
	 * @param string $scope site, or network for the connection a network shares (1.0.8).
	 * @return string|WP_Error
	 */
	public static function encrypt( $plain, $scope = 'site' ) {
		$plain = trim( (string) $plain );
		if ( '' === $plain ) {
			return '';
		}
		if ( ! self::available() ) {
			return new WP_Error( 'arn_free_ai_vault', __( 'This server cannot encrypt API keys (OpenSSL with AES-256-GCM is missing), so the key was not saved.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		try {
			$iv = random_bytes( 12 );
		} catch ( Exception $exception ) {
			return new WP_Error( 'arn_free_ai_vault', __( 'A secure random value could not be created, so the key was not saved.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$network = 'network' === $scope;
		$key     = self::key( true, $network );
		if ( '' === $key ) {
			return new WP_Error( 'arn_free_ai_vault', __( 'The API key could not be encrypted, so it was not saved.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$tag    = '';
		$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $network ? self::NETWORK_AAD : self::AAD, 16 );
		if ( false === $cipher || 16 !== strlen( $tag ) ) {
			return new WP_Error( 'arn_free_ai_vault', __( 'The API key could not be encrypted, so it was not saved.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext is stored as base64 text.
		return ( $network ? self::NETWORK_PREFIX : self::PREFIX ) . base64_encode( $iv . $tag . $cipher );
	}

	/**
	 * Decrypts a stored key; returns an empty string when it cannot be read.
	 * Reading never creates the site key or the network key.
	 *
	 * @param string $stored Stored value.
	 * @param string $scope  site, or network for the connection a network shares (1.0.8). Each scope opens only its
	 *                       own values: the network's "afn2:" ones, or the site's "afa2:" and old "afa1:" ones.
	 * @return string
	 */
	public static function decrypt( $stored, $scope = 'site' ) {
		$stored = (string) $stored;
		if ( ! self::available() ) {
			return '';
		}

		if ( 'network' === $scope ) {
			if ( 0 !== strpos( $stored, self::NETWORK_PREFIX ) ) {
				return '';
			}

			return self::open( substr( $stored, strlen( self::NETWORK_PREFIX ) ), self::key( false, true ), self::NETWORK_AAD );
		}

		if ( 0 === strpos( $stored, self::PREFIX ) ) {
			return self::open( substr( $stored, strlen( self::PREFIX ) ), self::key(), self::AAD );
		}
		if ( 0 === strpos( $stored, self::LEGACY_PREFIX ) ) {
			return self::open( substr( $stored, strlen( self::LEGACY_PREFIX ) ), self::legacy_key(), self::LEGACY_AAD );
		}

		return '';
	}

	/**
	 * Moves the keys saved by ARN Free AI 1.0.6 and earlier to the site key, once, on an administrator's wp-admin
	 * screen. Each one is read, encrypted again and read back before it replaces the old value. A value that cannot
	 * be read stays as it is: the settings screen shows "Key cannot be read — enter it again", nothing is dropped.
	 */
	public static function upgrade() {
		if ( ! self::legacy_keys( ARN_Free_AI::settings() ) ) {
			return;
		}

		// A busy lock or a failed check leaves the old values for the next admin screen.
		ARN_Free_AI::update(
			static function ( $settings ) {
				foreach ( self::legacy_keys( $settings ) as $provider => $plain ) {
					$secret = self::encrypt( $plain );
					if ( ! is_string( $secret ) || '' === $secret || self::decrypt( $secret ) !== $plain ) {
						return new WP_Error( 'arn_free_ai_vault', '' );
					}
					$settings['providers'][ $provider ]['secret'] = $secret;
				}

				return $settings;
			}
		);
	}

	/**
	 * Old values that can still be read, by provider.
	 *
	 * @param array $settings ARN Free AI settings.
	 * @return array Provider id => API key.
	 */
	private static function legacy_keys( array $settings ) {
		$keys = array();
		foreach ( (array) $settings['providers'] as $provider => $values ) {
			$stored = (string) ( is_array( $values ) ? ( $values['secret'] ?? '' ) : '' );
			if ( 0 !== strpos( $stored, self::LEGACY_PREFIX ) ) {
				continue;
			}

			$plain = self::decrypt( $stored );
			if ( '' !== $plain ) {
				$keys[ $provider ] = $plain;
			}
		}

		return $keys;
	}

	/**
	 * Decrypts base64(IV + tag + ciphertext).
	 *
	 * @param string $encoded Stored value without its prefix.
	 * @param string $key     32-byte key, or an empty string when there is none.
	 * @param string $aad     Additional authenticated data.
	 * @return string The plaintext, or an empty string.
	 */
	private static function open( $encoded, $key, $aad ) {
		if ( '' === $key ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Stored ciphertext is base64 text.
		$raw = base64_decode( $encoded, true );
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}

		$plain = openssl_decrypt(
			substr( $raw, 28 ),
			'aes-256-gcm',
			$key,
			OPENSSL_RAW_DATA,
			substr( $raw, 0, 12 ),
			substr( $raw, 12, 16 ),
			$aad
		);

		return false === $plain ? '' : (string) $plain;
	}

	/**
	 * The wp-config constant that may hold a provider's key.
	 *
	 * @param string $provider Provider id.
	 * @return string
	 */
	public static function constant_name( $provider ) {
		return 'ARN_FREE_AI_' . strtoupper( sanitize_key( $provider ) ) . '_KEY';
	}

	/**
	 * The key to use for a provider: the wp-config constant first, then the saved key of the settings' scope.
	 *
	 * @param string $provider Provider id.
	 * @param array  $settings ARN Free AI settings.
	 * @return string
	 */
	public static function provider_key( $provider, array $settings ) {
		$constant = self::constant_name( $provider );
		if ( defined( $constant ) ) {
			return trim( (string) constant( $constant ) );
		}

		return self::decrypt( $settings['providers'][ $provider ]['secret'] ?? '', self::scope( $settings ) );
	}

	/**
	 * Where a provider's key comes from: constant, saved, unreadable or none.
	 *
	 * @param string $provider Provider id.
	 * @param array  $settings ARN Free AI settings.
	 * @return string
	 */
	public static function key_source( $provider, array $settings ) {
		if ( defined( self::constant_name( $provider ) ) ) {
			return 'constant';
		}

		$stored = (string) ( $settings['providers'][ $provider ]['secret'] ?? '' );
		if ( '' === $stored ) {
			return 'none';
		}

		return '' === self::decrypt( $stored, self::scope( $settings ) ) ? 'unreadable' : 'saved';
	}

	/**
	 * Removes the network key of the current network (1.0.8, "Delete network AI settings"). The network's saved keys
	 * are removed with it; the site keys stay.
	 */
	public static function delete_network_key() {
		self::on_main_site(
			static function () {
				delete_option( self::NETWORK_KEY_OPTION );
			}
		);
		unset( self::$network_keys[ get_current_network_id() ] );
	}

	/**
	 * Encryption key of this site (each site of a network has its own option) or of the current network.
	 *
	 * @param bool $create  Create the key when there is none yet (only when a key is saved).
	 * @param bool $network The network key (1.0.8), kept in the options table of the network's main site, read from the
	 *                      database once per request: it is not this site's option.
	 * @return string 32 bytes, or an empty string.
	 */
	private static function key( $create = false, $network = false ) {
		if ( $network ) {
			$network_id = get_current_network_id();
			if ( ! isset( self::$network_keys[ $network_id ] ) ) {
				$encoded = self::on_main_site(
					static function () use ( $create ) {
						$encoded = self::read_key( self::NETWORK_KEY_OPTION );
						return null === $encoded && $create ? self::create_key( self::NETWORK_KEY_OPTION ) : $encoded;
					}
				);
				if ( is_string( $encoded ) ) {
					self::$network_keys[ $network_id ] = $encoded;
				}
			}
			$encoded = self::$network_keys[ $network_id ] ?? null;
		} else {
			$encoded = get_option( self::KEY_OPTION );
			if ( false === $encoded && $create ) {
				$encoded = self::create_key( self::KEY_OPTION );
				// The site's option caches may still say there is no such option.
				wp_cache_delete( self::KEY_OPTION, 'options' );
				wp_cache_delete( 'notoptions', 'options' );
			} elseif ( false === $encoded ) {
				$encoded = self::read_key( self::KEY_OPTION );
			}
		}

		return is_string( $encoded ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $encoded ) ? (string) hex2bin( $encoded ) : '';
	}

	/**
	 * Runs a callback with $wpdb on the current network's main site, whose options table holds the network key
	 * (1.0.8), so the queries use $wpdb->options. Switches only when this request is on another site.
	 *
	 * @param callable $callback Work on the main site.
	 * @return mixed What the callback returns.
	 */
	private static function on_main_site( callable $callback ) {
		$main   = get_main_site_id();
		$switch = get_current_blog_id() !== $main;
		if ( $switch ) {
			switch_to_blog( $main );
		}

		try {
			return call_user_func( $callback );
		} finally {
			if ( $switch ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Stores a new random key in the current site's options table unless another request stored one first, then
	 * returns the stored one.
	 *
	 * @param string $option Option name.
	 * @return string|null Hex key.
	 */
	private static function create_key( $option ) {
		global $wpdb;

		try {
			$candidate = bin2hex( random_bytes( 32 ) );
		} catch ( Exception $exception ) {
			return null;
		}

		$suppress = $wpdb->suppress_errors( true );
		try {
			// The option name is unique: a concurrent first save keeps the key that was stored first.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Atomic insert into the core options table (this site's, or the network's main site's while switched to it); only its name comes from $wpdb, both values are placeholders, and the key is read back past the option cache.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $option, $candidate ) );
		} finally {
			$wpdb->suppress_errors( $suppress );
		}

		return self::read_key( $option );
	}

	/**
	 * Reads the stored key from the current site's options table itself: a cached "no such option" can outlive a
	 * concurrent insert.
	 *
	 * @param string $option Option name.
	 * @return string|null Hex key.
	 */
	private static function read_key( $option ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The core options table; this one read must bypass the option cache. The option name is a placeholder.
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
	}

	/**
	 * Key of the "afa1:" values saved by ARN Free AI 1.0.6 and earlier: the HMAC-SHA256 of "arn-free-ai-v1|<site id>"
	 * in WordPress's "auth" scheme, which wp_hash() returns (WordPress 6.8 and later accept its algorithm argument).
	 * Used only to read those values so that upgrade() can move them to the site key. On older WordPress, or when the
	 * site's WordPress keys changed since the value was saved, the value cannot be read and the screen asks for the
	 * API key again.
	 *
	 * @return string 32 bytes, or an empty string.
	 */
	private static function legacy_key() {
		$hash = wp_hash( self::LEGACY_AAD . '|' . get_current_blog_id(), 'auth', 'sha256' );

		return is_string( $hash ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $hash ) ? (string) hex2bin( $hash ) : '';
	}
}
