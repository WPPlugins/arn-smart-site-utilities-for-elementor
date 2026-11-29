<?php
/**
 * Bookings: appointment data the setup wizard writes for the demo "Sorrelby Salon & Spa"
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
		'min_notice'     => 180,
		'max_ahead_days' => 60,
		'cancel_until'   => 1440,
	),
	'hours'    => array(
		'work' => array(
			array( 2, '09:30', '18:00' ),
			array( 3, '09:30', '18:00' ),
			array( 4, '09:30', '20:00' ),
			array( 5, '09:30', '20:00' ),
			array( 6, '09:00', '17:00' ),
		),
	),
	'services' => array(
		'cut-finish'      => array(
			'name'         => __( 'Cut and finish', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 60,
			'buffer_after' => 10,
			'price'        => 75,
		),
		'short-cut'       => array(
			'name'         => __( 'Short hair cut and finish', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 45,
			'buffer_after' => 10,
			'price'        => 55,
		),
		'blow-dry'        => array(
			'name'         => __( 'Wash and blow-dry', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 45,
			'buffer_after' => 5,
			'price'        => 45,
		),
		'root-colour'     => array(
			'name'         => __( 'Root color', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 90,
			'buffer_after' => 10,
			'price'        => 95,
		),
		'skin-test'       => array(
			'name'     => __( 'Color skin test', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 10,
		),
		'facial-classic'  => array(
			'name'         => __( 'Classic facial', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 60,
			'buffer_after' => 15,
			'price'        => 95,
		),
		'facial-express'  => array(
			'name'         => __( 'Express facial', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 10,
			'price'        => 55,
		),
		'massage-30'      => array(
			'name'         => __( 'Back, neck and shoulder massage', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 15,
			'price'        => 60,
		),
		'massage-60'      => array(
			'name'         => __( 'Full body massage', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 60,
			'buffer_after' => 15,
			'price'        => 105,
		),
		'manicure'        => array(
			'name'         => __( 'Manicure', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 40,
			'buffer_after' => 10,
			'price'        => 35,
		),
		'gel-manicure'    => array(
			'name'         => __( 'Gel manicure', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 60,
			'buffer_after' => 10,
			'price'        => 50,
		),
		'pedicure'        => array(
			'name'         => __( 'Pedicure', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 50,
			'buffer_after' => 10,
			'price'        => 55,
		),
		'barber-cut'      => array(
			'name'         => __( 'Barber cut', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 30,
			'buffer_after' => 5,
			'price'        => 35,
		),
		'beard-trim'      => array(
			'name'         => __( 'Beard trim and shape', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 20,
			'buffer_after' => 5,
			'price'        => 22,
		),
		'hot-towel-shave' => array(
			'name'         => __( 'Hot towel shave', 'arn-smart-site-utilities-for-elementor' ),
			'duration'     => 40,
			'buffer_after' => 10,
			'price'        => 40,
		),
	),
);
