<?php
/**
 * Events: the calendar file (.ics) of a date and the "Add to calendar" links
 * (bilet-e/ONERI.md K11; S2).
 *
 * RFC 5545: CRLF line ends, lines folded at 75 octets (never inside a UTF-8 character),
 * text values escaped, times in UTC (a whole-day date as dates). The UID is the same for
 * every file of a date, so a calendar that imports a later file (after a postponement)
 * updates the event instead of adding a second one; a cancelled date is written with
 * STATUS:CANCELLED. The file holds the event, its date, venue and page, never a name,
 * e-mail address or ticket.
 *
 * - The ticket e-mail attaches it (write() puts it into a private temporary folder of its
 *   own for wp_mail(), remove() takes it away right after).
 * - Anyone may download the file of a public event's date: /?arnvx_tk_ics=<date id>.
 * - google_url() is the "Google Calendar" link of the same date.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Ics {

	/** Query argument of the download. */
	const ARG = 'arnvx_tk_ics';

	/** Name of the file (its extension gives the text/calendar type). */
	const FILE_NAME = 'event.ics';

	/** Prefix of the temporary folder that holds one file. */
	const DIR_PREFIX = 'arnsmesu-tk-ics-';

	/** Longest line in octets, line break not counted (RFC 5545, 3.1). */
	const LINE_OCTETS = 75;

	/**
	 * Hooks the download (front end, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_download' ), 1 );
	}

	/**
	 * The calendar text of a date.
	 *
	 * @param array    $date Date row.
	 * @param int|null $now  Current UTC timestamp (tests).
	 * @return string '' when the date's event is not public.
	 */
	public static function build( array $date, $now = null ) {
		$post_id = ARNSMESU_Multilingual::object_id( (int) $date['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE );
		if ( ! ARNSMESU_Events_Post_Types::is_public_event( $post_id ) ) {
			return '';
		}
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//ARN Smart Site Utilities//Events//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:' . self::uid( (int) $date['id'] ),
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z', null === $now ? time() : (int) $now ),
		);
		if ( ! empty( $date['all_day'] ) ) {
			$lines[] = 'DTSTART;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $date['start_local'] . ' UTC' ) );
			$lines[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', strtotime( $date['end_local'] . ' UTC' ) + DAY_IN_SECONDS );
		} else {
			$lines[] = 'DTSTART:' . gmdate( 'Ymd\THis\Z', strtotime( $date['start_utc'] . ' UTC' ) );
			$lines[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', strtotime( $date['end_utc'] . ' UTC' ) );
		}
		$lines[] = 'SUMMARY:' . self::text( wp_strip_all_tags( get_the_title( $post_id ) ) );
		$venue   = ARNSMESU_Events_Post_Types::venue_line( ARNSMESU_Events_Post_Types::venue( $post_id ) );
		if ( '' !== $venue ) {
			$lines[] = 'LOCATION:' . self::text( $venue );
		}
		$url = get_permalink( $post_id );
		if ( $url ) {
			$lines[] = 'URL:' . self::text( $url );
		}
		$lines[] = 'STATUS:' . ( 'cancelled' === $date['status'] ? 'CANCELLED' : 'CONFIRMED' );
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode( '', array_map( array( __CLASS__, 'fold' ), $lines ) );
	}

	/**
	 * The download address of a date's file.
	 *
	 * @param int $occurrence_id Date.
	 * @return string
	 */
	public static function download_url( $occurrence_id ) {
		return add_query_arg( self::ARG, (int) $occurrence_id, home_url( '/' ) );
	}

	/**
	 * The "Google Calendar" link of a date.
	 *
	 * @param array $date Date row.
	 * @return string
	 */
	public static function google_url( array $date ) {
		$post_id = ARNSMESU_Multilingual::object_id( (int) $date['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE );
		if ( ! empty( $date['all_day'] ) ) {
			$dates = gmdate( 'Ymd', strtotime( $date['start_local'] . ' UTC' ) ) . '/' . gmdate( 'Ymd', strtotime( $date['end_local'] . ' UTC' ) + DAY_IN_SECONDS );
		} else {
			$dates = gmdate( 'Ymd\THis\Z', strtotime( $date['start_utc'] . ' UTC' ) ) . '/' . gmdate( 'Ymd\THis\Z', strtotime( $date['end_utc'] . ' UTC' ) );
		}
		return add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( wp_strip_all_tags( get_the_title( $post_id ) ) ),
				'dates'    => $dates,
				'location' => rawurlencode( ARNSMESU_Events_Post_Types::venue_line( ARNSMESU_Events_Post_Types::venue( $post_id ) ) ),
				'details'  => rawurlencode( (string) get_permalink( $post_id ) ),
			),
			'https://calendar.google.com/calendar/render'
		);
	}

	/**
	 * Sends the file of a date for /?arnvx_tk_ics=<id> (template_redirect).
	 *
	 * @return void
	 */
	public static function maybe_download() {
		if ( ! isset( $_GET[ self::ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public download.
			return;
		}
		$date    = ARNSMESU_Events_Occurrences::get( absint( wp_unslash( $_GET[ self::ARG ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public download.
		$content = $date ? self::build( $date ) : '';
		if ( '' === $content ) {
			status_header( 404 );
			nocache_headers();
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			exit;
		}
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::FILE_NAME . '"' );
		header( 'X-Robots-Tag: noindex' );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A calendar file, its text values escaped by text().
		exit;
	}

	/**
	 * Writes a calendar text into a new private temporary folder (0700, the file 0600).
	 *
	 * @param string $content Calendar text.
	 * @return string Path of the file, '' when it could not be written.
	 */
	public static function write( $content ) {
		$files = ARNSMESU_Events_Emails::temp_files();
		$dir   = trailingslashit( get_temp_dir() ) . self::DIR_PREFIX . wp_generate_password( 20, false );
		if ( ! $files->mkdir( $dir, 0700 ) ) {
			return '';
		}
		$file = $dir . '/' . self::FILE_NAME;
		if ( ! $files->put_contents( $file, $content, 0600 ) ) {
			$files->rmdir( $dir, true );
			return '';
		}
		return $file;
	}

	/**
	 * Removes a file made by write() and its folder; any other path is left alone.
	 *
	 * @param string $file Path from write().
	 * @return void
	 */
	public static function remove( $file ) {
		$file = (string) $file;
		$dir  = dirname( $file );
		if ( '' === $file || self::FILE_NAME !== basename( $file ) || 0 !== strpos( basename( $dir ), self::DIR_PREFIX ) ) {
			return;
		}
		if ( is_file( $file ) ) {
			wp_delete_file( $file );
		}
		if ( is_dir( $dir ) ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Own temporary folder.
		}
	}

	/**
	 * UID of a date: the same for every file of the date, unique per site.
	 *
	 * @param int $occurrence_id Date.
	 * @return string
	 */
	public static function uid( $occurrence_id ) {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return 'arnvx-tk-' . (int) $occurrence_id . '-' . substr( hash( 'sha256', home_url() ), 0, 12 ) . '@' . ( '' === $host ? 'localhost' : $host );
	}

	/**
	 * Escapes a TEXT value (RFC 5545, 3.3.11).
	 *
	 * @param string $value Plain text.
	 * @return string
	 */
	public static function text( $value ) {
		return str_replace(
			array( '\\', ';', ',', "\r\n", "\n", "\r" ),
			array( '\\\\', '\;', '\,', '\n', '\n', '\n' ),
			(string) $value
		);
	}

	/**
	 * Folds one content line at 75 octets without cutting a UTF-8 character; adds its CRLF.
	 *
	 * @param string $line Content line.
	 * @return string
	 */
	public static function fold( $line ) {
		$line   = (string) $line;
		$folded = '';
		$limit  = self::LINE_OCTETS;
		while ( strlen( $line ) > $limit ) {
			$cut = $limit;
			while ( $cut > 1 && 0x80 === ( ord( $line[ $cut ] ) & 0xC0 ) ) {
				$cut--;
			}
			$folded .= substr( $line, 0, $cut ) . "\r\n ";
			$line    = substr( $line, $cut );
			// A continuation line starts with the space, which counts.
			$limit = self::LINE_OCTETS - 1;
		}
		return $folded . $line . "\r\n";
	}
}
