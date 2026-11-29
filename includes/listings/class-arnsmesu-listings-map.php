<?php
/**
 * Listings (VDX-F-072 b, package LF2): the listings map — marker data from the coordinates
 * of the "lat" and "lng" role fields and the map block (templates/listings/map.php) that
 * assets/js/listings-map.js draws: OpenStreetMap-style raster tiles from the tile address of
 * the settings, no map library.
 *
 * The markers come with the page in a JSON block (at most MAX_MARKERS), so the map makes no
 * request of its own to the site. With "click_to_load" on (the default) no tile is asked for
 * before the visitor presses "Show map". A listing whose address is hidden ("show_address"
 * off) gives coordinates rounded to two decimals and is drawn as a circle.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Map {

	/** Class name of the map block; listings-map.js uses the same prefix (its PREFIX). */
	const CLASS_PREFIX = 'arnsmesu-lst-map';

	/** Most markers of one map. */
	const MAX_MARKERS = 200;

	/**
	 * The marker of a listing: its coordinates (rounded to two decimals when its address is
	 * hidden), title, price, address of the page and whether it is approximate; null without
	 * valid coordinates.
	 *
	 * @param int $post_id Post ID.
	 * @return array{lat:float,lng:float,title:string,price:string,url:string,approx:bool}|null
	 */
	public static function point( $post_id ) {
		$lat = ARNSMESU_Listings::field( $post_id, 'lat' );
		$lng = ARNSMESU_Listings::field( $post_id, 'lng' );
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) ) {
			return null;
		}
		$lat = (float) $lat;
		$lng = (float) $lng;
		if ( $lat < -85 || $lat > 85 || $lng < -180 || $lng > 180 || ( 0.0 === $lat && 0.0 === $lng ) ) {
			return null;
		}
		$approx = ! ARNSMESU_Listings_Render::address_public( $post_id );
		return array(
			'lat'    => $approx ? round( $lat, 2 ) : round( $lat, 6 ),
			'lng'    => $approx ? round( $lng, 2 ) : round( $lng, 6 ),
			'title'  => ARNSMESU_Listings_Render::title_text( $post_id ),
			'price'  => ARNSMESU_Listings_Render::price_text( $post_id ),
			'url'    => (string) get_permalink( $post_id ),
			'approx' => $approx,
		);
	}

	/**
	 * The markers of listings (at most MAX_MARKERS, in the given order).
	 *
	 * @param int[] $post_ids Listings.
	 * @return array[]
	 */
	public static function markers( array $post_ids ) {
		$post_ids = array_slice( array_map( 'intval', $post_ids ), 0, self::MAX_MARKERS );
		if ( array() === $post_ids ) {
			return array();
		}
		_prime_post_caches( $post_ids, false, true );
		$markers = array();
		foreach ( $post_ids as $post_id ) {
			$point = self::point( $post_id );
			if ( null !== $point ) {
				$markers[] = $point;
			}
		}
		return $markers;
	}

	/**
	 * The map block of markers; '' without markers, unless it is a location picker. Loads the
	 * map script.
	 *
	 * @param array[] $markers Markers (point()).
	 * @param string  $label   Name of the map for assistive technology.
	 * @param string  $pick    '' or "<latitude input ID>,<longitude input ID>,<decimals>": the
	 *                         map writes a clicked point into the two inputs (submission form).
	 * @return string
	 */
	public static function render( array $markers, $label, $pick = '' ) {
		if ( array() === $markers && '' === $pick ) {
			return '';
		}
		$settings = ARNSMESU_Listings::settings();
		$map      = $settings['map'];
		ARNSMESU_Listings_Frontend::enqueue( true );
		return ARNSMESU_Listings_Frontend::template(
			'map',
			array(
				'tiles'         => (string) $map['tiles'],
				'zoom'          => (int) $map['zoom'],
				'click_to_load' => ! empty( $map['click_to_load'] ),
				'label'         => (string) $label,
				'host'          => (string) wp_parse_url( (string) $map['tiles'], PHP_URL_HOST ),
				'attribution'   => (string) $map['attribution'],
				'json'          => self::json( $markers ),
				'pick'          => (string) $pick,
			)
		);
	}

	/**
	 * The JSON block of a map: the markers and the texts of the script. Safe inside a script
	 * element: <, > and & are written as \u escapes; other characters stay as they are.
	 *
	 * @param array[] $markers Markers.
	 * @return string
	 */
	public static function json( array $markers ) {
		$data = array(
			'markers' => array(),
			'text'    => array(
				'zoomIn'  => __( 'Zoom in', 'arn-smart-site-utilities-for-elementor' ),
				'zoomOut' => __( 'Zoom out', 'arn-smart-site-utilities-for-elementor' ),
				'close'   => __( 'Close', 'arn-smart-site-utilities-for-elementor' ),
				'approx'  => __( 'Approximate location', 'arn-smart-site-utilities-for-elementor' ),
				'keys'    => __( 'Drag or use the arrow keys to move the map; plus and minus zoom.', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		foreach ( array_slice( $markers, 0, self::MAX_MARKERS ) as $marker ) {
			$data['markers'][] = array(
				'lat'    => (float) $marker['lat'],
				'lng'    => (float) $marker['lng'],
				'title'  => (string) $marker['title'],
				'price'  => (string) $marker['price'],
				'url'    => esc_url_raw( (string) $marker['url'] ),
				'approx' => (bool) $marker['approx'],
			);
		}
		return (string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
}
