<?php
/**
 * Memberships (4.0.0-e): the classes of the module, class => file under includes/, read by the
 * site-type module loader (ARNSMESU_Admin::autoload_site_module()) once the module has its row
 * in ARNSMESU_Admin::SITE_MODULES. The Elementor widget (widgets/) stays out of the map:
 * ARNSMESU_Memberships::register_widgets() loads it once the widget base is loaded.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// e6: one plan, members, sign-up, members-only content, payments, data tools.
	'ARNSMESU_Memberships'           => 'memberships/class-arnsmesu-memberships.php',
	'ARNSMESU_Memberships_Admin'     => 'memberships/class-arnsmesu-memberships-admin.php',
	'ARNSMESU_Memberships_Schema'    => 'memberships/class-arnsmesu-memberships-schema.php',
	'ARNSMESU_Memberships_Plans'     => 'memberships/class-arnsmesu-memberships-plans.php',
	'ARNSMESU_Memberships_Members'   => 'memberships/class-arnsmesu-memberships-members.php',
	'ARNSMESU_Memberships_Payments'  => 'memberships/class-arnsmesu-memberships-payments.php',
	'ARNSMESU_Memberships_Access'    => 'memberships/class-arnsmesu-memberships-access.php',
	'ARNSMESU_Memberships_Signup'    => 'memberships/class-arnsmesu-memberships-signup.php',
	'ARNSMESU_Memberships_Privacy'   => 'memberships/class-arnsmesu-memberships-privacy.php',
	'ARNSMESU_Memberships_Retention' => 'memberships/class-arnsmesu-memberships-retention.php',
);
