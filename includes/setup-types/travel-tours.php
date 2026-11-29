<?php
/**
 * Site type variant of the setup wizard: Travel, Stay & Rentals → Tours and travel agency
 * (VDX-F-077, 4.0.0-d; ARNSMESU_Setup_Wizard_Types merges it into travel.php).
 *
 * Tours with weekly departures (the sample Quillridge Tours): each tour is a group class of the
 * one Calendar, priced per seat, whose departures the weekly timetable opens; private tours are
 * asked for with a form. It keeps the type's steps and backup kinds; only the Simple level's
 * summary and the feature "bookings" differ.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_bookings_type = require dirname( __DIR__ ) . '/bookings/demo/wizard-type.php';

return array(
	'extends'  => 'travel',
	'variants' => array(
		'tours' => array(
			'label'   => __( 'Tours and travel agency', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Tours and travel agency: tours with weekly departures, seats left on each and a request form for private tours.', 'arn-smart-site-utilities-for-elementor' ),
			'levels'  => array(
				'simple' => array(
					'summary' => __( 'Tours with their weekly departures and the seats left, a request form for private tours, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'catalog' => array(
				'bookings' => array(
					'group'   => 'site',
					'label'   => __( 'Online booking of departures', 'arn-smart-site-utilities-for-elementor' ),
					'desc'    => __( 'Seats on the departures of the weekly timetable, no overbooking, a confirmation e-mail with a link to cancel.', 'arn-smart-site-utilities-for-elementor' ),
					'modules' => array(
						'smart_features' => array(
							'bookings' => $arnsmesu_bookings_type['module'],
						),
					),
				),
			),
		),
	),
);
