<?php
/**
 * Bookings: the "ARN Appointment Booking" Elementor widget (arnsmesu-booking).
 *
 * The same form as the shortcode [arnsmesu_booking] (ARNSMESU_Bookings_Front::render(),
 * templates/bookings/booking-form.php) with a heading, a button text, one
 * service or the visitor's choice and how the dates show (the days two weeks at
 * a time, or a month calendar); a left-open service can come from the page
 * address (?arnvx_service=, ARNSMESU_Bookings_Front::ARG_SERVICE: the "Book this class" link of the class timetable,
 * ARNSMESU_Elementor_Booking_Timetable). Registered by ARNSMESU_Bookings::register_widgets()
 * while the module is on; a widget new in 4.0.0 without sample content, so it
 * takes no sample marker.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Booking extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-booking';
	}

	public function get_title() {
		return __( 'ARN Appointment Booking', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'booking', 'appointment', 'calendar', 'schedule', 'reservation', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Bookings_Front::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Bookings_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'booking_section', array( 'label' => __( 'Appointment booking', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'service',
			array(
				'label'       => __( 'Service', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => '0',
				'options'     => $this->service_options(),
				'description' => __( 'Only active services shown to the public are listed.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'from_address',
			array(
				'label'        => __( 'Service from the link', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				/* translators: %s: address argument of the service. */
				'description'  => sprintf( __( 'Lets a link to this page choose the service (?%s= with its number) where the choice above is left open; the Book link of a class timetable also chooses the class time.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Front::ARG_SERVICE ),
				'condition'    => array( 'service' => '0' ),
			)
		);
		// Saved pages without this setting keep the days, two weeks at a time.
		$this->add_control(
			'date_view',
			array(
				'label'   => __( 'Dates', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'days',
				'options' => array(
					'days'  => __( 'Days with free times, two weeks at a time', 'arn-smart-site-utilities-for-elementor' ),
					'month' => __( 'Month calendar', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		// The default follows the service as the button's does (ARNSMESU_Bookings_Front::output()).
		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Book an appointment', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'The default is "Book a tour" for a tour. Empty: no heading.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		// Empty by default: the form's own text, which follows the service (ARNSMESU_Bookings_Front::output()).
		$this->add_control(
			'button_text',
			array(
				'label'       => __( 'Button text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Book appointment', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Empty: "Book appointment", or "Book" for a tour.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Choices of the service control: read only in wp-admin, where the editor
	 * panel uses them (the front end renders from the saved id).
	 *
	 * @return array<string,string>
	 */
	private function service_options() {
		$options = array( '0' => __( 'Visitor chooses', 'arn-smart-site-utilities-for-elementor' ) );
		if ( ! is_admin() ) {
			return $options;
		}
		foreach ( ARNSMESU_Bookings_Availability::services() as $service ) {
			$options[ (string) (int) $service['id'] ] = (string) $service['name'];
		}
		return $options;
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		ARNSMESU_Bookings_Front::output(
			array(
				'service' => isset( $settings['service'] ) ? absint( $settings['service'] ) : 0,
				'address' => isset( $settings['from_address'] ) && 'yes' === $settings['from_address'],
				'heading' => isset( $settings['heading'] ) ? (string) $settings['heading'] : '',
				'button'  => isset( $settings['button_text'] ) ? (string) $settings['button_text'] : '',
				'view'    => isset( $settings['date_view'] ) ? (string) $settings['date_view'] : 'days',
			)
		);
	}
}
