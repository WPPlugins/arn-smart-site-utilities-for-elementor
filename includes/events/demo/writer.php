<?php
/**
 * Events (VDX-F-072 e): the writer of the event organizer demo (type "events") for the demo
 * installer of the setup wizard (ARNSMESU_Setup_Demo, includes/setup-demo/; its class docblock
 * describes the keys). Its data is the Simple level of Vendix Pro's demo of the same ID, with this
 * plugin's widgets and one ticket type per event.
 *
 * The installer reads this file while the module may still be off (the setup wizard turns it
 * on), so the callbacks are "Class::method" strings, loaded only when it calls them:
 *   setup  the event categories, venues and sample events (ARNSMESU_Events_Demo);
 *   parts  the event list (ARNSMESU_Events_Demo::part());
 *   undo   the date rows of the deleted sample events.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'    => __( 'Events', 'arn-smart-site-utilities-for-elementor' ),
	'data_dir' => __DIR__ . '/data',
	'demos'    => array(
		'events-organizer' => array(
			'type'    => 'events',
			'variant' => '',
		),
	),
	'setup'    => 'ARNSMESU_Events_Demo::setup',
	'parts'    => array(
		'new:ev-list' => 'ARNSMESU_Events_Demo::part',
	),
	'undo'     => 'ARNSMESU_Events_Demo::undo',
);
