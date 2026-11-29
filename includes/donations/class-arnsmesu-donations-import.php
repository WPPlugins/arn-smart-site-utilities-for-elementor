<?php
/**
 * Donations: the general CSV import of this edition (4.0.0-e wave e10, bilet-e/ONERI.md S2): new
 * records only, in the format of donations-template.csv (the file reader is
 * ARNSMESU_Events_Import_File, shared with the event import).
 *
 * One row per donation; donation_id and campaign are required. A campaign named in the file is
 * made as a draft when it is new (this edition takes donations for one published campaign at a
 * time). A donor with a ticked e-mail address is the donor of that address; without one, a
 * donor row without an address per donor_id (or per donation), so the donor counts stay true.
 * The source's receipt number is kept as "CSV-<number>" (never one of this site's own numbers).
 * Rows imported before (the same source name and donation_id) stay as they are; a wrong amount,
 * status or date skips its row and names its line. No receipt or e-mail is sent; the totals of
 * the campaigns are counted again afterwards. The import marks are those the full edition uses.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The private folder's class is not in a class map: the modules that store files load it.
require_once dirname( __DIR__ ) . '/class-arnsmesu-protected-files.php';

final class ARNSMESU_Donations_Import {

	/** Actions of the Import tab (the Donations screen's admin-post action with these "do" values). */
	const ACTIONS = array( 'import_check', 'import_run', 'import_discard' );

	/** Post meta of an imported campaign ("csv:<ref>"). */
	const META_REF = '_arnvx_don_import';

	/** Statuses a file may give. */
	const STATUSES = array( 'paid', 'refunded', 'cancelled' );

	/**
	 * Personal fields of the file.
	 *
	 * @return array<string,string>
	 */
	public static function personal_fields() {
		return array(
			'name'  => __( 'Donor names', 'arn-smart-site-utilities-for-elementor' ),
			'email' => __( 'Donor e-mail addresses (one donor per address)', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * admin-post: one action of the Import tab (the Donations screen checked its nonce).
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
			ARNSMESU_Events_Import_File::pending( 'donations', null );
			return __( 'The file was discarded.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( 'import_run' === $do ) {
			$state = ARNSMESU_Events_Import_File::get_pending( 'donations' );
			if ( ! $state ) {
				return new WP_Error( 'arnsmesu_import_state', __( 'Check a file first.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$result = self::apply( $state['file'], $state['batch'], $state['personal'], false );
			ARNSMESU_Events_Import_File::pending( 'donations', null );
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
		ARNSMESU_Events_Import_File::pending( 'donations', null );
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
		ARNSMESU_Events_Import_File::pending( 'donations', array_merge( $result, array( 'file' => $file, 'batch' => $batch, 'personal' => $personal ) ) );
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
		global $wpdb;
		$rows = ARNSMESU_Events_Import_File::rows( $file );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out       = array(
			'new'      => 0,
			'existing' => 0,
			'problems' => array(),
		);
		$campaigns = array();
		$touched   = array();
		$table     = ARNSMESU_Donations_Schema::table( 'donations' );
		foreach ( $rows as $line => $row ) {
			$id     = ARNSMESU_Events_Import_File::cell( $row, 'donation_id' );
			$name   = ARNSMESU_Events_Import_File::cell( $row, 'campaign' );
			$status = strtolower( ARNSMESU_Events_Import_File::cell( $row, 'status' ) );
			$status = '' === $status ? 'paid' : $status;
			$amount = ARNSMESU_Events_Import_File::amount( ARNSMESU_Events_Import_File::cell( $row, 'amount' ) );
			$date   = ARNSMESU_Events_Import_File::utc( ARNSMESU_Events_Import_File::cell( $row, 'date_utc' ) );
			if ( '' === $id || '' === $name || null === $amount || ! in_array( $status, self::STATUSES, true ) || ( '' !== ARNSMESU_Events_Import_File::cell( $row, 'date_utc' ) && null === $date ) ) {
				/* translators: %d: line of the file. */
				$out['problems'][] = sprintf( __( 'Line %d has no donation_id or campaign, or a wrong amount, status or date.', 'arn-smart-site-utilities-for-elementor' ), $line );
				continue;
			}
			$ref = substr( 'donation-' . $batch . '-' . $id, 0, 64 );
			if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE import_source = %s AND import_id = %s', $table, 'csv', $ref ) ) > 0 ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$out['existing']++;
				continue;
			}
			if ( $dry ) {
				$out['new']++;
				continue;
			}
			$key = 'campaign-' . substr( md5( strtolower( trim( $name ) ) ), 0, 16 );
			if ( ! isset( $campaigns[ $key ] ) ) {
				$campaigns[ $key ] = self::campaign( $key, $name, ARNSMESU_Events_Import_File::cell( $row, 'campaign_goal' ) );
			}
			if ( ! $campaigns[ $key ] ) {
				/* translators: %d: line of the file. */
				$out['problems'][] = sprintf( __( 'Line %d: its campaign could not be created.', 'arn-smart-site-utilities-for-elementor' ), $line );
				continue;
			}
			$named = in_array( 'name', $personal, true );
			$first = $named ? ARNSMESU_Donations_Donors::name_part( ARNSMESU_Events_Import_File::cell( $row, 'donor_first_name' ) ) : '';
			$last  = $named ? ARNSMESU_Donations_Donors::name_part( ARNSMESU_Events_Import_File::cell( $row, 'donor_last_name' ) ) : '';
			$email = in_array( 'email', $personal, true ) ? ARNSMESU_Donations_Donors::normalize_email( ARNSMESU_Events_Import_File::cell( $row, 'donor_email' ) ) : '';
			$donor = '' !== ARNSMESU_Events_Import_File::cell( $row, 'donor_id' ) ? 'csv-' . $batch . '-' . ARNSMESU_Events_Import_File::cell( $row, 'donor_id' ) : 'donation-' . $batch . '-' . $id;
			$donor = self::donor( substr( 'donor-' . $donor, 0, 64 ), $email, $first, $last );
			if ( ! $donor ) {
				/* translators: %d: line of the file. */
				$out['problems'][] = sprintf( __( 'Line %d: its donor could not be saved.', 'arn-smart-site-utilities-for-elementor' ), $line );
				continue;
			}
			$receipt = ARNSMESU_Events_Import_File::cell( $row, 'receipt_no' );
			$now     = gmdate( 'Y-m-d H:i:s' );
			$made    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				$table,
				array(
					'campaign_id'    => $campaigns[ $key ],
					'donor_id'       => $donor,
					'first_name'     => $first,
					'last_name'      => $last,
					'amount'         => $amount,
					'currency'       => substr( strtoupper( sanitize_text_field( ARNSMESU_Events_Import_File::cell( $row, 'currency' ) ) ), 0, 10 ),
					'type'           => 'one_off',
					'method'         => 'other',
					'status'         => $status,
					'message_status' => 'none',
					'receipt_no'     => '' !== $receipt ? substr( 'CSV-' . sanitize_text_field( $receipt ), 0, 40 ) : null,
					'receipt_year'   => $date ? (int) substr( $date, 0, 4 ) : null,
					'paid_utc'       => $date,
					'ended_utc'      => 'paid' === $status ? null : $date,
					'reference'      => substr( sanitize_text_field( ARNSMESU_Events_Import_File::cell( $row, 'reference' ) ), 0, 190 ),
					'created_by'     => get_current_user_id(),
					'import_source'  => 'csv',
					'import_id'      => $ref,
					'created_gmt'    => $date ? $date : $now,
					'updated_gmt'    => $now,
				)
			);
			if ( ! $made ) {
				/* translators: %d: line of the file. */
				$out['problems'][] = sprintf( __( 'Line %d could not be saved (its receipt number may already be used).', 'arn-smart-site-utilities-for-elementor' ), $line );
				continue;
			}
			$out['new']++;
			$touched[ $campaigns[ $key ] ] = true;
		}
		foreach ( array_keys( $touched ) as $campaign_id ) {
			ARNSMESU_Donations_Totals::rebuild( (int) $campaign_id );
		}
		return $out;
	}

	/**
	 * The campaign of a name: imported before, or a new draft.
	 *
	 * @param string $key  Ref of the name.
	 * @param string $name Campaign name.
	 * @param string $goal Goal text.
	 * @return int Post id, 0 when it could not be made.
	 */
	private static function campaign( $key, $name, $goal ) {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT m.post_id FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = %s LIMIT 1', $wpdb->postmeta, $wpdb->posts, self::META_REF, 'csv:' . $key, ARNSMESU_Donations_Post_Types::POST_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The import marks.
		if ( $id ) {
			return $id;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => ARNSMESU_Donations_Post_Types::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => sanitize_text_field( $name ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		$goal = ARNSMESU_Events_Import_File::amount( $goal );
		ARNSMESU_Donations_Editor::write(
			$id,
			array(
				'goal'   => null !== $goal && (float) $goal > 0 ? $goal : '',
				'custom' => '1',
			)
		);
		update_post_meta( $id, self::META_REF, 'csv:' . $key );
		return (int) $id;
	}

	/**
	 * The donor of a row: the donor of the ticked e-mail address, or one row without an address per
	 * source donor.
	 *
	 * @param string $ref   Import id of the donor.
	 * @param string $email Ticked address ('' for none).
	 * @param string $first First name ('' unless ticked).
	 * @param string $last  Last name ('' unless ticked).
	 * @return int Donor id, 0 when it could not be saved.
	 */
	private static function donor( $ref, $email, $first, $last ) {
		global $wpdb;
		$table = ARNSMESU_Donations_Schema::table( 'donors' );
		if ( '' !== $email ) {
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s', $table, $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( $found ) {
				return $found;
			}
			$ref = substr( $ref . '-' . substr( md5( $email ), 0, 8 ), 0, 64 );
		} else {
			$found = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE import_source = %s AND import_id = %s', $table, 'csv', $ref ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( $found ) {
				return $found;
			}
		}
		$user = '' !== $email ? get_user_by( 'email', $email ) : false;
		$now  = gmdate( 'Y-m-d H:i:s' );
		$made = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			$table,
			array(
				'email'         => '' !== $email ? $email : null,
				'first_name'    => $first,
				'last_name'     => $last,
				'user_id'       => $user ? (int) $user->ID : 0,
				'import_source' => 'csv',
				'import_id'     => $ref,
				'created_gmt'   => $now,
				'updated_gmt'   => $now,
			)
		);
		return $made ? (int) $wpdb->insert_id : 0;
	}
}
