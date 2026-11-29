<?php
/**
 * Forms (VDX-F-050): personal data of the form entries.
 *
 * - Tools → Export Personal Data: the entries sent with the address (the
 *   entry's e-mail column: the sender's e-mail field);
 * - Tools → Erase Personal Data: those entries are deleted (a message is not a
 *   sales record that must be kept);
 * - Settings → Privacy → Policy Guide: a suggested text.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Privacy {

	/** Key of the exporter and of the eraser. */
	const KEY = 'arnsmesu-forms';

	/** Entries per page of the exporter and the eraser. */
	const PAGE = 50;

	/**
	 * wp_privacy_personal_data_exporters.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters              = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::KEY ] = array(
			'exporter_friendly_name' => __( 'ARN Smart Site Utilities form entries', 'arn-smart-site-utilities-for-elementor' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * wp_privacy_personal_data_erasers.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers              = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::KEY ] = array(
			'eraser_friendly_name' => __( 'ARN Smart Site Utilities form entries', 'arn-smart-site-utilities-for-elementor' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * The exporter: a page of the address's entries.
	 *
	 * @param string $email_address E-mail address of the request.
	 * @param int    $page          Page, from 1.
	 * @return array{data:array,done:bool}
	 */
	public static function export( $email_address, $page = 1 ) {
		$page = max( 1, (int) $page );
		$data = array();
		if ( ! ARNSMESU_Forms_Schema::ready() ) {
			return array(
				'data' => $data,
				'done' => true,
			);
		}

		$entries = ARNSMESU_Forms_Entries::by_email( $email_address, self::PAGE, ( $page - 1 ) * self::PAGE );
		foreach ( $entries as $entry ) {
			$items = array(
				array(
					'name'  => __( 'Form', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $entry['form_name'],
				),
				array(
					'name'  => __( 'Sent', 'arn-smart-site-utilities-for-elementor' ),
					'value' => get_date_from_gmt( $entry['created_gmt'] ),
				),
				array(
					'name'  => __( 'Page', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $entry['page_url'],
				),
			);
			foreach ( $entry['fields'] as $field ) {
				// A check box label's inline links as their text with the address in brackets (research item 01-30).
				$label   = '' !== $field['label'] ? $field['label'] : $field['name'];
				$items[] = array(
					'name'  => ARNSMESU_Forms_Definition::is_single_check( $field ) ? ARNSMESU_Forms_Definition::check_label_text( $label ) : $label,
					'value' => is_array( $field['value'] ) ? implode( ', ', $field['value'] ) : (string) $field['value'],
				);
			}
			$data[] = array(
				'group_id'    => 'arnsmesu-form-entries',
				'group_label' => __( 'Form entries', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-form-entry-' . $entry['id'],
				'data'        => $items,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $entries ) < self::PAGE,
		);
	}

	/**
	 * The eraser: deletes a page of the address's entries (the next call finds the next ones).
	 *
	 * @param string $email_address E-mail address of the request.
	 * @param int    $page          Page, from 1.
	 * @return array{items_removed:bool,items_retained:bool,messages:array,done:bool}
	 */
	public static function erase( $email_address, $page = 1 ) {
		$removed = ARNSMESU_Forms_Schema::ready() ? ARNSMESU_Forms_Entries::delete_by_email( $email_address, self::PAGE ) : 0;
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $removed < self::PAGE,
		);
	}

	/**
	 * Suggested text for the privacy policy (admin_init).
	 *
	 * @return void
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( __( 'ARN Smart Site Utilities Forms', 'arn-smart-site-utilities-for-elementor' ), wp_kses_post( self::policy_content() ) );
	}

	/**
	 * The suggested policy text.
	 *
	 * @return string HTML.
	 */
	public static function policy_content() {
		return '<p>'
			. esc_html__( 'When you send a form on this site, we keep what you entered, the page you sent it from and the time, so that we can answer you. We do not keep your network address itself; we may keep a coded form of it with the message, used only to stop floods of messages. Messages are deleted after the keeping time we set. You can ask us for a copy of this data or ask us to erase it.', 'arn-smart-site-utilities-for-elementor' )
			. '</p>';
	}
}
