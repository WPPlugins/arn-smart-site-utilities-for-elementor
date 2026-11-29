<?php
/**
 * Bookings: the price of a stay or a rental, night by night or day by day
 * (konaklama-d/PLAN.md d3 and section 9, decision 1).
 *
 * This plugin prices a unit with two rules of the shared rates table
 * (arnvx_bk_rates): its base price (every night or day) and its weekend price
 * (the weekend days only: for a night unit the nights that start on Friday and
 * Saturday, for a day unit Saturday and Sunday). They are ordinary rate rows of
 * the unit (service_id 0, no dates, every stay length, no person prices), so
 * ARN Smart Vendix prices them the same way after a move.
 *
 * A night takes the rule that covers it as ARN Smart Vendix chooses between
 * such rules: a rule of the unit and its plan over a rule of one of them, a
 * rule of some weekdays over the base, then the higher priority, then the older
 * rule. A night no rule covers costs its plan's price (services.price). Rules
 * with dates, stay lengths, person prices or changeover days (seasons, weekly
 * prices, price per guest: ARN Smart Vendix's) are left out here, so a site
 * that comes back from Vendix keeps its base and weekend prices.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Rates {

	/** The longest stay or rental, in nights or days. */
	const MAX_NIGHTS = 365;

	/**
	 * The weekend of a unit (decision 9.1): the nights that start on Friday and
	 * Saturday, the rental days Saturday and Sunday. The filter
	 * arnsmesu_bookings_weekend_days changes them.
	 *
	 * @param string $unit night or day.
	 * @return int[] ISO weekdays (1 Monday … 7 Sunday).
	 */
	public static function weekend_days( $unit ) {
		$days  = 'night' === $unit ? array( 5, 6 ) : array( 6, 7 );
		$given = apply_filters( 'arnsmesu_bookings_weekend_days', $days, $unit );
		$clean = self::weekday_list( is_array( $given ) ? $given : $days );
		return $clean ? $clean : $days;
	}

	/* Reading ------------------------------------------------------------------- */

	/**
	 * Active rules this plugin prices with that may apply to some units and plans, in one query.
	 *
	 * @param int[] $resource_ids Units.
	 * @param int[] $service_ids  Plans.
	 * @return array[] Rule rows.
	 */
	public static function rules( array $resource_ids, array $service_ids ) {
		global $wpdb;
		$resources = array_merge( array( 0 ), array_values( array_filter( array_map( 'absint', $resource_ids ) ) ) );
		$services  = array_merge( array( 0 ), array_values( array_filter( array_map( 'absint', $service_ids ) ) ) );
		$r_marks   = implode( ',', array_fill( 0, count( $resources ), '%d' ) );
		$s_marks   = implode( ',', array_fill( 0, count( $services ), '%d' ) );
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; prices are read fresh.
			$wpdb->prepare(
				"SELECT * FROM %i WHERE status = %s AND resource_id IN ( {$r_marks} ) AND service_id IN ( {$s_marks} )
				AND date_from IS NULL AND date_to IS NULL AND min_nights = 0 AND max_nights = 0 AND adult_price = 0 AND child_price = 0 AND changeover_days = ''
				ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge( array( ARNSMESU_Bookings_Schema::table( 'rates' ), 'active' ), $resources, $services )
			),
			ARRAY_A
		);
	}

	/**
	 * A unit's base and weekend price as its screen shows them: its own rules
	 * (service_id 0) this plugin prices with, the oldest of each.
	 *
	 * @param int $resource_id Unit.
	 * @return array base and weekend (float, null: none), base_id and weekend_id (0: none).
	 */
	public static function prices( $resource_id ) {
		$prices = array(
			'base'       => null,
			'weekend'    => null,
			'base_id'    => 0,
			'weekend_id' => 0,
		);
		foreach ( self::rules( array( (int) $resource_id ), array() ) as $rule ) {
			if ( (int) $rule['resource_id'] !== (int) $resource_id || 0 !== (int) $rule['service_id'] ) {
				continue;
			}
			$part = '' === (string) $rule['weekdays'] ? 'base' : 'weekend';
			if ( 0 === $prices[ $part . '_id' ] ) {
				$prices[ $part ]         = round( (float) $rule['price'], 4 );
				$prices[ $part . '_id' ] = (int) $rule['id'];
			}
		}
		return $prices;
	}

	/**
	 * One rule.
	 *
	 * @param int $id Rule.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'rates' ), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $row ? $row : null;
	}

	/* Saving -------------------------------------------------------------------- */

	/**
	 * Saves a unit's base and weekend price (the stays screen). An empty price
	 * removes its rule: without a base the plan's price applies, without a
	 * weekend price the base covers the weekend too. A booking keeps the price it
	 * was made with (attendees.price_lines).
	 *
	 * @param int    $resource_id Unit.
	 * @param mixed  $base        Price of a night or day ('' or null: none).
	 * @param mixed  $weekend     Price of a weekend night or day ('' or null: none).
	 * @param string $unit        night or day: which days are the weekend (weekend_days()).
	 * @return true|WP_Error arnsmesu_bk_missing, arnsmesu_bk_rate_price.
	 */
	public static function save_prices( $resource_id, $base, $weekend, $unit = 'night' ) {
		global $wpdb;
		if ( null === ARNSMESU_Bookings_Catalog::resource( (int) $resource_id ) ) {
			return new WP_Error( 'arnsmesu_bk_missing', __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$values = array();
		foreach ( array( 'base' => $base, 'weekend' => $weekend ) as $part => $raw ) {
			$text = is_scalar( $raw ) ? trim( (string) $raw ) : '';
			if ( '' !== $text && ( ! is_numeric( $text ) || (float) $text < 0 ) ) {
				return new WP_Error( 'arnsmesu_bk_rate_price', __( 'Enter the prices as amounts of zero or more, or leave them empty.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$values[ $part ] = '' === $text ? null : round( (float) $text, 4 );
		}

		$table = ARNSMESU_Bookings_Schema::table( 'rates' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$saved = self::prices( (int) $resource_id );
		$rows  = array(
			'base'    => array(
				'name'     => __( 'Base price', 'arn-smart-site-utilities-for-elementor' ),
				'weekdays' => '',
			),
			'weekend' => array(
				'name'     => __( 'Weekend price', 'arn-smart-site-utilities-for-elementor' ),
				'weekdays' => implode( ',', self::weekend_days( 'day' === $unit ? 'day' : 'night' ) ),
			),
		);
		foreach ( $rows as $part => $row ) {
			$id = $saved[ $part . '_id' ];
			if ( null === $values[ $part ] ) {
				if ( $id ) {
					$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				}
				continue;
			}
			$fields = array(
				'price'       => $values[ $part ],
				'weekdays'    => $row['weekdays'],
				'updated_gmt' => $now,
			);
			if ( $id ) {
				$wpdb->update( $table, $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				continue;
			}
			$fields['resource_id'] = (int) $resource_id;
			$fields['name']        = $row['name'];
			$fields['status']      = 'active';
			$fields['created_gmt'] = $now;
			if ( false === $wpdb->insert( $table, $fields ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				return new WP_Error( 'arnsmesu_bk_write', __( 'The entry could not be saved.', 'arn-smart-site-utilities-for-elementor' ) );
			}
		}
		return true;
	}

	/**
	 * Deletes a rule.
	 *
	 * @param int $id Rule.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( ARNSMESU_Bookings_Schema::table( 'rates' ), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/* Price --------------------------------------------------------------------- */

	/**
	 * The price of a stay, night by night (or day by day), in the shape of ARN
	 * Smart Vendix's quote (extras and fees are Vendix's and stay empty here).
	 *
	 * @param array      $service  Service row (the plan).
	 * @param array      $resource Resource row (the unit).
	 * @param array      $range    ARNSMESU_Bookings_Stay_Availability::range(): unit, dates, count.
	 * @param int        $adults   Adults (the shape of Vendix's quote; no person prices here).
	 * @param int        $children Children.
	 * @param array|null $rules    Rule rows already read (rules()); null reads them.
	 * @return array {
	 *     @type string   $unit         night or day.
	 *     @type int      $count        Nights or days.
	 *     @type array[]  $lines        One per night or day: date (Y-m-d), rule (id, 0: the plan's price),
	 *                                  name, base, adults and children (0 here) and amount.
	 *     @type float    $subtotal     Sum of the lines.
	 *     @type array[]  $extras       Empty.
	 *     @type float    $extras_total 0.
	 *     @type array[]  $fees         Empty.
	 *     @type float    $fees_total   0.
	 *     @type float    $total        The subtotal.
	 *     @type int      $min          Shortest stay (0: none).
	 *     @type int      $max          Longest stay (0: no limit but MAX_NIGHTS).
	 *     @type int[]    $changeover   Empty (any day).
	 *     @type string[] $violations   Empty (no stay length rules here).
	 * }
	 */
	public static function quote( array $service, array $resource, array $range, $adults = 1, $children = 0, $rules = null ) {
		if ( null === $rules ) {
			$rules = self::rules( array( (int) $resource['id'] ), array( (int) $service['id'] ) );
		}
		$lines    = array();
		$subtotal = 0.0;
		foreach ( $range['dates'] as $date ) {
			$line      = self::line( self::best( $rules, $service, $resource, $date ), $service, $date );
			$lines[]   = $line;
			$subtotal += $line['amount'];
		}
		$subtotal = round( $subtotal, 4 );
		return array(
			'unit'         => (string) $range['unit'],
			'count'        => (int) $range['count'],
			'lines'        => $lines,
			'subtotal'     => $subtotal,
			'extras'       => array(),
			'extras_total' => 0.0,
			'fees'         => array(),
			'fees_total'   => 0.0,
			'total'        => $subtotal,
			'min'          => 0,
			'max'          => 0,
			'changeover'   => array(),
			'violations'   => array(),
		);
	}

	/**
	 * The price of one night (or day): the calendar's price of each date.
	 *
	 * @param array  $service  Service row.
	 * @param array  $resource Resource row.
	 * @param string $unit     night or day (the shape of Vendix's call; the rules decide).
	 * @param string $date     Y-m-d.
	 * @param array  $rules    Rule rows (rules()).
	 * @param int    $adults   Adults.
	 * @param int    $children Children.
	 * @return float
	 */
	public static function date_price( array $service, array $resource, $unit, $date, array $rules, $adults = 1, $children = 0 ) {
		return self::line( self::best( $rules, $service, $resource, $date ), $service, $date )['amount'];
	}

	/* Rule choice --------------------------------------------------------------- */

	/**
	 * The most specific rule that covers a night (null: none, the plan's price).
	 *
	 * @param array[] $rules    Rule rows.
	 * @param array   $service  Service row.
	 * @param array   $resource Resource row.
	 * @param string  $date     Y-m-d.
	 * @return array|null
	 */
	private static function best( array $rules, array $service, array $resource, $date ) {
		$best = null;
		$rank = null;
		foreach ( $rules as $rule ) {
			if ( ! self::covers( $rule, $service, $resource, $date ) ) {
				continue;
			}
			$mine = self::rank( $rule );
			if ( null === $rank || $mine > $rank ) {
				$best = $rule;
				$rank = $mine;
			}
		}
		return $best;
	}

	/**
	 * Whether a rule covers a night: active, of this unit or plan (or of every
	 * one), on this weekday; a rule this plugin does not price with never does.
	 *
	 * @param array  $rule     Rule row.
	 * @param array  $service  Service row.
	 * @param array  $resource Resource row.
	 * @param string $date     Y-m-d.
	 * @return bool
	 */
	private static function covers( array $rule, array $service, array $resource, $date ) {
		if ( 'active' !== $rule['status'] || null !== $rule['date_from'] || (int) $rule['min_nights'] || (int) $rule['max_nights'] || (float) $rule['adult_price'] || (float) $rule['child_price'] || '' !== (string) $rule['changeover_days'] ) {
			return false;
		}
		if ( ( (int) $rule['resource_id'] && (int) $rule['resource_id'] !== (int) $resource['id'] ) || ( (int) $rule['service_id'] && (int) $rule['service_id'] !== (int) $service['id'] ) ) {
			return false;
		}
		$days = self::weekday_list( $rule['weekdays'] );
		return ! $days || in_array( self::weekday( $date ), $days, true );
	}

	/**
	 * How specific a rule is; a larger list wins (compared element by element).
	 *
	 * @param array $rule Rule row.
	 * @return int[] weekday limit, owner, priority, age.
	 */
	private static function rank( array $rule ) {
		return array(
			'' !== (string) $rule['weekdays'] ? 1 : 0,
			( (int) $rule['resource_id'] ? 1 : 0 ) + ( (int) $rule['service_id'] ? 1 : 0 ),
			(int) $rule['priority'],
			-(int) $rule['id'],
		);
	}

	/**
	 * The price line of a night.
	 *
	 * @param array|null $rule    Rule row (null: the plan's price).
	 * @param array      $service Service row.
	 * @param string     $date    Y-m-d.
	 * @return array date, rule, name, base, adults, children, amount.
	 */
	private static function line( $rule, array $service, $date ) {
		$base = round( (float) ( null === $rule ? $service['price'] : $rule['price'] ), 4 );
		return array(
			'date'     => $date,
			'rule'     => null === $rule ? 0 : (int) $rule['id'],
			'name'     => null === $rule ? '' : (string) $rule['name'],
			'base'     => $base,
			'adults'   => 0.0,
			'children' => 0.0,
			'amount'   => $base,
		);
	}

	/* Helpers ------------------------------------------------------------------- */

	/**
	 * ISO weekday of a date.
	 *
	 * @param string $date Y-m-d.
	 * @return int 1 Monday … 7 Sunday.
	 */
	private static function weekday( $date ) {
		return (int) gmdate( 'N', (int) strtotime( $date . ' 00:00:00 UTC' ) );
	}

	/**
	 * Weekdays from a stored "5,6" or a list, sorted and unique.
	 *
	 * @param mixed $value Text or list.
	 * @return int[]
	 */
	private static function weekday_list( $value ) {
		$parts = is_array( $value ) ? $value : preg_split( '/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY );
		$days  = array();
		foreach ( (array) $parts as $part ) {
			$day = is_scalar( $part ) ? (int) $part : 0;
			if ( $day >= 1 && $day <= 7 ) {
				$days[ $day ] = $day;
			}
		}
		ksort( $days );
		return array_values( $days );
	}
}
