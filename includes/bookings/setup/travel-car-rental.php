<?php
/**
 * Bookings: rental data the setup wizard writes for the demo "Pinderly Car Rental"
 * (read by ARNSMESU_Setup_Wizard_Bookings::apply(); keys are the demo's own IDs,
 * the same as ARN Smart Vendix's).
 *
 * Each car class is one unit of kind "vehicle" with its stock (quantity: cars of
 * the class) and one rate plan of unit "day": a rental day is 24 hours from the
 * pickup time, and 90 minutes after the return the car is cleaned (buffer_after).
 * Pickup and return fall in the site's opening hours ("hours", the rental desk's).
 * "rates" are the day and the weekend-day price (Saturday and Sunday). Minutes
 * for notice and cancelling, days for booking ahead.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'kind'      => 'stays',
	'settings'  => array(
		'min_notice'     => 240,
		'max_ahead_days' => 330,
		'cancel_until'   => 2880,
	),
	'hours'     => array(
		'work' => array(
			array( 1, '08:00', '18:00' ),
			array( 2, '08:00', '18:00' ),
			array( 3, '08:00', '18:00' ),
			array( 4, '08:00', '18:00' ),
			array( 5, '08:00', '18:00' ),
			array( 6, '09:00', '16:00' ),
			array( 7, '10:00', '14:00' ),
		),
	),
	'resources' => array(
		'economy'      => array(
			'kind'     => 'vehicle',
			'name'     => __( 'Economy hatchback', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 4,
		),
		'midsize'      => array(
			'kind'     => 'vehicle',
			'name'     => __( 'Midsize sedan', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 5,
		),
		'compact-suv'  => array(
			'kind'     => 'vehicle',
			'name'     => __( 'Compact SUV, AWD', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 6,
		),
		'fullsize-suv' => array(
			'kind'     => 'vehicle',
			'name'     => __( 'Full-size SUV, 7 seats, 4WD', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 3,
		),
		'minivan'      => array(
			'kind'     => 'vehicle',
			'name'     => __( 'Minivan, 7 seats', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 2,
		),
		'pickup'       => array(
			'kind'     => 'vehicle',
			'name'     => __( 'Pickup truck, crew cab, 4WD', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 2,
		),
	),
	'services'  => array(
		'economy'      => array(
			'name'         => __( 'Daily rental', 'arn-smart-site-utilities-for-elementor' ),
			'unit'         => 'day',
			'price'        => 49,
			'buffer_after' => 90,
			'resources'    => array( 'economy' ),
		),
		'midsize'      => array(
			'name'         => __( 'Daily rental', 'arn-smart-site-utilities-for-elementor' ),
			'unit'         => 'day',
			'price'        => 58,
			'buffer_after' => 90,
			'resources'    => array( 'midsize' ),
		),
		'compact-suv'  => array(
			'name'         => __( 'Daily rental', 'arn-smart-site-utilities-for-elementor' ),
			'unit'         => 'day',
			'price'        => 74,
			'buffer_after' => 90,
			'resources'    => array( 'compact-suv' ),
		),
		'fullsize-suv' => array(
			'name'         => __( 'Daily rental', 'arn-smart-site-utilities-for-elementor' ),
			'unit'         => 'day',
			'price'        => 109,
			'buffer_after' => 90,
			'resources'    => array( 'fullsize-suv' ),
		),
		'minivan'      => array(
			'name'         => __( 'Daily rental', 'arn-smart-site-utilities-for-elementor' ),
			'unit'         => 'day',
			'price'        => 99,
			'buffer_after' => 90,
			'resources'    => array( 'minivan' ),
		),
		'pickup'       => array(
			'name'         => __( 'Daily rental', 'arn-smart-site-utilities-for-elementor' ),
			'unit'         => 'day',
			'price'        => 95,
			'buffer_after' => 90,
			'resources'    => array( 'pickup' ),
		),
	),
	'rates'     => array(
		'economy-base'         => array(
			'resource' => 'economy',
			'price'    => 49,
		),
		'economy-weekend'      => array(
			'resource' => 'economy',
			'weekend'  => true,
			'price'    => 59,
		),
		'midsize-base'         => array(
			'resource' => 'midsize',
			'price'    => 58,
		),
		'midsize-weekend'      => array(
			'resource' => 'midsize',
			'weekend'  => true,
			'price'    => 68,
		),
		'compact-suv-base'     => array(
			'resource' => 'compact-suv',
			'price'    => 74,
		),
		'compact-suv-weekend'  => array(
			'resource' => 'compact-suv',
			'weekend'  => true,
			'price'    => 89,
		),
		'fullsize-suv-base'    => array(
			'resource' => 'fullsize-suv',
			'price'    => 109,
		),
		'fullsize-suv-weekend' => array(
			'resource' => 'fullsize-suv',
			'weekend'  => true,
			'price'    => 129,
		),
		'minivan-base'         => array(
			'resource' => 'minivan',
			'price'    => 99,
		),
		'minivan-weekend'      => array(
			'resource' => 'minivan',
			'weekend'  => true,
			'price'    => 115,
		),
		'pickup-base'          => array(
			'resource' => 'pickup',
			'price'    => 95,
		),
		'pickup-weekend'       => array(
			'resource' => 'pickup',
			'weekend'  => true,
			'price'    => 110,
		),
	),
);
