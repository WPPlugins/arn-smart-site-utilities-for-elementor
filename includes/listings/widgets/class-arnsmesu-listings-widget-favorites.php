<?php
/**
 * Listings (VDX-F-072 b, package LF2): "Saved Listings" widget, [arnsmesu_listing_favorites].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Favorites extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-favorites';
	}

	public function get_title() {
		return __( 'Saved Listings', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-heart';
	}

	protected function shortcode() {
		return 'arnsmesu_listing_favorites';
	}

	protected function register_controls() {
		$this->start_content_section();
		$this->add_note( __( 'Shows the listings the visitor saved: from their account when signed in, else from their browser.', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();
	}
}
