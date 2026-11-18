<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Strict allow-list sitemap controls built on the WordPress sitemap renderer. */
final class ARNSMESU_Sitemap {
	public static function init() {
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'post_types' ), 20 );
		add_filter( 'wp_sitemaps_taxonomies', array( __CLASS__, 'taxonomies' ), 20 );
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'provider' ), 20, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'query_args' ), 20, 2 );
		add_filter( 'wp_sitemaps_max_urls', array( __CLASS__, 'max_urls' ), 20, 2 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 20, 2 );
	}

	public static function external_seo_active() {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'SEOPRESS_VERSION' ) || defined( 'AIOSEO_VERSION' ) || class_exists( 'The_SEO_Framework\Load' );
	}

	/** Whether ARN should filter the native WordPress sitemap. */
	public static function controls_sitemap() {
		if ( self::external_seo_active() ) { return false; }
		$s = ARNSMESU_Admin::get_settings();
		return ! empty( $s['visibility_engine_enabled'] ) && ! empty( $s['sitemap_enabled'] );
	}

	public static function eligible_post_types() {
		$blocked = array( 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'elementor_library', 'e-landing-page', 'acf-field', 'acf-field-group' );
		$objects = get_post_types( array( 'public' => true ), 'objects' );
		foreach ( $objects as $name => $object ) {
			if ( in_array( $name, $blocked, true ) || ! is_post_type_viewable( $object ) ) { unset( $objects[ $name ] ); }
		}
		return $objects;
	}

	public static function eligible_taxonomies() {
		$objects = get_taxonomies( array( 'public' => true ), 'objects' );
		foreach ( $objects as $name => $object ) {
			if ( 'post_format' === $name || ! $object->publicly_queryable ) { unset( $objects[ $name ] ); }
		}
		return $objects;
	}

	public static function selected_post_types() {
		$s = ARNSMESU_Admin::get_settings();
		$selected = isset( $s['sitemap_post_types'] ) && is_array( $s['sitemap_post_types'] ) ? array_map( 'sanitize_key', $s['sitemap_post_types'] ) : array( 'post', 'page' );
		// Until the types are chosen, a store's products stay in its sitemap (the setup wizard sets the same for a store).
		$saved = get_option( ARNSMESU_Admin::OPTION_KEY );
		if ( ! ( is_array( $saved ) && array_key_exists( 'sitemap_post_types', $saved ) ) && post_type_exists( 'product' ) ) {
			$selected[] = 'product';
		}
		return array_values( array_unique( array_intersect( $selected, array_keys( self::eligible_post_types() ) ) ) );
	}

	public static function post_types( $post_types ) {
		if ( ! self::controls_sitemap() ) { return $post_types; }
		$selected = self::selected_post_types();
		foreach ( $post_types as $name => $object ) {
			if ( ! in_array( $name, $selected, true ) || ! self::has_public_content( $name ) ) { unset( $post_types[ $name ] ); }
		}
		return $post_types;
	}

	public static function taxonomies( $taxonomies ) {
		if ( ! self::controls_sitemap() ) { return $taxonomies; }
		$s = ARNSMESU_Admin::get_settings();
		$selected = isset( $s['sitemap_taxonomies'] ) && is_array( $s['sitemap_taxonomies'] ) ? array_map( 'sanitize_key', $s['sitemap_taxonomies'] ) : array();
		$selected = array_intersect( $selected, array_keys( self::eligible_taxonomies() ) );
		foreach ( $taxonomies as $name => $object ) {
			$count = wp_count_terms( array( 'taxonomy' => $name, 'hide_empty' => true ) );
			if ( ! in_array( $name, $selected, true ) || is_wp_error( $count ) || 0 === (int) $count ) { unset( $taxonomies[ $name ] ); }
		}
		return $taxonomies;
	}

	public static function provider( $provider, $name ) {
		if ( ! self::controls_sitemap() ) { return $provider; }
		$s = ARNSMESU_Admin::get_settings();
		if ( 'users' === $name && empty( $s['sitemap_users'] ) ) { return false; }
		return $provider;
	}

	public static function query_args( $args, $post_type ) {
		if ( ! self::controls_sitemap() || ! in_array( $post_type, self::selected_post_types(), true ) ) { return $args; }
		$s = ARNSMESU_Admin::get_settings();
		$excluded = self::excluded_ids( isset( $s['sitemap_excluded_ids'] ) ? $s['sitemap_excluded_ids'] : '' );
		// WooCommerce prints noindex on the cart, checkout and account pages itself (wc_page_no_robots).
		if ( ! empty( $s['sitemap_exclude_noindex'] ) && 'page' === $post_type && function_exists( 'wc_get_page_id' ) && has_filter( 'wp_robots', 'wc_page_no_robots' ) ) {
			$excluded = array_merge( $excluded, array_filter( array( (int) wc_get_page_id( 'cart' ), (int) wc_get_page_id( 'checkout' ), (int) wc_get_page_id( 'myaccount' ) ), static function ( $id ) { return $id > 0; } ) );
		}
		$excluded = self::with_translations( $excluded, $post_type );
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Explicit administrator-selected sitemap exclusions must be removed before the core sitemap query executes.
		if ( $excluded ) { $args['post__not_in'] = array_values( array_unique( array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $excluded ) ) ); }
		if ( ! empty( $s['sitemap_exclude_noindex'] ) ) {
			$robots_query = false !== strpos( (string) $s['default_robots'], 'noindex' )
				? array( 'relation' => 'AND', array( 'key' => '_arnsmesu_robots', 'compare' => 'EXISTS' ), array( 'key' => '_arnsmesu_robots', 'value' => 'noindex', 'compare' => 'NOT LIKE' ) )
				: array( 'relation' => 'OR', array( 'key' => '_arnsmesu_robots', 'compare' => 'NOT EXISTS' ), array( 'key' => '_arnsmesu_robots', 'value' => 'noindex', 'compare' => 'NOT LIKE' ) );
			// The robots value counts only where this plugin prints it (ARNSMESU_Meta::is_enabled()):
			// a page whose SEO output is off keeps the robots of WordPress, so it stays in the sitemap.
			$seo_off = ! empty( $s['seo_enabled'] )
				? array( 'key' => '_arnsmesu_seo_mode', 'value' => 'disabled' )
				: array( 'relation' => 'OR', array( 'key' => '_arnsmesu_seo_mode', 'compare' => 'NOT EXISTS' ), array( 'key' => '_arnsmesu_seo_mode', 'value' => 'enabled', 'compare' => '!=' ) );
			$robots_query = array( 'relation' => 'OR', $seo_off, $robots_query );
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sitemap output must honor the plugin's explicit per-content noindex setting.
			$args['meta_query'] = ! empty( $args['meta_query'] )
				? array( 'relation' => 'AND', $args['meta_query'], $robots_query )
				: $robots_query;
		}
		$args['has_password'] = false;
		return $args;
	}

	public static function max_urls( $max_urls, $object_type ) {
		if ( ! self::controls_sitemap() ) { return $max_urls; }
		$s = ARNSMESU_Admin::get_settings();
		$limit = isset( $s['sitemap_max_urls'] ) ? absint( $s['sitemap_max_urls'] ) : 1000;
		return max( 100, min( 2000, $limit ) );
	}

	public static function robots( $output, $public ) {
		if ( ! $public || ! self::controls_sitemap() || false !== stripos( $output, 'Sitemap:' ) ) { return $output; }
		return rtrim( $output ) . "\nSitemap: " . esc_url_raw( home_url( '/wp-sitemap.xml' ) ) . "\n";
	}

	public static function excluded_ids( $value ) {
		$ids = array_map( 'absint', preg_split( '/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY ) );
		return array_values( array_filter( array_unique( $ids ) ) );
	}

	/**
	 * Excluded IDs with their translations in every language of a multilingual
	 * site (WPML, Polylang; VDX-D-03): an excluded page is left out of the sitemap
	 * of each language. Unchanged on a single-language site.
	 *
	 * @param int[]  $ids       Excluded IDs.
	 * @param string $post_type Post type of the sitemap page.
	 * @return int[]
	 */
	private static function with_translations( array $ids, $post_type ) {
		$languages = class_exists( 'ARNSMESU_Multilingual' ) ? ARNSMESU_Multilingual::languages() : array();
		if ( ! $languages ) {
			return $ids;
		}
		$all = $ids;
		foreach ( $ids as $id ) {
			if ( get_post_type( $id ) !== $post_type ) {
				continue;
			}
			foreach ( $languages as $language ) {
				$all[] = ARNSMESU_Multilingual::object_id( $id, $post_type, $language );
			}
		}
		return array_values( array_unique( $all ) );
	}

	private static function has_public_content( $post_type ) {
		$counts = wp_count_posts( $post_type );
		return isset( $counts->publish ) && (int) $counts->publish > 0;
	}
}
