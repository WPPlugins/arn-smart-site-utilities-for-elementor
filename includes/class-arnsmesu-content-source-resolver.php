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

	public static function resolve( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return self::result( 'none', '', 'none', true );
		}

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

	private static function render_elementor( $post_id ) {
		if ( self::$rendering || ! class_exists( '\\Elementor\\Plugin' ) ) { return ''; }
		self::$rendering = true;
		try {
			$html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $post_id, false );
		} catch ( Throwable $error ) {
			$html = '';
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
