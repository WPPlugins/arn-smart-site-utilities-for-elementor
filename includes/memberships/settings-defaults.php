<?php
/**
 * Memberships: defaults of arnsmesu_settings[memberships] (read by ARNSMESU_Memberships::settings()
 * and by the settings schema through ARNSMESU_Memberships::default_settings()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// The module is off until the site switches it on (an update changes nothing).
	'enabled'        => false,
	// The page with the sign-up (the box of members-only content links to it); 0: none.
	'join_page'      => 0,
	// Days after a membership ended before its personal data is erased; 0 keeps it.
	'retention_days' => 0,
);
