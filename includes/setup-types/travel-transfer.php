<?php
/**
 * Site type variant of the setup wizard: Travel, Stay & Rentals → Airport transfer (VDX-F-077,
 * 4.0.0-d; ARNSMESU_Setup_Wizard_Types merges it into travel.php).
 *
 * Rides between the airport and the city at a fixed price per vehicle (the sample Wendlow
 * Airport Transfers): the step "bookings_setup" writes its vehicle classes, the trip service and
 * one price per route, booked online with the Transfer booking widget (a larger group sends a
 * request). It keeps the type's steps and backup kinds; only the Simple level's summary differs.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'travel',
	'variants' => array(
		'transfer' => array(
			'label'  => __( 'Airport transfer', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Rental and transfer: rides between the airport and the city at a fixed price per vehicle.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary' => __( 'Your vehicle classes, a fixed price per route and online booking of rides, group requests, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
		),
	),
);
