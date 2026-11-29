<?php
/**
 * Listings (VDX-F-072 b, package LF2): "Listing Results" widget, [arnsmesu_listing_results].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Results extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-results';
	}

	public function get_title() {
		return __( 'Listing Results', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	protected function shortcode() {
		return 'arnsmesu_listing_results';
	}

	protected function register_controls() {
		$this->start_content_section();
		$this->add_type_control();
		$this->add_control(
			'per_page',
			array(
				'label'   => __( 'Listings per page', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => ARNSMESU_Listings_Query::PER_PAGE_MAX,
				'default' => 12,
			)
		);
		$this->add_heading_control( 'h3', __( 'Title tag of the cards', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();
	}

	protected function attributes( array $settings ) {
		return array(
			'type'     => isset( $settings['type'] ) ? (string) $settings['type'] : '',
			'per_page' => isset( $settings['per_page'] ) ? (string) absint( $settings['per_page'] ) : '12',
			'heading'  => isset( $settings['heading'] ) ? (string) $settings['heading'] : 'h3',
		);
	}
}
