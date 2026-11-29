<?php
/**
 * Listings (VDX-F-072 b, package LF2): "Listing Details" widget, [arnsmesu_listing_details].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Details extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-details';
	}

	public function get_title() {
		return __( 'Listing Details', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-single-post';
	}

	public function get_script_depends() {
		return array( ARNSMESU_Listings_Frontend::HANDLE, ARNSMESU_Listings_Frontend::MAP_HANDLE );
	}

	protected function shortcode() {
		return 'arnsmesu_listing_details';
	}

	protected function register_controls() {
		$this->start_content_section();
		$this->add_control(
			'listing',
			array(
				'label'       => __( 'Listing ID', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 0,
				'default'     => 0,
				'description' => __( '0: the listing being shown (in a single listing template).', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	protected function attributes( array $settings ) {
		return array(
			'id' => isset( $settings['listing'] ) ? (string) absint( $settings['listing'] ) : '0',
		);
	}
}
