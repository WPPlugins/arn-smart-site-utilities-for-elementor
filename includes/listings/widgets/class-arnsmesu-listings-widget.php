<?php
/**
 * Listings (VDX-F-072 b, package LF2): base of the listings Elementor widgets. A widget prints
 * its shortcode (ARNSMESU_Listings_Frontend::render()) with attributes from its settings and
 * declares the module's assets, which Elementor loads on the pages that show it.
 *
 * Loaded by ARNSMESU_Listings_Widgets::register().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class ARNSMESU_Listings_Widget extends ARNSMESU_Elementor_Widget_Base {

	/**
	 * The shortcode the widget prints.
	 *
	 * @return string
	 */
	abstract protected function shortcode();

	/**
	 * Shortcode attributes from the widget's settings.
	 *
	 * @param array $settings Settings for display.
	 * @return array
	 */
	protected function attributes( array $settings ) {
		return array();
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'listing', 'listings', 'classifieds', 'property', 'vehicle', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Listings_Frontend::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Listings_Frontend::HANDLE );
	}

	/**
	 * Opens the widget's content section.
	 *
	 * @return void
	 */
	protected function start_content_section() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => __( 'Content', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	/**
	 * The listing type control (empty: the page's listings).
	 *
	 * @return void
	 */
	protected function add_type_control() {
		$this->add_control(
			'type',
			array(
				'label'   => __( 'Listing type', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => ARNSMESU_Listings_Widgets::type_options(),
				'default' => '',
			)
		);
	}

	/**
	 * A heading tag control (h2 … h6).
	 *
	 * @param string $default Default tag.
	 * @param string $label   Control label.
	 * @return void
	 */
	protected function add_heading_control( $default, $label ) {
		$this->add_control(
			'heading',
			array(
				'label'   => $label,
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'h2' => 'H2',
					'h3' => 'H3',
					'h4' => 'H4',
					'h5' => 'H5',
					'h6' => 'H6',
				),
				'default' => $default,
			)
		);
	}

	/**
	 * A note in the panel.
	 *
	 * @param string $text Note.
	 * @return void
	 */
	protected function add_note( $text ) {
		$this->add_control(
			'note',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => esc_html( $text ),
				'content_classes' => 'elementor-descriptor',
			)
		);
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		echo ARNSMESU_Listings_Frontend::render( $this->shortcode(), $this->attributes( is_array( $settings ) ? $settings : array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The module's templates escape their output.
	}
}
