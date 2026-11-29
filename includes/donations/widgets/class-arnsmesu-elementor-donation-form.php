<?php
/**
 * Donations: the "ARN Donation Form" Elementor widget (arnsmesu-donation-form): the form of
 * ARNSMESU_Donations_Form::form() for a chosen campaign, the campaign the page shows, or the
 * newest campaign. Registered by ARNSMESU_Donations::register_widgets() while the donations
 * module runs here; a widget new in 4.0.0 without sample content, so it takes no sample marker.
 * ARN Smart Vendix draws the same name with the same control keys (campaign, title).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Donation_Form extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-donation-form';
	}

	public function get_title() {
		return __( 'ARN Donation Form', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-heart-o';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'donation', 'donate', 'charity', 'campaign', 'fundraising', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Donations_Form::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Donations_Form::HANDLE );
	}

	protected function register_controls() {
		$this->start_controls_section( 'donation_form_section', array( 'label' => __( 'Donation form', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'campaign',
			array(
				'label'   => __( 'Campaign', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '0',
				'options' => $this->campaign_options(),
			)
		);
		$this->add_control(
			'title',
			array(
				'label'   => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Donate', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Choices of the campaign control: published campaigns, read only in wp-admin, where the
	 * editor panel uses them (the front end renders from the saved id).
	 *
	 * @return array<string,string>
	 */
	private function campaign_options() {
		$options = array( '0' => __( 'The campaign of this page, or the newest', 'arn-smart-site-utilities-for-elementor' ) );
		if ( ! is_admin() ) {
			return $options;
		}
		$campaigns = get_posts(
			array(
				'post_type'      => ARNSMESU_Donations_Post_Types::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		foreach ( $campaigns as $campaign ) {
			$options[ (string) $campaign->ID ] = wp_strip_all_tags( get_the_title( $campaign ) );
		}
		return $options;
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$campaign = isset( $settings['campaign'] ) ? absint( $settings['campaign'] ) : 0;
		echo ARNSMESU_Donations_Form::form( ARNSMESU_Donations_Form::campaign_of( $campaign ), isset( $settings['title'] ) ? (string) $settings['title'] : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The form template escapes its output.
	}
}
