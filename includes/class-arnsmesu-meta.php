<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** SEO, social metadata and per-object overrides. */
final class ARNSMESU_Meta {

	const NONCE_ACTION = 'arnsmesu_save_meta';
	const NONCE_NAME   = 'arnsmesu_meta_nonce';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ) );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'filter_document_title' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'output_meta' ), 2 );
		add_action( 'wp', array( __CLASS__, 'suppress_duplicate_core_meta' ) );
		add_shortcode( 'arnsmesu_answer_summary', array( __CLASS__, 'answer_summary_shortcode' ) );
		add_shortcode( 'arnsmesu_sources', array( __CLASS__, 'sources_shortcode' ) );
	}

	public static function answer_summary_shortcode( $atts ) {
		$post_id = get_the_ID(); if ( ! $post_id ) { return ''; }
		if ( ! self::is_enabled( 'aeo', $post_id ) ) { return ''; }
		$atts = shortcode_atts( array( 'label' => '' ), $atts, 'arnsmesu_answer_summary' );
		$answer = get_post_meta( $post_id, '_arnsmesu_answer_summary', true ) ?: ARNSMESU_Admin::get_settings()['default_answer_summary'];
		if ( ! $answer ) { return ''; }
		return '<aside class="arnsmesu-answer-summary">' . ( $atts['label'] ? '<strong>' . esc_html( $atts['label'] ) . '</strong>' : '' ) . '<p>' . esc_html( $answer ) . '</p></aside>';
	}

	public static function sources_shortcode( $atts ) {
		$post_id = get_the_ID(); if ( ! $post_id ) { return ''; }
		if ( ! self::is_enabled( 'aeo', $post_id ) ) { return ''; }
		$atts = shortcode_atts( array( 'title' => __( 'Sources', 'arn-smart-site-utilities-for-elementor' ) ), $atts, 'arnsmesu_sources' );
		$sources = self::lines( get_post_meta( $post_id, '_arnsmesu_citations', true ), true ); if ( ! $sources ) { return ''; }
		$out = '<section class="arnsmesu-sources"><h2>' . esc_html( $atts['title'] ) . '</h2><ol>'; foreach ( $sources as $source ) { $host = wp_parse_url( $source, PHP_URL_HOST ); $out .= '<li><a href="' . esc_url( $source ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $host ?: $source ) . '</a></li>'; } return $out . '</ol></section>';
	}

	/** WordPress otherwise prints a second canonical and robots tag. */
	public static function suppress_duplicate_core_meta() {
		$post_id = is_singular() ? get_queried_object_id() : 0;
		if ( ! self::should_output( 'seo', $post_id ) ) { return; }
		remove_action( 'wp_head', 'rel_canonical' );
		add_filter( 'wp_robots', '__return_empty_array', 100 );
	}

	public static function add_meta_boxes() {
		if ( ! ARNSMESU_Admin::visibility_engine_enabled() ) { return; }
		foreach ( array_keys( ARNSMESU_Sitemap::eligible_post_types() ) as $post_type ) {
			add_meta_box( 'arnsmesu-seo-meta', __( 'ARN Smart Visibility Engine', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_meta_box' ), $post_type, 'normal', 'high' );
		}
	}

	public static function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		$s      = ARNSMESU_Admin::get_settings();
		$result = ! empty( $s['analysis_enabled'] ) ? ARNSMESU_Content_Analyzer::analyze( $post->ID ) : null;

		echo '<div class="arnsmesu-visibility" data-arnsmesu-visibility-tabs data-arnsmesu-ui-version="' . esc_attr( ARNSMESU_VERSION ) . '" data-post-id="' . esc_attr( $post->ID ) . '">';
		if ( $result ) {
			self::render_analysis_summary( $result );
		} else {
			echo '<section class="arnsmesu-analysis arnsmesu-analysis--disabled"><h3>' . esc_html__( 'Visibility analysis is disabled', 'arn-smart-site-utilities-for-elementor' ) . '</h3><p>' . esc_html__( 'Enable page analysis in ARN Smart settings to display the readiness score and recommendations. All page fields remain available below.', 'arn-smart-site-utilities-for-elementor' ) . '</p></section>';
		}

		if ( ARNSMESU_Sitemap::external_seo_active() ) {
			echo '<div class="notice notice-info inline arnsmesu-visibility__notice"><p>' . esc_html__( 'Another SEO plugin is active. ARN scoring stays available, while duplicate metadata, Schema and sitemap output are automatically suppressed.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		}

		$categories = $result ? $result['categories'] : array();
		$tabs       = array(
			'overview'      => array( 'label' => __( 'Overview', 'arn-smart-site-utilities-for-elementor' ), 'score' => $result ? $result['score'] . '/100' : '' ),
			'detected'      => array( 'label' => __( 'Detected Content', 'arn-smart-site-utilities-for-elementor' ), 'score' => '' ),
			'search-social' => array( 'label' => __( 'Search & Social', 'arn-smart-site-utilities-for-elementor' ), 'score' => self::category_score( $categories, 'seo' ) ),
			'schema'        => array( 'label' => __( 'Schema', 'arn-smart-site-utilities-for-elementor' ), 'score' => self::category_score( $categories, 'technical' ) ),
			'answer'        => array( 'label' => __( 'AEO / GEO / AIO', 'arn-smart-site-utilities-for-elementor' ), 'score' => self::category_score( $categories, 'answers' ) ),
			'trust'         => array( 'label' => __( 'E-E-A-T & Evidence', 'arn-smart-site-utilities-for-elementor' ), 'score' => self::category_score( $categories, 'trust' ) ),
			'page-settings' => array( 'label' => __( 'Page Settings', 'arn-smart-site-utilities-for-elementor' ), 'score' => '' ),
		);

		echo '<div class="arnsmesu-visibility__tabs" role="tablist" aria-label="' . esc_attr__( 'Visibility Engine sections', 'arn-smart-site-utilities-for-elementor' ) . '">';
		foreach ( $tabs as $tab_id => $tab ) {
			$is_active = 'overview' === $tab_id;
			echo '<button type="button" class="arnsmesu-visibility__tab' . ( $is_active ? ' is-active' : '' ) . '" id="arnsmesu-visibility-tab-' . esc_attr( $tab_id ) . '" role="tab" aria-selected="' . ( $is_active ? 'true' : 'false' ) . '" aria-controls="arnsmesu-visibility-panel-' . esc_attr( $tab_id ) . '" tabindex="' . ( $is_active ? '0' : '-1' ) . '" data-arnsmesu-tab="' . esc_attr( $tab_id ) . '"><span>' . esc_html( $tab['label'] ) . '</span>';
			if ( $tab['score'] ) {
				echo '<small>' . esc_html( $tab['score'] ) . '</small>';
			}
			echo '</button>';
		}
		echo '</div>';

		self::panel_start( 'overview' );
		if ( $result ) {
			self::render_analysis_details( $result );
		} else {
			echo '<div class="arnsmesu-visibility__empty"><p>' . esc_html__( 'The analysis summary will appear here after page analysis is enabled and the page is updated.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		}
		self::panel_end();

		self::panel_start( 'detected' );
		if ( $result ) {
			self::render_diagnostics( $result );
		} else {
			echo '<div class="arnsmesu-visibility__empty"><p>' . esc_html__( 'Detected content will appear after analysis is enabled and the page is updated.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		}
		self::panel_end();

		self::panel_start( 'search-social' );
		self::section_heading( __( 'Search and social appearance', 'arn-smart-site-utilities-for-elementor' ), __( 'Define how this page should be understood and presented in search results and social shares.', 'arn-smart-site-utilities-for-elementor' ) );
		self::text_field( $post->ID, '_arnsmesu_focus_keyphrase', __( 'Primary topic / focus phrase', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_secondary_phrases', __( 'Supporting phrases', 'arn-smart-site-utilities-for-elementor' ), __( 'One natural supporting phrase per line. This is a planning aid, not a keyword-stuffing target.', 'arn-smart-site-utilities-for-elementor' ) );
		self::select_field( $post->ID, '_arnsmesu_search_intent', __( 'Page intent', 'arn-smart-site-utilities-for-elementor' ), array( '' => __( 'Not selected', 'arn-smart-site-utilities-for-elementor' ), 'informational' => __( 'Informational / answer', 'arn-smart-site-utilities-for-elementor' ), 'commercial' => __( 'Commercial investigation', 'arn-smart-site-utilities-for-elementor' ), 'transactional' => __( 'Transactional / conversion', 'arn-smart-site-utilities-for-elementor' ), 'navigational' => __( 'Navigational / entity', 'arn-smart-site-utilities-for-elementor' ), 'local' => __( 'Local / service area', 'arn-smart-site-utilities-for-elementor' ) ) );
		self::text_field( $post->ID, '_arnsmesu_meta_title', __( 'SEO title', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_meta_description', __( 'Meta description', 'arn-smart-site-utilities-for-elementor' ) );
		self::url_field( $post->ID, '_arnsmesu_canonical', __( 'Canonical URL', 'arn-smart-site-utilities-for-elementor' ) );
		self::select_field( $post->ID, '_arnsmesu_robots', __( 'Robots', 'arn-smart-site-utilities-for-elementor' ), array( '' => __( 'Use global default', 'arn-smart-site-utilities-for-elementor' ), 'index,follow' => 'index,follow', 'noindex,follow' => 'noindex,follow', 'index,nofollow' => 'index,nofollow', 'noindex,nofollow' => 'noindex,nofollow' ) );
		self::text_field( $post->ID, '_arnsmesu_social_title', __( 'Social title', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_social_description', __( 'Social description', 'arn-smart-site-utilities-for-elementor' ) );
		self::url_field( $post->ID, '_arnsmesu_social_image', __( 'Social image URL', 'arn-smart-site-utilities-for-elementor' ) );
		self::panel_end();

		self::panel_start( 'schema' );
		self::section_heading( __( 'Schema', 'arn-smart-site-utilities-for-elementor' ), __( 'Choose the structured-data identity that accurately matches the visible purpose of this page.', 'arn-smart-site-utilities-for-elementor' ) );
		self::select_field( $post->ID, '_arnsmesu_schema_type', __( 'Primary content type', 'arn-smart-site-utilities-for-elementor' ), array(
			'' => __( 'Automatic', 'arn-smart-site-utilities-for-elementor' ), 'WebPage' => 'WebPage', 'AboutPage' => 'AboutPage', 'ContactPage' => 'ContactPage',
			'CollectionPage' => 'CollectionPage', 'Service' => 'Service', 'Product' => 'Product', 'Article' => 'Article', 'BlogPosting' => 'BlogPosting',
		) );
		self::text_field( $post->ID, '_arnsmesu_schema_name', __( 'Schema name override', 'arn-smart-site-utilities-for-elementor' ) );
		self::text_field( $post->ID, '_arnsmesu_service_type', __( 'Service or product type', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_area_served', __( 'Areas served', 'arn-smart-site-utilities-for-elementor' ), __( 'One place per line.', 'arn-smart-site-utilities-for-elementor' ) );
		self::panel_end();

		self::panel_start( 'answer' );
		self::section_heading( __( 'AEO / GEO / AIO evidence', 'arn-smart-site-utilities-for-elementor' ), __( 'Use factual, page-specific values. These fields support machine understanding; they do not guarantee AI citations.', 'arn-smart-site-utilities-for-elementor' ) );
		self::text_field( $post->ID, '_arnsmesu_primary_entity', __( 'Primary entity', 'arn-smart-site-utilities-for-elementor' ) );
		self::text_field( $post->ID, '_arnsmesu_target_audience', __( 'Target audience', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_answer_summary', __( 'Concise answer summary', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_supporting_topics', __( 'Supporting topics', 'arn-smart-site-utilities-for-elementor' ), __( 'One topic per line.', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_entity_mentions', __( 'Named entities mentioned', 'arn-smart-site-utilities-for-elementor' ), __( 'One person, organization, product or place per line.', 'arn-smart-site-utilities-for-elementor' ) );
		self::panel_end();

		self::panel_start( 'trust' );
		self::section_heading( __( 'E-E-A-T and evidence', 'arn-smart-site-utilities-for-elementor' ), __( 'Document the people, review process and evidence responsible for this page.', 'arn-smart-site-utilities-for-elementor' ) );
		self::text_field( $post->ID, '_arnsmesu_author_name', __( 'Expert author', 'arn-smart-site-utilities-for-elementor' ) );
		self::url_field( $post->ID, '_arnsmesu_author_url', __( 'Author profile URL', 'arn-smart-site-utilities-for-elementor' ) );
		self::text_field( $post->ID, '_arnsmesu_reviewer_name', __( 'Reviewed by', 'arn-smart-site-utilities-for-elementor' ) );
		self::url_field( $post->ID, '_arnsmesu_reviewer_url', __( 'Reviewer profile URL', 'arn-smart-site-utilities-for-elementor' ) );
		self::date_field( $post->ID, '_arnsmesu_last_reviewed', __( 'Last substantively reviewed', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_first_hand_experience', __( 'First-hand experience / methodology', 'arn-smart-site-utilities-for-elementor' ), __( 'Describe the real process, testing, project experience, data or expertise behind this page.', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_citations', __( 'Authoritative source URLs', 'arn-smart-site-utilities-for-elementor' ), __( 'One full URL per line. Only add sources genuinely used by the page.', 'arn-smart-site-utilities-for-elementor' ) );
		self::panel_end();

		self::panel_start( 'page-settings' );
		self::section_heading( __( 'Module overrides', 'arn-smart-site-utilities-for-elementor' ), __( 'Inherit keeps the global setting. Disable prevents only this page from producing that module.', 'arn-smart-site-utilities-for-elementor' ) );
		foreach ( array(
			'_arnsmesu_seo_mode'    => __( 'SEO and social metadata', 'arn-smart-site-utilities-for-elementor' ),
			'_arnsmesu_schema_mode' => __( 'Schema graph', 'arn-smart-site-utilities-for-elementor' ),
			'_arnsmesu_aeo_mode'    => __( 'AEO / GEO entity data', 'arn-smart-site-utilities-for-elementor' ),
		) as $key => $label ) {
			self::select_field( $post->ID, $key, $label, array( '' => __( 'Inherit global setting', 'arn-smart-site-utilities-for-elementor' ), 'enabled' => __( 'Enable on this page', 'arn-smart-site-utilities-for-elementor' ), 'disabled' => __( 'Disable on this page', 'arn-smart-site-utilities-for-elementor' ) ) );
		}
		self::panel_end();
		echo '</div>';
	}

	public static function save( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$text = array( '_arnsmesu_seo_mode', '_arnsmesu_schema_mode', '_arnsmesu_aeo_mode', '_arnsmesu_focus_keyphrase', '_arnsmesu_search_intent', '_arnsmesu_meta_title', '_arnsmesu_social_title', '_arnsmesu_robots', '_arnsmesu_schema_type', '_arnsmesu_schema_name', '_arnsmesu_service_type', '_arnsmesu_author_name', '_arnsmesu_reviewer_name', '_arnsmesu_last_reviewed', '_arnsmesu_primary_entity', '_arnsmesu_target_audience' );
		$areas = array( '_arnsmesu_secondary_phrases', '_arnsmesu_meta_description', '_arnsmesu_social_description', '_arnsmesu_area_served', '_arnsmesu_answer_summary', '_arnsmesu_supporting_topics', '_arnsmesu_entity_mentions', '_arnsmesu_first_hand_experience' );
		$urls  = array( '_arnsmesu_canonical', '_arnsmesu_social_image', '_arnsmesu_author_url', '_arnsmesu_reviewer_url' );
		foreach ( $text as $key ) { self::save_value( $post_id, $key, 'text' ); }
		foreach ( $areas as $key ) { self::save_value( $post_id, $key, 'textarea' ); }
		foreach ( $urls as $key ) { self::save_value( $post_id, $key, 'url' ); }
		$citations = isset( $_POST['_arnsmesu_citations'] ) ? implode( "\n", self::lines( sanitize_textarea_field( wp_unslash( $_POST['_arnsmesu_citations'] ) ), true ) ) : '';
		self::update_or_delete( $post_id, '_arnsmesu_citations', $citations );
		self::enforce_allowed( $post_id, '_arnsmesu_robots', array( '', 'index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow' ) );
		self::enforce_allowed( $post_id, '_arnsmesu_search_intent', array( '', 'informational', 'commercial', 'transactional', 'navigational', 'local' ) );
		self::enforce_allowed( $post_id, '_arnsmesu_schema_type', array( '', 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'Service', 'Product', 'Article', 'BlogPosting' ) );
		foreach ( array( '_arnsmesu_seo_mode', '_arnsmesu_schema_mode', '_arnsmesu_aeo_mode' ) as $mode_key ) { self::enforce_allowed( $post_id, $mode_key, array( '', 'enabled', 'disabled' ) ); }
		$reviewed = get_post_meta( $post_id, '_arnsmesu_last_reviewed', true ); if ( $reviewed && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $reviewed ) ) { delete_post_meta( $post_id, '_arnsmesu_last_reviewed' ); }
	}

	public static function is_enabled( $module, $post_id = 0 ) {
		$s = ARNSMESU_Admin::get_settings();
		$map = array( 'seo' => 'seo_enabled', 'schema' => 'schema_enabled', 'aeo' => 'aeo_geo_enabled' );
		if ( in_array( $module, array( 'seo', 'schema', 'aeo' ), true ) && empty( $s['visibility_engine_enabled'] ) ) { return false; }
		$global = ! empty( $map[ $module ] ) && ! empty( $s[ $map[ $module ] ] );
		if ( $post_id ) {
			$mode = get_post_meta( $post_id, '_arnsmesu_' . $module . '_mode', true );
			if ( 'enabled' === $mode ) { return true; }
			if ( 'disabled' === $mode ) { return false; }
		}
		return $global;
	}

	public static function filter_document_title( $title ) {
		if ( ! is_singular() || ! self::should_output( 'seo', get_queried_object_id() ) ) { return $title; }
		$post_id = get_queried_object_id();
		$custom = get_post_meta( $post_id, '_arnsmesu_meta_title', true );
		if ( $custom ) { return $custom; }
		$template = ARNSMESU_Admin::get_settings()['default_meta_title'];
		return $template ? strtr( $template, array( '%title%' => get_the_title( $post_id ), '%sitename%' => get_bloginfo( 'name' ) ) ) : $title;
	}

	public static function output_meta() {
		if ( ! is_singular() ) { return; }
		$post_id = get_queried_object_id();
		if ( ! self::should_output( 'seo', $post_id ) ) { return; }
		$s = ARNSMESU_Admin::get_settings();
		$title = self::plain_text( get_post_meta( $post_id, '_arnsmesu_meta_title', true ) ?: wp_get_document_title() );
		$description = get_post_meta( $post_id, '_arnsmesu_meta_description', true ) ?: $s['default_meta_description'];
		if ( ! $description ) { $description = self::description( $post_id, 28 ); }
		$description = self::plain_text( $description );
		$canonical = self::canonical_url( $post_id );
		$robots = get_post_meta( $post_id, '_arnsmesu_robots', true ) ?: $s['default_robots'];
		if ( preg_match( '/(?:^|,)index(?:,|$)/', $robots ) && false === strpos( $robots, 'max-image-preview' ) ) { $robots .= ',max-image-preview:large,max-snippet:-1,max-video-preview:-1'; }
		if ( $description ) { self::meta_tag( 'name', 'description', $description ); }
		echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
		self::meta_tag( 'name', 'robots', $robots );
		if ( empty( $s['social_meta_enabled'] ) ) { return; }
		$social_title = get_post_meta( $post_id, '_arnsmesu_social_title', true ) ?: $title;
		$social_description = get_post_meta( $post_id, '_arnsmesu_social_description', true ) ?: $description;
		$image = get_post_meta( $post_id, '_arnsmesu_social_image', true ) ?: get_the_post_thumbnail_url( $post_id, 'full' );
		$image = $image ?: $s['default_social_image'];
		$schema_type = get_post_meta( $post_id, '_arnsmesu_schema_type', true );
		$is_article = is_singular( 'post' ) || in_array( $schema_type, array( 'Article', 'BlogPosting' ), true );
		self::meta_tag( 'property', 'og:type', $is_article ? 'article' : 'website' );
		self::meta_tag( 'property', 'og:title', $social_title ); self::meta_tag( 'property', 'og:description', $social_description ); self::meta_tag( 'property', 'og:url', $canonical ); self::meta_tag( 'property', 'og:site_name', get_bloginfo( 'name' ) ); self::meta_tag( 'property', 'og:locale', str_replace( '-', '_', get_bloginfo( 'language' ) ) );
		if ( $image ) {
			self::meta_tag( 'property', 'og:image', $image );
			$image_id = attachment_url_to_postid( $image ); $meta = $image_id ? wp_get_attachment_metadata( $image_id ) : array();
			if ( ! empty( $meta['width'] ) ) { self::meta_tag( 'property', 'og:image:width', absint( $meta['width'] ) ); }
			if ( ! empty( $meta['height'] ) ) { self::meta_tag( 'property', 'og:image:height', absint( $meta['height'] ) ); }
			$alt = $image_id ? get_post_meta( $image_id, '_wp_attachment_image_alt', true ) : ''; self::meta_tag( 'property', 'og:image:alt', $alt ?: $title );
		}
		if ( $is_article ) {
			self::meta_tag( 'property', 'article:published_time', get_the_date( DATE_W3C, $post_id ) );
			self::meta_tag( 'property', 'article:modified_time', get_the_modified_date( DATE_W3C, $post_id ) );
		}
		self::meta_tag( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' ); self::meta_tag( 'name', 'twitter:title', $social_title ); self::meta_tag( 'name', 'twitter:description', $social_description );
		if ( $image ) { self::meta_tag( 'name', 'twitter:image', $image ); }
		if ( $s['twitter_site'] ) { self::meta_tag( 'name', 'twitter:site', $s['twitter_site'] ); }
	}

	/** Whether an ARN module should produce public output for the current request. */
	public static function should_output( $module, $post_id = 0 ) {
		if ( in_array( $module, array( 'seo', 'schema' ), true ) && ARNSMESU_Sitemap::external_seo_active() ) { return false; }
		$allowed = ! is_admin() && ! is_feed() && ! is_404() && ! is_search() && ! is_archive();
		if ( $allowed && $post_id ) {
			$post = get_post( $post_id );
			$allowed = $post && 'publish' === $post->post_status && 'attachment' !== $post->post_type && ! post_password_required( $post );
		}
		$allowed = $allowed && self::is_enabled( $module, $post_id );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Dynamic hook retains the plugin's established `arnsmesu_` prefix.
		return (bool) apply_filters( 'arnsmesu_should_output_' . $module, $allowed, $post_id );
	}

	/** Canonical URL shared by SEO, social metadata and JSON-LD. */
	public static function canonical_url( $post_id ) {
		$custom = esc_url_raw( get_post_meta( $post_id, '_arnsmesu_canonical', true ) );
		return $custom ?: get_permalink( $post_id );
	}

	/** Safe plain-text description fallback that does not expose protected content. */
	public static function description( $post_id, $words = 35 ) {
		if ( ! $post_id || post_password_required( $post_id ) ) { return ''; }
		$excerpt = get_post_field( 'post_excerpt', $post_id );
		$source = $excerpt ?: get_post_field( 'post_content', $post_id );
		$source = strip_shortcodes( (string) $source );
		return wp_trim_words( self::plain_text( $source ), absint( $words ), '' );
	}

	public static function plain_text( $value ) {
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value, true ) ) );
	}

	public static function lines( $value, $urls_only = false ) {
		$out = array(); foreach ( preg_split( '/\r\n|\r|\n/', (string) $value ) as $line ) { $line = trim( $line ); if ( $urls_only ) { $line = esc_url_raw( $line ); } else { $line = sanitize_text_field( $line ); } if ( $line ) { $out[] = $line; } } return array_values( array_unique( $out ) );
	}

	private static function meta_tag( $attribute, $key, $value ) { if ( '' !== (string) $value ) { echo '<meta ' . esc_attr( $attribute ) . '="' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '">' . "\n"; } }
	// The save() entry point verifies the nonce and edit capability before this helper is called.
	private static function save_value( $post_id, $key, $type ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by save().
		$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save() verifies the nonce; the declared field type determines sanitization below.
		$value = 'url' === $type ? esc_url_raw( $raw ) : ( 'textarea' === $type ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw ) );
		self::update_or_delete( $post_id, $key, $value );
	}
	private static function update_or_delete( $post_id, $key, $value ) { '' === $value ? delete_post_meta( $post_id, $key ) : update_post_meta( $post_id, $key, $value ); }
	private static function enforce_allowed( $post_id, $key, $allowed ) { $value = get_post_meta( $post_id, $key, true ); if ( ! in_array( $value, $allowed, true ) ) { delete_post_meta( $post_id, $key ); } }
	private static function section_heading( $title, $description = '' ) { echo '<header class="arnsmesu-meta-section__header"><h3>' . esc_html( $title ) . '</h3>'; if ( $description ) { echo '<p class="description">' . esc_html( $description ) . '</p>'; } echo '</header>'; }
	private static function render_analysis_summary( $result ) {
		$score = absint( $result['score'] );
		echo '<section class="arnsmesu-analysis" data-arnsmesu-analysis><div class="arnsmesu-analysis__summary"><div class="arnsmesu-analysis__score" style="--score:' . esc_attr( $score ) . '"><span>' . esc_html( $score ) . '</span></div><div><h3>' . esc_html__( 'Visibility Readiness', 'arn-smart-site-utilities-for-elementor' ) . '</h3><p>' . esc_html__( 'A page-specific quality check for search discovery, answer extraction, AI citation readiness and trust. It is guidance, not a ranking guarantee.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div></div><div class="arnsmesu-analysis__categories">';
		foreach ( $result['categories'] as $category ) { echo '<div class="arnsmesu-analysis__category"><strong>' . esc_html( $category['score'] ) . '/' . esc_html( $category['max'] ) . '</strong><small>' . esc_html( $category['label'] ) . '</small></div>'; }
		echo '</div><div class="arnsmesu-analysis__status"><span>' . esc_html__( 'Last analyzed:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . esc_html( isset( $result['updated'] ) ? $result['updated'] : '—' ) . '</span><span>' . esc_html( ! empty( $result['cache_hit'] ) ? __( 'Cached result', 'arn-smart-site-utilities-for-elementor' ) : __( 'Fresh analysis', 'arn-smart-site-utilities-for-elementor' ) ) . '</span><button type="button" class="button" data-arnsmesu-reanalyze>' . esc_html__( 'Reanalyze', 'arn-smart-site-utilities-for-elementor' ) . '</button></div></section>';
	}
	private static function render_analysis_details( $result ) {
		echo '<div class="arnsmesu-analysis-details"><header class="arnsmesu-meta-section__header"><h3>' . esc_html__( 'Recommendations by category', 'arn-smart-site-utilities-for-elementor' ) . '</h3><p class="description">' . esc_html__( 'Open a category to review what is ready and what should be improved before publication.', 'arn-smart-site-utilities-for-elementor' ) . '</p></header>';
		foreach ( $result['categories'] as $category ) { echo '<details><summary>' . esc_html( $category['label'] ) . ' — ' . esc_html( $category['score'] ) . '/' . esc_html( $category['max'] ) . '</summary><ul>'; foreach ( $category['checks'] as $check ) { echo '<li class="arnsmesu-check--' . esc_attr( $check['status'] ) . '">' . esc_html( $check['message'] ) . '</li>'; } echo '</ul></details>'; }
		echo '</div>';
	}
	private static function render_diagnostics( $result ) {
		$stats = isset( $result['stats'] ) && is_array( $result['stats'] ) ? $result['stats'] : array();
		$headings = isset( $stats['headings'] ) && is_array( $stats['headings'] ) ? $stats['headings'] : array();
		$heading_label = array(); foreach ( range( 1, 6 ) as $level ) { $heading_label[] = 'H' . $level . ': ' . absint( isset( $headings[ $level ] ) ? $headings[ $level ] : 0 ); }
		$gaps = ! empty( $stats['hierarchy_gaps'] ) ? implode( ', ', array_map( 'sanitize_text_field', (array) $stats['hierarchy_gaps'] ) ) : __( 'None', 'arn-smart-site-utilities-for-elementor' );
		/* translators: %s: average word count. */
		$average_words = __( '%s words average', 'arn-smart-site-utilities-for-elementor' );
		/* translators: %s: number of images requiring review. */
		$review_count = __( '%s need review', 'arn-smart-site-utilities-for-elementor' );
		/* translators: 1: total links, 2: internal links, 3: external links. */
		$link_counts = __( '%1$s total · %2$s internal · %3$s external', 'arn-smart-site-utilities-for-elementor' );
		$cards = array(
			__( 'Content Source', 'arn-smart-site-utilities-for-elementor' ) => ( isset( $stats['source_label'] ) ? $stats['source_label'] : ( $stats['source'] ?? '—' ) ) . ( ! empty( $stats['fallback_used'] ) ? ' · ' . __( 'Fallback', 'arn-smart-site-utilities-for-elementor' ) : '' ),
			__( 'Word Count', 'arn-smart-site-utilities-for-elementor' ) => absint( $stats['words'] ?? 0 ),
			__( 'Paragraphs', 'arn-smart-site-utilities-for-elementor' ) => absint( $stats['paragraphs'] ?? 0 ) . ' · ' . sprintf( $average_words, (string) ( $stats['average_paragraph_length'] ?? 0 ) ),
			__( 'Sentences', 'arn-smart-site-utilities-for-elementor' ) => absint( $stats['sentences'] ?? 0 ) . ' · ' . sprintf( $average_words, (string) ( $stats['average_sentence_length'] ?? 0 ) ),
			__( 'H1–H6 Counts', 'arn-smart-site-utilities-for-elementor' ) => implode( ' · ', $heading_label ),
			__( 'Hierarchy Warnings', 'arn-smart-site-utilities-for-elementor' ) => $gaps,
			__( 'Images / Missing Alt', 'arn-smart-site-utilities-for-elementor' ) => absint( $stats['images'] ?? 0 ) . ' / ' . absint( $stats['missing_alt'] ?? 0 ) . ' · ' . sprintf( $review_count, absint( $stats['alt_needs_review'] ?? 0 ) ),
			__( 'Links', 'arn-smart-site-utilities-for-elementor' ) => sprintf( $link_counts, absint( $stats['links'] ?? 0 ), absint( $stats['internal_links'] ?? 0 ), absint( $stats['external_links'] ?? 0 ) ),
			__( 'Lists / Tables', 'arn-smart-site-utilities-for-elementor' ) => absint( $stats['lists'] ?? 0 ) . ' / ' . absint( $stats['tables'] ?? 0 ),
			__( 'Last Analyzed', 'arn-smart-site-utilities-for-elementor' ) => isset( $result['updated'] ) ? $result['updated'] : '—',
		);
		echo '<div class="arnsmesu-diagnostics"><header class="arnsmesu-meta-section__header"><h3>' . esc_html__( 'What the system detected', 'arn-smart-site-utilities-for-elementor' ) . '</h3><p class="description">' . esc_html__( 'These values come from rendered page content. Editorial metadata is managed separately in the other tabs.', 'arn-smart-site-utilities-for-elementor' ) . '</p></header><div class="arnsmesu-diagnostics__grid">';
		foreach ( $cards as $label => $value ) { echo '<div class="arnsmesu-diagnostic-card"><small>' . esc_html( $label ) . '</small><strong>' . esc_html( $value ) . '</strong></div>'; }
		echo '</div>';
		self::diagnostic_list( __( 'Heading order', 'arn-smart-site-utilities-for-elementor' ), $stats['heading_order'] ?? array(), 'heading' );
		self::diagnostic_list( __( 'Question headings', 'arn-smart-site-utilities-for-elementor' ), $stats['question_headings'] ?? array(), 'text' );
		self::diagnostic_list( __( 'Detected answer candidates', 'arn-smart-site-utilities-for-elementor' ), $stats['answer_candidates'] ?? array(), 'answer' );
		self::diagnostic_list( __( 'Detected entity candidates', 'arn-smart-site-utilities-for-elementor' ), $stats['detected_entities'] ?? array(), 'text' );
		self::diagnostic_list( __( 'Detected supporting topics', 'arn-smart-site-utilities-for-elementor' ), $stats['detected_topics'] ?? array(), 'text' );
		self::diagnostic_list( __( 'Links needing review', 'arn-smart-site-utilities-for-elementor' ), array_values( array_filter( (array) ( $stats['link_details'] ?? array() ), function( $link ) { return ! empty( $link['generic'] ); } ) ), 'link' );
		echo '</div>';
	}
	private static function diagnostic_list( $title, $items, $type ) {
		if ( empty( $items ) ) { return; }
		echo '<details class="arnsmesu-diagnostic-list"><summary>' . esc_html( $title ) . ' <span>' . esc_html( count( $items ) ) . '</span></summary><ol>';
		foreach ( array_slice( (array) $items, 0, 50 ) as $item ) {
			if ( 'heading' === $type && is_array( $item ) ) { $text = 'H' . absint( $item['level'] ?? 0 ) . ' — ' . ( $item['text'] ?? '' ); }
			elseif ( 'answer' === $type && is_array( $item ) ) { $text = ( $item['question'] ?? '' ) . ' — ' . ( $item['answer'] ?? '' ); }
			elseif ( 'link' === $type && is_array( $item ) ) { $text = ( $item['text'] ?? __( '(empty)', 'arn-smart-site-utilities-for-elementor' ) ) . ' — ' . ( $item['href'] ?? '' ); }
			else { $text = is_scalar( $item ) ? (string) $item : wp_json_encode( $item ); }
			echo '<li>' . esc_html( $text ) . '</li>';
		}
		echo '</ol></details>';
	}
	private static function category_score( $categories, $key ) { return isset( $categories[ $key ] ) ? $categories[ $key ]['score'] . '/' . $categories[ $key ]['max'] : ''; }
	private static function panel_start( $panel_id ) {
		$is_active = 'overview' === $panel_id;
		echo '<section class="arnsmesu-visibility__panel' . ( $is_active ? ' is-active' : '' ) . '" id="arnsmesu-visibility-panel-' . esc_attr( $panel_id ) . '" role="tabpanel" aria-labelledby="arnsmesu-visibility-tab-' . esc_attr( $panel_id ) . '" tabindex="0" data-arnsmesu-panel="' . esc_attr( $panel_id ) . '"' . ( $is_active ? '' : ' hidden' ) . '>';
	}
	private static function panel_end() { echo '</section>'; }
	private static function text_field( $post_id, $key, $label ) { self::input_field( $post_id, $key, $label, 'text' ); }
	private static function url_field( $post_id, $key, $label ) { self::input_field( $post_id, $key, $label, 'url' ); }
	private static function date_field( $post_id, $key, $label ) { self::input_field( $post_id, $key, $label, 'date' ); }
	private static function input_field( $post_id, $key, $label, $type ) { echo '<div class="arnsmesu-meta-field"><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( get_post_meta( $post_id, $key, true ) ) . '"></div>'; }
	private static function textarea_field( $post_id, $key, $label, $help = '' ) { echo '<div class="arnsmesu-meta-field"><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><textarea rows="4" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">' . esc_textarea( get_post_meta( $post_id, $key, true ) ) . '</textarea>'; if ( $help ) { echo '<span class="description">' . esc_html( $help ) . '</span>'; } echo '</div>'; }
	private static function select_field( $post_id, $key, $label, $options ) { $current = get_post_meta( $post_id, $key, true ); echo '<div class="arnsmesu-meta-field"><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><select id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">'; foreach ( $options as $value => $text ) { echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $text ) . '</option>'; } echo '</select></div>'; }
}
