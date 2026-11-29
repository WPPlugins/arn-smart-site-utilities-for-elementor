<?php
/**
 * Listings (VDX-F-072 b): the parts ARNSMESU_Listings::boot() starts, class name =>
 * when. A part is a class of class-files.php with a public static boot() that adds
 * its hooks. When:
 *   'always' on every request, also while the module is off (data that must stay
 *            reachable, such as the personal data tools);
 *   'active' while the module is on and ARN Smart Vendix does not run the listings;
 *   'admin'  like 'active', on wp-admin requests only.
 * Parts boot in this order. A package adds one line per booting class in its own block.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// L1 core.
	'ARNSMESU_Listings_Privacy'   => 'always',
	'ARNSMESU_Listings_Types'     => 'active',
	'ARNSMESU_Listings_Expiry'    => 'active',
	'ARNSMESU_Listings_Status'    => 'admin',
	'ARNSMESU_Listings_Meta_Box'  => 'admin',
	// LF2 front: favorites (personal data tools) and shortcodes on every request, their
	// routes, assets and theme parts from arnsmesu/listings/boot.
	'ARNSMESU_Listings_Favorites' => 'always',
	'ARNSMESU_Listings_Frontend'  => 'always',
	'ARNSMESU_Listings_Query'     => 'active',
	// LF4: reports and applications (personal data tools, is_suspended(), the apply
	// shortcode) on every request, their forms, routes and screens from
	// arnsmesu/listings/boot; jobs (JobPosting, feed) while the module runs.
	'ARNSMESU_Listings_Reports'      => 'always',
	'ARNSMESU_Listings_Applications' => 'always',
	'ARNSMESU_Listings_Jobs'         => 'active',
	// LF3: the submission, listings page and contact shortcodes on every request, their
	// handlers, routes and assets from arnsmesu/listings/boot; moderation while the module runs.
	'ARNSMESU_Listings_Submit'     => 'always',
	'ARNSMESU_Listings_Dashboard'  => 'always',
	'ARNSMESU_Listings_Contact'    => 'always',
	'ARNSMESU_Listings_Moderation' => 'active',
	// LF5: the CSV import's cron event on every request (an import left behind removes its
	// file also while the module is off); its screens and the 301 redirects of old addresses
	// from arnsmesu/listings/boot.
	'ARNSMESU_Listings_Import' => 'always',
	// Paid listing: the order events on every request (a payment that arrives while the
	// module is off still marks its listing paid); the kind is registered and the fee held
	// while a type of the running module has one.
	'ARNSMESU_Listings_Payments' => 'always',
	// The demo installer's wp-admin hooks (Undo setup of a demo, the "Demo images" screen), on
	// every wp-admin request: Undo setup may run while the module is off.
	'ARNSMESU_Listings_Demo' => 'always',
);
