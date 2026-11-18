<?php
/**
 * ARN Smart CTA Elementor widget.
 *
 * Content-only CTA. Layout and accompanying media belong to Elementor
 * containers and the standalone ARN Responsive Image widget.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_CTA_Container extends ARNSMESU_Elementor_Widget_Base {

	/** The CTA rules, and the ARN Button styles its buttons use. */
	public function get_style_depends() {
		return array_merge( array( 'arnsmesu-conversion', 'arnsmesu-cta' ), ARNSMESU_Icon_Library::style_handles() );
	}

	public function get_name() {
		return 'arnsmesu-cta-container';
	}

	public function get_title() {
		return __( 'ARN CTA', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-call-to-action';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'cta', 'call to action', 'button', 'arn' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'content_section', array( 'label' => __( 'Content', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'badge',
			array(
				'label'   => __( 'Badge', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Hollis & Vane · Business law', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'title',
			array(
				'label'       => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'label_block' => true,
				'default'     => __( 'Facing a contract dispute?', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'title_tag',
			array(
				'label'   => __( 'Title HTML tag', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'h2',
				'options' => array(
					'h1'  => 'H1',
					'h2'  => 'H2',
					'h3'  => 'H3',
					'h4'  => 'H4',
					'h5'  => 'H5',
					'h6'  => 'H6',
					'div' => 'div',
					'p'   => 'p',
				),
			)
		);
		$this->add_control(
			'description',
			array(
				'label'   => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'rows'    => 4,
				'default' => __( 'Book a free 20-minute call with one of our partners. You will know where you stand, and what it would cost, before you commit to anything.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'button_text',
			array(
				'label'   => __( 'Primary button text', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Book a free call', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'button_link',
			array(
				'label'       => __( 'Primary button link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://',
			)
		);
		$this->add_control(
			'button_icon',
			array(
				'label' => __( 'Primary button icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			)
		);
		$this->add_control(
			'button_icon_position',
			array(
				'label'   => __( 'Primary icon position', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'before',
				'options' => array(
					'before' => __( 'Before', 'arn-smart-site-utilities-for-elementor' ),
					'after'  => __( 'After', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'button_visual_style',
			array(
				'label'   => __( 'Primary visual style', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'solid',
				'options' => $this->button_styles(),
			)
		);
		$this->add_control(
			'second_button',
			array(
				'label'        => __( 'Show second button', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
		$this->add_control(
			'second_button_text',
			array(
				'label'     => __( 'Second button text', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'condition' => array( 'second_button' => 'yes' ),
			)
		);
		$this->add_control(
			'second_button_link',
			array(
				'label'       => __( 'Second button link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://',
				'condition'   => array( 'second_button' => 'yes' ),
			)
		);
		$this->add_control(
			'second_button_icon',
			array(
				'label'     => __( 'Second button icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::ICONS,
				'condition' => array( 'second_button' => 'yes' ),
			)
		);
		$this->add_control(
			'second_button_icon_position',
			array(
				'label'     => __( 'Second icon position', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'before',
				'options'   => array(
					'before' => __( 'Before', 'arn-smart-site-utilities-for-elementor' ),
					'after'  => __( 'After', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array( 'second_button' => 'yes' ),
			)
		);
		$this->add_control(
			'second_button_visual_style',
			array(
				'label'     => __( 'Second visual style', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'outline',
				'options'   => $this->button_styles(),
				'condition' => array( 'second_button' => 'yes' ),
			)
		);
		$this->add_sample_marker();
		$this->end_controls_section();

		$this->start_controls_section(
			'container_style',
			array(
				'label' => __( 'Container', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .arnsmesu-cta-container',
			)
		);
		$this->add_responsive_control(
			'padding',
			array(
				'label'       => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units'  => array( 'px', '%', 'rem' ),
				// No default: the stylesheet gives 48 px, and 32 / 24 px on phones (frontend-cta.css). A phone
				// default here would also replace a desktop value that phones inherit. Elementor never saved the old
				// 48 px default, so widgets that kept it now take the stylesheet value.
				'placeholder' => array(
					'top'    => '48',
					'right'  => '48',
					'bottom' => '48',
					'left'   => '48',
				),
				'device_args' => array(
					'mobile' => array(
						'placeholder' => array(
							'top'    => '32',
							'right'  => '24',
							'bottom' => '32',
							'left'   => '24',
						),
					),
				),
				'description' => __( 'Empty: 48 px, on phones 32 px above and below and 24 px at the sides. A value set for a larger screen also applies to phones.', 'arn-smart-site-utilities-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .arnsmesu-cta-container' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'radius',
			array(
				'label'      => __( 'Border radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-cta-container' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'border',
				'selector' => '{{WRAPPER}} .arnsmesu-cta-container',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-cta-container',
			)
		);
		$this->add_control(
			'container_hover_heading',
			array(
				'label'     => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'container_hover_border_color',
			array(
				'label'     => __( 'Border color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container:hover' => 'border-color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'container_hover_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-cta-container:hover',
			)
		);
		$this->add_responsive_control(
			'container_transition',
			array(
				'label'     => __( 'Transition duration', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min'  => 0,
						'max'  => 2,
						'step' => .05,
					),
				),
				'default'   => array( 'size' => .25 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container' => 'transition-duration: {{SIZE}}s;' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'content_style',
			array(
				'label' => __( 'Content Style', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'text_align',
			array(
				'label'     => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => __( 'Left', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => __( 'Right', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container' => 'text-align: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'button_align',
			array(
				'label'     => __( 'Button alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-h-align-', 'start' ),
					),
					'center'     => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'flex-end'   => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-h-align-', 'end' ),
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__buttons' => 'justify-content: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'content_max_width',
			array(
				'label'      => __( 'Content max width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'rem' ),
				'range'      => array(
					'px'  => array(
						'min' => 200,
						'max' => 1600,
					),
					'%'   => array(
						'min' => 10,
						'max' => 100,
					),
					'rem' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-cta-container__content' => 'max-width: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'content_align',
			array(
				'label'                => __( 'Content position', 'arn-smart-site-utilities-for-elementor' ),
				'type'                 => \Elementor\Controls_Manager::CHOOSE,
				'options'              => array(
					'start'  => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-h-align-', 'start' ),
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'end'    => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-h-align-', 'end' ),
					),
				),
				'selectors_dictionary' => array(
					'start'  => 'margin-inline-start: 0; margin-inline-end: auto;',
					'center' => 'margin-inline-start: auto; margin-inline-end: auto;',
					'end'    => 'margin-inline-start: auto; margin-inline-end: 0;',
				),
				'selectors'            => array( '{{WRAPPER}} .arnsmesu-cta-container__content' => '{{VALUE}}' ),
			)
		);
		$spacings = array(
			'badge_spacing'       => array( __( 'Badge bottom spacing', 'arn-smart-site-utilities-for-elementor' ), 100, 'badge' ),
			'title_spacing'       => array( __( 'Title bottom spacing', 'arn-smart-site-utilities-for-elementor' ), 120, 'title' ),
			'description_spacing' => array( __( 'Description bottom spacing', 'arn-smart-site-utilities-for-elementor' ), 120, 'description' ),
		);
		foreach ( $spacings as $id => $spacing ) {
			$this->add_responsive_control(
				$id,
				array(
					'label'     => $spacing[0],
					'type'      => \Elementor\Controls_Manager::SLIDER,
					'range'     => array(
						'px' => array(
							'min' => 0,
							'max' => $spacing[1],
						),
					),
					'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__' . $spacing[2] => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
				)
			);
		}
		$colors = array(
			'badge'       => __( 'Badge color', 'arn-smart-site-utilities-for-elementor' ),
			'title'       => __( 'Title color', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Description color', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( $colors as $key => $label ) {
			$selectors = array( '{{WRAPPER}} .arnsmesu-cta-container__' . $key => 'color: {{VALUE}};' );
			if ( 'title' === $key ) {
				// The outline second button follows the title color unless Secondary text is set.
				$selectors['{{WRAPPER}} .arnsmesu-cta-container'] = '--arnsmesu-cta-title-color: {{VALUE}};';
			}
			$this->add_control(
				$key . '_color',
				array(
					'label'     => $label,
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => $selectors,
				)
			);
		}
		foreach ( array( 'title', 'description', 'badge' ) as $part ) {
			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				array(
					'name'     => $part . '_typography',
					'selector' => '{{WRAPPER}} .arnsmesu-cta-container__' . $part,
				)
			);
		}
		$this->end_controls_section();

		$this->register_button_style_controls();
	}

	/** Style tab: the buttons. */
	private function register_button_style_controls() {
		$this->start_controls_section(
			'buttons_style',
			array(
				'label' => __( 'Buttons', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'buttons_direction',
			array(
				'label'          => __( 'Direction', 'arn-smart-site-utilities-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::CHOOSE,
				'default'        => 'row',
				'tablet_default' => 'row',
				'mobile_default' => 'row',
				'options'        => array(
					'row'    => array(
						'title' => __( 'Horizontal', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-arrow-right',
					),
					'column' => array(
						'title' => __( 'Vertical', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-arrow-down',
					),
				),
				'selectors'      => array( '{{WRAPPER}} .arnsmesu-cta-container__buttons' => 'flex-direction: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'buttons_gap',
			array(
				'label'     => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'default'   => array( 'size' => 12 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__buttons' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'buttons_full_width',
			array(
				'label'        => __( 'Full width buttons', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'selectors'    => array( '{{WRAPPER}} .arnsmesu-cta-container__button' => 'width: 100%;' ),
			)
		);
		$this->add_responsive_control(
			'button_icon_gap',
			array(
				'label'     => __( 'Icon gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'default'   => array( 'size' => 8 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'button_icon_size',
			array(
				'label'     => __( 'Icon size', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 8,
						'max' => 80,
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-cta-container__button-icon i'   => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .arnsmesu-cta-container__button-icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'button_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-cta-container__button',
			)
		);
		$this->add_responsive_control(
			'button_padding',
			array(
				'label'      => __( 'Button padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array(
					'top'      => 13,
					'right'    => 24,
					'bottom'   => 13,
					'left'     => 24,
					'unit'     => 'px',
					'isLinked' => false,
				),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-cta-container__button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'button_radius',
			array(
				'label'      => __( 'Border radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-cta-container__button' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'button_border',
				'selector' => '{{WRAPPER}} .arnsmesu-cta-container__button',
			)
		);
		$this->start_controls_tabs( 'button_color_tabs' );
		$this->start_controls_tab( 'button_normal_tab', array( 'label' => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'button_text_color',
			array(
				'label'     => __( 'Primary text', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button--primary' => 'color: {{VALUE}};' ),
			)
		);
		// No default: empty, the design system primary color comes from the stylesheet.
		$this->add_control(
			'button_background',
			array(
				'label'     => __( 'Primary background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button--primary' => '--arnsmesu-button-bg:{{VALUE}};--arnsmesu-button-accent:{{VALUE}};background-color:{{VALUE}};' ),
			)
		);
		// No default: empty, the transparent second button takes the title color or the surrounding text color.
		$this->add_control(
			'second_button_text_color',
			array(
				'label'     => __( 'Secondary text', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button--secondary' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'second_button_background',
			array(
				'label'     => __( 'Secondary background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button--secondary' => '--arnsmesu-button-bg:{{VALUE}};--arnsmesu-button-accent:{{VALUE}};background-color:{{VALUE}} !important;' ),
			)
		);
		$this->end_controls_tab();
		$this->start_controls_tab( 'button_hover_tab', array( 'label' => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'button_hover_text_color',
			array(
				'label'     => __( 'Primary text', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button--primary:hover, {{WRAPPER}} .arnsmesu-cta-container__button--primary:focus-visible' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_hover_background',
			array(
				'label'     => __( 'Primary background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button--primary:hover, {{WRAPPER}} .arnsmesu-cta-container__button--primary:focus-visible' => 'background-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'second_button_hover_text_color',
			array(
				'label'     => __( 'Secondary text', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button--secondary:hover, {{WRAPPER}} .arnsmesu-cta-container__button--secondary:focus-visible' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'second_button_hover_background',
			array(
				'label'     => __( 'Secondary background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button--secondary:hover, {{WRAPPER}} .arnsmesu-cta-container__button--secondary:focus-visible' => 'background-color: {{VALUE}} !important;' ),
			)
		);
		$this->add_control(
			'button_hover_border_color',
			array(
				'label'     => __( 'Border color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-cta-container__button:hover, {{WRAPPER}} .arnsmesu-cta-container__button:focus-visible' => 'border-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->end_controls_section();
	}

	private function link_attributes( $link ) {
		$url = esc_url( (string) ( $link['url'] ?? '' ) );
		if ( '' === $url ) {
			return '';
		}
		$attributes = ' href="' . $url . '"';
		$rel        = array();
		if ( ! empty( $link['is_external'] ) ) {
			$attributes .= ' target="_blank"';
			$rel[]       = 'noopener';
		}
		if ( ! empty( $link['nofollow'] ) ) {
			$rel[] = 'nofollow';
		}
		if ( $rel ) {
			$attributes .= ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"';
		}
		return $attributes . $this->link_custom_attributes( $link );
	}

	/**
	 * One button: a link, or a button element when it has no link, so the
	 * keyboard still reaches it (a modal can open from it through its selector).
	 *
	 * @param string $classes  Classes of the button.
	 * @param string $text     Button text.
	 * @param mixed  $link     URL control value.
	 * @param mixed  $icon     Icons control value.
	 * @param string $position Icon position, before or after.
	 * @return void
	 */
	private function render_button( $classes, $text, $link, $icon, $position ) {
		$attributes = $this->link_attributes( is_array( $link ) ? $link : array() );
		$tag        = '' !== $attributes ? 'a' : 'button';
		if ( 'button' === $tag ) {
			$attributes = ' type="button"';
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed tag name; link_attributes() escapes the URL and the allowlisted link attributes.
		echo '<' . $tag . ' class="' . esc_attr( $classes ) . '"' . $attributes . '>';
		$this->render_button_content( $text, is_array( $icon ) ? $icon : array(), $position );
		echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed tag name.
	}

	private function render_button_content( $text, $icon, $position ) {
		$has_icon = ! empty( $icon['value'] );
		if ( $has_icon && 'before' === $position ) {
			echo '<span class="arnsmesu-cta-container__button-icon" aria-hidden="true">';
			\Elementor\Icons_Manager::render_icon( $icon );
			echo '</span>';
		}
		echo '<span class="arnsmesu-cta-container__button-text">' . esc_html( $text ) . '</span>';
		if ( $has_icon && 'after' === $position ) {
			echo '<span class="arnsmesu-cta-container__button-icon" aria-hidden="true">';
			\Elementor\Icons_Manager::render_icon( $icon );
			echo '</span>';
		}
	}

	private function button_styles() {
		return array(
			'solid'            => __( 'Solid', 'arn-smart-site-utilities-for-elementor' ),
			'outline'          => __( 'Outline', 'arn-smart-site-utilities-for-elementor' ),
			'gradient'         => __( 'Gradient', 'arn-smart-site-utilities-for-elementor' ),
			'gradient-outline' => __( 'Gradient Outline', 'arn-smart-site-utilities-for-elementor' ),
			'soft-glow'        => __( 'Soft Glow', 'arn-smart-site-utilities-for-elementor' ),
			'glow-border'      => __( 'Glow Border', 'arn-smart-site-utilities-for-elementor' ),
			'glow-line'        => __( 'Animated Glow Line', 'arn-smart-site-utilities-for-elementor' ),
			'underline-slide'  => __( 'Underline Slide', 'arn-smart-site-utilities-for-elementor' ),
			'background-slide' => __( 'Background Slide', 'arn-smart-site-utilities-for-elementor' ),
			'glass'            => __( 'Glass', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	private function button_style_class( $value ) {
		return array_key_exists( $value, $this->button_styles() ) ? ' arnsmesu-button arnsmesu-button--style-' . $value : ' arnsmesu-button arnsmesu-button--style-solid';
	}

	protected function render() {
		$s         = $this->get_settings_for_display();
		$title_tag = in_array( $s['title_tag'] ?? 'h2', array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p' ), true ) ? ( $s['title_tag'] ?? 'h2' ) : 'h2';
		$second    = 'yes' === ( $s['second_button'] ?? '' ) && ! empty( $s['second_button_text'] );
		?>
		<div class="arnsmesu-cta-container">
			<div class="arnsmesu-cta-container__content">
			<?php if ( ! empty( $s['badge'] ) ) : ?>
				<div class="arnsmesu-cta-container__badge"><?php echo esc_html( $s['badge'] ); ?></div>
			<?php endif; ?>
			<?php if ( ! empty( $s['title'] ) ) : ?>
				<<?php echo esc_attr( $title_tag ); ?> class="arnsmesu-cta-container__title"><?php echo esc_html( $s['title'] ); ?></<?php echo esc_attr( $title_tag ); ?>>
			<?php endif; ?>
			<?php if ( ! empty( $s['description'] ) ) : ?>
				<div class="arnsmesu-cta-container__description"><?php echo wp_kses_post( nl2br( esc_html( $s['description'] ) ) ); ?></div>
			<?php endif; ?>
			<?php if ( ! empty( $s['button_text'] ) || $second ) : ?>
				<div class="arnsmesu-cta-container__buttons">
					<?php
					if ( ! empty( $s['button_text'] ) ) {
						$this->render_button(
							'arnsmesu-cta-container__button arnsmesu-cta-container__button--primary' . $this->button_style_class( $s['button_visual_style'] ?? 'solid' ),
							$s['button_text'],
							$s['button_link'] ?? array(),
							$s['button_icon'] ?? array(),
							$s['button_icon_position'] ?? 'before'
						);
					}
					if ( $second ) {
						$this->render_button(
							'arnsmesu-cta-container__button arnsmesu-cta-container__button--secondary' . $this->button_style_class( $s['second_button_visual_style'] ?? 'outline' ),
							$s['second_button_text'],
							$s['second_button_link'] ?? array(),
							$s['second_button_icon'] ?? array(),
							$s['second_button_icon_position'] ?? 'before'
						);
					}
					?>
				</div>
			<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
