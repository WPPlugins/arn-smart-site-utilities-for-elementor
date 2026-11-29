<?php
/**
 * Site type of the setup wizard: Real Estate & Construction (VDX-F-072 b; the keys are
 * described in ARNSMESU_Setup_Wizard_Types).
 *
 * The type's own choice is a real estate agency (the sample agency Brindle & Hart): homes
 * for sale and to rent entered by staff, agents, a map and a mortgage calculator. The variant
 * "developer" (real-estate-developer.php) is a construction company with projects, units and
 * finished work. Simple installs the sample site of the choice. The listing features, the
 * demo steps and their backup kinds come from includes/listings/demo/wizard-type.php.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_listings_type = require dirname( __DIR__ ) . '/listings/demo/wizard-type.php';

return array(
	'label'           => __( 'Real Estate & Construction', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Homes for sale and to rent, agents and a map, or projects and units of a developer.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-admin-home',
	'order'           => 50,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for a real estate site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Agency', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of business', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Homes for sale and to rent with agents, a map, a mortgage calculator and saved homes, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'listings', 'listing_map', 'listing_favorites', 'seo' ),
		),
		// Vendix Pro's level: shown with a "Pro" badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
	'catalog'         => $arnsmesu_listings_type['catalog'],
	'steps'           => $arnsmesu_listings_type['steps'],
	'backup_kinds'    => $arnsmesu_listings_type['backup_kinds'],
);
