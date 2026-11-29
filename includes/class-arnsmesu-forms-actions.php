<?php
/**
 * Forms (VDX-F-050): the admin requests of the entries (admin-post.php).
 *
 *   action=arnsmesu_forms_entries   GET or POST  do = read | new | spam | delete, ids[] = entry IDs
 *   action=arnsmesu_forms_resend    GET  id = entry ID: its notification is written and sent again (01-22)
 *   action=arnsmesu_forms_test_mail GET  a test e-mail to the default recipient (01-22)
 *
 * All need the forms capability (ARNSMESU_Forms::CAP) and a nonce of NONCE
 * (_wpnonce); deleting an entry needs the nonce of its own delete link
 * (delete_nonce()), sending its notification again that of its own resend link
 * (resend_nonce()). The status change goes back to the page it came from with
 * ?arnsmesu_forms_done=<count>. entry_url() is the address of one entry's change.
 * The two e-mails go back to the entry or to the settings with
 * ?arnsmesu_forms_mail=<MAIL_* result>. Neither keeps more than the entries
 * already do: a resend only updates the entry's notification status and
 * recipients, the test e-mail is not stored.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Actions {

	/** Nonce action of the requests. */
	const NONCE = 'arnsmesu_forms_action';

	/** Query parameter of the page the request goes back to: entries changed. */
	const DONE_ARG = 'arnsmesu_forms_done';

	/** Query parameter of the page a resend or a test e-mail goes back to: one of the results below. */
	const MAIL_ARG = 'arnsmesu_forms_mail';

	/** Results of a resend (the notification's own status: sent, failed, off) and of the test e-mail. */
	const MAIL_RESULTS = array( 'sent', 'failed', 'off', 'test-sent', 'test-failed' );

	/**
	 * admin_post_arnsmesu_forms_resend: sends the notification of an entry again and goes back to the entry.
	 *
	 * @return void
	 */
	public static function resend() {
		$result = self::run_resend( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- run_resend() checks the nonce.
		if ( '' !== $result['error'] ) {
			wp_die( esc_html( $result['error'] ), '', array( 'response' => 403, 'back_link' => true ) );
		}
		wp_safe_redirect( ARNSMESU_Forms_Admin::url( 'entries', array( 'entry' => $result['id'], self::MAIL_ARG => $result['status'] ) ) );
		exit;
	}

	/**
	 * Writes and sends the notification of a stored entry again, as the form sends it now (its recipients,
	 * subject and body), and keeps the result on the entry. Spam is never e-mailed.
	 *
	 * @param array $request Unslashed request fields: _wpnonce, id.
	 * @return array{id:int,status:string,error:string} status: sent | failed | off.
	 */
	public static function run_resend( array $request ) {
		$id      = isset( $request['id'] ) ? absint( $request['id'] ) : 0;
		$refused = self::refused( $request, self::resend_nonce( $id ) );
		$entry   = '' === $refused && $id ? ARNSMESU_Forms_Entries::get( $id ) : null;
		$form    = $entry && 'spam' !== $entry['status'] ? ARNSMESU_Forms_Definition::find( $entry['form_key'] ) : null;
		if ( '' === $refused && ! $entry ) {
			$refused = __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' );
		} elseif ( '' === $refused && 'spam' === $entry['status'] ) {
			$refused = __( 'Spam is never e-mailed. Mark the entry as not spam first.', 'arn-smart-site-utilities-for-elementor' );
		} elseif ( '' === $refused && ! $form ) {
			$refused = __( 'The form of this entry is no longer on its page, so its notification cannot be written again.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( '' !== $refused ) {
			return array(
				'id'     => $id,
				'status' => '',
				'error'  => $refused,
			);
		}
		$notification = ARNSMESU_Forms_Notify::notify( $entry, $form );
		ARNSMESU_Forms_Entries::set_notification( $id, $notification['status'], $notification['to'] );
		return array(
			'id'     => $id,
			'status' => $notification['status'],
			'error'  => '',
		);
	}

	/**
	 * admin_post_arnsmesu_forms_test_mail: sends the test e-mail and goes back to the settings.
	 *
	 * @return void
	 */
	public static function test_mail() {
		$result = self::run_test_mail( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- run_test_mail() checks the nonce.
		if ( '' !== $result['error'] ) {
			wp_die( esc_html( $result['error'] ), '', array( 'response' => 403, 'back_link' => true ) );
		}
		wp_safe_redirect( ARNSMESU_Forms_Admin::url( 'settings', array( self::MAIL_ARG => $result['status'] ) ) );
		exit;
	}

	/**
	 * Sends a short test e-mail to the default recipient (ARNSMESU_Forms_Notify::site_email()), through
	 * wp_mail() as the notifications go, so that an administrator sees whether the site can send them.
	 *
	 * @param array $request Unslashed request fields: _wpnonce.
	 * @return array{status:string,to:string,error:string} status: test-sent | test-failed.
	 */
	public static function run_test_mail( array $request ) {
		$refused = self::refused( $request );
		if ( '' !== $refused ) {
			return array(
				'status' => '',
				'to'     => '',
				'error'  => $refused,
			);
		}
		$to   = ARNSMESU_Forms_Notify::site_email();
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$sent = wp_mail(
			$to,
			ARNSMESU_Forms_Notify::header_text(
				/* translators: %s: Site name. */
				sprintf( __( 'Test e-mail from the forms of %s', 'arn-smart-site-utilities-for-elementor' ), $site )
			),
			__( 'This is a test of the notification e-mails of ARN Forms. If you can read it, this site can send them.', 'arn-smart-site-utilities-for-elementor' )
		);
		return array(
			'status' => $sent ? 'test-sent' : 'test-failed',
			'to'     => $to,
			'error'  => '',
		);
	}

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
	 * The address that sends the notification of one entry again (entry screen).
	 *
	 * @param int $id Entry ID.
	 * @return string
	 */
	public static function resend_url( $id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => ARNSMESU_Forms::ACTION_RESEND,
					'id'     => (int) $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::resend_nonce( $id )
		);
	}

	/**
	 * Nonce action of sending the notification of one entry again (its resend link).
	 *
	 * @param int $id Entry ID; 0 matches no link.
	 * @return string
	 */
	public static function resend_nonce( $id ) {
		return self::NONCE . '_resend_' . (int) $id;
	}

	/**
	 * The address of the test e-mail (settings tab).
	 *
	 * @return string
	 */
	public static function test_mail_url() {
		return wp_nonce_url( add_query_arg( 'action', ARNSMESU_Forms::ACTION_TEST_MAIL, admin_url( 'admin-post.php' ) ), self::NONCE );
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
