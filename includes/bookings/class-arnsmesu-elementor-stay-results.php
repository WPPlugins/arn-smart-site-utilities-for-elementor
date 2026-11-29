<?php
/**
 * Bookings: the "ARN Stay Results" Elementor widget (arnsmesu-stay-results).
 *
 * The units with their "from" price; with dates in the address (an ARN Stay
 * Search, ARNSMESU_Bookings_Stay_Front::ARG_*) the units free on them with the
 * total for the stay, "few left" and a link to the unit's page carrying the
 * dates (ARNSMESU_Bookings_Stay_Front::results(), templates/bookings/stay-results.php).
 * The control keys and the texts' defaults are those of ARN Smart Vendix's
 * stay results widget, which draws the elements built here after a move.
 *
 * Registered by ARNSMESU_Bookings::register_widgets() while the module is on;
 * a widget new in 4.0.0 without sample content, so it takes no sample marker.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Stay_Results extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-stay-results';
	}

	public function get_title() {
		return __( 'ARN Stay Results', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'stay', 'results', 'rooms', 'availability', 'hotel', 'rental', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Bookings_Stay_Front::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Bookings_Stay_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'results_section', array( 'label' => __( 'Stay results', 'arn-smart-site-utilities-for-elementor' ) ) );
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
			'kind',
			array(
				'label'   => __( 'Type', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => ARNSMESU_Bookings_Stay_Front::kind_options( __( 'All types', 'arn-smart-site-utilities-for-elementor' ) ),
			)
		);
		$this->add_control(
			'show_image',
			array(
				'label'        => __( 'Show the image', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'texts_section', array( 'label' => __( 'Texts', 'arn-smart-site-utilities-for-elementor' ) ) );
		$defaults = ARNSMESU_Bookings_Stay_Front::result_texts();
		$labels   = array(
			'empty'          => __( 'Nothing free', 'arn-smart-site-utilities-for-elementor' ),
			'price_label'    => __( 'Total for the nights ({nights} and {price} are filled in)', 'arn-smart-site-utilities-for-elementor' ),
			'price_day'      => __( 'Total for the days ({days} and {price} are filled in)', 'arn-smart-site-utilities-for-elementor' ),
			'from_label'     => __( 'Price per night without dates ({price})', 'arn-smart-site-utilities-for-elementor' ),
			'from_day'       => __( 'Price per day without dates ({price})', 'arn-smart-site-utilities-for-elementor' ),
			'button'         => __( 'Book button', 'arn-smart-site-utilities-for-elementor' ),
			'button_request' => __( 'Request button', 'arn-smart-site-utilities-for-elementor' ),
			'few_left'       => __( 'Few left ({n} is the number)', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( $labels as $key => $label ) {
			$this->add_control(
				$key,
				array(
					'label'       => $label,
					'type'        => 'empty' === $key ? \Elementor\Controls_Manager::TEXTAREA : \Elementor\Controls_Manager::TEXT,
					'default'     => $defaults[ $key ],
					'label_block' => true,
				)
			);
		}
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$texts    = array();
		foreach ( array_keys( ARNSMESU_Bookings_Stay_Front::result_texts() ) as $key ) {
			$texts[ $key ] = isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		}
		ARNSMESU_Bookings_Stay_Front::results(
			array(
				'unit'       => isset( $settings['unit'] ) && 'day' === $settings['unit'] ? 'day' : 'night',
				'kind'       => isset( $settings['kind'] ) && is_string( $settings['kind'] ) ? $settings['kind'] : '',
				'show_image' => isset( $settings['show_image'] ) && 'yes' === $settings['show_image'],
				'texts'      => $texts,
			)
		);
	}
}
