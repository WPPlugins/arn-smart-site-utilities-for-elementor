<?php
/**
 * Bookings (VDX-F-072 c): the bookings demos of the setup wizard — the bookings writer of the
 * demo installer (includes/bookings/demo/writer.php; the installer is ARNSMESU_Setup_Demo).
 *
 * The bookings site types (includes/setup-types/healthcare.php, law.php, fitness-beauty.php,
 * portfolio-creative.php and their variants) run the installer's demo steps after their own
 * step "bookings_setup" (ARNSMESU_Setup_Wizard_Bookings: the services and opening hours on the
 * Calendar). The installer makes the records, images, pages and menus; this class adds what
 * belongs to the bookings demos:
 *   - setup(): the content types of the demo are WordPress's own (the posts of the law demos'
 *     Insights and their category); this plugin has no Dynamic Content, so the plan's other
 *     records and profiles are cards on the pages (ARNSMESU_Bookings_Demo_Pages);
 *   - after_pages(): a page of the demo that is a client gallery gets its WordPress password,
 *     and a page the plan keeps out of search engines gets "noindex" (the page's own robots
 *     setting, _arnsmesu_robots) — only on the pages this run made.
 * Undo setup needs nothing of its own: the pages, with their password and robots setting, go to
 * the Trash with the installer's pages.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Demo {

	/** WordPress's own content types a demo may hold records of, with their taxonomies. */
	const WP_TYPES = array(
		'post' => array( 'category' ),
	);

	/** Page meta of the page's robots setting (ARNSMESU_Meta). */
	const ROBOTS_META = '_arnsmesu_robots';

	/** The robots setting of a page the plan keeps out of search engines. */
	const NOINDEX = 'noindex,follow';

	/**
	 * Writer "setup": the WordPress content types and taxonomies of the demo's content model.
	 * Nothing is turned on: they are always there. A travel demo's unit or tour type is set up by
	 * the bookings module (ARNSMESU_Bookings_Demo_Travel::setup()).
	 *
	 * @param array $context Step context (ARNSMESU_Setup_Demo::context()).
	 * @return array types and taxonomies.
	 */
	public static function setup( array $context ) {
		$travel = ARNSMESU_Bookings_Demo_Travel::setup( $context );
		if ( null !== $travel ) {
			return $travel;
		}
		$model      = isset( $context['data']['content_model'] ) && is_array( $context['data']['content_model'] ) ? $context['data']['content_model'] : array();
		$types      = array();
		$taxonomies = array();
		foreach ( isset( $model['types'] ) ? (array) $model['types'] : array() as $type ) {
			$key = is_array( $type ) && isset( $type['key'] ) ? (string) $type['key'] : '';
			if ( isset( self::WP_TYPES[ $key ] ) ) {
				$types[] = $key;
			}
		}
		foreach ( isset( $model['taxonomies'] ) ? (array) $model['taxonomies'] : array() as $taxonomy ) {
			$key = is_array( $taxonomy ) && isset( $taxonomy['key'] ) ? (string) $taxonomy['key'] : '';
			foreach ( $types as $type ) {
				if ( in_array( $key, self::WP_TYPES[ $type ], true ) ) {
					$taxonomies[] = $key;
				}
			}
		}

		return array(
			'types'      => array_values( array_unique( $types ) ),
			'taxonomies' => array_values( array_unique( $taxonomies ) ),
		);
	}

	/**
	 * Writer "after_pages": on the pages this run made, the password of a client gallery (with a
	 * note that names it, so the site owner can try the page and change it) and "noindex" where
	 * the plan keeps a page out of search engines.
	 *
	 * @param array $context Pages context (ARNSMESU_Setup_Demo_Pages).
	 * @return void
	 */
	public static function after_pages( array $context ) {
		foreach ( isset( $context['data']['pages'] ) ? (array) $context['data']['pages'] : array() as $page ) {
			$key     = is_array( $page ) && isset( $page['key'] ) ? sanitize_key( (string) $page['key'] ) : '';
			$page_id = '' !== $key && isset( $context['made'][ $key ] ) ? (int) $context['made'][ $key ] : 0;
			if ( $page_id < 1 ) {
				continue;
			}
			$password = isset( $page['password'] ) && is_string( $page['password'] ) ? trim( $page['password'] ) : '';
			if ( '' !== $password && '' === (string) get_post_field( 'post_password', $page_id ) ) {
				// The title before the password: outside wp-admin a protected page's title says "Protected".
				$title = get_the_title( $page_id );
				wp_update_post(
					wp_slash(
						array(
							'ID'            => $page_id,
							'post_password' => $password,
						)
					)
				);
				ARNSMESU_Setup_Demo::note(
					/* translators: 1: page title, 2: sample password. */
					sprintf( __( 'The page "%1$s" is protected with the sample password "%2$s". Change it before you send the link to a client.', 'arn-smart-site-utilities-for-elementor' ), $title, $password )
				);
			}
			if ( ! empty( $page['noindex'] ) && '' === (string) get_post_meta( $page_id, self::ROBOTS_META, true ) ) {
				update_post_meta( $page_id, self::ROBOTS_META, self::NOINDEX );
			}
		}
	}
}
