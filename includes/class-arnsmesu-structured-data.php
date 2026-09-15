<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Builds one connected JSON-LD graph instead of unrelated schema fragments. */
final class ARNSMESU_Structured_Data {
	public static function init() { add_action( 'wp_head', array( __CLASS__, 'output' ), 30 ); }

	public static function output() {
		$post_id = is_singular() ? get_queried_object_id() : 0;
		if ( ! ARNSMESU_Meta::should_output( 'schema', $post_id ) || ( ! $post_id && ! is_front_page() ) ) { return; }
		$s = ARNSMESU_Admin::get_settings();
		$home = trailingslashit( home_url( '/' ) ); $org_id = $home . '#organization'; $website_id = $home . '#website';
		$organization = self::organization( $s, $org_id );
		$graph = $organization ? array( $organization ) : array();
		$website_enabled = ! empty( $s['website_schema_enabled'] );
		if ( $website_enabled ) {
			$website = array( '@type' => 'WebSite', '@id' => $website_id, 'url' => $home, 'name' => get_bloginfo( 'name' ), 'description' => get_bloginfo( 'description' ), 'inLanguage' => get_bloginfo( 'language' ) );
			if ( $organization ) { $website['publisher'] = array( '@id' => $org_id ); }
			$graph[] = array_filter( $website );
		}
		if ( $post_id ) {
			$graph = array_merge( $graph, self::page_nodes( $post_id, $s, $organization ? $org_id : '', $website_enabled ? $website_id : '' ) );
			if ( ! empty( $s['breadcrumb_schema_enabled'] ) && ! is_front_page() ) { $graph[] = self::breadcrumbs( $post_id ); }
		}
		$graph = array_values( array_filter( $graph ) );
		if ( ! $graph ) { return; }
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- `arnsmesu_` is this plugin's established public hook prefix.
		$data = apply_filters( 'arnsmesu_schema_graph', array( '@context' => 'https://schema.org', '@graph' => $graph ), $post_id );
		if ( ! is_array( $data ) || empty( $data['@graph'] ) ) { return; }
		// JSON_UNESCAPED_SLASHES is deliberately NOT used here: several of the strings that
		// can end up in this graph (post title, meta description, author/reviewer name,
		// organization fields, etc.) are editable by lower-privileged roles such as Author.
		// Without slash-escaping, a value containing "</script>" would close this tag early
		// and let anything that follows run as HTML/JS — a stored XSS. Keeping slashes escaped
		// (the WP default) neutralizes that, and the str_replace() below is a second,
		// defense-in-depth guard against the same "</script>" breakout.
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE );
			if ( false !== $json ) {
				$json = str_replace( '</', '<\/', $json );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON is encoded by WordPress and script-closing sequences are neutralized above.
				echo '<script type="application/ld+json">' . $json . '</script>' . "\n";
		}
	}

	private static function organization( $s, $org_id ) {
		$name = $s['organization_name'] ?: ( $s['global_company_name'] ?: $s['global_site_name'] );
		$url = $s['organization_url'] ?: ( $s['global_site_url'] ?: home_url( '/' ) );
		$phone = $s['organization_phone'] ?: $s['global_company_phone_1'];
		$email = $s['organization_email'] ?: $s['global_site_email'];
		$address = $s['organization_address'] ?: $s['global_company_address'];
		if ( ! $name || ! $url ) { return array(); }
		$org = array( '@type' => self::safe_type( $s['organization_type'], 'Organization', array( 'Organization', 'Corporation', 'LocalBusiness', 'ProfessionalService', 'NGO', 'EducationalOrganization', 'GovernmentOrganization' ) ), '@id' => $org_id, 'name' => $name, 'url' => $url );
		self::put( $org, 'legalName', $s['organization_legal_name'] ?: ( $s['global_company_legal_name'] ?: $s['global_company_name'] ) ); self::put( $org, 'description', $s['entity_description'] ); self::put( $org, 'telephone', $phone ); self::put( $org, 'email', $email ); self::put( $org, 'foundingDate', $s['organization_founding_date'] ); self::put( $org, 'priceRange', $s['organization_price_range'] );
		$logo = $s['organization_logo'] ?: $s['global_company_logo']; if ( $logo ) { $org['logo'] = array( '@type' => 'ImageObject', '@id' => $org_id . '-logo', 'url' => $logo ); }
		if ( $address || $s['organization_city'] ) { $org['address'] = array_filter( array( '@type' => 'PostalAddress', 'streetAddress' => $address, 'addressLocality' => $s['organization_city'], 'addressRegion' => $s['organization_region'], 'postalCode' => $s['organization_postcode'], 'addressCountry' => $s['organization_country'] ) ); }
		$same_as = ARNSMESU_Meta::lines( $s['entity_same_as'], true ); foreach ( array( 'global_social_facebook', 'global_social_instagram', 'global_social_linkedin', 'global_social_x', 'global_social_youtube', 'global_social_tiktok' ) as $social_key ) { if ( ! empty( $s[ $social_key ] ) ) $same_as[] = $s[ $social_key ]; } $same_as = array_values( array_unique( $same_as ) ); if ( $same_as ) { $org['sameAs'] = $same_as; }
		$aliases = ARNSMESU_Meta::lines( $s['entity_aliases'] ); if ( $aliases ) { $org['alternateName'] = $aliases; }
		$knows = array_values( array_unique( array_merge( ARNSMESU_Meta::lines( $s['entity_topics'] ), ARNSMESU_Meta::lines( $s['entity_expertise'] ) ) ) ); if ( $knows ) { $org['knowsAbout'] = $knows; }
		$languages = ARNSMESU_Meta::lines( $s['organization_languages'] ); if ( $languages ) { $org['knowsLanguage'] = $languages; }
		$areas = ARNSMESU_Meta::lines( $s['organization_area_served'] ); if ( $areas ) { $org['areaServed'] = self::things( $areas, 'Place' ); }
		if ( $phone || $s['organization_contact_url'] ) { $org['contactPoint'] = array_filter( array( '@type' => 'ContactPoint', 'contactType' => $s['organization_contact_type'], 'telephone' => $phone, 'url' => $s['organization_contact_url'], 'availableLanguage' => $languages ) ); }
		return array_filter( $org );
	}

	private static function page_nodes( $post_id, $s, $org_id, $website_id ) {
		$url = ARNSMESU_Meta::canonical_url( $post_id ); $requested = get_post_meta( $post_id, '_arnsmesu_schema_type', true ) ?: ( is_singular( 'post' ) ? 'BlogPosting' : 'WebPage' );
		$requested = self::safe_type( $requested, 'WebPage', array( 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'Service', 'Product', 'Article', 'BlogPosting' ) );
		$name = get_post_meta( $post_id, '_arnsmesu_schema_name', true ) ?: get_the_title( $post_id ); $description = get_post_meta( $post_id, '_arnsmesu_meta_description', true ) ?: ARNSMESU_Meta::description( $post_id, 35 );
		$page_type = in_array( $requested, array( 'AboutPage', 'ContactPage', 'CollectionPage' ), true ) ? $requested : 'WebPage';
		$page = array( '@type' => $page_type, '@id' => $url . '#webpage', 'url' => $url, 'name' => $name, 'description' => ARNSMESU_Meta::plain_text( $description ), 'inLanguage' => get_bloginfo( 'language' ), 'datePublished' => get_the_date( DATE_W3C, $post_id ), 'dateModified' => get_the_modified_date( DATE_W3C, $post_id ) );
		if ( $website_id ) { $page['isPartOf'] = array( '@id' => $website_id ); } if ( $org_id ) { $page['about'] = array( '@id' => $org_id ); }
		$image = get_the_post_thumbnail_url( $post_id, 'full' ); if ( $image ) { $page['primaryImageOfPage'] = array( '@type' => 'ImageObject', '@id' => $url . '#primaryimage', 'url' => $image ); }
		$nodes = array(); $content_node = null;
		if ( in_array( $requested, array( 'Article', 'BlogPosting' ), true ) ) {
			$content_node = array( '@type' => $requested, '@id' => $url . '#article', 'url' => $url, 'headline' => $name, 'description' => ARNSMESU_Meta::plain_text( $description ), 'datePublished' => get_the_date( DATE_W3C, $post_id ), 'dateModified' => get_the_modified_date( DATE_W3C, $post_id ), 'inLanguage' => get_bloginfo( 'language' ), 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ) ); if ( $org_id ) { $content_node['publisher'] = array( '@id' => $org_id ); } if ( $image ) { $content_node['image'] = array( '@id' => $url . '#primaryimage' ); }
		} elseif ( in_array( $requested, array( 'Service', 'Product' ), true ) ) {
			$content_node = array( '@type' => $requested, '@id' => $url . '#' . strtolower( $requested ), 'name' => $name, 'description' => ARNSMESU_Meta::plain_text( $description ), 'url' => $url, 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ) ); $kind = get_post_meta( $post_id, '_arnsmesu_service_type', true ); if ( $kind ) { $content_node[ 'Service' === $requested ? 'serviceType' : 'category' ] = $kind; } if ( $org_id ) { $content_node[ 'Service' === $requested ? 'provider' : 'brand' ] = array( '@id' => $org_id ); } if ( $image ) { $content_node['image'] = array( '@id' => $url . '#primaryimage' ); }
		}
		$target =& $page; if ( $content_node ) { $page['mainEntity'] = array( '@id' => $content_node['@id'] ); $target =& $content_node; }
		$author = get_post_meta( $post_id, '_arnsmesu_author_name', true ) ?: $s['content_author_name']; $author_url = get_post_meta( $post_id, '_arnsmesu_author_url', true ) ?: $s['content_author_url']; if ( $author ) { $target['author'] = array_filter( array( '@type' => 'Person', 'name' => $author, 'url' => $author_url ) ); }
		$reviewer = get_post_meta( $post_id, '_arnsmesu_reviewer_name', true ) ?: $s['content_reviewer_name']; $reviewer_url = get_post_meta( $post_id, '_arnsmesu_reviewer_url', true ) ?: $s['content_reviewer_url']; if ( $reviewer ) { $target['reviewedBy'] = array_filter( array( '@type' => 'Person', 'name' => $reviewer, 'url' => $reviewer_url ) ); }
		if ( ARNSMESU_Meta::is_enabled( 'aeo', $post_id ) ) {
			$post_content = get_post_field( 'post_content', $post_id ) . ' ' . get_post_meta( $post_id, '_elementor_data', true ); $answer_visible = false !== strpos( $post_content, '[arnsmesu_answer_summary' ); $sources_visible = false !== strpos( $post_content, '[arnsmesu_sources' );
			$answer = get_post_meta( $post_id, '_arnsmesu_answer_summary', true ) ?: $s['default_answer_summary']; if ( $answer && $answer_visible ) { $target['abstract'] = $answer; }
			$entity = get_post_meta( $post_id, '_arnsmesu_primary_entity', true ) ?: $s['entity_name']; if ( $entity && ! $content_node ) { $page['mainEntity'] = array_filter( array( '@type' => 'Thing', 'name' => $entity, 'description' => $s['entity_description'] ) ); }
			$topics = ARNSMESU_Meta::lines( get_post_meta( $post_id, '_arnsmesu_supporting_topics', true ) ); if ( $topics ) { $target['keywords'] = implode( ', ', $topics ); }
			$mentions = ARNSMESU_Meta::lines( get_post_meta( $post_id, '_arnsmesu_entity_mentions', true ) ); if ( $mentions ) { $target['mentions'] = self::things( $mentions, 'Thing' ); }
			$citations = ARNSMESU_Meta::lines( get_post_meta( $post_id, '_arnsmesu_citations', true ), true ); if ( $citations && $sources_visible ) { $target['citation'] = $citations; }
			$audience = get_post_meta( $post_id, '_arnsmesu_target_audience', true ); $audiences = $audience ? array( $audience ) : ARNSMESU_Meta::lines( $s['entity_audience'] ); if ( $audiences ) { $target['audience'] = self::things( $audiences, 'Audience' ); }
			$areas = ARNSMESU_Meta::lines( get_post_meta( $post_id, '_arnsmesu_area_served', true ) ); if ( $areas && 'Service' === $requested ) { $target['areaServed'] = self::things( $areas, 'Place' ); }
			if ( ! empty( $s['speakable_enabled'] ) && $answer && $answer_visible && in_array( $requested, array( 'Article', 'BlogPosting' ), true ) ) { $target['speakable'] = array( '@type' => 'SpeakableSpecification', 'cssSelector' => array( '.arnsmesu-answer-summary', '.entry-title' ) ); }
		}
		$nodes[] = array_filter( $page ); if ( $content_node ) { $nodes[] = array_filter( $content_node ); } return $nodes;
	}

	private static function breadcrumbs( $post_id ) {
		$items = array( array( '@type' => 'ListItem', 'position' => 1, 'name' => get_bloginfo( 'name' ), 'item' => home_url( '/' ) ) ); $ancestors = array_reverse( get_post_ancestors( $post_id ) );
		foreach ( $ancestors as $ancestor ) { $items[] = array( '@type' => 'ListItem', 'position' => count( $items ) + 1, 'name' => get_the_title( $ancestor ), 'item' => get_permalink( $ancestor ) ); }
		$items[] = array( '@type' => 'ListItem', 'position' => count( $items ) + 1, 'name' => get_the_title( $post_id ), 'item' => get_permalink( $post_id ) );
		return array( '@type' => 'BreadcrumbList', '@id' => get_permalink( $post_id ) . '#breadcrumb', 'itemListElement' => $items );
	}
	private static function safe_type( $value, $fallback, $allowed ) { $value = preg_replace( '/[^A-Za-z0-9]/', '', (string) $value ); return in_array( $value, $allowed, true ) ? $value : $fallback; }
	private static function things( $names, $type ) { return array_map( static function ( $name ) use ( $type ) { return array( '@type' => $type, 'name' => $name ); }, $names ); }
	private static function put( &$array, $key, $value ) { if ( '' !== (string) $value ) { $array[ $key ] = $value; } }
}
