<?php
/**
 * What the Vendix theme does on the current request, asked in one place.
 *
 * The Vendix theme announces its decisions through its own template functions
 * (inc/template-tags.php and inc/assets.php of the theme). Each answer here is
 * false (or empty) with another theme and with a theme version that does not
 * have the function yet (the plain footer came in theme 1.2.2), so the callers
 * keep their behaviour there. Ask from template_redirect on, when the query is
 * known.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Vendix_Theme {

	/**
	 * Whether the theme header shows only the logo on this request, as on the
	 * plain checkout of the Store site type.
	 *
	 * @return bool
	 */
	public static function header_minimal() {
		return function_exists( 'vendix_theme_header_minimal' ) && vendix_theme_header_minimal();
	}

	/**
	 * Whether the theme footer shows only the footer text on this request (theme
	 * 1.2.2 and later).
	 *
	 * @return bool
	 */
	public static function footer_minimal() {
		return function_exists( 'vendix_theme_footer_minimal' ) && vendix_theme_footer_minimal();
	}

	/**
	 * Whether the theme can draw its own header on this request: it draws its
	 * header and footer, the page shows a header and no Elementor Pro header
	 * replaces it. A Header & Footer layout printed through vendix_theme/location
	 * is not counted.
	 *
	 * @return bool
	 */
	public static function may_draw_header() {
		return function_exists( 'vendix_theme_may_draw_header' ) && vendix_theme_may_draw_header();
	}

	/**
	 * Whether the theme can draw its own footer on this request; the footer
	 * counterpart of may_draw_header().
	 *
	 * @return bool
	 */
	public static function may_draw_footer() {
		return function_exists( 'vendix_theme_may_draw_footer' ) && vendix_theme_may_draw_footer();
	}

	/**
	 * A theme option of this request (Customizer → Vendix, with the site type
	 * defaults), null without the theme.
	 *
	 * @param string $name Option name without the vendix_ prefix.
	 * @return mixed
	 */
	public static function option( $name ) {
		return function_exists( 'vendix_theme_option' ) ? vendix_theme_option( $name ) : null;
	}
}
