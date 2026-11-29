<?php
/**
 * Site type variant of the setup wizard: Restaurant & Cafe → Takeaway and delivery (VDX-F-080,
 * 4.0.0-f; ARNSMESU_Setup_Wizard_Types merges it into restaurant.php).
 *
 * A takeaway with delivery (the sample Brickstoke Pizza): pickup and delivery orders through
 * WooCommerce. It takes no table reservations: its Simple level leaves the feature "bookings"
 * out, so the step "bookings_setup" does not run.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'restaurant',
	'variants' => array(
		'takeaway' => array(
			'label'  => __( 'Takeaway and delivery', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Pickup and delivery orders, delivery zones by postcode and sizes with extra toppings.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary'  => __( 'A sample menu with allergens and dietary marks, pizzas in three sizes with extra toppings, one QR code to the menu, pickup and delivery orders with delivery zones by postcode, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
					'features' => array( 'dining', 'seo' ),
				),
			),
		),
	),
);
