<?php
/**
 * Listings (VDX-F-072 b, package LF3): "Listing Contact" widget, [arnsmesu_listing_contact].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Contact extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-contact';
	}

	public function get_title() {
		return __( 'Listing Contact', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-envelope';
	}

	public function get_style_depends() {
		return array( ARNSMESU_Listings_Frontend::HANDLE, ARNSMESU_Listings_Submit::STYLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Listings_Submit::SCRIPT );
	}

	protected function shortcode() {
		return ARNSMESU_Listings_Contact::SHORTCODE;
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

	protected function render() {
		$settings = $this->get_settings_for_display();
		echo ARNSMESU_Listings_Contact::render( $this->attributes( is_array( $settings ) ? $settings : array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The module's templates escape their output.
	}
}
