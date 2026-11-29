<?php
/**
 * Site type of the setup wizard: Events (VDX-F-072 e, wave e1; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * The type itself is an event organizer (concerts, conferences, workshops, meetups): the
 * feature "events" switches the events module on (events with one ticket type, paid or free
 * registration, the QR ticket e-mail, the attendee list); the events themselves are at /events/
 * (the archive of the event type). The feature "events_pages" runs the four steps of the demo
 * installer (includes/setup-demo/wizard-steps.php, writer includes/events/demo/writer.php, demo
 * "events-organizer"): the sample events with their categories, venues and tickets, the pages,
 * the contact form and the menus.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_demo_steps = require dirname( __DIR__ ) . '/setup-demo/wizard-steps.php';

return array(
	'label'           => __( 'Events', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Concerts, conferences and workshops with tickets and registration.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-tickets-alt',
	'order'           => 60,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for an events site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Event organizer', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of events business', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Events with one ticket type, paid or free registration, a QR ticket by e-mail and the attendee list, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'events', 'events_pages', 'seo' ),
		),
		// The other edition's level: shown with a badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
	'catalog'         => array(
		'events'       => array(
			'group'   => 'site',
			'label'   => __( 'Events and tickets', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Events with dates, one ticket type, paid tickets held while the buyer pays, free registration, a QR ticket by e-mail and the attendee list. Paid tickets need WooCommerce.', 'arn-smart-site-utilities-for-elementor' ),
			'modules' => array(
				'smart_features' => array(
					'events' => array(
						'enabled' => true,
					),
				),
			),
		),
		'events_pages' => array(
			'group' => 'site',
			'label' => __( 'Sample events and pages', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'Sample events with dates and tickets to edit, with the pages, form and menus of the demo. The events need "Events and tickets".', 'arn-smart-site-utilities-for-elementor' ),
		),
	),
	'steps'           => array_map(
		static function ( $step ) {
			$step['feature'] = 'events_pages';
			return $step;
		},
		$arnsmesu_demo_steps['steps']
	),
	'backup_kinds'    => $arnsmesu_demo_steps['backup_kinds'],
);
