<?php
/**
 * Donations: defaults of arnsmesu_settings[donations] (read by ARNSMESU_Donations::settings()
 * and by the settings schema through ARNSMESU_Donations::default_settings()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// The module is off until the site switches it on (an update changes nothing).
	'enabled'          => false,
	// The least amount of any online donation in the store currency (card testing; bilet-e/ONERI.md K25).
	'min_amount'       => 5,
	// Prefix of the receipt numbers (DR-2026-000123); letters and digits only.
	'receipt_prefix'   => 'DR',
	// The receipt e-mail; an empty subject or text uses the default (ARNSMESU_Donations_Receipts).
	'receipt_subject'  => '',
	'receipt_body'     => '',
	// The issuer on every receipt: an empty name or address uses Company Data (the name else the site name).
	'receipt_org_name' => '',
	'receipt_org_addr' => '',
	// Printed below every receipt: a tax or registration note, and the signer's name and role.
	'receipt_tax_note' => '',
	'receipt_signer'   => '',
	// Days after a donor's last donation before their name and e-mail are erased; 0 keeps them.
	'retention_days'   => 0,
);
