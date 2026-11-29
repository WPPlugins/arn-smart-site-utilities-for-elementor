<?php
/**
 * Imports (4.0.0-e wave e10, bilet-e/ONERI.md S2): the uploaded CSV file of the event and donation
 * imports of this edition, which bring new records only (ARNSMESU_Events_Import,
 * ARNSMESU_Donations_Import). The file waits in the private folder (ARNSMESU_Protected_Files,
 * uploads/arnsmesu-private/import) between its check and its import and is deleted after the
 * import or when it is discarded.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The private folder's class is not in a class map: the modules that store files load it.
require_once dirname( __DIR__ ) . '/class-arnsmesu-protected-files.php';

final class ARNSMESU_Events_Import_File {

	/** Who may import. */
	const CAP = 'manage_options';

	/** Most data rows of a file. */
	const MAX_ROWS = 2000;

	/** Largest file. */
	const MAX_BYTES = 2097152;

	/**
	 * Stores an uploaded CSV file in the private folder.
	 *
	 * @param array $file An entry of $_FILES.
	 * @return string|WP_Error Stored path, relative to the private folder.
	 */
	public static function store( array $file ) {
		$stored = ARNSMESU_Protected_Files::store(
			'import',
			$file,
			array(
				'types'      => array( 'csv' => 'text/csv' ),
				'real_types' => array( 'csv' => array( 'text/csv', 'text/plain', 'application/csv' ) ),
				'max_bytes'  => self::MAX_BYTES,
			)
		);
		return is_wp_error( $stored ) ? new WP_Error( 'arnsmesu_import_file', __( 'Choose a CSV file of at most 2 MB.', 'arn-smart-site-utilities-for-elementor' ) ) : $stored;
	}

	/**
	 * The rows of a stored CSV file by column name (lower case); the delimiter is the header line's
	 * (comma, semicolon or tab).
	 *
	 * @param string $relative Stored path.
	 * @return array|WP_Error Rows (column => text) keyed by their line in the file; an error for a
	 *                        missing file or more than MAX_ROWS rows (nothing is left out).
	 */
	public static function rows( $relative ) {
		$path = ARNSMESU_Protected_Files::path( (string) $relative );
		if ( '' === $path || ! is_readable( $path ) ) {
			return new WP_Error( 'arnsmesu_import_file', __( 'The uploaded file is no longer there. Upload it again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading the private import file line by line.
		if ( ! $handle ) {
			return new WP_Error( 'arnsmesu_import_file', __( 'The uploaded file could not be read.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$first     = (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) fgets( $handle ) );
		$counts    = array(
			','  => substr_count( $first, ',' ),
			';'  => substr_count( $first, ';' ),
			"\t" => substr_count( $first, "\t" ),
		);
		$delimiter = (string) array_search( max( $counts ), $counts, true );
		$header    = array_map(
			static function ( $name ) {
				return strtolower( trim( (string) $name ) );
			},
			str_getcsv( rtrim( $first, "\r\n" ), $delimiter, '"', '\\' )
		);
		$rows = array();
		$line = 1;
		while ( true ) {
			$cells = fgetcsv( $handle, 0, $delimiter, '"', '\\' );
			if ( false === $cells ) {
				break;
			}
			$line++;
			if ( array( null ) === $cells ) {
				continue;
			}
			if ( count( $rows ) >= self::MAX_ROWS ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with fopen above.
				/* translators: %d: most rows of a file. */
				return new WP_Error( 'arnsmesu_import_rows', sprintf( __( 'The file has more than %d rows. Split it into smaller files with the same source name.', 'arn-smart-site-utilities-for-elementor' ), self::MAX_ROWS ) );
			}
			$row = array();
			foreach ( $header as $index => $name ) {
				$row[ $name ] = isset( $cells[ $index ] ) ? trim( (string) $cells[ $index ] ) : '';
			}
			$rows[ $line ] = $row;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Paired with fopen above.
		return $rows;
	}

	/**
	 * A value of a row.
	 *
	 * @param array  $row Row.
	 * @param string $key Column.
	 * @return string
	 */
	public static function cell( array $row, $key ) {
		return isset( $row[ $key ] ) ? (string) $row[ $key ] : '';
	}

	/**
	 * An amount ("12.50", a dot for the decimals) with four decimals, null when it is not one.
	 *
	 * @param string $value Text.
	 * @return string|null
	 */
	public static function amount( $value ) {
		$value = trim( (string) $value );
		return 1 === preg_match( '/^\d{1,15}(\.\d{1,8})?$/D', $value ) ? number_format( round( (float) $value, 4 ), 4, '.', '' ) : null;
	}

	/**
	 * A local date and time ("Y-m-d H:i"), '' when it is not one.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	public static function local( $value ) {
		return 1 === preg_match( '/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/', (string) $value, $parts ) ? $parts[1] . ' ' . $parts[2] : '';
	}

	/**
	 * A UTC date ("Y-m-d H:i:s"), null when it is not one.
	 *
	 * @param string $value Text.
	 * @return string|null
	 */
	public static function utc( $value ) {
		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', (string) $value ) ? (string) $value : null;
	}

	/**
	 * The source name given for a file (letters, digits, dashes; at most 20), '' when none.
	 *
	 * @param mixed $value Posted value.
	 * @return string
	 */
	public static function batch( $value ) {
		return is_scalar( $value ) ? substr( sanitize_key( (string) $value ), 0, 20 ) : '';
	}

	/**
	 * Keeps the check of a file for its import (per user, one day).
	 *
	 * @param string     $module events or donations.
	 * @param array|null $state File, source name, ticked fields, counts and problems; null removes it
	 *                          (and deletes its file).
	 * @return void
	 */
	public static function pending( $module, $state ) {
		$key = 'arnsmesu_import_' . sanitize_key( $module ) . '_' . get_current_user_id();
		if ( null === $state ) {
			$old = get_transient( $key );
			if ( is_array( $old ) && ! empty( $old['file'] ) ) {
				ARNSMESU_Protected_Files::delete( (string) $old['file'] );
			}
			delete_transient( $key );
			return;
		}
		set_transient( $key, $state, DAY_IN_SECONDS );
	}

	/**
	 * The kept check of a file, null when none.
	 *
	 * @param string $module events or donations.
	 * @return array|null
	 */
	public static function get_pending( $module ) {
		$state = get_transient( 'arnsmesu_import_' . sanitize_key( $module ) . '_' . get_current_user_id() );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Draws the Import tab of a module.
	 *
	 * @param string   $module      events or donations.
	 * @param callable $form_fields The screen's form_fields( $do, $back ).
	 * @param string   $back        Address of the tab.
	 * @param string   $intro       What the file brings.
	 * @param string   $template    Address of the template.
	 * @param array    $personal    Personal fields (field => label).
	 * @return void
	 */
	public static function render( $module, $form_fields, $back, $intro, $template, array $personal ) {
		if ( ! current_user_can( self::CAP ) ) {
			echo '<p>' . esc_html__( 'Only administrators can import data.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			return;
		}
		$pending = self::get_pending( $module );
		echo '<h2>' . esc_html__( 'Import a CSV file', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<p>' . esc_html( $intro ) . ' ' . esc_html__( 'The file is checked first; the import then adds new records only: rows imported before are left as they are, and no e-mail is sent.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		if ( $pending ) {
			/* translators: 1: new records, 2: records imported before, 3: rows skipped. */
			echo '<p><strong>' . esc_html( sprintf( __( 'Checked: %1$d new, %2$d imported before, %3$d skipped.', 'arn-smart-site-utilities-for-elementor' ), $pending['new'], $pending['existing'], count( $pending['problems'] ) ) ) . '</strong></p>';
			if ( $pending['problems'] ) {
				echo '<ul>';
				foreach ( array_slice( $pending['problems'], 0, 50 ) as $problem ) {
					echo '<li>' . esc_html( $problem ) . '</li>';
				}
				echo '</ul>';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			call_user_func( $form_fields, 'import_run', $back );
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Import the new records', 'arn-smart-site-utilities-for-elementor' ) . '</button></p></form>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			call_user_func( $form_fields, 'import_discard', $back );
			echo '<p><button type="submit" class="button">' . esc_html__( 'Discard the file', 'arn-smart-site-utilities-for-elementor' ) . '</button></p></form>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data">';
		call_user_func( $form_fields, 'import_check', $back );
		echo '<p><label>' . esc_html__( 'CSV file (UTF-8, at most 2 MB):', 'arn-smart-site-utilities-for-elementor' ) . ' <input type="file" name="import_file" accept=".csv,text/csv" required></label> <a href="' . esc_url( $template ) . '" download>' . esc_html__( 'Download the template', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
		echo '<p><label>' . esc_html__( 'Source name (the same name for every file of the same source, e.g. bank-2026):', 'arn-smart-site-utilities-for-elementor' ) . ' <input type="text" name="batch" maxlength="20" pattern="[a-z0-9_-]+" required></label></p>';
		echo '<fieldset><legend>' . esc_html__( 'Personal data to bring (off unless you tick it)', 'arn-smart-site-utilities-for-elementor' ) . '</legend>';
		foreach ( $personal as $field => $label ) {
			echo '<p><label><input type="checkbox" name="personal[]" value="' . esc_attr( $field ) . '"> ' . esc_html( $label ) . '</label></p>';
		}
		echo '</fieldset><p><button type="submit" class="button button-primary">' . esc_html__( 'Check the file', 'arn-smart-site-utilities-for-elementor' ) . '</button></p></form>';
	}
}
