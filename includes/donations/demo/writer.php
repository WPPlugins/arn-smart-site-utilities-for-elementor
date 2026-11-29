<?php
/**
 * Donations (VDX-F-072 e): the writer of the nonprofit demo (type "nonprofit") for the demo
 * installer of the setup wizard (ARNSMESU_Setup_Demo, includes/setup-demo/; its class docblock
 * describes the keys). Its data is the Simple level of Vendix Pro's demo of the same ID, with this
 * plugin's widgets and its one campaign.
 *
 * The installer reads this file while the module may still be off (the setup wizard turns it
 * on), so the callbacks are "Class::method" strings, loaded only when it calls them:
 *   setup  the sample campaign (ARNSMESU_Donations_Demo);
 *   parts  the donation form of the campaign (ARNSMESU_Donations_Demo::part()).
 * Undo setup deletes the campaign with the other sample records and keeps it once it received a
 * donation (ARNSMESU_Donations_Demo::keep_post()); no writer undo is needed (a campaign has no rows
 * of its own until it receives a donation).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'    => __( 'Donations', 'arn-smart-site-utilities-for-elementor' ),
	'data_dir' => __DIR__ . '/data',
	'demos'    => array(
		'nonprofit' => array(
			'type'    => 'nonprofit',
			'variant' => '',
		),
	),
	'setup'    => 'ARNSMESU_Donations_Demo::setup',
	'parts'    => array(
		'new:don-form' => 'ARNSMESU_Donations_Demo::part',
	),
);
