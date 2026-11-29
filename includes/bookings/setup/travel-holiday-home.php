<?php
/**
 * Bookings: stay data the setup wizard writes for the demo "Cobblewick Cottages"
 * (read by ARNSMESU_Setup_Wizard_Bookings::apply(); keys are the demo's own IDs,
 * the same as ARN Smart Vendix's).
 *
 * Each cottage is one unit (quantity 1) with its stay settings and one rate plan
 * of unit "night"; "rates" are its base and weekend price. Stays are requests
 * first (the site's stay mode "request", set by the variant's feature "bookings").
 * Weekly rows of the site's hours: weekday (1 Monday … 7 Sunday), from and to
 * (H:i). Minutes for notice and cancelling, days for booking ahead.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'kind'      => 'stays',
	'settings'  => array(
		'min_notice'     => 2880,
		'max_ahead_days' => 450,
		'cancel_until'   => 43200,
	),
	'stay'      => array(
		'checkin'  => '16:00',
		'checkout' => '10:00',
	),
	'hours'     => array(
		'work' => array(
			array( 1, '09:00', '19:00' ),
			array( 2, '09:00', '19:00' ),
			array( 3, '09:00', '19:00' ),
			array( 4, '09:00', '19:00' ),
			array( 5, '09:00', '19:00' ),
			array( 6, '09:00', '19:00' ),
			array( 7, '09:00', '19:00' ),
		),
	),
	'resources' => array(
		'orchard-cottage' => array(
			'kind'     => 'unit',
			'name'     => __( 'The Orchard Cottage', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 1,
			'stay'     => array(
				'max_guests'   => 4,
				'max_adults'   => 4,
				'max_children' => 3,
			),
		),
		'boathouse-loft'  => array(
			'kind'     => 'unit',
			'name'     => __( 'The Boathouse Loft', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 1,
			'stay'     => array(
				'max_guests'   => 2,
				'max_adults'   => 2,
				'max_children' => 0,
			),
		),
		'birch-house'     => array(
			'kind'     => 'unit',
			'name'     => __( 'The Birch House', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 1,
			'stay'     => array(
				'max_guests'   => 6,
				'max_adults'   => 6,
				'max_children' => 4,
			),
		),
	),
	'services'  => array(
		'orchard-cottage' => array(
			'name'      => __( 'Cottage stay', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 195,
			'resources' => array( 'orchard-cottage' ),
		),
		'boathouse-loft'  => array(
			'name'      => __( 'Cottage stay', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 165,
			'resources' => array( 'boathouse-loft' ),
		),
		'birch-house'     => array(
			'name'      => __( 'Cottage stay', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 265,
			'resources' => array( 'birch-house' ),
		),
	),
	'rates'     => array(
		'orchard-cottage-base'    => array(
			'resource' => 'orchard-cottage',
			'price'    => 195,
		),
		'orchard-cottage-weekend' => array(
			'resource' => 'orchard-cottage',
			'weekend'  => true,
			'price'    => 245,
		),
		'boathouse-loft-base'     => array(
			'resource' => 'boathouse-loft',
			'price'    => 165,
		),
		'boathouse-loft-weekend'  => array(
			'resource' => 'boathouse-loft',
			'weekend'  => true,
			'price'    => 205,
		),
		'birch-house-base'        => array(
			'resource' => 'birch-house',
			'price'    => 265,
		),
		'birch-house-weekend'     => array(
			'resource' => 'birch-house',
			'weekend'  => true,
			'price'    => 325,
		),
	),
);
