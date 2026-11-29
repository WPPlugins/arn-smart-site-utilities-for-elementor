<?php
/**
 * Bookings: transfer data the setup wizard writes for the demo "Wendlow Airport Transfers"
 * (read by ARNSMESU_Setup_Wizard_Bookings::apply(); keys are the demo's own IDs,
 * the same as ARN Smart Vendix's).
 *
 * Each vehicle class is one unit of kind "vehicle" with its stock (quantity:
 * vehicles of the class). One service of unit "trip" is linked to every class,
 * as the transfer rules of the stays screen keep it
 * (ARNSMESU_Bookings_Transfer::save_rules()): notice, days ahead, cancelling and
 * 25 minutes after a trip before the vehicle drives again. "routes" are the one
 * price of each route between the plan's areas, driven both ways: a sedan for up
 * to 3 passengers; a larger group sends a request and staff answer with the
 * vehicle and the price. Minutes for notice and cancelling, days for booking
 * ahead.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_airport = __( 'Orlando airport (all terminals)', 'arn-smart-site-utilities-for-elementor' );

return array(
	'kind'      => 'transfers',
	'settings'  => array(
		'min_notice'     => 720,
		'max_ahead_days' => 365,
		'cancel_until'   => 1440,
	),
	'hours'     => array(
		'work' => array(
			array( 1, '05:00', '23:00' ),
			array( 2, '05:00', '23:00' ),
			array( 3, '05:00', '23:00' ),
			array( 4, '05:00', '23:00' ),
			array( 5, '05:00', '23:00' ),
			array( 6, '05:00', '23:00' ),
			array( 7, '05:00', '23:00' ),
		),
	),
	'resources' => array(
		'sedan'   => array(
			'kind'     => 'vehicle',
			'name'     => __( 'Sedan', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 3,
		),
		'van'     => array(
			'kind'     => 'vehicle',
			'name'     => __( 'Van', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 3,
		),
		'minibus' => array(
			'kind'     => 'vehicle',
			'name'     => __( 'Minibus', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 1,
		),
	),
	'services'  => array(
		'transfer' => array(
			'name'         => __( 'Airport transfer', 'arn-smart-site-utilities-for-elementor' ),
			'unit'         => 'trip',
			'price'        => 0,
			'buffer_after' => 25,
			'resources'    => array( 'sedan', 'van', 'minibus' ),
		),
	),
	'routes'    => array(
		'airport-downtown-sedan'    => array(
			'resource'   => 'sedan',
			'from'       => $arnsmesu_airport,
			'to'         => __( 'Downtown Orlando', 'arn-smart-site-utilities-for-elementor' ),
			'price'      => 65,
			'max_people' => 3,
			'duration'   => 35,
			'sort'       => 1,
		),
		'airport-convention-sedan'  => array(
			'resource'   => 'sedan',
			'from'       => $arnsmesu_airport,
			'to'         => __( 'Convention district', 'arn-smart-site-utilities-for-elementor' ),
			'price'      => 70,
			'max_people' => 3,
			'duration'   => 30,
			'sort'       => 2,
		),
		'airport-parks-sedan'       => array(
			'resource'   => 'sedan',
			'from'       => $arnsmesu_airport,
			'to'         => __( 'Theme park resort area', 'arn-smart-site-utilities-for-elementor' ),
			'price'      => 80,
			'max_people' => 3,
			'duration'   => 40,
			'sort'       => 3,
		),
		'airport-winter-park-sedan' => array(
			'resource'   => 'sedan',
			'from'       => $arnsmesu_airport,
			'to'         => __( 'Winter Park', 'arn-smart-site-utilities-for-elementor' ),
			'price'      => 75,
			'max_people' => 3,
			'duration'   => 40,
			'sort'       => 4,
		),
		'airport-cruise-port-sedan' => array(
			'resource'   => 'sedan',
			'from'       => $arnsmesu_airport,
			'to'         => __( 'Cruise port (Atlantic coast)', 'arn-smart-site-utilities-for-elementor' ),
			'price'      => 175,
			'max_people' => 3,
			'duration'   => 60,
			'sort'       => 5,
		),
	),
);
