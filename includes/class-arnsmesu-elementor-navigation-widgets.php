<?php
/** Icon heading Elementor widget. */
if ( ! defined( 'ABSPATH' ) ) { exit; }



final class ARNSMESU_Elementor_Icon_Heading extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-icon-heading'; }
	public function get_title() { return __( 'ARN Icon Heading', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-heading'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_keywords() { return array( 'heading', 'title', 'icon', 'image', 'arn' ); }
	public function get_style_depends() { return array_merge( array( 'arnsmesu-navigation' ), ARNSMESU_Icon_Library::style_handles() ); }

	protected function register_controls() {
		$this->start_controls_section( 'content_section', array( 'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'title', array( 'label' => __( 'Title', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => __( 'Icon Heading', 'arn-smart-site-utilities-for-elementor' ), 'label_block' => true, 'dynamic' => array( 'active' => true ), 'description' => __( 'Press Enter to add a manual line break.', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'html_tag', array( 'label' => __( 'HTML Tag', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'h3', 'options' => array( 'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5', 'h6' => 'H6', 'div' => 'div', 'span' => 'span' ) ) );
		$this->add_control( 'media_type', array( 'label' => __( 'Graphic Type', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE, 'default' => 'icon', 'options' => array( 'icon' => array( 'title' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-star' ), 'image' => array( 'title' => __( 'Image', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-image-bold' ) ) ) );
		$this->add_control( 'icon', array( 'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::ICONS, 'default' => array( 'value' => 'fas fa-star', 'library' => 'fa-solid' ), 'condition' => array( 'media_type' => 'icon' ) ) );
		$this->add_control( 'image', array( 'label' => __( 'Image', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::MEDIA, 'condition' => array( 'media_type' => 'image' ) ) );
		$this->add_control( 'position', array( 'label' => __( 'Graphic Position', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'start', 'options' => array( 'start' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'top' => __( 'Top', 'arn-smart-site-utilities-for-elementor' ), 'end' => __( 'End', 'arn-smart-site-utilities-for-elementor' ) ) ) );
		$this->add_control( 'link', array( 'label' => __( 'Link', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::URL, 'placeholder' => 'https://', 'dynamic' => array( 'active' => true ), 'default' => array( 'url' => '' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'layout_section', array( 'label' => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_responsive_control( 'alignment', array( 'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE, 'options' => array( 'start' => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' ) ), 'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ), 'end' => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' ) ) ), 'default' => 'start', 'selectors' => array( '{{WRAPPER}} .arnsmesu-icon-heading' => 'justify-content:{{VALUE}};align-items:{{VALUE}};text-align:{{VALUE}};' ) ) );
		$this->add_responsive_control( 'gap', array( 'label' => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 100 ) ), 'default' => array( 'size' => 12 ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-icon-heading' => 'gap:{{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'title_style', array( 'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'title_typography', 'selector' => '{{WRAPPER}} .arnsmesu-icon-heading__title' ) );
		$this->start_controls_tabs( 'title_states' );
		$this->start_controls_tab( 'title_normal', array( 'label' => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'title_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-icon-heading' => 'color:{{VALUE}};' ) ) );
		$this->end_controls_tab();
		$this->start_controls_tab( 'title_hover', array( 'label' => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'title_hover_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-icon-heading:hover,{{WRAPPER}} .arnsmesu-icon-heading:focus-visible' => 'color:{{VALUE}};' ) ) );
		$this->end_controls_tab();
		$this->end_controls_tabs();
		$this->end_controls_section();

		$this->start_controls_section( 'graphic_style', array( 'label' => __( 'Icon / Image', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'graphic_size', array( 'label' => __( 'Size', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 6, 'max' => 250 ) ), 'default' => array( 'size' => 28 ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-icon-heading__graphic' => 'width:{{SIZE}}{{UNIT}};height:{{SIZE}}{{UNIT}};', '{{WRAPPER}} .arnsmesu-icon-heading__graphic i' => 'font-size:calc({{SIZE}}{{UNIT}} * .58);' ) ) );
		$this->add_responsive_control( 'graphic_padding', array( 'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'selectors' => array( '{{WRAPPER}} .arnsmesu-icon-heading__graphic' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'graphic_radius', array( 'label' => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'selectors' => array( '{{WRAPPER}} .arnsmesu-icon-heading__graphic' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name' => 'graphic_border', 'selector' => '{{WRAPPER}} .arnsmesu-icon-heading__graphic' ) );
		$this->add_group_control( \Elementor\Group_Control_Background::get_type(), array( 'name' => 'graphic_background', 'types' => array( 'classic', 'gradient' ), 'selector' => '{{WRAPPER}} .arnsmesu-icon-heading__graphic' ) );
		$this->add_control( 'graphic_color', array( 'label' => __( 'Icon Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'condition' => array( 'media_type' => 'icon' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-icon-heading__graphic' => 'color:{{VALUE}};' ) ) );
		$this->add_control( 'graphic_hover_color', array( 'label' => __( 'Hover Icon Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'condition' => array( 'media_type' => 'icon' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-icon-heading:hover .arnsmesu-icon-heading__graphic,{{WRAPPER}} .arnsmesu-icon-heading:focus-visible .arnsmesu-icon-heading__graphic' => 'color:{{VALUE}};' ) ) );
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		$title = trim( (string) ( $s['title'] ?? '' ) );
		if ( '' === $title ) { return; }
		$tag = in_array( $s['html_tag'] ?? 'h3', array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span' ), true ) ? $s['html_tag'] : 'h3';
		$position = in_array( $s['position'] ?? 'start', array( 'start', 'top', 'end' ), true ) ? $s['position'] : 'start';
		$graphic = '';
		if ( 'image' === ( $s['media_type'] ?? 'icon' ) && ! empty( $s['image']['id'] ) ) {
			$graphic = wp_get_attachment_image( absint( $s['image']['id'] ), 'full', false, array( 'alt' => '' ) );
		} elseif ( ! empty( $s['icon']['value'] ) ) {
			ob_start(); \Elementor\Icons_Manager::render_icon( $s['icon'], array( 'aria-hidden' => 'true' ) ); $graphic = ob_get_clean();
		}
		$has_link = ! empty( $s['link']['url'] );
		if ( $has_link ) { $this->add_link_attributes( 'link', $s['link'] ); }
		$this->add_render_attribute( 'link', 'class', 'arnsmesu-icon-heading arnsmesu-icon-heading--' . $position );
		$wrapper = $has_link ? 'a' : 'div';
		?>
			<<?php echo esc_attr( $wrapper ); ?> <?php echo $this->get_render_attribute_string( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes. ?>>
			<?php if ( $graphic ) : ?><span class="arnsmesu-icon-heading__graphic" aria-hidden="true"><?php echo $graphic; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $graphic is either wp_get_attachment_image() output or a buffered Elementor Icons_Manager::render_icon() call, both already-escaped/trusted markup. ?></span><?php endif; ?>
			<<?php echo esc_attr( $tag ); ?> class="arnsmesu-icon-heading__title"><?php echo esc_html( $title ); ?></<?php echo esc_attr( $tag ); ?>>
			</<?php echo esc_attr( $wrapper ); ?>>
		<?php
	}
}
