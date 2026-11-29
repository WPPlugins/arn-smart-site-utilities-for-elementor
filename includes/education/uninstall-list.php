<?php
/**
 * Education: what uninstalling this plugin removes (read by uninstall.php for every site-type
 * module). The scheduled job (this plugin's own; ARN Smart Vendix plans its own job) goes on
 * every uninstall, the lock too; the rest only when the site chose to delete its data. The
 * education tables and their schema version are the same as ARN Smart Vendix's, and that plugin
 * takes the course taxonomies over, so they go only while it is not installed ("shared"); the
 * lesson progress table is ARN Smart Vendix's (this plugin never makes
 * it) and goes with them. The courses and instructors themselves (posts of arnsmesu_course and
 * arnsmesu_instructor) are content and stay, with their fields. The trial lesson's service
 * (arnvx_ed_trial_service) is ARN Smart Vendix's option too; the record of the setup wizard's
 * trial lesson step (arnsmesu_ed_trial_setup) is this plugin's own.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'cron'         => array(
		'arnsmesu_ed_retention',
	),
	'temp_options' => array(
		'arnvx_ed_schema_lock',
	),
	'options'      => array(
		'arnsmesu_ed_trial_setup',
	),
	'shared'       => array(
		'options'    => array(
			'arnvx_ed_schema',
			'arnvx_ed_trial_service',
		),
		'tables'     => array(
			'arnvx_ed_intakes',
			'arnvx_ed_applications',
			'arnvx_ed_documents',
			'arnvx_ed_consents',
			'arnvx_ed_waitlist',
			'arnvx_ed_enrollments',
			'arnvx_ed_progress',
		),
		'taxonomies' => array(
			'arnsmesu_course_subject',
			'arnsmesu_course_level',
			'arnsmesu_course_format',
		),
	),
);
