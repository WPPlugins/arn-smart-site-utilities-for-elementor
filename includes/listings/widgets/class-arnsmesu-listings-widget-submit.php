<?php
/**
 * Listings (VDX-F-072 b, package LF3): "Listing Submission" widget, [arnsmesu_listing_submit].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Submit extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-submit';
	}

	public function get_title() {
		return __( 'Listing Submission', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	public function get_style_depends() {
		return array( ARNSMESU_Listings_Frontend::HANDLE, ARNSMESU_Listings_Submit::STYLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Listings_Frontend::MAP_HANDLE, ARNSMESU_Listings_Submit::SCRIPT );
	}

	protected function shortcode() {
		return ARNSMESU_Listings_Submit::SHORTCODE;
	}

	protected function register_controls() {
		$this->start_content_section();
		$this->add_type_control();
		$this->add_note( __( 'The form to post a listing; with an edit link it edits the owner’s listing. The listing type must take submissions (Smart Features → Listings).', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();
	}

	protected function attributes( array $settings ) {
		return array(
			'type' => isset( $settings['type'] ) ? (string) $settings['type'] : '',
		);
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		echo ARNSMESU_Listings_Submit::render( $this->attributes( is_array( $settings ) ? $settings : array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The module's templates escape their output.
	}
}
