<?php
/**
 * Bookings: charter data the setup wizard writes for the demo "Kelpwright Charters"
 * (read by ARNSMESU_Setup_Wizard_Bookings::apply(); keys are the demo's own IDs,
 * the same as ARN Smart Vendix's).
 *
 * Each boat is one unit of kind "boat" (quantity 1). The yachts are chartered by
 * the night (boarding 16:00, back at 12:00), the day boat by the day within the
 * site's hours ("hours", the marina's). Charters are requests first (the site's
 * stay mode "request", set by the variant's feature "bookings"). "rates" are the
 * base and the weekend price. Minutes for notice and cancelling, days for
 * booking ahead.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'kind'      => 'stays',
	'settings'  => array(
		'min_notice'     => 4320,
		'max_ahead_days' => 500,
		'cancel_until'   => 43200,
	),
	'stay'      => array(
		'checkin'  => '16:00',
		'checkout' => '12:00',
	),
	'hours'     => array(
		'work' => array(
			array( 1, '09:00', '17:00' ),
			array( 2, '09:00', '17:00' ),
			array( 3, '09:00', '17:00' ),
			array( 4, '09:00', '17:00' ),
			array( 5, '09:00', '17:00' ),
			array( 6, '09:00', '17:00' ),
			array( 7, '09:00', '17:00' ),
		),
	),
	'resources' => array(
		'saltlark' => array(
			'kind'     => 'boat',
			'name'     => __( 'Saltlark, 38 ft sailing yacht', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 1,
			'stay'     => array(
				'max_guests' => 6,
			),
		),
		'wrenna'   => array(
			'kind'     => 'boat',
			'name'     => __( 'Wrenna, 34 ft sailing yacht', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 1,
			'stay'     => array(
				'max_guests' => 4,
			),
		),
		'fernwake' => array(
			'kind'     => 'boat',
			'name'     => __( 'Fernwake, 40 ft trawler', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 1,
			'stay'     => array(
				'max_guests' => 5,
			),
		),
		'pebblet'  => array(
			'kind'     => 'boat',
			'name'     => __( 'Pebblet, 21 ft day boat', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 1,
			'stay'     => array(
				'max_guests' => 6,
			),
		),
	),
	'services'  => array(
		'saltlark' => array(
			'name'      => __( 'Yacht charter', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 490,
			'resources' => array( 'saltlark' ),
		),
		'wrenna'   => array(
			'name'      => __( 'Yacht charter', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 390,
			'resources' => array( 'wrenna' ),
		),
		'fernwake' => array(
			'name'      => __( 'Yacht charter', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 620,
			'resources' => array( 'fernwake' ),
		),
		'pebblet'  => array(
			'name'      => __( 'Day boat rental', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'day',
			'price'     => 340,
			'resources' => array( 'pebblet' ),
		),
	),
	'rates'     => array(
		'saltlark-base'    => array(
			'resource' => 'saltlark',
			'price'    => 490,
		),
		'saltlark-weekend' => array(
			'resource' => 'saltlark',
			'weekend'  => true,
			'price'    => 560,
		),
		'wrenna-base'      => array(
			'resource' => 'wrenna',
			'price'    => 390,
		),
		'wrenna-weekend'   => array(
			'resource' => 'wrenna',
			'weekend'  => true,
			'price'    => 450,
		),
		'fernwake-base'    => array(
			'resource' => 'fernwake',
			'price'    => 620,
		),
		'fernwake-weekend' => array(
			'resource' => 'fernwake',
			'weekend'  => true,
			'price'    => 690,
		),
		'pebblet-base'     => array(
			'resource' => 'pebblet',
			'price'    => 340,
		),
		'pebblet-weekend'  => array(
			'resource' => 'pebblet',
			'weekend'  => true,
			'price'    => 390,
		),
	),
);
