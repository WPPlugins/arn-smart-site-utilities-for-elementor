<?php
/**
 * Listings (VDX-F-072 b): every class of the module and its file, relative to
 * includes/ and inside includes/listings/. The plugin's site-module loader
 * (ARNSMESU_Admin::autoload_site_module()) loads a class from this list when it is
 * first used. A package adds one line per class in its own block.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// L1 core.
	'ARNSMESU_Listings'           => 'listings/class-arnsmesu-listings.php',
	'ARNSMESU_Listings_Admin'     => 'listings/class-arnsmesu-listings-admin.php',
	'ARNSMESU_Listings_Expiry'    => 'listings/class-arnsmesu-listings-expiry.php',
	'ARNSMESU_Listings_Fields'    => 'listings/class-arnsmesu-listings-fields.php',
	'ARNSMESU_Listings_Geo'       => 'listings/class-arnsmesu-listings-geo.php',
	'ARNSMESU_Listings_Mail'      => 'listings/class-arnsmesu-listings-mail.php',
	'ARNSMESU_Listings_Meta_Box'  => 'listings/class-arnsmesu-listings-meta-box.php',
	'ARNSMESU_Listings_Privacy'   => 'listings/class-arnsmesu-listings-privacy.php',
	'ARNSMESU_Listings_Status'    => 'listings/class-arnsmesu-listings-status.php',
	'ARNSMESU_Listings_Types'     => 'listings/class-arnsmesu-listings-types.php',
	// LF2 front (the Elementor widget classes load in ARNSMESU_Listings_Widgets::register()).
	'ARNSMESU_Listings_Favorites' => 'listings/class-arnsmesu-listings-favorites.php',
	'ARNSMESU_Listings_Frontend'  => 'listings/class-arnsmesu-listings-frontend.php',
	'ARNSMESU_Listings_Map'       => 'listings/class-arnsmesu-listings-map.php',
	'ARNSMESU_Listings_Query'     => 'listings/class-arnsmesu-listings-query.php',
	'ARNSMESU_Listings_Render'    => 'listings/class-arnsmesu-listings-render.php',
	'ARNSMESU_Listings_Widgets'   => 'listings/class-arnsmesu-listings-widgets.php',
	// LF4 report and takedown, careers mode.
	'ARNSMESU_Listings_Applications'       => 'listings/class-arnsmesu-listings-applications.php',
	'ARNSMESU_Listings_Applications_Admin' => 'listings/class-arnsmesu-listings-applications-admin.php',
	'ARNSMESU_Listings_Applications_Table' => 'listings/class-arnsmesu-listings-applications-table.php',
	'ARNSMESU_Listings_Jobs'               => 'listings/class-arnsmesu-listings-jobs.php',
	'ARNSMESU_Listings_Reports'            => 'listings/class-arnsmesu-listings-reports.php',
	'ARNSMESU_Listings_Reports_Admin'      => 'listings/class-arnsmesu-listings-reports-admin.php',
	'ARNSMESU_Listings_Reports_Table'      => 'listings/class-arnsmesu-listings-reports-table.php',
	// LF3 owner side: submission, photos, listings page, moderation, contact.
	'ARNSMESU_Listings_Contact'    => 'listings/class-arnsmesu-listings-contact.php',
	'ARNSMESU_Listings_Dashboard'  => 'listings/class-arnsmesu-listings-dashboard.php',
	'ARNSMESU_Listings_Moderation' => 'listings/class-arnsmesu-listings-moderation.php',
	'ARNSMESU_Listings_Submit'     => 'listings/class-arnsmesu-listings-submit.php',
	'ARNSMESU_Listings_Uploads'    => 'listings/class-arnsmesu-listings-uploads.php',
	// The Imagick editor that strips the location and camera data of uploaded photos.
	'ARNSMESU_Listings_Image_Editor' => 'listings/class-arnsmesu-listings-image-editor.php',
	// LF5 listing CSV import (VDX-F-074).
	'ARNSMESU_Listings_Import'         => 'listings/importers/class-arnsmesu-listings-import.php',
	'ARNSMESU_Listings_Import_Admin'   => 'listings/importers/class-arnsmesu-listings-import-admin.php',
	'ARNSMESU_Listings_Import_Csv'     => 'listings/importers/class-arnsmesu-listings-import-csv.php',
	'ARNSMESU_Listings_Import_Media'   => 'listings/importers/class-arnsmesu-listings-import-media.php',
	'ARNSMESU_Listings_Import_Records' => 'listings/importers/class-arnsmesu-listings-import-records.php',
	// Paid listing: the listing fee through the plugin's single-price sale (ARNSMESU_Payments).
	'ARNSMESU_Listings_Payments' => 'listings/class-arnsmesu-listings-payments.php',
	// The listings writer of the setup wizard's demo installer (includes/setup-demo/, demo/writer.php).
	'ARNSMESU_Listings_Demo'       => 'listings/demo/class-arnsmesu-listings-demo.php',
	'ARNSMESU_Listings_Demo_Pages' => 'listings/demo/class-arnsmesu-listings-demo-pages.php',
);
