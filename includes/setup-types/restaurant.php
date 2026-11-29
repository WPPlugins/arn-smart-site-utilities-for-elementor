<?php
/**
 * Site type of the setup wizard: Restaurant & Cafe (VDX-F-080, 4.0.0-f; the keys are described
 * in ARNSMESU_Setup_Wizard_Types).
 *
 * The type's own choice is a full-service restaurant (the sample Larkmoor Kitchen); the variants
 * are a cafe and bakery (restaurant-cafe.php) and a takeaway with delivery
 * (restaurant-takeaway.php). The feature "dining" turns the menu module on (ARNSMESU_Dining; it
 * needs WooCommerce: a dish is a WooCommerce product). Only the restaurant takes table
 * reservations: its feature "bookings" turns the Calendar on, and the step "bookings_setup"
 * writes the "Table reservation" service and the opening hours of the demo on the one Calendar
 * (ARNSMESU_Setup_Wizard_Bookings, data includes/bookings/setup/restaurant-full-service.php).
 *
 * The demo installer's four steps (includes/setup-demo/wizard-steps.php) come after it, while
 * "dining" is on: the menu module's writer (includes/dining/demo/writer.php) writes the menus
 * and dishes of the demo, the module settings, the pickup method and the delivery zones; then
 * the pages (the "Book a table" page gets the Calendar's booking form) and menus.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_bookings_type = require dirname( __DIR__ ) . '/bookings/demo/wizard-type.php';
$arnsmesu_demo_steps    = require dirname( __DIR__ ) . '/setup-demo/wizard-steps.php';

return array(
	'label'           => __( 'Restaurant & Cafe', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Restaurants, cafes and takeaways: a menu with allergens, pickup and delivery, table reservations.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-food',
	'order'           => 77,
	'theme_type'      => 'business',
	'requires'        => array(
		'woocommerce' => 'WooCommerce',
	),
	'plugins_title'   => __( 'Plugins for a restaurant or cafe site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Restaurant', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of business', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'A sample menu with allergens and dietary marks, one QR code to the menu, takeaway orders with a pickup time, table reservations on one calendar, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'dining', 'bookings', 'seo' ),
		),
		// Vendix Pro's level: shown with a "Pro" badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
	'catalog'         => array(
		'dining'   => array(
			'group'    => 'site',
			'label'    => __( 'Menu & Orders', 'arn-smart-site-utilities-for-elementor' ),
			'desc'     => __( 'Your menu with allergens and dietary marks, one QR code to the menu, pickup and delivery orders through WooCommerce and a list of new orders.', 'arn-smart-site-utilities-for-elementor' ),
			'requires' => array( 'woocommerce' ),
			'modules'  => array(
				'smart_features' => array(
					'dining' => array(
						'enabled' => 1,
					),
				),
			),
		),
		'bookings' => array(
			'group'   => 'site',
			'label'   => __( 'Table reservations', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Guests book a table for a date, time and party size on one calendar; a confirmation e-mail with a link to cancel.', 'arn-smart-site-utilities-for-elementor' ),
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
				array( 'label' => __( 'Table reservation service and opening hours', 'arn-smart-site-utilities-for-elementor' ) ),
				$arnsmesu_bookings_type['step']
			),
		),
		array_map(
			static function ( $step ) {
				$step['feature'] = 'dining';
				return $step;
			},
			$arnsmesu_demo_steps['steps']
		)
	),
	'backup_kinds'    => $arnsmesu_demo_steps['backup_kinds'],
);
