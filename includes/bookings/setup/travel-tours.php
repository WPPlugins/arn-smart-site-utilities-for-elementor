<?php
/**
 * Bookings: tour data the setup wizard writes for the demo "Quillridge Tours"
 * (read by ARNSMESU_Setup_Wizard_Bookings::apply(); keys are the demo's own IDs,
 * the same as ARN Smart Vendix's).
 *
 * A tour is a group class of the one Calendar: its capacity is the seats of a
 * departure and its price the price of one seat. "programs" is the weekly
 * timetable that opens the departures eight weeks ahead
 * (ARNSMESU_Bookings_Classes); the site's hours run from the first departure to
 * the end of the last one (the sunset hike ends at 20:00). The two-day trip runs
 * from 07:30 to 17:30 the next day (services.settings departure_days and
 * departure_end) on four fixed dates, 3, 5, 7 and 9 weeks after the apply
 * ("date": days from it). Weekly rows: weekday (1 Monday … 7 Sunday), from and to (H:i). Minutes
 * for notice and cancelling, days for booking ahead.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'kind'     => 'tours',
	'settings' => array(
		'min_notice'     => 720,
		'max_ahead_days' => 270,
		'cancel_until'   => 2880,
	),
	'hours'    => array(
		'work' => array(
			array( 1, '07:30', '20:00' ),
			array( 2, '07:30', '20:00' ),
			array( 3, '07:30', '20:00' ),
			array( 4, '07:30', '20:00' ),
			array( 5, '07:30', '20:00' ),
			array( 6, '07:30', '20:00' ),
			array( 7, '07:30', '20:00' ),
		),
	),
	'services' => array(
		'walking-tour'   => array(
			'name'     => __( 'Old Town Walking Tour', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 120,
			'price'    => 39,
			'capacity' => 14,
		),
		'sunset-hike'    => array(
			'name'     => __( 'High Desert Sunset Hike', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 180,
			'price'    => 65,
			'capacity' => 10,
		),
		'canyon-day'     => array(
			'name'     => __( 'Canyon Country Day Trip', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 540,
			'price'    => 149,
			'capacity' => 12,
		),
		'villages-drive' => array(
			'name'     => __( 'Mountain Villages Scenic Drive', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 360,
			'price'    => 119,
			'capacity' => 12,
		),
		'two-day-trip'   => array(
			'name'     => __( 'Two-Day Canyon and Mesa Trip', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 2040,
			'price'    => 595,
			'capacity' => 8,
			'settings' => array(
				'departure_days' => 2,
				'departure_end'  => '17:30',
			),
		),
	),
	'programs' => array(
		'walking-mon-1000'  => array(
			'service' => 'walking-tour',
			'weekday' => 1,
			'start'   => '10:00',
		),
		'walking-mon-1500'  => array(
			'service' => 'walking-tour',
			'weekday' => 1,
			'start'   => '15:00',
		),
		'walking-tue-1000'  => array(
			'service' => 'walking-tour',
			'weekday' => 2,
			'start'   => '10:00',
		),
		'walking-tue-1500'  => array(
			'service' => 'walking-tour',
			'weekday' => 2,
			'start'   => '15:00',
		),
		'walking-wed-1000'  => array(
			'service' => 'walking-tour',
			'weekday' => 3,
			'start'   => '10:00',
		),
		'walking-wed-1500'  => array(
			'service' => 'walking-tour',
			'weekday' => 3,
			'start'   => '15:00',
		),
		'walking-thu-1000'  => array(
			'service' => 'walking-tour',
			'weekday' => 4,
			'start'   => '10:00',
		),
		'walking-thu-1500'  => array(
			'service' => 'walking-tour',
			'weekday' => 4,
			'start'   => '15:00',
		),
		'walking-fri-1000'  => array(
			'service' => 'walking-tour',
			'weekday' => 5,
			'start'   => '10:00',
		),
		'walking-fri-1500'  => array(
			'service' => 'walking-tour',
			'weekday' => 5,
			'start'   => '15:00',
		),
		'walking-sat-1000'  => array(
			'service' => 'walking-tour',
			'weekday' => 6,
			'start'   => '10:00',
		),
		'walking-sat-1500'  => array(
			'service' => 'walking-tour',
			'weekday' => 6,
			'start'   => '15:00',
		),
		'walking-sun-1000'  => array(
			'service' => 'walking-tour',
			'weekday' => 7,
			'start'   => '10:00',
		),
		'walking-sun-1500'  => array(
			'service' => 'walking-tour',
			'weekday' => 7,
			'start'   => '15:00',
		),
		'sunset-tue-1700'   => array(
			'service' => 'sunset-hike',
			'weekday' => 2,
			'start'   => '17:00',
		),
		'sunset-thu-1700'   => array(
			'service' => 'sunset-hike',
			'weekday' => 4,
			'start'   => '17:00',
		),
		'sunset-sat-1700'   => array(
			'service' => 'sunset-hike',
			'weekday' => 6,
			'start'   => '17:00',
		),
		'canyon-mon-0800'   => array(
			'service' => 'canyon-day',
			'weekday' => 1,
			'start'   => '08:00',
		),
		'canyon-wed-0800'   => array(
			'service' => 'canyon-day',
			'weekday' => 3,
			'start'   => '08:00',
		),
		'canyon-fri-0800'   => array(
			'service' => 'canyon-day',
			'weekday' => 5,
			'start'   => '08:00',
		),
		'villages-sun-0900' => array(
			'service' => 'villages-drive',
			'weekday' => 7,
			'start'   => '09:00',
		),
		'two-day-21'        => array(
			'service' => 'two-day-trip',
			'date'    => 21,
			'start'   => '07:30',
		),
		'two-day-35'        => array(
			'service' => 'two-day-trip',
			'date'    => 35,
			'start'   => '07:30',
		),
		'two-day-49'        => array(
			'service' => 'two-day-trip',
			'date'    => 49,
			'start'   => '07:30',
		),
		'two-day-63'        => array(
			'service' => 'two-day-trip',
			'date'    => 63,
			'start'   => '07:30',
		),
	),
);
