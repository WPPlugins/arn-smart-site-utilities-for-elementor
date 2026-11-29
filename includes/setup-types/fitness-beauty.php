<?php
/**
 * Site type of the setup wizard: Fitness & Beauty (VDX-F-072 c; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * The type's own choice is a gym or studio (the sample Pellwick Studio); the variant "beauty"
 * (fitness-beauty-beauty.php) is a beauty salon, spa or barber. Simple installs the sample site
 * of the choice: the step "bookings_setup" writes its bookable services and opening hours on the
 * one Calendar (ARNSMESU_Setup_Wizard_Bookings), the demo steps its pages, forms and menus
 * (includes/bookings/demo/).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_bookings_type = require dirname( __DIR__ ) . '/bookings/demo/wizard-type.php';

return array(
	'label'           => __( 'Fitness & Beauty', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Studios, salons and spas with online booking.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-universal-access',
	'order'           => 70,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for a studio or salon site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Gym or studio', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of business', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Online booking on one calendar without double booking, classes, coaches and prices, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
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
			'label'   => __( 'Online booking', 'arn-smart-site-utilities-for-elementor' ),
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
				array( 'label' => __( 'Bookable services and opening hours', 'arn-smart-site-utilities-for-elementor' ) ),
				$arnsmesu_bookings_type['step']
			),
		),
		$arnsmesu_bookings_type['steps']
	),
	'backup_kinds'    => $arnsmesu_bookings_type['backup_kinds'],
);
