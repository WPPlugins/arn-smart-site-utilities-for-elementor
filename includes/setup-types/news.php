<?php
/**
 * Site type of the setup wizard: News & Magazine (ARNSMESU_Setup_Wizard_Types
 * reads this file; the keys are described in that class).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'         => __( 'News & Magazine', 'arn-smart-site-utilities-for-elementor' ),
	'desc'          => __( 'News blocks and a breaking news ticker.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'          => 'dashicons-media-document',
	'order'         => 20,
	'theme_type'    => 'news',
	'plugins_title' => __( 'Plugins for a news site', 'arn-smart-site-utilities-for-elementor' ),
	'levels'        => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'News widgets (news blocks, breaking news ticker, news header) and SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'newspaper', 'seo' ),
			'pages'    => array( 'home', 'about', 'contact' ),
		),
		// Vendix Pro's level: shown with a "Pro" badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
);
