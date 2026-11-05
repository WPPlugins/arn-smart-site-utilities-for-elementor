<?php
/**
 * Push Notifications (VDX-F-056): personal data of the subscriptions.
 *
 * A subscription is a pseudonymous identifier of a browser. One is tied to a
 * person only when a signed-in user subscribed (user_id):
 *
 * - Tools → Export Personal Data: the subscriptions of the address's user:
 *   date, browser class, device, language and the push service's host (never
 *   the endpoint or the keys);
 * - Tools → Erase Personal Data: those subscriptions;
 * - Settings → Privacy → Policy Guide: a suggested text.
 *
 * Other subscriptions cannot be found by e-mail address; the reader removes
 * them in the browser, the push service then answers 410 and the row goes,
 * and rows not seen for the keeping time go too.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Privacy {

	/** Key of the exporter and of the eraser. */
	const KEY = 'arnsmesu-push';

	/**
	 * wp_privacy_personal_data_exporters.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters              = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::KEY ] = array(
			'exporter_friendly_name' => __( 'Push notification subscriptions', 'arn-smart-site-utilities-for-elementor' ),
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
			'eraser_friendly_name' => __( 'Push notification subscriptions', 'arn-smart-site-utilities-for-elementor' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * The exporter (one page: a person has few subscriptions).
	 *
	 * @param string $email_address E-mail address of the request.
	 * @param int    $page          Page, from 1.
	 * @return array{data:array,done:bool}
	 */
	public static function export( $email_address, $page = 1 ) {
		$data = array();
		foreach ( self::subscriptions( $email_address ) as $row ) {
			$data[] = array(
				'group_id'    => 'arnsmesu-push-subscriptions',
				'group_label' => __( 'Push notification subscriptions', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-push-subscription-' . $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Subscribed', 'arn-smart-site-utilities-for-elementor' ),
						'value' => get_date_from_gmt( $row['created_gmt'] ),
					),
					array(
						'name'  => __( 'Browser', 'arn-smart-site-utilities-for-elementor' ),
						'value' => $row['browser'],
					),
					array(
						'name'  => __( 'Device', 'arn-smart-site-utilities-for-elementor' ),
						'value' => $row['device'],
					),
					array(
						'name'  => __( 'Language', 'arn-smart-site-utilities-for-elementor' ),
						'value' => $row['lang'],
					),
					array(
						'name'  => __( 'Push service', 'arn-smart-site-utilities-for-elementor' ),
						'value' => (string) wp_parse_url( $row['endpoint'], PHP_URL_HOST ),
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * The eraser.
	 *
	 * @param string $email_address E-mail address of the request.
	 * @param int    $page          Page, from 1.
	 * @return array{items_removed:bool,items_retained:bool,messages:array,done:bool}
	 */
	public static function erase( $email_address, $page = 1 ) {
		$ids     = wp_list_pluck( self::subscriptions( $email_address ), 'id' );
		$removed = ARNSMESU_Push_Schema::delete_subscriptions( $ids );
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * The subscriptions of an address's user.
	 *
	 * @param string $email_address E-mail address.
	 * @return array[]
	 */
	private static function subscriptions( $email_address ) {
		global $wpdb;
		$user = is_email( $email_address ) ? get_user_by( 'email', $email_address ) : false;
		if ( ! $user || ! ARNSMESU_Push_Schema::ready() ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id', ARNSMESU_Push_Schema::subscriptions_table(), (int) $user->ID ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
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
		wp_add_privacy_policy_content( __( 'Push notifications', 'arn-smart-site-utilities-for-elementor' ), wp_kses_post( self::policy_content() ) );
	}

	/**
	 * The suggested policy text.
	 *
	 * @return string HTML.
	 */
	public static function policy_content() {
		return '<p>'
			. esc_html__( 'If you allow notifications from this site in your browser, we keep the subscription your browser gives us: the address of your browser\'s push service, two keys that encrypt the notifications for your browser, the language you subscribed in, a rough class of browser and device, and the dates you subscribed and were last seen. We do not keep your network address or your browser\'s full description. If you were signed in, the subscription is tied to your account.', 'arn-smart-site-utilities-for-elementor' )
			. '</p><p>'
			. esc_html__( 'To deliver a notification, we send it encrypted to the push service your browser uses (Google, Mozilla, Apple or Microsoft); only your browser can read it. We count how many notifications were delivered and clicked, without knowing who clicked. You can turn notifications off at any time in your browser; subscriptions not seen for the keeping time we set are deleted. You can ask us for a copy of this data or ask us to erase it.', 'arn-smart-site-utilities-for-elementor' )
			. '</p>';
	}
}
