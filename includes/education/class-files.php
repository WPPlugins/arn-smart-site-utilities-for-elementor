<?php
/**
 * Education (4.0.0-e): the classes of the module, class => file under includes/, read by the
 * site-type module loader (ARNSMESU_Admin::autoload_site_module()) once the module has its row
 * in ARNSMESU_Admin::SITE_MODULES. The Elementor widgets (widgets/) stay out of the map:
 * ARNSMESU_Education::register_widgets() loads them once the widget base is loaded.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// e8: courses, intakes and instructors, the filtered catalogue, the course page, single-price
	// enrolment through the sale service, the Education screen, the data tools and retention.
	'ARNSMESU_Education'             => 'education/class-arnsmesu-education.php',
	'ARNSMESU_Education_Admin'       => 'education/class-arnsmesu-education-admin.php',
	'ARNSMESU_Education_Schema'      => 'education/class-arnsmesu-education-schema.php',
	'ARNSMESU_Education_Post_Types'  => 'education/class-arnsmesu-education-post-types.php',
	'ARNSMESU_Education_Editor'      => 'education/class-arnsmesu-education-editor.php',
	'ARNSMESU_Education_Intakes'     => 'education/class-arnsmesu-education-intakes.php',
	'ARNSMESU_Education_Enrollments' => 'education/class-arnsmesu-education-enrollments.php',
	'ARNSMESU_Education_Payments'    => 'education/class-arnsmesu-education-payments.php',
	'ARNSMESU_Education_Front'       => 'education/class-arnsmesu-education-front.php',
	'ARNSMESU_Education_Catalog'     => 'education/class-arnsmesu-education-catalog.php',
	'ARNSMESU_Education_Instructors' => 'education/class-arnsmesu-education-instructors.php',
	'ARNSMESU_Education_Privacy'     => 'education/class-arnsmesu-education-privacy.php',
	'ARNSMESU_Education_Legacy_Privacy' => 'education/class-arnsmesu-education-legacy-privacy.php',
	'ARNSMESU_Education_Retention'   => 'education/class-arnsmesu-education-retention.php',
	// e9 (C1): the trial lesson on the bookings module's Calendar and the setup wizard's step.
	'ARNSMESU_Education_Trial'       => 'education/class-arnsmesu-education-trial.php',
	// e11 (VDX-F-072 e): the writer of the education demos.
	'ARNSMESU_Education_Demo' => 'education/demo/class-arnsmesu-education-demo.php',
);
