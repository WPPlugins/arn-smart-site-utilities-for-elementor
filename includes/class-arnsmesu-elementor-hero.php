<?php
/**
 * ARN Hero Slider Elementor widget.
 *
 * A plain copy of the ARN Smart Vendix widget with the same controls, defaults
 * and markup: slides with a desktop and a mobile image, title, subtitle,
 * description, up to three buttons and a content position, a solid overlay,
 * the height and the content container, autoplay, the Fade and Slide
 * transitions, arrows and dots, and the text and button styles. The Zoom and
 * Reveal transitions, Ken Burns, content animations, swipe and drag, the scroll
 * indicator, the bottom shape, caption boxes, gradient overlays, button hover
 * effects, the slide radius and the first load animation choices stay in Vendix.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Hero extends ARNSMESU_Elementor_Widget_Base {

	public function get_style_depends() {
		return array_merge( array( 'arnsmesu-hero' ), ARNSMESU_Icon_Library::style_handles() );
	}

	/** The slide changes, the autoplay and the first load animation (frontend-sliders.js). */
	public function get_script_depends() {
		return array( 'arnsmesu-sliders-runtime' );
	}
	public function get_name() {
		return 'arnsmesu-hero-slider';
	}

	public function get_title() {
		return __( 'ARN Hero Slider', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-slides';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'hero', 'slider', 'arn', 'fullscreen' );
	}

	/**
	 * A sample image of the default slides, shipped with the plugin.
	 *
	 * @param string $file File name under assets/img/demo/hero-slider/.
	 * @return array Elementor media value.
	 */
	private static function demo_image( $file ) {
		return array( 'url' => ARNSMESU_URL . 'assets/img/demo/hero-slider/' . $file );
	}

	/**
	 * A setting whose ARN Smart Vendix default is a Vendix-only choice. Elementor
	 * saves it with every element, so Vendix draws an element built here with the
	 * look it has here.
	 *
	 * @param \Elementor\Controls_Stack|\Elementor\Repeater $stack Widget or repeater.
	 * @param string                                      $id    Setting name.
	 * @param string                                      $value The value of this plugin.
	 * @return void
	 */
	private static function add_saved_setting( $stack, $id, $value ) {
		$stack->add_control(
			$id,
			array(
				'type'         => \Elementor\Controls_Manager::HIDDEN,
				'default'      => $value,
				'save_default' => true,
			)
		);
	}

	private function add_slide_button_controls( $repeater, $slot ) {
		$is_primary = 1 === $slot;
		$prefix     = $is_primary ? 'button' : 'button_' . $slot;
		$condition  = array( $prefix . '_show' => 'yes' );

		$repeater->add_control(
			$prefix . '_heading',
			array(
				/* translators: %d: button position number. */
				'label'     => sprintf( __( 'Button %d', 'arn-smart-site-utilities-for-elementor' ), $slot ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$repeater->add_control(
			$prefix . '_show',
			array(
				'label'        => __( 'Show button', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => $is_primary ? 'yes' : '',
			)
		);

		$repeater->add_control(
			$prefix . '_text',
			array(
				'label'       => __( 'Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => $is_primary ? __( 'Discover More', 'arn-smart-site-utilities-for-elementor' ) : '',
				'label_block' => true,
				'condition'   => $condition,
			)
		);

		$repeater->add_control(
			$prefix . '_link',
			array(
				'label'       => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://',
				'dynamic'     => array( 'active' => true ),
				'condition'   => $condition,
			)
		);

		$repeater->add_control(
			$prefix . '_icon',
			array(
				'label'     => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::ICONS,
				'condition' => $condition,
			)
		);

		$repeater->add_control(
			$prefix . '_icon_position',
			array(
				'label'   => __( 'Icon position', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'after',
				'options' => array(
					'before' => __( 'Before text', 'arn-smart-site-utilities-for-elementor' ),
					'after'  => __( 'After text', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array(
					$prefix . '_show'         => 'yes',
					$prefix . '_icon[value]!' => '',
				),
			)
		);

	}

	/**
	 * Own style of the second or third slide button. Every control is empty by
	 * default, so the shared Hero Button colors stay on the button until one of
	 * them is set. Solid and Outline use the design system primary color; the
	 * color controls override them. The selectors carry one class more than the
	 * shared ones, so they win over the shared colors.
	 *
	 * @param int $slot Button position, 2 or 3.
	 * @return void
	 */
	private function add_button_slot_style_controls( $slot ) {
		$prefix   = 'button_' . $slot;
		$selector = '{{WRAPPER}} .arnsmesu-hero__cta.arnsmesu-hero__cta--button-' . $slot;
		$primary  = 'var(--vendix-color-primary, var(--vt-accent, #d71920))';

		$this->add_control(
			$prefix . '_style_heading',
			array(
				/* translators: %d: button position number. */
				'label'     => sprintf( __( 'Button %d', 'arn-smart-site-utilities-for-elementor' ), $slot ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			$prefix . '_style',
			array(
				'label'                => __( 'Style', 'arn-smart-site-utilities-for-elementor' ),
				'type'                 => \Elementor\Controls_Manager::SELECT,
				'default'              => '',
				'options'              => array(
					''        => __( 'Shared button colors', 'arn-smart-site-utilities-for-elementor' ),
					'solid'   => __( 'Solid', 'arn-smart-site-utilities-for-elementor' ),
					'outline' => __( 'Outline', 'arn-smart-site-utilities-for-elementor' ),
				),
				'description'          => __( 'Solid and Outline use the primary color of the design system. The colors below override them.', 'arn-smart-site-utilities-for-elementor' ),
				'selectors_dictionary' => array(
					'solid'   => 'background-color: ' . $primary . '; border-color: ' . $primary . ';',
					'outline' => 'background-color: transparent; border-color: ' . $primary . '; color: ' . $primary . ';',
				),
				'selectors'            => array(
					$selector          => '{{VALUE}}',
					$selector . ' svg' => 'fill: currentColor;',
				),
			)
		);

		$this->start_controls_tabs( $prefix . '_color_tabs' );

		$this->start_controls_tab(
			$prefix . '_normal_tab',
			array( 'label' => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ) )
		);

		$this->add_control(
			$prefix . '_text_color',
			array(
				'label'     => __( 'Text color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					$selector          => 'color: {{VALUE}};',
					$selector . ' svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			$prefix . '_background_color',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					$selector => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			$prefix . '_border_color',
			array(
				'label'     => __( 'Border color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					$selector => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			$prefix . '_hover_tab',
			array( 'label' => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ) )
		);

		$this->add_control(
			$prefix . '_hover_text_color',
			array(
				'label'     => __( 'Text color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					$selector . ':hover'     => 'color: {{VALUE}};',
					$selector . ':hover svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			$prefix . '_hover_background_color',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					$selector . ':hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			$prefix . '_hover_border_color',
			array(
				'label'     => __( 'Border color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					$selector . ':hover' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();
	}

	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array( 'label' => __( 'Slides', 'arn-smart-site-utilities-for-elementor' ) )
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'desktop_image',
			array(
				'label'   => __( 'Desktop image', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'default' => self::demo_image( 'road.svg' ),
			)
		);

		$repeater->add_control(
			'mobile_image',
			array(
				'label' => __( 'Mobile image', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'       => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'default'     => __( 'Engineering confidence.', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
			)
		);

		// Empty keeps the tag from before the setting existed: the first slide
		// follows "First Slide Title HTML Tag", the others print H2.
		$repeater->add_control(
			'title_tag',
			array(
				'label'       => __( 'Title HTML tag', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array( '' => __( 'Default', 'arn-smart-site-utilities-for-elementor' ) ) + $this->item_title_tag_options(),
				'description' => __( 'Default: the first slide uses First Slide Title HTML Tag, the other slides H2.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$repeater->add_control(
			'subtitle',
			array(
				'label'       => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'default'     => '',
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'description',
			array(
				'label'   => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => __( 'A clear, high-performance hero section for corporate websites.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);


		$this->add_slide_button_controls( $repeater, 1 );
		$this->add_slide_button_controls( $repeater, 2 );
		$this->add_slide_button_controls( $repeater, 3 );

		// Start and End follow the reading direction. The saved values keep their
		// old names: "left" is Start (the right side on RTL sites), "right" is End.
		$repeater->add_control(
			'content_position',
			array(
				'label'       => __( 'Content position', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::CHOOSE,
				'default'     => 'left',
				'toggle'      => false,
				'options'     => array(
					'left'   => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-h-align-', 'start' ),
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'right'  => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-h-align-', 'end' ),
					),
				),
				'description' => __( 'Start and End follow the reading direction: on right-to-left sites Start is the right side.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$repeater->add_control(
			'overlay',
			array(
				'label'     => __( 'Overlay strength', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'size_units'=> array( '%' ),
				'range'     => array( '%' => array( 'min' => 0, 'max' => 90 ) ),
				'default'   => array( 'unit' => '%', 'size' => 42 ),
			)
		);

		// Vendix draws a linear gradient by default; the overlay here is one solid color.
		self::add_saved_setting( $repeater, 'overlay_type', 'solid' );

		$repeater->add_control(
			'overlay_color_1',
			array(
				'label'   => __( 'Overlay color 1', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::COLOR,
				'default' => '#000000',
				'condition' => array(
					'overlay_type!' => 'none',
				),
			)
		);

		$this->add_control(
			'slides',
			array(
				'label'       => __( 'Hero slides', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ title }}}',
				// A freight company's home page, with its own drawings. Elementor saves the slide
				// list of every hero, so the list only fills new heroes. The overlay direction of
				// the second slide is the same as in Vendix, where the gradient uses it.
				'default'     => array(
					array(
						'desktop_image'    => self::demo_image( 'road.svg' ),
						'title'            => __( 'Freight that keeps its promise.', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'         => __( 'Road, sea and air across 38 countries', 'arn-smart-site-utilities-for-elementor' ),
						'description'      => __( 'Every shipment is tracked from pickup to signature, and one coordinator answers for it from start to finish.', 'arn-smart-site-utilities-for-elementor' ),
						'button_text'      => __( 'Get a quote', 'arn-smart-site-utilities-for-elementor' ),
						'button_link'      => array( 'url' => '#' ),
						'button_2_show'    => 'yes',
						'button_2_text'    => __( 'Track a shipment', 'arn-smart-site-utilities-for-elementor' ),
						'button_2_link'    => array( 'url' => '#' ),
						'content_position' => 'left',
					),
					array(
						'desktop_image'     => self::demo_image( 'warehouse.svg' ),
						'title'             => __( 'Six warehouses, one stock count.', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'          => __( 'Bonded storage near every major port', 'arn-smart-site-utilities-for-elementor' ),
						'description'       => __( 'Orders placed before 4 pm leave the same day, and your stock levels update as the pallets move.', 'arn-smart-site-utilities-for-elementor' ),
						'button_text'       => __( 'See our warehouses', 'arn-smart-site-utilities-for-elementor' ),
						'button_link'       => array( 'url' => '#' ),
						'content_position'  => 'right',
						'overlay_direction' => 'to_left',
					),
					array(
						'desktop_image'    => self::demo_image( 'port.svg' ),
						'title'            => __( 'Cleared before the ship docks.', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'         => __( 'Licensed customs brokers in every port we serve', 'arn-smart-site-utilities-for-elementor' ),
						'description'      => __( 'Declarations are filed in advance, so your containers leave the quay on the day they land.', 'arn-smart-site-utilities-for-elementor' ),
						'button_text'      => __( 'Talk to a broker', 'arn-smart-site-utilities-for-elementor' ),
						'button_link'      => array( 'url' => '#' ),
						'content_position' => 'left',
					),
				),
			)
		);

		// H1 by default, as before the setting existed, so saved heroes keep their markup.
		$this->add_item_title_tag_control(
			'first_title_tag',
			__( 'First Slide Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ),
			'h1',
			array(
				'description' => __( 'One H1 per page: pick H2 when the page has its own H1. The other slides use H2 unless a slide picks its own tag.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'settings_section',
			array( 'label' => __( 'Slider Settings', 'arn-smart-site-utilities-for-elementor' ) )
		);

		$this->add_responsive_control(
			'height',
			array(
				'label'      => __( 'Minimum height', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array( 'min' => 400, 'max' => 1200 ),
					'vh' => array( 'min' => 50, 'max' => 100 ),
				),
				'default'    => array( 'unit' => 'vh', 'size' => 100 ),
				'tablet_default' => array( 'unit' => 'vh', 'size' => 80 ),
				'mobile_default' => array( 'unit' => 'px', 'size' => 640 ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-hero' => 'min-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'image_layout_heading',
			array(
				'label'     => __( 'Image Sizing', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'image_fit',
			array(
				'label'   => __( 'Image Fit', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'cover',
				'options' => array(
					'cover'      => __( 'Cover Container', 'arn-smart-site-utilities-for-elementor' ),
					'contain'    => __( 'Contain / Show Full Image', 'arn-smart-site-utilities-for-elementor' ),
					'fill'       => __( 'Stretch to Fill', 'arn-smart-site-utilities-for-elementor' ),
					'none'       => __( 'Original Size', 'arn-smart-site-utilities-for-elementor' ),
					'scale-down' => __( 'Scale Down', 'arn-smart-site-utilities-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero' => '--arnsmesu-hero-image-fit:{{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_width',
			array(
				'label'      => __( 'Image Width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( '%', 'px', 'vw' ),
				'range'      => array(
					'%'  => array( 'min' => 10, 'max' => 200 ),
					'px' => array( 'min' => 100, 'max' => 2400 ),
					'vw' => array( 'min' => 10, 'max' => 150 ),
				),
				'default'    => array( 'unit' => '%', 'size' => 100 ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero' => '--arnsmesu-hero-image-width:{{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_height',
			array(
				'label'      => __( 'Image Height', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( '%', 'px', 'vh' ),
				'range'      => array(
					'%'  => array( 'min' => 10, 'max' => 200 ),
					'px' => array( 'min' => 100, 'max' => 1600 ),
					'vh' => array( 'min' => 10, 'max' => 150 ),
				),
				'default'    => array( 'unit' => '%', 'size' => 100 ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero' => '--arnsmesu-hero-image-height:{{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_position_x',
			array(
				'label'     => __( 'Horizontal Image Position', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 100 ) ),
				'default'   => array( 'size' => 50 ),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero' => '--arnsmesu-hero-image-x:{{SIZE}}%;',
				),
			)
		);

		$this->add_responsive_control(
			'image_position_y',
			array(
				'label'     => __( 'Vertical Image Position', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 100 ) ),
				'default'   => array( 'size' => 50 ),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero' => '--arnsmesu-hero-image-y:{{SIZE}}%;',
				),
			)
		);

		$this->add_control(
			'image_background',
			array(
				'label'     => __( 'Image Area Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__media' => 'background-color:{{VALUE}};',
				),
			)
		);

		$this->add_control(
			'use_container',
			array(
				'label'        => __( 'Use content container', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_responsive_control(
			'container_width',
			array(
				'label'      => __( 'Container max width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 900,
						'max'  => 1800,
						'step' => 10,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 1400,
				),
				'condition'  => array(
					'use_container' => 'yes',
				),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__container' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'container_padding',
			array(
				'label'      => __( 'Container side padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top'      => 0,
					'right'    => 40,
					'bottom'   => 0,
					'left'     => 40,
					'unit'     => 'px',
					'isLinked' => false,
				),
				'show_label' => true,
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__container' => 'padding-top: {{TOP}}{{UNIT}}; padding-right: {{RIGHT}}{{UNIT}}; padding-bottom: {{BOTTOM}}{{UNIT}}; padding-left: {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'content_alignment_override',
			array(
				'label'       => __( 'Content Alignment Override', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Optional. Overrides each slide alignment for the current device.', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::CHOOSE,
				'options'     => array(
					'start'  => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' ) ),
					'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'end'    => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' ) ),
				),
				'selectors'   => array(
					'{{WRAPPER}} .arnsmesu-hero__content' => 'text-align:{{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'content_width',
			array(
				'label'      => __( 'Content width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min'  => 280,
						'max'  => 1000,
						'step' => 10,
					),
					'%' => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 760,
				),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__inner' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'header_offset',
			array(
				'label'      => __( 'Header offset', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 300,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 0,
				),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__content' => 'padding-top: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'content_padding',
			array(
				'label'      => __( 'Content padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'default'    => array(
					'top'      => 0,
					'right'    => 0,
					'bottom'   => 0,
					'left'     => 0,
					'unit'     => 'px',
					'isLinked' => false,
				),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__inner' => 'padding-top: {{TOP}}{{UNIT}}; padding-inline-end: {{RIGHT}}{{UNIT}}; padding-bottom: {{BOTTOM}}{{UNIT}}; padding-inline-start: {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'content_margin',
			array(
				'label'      => __( 'Content margin', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'default'    => array(
					'top'      => 0,
					'right'    => 0,
					'bottom'   => 0,
					'left'     => 0,
					'unit'     => 'px',
					'isLinked' => false,
				),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__inner' => 'margin-top: {{TOP}}{{UNIT}}; margin-inline-end: {{RIGHT}}{{UNIT}}; margin-bottom: {{BOTTOM}}{{UNIT}}; margin-inline-start: {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'autoplay',
			array(
				'label'        => __( 'Autoplay', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'delay',
			array(
				'label'   => __( 'Delay (ms)', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 2000,
				'max'     => 15000,
				'step'    => 500,
				'default' => 6000,
			)
		);

		// On by default, also for sliders saved before the setting existed: moving
		// content needs a way to stop it (WCAG 2.2.2), and hover or focus alone
		// does not give that to touch and screen reader users.
		$this->add_control(
			'pause_button',
			array(
				'label'        => __( 'Play / pause button', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Lets visitors stop the autoplay. Autoplay waits for the play button for visitors who prefer reduced motion.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'    => array( 'autoplay' => 'yes' ),
			)
		);

		// The name screen readers give the slideshow (VDX-P-273); empty: Slideshow.
		$this->add_control(
			'screen_reader_name',
			array(
				'label'       => __( 'Screen reader name', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Slideshow', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Names the slideshow for screen readers, for example "Spring offers". Empty: Slideshow.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$this->add_control(
			'slide_transition',
			array(
				'label'   => __( 'Slide transition', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'fade',
				'options' => array(
					'fade'   => __( 'Fade', 'arn-smart-site-utilities-for-elementor' ),
					'slide'  => __( 'Slide', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		// Vendix animates the slide text on every slide change by default; here it changes with its slide.
		self::add_saved_setting( $this, 'content_animation', 'none' );

		$this->add_control(
			'transition_speed',
			array(
				'label'   => __( 'Transition speed (ms)', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 200,
				'max'     => 2500,
				'step'    => 100,
				'default' => 800,
			)
		);

		$this->add_control(
			'arrows',
			array(
				'label'        => __( 'Show arrows', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'dots',
			array(
				'label'        => __( 'Show dots', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		// Vendix changes slides by swiping and dragging by default; here the arrows, dots and keys do.
		self::add_saved_setting( $this, 'drag', '' );

		$this->end_controls_section();

		$this->start_controls_section(
			'navigation_section',
			array( 'label' => __( 'Arrow Navigation', 'arn-smart-site-utilities-for-elementor' ) )
		);

		$this->add_control(
			'arrow_position',
			array(
				'label'   => __( 'Arrow position', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'split',
				'options' => array(
					'split'       => __( 'Both sides', 'arn-smart-site-utilities-for-elementor' ),
					'left_stack'  => __( 'Stack at start', 'arn-smart-site-utilities-for-elementor' ),
					'right_stack' => __( 'Stack at end', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array( 'arrows' => 'yes' ),
			)
		);

		$this->add_control(
			'previous_icon',
			array(
				'label'   => __( 'Previous icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::ICONS,
				'default' => array(
					'value'   => 'fas fa-chevron-left',
					'library' => 'fa-solid',
				),
				'condition' => array( 'arrows' => 'yes' ),
			)
		);

		$this->add_control(
			'next_icon',
			array(
				'label'   => __( 'Next icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::ICONS,
				'default' => array(
					'value'   => 'fas fa-chevron-right',
					'library' => 'fa-solid',
				),
				'condition' => array( 'arrows' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'arrow_width',
			array(
				'label'      => __( 'Width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 140 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 48 ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__arrow' => 'width: {{SIZE}}{{UNIT}};',
					// Stacked arrows keep the slide text clear by their width.
					'{{WRAPPER}} .arnsmesu-hero'        => '--arnsmesu-hero-arrow-width: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'arrows' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'arrow_height',
			array(
				'label'      => __( 'Height', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 140 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 48 ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-hero__arrow' => 'height: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'arrows' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'arrow_icon_size',
			array(
				'label'      => __( 'Icon size', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 80 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 18 ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__arrow i'   => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .arnsmesu-hero__arrow svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
				'condition' => array( 'arrows' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'arrow_gap',
			array(
				'label'      => __( 'Stack gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 10 ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-hero__navigation' => 'gap: {{SIZE}}{{UNIT}};' ),
				'condition'  => array(
					'arrows' => 'yes',
					'arrow_position!' => 'split',
				),
			)
		);

		$this->add_responsive_control(
			'arrow_horizontal_offset',
			array(
				'label'      => __( 'Horizontal offset', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 300 ),
					'%'  => array( 'min' => 0, 'max' => 30 ),
				),
				'default'   => array( 'unit' => 'px', 'size' => 24 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-hero' => '--arnsmesu-arrow-offset: {{SIZE}}{{UNIT}};' ),
				'condition' => array( 'arrows' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'arrow_vertical_position',
			array(
				'label'      => __( 'Vertical position', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array( '%' => array( 'min' => 0, 'max' => 100 ) ),
				'default'    => array( 'unit' => '%', 'size' => 50 ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-hero' => '--arnsmesu-arrow-top: {{SIZE}}%;' ),
				'condition'  => array( 'arrows' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'arrow_padding',
			array(
				'label'      => __( 'Inner padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__arrow' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'condition' => array( 'arrows' => 'yes' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'title_style_section',
			array(
				'label' => __( 'Hero Title', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-hero__title' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'label'    => __( 'Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-hero__title',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Text_Shadow::get_type(),
			array(
				'name'     => 'title_text_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-hero__title',
			)
		);

		$this->add_responsive_control(
			'title_spacing',
			array(
				'label'      => __( 'Bottom spacing', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 160 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 20 ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-hero__title' => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'subtitle_style_section',
			array(
				'label' => __( 'Hero Subtitle', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'subtitle_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-hero__subtitle' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'subtitle_typography',
				'label'    => __( 'Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-hero__subtitle',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Text_Shadow::get_type(),
			array(
				'name'     => 'subtitle_text_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-hero__subtitle',
			)
		);

		$this->add_responsive_control(
			'subtitle_spacing',
			array(
				'label'      => __( 'Bottom spacing', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 160 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 14 ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-hero__subtitle' => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'description_style_section',
			array(
				'label' => __( 'Hero Description', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'description_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-hero__description' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'description_typography',
				'label'    => __( 'Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-hero__description',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Text_Shadow::get_type(),
			array(
				'name'     => 'description_text_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-hero__description',
			)
		);

		$this->add_responsive_control(
			'description_spacing',
			array(
				'label'      => __( 'Bottom spacing', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 160 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 30 ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-hero__description' => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'button_style_section',
			array(
				'label' => __( 'Hero Button', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'button_group_direction',
			array(
				'label'   => __( 'Group direction', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'row',
				'options' => array(
					'row'    => __( 'Horizontal', 'arn-smart-site-utilities-for-elementor' ),
					'column' => __( 'Vertical', 'arn-smart-site-utilities-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__buttons' => '--arnsmesu-hero-buttons-direction: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_group_alignment',
			array(
				'label'   => __( 'Group alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::CHOOSE,
				'default' => '',
				'options' => array(
					'flex-start' => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' ) ),
					'center'     => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'flex-end'   => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' ) ),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__buttons' => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_group_gap',
			array(
				'label'      => __( 'Group gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 12 ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__buttons' => '--arnsmesu-hero-buttons-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_group_wrap',
			array(
				'label'   => __( 'Wrap buttons', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'wrap',
				'options' => array(
					'wrap'   => __( 'Wrap', 'arn-smart-site-utilities-for-elementor' ),
					'nowrap' => __( 'No wrap', 'arn-smart-site-utilities-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__buttons' => '--arnsmesu-hero-buttons-wrap: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_group_divider',
			array(
				'type'      => \Elementor\Controls_Manager::DIVIDER,
				'separator' => 'after',
			)
		);

		// Vendix lifts the buttons on hover by default; here they keep their place.
		self::add_saved_setting( $this, 'button_hover_effect', 'none' );

		$this->add_control(
			'button_full_width',
			array(
				'label'        => __( 'Full width', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_responsive_control(
			'button_width',
			array(
				'label'      => __( 'Custom width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array( 'min' => 80, 'max' => 600 ),
					'%'  => array( 'min' => 10, 'max' => 100 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => 'width: {{SIZE}}{{UNIT}};',
				),
				'condition' => array(
					'button_full_width!' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'button_min_height',
			array(
				'label'      => __( 'Minimum height', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 30, 'max' => 120 ),
				),
				'default'    => array( 'unit' => 'px', 'size' => 48 ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => 'min-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_padding',
			array(
				'label'      => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array(
					'top' => 13, 'right' => 24, 'bottom' => 13, 'left' => 24, 'unit' => 'px', 'isLinked' => false,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_radius',
			array(
				'label'      => __( 'Border radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top' => 999, 'right' => 999, 'bottom' => 999, 'left' => 999, 'unit' => 'px', 'isLinked' => true,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_border_width',
			array(
				'label'      => __( 'Border width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'default'    => array(
					'top' => 1, 'right' => 1, 'bottom' => 1, 'left' => 1, 'unit' => 'px', 'isLinked' => true,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_icon_gap',
			array(
				'label'      => __( 'Icon gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 50 ),
				),
				'default'    => array( 'unit' => 'px', 'size' => 10 ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'button_icon_size',
			array(
				'label'      => __( 'Icon size', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 8, 'max' => 60 ),
				),
				'default'    => array( 'unit' => 'px', 'size' => 14 ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => '--arnsmesu-hero-button-icon-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'button_typography',
				'label'    => __( 'Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-hero__cta',
			)
		);

		$this->start_controls_tabs( 'button_color_tabs' );

		$this->start_controls_tab(
			'button_normal_tab',
			array( 'label' => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ) )
		);

		$this->add_control(
			'button_text_color',
			array(
				'label'     => __( 'Text color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => 'color: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-hero__cta svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_background_color',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(0,0,0,.15)',
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_border_color',
			array(
				'label'     => __( 'Border color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(255,255,255,.70)',
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__cta' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'button_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-hero__cta',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'button_hover_tab',
			array( 'label' => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ) )
		);

		$this->add_control(
			'button_hover_text_color',
			array(
				'label'     => __( 'Text color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#111111',
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__cta:hover' => 'color: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-hero__cta:hover svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_hover_background_color',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__cta:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_hover_border_color',
			array(
				'label'     => __( 'Border color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__cta:hover' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'button_hover_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-hero__cta:hover',
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_button_slot_style_controls( 2 );
		$this->add_button_slot_style_controls( 3 );

		$this->end_controls_section();

		$this->start_controls_section(
			'navigation_style_section',
			array(
				'label' => __( 'Arrow Style', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->start_controls_tabs( 'arrow_style_tabs' );

		$this->start_controls_tab(
			'arrow_normal_tab',
			array( 'label' => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ) )
		);

		$this->add_control(
			'arrow_icon_color',
			array(
				'label'     => __( 'Icon color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__arrow'     => 'color: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-hero__arrow svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrow_background',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(0,0,0,.22)',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-hero__arrow' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'arrow_border_color',
			array(
				'label'     => __( 'Border color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(255,255,255,.50)',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-hero__arrow' => 'border-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'arrow_hover_tab',
			array( 'label' => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ) )
		);

		$this->add_control(
			'arrow_hover_icon_color',
			array(
				'label'     => __( 'Icon color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#111111',
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__arrow:hover'     => 'color: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-hero__arrow:hover svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrow_hover_background',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-hero__arrow:hover' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'arrow_hover_border_color',
			array(
				'label'     => __( 'Border color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-hero__arrow:hover' => 'border-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'arrow_border_width',
			array(
				'label'      => __( 'Border width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'default'    => array(
					'top' => 1, 'right' => 1, 'bottom' => 1, 'left' => 1, 'unit' => 'px', 'isLinked' => true,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__arrow' => 'border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'arrow_radius',
			array(
				'label'      => __( 'Border radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top' => 50, 'right' => 50, 'bottom' => 50, 'left' => 50, 'unit' => '%', 'isLinked' => true,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-hero__arrow' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'arrow_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-hero__arrow',
			)
		);

		$this->end_controls_section();
	}

	private function get_slide_buttons( $slide ) {
		$buttons = array();

		for ( $slot = 1; $slot <= 3; $slot++ ) {
			$prefix  = 1 === $slot ? 'button' : 'button_' . $slot;
			$visible = 1 === $slot
				? ! isset( $slide[ $prefix . '_show' ] ) || 'yes' === $slide[ $prefix . '_show' ]
				: 'yes' === ( $slide[ $prefix . '_show' ] ?? '' );
			$text    = trim( (string) ( $slide[ $prefix . '_text' ] ?? '' ) );
			$link    = $slide[ $prefix . '_link' ] ?? array();

			if ( ! $visible || '' === $text || empty( $link['url'] ) ) {
				continue;
			}

			$buttons[] = array(
				'slot'          => $slot,
				'text'          => $text,
				'link'          => $link,
				'icon'          => $slide[ $prefix . '_icon' ] ?? array(),
				'icon_position' => $slide[ $prefix . '_icon_position' ] ?? 'after',
			);
		}

		return $buttons;
	}

	private function render_slide_button( $button, $slide_index, $button_index ) {
		$link      = $button['link'];
		$position  = in_array( $button['icon_position'], array( 'before', 'after' ), true ) ? $button['icon_position'] : 'after';
		$has_icon  = ! empty( $button['icon']['value'] );
		$slot      = max( 1, min( 3, absint( $button['slot'] ?? ( $button_index + 1 ) ) ) );
		$attr_key  = 'hero_button_' . absint( $slide_index ) . '_' . absint( $button_index );
		$classes   = array( 'arnsmesu-hero__cta', 'arnsmesu-hero__cta--button-' . $slot );

		$this->add_render_attribute( $attr_key, 'class', $classes );
		$this->add_link_attributes( $attr_key, $link );
		?>
		<a <?php echo $this->get_render_attribute_string( $attr_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes. ?>>
			<span class="arnsmesu-hero__cta-content">
				<?php if ( $has_icon && 'before' === $position ) : ?>
					<?php \Elementor\Icons_Manager::render_icon( $button['icon'], array( 'aria-hidden' => 'true' ) ); ?>
				<?php endif; ?>
				<span class="arnsmesu-hero__cta-text"><?php echo esc_html( $button['text'] ); ?></span>
				<?php if ( $has_icon && 'after' === $position ) : ?>
					<?php \Elementor\Icons_Manager::render_icon( $button['icon'], array( 'aria-hidden' => 'true' ) ); ?>
				<?php endif; ?>
			</span>
		</a>
		<?php
	}

	/**
	 * Heading tag of one slide: its own choice, or else the first slide
	 * carries the page heading (First Slide Title HTML Tag) and the others H2.
	 */
	private function slide_title_tag( array $s, array $slide, $index ) {
		$own = isset( $slide['title_tag'] ) ? (string) $slide['title_tag'] : '';

		if ( '' !== $own && array_key_exists( $own, $this->item_title_tag_options() ) ) {
			return $own;
		}

		return 0 === $index ? $this->item_title_tag( $s, 'first_title_tag', 'h1' ) : 'h2';
	}

	/**
	 * Play / pause button of the autoplay, first in the hero so the autoplay can
	 * be stopped before the slides are read; the runtime switches its state and
	 * label. It prints on the line of the track, so a slider without it keeps
	 * its markup byte for byte.
	 */
	private function render_toggle() {
		printf(
			'<button class="arnsmesu-hero__toggle" type="button" data-state="playing" aria-label="%1$s" data-label-pause="%1$s" data-label-play="%2$s">'
			. '<svg class="arnsmesu-hero__toggle-pause" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M4 2 H6.5 V14 H4 Z M9.5 2 H12 V14 H9.5 Z" fill="currentColor"/></svg>'
			. '<svg class="arnsmesu-hero__toggle-play" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M4.5 2 L13.5 8 L4.5 14 Z" fill="currentColor"/></svg>'
			. "</button>\n\t\t\t",
			esc_attr__( 'Pause slideshow', 'arn-smart-site-utilities-for-elementor' ),
			esc_attr__( 'Play slideshow', 'arn-smart-site-utilities-for-elementor' )
		);
	}

	/** The role and place of a slide for screen readers (VDX-P-273); nothing while there is one slide. */
	private function render_slide_label( $index, $count ) {
		if ( $count < 2 ) {
			return;
		}
		printf(
			' role="group" aria-roledescription="%1$s" aria-label="%2$s"',
			esc_attr__( 'Slide', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: 1: slide number, 2: number of slides. */
			esc_attr( sprintf( __( '%1$d of %2$d', 'arn-smart-site-utilities-for-elementor' ), $index + 1, $count ) )
		);
	}

	protected function render() {
		$s = $this->get_settings_for_display();

		if ( empty( $s['slides'] ) ) {
			return;
		}

		// Swipe and drag are Vendix only; the markup leaves them out.
		$config = array(
			'autoplay' => 'yes' === $s['autoplay'],
			'delay'    => absint( $s['delay'] ),
			'speed'    => absint( $s['transition_speed'] ),
		);

		// A transition only Vendix has (a page saved there) falls back to Fade.
		$transition = in_array( $s['slide_transition'], array( 'fade', 'slide' ), true ) ? $s['slide_transition'] : 'fade';

		$this->add_render_attribute( 'hero', 'class', 'arnsmesu-hero' );

		if ( 'yes' === $s['button_full_width'] ) {
			$this->add_render_attribute( 'hero', 'class', 'arnsmesu-hero--button-full' );
		}
		$this->add_render_attribute( 'hero', 'class', 'arnsmesu-hero--transition-' . $transition );
		$this->add_render_attribute( 'hero', 'style', '--arnsmesu-transition-speed:' . absint( $s['transition_speed'] ) . 'ms;' );

		$arrow_position = in_array( $s['arrow_position'], array( 'split', 'left_stack', 'right_stack' ), true ) ? $s['arrow_position'] : 'split';
		$this->add_render_attribute( 'hero', 'class', 'arnsmesu-hero--nav-' . str_replace( '_', '-', $arrow_position ) );

		if ( 'yes' === $s['use_container'] ) {
			$this->add_render_attribute( 'hero', 'class', 'arnsmesu-hero--contained' );
		}

		$has_arrows = 'yes' === $s['arrows'] && count( $s['slides'] ) > 1;
		$has_dots   = 'yes' === $s['dots'] && count( $s['slides'] ) > 1;

		// Stacked arrows keep the slide text clear of them on desktops.
		if ( $has_arrows ) {
			$this->add_render_attribute( 'hero', 'class', 'arnsmesu-hero--has-arrows' );
		}

		if ( is_rtl() ) {
			$this->add_render_attribute( 'hero', 'class', 'arnsmesu-hero--rtl' );
			$this->add_render_attribute( 'hero', 'dir', 'rtl' );
		} else {
			$this->add_render_attribute( 'hero', 'dir', 'ltr' );
		}

		$this->add_render_attribute( 'hero', 'data-config', wp_json_encode( $config ) );

		// A slideshow is a carousel region named for screen readers (VDX-P-273); one slide is no slideshow.
		$slide_count = count( $s['slides'] );
		if ( $slide_count > 1 ) {
			$screen_reader_name = isset( $s['screen_reader_name'] ) ? trim( (string) $s['screen_reader_name'] ) : '';
			$this->add_render_attribute( 'hero', 'aria-roledescription', __( 'Carousel', 'arn-smart-site-utilities-for-elementor' ) );
			$this->add_render_attribute( 'hero', 'aria-label', '' !== $screen_reader_name ? $screen_reader_name : __( 'Slideshow', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$has_toggle = $config['autoplay'] && isset( $s['pause_button'] ) && 'yes' === $s['pause_button'] && count( $s['slides'] ) > 1;

		// The first image is the first thing a visitor sees: it loads at once, and ahead of other images when it
		// takes the request's one high priority (before the head when the slider opens the page).
		$first_slide = reset( $s['slides'] );
		$first_high  = ! empty( $first_slide['desktop_image']['url'] )
			&& ( ARNSMESU_Hero_Preload::claimed( $this->get_id() ) || ARNSMESU_Image_Loading::claim_priority() );
		?>
		<section <?php echo $this->get_render_attribute_string( 'hero' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes. ?>>
			<?php if ( $has_toggle ) { $this->render_toggle(); } ?><div class="arnsmesu-hero__track">
				<?php foreach ( $s['slides'] as $index => $slide ) :
					$desktop = ! empty( $slide['desktop_image']['url'] ) ? $slide['desktop_image']['url'] : '';
					$mobile  = ! empty( $slide['mobile_image']['url'] ) ? $slide['mobile_image']['url'] : $desktop;
					// Images of the media library list their registered sizes: a phone fetches a file about as wide as the screen.
					$mobile_media = ! empty( $slide['mobile_image']['url'] ) ? $slide['mobile_image'] : $slide['desktop_image'];
					$position = in_array( $slide['content_position'], array( 'left', 'center', 'right' ), true ) ? $slide['content_position'] : 'left';

					$overlay = isset( $slide['overlay']['size'] ) ? min( 90, max( 0, (int) $slide['overlay']['size'] ) ) : 42;
					$overlay_color_1 = ! empty( $slide['overlay_color_1'] ) ? $slide['overlay_color_1'] : '#000000';

					$source_addresses = $mobile ? ARNSMESU_Image_Loading::source_srcset( $mobile_media, ARNSMESU_Hero_Preload::image_sizes( $s, $mobile_media ) ) : '';
					$image_addresses  = ' src="' . esc_url( $desktop ) . '"';
					if ( '' !== $desktop ) {
						$image_addresses .= ARNSMESU_Image_Loading::srcset_attributes( $slide['desktop_image'], ARNSMESU_Hero_Preload::image_sizes( $s, $slide['desktop_image'] ) );
					}
					// The slides after the first fetch their image just before they are shown, not at page open.
					if ( 0 !== $index ) {
						$source_addresses = ARNSMESU_Image_Loading::deferred_attributes( $source_addresses );
						$image_addresses  = ARNSMESU_Image_Loading::deferred_attributes( $image_addresses );
					}
					?>
					<article class="arnsmesu-hero__slide <?php echo 0 === $index ? 'is-active' : ''; ?>"<?php $this->render_slide_label( $index, $slide_count ); ?> aria-hidden="<?php echo 0 === $index ? 'false' : 'true'; ?>">
						<picture class="arnsmesu-hero__media">
							<?php if ( $mobile ) : ?><source media="(max-width:767px)"<?php echo $source_addresses . ARNSMESU_Image_Loading::size_attributes( $mobile_media ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped addresses, whole numbers and fixed words. ?>><?php endif; ?>
							<?php $high = 0 === $index && $first_high; ?>
							<img<?php echo $image_addresses . ( '' !== $desktop ? ARNSMESU_Image_Loading::size_attributes( $slide['desktop_image'], 'full', $high ? 'high' : ( 0 === $index ? '' : 'lazy' ) ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped addresses, whole numbers and fixed words. ?> alt="" loading="<?php echo 0 === $index ? 'eager' : 'lazy'; ?>"<?php echo $high ? ' fetchpriority="high"' : ''; ?> decoding="async">
						</picture>
						<?php
						printf(
							'<div class="arnsmesu-hero__overlay arnsmesu-hero__overlay--solid"'
							. ' style="--arnsmesu-overlay:%1$s;--arnsmesu-overlay-color-1:%2$s;"></div>',
							esc_attr( $overlay / 100 ),
							esc_attr( $overlay_color_1 )
						);
						?>
						<div class="arnsmesu-hero__content arnsmesu-hero__content--<?php echo esc_attr( $position ); ?>">
							<div class="arnsmesu-hero__container">
								<div class="arnsmesu-hero__inner">
								<?php
								if ( ! empty( $slide['title'] ) ) :
									$heading_tag = $this->slide_title_tag( $s, $slide, $index );
									printf(
										'<%1$s class="arnsmesu-hero__title arnsmesu-hero__animate arnsmesu-hero__animate--1">%2$s</%1$s>',
										esc_attr( $heading_tag ),
										nl2br( esc_html( $slide['title'] ), false )
									);
								endif;
								?>
								<?php if ( ! empty( $slide['subtitle'] ) ) : ?>
									<div class="arnsmesu-hero__subtitle arnsmesu-hero__animate arnsmesu-hero__animate--2"><?php echo esc_html( $slide['subtitle'] ); ?></div>
								<?php endif; ?>
								<?php if ( ! empty( $slide['description'] ) ) : ?>
									<p class="arnsmesu-hero__description arnsmesu-hero__animate arnsmesu-hero__animate--3"><?php echo wp_kses_post( nl2br( esc_html( $slide['description'] ) ) ); ?></p>
								<?php endif; ?>
								<?php $slide_buttons = $this->get_slide_buttons( $slide ); ?>
								<?php if ( $slide_buttons ) : ?>
									<div class="arnsmesu-hero__buttons arnsmesu-hero__animate arnsmesu-hero__animate--4">
										<?php foreach ( $slide_buttons as $button_index => $button ) : ?>
											<?php $this->render_slide_button( $button, $index, $button_index ); ?>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
								</div>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>

			<?php if ( $has_arrows ) : ?>
				<div class="arnsmesu-hero__navigation" aria-label="<?php esc_attr_e( 'Slider navigation', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<button class="arnsmesu-hero__arrow arnsmesu-hero__arrow--prev" type="button" aria-label="<?php esc_attr_e( 'Previous slide', 'arn-smart-site-utilities-for-elementor' ); ?>">
						<?php \Elementor\Icons_Manager::render_icon( $s['previous_icon'], array( 'aria-hidden' => 'true' ) ); ?>
					</button>
					<button class="arnsmesu-hero__arrow arnsmesu-hero__arrow--next" type="button" aria-label="<?php esc_attr_e( 'Next slide', 'arn-smart-site-utilities-for-elementor' ); ?>">
						<?php \Elementor\Icons_Manager::render_icon( $s['next_icon'], array( 'aria-hidden' => 'true' ) ); ?>
					</button>
				</div>
			<?php endif; ?>

			<?php if ( $has_dots ) : ?>
				<div class="arnsmesu-hero__dots">
					<?php
					foreach ( $s['slides'] as $index => $slide ) {
						/* translators: %d: slide number. */
						$dot_label = sprintf( __( 'Go to slide %d', 'arn-smart-site-utilities-for-elementor' ), $index + 1 );
						printf(
							'<button type="button" class="%1$s" data-index="%2$s" aria-current="%3$s" aria-label="%4$s"></button>',
							esc_attr( 0 === $index ? 'is-active' : '' ),
							esc_attr( $index ),
							esc_attr( 0 === $index ? 'true' : 'false' ),
							esc_attr( $dot_label )
						);
					}
					?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}
}
