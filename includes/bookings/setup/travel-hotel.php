<?php
/**
 * Bookings: stay data the setup wizard writes for the demo "Tallowbrook Hotel"
 * (read by ARNSMESU_Setup_Wizard_Bookings::apply(); keys are the demo's own IDs,
 * the same as ARN Smart Vendix's, so the rows stay theirs after a move).
 *
 * Each room type is one unit with its stock (quantity: rooms of the type) and
 * its stay settings (check-in, check-out, guests), with one rate plan of unit
 * "night". "rates" are its two prices: the base and the weekend price (Friday
 * and Saturday nights). Weekly rows of the site's hours: weekday (1 Monday …
 * 7 Sunday), from and to (H:i). Minutes for notice and cancelling, days for
 * booking ahead.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'kind'      => 'stays',
	'settings'  => array(
		'min_notice'     => 360,
		'max_ahead_days' => 365,
		'cancel_until'   => 10080,
	),
	'stay'      => array(
		'checkin'  => '15:00',
		'checkout' => '11:00',
	),
	'hours'     => array(
		'work' => array(
			array( 1, '07:00', '23:00' ),
			array( 2, '07:00', '23:00' ),
			array( 3, '07:00', '23:00' ),
			array( 4, '07:00', '23:00' ),
			array( 5, '07:00', '23:00' ),
			array( 6, '07:00', '23:00' ),
			array( 7, '07:00', '23:00' ),
		),
	),
	'resources' => array(
		'classic-queen'  => array(
			'kind'     => 'unit',
			'name'     => __( 'Classic Queen Room', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 8,
			'stay'     => array(
				'max_guests'   => 2,
				'max_adults'   => 2,
				'max_children' => 1,
			),
		),
		'courtyard-king' => array(
			'kind'     => 'unit',
			'name'     => __( 'Courtyard King Room', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 6,
			'stay'     => array(
				'max_guests'   => 3,
				'max_adults'   => 3,
				'max_children' => 1,
			),
		),
		'family-room'    => array(
			'kind'     => 'unit',
			'name'     => __( 'Family Room', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 4,
			'stay'     => array(
				'max_guests'   => 4,
				'max_adults'   => 4,
				'max_children' => 2,
			),
		),
		'garden-suite'   => array(
			'kind'     => 'unit',
			'name'     => __( 'Garden Suite', 'arn-smart-site-utilities-for-elementor' ),
			'quantity' => 2,
			'stay'     => array(
				'max_guests'   => 4,
				'max_adults'   => 4,
				'max_children' => 2,
			),
		),
	),
	'services'  => array(
		'classic-queen'  => array(
			'name'      => __( 'Flexible rate', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 189,
			'resources' => array( 'classic-queen' ),
		),
		'courtyard-king' => array(
			'name'      => __( 'Flexible rate', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 219,
			'resources' => array( 'courtyard-king' ),
		),
		'family-room'    => array(
			'name'      => __( 'Flexible rate', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 249,
			'resources' => array( 'family-room' ),
		),
		'garden-suite'   => array(
			'name'      => __( 'Flexible rate', 'arn-smart-site-utilities-for-elementor' ),
			'unit'      => 'night',
			'price'     => 309,
			'resources' => array( 'garden-suite' ),
		),
	),
	'rates'     => array(
		'classic-queen-base'     => array(
			'resource' => 'classic-queen',
			'price'    => 189,
		),
		'classic-queen-weekend'  => array(
			'resource' => 'classic-queen',
			'weekend'  => true,
			'price'    => 229,
		),
		'courtyard-king-base'    => array(
			'resource' => 'courtyard-king',
			'price'    => 219,
		),
		'courtyard-king-weekend' => array(
			'resource' => 'courtyard-king',
			'weekend'  => true,
			'price'    => 259,
		),
		'family-room-base'       => array(
			'resource' => 'family-room',
			'price'    => 249,
		),
		'family-room-weekend'    => array(
			'resource' => 'family-room',
			'weekend'  => true,
			'price'    => 289,
		),
		'garden-suite-base'      => array(
			'resource' => 'garden-suite',
			'price'    => 309,
		),
		'garden-suite-weekend'   => array(
			'resource' => 'garden-suite',
			'weekend'  => true,
			'price'    => 359,
		),
	),
);
