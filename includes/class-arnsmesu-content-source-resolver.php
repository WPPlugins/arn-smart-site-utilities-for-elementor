<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Resolve one rendered content source for visibility analysis.
 *
 * Integrations may add an adapter through arnsmesu_analysis_adapters. Each
 * adapter is an array with id, supports (callable) and render (callable).
 */
final class ARNSMESU_Content_Source_Resolver {

	private static $rendering = false;

	/**
	 * FIX (1.1.10): every render path (Elementor, blocks, shortcodes,
	 * third-party adapters) may echo instead of return — Elementor prints the
	 * post CSS while rendering. Analysis runs inside AJAX/REST requests and on
	 * `shutdown` after a JSON response, where that output corrupts the JSON
	 * (Elementor "Server Error" on save). The whole resolution is buffered and
	 * any stray output is discarded; the analysis only uses the returned HTML.
	 */
	public static function resolve( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return self::result( 'none', '', 'none', true );
		}
		$buffer_level = ob_get_level();
		ob_start();
		try {
			return self::resolve_source( $post );
		} finally {
			while ( ob_get_level() > $buffer_level ) { ob_end_clean(); }
		}
	}

	private static function resolve_source( WP_Post $post ) {
		$custom = apply_filters( 'arnsmesu_analysis_adapters', array(), $post );
		foreach ( (array) $custom as $adapter ) {
			if ( ! is_array( $adapter ) || empty( $adapter['id'] ) || ! is_callable( $adapter['supports'] ?? null ) || ! is_callable( $adapter['render'] ?? null ) ) { continue; }
			try {
				if ( ! call_user_func( $adapter['supports'], $post ) ) { continue; }
				$html = call_user_func( $adapter['render'], $post );
				if ( is_string( $html ) && '' !== trim( $html ) ) {
					return self::filtered_result( sanitize_key( $adapter['id'] ), $html, 'custom_adapter', false, $post );
				}
			} catch ( Throwable $error ) {
				// A third-party adapter must never prevent the editor from loading.
			}
		}

		if ( self::is_elementor( $post->ID ) ) {
			$html = self::render_elementor( $post->ID );
			if ( '' !== trim( $html ) ) {
				return self::filtered_result( 'elementor', $html, 'builder_render', false, $post );
			}
			return self::filtered_result( 'elementor', (string) $post->post_content, 'post_content_fallback', true, $post );
		}

		$content = (string) $post->post_content;
		if ( function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			$html = function_exists( 'do_blocks' ) ? do_blocks( $content ) : $content;
			$html = do_shortcode( $html );
			return self::filtered_result( 'gutenberg', $html, 'block_render', false, $post );
		}

		$has_shortcode = preg_match( '/\[[A-Za-z][^\]]*\]/', $content );
		$html = wpautop( do_shortcode( $content ) );
		return self::filtered_result( $has_shortcode ? 'shortcode' : 'classic', $html, $has_shortcode ? 'shortcode_render' : 'post_content', false, $post );
	}

	/**
	 * Many Elementor widgets and dynamic tags read the current post from
	 * `$post`/the main query loop rather than the $post_id argument alone
	 * (e.g. `get_the_ID()`, `have_rows()`-style patterns). Outside a real
	 * front-end request — such as during an admin-side `save_post` — those
	 * globals point at whatever the admin screen left them as, so the
	 * renderer can silently return empty output. Setting up postdata for the
	 * analyzed post before rendering, and restoring the previous state
	 * afterwards, fixes that without touching Elementor internals.
	 */
	private static function render_elementor( $post_id ) {
		if ( self::$rendering || ! class_exists( '\\Elementor\\Plugin' ) ) { return ''; }
		self::$rendering = true;
		global $post;
		$previous_post = $post;
		$html = '';
		try {
			$target = get_post( $post_id );
			if ( $target ) { $post = $target; setup_postdata( $target ); } // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored in finally below.
			$html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post_id, false );
		} catch ( Throwable $error ) {
			$html = '';
		} finally {
			$post = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring the caller's original state.
			if ( $previous_post ) { setup_postdata( $previous_post ); } else { wp_reset_postdata(); }
		}
		self::$rendering = false;
		return is_string( $html ) ? $html : '';
	}

	private static function filtered_result( $id, $html, $strategy, $fallback, $post ) {
		$html = apply_filters( 'arnsmesu_analysis_html', $html, $post, $id );
		return self::result( $id, is_string( $html ) ? $html : '', $strategy, $fallback );
	}

	private static function result( $id, $html, $strategy, $fallback ) {
		return array(
			'id'              => $id,
			'label'           => ucwords( str_replace( array( '-', '_' ), ' ', $id ) ),
			'html'            => $html,
			'render_strategy' => $strategy,
			'fallback_used'   => (bool) $fallback,
			'adapter_version' => 2,
		);
	}

	private static function is_elementor( $post_id ) {
		return '' !== (string) get_post_meta( $post_id, '_elementor_data', true ) || 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true );
	}
}
