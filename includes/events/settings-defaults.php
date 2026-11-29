<?php
/**
 * Events: defaults of arnsmesu_settings[events] (read by ARNSMESU_Events::settings()
 * and by the shared settings schema through ARNSMESU_Events::default_settings()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// The module is off until the site switches it on (an update changes nothing).
	'enabled'        => false,
	// Minutes a paid order holds its places while the buyer pays (bilet-e/ONERI.md K5).
	'hold_minutes'   => 15,
	// Days after an event ends before the names and e-mail addresses of its tickets are erased; 0 keeps them.
	'retention_days' => 0,
	// Minutes before the start of a date when the gate lets ticket holders in (wave e2 reads it).
	'early_minutes'  => 120,
	// The ticket e-mail; an empty subject or text uses the default (ARNSMESU_Events_Emails).
	'email_subject'  => '',
	'email_body'     => '',
	// Attach a calendar file (.ics) to the ticket e-mail.
	'attach_ics'     => true,
);
