<?php
/**
 * Bookings: appointment data the setup wizard writes for the demo "Northhallow Photo Studio"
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
		'step'           => 30,
		'min_notice'     => 4320,
		'max_ahead_days' => 180,
		'cancel_until'   => 2880,
	),
	'hours'    => array(
		'work' => array(
			array( 2, '10:00', '16:00' ),
			array( 3, '10:00', '16:00' ),
			array( 4, '10:00', '16:00' ),
			array( 5, '10:00', '16:00' ),
			array( 6, '09:00', '17:00' ),
		),
	),
	'services' => array(
		'portrait-session' => array(
			'name'          => __( 'Portrait session', 'arn-smart-site-utilities-for-elementor' ),
			'duration'      => 60,
			'buffer_before' => 15,
			'buffer_after'  => 15,
			'price'         => 350,
		),
		'family-session'   => array(
			'name'          => __( 'Family session outdoors', 'arn-smart-site-utilities-for-elementor' ),
			'duration'      => 90,
			'buffer_before' => 30,
			'buffer_after'  => 30,
			'price'         => 450,
		),
	),
);
