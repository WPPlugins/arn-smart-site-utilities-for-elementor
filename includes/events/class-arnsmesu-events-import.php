<?php
/**
 * Events: the general CSV import of this edition (4.0.0-e wave e10, bilet-e/ONERI.md S2): new
 * records only, in the format of events-template.csv next to this folder's import files.
 *
 * One row per attendee; a row without a ticket type only describes its event. event_id is
 * required, and order_id with a ticket type; this edition takes one ticket type per event, so an
 * event with more types is skipped. Rows already imported (the same source name and ids) stay as
 * they are; a wrong date, amount or status skips its event or order and names its line. Events
 * become arnsmesu_event posts written by ARNSMESU_Events_Editor; orders and tickets are rows of the
 * shared tables with the import marks (import_source "csv", the same ids the full edition uses,
 * so moving to it later finds them imported), no WooCommerce order and no e-mail; valid tickets
 * take their places (a full date gets them anyway). Names and e-mail addresses come
 * only when ticked.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The private folder's class is not in a class map: the modules that store files load it.
require_once dirname( __DIR__ ) . '/class-arnsmesu-protected-files.php';

final class ARNSMESU_Events_Import {

	/** Actions of the Import tab (the Events screen's admin-post action with these "do" values). */
	const ACTIONS = array( 'import_check', 'import_run', 'import_discard' );

	/** Post meta of an imported event ("csv:<ref>", the key the full edition uses too). */
	const META_REF = '_arnvx_tk_import';

	/** Order statuses a file may give. */
	const STATUSES = array( 'paid', 'free', 'cancelled', 'refunded' );

	/**
	 * Personal fields of the file.
	 *
	 * @return array<string,string>
	 */
	public static function personal_fields() {
		return array(
			'name'  => __( 'Names of buyers and attendees', 'arn-smart-site-utilities-for-elementor' ),
			'email' => __( 'E-mail addresses of buyers and attendees', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * admin-post: one action of the Import tab (the Events screen checked its nonce).
	 *
	 * @param string $do    Action.
	 * @param array  $post  Unslashed $_POST.
	 * @param array  $files $_FILES.
	 * @return string|WP_Error Message.
	 */
	public static function handle( $do, array $post, array $files ) {
		if ( ! current_user_can( ARNSMESU_Events_Import_File::CAP ) ) {
			return new WP_Error( 'arnsmesu_import_cap', __( 'You are not allowed to import data.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'import_discard' === $do ) {
			ARNSMESU_Events_Import_File::pending( 'events', null );
			return __( 'The file was discarded.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( 'import_run' === $do ) {
			$state = ARNSMESU_Events_Import_File::get_pending( 'events' );
			if ( ! $state ) {
				return new WP_Error( 'arnsmesu_import_state', __( 'Check a file first.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$result = self::apply( $state['file'], $state['batch'], $state['personal'], false );
			ARNSMESU_Events_Import_File::pending( 'events', null );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			/* translators: 1: records added, 2: records imported before, 3: rows skipped. */
			return sprintf( __( 'Imported: %1$d added, %2$d imported before, %3$d skipped.', 'arn-smart-site-utilities-for-elementor' ), $result['new'], $result['existing'], count( $result['problems'] ) );
		}
		$batch = ARNSMESU_Events_Import_File::batch( isset( $post['batch'] ) ? $post['batch'] : '' );
		if ( '' === $batch ) {
			return new WP_Error( 'arnsmesu_import_batch', __( 'Give the file a source name (letters, digits and dashes).', 'arn-smart-site-utilities-for-elementor' ) );
		}
		ARNSMESU_Events_Import_File::pending( 'events', null );
		$file = ARNSMESU_Events_Import_File::store( isset( $files['import_file'] ) && is_array( $files['import_file'] ) ? $files['import_file'] : array() );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$personal = array_values( array_intersect( array_keys( self::personal_fields() ), isset( $post['personal'] ) && is_array( $post['personal'] ) ? array_map( 'sanitize_key', $post['personal'] ) : array() ) );
		$result   = self::apply( $file, $batch, $personal, true );
		if ( is_wp_error( $result ) ) {
			ARNSMESU_Protected_Files::delete( $file );
			return $result;
		}
		ARNSMESU_Events_Import_File::pending( 'events', array_merge( $result, array( 'file' => $file, 'batch' => $batch, 'personal' => $personal ) ) );
		return __( 'The file was checked; nothing was written yet.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Checks or imports a stored file.
	 *
	 * @param string   $file     Stored path.
	 * @param string   $batch    Source name.
	 * @param string[] $personal Ticked fields.
	 * @param bool     $dry      Check only.
	 * @return array|WP_Error new, existing, problems (texts).
	 */
	public static function apply( $file, $batch, array $personal, $dry ) {
		$rows = ARNSMESU_Events_Import_File::rows( $file );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out    = array(
			'new'      => 0,
			'existing' => 0,
			'problems' => array(),
		);
		$events = array();
		$orders = array();
		foreach ( $rows as $line => $row ) {
			$id = ARNSMESU_Events_Import_File::cell( $row, 'event_id' );
			if ( '' === $id ) {
				/* translators: %d: line of the file. */
				$out['problems'][] = sprintf( __( 'Line %d has no event_id.', 'arn-smart-site-utilities-for-elementor' ), $line );
				continue;
			}
			if ( ! isset( $events[ $id ] ) ) {
				$events[ $id ] = array(
					'line'  => $line,
					'row'   => $row,
					'types' => array(),
				);
			}
			$type = ARNSMESU_Events_Import_File::cell( $row, 'ticket_type' );
			if ( '' === $type ) {
				continue;
			}
			$events[ $id ]['types'][ self::type_key( $type ) ] = $row;
			$order = ARNSMESU_Events_Import_File::cell( $row, 'order_id' );
			if ( '' === $order ) {
				/* translators: %d: line of the file. */
				$out['problems'][] = sprintf( __( 'Line %d has a ticket but no order_id.', 'arn-smart-site-utilities-for-elementor' ), $line );
				continue;
			}
			$orders[ $order ][ $line ] = $row;
		}
		$posts = array();
		foreach ( $events as $id => $event ) {
			$result = self::event( $batch, $id, $event, $dry );
			if ( is_wp_error( $result ) ) {
				$out['problems'][] = $result->get_error_message();
				continue;
			}
			$out[ $result[0] ]++;
			$posts[ $id ] = $result[1];
		}
		foreach ( $orders as $id => $group ) {
			$result = self::order( $batch, (string) $id, $group, $posts, $personal, $dry );
			if ( is_wp_error( $result ) ) {
				$out['problems'][] = $result->get_error_message();
				continue;
			}
			$out[ $result ]++;
		}
		return $out;
	}

	/**
	 * The ticket type key of a name.
	 *
	 * @param string $name Type name.
	 * @return string
	 */
	private static function type_key( $name ) {
		return 'csv-' . substr( md5( strtolower( trim( $name ) ) ), 0, 12 );
	}

	/**
	 * One event: existing, or new (written unless checking).
	 *
	 * @param string $batch Source name.
	 * @param string $id    Source event id.
	 * @param array  $event line, row, types (key => row).
	 * @param bool   $dry   Check only.
	 * @return array|WP_Error array( new|existing, post id (0 for a new one when checking) ).
	 */
	private static function event( $batch, $id, array $event, $dry ) {
		global $wpdb;
		$ref  = 'csv:event-' . $batch . '-' . $id;
		$post = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT m.post_id FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = %s LIMIT 1', $wpdb->postmeta, $wpdb->posts, self::META_REF, substr( $ref, 0, 255 ), ARNSMESU_Events_Post_Types::POST_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The import marks.
		if ( $post ) {
			return array( 'existing', $post );
		}
		$row   = $event['row'];
		$start = ARNSMESU_Events_Import_File::local( ARNSMESU_Events_Import_File::cell( $row, 'start' ) );
		$end   = ARNSMESU_Events_Import_File::cell( $row, 'end' );
		$type  = $event['types'] ? reset( $event['types'] ) : null;
		$price = $type && '' !== ARNSMESU_Events_Import_File::cell( $type, 'ticket_price' ) ? ARNSMESU_Events_Import_File::amount( ARNSMESU_Events_Import_File::cell( $type, 'ticket_price' ) ) : '0.0000';
		if ( '' === $start || ( '' !== $end && '' === ARNSMESU_Events_Import_File::local( $end ) ) || null === $price ) {
			/* translators: 1: event id, 2: line of the file. */
			return new WP_Error( 'arnsmesu_import_event', sprintf( __( 'Event %1$s (line %2$d) has a wrong date or ticket price.', 'arn-smart-site-utilities-for-elementor' ), $id, $event['line'] ) );
		}
		if ( count( $event['types'] ) > 1 ) {
			/* translators: 1: event id, 2: line of the file. */
			return new WP_Error( 'arnsmesu_import_types', sprintf( __( 'Event %1$s (line %2$d) has more than one ticket type; this edition takes one per event.', 'arn-smart-site-utilities-for-elementor' ), $id, $event['line'] ) );
		}
		if ( $dry ) {
			return array( 'new', 0 );
		}
		$title   = ARNSMESU_Events_Import_File::cell( $row, 'event_title' );
		$post_id = wp_insert_post(
			array(
				'post_type'   => ARNSMESU_Events_Post_Types::POST_TYPE,
				'post_status' => 'draft' === strtolower( ARNSMESU_Events_Import_File::cell( $row, 'event_status' ) ) ? 'draft' : 'publish',
				'post_title'  => sanitize_text_field( '' !== $title ? $title : 'Event ' . $id ),
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			/* translators: %s: event id. */
			return new WP_Error( 'arnsmesu_import_post', sprintf( __( 'Event %s could not be created.', 'arn-smart-site-utilities-for-elementor' ), $id ) );
		}
		$types = array();
		if ( $type ) {
			$cap     = ARNSMESU_Events_Import_File::cell( $type, 'ticket_capacity' );
			$types[] = array(
				'key'   => self::type_key( ARNSMESU_Events_Import_File::cell( $type, 'ticket_type' ) ),
				'name'  => ARNSMESU_Events_Import_File::cell( $type, 'ticket_type' ),
				'price' => $price,
				'cap'   => ctype_digit( $cap ) ? $cap : '',
				'max'   => (string) ARNSMESU_Events_Post_Types::MAX_PER_ORDER,
			);
		}
		$capacity = ARNSMESU_Events_Import_File::cell( $row, 'capacity' );
		ARNSMESU_Events_Editor::write(
			$post_id,
			array(
				'start'    => $start,
				'end'      => ARNSMESU_Events_Import_File::local( $end ),
				'timezone' => ARNSMESU_Events_Import_File::cell( $row, 'timezone' ),
				'all_day'  => '1' === ARNSMESU_Events_Import_File::cell( $row, 'all_day' ) ? '1' : '',
				'tickets'  => $types ? '1' : '',
				'capacity' => ctype_digit( $capacity ) ? $capacity : '',
				'types'    => $types,
			)
		);
		$venue = sanitize_text_field( ARNSMESU_Events_Import_File::cell( $row, 'venue' ) );
		if ( '' !== $venue ) {
			$term = term_exists( $venue, ARNSMESU_Events_Post_Types::VENUE );
			$term = $term ? $term : wp_insert_term( $venue, ARNSMESU_Events_Post_Types::VENUE );
			if ( is_array( $term ) && ! empty( $term['term_id'] ) ) {
				wp_set_object_terms( $post_id, array( (int) $term['term_id'] ), ARNSMESU_Events_Post_Types::VENUE );
			}
		}
		update_post_meta( $post_id, self::META_REF, $ref );
		return array( 'new', (int) $post_id );
	}

	/**
	 * One order with its tickets: existing, or new (written unless checking).
	 *
	 * @param string   $batch    Source name.
	 * @param string   $id       Source order id.
	 * @param array[]  $group    Its rows by line.
	 * @param int[]    $posts    Event posts by source event id.
	 * @param string[] $personal Ticked fields.
	 * @param bool     $dry      Check only.
	 * @return string|WP_Error new or existing.
	 */
	private static function order( $batch, $id, array $group, array $posts, array $personal, $dry ) {
		global $wpdb;
		$orders = ARNSMESU_Events_Schema::table( 'orders' );
		$ref    = substr( 'order-' . $batch . '-' . $id, 0, 64 );
		$line   = (int) key( $group );
		$first  = reset( $group );
		$event  = ARNSMESU_Events_Import_File::cell( $first, 'event_id' );
		$status = strtolower( ARNSMESU_Events_Import_File::cell( $first, 'order_status' ) );
		$status = '' === $status ? 'paid' : $status;
		$sum    = 0.0;
		$bad    = ! in_array( $status, self::STATUSES, true ) || ! array_key_exists( $event, $posts );
		foreach ( $group as $row ) {
			$price = '' === ARNSMESU_Events_Import_File::cell( $row, 'ticket_price' ) ? '0.0000' : ARNSMESU_Events_Import_File::amount( ARNSMESU_Events_Import_File::cell( $row, 'ticket_price' ) );
			$bad   = $bad || null === $price || ARNSMESU_Events_Import_File::cell( $row, 'event_id' ) !== $event;
			$sum  += (float) $price;
		}
		$given = ARNSMESU_Events_Import_File::cell( $first, 'order_total' );
		$total = '' === $given ? number_format( $sum, 4, '.', '' ) : ARNSMESU_Events_Import_File::amount( $given );
		if ( $bad || null === $total ) {
			/* translators: 1: order id, 2: line of the file. */
			return new WP_Error( 'arnsmesu_import_order', sprintf( __( 'Order %1$s (line %2$d) has a wrong status, amount or event.', 'arn-smart-site-utilities-for-elementor' ), $id, $line ) );
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE import_source = %s AND import_id = %s', $orders, 'csv', $ref ) ) > 0 ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			return 'existing';
		}
		if ( $dry ) {
			return 'new';
		}
		$dates = $posts[ $event ] ? ARNSMESU_Events_Occurrences::for_event( $posts[ $event ] ) : array();
		if ( ! $dates ) {
			/* translators: %s: order id. */
			return new WP_Error( 'arnsmesu_import_order', sprintf( __( 'Order %s: its event has no date.', 'arn-smart-site-utilities-for-elementor' ), $id ) );
		}
		$date    = $dates[0];
		$named   = in_array( 'name', $personal, true );
		$mailed  = in_array( 'email', $personal, true );
		$buyer   = $named ? substr( sanitize_text_field( ARNSMESU_Events_Import_File::cell( $first, 'buyer_name' ) ), 0, 190 ) : '';
		$email   = $mailed ? substr( (string) sanitize_email( ARNSMESU_Events_Import_File::cell( $first, 'buyer_email' ) ), 0, 190 ) : '';
		$created = ARNSMESU_Events_Import_File::utc( ARNSMESU_Events_Import_File::cell( $first, 'created_utc' ) );
		$now     = gmdate( 'Y-m-d H:i:s' );
		$status  = 'paid' === $status && 0.0 === (float) $total ? 'free' : $status;
		$lines   = array();
		foreach ( $group as $row ) {
			$key = self::type_key( ARNSMESU_Events_Import_File::cell( $row, 'ticket_type' ) );
			if ( ! isset( $lines[ $key ] ) ) {
				$lines[ $key ] = array(
					'type'  => $key,
					'name'  => ARNSMESU_Events_Import_File::cell( $row, 'ticket_type' ),
					'qty'   => 0,
					'price' => (float) ARNSMESU_Events_Import_File::amount( '' === ARNSMESU_Events_Import_File::cell( $row, 'ticket_price' ) ? '0' : ARNSMESU_Events_Import_File::cell( $row, 'ticket_price' ) ),
				);
			}
			$lines[ $key ]['qty']++;
		}
		$made = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			$orders,
			array(
				'occurrence_id' => (int) $date['id'],
				'event_id'      => (int) $posts[ $event ],
				'status'        => $status,
				'order_lines'   => wp_json_encode( array_values( $lines ) ),
				'quantity'      => count( $group ),
				'total'         => $total,
				'currency'      => substr( strtoupper( sanitize_text_field( ARNSMESU_Events_Import_File::cell( $first, 'currency' ) ) ), 0, 10 ),
				'buyer_name'    => $buyer,
				'buyer_email'   => $email,
				'paid_gmt'      => in_array( $status, array( 'paid', 'free' ), true ) ? ( $created ? $created : $now ) : null,
				'import_source' => 'csv',
				'import_id'     => $ref,
				'created_gmt'   => $created ? $created : $now,
				'updated_gmt'   => $now,
			)
		);
		if ( ! $made ) {
			/* translators: %s: order id. */
			return new WP_Error( 'arnsmesu_import_order', sprintf( __( 'Order %s could not be saved.', 'arn-smart-site-utilities-for-elementor' ), $id ) );
		}
		$order_id = (int) $wpdb->insert_id;
		$valid    = array();
		$n        = 0;
		foreach ( $group as $row ) {
			$n++;
			$key    = self::type_key( ARNSMESU_Events_Import_File::cell( $row, 'ticket_type' ) );
			$holder = ARNSMESU_Events_Import_File::cell( $row, 'attendee_name' );
			$mail   = ARNSMESU_Events_Import_File::cell( $row, 'attendee_email' );
			$state  = in_array( $status, array( 'cancelled', 'refunded' ), true ) ? 'cancelled' : 'valid';
			$uid    = ARNSMESU_Gate_Token::new_uid();
			$token  = ARNSMESU_Gate_Token::make( ARNSMESU_Gate_Token::TICKET, $uid, 1 );
			$made   = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				ARNSMESU_Events_Schema::table( 'tickets' ),
				array(
					'order_id'       => $order_id,
					'occurrence_id'  => (int) $date['id'],
					'event_id'       => (int) $posts[ $event ],
					'type_key'       => $key,
					'type_name'      => substr( sanitize_text_field( ARNSMESU_Events_Import_File::cell( $row, 'ticket_type' ) ), 0, 190 ),
					'uid'            => $uid,
					'qr_ver'         => 1,
					'qr_hash'        => '' === $token ? '' : ARNSMESU_Gate_Token::qr_hash( $token ),
					'code_hash'      => ARNSMESU_Gate_Token::code_hash( ARNSMESU_Gate_Token::code( ARNSMESU_Gate_Token::TICKET, $uid, 1 ) ),
					'holder_name'    => $named ? substr( sanitize_text_field( '' !== $holder ? $holder : $buyer ), 0, 190 ) : '',
					'holder_email'   => $mailed ? substr( (string) sanitize_email( '' !== $mail ? $mail : $email ), 0, 190 ) : '',
					'status'         => $state,
					'checked_in_utc' => '1' === ARNSMESU_Events_Import_File::cell( $row, 'checked_in' ) ? (string) $date['start_utc'] : null,
					'import_source'  => 'csv',
					'import_id'      => substr( $ref . '-' . $n, 0, 64 ),
					'created_gmt'    => $now,
					'updated_gmt'    => $now,
				)
			);
			if ( $made && 'valid' === $state ) {
				$valid[ $key ] = isset( $valid[ $key ] ) ? $valid[ $key ] + 1 : 1;
			}
		}
		if ( $valid && ! ARNSMESU_Events_Stock::take( (int) $date['id'], $valid ) ) {
			// A full date: the imported people hold tickets, so their places are added anyway.
			foreach ( array_merge( array( ARNSMESU_Events_Stock::POOL => array_sum( $valid ) ), $valid ) as $key => $count ) {
				$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (occurrence_id, type_key, cap, taken, updated_gmt) VALUES (%d, %s, NULL, %d, %s) ON DUPLICATE KEY UPDATE taken = taken + VALUES(taken), updated_gmt = VALUES(updated_gmt)', ARNSMESU_Events_Schema::table( 'stock' ), (int) $date['id'], (string) $key, (int) $count, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; one atomic statement per row.
			}
		}
		return 'new';
	}
}
