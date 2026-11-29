<?php
/**
 * Setup wizard demos (VDX-F-072 b): the classes of the demo installer, class => file under
 * includes/ (only setup-demo/…).
 *
 * The installer is shared by the site-type modules (their writers, ARNSMESU_Setup_Demo), so it
 * is not a module of ARNSMESU_Admin::SITE_MODULES: the plugin's class loader reads this list
 * as one of ARNSMESU_Admin::CLASS_FOLDERS.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'ARNSMESU_Setup_Demo'         => 'setup-demo/class-arnsmesu-setup-demo.php',
	'ARNSMESU_Setup_Demo_Company' => 'setup-demo/class-arnsmesu-setup-demo-company.php',
	'ARNSMESU_Setup_Demo_Content' => 'setup-demo/class-arnsmesu-setup-demo-content.php',
	'ARNSMESU_Setup_Demo_Data'    => 'setup-demo/class-arnsmesu-setup-demo-data.php',
	'ARNSMESU_Setup_Demo_Forms'   => 'setup-demo/class-arnsmesu-setup-demo-forms.php',
	'ARNSMESU_Setup_Demo_Media'   => 'setup-demo/class-arnsmesu-setup-demo-media.php',
	'ARNSMESU_Setup_Demo_Menus'   => 'setup-demo/class-arnsmesu-setup-demo-menus.php',
	'ARNSMESU_Setup_Demo_Pages'   => 'setup-demo/class-arnsmesu-setup-demo-pages.php',
	'ARNSMESU_Setup_Wizard_Demo'  => 'setup-demo/class-arnsmesu-setup-wizard-demo.php',
);
