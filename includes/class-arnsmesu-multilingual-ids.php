<?php
/**
 * Multilingual sites (VDX-D-03): the term and menu IDs and the category slugs that widgets keep
 * in their settings, read in the language of the request.
 *
 * WPML and Polylang copy the settings of a page to its translation, so a translated page names
 * the terms and menus of its original. The widgets read them through this class and get their
 * translations in the visitor's language; an ID without a translation stays itself. The plugin is
 * asked through ARNSMESU_Multilingual. Without a multilingual plugin, or in a request without a
 * language, every function returns its input as it is.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Multilingual_Ids {

	/**
	 * Whether IDs are read in a language: a multilingual plugin runs and the request has one.
	 *
	 * @return bool
	 */
	private static function in_language() {
		return class_exists( 'ARNSMESU_Multilingual' ) && '' !== ARNSMESU_Multilingual::current_language();
	}

	/**
	 * IDs of one post type, one taxonomy or of menus, in the language of the request.
	 *
	 * @param array  $ids  Post, term or menu IDs; the keys are kept.
	 * @param string $type Post type, taxonomy or nav_menu.
	 * @return array
	 */
	public static function ids( array $ids, $type ) {
		if ( ! $ids || ! self::in_language() ) {
			return $ids;
		}
		$translated = array();
		foreach ( $ids as $key => $id ) {
			$translated[ $key ] = ARNSMESU_Multilingual::object_id( $id, $type );
		}
		return $translated;
	}

	/**
	 * The slug of a term in the language of the request: the slug of a term in another language
	 * becomes the slug of the term's translation. A slug that names no term stays.
	 *
	 * @param string $slug     Term slug.
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	public static function term_slug( $slug, $taxonomy ) {
		if ( '' === (string) $slug || ! self::in_language() ) {
			return $slug;
		}
		global $wpdb;
		// The terms of every language: WPML and Polylang limit get_terms() and get_term_by() to the
		// language of the request, where the slug of another language's term is not found.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The term of every language, read once per widget.
		$term_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT t.term_id FROM {$wpdb->terms} AS t INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1",
				(string) $taxonomy,
				(string) $slug
			)
		);
		if ( ! $term_id ) {
			return $slug;
		}
		$translated = ARNSMESU_Multilingual::object_id( $term_id, $taxonomy );
		$term       = $translated !== $term_id ? get_term( $translated, $taxonomy ) : null;
		return $term instanceof WP_Term ? $term->slug : $slug;
	}
}
