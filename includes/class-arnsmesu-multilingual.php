<?php
/**
 * Multilingual sites (VDX-D-03): the one place where the plugin speaks to WPML and Polylang.
 *
 * - Which plugin runs, the current and the default language, the languages of the site.
 * - The translation of a post, term or menu in a language, and its original in the default
 *   language. Rules and indexes are written with the originals (a rule is written once); the
 *   translation in the visitor's language is printed, and the original when there is none.
 * - Texts that the plugin keeps outside posts (Header & Footer layouts) are registered for the
 *   string translation screen of the multilingual plugin (WPML String Translation, Polylang
 *   "Strings translations") and translated when printed. Modules list their texts on the
 *   arnsmesu_multilingual_strings filter.
 * - The language of an AJAX or REST request that a script of the plugin sends (REQUEST_ARG).
 *
 * Polylang also answers a part of the WPML filters through its compatibility layer, so Polylang
 * is asked first, through its own functions. Without either plugin every function returns its
 * input or an empty language, and the hooks do nothing: a single-language site works as before.
 *
 * Settings texts (the arnsmesu_settings option) are translated by the multilingual plugins
 * themselves from wpml-config.xml (admin-texts); the settings are read fresh on every call.
 *
 * The translation context is "Vendix" here as in Vendix Pro, so translations made on the string
 * translation screen stay when a site moves to Pro.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Multilingual {

	/** String translation context (WPML) and group (Polylang); the same in Vendix Pro. */
	const CONTEXT = 'Vendix';

	/** Request parameter that carries the page's language in AJAX and REST requests of the plugin. */
	const REQUEST_ARG = 'arnsmesu_lang';

	/** Option with the hash of the texts last registered with WPML (registration is stored there). */
	const WPML_HASH_OPTION = 'arnsmesu_ml_strings_hash';

	/** Languages written right to left, for WPML (Polylang keeps the direction on each language). */
	const RTL_LANGUAGES = array( 'ar', 'arc', 'ckb', 'dv', 'fa', 'ha', 'he', 'ku', 'ps', 'sd', 'ug', 'ur', 'yi' );

	/** @var bool */
	private static $hooked = false;

	/**
	 * What end_language() comes back to, one entry per begin_language(): the language and the
	 * locale before the switch, null when that call did not switch.
	 *
	 * @var array<int,array{0:string,1:string}|null>
	 */
	private static $switched = array();

	/**
	 * Hooks of a multilingual site; they do nothing without WPML or Polylang. Runs once.
	 */
	public static function init() {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;

		// Texts outside posts on the plugin's string translation screen.
		add_action( 'admin_init', array( __CLASS__, 'register_strings' ) );

		// Elementor keeps a plain-text copy of a page in post_content (the meta description reads
		// it) and draws it while the page is saved. The admin request that saves a translation is
		// often in another language, so the save runs in the page's language: the widgets list
		// the posts and texts of the translation, as the page itself shows them.
		add_action( 'elementor/document/before_save', array( __CLASS__, 'begin_document_language' ) );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'end_language' ), 10, 0 );
		// WPML has Elementor draw that copy itself (at priority 11) when a translation of an
		// Elementor page is completed.
		add_action( 'wpml_page_builder_string_translated', array( __CLASS__, 'begin_translation_language' ), 10, 5 );
		add_action( 'wpml_page_builder_string_translated', array( __CLASS__, 'end_language' ), 12, 0 );
	}

	/**
	 * The multilingual plugin that runs: polylang, wpml or ''.
	 *
	 * @return string
	 */
	public static function plugin() {
		if ( function_exists( 'pll_current_language' ) && function_exists( 'pll_default_language' ) ) {
			return 'polylang';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && has_filter( 'wpml_object_id' ) ) {
			return 'wpml';
		}
		return '';
	}

	/**
	 * Whether a multilingual plugin runs.
	 *
	 * @return bool
	 */
	public static function active() {
		return '' !== self::plugin();
	}

	/**
	 * A language code as the plugins use it: lower case, a hyphen between its parts
	 * (en, pt-br, zh-hans). A locale (pt_BR) gives the site's code for it: pt-br when the site
	 * has that language, else its language part (pt). '' when invalid.
	 *
	 * @param mixed $code Language code or locale.
	 * @return string
	 */
	public static function normalize( $code ) {
		static $resolving = false;

		$code = strtolower( trim( (string) $code ) );
		if ( preg_match( '/^([a-z]{2,3})_([a-z]{2,4})$/', $code, $locale ) ) {
			$full = $locale[1] . '-' . $locale[2];
			// languages() normalizes the plugin's own codes, which are never locales; the flag
			// keeps a plugin that answered with locales from looping.
			if ( ! $resolving ) {
				$resolving = true;
				$codes     = self::languages();
				$resolving = false;
				if ( in_array( $full, $codes, true ) ) {
					return $full;
				}
			}
			return $locale[1];
		}
		return preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/', $code ) ? $code : '';
	}

	/**
	 * The language of this request: the plugin's current language, '' without a plugin or
	 * when it shows all languages (WPML "all" in the admin).
	 *
	 * @return string
	 */
	public static function current_language() {
		switch ( self::plugin() ) {
			case 'polylang':
				return self::normalize( pll_current_language( 'slug' ) );
			case 'wpml':
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				$code = apply_filters( 'wpml_current_language', null );
				return 'all' === $code ? '' : self::normalize( $code );
		}
		return '';
	}

	/**
	 * The default language of the site, '' without a plugin.
	 *
	 * @return string
	 */
	public static function default_language() {
		switch ( self::plugin() ) {
			case 'polylang':
				return self::normalize( pll_default_language( 'slug' ) );
			case 'wpml':
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				return self::normalize( apply_filters( 'wpml_default_language', null ) );
		}
		return '';
	}

	/**
	 * The language codes of the site, the default first; empty without a plugin.
	 *
	 * @return string[]
	 */
	public static function languages() {
		$codes = array();
		switch ( self::plugin() ) {
			case 'polylang':
				$codes = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list( array( 'fields' => 'slug' ) ) : array();
				break;
			case 'wpml':
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				$codes = array_keys( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) );
				break;
		}
		$codes   = array_values( array_filter( array_unique( array_map( array( __CLASS__, 'normalize' ), $codes ) ) ) );
		$default = self::default_language();
		if ( '' !== $default && in_array( $default, $codes, true ) ) {
			$codes = array_merge( array( $default ), array_values( array_diff( $codes, array( $default ) ) ) );
		}
		return $codes;
	}

	/**
	 * The WordPress locale of a language of the site (en_US, ar), '' when unknown.
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	public static function locale( $language ) {
		$language = self::normalize( $language );
		if ( '' === $language ) {
			return '';
		}
		switch ( self::plugin() ) {
			case 'polylang':
				$object = self::polylang_language( $language );
				return $object && ! empty( $object->locale ) ? (string) $object->locale : '';
			case 'wpml':
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				$list = (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
				return isset( $list[ $language ]['default_locale'] ) ? (string) $list[ $language ]['default_locale'] : '';
		}
		return '';
	}

	/**
	 * Whether a language is written right to left: Polylang's own flag, else the language list
	 * (RTL_LANGUAGES). The current language when none is given; a site without languages uses
	 * WordPress's is_rtl().
	 *
	 * @param string $language Language code; '' for the current language.
	 * @return bool
	 */
	public static function is_rtl( $language = '' ) {
		$language = '' !== $language ? self::normalize( $language ) : self::current_language();
		if ( '' === $language ) {
			return is_rtl();
		}
		if ( 'polylang' === self::plugin() ) {
			$object = self::polylang_language( $language );
			if ( $object && isset( $object->is_rtl ) ) {
				return (bool) $object->is_rtl;
			}
		}
		return in_array( strtok( $language, '-' ), self::RTL_LANGUAGES, true );
	}

	/**
	 * Polylang's language object, false when Polylang does not know the code.
	 *
	 * @param string $language Language code.
	 * @return object|false
	 */
	private static function polylang_language( $language ) {
		if ( ! function_exists( 'PLL' ) || ! isset( PLL()->model ) ) {
			return false;
		}
		$object = PLL()->model->get_language( $language );
		return is_object( $object ) ? $object : false;
	}

	/**
	 * An address of a AJAX or REST endpoint of the plugin with the current language (REQUEST_ARG), for a
	 * script to call; unchanged without a language.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function request_url( $url ) {
		$language = self::current_language();
		return '' === $language ? (string) $url : add_query_arg( self::REQUEST_ARG, rawurlencode( $language ), (string) $url );
	}

	/**
	 * Runs a callback in a language and comes back to the language and locale of the request:
	 * texts built for a subscriber, a cron job per language. Without the language (or a plugin)
	 * the callback runs as it is. WPML comes back to the request's language, also to none (cron,
	 * "all"). A Polylang request that had no language keeps the callback's language afterwards;
	 * only the locale comes back. Callers that need a defined language after a loop wrap it in
	 * in_language( default_language(), … ).
	 *
	 * @param string   $language Language code.
	 * @param callable $callback Called without arguments.
	 * @return mixed What the callback returns.
	 */
	public static function in_language( $language, callable $callback ) {
		self::begin_language( $language );
		try {
			return call_user_func( $callback );
		} finally {
			self::end_language();
		}
	}

	/**
	 * Switches to a language until the matching end_language(), for work that starts and ends
	 * in two hooks; in_language() otherwise. Calls nest, each closed by one end_language().
	 *
	 * @param string $language Language code; '' leaves the language as it is.
	 */
	public static function begin_language( $language ) {
		$previous         = self::current_language();
		$locale_before    = get_locale();
		$language         = self::normalize( $language );
		$switched         = '' !== $language && $language !== $previous && self::switch_language( $language );
		self::$switched[] = $switched ? array( $previous, $locale_before ) : null;
	}

	/**
	 * Comes back from the last begin_language() to the language and the locale before it.
	 */
	public static function end_language() {
		$before = array_pop( self::$switched );
		if ( ! $before ) {
			return;
		}
		list( $previous, $locale_before ) = $before;
		// The plugin's language back without a new locale switch, then the locales that the
		// switch added are taken off WordPress's stack.
		if ( 'polylang' === self::plugin() ) {
			$object = self::polylang_language( $previous );
			if ( $object ) {
				PLL()->curlang = $object;
			}
		} elseif ( 'wpml' === self::plugin() ) {
			// WPML closes a switch with null: back to the language the request had, also none.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action.
			do_action( 'wpml_switch_language', '' !== $previous ? $previous : null );
		}
		for ( $pops = 0; $pops < 5 && is_locale_switched() && get_locale() !== $locale_before; $pops++ ) {
			restore_previous_locale();
		}
	}

	/**
	 * Elementor starts saving a document (elementor/document/before_save): the save runs in the
	 * document's language until elementor/document/after_save.
	 *
	 * @param object $document Elementor document.
	 */
	public static function begin_document_language( $document ) {
		$post_id = is_object( $document ) && method_exists( $document, 'get_main_id' ) ? (int) $document->get_main_id() : 0;
		self::begin_language( self::post_language( $post_id ) );
	}

	/**
	 * WPML completed a translation of a page builder page (wpml_page_builder_string_translated):
	 * an Elementor page is finished in the translation's language, until priority 12.
	 *
	 * @param string  $kind                The page builder of the page (Elementor).
	 * @param int     $post_id             The translation.
	 * @param WP_Post $original_post       The original.
	 * @param array   $string_translations The translated texts.
	 * @param string  $language            The translation's language.
	 */
	public static function begin_translation_language( $kind, $post_id, $original_post, $string_translations, $language ) {
		self::begin_language( 'Elementor' === $kind ? (string) $language : '' );
	}

	/**
	 * The language of a post, '' when unknown or without a plugin.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function post_language( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return '';
		}
		switch ( self::plugin() ) {
			case 'polylang':
				return function_exists( 'pll_get_post_language' ) ? self::normalize( pll_get_post_language( $post_id, 'slug' ) ) : '';
			case 'wpml':
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				$details = apply_filters( 'wpml_post_language_details', null, $post_id );
				return is_array( $details ) && isset( $details['language_code'] ) ? self::normalize( $details['language_code'] ) : '';
		}
		return '';
	}

	/**
	 * The translation of a post, term or menu in a language: the current language when none
	 * is given. The ID itself when there is no translation, no language or no plugin.
	 *
	 * @param int    $id       Post, term or menu ID.
	 * @param string $type     Post type (page, post…), taxonomy (category…) or nav_menu.
	 * @param string $language Language code; '' for the current language.
	 * @return int
	 */
	public static function object_id( $id, $type, $language = '' ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return $id;
		}
		$language = '' !== $language ? self::normalize( $language ) : self::current_language();
		if ( '' === $language ) {
			return $id;
		}

		switch ( self::plugin() ) {
			case 'polylang':
				if ( 'nav_menu' === $type ) {
					$found = self::polylang_menu( $id, $language );
				} elseif ( taxonomy_exists( $type ) ) {
					$found = function_exists( 'pll_get_term' ) ? pll_get_term( $id, $language ) : 0;
				} else {
					$found = function_exists( 'pll_get_post' ) ? pll_get_post( $id, $language ) : 0;
				}
				return $found ? (int) $found : $id;
			case 'wpml':
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				$found = apply_filters( 'wpml_object_id', $id, $type, true, $language );
				return $found ? (int) $found : $id;
		}
		return $id;
	}

	/**
	 * The original of a post, term or menu: its translation in the default language. Rules and
	 * indexes compare originals.
	 *
	 * @param int    $id   Post, term or menu ID.
	 * @param string $type Post type, taxonomy or nav_menu.
	 * @return int
	 */
	public static function original_id( $id, $type ) {
		$default = self::default_language();
		return '' === $default ? (int) $id : self::object_id( $id, $type, $default );
	}

	/**
	 * Whether a post is in the default language, or the site has no languages. Indexes keep
	 * only these; posts without a language count as original.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_original( $post_id ) {
		$default = self::default_language();
		if ( '' === $default ) {
			return true;
		}
		$language = self::post_language( $post_id );
		return '' === $language || $default === $language;
	}

	/**
	 * Polylang keeps one menu per theme location and language (option "polylang", nav_menus):
	 * the menu of the same location in the language, 0 when the menu is in no location.
	 *
	 * @param int    $menu_id  Menu term ID.
	 * @param string $language Language code.
	 * @return int
	 */
	private static function polylang_menu( $menu_id, $language ) {
		$options = get_option( 'polylang' );
		if ( ! is_array( $options ) || empty( $options['nav_menus'] ) || ! is_array( $options['nav_menus'] ) ) {
			return 0;
		}
		// The active theme first, then any other theme the menu was placed in.
		$themes = $options['nav_menus'];
		$theme  = get_stylesheet();
		if ( isset( $themes[ $theme ] ) ) {
			$themes = array( $theme => $themes[ $theme ] ) + $themes;
		}
		foreach ( $themes as $locations ) {
			foreach ( (array) $locations as $by_language ) {
				if ( ! is_array( $by_language ) || ! in_array( $menu_id, array_map( 'intval', $by_language ), true ) ) {
					continue;
				}
				if ( ! empty( $by_language[ $language ] ) ) {
					return (int) $by_language[ $language ];
				}
			}
		}
		return 0;
	}

	/**
	 * A text that the plugin keeps outside posts, in the current language: its translation on
	 * the string translation screen, the text itself when there is none.
	 *
	 * @param string $value Text as saved.
	 * @param string $name  Name of the text on the translation screen (from strings()).
	 * @return string
	 */
	public static function translate( $value, $name ) {
		$value = (string) $value;
		if ( '' === trim( $value ) ) {
			return $value;
		}
		switch ( self::plugin() ) {
			case 'polylang':
				return function_exists( 'pll__' ) ? (string) pll__( $value ) : $value;
			case 'wpml':
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
				return (string) apply_filters( 'wpml_translate_single_string', $value, self::CONTEXT, $name );
		}
		return $value;
	}

	/**
	 * The texts outside posts that modules list: name => array( text, multiline ).
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	public static function strings() {
		/**
		 * Filters the texts that the plugin keeps outside posts, for the string translation
		 * screen of WPML or Polylang. Each module adds its own; the name is unique and stays
		 * the same while the text belongs to the same place (it is the key of the translation
		 * in WPML).
		 *
		 * @param array<string,array{0:string,1:bool}> $strings Name => array( text, multiline ).
		 */
		$strings = apply_filters( 'arnsmesu_multilingual_strings', array() );
		$clean   = array();
		foreach ( (array) $strings as $name => $entry ) {
			$text = is_array( $entry ) ? (string) reset( $entry ) : (string) $entry;
			if ( '' === trim( $text ) ) {
				continue;
			}
			$clean[ (string) $name ] = array( $text, is_array( $entry ) && ! empty( $entry[1] ) );
		}
		ksort( $clean );
		return $clean;
	}

	/**
	 * Registers the texts outside posts (admin_init). Polylang keeps a registration only for the
	 * request, so it gets them on every admin request; WPML stores them, so it gets them again
	 * only when they changed.
	 */
	public static function register_strings() {
		$plugin = self::plugin();
		if ( '' === $plugin ) {
			return;
		}
		$strings = self::strings();

		if ( 'polylang' === $plugin ) {
			if ( ! function_exists( 'pll_register_string' ) ) {
				return;
			}
			foreach ( $strings as $name => $entry ) {
				pll_register_string( $name, $entry[0], self::CONTEXT, $entry[1] );
			}
			return;
		}

		$hash = md5( (string) wp_json_encode( $strings ) );
		if ( get_option( self::WPML_HASH_OPTION ) === $hash ) {
			return;
		}
		foreach ( $strings as $name => $entry ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action.
			do_action( 'wpml_register_single_string', self::CONTEXT, $name, $entry[0] );
		}
		update_option( self::WPML_HASH_OPTION, $hash, false );
	}

	/**
	 * Switches to a language for the rest of the request, when the site has it. Used by AJAX and
	 * REST handlers with the language a script of the plugin sent (request_language()).
	 *
	 * @param string $language Language code.
	 * @return bool Whether the language is now the current one.
	 */
	public static function switch_language( $language ) {
		$language = self::normalize( $language );
		if ( '' === $language || ! in_array( $language, self::languages(), true ) ) {
			return false;
		}
		if ( self::current_language() === $language ) {
			return true;
		}

		switch ( self::plugin() ) {
			case 'polylang':
				$object = self::polylang_language( $language );
				if ( ! $object ) {
					return false;
				}
				PLL()->curlang = $object;
				break;
			case 'wpml':
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action.
				do_action( 'wpml_switch_language', $language );
				break;
		}
		// Texts made with gettext after the switch in the language's locale, when WordPress has
		// it installed and the plugin has not switched it already.
		$locale = self::locale( $language );
		if ( '' !== $locale && get_locale() !== $locale ) {
			switch_to_locale( $locale );
		}
		return self::current_language() === $language;
	}

	/**
	 * The language a script of the plugin sent with an AJAX or REST request (REQUEST_ARG), ''
	 * when none or not a language of the site.
	 *
	 * @param WP_REST_Request|null $request REST request; null for $_REQUEST.
	 * @return string
	 */
	public static function request_language( $request = null ) {
		if ( $request instanceof WP_REST_Request ) {
			$raw = $request->get_param( self::REQUEST_ARG );
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A language code only; it selects which translation is read.
			$raw = isset( $_REQUEST[ self::REQUEST_ARG ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ self::REQUEST_ARG ] ) ) : '';
		}
		$language = self::normalize( is_string( $raw ) ? $raw : '' );
		return '' !== $language && in_array( $language, self::languages(), true ) ? $language : '';
	}

	/**
	 * Switches an AJAX or REST request to the language its script sent, when there is one.
	 *
	 * @param WP_REST_Request|null $request REST request; null for $_REQUEST.
	 */
	public static function use_request_language( $request = null ) {
		$language = self::request_language( $request );
		if ( '' !== $language ) {
			self::switch_language( $language );
		}
	}
}
