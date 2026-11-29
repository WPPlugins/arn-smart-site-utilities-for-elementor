<?php
/**
 * Bookings: class => file map of the module, read by the site-type module loader
 * (ARNSMESU_Admin::autoload_site_module()). Paths are relative to includes/.
 * The Elementor widget stays out of the map: ARNSMESU_Bookings::register_widgets()
 * loads it once Elementor's widget base is loaded.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'ARNSMESU_Bookings'              => 'bookings/class-arnsmesu-bookings.php',
	'ARNSMESU_Bookings_Time'         => 'bookings/class-arnsmesu-bookings-time.php',
	'ARNSMESU_Bookings_Schema'       => 'bookings/class-arnsmesu-bookings-schema.php',
	'ARNSMESU_Bookings_Calendar'     => 'bookings/class-arnsmesu-bookings-calendar.php',
	'ARNSMESU_Bookings_Hours'        => 'bookings/class-arnsmesu-bookings-hours.php',
	'ARNSMESU_Bookings_Engine'       => 'bookings/class-arnsmesu-bookings-engine.php',
	'ARNSMESU_Bookings_Availability' => 'bookings/class-arnsmesu-bookings-availability.php',
	'ARNSMESU_Bookings_Stay'         => 'bookings/class-arnsmesu-bookings-stay.php',
	'ARNSMESU_Bookings_Stay_Availability' => 'bookings/class-arnsmesu-bookings-stay-availability.php',
	'ARNSMESU_Bookings_Rates'        => 'bookings/class-arnsmesu-bookings-rates.php',
	'ARNSMESU_Bookings_Routes'       => 'bookings/class-arnsmesu-bookings-routes.php',
	'ARNSMESU_Bookings_Transfer'     => 'bookings/class-arnsmesu-bookings-transfer.php',
	'ARNSMESU_Bookings_Catalog'      => 'bookings/class-arnsmesu-bookings-catalog.php',
	'ARNSMESU_Bookings_Classes'      => 'bookings/class-arnsmesu-bookings-classes.php',
	'ARNSMESU_Bookings_Clients'      => 'bookings/class-arnsmesu-bookings-clients.php',
	'ARNSMESU_Bookings_Privacy'      => 'bookings/class-arnsmesu-bookings-privacy.php',
	'ARNSMESU_Bookings_Retention'    => 'bookings/class-arnsmesu-bookings-retention.php',
	'ARNSMESU_Bookings_Manage'       => 'bookings/class-arnsmesu-bookings-manage.php',
	'ARNSMESU_Bookings_Emails'       => 'bookings/class-arnsmesu-bookings-emails.php',
	'ARNSMESU_Bookings_Rest'         => 'bookings/class-arnsmesu-bookings-rest.php',
	'ARNSMESU_Bookings_Stay_Rest'    => 'bookings/class-arnsmesu-bookings-stay-rest.php',
	'ARNSMESU_Bookings_Front'        => 'bookings/class-arnsmesu-bookings-front.php',
	'ARNSMESU_Bookings_Stay_Front'   => 'bookings/class-arnsmesu-bookings-stay-front.php',
	'ARNSMESU_Bookings_Transfer_Rest' => 'bookings/class-arnsmesu-bookings-transfer-rest.php',
	'ARNSMESU_Bookings_Transfer_Front' => 'bookings/class-arnsmesu-bookings-transfer-front.php',
	'ARNSMESU_Bookings_Timetable'    => 'bookings/class-arnsmesu-bookings-timetable.php',
	'ARNSMESU_Bookings_Payments'     => 'bookings/class-arnsmesu-bookings-payments.php',
	'ARNSMESU_Bookings_Import'       => 'bookings/class-arnsmesu-bookings-import.php',
	'ARNSMESU_Bookings_Admin'        => 'bookings/class-arnsmesu-bookings-admin.php',
	'ARNSMESU_Bookings_Stay_Admin'   => 'bookings/class-arnsmesu-bookings-stay-admin.php',
	'ARNSMESU_Bookings_Routes_Admin' => 'bookings/class-arnsmesu-bookings-routes-admin.php',
	'ARNSMESU_Setup_Wizard_Bookings' => 'bookings/class-arnsmesu-setup-wizard-bookings.php',
	// The bookings writer of the setup wizard's demo installer (includes/setup-demo/, demo/writer.php).
	'ARNSMESU_Bookings_Demo'         => 'bookings/demo/class-arnsmesu-bookings-demo.php',
	'ARNSMESU_Bookings_Demo_Pages'   => 'bookings/demo/class-arnsmesu-bookings-demo-pages.php',
	'ARNSMESU_Bookings_Demo_Travel'  => 'bookings/demo/class-arnsmesu-bookings-demo-travel.php',
	'ARNSMESU_Bookings_Unit_Posts'   => 'bookings/class-arnsmesu-bookings-unit-posts.php',
);
