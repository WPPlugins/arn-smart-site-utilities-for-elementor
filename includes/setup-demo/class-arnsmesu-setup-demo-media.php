<?php
/**
 * Setup wizard demos (VDX-F-072 b): the demo images of the demos.
 *
 * Demo images are never in the plugin. They come in a demo image pack, a ZIP file
 * (vendix-demo-media-<demo>.zip, or one pack with several demo folders):
 *
 *   manifest.json  { "format": "vendix-demo-media", "version": 1,
 *                    "demos": { "<demo>": [ { "path", "sha256", "width", "height", "bytes" } ] } }
 *   <demo>/<image ID>.webp (.jpg, .png; documents .pdf)
 *
 * The site owner uploads the pack on the "Demo images" screen of the demo (Media → Demo images,
 * there for every installed demo, with or without a content type of its own), or types the
 * address of the pack there and clicks "Download": only
 * that click fetches it (https only, the address rules of ARNSMESU_Listings_Import_Media:
 * no private, loopback, link-local or shared address, also after a redirect; at most 200 MB,
 * streamed into a file). The pack is kept in uploads/arnsmesu-private/demo-media/ (denied to
 * visitors) until its images are in.
 *
 * Checks: the manifest is read first (format, version, entries); only listed files are ever
 * read, each in its demo's folder, without "..", absolute paths, symbolic links or an
 * extension other than webp, jpg, png and pdf, at most 10 MB each and 300 MB in all; a listed
 * file that is missing or not as large as listed refuses the pack. At import each file must
 * match its SHA-256 and really be what its extension says (an image that getimagesize() reads
 * as that type, a PDF): a file that does not is left out with a note. Files of the pack the
 * manifest does not list are never read.
 *
 * Import: the images the installed demo uses, in time-budgeted rounds (the screen goes on by
 * itself; without JavaScript a "Continue" button). Each image becomes an attachment with the
 * demo's alternative text, marked with _arnsmesu_demo_image and recorded for Undo setup while
 * the demo belongs to the last apply. Then the records' placeholders are replaced, slot by
 * slot, only where the slot still holds what the demo wrote (_arnsmesu_demo_media), and the
 * pages' placeholders the same way (ARNSMESU_Setup_Demo_Pages::refresh_images()).
 *
 * Without a pack the demo stays with placeholders: records without images (cards and
 * galleries print a box of the right shape, no request), image sections of the pages empty
 * and hidden, no document links.
 *
 * The demo step "media" imports from a pack already kept on the site (one round), otherwise
 * it leaves the placeholders with a note that names the screen.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Demo_Media {

	/** Manifest format and version. */
	const FORMAT  = 'vendix-demo-media';
	const VERSION = 1;

	/** Extensions a pack file may have => the type its content must be. */
	const TYPES = array(
		'webp' => 'image/webp',
		'jpg'  => 'image/jpeg',
		'png'  => 'image/png',
		'pdf'  => 'application/pdf',
	);

	/** Largest file of a pack (10 MB). */
	const MAX_FILE = 10485760;

	/** Largest sum of the listed files of a pack (300 MB). */
	const MAX_TOTAL = 314572800;

	/** Largest pack, uploaded or downloaded (200 MB). */
	const MAX_PACK = 209715200;

	/** Largest manifest (1 MB). */
	const MAX_MANIFEST = 1048576;

	/** Option (not autoloaded) of the kept pack: file, demos (demo => path => entry), source, refused (path => code). */
	const OPTION = 'arnsmesu_setup_demo_pack';

	/** Folder of the kept pack under the uploads folder. */
	const FOLDER = 'arnsmesu-private/demo-media';

	/** admin-post action and nonce of the screen. */
	const ACTION = 'arnsmesu_setup_demo_media';

	/** Page slug of the screen. */
	const PAGE = 'arnsmesu-demo-media';

	/** Redirect parameter of the screen's notice code. */
	const NOTICE_ARG = 'arnsmesu_demo_media';

	/** Seconds of importing per request. */
	const BUDGET = 15;

	/** Seconds a download of a pack may take. */
	const DOWNLOAD_TIMEOUT = 280;

	/** Notice codes of the screen. */
	const NOTICES = array( 'imported', 'continue', 'removed', 'no_file', 'upload', 'too_large', 'not_zip', 'no_zip', 'no_manifest', 'manifest', 'path', 'missing', 'size', 'link', 'download', 'blocked', 'no_demo', 'folder' );

	/** Address problems of ARNSMESU_Listings_Import_Media::download() that mean "not allowed". */
	const BLOCKED_CODES = array( 'image_blocked', 'image_host', 'image_port', 'image_address', 'image_scheme' );

	/* Start ----------------------------------------------------------------------------- */

	/**
	 * Hooks of the screen (wp-admin, ARNSMESU_Setup_Demo::register()).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/**
	 * The "Demo images" submenu under Media while a demo is installed (a demo without a content
	 * type of its own has its images there too).
	 *
	 * @return void
	 */
	public static function admin_menu() {
		if ( '' === ARNSMESU_Setup_Demo::install()['demo'] ) {
			return;
		}
		add_submenu_page(
			'upload.php',
			__( 'Demo images', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Demo images', 'arn-smart-site-utilities-for-elementor' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * The address of the screen.
	 *
	 * @param array $args Extra query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE,
				),
				$args
			),
			admin_url( 'upload.php' )
		);
	}

	/* Apply step -------------------------------------------------------------------------- */

	/**
	 * Demo step "media": one import round from a pack kept on the site, otherwise placeholders.
	 *
	 * @param array $context ARNSMESU_Setup_Demo::context().
	 * @return array{label:string,notes:string[]}
	 */
	public static function run( array $context ) {
		$demo_id = $context['demo'];
		$data    = $context['data'];
		$pack    = self::pack();
		$where   = __( 'Media → Demo images', 'arn-smart-site-utilities-for-elementor' );
		if ( ! $pack || ! isset( $pack['demos'][ $demo_id ] ) ) {
			$name = isset( $data['media']['pack']['name'] ) ? (string) $data['media']['pack']['name'] . '.zip' : 'vendix-demo-media-' . $demo_id . '.zip';
			return array(
				'label' => __( 'The sample content shows placeholders instead of images.', 'arn-smart-site-utilities-for-elementor' ),
				'notes' => array(
					/* translators: 1: pack file name, 2: where the screen is (menu → Demo images). */
					sprintf( __( 'The demo images are not part of the plugin. Upload the demo image pack (%1$s) or enter its address in %2$s; the placeholders are then replaced wherever you have not changed them.', 'arn-smart-site-utilities-for-elementor' ), $name, $where ),
				),
			);
		}
		$result = self::import( $demo_id, time() + self::BUDGET );
		if ( is_wp_error( $result ) ) {
			return array(
				'label' => __( 'The demo images could not be imported.', 'arn-smart-site-utilities-for-elementor' ),
				'notes' => array( self::notice_text( $result->get_error_code() ) ),
			);
		}
		$notes = array();
		if ( $result['left'] ) {
			/* translators: 1: number of images, 2: where the screen is. */
			$notes[] = sprintf( _n( '%1$d demo image is left: import it in %2$s.', '%1$d demo images are left: import them in %2$s.', $result['left'], 'arn-smart-site-utilities-for-elementor' ), $result['left'], $where );
		}
		if ( $result['refused'] ) {
			/* translators: %d: number of files. */
			$notes[] = sprintf( _n( '%d file of the pack was refused (its checksum or content is not what the manifest says).', '%d files of the pack were refused (their checksum or content is not what the manifest says).', $result['refused'], 'arn-smart-site-utilities-for-elementor' ), $result['refused'] );
		}

		return array(
			/* translators: %d: number of images. */
			'label' => sprintf( _n( '%d demo image imported.', '%d demo images imported.', $result['imported'], 'arn-smart-site-utilities-for-elementor' ), $result['imported'] ),
			'notes' => $notes,
		);
	}

	/* The screen ------------------------------------------------------------------------- */

	/**
	 * The "Demo images" screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the demo images.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		ARNSMESU_Setup_Demo::engine();
		$install = ARNSMESU_Setup_Demo::install();
		$data    = ARNSMESU_Setup_Demo_Data::get( $install['demo'] );
		$used    = $data ? ARNSMESU_Setup_Demo_Data::used_images( $data ) : array();
		$in      = 0;
		foreach ( $used as $image_id ) {
			if ( ARNSMESU_Setup_Demo::image_for( $image_id ) ) {
				++$in;
			}
		}
		$pack = self::pack();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display of a notice code and numbers only.
		$notice = isset( $_GET[ self::NOTICE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_ARG ] ) ) : '';
		$counts = array();
		foreach ( array( 'n', 'r', 'l' ) as $key ) {
			$counts[ $key ] = isset( $_GET[ $key ] ) ? absint( $_GET[ $key ] ) : 0;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$arnsmesu_demo_media = array(
			'demo'      => $install['demo'],
			'name'      => isset( $data['demo']['title'] ) ? (string) $data['demo']['title'] : $install['demo'],
			'pack_name' => isset( $data['media']['pack']['name'] ) ? (string) $data['media']['pack']['name'] . '.zip' : '',
			'used'      => count( $used ),
			'in'        => $in,
			'pack'      => $pack && isset( $pack['demos'][ $install['demo'] ] ),
			'other'     => $pack && ! isset( $pack['demos'][ $install['demo'] ] ),
			'notice'    => in_array( $notice, self::NOTICES, true ) ? $notice : '',
			'counts'    => $counts,
			'continue'  => 'continue' === $notice && $pack,
			'max'       => min( self::MAX_PACK, (int) wp_max_upload_size() ),
		);
		include __DIR__ . '/views/media.php';
	}

	/**
	 * The text of a notice code.
	 *
	 * @param string $code Code (NOTICES).
	 * @return string
	 */
	public static function notice_text( $code ) {
		$texts = array(
			'imported'    => __( 'The demo images were imported and the placeholders replaced where you had not changed them.', 'arn-smart-site-utilities-for-elementor' ),
			'continue'    => __( 'Importing the demo images…', 'arn-smart-site-utilities-for-elementor' ),
			'removed'     => __( 'The kept pack was removed.', 'arn-smart-site-utilities-for-elementor' ),
			'no_file'     => __( 'Choose the pack file first.', 'arn-smart-site-utilities-for-elementor' ),
			'upload'      => __( 'The pack could not be uploaded. It may be larger than this server accepts.', 'arn-smart-site-utilities-for-elementor' ),
			'too_large'   => __( 'The pack is larger than 200 MB.', 'arn-smart-site-utilities-for-elementor' ),
			'not_zip'     => __( 'This is not a ZIP file.', 'arn-smart-site-utilities-for-elementor' ),
			'no_zip'      => __( 'This server cannot open ZIP files (the PHP zip extension is missing). Ask your host to turn it on.', 'arn-smart-site-utilities-for-elementor' ),
			'no_manifest' => __( 'This is not a demo image pack: manifest.json is missing.', 'arn-smart-site-utilities-for-elementor' ),
			'manifest'    => __( 'The manifest of the pack cannot be read or is not a demo image manifest.', 'arn-smart-site-utilities-for-elementor' ),
			'path'        => __( 'The pack lists a file outside its demo folder, or a file type that is not allowed (only WebP, JPEG, PNG and PDF).', 'arn-smart-site-utilities-for-elementor' ),
			'missing'     => __( 'A file the manifest lists is missing from the pack.', 'arn-smart-site-utilities-for-elementor' ),
			'size'        => __( 'A file of the pack is larger than 10 MB, not as large as its manifest says, or the pack holds more than 300 MB.', 'arn-smart-site-utilities-for-elementor' ),
			'link'        => __( 'Enter an https:// address of the pack.', 'arn-smart-site-utilities-for-elementor' ),
			'download'    => __( 'The pack could not be downloaded from that address.', 'arn-smart-site-utilities-for-elementor' ),
			'blocked'     => __( 'That address is not allowed: it points to a private or local network, or a redirect led there.', 'arn-smart-site-utilities-for-elementor' ),
			'no_demo'     => __( 'This pack holds no images of the installed demo.', 'arn-smart-site-utilities-for-elementor' ),
			'folder'      => __( 'The private folder for the pack could not be made in the uploads folder.', 'arn-smart-site-utilities-for-elementor' ),
		);

		return isset( $texts[ $code ] ) ? $texts[ $code ] : '';
	}

	/**
	 * admin-post.php?action=arnsmesu_setup_demo_media: upload, download, import or remove (POST,
	 * nonce, manage_options).
	 *
	 * @return void
	 */
	public static function handle() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method || ! current_user_can( 'manage_options' ) || ! check_admin_referer( self::ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the demo images.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		ARNSMESU_Setup_Demo::engine();
		$install = ARNSMESU_Setup_Demo::install();
		$op      = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$args    = array();

		if ( 'remove' === $op ) {
			self::forget_pack();
			$args[ self::NOTICE_ARG ] = 'removed';
		} elseif ( 'upload' === $op || 'link' === $op ) {
			$kept = 'upload' === $op ? self::receive_upload() : self::receive_link( isset( $_POST['link'] ) ? esc_url_raw( wp_unslash( $_POST['link'] ), array( 'https' ) ) : '' );
			if ( is_wp_error( $kept ) ) {
				$args[ self::NOTICE_ARG ] = $kept->get_error_code();
			} elseif ( ! isset( $kept['demos'][ $install['demo'] ] ) ) {
				$args[ self::NOTICE_ARG ] = 'no_demo';
			} else {
				$args[ self::NOTICE_ARG ] = 'continue';
			}
		} elseif ( 'import' === $op ) {
			$result = self::import( $install['demo'], time() + self::BUDGET );
			if ( is_wp_error( $result ) ) {
				$args[ self::NOTICE_ARG ] = $result->get_error_code();
			} else {
				$args[ self::NOTICE_ARG ] = $result['left'] ? 'continue' : 'imported';
				$args['n']                = $result['imported'];
				$args['r']                = $result['refused'];
				$args['l']                = $result['left'];
			}
		}
		wp_safe_redirect( self::url( array_filter( $args ) ) );
		exit;
	}

	/* Receiving a pack ---------------------------------------------------------------- */

	/**
	 * The uploaded pack (field "pack"): kept and checked.
	 *
	 * @return array|WP_Error pack() of the kept pack.
	 */
	private static function receive_upload() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- handle() checked the nonce; an uploaded file, checked below.
		$file = isset( $_FILES['pack'] ) && is_array( $_FILES['pack'] ) ? $_FILES['pack'] : array();
		if ( ! isset( $file['error'], $file['tmp_name'], $file['size'] ) || UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
			return new WP_Error( 'no_file' );
		}
		if ( UPLOAD_ERR_INI_SIZE === (int) $file['error'] || UPLOAD_ERR_FORM_SIZE === (int) $file['error'] ) {
			return new WP_Error( 'too_large' );
		}
		if ( UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			return new WP_Error( 'upload' );
		}
		if ( (int) $file['size'] > self::MAX_PACK ) {
			return new WP_Error( 'too_large' );
		}
		$target = self::new_pack_path();
		if ( '' === $target ) {
			return new WP_Error( 'folder' );
		}
		// The upload was checked above (is_uploaded_file(), its size); keep() checks the pack before anything uses it.
		// phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- A validated HTTP upload moved into the plugin's private folder; no public media upload is created.
		if ( ! move_uploaded_file( (string) $file['tmp_name'], $target ) ) {
			return new WP_Error( 'upload' );
		}

		return self::keep( $target, 'upload' );
	}

	/**
	 * The pack at an address the site owner typed: downloaded now (the owner clicked
	 * "Download"), kept and checked.
	 *
	 * @param string $url Address.
	 * @return array|WP_Error pack() of the kept pack.
	 */
	public static function receive_link( $url ) {
		$url = trim( (string) $url );
		if ( 0 !== strpos( strtolower( $url ), 'https://' ) || strlen( $url ) > 2000 ) {
			return new WP_Error( 'link' );
		}
		// The address rules and the streamed download of the listings CSV import.
		if ( ! class_exists( 'ARNSMESU_Listings_Import_Media' ) ) {
			return new WP_Error( 'download' );
		}
		if ( wp_is_ini_value_changeable( 'max_execution_time' ) ) {
			set_time_limit( self::DOWNLOAD_TIMEOUT + 30 );
		}
		$download = ARNSMESU_Listings_Import_Media::download( $url, self::MAX_PACK, self::DOWNLOAD_TIMEOUT );
		if ( is_wp_error( $download ) ) {
			return new WP_Error( in_array( $download->get_error_code(), self::BLOCKED_CODES, true ) ? 'blocked' : ( 'image_size' === $download->get_error_code() ? 'too_large' : 'download' ) );
		}
		// The address is https; a redirect may not leave https either.
		if ( 0 !== strpos( strtolower( (string) $download['url'] ), 'https://' ) ) {
			wp_delete_file( $download['file'] );
			return new WP_Error( 'blocked' );
		}
		if ( (int) filesize( $download['file'] ) > self::MAX_PACK ) {
			wp_delete_file( $download['file'] );
			return new WP_Error( 'too_large' );
		}
		$target = self::new_pack_path();
		if ( '' === $target || ! copy( $download['file'], $target ) ) {
			wp_delete_file( $download['file'] );
			return new WP_Error( '' === $target ? 'folder' : 'download' );
		}
		wp_delete_file( $download['file'] );

		return self::keep( $target, 'link' );
	}

	/**
	 * Check a pack file and keep it in place of a kept one; a pack that fails the checks is
	 * deleted.
	 *
	 * @param string $path   Pack file in the private folder.
	 * @param string $source upload or link.
	 * @return array|WP_Error pack().
	 */
	public static function keep( $path, $source ) {
		$demos = self::check( $path );
		if ( is_wp_error( $demos ) ) {
			wp_delete_file( $path );
			return $demos;
		}
		self::forget_pack();
		update_option(
			self::OPTION,
			array(
				'file'    => basename( $path ),
				'demos'   => $demos,
				'source'  => $source,
				'refused' => array(),
			),
			false
		);

		return self::pack();
	}

	/**
	 * Check a pack: the manifest and every file it lists (class docblock). Nothing is
	 * extracted.
	 *
	 * @param string $path ZIP file.
	 * @return array|WP_Error demo => path => entry (path, sha256, bytes, width, height), only demos of this plugin.
	 */
	public static function check( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'no_zip' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The first bytes of a local file.
		if ( "PK\x03\x04" !== (string) file_get_contents( $path, false, null, 0, 4 ) ) {
			return new WP_Error( 'not_zip' );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'not_zip' );
		}
		$demos = self::check_open( $zip );
		$zip->close();

		return $demos;
	}

	/**
	 * check() of an open pack.
	 *
	 * @param ZipArchive $zip Pack.
	 * @return array|WP_Error
	 */
	private static function check_open( ZipArchive $zip ) {
		$index = $zip->locateName( 'manifest.json' );
		if ( false === $index ) {
			return new WP_Error( 'no_manifest' );
		}
		$stat = $zip->statIndex( $index );
		if ( ! $stat || (int) $stat['size'] > self::MAX_MANIFEST ) {
			return new WP_Error( 'manifest' );
		}
		$manifest = json_decode( (string) $zip->getFromIndex( $index ), true );
		if ( ! is_array( $manifest ) || ! isset( $manifest['format'], $manifest['version'], $manifest['demos'] ) || self::FORMAT !== $manifest['format'] || self::VERSION !== (int) $manifest['version'] || ! is_array( $manifest['demos'] ) ) {
			return new WP_Error( 'manifest' );
		}

		$known = ARNSMESU_Setup_Demo_Data::demo_ids();
		$demos = array();
		$total = 0;
		foreach ( $manifest['demos'] as $demo_id => $entries ) {
			if ( ! is_string( $demo_id ) || ! is_array( $entries ) ) {
				return new WP_Error( 'manifest' );
			}
			foreach ( $entries as $entry ) {
				$entry = self::check_entry( $zip, $demo_id, $entry );
				if ( is_wp_error( $entry ) ) {
					return $entry;
				}
				$total += $entry['bytes'];
				if ( $total > self::MAX_TOTAL ) {
					return new WP_Error( 'size' );
				}
				// A demo this copy of the plugin does not know is checked like the others but not kept.
				if ( in_array( $demo_id, $known, true ) ) {
					$demos[ $demo_id ][ $entry['path'] ] = $entry;
				}
			}
		}

		return $demos;
	}

	/**
	 * One listed file of a pack: its manifest entry and its entry in the ZIP.
	 *
	 * @param ZipArchive $zip     Pack.
	 * @param string     $demo_id Demo folder it is listed under.
	 * @param mixed      $entry   Manifest entry.
	 * @return array|WP_Error path, sha256, bytes, width, height.
	 */
	private static function check_entry( ZipArchive $zip, $demo_id, $entry ) {
		if ( ! is_array( $entry ) || ! isset( $entry['path'], $entry['sha256'], $entry['bytes'] ) || ! is_string( $entry['path'] ) || ! is_string( $entry['sha256'] ) ) {
			return new WP_Error( 'manifest' );
		}
		$path      = $entry['path'];
		$extension = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		// One folder, the demo's own, and a plain file name: no "..", no absolute path, no backslash.
		if ( ! preg_match( '#^([a-z0-9-]+)/([A-Za-z0-9][A-Za-z0-9._-]*)$#', $path, $parts ) || $parts[1] !== $demo_id || false !== strpos( $path, '..' ) || ! isset( self::TYPES[ $extension ] ) ) {
			return new WP_Error( 'path' );
		}
		if ( ! preg_match( '/^[a-f0-9]{64}$/', strtolower( $entry['sha256'] ) ) || ! is_numeric( $entry['bytes'] ) ) {
			return new WP_Error( 'manifest' );
		}
		$bytes = (int) $entry['bytes'];
		$index = $zip->locateName( $path );
		if ( false === $index ) {
			return new WP_Error( 'missing' );
		}
		$stat = $zip->statIndex( $index );
		if ( ! $stat || $bytes < 1 || $bytes > self::MAX_FILE || (int) $stat['size'] !== $bytes ) {
			return new WP_Error( 'size' );
		}
		// A symbolic link (stored with the Unix file type 0120000) is never followed.
		$system     = 0;
		$attributes = 0;
		if ( $zip->getExternalAttributesIndex( $index, $system, $attributes ) && ZipArchive::OPSYS_UNIX === $system && 0120000 === ( ( $attributes >> 16 ) & 0170000 ) ) {
			return new WP_Error( 'path' );
		}

		return array(
			'path'   => $path,
			'sha256' => strtolower( $entry['sha256'] ),
			'bytes'  => $bytes,
			'width'  => isset( $entry['width'] ) ? (int) $entry['width'] : 0,
			'height' => isset( $entry['height'] ) ? (int) $entry['height'] : 0,
		);
	}

	/* The kept pack -------------------------------------------------------------------- */

	/**
	 * The kept pack: file (path), demos, source, refused; null when there is none (or its
	 * file is gone).
	 *
	 * @return array|null
	 */
	public static function pack() {
		$stored = get_option( self::OPTION, null );
		if ( ! is_array( $stored ) || ! isset( $stored['file'], $stored['demos'] ) || ! is_array( $stored['demos'] ) ) {
			return null;
		}
		$file = self::folder() . '/' . basename( (string) $stored['file'] );
		if ( ! preg_match( '/^pack-[a-f0-9]{32}\.zip$/', basename( (string) $stored['file'] ) ) || ! is_file( $file ) ) {
			return null;
		}

		return array(
			'file'    => $file,
			'demos'   => $stored['demos'],
			'source'  => isset( $stored['source'] ) ? (string) $stored['source'] : '',
			'refused' => isset( $stored['refused'] ) && is_array( $stored['refused'] ) ? $stored['refused'] : array(),
		);
	}

	/**
	 * Delete the kept pack and its option.
	 *
	 * @return void
	 */
	public static function forget_pack() {
		$pack = self::pack();
		if ( $pack ) {
			wp_delete_file( $pack['file'] );
		}
		delete_option( self::OPTION );
	}

	/**
	 * The private folder of the pack (made with its guards: no listing, denied to visitors).
	 *
	 * @return string '' when it cannot be made.
	 */
	public static function folder() {
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( (string) $uploads['basedir'] ) . self::FOLDER;
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$guards = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n\t</system.webServer>\n</configuration>\n",
		);
		foreach ( $guards as $name => $content ) {
			if ( ! is_file( $dir . '/' . $name ) ) {
				file_put_contents( $dir . '/' . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Guard files of a private folder.
			}
		}

		return $dir;
	}

	/**
	 * A new file name for a pack in the private folder.
	 *
	 * @return string '' when the folder cannot be made.
	 */
	private static function new_pack_path() {
		$dir = self::folder();

		return '' !== $dir ? $dir . '/pack-' . bin2hex( random_bytes( 16 ) ) . '.zip' : '';
	}

	/* Import ----------------------------------------------------------------------------- */

	/**
	 * Import the kept pack's images of a demo that the demo uses, until the deadline; then
	 * replace the placeholders of its records and pages. The pack is deleted when nothing is
	 * left.
	 *
	 * @param string $demo_id  Demo ID.
	 * @param int    $deadline Time to stop starting new images.
	 * @return array{imported:int,refused:int,left:int}|WP_Error
	 */
	public static function import( $demo_id, $deadline ) {
		$pack = self::pack();
		if ( ! $pack || ! isset( $pack['demos'][ $demo_id ] ) ) {
			return new WP_Error( 'no_demo' );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'no_zip' );
		}
		$data   = ARNSMESU_Setup_Demo_Data::get( $demo_id );
		$images = ARNSMESU_Setup_Demo_Data::images( $data );
		$paths  = array();
		foreach ( ARNSMESU_Setup_Demo_Data::used_images( $data ) as $image_id ) {
			if ( isset( $images[ $image_id ]['pack_path'] ) ) {
				$paths[ (string) $images[ $image_id ]['pack_path'] ] = $image_id;
			}
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $pack['file'] ) ) {
			return new WP_Error( 'not_zip' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$result = array(
			'imported' => 0,
			'refused'  => 0,
			'left'     => 0,
		);
		ARNSMESU_Setup_Demo::flush();
		foreach ( $pack['demos'][ $demo_id ] as $path => $entry ) {
			if ( ! isset( $paths[ $path ] ) || ARNSMESU_Setup_Demo::image_for( $paths[ $path ] ) ) {
				continue;
			}
			if ( isset( $pack['refused'][ $path ] ) ) {
				++$result['refused'];
				continue;
			}
			if ( time() >= $deadline ) {
				++$result['left'];
				continue;
			}
			$made = self::import_file( $zip, $entry, $images[ $paths[ $path ] ] );
			if ( is_wp_error( $made ) ) {
				$pack['refused'][ $path ] = $made->get_error_code();
				++$result['refused'];
				continue;
			}
			ARNSMESU_Setup_Demo::flush();
			++$result['imported'];
		}
		$zip->close();

		if ( $result['left'] ) {
			$stored            = get_option( self::OPTION, array() );
			$stored['refused'] = $pack['refused'];
			update_option( self::OPTION, $stored, false );
		} else {
			self::forget_pack();
		}
		if ( $result['imported'] ) {
			self::swap( $demo_id );
			ARNSMESU_Setup_Demo_Pages::refresh_images( $demo_id );
		}

		return $result;
	}

	/**
	 * Import one listed file: read from the ZIP into a temporary file (capped), checked (size,
	 * SHA-256, real type) and added to the Media Library.
	 *
	 * @param ZipArchive $zip   Open pack.
	 * @param array      $entry check_entry() of the file.
	 * @param array      $image The image in the demo data (alt).
	 * @return int|WP_Error Attachment ID.
	 */
	private static function import_file( ZipArchive $zip, array $entry, array $image ) {
		$stream = $zip->getStream( $entry['path'] );
		if ( ! $stream ) {
			return new WP_Error( 'missing' );
		}
		$temp = wp_tempnam( 'arnsmesu-demo' );
		$out  = fopen( $temp, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A temporary file.
		$hash = hash_init( 'sha256' );
		$size = 0;
		while ( $out && ! feof( $stream ) && $size <= self::MAX_FILE ) {
			$chunk = fread( $stream, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- A ZIP stream.
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$size += strlen( $chunk );
			hash_update( $hash, $chunk );
			fwrite( $out, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- A temporary file.
		}
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A ZIP stream.
		if ( $out ) {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A temporary file.
		}
		if ( $size !== $entry['bytes'] ) {
			wp_delete_file( $temp );
			return new WP_Error( 'size' );
		}
		if ( ! hash_equals( $entry['sha256'], hash_final( $hash ) ) ) {
			wp_delete_file( $temp );
			return new WP_Error( 'checksum' );
		}
		$extension = strtolower( (string) pathinfo( $entry['path'], PATHINFO_EXTENSION ) );
		if ( ! self::real_type( $temp, $extension ) ) {
			wp_delete_file( $temp );
			return new WP_Error( 'type' );
		}

		$id = media_handle_sideload(
			array(
				'name'     => basename( $entry['path'] ),
				'tmp_name' => $temp,
			),
			0
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $temp );
			return new WP_Error( 'store' );
		}
		$id = (int) $id;
		if ( 'pdf' !== $extension && isset( $image['alt'] ) && '' !== (string) $image['alt'] ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $image['alt'] ) );
		}
		update_post_meta( $id, ARNSMESU_Setup_Demo::IMAGE_META, (string) $image['id'] );
		ARNSMESU_Setup_Demo::remember( 'attachments', $id );

		return $id;
	}

	/**
	 * Whether a file really is what its extension says: a PDF, or an image of that type
	 * (signature and getimagesize()); never SVG or markup.
	 *
	 * @param string $file      File.
	 * @param string $extension webp, jpg, png or pdf.
	 * @return bool
	 */
	private static function real_type( $file, $extension ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The first bytes of a temporary file.
		$start = (string) file_get_contents( $file, false, null, 0, 1024 );
		if ( 'pdf' === $extension ) {
			return 0 === strpos( $start, '%PDF-' );
		}
		if ( preg_match( '/^(\xEF\xBB\xBF)?\s*</', $start ) || false !== stripos( $start, '<svg' ) ) {
			return false;
		}
		$signatures = array(
			'webp' => '/^RIFF.{4}WEBP/s',
			'jpg'  => '/^\xFF\xD8\xFF/',
			'png'  => '/^\x89PNG\r\n\x1A\n/',
		);
		if ( ! isset( $signatures[ $extension ] ) || ! preg_match( $signatures[ $extension ], $start ) ) {
			return false;
		}
		$size = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken image is refused.

		return is_array( $size ) && isset( $size['mime'] ) && self::TYPES[ $extension ] === $size['mime'] && $size[0] > 0 && $size[1] > 0;
	}

	/**
	 * Replace the placeholders of a demo's records: each image slot that still holds the value
	 * the demo wrote gets the imported images (_arnsmesu_demo_media keeps the new value).
	 *
	 * @param string $demo_id Demo ID.
	 * @return int Number of records changed.
	 */
	public static function swap( $demo_id ) {
		global $wpdb;
		$install = ARNSMESU_Setup_Demo::install();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The demo's records, once per import round.
		$ids     = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT k.post_id FROM {$wpdb->postmeta} k INNER JOIN {$wpdb->postmeta} m ON m.post_id = k.post_id AND m.meta_key = %s WHERE k.meta_key = %s AND k.meta_value LIKE %s",
				ARNSMESU_Setup_Demo::MEDIA_META,
				ARNSMESU_Setup_Demo::KEY_META,
				$wpdb->esc_like( $demo_id . ':' ) . '%'
			)
		);
		$context = ARNSMESU_Setup_Demo::context( array( 'level' => $install['level'] ), $install['writer'], $demo_id, ARNSMESU_Setup_Demo_Data::get( $demo_id ) );
		$changed = 0;
		foreach ( array_map( 'intval', (array) $ids ) as $post_id ) {
			$post  = get_post( $post_id );
			$media = get_post_meta( $post_id, ARNSMESU_Setup_Demo::MEDIA_META, true );
			if ( ! $post || ! is_array( $media ) || ! isset( $media['thumbnail'], $media['fields'] ) ) {
				continue;
			}
			$before = $media;
			$images = (array) $media['thumbnail']['images'];
			$now    = (int) get_post_thumbnail_id( $post_id );
			if ( $images && (int) $media['thumbnail']['value'] === $now ) {
				$new = ARNSMESU_Setup_Demo::image_for( $images[0] );
				if ( $new && $new !== $now ) {
					set_post_thumbnail( $post_id, $new );
					$media['thumbnail']['value'] = $new;
				}
			}
			$fields = ARNSMESU_Setup_Demo_Content::fields( $post->post_type, $context );
			foreach ( (array) $media['fields'] as $key => $slot ) {
				if ( ! isset( $fields[ $key ] ) || (string) get_post_meta( $post_id, $key, true ) !== (string) $slot['value'] ) {
					continue;
				}
				$new = ARNSMESU_Setup_Demo_Content::slot_value( $fields[ $key ], (array) $slot['images'] );
				if ( $new !== (string) $slot['value'] ) {
					update_post_meta( $post_id, $key, $new );
					$media['fields'][ $key ]['value'] = $new;
				}
			}
			if ( $media !== $before ) {
				update_post_meta( $post_id, ARNSMESU_Setup_Demo::MEDIA_META, $media );
				++$changed;
			}
		}

		return $changed;
	}
}
