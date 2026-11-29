<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Frontend {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
	}


	public static function register_assets() {
		// Elementor's editor UI and preview run in separate documents. Register
		// the ARN icon library here as well, then make it a preview-only
		// dependency of the shared widget stylesheet. This keeps every widget and
		// linked ARN Template icon visible inside the iframe, where the editor
		// draws icons by class name, without loading the large icon catalog on
		// ordinary pages: there each icon carries its own SVG address.
		if ( class_exists( 'ARNSMESU_Icon_Library' ) ) {
			ARNSMESU_Icon_Library::register_styles();
		}
		$frontend_style_dependencies = array();
		$is_elementor_preview = isset( $_GET['elementor-preview'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview detection.
		if ( ! $is_elementor_preview && did_action( 'elementor/loaded' ) ) {
			$preview = \Elementor\Plugin::$instance->preview ?? null;
			$is_elementor_preview = $preview && method_exists( $preview, 'is_preview_mode' ) && $preview->is_preview_mode();
		}
		if ( $is_elementor_preview && class_exists( 'ARNSMESU_Icon_Library' ) ) {
			// The preview iframe may render linked templates and previously saved icons
			// that are not part of the current settings selection. Load every local pack
			// only in the editor; ordinary frontend requests load only the shared icon rule.
			$frontend_style_dependencies = ARNSMESU_Icon_Library::style_handles( true );
		}

		wp_register_style(
			'arnsmesu-frontend',
			ARNSMESU_URL . 'assets/css/frontend-core.css',
			$frontend_style_dependencies,
			ARNSMESU_VERSION
		);

		$style_modules = array(
			'arnsmesu-heading'    => 'frontend-heading.css',
			'arnsmesu-navigation' => 'frontend-navigation.css',
			'arnsmesu-content'    => 'frontend-content.css',
			'arnsmesu-conversion' => 'frontend-conversion.css',
			'arnsmesu-company-content' => 'frontend-company-content.css',
			'arnsmesu-site-widgets' => 'frontend-site-widgets.css',
			'arnsmesu-media'      => 'frontend-media.css',
			'arnsmesu-counter'    => 'frontend-counter.css',
			'arnsmesu-cta'        => 'frontend-cta.css',
			'arnsmesu-breadcrumbs' => 'frontend-breadcrumbs.css',
			'arnsmesu-content-grid' => 'frontend-content-grid.css',
			'arnsmesu-news'       => 'frontend-news.css',
			'arnsmesu-carousel'   => 'frontend-carousel.css',
			'arnsmesu-hero'       => 'frontend-hero.css',
			'arnsmesu-corporate'  => 'frontend-corporate.css',
			// Pricing Table: only its pages load these (09-27).
			'arnsmesu-pricing-table' => 'frontend-pricing-table.css',
			// Elementor's Element Cache keeps ARN Rating Badge: a cached widget enqueues only handles registered here.
			'arnsmesu-rating-badge' => 'rating-badge.css',
		);
		foreach ( $style_modules as $handle => $filename ) {
			wp_register_style( $handle, ARNSMESU_URL . 'assets/css/' . $filename, array( 'arnsmesu-frontend' ), ARNSMESU_VERSION );
		}

		wp_register_script(
			'arnsmesu-frontend',
			ARNSMESU_URL . 'assets/js/frontend.js',
			array(),
			ARNSMESU_VERSION,
			true
		);

		$script_modules = array(
			'arnsmesu-navigation-runtime'   => 'frontend-navigation.js',
			'arnsmesu-effects-runtime'      => 'frontend-effects.js',
			'arnsmesu-site-widgets-runtime' => 'frontend-site-widgets.js',
			'arnsmesu-news-runtime'         => 'frontend-news.js',
			'arnsmesu-sliders-runtime'      => 'frontend-sliders.js',
		);
		foreach ( $script_modules as $handle => $filename ) {
			$dependencies = array( 'elementor-frontend', 'arnsmesu-frontend' );
			wp_register_script( $handle, ARNSMESU_URL . 'assets/js/' . $filename, $dependencies, ARNSMESU_VERSION, true );
		}
	}
}
