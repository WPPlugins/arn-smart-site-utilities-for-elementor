<?php
/**
 * Memberships: the personal data exporter and eraser ("arnsmesu-memberships"; bilet-e/ONERI.md
 * K41), registered whether the module is on or off.
 *
 * A person is found by the WordPress account of the e-mail address (members are accounts).
 * - Export: every membership row of the account (member number, plan, status, where it came from,
 *   start and end). An internal note kept encrypted by ARN Smart Vendix cannot be opened here and
 *   is not exported.
 * - Erase (anonymize()): the row loses its account (user_id 0), its unique account-and-plan key,
 *   the member directory choice, the internal note and its order, line and agreement links; a row
 *   that still runs is cancelled. The
 *   row stays as an anonymous count of a plan. The account itself, its profile and its WooCommerce
 *   orders are WordPress's and WooCommerce's.
 * Messages never name the person.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships_Privacy {

	/** Id of the exporter and the eraser. */
	const ID = 'arnsmesu-memberships';

	/** Rows per page of the exporter, and per round of an erasure. */
	const PER_PAGE = 100;

	/**
	 * Registers the exporter, the eraser and the privacy policy text.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * wp_privacy_personal_data_exporters.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'ARN Smart Site Utilities memberships', 'arn-smart-site-utilities-for-elementor' ),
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
	public static function erasers( $erasers ) {
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'ARN Smart Site Utilities memberships', 'arn-smart-site-utilities-for-elementor' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * The suggested privacy policy text.
	 *
	 * @return void
	 */
	public static function policy_text() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'ARN Smart Site Utilities memberships', 'arn-smart-site-utilities-for-elementor' ),
				wp_kses_post( wpautop( __( 'When you become a member, we keep your membership with your account: the plan, its status, when it started and when it ends, and your member number. Paid memberships are paid through our store, which keeps the order. When you ask us to erase your data, your membership is ended and kept only as an anonymous count.', 'arn-smart-site-utilities-for-elementor' ) ) )
			);
		}
	}

	/**
	 * The account of an e-mail address (0 for none).
	 *
	 * @param string $email E-mail address.
	 * @return int
	 */
	private static function user_of( $email ) {
		$user = get_user_by( 'email', (string) $email );
		return $user ? (int) $user->ID : 0;
	}

	/**
	 * The exporter.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (1-based).
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$items   = array();
		$user_id = self::user_of( $email );
		if ( ! $user_id || ! ARNSMESU_Memberships_Schema::ready() ) {
			return array(
				'data' => $items,
				'done' => true,
			);
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d', ARNSMESU_Memberships_Schema::table( 'members' ), $user_id, self::PER_PAGE, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		foreach ( (array) $rows as $row ) {
			$plan    = ARNSMESU_Memberships_Plans::read( (int) $row['plan_id'] );
			$data    = array(
				self::pair( __( 'Member number', 'arn-smart-site-utilities-for-elementor' ), (string) $row['member_no'] ),
				self::pair( __( 'Plan', 'arn-smart-site-utilities-for-elementor' ), $plan['title'] ),
				self::pair( __( 'Status', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Memberships_Members::status_label( (string) $row['status'] ) ),
				self::pair( __( 'Joined through', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Memberships_Members::source_label( (string) $row['source'] ) ),
				self::pair( __( 'Started', 'arn-smart-site-utilities-for-elementor' ), (string) $row['started_utc'] ),
				self::pair( __( 'Ends', 'arn-smart-site-utilities-for-elementor' ), (string) $row['expires_utc'] ),
				self::pair( __( 'Ended', 'arn-smart-site-utilities-for-elementor' ), (string) $row['ended_utc'] ),
			);
			$items[] = array(
				'group_id'    => 'arnsmesu-memberships',
				'group_label' => __( 'Memberships', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-membership-' . (int) $row['id'],
				'data'        => array_values(
					array_filter(
						$data,
						static function ( $field ) {
							return '' !== (string) $field['value'];
						}
					)
				),
			);
		}
		return array(
			'data' => $items,
			'done' => count( (array) $rows ) < self::PER_PAGE,
		);
	}

	/**
	 * One name and value of an exported item.
	 *
	 * @param string $name  Name.
	 * @param string $value Value.
	 * @return array
	 */
	private static function pair( $name, $value ) {
		return array(
			'name'  => $name,
			'value' => $value,
		);
	}

	/**
	 * The eraser.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (1-based).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$result  = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		$user_id = self::user_of( $email );
		if ( ! $user_id || ! ARNSMESU_Memberships_Schema::upgrade() ) {
			return $result;
		}
		$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT %d', ARNSMESU_Memberships_Schema::table( 'members' ), $user_id, self::PER_PAGE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$ended = false;
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			$done = self::anonymize( $id );
			if ( $done['removed'] ) {
				$result['items_removed'] = true;
			}
			if ( $done['ended'] ) {
				$ended = true;
			}
		}
		// Erased rows have no account any more: the next page starts with the rows that are left
		// (a round that erased nothing ends, so a failing statement never repeats for ever).
		$result['done'] = count( (array) $ids ) < self::PER_PAGE || ! $result['items_removed'];
		if ( $ended ) {
			$result['messages'][] = __( 'Memberships that were still running were ended.', 'arn-smart-site-utilities-for-elementor' );
		}
		return $result;
	}

	/**
	 * Erases the personal data of a member row: a row that still runs is cancelled first, then it
	 * loses its account, its account-and-plan key, the directory choice, the note and its links to
	 * the WooCommerce order and line and to a recurring agreement (which lead back to the person).
	 *
	 * @param int $member_id Member row.
	 * @return array removed (the row was erased now), ended (it was still running).
	 */
	public static function anonymize( $member_id ) {
		global $wpdb;
		$row = ARNSMESU_Memberships_Members::get( $member_id, true );
		if ( ! $row || null !== $row['erased_gmt'] ) {
			return array(
				'removed' => false,
				'ended'   => false,
			);
		}
		$ended = in_array( $row['status'], ARNSMESU_Memberships_Members::LIVE, true ) && ARNSMESU_Memberships_Members::end( (int) $row['id'], 'cancelled' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$done  = (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET user_id = 0, user_plan = NULL, directory = 0, note = NULL, wc_order_id = 0, wc_item_id = 0, agreement_id = 0, erased_gmt = %s, updated_gmt = %s WHERE id = %d AND erased_gmt IS NULL', ARNSMESU_Memberships_Schema::table( 'members' ), $now, $now, (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; once.
		ARNSMESU_Memberships_Members::forget( (int) $row['id'], (int) $row['user_id'] );
		return array(
			'removed' => 1 === $done,
			'ended'   => $ended,
		);
	}
}
