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
		$this->add_responsive_control( 'alignment', array( 'label' => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE, 'options' => array( 'flex-start' => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-left' ), 'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ), 'flex-end' => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-right' ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-site-logo' => 'justify-content:{{VALUE}};' ) ) );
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
		if ( $url ) { echo '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '">'; } else { echo '<span class="arnsmesu-site-logo__text">' . esc_html( get_bloginfo( 'name' ) ) . '</span>'; }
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

	protected function register_controls() {
		$menus = array( '' => __( 'Automatic — First Available Menu', 'arn-smart-site-utilities-for-elementor' ) );
		foreach ( wp_get_nav_menus() as $menu ) { $menus[ $menu->term_id ] = $menu->name; }
		$this->start_controls_section( 'content', array( 'label' => __( 'Navigation', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'menu', array( 'label' => __( 'WordPress Menu', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $menus ) );
		$this->add_control( 'collapse', array( 'label' => __( 'Mobile Menu Starts At', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SELECT, 'default' => 'tablet', 'options' => array( 'tablet' => __( 'Tablet — 1024px', 'arn-smart-site-utilities-for-elementor' ), 'mobile' => __( 'Mobile — 767px', 'arn-smart-site-utilities-for-elementor' ), 'always' => __( 'Always Collapsed', 'arn-smart-site-utilities-for-elementor' ) ) ) );
		$this->add_control( 'toggle_label', array( 'label' => __( 'Toggle Label', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Menu', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'submenu_indicator', array( 'label' => __( 'Show Submenu Indicator', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'style_menu', array( 'label' => __( 'Menu', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'typography', 'selector' => '{{WRAPPER}} .arnsmesu-nav-menu a' ) );
		$this->add_control( 'color', array( 'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-nav-menu a,{{WRAPPER}} .arnsmesu-nav-toggle' => 'color:{{VALUE}};' ) ) );
		$this->add_control( 'hover_color', array( 'label' => __( 'Hover / Active Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-nav-menu a:hover,{{WRAPPER}} .arnsmesu-nav-menu a:focus-visible,{{WRAPPER}} .arnsmesu-nav-menu .current-menu-item>a' => 'color:{{VALUE}};' ) ) );
		$this->add_responsive_control( 'gap', array( 'label' => __( 'Item Gap', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-nav-menu' => '--arnsmesu-nav-gap:{{SIZE}}{{UNIT}};' ) ) );
		$this->add_control( 'dropdown_background', array( 'label' => __( 'Dropdown Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-nav-menu .sub-menu,{{WRAPPER}} .arnsmesu-navigation__panel' => 'background-color:{{VALUE}};' ) ) );
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		$menu_id = absint( $s['menu'] ?? 0 );
		if ( ! $menu_id ) {
			$available_menus = wp_get_nav_menus();
			$menu_id = ! empty( $available_menus[0]->term_id ) ? absint( $available_menus[0]->term_id ) : 0;
		}
		if ( ! $menu_id ) { return; }
		$id = 'arnsmesu-navigation-' . $this->get_id();
		$classes = 'arnsmesu-navigation arnsmesu-navigation--collapse-' . sanitize_html_class( $s['collapse'] ?? 'tablet' );
		if ( 'yes' === ( $s['submenu_indicator'] ?? '' ) ) { $classes .= ' arnsmesu-navigation--indicators'; }
		echo '<nav class="' . esc_attr( $classes ) . '" aria-label="' . esc_attr__( 'Primary navigation', 'arn-smart-site-utilities-for-elementor' ) . '" data-arnsmesu-navigation-menu>';
		echo '<button class="arnsmesu-nav-toggle" type="button" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '"><span class="arnsmesu-nav-toggle__icon" aria-hidden="true"><i></i><i></i><i></i></span><span>' . esc_html( $s['toggle_label'] ?? __( 'Menu', 'arn-smart-site-utilities-for-elementor' ) ) . '</span></button>';
		echo '<div id="' . esc_attr( $id ) . '" class="arnsmesu-navigation__panel">';
		wp_nav_menu( array( 'menu' => $menu_id, 'container' => false, 'menu_class' => 'arnsmesu-nav-menu', 'fallback_cb' => false, 'depth' => 3 ) );
		echo '</div></nav>';
	}
}

/** Editable, accessible search for Elementor header templates. */
final class ARNSMESU_Elementor_Header_Search extends ARNSMESU_Elementor_Widget_Base {
	public function get_name() { return 'arnsmesu-header-search'; }
	public function get_title() { return __( 'ARN Header Search', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-search'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }
	public function get_style_depends() { return array( 'arnsmesu-site-widgets' ); }
	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Search', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'placeholder', array( 'label' => __( 'Placeholder', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Search…', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'products_only', array( 'label' => __( 'Search WooCommerce Products', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes' ) );
		$this->end_controls_section();
		$this->start_controls_section( 'style', array( 'label' => __( 'Search', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'text_color', array( 'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-search' => 'color:{{VALUE}};' ) ) );
		$this->add_control( 'background', array( 'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-search' => 'background:{{VALUE}};' ) ) );
		$this->add_control( 'border_color', array( 'label' => __( 'Border Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-search' => 'border-color:{{VALUE}};' ) ) );
		$this->add_responsive_control( 'width', array( 'label' => __( 'Width', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'size_units' => array( 'px', '%', 'vw' ), 'range' => array( 'px' => array( 'min' => 120, 'max' => 1000 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-header-search' => 'width:{{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();
	}
	protected function render() {
		$s = $this->get_settings_for_display();
		echo '<form class="arnsmesu-header-search" role="search" method="get" action="' . esc_url( home_url( '/' ) ) . '"><label class="screen-reader-text" for="arnsmesu-header-search-' . esc_attr( $this->get_id() ) . '">' . esc_html__( 'Search', 'arn-smart-site-utilities-for-elementor' ) . '</label><input id="arnsmesu-header-search-' . esc_attr( $this->get_id() ) . '" type="search" name="s" placeholder="' . esc_attr( $s['placeholder'] ?? __( 'Search…', 'arn-smart-site-utilities-for-elementor' ) ) . '">';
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
	protected function render() {
		$s = $this->get_settings_for_display();
		$account = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
		$cart = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
		$items = array( 'account' => array( $account, __( 'Account', 'arn-smart-site-utilities-for-elementor' ) ), 'wishlist' => array( $s['wishlist_url']['url'] ?? '#wishlist', __( 'Wishlist', 'arn-smart-site-utilities-for-elementor' ) ), 'compare' => array( $s['compare_url']['url'] ?? '#compare', __( 'Compare', 'arn-smart-site-utilities-for-elementor' ) ), 'cart' => array( $cart, __( 'Cart', 'arn-smart-site-utilities-for-elementor' ) ) );
		echo '<nav class="arnsmesu-header-tools" aria-label="' . esc_attr__( 'Header actions', 'arn-smart-site-utilities-for-elementor' ) . '">';
		foreach ( $items as $key => $item ) { if ( 'yes' !== ( $s[ 'show_' . $key ] ?? '' ) ) { continue; } echo '<a class="arnsmesu-header-tool arnsmesu-header-tool--' . esc_attr( $key ) . '" href="' . esc_url( $item[0] ) . '" aria-label="' . esc_attr( $item[1] ) . '">' . wp_kses( $this->icon( $key ), array( 'svg' => array( 'viewbox' => true, 'aria-hidden' => true ), 'circle' => array( 'cx' => true, 'cy' => true, 'r' => true ), 'path' => array( 'd' => true ) ) ); if ( 'cart' === $key && function_exists( 'WC' ) && WC()->cart ) { echo '<span>' . esc_html( WC()->cart->get_cart_contents_count() ) . '</span>'; } echo '</a>'; }
		echo '</nav>';
	}
}
