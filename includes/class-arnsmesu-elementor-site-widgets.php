<?php
/** Reusable Elementor widgets for theme and third-party Header/Footer templates. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class ARNSMESU_Elementor_Site_Logo extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-site-logo'; }
	public function get_title() { return __( 'ARN Site Logo', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-site-logo'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_style_depends() { return array( 'arnsmesu-site-widgets' ); }

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Logo', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'source', array( 'label' => __( 'Source', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'global', 'options' => array( 'global' => __( 'Global Company Logo', 'arn-smart-site-utilities-for-elementor' ), 'wordpress' => __( 'WordPress Custom Logo', 'arn-smart-site-utilities-for-elementor' ), 'custom' => __( 'Custom Image', 'arn-smart-site-utilities-for-elementor' ) ) ) );
		$this->add_control( 'image', array( 'label' => __( 'Custom Logo', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::MEDIA, 'condition' => array( 'source' => 'custom' ) ) );
		$this->add_control( 'link_home', array( 'label' => __( 'Link to Home Page', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'alt', array( 'label' => __( 'Alt Text Override', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT ) );
		$this->end_controls_section();

		$this->start_controls_section( 'style', array( 'label' => __( 'Logo', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'text_color', array( 'label' => __( 'Fallback Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-site-logo__text' => 'color:{{VALUE}};' ) ) );
		$this->add_responsive_control( 'width', array( 'label' => __( 'Width', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'size_units' => array( 'px', '%', 'vw' ), 'range' => array( 'px' => array( 'min' => 20, 'max' => 600 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-site-logo img' => 'width:{{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'alignment', array( 'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE, 'options' => array( 'flex-start' => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' ) ), 'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ), 'flex-end' => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' ) ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-site-logo' => 'justify-content:{{VALUE}};' ) ) );
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		$url = '';
		$id = 0;
		if ( 'custom' === $s['source'] ) { $url = $s['image']['url'] ?? ''; $id = absint( $s['image']['id'] ?? 0 ); }
		if ( 'wordpress' === $s['source'] ) { $id = absint( get_theme_mod( 'custom_logo' ) ); $url = $id ? wp_get_attachment_image_url( $id, 'full' ) : ''; }
		if ( 'global' === $s['source'] ) {
			$settings = ARNSMESU_Admin::get_settings();
			$url = $settings['global_company_logo'];
			if ( ! $url ) {
				$id  = absint( get_theme_mod( 'custom_logo' ) );
				$url = $id ? wp_get_attachment_image_url( $id, 'full' ) : '';
			}
		}
		$alt = trim( (string) ( $s['alt'] ?? '' ) );
		if ( '' === $alt && $id ) { $alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true ); }
		if ( '' === $alt ) { $alt = get_bloginfo( 'name' ); }
		echo '<div class="arnsmesu-site-logo">';
		if ( 'yes' === ( $s['link_home'] ?? '' ) ) { echo '<a href="' . esc_url( home_url( '/' ) ) . '" rel="home">'; }
		if ( $url ) { echo '<img src="' . esc_url( $url ) . '"' . ARNSMESU_Image_Loading::size_attributes( array( 'id' => $id, 'url' => $url ), 'full', 'logo' ) . ' alt="' . esc_attr( $alt ) . '">'; } else { echo '<span class="arnsmesu-site-logo__text">' . esc_html( get_bloginfo( 'name' ) ) . '</span>'; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Whole numbers and fixed words.
		if ( 'yes' === ( $s['link_home'] ?? '' ) ) { echo '</a>'; }
		echo '</div>';
	}
}

final class ARNSMESU_Elementor_Navigation_Menu extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-navigation-menu'; }
	public function get_title() { return __( 'ARN Navigation Menu', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-nav-menu'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_style_depends() { return array( 'arnsmesu-site-widgets' ); }
	public function get_script_depends() { return array( 'arnsmesu-site-widgets-runtime' ); }

	/** Item style presets shared by the Header and Inner menu types. */
	private static function style_presets() {
		return array(
			'plain'          => __( 'Plain Text', 'arn-smart-site-utilities-for-elementor' ),
			'divider'        => __( 'Text With Dividers', 'arn-smart-site-utilities-for-elementor' ),
			'underline'      => __( 'Underline', 'arn-smart-site-utilities-for-elementor' ),
			'underline-track' => __( 'Underline With Baseline', 'arn-smart-site-utilities-for-elementor' ),
			'outline'        => __( 'Outline Pill', 'arn-smart-site-utilities-for-elementor' ),
			'soft'           => __( 'Soft Pill', 'arn-smart-site-utilities-for-elementor' ),
			'solid'          => __( 'Solid Pill', 'arn-smart-site-utilities-for-elementor' ),
			'segment-light'  => __( 'Segmented — Light', 'arn-smart-site-utilities-for-elementor' ),
			'segment-tint'   => __( 'Segmented — Tinted', 'arn-smart-site-utilities-for-elementor' ),
			'segment-solid'  => __( 'Segmented — Solid', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	protected function register_controls() {
		$menus = array( '' => __( 'Automatic — First Available Menu', 'arn-smart-site-utilities-for-elementor' ) );
		foreach ( wp_get_nav_menus() as $menu ) {
			$menus[ $menu->term_id ] = $menu->name;
		}

		$this->start_controls_section( 'content', array( 'label' => __( 'Navigation', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'menu_type',
			array(
				'label'       => __( 'Menu Type', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => 'header',
				'options'     => array(
					'header' => __( 'Header Menu', 'arn-smart-site-utilities-for-elementor' ),
					'inner'  => __( 'Inner Page Menu', 'arn-smart-site-utilities-for-elementor' ),
				),
				'description' => __( 'Inner Page Menu is a single-level menu for sections and sub pages; it shows top-level items only.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'source',
			array(
				'label'   => __( 'Items', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'menu',
				'options' => array(
					'menu'   => __( 'WordPress Menu', 'arn-smart-site-utilities-for-elementor' ),
					'custom' => __( 'Custom Links', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'menu',
			array(
				'label'     => __( 'WordPress Menu', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'options'   => $menus,
				'condition' => array( 'source' => 'menu' ),
			)
		);

		$item = new \Elementor\Repeater();
		$item->add_control(
			'label',
			array(
				'label'       => __( 'Label', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Menu Item', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
			)
		);
		$item->add_control(
			'link',
			array(
				'label'       => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'dynamic'     => array( 'active' => true ),
				'placeholder' => __( 'https://your-site.com/page/', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'The item is shown as active on the page it links to.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'items',
			array(
				'label'       => __( 'Links', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $item->get_controls(),
				'title_field' => '{{{ label }}}',
				'default'     => array(
					array( 'label' => __( 'Overview', 'arn-smart-site-utilities-for-elementor' ) ),
					array( 'label' => __( 'Features', 'arn-smart-site-utilities-for-elementor' ) ),
					array( 'label' => __( 'Pricing', 'arn-smart-site-utilities-for-elementor' ) ),
				),
				'condition'   => array( 'source' => 'custom' ),
			)
		);

		$this->add_control(
			'inner_mobile',
			array(
				'label'       => __( 'When Items Do Not Fit', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => 'scroll',
				'options'     => array(
					'scroll'   => __( 'Scroll Sideways', 'arn-smart-site-utilities-for-elementor' ),
					'wrap'     => __( 'Wrap to Next Line', 'arn-smart-site-utilities-for-elementor' ),
					'collapse' => __( 'Collapse to Menu Button', 'arn-smart-site-utilities-for-elementor' ),
				),
				'separator'   => 'before',
				'condition'   => array( 'menu_type' => 'inner' ),
			)
		);
		$this->add_control(
			'collapse',
			array(
				'label'      => __( 'Mobile Menu Starts At', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SELECT,
				'default'    => 'tablet',
				'options'    => array(
					'tablet' => __( 'Tablet — 1024px', 'arn-smart-site-utilities-for-elementor' ),
					'mobile' => __( 'Mobile — 767px', 'arn-smart-site-utilities-for-elementor' ),
					'always' => __( 'Always Collapsed', 'arn-smart-site-utilities-for-elementor' ),
				),
				'conditions' => $this->collapse_conditions(),
			)
		);
		$this->add_control(
			'toggle_label',
			array(
				'label'      => __( 'Toggle Label', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::TEXT,
				'default'    => __( 'Menu', 'arn-smart-site-utilities-for-elementor' ),
				'conditions' => $this->collapse_conditions(),
			)
		);
		$this->add_control(
			'submenu_indicator',
			array(
				'label'        => __( 'Show Submenu Indicator', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'menu_type' => 'header',
					'source'    => 'menu',
				),
			)
		);
		$this->add_control(
			'nav_label',
			array(
				'label'       => __( 'Accessible Name', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => __( 'Primary navigation', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Read by screen readers. Leave empty for "Primary navigation" or "Section navigation".', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'style_menu', array( 'label' => __( 'Menu', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control(
			'style_preset',
			array(
				'label'   => __( 'Item Style', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'plain',
				'options' => self::style_presets(),
			)
		);
		$this->add_responsive_control(
			'alignment',
			array(
				'label'                => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'                 => \Elementor\Controls_Manager::CHOOSE,
				'options'              => array(
					'start'   => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-h-align-', 'start' ),
					),
					'center'  => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'end'     => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-h-align-', 'end' ),
					),
					'stretch' => array(
						'title' => __( 'Stretch', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-h-align-stretch',
					),
				),
				'selectors_dictionary' => array(
					'start'   => '--arnsmesu-nav-margin-start:0;--arnsmesu-nav-margin-end:auto;--arnsmesu-nav-grow:0;--arnsmesu-nav-justify:flex-start;',
					'center'  => '--arnsmesu-nav-margin-start:auto;--arnsmesu-nav-margin-end:auto;--arnsmesu-nav-grow:0;--arnsmesu-nav-justify:center;',
					'end'     => '--arnsmesu-nav-margin-start:auto;--arnsmesu-nav-margin-end:0;--arnsmesu-nav-grow:0;--arnsmesu-nav-justify:flex-end;',
					'stretch' => '--arnsmesu-nav-margin-start:0;--arnsmesu-nav-margin-end:0;--arnsmesu-nav-grow:1;--arnsmesu-nav-justify:stretch;',
				),
				'selectors'            => array( '{{WRAPPER}} .arnsmesu-navigation' => '{{VALUE}}' ),
			)
		);
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'typography', 'selector' => '{{WRAPPER}} .arnsmesu-nav-menu a' ) );
		$this->add_responsive_control(
			'gap',
			array(
				'label'     => __( 'Item Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-nav-menu' => '--arnsmesu-nav-gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'item_padding',
			array(
				'label'      => __( 'Item Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-item-padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'item_radius',
			array(
				'label'     => __( 'Item Corner Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-radius:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'line_width',
			array(
				'label'       => __( 'Border / Line Thickness', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 8 ) ),
				'description' => __( 'Underline styles: the line under the item. Text With Dividers: the divider line. Other styles: the item border. Colors are in the Normal, Hover and Active tabs below.', 'arn-smart-site-utilities-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-line:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'track_padding',
			array(
				'label'     => __( 'Track Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 12 ) ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-track-padding:{{SIZE}}{{UNIT}};' ),
				'condition' => array( 'style_preset' => array( 'segment-light', 'segment-tint', 'segment-solid' ) ),
			)
		);
		$this->add_control(
			'accent_color',
			array(
				'label'       => __( 'Accent Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::COLOR,
				'description' => __( 'Default color of the active item (underline, outline, pill) when the Active tab is left empty. Defaults to the site accent color.', 'arn-smart-site-utilities-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-accent:{{VALUE}};' ),
				'separator'   => 'before',
			)
		);
		$this->add_control(
			'track_color',
			array(
				'label'       => __( 'Track / Line Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::COLOR,
				'description' => __( 'The underline baseline and the segmented background.', 'arn-smart-site-utilities-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-track:{{VALUE}};' ),
				'condition'   => array( 'style_preset' => array( 'underline-track', 'segment-light', 'segment-tint', 'segment-solid' ) ),
			)
		);

		$this->start_controls_tabs( 'item_states' );
		$this->start_controls_tab( 'item_normal', array( 'label' => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'color',
			array(
				'label'     => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'item_background',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-bg:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'line_color',
			array(
				'label'     => __( 'Border / Line Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-line-color:{{VALUE}};' ),
			)
		);
		$this->end_controls_tab();
		$this->start_controls_tab( 'item_hover', array( 'label' => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'hover_color',
			array(
				'label'     => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-hover-color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'hover_background',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-hover-bg:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'hover_line_color',
			array(
				'label'     => __( 'Border / Line Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-hover-line-color:{{VALUE}};' ),
			)
		);
		$this->end_controls_tab();
		$this->start_controls_tab( 'item_active', array( 'label' => __( 'Active', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'active_color',
			array(
				'label'     => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-active-color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'active_background',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-active-bg:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'active_line_color',
			array(
				'label'     => __( 'Border / Line Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-active-line-color:{{VALUE}};' ),
			)
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_control(
			'dropdown_background',
			array(
				'label'       => __( 'Dropdown Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::COLOR,
				'description' => __( 'Sub menus and the panel opened by the menu button.', 'arn-smart-site-utilities-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .arnsmesu-navigation' => '--arnsmesu-nav-dropdown-bg:{{VALUE}};' ),
				'separator'   => 'before',
			)
		);
		$this->add_control(
			'dropdown_color',
			array(
				'label'     => __( 'Dropdown Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-nav-menu .sub-menu a,{{WRAPPER}} .arnsmesu-navigation.is-open .arnsmesu-nav-menu li:not(.current-menu-item) > a' => 'color:{{VALUE}};' ),
			)
		);
		$this->end_controls_section();
	}

	/** The menu button is used by every header menu and by inner menus set to collapse. */
	private function collapse_conditions() {
		return array(
			'relation' => 'or',
			'terms'    => array(
				array(
					'name'     => 'menu_type',
					'operator' => '==',
					'value'    => 'header',
				),
				array(
					'name'     => 'inner_mobile',
					'operator' => '==',
					'value'    => 'collapse',
				),
			),
		);
	}

	protected function render() {
		$s        = $this->get_settings_for_display();
		$is_inner = 'inner' === ( $s['menu_type'] ?? 'header' );
		$custom   = 'custom' === ( $s['source'] ?? 'menu' );
		$menu_id  = 0;

		if ( $custom ) {
			if ( empty( $s['items'] ) || ! is_array( $s['items'] ) ) {
				self::editor_notice( __( 'Navigation Menu: add at least one link under Links.', 'arn-smart-site-utilities-for-elementor' ) );
				return;
			}
		} else {
			$menu_id = absint( $s['menu'] ?? 0 );
			// A translated page keeps its original's menu: the menu of the visitor's language (VDX-D-03).
			if ( $menu_id && class_exists( 'ARNSMESU_Multilingual_Ids' ) ) {
				$menu_ids = ARNSMESU_Multilingual_Ids::ids( array( $menu_id ), 'nav_menu' );
				$menu_id  = $menu_ids[0];
			}
			if ( ! $menu_id ) {
				$available_menus = wp_get_nav_menus();
				$menu_id         = ! empty( $available_menus[0]->term_id ) ? absint( $available_menus[0]->term_id ) : 0;
			}
			if ( ! $menu_id ) {
				self::editor_notice( __( 'Navigation Menu: this site has no WordPress menu yet. Create one in Appearance → Menus, or set Items to Custom Links.', 'arn-smart-site-utilities-for-elementor' ) );
				return;
			}
		}

		$preset = (string) ( $s['style_preset'] ?? 'plain' );
		if ( ! array_key_exists( $preset, self::style_presets() ) ) {
			$preset = 'plain';
		}
		$overflow = $is_inner ? (string) ( $s['inner_mobile'] ?? 'scroll' ) : 'collapse';
		if ( ! in_array( $overflow, array( 'scroll', 'wrap', 'collapse' ), true ) ) {
			$overflow = 'scroll';
		}

		$id      = 'arnsmesu-navigation-' . $this->get_id();
		$classes = array(
			'arnsmesu-navigation',
			'arnsmesu-navigation--' . ( $is_inner ? 'inner' : 'header' ),
			'arnsmesu-navigation--style-' . $preset,
		);
		if ( 'collapse' === $overflow ) {
			$classes[] = 'arnsmesu-navigation--collapse-' . sanitize_html_class( $s['collapse'] ?? 'tablet' );
		} else {
			$classes[] = 'arnsmesu-navigation--' . $overflow;
		}
		if ( ! $is_inner && ! $custom && 'yes' === ( $s['submenu_indicator'] ?? '' ) ) {
			$classes[] = 'arnsmesu-navigation--indicators';
		}

		$label = trim( (string) ( $s['nav_label'] ?? '' ) );
		if ( '' === $label ) {
			$label = $is_inner ? __( 'Section navigation', 'arn-smart-site-utilities-for-elementor' ) : __( 'Primary navigation', 'arn-smart-site-utilities-for-elementor' );
		}

		echo '<nav class="' . esc_attr( implode( ' ', $classes ) ) . '" aria-label="' . esc_attr( $label ) . '" data-arnsmesu-navigation-menu>';
		if ( 'collapse' === $overflow ) {
			echo '<button class="arnsmesu-nav-toggle" type="button" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">';
			echo '<span class="arnsmesu-nav-toggle__icon" aria-hidden="true"><i></i><i></i><i></i></span>';
			echo '<span>' . esc_html( $s['toggle_label'] ?? __( 'Menu', 'arn-smart-site-utilities-for-elementor' ) ) . '</span>';
			echo '</button>';
		}
		echo '<div id="' . esc_attr( $id ) . '" class="arnsmesu-navigation__panel">';
		if ( $custom ) {
			$this->render_custom_items( $s['items'] );
		} else {
			wp_nav_menu(
				array(
					'menu'        => $menu_id,
					// A fixed ID: without it WordPress counts the menu's earlier copies in the request (menu-main, menu-main-2).
					'menu_id'     => $id . '-menu',
					'container'   => false,
					'menu_class'  => 'arnsmesu-nav-menu',
					'fallback_cb' => false,
					'depth'       => $is_inner ? 1 : 3,
				)
			);
		}
		echo '</div></nav>';
	}

	/**
	 * Tells the editor why the menu is empty. Visitors get nothing, as before.
	 *
	 * @param string $text Notice text.
	 */
	private static function editor_notice( $text ) {
		if ( \Elementor\Plugin::$instance->editor && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			echo '<div class="arnsmesu-widget-notice">' . esc_html( $text ) . '</div>';
		}
	}

	/** Prints repeater links with the same markup and classes as a WordPress menu. */
	private function render_custom_items( array $items ) {
		echo '<ul class="arnsmesu-nav-menu">';
		foreach ( $items as $index => $item ) {
			$label = trim( (string) ( $item['label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}
			$link    = is_array( $item['link'] ?? null ) ? $item['link'] : array();
			$url     = (string) ( $link['url'] ?? '' );
			$current = '' !== $url && self::is_current_url( $url );
			$key     = 'arnsmesu_nav_item_' . $index;

			if ( '' !== $url ) {
				$this->add_link_attributes( $key, $link );
			}
			if ( $current ) {
				$this->add_render_attribute( $key, 'aria-current', 'page' );
			}

			echo '<li class="menu-item' . ( $current ? ' current-menu-item' : '' ) . '">';
			echo '<a ' . $this->get_render_attribute_string( $key ) . '>' . esc_html( $label ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes render attributes.
			echo '</li>';
		}
		echo '</ul>';
	}

	/** True when a custom link points to the page being viewed (same host, path and query values). */
	private static function is_current_url( $url ) {
		if ( '#' === substr( $url, 0, 1 ) ) {
			return false;
		}
		$link = wp_parse_url( $url );
		if ( ! is_array( $link ) ) {
			return false;
		}
		$site_host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( ! empty( $link['host'] ) && strtolower( $link['host'] ) !== strtolower( $site_host ) ) {
			return false;
		}

		$request      = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$current_path = (string) wp_parse_url( $request, PHP_URL_PATH );
		$link_path    = (string) ( $link['path'] ?? '/' );
		if ( '' === $link_path || '/' !== substr( $link_path, 0, 1 ) ) {
			return false;
		}
		if ( untrailingslashit( rawurldecode( $link_path ) ) !== untrailingslashit( rawurldecode( $current_path ) ) ) {
			return false;
		}

		if ( ! empty( $link['query'] ) ) {
			wp_parse_str( $link['query'], $link_args );
			foreach ( $link_args as $name => $value ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only exact comparison with the requested URL; the value is never stored or printed.
				if ( ! isset( $_GET[ $name ] ) || ! is_scalar( $_GET[ $name ] ) || ! is_scalar( $value ) || (string) wp_unslash( $_GET[ $name ] ) !== (string) $value ) {
					return false;
				}
			}
		}
		return true;
	}
}

/** Editable, accessible search for Elementor header templates. */
final class ARNSMESU_Elementor_Header_Search extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-header-search'; }
	public function get_title() { return __( 'ARN Header Search', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-search'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_style_depends() { return array_merge( array( 'arnsmesu-site-widgets' ), ARNSMESU_Live_Search::editor_depends() ); }
	public function get_script_depends() {
		return ARNSMESU_Live_Search::editor_depends();
	}
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Search', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'placeholder', array( 'label' => __( 'Placeholder', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Search…', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'products_only', array( 'label' => __( 'Search WooCommerce Products', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes' ) );
		// Live results (VDX-F-067): off by default, so a header saved before 3.1.0 stays as it was.
		$this->add_control(
			'live_search',
			array(
				'label'        => __( 'Live results', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
				'description'  => __( "Live results list products, posts and pages with WordPress's own search.", 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'live_limit',
			array(
				'label'       => __( 'Number of results', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => ARNSMESU_Live_Search::MIN_LIMIT,
				'max'         => ARNSMESU_Live_Search::MAX_LIMIT,
				'placeholder' => (string) ARNSMESU_Live_Search::settings()['limit'],
				'condition'   => array( 'live_search' => 'yes' ),
			)
		);
		$this->end_controls_section();
		$this->start_controls_section( 'style', array( 'label' => __( 'Search', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'text_color', array( 'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-search' => 'color:{{VALUE}};' ) ) );
		$this->add_control( 'background', array( 'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-search' => 'background:{{VALUE}};' ) ) );
		$this->add_control( 'border_color', array( 'label' => __( 'Border Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-search' => 'border-color:{{VALUE}};' ) ) );
		$this->add_responsive_control( 'width', array( 'label' => __( 'Width', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'size_units' => array( 'px', '%', 'vw' ), 'range' => array( 'px' => array( 'min' => 120, 'max' => 1000 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-search' => 'width:{{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();
	}
	protected function render() {
		$s    = $this->get_settings_for_display();
		$live = ARNSMESU_Live_Search::widget_config( $s );
		echo '<form class="arnsmesu-header-search" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '"' . ( null === $live ? '' : ' data-arnsmesu-live-search="' . esc_attr( (string) wp_json_encode( $live ) ) . '"' ) . '><label class="screen-reader-text" for="arnsmesu-header-search-' . esc_attr( $this->get_id() ) . '">' . esc_html__( 'Search', 'arn-smart-site-utilities-for-elementor' ) . '</label><input id="arnsmesu-header-search-' . esc_attr( $this->get_id() ) . '" type="search" name="s" placeholder="' . esc_attr( $s['placeholder'] ?? __( 'Search…', 'arn-smart-site-utilities-for-elementor' ) ) . '">';
		if ( 'yes' === ( $s['products_only'] ?? '' ) && class_exists( 'WooCommerce' ) ) { echo '<input type="hidden" name="post_type" value="product">'; }
		echo '<button type="submit" aria-label="' . esc_attr__( 'Search', 'arn-smart-site-utilities-for-elementor' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m16.5 16.5 4 4"></path></svg></button></form>';
	}
}

/** Compact account, wishlist, compare and cart actions for Elementor headers. */
final class ARNSMESU_Elementor_Header_Tools extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-header-tools'; }
	public function get_title() { return __( 'ARN Header Tools', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-tools'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_style_depends() { return array( 'arnsmesu-site-widgets' ); }
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Actions', 'arn-smart-site-utilities-for-elementor' ) ) );
		foreach ( array( 'account' => __( 'Account', 'arn-smart-site-utilities-for-elementor' ), 'wishlist' => __( 'Wishlist', 'arn-smart-site-utilities-for-elementor' ), 'compare' => __( 'Compare', 'arn-smart-site-utilities-for-elementor' ), 'cart' => __( 'Cart', 'arn-smart-site-utilities-for-elementor' ) ) as $key => $label ) { $this->add_control( 'show_' . $key, array( 'label' => $label, 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => in_array( $key, array( 'account', 'cart' ), true ) ? 'yes' : '' ) ); }
		$this->add_control( 'wishlist_url', array( 'label' => __( 'Wishlist URL', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::URL, 'condition' => array( 'show_wishlist' => 'yes' ) ) );
		$this->add_control( 'compare_url', array( 'label' => __( 'Compare URL', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::URL, 'condition' => array( 'show_compare' => 'yes' ) ) );
		$this->end_controls_section();
		$this->start_controls_section( 'style', array( 'label' => __( 'Actions', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-tools' => 'color:{{VALUE}};' ) ) );
		$this->add_control( 'background', array( 'label' => __( 'Button Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-tool' => 'background:{{VALUE}};' ) ) );
		$this->end_controls_section();
	}
	private function icon( $name ) {
		$paths = array( 'account' => '<circle cx="12" cy="8" r="4"></circle><path d="M4 21c0-4.4 3.6-8 8-8s8 3.6 8 8"></path>', 'wishlist' => '<path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8z"></path>', 'compare' => '<path d="M4 7h13l-3-3m3 3-3 3M20 17H7l3 3m-3-3 3-3"></path>', 'cart' => '<circle cx="9" cy="20" r="1"></circle><circle cx="19" cy="20" r="1"></circle><path d="M3 4h2l2.4 10.5a2 2 0 0 0 2 1.5h8.8a2 2 0 0 0 2-1.6L22 7H6"></path>' );
		return '<svg viewBox="0 0 24 24" aria-hidden="true">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	/** Wishlist or compare link: the address set in the widget, else an in-page anchor; never an empty link. */
	private function list_url( array $s, $list ) {
		$url = isset( $s[ $list . '_url' ]['url'] ) ? trim( (string) $s[ $list . '_url' ]['url'] ) : '';
		return '' !== $url ? $url : '#' . $list;
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		$account = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
		$items = array(
			'account'  => array( $account, __( 'Account', 'arn-smart-site-utilities-for-elementor' ) ),
			'wishlist' => array( $this->list_url( $s, 'wishlist' ), __( 'Wishlist', 'arn-smart-site-utilities-for-elementor' ) ),
			'compare'  => array( $this->list_url( $s, 'compare' ), __( 'Compare', 'arn-smart-site-utilities-for-elementor' ) ),
		);
		// Without WooCommerce there is no cart page: the icon would lead to a 404.
		if ( function_exists( 'wc_get_cart_url' ) ) {
			$items['cart'] = array( wc_get_cart_url(), __( 'Cart', 'arn-smart-site-utilities-for-elementor' ) );
			// The cart count script of the header cart keeps the count up to date from the Store API, also on a
			// page from a page cache (ARNSMESU_HF_Front::enqueue_cart_count()); WooCommerce's own add to cart
			// buttons and mini cart send the count with their cart fragments (ARNSMESU_HF_Front::cart_fragment()).
			if ( 'yes' === ( $s['show_cart'] ?? '' ) ) {
				ARNSMESU_HF_Front::enqueue_cart_count();
			}
		}
		echo '<nav class="arnsmesu-header-tools" aria-label="' . esc_attr__( 'Header actions', 'arn-smart-site-utilities-for-elementor' ) . '">';
		foreach ( $items as $key => $item ) { if ( 'yes' !== ( $s[ 'show_' . $key ] ?? '' ) ) { continue; } echo '<a class="arnsmesu-header-tool arnsmesu-header-tool--' . esc_attr( $key ) . '" href="' . esc_url( $item[0] ) . '" aria-label="' . esc_attr( $item[1] ) . '">' . wp_kses( $this->icon( $key ), array( 'svg' => array( 'viewbox' => true, 'aria-hidden' => true ), 'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ), 'path' => array( 'd' => true ) ) ); if ( 'cart' === $key && function_exists( 'WC' ) ) { echo ARNSMESU_HF_Front::header_tools_count(); } echo '</a>'; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- header_tools_count() escapes its markup.
		echo '</nav>';
	}
}
