<?php
/**
 * Site type of the setup wizard: Travel, Stay & Rentals (VDX-F-077, 4.0.0-d; the keys are
 * described in ARNSMESU_Setup_Wizard_Types).
 *
 * Six demos in one flat list (konaklama-d/PLAN.md 7.2): the type's own choice is a hotel (the
 * sample Tallowbrook Hotel); the variants are a guesthouse with holiday homes
 * (travel-guesthouse.php), a tour and travel agency (travel-tours.php), a car rental
 * (travel-car-rental.php), a boat and yacht charter (travel-boat-charter.php) and an airport
 * transfer (travel-transfer.php). The three sub-options of VDX-NEW-13 are the groups the card
 * names in its line. Simple installs the sample site of the choice: the step "bookings_setup"
 * writes its units with their stock, rate plans and base and weekend prices, or the tours with
 * their weekly departures on the one Calendar (ARNSMESU_Setup_Wizard_Bookings); the demo steps
 * register the unit or tour pages (ARNSMESU_Bookings_Unit_Posts) and make them, its pages,
 * forms and menus (includes/bookings/demo/). The feature "bookings" also sets how visitors book
 * stays (the site's one mode) and the check-in and check-out times of the choice.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_bookings_type = require dirname( __DIR__ ) . '/bookings/demo/wizard-type.php';

return array(
	'label'           => __( 'Travel, Stay & Rentals', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Hotel and guesthouse, tours and travel agency, car and boat rental and transfer: dates, availability and online booking.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-palmtree',
	'order'           => 75,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for a travel, stay or rental site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Hotel', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of business', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Rooms with their stock, booking by date without double booking, base and weekend prices, an availability calendar, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'bookings', 'seo' ),
		),
		// Vendix Pro's level: shown with a "Pro" badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
	'catalog'         => array(
		'bookings' => array(
			'group'   => 'site',
			'label'   => __( 'Online booking by date', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Free rooms for the dates asked, no double booking, the price for the stay, a confirmation e-mail with a link to cancel.', 'arn-smart-site-utilities-for-elementor' ),
			'modules' => array(
				'smart_features' => array(
					'bookings' => array_merge(
						$arnsmesu_bookings_type['module'],
						array(
							'stay_mode'     => 'book',
							'stay_checkin'  => '15:00',
							'stay_checkout' => '11:00',
						)
					),
				),
			),
		),
	),
	'steps'           => array_merge(
		array(
			'bookings_setup' => array_merge(
				array( 'label' => __( 'Units, rate plans, prices and opening hours', 'arn-smart-site-utilities-for-elementor' ) ),
				$arnsmesu_bookings_type['step']
			),
		),
		$arnsmesu_bookings_type['record_steps'],
		$arnsmesu_bookings_type['steps']
	),
	'backup_kinds'    => $arnsmesu_bookings_type['backup_kinds'],
);
