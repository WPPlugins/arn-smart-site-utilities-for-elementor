<?php
/**
 * Bookings: appointment data the setup wizard writes for the demo "Hollis & Vane"
 * (read by ARNSMESU_Setup_Wizard_Bookings::apply(); keys are the demo's own IDs).
 *
 * Weekly rows: weekday (1 Monday … 7 Sunday), from and to (H:i). Minutes for
 * notice and cancelling, days for booking ahead. Tier "pro" rows are written
 * only on the Advanced level.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'settings' => array(
		'step'           => 15,
		'min_notice'     => 1440,
		'max_ahead_days' => 45,
		'cancel_until'   => 1440,
	),
	'hours'    => array(
		'work'   => array(
			array( 1, '10:00', '16:00' ),
			array( 2, '10:00', '16:00' ),
			array( 3, '10:00', '16:00' ),
			array( 4, '10:00', '16:00' ),
			array( 5, '10:00', '13:00' ),
		),
		'breaks' => array(
			array( 1, '12:30', '13:30' ),
			array( 2, '12:30', '13:30' ),
			array( 3, '12:30', '13:30' ),
			array( 4, '12:30', '13:30' ),
		),
	),
	'services' => array(
		'in-person' => array(
			'name'         => __( 'First conversation at the office', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 45,
			'buffer_after' => 15,
		),
		'phone'     => array(
			'name'         => __( 'First conversation by phone', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 10,
		),
	),
	'closures' => array(
		array(
			'days'  => 30,
			'label' => __( 'Office closed (sample date, change or delete)', 'arn-smart-site-utilities-for-elementor' ),
		),
	),
);
