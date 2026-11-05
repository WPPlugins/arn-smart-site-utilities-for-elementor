<?php
/**
 * ARN Announcement Bar Elementor widget (VDX-F-052, Pro VDX-P-198): a bar
 * with a message, an optional button and a close button that the visitor's
 * browser remembers (no cookie; a changed message shows again).
 *
 * "Sticky at top" pins the bar to the top of the window and the page starts
 * below it.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Announcement_Bar extends ARNSMESU_Elementor_Widget_Base {

	/** Tags the message may use. */
	const MESSAGE_TAGS = array(
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'br'     => array(),
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
	);

	public function get_name() {
		return 'arnsmesu-announcement-bar';
	}

	public function get_title() {
		return __( 'ARN Announcement Bar', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-alert';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'announcement', 'bar', 'notice', 'promo', 'arn' );
	}

	public function get_style_depends() {
		self::register_assets();
		return array_merge( array( 'arnsmesu-announcement-bar' ), ARNSMESU_Icon_Library::style_handles() );
	}

	public function get_script_depends() {
		self::register_assets();
		return array( 'arnsmesu-announcement-bar-runtime' );
	}

	private static function register_assets() {
		if ( ! wp_style_is( 'arnsmesu-announcement-bar', 'registered' ) ) {
			wp_register_style( 'arnsmesu-announcement-bar', ARNSMESU_URL . 'assets/css/announcement-bar.css', array( 'arnsmesu-frontend' ), ARNSMESU_VERSION );
		}
		if ( ! wp_script_is( 'arnsmesu-announcement-bar-runtime', 'registered' ) ) {
			wp_register_script( 'arnsmesu-announcement-bar-runtime', ARNSMESU_URL . 'assets/js/announcement-bar.js', array( 'elementor-frontend', 'arnsmesu-frontend' ), ARNSMESU_VERSION, true );
		}
	}

	protected function register_controls() {
		$this->start_controls_section( 'message_section', array( 'label' => __( 'Message', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'message',
			array(
				'label'       => __( 'Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'default'     => __( '<strong>New:</strong> free shipping on every order this week.', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Bold, italic, line breaks and links are allowed.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control( 'icon', array( 'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::ICONS ) );
		$this->add_control( 'button_label', array( 'label' => __( 'Button Label', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Shop now', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'button_link', array( 'label' => __( 'Button Link', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::URL, 'placeholder' => 'https://', 'default' => array( 'url' => '#' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'display_section', array( 'label' => __( 'Display', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'position',
			array(
				'label'       => __( 'Position', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => 'inline',
				'options'     => array(
					'inline' => __( 'In page', 'arn-smart-site-utilities-for-elementor' ),
					'sticky' => __( 'Sticky at top', 'arn-smart-site-utilities-for-elementor' ),
				),
				'description' => __( 'Sticky at top pins the bar to the top of the window on the live page and the page starts below it. In the editor it stays in place.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control( 'allow_close', array( 'label' => __( 'Allow Closing', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control(
			'close_days',
			array(
				'label'       => __( 'Stay Closed For (days)', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'default'     => 7,
				'min'         => 0,
				'max'         => 365,
				'description' => __( 'Kept in the visitor\'s browser, no cookie. 0: until the browser tab is closed. A changed message shows again.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array( 'allow_close' => 'yes' ),
			)
		);
		$this->add_control( 'region_label', array( 'label' => __( 'Label for Screen Readers', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Announcement', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->end_controls_section();

		$this->register_style_controls();
	}

	private function register_style_controls() {
		$this->start_controls_section( 'bar_style', array( 'label' => __( 'Bar', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control(
			'preset',
			array(
				'label'   => __( 'Colors', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'dark',
				'options' => array(
					'dark'   => __( 'Dark', 'arn-smart-site-utilities-for-elementor' ),
					'accent' => __( 'Accent', 'arn-smart-site-utilities-for-elementor' ),
					'soft'   => __( 'Soft', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control( 'bar_bg', array( 'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-announcement' => '--arnsmesu-announcement-bg:{{VALUE}};' ) ) );
		$this->add_control( 'bar_color', array( 'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-announcement' => '--arnsmesu-announcement-color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'bar_typography', 'selector' => '{{WRAPPER}} .arnsmesu-announcement' ) );
		$this->add_responsive_control( 'bar_padding', array( 'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-announcement__inner' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_responsive_control(
			'bar_align',
			array(
				'label'     => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' ) ),
					'center'     => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'flex-end'   => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' ) ),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-announcement__inner' => 'justify-content:{{VALUE}};' ),
			)
		);
		$this->add_control( 'z_index', array( 'label' => __( 'Z-Index When Sticky', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'default' => 9990, 'selectors' => array( '{{WRAPPER}} .arnsmesu-announcement' => '--arnsmesu-announcement-z:{{VALUE}};' ), 'condition' => array( 'position' => 'sticky' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'button_style', array( 'label' => __( 'Button', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'button_bg', array( 'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-announcement__button' => 'background-color:{{VALUE}};' ) ) );
		$this->add_control( 'button_color', array( 'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-announcement__button' => 'color:{{VALUE}};' ) ) );
		$this->add_responsive_control( 'button_radius', array( 'label' => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', '%' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-announcement__button' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'close_style', array( 'label' => __( 'Close Button', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE, 'condition' => array( 'allow_close' => 'yes' ) ) );
		$this->add_control( 'close_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-announcement__close' => 'color:{{VALUE}};' ) ) );
		$this->end_controls_section();
	}

	protected function render() {
		$s       = $this->get_settings_for_display();
		$message = wp_kses( (string) ( $s['message'] ?? '' ), self::MESSAGE_TAGS );
		$classes = array( 'arnsmesu-announcement', 'arnsmesu-announcement--' . ( in_array( $s['preset'] ?? 'dark', array( 'dark', 'accent', 'soft' ), true ) ? $s['preset'] : 'dark' ), 'sticky' === ( $s['position'] ?? '' ) ? 'arnsmesu-announcement--sticky' : 'arnsmesu-announcement--inline' );
		$this->add_render_attribute(
			'bar',
			array(
				'class'                      => $classes,
				'role'                       => 'region',
				'aria-label'                 => '' !== trim( (string) ( $s['region_label'] ?? '' ) ) ? $s['region_label'] : __( 'Announcement', 'arn-smart-site-utilities-for-elementor' ),
				'data-arnsmesu-announcement' => '',
			)
		);
		if ( 'yes' === ( $s['allow_close'] ?? '' ) ) {
			// The key is built as ARN Smart Vendix builds it (no coupon, no countdown), so a closed bar stays closed after moving to Pro.
			$this->add_render_attribute(
				'bar',
				array(
					'data-close-key'  => $this->get_id() . '-' . substr( md5( $message . '|' . ( $s['button_label'] ?? '' ) . '||' ), 0, 8 ),
					'data-close-days' => max( 0, min( 365, (int) ( $s['close_days'] ?? 7 ) ) ),
				)
			);
		}
		echo '<div ' . $this->get_render_attribute_string( 'bar' ) . '><div class="arnsmesu-announcement__inner">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes the render attributes.
		if ( ! empty( $s['icon']['value'] ) ) {
			echo '<span class="arnsmesu-announcement__icon" aria-hidden="true">';
			\Elementor\Icons_Manager::render_icon( $s['icon'], array( 'aria-hidden' => 'true' ) );
			echo '</span>';
		}
		if ( '' !== trim( $message ) ) {
			echo '<span class="arnsmesu-announcement__text">' . $message . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered with wp_kses() above.
		}
		$label = trim( (string) ( $s['button_label'] ?? '' ) );
		if ( '' !== $label && ! empty( $s['button_link']['url'] ) ) {
			$this->add_render_attribute( 'button', 'class', 'arnsmesu-announcement__button' );
			$this->add_link_attributes( 'button', $s['button_link'] );
			echo '<a ' . $this->get_render_attribute_string( 'button' ) . '>' . esc_html( $label ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes the render attributes.
		}
		echo '</div>';
		if ( 'yes' === ( $s['allow_close'] ?? '' ) ) {
			echo '<button type="button" class="arnsmesu-announcement__close" data-arnsmesu-announcement-close aria-label="' . esc_attr__( 'Close announcement', 'arn-smart-site-utilities-for-elementor' ) . '"><span aria-hidden="true">&times;</span></button>';
		}
		echo '</div>';
	}
}
