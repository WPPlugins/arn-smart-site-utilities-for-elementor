<?php
/**
 * Bookings (VDX-F-072 c): the writer of the bookings demos for the demo installer of the setup
 * wizard (ARNSMESU_Setup_Demo, includes/setup-demo/; its class docblock describes the keys).
 *
 * The demos of Healthcare, Law, Fitness & Beauty, Portfolio & Creative and Travel, Stay &
 * Rentals. Their data (data/<demo id>.json) is made from the demo plans by
 * tools/bookings-demo-build-free.js: this plugin has no Dynamic Content, so the plan's records
 * and profiles are the cards of the pages that list them, and only the posts of the law demos'
 * Insights and the unit and tour pages of the travel demos (their post types are the bookings
 * module's, ARNSMESU_Bookings_Unit_Posts) are records. The services, units and opening hours
 * come from the type's own step "bookings_setup" (ARNSMESU_Setup_Wizard_Bookings).
 *
 * The installer reads this file while the module may still be off, so the callbacks are
 * "Class::method" strings, loaded only when it calls them:
 *   setup        WordPress's own content types of the demo (the law demos' posts and their
 *                category), or the travel demo's unit or tour type, ARNSMESU_Bookings_Demo::setup;
 *   fields       the fields of the unit and tour types, ARNSMESU_Bookings_Demo_Travel::fields;
 *   records      the link of a unit or tour page to its rows, ARNSMESU_Bookings_Demo_Travel::record;
 *   parts        the booking form, the class timetable, the record, profile and project cards,
 *                the text blocks of a policy page, the announcement bar and the image gallery
 *                (ARNSMESU_Bookings_Demo_Pages::part); the travel parts "new:tr-*" and the
 *                Dining module's menu (ARNSMESU_Bookings_Demo_Travel);
 *   after_pages  the password of a client gallery page and the pages kept out of search
 *                engines (ARNSMESU_Bookings_Demo::after_pages);
 *   undo         the travel demo's post types and the links of its rows that stay
 *                (ARNSMESU_Bookings_Demo_Travel::undo).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'       => __( 'Bookings', 'arn-smart-site-utilities-for-elementor' ),
	'data_dir'    => __DIR__ . '/data',
	'demos'       => array(
		'healthcare-clinic'              => array(
			'type'    => 'healthcare',
			'variant' => '',
		),
		'healthcare-hospital'            => array(
			'type'    => 'healthcare',
			'variant' => 'hospital',
		),
		'healthcare-practice'            => array(
			'type'    => 'healthcare',
			'variant' => 'practice',
		),
		'law-firm'                       => array(
			'type'    => 'law',
			'variant' => '',
		),
		'law-solo'                       => array(
			'type'    => 'law',
			'variant' => 'solo',
		),
		'fitness-beauty-gym'             => array(
			'type'    => 'fitness-beauty',
			'variant' => '',
		),
		'fitness-beauty-beauty'          => array(
			'type'    => 'fitness-beauty',
			'variant' => 'beauty',
		),
		'portfolio-creative-photography' => array(
			'type'    => 'portfolio-creative',
			'variant' => '',
		),
		'portfolio-creative-design'      => array(
			'type'    => 'portfolio-creative',
			'variant' => 'design',
		),
		'portfolio-creative-agency'      => array(
			'type'    => 'portfolio-creative',
			'variant' => 'agency',
		),
		'portfolio-creative-artist'      => array(
			'type'    => 'portfolio-creative',
			'variant' => 'artist',
		),
		'travel-hotel'                   => array(
			'type'    => 'travel',
			'variant' => '',
		),
		'travel-holiday-home'            => array(
			'type'    => 'travel',
			'variant' => 'guesthouse',
		),
		'travel-tours'                   => array(
			'type'    => 'travel',
			'variant' => 'tours',
		),
		'travel-car-rental'              => array(
			'type'    => 'travel',
			'variant' => 'car-rental',
		),
		'travel-boat-charter'            => array(
			'type'    => 'travel',
			'variant' => 'boat-charter',
		),
		'travel-transfer'                => array(
			'type'    => 'travel',
			'variant' => 'transfer',
		),
	),
	'setup'       => 'ARNSMESU_Bookings_Demo::setup',
	'fields'      => 'ARNSMESU_Bookings_Demo_Travel::fields',
	'records'     => 'ARNSMESU_Bookings_Demo_Travel::record',
	'parts'       => array_merge(
		array_fill_keys(
			array(
				'new:hc-booking',
				'new:lf-booking',
				'new:booking',
				'new:timetable',
				'new:record-cards',
				'new:profile-cards',
				'new:portfolio-grid',
				'new:text-blocks',
				'new:widget-arnsmesu-announcement-bar',
				'new:widget-image-gallery',
			),
			'ARNSMESU_Bookings_Demo_Pages::part'
		),
		array_fill_keys(
			array(
				'new:tr-search',
				'new:tr-results',
				'new:tr-calendar',
				'new:tr-departures',
				'new:tr-transfer',
				'new:tr-rates',
				'new:tr-policy',
				'new:tr-map',
				'new:tr-manage',
			),
			'ARNSMESU_Bookings_Demo_Travel::part'
		),
		array(
			'new:dn-menu' => 'ARNSMESU_Bookings_Demo_Travel::dining_part',
		)
	),
	'after_pages' => 'ARNSMESU_Bookings_Demo::after_pages',
	'undo'        => 'ARNSMESU_Bookings_Demo_Travel::undo',
);
