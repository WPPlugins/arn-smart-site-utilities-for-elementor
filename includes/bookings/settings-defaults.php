<?php
/**
 * Bookings: defaults of arnsmesu_settings[bookings] (read by ARNSMESU_Bookings::settings()
 * and by the plugin's settings schema through ARNSMESU_Bookings::default_settings()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// The module is off until the site switches it on (an update changes nothing).
	'enabled'            => false,
	// Days after an appointment ends before its personal data is erased; 0 keeps it (no country's rule is assumed).
	'retention_days'     => 0,
	// Messages and the visitor's appointment page leave out the service (health and legal services).
	'private_messages'   => false,
	// Stays (4.0.0-d): check-in and check-out times of units that set none (H:i); check-out not later than check-in.
	'stay_checkin'       => '15:00',
	'stay_checkout'      => '11:00',
	// How visitors book stays, one mode for the whole site (konaklama-d/PLAN.md 9.10): "book" (confirmed,
	// or paid in full first when the payment service is active and there is a price) or "request" (staff
	// accept or decline each one; never paid online).
	'stay_mode'          => 'book',
	// Hours a stay request holds its unit for the staff's answer (1–168).
	'request_hold_hours' => 24,
);
