<?php
/**
 * Events (4.0.0-e): the classes of the module, class => file under includes/, read by the
 * site-type module loader (ARNSMESU_Admin::autoload_site_module()) once the module has its row
 * in ARNSMESU_Admin::SITE_MODULES. The Elementor widgets (widgets/) stay out of the map:
 * ARNSMESU_Events::register_widgets() loads them once the widget base is loaded.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// e1: the ticket core (events, dates, places, holds and orders, tickets, e-mails, pages, data tools).
	'ARNSMESU_Events'             => 'events/class-arnsmesu-events.php',
	'ARNSMESU_Events_Admin'       => 'events/class-arnsmesu-events-admin.php',
	'ARNSMESU_Events_Schema'      => 'events/class-arnsmesu-events-schema.php',
	'ARNSMESU_Events_Post_Types'  => 'events/class-arnsmesu-events-post-types.php',
	'ARNSMESU_Events_Occurrences' => 'events/class-arnsmesu-events-occurrences.php',
	'ARNSMESU_Events_Stock'       => 'events/class-arnsmesu-events-stock.php',
	'ARNSMESU_Events_Orders'      => 'events/class-arnsmesu-events-orders.php',
	'ARNSMESU_Events_Tickets'     => 'events/class-arnsmesu-events-tickets.php',
	'ARNSMESU_Events_Emails'      => 'events/class-arnsmesu-events-emails.php',
	'ARNSMESU_Events_Ics'         => 'events/class-arnsmesu-events-ics.php',
	'ARNSMESU_Events_Page'        => 'events/class-arnsmesu-events-page.php',
	'ARNSMESU_Events_Front'       => 'events/class-arnsmesu-events-front.php',
	'ARNSMESU_Events_Calendar'    => 'events/class-arnsmesu-events-calendar.php',
	'ARNSMESU_Events_Rest'        => 'events/class-arnsmesu-events-rest.php',
	'ARNSMESU_Events_Editor'      => 'events/class-arnsmesu-events-editor.php',
	'ARNSMESU_Events_Attendees'   => 'events/class-arnsmesu-events-attendees.php',
	'ARNSMESU_Events_Status'      => 'events/class-arnsmesu-events-status.php',
	'ARNSMESU_Events_Schema_Org'  => 'events/class-arnsmesu-events-schema-org.php',
	'ARNSMESU_Events_Privacy'     => 'events/class-arnsmesu-events-privacy.php',
	'ARNSMESU_Events_Retention'   => 'events/class-arnsmesu-events-retention.php',
	// e10: the general CSV import (new records only); its file reader serves the donation import too.
	'ARNSMESU_Events_Import_File' => 'events/class-arnsmesu-events-import-file.php',
	'ARNSMESU_Events_Import'      => 'events/class-arnsmesu-events-import.php',
	// e11 (VDX-F-072 e): the writer of the events demo and the helpers the 4.0.0-e demo writers share.
	'ARNSMESU_Events_Demo' => 'events/demo/class-arnsmesu-events-demo.php',
);
