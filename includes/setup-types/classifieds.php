<?php
/**
 * Site type of the setup wizard: Classifieds (VDX-F-072 b; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * A local classifieds portal: members post listings (vehicles, property, services and items
 * as categories), visitors search, filter, save and report them. Simple installs the sample
 * classifieds site (Brambleboard): the listing type with its categories and places, sample
 * listings, the pages to search, post and manage listings, and the main and footer menus.
 * The listing features, the demo steps and their backup kinds come from
 * includes/listings/demo/wizard-type.php; no engine sample page is made (the demo step builds
 * the listing pages).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_listings_type = require dirname( __DIR__ ) . '/listings/demo/wizard-type.php';

return array(
	'label'         => __( 'Classifieds', 'arn-smart-site-utilities-for-elementor' ),
	'desc'          => __( 'Members post ads; visitors search, filter, save and report them.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'          => 'dashicons-megaphone',
	'order'         => 40,
	'theme_type'    => 'business',
	'plugins_title' => __( 'Plugins for a classifieds site', 'arn-smart-site-utilities-for-elementor' ),
	'levels'        => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Listings with posting, approval and expiry, a map, saved listings and reports, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'listings', 'listing_submit', 'listing_map', 'listing_favorites', 'listing_report', 'seo' ),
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
