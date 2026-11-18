<?php
/**
 * Push Notifications (VDX-F-056): what the module adds to visitors' pages.
 *
 * - The subscribe box (corner card or top bar) is drawn by
 *   assets/js/push-front.js. Its configuration is the same for every visitor
 *   of a page (no user data except the REST nonce of signed-in readers, whose
 *   pages page caches do not keep), so cached pages work.
 * - The script loads (deferred, in the footer) only on the pages of the list
 *   of the settings: all pages, posts only, posts and pages, or only the
 *   chosen pages; never on the excluded pages, and never on the cart, checkout
 *   and account pages. The stylesheet waits for the box (the script adds it).
 * - The web app manifest link for iPhone and iPad (setting "manifest"), not
 *   while a PWA plugin is active; the manifest itself is answered by
 *   ARNSMESU_Push_Worker.
 *
 * ARNSMESU_Push::init() runs init() while the module is on and ready.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Front {

	/** Script and stylesheet handle. */
	const HANDLE = 'arnsmesu-push';

	/** Plugins that print a web app manifest of their own (PWA, SuperPWA, PWA for WP). */
	const PWA_PLUGINS = array( 'pwa/pwa.php', 'super-progressive-web-apps/superpwa.php', 'pwa-for-wp/pwa-for-wp.php' );

	/**
	 * Hooks of visitors' pages.
	 *
	 * @return void
	 */
	public static function init() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'page' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'manifest_link' ), 2 );
	}

	/* Where the box shows -------------------------------------------------------- */

	/**
	 * Whether the box may show on this request: the list of the settings; never
	 * on the excluded pages, the cart, checkout and account pages.
	 *
	 * @return bool
	 */
	public static function page_accepts() {
		if ( is_admin() || is_feed() || is_embed() || is_robots() || is_trackback() ) {
			return false;
		}
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return false;
		}
		$s = ARNSMESU_Push::settings();
		// A single post or page, and the Posts page and the Shop page: the picker lists them too.
		$id = ARNSMESU_HF_Rules::page_id();
		if ( $id && self::page_listed( $id, $s['hide_pages'] ) ) {
			return false;
		}
		switch ( $s['show_on'] ) {
			case 'posts':
				return is_singular( 'post' );
			case 'posts_pages':
				return is_singular( array( 'post', 'page' ) );
			case 'pages':
				return $id && self::page_listed( $id, $s['show_pages'] );
			default:
				return true;
		}
	}

	/**
	 * Whether a page is in a page list of the settings. On a multilingual site
	 * (VDX-D-03) the originals are compared: a listed page counts in every
	 * language.
	 *
	 * @param int   $id    Page or post ID.
	 * @param mixed $pages Page IDs of the settings.
	 * @return bool
	 */
	private static function page_listed( $id, $pages ) {
		$pages = array_map( 'absint', (array) $pages );
		if ( ! $pages || ! class_exists( 'ARNSMESU_Multilingual' ) || ! ARNSMESU_Multilingual::active() ) {
			return in_array( $id, $pages, true );
		}
		$type     = (string) get_post_type( $id );
		$original = ARNSMESU_Multilingual::original_id( $id, $type );
		foreach ( $pages as $page ) {
			if ( ARNSMESU_Multilingual::original_id( $page, $type ) === $original ) {
				return true;
			}
		}
		return false;
	}

	/* Script and configuration --------------------------------------------------- */

	/**
	 * wp_enqueue_scripts: the script and its configuration on the pages of the list.
	 *
	 * @return void
	 */
	public static function page() {
		if ( ! self::page_accepts() ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			ARNSMESU_URL . 'assets/js/push-front.js',
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( self::HANDLE, 'window.arnsmesuPush = ' . wp_json_encode( self::config() ) . ';', 'before' );
	}

	/**
	 * The configuration of push-front.js.
	 *
	 * @return array
	 */
	public static function config() {
		$s = ARNSMESU_Push::settings();
		return array(
			'key'     => ARNSMESU_Push::public_key(),
			'sw'      => ARNSMESU_Push::sw_url(),
			'scope'   => ARNSMESU_Push::sw_scope(),
			// The browser keeps the reader's state per site: the sites of a network in folders share one
			// origin, so each one but the main site has a key of its own. A single site and the main site
			// keep the key ARN Smart Vendix reads, so the state carries over to it.
			'store'   => is_multisite() && ! is_main_site() ? 'arnvx_push_' . get_current_blog_id() : 'arnvx_push',
			'rest'    => ARNSMESU_Push::rest_base(),
			// Signed-in readers link their subscription to the account (test notifications).
			'nonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'layout'  => (string) $s['box_layout'],
			'delay'   => (int) $s['delay'],
			'views'   => max( 1, (int) $s['min_views'] ),
			'scroll'  => (int) $s['scroll'],
			'dismiss' => max( 1, (int) $s['dismiss_days'] ),
			'lang'    => self::language(),
			'css'     => ARNSMESU_URL . 'assets/css/push-front.css?ver=' . rawurlencode( ARNSMESU_VERSION ),
			'text'    => self::texts( $s ),
		);
	}

	/**
	 * The language of the page: the multilingual plugin's current language as a
	 * language code (ARNSMESU_Multilingual, Polylang first), else the site's
	 * locale.
	 *
	 * @return string
	 */
	public static function language() {
		$language = class_exists( 'ARNSMESU_Multilingual' ) ? ARNSMESU_Multilingual::current_language() : '';
		return '' !== $language ? substr( $language, 0, 20 ) : substr( (string) get_locale(), 0, 20 );
	}

	/**
	 * The default texts of the box (the settings may replace them).
	 *
	 * @return array<string,string>
	 */
	public static function default_texts() {
		return array(
			'box_title' => __( 'Get breaking news alerts', 'arn-smart-site-utilities-for-elementor' ),
			'box_text'  => __( 'We\'ll only send the stories that matter. You can turn them off at any time.', 'arn-smart-site-utilities-for-elementor' ),
			'box_allow' => __( 'Allow', 'arn-smart-site-utilities-for-elementor' ),
			'box_later' => __( 'Not now', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The texts of the script: the settings' box texts over the defaults.
	 *
	 * @param array $s Push settings.
	 * @return array<string,mixed>
	 */
	private static function texts( array $s ) {
		$own = array();
		foreach ( self::default_texts() as $key => $default ) {
			$own[ $key ] = '' !== trim( (string) $s[ $key ] ) ? (string) $s[ $key ] : $default;
		}
		return array(
			'title'    => $own['box_title'],
			'text'     => $own['box_text'],
			'allow'    => $own['box_allow'],
			'later'    => $own['box_later'],
			'close'    => __( 'Close', 'arn-smart-site-utilities-for-elementor' ),
			// The top bar is one line: the own title, else a sentence of its own.
			'bar'      => '' !== trim( (string) $s['box_title'] ) ? $own['box_title'] : __( 'Get breaking news alerts in your browser.', 'arn-smart-site-utilities-for-elementor' ),
			'turnOn'   => '' !== trim( (string) $s['box_allow'] ) ? $own['box_allow'] : __( 'Turn on', 'arn-smart-site-utilities-for-elementor' ),
			'done'     => __( 'You\'re subscribed.', 'arn-smart-site-utilities-for-elementor' ),
			'failed'   => __( 'Something went wrong. Please try again later.', 'arn-smart-site-utilities-for-elementor' ),
			'iosTitle' => __( 'Get alerts on your iPhone', 'arn-smart-site-utilities-for-elementor' ),
			'iosText'  => __( 'iPhone shows notifications only for sites on your Home Screen.', 'arn-smart-site-utilities-for-elementor' ),
			'iosSteps' => array(
				__( 'Tap Share in your browser.', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Choose Add to Home Screen.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %s: Site name. */
				sprintf( __( 'Open %s from your Home Screen and tap Allow.', 'arn-smart-site-utilities-for-elementor' ), wp_strip_all_tags( get_bloginfo( 'name' ) ) ),
			),
			'gotIt'    => __( 'Got it', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/* Web app manifest ----------------------------------------------------------- */

	/**
	 * Whether a PWA plugin prints its own manifest.
	 *
	 * @return bool
	 */
	public static function pwa_plugin_active() {
		$active = (array) get_option( 'active_plugins', array() );
		// A plugin activated for the whole network is in the network's own list.
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return (bool) array_intersect( self::PWA_PLUGINS, $active );
	}

	/**
	 * wp_head: the manifest link for iPhone and iPad.
	 *
	 * @return void
	 */
	public static function manifest_link() {
		$s = ARNSMESU_Push::settings();
		/**
		 * Whether the web app manifest link is printed (iPhone and iPad need one for web push).
		 *
		 * Its own hook: arnsmesu_push_manifest filters the manifest array itself.
		 *
		 * @param bool $print True while the setting is on and no PWA plugin is active.
		 */
		if ( ! apply_filters( 'arnsmesu_push_manifest_link', ! empty( $s['manifest'] ) && ! self::pwa_plugin_active() ) ) {
			return;
		}
		echo '<link rel="manifest" href="' . esc_url( ARNSMESU_Push::manifest_url() ) . '">' . "\n";
	}
}
