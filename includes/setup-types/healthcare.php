<?php
/**
 * Site type of the setup wizard: Healthcare (VDX-F-072 c; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * The type's own choice is a clinic (family medicine and outpatient specialties, the sample
 * Fernlow Clinic); the variants are a hospital (healthcare-hospital.php) and a private practice
 * with one physician (healthcare-practice.php). Simple installs the sample site of the choice:
 * the step "bookings_setup" writes its appointment services and opening hours on the one
 * Calendar (ARNSMESU_Setup_Wizard_Bookings), the demo steps its pages, forms and menus
 * (includes/bookings/demo/). Messages leave out the service (private_messages): a reminder
 * carries no medical information.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_bookings_type = require dirname( __DIR__ ) . '/bookings/demo/wizard-type.php';

return array(
	'label'           => __( 'Healthcare', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Clinics, doctors and online appointments.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-heart',
	'order'           => 50,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for a healthcare site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Clinic', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of practice', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Online appointments on one calendar without double booking, departments, services and your team, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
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
			'label'   => __( 'Online appointments', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Free times from the opening hours, no double booking, a confirmation e-mail with a link to cancel. Messages leave out the service.', 'arn-smart-site-utilities-for-elementor' ),
			'modules' => array(
				'smart_features' => array(
					'bookings' => array_merge( $arnsmesu_bookings_type['module'], array( 'private_messages' => 1 ) ),
				),
			),
		),
	),
	'steps'           => array_merge(
		array(
			'bookings_setup' => array_merge(
				array( 'label' => __( 'Appointment services and opening hours', 'arn-smart-site-utilities-for-elementor' ) ),
				$arnsmesu_bookings_type['step']
			),
		),
		$arnsmesu_bookings_type['steps']
	),
	'backup_kinds'    => $arnsmesu_bookings_type['backup_kinds'],
);
