<?php
/**
 * Donations: the totals of the campaigns (arnvx_don_totals; bilet-e/ONERI.md K21, K25).
 *
 * One row per campaign and fund (fund 0: the whole campaign; this plugin gives no funds, but the
 * rows of ARN Smart Vendix's funds are kept true by the same statements) with the amount raised
 * (the gifts only, never a covered fee), the number of paid donations and the number of donors.
 * The rows are real data only: there is no "starting amount" to type and no number to set by
 * hand. The progress bar and the "Raised" column read them and nothing else.
 *
 * They change only with a payment, a donation recorded by hand, a refund or a cancellation, each
 * one atomic statement (apply(): an UPDATE with the differences of the row ensure() made before
 * the transaction) inside the transaction of ARNSMESU_Donations_Ledger that changed the donation.
 * A donor counts once per campaign (and once per fund): on their first paid donation there, and
 * no longer when the last one is refunded (the ledger keeps the mark on one paid donation of the
 * donor, counts_campaign and counts_fund).
 *
 * rebuild() counts a campaign again from its donations (the "Recalculate" tool of the Donations
 * screen, and after an import): it takes the campaign's donation rows first, in the same order
 * as a payment does, so a payment at that moment waits and is counted once.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Totals {

	/** @var array[] Totals read in this request, "campaign:fund" => row. */
	private static $rows = array();

	/**
	 * The totals of a campaign, or of one of its funds.
	 *
	 * @param int $campaign_id Campaign (original).
	 * @param int $fund_id     Fund (original); 0 for the whole campaign.
	 * @return array raised (float), donations (int), donors (int), updated_gmt.
	 */
	public static function get( $campaign_id, $fund_id = 0 ) {
		global $wpdb;
		$key = (int) $campaign_id . ':' . (int) $fund_id;
		if ( ! array_key_exists( $key, self::$rows ) ) {
			$row = ARNSMESU_Donations_Schema::ready() && (int) $campaign_id > 0
				? $wpdb->get_row( $wpdb->prepare( 'SELECT raised, donations, donors, updated_gmt FROM %i WHERE campaign_id = %d AND fund_id = %d', ARNSMESU_Donations_Schema::table( 'totals' ), (int) $campaign_id, (int) $fund_id ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; cached for the request.
				: null;
			self::$rows[ $key ] = array(
				'raised'      => $row ? max( 0.0, (float) $row['raised'] ) : 0.0,
				'donations'   => $row ? max( 0, (int) $row['donations'] ) : 0,
				'donors'      => $row ? max( 0, (int) $row['donors'] ) : 0,
				'updated_gmt' => $row ? (string) $row['updated_gmt'] : '',
			);
		}
		return self::$rows[ $key ];
	}

	/**
	 * The share of the goal reached, in whole percent (above 100 when the goal is passed).
	 *
	 * @param float $raised Amount raised.
	 * @param float $goal   Goal (0: none).
	 * @return int|null Null without a goal.
	 */
	public static function percent( $raised, $goal ) {
		if ( (float) $goal <= 0 ) {
			return null;
		}
		return (int) floor( max( 0.0, (float) $raised ) * 100 / (float) $goal );
	}

	/**
	 * Adds differences to the totals of a campaign and of a fund (inside the ledger's transaction).
	 *
	 * @param int   $campaign_id Campaign (original).
	 * @param int   $fund_id     Fund (original); 0 for none.
	 * @param float $raised      Amount difference.
	 * @param int   $donations   Donations difference.
	 * @param int   $donors      Campaign donors difference.
	 * @param int   $fund_donors Fund donors difference.
	 * @return bool Whether the statements ran.
	 */
	public static function apply( $campaign_id, $fund_id, $raised, $donations, $donors, $fund_donors ) {
		$done = self::add( (int) $campaign_id, 0, (float) $raised, (int) $donations, (int) $donors );
		if ( (int) $fund_id > 0 ) {
			$done = self::add( (int) $campaign_id, (int) $fund_id, (float) $raised, (int) $donations, (int) $fund_donors ) && $done;
		}
		self::forget();
		return $done;
	}

	/**
	 * Makes the totals rows of a campaign and fund when they are missing, before a transaction
	 * changes them (outside it): inside the transaction only existing rows are updated, so two
	 * first donations of a campaign never meet on the gap of a new row.
	 *
	 * @param int $campaign_id Campaign (original).
	 * @param int $fund_id     Fund (original); 0 for none.
	 * @return void
	 */
	public static function ensure( $campaign_id, $fund_id ) {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		foreach ( array_unique( array( 0, max( 0, (int) $fund_id ) ) ) as $fund ) {
			$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (campaign_id, fund_id, raised, donations, donors, updated_gmt) VALUES (%d, %d, 0, 0, 0, %s)', ARNSMESU_Donations_Schema::table( 'totals' ), (int) $campaign_id, $fund, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
	}

	/**
	 * One atomic change of one totals row: an UPDATE of the row ensure() made, or, when a
	 * recount removed it meanwhile, the row with the differences.
	 *
	 * @param int   $campaign_id Campaign.
	 * @param int   $fund_id     Fund (0: the campaign).
	 * @param float $raised      Amount difference.
	 * @param int   $donations   Donations difference.
	 * @param int   $donors      Donors difference.
	 * @return bool Whether the statement ran without a database error.
	 */
	private static function add( $campaign_id, $fund_id, $raised, $donations, $donors ) {
		global $wpdb;
		$table   = ARNSMESU_Donations_Schema::table( 'totals' );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$amount  = number_format( $raised, 4, '.', '' );
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET raised = raised + %s, donations = donations + %d, donors = donors + %d, updated_gmt = %s WHERE campaign_id = %d AND fund_id = %d', $table, $amount, $donations, $donors, $now, $campaign_id, $fund_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One atomic counter change of own table.
		if ( false === $changed || '' !== (string) $wpdb->last_error ) {
			return false;
		}
		if ( 0 === (int) $changed ) {
			$changed = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (campaign_id, fund_id, raised, donations, donors, updated_gmt) VALUES (%d, %d, %s, %d, %d, %s) ON DUPLICATE KEY UPDATE raised = raised + %s, donations = donations + %d, donors = donors + %d, updated_gmt = %s', $table, $campaign_id, $fund_id, $amount, $donations, $donors, $now, $amount, $donations, $donors, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		}
		return false !== $changed && '' === (string) $wpdb->last_error;
	}

	/**
	 * Counts a campaign again from its donations: the donor marks (one paid donation per donor
	 * and campaign, and per donor and fund) and its totals rows.
	 *
	 * @param int $campaign_id Campaign (original).
	 * @return bool Whether it was counted.
	 */
	public static function rebuild( $campaign_id ) {
		global $wpdb;
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 || ! ARNSMESU_Donations_Schema::upgrade() ) {
			return false;
		}
		$donations = ARNSMESU_Donations_Schema::table( 'donations' );
		$totals    = ARNSMESU_Donations_Schema::table( 'totals' );
		$now       = gmdate( 'Y-m-d H:i:s' );

		$counted = ARNSMESU_Donations_Ledger::attempts(
			static function () use ( $wpdb, $donations, $totals, $campaign_id, $now ) {
				ARNSMESU_Donations_Ledger::begin();
				// The campaign's donations first, as a payment takes its donation row first: no deadlock, no double count.
				$wpdb->query( $wpdb->prepare( 'SELECT id FROM %i WHERE campaign_id = %d FOR UPDATE', $donations, $campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Row locks of own table.
				if ( ARNSMESU_Donations_Ledger::failed() ) {
					return ARNSMESU_Donations_Ledger::abort();
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET counts_campaign = 0, counts_fund = 0 WHERE campaign_id = %d', $donations, $campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				if ( ARNSMESU_Donations_Ledger::failed() ) {
					return ARNSMESU_Donations_Ledger::abort();
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE %i AS d INNER JOIN ( SELECT MIN(id) AS id FROM %i WHERE campaign_id = %d AND status = %s GROUP BY donor_id ) AS m ON d.id = m.id SET d.counts_campaign = 1', $donations, $donations, $campaign_id, 'paid' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				if ( ARNSMESU_Donations_Ledger::failed() ) {
					return ARNSMESU_Donations_Ledger::abort();
				}
				$wpdb->query( $wpdb->prepare( 'UPDATE %i AS d INNER JOIN ( SELECT MIN(id) AS id FROM %i WHERE campaign_id = %d AND status = %s AND fund_id > 0 GROUP BY donor_id, fund_id ) AS m ON d.id = m.id SET d.counts_fund = 1', $donations, $donations, $campaign_id, 'paid' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				if ( ARNSMESU_Donations_Ledger::failed() ) {
					return ARNSMESU_Donations_Ledger::abort();
				}
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE campaign_id = %d', $totals, $campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				if ( ARNSMESU_Donations_Ledger::failed() ) {
					return ARNSMESU_Donations_Ledger::abort();
				}
				$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (campaign_id, fund_id, raised, donations, donors, updated_gmt) SELECT %d, 0, COALESCE(SUM(amount), 0), COUNT(*), COALESCE(SUM(counts_campaign), 0), %s FROM %i WHERE campaign_id = %d AND status = %s', $totals, $campaign_id, $now, $donations, $campaign_id, 'paid' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				if ( ARNSMESU_Donations_Ledger::failed() ) {
					return ARNSMESU_Donations_Ledger::abort();
				}
				$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (campaign_id, fund_id, raised, donations, donors, updated_gmt) SELECT %d, fund_id, SUM(amount), COUNT(*), SUM(counts_fund), %s FROM %i WHERE campaign_id = %d AND status = %s AND fund_id > 0 GROUP BY fund_id', $totals, $campaign_id, $now, $donations, $campaign_id, 'paid' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				if ( ARNSMESU_Donations_Ledger::failed() ) {
					return ARNSMESU_Donations_Ledger::abort();
				}
				return ARNSMESU_Donations_Ledger::finish();
			}
		);

		self::forget();
		return true === $counted;
	}

	/**
	 * Counts every campaign that has donations or totals again.
	 *
	 * @return int Campaigns counted.
	 */
	public static function rebuild_all() {
		global $wpdb;
		if ( ! ARNSMESU_Donations_Schema::upgrade() ) {
			return 0;
		}
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT campaign_id FROM %i UNION SELECT campaign_id FROM %i LIMIT 1000', ARNSMESU_Donations_Schema::table( 'donations' ), ARNSMESU_Donations_Schema::table( 'totals' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; the admin tool.
		$count = 0;
		foreach ( array_map( 'intval', (array) $ids ) as $campaign_id ) {
			if ( $campaign_id > 0 && self::rebuild( $campaign_id ) ) {
				$count++;
			}
		}
		return $count;
	}

	/**
	 * Forgets this request's copies of the totals.
	 *
	 * @return void
	 */
	public static function forget() {
		self::$rows = array();
	}
}
