<?php
/**
 * QR codes drawn on the server: the modules of a text and an inline SVG.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * QR codes with no remote service. The modules come from the bundled encoder of
 * BaconQrCode 2.0.8 (includes/vendor/bacon-qr-code, with DASPRiD Enum 1.0.7 in
 * includes/vendor/dasprid-enum; both BSD-2-Clause), whose namespaces are prefixed with
 * ARNSMESU\Vendor so another copy of the library on the site cannot clash with it. Only
 * the encoder is bundled, not the library's image renderers: svg() draws the SVG, and a
 * caller that needs another image (a PNG) builds it from matrix().
 *
 * The encoder's class loader is registered with the first QR code of a request, so its
 * files load only where a QR code is made; this class hooks nothing. The same text gives
 * the same modules as the QR codes of ARN Smart Vendix (ARNMRTVNDX_Documents_Barcodes):
 * plain ASCII is written as it is, other text as UTF-8 with its ECI mark.
 */
final class ARNSMESU_Qr_Code {

	/** Namespace of the bundled encoder and of its enum library. */
	const VENDOR = 'ARNSMESU\\Vendor\\';

	/** Folders of the bundled libraries under includes/vendor/, by namespace (PSR-4). */
	const FOLDERS = array(
		'ARNSMESU\\Vendor\\BaconQrCode\\'   => 'bacon-qr-code/src/',
		'ARNSMESU\\Vendor\\DASPRiD\\Enum\\' => 'dasprid-enum/src/',
	);

	/** Error correction levels: about 7, 15, 25 and 30 percent of a damaged code can be read back. */
	const LEVELS = array( 'L', 'M', 'Q', 'H' );

	/** Most bytes of a text: what a QR code holds at most (7,089 digits); a longer text is not encoded at all. */
	const MAX_LENGTH = 7089;

	/** Modules of white around a QR code (the quiet zone of the QR code standard). */
	const QUIET = 4;

	/** Pixels of one module in svg() when no size is given. */
	const MODULE_PIXELS = 4;

	/** @var bool|null Whether QR codes can be made in this request (available()). */
	private static $available = null;

	/**
	 * Whether QR codes can be made: the encoder is in the package and loads, and PHP has
	 * iconv and ctype (the encoder converts the text with iconv and picks its mode with
	 * ctype_digit()). The encoder needs no mbstring.
	 *
	 * @return bool
	 */
	public static function available() {
		if ( null !== self::$available ) {
			return self::$available;
		}
		if ( ! function_exists( 'iconv' ) || ! function_exists( 'ctype_digit' ) || ! is_readable( __DIR__ . '/vendor/bacon-qr-code/src/Encoder/Encoder.php' ) ) {
			self::$available = false;
			return false;
		}

		// Reached once per request (the answer is kept in $available), so the loader is registered once.
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
		self::$available = (bool) self::quietly(
			static function () {
				return class_exists( self::VENDOR . 'BaconQrCode\\Encoder\\Encoder' );
			}
		);
		return self::$available;
	}

	/**
	 * Loads a class of the bundled libraries from its file (registered by available()).
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		foreach ( self::FOLDERS as $prefix => $folder ) {
			if ( 0 !== strpos( $class_name, $prefix ) ) {
				continue;
			}
			$file = __DIR__ . '/vendor/' . $folder . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
			return;
		}
	}

	/**
	 * The modules of a QR code: rows of 1 (dark) and 0, without the quiet zone. The
	 * smallest QR code version that holds the text is used.
	 *
	 * @param string $text  Text.
	 * @param string $level Error correction level: L, M (default), Q or H.
	 * @return int[][]|null Null without the encoder, for an empty text, an unknown level or a text too long for a QR code.
	 */
	public static function matrix( $text, $level = 'M' ) {
		$text  = (string) $text;
		$level = strtoupper( (string) $level );
		if ( '' === $text || strlen( $text ) > self::MAX_LENGTH || ! in_array( $level, self::LEVELS, true ) || ! self::available() ) {
			return null;
		}

		$encoding = 1 === preg_match( '/^[\x20-\x7E]*$/', $text ) ? 'ISO-8859-1' : 'UTF-8';
		try {
			$code = self::quietly(
				static function () use ( $text, $level, $encoding ) {
					return \ARNSMESU\Vendor\BaconQrCode\Encoder\Encoder::encode( $text, \ARNSMESU\Vendor\BaconQrCode\Common\ErrorCorrectionLevel::valueOf( $level ), $encoding );
				}
			);
		} catch ( Throwable $error ) {
			return null;
		}

		$modules = $code->getMatrix();
		$size    = $modules->getWidth();
		$rows    = array();
		for ( $y = 0; $y < $size; $y++ ) {
			$row = array();
			for ( $x = 0; $x < $size; $x++ ) {
				$row[] = 1 === $modules->get( $x, $y ) ? 1 : 0;
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * A QR code as an inline SVG image: a white square with the quiet zone and one path of
	 * the dark modules, a rectangle per run of a row. The same text and arguments give the
	 * same SVG; every value in it is escaped.
	 *
	 * @param string $text Text.
	 * @param array  $args {
	 *     Optional.
	 *
	 *     @type string $label Accessible name of the image (aria-label). Default "QR code".
	 *     @type int    $size  Width and height in pixels. Default 4 pixels per module.
	 *     @type string $level Error correction level: L, M, Q or H. Default M.
	 * }
	 * @return string '' when no QR code can be made (matrix()).
	 */
	public static function svg( $text, $args = array() ) {
		$args = array_merge(
			array(
				'label' => '',
				'size'  => 0,
				'level' => 'M',
			),
			(array) $args
		);
		$rows = self::matrix( $text, $args['level'] );
		if ( null === $rows ) {
			return '';
		}

		$box  = count( $rows ) + 2 * self::QUIET;
		$size = (int) $args['size'] > 0 ? (int) $args['size'] : $box * self::MODULE_PIXELS;
		$path = '';
		foreach ( $rows as $y => $row ) {
			$count = count( $row );
			for ( $x = 0; $x < $count; $x++ ) {
				if ( ! $row[ $x ] ) {
					continue;
				}
				$start = $x;
				while ( $x < $count && $row[ $x ] ) {
					$x++;
				}
				$run   = $x - $start;
				$path .= 'M' . ( $start + self::QUIET ) . ' ' . ( $y + self::QUIET ) . 'h' . $run . 'v1h-' . $run . 'z';
			}
		}
		$label = '' !== trim( (string) $args['label'] ) ? (string) $args['label'] : __( 'QR code', 'arn-smart-site-utilities-for-elementor' );

		return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $box . ' ' . $box . '" shape-rendering="crispEdges" role="img" aria-label="' . esc_attr( $label ) . '">'
			. '<rect width="' . $box . '" height="' . $box . '" fill="#ffffff"/>'
			. '<path fill="#000000" d="' . $path . '"/>'
			. '</svg>';
	}

	/**
	 * Runs a step of the bundled encoder with the deprecation notices of its own files kept
	 * from WordPress: BaconQrCode 2.0.8 marks parameters implicitly nullable, which PHP 8.4
	 * and later report while its files are read. Any other deprecation notice of the step
	 * gets PHP's own handling; other kinds of notices are not touched.
	 *
	 * @param callable $step The step.
	 * @return mixed What the step returned.
	 */
	private static function quietly( callable $step ) {
		$vendor = str_replace( '\\', '/', __DIR__ ) . '/vendor/';
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Only around the encoder; restore_error_handler() puts the earlier handler back right after.
		set_error_handler(
			static function ( $level, $message, $file = '' ) use ( $vendor ) {
				return 0 === strpos( str_replace( '\\', '/', (string) $file ), $vendor );
			},
			E_DEPRECATED | E_USER_DEPRECATED
		);
		try {
			return call_user_func( $step );
		} finally {
			restore_error_handler();
		}
	}
}
