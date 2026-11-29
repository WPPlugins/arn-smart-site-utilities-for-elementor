<?php
/**
 * ARN Testimonials Elementor widget.
 *
 * A plain copy of the ARN Smart Vendix widget with the same controls, defaults
 * and markup: the grid of testimonial cards. The carousel view and its arrows
 * stay in Vendix.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Testimonials extends ARNSMESU_Elementor_Widget_Base {
	use ARNSMESU_Elementor_Section_Heading;

	public function get_name() {
		return 'arnsmesu-testimonials';
	}

	public function get_title() {
		return __( 'ARN Testimonials', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-testimonial-carousel';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'testimonial', 'review', 'quote', 'client', 'customer', 'arn' );
	}

	public function get_style_depends() {
		return array( 'arnsmesu-carousel' );
	}

	/** The first load animation of the cards (frontend-sliders.js). */
	public function get_script_depends() {
		return array( 'arnsmesu-sliders-runtime' );
	}

	/**
	 * A sample avatar of the default list: an initial, shipped with the plugin.
	 *
	 * @param string $file File name under assets/img/demo/testimonials/.
	 * @return array Elementor media value.
	 */
	private static function demo_avatar( $file ) {
		return array( 'url' => ARNSMESU_URL . 'assets/img/demo/testimonials/' . $file );
	}

	protected function register_controls() {
		$this->arnsmesu_register_section_heading_controls();
		$this->start_controls_section( 'content_section', array( 'label' => __( 'Testimonials', 'arn-smart-site-utilities-for-elementor' ) ) );
		$repeater = new \Elementor\Repeater();
		$repeater->add_control(
			'quote',
			array(
				'label'   => __( 'Testimonial', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'rows'    => 5,
				'default' => __( 'The team understood our needs and delivered a reliable result.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$repeater->add_control(
			'name',
			array(
				'label'       => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Client Name', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
			)
		);
		$repeater->add_control(
			'role',
			array(
				'label'       => __( 'Role / Company', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Company Name', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
			)
		);
		$repeater->add_control(
			'photo',
			array(
				'label' => __( 'Photo', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);
		$repeater->add_control(
			'logo',
			array(
				'label' => __( 'Company Logo', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);
		$repeater->add_control(
			'rating',
			array(
				'label'   => __( 'Rating', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '5',
				'options' => array(
					'0' => __( 'Hidden', 'arn-smart-site-utilities-for-elementor' ),
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
				),
			)
		);
		$repeater->add_control(
			'link',
			array(
				'label'       => __( 'Source Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://',
			)
		);
		// Clients of an IT support company. Elementor saves the list of every widget, so the
		// list only fills new widgets.
		$this->add_control(
			'items',
			array(
				'label'       => __( 'Items', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ name || "Testimonial" }}}',
				'default'     => array(
					array(
						'quote'  => __( 'Our help desk tickets used to wait for days. Now most are closed before lunch, and someone always calls back.', 'arn-smart-site-utilities-for-elementor' ),
						'name'   => __( 'Hannah Okafor', 'arn-smart-site-utilities-for-elementor' ),
						'role'   => __( 'Office Manager, Brookline Dental', 'arn-smart-site-utilities-for-elementor' ),
						'photo'  => self::demo_avatar( 'avatar-h.svg' ),
						'rating' => '5',
					),
					array(
						'quote'  => __( 'They moved 120 people to new laptops over one weekend. On Monday morning everyone simply logged in.', 'arn-smart-site-utilities-for-elementor' ),
						'name'   => __( 'Daniel Reyes', 'arn-smart-site-utilities-for-elementor' ),
						'role'   => __( 'Operations Director, Fennick & Rowe', 'arn-smart-site-utilities-for-elementor' ),
						'photo'  => self::demo_avatar( 'avatar-d.svg' ),
						'rating' => '5',
					),
					array(
						'quote'  => __( 'Clear monthly reports and no surprise invoices. When our server failed at 2 a.m., they were already on it.', 'arn-smart-site-utilities-for-elementor' ),
						'name'   => __( 'Mei Lin', 'arn-smart-site-utilities-for-elementor' ),
						'role'   => __( 'Finance Lead, Tidewell Foods', 'arn-smart-site-utilities-for-elementor' ),
						'photo'  => self::demo_avatar( 'avatar-m.svg' ),
						'rating' => '4',
					),
				),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'layout_section', array( 'label' => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_responsive_control(
			'columns',
			array(
				'label'          => __( 'Columns', 'arn-smart-site-utilities-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::SELECT,
				'default'        => '3',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'options'        => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'selectors'      => array(
					'{{WRAPPER}} .arnsmesu-testimonials' => '--arnsmesu-testimonial-columns: {{VALUE}};',
				),
			)
		);
		$this->add_responsive_control(
			'gap',
			array(
				'label'     => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'default'   => array( 'size' => 24 ),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-testimonials' => '--arnsmesu-testimonial-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->add_control(
			'show_quote_icon',
			array(
				'label'        => __( 'Quote Mark', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'card_style',
			array(
				'label' => __( 'Card', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'card_bg',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-testimonial' => 'background-color: {{VALUE}};',
				),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .arnsmesu-testimonial',
			)
		);
		$this->add_responsive_control(
			'card_radius',
			array(
				'label'      => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-testimonial' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);
		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array(
					'top'      => 30,
					'right'    => 30,
					'bottom'   => 30,
					'left'     => 30,
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-testimonial' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-testimonial',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'content_style',
			array(
				'label' => __( 'Content', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'content_alignment',
			array(
				'label'     => __( 'Content Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'default'   => 'start',
				'options'   => array(
					'start'  => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'start' ),
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'end'    => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'end' ),
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-testimonial' => 'text-align:{{VALUE}};',
				),
			)
		);
		$this->add_control(
			'quote_color',
			array(
				'label'     => __( 'Testimonial Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-testimonial__quote' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'quote_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-testimonial__quote',
			)
		);
		$this->add_control(
			'name_color',
			array(
				'label'     => __( 'Name Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-testimonial__name' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'name_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-testimonial__name',
			)
		);
		$this->add_control(
			'meta_color',
			array(
				'label'     => __( 'Role / Company Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-testimonial__role' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_control(
			'accent_color',
			array(
				'label'     => __( 'Rating / Quote Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-testimonial__rating, {{WRAPPER}} .arnsmesu-testimonial__mark' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_responsive_control(
			'photo_size',
			array(
				'label'     => __( 'Photo Size', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 32,
						'max' => 120,
					),
				),
				'default'   => array( 'size' => 52 ),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-testimonial__photo' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->end_controls_section();
		$this->arnsmesu_register_section_heading_style_controls();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if ( empty( $s['items'] ) || ! is_array( $s['items'] ) ) {
			return;
		}
		$this->add_render_attribute( 'root', 'class', 'arnsmesu-testimonials arnsmesu-testimonials--grid' );
		$this->arnsmesu_render_section_heading( $s );
		// The markup is the grid view of the Vendix widget; its strip is not focusable there either.
		?>
		<div <?php echo $this->get_render_attribute_string( 'root' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes registered render attributes. ?>>
			<div class="arnsmesu-testimonials__viewport" tabindex="-1" >
				<div class="arnsmesu-testimonials__track">
					<?php
					foreach ( $s['items'] as $item ) :
						$quote = isset( $item['quote'] ) ? trim( wp_strip_all_tags( $item['quote'] ) ) : '';
						if ( '' === $quote ) {
							continue;
						}
						$link   = ! empty( $item['link']['url'] ) ? $item['link']['url'] : '';
						$name   = isset( $item['name'] ) ? $item['name'] : '';
						$rating = isset( $item['rating'] ) ? absint( $item['rating'] ) : 0;
						$stars  = min( 5, $rating );
						?>
						<article class="arnsmesu-testimonial">
							<?php if ( 'yes' === $s['show_quote_icon'] ) : ?>
								<span class="arnsmesu-testimonial__mark" aria-hidden="true">“</span>
							<?php endif; ?>
							<?php if ( $rating > 0 ) : ?>
								<?php /* translators: %d: testimonial rating from 1 to 5. */ ?>
								<div class="arnsmesu-testimonial__rating" role="img" aria-label="<?php echo esc_attr( sprintf( __( '%d out of 5 stars', 'arn-smart-site-utilities-for-elementor' ), $stars ) ); ?>">
									<span aria-hidden="true"><?php echo esc_html( str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars ) ); ?></span>
								</div>
							<?php endif; ?>
							<blockquote class="arnsmesu-testimonial__quote"><?php echo esc_html( $quote ); ?></blockquote>
							<footer class="arnsmesu-testimonial__footer">
								<?php if ( ! empty( $item['photo']['url'] ) ) : ?>
									<img class="arnsmesu-testimonial__photo" src="<?php echo esc_url( $item['photo']['url'] ); ?>"<?php echo ARNSMESU_Image_Loading::size_attributes( $item['photo'], 'full', 'lazy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Whole numbers. ?> alt="" loading="lazy" decoding="async">
								<?php endif; ?>
								<div class="arnsmesu-testimonial__person">
									<div class="arnsmesu-testimonial__name"><?php echo esc_html( $name ); ?></div>
									<?php if ( ! empty( $item['role'] ) ) : ?>
										<div class="arnsmesu-testimonial__role"><?php echo esc_html( $item['role'] ); ?></div>
									<?php endif; ?>
								</div>
								<?php if ( ! empty( $item['logo']['url'] ) ) : ?>
									<img class="arnsmesu-testimonial__logo" src="<?php echo esc_url( $item['logo']['url'] ); ?>"<?php echo ARNSMESU_Image_Loading::size_attributes( $item['logo'], 'full', 'lazy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Whole numbers. ?> alt="" loading="lazy" decoding="async">
								<?php endif; ?>
							</footer>
							<?php
							if ( $link ) :
								$external = ! empty( $item['link']['is_external'] );
								$rel      = array();
								if ( $external ) {
									$rel[] = 'noopener';
									$rel[] = 'noreferrer';
								}
								if ( ! empty( $item['link']['nofollow'] ) ) {
									$rel[] = 'nofollow';
								}
								/* translators: %s: testimonial author name. */
								$source_label = sprintf( __( 'View testimonial source for %s', 'arn-smart-site-utilities-for-elementor' ), $name );
								?>
								<a class="arnsmesu-testimonial__source" href="<?php echo esc_url( $link ); ?>"<?php
								if ( $external ) {
									echo ' target="_blank"';
								}
								if ( $rel ) {
									echo ' rel="' . esc_attr( implode( ' ', array_unique( $rel ) ) ) . '"';
								}
								echo $this->link_custom_attributes( $item['link'], array( 'href', 'target', 'rel', 'class', 'aria-label' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- link_custom_attributes() escapes every name and value.
								?> aria-label="<?php echo esc_attr( $source_label ); ?>"></a>
							<?php endif; ?>
						</article>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<?php
	}
}
