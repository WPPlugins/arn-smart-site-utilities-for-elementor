<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): the "Menu" Elementor widget, arnsmesu-dn-menu. It
 * prints [arnsmesu_menu] (ARNSMESU_Dining_Front::render()) with the attributes of its
 * settings, so the same output works without Elementor.
 *
 * Loaded by ARNSMESU_Dining::register_widgets().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Widget_Menu extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-dn-menu';
	}

	public function get_title() {
		return __( 'Menu', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-price-list';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'menu', 'restaurant', 'cafe', 'food', 'dishes', 'allergens', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Dining_Front::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Dining_Front::HANDLE );
	}

	/**
	 * The menus for the menu control: '' (every menu) and the menus in their order.
	 *
	 * @return array<string,string>
	 */
	private function menu_options() {
		$options = array(
			'' => __( 'All menus', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( ARNSMESU_Dining_Terms::children( 0 ) as $term ) {
			$options[ $term->slug ] = $term->name;
		}
		return $options;
	}

	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => __( 'Content', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'menu',
			array(
				'label'   => __( 'Menu', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $this->menu_options(),
				'default' => '',
			)
		);
		$this->add_control(
			'sections',
			array(
				'label'       => __( 'Sections', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'description' => __( 'Slugs of the sections to show, comma separated. Empty: all sections.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'list' => __( 'List', 'arn-smart-site-utilities-for-elementor' ),
					'grid' => __( 'Grid', 'arn-smart-site-utilities-for-elementor' ),
				),
				'default' => 'list',
			)
		);
		foreach ( $this->switches() as $key => $label ) {
			$this->add_control(
				$key,
				array(
					'label'        => $label,
					'type'         => \Elementor\Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'default'      => 'yes',
				)
			);
		}
		$this->add_control(
			'title_tag',
			array(
				'label'       => __( 'Title tag of the menus', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'options'     => array_combine( ARNSMESU_Dining_Front::TITLE_TAGS, array_map( 'strtoupper', ARNSMESU_Dining_Front::TITLE_TAGS ) ),
				'default'     => 'h2',
				'description' => __( 'Sections and dishes take the next levels. Pick the level that fits the page outline.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * The yes/no controls: key => label.
	 *
	 * @return array<string,string>
	 */
	private function switches() {
		return array(
			'images'       => __( 'Images', 'arn-smart-site-utilities-for-elementor' ),
			'filters'      => __( 'Diet and allergen filters', 'arn-smart-site-utilities-for-elementor' ),
			'order_button' => __( 'Add to cart button', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$settings = is_array( $settings ) ? $settings : array();
		$atts     = array(
			'menu'      => isset( $settings['menu'] ) ? (string) $settings['menu'] : '',
			'sections'  => isset( $settings['sections'] ) ? (string) $settings['sections'] : '',
			'layout'    => isset( $settings['layout'] ) ? (string) $settings['layout'] : 'list',
			'title_tag' => isset( $settings['title_tag'] ) ? (string) $settings['title_tag'] : 'h2',
		);
		foreach ( array_keys( $this->switches() ) as $key ) {
			$atts[ $key ] = isset( $settings[ $key ] ) && 'yes' === $settings[ $key ] ? 'yes' : 'no';
		}
		echo ARNSMESU_Dining_Front::render( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The module's templates escape their output.
	}
}
