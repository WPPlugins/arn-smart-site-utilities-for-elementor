<?php
/**
 * Listings CSV import (VDX-F-074): the listing CSV file and the rules of its values.
 *
 * The file: UTF-8 text (a leading byte order mark is dropped; UTF-16 and bytes that are
 * not UTF-8 are refused with a clear message), comma, semicolon or tab between cells (found
 * from the header line; the mapping screen can change it), RFC 4180 quotes without a
 * backslash escape, line breaks inside quoted cells, CRLF or LF. The first row names the
 * columns. Rows are read from a byte offset, so an import reads the file in pieces and
 * goes on where it stopped.
 *
 * Values: lists are split by "|", taxonomy paths by ">", numbers take a decimal point (or
 * a decimal comma when the import says so) and no thousands separator; Arabic-Indic and
 * Persian digits, the Arabic decimal and thousands marks and direction marks become plain
 * ASCII without mbstring; dates are ISO 8601.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Import_Csv {

	/** Largest CSV file an import takes (20 MB). */
	const MAX_BYTES = 20971520;

	/** Cell separators the reader knows. */
	const DELIMITERS = array( ',', ';', "\t" );

	/** Separator of the values of a list cell. */
	const LIST_SEPARATOR = '|';

	/** Separator of the levels of a taxonomy path. */
	const PATH_SEPARATOR = '>';

	/** UTF-8 byte order mark. */
	const BOM = "\xEF\xBB\xBF";

	/** Bytes read from the start of a file to check its text and find its separator. */
	const HEAD_BYTES = 65536;

	/**
	 * Digits and marks of Arabic script as ASCII (UTF-8 bytes => ASCII), and the direction
	 * marks and no-break spaces that only disturb a number, a date or a phone number.
	 */
	const DIGIT_MAP = array(
		"\xD9\xA0"     => '0',
		"\xD9\xA1"     => '1',
		"\xD9\xA2"     => '2',
		"\xD9\xA3"     => '3',
		"\xD9\xA4"     => '4',
		"\xD9\xA5"     => '5',
		"\xD9\xA6"     => '6',
		"\xD9\xA7"     => '7',
		"\xD9\xA8"     => '8',
		"\xD9\xA9"     => '9',
		"\xDB\xB0"     => '0',
		"\xDB\xB1"     => '1',
		"\xDB\xB2"     => '2',
		"\xDB\xB3"     => '3',
		"\xDB\xB4"     => '4',
		"\xDB\xB5"     => '5',
		"\xDB\xB6"     => '6',
		"\xDB\xB7"     => '7',
		"\xDB\xB8"     => '8',
		"\xDB\xB9"     => '9',
		"\xD9\xAB"     => '.',
		"\xD9\xAC"     => '',
		"\xE2\x80\x8E" => '',
		"\xE2\x80\x8F" => '',
		"\xE2\x80\xAA" => '',
		"\xE2\x80\xAB" => '',
		"\xE2\x80\xAC" => '',
		"\xE2\x80\xAD" => '',
		"\xE2\x80\xAE" => '',
		"\xE2\x81\xA6" => '',
		"\xE2\x81\xA7" => '',
		"\xE2\x81\xA8" => '',
		"\xE2\x81\xA9" => '',
		"\xC2\xA0"     => '',
		"\xE2\x80\xAF" => '',
	);

	/* The file ------------------------------------------------------------------------ */

	/**
	 * What a CSV file holds before the mapping: its separator, its columns and the first
	 * data row as a sample.
	 *
	 * @param string $file      Path of the file.
	 * @param string $delimiter Separator to use; '' finds it from the header line.
	 * @return array|WP_Error delimiter, columns (index => unique name), sample (column => value),
	 *                        offset (byte of the first data row), size.
	 */
	public static function inspect( $file, $delimiter = '' ) {
		$handle = is_readable( $file ) ? fopen( $file, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A private file of the import, read in pieces.
		if ( ! $handle ) {
			return new WP_Error( 'file', __( 'The file could not be read.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$head  = (string) fread( $handle, self::HEAD_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		$start = 0 === strpos( $head, self::BOM ) ? 3 : 0;
		if ( '' !== self::encoding_problem( $head, strlen( $head ) >= self::HEAD_BYTES ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'encoding', __( 'The file is not UTF-8 text. In Excel choose "Save as" and the type "CSV UTF-8 (comma delimited)", then upload it again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! in_array( $delimiter, self::DELIMITERS, true ) ) {
			$delimiter = self::detect_delimiter( self::first_line( substr( $head, $start ) ) );
		}

		fseek( $handle, $start );
		$header = fgetcsv( $handle, 0, $delimiter, '"', '' );
		$offset = (int) ftell( $handle );
		$sample = fgetcsv( $handle, 0, $delimiter, '"', '' );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$columns = is_array( $header ) ? self::columns( $header ) : array();
		if ( ! $columns ) {
			return new WP_Error( 'header', __( 'The first row of the file must name the columns.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$values = array();
		foreach ( $columns as $index => $column ) {
			$value             = is_array( $sample ) && isset( $sample[ $index ] ) ? (string) $sample[ $index ] : '';
			$values[ $column ] = self::valid_utf8( $value ) ? $value : '';
		}

		return array(
			'delimiter' => $delimiter,
			'columns'   => $columns,
			'sample'    => $values,
			'offset'    => $offset,
			'size'      => (int) filesize( $file ),
		);
	}

	/**
	 * The first line of a text, outside quoted cells.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function first_line( $text ) {
		$text   = (string) $text;
		$quoted = false;
		$length = strlen( $text );
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $text[ $i ];
			if ( '"' === $char ) {
				$quoted = ! $quoted;
			} elseif ( ! $quoted && ( "\n" === $char || "\r" === $char ) ) {
				return substr( $text, 0, $i );
			}
		}

		return $text;
	}

	/**
	 * Why the start of a file is not UTF-8 text: 'utf16' for a UTF-16 byte order mark,
	 * 'invalid' for bytes that are not UTF-8, '' when it is fine.
	 *
	 * @param string $head The first bytes of the file.
	 * @param bool   $cut  Whether the bytes are a sample cut from a longer file (a character
	 *                     cut at the very end of the sample is then allowed).
	 * @return string
	 */
	public static function encoding_problem( $head, $cut = true ) {
		$head = (string) $head;
		if ( 0 === strpos( $head, "\xFF\xFE" ) || 0 === strpos( $head, "\xFE\xFF" ) ) {
			return 'utf16';
		}
		if ( 0 === strpos( $head, self::BOM ) ) {
			$head = substr( $head, 3 );
		}
		// A multi-byte character cut by the sample size: up to three bytes at the end may be dropped.
		for ( $drop = 0; $drop < ( $cut ? 4 : 1 ); $drop++ ) {
			$part = $drop > 0 ? substr( $head, 0, -$drop ) : $head;
			if ( self::valid_utf8( (string) $part ) ) {
				return '';
			}
		}

		return 'invalid';
	}

	/**
	 * The separator of a header line: the most frequent of comma, semicolon and tab outside
	 * quotes; comma when none appears.
	 *
	 * @param string $line Header line.
	 * @return string
	 */
	public static function detect_delimiter( $line ) {
		$line   = (string) $line;
		$counts = array_fill_keys( self::DELIMITERS, 0 );
		$quoted = false;
		$length = strlen( $line );
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $line[ $i ];
			if ( '"' === $char ) {
				$quoted = ! $quoted;
			} elseif ( ! $quoted && isset( $counts[ $char ] ) ) {
				++$counts[ $char ];
			}
		}
		$best = ',';
		foreach ( $counts as $delimiter => $count ) {
			if ( $count > $counts[ $best ] ) {
				$best = $delimiter;
			}
		}

		return $best;
	}

	/**
	 * Unique column names of a header row: trimmed, without the byte order mark and control
	 * characters; an empty name becomes "column_<n>", a repeated one gets "#2", "#3" …
	 *
	 * @param array $header Header cells.
	 * @return string[] Index => name; empty when the row names nothing.
	 */
	public static function columns( array $header ) {
		$columns = array();
		$seen    = array();
		$named   = 0;
		foreach ( array_values( $header ) as $index => $cell ) {
			$name = is_scalar( $cell ) && self::valid_utf8( (string) $cell ) ? (string) $cell : '';
			$name = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', '', str_replace( self::BOM, '', $name ) ) );
			if ( '' === $name ) {
				$name = 'column_' . ( $index + 1 );
			} else {
				++$named;
			}
			if ( isset( $seen[ $name ] ) ) {
				++$seen[ $name ];
				$name .= '#' . $seen[ $name ];
			} else {
				$seen[ $name ] = 1;
			}
			$columns[ $index ] = $name;
		}

		return $named > 0 ? $columns : array();
	}

	/**
	 * Rows of the file from a byte offset: at most $limit rows, and no row started after the
	 * deadline. Blank lines are left out. A row whose cells are not UTF-8 comes back with
	 * 'invalid' set and no values.
	 *
	 * @param string $file      Path of the file.
	 * @param string $delimiter Separator.
	 * @param array  $columns   Index => column name (inspect()).
	 * @param int    $offset    Byte offset of the next row.
	 * @param int    $line      Number of the last row read (the header is row 1).
	 * @param int    $limit     Most rows.
	 * @param float  $deadline  microtime( true ) after which no row is started.
	 * @return array rows (each: line, values, invalid, next => array( offset, line ) after
	 *               this row), offset, line, done, error ('' or 'file').
	 */
	public static function read( $file, $delimiter, array $columns, $offset, $line, $limit, $deadline ) {
		$handle = is_readable( $file ) ? fopen( $file, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A private file of the import, read in pieces.
		if ( ! $handle ) {
			return array(
				'rows'   => array(),
				'offset' => (int) $offset,
				'line'   => (int) $line,
				'done'   => true,
				'error'  => 'file',
			);
		}
		fseek( $handle, (int) $offset );
		$rows = array();
		$done = false;
		$line = (int) $line;
		while ( count( $rows ) < $limit && microtime( true ) < $deadline ) {
			$cells = fgetcsv( $handle, 0, $delimiter, '"', '' );
			if ( false === $cells ) {
				$done = true;
				break;
			}
			++$line;
			if ( array( null ) === $cells || ( 1 === count( $cells ) && '' === trim( (string) $cells[0] ) ) ) {
				continue;
			}
			$row = array(
				'line'    => $line,
				'values'  => array(),
				'invalid' => false,
			);
			foreach ( $columns as $index => $column ) {
				$value = isset( $cells[ $index ] ) ? (string) $cells[ $index ] : '';
				if ( ! self::valid_utf8( $value ) ) {
					$row['invalid'] = true;
					$row['values']  = array();
					break;
				}
				$row['values'][ $column ] = $value;
			}
			$row['next'] = array( (int) ftell( $handle ), $line );
			$rows[]      = $row;
		}
		if ( ! $done && feof( $handle ) ) {
			$done = true;
		}
		$offset = (int) ftell( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return array(
			'rows'   => $rows,
			'offset' => $offset,
			'line'   => $line,
			'done'   => $done,
			'error'  => '',
		);
	}

	/* Values ---------------------------------------------------------------------------- */

	/**
	 * Whether a string is valid UTF-8.
	 *
	 * @param string $value Text.
	 * @return bool
	 */
	public static function valid_utf8( $value ) {
		return '' === (string) $value || 1 === preg_match( '//u', (string) $value );
	}

	/**
	 * A column name for the automatic mapping: trimmed, without a "#2" ending, ASCII letters
	 * in lower case, spaces and dashes as "_" (other letters stay as they are).
	 *
	 * @param string $name Column name.
	 * @return string
	 */
	public static function key( $name ) {
		$name = trim( (string) preg_replace( '/#\d+$/', '', (string) $name ) );
		$name = strtr( $name, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );

		return (string) preg_replace( '/[\s\-]+/', '_', $name );
	}

	/**
	 * The values of a list cell, trimmed, empty ones left out.
	 *
	 * @param string $value Cell.
	 * @return string[]
	 */
	public static function split_list( $value ) {
		$items = array();
		foreach ( explode( self::LIST_SEPARATOR, (string) $value ) as $item ) {
			$item = trim( $item );
			if ( '' !== $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * The levels of a taxonomy path "Parent > Child > Grandchild".
	 *
	 * @param string $path Path.
	 * @return string[] Names from the top level down; empty when a level is empty.
	 */
	public static function split_path( $path ) {
		$levels = array_map( 'trim', explode( self::PATH_SEPARATOR, (string) $path ) );
		foreach ( $levels as $level ) {
			if ( '' === $level ) {
				return array();
			}
		}

		return $levels;
	}

	/**
	 * A number, date or phone cell with Arabic-Indic and Persian digits as ASCII digits, the
	 * Arabic decimal mark as ".", without the Arabic thousands mark, direction marks and
	 * no-break spaces; trimmed.
	 *
	 * @param string $value Cell.
	 * @return string
	 */
	public static function digits( $value ) {
		return trim( strtr( (string) $value, self::DIGIT_MAP ) );
	}

	/**
	 * A number cell as a plain decimal string: "1250000.50" (or "1250000,50" with a decimal
	 * comma). Thousands separators are not allowed, so "1.250.000" and "1,250" are refused
	 * and reported, never guessed.
	 *
	 * @param string $value         Cell.
	 * @param bool   $decimal_comma Whether the decimal separator is a comma.
	 * @return string|null '' for an empty cell, null when it is not a number.
	 */
	public static function number( $value, $decimal_comma = false ) {
		$value = str_replace( ' ', '', self::digits( $value ) );
		if ( '' === $value ) {
			return '';
		}
		if ( $decimal_comma ) {
			if ( false !== strpos( $value, '.' ) ) {
				return null;
			}
			$value = str_replace( ',', '.', $value );
		}
		if ( ! preg_match( '/^[+-]?(\d+(\.\d+)?|\.\d+)$/', $value ) ) {
			return null;
		}
		$value = ltrim( $value, '+' );
		if ( '.' === $value[0] ) {
			return '0' . $value;
		}

		return 0 === strpos( $value, '-.' ) ? '-0' . substr( $value, 1 ) : $value;
	}

	/**
	 * A yes/no cell: 1/0, yes/no, true/false, y/n, on/off in any case.
	 *
	 * @param string $value Cell.
	 * @return bool|null Null for an empty cell or another value.
	 */
	public static function boolean( $value ) {
		$value = self::key( self::digits( $value ) );
		if ( in_array( $value, array( '1', 'yes', 'true', 'y', 'on' ), true ) ) {
			return true;
		}
		if ( in_array( $value, array( '0', 'no', 'false', 'n', 'off' ), true ) ) {
			return false;
		}

		return null;
	}

	/**
	 * The parts of an ISO 8601 date or date and time: "2026-11-23", "2026-11-23 14:30",
	 * "2026-11-23 14:30:05", "2026-11-23T14:30:00+03:00", "…Z". Day-first forms such as
	 * "23/11/2026" are refused (the order is ambiguous).
	 *
	 * @param string $value Cell.
	 * @return array|null year, month, day, hour, minute, second, time (whether a time was
	 *                    given), offset (seconds east of UTC; null without a zone).
	 */
	public static function date( $value ) {
		$value = self::digits( $value );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2}))?(Z|[+-]\d{2}:?\d{2})?)?$/', $value, $parts ) ) {
			return null;
		}
		$date = array(
			'year'   => (int) $parts[1],
			'month'  => (int) $parts[2],
			'day'    => (int) $parts[3],
			'hour'   => isset( $parts[4] ) && '' !== $parts[4] ? (int) $parts[4] : 0,
			'minute' => isset( $parts[5] ) && '' !== $parts[5] ? (int) $parts[5] : 0,
			'second' => isset( $parts[6] ) && '' !== $parts[6] ? (int) $parts[6] : 0,
			'time'   => isset( $parts[4] ) && '' !== $parts[4],
			'offset' => null,
		);
		if ( ! checkdate( $date['month'], $date['day'], $date['year'] ) || $date['hour'] > 23 || $date['minute'] > 59 || $date['second'] > 59 ) {
			return null;
		}
		if ( isset( $parts[7] ) && '' !== $parts[7] ) {
			$zone           = str_replace( ':', '', $parts[7] );
			$sign           = '-' === $zone[0] ? -1 : 1;
			$date['offset'] = 'Z' === $zone ? 0 : $sign * ( (int) substr( $zone, 1, 2 ) * HOUR_IN_SECONDS + (int) substr( $zone, 3, 2 ) * MINUTE_IN_SECONDS );
		}

		return $date;
	}
}
