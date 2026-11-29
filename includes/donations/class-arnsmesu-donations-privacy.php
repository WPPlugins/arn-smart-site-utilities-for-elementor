<?php
/**
 * Donations: the personal data exporter and eraser ("arnsmesu-donations"; bilet-e/ONERI.md K41),
 * registered whether the module is on or off.
 *
 * A person is found as a donor by the e-mail address, and by the account a donor is tied to.
 * - Export: the donor (name, e-mail) and every donation (receipt number, date, campaign, amounts,
 *   status, method, the anonymous choice; a message or tribute written with ARN Smart Vendix
 *   when the row has one). A postal address kept encrypted by ARN Smart Vendix cannot be opened
 *   here and is not exported.
 * - Erase (anonymize()): the donor loses the name, e-mail address, postal address and account
 *   link; the donations lose the names, the message, the tribute's names and texts, the internal
 *   note and the address hash. Amount, date, campaign and receipt number stay as an anonymous
 *   financial record (items_retained, with a message). The donor's WooCommerce orders are
 *   WooCommerce's eraser's.
 * Messages never name the person.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Privacy {

	/** Id of the exporter and the eraser. */
	const ID = 'arnsmesu-donations';

	/** Donations per page of the exporter, and per round of an erasure. */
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
			'exporter_friendly_name' => __( 'ARN Smart Site Utilities donations', 'arn-smart-site-utilities-for-elementor' ),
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
			'eraser_friendly_name' => __( 'ARN Smart Site Utilities donations', 'arn-smart-site-utilities-for-elementor' ),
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
				__( 'ARN Smart Site Utilities donations', 'arn-smart-site-utilities-for-elementor' ),
				wp_kses_post( wpautop( __( 'When you donate, we keep your name and your e-mail address to send your receipt. We keep each donation with its amount, date, campaign and receipt number. You can give anonymously: your name then appears nowhere in public, but your receipt still names you. When you ask us to erase your data, your name and e-mail are removed and your donations stay as anonymous financial records.', 'arn-smart-site-utilities-for-elementor' ) ) )
			);
		}
	}

	/**
	 * The donors of a person: the donor of the e-mail address and the donor tied to the account
	 * that has it.
	 *
	 * @param string $email E-mail address.
	 * @return array[] Donors by ID.
	 */
	public static function donors_of( $email ) {
		$donors = array();
		$found  = ARNSMESU_Donations_Donors::by_email( $email );
		if ( $found ) {
			$donors[ (int) $found['id'] ] = $found;
		}
		$user = get_user_by( 'email', (string) $email );
		if ( $user ) {
			$linked = ARNSMESU_Donations_Donors::by_user( (int) $user->ID );
			if ( $linked ) {
				$donors[ (int) $linked['id'] ] = $linked;
			}
		}
		return $donors;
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
		$items = array();
		if ( ! ARNSMESU_Donations_Schema::ready() ) {
			return array(
				'data' => $items,
				'done' => true,
			);
		}
		$donors = self::donors_of( $email );
		if ( 1 === (int) $page ) {
			foreach ( $donors as $donor ) {
				$items[] = array(
					'group_id'    => 'arnsmesu-donors',
					'group_label' => __( 'Donor', 'arn-smart-site-utilities-for-elementor' ),
					'item_id'     => 'arnsmesu-donor-' . (int) $donor['id'],
					'data'        => array(
						array(
							'name'  => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
							'value' => ARNSMESU_Donations_Donors::full_name( $donor ),
						),
						array(
							'name'  => __( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ),
							'value' => (string) $donor['email'],
						),
					),
				);
			}
		}
		$rows = array();
		if ( $donors ) {
			$ids  = array_keys( $donors );
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE donor_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY id ASC LIMIT %d OFFSET %d', array_merge( array( ARNSMESU_Donations_Schema::table( 'donations' ) ), $ids, array( self::PER_PAGE, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per donor.
		}
		foreach ( (array) $rows as $row ) {
			$data    = array(
				self::pair( __( 'Receipt number', 'arn-smart-site-utilities-for-elementor' ), (string) $row['receipt_no'] ),
				self::pair( __( 'Date', 'arn-smart-site-utilities-for-elementor' ), (string) ( '' !== (string) $row['paid_utc'] ? $row['paid_utc'] : $row['created_gmt'] ) ),
				self::pair( __( 'Campaign', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations_Post_Types::title( (int) $row['campaign_id'] ) ),
				self::pair( __( 'Name given', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations_Donors::full_name( $row ) ),
				self::pair( __( 'Donation', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations::money( (float) $row['amount'], (string) $row['currency'] ) ),
				self::pair( __( 'Status', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations_Ledger::status_label( (string) $row['status'] ) ),
				self::pair( __( 'Payment method', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations_Ledger::method_label( (string) $row['method'] ) ),
				self::pair( __( 'Anonymous in public', 'arn-smart-site-utilities-for-elementor' ), (int) $row['anonymous'] ? __( 'Yes', 'arn-smart-site-utilities-for-elementor' ) : __( 'No', 'arn-smart-site-utilities-for-elementor' ) ),
				self::pair( __( 'Message', 'arn-smart-site-utilities-for-elementor' ), (string) $row['message'] ),
				self::pair( __( 'Dedicated to', 'arn-smart-site-utilities-for-elementor' ), (string) $row['tribute_name'] ),
				self::pair( __( 'Person told of the dedication', 'arn-smart-site-utilities-for-elementor' ), (string) $row['tribute_notify_name'] ),
			);
			$items[] = array(
				'group_id'    => 'arnsmesu-donations',
				'group_label' => __( 'Donations', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-donation-' . (int) $row['id'],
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
		$result = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		if ( ! ARNSMESU_Donations_Schema::upgrade() ) {
			return $result;
		}
		foreach ( self::donors_of( $email ) as $donor ) {
			$done = self::anonymize( (int) $donor['id'] );
			if ( $done['removed'] ) {
				$result['items_removed']  = true;
				$result['items_retained'] = true;
			}
			if ( ! $done['finished'] ) {
				$result['done'] = false;
			}
		}
		if ( $result['items_retained'] ) {
			$result['messages'][] = __( 'Donations were kept as anonymous financial records (amount, date, campaign and receipt number).', 'arn-smart-site-utilities-for-elementor' );
		}
		return $result;
	}

	/**
	 * Erases the personal data of a donor and of a round of its donations (PER_PAGE); the donor
	 * row is erased once every donation is.
	 *
	 * @param int $donor_id Donor.
	 * @return array removed, finished.
	 */
	public static function anonymize( $donor_id ) {
		global $wpdb;
		$table = ARNSMESU_Donations_Schema::table( 'donations' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE donor_id = %d AND erased_gmt IS NULL ORDER BY id ASC LIMIT %d', $table, (int) $donor_id, self::PER_PAGE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			$wpdb->query( $wpdb->prepare( "UPDATE %i SET first_name = '', last_name = '', message = NULL, message_status = 'none', wall = 0, tribute_name = '', tribute_notify_name = '', tribute_notify_email = NULL, tribute_notify_text = NULL, note = NULL, ip_hash = '', token_hash = '', erased_gmt = %s, updated_gmt = %s WHERE id = %d", $table, $now, $now, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Donations_Ledger::forget( $id );
		}
		$finished = count( (array) $ids ) < self::PER_PAGE;
		$removed  = (bool) $ids;
		if ( $finished ) {
			$donor = ARNSMESU_Donations_Donors::get( $donor_id );
			if ( $donor && null === $donor['erased_gmt'] ) {
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET email = NULL, first_name = '', last_name = '', address = NULL, user_id = 0, erased_gmt = %s, updated_gmt = %s WHERE id = %d", ARNSMESU_Donations_Schema::table( 'donors' ), $now, $now, (int) $donor_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$removed = true;
			}
		}
		return array(
			'removed'  => $removed,
			'finished' => $finished,
		);
	}
}
