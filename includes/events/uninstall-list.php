<?php
/**
 * Events: what uninstalling this plugin removes (read by uninstall.php for every site-type
 * module). The scheduled jobs (this plugin's own; ARN Smart Vendix plans its own jobs) go on
 * every uninstall, the lock too; the rest only when the site chose to delete its data. The
 * ticket tables and their schema version are the same as ARN Smart Vendix's, and that plugin
 * takes the two taxonomies over, so they go only while it is not installed ("shared"). The events themselves (posts of arnsmesu_event) are content and stay,
 * with their fields.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'cron'         => array(
		'arnsmesu_tk_holds',
		'arnsmesu_tk_retention',
		'arnsmesu_tk_notices',
		'arnsmesu_tk_erase',
	),
	'temp_options' => array(
		'arnvx_tk_schema_lock',
		'arnvx_tk_erase_check',
	),
	// Import files (CSV) wait in uploads/arnsmesu-private/import between their check and their import.
	'folders'      => array(
		'arnsmesu-private',
	),
	'shared'       => array(
		'options'    => array(
			'arnvx_tk_schema',
		),
		'tables'     => array(
			'arnvx_tk_occurrences',
			'arnvx_tk_stock',
			'arnvx_tk_orders',
			'arnvx_tk_tickets',
		),
		'taxonomies' => array(
			'arnsmesu_event_cat',
			'arnsmesu_event_venue',
		),
	),
);
