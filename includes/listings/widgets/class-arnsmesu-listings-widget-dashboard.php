<?php
/**
 * Listings (VDX-F-072 b, package LF3): "My Listings" widget, [arnsmesu_listing_dashboard].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Dashboard extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-dashboard';
	}

	public function get_title() {
		return __( 'My Listings', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-table';
	}

	public function get_style_depends() {
		return array( ARNSMESU_Listings_Frontend::HANDLE, ARNSMESU_Listings_Submit::STYLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Listings_Frontend::MAP_HANDLE, ARNSMESU_Listings_Submit::SCRIPT );
	}

	protected function shortcode() {
		return ARNSMESU_Listings_Dashboard::SHORTCODE;
	}

	protected function register_controls() {
		$this->start_content_section();
		$this->add_note( __( 'Signed-in owners see their listings with edit, mark, renew and delete; visitors who posted without an account can ask for a new manage link here.', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();
	}

	protected function render() {
		echo ARNSMESU_Listings_Dashboard::render( array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The module's templates escape their output.
	}
}
