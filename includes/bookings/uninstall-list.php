<?php
/**
 * Bookings: what uninstalling the plugin removes (read by uninstall.php for every
 * site-type module; its jobs are stopped on deactivation too). The schema lock and
 * the jobs go on every uninstall. The tables and their schema version are the same
 * as ARN Smart Vendix's, so they go only with the full cleanup and only while Vendix
 * is not installed ("shared"); the plugin's own options of the calendar and of the
 * travel demos' unit and tour post types go with the full cleanup.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'temp_options' => array(
		'arnvx_bk_schema_lock',
	),
	'cron'         => array(
		'arnsmesu_bk_retention',
		'arnsmesu_bk_classes',
	),
	'options'      => array(
		'arnsmesu_bookings_calendar',
		'arnsmesu_bk_unit_types',
	),
	'shared'       => array(
		'options' => array(
			'arnvx_bk_schema',
		),
		'tables'  => array(
			'arnvx_bk_locations',
			'arnvx_bk_resources',
			'arnvx_bk_services',
			'arnvx_bk_resource_services',
			'arnvx_bk_schedules',
			'arnvx_bk_exceptions',
			'arnvx_bk_programs',
			'arnvx_bk_bookings',
			'arnvx_bk_booking_resources',
			'arnvx_bk_attendees',
			'arnvx_bk_clients',
			'arnvx_bk_messages',
			'arnvx_bk_import_runs',
			'arnvx_bk_locks',
			// Schema 6 (stays and rentals, and Vendix's packages and credits the same version makes).
			'arnvx_bk_packs',
			'arnvx_bk_credits',
			'arnvx_bk_rates',
			'arnvx_bk_extras',
			'arnvx_bk_attendee_extras',
			'arnvx_bk_fees',
			'arnvx_bk_ical_feeds',
			'arnvx_bk_routes',
		),
	),
);
