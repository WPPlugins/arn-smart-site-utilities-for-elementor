<?php
/**
 * Listings (VDX-F-072 b, package LF2): "Listing Search" widget, [arnsmesu_listing_search].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Search extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-search';
	}

	public function get_title() {
		return __( 'Listing Search', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-search';
	}

	protected function shortcode() {
		return 'arnsmesu_listing_search';
	}

	protected function register_controls() {
		$this->start_content_section();
		$this->add_type_control();
		$this->add_control(
			'action',
			array(
				'label'   => __( 'Show the results', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					''        => __( 'Automatic', 'arn-smart-site-utilities-for-elementor' ),
					'page'    => __( 'On this page', 'arn-smart-site-utilities-for-elementor' ),
					'archive' => __( 'On the listing type’s archive', 'arn-smart-site-utilities-for-elementor' ),
				),
				'default' => '',
			)
		);
		$this->add_note( __( 'Automatic: on this page when it has a Listing Results widget, else on the archive.', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();
	}

	protected function attributes( array $settings ) {
		return array(
			'type'   => isset( $settings['type'] ) ? (string) $settings['type'] : '',
			'action' => isset( $settings['action'] ) ? (string) $settings['action'] : '',
		);
	}
}
