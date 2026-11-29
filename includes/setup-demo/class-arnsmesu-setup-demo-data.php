<?php
/**
 * Setup wizard demos (VDX-F-072 b): the install data of the demos.
 *
 * Each writer (ARNSMESU_Setup_Demo::writers()) keeps its demos in its own data folder,
 * <data_dir>/<demo id>.json each, in the keys of the demo plan of ARN Smart Vendix (demo,
 * company, content_model, terms, profiles, records, forms, pages, menus, media, images,
 * user_decisions, and the writer's own keys) with only what this plugin installs: a page
 * section names the widget of this plugin it is built with ("free_source"). A site type and
 * variant of the setup wizard name their demo through the writer's "demos".
 *
 * The data is read once per request (get()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Demo_Data {

	/** @var array<string,array> Demo ID => data of this request. */
	private static $data = array();

	/**
	 * The demo of a site type and variant.
	 *
	 * @param string $type    Site type of the wizard.
	 * @param string $variant Variant ('' for the type's own choice).
	 * @return array{writer:string,demo:string}|null Null when no writer has a demo for it.
	 */
	public static function demo_for( $type, $variant = '' ) {
		foreach ( ARNSMESU_Setup_Demo::writers() as $key => $writer ) {
			foreach ( $writer['demos'] as $demo_id => $site ) {
				if ( (string) $type === $site['type'] && (string) $variant === $site['variant'] ) {
					return array(
						'writer' => (string) $key,
						'demo'   => (string) $demo_id,
					);
				}
			}
		}

		return null;
	}

	/**
	 * The demo IDs of every writer.
	 *
	 * @return string[]
	 */
	public static function demo_ids() {
		$ids = array();
		foreach ( ARNSMESU_Setup_Demo::writers() as $writer ) {
			$ids = array_merge( $ids, array_keys( $writer['demos'] ) );
		}

		return array_map( 'strval', $ids );
	}

	/**
	 * The install data of a demo, from the data folder of the writer that names it.
	 *
	 * @param string $demo_id Demo ID.
	 * @return array Empty when no writer names the demo or its data file cannot be read.
	 */
	public static function get( $demo_id ) {
		$demo_id = (string) $demo_id;
		if ( isset( self::$data[ $demo_id ] ) ) {
			return self::$data[ $demo_id ];
		}
		$data = array();
		foreach ( ARNSMESU_Setup_Demo::writers() as $writer ) {
			if ( ! isset( $writer['demos'][ $demo_id ] ) ) {
				continue;
			}
			$file = $writer['data_dir'] . '/' . $demo_id . '.json';
			if ( is_readable( $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A data file of the plugin.
				$decoded = json_decode( (string) file_get_contents( $file ), true );
				if ( is_array( $decoded ) && isset( $decoded['demo']['id'] ) && $demo_id === $decoded['demo']['id'] ) {
					$data = $decoded;
				}
			}
			break;
		}
		self::$data[ $demo_id ] = $data;

		return $data;
	}

	/**
	 * The images of the data by their ID: kind, pack_path, width, height, alt.
	 *
	 * @param array $data Install data.
	 * @return array<string,array>
	 */
	public static function images( array $data ) {
		$images = array();
		foreach ( isset( $data['images'] ) && is_array( $data['images'] ) ? $data['images'] : array() as $image ) {
			if ( is_array( $image ) && isset( $image['id'] ) && is_string( $image['id'] ) ) {
				$images[ $image['id'] ] = $image;
			}
		}

		return $images;
	}

	/**
	 * The images the data uses: every value elsewhere in the data that is the ID of one of its
	 * images (records, profiles, pages …), in the order found.
	 *
	 * @param array $data Install data.
	 * @return string[] Image IDs.
	 */
	public static function used_images( array $data ) {
		$images = self::images( $data );
		$used   = array();
		foreach ( $data as $key => $value ) {
			if ( 'images' !== $key && 'media' !== $key ) {
				self::collect_images( $value, $images, $used );
			}
		}

		return array_keys( $used );
	}

	/**
	 * Add the image IDs a value holds to a list.
	 *
	 * @param mixed $value  Part of the data.
	 * @param array $images Image ID => image.
	 * @param array $used   Image ID => true, filled.
	 * @return void
	 */
	private static function collect_images( $value, array $images, array &$used ) {
		if ( is_string( $value ) ) {
			if ( isset( $images[ $value ] ) ) {
				$used[ $value ] = true;
			}
			return;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				self::collect_images( $item, $images, $used );
			}
		}
	}

	/**
	 * Forget the data read in this request (tests).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$data = array();
	}
}
