<?php
/**
 * Site type of the setup wizard: Jobs & Careers (VDX-F-072 b; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * The careers page of one company (the sample company Halvard Outdoor Co.): jobs written by
 * staff, applications with a résumé, JobPosting data and a job feed. The type has no
 * sub-options in this plugin (the job board for many employers is Vendix Pro's), so its own
 * choice is the careers page. The listing features, the demo steps and their backup kinds
 * come from includes/listings/demo/wizard-type.php.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_listings_type = require dirname( __DIR__ ) . '/listings/demo/wizard-type.php';

return array(
	'label'         => __( 'Jobs & Careers', 'arn-smart-site-utilities-for-elementor' ),
	'desc'          => __( 'Open positions of your company, with applications and a résumé upload.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'          => 'dashicons-id-alt',
	'order'         => 70,
	'theme_type'    => 'business',
	'plugins_title' => __( 'Plugins for a careers site', 'arn-smart-site-utilities-for-elementor' ),
	'levels'        => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Open positions with applications, JobPosting data and a job feed, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'listings', 'seo' ),
		),
		// Vendix Pro's level: shown with a "Pro" badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
	'catalog'       => $arnsmesu_listings_type['catalog'],
	'steps'         => $arnsmesu_listings_type['steps'],
	'backup_kinds'  => $arnsmesu_listings_type['backup_kinds'],
);
