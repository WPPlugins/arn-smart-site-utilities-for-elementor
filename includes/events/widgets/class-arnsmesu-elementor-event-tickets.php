<?php
/**
 * Events: the "ARN Event Tickets" Elementor widget (arnsmesu-event-tickets): the ticket box
 * of ARNSMESU_Events_Front::box() for a chosen event or the event the page shows (a single
 * event template). Registered by ARNSMESU_Events::register_widgets() while the events module
 * runs here; a widget new in 4.0.0 without sample content, so it takes no sample marker. ARN
 * Smart Vendix draws the same name with the same control keys (event, heading).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Event_Tickets extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-event-tickets';
	}

	public function get_title() {
		return __( 'ARN Event Tickets', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-price-table';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'event', 'ticket', 'registration', 'rsvp', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Events_Front::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Events_Front::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'tickets_section', array( 'label' => __( 'Event tickets', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'event',
			array(
				'label'   => __( 'Event', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '0',
				'options' => $this->event_options(),
			)
		);
		$this->add_control(
			'heading',
			array(
				'label'   => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Tickets', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Choices of the event control: published events, read only in wp-admin, where the editor
	 * panel uses them (the front end renders from the saved id).
	 *
	 * @return array<string,string>
	 */
	private function event_options() {
		$options = array( '0' => __( 'The event of this page', 'arn-smart-site-utilities-for-elementor' ) );
		if ( ! is_admin() ) {
			return $options;
		}
		$events = get_posts(
			array(
				'post_type'      => ARNSMESU_Events_Post_Types::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		foreach ( $events as $event ) {
			$options[ (string) $event->ID ] = wp_strip_all_tags( get_the_title( $event ) );
		}
		return $options;
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$event    = isset( $settings['event'] ) ? absint( $settings['event'] ) : 0;
		echo ARNSMESU_Events_Front::box( $event ? $event : (int) get_the_ID(), isset( $settings['heading'] ) ? (string) $settings['heading'] : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The box template escapes its output.
	}
}
