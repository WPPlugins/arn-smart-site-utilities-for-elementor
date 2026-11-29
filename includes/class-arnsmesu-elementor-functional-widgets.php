<?php
/** Contact and business-hours widgets. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

abstract class ARNSMESU_Elementor_New_Widget_Base extends ARNSMESU_Elementor_Widget_Base {
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_style_depends() {
		if ( 'arnsmesu-business-hours' === $this->get_name() ) {
			return array_merge( array( 'arnsmesu-conversion' ), ARNSMESU_Icon_Library::style_handles() );
		}
		return array_merge( array( 'arnsmesu-content' ), ARNSMESU_Icon_Library::style_handles() );
	}
	protected function tags() {
		return array(
			'h2' => 'H2',
			'h3' => 'H3',
			'h4' => 'H4',
			'h5' => 'H5',
			'h6' => 'H6',
			'div' => 'DIV',
			'p' => 'P',
			'span' => 'SPAN'
		);
	}
	protected function safe_tag( $value, $fallback = 'div' ) {
		return array_key_exists( $value, $this->tags() ) ? $value : $fallback;
	}
	protected function align_options() {
		return array(
			'start' => array(
				'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
				'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' )
			),
			'center' => array(
				'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
				'icon' => 'eicon-text-align-center'
			),
			'end' => array(
				'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
				'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' )
			)
		);
	}
	protected function add_intro_controls( $section = 'intro' ) {
		$this->start_controls_section(
			$section,
			array( 'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_control(
			'upper_title',
			array(
				'label' => __( 'Upper Title', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXTAREA,
				'rows' => 2,
				'label_block' => true
			)
		);
		$this->add_control(
			'title',
			array(
				'label' => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXTAREA,
				'rows' => 2,
				'label_block' => true
			)
		);
		$this->add_control(
			'title_tag',
			array(
				'label' => __( 'Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'h3',
				'options' => $this->tags()
			)
		);
		$this->add_control(
			'subtitle',
			array(
				'label' => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXTAREA,
				'rows' => 2,
				'label_block' => true
			)
		);
		$this->add_control(
			'description',
			array(
				'label' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXTAREA,
				'rows' => 3
			)
		);
		$this->add_responsive_control(
			'intro_align',
			array(
				'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::CHOOSE,
				'options' => $this->align_options(),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro' => 'text-align:{{VALUE}};' )
			)
		);
		$this->end_controls_section();
	}
	protected function add_intro_styles() {
		$this->start_controls_section(
			'intro_style',
			array(
				'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE
			)
		);
		foreach ( array(
			'upper-title' => __( 'Upper Title', 'arn-smart-site-utilities-for-elementor' ),
			'title' => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
			'subtitle' => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Description', 'arn-smart-site-utilities-for-elementor' )
		) as $class => $label ) {
			$key = str_replace( '-', '_', $class );
			$this->add_control(
				$key . '_heading',
				array(
					'label' => $label,
					'type' => \Elementor\Controls_Manager::HEADING,
					'separator' => 'upper_title' === $key ? 'none' : 'before'
				)
			);
			$this->add_control(
				$key . '_color',
				array(
					'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
					'type' => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro__' . $class => 'color:{{VALUE}};' )
				)
			);
			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				array( 'name' => $key . '_typography', 'selector' => '{{WRAPPER}} .arnsmesu-widget-intro__' . $class )
			);
			$this->add_responsive_control(
				$key . '_gap',
				array(
					'label' => __( 'Bottom Gap', 'arn-smart-site-utilities-for-elementor' ),
					'type' => \Elementor\Controls_Manager::SLIDER,
					'range' => array( 'px' => array( 'min' => 0, 'max' => 120 ) ),
					'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro__' . $class => 'margin-block-end:{{SIZE}}{{UNIT}};' )
				)
			);
		}
		$this->end_controls_section();
	}
	protected function render_intro( $s ) {
		if ( ! array_filter( array(
			$s['upper_title'] ?? '',
			$s['title'] ?? '',
			$s['subtitle'] ?? '',
			$s['description'] ?? ''
		) ) ) return;
		echo '<div class="arnsmesu-widget-intro">';
		if ( ! empty( $s['upper_title'] ) ) echo '<div class="arnsmesu-widget-intro__upper-title">'
			. esc_html( $s['upper_title'] )
			. '</div>';
		if ( ! empty( $s['title'] ) ) {
			$tag = $this->safe_tag( $s['title_tag'] ?? 'h3', 'h3' );
			echo '<'
				. esc_attr( $tag )
				. ' class="arnsmesu-widget-intro__title">'
				. esc_html( $s['title'] )
				. '</'
				. esc_attr( $tag )
				. '>';
		}
		if ( ! empty( $s['subtitle'] ) ) echo '<div class="arnsmesu-widget-intro__subtitle">'
			. esc_html( $s['subtitle'] )
			. '</div>';
		if ( ! empty( $s['description'] ) ) echo '<div class="arnsmesu-widget-intro__description">'
			. nl2br( esc_html( $s['description'] ) )
			. '</div>';
		echo '</div>';
	}
	protected function render_icon( $icon ) {
		if ( is_array( $icon ) && ! empty( $icon['value'] ) ) \Elementor\Icons_Manager::render_icon(
			$icon,
			array( 'aria-hidden' => 'true' )
		);
	}
}

final class ARNSMESU_Elementor_Get_In_Touch extends ARNSMESU_Elementor_New_Widget_Base {
	public function get_name() { return 'arnsmesu-get-in-touch'; }
	public function get_title() { return __( 'ARN Get in Touch', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-mail'; }
	public function get_keywords() { return array( 'contact', 'phone', 'email', 'address', 'social', 'arn' ); }
	protected function register_controls() {
		$this->add_intro_controls();
		$this->start_controls_section(
			'contacts',
			array( 'label' => __( 'Contact Information', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_control(
			'source',
			array(
				'label' => __( 'Information Source', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'company',
				'options' => array(
					'company' => __( 'Site Utilities Company Information', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Information', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_control(
			'group_title_tag',
			array(
				'label' => __( 'Section Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'h4',
				'options' => $this->tags(),
				'condition' => array( 'source' => 'custom' )
			)
		);
		$this->contact_repeater( 'addresses', __( 'Addresses', 'arn-smart-site-utilities-for-elementor' ), 'address' );
		$this->contact_repeater( 'phones', __( 'Phone Numbers', 'arn-smart-site-utilities-for-elementor' ), 'phone' );
		$this->contact_repeater( 'emails', __( 'Email Addresses', 'arn-smart-site-utilities-for-elementor' ), 'email' );
		$this->contact_repeater( 'socials', __( 'Social Media', 'arn-smart-site-utilities-for-elementor' ), 'social' );
		$this->add_control(
			'social_layout',
			array(
				'label' => __( 'Social Media Display', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'list',
				'options' => array(
					'icons' => __( 'Horizontal Icons Only', 'arn-smart-site-utilities-for-elementor' ),
					'list' => __( 'Vertical Icon + Text', 'arn-smart-site-utilities-for-elementor' )
				),
				'selectors_dictionary' => array( 'icons' => 'row', 'list' => 'column' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group--socials .arnsmesu-get-in-touch__grid' => 'display:flex;flex-direction:{{VALUE}};flex-wrap:wrap;' )
			)
		);
		$this->add_responsive_control(
			'social_alignment',
			array(
				'label' => __( 'Social Media Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::CHOOSE,
				'default' => 'flex-start',
				'options' => array(
					'flex-start' => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon' => self::inline_side_icon( 'eicon-h-align-', 'start' )
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon' => 'eicon-h-align-center'
					),
					'flex-end' => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon' => self::inline_side_icon( 'eicon-h-align-', 'end' )
					)
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group--socials .arnsmesu-get-in-touch__grid' => 'align-items:{{VALUE}};justify-content:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'columns',
			array(
				'label' => __( 'Columns', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => '2',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'options' => array( '1' => '1', '2' => '2', '3' => '3', '4' => '4' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__grid' => 'grid-template-columns:repeat({{VALUE}},minmax(0,1fr));' )
			)
		);
		$this->end_controls_section();
		$this->add_intro_styles();

		$this->start_controls_section(
			'get_in_touch_box_style',
			array(
				'label' => __( 'Widget Box', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE
			)
		);
		$this->add_control(
			'widget_background',
			array(
				'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch' => 'background-color:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'widget_padding',
			array(
				'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'widget_max_width',
			array(
				'label' => __( 'Maximum Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range' => array(
					'px' => array( 'min' => 200, 'max' => 1600 ),
					'%' => array( 'min' => 10, 'max' => 100 )
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch' => 'width:100%;max-width:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_control( 'widget_alignment', array(
			'label' => __( 'Box Alignment', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'start',
			'options' => array(
				'start' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
				'center' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
				'end' => __( 'End', 'arn-smart-site-utilities-for-elementor' )
			),
			'selectors_dictionary' => array(
				'start' => 'margin-inline-start:0;margin-inline-end:auto;',
				'center' => 'margin-inline-start:auto;margin-inline-end:auto;',
				'end' => 'margin-inline-start:auto;margin-inline-end:0;'
			),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch' => '{{VALUE}}' ),
		) );
		$this->add_responsive_control(
			'intro_contacts_gap',
			array(
				'label' => __( 'Heading to Contacts Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range' => array(
					'px' => array( 'min' => 0, 'max' => 240 ),
					'em' => array( 'min' => 0, 'max' => 15, 'step' => .1 )
				),
				'default' => array( 'unit' => 'px', 'size' => 28 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch .arnsmesu-widget-intro' => 'margin-block-end:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'widget_border', 'selector' => '{{WRAPPER}} .arnsmesu-get-in-touch' )
		);
		$this->add_responsive_control(
			'widget_radius',
			array(
				'label' => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'widget_shadow', 'selector' => '{{WRAPPER}} .arnsmesu-get-in-touch' )
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'group_title_style',
			array(
				'label' => __( 'Section Titles', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'source' => 'custom' )
			)
		);
		$this->add_control(
			'group_title_color',
			array(
				'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group-title' => 'color:{{VALUE}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'group_title_typography', 'selector' => '{{WRAPPER}} .arnsmesu-get-in-touch__group-title' )
		);
		$this->add_responsive_control(
			'group_title_alignment',
			array(
				'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::CHOOSE,
				'options' => $this->align_options(),
				'default' => 'start',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group-title' => 'text-align:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'group_title_gap',
			array(
				'label' => __( 'Title to Items Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 120 ) ),
				'default' => array( 'size' => 12 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group-title' => 'margin-block-end:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'group_gap',
			array(
				'label' => __( 'Sections Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 160 ) ),
				'default' => array( 'size' => 28 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__groups' => 'gap:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'group_title_offset_y',
			array(
				'label' => __( 'Title Vertical Offset', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range' => array( 'px' => array( 'min' => -60, 'max' => 60 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group-title' => 'position:relative;top:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'group_title_padding',
			array(
				'label' => __( 'Title Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group-title' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_control(
			'group_background',
			array(
				'label' => __( 'Section Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group' => 'background-color:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'group_padding',
			array(
				'label' => __( 'Section Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'group_border', 'selector' => '{{WRAPPER}} .arnsmesu-get-in-touch__group' )
		);
		$this->add_responsive_control(
			'group_radius',
			array(
				'label' => __( 'Section Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'group_shadow', 'selector' => '{{WRAPPER}} .arnsmesu-get-in-touch__group' )
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'contact_style',
			array(
				'label' => __( 'Contact Items', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE
			)
		);
		$this->add_responsive_control(
			'item_gap',
			array(
				'label' => __( 'Items Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 100 ) ),
				'default' => array( 'size' => 20 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__grid' => 'gap:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'item_row_gap',
			array(
				'label' => __( 'Row Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 160 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__grid' => 'row-gap:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'item_column_gap',
			array(
				'label' => __( 'Column Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 160 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__grid' => 'column-gap:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'icon_text_gap',
			array(
				'label' => __( 'Icon to Text Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 100 ) ),
				'default' => array( 'size' => 14 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item' => 'gap:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'item_direction',
			array(
				'label' => __( 'Item Direction', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'row',
				'options' => array(
					'row' => __( 'Icon Beside Text', 'arn-smart-site-utilities-for-elementor' ),
					'column' => __( 'Icon Above Text', 'arn-smart-site-utilities-for-elementor' )
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item' => 'flex-direction:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'item_alignment',
			array(
				'label' => __( 'Vertical Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'flex-start',
				'options' => array(
					'flex-start' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
					'center' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
					'flex-end' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
					'stretch' => __( 'Stretch', 'arn-smart-site-utilities-for-elementor' )
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item' => 'align-items:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'item_min_height',
			array(
				'label' => __( 'Minimum Height', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range' => array( 'px' => array( 'min' => 0, 'max' => 400 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item' => 'min-height:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'item_padding',
			array(
				'label' => __( 'Item Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_control(
			'item_background',
			array(
				'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item' => 'background-color:{{VALUE}};' )
			)
		);
		$this->add_control(
			'item_hover_background',
			array(
				'label' => __( 'Hover Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item:hover,{{WRAPPER}} .arnsmesu-contact-item:focus-visible' => 'background-color:{{VALUE}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'item_border', 'selector' => '{{WRAPPER}} .arnsmesu-contact-item' )
		);
		$this->add_responsive_control(
			'item_radius',
			array(
				'label' => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'item_shadow', 'selector' => '{{WRAPPER}} .arnsmesu-contact-item' )
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name' => 'item_hover_shadow',
				'label' => __( 'Hover Box Shadow', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-contact-item:hover,{{WRAPPER}} .arnsmesu-contact-item:focus-visible'
			)
		);
		$this->add_responsive_control(
			'item_hover_offset',
			array(
				'label' => __( 'Hover Vertical Movement', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range' => array( 'px' => array( 'min' => -30, 'max' => 30 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item:hover,{{WRAPPER}} .arnsmesu-contact-item:focus-visible' => 'transform:translateY({{SIZE}}{{UNIT}});' )
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'contact_icon_style',
			array(
				'label' => __( 'Contact Icons', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE
			)
		);
		$this->add_control(
			'icon_color',
			array(
				'label' => __( 'Icon Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__icon' => 'color:{{VALUE}};' )
			)
		);
		$this->add_control(
			'icon_hover_color',
			array(
				'label' => __( 'Hover Icon Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item:hover .arnsmesu-contact-item__icon,{{WRAPPER}} .arnsmesu-contact-item:focus-visible .arnsmesu-contact-item__icon' => 'color:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'icon_size',
			array(
				'label' => __( 'Icon Size', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 8, 'max' => 100 ) ),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-contact-item__icon svg' => 'width:{{SIZE}}{{UNIT}};height:{{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .arnsmesu-contact-item__icon i' => 'font-size:{{SIZE}}{{UNIT}};'
				)
			)
		);
		$this->add_responsive_control(
			'icon_box_size',
			array(
				'label' => __( 'Icon Box Size', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range' => array( 'px' => array( 'min' => 8, 'max' => 180 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__icon' => 'width:{{SIZE}}{{UNIT}};height:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'icon_padding',
			array(
				'label' => __( 'Icon Box Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__icon' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'icon_vertical_offset',
			array(
				'label' => __( 'Icon Vertical Offset', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range' => array( 'px' => array( 'min' => -60, 'max' => 60 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__icon' => 'position:relative;top:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_control(
			'icon_background',
			array(
				'label' => __( 'Icon Box Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__icon' => 'background-color:{{VALUE}};' )
			)
		);
		$this->add_control(
			'icon_hover_background',
			array(
				'label' => __( 'Hover Icon Box Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item:hover .arnsmesu-contact-item__icon,{{WRAPPER}} .arnsmesu-contact-item:focus-visible .arnsmesu-contact-item__icon' => 'background-color:{{VALUE}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'icon_border', 'selector' => '{{WRAPPER}} .arnsmesu-contact-item__icon' )
		);
		$this->add_responsive_control(
			'icon_radius',
			array(
				'label' => __( 'Icon Box Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__icon' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'icon_shadow', 'selector' => '{{WRAPPER}} .arnsmesu-contact-item__icon' )
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'contact_text_style',
			array(
				'label' => __( 'Contact Text', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE
			)
		);
		$this->add_responsive_control(
			'content_vertical_offset',
			array(
				'label' => __( 'Text Vertical Offset', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __(
					'Use a positive value, such as 6px, to move the contact text down relative to its icon.',
					'arn-smart-site-utilities-for-elementor'
				),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range' => array( 'px' => array( 'min' => -60, 'max' => 60 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__content' => 'position:relative;top:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'content_horizontal_offset',
			array(
				'label' => __( 'Text Horizontal Offset', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range' => array( 'px' => array( 'min' => -100, 'max' => 100 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__content' => 'position:relative;inset-inline-start:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'content_alignment',
			array(
				'label' => __( 'Text Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::CHOOSE,
				'default' => 'start',
				'options' => $this->align_options(),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__content' => 'text-align:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'label_value_gap',
			array(
				'label' => __( 'Label to Value Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range' => array(
					'px' => array( 'min' => 0, 'max' => 80 ),
					'em' => array( 'min' => 0, 'max' => 5, 'step' => .1 )
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__content' => 'gap:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_control(
			'label_color',
			array(
				'label' => __( 'Label Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__label' => 'color:{{VALUE}};' )
			)
		);
		$this->add_control(
			'label_hover_color',
			array(
				'label' => __( 'Hover Label Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item:hover .arnsmesu-contact-item__label,{{WRAPPER}} .arnsmesu-contact-item:focus-visible .arnsmesu-contact-item__label' => 'color:{{VALUE}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'label_typography', 'selector' => '{{WRAPPER}} .arnsmesu-contact-item__label' )
		);
		$this->add_control(
			'value_color',
			array(
				'label' => __( 'Value Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item__value' => 'color:{{VALUE}};' )
			)
		);
		$this->add_control(
			'value_hover_color',
			array(
				'label' => __( 'Value Hover Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} a.arnsmesu-contact-item:hover .arnsmesu-contact-item__value,{{WRAPPER}} a.arnsmesu-contact-item:focus-visible .arnsmesu-contact-item__value' => 'color:{{VALUE}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'value_typography', 'selector' => '{{WRAPPER}} .arnsmesu-contact-item__value' )
		);
		$this->add_control(
			'value_decoration',
			array(
				'label' => __( 'Link Decoration', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'none',
				'options' => array(
					'none' => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
					'underline' => __( 'Underline', 'arn-smart-site-utilities-for-elementor' )
				),
				'selectors' => array( '{{WRAPPER}} a.arnsmesu-contact-item .arnsmesu-contact-item__value' => 'text-decoration:{{VALUE}};' )
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'contact_type_style',
			array(
				'label' => __( 'Contact Type Overrides', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE
			)
		);
		foreach ( array(
			'address' => __( 'Address', 'arn-smart-site-utilities-for-elementor' ),
			'phone' => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
			'email' => __( 'Email', 'arn-smart-site-utilities-for-elementor' ),
			'whatsapp' => __( 'WhatsApp', 'arn-smart-site-utilities-for-elementor' ),
			'social' => __( 'Social Media', 'arn-smart-site-utilities-for-elementor' )
		) as $type_key => $type_label ) {
			$this->add_control(
				$type_key . '_override_heading',
				array(
					'label' => $type_label,
					'type' => \Elementor\Controls_Manager::HEADING,
					'separator' => 'address' === $type_key ? 'none' : 'before'
				)
			);
			if ( 'whatsapp' !== $type_key ) {
				$this->add_control(
					$type_key . '_title_color',
					array(
						'label' => __( 'Section Title Color', 'arn-smart-site-utilities-for-elementor' ),
						'type' => \Elementor\Controls_Manager::COLOR,
						'condition' => array( 'source' => 'custom' ),
						'selectors' => array( '{{WRAPPER}} .arnsmesu-get-in-touch__group--' . ( 'address' === $type_key ? 'addresses' : ( 'social' === $type_key ? 'socials' : $type_key . 's' ) ) . ' .arnsmesu-get-in-touch__group-title' => 'color:{{VALUE}};' )
					)
				);
			}
			$this->add_control(
				$type_key . '_icon_color',
				array(
					'label' => __( 'Icon Color', 'arn-smart-site-utilities-for-elementor' ),
					'type' => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item--' . $type_key . ' .arnsmesu-contact-item__icon' => 'color:{{VALUE}};' )
				)
			);
			$this->add_control(
				$type_key . '_value_color',
				array(
					'label' => __( 'Value Color', 'arn-smart-site-utilities-for-elementor' ),
					'type' => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-item--' . $type_key . ' .arnsmesu-contact-item__value' => 'color:{{VALUE}};' )
				)
			);
		}
		$this->end_controls_section();
	}
	private function contact_repeater( $key, $label, $type ) {
		/* translators: %s: contact section label. */
		$this->add_control( $key . '_section_title', array( 'label' => sprintf( __( '%s Section Title', 'arn-smart-site-utilities-for-elementor' ), $label ), 'type' => \Elementor\Controls_Manager::TEXT, 'label_block' => true, 'placeholder' => $label, 'condition' => array( 'source' => 'custom' ) ) );
		$r = new \Elementor\Repeater();
		if ( 'phone' === $type ) {
			$r->add_control(
				'item_type',
				array(
					'label' => __( 'Contact Type', 'arn-smart-site-utilities-for-elementor' ),
					'type' => \Elementor\Controls_Manager::SELECT,
					'default' => 'phone',
					'options' => array(
						'phone' => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
						'whatsapp' => __( 'WhatsApp', 'arn-smart-site-utilities-for-elementor' )
					)
				)
			);
		} else {
			$r->add_control( 'item_type', array( 'type' => \Elementor\Controls_Manager::HIDDEN, 'default' => $type ) );
		}
		$r->add_control(
			'icon',
			array(
				'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::ICONS
			)
		);
		$r->add_control(
			'label',
			array(
				'label' => __( 'Label', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXT
			)
		);
		$text_control = array(
			'label' => __( 'Visible Text', 'arn-smart-site-utilities-for-elementor' ),
			'type' => 'address' === $type ? \Elementor\Controls_Manager::TEXTAREA : \Elementor\Controls_Manager::TEXT,
			'label_block' => true,
		);
		if ( 'address' === $type ) {
			$text_control['rows'] = 4;
			$text_control['description'] = __(
				'Press Enter to create a new address line. HTML is not required.',
				'arn-smart-site-utilities-for-elementor'
			);
		}
		$r->add_control( 'text', $text_control );
		$r->add_control(
			'direction',
			array(
				'label' => __( 'Text Direction', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => in_array( $type, array( 'phone', 'email', 'social' ), true ) ? 'ltr' : 'auto',
				'options' => ARNSMESU_Text_Support::direction_options()
			)
		);
		$r->add_control(
			'link',
			array(
				'label' => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::URL,
				'description' => in_array( $type, array( 'phone', 'email' ), true ) ? __(
					'Leave empty to create the phone/email link automatically.',
					'arn-smart-site-utilities-for-elementor'
				) : ''
			)
		);
		$this->add_control(
			$key,
			array(
				'label' => $label,
				'type' => \Elementor\Controls_Manager::REPEATER,
				'fields' => $r->get_controls(),
				'title_field' => '{{{ label || text }}}',
				'condition' => array( 'source' => 'custom' )
			)
		);
	}
	/**
	 * Company contact rows. The "Icons" social layout shows only icons, so the
	 * company social links get their brand icon there (no icon would leave an
	 * invisible link); the list layout keeps its icon-free rows.
	 *
	 * @param bool $social_icons Whether the social links are shown as icons.
	 */
	private function company_items( $social_icons = false ) {
		$brand_icons = array(
			'facebook'  => 'fab fa-facebook-f',
			'instagram' => 'fab fa-instagram',
			'linkedin'  => 'fab fa-linkedin-in',
			'x'         => 'fab fa-x-twitter',
			'youtube'   => 'fab fa-youtube',
			'tiktok'    => 'fab fa-tiktok',
		);
		$items = array();
		$map = array(
			array(
				'address',
				__( 'Address', 'arn-smart-site-utilities-for-elementor' ),
				ARNSMESU_Global_Company_Information::value( 'company_address' ),
				ARNSMESU_Global_Company_Information::link( 'map' )
			),
			array(
				'phone',
				__( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
				ARNSMESU_Global_Company_Information::value( 'company_phone_1' ),
				ARNSMESU_Global_Company_Information::link( 'phone' )
			),
			array(
				'email',
				__( 'Email', 'arn-smart-site-utilities-for-elementor' ),
				ARNSMESU_Global_Company_Information::value( 'site_email' ),
				ARNSMESU_Global_Company_Information::link( 'email' )
			),
			array(
				'whatsapp',
				__( 'WhatsApp', 'arn-smart-site-utilities-for-elementor' ),
				ARNSMESU_Global_Company_Information::value( 'company_whatsapp' ),
				ARNSMESU_Global_Company_Information::link( 'whatsapp' )
			),
		);
		foreach ( array( 'facebook', 'instagram', 'linkedin', 'x', 'youtube', 'tiktok' ) as $network ) {
			$url = ARNSMESU_Global_Company_Information::link( $network );
			if ( $url ) $map[] = array( 'social', ucfirst( $network ), ucfirst( $network ), $url, $network );
		}
		foreach ( $map as $row ) {
			if ( ! $row[2] ) {
				continue;
			}
			$icon = array();
			if ( $social_icons && isset( $row[4], $brand_icons[ $row[4] ] ) ) {
				$icon = array( 'value' => $brand_icons[ $row[4] ], 'library' => 'fa-brands' );
				// These icons are not control values, so Elementor does not load their font; inline SVG icons need none.
				if ( ! \Elementor\Plugin::$instance->experiments->is_feature_active( 'e_font_icon_svg' ) ) {
					wp_enqueue_style( 'elementor-icons-fa-brands' );
				}
			}
			$items[] = array(
				'item_type' => $row[0],
				'label' => $row[1],
				'text' => $row[2],
				'url' => $row[3],
				'icon' => $icon,
				'direction' => in_array(
					$row[0],
					array( 'phone', 'email', 'whatsapp', 'social' ),
					true
				) ? 'ltr' : 'auto'
			);
		}
		return $items;
	}
	private function has_visible_items( $items ) {
		foreach ( is_array( $items ) ? $items : array() as $item ) if ( '' !== trim( (string) ( $item['text'] ?? '' ) ) ) return true;
		return false;
	}
	private function render_contact_items( $items, $prefix ) {
		foreach ( is_array( $items ) ? $items : array() as $i => $item ) {
			$text = trim( (string) ( $item['text'] ?? '' ) ); if ( '' === $text ) continue;
			$prefix_types = array(
				'addresses' => 'address',
				'phones' => 'phone',
				'emails' => 'email',
				'socials' => 'social'
			);
			$type = sanitize_key( $item['item_type'] ?? ( $prefix_types[ $prefix ] ?? '' ) );
			$url = $item['url'] ?? ( $item['link']['url'] ?? '' );
			if ( ! $url ) {
				if ( 'email' === $type || false !== strpos( $text, '@' ) ) {
					$email = sanitize_email( $text );
					if ( $email ) {
						$url = 'mailto:' . $email;
					}
				}
				elseif ( 'whatsapp' === $type ) {
					$number = preg_replace( '/\D/', '', $text );
					if ( $number ) {
						$url = 'https://wa.me/' . $number;
					}
				}
				elseif ( 'phone' === $type || preg_match( '/^[+0-9 ()-]+$/', $text ) ) {
					$number = preg_replace( '/[^0-9+]/', '', $text );
					if ( $number ) {
						$url = 'tel:' . $number;
					}
				}
			}
			$key = 'contact_' . sanitize_key( $prefix ) . '_' . $i;
			$tag = $url ? 'a' : 'div';
			$this->add_render_attribute( $key, 'class', 'arnsmesu-contact-item' );
			if ( in_array( $type, array( 'address', 'phone', 'email', 'whatsapp', 'social' ), true ) ) {
				$this->add_render_attribute( $key, 'class', 'arnsmesu-contact-item--' . $type );
			}
			if ( 'social' === $type ) { $this->add_render_attribute( $key, 'aria-label', $item['label'] ?? $text ); }
			if ( $url ) {
				$link = is_array( $item['link'] ?? null ) ? $item['link'] : array();
				$link['url'] = $url;
				$this->add_link_attributes( $key, $link );
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes.
			echo '<' . esc_attr( $tag ) . ' ' . $this->get_render_attribute_string( $key ) . '><span class="arnsmesu-contact-item__icon">'; $this->render_icon( $item['icon'] ?? array() ); echo '</span><span class="arnsmesu-contact-item__content">';
			if ( ! empty( $item['label'] ) ) echo '<span class="arnsmesu-contact-item__label">'
				. esc_html( $item['label'] )
				. '</span>';
			$direction = $item['direction'] ?? ( in_array(
				$type,
				array( 'phone', 'email', 'whatsapp', 'social' ),
				true
			) ? 'ltr' : 'auto' );
			if ( 'address' === $type ) {
				$text = preg_replace( '/<br\s*\/?\s*>/i', "\n", $text );
				$value = nl2br( ARNSMESU_Text_Support::isolate( $text, $direction ), false );
			} else {
				$value = ARNSMESU_Text_Support::isolate( $text, $direction );
			}
			echo '<span class="arnsmesu-contact-item__value">' . $value . '</span></span></' . esc_attr( $tag ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Text Support; only generated br tags are added.
		}
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		$social_layout = $s['social_layout'] ?? 'list';
		if ( ! in_array( $social_layout, array( 'icons', 'list' ), true ) ) {
			$social_layout = 'list';
		}
		echo '<div class="arnsmesu-get-in-touch arnsmesu-get-in-touch--social-'
			. esc_attr( $social_layout )
			. ' arnsmesu-design-system">';
		$this->render_intro( $s );
		if ( 'company' === ( $s['source'] ?? 'company' ) ) {
			echo '<div class="arnsmesu-get-in-touch__grid">';
			$this->render_contact_items( $this->company_items( 'icons' === $social_layout ), 'company' );
			echo '</div>';
		} else {
			$tag = $this->safe_tag( $s['group_title_tag'] ?? 'h4', 'h4' );
			$groups = array(
				'addresses' => $s['addresses'] ?? array(),
				'phones' => $s['phones'] ?? array(),
				'emails' => $s['emails'] ?? array(),
				'socials' => $s['socials'] ?? array()
			);
			$has_group_titles = false;
			foreach ( array_keys( $groups ) as $key ) if ( '' !== trim( (string) ( $s[ $key . '_section_title' ] ?? '' ) ) ) {
				$has_group_titles = true;
				break;
			}
			if ( ! $has_group_titles ) {
				echo '<div class="arnsmesu-get-in-touch__grid">';
				$this->render_contact_items(
					array_merge( $groups['addresses'], $groups['phones'], $groups['emails'], $groups['socials'] ),
					'custom'
				);
				echo '</div>';
			} else {
				echo '<div class="arnsmesu-get-in-touch__groups">';
				foreach ( $groups as $key => $items ) {
					if ( ! $this->has_visible_items( $items ) ) continue;
					$title = trim( (string) ( $s[ $key . '_section_title' ] ?? '' ) );
					echo '<div class="arnsmesu-get-in-touch__group arnsmesu-get-in-touch__group--'
						. esc_attr( $key )
						. '">';
					if ( '' !== $title ) echo '<'
						. esc_attr( $tag )
						. ' class="arnsmesu-get-in-touch__group-title">'
						. esc_html( $title )
						. '</'
						. esc_attr( $tag )
						. '>';
					echo '<div class="arnsmesu-get-in-touch__grid">';
					$this->render_contact_items( $items, $key );
					echo '</div></div>';
				}
				echo '</div>';
			}
		}
		echo '</div>';
	}
}

final class ARNSMESU_Elementor_Business_Hours extends ARNSMESU_Elementor_New_Widget_Base {
	public function get_name() { return 'arnsmesu-business-hours'; }
	public function get_title() { return __( 'ARN Business Hours', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-clock-o'; }
	public function get_keywords() { return array( 'hours', 'opening', 'schedule', 'business', 'arn' ); }
	protected function register_controls() {
		$this->add_intro_controls();
		$this->start_controls_section(
			'hours_content',
			array( 'label' => __( 'Business Hours', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_control(
			'source',
			array(
				'label' => __( 'Source', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'custom',
				'options' => array(
					'custom' => __( 'Custom Schedule', 'arn-smart-site-utilities-for-elementor' ),
					'company' => __( 'Company Information Text', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$r = new \Elementor\Repeater();
		$r->add_control(
			'day_key',
			array(
				'label' => __( 'Day', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'monday',
				'options' => array(
					'monday' => __( 'Monday', 'arn-smart-site-utilities-for-elementor' ),
					'tuesday' => __( 'Tuesday', 'arn-smart-site-utilities-for-elementor' ),
					'wednesday' => __( 'Wednesday', 'arn-smart-site-utilities-for-elementor' ),
					'thursday' => __( 'Thursday', 'arn-smart-site-utilities-for-elementor' ),
					'friday' => __( 'Friday', 'arn-smart-site-utilities-for-elementor' ),
					'saturday' => __( 'Saturday', 'arn-smart-site-utilities-for-elementor' ),
					'sunday' => __( 'Sunday', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$r->add_control(
			'day',
			array(
				'label' => __( 'Visible Day Name', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Monday', 'arn-smart-site-utilities-for-elementor' )
			)
		);
		$r->add_control(
			'hours',
			array(
				'label' => __( 'Hours', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXT,
				'default' => '09:00 – 18:00',
				'description' => __(
					'Multiple intervals are allowed, for example 09:00–12:00 / 13:00–18:00.',
					'arn-smart-site-utilities-for-elementor'
				)
			)
		);
		$r->add_control(
			'closed',
			array(
				'label' => __( 'Closed', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes'
			)
		);
		$r->add_control(
			'open_24',
			array(
				'label' => __( 'Open 24 Hours', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes'
			)
		);
		$r->add_control(
			'highlight',
			array(
				'label' => __( 'Highlight Row', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes'
			)
		);
		$this->add_control(
			'days',
			array(
				'type' => \Elementor\Controls_Manager::REPEATER,
				'fields' => $r->get_controls(),
				'title_field' => '{{{ day }}}',
				'condition' => array( 'source' => 'custom' ),
				'default' => $this->default_days()
			)
		);
		$this->add_control(
			'auto_today',
			array(
				'label' => __( 'Automatically Highlight Today', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default' => 'yes',
				'condition' => array( 'source' => 'custom' )
			)
		);
		$this->add_control(
			'closed_label',
			array(
				'label' => __( 'Closed Label', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Closed', 'arn-smart-site-utilities-for-elementor' )
			)
		);
		$this->add_control(
			'open_24_label',
			array(
				'label' => __( '24 Hours Label', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Open 24 Hours', 'arn-smart-site-utilities-for-elementor' )
			)
		);
		$this->add_control(
			'button_text',
			array(
				'label' => __( 'Optional Button Text', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXT
			)
		);
		$this->add_control(
			'button_link',
			array(
				'label' => __( 'Button Link', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::URL,
				'condition' => array( 'button_text!' => '' )
			)
		);
		$this->end_controls_section();
		$this->add_intro_styles();
		$this->start_controls_section(
			'hours_style',
			array(
				'label' => __( 'Rows', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE
			)
		);
		$this->add_responsive_control(
			'row_padding',
			array(
				'label' => __( 'Row Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-business-hours__row' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_control(
			'striped',
			array(
				'label' => __( 'Striped Rows', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes'
			)
		);
		$this->add_control(
			'row_background',
			array(
				'label' => __( 'Row Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-business-hours__row' => 'background:{{VALUE}};' )
			)
		);
		$this->add_control(
			'stripe_background',
			array(
				'label' => __( 'Stripe Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-business-hours--striped .arnsmesu-business-hours__row:nth-child(even)' => 'background:{{VALUE}};' )
			)
		);
		$this->add_control(
			'today_background',
			array(
				'label' => __( 'Today / Highlight Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'default' => '#f7f1e3',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-business-hours__row.is-highlighted' => 'background:{{VALUE}};' )
			)
		);
		$this->add_control(
			'closed_color',
			array(
				'label' => __( 'Closed Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-business-hours__row.is-closed' => 'color:{{VALUE}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name' => 'day_typography',
				'label' => __( 'Day Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-business-hours__day'
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name' => 'time_typography',
				'label' => __( 'Hours Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-business-hours__time'
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'rows_border', 'selector' => '{{WRAPPER}} .arnsmesu-business-hours__row' )
		);
		$this->end_controls_section();
	}
	private function default_days() {
		$out = array();
		foreach ( array(
			'monday' => __( 'Monday', 'arn-smart-site-utilities-for-elementor' ),
			'tuesday' => __( 'Tuesday', 'arn-smart-site-utilities-for-elementor' ),
			'wednesday' => __( 'Wednesday', 'arn-smart-site-utilities-for-elementor' ),
			'thursday' => __( 'Thursday', 'arn-smart-site-utilities-for-elementor' ),
			'friday' => __( 'Friday', 'arn-smart-site-utilities-for-elementor' ),
			'saturday' => __( 'Saturday', 'arn-smart-site-utilities-for-elementor' ),
			'sunday' => __( 'Sunday', 'arn-smart-site-utilities-for-elementor' )
		) as $key => $day ) $out[] = array(
			'day_key' => $key,
			'day' => $day,
			'hours' => in_array( $key, array( 'saturday', 'sunday' ), true ) ? '' : '09:00 – 18:00',
			'closed' => in_array( $key, array( 'saturday', 'sunday' ), true ) ? 'yes' : ''
		);
		return $out;
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		$striped = 'yes' === ( $s['striped'] ?? '' ) ? ' arnsmesu-business-hours--striped' : '';
		echo '<div class="arnsmesu-business-hours arnsmesu-design-system' . esc_attr( $striped ) . '">';
		$this->render_intro( $s );
		if ( 'company' === ( $s['source'] ?? 'custom' ) ) {
			echo '<div class="arnsmesu-business-hours__company-text">'
				. nl2br( esc_html( ARNSMESU_Global_Company_Information::value( 'company_hours' ) ) )
				. '</div>';
		}
		// The day keys are English day names; DateTime::format() names the day in English whatever the site language (wp_date() translates it).
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- isolate() escapes the hours, which read left to right while they have no right-to-left letter ("09:00 – 18:00").
		else { $today = strtolower( ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'l' ) ); echo '<div class="arnsmesu-business-hours__rows">'; foreach ( $s['days'] ?? array() as $item ) { $closed = 'yes' === ( $item['closed'] ?? '' ); $open24 = 'yes' === ( $item['open_24'] ?? '' ); $highlight = 'yes' === ( $item['highlight'] ?? '' ) || ( 'yes' === ( $s['auto_today'] ?? '' ) && $today === ( $item['day_key'] ?? '' ) ); $classes = 'arnsmesu-business-hours__row' . ( $closed ? ' is-closed' : '' ) . ( $highlight ? ' is-highlighted' : '' ); $hours = $closed ? ( $s['closed_label'] ?? __( 'Closed', 'arn-smart-site-utilities-for-elementor' ) ) : ( $open24 ? ( $s['open_24_label'] ?? __( 'Open 24 Hours', 'arn-smart-site-utilities-for-elementor' ) ) : ( $item['hours'] ?? '' ) ); echo '<div class="' . esc_attr( $classes ) . '"><span class="arnsmesu-business-hours__day">' . esc_html( $item['day'] ?? '' ) . '</span><span class="arnsmesu-business-hours__time">' . ARNSMESU_Text_Support::isolate( (string) $hours, ARNSMESU_Text_Support::value_direction( $hours ) ) . '</span></div>'; } echo '</div>'; }
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes.
		if ( ! empty( $s['button_text'] ) ) { $this->add_link_attributes( 'hours_button', $s['button_link'] ?? array() ); echo '<a class="arnsmesu-business-hours__button arnsmesu-button arnsmesu-button--style-solid" ' . $this->get_render_attribute_string( 'hours_button' ) . '><span>' . esc_html( $s['button_text'] ) . '</span></a>'; }
		echo '</div>';
	}
}
