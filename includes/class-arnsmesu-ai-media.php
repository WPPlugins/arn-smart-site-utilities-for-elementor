<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Optional BYOK provider layer for media metadata suggestions. */
final class ARNSMESU_AI_Media {

	public static function providers() {
		return array(
			'none'       => __( 'Disabled / deterministic suggestions', 'arn-smart-site-utilities-for-elementor' ),
			'openai'     => 'OpenAI',
			'anthropic'  => 'Anthropic Claude',
			'gemini'     => 'Google Gemini',
			'xai'        => 'xAI Grok',
			'mistral'    => 'Mistral',
			'deepseek'   => 'DeepSeek',
			'compatible' => __( 'OpenAI-compatible / self-hosted', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	public static function suggest( $attachment_id ) {
		$attachment = get_post( $attachment_id );
		if ( ! $attachment || 'attachment' !== $attachment->post_type ) { return new WP_Error( 'invalid_attachment', __( 'Invalid media attachment.', 'arn-smart-site-utilities-for-elementor' ) ); }
		$settings = ARNSMESU_Admin::get_settings();
		$context = self::context( $attachment );
		$engine = isset( $settings['media_ai_engine'] ) ? sanitize_key( $settings['media_ai_engine'] ) : 'wordpress';
		if ( 'wordpress' === $engine ) { return self::suggest_via_core_ai( $attachment, $context ); }
		$provider = isset( $settings['media_ai_provider'] ) ? sanitize_key( $settings['media_ai_provider'] ) : 'none';
		if ( 'none' === $provider ) { return self::deterministic( $attachment, $context ); }
		$key = self::api_key( $provider, $settings );
		if ( ! $key ) { return new WP_Error( 'missing_api_key', __( 'The selected AI provider has no API key.', 'arn-smart-site-utilities-for-elementor' ) ); }
		$prompt = self::prompt( $context );
		$image = self::image_data( $attachment_id );
		$response = self::request( $provider, $key, $prompt, $image, $settings );
		if ( is_wp_error( $response ) ) { return $response; }
		$data = self::decode_json( $response );
		if ( ! is_array( $data ) ) { return new WP_Error( 'invalid_ai_response', __( 'The AI response did not contain valid structured metadata.', 'arn-smart-site-utilities-for-elementor' ) ); }
		return self::sanitize_suggestion( $data, $attachment, $provider );
	}

	/** Default engine: routes through WordPress core's own AI Client (WP 7.0+, Settings > Connectors). */
	private static function suggest_via_core_ai( $attachment, $context ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new WP_Error( 'core_ai_unavailable', __( 'WordPress AI requires WordPress 7.0 or later. Update WordPress, or switch to Vendix AI in Provider & Model settings.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$builder = wp_ai_client_prompt( self::prompt( $context ) );
		if ( is_wp_error( $builder ) ) { return $builder; }
		if ( method_exists( $builder, 'is_supported_for_text_generation' ) && ! $builder->is_supported_for_text_generation() ) {
			return new WP_Error( 'core_ai_not_configured', __( 'No AI provider is connected yet. Connect one under Settings → Connectors, or switch to Vendix AI in Provider & Model settings.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$is_image = 0 === strpos( (string) $attachment->post_mime_type, 'image/' );
		if ( $is_image && 'image/svg+xml' !== $attachment->post_mime_type && method_exists( $builder, 'with_file' ) ) {
			$file_url = wp_get_attachment_url( $attachment->ID );
			if ( $file_url ) { $builder = $builder->with_file( $file_url ); }
		}
		$schema = array(
			'type'       => 'object',
			'properties' => array(
				'filename_base' => array( 'type' => 'string' ),
				'title'         => array( 'type' => 'string' ),
				'alt_text'      => array( 'type' => 'string' ),
				'language'      => array( 'type' => 'string' ),
				'confidence'    => array( 'type' => 'number' ),
				'warnings'      => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
			'required'   => array( 'filename_base', 'title' ),
		);
		$json = $builder->as_json_response( $schema )->generate_text();
		if ( is_wp_error( $json ) ) { return $json; }
		$data = self::decode_json( $json );
		if ( ! is_array( $data ) ) { return new WP_Error( 'invalid_ai_response', __( 'The AI response did not contain valid structured metadata.', 'arn-smart-site-utilities-for-elementor' ) ); }
		return self::sanitize_suggestion( $data, $attachment, 'wordpress' );
	}

	private static function context( $attachment ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A user-requested AI suggestion needs a fresh, bounded (maximum three rows) usage sample; both LIKE values are prepared.
		global $wpdb;
		$file = get_attached_file( $attachment->ID );
		$url = wp_get_attachment_url( $attachment->ID );
		$usage = array();
		if ( $url ) {
			$like = '%' . $wpdb->esc_like( $url ) . '%';
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status NOT IN ('trash','auto-draft') AND post_content LIKE %s LIMIT 3", $like ) );
			$builder_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='_elementor_data' AND meta_value LIKE %s LIMIT 3", $like ) );
			$ids = array_slice( array_values( array_unique( array_merge( $ids, $builder_ids ) ) ), 0, 3 );
			foreach ( $ids as $post_id ) { $usage[] = array( 'title' => get_the_title( $post_id ), 'excerpt' => wp_trim_words( wp_strip_all_tags( get_post_field( 'post_content', $post_id ) ), 45 ) ); }
		}
		$parent_title = $attachment->post_parent ? get_the_title( $attachment->post_parent ) : '';
		$result = array(
			'site_name' => get_bloginfo( 'name' ), 'site_description' => get_bloginfo( 'description' ),
			'filename' => $file ? wp_basename( $file ) : '', 'mime_type' => $attachment->post_mime_type,
			'title' => $attachment->post_title, 'slug' => $attachment->post_name,
			'alt' => (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
			'caption' => $attachment->post_excerpt, 'description' => wp_trim_words( wp_strip_all_tags( $attachment->post_content ), 50 ),
			'parent_title' => $parent_title, 'usage' => $usage, 'language' => get_locale(),
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $result;
	}

	private static function prompt( $context ) {
		return "Create factual WordPress media metadata using only the media and supplied website context. Do not invent brands, people, products, attributes or claims. Use the page language. Filename must be short descriptive kebab-case without extension. Alt text must describe an informative image in context without keyword stuffing; use an empty string when the image is decorative. PDF, audio and video files do not receive image alt text. Return JSON only with filename_base, title, alt_text, language, confidence (0-1), warnings (array).\nContext:\n" . wp_json_encode( $context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	private static function request( $provider, $key, $prompt, $image, $settings ) {
		// phpcs:disable PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- WordPress AI (Settings > Connectors) is the default engine; this direct-provider path only runs when the site owner explicitly opts into "Vendix AI" for WordPress 6.5-6.9 sites or providers the core AI Client does not yet cover.
		$model = trim( (string) ( $settings['media_ai_model'] ?? '' ) );
		if ( '' === $model ) { return new WP_Error( 'missing_model', __( 'Enter the exact model ID for the selected AI provider.', 'arn-smart-site-utilities-for-elementor' ) ); }
		$timeout = 45;
		if ( 'anthropic' === $provider ) {
			$content = array(); if ( $image ) { $content[] = array( 'type' => 'image', 'source' => array( 'type' => 'base64', 'media_type' => $image['mime'], 'data' => $image['base64'] ) ); } $content[] = array( 'type' => 'text', 'text' => $prompt );
			$result = wp_safe_remote_post( 'https://api.anthropic.com/v1/messages', array( 'timeout' => $timeout, 'headers' => array( 'x-api-key' => $key, 'anthropic-version' => '2023-06-01', 'content-type' => 'application/json' ), 'body' => wp_json_encode( array( 'model' => $model, 'max_tokens' => 700, 'messages' => array( array( 'role' => 'user', 'content' => $content ) ) ) ) ) );
			return self::response_text( $result, array( 'content', 0, 'text' ) );
		}
		if ( 'gemini' === $provider ) {
			$parts = array(); if ( $image ) { $parts[] = array( 'inlineData' => array( 'mimeType' => $image['mime'], 'data' => $image['base64'] ) ); } $parts[] = array( 'text' => $prompt );
			$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
			$result = wp_safe_remote_post( $url, array( 'timeout' => $timeout, 'headers' => array( 'content-type' => 'application/json', 'x-goog-api-key' => $key ), 'body' => wp_json_encode( array( 'contents' => array( array( 'role' => 'user', 'parts' => $parts ) ), 'generationConfig' => array( 'responseMimeType' => 'application/json' ) ) ) ) );
			return self::response_text( $result, array( 'candidates', 0, 'content', 'parts', 0, 'text' ) );
		}

		$defaults = array(
			'openai' => array( 'https://api.openai.com/v1/chat/completions', '' ),
			'xai' => array( 'https://api.x.ai/v1/chat/completions', '' ),
			'mistral' => array( 'https://api.mistral.ai/v1/chat/completions', '' ),
			'deepseek' => array( 'https://api.deepseek.com/chat/completions', '' ),
			'compatible' => array( esc_url_raw( $settings['media_ai_endpoint'] ?? '' ), '' ),
		);
		if ( empty( $defaults[ $provider ][0] ) ) { return new WP_Error( 'invalid_endpoint', __( 'The compatible provider endpoint is invalid.', 'arn-smart-site-utilities-for-elementor' ) ); }
		$url = $defaults[ $provider ][0];
		if ( 'compatible' === $provider && ! self::compatible_endpoint_allowed( $url ) ) {
			return new WP_Error( 'unsafe_endpoint', __( 'The compatible provider must use an HTTPS endpoint. Local HTTP endpoints require the arnsmesu_allow_insecure_ai_endpoint filter.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$supports_image = (bool) apply_filters( 'arnsmesu_ai_provider_supports_image', 'deepseek' !== $provider, $provider, $model );
		$content = array( array( 'type' => 'text', 'text' => $prompt ) ); if ( $image && $supports_image ) { $content[] = array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:' . $image['mime'] . ';base64,' . $image['base64'] ) ); }
		$payload = array( 'model' => $model, 'temperature' => 0.2, 'messages' => array( array( 'role' => 'user', 'content' => $content ) ), 'response_format' => array( 'type' => 'json_object' ) );
		$result = wp_safe_remote_post( $url, array( 'timeout' => $timeout, 'headers' => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $payload ) ) );
		$response_text = self::response_text( $result, array( 'choices', 0, 'message', 'content' ) );
		// phpcs:enable PluginCheck.CodeAnalysis.AIProvider.DirectIntegration
		return $response_text;
	}

	private static function response_text( $response, $path ) {
		if ( is_wp_error( $response ) ) { return $response; }
		$code = wp_remote_retrieve_response_code( $response ); $body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $body ) ? wp_json_encode( $body ) : __( 'Provider request failed.', 'arn-smart-site-utilities-for-elementor' );
			$message = function_exists( 'mb_substr' ) ? mb_substr( wp_strip_all_tags( $message ), 0, 500, 'UTF-8' ) : substr( wp_strip_all_tags( $message ), 0, 500 );
			return new WP_Error( 'provider_error', $message, array( 'status' => $code ) );
		}
		$value = $body; foreach ( $path as $key ) { if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) { return new WP_Error( 'provider_format', __( 'Provider returned an unexpected response.', 'arn-smart-site-utilities-for-elementor' ) ); } $value = $value[ $key ]; }
		return is_string( $value ) ? $value : wp_json_encode( $value );
	}

	private static function decode_json( $value ) {
		$value = trim( (string) $value ); $value = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $value ); $data = json_decode( $value, true );
		if ( is_array( $data ) ) { return $data; }
		if ( preg_match( '/\{.*\}/s', $value, $match ) ) { $data = json_decode( $match[0], true ); }
		return is_array( $data ) ? $data : null;
	}

	private static function sanitize_suggestion( $data, $attachment, $provider ) {
		$is_image = 0 === strpos( (string) $attachment->post_mime_type, 'image/' );
		return array(
			'filename_base' => sanitize_title( $data['filename_base'] ?? $attachment->post_name ),
			'title' => sanitize_text_field( $data['title'] ?? $attachment->post_title ),
			'alt_text' => $is_image ? sanitize_text_field( $data['alt_text'] ?? '' ) : '',
			'language' => sanitize_key( $data['language'] ?? '' ),
			'confidence' => max( 0, min( 1, (float) ( $data['confidence'] ?? 0.5 ) ) ),
			'warnings' => array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $data['warnings'] ?? array() ) ) ) ),
			'provider' => $provider,
		);
	}

	private static function deterministic( $attachment, $context ) {
		$base = pathinfo( $context['filename'], PATHINFO_FILENAME );
		if ( preg_match( '/^(img|dsc|image|photo|screenshot|scan)[-_ ]?\d*/i', $base ) || self::looks_like_uuid( $base ) ) { $base = $attachment->post_title ?: $context['parent_title']; }
		$base = sanitize_title( $base ); if ( ! $base ) { $base = 'media-' . $attachment->ID; }
		return array( 'filename_base' => $base, 'title' => $attachment->post_title ?: ucwords( str_replace( '-', ' ', $base ) ), 'alt_text' => 0 === strpos( $attachment->post_mime_type, 'image/' ) ? (string) $context['alt'] : '', 'language' => sanitize_key( get_locale() ), 'confidence' => 0.4, 'warnings' => array( __( 'Deterministic suggestion: review before applying.', 'arn-smart-site-utilities-for-elementor' ) ), 'provider' => 'none' );
	}

	private static function image_data( $attachment_id ) {
		$mime = (string) get_post_mime_type( $attachment_id ); if ( 0 !== strpos( $mime, 'image/' ) || 'image/svg+xml' === $mime ) { return null; }
		$file = get_attached_file( $attachment_id ); if ( ! $file || ! is_readable( $file ) || filesize( $file ) > 6 * MB_IN_BYTES ) { return null; }
		$data = file_get_contents( $file ); if ( false === $data ) { return null; }
		return array( 'mime' => $mime, 'base64' => base64_encode( $data ) );
	}

	private static function api_key( $provider, $settings ) {
		$constants = array( 'openai' => 'ARNSMESU_OPENAI_API_KEY', 'anthropic' => 'ARNSMESU_ANTHROPIC_API_KEY', 'gemini' => 'ARNSMESU_GEMINI_API_KEY', 'xai' => 'ARNSMESU_XAI_API_KEY', 'mistral' => 'ARNSMESU_MISTRAL_API_KEY', 'deepseek' => 'ARNSMESU_DEEPSEEK_API_KEY', 'compatible' => 'ARNSMESU_COMPATIBLE_API_KEY' );
		if ( isset( $constants[ $provider ] ) && defined( $constants[ $provider ] ) ) { return trim( (string) constant( $constants[ $provider ] ) ); }
		return trim( (string) ( $settings[ 'media_' . $provider . '_api_key' ] ?? '' ) );
	}

	private static function compatible_endpoint_allowed( $url ) {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( 'https' === $scheme ) { return true; }
		return (bool) apply_filters( 'arnsmesu_allow_insecure_ai_endpoint', false, $url );
	}

	private static function looks_like_uuid( $value ) { return (bool) preg_match( '/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i', $value ); }
}
