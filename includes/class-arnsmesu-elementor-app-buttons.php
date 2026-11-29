<?php
/**
 * ARN App Buttons Elementor widget (4.0.0, Software & App): App Store and Google
 * Play buttons with the store mark from the bundled SVG files
 * (assets/img/app-badges/), in a dark, light or outlined look, side by side or
 * stacked. Only a store with a link gets a button; its visible text ("Download on
 * the App Store") is its accessible name.
 *
 * A copy of the ARN Smart Vendix widget with the same controls and defaults; the
 * QR code of the app link stays in Vendix. The stylesheet (assets/css/app-buttons.css)
 * is registered when a page uses the widget and loads only there.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_App_Buttons extends ARNSMESU_Elementor_Widget_Base {

	/** Stores in button order: setting prefix => bundled SVG file of the store mark. */
	const STORES = array(
		'app_store'   => 'app-store.svg',
		'google_play' => 'google-play.svg',
	);

	/** @var array<string,string> Store marks read from their files, once per request. */
	private static $marks = array();

	public function get_name() {
		return 'arnsmesu-app-buttons';
	}

	public function get_title() {
		return __( 'ARN App Buttons', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-device-mobile';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'app', 'app store', 'google play', 'download', 'badge', 'mobile', 'arn' );
	}

	public function get_style_depends() {
		self::register_assets();
		return array( 'arnsmesu-app-buttons' );
	}

	/** The stylesheet, registered the first time a page asks for the widget. */
	private static function register_assets() {
		if ( ! wp_style_is( 'arnsmesu-app-buttons', 'registered' ) ) {
			wp_register_style( 'arnsmesu-app-buttons', ARNSMESU_URL . 'assets/css/app-buttons.css', array( 'arnsmesu-frontend' ), ARNSMESU_VERSION );
		}
	}

	protected function register_controls() {
		$this->start_controls_section( 'stores_section', array( 'label' => __( 'App Stores', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'app_store_url',
			array(
				'label'       => __( 'App Store Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://apps.apple.com/app/…',
				'default'     => array(
					'url'         => '#',
					'is_external' => 'on',
				),
				'description' => __( 'Empty: no App Store button.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'app_store_caption',
			array(
				'label'   => __( 'App Store Small Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Download on the', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'app_store_label',
			array(
				'label'   => __( 'App Store Name', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => 'App Store',
			)
		);
		$this->add_control(
			'google_play_url',
			array(
				'label'       => __( 'Google Play Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://play.google.com/store/apps/details?id=…',
				'default'     => array(
					'url'         => '#',
					'is_external' => 'on',
				),
				'description' => __( 'Empty: no Google Play button.', 'arn-smart-site-utilities-for-elementor' ),
				'separator'   => 'before',
			)
		);
		$this->add_control(
			'google_play_caption',
			array(
				'label'   => __( 'Google Play Small Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Get it on', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'google_play_label',
			array(
				'label'   => __( 'Google Play Name', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => 'Google Play',
			)
		);
		$this->add_sample_marker();
		$this->end_controls_section();

		$this->start_controls_section( 'layout_section', array( 'label' => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'badge_style',
			array(
				'label'   => __( 'Look', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'dark',
				'options' => array(
					'dark'    => __( 'Dark', 'arn-smart-site-utilities-for-elementor' ),
					'light'   => __( 'Light', 'arn-smart-site-utilities-for-elementor' ),
					'outline' => __( 'Outline', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Buttons', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'row',
				'options' => array(
					'row'   => __( 'Side by side', 'arn-smart-site-utilities-for-elementor' ),
					'stack' => __( 'Stacked', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_responsive_control(
			'align',
			array(
				'label'     => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'start' ),
					),
					'center'     => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'end' ),
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-app-buttons' => '--arnsmesu-app-align: {{VALUE}};',
				),
			)
		);
		$this->end_controls_section();

		$this->register_style_controls();
	}

	private function register_style_controls() {
		$this->start_controls_section(
			'badge_style_section',
			array(
				'label' => __( 'Buttons', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'badge_height',
			array(
				'label'      => __( 'Height', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 36,
						'max' => 80,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-app-buttons' => '--arnsmesu-app-height: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->add_responsive_control(
			'badge_gap',
			array(
				'label'      => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 48,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .arnsmesu-app-buttons' => '--arnsmesu-app-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->add_control(
			'badge_background',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-app-buttons__badge' => 'background-color: {{VALUE}};',
				),
			)
		);
		$this->add_control(
			'badge_text_color',
			array(
				'label'     => __( 'Text and Mark', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-app-buttons__badge' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_control(
			'badge_border_color',
			array(
				'label'     => __( 'Border', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-app-buttons__badge' => 'border-color: {{VALUE}};',
				),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * The store mark of a bundled SVG file, kept to the shapes a mark needs.
	 *
	 * @param string $file File under assets/img/app-badges/.
	 * @return string
	 */
	private static function mark( $file ) {
		if ( ! isset( self::$marks[ $file ] ) ) {
			$path                 = ARNSMESU_PATH . 'assets/img/app-badges/' . $file;
			$svg                  = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A bundled file of the plugin.
			self::$marks[ $file ] = wp_kses( $svg, self::svg_tags() );
		}
		return self::$marks[ $file ];
	}

	/**
	 * Tags and attributes a store mark may keep; wp_kses() compares attribute names
	 * in lower case.
	 *
	 * @return array
	 */
	private static function svg_tags() {
		return array(
			'svg'  => array(
				'xmlns'       => true,
				'class'       => true,
				'width'       => true,
				'height'      => true,
				'viewbox'     => true,
				'fill'        => true,
				'aria-hidden' => true,
				'focusable'   => true,
			),
			'path' => array(
				'd'    => true,
				'fill' => true,
			),
		);
	}

	/**
	 * A link setting that leads somewhere: its URL, '' for an empty link.
	 *
	 * @param mixed $link URL setting.
	 * @return string
	 */
	private static function link_url( $link ) {
		return is_array( $link ) && isset( $link['url'] ) && is_string( $link['url'] ) ? trim( $link['url'] ) : '';
	}

	protected function render() {
		$s       = $this->get_settings_for_display();
		$buttons = '';
		foreach ( self::STORES as $store => $file ) {
			$link = is_array( $s[ $store . '_url' ] ?? null ) ? $s[ $store . '_url' ] : array();
			// An address esc_url() refuses (javascript: and the like) gives no button.
			$url = esc_url( self::link_url( $link ) );
			if ( '' === $url ) {
				continue;
			}
			$caption  = trim( (string) ( $s[ $store . '_caption' ] ?? '' ) );
			$label    = trim( (string) ( $s[ $store . '_label' ] ?? '' ) );
			$external = ! empty( $link['is_external'] );
			$rel      = array();
			if ( $external ) {
				$rel[] = 'noopener';
			}
			if ( ! empty( $link['nofollow'] ) ) {
				$rel[] = 'nofollow';
			}
			$buttons .= '<a class="arnsmesu-app-buttons__badge arnsmesu-app-buttons__badge--' . esc_attr( str_replace( '_', '-', $store ) ) . '" href="' . $url . '"'
				. ( $external ? ' target="_blank"' : '' )
				. ( $rel ? ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"' : '' )
				. '>'
				. '<span class="arnsmesu-app-buttons__mark">' . self::mark( $file ) . '</span>'
				. '<span class="arnsmesu-app-buttons__text">'
				. ( '' !== $caption ? '<small>' . esc_html( $caption ) . '</small> ' : '' )
				. '<strong>' . esc_html( $label ) . '</strong>'
				. '</span>'
				. ( $external ? '<span class="elementor-screen-only"> ' . esc_html__( '(opens in a new tab)', 'arn-smart-site-utilities-for-elementor' ) . '</span>' : '' )
				. '</a>';
		}
		if ( '' === $buttons ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="arnsmesu-app-buttons__empty">' . esc_html__( 'Add the App Store or Google Play link of your app.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			}
			return;
		}
		$look   = in_array( $s['badge_style'] ?? 'dark', array( 'dark', 'light', 'outline' ), true ) ? $s['badge_style'] : 'dark';
		$layout = 'stack' === ( $s['layout'] ?? 'row' ) ? 'stack' : 'row';
		echo '<div class="arnsmesu-app-buttons arnsmesu-app-buttons--' . esc_attr( $look ) . ' arnsmesu-app-buttons--' . esc_attr( $layout ) . '">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every part is escaped above; the marks pass wp_kses().
		echo '<div class="arnsmesu-app-buttons__badges">' . $buttons . '</div>';
		echo '</div>';
	}
}
