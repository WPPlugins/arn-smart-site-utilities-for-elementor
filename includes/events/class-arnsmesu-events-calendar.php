<?php
/**
 * Events: the event list and the month calendar (bilet-e/ONERI.md K12).
 *
 * [arnsmesu_events view="list|month" limit="10" category="<slug>" venue="<slug>" filters="yes"]
 * and the Elementor widget "ARN Event List" (widgets/class-arnsmesu-elementor-event-list.php)
 * draw templates/events/event-list.php: the coming dates of public events (the list, paged)
 * or the dates of one month (the calendar, with links to the month before and after), and a
 * filter form of category, venue and month that the visitor sends as GET arguments
 * (shareable, cache friendly). The query runs on the server on the date table joined with the
 * posts; the categories and venues are matched on the events of the default language,
 * titles and links come in the visitor's language.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Calendar {

	/** Shortcode of the list and the calendar. */
	const SHORTCODE = 'arnsmesu_events';

	/** GET arguments of the filters and the page. */
	const ARG_CATEGORY = 'arnvx_ev_cat';
	const ARG_VENUE    = 'arnvx_ev_venue';
	const ARG_MONTH    = 'arnvx_ev_month';
	const ARG_PAGE     = 'arnvx_ev_page';

	/** Most dates of one month or one list page. */
	const MAX_ROWS = 200;

	/**
	 * Hooks the shortcode (front end, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * [arnsmesu_events].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'view'     => 'list',
				'limit'    => 10,
				'category' => '',
				'venue'    => '',
				'filters'  => 'yes',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		return self::render(
			array(
				'view'     => 'month' === $atts['view'] ? 'month' : 'list',
				'limit'    => max( 1, min( 50, (int) $atts['limit'] ) ),
				'category' => sanitize_title( (string) $atts['category'] ),
				'venue'    => sanitize_title( (string) $atts['venue'] ),
				'filters'  => 'no' !== $atts['filters'],
			)
		);
	}

	/**
	 * The list or the month calendar.
	 *
	 * @param array $args view, limit, category, venue, filters (bool).
	 * @return string HTML.
	 */
	public static function render( array $args ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters of a public list.
		$category = isset( $_GET[ self::ARG_CATEGORY ] ) ? sanitize_title( wp_unslash( $_GET[ self::ARG_CATEGORY ] ) ) : (string) $args['category'];
		$venue    = isset( $_GET[ self::ARG_VENUE ] ) ? sanitize_title( wp_unslash( $_GET[ self::ARG_VENUE ] ) ) : (string) $args['venue'];
		$month    = isset( $_GET[ self::ARG_MONTH ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ARG_MONTH ] ) ) : '';
		$page     = isset( $_GET[ self::ARG_PAGE ] ) ? max( 1, absint( wp_unslash( $_GET[ self::ARG_PAGE ] ) ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$zone  = wp_timezone();
		$first = 1 === preg_match( '/^\d{4}-\d{2}$/D', $month ) ? DateTimeImmutable::createFromFormat( '!Y-m', $month, $zone ) : false;
		$first = $first ? $first : new DateTimeImmutable( 'first day of this month midnight', $zone );
		$query = array(
			'category' => $category,
			'venue'    => $venue,
		);
		if ( 'month' === $args['view'] ) {
			$query['from']  = $first->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			$query['to']    = $first->modify( 'first day of next month' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			$query['limit'] = self::MAX_ROWS;
		} else {
			$query['upcoming'] = true;
			$query['limit']    = (int) $args['limit'] + 1;
			$query['offset']   = ( $page - 1 ) * (int) $args['limit'];
		}
		$dates = self::query( $query );
		$more  = 'list' === $args['view'] && count( $dates ) > (int) $args['limit'];
		if ( $more ) {
			array_pop( $dates );
		}
		ARNSMESU_Events_Front::enqueue();
		ob_start();
		ARNSMESU_Events_Front::template(
			'event-list.php',
			array(
				'view'       => $args['view'],
				'dates'      => $dates,
				'filters'    => ! empty( $args['filters'] ),
				'category'   => $category,
				'venue'      => $venue,
				'month'      => $first,
				'page'       => $page,
				'more'       => $more,
				'categories' => get_terms( array( 'taxonomy' => ARNSMESU_Events_Post_Types::CATEGORY, 'hide_empty' => true ) ),
				'venues'     => get_terms( array( 'taxonomy' => ARNSMESU_Events_Post_Types::VENUE, 'hide_empty' => true ) ),
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * Dates of public events.
	 *
	 * @param array $args category, venue (slugs), upcoming (bool), from and to (UTC), limit, offset.
	 * @return array[] Date rows.
	 */
	public static function query( array $args ) {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::ready() ) {
			return array();
		}
		$where  = array( 'p.post_type = %s', "p.post_status = 'publish'", "p.post_password = ''" );
		$values = array( ARNSMESU_Events_Schema::table( 'occurrences' ), $wpdb->posts, ARNSMESU_Events_Post_Types::POST_TYPE );
		foreach ( array( 'category' => ARNSMESU_Events_Post_Types::CATEGORY, 'venue' => ARNSMESU_Events_Post_Types::VENUE ) as $key => $taxonomy ) {
			if ( empty( $args[ $key ] ) ) {
				continue;
			}
			$ids = self::events_in( (string) $args[ $key ], $taxonomy );
			if ( ! $ids ) {
				return array();
			}
			$where[] = 'd.event_id IN ( ' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )';
			$values  = array_merge( $values, $ids );
		}
		if ( ! empty( $args['upcoming'] ) ) {
			$where[]  = 'd.end_utc >= %s';
			$values[] = gmdate( 'Y-m-d H:i:s' );
		}
		if ( ! empty( $args['from'] ) && ! empty( $args['to'] ) ) {
			$where[]  = 'd.start_utc < %s AND d.end_utc >= %s';
			$values[] = (string) $args['to'];
			$values[] = (string) $args['from'];
		}
		$values[] = isset( $args['limit'] ) ? (int) $args['limit'] : 10;
		$values[] = isset( $args['offset'] ) ? (int) $args['offset'] : 0;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT d.* FROM %i d INNER JOIN %i p ON p.ID = d.event_id WHERE ' . implode( ' AND ', $where ) . ' ORDER BY d.start_utc ASC, d.id ASC LIMIT %d OFFSET %d', $values ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above; own table joined with the posts.
	}

	/**
	 * The events (default language) of a category or venue slug in the visitor's language.
	 *
	 * @param string $slug     Term slug.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function events_in( $slug, $taxonomy ) {
		$term = get_term_by( 'slug', $slug, $taxonomy );
		if ( ! $term ) {
			return array();
		}
		$ids = get_objects_in_term( (int) $term->term_id, $taxonomy );
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$original = array();
		foreach ( $ids as $id ) {
			$original[] = ARNSMESU_Events_Post_Types::original_id( (int) $id );
		}
		return array_values( array_unique( array_map( 'intval', $original ) ) );
	}
}
