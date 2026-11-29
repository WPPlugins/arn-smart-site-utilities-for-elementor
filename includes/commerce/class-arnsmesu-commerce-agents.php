<?php
/** Free agent abilities: a local catalogue, three basic sections and draft pages only. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Agents {

	public static function init() {
		if ( function_exists( 'arn_free_ai_register_abilities' ) && ! ARNSMESU_Pro_Handover::handles( 'widgets' ) ) {
			arn_free_ai_register_abilities( 'vendix', array( __CLASS__, 'abilities' ) );
		}
	}

	private static function object_schema( array $properties, array $required ) {
		return array(
			'type' => 'object',
			'additionalProperties' => false,
			'properties' => $properties,
			'required' => $required,
		);
	}

	private static function text_schema( $length ) {
		return array( 'type' => 'string', 'maxLength' => $length );
	}

	/** This catalogue belongs to Free and uses only WordPress core blocks. */
	public static function sections() {
		return array(
			'intro' => array( 'title' => __( 'Introduction', 'arn-smart-site-utilities-for-elementor' ), 'category' => 'intro' ),
			'text' => array( 'title' => __( 'Text section', 'arn-smart-site-utilities-for-elementor' ), 'category' => 'text' ),
			'call-to-action' => array( 'title' => __( 'Call to action', 'arn-smart-site-utilities-for-elementor' ), 'category' => 'call-to-action' ),
		);
	}

	public static function abilities() {
		$section = self::object_schema(
			array(
				'id' => self::text_schema( 80 ),
				'title' => self::text_schema( 120 ),
				'category' => self::text_schema( 32 ),
			),
			array( 'id', 'title', 'category' )
		);
		$catalog = self::object_schema(
			array(
				'abilities' => array( 'type' => 'array', 'maxItems' => 100, 'items' => self::text_schema( 48 ) ),
				'section_categories' => array( 'type' => 'array', 'maxItems' => 100, 'items' => self::text_schema( 32 ) ),
				'section_identifier' => array( 'type' => 'string', 'enum' => array( 'slug' ), 'maxLength' => 8 ),
			),
			array( 'abilities', 'section_categories', 'section_identifier' )
		);
		$sections_input = self::object_schema(
			array(
				'category' => array(
					'type' => 'string',
					'maxLength' => 32,
					'enum' => array( '', 'intro', 'text', 'call-to-action' ),
				),
				'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 1000 ),
			),
			array()
		);
		$sections_output = self::object_schema(
			array(
				'items' => array( 'type' => 'array', 'maxItems' => 20, 'items' => $section ),
				'page' => array( 'type' => 'integer', 'minimum' => 1 ),
				'has_more' => array( 'type' => 'boolean' ),
			),
			array( 'items', 'page', 'has_more' )
		);
		$page_input = self::object_schema(
			array(
				'title' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 120 ),
				'sections' => array(
					'type' => 'array',
					'minItems' => 1,
					'maxItems' => 20,
					'items' => array( 'type' => 'string', 'enum' => array_keys( self::sections() ), 'maxLength' => 80 ),
				),
			),
			array( 'title', 'sections' )
		);
		$page_output = self::object_schema(
			array(
				'id' => array( 'type' => 'integer', 'minimum' => 1 ),
				'status' => array( 'type' => 'string', 'enum' => array( 'draft' ), 'maxLength' => 8 ),
				'edit_url' => array( 'type' => 'string', 'format' => 'uri', 'maxLength' => 2000 ),
			),
			array( 'id', 'status', 'edit_url' )
		);
		return array(
			'catalog-read' => array(
				'label' => __( 'Read the Free catalogue', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Lists the available Free abilities and basic WordPress section categories. It exposes no settings, content or customer data.', 'arn-smart-site-utilities-for-elementor' ),
				'family' => 'catalog',
				'mode' => 'read',
				'capability' => 'edit_posts',
				'input_schema' => self::object_schema( array(), array() ),
				'output_schema' => $catalog,
				'permission' => array( __CLASS__, 'can_catalog' ),
				'execute' => array( __CLASS__, 'catalog' ),
			),
			'sections-list' => array(
				'label' => __( 'List Free sections', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Lists the three bundled Free core-block sections with stable text IDs. It never reads private pages or imports outside content.', 'arn-smart-site-utilities-for-elementor' ),
				'family' => 'sections',
				'mode' => 'read',
				'capability' => 'edit_pages',
				'input_schema' => $sections_input,
				'output_schema' => $sections_output,
				'permission' => array( __CLASS__, 'can_sections' ),
				'execute' => array( __CLASS__, 'list_sections' ),
			),
			'page-draft' => array(
				'label' => __( 'Create a Free page draft', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Creates an unpublished page from the selected bundled Free sections. A person reviews and publishes it in WordPress; no existing page is changed.', 'arn-smart-site-utilities-for-elementor' ),
				'family' => 'page',
				'mode' => 'draft',
				'capability' => 'edit_pages',
				'input_schema' => $page_input,
				'output_schema' => $page_output,
				'permission' => array( __CLASS__, 'can_draft_page' ),
				'execute' => array( __CLASS__, 'draft_page' ),
			),
		);
	}

	private static function allowed( $capability, ARN_Free_AI_Ability_Context $context ) {
		if ( ! is_user_logged_in() || ! current_user_can( $capability ) || ARNSMESU_Pro_Handover::handles( 'widgets' ) || 'vendix' !== $context->product() || get_current_user_id() !== $context->user_id() ) {
			return new WP_Error( 'arnsmesu_agent_denied', __( 'This action is not available for this account.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public static function can_catalog( array $input, ARN_Free_AI_Ability_Context $context ) {
		return self::allowed( 'edit_posts', $context );
	}

	public static function can_sections( array $input, ARN_Free_AI_Ability_Context $context ) {
		return self::allowed( 'edit_pages', $context );
	}

	public static function can_draft_page( array $input, ARN_Free_AI_Ability_Context $context ) {
		$allowed = self::can_sections( $input, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$page = get_post_type_object( 'page' );
		return $page && current_user_can( $page->cap->create_posts ) ? true : new WP_Error( 'arnsmesu_agent_denied', __( 'This action is not available for this account.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 403 ) );
	}

	private static function invalid() {
		return new WP_Error( 'arnsmesu_agent_input', __( 'Check the requested action fields.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 400 ) );
	}

	public static function catalog( array $input, ARN_Free_AI_Ability_Context $context ) {
		$allowed = self::can_catalog( $input, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( $input ) {
			return self::invalid();
		}
		return array( 'abilities' => array_keys( self::abilities() ), 'section_categories' => array_keys( self::sections() ), 'section_identifier' => 'slug' );
	}

	public static function list_sections( array $input, ARN_Free_AI_Ability_Context $context ) {
		$allowed = self::can_sections( $input, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$category = $input['category'] ?? '';
		$page = $input['page'] ?? 1;
		if ( array_diff( array_keys( $input ), array( 'category', 'page' ) ) || ! is_string( $category ) || ( '' !== $category && ! isset( self::sections()[ $category ] ) ) || ! is_int( $page ) || $page < 1 || $page > 1000 ) {
			return self::invalid();
		}
		$items = array();
		foreach ( self::sections() as $id => $section ) {
			if ( '' === $category || $category === $section['category'] ) {
				$items[] = array( 'id' => $id, 'title' => sanitize_text_field( mb_substr( $section['title'], 0, 120 ) ), 'category' => $section['category'] );
			}
		}
		return array( 'items' => array_slice( $items, ( $page - 1 ) * 20, 20 ), 'page' => $page, 'has_more' => count( $items ) > $page * 20 );
	}

	/** Input carries IDs only; the saved markup comes entirely from these local core-block presets. */
	private static function section_content( $id ) {
		$texts = array(
			'intro' => array( __( 'Welcome', 'arn-smart-site-utilities-for-elementor' ), __( 'Introduce your business and the people you help.', 'arn-smart-site-utilities-for-elementor' ) ),
			'text' => array( __( 'About this page', 'arn-smart-site-utilities-for-elementor' ), __( 'Replace this sample text with your own information.', 'arn-smart-site-utilities-for-elementor' ) ),
			'call-to-action' => array( __( 'Take the next step', 'arn-smart-site-utilities-for-elementor' ), __( 'Describe how visitors can get in touch or find out more.', 'arn-smart-site-utilities-for-elementor' ) ),
		);
		$heading = '<h2 class="wp-block-heading">' . esc_html( $texts[ $id ][0] ) . '</h2>';
		$paragraph = '<p>' . esc_html( $texts[ $id ][1] ) . '</p>';
		return serialize_blocks(
			array(
				array(
					'blockName' => 'core/heading',
					'attrs' => array(),
					'innerBlocks' => array(),
					'innerHTML' => $heading,
					'innerContent' => array( $heading ),
				),
				array(
					'blockName' => 'core/paragraph',
					'attrs' => array(),
					'innerBlocks' => array(),
					'innerHTML' => $paragraph,
					'innerContent' => array( $paragraph ),
				),
			)
		);
	}

	public static function draft_page( array $input, ARN_Free_AI_Ability_Context $context ) {
		$allowed = self::can_draft_page( $input, $context );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( array_diff( array_keys( $input ), array( 'title', 'sections' ) ) || ! is_string( $input['title'] ?? null ) || mb_strlen( $input['title'] ) > 120 || ! is_array( $input['sections'] ?? null ) || ! $input['sections'] || count( $input['sections'] ) > 20 ) {
			return self::invalid();
		}
		$title = sanitize_text_field( $input['title'] );
		if ( '' === trim( $title ) ) {
			return self::invalid();
		}
		$content = array();
		foreach ( $input['sections'] as $section ) {
			if ( ! is_string( $section ) || ! isset( self::sections()[ $section ] ) ) {
				return self::invalid();
			}
			$content[] = self::section_content( $section );
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type' => 'page',
					'post_status' => 'draft',
					'post_title' => $title,
					'post_content' => implode( "\n", $content ),
					'post_author' => get_current_user_id(),
				)
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return new WP_Error( 'arnsmesu_agent_failed', __( 'The draft could not be created.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 500 ) );
		}
		$context->object( 'post', $id );
		return array( 'id' => (int) $id, 'status' => 'draft', 'edit_url' => admin_url( 'post.php?post=' . (int) $id . '&action=edit' ) );
	}
}
