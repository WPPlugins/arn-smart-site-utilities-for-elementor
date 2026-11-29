<?php
/**
 * Site type of the setup wizard: Portfolio & Creative (VDX-F-072 c; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * The type's own choice is a photographer who takes bookings for sessions (the sample
 * Northhallow Photo Studio, with a client gallery behind a page password); the variants are a
 * design studio, an agency and an artist (portfolio-creative-design.php, -agency.php,
 * -artist.php), who offer the booking feature switched off. Simple installs the sample site of
 * the choice: the step "bookings_setup" writes the photographer's sessions and hours on the one
 * Calendar (ARNSMESU_Setup_Wizard_Bookings), the demo steps the pages with the projects, forms
 * and menus (includes/bookings/demo/).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_bookings_type = require dirname( __DIR__ ) . '/bookings/demo/wizard-type.php';

return array(
	'label'           => __( 'Portfolio & Creative', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Your work, your services and a way to get in touch.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-portfolio',
	'order'           => 80,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for a portfolio site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Photography', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of work', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Session booking without double booking, your work, a password-protected client gallery, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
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
			'label'   => __( 'Session booking', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Free times from your hours, no double booking, a confirmation e-mail with a link to cancel.', 'arn-smart-site-utilities-for-elementor' ),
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
				array( 'label' => __( 'Bookable sessions and your hours', 'arn-smart-site-utilities-for-elementor' ) ),
				$arnsmesu_bookings_type['step']
			),
		),
		$arnsmesu_bookings_type['steps']
	),
	'backup_kinds'    => $arnsmesu_bookings_type['backup_kinds'],
);
