<?php
/**
 * Site type variant of the setup wizard: Travel, Stay & Rentals → Guesthouse and holiday homes
 * (VDX-F-077, 4.0.0-d; ARNSMESU_Setup_Wizard_Types merges it into travel.php).
 *
 * Three cottages (the sample Cobblewick Cottages), each one unit with its own calendar. Stays
 * are requests first: the owner accepts one, then the guest pays (the site's one stay mode,
 * "request", with the cottages' arrival and departure times). It keeps the type's steps and
 * backup kinds; only the Simple level's summary and the feature "bookings" differ.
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
		'guesthouse' => array(
			'label'   => __( 'Guesthouse and holiday homes', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Hotel and guesthouse: a few cottages or apartments, booking requests you accept and a calendar for each home.', 'arn-smart-site-utilities-for-elementor' ),
			'levels'  => array(
				'simple' => array(
					'summary' => __( 'Cottages with a calendar each, booking requests you accept, base and weekend prices, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'catalog' => array(
				'bookings' => array(
					'group'   => 'site',
					'label'   => __( 'Booking requests by date', 'arn-smart-site-utilities-for-elementor' ),
					'desc'    => __( 'Guests ask for free dates, you accept or decline each request, no double booking.', 'arn-smart-site-utilities-for-elementor' ),
					'modules' => array(
						'smart_features' => array(
							'bookings' => array_merge(
								$arnsmesu_bookings_type['module'],
								array(
									'stay_mode'          => 'request',
									'request_hold_hours' => 24,
									'stay_checkin'       => '16:00',
									'stay_checkout'      => '10:00',
								)
							),
						),
					),
				),
			),
		),
	),
);
