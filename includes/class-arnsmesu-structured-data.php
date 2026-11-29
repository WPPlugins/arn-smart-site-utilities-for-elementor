<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Builds one connected JSON-LD graph instead of unrelated schema fragments. */
final class ARNSMESU_Structured_Data {
	/** @var bool Whether this request printed a graph with the page's BreadcrumbList. */
	private static $breadcrumb_printed = false;

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'output' ), 30 );
		add_filter( 'woocommerce_structured_data_type_for_page', array( __CLASS__, 'woocommerce_types' ) );
	}

	/**
	 * woocommerce_structured_data_type_for_page: the types WooCommerce prints in the footer. While this
	 * request's graph (wp_head) has the page's BreadcrumbList, WooCommerce's own is left out, so the page
	 * has one breadcrumb schema; its Product and review data stay. WooCommerce collects its list where its
	 * trail runs, in a block theme before wp_head, so the type is dropped where WooCommerce prints.
	 *
	 * @param array $types Lowercase types WooCommerce prints on this page.
	 * @return array
	 */
	public static function woocommerce_types( $types ) {
		return self::$breadcrumb_printed ? array_values( array_diff( (array) $types, array( 'breadcrumblist' ) ) ) : $types;
	}

	public static function output() {
		// A single post, and the Posts page and the Shop page, whose SEO box offers the Schema fields too.
		$post_id = ARNSMESU_HF_Rules::page_id();
		if ( ! ARNSMESU_Meta::should_output( 'schema', $post_id ) || ( ! $post_id && ! is_front_page() ) ) { return; }
		// ARN Contix prints its own validated graph on the pages it owns: one graph per page.
		if ( $post_id && ARNSMESU_Social_Preview::contix_schema( $post_id ) ) { return; }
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
			if ( ! empty( $s['breadcrumb_schema_enabled'] ) && ! is_front_page() && self::trail_shown( $post_id ) ) {
				$graph[] = self::breadcrumbs( $post_id, (string) get_permalink( $post_id ) );
			}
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
		// defense-in-depth guard against the same "</script>" breakout. JSON_HEX_TAG and
		// JSON_HEX_AMP also escape every "<", ">" and "&": a decoded name such as "<!--<script>"
		// would otherwise switch the HTML parser into script escape states and swallow the page.
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
			if ( false !== $json ) {
				$json = str_replace( '</', '<\/', $json );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON is encoded by WordPress and script-closing sequences are neutralized above.
				echo '<script type="application/ld+json">' . $json . '</script>' . "\n";
				self::$breadcrumb_printed = self::$breadcrumb_printed || in_array( 'BreadcrumbList', array_column( $data['@graph'], '@type' ), true );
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
		self::put( $org, 'legalName', $s['organization_legal_name'] ?: ( $s['global_company_legal_name'] ?: $s['global_company_name'] ) ); self::put( $org, 'telephone', $phone ); self::put( $org, 'email', $email ); self::put( $org, 'foundingDate', $s['organization_founding_date'] ); self::put( $org, 'priceRange', $s['organization_price_range'] );
		$logo = $s['organization_logo'] ?: $s['global_company_logo']; if ( $logo ) { $org['logo'] = array( '@type' => 'ImageObject', '@id' => $org_id . '-logo', 'url' => $logo ); }
		if ( $address || $s['organization_city'] ) { $org['address'] = array_filter( array( '@type' => 'PostalAddress', 'streetAddress' => $address, 'addressLocality' => $s['organization_city'], 'addressRegion' => $s['organization_region'], 'postalCode' => $s['organization_postcode'], 'addressCountry' => $s['organization_country'] ) ); }
		$same_as = array(); foreach ( array( 'global_social_facebook', 'global_social_instagram', 'global_social_linkedin', 'global_social_x', 'global_social_youtube', 'global_social_tiktok' ) as $social_key ) { if ( ! empty( $s[ $social_key ] ) ) $same_as[] = $s[ $social_key ]; } $same_as = array_values( array_unique( $same_as ) ); if ( $same_as ) { $org['sameAs'] = $same_as; }
		$languages = ARNSMESU_Meta::lines( $s['organization_languages'] ); if ( $languages ) { $org['knowsLanguage'] = $languages; }
		$areas = ARNSMESU_Meta::lines( $s['organization_area_served'] ); if ( $areas ) { $org['areaServed'] = self::things( $areas, 'Place' ); }
		if ( $phone || $s['organization_contact_url'] ) { $org['contactPoint'] = array_filter( array( '@type' => 'ContactPoint', 'contactType' => $s['organization_contact_type'], 'telephone' => $phone, 'url' => $s['organization_contact_url'], 'availableLanguage' => $languages ) ); }
		return array_filter( $org );
	}

	private static function page_nodes( $post_id, $s, $org_id, $website_id ) {
		$url = ARNSMESU_Meta::canonical_url( $post_id ); $requested = get_post_meta( $post_id, '_arnsmesu_schema_type', true ) ?: ( is_singular( 'post' ) ? 'BlogPosting' : 'WebPage' );
		$requested = self::safe_type( $requested, 'WebPage', array( 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'Service', 'Product', 'SoftwareApplication', 'Article', 'BlogPosting' ) );
		// Native WooCommerce owns the Product with its price, availability and reviews.
		$native_product = 'Product' === $requested
			&& 'product' === get_post_type( $post_id )
			&& function_exists( 'wc_get_product' )
			&& wc_get_product( $post_id );
		// JSON-LD carries plain text: the title's HTML entities (&#8220;, &amp;) are decoded as the BreadcrumbList does.
		$name = trim( html_entity_decode( wp_strip_all_tags( (string) ( get_post_meta( $post_id, '_arnsmesu_schema_name', true ) ?: get_the_title( $post_id ) ) ), ENT_QUOTES, 'UTF-8' ) ); $description = get_post_meta( $post_id, '_arnsmesu_meta_description', true ) ?: ARNSMESU_Meta::description( $post_id, 35 );
		$page_type = in_array( $requested, array( 'AboutPage', 'ContactPage', 'CollectionPage' ), true ) ? $requested : 'WebPage';
		$page = array( '@type' => $page_type, '@id' => $url . '#webpage', 'url' => $url, 'name' => $name, 'description' => ARNSMESU_Meta::plain_text( $description ), 'inLanguage' => get_bloginfo( 'language' ), 'datePublished' => get_the_date( DATE_W3C, $post_id ), 'dateModified' => get_the_modified_date( DATE_W3C, $post_id ) );
		if ( $website_id ) { $page['isPartOf'] = array( '@id' => $website_id ); } if ( $org_id ) { $page['about'] = array( '@id' => $org_id ); }
		$image = get_the_post_thumbnail_url( $post_id, 'full' ); if ( $image ) { $page['primaryImageOfPage'] = array( '@type' => 'ImageObject', '@id' => $url . '#primaryimage', 'url' => $image ); }
		$nodes = array(); $content_node = null;
		if ( in_array( $requested, array( 'Article', 'BlogPosting' ), true ) ) {
			$content_node = array( '@type' => $requested, '@id' => $url . '#article', 'url' => $url, 'headline' => $name, 'description' => ARNSMESU_Meta::plain_text( $description ), 'datePublished' => get_the_date( DATE_W3C, $post_id ), 'dateModified' => get_the_modified_date( DATE_W3C, $post_id ), 'inLanguage' => get_bloginfo( 'language' ), 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ) ); if ( $org_id ) { $content_node['publisher'] = array( '@id' => $org_id ); } if ( $image ) { $content_node['image'] = array( '@id' => $url . '#primaryimage' ); }
		} elseif ( ! $native_product && in_array( $requested, array( 'Service', 'Product', 'SoftwareApplication' ), true ) ) {
			$content_node = array( '@type' => $requested, '@id' => $url . '#' . strtolower( $requested ), 'name' => $name, 'description' => ARNSMESU_Meta::plain_text( $description ), 'url' => $url, 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ) );
			$kind = get_post_meta( $post_id, '_arnsmesu_service_type', true );
			if ( $kind ) { $content_node[ 'Service' === $requested ? 'serviceType' : ( 'SoftwareApplication' === $requested ? 'applicationCategory' : 'category' ) ] = $kind; }
			if ( $org_id ) { $content_node[ 'Service' === $requested ? 'provider' : 'brand' ] = array( '@id' => $org_id ); }
			if ( $image ) { $content_node['image'] = array( '@id' => $url . '#primaryimage' ); }
		}
		if ( $native_product ) {
			$page['mainEntity'] = array( '@id' => get_permalink( $post_id ) . '#product' );
		}
		$target =& $page; if ( $content_node ) { $page['mainEntity'] = array( '@id' => $content_node['@id'] ); $target =& $content_node; }
		$areas = ARNSMESU_Meta::lines( get_post_meta( $post_id, '_arnsmesu_area_served', true ) ); if ( $areas && 'Service' === $requested ) { $target['areaServed'] = self::things( $areas, 'Place' ); }
		$nodes[] =array_filter( $page ); if ( $content_node ) { $nodes[] = array_filter( $content_node ); } return $nodes;
	}

	/**
	 * Whether the page shows a breadcrumb trail that its BreadcrumbList follows, so
	 * the list never stands for a trail visitors do not see. With the Vendix theme:
	 * its own trail, printed while Customizer → Vendix shows breadcrumbs, by itself on
	 * a product and in the title area elsewhere; or the trail of an ARN Breadcrumbs
	 * widget on the page, which the theme leaves its own out for
	 * (ARNSMESU_Breadcrumb_Trail::hide_theme_trail()). Other themes keep the list of
	 * the site, the parent pages and the page.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function trail_shown( $post_id ) {
		if ( ! function_exists( 'vendix_theme_breadcrumb_items' ) ) {
			return true;
		}
		if ( ARNSMESU_Breadcrumb_Trail::page_has_widget( $post_id ) ) {
			return true;
		}
		if ( ! ARNSMESU_Vendix_Theme::option( 'breadcrumbs' ) ) {
			return false;
		}
		return is_singular( 'product' ) || ! function_exists( 'vendix_theme_show_title' ) || vendix_theme_show_title();
	}

	/**
	 * BreadcrumbList of the page. With the Vendix theme it follows the trail the
	 * theme shows (vendix_theme_breadcrumb_items(), first step "Home"); with other
	 * themes: the site, the parent pages and the page. Names are plain text, also
	 * for titles with entities such as &#8217;. A step without a link shows only on
	 * the page; the last step is the current address.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $current Address of the current page.
	 * @return array
	 */
	private static function breadcrumbs( $post_id, $current ) {
		$steps = array();
		if ( function_exists( 'vendix_theme_breadcrumb_items' ) ) {
			foreach ( (array) vendix_theme_breadcrumb_items() as $item ) {
				$steps[] = array(
					'name' => isset( $item['label'] ) ? (string) $item['label'] : '',
					'url'  => isset( $item['url'] ) && is_string( $item['url'] ) ? $item['url'] : '',
				);
			}
		} else {
			$steps[] = array(
				'name' => get_bloginfo( 'name' ),
				'url'  => home_url( '/' ),
			);
			foreach ( array_reverse( get_post_ancestors( $post_id ) ) as $ancestor ) {
				$steps[] = array(
					'name' => get_the_title( $ancestor ),
					'url'  => (string) get_permalink( $ancestor ),
				);
			}
			$steps[] = array(
				'name' => get_the_title( $post_id ),
				'url'  => '',
			);
		}

		$last  = count( $steps ) - 1;
		$items = array();
		foreach ( $steps as $index => $step ) {
			$url  = $index === $last ? $current : $step['url'];
			$name = trim( html_entity_decode( wp_strip_all_tags( $step['name'] ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $url || '' === $name ) {
				continue;
			}
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => count( $items ) + 1,
				'name'     => $name,
				'item'     => $url,
			);
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $current . '#breadcrumb',
			'itemListElement' => $items,
		);
	}
	private static function safe_type( $value, $fallback, $allowed ) { $value = preg_replace( '/[^A-Za-z0-9]/', '', (string) $value ); return in_array( $value, $allowed, true ) ? $value : $fallback; }
	private static function things( $names, $type ) { return array_map( static function ( $name ) use ( $type ) { return array( '@type' => $type, 'name' => $name ); }, $names ); }
	private static function put( &$array, $key, $value ) { if ( '' !== (string) $value ) { $array[ $key ] = $value; } }
}
