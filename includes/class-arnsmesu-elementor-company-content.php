<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class ARNSMESU_Elementor_Smart_Text_Editor extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-smart-text-editor'; }
	public function get_title() { return __( 'ARN Smart Text Editor', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-text-area'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_keywords() { return array( 'text', 'editor', 'shortcode', 'company', 'legal', 'contract', 'arn' ); }
	public function get_style_depends() { return array( 'arnsmesu-company-content' ); }

	protected function register_controls() {
		$this->start_controls_section( 'content_section', array( 'label' => __( 'Content', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'content', array(
			'label' => __( 'Text', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::WYSIWYG,
			'default' => '<p>' . esc_html__( 'Write your content, then use Add Shortcode to insert centrally managed values.', 'arn-smart-site-utilities-for-elementor' ) . '</p>',
		) );
		$this->add_control( 'shortcode_note', array(
			'type' => \Elementor\Controls_Manager::RAW_HTML,
			'raw' => __( 'Use the Add Shortcode button above the editor to insert a value at the cursor position.', 'arn-smart-site-utilities-for-elementor' ),
			'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_text', array( 'label' => __( 'Text', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'text_color', array( 'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-smart-text' => 'color: {{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'typography', 'selector' => '{{WRAPPER}} .arnsmesu-smart-text' ) );
		$this->add_responsive_control( 'alignment', array( 'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE, 'options' => array( 'left' => array( 'title' => __( 'Left', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-left' ), 'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ), 'right' => array( 'title' => __( 'Right', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-right' ), 'justify' => array( 'title' => __( 'Justify', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-justify' ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-smart-text' => 'text-align: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'paragraph_gap', array( 'label' => __( 'Paragraph Gap', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'size_units' => array( 'px', 'em', 'rem' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-smart-text > * + *' => 'margin-block-start: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_control( 'link_color', array( 'label' => __( 'Link Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-smart-text a' => 'color: {{VALUE}};' ) ) );
		$this->add_control( 'link_hover_color', array( 'label' => __( 'Link Hover Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-smart-text a:hover, {{WRAPPER}} .arnsmesu-smart-text a:focus-visible' => 'color: {{VALUE}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_box', array( 'label' => __( 'Container', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_group_control( \Elementor\Group_Control_Background::get_type(), array( 'name' => 'background', 'selector' => '{{WRAPPER}} .arnsmesu-smart-text' ) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name' => 'border', 'selector' => '{{WRAPPER}} .arnsmesu-smart-text' ) );
		$this->add_responsive_control( 'padding', array( 'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em', 'rem', '%' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-smart-text' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'border_radius', array( 'label' => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', '%' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-smart-text' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		echo '<div class="arnsmesu-smart-text">' . wp_kses_post( do_shortcode( (string) $settings['content'] ) ) . '</div>';
	}
}

final class ARNSMESU_Elementor_Company_Information extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-company-information'; }
	public function get_title() { return __( 'ARN Company Information', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-site-identity'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_keywords() { return array( 'company', 'contact', 'address', 'phone', 'legal', 'social', 'information', 'arn' ); }
	public function get_style_depends() { return array( 'arnsmesu-company-content' ); }

	protected function register_controls() {
		$this->start_controls_section( 'content_section', array( 'label' => __( 'Company Information', 'arn-smart-site-utilities-for-elementor' ) ) );
		$repeater = new \Elementor\Repeater();
		$repeater->add_control( 'enabled', array( 'label' => __( 'Show Item', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$repeater->add_control( 'field', array( 'label' => __( 'Company Field', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => ARNSMESU_Global_Company_Information::field_labels(), 'default' => 'company_name' ) );
		$repeater->add_control( 'label_mode', array( 'label' => __( 'Label', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => array( 'default' => __( 'Default Label', 'arn-smart-site-utilities-for-elementor' ), 'custom' => __( 'Custom Label', 'arn-smart-site-utilities-for-elementor' ), 'none' => __( 'No Label', 'arn-smart-site-utilities-for-elementor' ) ), 'default' => 'default' ) );
		$repeater->add_control( 'custom_label', array( 'label' => __( 'Custom Label', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'condition' => array( 'label_mode' => 'custom' ) ) );
		$repeater->add_control( 'display', array( 'label' => __( 'Value Output', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => array( 'auto' => __( 'Automatic', 'arn-smart-site-utilities-for-elementor' ), 'text' => __( 'Plain Text', 'arn-smart-site-utilities-for-elementor' ), 'link' => __( 'Clickable Link', 'arn-smart-site-utilities-for-elementor' ) ), 'default' => 'auto' ) );
		$repeater->add_control( 'new_tab', array( 'label' => __( 'Open in New Tab', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'condition' => array( 'display!' => 'text' ) ) );
		$repeater->add_control( 'icon', array( 'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::ICONS ) );
		$repeater->add_control( 'fallback', array( 'label' => __( 'Fallback Value', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT ) );
		$this->add_control( 'items', array(
			'label' => __( 'Information Rows', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::REPEATER,
			'fields' => $repeater->get_controls(),
			'title_field' => '{{{ field }}}',
			'default' => array(
				array( 'field' => 'company_address', 'enabled' => 'yes', 'label_mode' => 'default', 'display' => 'text' ),
				array( 'field' => 'company_phone_1', 'enabled' => 'yes', 'label_mode' => 'default', 'display' => 'auto' ),
				array( 'field' => 'site_email', 'enabled' => 'yes', 'label_mode' => 'default', 'display' => 'auto' ),
				array( 'field' => 'company_hours', 'enabled' => 'yes', 'label_mode' => 'default', 'display' => 'text' ),
			),
		) );
		$this->add_control( 'hide_empty', array( 'label' => __( 'Hide Empty Fields', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'layout', array( 'label' => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => array( 'list' => __( 'List', 'arn-smart-site-utilities-for-elementor' ), 'grid' => __( 'Grid', 'arn-smart-site-utilities-for-elementor' ), 'inline' => __( 'Inline', 'arn-smart-site-utilities-for-elementor' ) ), 'default' => 'list' ) );
		$this->add_control( 'label_position', array( 'label' => __( 'Label Position', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => array( 'stacked' => __( 'Above Value', 'arn-smart-site-utilities-for-elementor' ), 'inline' => __( 'Beside Value', 'arn-smart-site-utilities-for-elementor' ) ), 'default' => 'stacked' ) );
		$this->add_control( 'label_separator', array( 'label' => __( 'Label Separator', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '' ) );
		$this->add_responsive_control( 'columns', array( 'label' => __( 'Columns', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => array( '1' => '1', '2' => '2', '3' => '3', '4' => '4' ), 'default' => '2', 'tablet_default' => '2', 'mobile_default' => '1', 'condition' => array( 'layout' => 'grid' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information--grid' => '--arnsmesu-company-columns: {{VALUE}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_rows', array( 'label' => __( 'Rows', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'row_gap', array( 'label' => __( 'Row Gap', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information' => 'gap: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'item_padding', array( 'label' => __( 'Item Padding', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em', 'rem' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Background::get_type(), array( 'name' => 'item_background', 'selector' => '{{WRAPPER}} .arnsmesu-company-information__item' ) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name' => 'item_border', 'selector' => '{{WRAPPER}} .arnsmesu-company-information__item' ) );
		$this->add_responsive_control( 'item_radius', array( 'label' => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', '%' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'row_alignment', array( 'label' => __( 'Vertical Alignment', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE, 'options' => array( 'flex-start' => array( 'title' => __( 'Top', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-v-align-top' ), 'center' => array( 'title' => __( 'Middle', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-v-align-middle' ), 'flex-end' => array( 'title' => __( 'Bottom', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-v-align-bottom' ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__item' => 'align-items: {{VALUE}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_icon', array( 'label' => __( 'Icons', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'icon_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__icon' => 'color: {{VALUE}};', '{{WRAPPER}} .arnsmesu-company-information__icon svg' => 'fill: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'icon_size', array( 'label' => __( 'Size', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 8, 'max' => 100 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__icon' => 'font-size: {{SIZE}}{{UNIT}};', '{{WRAPPER}} .arnsmesu-company-information__icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'icon_gap', array( 'label' => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 60 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__item' => 'column-gap: {{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_label', array( 'label' => __( 'Labels', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'label_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__label' => 'color: {{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'label_typography', 'selector' => '{{WRAPPER}} .arnsmesu-company-information__label' ) );
		$this->add_responsive_control( 'label_gap', array( 'label' => __( 'Label Gap', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 40 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__content' => 'gap: {{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_value', array( 'label' => __( 'Values', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'value_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__value, {{WRAPPER}} .arnsmesu-company-information__value a' => 'color: {{VALUE}};' ) ) );
		$this->add_control( 'value_hover_color', array( 'label' => __( 'Link Hover Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-information__value a:hover, {{WRAPPER}} .arnsmesu-company-information__value a:focus-visible' => 'color: {{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'value_typography', 'selector' => '{{WRAPPER}} .arnsmesu-company-information__value' ) );
		$this->add_responsive_control( 'logo_width', array( 'label' => __( 'Logo Width', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 20, 'max' => 600 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-company-data__logo' => 'width: {{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$labels = ARNSMESU_Global_Company_Information::field_labels();
		// The default label visitors read: the email row is the company's contact address, not the WordPress site's.
		$labels['site_email'] = __( 'Company Email', 'arn-smart-site-utilities-for-elementor' );
		// A row whose value is missing from Company Data shows administrators a note; visitors get the row only as Hide Empty Fields says.
		$can_fill = current_user_can( 'manage_options' );
		$items = array();
		foreach ( (array) $settings['items'] as $item ) {
			if ( 'yes' !== ( $item['enabled'] ?? 'yes' ) ) { continue; }
			$field = sanitize_key( $item['field'] ?? '' );
			if ( ! isset( $labels[ $field ] ) ) { continue; }
			$value = ARNSMESU_Global_Company_Information::value( $field, $item['fallback'] ?? '' );
			if ( '' === $value ) {
				if ( $can_fill ) {
					$value_html = '<span class="arnsmesu-company-information__missing">' . esc_html__( 'Fill this in ARN Utilities → Company Data.', 'arn-smart-site-utilities-for-elementor' ) . '</span>';
				} elseif ( 'yes' === $settings['hide_empty'] ) {
					continue;
				} else {
					$value_html = '';
				}
			} else {
				$display = $item['display'] ?? 'auto';
				$link = 'link' === $display || ( 'auto' === $display && ARNSMESU_Global_Company_Information::field_link( $field ) ) ? 'yes' : 'no';
				$value_html = ARNSMESU_Global_Company_Information::render_field( $field, array( 'fallback' => $item['fallback'] ?? '', 'link' => $link, 'target' => 'yes' === ( $item['new_tab'] ?? '' ) ? '_blank' : '' ) );
				if ( '' === $value_html && 'yes' === $settings['hide_empty'] ) { continue; }
			}
			$label = '';
			if ( 'default' === ( $item['label_mode'] ?? 'default' ) ) { $label = $labels[ $field ]; }
			if ( 'custom' === ( $item['label_mode'] ?? '' ) ) { $label = $item['custom_label'] ?? ''; }
			ob_start();
			?>
			<div class="arnsmesu-company-information__item elementor-repeater-item-<?php echo esc_attr( $item['_id'] ?? '' ); ?>">
				<?php if ( ! empty( $item['icon']['value'] ) ) : ?><span class="arnsmesu-company-information__icon" aria-hidden="true"><?php \Elementor\Icons_Manager::render_icon( $item['icon'], array( 'aria-hidden' => 'true' ) ); ?></span><?php endif; ?>
				<span class="arnsmesu-company-information__content">
					<?php if ( '' !== $label ) : ?><span class="arnsmesu-company-information__label"><?php echo esc_html( $label . (string) $settings['label_separator'] ); ?></span><?php endif; ?>
					<span class="arnsmesu-company-information__value"><?php echo wp_kses_post( $value_html ); ?></span>
				</span>
			</div>
			<?php
			$items[] = ob_get_clean();
		}
		if ( empty( $items ) ) { return; }
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every buffered item is escaped during construction; SVG icons are rendered by Elementor.
		echo '<div class="arnsmesu-company-information arnsmesu-company-information--' . esc_attr( $settings['layout'] ) . ' arnsmesu-company-information--labels-' . esc_attr( $settings['label_position'] ) . '">' . implode( '', $items ) . '</div>';
	}
}
