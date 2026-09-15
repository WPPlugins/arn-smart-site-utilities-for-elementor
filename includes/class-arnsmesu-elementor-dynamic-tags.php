<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Connects centralized Site Utilities data to Elementor Dynamic Tags. */
final class ARNSMESU_Elementor_Dynamic_Tags {
	public static function init() {
		add_action( 'elementor/dynamic_tags/register', array( __CLASS__, 'register' ) );
	}

	public static function register( $manager ) {
		require_once ARNSMESU_PATH . 'includes/class-arnsmesu-elementor-company-tags.php';
		$manager->register_group( 'arn-smart-site-utilities-for-elementor-company', array( 'title' => __( 'Site Utilities Company Information', 'arn-smart-site-utilities-for-elementor' ) ) );
		$manager->register( new ARNSMESU_Elementor_Company_Text_Tag() );
		$manager->register( new ARNSMESU_Elementor_Company_URL_Tag() );
		$manager->register( new ARNSMESU_Elementor_Company_Logo_Tag() );
	}
}
