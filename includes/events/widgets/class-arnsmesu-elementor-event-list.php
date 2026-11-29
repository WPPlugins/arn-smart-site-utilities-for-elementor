<?php
/**
 * Events: the "ARN Event List" Elementor widget (arnsmesu-event-list): the coming events as a
 * list or a month calendar with the category, venue and month filters
 * (ARNSMESU_Events_Calendar::render()). Registered by ARNSMESU_Events::register_widgets()
 * while the events module runs here; a widget new in 4.0.0 without sample content, so it
 * takes no sample marker. ARN Smart Vendix draws the same name with the same control keys
 * (view, limit, category, filters).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Event_List extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-event-list';
	}

	public function get_title() {
		return __( 'ARN Event List', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'event', 'calendar', 'agenda', 'list', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Events_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'list_section', array( 'label' => __( 'Event list', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'view',
			array(
				'label'   => __( 'View', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'list',
				'options' => array(
					'list'  => __( 'List', 'arn-smart-site-utilities-for-elementor' ),
					'month' => __( 'Month calendar', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'limit',
			array(
				'label'     => __( 'Events per page', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 10,
				'min'       => 1,
				'max'       => 50,
				'condition' => array( 'view' => 'list' ),
			)
		);
		$this->add_control(
			'category',
			array(
				'label'   => __( 'Category', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => $this->category_options(),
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
	 * Choices of the category control: slug => name, read only in wp-admin.
	 *
	 * @return array<string,string>
	 */
	private function category_options() {
		$options = array( '' => __( 'All categories', 'arn-smart-site-utilities-for-elementor' ) );
		if ( ! is_admin() ) {
			return $options;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => ARNSMESU_Events_Post_Types::CATEGORY,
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
			'view'     => isset( $settings['view'] ) && 'month' === $settings['view'] ? 'month' : 'list',
			'limit'    => isset( $settings['limit'] ) ? max( 1, min( 50, (int) $settings['limit'] ) ) : 10,
			'category' => isset( $settings['category'] ) ? sanitize_title( (string) $settings['category'] ) : '',
			'venue'    => '',
			'filters'  => isset( $settings['filters'] ) && 'yes' === $settings['filters'],
		);
		echo ARNSMESU_Events_Calendar::render( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The list template escapes its output.
	}
}
