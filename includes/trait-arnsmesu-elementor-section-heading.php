<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Optional, backward-compatible section heading controls for composite widgets. */
trait ARNSMESU_Elementor_Section_Heading {
	protected function arnsmesu_register_section_heading_controls() {
		$this->start_controls_section( 'arnsmesu_section_heading', array( 'label' => __( 'Section Heading', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'section_eyebrow', array( 'label' => __( 'Upper Title', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'label_block' => true ) );
		$this->add_control( 'section_title', array( 'label' => __( 'Title', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXTAREA, 'rows' => 2, 'label_block' => true, 'description' => __( 'Press Enter to add a manual line break.', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'section_title_tag', array( 'label' => __( 'Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'h2', 'options' => array( 'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5', 'h6' => 'H6', 'div' => 'DIV' ), 'condition' => array( 'section_title!' => '' ) ) );
		$this->add_control( 'section_subtitle', array( 'label' => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXTAREA, 'rows' => 2, 'label_block' => true ) );
		$this->add_control( 'section_description', array( 'label' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::WYSIWYG ) );
		$this->add_responsive_control( 'section_alignment', array( 'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE, 'default' => 'start', 'options' => array( 'start' => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' ) ), 'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ), 'end' => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' ) ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro' => 'text-align:{{VALUE}};' ) ) );
		$this->end_controls_section();
	}

	protected function arnsmesu_register_section_heading_style_controls() {
		$this->start_controls_section( 'arnsmesu_section_heading_style', array( 'label' => __( 'Section Heading', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'section_eyebrow_color', array( 'label' => __( 'Upper Title Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro__eyebrow' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'section_eyebrow_typography', 'selector' => '{{WRAPPER}} .arnsmesu-widget-intro__eyebrow' ) );
		$this->add_control( 'section_title_color', array( 'label' => __( 'Title Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro__title' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'section_title_typography', 'selector' => '{{WRAPPER}} .arnsmesu-widget-intro__title' ) );
		$this->add_control( 'section_subtitle_color', array( 'label' => __( 'Subtitle Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro__subtitle' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'section_subtitle_typography', 'selector' => '{{WRAPPER}} .arnsmesu-widget-intro__subtitle' ) );
		$this->add_control( 'section_description_color', array( 'label' => __( 'Description Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro__description' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'section_description_typography', 'selector' => '{{WRAPPER}} .arnsmesu-widget-intro__description' ) );
		$this->add_responsive_control( 'section_heading_spacing', array( 'label' => __( 'Bottom Spacing', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'size_units' => array( 'px', 'em' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 160 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro' => 'margin-block-end:{{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();
	}

	protected function arnsmesu_render_section_heading( $settings ) {
		$eyebrow = isset( $settings['section_eyebrow'] ) ? trim( (string) $settings['section_eyebrow'] ) : '';
		$title = isset( $settings['section_title'] ) ? trim( (string) $settings['section_title'] ) : '';
		$subtitle = isset( $settings['section_subtitle'] ) ? trim( (string) $settings['section_subtitle'] ) : '';
		$description = isset( $settings['section_description'] ) ? trim( (string) $settings['section_description'] ) : '';
		if ( '' === $eyebrow && '' === $title && '' === $subtitle && '' === wp_strip_all_tags( $description ) ) { return; }
		$allowed = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div' );
		$tag = isset( $settings['section_title_tag'] ) && in_array( $settings['section_title_tag'], $allowed, true ) ? $settings['section_title_tag'] : 'h2';
		echo '<header class="arnsmesu-widget-intro">';
		if ( $eyebrow ) { echo '<div class="arnsmesu-widget-intro__eyebrow">' . esc_html( $eyebrow ) . '</div>'; }
		if ( $title ) { echo '<' . esc_attr( $tag ) . ' class="arnsmesu-widget-intro__title">' . esc_html( $title ) . '</' . esc_attr( $tag ) . '>'; }
		if ( $subtitle ) { echo '<div class="arnsmesu-widget-intro__subtitle">' . esc_html( $subtitle ) . '</div>'; }
		if ( $description ) { echo '<div class="arnsmesu-widget-intro__description">' . wp_kses_post( wpautop( $description ) ) . '</div>'; }
		echo '</header>';
	}
}
