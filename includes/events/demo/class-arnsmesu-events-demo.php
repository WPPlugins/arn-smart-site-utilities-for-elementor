<?php
/**
 * Events (VDX-F-072 e): the callbacks of the events writer (includes/events/demo/writer.php) and the
 * helpers the writers of the 4.0.0-e demos share (the donations and education writers use them too).
 *
 * The events, campaigns and courses of these demos are posts of the modules' own post types. Each
 * writer makes them in its "setup" callback, from its own key of the install data, with the
 * modules' own write functions (the event box's ARNSMESU_Events_Editor::write(), the campaign
 * box's ARNSMESU_Donations_Editor::write() …), and gives the installer its post types and
 * taxonomies (the journal keeps them). They are made like the installer's records:
 *   - every post is recorded for Undo setup (backup kind demo_records, deleted for good) right
 *     after it is made and gets its demo key last, when its module fields are written; a post the
 *     site has already for a key is never changed, so a second run makes nothing twice;
 *   - a term the taxonomy has already (by slug) is used as it is, a new one is marked for Undo
 *     setup (deleted while no post uses it);
 *   - the featured image is the imported demo image, or a placeholder slot (_arnsmesu_demo_media)
 *     the demo images step fills when the pack comes;
 *   - dates are relative to the install ("in_days"), in the site's time zone.
 * The events writer:
 *   setup  the module's tables (made on this admin request when they are not there yet), the
 *          event categories and venues, and the events with their dates, places and ticket types;
 *   parts  "new:ev-list" (ARN Event List: the list or the month calendar, a category);
 *   undo   the date rows of the deleted sample events (prune_dates()).
 * A sample event that sold since (an order or a ticket) is the site's: Undo setup keeps it
 * (keep_post()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Demo {

	/** Install data key of the events. */
	const EVENTS = 'events';

	/** Install data key of the terms the writers make: taxonomy => list of {slug, name, description, meta}. */
	const TERMS = 'module_terms';

	/* Writer callbacks ------------------------------------------------------------------------- */

	/**
	 * Writer "setup": the event categories and venues and the events, while the events module is
	 * on (a note says how to add them when it is off).
	 *
	 * @param array $context ARNSMESU_Setup_Demo::context().
	 * @return array|WP_Error Post types and taxonomies of the demo (ARNSMESU_Setup_Demo_Content::setup()).
	 */
	public static function setup( array $context ) {
		$events = isset( $context['data'][ self::EVENTS ] ) && is_array( $context['data'][ self::EVENTS ] ) ? $context['data'][ self::EVENTS ] : array();
		if ( ! $events ) {
			return array();
		}
		if ( ! ARNSMESU_Events::enabled( ARNSMESU_Admin::get_settings() ) ) {
			ARNSMESU_Setup_Demo::note( __( 'The sample events were not added because Events is off. Turn on "Events and tickets" and apply again to add them.', 'arn-smart-site-utilities-for-elementor' ) );
			return array();
		}
		ARNSMESU_Events_Schema::admin_upgrade();
		if ( ! ARNSMESU_Events_Schema::ready() ) {
			return new WP_Error( 'arnsmesu_tk_demo_tables', __( 'The event tables could not be created. Check that the database user may create tables, then apply the setup again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! post_type_exists( ARNSMESU_Events_Post_Types::POST_TYPE ) ) {
			ARNSMESU_Events_Post_Types::register();
		}
		self::terms( $context['data'], array( ARNSMESU_Events_Post_Types::VENUE => ARNSMESU_Events_Post_Types::VENUE_FIELDS ) );

		$made = 0;
		foreach ( $events as $event ) {
			if ( ! is_array( $event ) || empty( $event['id'] ) || empty( $event['title'] ) ) {
				continue;
			}
			$post_id = self::post( ARNSMESU_Events_Post_Types::POST_TYPE, $event, $context );
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			if ( ! $post_id ) {
				continue;
			}
			ARNSMESU_Events_Editor::write( $post_id, self::event_input( $event ) );
			ARNSMESU_Setup_Demo::set_key( $post_id, $context['demo'], (string) $event['id'] );
			++$made;
		}
		if ( $made ) {
			/* translators: %d: number of sample events. */
			ARNSMESU_Setup_Demo::note( sprintf( _n( '%d sample event was added. Its dates, places and prices are examples: edit them before publishing.', '%d sample events were added. Their dates, places and prices are examples: edit them before publishing.', $made, 'arn-smart-site-utilities-for-elementor' ), $made ) );
		}
		return array(
			'types'      => array( ARNSMESU_Events_Post_Types::POST_TYPE ),
			'taxonomies' => array( ARNSMESU_Events_Post_Types::CATEGORY, ARNSMESU_Events_Post_Types::VENUE ),
		);
	}

	/**
	 * Writer part "new:ev-list": ARN Event List.
	 *
	 * @param array $section Data section.
	 * @param array $texts   Data texts.
	 * @param array $context Pages context (ARNSMESU_Setup_Demo_Pages).
	 * @return array Elementor elements.
	 */
	public static function part( array $section, array $texts, array $context ) {
		$settings = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
		return array(
			ARNSMESU_Setup_Demo_Pages::widget(
				'arnsmesu-event-list',
				array(
					'view'     => isset( $settings['view'] ) && 'month' === $settings['view'] ? 'month' : 'list',
					'limit'    => isset( $settings['limit'] ) ? max( 1, min( 50, (int) $settings['limit'] ) ) : 10,
					'category' => isset( $settings['category'] ) ? sanitize_title( (string) $settings['category'] ) : '',
					'filters'  => empty( $settings['filters'] ) ? '' : 'yes',
				)
			),
		);
	}

	/**
	 * Writer "undo": the date rows of the sample events Undo setup deleted.
	 *
	 * @param array $journal The journal of the undone apply.
	 * @return void
	 */
	public static function undo( $journal ) {
		self::prune_dates();
	}

	/**
	 * The date rows (and their places) of events that are gone and sold nothing: no order and no
	 * ticket refers to the date. A deleted event leaves its dates behind (the module keeps the rows
	 * of what was sold); Undo setup of a demo removes the dates of its sample events, which nobody
	 * could buy from once they were deleted.
	 *
	 * @return int Date rows removed.
	 */
	public static function prune_dates() {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::ready() ) {
			return 0;
		}
		$occurrences = ARNSMESU_Events_Schema::table( 'occurrences' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; Undo setup only.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT o.id FROM %i o LEFT JOIN %i p ON p.ID = o.event_id WHERE p.ID IS NULL AND NOT EXISTS ( SELECT 1 FROM %i r WHERE r.occurrence_id = o.id ) AND NOT EXISTS ( SELECT 1 FROM %i t WHERE t.occurrence_id = o.id )',
				$occurrences,
				$wpdb->posts,
				ARNSMESU_Events_Schema::table( 'orders' ),
				ARNSMESU_Events_Schema::table( 'tickets' )
			)
		);
		$ids = array_map( 'intval', (array) $ids );
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; Undo setup only.
			$wpdb->delete( ARNSMESU_Events_Schema::table( 'stock' ), array( 'occurrence_id' => $id ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; Undo setup only.
			$wpdb->delete( $occurrences, array( 'id' => $id ) );
			ARNSMESU_Events_Occurrences::forget( $id );
		}
		return count( $ids );
	}

	/**
	 * Filter "arnsmesu/setup/keep_post" (ARNSMESU_Setup_Wizard_Apply::keeps()): Undo setup keeps
	 * a sample event that sold since the apply: an order or a ticket refers to one of its dates.
	 * Its dates stay with it.
	 *
	 * @param bool   $keep    Whether another module keeps the post.
	 * @param int    $post_id Post the setup made.
	 * @param string $kind    Backup kind.
	 * @return bool
	 */
	public static function keep_post( $keep, $post_id, $kind ) {
		global $wpdb;
		if ( $keep || ARNSMESU_Events_Post_Types::POST_TYPE !== get_post_type( $post_id ) || ! ARNSMESU_Events_Schema::ready() ) {
			return $keep;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; Undo setup only.
		$sold = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT o.id FROM %i o WHERE o.event_id = %d AND ( EXISTS ( SELECT 1 FROM %i r WHERE r.occurrence_id = o.id ) OR EXISTS ( SELECT 1 FROM %i t WHERE t.occurrence_id = o.id ) ) LIMIT 1',
				ARNSMESU_Events_Schema::table( 'occurrences' ),
				(int) $post_id,
				ARNSMESU_Events_Schema::table( 'orders' ),
				ARNSMESU_Events_Schema::table( 'tickets' )
			)
		);
		return null !== $sold;
	}

	/* Shared helpers of the 4.0.0-e writers ------------------------------------------------------ */

	/**
	 * The terms of the install data's TERMS key: a term the taxonomy has (by slug) is used as it
	 * is; a new one is added (under its parent's slug when it has one) and marked for Undo setup,
	 * with the term meta the module allows. A taxonomy that is not registered is left out.
	 *
	 * @param array $data      Install data.
	 * @param array $meta_keys Taxonomy => term meta keys a new term may get from its "meta".
	 * @return int Terms added.
	 */
	public static function terms( array $data, array $meta_keys = array() ) {
		$added = 0;
		foreach ( isset( $data[ self::TERMS ] ) && is_array( $data[ self::TERMS ] ) ? $data[ self::TERMS ] : array() as $taxonomy => $terms ) {
			$taxonomy = (string) $taxonomy;
			if ( ! taxonomy_exists( $taxonomy ) || ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				if ( ! is_array( $term ) || empty( $term['slug'] ) || empty( $term['name'] ) || ARNSMESU_Setup_Demo::term_id_for( $taxonomy, (string) $term['slug'] ) ) {
					continue;
				}
				$parent = isset( $term['parent'] ) ? ARNSMESU_Setup_Demo::term_id_for( $taxonomy, (string) $term['parent'] ) : 0;
				$made   = wp_insert_term(
					(string) $term['name'],
					$taxonomy,
					array(
						'slug'        => sanitize_title( (string) $term['slug'] ),
						'description' => isset( $term['description'] ) ? (string) $term['description'] : '',
						'parent'      => $parent,
					)
				);
				if ( is_wp_error( $made ) ) {
					continue;
				}
				$term_id = (int) $made['term_id'];
				ARNSMESU_Setup_Demo::mark_term( $term_id );
				$allowed = isset( $meta_keys[ $taxonomy ] ) ? (array) $meta_keys[ $taxonomy ] : array();
				foreach ( isset( $term['meta'] ) && is_array( $term['meta'] ) ? $term['meta'] : array() as $key => $value ) {
					if ( in_array( (string) $key, $allowed, true ) && is_scalar( $value ) && '' !== (string) $value ) {
						update_term_meta( $term_id, (string) $key, sanitize_text_field( (string) $value ) );
					}
				}
				++$added;
			}
		}
		return $added;
	}

	/**
	 * A sample post of a module's post type: published (dated "posted_days_ago" before the
	 * install), with its terms (slugs of the record's "terms") and its featured image or the
	 * placeholder slot of its "image", recorded for Undo setup. The caller writes the module
	 * fields, then the demo key (ARNSMESU_Setup_Demo::set_key()).
	 *
	 * @param string $post_type Post type.
	 * @param array  $record    Data record: id, title, slug, excerpt, content, menu_order, image, terms, dates.
	 * @param array  $context   Step context (demo).
	 * @return int|WP_Error Post ID; 0 when the demo made this record before.
	 */
	public static function post( $post_type, array $record, array $context ) {
		if ( ARNSMESU_Setup_Demo::post_id_for( $context['demo'], (string) $record['id'] ) ) {
			return 0;
		}
		$image = isset( $record['image'] ) && is_string( $record['image'] ) ? $record['image'] : '';
		$thumb = '' !== $image ? ARNSMESU_Setup_Demo::image_for( $image ) : 0;
		$ago   = isset( $record['dates']['posted_days_ago'] ) ? max( 0, (int) $record['dates']['posted_days_ago'] ) : 0;
		$time  = time() - $ago * DAY_IN_SECONDS;

		$post_id = wp_insert_post(
			array(
				'post_type'      => (string) $post_type,
				'post_status'    => 'publish',
				'post_title'     => (string) $record['title'],
				'post_name'      => isset( $record['slug'] ) ? sanitize_title( (string) $record['slug'] ) : '',
				'post_content'   => isset( $record['content'] ) ? (string) $record['content'] : '',
				'post_excerpt'   => isset( $record['excerpt'] ) ? (string) $record['excerpt'] : '',
				'post_author'    => get_current_user_id(),
				'menu_order'     => isset( $record['menu_order'] ) ? (int) $record['menu_order'] : 0,
				'post_date'      => wp_date( 'Y-m-d H:i:s', $time ),
				'post_date_gmt'  => gmdate( 'Y-m-d H:i:s', $time ),
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'meta_input'     => array(
					ARNSMESU_Setup_Demo::MEDIA_META => array(
						'thumbnail' => array(
							'images' => '' !== $image ? array( $image ) : array(),
							'value'  => $thumb,
						),
						'fields'    => array(),
					),
				),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$post_id = (int) $post_id;
		ARNSMESU_Setup_Demo::remember( ARNSMESU_Setup_Demo::KIND_RECORDS, $post_id );

		foreach ( isset( $record['terms'] ) && is_array( $record['terms'] ) ? $record['terms'] : array() as $taxonomy => $slugs ) {
			if ( ! taxonomy_exists( (string) $taxonomy ) ) {
				continue;
			}
			$ids = array();
			foreach ( (array) $slugs as $slug ) {
				$term_id = ARNSMESU_Setup_Demo::term_id_for( (string) $taxonomy, (string) $slug );
				if ( $term_id ) {
					$ids[] = $term_id;
				}
			}
			if ( $ids ) {
				wp_set_object_terms( $post_id, $ids, (string) $taxonomy );
			}
		}
		if ( $thumb ) {
			set_post_thumbnail( $post_id, $thumb );
		}
		return $post_id;
	}

	/**
	 * A local date and time some days after the install, in the site's time zone.
	 *
	 * @param int    $days Days after today.
	 * @param string $time Local time "H:i" ('' for the date alone).
	 * @return string "Y-m-d H:i", or "Y-m-d" without a time.
	 */
	public static function local( $days, $time = '' ) {
		$date = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+' . max( 0, (int) $days ) . ' days' )->format( 'Y-m-d' );
		$time = is_string( $time ) && 1 === preg_match( '/^\d{2}:\d{2}$/D', $time ) ? $time : '';
		return '' === $time ? $date : $date . ' ' . $time;
	}

	/* Events --------------------------------------------------------------------------------------- */

	/**
	 * The event box's fields of a data event (ARNSMESU_Events_Editor::write()): start and end from
	 * "when" ({in_days, start, end, end_days, all_day}), attendance, the tickets switch, the pool
	 * of places and the ticket types (sale end "sale_end_days" before the start).
	 *
	 * @param array $event Data event.
	 * @return array
	 */
	private static function event_input( array $event ) {
		$when    = isset( $event['when'] ) && is_array( $event['when'] ) ? $event['when'] : array();
		$days    = isset( $when['in_days'] ) ? (int) $when['in_days'] : 14;
		$all_day = ! empty( $when['all_day'] );
		$types   = array();
		foreach ( isset( $event['types'] ) && is_array( $event['types'] ) ? $event['types'] : array() as $type ) {
			if ( ! is_array( $type ) ) {
				continue;
			}
			if ( isset( $type['sale_end_days'] ) ) {
				$type['sale_end'] = self::local( max( 0, $days - (int) $type['sale_end_days'] ), '23:59' );
			}
			unset( $type['sale_end_days'] );
			$types[] = $type;
		}

		return array(
			'start'      => self::local( $days, $all_day ? '' : ( isset( $when['start'] ) ? (string) $when['start'] : '19:00' ) ),
			'end'        => self::local( $days + ( isset( $when['end_days'] ) ? max( 0, (int) $when['end_days'] ) : 0 ), $all_day ? '' : ( isset( $when['end'] ) ? (string) $when['end'] : '21:00' ) ),
			'timezone'   => '',
			'all_day'    => $all_day ? '1' : '',
			'mode'       => isset( $event['mode'] ) ? (string) $event['mode'] : 'offline',
			'online_url' => isset( $event['online_url'] ) ? (string) $event['online_url'] : '',
			'organizer'  => isset( $event['organizer'] ) ? (string) $event['organizer'] : '',
			'performers' => isset( $event['performers'] ) ? (string) $event['performers'] : '',
			'tickets'    => empty( $event['tickets'] ) ? '' : '1',
			'capacity'   => isset( $event['capacity'] ) ? (string) (int) $event['capacity'] : '',
			'types'      => $types,
		);
	}
}
