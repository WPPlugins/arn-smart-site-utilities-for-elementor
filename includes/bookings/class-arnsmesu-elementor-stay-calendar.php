<?php
/**
 * Bookings: the "ARN Availability Calendar" Elementor widget (arnsmesu-stay-calendar).
 *
 * A unit's free and full dates by month, with the night price in each free
 * day; its days may fill the ARN Stay Booking widget of the same unit on the
 * page (ARNSMESU_Bookings_Stay_Front::calendar(), templates/bookings/stay-calendar.php).
 * The unit is the one chosen here, else the unit linked to the post shown.
 * The control keys and the texts' defaults are those of ARN Smart Vendix's
 * availability calendar widget, which draws the elements built here after a move.
 *
 * Registered by ARNSMESU_Bookings::register_widgets() while the module is on;
 * a widget new in 4.0.0 without sample content, so it takes no sample marker.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Stay_Calendar extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-stay-calendar';
	}

	public function get_title() {
		return __( 'ARN Availability Calendar', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'availability', 'calendar', 'stay', 'free dates', 'hotel', 'rental', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Bookings_Stay_Front::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Bookings_Stay_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'calendar_section', array( 'label' => __( 'Availability calendar', 'arn-smart-site-utilities-for-elementor' ) ) );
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
			'months',
			array(
				'label'   => __( 'Months shown', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 2,
				'min'     => 1,
				'max'     => ARNSMESU_Bookings_Stay_Rest::MAX_MONTHS,
			)
		);
		$this->add_control(
			'select',
			array(
				'label'        => __( 'Choose dates for the booking form', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'description'  => __( 'A check-in and a check-out date chosen here fill the ARN Stay Booking widget of the same unit on the page.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Availability', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'texts_section', array( 'label' => __( 'Texts', 'arn-smart-site-utilities-for-elementor' ) ) );
		foreach ( ARNSMESU_Bookings_Stay_Front::calendar_texts() as $key => $default ) {
			$this->add_control(
				$key,
				array(
					'label'       => $default,
					'type'        => \Elementor\Controls_Manager::TEXT,
					'default'     => $default,
					'label_block' => true,
				)
			);
		}
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$texts    = array();
		foreach ( array_keys( ARNSMESU_Bookings_Stay_Front::calendar_texts() ) as $key ) {
			$texts[ $key ] = isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		}
		ARNSMESU_Bookings_Stay_Front::calendar(
			array(
				'resource' => isset( $settings['resource'] ) ? absint( $settings['resource'] ) : 0,
				'months'   => isset( $settings['months'] ) ? absint( $settings['months'] ) : 2,
				'select'   => isset( $settings['select'] ) && 'yes' === $settings['select'],
				'heading'  => isset( $settings['heading'] ) ? (string) $settings['heading'] : '',
				'texts'    => $texts,
			)
		);
	}
}
