<?php
/**
 * Gate (4.0.0-e, bilet-e/ONERI.md K11): the image of a QR ticket.
 *
 * The modules come from the plugin's bundled QR encoder (ARNSMESU_Qr_Code: BaconQrCode,
 * prefixed with ARNSMESU\Vendor, error correction M; the same modules as ARN Smart
 * Vendix's QR codes). This class draws them:
 * - svg(): for the ticket page (scales with the page, prints sharp);
 * - png(): for e-mails (an embedded image and an attachment; mail programs rarely show
 *   SVG or data: addresses). GD draws it when PHP has it, else a small PNG writer of
 *   this class (zlib).
 * The quiet zone of four modules is part of both images. Without the encoder (a copy
 * without includes/vendor, or PHP without iconv) there is no image: the ticket keeps its
 * typed code and its page link.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Qr {

	/** Modules of white around the code (the quiet zone of the QR code standard). */
	const QUIET = 4;

	/** Pixels per module of an e-mail image. */
	const PNG_SCALE = 8;

	/**
	 * Whether QR images can be made in this request.
	 *
	 * @return bool
	 */
	public static function available() {
		return class_exists( 'ARNSMESU_Qr_Code' ) && ARNSMESU_Qr_Code::available();
	}

	/**
	 * The modules of a QR code: rows of 1 (dark) and 0, without the quiet zone.
	 *
	 * @param string $text QR text.
	 * @return int[][]|null Null without the encoder, for an empty text or one too long.
	 */
	public static function matrix( $text ) {
		return self::available() ? ARNSMESU_Qr_Code::matrix( (string) $text ) : null;
	}

	/**
	 * A QR code as an SVG (the stylesheet of the page makes it fill its box).
	 *
	 * @param string $text  QR text.
	 * @param string $label Text of the image for screen readers.
	 * @return string '' when no QR code can be made.
	 */
	public static function svg( $text, $label = '' ) {
		return self::available() ? ARNSMESU_Qr_Code::svg( (string) $text, array( 'label' => (string) $label ) ) : '';
	}

	/**
	 * A QR code as a PNG image.
	 *
	 * @param string $text  QR text.
	 * @param int    $scale Pixels per module (1-20).
	 * @return string PNG bytes, '' when no image can be made.
	 */
	public static function png( $text, $scale = self::PNG_SCALE ) {
		$rows = self::matrix( $text );
		if ( null === $rows ) {
			return '';
		}
		$scale = max( 1, min( 20, (int) $scale ) );
		if ( function_exists( 'imagecreate' ) && function_exists( 'imagepng' ) ) {
			$png = self::png_gd( $rows, $scale );
			if ( '' !== $png ) {
				return $png;
			}
		}
		return self::png_plain( $rows, $scale );
	}

	/**
	 * The PNG drawn with GD.
	 *
	 * @param int[][] $rows  Modules.
	 * @param int     $scale Pixels per module.
	 * @return string PNG bytes, '' when GD failed.
	 */
	private static function png_gd( array $rows, $scale ) {
		$size  = ( count( $rows ) + 2 * self::QUIET ) * $scale;
		$image = imagecreate( $size, $size );
		if ( false === $image ) {
			return '';
		}
		imagecolorallocate( $image, 255, 255, 255 );
		$dark = imagecolorallocate( $image, 0, 0, 0 );
		foreach ( $rows as $y => $row ) {
			foreach ( $row as $x => $module ) {
				if ( $module ) {
					$left = ( $x + self::QUIET ) * $scale;
					$top  = ( $y + self::QUIET ) * $scale;
					imagefilledrectangle( $image, $left, $top, $left + $scale - 1, $top + $scale - 1, $dark );
				}
			}
		}
		// The image is freed with the variable (imagedestroy() is deprecated from PHP 8.5).
		ob_start();
		$made = imagepng( $image, null, 9 );
		$png  = (string) ob_get_clean();
		return $made ? $png : '';
	}

	/**
	 * The PNG written without GD: 8-bit grey, one IDAT chunk compressed with zlib.
	 *
	 * @param int[][] $rows  Modules.
	 * @param int     $scale Pixels per module.
	 * @return string PNG bytes, '' without zlib.
	 */
	private static function png_plain( array $rows, $scale ) {
		if ( ! function_exists( 'gzcompress' ) ) {
			return '';
		}
		$modules = count( $rows ) + 2 * self::QUIET;
		$size    = $modules * $scale;
		$white   = "\0" . str_repeat( "\xFF", $size );
		$raw     = str_repeat( $white, self::QUIET * $scale );
		foreach ( $rows as $row ) {
			$line = str_repeat( "\xFF", self::QUIET * $scale );
			foreach ( $row as $module ) {
				$line .= str_repeat( $module ? "\x00" : "\xFF", $scale );
			}
			$line .= str_repeat( "\xFF", self::QUIET * $scale );
			$raw  .= str_repeat( "\0" . $line, $scale );
		}
		$raw .= str_repeat( $white, self::QUIET * $scale );

		return "\x89PNG\r\n\x1A\n"
			. self::chunk( 'IHDR', pack( 'NNCCCCC', $size, $size, 8, 0, 0, 0, 0 ) )
			. self::chunk( 'IDAT', (string) gzcompress( $raw, 9 ) )
			. self::chunk( 'IEND', '' );
	}

	/**
	 * One PNG chunk: length, type, data and the CRC of type and data.
	 *
	 * @param string $type Four-letter type.
	 * @param string $data Data.
	 * @return string
	 */
	private static function chunk( $type, $data ) {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}
}
