<?php
/** Basic store extensions, independent of the Pro runtime. @package ARN_Smart_Elementor_Site_Utilities */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce {

	public static function default_settings() {
		return require __DIR__ . '/settings-defaults.php';
	}

	public static function settings( array $settings = array() ) {
		if ( ! $settings ) {
			$settings = ARNSMESU_Admin::get_settings();
		}
		$values = isset( $settings['commerce'] ) && is_array( $settings['commerce'] ) ? $settings['commerce'] : array();
		return wp_parse_args( $values, self::default_settings() );
	}

	public static function boot( array $settings ) {
		ARNSMESU_Commerce_Agents::init();
		ARNSMESU_Commerce_Checkout::init();
		if ( ARNSMESU_Pro_Handover::handles( 'commerce' ) ) {
			return;
		}
		// The saved lists stay after the lists or the extensions are turned off; their personal data tools stay too.
		ARNSMESU_Commerce_Lists::init_privacy();
		ARNSMESU_Commerce_Portfolio::init();
		ARNSMESU_Commerce_Google::init();
		$values = self::settings( $settings );
		if ( ! empty( $values['enabled'] ) ) {
			ARNSMESU_Commerce_Stock::init();
			ARNSMESU_Commerce_Search::init();
			ARNSMESU_Commerce_Front::register();
			if ( class_exists( 'WooCommerce' ) && ! empty( $values['badges'] ) ) {
				ARNSMESU_Commerce_Badges::init();
			}
			if ( class_exists( 'WooCommerce' ) && ! empty( $values['product_video'] ) ) {
				ARNSMESU_Commerce_Video::init();
			}
			if ( class_exists( 'WooCommerce' ) && ! empty( $values['swatches'] ) ) {
				ARNSMESU_Commerce_Swatches::init();
			}
			if ( class_exists( 'WooCommerce' ) && ( ! empty( $values['wishlist'] ) || ! empty( $values['compare'] ) ) ) {
				ARNSMESU_Commerce_Lists::init();
			}
		}
	}
}
