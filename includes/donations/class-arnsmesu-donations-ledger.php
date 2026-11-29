<?php
/**
 * Donations: the donation rows and every change that money depends on (arnvx_don_donations;
 * bilet-e/ONERI.md K21, K22, K24, K25). The same rows and the same rules as ARN Smart Vendix's.
 *
 * A donation is made "pending" (the form) and becomes "paid" once; it may end "failed" (its
 * payment failed; it can still be paid), "cancelled" (its order was cancelled, or a donation
 * recorded by hand was taken back) or "refunded" (in full). Each of these changes is one
 * transaction that keeps the totals true:
 *
 * - the donor's row is taken first (ARNSMESU_Donations_Donors::lock()), so the payments and
 *   refunds of one donor are counted one after the other; then the donation's own row, by a
 *   conditional UPDATE from the statuses it may have now: of two requests at the same moment
 *   (two payment notices, a payment and a cancellation) only one changes it, and only that one
 *   counts it;
 * - a payment gives the receipt number (ARNSMESU_Donations_Sequences, once: the number stays when
 *   the donation is cancelled and paid again), marks whether it is the donor's first paid
 *   donation in the campaign (counts_campaign; counts_fund for a fund of ARN Smart Vendix) and
 *   adds to the totals in one statement (ARNSMESU_Donations_Totals::apply());
 * - a refund or cancellation of a paid donation takes its amount and count off; when it carried
 *   the donor's mark, the mark moves to another paid donation of the donor in that campaign, or
 *   the donor count goes down when there is none.
 * The locks are always taken in this order (donor, donation, the donor's other donations, the
 * receipt counter, the totals), also by ARNSMESU_Donations_Totals::rebuild() (donations, totals).
 * The receipt counter's and the totals' rows are made before the transaction (ensure()), so
 * inside it only existing rows are updated; the donor's other donations are read without a
 * locking read (the donor's row already keeps every other change of them out), so no gap lock
 * reaches another donor's rows. Should the database still break a deadlock, it rolls the whole
 * transaction back: every statement is checked, nothing more runs after an error (it would run
 * outside the transaction), and the whole change is tried again (ATTEMPTS).
 *
 * After the transaction: the receipt e-mail (once) and the actions "arnsmesu/donations/paid" and
 * "arnsmesu/donations/ended".
 *
 * Messages, logs and notes never name a donor: only IDs and amounts.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Ledger {

	/** Statuses of a donation. */
	const STATUSES = array( 'pending', 'paid', 'failed', 'cancelled', 'refunded' );

	/** Tries of a transaction that ended in a database error (a deadlock, a lock wait timeout). */
	const ATTEMPTS = 3;

	/** Statuses a donation may be paid from (a failed payment tried again, a late payment). */
	const PAYABLE = array( 'pending', 'failed', 'cancelled' );

	/** Columns create() takes. */
	const COLUMNS = array( 'campaign_id', 'donor_id', 'first_name', 'last_name', 'amount', 'currency', 'type', 'method', 'status', 'anonymous', 'reference', 'ip_hash', 'lang', 'created_by' );

	/** @var array[] Donations read in this request, by ID. */
	private static $rows = array();

	/** @var int Depth of the transaction this request opened (0: none). */
	private static $depth = 0;

	/* Making and reading ------------------------------------------------------------------------ */

	/**
	 * Makes a donation row (pending; paid only through mark_paid()).
	 *
	 * @param array $data Columns (COLUMNS).
	 * @return int|WP_Error Donation ID.
	 */
	public static function create( array $data ) {
		global $wpdb;
		if ( ! ARNSMESU_Donations_Schema::upgrade() ) {
			return new WP_Error( 'donations_unavailable', __( 'Donations are not set up yet: a site manager needs to open the WordPress dashboard once.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$row                = array_intersect_key( $data, array_flip( self::COLUMNS ) );
		$row['status']      = 'pending';
		$now                = gmdate( 'Y-m-d H:i:s' );
		$row['created_gmt'] = $now;
		$row['updated_gmt'] = $now;
		if ( ! $wpdb->insert( ARNSMESU_Donations_Schema::table( 'donations' ), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			return new WP_Error( 'donations_db', __( 'Your donation could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * One donation.
	 *
	 * @param int  $id    Donation.
	 * @param bool $fresh Read past this request's copy.
	 * @return array|null
	 */
	public static function get( $id, $fresh = false ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 || ! ARNSMESU_Donations_Schema::ready() ) {
			return null;
		}
		if ( $fresh || ! array_key_exists( $id, self::$rows ) ) {
			self::$rows[ $id ] = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Donations_Schema::table( 'donations' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; statuses change with payments.
		}
		return self::$rows[ $id ] ? self::$rows[ $id ] : null;
	}

	/**
	 * Forgets this request's copy of a donation.
	 *
	 * @param int $id Donation.
	 * @return void
	 */
	public static function forget( $id ) {
		unset( self::$rows[ (int) $id ] );
	}

	/**
	 * Writes columns that money does not depend on (the receipt link, a correction's method,
	 * reference or date), unconditionally.
	 *
	 * @param int   $id  Donation.
	 * @param array $set Column => value.
	 * @return bool
	 */
	public static function update_fields( $id, array $set ) {
		global $wpdb;
		$set = array_intersect_key( $set, array_flip( array( 'token_hash', 'reference', 'method', 'paid_utc', 'updated_by' ) ) );
		if ( ! $set ) {
			return false;
		}
		$set['updated_gmt'] = gmdate( 'Y-m-d H:i:s' );
		$done               = false !== $wpdb->update( ARNSMESU_Donations_Schema::table( 'donations' ), $set, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		self::forget( $id );
		return $done;
	}

	/* Transactions ------------------------------------------------------------------------------ */

	/** Opens a transaction (nested calls share the outer one). */
	public static function begin() {
		global $wpdb;
		if ( 0 === self::$depth ) {
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction around an atomic change of own rows.
		}
		self::$depth++;
	}

	/** Commits the transaction this request opened (the outermost call commits). */
	public static function commit() {
		global $wpdb;
		self::$depth = max( 0, self::$depth - 1 );
		if ( 0 === self::$depth ) {
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		}
	}

	/** Rolls the transaction back (the outermost call; an inner call leaves it to the outer one). */
	public static function rollback() {
		global $wpdb;
		self::$depth = max( 0, self::$depth - 1 );
		if ( 0 === self::$depth ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		}
	}

	/* Changes that money depends on ----------------------------------------------------------- */

	/**
	 * A donation was paid: "pending | failed | cancelled → paid", once, with its receipt number,
	 * the donor mark and the totals; then its receipt e-mail.
	 *
	 * @param int   $id   Donation.
	 * @param array $args wc_order_id, wc_item_id (the order line), paid_utc (default now),
	 *                    send_receipt (default true), actor (user ID of a manager).
	 * @return bool Whether this call made it paid.
	 */
	public static function mark_paid( $id, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'wc_order_id'  => 0,
				'wc_item_id'   => 0,
				'paid_utc'     => gmdate( 'Y-m-d H:i:s' ),
				'send_receipt' => true,
				'actor'        => 0,
			)
		);
		$row  = ARNSMESU_Donations_Schema::upgrade() ? self::get( $id, true ) : null;
		if ( ! $row || ! in_array( $row['status'], self::PAYABLE, true ) ) {
			return false;
		}
		// The rows the transaction changes exist before it starts.
		ARNSMESU_Donations_Sequences::ensure( ARNSMESU_Donations_Sequences::RECEIPT, ARNSMESU_Donations_Sequences::year_of( (string) $args['paid_utc'], wp_timezone() ) );
		ARNSMESU_Donations_Totals::ensure( (int) $row['campaign_id'], (int) $row['fund_id'] );
		$result = self::attempts(
			static function () use ( $row, $args ) {
				return self::pay_once( $row, $args );
			}
		);
		self::forget( $id );
		ARNSMESU_Donations_Totals::forget();
		if ( true !== $result ) {
			return false;
		}

		if ( $args['send_receipt'] ) {
			ARNSMESU_Donations_Receipts::send( (int) $id );
		}

		/**
		 * A donation was paid (also one recorded by hand).
		 *
		 * @since 4.0.0
		 *
		 * @param array $donation The donation (fresh).
		 */
		do_action( 'arnsmesu/donations/paid', self::get( $id, true ) );
		return true;
	}

	/**
	 * One try of a payment's transaction.
	 *
	 * @param array $row  Donation as read before.
	 * @param array $args mark_paid()'s arguments.
	 * @return bool|null True when paid, false when it was not payable any more, null after a
	 *                   database error (the transaction was rolled back; try again).
	 */
	private static function pay_once( array $row, array $args ) {
		global $wpdb;
		$id    = (int) $row['id'];
		$table = ARNSMESU_Donations_Schema::table( 'donations' );

		self::begin();
		ARNSMESU_Donations_Donors::lock( (int) $row['donor_id'] );
		if ( self::failed() ) {
			return self::abort();
		}
		$sets   = 'status = %s, paid_utc = %s, ended_utc = NULL, updated_gmt = %s';
		$values = array( $table, 'paid', (string) $args['paid_utc'], gmdate( 'Y-m-d H:i:s' ) );
		if ( (int) $args['wc_order_id'] > 0 ) {
			$sets    .= ', wc_order_id = %d, wc_item_id = %d';
			$values[] = (int) $args['wc_order_id'];
			$values[] = (int) $args['wc_item_id'];
		}
		$values[] = $id;
		$values   = array_merge( $values, self::PAYABLE );
		$changed  = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . $sets . ' WHERE id = %d AND status IN (%s, %s, %s)', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above; the conditional update is the lock.
		if ( self::failed() ) {
			return self::abort();
		}
		if ( 1 !== (int) $changed ) {
			self::rollback();
			return false;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own row, inside the transaction.
		if ( self::failed() || ! $row ) {
			return self::abort();
		}

		$first_campaign = ! self::other_mark( $row, 'counts_campaign' );
		$first_fund     = (int) $row['fund_id'] > 0 && ! self::other_mark( $row, 'counts_fund' );
		if ( self::failed() ) {
			return self::abort();
		}
		$receipt = (string) $row['receipt_no'];
		$year    = (int) $row['receipt_year'];
		if ( '' === $receipt ) {
			$year   = ARNSMESU_Donations_Sequences::year_of( (string) $args['paid_utc'], wp_timezone() );
			$number = ARNSMESU_Donations_Sequences::next( ARNSMESU_Donations_Sequences::RECEIPT, $year );
			if ( $number <= 0 ) {
				return self::abort();
			}
			$receipt = ARNSMESU_Donations_Sequences::format( ARNSMESU_Donations::settings()['receipt_prefix'], $year, $number );
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET counts_campaign = %d, counts_fund = %d, receipt_no = %s, receipt_year = %d WHERE id = %d', $table, $first_campaign ? 1 : 0, $first_fund ? 1 : 0, $receipt, $year, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own row, inside the transaction.
		if ( self::failed() ) {
			return self::abort();
		}
		ARNSMESU_Donations_Donors::touch_paid( (int) $row['donor_id'], (string) $row['first_name'], (string) $row['last_name'], (string) $args['paid_utc'] );
		if ( self::failed() || ! ARNSMESU_Donations_Totals::apply( (int) $row['campaign_id'], (int) $row['fund_id'], (float) $row['amount'], 1, $first_campaign ? 1 : 0, $first_fund ? 1 : 0 ) ) {
			return self::abort();
		}
		return self::finish();
	}

	/**
	 * A donation ended: failed, cancelled or refunded, from one of the given statuses, once. A paid
	 * donation's amount and count come off the totals (and its donor's mark moves or the donor
	 * count goes down).
	 *
	 * @param int      $id    Donation.
	 * @param string   $to    failed, cancelled or refunded.
	 * @param string[] $from  Statuses it may have now.
	 * @param int      $actor User ID of the manager (0: a payment notice).
	 * @return bool Whether this call ended it.
	 */
	public static function end( $id, $to, array $from, $actor = 0 ) {
		if ( ! in_array( $to, array( 'failed', 'cancelled', 'refunded' ), true ) || ! $from ) {
			return false;
		}
		$row = ARNSMESU_Donations_Schema::upgrade() ? self::get( $id, true ) : null;
		if ( ! $row || ! in_array( $row['status'], $from, true ) ) {
			return false;
		}
		ARNSMESU_Donations_Totals::ensure( (int) $row['campaign_id'], (int) $row['fund_id'] );
		$was    = '';
		$result = self::attempts(
			static function () use ( $row, $to, $from, $actor, &$was ) {
				return self::end_once( $row, $to, $from, (int) $actor, $was );
			}
		);
		self::forget( $id );
		ARNSMESU_Donations_Totals::forget();
		if ( true !== $result ) {
			return false;
		}

		/**
		 * A donation ended: failed, cancelled or refunded.
		 *
		 * @since 4.0.0
		 *
		 * @param array  $donation The donation (fresh).
		 * @param string $was      Its status before.
		 */
		do_action( 'arnsmesu/donations/ended', self::get( $id, true ), $was );
		return true;
	}

	/**
	 * One try of an ending's transaction.
	 *
	 * @param array    $row   Donation as read before.
	 * @param string   $to    New status.
	 * @param string[] $from  Statuses it may have now.
	 * @param int      $actor Manager.
	 * @param string   $was   Set to its status before.
	 * @return bool|null True when ended, false when it had another status, null after a database
	 *                   error (the transaction was rolled back; try again).
	 */
	private static function end_once( array $row, $to, array $from, $actor, &$was ) {
		global $wpdb;
		$id    = (int) $row['id'];
		$table = ARNSMESU_Donations_Schema::table( 'donations' );

		self::begin();
		ARNSMESU_Donations_Donors::lock( (int) $row['donor_id'] );
		$row = self::failed() ? null : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own row, inside the transaction.
		if ( self::failed() ) {
			return self::abort();
		}
		if ( ! $row || ! in_array( $row['status'], $from, true ) ) {
			self::rollback();
			return false;
		}
		$was     = (string) $row['status'];
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, ended_utc = %s, ended_by = %d, counts_campaign = 0, counts_fund = 0, updated_gmt = %s WHERE id = %d AND status = %s', $table, $to, gmdate( 'Y-m-d H:i:s' ), $actor, gmdate( 'Y-m-d H:i:s' ), $id, $was ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The conditional update is the lock.
		if ( self::failed() ) {
			return self::abort();
		}
		if ( 1 !== (int) $changed ) {
			self::rollback();
			return false;
		}
		if ( 'paid' === $was ) {
			$donors      = (int) $row['counts_campaign'] && ! self::move_mark( $row, 'counts_campaign' ) ? -1 : 0;
			$fund_donors = (int) $row['fund_id'] > 0 && (int) $row['counts_fund'] && ! self::move_mark( $row, 'counts_fund' ) ? -1 : 0;
			if ( self::failed() || ! ARNSMESU_Donations_Totals::apply( (int) $row['campaign_id'], (int) $row['fund_id'], -1 * (float) $row['amount'], -1, $donors, $fund_donors ) ) {
				return self::abort();
			}
		}
		return self::finish();
	}

	/**
	 * A correction of the amount of a paid donation recorded by hand: the totals take the
	 * difference in the same transaction.
	 *
	 * @param int   $id     Donation.
	 * @param float $amount New amount.
	 * @param int   $actor  Manager.
	 * @return bool Whether the amount changed.
	 */
	public static function change_amount( $id, $amount, $actor ) {
		$row = ARNSMESU_Donations_Schema::upgrade() ? self::get( $id, true ) : null;
		if ( ! $row || 'manual' !== $row['type'] ) {
			return false;
		}
		$amount = round( (float) $amount, ARNSMESU_Donations::decimals() );
		ARNSMESU_Donations_Totals::ensure( (int) $row['campaign_id'], (int) $row['fund_id'] );
		$result = self::attempts(
			static function () use ( $row, $amount, $actor ) {
				return self::amount_once( $row, $amount, (int) $actor );
			}
		);
		self::forget( $id );
		ARNSMESU_Donations_Totals::forget();
		return true === $result;
	}

	/**
	 * One try of a correction's transaction.
	 *
	 * @param array $row    Donation as read before.
	 * @param float $amount New amount.
	 * @param int   $actor  Manager.
	 * @return bool|null True when changed, false when there was nothing to change, null after a
	 *                   database error (the transaction was rolled back; try again).
	 */
	private static function amount_once( array $row, $amount, $actor ) {
		global $wpdb;
		$id    = (int) $row['id'];
		$table = ARNSMESU_Donations_Schema::table( 'donations' );

		self::begin();
		ARNSMESU_Donations_Donors::lock( (int) $row['donor_id'] );
		$row = self::failed() ? null : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own row, inside the transaction.
		if ( self::failed() ) {
			return self::abort();
		}
		$diff = $row ? round( $amount - (float) $row['amount'], 4 ) : 0.0;
		if ( ! $row || 0.0 === $diff || $amount <= 0 ) {
			self::rollback();
			return false;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET amount = %s, updated_by = %d, updated_gmt = %s WHERE id = %d', $table, number_format( $amount, 4, '.', '' ), $actor, gmdate( 'Y-m-d H:i:s' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own row, inside the transaction.
		if ( self::failed() ) {
			return self::abort();
		}
		if ( 'paid' === $row['status'] && ! ARNSMESU_Donations_Totals::apply( (int) $row['campaign_id'], (int) $row['fund_id'], $diff, 0, 0, 0 ) ) {
			return self::abort();
		}
		return self::finish();
	}

	/**
	 * Runs a transaction's try up to ATTEMPTS times while it ends in a database error (a deadlock
	 * the database broke by rolling the whole transaction back, a lock wait that timed out).
	 *
	 * @param callable $once One try: true, false, or null to try again.
	 * @return bool|null The last try's answer.
	 */
	public static function attempts( callable $once ) {
		$result = null;
		for ( $attempt = 1; $attempt <= self::ATTEMPTS; $attempt++ ) {
			$result = $once();
			if ( null !== $result ) {
				break;
			}
			usleep( wp_rand( 20000, 150000 ) );
		}
		return $result;
	}

	/**
	 * Whether the last statement failed. After a deadlock the database has already rolled the
	 * whole transaction back: nothing more may run, or it would run outside the transaction.
	 *
	 * @return bool
	 */
	public static function failed() {
		global $wpdb;
		return '' !== (string) $wpdb->last_error;
	}

	/**
	 * Ends a failed try: rolls back what is left and asks for another try.
	 *
	 * @return null
	 */
	public static function abort() {
		self::rollback();
		return null;
	}

	/**
	 * Commits a try; a commit that fails is a failed try.
	 *
	 * @return bool|null
	 */
	public static function finish() {
		self::commit();
		return self::failed() ? null : true;
	}

	/**
	 * Whether another paid donation of the same donor carries a mark (inside the transaction).
	 * The donor's row is held, so no other change of this donor's donations runs meanwhile: a
	 * plain read is enough (a locking read here would take gap locks across other donors' rows).
	 *
	 * @param array  $row    Donation.
	 * @param string $column counts_campaign or counts_fund.
	 * @return bool
	 */
	private static function other_mark( array $row, $column ) {
		global $wpdb;
		$column = 'counts_fund' === $column ? 'counts_fund' : 'counts_campaign';
		$fund   = 'counts_fund' === $column ? ' AND fund_id = ' . (int) $row['fund_id'] : '';
		$found  = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE donor_id = %d AND campaign_id = %d AND status = %s AND ' . $column . ' = 1 AND id <> %d' . $fund . ' LIMIT 1', ARNSMESU_Donations_Schema::table( 'donations' ), (int) $row['donor_id'], (int) $row['campaign_id'], 'paid', (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed column name and an integer; inside the transaction.
		return null !== $found;
	}

	/**
	 * Moves a donor's mark from an ending donation to another paid donation of the donor in the
	 * campaign (and fund), if there is one (inside the transaction; the donor's row is held).
	 *
	 * @param array  $row    The ending donation.
	 * @param string $column counts_campaign or counts_fund.
	 * @return bool Whether the mark moved (the donor still counts).
	 */
	private static function move_mark( array $row, $column ) {
		global $wpdb;
		$table  = ARNSMESU_Donations_Schema::table( 'donations' );
		$column = 'counts_fund' === $column ? 'counts_fund' : 'counts_campaign';
		$fund   = 'counts_fund' === $column ? ' AND fund_id = ' . (int) $row['fund_id'] : '';
		$other  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE donor_id = %d AND campaign_id = %d AND status = %s AND id <> %d' . $fund . ' ORDER BY id ASC LIMIT 1', $table, (int) $row['donor_id'], (int) $row['campaign_id'], 'paid', (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An integer; inside the transaction.
		if ( $other <= 0 ) {
			return false;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . $column . ' = 1 WHERE id = %d', $table, $other ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed column name; own row inside the transaction.
		self::forget( $other );
		return true;
	}

	/**
	 * A fresh receipt link token of a donation (the previous link stops working).
	 *
	 * @param int $id Donation.
	 * @return string Raw token.
	 */
	public static function new_token( $id ) {
		$token = wp_generate_password( 32, false );
		self::update_fields( $id, array( 'token_hash' => hash( 'sha256', $token ) ) );
		return $token;
	}

	/**
	 * The donation a receipt link opens.
	 *
	 * @param int    $id    Donation.
	 * @param string $token Raw token.
	 * @return array|null
	 */
	public static function find_by_token( $id, $token ) {
		if ( ! is_string( $token ) || 1 !== preg_match( '/^[A-Za-z0-9]{32}$/D', $token ) ) {
			return null;
		}
		$row = self::get( $id, true );
		if ( ! $row || '' === (string) $row['token_hash'] || ! hash_equals( (string) $row['token_hash'], hash( 'sha256', $token ) ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * The name of a status for people.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'pending'   => __( 'Waiting for payment', 'arn-smart-site-utilities-for-elementor' ),
			'paid'      => __( 'Paid', 'arn-smart-site-utilities-for-elementor' ),
			'failed'    => __( 'Payment failed', 'arn-smart-site-utilities-for-elementor' ),
			'cancelled' => __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ),
			'refunded'  => __( 'Refunded', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * The name of a payment method for people.
	 *
	 * @param string $method Method.
	 * @return string
	 */
	public static function method_label( $method ) {
		$labels = array(
			'woocommerce' => __( 'Online payment', 'arn-smart-site-utilities-for-elementor' ),
			'bank'        => __( 'Bank transfer', 'arn-smart-site-utilities-for-elementor' ),
			'cash'        => __( 'Cash', 'arn-smart-site-utilities-for-elementor' ),
			'cheque'      => __( 'Cheque', 'arn-smart-site-utilities-for-elementor' ),
			'other'       => __( 'Other', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $labels[ $method ] ) ? $labels[ $method ] : (string) $method;
	}
}
