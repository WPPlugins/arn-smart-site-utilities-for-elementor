<?php
/**
 * Site type of the setup wizard: Law (VDX-F-072 c; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * The type's own choice is a law firm with several lawyers (the sample Hollis & Vane); the
 * variant "solo" (law-solo.php) is one lawyer. Simple installs the sample site of the choice:
 * the step "bookings_setup" writes the consultation types and opening hours on the one Calendar
 * (ARNSMESU_Setup_Wizard_Bookings), the demo steps the Insights posts and the pages, forms and
 * menus (includes/bookings/demo/).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_bookings_type = require dirname( __DIR__ ) . '/bookings/demo/wizard-type.php';

return array(
	'label'           => __( 'Law', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Practice areas, lawyers and consultation requests.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-businessperson',
	'order'           => 60,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for a law firm site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Law firm', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of practice', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Consultation booking on one calendar without double booking, practice areas, lawyers and articles, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'bookings', 'seo' ),
		),
		// Vendix Pro's level: shown with a "Pro" badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
	'catalog'         => array(
		'bookings' => array(
			'group'   => 'site',
			'label'   => __( 'Consultation booking', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Free times from the opening hours, no double booking, a confirmation e-mail with a link to cancel.', 'arn-smart-site-utilities-for-elementor' ),
			'modules' => array(
				'smart_features' => array(
					'bookings' => $arnsmesu_bookings_type['module'],
				),
			),
		),
	),
	'steps'           => array_merge(
		array(
			'bookings_setup' => array_merge(
				array( 'label' => __( 'Consultation types and opening hours', 'arn-smart-site-utilities-for-elementor' ) ),
				$arnsmesu_bookings_type['step']
			),
		),
		$arnsmesu_bookings_type['record_steps'],
		$arnsmesu_bookings_type['steps']
	),
	'backup_kinds'    => $arnsmesu_bookings_type['backup_kinds'],
);
