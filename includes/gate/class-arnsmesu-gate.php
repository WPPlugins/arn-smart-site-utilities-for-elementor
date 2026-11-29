<?php
/**
 * Gate (4.0.0-e wave e2, bilet-e/ONERI.md K7–K10, K44): the door of the events module.
 *
 * The gate folder has no settings key or boot of its own (ARNSMESU_Admin::CLASS_FOLDERS); the
 * events module starts it from its boot() (ARNSMESU_Events::boot()) with boot() below. Once the
 * ticket tables exist the door works whether ticket sales are on or off: the scanner page
 * /ticket-gate/ (ARNSMESU_Gate_Scanner), the routes arnsmesu/v1/gate/* (ARNSMESU_Gate_Rest), the
 * staff rules (ARNSMESU_Gate_Roles) and the daily cleanup of the scan log. While the events module
 * is on, the door tables are made on the admin path; the role "Gate staff" is only written while
 * it is on (ARNSMESU_Gate_Admin).
 *
 * One device scans at a time and only online (ARNSMESU_Gate_Sessions). The tables, the ticket key,
 * the QR texts and the role are the same as ARN Smart Vendix's, so tickets, check-ins and staff
 * stay when a site moves between the two.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate {

	/** The daily cleanup of the scan log (set when a session starts, stops itself when the log is empty). */
	const CLEANUP_HOOK = 'arnsmesu_gate_cleanup';

	/** Days after the end of a date when its scans are erased (bilet-e/ONERI.md K42). */
	const RETENTION_DAYS = 90;

	/**
	 * Starts the door (ARNSMESU_Events::boot()).
	 *
	 * @param bool $enabled Whether the events module is on.
	 * @return void
	 */
	public static function boot( $enabled ) {
		add_action( self::CLEANUP_HOOK, array( 'ARNSMESU_Gate_Sessions', 'cleanup' ) );
		if ( ! $enabled && ! ARNSMESU_Events_Schema::ready() ) {
			return;
		}
		ARNSMESU_Gate_Roles::init();
		ARNSMESU_Gate_Scanner::init();
		add_action( 'rest_api_init', array( 'ARNSMESU_Gate_Rest', 'register_routes' ) );
		if ( $enabled && is_admin() ) {
			add_action( 'admin_init', array( 'ARNSMESU_Gate_Schema', 'admin_upgrade' ) );
		}
	}
}
