<?php
/**
 * Bookings: appointment data the setup wizard writes for the demo "Fernlow Clinic"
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
		'min_notice'     => 720,
		'max_ahead_days' => 60,
		'cancel_until'   => 1440,
	),
	'hours'    => array(
		'work' => array(
			array( 1, '08:00', '19:00' ),
			array( 2, '08:00', '19:00' ),
			array( 3, '08:00', '19:00' ),
			array( 4, '08:00', '19:00' ),
			array( 5, '08:00', '17:00' ),
			array( 6, '09:00', '13:00' ),
		),
	),
	'services' => array(
		'new-patient-visit'     => array(
			'name'         => __( 'New patient visit', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 10,
		),
		'check-up'              => array(
			'name'         => __( 'Preventive check-up', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 10,
		),
		'follow-up'             => array(
			'name'         => __( 'Follow-up visit', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 15,
			'buffer_after' => 5,
		),
		'well-child-visit'      => array(
			'name'         => __( 'Well-child visit', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 5,
		),
		'vaccination-visit'     => array(
			'name'         => __( 'Vaccination visit', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 15,
			'buffer_after' => 5,
		),
		'womens-health-consult' => array(
			'name'         => __( 'Women\'s health consultation', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 10,
		),
		'skin-check'            => array(
			'name'         => __( 'Skin check', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 20,
			'buffer_after' => 5,
		),
		'physio-assessment'     => array(
			'name'         => __( 'Physiotherapy assessment', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 45,
			'buffer_after' => 15,
		),
		'physio-session'        => array(
			'name'         => __( 'Physiotherapy session', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 10,
		),
	),
	'closures' => array(
		array(
			'days'  => 24,
			'label' => __( 'Closed for staff training (sample date, change or delete)', 'arn-smart-site-utilities-for-elementor' ),
		),
	),
);
