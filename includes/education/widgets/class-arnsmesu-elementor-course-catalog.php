<?php
/**
 * Education: the "ARN Course Catalog" Elementor widget (arnsmesu-course-catalog): the course cards
 * with the subject, level, format and age filters (ARNSMESU_Education_Catalog::render()).
 * Registered by ARNSMESU_Education::register_widgets() while the education module runs here; a
 * widget new in 4.0.0 without sample content, so it takes no sample marker. ARN Smart Vendix
 * draws the same name with the same control keys (limit, subject, filters).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Course_Catalog extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-course-catalog';
	}

	public function get_title() {
		return __( 'ARN Course Catalog', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'course', 'catalog', 'education', 'school', 'class', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Education_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'catalog_section', array( 'label' => __( 'Course catalog', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Courses per page', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 12,
				'min'     => 1,
				'max'     => ARNSMESU_Education_Catalog::MAX_LIMIT,
			)
		);
		$this->add_control(
			'subject',
			array(
				'label'   => __( 'Subject', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => $this->subject_options(),
			)
		);
		$this->add_control(
			'filters',
			array(
				'label'        => __( 'Show the filters', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Choices of the subject control: slug => name, read only in wp-admin.
	 *
	 * @return array<string,string>
	 */
	private function subject_options() {
		$options = array( '' => __( 'All subjects', 'arn-smart-site-utilities-for-elementor' ) );
		if ( ! is_admin() ) {
			return $options;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => ARNSMESU_Education_Post_Types::SUBJECT,
				'hide_empty' => false,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$options[ $term->slug ] = $term->name;
		}
		return $options;
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$args     = array(
			'limit'   => isset( $settings['limit'] ) ? max( 1, min( ARNSMESU_Education_Catalog::MAX_LIMIT, (int) $settings['limit'] ) ) : 12,
			'subject' => isset( $settings['subject'] ) ? sanitize_title( (string) $settings['subject'] ) : '',
			'filters' => isset( $settings['filters'] ) && 'yes' === $settings['filters'],
		);
		echo ARNSMESU_Education_Catalog::render( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The catalogue escapes its output.
	}
}
