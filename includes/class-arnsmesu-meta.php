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
		// The retired answer and source tags are registered by ARNSMESU_Plugin::init_conditional_modules(),
		// also while the Visibility Engine is off.
	}

	/**
	 * WordPress otherwise prints a second canonical tag. The robots directives of
	 * this plugin join the one robots tag WordPress prints (wp_robots()) on every
	 * front-end page instead of replacing it, so the directives of WordPress and
	 * of other plugins stay.
	 */
	public static function suppress_duplicate_core_meta() {
		add_filter( 'wp_robots', array( __CLASS__, 'filter_robots' ), PHP_INT_MAX );
		$post_id = ARNSMESU_HF_Rules::page_id();
		if ( ! self::should_output( 'seo', $post_id ) ) { return; }
		remove_action( 'wp_head', 'rel_canonical' );
	}

	/**
	 * Robots directives of this plugin merged into the robots tag of WordPress. Runs
	 * last on wp_robots, so the directives of WordPress and of other plugins are already in:
	 * - with search engines discouraged (Settings → Reading) every page is noindex,
	 *   nofollow, whatever the robots field of the page or the default robots say;
	 * - search results and 404 pages are never indexed;
	 * - a noindex or nofollow from anyone wins over an index or follow;
	 * - pages this plugin opens to indexing allow large image previews and full snippets.
	 *
	 * @param array $robots Directives collected so far: name => true, or name => value.
	 * @return array
	 */
	public static function filter_robots( $robots ) {
		$robots = is_array( $robots ) ? $robots : array();
		if ( is_admin() || ARNSMESU_Sitemap::external_seo_active() ) {
			return $robots;
		}

		$wanted = self::page_robots();
		foreach ( $wanted as $directive ) {
			$robots[ $directive ] = true;
		}

		if ( ! empty( $robots['noindex'] ) ) {
			unset( $robots['index'] );
		}
		if ( ! empty( $robots['nofollow'] ) ) {
			unset( $robots['follow'] );
		}
		if ( ! empty( $robots['index'] ) && in_array( 'index', $wanted, true ) ) {
			// WordPress adds max-image-preview:large itself on public sites; values set by others stay.
			$robots += array(
				'max-image-preview' => 'large',
				'max-snippet'       => '-1',
				'max-video-preview' => '-1',
			);
		}

		// index/noindex and follow/nofollow lead the tag.
		$ordered = array();
		foreach ( array( 'noindex', 'index', 'nofollow', 'follow' ) as $directive ) {
			if ( isset( $robots[ $directive ] ) ) {
				$ordered[ $directive ] = $robots[ $directive ];
			}
		}
		return $ordered + $robots;
	}

	/**
	 * The robots directives this plugin asks for on this page ('index', 'nofollow' and
	 * the like). A single post, the Posts page and the Shop page take their robots field,
	 * every other page (the home page, post lists, archives, search results, 404) and a
	 * post without the field take the default robots. None where this plugin has no say:
	 * a post with its SEO switched off, a draft or a protected post keeps the robots of WordPress.
	 *
	 * @return string[]
	 */
	private static function page_robots() {
		if ( ! get_option( 'blog_public' ) ) {
			return array( 'noindex', 'nofollow' );
		}

		$value   = '';
		$post_id = ARNSMESU_HF_Rules::page_id();
		if ( $post_id ) {
			if ( ! self::should_output( 'seo', $post_id ) ) {
				return array();
			}
			$value = (string) get_post_meta( $post_id, '_arnsmesu_robots', true );
		} else {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The hook of should_output(), with the plugin's established `arnsmesu_` prefix.
			$allowed = (bool) apply_filters( 'arnsmesu_should_output_seo', self::is_enabled( 'seo' ), 0 );
			if ( ! $allowed ) {
				return array();
			}
		}
		if ( '' === $value ) {
			$value = (string) ARNSMESU_Admin::get_settings()['default_robots'];
		}

		$wanted = array_intersect(
			array_map( 'trim', explode( ',', $value ) ),
			array( 'index', 'noindex', 'follow', 'nofollow' )
		);
		if ( is_search() || is_404() ) {
			$wanted[] = 'noindex';
		}
		return $wanted;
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
		ARNSMESU_Social_Preview::render( $post );
		self::panel_end();

		self::panel_start( 'schema' );
		self::section_heading( __( 'Schema', 'arn-smart-site-utilities-for-elementor' ), __( 'Choose the structured-data identity that accurately matches the visible purpose of this page.', 'arn-smart-site-utilities-for-elementor' ) );
		self::select_field( $post->ID, '_arnsmesu_schema_type', __( 'Primary content type', 'arn-smart-site-utilities-for-elementor' ), array(
			'' => __( 'Automatic', 'arn-smart-site-utilities-for-elementor' ), 'WebPage' => 'WebPage', 'AboutPage' => 'AboutPage', 'ContactPage' => 'ContactPage',
			'CollectionPage' => 'CollectionPage', 'Service' => 'Service', 'Product' => 'Product', 'SoftwareApplication' => 'SoftwareApplication', 'Article' => 'Article', 'BlogPosting' => 'BlogPosting',
		) );
		self::text_field( $post->ID, '_arnsmesu_schema_name', __( 'Schema name override', 'arn-smart-site-utilities-for-elementor' ) );
		self::text_field( $post->ID, '_arnsmesu_service_type', __( 'Service, product or application category', 'arn-smart-site-utilities-for-elementor' ) );
		self::textarea_field( $post->ID, '_arnsmesu_area_served', __( 'Areas served', 'arn-smart-site-utilities-for-elementor' ), __( 'One place per line.', 'arn-smart-site-utilities-for-elementor' ) );
		self::panel_end();

		self::panel_start( 'page-settings' );
		self::section_heading( __( 'Module overrides', 'arn-smart-site-utilities-for-elementor' ), __( 'Inherit keeps the global setting. Disable prevents only this page from producing that module.', 'arn-smart-site-utilities-for-elementor' ) );
		foreach ( array(
			'_arnsmesu_seo_mode'    => __( 'SEO and social metadata', 'arn-smart-site-utilities-for-elementor' ),
			'_arnsmesu_schema_mode' => __( 'Schema graph', 'arn-smart-site-utilities-for-elementor' ),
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
		// Fields for the removed AEO / GEO / AIO and E-E-A-T panels are deliberately not listed here:
		// values saved by earlier versions stay in the database untouched instead of being wiped on the next save.
		$text = array( '_arnsmesu_seo_mode', '_arnsmesu_schema_mode', '_arnsmesu_focus_keyphrase', '_arnsmesu_search_intent', '_arnsmesu_meta_title', '_arnsmesu_social_title', '_arnsmesu_robots', '_arnsmesu_schema_type', '_arnsmesu_schema_name', '_arnsmesu_service_type' );
		$areas = array( '_arnsmesu_secondary_phrases', '_arnsmesu_meta_description', '_arnsmesu_social_description', '_arnsmesu_area_served' );
		$urls  = array( '_arnsmesu_canonical', '_arnsmesu_social_image' );
		// The box sends one text value per field: a request carrying a list anywhere is refused
		// before any field is written (it used to empty some fields, then fail on PHP 8).
		foreach ( array_merge( $text, $areas, $urls ) as $key ) {
			if ( isset( $_POST[ $key ] ) && ! is_string( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the type is checked here.
				return;
			}
		}
		foreach ( $text as $key ) { self::save_value( $post_id, $key, 'text' ); }
		foreach ( $areas as $key ) { self::save_value( $post_id, $key, 'textarea' ); }
		foreach ( $urls as $key ) { self::save_value( $post_id, $key, 'url' ); }
		self::enforce_allowed( $post_id, '_arnsmesu_robots', array( '', 'index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow' ) );
		self::enforce_allowed( $post_id, '_arnsmesu_search_intent', array( '', 'informational', 'commercial', 'transactional', 'navigational', 'local' ) );
		self::enforce_allowed( $post_id, '_arnsmesu_schema_type', array( '', 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'Service', 'Product', 'SoftwareApplication', 'Article', 'BlogPosting' ) );
		foreach ( array( '_arnsmesu_seo_mode', '_arnsmesu_schema_mode' ) as $mode_key ) { self::enforce_allowed( $post_id, $mode_key, array( '', 'enabled', 'disabled' ) ); }
	}

	public static function is_enabled( $module, $post_id = 0 ) {
		$s = ARNSMESU_Admin::get_settings();
		$map = array( 'seo' => 'seo_enabled', 'schema' => 'schema_enabled' );
		if ( ! isset( $map[ $module ] ) ) { return false; }
		if ( empty( $s['visibility_engine_enabled'] ) ) { return false; }
		$global = ! empty( $map[ $module ] ) && ! empty( $s[ $map[ $module ] ] );
		if ( $post_id ) {
			$mode = get_post_meta( $post_id, '_arnsmesu_' . $module . '_mode', true );
			if ( 'enabled' === $mode ) { return true; }
			if ( 'disabled' === $mode ) { return false; }
		}
		return $global;
	}

	/**
	 * The SEO title of the page: its own SEO title, else the default title template. A single
	 * post, the Posts page and the Shop page (ARNSMESU_HF_Rules::page_id()) take it.
	 */
	public static function filter_document_title( $title ) {
		$post_id = ARNSMESU_HF_Rules::page_id();
		if ( ! $post_id || ! self::should_output( 'seo', $post_id ) ) { return $title; }
		$custom = get_post_meta( $post_id, '_arnsmesu_meta_title', true );
		// WordPress prints a pre_get_document_title value as it is, so it is escaped here as core escapes its own title.
		if ( $custom ) { return esc_html( wp_strip_all_tags( (string) $custom ) ); }
		$template = ARNSMESU_Admin::get_settings()['default_meta_title'];
		return $template ? esc_html( self::default_title( $post_id ) ) : $title;
	}

	/**
	 * The title a post prints when its SEO title is empty: the default title template, else
	 * the document title WordPress gives the page ("Title - Site name"; the site name and the
	 * tagline on a static front page). Built from the post, so the social sharing preview of
	 * the edit screen shows the same title as the page.
	 */
	public static function default_title( $post_id ) {
		$template = (string) ARNSMESU_Admin::get_settings()['default_meta_title'];
		if ( '' !== $template ) {
			$excerpt = false !== strpos( $template, '%excerpt%' ) ? self::description( $post_id, 28 ) : '';
			return self::fill_template( $template, get_the_title( $post_id ), $excerpt );
		}
		$front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === (int) $post_id;
		$parts = $front ? array( 'title' => get_bloginfo( 'name', 'display' ), 'tagline' => get_bloginfo( 'description', 'display' ) ) : array( 'title' => get_the_title( $post_id ), 'site' => get_bloginfo( 'name', 'display' ) );
		$parts = apply_filters( 'document_title_parts', $parts ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own title hook.
		$sep   = apply_filters( 'document_title_separator', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own title hook.
		return self::plain_text( implode( " $sep ", array_filter( (array) $parts ) ) );
	}

	/**
	 * The meta description the page prints: its own, else its excerpt, else the default
	 * description. The default of the site is the last fallback, so it is not printed as
	 * the same description on every page. A default description that places %excerpt% is
	 * the template of every page without a description of its own (fill_template()).
	 */
	public static function page_description( $post_id ) {
		$own = get_post_meta( $post_id, '_arnsmesu_meta_description', true );
		if ( $own ) {
			return self::plain_text( $own );
		}
		$default = (string) ARNSMESU_Admin::get_settings()['default_meta_description'];
		$excerpt = self::description( $post_id, 28 );
		if ( '' !== $excerpt && false === strpos( $default, '%excerpt%' ) ) {
			return $excerpt;
		}
		return self::fill_template( $default, get_the_title( $post_id ), $excerpt );
	}

	/**
	 * A title or description template of the SEO settings filled in as plain text: %title% is
	 * the title of the page, %sitename% the name of the site and %excerpt% the text made from
	 * the page (description(): its excerpt, else its text without shortcodes and HTML, nothing
	 * of a members-only text). A separator left at either end by an empty token
	 * ("%excerpt% | %sitename%" of a page without text) is dropped; a template without tokens
	 * is the text as it is written.
	 *
	 * @param string $template Title or description template of the SEO settings.
	 * @param string $title    Title of the page.
	 * @param string $excerpt  Text made from the page.
	 * @return string
	 */
	private static function fill_template( $template, $title, $excerpt ) {
		$template = (string) $template;
		$filled   = strtr(
			$template,
			array(
				'%title%'    => (string) $title,
				'%sitename%' => get_bloginfo( 'name' ),
				'%excerpt%'  => (string) $excerpt,
			)
		);
		if ( $filled === $template ) {
			return self::plain_text( $template );
		}
		return (string) preg_replace( '/^[\s|:,·•\-–—]+|[\s|:,·•\-–—]+$/u', '', self::plain_text( $filled ) );
	}

	public static function output_meta() {
		$post_id = ARNSMESU_HF_Rules::page_id();
		if ( ! $post_id || ! self::should_output( 'seo', $post_id ) ) { return; }
		$s = ARNSMESU_Admin::get_settings();
		$title = self::plain_text( get_post_meta( $post_id, '_arnsmesu_meta_title', true ) ?: wp_get_document_title() );
		$description = self::page_description( $post_id );
		// The Posts page and the Shop page are lists: page 2 and later are their own address.
		$paged = is_singular() ? 0 : (int) get_query_var( 'paged' );
		$canonical = $paged > 1 ? get_pagenum_link( $paged ) : self::canonical_url( $post_id );
		// ARN Contix prints the description and the social tags of the pages it owns; a second set would only duplicate them.
		$contix = ARNSMESU_Social_Preview::contix_owns( $post_id );
		if ( $description && ! $contix ) { self::meta_tag( 'name', 'description', $description ); }
		echo '<link rel="canonical" href="' . esc_url( $canonical ) . '">' . "\n";
		if ( empty( $s['social_meta_enabled'] ) || $contix ) { return; }
		$social_title = get_post_meta( $post_id, '_arnsmesu_social_title', true ) ?: $title;
		$social_description = get_post_meta( $post_id, '_arnsmesu_social_description', true ) ?: $description;
		$image = get_post_meta( $post_id, '_arnsmesu_social_image', true ) ?: get_the_post_thumbnail_url( $post_id, 'full' );
		$image = $image ?: $s['default_social_image'];
		$schema_type = get_post_meta( $post_id, '_arnsmesu_schema_type', true );
		$is_article = is_singular( 'post' ) || in_array( $schema_type, array( 'Article', 'BlogPosting' ), true );
		self::meta_tag( 'property', 'og:type', $is_article ? 'article' : 'website' );
		self::meta_tag( 'property', 'og:title', $social_title ); self::meta_tag( 'property', 'og:description', $social_description ); self::meta_tag( 'property', 'og:url', $canonical ); self::meta_tag( 'property', 'og:site_name', get_bloginfo( 'name' ) ); self::meta_tag( 'property', 'og:locale', str_replace( '-', '_', get_bloginfo( 'language' ) ) );
		// The languages this page is translated into (WPML, Polylang). Their hreflang links are the multilingual plugin's.
		foreach ( self::alternate_locales( $post_id ) as $alternate ) {
			self::meta_tag( 'property', 'og:locale:alternate', $alternate );
		}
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
		// The Shop page is a product archive that is a page of its own: its SEO box applies there.
		$allowed = ! is_admin() && ! is_feed() && ! is_404() && ! is_search() && ( ! is_archive() || ( $post_id && (int) $post_id === ARNSMESU_HF_Rules::page_id() ) );
		if ( $allowed && $post_id ) {
			$post = get_post( $post_id );
			$allowed = $post && 'publish' === $post->post_status && 'attachment' !== $post->post_type && ! post_password_required( $post );
		}
		$allowed = $allowed && self::is_enabled( $module, $post_id );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Dynamic hook retains the plugin's established `arnsmesu_` prefix.
		return (bool) apply_filters( 'arnsmesu_should_output_' . $module, $allowed, $post_id );
	}

	/**
	 * The Open Graph locales of the other languages a post has a published
	 * translation in (VDX-D-03); empty on a single-language site.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	private static function alternate_locales( $post_id ) {
		if ( ! class_exists( 'ARNSMESU_Multilingual' ) ) {
			return array();
		}
		$own     = ARNSMESU_Multilingual::post_language( $post_id );
		$own     = '' !== $own ? $own : ARNSMESU_Multilingual::current_language();
		$type    = (string) get_post_type( $post_id );
		$locales = array();
		foreach ( ARNSMESU_Multilingual::languages() as $language ) {
			if ( $language === $own ) {
				continue;
			}
			$translation = ARNSMESU_Multilingual::object_id( $post_id, $type, $language );
			if ( $translation !== (int) $post_id && 'publish' === get_post_status( $translation ) ) {
				$locales[] = self::og_locale( $language );
			}
		}
		return array_values( array_unique( $locales ) );
	}

	/**
	 * The locale of a language code for Open Graph: the WordPress locale the
	 * multilingual plugin gives the language (ARNSMESU_Multilingual::locale()),
	 * else the code in locale form (pt-br → pt_BR).
	 *
	 * @param string $language Language code.
	 * @return string
	 */
	private static function og_locale( $language ) {
		$locale = ARNSMESU_Multilingual::locale( $language );
		if ( '' !== $locale ) {
			return $locale;
		}
		$parts = explode( '-', $language );
		return isset( $parts[1] ) ? $parts[0] . '_' . strtoupper( $parts[1] ) : $language;
	}

	/** Canonical URL shared by SEO, social metadata and JSON-LD. */
	public static function canonical_url( $post_id ) {
		$custom = esc_url_raw( get_post_meta( $post_id, '_arnsmesu_canonical', true ) );
		if ( $custom ) {
			return $custom;
		}
		// WordPress's own canonical keeps the page of a split post (<!--nextpage-->) and of the
		// comments; it is empty for a post without a public address (Draft Preview Links).
		$canonical = wp_get_canonical_url( $post_id );
		return $canonical ?: get_permalink( $post_id );
	}

	/**
	 * Whether a post is kept for members, so nothing is made from its text: no
	 * meta or JSON-LD description, no notification. Its written excerpt and the
	 * SEO description typed in its box still show.
	 *
	 * Filter arnsmesu/content/is_restricted( bool $restricted, int $post_id ): a
	 * membership gate answers true for the posts it keeps. The Free edition keeps
	 * no post for members, so the default is false; while ARN Smart Vendix runs, its
	 * answer (ARNMRTVNDX_Meta::content_restricted(), with its own filter).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function content_restricted( $post_id ) {
		$post_id    = (int) $post_id;
		$restricted = defined( 'ARNMRTVNDX_VERSION' ) && is_callable( array( 'ARNMRTVNDX_Meta', 'content_restricted' ) ) && ARNMRTVNDX_Meta::content_restricted( $post_id );
		return (bool) apply_filters( 'arnsmesu/content/is_restricted', $restricted, $post_id );
	}

	/** Safe plain-text description fallback that does not expose protected content. */
	public static function description( $post_id, $words = 35 ) {
		if ( ! $post_id || post_password_required( $post_id ) ) { return ''; }
		$excerpt = get_post_field( 'post_excerpt', $post_id );
		// A members-only post gives only its own excerpt, never one made from its text.
		if ( $excerpt || self::content_restricted( $post_id ) ) {
			$source = $excerpt;
		} else {
			$source = self::strip_structural_markup( get_post_field( 'post_content', $post_id ) );
		}
		$source = strip_shortcodes( (string) $source );
		// A space after every block end, so the last word of a heading never glues to the first word of the next paragraph.
		$source = preg_replace( '#</(?:p|h[1-6]|li|div|section|article|blockquote|figcaption|td|th|tr|dd|dt)>|<br\s*/?>#i', '$0 ', $source );
		return wp_trim_words( self::plain_text( $source ), absint( $words ), '' );
	}

	/**
	 * Remove navigation, header, footer and breadcrumb markup before an excerpt
	 * is derived from raw post content. Builders that mirror the full rendered
	 * page into post_content (for feed/API compatibility) otherwise leak
	 * breadcrumb text ("Home/Site Name ...") into the start of the fallback
	 * meta description, ahead of the actual page copy.
	 */
	private static function strip_structural_markup( $html ) {
		$html = (string) $html;
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) { return $html; }
		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded = $document->loadHTML( '<?xml encoding="utf-8" ?><div id="arnsmesu-desc-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors(); libxml_use_internal_errors( $previous );
		if ( ! $loaded ) { return $html; }
		$xpath = new DOMXPath( $document );
		$discard = '//nav|//header|//footer|//*[contains(concat(" ",normalize-space(@class)," ")," breadcrumb ")]|//*[contains(concat(" ",normalize-space(@class)," ")," breadcrumbs ")]|//*[@aria-label="Breadcrumb" or @aria-label="breadcrumb"]|//*[@itemtype="https://schema.org/BreadcrumbList"]';
		$nodes = $xpath->query( $discard );
		if ( $nodes ) { foreach ( iterator_to_array( $nodes ) as $node ) { if ( $node->parentNode ) { $node->parentNode->removeChild( $node ); } } }
		$root = $document->getElementById( 'arnsmesu-desc-root' );
		return $root ? $document->saveHTML( $root ) : $html;
	}

	public static function plain_text( $value ) {
		return trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value, true ) ) );
	}

	public static function lines( $value, $urls_only = false ) {
		$out = array(); foreach ( preg_split( '/\r\n|\r|\n/', (string) $value ) as $line ) { $line = trim( $line ); if ( $urls_only ) { $line = esc_url_raw( $line ); } else { $line = ARNSMESU_Admin::clean_text( $line ); } if ( $line ) { $out[] = $line; } } return array_values( array_unique( $out ) );
	}

	private static function meta_tag( $attribute, $key, $value ) { if ( '' !== (string) $value ) { echo '<meta ' . esc_attr( $attribute ) . '="' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '">' . "\n"; } }
	// The save() entry point verifies the nonce and edit capability before this helper is called.
	private static function save_value( $post_id, $key, $type ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by save().
		$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save() verifies the nonce; the declared field type determines sanitization below.
		$value = 'url' === $type ? esc_url_raw( $raw ) : ARNSMESU_Admin::clean_text( $raw, 'textarea' === $type );
		self::update_or_delete( $post_id, $key, $value );
	}
	// update_post_meta() unslashes the value: wp_slash() keeps a backslash the field holds.
	private static function update_or_delete( $post_id, $key, $value ) { '' === $value ? delete_post_meta( $post_id, $key ) : update_post_meta( $post_id, $key, wp_slash( $value ) ); }
	private static function enforce_allowed( $post_id, $key, $allowed ) { $value = get_post_meta( $post_id, $key, true ); if ( ! in_array( $value, $allowed, true ) ) { delete_post_meta( $post_id, $key ); } }
	private static function section_heading( $title, $description = '' ) { echo '<header class="arnsmesu-meta-section__header"><h3>' . esc_html( $title ) . '</h3>'; if ( $description ) { echo '<p class="description">' . esc_html( $description ) . '</p>'; } echo '</header>'; }
	private static function render_analysis_summary( $result ) {
		$score = absint( $result['score'] );
		echo '<section class="arnsmesu-analysis" data-arnsmesu-analysis><div class="arnsmesu-analysis__summary"><div class="arnsmesu-analysis__score" style="--score:' . esc_attr( $score ) . '"><span>' . esc_html( $score ) . '</span></div><div><h3>' . esc_html__( 'Visibility Readiness', 'arn-smart-site-utilities-for-elementor' ) . '</h3><p>' . esc_html__( 'A page-specific quality check for search relevance, technical discoverability and content experience. It is guidance, not a ranking guarantee.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div></div><div class="arnsmesu-analysis__categories">';
		foreach ( $result['categories'] as $category ) { echo '<div class="arnsmesu-analysis__category"><strong>' . esc_html( self::category_points( $category ) ) . '</strong><small>' . esc_html( $category['label'] ) . '</small></div>'; }
		echo '</div><div class="arnsmesu-analysis__status"><span>' . esc_html__( 'Last analyzed:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . esc_html( isset( $result['updated'] ) ? $result['updated'] : '—' ) . '</span><span>' . esc_html( ! empty( $result['cache_hit'] ) ? __( 'Cached result', 'arn-smart-site-utilities-for-elementor' ) : __( 'Fresh analysis', 'arn-smart-site-utilities-for-elementor' ) ) . '</span><button type="button" class="button" data-arnsmesu-reanalyze>' . esc_html__( 'Reanalyze', 'arn-smart-site-utilities-for-elementor' ) . '</button></div></section>';
	}
	private static function render_analysis_details( $result ) {
		echo '<div class="arnsmesu-analysis-details"><header class="arnsmesu-meta-section__header"><h3>' . esc_html__( 'Recommendations by category', 'arn-smart-site-utilities-for-elementor' ) . '</h3><p class="description">' . esc_html__( 'Open a category to review what is ready and what should be improved before publication.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		// The page profile the score is judged by; a result stored before it has none.
		$profiles = array(
			'article' => __( 'Article', 'arn-smart-site-utilities-for-elementor' ),
			'listing' => __( 'Product or listing', 'arn-smart-site-utilities-for-elementor' ),
			'contact' => __( 'Contact or utility page', 'arn-smart-site-utilities-for-elementor' ),
		);
		if ( isset( $result['profile'], $profiles[ $result['profile'] ] ) ) {
			/* translators: %s: page type, such as "Product or listing". */
			echo '<p class="description">' . esc_html( sprintf( __( 'Judged as: %s. Checks that do not fit this page type are left out of the score.', 'arn-smart-site-utilities-for-elementor' ), $profiles[ $result['profile'] ] ) ) . '</p>';
		}
		echo '</header>';
		/* translators: %s: what the check looks at. */
		$not_applicable = __( 'Not applicable to this page type: %s', 'arn-smart-site-utilities-for-elementor' );
		/* translators: %s: what the check looks at. */
		$unmeasured = __( 'Could not be measured on this page: %s', 'arn-smart-site-utilities-for-elementor' );
		foreach ( $result['categories'] as $category ) {
			echo '<details><summary>' . esc_html( $category['label'] ) . ' — ' . esc_html( self::category_points( $category ) ) . '</summary><ul>';
			foreach ( $category['checks'] as $check ) {
				$message = 'na' === $check['status'] ? sprintf( $not_applicable, $check['message'] ) : ( 'unmeasured' === $check['status'] ? sprintf( $unmeasured, $check['message'] ) : $check['message'] );
				echo '<li class="arnsmesu-check--' . esc_attr( $check['status'] ) . '">' . esc_html( $message ) . '</li>';
			}
			echo '</ul></details>';
		}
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
		self::diagnostic_list( __( 'Links needing review', 'arn-smart-site-utilities-for-elementor' ), array_values( array_filter( (array) ( $stats['link_details'] ?? array() ), function( $link ) { return ! empty( $link['generic'] ); } ) ), 'link' );
		echo '</div>';
	}
	private static function diagnostic_list( $title, $items, $type ) {
		if ( empty( $items ) ) { return; }
		echo '<details class="arnsmesu-diagnostic-list"><summary>' . esc_html( $title ) . ' <span>' . esc_html( count( $items ) ) . '</span></summary><ol>';
		foreach ( array_slice( (array) $items, 0, 50 ) as $item ) {
			if ( 'heading' === $type && is_array( $item ) ) { $text = 'H' . absint( $item['level'] ?? 0 ) . ' — ' . ( $item['text'] ?? '' ); }
			elseif ( 'link' === $type && is_array( $item ) ) { $text = ( $item['text'] ?? __( '(empty)', 'arn-smart-site-utilities-for-elementor' ) ) . ' — ' . ( $item['href'] ?? '' ); }
			else { $text = is_scalar( $item ) ? (string) $item : wp_json_encode( $item ); }
			echo '<li>' . esc_html( $text ) . '</li>';
		}
		echo '</ol></details>';
	}
	private static function category_score( $categories, $key ) { return isset( $categories[ $key ] ) ? self::category_points( $categories[ $key ] ) : ''; }
	/**
	 * "score/max" of a category in whole points, as the site's language writes numbers (VDX-P-281).
	 * The analysis keeps one decimal; once a check that does not apply leaves the category, its
	 * maximum has one too (25.4/31.5). Only the screen rounds: the stored result is unchanged.
	 */
	private static function category_points( $category ) {
		return number_format_i18n( round( (float) $category['score'] ) ) . '/' . number_format_i18n( round( (float) $category['max'] ) );
	}
	private static function panel_start( $panel_id ) {
		$is_active = 'overview' === $panel_id;
		echo '<section class="arnsmesu-visibility__panel' . ( $is_active ? ' is-active' : '' ) . '" id="arnsmesu-visibility-panel-' . esc_attr( $panel_id ) . '" role="tabpanel" aria-labelledby="arnsmesu-visibility-tab-' . esc_attr( $panel_id ) . '" tabindex="0" data-arnsmesu-panel="' . esc_attr( $panel_id ) . '"' . ( $is_active ? '' : ' hidden' ) . '>';
	}
	private static function panel_end() { echo '</section>'; }
	private static function text_field( $post_id, $key, $label ) { self::input_field( $post_id, $key, $label, 'text' ); }
	private static function url_field( $post_id, $key, $label ) { self::input_field( $post_id, $key, $label, 'url' ); }
	private static function input_field( $post_id, $key, $label, $type ) { echo '<div class="arnsmesu-meta-field"><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( get_post_meta( $post_id, $key, true ) ) . '"></div>'; }
	private static function textarea_field( $post_id, $key, $label, $help = '' ) { echo '<div class="arnsmesu-meta-field"><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><textarea rows="4" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">' . esc_textarea( get_post_meta( $post_id, $key, true ) ) . '</textarea>'; if ( $help ) { echo '<span class="description">' . esc_html( $help ) . '</span>'; } echo '</div>'; }
	private static function select_field( $post_id, $key, $label, $options ) { $current = get_post_meta( $post_id, $key, true ); echo '<div class="arnsmesu-meta-field"><label for="' . esc_attr( $key ) . '"><strong>' . esc_html( $label ) . '</strong></label><select id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">'; foreach ( $options as $value => $text ) { echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $text ) . '</option>'; } echo '</select></div>'; }
}
