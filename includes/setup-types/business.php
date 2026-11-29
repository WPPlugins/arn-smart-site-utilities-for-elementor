<?php
/**
 * Site type of the setup wizard: Business (ARNSMESU_Setup_Wizard_Types reads this
 * file; the keys are described in that class).
 *
 * A sub-option of this type lives in its own file, business-<variant>.php, with
 * 'extends' => 'business'.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'           => __( 'Business', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Services, about us, contact.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-building',
	'order'           => 10,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for a business site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Company or services', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of business', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'SEO & schema, your colors and fonts, and sample pages if you want them.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'seo' ),
			'pages'    => array( 'home', 'about', 'services', 'contact' ),
		),
		// Vendix Pro's level: shown with a "Pro" badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
);
