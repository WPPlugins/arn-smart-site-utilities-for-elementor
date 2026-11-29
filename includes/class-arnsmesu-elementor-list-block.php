<?php
/**
 * ARN Smart List Block Elementor widget.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_List_Block extends ARNSMESU_Elementor_Widget_Base {

	public function get_style_depends() {
		return array_merge( array( 'arnsmesu-content' ), ARNSMESU_Icon_Library::style_handles() );
	}

	public function get_name() {
		return 'arnsmesu-list-block';
	}

	public function get_title() {
		return __( 'ARN List Block', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-editor-list-ul';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'list', 'features', 'checklist', 'steps', 'services', 'items', 'arn' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => __( 'List Content', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$this->add_control(
			'content_source',
			array(
				'label'   => __( 'Content source', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'items',
				'options' => array(
					'items' => __( 'Add items individually', 'arn-smart-site-utilities-for-elementor' ),
					'bulk'  => __( 'Paste as a block', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'icon',
			array(
				'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			)
		);

		$repeater->add_control(
			'marker_image',
			array(
				'label' => __( 'Marker image', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			),
		);

		$repeater->add_control(
			'marker_text',
			array(
				'label'       => __( 'Custom marker', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => '01',
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'       => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'default'     => __( 'List item', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'description',
			array(
				'label'       => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 3,
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'       => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://',
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => __( 'List items', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ title || "Item" }}}',
				'default'     => array(
					array(
						'title'       => __( 'Fire protection systems', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __( 'Professional planning and implementation.', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'title'       => __( 'Risk assessment', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __( 'Detailed inspection and compliance review.', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'title'       => __( 'Maintenance support', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __( 'Scheduled service and ongoing technical support.', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'condition' => array(
					'content_source' => 'items',
				),
			)
		);

		$this->add_control(
			'bulk_items',
			array(
				'label'       => __( 'Bulk list', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 12,
				// A placeholder, not a default: Elementor would save the example list with every List Block.
				'placeholder' => __( "Fire protection systems | Professional planning and implementation.\nRisk assessment | Detailed inspection and compliance review.\nMaintenance support | Scheduled service and ongoing technical support.", 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'One item per line. Use: Title | Description | Link. Description and link are optional.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array(
					'content_source' => 'bulk',
				),
			)
		);

		$this->add_item_title_tag_control( 'title_tag', __( 'Item Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ), 'div' );
		$this->end_controls_section();

		$this->start_controls_section(
			'marker_section',
			array(
				'label' => __( 'Marker', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$this->add_control(
			'marker_type',
			array(
				'label'   => __( 'Marker type', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'icon',
				'options' => array(
					'icon'   => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
					'image'  => __( 'Image', 'arn-smart-site-utilities-for-elementor' ),
					'number' => __( 'Automatic number', 'arn-smart-site-utilities-for-elementor' ),
					'text'   => __( 'Custom text', 'arn-smart-site-utilities-for-elementor' ),
					'none'   => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'default_marker_image',
			array(
				'label'     => __( 'Default marker image', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::MEDIA,
				'condition' => array(
					'marker_type' => 'image',
				),
			),
		);

		$this->add_control(
			'default_icon',
			array(
				'label'   => __( 'Default icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::ICONS,
				'default' => array(
					'value'   => 'fas fa-check',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'marker_type' => 'icon',
				),
			)
		);

		$this->add_control(
			'default_marker_text',
			array(
				'label'       => __( 'Default marker text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '✓',
				'condition'   => array(
					'marker_type' => 'text',
				),
			)
		);

		$this->add_control(
			'number_format',
			array(
				'label'   => __( 'Number format', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'leading',
				'options' => array(
					'plain'   => '1',
					'leading' => '01',
				),
				'condition' => array(
					'marker_type' => 'number',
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

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Display style', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'simple',
				'options' => array(
					'simple'  => __( 'Simple list', 'arn-smart-site-utilities-for-elementor' ),
					'cards'   => __( 'Cards', 'arn-smart-site-utilities-for-elementor' ),
					'divided' => __( 'Divided rows', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'item_direction',
			array(
				'label'          => __( 'Item direction', 'arn-smart-site-utilities-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::SELECT,
				'default'        => 'row',
				'tablet_default' => 'row',
				'mobile_default' => 'row',
				'options'        => array(
					'row'    => __( 'Horizontal', 'arn-smart-site-utilities-for-elementor' ),
					'column' => __( 'Vertical', 'arn-smart-site-utilities-for-elementor' ),
				),
				'selectors'      => array(
					'{{WRAPPER}} .arnsmesu-list-block__item' => 'flex-direction: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_position',
			array(
				'label'   => __( 'Title / icon order', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'start',
				'options' => array(
					'start' => __( 'Icon before title', 'arn-smart-site-utilities-for-elementor' ),
					'end'   => __( 'Icon after title', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'first_line_marker_alignment',
			array(
				'label'        => __( 'Align marker to first title line', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Keeps icons visually aligned with the first line while allowing titles to wrap normally.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'item_vertical_alignment',
			array(
				'label'     => __( 'Manual vertical alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'default'   => 'flex-start',
				'options'   => array(
					'flex-start' => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-v-align-top',
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-v-align-middle',
					),
					'flex-end' => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-v-align-bottom',
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__item' => '--arnsmesu-list-item-align: {{VALUE}}; align-items: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-list-block__marker-anchor' => 'align-self: {{VALUE}};',
				),
				'condition' => array(
					'first_line_marker_alignment!' => 'yes',
				),
			)
		);

		$this->add_control(
			'link_scope',
			array(
				'label'   => __( 'Link applies to', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'title',
				'options' => array(
					'title' => __( 'Title only', 'arn-smart-site-utilities-for-elementor' ),
					'item'  => __( 'Entire item', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_dividers',
			array(
				'label'        => __( 'Show dividers', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'alternating_rows',
			array(
				'label'        => __( 'Alternating rows', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'          => __( 'Columns', 'arn-smart-site-utilities-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::SELECT,
				'default'        => '1',
				'tablet_default' => '1',
				'mobile_default' => '1',
				'options'        => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block' => '--arnsmesu-list-columns: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => __( 'Card spacing (grid gap)', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 100 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 20,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block' => '--arnsmesu-list-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'content_gap',
			array(
				'label'      => __( 'Marker/content gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 80 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 16,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__item' => '--arnsmesu-list-content-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'   => __( 'Content alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::CHOOSE,
				'options' => array(
					'left' => array(
						'title' => __( 'Left', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right' => array(
						'title' => __( 'Right', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__content' => 'text-align: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'item_style_section',
			array(
				'label' => __( 'Item', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'item_background',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__item' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'item_hover_background',
			array(
				'label'     => __( 'Hover background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__item:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'alternate_background',
			array(
				'label'     => __( 'Alternate row background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'condition' => array(
					'alternating_rows' => 'yes',
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block--alternating .arnsmesu-list-block__item:nth-child(even)' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'divider_color',
			array(
				'label'     => __( 'Divider color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'condition' => array(
					'show_dividers' => 'yes',
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block--has-dividers .arnsmesu-list-block__item:not(:last-child)' => 'border-bottom-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'item_padding',
			array(
				'label'      => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top'      => 18,
					'right'    => 18,
					'bottom'   => 18,
					'left'     => 18,
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'item_radius',
			array(
				'label'      => __( 'Border radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-list-block__item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'item_border',
				'selector' => '{{WRAPPER}} .arnsmesu-list-block__item',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'item_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-list-block__item',
			)
		);

		$this->add_control(
			'hover_lift',
			array(
				'label'        => __( 'Lift on hover', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'marker_style_section',
			array(
				'label' => __( 'Marker Style', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'marker_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__marker' => 'color: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-list-block__marker svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_background',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__marker' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_hover_color',
			array(
				'label'     => __( 'Item hover color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__item:hover .arnsmesu-list-block__marker' => 'color: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-list-block__item:hover .arnsmesu-list-block__marker svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_hover_background',
			array(
				'label'     => __( 'Item hover background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__item:hover .arnsmesu-list-block__marker' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'marker_image_fit',
			array(
				'label'     => __( 'Image fit', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => array(
					'cover'   => __( 'Cover', 'arn-smart-site-utilities-for-elementor' ),
					'contain' => __( 'Contain', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array(
					'marker_type' => 'image',
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__marker-image' => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'marker_size',
			array(
				'label'      => __( 'Box size', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 16, 'max' => 100 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 40,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__marker' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; flex-basis: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .arnsmesu-list-block__marker-anchor' => 'width: {{SIZE}}{{UNIT}}; flex-basis: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'marker_icon_size',
			array(
				'label'      => __( 'Icon/text size', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 8, 'max' => 60 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 18,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__marker' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .arnsmesu-list-block__marker svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'marker_radius',
			array(
				'label'      => __( 'Border radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-list-block__marker' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'marker_border',
				'selector' => '{{WRAPPER}} .arnsmesu-list-block__marker',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'title_style_section',
			array(
				'label' => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__title' => 'color: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-list-block__title-link' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'title_hover_color',
			array(
				'label'     => __( 'Hover color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__item:hover .arnsmesu-list-block__title' => 'color: {{VALUE}};',
					'{{WRAPPER}} .arnsmesu-list-block__item:hover .arnsmesu-list-block__title-link' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-list-block__title, {{WRAPPER}} .arnsmesu-list-block__marker-anchor',
					// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor control configuration, not a WordPress query argument.
					'exclude'  => array( 'line_height' ),
			)
		);

		$this->add_responsive_control(
			'title_line_height',
			array(
				'label'      => __( 'Line height', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'em', 'px' ),
				'range'      => array(
					'em' => array(
						'min'  => 1,
						'max'  => 3,
						'step' => 0.05,
					),
					'px' => array(
						'min' => 10,
						'max' => 120,
					),
				),
				'default' => array(
					'unit' => 'em',
					'size' => 1.35,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__title, {{WRAPPER}} .arnsmesu-list-block__marker-anchor' => 'line-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'title_spacing',
			array(
				'label'      => __( 'Bottom spacing', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 60 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 6,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__content--has-description .arnsmesu-list-block__title' => 'margin-bottom: {{SIZE}}{{UNIT}};',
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
					'{{WRAPPER}} .arnsmesu-list-block__description' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'description_hover_color',
			array(
				'label'     => __( 'Item hover color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-list-block__item:hover .arnsmesu-list-block__description' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'description_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-list-block__description',
			)
		);

		$this->end_controls_section();
	}

	private function get_bulk_items( $text ) {
		$items = array();
		$lines = preg_split( '/\r\n|\r|\n/', (string) $text );

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$parts = array_map( 'trim', explode( '|', $line, 3 ) );

			$items[] = array(
				'title'       => isset( $parts[0] ) ? $parts[0] : '',
				'description' => isset( $parts[1] ) ? $parts[1] : '',
				'link'        => array(
					'url' => isset( $parts[2] ) ? $parts[2] : '',
				),
				'icon'        => array(),
				'marker_image' => array(),
				'marker_text' => '',
			);
		}

		return $items;
	}

	private function render_marker( $item, $settings, $index ) {
		$type = $settings['marker_type'];

		if ( 'none' === $type ) {
			return;
		}

		$has_marker = true;
		if ( 'image' === $type ) {
			$image = ! empty( $item['marker_image']['url'] ) ? $item['marker_image'] : $settings['default_marker_image'];
			$has_marker = ! empty( $image['url'] );
		} elseif ( 'icon' === $type ) {
			$icon = ! empty( $item['icon']['value'] ) ? $item['icon'] : $settings['default_icon'];
			$has_marker = ! empty( $icon['value'] );
		}

		if ( ! $has_marker ) {
			return;
		}

		echo '<div class="arnsmesu-list-block__marker-anchor" aria-hidden="true"><div class="arnsmesu-list-block__marker">';

		if ( 'number' === $type ) {
			$number = $index + 1;
			echo esc_html( 'leading' === $settings['number_format'] ? str_pad( (string) $number, 2, '0', STR_PAD_LEFT ) : $number );
		} elseif ( 'text' === $type ) {
			$text = ! empty( $item['marker_text'] ) ? $item['marker_text'] : $settings['default_marker_text'];
			echo esc_html( $text );
		} elseif ( 'image' === $type ) {
			$image = ! empty( $item['marker_image']['url'] ) ? $item['marker_image'] : $settings['default_marker_image'];
			$image_id = ! empty( $image['id'] ) ? absint( $image['id'] ) : 0;

			if ( $image_id ) {
				echo wp_get_attachment_image( $image_id, 'thumbnail', false, array( 'class' => 'arnsmesu-list-block__marker-image', 'alt' => '' ) );
			} else {
				echo '<img class="arnsmesu-list-block__marker-image" src="' . esc_url( $image['url'] ) . '"' . ARNSMESU_Image_Loading::size_attributes( $image, 'full', 'lazy' ) . ' alt="" loading="lazy">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Whole numbers.
			}
		} else {
			$icon = ! empty( $item['icon']['value'] ) ? $item['icon'] : $settings['default_icon'];

			if ( ! empty( $icon['value'] ) ) {
				\Elementor\Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) );
			}
		}

		echo '</div></div>';
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		$items = 'bulk' === $s['content_source'] ? $this->get_bulk_items( $s['bulk_items'] ) : $s['items'];

		if ( empty( $items ) ) {
			return;
		}

		$classes = array(
			'arnsmesu-list-block',
			'arnsmesu-list-block--' . sanitize_html_class( $s['layout'] ),
		);

		if ( 'yes' === $s['hover_lift'] ) {
			$classes[] = 'arnsmesu-list-block--hover-lift';
		}
		if ( 'yes' === $s['alternating_rows'] ) {
			$classes[] = 'arnsmesu-list-block--alternating';
		}
		if ( 'yes' === $s['show_dividers'] || 'divided' === $s['layout'] ) {
			$classes[] = 'arnsmesu-list-block--has-dividers';
		}
		if ( 'end' === $s['marker_position'] ) {
			$classes[] = 'arnsmesu-list-block--marker-end';
		}
		if ( 'yes' === ( $s['first_line_marker_alignment'] ?? 'yes' ) ) {
			$classes[] = 'arnsmesu-list-block--first-line-markers';
		}

		$this->add_render_attribute( 'wrapper', 'class', $classes );
		?>
		<div <?php echo $this->get_render_attribute_string( 'wrapper' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes. ?>>
			<?php foreach ( $items as $index => $item ) :
				$item_title = trim( (string) ( $item['title'] ?? '' ) );
				$item_description = trim( (string) ( $item['description'] ?? '' ) );
				$link_url = ! empty( $item['link']['url'] ) ? $item['link']['url'] : '';
				$is_item_link = 'item' === $s['link_scope'] && $link_url;
				$item_tag = $is_item_link ? 'a' : 'div';
				$link_attributes = '';
				if ( $is_item_link ) {
					$rel = array();
					if ( ! empty( $item['link']['nofollow'] ) ) {
						$rel[] = 'nofollow';
					}
					if ( ! empty( $item['link']['is_external'] ) ) {
						$rel[] = 'noopener';
					}
					$link_attributes = ' href="' . esc_url( $link_url ) . '"';
					$link_attributes .= ! empty( $item['link']['is_external'] ) ? ' target="_blank"' : '';
					$link_attributes .= $rel ? ' rel="' . esc_attr( implode( ' ', array_unique( $rel ) ) ) . '"' : '';
					$link_attributes .= $this->link_custom_attributes( $item['link'] );
				}
			?>
				<<?php echo esc_attr( $item_tag ); ?> class="arnsmesu-list-block__item"<?php echo $link_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above from esc_url()/esc_attr()-wrapped pieces and static strings only. ?>>
					<?php $this->render_marker( $item, $s, $index ); ?>

					<div class="arnsmesu-list-block__content<?php echo '' !== $item_description ? ' arnsmesu-list-block__content--has-description' : ''; ?>">
						<?php if ( '' !== $item_title ) : ?>
							<?php $title_tag = $this->item_title_tag( $s, 'title_tag', 'div' ); ?><<?php echo esc_attr( $title_tag ); ?> class="arnsmesu-list-block__title">
								<?php if ( $link_url && ! $is_item_link ) : ?>
									<a
										class="arnsmesu-list-block__title-link"
										href="<?php echo esc_url( $item['link']['url'] ); ?>"
										<?php echo ! empty( $item['link']['is_external'] ) ? ' target="_blank"' : ''; ?>
										<?php
										$rel = array();
										if ( ! empty( $item['link']['nofollow'] ) ) {
											$rel[] = 'nofollow';
										}
										if ( ! empty( $item['link']['is_external'] ) ) {
											$rel[] = 'noopener';
										}
										echo $rel ? ' rel="' . esc_attr( implode( ' ', array_unique( $rel ) ) ) . '"' : '';
										echo $this->link_custom_attributes( $item['link'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- link_custom_attributes() escapes every name and value.
										?>
									><?php echo esc_html( $item_title ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $item_title ); ?>
								<?php endif; ?>
							</<?php echo esc_attr( $title_tag ); ?>>
						<?php endif; ?>

						<?php if ( '' !== $item_description ) : ?>
							<div class="arnsmesu-list-block__description"><?php echo wp_kses_post( nl2br( esc_html( $item_description ) ) ); ?></div>
						<?php endif; ?>
					</div>
				</<?php echo esc_attr( $item_tag ); ?>>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
