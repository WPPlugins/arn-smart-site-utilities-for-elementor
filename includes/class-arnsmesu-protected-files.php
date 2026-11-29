<?php
/**
 * Private files of the site-type modules (4.0.0-a, Kanal E-09): files that must never have a
 * public address, such as the résumés of job applications (listings). The checks and the
 * folder rules are those of the résumé upload of 4.0.0-b (ARNSMESU_Listings_Applications),
 * kept here once for every module; ARN Smart Vendix has the same class
 * (ARNMRTVNDX_Protected_Files, with uploads/arnvx-private/).
 *
 * - Folder: uploads/arnsmesu-private/<sub>/, one subfolder per module (sub_dir()). The private
 *   folder and each subfolder get index.php (an empty page), .htaccess (Apache, LiteSpeed) and
 *   web.config (IIS) that refuse every direct request; the year folders under them get
 *   index.php. nginx reads neither file: the site needs
 *   "location ^~ /wp-content/uploads/arnsmesu-private/ { deny all; }" in its server block (the
 *   readme's question on private files). ARNSMESU_Protected_Files_Check tests over HTTP whether
 *   the folder opens from the web and shows the rule with the folder's real address in the admin
 *   and in Site Health. The random names cannot be guessed either way.
 * - Storing: store() checks an upload of this request (an entry of $_FILES) or a file of the
 *   caller (a path) with check() and moves or copies it to <sub>/<yyyy>/<32 random hex>.<ext>.
 *   Nothing that failed a check is kept. A stored path is relative to the private folder; the
 *   module keeps it with its own record.
 * - Using: path() resolves a stored path (no "..", no hidden or guard file; its real path must
 *   stay inside the private folder), stream() sends it as a download to a request the caller
 *   has already allowed (capability, nonce or signed token) and ends the request, delete()
 *   removes it.
 *
 * The class hooks nothing and keeps no state. Uninstall: a module whose files are here lists
 * "arnsmesu-private" under "folders" in its uninstall-list.php.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Protected_Files {

	/** Private folder of the plugin in the uploads folder. */
	const BASE_DIR = 'arnsmesu-private';

	/**
	 * Real types fileinfo may give for an extension (those of the résumé upload of 4.0.0-b and of
	 * common pictures). An extension that is not listed must give the type its rules declare.
	 */
	const REAL_TYPES = array(
		'pdf'  => array( 'application/pdf' ),
		'doc'  => array( 'application/msword', 'application/vnd.ms-office', 'application/x-ole-storage', 'application/CDFV2' ),
		'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream' ),
		'odt'  => array( 'application/vnd.oasis.opendocument.text', 'application/zip', 'application/octet-stream' ),
		'rtf'  => array( 'text/rtf', 'application/rtf', 'text/plain' ),
		'jpg'  => array( 'image/jpeg' ),
		'jpeg' => array( 'image/jpeg' ),
		'jpe'  => array( 'image/jpeg' ),
		'png'  => array( 'image/png' ),
		'webp' => array( 'image/webp' ),
	);

	/** Most characters of a file name kept for the screens and the download. */
	const MAX_NAME = 190;

	/* Folders ---------------------------------------------------------------------------- */

	/**
	 * The private folder (no trailing slash).
	 *
	 * @return string
	 */
	public static function base_dir() {
		$uploads = wp_upload_dir( null, false );

		return untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::BASE_DIR;
	}

	/**
	 * The folder of a module in the private folder (no trailing slash).
	 *
	 * @param string $sub Subfolder name: lower-case letters, digits, "-" and "_", at most 64
	 *                    characters, starting with a letter or digit (e.g. "applications").
	 * @return string '' for a name that is not one.
	 */
	public static function sub_dir( $sub ) {
		if ( ! is_string( $sub ) || 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/', $sub ) ) {
			return '';
		}

		return self::base_dir() . '/' . $sub;
	}

	/**
	 * Makes the private folder and a module's folder in it, each with its guard files.
	 *
	 * @param string $sub Subfolder name (sub_dir()).
	 * @return bool Whether both folders and all their guard files are there.
	 */
	public static function protect( $sub ) {
		$dir = self::sub_dir( $sub );

		return '' !== $dir && self::guard( self::base_dir(), true ) && self::guard( $dir, true );
	}

	/**
	 * Makes a folder with its guard files: index.php, and with $deny also .htaccess and
	 * web.config that refuse every request (the rules of a folder hold for the folders in it).
	 * A guard file already there is left as it is.
	 *
	 * @param string $dir  Folder.
	 * @param bool   $deny Whether it gets .htaccess and web.config.
	 * @return bool Whether the folder and its guard files are there.
	 */
	private static function guard( $dir, $deny ) {
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$files = array(
			'index.php' => "<?php\n// Silence is golden.\n",
		);
		if ( $deny ) {
			$files['.htaccess']  = "# Private files of ARN Smart Site Utilities: never served directly.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n";
			$files['web.config'] = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<security>\n\t\t\t<authorization>\n\t\t\t\t<remove users=\"*\" roles=\"\" verbs=\"\" />\n\t\t\t\t<add accessType=\"Deny\" users=\"*\" />\n\t\t\t</authorization>\n\t\t</security>\n\t</system.webServer>\n</configuration>\n";
		}
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . '/' . $name ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A small guard file in the plugin's own folder of uploads.
				file_put_contents( $dir . '/' . $name, $content );
			}
			if ( ! is_file( $dir . '/' . $name ) ) {
				return false;
			}
		}

		return true;
	}

	/* Storing ---------------------------------------------------------------------------- */

	/**
	 * Checks a file before it is stored: there, not empty, not larger than the limit, an
	 * allowed extension (the last one of its name: "x.pdf.php" is a PHP file) whose content
	 * wp_check_filetype_and_ext() and fileinfo accept for it.
	 *
	 * @param array|string $file  An entry of $_FILES (name, tmp_name, error), whose file must be an
	 *                            upload of this request; or the path of a file of the caller.
	 * @param array        $rules types:      extension => MIME type, as wp_check_filetype_and_ext()
	 *                                        takes them ("jpg|jpeg|jpe" keys too); required.
	 *                            real_types: extension => types fileinfo may give (REAL_TYPES
	 *                                        otherwise).
	 *                            max_bytes:  largest size (wp_max_upload_size() otherwise).
	 *                            name:       the name of a path's file, for the checks and the
	 *                                        screens (the path's own name otherwise).
	 *                            fallback:   name (without extension) when the sent one cannot
	 *                                        be kept ("file" otherwise).
	 * @return array|WP_Error ext (lower case, as sent), type (declared), name (cleaned, for the
	 *                        screens and the download), size (bytes). Error codes:
	 *                        arnsmesu_file_missing, arnsmesu_file_size, arnsmesu_file_type,
	 *                        arnsmesu_file_failed; the HTTP status is in the error data.
	 */
	public static function check( $file, array $rules ) {
		$source = self::source( $file, $rules );
		$types  = isset( $rules['types'] ) && is_array( $rules['types'] ) ? $rules['types'] : array();
		$max    = isset( $rules['max_bytes'] ) && (int) $rules['max_bytes'] > 0 ? (int) $rules['max_bytes'] : (int) wp_max_upload_size();
		if ( UPLOAD_ERR_NO_FILE === $source['error'] || '' === $source['name'] ) {
			return self::error( 'arnsmesu_file_missing', 400 );
		}
		if ( UPLOAD_ERR_INI_SIZE === $source['error'] || UPLOAD_ERR_FORM_SIZE === $source['error'] ) {
			return self::error( 'arnsmesu_file_size', 413, $max );
		}
		if ( UPLOAD_ERR_OK !== $source['error'] || '' === $source['tmp'] || ! is_file( $source['tmp'] ) ) {
			return self::error( 'arnsmesu_file_failed', 400 );
		}
		// An entry of $_FILES must be an upload of this request; a path is the caller's own file.
		if ( $source['upload'] && ! is_uploaded_file( $source['tmp'] ) ) {
			return self::error( 'arnsmesu_file_failed', 400 );
		}
		$size = (int) filesize( $source['tmp'] );
		if ( $size < 1 ) {
			return self::error( 'arnsmesu_file_missing', 400 );
		}
		if ( $size > $max ) {
			return self::error( 'arnsmesu_file_size', 413, $max );
		}

		$ext  = strtolower( (string) preg_replace( '/[^A-Za-z0-9]/', '', (string) pathinfo( wp_basename( $source['name'] ), PATHINFO_EXTENSION ) ) );
		$type = self::type_of( $ext, $types );
		if ( '' === $type ) {
			return self::error( 'arnsmesu_file_type', 415 );
		}
		$check = wp_check_filetype_and_ext( $source['tmp'], 'file.' . $ext, $types );
		if ( ! is_string( $check['ext'] ) || strtolower( $check['ext'] ) !== $ext || $type !== $check['type'] ) {
			return self::error( 'arnsmesu_file_type', 415 );
		}
		if ( class_exists( 'finfo' ) ) {
			$finfo = new finfo( FILEINFO_MIME_TYPE );
			$real  = (string) $finfo->file( $source['tmp'] );
			if ( isset( $rules['real_types'][ $ext ] ) && is_array( $rules['real_types'][ $ext ] ) ) {
				$real_types = $rules['real_types'][ $ext ];
			} else {
				$real_types = isset( self::REAL_TYPES[ $ext ] ) ? self::REAL_TYPES[ $ext ] : array( $type );
			}
			if ( ! in_array( $real, $real_types, true ) ) {
				return self::error( 'arnsmesu_file_type', 415 );
			}
		}
		$fallback = isset( $rules['fallback'] ) && is_string( $rules['fallback'] ) ? sanitize_key( $rules['fallback'] ) : '';

		return array(
			'ext'  => $ext,
			'type' => $type,
			'name' => self::clean_name( $source['name'], $ext, '' !== $fallback ? $fallback : 'file' ),
			'size' => $size,
		);
	}

	/**
	 * Checks a file (check()) and stores it under a random name: an upload is moved, a file of
	 * the caller is copied (the caller's file stays where it is). Nothing is kept when a check
	 * or the move fails.
	 *
	 * @param string       $sub   Subfolder name (sub_dir()).
	 * @param array|string $file  An entry of $_FILES or the path of a file of the caller (check()).
	 * @param array        $rules The rules of check().
	 * @return string|WP_Error The stored path, relative to the private folder:
	 *                         <sub>/<yyyy>/<32 hex>.<ext>. The errors of check().
	 */
	public static function store( $sub, $file, array $rules ) {
		$checked = self::check( $file, $rules );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$target = self::target( $sub, $checked['ext'] );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$source = self::source( $file, $rules );
		if ( $source['upload'] ) {
			// check() verifies PHP upload provenance and MIME; target() confines the random private path.
			// phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- Validated HTTP upload moved into private storage; no public media upload is created.
			$stored = move_uploaded_file( $source['tmp'], $target['path'] );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- The caller's own local file, copied into the private folder.
			$stored = copy( $source['tmp'], $target['path'] );
		}
		if ( ! $stored || ! is_file( $target['path'] ) ) {
			if ( file_exists( $target['path'] ) ) {
				wp_delete_file( $target['path'] );
			}
			return self::error( 'arnsmesu_file_failed', 500 );
		}

		return $target['relative'];
	}

	/**
	 * The file a check or store works on.
	 *
	 * @param array|string $file  An entry of $_FILES or the path of a file of the caller.
	 * @param array        $rules The rules of check() (name).
	 * @return array tmp (path), name (sent name), error (UPLOAD_ERR_*), upload (whether it is an
	 *               entry of $_FILES).
	 */
	private static function source( $file, array $rules ) {
		if ( is_array( $file ) ) {
			return array(
				'tmp'    => isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '',
				'name'   => isset( $file['name'] ) && is_string( $file['name'] ) ? $file['name'] : '',
				'error'  => isset( $file['error'] ) && is_scalar( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE,
				'upload' => true,
			);
		}
		$path = is_string( $file ) ? $file : '';

		return array(
			'tmp'    => $path,
			'name'   => isset( $rules['name'] ) && is_string( $rules['name'] ) && '' !== $rules['name'] ? $rules['name'] : wp_basename( $path ),
			'error'  => '' === $path ? UPLOAD_ERR_NO_FILE : UPLOAD_ERR_OK,
			'upload' => false,
		);
	}

	/**
	 * The declared type of an extension in a list of rules ("jpg|jpeg|jpe" keys too).
	 *
	 * @param string $ext   Extension (lower case).
	 * @param array  $types Extension => MIME type.
	 * @return string '' when the list does not allow it.
	 */
	private static function type_of( $ext, array $types ) {
		if ( '' === $ext ) {
			return '';
		}
		foreach ( $types as $extensions => $type ) {
			if ( is_string( $type ) && in_array( $ext, explode( '|', strtolower( (string) $extensions ) ), true ) ) {
				return $type;
			}
		}

		return '';
	}

	/**
	 * A new random place for a stored file, in a protected module folder and its year folder.
	 *
	 * @param string $sub Subfolder name (sub_dir()).
	 * @param string $ext Extension (checked by the caller).
	 * @return array|WP_Error relative (to the private folder), path (full).
	 */
	private static function target( $sub, $ext ) {
		$year = gmdate( 'Y' );
		if ( ! self::protect( $sub ) || ! self::guard( self::sub_dir( $sub ) . '/' . $year, false ) ) {
			return self::error( 'arnsmesu_file_failed', 500 );
		}
		try {
			$random = bin2hex( random_bytes( 16 ) );
		} catch ( Exception $exception ) {
			return self::error( 'arnsmesu_file_failed', 500 );
		}
		$relative = $sub . '/' . $year . '/' . $random . '.' . $ext;

		return array(
			'relative' => $relative,
			'path'     => self::base_dir() . '/' . $relative,
		);
	}

	/* Using ------------------------------------------------------------------------------ */

	/**
	 * The full path of a stored file: a path of folder and file names (letters, digits, ".",
	 * "-", "_"; none starts with a dot, so neither ".." nor a hidden file), not a guard file,
	 * whose real path (links and junctions followed) is a file inside the private folder.
	 *
	 * @param string $relative Stored path, relative to the private folder (store()).
	 * @return string '' when it is not such a file.
	 */
	public static function path( $relative ) {
		if ( ! is_string( $relative ) || 1 !== preg_match( '#^[a-z0-9][a-z0-9_-]{0,63}(?:/[A-Za-z0-9][A-Za-z0-9._-]*)+$#', $relative ) ) {
			return '';
		}
		if ( in_array( strtolower( wp_basename( $relative ) ), array( 'index.php', 'web.config' ), true ) ) {
			return '';
		}
		$base = realpath( self::base_dir() );
		$real = realpath( self::base_dir() . '/' . $relative );
		if ( false === $base || false === $real || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) || ! is_file( $real ) ) {
			return '';
		}

		return $real;
	}

	/**
	 * The headers stream() sends besides those of nocache_headers().
	 *
	 * @param string $relative Stored path (path()).
	 * @param string $name     Name for the download (the cleaned sent name of check()); it is
	 *                         cleaned again and gets the stored extension when it lacks it.
	 * @return string[]|WP_Error arnsmesu_file_not_found when it is not a stored file.
	 */
	public static function headers( $relative, $name ) {
		$path = self::path( $relative );
		if ( '' === $path ) {
			return self::error( 'arnsmesu_file_not_found', 404 );
		}

		return self::header_lines( $path, $name );
	}

	/**
	 * Sends a stored file as a download and ends the request. The caller has already checked
	 * that this request may have it (capability, nonce or signed token).
	 *
	 * @param string $relative Stored path (path()).
	 * @param string $name     Name for the download (headers()).
	 * @return WP_Error Only when it is not a stored file (arnsmesu_file_not_found, status 404),
	 *                  before anything is sent; otherwise the request ends here.
	 */
	public static function stream( $relative, $name ) {
		$path = self::path( $relative );
		if ( '' === $path ) {
			return self::error( 'arnsmesu_file_not_found', 404 );
		}
		$headers = self::header_lines( $path, $name );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		foreach ( $headers as $header ) {
			header( $header );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams the private file to a request the caller allowed.
		readfile( $path );
		exit;
	}

	/**
	 * Deletes a stored file.
	 *
	 * @param string $relative Stored path (path()).
	 * @return bool Whether a stored file was deleted.
	 */
	public static function delete( $relative ) {
		$path = self::path( $relative );
		if ( '' === $path ) {
			return false;
		}
		wp_delete_file( $path );

		return ! file_exists( $path );
	}

	/**
	 * The headers of a stored file: its type from its extension, nosniff, a sandbox, noindex, the
	 * download name (ASCII in filename=, the name itself in filename* when it has other letters)
	 * and the length.
	 *
	 * @param string $path Full path (path()).
	 * @param string $name Name for the download.
	 * @return string[]
	 */
	private static function header_lines( $path, $name ) {
		$ext         = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		$known       = wp_check_filetype( 'file.' . $ext, wp_get_mime_types() );
		$type        = ! empty( $known['type'] ) ? $known['type'] : 'application/octet-stream';
		$name        = self::clean_name( $name, $ext, 'file' );
		$ascii       = (string) preg_replace( '/[^A-Za-z0-9._-]+/', '_', remove_accents( $name ) );
		$disposition = 'attachment; filename="' . $ascii . '"';
		if ( $ascii !== $name ) {
			$disposition .= "; filename*=UTF-8''" . rawurlencode( $name );
		}

		return array(
			'Content-Type: ' . $type,
			'X-Content-Type-Options: nosniff',
			"Content-Security-Policy: default-src 'none'; sandbox",
			'X-Robots-Tag: noindex, nofollow',
			'Content-Disposition: ' . $disposition,
			'Content-Length: ' . (int) filesize( $path ),
		);
	}

	/**
	 * A file name for the screens and the download (a stored file has a random name): one line
	 * of text in any script, without path parts and the characters file systems refuse, ending
	 * in the stored extension.
	 *
	 * @param string $name     Sent or stored name.
	 * @param string $ext      Extension of the stored file.
	 * @param string $fallback Name without extension when nothing usable is left or it is longer
	 *                         than MAX_NAME characters.
	 * @return string
	 */
	private static function clean_name( $name, $ext, $fallback ) {
		$name   = sanitize_text_field( wp_basename( str_replace( '\\', '/', (string) $name ) ) );
		$name   = trim( (string) preg_replace( '/["*:<>?|\/]+/', '', $name ), ' .-_' );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $name, 'UTF-8' ) : strlen( $name );
		if ( '' === $name || $length > self::MAX_NAME ) {
			return $fallback . '.' . $ext;
		}
		if ( strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) ) !== $ext ) {
			$name .= '.' . $ext;
		}

		return $name;
	}

	/**
	 * An error of this class with its text and HTTP status.
	 *
	 * @param string $code      arnsmesu_file_missing, arnsmesu_file_size, arnsmesu_file_type,
	 *                          arnsmesu_file_failed or arnsmesu_file_not_found.
	 * @param int    $status    HTTP status.
	 * @param int    $max_bytes Largest size (arnsmesu_file_size).
	 * @return WP_Error
	 */
	private static function error( $code, $status, $max_bytes = 0 ) {
		switch ( $code ) {
			case 'arnsmesu_file_missing':
				$message = __( 'Choose a file to upload.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'arnsmesu_file_size':
				/* translators: %s: largest file size, such as 1 MB. */
				$message = sprintf( __( 'The file is larger than %s.', 'arn-smart-site-utilities-for-elementor' ), size_format( $max_bytes ) );
				break;
			case 'arnsmesu_file_type':
				$message = __( 'This type of file is not accepted.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'arnsmesu_file_not_found':
				$message = __( 'The file was not found.', 'arn-smart-site-utilities-for-elementor' );
				break;
			default:
				$message = __( 'The file could not be saved. Try again later.', 'arn-smart-site-utilities-for-elementor' );
		}

		return new WP_Error( $code, $message, array( 'status' => (int) $status ) );
	}
}
