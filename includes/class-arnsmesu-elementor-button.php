<?php
/** ARN Button Elementor widget. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class ARNSMESU_Elementor_Button extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-button'; }
	public function get_title() { return __( 'ARN Button', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-button'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_keywords() { return array( 'button', 'link', 'cta', 'hover', 'motion', 'arn' ); }
	public function get_style_depends() { return array_merge( array( 'arnsmesu-conversion' ), ARNSMESU_Icon_Library::style_handles() ); }
	protected function register_controls() {
		$this->start_controls_section( 'content_section', array( 'label' => __( 'Button', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'text', array(
			'label' => __( 'Text', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT,
			'default' => '', 'placeholder' => __( 'Enter button text', 'arn-smart-site-utilities-for-elementor' ), 'label_block' => true,
			'dynamic' => array( 'active' => true ),
		) );
		$this->add_control( 'link', array(
			'label' => __( 'Link', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::URL,
			'placeholder' => 'https://', 'dynamic' => array( 'active' => true ),
			'default' => array( 'url' => '' ),
		) );
		$this->add_control( 'icon', array( 'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::ICONS ) );
		$this->add_control( 'icon_position', array(
			'label' => __( 'Icon Position', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'after', 'options' => array( 'before' => __( 'Before', 'arn-smart-site-utilities-for-elementor' ), 'after' => __( 'After', 'arn-smart-site-utilities-for-elementor' ) ),
		) );
		$this->add_control( 'html_id', array(
			'label' => __( 'Button ID', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT,
			'description' => __( 'Optional ID without the # character.', 'arn-smart-site-utilities-for-elementor' ),
		) );
		$this->add_control( 'visual_style', array(
			'label' => __( 'Visual Style', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'solid',
			'options' => array( 'solid' => __( 'Solid', 'arn-smart-site-utilities-for-elementor' ), 'outline' => __( 'Outline', 'arn-smart-site-utilities-for-elementor' ), 'gradient' => __( 'Gradient', 'arn-smart-site-utilities-for-elementor' ), 'gradient-outline' => __( 'Gradient Outline', 'arn-smart-site-utilities-for-elementor' ), 'soft-glow' => __( 'Soft Glow', 'arn-smart-site-utilities-for-elementor' ), 'glow-border' => __( 'Glow Border', 'arn-smart-site-utilities-for-elementor' ), 'glow-line' => __( 'Animated Glow Line', 'arn-smart-site-utilities-for-elementor' ), 'underline-slide' => __( 'Underline Slide', 'arn-smart-site-utilities-for-elementor' ), 'background-slide' => __( 'Background Slide', 'arn-smart-site-utilities-for-elementor' ), 'glass' => __( 'Glass', 'arn-smart-site-utilities-for-elementor' ) ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'layout_section', array( 'label' => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_responsive_control( 'alignment', array(
			'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE,
			'options' => array(
				'flex-start' => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-h-align-', 'start' ) ),
				'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-h-align-center' ),
				'flex-end' => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-h-align-', 'end' ) ),
			),
			'default' => 'flex-start', 'selectors' => array( '{{WRAPPER}} .arnsmesu-button-wrap' => 'justify-content: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'full_width', array(
			'label' => __( 'Full Width', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER,
			'return_value' => 'yes', 'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => 'width: 100%;' ),
		) );
		$this->add_responsive_control( 'min_width', array(
			'label' => __( 'Minimum Width', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px', '%', 'rem' ),
			'range' => array( 'px' => array( 'min' => 0, 'max' => 800 ), '%' => array( 'min' => 0, 'max' => 100 ), 'rem' => array( 'min' => 0, 'max' => 50 ) ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => 'min-width: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'height', array(
			'label' => __( 'Height', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px', 'rem' ),
			'range' => array( 'px' => array( 'min' => 20, 'max' => 300 ), 'rem' => array( 'min' => 1, 'max' => 20, 'step' => .1 ) ),
			'description' => __( 'Leave empty to let padding define the button height.', 'arn-smart-site-utilities-for-elementor' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => 'height: {{SIZE}}{{UNIT}};' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'button_style', array( 'label' => __( 'Button Style', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'typography', 'selector' => '{{WRAPPER}} .arnsmesu-button' ) );
		$this->add_responsive_control( 'padding', array(
			'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS,
			'size_units' => array( 'px', 'em', 'rem' ),
			'default' => array( 'top' => 14, 'right' => 26, 'bottom' => 14, 'left' => 26, 'unit' => 'px', 'isLinked' => false ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'border_radius', array(
			'label' => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS,
			'size_units' => array( 'px', '%', 'em', 'rem' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name' => 'border', 'selector' => '{{WRAPPER}} .arnsmesu-button' ) );

		$this->start_controls_tabs( 'state_tabs' );
		$this->start_controls_tab( 'normal_tab', array( 'label' => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'normal_text_color', array( 'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => 'color: {{VALUE}};' ) ) );
		// No default: empty, the filled styles take the design system dark background from the stylesheet.
		$this->add_control( 'normal_background_color', array( 'label' => __( 'Background Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => 'background-color: {{VALUE}};' ) ) );
		// No default: empty, the design system primary color comes from the stylesheet.
		$this->add_control( 'accent_color', array( 'label' => __( 'Gradient / Glow Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-button-accent:{{VALUE}};--arnsmesu-button-bg:{{VALUE}};' ) ) );
		$this->add_control( 'normal_border_color', array( 'label' => __( 'Border Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => 'border-color: {{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name' => 'normal_shadow', 'selector' => '{{WRAPPER}} .arnsmesu-button' ) );
		$this->end_controls_tab();

		$this->start_controls_tab( 'hover_tab', array( 'label' => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'hover_text_color', array( 'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-button:hover, {{WRAPPER}} .arnsmesu-button:focus-visible' => 'color: {{VALUE}};' ) ) );
		$this->add_control( 'hover_background_color', array( 'label' => __( 'Background Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-button:hover, {{WRAPPER}} .arnsmesu-button:focus-visible' => 'background-color: {{VALUE}};' ) ) );
		$this->add_control( 'hover_border_color', array( 'label' => __( 'Border Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-button:hover, {{WRAPPER}} .arnsmesu-button:focus-visible' => 'border-color: {{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name' => 'hover_shadow', 'selector' => '{{WRAPPER}} .arnsmesu-button:hover, {{WRAPPER}} .arnsmesu-button:focus-visible' ) );
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->end_controls_section();

		$this->start_controls_section( 'icon_style', array( 'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'icon_size', array(
			'label' => __( 'Size', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'px' => array( 'min' => 6, 'max' => 100 ) ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button__icon i' => 'font-size: {{SIZE}}{{UNIT}};', '{{WRAPPER}} .arnsmesu-button__icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'icon_gap', array(
			'label' => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ), 'default' => array( 'size' => 8 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => 'gap: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_control( 'icon_normal_color', array( 'label' => __( 'Normal Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-button__icon' => 'color: {{VALUE}};' ) ) );
		$this->add_control( 'icon_hover_color', array( 'label' => __( 'Hover Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-button:hover .arnsmesu-button__icon, {{WRAPPER}} .arnsmesu-button:focus-visible .arnsmesu-button__icon' => 'color: {{VALUE}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'animated_background_style', array( 'label' => __( 'Animated Background', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'animated_background_notice', array(
			'type' => \Elementor\Controls_Manager::RAW_HTML,
			'raw' => __( 'Optional lightweight CSS animation. Disabled by default and applied only to this ARN Button.', 'arn-smart-site-utilities-for-elementor' ),
			'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
		) );
		$this->add_control( 'animated_background', array(
			'label' => __( 'Enable Animated Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER,
			'return_value' => 'yes', 'default' => '',
		) );
		$this->add_control( 'animated_background_effect', array(
			'label' => __( 'Effect', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'mosaic-grid',
			'options' => array(
				'mosaic-grid' => __( 'Mosaic Grid', 'arn-smart-site-utilities-for-elementor' ),
				'mosaic-blocks' => __( 'Mosaic Blocks', 'arn-smart-site-utilities-for-elementor' ),
				'mosaic-dissolve' => __( 'Mosaic Dissolve', 'arn-smart-site-utilities-for-elementor' ),
				'grid-flow' => __( 'Grid Flow', 'arn-smart-site-utilities-for-elementor' ),
				'dot-field' => __( 'Dot Field', 'arn-smart-site-utilities-for-elementor' ),
				'light-sweep' => __( 'Light Sweep', 'arn-smart-site-utilities-for-elementor' ),
				'gradient-mesh' => __( 'Gradient Mesh', 'arn-smart-site-utilities-for-elementor' ),
			),
			'condition' => array( 'animated_background' => 'yes' ),
		) );
		$this->add_control( 'animated_background_position', array(
			'label' => __( 'Effect Position', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'right',
			'options' => array(
				'left' => __( 'Left', 'arn-smart-site-utilities-for-elementor' ), 'right' => __( 'Right', 'arn-smart-site-utilities-for-elementor' ),
				'center' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'full' => __( 'Full', 'arn-smart-site-utilities-for-elementor' ),
			),
			'condition' => array( 'animated_background' => 'yes' ),
			'prefix_class' => 'arnsmesu-button-animated-position-',
		) );
		$this->add_control( 'animated_background_primary', array(
			'label' => __( 'Primary Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'default' => '#ffffff',
			'condition' => array( 'animated_background' => 'yes' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-animated-primary: {{VALUE}};' ),
		) );
		$this->add_control( 'animated_background_secondary', array(
			'label' => __( 'Secondary Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'default' => '#6ea8ff',
			'condition' => array( 'animated_background' => 'yes' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-animated-secondary: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'animated_background_opacity', array(
			'label' => __( 'Effect Opacity', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'px' => array( 'min' => 0, 'max' => 1, 'step' => .01 ) ), 'default' => array( 'size' => .42 ),
			'condition' => array( 'animated_background' => 'yes' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-animated-opacity: {{SIZE}};' ),
		) );
		$this->add_responsive_control( 'animated_background_size', array(
			'label' => __( 'Pattern Size', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'px' => array( 'min' => 4, 'max' => 80 ) ), 'default' => array( 'size' => 16, 'unit' => 'px' ),
			'condition' => array( 'animated_background' => 'yes' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-animated-size: {{SIZE}}px;' ),
		) );
		$this->add_control( 'animated_background_duration', array(
			'label' => __( 'Animation Duration', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'px' => array( 'min' => 1, 'max' => 30, 'step' => 1 ) ), 'default' => array( 'size' => 5, 'unit' => 'px' ),
			'description' => __( '1 second is fastest; 30 seconds is slowest.', 'arn-smart-site-utilities-for-elementor' ),
			'condition' => array( 'animated_background' => 'yes' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-animated-speed: {{SIZE}}s;' ),
		) );
		$this->add_control( 'animated_background_direction', array(
			'label' => __( 'Animation Direction', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'normal',
			'options' => array( 'normal' => __( 'Forward', 'arn-smart-site-utilities-for-elementor' ), 'reverse' => __( 'Reverse', 'arn-smart-site-utilities-for-elementor' ), 'alternate' => __( 'Alternate', 'arn-smart-site-utilities-for-elementor' ) ),
			'condition' => array( 'animated_background' => 'yes' ),
		) );
		$this->add_control( 'animated_background_activation', array(
			'label' => __( 'Activation', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'always',
			'options' => array( 'always' => __( 'Always Active', 'arn-smart-site-utilities-for-elementor' ), 'hover' => __( 'Hover / Focus Only', 'arn-smart-site-utilities-for-elementor' ) ),
			'condition' => array( 'animated_background' => 'yes' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'motion_style', array( 'label' => __( 'Hover Motion', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'motion_notice', array(
			'type' => \Elementor\Controls_Manager::RAW_HTML,
			'raw' => __( 'Motion is optional and disabled by default. Leave it at None when hover should only change colors.', 'arn-smart-site-utilities-for-elementor' ),
			'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
		) );
		$this->add_control( 'hover_motion', array(
			'label' => __( 'Button Motion', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'none',
			'options' => array(
				'none' => __( 'None — Color Only', 'arn-smart-site-utilities-for-elementor' ), 'up' => __( 'Move Up', 'arn-smart-site-utilities-for-elementor' ),
				'down' => __( 'Move Down', 'arn-smart-site-utilities-for-elementor' ), 'left' => __( 'Move Left', 'arn-smart-site-utilities-for-elementor' ),
				'right' => __( 'Move Right', 'arn-smart-site-utilities-for-elementor' ), 'grow' => __( 'Grow', 'arn-smart-site-utilities-for-elementor' ),
				'shrink' => __( 'Shrink', 'arn-smart-site-utilities-for-elementor' ), 'rotate-left' => __( 'Rotate Left', 'arn-smart-site-utilities-for-elementor' ),
				'rotate-right' => __( 'Rotate Right', 'arn-smart-site-utilities-for-elementor' ),
			),
		) );
		$this->add_control( 'motion_distance', array(
			'label' => __( 'Movement Distance', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'px' => array( 'min' => 1, 'max' => 40 ) ), 'default' => array( 'size' => 4 ),
			'condition' => array( 'hover_motion' => array( 'up', 'down', 'left', 'right' ) ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-button-distance: {{SIZE}}px;' ),
		) );
		$this->add_control( 'motion_grow_scale', array(
			'label' => __( 'Grow Scale', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'px' => array( 'min' => 1, 'max' => 1.30, 'step' => .01 ) ), 'default' => array( 'size' => 1.04 ),
			'condition' => array( 'hover_motion' => 'grow' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-button-scale: {{SIZE}};' ),
		) );
		$this->add_control( 'motion_shrink_scale', array(
			'label' => __( 'Shrink Scale', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'px' => array( 'min' => .70, 'max' => 1, 'step' => .01 ) ), 'default' => array( 'size' => .96 ),
			'condition' => array( 'hover_motion' => 'shrink' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-button-scale: {{SIZE}};' ),
		) );
		$this->add_control( 'motion_rotation', array(
			'label' => __( 'Rotation', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'deg' => array( 'min' => 1, 'max' => 20 ) ), 'default' => array( 'size' => 2, 'unit' => 'deg' ),
			'condition' => array( 'hover_motion' => array( 'rotate-left', 'rotate-right' ) ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-button-rotation: {{SIZE}}deg;' ),
		) );
		$this->add_control( 'transition_duration', array(
			'label' => __( 'Transition Duration', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'ms' => array( 'min' => 0, 'max' => 1500, 'step' => 10 ) ), 'default' => array( 'size' => 250, 'unit' => 'ms' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button, {{WRAPPER}} .arnsmesu-button__icon' => 'transition-duration: {{SIZE}}ms;' ),
		) );
		$this->add_control( 'transition_timing', array(
			'label' => __( 'Transition Timing', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'ease',
			'options' => array( 'linear' => 'Linear', 'ease' => 'Ease', 'ease-in' => 'Ease In', 'ease-out' => 'Ease Out', 'ease-in-out' => 'Ease In Out' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-button, {{WRAPPER}} .arnsmesu-button__icon' => 'transition-timing-function: {{VALUE}};' ),
		) );
		$this->add_control( 'icon_motion', array(
			'label' => __( 'Icon Motion', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'none', 'separator' => 'before',
			'options' => array( 'none' => __( 'None', 'arn-smart-site-utilities-for-elementor' ), 'forward' => __( 'Forward', 'arn-smart-site-utilities-for-elementor' ), 'backward' => __( 'Backward', 'arn-smart-site-utilities-for-elementor' ), 'up' => __( 'Up', 'arn-smart-site-utilities-for-elementor' ), 'down' => __( 'Down', 'arn-smart-site-utilities-for-elementor' ), 'spin' => __( 'Rotate', 'arn-smart-site-utilities-for-elementor' ) ),
		) );
		$this->add_control( 'icon_motion_distance', array(
			'label' => __( 'Icon Movement', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'range' => array( 'px' => array( 'min' => 1, 'max' => 40 ) ), 'default' => array( 'size' => 4 ),
			'condition' => array( 'icon_motion!' => 'none' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-button' => '--arnsmesu-icon-distance: {{SIZE}}px;' ),
		) );
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		$text = isset( $s['text'] ) ? (string) $s['text'] : '';
		if ( '' === trim( $text ) ) {
			if ( \Elementor\Plugin::instance()->editor && \Elementor\Plugin::instance()->editor->is_edit_mode() ) {
				echo '<div class="arnsmesu-button__editor-notice">' . esc_html__( 'Add button text to display the button.', 'arn-smart-site-utilities-for-elementor' ) . '</div>';
			}
			return;
		}
		$motion_options = array( 'none', 'up', 'down', 'left', 'right', 'grow', 'shrink', 'rotate-left', 'rotate-right' );
		$icon_motion_options = array( 'none', 'forward', 'backward', 'up', 'down', 'spin' );
		$motion = in_array( $s['hover_motion'] ?? 'none', $motion_options, true ) ? $s['hover_motion'] : 'none';
		$icon_motion = in_array( $s['icon_motion'] ?? 'none', $icon_motion_options, true ) ? $s['icon_motion'] : 'none';
		$position = 'before' === ( $s['icon_position'] ?? 'after' ) ? 'before' : 'after';
		$icon = is_array( $s['icon'] ?? null ) ? $s['icon'] : array();
		$has_icon = ! empty( $icon['value'] );

		$styles = array( 'solid', 'outline', 'gradient', 'gradient-outline', 'soft-glow', 'glow-border', 'glow-line', 'underline-slide', 'background-slide', 'glass' );
		$style = in_array( $s['visual_style'] ?? 'solid', $styles, true ) ? $s['visual_style'] : 'solid';
		$button_classes = array( 'arnsmesu-button', 'arnsmesu-button--style-' . $style, 'arnsmesu-button--motion-' . $motion, 'arnsmesu-button--icon-motion-' . $icon_motion );
		$animated_effects = array( 'mosaic-grid', 'mosaic-blocks', 'mosaic-dissolve', 'grid-flow', 'dot-field', 'light-sweep', 'gradient-mesh' );
		$animated_directions = array( 'normal', 'reverse', 'alternate' );
		$animated_enabled = 'yes' === ( $s['animated_background'] ?? '' );
		$requested_animated_effect = $s['animated_background_effect'] ?? 'mosaic-grid';
		if ( 'mosaic-flow' === $requested_animated_effect ) {
			$requested_animated_effect = 'grid-flow';
		}
		if ( 'mosaic-tiles' === $requested_animated_effect ) {
			$requested_animated_effect = 'mosaic-grid';
		}
		$animated_effect = in_array( $requested_animated_effect, $animated_effects, true ) ? $requested_animated_effect : 'mosaic-grid';
		$animated_direction = in_array( $s['animated_background_direction'] ?? 'normal', $animated_directions, true ) ? $s['animated_background_direction'] : 'normal';
		$animated_activation = 'hover' === ( $s['animated_background_activation'] ?? 'always' ) ? 'hover' : 'always';
		if ( $animated_enabled ) {
			$button_classes[] = 'arnsmesu-button--animated';
			$button_classes[] = 'arnsmesu-button--animated-' . $animated_effect;
			$button_classes[] = 'arnsmesu-button--animated-direction-' . $animated_direction;
			$button_classes[] = 'arnsmesu-button--animated-activation-' . $animated_activation;
		}
		$this->add_render_attribute( 'button', 'class', $button_classes );
		if ( ! empty( $s['html_id'] ) ) { $this->add_render_attribute( 'button', 'id', sanitize_html_class( (string) $s['html_id'] ) ); }
		$has_link = ! empty( $s['link']['url'] );
		$tag = $has_link ? 'a' : 'button';
		if ( $has_link ) { $this->add_link_attributes( 'button', $s['link'] ); }
		else { $this->add_render_attribute( 'button', 'type', 'button' ); }
		?>
		<div class="arnsmesu-button-wrap">
			<<?php echo esc_attr( $tag ); ?> <?php echo $this->get_render_attribute_string( 'button' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes. ?>>
				<?php if ( $animated_enabled ) : ?><span class="arnsmesu-button__animated-bg" aria-hidden="true"></span><?php endif; ?>
				<?php if ( $has_icon && 'before' === $position ) : ?><span class="arnsmesu-button__icon" aria-hidden="true"><?php \Elementor\Icons_Manager::render_icon( $icon ); ?></span><?php endif; ?>
				<span class="arnsmesu-button__text"><?php echo esc_html( $text ); ?></span>
				<?php if ( $has_icon && 'after' === $position ) : ?><span class="arnsmesu-button__icon" aria-hidden="true"><?php \Elementor\Icons_Manager::render_icon( $icon ); ?></span><?php endif; ?>
			</<?php echo esc_attr( $tag ); ?>>
		</div>
		<?php
	}
}
