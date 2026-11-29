<?php
/**
 * Gate (4.0.0-e, shared class folder of ARNSMESU_Admin::CLASS_FOLDERS): the classes of
 * the QR tickets (token, key, QR image), the web scanner and the entry log, used by the events
 * module; class => file under includes/, read by
 * ARNSMESU_Admin::autoload_site_module(). The folder has no settings key, tab or boot() of its
 * own; the events module starts the door with ARNSMESU_Gate::boot().
 * Wave e1 adds the token, key and QR image classes, wave e2 the scanner.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	// e1: the signed QR text and typed code, their key, the QR image.
	'ARNSMESU_Gate_Key'      => 'gate/class-arnsmesu-gate-key.php',
	'ARNSMESU_Gate_Token'    => 'gate/class-arnsmesu-gate-token.php',
	'ARNSMESU_Gate_Qr'       => 'gate/class-arnsmesu-gate-qr.php',
	// e2: the door (scanner page, the one session, check-in, staff, log).
	'ARNSMESU_Gate'          => 'gate/class-arnsmesu-gate.php',
	'ARNSMESU_Gate_Schema'   => 'gate/class-arnsmesu-gate-schema.php',
	'ARNSMESU_Gate_Roles'    => 'gate/class-arnsmesu-gate-roles.php',
	'ARNSMESU_Gate_Sessions' => 'gate/class-arnsmesu-gate-sessions.php',
	'ARNSMESU_Gate_Checkin'  => 'gate/class-arnsmesu-gate-checkin.php',
	'ARNSMESU_Gate_Rest'     => 'gate/class-arnsmesu-gate-rest.php',
	'ARNSMESU_Gate_Scanner'  => 'gate/class-arnsmesu-gate-scanner.php',
	'ARNSMESU_Gate_Admin'    => 'gate/class-arnsmesu-gate-admin.php',
);
