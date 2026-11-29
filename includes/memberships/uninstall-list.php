<?php
/**
 * Memberships: what uninstalling this plugin removes (read by uninstall.php for every site-type
 * module). The scheduled job (this plugin's own; ARN Smart Vendix plans its own job) goes on
 * every uninstall, the lock too; the rest only when the site chose to delete its data. The membership tables, their schema version and the list of
 * members-only posts are the same as ARN Smart Vendix's, so they go only while that plugin is not
 * installed ("shared"). The plans themselves (posts of arnsmesu_plan) are content and stay, with
 * their fields.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'cron'         => array(
		'arnsmesu_ms_retention',
	),
	'temp_options' => array(
		'arnvx_ms_schema_lock',
	),
	'shared'       => array(
		'options' => array(
			'arnvx_ms_schema',
			'arnvx_ms_restricted',
		),
		'tables'  => array(
			'arnvx_ms_members',
			'arnvx_ms_visits',
			'arnvx_ms_volunteers',
			'arnvx_ms_shifts',
			'arnvx_ms_shift_signups',
		),
	),
);
