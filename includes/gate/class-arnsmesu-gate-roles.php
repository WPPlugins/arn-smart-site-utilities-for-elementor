<?php
/**
 * Gate: who scans tickets (bilet-e/ONERI.md K8).
 *
 * - The capability arnvx_scan_tickets opens the scanner page and the gate routes.
 *   Administrators and the managers of events have it through user_has_cap (nothing is
 *   written to their role).
 * - The role "Gate staff" (arnvx_gate_staff: read + arnvx_scan_tickets) is written to the
 *   database when the first staff member is added on the Door tab of the Events screen (ARNSMESU_Gate_Admin),
 *   only while the events module is on. A member of staff who has nothing else to do in the
 *   dashboard lands on the scanner after logging in, sees no toolbar and is sent back to the
 *   scanner from the dashboard. Uninstalling with "delete data" removes the role from every
 *   user and then the role (uninstall-list.php, group "roles").
 * - A deleted user's sessions and scans keep their numbers without the user.
 *
 * No account-less "scan link": a link leaks through screenshots and chats, belongs to no
 * person and makes the log meaningless.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Roles {

	/** The role of door staff. */
	const ROLE = 'arnvx_gate_staff';

	/** Who scans tickets. */
	const CAP = 'arnvx_scan_tickets';


	/**
	 * Hooks of the roles (ARNSMESU_Gate::boot()).
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_cap' ), 11, 1 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'keep_out_of_admin' ), 1 );
		add_action( 'deleted_user', array( __CLASS__, 'forget_user' ) );
	}

	/**
	 * user_has_cap: administrators and the managers of events scan tickets without a role change.
	 *
	 * @param array $allcaps Capabilities of the user.
	 * @return array
	 */
	public static function grant_cap( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) || ! empty( $allcaps[ ARNSMESU_Events::CAP ] ) ) {
			$allcaps[ self::CAP ] = true;
		}
		return $allcaps;
	}

	/**
	 * Whether a user scans tickets.
	 *
	 * @param int $user_id User (0: the current user).
	 * @return bool
	 */
	public static function can_scan( $user_id = 0 ) {
		return $user_id ? user_can( (int) $user_id, self::CAP ) : current_user_can( self::CAP );
	}

	/**
	 * Writes the role when it is not there yet.
	 *
	 * @return void
	 */
	public static function ensure_role() {
		if ( get_role( self::ROLE ) ) {
			return;
		}
		add_role(
			self::ROLE,
			'Gate staff',
			array(
				'read'    => true,
				self::CAP => true,
			)
		);
	}

	/**
	 * Gives a user the role (the role is written first when it is the first member of staff).
	 *
	 * @param int $user_id User.
	 * @return true|WP_Error
	 */
	public static function add( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return new WP_Error( 'arnvx_gate_user', __( 'No user has this name or e-mail address.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		self::ensure_role();
		$user->add_role( self::ROLE );
		return true;
	}

	/**
	 * Takes the role from a user and ends their open sessions.
	 *
	 * @param int $user_id User.
	 * @return bool Whether the user had the role.
	 */
	public static function remove( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user || ! in_array( self::ROLE, (array) $user->roles, true ) ) {
			return false;
		}
		$user->remove_role( self::ROLE );
		ARNSMESU_Gate_Sessions::end_all_of( (int) $user_id, 'revoked' );
		return true;
	}

	/**
	 * The members of staff.
	 *
	 * @return WP_User[]
	 */
	public static function staff() {
		if ( ! get_role( self::ROLE ) ) {
			return array();
		}
		return get_users(
			array(
				'role'    => self::ROLE,
				'orderby' => 'display_name',
				'number'  => 500,
			)
		);
	}

	/**
	 * Whether a user is only door staff: the role, and no editing or event management.
	 *
	 * @param WP_User|null $user User.
	 * @return bool
	 */
	public static function gate_only( $user ) {
		if ( ! $user instanceof WP_User || ! $user->exists() || ! in_array( self::ROLE, (array) $user->roles, true ) ) {
			return false;
		}
		return ! $user->has_cap( 'edit_posts' ) && ! $user->has_cap( ARNSMESU_Events::CAP ) && ! $user->has_cap( 'manage_options' );
	}

	/**
	 * login_redirect: door staff go to the scanner.
	 *
	 * @param string           $redirect  Address WordPress chose.
	 * @param string           $requested Address the login form asked for.
	 * @param WP_User|WP_Error $user      The user who logged in.
	 * @return string
	 */
	public static function login_redirect( $redirect, $requested, $user ) {
		return self::gate_only( $user instanceof WP_User ? $user : null ) ? ARNSMESU_Gate_Scanner::url() : $redirect;
	}

	/**
	 * show_admin_bar: no toolbar for door staff.
	 *
	 * @param bool $show Whether WordPress shows it.
	 * @return bool
	 */
	public static function admin_bar( $show ) {
		return is_user_logged_in() && self::gate_only( wp_get_current_user() ) ? false : $show;
	}

	/**
	 * admin_init: door staff who open the dashboard go to the scanner (requests of admin-ajax
	 * and admin-post are left alone).
	 *
	 * @return void
	 */
	public static function keep_out_of_admin() {
		global $pagenow;
		if ( wp_doing_ajax() || in_array( $pagenow, array( 'admin-ajax.php', 'admin-post.php' ), true ) || ! self::gate_only( wp_get_current_user() ) ) {
			return;
		}
		wp_safe_redirect( ARNSMESU_Gate_Scanner::url() );
		exit;
	}

	/**
	 * deleted_user: the user's sessions and scans stay as numbers without the user.
	 *
	 * @param int $user_id Deleted user.
	 * @return void
	 */
	public static function forget_user( $user_id ) {
		global $wpdb;
		if ( ! ARNSMESU_Gate_Schema::ready() ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET staff_id = 0, device = %s, updated_gmt = %s WHERE staff_id = %d', ARNSMESU_Gate_Schema::table( 'sessions' ), '', gmdate( 'Y-m-d H:i:s' ), (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET staff_id = 0 WHERE staff_id = %d', ARNSMESU_Gate_Schema::table( 'scans' ), (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}
}
