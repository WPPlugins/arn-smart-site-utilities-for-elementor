<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): every class of the module and its file, relative to
 * includes/ and inside includes/dining/. The plugin's site-module loader
 * (ARNSMESU_Admin::autoload_site_module()) loads a class from this list when it is first
 * used. A wave adds one line per class in its own block. The Elementor widget class loads in
 * ARNSMESU_Dining::register_widgets(), after Elementor, and is not in this list.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// f1a menu, options and menu page.
	'ARNSMESU_Dining'            => 'dining/class-arnsmesu-dining.php',
	'ARNSMESU_Dining_Admin'      => 'dining/class-arnsmesu-dining-admin.php',
	'ARNSMESU_Dining_Terms'      => 'dining/class-arnsmesu-dining-terms.php',
	'ARNSMESU_Dining_Options'    => 'dining/class-arnsmesu-dining-options.php',
	'ARNSMESU_Dining_Cart'       => 'dining/class-arnsmesu-dining-cart.php',
	'ARNSMESU_Dining_Rest'       => 'dining/class-arnsmesu-dining-rest.php',
	'ARNSMESU_Dining_Product'    => 'dining/class-arnsmesu-dining-product.php',
	'ARNSMESU_Dining_Menu_Admin' => 'dining/class-arnsmesu-dining-menu-admin.php',
	'ARNSMESU_Dining_Front'      => 'dining/class-arnsmesu-dining-front.php',
	'ARNSMESU_Dining_Schema'     => 'dining/class-arnsmesu-dining-schema.php',
	// f1b ordering hours, pickup and delivery, pausing orders.
	'ARNSMESU_Dining_Hours'      => 'dining/class-arnsmesu-dining-hours.php',
	'ARNSMESU_Dining_Pickup'     => 'dining/class-arnsmesu-dining-pickup.php',
	'ARNSMESU_Dining_Orders'     => 'dining/class-arnsmesu-dining-orders.php',
	'ARNSMESU_Dining_Qr'         => 'dining/class-arnsmesu-dining-qr.php',
	// f2a list of menu orders with sound and receipt.
	'ARNSMESU_Dining_Order_List' => 'dining/class-arnsmesu-dining-order-list.php',
	// f6 the simple menu import: new dishes from the menu CSV, menus from product categories.
	'ARNSMESU_Dining_Import'     => 'dining/class-arnsmesu-dining-import.php',
	// f5 the writer of the Restaurant & Cafe demos and of the hotel's room service menu (includes/dining/demo/writer.php).
	'ARNSMESU_Dining_Demo'       => 'dining/demo/class-arnsmesu-dining-demo.php',
	'ARNSMESU_Dining_Demo_Menu'  => 'dining/demo/class-arnsmesu-dining-demo-menu.php',
	'ARNSMESU_Dining_Demo_Store' => 'dining/demo/class-arnsmesu-dining-demo-store.php',
	'ARNSMESU_Dining_Demo_Parts' => 'dining/demo/class-arnsmesu-dining-demo-parts.php',
);
