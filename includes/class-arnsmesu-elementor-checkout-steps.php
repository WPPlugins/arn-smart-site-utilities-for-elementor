<?php
/**
 * ARN Checkout Steps Elementor widget (Invoices & Tracking, 4.0.0): Cart →
 * Checkout → Order received on WooCommerce's cart, checkout (the pay for order
 * page too) and order received pages, built with Elementor. The current step
 * comes from the page; done steps get a check mark, and on the checkout the cart
 * step links back to the cart. Phones name only the current step; screen
 * readers hear every name. On other pages it prints nothing (the editor shows a
 * note).
 *
 * The settings have the names and defaults of the ARN Checkout Steps widget of
 * ARN Smart Vendix. Registered by ARNSMESU_Plugin::register_elementor_widgets()
 * while WooCommerce is active (ARNSMESU_Woo_Order_Tools::registers_widget()). The
 * stylesheet (assets/css/checkout-steps.css) is registered when a page uses the
 * widget and loads only there.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Checkout_Steps extends ARNSMESU_Elementor_Widget_Base {

	/** The steps, in their order. */
	const STEPS = array( 'cart', 'checkout', 'order-received' );

	public function get_name() {
		return 'arnsmesu-checkout-steps';
	}

	public function get_title() {
		return __( 'ARN Checkout Steps', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-navigation-horizontal';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'cart', 'checkout', 'steps', 'progress', 'order received', 'woocommerce', 'arn' );
	}

	public function get_style_depends() {
		if ( ! wp_style_is( 'arnsmesu-checkout-steps', 'registered' ) ) {
			wp_register_style( 'arnsmesu-checkout-steps', ARNSMESU_URL . 'assets/css/checkout-steps.css', array( 'arnsmesu-frontend' ), ARNSMESU_VERSION );
		}
		return array( 'arnsmesu-checkout-steps' );
	}

	/** The names of the steps, the defaults of their settings. */
	private static function default_labels() {
		return array(
			'cart'           => __( 'Cart', 'arn-smart-site-utilities-for-elementor' ),
			'checkout'       => __( 'Checkout', 'arn-smart-site-utilities-for-elementor' ),
			'order-received' => __( 'Order received', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/** The setting of a step's name. */
	private static function label_setting( $step ) {
		return str_replace( '-', '_', $step ) . '_label';
	}

	/**
	 * The step of the page WooCommerce draws: order-received, checkout (the pay
	 * for order page too) or cart; '' elsewhere.
	 *
	 * @return string
	 */
	public static function current_step() {
		if ( ! function_exists( 'is_cart' ) ) {
			return '';
		}
		if ( is_order_received_page() ) {
			return 'order-received';
		}
		if ( is_checkout() ) {
			return 'checkout';
		}
		return is_cart() ? 'cart' : '';
	}

	protected function register_controls() {
		$this->start_controls_section( 'section_steps', array( 'label' => __( 'Steps', 'arn-smart-site-utilities-for-elementor' ) ) );
		foreach ( self::default_labels() as $step => $label ) {
			$this->add_control(
				self::label_setting( $step ),
				array(
					'label'   => $label,
					'type'    => \Elementor\Controls_Manager::TEXT,
					'default' => $label,
				)
			);
		}
		$this->add_control(
			'steps_note',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'The current step comes from the page: the cart, the checkout (and the pay for order page) or the order received page. On the checkout the cart step links back to the cart. Phones name only the current step.', 'arn-smart-site-utilities-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_steps',
			array(
				'label' => __( 'Steps', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'accent',
			array(
				'label'     => __( 'Current and done steps', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-checkout-steps' => '--arnsmesu-steps-accent: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$page    = self::current_step();
		$current = array_search( $page, self::STEPS, true );
		if ( false === $current ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="arnsmesu-checkout-steps__note">' . esc_html__( 'The steps show on the cart, checkout and order received pages of WooCommerce. Place this widget on those pages.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			}
			return;
		}
		$settings = $this->get_settings_for_display();
		$labels   = self::default_labels();
		echo '<nav class="arnsmesu-checkout-steps" aria-label="' . esc_attr__( 'Checkout steps', 'arn-smart-site-utilities-for-elementor' ) . '"><ol class="arnsmesu-checkout-steps__list">';
		foreach ( self::STEPS as $index => $step ) {
			$name  = trim( (string) ( $settings[ self::label_setting( $step ) ] ?? '' ) );
			$name  = '' !== $name ? $name : $labels[ $step ];
			$state = '';
			// The number of a step to come and of the current one; a done step gets a check mark from the stylesheet.
			$inner = '<span class="arnsmesu-checkout-steps__marker" aria-hidden="true">' . ( $index < $current ? '' : esc_html( number_format_i18n( $index + 1 ) ) ) . '</span>'
				. '<span class="arnsmesu-checkout-steps__label">' . esc_html( $name ) . '</span>';
			if ( $index < $current ) {
				$state  = ' is-done';
				$inner .= '<span class="arnsmesu-checkout-steps__state">' . esc_html__( '(completed)', 'arn-smart-site-utilities-for-elementor' ) . '</span>';
			} elseif ( $index === $current ) {
				$state = ' is-current';
			}
			// Only the checkout goes back, to the cart: once the order is placed the cart is empty.
			if ( 'cart' === $step && 'checkout' === $page ) {
				$inner = '<a class="arnsmesu-checkout-steps__link" href="' . esc_url( wc_get_cart_url() ) . '">' . $inner . '</a>';
			}
			echo '<li class="arnsmesu-checkout-steps__step' . esc_attr( $state ) . '"' . ( $index === $current ? ' aria-current="step"' : '' ) . '>' . $inner . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		}
		echo '</ol></nav>';
	}
}
