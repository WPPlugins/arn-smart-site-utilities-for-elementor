<?php
/** Three-layer heading, highlight, decoration and optional CTA. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class ARNSMESU_Elementor_Advanced_Heading extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-advanced-heading'; }
	public function get_title() { return __( 'ARN Advanced Heading', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-heading'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_keywords() {
		return array( 'heading', 'title', 'highlight', 'marker', 'gradient', 'button', 'arn' );
	}
	public function get_style_depends() {
		return array_merge(
			array( 'arnsmesu-heading', 'arnsmesu-conversion' ),
			ARNSMESU_Icon_Library::style_handles()
		);
	}
	public function get_script_depends() { return array( 'arnsmesu-effects-runtime' ); }

	protected function register_controls() {
		$this->start_controls_section(
			'content',
			array( 'label' => __( 'Heading Layers', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->layer_controls(
			'eyebrow',
			__( 'Upper Heading', 'arn-smart-site-utilities-for-elementor' ),
			'div',
			__( 'Built for clarity', 'arn-smart-site-utilities-for-elementor' )
		);
		$this->add_control(
			'show_title',
			array(
				'label' => __( 'Show Main Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default' => 'yes',
				'separator' => 'before'
			)
		);
		$this->add_control(
			'before',
			array(
				'label' => __( 'Before Highlight', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXTAREA,
				'rows' => 2,
				'default' => __( 'A smarter way to', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
				'description' => __( 'Press Enter for a manual line break.', 'arn-smart-site-utilities-for-elementor' ),
				'condition' => array( 'show_title' => 'yes' )
			)
		);
		$this->add_control(
			'before_direction',
			array(
				'label' => __( 'Before Highlight Direction', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => ARNSMESU_Text_Support::direction_options(),
				'condition' => array( 'show_title' => 'yes' )
			)
		);
		$this->add_control(
			'highlight',
			array(
				'label' => __( 'Highlighted Text', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'move forward', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
				'condition' => array( 'show_title' => 'yes' )
			)
		);
		$this->add_control(
			'highlight_direction',
			array(
				'label' => __( 'Highlighted Text Direction', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => ARNSMESU_Text_Support::direction_options(),
				'condition' => array( 'show_title' => 'yes' )
			)
		);
		$this->add_responsive_control(
			'highlight_position',
			array(
				'label' => __( 'Highlighted Text Position', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'inline',
				'tablet_default' => 'inline',
				'mobile_default' => 'inline',
				'options' => array(
					'inline' => __( 'Same Line', 'arn-smart-site-utilities-for-elementor' ),
					'block' => __( 'New Line', 'arn-smart-site-utilities-for-elementor' )
				),
				'selectors_dictionary' => array( 'inline' => 'none', 'block' => 'inline' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__highlight-break' => 'display:{{VALUE}};' ),
				'condition' => array( 'show_title' => 'yes' )
			)
		);
		$this->add_control(
			'after',
			array(
				'label' => __( 'After Highlight', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXT,
				'label_block' => true,
				'condition' => array( 'show_title' => 'yes' )
			)
		);
		$this->add_control(
			'after_direction',
			array(
				'label' => __( 'After Highlight Direction', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => ARNSMESU_Text_Support::direction_options(),
				'condition' => array( 'show_title' => 'yes' )
			)
		);
		$this->add_responsive_control(
			'after_position',
			array(
				'label' => __( 'After Text Position', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'inline',
				'tablet_default' => 'inline',
				'mobile_default' => 'inline',
				'options' => array(
					'inline' => __( 'Same Line', 'arn-smart-site-utilities-for-elementor' ),
					'block' => __( 'New Line', 'arn-smart-site-utilities-for-elementor' )
				),
				'selectors_dictionary' => array( 'inline' => 'none', 'block' => 'inline' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__after-break' => 'display:{{VALUE}};' ),
				'condition' => array( 'show_title' => 'yes' )
			)
		);
		$this->add_control(
			'tag',
			array(
				'label' => __( 'Main Heading HTML Tag', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'h2',
				'options' => $this->tag_options(),
				'condition' => array( 'show_title' => 'yes' )
			)
		);
		$this->layer_controls(
			'description',
			__( 'Lower Heading', 'arn-smart-site-utilities-for-elementor' ),
			'div',
			''
		);
		$this->add_responsive_control( 'align', array(
			'label' => __( 'All Headings Alignment', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::CHOOSE,
			'options' => $this->alignment_options(),
			'default' => 'start',
			'selectors_dictionary' => array(
				'start' => 'text-align:start;margin-inline-start:0;margin-inline-end:auto;',
				'center' => 'text-align:center;margin-inline-start:auto;margin-inline-end:auto;',
				'end' => 'text-align:end;margin-inline-start:auto;margin-inline-end:0;',
			),
			'selectors' => array(
				'{{WRAPPER}} .arnsmesu-advanced-heading__eyebrow,{{WRAPPER}} .arnsmesu-advanced-heading__title,{{WRAPPER}} .arnsmesu-advanced-heading__description' => '{{VALUE}}',
			),
		) );
		$this->end_controls_section();

		$this->start_controls_section(
			'highlight_section',
			array( 'label' => __( 'Highlight & Decoration', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_control( 'effect', array( 'label' => __( 'Highlight Style', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'underline', 'options' => array(
			'none' => __( 'None', 'arn-smart-site-utilities-for-elementor' ), 'underline' => __(
				'Clean Underline',
				'arn-smart-site-utilities-for-elementor'
			), 'hand-underline' => __(
				'Hand-drawn Underline',
				'arn-smart-site-utilities-for-elementor'
			), 'double-underline' => __( 'Double Underline', 'arn-smart-site-utilities-for-elementor' ), 'solid' => __(
				'Solid Background',
				'arn-smart-site-utilities-for-elementor'
			), 'partial' => __( 'Partial Background', 'arn-smart-site-utilities-for-elementor' ), 'marker' => __(
				'Marker',
				'arn-smart-site-utilities-for-elementor'
			), 'rough-marker' => __( 'Rough Marker', 'arn-smart-site-utilities-for-elementor' ), 'brush' => __(
				'Brush Stroke',
				'arn-smart-site-utilities-for-elementor'
			), 'circle' => __( 'Sketch Circle', 'arn-smart-site-utilities-for-elementor' ), 'gradient' => __(
				'Gradient Text',
				'arn-smart-site-utilities-for-elementor'
			), 'gradient-bg' => __( 'Gradient Background', 'arn-smart-site-utilities-for-elementor' ), 'outline' => __(
				'Outline Text',
				'arn-smart-site-utilities-for-elementor'
			), 'glow' => __( 'Glow Text', 'arn-smart-site-utilities-for-elementor' ),
		), 'condition' => array( 'show_title' => 'yes' ) ) );
		$this->add_control(
			'decoration',
			array(
				'label' => __( 'Heading Decoration', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'none',
				'options' => array(
					'none' => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
					'line-before' => __( 'Line Before', 'arn-smart-site-utilities-for-elementor' ),
					'line-after' => __( 'Line After', 'arn-smart-site-utilities-for-elementor' ),
					'lines-both' => __( 'Lines Both Sides', 'arn-smart-site-utilities-for-elementor' ),
					'line-above' => __( 'Line Above', 'arn-smart-site-utilities-for-elementor' ),
					'line-below' => __( 'Line Below', 'arn-smart-site-utilities-for-elementor' ),
					'short-center' => __( 'Short Center Line', 'arn-smart-site-utilities-for-elementor' ),
					'double-line' => __( 'Double Line', 'arn-smart-site-utilities-for-elementor' ),
					'accent-dot' => __( 'Accent Dot', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_control(
			'decoration_target',
			array(
				'label' => __( 'Decoration Target', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'title',
				'options' => array(
					'eyebrow' => __( 'Upper Heading', 'arn-smart-site-utilities-for-elementor' ),
					'title' => __( 'Main Heading', 'arn-smart-site-utilities-for-elementor' ),
					'description' => __( 'Lower Heading', 'arn-smart-site-utilities-for-elementor' )
				),
				'condition' => array( 'decoration!' => 'none' )
			)
		);
		$this->add_control(
			'highlight_animation',
			array(
				'label' => __( 'Highlight Animation', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'none',
				'options' => array(
					'none' => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
					'load' => __( 'Draw on Load', 'arn-smart-site-utilities-for-elementor' ),
					'scroll' => __( 'Draw on Scroll', 'arn-smart-site-utilities-for-elementor' )
				),
				'condition' => array( 'effect!' => 'none' )
			)
		);
		$this->add_control( 'layout', array( 'label' => __( 'Layout Preset', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'classic', 'options' => array(
			'classic' => __( 'Classic', 'arn-smart-site-utilities-for-elementor' ),
			'editorial' => __( 'Editorial Line', 'arn-smart-site-utilities-for-elementor' ),
			'badge' => __( 'Centered Badge', 'arn-smart-site-utilities-for-elementor' ),
			'split' => __( 'Split Accent', 'arn-smart-site-utilities-for-elementor' ),
			'press-banner' => __( 'Press Banner', 'arn-smart-site-utilities-for-elementor' ),
			'issue-line' => __( 'Issue Line', 'arn-smart-site-utilities-for-elementor' ),
			'news-strip' => __( 'News Strip', 'arn-smart-site-utilities-for-elementor' ),
			'breaking-frame' => __( 'Breaking Frame', 'arn-smart-site-utilities-for-elementor' ),
			'newsletter' => __( 'Newsletter', 'arn-smart-site-utilities-for-elementor' ),
		) ) );
		$this->end_controls_section();

		$this->start_controls_section(
			'button_content',
			array( 'label' => __( 'Button', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_control(
			'show_button',
			array(
				'label' => __( 'Show Button', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes'
			)
		);
		// Elementor saves a text default with every widget; the example stays a placeholder so no unused English text is saved.
		$this->add_control(
			'button_text',
			array(
				'label' => __( 'Button Text', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::TEXT,
				'placeholder' => __( 'Learn More', 'arn-smart-site-utilities-for-elementor' ),
				'condition' => array( 'show_button' => 'yes' )
			)
		);
		$this->add_control(
			'button_link',
			array(
				'label' => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::URL,
				'dynamic' => array( 'active' => true ),
				'condition' => array( 'show_button' => 'yes' )
			)
		);
		$this->add_control(
			'button_icon',
			array(
				'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::ICONS,
				'condition' => array( 'show_button' => 'yes' )
			)
		);
		$this->add_control(
			'button_icon_position',
			array(
				'label' => __( 'Icon Position', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'after',
				'options' => array(
					'before' => __( 'Before', 'arn-smart-site-utilities-for-elementor' ),
					'after' => __( 'After', 'arn-smart-site-utilities-for-elementor' )
				),
				'condition' => array( 'show_button' => 'yes' )
			)
		);
		$this->add_control(
			'button_style',
			array(
				'label' => __( 'Visual Style', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'solid',
				'options' => $this->button_styles(),
				'condition' => array( 'show_button' => 'yes' )
			)
		);
		$this->add_responsive_control(
			'button_align',
			array(
				'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::CHOOSE,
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
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button-wrap' => 'justify-content:{{VALUE}};' ),
				'condition' => array( 'show_button' => 'yes' )
			)
		);
		$this->add_responsive_control(
			'button_full_width',
			array(
				'label' => __( 'Full Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button' => 'width:100%;' ),
				'condition' => array( 'show_button' => 'yes' )
			)
		);
		$this->end_controls_section();

		$this->register_layer_styles();
		$this->register_effect_styles();
		$this->register_layout_styles();
		$this->register_button_styles();
	}

	private function layer_controls( $key, $label, $tag, $default ) {
		$show_key = 'description' === $key ? 'show_description' : 'show_' . $key;
		/* translators: %s: heading layer label. */
		$this->add_control( $show_key, array( 'label' => sprintf( __( 'Show %s', 'arn-smart-site-utilities-for-elementor' ), $label ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'separator' => 'before' ) );
		$this->add_control(
			$key,
			array(
				'label' => $label,
				'type' => \Elementor\Controls_Manager::TEXTAREA,
				'rows' => 'description' === $key ? 3 : 2,
				'default' => $default,
				'label_block' => true,
				'description' => __( 'Press Enter for a manual line break.', 'arn-smart-site-utilities-for-elementor' ),
				'condition' => array( $show_key => 'yes' )
			)
		);
		/* translators: %s: heading layer label. */
		$this->add_control( $key . '_direction', array( 'label' => sprintf( __( '%s Direction', 'arn-smart-site-utilities-for-elementor' ), $label ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'auto', 'options' => ARNSMESU_Text_Support::direction_options(), 'condition' => array( $show_key => 'yes' ) ) );
		/* translators: %s: heading layer label. */
		$this->add_control( $key . '_tag', array( 'label' => sprintf( __( '%s HTML Tag', 'arn-smart-site-utilities-for-elementor' ), $label ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => $tag, 'options' => $this->tag_options(), 'condition' => array( $show_key => 'yes' ) ) );
	}

	private function register_layer_styles() {
		$this->start_controls_section(
			'style',
			array(
				'label' => __( 'Heading Layers', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE
			)
		);
		foreach ( array(
			'eyebrow' => __( 'Upper Heading', 'arn-smart-site-utilities-for-elementor' ),
			'title' => __( 'Main Heading', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Lower Heading', 'arn-smart-site-utilities-for-elementor' )
		) as $key => $label ) {
			$this->add_control(
				$key . '_style_heading',
				array(
					'label' => $label,
					'type' => \Elementor\Controls_Manager::HEADING,
					'separator' => 'eyebrow' === $key ? 'none' : 'before'
				)
			);
			$this->add_control(
				$key . '_color',
				array(
					'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
					'type' => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__' . $key => 'color:{{VALUE}};' )
				)
			);
			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				array( 'name' => $key . '_typography', 'selector' => '{{WRAPPER}} .arnsmesu-advanced-heading__' . $key )
			);
			$alignment_options = 'description' === $key ? $this->alignment_options( true ) : $this->alignment_options();
			$this->add_responsive_control( $key . '_align', array(
				'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::CHOOSE,
				'options' => $alignment_options,
				'selectors_dictionary' => array(
					'start' => 'text-align:start;margin-inline-start:0;margin-inline-end:auto;',
					'center' => 'text-align:center;margin-inline-start:auto;margin-inline-end:auto;',
					'end' => 'text-align:end;margin-inline-start:auto;margin-inline-end:0;',
					'justify' => 'text-align:justify;margin-inline-start:0;margin-inline-end:auto;',
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__' . $key => '{{VALUE}}' ),
			) );
			$this->add_responsive_control(
				$key . '_bottom_gap',
				array(
					'label' => __( 'Bottom Gap', 'arn-smart-site-utilities-for-elementor' ),
					'type' => \Elementor\Controls_Manager::SLIDER,
					'size_units' => array( 'px', 'em', 'rem' ),
					'range' => $this->gap_range(),
					'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__' . $key => 'margin-block-end:{{SIZE}}{{UNIT}};' )
				)
			);
		}
		$this->end_controls_section();
	}

	private function register_effect_styles() {
		$this->start_controls_section( 'effect_style', array(
			'label' => __( 'Highlight & Decoration', 'arn-smart-site-utilities-for-elementor' ),
			'tab' => \Elementor\Controls_Manager::TAB_STYLE,
			'conditions' => array(
				'relation' => 'or',
				'terms' => array(
					array( 'name' => 'effect', 'operator' => '!==', 'value' => 'none' ),
					array( 'name' => 'decoration', 'operator' => '!==', 'value' => 'none' ),
				),
			),
		) );
		$this->add_control(
			'highlight_text_color',
			array(
				'label' => __( 'Highlighted Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__highlight' => '--arnsmesu-heading-highlight-text:{{VALUE}};' ),
				'condition' => array( 'effect!' => 'none' )
			)
		);
		// The highlight and decoration colors have no default: empty, the design system accent color comes from the stylesheet.
		$this->add_control(
			'accent',
			array(
				'label' => __( 'Highlight Effect Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-accent:{{VALUE}};' ),
				'condition' => array( 'effect!' => 'none' )
			)
		);
		// No default: empty, a darker shade of the design system accent color comes from the stylesheet.
		$this->add_control(
			'gradient_end',
			array(
				'label' => __( 'Secondary Effect Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-accent-2:{{VALUE}};' ),
				'condition' => array( 'effect' => array( 'gradient', 'gradient-bg', 'glow' ) )
			)
		);
		$this->add_responsive_control(
			'effect_thickness',
			array(
				'label' => __( 'Stroke / Effect Thickness', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 1, 'max' => 40 ) ),
				'default' => array( 'size' => 5 ),
				'description' => __(
					'Applies to underline, marker, brush, circle and outline highlight styles.',
					'arn-smart-site-utilities-for-elementor'
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-thickness:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'effect!' => 'none' )
			)
		);
		$this->add_responsive_control(
			'effect_vertical_position',
			array(
				'label' => __( 'Vertical Position', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range' => array(
					'px' => array( 'min' => -80, 'max' => 80 ),
					'em' => array( 'min' => -2, 'max' => 2, 'step' => .05 )
				),
				'default' => array( 'size' => 0, 'unit' => 'px' ),
				'description' => __(
					'Negative values move the highlight up; positive values move it down.',
					'arn-smart-site-utilities-for-elementor'
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-offset-y:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'effect' => array(
					'underline',
					'hand-underline',
					'double-underline',
					'marker',
					'rough-marker',
					'brush',
					'circle'
				) )
			)
		);
		$this->add_control(
			'effect_opacity',
			array(
				'label' => __( 'Decoration Opacity', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 1, 'step' => .05 ) ),
				'default' => array( 'size' => 1 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-opacity:{{SIZE}};' ),
				'condition' => array( 'effect' => array(
					'underline',
					'hand-underline',
					'double-underline',
					'marker',
					'rough-marker',
					'brush',
					'circle'
				) )
			)
		);
		$this->add_control(
			'animation_duration',
			array(
				'label' => __( 'Animation Duration (ms)', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::NUMBER,
				'default' => 700,
				'min' => 100,
				'max' => 5000,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-duration:{{VALUE}}ms;' ),
				'condition' => array( 'effect!' => 'none', 'highlight_animation!' => 'none' )
			)
		);
		$this->add_control(
			'decoration_style_heading',
			array(
				'label' => __( 'Heading Decoration', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'decoration!' => 'none' )
			)
		);
		$this->add_control(
			'decoration_color',
			array(
				'label' => __( 'Decoration Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-decoration-color:{{VALUE}};' ),
				'condition' => array( 'decoration!' => 'none' )
			)
		);
		$this->add_responsive_control(
			'decoration_thickness',
			array(
				'label' => __( 'Decoration Thickness', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 1, 'max' => 30 ) ),
				'default' => array( 'unit' => 'px', 'size' => 4 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-decoration-thickness:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'decoration!' => 'none' )
			)
		);
		$this->add_responsive_control(
			'decoration_length',
			array(
				'label' => __( 'Decoration Length', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em' ),
				'range' => array(
					'px' => array( 'min' => 10, 'max' => 900 ),
					'%' => array( 'min' => 5, 'max' => 100 ),
					'em' => array( 'min' => .5, 'max' => 30, 'step' => .1 )
				),
				'default' => array( 'unit' => 'em', 'size' => 2.2 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-decoration-length:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'decoration!' => 'none' )
			)
		);
		$this->add_responsive_control(
			'decoration_gap',
			array(
				'label' => __( 'Decoration Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range' => array(
					'px' => array( 'min' => 0, 'max' => 100 ),
					'em' => array( 'min' => 0, 'max' => 5, 'step' => .1 )
				),
				'default' => array( 'unit' => 'em', 'size' => .55 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-decoration-gap:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'decoration!' => 'none' )
			)
		);
		$this->end_controls_section();
	}

	private function register_layout_styles() {
		$this->start_controls_section(
			'layout_style_section',
			array(
				'label' => __( 'Preset Spacing', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout!' => 'classic' )
			)
		);
		$this->add_responsive_control( 'preset_block_padding', array(
			'label' => __( 'Preset Block Padding', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::DIMENSIONS,
			'size_units' => array( 'px', 'em', 'rem' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-layout-pad-top:{{TOP}}{{UNIT}};--arnsmesu-heading-layout-pad-right:{{RIGHT}}{{UNIT}};--arnsmesu-heading-layout-pad-bottom:{{BOTTOM}}{{UNIT}};--arnsmesu-heading-layout-pad-left:{{LEFT}}{{UNIT}};' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section(
			'editorial_preset_section',
			array(
				'label' => __( 'Editorial Line', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'editorial' )
			)
		);
		$this->add_control(
			'editorial_line_color',
			array(
				'label' => __( 'Line Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-editorial-line-color:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'preset_line_thickness',
			array(
				'label' => __( 'Line Thickness', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 1, 'max' => 30 ) ),
				'default' => array( 'unit' => 'px', 'size' => 4 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-layout-line:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'preset_content_gap',
			array(
				'label' => __( 'Line to Content Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range' => $this->gap_range(),
				'default' => array( 'unit' => 'px', 'size' => 22 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-heading-layout-gap:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'badge_preset_section',
			array(
				'label' => __( 'Centered Badge', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'badge' )
			)
		);
		$this->add_responsive_control(
			'badge_position',
			array(
				'label' => __( 'Badge Position', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::CHOOSE,
				'default' => 'center',
				'options' => $this->flex_alignment_options(),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-preset-row--eyebrow' => 'justify-content:{{VALUE}};' )
			)
		);
		$this->add_control(
			'badge_background',
			array(
				'label' => __( 'Badge Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'default' => '#f3f4f6',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__eyebrow' => 'background:{{VALUE}};' )
			)
		);
		$this->add_control(
			'badge_border_color',
			array(
				'label' => __( 'Badge Border Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__eyebrow' => 'border-color:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'badge_border_width',
			array(
				'label' => __( 'Badge Border Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 20 ) ),
				'default' => array( 'unit' => 'px', 'size' => 1 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__eyebrow' => 'border-width:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'badge_radius',
			array(
				'label' => __( 'Badge Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 200 ) ),
				'default' => array( 'unit' => 'px', 'size' => 999 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__eyebrow' => 'border-radius:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'badge_padding',
			array(
				'label' => __( 'Badge Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default' => array(
					'top' => 7,
					'right' => 14,
					'bottom' => 7,
					'left' => 14,
					'unit' => 'px',
					'isLinked' => false
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__eyebrow' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_control(
			'badge_description_width_mode',
			array(
				'label' => __( 'Lower Heading Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'full',
				'options' => array(
					'full' => __( 'Full Width', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Width', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_responsive_control(
			'badge_description_width',
			array(
				'label' => __( 'Custom Lower Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => 'px', 'size' => 720 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-badge-description-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'badge_description_width_mode' => 'custom' )
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'split_preset_section',
			array(
				'label' => __( 'Split Accent', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'split' )
			)
		);
		$this->add_responsive_control(
			'split_left_ratio',
			array(
				'label' => __( 'Heading Column Ratio', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 1, 'max' => 4, 'step' => .05 ) ),
				'default' => array( 'size' => 1.25 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-split-left:{{SIZE}}fr;' )
			)
		);
		$this->add_responsive_control(
			'split_right_ratio',
			array(
				'label' => __( 'Lower Column Ratio', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 1, 'max' => 4, 'step' => .05 ) ),
				'default' => array( 'size' => 1 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-split-right:{{SIZE}}fr;' )
			)
		);
		$this->add_responsive_control(
			'split_gap',
			array(
				'label' => __( 'Column Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vw' ),
				'range' => array(
					'px' => array( 'min' => 0, 'max' => 200 ),
					'vw' => array( 'min' => 0, 'max' => 20, 'step' => .1 )
				),
				'default' => array( 'unit' => 'px', 'size' => 28 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-split-gap:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_control(
			'split_vertical_align',
			array(
				'label' => __( 'Vertical Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'end',
				'options' => array(
					'start' => __( 'Top', 'arn-smart-site-utilities-for-elementor' ),
					'center' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
					'end' => __( 'Bottom', 'arn-smart-site-utilities-for-elementor' )
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => 'align-items:{{VALUE}};' )
			)
		);
		$this->add_control(
			'split_mobile_order',
			array(
				'label' => __( 'Mobile Order', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'title-first',
				'options' => array(
					'title-first' => __( 'Heading Then Lower Text', 'arn-smart-site-utilities-for-elementor' ),
					'description-first' => __( 'Lower Text Then Heading', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'press_preset_section',
			array(
				'label' => __( 'Press Banner', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'press-banner' )
			)
		);
		$this->add_control(
			'press_title_width_mode',
			array(
				'label' => __( 'Main Banner Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'full',
				'options' => array(
					'full' => __( 'Full Width', 'arn-smart-site-utilities-for-elementor' ),
					'text' => __( 'Text Width', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Width', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_responsive_control(
			'press_title_width',
			array(
				'label' => __( 'Custom Banner Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => '%', 'size' => 70 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-press-title-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'press_title_width_mode' => 'custom' )
			)
		);
		$this->preset_layer_box_controls(
			'press_upper',
			__( 'Upper Heading', 'arn-smart-site-utilities-for-elementor' ),
			'.arnsmesu-advanced-heading__eyebrow'
		);
		$this->preset_layer_box_controls(
			'press_main',
			__( 'Main Heading', 'arn-smart-site-utilities-for-elementor' ),
			'.arnsmesu-advanced-heading__title'
		);
		$this->preset_layer_box_controls(
			'press_lower',
			__( 'Lower Heading', 'arn-smart-site-utilities-for-elementor' ),
			'.arnsmesu-advanced-heading__description'
		);
		$this->add_control(
			'press_line_show',
			array(
				'label' => __( 'Show Line Below Main Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
				'return_value' => 'yes',
				'separator' => 'before'
			)
		);
		$this->add_control(
			'press_line_width_mode',
			array(
				'label' => __( 'Line Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'title',
				'options' => array(
					'title' => __( 'Match Main Banner', 'arn-smart-site-utilities-for-elementor' ),
					'full' => __( 'Full Width', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Width', 'arn-smart-site-utilities-for-elementor' )
				),
				'condition' => array( 'press_line_show' => 'yes' )
			)
		);
		$this->add_responsive_control(
			'press_line_width',
			array(
				'label' => __( 'Custom Line Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => '%', 'size' => 70 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-press-line-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'press_line_show' => 'yes', 'press_line_width_mode' => 'custom' )
			)
		);
		$this->add_responsive_control(
			'press_line_position',
			array(
				'label' => __( 'Line Position', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::CHOOSE,
				'default' => 'start',
				'options' => $this->alignment_options(),
				'selectors_dictionary' => array(
					'start' => 'margin-inline-start:0;margin-inline-end:auto;',
					'center' => 'margin-inline-start:auto;margin-inline-end:auto;',
					'end' => 'margin-inline-start:auto;margin-inline-end:0;'
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-preset-title-stack' => '{{VALUE}}',
					'{{WRAPPER}} .arnsmesu-preset-press-line' => '{{VALUE}}'
				),
				'condition' => array( 'press_line_show' => 'yes' )
			)
		);
		$this->preset_line_controls(
			'press_line',
			__( 'Main Line', 'arn-smart-site-utilities-for-elementor' ),
			'press_line_show'
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'issue_preset_section',
			array(
				'label' => __( 'Issue Line', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'issue-line' )
			)
		);
		$this->add_control(
			'issue_line_target',
			array(
				'label' => __( 'Line Target', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'eyebrow',
				'options' => array(
					'eyebrow' => __( 'Upper Heading', 'arn-smart-site-utilities-for-elementor' ),
					'title' => __( 'Main Heading', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_control(
			'issue_line_width_mode',
			array(
				'label' => __( 'Line Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'custom',
				'options' => array(
					'full' => __( 'Fill Remaining Width', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Width', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_responsive_control(
			'issue_line_width',
			array(
				'label' => __( 'Custom Line Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => 'px', 'size' => 180 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-issue-line-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'issue_line_width_mode' => 'custom' )
			)
		);
		$this->preset_line_controls( 'issue_line', __( 'Issue Line', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();

		$this->start_controls_section(
			'news_preset_section',
			array(
				'label' => __( 'News Strip', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'news-strip' )
			)
		);
		$this->add_control(
			'news_strip_upper',
			array(
				'label' => __( 'Apply to Upper Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
				'return_value' => 'yes'
			)
		);
		$this->add_control(
			'news_strip_title',
			array(
				'label' => __( 'Apply to Main Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes'
			)
		);
		$this->add_control(
			'news_strip_position',
			array(
				'label' => __( 'Strip Position', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'both',
				'options' => array(
					'start' => __( 'Start / Left', 'arn-smart-site-utilities-for-elementor' ),
					'end' => __( 'End / Right', 'arn-smart-site-utilities-for-elementor' ),
					'both' => __( 'Both Sides', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_responsive_control(
			'news_strip_start_width',
			array(
				'label' => __( 'Start Strip Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => 'px', 'size' => 18 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-news-start-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'news_strip_position' => array( 'start', 'both' ) )
			)
		);
		$this->add_responsive_control(
			'news_strip_end_width',
			array(
				'label' => __( 'End Strip Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => 'px', 'size' => 180 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-news-end-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'news_strip_position' => array( 'end', 'both' ) )
			)
		);
		$this->preset_line_controls( 'news_strip', __( 'Strip', 'arn-smart-site-utilities-for-elementor' ) );
		$this->preset_layer_box_controls(
			'news_upper',
			__( 'Upper Heading', 'arn-smart-site-utilities-for-elementor' ),
			'.arnsmesu-advanced-heading__eyebrow'
		);
		$this->preset_layer_box_controls(
			'news_main',
			__( 'Main Heading', 'arn-smart-site-utilities-for-elementor' ),
			'.arnsmesu-advanced-heading__title'
		);
		$this->preset_layer_box_controls(
			'news_lower',
			__( 'Lower Heading', 'arn-smart-site-utilities-for-elementor' ),
			'.arnsmesu-advanced-heading__description'
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'breaking_preset_section',
			array(
				'label' => __( 'Breaking Frame', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'breaking-frame' )
			)
		);
		$this->add_control(
			'breaking_line_style',
			array(
				'label' => __( 'Line Style', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'double',
				'options' => array(
					'single' => __( 'Single Line', 'arn-smart-site-utilities-for-elementor' ),
					'double' => __( 'Double Line', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_control(
			'breaking_top_line',
			array(
				'label' => __( 'Show Top Line', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
				'return_value' => 'yes'
			)
		);
		$this->add_control(
			'breaking_bottom_line',
			array(
				'label' => __( 'Show Bottom Line', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
				'return_value' => 'yes'
			)
		);
		$this->add_control(
			'breaking_line_width_mode',
			array(
				'label' => __( 'Frame Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'custom',
				'options' => array(
					'full' => __( 'Full Width', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Width', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_responsive_control(
			'breaking_line_width',
			array(
				'label' => __( 'Custom Frame Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => 'px', 'size' => 640 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-breaking-line-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'breaking_line_width_mode' => 'custom' )
			)
		);
		$this->add_responsive_control(
			'breaking_line_position',
			array(
				'label' => __( 'Frame Position', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::CHOOSE,
				'default' => 'start',
				'options' => $this->alignment_options(),
				'selectors_dictionary' => array(
					'start' => 'margin-inline-start:0;margin-inline-end:auto;',
					'center' => 'margin-inline-start:auto;margin-inline-end:auto;',
					'end' => 'margin-inline-start:auto;margin-inline-end:0;'
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-preset-frame-line' => '{{VALUE}}' )
			)
		);
		$this->preset_line_controls(
			'breaking_line',
			__( 'Frame Line', 'arn-smart-site-utilities-for-elementor' ),
			'',
			true
		);
		$this->add_control(
			'breaking_description_width_mode',
			array(
				'label' => __( 'Lower Heading Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'custom',
				'options' => array(
					'full' => __( 'Full Width', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Width', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_responsive_control(
			'breaking_description_width',
			array(
				'label' => __( 'Custom Lower Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => 'px', 'size' => 640 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-breaking-description-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'breaking_description_width_mode' => 'custom' )
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'newsletter_preset_section',
			array(
				'label' => __( 'Newsletter', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'newsletter' )
			)
		);
		$this->add_control(
			'newsletter_top_line',
			array(
				'label' => __( 'Show Top Outer Line', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
				'return_value' => 'yes'
			)
		);
		$this->add_control(
			'newsletter_bottom_line',
			array(
				'label' => __( 'Show Bottom Outer Line', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
				'return_value' => 'yes'
			)
		);
		$this->add_control(
			'newsletter_side_lines',
			array(
				'label' => __( 'Show Main Heading Side Lines', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
				'return_value' => 'yes'
			)
		);
		$this->add_responsive_control(
			'newsletter_outer_width',
			array(
				'label' => __( 'Outer Line Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => '%', 'size' => 100 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-newsletter-outer-width:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'newsletter_side_width',
			array(
				'label' => __( 'Side Line Length', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => 'px', 'size' => 160 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-newsletter-side-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'newsletter_side_lines' => 'yes' )
			)
		);
		$this->preset_line_controls(
			'newsletter_line',
			__( 'Newsletter Lines', 'arn-smart-site-utilities-for-elementor' )
		);
		$this->add_control(
			'newsletter_title_width_mode',
			array(
				'label' => __( 'Main Heading Box Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'text',
				'options' => array(
					'text' => __( 'Text Width', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Width', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_responsive_control(
			'newsletter_title_width',
			array(
				'label' => __( 'Custom Main Box Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => 'px', 'size' => 520 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-newsletter-title-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'newsletter_title_width_mode' => 'custom' )
			)
		);
		// No default: empty, the design system dark background comes from the stylesheet.
		$this->add_control(
			'newsletter_title_background',
			array(
				'label' => __( 'Main Heading Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-newsletter-title-background:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			'newsletter_title_padding',
			array(
				'label' => __( 'Main Heading Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default' => array(
					'top' => 8,
					'right' => 24,
					'bottom' => 10,
					'left' => 24,
					'unit' => 'px',
					'isLinked' => false
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__title' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_control(
			'newsletter_description_width_mode',
			array(
				'label' => __( 'Lower Heading Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SELECT,
				'default' => 'custom',
				'options' => array(
					'full' => __( 'Full Width', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Width', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
		$this->add_responsive_control(
			'newsletter_description_width',
			array(
				'label' => __( 'Custom Lower Width', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range' => $this->width_range(),
				'default' => array( 'unit' => 'px', 'size' => 620 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-newsletter-description-width:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'newsletter_description_width_mode' => 'custom' )
			)
		);
		$this->end_controls_section();
	}

	private function register_button_styles() {
		$this->start_controls_section(
			'button_style_section',
			array(
				'label' => __( 'Button', 'arn-smart-site-utilities-for-elementor' ),
				'tab' => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_button' => 'yes' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'button_typography', 'selector' => '{{WRAPPER}} .arnsmesu-advanced-heading__button' )
		);
		$this->add_responsive_control(
			'button_icon_size',
			array(
				'label' => __( 'Icon Size', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range' => array(
					'px' => array( 'min' => 8, 'max' => 120 ),
					'em' => array( 'min' => .5, 'max' => 6, 'step' => .1 )
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-advanced-heading__button .arnsmesu-button__icon' => 'font-size:{{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .arnsmesu-advanced-heading__button .arnsmesu-button__icon svg' => 'width:{{SIZE}}{{UNIT}};height:{{SIZE}}{{UNIT}};'
				)
			)
		);
		$this->add_responsive_control(
			'button_icon_gap',
			array(
				'label' => __( 'Icon Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default' => array( 'size' => 8 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button' => 'gap:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'button_gap',
			array(
				'label' => __( 'Top Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 0, 'max' => 160 ) ),
				'default' => array( 'size' => 24 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button-wrap' => 'margin-block-start:{{SIZE}}{{UNIT}};' )
			)
		);
		$this->add_responsive_control(
			'button_padding',
			array(
				'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->add_control(
			'button_text_color',
			array(
				'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'default' => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button' => 'color:{{VALUE}};' )
			)
		);
		// No default: empty, the ARN button's design system dark background comes from the stylesheet.
		$this->add_control(
			'button_background',
			array(
				'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button' => '--arnsmesu-button-bg:{{VALUE}};' )
			)
		);
		// No default: empty, the design system primary color comes from the stylesheet.
		$this->add_control(
			'button_background_2',
			array(
				'label' => __( 'Gradient / Glow Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button' => '--arnsmesu-button-accent:{{VALUE}};' )
			)
		);
		$this->add_control(
			'button_hover_color',
			array(
				'label' => __( 'Hover Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button:hover,{{WRAPPER}} .arnsmesu-advanced-heading__button:focus-visible' => 'color:{{VALUE}};' )
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'button_border', 'selector' => '{{WRAPPER}} .arnsmesu-advanced-heading__button' )
		);
		$this->add_responsive_control(
			'button_radius',
			array(
				'label' => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading__button' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
		$this->end_controls_section();
	}

	private function tag_options() {
		return array(
			'h1' => 'H1',
			'h2' => 'H2',
			'h3' => 'H3',
			'h4' => 'H4',
			'h5' => 'H5',
			'h6' => 'H6',
			'div' => 'DIV',
			'span' => 'SPAN',
			'p' => 'P'
		);
	}
	private function safe_tag( $tag, $fallback = 'div' ) {
		return array_key_exists( $tag, $this->tag_options() ) ? $tag : $fallback;
	}
	private function alignment_options( $include_justify = false ) {
		$options = array(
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
			),
		);
		if ( $include_justify ) $options['justify'] = array(
			'title' => __( 'Justify', 'arn-smart-site-utilities-for-elementor' ),
			'icon' => 'eicon-text-align-justify'
		);
		return $options;
	}
	private function flex_alignment_options() {
		return array(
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
		);
	}
	private function gap_range() {
		return array(
			'px' => array( 'min' => 0, 'max' => 160 ),
			'em' => array( 'min' => 0, 'max' => 10, 'step' => .1 ),
			'rem' => array( 'min' => 0, 'max' => 10, 'step' => .1 )
		);
	}
	private function width_range() {
		return array(
			'px' => array( 'min' => 0, 'max' => 1800 ),
			'%' => array( 'min' => 0, 'max' => 100 ),
			'vw' => array( 'min' => 0, 'max' => 100 )
		);
	}

	private function preset_layer_box_controls( $prefix, $label, $selector ) {
		// The main heading box has no default: empty, the design system accent color comes from the stylesheet.
		$default_backgrounds = array(
			'press_upper' => '#e5e7eb',
			'press_main'  => '',
			'press_lower' => '#f3f4f6',
			'news_upper'  => '#e5e7eb',
			'news_main'   => '',
			'news_lower'  => '#f3f4f6',
		);
		$this->add_control(
			$prefix . '_heading',
			array( 'label' => $label, 'type' => \Elementor\Controls_Manager::HEADING, 'separator' => 'before' )
		);
		$this->add_control(
			$prefix . '_background',
			array(
				'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'default' => $default_backgrounds[ $prefix ] ?? '#f3f4f6',
				'selectors' => array( '{{WRAPPER}} ' . $selector => 'background:{{VALUE}};' )
			)
		);
		$this->add_responsive_control(
			$prefix . '_padding',
			array(
				'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors' => array( '{{WRAPPER}} ' . $selector => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' )
			)
		);
	}

	private function preset_line_controls( $prefix, $label, $switch = '', $show_double_gap = false ) {
		$condition = $switch ? array( $switch => 'yes' ) : array();
		$variable = str_replace( '_', '-', $prefix );
		$this->add_control(
			$prefix . '_heading',
			array(
				'label' => $label,
				'type' => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $condition
			)
		);
		// No default: empty, the line takes the design system accent color from the stylesheet.
		$this->add_control(
			$prefix . '_color',
			array(
				'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-' . $variable . '-color:{{VALUE}};' ),
				'condition' => $condition
			)
		);
		$this->add_responsive_control(
			$prefix . '_thickness',
			array(
				'label' => __( 'Thickness', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'range' => array( 'px' => array( 'min' => 1, 'max' => 30 ) ),
				'default' => array( 'unit' => 'px', 'size' => 4 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-' . $variable . '-thickness:{{SIZE}}{{UNIT}};' ),
				'condition' => $condition
			)
		);
		$this->add_responsive_control(
			$prefix . '_gap',
			array(
				'label' => __( 'Distance from Text', 'arn-smart-site-utilities-for-elementor' ),
				'type' => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range' => array(
					'px' => array( 'min' => 0, 'max' => 120 ),
					'em' => array( 'min' => 0, 'max' => 8, 'step' => .1 )
				),
				'default' => array( 'unit' => 'px', 'size' => 10 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-' . $variable . '-gap:{{SIZE}}{{UNIT}};' ),
				'condition' => $condition
			)
		);
		if ( $show_double_gap ) {
			$double_condition = array_merge( $condition, array( 'breaking_line_style' => 'double' ) );
			$this->add_responsive_control(
				$prefix . '_double_gap',
				array(
					'label' => __( 'Double Line Gap', 'arn-smart-site-utilities-for-elementor' ),
					'type' => \Elementor\Controls_Manager::SLIDER,
					'range' => array( 'px' => array( 'min' => 1, 'max' => 40 ) ),
					'default' => array( 'unit' => 'px', 'size' => 5 ),
					'selectors' => array( '{{WRAPPER}} .arnsmesu-advanced-heading' => '--arnsmesu-' . $variable . '-double-gap:{{SIZE}}{{UNIT}};' ),
					'condition' => $double_condition
				)
			);
		}
	}
	private function button_styles() {
		return array(
			'solid' => __( 'Solid', 'arn-smart-site-utilities-for-elementor' ),
			'outline' => __( 'Outline', 'arn-smart-site-utilities-for-elementor' ),
			'gradient' => __( 'Gradient', 'arn-smart-site-utilities-for-elementor' ),
			'gradient-outline' => __( 'Gradient Outline', 'arn-smart-site-utilities-for-elementor' ),
			'soft-glow' => __( 'Soft Glow', 'arn-smart-site-utilities-for-elementor' ),
			'glow-border' => __( 'Glow Border', 'arn-smart-site-utilities-for-elementor' ),
			'glow-line' => __( 'Animated Glow Line', 'arn-smart-site-utilities-for-elementor' ),
			'underline-slide' => __( 'Underline Slide', 'arn-smart-site-utilities-for-elementor' ),
			'background-slide' => __( 'Background Slide', 'arn-smart-site-utilities-for-elementor' ),
			'glass' => __( 'Glass', 'arn-smart-site-utilities-for-elementor' )
		);
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		$effect = sanitize_html_class( $s['effect'] ?? 'underline' );
		$layout = sanitize_html_class( $s['layout'] ?? 'classic' );
		$decoration = sanitize_html_class( $s['decoration'] ?? 'none' );
		$target = sanitize_html_class( $s['decoration_target'] ?? 'title' );
		$animation = in_array( $s['highlight_animation'] ?? 'none', array( 'none', 'load', 'scroll' ), true ) ? $s['highlight_animation'] : 'none';
		$classes = array(
			'arnsmesu-advanced-heading', 'arnsmesu-design-system', 'arnsmesu-advanced-heading--' . $effect,
			'arnsmesu-advanced-heading--layout-' . $layout, 'arnsmesu-decoration--' . $decoration,
			'arnsmesu-decoration-target--' . $target,
			'arnsmesu-preset--badge-desc-'
				. $this->setting_choice( $s, 'badge_description_width_mode', array( 'full', 'custom' ), 'full' ),
			'arnsmesu-preset--split-mobile-'
				. $this->setting_choice(
					$s,
					'split_mobile_order',
					array( 'title-first', 'description-first' ),
					'title-first'
				),
			'arnsmesu-preset--press-title-'
				. $this->setting_choice( $s, 'press_title_width_mode', array( 'full', 'text', 'custom' ), 'full' ),
			'arnsmesu-preset--press-line-' . ( 'yes' === ( $s['press_line_show'] ?? 'yes' ) ? 'yes' : 'no' ),
			'arnsmesu-preset--press-line-width-'
				. $this->setting_choice( $s, 'press_line_width_mode', array( 'title', 'full', 'custom' ), 'title' ),
			'arnsmesu-preset--issue-target-'
				. $this->setting_choice( $s, 'issue_line_target', array( 'eyebrow', 'title' ), 'eyebrow' ),
			'arnsmesu-preset--issue-width-'
				. $this->setting_choice( $s, 'issue_line_width_mode', array( 'full', 'custom' ), 'custom' ),
			'arnsmesu-preset--news-upper-' . ( 'yes' === ( $s['news_strip_upper'] ?? 'yes' ) ? 'yes' : 'no' ),
			'arnsmesu-preset--news-title-' . ( 'yes' === ( $s['news_strip_title'] ?? '' ) ? 'yes' : 'no' ),
			'arnsmesu-preset--news-position-'
				. $this->setting_choice( $s, 'news_strip_position', array( 'start', 'end', 'both' ), 'both' ),
			'arnsmesu-preset--breaking-style-'
				. $this->setting_choice( $s, 'breaking_line_style', array( 'single', 'double' ), 'double' ),
			'arnsmesu-preset--breaking-top-' . ( 'yes' === ( $s['breaking_top_line'] ?? 'yes' ) ? 'yes' : 'no' ),
			'arnsmesu-preset--breaking-bottom-' . ( 'yes' === ( $s['breaking_bottom_line'] ?? 'yes' ) ? 'yes' : 'no' ),
			'arnsmesu-preset--breaking-width-'
				. $this->setting_choice( $s, 'breaking_line_width_mode', array( 'full', 'custom' ), 'custom' ),
			'arnsmesu-preset--breaking-desc-'
				. $this->setting_choice( $s, 'breaking_description_width_mode', array( 'full', 'custom' ), 'custom' ),
			'arnsmesu-preset--newsletter-top-' . ( 'yes' === ( $s['newsletter_top_line'] ?? 'yes' ) ? 'yes' : 'no' ),
			'arnsmesu-preset--newsletter-bottom-'
				. ( 'yes' === ( $s['newsletter_bottom_line'] ?? 'yes' ) ? 'yes' : 'no' ),
			'arnsmesu-preset--newsletter-sides-'
				. ( 'yes' === ( $s['newsletter_side_lines'] ?? 'yes' ) ? 'yes' : 'no' ),
			'arnsmesu-preset--newsletter-title-'
				. $this->setting_choice( $s, 'newsletter_title_width_mode', array( 'text', 'custom' ), 'text' ),
			'arnsmesu-preset--newsletter-desc-'
				. $this->setting_choice( $s, 'newsletter_description_width_mode', array( 'full', 'custom' ), 'custom' ),
		);
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-highlight-animation="<?php echo esc_attr( $animation ); ?>">
			<span class="arnsmesu-preset-line arnsmesu-preset-outer-line arnsmesu-preset-outer-line--top" aria-hidden="true"></span>
			<div class="arnsmesu-preset-row arnsmesu-preset-row--eyebrow">
				<span class="arnsmesu-preset-line arnsmesu-preset-side-line arnsmesu-preset-side-line--start" aria-hidden="true"></span>
				<?php $this->render_layer( $s, 'eyebrow', 'show_eyebrow', 'div' ); ?>
				<span class="arnsmesu-preset-line arnsmesu-preset-side-line arnsmesu-preset-side-line--end" aria-hidden="true"></span>
			</div>
			<span class="arnsmesu-preset-line arnsmesu-preset-frame-line arnsmesu-preset-frame-line--top" aria-hidden="true"></span>
			<div class="arnsmesu-preset-row arnsmesu-preset-row--title">
				<span class="arnsmesu-preset-line arnsmesu-preset-side-line arnsmesu-preset-side-line--start" aria-hidden="true"></span>
				<div class="arnsmesu-preset-title-stack">
					<?php $this->render_title( $s ); ?>
					<span class="arnsmesu-preset-line arnsmesu-preset-press-line" aria-hidden="true"></span>
				</div>
				<span class="arnsmesu-preset-line arnsmesu-preset-side-line arnsmesu-preset-side-line--end" aria-hidden="true"></span>
			</div>
			<span class="arnsmesu-preset-line arnsmesu-preset-frame-line arnsmesu-preset-frame-line--bottom" aria-hidden="true"></span>
			<div class="arnsmesu-preset-row arnsmesu-preset-row--description">
				<?php $this->render_layer( $s, 'description', 'show_description', 'div' ); ?>
			</div>
			<span class="arnsmesu-preset-line arnsmesu-preset-outer-line arnsmesu-preset-outer-line--bottom" aria-hidden="true"></span>
			<?php $this->render_button( $s ); ?>
		</div>
		<?php
	}

	private function setting_choice( $settings, $key, $allowed, $fallback ) {
		$value = $settings[ $key ] ?? $fallback;
		return in_array( $value, $allowed, true ) ? sanitize_html_class( $value ) : $fallback;
	}

	private function render_title( $s ) {
		if ( isset( $s['show_title'] ) && 'yes' !== $s['show_title'] ) return;
		if ( ! trim( (string) ( $s['before'] ?? '' ) ) && ! trim( (string) ( $s['highlight'] ?? '' ) ) && ! trim( (string) ( $s['after'] ?? '' ) ) ) return;
		$tag = $this->safe_tag( $s['tag'] ?? 'h2', 'h2' );
		?>
		<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Text Support returns allowlisted dir attributes and escaped inline markup. ?>
		<<?php echo esc_attr( $tag ); ?> class="arnsmesu-advanced-heading__title"><span class="arnsmesu-advanced-heading__before"<?php echo ARNSMESU_Text_Support::direction_attribute( $s['before_direction'] ?? 'auto' ); ?>><?php echo ARNSMESU_Text_Support::controlled_inline_html( $s['before'] ?? '' ); ?></span><?php if ( trim( (string) ( $s['highlight'] ?? '' ) ) ) : ?> <span class="arnsmesu-advanced-heading__highlight-break" aria-hidden="true"></span><span class="arnsmesu-advanced-heading__highlight-wrap"><span class="arnsmesu-advanced-heading__highlight"<?php echo ARNSMESU_Text_Support::direction_attribute( $s['highlight_direction'] ?? 'auto' ); ?>><?php echo ARNSMESU_Text_Support::controlled_inline_html( $s['highlight'] ); ?></span></span><?php endif; ?><?php if ( trim( (string) ( $s['after'] ?? '' ) ) ) : ?> <span class="arnsmesu-advanced-heading__after-break" aria-hidden="true"></span><span class="arnsmesu-advanced-heading__after-wrap"<?php echo ARNSMESU_Text_Support::direction_attribute( $s['after_direction'] ?? 'auto' ); ?>><?php echo ARNSMESU_Text_Support::controlled_inline_html( $s['after'] ); ?></span><?php endif; ?></<?php echo esc_attr( $tag ); ?>>
		<?php
	}

	private function render_layer( $s, $key, $show_key, $fallback ) {
		if ( isset( $s[ $show_key ] ) && 'yes' !== $s[ $show_key ] ) return;
		if ( '' === trim( (string) ( $s[ $key ] ?? '' ) ) ) return;
		$tag = $this->safe_tag( $s[ $key . '_tag' ] ?? $fallback, $fallback );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Text Support returns allowlisted dir attributes and escaped inline markup.
		echo '<' . esc_attr( $tag ) . ' class="arnsmesu-advanced-heading__' . esc_attr( $key ) . '"' . ARNSMESU_Text_Support::direction_attribute( $s[ $key . '_direction' ] ?? 'auto' ) . '>' . ARNSMESU_Text_Support::controlled_inline_html( $s[ $key ] ) . '</' . esc_attr( $tag ) . '>';
	}

	private function render_button( $s ) {
		if ( 'yes' !== ( $s['show_button'] ?? '' ) ) return;
		if ( '' === trim( (string) ( $s['button_text'] ?? '' ) ) ) {
			// The button needs its own text: the editor asks for it, the page prints no button.
			if ( \Elementor\Plugin::instance()->editor && \Elementor\Plugin::instance()->editor->is_edit_mode() ) {
				echo '<div class="arnsmesu-advanced-heading__button-wrap"><div class="arnsmesu-button__editor-notice">'
					. esc_html__( 'Add button text to display the button.', 'arn-smart-site-utilities-for-elementor' )
					. '</div></div>';
			}
			return;
		}
		$style = array_key_exists( $s['button_style'] ?? 'solid', $this->button_styles() ) ? $s['button_style'] : 'solid';
		$this->add_render_attribute(
			'heading_button',
			'class',
			array( 'arnsmesu-button', 'arnsmesu-advanced-heading__button', 'arnsmesu-button--style-' . $style )
		);
		if ( ! empty( $s['button_link']['url'] ) ) $this->add_link_attributes( 'heading_button', $s['button_link'] );
		$tag = empty( $s['button_link']['url'] ) ? 'button' : 'a';
		if ( 'button' === $tag ) $this->add_render_attribute( 'heading_button', 'type', 'button' );
		$icon = is_array( $s['button_icon'] ?? null ) ? $s['button_icon'] : array();
		$before = 'before' === ( $s['button_icon_position'] ?? 'after' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes.
		echo '<div class="arnsmesu-advanced-heading__button-wrap"><' . esc_attr( $tag ) . ' ' . $this->get_render_attribute_string( 'heading_button' ) . '>';
		if ( $before && ! empty( $icon['value'] ) ) {
			echo '<span class="arnsmesu-button__icon" aria-hidden="true">';
			\Elementor\Icons_Manager::render_icon( $icon );
			echo '</span>';
		}
		echo '<span class="arnsmesu-button__text">' . esc_html( $s['button_text'] ) . '</span>';
		if ( ! $before && ! empty( $icon['value'] ) ) {
			echo '<span class="arnsmesu-button__icon" aria-hidden="true">';
			\Elementor\Icons_Manager::render_icon( $icon );
			echo '</span>';
		}
		echo '</' . esc_attr( $tag ) . '></div>';
	}
}
