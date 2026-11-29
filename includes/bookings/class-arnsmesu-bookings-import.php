<?php
/**
 * Bookings: the simple appointments CSV import of the free edition (create only).
 *
 * The columns are those of the appointments CSV template of ARN Smart Vendix
 * (appointments-template.csv; this plugin reads the columns listed in FIELDS
 * and leaves the others, such as notes, staff and locations, unread). A file's
 * own header names can be bound to them on the screen. One row is one person in
 * one appointment; rows with the same session_ref are one appointment with
 * several people (a group class).
 *
 * The file is read once when it is uploaded (never stored on the disk): its
 * rows wait, with the column map and the dry run's report, in a short-lived
 * transient of the user. Nothing is written until the dry run of the current
 * column map has been shown; then the import:
 * - only creates: an appointment or person this source wrote before (the same
 *   import_id) is skipped, never updated; there is no undo;
 * - books every appointment on the one Calendar; a service is found by its name,
 *   else made (only staff see it until it is shown to the public);
 * - writes future appointments through ARNSMESU_Bookings_Engine::reserve() and
 *   join() with the context source "import", notify false (no e-mail): a time
 *   that is taken is still written, with the conflict mark, never dropped;
 * - writes past appointments as history, as they were (no slot check);
 * - reuses a client with the same e-mail (or, without one, the same phone) as
 *   it is; makes no WordPress account.
 *
 * Times: ISO 8601 with an offset or Z is exact; without one, the row's timezone
 * column (an IANA name), else the site's. A local time that does not exist that
 * day is refused; one that happens twice is taken at its first occurrence.
 *
 * The stays and units files of ARN Smart Vendix (stays-template.csv,
 * units-template.csv; aktarici-d/ONERI.md 1, "Free/Pro") are read the same
 * way, also create only:
 * - units: a new unit (room type, house, vehicle or boat) with its number of
 *   like units, guests, check-in and check-out time and time zone, a plan named
 *   after it at its base price, and its base and weekend price; a unit this
 *   source wrote before, or one with the same name, is left as it is;
 * - stays: a new stay of a unit (found by its name, else made with a hidden
 *   plan), by the night (check-in and check-out dates) or the day (start and
 *   end times), with its guests, the unit given, the sales channel and its
 *   number and the file's total as its price (never worked out again). A stay
 *   from Airbnb, Booking.com, Vrbo or Expedia is not imported. The units of one
 *   booking (booking_ref) become one booking per unit (konaklama-d/PLAN.md H-1).
 * Columns of features only ARN Smart Vendix has (seasons, rate plans, extras,
 * taxes and fees, calendar addresses, notes) are left out with a note.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Import {

	/** import_source of the rows this import writes (the same as ARN Smart Vendix's CSV import). */
	const SOURCE = 'csv';

	/** Largest file in bytes and most data rows read from one file. */
	const MAX_BYTES = 1048576;
	const MAX_ROWS  = 1000;

	/** Problems kept in a report (the count goes on). */
	const PROBLEM_LIMIT = 50;

	/** Minutes the uploaded rows wait for their import. */
	const KEEP_MINUTES = 30;

	/** Template columns this plugin reads. */
	const FIELDS = array( 'import_id', 'session_ref', 'status', 'start', 'end', 'duration_minutes', 'timezone', 'service', 'persons', 'client_first_name', 'client_last_name', 'client_email', 'client_phone', 'price', 'paid_amount', 'payment_status' );

	/** Words of other exports for the statuses (compared without case). */
	const STATUS_WORDS = array(
		'pending'   => 'pending',
		'confirmed' => 'confirmed',
		'approved'  => 'confirmed',
		'accepted'  => 'confirmed',
		'booked'    => 'confirmed',
		'scheduled' => 'confirmed',
		'cancelled' => 'cancelled',
		'canceled'  => 'cancelled',
		'rejected'  => 'cancelled',
		'declined'  => 'cancelled',
		'no_show'   => 'no_show',
		'no-show'   => 'no_show',
		'no show'   => 'no_show',
		'completed' => 'completed',
		'complete'  => 'completed',
		'done'      => 'completed',
		'attended'  => 'completed',
	);

	/** Status of an attendee row for a file status. */
	const PERSON_STATUS = array(
		'pending'   => 'booked',
		'confirmed' => 'booked',
		'cancelled' => 'cancelled',
		'no_show'   => 'no_show',
		'completed' => 'attended',
	);

	/** Attendee statuses that take a place. */
	const SEATED = array( 'booked', 'attended', 'no_show' );

	/** What a file holds, with the import_source of its rows (the same as ARN Smart Vendix's). */
	const KINDS = array(
		'appointments' => 'csv',
		'stays'        => 'stays',
		'units'        => 'units',
	);

	/** Columns of the stays CSV this plugin reads. */
	const STAY_FIELDS = array( 'import_id', 'booking_ref', 'status', 'unit', 'check_in', 'check_out', 'start', 'end', 'timezone', 'resource', 'resource_type', 'unit_number', 'adults', 'children', 'persons', 'client_first_name', 'client_last_name', 'client_email', 'client_phone', 'accommodation_total', 'total', 'paid_amount', 'payment_status', 'channel', 'channel_ref' );

	/** Columns of the units CSV this plugin reads. */
	const UNIT_FIELDS = array( 'import_id', 'name', 'resource_type', 'quantity', 'unit_numbers', 'timezone', 'unit', 'adults_max', 'children_max', 'persons_max', 'base_price', 'weekend_price', 'check_in_time', 'check_out_time', 'status' );

	/** Columns of the stays and units files that only ARN Smart Vendix imports. */
	const PRO_COLUMNS = array(
		'stays' => array( 'session_ref', 'service', 'rate_plan', 'location', 'pickup_location', 'return_location', 'extras', 'extras_total', 'taxes_total', 'fees_total', 'discount_total', 'coupon_code', 'security_deposit', 'client_note', 'internal_note' ),
		'units' => array( 'location', 'min_stay', 'max_stay', 'security_deposit', 'ical_import_urls', 'description', 'amenities', 'images', 'page' ),
	);

	/** Sales channels whose stays are not imported, by the words of a file. */
	const OTA_WORDS = array( 'airbnb', 'booking_com', 'bookingcom', 'booking', 'vrbo', 'homeaway', 'expedia' );

	/**
	 * Labels of the fields for the column map.
	 *
	 * @param string $kind appointments, stays or units (KINDS).
	 * @return array<string,string>
	 */
	public static function fields( $kind = 'appointments' ) {
		if ( 'stays' === $kind ) {
			return array(
				'import_id'           => __( 'Booking line ID', 'arn-smart-site-utilities-for-elementor' ),
				'booking_ref'         => __( 'Booking ID (same for the units of one booking)', 'arn-smart-site-utilities-for-elementor' ),
				'status'              => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
				'unit'                => __( 'Booked by (night or day)', 'arn-smart-site-utilities-for-elementor' ),
				'check_in'            => __( 'Check-in date', 'arn-smart-site-utilities-for-elementor' ),
				'check_out'           => __( 'Check-out date', 'arn-smart-site-utilities-for-elementor' ),
				'start'               => __( 'Pickup (date and time)', 'arn-smart-site-utilities-for-elementor' ),
				'end'                 => __( 'Return (date and time)', 'arn-smart-site-utilities-for-elementor' ),
				'timezone'            => __( 'Time zone', 'arn-smart-site-utilities-for-elementor' ),
				'resource'            => __( 'Unit (room type, house, vehicle or boat)', 'arn-smart-site-utilities-for-elementor' ),
				'resource_type'       => __( 'Type (unit, vehicle or boat)', 'arn-smart-site-utilities-for-elementor' ),
				'unit_number'         => __( 'Room or unit given', 'arn-smart-site-utilities-for-elementor' ),
				'adults'              => __( 'Adults', 'arn-smart-site-utilities-for-elementor' ),
				'children'            => __( 'Children', 'arn-smart-site-utilities-for-elementor' ),
				'persons'             => __( 'Guests', 'arn-smart-site-utilities-for-elementor' ),
				'client_first_name'   => __( 'Client first name', 'arn-smart-site-utilities-for-elementor' ),
				'client_last_name'    => __( 'Client last name', 'arn-smart-site-utilities-for-elementor' ),
				'client_email'        => __( 'Client e-mail', 'arn-smart-site-utilities-for-elementor' ),
				'client_phone'        => __( 'Client phone', 'arn-smart-site-utilities-for-elementor' ),
				'accommodation_total' => __( 'Price of the nights or days', 'arn-smart-site-utilities-for-elementor' ),
				'total'               => __( 'Total', 'arn-smart-site-utilities-for-elementor' ),
				'paid_amount'         => __( 'Amount paid', 'arn-smart-site-utilities-for-elementor' ),
				'payment_status'      => __( 'Payment status', 'arn-smart-site-utilities-for-elementor' ),
				'channel'             => __( 'Sales channel', 'arn-smart-site-utilities-for-elementor' ),
				'channel_ref'         => __( 'Booking number at the channel', 'arn-smart-site-utilities-for-elementor' ),
			);
		}
		if ( 'units' === $kind ) {
			return array(
				'import_id'      => __( 'Unit ID', 'arn-smart-site-utilities-for-elementor' ),
				'name'           => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
				'resource_type'  => __( 'Type (unit, vehicle or boat)', 'arn-smart-site-utilities-for-elementor' ),
				'quantity'       => __( 'Number of like units', 'arn-smart-site-utilities-for-elementor' ),
				'unit_numbers'   => __( 'Room or unit numbers (separated by |)', 'arn-smart-site-utilities-for-elementor' ),
				'timezone'       => __( 'Time zone', 'arn-smart-site-utilities-for-elementor' ),
				'unit'           => __( 'Booked by (night or day)', 'arn-smart-site-utilities-for-elementor' ),
				'adults_max'     => __( 'Most adults', 'arn-smart-site-utilities-for-elementor' ),
				'children_max'   => __( 'Most children', 'arn-smart-site-utilities-for-elementor' ),
				'persons_max'    => __( 'Most guests', 'arn-smart-site-utilities-for-elementor' ),
				'base_price'     => __( 'Price of a night or day', 'arn-smart-site-utilities-for-elementor' ),
				'weekend_price'  => __( 'Weekend price', 'arn-smart-site-utilities-for-elementor' ),
				'check_in_time'  => __( 'Check-in time', 'arn-smart-site-utilities-for-elementor' ),
				'check_out_time' => __( 'Check-out time', 'arn-smart-site-utilities-for-elementor' ),
				'status'         => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
			);
		}
		return array(
			'import_id'         => __( 'Booking ID', 'arn-smart-site-utilities-for-elementor' ),
			'session_ref'       => __( 'Appointment ID (same for the people of one group appointment)', 'arn-smart-site-utilities-for-elementor' ),
			'status'            => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
			'start'             => __( 'Start (date and time)', 'arn-smart-site-utilities-for-elementor' ),
			'end'               => __( 'End (date and time)', 'arn-smart-site-utilities-for-elementor' ),
			'duration_minutes'  => __( 'Length in minutes', 'arn-smart-site-utilities-for-elementor' ),
			'timezone'          => __( 'Time zone', 'arn-smart-site-utilities-for-elementor' ),
			'service'           => __( 'Service', 'arn-smart-site-utilities-for-elementor' ),
			'persons'           => __( 'Number of people', 'arn-smart-site-utilities-for-elementor' ),
			'client_first_name' => __( 'Client first name', 'arn-smart-site-utilities-for-elementor' ),
			'client_last_name'  => __( 'Client last name', 'arn-smart-site-utilities-for-elementor' ),
			'client_email'      => __( 'Client e-mail', 'arn-smart-site-utilities-for-elementor' ),
			'client_phone'      => __( 'Client phone', 'arn-smart-site-utilities-for-elementor' ),
			'price'             => __( 'Price', 'arn-smart-site-utilities-for-elementor' ),
			'paid_amount'       => __( 'Amount paid', 'arn-smart-site-utilities-for-elementor' ),
			'payment_status'    => __( 'Payment status', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/* The waiting upload ------------------------------------------------------------ */

	/**
	 * The current user's uploaded rows, column map and dry run report, or null.
	 *
	 * @return array|null name, sha1, columns, rows, map, report.
	 */
	public static function state() {
		$state = get_transient( self::state_key() );
		return is_array( $state ) && isset( $state['columns'], $state['rows'], $state['map'] ) ? $state : null;
	}

	/** Drops the current user's waiting upload. */
	public static function forget() {
		delete_transient( self::state_key() );
	}

	/**
	 * Reads an uploaded file (never stored), keeps its rows with the column map
	 * the header gives and runs the dry run.
	 *
	 * @param string $path Temporary file of the upload.
	 * @param string $name File name the user uploaded.
	 * @param string $kind What the file holds: appointments, stays or units (KINDS).
	 * @return array|WP_Error The kept state.
	 */
	public static function load( $path, $name, $kind = 'appointments' ) {
		if ( ! isset( self::KINDS[ $kind ] ) ) {
			return new WP_Error( 'import_kind', __( 'Choose what the file holds.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$path = (string) $path;
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'import_file_missing', __( 'The file could not be read.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'csv' !== strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) ) ) {
			return new WP_Error( 'import_file_type', __( 'Please upload a .csv file.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$size = (int) filesize( $path );
		if ( $size < 1 ) {
			return new WP_Error( 'import_file_empty', __( 'The file is empty.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $size > self::MAX_BYTES ) {
			/* translators: %s: largest file size, such as 1 MB. */
			return new WP_Error( 'import_file_size', sprintf( __( 'The file is larger than %s.', 'arn-smart-site-utilities-for-elementor' ), size_format( self::MAX_BYTES ) ) );
		}
		$text = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local upload of at most MAX_BYTES, read once.
		if ( 0 === strpos( $text, "\xFF\xFE" ) || 0 === strpos( $text, "\xFE\xFF" ) ) {
			return new WP_Error( 'import_file_utf16', __( 'The file is saved as UTF-16. Please save it as CSV UTF-8 and upload it again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( false !== strpos( $text, "\0" ) ) {
			return new WP_Error( 'import_file_binary', __( 'The file is not a text file.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) {
			$text = substr( $text, 3 );
		} elseif ( 1 !== preg_match( '//u', $text ) ) {
			$text = self::from_windows_1252( $text );
		}

		$handle = fopen( 'php://temp', 'r+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream for fgetcsv().
		fwrite( $handle, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory stream.
		rewind( $handle );
		$first = strtok( $text, "\n" );
		$delim = self::delimiter( false === $first ? '' : $first );
		$head  = fgetcsv( $handle, 0, $delim, '"', '' );
		if ( ! is_array( $head ) || array( null ) === $head ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
			return new WP_Error( 'import_csv_header', __( 'The first row of the file must hold the column names.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$columns = array_map(
			static function ( $column ) {
				return trim( (string) $column );
			},
			$head
		);
		$rows    = array();
		$more    = false;
		while ( false !== ( $cells = fgetcsv( $handle, 0, $delim, '"', '' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Reading the stream.
			if ( array( null ) === $cells ) {
				continue;
			}
			if ( count( $rows ) >= self::MAX_ROWS ) {
				$more = true;
				break;
			}
			$rows[] = array_map( 'strval', $cells );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.
		if ( ! $rows ) {
			return new WP_Error( 'import_file_empty', __( 'The file has no rows under its column names.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$state = array(
			'name'    => sanitize_file_name( (string) $name ),
			'kind'    => $kind,
			'sha1'    => sha1( $text ),
			'columns' => $columns,
			'rows'    => $rows,
			'more'    => $more,
			'map'     => self::default_map( $columns, $kind ),
		);
		return self::check( $state );
	}

	/**
	 * Binds the fields to other columns of the file and runs the dry run again.
	 *
	 * @param array $raw Field => column index ('' for none).
	 * @return array|WP_Error The kept state.
	 */
	public static function remap( array $raw ) {
		$state = self::state();
		if ( null === $state ) {
			return new WP_Error( 'import_gone', __( 'The uploaded file is no longer waiting. Please upload it again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$map = array();
		foreach ( array_keys( self::fields( self::kind_of( $state ) ) ) as $field ) {
			$index = isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) && '' !== (string) $raw[ $field ] ? absint( $raw[ $field ] ) : -1;
			if ( $index >= 0 && isset( $state['columns'][ $index ] ) ) {
				$map[ $field ] = $index;
			}
		}
		$state['map'] = $map;
		return self::check( $state );
	}

	/**
	 * Runs the dry run of a state and keeps it.
	 *
	 * @param array $state State.
	 * @return array The kept state.
	 */
	private static function check( array $state ) {
		$state['report'] = self::process( $state, true );
		set_transient( self::state_key(), $state, self::KEEP_MINUTES * MINUTE_IN_SECONDS );
		return $state;
	}

	/**
	 * Imports the waiting rows with the column map whose dry run was shown.
	 *
	 * @param string $checked Fingerprint of the dry run the screen showed (report's "key").
	 * @return array|WP_Error Report of the import.
	 */
	public static function run( $checked ) {
		global $wpdb;
		$state = self::state();
		if ( null === $state ) {
			return new WP_Error( 'import_gone', __( 'The uploaded file is no longer waiting. Please upload it again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! hash_equals( (string) $state['report']['key'], (string) $checked ) || ! empty( $state['report']['blocked'] ) ) {
			return new WP_Error( 'import_unchecked', __( 'Check the file first: the import runs only after its dry run.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! ARNSMESU_Bookings_Calendar::ensure() ) {
			return new WP_Error( 'import_tables', __( 'The appointment tables could not be created.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$now = current_time( 'mysql', true );
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( 'import_runs' ),
			array(
				'source'      => self::KINDS[ self::kind_of( $state ) ],
				'state'       => 'running',
				'user_id'     => get_current_user_id(),
				'started_gmt' => $now,
				'options'     => wp_json_encode(
					array(
						'file' => $state['name'],
						'sha1' => $state['sha1'],
						'map'  => $state['map'],
					)
				),
			)
		);
		$run    = (int) $wpdb->insert_id;
		$report = self::process( $state, false, $run );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'import_runs' ),
			array(
				'state'        => 'done',
				'finished_gmt' => current_time( 'mysql', true ),
				'counts'       => wp_json_encode( $report['counts'] ),
			),
			array( 'id' => $run )
		);
		self::forget();
		return $report;
	}

	/* Reading and writing ------------------------------------------------------------ */

	/**
	 * Checks (dry run) or writes the appointments of a state.
	 *
	 * @param array $state State.
	 * @param bool  $dry   Dry run: nothing is written.
	 * @param int   $run   Run id (when writing).
	 * @return array Report: key, blocked, counts, services (new service names), problems, unused (columns).
	 */
	private static function process( array $state, $dry, $run = 0 ) {
		if ( 'stays' === self::kind_of( $state ) ) {
			return self::process_stays( $state, $dry, $run );
		}
		if ( 'units' === self::kind_of( $state ) ) {
			return self::process_units( $state, $dry, $run );
		}
		$report = array(
			'key'      => sha1( $state['sha1'] . '|' . wp_json_encode( $state['map'] ) ),
			'blocked'  => '',
			'counts'   => array_fill_keys( array( 'rows', 'appointments', 'past', 'future', 'new', 'existing', 'conflicts', 'skipped', 'people' ), 0 ),
			'services' => array(),
			'problems' => array(),
			'unused'   => array_values( array_diff_key( $state['columns'], array_flip( $state['map'] ) ) ),
			'more'     => ! empty( $state['more'] ),
		);
		$missing = array();
		foreach ( array( 'start', 'service' ) as $field ) {
			if ( ! isset( $state['map'][ $field ] ) ) {
				$missing[] = $field;
			}
		}
		if ( ! isset( $state['map']['end'] ) && ! isset( $state['map']['duration_minutes'] ) ) {
			$missing[] = 'end / duration_minutes';
		}
		if ( $missing ) {
			/* translators: %s: names of the missing columns. */
			$report['blocked'] = sprintf( __( 'Choose the columns of: %s.', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $missing ) );
			return $report;
		}

		$sessions = array();
		foreach ( $state['rows'] as $index => $cells ) {
			++$report['counts']['rows'];
			$record = self::record( $cells, $index + 2, $state );
			if ( is_string( $record ) ) {
				self::problem( $report, $index + 2, $record );
				continue;
			}
			if ( isset( $sessions[ $record['ref'] ] ) ) {
				$sessions[ $record['ref'] ]['people'][] = $record['people'][0];
				continue;
			}
			$sessions[ $record['ref'] ] = $record;
		}

		$services = array();
		foreach ( $sessions as $session ) {
			self::session( $session, $report, $services, $dry, $run );
		}
		return $report;
	}

	/**
	 * One data row as a session record with one person, or the reason it is skipped.
	 *
	 * @param string[] $cells  Cells.
	 * @param int      $line   Row number of the file (the header is 1).
	 * @param array    $state  State.
	 * @return array|string
	 */
	private static function record( array $cells, $line, array $state ) {
		if ( count( $cells ) !== count( $state['columns'] ) ) {
			return __( 'The row does not have as many cells as the header; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$value = static function ( $field ) use ( $cells, $state ) {
			return isset( $state['map'][ $field ] ) ? trim( (string) $cells[ $state['map'][ $field ] ] ) : '';
		};

		$zone = wp_timezone();
		if ( '' !== $value( 'timezone' ) ) {
			$zone = ARNSMESU_Bookings_Time::zone( $value( 'timezone' ) );
			if ( null === $zone ) {
				return __( 'The time zone of the row is not known; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
			}
		}
		$start = self::time( $value( 'start' ), $zone );
		if ( ! is_int( $start ) ) {
			return $start;
		}
		$length = (int) $value( 'duration_minutes' );
		if ( '' !== $value( 'end' ) ) {
			$end = self::time( $value( 'end' ), $zone );
			if ( ! is_int( $end ) ) {
				return $end;
			}
		} elseif ( $length > 0 ) {
			$end = $start + $length * MINUTE_IN_SECONDS;
		} else {
			return __( 'The row has no end and no length; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $end <= $start || $end - $start > DAY_IN_SECONDS ) {
			return __( 'The appointment ends before it starts or is longer than 24 hours; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$service = mb_substr( sanitize_text_field( $value( 'service' ) ), 0, 190 );
		if ( '' === $service ) {
			return __( 'The row has no service; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$word   = strtolower( $value( 'status' ) );
		$status = '' === $word ? 'confirmed' : ( isset( self::STATUS_WORDS[ $word ] ) ? self::STATUS_WORDS[ $word ] : '' );
		if ( '' === $status ) {
			return __( 'The status of the row is not known (waiting lists are not imported); it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}

		$id      = '' !== $value( 'import_id' ) ? $value( 'import_id' ) : 'h:' . sha1( implode( '|', array( $start, $service, strtolower( $value( 'client_email' ) ), $value( 'client_last_name' ), $line ) ) );
		$session = $value( 'session_ref' );
		$price   = self::number( $value( 'price' ) );
		$paid    = self::number( $value( 'paid_amount' ) );
		if ( 'paid' === strtolower( $value( 'payment_status' ) ) && '' === $value( 'paid_amount' ) ) {
			$paid = $price;
		}
		return array(
			'ref'     => '' !== $session ? self::ref( 's:', $session ) : self::ref( 'r:', $id ),
			'line'    => $line,
			'service' => $service,
			'start'   => $start,
			'end'     => $end,
			'zone'    => $zone,
			'people'  => array(
				array(
					'ref'    => self::ref( 'r:', $id ),
					'source' => $status,
					'status' => self::PERSON_STATUS[ $status ],
					'seats'  => max( 1, (int) $value( 'persons' ) ),
					'price'  => $price,
					'paid'   => min( $paid, $price ),
					'client' => array(
						'first_name' => $value( 'client_first_name' ),
						'last_name'  => $value( 'client_last_name' ),
						'email'      => $value( 'client_email' ),
						'phone'      => $value( 'client_phone' ),
					),
				),
			),
		);
	}

	/**
	 * Checks or writes one appointment.
	 *
	 * @param array $session  Session record.
	 * @param array $report   Report (changed).
	 * @param array $services Services found or made in this run, by lower-case name (changed).
	 * @param bool  $dry      Dry run.
	 * @param int   $run      Run id.
	 * @return void
	 */
	private static function session( array $session, array &$report, array &$services, $dry, $run ) {
		global $wpdb;
		++$report['counts']['appointments'];
		$past = $session['start'] < time();
		++$report['counts'][ $past ? 'past' : 'future' ];

		$bookings = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$known    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE import_source = %s AND import_id = %s', $bookings, self::SOURCE, $session['ref'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $known ) {
			++$report['counts']['existing'];
			return;
		}
		$people = array();
		foreach ( $session['people'] as $person ) {
			if ( self::attendee_known( $person['ref'] ) ) {
				++$report['counts']['existing'];
				continue;
			}
			$people[] = $person;
		}
		if ( ! $people ) {
			return;
		}
		++$report['counts']['new'];
		$report['counts']['people'] += count( $people );

		$status  = self::session_status( $people );
		$holds   = ! $past && in_array( $status, array( 'pending', 'confirmed' ), true );
		$service = self::service( $session, $services, $report, $dry );
		if ( $dry ) {
			if ( $holds && self::taken( $session, $service ) ) {
				++$report['counts']['conflicts'];
			}
			return;
		}
		if ( empty( $service['id'] ) ) {
			self::problem( $report, $session['line'], __( 'The service of the appointment could not be made; it was skipped.', 'arn-smart-site-utilities-for-elementor' ) );
			return;
		}

		$calendar   = ARNSMESU_Bookings_Calendar::id();
		$context    = array(
			'source' => 'import',
			'notify' => false,
			'run'    => (int) $run,
		);
		$booking_id = 0;
		$first      = -1;
		$conflict   = false;
		foreach ( $people as $index => $person ) {
			$people[ $index ]['client_id'] = self::client( $person['client'] );
			if ( $first < 0 && 'booked' === $person['status'] ) {
				$first = $index;
			}
		}
		if ( $holds && $first >= 0 && 'active' === $service['status'] ) {
			$made = ARNSMESU_Bookings_Engine::reserve(
				array(
					'service_id'     => (int) $service['id'],
					'resource_ids'   => array( $calendar ),
					'start'          => $session['start'],
					'client_id'      => $people[ $first ]['client_id'],
					'seats'          => $people[ $first ]['seats'],
					'status'         => $status,
					'allow_conflict' => true,
					'import'         => array(
						'source' => self::SOURCE,
						'id'     => $session['ref'],
					),
				),
				$context
			);
			if ( ! is_wp_error( $made ) ) {
				$booking_id = (int) $made['booking_id'];
				$conflict   = ! empty( $made['conflict'] );
				self::own_attendee( (int) $made['attendee_id'], $people[ $first ], $run );
				$conflict = self::stretch( $booking_id, $session, $calendar ) || $conflict;
			}
		}
		if ( ! $booking_id ) {
			// History, a session nobody holds, or a future one the engine cannot take
			// (more places than the service offers): written as it was; a future one
			// held this way carries the conflict mark.
			$first      = -1;
			$conflict   = $holds;
			$booking_id = self::insert_booking( $session, $service, $status, $conflict, $calendar, $run );
			if ( ! $booking_id ) {
				self::problem( $report, $session['line'], __( 'The appointment could not be written.', 'arn-smart-site-utilities-for-elementor' ) );
				return;
			}
		}
		foreach ( $people as $index => $person ) {
			if ( $index === $first ) {
				continue;
			}
			if ( $first >= 0 && 'booked' === $person['status'] && 'confirmed' === $status ) {
				$joined = ARNSMESU_Bookings_Engine::join( $booking_id, $person['client_id'], $person['seats'], $context );
				if ( ! is_wp_error( $joined ) ) {
					self::own_attendee( (int) $joined['attendee_id'], $person, $run );
					continue;
				}
				$conflict = true;
			}
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				array(
					'booking_id'  => $booking_id,
					'created_gmt' => gmdate( 'Y-m-d H:i:s' ),
					'updated_gmt' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			self::own_attendee( (int) $wpdb->insert_id, $person, $run );
		}
		self::finalize( $booking_id, $conflict );
		if ( $conflict ) {
			++$report['counts']['conflicts'];
		}
	}

	/**
	 * The service of an appointment by its name (without case); made when the
	 * site has none (on the Calendar, active, seen by staff only).
	 *
	 * @param array $session  Session record.
	 * @param array $services Services of this run (changed).
	 * @param array $report   Report (changed).
	 * @param bool  $dry      Dry run.
	 * @return array Service row (a stand-in with id 0 in a dry run).
	 */
	private static function service( array $session, array &$services, array &$report, $dry ) {
		global $wpdb;
		$key = mb_strtolower( $session['service'] );
		if ( isset( $services[ $key ] ) ) {
			return $services[ $key ];
		}
		$table = ARNSMESU_Bookings_Schema::table( 'services' );
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE LOWER( name ) = %s ORDER BY status = %s DESC, id ASC LIMIT 1', $table, $key, 'active' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $row ) {
			$report['services'][] = $session['service'];
			// A group appointment makes a class: as many places as its first appointment has people.
			$row = array(
				'id'            => 0,
				'name'          => $session['service'],
				'duration'      => (int) round( ( $session['end'] - $session['start'] ) / MINUTE_IN_SECONDS ),
				'buffer_before' => 0,
				'buffer_after'  => 0,
				'capacity'      => max( 1, array_sum( wp_list_pluck( $session['people'], 'seats' ) ) ),
				'status'        => 'active',
			);
			if ( ! $dry ) {
				$now = current_time( 'mysql', true );
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
					$table,
					array(
						'name'        => $row['name'],
						'duration'    => max( 5, $row['duration'] ),
						'capacity'    => $row['capacity'],
						'visibility'  => 'hidden',
						'status'      => 'active',
						'created_gmt' => $now,
						'updated_gmt' => $now,
					)
				);
				$row = ARNSMESU_Bookings_Catalog::service( (int) $wpdb->insert_id );
				$row = $row ? $row : array( 'id' => 0 );
			}
		}
		if ( ! $dry && ! empty( $row['id'] ) ) {
			ARNSMESU_Bookings_Catalog::link( (int) $row['id'], ARNSMESU_Bookings_Calendar::id() );
		}
		$services[ $key ] = $row;
		return $row;
	}

	/**
	 * Whether a future appointment's time is taken on the Calendar now (dry run).
	 *
	 * @param array $session Session record.
	 * @param array $service Service row.
	 * @return bool
	 */
	private static function taken( array $session, array $service ) {
		$calendar = ARNSMESU_Bookings_Calendar::row();
		if ( null === $calendar ) {
			return false;
		}
		$from = $session['start'] - (int) $service['buffer_before'] * MINUTE_IN_SECONDS;
		$to   = $session['end'] + (int) $service['buffer_after'] * MINUTE_IN_SECONDS;
		return ARNSMESU_Bookings_Time::max_overlap( ARNSMESU_Bookings_Engine::busy( (int) $calendar['id'], $from, $to ), $from, $to ) >= max( 1, (int) $calendar['quantity'] );
	}

	/**
	 * Whether this source wrote a person before.
	 *
	 * @param string $ref    Person ref.
	 * @param string $source import_source (the appointments CSV's by default).
	 * @return bool
	 */
	private static function attendee_known( $ref, $source = self::SOURCE ) {
		global $wpdb;
		return 0 < (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE import_source = %s AND import_id = %s', ARNSMESU_Bookings_Schema::table( 'attendees' ), (string) $source, $ref ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * The client of a person (0 when the row names nobody).
	 *
	 * @param array $client first_name, last_name, email, phone.
	 * @return int
	 */
	private static function client( array $client ) {
		if ( '' === implode( '', $client ) ) {
			return 0;
		}
		$id = ARNSMESU_Bookings_Clients::for_import( $client );
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * Writes a person's values and import marks into an attendee row.
	 *
	 * @param int    $attendee_id Attendee.
	 * @param array  $person      Person record (with client_id).
	 * @param int    $run         Run id.
	 * @param string $source      import_source of the row.
	 * @param array  $place       A stay's columns of the place (adults, children, price_lines, unit_label).
	 * @return void
	 */
	private static function own_attendee( $attendee_id, array $person, $run, $source = self::SOURCE, array $place = array() ) {
		global $wpdb;
		$price = round( (float) $person['price'], 4 );
		$paid  = round( (float) $person['paid'], 4 );
		if ( $paid > 0 && $paid + 0.005 >= $price ) {
			$pay_state = 'paid';
		} elseif ( $paid > 0 ) {
			$pay_state = 'deposit';
		} else {
			$pay_state = 'none';
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'attendees' ),
			array_merge(
				array(
					'client_id'     => (int) $person['client_id'],
					'seats'         => (int) $person['seats'],
					'status'        => $person['status'],
					'price'         => $price,
					'pay_state'     => $pay_state,
					'balance'       => 'deposit' === $pay_state ? round( $price - $paid, 4 ) : 0,
					'import_source' => (string) $source,
					'import_id'     => $person['ref'],
					'import_run'    => (int) $run,
					'updated_gmt'   => gmdate( 'Y-m-d H:i:s' ),
				),
				$place
			),
			array( 'id' => (int) $attendee_id )
		);
	}

	/**
	 * Writes a session row and its occupancy on the Calendar without the slot check.
	 *
	 * @param array $session  Session record.
	 * @param array $service  Service row.
	 * @param string $status  Session status.
	 * @param bool  $conflict Conflict mark.
	 * @param int   $calendar Calendar id.
	 * @param int   $run      Run id.
	 * @return int Session id, 0 when it could not be written.
	 */
	private static function insert_booking( array $session, array $service, $status, $conflict, $calendar, $run ) {
		global $wpdb;
		$now  = gmdate( 'Y-m-d H:i:s' );
		$zone = $session['zone'];
		$done = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( 'bookings' ),
			array(
				'service_id'     => (int) $service['id'],
				'start_utc'      => gmdate( 'Y-m-d H:i:s', $session['start'] ),
				'end_utc'        => gmdate( 'Y-m-d H:i:s', $session['end'] ),
				'start_local'    => self::local( $session['start'], $zone ),
				'end_local'      => self::local( $session['end'], $zone ),
				'timezone'       => $zone->getName(),
				'seats_capacity' => max( 1, (int) $service['capacity'] ),
				'seats_taken'    => 0,
				'status'         => $status,
				'source'         => 'import',
				'conflict'       => $conflict ? 1 : 0,
				'created_by'     => get_current_user_id(),
				'import_source'  => self::SOURCE,
				'import_id'      => $session['ref'],
				'import_run'     => (int) $run,
				'created_gmt'    => $now,
				'updated_gmt'    => $now,
			)
		);
		if ( false === $done ) {
			return 0;
		}
		$booking_id = (int) $wpdb->insert_id;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( 'booking_resources' ),
			array(
				'booking_id'      => $booking_id,
				'resource_id'     => (int) $calendar,
				'block_start_utc' => gmdate( 'Y-m-d H:i:s', $session['start'] - (int) $service['buffer_before'] * MINUTE_IN_SECONDS ),
				'block_end_utc'   => gmdate( 'Y-m-d H:i:s', $session['end'] + (int) $service['buffer_after'] * MINUTE_IN_SECONDS ),
			)
		);
		return $booking_id;
	}

	/**
	 * Gives a session the engine booked the file's own length when it differs from
	 * the service's: the end and the occupancy follow.
	 *
	 * @param int   $booking_id Session.
	 * @param array $session    Session record.
	 * @param int   $calendar   Calendar id.
	 * @return bool Whether the longer part overlaps another booking.
	 */
	private static function stretch( $booking_id, array $session, $calendar ) {
		global $wpdb;
		$table = ARNSMESU_Bookings_Schema::table( 'bookings' );
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT b.end_utc, b.timezone, r.block_start_utc, r.block_end_utc FROM %i b INNER JOIN %i r ON r.booking_id = b.id WHERE b.id = %d AND r.resource_id = %d', $table, ARNSMESU_Bookings_Schema::table( 'booking_resources' ), (int) $booking_id, (int) $calendar ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
		if ( ! $row || gmdate( 'Y-m-d H:i:s', $session['end'] ) === $row['end_utc'] ) {
			return false;
		}
		$after     = strtotime( $row['block_end_utc'] . ' UTC' ) - strtotime( $row['end_utc'] . ' UTC' );
		$block_end = $session['end'] + $after;
		$zone      = ARNSMESU_Bookings_Time::zone( $row['timezone'] );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$table,
			array(
				'end_utc'   => gmdate( 'Y-m-d H:i:s', $session['end'] ),
				'end_local' => self::local( $session['end'], null === $zone ? wp_timezone() : $zone ),
			),
			array( 'id' => (int) $booking_id )
		);
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'booking_resources' ),
			array( 'block_end_utc' => gmdate( 'Y-m-d H:i:s', $block_end ) ),
			array(
				'booking_id'  => (int) $booking_id,
				'resource_id' => (int) $calendar,
			)
		);
		$from = strtotime( $row['block_start_utc'] . ' UTC' );
		return ARNSMESU_Bookings_Time::max_overlap( ARNSMESU_Bookings_Engine::busy( (int) $calendar, $from, $block_end, (int) $booking_id ), $from, $block_end ) >= 1;
	}

	/**
	 * After the people of a session were written: places counted again and the conflict mark set.
	 *
	 * @param int  $booking_id Session.
	 * @param bool $conflict   Conflict mark.
	 * @return void
	 */
	private static function finalize( $booking_id, $conflict ) {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( self::SEATED ), '%s' ) );
		$seats = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( SUM( seats ), 0 ) FROM %i WHERE booking_id = %d AND status IN ( {$marks} )", array_merge( array( ARNSMESU_Bookings_Schema::table( 'attendees' ), (int) $booking_id ), self::SEATED ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET seats_taken = %d, seats_capacity = GREATEST( seats_capacity, %d ), conflict = GREATEST( conflict, %d ) WHERE id = %d', ARNSMESU_Bookings_Schema::table( 'bookings' ), $seats, $seats, $conflict ? 1 : 0, (int) $booking_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Status of a session from its people: confirmed while a confirmed place is
	 * booked, pending while only pending places are, completed once someone came
	 * or did not show, cancelled when nobody holds a place.
	 *
	 * @param array[] $people People.
	 * @return string
	 */
	private static function session_status( array $people ) {
		$booked    = false;
		$confirmed = false;
		$came      = false;
		foreach ( $people as $person ) {
			if ( 'booked' === $person['status'] ) {
				$booked    = true;
				$confirmed = $confirmed || 'confirmed' === $person['source'];
			} elseif ( in_array( $person['status'], array( 'attended', 'no_show' ), true ) ) {
				$came = true;
			}
		}
		if ( $booked ) {
			return $confirmed ? 'confirmed' : 'pending';
		}
		return $came ? 'completed' : 'cancelled';
	}

	/* Stays and units ------------------------------------------------------------- */

	/**
	 * What a kept file holds.
	 *
	 * @param array $state State.
	 * @return string appointments, stays or units.
	 */
	private static function kind_of( array $state ) {
		return isset( $state['kind'] ) && isset( self::KINDS[ $state['kind'] ] ) ? (string) $state['kind'] : 'appointments';
	}

	/**
	 * The report of a stays or units file before its rows: the columns that are
	 * not read, and those with values only ARN Smart Vendix imports.
	 *
	 * @param array    $state  State.
	 * @param string[] $counts Count keys.
	 * @return array key, blocked, counts, services (new unit names), problems, notes, unused, more, pro_only.
	 */
	private static function stay_report( array $state, array $counts ) {
		$kind = self::kind_of( $state );
		$pro  = array();
		foreach ( $state['columns'] as $index => $column ) {
			if ( ! in_array( strtolower( $column ), self::PRO_COLUMNS[ $kind ], true ) ) {
				continue;
			}
			foreach ( $state['rows'] as $cells ) {
				if ( isset( $cells[ $index ] ) && '' !== trim( (string) $cells[ $index ] ) ) {
					$pro[ $index ] = $column;
					break;
				}
			}
		}
		return array(
			'key'      => sha1( $state['sha1'] . '|' . wp_json_encode( $state['map'] ) . '|' . $kind ),
			'blocked'  => '',
			'counts'   => array_fill_keys( $counts, 0 ),
			'services' => array(),
			'problems' => array(),
			'notes'    => array(),
			'unused'   => array_values( array_diff_key( $state['columns'], array_flip( $state['map'] ), $pro ) ),
			'more'     => ! empty( $state['more'] ),
			'pro_only' => array_values( $pro ),
		);
	}

	/**
	 * Checks (dry run) or writes the stays of a state, each as a new stay of its unit.
	 *
	 * @param array $state State.
	 * @param bool  $dry   Dry run.
	 * @param int   $run   Run id.
	 * @return array Report (counts: rows, stays, past, future, new, existing, conflicts, skipped, ota, split).
	 */
	private static function process_stays( array $state, $dry, $run ) {
		$report = self::stay_report( $state, array( 'rows', 'stays', 'past', 'future', 'new', 'existing', 'conflicts', 'skipped', 'ota', 'split' ) );
		$map    = $state['map'];
		if ( ! isset( $map['resource'] ) || ! ( isset( $map['check_in'], $map['check_out'] ) || isset( $map['start'], $map['end'] ) ) ) {
			/* translators: %s: names of the missing columns. */
			$report['blocked'] = sprintf( __( 'Choose the columns of: %s.', 'arn-smart-site-utilities-for-elementor' ), 'resource, check_in + check_out / start + end' );
			return $report;
		}
		$units  = array();
		$groups = array();
		foreach ( $state['rows'] as $index => $cells ) {
			++$report['counts']['rows'];
			$record = self::stay_record( $cells, $index + 2, $state );
			if ( is_string( $record ) ) {
				self::problem( $report, $index + 2, $record );
				continue;
			}
			if ( $record['ota'] ) {
				++$report['counts']['ota'];
				continue;
			}
			if ( '' !== $record['booking_ref'] ) {
				$groups[ $record['booking_ref'] ] = isset( $groups[ $record['booking_ref'] ] ) ? $groups[ $record['booking_ref'] ] + 1 : 1;
			}
			self::write_stay( $record, $report, $units, $dry, $run );
		}
		// The free edition books one unit per booking (konaklama-d/PLAN.md H-1).
		$report['counts']['split'] = count(
			array_filter(
				$groups,
				static function ( $units_of_booking ) {
					return $units_of_booking > 1;
				}
			)
		);
		return $report;
	}

	/**
	 * One data row of a stays file as a stay record, or the reason it is skipped.
	 *
	 * @param string[] $cells Cells.
	 * @param int      $line  Row number of the file (the header is 1).
	 * @param array    $state State.
	 * @return array|string
	 */
	private static function stay_record( array $cells, $line, array $state ) {
		if ( count( $cells ) !== count( $state['columns'] ) ) {
			return __( 'The row does not have as many cells as the header; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$value = static function ( $field ) use ( $cells, $state ) {
			return isset( $state['map'][ $field ] ) ? trim( (string) $cells[ $state['map'][ $field ] ] ) : '';
		};
		$resource = mb_substr( sanitize_text_field( $value( 'resource' ) ), 0, 190 );
		if ( '' === $resource ) {
			return __( 'The row has no unit; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$kinds = array_values( array_unique( array_merge( ARNSMESU_Bookings_Catalog::kinds_for_unit( 'night' ), ARNSMESU_Bookings_Catalog::kinds_for_unit( 'day' ) ) ) );
		$kind  = strtolower( $value( 'resource_type' ) );
		$unit  = strtolower( $value( 'unit' ) );
		if ( ( '' !== $kind && ! in_array( $kind, $kinds, true ) ) || ( '' !== $unit && ! in_array( $unit, ARNSMESU_Bookings_Stay::UNITS, true ) ) ) {
			return __( 'The row is not a stay of a unit, vehicle or boat by the night or the day; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$zone = wp_timezone();
		if ( '' !== $value( 'timezone' ) ) {
			$zone = ARNSMESU_Bookings_Time::zone( $value( 'timezone' ) );
			if ( null === $zone ) {
				return __( 'The time zone of the row is not known; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
			}
		}
		$dates = array();
		foreach ( array( 'check_in', 'check_out' ) as $field ) {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value( $field ) );
			if ( '' !== $value( $field ) && ( ! $date || $date->format( 'Y-m-d' ) !== $value( $field ) ) ) {
				return __( 'The check-in or check-out date could not be read (use 2026-12-18); the row was skipped.', 'arn-smart-site-utilities-for-elementor' );
			}
			$dates[ $field ] = $value( $field );
		}
		$times = array(
			'start' => 0,
			'end'   => 0,
		);
		foreach ( array_keys( $times ) as $field ) {
			if ( '' !== $value( $field ) ) {
				$times[ $field ] = self::time( $value( $field ), $zone );
				if ( ! is_int( $times[ $field ] ) ) {
					return $times[ $field ];
				}
			}
		}
		if ( ( '' === $dates['check_in'] || '' === $dates['check_out'] ) && ( ! $times['start'] || ! $times['end'] ) ) {
			return __( 'The row has neither check-in and check-out dates nor start and end times; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$word   = strtolower( $value( 'status' ) );
		$status = '' === $word ? 'confirmed' : ( isset( self::STATUS_WORDS[ $word ] ) ? self::STATUS_WORDS[ $word ] : '' );
		if ( '' === $status ) {
			return __( 'The status of the row is not known (waiting lists are not imported); it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}

		$id       = '' !== $value( 'import_id' ) ? $value( 'import_id' ) : 'h:' . sha1( implode( '|', array( $resource, $dates['check_in'], $dates['check_out'], $value( 'start' ), strtolower( $value( 'client_email' ) ), $value( 'client_last_name' ), $line ) ) );
		$children = max( 0, (int) $value( 'children' ) );
		$persons  = '' !== $value( 'persons' ) ? (int) $value( 'persons' ) : 0;
		$adults   = '' !== $value( 'adults' ) ? max( 1, (int) $value( 'adults' ) ) : max( 1, $persons - $children );
		$word     = str_replace( array( '.', '-', ' ' ), '_', strtolower( $value( 'channel' ) ) );
		$price    = '' !== $value( 'total' ) ? self::number( $value( 'total' ) ) : self::number( $value( 'accommodation_total' ) );
		$paid     = self::number( $value( 'paid_amount' ) );
		if ( 'paid' === strtolower( $value( 'payment_status' ) ) && '' === $value( 'paid_amount' ) ) {
			$paid = $price;
		}
		return array(
			'ref'          => self::ref( 'r:', $id ),
			'line'         => $line,
			'booking_ref'  => $value( 'booking_ref' ),
			'resource'     => $resource,
			'kind'         => '' === $kind ? 'unit' : $kind,
			'unit'         => $unit,
			'zone'         => $zone,
			'zone_name'    => '' !== $value( 'timezone' ) ? $zone->getName() : '',
			'checkin'      => $dates['check_in'],
			'checkout'     => $dates['check_out'],
			'start'        => $times['start'],
			'end'          => $times['end'],
			'source'       => $status,
			'adults'       => $adults,
			'children'     => $children,
			'unit_label'   => mb_substr( sanitize_text_field( $value( 'unit_number' ) ), 0, 64 ),
			'ota'          => in_array( $word, self::OTA_WORDS, true ),
			'channel'      => in_array( $word, array( '', 'direct' ), true ) ? 'direct' : 'other',
			'external_ref' => substr( sanitize_text_field( $value( 'channel_ref' ) ), 0, 64 ),
			'price'        => $price,
			'paid'         => min( $paid, $price ),
			'client'       => array(
				'first_name' => $value( 'client_first_name' ),
				'last_name'  => $value( 'client_last_name' ),
				'email'      => $value( 'client_email' ),
				'phone'      => $value( 'client_phone' ),
			),
		);
	}

	/**
	 * Checks or writes one new stay of a unit.
	 *
	 * @param array $record Stay record.
	 * @param array $report Report (changed).
	 * @param array $units  Units and plans found or made in this run (changed).
	 * @param bool  $dry    Dry run.
	 * @param int   $run    Run id.
	 * @return void
	 */
	private static function write_stay( array $record, array &$report, array &$units, $dry, $run ) {
		global $wpdb;
		if ( self::attendee_known( $record['ref'], self::KINDS['stays'] ) ) {
			++$report['counts']['existing'];
			return;
		}
		$unit = self::stay_unit( $record, $units, $report, $dry );
		if ( is_string( $unit ) ) {
			self::problem( $report, $record['line'], $unit );
			return;
		}
		$range = self::stay_range( $record, $unit );
		if ( is_wp_error( $range ) ) {
			self::problem( $report, $record['line'], __( 'The dates of the stay could not be read, end before they start or cover more than 365 nights or days; it was skipped.', 'arn-smart-site-utilities-for-elementor' ) );
			return;
		}
		$past = $range['end'] <= time();
		++$report['counts']['stays'];
		++$report['counts'][ $past ? 'past' : 'future' ];
		++$report['counts']['new'];

		$person = array(
			'ref'    => $record['ref'],
			'source' => $record['source'],
			'status' => self::PERSON_STATUS[ $record['source'] ],
			'seats'  => $record['adults'] + $record['children'],
			'price'  => $record['price'],
			'paid'   => $record['paid'],
		);
		$status = self::session_status( array( $person ) );
		$holds  = ! $past && in_array( $status, array( 'pending', 'confirmed' ), true );
		$fits   = ! is_wp_error( ARNSMESU_Bookings_Stay::check_guests( $unit['row'], $record['adults'], $record['children'] ) );
		if ( $dry ) {
			if ( $holds && (int) $unit['row']['id'] > 0 && ( ! $fits || self::unit_taken( $unit['row'], $range ) ) ) {
				++$report['counts']['conflicts'];
			}
			return;
		}

		$person['client_id'] = self::client( $record['client'] );
		$place               = array(
			'adults'      => $record['adults'],
			'children'    => $record['children'],
			'price_lines' => wp_json_encode( self::stay_lines( $record['price'], $range ) ),
			'unit_label'  => $record['unit_label'],
		);
		$booking_id          = 0;
		$attendee_id         = 0;
		$conflict            = false;
		if ( $holds && $fits && 'active' === $unit['row']['status'] && 'active' === $unit['plan']['status'] ) {
			$made = ARNSMESU_Bookings_Engine::reserve(
				array(
					'service_id'     => (int) $unit['plan']['id'],
					'resource_ids'   => array( (int) $unit['row']['id'] ),
					'start'          => $range['start'],
					'end'            => $range['end'],
					'block_start'    => $range['block_start'],
					'block_end'      => $range['block_end'],
					'client_id'      => $person['client_id'],
					'seats'          => $person['seats'],
					'status'         => $status,
					'allow_conflict' => true,
					'import'         => array(
						'source' => self::KINDS['stays'],
						'id'     => $record['ref'],
					),
					'price'          => $record['price'],
					'place'          => $place,
					'channel'        => $record['channel'],
					'external_ref'   => $record['external_ref'],
				),
				array(
					'source' => 'import',
					'notify' => false,
					'run'    => (int) $run,
				)
			);
			if ( ! is_wp_error( $made ) ) {
				$booking_id  = (int) $made['booking_id'];
				$attendee_id = (int) $made['attendee_id'];
				$conflict    = ! empty( $made['conflict'] );
			}
		}
		if ( ! $booking_id ) {
			// History, a stay nobody holds, or an upcoming one the engine cannot take (more guests
			// than the unit takes, a switched-off unit): written as it was; held with the conflict mark.
			$conflict   = $holds;
			$booking_id = self::insert_stay( $record, $unit, $range, $status, $conflict, $run );
			if ( ! $booking_id ) {
				self::problem( $report, $record['line'], __( 'The stay could not be written.', 'arn-smart-site-utilities-for-elementor' ) );
				return;
			}
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				array(
					'booking_id'  => $booking_id,
					'created_gmt' => gmdate( 'Y-m-d H:i:s' ),
					'updated_gmt' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			$attendee_id = (int) $wpdb->insert_id;
		}
		self::own_attendee( $attendee_id, $person, $run, self::KINDS['stays'], $place );
		self::finalize( $booking_id, $conflict );
		if ( $conflict ) {
			++$report['counts']['conflicts'];
		}
	}

	/**
	 * The unit of a stay by its name (without case), with the plan its stays are
	 * booked through: the unit's own plan of that unit, else a hidden plan named
	 * after it; a unit the site does not have is made (a stand-in in a dry run).
	 *
	 * @param array $record Stay record.
	 * @param array $units  Units and plans of this run (changed).
	 * @param array $report Report (changed).
	 * @param bool  $dry    Dry run.
	 * @return array|string row, plan, unit (night|day); or the reason the stay is skipped.
	 */
	private static function stay_unit( array $record, array &$units, array &$report, $dry ) {
		global $wpdb;
		$kinds = array_values( array_unique( array_merge( ARNSMESU_Bookings_Catalog::kinds_for_unit( 'night' ), ARNSMESU_Bookings_Catalog::kinds_for_unit( 'day' ) ) ) );
		$name  = mb_strtolower( $record['resource'] );
		if ( ! isset( $units[ $name ] ) ) {
			$marks = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
			$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE LOWER( name ) = %s AND kind IN ( {$marks} ) ORDER BY status = %s DESC, id ASC LIMIT 1", array_merge( array( ARNSMESU_Bookings_Schema::table( 'resources' ), $name ), $kinds, array( 'active' ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; placeholders only.
			if ( ! $row ) {
				$report['services'][] = $record['resource'];
				$row                  = array(
					'id'       => 0,
					'kind'     => $record['kind'],
					'name'     => $record['resource'],
					'timezone' => $record['zone_name'],
					'quantity' => 1,
					'status'   => 'active',
					'settings' => null,
				);
				if ( ! $dry ) {
					$id = ARNSMESU_Bookings_Catalog::save_unit(
						array(
							'name'     => $record['resource'],
							'kind'     => $record['kind'],
							'quantity' => 1,
							'status'   => 'active',
						)
					);
					if ( is_wp_error( $id ) ) {
						return __( 'The unit of the stay could not be made; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
					}
					$wpdb->update( ARNSMESU_Bookings_Schema::table( 'resources' ), array( 'timezone' => $record['zone_name'] ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
					$row = ARNSMESU_Bookings_Catalog::resource( (int) $id );
				}
			}
			$units[ $name ] = array(
				'row'   => $row,
				'plans' => array(),
			);
		}
		$row      = $units[ $name ]['row'];
		$registry = ARNSMESU_Bookings_Catalog::resource_kinds();
		$allowed  = array_values( array_intersect( isset( $registry[ $row['kind'] ]['units'] ) ? (array) $registry[ $row['kind'] ]['units'] : array(), ARNSMESU_Bookings_Stay::UNITS ) );
		$type     = '' !== $record['unit'] ? $record['unit'] : ( $allowed ? $allowed[0] : '' );
		if ( ! in_array( $type, $allowed, true ) ) {
			return __( 'The unit of the stay is not booked by the night or the day as the row says; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( ! isset( $units[ $name ]['plans'][ $type ] ) ) {
			$plan = null;
			foreach ( (int) $row['id'] > 0 ? ARNSMESU_Bookings_Stay::plans( (int) $row['id'], false ) : array() as $candidate ) {
				if ( $type === (string) $candidate['unit'] ) {
					$plan = $candidate;
					break;
				}
			}
			if ( null === $plan && ( $dry || ! (int) $row['id'] ) ) {
				$plan = array(
					'id'            => 0,
					'unit'          => $type,
					'status'        => 'active',
					'buffer_before' => 0,
					'buffer_after'  => 0,
				);
			} elseif ( null === $plan ) {
				$id = ARNSMESU_Bookings_Catalog::save_plan(
					array(
						'name'        => $row['name'],
						'unit'        => $type,
						'resource_id' => (int) $row['id'],
						'visibility'  => 'hidden',
						'status'      => 'active',
					)
				);
				if ( is_wp_error( $id ) ) {
					return __( 'The plan of the stay\'s unit could not be made; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
				}
				$plan = ARNSMESU_Bookings_Catalog::service( (int) $id );
			}
			$units[ $name ]['plans'][ $type ] = $plan;
		}
		return array(
			'row'  => $row,
			'plan' => $units[ $name ]['plans'][ $type ],
			'unit' => $type,
		);
	}

	/**
	 * The range of a stay: nights from its dates (or its times' local dates), days from its times.
	 *
	 * @param array $record Stay record.
	 * @param array $unit   stay_unit().
	 * @return array|WP_Error ARNSMESU_Bookings_Stay_Availability::range().
	 */
	private static function stay_range( array $record, array $unit ) {
		$zone  = ARNSMESU_Bookings_Calendar::zone( $unit['row'] );
		$local = static function ( $time, $format ) use ( $zone ) {
			return ( new DateTimeImmutable( '@' . (int) $time ) )->setTimezone( $zone )->format( $format );
		};
		if ( 'night' === $unit['unit'] ) {
			$dates = array(
				'checkin'  => $record['checkin'],
				'checkout' => $record['checkout'],
			);
			if ( ( '' === $dates['checkin'] || '' === $dates['checkout'] ) && $record['start'] && $record['end'] ) {
				$dates = array(
					'checkin'  => $local( $record['start'], 'Y-m-d' ),
					'checkout' => $local( $record['end'], 'Y-m-d' ),
				);
			}
		} else {
			if ( ! $record['start'] || ! $record['end'] ) {
				return new WP_Error( 'bookings_dates' );
			}
			$dates = array(
				'pickup' => $local( $record['start'], 'Y-m-d H:i' ),
				'return' => $local( $record['end'], 'Y-m-d H:i' ),
			);
		}
		return ARNSMESU_Bookings_Stay_Availability::range( $unit['plan'], $unit['row'], $dates );
	}

	/**
	 * The breakdown a stay keeps (attendees.price_lines): the file's total spread over
	 * the nights or days, as the stay's price, never worked out from the rates.
	 *
	 * @param float $total Total.
	 * @param array $range range().
	 * @return array
	 */
	private static function stay_lines( $total, array $range ) {
		$total = round( (float) $total, 4 );
		$count = max( 1, count( $range['dates'] ) );
		$each  = round( $total / $count, 4 );
		$lines = array();
		foreach ( array_values( $range['dates'] ) as $index => $date ) {
			$amount  = $index === $count - 1 ? round( $total - $each * ( $count - 1 ), 4 ) : $each;
			$lines[] = array(
				'date'     => $date,
				'rule'     => 0,
				'name'     => '',
				'base'     => $amount,
				'adults'   => 0,
				'children' => 0,
				'amount'   => $amount,
			);
		}
		return array(
			'v'            => 1,
			'unit'         => $range['unit'],
			'count'        => $count,
			'currency'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'lines'        => $lines,
			'extras'       => array(),
			'fees'         => array(),
			'subtotal'     => $total,
			'extras_total' => 0,
			'fees_total'   => 0,
			'total'        => $total,
		);
	}

	/**
	 * Whether a unit has no free one for a stay's range now (dry run).
	 *
	 * @param array $resource Unit row.
	 * @param array $range    range().
	 * @return bool
	 */
	private static function unit_taken( array $resource, array $range ) {
		$busy = ARNSMESU_Bookings_Engine::busy( (int) $resource['id'], $range['block_start'], $range['block_end'] );
		return ARNSMESU_Bookings_Time::max_overlap( $busy, $range['block_start'], $range['block_end'] ) >= max( 1, (int) $resource['quantity'] );
	}

	/**
	 * Writes a stay's session and its occupancy without the engine.
	 *
	 * @param array  $record   Stay record.
	 * @param array  $unit     stay_unit().
	 * @param array  $range    range().
	 * @param string $status   Session status.
	 * @param bool   $conflict Conflict mark.
	 * @param int    $run      Run id.
	 * @return int Session id, 0 when it could not be written.
	 */
	private static function insert_stay( array $record, array $unit, array $range, $status, $conflict, $run ) {
		global $wpdb;
		$now  = gmdate( 'Y-m-d H:i:s' );
		$zone = ARNSMESU_Bookings_Time::zone( (string) $range['zone'] );
		$zone = null === $zone ? wp_timezone() : $zone;
		$done = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( 'bookings' ),
			array(
				'service_id'     => (int) $unit['plan']['id'],
				'start_utc'      => gmdate( 'Y-m-d H:i:s', $range['start'] ),
				'end_utc'        => gmdate( 'Y-m-d H:i:s', $range['end'] ),
				'start_local'    => self::local( $range['start'], $zone ),
				'end_local'      => self::local( $range['end'], $zone ),
				'timezone'       => $zone->getName(),
				'seats_capacity' => max( 1, $record['adults'] + $record['children'] ),
				'seats_taken'    => 0,
				'status'         => $status,
				'source'         => 'import',
				'channel'        => $record['channel'],
				'external_ref'   => $record['external_ref'],
				'conflict'       => $conflict ? 1 : 0,
				'created_by'     => get_current_user_id(),
				'import_source'  => self::KINDS['stays'],
				'import_id'      => $record['ref'],
				'import_run'     => (int) $run,
				'created_gmt'    => $now,
				'updated_gmt'    => $now,
			)
		);
		if ( false === $done ) {
			return 0;
		}
		$booking_id = (int) $wpdb->insert_id;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Bookings_Schema::table( 'booking_resources' ),
			array(
				'booking_id'      => $booking_id,
				'resource_id'     => (int) $unit['row']['id'],
				'block_start_utc' => gmdate( 'Y-m-d H:i:s', $range['block_start'] ),
				'block_end_utc'   => gmdate( 'Y-m-d H:i:s', $range['block_end'] ),
			)
		);
		return $booking_id;
	}

	/**
	 * Checks or writes the units of a state, each as a new unit with its plan and prices.
	 *
	 * @param array $state State.
	 * @param bool  $dry   Dry run.
	 * @param int   $run   Run id.
	 * @return array Report (counts: rows, new, existing, skipped).
	 */
	private static function process_units( array $state, $dry, $run ) {
		$report = self::stay_report( $state, array( 'rows', 'new', 'existing', 'skipped' ) );
		if ( ! isset( $state['map']['name'] ) ) {
			/* translators: %s: names of the missing columns. */
			$report['blocked'] = sprintf( __( 'Choose the columns of: %s.', 'arn-smart-site-utilities-for-elementor' ), 'name' );
			return $report;
		}
		$names = array();
		foreach ( $state['rows'] as $index => $cells ) {
			++$report['counts']['rows'];
			$unit = self::unit_record( $cells, $index + 2, $state );
			if ( is_string( $unit ) ) {
				self::problem( $report, $index + 2, $unit );
				continue;
			}
			$key = mb_strtolower( $unit['name'] );
			if ( isset( $names[ $key ] ) || self::unit_known( $unit ) ) {
				++$report['counts']['existing'];
				continue;
			}
			$names[ $key ] = true;
			++$report['counts']['new'];
			if ( ! $dry ) {
				self::write_unit( $unit, $report, $run );
			}
		}
		return $report;
	}

	/**
	 * One data row of a units file as a unit record, or the reason it is skipped.
	 *
	 * @param string[] $cells Cells.
	 * @param int      $line  Row number of the file (the header is 1).
	 * @param array    $state State.
	 * @return array|string
	 */
	private static function unit_record( array $cells, $line, array $state ) {
		if ( count( $cells ) !== count( $state['columns'] ) ) {
			return __( 'The row does not have as many cells as the header; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$value = static function ( $field ) use ( $cells, $state ) {
			return isset( $state['map'][ $field ] ) ? trim( (string) $cells[ $state['map'][ $field ] ] ) : '';
		};
		$name = mb_substr( sanitize_text_field( $value( 'name' ) ), 0, 190 );
		if ( '' === $name ) {
			return __( 'The row has no name; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$kinds = ARNSMESU_Bookings_Catalog::resource_kinds();
		$kind  = '' !== $value( 'resource_type' ) ? strtolower( $value( 'resource_type' ) ) : 'unit';
		$types = isset( $kinds[ $kind ]['units'] ) ? array_values( array_intersect( (array) $kinds[ $kind ]['units'], ARNSMESU_Bookings_Stay::UNITS ) ) : array();
		$type  = '' !== $value( 'unit' ) ? strtolower( $value( 'unit' ) ) : ( $types ? $types[0] : '' );
		if ( ! $types || ! in_array( $type, $types, true ) ) {
			return __( 'The row is not a unit, vehicle or boat booked by the night or the day; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$zone = '' !== $value( 'timezone' ) ? ARNSMESU_Bookings_Time::zone( $value( 'timezone' ) ) : null;
		if ( '' !== $value( 'timezone' ) && null === $zone ) {
			return __( 'The time zone of the row is not known; it was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		$numbers = array_filter( array_map( 'trim', explode( '|', $value( 'unit_numbers' ) ) ), 'strlen' );
		$status  = strtolower( $value( 'status' ) );
		return array(
			'ref'      => self::ref( 'u:', '' !== $value( 'import_id' ) ? $value( 'import_id' ) : 'h:' . sha1( $name ) ),
			'line'     => $line,
			'name'     => $name,
			'kind'     => $kind,
			'unit'     => $type,
			'quantity' => '' !== $value( 'quantity' ) ? (int) $value( 'quantity' ) : max( 1, count( $numbers ) ),
			'timezone' => null === $zone ? '' : $zone->getName(),
			'base'     => '' !== $value( 'base_price' ) ? (string) self::number( $value( 'base_price' ) ) : '',
			'weekend'  => '' !== $value( 'weekend_price' ) ? (string) self::number( $value( 'weekend_price' ) ) : '',
			'status'   => in_array( $status, array( 'inactive', 'disabled', 'off', 'no', '0' ), true ) ? 'inactive' : 'active',
			'settings' => array(
				'checkin'      => $value( 'check_in_time' ),
				'checkout'     => $value( 'check_out_time' ),
				'max_adults'   => $value( 'adults_max' ),
				'max_children' => $value( 'children_max' ),
				'max_guests'   => $value( 'persons_max' ),
			),
		);
	}

	/**
	 * Whether the site has a unit the import wrote before (the same import id) or one with the same name.
	 *
	 * @param array $unit Unit record.
	 * @return bool
	 */
	private static function unit_known( array $unit ) {
		global $wpdb;
		$kinds = array_values( array_unique( array_merge( ARNSMESU_Bookings_Catalog::kinds_for_unit( 'night' ), ARNSMESU_Bookings_Catalog::kinds_for_unit( 'day' ) ) ) );
		$marks = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		return 0 < (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE ( import_source = %s AND import_id = %s ) OR ( LOWER( name ) = %s AND kind IN ( {$marks} ) ) LIMIT 1", array_merge( array( ARNSMESU_Bookings_Schema::table( 'resources' ), self::KINDS['units'], $unit['ref'], mb_strtolower( $unit['name'] ) ), $kinds ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; placeholders only.
	}

	/**
	 * Writes a new unit: its settings, its plan at the base price, its base and weekend price.
	 *
	 * @param array $unit   Unit record.
	 * @param array $report Report (changed).
	 * @param int   $run    Run id.
	 * @return void
	 */
	private static function write_unit( array $unit, array &$report, $run ) {
		global $wpdb;
		$id = ARNSMESU_Bookings_Catalog::save_unit(
			array(
				'name'     => $unit['name'],
				'kind'     => $unit['kind'],
				'quantity' => $unit['quantity'],
				'status'   => $unit['status'],
			)
		);
		if ( is_wp_error( $id ) ) {
			self::problem( $report, $unit['line'], __( 'The unit could not be written.', 'arn-smart-site-utilities-for-elementor' ) );
			return;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'resources' ),
			array(
				'timezone'      => $unit['timezone'],
				'import_source' => self::KINDS['units'],
				'import_id'     => $unit['ref'],
				'import_run'    => (int) $run,
			),
			array( 'id' => (int) $id )
		);
		$settings = array_filter(
			$unit['settings'],
			static function ( $value ) {
				return '' !== $value;
			}
		);
		if ( is_wp_error( ARNSMESU_Bookings_Stay::save_settings( (int) $id, $settings ) ) ) {
			unset( $settings['checkin'], $settings['checkout'] );
			ARNSMESU_Bookings_Stay::save_settings( (int) $id, $settings );
			/* translators: %d: row number. */
			$report['notes'][] = sprintf( __( 'Row %d: the check-in and check-out times could not be used; the site\'s times apply.', 'arn-smart-site-utilities-for-elementor' ), $unit['line'] );
		}
		$plan = ARNSMESU_Bookings_Catalog::save_plan(
			array(
				'name'        => $unit['name'],
				'unit'        => $unit['unit'],
				'resource_id' => (int) $id,
				'price'       => '' !== $unit['base'] ? $unit['base'] : 0,
				'visibility'  => 'public',
				'status'      => 'active',
			)
		);
		if ( ! is_wp_error( $plan ) ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				ARNSMESU_Bookings_Schema::table( 'services' ),
				array(
					'import_source' => self::KINDS['units'],
					'import_id'     => self::ref( 'p:', substr( $unit['ref'], 2 ) ),
					'import_run'    => (int) $run,
				),
				array( 'id' => (int) $plan )
			);
		}
		ARNSMESU_Bookings_Rates::save_prices( (int) $id, $unit['base'], $unit['weekend'], $unit['unit'] );
	}

	/* Helpers ------------------------------------------------------------------- */

	/**
	 * A start or end cell as a UTC timestamp, or the reason it cannot be used.
	 *
	 * @param string       $text Cell (ISO 8601).
	 * @param DateTimeZone $zone Zone of a time without offset.
	 * @return int|string
	 */
	private static function time( $text, DateTimeZone $zone ) {
		$invalid = __( 'The date or time could not be read (use 2026-12-03T15:30 or 2026-12-03 15:30); the row was skipped.', 'arn-smart-site-utilities-for-elementor' );
		// An offset is at most 14 hours and its minutes run to 59: a larger one is not read (DateTimeZone would shift or refuse it).
		if ( 1 !== preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(?::(\d{2}))?(?:\.\d+)?\s*(Z|[+\-](?:0\d|1[0-4]):?[0-5]\d)?$/i', trim( (string) $text ), $parts ) ) {
			return $invalid;
		}
		$local = $parts[1] . ' ' . $parts[2] . ':' . ( isset( $parts[3] ) && '' !== $parts[3] ? $parts[3] : '00' );
		if ( ! empty( $parts[4] ) ) {
			$offset = 'Z' === strtoupper( $parts[4] ) ? '+00:00' : substr( $parts[4], 0, 3 ) . ':' . substr( str_replace( ':', '', $parts[4] ), 3, 2 );
			$zone   = new DateTimeZone( $offset );
		}
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $local, $zone );
		if ( ! $moment ) {
			return $invalid;
		}
		if ( $moment->format( 'Y-m-d H:i:s' ) !== $local ) {
			return __( 'The time does not exist on that day (clocks went forward); the row was skipped.', 'arn-smart-site-utilities-for-elementor' );
		}
		return $moment->getTimestamp();
	}

	/**
	 * Wall-clock time of a UTC timestamp.
	 *
	 * @param int          $time UTC timestamp.
	 * @param DateTimeZone $zone Time zone.
	 * @return string Y-m-d H:i:s
	 */
	private static function local( $time, DateTimeZone $zone ) {
		return ( new DateTimeImmutable( '@' . (int) $time ) )->setTimezone( $zone )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * An amount: "30", "30.50", "30,50", "1.234,50", "1,234.50", "1.500", "1,500,000" or
	 * with a currency sign. One kind of separator that groups the digits by three is the
	 * thousands separator, unless it comes once and the shop's prices have three decimals.
	 *
	 * @param string $value Cell.
	 * @return float
	 */
	private static function number( $value ) {
		$value = preg_replace( '/[^0-9.,\-]/', '', (string) $value );
		if ( '' === $value ) {
			return 0.0;
		}
		$dot   = strrpos( $value, '.' );
		$comma = strrpos( $value, ',' );
		if ( false !== $dot && false !== $comma ) {
			$decimal = $dot > $comma ? '.' : ',';
			$value   = str_replace( '.' === $decimal ? ',' : '.', '', $value );
			$value   = str_replace( ',', '.', $value );
		} elseif ( false !== $dot || false !== $comma ) {
			$separator = false !== $dot ? '.' : ',';
			$grouped   = 1 === preg_match( '/^-?[1-9]\d{0,2}(?:' . preg_quote( $separator, '/' ) . '\d{3})+$/', $value );
			$decimals  = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
			if ( $grouped && ( substr_count( $value, $separator ) > 1 || 3 !== $decimals ) ) {
				$value = str_replace( $separator, '', $value );
			} else {
				$value = str_replace( ',', '.', $value );
			}
		}
		return max( 0.0, (float) $value );
	}

	/**
	 * A ref with a prefix, at most 64 characters (a longer id is replaced by its SHA-1).
	 *
	 * @param string $prefix Prefix.
	 * @param string $id     Id of the file.
	 * @return string
	 */
	private static function ref( $prefix, $id ) {
		$id = (string) $id;
		return strlen( $prefix . $id ) > 64 ? $prefix . sha1( $id ) : $prefix . $id;
	}

	/**
	 * The column map a header gives: a column named as the field (without case).
	 *
	 * @param string[] $columns Header.
	 * @param string   $kind    What the file holds (KINDS).
	 * @return array<string,int>
	 */
	private static function default_map( array $columns, $kind ) {
		$lower = array_map( 'strtolower', $columns );
		$map   = array();
		foreach ( array_keys( self::fields( $kind ) ) as $field ) {
			$index = array_search( $field, $lower, true );
			if ( false !== $index ) {
				$map[ $field ] = (int) $index;
			}
		}
		return $map;
	}

	/**
	 * The separator of a CSV header line: the one of , ; tab | that appears most outside quotes.
	 *
	 * @param string $line Header line.
	 * @return string
	 */
	private static function delimiter( $line ) {
		$bare   = (string) preg_replace( '/"[^"]*"/', '', (string) $line );
		$best   = ',';
		$counts = 0;
		foreach ( array( ',', ';', "\t", '|' ) as $candidate ) {
			$found = substr_count( $bare, $candidate );
			if ( $found > $counts ) {
				$best   = $candidate;
				$counts = $found;
			}
		}
		return $best;
	}

	/**
	 * Text that is not valid UTF-8, read as Windows-1252.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function from_windows_1252( $text ) {
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return (string) mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
		}
		// Without mbstring: the Latin-1 part of Windows-1252 (one byte, one code point).
		return (string) preg_replace_callback(
			'/[\x80-\xFF]/',
			static function ( $byte ) {
				$code = ord( $byte[0] );
				return chr( 0xC0 | ( $code >> 6 ) ) . chr( 0x80 | ( $code & 0x3F ) );
			},
			$text
		);
	}

	/**
	 * Notes a problem of a row (its number and a fixed message, no personal data).
	 *
	 * @param array  $report  Report (changed).
	 * @param int    $line    Row number.
	 * @param string $message Message.
	 * @return void
	 */
	private static function problem( array &$report, $line, $message ) {
		++$report['counts']['skipped'];
		if ( count( $report['problems'] ) < self::PROBLEM_LIMIT ) {
			$report['problems'][] = array(
				'line'    => (int) $line,
				'message' => (string) $message,
			);
		}
	}

	/**
	 * Transient of the current user's waiting upload.
	 *
	 * @return string
	 */
	private static function state_key() {
		return 'arnsmesu_bk_import_' . get_current_user_id();
	}
}
