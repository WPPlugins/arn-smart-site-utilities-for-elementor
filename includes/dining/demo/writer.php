<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f5): the writer of the Restaurant & Cafe demos for the demo
 * installer of the setup wizard (ARNSMESU_Setup_Demo, includes/setup-demo/; its class docblock
 * describes the keys). The install data is built from the demo plans by
 * tools/dining-demo-build-free.js.
 *
 * The installer reads this file while the module may still be off, so the callbacks are
 * "Class::method" strings, loaded only when it calls them (ARNSMESU_Dining_Demo):
 *   setup        the module settings of the demo, its menus and sections, its dishes (WooCommerce
 *                products: the data has no content type and no records), its pickup method and
 *                delivery zones; it answers the product type, so the installer's later steps run;
 *   parts        the "new:dn-*" parts: the Menu widget (arnsmesu-dn-menu) for the menu, the
 *                dishes of the home page and the allergen table; the Calendar's booking widget
 *                for the table reservation; text, buttons and links for the rest
 *                (ARNSMESU_Dining_Demo_Parts);
 *   after_pages  the demo's menu page in the module settings (the page of the one QR code);
 *   guest        the room service menu of the hotel demo, whose page uses "new:dn-menu": the
 *                data's "dining" key (its settings, menu and dishes);
 *   undo         the delivery zones and the pickup method the apply added (its dishes and pages
 *                are the installer's records and pages, its terms its marked terms, its settings
 *                the wizard's backup).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'       => __( 'Menu & Orders', 'arn-smart-site-utilities-for-elementor' ),
	'data_dir'    => __DIR__ . '/data',
	'demos'       => array(
		'restaurant-full-service' => array(
			'type'    => 'restaurant',
			'variant' => '',
		),
		'restaurant-cafe-bakery'  => array(
			'type'    => 'restaurant',
			'variant' => 'cafe',
		),
		'restaurant-takeaway'     => array(
			'type'    => 'restaurant',
			'variant' => 'takeaway',
		),
	),
	'setup'       => 'ARNSMESU_Dining_Demo::setup',
	'parts'       => array_fill_keys(
		array(
			'new:dn-menu',
			'new:dn-order-type',
			'new:dn-menu-print',
			'new:dn-reservation',
			'new:dn-reservation-manage',
			'new:dn-order-info',
			'new:dn-allergen-table',
			'new:dn-map',
		),
		'ARNSMESU_Dining_Demo::part'
	),
	'after_pages' => 'ARNSMESU_Dining_Demo::after_pages',
	'guest'       => 'ARNSMESU_Dining_Demo::guest',
	'undo'        => 'ARNSMESU_Dining_Demo::undo',
);
