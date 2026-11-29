<?php
/**
 * Listings (VDX-F-072 b): map area searches on the listings' own coordinates. This edition
 * keeps no coordinate table: the latitude and longitude are the fields that play the
 * "lat" and "lng" roles of the type's profile, compared as DECIMAL(9,6) in a meta query.
 * A type whose profile can hide the address ("show_address" role) compares them rounded to
 * two decimals, the point its map draws for a hidden address: narrowing the area again and
 * again would otherwise reveal the exact place. There is no distance (radius) search.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Geo {

	/** How the coordinates are compared. */
	const CAST = 'DECIMAL(9,6)';

	/**
	 * How the coordinates of a type that can hide the address are compared: rounded to two
	 * decimals, as ARNSMESU_Listings_Map::point() draws a listing whose address is hidden.
	 */
	const CAST_APPROX = 'DECIMAL(9,2)';

	/**
	 * A map area from "south,west,north,east" (or the same four numbers in an array).
	 * West may be greater than east: the area then crosses the 180th meridian.
	 *
	 * @param mixed $value Area.
	 * @return array{south:float,west:float,north:float,east:float}|null Null when it is not a valid area.
	 */
	public static function parse_box( $value ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		if ( ! is_array( $value ) || 4 !== count( $value ) ) {
			return null;
		}
		$numbers = array();
		foreach ( array_values( $value ) as $number ) {
			$number = is_scalar( $number ) ? trim( (string) $number ) : '';
			if ( ! is_numeric( $number ) ) {
				return null;
			}
			$numbers[] = round( (float) $number, 6 );
		}
		list( $south, $west, $north, $east ) = $numbers;
		$latitudes_ok  = $south >= -90 && $north <= 90 && $south <= $north;
		$longitudes_ok = $west >= -180 && $west <= 180 && $east >= -180 && $east <= 180;
		if ( ! $latitudes_ok || ! $longitudes_ok ) {
			return null;
		}
		return array(
			'south' => $south,
			'west'  => $west,
			'north' => $north,
			'east'  => $east,
		);
	}

	/**
	 * A meta_query clause for the listings of a type inside a map area. The coordinates of a
	 * type whose profile can hide the address are compared rounded (CAST_APPROX), so an area
	 * finds such a listing by the point its map shows, never by its exact place.
	 *
	 * @param mixed  $box       Area (parse_box()).
	 * @param string $post_type Listing type whose profile names the lat and lng fields.
	 * @return array Empty when the area is not valid or the type has no coordinates.
	 */
	public static function box_meta_query( $box, $post_type ) {
		$box     = is_array( $box ) && isset( $box['south'], $box['west'], $box['north'], $box['east'] ) ? $box : self::parse_box( $box );
		$profile = ARNSMESU_Listings::profile( (string) $post_type );
		if ( null === $box || null === $profile || '' === $profile['roles']['lat'] || '' === $profile['roles']['lng'] ) {
			return array();
		}
		$cast = '' !== $profile['roles']['show_address'] ? self::CAST_APPROX : self::CAST;
		$lat  = array(
			'key'     => $profile['roles']['lat'],
			'value'   => array( $box['south'], $box['north'] ),
			'compare' => 'BETWEEN',
			'type'    => $cast,
		);
		if ( $box['west'] <= $box['east'] ) {
			$lng = array(
				'key'     => $profile['roles']['lng'],
				'value'   => array( $box['west'], $box['east'] ),
				'compare' => 'BETWEEN',
				'type'    => $cast,
			);
		} else {
			$lng = array(
				'relation' => 'OR',
				array(
					'key'     => $profile['roles']['lng'],
					'value'   => $box['west'],
					'compare' => '>=',
					'type'    => $cast,
				),
				array(
					'key'     => $profile['roles']['lng'],
					'value'   => $box['east'],
					'compare' => '<=',
					'type'    => $cast,
				),
			);
		}
		return array(
			'relation' => 'AND',
			$lat,
			$lng,
		);
	}
}
