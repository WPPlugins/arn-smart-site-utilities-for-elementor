<?php
/**
 * Education: the "ARN Instructors" Elementor widget (arnsmesu-instructors): the instructor cards
 * of ARNSMESU_Education_Instructors::render(), all instructors or a course's. Registered by
 * ARNSMESU_Education::register_widgets() while the education module runs here; a widget new in
 * 4.0.0 without sample content, so it takes no sample marker. ARN Smart Vendix draws the same
 * name with the same control keys (limit, course).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Instructors extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-instructors';
	}

	public function get_title() {
		return __( 'ARN Instructors', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-person';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'instructor', 'teacher', 'trainer', 'education', 'team', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Education_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'instructors_section', array( 'label' => __( 'Instructors', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Instructors to show', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 12,
				'min'     => 1,
				'max'     => ARNSMESU_Education_Instructors::MAX_LIMIT,
			)
		);
		$this->add_control(
			'course',
			array(
				'label'   => __( 'Course', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => $this->course_options(),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Choices of the course control: ID => title, read only in wp-admin.
	 *
	 * @return array<string,string>
	 */
	private function course_options() {
		$options = array( '' => __( 'All instructors', 'arn-smart-site-utilities-for-elementor' ) );
		if ( ! is_admin() ) {
			return $options;
		}
		foreach ( ARNSMESU_Education_Admin::course_options() as $id => $title ) {
			$options[ (string) $id ] = $title;
		}
		return $options;
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$args     = array(
			'limit'  => isset( $settings['limit'] ) ? max( 1, min( ARNSMESU_Education_Instructors::MAX_LIMIT, (int) $settings['limit'] ) ) : 12,
			'course' => isset( $settings['course'] ) ? absint( $settings['course'] ) : 0,
		);
		echo ARNSMESU_Education_Instructors::render( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The list escapes its output.
	}
}
