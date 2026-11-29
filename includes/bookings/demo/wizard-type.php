<?php
/**
 * Bookings (VDX-F-072 c, VDX-F-077 d): what the bookings site types of the setup wizard share
 * (includes/setup-types/healthcare.php, law.php, fitness-beauty.php, portfolio-creative.php and
 * travel.php take these keys; ARNSMESU_Setup_Wizard_Types describes them):
 *
 *   module        the settings of the type's feature "bookings" (its 'modules', scope
 *                 smart_features, key bookings): the module on, as its panel saves it;
 *   step          the type's step "bookings_setup" without its label: the services, opening
 *                 hours and a sample closing day on the one Calendar
 *                 (ARNSMESU_Setup_Wizard_Bookings), tied to the feature "bookings";
 *   steps         the demo installer's image and page steps (includes/setup-demo/wizard-steps.php)
 *                 that every bookings demo runs, whether or not online booking is on (a page
 *                 then shows no booking form, with a note);
 *   record_steps  its content model and records steps, before those, for a type whose demos
 *                 hold records (the law demos' Insights posts, the travel demos' unit and tour
 *                 pages);
 *   backup_kinds  the installer's: sample records (deleted for good by Undo setup, only those
 *                 carrying the setup marker), demo pages (to the Trash).
 *
 * Plain data with WordPress functions only; a step callback is a "Class::method" string of a
 * setup wizard class that only Apply resolves.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_demo_steps = require dirname( __DIR__, 2 ) . '/setup-demo/wizard-steps.php';

return array(
	'module'       => array(
		'fields_present' => 1,
		'enabled'        => 1,
	),
	'step'         => array(
		'callback' => 'ARNSMESU_Setup_Wizard_Bookings::apply',
		'feature'  => 'bookings',
	),
	'steps'        => array_intersect_key( $arnsmesu_demo_steps['steps'], array_flip( array( 'demo_media', 'demo_pages' ) ) ),
	'record_steps' => array_intersect_key( $arnsmesu_demo_steps['steps'], array_flip( array( 'demo_setup', 'demo_records' ) ) ),
	'backup_kinds' => $arnsmesu_demo_steps['backup_kinds'],
);
