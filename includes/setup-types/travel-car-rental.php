<?php
/**
 * Site type variant of the setup wizard: Travel, Stay & Rentals → Car rental (VDX-F-077, 4.0.0-d;
 * ARNSMESU_Setup_Wizard_Types merges it into travel.php).
 *
 * Six car classes with their stock (the sample Pinderly Car Rental), rented by the day: pickup
 * and return within the site's opening hours, a day and a weekend-day price. Cars are booked at
 * once (the site's one stay mode, "book"). It keeps the type's steps and backup kinds; only the
 * Simple level's summary and the feature "bookings" differ.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_bookings_type = require dirname( __DIR__ ) . '/bookings/demo/wizard-type.php';

return array(
	'extends'  => 'travel',
	'variants' => array(
		'car-rental' => array(
			'label'   => __( 'Car rental', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Rental and transfer: car classes with stock, pickup and return times and a price per day.', 'arn-smart-site-utilities-for-elementor' ),
			'levels'  => array(
				'simple' => array(
					'summary' => __( 'Car classes with their stock, pickup and return in your opening hours, day and weekend prices, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'catalog' => array(
				'bookings' => array(
					'group'   => 'site',
					'label'   => __( 'Online rental by the day', 'arn-smart-site-utilities-for-elementor' ),
					'desc'    => __( 'Free cars of a class for the pickup and return asked, no double booking, the price for the rental.', 'arn-smart-site-utilities-for-elementor' ),
					'modules' => array(
						'smart_features' => array(
							'bookings' => array_merge(
								$arnsmesu_bookings_type['module'],
								array( 'stay_mode' => 'book' )
							),
						),
					),
				),
			),
		),
	),
);
