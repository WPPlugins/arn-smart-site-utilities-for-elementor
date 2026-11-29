<?php
/**
 * Listings (VDX-F-072 b): the default of arnsmesu_settings['listings'].
 * ARNSMESU_Listings::settings() merges the saved values over it; ARNSMESU_Listings_Admin::sanitize()
 * cleans every key. "types" holds the saved part of each type's profile (post type => profile
 * values); the rest of a profile comes from the type's definition (types/<family>.php).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'enabled'       => 0,
	'types'         => array(),
	// User who owns the listings of visitors without an account; 0: the first administrator when it is needed.
	'guest_owner'   => 0,
	// ISO code; '': the WooCommerce currency while WooCommerce is active, else USD.
	'currency'      => '',
	// sqft | sqm.
	'area_unit'     => 'sqft',
	// mi | km.
	'distance_unit' => 'mi',
	'map'           => array(
		'tiles'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
		'attribution'   => '© OpenStreetMap contributors',
		// Privacy and speed: the map images load after the visitor clicks "Show map".
		'click_to_load' => 1,
		'zoom'          => 12,
	),
	'favorites'     => array(
		'guests' => 1,
	),
	'compare_max'   => 4,
	'reports'       => array(
		'enabled'      => 1,
		// Extra address for new reports; '': the site's admin e-mail.
		'notify'       => '',
		// Upheld removals within strike_days that suspend posting for suspend_days.
		'strikes'      => 3,
		'strike_days'  => 365,
		'suspend_days' => 90,
		'appeal_days'  => 180,
		// Reports dismissed as manifestly unfounded (within strike_days) after which a reporter's reports are refused; 0: never.
		'abuse_limit'  => 0,
		// Report reasons, one text each; empty: the built-in list.
		'reasons'      => array(),
	),
	'jobs'          => array(
		// admin | employer: who may open the résumés of a job besides administrators.
		'resume_access'    => 'admin',
		'file_mb'          => 5,
		// E-mail the candidate when the status of an application changes.
		'notify_candidate' => 1,
	),
);
