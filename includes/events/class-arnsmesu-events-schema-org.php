<?php
/**
 * Events: the Event node of an event page in the plugin's schema graph (arnsmesu_schema_graph;
 * bilet-e/ONERI.md K12).
 *
 * One Event per date (the first ten that have not ended, else the last one): name,
 * description, image, page, startDate and endDate with the offset of the date's time zone
 * (only the day for a whole-day date), eventStatus (EventScheduled, EventCancelled,
 * EventPostponed, EventRescheduled with previousStartDate), eventAttendanceMode, location
 * (Place with its PostalAddress and geo, and/or VirtualLocation), offers (a ticket type
 * on sale: price, currency, InStock or SoldOut, validFrom), organizer and performers.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Schema_Org {

	/** Most dates of one event in the graph. */
	const MAX_DATES = 10;

	/**
	 * arnsmesu_schema_graph: adds the Event nodes of a public event.
	 *
	 * @param array $data    The graph (@context, @graph).
	 * @param int   $post_id Post the graph describes.
	 * @return array
	 */
	public static function graph( $data, $post_id ) {
		if ( ! is_array( $data ) || ! isset( $data['@graph'] ) || ! is_array( $data['@graph'] ) || ! ARNSMESU_Events_Post_Types::is_public_event( (int) $post_id ) ) {
			return $data;
		}
		foreach ( self::nodes( (int) $post_id ) as $node ) {
			$data['@graph'][] = $node;
		}
		return $data;
	}

	/**
	 * The Event nodes of an event.
	 *
	 * @param int $post_id Event post (any language).
	 * @return array[]
	 */
	public static function nodes( $post_id ) {
		$dates = ARNSMESU_Events_Occurrences::for_event( $post_id );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$shown = array_values(
			array_filter(
				$dates,
				static function ( $date ) use ( $now ) {
					return $date['end_utc'] >= $now;
				}
			)
		);
		$shown = $shown ? array_slice( $shown, 0, self::MAX_DATES ) : array_slice( $dates, -1 );
		$nodes = array();
		foreach ( $shown as $date ) {
			$nodes[] = self::node( $post_id, $date );
		}
		return $nodes;
	}

	/**
	 * One Event node.
	 *
	 * @param int   $post_id Event post.
	 * @param array $date    Date row.
	 * @return array
	 */
	private static function node( $post_id, array $date ) {
		$url    = (string) get_permalink( $post_id );
		$mode   = (string) get_post_meta( ARNSMESU_Events_Post_Types::original_id( $post_id ), ARNSMESU_Events_Post_Types::META_MODE, true );
		$mode   = in_array( $mode, ARNSMESU_Events_Post_Types::MODES, true ) ? $mode : 'offline';
		$modes  = array(
			'offline' => 'OfflineEventAttendanceMode',
			'online'  => 'OnlineEventAttendanceMode',
			'mixed'   => 'MixedEventAttendanceMode',
		);
		$status = 'EventScheduled';
		if ( 'cancelled' === $date['status'] ) {
			$status = 'EventCancelled';
		} elseif ( 'postponed' === $date['status'] ) {
			$status = 'EventPostponed';
		} elseif ( ! empty( $date['previous_start_utc'] ) ) {
			$status = 'EventRescheduled';
		}
		$node = array(
			'@type'               => 'Event',
			'@id'                 => $url . '#event-' . (int) $date['id'],
			'name'                => wp_strip_all_tags( get_the_title( $post_id ) ),
			'description'         => wp_strip_all_tags( get_the_excerpt( $post_id ) ),
			'url'                 => $url,
			'startDate'           => self::time( $date, 'start' ),
			'endDate'             => self::time( $date, 'end' ),
			'eventStatus'         => 'https://schema.org/' . $status,
			'eventAttendanceMode' => 'https://schema.org/' . $modes[ $mode ],
		);
		if ( 'EventRescheduled' === $status ) {
			$node['previousStartDate'] = ( new DateTimeImmutable( $date['previous_start_utc'], new DateTimeZone( 'UTC' ) ) )->setTimezone( ARNSMESU_Events_Occurrences::zone( $date ) )->format( DATE_W3C );
		}
		$image = get_the_post_thumbnail_url( $post_id, 'full' );
		if ( $image ) {
			$node['image'] = array( $image );
		}
		$location = self::location( $post_id, $mode );
		if ( $location ) {
			$node['location'] = 1 === count( $location ) ? $location[0] : $location;
		}
		$offers = self::offers( $post_id, $date, $url );
		if ( $offers ) {
			$node['offers'] = $offers;
		}
		$organizer = (string) get_post_meta( $post_id, ARNSMESU_Events_Post_Types::META_ORGANIZER, true );
		if ( '' !== $organizer ) {
			$node['organizer'] = array(
				'@type' => 'Organization',
				'name'  => $organizer,
			);
		}
		$performers = array_filter( array_map( 'trim', explode( "\n", (string) get_post_meta( $post_id, ARNSMESU_Events_Post_Types::META_PERFORMERS, true ) ) ), 'strlen' );
		if ( $performers ) {
			$node['performer'] = array_values(
				array_map(
					static function ( $name ) {
						return array(
							'@type' => 'PerformingGroup',
							'name'  => $name,
						);
					},
					$performers
				)
			);
		}
		return array_filter(
			$node,
			static function ( $value ) {
				return '' !== $value && array() !== $value;
			}
		);
	}

	/**
	 * A start or end in ISO 8601 with the offset of the date's zone (a day for a whole-day date).
	 *
	 * @param array  $date Date row.
	 * @param string $edge start or end.
	 * @return string
	 */
	private static function time( array $date, $edge ) {
		if ( ! empty( $date['all_day'] ) ) {
			return substr( (string) $date[ $edge . '_local' ], 0, 10 );
		}
		return ( new DateTimeImmutable( $date[ $edge . '_utc' ], new DateTimeZone( 'UTC' ) ) )->setTimezone( ARNSMESU_Events_Occurrences::zone( $date ) )->format( DATE_W3C );
	}

	/**
	 * The places of an event: the venue (Place) and/or the online link (VirtualLocation).
	 *
	 * @param int    $post_id Event post.
	 * @param string $mode    Attendance mode.
	 * @return array[]
	 */
	private static function location( $post_id, $mode ) {
		$places = array();
		$venue  = ARNSMESU_Events_Post_Types::venue( $post_id );
		if ( $venue && 'online' !== $mode ) {
			$place = array(
				'@type' => 'Place',
				'name'  => $venue['name'],
			);
			if ( '' !== $venue['address'] || '' !== $venue['city'] || '' !== $venue['country'] ) {
				$place['address'] = array_filter(
					array(
						'@type'           => 'PostalAddress',
						'streetAddress'   => $venue['address'],
						'addressLocality' => $venue['city'],
						'addressCountry'  => $venue['country'],
					),
					'strlen'
				);
			}
			if ( is_numeric( $venue['lat'] ) && is_numeric( $venue['lng'] ) ) {
				$place['geo'] = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $venue['lat'],
					'longitude' => (float) $venue['lng'],
				);
			}
			$places[] = $place;
		}
		$online = (string) get_post_meta( ARNSMESU_Events_Post_Types::original_id( $post_id ), ARNSMESU_Events_Post_Types::META_ONLINE_URL, true );
		if ( '' !== $online && 'offline' !== $mode ) {
			$places[] = array(
				'@type' => 'VirtualLocation',
				'url'   => $online,
			);
		}
		return $places;
	}

	/**
	 * The offers of a date: one per ticket type of the event.
	 *
	 * @param int    $post_id Event post.
	 * @param array  $date    Date row.
	 * @param string $url     Event page.
	 * @return array[]
	 */
	private static function offers( $post_id, array $date, $url ) {
		if ( ! ARNSMESU_Events_Post_Types::sells( $post_id ) ) {
			return array();
		}
		$rows     = ARNSMESU_Events_Stock::rows( (int) $date['id'] );
		$zone     = ARNSMESU_Events_Occurrences::zone( $date );
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		$offers   = array();
		foreach ( ARNSMESU_Events_Post_Types::sale_types( $post_id ) as $key => $type ) {
			$left  = ARNSMESU_Events_Stock::left( $rows, $key );
			$offer = array(
				'@type'        => 'Offer',
				'name'         => $type['name'],
				'price'        => number_format( (float) $type['price'], 2, '.', '' ),
				'availability' => 'https://schema.org/' . ( 0 === $left || 'scheduled' !== $date['status'] ? 'SoldOut' : 'InStock' ),
				'url'          => $url,
			);
			if ( '' !== $currency ) {
				$offer['priceCurrency'] = $currency;
			}
			if ( '' !== $type['sale_start'] ) {
				$offer['validFrom'] = ( new DateTimeImmutable( $type['sale_start'], $zone ) )->format( DATE_W3C );
			}
			$offers[] = $offer;
		}
		return $offers;
	}
}
