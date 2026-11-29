<?php
/**
 * Google Fonts of the Design System, served from the site itself.
 *
 * The font lists come from Elementor (\Elementor\Fonts, the Google group). When an
 * administrator saves a Design System that uses a Google font, the site's server
 * downloads the font once: the stylesheet from fonts.googleapis.com and the WOFF2
 * files it names from fonts.gstatic.com, for the Latin, Latin Extended and Arabic
 * subsets and the weights the Design System uses. The files are kept under
 * uploads/arnsmesu-fonts and printed as @font-face rules with the site's own
 * address, so a visitor's browser never sends a request to Google.
 *
 * Every download has a time limit, a size limit and a file type check; only the two
 * Google hosts are contacted, over HTTPS, without redirects. One sync spends at most
 * SYNC_SECONDS on Google: once Google does not answer (or the time is spent), the
 * families left are tried again with the next save. When a download fails the
 * screen says so; the copy downloaded earlier stays in use, and without one the
 * fallback font stack is used.
 *
 * Since 4.0.0 (FORMAT 2, VDX-P-230 proposal 3): a family wanted in several weights
 * is asked for as one weight range (wght@400..700), which a variable family answers
 * with one file per subset; a family that is not variable is refused that way and
 * asked for in its weights as before. Only the subsets of the site's languages are
 * kept (subsets()): Latin always, Latin Extended and Arabic where a language of the
 * site needs them. A record of an earlier format is downloaded again with the next
 * save; until that download succeeds its faces are printed as they are.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Google_Fonts {

	/** Downloaded faces and the choice they were made for (autoloaded, small). */
	const OPTION = 'arnsmesu_google_fonts';

	/** Folder under uploads. */
	const FOLDER = 'arnsmesu-fonts';

	const CSS_HOST  = 'fonts.googleapis.com';
	const FILE_HOST = 'fonts.gstatic.com';

	/** Subsets that may be kept from the Google stylesheet (it names each face's subset in a comment); subsets() picks them by language. */
	const SUBSETS = array( 'latin', 'latin-ext', 'arabic' );

	/** Languages whose letters reach past the Latin subset (Latin Extended: ş, ğ, ł, ő, ț …). */
	const LATIN_EXT_LANGUAGES = array( 'tr', 'az', 'pl', 'cs', 'sk', 'hu', 'ro', 'hr', 'sl', 'bs', 'lt', 'lv', 'et', 'mt', 'cy', 'eo', 'ku', 'uz', 'tk', 'ca', 'vi' );

	/** Languages written in the Arabic script. */
	const ARABIC_LANGUAGES = array( 'ar', 'fa', 'ur', 'ps', 'ckb', 'ug', 'sd', 'azb', 'ary', 'arq', 'arz' );

	/** Format of the record: 2 since the weight ranges and the subsets by language (4.0.0). */
	const FORMAT = 2;

	const TIMEOUT        = 10;
	const MAX_CSS_BYTES  = 262144;
	const MAX_FILE_BYTES = 1048576;
	const MAX_FACES      = 36;

	/** Longest time one sync() spends on Google, in seconds: a save stays well within PHP's and a proxy's time limits. */
	const SYNC_SECONDS = 20;

	/** A browser that Google answers with WOFF2 files. */
	const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';

	/** Settings that name a font, and the weight setting that goes with each. */
	const FONT_SETTINGS = array(
		'design_font_ltr'         => 'design_body_weight',
		'design_font_rtl'         => 'design_body_weight',
		'design_heading_font_ltr' => 'design_heading_weight',
		'design_heading_font_rtl' => 'design_heading_weight',
	);

	/** @var string[]|null Google families of this request. */
	private static $families = null;

	/** @var float End of the time the running sync() may spend on Google (microtime); 0 outside a sync. */
	private static $deadline = 0.0;

	/** Whether the Google font list is there (Elementor is active). */
	public static function available() {
		return class_exists( '\Elementor\Fonts' );
	}

	/**
	 * Google font families Elementor offers, sorted by name.
	 *
	 * @return string[]
	 */
	public static function font_families() {
		if ( null !== self::$families ) {
			return self::$families;
		}
		if ( ! self::available() ) {
			return array();
		}
		$names = array_map( 'strval', array_keys( \Elementor\Fonts::get_fonts_by_groups( array( \Elementor\Fonts::GOOGLE ) ) ) );
		natcasesort( $names );
		self::$families = array_values( $names );
		return self::$families;
	}

	/** Whether a family is one of the Google families. */
	public static function is_google( $family ) {
		return '' !== (string) $family && in_array( (string) $family, self::font_families(), true );
	}

	/**
	 * Google families of the settings with the weights they need: the body font in
	 * its weight and bold (text in strong), a heading font in the heading weight. A
	 * heading left on "Use body font" takes the heading weight of the body font.
	 *
	 * @param array $settings Plugin settings.
	 * @return array<string,string[]> Family => weights, both sorted.
	 */
	public static function wanted( array $settings ) {
		$wanted = array();
		foreach ( self::FONT_SETTINGS as $font_key => $weight_key ) {
			$family = isset( $settings[ $font_key ] ) ? (string) $settings[ $font_key ] : '';
			$weight = isset( $settings[ $weight_key ] ) ? (string) $settings[ $weight_key ] : '400';
			if ( '' === $family && false !== strpos( $font_key, 'heading' ) ) {
				$family = (string) ( $settings[ str_replace( 'heading_', '', $font_key ) ] ?? '' );
			}
			if ( ! self::is_google( $family ) ) {
				continue;
			}
			$weights = isset( $wanted[ $family ] ) ? $wanted[ $family ] : array();
			$weights[] = self::weight( $weight );
			if ( 'design_body_weight' === $weight_key ) {
				$weights[] = '700';
			}
			$wanted[ $family ] = $weights;
		}
		foreach ( $wanted as $family => $weights ) {
			$weights = array_values( array_unique( $weights ) );
			sort( $weights );
			$wanted[ $family ] = $weights;
		}
		ksort( $wanted );
		return $wanted;
	}

	/**
	 * The subsets the site's languages need: Latin always; Latin Extended for a
	 * language whose letters reach past Latin (LATIN_EXT_LANGUAGES); Arabic for a
	 * language written in the Arabic script (ARABIC_LANGUAGES) or while the
	 * Design System has a font for right-to-left pages (in this edition the body
	 * and heading fonts, which serve both reading directions). The languages are
	 * the site's own and, on a multilingual site, every language of WPML or Polylang.
	 *
	 * @param array $settings Plugin settings.
	 * @return string[] Subsets of SUBSETS, in its order.
	 */
	public static function subsets( array $settings ) {
		$languages = array( strtolower( (string) strtok( (string) get_locale(), '_' ) ) );
		if ( class_exists( 'ARNSMESU_Multilingual' ) && ARNSMESU_Multilingual::active() ) {
			foreach ( ARNSMESU_Multilingual::languages() as $code ) {
				$locale      = ARNSMESU_Multilingual::locale( $code );
				$languages[] = strtolower( (string) strtok( '' !== $locale ? $locale : $code, '_-' ) );
			}
		}
		$subsets = array( 'latin' );
		if ( array_intersect( $languages, self::LATIN_EXT_LANGUAGES ) ) {
			$subsets[] = 'latin-ext';
		}
		if ( array_intersect( $languages, self::ARABIC_LANGUAGES ) || '' !== trim( (string) ( $settings['design_font_rtl'] ?? '' ) ) || '' !== trim( (string) ( $settings['design_heading_font_rtl'] ?? '' ) ) ) {
			$subsets[] = 'arabic';
		}
		/**
		 * The subsets of the Google fonts the site downloads (of latin, latin-ext, arabic).
		 *
		 * @param string[] $subsets  Subsets for the site's languages.
		 * @param array    $settings Plugin settings.
		 */
		$subsets = (array) apply_filters( 'arnsmesu/fonts/subsets', $subsets, $settings );
		return array_values( array_intersect( self::SUBSETS, $subsets ) );
	}

	/** A font weight from 100 to 900 in steps of 100. */
	private static function weight( $value ) {
		return (string) ( max( 1, min( 9, (int) round( (int) $value / 100 ) ) ) * 100 );
	}

	/**
	 * The weight of a saved face: one weight (weight()), or the range "MIN MAX" of a
	 * variable file, its ends kept within 100 and 900.
	 *
	 * @param string $value "400" or "400 700".
	 * @return string
	 */
	private static function face_weight( $value ) {
		$parts = preg_split( '/\s+/', trim( (string) $value ) );
		if ( 2 !== count( $parts ) || ! is_numeric( $parts[0] ) || ! is_numeric( $parts[1] ) ) {
			return self::weight( $parts[0] );
		}
		$ends = array();
		foreach ( $parts as $part ) {
			$ends[] = max( 100, min( 900, (int) round( (float) $part / 100 ) * 100 ) );
		}
		sort( $ends );
		return $ends[0] === $ends[1] ? (string) $ends[0] : $ends[0] . ' ' . $ends[1];
	}

	/**
	 * The saved faces and the choice they belong to; failed: family => reason of the
	 * last try; refused: family => weights Google refused for good (not asked for
	 * again until the choice changes); format and subsets: what the faces were
	 * downloaded with (a record of an earlier release is format 1).
	 */
	public static function manifest() {
		$empty = array(
			'format'  => 1,
			'subsets' => array(),
			'wanted'  => array(),
			'faces'   => array(),
			'failed'  => array(),
			'refused' => array(),
		);
		$manifest = get_option( self::OPTION, array() );
		return is_array( $manifest ) ? $manifest + $empty : $empty;
	}

	/**
	 * After the settings are saved (update_option_ / add_option_ of the plugin's
	 * option): the fonts of a changed choice are downloaded, the files nobody uses
	 * any more are removed. Only for an administrator saving in wp-admin; options.php
	 * has checked the nonce of the settings form.
	 *
	 * @param mixed $old_value Previous settings (the option name on add_option).
	 * @param mixed $value     New settings.
	 * @return void
	 */
	public static function after_save( $old_value, $value = null ) {
		$settings = is_array( $value ) ? $value : ( is_array( $old_value ) ? $old_value : array() );
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = wp_parse_args( $settings, ARNSMESU_Admin::get_settings() );
		if ( empty( $settings['design_system_enabled'] ) ) {
			return;
		}
		self::sync( self::wanted( $settings ), self::subsets( $settings ) );
	}

	/**
	 * pre_update_option_ of the plugin's option. Settings saved again unchanged run
	 * no update_option_ hook, so a family whose download failed for a while (a
	 * timeout, HTTP 5xx) is tried again here, as its warning says. Only for the
	 * settings form (options.php); a family Google refused waits for a new choice.
	 *
	 * @param mixed $value     New settings.
	 * @param mixed $old_value Saved settings.
	 * @return mixed The new settings, unchanged.
	 */
	public static function retry_on_same_save( $value, $old_value ) {
		if ( 'options.php' !== ( $GLOBALS['pagenow'] ?? '' ) || maybe_serialize( $value ) !== maybe_serialize( $old_value ) ) {
			return $value;
		}
		$manifest = self::manifest();
		if ( array_diff_key( $manifest['failed'], $manifest['refused'] ) ) {
			self::after_save( $old_value, $value );
		}
		return $value;
	}

	/**
	 * Makes the downloaded faces match the wanted families and weights, within
	 * SYNC_SECONDS: once Google does not answer (a timeout, no connection) or the
	 * time is spent, the families left are not asked for; they are kept as a
	 * failure that may pass and tried again with the next save.
	 *
	 * Faces downloaded with an earlier format or other subsets are downloaded again;
	 * while that fails they stay, with the family kept as a failure.
	 *
	 * @param array<string,string[]> $wanted  Family => weights.
	 * @param string[]|null          $subsets Subsets to keep (subsets()); null: those of the saved settings.
	 * @return array Manifest.
	 */
	public static function sync( array $wanted, $subsets = null ) {
		$manifest = self::manifest();
		$subsets  = is_array( $subsets ) ? array_values( $subsets ) : self::subsets( ARNSMESU_Admin::get_settings() );
		$current  = self::FORMAT === (int) $manifest['format'] && $subsets === $manifest['subsets'];
		// A failure that may pass (a timeout, HTTP 5xx) is tried again; a family Google refused is not.
		$retry = array_diff_key( $manifest['failed'], $manifest['refused'] );
		if ( $current && $wanted === $manifest['wanted'] && ! $retry && self::files_present( $manifest['faces'] ) ) {
			return $manifest;
		}

		$faces    = array();
		$failed   = array();
		$refused  = array();
		$answered = true;
		// fetch() keeps every request within the time of this sync.
		self::$deadline = microtime( true ) + self::SYNC_SECONDS;
		foreach ( $wanted as $family => $weights ) {
			$kept = $manifest['wanted'][ $family ] ?? null;
			$old  = array_values( array_filter( $manifest['faces'], static function ( $face ) use ( $family ) { return $face['family'] === $family; } ) );
			// The saved faces of the same weights. Until a new download of the family
			// succeeds (a record of an earlier format or other subsets) they are printed
			// on, and the family stays failed, so the next save asks again.
			$fallback = $kept === $weights && $old && self::files_present( $old ) ? $old : array();
			if ( $current && $fallback && ! isset( $manifest['failed'][ $family ] ) ) {
				$faces = array_merge( $faces, $fallback );
				continue;
			}
			// Google refused this family with these weights: asked again only after the choice changes.
			if ( isset( $manifest['refused'][ $family ], $manifest['failed'][ $family ] ) && $manifest['refused'][ $family ] === $weights ) {
				$failed[ $family ]  = $manifest['failed'][ $family ];
				$refused[ $family ] = $weights;
				$faces              = array_merge( $faces, $fallback );
				continue;
			}
			if ( ! $answered ) {
				// Google did not answer in time: the family waits for the next save.
				$failed[ $family ] = __( 'Google did not answer in time', 'arn-smart-site-utilities-for-elementor' );
				$faces             = array_merge( $faces, $fallback );
				continue;
			}
			$downloaded = self::download_family( $family, $weights, $subsets );
			if ( is_wp_error( $downloaded ) ) {
				$failed[ $family ] = $downloaded->get_error_message();
				if ( self::refused( $downloaded ) ) {
					$refused[ $family ] = $weights;
				} elseif ( self::unanswered( $downloaded ) ) {
					$answered = false;
				}
				$faces = array_merge( $faces, $fallback );
				continue;
			}
			$faces = array_merge( $faces, $downloaded );
		}
		self::$deadline = 0.0;

		self::remove_unused( $manifest['faces'], $faces );

		$manifest = array(
			'format'  => self::FORMAT,
			'subsets' => $subsets,
			'wanted'  => $wanted,
			'faces'   => $faces,
			'failed'  => $failed,
			'refused' => $refused,
		);
		update_option( self::OPTION, $manifest, true );

		// The settings screen reports the failures after the save; the Design System screen also lists them.
		if ( ! function_exists( 'add_settings_error' ) ) {
			return $manifest;
		}
		foreach ( self::notices( $failed, $refused ) as $family => $notice ) {
			add_settings_error( ARNSMESU_Admin::OPTION_KEY, 'arnsmesu_google_font_' . sanitize_key( $family ), $notice, 'warning' );
		}

		return $manifest;
	}

	/**
	 * The warning of each family whose download failed. Google refused a family
	 * for good: it is not asked for again while the choice stays, so the warning
	 * asks for another font. Any other failure is tried again with the next save.
	 *
	 * @param array<string,string>   $failed  Family => reason.
	 * @param array<string,string[]> $refused Family => weights Google refused.
	 * @return array<string,string> Family => warning.
	 */
	private static function notices( array $failed, array $refused ) {
		$notices = array();
		foreach ( $failed as $family => $reason ) {
			if ( isset( $refused[ $family ] ) ) {
				/* translators: 1: font family, 2: reason. */
				$text = __( 'Google does not offer the font %1$s (%2$s), so saving again does not help. Choose another font. Until then the copy downloaded earlier is used, or the fallback font stack if there is none.', 'arn-smart-site-utilities-for-elementor' );
			} else {
				/* translators: 1: font family, 2: reason. */
				$text = __( 'The Google font %1$s could not be downloaded to this site (%2$s). Until it is saved again, the copy downloaded earlier is used, or the fallback font stack if there is none.', 'arn-smart-site-utilities-for-elementor' );
			}
			$notices[ $family ] = sprintf( $text, $family, $reason );
		}
		return $notices;
	}

	/**
	 * Downloads one family: the stylesheet (google_css()), then each WOFF2 file of
	 * the kept subsets. A file the stylesheet names for several faces (a variable
	 * family gives one file for all its weights) is downloaded once and shared by
	 * those faces. When a file fails, the files already written go (discard()).
	 *
	 * @param string   $family  Google family.
	 * @param string[] $weights Weights.
	 * @param string[] $subsets Subsets kept.
	 * @return array|WP_Error Faces.
	 */
	private static function download_family( $family, array $weights, array $subsets ) {
		if ( ! preg_match( '/^[A-Za-z0-9 ]+$/', $family ) ) {
			return new WP_Error( 'arnsmesu_font_name', __( 'unexpected font name', 'arn-smart-site-utilities-for-elementor' ), array( 'refused' => true ) );
		}

		$css = self::google_css( $family, $weights );
		if ( is_wp_error( $css ) ) {
			return $css;
		}

		$faces = self::parse_faces( $css, $family, $subsets );
		if ( ! $faces ) {
			return new WP_Error( 'arnsmesu_font_css', __( 'no font file in the answer', 'arn-smart-site-utilities-for-elementor' ), array( 'refused' => true ) );
		}

		$folder = self::folder();
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}

		$saved = array();
		$files = array();
		foreach ( $faces as $face ) {
			if ( ! isset( $files[ $face['url'] ] ) ) {
				$body = self::fetch( $face['url'], self::MAX_FILE_BYTES, '' );
				if ( is_wp_error( $body ) ) {
					return self::discard( $folder['path'], $files, $body );
				}
				if ( 0 !== strpos( $body, 'wOF2' ) ) {
					return self::discard( $folder['path'], $files, new WP_Error( 'arnsmesu_font_type', __( 'the file is not a WOFF2 font', 'arn-smart-site-utilities-for-elementor' ) ) );
				}
				$file = sanitize_file_name( sanitize_title( $family ) . '-' . str_replace( ' ', '-', $face['weight'] ) . '-' . $face['style'] . '-' . $face['subset'] . '.woff2' );
				if ( ! self::write( $folder['path'] . '/' . $file, $body ) ) {
					// A file the failed write left behind goes too.
					return self::discard( $folder['path'], array_merge( $files, array( $file ) ), new WP_Error( 'arnsmesu_font_write', __( 'the uploads folder is not writable', 'arn-smart-site-utilities-for-elementor' ) ) );
				}
				$files[ $face['url'] ] = $file;
			}
			$face['file'] = $files[ $face['url'] ];
			unset( $face['url'] );
			$saved[] = $face;
		}

		return $saved;
	}

	/**
	 * Removes the files a failed download of one family wrote (the time of the save
	 * ran out between two files, for example), so no file of a face outside the
	 * record stays in the font folder, and gives the error back. The family's faces
	 * of the previous record are not kept when it fails (sync() removes them).
	 *
	 * @param string   $path  Font folder.
	 * @param string[] $files Files written for the family.
	 * @param WP_Error $error Why the download failed.
	 * @return WP_Error
	 */
	private static function discard( $path, array $files, WP_Error $error ) {
		$filesystem = $files ? self::filesystem() : null;
		foreach ( $files as $file ) {
			if ( $filesystem && is_file( $path . '/' . $file ) ) {
				$filesystem->delete( $path . '/' . $file );
			}
		}
		return $error;
	}

	/**
	 * The Google stylesheet of a family in the wanted weights.
	 *
	 * Several weights are asked for first as one range (wght@400..700): a variable
	 * family answers with one file per subset for the whole range; a family that
	 * is not variable, or lacks an end of the range, is refused (HTTP 400) and
	 * asked for in its weights as below.
	 *
	 * The CSS2 API refuses the whole request (HTTP 400) when the family lacks one of
	 * the weights (a single-weight family asked for 400 and bold, for example). Then
	 * each weight is asked for alone and the ones the family has are kept. When the
	 * family has none of them, or one weight was asked for (a single-weight family as
	 * a heading font in 700), it is asked for once without a weight and the face
	 * Google gives is kept; the browser draws the other weights from it. A family is
	 * asked for at most in this order. A failure that may pass (no answer, a server
	 * error) stops the family; the next save tries it again.
	 *
	 * @param string   $family  Google family.
	 * @param string[] $weights Weights.
	 * @return string|WP_Error Stylesheet.
	 */
	private static function google_css( $family, array $weights ) {
		if ( count( $weights ) > 1 ) {
			$range = self::fetch( self::css_url( $family, $weights, true ), self::MAX_CSS_BYTES, 'text/css' );
			if ( ! is_wp_error( $range ) || ! self::refused( $range ) ) {
				return $range;
			}
		}

		$css = self::fetch( self::css_url( $family, $weights ), self::MAX_CSS_BYTES, 'text/css' );
		if ( ! is_wp_error( $css ) || ! self::refused( $css ) ) {
			return $css;
		}

		if ( count( $weights ) > 1 ) {
			$found = '';
			foreach ( $weights as $weight ) {
				$one = self::fetch( self::css_url( $family, array( $weight ) ), self::MAX_CSS_BYTES, 'text/css' );
				if ( is_wp_error( $one ) && ! self::refused( $one ) ) {
					// A failure that may pass: the family is tried again with the next save.
					return $one;
				}
				$found .= is_wp_error( $one ) ? '' : $one;
			}
			if ( '' !== $found ) {
				return $found;
			}
		}

		return self::fetch( self::css_url( $family, array() ), self::MAX_CSS_BYTES, 'text/css' );
	}

	/**
	 * The CSS2 address of a family in some weights, or in the range from the
	 * lightest to the boldest of them; without weights Google gives the family in
	 * its own weight.
	 *
	 * @param string   $family  Google family.
	 * @param string[] $weights Weights, sorted.
	 * @param bool     $range   Whether to ask for the range (wght@400..700).
	 * @return string
	 */
	private static function css_url( $family, array $weights, $range = false ) {
		$url = 'https://' . self::CSS_HOST . '/css2?family=' . str_replace( ' ', '+', $family );
		if ( $range && $weights ) {
			$url .= ':wght@' . min( $weights ) . '..' . max( $weights );
		} elseif ( $weights ) {
			$url .= ':wght@' . implode( ';', $weights );
		}
		return $url . '&display=swap';
	}

	/**
	 * Whether Google refused a request for good (HTTP 400 or 404, a name it cannot
	 * have, an answer without a font file), not for a while (a timeout, HTTP 5xx).
	 *
	 * @param WP_Error $error Error.
	 * @return bool
	 */
	private static function refused( WP_Error $error ) {
		$data = $error->get_error_data();
		if ( ! is_array( $data ) ) {
			return false;
		}
		return ! empty( $data['refused'] ) || ( isset( $data['status'] ) && in_array( (int) $data['status'], array( 400, 404 ), true ) );
	}

	/**
	 * Whether Google gave no answer (a timeout, no connection) or the time of the
	 * sync is spent: the families left wait for the next save.
	 *
	 * @param WP_Error $error Error.
	 * @return bool
	 */
	private static function unanswered( WP_Error $error ) {
		return in_array( $error->get_error_code(), array( 'arnsmesu_font_request', 'arnsmesu_font_time' ), true );
	}

	/**
	 * One HTTPS answer from a Google font host, within the time left to the
	 * running sync().
	 *
	 * @param string $url       Address on CSS_HOST or FILE_HOST.
	 * @param int    $max_bytes Largest answer kept.
	 * @param string $type      Content type the answer must have, '' for any.
	 * @return string|WP_Error Body.
	 */
	private static function fetch( $url, $max_bytes, $type ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || 'https' !== $parts['scheme'] || empty( $parts['host'] ) || ! in_array( $parts['host'], array( self::CSS_HOST, self::FILE_HOST ), true ) ) {
			return new WP_Error( 'arnsmesu_font_host', __( 'unexpected address', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$seconds = self::$deadline > 0 ? min( (float) self::TIMEOUT, self::$deadline - microtime( true ) ) : (float) self::TIMEOUT;
		if ( $seconds < 1 ) {
			return new WP_Error( 'arnsmesu_font_time', __( 'Google did not answer in time', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => $seconds,
				'redirection'         => 0,
				'user-agent'          => self::USER_AGENT,
				'limit_response_size' => $max_bytes,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'arnsmesu_font_request', $response->get_error_message() );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'arnsmesu_font_status', sprintf( __( 'HTTP %d', 'arn-smart-site-utilities-for-elementor' ), $status ), array( 'status' => $status ) );
		}
		if ( '' !== $type && false === strpos( (string) wp_remote_retrieve_header( $response, 'content-type' ), $type ) ) {
			return new WP_Error( 'arnsmesu_font_content_type', __( 'unexpected answer type', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' === $body || strlen( $body ) >= $max_bytes ) {
			return new WP_Error( 'arnsmesu_font_size', __( 'the answer is empty or too large', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $body;
	}

	/**
	 * Faces of a Google stylesheet in the kept subsets. Google writes the subset in a
	 * comment before each @font-face rule. The weight of a face of a range request
	 * is the range ("400 700").
	 *
	 * @param string   $css     Stylesheet.
	 * @param string   $family  Family asked for.
	 * @param string[] $subsets Subsets kept.
	 * @return array<int,array{family:string,style:string,weight:string,subset:string,unicode_range:string,url:string}>
	 */
	private static function parse_faces( $css, $family, array $subsets ) {
		preg_match_all( '#/\*\s*([a-z0-9\-]+)\s*\*/\s*@font-face\s*\{([^}]*)\}#i', $css, $blocks, PREG_SET_ORDER );
		$faces = array();
		foreach ( $blocks as $block ) {
			$subset = strtolower( $block[1] );
			if ( ! in_array( $subset, $subsets, true ) ) {
				continue;
			}
			$rule = $block[2];
			if ( ! preg_match( '#src:\s*url\(\s*[\'"]?(https://[^\'")\s]+\.woff2)[\'"]?\s*\)#i', $rule, $src ) ) {
				continue;
			}
			$style  = preg_match( '/font-style:\s*(normal|italic)/i', $rule, $match ) ? strtolower( $match[1] ) : 'normal';
			$weight = preg_match( '/font-weight:\s*(\d{3})(?:\s+(\d{3}))?/', $rule, $match ) ? self::face_weight( $match[1] . ( isset( $match[2] ) ? ' ' . $match[2] : '' ) ) : '400';
			$range  = preg_match( '/unicode-range:\s*([^;]+);/i', $rule, $match ) ? trim( $match[1] ) : '';
			if ( '' !== $range && ! preg_match( '/^[uU+0-9A-Fa-f\-?,\s]+$/', $range ) ) {
				$range = '';
			}
			$faces[] = array(
				'family'        => $family,
				'style'         => $style,
				'weight'        => $weight,
				'subset'        => $subset,
				'unicode_range' => $range,
				'url'           => $src[1],
			);
			if ( count( $faces ) >= self::MAX_FACES ) {
				break;
			}
		}
		return $faces;
	}

	/**
	 * The font folder under uploads, made when missing.
	 *
	 * @return array{path:string,url:string}|WP_Error
	 */
	private static function folder() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return new WP_Error( 'arnsmesu_font_uploads', __( 'the uploads folder is not available', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$path = untrailingslashit( $uploads['basedir'] ) . '/' . self::FOLDER;
		if ( ! wp_mkdir_p( $path ) ) {
			return new WP_Error( 'arnsmesu_font_write', __( 'the uploads folder is not writable', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'path' => $path,
			'url'  => untrailingslashit( set_url_scheme( $uploads['baseurl'] ) ) . '/' . self::FOLDER,
		);
	}

	/** Writes a file through the WordPress filesystem (direct access only). */
	private static function write( $path, $contents ) {
		$filesystem = self::filesystem();
		return $filesystem && $filesystem->put_contents( $path, $contents, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );
	}

	/** @return WP_Filesystem_Base|null */
	private static function filesystem() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( 'direct' !== get_filesystem_method() || ! WP_Filesystem() ) {
			return null;
		}
		return $wp_filesystem;
	}

	/** Whether every file of the faces is in the font folder. */
	private static function files_present( array $faces ) {
		$uploads = wp_upload_dir( null, false );
		$path    = untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::FOLDER . '/';
		foreach ( $faces as $face ) {
			if ( empty( $face['file'] ) || ! is_file( $path . $face['file'] ) ) {
				return false;
			}
		}
		return true;
	}

	/** Removes the files of faces that are no longer used. */
	private static function remove_unused( array $old_faces, array $new_faces ) {
		$keep       = wp_list_pluck( $new_faces, 'file' );
		$filesystem = null;
		$uploads    = wp_upload_dir( null, false );
		$path       = untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::FOLDER . '/';
		foreach ( $old_faces as $face ) {
			if ( empty( $face['file'] ) || in_array( $face['file'], $keep, true ) || ! is_file( $path . $face['file'] ) ) {
				continue;
			}
			$filesystem = $filesystem ? $filesystem : self::filesystem();
			if ( $filesystem ) {
				$filesystem->delete( $path . $face['file'] );
			}
		}
	}

	/**
	 * @font-face rules of the downloaded faces, with this site's address.
	 *
	 * @return string
	 */
	public static function font_face_css() {
		$manifest = self::manifest();
		if ( ! $manifest['faces'] ) {
			return '';
		}
		$uploads = wp_upload_dir( null, false );
		$base    = untrailingslashit( set_url_scheme( (string) $uploads['baseurl'] ) ) . '/' . self::FOLDER . '/';
		$css     = '';
		foreach ( $manifest['faces'] as $face ) {
			$declarations = array(
				'font-family:"' . str_replace( array( '\\', '"' ), '', (string) $face['family'] ) . '"',
				'font-style:' . ( 'italic' === $face['style'] ? 'italic' : 'normal' ),
				'font-weight:' . self::face_weight( $face['weight'] ),
				'font-display:swap',
				'src:url(' . wp_json_encode( esc_url_raw( $base . $face['file'] ) ) . ') format("woff2")',
			);
			if ( '' !== $face['unicode_range'] ) {
				$declarations[] = 'unicode-range:' . $face['unicode_range'];
			}
			$css .= '@font-face{' . implode( ';', $declarations ) . ';}';
		}
		return $css;
	}

	/**
	 * The address of the downloaded file a page draws its first text with: the
	 * upright face of a family that holds a weight, in a subset; '' when none
	 * was downloaded (for the one font preload of the Design System).
	 *
	 * @param string $family Google family.
	 * @param string $weight Weight (100 to 900).
	 * @param string $subset Subset.
	 * @return string
	 */
	public static function face_url( $family, $weight, $subset ) {
		$manifest = self::manifest();
		if ( ! $manifest['faces'] ) {
			return '';
		}
		$weight = (int) self::weight( $weight );
		foreach ( $manifest['faces'] as $face ) {
			if ( $family !== $face['family'] || 'normal' !== $face['style'] || $subset !== $face['subset'] || empty( $face['file'] ) ) {
				continue;
			}
			$ends = array_map( 'intval', explode( ' ', self::face_weight( $face['weight'] ) ) );
			if ( $weight >= min( $ends ) && $weight <= max( $ends ) ) {
				$uploads = wp_upload_dir( null, false );
				return esc_url_raw( untrailingslashit( set_url_scheme( (string) $uploads['baseurl'] ) ) . '/' . self::FOLDER . '/' . $face['file'] );
			}
		}
		return '';
	}

	/**
	 * Warnings about the font families whose download failed with the last save.
	 * With the settings, only the families they use: a family that is no longer
	 * chosen keeps its failure in the record until the next sync (settings put back
	 * by Undo setup, or changed while the Design System is off, run none), but it
	 * gets no warning.
	 *
	 * @param array|null $settings Plugin settings; null for every failed family.
	 * @return array<string,string> Family => warning.
	 */
	public static function failure_notices( $settings = null ) {
		$manifest = self::manifest();
		$failed   = $manifest['failed'];
		if ( is_array( $settings ) ) {
			$failed = array_intersect_key( $failed, self::wanted( $settings ) );
		}
		return self::notices( $failed, $manifest['refused'] );
	}

	/** Removes the font folder and the saved faces (uninstall). */
	public static function remove_all() {
		$uploads = wp_upload_dir( null, false );
		$path    = untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::FOLDER;
		$filesystem = self::filesystem();
		if ( $filesystem && is_dir( $path ) ) {
			$filesystem->delete( $path, true );
		}
		delete_option( self::OPTION );
	}
}
