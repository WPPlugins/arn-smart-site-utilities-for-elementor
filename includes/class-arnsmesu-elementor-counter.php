<?php
/**
 * ARN Smart Counter Elementor widget.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Counter extends ARNSMESU_Elementor_Widget_Base {

	public function get_style_depends() {
		return array_merge( array( 'arnsmesu-counter' ), ARNSMESU_Icon_Library::style_handles() );
	}

	public function get_script_depends() {
		return array( 'arnsmesu-effects-runtime' );
	}

	/**
	 * The output depends only on the widget's own settings (the numbers count up
	 * in the browser; no visitor, time, query or request data), so Elementor's
	 * Element Cache may keep it. A field filled by a dynamic tag makes Elementor
	 * render the widget each time.
	 */
	protected function is_dynamic_content(): bool {
		return false;
	}

	public function get_name() {
		return 'arnsmesu-counter';
	}

	public function get_title() {
		return __( 'ARN Counter', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-counter';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'counter', 'number', 'statistics', 'facts', 'metrics', 'arn' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'items_section',
			array(
				'label' => __( 'Counter Items', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'display_type',
			array(
				'label'   => __( 'Value Type', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'animated',
				'options' => array(
					'animated' => __( 'Animated Number', 'arn-smart-site-utilities-for-elementor' ),
					'static'   => __( 'Static Number', 'arn-smart-site-utilities-for-elementor' ),
					'text'     => __( 'Text / Milestone', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$repeater->add_control(
			'icon',
			array(
				'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			)
		);

		$repeater->add_control(
			'start_value',
			array(
				'label'   => __( 'Start Value', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 0,
				'dynamic' => self::number_dynamic(),
				'condition' => array(
					'display_type' => 'animated',
				),
			)
		);

		$repeater->add_control(
			'end_value',
			array(
				'label'   => __( 'End Value', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 25,
				'dynamic' => self::number_dynamic(),
				'condition' => array(
					'display_type' => 'animated',
				),
			)
		);

		$repeater->add_control(
			'manual_value',
			array(
				'label'       => __( 'Main Value', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'label_block' => true,
				'placeholder' => __( 'Since 2001 or Hundreds Delivered', 'arn-smart-site-utilities-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'condition'   => array(
					'display_type' => array( 'static', 'text' ),
				),
			)
		);

		$repeater->add_control(
			'decimals',
			array(
				'label'   => __( 'Decimal places', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 4,
				'default' => 0,
				'condition' => array(
					'display_type' => 'animated',
				),
			)
		);

		$repeater->add_control(
			'prefix',
			array(
				'label'       => __( 'Prefix', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => '+',
				'dynamic'     => array( 'active' => true ),
				'condition'   => array(
					'display_type' => 'animated',
				),
			)
		);

		$repeater->add_control(
			'suffix',
			array(
				'label'       => __( 'Suffix', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => '+',
				'dynamic'     => array( 'active' => true ),
				'condition'   => array(
					'display_type' => 'animated',
				),
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'       => __( 'Upper Label (Optional)', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'label_block' => true,
				'placeholder' => __( 'Years or Since', 'arn-smart-site-utilities-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'title_tag',
			array(
				'label'   => __( 'Upper Label HTML Tag', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'div',
				'options' => array(
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'p'    => 'p',
					'span' => 'span',
				),
			)
		);

		$repeater->add_control(
			'description',
			array(
				'label'       => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 3,
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => __( 'Counters', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '<# var type = display_type || "animated"; #>{{{ type === "animated" ? ((prefix || "") + end_value + (suffix || "")) : (manual_value || title || "Counter Item") }}}',
				// The record of a building contractor, with icons of the ARN icon library. Elementor
				// saves the list of every widget, so the list only fills new widgets.
				'default'     => array(
					array(
						'display_type' => 'animated',
						'icon'         => array(
							'value'   => 'arn-icon arn-icon-building',
							'library' => 'arn-icons',
						),
						'end_value'    => 312,
						'title'        => __( 'Projects handed over', 'arn-smart-site-utilities-for-elementor' ),
						'description'  => __( 'Schools, surgeries and family homes across the county', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'display_type' => 'animated',
						'icon'         => array(
							'value'   => 'arn-icon arn-icon-pack-construction-tools-calendar-house-checkamark',
							'library' => 'arn-icons',
						),
						'end_value'    => 96,
						'suffix'       => '%',
						'title'        => __( 'Finished on time', 'arn-smart-site-utilities-for-elementor' ),
						'description'  => __( 'Measured against the date in each signed contract', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'display_type' => 'animated',
						'icon'         => array(
							'value'   => 'arn-icon arn-icon-shield-check',
							'library' => 'arn-icons',
						),
						'end_value'    => 1460,
						'title'        => __( 'Safe days on site', 'arn-smart-site-utilities-for-elementor' ),
						'description'  => __( 'Without a lost-time injury since October 2022', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'display_type' => 'text',
						'icon'         => array(
							'value'   => 'arn-icon arn-icon-pack-construction-tools-builder-checkmark',
							'library' => 'arn-icons',
						),
						'manual_value' => '1994',
						'title'        => __( 'Building since', 'arn-smart-site-utilities-for-elementor' ),
						'description'  => __( 'Three generations of the Garrow family on site', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'behavior_section',
			array(
				'label' => __( 'Animation & Format', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$this->add_control(
			'duration',
			array(
				'label'   => __( 'Animation duration (ms)', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 200,
				'max'     => 10000,
				'step'    => 100,
				'default' => 1800,
			)
		);

		$this->add_control(
			'trigger',
			array(
				'label'   => __( 'Animation trigger', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'viewport',
				'options' => array(
					'viewport' => __( 'When visible', 'arn-smart-site-utilities-for-elementor' ),
					'load'     => __( 'On page load', 'arn-smart-site-utilities-for-elementor' ),
					'none'     => __( 'No animation', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'use_grouping',
			array(
				'label'        => __( 'Use thousands separator', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'decimal_separator',
			array(
				'label'   => __( 'Decimal separator', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '.',
				'options' => array(
					'.' => __( 'Dot', 'arn-smart-site-utilities-for-elementor' ),
					',' => __( 'Comma', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'thousands_separator',
			array(
				'label'   => __( 'Thousands separator', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => ',',
				'options' => array(
					',' => __( 'Comma', 'arn-smart-site-utilities-for-elementor' ),
					'.' => __( 'Dot', 'arn-smart-site-utilities-for-elementor' ),
					' ' => __( 'Space', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array(
					'use_grouping' => 'yes',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'layout_section',
			array(
				'label' => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'          => __( 'Columns', 'arn-smart-site-utilities-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::SELECT,
				'default'        => '4',
				'tablet_default' => '2',
				'mobile_default' => '2',
				'options'        => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter' => '--arnsmesu-counter-columns: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 120 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 24,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter' => '--arnsmesu-counter-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'   => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::CHOOSE,
				'default' => 'center',
				'options' => array(
					'start' => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'start' ),
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'end' => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'end' ),
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__item' => 'text-align: {{VALUE}}; align-items: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'vertical_alignment',
			array(
				'label'   => __( 'Vertical alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::CHOOSE,
				'default' => 'stretch',
				'options' => array(
					'start'   => array( 'title' => __( 'Top', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-v-align-top' ),
					'center'  => array( 'title' => __( 'Middle', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-v-align-middle' ),
					'end'     => array( 'title' => __( 'Bottom', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-v-align-bottom' ),
					'stretch' => array( 'title' => __( 'Stretch', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-v-align-stretch' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter' => 'align-items: {{VALUE}};',
				),
			)
		);

		// The order of the markup, so screen readers read the parts in the order shown.
		$this->add_control(
			'title_position',
			array(
				'label'   => __( 'Label position', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'above',
				'options' => array(
					'above' => __( 'Above the main value', 'arn-smart-site-utilities-for-elementor' ),
					'below' => __( 'Below the main value', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'card_style_section',
			array(
				'label' => __( 'Card', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'card_background',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__item' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top'      => 28,
					'right'    => 24,
					'bottom'   => 28,
					'left'     => 24,
					'unit'     => 'px',
					'isLinked' => false,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'card_radius',
			array(
				'label'      => __( 'Border radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-counter__item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .arnsmesu-counter__item',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-counter__item',
			)
		);

		$this->add_control(
			'card_transition',
			array(
				'label'      => __( 'Transition duration', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 2, 'step' => 0.05 ) ),
				'default'    => array( 'unit' => 's', 'size' => 0.3 ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-counter__item' => 'transition-duration: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->start_controls_tabs( 'card_state_tabs' );
		$this->start_controls_tab( 'card_normal_tab', array( 'label' => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->end_controls_tab();
		$this->start_controls_tab( 'card_hover_tab', array( 'label' => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'card_hover_background', array(
			'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}} .arnsmesu-counter__item:hover' => 'background-color: {{VALUE}};' ),
		) );
		foreach ( array(
			'icon_hover_color'       => array( __( 'Icon color', 'arn-smart-site-utilities-for-elementor' ), '.arnsmesu-counter__icon', 'color' ),
			'number_hover_color'     => array( __( 'Main value color', 'arn-smart-site-utilities-for-elementor' ), '.arnsmesu-counter__number', 'color' ),
			'title_hover_color'      => array( __( 'Upper label color', 'arn-smart-site-utilities-for-elementor' ), '.arnsmesu-counter__title', 'color' ),
			'description_hover_color'=> array( __( 'Description color', 'arn-smart-site-utilities-for-elementor' ), '.arnsmesu-counter__description', 'color' ),
		) as $control_id => $control ) {
			$this->add_control( $control_id, array(
				'label' => $control[0], 'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-counter__item:hover ' . $control[1] => $control[2] . ': {{VALUE}};' ),
			) );
		}
		$this->add_control( 'icon_hover_svg_color', array(
			'label' => __( 'Icon SVG fill', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}} .arnsmesu-counter__item:hover .arnsmesu-counter__icon svg' => 'fill: {{VALUE}};' ),
		) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array(
			'name' => 'card_hover_shadow', 'selector' => '{{WRAPPER}} .arnsmesu-counter__item:hover',
		) );
		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->end_controls_section();

		$this->start_controls_section(
			'icon_style_section',
			array(
				'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'icon_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__icon' => 'color: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-counter__icon svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => __( 'Size', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 10, 'max' => 120 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 36,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__icon i' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .arnsmesu-counter__icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'icon_spacing',
			array(
				'label'      => __( 'Bottom spacing', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 80 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 14,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__icon' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'number_style_section',
			array(
				'label' => __( 'Main Value', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'number_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__number' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'number_typography',
				'label'    => __( 'Main Value Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-counter__number',
			)
		);

		$this->add_responsive_control(
			'number_spacing',
			array(
				'label'      => __( 'Bottom Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 80 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 8,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__number' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'title_style_section',
			array(
				'label' => __( 'Upper Label', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__title' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'label'    => __( 'Upper Label Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-counter__title',
			)
		);

		$this->add_responsive_control(
			'title_spacing',
			array(
				'label'      => __( 'Bottom Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 80 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 6,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__title' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'description_style_section',
			array(
				'label' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'description_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-counter__description' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'description_typography',
				'label'    => __( 'Description Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-counter__description',
			)
		);

		$this->add_responsive_control(
			'description_spacing',
			array(
				'label'      => __( 'Bottom Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px'  => array( 'min' => 0, 'max' => 120 ),
					'em'  => array( 'min' => 0, 'max' => 8, 'step' => 0.1 ),
					'rem' => array( 'min' => 0, 'max' => 8, 'step' => 0.1 ),
				),
				'default'    => array( 'unit' => 'px', 'size' => 0 ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-counter__description' => 'margin-block-end: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();

		if ( empty( $s['items'] ) ) {
			return;
		}

		// The count starts when a quarter of the widget is visible and slows down at the
		// end (ARN Smart Vendix also lets the editor choose both).
		$config = array(
			'duration'           => max( 200, absint( $s['duration'] ) ),
			'trigger'            => sanitize_key( $s['trigger'] ),
			'useGrouping'        => isset( $s['use_grouping'] ) && 'yes' === $s['use_grouping'],
			'decimalSeparator'   => isset( $s['decimal_separator'] ) && ',' === $s['decimal_separator'] ? ',' : '.',
			'thousandsSeparator' => isset( $s['thousands_separator'] ) && in_array( $s['thousands_separator'], array( ',', '.', ' ' ), true ) ? $s['thousands_separator'] : ',',
		);

		// Counters saved before the setting keep the label above the main value.
		$title_below = isset( $s['title_position'] ) && 'below' === $s['title_position'];

		$this->add_render_attribute( 'wrapper', 'class', 'arnsmesu-counter' );
		$this->add_render_attribute( 'wrapper', 'data-counter-config', wp_json_encode( $config ) );
		?>
		<div <?php echo $this->get_render_attribute_string( 'wrapper' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes. ?>>
			<?php foreach ( $s['items'] as $item ) : ?>
				<?php
				$display_type = isset( $item['display_type'] ) && in_array( $item['display_type'], array( 'animated', 'static', 'text' ), true ) ? $item['display_type'] : 'animated';
				$start    = self::number_setting( $item['start_value'] ?? 0 );
				$end      = self::number_setting( $item['end_value'] ?? 0 );
				$decimals = isset( $item['decimals'] ) ? min( 4, max( 0, absint( $item['decimals'] ) ) ) : 0;
				$manual_value = isset( $item['manual_value'] ) ? trim( $item['manual_value'] ) : '';
				$has_main_value = 'animated' === $display_type ? isset( $item['end_value'] ) : '' !== $manual_value;
				$has_content = ! empty( $item['icon']['value'] ) || ! empty( $item['title'] ) || ! empty( $item['description'] ) || $has_main_value;
				if ( ! $has_content ) {
					continue;
				}
				$title_tag = isset( $item['title_tag'] ) && in_array( $item['title_tag'], array( 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p', 'span' ), true ) ? $item['title_tag'] : 'div';
				$title_markup = '';
				if ( ! empty( $item['title'] ) ) {
					$title_markup = '<' . tag_escape( $title_tag ) . ' class="arnsmesu-counter__title">' . esc_html( $item['title'] ) . '</' . tag_escape( $title_tag ) . '>';
				}
				$final_number = number_format( $end, $decimals, $config['decimalSeparator'], $config['useGrouping'] ? $config['thousandsSeparator'] : '' );
				$initial_number = 'none' === $config['trigger'] ? $final_number : number_format( $start, $decimals, $config['decimalSeparator'], $config['useGrouping'] ? $config['thousandsSeparator'] : '' );
				$accessible_value = 'animated' === $display_type
					? trim( ( isset( $item['prefix'] ) ? $item['prefix'] : '' ) . $final_number . ( isset( $item['suffix'] ) ? $item['suffix'] : '' ) )
					: $manual_value;
				?>
				<div class="arnsmesu-counter__item arnsmesu-counter__item--<?php echo esc_attr( $display_type ); ?>">
					<?php if ( ! empty( $item['icon']['value'] ) ) : ?>
						<div class="arnsmesu-counter__icon" aria-hidden="true">
							<?php \Elementor\Icons_Manager::render_icon( $item['icon'], array( 'aria-hidden' => 'true' ) ); ?>
						</div>
					<?php endif; ?>

					<?php if ( ! $title_below ) : ?>
						<?php echo $title_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Tag and text escaped above. ?>
					<?php endif; ?>

					<?php if ( 'animated' === $display_type ) : ?>
						<?php // The number keeps its prefix before and its suffix after it on a right-to-left page ("96%", not "%96"). ?>
						<div class="arnsmesu-counter__number arnsmesu-counter__number--animated" dir="<?php echo esc_attr( ARNSMESU_Text_Support::value_direction( ( $item['prefix'] ?? '' ) . ( $item['suffix'] ?? '' ) ) ); ?>" aria-hidden="true">
							<?php if ( ! empty( $item['prefix'] ) ) : ?>
								<span class="arnsmesu-counter__prefix"><?php echo esc_html( $item['prefix'] ); ?></span>
							<?php endif; ?>

							<span
								class="arnsmesu-counter__value"
								data-start="<?php echo esc_attr( $start ); ?>"
								data-end="<?php echo esc_attr( $end ); ?>"
								data-decimals="<?php echo esc_attr( $decimals ); ?>"
							><?php echo esc_html( $initial_number ); ?></span>

							<?php if ( ! empty( $item['suffix'] ) ) : ?>
								<span class="arnsmesu-counter__suffix"><?php echo esc_html( $item['suffix'] ); ?></span>
							<?php endif; ?>
						</div>
					<?php elseif ( '' !== $manual_value ) : ?>
						<div class="arnsmesu-counter__number arnsmesu-counter__number--<?php echo esc_attr( $display_type ); ?>" aria-hidden="true"><?php echo esc_html( $manual_value ); ?></div>
					<?php endif; ?>
					<?php if ( '' !== $accessible_value ) : ?>
						<span class="arnsmesu-screen-reader-text"><?php echo esc_html( $accessible_value ); ?></span>
					<?php endif; ?>

					<?php if ( $title_below ) : ?>
						<?php echo $title_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Tag and text escaped above. ?>
					<?php endif; ?>

					<?php if ( ! empty( $item['description'] ) ) : ?>
						<div class="arnsmesu-counter__description"><?php echo wp_kses_post( nl2br( esc_html( $item['description'] ) ) ); ?></div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
