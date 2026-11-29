<?php
/**
 * Site type variant of the setup wizard: Restaurant & Cafe → Cafe and bakery (VDX-F-080, 4.0.0-f;
 * ARNSMESU_Setup_Wizard_Types merges it into restaurant.php).
 *
 * A cafe and bakery (the sample Quernby Bakehouse): guests order ahead and pick up at the
 * counter. It takes no table reservations: its Simple level leaves the feature "bookings" out,
 * so the step "bookings_setup" does not run.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'restaurant',
	'variants' => array(
		'cafe' => array(
			'label'  => __( 'Cafe and bakery', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Order ahead and pick up at the counter, milk and extra options, cakes to order.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary'  => __( 'A sample menu with allergens and dietary marks, milk and extra options, one QR code to the menu, ordering ahead for pickup at the counter, a cake order form, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
					'features' => array( 'dining', 'seo' ),
				),
			),
		),
	),
);
