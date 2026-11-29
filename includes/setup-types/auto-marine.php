<?php
/**
 * Site type of the setup wizard: Auto & Marine (VDX-F-072 b; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * The type's own choice is a dealer or showroom (the sample dealer Saltgrove Motor & Marine):
 * cars entered by staff with the make → model filter, compare, saved vehicles and a finance
 * calculator. The variant "service" (auto-marine-service.php) is a service center. Simple
 * installs the sample site of the choice. The listing features, the demo steps and their
 * backup kinds come from includes/listings/demo/wizard-type.php.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_listings_type = require dirname( __DIR__ ) . '/listings/demo/wizard-type.php';

return array(
	'label'           => __( 'Auto & Marine', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'The cars of a dealer, or the services of a workshop.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-car',
	'order'           => 60,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for an auto and marine site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Dealer', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of business', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Car inventory with the make and model filter, compare, saved vehicles and a payment calculator, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'listings', 'listing_favorites', 'listing_compare', 'seo' ),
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
