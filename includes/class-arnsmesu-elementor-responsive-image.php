<?php
/**
 * ARN Smart Responsive Image Elementor widget.
 *
 * One layout engine only: Visual Slot.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Responsive_Image extends ARNSMESU_Elementor_Widget_Base {

	public function get_style_depends() {
		return array( 'arnsmesu-media' );
	}

	public function get_name() { return 'arnsmesu-responsive-image'; }
	public function get_title() { return __( 'ARN Responsive Image', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-image'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_keywords() { return array( 'image', 'mascot', 'responsive', 'visual slot', 'arn' ); }

	protected function register_controls() {
		$this->start_controls_section( 'image_section', array( 'label' => __( 'Images', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'desktop_image', array(
			'label' => __( 'Desktop image', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::MEDIA,
			'default' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
		) );
		$this->add_control( 'tablet_image', array(
			'label' => __( 'Tablet image', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Desktop image is used when empty.', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::MEDIA,
		) );
		$this->add_control( 'mobile_image', array(
			'label' => __( 'Mobile image', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Tablet or desktop image is used when empty.', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::MEDIA,
		) );
		$this->add_control( 'alt_text', array(
			'label' => __( 'Alt text', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::TEXT,
			'label_block' => true,
		) );
		$this->add_control( 'link', array(
			'label' => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::URL,
			'placeholder' => 'https://',
		) );
		$this->add_control( 'loading', array(
			'label' => __( 'Loading', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'options' => array(
				'lazy'  => __( 'Lazy', 'arn-smart-site-utilities-for-elementor' ),
				'eager' => __( 'Eager', 'arn-smart-site-utilities-for-elementor' ),
				'high'  => __( 'Main image (high priority)', 'arn-smart-site-utilities-for-elementor' ),
			),
			'default' => 'lazy',
			'description' => __( 'Main image: for the largest image of the first screen. It loads at once and ahead of the other images; only one image of a page gets this priority.', 'arn-smart-site-utilities-for-elementor' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'visual_slot_section', array( 'label' => __( 'Visual Slot', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'sizing_behavior', array(
			'label' => __( 'Sizing behavior', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Proportional scales with this widget container and never crops the image. Fixed slot modes use the slot height below.', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'options' => array(
				'proportional' => __( 'Proportional — no crop (recommended)', 'arn-smart-site-utilities-for-elementor' ),
				'contain'      => __( 'Fixed slot — fit entire image', 'arn-smart-site-utilities-for-elementor' ),
				'cover'        => __( 'Fixed slot — fill and crop', 'arn-smart-site-utilities-for-elementor' ),
			),
			'default' => 'proportional',
			'render_type' => 'template',
		) );
		$this->add_responsive_control( 'height_mode', array(
			'label' => __( 'Slot height behavior', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'options' => array(
				'var(--arnsmesu-visual-slot-height)' => __( 'Fixed slot', 'arn-smart-site-utilities-for-elementor' ),
				'auto' => __( 'Auto (image ratio)', 'arn-smart-site-utilities-for-elementor' ),
			),
			'default' => 'var(--arnsmesu-visual-slot-height)',
			'tablet_default' => 'var(--arnsmesu-visual-slot-height)',
			'mobile_default' => 'auto',
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => 'height: {{VALUE}};' ),
			'condition' => array( 'sizing_behavior!' => 'proportional' ),
		) );
		$this->add_responsive_control( 'slot_height', array(
			'label' => __( 'Slot height', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Use Auto when the image should determine the section height.', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px', 'vh' ),
			'range' => array( 'px' => array( 'min' => 0, 'max' => 1400 ), 'vh' => array( 'min' => 0, 'max' => 100 ) ),
			'default' => array( 'unit' => 'px', 'size' => 560 ),
			'tablet_default' => array( 'unit' => 'px', 'size' => 440 ),
			'mobile_default' => array( 'unit' => 'px', 'size' => 320 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-slot-height: {{SIZE}}{{UNIT}};' ),
			'condition' => array( 'sizing_behavior!' => 'proportional' ),
		) );
		$this->add_responsive_control( 'horizontal_alignment', array(
			'label' => __( 'Horizontal position (physical)', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::CHOOSE,
			'default' => 'center', 'tablet_default' => 'center', 'mobile_default' => 'center',
			'options' => array(
				'flex-start' => array( 'title' => __( 'Left', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-h-align-left' ),
				'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-h-align-center' ),
				'flex-end' => array( 'title' => __( 'Right', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-h-align-right' ),
			),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-x: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'vertical_alignment', array(
			'label' => __( 'Vertical position', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'flex-end', 'tablet_default' => 'flex-end', 'mobile_default' => 'center',
			'options' => array( 'flex-start' => __( 'Top', 'arn-smart-site-utilities-for-elementor' ), 'center' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'flex-end' => __( 'Bottom', 'arn-smart-site-utilities-for-elementor' ) ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-y: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'offset_x', array(
			'label' => __( 'Horizontal offset', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px', '%' ),
			'range' => array( 'px' => array( 'min' => -600, 'max' => 600 ), '%' => array( 'min' => -100, 'max' => 100 ) ),
			'default' => array( 'unit' => 'px', 'size' => 0 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-offset-x: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'offset_y', array(
			'label' => __( 'Vertical offset', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px', '%' ),
			'range' => array( 'px' => array( 'min' => -600, 'max' => 600 ), '%' => array( 'min' => -100, 'max' => 100 ) ),
			'default' => array( 'unit' => 'px', 'size' => 0 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-offset-y: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'image_width', array(
			'label' => __( 'Image width', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'description' => __( 'Measured against this widget container, never the browser viewport.', 'arn-smart-site-utilities-for-elementor' ),
			'size_units' => array( 'px', '%' ),
			'range' => array( 'px' => array( 'min' => 40, 'max' => 1800 ), '%' => array( 'min' => 5, 'max' => 100 ) ),
			'default' => array( 'unit' => '%', 'size' => 100 ),
			'tablet_default' => array( 'unit' => '%', 'size' => 100 ),
			'mobile_default' => array( 'unit' => '%', 'size' => 100 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-width: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'image_max_width', array(
			'label' => __( 'Maximum image width', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px', '%' ),
			'range' => array( 'px' => array( 'min' => 40, 'max' => 2000 ), '%' => array( 'min' => 5, 'max' => 100 ) ),
			'default' => array( 'unit' => '%', 'size' => 100 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-max-width: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'image_height', array(
			'label' => __( 'Image height', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px', '%' ),
			'range' => array( 'px' => array( 'min' => 40, 'max' => 1800 ), '%' => array( 'min' => 5, 'max' => 100 ) ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-image-height: {{SIZE}}{{UNIT}};' ),
			'condition' => array( 'sizing_behavior!' => 'proportional' ),
		) );
		$this->add_responsive_control( 'object_fit', array(
			'label' => __( 'Image fit', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT,
			'options' => array( 'contain' => __( 'Contain', 'arn-smart-site-utilities-for-elementor' ), 'cover' => __( 'Cover', 'arn-smart-site-utilities-for-elementor' ), 'fill' => __( 'Fill', 'arn-smart-site-utilities-for-elementor' ) ),
			'default' => 'contain',
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-fit: {{VALUE}};' ),
			'condition' => array( 'sizing_behavior!' => 'proportional' ),
		) );
		$this->add_responsive_control( 'object_position_x', array(
			'label' => __( 'Horizontal image focus', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( '%' ), 'range' => array( '%' => array( 'min' => 0, 'max' => 100 ) ),
			'default' => array( 'unit' => '%', 'size' => 50 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-object-x: {{SIZE}}%;' ),
			'condition' => array( 'sizing_behavior!' => 'proportional' ),
		) );
		$this->add_responsive_control( 'object_position_y', array(
			'label' => __( 'Vertical image focus', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( '%' ), 'range' => array( '%' => array( 'min' => 0, 'max' => 100 ) ),
			'default' => array( 'unit' => '%', 'size' => 50 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-object-y: {{SIZE}}%;' ),
			'condition' => array( 'sizing_behavior!' => 'proportional' ),
		) );
		$this->add_responsive_control( 'image_max_height', array(
			'label' => __( 'Maximum image height', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px', '%' ),
			'range' => array( 'px' => array( 'min' => 40, 'max' => 1800 ), '%' => array( 'min' => 5, 'max' => 100 ) ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-max-height: {{SIZE}}{{UNIT}};' ),
			'condition' => array( 'sizing_behavior!' => 'proportional' ),
		) );
		$this->add_responsive_control( 'overflow', array(
			'label' => __( 'Image outside slot', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT,
			'default' => 'hidden',
			'options' => array( 'visible' => __( 'Show', 'arn-smart-site-utilities-for-elementor' ), 'hidden' => __( 'Crop', 'arn-smart-site-utilities-for-elementor' ) ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => 'overflow: {{VALUE}};' ),
		) );
		$this->add_control( 'pointer_events', array(
			'label' => __( 'Allow mouse interaction', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER,
			'return_value' => 'yes', 'default' => 'yes',
		) );
		$this->add_responsive_control( 'visibility', array(
			'label' => __( 'Visibility', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT,
			'options' => array( 'flex' => __( 'Show', 'arn-smart-site-utilities-for-elementor' ), 'none' => __( 'Hide', 'arn-smart-site-utilities-for-elementor' ) ),
			'default' => 'flex', 'tablet_default' => 'flex', 'mobile_default' => 'flex',
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => 'display: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'layer_index', array(
			'label' => __( 'Layer (Z-index)', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Auto keeps the theme\'s natural header and content order. Use a number only when this image must overlap nearby content.', 'arn-smart-site-utilities-for-elementor' ),
			'type' => \Elementor\Controls_Manager::SELECT,
			'options' => array(
				'auto' => __( 'Auto (recommended)', 'arn-smart-site-utilities-for-elementor' ),
				'-1'   => '-1',
				'0'    => '0',
				'1'    => '1',
				'2'    => '2',
				'3'    => '3',
				'5'    => '5',
				'10'   => '10',
			),
			'default' => '2',
			'tablet_default' => '1',
			'mobile_default' => 'auto',
			'selectors' => array( '{{WRAPPER}}' => 'z-index: {{VALUE}};' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_section', array( 'label' => __( 'Image Style', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'opacity', array(
			'label' => __( 'Opacity', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( '%' ), 'range' => array( '%' => array( 'min' => 0, 'max' => 100 ) ),
			'default' => array( 'unit' => '%', 'size' => 100 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image__image' => 'opacity: {{SIZE}}%;' ),
		) );
		$this->add_responsive_control( 'rotate', array(
			'label' => __( 'Rotate', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'deg' ), 'range' => array( 'deg' => array( 'min' => -180, 'max' => 180 ) ),
			'default' => array( 'unit' => 'deg', 'size' => 0 ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image' => '--arnsmesu-visual-rotate: {{SIZE}}deg;' ),
		) );
		$this->add_control( 'flip_horizontal', array( 'label' => __( 'Flip horizontally', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes' ) );
		$this->add_control( 'flip_vertical', array( 'label' => __( 'Flip vertically', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes' ) );
		$this->add_responsive_control( 'radius', array(
			'label' => __( 'Border radius', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS,
			'size_units' => array( 'px', '%' ),
			'selectors' => array( '{{WRAPPER}} .arnsmesu-responsive-image__image' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name' => 'border', 'selector' => '{{WRAPPER}} .arnsmesu-responsive-image__image' ) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name' => 'shadow', 'selector' => '{{WRAPPER}} .arnsmesu-responsive-image__image' ) );
		$this->end_controls_section();
	}

	private function get_alt( $image, $custom_alt ) {
		if ( '' !== trim( (string) $custom_alt ) ) { return $custom_alt; }
		if ( empty( $image['id'] ) ) { return ''; }
		$alt = (string) get_post_meta( $image['id'], '_wp_attachment_image_alt', true );
		return '' !== trim( $alt ) ? $alt : (string) get_the_title( $image['id'] );
	}

	/**
	 * The width and height of an image of the widget as attributes, so the browser keeps its
	 * room before it loads (no layout shift; the Elementor editor does not take a widget below
	 * the fold for an empty one): those of Elementor's own placeholder image (1200 × 800), else
	 * those ARNSMESU_Image_Loading::size_attributes() finds (an attachment or an image file of
	 * the site; '' for an image of another address).
	 *
	 * @param array  $image   Value of a media control.
	 * @param string $loading How the tag loads, as ARNSMESU_Image_Loading::size_attributes() takes it.
	 * @return string
	 */
	private function dimension_attributes( $image, $loading = '' ) {
		if ( defined( 'ELEMENTOR_ASSETS_URL' ) && ELEMENTOR_ASSETS_URL . 'images/placeholder.png' === (string) $image['url'] ) {
			return ' width="1200" height="800"';
		}
		return ARNSMESU_Image_Loading::size_attributes( $image, 'full', $loading );
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if ( empty( $s['desktop_image']['url'] ) ) { return; }

		$desktop = $s['desktop_image'];
		$tablet = ! empty( $s['tablet_image']['url'] ) ? $s['tablet_image'] : $desktop;
		$mobile = ! empty( $s['mobile_image']['url'] ) ? $s['mobile_image'] : $tablet;
		$sizing_behavior = in_array( $s['sizing_behavior'] ?? 'proportional', array( 'proportional', 'contain', 'cover' ), true )
			? ( $s['sizing_behavior'] ?? 'proportional' )
			: 'proportional';
		$classes = array(
			'arnsmesu-responsive-image',
			'arnsmesu-visual-slot',
			'arnsmesu-visual-slot--' . $sizing_behavior,
		);
		if ( 'yes' === ( $s['flip_horizontal'] ?? '' ) ) { $classes[] = 'arnsmesu-visual-slot--flip-x'; }
		if ( 'yes' === ( $s['flip_vertical'] ?? '' ) ) { $classes[] = 'arnsmesu-visual-slot--flip-y'; }
		if ( 'yes' !== ( $s['pointer_events'] ?? 'yes' ) ) { $classes[] = 'arnsmesu-visual-slot--no-pointer'; }
		$this->add_render_attribute( 'wrapper', 'class', $classes );

		$link = ! empty( $s['link']['url'] ) ? $s['link']['url'] : '';
		$target = ! empty( $s['link']['is_external'] ) ? ' target="_blank"' : '';
		$rel_values = array();
		if ( ! empty( $s['link']['nofollow'] ) ) { $rel_values[] = 'nofollow'; }
		if ( ! empty( $s['link']['is_external'] ) ) { $rel_values[] = 'noopener'; }
		$rel = $rel_values ? ' rel="' . esc_attr( implode( ' ', $rel_values ) ) . '"' : '';
		// The editor and its preview show the image at once, wherever it is on the page.
		if ( \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode() ) {
			$loading = 'eager';
		} else {
			$loading = ARNSMESU_Image_Loading::loading_choice( $s['loading'] ?? 'lazy' );
		}
		?>
		<div <?php echo $this->get_render_attribute_string( 'wrapper' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes. ?>>
			<div class="arnsmesu-responsive-image__stage arnsmesu-visual-slot__stage">
				<?php if ( $link ) : ?><a class="arnsmesu-responsive-image__link" href="<?php echo esc_url( $link ); ?>"<?php echo $target . $rel . $this->link_custom_attributes( $s['link'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes are assembled from fixed strings, escaped rel values and the escaped custom attributes. ?>><?php endif; ?>
				<picture>
					<?php // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- dimension_attributes() prints integers only; the srcset helpers escape their addresses. ?>
					<source media="(max-width:767px)"<?php echo ARNSMESU_Image_Loading::source_srcset( $mobile ) . $this->dimension_attributes( $mobile ); ?>>
					<source media="(max-width:1024px)"<?php echo ARNSMESU_Image_Loading::source_srcset( $tablet ) . $this->dimension_attributes( $tablet ); ?>>
					<img class="arnsmesu-responsive-image__image arnsmesu-visual-slot__image" src="<?php echo esc_url( $desktop['url'] ); ?>"<?php echo ARNSMESU_Image_Loading::srcset_attributes( $desktop ) . $this->dimension_attributes( $desktop, 'eager' === $loading ? '' : $loading ); ?> alt="<?php echo esc_attr( $this->get_alt( $desktop, $s['alt_text'] ?? '' ) ); ?>" loading="<?php echo 'lazy' === $loading ? 'lazy' : 'eager'; ?>"<?php echo 'high' === $loading ? ' fetchpriority="high"' : ''; ?> decoding="async">
					<?php // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</picture>
				<?php if ( $link ) : ?></a><?php endif; ?>
			</div>
		</div>
		<?php
	}
}
