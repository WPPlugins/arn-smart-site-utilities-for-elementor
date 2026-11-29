<?php
/**
 * Bookings: the table reservation the setup wizard writes for the Restaurant & Cafe demo
 * "Larkmoor Kitchen" (4.0.0-f, PZ2-ST06-05; read by ARNSMESU_Setup_Wizard_Bookings::apply();
 * keys are the demo's own IDs; content from demo-f/restaurant-full-service.json, booking_settings).
 * The restaurant books tables on the one Calendar of the appointment engine: "Table reservation"
 * is a service of 90 minutes whose capacity is the guests of one sitting (16), and the size of a
 * party is the seats of the guest who books. The opening hours of the demo (lunch and dinner;
 * closed on Monday) are the site hours; a sitting ends by closing time, so the last start is 90
 * minutes before it. On the one Calendar a sitting holds its 90 minutes: guests join it while it
 * has seats.
 * Weekly rows: weekday (1 Monday … 7 Sunday), from and to (H:i). Minutes for notice and
 * cancelling, days for booking ahead.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'settings' => array(
		'step'           => 30,
		'min_notice'     => 120,
		'max_ahead_days' => 60,
		'cancel_until'   => 120,
	),
	'hours'    => array(
		'work' => array(
			array( 2, '11:30', '14:30' ),
			array( 2, '17:30', '22:00' ),
			array( 3, '11:30', '14:30' ),
			array( 3, '17:30', '22:00' ),
			array( 4, '11:30', '14:30' ),
			array( 4, '17:30', '22:00' ),
			array( 5, '11:30', '14:30' ),
			array( 5, '17:30', '23:00' ),
			array( 6, '11:30', '14:30' ),
			array( 6, '17:30', '23:00' ),
			array( 7, '11:30', '15:30' ),
			array( 7, '17:30', '21:00' ),
		),
	),
	'services' => array(
		'table-reservation' => array(
			'name'     => __( 'Table reservation', 'arn-smart-site-utilities-for-elementor' ),
			'duration' => 90,
			'capacity' => 16,
			'price'    => 0,
		),
	),
);
