<?php
/**
 * ARN Smart Feature Block Elementor widget.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Feature_Block extends ARNSMESU_Elementor_Widget_Base {

	public function get_style_depends() {
		return array_merge( array( 'arnsmesu-content', 'arnsmesu-conversion' ), ARNSMESU_Icon_Library::style_handles() );
	}

	public function get_name() { return 'arnsmesu-feature-block'; }
	public function get_title() { return __( 'ARN Feature Block', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-featured-image'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_keywords() { return array( 'feature', 'service', 'benefit', 'card', 'icon box', 'arn' ); }

	protected function register_controls() {
		$this->start_controls_section( 'items_section', array( 'label' => __( 'Feature Items', 'arn-smart-site-utilities-for-elementor' ) ) );

		$repeater = new \Elementor\Repeater();
		$repeater->add_control( 'icon', array(
			'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::ICONS,
			'default' => array( 'value' => 'fas fa-check', 'library' => 'fa-solid' ),
		) );
		$repeater->add_control( 'image', array(
			'label' => __( 'Image', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::MEDIA,
		) );
		$repeater->add_control( 'number', array(
			'label' => __( 'Number / Label', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::TEXT,
			'placeholder' => '01',
		) );
		$repeater->add_control( 'title', array(
			'label' => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::TEXTAREA,
			'default' => __( 'Feature title', 'arn-smart-site-utilities-for-elementor' ),
			'rows' => 2,
			'label_block' => true,
		) );
		$repeater->add_control( 'description', array(
			'label' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::TEXTAREA,
			'rows' => 4,
		) );
		$repeater->add_control( 'meta_line', array(
			'label' => __( 'Meta line', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::TEXT,
			'label_block' => true,
			'placeholder' => __( 'v3.0 · from $49/year', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Short line under the description, e.g. a version or a price. It has its own style (Style › Meta line).', 'arn-smart-site-utilities-for-elementor' ),
		) );
		$repeater->add_control( 'link', array(
			'label' => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::URL,
			'placeholder' => 'https://',
		) );
		$repeater->add_control( 'button_label', array(
			'label' => __( 'Button label', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::TEXT,
			'default' => __( 'Learn More', 'arn-smart-site-utilities-for-elementor' ),
			'label_block' => true,
			'description' => __( 'The button appears when "Show button" is on in the Layout settings, this feature has a link and "Make whole card clickable" is off.', 'arn-smart-site-utilities-for-elementor' ),
		) );
		$repeater->add_control( 'button_icon', array(
			'label' => __( 'Button icon', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::ICONS,
			'default' => array( 'value' => 'fas fa-arrow-right', 'library' => 'fa-solid' ),
		) );
		/*
		 * The accent of one feature (VDX-F-055): its button (the fill of a filled
		 * button, the text of a text button), icon, ring, Centered Cards badge and
		 * title line. The rules weigh more than the widget's colors and as much as
		 * its hover colors, which come later in the page CSS and so win on hover;
		 * a filled accent button without a hover color darkens a little. The
		 * feature gets its repeater class only with an accent (render()), so saved
		 * widgets keep their markup.
		 */
		$repeater->add_control( 'accent_color', array(
			'label' => __( 'Accent color', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::COLOR,
			'description' => __( 'Empty: the colors of the widget.', 'arn-smart-site-utilities-for-elementor' ),
			'render_type' => 'template',
			'selectors' => array(
				'{{WRAPPER}} :where(.arnsmesu-feature-block--button-filled) {{CURRENT_ITEM}} .arnsmesu-feature-block__button' => 'background-color: {{VALUE}}; border-color: {{VALUE}};',
				'{{WRAPPER}} :where(.arnsmesu-feature-block--button-filled) {{CURRENT_ITEM}} .arnsmesu-feature-block__button:where(:hover)' => 'background-color: color-mix(in srgb, {{VALUE}} 85%, #000); border-color: color-mix(in srgb, {{VALUE}} 85%, #000);',
				'{{WRAPPER}} :where(.arnsmesu-feature-block:not(.arnsmesu-feature-block--button-filled)) {{CURRENT_ITEM}} .arnsmesu-feature-block__button' => 'color: {{VALUE}};',
				'{{WRAPPER}} {{CURRENT_ITEM}} .arnsmesu-feature-block__media' => 'color: {{VALUE}}; --arnsmesu-feature-ring-color: {{VALUE}};',
				'{{WRAPPER}} {{CURRENT_ITEM}} .arnsmesu-feature-block__media svg' => 'fill: {{VALUE}};',
				'{{WRAPPER}} .arnsmesu-feature-block--cards {{CURRENT_ITEM}} .arnsmesu-feature-block__number' => 'background-color: {{VALUE}};',
				'{{WRAPPER}} {{CURRENT_ITEM}} .arnsmesu-feature-block__title-line' => 'background-image: repeating-linear-gradient(90deg, {{VALUE}} 0 16px, transparent 16px 28px);',
			),
		) );

		$this->add_control( 'items', array(
			'label' => __( 'Features', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::REPEATER,
			'fields' => $repeater->get_controls(),
			'title_field' => '{{{ number ? number + " — " : "" }}}{{{ title }}}',
			'default' => array(
				array( 'number' => '01', 'title' => __( 'Transparent Pricing', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Clear and predictable pricing without hidden costs.', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'number' => '02', 'title' => __( 'On-Time Delivery', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Reliable project delivery aligned with your schedule.', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'number' => '03', 'title' => __( 'Real-Time Tracking', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Stay informed with clear progress and status updates.', 'arn-smart-site-utilities-for-elementor' ) ),
				array( 'number' => '04', 'title' => __( '24/7 Online Support', 'arn-smart-site-utilities-for-elementor' ), 'description' => __( 'Responsive support whenever your business needs it.', 'arn-smart-site-utilities-for-elementor' ) ),
			),
		) );
		$this->add_item_title_tag_control( 'title_tag', __( 'Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ), 'div' );
		$this->end_controls_section();

		$this->start_controls_section( 'layout_section', array( 'label' => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'layout', array(
			'label' => __( 'Layout style', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'classic',
			'options' => array(
				'classic' => __( 'Classic Horizontal', 'arn-smart-site-utilities-for-elementor' ),
				'cards' => __( 'Centered Cards', 'arn-smart-site-utilities-for-elementor' ),
				'icon-left' => __( 'Icon Left', 'arn-smart-site-utilities-for-elementor' ),
				'minimal' => __( 'Minimal', 'arn-smart-site-utilities-for-elementor' ),
				'numbered' => __( 'Numbered', 'arn-smart-site-utilities-for-elementor' ),
				'image-card' => __( 'Image Card', 'arn-smart-site-utilities-for-elementor' ),
				'image-with-icon' => __( 'Image with Icon', 'arn-smart-site-utilities-for-elementor' ),
				'service' => __( 'Service Card', 'arn-smart-site-utilities-for-elementor' ),
				'feature-grid' => __( 'Feature Grid', 'arn-smart-site-utilities-for-elementor' ),
				'compact-process' => __( 'Compact Process', 'arn-smart-site-utilities-for-elementor' ),
				'timeline-process' => __( 'Timeline Process', 'arn-smart-site-utilities-for-elementor' ),
			),
		) );
		$this->add_responsive_control( 'columns', array(
			'label' => __( 'Columns', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => '2', 'tablet_default' => '2', 'mobile_default' => '1',
			'options' => array( '1'=>'1', '2'=>'2', '3'=>'3', '4'=>'4', '5'=>'5', '6'=>'6' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-feature-block' => '--arnsmesu-feature-columns: {{VALUE}};' ),
			'description' => __( 'Fewer features than columns share the full width. One column on desktop stays one column on tablets and phones unless they have their own value.', 'arn-smart-site-utilities-for-elementor' ),
			// The markup carries the one-column rule (grid_style()), so the preview re-renders on change.
			'render_type' => 'template',
		) );
		$this->add_responsive_control( 'gap', array(
			'label' => __( 'Column Gap', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'range' => array( 'px' => array( 'min'=>0, 'max'=>100 ) ),
			'default' => array( 'unit'=>'px', 'size'=>36 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-feature-block' => '--arnsmesu-feature-gap: {{SIZE}}{{UNIT}}; --arnsmesu-feature-column-gap: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'row_gap', array(
			'label' => __( 'Row Gap', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'range' => array( 'px' => array( 'min'=>0, 'max'=>150 ) ),
			'default' => array( 'unit'=>'px', 'size'=>36 ),
			'tablet_default' => array( 'unit'=>'px', 'size'=>28 ),
			'mobile_default' => array( 'unit'=>'px', 'size'=>24 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-feature-block' => '--arnsmesu-feature-row-gap: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_control( 'media_type', array(
			'label' => __( 'Media type', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'icon',
			'options' => array( 'icon'=>__( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'image'=>__( 'Image', 'arn-smart-site-utilities-for-elementor' ) ),
			'condition' => array( 'layout!' => 'image-with-icon' ),
		) );
		$this->add_control( 'show_number', array(
			'label' => __( 'Show number / label', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SWITCHER,
			'return_value' => 'yes', 'default' => 'yes',
			'condition' => array( 'layout!' => 'image-with-icon' ),
		) );
		// Centered Cards draw a check badge instead of the number (VDX-F-055); this switch turns it off.
		$this->add_control( 'show_number_cards_note', array(
			'type' => \Elementor\Controls_Manager::RAW_HTML,
			'raw' => esc_html__( 'Centered Cards show a check badge for items with a number.', 'arn-smart-site-utilities-for-elementor' ),
			'content_classes' => 'elementor-descriptor',
			'condition' => array( 'layout' => 'cards' ),
		) );
		$this->add_control( 'show_line', array(
			'label' => __( 'Show decorative title line', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SWITCHER,
			'return_value' => 'yes', 'default' => 'yes',
			'condition' => array( 'layout!' => 'image-with-icon' ),
		) );
		$this->add_control( 'line_position', array(
			'label' => __( 'Decorative line position', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'after',
			'options' => array(
				'before' => __( 'Before title', 'arn-smart-site-utilities-for-elementor' ),
				'after' => __( 'After title', 'arn-smart-site-utilities-for-elementor' ),
			),
			'condition' => array( 'show_line' => 'yes' ),
		) );
		$this->add_control( 'show_button', array(
			'label' => __( 'Show button', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SWITCHER,
			'return_value' => 'yes',
			'default' => '',
		) );
		$this->add_control( 'media_order', array(
			'label' => __( 'Icon / image order', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => '0',
			'options' => array( '0' => __( 'Before text', 'arn-smart-site-utilities-for-elementor' ), '2' => __( 'After text', 'arn-smart-site-utilities-for-elementor' ) ),
			'selectors' => array(
				'{{WRAPPER}} .arnsmesu-feature-block__media' => 'order: {{VALUE}};',
				'{{WRAPPER}} .arnsmesu-feature-block__top' => 'order: {{VALUE}};',
				'{{WRAPPER}} .arnsmesu-feature-block__classic-marker' => 'order: {{VALUE}};',
				'{{WRAPPER}} .arnsmesu-feature-block__process-node' => 'order: {{VALUE}};',
				'{{WRAPPER}} .arnsmesu-feature-block__image-wrap' => 'order: {{VALUE}};',
			),
		) );
		$this->add_responsive_control( 'content_alignment', array(
			'label' => __( 'Content alignment', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::CHOOSE,
			'options' => array(
				'left' => array( 'title' => __( 'Left', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-left' ),
				'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
				'right' => array( 'title' => __( 'Right', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-right' ),
			),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-feature-block__content' => 'text-align: {{VALUE}};' ),
		) );
		$this->add_control( 'process_card_size', array(
			'label' => __( 'Process card size', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'compact',
			'options' => array(
				'compact' => __( 'Compact', 'arn-smart-site-utilities-for-elementor' ),
				'normal' => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ),
				'large' => __( 'Large', 'arn-smart-site-utilities-for-elementor' ),
			),
			'condition' => array(
				'layout' => array( 'compact-process', 'timeline-process' ),
			),
		) );

		$this->add_control( 'process_direction', array(
			'label' => __( 'Timeline direction', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'horizontal',
			'options' => array(
				'horizontal' => __( 'Horizontal', 'arn-smart-site-utilities-for-elementor' ),
				'vertical' => __( 'Vertical', 'arn-smart-site-utilities-for-elementor' ),
			),
			'condition' => array( 'layout' => 'timeline-process' ),
		) );

		$this->add_control( 'process_connector', array(
			'label' => __( 'Connector', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'line',
			'options' => array(
				'none' => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
				'line' => __( 'Solid Line', 'arn-smart-site-utilities-for-elementor' ),
				'dotted' => __( 'Dotted Line', 'arn-smart-site-utilities-for-elementor' ),
				'arrow' => __( 'Arrow', 'arn-smart-site-utilities-for-elementor' ),
			),
			'condition' => array(
				'layout' => array( 'compact-process', 'timeline-process' ),
			),
		) );

		$this->add_control( 'process_node_shape', array(
			'label' => __( 'Node shape', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'diamond',
			'options' => array(
				'circle' => __( 'Circle', 'arn-smart-site-utilities-for-elementor' ),
				'rounded' => __( 'Rounded', 'arn-smart-site-utilities-for-elementor' ),
				'square' => __( 'Square', 'arn-smart-site-utilities-for-elementor' ),
				'diamond' => __( 'Diamond', 'arn-smart-site-utilities-for-elementor' ),
				'none' => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
			),
			'condition' => array(
				'layout' => array( 'compact-process', 'timeline-process' ),
			),
		) );

		$this->add_control( 'whole_card_link', array(
			'label' => __( 'Make whole card clickable', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SWITCHER,
			'return_value' => 'yes',
		) );
		$this->add_control( 'equal_height', array(
			'label' => __( 'Equal height cards', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SWITCHER,
			'return_value' => 'yes',
			'default' => 'yes',
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'card_style', array( 'label'=>__( 'Card', 'arn-smart-site-utilities-for-elementor' ), 'tab'=>\Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'card_background', array(
			'label'=>__( 'Background', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR, 'default'=>'#ffffff',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__item'=>'background-color: {{VALUE}};' ),
		) );
		$this->add_control( 'card_hover_background', array(
			'label'=>__( 'Hover background', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__item:hover'=>'background-color: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'card_transition_duration', array(
			'label'=>__( 'Hover transition duration', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'ms' ),
			'range'=>array( 'ms'=>array( 'min'=>0, 'max'=>2000, 'step'=>50 ) ),
			'default'=>array( 'unit'=>'ms', 'size'=>250 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block'=>'--arnsmesu-feature-transition: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'card_padding', array(
			'label'=>__( 'Padding', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::DIMENSIONS, 'size_units'=>array( 'px','%' ),
			'default'=>array( 'top'=>15,'right'=>24,'bottom'=>15,'left'=>24,'unit'=>'px','isLinked'=>false ),
			'tablet_default'=>array( 'top'=>15,'right'=>20,'bottom'=>15,'left'=>20,'unit'=>'px','isLinked'=>false ),
			'mobile_default'=>array( 'top'=>14,'right'=>16,'bottom'=>14,'left'=>16,'unit'=>'px','isLinked'=>false ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block:not(.arnsmesu-feature-block--image-card):not(.arnsmesu-feature-block--image-with-icon) .arnsmesu-feature-block__item'=>'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			'condition'=>array( 'layout!'=>array( 'image-card', 'image-with-icon' ) ),
		) );
		$this->add_responsive_control( 'card_radius', array(
			'label'=>__( 'Border radius', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::DIMENSIONS, 'size_units'=>array( 'px','%' ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__item'=>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name'=>'card_border', 'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__item' ) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name'=>'card_shadow', 'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__item' ) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name'=>'card_hover_border', 'label'=>__( 'Hover border', 'arn-smart-site-utilities-for-elementor' ), 'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__item:hover' ) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name'=>'card_hover_shadow', 'label'=>__( 'Hover shadow', 'arn-smart-site-utilities-for-elementor' ), 'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__item:hover' ) );
		$this->add_control( 'hover_lift', array(
			'label'=>__( 'Lift on hover', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::SWITCHER, 'return_value'=>'yes',
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'media_style', array( 'label'=>__( 'Icon / Image', 'arn-smart-site-utilities-for-elementor' ), 'tab'=>\Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'media_color', array(
			'label'=>__( 'Icon color', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR, 'default'=>'#ff5a1f',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__media'=>'color: {{VALUE}};', '{{WRAPPER}} .arnsmesu-feature-block__media svg'=>'fill: {{VALUE}};' ),
		) );
		$this->add_control( 'media_background', array(
			'label'=>__( 'Background', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR, 'default'=>'#f6f3ee',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__media'=>'background-color: {{VALUE}};' ),
		) );
		$this->add_control( 'media_hover_color', array(
			'label'=>__( 'Card hover icon color', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__item:hover .arnsmesu-feature-block__media'=>'color: {{VALUE}};', '{{WRAPPER}} .arnsmesu-feature-block__item:hover .arnsmesu-feature-block__media svg'=>'fill: {{VALUE}};' ),
		) );
		$this->add_control( 'media_hover_background', array(
			'label'=>__( 'Card hover background', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__item:hover .arnsmesu-feature-block__media'=>'background-color: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'media_hover_scale', array(
			'label'=>__( 'Card hover media scale', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( '%' ),
			'range'=>array( '%'=>array( 'min'=>100, 'max'=>150, 'step'=>1 ) ),
			'default'=>array( 'unit'=>'%', 'size'=>100 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block'=>'--arnsmesu-feature-media-hover-scale: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_control( 'media_shape', array(
			'label'=>__( 'Background shape', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SELECT,
			'default'=>'default',
			'options'=>array(
				'default'=>__( 'Layout Default', 'arn-smart-site-utilities-for-elementor' ),
				'transparent'=>__( 'Transparent / None', 'arn-smart-site-utilities-for-elementor' ),
				'square'=>__( 'Square', 'arn-smart-site-utilities-for-elementor' ),
				'rounded-square'=>__( 'Rounded Square', 'arn-smart-site-utilities-for-elementor' ),
				'circle'=>__( 'Circle', 'arn-smart-site-utilities-for-elementor' ),
				'ring'=>__( 'Ring / Circle Outline', 'arn-smart-site-utilities-for-elementor' ),
				'diamond'=>__( 'Diamond', 'arn-smart-site-utilities-for-elementor' ),
				'hexagon'=>__( 'Hexagon', 'arn-smart-site-utilities-for-elementor' ),
				'octagon'=>__( 'Octagon', 'arn-smart-site-utilities-for-elementor' ),
				'custom'=>__( 'Custom Radius', 'arn-smart-site-utilities-for-elementor' ),
			),
		) );
		$this->add_responsive_control( 'media_ring_thickness', array(
			'label'=>__( 'Ring thickness', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>1, 'max'=>20 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>3 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__media'=>'--arnsmesu-feature-ring-thickness: {{SIZE}}{{UNIT}};' ),
			'condition'=>array( 'media_shape'=>'ring' ),
		) );
		$this->add_control( 'media_ring_color', array(
			'label'=>__( 'Ring color', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::COLOR,
			'default'=>'#ff5a1f',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__media'=>'--arnsmesu-feature-ring-color: {{VALUE}};' ),
			'condition'=>array( 'media_shape'=>'ring' ),
		) );
		$this->add_responsive_control( 'media_size', array(
			'label'=>__( 'Box size', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::SLIDER, 'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>30, 'max'=>180 ) ), 'default'=>array( 'unit'=>'px', 'size'=>84 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block:not(.arnsmesu-feature-block--image-card):not(.arnsmesu-feature-block--image-with-icon) .arnsmesu-feature-block__media'=>'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; flex-basis: {{SIZE}}{{UNIT}};' ),
			'condition'=>array( 'layout!'=>array( 'image-card', 'image-with-icon' ) ),
		) );
		$this->add_responsive_control( 'icon_size', array(
			'label'=>__( 'Icon size', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::SLIDER, 'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>10, 'max'=>100 ) ), 'default'=>array( 'unit'=>'px', 'size'=>34 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__media i'=>'font-size: {{SIZE}}{{UNIT}};', '{{WRAPPER}} .arnsmesu-feature-block__media svg'=>'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'media_radius', array(
			'label'=>__( 'Custom border radius', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::DIMENSIONS, 'size_units'=>array( 'px','%' ),
			'default'=>array( 'top'=>50,'right'=>50,'bottom'=>50,'left'=>50,'unit'=>'%','isLinked'=>true ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__media'=>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			'condition'=>array( 'media_shape'=>'custom' ),
		) );
		$this->add_responsive_control( 'image_radius', array(
			'label'=>__( 'Image border radius', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::DIMENSIONS,
			'size_units'=>array( 'px','%' ),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block__image-wrap'=>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				'{{WRAPPER}} .arnsmesu-feature-block__media--image'=>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}} !important;',
				'{{WRAPPER}} .arnsmesu-feature-block__media--image img'=>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
			),
		) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name'=>'media_border', 'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__media' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'image_with_icon_style', array(
			'label'=>__( 'Image with Icon', 'arn-smart-site-utilities-for-elementor' ),
			'tab'=>\Elementor\Controls_Manager::TAB_STYLE,
			'condition'=>array( 'layout'=>'image-with-icon' ),
		) );
		$this->add_responsive_control( 'image_with_icon_ratio', array(
			'label'=>__( 'Image ratio', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SELECT,
			'default'=>'16 / 10',
			'tablet_default'=>'16 / 10',
			'mobile_default'=>'4 / 3',
			'options'=>array(
				'21 / 9'=>__( 'Wide (21:9)', 'arn-smart-site-utilities-for-elementor' ),
				'16 / 9'=>__( 'Landscape (16:9)', 'arn-smart-site-utilities-for-elementor' ),
				'16 / 10'=>__( 'Landscape (16:10)', 'arn-smart-site-utilities-for-elementor' ),
				'4 / 3'=>__( 'Standard (4:3)', 'arn-smart-site-utilities-for-elementor' ),
				'1 / 1'=>__( 'Square (1:1)', 'arn-smart-site-utilities-for-elementor' ),
			),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--image-with-icon .arnsmesu-feature-block__image-wrap'=>'aspect-ratio: {{VALUE}};' ),
		) );
		$this->add_control( 'image_with_icon_fit', array(
			'label'=>__( 'Image fit', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SELECT,
			'default'=>'cover',
			'options'=>array(
				'cover'=>__( 'Cover', 'arn-smart-site-utilities-for-elementor' ),
				'contain'=>__( 'Contain', 'arn-smart-site-utilities-for-elementor' ),
			),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--image-with-icon .arnsmesu-feature-block__media--image img'=>'object-fit: {{VALUE}};' ),
		) );
		$this->add_control( 'image_with_icon_position', array(
			'label'=>__( 'Image position', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SELECT,
			'default'=>'center center',
			'options'=>array(
				'center center'=>__( 'Center', 'arn-smart-site-utilities-for-elementor' ),
				'center top'=>__( 'Top', 'arn-smart-site-utilities-for-elementor' ),
				'center bottom'=>__( 'Bottom', 'arn-smart-site-utilities-for-elementor' ),
				'left center'=>__( 'Left', 'arn-smart-site-utilities-for-elementor' ),
				'right center'=>__( 'Right', 'arn-smart-site-utilities-for-elementor' ),
			),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--image-with-icon .arnsmesu-feature-block__media--image img'=>'object-position: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'image_with_icon_icon_box_size', array(
			'label'=>__( 'Icon box size', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>24, 'max'=>180 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>58 ),
			'tablet_default'=>array( 'unit'=>'px', 'size'=>54 ),
			'mobile_default'=>array( 'unit'=>'px', 'size'=>50 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--image-with-icon .arnsmesu-feature-block__media--icon'=>'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; flex-basis: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_control( 'image_with_icon_icon_background', array(
			'label'=>__( 'Icon background', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::COLOR,
			'default'=>'rgba(0,0,0,0)',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--image-with-icon .arnsmesu-feature-block__media--icon'=>'background-color: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'image_with_icon_content_padding', array(
			'label'=>__( 'Content padding', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::DIMENSIONS,
			'size_units'=>array( 'px', '%' ),
			'default'=>array( 'top'=>24, 'right'=>24, 'bottom'=>26, 'left'=>24, 'unit'=>'px', 'isLinked'=>false ),
			'tablet_default'=>array( 'top'=>22, 'right'=>22, 'bottom'=>24, 'left'=>22, 'unit'=>'px', 'isLinked'=>false ),
			'mobile_default'=>array( 'top'=>20, 'right'=>18, 'bottom'=>22, 'left'=>18, 'unit'=>'px', 'isLinked'=>false ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--image-with-icon .arnsmesu-feature-block__body'=>'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'image_with_icon_gap', array(
			'label'=>__( 'Icon and text gap', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>0, 'max'=>80 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>18 ),
			'tablet_default'=>array( 'unit'=>'px', 'size'=>16 ),
			'mobile_default'=>array( 'unit'=>'px', 'size'=>14 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--image-with-icon .arnsmesu-feature-block__body'=>'gap: {{SIZE}}{{UNIT}};' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'image_card_style', array(
			'label'=>__( 'Image Card', 'arn-smart-site-utilities-for-elementor' ),
			'tab'=>\Elementor\Controls_Manager::TAB_STYLE,
			'condition'=>array( 'layout'=>'image-card' ),
		) );
		$this->add_responsive_control( 'image_card_ratio', array(
			'label'=>__( 'Image ratio', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SELECT,
			'default'=>'16 / 10',
			'options'=>array(
				'21 / 9'=>__( 'Wide (21:9)', 'arn-smart-site-utilities-for-elementor' ),
				'16 / 9'=>__( 'Landscape (16:9)', 'arn-smart-site-utilities-for-elementor' ),
				'16 / 10'=>__( 'Landscape (16:10)', 'arn-smart-site-utilities-for-elementor' ),
				'4 / 3'=>__( 'Standard (4:3)', 'arn-smart-site-utilities-for-elementor' ),
				'1 / 1'=>__( 'Square (1:1)', 'arn-smart-site-utilities-for-elementor' ),
			),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--image-card .arnsmesu-feature-block__image-wrap'=>'aspect-ratio: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'image_card_content_padding', array(
			'label'=>__( 'Content padding', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::DIMENSIONS,
			'size_units'=>array( 'px','%' ),
			'default'=>array( 'top'=>22, 'right'=>0, 'bottom'=>0, 'left'=>0, 'unit'=>'px', 'isLinked'=>false ),
			'tablet_default'=>array( 'top'=>20, 'right'=>0, 'bottom'=>0, 'left'=>0, 'unit'=>'px', 'isLinked'=>false ),
			'mobile_default'=>array( 'top'=>18, 'right'=>0, 'bottom'=>0, 'left'=>0, 'unit'=>'px', 'isLinked'=>false ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--image-card .arnsmesu-feature-block__content'=>'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'number_style', array( 'label'=>__( 'Number / Label', 'arn-smart-site-utilities-for-elementor' ), 'tab'=>\Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'number_color', array(
			'label'=>__( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR, 'default'=>'#ff5a1f',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__number'=>'color: {{VALUE}};' ),
		) );
		$this->add_control( 'badge_background', array(
			'label'=>__( 'Card badge background', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR, 'default'=>'#ff2d12',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--cards .arnsmesu-feature-block__number'=>'background-color: {{VALUE}};' ),
		) );
		$this->add_control( 'badge_color', array(
			'label'=>__( 'Card badge color', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR, 'default'=>'#ffffff',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block--cards .arnsmesu-feature-block__number'=>'color: {{VALUE}};' ),
		) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name'=>'number_typography', 'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__number' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'process_style', array(
			'label'=>__( 'Process / Timeline', 'arn-smart-site-utilities-for-elementor' ),
			'tab'=>\Elementor\Controls_Manager::TAB_STYLE,
			'condition'=>array(
				'layout'=>array( 'compact-process', 'timeline-process' ),
			),
		) );
		$this->add_control( 'connector_color', array(
			'label'=>__( 'Connector color', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::COLOR,
			'default'=>'#d8d8d8',
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block'=>'--arnsmesu-process-connector-color: {{VALUE}};',
			),
		) );
		$this->add_responsive_control( 'connector_thickness', array(
			'label'=>__( 'Connector thickness', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>1, 'max'=>10 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>2 ),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block'=>'--arnsmesu-process-connector-width: {{SIZE}}{{UNIT}};',
			),
		) );
		$this->add_responsive_control( 'connector_vertical_offset', array(
			'label'=>__( 'Connector vertical offset', 'arn-smart-site-utilities-for-elementor' ),
			'description'=>__( 'Moves horizontal connectors up or down.', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array(
				'px'=>array( 'min'=>-80, 'max'=>80 ),
			),
			'default'=>array(
				'unit'=>'px',
				'size'=>0,
			),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block'=>'--arnsmesu-process-connector-offset-y: {{SIZE}}{{UNIT}};',
			),
		) );

		$this->add_responsive_control( 'process_node_size', array(
			'label'=>__( 'Node size', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>32, 'max'=>140 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>64 ),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block'=>'--arnsmesu-process-node-size: {{SIZE}}{{UNIT}};',
			),
		) );
		$this->add_responsive_control( 'process_node_bottom_spacing', array(
			'label'=>__( 'Icon / node bottom spacing', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>0, 'max'=>120 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>18 ),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block__process-node'=>'margin-bottom: {{SIZE}}{{UNIT}};',
			),
		) );

		$this->end_controls_section();

		$this->start_controls_section( 'title_style', array( 'label'=>__( 'Title', 'arn-smart-site-utilities-for-elementor' ), 'tab'=>\Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'title_color', array(
			'label'=>__( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR, 'default'=>'#2d2d2d',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__title'=>'color: {{VALUE}};', '{{WRAPPER}} .arnsmesu-feature-block__title a'=>'color: {{VALUE}};' ),
		) );
		$this->add_control( 'title_hover_color', array(
			'label'=>__( 'Hover color', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__title a:hover'=>'color: {{VALUE}};', '{{WRAPPER}} .arnsmesu-feature-block__item:hover .arnsmesu-feature-block__title'=>'color: {{VALUE}};', '{{WRAPPER}} .arnsmesu-feature-block__item:hover .arnsmesu-feature-block__title a'=>'color: {{VALUE}};' ),
		) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name'=>'title_typography', 'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__title' ) );
		$this->add_responsive_control( 'title_alignment', array(
			'label'=>__( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::CHOOSE,
			'options'=>array(
				'left'=>array( 'title'=>__( 'Left', 'arn-smart-site-utilities-for-elementor' ), 'icon'=>'eicon-text-align-left' ),
				'center'=>array( 'title'=>__( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon'=>'eicon-text-align-center' ),
				'right'=>array( 'title'=>__( 'Right', 'arn-smart-site-utilities-for-elementor' ), 'icon'=>'eicon-text-align-right' ),
			),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block__title'=>'text-align: {{VALUE}};',
			),
		) );
		$this->add_responsive_control( 'title_bottom_spacing', array(
			'label'=>__( 'Title bottom spacing', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>0, 'max'=>120 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>0 ),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block__title'=>'margin-bottom: {{SIZE}}{{UNIT}};',
			),
		) );

		$this->add_control( 'line_color', array(
			'label'=>__( 'Decorative line color', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR, 'default'=>'#ff5a1f',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__title-line'=>'background-image: repeating-linear-gradient(90deg, {{VALUE}} 0 16px, transparent 16px 28px);' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'description_style', array( 'label'=>__( 'Description', 'arn-smart-site-utilities-for-elementor' ), 'tab'=>\Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'description_color', array(
			'label'=>__( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR, 'default'=>'#777777',
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__description'=>'color: {{VALUE}};' ),
		) );
		$this->add_control( 'description_hover_color', array(
			'label'=>__( 'Card hover color', 'arn-smart-site-utilities-for-elementor' ), 'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__item:hover .arnsmesu-feature-block__description'=>'color: {{VALUE}};' ),
		) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name'=>'description_typography', 'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__description' ) );
		$this->add_responsive_control( 'description_alignment', array(
			'label'=>__( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::CHOOSE,
			'options'=>array(
				'left'=>array( 'title'=>__( 'Left', 'arn-smart-site-utilities-for-elementor' ), 'icon'=>'eicon-text-align-left' ),
				'center'=>array( 'title'=>__( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon'=>'eicon-text-align-center' ),
				'right'=>array( 'title'=>__( 'Right', 'arn-smart-site-utilities-for-elementor' ), 'icon'=>'eicon-text-align-right' ),
			),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block__description'=>'text-align: {{VALUE}};',
			),
		) );

		$this->add_responsive_control( 'description_top_spacing', array(
			'label'=>__( 'Description top spacing', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>0, 'max'=>120 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>0 ),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block__description'=>'margin-top: {{SIZE}}{{UNIT}};',
			),
		) );

		$this->add_responsive_control( 'description_bottom_spacing', array(
			'label'=>__( 'Description bottom spacing', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>0, 'max'=>120 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>0 ),
			'selectors'=>array(
				'{{WRAPPER}} .arnsmesu-feature-block__description'=>'margin-bottom: {{SIZE}}{{UNIT}};',
			),
		) );
		$this->end_controls_section();

		// The meta line of a feature (VDX-F-055): a price or a version under the description.
		$this->start_controls_section( 'meta_style', array( 'label'=>__( 'Meta line', 'arn-smart-site-utilities-for-elementor' ), 'tab'=>\Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'meta_color', array(
			'label'=>__( 'Color', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__meta'=>'color: {{VALUE}};' ),
		) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name'=>'meta_typography', 'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__meta' ) );
		$this->add_responsive_control( 'meta_top_spacing', array(
			'label'=>__( 'Top spacing', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>0, 'max'=>80 ) ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__meta'=>'margin-top: {{SIZE}}{{UNIT}};' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'button_style', array(
			'label'=>__( 'Button', 'arn-smart-site-utilities-for-elementor' ),
			'tab'=>\Elementor\Controls_Manager::TAB_STYLE,
		) );
		$this->add_control( 'button_icon_position', array(
			'label'=>__( 'Icon position', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SELECT,
			'default'=>'after',
			'options'=>array( 'before'=>__( 'Before', 'arn-smart-site-utilities-for-elementor' ), 'after'=>__( 'After', 'arn-smart-site-utilities-for-elementor' ) ),
		) );
		$this->add_responsive_control( 'button_icon_size', array(
			'label'=>__( 'Icon size', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>8, 'max'=>80 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>16 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button-icon'=>'font-size: {{SIZE}}{{UNIT}};', '{{WRAPPER}} .arnsmesu-feature-block__button-icon svg'=>'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'button_icon_gap', array(
			'label'=>__( 'Icon gap', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>0, 'max'=>60 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>9 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button'=>'gap: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'button_alignment', array(
			'label'=>__( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::CHOOSE,
			'options'=>array(
				'flex-start'=>array( 'title'=>__( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon'=>self::inline_side_icon( 'eicon-h-align-', 'start' ) ),
				'center'=>array( 'title'=>__( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon'=>'eicon-h-align-center' ),
				'flex-end'=>array( 'title'=>__( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon'=>self::inline_side_icon( 'eicon-h-align-', 'end' ) ),
			),
			'description'=>__( 'Empty: the button follows the content alignment (centered on Centered Cards and process steps).', 'arn-smart-site-utilities-for-elementor' ),
			// No default: a fixed "Start" pushed the button aside on centered cards. Saved values keep their names; the wrapper aligns its inline button.
			'selectors_dictionary'=>array( 'flex-start'=>'start', 'center'=>'center', 'flex-end'=>'end' ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button-wrap'=>'text-align: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'button_width', array(
			'label'=>__( 'Width', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px', '%' ),
			'range'=>array(
				'px'=>array( 'min'=>40, 'max'=>600 ),
				'%'=>array( 'min'=>1, 'max'=>100 ),
			),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button'=>'width: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'button_padding', array(
			'label'=>__( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::DIMENSIONS,
			'size_units'=>array( 'px', 'em', '%' ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button'=>'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'button_top_spacing', array(
			'label'=>__( 'Top spacing', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::SLIDER,
			'size_units'=>array( 'px' ),
			'range'=>array( 'px'=>array( 'min'=>0, 'max'=>120 ) ),
			'default'=>array( 'unit'=>'px', 'size'=>22 ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button-wrap'=>'padding-top: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'button_radius', array(
			'label'=>__( 'Border radius', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::DIMENSIONS,
			'size_units'=>array( 'px', '%' ),
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button'=>'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array(
			'name'=>'button_typography',
			'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__button',
		) );
		$this->start_controls_tabs( 'button_color_tabs' );
		$this->start_controls_tab( 'button_normal_tab', array( 'label'=>__( 'Normal', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'button_text_color', array(
			'label'=>__( 'Text color', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button'=>'color: {{VALUE}};' ),
		) );
		$this->add_control( 'button_background_color', array(
			'label'=>__( 'Background', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button'=>'background-color: {{VALUE}};' ),
			// A filled button takes a feature's accent as its fill, a text button as its text (VDX-F-055).
			'render_type'=>'template',
		) );
		$this->end_controls_tab();
		$this->start_controls_tab( 'button_hover_tab', array( 'label'=>__( 'Hover', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'button_hover_text_color', array(
			'label'=>__( 'Text color', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button:hover'=>'color: {{VALUE}};' ),
		) );
		$this->add_control( 'button_hover_background_color', array(
			'label'=>__( 'Background', 'arn-smart-site-utilities-for-elementor' ),
			'type'=>\Elementor\Controls_Manager::COLOR,
			'selectors'=>array( '{{WRAPPER}} .arnsmesu-feature-block__button:hover'=>'background-color: {{VALUE}};' ),
		) );
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array(
			'name'=>'button_border',
			'selector'=>'{{WRAPPER}} .arnsmesu-feature-block__button',
		) );
		$this->end_controls_section();
	}

	private function has_media( $item, $settings ) {
		if ( 'image' === $settings['media_type'] ) {
			return ! empty( $item['image']['url'] );
		}

		return ! empty( $item['icon']['value'] );
	}

	private function render_media( $item, $settings, $modifier = '' ) {
		if ( ! $this->has_media( $item, $settings ) ) {
			return;
		}

		$media_classes = array( 'arnsmesu-feature-block__media' );
		if ( '' !== $modifier ) {
			$media_classes[] = 'arnsmesu-feature-block__media--' . sanitize_html_class( $modifier );
		}

		echo '<div class="' . esc_attr( implode( ' ', $media_classes ) ) . '">';
		if ( 'image' === $settings['media_type'] && ! empty( $item['image']['url'] ) ) {
			$alt = '';
			if ( ! empty( $item['image']['id'] ) ) {
				$alt = (string) get_post_meta( (int) $item['image']['id'], '_wp_attachment_image_alt', true );
			}
			if ( '' === trim( $alt ) && ! empty( $item['title'] ) ) {
				$alt = wp_strip_all_tags( $item['title'] );
			}
			echo '<img src="' . esc_url( $item['image']['url'] ) . '"' . ARNSMESU_Image_Loading::size_attributes( $item['image'], 'full', 'lazy' ) . ' alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Whole numbers.
		} elseif ( ! empty( $item['icon']['value'] ) ) {
			\Elementor\Icons_Manager::render_icon( $item['icon'], array( 'aria-hidden' => 'true' ) );
		}
		echo '</div>';
	}

	private function get_link_attributes( $link ) {
		$attributes = '';
		$rel = array();

		if ( ! empty( $link['is_external'] ) ) {
			$attributes .= ' target="_blank"';
			$rel[] = 'noopener';
		}
		if ( ! empty( $link['nofollow'] ) ) {
			$rel[] = 'nofollow';
		}
		if ( ! empty( $rel ) ) {
			$attributes .= ' rel="' . esc_attr( implode( ' ', array_unique( $rel ) ) ) . '"';
		}

		return $attributes . $this->link_custom_attributes( $link );
	}

	private function format_multiline_title( $title ) {
		$title = preg_replace( '/<br\s*\/?\s*>/i', "\n", (string) $title );
		$title = str_replace( array( "\r\n", "\r" ), "\n", $title );

		return nl2br( esc_html( $title ), false );
	}

	private function render_text( $item, $settings ) {
		if ( ! empty( $item['title'] ) ) {
			$title = $this->format_multiline_title( $item['title'] );
			$line = 'yes' === ( $settings['show_line'] ?? '' ) ? '<div class="arnsmesu-feature-block__title-line" aria-hidden="true"></div>' : '';
			if ( $line && 'before' === ( $settings['line_position'] ?? 'after' ) ) {
				echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
			}
			$title_tag = $this->item_title_tag( $settings, 'title_tag', 'div' );
			echo '<' . esc_attr( $title_tag ) . ' class="arnsmesu-feature-block__title">';
			if ( ! empty( $item['link']['url'] ) && 'yes' !== $settings['whole_card_link'] ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Link attributes are escaped by the helper; title is escaped by format_multiline_title().
				echo '<a href="' . esc_url( $item['link']['url'] ) . '"' . $this->get_link_attributes( $item['link'] ) . '>' . $title . '</a>';
			} else {
				echo $title; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by format_multiline_title().
			}
			echo '</' . esc_attr( $title_tag ) . '>';
			if ( $line && 'after' === ( $settings['line_position'] ?? 'after' ) ) {
				echo $line; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup.
			}
		}
		if ( ! empty( $item['description'] ) ) {
			echo '<div class="arnsmesu-feature-block__description">' . wp_kses_post( nl2br( esc_html( $item['description'] ) ) ) . '</div>';
		}
		if ( '' !== trim( (string) ( $item['meta_line'] ?? '' ) ) ) {
			echo '<div class="arnsmesu-feature-block__meta">' . esc_html( $item['meta_line'] ) . '</div>';
		}
		$show_button = 'yes' === ( $settings['show_button'] ?? '' ) && 'yes' !== ( $settings['whole_card_link'] ?? '' );
		if ( $show_button && ! empty( $item['link']['url'] ) ) {
			$label = ! empty( $item['button_label'] ) ? $item['button_label'] : __( 'Learn More', 'arn-smart-site-utilities-for-elementor' );
			$icon = '';
			if ( ! empty( $item['button_icon']['value'] ) ) {
				ob_start();
				\Elementor\Icons_Manager::render_icon( $item['button_icon'], array( 'aria-hidden' => 'true' ) );
				$icon = '<span class="arnsmesu-feature-block__button-icon">' . ob_get_clean() . '</span>';
			}
			$icon_before = 'before' === ( $settings['button_icon_position'] ?? 'after' );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Link attributes are escaped by the helper and icon markup is rendered by Elementor.
			echo '<div class="arnsmesu-feature-block__button-wrap"><a class="arnsmesu-feature-block__button" href="' . esc_url( $item['link']['url'] ) . '"' . $this->get_link_attributes( $item['link'] ) . '>' . ( $icon_before ? $icon : '' ) . '<span class="arnsmesu-feature-block__button-label">' . esc_html( $label ) . '</span>' . ( $icon_before ? '' : $icon ) . '</a></div>';
		}
	}

	/**
	 * Inline custom properties of the grid.
	 *
	 * --arnsmesu-feature-count lets the stylesheet drop the columns no feature
	 * fills. One column on desktop with no column count saved for any other
	 * screen is one column everywhere: the tablet default (2) used to halve a
	 * single-column block on tablets.
	 *
	 * @param array $settings   Widget settings.
	 * @param int   $item_count Number of features.
	 * @return string
	 */
	private function grid_style( array $settings, $item_count ) {
		$style = '--arnsmesu-feature-count: ' . max( 1, (int) $item_count ) . ';';
		if ( '1' !== (string) ( $settings['columns'] ?? '' ) ) {
			return $style;
		}
		foreach ( (array) $this->get_data( 'settings' ) as $key => $value ) {
			if ( 0 === strpos( (string) $key, 'columns_' ) && '' !== (string) $value ) {
				return $style;
			}
		}
		return $style . ' --arnsmesu-feature-columns: 1;';
	}

	/**
	 * Whether a color setting is set, as a color or as a global color of the kit.
	 *
	 * @param array  $settings Widget settings or the settings of one feature.
	 * @param string $key      Color control.
	 * @return bool
	 */
	private function has_color( array $settings, $key ) {
		return ! empty( $settings[ $key ] ) || ! empty( $settings['__globals__'][ $key ] );
	}

	/**
	 * Whether a feature of the list has its own accent color (VDX-F-055).
	 *
	 * @param array $items Features.
	 * @return bool
	 */
	private function has_accent( array $items ) {
		foreach ( $items as $item ) {
			if ( is_array( $item ) && $this->has_color( $item, 'accent_color' ) ) {
				return true;
			}
		}
		return false;
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if ( empty( $s['items'] ) ) { return; }

		$media_shape = ! empty( $s['media_shape'] ) ? $s['media_shape'] : 'default';
		$classes = array(
			'arnsmesu-feature-block',
			'arnsmesu-feature-block--' . sanitize_html_class( $s['layout'] ),
			'arnsmesu-feature-block--media-shape-' . sanitize_html_class( $media_shape ),
		);
		if ( 'yes' === $s['hover_lift'] ) { $classes[] = 'arnsmesu-feature-block--hover-lift'; }
		if ( ! isset( $s['equal_height'] ) || 'yes' === $s['equal_height'] ) { $classes[] = 'arnsmesu-feature-block--equal-height'; }
		// With a feature accent, a filled button takes it as its fill and a text button as its text (accent_color).
		if ( $this->has_accent( $s['items'] ) && $this->has_color( $s, 'button_background_color' ) ) {
			$classes[] = 'arnsmesu-feature-block--button-filled';
		}
		if ( in_array( $s['layout'], array( 'compact-process', 'timeline-process' ), true ) ) {
			$classes[] = 'arnsmesu-feature-block--process-size-' . sanitize_html_class( $s['process_card_size'] );
			$classes[] = 'arnsmesu-feature-block--connector-' . sanitize_html_class( $s['process_connector'] );
			$classes[] = 'arnsmesu-feature-block--node-' . sanitize_html_class( $s['process_node_shape'] );
		}
		if ( 'timeline-process' === $s['layout'] ) {
			$classes[] = 'arnsmesu-feature-block--timeline-' . sanitize_html_class( $s['process_direction'] );
		}
		$item_count = count( $s['items'] );
		$this->add_render_attribute( 'wrapper', 'class', $classes );
		$this->add_render_attribute( 'wrapper', 'style', $this->grid_style( $s, $item_count ) );

		// Horizontal process connectors need the position of each item to skip the end of a row.
		$numbered = 'compact-process' === $s['layout'] || ( 'timeline-process' === $s['layout'] && 'horizontal' === $s['process_direction'] );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes.
		echo '<div ' . $this->get_render_attribute_string( 'wrapper' ) . '>';
		foreach ( $s['items'] as $index => $item ) {
			$linked = 'yes' === $s['whole_card_link'] && ! empty( $item['link']['url'] );
			$item_classes = array( 'arnsmesu-feature-block__item' );
			// Only a feature with an accent needs its repeater class ({{CURRENT_ITEM}} of accent_color).
			if ( $this->has_color( $item, 'accent_color' ) && ! empty( $item['_id'] ) ) { $item_classes[] = 'elementor-repeater-item-' . sanitize_html_class( $item['_id'] ); }
			if ( $index === $item_count - 1 ) { $item_classes[] = 'is-last'; }
			$item_style = $numbered ? ' style="--arnsmesu-feature-index: ' . ( (int) $index + 1 ) . ';"' : '';

			if ( $linked ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Link attributes are escaped by the helper; the style holds an integer.
				echo '<a class="' . esc_attr( implode( ' ', $item_classes ) ) . '"' . $item_style . ' href="' . esc_url( $item['link']['url'] ) . '"' . $this->get_link_attributes( $item['link'] ) . '>';
			} else {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The style holds an integer.
				echo '<div class="' . esc_attr( implode( ' ', $item_classes ) ) . '"' . $item_style . '>';
			}

			$layout = $s['layout'];
			if ( 'classic' === $layout ) {
				echo '<div class="arnsmesu-feature-block__classic-marker">';
				if ( 'yes' === $s['show_number'] && ! empty( $item['number'] ) ) { echo '<div class="arnsmesu-feature-block__number">' . esc_html( $item['number'] ) . '</div>'; }
				$this->render_media( $item, $s );
				echo '</div><div class="arnsmesu-feature-block__content">';
				$this->render_text( $item, $s );
				echo '</div>';
			} elseif ( in_array( $layout, array( 'cards', 'service', 'feature-grid' ), true ) ) {
				echo '<div class="arnsmesu-feature-block__top">';
				$this->render_media( $item, $s );
				if ( 'yes' === $s['show_number'] && ! empty( $item['number'] ) ) { echo '<div class="arnsmesu-feature-block__number"><span>' . esc_html( $item['number'] ) . '</span></div>'; }
				echo '</div><div class="arnsmesu-feature-block__content">';
				$this->render_text( $item, $s );
				echo '</div>';
			} elseif ( 'compact-process' === $layout || 'timeline-process' === $layout ) {
				echo '<div class="arnsmesu-feature-block__process-node">';
				if ( 'yes' === $s['show_number'] && ! empty( $item['number'] ) ) {
					echo '<div class="arnsmesu-feature-block__number">' . esc_html( $item['number'] ) . '</div>';
				}
				$this->render_media( $item, $s );
				echo '</div>';
				echo '<div class="arnsmesu-feature-block__content">';
				$this->render_text( $item, $s );
				echo '</div>';
			} elseif ( 'image-with-icon' === $layout ) {
				$image_settings = array_merge( $s, array( 'media_type' => 'image' ) );
				if ( $this->has_media( $item, $image_settings ) ) {
					echo '<div class="arnsmesu-feature-block__image-wrap">';
					$this->render_media( $item, $image_settings, 'image' );
					echo '</div>';
				}
				echo '<div class="arnsmesu-feature-block__body">';
				$this->render_media( $item, array_merge( $s, array( 'media_type' => 'icon' ) ), 'icon' );
				echo '<div class="arnsmesu-feature-block__content">';
				$this->render_text( $item, array_merge( $s, array( 'show_line' => '' ) ) );
				echo '</div></div>';
			} elseif ( 'image-card' === $layout ) {
				echo '<div class="arnsmesu-feature-block__image-wrap">';
				$this->render_media( $item, array_merge( $s, array( 'media_type' => 'image' ) ) );
				if ( 'yes' === $s['show_number'] && ! empty( $item['number'] ) ) { echo '<div class="arnsmesu-feature-block__number">' . esc_html( $item['number'] ) . '</div>'; }
				echo '</div><div class="arnsmesu-feature-block__content">';
				$this->render_text( $item, $s );
				echo '</div>';
			} else {
				if ( 'yes' === $s['show_number'] && ! empty( $item['number'] ) ) { echo '<div class="arnsmesu-feature-block__number">' . esc_html( $item['number'] ) . '</div>'; }
				$this->render_media( $item, $s );
				echo '<div class="arnsmesu-feature-block__content">';
				$this->render_text( $item, $s );
				echo '</div>';
			}

			echo $linked ? '</a>' : '</div>';
		}
		echo '</div>';
	}
}
