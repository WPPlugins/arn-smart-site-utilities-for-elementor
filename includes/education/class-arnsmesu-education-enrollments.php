<?php
/**
 * Education: enrolments (bilet-e/ONERI.md K30, K34's Free part), rows of
 * {prefix}arnvx_ed_enrollments.
 *
 * A visitor enrols a student in a course, or in one of its intakes on sale, by name and e-mail
 * address (start()). The row waits for its payment ("pending") with the price of that moment,
 * taken on the server from the intake's or the course's single price and stored: a later price
 * change never touches it. The sale service's kind "course" (ARNSMESU_Education_Payments) sells
 * the row; its payment events move it once each:
 * - paid → "active" (activate(): one conditional statement, tied to the WooCommerce line that
 *   paid it; a payment of an enrolment already paid with another line changes nothing); a
 *   guest's row then takes the customer account of the paying order (claim_account());
 * - a cancelled or failed payment → "cancelled", and a full refund of the paying line →
 *   "cancelled" (cancel(): from the given statuses only, and only for the paying line once it
 *   is paid);
 * - an enrolment never paid is closed ("expired") and loses the student's name and e-mail after
 *   ARNSMESU_Education_Retention::ABANDONED_DAYS.
 * This plugin writes source "purchase" and plan "full"; no capacity, waiting list, instalment or
 * discount. Statuses of the other edition (paused, completed, oversold) are shown as they are.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Enrollments {

	/** Every status of an enrolment. */
	const STATUSES = array( 'pending', 'active', 'paused', 'completed', 'cancelled', 'expired', 'oversold' );

	/** Hours a started enrolment can still be paid. */
	const PENDING_HOURS = 48;

	/** Enrolments one e-mail address may start in an hour. */
	const RATE_PER_HOUR = 5;

	/** @var array[] Rows read in this request. */
	private static $rows = array();

	/**
	 * Starts an enrolment (the course page's form; the price is the server's).
	 *
	 * @param array $input course, intake (0: the course without intakes), student_name, email.
	 * @return array|WP_Error enrollment_id, redirect (the purchase link).
	 */
	public static function start( array $input ) {
		global $wpdb;
		if ( ! ARNSMESU_Education_Payments::ready() || ! ARNSMESU_Education_Schema::upgrade() ) {
			return new WP_Error( 'education_unavailable', __( 'Online enrolment is not available right now. Please contact us.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$course_id = isset( $input['course'] ) && is_scalar( $input['course'] ) ? absint( $input['course'] ) : 0;
		$intake_id = isset( $input['intake'] ) && is_scalar( $input['intake'] ) ? absint( $input['intake'] ) : 0;
		$offer     = self::offer( $course_id, $intake_id );
		if ( is_wp_error( $offer ) ) {
			return $offer;
		}
		$name  = isset( $input['student_name'] ) && is_scalar( $input['student_name'] ) ? mb_substr( sanitize_text_field( (string) $input['student_name'] ), 0, 190 ) : '';
		$email = isset( $input['email'] ) && is_scalar( $input['email'] ) ? strtolower( sanitize_email( (string) $input['email'] ) ) : '';
		if ( '' === $name || '' === $email || ! is_email( $email ) || strlen( $email ) > 190 ) {
			return new WP_Error( 'education_student', __( 'Please enter the student\'s name and a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$table   = ARNSMESU_Education_Schema::table( 'enrollments' );
		$user_id = get_current_user_id();
		// The same enrolment sent again (a double click, the back button) is the same row.
		$same = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s AND course_id = %d AND intake_id = %d AND user_id = %d AND student_name = %s AND status = %s AND paid_utc IS NULL AND created_gmt >= %s ORDER BY id DESC LIMIT 1', $table, $email, $offer['course']['id'], $intake_id, $user_id, $name, 'pending', gmdate( 'Y-m-d H:i:s', time() - self::PENDING_HOURS * HOUR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $same > 0 && (float) self::get( $same, true )['price'] === $offer['price'] ) {
			return self::answer( $same );
		}
		$recent = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE email = %s AND created_gmt >= %s', $table, $email, gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $recent >= self::RATE_PER_HOUR ) {
			return new WP_Error( 'education_rate', __( 'Too many enrolments were started with this e-mail address. Please try again in an hour.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$now  = ARNSMESU_Education::now();
		$done = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			$table,
			array(
				'course_id'    => $offer['course']['id'],
				'intake_id'    => $intake_id,
				'user_id'      => $user_id,
				'email'        => $email,
				'student_name' => $name,
				'source'       => 'purchase',
				'status'       => 'pending',
				'plan'         => 'full',
				'price'        => $offer['price'],
				'currency'     => ARNSMESU_Education::currency(),
				'lang'         => ARNSMESU_Multilingual::current_language(),
				'created_gmt'  => $now,
				'updated_gmt'  => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s' )
		);
		if ( ! $done ) {
			return new WP_Error( 'education_unavailable', __( 'Online enrolment is not available right now. Please contact us.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return self::answer( (int) $wpdb->insert_id );
	}

	/**
	 * What a course or one of its intakes sells now: the course, the intake and the price.
	 *
	 * @param int $course_id Course (any language).
	 * @param int $intake_id Intake (0: the course itself, only while it has no intakes).
	 * @return array|WP_Error course, intake (array|null), price (float).
	 */
	public static function offer( $course_id, $intake_id ) {
		$course_id = (int) $course_id;
		if ( ! ARNSMESU_Education_Post_Types::is_public( $course_id ) || ! ARNSMESU_Education_Post_Types::is_public( ARNSMESU_Education_Post_Types::original_id( $course_id ) ) ) {
			return new WP_Error( 'education_course', __( 'This course does not take enrolments.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$course = ARNSMESU_Education_Post_Types::course( $course_id );
		if ( ! $course || $course['apply'] ) {
			return new WP_Error( 'education_course', __( 'This course does not take enrolments.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$intake = null;
		if ( $intake_id > 0 ) {
			$intake = ARNSMESU_Education_Intakes::get( $intake_id );
			if ( ! $intake || $intake['course_id'] !== $course['id'] || ! ARNSMESU_Education_Intakes::on_sale( $intake ) ) {
				return new WP_Error( 'education_intake', __( 'This intake does not take enrolments any more.', 'arn-smart-site-utilities-for-elementor' ) );
			}
		} elseif ( ARNSMESU_Education_Intakes::for_course( $course['id'], array( 'open', 'closed', 'full' ) ) ) {
			// A course with intakes is sold by its intakes.
			return new WP_Error( 'education_intake', __( 'Please choose an intake.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$price = ARNSMESU_Education_Intakes::price( $intake, $course );
		if ( null === $price || $price <= 0 ) {
			return new WP_Error( 'education_price', __( 'This course has no price for online enrolment. Please contact us.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'course' => $course,
			'intake' => $intake,
			'price'  => (float) $price,
		);
	}

	/**
	 * The answer of a started enrolment: its ID and its purchase link.
	 *
	 * @param int $id Enrolment.
	 * @return array|WP_Error
	 */
	private static function answer( $id ) {
		$url = ARNSMESU_Payments::purchase_url( ARNSMESU_Education_Payments::KIND, $id );
		if ( '' === $url ) {
			return new WP_Error( 'education_unavailable', __( 'Online enrolment is not available right now. Please contact us.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'enrollment_id' => (int) $id,
			'redirect'      => $url,
		);
	}

	/**
	 * One enrolment (cached for the request).
	 *
	 * @param int  $id    Enrolment.
	 * @param bool $fresh Read past this request's copy.
	 * @return array|null
	 */
	public static function get( $id, $fresh = false ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 || ! ARNSMESU_Education_Schema::ready() ) {
			return null;
		}
		if ( $fresh || ! array_key_exists( $id, self::$rows ) ) {
			$row               = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Education_Schema::table( 'enrollments' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			self::$rows[ $id ] = $row ? self::typed( $row ) : null;
		}
		return self::$rows[ $id ];
	}

	/**
	 * Forgets this request's copy of an enrolment (after a change).
	 *
	 * @param int $id Enrolment.
	 * @return void
	 */
	public static function forget( $id ) {
		unset( self::$rows[ (int) $id ] );
	}

	/**
	 * Whether an enrolment may still be paid: pending (or cancelled by a failed payment), never
	 * paid, started within PENDING_HOURS.
	 *
	 * @param array|null $row get().
	 * @return true|WP_Error
	 */
	public static function payable( $row ) {
		if ( ! is_array( $row ) || ! in_array( $row['status'], array( 'pending', 'cancelled' ), true ) || null !== $row['paid_utc'] || null !== $row['erased_gmt'] || $row['price'] <= 0 ) {
			return new WP_Error( 'education_pay_gone', __( 'This enrolment can no longer be paid. Please enrol again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( strtotime( $row['created_gmt'] . ' UTC' ) < time() - self::PENDING_HOURS * HOUR_IN_SECONDS ) {
			return new WP_Error( 'education_pay_expired', __( 'This enrolment link has expired. Please enrol again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * A paid enrolment: "pending | cancelled → active", once, tied to the paying WooCommerce line.
	 * A cancelled enrolment comes back only when it was never paid, or when the line that paid it
	 * is paid again (its cancelled order paid after all). One conditional statement: of two
	 * payments, or of the same payment told twice, only the first changes the row.
	 *
	 * @param int $id       Enrolment.
	 * @param int $order_id WooCommerce order.
	 * @param int $item_id  Its line.
	 * @return bool Whether this call made it active.
	 */
	public static function activate( $id, $order_id, $item_id ) {
		global $wpdb;
		$now     = ARNSMESU_Education::now();
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'active', wc_order_id = %d, wc_item_id = %d, paid_utc = %s, ended_gmt = NULL, updated_gmt = %s WHERE id = %d AND status IN ('pending', 'cancelled') AND erased_gmt IS NULL AND ( paid_utc IS NULL OR ( wc_item_id = %d AND wc_item_id > 0 ) )", ARNSMESU_Education_Schema::table( 'enrollments' ), (int) $order_id, (int) $item_id, $now, $now, (int) $id, (int) $item_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the conditional update is the lock.
		self::forget( $id );
		return 1 === (int) $changed;
	}

	/**
	 * A paid enrolment started without an account (a guest) takes the customer account of the
	 * order that paid it (the other edition's lessons, panel and LMS read the account from this
	 * column). Only the order's customer, never the user running the request, and never over an
	 * account the row already has (one conditional statement).
	 *
	 * @param int $id       Enrolment.
	 * @param int $customer Customer account of the paying order (0: a guest order).
	 * @return void
	 */
	public static function claim_account( $id, $customer ) {
		global $wpdb;
		$customer = (int) $customer;
		if ( $customer <= 0 || ! get_userdata( $customer ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET user_id = %d, updated_gmt = %s WHERE id = %d AND user_id = 0', ARNSMESU_Education_Schema::table( 'enrollments' ), $customer, ARNSMESU_Education::now(), (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; written only while the row has no account.
		self::forget( $id );
	}

	/**
	 * A cancelled enrolment: from one of the given statuses to "cancelled", once. A paid enrolment
	 * is cancelled only by the line that paid it ($item_id); one never paid by any line.
	 *
	 * @param int      $id      Enrolment.
	 * @param string[] $from    Statuses it may have now (pending, active).
	 * @param int      $item_id The WooCommerce line of the event.
	 * @return bool Whether this call cancelled it.
	 */
	public static function cancel( $id, array $from, $item_id ) {
		global $wpdb;
		$from = array_values( array_intersect( $from, array( 'pending', 'active' ) ) );
		if ( ! $from ) {
			return false;
		}
		$now     = ARNSMESU_Education::now();
		$values  = array_merge( array( ARNSMESU_Education_Schema::table( 'enrollments' ), $now, $now, (int) $id ), $from, array( (int) $item_id ) );
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'cancelled', ended_gmt = %s, updated_gmt = %s WHERE id = %d AND status IN (" . implode( ', ', array_fill( 0, count( $from ), '%s' ) ) . ') AND ( wc_item_id = %d OR ( wc_item_id = 0 AND paid_utc IS NULL ) )', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above; own table, the conditional update is the lock.
		self::forget( $id );
		return 1 === (int) $changed;
	}

	/**
	 * The enrolments of a filter, newest first, and their number (the Education screen).
	 *
	 * @param array $filter course, intake, status, search (an e-mail address or a name), paged, per_page.
	 * @return array rows, total.
	 */
	public static function list_rows( array $filter ) {
		global $wpdb;
		$filter = wp_parse_args(
			$filter,
			array(
				'course'   => 0,
				'intake'   => 0,
				'status'   => '',
				'search'   => '',
				'paged'    => 1,
				'per_page' => 50,
			)
		);
		$where  = array( '1=1' );
		$values = array( ARNSMESU_Education_Schema::table( 'enrollments' ) );
		if ( (int) $filter['course'] > 0 ) {
			$where[]  = 'course_id = %d';
			$values[] = (int) $filter['course'];
		}
		if ( (int) $filter['intake'] > 0 ) {
			$where[]  = 'intake_id = %d';
			$values[] = (int) $filter['intake'];
		}
		if ( in_array( $filter['status'], self::STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$values[] = $filter['status'];
		}
		if ( '' !== (string) $filter['search'] ) {
			$where[]  = '( email = %s OR student_name LIKE %s )';
			$values[] = strtolower( (string) $filter['search'] );
			$values[] = '%' . $wpdb->esc_like( (string) $filter['search'] ) . '%';
		}
		$sql   = ' FROM %i WHERE ' . implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . $sql, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above.
		$per   = max( 1, (int) $filter['per_page'] );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT *' . $sql . ' ORDER BY id DESC LIMIT %d OFFSET %d', array_merge( $values, array( $per, ( max( 1, (int) $filter['paged'] ) - 1 ) * $per ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above.
		return array(
			'rows'  => array_map( array( __CLASS__, 'typed' ), (array) $rows ),
			'total' => $total,
		);
	}

	/**
	 * The name of a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'pending'   => __( 'Waiting for payment', 'arn-smart-site-utilities-for-elementor' ),
			'active'    => __( 'Enrolled', 'arn-smart-site-utilities-for-elementor' ),
			'paused'    => __( 'Paused', 'arn-smart-site-utilities-for-elementor' ),
			'completed' => __( 'Completed', 'arn-smart-site-utilities-for-elementor' ),
			'cancelled' => __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ),
			'expired'   => __( 'Expired', 'arn-smart-site-utilities-for-elementor' ),
			'oversold'  => __( 'Over capacity', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * What an enrolment is for: the course and the intake ("Course — Sep 1 – Dec 20, 2026").
	 *
	 * @param array $row get().
	 * @return string Plain text.
	 */
	public static function subject( array $row ) {
		$title  = ARNSMESU_Education_Post_Types::title( $row['course_id'] );
		$title  = '' !== $title ? $title : __( '(deleted course)', 'arn-smart-site-utilities-for-elementor' );
		$intake = $row['intake_id'] > 0 ? ARNSMESU_Education_Intakes::get( $row['intake_id'] ) : null;
		if ( ! $intake ) {
			return $title;
		}
		/* translators: 1: course title, 2: intake name or dates. */
		return sprintf( __( '%1$s — %2$s', 'arn-smart-site-utilities-for-elementor' ), $title, ARNSMESU_Education_Intakes::label( $intake ) );
	}

	/**
	 * A row with its numbers typed.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function typed( array $row ) {
		foreach ( array( 'id', 'course_id', 'intake_id', 'application_id', 'user_id', 'wc_order_id', 'wc_item_id' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$row['price'] = (float) $row['price'];
		return $row;
	}
}
