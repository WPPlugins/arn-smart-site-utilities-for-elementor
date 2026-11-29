<?php
/**
 * Listings (VDX-F-072 b, package LF2): "Listing Comparison" widget, [arnsmesu_listing_compare].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Compare extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-compare';
	}

	public function get_title() {
		return __( 'Listing Comparison', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-table';
	}

	protected function shortcode() {
		return 'arnsmesu_listing_compare';
	}

	protected function register_controls() {
		$this->start_content_section();
		$this->add_note( __( 'Shows the listings the visitor chose to compare, side by side (listing types with Compare on).', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();
	}
}
