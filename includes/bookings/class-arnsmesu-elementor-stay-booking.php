<?php
/**
 * Bookings: the "ARN Stay Booking" Elementor widget (arnsmesu-stay-booking).
 *
 * A unit's booking form: plan, dates, guests, the nights and the total, the
 * guest's details, and the booking or, while the site takes requests (its
 * stay mode), the request (ARNSMESU_Bookings_Stay_Front::booking(),
 * templates/bookings/stay-booking.php). The unit is the one chosen here, else
 * the unit linked to the post shown; the dates and guests of the page address
 * (a result's link) fill the form. The control keys and defaults are those of
 * ARN Smart Vendix's stay booking widget, which draws the elements built here
 * after a move.
 *
 * Registered by ARNSMESU_Bookings::register_widgets() while the module is on;
 * a widget new in 4.0.0 without sample content, so it takes no sample marker.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Stay_Booking extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-stay-booking';
	}

	public function get_title() {
		return __( 'ARN Stay Booking', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'booking', 'stay', 'reservation', 'hotel', 'rental', 'price', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Bookings_Stay_Front::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Bookings_Stay_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'booking_section', array( 'label' => __( 'Stay booking', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'resource',
			array(
				'label'       => __( 'Unit', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => '0',
				'options'     => ARNSMESU_Bookings_Stay_Front::unit_options( __( 'The unit of the page shown', 'arn-smart-site-utilities-for-elementor' ) ),
				'description' => __( 'For a unit\'s page, leave it on the unit of the page shown.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Book your stay', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
			)
		);
		$this->add_control(
			'button_text',
			array(
				'label'   => __( 'Button text', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Book now', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'request_text',
			array(
				'label'       => __( 'Request button text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Send request', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'While the site takes stays as requests that staff confirm one by one.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		ARNSMESU_Bookings_Stay_Front::booking(
			array(
				'resource' => isset( $settings['resource'] ) ? absint( $settings['resource'] ) : 0,
				'heading'  => isset( $settings['heading'] ) ? (string) $settings['heading'] : '',
				'button'   => isset( $settings['button_text'] ) ? (string) $settings['button_text'] : '',
				'request'  => isset( $settings['request_text'] ) ? (string) $settings['request_text'] : '',
			)
		);
	}
}
