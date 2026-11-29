<?php
/**
 * Site type variant of the setup wizard: Travel, Stay & Rentals → Boat and yacht charter
 * (VDX-F-077, 4.0.0-d; ARNSMESU_Setup_Wizard_Types merges it into travel.php).
 *
 * Three yachts by the night and a day boat by the day (the sample Kelpwright Charters).
 * Charters are requests first: the office checks the skipper's experience before it accepts
 * (the site's one stay mode, "request", with the yachts' boarding and return times). It keeps the
 * type's steps and backup kinds; only the Simple level's summary and the feature "bookings" differ.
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
		'boat-charter' => array(
			'label'   => __( 'Boat and yacht charter', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Rental and transfer: yachts by the night and a day boat by the day, with charter requests.', 'arn-smart-site-utilities-for-elementor' ),
			'levels'  => array(
				'simple' => array(
					'summary' => __( 'Yachts by the night and a day boat by the day, charter requests you accept, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'catalog' => array(
				'bookings' => array(
					'group'   => 'site',
					'label'   => __( 'Charter requests by date', 'arn-smart-site-utilities-for-elementor' ),
					'desc'    => __( 'Guests ask for free dates, you accept or decline each request, no double booking.', 'arn-smart-site-utilities-for-elementor' ),
					'modules' => array(
						'smart_features' => array(
							'bookings' => array_merge(
								$arnsmesu_bookings_type['module'],
								array(
									'stay_mode'          => 'request',
									'request_hold_hours' => 48,
									'stay_checkin'       => '16:00',
									'stay_checkout'      => '12:00',
								)
							),
						),
					),
				),
			),
		),
	),
);
