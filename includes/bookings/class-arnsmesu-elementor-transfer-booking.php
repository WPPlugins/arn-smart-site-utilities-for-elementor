<?php
/**
 * Bookings: the "ARN Transfer Booking" Elementor widget (arnsmesu-transfer-booking).
 *
 * Where from and where to, the pickup date and time and the passengers, the
 * route's price, the guest's details, and the booking or the request
 * (ARNSMESU_Bookings_Transfer_Front::booking(), templates/bookings/transfer-booking.php).
 * The control keys and defaults are those of ARN Smart Vendix's transfer
 * widget, which draws the elements built here after a move.
 *
 * Registered by ARNSMESU_Bookings::register_widgets() while the module is on;
 * a widget new in 4.0.0 without sample content, so it takes no sample marker.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Transfer_Booking extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-transfer-booking';
	}

	public function get_title() {
		return __( 'ARN Transfer Booking', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'booking', 'transfer', 'airport', 'shuttle', 'taxi', 'route', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Bookings_Transfer_Front::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Bookings_Transfer_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'booking_section', array( 'label' => __( 'Transfer booking', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Book a ride', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
			)
		);
		$this->add_control(
			'button_text',
			array(
				'label'   => __( 'Button text', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Book transfer', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'request_text',
			array(
				'label'       => __( 'Request button text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Send request', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'While the site takes requests, and for a group larger than the route\'s price covers.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		ARNSMESU_Bookings_Transfer_Front::booking(
			array(
				'heading' => isset( $settings['heading'] ) ? (string) $settings['heading'] : '',
				'button'  => isset( $settings['button_text'] ) ? (string) $settings['button_text'] : '',
				'request' => isset( $settings['request_text'] ) ? (string) $settings['request_text'] : '',
			)
		);
	}
}
