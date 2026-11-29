<?php
/**
 * Education: the intakes of a course (bilet-e/ONERI.md K30), rows of {prefix}arnvx_ed_intakes.
 *
 * An intake is a dated run of a course: an optional label, the start and end dates, a schedule
 * text, its own price (empty: the course's) and a status: open (takes enrolments), closed,
 * cancelled; "full" is the other edition's (capacity) and is kept as it is. This plugin writes no
 * capacity (cap 0), waiting list or early-bird price and never changes those columns of an intake
 * made with ARN Smart Vendix. An intake is sold while it is open and has not ended (the end date,
 * in the site's time zone).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Intakes {

	/** Every status of an intake. */
	const STATUSES = array( 'open', 'closed', 'full', 'cancelled' );

	/** The statuses this plugin sets. */
	const EDITABLE = array( 'open', 'closed', 'cancelled' );

	/** Longest schedule text. */
	const MAX_SCHEDULE = 2000;

	/** Most intakes read for one course. */
	const MAX_PER_COURSE = 100;

	/**
	 * One intake.
	 *
	 * @param int $id Intake.
	 * @return array|null Row with whole numbers as int and the price as float|null.
	 */
	public static function get( $id ) {
		global $wpdb;
		if ( (int) $id <= 0 || ! ARNSMESU_Education_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Education_Schema::table( 'intakes' ), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? self::typed( $row ) : null;
	}

	/**
	 * The intakes of a course, by start date (intakes without a date last).
	 *
	 * @param int      $course_id Course (original).
	 * @param string[] $statuses  Only these statuses (empty: all).
	 * @return array[]
	 */
	public static function for_course( $course_id, array $statuses = array() ) {
		global $wpdb;
		if ( (int) $course_id <= 0 || ! ARNSMESU_Education_Schema::ready() ) {
			return array();
		}
		$statuses = array_values( array_intersect( $statuses, self::STATUSES ) );
		$sql      = 'SELECT * FROM %i WHERE course_id = %d';
		$values   = array( ARNSMESU_Education_Schema::table( 'intakes' ), (int) $course_id );
		if ( $statuses ) {
			$sql   .= ' AND status IN (' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$values = array_merge( $values, $statuses );
		}
		$values[] = self::MAX_PER_COURSE;
		$rows     = $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY start_date IS NULL, start_date ASC, id ASC LIMIT %d', $values ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above; own table.
		return array_map( array( __CLASS__, 'typed' ), (array) $rows );
	}

	/**
	 * The next intake on sale of each of some courses (one query for a catalogue page).
	 *
	 * @param int[] $course_ids Courses (originals).
	 * @return array[] Course ID => intake.
	 */
	public static function next_on_sale( array $course_ids ) {
		global $wpdb;
		$course_ids = array_values( array_filter( array_map( 'absint', $course_ids ) ) );
		if ( ! $course_ids || ! ARNSMESU_Education_Schema::ready() ) {
			return array();
		}
		$values = array_merge( array( ARNSMESU_Education_Schema::table( 'intakes' ) ), $course_ids, array( 'open', self::today() ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE course_id IN (' . implode( ', ', array_fill( 0, count( $course_ids ), '%d' ) ) . ') AND status = %s AND ( end_date IS NULL OR end_date >= %s ) ORDER BY start_date IS NULL, start_date ASC, id ASC', $values ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One placeholder per course; own table.
		$next   = array();
		foreach ( (array) $rows as $row ) {
			$row = self::typed( $row );
			if ( ! isset( $next[ $row['course_id'] ] ) ) {
				$next[ $row['course_id'] ] = $row;
			}
		}
		return $next;
	}

	/**
	 * Adds or changes an intake (the Education screen, tests, the demo installer). Only this
	 * plugin's columns are written: an intake of the other edition keeps its capacity, waiting list
	 * and early-bird price, and its status "full" when the status is not changed.
	 *
	 * @param array $data course_id, label, start_date and end_date (Y-m-d or ''), schedule, price
	 *                    ('' for the course's), status.
	 * @param int   $id   Intake to change (0: a new one).
	 * @return int|WP_Error The intake.
	 */
	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		if ( ! ARNSMESU_Education_Schema::upgrade() ) {
			return new WP_Error( 'education_tables', __( 'The education tables are not ready yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$id  = (int) $id;
		$old = $id > 0 ? self::get( $id ) : null;
		if ( $id > 0 && ! $old ) {
			return new WP_Error( 'education_intake', __( 'This intake does not exist any more.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$course = isset( $data['course_id'] ) ? absint( $data['course_id'] ) : 0;
		$course = $course > 0 && ARNSMESU_Education_Post_Types::COURSE === get_post_type( $course ) ? ARNSMESU_Education_Post_Types::original_id( $course ) : 0;
		if ( $course <= 0 ) {
			return new WP_Error( 'education_course', __( 'Please choose a course.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$start = self::clean_date( isset( $data['start_date'] ) ? $data['start_date'] : '' );
		$end   = self::clean_date( isset( $data['end_date'] ) ? $data['end_date'] : '' );
		if ( null === $start ) {
			return new WP_Error( 'education_dates', __( 'Please give the start date of the intake.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( null !== $end && $end < $start ) {
			return new WP_Error( 'education_dates', __( 'The intake cannot end before it starts.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$status = isset( $data['status'] ) && is_string( $data['status'] ) ? sanitize_key( $data['status'] ) : 'open';
		if ( ! in_array( $status, self::EDITABLE, true ) && ! ( $old && $status === $old['status'] ) ) {
			$status = 'open';
		}
		$price = ARNSMESU_Education_Editor::price( isset( $data['price'] ) ? $data['price'] : '' );
		$row   = array(
			'course_id'   => $course,
			'label'       => mb_substr( isset( $data['label'] ) && is_scalar( $data['label'] ) ? sanitize_text_field( (string) $data['label'] ) : '', 0, 190 ),
			'start_date'  => $start,
			'end_date'    => $end,
			'schedule'    => mb_substr( isset( $data['schedule'] ) && is_scalar( $data['schedule'] ) ? sanitize_textarea_field( (string) $data['schedule'] ) : '', 0, self::MAX_SCHEDULE ),
			'price'       => '' === $price ? null : $price,
			'status'      => $status,
			'updated_gmt' => ARNSMESU_Education::now(),
		);
		$table = ARNSMESU_Education_Schema::table( 'intakes' );
		if ( $old ) {
			$done = $wpdb->update( $table, $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return false === $done ? new WP_Error( 'education_save', __( 'The intake could not be saved.', 'arn-smart-site-utilities-for-elementor' ) ) : $id;
		}
		$row['cap']         = 0;
		$row['taken']       = 0;
		$row['waitlist']    = 0;
		$row['created_gmt'] = $row['updated_gmt'];
		$done               = $wpdb->insert( $table, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
		return $done ? (int) $wpdb->insert_id : new WP_Error( 'education_save', __( 'The intake could not be saved.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * Deletes an intake nobody is enrolled in (an intake with enrolments is cancelled instead).
	 *
	 * @param int $id Intake.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		global $wpdb;
		$intake = self::get( $id );
		if ( ! $intake ) {
			return new WP_Error( 'education_intake', __( 'This intake does not exist any more.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT ( SELECT COUNT(*) FROM %i WHERE intake_id = %d ) + ( SELECT COUNT(*) FROM %i WHERE intake_id = %d ) + ( SELECT COUNT(*) FROM %i WHERE intake_id = %d )', ARNSMESU_Education_Schema::table( 'enrollments' ), (int) $id, ARNSMESU_Education_Schema::table( 'applications' ), (int) $id, ARNSMESU_Education_Schema::table( 'waitlist' ), (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		if ( $used > 0 ) {
			return new WP_Error( 'education_intake_used', __( 'Students are enrolled in or applied to this intake: set it to "Cancelled" instead of deleting it.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$wpdb->delete( ARNSMESU_Education_Schema::table( 'intakes' ), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return true;
	}

	/**
	 * Whether an intake takes enrolments now: open and not ended.
	 *
	 * @param array|null $intake get().
	 * @return bool
	 */
	public static function on_sale( $intake ) {
		return is_array( $intake ) && 'open' === $intake['status'] && ( null === $intake['end_date'] || $intake['end_date'] >= self::today() );
	}

	/**
	 * The price of an intake: its own, else its course's.
	 *
	 * @param array|null $intake get() (null: the course alone).
	 * @param array      $course ARNSMESU_Education_Post_Types::course().
	 * @return float|null Null for none.
	 */
	public static function price( $intake, array $course ) {
		if ( is_array( $intake ) && null !== $intake['price'] && $intake['price'] > 0 ) {
			return round( $intake['price'], ARNSMESU_Education::decimals() );
		}
		return $course['price'];
	}

	/**
	 * How an intake is named: its label, else its dates ("Sep 1 – Dec 20, 2026").
	 *
	 * @param array $intake get().
	 * @return string Plain text.
	 */
	public static function label( array $intake ) {
		if ( '' !== $intake['label'] ) {
			return $intake['label'];
		}
		return self::dates( $intake );
	}

	/**
	 * The dates of an intake as text ("Sep 1 – Dec 20, 2026", "From Sep 1, 2026"), '' for none.
	 *
	 * @param array $intake get().
	 * @return string
	 */
	public static function dates( array $intake ) {
		$format = (string) get_option( 'date_format', 'F j, Y' );
		$start  = null !== $intake['start_date'] ? date_i18n( $format, strtotime( $intake['start_date'] . ' 12:00:00' ) ) : '';
		$end    = null !== $intake['end_date'] ? date_i18n( $format, strtotime( $intake['end_date'] . ' 12:00:00' ) ) : '';
		if ( '' !== $start && '' !== $end && $start !== $end ) {
			/* translators: 1: start date, 2: end date. */
			return sprintf( __( '%1$s – %2$s', 'arn-smart-site-utilities-for-elementor' ), $start, $end );
		}
		if ( '' !== $start ) {
			return '' !== $end ? $start : sprintf(
				/* translators: %s: start date. */
				__( 'From %s', 'arn-smart-site-utilities-for-elementor' ),
				$start
			);
		}
		return $end;
	}

	/**
	 * The name of a status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'open'      => __( 'Open', 'arn-smart-site-utilities-for-elementor' ),
			'closed'    => __( 'Closed', 'arn-smart-site-utilities-for-elementor' ),
			'full'      => __( 'Full', 'arn-smart-site-utilities-for-elementor' ),
			'cancelled' => __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * Today in the site's time zone (Y-m-d).
	 *
	 * @return string
	 */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * A date field as stored (Y-m-d), null for none or a wrong date.
	 *
	 * @param mixed $value Given date.
	 * @return string|null
	 */
	public static function clean_date( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * A row with its numbers typed.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function typed( array $row ) {
		foreach ( array( 'id', 'course_id', 'cap', 'taken', 'waitlist' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$row['price']    = null === $row['price'] ? null : (float) $row['price'];
		$row['label']    = (string) $row['label'];
		$row['schedule'] = (string) $row['schedule'];
		return $row;
	}
}
