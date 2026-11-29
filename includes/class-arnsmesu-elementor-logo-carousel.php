<?php
/**
 * ARN Logo Carousel Elementor widget.
 *
 * A plain copy of the ARN Smart Vendix widget with the same controls, defaults
 * and markup: logos added one by one, the endless strip and the static grid.
 * Bulk upload, the direction, faded edges, the pause on touch and the logo
 * names stay in Vendix.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Logo_Carousel extends ARNSMESU_Elementor_Widget_Base {
	use ARNSMESU_Elementor_Section_Heading;

	public function get_style_depends() {
		return array( 'arnsmesu-carousel' );
	}

	/** The first load animation of the logos (frontend-sliders.js). */
	public function get_script_depends() {
		return array( 'arnsmesu-sliders-runtime' );
	}
	public function get_name() {
		return 'arnsmesu-logo-carousel';
	}

	public function get_title() {
		return __( 'ARN Logo Carousel', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-carousel';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'logo', 'carousel', 'brands', 'clients', 'partners', 'arn' );
	}

	/**
	 * A sample logo of the default list: made-up marks shipped with the plugin.
	 *
	 * @param string $file File name under assets/img/demo/logo-carousel/.
	 * @return array Elementor media value.
	 */
	private static function demo_logo( $file ) {
		return array( 'url' => ARNSMESU_URL . 'assets/img/demo/logo-carousel/' . $file );
	}

	protected function register_controls() {
		$this->arnsmesu_register_section_heading_controls();
		$this->start_controls_section(
			'logos_section',
			array(
				'label' => __( 'Logos', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'logo',
			array(
				'label'   => __( 'Logo', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'default' => self::demo_logo( 'olven.svg' ),
			)
		);

		$repeater->add_control(
			'name',
			array(
				'label'       => __( 'Name / Alt text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => __( 'Company name', 'arn-smart-site-utilities-for-elementor' ),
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
			'logos',
			array(
				'label'       => __( 'Logo items', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ name || "Logo" }}}',
				// Made-up partner marks. Elementor saves the logo list of every carousel, so the
				// list only fills new carousels.
				'default'     => array(
					array(
						'logo' => self::demo_logo( 'olven.svg' ),
						'name' => __( 'Olven', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'logo' => self::demo_logo( 'vanto.svg' ),
						'name' => __( 'Vanto', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'logo' => self::demo_logo( 'telva.svg' ),
						'name' => __( 'Telva', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'logo' => self::demo_logo( 'arvik.svg' ),
						'name' => __( 'Arvik', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'logo' => self::demo_logo( 'lomen.svg' ),
						'name' => __( 'Lomen', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'logo' => self::demo_logo( 'kairn.svg' ),
						'name' => __( 'Kairn', 'arn-smart-site-utilities-for-elementor' ),
					),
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
				'label'   => __( 'Display mode', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'carousel',
				'options' => array(
					'carousel' => __( 'Infinite Carousel', 'arn-smart-site-utilities-for-elementor' ),
					'grid'     => __( 'Static Grid', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'speed',
			array(
				'label'   => __( 'Animation duration (seconds)', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 5,
				'max'     => 120,
				'step'    => 1,
				'default' => 28,
				'condition' => array(
					'layout' => 'carousel',
				),
			)
		);

		$this->add_control(
			'pause_on_hover',
			array(
				'label'        => __( 'Pause on hover', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'layout' => 'carousel',
				),
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'   => __( 'Visible logos / Grid columns', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '5',
				'tablet_default' => '4',
				'mobile_default' => '2',
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
					'7' => '7',
					'8' => '8',
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel' => '--arnsmesu-logo-columns: {{VALUE}};',
				),
				'description' => __( 'Carousel: at least this many logos are visible at once; a logo is at most 180 px wide, so a wide screen shows more.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'logo_style_section',
			array(
				'label' => __( 'Logo Style', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 160 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 48,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel' => '--arnsmesu-logo-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'item_height',
			array(
				'label'      => __( 'Item height', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 40, 'max' => 300 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 100,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel' => '--arnsmesu-logo-item-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'logo_height',
			array(
				'label'      => __( 'Maximum logo height', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 15, 'max' => 200 ),
				),
				'default' => array(
					'unit' => 'px',
					'size' => 58,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel' => '--arnsmesu-logo-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'object_fit',
			array(
				'label'   => __( 'Logo fit', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'contain',
				'options' => array(
					'contain' => __( 'Contain', 'arn-smart-site-utilities-for-elementor' ),
					'cover'   => __( 'Cover', 'arn-smart-site-utilities-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel__image' => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'   => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::CHOOSE,
				'default' => 'center',
				'options' => array(
					'flex-start' => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'start' ),
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end' => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'end' ),
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel__item' => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'item_padding',
			array(
				'label'      => __( 'Item padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top' => 16,
					'right' => 16,
					'bottom' => 16,
					'left' => 16,
					'unit' => 'px',
					'isLinked' => true,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel__item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'grayscale',
			array(
				'label'        => __( 'Grayscale logos', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'color_on_hover',
			array(
				'label'        => __( 'Restore color on hover', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'grayscale' => 'yes',
				),
			)
		);

		$this->add_control(
			'opacity',
			array(
				'label'      => __( 'Normal opacity', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array( 'min' => 10, 'max' => 100 ),
				),
				'default' => array(
					'unit' => '%',
					'size' => 70,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel__image' => 'opacity: {{SIZE}}%;',
				),
			)
		);

		$this->add_control(
			'hover_opacity',
			array(
				'label'      => __( 'Hover opacity', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array( 'min' => 10, 'max' => 100 ),
				),
				'default' => array(
					'unit' => '%',
					'size' => 100,
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel__item:hover .arnsmesu-logo-carousel__image' => 'opacity: {{SIZE}}%;',
				),
			)
		);

		$this->add_control(
			'hover_scale',
			array(
				'label'      => __( 'Hover scale', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 1, 'max' => 1.25, 'step' => 0.01 ),
				),
				'default' => array( 'size' => 1.04 ),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel' => '--arnsmesu-logo-hover-scale: {{SIZE}};',
				),
			)
		);

		$this->add_control(
			'item_background',
			array(
				'label'     => __( 'Item background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel__item' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'item_hover_background',
			array(
				'label'     => __( 'Item hover background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel__item:hover, {{WRAPPER}} .arnsmesu-logo-carousel__item:focus-within' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'item_radius',
			array(
				'label'      => __( 'Item border radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-logo-carousel__item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'item_border',
				'selector' => '{{WRAPPER}} .arnsmesu-logo-carousel__item',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'item_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-logo-carousel__item',
			)
		);

		$this->end_controls_section();
		$this->arnsmesu_register_section_heading_style_controls();
	}

	/**
	 * @param array  $item      Logo item.
	 * @param bool   $duplicate The copy that keeps the carousel loop seamless.
	 * @param string $loading   "lazy", or "eager" for the logos of the moving strip.
	 */
	private function render_logo_item( $item, $duplicate = false, $loading = 'lazy' ) {
		if ( empty( $item['logo']['url'] ) ) {
			return;
		}

		$name = ! empty( $item['name'] ) ? (string) $item['name'] : '';
		if ( '' === $name && ! empty( $item['logo']['id'] ) ) {
			$name = (string) get_post_meta( absint( $item['logo']['id'] ), '_wp_attachment_image_alt', true );
		}
		if ( '' === $name && ! empty( $item['logo']['id'] ) ) {
			$name = (string) get_the_title( absint( $item['logo']['id'] ) );
		}
		$link = ! empty( $item['link']['url'] ) ? $item['link']['url'] : '';
		$target = ! empty( $item['link']['is_external'] ) ? ' target="_blank"' : '';
		$rels = array();
		if ( ! empty( $item['link']['nofollow'] ) ) {
			$rels[] = 'nofollow';
		}
		if ( ! empty( $item['link']['is_external'] ) ) {
			$rels[] = 'noopener';
		}
		$rel = $rels ? ' rel="' . esc_attr( implode( ' ', array_unique( $rels ) ) ) . '"' : '';
		$tabindex = $duplicate ? ' tabindex="-1"' : '';
		?>
		<div class="arnsmesu-logo-carousel__item"<?php echo $duplicate ? ' aria-hidden="true"' : ''; ?>>
			<?php if ( $link ) : ?>
				<a class="arnsmesu-logo-carousel__link" href="<?php echo esc_url( $link ); ?>"<?php
				// Attributes are assembled from fixed strings, escaped rel values and the escaped custom attributes.
				echo $target . $rel . $tabindex . $this->link_custom_attributes( $item['link'], array( 'href', 'target', 'rel', 'class', 'tabindex' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>>
			<?php endif; ?>

			<img
				class="arnsmesu-logo-carousel__image"
				src="<?php echo esc_url( $item['logo']['url'] ); ?>"
				alt="<?php echo esc_attr( $name ); ?>"
				loading="<?php echo 'eager' === $loading ? 'eager' : 'lazy'; ?>"
				<?php if ( 'eager' === $loading ) : ?>
					fetchpriority="low"
				<?php endif; ?>
				decoding="async"
			<?php echo ARNSMESU_Image_Loading::size_attributes( $item['logo'], 'full', 'eager' === $loading ? '' : 'lazy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Whole numbers. ?>>

			<?php if ( $link ) : ?>
				</a>
			<?php endif; ?>
		</div>
		<?php
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		$logo_items = ! empty( $s['logos'] ) && is_array( $s['logos'] ) ? $s['logos'] : array();

		if ( empty( $logo_items ) ) {
			return;
		}

		$classes = array(
			'arnsmesu-logo-carousel',
			'arnsmesu-logo-carousel--' . sanitize_html_class( $s['layout'] ),
		);

		// The strip moves to the left and pauses while a logo link has the focus,
		// as Vendix does by default (its direction and touch pause are Vendix only).
		if ( 'carousel' === $s['layout'] ) {
			$classes[] = 'arnsmesu-logo-carousel--direction-left';

			if ( 'yes' === $s['pause_on_hover'] ) {
				$classes[] = 'arnsmesu-logo-carousel--pause-hover';
			}

			$classes[] = 'arnsmesu-logo-carousel--pause-interaction';
		}

		if ( 'yes' === $s['grayscale'] ) {
			$classes[] = 'arnsmesu-logo-carousel--grayscale';

			if ( 'yes' === $s['color_on_hover'] ) {
				$classes[] = 'arnsmesu-logo-carousel--color-hover';
			}
		}

		$this->add_render_attribute( 'wrapper', 'class', $classes );
		$this->add_render_attribute( 'wrapper', 'role', 'region' );
		$this->add_render_attribute( 'wrapper', 'aria-label', __( 'Logo carousel', 'arn-smart-site-utilities-for-elementor' ) );
		$this->add_render_attribute(
			'wrapper',
			'style',
			'--arnsmesu-logo-duration:' . max( 5, absint( $s['speed'] ) ) . 's;'
		);
		?>
		<?php $this->arnsmesu_render_section_heading( $s ); ?>
		<div <?php echo $this->get_render_attribute_string( 'wrapper' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes. ?>>
			<?php if ( 'carousel' === $s['layout'] ) : ?>
				<div class="arnsmesu-logo-carousel__viewport">
					<div class="arnsmesu-logo-carousel__track">
						<?php
						// The strip clips its logos, so a lazy logo would only start loading when it
						// moves in. The first group loads at once, at low priority behind the page's
						// first images; the loop copy uses the same files and stays lazy.
						?>
						<div class="arnsmesu-logo-carousel__group">
							<?php foreach ( $logo_items as $item ) : ?>
								<?php $this->render_logo_item( $item, false, 'eager' ); ?>
							<?php endforeach; ?>
						</div>
						<div class="arnsmesu-logo-carousel__group" aria-hidden="true">
							<?php foreach ( $logo_items as $item ) : ?>
								<?php $this->render_logo_item( $item, true ); ?>
							<?php endforeach; ?>
						</div>
					</div>
				</div>
			<?php else : ?>
				<div class="arnsmesu-logo-carousel__grid">
					<?php foreach ( $logo_items as $item ) : ?>
						<?php $this->render_logo_item( $item ); ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
