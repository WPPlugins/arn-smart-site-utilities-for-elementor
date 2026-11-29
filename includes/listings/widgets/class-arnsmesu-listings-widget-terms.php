<?php
/**
 * Listings (VDX-F-072 b, package LF2): "Listing Categories" widget (term cards with their
 * number of listings), [arnsmesu_listing_terms].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Widget_Terms extends ARNSMESU_Listings_Widget {

	public function get_name() {
		return 'arnsmesu-listing-terms';
	}

	public function get_title() {
		return __( 'Listing Categories', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-apps';
	}

	protected function shortcode() {
		return 'arnsmesu_listing_terms';
	}

	protected function register_controls() {
		$options = ARNSMESU_Listings_Widgets::taxonomy_options();
		$this->start_content_section();
		$this->add_control(
			'taxonomy',
			array(
				'label'   => __( 'Taxonomy', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $options,
				'default' => array() !== $options ? (string) key( $options ) : '',
			)
		);
		$this->add_control(
			'parent',
			array(
				'label'       => __( 'Parent term (slug)', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'description' => __( 'Empty: the top terms.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Most terms', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 100,
				'default' => 24,
			)
		);
		$this->add_control(
			'hide_empty',
			array(
				'label'        => __( 'Hide terms without listings', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->add_heading_control( 'h3', __( 'Title tag of the cards', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();
	}

	protected function attributes( array $settings ) {
		return array(
			'taxonomy'   => isset( $settings['taxonomy'] ) ? (string) $settings['taxonomy'] : '',
			'parent'     => isset( $settings['parent'] ) ? (string) $settings['parent'] : '',
			'limit'      => isset( $settings['limit'] ) ? (string) absint( $settings['limit'] ) : '24',
			'hide_empty' => isset( $settings['hide_empty'] ) && 'yes' === $settings['hide_empty'] ? '1' : '0',
			'heading'    => isset( $settings['heading'] ) ? (string) $settings['heading'] : 'h3',
		);
	}
}
