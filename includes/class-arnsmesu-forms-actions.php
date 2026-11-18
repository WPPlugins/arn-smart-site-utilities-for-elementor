<?php
/**
 * Forms (VDX-F-050): the admin request of the entries (admin-post.php).
 *
 *   action=arnsmesu_forms_entries  GET or POST  do = read | new | spam | delete, ids[] = entry IDs
 *
 * It needs the forms capability (ARNSMESU_Forms::CAP) and a nonce of NONCE
 * (_wpnonce); deleting an entry needs the nonce of its own delete link
 * (delete_nonce()). It goes back to the page it came from with
 * ?arnsmesu_forms_done=<count>. entry_url() is the address of one entry's change.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Actions {

	/** Nonce action of the request. */
	const NONCE = 'arnsmesu_forms_action';

	/** Query parameter of the page the request goes back to: entries changed. */
	const DONE_ARG = 'arnsmesu_forms_done';

	/**
	 * admin_post_arnsmesu_forms_entries.
	 *
	 * @return void
	 */
	public static function entries() {
		// The row links of the list and the links of an entry are GET links with the nonce (entry_url(), as WordPress's trash links).
		$result = self::run_entries( wp_unslash( $_REQUEST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- run_entries() checks the nonce.
		if ( '' !== $result['error'] ) {
			wp_die( esc_html( $result['error'] ), '', array( 'response' => 403, 'back_link' => true ) );
		}
		$back = wp_get_referer();
		wp_safe_redirect( add_query_arg( self::DONE_ARG, $result['done'], $back ? $back : admin_url() ) );
		exit;
	}

	/**
	 * Changes the status of entries or deletes them.
	 *
	 * @param array $request Unslashed request fields: _wpnonce, do, ids.
	 * @return array{done:int,error:string}
	 */
	public static function run_entries( array $request ) {
		// Compared as sent: "DELETE" is no action (sanitize_key() would make it "delete").
		$do  = isset( $request['do'] ) && is_string( $request['do'] ) ? $request['do'] : '';
		$ids = isset( $request['ids'] ) ? array_map( 'absint', (array) $request['ids'] ) : array();
		// A deletion needs the nonce of that one entry's delete link; the nonce of a status link does not delete.
		$refused = self::refused( $request, 'delete' === $do ? self::delete_nonce( 1 === count( $ids ) ? $ids[0] : 0 ) : self::NONCE );
		if ( '' !== $refused ) {
			return array(
				'done'  => 0,
				'error' => $refused,
			);
		}
		if ( 'delete' === $do ) {
			$done = ARNSMESU_Forms_Entries::delete( $ids );
		} elseif ( in_array( $do, ARNSMESU_Forms_Entries::STATUSES, true ) ) {
			$done = ARNSMESU_Forms_Entries::set_status( $ids, $do );
		} else {
			return array(
				'done'  => 0,
				'error' => __( 'Choose what to do with the entries.', 'arn-smart-site-utilities-for-elementor' ),
			);
		}
		return array(
			'done'  => $done,
			'error' => '',
		);
	}

	/**
	 * The address of a status change or deletion of one entry (row links, entry screen).
	 *
	 * @param string $do read | new | spam | delete.
	 * @param int    $id Entry ID.
	 * @return string
	 */
	public static function entry_url( $do, $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => ARNSMESU_Forms::ACTION_ENTRIES,
					'do'     => $do,
					'ids[]'  => (int) $id,
				),
				admin_url( 'admin-post.php' )
			),
			'delete' === $do ? self::delete_nonce( $id ) : self::NONCE
		);
	}

	/**
	 * Nonce action of deleting one entry (its delete link).
	 *
	 * @param int $id Entry ID; 0 matches no link.
	 * @return string
	 */
	public static function delete_nonce( $id ) {
		return self::NONCE . '_delete_' . (int) $id;
	}

	/**
	 * Why a request is refused: no capability or no valid nonce; '' when it may run.
	 *
	 * @param array  $request Request fields.
	 * @param string $action  Nonce action the request must carry.
	 * @return string
	 */
	private static function refused( array $request, $action = self::NONCE ) {
		if ( ! current_user_can( ARNSMESU_Forms::CAP ) ) {
			return __( 'You are not allowed to manage form entries.', 'arn-smart-site-utilities-for-elementor' );
		}
		$nonce = isset( $request['_wpnonce'] ) && is_string( $request['_wpnonce'] ) ? $request['_wpnonce'] : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return __( 'This page has expired. Reload it and try again.', 'arn-smart-site-utilities-for-elementor' );
		}
		return '';
	}
}
