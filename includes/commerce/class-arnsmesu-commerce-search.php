<?php
/** Device-local completed query history; optional groups in the shared search form. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Search {

	public static function init() {
		add_filter( 'arnsmesu/live_search/form_config', array( __CLASS__, 'config' ), 10, 2 );
	}

	public static function config( $config, $widget = array() ) {
		if ( ! is_array( $config ) ) {
			return $config;
		}
		$settings = ARNSMESU_Commerce::settings();
		if ( empty( $settings['enabled'] ) || empty( $settings['recent_searches'] ) ) {
			return $config;
		}
		$config['recentQueries'] = array(
			'enabled' => true,
			'locale' => get_locale(),
			'label' => __( 'Recent searches on this device', 'arn-smart-site-utilities-for-elementor' ),
			'clear' => __( 'Clear recent searches', 'arn-smart-site-utilities-for-elementor' ),
		);
		wp_enqueue_script( 'arnsmesu-commerce-search', ARNSMESU_URL . 'assets/js/commerce-search.js', array( 'arnsmesu-live-search' ), ARNSMESU_VERSION, true );
		return $config;
	}
}
