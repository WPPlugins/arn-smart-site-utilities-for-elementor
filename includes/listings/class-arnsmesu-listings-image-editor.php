<?php
/**
 * Listings (VDX-F-072 b): WordPress's Imagick image editor with one more step for the photos
 * of submitted listings — strip_all() takes every profile and comment off the image (Exif with
 * GPS, XMP, IPTC) and keeps only its colour profile. WordPress's own editor keeps Exif, XMP
 * and IPTC when it saves an image. ARNSMESU_Listings_Uploads::clean() puts this class in the
 * place of WP_Image_Editor_Imagick for one call of wp_get_image_editor(); nothing else uses it.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
require_once ABSPATH . WPINC . '/class-wp-image-editor-imagick.php';

final class ARNSMESU_Listings_Image_Editor extends WP_Image_Editor_Imagick {

	/**
	 * Strips the profiles and comments of the loaded image, but its colour profile. Call it
	 * after maybe_exif_rotate(): the orientation is then in the pixels.
	 *
	 * @return true|WP_Error
	 */
	public function strip_all() {
		try {
			$colour = $this->image->getImageProfiles( 'icc', true );
			$this->image->stripImage();
			if ( ! empty( $colour['icc'] ) ) {
				$this->image->profileImage( 'icc', $colour['icc'] );
			}
		} catch ( Exception $e ) {
			return new WP_Error( 'arnsmesu_lst_strip', $e->getMessage() );
		}
		return true;
	}
}
