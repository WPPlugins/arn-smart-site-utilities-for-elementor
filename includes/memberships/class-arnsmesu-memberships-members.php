<?php
/**
 * Memberships: the member rows (arnvx_ms_members; bilet-e/ONERI.md K26).
 *
 * A member is a WordPress account (no guest members). An account has at most one row per plan
 * (UNIQUE user_plan): joining the same plan again uses the row. The statuses:
 * - pending: joined a paid plan, the payment has not come;
 * - active: until expires_utc (NULL: no end);
 * - past_due: written only by ARN Smart Vendix (a renewing plan whose renewal is unpaid within
 *   its grace period); it still gives access here;
 * - cancelled: ended by a manager, a refund, a cancelled order or an erasure;
 * - expired: past its end (the daily job writes it; the access check does not wait for it).
 *
 * Every change of a row is one conditional UPDATE (the row's current state is part of its WHERE):
 * two payment events, two requests or two managers never apply the same change twice. A one-off
 * payment extends the membership from its end (or from now when it has ended) by the plan's
 * length, once per order line (wc_item_id); a cancelled or refunded line takes its time back
 * (shorten()). ARN Smart Vendix keeps the same rows and rules, and moves the rows of its renewing
 * plans itself.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships_Members {

	/** The statuses of a row. */
	const STATUSES = array( 'pending', 'active', 'past_due', 'cancelled', 'expired' );

	/** Statuses of a row that still runs. */
	const LIVE = array( 'pending', 'active', 'past_due' );

	/** Where a row came from. */
	const SOURCES = array( 'purchase', 'admin', 'import', 'free' );

	/** Tries of an optimistic change before it gives up. */
	const TRIES = 3;

	/** @var array<int,array|null> Rows read in this request by ID. */
	private static $cache = array();

	/** @var array<int,array[]> Rows of an account read in this request. */
	private static $by_user = array();

	/* Reading -------------------------------------------------------------------------------- */

	/**
	 * One row.
	 *
	 * @param int  $id    Member row.
	 * @param bool $fresh Read the database again.
	 * @return array|null
	 */
	public static function get( $id, $fresh = false ) {
		global $wpdb;
		$id = absint( $id );
		if ( ! $id || ! ARNSMESU_Memberships_Schema::ready() ) {
			return null;
		}
		if ( ! $fresh && array_key_exists( $id, self::$cache ) ) {
			return self::$cache[ $id ];
		}
		$row                = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Memberships_Schema::table( 'members' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; cached per request above.
		self::$cache[ $id ] = $row ? self::shape( $row ) : null;
		return self::$cache[ $id ];
	}

	/**
	 * The rows of an account, newest first, cached for the request (has_access() asks often).
	 *
	 * @param int  $user_id Account.
	 * @param bool $fresh   Read the database again.
	 * @return array[]
	 */
	public static function for_user( $user_id, $fresh = false ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( ! $user_id || ! ARNSMESU_Memberships_Schema::ready() ) {
			return array();
		}
		if ( ! $fresh && isset( self::$by_user[ $user_id ] ) ) {
			return self::$by_user[ $user_id ];
		}
		$rows                      = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC LIMIT 50', ARNSMESU_Memberships_Schema::table( 'members' ), $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; cached per request.
		self::$by_user[ $user_id ] = array_map( array( __CLASS__, 'shape' ), $rows );
		return self::$by_user[ $user_id ];
	}

	/**
	 * The row of an account and plan.
	 *
	 * @param int $user_id Account.
	 * @param int $plan_id Plan.
	 * @return array|null
	 */
	public static function find( $user_id, $plan_id ) {
		global $wpdb;
		if ( ! ARNSMESU_Memberships_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_plan = %s', ARNSMESU_Memberships_Schema::table( 'members' ), self::key( $user_id, $plan_id ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; read fresh.
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * A database row with its numbers as numbers and its empty times as ''.
	 *
	 * @param array $row Database row.
	 * @return array
	 */
	private static function shape( array $row ) {
		foreach ( array( 'id', 'user_id', 'plan_id', 'agreement_id', 'wc_order_id', 'wc_item_id', 'card_ver', 'directory' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		foreach ( array( 'started_utc', 'expires_utc', 'last_visit_utc', 'cancelled_utc', 'ended_utc', 'card_uid', 'user_plan' ) as $key ) {
			$row[ $key ] = null === $row[ $key ] ? '' : (string) $row[ $key ];
		}
		return $row;
	}

	/**
	 * The unique key of an account and plan.
	 *
	 * @param int $user_id Account.
	 * @param int $plan_id Plan.
	 * @return string
	 */
	private static function key( $user_id, $plan_id ) {
		return absint( $user_id ) . ':' . absint( $plan_id );
	}

	/**
	 * Forgets the rows read in this request (after a change).
	 *
	 * @param int $id      Member row (0: every row).
	 * @param int $user_id Account whose list goes too (0: every list).
	 * @return void
	 */
	public static function forget( $id = 0, $user_id = 0 ) {
		if ( $id ) {
			unset( self::$cache[ (int) $id ] );
		} else {
			self::$cache = array();
		}
		if ( $user_id ) {
			unset( self::$by_user[ (int) $user_id ] );
		} else {
			self::$by_user = array();
		}
	}

	/* Access -------------------------------------------------------------------------------- */

	/**
	 * Whether a row gives access now: active and not past its end, or in the grace period of a
	 * plan that renews in ARN Smart Vendix.
	 *
	 * @param array $row Member row.
	 * @return bool
	 */
	public static function gives_access( array $row ) {
		if ( 'past_due' === $row['status'] ) {
			return true;
		}
		return 'active' === $row['status'] && ( '' === $row['expires_utc'] || strtotime( $row['expires_utc'] . ' UTC' ) > time() );
	}

	/**
	 * The status a row has now for people: an active row past its end is expired even before the
	 * daily job writes it.
	 *
	 * @param array $row Member row.
	 * @return string
	 */
	public static function current_status( array $row ) {
		if ( 'active' === $row['status'] && '' !== $row['expires_utc'] && strtotime( $row['expires_utc'] . ' UTC' ) <= time() ) {
			return 'expired';
		}
		return (string) $row['status'];
	}

	/**
	 * A status for people.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'pending'   => __( 'Waiting for payment', 'arn-smart-site-utilities-for-elementor' ),
			'active'    => __( 'Active', 'arn-smart-site-utilities-for-elementor' ),
			'past_due'  => __( 'Renewal unpaid', 'arn-smart-site-utilities-for-elementor' ),
			'cancelled' => __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ),
			'expired'   => __( 'Expired', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : '';
	}

	/**
	 * Where a row came from, for people.
	 *
	 * @param string $source Source.
	 * @return string
	 */
	public static function source_label( $source ) {
		$labels = array(
			'purchase' => __( 'Paid', 'arn-smart-site-utilities-for-elementor' ),
			'admin'    => __( 'Added by a manager', 'arn-smart-site-utilities-for-elementor' ),
			'import'   => __( 'Imported', 'arn-smart-site-utilities-for-elementor' ),
			'free'     => __( 'Free plan', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $labels[ $source ] ) ? $labels[ $source ] : '';
	}

	/* Changes ------------------------------------------------------------------------------- */

	/**
	 * The row of an account and plan, made (pending) when there is none. Two requests that make it
	 * at the same time make one row (the unique key).
	 *
	 * @param int    $user_id Account.
	 * @param int    $plan_id Plan.
	 * @param string $source  purchase, admin, import or free.
	 * @return array|WP_Error
	 */
	public static function row_for( $user_id, $plan_id, $source = 'purchase' ) {
		global $wpdb;
		$user_id = absint( $user_id );
		$plan_id = absint( $plan_id );
		if ( ! $user_id || ! $plan_id ) {
			return new WP_Error( 'arnsmesu_ms_row', __( 'A membership needs an account and a plan.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! ARNSMESU_Memberships_Schema::upgrade() ) {
			return new WP_Error( 'arnsmesu_ms_not_ready', __( 'Memberships are not set up yet. An administrator opens ARN Utilities → Memberships once.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$row = self::find( $user_id, $plan_id );
		if ( $row ) {
			return $row;
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the unique key makes one row for two requests.
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (user_id, plan_id, user_plan, status, source, created_gmt, updated_gmt) VALUES (%d, %d, %s, %s, %s, %s, %s)', ARNSMESU_Memberships_Schema::table( 'members' ), $user_id, $plan_id, self::key( $user_id, $plan_id ), 'pending', in_array( $source, self::SOURCES, true ) ? $source : 'purchase', $now, $now ) );
		self::forget( 0, $user_id );
		$row = self::find( $user_id, $plan_id );
		return $row ? $row : new WP_Error( 'arnsmesu_ms_row', __( 'The membership could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * Starts or extends a membership: a free plan, a paid line of an order, or a manager. The new
	 * end is the plan's length after the current end (or after now when the row has ended or never
	 * started); a plan without an end has none. With an order line the change is applied once per
	 * line: a second event of the same line changes nothing. A free join (new_only) starts only a
	 * row that gives no access now, so two joins at the same moment start it once.
	 *
	 * @param int   $member_id Member row.
	 * @param array $plan      Plan.
	 * @param array $args      source (free, purchase, admin), order (WooCommerce order ID), item (order line ID),
	 *                         expires (a manager's own end, "Y-m-d H:i:s" UTC, '' for none; replaces the plan's length),
	 *                         new_only (bool).
	 * @return bool Whether this call changed the row.
	 */
	public static function start_once( $member_id, array $plan, array $args = array() ) {
		global $wpdb;
		$item     = isset( $args['item'] ) ? absint( $args['item'] ) : 0;
		$new_only = ! empty( $args['new_only'] );
		$table    = ARNSMESU_Memberships_Schema::table( 'members' );
		for ( $try = 0; $try < self::TRIES; $try++ ) {
			$row = self::get( $member_id, true );
			if ( ! $row || ( $item && $item === $row['wc_item_id'] ) || ( $new_only && self::gives_access( $row ) ) ) {
				return false;
			}
			$now   = time();
			$from  = $now;
			$extra = 'active' === $row['status'] && '' !== $row['expires_utc'] ? strtotime( $row['expires_utc'] . ' UTC' ) : 0;
			if ( $extra > $now ) {
				$from = $extra;
			}
			if ( array_key_exists( 'expires', $args ) ) {
				$expires = '' === (string) $args['expires'] ? null : (string) $args['expires'];
			} else {
				$expires = 'active' === $row['status'] && '' === $row['expires_utc'] ? null : ARNSMESU_Memberships_Plans::end_after( $plan, $from );
			}
			$source = isset( $args['source'] ) && in_array( $args['source'], self::SOURCES, true ) ? $args['source'] : $row['source'];
			$stamp  = gmdate( 'Y-m-d H:i:s', $now );
			$order  = $item && isset( $args['order'] ) ? absint( $args['order'] ) : (int) $row['wc_order_id'];
			// The WHERE holds what this call read (status, line, end): another change in between makes it read again.
			// An end of '' is NULL (no end): NULLIF() stores it so, and COALESCE() reads it so.
			$done = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; one conditional change.
				$wpdb->prepare(
					"UPDATE %i SET status = %s, source = %s, started_utc = COALESCE(started_utc, %s), expires_utc = NULLIF(%s, ''), wc_order_id = %d, wc_item_id = %d, cancelled_utc = NULL, ended_utc = NULL, updated_gmt = %s WHERE id = %d AND status = %s AND wc_item_id = %d AND COALESCE(expires_utc, '') = %s",
					$table,
					'active',
					$source,
					$stamp,
					null === $expires ? '' : $expires,
					$order,
					$item ? $item : (int) $row['wc_item_id'],
					$stamp,
					(int) $row['id'],
					$row['status'],
					(int) $row['wc_item_id'],
					$row['expires_utc']
				)
			);
			if ( 1 === $done ) {
				self::forget( (int) $row['id'], (int) $row['user_id'] );
				self::number( (int) $row['id'] );
				self::changed( (int) $row['id'], $row['status'] );
				return true;
			}
		}
		return false;
	}

	/**
	 * Ends a row now (a manager, a refund or a cancelled order of the payment, an erasure). A row
	 * that has ended already stays as it is.
	 *
	 * @param int    $member_id Member row.
	 * @param string $status    cancelled or expired.
	 * @return bool Whether this call ended it.
	 */
	public static function end( $member_id, $status = 'cancelled' ) {
		global $wpdb;
		$row = self::get( $member_id, true );
		if ( ! $row ) {
			return false;
		}
		$status = 'expired' === $status ? 'expired' : 'cancelled';
		$now    = gmdate( 'Y-m-d H:i:s' );
		// Only a cancellation sets cancelled_utc: '' keeps the column as it is.
		$done = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; one conditional change.
			$wpdb->prepare(
				"UPDATE %i SET status = %s, cancelled_utc = COALESCE(NULLIF(%s, ''), cancelled_utc), ended_utc = %s, updated_gmt = %s WHERE id = %d AND status IN (%s, %s, %s)",
				array_merge(
					array( ARNSMESU_Memberships_Schema::table( 'members' ), $status, 'cancelled' === $status ? $now : '' ),
					array( $now, $now, (int) $row['id'] ),
					self::LIVE
				)
			)
		);
		self::forget( (int) $row['id'], (int) $row['user_id'] );
		if ( 1 === $done ) {
			self::changed( (int) $row['id'], $row['status'] );
		}
		return 1 === $done;
	}

	/**
	 * Takes back the time one payment line added to a membership (its order was cancelled or
	 * refunded in full): the end moves back by that time; when it is then past, the membership is
	 * cancelled. A line that was the row's last one leaves the row's line mark, so the same line may
	 * be paid again (an order set back to paid).
	 *
	 * @param int $member_id Member row.
	 * @param int $seconds   Time the line added.
	 * @param int $item      The line.
	 * @return bool Whether this call changed the row.
	 */
	public static function shorten( $member_id, $seconds, $item ) {
		global $wpdb;
		for ( $try = 0; $try < self::TRIES; $try++ ) {
			$row = self::get( $member_id, true );
			if ( ! $row || ! in_array( $row['status'], array( 'active', 'past_due' ), true ) || '' === $row['expires_utc'] ) {
				return false;
			}
			$end   = strtotime( $row['expires_utc'] . ' UTC' ) - max( 0, (int) $seconds );
			$now   = time();
			$ended = $end <= $now;
			$stamp = gmdate( 'Y-m-d H:i:s', $now );
			// The WHERE holds what this call read (status, end): another change in between makes it read again.
			// Only an end now past sets cancelled_utc and ended_utc: '' keeps the columns as they are.
			$done = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; one conditional change.
				$wpdb->prepare(
					"UPDATE %i SET expires_utc = %s, status = %s, wc_item_id = IF(wc_item_id = %d, 0, wc_item_id), cancelled_utc = COALESCE(NULLIF(%s, ''), cancelled_utc), ended_utc = COALESCE(NULLIF(%s, ''), ended_utc), updated_gmt = %s WHERE id = %d AND status = %s AND expires_utc = %s",
					ARNSMESU_Memberships_Schema::table( 'members' ),
					gmdate( 'Y-m-d H:i:s', $end ),
					$ended ? 'cancelled' : $row['status'],
					(int) $item,
					$ended ? $stamp : '',
					$ended ? $stamp : '',
					$stamp,
					(int) $row['id'],
					$row['status'],
					$row['expires_utc']
				)
			);
			if ( 1 === $done ) {
				self::forget( (int) $row['id'], (int) $row['user_id'] );
				self::changed( (int) $row['id'], $row['status'] );
				return true;
			}
		}
		return false;
	}

	/**
	 * The daily job: active rows past their end become expired (in batches; the access check does
	 * not wait for it). Rows of a renewing plan (an agreement of ARN Smart Vendix) are left to it.
	 *
	 * @return int Rows changed.
	 */
	public static function expire_due() {
		global $wpdb;
		if ( ! ARNSMESU_Memberships_Schema::ready() ) {
			return 0;
		}
		$now   = gmdate( 'Y-m-d H:i:s' );
		$table = ARNSMESU_Memberships_Schema::table( 'members' );
		$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s AND agreement_id = 0 AND expires_utc IS NOT NULL AND expires_utc <= %s ORDER BY id ASC LIMIT 500', $table, 'active', $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, in batches.
		$count = 0;
		foreach ( (array) $ids as $id ) {
			// The end is checked again in the statement: a payment that extended the row meanwhile wins.
			$count += (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, ended_utc = expires_utc, updated_gmt = %s WHERE id = %d AND status = %s AND agreement_id = 0 AND expires_utc <= %s', $table, 'expired', $now, (int) $id, 'active', $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; one conditional change.
		}
		self::forget();
		return $count;
	}

	/**
	 * Gives a row its member number once (its ID, six digits at least).
	 *
	 * @param int $member_id Member row.
	 * @return void
	 */
	private static function number( $member_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET member_no = %s WHERE id = %d AND member_no = ''", ARNSMESU_Memberships_Schema::table( 'members' ), sprintf( '%06d', (int) $member_id ), (int) $member_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; set once.
	}

	/**
	 * Tells listeners that a row changed its status.
	 *
	 * @param int    $member_id Member row.
	 * @param string $from      Status before.
	 * @return void
	 */
	private static function changed( $member_id, $from ) {
		$row = self::get( $member_id, true );
		if ( ! $row || $row['status'] === $from ) {
			return;
		}

		/**
		 * A membership changed its status.
		 *
		 * @since 4.0.0
		 *
		 * @param array  $row  Member row (fresh).
		 * @param string $from Status before.
		 */
		do_action( 'arnsmesu/memberships/status', $row, $from );
	}
}
