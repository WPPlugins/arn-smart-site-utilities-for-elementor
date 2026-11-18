<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Media metadata suggestions. AI requests go through ARN Free AI (Settings → ARN Free AI),
 * the AI connection shared by ARN Free plugins; without a ready connection the suggestion
 * is made from the file name and context.
 */
final class ARNSMESU_AI_Media {

	/**
	 * Result of the AI request behind the last suggestion in this request, for the usage line.
	 *
	 * @var array|null
	 */
	private static $last_result = null;

	/**
	 * Licensed, active ARN WebPix Pro does the media AI work (suggestions, alt text
	 * for new uploads, reversible renames); this plugin then leaves it alone.
	 *
	 * WebPix Pro reports this through the media owner function of its own AI
	 * module. WebPix Free has no such module, so with WebPix Free this plugin keeps
	 * using its own AI connection.
	 *
	 * @return bool
	 */
	public static function webpix_owns_media() {
		return function_exists( 'arn_smart_ai_owner' ) && 'webpix' === arn_smart_ai_owner( 'media' );
	}

	/** WebPix Pro's Media AI screen. */
	public static function webpix_media_url() {
		return admin_url( 'admin.php?page=arn-webpix-media-ai' );
	}

	/**
	 * Whether ARN Free AI can answer media requests of this plugin: set up for images, or
	 * at least for text, and not turned off for this plugin under "AI allowed".
	 *
	 * @return bool
	 */
	public static function ai_ready() {
		return ARN_Free_AI::ready( 'image', 'vendix' ) || ARN_Free_AI::ready( 'text', 'vendix' );
	}

	/**
	 * One sentence about the ARN Free AI connection for the AI Connection tab.
	 *
	 * @return string
	 */
	public static function connection_status() {
		if ( ARN_Free_AI::ready( 'image', 'vendix' ) ) {
			return __( 'AI is set up. Media suggestions send the image and its context to the provider chosen for images.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( ARN_Free_AI::ready( 'text', 'vendix' ) ) {
			return __( 'AI is set up for text, but not for images. Alt text is then only a guess from the file name and context and is never saved automatically. Choose a provider that can read images under Settings → ARN Free AI.', 'arn-smart-site-utilities-for-elementor' );
		}
		// Set up for the site, but this plugin is not allowed to use it.
		if ( ARN_Free_AI::ready( 'image' ) || ARN_Free_AI::ready( 'text' ) ) {
			return __( 'AI is turned off for this plugin under Settings → ARN Free AI. Until it is allowed again, media suggestions come from the file name and context without AI, and new uploads get no automatic alt text.', 'arn-smart-site-utilities-for-elementor' );
		}

		return __( 'AI is not set up yet. Until it is, media suggestions come from the file name and context without AI, and new uploads get no automatic alt text.', 'arn-smart-site-utilities-for-elementor' );
	}

	public static function suggest( $attachment_id ) {
		self::$last_result = null;
		if ( self::webpix_owns_media() ) {
			return new WP_Error( 'arn_ai_media_owner', __( 'ARN WebPix manages media AI on this site. Use WebPix → Media AI.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$attachment = get_post( $attachment_id );
		if ( ! $attachment || 'attachment' !== $attachment->post_type ) { return new WP_Error( 'invalid_attachment', __( 'Invalid media attachment.', 'arn-smart-site-utilities-for-elementor' ) ); }
		$context = self::context( $attachment );
		if ( ! self::ai_ready() ) {
			return self::deterministic( $attachment, $context );
		}

		$mime       = (string) $attachment->post_mime_type;
		$is_image   = 0 === strpos( $mime, 'image/' );
		$image_sent = $is_image && 'image/svg+xml' !== $mime;
		$result     = self::request( $context, $image_sent ? (int) $attachment->ID : 0 );
		if ( $image_sent && is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'arn_free_ai_image_unsupported', 'arn_free_ai_image' ), true ) ) {
			// The provider chosen for images cannot read them, or no copy of the file fits the request:
			// ask for a text-only suggestion, which is marked below as a guess.
			$image_sent = false;
			$result     = self::request( $context, 0 );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		self::$last_result = $result;
		$data              = self::decode_json( $result['content'] );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'invalid_ai_response', __( 'The AI response did not contain valid structured metadata.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$suggestion = self::sanitize_suggestion( $data, $attachment, (string) $result['provider'] );
		// Without the picture the alt text is only a guess: keep it out of automatic saving and say so.
		if ( $is_image && ! $image_sent ) {
			$suggestion['confidence'] = min( (float) $suggestion['confidence'], 0.5 );
			$suggestion['warnings'][] = __( 'The image was not sent to the AI (this provider or model cannot read images, or the file could not be read). Alt text is a guess from the file name and context: check it before saving.', 'arn-smart-site-utilities-for-elementor' );
		}
		return $suggestion;
	}

	/**
	 * Sends one media request through ARN Free AI. With an attachment ID the image goes
	 * with the prompt on the image route; without it only the context is sent as text.
	 *
	 * @param array $context  Media context from context().
	 * @param int   $image_id Attachment ID of the image to send, or 0.
	 * @return array|WP_Error ARN Free AI result.
	 */
	private static function request( $context, $image_id ) {
		$content = array();
		if ( $image_id ) {
			$content[] = array(
				'type'          => 'image',
				'attachment_id' => $image_id,
			);
		}
		$content[] = array(
			'type' => 'text',
			'text' => self::prompt( $context, $image_id > 0 ),
		);

		return ARN_Free_AI::request(
			'vendix',
			'media',
			array(
				array(
					'role'    => 'user',
					'content' => $content,
				),
			),
			array(
				'json'       => true,
				// Reasoning models spend part of the budget before the short JSON answer.
				'max_tokens' => 2048,
				'timeout'    => 45,
			)
		);
	}

	/**
	 * Tokens and cost of the AI request behind the last suggestion, for the AJAX answer;
	 * an empty string when no AI request was made.
	 *
	 * @return string
	 */
	public static function last_usage_line() {
		$result = self::$last_result;
		if ( ! is_array( $result ) || ( null === $result['input_tokens'] && null === $result['output_tokens'] ) ) {
			return '';
		}

		$in   = (int) $result['input_tokens'];
		$out  = (int) $result['output_tokens'];
		$line = sprintf(
			/* translators: 1: total tokens, 2: input tokens, 3: output tokens. */
			__( 'AI used %1$s tokens (%2$s in / %3$s out)', 'arn-smart-site-utilities-for-elementor' ),
			number_format_i18n( $in + $out ),
			number_format_i18n( $in ),
			number_format_i18n( $out )
		);
		if ( ! empty( $result['estimated'] ) ) {
			$line .= ' ' . __( '(estimated)', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( null !== $result['cost'] ) {
			$line .= ' · ≈' . self::format_cost( $result['cost'] );
		}

		return $line;
	}

	/**
	 * This month's AI use of this plugin, from the ARN Free AI usage records.
	 *
	 * @return string
	 */
	public static function month_usage_line() {
		$rows = ARN_Free_AI::usage(
			array(
				'product' => 'vendix',
				'from'    => wp_date( 'Y-m-01' ),
				'to'      => wp_date( 'Y-m-t' ),
				'group'   => 'all',
			)
		);
		if ( ! $rows || ! $rows[0]['requests'] ) {
			return __( 'This plugin has sent no AI requests this month.', 'arn-smart-site-utilities-for-elementor' );
		}

		$row  = $rows[0];
		$line = sprintf(
			/* translators: 1: number of AI requests, 2: tokens. */
			_n( 'This month: %1$s AI request · %2$s tokens', 'This month: %1$s AI requests · %2$s tokens', $row['requests'], 'arn-smart-site-utilities-for-elementor' ),
			number_format_i18n( $row['requests'] ),
			number_format_i18n( $row['input_tokens'] + $row['output_tokens'] )
		);
		if ( $row['priced'] ) {
			$line .= ' · ≈' . self::format_cost( $row['cost'] );
		}

		return $line;
	}

	/**
	 * An estimated cost in US dollars.
	 *
	 * @param float $usd Cost.
	 * @return string
	 */
	private static function format_cost( $usd ) {
		$usd = (float) $usd;
		if ( $usd <= 0 ) {
			return '$0';
		}

		return '$' . number_format_i18n( $usd, $usd < 0.01 ? 4 : 2 );
	}

	private static function context( $attachment ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A user-requested AI suggestion needs a fresh, bounded (maximum three rows) usage sample; both LIKE values are prepared.
		global $wpdb;
		$file = get_attached_file( $attachment->ID );
		$url = wp_get_attachment_url( $attachment->ID );
		$usage = array();
		if ( $url ) {
			$like = '%' . $wpdb->esc_like( $url ) . '%';
			// Only published, public content goes to the AI provider: no private, password-protected,
			// draft or trashed posts, revisions or internal types (notes, changesets).
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_content LIKE %s LIMIT 10", $like ) );
			$builder_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_elementor_data' AND p.post_status = 'publish' AND p.post_password = '' AND m.meta_value LIKE %s LIMIT 10", $like ) );
			$ids = array_filter(
				array_unique( array_map( 'absint', array_merge( $ids, $builder_ids ) ) ),
				function ( $post_id ) {
					$type = get_post_type( $post_id );
					return $type && is_post_type_viewable( $type );
				}
			);
			$ids = array_slice( array_values( $ids ), 0, 3 );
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

	private static function prompt( $context, $has_image = true ) {
		$no_image = $has_image ? '' : "No image is attached: you cannot see the picture. Base the file name and title only on the supplied context. Leave alt_text empty unless the context clearly states what the image shows, and set confidence to 0.4 or lower. ";
		return $no_image . "Create factual WordPress media metadata using only the media and supplied website context. Do not invent brands, people, products, attributes or claims. Use the page language. Filename must be short descriptive kebab-case without extension. Alt text must be one short sentence of at most 125 characters that says what the image shows in context, without listing every detail and without keyword stuffing; use an empty string when the image is decorative. PDF, audio and video files do not receive image alt text. Return JSON only with filename_base, title, alt_text, language, confidence (0-1), warnings (array).\nContext:\n" . wp_json_encode( $context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	private static function decode_json( $value ) {
		$value = trim( (string) $value ); $value = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $value ); $data = json_decode( $value, true );
		if ( is_array( $data ) ) { return $data; }
		if ( preg_match( '/\{.*\}/s', $value, $match ) ) { $data = json_decode( $match[0], true ); }
		return is_array( $data ) ? $data : null;
	}

	private static function sanitize_suggestion( $data, $attachment, $provider ) {
		$is_image = 0 === strpos( (string) $attachment->post_mime_type, 'image/' );
		$out = array(
			'filename_base' => ARNSMESU_Media_Transaction::filename_base( isset( $data['filename_base'] ) && is_scalar( $data['filename_base'] ) ? $data['filename_base'] : $attachment->post_name ),
			'title' => sanitize_text_field( $data['title'] ?? $attachment->post_title ),
			'alt_text' => $is_image ? sanitize_text_field( $data['alt_text'] ?? '' ) : '',
			'language' => sanitize_key( $data['language'] ?? '' ),
			'confidence' => max( 0, min( 1, (float) ( $data['confidence'] ?? 0.5 ) ) ),
			'warnings' => array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $data['warnings'] ?? array() ) ) ) ),
			'provider' => $provider,
		);
		// Screen readers read alt text in full: a long one is usually a list of details, so it is not saved automatically.
		$alt_length = function_exists( 'mb_strlen' ) ? mb_strlen( $out['alt_text'], 'UTF-8' ) : strlen( $out['alt_text'] );
		if ( $alt_length > 150 ) {
			$out['confidence'] = min( $out['confidence'], 0.6 );
			$out['warnings'][] = sprintf( /* translators: %d: number of characters. */ __( 'The alt text is long (%d characters). Aim for about 125: say what the image shows, not every detail.', 'arn-smart-site-utilities-for-elementor' ), $alt_length );
		}
		return $out;
	}

	private static function deterministic( $attachment, $context ) {
		$base = pathinfo( $context['filename'], PATHINFO_FILENAME );
		if ( preg_match( '/^(img|dsc|image|photo|screenshot|scan)[-_ ]?\d*/i', $base ) || self::looks_like_uuid( $base ) ) { $base = $attachment->post_title ?: $context['parent_title']; }
		$base = ARNSMESU_Media_Transaction::filename_base( $base ); if ( ! $base ) { $base = 'media-' . $attachment->ID; }
		return array( 'filename_base' => $base, 'title' => $attachment->post_title ?: ucwords( str_replace( '-', ' ', $base ) ), 'alt_text' => 0 === strpos( $attachment->post_mime_type, 'image/' ) ? (string) $context['alt'] : '', 'language' => sanitize_key( get_locale() ), 'confidence' => 0.4, 'warnings' => array( __( 'Deterministic suggestion: review before applying.', 'arn-smart-site-utilities-for-elementor' ) ), 'provider' => 'none' );
	}

	private static function looks_like_uuid( $value ) { return (bool) preg_match( '/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i', $value ); }
}
