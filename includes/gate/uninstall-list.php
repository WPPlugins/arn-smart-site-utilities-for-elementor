<?php
/**
 * Gate (4.0.0-e): what uninstalling this plugin removes of the shared gate folder (read by
 * uninstall.php for every shared class folder). The cleanup job and the schema lock go on every
 * uninstall. The ticket key, the door tables, their schema version and the role "Gate staff" have
 * the same names in ARN Smart Vendix, so they go only on the full cleanup and while that plugin
 * is not installed ("shared"), together with the ticket tables of the events module. The role is
 * taken from every user first (group "roles", EF-06).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'cron'         => array(
		'arnsmesu_gate_cleanup',
	),
	'temp_options' => array(
		'arnvx_gate_schema_lock',
	),
	'shared'       => array(
		'options' => array(
			'arnvx_gate_key',
			'arnvx_gate_schema',
		),
		'tables'  => array(
			'arnvx_gate_sessions',
			'arnvx_gate_scans',
		),
		'roles'   => array(
			'arnvx_gate_staff',
		),
	),
);
