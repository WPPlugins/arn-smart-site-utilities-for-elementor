<?php
/**
 * Donations (4.0.0-e): the classes of the module, class => file under includes/, read by the
 * site-type module loader (ARNSMESU_Admin::autoload_site_module()) once the module has its row
 * in ARNSMESU_Admin::SITE_MODULES. The Elementor widget (widgets/) stays out of the map:
 * ARNSMESU_Donations::register_widgets() loads it once the widget base is loaded.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// e5: one campaign, one-off donations, donors, totals, receipts, the form, payments, data tools.
	'ARNSMESU_Donations'            => 'donations/class-arnsmesu-donations.php',
	'ARNSMESU_Donations_Admin'      => 'donations/class-arnsmesu-donations-admin.php',
	'ARNSMESU_Donations_Schema'     => 'donations/class-arnsmesu-donations-schema.php',
	'ARNSMESU_Donations_Post_Types' => 'donations/class-arnsmesu-donations-post-types.php',
	'ARNSMESU_Donations_Editor'     => 'donations/class-arnsmesu-donations-editor.php',
	'ARNSMESU_Donations_Donors'     => 'donations/class-arnsmesu-donations-donors.php',
	'ARNSMESU_Donations_Ledger'     => 'donations/class-arnsmesu-donations-ledger.php',
	'ARNSMESU_Donations_Totals'     => 'donations/class-arnsmesu-donations-totals.php',
	'ARNSMESU_Donations_Sequences'  => 'donations/class-arnsmesu-donations-sequences.php',
	'ARNSMESU_Donations_Abuse'      => 'donations/class-arnsmesu-donations-abuse.php',
	'ARNSMESU_Donations_Form'       => 'donations/class-arnsmesu-donations-form.php',
	'ARNSMESU_Donations_Rest'       => 'donations/class-arnsmesu-donations-rest.php',
	'ARNSMESU_Donations_Payments'   => 'donations/class-arnsmesu-donations-payments.php',
	'ARNSMESU_Donations_Receipts'   => 'donations/class-arnsmesu-donations-receipts.php',
	'ARNSMESU_Donations_Manual'     => 'donations/class-arnsmesu-donations-manual.php',
	'ARNSMESU_Donations_Privacy'    => 'donations/class-arnsmesu-donations-privacy.php',
	'ARNSMESU_Donations_Retention'  => 'donations/class-arnsmesu-donations-retention.php',
	// e10: the general CSV import (new records only).
	'ARNSMESU_Donations_Import'     => 'donations/class-arnsmesu-donations-import.php',
	// e11 (VDX-F-072 e): the writer of the nonprofit demo.
	'ARNSMESU_Donations_Demo' => 'donations/demo/class-arnsmesu-donations-demo.php',
);
