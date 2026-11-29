<?php
/**
 * Menu & Orders (Dining, VDX-F-081; servis-f/TASARIM-f6.md 4): Products → Import menu, the simple
 * import of this edition. It only adds:
 *
 * - The general menu CSV file (menu-template.csv next to this file; the columns of the full
 *   edition's template): new dishes only. A file is checked first (counts, problems and the first
 *   dishes; nothing written), the check waits for its import for a day (per user, the file in the
 *   private folder), then the import adds the dishes 50 at a time while the page is open. A row
 *   imported before (the same source name and import_id) is left as it is. Dishes are WooCommerce
 *   products written with WooCommerce's CRUD classes: simple, or variable with sizes; their menu
 *   and section ("Menu > Section"), allergens, "may contain", diets, product tags and option
 *   groups (option rows). Images only as attachment IDs of this site. At most 2000 rows and 2 MB.
 * - The menus of the product categories: one menu "Menu" with each category a section, or each
 *   top category a menu with its categories as sections. Products only get the menu terms they
 *   lack; nothing else of them is written.
 *
 * The marks are the full edition's (product meta _arnvx_import "csv:<source name>:<import_id>",
 * term meta _arnvx_import_key), so moving to it later finds these items imported. No update, no
 * undo, no presets and no other plugin's data here. Who: manage_woocommerce; every form has its
 * nonce.
 *
 * A checked file stays in the private folder (uploads/arnsmesu-private/import/<year>/) only while a
 * check or an import of a user still holds it: the cron event CLEAN (a single event, planned when a
 * file is checked and again while files are left) removes the files older than a day that no
 * waiting check holds (clean()), also while the module is off.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The private folder's class is not in a class map: the modules that store files load it.
require_once dirname( __DIR__ ) . '/class-arnsmesu-protected-files.php';

final class ARNSMESU_Dining_Import {

	/** Page slug. */
	const PAGE = 'arnsmesu-dining-import';

	/** Who may import. */
	const CAP = 'manage_woocommerce';

	/** admin-post action and nonce action. */
	const ACTION = 'arnsmesu_dn_import';

	/** Changes of the page. */
	const DOES = array( 'check', 'run', 'discard', 'categories_check', 'categories_run' );

	/** Most data rows of a file. */
	const MAX_ROWS = 2000;

	/** Largest file. */
	const MAX_BYTES = 2097152;

	/** Dishes added per request. */
	const STEP = 50;

	/** Most products a categories import reads. */
	const MAX_PRODUCTS = 2000;

	/** Product meta: the import key of a dish. */
	const META_REF = '_arnvx_import';

	/** Term meta: the import key of a menu or section. */
	const TERM_KEY = '_arnvx_import_key';

	/** Transient prefix of the waiting check (+ user ID). */
	const PENDING = 'arnsmesu_dn_import_';

	/** Subfolder of the checked files in the private folder (ARNSMESU_Protected_Files). */
	const FILES = 'import';

	/** Cron event that removes the checked files no waiting check holds (clean()). */
	const CLEAN = 'arnsmesu_dn_import_clean';

	/** Seconds a checked file is kept without a waiting check that holds it. */
	const KEEP = DAY_IN_SECONDS;

	/** Allergen and diet keys of other plugins and files that the module names otherwise. */
	const ALIASES = array(
		'soy'       => 'soybeans',
		'soya'      => 'soybeans',
		'dairy'     => 'milk',
		'tree_nuts' => 'nuts',
		'tree-nuts' => 'nuts',
		'shellfish' => 'crustaceans',
	);

	/**
	 * Hook suffix of the page (admin_menu).
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * While the module runs, on wp-admin requests (ARNSMESU_Dining::boot()).
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * On every request while ARN Smart Vendix does not run the module, also while it is off
	 * (ARNSMESU_Dining::boot()): the cron event that removes the files left by checks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( self::CLEAN, array( __CLASS__, 'clean' ) );
	}

	/**
	 * admin_menu: Products → Import menu.
	 *
	 * @return void
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page(
			'edit.php?post_type=product',
			__( 'Import menu', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Import menu', 'arn-smart-site-utilities-for-elementor' ),
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * admin_enqueue_scripts: the module's admin stylesheet on the page (its fields fit a phone).
	 *
	 * @param string $hook_suffix Screen.
	 * @return void
	 */
	public static function assets( $hook_suffix ) {
		if ( '' !== self::$hook && self::$hook === $hook_suffix ) {
			wp_enqueue_style( ARNSMESU_Dining_Product::HANDLE, ARNSMESU_Dining::asset_url( 'css/dining-admin.css' ), array(), ARNSMESU_VERSION );
		}
	}

	/* Changes ------------------------------------------------------------------------------- */

	/**
	 * admin-post: one change of the page, then back to it.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( self::ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$result = in_array( $do, self::DOES, true ) ? self::apply( $do, wp_unslash( $_POST ), $_FILES ) : new WP_Error( 'arnsmesu_dn_import_action', __( 'Unknown action.', 'arn-smart-site-utilities-for-elementor' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Every field is cleaned in apply(); the upload is checked by ARNSMESU_Protected_Files.
		$state  = self::pending();
		if ( $state ) {
			$state['message'] = is_wp_error( $result ) ? $result->get_error_message() : (string) $result;
			self::keep( $state );
		} elseif ( is_wp_error( $result ) || '' !== $result ) {
			self::keep(
				array(
					'kind'    => 'message',
					'message' => is_wp_error( $result ) ? $result->get_error_message() : (string) $result,
				)
			);
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=product&page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Does one change.
	 *
	 * @param string $do    Change.
	 * @param array  $post  Submitted fields, unslashed.
	 * @param array  $files $_FILES.
	 * @return string|WP_Error Message.
	 */
	public static function apply( $do, array $post, array $files = array() ) {
		if ( ! current_user_can( self::CAP ) ) {
			return new WP_Error( 'arnsmesu_dn_import_cap', __( 'You are not allowed to import data.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$state = self::pending();
		switch ( $do ) {
			case 'discard':
				self::forget();
				return __( 'The check was discarded; nothing was imported.', 'arn-smart-site-utilities-for-elementor' );
			case 'check':
				self::forget();
				$batch = isset( $post['batch'] ) && is_scalar( $post['batch'] ) ? substr( sanitize_key( (string) $post['batch'] ), 0, 20 ) : '';
				if ( '' === $batch ) {
					return new WP_Error( 'arnsmesu_dn_import_batch', __( 'Give the file a source name (letters, digits and dashes).', 'arn-smart-site-utilities-for-elementor' ) );
				}
				$file = ARNSMESU_Protected_Files::store(
					self::FILES,
					isset( $files['import_file'] ) && is_array( $files['import_file'] ) ? $files['import_file'] : array(),
					array(
						'types'      => array( 'csv' => 'text/csv' ),
						'real_types' => array( 'csv' => array( 'text/csv', 'text/plain', 'application/csv' ) ),
						'max_bytes'  => self::MAX_BYTES,
					)
				);
				if ( is_wp_error( $file ) ) {
					return new WP_Error( 'arnsmesu_dn_import_file', __( 'Choose a CSV file of at most 2 MB.', 'arn-smart-site-utilities-for-elementor' ) );
				}
				return self::check_file( $file, $batch, isset( $post['status'] ) && 'publish' === $post['status'] ? 'publish' : 'draft' );
			case 'run':
				if ( ! $state || 'csv' !== $state['kind'] ) {
					return new WP_Error( 'arnsmesu_dn_import_state', __( 'Check a file first.', 'arn-smart-site-utilities-for-elementor' ) );
				}
				$step = self::csv( $state['file'], $state['batch'], $state['status'], false, (int) $state['offset'] );
				if ( is_wp_error( $step ) ) {
					self::forget();
					return $step;
				}
				if ( null !== $step['next'] ) {
					$state['offset']  = $step['next'];
					$state['added']  += $step['new'];
					$state['running'] = true;
					self::keep( $state );
					/* translators: %d: number of dishes added so far. */
					return sprintf( __( '%d dishes added so far; the import goes on.', 'arn-smart-site-utilities-for-elementor' ), $state['added'] );
				}
				self::forget();
				/* translators: 1: dishes added, 2: rows imported before, 3: rows skipped. */
				return sprintf( __( 'Imported: %1$d dishes added, %2$d imported before, %3$d skipped.', 'arn-smart-site-utilities-for-elementor' ), (int) $state['added'] + $step['new'], $state['existing'], count( $state['problems'] ) );
			case 'categories_check':
				self::forget();
				$mode  = isset( $post['mode'] ) && 'tree' === $post['mode'] ? 'tree' : 'single';
				$check = self::categories( $mode, true );
				self::keep(
					array_merge(
						$check,
						array(
							'kind' => 'categories',
							'mode' => $mode,
						)
					)
				);
				return __( 'The categories were checked; nothing was written yet.', 'arn-smart-site-utilities-for-elementor' );
			default:
				if ( ! $state || 'categories' !== $state['kind'] ) {
					return new WP_Error( 'arnsmesu_dn_import_state', __( 'Check the categories first.', 'arn-smart-site-utilities-for-elementor' ) );
				}
				$done = self::categories( $state['mode'], false );
				self::forget();
				/* translators: 1: menus and sections added, 2: products added to a menu. */
				return sprintf( __( 'Done: %1$d menus and sections added, %2$d products added to a menu.', 'arn-smart-site-utilities-for-elementor' ), $done['menus'], $done['products'] );
		}
	}

	/**
	 * Checks a CSV file stored in the private folder and keeps the check for its import (the file
	 * is deleted when it cannot be read).
	 *
	 * @param string $file   Stored path (ARNSMESU_Protected_Files::store()).
	 * @param string $batch  Source name.
	 * @param string $status Status of a dish without one: draft or publish.
	 * @return string|WP_Error Message.
	 */
	public static function check_file( $file, $batch, $status ) {
		if ( ! current_user_can( self::CAP ) ) {
			return new WP_Error( 'arnsmesu_dn_import_cap', __( 'You are not allowed to import data.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$check = self::csv( $file, $batch, $status, true, 0 );
		if ( is_wp_error( $check ) ) {
			ARNSMESU_Protected_Files::delete( $file );
			return $check;
		}
		self::keep(
			array_merge(
				$check,
				array(
					'kind'   => 'csv',
					'file'   => $file,
					'batch'  => $batch,
					'status' => $status,
					'offset' => 0,
					'added'  => 0,
				)
			)
		);
		self::plan( time() + self::KEEP + MINUTE_IN_SECONDS );
		return __( 'The file was checked; nothing was written yet.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Plans the cron event CLEAN at a time, unless it is planned earlier already.
	 *
	 * @param int $time Unix time.
	 * @return void
	 */
	private static function plan( $time ) {
		$next = wp_next_scheduled( self::CLEAN );
		if ( false !== $next && $next <= $time ) {
			return;
		}
		wp_clear_scheduled_hook( self::CLEAN );
		wp_schedule_single_event( (int) $time, self::CLEAN );
	}

	/**
	 * The cron event CLEAN: removes the checked files older than KEEP that no waiting check of a user
	 * who may import holds (a check is kept for a day after its last step, so a running import keeps
	 * its file), and plans itself again while files are left.
	 *
	 * @return void
	 */
	public static function clean() {
		$held  = array();
		$users = get_users(
			array(
				'capability' => self::CAP,
				'fields'     => 'ID',
			)
		);
		foreach ( $users as $user_id ) {
			$state = get_transient( self::PENDING . (int) $user_id );
			if ( is_array( $state ) && ! empty( $state['file'] ) ) {
				$held[ (string) $state['file'] ] = true;
			}
		}
		$dir   = ARNSMESU_Protected_Files::sub_dir( self::FILES );
		$found = is_dir( $dir ) ? glob( $dir . '/*/*' ) : array();
		$next  = 0;
		foreach ( is_array( $found ) ? $found : array() as $path ) {
			$relative = self::FILES . '/' . wp_basename( dirname( $path ) ) . '/' . wp_basename( $path );
			// Guard files and anything that is not a stored file stay.
			if ( '' === ARNSMESU_Protected_Files::path( $relative ) ) {
				continue;
			}
			if ( isset( $held[ $relative ] ) ) {
				// Looked at again once the check that holds it may have run out.
				$due = time() + self::KEEP;
			} else {
				$due = (int) filemtime( $path ) + self::KEEP;
				if ( $due <= time() ) {
					ARNSMESU_Protected_Files::delete( $relative );
					continue;
				}
			}
			$next = $next ? min( $next, $due ) : $due;
		}
		if ( $next ) {
			self::plan( $next + MINUTE_IN_SECONDS );
		}
	}

	/**
	 * The waiting check of the current user, null when none.
	 *
	 * @return array|null
	 */
	public static function pending() {
		$state = get_transient( self::PENDING . get_current_user_id() );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Keeps the waiting check (or a message) for a day.
	 *
	 * @param array $state State.
	 * @return void
	 */
	private static function keep( array $state ) {
		set_transient( self::PENDING . get_current_user_id(), $state, DAY_IN_SECONDS );
	}

	/**
	 * Drops the waiting check and its file.
	 *
	 * @return void
	 */
	private static function forget() {
		$state = self::pending();
		if ( $state && ! empty( $state['file'] ) ) {
			ARNSMESU_Protected_Files::delete( (string) $state['file'] );
		}
		delete_transient( self::PENDING . get_current_user_id() );
	}

	/* The CSV file ----------------------------------------------------------------------- */

	/**
	 * The rows of a stored CSV file by column name (lower case), keyed by their line.
	 *
	 * @param string $relative Stored path.
	 * @return array|WP_Error
	 */
	private static function rows( $relative ) {
		$path = ARNSMESU_Protected_Files::path( (string) $relative );
		if ( '' === $path || ! is_readable( $path ) ) {
			return new WP_Error( 'arnsmesu_dn_import_file', __( 'The uploaded file is no longer there. Upload it again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading the private import file line by line.
		if ( ! $handle ) {
			return new WP_Error( 'arnsmesu_dn_import_file', __( 'The uploaded file could not be read.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$first     = (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) fgets( $handle ) );
		$counts    = array(
			','  => substr_count( $first, ',' ),
			';'  => substr_count( $first, ';' ),
			"\t" => substr_count( $first, "\t" ),
		);
		$delimiter = (string) array_search( max( $counts ), $counts, true );
		$header    = array();
		foreach ( str_getcsv( rtrim( $first, "\r\n" ), $delimiter, '"', '\\' ) as $name ) {
			$header[] = strtolower( trim( (string) $name ) );
		}
		$rows = array();
		$line = 1;
		while ( true ) {
			$cells = fgetcsv( $handle, 0, $delimiter, '"', '\\' );
			if ( false === $cells ) {
				break;
			}
			++$line;
			if ( array( null ) === $cells ) {
				continue;
			}
			if ( count( $rows ) >= self::MAX_ROWS ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with fopen above.
				/* translators: %d: most rows of a file. */
				return new WP_Error( 'arnsmesu_dn_import_rows', sprintf( __( 'The file has more than %d rows. Split it into smaller files with the same source name.', 'arn-smart-site-utilities-for-elementor' ), self::MAX_ROWS ) );
			}
			$row = array();
			foreach ( $header as $index => $name ) {
				$row[ $name ] = isset( $cells[ $index ] ) ? trim( (string) $cells[ $index ] ) : '';
			}
			$rows[ $line ] = $row;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with fopen above.
		if ( ! in_array( 'import_id', $header, true ) || ! in_array( 'title', $header, true ) ) {
			return new WP_Error( 'arnsmesu_dn_import_columns', __( 'The file needs the columns import_id and title. Start from the template.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $rows;
	}

	/**
	 * A value of a row.
	 *
	 * @param array  $row Row.
	 * @param string $key Column.
	 * @return string
	 */
	private static function cell( array $row, $key ) {
		return isset( $row[ $key ] ) ? (string) $row[ $key ] : '';
	}

	/**
	 * A list of the file ("a|b").
	 *
	 * @param string $value Value.
	 * @return string[]
	 */
	private static function items( $value ) {
		return array_values( array_filter( array_map( 'trim', explode( '|', (string) $value ) ), 'strlen' ) );
	}

	/**
	 * A yes of the file ("1", "yes", "true", "y").
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function flag( $value ) {
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'yes', 'true', 'y' ), true );
	}

	/**
	 * A price of the file: Eastern Arabic digits become Latin, a comma before one or two last
	 * digits is the decimal separator, other commas and spaces are dropped.
	 *
	 * @param string $text Text.
	 * @return string|null "12.50", null when the text is not a price of 0 or more.
	 */
	public static function price( $text ) {
		$text = trim( (string) $text );
		$text = strtr( $text, array_combine( preg_split( '//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) );
		$text = str_replace( array( '٫', '٬', ' ' ), array( '.', ',', '' ), $text );
		if ( false === strpos( $text, '.' ) && 1 === preg_match( '/^\d+,\d{1,2}$/', $text ) ) {
			$text = str_replace( ',', '.', $text );
		}
		$text = str_replace( ',', '', $text );
		return 1 === preg_match( '/^\d{1,12}(\.\d{1,6})?$/', $text ) ? wc_format_decimal( $text ) : null;
	}

	/**
	 * The product of an import key.
	 *
	 * @param string $ref Key.
	 * @return int 0 when there is none.
	 */
	private static function product_of( $ref ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = 'product' AND p.post_status <> 'trash' LIMIT 1", $wpdb->postmeta, $wpdb->posts, self::META_REF, $ref ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The import marks.
	}

	/**
	 * Checks a file, or adds the next dishes of it (and, after the last one, the option groups).
	 *
	 * @param string $file   Stored path.
	 * @param string $batch  Source name.
	 * @param string $status Status of a dish without one (draft or publish).
	 * @param bool   $dry    Check only.
	 * @param int    $offset Index of the first item row of this step.
	 * @return array|WP_Error new, existing, problems (texts), samples, next (index, null at the end).
	 */
	private static function csv( $file, $batch, $status, $dry, $offset ) {
		$rows = self::rows( $file );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out     = array(
			'new'      => 0,
			'existing' => 0,
			'problems' => array(),
			'samples'  => array(),
			'next'     => null,
		);
		$items   = array();
		$options = array();
		foreach ( $rows as $line => $row ) {
			if ( 'option' === strtolower( self::cell( $row, 'row_type' ) ) ) {
				$options[ $line ] = $row;
			} else {
				$items[ $line ] = $row;
			}
		}
		$lines = array_keys( $items );
		$end   = $dry ? count( $lines ) : min( count( $lines ), $offset + self::STEP );
		for ( $index = $dry ? 0 : $offset; $index < $end; $index++ ) {
			$line = $lines[ $index ];
			$done = self::item( $batch, $status, $items[ $line ], $line, $dry );
			if ( is_wp_error( $done ) ) {
				$out['problems'][] = $done->get_error_message();
				continue;
			}
			++$out[ $done ];
			if ( 'new' === $done && $dry && count( $out['samples'] ) < 10 ) {
				$out['samples'][] = array(
					'title' => self::cell( $items[ $line ], 'title' ),
					'price' => '' !== self::cell( $items[ $line ], 'sizes' ) ? self::cell( $items[ $line ], 'sizes' ) : self::cell( $items[ $line ], 'price' ),
					'menu'  => self::cell( $items[ $line ], 'menu' ),
				);
			}
		}
		if ( ! $dry && $end < count( $lines ) ) {
			$out['next'] = $end;
			return $out;
		}
		foreach ( self::option_groups( $batch, $options, $items, $dry ) as $problem ) {
			$out['problems'][] = $problem;
		}
		return $out;
	}

	/**
	 * One item row: imported before, new (added unless checking) or a problem.
	 *
	 * @param string $batch  Source name.
	 * @param string $status Status of a dish without one.
	 * @param array  $row    Row.
	 * @param int    $line   Line of the file.
	 * @param bool   $dry    Check only.
	 * @return string|WP_Error new or existing.
	 */
	private static function item( $batch, $status, array $row, $line, $dry ) {
		$id    = self::cell( $row, 'import_id' );
		$title = sanitize_text_field( self::cell( $row, 'title' ) );
		if ( '' === $id || strlen( $id ) > 64 || '' === $title ) {
			/* translators: %d: line of the file. */
			return new WP_Error( 'arnsmesu_dn_import_row', sprintf( __( 'Line %d needs an import_id (at most 64 characters) and a title; it was skipped.', 'arn-smart-site-utilities-for-elementor' ), $line ) );
		}
		$ref = 'csv:' . $batch . ':' . $id;
		if ( self::product_of( $ref ) ) {
			return 'existing';
		}
		$sizes = array();
		foreach ( self::items( self::cell( $row, 'sizes' ) ) as $size ) {
			$at     = strrpos( $size, ':' );
			$amount = false === $at ? null : self::price( substr( $size, $at + 1 ) );
			$name   = false === $at ? '' : trim( sanitize_text_field( substr( $size, 0, $at ) ) );
			if ( null === $amount || '' === $name ) {
				/* translators: %d: line of the file. */
				return new WP_Error( 'arnsmesu_dn_import_sizes', sprintf( __( 'Line %d has a size not written as Name:price; it was skipped.', 'arn-smart-site-utilities-for-elementor' ), $line ) );
			}
			$sizes[ $name ] = $amount;
		}
		$price = '' !== self::cell( $row, 'price' ) ? self::price( self::cell( $row, 'price' ) ) : '';
		$sale  = '' !== self::cell( $row, 'sale_price' ) ? self::price( self::cell( $row, 'sale_price' ) ) : '';
		if ( null === $price || null === $sale ) {
			/* translators: %d: line of the file. */
			return new WP_Error( 'arnsmesu_dn_import_price', sprintf( __( 'Line %d has a price that is not a number; it was skipped.', 'arn-smart-site-utilities-for-elementor' ), $line ) );
		}
		if ( $dry ) {
			return 'new';
		}

		$product = $sizes ? new WC_Product_Variable() : new WC_Product_Simple();
		$given   = strtolower( self::cell( $row, 'status' ) );
		$product->set_name( $title );
		if ( '' !== self::cell( $row, 'slug' ) ) {
			$product->set_slug( sanitize_title( self::cell( $row, 'slug' ) ) );
		}
		$product->set_description( wp_kses_post( self::cell( $row, 'description' ) ) );
		$product->set_short_description( wp_kses_post( self::cell( $row, 'short_description' ) ) );
		$product->set_status( in_array( $given, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $given : $status );
		$product->set_menu_order( (int) self::cell( $row, 'menu_order' ) );
		$product->set_stock_status( 'outofstock' === strtolower( self::cell( $row, 'stock_status' ) ) ? 'outofstock' : 'instock' );
		$sku = sanitize_text_field( self::cell( $row, 'sku' ) );
		if ( '' !== $sku && ! wc_get_product_id_by_sku( $sku ) ) {
			$product->set_sku( $sku );
		}
		$image = self::cell( $row, 'featured_image' );
		if ( ctype_digit( $image ) && wp_attachment_is_image( (int) $image ) ) {
			$product->set_image_id( (int) $image );
		}
		$label = '' !== self::cell( $row, 'sizes_label' ) ? sanitize_text_field( self::cell( $row, 'sizes_label' ) ) : __( 'Size', 'arn-smart-site-utilities-for-elementor' );
		if ( $sizes ) {
			$attribute = new WC_Product_Attribute();
			$attribute->set_name( $label );
			$attribute->set_options( array_keys( $sizes ) );
			$attribute->set_visible( true );
			$attribute->set_variation( true );
			$product->set_attributes( array( $attribute ) );
		} else {
			$product->set_regular_price( (string) $price );
			if ( '' !== $sale && '' !== $price && (float) $sale < (float) $price ) {
				$product->set_sale_price( $sale );
			}
		}
		$product_id = (int) $product->save();
		if ( ! $product_id ) {
			/* translators: %d: line of the file. */
			return new WP_Error( 'arnsmesu_dn_import_write', sprintf( __( 'The dish of line %d could not be saved.', 'arn-smart-site-utilities-for-elementor' ), $line ) );
		}
		// The key first: a page left half way finds the dish and never adds it twice.
		update_post_meta( $product_id, self::META_REF, $ref );
		$position = 0;
		foreach ( $sizes as $name => $amount ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $product_id );
			$variation->set_attributes( array( sanitize_title( $label ) => $name ) );
			$variation->set_regular_price( $amount );
			$variation->set_menu_order( $position++ );
			$variation->set_status( 'publish' );
			$variation->save();
		}
		if ( $sizes ) {
			WC_Product_Variable::sync( $product_id );
		}

		$menus = array();
		foreach ( self::items( self::cell( $row, 'menu' ) ) as $path ) {
			$parts = array_slice( array_values( array_filter( array_map( 'trim', explode( '>', $path ) ), 'strlen' ) ), 0, 2 );
			if ( ! $parts ) {
				continue;
			}
			$term = self::menu_term( 'csv:' . $batch . ':menu:' . md5( $parts[0] ), $parts[0], 0 );
			if ( $term && isset( $parts[1] ) ) {
				$term = self::menu_term( 'csv:' . $batch . ':menu:' . md5( $parts[0] . '>' . $parts[1] ), $parts[1], $term );
			}
			if ( $term ) {
				$menus[] = $term;
			}
		}
		wp_set_object_terms( $product_id, array_values( array_unique( $menus ) ), ARNSMESU_Dining_Terms::MENU );
		wp_set_object_terms( $product_id, self::terms( ARNSMESU_Dining_Terms::ALLERGEN, self::items( self::cell( $row, 'allergens' ) ) ), ARNSMESU_Dining_Terms::ALLERGEN );
		wp_set_object_terms( $product_id, self::terms( ARNSMESU_Dining_Terms::DIET, self::items( self::cell( $row, 'diets' ) ) ), ARNSMESU_Dining_Terms::DIET );
		wp_set_object_terms( $product_id, self::items( sanitize_text_field( self::cell( $row, 'tags' ) ) ), 'product_tag' );
		$may = self::terms( ARNSMESU_Dining_Terms::ALLERGEN, self::items( self::cell( $row, 'may_contain' ) ) );
		if ( $may ) {
			update_post_meta( $product_id, ARNSMESU_Dining_Options::META_MAY_CONTAIN, $may );
		}
		return 'new';
	}

	/**
	 * A menu or section of the site: by its import key, else by its name under its parent (that
	 * term is used and never marked).
	 *
	 * @param string $key    Import key.
	 * @param string $name   Name.
	 * @param int    $parent Parent term ID (0: a menu; -1: a parent that is not there yet).
	 * @return int Term ID, 0 when there is none.
	 */
	private static function find_menu( $key, $name, $parent ) {
		$found = get_terms(
			array(
				'taxonomy'   => ARNSMESU_Dining_Terms::MENU,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 1,
				'meta_key'   => self::TERM_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- Admin import.
				'meta_value' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value -- Admin import.
			)
		);
		if ( is_array( $found ) && $found ) {
			return (int) $found[0];
		}
		if ( $parent < 0 ) {
			return 0;
		}
		$name = sanitize_text_field( $name );
		$same = get_terms(
			array(
				'taxonomy'   => ARNSMESU_Dining_Terms::MENU,
				'hide_empty' => false,
				'parent'     => (int) $parent,
				'name'       => $name,
			)
		);
		foreach ( is_array( $same ) ? $same : array() as $term ) {
			if ( wp_specialchars_decode( $term->name, ENT_QUOTES ) === $name ) {
				return (int) $term->term_id;
			}
		}
		return 0;
	}

	/**
	 * A menu or section of the site (find_menu()), else added with its import key.
	 *
	 * @param string $key    Import key.
	 * @param string $name   Name.
	 * @param int    $parent Parent term ID (0: a menu).
	 * @return int Term ID, 0 when it could not be added.
	 */
	private static function menu_term( $key, $name, $parent ) {
		$found = self::find_menu( $key, $name, $parent );
		if ( $found ) {
			return $found;
		}
		$made = wp_insert_term( sanitize_text_field( $name ), ARNSMESU_Dining_Terms::MENU, array( 'parent' => (int) $parent ) );
		if ( is_wp_error( $made ) ) {
			return 0;
		}
		update_term_meta( (int) $made['term_id'], self::TERM_KEY, $key );
		return (int) $made['term_id'];
	}

	/**
	 * Allergen or diet terms of keys or names; one the site lacks is added with its key (a name
	 * that gives no key, such as an Arabic one, with the key of its name: ARNSMESU_Dining_Terms::created()).
	 *
	 * @param string   $taxonomy Taxonomy.
	 * @param string[] $values   Keys or names.
	 * @return int[]
	 */
	private static function terms( $taxonomy, array $values ) {
		$ids = array();
		foreach ( $values as $value ) {
			$value = sanitize_text_field( $value );
			$key   = ARNSMESU_Dining_Terms::clean_key( str_replace( ' ', '-', strtolower( $value ) ) );
			$key   = isset( self::ALIASES[ $key ] ) ? self::ALIASES[ $key ] : $key;
			$term  = ARNSMESU_Dining_Terms::by_key( $taxonomy, '' !== $key ? $key : ARNSMESU_Dining_Terms::name_key( $value ) );
			if ( ! $term ) {
				foreach ( ARNSMESU_Dining_Terms::all_by_key( $taxonomy ) as $candidate ) {
					if ( 0 === strcasecmp( wp_specialchars_decode( $candidate->name, ENT_QUOTES ), $value ) ) {
						$term = $candidate;
						break;
					}
				}
			}
			if ( $term ) {
				$ids[] = (int) $term->term_id;
				continue;
			}
			$made = wp_insert_term( $value === $key ? ucfirst( str_replace( array( '-', '_' ), ' ', $value ) ) : $value, $taxonomy );
			if ( is_wp_error( $made ) ) {
				// A term of this name that the lookups above do not see (another term holds its key).
				if ( 'term_exists' === $made->get_error_code() && absint( $made->get_error_data() ) ) {
					$ids[] = absint( $made->get_error_data() );
				}
				continue;
			}
			if ( '' !== $key ) {
				update_term_meta( (int) $made['term_id'], ARNSMESU_Dining_Terms::META_KEY, $key );
			} else {
				ARNSMESU_Dining_Terms::created( (int) $made['term_id'], (int) $made['term_taxonomy_id'], $taxonomy );
			}
			ARNSMESU_Dining_Terms::forget();
			$ids[] = (int) $made['term_id'];
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * The option rows: the groups of each new dish of the file (a dish imported before keeps its
	 * own).
	 *
	 * @param string  $batch   Source name.
	 * @param array[] $options Option rows by line.
	 * @param array[] $items   Item rows by line.
	 * @param bool    $dry     Check only.
	 * @return string[] Problems.
	 */
	private static function option_groups( $batch, array $options, array $items, $dry ) {
		$problems = array();
		$known    = array();
		foreach ( $items as $row ) {
			$known[ self::cell( $row, 'import_id' ) ] = true;
		}
		$groups = array();
		foreach ( $options as $line => $row ) {
			$parent = self::cell( $row, 'parent_import_id' );
			$group  = sanitize_text_field( self::cell( $row, 'option_group' ) );
			$name   = sanitize_text_field( self::cell( $row, 'option_name' ) );
			$price  = '' === self::cell( $row, 'option_price' ) ? '0' : self::price( self::cell( $row, 'option_price' ) );
			if ( '' === $parent || '' === $group || '' === $name || null === $price || ! isset( $known[ $parent ] ) ) {
				/* translators: %d: line of the file. */
				$problems[] = sprintf( __( 'Option line %d needs a dish of the file, option_group, option_name and a price of 0 or more; it was skipped.', 'arn-smart-site-utilities-for-elementor' ), $line );
				continue;
			}
			if ( ! isset( $groups[ $parent ][ $group ] ) ) {
				$groups[ $parent ][ $group ] = array(
					'name'     => $group,
					'type'     => 'multi' === strtolower( self::cell( $row, 'option_selection' ) ) ? 'multi' : 'single',
					'required' => self::flag( self::cell( $row, 'option_required' ) ),
					'min'      => (int) self::cell( $row, 'option_min' ),
					'max'      => (int) self::cell( $row, 'option_max' ),
					'choices'  => array(),
				);
			}
			$groups[ $parent ][ $group ]['choices'][] = array(
				'name'    => $name,
				'price'   => $price,
				'default' => self::flag( self::cell( $row, 'option_default' ) ),
			);
		}
		if ( $dry ) {
			return $problems;
		}
		foreach ( $groups as $parent => $list ) {
			$product_id = self::product_of( 'csv:' . $batch . ':' . $parent );
			if ( ! $product_id || '' !== (string) get_post_meta( $product_id, ARNSMESU_Dining_Options::META, true ) ) {
				continue;
			}
			$clean = ARNSMESU_Dining_Options::sanitize( array( 'groups' => array_values( $list ) ) );
			if ( $clean['groups'] ) {
				update_post_meta( $product_id, ARNSMESU_Dining_Options::META, wp_slash( (string) wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) ) );
			}
		}
		return $problems;
	}

	/* Product categories ------------------------------------------------------------------ */

	/**
	 * Checks or adds the menus of the product categories.
	 *
	 * @param string $mode single or tree.
	 * @param bool   $dry  Check only.
	 * @return array menus (menus and sections added or to add), products (that get a menu),
	 *               capped (more products than read).
	 */
	private static function categories( $mode, $dry ) {
		$out   = array(
			'menus'    => 0,
			'products' => 0,
			'capped'   => false,
		);
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'orderby'    => 'name',
			)
		);
		// Category => its menu and its section: import key, name, parent key.
		$plan = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$name = wp_specialchars_decode( $term->name, ENT_QUOTES );
			if ( 'single' === $mode ) {
				$plan[ (int) $term->term_id ] = array(
					array( 'woo-cat:menu', __( 'Menu', 'arn-smart-site-utilities-for-elementor' ), '' ),
					array( 'woo-cat:' . $term->term_id, $name, 'woo-cat:menu' ),
				);
				continue;
			}
			$top = $term;
			for ( $depth = 0; $top->parent && $depth < 20; $depth++ ) {
				$parent = get_term( $top->parent, 'product_cat' );
				if ( ! $parent instanceof WP_Term ) {
					break;
				}
				$top = $parent;
			}
			$menu                         = 'woo-cat:' . $top->term_id;
			$plan[ (int) $term->term_id ] = array(
				array( $menu, wp_specialchars_decode( $top->name, ENT_QUOTES ), '' ),
				array( (int) $top->term_id === (int) $term->term_id ? $menu . ':own' : 'woo-cat:' . $term->term_id, $name, $menu ),
			);
		}

		// Import key => term ID (0: one a check would add).
		$ids      = array();
		$sections = array();
		foreach ( $plan as $category => $levels ) {
			foreach ( $levels as $level ) {
				if ( isset( $ids[ $level[0] ] ) ) {
					continue;
				}
				$parent           = '' === $level[2] ? 0 : ( $ids[ $level[2] ] ? (int) $ids[ $level[2] ] : -1 );
				$ids[ $level[0] ] = self::find_menu( $level[0], $level[1], $parent );
				if ( $ids[ $level[0] ] ) {
					continue;
				}
				++$out['menus'];
				if ( ! $dry ) {
					$ids[ $level[0] ] = self::menu_term( $level[0], $level[1], max( 0, $parent ) );
				}
			}
			$sections[ $category ] = $levels[1][0];
		}
		if ( ! $sections ) {
			return $out;
		}

		$products      = wc_get_products(
			array(
				'status'     => 'publish',
				'visibility' => 'catalog',
				'limit'      => self::MAX_PRODUCTS + 1,
				'return'     => 'ids',
				'orderby'    => 'ID',
				'order'      => 'ASC',
			)
		);
		$out['capped'] = count( $products ) > self::MAX_PRODUCTS;
		foreach ( array_slice( $products, 0, self::MAX_PRODUCTS ) as $product_id ) {
			$want    = array();
			$planned = false;
			$cats    = wp_get_object_terms( (int) $product_id, 'product_cat', array( 'fields' => 'ids' ) );
			foreach ( is_array( $cats ) ? $cats : array() as $cat ) {
				if ( ! isset( $sections[ (int) $cat ] ) ) {
					continue;
				}
				if ( $ids[ $sections[ (int) $cat ] ] ) {
					$want[] = (int) $ids[ $sections[ (int) $cat ] ];
				} else {
					$planned = true;
				}
			}
			$have = wp_get_object_terms( (int) $product_id, ARNSMESU_Dining_Terms::MENU, array( 'fields' => 'ids' ) );
			$new  = array_values( array_diff( array_unique( $want ), is_array( $have ) ? array_map( 'intval', $have ) : array() ) );
			if ( ! $new && ! $planned ) {
				continue;
			}
			++$out['products'];
			if ( ! $dry && $new ) {
				wp_set_object_terms( (int) $product_id, $new, ARNSMESU_Dining_Terms::MENU, true );
			}
		}
		return $out;
	}

	/* Page -------------------------------------------------------------------------------- */

	/**
	 * The hidden fields of a form of the page.
	 *
	 * @param string $do Change.
	 * @return void
	 */
	private static function form_fields( $do ) {
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
	}

	/**
	 * The page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to open this page.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$state = self::pending();
		$post  = admin_url( 'admin-post.php' );
		echo '<div class="wrap arnsmesu-dn-admin arnsmesu-dn-import"><h1>' . esc_html__( 'Import menu', 'arn-smart-site-utilities-for-elementor' ) . '</h1>';
		if ( $state && ! empty( $state['message'] ) ) {
			echo '<div class="notice notice-info"><p>' . esc_html( (string) $state['message'] ) . '</p></div>';
		}
		if ( $state && 'message' === $state['kind'] ) {
			delete_transient( self::PENDING . get_current_user_id() );
			$state = null;
		}
		if ( $state && 'csv' === $state['kind'] ) {
			if ( ! empty( $state['running'] ) ) {
				echo '<form method="post" action="' . esc_url( $post ) . '" class="arnsmesu-dn-import__continue">';
				self::form_fields( 'run' );
				echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Continue', 'arn-smart-site-utilities-for-elementor' ) . '</button> ' . esc_html__( 'The next dishes are added by themselves while this page is open.', 'arn-smart-site-utilities-for-elementor' ) . '</p></form>';
				wp_print_inline_script_tag( 'window.setTimeout(function(){var f=document.querySelector(".arnsmesu-dn-import__continue");if(f){f.submit();}},1000);' );
				echo '</div>';
				return;
			}
			/* translators: 1: new dishes, 2: rows imported before, 3: rows skipped. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Checked: %1$d new dishes, %2$d imported before, %3$d skipped.', 'arn-smart-site-utilities-for-elementor' ), $state['new'], $state['existing'], count( $state['problems'] ) ) ) . '</strong></p>';
			if ( $state['samples'] ) {
				echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Dish', 'arn-smart-site-utilities-for-elementor' ) . '</th><th scope="col">' . esc_html__( 'Price', 'arn-smart-site-utilities-for-elementor' ) . '</th><th scope="col">' . esc_html__( 'Menu', 'arn-smart-site-utilities-for-elementor' ) . '</th></tr></thead><tbody>';
				foreach ( $state['samples'] as $sample ) {
					echo '<tr><td>' . esc_html( $sample['title'] ) . '</td><td>' . esc_html( $sample['price'] ) . '</td><td>' . esc_html( $sample['menu'] ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
			if ( $state['problems'] ) {
				echo '<ul>';
				foreach ( array_slice( $state['problems'], 0, 50 ) as $problem ) {
					echo '<li>' . esc_html( $problem ) . '</li>';
				}
				echo '</ul>';
			}
		}
		if ( $state && in_array( $state['kind'], array( 'csv', 'categories' ), true ) ) {
			if ( 'categories' === $state['kind'] ) {
				/* translators: 1: menus and sections to add, 2: products to add to a menu. */
				echo '<p><strong>' . esc_html( sprintf( __( 'Checked: %1$d menus and sections to add, %2$d products to add to a menu.', 'arn-smart-site-utilities-for-elementor' ), $state['menus'], $state['products'] ) ) . '</strong></p>';
				if ( $state['capped'] ) {
					/* translators: %d: most products read. */
					echo '<p>' . esc_html( sprintf( __( 'Only the first %d products are read; run it again for the others.', 'arn-smart-site-utilities-for-elementor' ), self::MAX_PRODUCTS ) ) . '</p>';
				}
			}
			echo '<form method="post" action="' . esc_url( $post ) . '">';
			self::form_fields( 'csv' === $state['kind'] ? 'run' : 'categories_run' );
			echo '<p><button type="submit" class="button button-primary">' . esc_html( 'csv' === $state['kind'] ? __( 'Import the new dishes', 'arn-smart-site-utilities-for-elementor' ) : __( 'Add the menus', 'arn-smart-site-utilities-for-elementor' ) ) . '</button></p></form>';
			echo '<form method="post" action="' . esc_url( $post ) . '">';
			self::form_fields( 'discard' );
			echo '<p><button type="submit" class="button">' . esc_html__( 'Discard', 'arn-smart-site-utilities-for-elementor' ) . '</button></p></form></div>';
			return;
		}

		echo '<h2>' . esc_html__( 'Menu CSV file', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<p>' . esc_html__( 'Adds new dishes with their menu, allergens, diets and options. The file is checked first; dishes imported before stay as they are.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $post ) . '" enctype="multipart/form-data">';
		self::form_fields( 'check' );
		echo '<p><label for="arnsmesu-dn-import-file">' . esc_html__( 'CSV file (UTF-8, at most 2 MB)', 'arn-smart-site-utilities-for-elementor' ) . '</label> <input id="arnsmesu-dn-import-file" type="file" name="import_file" accept=".csv,text/csv" required> <a href="' . esc_url( plugins_url( 'menu-template.csv', __FILE__ ) ) . '" download>' . esc_html__( 'Download the template', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
		echo '<p><label for="arnsmesu-dn-import-batch">' . esc_html__( 'Source name (the same for every file of the same menu, such as old-site)', 'arn-smart-site-utilities-for-elementor' ) . '</label> <input id="arnsmesu-dn-import-batch" type="text" name="batch" maxlength="20" pattern="[a-z0-9_\-]+" required></p>';
		echo '<p><label for="arnsmesu-dn-import-status">' . esc_html__( 'Dishes without a status in the file', 'arn-smart-site-utilities-for-elementor' ) . '</label> <select id="arnsmesu-dn-import-status" name="status"><option value="draft">' . esc_html__( 'Draft', 'arn-smart-site-utilities-for-elementor' ) . '</option><option value="publish">' . esc_html__( 'Published', 'arn-smart-site-utilities-for-elementor' ) . '</option></select></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Check the file', 'arn-smart-site-utilities-for-elementor' ) . '</button></p></form>';

		echo '<h2>' . esc_html__( 'Menus from product categories', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<p>' . esc_html__( 'Adds menus and sections named after your product categories and puts the published products in them. Products are not copied or changed otherwise.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $post ) . '">';
		self::form_fields( 'categories_check' );
		echo '<p><label for="arnsmesu-dn-import-mode">' . esc_html__( 'Menus from', 'arn-smart-site-utilities-for-elementor' ) . '</label> <select id="arnsmesu-dn-import-mode" name="mode"><option value="single">' . esc_html__( 'One menu, each category a section', 'arn-smart-site-utilities-for-elementor' ) . '</option><option value="tree">' . esc_html__( 'Top categories are menus, the categories under them sections', 'arn-smart-site-utilities-for-elementor' ) . '</option></select></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Check', 'arn-smart-site-utilities-for-elementor' ) . '</button></p></form></div>';
	}
}
