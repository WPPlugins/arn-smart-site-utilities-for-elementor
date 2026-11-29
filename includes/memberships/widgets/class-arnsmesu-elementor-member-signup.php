<?php
/**
 * Memberships: the "ARN Member Sign-up" Elementor widget (arnsmesu-member-signup): the sign-up of
 * ARNSMESU_Memberships_Signup::render() (the plan, the account form for visitors, the join button
 * for accounts). Registered by ARNSMESU_Memberships::register_widgets() while the memberships
 * module runs here; a widget new in 4.0.0 without sample content, so it takes no sample marker.
 * ARN Smart Vendix draws the same name with its plans widget; the only control key is "title".
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Member_Signup extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-member-signup';
	}

	public function get_title() {
		return __( 'ARN Member Sign-up', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-person';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'membership', 'member', 'sign up', 'register', 'join', 'plan', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Memberships::STYLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'member_signup_section', array( 'label' => __( 'Member sign-up', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'title',
			array(
				'label'   => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Become a member', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		echo ARNSMESU_Memberships_Signup::render( isset( $settings['title'] ) ? (string) $settings['title'] : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The sign-up template escapes its output.
	}
}
