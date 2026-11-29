<?php
/**
 * Bookings: appointment data the setup wizard writes for the demo "Pellwick Studio"
 * (read by ARNSMESU_Setup_Wizard_Bookings::apply(); keys are the demo's own IDs).
 *
 * Weekly rows: weekday (1 Monday … 7 Sunday), from and to (H:i). Minutes for
 * notice and cancelling, days for booking ahead. Tier "pro" rows are written
 * only on the Advanced level.
 *
 * Group classes are services with places (capacity; their price is the plan's
 * single class). "programs" is the weekly timetable of the plan's sessions on the
 * one Calendar: a class, a day and a start; it runs "weeks" from the apply. This
 * plugin has no coaches, rooms or waiting list, and its Calendar holds one thing
 * at a time, so a class that would overlap an earlier class of the same day is
 * left out (Monday 07:00 Strength Basics, Tuesday 18:30 Boxing Fundamentals,
 * Wednesday 18:30 Conditioning Circuit, Thursday 07:15 and Saturday 09:00
 * Reformer Pilates, Friday 18:00 Boxing Fundamentals, Saturday 10:15 Mat
 * Pilates), and so is the members-only Reformer class (Vendix Pro).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'settings' => array(
		'step'           => 15,
		'min_notice'     => 120,
		'max_ahead_days' => 30,
		'cancel_until'   => 360,
	),
	'hours'    => array(
		'work' => array(
			array( 1, '06:30', '21:00' ),
			array( 2, '06:30', '21:00' ),
			array( 3, '06:30', '21:00' ),
			array( 4, '06:30', '21:00' ),
			array( 5, '06:30', '20:00' ),
			array( 6, '08:00', '14:00' ),
			array( 7, '09:00', '13:00' ),
		),
	),
	'services' => array(
		'studio-intro'          => array(
			'name'     => __( 'Studio intro', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 30,
		),
		'pt-60'                 => array(
			'name'         => __( 'Personal training, 60 minutes', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 60,
			'buffer_after' => 15,
			'price'        => 95,
		),
		'pt-30'                 => array(
			'name'         => __( 'Personal training, 30 minutes', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 10,
			'price'        => 55,
		),
		'private-yoga'          => array(
			'name'         => __( 'Private yoga or mobility, 60 minutes', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 60,
			'buffer_after' => 15,
			'price'        => 90,
		),
		'class-vinyasa'         => array(
			'name'     => __( 'Vinyasa Flow', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 60,
			'capacity' => 16,
			'price'    => 25,
		),
		'class-strength-basics' => array(
			'name'     => __( 'Strength Basics', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 50,
			'capacity' => 10,
			'price'    => 25,
		),
		'class-conditioning'    => array(
			'name'     => __( 'Conditioning Circuit', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 45,
			'capacity' => 10,
			'price'    => 25,
		),
		'class-boxing'          => array(
			'name'     => __( 'Boxing Fundamentals', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 60,
			'capacity' => 12,
			'price'    => 25,
		),
		'class-reformer'        => array(
			'name'     => __( 'Reformer Pilates', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 50,
			'capacity' => 6,
			'price'    => 38,
		),
		'class-mat-pilates'     => array(
			'name'     => __( 'Mat Pilates', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 50,
			'capacity' => 14,
			'price'    => 25,
		),
		'class-slow-yoga'       => array(
			'name'     => __( 'Slow Yoga & Stretch', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 60,
			'capacity' => 16,
			'price'    => 25,
		),
		'class-mobility'        => array(
			'name'     => __( 'Mobility Hour', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 45,
			'capacity' => 16,
			'price'    => 25,
		),
	),
	'weeks'    => 8,
	'programs' => array(
		'mon-0645-vinyasa'      => array(
			'service' => 'class-vinyasa',
			'weekday' => 1,
			'start'   => '06:45',
		),
		'mon-1215-conditioning' => array(
			'service' => 'class-conditioning',
			'weekday' => 1,
			'start'   => '12:15',
		),
		'mon-1800-boxing'       => array(
			'service' => 'class-boxing',
			'weekday' => 1,
			'start'   => '18:00',
		),
		'mon-1915-conditioning' => array(
			'service' => 'class-conditioning',
			'weekday' => 1,
			'start'   => '19:15',
		),
		'tue-0715-reformer'     => array(
			'service' => 'class-reformer',
			'weekday' => 2,
			'start'   => '07:15',
		),
		'tue-1215-mat-pilates'  => array(
			'service' => 'class-mat-pilates',
			'weekday' => 2,
			'start'   => '12:15',
		),
		'tue-1800-slow-yoga'    => array(
			'service' => 'class-slow-yoga',
			'weekday' => 2,
			'start'   => '18:00',
		),
		'tue-1930-vinyasa'      => array(
			'service' => 'class-vinyasa',
			'weekday' => 2,
			'start'   => '19:30',
		),
		'wed-0645-mobility'     => array(
			'service' => 'class-mobility',
			'weekday' => 3,
			'start'   => '06:45',
		),
		'wed-1215-strength'     => array(
			'service' => 'class-strength-basics',
			'weekday' => 3,
			'start'   => '12:15',
		),
		'wed-1730-reformer'     => array(
			'service' => 'class-reformer',
			'weekday' => 3,
			'start'   => '17:30',
		),
		'wed-1830-mat-pilates'  => array(
			'service' => 'class-mat-pilates',
			'weekday' => 3,
			'start'   => '18:30',
		),
		'thu-0700-strength'     => array(
			'service' => 'class-strength-basics',
			'weekday' => 4,
			'start'   => '07:00',
		),
		'thu-1800-boxing'       => array(
			'service' => 'class-boxing',
			'weekday' => 4,
			'start'   => '18:00',
		),
		'thu-1915-conditioning' => array(
			'service' => 'class-conditioning',
			'weekday' => 4,
			'start'   => '19:15',
		),
		'fri-0645-vinyasa'      => array(
			'service' => 'class-vinyasa',
			'weekday' => 5,
			'start'   => '06:45',
		),
		'fri-1215-conditioning' => array(
			'service' => 'class-conditioning',
			'weekday' => 5,
			'start'   => '12:15',
		),
		'fri-1730-reformer'     => array(
			'service' => 'class-reformer',
			'weekday' => 5,
			'start'   => '17:30',
		),
		'sat-0830-strength'     => array(
			'service' => 'class-strength-basics',
			'weekday' => 6,
			'start'   => '08:30',
		),
		'sat-1000-boxing'       => array(
			'service' => 'class-boxing',
			'weekday' => 6,
			'start'   => '10:00',
		),
		'sun-0930-slow-yoga'    => array(
			'service' => 'class-slow-yoga',
			'weekday' => 7,
			'start'   => '09:30',
		),
		'sun-1100-mobility'     => array(
			'service' => 'class-mobility',
			'weekday' => 7,
			'start'   => '11:00',
		),
	),
);
