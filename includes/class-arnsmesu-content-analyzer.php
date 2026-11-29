<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Evidence-based visibility analyzer backed by one rendered semantic snapshot. */
final class ARNSMESU_Content_Analyzer {
	const SCORE_META       = '_arnsmesu_readiness_score';
	const RESULT_META      = '_arnsmesu_readiness_result';
	const HASH_META        = '_arnsmesu_readiness_hash';
	const SNAPSHOT_VERSION = 2;
	const RULESET_VERSION  = 5;

	/** The page profiles a page is judged by (profile()). */
	const PROFILES = array( 'article', 'listing', 'contact' );

	private static $pending = array();
	private static $flush_registered = false;

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'refresh_on_save' ), 90, 2 );
		add_action( 'elementor/editor/after_save', array( __CLASS__, 'refresh_after_elementor_save' ), 90, 2 );
		add_action( 'admin_init', array( __CLASS__, 'register_columns' ) );
		add_action( 'wp_ajax_arnsmesu_reanalyze', array( __CLASS__, 'ajax_reanalyze' ) );
	}

	public static function register_columns() {
		$s = ARNSMESU_Admin::get_settings();
		if ( empty( $s['visibility_engine_enabled'] ) || empty( $s['analysis_enabled'] ) ) { return; }
		foreach ( array_keys( ARNSMESU_Sitemap::eligible_post_types() ) as $post_type ) {
			$columns_hook = 'page' === $post_type ? 'manage_pages_columns' : 'manage_' . $post_type . '_posts_columns';
			$column_hook  = 'page' === $post_type ? 'manage_pages_custom_column' : 'manage_' . $post_type . '_posts_custom_column';
			add_filter( $columns_hook, array( __CLASS__, 'add_score_column' ) );
			add_action( $column_hook, array( __CLASS__, 'render_score_column' ), 10, 2 );
		}
	}

	public static function add_score_column( $columns ) { $columns['arnsmesu_readiness'] = __( 'ARN Visibility', 'arn-smart-site-utilities-for-elementor' ); return $columns; }

	public static function render_score_column( $column, $post_id ) {
		if ( 'arnsmesu_readiness' !== $column ) { return; }
		$score = get_post_meta( $post_id, self::SCORE_META, true );
		if ( '' === (string) $score ) { echo '<span aria-label="' . esc_attr__( 'Not analyzed', 'arn-smart-site-utilities-for-elementor' ) . '">—</span>'; return; }
		$score  = absint( $score );
		$status = $score >= 80 ? 'good' : ( $score >= 55 ? 'fair' : 'weak' );
		echo '<span class="arnsmesu-score-pill arnsmesu-score-pill--' . esc_attr( $status ) . '">' . esc_html( $score ) . '/100</span>';
	}

	public static function refresh_on_save( $post_id, $post ) { if ( self::can_analyze( $post_id, $post ) ) { self::queue( $post_id ); } }
	public static function refresh_after_elementor_save( $post_id, $editor_data = array() ) { $post = get_post( $post_id ); if ( self::can_analyze( $post_id, $post ) ) { self::queue( $post_id ); } }

	private static function queue( $post_id ) {
		self::$pending[ absint( $post_id ) ] = true;
		if ( self::$flush_registered ) { return; }
		self::$flush_registered = true;
		add_action( 'shutdown', array( __CLASS__, 'flush_queue' ), 5 );
	}

	public static function flush_queue() { $ids = array_keys( self::$pending ); self::$pending = array(); foreach ( $ids as $post_id ) { self::analyze( $post_id, false ); } }

	public static function ajax_reanalyze() {
		check_ajax_referer( 'arnsmesu_reanalyze', 'nonce' );
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) { wp_send_json_error( array( 'message' => __( 'You cannot analyze this content.', 'arn-smart-site-utilities-for-elementor' ) ), 403 ); }
		$post = get_post( $post_id );
		if ( ! self::can_analyze( $post_id, $post ) ) { wp_send_json_error( array( 'message' => __( 'This content cannot be analyzed.', 'arn-smart-site-utilities-for-elementor' ) ), 400 ); }
		wp_send_json_success( array( 'result' => self::analyze( $post_id, true ) ) );
	}

	/** Only posts with a page of their own: admin notes, layouts, Customizer changesets and the like are not scored (118-FREE-19). */
	private static function can_analyze( $post_id, $post ) {
		$s = ARNSMESU_Admin::get_settings();
		return ! empty( $s['visibility_engine_enabled'] ) && ! empty( $s['analysis_enabled'] ) && ! wp_is_post_revision( $post_id ) && ! wp_is_post_autosave( $post_id ) && $post instanceof WP_Post && 'auto-draft' !== $post->post_status && is_post_type_viewable( $post->post_type );
	}

	public static function analyze( $post_id, $force = false ) {
		if ( ! ARNSMESU_Admin::visibility_engine_enabled() ) { return self::empty_result(); }
		$post = get_post( $post_id ); if ( ! $post ) { return self::empty_result(); }
		$started = microtime( true );
		$view = self::snapshot( $post );
		$profile = self::profile( $post );
		$hash = self::content_hash( $post, $view, $profile );
		$stored_hash = (string) get_post_meta( $post_id, self::HASH_META, true );
		if ( ! $force && $stored_hash && hash_equals( $stored_hash, $hash ) ) {
			$cached = get_post_meta( $post_id, self::RESULT_META, true );
			if ( is_array( $cached ) && isset( $cached['score'], $cached['categories'], $cached['stats'] ) ) { $cached['cache_hit'] = true; return $cached; }
		}

		$s = ARNSMESU_Admin::get_settings(); $text = $view['text']; $word_count = count( self::words( $text ) );
		$title = ARNSMESU_Meta::plain_text( get_post_meta( $post_id, '_arnsmesu_meta_title', true ) ?: get_the_title( $post_id ) );
		$description = ARNSMESU_Meta::plain_text( get_post_meta( $post_id, '_arnsmesu_meta_description', true ) ?: ARNSMESU_Meta::description( $post_id, 30 ) );
		$focus = ARNSMESU_Meta::plain_text( get_post_meta( $post_id, '_arnsmesu_focus_keyphrase', true ) );
		$intent = get_post_meta( $post_id, '_arnsmesu_search_intent', true ); $robots = get_post_meta( $post_id, '_arnsmesu_robots', true ) ?: $s['default_robots'];
		$canonical = ARNSMESU_Meta::canonical_url( $post_id );
		$secondary = ARNSMESU_Meta::lines( get_post_meta( $post_id, '_arnsmesu_secondary_phrases', true ) );
		$title_length = self::length( $title ); $description_length = self::length( $description );
		$sentences = self::sentences( $text ); $avg_sentence = $sentences ? $word_count / count( $sentences ) : $word_count; $subheading_count = array_sum( $view['headings'] ) - $view['headings'][1];

		$categories = array(
			'seo' => array( 'label' => __( 'Search Relevance', 'arn-smart-site-utilities-for-elementor' ), 'max' => 25, 'score' => 0, 'checks' => array() ),
			'technical' => array( 'label' => __( 'Technical Discoverability', 'arn-smart-site-utilities-for-elementor' ), 'max' => 20, 'score' => 0, 'checks' => array() ),
			'experience' => array( 'label' => __( 'Content Experience', 'arn-smart-site-utilities-for-elementor' ), 'max' => 15, 'score' => 0, 'checks' => array() ),
		);
		$declared = array_map( function( $category ) { return $category['max']; }, $categories );
		// Words a page needs for substance (full, partial): fewer on a product or listing page, none asked of a contact page.
		$substance = array( 'article' => array( 350, 180 ), 'listing' => array( 120, 60 ) );

		self::check( $categories['seo'], 5, $title_length >= 30 && $title_length <= 65, $title_length > 0, __( 'SEO title is descriptive and concise.', 'arn-smart-site-utilities-for-elementor' ), __( 'Write a clear, page-specific SEO title; displayed length varies by search context.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['seo'], 4, $description_length >= 90 && $description_length <= 180, $description_length > 50, __( 'Meta description is useful and page-specific.', 'arn-smart-site-utilities-for-elementor' ), __( 'Write a useful page-specific meta description rather than a repeated template.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['seo'], 4, $focus && self::contains( $title, $focus ), (bool) $focus, __( 'Primary topic appears naturally in the title.', 'arn-smart-site-utilities-for-elementor' ), __( 'Define a primary topic and reflect it naturally in the title.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['seo'], 4, $focus && self::contains( $text, $focus ), (bool) $focus, __( 'Primary topic is supported by visible content.', 'arn-smart-site-utilities-for-elementor' ), __( 'Use the primary topic naturally in visible content.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['seo'], 3, (bool) $intent, false, __( 'Search intent is defined.', 'arn-smart-site-utilities-for-elementor' ), __( 'Choose page intent so content can be evaluated in context.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['seo'], 3, count( $secondary ) >= 2, count( $secondary ) >= 1, __( 'Supporting topics provide semantic breadth.', 'arn-smart-site-utilities-for-elementor' ), __( 'Add supporting phrases or topics without keyword stuffing.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['seo'], 2, 0 === $view['generic_links'], $view['links'] > 0, __( 'Link text is descriptive.', 'arn-smart-site-utilities-for-elementor' ), __( 'Replace empty or generic link text with descriptive anchors.', 'arn-smart-site-utilities-for-elementor' ) );

		self::check( $categories['technical'], 4, false === strpos( $robots, 'noindex' ) && 'publish' === $post->post_status, false === strpos( $robots, 'noindex' ), __( 'Page is indexable and published.', 'arn-smart-site-utilities-for-elementor' ), __( 'Review robots and publication status before expecting discovery.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['technical'], 2, $canonical && self::same_host( $canonical, home_url( '/' ) ), (bool) $canonical, __( 'Canonical URL is present and belongs to this site.', 'arn-smart-site-utilities-for-elementor' ), __( 'Set a valid canonical URL on the intended domain.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['technical'], 3, 1 === $view['headings'][1], $view['headings'][1] <= 1, __( 'The page has exactly one clear H1.', 'arn-smart-site-utilities-for-elementor' ), __( 'Use exactly one descriptive H1.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['technical'], 2, empty( $view['hierarchy_gaps'] ) && $subheading_count > 0, $subheading_count > 0, __( 'The H1–H6 hierarchy is logical.', 'arn-smart-site-utilities-for-elementor' ), __( 'Some heading levels are skipped in the H1–H6 order (often intentional, e.g. a styled eyebrow or label heading). A clean hierarchy is worth tidying up when practical, but this rarely affects rankings on its own — it does not need to block publishing.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['technical'], 4, 0 === $view['missing_alt'] && 0 === $view['alt_needs_review'], $view['images'] > 0 && 0 === $view['missing_alt'], __( 'Informative images have useful alternative text.', 'arn-smart-site-utilities-for-elementor' ), __( 'Review informative images with missing or unexplained empty alt text.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['technical'], 3, (bool) get_post_meta( $post_id, '_arnsmesu_schema_type', true ) || ! empty( $s['schema_enabled'] ), ! empty( $s['schema_enabled'] ), __( 'Structured data is available.', 'arn-smart-site-utilities-for-elementor' ), __( 'Enable accurate structured data that matches visible content.', 'arn-smart-site-utilities-for-elementor' ) );
		$language = self::language_match( $post_id, $text );
		// Too little text, or a language written in more than one script: not judged, and not counted as a pass.
		self::check( $categories['technical'], 2, 'match' === $language['status'], false, __( 'The page language matches the language of the content.', 'arn-smart-site-utilities-for-elementor' ), sprintf( /* translators: 1: declared language code, 2: script of the text. */ __( 'The page language is "%1$s" but the text is mostly written in %2$s. Set the right language for this page (Settings → General, or your translation plugin) so search engines and screen readers read it correctly.', 'arn-smart-site-utilities-for-elementor' ), $language['declared'], $language['script'] ), 'unknown' === $language['status'] ? 'unmeasured' : '' );



		$words_needed = isset( $substance[ $profile ] ) ? $substance[ $profile ] : array( 0, 0 );
		self::check( $categories['experience'], 4, $word_count >= $words_needed[0], $word_count >= $words_needed[1], __( 'Content has useful substance for its topic.', 'arn-smart-site-utilities-for-elementor' ), __( 'Add useful original information; do not pad the page for a word target.', 'arn-smart-site-utilities-for-elementor' ), isset( $substance[ $profile ] ) ? '' : 'na' );
		self::check( $categories['experience'], 3, $subheading_count >= 2, $subheading_count >= 1, __( 'Content is divided into scannable sections.', 'arn-smart-site-utilities-for-elementor' ), __( 'Use descriptive subheadings to make the page easier to scan.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['experience'], 3, $avg_sentence > 0 && $avg_sentence <= 24, $avg_sentence <= 32, __( 'Sentence length is generally readable.', 'arn-smart-site-utilities-for-elementor' ), __( 'Review overly dense sentences while preserving meaning.', 'arn-smart-site-utilities-for-elementor' ) );
		self::check( $categories['experience'], 3, $view['internal_links'] + $view['external_links'] >= 2, $view['links'] >= 1, __( 'Useful internal or external paths are present.', 'arn-smart-site-utilities-for-elementor' ), __( 'Add crawlable, descriptive links when they genuinely help the reader.', 'arn-smart-site-utilities-for-elementor' ) );

		// A check that does not apply or could not be measured took its weight off the category (check()): the
		// category is judged on the weight left, its share of the 100 points shrinks with it and the score is
		// the share of the points the page could earn, on 100 (VDX-P-273 09-09).
		$total = 0; $max = 0; $scale = array( 'seo' => array( 25, 40 ), 'technical' => array( 20, 35 ), 'experience' => array( 13, 25 ) );
		foreach ( $categories as $key => &$category ) {
			$share = ( $scale[ $key ][0] - ( $declared[ $key ] - $category['max'] ) ) / $scale[ $key ][0];
			$cap   = $scale[ $key ][0] * $share;
			$category['max']   = round( $scale[ $key ][1] * $share, 1 );
			$category['score'] = $cap > 0 ? round( min( $cap, $category['score'] ) / $cap * $category['max'], 1 ) : 0;
			$total += $category['score']; $max += $category['max'];
		} unset( $category );
		$total = $max > 0 ? $total / $max * 100 : 0;
		$result = array(
			'score' => (int) round( $total ), 'grade' => self::grade( $total ), 'profile' => $profile, 'categories' => $categories,
			'stats' => array(
				'source' => $view['source'], 'source_label' => $view['source_label'], 'render_strategy' => $view['render_strategy'], 'fallback_used' => $view['fallback_used'],
				'words' => $word_count, 'paragraphs' => $view['paragraphs'], 'paragraph_lengths' => $view['paragraph_lengths'], 'average_paragraph_length' => $view['average_paragraph_length'],
				'sentences' => count( $sentences ), 'average_sentence_length' => round( $avg_sentence, 1 ), 'long_sentences' => count( array_filter( array_map( array( __CLASS__, 'sentence_word_count' ), $sentences ), function( $count ) { return $count > 32; } ) ),
				'title_length' => $title_length, 'description_length' => $description_length,
				'images' => $view['images'], 'missing_alt' => $view['missing_alt'], 'decorative_images' => $view['decorative_images'], 'alt_needs_review' => $view['alt_needs_review'], 'image_details' => $view['image_details'],
				'headings' => $view['headings'], 'heading_order' => $view['heading_order'], 'hierarchy_gaps' => $view['hierarchy_gaps'], 'question_headings' => $view['question_heading_texts'],
				'links' => $view['links'], 'internal_links' => $view['internal_links'], 'external_links' => $view['external_links'], 'generic_links' => $view['generic_links'], 'link_details' => $view['link_details'],
				'lists' => $view['lists'], 'list_items' => $view['list_items'], 'tables' => $view['tables'], 'answer_candidates' => $view['answer_candidates'], 'detected_entities' => $view['detected_entities'], 'detected_topics' => $view['detected_topics'],
			),
			'editorial' => array( 'primary_topic' => $focus, 'intent' => $intent, ),
			'snapshot_version' => self::SNAPSHOT_VERSION, 'ruleset_version' => self::RULESET_VERSION, 'updated' => current_time( 'mysql', true ), 'duration_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ), 'cache_hit' => false,
		);
		update_post_meta( $post_id, self::SCORE_META, $result['score'] ); update_post_meta( $post_id, self::RESULT_META, $result ); update_post_meta( $post_id, self::HASH_META, $hash ); return $result;
	}

	private static function snapshot( $post ) {
		$source = ARNSMESU_Content_Source_Resolver::resolve( $post );
		$out = array(
			'source' => $source['id'], 'source_label' => $source['label'], 'render_strategy' => $source['render_strategy'], 'fallback_used' => $source['fallback_used'], 'text' => '',
			'paragraphs' => 0, 'paragraph_lengths' => array(), 'average_paragraph_length' => 0,
			'headings' => array( 1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0 ), 'heading_order' => array(), 'hierarchy_gaps' => array(), 'question_headings' => 0, 'question_heading_texts' => array(),
			'lists' => 0, 'list_items' => 0, 'tables' => 0, 'images' => 0, 'missing_alt' => 0, 'decorative_images' => 0, 'alt_needs_review' => 0, 'image_details' => array(),
			'links' => 0, 'internal_links' => 0, 'external_links' => 0, 'generic_links' => 0, 'link_details' => array(), 'answer_candidates' => array(), 'detected_entities' => array(), 'detected_topics' => array(),
		);
		$html = $source['html']; if ( ! class_exists( 'DOMDocument' ) ) { return self::regex_snapshot( $html, $out ); }
		$document = new DOMDocument(); $previous = libxml_use_internal_errors( true );
		$loaded = $document->loadHTML( '<?xml encoding="utf-8" ?><main id="arnsmesu-analysis-root">' . $html . '</main>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors(); libxml_use_internal_errors( $previous ); if ( ! $loaded ) { return self::regex_snapshot( $html, $out ); }
		$xpath = new DOMXPath( $document );
		$discard = '//script|//style|//template|//noscript|//nav|//header|//footer|//*[@hidden]|//*[@aria-hidden="true"]|//*[@role="presentation"]|//*[contains(concat(" ",normalize-space(@class)," ")," elementor-editor-element-setting ")]|//*[contains(concat(" ",normalize-space(@class)," ")," arnsmesu-analysis-exclude ")]|//*[@data-arnsmesu-analysis="exclude"]';
		$discard = apply_filters( 'arnsmesu_analysis_discard_xpath', $discard, $post ); $nodes = $xpath->query( $discard );
		if ( $nodes ) { foreach ( iterator_to_array( $nodes ) as $node ) { if ( $node->parentNode ) { $node->parentNode->removeChild( $node ); } } }
		$root = $document->getElementById( 'arnsmesu-analysis-root' ); $out['text'] = self::normalize_space( $root ? $root->textContent : '' );
		foreach ( $xpath->query( '//*[@id="arnsmesu-analysis-root"]//p[normalize-space()]' ) as $paragraph ) { $out['paragraph_lengths'][] = count( self::words( self::normalize_space( $paragraph->textContent ) ) ); }
		$out['paragraphs'] = count( $out['paragraph_lengths'] ); $out['average_paragraph_length'] = $out['paragraphs'] ? round( array_sum( $out['paragraph_lengths'] ) / $out['paragraphs'], 1 ) : 0;
		$levels = array();
		foreach ( $xpath->query( '//*[@id="arnsmesu-analysis-root"]//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]' ) as $heading ) {
			$level = (int) substr( strtolower( $heading->nodeName ), 1 ); $heading_text = self::normalize_space( $heading->textContent ); $out['headings'][ $level ]++; $levels[] = $level; $out['heading_order'][] = array( 'level' => $level, 'text' => $heading_text );
			if ( self::is_question( $heading_text ) ) { $out['question_headings']++; $out['question_heading_texts'][] = $heading_text; $answer = self::next_answer_text( $heading ); if ( $answer ) { $out['answer_candidates'][] = array( 'question' => $heading_text, 'answer' => $answer ); } }
		}
		$out['hierarchy_gaps'] = self::hierarchy_gaps( $levels ); $out['lists'] = $xpath->query( '//*[@id="arnsmesu-analysis-root"]//*[self::ul or self::ol]' )->length; $out['list_items'] = $xpath->query( '//*[@id="arnsmesu-analysis-root"]//li[normalize-space()]' )->length; $out['tables'] = $xpath->query( '//*[@id="arnsmesu-analysis-root"]//table' )->length;
		$images = $xpath->query( '//*[@id="arnsmesu-analysis-root"]//img' ); $out['images'] = $images->length;
		foreach ( $images as $image ) {
			$src = $image->getAttribute( 'src' ); $has_alt = $image->hasAttribute( 'alt' ); $alt = trim( $image->getAttribute( 'alt' ) ); $classes = ' ' . $image->getAttribute( 'class' ) . ' ';
			$decorative = '' === $alt && ( 'presentation' === $image->getAttribute( 'role' ) || false !== strpos( $classes, ' is-decorative ' ) );
			if ( ! $has_alt ) { $out['missing_alt']++; $state = 'missing'; } elseif ( $decorative ) { $out['decorative_images']++; $state = 'decorative'; } elseif ( '' === $alt ) { $out['alt_needs_review']++; $state = 'needs_review'; } else { $state = 'present'; }
			$out['image_details'][] = array( 'src' => $src, 'alt' => $alt, 'state' => $state );
		}
		foreach ( $xpath->query( '//*[@id="arnsmesu-analysis-root"]//a[@href]' ) as $link ) {
			$href = trim( $link->getAttribute( 'href' ) ); if ( '' === $href || 0 === strpos( $href, '#' ) || 0 === strpos( $href, 'javascript:' ) ) { continue; }
			$link_text = self::normalize_space( $link->textContent ); if ( '' === $link_text ) { $img = $link->getElementsByTagName( 'img' )->item( 0 ); if ( $img ) { $link_text = trim( $img->getAttribute( 'alt' ) ); } }
			$host = wp_parse_url( $href, PHP_URL_HOST ); $internal = ! $host || self::same_host( $href, home_url( '/' ) ); $generic = '' === $link_text || preg_match( '/^(click here|read more|learn more|more|buraya tıklayın|devamı|daha fazla|اقرأ المزيد)$/iu', $link_text );
			$out['links']++; if ( $internal ) { $out['internal_links']++; } else { $out['external_links']++; } if ( $generic ) { $out['generic_links']++; }
			$out['link_details'][] = array( 'href' => $href, 'text' => $link_text, 'type' => $internal ? 'internal' : 'external', 'generic' => (bool) $generic );
		}
		$out['detected_entities'] = self::detect_entities( $out['heading_order'] ); $out['detected_topics'] = self::detect_topics( $out['text'] ); return $out;
	}

	private static function regex_snapshot( $html, $out ) {
		$clean = preg_replace( '#<(script|style|template|noscript|nav|header|footer)\b[^>]*>.*?</\1>#isu', ' ', $html ); $out['text'] = self::normalize_space( wp_strip_all_tags( $clean ) );
		if ( preg_match_all( '/<p\b[^>]*>(.*?)<\/p>/isu', $clean, $paragraphs ) ) { foreach ( $paragraphs[1] as $paragraph ) { $length = count( self::words( self::normalize_space( wp_strip_all_tags( $paragraph ) ) ) ); if ( $length ) { $out['paragraph_lengths'][] = $length; } } }
		$out['paragraphs'] = count( $out['paragraph_lengths'] ); $out['average_paragraph_length'] = $out['paragraphs'] ? round( array_sum( $out['paragraph_lengths'] ) / $out['paragraphs'], 1 ) : 0; $levels = array();
		if ( preg_match_all( '/<h([1-6])\b[^>]*>(.*?)<\/h\1>/isu', $clean, $matches, PREG_SET_ORDER ) ) { foreach ( $matches as $match ) { $level = (int) $match[1]; $heading = self::normalize_space( wp_strip_all_tags( $match[2] ) ); $out['headings'][ $level ]++; $levels[] = $level; $out['heading_order'][] = array( 'level' => $level, 'text' => $heading ); if ( self::is_question( $heading ) ) { $out['question_headings']++; $out['question_heading_texts'][] = $heading; } } }
		$out['hierarchy_gaps'] = self::hierarchy_gaps( $levels ); $out['lists'] = preg_match_all( '/<(?:ul|ol)\b/i', $clean, $unused ); $out['list_items'] = preg_match_all( '/<li\b/i', $clean, $unused ); $out['tables'] = preg_match_all( '/<table\b/i', $clean, $unused );
		$out['images'] = preg_match_all( '/<img\b/i', $clean, $unused ); $out['missing_alt'] = preg_match_all( '/<img\b(?![^>]*\balt\s*=)[^>]*>/i', $clean, $unused ); $out['alt_needs_review'] = preg_match_all( '/<img\b[^>]*\balt\s*=\s*["\']\s*["\'][^>]*>/i', $clean, $unused ); $out['links'] = preg_match_all( '/<a\b[^>]*href=/i', $clean, $unused );
		$out['detected_entities'] = self::detect_entities( $out['heading_order'] ); $out['detected_topics'] = self::detect_topics( $out['text'] ); return $out;
	}

	private static function next_answer_text( $heading ) { $node = $heading->nextSibling; while ( $node ) { if ( XML_ELEMENT_NODE === $node->nodeType ) { if ( preg_match( '/^h[1-6]$/i', $node->nodeName ) ) { return ''; } $text = self::normalize_space( $node->textContent ); if ( $text ) { return self::truncate( $text, 260 ); } } $node = $node->nextSibling; } return ''; }
	private static function detect_entities( $heading_order ) { $out = array(); foreach ( $heading_order as $heading ) { if ( preg_match_all( '/\b(?:[A-ZÇĞİÖŞÜ][\p{L}\p{M}0-9&.-]+(?:\s+|$)){1,4}/u', $heading['text'], $matches ) ) { foreach ( $matches[0] as $match ) { $match = trim( $match ); if ( self::length( $match ) >= 3 ) { $out[] = $match; } } } if ( preg_match( '/[\x{0600}-\x{06FF}]/u', $heading['text'] ) && ! self::is_question( $heading['text'] ) && count( self::words( $heading['text'] ) ) <= 5 ) { $out[] = trim( $heading['text'] ); } } return array_slice( array_values( array_unique( $out ) ), 0, 12 ); }
	private static function detect_topics( $text ) { $stop = array( 'this','that','with','from','have','your','will','için','olan','olarak','veya','daha','gibi','ile','bir','the','and','are','was','were','على','هذه','هذا','التي','الذي','من','في','إلى','عن' ); $count = array(); foreach ( self::words( $text ) as $word ) { $word = function_exists( 'mb_strtolower' ) ? mb_strtolower( $word, 'UTF-8' ) : strtolower( $word ); if ( self::length( $word ) < 4 || in_array( $word, $stop, true ) || is_numeric( $word ) ) { continue; } $count[ $word ] = isset( $count[ $word ] ) ? $count[ $word ] + 1 : 1; } arsort( $count ); return array_slice( array_keys( $count ), 0, 12 ); }
	private static function hierarchy_gaps( $levels ) { $gaps = array(); $previous = 0; foreach ( $levels as $level ) { if ( $previous && $level > $previous + 1 ) { $gaps[] = $previous . '→' . $level; } $previous = $level; } return array_values( array_unique( $gaps ) ); }
	private static function content_hash( $post, $view, $profile ) { $keys = array( '_arnsmesu_focus_keyphrase','_arnsmesu_secondary_phrases','_arnsmesu_search_intent','_arnsmesu_meta_title','_arnsmesu_meta_description','_arnsmesu_robots','_arnsmesu_canonical','_arnsmesu_schema_type' ); $editorial = array(); foreach ( $keys as $key ) { $editorial[ $key ] = get_post_meta( $post->ID, $key, true ); } $semantic = $view; unset( $semantic['source_label'] ); return hash( 'sha256', self::SNAPSHOT_VERSION . '|' . self::RULESET_VERSION . '|' . $profile . '|' . $post->post_status . '|' . wp_json_encode( $semantic ) . '|' . wp_json_encode( $editorial ) ); }

	/**
	 * One check of a category. $state '' judges it: pass, partial (half the weight) or fail.
	 * 'na' (it does not apply to the page profile) and 'unmeasured' (the page gives too
	 * little to judge it) earn nothing and take the weight off the category's maximum, so
	 * neither counts as a pass or a fail. Their message names the check.
	 */
	private static function check( &$category, $weight, $pass, $partial, $success, $recommendation, $state = '' ) {
		if ( 'na' === $state || 'unmeasured' === $state ) {
			$category['max']     -= $weight;
			$category['checks'][] = array( 'status' => $state, 'weight' => $weight, 'earned' => 0, 'message' => $success );
			return;
		}
		$earned = $pass ? $weight : ( $partial ? $weight * .5 : 0 );
		$category['score'] += $earned;
		$category['checks'][] = array( 'status' => $pass ? 'pass' : ( $partial ? 'partial' : 'fail' ), 'weight' => $weight, 'earned' => $earned, 'message' => $pass ? $success : $recommendation );
	}

	/**
	 * The profile a page is judged by:
	 * - 'listing': a product (a WooCommerce product, a page whose primary content type is
	 *   Product, Service or SoftwareApplication);
	 * - 'contact': a contact, about or utility page (primary content type ContactPage or
	 *   AboutPage, or a page that is not a post with a navigational, local or transactional intent);
	 * - 'article': anything else.
	 * An article is judged by every check; a listing needs fewer words for substance, a
	 * contact page none.
	 *
	 * Filter arnsmesu/analyzer/profile( string $profile, WP_Post $post ): the site names the
	 * profile of its own types ('article', 'listing' or 'contact'; 'article' everywhere gives
	 * the rules of before).
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function profile( $post ) {
		$schema  = (string) get_post_meta( $post->ID, '_arnsmesu_schema_type', true );
		$intent  = (string) get_post_meta( $post->ID, '_arnsmesu_search_intent', true );
		$profile = 'article';
		if ( 'product' === $post->post_type || in_array( $schema, array( 'Product', 'Service', 'SoftwareApplication' ), true ) ) {
			$profile = 'listing';
		} elseif ( in_array( $schema, array( 'ContactPage', 'AboutPage' ), true ) || ( 'post' !== $post->post_type && in_array( $intent, array( 'navigational', 'local', 'transactional' ), true ) ) ) {
			$profile = 'contact';
		}
		$profile = (string) apply_filters( 'arnsmesu/analyzer/profile', $profile, $post );
		return in_array( $profile, self::PROFILES, true ) ? $profile : 'article';
	}
	private static function words( $text ) { preg_match_all( "/[\p{L}\p{N}][\p{L}\p{N}\p{M}'’\x{2010}-\x{2015}-]*/u", $text, $matches ); return isset( $matches[0] ) ? $matches[0] : array(); }
	private static function sentences( $text ) { $sentences = preg_split( '/(?<=[.!?؟。！？])\s+/u', trim( $text ), -1, PREG_SPLIT_NO_EMPTY ); return is_array( $sentences ) ? $sentences : array(); }
	public static function sentence_word_count( $sentence ) { return count( self::words( $sentence ) ); }
	private static function is_question( $text ) { return (bool) preg_match( '/(?:\?|؟|nedir|nasıl|neden|kim|ne zaman|hangi|how|what|why|who|when|where|كيف|ما هو|ماذا|لماذا|من هو|متى|أين)/iu', $text ); }
	private static function normalize_space( $value ) { return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ); }
	private static function truncate( $value, $length ) { return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length, 'UTF-8' ) : substr( $value, 0, $length ); }
	/** Language code of a page: the translation plugin's value when there is one, else the site locale ("tr_TR" gives "tr"). */
	private static function page_language( $post_id ) {
		$code = '';
		if ( function_exists( 'pll_get_post_language' ) ) {
			$code = (string) pll_get_post_language( $post_id, 'slug' );
		} elseif ( has_filter( 'wpml_post_language_details' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			$details = apply_filters( 'wpml_post_language_details', null, $post_id );
			$code    = is_array( $details ) && ! empty( $details['language_code'] ) ? (string) $details['language_code'] : '';
		}
		if ( '' === $code ) {
			$code = (string) get_locale();
		}
		return strtolower( substr( (string) preg_replace( '/[^a-zA-Z].*$/', '', $code ), 0, 3 ) );
	}

	/**
	 * Whether the declared language fits the writing system of the text. Latin
	 * languages are not told apart from each other, only the script is compared, so
	 * the check works for every language. Short texts and languages written in more
	 * than one script are not judged.
	 *
	 * @return array{status:string,declared:string,script:string}
	 */
	private static function language_match( $post_id, $text ) {
		$declared = self::page_language( $post_id );
		$expected = array(
			'Arabic'     => array( 'ar', 'fa', 'ur', 'ps', 'sd', 'ug' ),
			'Hebrew'     => array( 'he', 'yi' ),
			'Cyrillic'   => array( 'ru', 'uk', 'bg', 'mk', 'be', 'ky', 'mn' ),
			'Greek'      => array( 'el' ),
			'Devanagari' => array( 'hi', 'mr', 'ne', 'sa' ),
			'Thai'       => array( 'th' ),
			'Hangul'     => array( 'ko' ),
			'Han'        => array( 'zh', 'ja' ),
		);
		$either   = array( 'sr', 'kk', 'uz', 'az', 'tg', 'ku', 'pa', 'bn' );
		$sample   = function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, 4000, 'UTF-8' ) : substr( (string) $text, 0, 4000 );
		$patterns = array(
			'Arabic'     => '/\p{Arabic}/u',
			'Hebrew'     => '/\p{Hebrew}/u',
			'Cyrillic'   => '/\p{Cyrillic}/u',
			'Greek'      => '/\p{Greek}/u',
			'Devanagari' => '/\p{Devanagari}/u',
			'Thai'       => '/\p{Thai}/u',
			'Hangul'     => '/\p{Hangul}/u',
			'Han'        => '/[\p{Han}\p{Hiragana}\p{Katakana}]/u',
			'Latin'      => '/\p{Latin}/u',
		);
		$counts = array();
		$total  = 0;
		foreach ( $patterns as $script => $pattern ) {
			$counts[ $script ] = (int) preg_match_all( $pattern, $sample );
			$total            += $counts[ $script ];
		}
		arsort( $counts );
		$script = (string) key( $counts );
		$result = array(
			'status'   => 'unknown',
			'declared' => $declared,
			'script'   => $script,
		);
		if ( '' === $declared || in_array( $declared, $either, true ) || $total < 40 || $counts[ $script ] < $total * 0.5 ) {
			return $result;
		}
		$wanted = 'Latin';
		foreach ( $expected as $name => $codes ) {
			if ( in_array( $declared, $codes, true ) ) {
				$wanted = $name;
			}
		}
		$result['status'] = $wanted === $script ? 'match' : 'mismatch';
		return $result;
	}

	private static function contains( $haystack, $needle ) {
		if ( '' === $needle ) {
			return false;
		}
		return false !== strpos( self::fold( $haystack ), self::fold( $needle ) );
	}

	/**
	 * Text made comparable across languages: Unicode compatibility forms are joined,
	 * every I/İ/ı becomes i (Turkish, Azeri), Arabic-script marks, tatweel and the
	 * common letter variants are removed or merged (Arabic, Persian, Urdu), then the
	 * case is folded. Used only to compare, never to change what is shown.
	 */
	private static function fold( $value ) {
		$value = (string) $value;
		if ( class_exists( 'Normalizer' ) ) {
			$normalized = Normalizer::normalize( $value, Normalizer::FORM_KC );
			$value      = false === $normalized ? $value : $normalized;
		}
		$value = strtr(
			$value,
			array(
				'İ' => 'i', 'I' => 'i', 'ı' => 'i',
				'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
				'ى' => 'ي', 'ی' => 'ي', 'ئ' => 'ي',
				'ة' => 'ه', 'ک' => 'ك',
			)
		);
		$value = preg_replace( '/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $value, 'UTF-8' ) : strtolower( (string) $value );
	}
	private static function length( $value ) { return function_exists( 'mb_strlen' ) ? mb_strlen( trim( (string) $value ), 'UTF-8' ) : strlen( trim( (string) $value ) ); }
	private static function same_host( $a, $b ) { return strtolower( (string) wp_parse_url( $a, PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( $b, PHP_URL_HOST ) ); }
	private static function valid_date( $value ) { return (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value ); }
	private static function grade( $score ) { if ( $score >= 90 ) { return 'excellent'; } if ( $score >= 80 ) { return 'strong'; } if ( $score >= 65 ) { return 'good'; } if ( $score >= 45 ) { return 'developing'; } return 'weak'; }
	private static function empty_result() { return array( 'score' => 0, 'grade' => 'weak', 'categories' => array(), 'stats' => array(), 'updated' => current_time( 'mysql', true ), 'cache_hit' => false ); }
}
