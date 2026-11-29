<?php
/**
 * Listings (VDX-F-072 b, package LF3): the photos of a submitted listing — the checks of
 * an uploaded image and its storage in the media library, attached to the listing.
 *
 * A photo is accepted only as JPEG, PNG, GIF or WebP: getimagesize() must read it as one of
 * these (an SVG or a script with an image name never passes) and its name must carry one
 * of their extensions (wp_check_filetype()). The size limit comes from the profile's
 * "photo_mb". The file is stored with media_handle_sideload() under a neutral name
 * (listing-<ID>-<random>.<ext>, the extension of its real type), attached to the listing,
 * owned by the listing's owner and with the listing's title as its alternative text.
 *
 * Location and camera data never reach the media library: a JPEG, PNG or WebP photo that
 * carries Exif (with GPS), XMP or IPTC data, or a JPEG with data after its image, is encoded
 * again with the site's image editor before it is stored (clean()). A JPEG is turned upright
 * by its Exif orientation first. With Imagick the editor is ARNSMESU_Listings_Image_Editor,
 * which strips every profile but the colour profile; GD writes none. A photo that still
 * carries such data afterwards is encoded with GD, else refused. GIF photos carry none.
 *
 * Only files that PHP received with this request are taken (uploaded_files()): a request
 * cannot name a file of the server.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Uploads {

	/** Accepted image types: extensions => MIME type (wp_check_filetype_and_ext()). */
	const MIMES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
	);

	/**
	 * The files of a multiple file input of this request, one array per file (name, type,
	 * tmp_name, error, size), without empty slots and without anything PHP did not receive
	 * as an upload of this request.
	 *
	 * @param string $name  Name of the input group in $_FILES, e.g. arnsmesu_lst_files.
	 * @param string $field Key inside the group (the field key).
	 * @return array[]
	 */
	public static function uploaded_files( $name, $field ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller checked the form's nonce; each file is checked below and by check().
		if ( ! isset( $_FILES[ $name ]['name'][ $field ] ) || ! is_array( $_FILES[ $name ]['name'][ $field ] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- See above; the parts are cast and checked one by one.
		$group = $_FILES[ $name ];
		$files = array();
		foreach ( array_keys( $group['name'][ $field ] ) as $index ) {
			$file = array();
			foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $part ) {
				$file[ $part ] = isset( $group[ $part ][ $field ][ $index ] ) && is_scalar( $group[ $part ][ $field ][ $index ] ) ? (string) $group[ $part ][ $field ][ $index ] : '';
			}
			if ( UPLOAD_ERR_NO_FILE === (int) $file['error'] || ( '' === $file['name'] && '' === $file['tmp_name'] ) ) {
				continue;
			}
			if ( UPLOAD_ERR_OK === (int) $file['error'] && ! is_uploaded_file( $file['tmp_name'] ) ) {
				continue;
			}
			$file['name'] = sanitize_file_name( wp_unslash( $file['name'] ) );
			$files[]      = $file;
		}
		return $files;
	}

	/**
	 * Checks one uploaded photo.
	 *
	 * @param array $file   name, tmp_name, error, size.
	 * @param int   $max_mb Largest size in MB.
	 * @return array|WP_Error array( 'ext', 'type' ) of the image, or why it is refused.
	 */
	public static function check( array $file, $max_mb ) {
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			return self::too_large( $max_mb );
		}
		$tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		if ( UPLOAD_ERR_OK !== $error || '' === $tmp || ! is_file( $tmp ) ) {
			return new WP_Error( 'arnsmesu_lst_upload', __( 'The photo did not arrive. Please choose it again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$size = (int) filesize( $tmp );
		if ( $size <= 0 ) {
			return new WP_Error( 'arnsmesu_lst_upload', __( 'The photo did not arrive. Please choose it again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $size > max( 1, (int) $max_mb ) * MB_IN_BYTES ) {
			return self::too_large( $max_mb );
		}

		$wrong = new WP_Error( 'arnsmesu_lst_photo_type', __( 'Choose a JPEG, PNG, GIF or WebP photo.', 'arn-smart-site-utilities-for-elementor' ) );
		// The image itself decides: getimagesize() reads its header and refuses SVG and anything that is no raster image.
		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A broken file is an answer here, not a warning.
		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) || empty( $info['mime'] ) || ! in_array( $info['mime'], self::MIMES, true ) ) {
			return $wrong;
		}
		// The name must be a photo's too (no photo.php, no photo.svg); the stored file takes the extension of the real type.
		$by_name = wp_check_filetype( isset( $file['name'] ) ? (string) $file['name'] : '', self::MIMES );
		if ( empty( $by_name['ext'] ) ) {
			return $wrong;
		}
		$extensions = explode( '|', (string) array_search( $info['mime'], self::MIMES, true ) );
		return array(
			'ext'  => $extensions[0],
			'type' => (string) $info['mime'],
		);
	}

	/**
	 * The refusal of a photo that is too large.
	 *
	 * @param int $max_mb Largest size in MB.
	 * @return WP_Error
	 */
	private static function too_large( $max_mb ) {
		/* translators: %d: largest size of a photo in MB. */
		return new WP_Error( 'arnsmesu_lst_photo_size', sprintf( __( 'Each photo may be at most %d MB.', 'arn-smart-site-utilities-for-elementor' ), max( 1, (int) $max_mb ) ) );
	}

	/* Location and camera data ----------------------------------------------------------------- */

	/**
	 * A checked photo without location and camera data: the file itself when it carries none,
	 * else a copy encoded again in the temp folder (the caller deletes a copy that was not
	 * stored).
	 *
	 * @param string $path    File of the upload.
	 * @param array  $checked check() result.
	 * @return array|WP_Error array( path, type, ext ), or the refusal of a photo that could not
	 *                        be cleaned.
	 */
	public static function clean( $path, array $checked ) {
		$plain = array(
			'path' => (string) $path,
			'type' => (string) $checked['type'],
			'ext'  => (string) $checked['ext'],
		);
		if ( ! self::has_metadata( $path, $checked['type'] ) ) {
			return $plain;
		}
		$copy = self::encode( $path, $checked, true );
		if ( '' !== $copy && self::has_metadata( $copy, $checked['type'] ) ) {
			wp_delete_file( $copy );
			$copy = '';
		}
		if ( '' === $copy ) {
			// GD writes no metadata at all: the second try when the site's editor kept some.
			$copy = self::encode( $path, $checked, false );
		}
		if ( '' === $copy || self::has_metadata( $copy, $checked['type'] ) ) {
			if ( '' !== $copy ) {
				wp_delete_file( $copy );
			}
			return new WP_Error( 'arnsmesu_lst_photo_meta', __( 'The location and camera data of this photo could not be removed. Save it again without them, or as a JPEG, and choose it again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$plain['path'] = $copy;
		return $plain;
	}

	/**
	 * Encodes a photo again into a new file of the same type in the temp folder, upright.
	 *
	 * @param string $path    Photo.
	 * @param array  $checked check() result.
	 * @param bool   $site    true: the site's image editor (Imagick strips its profiles); false: GD.
	 * @return string The new file; '' when the editor could not make it.
	 */
	private static function encode( $path, array $checked, $site ) {
		$editor = $site ? self::site_editor( $path, $checked['type'] ) : self::gd_editor( $path, $checked['type'] );
		if ( null === $editor ) {
			return '';
		}
		// Without PHP's exif extension WordPress cannot read the orientation: the module reads it.
		$orientation = static function ( $found, $file ) use ( $path, $checked ) {
			return null === $found && $file === $path && 'image/jpeg' === $checked['type'] ? self::jpeg_orientation( $path ) : $found;
		};
		add_filter( 'wp_image_maybe_exif_rotate', $orientation, 10, 2 );
		$editor->maybe_exif_rotate();
		remove_filter( 'wp_image_maybe_exif_rotate', $orientation, 10 );
		if ( $editor instanceof ARNSMESU_Listings_Image_Editor && is_wp_error( $editor->strip_all() ) ) {
			return '';
		}
		$target = trailingslashit( get_temp_dir() ) . 'arnsmesu-photo-' . strtolower( wp_generate_password( 12, false, false ) ) . '.' . $checked['ext'];
		// The photo keeps its type: a site's conversion of new images (WebP, AVIF) applies to the sizes WordPress makes.
		$same_type = static function () {
			return array();
		};
		add_filter( 'image_editor_output_format', $same_type, PHP_INT_MAX );
		$saved = $editor->save( $target, $checked['type'] );
		remove_filter( 'image_editor_output_format', $same_type, PHP_INT_MAX );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
			return '';
		}
		if ( $saved['mime-type'] !== $checked['type'] ) {
			wp_delete_file( $saved['path'] );
			return '';
		}
		return (string) $saved['path'];
	}

	/**
	 * The site's image editor for a photo; Imagick is replaced by its subclass that can strip
	 * the profiles (the site's order of editors stays).
	 *
	 * @param string $path Photo.
	 * @param string $type MIME type.
	 * @return WP_Image_Editor|null
	 */
	private static function site_editor( $path, $type ) {
		$swap = static function ( $editors ) {
			$editors = (array) $editors;
			$found   = array_search( 'WP_Image_Editor_Imagick', $editors, true );
			if ( false !== $found ) {
				$editors[ $found ] = 'ARNSMESU_Listings_Image_Editor';
			}
			return $editors;
		};
		add_filter( 'wp_image_editors', $swap, PHP_INT_MAX );
		$editor = wp_get_image_editor( $path, array( 'mime_type' => $type ) );
		remove_filter( 'wp_image_editors', $swap, PHP_INT_MAX );
		return is_wp_error( $editor ) ? null : $editor;
	}

	/**
	 * WordPress's GD editor for a photo, when GD reads and writes its type.
	 *
	 * @param string $path Photo.
	 * @param string $type MIME type.
	 * @return WP_Image_Editor_GD|null
	 */
	private static function gd_editor( $path, $type ) {
		require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
		require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
		if ( ! WP_Image_Editor_GD::test( array( 'mime_type' => $type ) ) ) {
			return null;
		}
		$editor = new WP_Image_Editor_GD( $path );
		return true === $editor->load() ? $editor : null;
	}

	/**
	 * Whether a photo carries data that can tell where or with what it was taken: Exif (also
	 * GPS and the orientation), XMP or IPTC in a JPEG (APP1, APP13), the pictures of a JPEG's
	 * multi-picture data (APP2 "MPF") or anything after its image; eXIf and text chunks of a
	 * PNG; EXIF and XMP chunks of a WebP. A file that cannot be read as its type counts as one
	 * that does. GIF: none.
	 *
	 * @param string $path File.
	 * @param string $type MIME type.
	 * @return bool
	 */
	public static function has_metadata( $path, $type ) {
		if ( ! in_array( $type, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return false;
		}
		$bytes = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary file of this request.
		if ( '' === $bytes ) {
			return true;
		}
		if ( 'image/jpeg' === $type ) {
			return self::jpeg_metadata( $bytes );
		}
		return 'image/png' === $type ? self::png_metadata( $bytes ) : self::webp_metadata( $bytes );
	}

	/**
	 * has_metadata() of a JPEG: the segments before the image data, and its end.
	 *
	 * @param string $bytes File.
	 * @return bool
	 */
	private static function jpeg_metadata( $bytes ) {
		$length = strlen( $bytes );
		if ( "\xFF\xD8" !== substr( $bytes, 0, 2 ) ) {
			return true;
		}
		$offset = 2;
		while ( $offset + 4 <= $length ) {
			if ( "\xFF" !== $bytes[ $offset ] ) {
				return true;
			}
			$marker = ord( $bytes[ $offset + 1 ] );
			if ( 0xFF === $marker ) {
				// A fill byte before a marker.
				++$offset;
				continue;
			}
			if ( 0xDA === $marker ) {
				// The image data starts: nothing may follow its end marker.
				return "\xFF\xD9" !== substr( $bytes, -2 );
			}
			if ( 0x01 === $marker || ( $marker >= 0xD0 && $marker <= 0xD9 ) ) {
				// A marker without a length.
				$offset += 2;
				continue;
			}
			$size = ( ord( $bytes[ $offset + 2 ] ) << 8 ) | ord( $bytes[ $offset + 3 ] );
			if ( $size < 2 || 0xE1 === $marker || 0xED === $marker || ( 0xE2 === $marker && 'MPF' === substr( $bytes, $offset + 4, 3 ) ) ) {
				return true;
			}
			$offset += 2 + $size;
		}
		return true;
	}

	/**
	 * The Exif orientation of a JPEG (tag 0x0112 of its first image directory).
	 *
	 * @param string $path File.
	 * @return int|null 1 to 8; null when it has none.
	 */
	private static function jpeg_orientation( $path ) {
		$bytes  = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local temporary file of this request.
		$length = strlen( $bytes );
		$offset = 2;
		if ( "\xFF\xD8" !== substr( $bytes, 0, 2 ) ) {
			return null;
		}
		while ( $offset + 4 <= $length && "\xFF" === $bytes[ $offset ] ) {
			$marker = ord( $bytes[ $offset + 1 ] );
			$size   = ( ord( $bytes[ $offset + 2 ] ) << 8 ) | ord( $bytes[ $offset + 3 ] );
			if ( 0xDA === $marker || $size < 2 ) {
				return null;
			}
			if ( 0xE1 === $marker && "Exif\0\0" === substr( $bytes, $offset + 4, 6 ) ) {
				return self::tiff_orientation( (string) substr( $bytes, $offset + 10, $size - 8 ) );
			}
			$offset += 2 + $size;
		}
		return null;
	}

	/**
	 * The orientation tag of a TIFF block (Exif), in either byte order.
	 *
	 * @param string $tiff TIFF block.
	 * @return int|null 1 to 8; null when it has none.
	 */
	private static function tiff_orientation( $tiff ) {
		$order  = substr( $tiff, 0, 2 );
		$length = strlen( $tiff );
		if ( ( 'II' !== $order && 'MM' !== $order ) || $length < 8 ) {
			return null;
		}
		$short = 'II' === $order ? 'v' : 'n';
		$long  = 'II' === $order ? 'V' : 'N';
		$ifd   = unpack( $long, substr( $tiff, 4, 4 ) );
		$ifd   = (int) $ifd[1];
		if ( $ifd + 2 > $length ) {
			return null;
		}
		$count = unpack( $short, substr( $tiff, $ifd, 2 ) );
		for ( $index = 0; $index < (int) $count[1]; $index++ ) {
			$entry = $ifd + 2 + 12 * $index;
			if ( $entry + 12 > $length ) {
				return null;
			}
			$tag = unpack( $short, substr( $tiff, $entry, 2 ) );
			if ( 0x0112 === (int) $tag[1] ) {
				$value = unpack( $short, substr( $tiff, $entry + 8, 2 ) );
				return (int) $value[1] >= 1 && (int) $value[1] <= 8 ? (int) $value[1] : null;
			}
		}
		return null;
	}

	/**
	 * has_metadata() of a PNG: its chunks, and anything after the last one.
	 *
	 * @param string $bytes File.
	 * @return bool
	 */
	private static function png_metadata( $bytes ) {
		$length = strlen( $bytes );
		if ( "\x89PNG\r\n\x1a\n" !== substr( $bytes, 0, 8 ) ) {
			return true;
		}
		$offset = 8;
		while ( $offset + 8 <= $length ) {
			$size = unpack( 'N', substr( $bytes, $offset, 4 ) );
			$kind = substr( $bytes, $offset + 4, 4 );
			if ( in_array( $kind, array( 'eXIf', 'tEXt', 'zTXt', 'iTXt' ), true ) ) {
				return true;
			}
			if ( 'IEND' === $kind ) {
				return $offset + 12 < $length;
			}
			$offset += 12 + (int) $size[1];
		}
		return true;
	}

	/**
	 * has_metadata() of a WebP: its RIFF chunks.
	 *
	 * @param string $bytes File.
	 * @return bool
	 */
	private static function webp_metadata( $bytes ) {
		$length = strlen( $bytes );
		if ( 'RIFF' !== substr( $bytes, 0, 4 ) || 'WEBP' !== substr( $bytes, 8, 4 ) ) {
			return true;
		}
		$offset = 12;
		while ( $offset + 8 <= $length ) {
			$kind = substr( $bytes, $offset, 4 );
			if ( 'EXIF' === $kind || 'XMP ' === $kind ) {
				return true;
			}
			$size    = unpack( 'V', substr( $bytes, $offset + 4, 4 ) );
			$offset += 8 + (int) $size[1] + ( (int) $size[1] % 2 );
		}
		return false;
	}

	/**
	 * Stores a checked photo in the media library, attached to the listing.
	 *
	 * @param array $file    name, tmp_name, size of the upload.
	 * @param array $checked check() result.
	 * @param int   $post_id Listing.
	 * @param int   $owner   Owner of the listing (author of the attachment).
	 * @return int|WP_Error Attachment ID.
	 */
	public static function store( array $file, array $checked, $post_id, $owner ) {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$clean = self::clean( (string) $file['tmp_name'], $checked );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$title  = ARNSMESU_Listings_Render::title_text( $post_id );
		$upload = array(
			'name'     => 'listing-' . (int) $post_id . '-' . strtolower( wp_generate_password( 8, false, false ) ) . '.' . $clean['ext'],
			'type'     => $clean['type'],
			'tmp_name' => $clean['path'],
			'error'    => 0,
			'size'     => (int) filesize( $clean['path'] ),
		);
		$id = media_handle_sideload(
			$upload,
			(int) $post_id,
			'' !== $title ? $title : null,
			array(
				'post_author' => (int) $owner,
			)
		);
		// The cleaned copy is moved by a stored photo; a refused one leaves it behind.
		if ( $clean['path'] !== (string) $file['tmp_name'] && is_file( $clean['path'] ) ) {
			wp_delete_file( $clean['path'] );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( '' !== $title ) {
			update_post_meta( (int) $id, '_wp_attachment_image_alt', wp_slash( $title ) );
		}
		return (int) $id;
	}

	/**
	 * Deletes attachments made in a request that did not finish (no orphan files).
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return void
	 */
	public static function discard( array $ids ) {
		foreach ( $ids as $id ) {
			wp_delete_attachment( (int) $id, true );
		}
	}
}
