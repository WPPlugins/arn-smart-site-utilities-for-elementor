<?php
/** Exact checkout answer cleanup, including HPOS backups when WooCommerce is inactive. */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only the declared order-field keys are eligible. Called by the full-cleanup module dispatcher.
 * Direct SQL is necessary for inactive WooCommerce and both authoritative/backup stores; it never
 * deletes an order, its totals, its items, or a customer profile. Each page uses at most 100 rows.
 *
 * @param array $keys Exact keys from an uninstall-list.php order_meta group.
 */
function arnsmesu_uninstall_order_meta( array $keys ) {
	global $wpdb;

	$keys = array_filter( $keys, static function ( $key ) {
		return is_string( $key ) && 1 === preg_match( '#^_wc_other/arnsmesu/cx-extra[1-3]$#D', $key );
	} );
	if ( ! $keys ) {
		return;
	}
	$stores = array(
		array( 'table' => $wpdb->postmeta, 'id' => 'meta_id', 'order' => 'post_id', 'posts' => true ),
	);
	$hpos = $wpdb->prefix . 'wc_orders_meta';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall table discovery, including inactive WooCommerce.
	if ( $hpos === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos ) ) ) ) {
		$stores[] = array( 'table' => $hpos, 'id' => 'id', 'order' => 'order_id', 'posts' => false );
	}
	$changed = false;
	foreach ( $stores as $store ) {
		foreach ( array_unique( $keys ) as $key ) {
			$last = 0;
			do {
				if ( $store['posts'] ) {
					// Keep ordinary post metadata; remove orphaned owned order answers too.
					$sql = $wpdb->prepare(
						"SELECT m.meta_id AS meta_id, m.post_id AS order_id FROM %i m LEFT JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND BINARY m.meta_key = %s AND m.meta_id > %d AND (p.ID IS NULL OR BINARY p.post_type IN ('shop_order', 'shop_order_refund', 'shop_order_placehold')) ORDER BY m.meta_id ASC LIMIT 100",
						$store['table'], $wpdb->posts, $key, $key, $last
					);
				} else {
					$sql = $wpdb->prepare(
						'SELECT id AS meta_id, order_id FROM %i WHERE meta_key = %s AND BINARY meta_key = %s AND id > %d ORDER BY id ASC LIMIT 100',
						$store['table'], $key, $key, $last
					);
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above; exact owned key, bounded cursor, no wildcard deletion.
				$rows = $wpdb->get_results( $sql );
				foreach ( (array) $rows as $row ) {
					$last = (int) $row->meta_id;
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Recheck the exact key at deletion so a concurrently repurposed row is preserved.
					$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE %i = %d AND %i = %d AND BINARY meta_key = %s', $store['table'], $store['id'], $last, $store['order'], (int) $row->order_id, $key ) );
					if ( $deleted ) {
						$changed = true;
						wp_cache_delete( (int) $row->order_id, 'post_meta' );
					}
				}
			} while ( is_array( $rows ) && 100 === count( $rows ) );
		}
	}
	if ( $changed ) {
		foreach ( array( 'orders', 'order_objects', 'orders_data', 'orders_meta' ) as $group ) {
			if ( class_exists( 'WC_Cache_Helper' ) ) {
				WC_Cache_Helper::invalidate_cache_group( $group );
			} else {
				// Woo's namespace prefix must also expire while the plugin is inactive.
				wp_cache_delete( 'wc_' . $group . '_cache_prefix', $group );
			}
		}
	}
}
