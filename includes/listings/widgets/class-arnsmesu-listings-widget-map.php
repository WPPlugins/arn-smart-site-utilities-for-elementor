<?php
/**
 * Listings (VDX-F-072 b, package LF2): "Listing Map" widget, [arnsmesu_listing_map].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Map extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-map';
	}

	public function get_title() {
		return __( 'Listing Map', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-google-maps';
	}

	public function get_script_depends() {
		return array( ARNSMESU_Listings_Frontend::HANDLE, ARNSMESU_Listings_Frontend::MAP_HANDLE );
	}

	protected function shortcode() {
		return 'arnsmesu_listing_map';
	}

	protected function register_controls() {
		$this->start_content_section();
		$this->add_type_control();
		$this->add_note( __( 'Shows the listings of the page’s search that have a location (at most 200). The map images and the "Show map" button are set in Smart Features → Listings.', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();
	}

	protected function attributes( array $settings ) {
		return array(
			'type' => isset( $settings['type'] ) ? (string) $settings['type'] : '',
		);
	}
}
