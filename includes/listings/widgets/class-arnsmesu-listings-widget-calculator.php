<?php
/**
 * Listings (VDX-F-072 b, package LF2): "Loan Calculator" widget (mortgage or vehicle finance),
 * [arnsmesu_listing_calculator].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Calculator extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-calculator';
	}

	public function get_title() {
		return __( 'Loan Calculator', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-number-field';
	}

	protected function shortcode() {
		return 'arnsmesu_listing_calculator';
	}

	protected function register_controls() {
		$this->start_content_section();
		$this->add_control(
			'mode',
			array(
				'label'   => __( 'Calculator', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'mortgage' => __( 'Mortgage (term in years)', 'arn-smart-site-utilities-for-elementor' ),
					'finance'  => __( 'Vehicle finance (term in months)', 'arn-smart-site-utilities-for-elementor' ),
				),
				'default' => 'mortgage',
			)
		);
		$this->add_control(
			'price',
			array(
				'label'       => __( 'Price', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 0,
				'default'     => '',
				'description' => __( 'Empty: the price of the listing being shown.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_heading_control( 'h2', __( 'Title tag', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();
	}

	protected function attributes( array $settings ) {
		return array(
			'mode'    => isset( $settings['mode'] ) ? (string) $settings['mode'] : 'mortgage',
			'price'   => isset( $settings['price'] ) && is_numeric( $settings['price'] ) ? (string) $settings['price'] : '',
			'heading' => isset( $settings['heading'] ) ? (string) $settings['heading'] : 'h2',
		);
	}
}
