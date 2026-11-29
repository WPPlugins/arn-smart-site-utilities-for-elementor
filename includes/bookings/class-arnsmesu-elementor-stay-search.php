<?php
/**
 * Bookings: the "ARN Stay Search" Elementor widget (arnsmesu-stay-search).
 *
 * Dates and guests (a rental: pickup and return with their times), and the
 * kind when there are several, sent to the results page
 * (ARNSMESU_Bookings_Stay_Front::search(), templates/bookings/stay-search.php).
 * The control keys are those of ARN Smart Vendix's stay search widget, which
 * draws the elements built here after a move.
 *
 * Registered by ARNSMESU_Bookings::register_widgets() while the module is on;
 * a widget new in 4.0.0 without sample content, so it takes no sample marker.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Stay_Search extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-stay-search';
	}

	public function get_title() {
		return __( 'ARN Stay Search', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-search';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'stay', 'search', 'availability', 'hotel', 'rental', 'dates', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Bookings_Stay_Front::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Bookings_Stay_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'search_section', array( 'label' => __( 'Stay search', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'unit',
			array(
				'label'   => __( 'Booked by', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'night',
				'options' => array(
					'night' => __( 'Night (check-in and check-out dates)', 'arn-smart-site-utilities-for-elementor' ),
					'day'   => __( 'Day (pickup and return with times)', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'results_page',
			array(
				'label'       => __( 'Results page', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'default'     => array( 'url' => '' ),
				'options'     => false,
				'description' => __( 'The page with the ARN Stay Results widget. Empty: this page.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'show_kind',
			array(
				'label'        => __( 'Choose the type', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				'description'  => __( 'Shown when units of several types can be booked.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'adults',
			array(
				'label'   => __( 'Adults to start with', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 2,
				'min'     => 1,
				'max'     => 20,
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'bar',
				'options' => array(
					'bar'     => __( 'Bar: the fields in a row', 'arn-smart-site-utilities-for-elementor' ),
					'stacked' => __( 'Stacked: one field under another', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
			)
		);
		$this->add_control(
			'description',
			array(
				'label'   => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => '',
			)
		);
		$this->add_control(
			'button_text',
			array(
				'label'   => __( 'Button text', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Check availability', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		ARNSMESU_Bookings_Stay_Front::search(
			array(
				'unit'         => isset( $settings['unit'] ) && 'day' === $settings['unit'] ? 'day' : 'night',
				'results_page' => isset( $settings['results_page']['url'] ) && is_string( $settings['results_page']['url'] ) ? $settings['results_page']['url'] : '',
				'show_kind'    => isset( $settings['show_kind'] ) && 'yes' === $settings['show_kind'],
				'adults'       => isset( $settings['adults'] ) ? absint( $settings['adults'] ) : 2,
				'layout'       => isset( $settings['layout'] ) && 'stacked' === $settings['layout'] ? 'stacked' : 'bar',
				'heading'      => isset( $settings['heading'] ) ? (string) $settings['heading'] : '',
				'description'  => isset( $settings['description'] ) ? (string) $settings['description'] : '',
				'button'       => isset( $settings['button_text'] ) ? (string) $settings['button_text'] : '',
			)
		);
	}
}
