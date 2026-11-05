<?php
/**
 * Push Notifications (VDX-F-056): the service worker and the web app manifest,
 * served by PHP from the site's root address.
 *
 * A script served from the plugin folder may control at most that folder; a
 * wider scope needs a Service-Worker-Allowed header, which a static file
 * cannot send on every server. So the worker is <home>/?arnvx_push_sw=1: its
 * path is the site's root, and it is registered for the page-less scope
 * <home>/arnvx-push/ (ARNSMESU_Push::sw_scope()), where it never meets a
 * PWA plugin's worker and never sees the pages' requests (it has no fetch
 * listener). The body is assets/js/push-sw.js after one line with the public
 * key and the REST base. The same address serves ARN Smart Vendix's worker,
 * so a site that moves between the editions keeps its browsers' registrations.
 *
 * The manifest (<home>/?arnvx_push_manifest=1, "manifest" setting) makes the
 * site installable on the Home Screen, which iPhone and iPad need for web push.
 *
 * Both answer only while the module is on and ready (ARNSMESU_Push::init());
 * otherwise the arguments are ignored and the page loads as usual.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Worker {

	/** The first line of the worker; "Check setup" looks for it in the answer. */
	const MARKER = '/* arnvx-push-sw */';

	/**
	 * Answers the worker or manifest request and ends it (init, priority 1).
	 * Only the value "1" is taken.
	 *
	 * @return void
	 */
	public static function maybe_serve() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public, the same for every visitor; nothing is changed.
		$kind = '';
		if ( isset( $_GET[ ARNSMESU_Push::SW_QUERY ] ) && '1' === $_GET[ ARNSMESU_Push::SW_QUERY ] ) {
			$kind = 'worker';
		} elseif ( isset( $_GET[ ARNSMESU_Push::MANIFEST_QUERY ] ) && '1' === $_GET[ ARNSMESU_Push::MANIFEST_QUERY ] ) {
			$kind = 'manifest';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$response = '' !== $kind ? self::response( $kind ) : null;
		if ( null === $response ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The page cache plugins' own constant.
		}
		status_header( 200 );
		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}
		echo $response['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A JavaScript or JSON file, built from the plugin's script and encoded values.
		exit;
	}

	/**
	 * The answer of a request: headers and body; null when there is none (the
	 * manifest is off).
	 *
	 * @param string $kind worker or manifest.
	 * @return array{headers:array,body:string}|null
	 */
	public static function response( $kind ) {
		$headers = array(
			'Cache-Control'             => 'no-cache, max-age=0',
			'X-Robots-Tag'              => 'noindex',
			'X-Content-Type-Options'    => 'nosniff',
			'X-LiteSpeed-Cache-Control' => 'no-cache',
		);
		if ( 'worker' === $kind ) {
			$headers['Content-Type'] = 'application/javascript; charset=utf-8';
			return array(
				'headers' => $headers,
				'body'    => self::script(),
			);
		}
		$settings = ARNSMESU_Push::settings();
		if ( 'manifest' !== $kind || empty( $settings['manifest'] ) ) {
			return null;
		}
		$headers['Content-Type'] = 'application/manifest+json; charset=utf-8';
		return array(
			'headers' => $headers,
			'body'    => (string) wp_json_encode( self::manifest(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ),
		);
	}

	/**
	 * The worker: the marker, the configuration line and assets/js/push-sw.js.
	 *
	 * @return string
	 */
	public static function script() {
		$config = array(
			'key'  => ARNSMESU_Push::public_key(),
			'rest' => ARNSMESU_Push::rest_base(),
		);
		$file = (string) file_get_contents( ARNSMESU_PATH . 'assets/js/push-sw.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
		return self::MARKER . "\n" . 'self.arnvxPush = ' . wp_json_encode( $config, JSON_UNESCAPED_SLASHES ) . ";\n" . $file;
	}

	/**
	 * The web app manifest: the site's name, its Site Icon, standalone display
	 * and the home page.
	 *
	 * @return array
	 */
	public static function manifest() {
		$name     = wp_strip_all_tags( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		$name     = '' !== $name ? $name : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$home     = (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH );
		$home     = trailingslashit( '' !== $home ? $home : '/' );
		$color    = sanitize_hex_color( '#' . ltrim( (string) get_background_color(), '#' ) );
		$manifest = array(
			'name'             => $name,
			'short_name'       => mb_substr( $name, 0, 12 ),
			'start_url'        => $home,
			'scope'            => $home,
			'display'          => 'standalone',
			'background_color' => $color ? $color : '#ffffff',
			'theme_color'      => $color ? $color : '#ffffff',
			'icons'            => array(),
		);
		foreach ( array( 192, 512 ) as $size ) {
			$icon = get_site_icon_url( $size );
			$type = '' !== $icon ? wp_check_filetype( (string) wp_parse_url( $icon, PHP_URL_PATH ) ) : array();
			if ( ! empty( $type['type'] ) ) {
				$manifest['icons'][] = array(
					'src'   => $icon,
					'sizes' => $size . 'x' . $size,
					'type'  => $type['type'],
				);
			}
		}
		/**
		 * The web app manifest of the push module.
		 *
		 * @param array $manifest Manifest.
		 */
		return (array) apply_filters( 'arnsmesu_push_manifest', $manifest );
	}
}
