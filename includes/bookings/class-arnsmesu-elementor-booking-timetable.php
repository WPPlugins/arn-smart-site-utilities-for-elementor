<?php
/**
 * Bookings: the "ARN Class Timetable" Elementor widget (arnsmesu-booking-timetable).
 *
 * The weekly class timetable of ARNSMESU_Bookings_Timetable (templates/bookings/timetable.php):
 * the week view (this week and next week, a class filter) or the today view (today's next
 * classes, a number of rows and a link to the full timetable); the booking page its "Book
 * this class" leads to; its texts. The control keys are those of ARN Smart Vendix's
 * timetable widget.
 *
 * Registered by ARNSMESU_Bookings::register_widgets() while the module is on; a widget new
 * in 4.0.0 without sample content, so it takes no sample marker.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Booking_Timetable extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return ARNSMESU_Bookings_Timetable::HANDLE;
	}

	public function get_title() {
		return __( 'ARN Class Timetable', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-table';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'timetable', 'schedule', 'class', 'booking', 'gym', 'week', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Bookings_Timetable::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Bookings_Timetable::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'timetable_section', array( 'label' => __( 'Class timetable', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'view',
			array(
				'label'   => __( 'View', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'week',
				'options' => array(
					'week'  => __( 'Week', 'arn-smart-site-utilities-for-elementor' ),
					'today' => __( 'Today', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'max_rows',
			array(
				'label'     => __( 'Rows', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 6,
				'min'       => 1,
				'max'       => ARNSMESU_Bookings_Timetable::MAX_ROWS,
				'condition' => array( 'view' => 'today' ),
			)
		);
		$this->add_control(
			'link',
			array(
				'label'       => __( 'Full timetable link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'default'     => array( 'url' => '' ),
				'description' => __( 'The page with the week view.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array( 'view' => 'today' ),
			)
		);
		$this->add_control(
			'book_page',
			array(
				'label'       => __( 'Booking page', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'default'     => array( 'url' => '' ),
				'options'     => false,
				'description' => __( 'The page with the ARN Appointment Booking widget whose "Service from the link" is on. "Book this class" opens it with the class and its time chosen.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'texts_section', array( 'label' => __( 'Texts', 'arn-smart-site-utilities-for-elementor' ) ) );
		$week     = array( 'view' => 'week' );
		$today    = array( 'view' => 'today' );
		$defaults = ARNSMESU_Bookings_Timetable::default_texts();
		$fields   = array(
			'this_week'          => array( __( 'This week button', 'arn-smart-site-utilities-for-elementor' ), $week ),
			'next_week'          => array( __( 'Next week button', 'arn-smart-site-utilities-for-elementor' ), $week ),
			'class_filter_label' => array( __( 'Class filter label', 'arn-smart-site-utilities-for-elementor' ), $week ),
			'all_classes'        => array( __( 'All classes choice', 'arn-smart-site-utilities-for-elementor' ), $week ),
			'spaces'             => array( __( 'Spaces left ({n} is the number)', 'arn-smart-site-utilities-for-elementor' ), array() ),
			'spaces_one'         => array( __( 'One space left', 'arn-smart-site-utilities-for-elementor' ), array() ),
			'full_text'          => array( __( 'Full', 'arn-smart-site-utilities-for-elementor' ), array() ),
			'past_text'          => array( __( 'Finished class', 'arn-smart-site-utilities-for-elementor' ), array() ),
			'dialog_button'      => array( __( 'Book button', 'arn-smart-site-utilities-for-elementor' ), array() ),
			'dialog_payment'     => array( __( 'Payment line', 'arn-smart-site-utilities-for-elementor' ), array() ),
			'closed_text'        => array( __( 'Booking closed', 'arn-smart-site-utilities-for-elementor' ), array() ),
			'close_text'         => array( __( 'Close button', 'arn-smart-site-utilities-for-elementor' ), array() ),
			'screen_reader_row'  => array( __( 'Screen reader text of a class', 'arn-smart-site-utilities-for-elementor' ), array() ),
			'empty'              => array( __( 'Nothing to show', 'arn-smart-site-utilities-for-elementor' ), $week ),
			'empty_day'          => array( __( 'Day without classes', 'arn-smart-site-utilities-for-elementor' ), $week ),
			'empty_today'        => array( __( 'No classes today', 'arn-smart-site-utilities-for-elementor' ), $today ),
			'link_text'          => array( __( 'Link text', 'arn-smart-site-utilities-for-elementor' ), $today ),
		);
		foreach ( $fields as $key => $field ) {
			$control = array(
				'label'       => $field[0],
				'type'        => in_array( $key, array( 'dialog_payment', 'screen_reader_row' ), true ) ? \Elementor\Controls_Manager::TEXTAREA : \Elementor\Controls_Manager::TEXT,
				'default'     => $defaults[ $key ],
				'label_block' => true,
			);
			if ( $field[1] ) {
				$control['condition'] = $field[1];
			}
			if ( 'screen_reader_row' === $key ) {
				$control['description'] = __( 'Read instead of the visible row. {class}, {day}, {start}, {end} and {n} are filled in.', 'arn-smart-site-utilities-for-elementor' );
			}
			$this->add_control( $key, $control );
		}
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$texts    = array();
		foreach ( array_keys( ARNSMESU_Bookings_Timetable::default_texts() ) as $key ) {
			$texts[ $key ] = isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		}
		ARNSMESU_Bookings_Timetable::output(
			array(
				'view'      => isset( $settings['view'] ) && 'today' === $settings['view'] ? 'today' : 'week',
				'max_rows'  => isset( $settings['max_rows'] ) ? absint( $settings['max_rows'] ) : 6,
				'link'      => isset( $settings['link'] ) && is_array( $settings['link'] ) ? $settings['link'] : array(),
				'book_page' => isset( $settings['book_page']['url'] ) && is_string( $settings['book_page']['url'] ) ? $settings['book_page']['url'] : '',
				'texts'     => $texts,
			)
		);
	}
}
