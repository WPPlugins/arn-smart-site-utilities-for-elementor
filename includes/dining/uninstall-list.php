<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): what uninstall.php removes for the module
 * (arnsmesu_uninstall_site_module(), the list format of the site-type modules). The module
 * keeps its data under the same names as ARN Smart Vendix, so its data is in "shared":
 * removed with the full cleanup (ARN Utilities → Settings) only while ARN Smart Vendix is not
 * installed. The module has no locks or tables of its own. Its own, on every uninstall:
 *   cron                 the event that removes the files left by checks of the menu import
 *                        (ARNSMESU_Dining_Import::CLEAN);
 *   temp_option_prefixes the waiting check of the menu import of each user (the transients
 *                        arnsmesu_dn_import_<user ID>).
 * With the full cleanup, its folder: arnsmesu-private (the checked menu CSV files,
 * arnsmesu-private/import/; the private folder of the plugin's modules).
 *   options    the version of the default allergens and diets added, and whether ordering
 *              is paused;
 *   post_meta  the option groups and traces of the dishes, and two keys only ARN Smart Vendix
 *              writes (the kitchen station of a dish, the end-of-day sold-out mark), so a site
 *              that went back to this plugin leaves nothing behind;
 *   taxonomies every term of the menus, allergens and diets, with its meta and its links to
 *              the dishes.
 * Its own option arnsmesu_dn_demo ("options": the delivery zones and pickup method the last
 * demo apply added, ARNSMESU_Dining_Demo_Store) goes with the full cleanup too.
 * The dishes (products), their orders, the order line meta (_arnvx_dn_choices,
 * _arnvx_dn_note) and the pickup time of an order (_arnvx_dn_pickup) are the store's content
 * and stay.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'cron'                 => array(
		'arnsmesu_dn_import_clean',
	),
	'temp_options'         => array(),
	'temp_option_prefixes' => array(
		'arnsmesu_dn_import_',
	),
	'options'              => array(
		'arnsmesu_dn_demo',
	),
	'tables'               => array(),
	'user_options'         => array(),
	'user_meta'            => array(),
	'post_meta'            => array(),
	'folders'              => array(
		'arnsmesu-private',
	),
	'shared'               => array(
		'options'    => array(
			'arnvx_dn_seeded',
			'arnvx_dn_paused',
		),
		'post_meta'  => array(
			'_arnvx_dn_options',
			'_arnvx_dn_may_contain',
			'_arnvx_dn_station',
			'_arnvx_dn_soldout_today',
		),
		'taxonomies' => array(
			'arnvx_menu',
			'arnvx_allergen',
			'arnvx_diet',
		),
	),
);
