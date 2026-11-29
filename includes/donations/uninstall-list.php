<?php
/**
 * Donations: what uninstalling this plugin removes (read by uninstall.php for every site-type
 * module). The scheduled job (this plugin's own; ARN Smart Vendix plans its own job) goes on
 * every uninstall, the lock too; the rest only when the site chose to delete its data. The donation tables and their schema version are the same
 * as ARN Smart Vendix's, so they go only while that plugin is not installed ("shared"). The
 * campaigns themselves (posts of arnsmesu_campaign) are content and stay, with their fields.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'cron'         => array(
		'arnsmesu_don_retention',
	),
	'temp_options' => array(
		'arnvx_don_schema_lock',
	),
	'shared'       => array(
		'options' => array(
			'arnvx_don_schema',
		),
		'tables'  => array(
			'arnvx_don_donations',
			'arnvx_don_donors',
			'arnvx_don_totals',
			'arnvx_don_sequences',
		),
	),
);
