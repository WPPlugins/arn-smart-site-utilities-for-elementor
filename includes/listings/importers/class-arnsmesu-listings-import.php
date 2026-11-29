<?php
/**
 * Listings CSV import (VDX-F-074): new listings of one listing type from a CSV file.
 *
 * The flow (screens in ARNSMESU_Listings_Import_Admin, under each listing type's menu):
 *
 *   upload    the CSV (at most 20 MB) is kept under a random name in a private folder of
 *             the uploads (uploads/arnsmesu-private/imports/, never served) until the import
 *             ends, is cancelled or waits a day without activity;
 *   mapping   column => target (ARNSMESU_Listings_Import_Records), found from the column
 *             names and changeable; the options (default status, owner of rows without a
 *             known user, images, redirects, decimal comma, image limits);
 *   dry       the whole file is read in steps and nothing is written: counts (new, already
 *             imported, other type, left out), the first problems (row, column, code; never
 *             the value), the terms that would be made, the image hosts;
 *   review    the report; the import starts only when the administrator confirms it
 *             (and the missing terms are made only when they say so);
 *   write     rows become new listings in steps of at most 25 rows and 12 seconds; a row
 *             whose key is already a listing of the type is left alone (never updated);
 *   media     remote images are fetched one at a time in steps of 15 seconds
 *             (ARNSMESU_Listings_Import_Media); a failed image never stops the import;
 *   done      the report stays until the next import; the file is deleted.
 *
 * One import at a time per site: the import is one option (RUN_OPTION) and every step
 * runs under a lock row (LOCK_OPTION, an INSERT IGNORE). Steps come from the screen while
 * it is open (admin-ajax, or a button without JavaScript); when it is closed, the cron
 * event CRON goes on (a single event, planned only while an import runs or waits). Nothing
 * runs on a visitor's request except the 301 redirect of an old address on a 404.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Import {

	/** Option (not autoloaded): the import of the site. */
	const RUN_OPTION = 'arnsmesu_listings_import_run';

	/** Option row used as the lock of a step ("<until>|<token>"). */
	const LOCK_OPTION = 'arnsmesu_listings_import_lock';

	/** Option (not autoloaded): short hashes of the keys a dry run has seen (repeated keys). */
	const SEEN_OPTION = 'arnsmesu_listings_import_seen';

	/** Cron hook (single events) that goes on with an import or removes a stale one. */
	const CRON = 'arnsmesu_listings_import';

	/** Folder of private files in the uploads (shared with the résumés of job applications). */
	const PRIVATE_DIR = 'arnsmesu-private';

	/** Folder of the CSV files of imports inside PRIVATE_DIR. */
	const FILES_DIR = 'imports';

	/** Seconds of a step that reads or writes rows. */
	const BUDGET = 12;

	/** Seconds of a step that fetches images. */
	const MEDIA_BUDGET = 15;

	/** Rows of a dry run step. */
	const DRY_ROWS = 250;

	/** Rows of a writing step. */
	const WRITE_ROWS = 25;

	/** Seconds a lock holds (longer than any step). */
	const LOCK_TTL = 90;

	/**
	 * Steps that may start at the same row, or tries of one image, before it is left out: a
	 * row or an image that makes PHP stop (time or memory) never holds an import forever.
	 */
	const TRIES = 3;

	/** Seconds the end of an import may spend giving waiting listings their fetched images. */
	const FINISH_BUDGET = 10;

	/** Seconds without a step from the screen after which the cron event goes on. */
	const IDLE = 90;

	/** Seconds without activity after which an import that waits is removed with its file. */
	const KEEP = DAY_IN_SECONDS;

	/** Problems kept for the report. */
	const PROBLEMS_MAX = 20;

	/** Term paths kept for the report. */
	const TERMS_MAX = 200;

	/** Image hosts kept for the report. */
	const HOSTS_MAX = 10;

	/** Phases in which steps run. */
	const ACTIVE = array( 'dry', 'write', 'media' );

	/** Phases that wait for the administrator. */
	const WAITING = array( 'mapping', 'review' );

	/** Counters of a dry run and of an import. */
	const COUNTERS = array( 'rows', 'new', 'exists', 'other', 'invalid', 'duplicates', 'created', 'failed', 'owners', 'terms_made', 'redirects', 'linked', 'remote', 'queued', 'fetched', 'image_failed', 'problems' );

	/**
	 * Hooks on every request: the cron event (also while the module is off, so an import
	 * left behind removes its file); the screens and the redirects while the module runs.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		add_action( 'arnsmesu/listings/boot', array( __CLASS__, 'start' ) );
	}

	/**
	 * arnsmesu/listings/boot: the screens in wp-admin, the redirects of old addresses on
	 * the front end.
	 *
	 * @return void
	 */
	public static function start() {
		if ( is_admin() ) {
			ARNSMESU_Listings_Import_Admin::hooks();
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old' ), 1 );
	}

	/**
	 * Whether a user may import listings of a type: an administrator, or a user who may edit
	 * and publish others' listings of the type and upload files.
	 *
	 * @param string   $post_type Post type (an active listing type).
	 * @param int|null $user_id   User; null for the current user.
	 * @return bool
	 */
	public static function can_import( $post_type, $user_id = null ) {
		$object  = get_post_type_object( (string) $post_type );
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( ! $object || $user_id < 1 || null === ARNSMESU_Listings::profile( (string) $post_type ) ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		return user_can( $user_id, $object->cap->edit_others_posts ) && user_can( $user_id, $object->cap->publish_posts ) && user_can( $user_id, 'upload_files' );
	}

	/* The import's state ------------------------------------------------------------------ */

	/**
	 * The import of the site, read from the database (not from this request's cache).
	 *
	 * @return array Empty when there is none.
	 */
	public static function run() {
		wp_cache_delete( self::RUN_OPTION, 'options' );
		$run = get_option( self::RUN_OPTION, array() );

		return is_array( $run ) && isset( $run['id'], $run['phase'], $run['post_type'] ) ? $run : array();
	}

	/**
	 * Stores the import with the time of this activity.
	 *
	 * @param array $run Import.
	 * @return void
	 */
	private static function save( array $run ) {
		$run['updated'] = time();
		update_option( self::RUN_OPTION, $run, false );
	}

	/**
	 * An import with its counters, report and reading position set back to the start.
	 *
	 * @param array $run Import.
	 * @return array
	 */
	private static function fresh( array $run ) {
		$run['offset']     = (int) $run['start'];
		$run['line']       = 1;
		$run['counts']     = array_fill_keys( self::COUNTERS, 0 );
		$run['problems']   = array();
		$run['terms']      = array();
		$run['terms_more'] = false;
		$run['hosts']      = array();
		$run['bytes']      = 0;
		$run['tries']      = 0;
		$run['tries_at']   = -1;

		return $run;
	}

	/**
	 * Takes the lock of a step.
	 *
	 * @return string The lock value to give back to unlock(); '' when another step holds it.
	 */
	private static function lock() {
		global $wpdb;
		$value = ( time() + self::LOCK_TTL ) . '|' . wp_generate_password( 20, false, false );
		for ( $try = 0; $try < 2; $try++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic lock row: add_option() is not atomic.
			$added = (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", self::LOCK_OPTION, $value ) );
			if ( 1 === $added ) {
				return $value;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock row, never cached.
			$held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
			if ( '' !== $held && (int) strtok( $held, '|' ) > time() ) {
				return '';
			}
			// A lock of a step that died: removed only while it is still that lock.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION, $held ) );
		}

		return '';
	}

	/**
	 * Gives the lock of a step back.
	 *
	 * @param string $value lock() value.
	 * @return void
	 */
	private static function unlock( $value ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock row.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK_OPTION, (string) $value ) );
	}

	/**
	 * Plans the cron event of the import once, at a time.
	 *
	 * @param int $time UTC timestamp.
	 * @return void
	 */
	private static function schedule( $time ) {
		wp_clear_scheduled_hook( self::CRON );
		wp_schedule_single_event( (int) $time, self::CRON );
	}

	/* Files ---------------------------------------------------------------------------------- */

	/**
	 * The folder of the CSV files of imports.
	 *
	 * @return string
	 */
	public static function files_dir() {
		$uploads = wp_upload_dir( null, false );

		return untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::PRIVATE_DIR . '/' . self::FILES_DIR;
	}

	/**
	 * The path of an import's file.
	 *
	 * @param array $run Import.
	 * @return string '' when the import names no file of the folder.
	 */
	public static function file_path( array $run ) {
		$name = isset( $run['file'] ) ? (string) $run['file'] : '';

		return preg_match( '/^[a-f0-9]{32}\.csv$/', $name ) ? self::files_dir() . '/' . $name : '';
	}

	/**
	 * Makes the folder of the files with the files that keep it private: index.php in it
	 * and in the private folder above, .htaccess (Apache) and web.config (IIS) in it.
	 *
	 * @return bool Whether the folder is there.
	 */
	public static function protect_dir() {
		$dir = self::files_dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$files = array(
			$dir . '/index.php'         => "<?php\n// Silence is golden.\n",
			dirname( $dir ) . '/index.php' => "<?php\n// Silence is golden.\n",
			$dir . '/.htaccess'         => "# Files of listing imports: never served directly.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
			$dir . '/web.config'        => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<security>\n\t\t\t<authorization>\n\t\t\t\t<remove users=\"*\" roles=\"\" verbs=\"\" />\n\t\t\t\t<add accessType=\"Deny\" users=\"*\" />\n\t\t\t</authorization>\n\t\t</security>\n\t</system.webServer>\n</configuration>\n",
		);
		foreach ( $files as $file => $content ) {
			if ( ! file_exists( $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A small protection file in the plugin's own private folder of the uploads.
				file_put_contents( $file, $content );
			}
		}

		return is_dir( $dir );
	}

	/**
	 * Checks an uploaded CSV file before it is stored.
	 *
	 * @param array $file name, tmp_name, error, size of the upload.
	 * @return true|WP_Error
	 */
	public static function check_upload( array $file ) {
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || ( isset( $file['size'] ) && (int) $file['size'] > ARNSMESU_Listings_Import_Csv::MAX_BYTES ) ) {
			return new WP_Error( 'too_large' );
		}
		if ( UPLOAD_ERR_OK !== $error || empty( $file['tmp_name'] ) || (int) $file['size'] < 1 ) {
			return new WP_Error( 'no_file' );
		}
		$extension = strtolower( (string) pathinfo( isset( $file['name'] ) ? (string) $file['name'] : '', PATHINFO_EXTENSION ) );
		if ( ! in_array( $extension, array( 'csv', 'txt' ), true ) ) {
			return new WP_Error( 'file_type' );
		}

		return true;
	}

	/**
	 * Stores an uploaded CSV file in the private folder under a random name.
	 *
	 * @param array $file The upload ($_FILES entry).
	 * @return string|WP_Error The stored file name.
	 */
	public static function store_upload( array $file ) {
		$checked = self::check_upload( $file );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		if ( ! self::protect_dir() ) {
			return new WP_Error( 'folder' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// The folder is read before the filter is added: files_dir() itself runs the upload_dir filter.
		$dir    = self::files_dir();
		$folder = static function ( $dirs ) use ( $dir ) {
			$dirs['path']   = $dir;
			$dirs['subdir'] = '/' . self::PRIVATE_DIR . '/' . self::FILES_DIR;
			$dirs['url']    = untrailingslashit( (string) $dirs['baseurl'] ) . $dirs['subdir'];
			return $dirs;
		};
		add_filter( 'upload_dir', $folder );
		$stored = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'mimes'                    => array(
					'csv' => 'text/csv',
					'txt' => 'text/plain',
				),
				'unique_filename_callback' => static function () {
					return md5( wp_generate_password( 64, true, true ) ) . '.csv';
				},
			)
		);
		remove_filter( 'upload_dir', $folder );
		if ( ! is_array( $stored ) || isset( $stored['error'] ) || empty( $stored['file'] ) ) {
			return new WP_Error( 'file_type' );
		}

		return basename( (string) $stored['file'] );
	}

	/**
	 * Deletes the file of an import.
	 *
	 * @param array $run Import.
	 * @return void
	 */
	private static function delete_file( array $run ) {
		$path = self::file_path( $run );
		if ( '' !== $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/* Starting and changing an import ------------------------------------------------------------ */

	/**
	 * Starts an import of a stored file: reads its columns and maps them.
	 *
	 * @param string $stored    Stored file name (store_upload()).
	 * @param string $name      Name of the file the administrator chose (shown only).
	 * @param string $post_type Listing type.
	 * @param int    $user_id   Administrator.
	 * @return array|WP_Error The import; WP_Error busy (an import is not finished), or the
	 *                        file's problem (encoding, header, file).
	 */
	public static function begin( $stored, $name, $post_type, $user_id ) {
		$lock = self::lock();
		if ( '' === $lock ) {
			self::delete_file( array( 'file' => $stored ) );
			return new WP_Error( 'busy' );
		}
		try {
			$old = self::run();
			if ( $old && ! in_array( $old['phase'], array( 'done', 'cancelled' ), true ) ) {
				self::delete_file( array( 'file' => $stored ) );
				return new WP_Error( 'busy' );
			}
			$run = array(
				'id'        => substr( md5( wp_generate_password( 32, true, true ) ), 0, 12 ),
				'user_id'   => (int) $user_id,
				'post_type' => (string) $post_type,
				'file'      => (string) $stored,
				'name'      => sanitize_file_name( (string) $name ),
				'phase'     => 'mapping',
				'started'   => time(),
				'start'     => 0,
				'options'   => array(),
			);
			$read = self::read_header( $run, '' );
			if ( is_wp_error( $read ) ) {
				self::delete_file( $run );
				return $read;
			}
			if ( $old ) {
				self::delete_file( $old );
			}
			$read['options'] = ARNSMESU_Listings_Import_Records::options( $read );
			$read            = self::fresh( $read );
			self::save( $read );
			delete_option( self::SEEN_OPTION );
			self::schedule( time() + self::KEEP + MINUTE_IN_SECONDS );

			return $read;
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Reads the header of an import's file with a separator and maps its columns again.
	 *
	 * @param array  $run       Import.
	 * @param string $delimiter Separator; '' finds it.
	 * @return array|WP_Error The import with delimiter, columns, sample, start, size, mapping.
	 */
	private static function read_header( array $run, $delimiter ) {
		$path = self::file_path( $run );
		$info = '' !== $path ? ARNSMESU_Listings_Import_Csv::inspect( $path, $delimiter ) : new WP_Error( 'file' );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		$sample = array();
		foreach ( $info['sample'] as $column => $value ) {
			$sample[ $column ] = mb_substr( (string) $value, 0, 120 );
		}
		$run['delimiter'] = $info['delimiter'];
		$run['columns']   = $info['columns'];
		$run['sample']    = $sample;
		$run['start']     = (int) $info['offset'];
		$run['size']      = (int) $info['size'];
		$run['mapping']   = ARNSMESU_Listings_Import_Records::auto_map( array_values( $info['columns'] ), $run['post_type'] );

		return $run;
	}

	/**
	 * Saves the mapping and the options of an import that waits for them and starts its dry
	 * run; a new separator reads the columns again instead.
	 *
	 * @param string $run_id    Import ID of the form.
	 * @param array  $targets   Column index => target.
	 * @param array  $input     Options of the form.
	 * @param string $delimiter Separator of the form (',', ';', "\t").
	 * @return array|WP_Error The import; WP_Error stale, busy, mapping_required,
	 *                        mapping_twice, or the file's problem.
	 */
	public static function configure( $run_id, array $targets, array $input, $delimiter ) {
		$lock = self::lock();
		if ( '' === $lock ) {
			return new WP_Error( 'busy' );
		}
		try {
			$run = self::run();
			if ( ! $run || $run['id'] !== (string) $run_id || 'mapping' !== $run['phase'] ) {
				return new WP_Error( 'stale' );
			}
			if ( in_array( $delimiter, ARNSMESU_Listings_Import_Csv::DELIMITERS, true ) && $delimiter !== $run['delimiter'] ) {
				$run = self::read_header( $run, $delimiter );
				if ( ! is_wp_error( $run ) ) {
					self::save( $run );
				}
				return $run;
			}

			$valid   = ARNSMESU_Listings_Import_Records::target_list( $run['post_type'] );
			$mapping = array();
			$used    = array();
			foreach ( $run['columns'] as $index => $column ) {
				$target = isset( $targets[ $index ] ) && is_string( $targets[ $index ] ) ? $targets[ $index ] : 'skip';
				if ( 'skip' !== $target && ! isset( $valid[ $target ] ) ) {
					$target = 'skip';
				}
				if ( 'skip' !== $target && isset( $used[ $target ] ) ) {
					return new WP_Error( 'mapping_twice' );
				}
				$used[ $target ]    = true;
				$mapping[ $column ] = $target;
			}
			$run['mapping'] = $mapping;
			$run['options'] = self::clean_options( $input, $run );
			if ( ! isset( $used['import_id'], $used['post_title'] ) ) {
				self::save( $run );
				return new WP_Error( 'mapping_required' );
			}

			$run          = self::fresh( $run );
			$run['phase'] = 'dry';
			self::save( $run );
			delete_option( self::SEEN_OPTION );
			self::schedule( time() + 2 * MINUTE_IN_SECONDS );

			return $run;
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * The options of the mapping form, cleaned.
	 *
	 * @param array $input Form values.
	 * @param array $run   Import.
	 * @return array
	 */
	private static function clean_options( array $input, array $run ) {
		$owner   = isset( $input['owner'] ) && is_scalar( $input['owner'] ) ? absint( $input['owner'] ) : 0;
		$status  = isset( $input['status'] ) && is_string( $input['status'] ) ? $input['status'] : 'draft';
		$options = array(
			'status'            => in_array( $status, array( 'draft', 'pending', 'publish' ), true ) ? $status : 'draft',
			'owner'             => $owner > 0 && get_userdata( $owner ) ? $owner : (int) $run['user_id'],
			'create_terms'      => 1,
			'images'            => empty( $input['images'] ) ? 0 : 1,
			'first_as_featured' => empty( $input['first_as_featured'] ) ? 0 : 1,
			'redirects'         => empty( $input['redirects'] ) ? 0 : 1,
			'decimal_comma'     => empty( $input['decimal_comma'] ) ? 0 : 1,
			'no_expiry'         => isset( $input['no_expiry'] ) && 'never' === $input['no_expiry'] ? 'never' : 'profile',
			'limits'            => ARNSMESU_Listings_Import_Media::sanitize_limits( isset( $input['limits'] ) && is_array( $input['limits'] ) ? $input['limits'] : array() ),
		);

		return $options;
	}

	/**
	 * Goes from the dry run's report back to the mapping.
	 *
	 * @param string $run_id Import ID of the form.
	 * @return array|WP_Error
	 */
	public static function back( $run_id ) {
		return self::change(
			$run_id,
			array( 'review' ),
			static function ( array $run ) {
				$run['phase'] = 'mapping';
				return $run;
			}
		);
	}

	/**
	 * Starts writing after the dry run's report.
	 *
	 * @param string $run_id       Import ID of the form.
	 * @param bool   $create_terms Whether the missing terms are made.
	 * @return array|WP_Error
	 */
	public static function confirm( $run_id, $create_terms ) {
		$run = self::change(
			$run_id,
			array( 'review' ),
			static function ( array $run ) use ( $create_terms ) {
				$run                            = self::fresh( $run );
				$run['options']['create_terms'] = $create_terms ? 1 : 0;
				$run['phase']                   = 'write';
				delete_option( self::SEEN_OPTION );
				return $run;
			}
		);
		if ( ! is_wp_error( $run ) ) {
			self::schedule( time() + 2 * MINUTE_IN_SECONDS );
		}

		return $run;
	}

	/**
	 * Cancels an import that is not finished: no new row and no new image is taken; what was
	 * made stays. Waiting images of the listings made so far are dropped, the ones fetched
	 * already are given to their listings.
	 *
	 * @param string $run_id Import ID of the form.
	 * @return array|WP_Error
	 */
	public static function cancel( $run_id ) {
		return self::change(
			$run_id,
			array_merge( self::WAITING, self::ACTIVE ),
			static function ( array $run ) {
				$run['phase'] = 'cancelled';
				return self::finish( $run );
			}
		);
	}

	/**
	 * Removes a finished import (done or cancelled) for a new one.
	 *
	 * @param string $run_id Import ID of the form.
	 * @return true|WP_Error
	 */
	public static function clear( $run_id ) {
		$lock = self::lock();
		if ( '' === $lock ) {
			return new WP_Error( 'busy' );
		}
		try {
			$run = self::run();
			if ( ! $run || $run['id'] !== (string) $run_id || ! in_array( $run['phase'], array( 'done', 'cancelled' ), true ) ) {
				return new WP_Error( 'stale' );
			}
			self::delete_file( $run );
			delete_option( self::RUN_OPTION );

			return true;
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Changes the import under the lock when its ID and phase are the expected ones.
	 *
	 * @param string   $run_id Import ID of the form.
	 * @param string[] $phases Phases the change starts from.
	 * @param callable $change Gets and returns the import.
	 * @return array|WP_Error
	 */
	private static function change( $run_id, array $phases, $change ) {
		$lock = self::lock();
		if ( '' === $lock ) {
			return new WP_Error( 'busy' );
		}
		try {
			$run = self::run();
			if ( ! $run || $run['id'] !== (string) $run_id || ! in_array( $run['phase'], $phases, true ) ) {
				return new WP_Error( 'stale' );
			}
			$run = call_user_func( $change, $run );
			self::save( $run );

			return $run;
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * The end of an import (done or cancelled): the file, the sample and the dry run's keys
	 * are deleted; listings whose images still wait get the images fetched so far (for
	 * FINISH_BUDGET seconds; the plans left after that are dropped without their images).
	 *
	 * @param array $run Import.
	 * @return array
	 */
	private static function finish( array $run ) {
		global $wpdb;
		self::delete_file( $run );
		delete_option( self::SEEN_OPTION );
		wp_clear_scheduled_hook( self::CRON );
		unset( $run['sample'] );
		$options  = ARNSMESU_Listings_Import_Records::options( $run );
		$deadline = microtime( true ) + self::FINISH_BUDGET;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The listings of this import with waiting images; at the end of an import only.
		$ids = (array) $wpdb->get_col( $wpdb->prepare( "SELECT q.post_id FROM {$wpdb->postmeta} q INNER JOIN {$wpdb->postmeta} s ON s.post_id = q.post_id AND s.meta_key = %s AND s.meta_value = %s WHERE q.meta_key = %s", ARNSMESU_Listings::META_SOURCE, 'import:' . $run['id'], ARNSMESU_Listings_Import_Records::MEDIA_META ) );
		foreach ( $ids as $id ) {
			$plan = get_post_meta( (int) $id, ARNSMESU_Listings_Import_Records::MEDIA_META, true );
			if ( is_array( $plan ) && microtime( true ) < $deadline ) {
				ARNSMESU_Listings_Import_Records::apply_images( (int) $id, $plan, $options );
			} else {
				delete_post_meta( (int) $id, ARNSMESU_Listings_Import_Records::MEDIA_META );
			}
		}

		return $run;
	}

	/* Steps --------------------------------------------------------------------------------------- */

	/**
	 * Runs one step of the import under the lock.
	 *
	 * @return array|WP_Error The import after the step (empty when there is none); WP_Error
	 *                        busy when another step runs, type when its listing type is off.
	 */
	public static function step() {
		$lock = self::lock();
		if ( '' === $lock ) {
			return new WP_Error( 'busy' );
		}
		try {
			$run = self::run();
			if ( ! $run || ! in_array( $run['phase'], self::ACTIVE, true ) ) {
				return $run;
			}
			if ( null === ARNSMESU_Listings::profile( $run['post_type'] ) ) {
				return new WP_Error( 'type' );
			}
			if ( 'media' === $run['phase'] ) {
				$run = self::media_step( $run );
			} elseif ( '' === self::file_path( $run ) || ! is_readable( self::file_path( $run ) ) ) {
				$run['phase'] = 'cancelled';
				$run['error'] = 'file';
				$run          = self::finish( $run );
			} else {
				// A step starts where the last one saved its position; when steps keep starting at
				// the same row, that row stops them (PHP ran out of time or memory): it is left out.
				$run['tries']    = isset( $run['tries_at'] ) && (int) $run['tries_at'] === (int) $run['offset'] ? (int) $run['tries'] + 1 : 1;
				$run['tries_at'] = (int) $run['offset'];
				self::save( $run );
				if ( $run['tries'] > self::TRIES ) {
					$run = self::skip_row( $run );
				}
				$run = 'dry' === $run['phase'] ? self::dry_step( $run ) : self::write_step( $run );
			}
			self::save( $run );

			return $run;
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Leaves out the row at the import's position: it stopped steps TRIES times.
	 *
	 * @param array $run Import.
	 * @return array
	 */
	private static function skip_row( array $run ) {
		$read = ARNSMESU_Listings_Import_Csv::read( self::file_path( $run ), $run['delimiter'], $run['columns'], $run['offset'], $run['line'], 1, microtime( true ) + self::BUDGET );
		if ( $read['rows'] ) {
			$row = $read['rows'][0];
			++$run['counts']['rows'];
			++$run['counts']['failed'];
			self::add_problem( $run, $row['line'], '', 'row_stopped' );
			$run['offset'] = (int) $row['next'][0];
			$run['line']   = (int) $row['next'][1];
		}
		$run['tries']    = 1;
		$run['tries_at'] = (int) $run['offset'];

		return $run;
	}

	/**
	 * Notes a problem of a row (the first PROBLEMS_MAX are kept, all are counted).
	 *
	 * @param array  $run    Import.
	 * @param int    $line   Row number.
	 * @param string $column Column or target.
	 * @param string $code   Problem code.
	 * @param string $host   Host of an image address, when the problem is about one.
	 * @return void
	 */
	private static function add_problem( array &$run, $line, $column, $code, $host = '' ) {
		++$run['counts']['problems'];
		if ( 'owner' === $code ) {
			++$run['counts']['owners'];
		}
		if ( count( $run['problems'] ) < self::PROBLEMS_MAX ) {
			$run['problems'][] = array( (int) $line, (string) $column, (string) $code, (string) $host );
		}
	}

	/**
	 * The short hashes of the keys this phase of the import has seen (SEEN_OPTION).
	 *
	 * @return array stored (the option's text), set (hash => true).
	 */
	private static function seen() {
		$stored = get_option( self::SEEN_OPTION, '' );
		$stored = is_string( $stored ) ? $stored : '';

		return array(
			'stored' => $stored,
			'set'    => '' !== $stored ? array_flip( str_split( $stored, 12 ) ) : array(),
		);
	}

	/**
	 * Whether a key was seen before in this phase; notes it when not.
	 *
	 * @param array  $seen seen() with 'added' (the hashes of this step).
	 * @param string $key  Record key.
	 * @return bool
	 */
	private static function seen_before( array &$seen, $key ) {
		$hash = substr( sha1( (string) $key ), 0, 12 );
		if ( isset( $seen['set'][ $hash ] ) ) {
			return true;
		}
		$seen['set'][ $hash ] = true;
		$seen['added']       .= $hash;

		return false;
	}

	/**
	 * Keeps the hashes a step added.
	 *
	 * @param array $seen seen() with 'added'.
	 * @return void
	 */
	private static function save_seen( array $seen ) {
		if ( '' !== $seen['added'] ) {
			update_option( self::SEEN_OPTION, $seen['stored'] . $seen['added'], false );
		}
	}

	/**
	 * A dry run step: reads rows and counts what the import would do; writes nothing.
	 *
	 * @param array $run Import.
	 * @return array
	 */
	private static function dry_step( array $run ) {
		$read          = ARNSMESU_Listings_Import_Csv::read( self::file_path( $run ), $run['delimiter'], $run['columns'], $run['offset'], $run['line'], self::DRY_ROWS, microtime( true ) + self::BUDGET );
		$seen          = self::seen();
		$seen['added'] = '';
		$records       = array();
		foreach ( $read['rows'] as $row ) {
			++$run['counts']['rows'];
			if ( $row['invalid'] ) {
				++$run['counts']['invalid'];
				self::add_problem( $run, $row['line'], '', 'invalid_utf8' );
				continue;
			}
			$built = ARNSMESU_Listings_Import_Records::build( $run, $row );
			if ( 'other_type' === $built['skip'] ) {
				++$run['counts']['other'];
				continue;
			}
			foreach ( $built['problems'] as $problem ) {
				self::add_problem( $run, $row['line'], $problem[0], $problem[1] );
			}
			if ( null === $built['record'] ) {
				++$run['counts']['invalid'];
				continue;
			}
			if ( self::seen_before( $seen, $built['record']['key'] ) ) {
				++$run['counts']['duplicates'];
				self::add_problem( $run, $row['line'], (string) array_search( 'import_id', $run['mapping'], true ), 'duplicate_key' );
				continue;
			}
			$records[] = $built['record'];
		}
		self::save_seen( $seen );

		$existing = ARNSMESU_Listings_Import_Records::find_existing( $run['post_type'], wp_list_pluck( $records, 'key' ) );
		foreach ( $records as $record ) {
			if ( isset( $existing[ $record['key'] ] ) ) {
				++$run['counts']['exists'];
				continue;
			}
			++$run['counts']['new'];
			self::note_dry_record( $run, $record );
		}

		$run['offset'] = (int) $read['offset'];
		$run['line']   = (int) $read['line'];
		if ( $read['done'] ) {
			$run['phase'] = 'review';
			delete_option( self::SEEN_OPTION );
			self::schedule( time() + self::KEEP + MINUTE_IN_SECONDS );
		}

		return $run;
	}

	/**
	 * Counts what a new record of a dry run would bring: missing terms, images, redirects.
	 *
	 * @param array $run    Import.
	 * @param array $record Record.
	 * @return void
	 */
	private static function note_dry_record( array &$run, array $record ) {
		$options    = ARNSMESU_Listings_Import_Records::options( $run );
		$definition = ARNSMESU_Listings::definition( $run['post_type'] );
		$made       = 0;
		foreach ( $record['terms'] as $taxonomy => $paths ) {
			foreach ( $paths as $levels ) {
				if ( 0 !== ARNSMESU_Listings_Import_Records::term_path( $taxonomy, $levels, false, $made ) ) {
					continue;
				}
				$label = $definition['taxonomies'][ $taxonomy ]['plural'] . ': ' . implode( ' > ', $levels );
				if ( in_array( $label, $run['terms'], true ) ) {
					continue;
				}
				if ( count( $run['terms'] ) < self::TERMS_MAX ) {
					$run['terms'][] = $label;
				} else {
					$run['terms_more'] = true;
				}
			}
		}

		$sources = $record['images']['gallery'];
		if ( null !== $record['images']['featured'] ) {
			$sources[] = $record['images']['featured'];
		}
		foreach ( $record['images']['fields'] as $list ) {
			$sources = array_merge( $sources, $list );
		}
		foreach ( $sources as $source ) {
			if ( (int) $source['id'] > 0 ) {
				++$run['counts']['linked'];
				continue;
			}
			++$run['counts']['remote'];
			if ( count( $run['hosts'] ) < self::HOSTS_MAX && ! in_array( $source['host'], $run['hosts'], true ) ) {
				$run['hosts'][] = $source['host'];
			}
		}
		if ( ! empty( $options['redirects'] ) && '' !== $record['old_path'] ) {
			++$run['counts']['redirects'];
		}
	}

	/**
	 * A writing step: new listings of the rows, at most WRITE_ROWS rows and BUDGET seconds.
	 * The position is saved after each row, so a step that dies never writes a row twice.
	 *
	 * @param array $run Import.
	 * @return array
	 */
	private static function write_step( array $run ) {
		$deadline = microtime( true ) + self::BUDGET;
		$read     = ARNSMESU_Listings_Import_Csv::read( self::file_path( $run ), $run['delimiter'], $run['columns'], $run['offset'], $run['line'], self::WRITE_ROWS, $deadline );
		$built    = array();
		foreach ( $read['rows'] as $index => $row ) {
			$built[ $index ] = $row['invalid'] ? null : ARNSMESU_Listings_Import_Records::build( $run, $row );
		}
		$keys = array();
		foreach ( $built as $item ) {
			if ( is_array( $item ) && null !== $item['record'] ) {
				$keys[] = $item['record']['key'];
			}
		}
		$existing      = ARNSMESU_Listings_Import_Records::find_existing( $run['post_type'], $keys );
		$seen          = self::seen();
		$seen['added'] = '';
		$all_read      = true;

		foreach ( $read['rows'] as $index => $row ) {
			if ( $index > 0 && microtime( true ) > $deadline ) {
				$all_read = false;
				break;
			}
			++$run['counts']['rows'];
			$item = $built[ $index ];
			if ( null === $item ) {
				++$run['counts']['invalid'];
				self::add_problem( $run, $row['line'], '', 'invalid_utf8' );
			} elseif ( 'other_type' === $item['skip'] ) {
				++$run['counts']['other'];
			} else {
				foreach ( $item['problems'] as $problem ) {
					self::add_problem( $run, $row['line'], $problem[0], $problem[1] );
				}
				if ( null === $item['record'] ) {
					++$run['counts']['invalid'];
				} else {
					self::write_record( $run, $item['record'], $existing, $seen );
				}
			}
			$run['offset'] = (int) $row['next'][0];
			$run['line']   = (int) $row['next'][1];
			self::save( $run );
		}
		self::save_seen( $seen );

		if ( $all_read && $read['done'] ) {
			$run['offset'] = (int) $read['offset'];
			$run['line']   = (int) $read['line'];
			if ( $run['counts']['queued'] > 0 ) {
				$run['phase'] = 'media';
			} else {
				$run['phase'] = 'done';
				$run          = self::finish( $run );
			}
		}

		return $run;
	}

	/**
	 * Writes one record of a writing step, unless its key appeared in an earlier row of the
	 * file or is a listing already. A listing with the key that this import made itself can
	 * only be the row of a step that died before it saved its position: it is counted as made.
	 *
	 * @param array $run      Import.
	 * @param array $record   Record.
	 * @param array $existing find_existing() of the step.
	 * @param array $seen     seen() of the step with 'added'.
	 * @return void
	 */
	private static function write_record( array &$run, array $record, array $existing, array &$seen ) {
		$key = $record['key'];
		if ( self::seen_before( $seen, $key ) ) {
			++$run['counts']['duplicates'];
			self::add_problem( $run, $record['line'], (string) array_search( 'import_id', $run['mapping'], true ), 'duplicate_key' );
			return;
		}
		if ( isset( $existing[ $key ] ) ) {
			++$run['counts'][ 'import:' . $run['id'] === $existing[ $key ]['source'] ? 'created' : 'exists' ];
			return;
		}
		$result = ARNSMESU_Listings_Import_Records::write( $run, $record );
		if ( is_wp_error( $result ) ) {
			++$run['counts']['failed'];
			self::add_problem( $run, $record['line'], '', 'write' );
			return;
		}
		++$run['counts']['created'];
		$run['counts']['terms_made'] += (int) $result['terms'];
		$run['counts']['linked']     += (int) $result['linked'];
		$run['counts']['queued']     += (int) $result['queued'];
		if ( $result['redirect'] ) {
			++$run['counts']['redirects'];
		}
		foreach ( $result['problems'] as $problem ) {
			self::add_problem( $run, $record['line'], $problem[0], $problem[1] );
		}
	}

	/**
	 * An image step: remote images of the new listings, one at a time, for MEDIA_BUDGET
	 * seconds. A listing gets its images when none of its images waits any more.
	 *
	 * @param array $run Import.
	 * @return array
	 */
	private static function media_step( array $run ) {
		$deadline = microtime( true ) + self::MEDIA_BUDGET;
		$options  = ARNSMESU_Listings_Import_Records::options( $run );
		$taken    = 0;
		while ( microtime( true ) < $deadline ) {
			$post_id = self::next_media_listing( $run );
			if ( 0 === $post_id ) {
				$run['phase'] = 'done';
				return self::finish( $run );
			}
			$plan  = get_post_meta( $post_id, ARNSMESU_Listings_Import_Records::MEDIA_META, true );
			$plan  = is_array( $plan ) ? $plan : array();
			$owner = (int) get_post_field( 'post_author', $post_id );
			$line = isset( $plan['line'] ) ? (int) $plan['line'] : 0;
			foreach ( ARNSMESU_Listings_Import_Records::plan_slots( $plan ) as $path => $slot ) {
				if ( ! isset( $slot['url'] ) ) {
					continue;
				}
				$left = $deadline - microtime( true );
				if ( $taken > 0 && $left < 5 ) {
					return $run;
				}
				$host  = strtolower( (string) wp_parse_url( $slot['url'], PHP_URL_HOST ) );
				$tries = isset( $slot['try'] ) ? (int) $slot['try'] : 0;
				$id    = ARNSMESU_Listings_Import_Media::imported_attachment( $slot['url'] );
				if ( 0 === $id && $tries >= self::TRIES ) {
					// The image stopped earlier steps (PHP ran out of time or memory): it is left out.
					++$run['counts']['image_failed'];
					self::add_problem( $run, $line, self::slot_target( $path ), 'image_stopped', $host );
				} elseif ( 0 === $id ) {
					// The try is saved before the request, so an image that stops the step is not tried forever.
					$plan = ARNSMESU_Listings_Import_Records::put_slot(
						$plan,
						$path,
						array(
							'url' => $slot['url'],
							'try' => $tries + 1,
						)
					);
					update_post_meta( $post_id, ARNSMESU_Listings_Import_Records::MEDIA_META, wp_slash( $plan ) );
					$fetched = ARNSMESU_Listings_Import_Media::fetch( $slot['url'], $post_id, $owner, $options['limits'], (int) $run['bytes'], (int) floor( max( 5, $left ) ) );
					if ( is_wp_error( $fetched ) && 'image_retry' === $fetched->get_error_code() ) {
						// Too little time was left in this step: the next step tries it again with the full time.
						return $run;
					}
					if ( is_wp_error( $fetched ) ) {
						++$run['counts']['image_failed'];
						self::add_problem( $run, $line, self::slot_target( $path ), $fetched->get_error_code(), $host );
					} else {
						$id            = (int) $fetched['id'];
						$run['bytes'] += (int) $fetched['bytes'];
					}
				}
				if ( $id > 0 ) {
					++$run['counts']['fetched'];
				}
				++$taken;
				$plan = ARNSMESU_Listings_Import_Records::put_slot( $plan, $path, $id > 0 ? array( 'id' => $id ) : array( 'failed' => 1 ) );
				update_post_meta( $post_id, ARNSMESU_Listings_Import_Records::MEDIA_META, wp_slash( $plan ) );
				self::save( $run );
			}
			ARNSMESU_Listings_Import_Records::apply_images( $post_id, $plan, $options );
		}

		return $run;
	}

	/**
	 * The mapping target of an image slot, for the report.
	 *
	 * @param string $path plan_slots() path.
	 * @return string
	 */
	private static function slot_target( $path ) {
		$parts = explode( '.', (string) $path );
		if ( 'fields' === $parts[0] && isset( $parts[1] ) ) {
			return 'field:' . $parts[1];
		}

		return 'featured' === $parts[0] ? 'featured_image' : 'gallery';
	}

	/**
	 * The next listing of the import whose images wait.
	 *
	 * @param array $run Import.
	 * @return int 0 when none.
	 */
	private static function next_media_listing( array $run ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One lookup per listing of an image step.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT q.post_id FROM {$wpdb->postmeta} q INNER JOIN {$wpdb->postmeta} s ON s.post_id = q.post_id AND s.meta_key = %s AND s.meta_value = %s INNER JOIN {$wpdb->posts} p ON p.ID = q.post_id WHERE q.meta_key = %s AND p.post_status <> 'trash' ORDER BY q.post_id ASC LIMIT 1", ARNSMESU_Listings::META_SOURCE, 'import:' . $run['id'], ARNSMESU_Listings_Import_Records::MEDIA_META ) );
	}

	/**
	 * How far an import is, in percent.
	 *
	 * @param array $run Import.
	 * @return int
	 */
	public static function progress( array $run ) {
		if ( 'media' === $run['phase'] ) {
			$total = max( 1, (int) $run['counts']['queued'] );
			$done  = (int) $run['counts']['fetched'] + (int) $run['counts']['image_failed'];
			return (int) min( 100, floor( $done * 100 / $total ) );
		}
		if ( in_array( $run['phase'], array( 'dry', 'write' ), true ) ) {
			$size = max( 1, (int) $run['size'] - (int) $run['start'] );
			return (int) min( 100, floor( max( 0, (int) $run['offset'] - (int) $run['start'] ) * 100 / $size ) );
		}

		return in_array( $run['phase'], array( 'review', 'done' ), true ) ? 100 : 0;
	}

	/* Cron ---------------------------------------------------------------------------------------- */

	/**
	 * The cron event: goes on with a running import whose screen is closed, removes an import
	 * that waited a day without activity (with its file). Plans itself again only while an
	 * import runs or waits.
	 *
	 * @return void
	 */
	public static function cron() {
		$run = self::run();
		if ( ! $run ) {
			return;
		}
		$idle = time() - ( isset( $run['updated'] ) ? (int) $run['updated'] : 0 );
		if ( in_array( $run['phase'], self::ACTIVE, true ) ) {
			if ( $idle < self::IDLE ) {
				self::schedule( time() + 2 * MINUTE_IN_SECONDS );
				return;
			}
			if ( ! self::can_import( $run['post_type'], (int) $run['user_id'] ) ) {
				// The type is off or its administrator may no longer import: the import waits.
				if ( $idle > self::KEEP ) {
					self::cancel( $run['id'] );
					return;
				}
				self::schedule( time() + HOUR_IN_SECONDS );
				return;
			}
			$run = self::step();
			if ( is_array( $run ) && $run && in_array( $run['phase'], self::ACTIVE, true ) ) {
				self::schedule( time() + MINUTE_IN_SECONDS );
			} elseif ( is_wp_error( $run ) ) {
				self::schedule( time() + 2 * MINUTE_IN_SECONDS );
			}
			return;
		}
		if ( in_array( $run['phase'], self::WAITING, true ) ) {
			if ( $idle > self::KEEP ) {
				self::cancel( $run['id'] );
				return;
			}
			self::schedule( (int) $run['updated'] + self::KEEP + MINUTE_IN_SECONDS );
			return;
		}
		self::delete_file( $run );
	}

	/* Old addresses ------------------------------------------------------------------------------- */

	/**
	 * template_redirect: a 404 at an old address of an imported listing goes to the listing
	 * with a 301.
	 *
	 * @return void
	 */
	public static function redirect_old() {
		if ( ! is_404() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only its MD5 is compared; never printed or stored.
		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$id  = ARNSMESU_Listings_Import_Records::redirect_target( $uri );
		$url = $id > 0 ? get_permalink( $id ) : '';
		if ( ! $url ) {
			return;
		}
		wp_safe_redirect( $url, 301 );
		exit;
	}
}
