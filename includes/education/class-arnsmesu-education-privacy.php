<?php
/**
 * Education: the personal data exporter and eraser ("arnsmesu-education"; bilet-e/ONERI.md K41),
 * registered whether the module is on or off.
 *
 * A person is found by the e-mail address of an enrolment, and by the account that has it (an
 * enrolment made while signed in). An address ARN Smart Vendix kept as a parent's or guardian's
 * is exported with those enrolments and erased from them; the student's data there stays.
 * - Export: every enrolment (course and intake, student's name, e-mail address, date, price,
 *   status, the WooCommerce order number).
 * - Erase: the enrolment loses the student's name, the e-mail addresses and the account link;
 *   course, intake, price, status and order stay as an anonymous record (items_retained, with a
 *   message). The WooCommerce orders are WooCommerce's eraser's.
 * ARN Smart Vendix's lesson progress table (arnvx_ed_progress: one row per account and lesson the
 * account marked) stays when that plugin is removed and this one runs the same tables; this
 * plugin never makes it or writes to it. While the table is there, the export also lists the
 * account's marks, and the eraser deletes them (a mark is one account's and one lesson's, so no
 * anonymous row can stay), as does the deletion of the account (deleted_user). Without the table
 * none of this runs a query on it.
 * Existing applications, consents, waiting list entries and documents are covered by the
 * legacy privacy helper too, without enabling Pro features or loading its encryption keys.
 * Messages never name the person.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Privacy {

	/** Id of the exporter and the eraser. */
	const ID = 'arnsmesu-education';

	/** Enrolments per page of the exporter, and per round of an erasure. */
	const PER_PAGE = 100;

	/** ARN Smart Vendix's lesson progress table, without the site prefix (never made here). */
	const PROGRESS_TABLE = 'arnvx_ed_progress';

	/** ARN Smart Vendix's lesson post type (the posts stay as content when that plugin is removed). */
	const LESSON_POST_TYPE = 'arnvx_lesson';

	/**
	 * Registers the exporter, the eraser, the privacy policy text and the clean-up of a deleted
	 * account's lesson progress.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		add_action( 'deleted_user', array( __CLASS__, 'forget_user' ) );
	}

	/**
	 * wp_privacy_personal_data_exporters.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'ARN Smart Site Utilities enrolments', 'arn-smart-site-utilities-for-elementor' ),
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
			'eraser_friendly_name' => __( 'ARN Smart Site Utilities enrolments', 'arn-smart-site-utilities-for-elementor' ),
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
				__( 'ARN Smart Site Utilities enrolments', 'arn-smart-site-utilities-for-elementor' ),
				wp_kses_post( wpautop( __( 'When you enrol in a course, we keep the student\'s name and the e-mail address you give, with the course, the intake, the price and the payment. An enrolment that is not paid within 30 days is closed and loses the name and e-mail address. When you ask us to erase your data, the name and e-mail address are removed and the enrolment stays as an anonymous record.', 'arn-smart-site-utilities-for-elementor' ) ) )
			);
			wp_add_privacy_policy_content(
				__( 'Stored education data', 'arn-smart-site-utilities-for-elementor' ),
				wp_kses_post( wpautop( __( 'If this site previously used Vendix Pro education, its stored applications, guardian consents, waiting list entries and document metadata are also included in personal data exports. Encrypted values are exported as stored. Erasure removes the personal details and stored documents, while anonymous education and consent records remain. Deleting an account removes its links to these records.', 'arn-smart-site-utilities-for-elementor' ) ) )
			);
		}
	}

	/**
	 * The WHERE part that finds a person's enrolments: the e-mail address, or the account that has
	 * it; with $guardian also the enrolments that name the address as the parent's or guardian's
	 * (written by ARN Smart Vendix).
	 *
	 * @param string $email    E-mail address.
	 * @param bool   $guardian Whether the guardian's address counts too.
	 * @return array sql (with placeholders), values.
	 */
	private static function person( $email, $guardian = false ) {
		$email  = strtolower( trim( (string) $email ) );
		$user   = self::account( $email );
		$sql    = array( 'email = %s' );
		$values = array( $email );
		if ( $user ) {
			$sql[]    = 'user_id = %d';
			$values[] = (int) $user->ID;
		}
		if ( $guardian ) {
			$sql[]    = 'guardian_email = %s';
			$values[] = $email;
		}
		return array(
			'sql'    => '( ' . implode( ' OR ', $sql ) . ' )',
			'values' => $values,
		);
	}

	/**
	 * The account that has an e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @return WP_User|false
	 */
	private static function account( $email ) {
		$email = strtolower( trim( (string) $email ) );
		return '' !== $email ? get_user_by( 'email', $email ) : false;
	}

	/**
	 * The exporter.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (1-based).
	 * @return array|WP_Error
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$items = array();
		if ( '' === trim( (string) $email ) || ! ARNSMESU_Education_Schema::ready() ) {
			return array(
				'data' => $items,
				'done' => true,
			);
		}
		$person = self::person( $email, true );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . $person['sql'] . ' ORDER BY id ASC LIMIT %d OFFSET %d', array_merge( array( ARNSMESU_Education_Schema::table( 'enrollments' ) ), $person['values'], array( self::PER_PAGE, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built in person(); own table.
		foreach ( (array) $rows as $row ) {
			$order   = (int) $row['wc_order_id'] > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( (int) $row['wc_order_id'] ) : null;
			$data    = array(
				self::pair( __( 'Course', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education_Enrollments::subject( array_merge( $row, array( 'course_id' => (int) $row['course_id'], 'intake_id' => (int) $row['intake_id'] ) ) ) ),
				self::pair( __( 'Student\'s name', 'arn-smart-site-utilities-for-elementor' ), (string) $row['student_name'] ),
				self::pair( __( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ), (string) $row['email'] ),
				self::pair( __( 'Parent or guardian e-mail address', 'arn-smart-site-utilities-for-elementor' ), (string) $row['guardian_email'] ),
				self::pair( __( 'Date', 'arn-smart-site-utilities-for-elementor' ), (string) ( '' !== (string) $row['paid_utc'] ? $row['paid_utc'] : $row['created_gmt'] ) ),
				self::pair( __( 'Price', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education::money( (float) $row['price'], (string) $row['currency'] ) ),
				self::pair( __( 'Status', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education_Enrollments::status_label( (string) $row['status'] ) ),
				self::pair( __( 'Order', 'arn-smart-site-utilities-for-elementor' ), $order ? (string) $order->get_order_number() : '' ),
			);
			$items[] = array(
				'group_id'    => 'arnsmesu-enrollments',
				'group_label' => __( 'Enrolments', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-enrollment-' . (int) $row['id'],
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
		// The account's lesson progress, once (on the first page).
		if ( 1 === max( 1, (int) $page ) ) {
			foreach ( self::progress_items( $email ) as $item ) {
				$items[] = $item;
			}
		}
		$legacy = ARNSMESU_Education_Legacy_Privacy::export( $email, $page );
		if ( is_wp_error( $legacy ) ) {
			return $legacy;
		}
		$items  = array_merge( $items, $legacy['data'] );
		return array(
			'data' => $items,
			'done' => count( (array) $rows ) < self::PER_PAGE && $legacy['done'],
		);
	}

	/**
	 * The export items of the lesson progress of the account with an e-mail address: one per
	 * lesson it marked (complete, or marked and taken back).
	 *
	 * @param string $email E-mail address.
	 * @return array[]
	 */
	private static function progress_items( $email ) {
		global $wpdb;
		$user  = self::account( $email );
		$table = $user ? self::progress_table() : '';
		if ( '' === $table ) {
			return array();
		}
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, lesson_id, course_id, completed_gmt, updated_gmt FROM %i WHERE user_id = %d ORDER BY id ASC', $table, (int) $user->ID ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The shared education table.
		$items = array();
		foreach ( (array) $rows as $row ) {
			$lesson  = self::LESSON_POST_TYPE === get_post_type( (int) $row['lesson_id'] ) ? wp_strip_all_tags( get_the_title( (int) $row['lesson_id'] ) ) : '';
			$data    = array(
				self::pair( __( 'Course', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education_Post_Types::title( (int) $row['course_id'] ) ),
				self::pair( __( 'Lesson', 'arn-smart-site-utilities-for-elementor' ), '' !== $lesson ? $lesson : '#' . (int) $row['lesson_id'] ),
				self::pair( __( 'Completed', 'arn-smart-site-utilities-for-elementor' ), null !== $row['completed_gmt'] ? (string) $row['completed_gmt'] : __( 'Not complete', 'arn-smart-site-utilities-for-elementor' ) ),
				self::pair( __( 'Last change', 'arn-smart-site-utilities-for-elementor' ), (string) $row['updated_gmt'] ),
			);
			$items[] = array(
				'group_id'    => 'arnsmesu-lesson-progress',
				'group_label' => __( 'Lesson progress', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-lesson-progress-' . (int) $row['id'],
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
		return $items;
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
	 * The eraser: a round of PER_PAGE enrolments per call (WordPress calls again while not done).
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (1-based; the erased rows leave the set, so each round starts at the first).
	 * @return array|WP_Error
	 */
	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$result = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		if ( '' === trim( (string) $email ) || ! ARNSMESU_Education_Schema::upgrade() ) {
			return $result;
		}
		// The account's lesson progress, while ARN Smart Vendix's table is here: one statement, whatever its size.
		$user = self::account( $email );
		if ( $user && self::delete_progress( (int) $user->ID ) > 0 ) {
			$result['items_removed'] = true;
		}
		$table = ARNSMESU_Education_Schema::table( 'enrollments' );
		// A parent's or guardian's address goes from the student's enrolments; the student's data stays.
		$guardian = $wpdb->query( $wpdb->prepare( "UPDATE %i SET guardian_email = '', updated_gmt = %s WHERE guardian_email = %s", $table, ARNSMESU_Education::now(), strtolower( trim( (string) $email ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $guardian ) {
			$result['items_removed'] = true;
		}
		$person = self::person( $email );
		$ids    = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE ' . $person['sql'] . ' ORDER BY id ASC LIMIT %d', array_merge( array( $table ), $person['values'], array( self::PER_PAGE ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built in person(); own table.
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			self::anonymize( $id );
		}
		if ( $ids ) {
			$result['items_removed']  = true;
			$result['items_retained'] = true;
			$result['messages'][]     = __( 'Enrolments were kept without name and e-mail address (course, intake, price, status and order).', 'arn-smart-site-utilities-for-elementor' );
		}
		$legacy = ARNSMESU_Education_Legacy_Privacy::erase( $email );
		if ( is_wp_error( $legacy ) ) {
			return $legacy;
		}
		$result['items_removed']  = $result['items_removed'] || $legacy['items_removed'];
		$result['items_retained'] = $result['items_retained'] || $legacy['items_retained'];
		$result['messages']       = array_merge( $result['messages'], $legacy['messages'] );
		$result['done']           = count( (array) $ids ) < self::PER_PAGE && $legacy['done'];
		return $result;
	}

	/**
	 * Erases the personal data of one enrolment (the eraser and the retention job).
	 *
	 * @param int $id Enrolment.
	 * @return void
	 */
	public static function anonymize( $id ) {
		global $wpdb;
		$now = ARNSMESU_Education::now();
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET student_name = '', email = '', guardian_email = '', user_id = 0, erased_gmt = COALESCE(erased_gmt, %s), updated_gmt = %s WHERE id = %d", ARNSMESU_Education_Schema::table( 'enrollments' ), $now, $now, (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		ARNSMESU_Education_Enrollments::forget( $id );
	}

	/**
	 * deleted_user: the lesson progress of a deleted account goes with it (no e-mail address
	 * finds it afterwards).
	 *
	 * @param int $user_id Account.
	 * @return void
	 */
	public static function forget_user( $user_id ) {
		self::delete_progress( (int) $user_id );
		ARNSMESU_Education_Legacy_Privacy::forget_user( (int) $user_id );
	}

	/**
	 * Deletes every lesson progress mark of an account, while ARN Smart Vendix's table is here.
	 *
	 * @param int $user_id Account.
	 * @return int Marks deleted.
	 */
	private static function delete_progress( $user_id ) {
		global $wpdb;
		$table = (int) $user_id > 0 ? self::progress_table() : '';
		if ( '' === $table ) {
			return 0;
		}
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d', $table, (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The shared education table.
	}

	/**
	 * The full name of ARN Smart Vendix's lesson progress table while it exists ('' otherwise; this
	 * plugin never makes it).
	 *
	 * @return string
	 */
	private static function progress_table() {
		global $wpdb;
		$table = $wpdb->prefix . self::PROGRESS_TABLE;
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Whether the other edition left its table; personal data requests and account deletions only.
		return $table === $found ? $table : '';
	}
}
