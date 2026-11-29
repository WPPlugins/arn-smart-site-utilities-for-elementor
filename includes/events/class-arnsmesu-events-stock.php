<?php
/**
 * Events: places per date and ticket type (arnvx_tk_stock; bilet-e/ONERI.md K5).
 *
 * A date has a row for its whole pool (type_key '') and one per ticket type: cap is the
 * number of places (NULL for no limit), taken the places sold and held. Places are taken
 * with one conditional UPDATE per row ("taken = taken + n" only while the cap allows it):
 * first the pool, then each type; when a later row has no room, the rows this request
 * took are given back in the same request (the pattern of the bookings engine's join()),
 * so of two buyers of the last place exactly one gets it and nothing is sold twice. No
 * transaction is opened: the payment events run inside WooCommerce's own requests.
 * Giving places back never goes below 0. A hold that runs out and a pending order that is
 * cancelled give their places back in the same statement that changes the order's status
 * (ARNSMESU_Events_Orders::move()), so a payment never finds such an order let go while its
 * places are still counted.
 *
 * Rows are written from the event's fields whenever the event is saved (sync()); a type
 * taken off the event keeps its row with its sold places.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Stock {

	/** Key of the pool row. */
	const POOL = '';

	/**
	 * Writes the caps of a date from its event: the pool and every ticket type. Places
	 * already taken stay.
	 *
	 * @param int $occurrence_id Date.
	 * @param int $post_id       Event post.
	 * @return void
	 */
	public static function sync( $occurrence_id, $post_id ) {
		$caps = array( self::POOL => ARNSMESU_Events_Post_Types::capacity( $post_id ) );
		foreach ( ARNSMESU_Events_Post_Types::stored_types( ARNSMESU_Events_Post_Types::original_id( $post_id ) ) as $key => $type ) {
			$caps[ $key ] = $type['cap'];
		}
		foreach ( $caps as $key => $cap ) {
			self::write_cap( $occurrence_id, $key, $cap );
		}
	}

	/**
	 * Takes places of a date: the pool by the total, each type by its count. All or nothing.
	 *
	 * @param int   $occurrence_id Date.
	 * @param int[] $counts        Type key => places (more than 0).
	 * @return bool Whether every place was taken.
	 */
	public static function take( $occurrence_id, array $counts ) {
		$counts = self::clean_counts( $counts );
		if ( ! $counts ) {
			return false;
		}
		$occurrence_id = (int) $occurrence_id;
		self::ensure_rows( $occurrence_id, array_keys( $counts ) );

		$taken = array();
		if ( ! self::take_row( $occurrence_id, self::POOL, array_sum( $counts ) ) ) {
			return false;
		}
		$taken[ self::POOL ] = array_sum( $counts );
		foreach ( $counts as $key => $count ) {
			if ( ! self::take_row( $occurrence_id, $key, $count ) ) {
				foreach ( $taken as $back_key => $back_count ) {
					self::give_row( $occurrence_id, $back_key, $back_count );
				}
				return false;
			}
			$taken[ $key ] = $count;
		}
		return true;
	}

	/**
	 * Gives places of a date back: the pool by the total, each type by its count.
	 *
	 * @param int   $occurrence_id Date.
	 * @param int[] $counts        Type key => places.
	 * @return void
	 */
	public static function give_back( $occurrence_id, array $counts ) {
		foreach ( self::amounts( $counts ) as $key => $count ) {
			self::give_row( (int) $occurrence_id, $key, $count );
		}
	}

	/**
	 * The places a count list takes or gives back per row: the pool by the total, each type by
	 * its count. An order's status change gives them back in its own statement with these
	 * (ARNSMESU_Events_Orders::move()).
	 *
	 * @param int[] $counts Type key => places.
	 * @return int[] Row key ('' for the pool) => places; empty when nothing is counted.
	 */
	public static function amounts( array $counts ) {
		$counts = self::clean_counts( $counts );
		if ( ! $counts ) {
			return array();
		}
		return array( self::POOL => array_sum( $counts ) ) + $counts;
	}

	/**
	 * The rows of a date.
	 *
	 * @param int $occurrence_id Date.
	 * @return array[] Type key => row (cap null for no limit, taken).
	 */
	public static function rows( $occurrence_id ) {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::ready() ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT type_key, cap, taken FROM %i WHERE occurrence_id = %d', ARNSMESU_Events_Schema::table( 'stock' ), (int) $occurrence_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; counts change with every sale.
		$by   = array();
		foreach ( (array) $rows as $row ) {
			$by[ (string) $row['type_key'] ] = array(
				'cap'   => null === $row['cap'] ? null : (int) $row['cap'],
				'taken' => (int) $row['taken'],
			);
		}
		return $by;
	}

	/**
	 * Places left of a type on a date: the smaller of its own and the pool's.
	 *
	 * @param array[] $rows rows() result.
	 * @param string  $key  Type key.
	 * @return int|null Null for no limit.
	 */
	public static function left( array $rows, $key ) {
		$pool = self::room( $rows, self::POOL );
		$own  = self::room( $rows, (string) $key );
		if ( null === $pool || null === $own ) {
			return null === $pool ? $own : $pool;
		}
		return min( $pool, $own );
	}

	/**
	 * Whether a date is sold out: the pool is full, or every given type is (held places count).
	 *
	 * @param array[] $rows  rows() result.
	 * @param array[] $types Ticket types on sale (key => type).
	 * @return bool
	 */
	public static function sold_out( array $rows, array $types ) {
		if ( 0 === self::room( $rows, self::POOL ) ) {
			return true;
		}
		if ( ! $types ) {
			return false;
		}
		foreach ( array_keys( $types ) as $key ) {
			if ( 0 !== self::left( $rows, $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Places left in one row.
	 *
	 * @param array[] $rows rows() result.
	 * @param string  $key  Row key.
	 * @return int|null Null for no limit or no row.
	 */
	private static function room( array $rows, $key ) {
		if ( ! isset( $rows[ $key ] ) || null === $rows[ $key ]['cap'] ) {
			return null;
		}
		return max( 0, $rows[ $key ]['cap'] - $rows[ $key ]['taken'] );
	}

	/**
	 * Writes a missing row of a requested type from its event (a type added since the last save).
	 *
	 * @param int      $occurrence_id Date.
	 * @param string[] $keys          Type keys.
	 * @return void
	 */
	private static function ensure_rows( $occurrence_id, array $keys ) {
		$rows    = self::rows( $occurrence_id );
		$missing = ! isset( $rows[ self::POOL ] );
		foreach ( $keys as $key ) {
			$missing = $missing || ! isset( $rows[ $key ] );
		}
		if ( $missing ) {
			$date = ARNSMESU_Events_Occurrences::get( $occurrence_id );
			if ( $date ) {
				self::sync( $occurrence_id, (int) $date['event_id'] );
			}
		}
	}

	/**
	 * Takes places of one row with one conditional UPDATE.
	 *
	 * @param int    $occurrence_id Date.
	 * @param string $key           Type key ('' for the pool).
	 * @param int    $count         Places.
	 * @return bool Whether the row had room.
	 */
	private static function take_row( $occurrence_id, $key, $count ) {
		global $wpdb;
		return 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET taken = taken + %d, updated_gmt = %s WHERE occurrence_id = %d AND type_key = %s AND ( cap IS NULL OR taken + %d <= cap )', ARNSMESU_Events_Schema::table( 'stock' ), (int) $count, gmdate( 'Y-m-d H:i:s' ), (int) $occurrence_id, (string) $key, (int) $count ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic place count.
	}

	/**
	 * Gives places of one row back, never below 0.
	 *
	 * @param int    $occurrence_id Date.
	 * @param string $key           Type key.
	 * @param int    $count         Places.
	 * @return void
	 */
	private static function give_row( $occurrence_id, $key, $count ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET taken = IF( taken > %d, taken - %d, 0 ), updated_gmt = %s WHERE occurrence_id = %d AND type_key = %s', ARNSMESU_Events_Schema::table( 'stock' ), (int) $count, (int) $count, gmdate( 'Y-m-d H:i:s' ), (int) $occurrence_id, (string) $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic place count.
	}

	/**
	 * Writes the cap of one row; a new row starts with nothing taken.
	 *
	 * @param int      $occurrence_id Date.
	 * @param string   $key           Type key.
	 * @param int|null $cap           Places, null for no limit.
	 * @return void
	 */
	private static function write_cap( $occurrence_id, $key, $cap ) {
		global $wpdb;
		$table = ARNSMESU_Events_Schema::table( 'stock' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		if ( null === $cap ) {
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( occurrence_id, type_key, cap, taken, updated_gmt ) VALUES ( %d, %s, NULL, 0, %s ) ON DUPLICATE KEY UPDATE cap = NULL, updated_gmt = VALUES( updated_gmt )', $table, (int) $occurrence_id, (string) $key, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return;
		}
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( occurrence_id, type_key, cap, taken, updated_gmt ) VALUES ( %d, %s, %d, 0, %s ) ON DUPLICATE KEY UPDATE cap = VALUES( cap ), updated_gmt = VALUES( updated_gmt )', $table, (int) $occurrence_id, (string) $key, (int) $cap, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Counts as whole numbers above 0 under keys of 1-64 characters.
	 *
	 * @param array $counts Type key => places.
	 * @return int[]
	 */
	private static function clean_counts( array $counts ) {
		$clean = array();
		foreach ( $counts as $key => $count ) {
			$key   = (string) $key;
			$count = (int) $count;
			if ( '' !== $key && strlen( $key ) <= 64 && $count > 0 ) {
				$clean[ $key ] = $count;
			}
		}
		return $clean;
	}
}
