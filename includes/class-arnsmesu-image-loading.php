<?php
/**
 * Image loading of the plugin's widgets: the width and height of their images
 * (no layout shift, CLS).
 *
 * Elementor's Optimized Image Loading adds a loading or fetchpriority attribute
 * of its own to an image of its buffer (the markup from get_header to the first
 * the_content) or of the content (wp_content_img_tag) once the image has a width
 * and a height, also when the image has that attribute already (118-FREE-06).
 * An image of the content keeps one of each (single_loading_attributes()); an
 * image of the buffer whose own attributes are fixed markup of a saved widget
 * stays without its size there (size_attributes()).
 *
 * WordPress core and Elementor's Optimized Image Loading each give
 * fetchpriority="high" to one image of a request: core to the first large
 * image it builds in view (wp_high_priority_element_flag()); Elementor, while
 * its setting is on (it stops core's choice then), to the first large image in
 * view of its buffer and of the content. claim_priority() takes that one place
 * for an image of the plugin and tells both, so a page ends with one image of
 * high priority; an image printed with that attribute of its own takes that
 * place too (priority_taken()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Image_Loading {

	/** Width and height of the image claim_priority() shows Elementor: larger than any image its pixel limit leaves out. */
	const PROBE_SIZE = 10000;

	/** File types whose size is read from a file of the site. */
	const FILE_TYPES = array( 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif' );

	/** @var bool Whether the high-priority image of this request is decided (an image of the plugin took it, or core, Elementor or an image with its own fetchpriority="high"). */
	private static $decided = false;

	/** @var array<string,bool> Addresses (as printed) of the plugin's images whose content image tags keep one loading and one fetchpriority attribute. */
	private static $watched = array();

	/** @var array<string,int[]|null> Sizes found in this request: "ID|address|size" => array( width, height ) or null. */
	private static $sizes = array();

	/** @var int Images claim_priority() showed Elementor in this process (each a new tag, as Elementor remembers the tags it has read). */
	private static $probes = 0;

	/**
	 * Forget the state of the current request (tests run several requests in one
	 * process): the one high priority is free again, Elementor's while its module
	 * runs, else core's.
	 */
	public static function reset() {
		self::$decided = false;
		self::$watched = array();
		self::$sizes   = array();
		$elementor     = self::elementor_module();
		if ( null === $elementor ) {
			wp_high_priority_element_flag( true );
		} elseif ( method_exists( $elementor, 'high_priority_element_flag' ) ) {
			// The flag is private to Elementor's module.
			$free_again = \Closure::bind(
				function () {
					$this->high_priority_element_flag( true );
				},
				$elementor,
				get_class( $elementor )
			);
			$free_again();
		}
	}

	/* High priority ------------------------------------------------------------ */

	/**
	 * Whether the image about to be printed may load with fetchpriority="high":
	 * true once per request, for the first image of the plugin that asks while
	 * neither core nor Elementor has given that priority to an image yet. Core
	 * and Elementor give it to no other image afterwards. The caller prints the
	 * image with loading="eager" and fetchpriority="high".
	 *
	 * Inside Elementor's buffer the answer is false and nothing is decided:
	 * Elementor gives the priority to the first large image in view of its buffer
	 * when it reads the buffer, so the image is printed with loading="eager" only.
	 *
	 * @return bool
	 */
	public static function claim_priority() {
		if ( self::$decided ) {
			return false;
		}
		$elementor = self::elementor_module();
		if ( null !== $elementor ) {
			if ( self::in_elementor_buffer( $elementor ) ) {
				return false;
			}
			$free = self::take_elementor_priority( $elementor );
		} else {
			$free = wp_high_priority_element_flag();
		}
		self::priority_taken();
		return $free;
	}

	/**
	 * How the image of a widget with a Loading control loads: "Lazy", "Eager",
	 * or "Main image", which loads at once and with the request's one high
	 * priority while it is free (claim_priority()), else at once only.
	 *
	 * @param mixed $choice Saved value of the control: 'lazy' (default), 'eager' or 'high'.
	 * @return string 'lazy', 'eager' or 'high' (the image prints loading="eager" fetchpriority="high").
	 */
	public static function loading_choice( $choice ) {
		$choice = in_array( $choice, array( 'lazy', 'eager', 'high' ), true ) ? $choice : 'lazy';
		if ( 'high' === $choice && ! self::claim_priority() ) {
			return 'eager';
		}
		return $choice;
	}

	/**
	 * Records that an image of this request loads with fetchpriority="high":
	 * claim_priority() gives no second one and core stops looking for one.
	 */
	public static function priority_taken() {
		self::$decided = true;
		wp_high_priority_element_flag( false );
	}

	/**
	 * Takes Elementor's one high priority, if it is still free, by giving its own
	 * callback a large image in view: Elementor marks that image and gives the
	 * priority to no other one.
	 *
	 * @param object $module Elementor's module (elementor_module()).
	 * @return bool Whether the priority was still free.
	 */
	private static function take_elementor_priority( $module ) {
		++self::$probes;
		$probe = '<img src="data:," alt="" width="' . self::PROBE_SIZE . '" height="' . self::PROBE_SIZE . '" loading="eager" data-arnsmesu-probe="' . self::$probes . '">';
		return false !== strpos( (string) $module->loading_optimization_image( $probe ), 'fetchpriority="high"' );
	}

	/* Elementor's Optimized Image Loading -------------------------------------- */

	/**
	 * The module of Elementor's Optimized Image Loading while it sets the loading
	 * attributes of images (the Elementor setting is on), or null.
	 *
	 * @return object|null
	 */
	public static function elementor_module() {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\\Elementor\\Plugin', false ) || ! isset( \Elementor\Plugin::$instance->modules_manager ) ) {
			return null;
		}
		$module = \Elementor\Plugin::$instance->modules_manager->get_modules( 'image-loading-optimization' );
		return is_object( $module ) && false !== has_filter( 'wp_content_img_tag', array( $module, 'loading_optimization_image' ) ) ? $module : null;
	}

	/**
	 * Whether the markup printed now goes through the buffer of Elementor's
	 * Optimized Image Loading, found the way Elementor finds it (the name of its
	 * callback).
	 *
	 * @param object $module Elementor's module (elementor_module()).
	 * @return bool
	 */
	public static function in_elementor_buffer( $module ) {
		$callback = get_class( $module ) . '::handle_buffer_content';
		foreach ( ob_get_status( true ) as $buffer ) {
			if ( isset( $buffer['name'] ) && $callback === $buffer['name'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Keeps one loading and one fetchpriority attribute on the content image tags
	 * of an image: for an image with its size printed outside Elementor's buffer
	 * while Elementor's module runs.
	 *
	 * @param string $src Image address (unescaped).
	 */
	public static function watch( $src ) {
		self::$watched[ esc_url( (string) $src ) ] = true;
		if ( false === has_filter( 'wp_content_img_tag', array( __CLASS__, 'single_loading_attributes' ) ) ) {
			// After Elementor's own callback (priority 10).
			add_filter( 'wp_content_img_tag', array( __CLASS__, 'single_loading_attributes' ), 11 );
		}
	}

	/**
	 * wp_content_img_tag (11, added by watch()): an image of the plugin keeps one
	 * loading and one fetchpriority attribute; Elementor has put a second one,
	 * with the same value, in front of the image's own. A deferred image
	 * (deferred_attributes()) is known by its data-src.
	 *
	 * @param string $tag An image tag of the content.
	 * @return string
	 */
	public static function single_loading_attributes( $tag ) {
		if ( ! preg_match( '/\s(?:data-)?src="([^"]*)"/', (string) $tag, $src ) || ! isset( self::$watched[ $src[1] ] ) ) {
			return $tag;
		}
		foreach ( array( 'loading', 'fetchpriority' ) as $name ) {
			$seen = 0;
			$tag  = preg_replace_callback(
				'/\s' . $name . '="[^"]*"/',
				static function ( $match ) use ( &$seen ) {
					++$seen;
					return 1 === $seen ? $match[0] : '';
				},
				$tag
			);
		}
		return $tag;
	}

	/* Responsive sources ------------------------------------------------------- */

	/**
	 * The srcset of an image of the media library: the registered sizes of the
	 * attachment that keep its shape, so a phone fetches a file about as wide as
	 * it shows the image instead of the full size. '' when the image is not the
	 * attachment's full size file (an outside address, a file chosen by address)
	 * or the attachment has no other size.
	 *
	 * @param array|int $media A media control value (array with 'id' and 'url') or an attachment ID.
	 * @return string
	 */
	public static function srcset( $media ) {
		$id = self::media_id( $media );
		if ( $id <= 0 ) {
			return '';
		}
		$full = wp_get_attachment_image_src( $id, 'full' );
		$url  = is_array( $media ) ? self::media_url( $media, 'full' ) : '';
		if ( ! $full || ( '' !== $url && self::file_name( $url ) !== self::file_name( $full[0] ) ) ) {
			return '';
		}
		return (string) wp_get_attachment_image_srcset( $id, 'full' );
	}

	/**
	 * The srcset and sizes attributes of an image of the media library
	 * (' srcset="…" sizes="…"', srcset()); '' when it has no srcset.
	 *
	 * @param array|int $media A media control value (array with 'id' and 'url') or an attachment ID.
	 * @param string    $sizes The sizes attribute: how wide the image is shown; '' for WordPress's own
	 *                         (the screen width, up to the image's width).
	 * @return string
	 */
	public static function srcset_attributes( $media, $sizes = '' ) {
		$srcset = self::srcset( $media );
		if ( '' === $srcset ) {
			return '';
		}
		if ( '' === $sizes ) {
			$sizes = (string) wp_get_attachment_image_sizes( self::media_id( $media ), 'full' );
		}
		return ' srcset="' . esc_attr( $srcset ) . '"' . ( '' !== $sizes ? ' sizes="' . esc_attr( $sizes ) . '"' : '' );
	}

	/**
	 * The srcset (and sizes) attributes of a <source> of a <picture>: the
	 * registered sizes of the attachment (srcset_attributes()), else the image
	 * address alone.
	 *
	 * @param array|int|string $media A media control value (array with 'id' and 'url'), an attachment ID or an address.
	 * @param string           $sizes The sizes attribute ('' for WordPress's own).
	 * @return string ' srcset="…"…'.
	 */
	public static function source_srcset( $media, $sizes = '' ) {
		$attributes = is_string( $media ) ? '' : self::srcset_attributes( $media, $sizes );
		return '' !== $attributes ? $attributes : ' srcset="' . esc_url( self::media_url( $media, 'full' ) ) . '"';
	}

	/**
	 * The address attributes of an image (src, srcset, sizes) as data-src,
	 * data-srcset and data-sizes: the image of a hidden slide that its slider
	 * shows later. The browser fetches nothing for it at page open (Chrome
	 * fetches a lazy image of a hidden slide that lies over the screen); the
	 * slider's script gives the names back just before the slide is shown.
	 *
	 * @param string $attributes Attributes as printed (' src="…" srcset="…" sizes="…"').
	 * @return string
	 */
	public static function deferred_attributes( $attributes ) {
		return (string) preg_replace( '/\s(src|srcset|sizes)="/', ' data-$1="', (string) $attributes );
	}

	/* Width and height --------------------------------------------------------- */

	/**
	 * The width and height attributes of an image whose tag a widget prints
	 * itself (' width="…" height="…"'), '' when they are not known. A saved
	 * widget keeps the rest of its markup.
	 *
	 * Inside Elementor's buffer an image with loading="lazy" or
	 * fetchpriority="high" of its own stays without its size: Elementor would add
	 * that attribute a second time to a sized image. Outside it, a content image
	 * keeps one of each (watch()). A tag with fetchpriority="high" of its own takes
	 * the request's high priority (priority_taken()), sized or not.
	 *
	 * @param array|int|string $media   A media control value (array with 'id' and 'url'), an attachment ID or an address; the tag prints this address.
	 * @param string           $size    Image size of the attachment ('full' by default).
	 * @param string           $loading How the tag loads: 'lazy' (it has loading="lazy"), 'high' (it has fetchpriority="high"),
	 *                                  'logo' (never the main image of the page: loading="eager" fetchpriority="auto" come with the size,
	 *                                  so neither WordPress nor Elementor makes it the high-priority image or lazy-loads it) or ''.
	 * @return string
	 */
	public static function size_attributes( $media, $size = 'full', $loading = '' ) {
		if ( 'high' === $loading ) {
			self::priority_taken();
		}
		$found = self::size( $media, $size );
		if ( null === $found ) {
			return '';
		}
		$elementor = self::elementor_module();
		if ( null !== $elementor ) {
			if ( self::in_elementor_buffer( $elementor ) ) {
				if ( 'lazy' === $loading || 'high' === $loading ) {
					return '';
				}
			} else {
				self::watch( self::media_url( $media, $size ) );
			}
		}
		$html = ' width="' . (int) $found[0] . '" height="' . (int) $found[1] . '"';
		if ( 'logo' === $loading ) {
			$html .= ' loading="eager" fetchpriority="auto"';
		}
		return $html;
	}

	/**
	 * The width and height of an image: of an attachment (the size its address
	 * belongs to), else of a file of the site (the uploads folder or the plugin's
	 * own files: a raster image, or an SVG with a width and height of its own).
	 *
	 * @param array|int|string $media A media control value (array with 'id' and 'url'), an attachment ID or an address.
	 * @param string           $size  Image size of the attachment when the address is not given ('full' by default).
	 * @return int[]|null array( width, height ), null when not known.
	 */
	public static function size( $media, $size = 'full' ) {
		$id  = self::media_id( $media );
		$url = is_array( $media ) || is_string( $media ) ? self::media_url( $media, $size ) : '';
		$key = $id . '|' . $url . '|' . $size;
		if ( ! array_key_exists( $key, self::$sizes ) ) {
			$found = $id > 0 ? self::attachment_size( $id, $url, (string) $size ) : null;
			if ( null === $found && '' !== $url ) {
				$found = self::file_size( $url );
			}
			self::$sizes[ $key ] = $found;
		}
		return self::$sizes[ $key ];
	}

	/**
	 * @param int    $id   Attachment ID.
	 * @param string $url  The address printed, '' for the size's own.
	 * @param string $size Image size.
	 * @return int[]|null
	 */
	private static function attachment_size( $id, $url, $size ) {
		$source = wp_get_attachment_image_src( $id, $size );
		if ( $source && ( '' === $url || self::file_name( $source[0] ) === self::file_name( $url ) ) ) {
			return self::pair( $source[1], $source[2] );
		}
		// The address is another size of the attachment: a media control keeps the full size, a widget may print another.
		$meta = wp_get_attachment_metadata( $id );
		if ( '' === $url || ! is_array( $meta ) ) {
			return null;
		}
		$name = self::file_name( $url );
		if ( isset( $meta['file'], $meta['width'], $meta['height'] ) && wp_basename( (string) $meta['file'] ) === $name ) {
			return self::pair( $meta['width'], $meta['height'] );
		}
		$sizes = isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ? $meta['sizes'] : array();
		foreach ( $sizes as $data ) {
			if ( isset( $data['file'], $data['width'], $data['height'] ) && $data['file'] === $name ) {
				return self::pair( $data['width'], $data['height'] );
			}
		}
		return null;
	}

	/**
	 * The size of an image file of the site, read once per request.
	 *
	 * @param string $url Address.
	 * @return int[]|null
	 */
	private static function file_size( $url ) {
		$path = self::local_path( $url );
		if ( '' === $path ) {
			return null;
		}
		if ( 'svg' === strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
			return self::svg_size( $path );
		}
		$info = wp_getimagesize( $path );
		return $info ? self::pair( $info[0], $info[1] ) : null;
	}

	/**
	 * The file of an address in the uploads folder or among the plugin's own
	 * files, '' for any other address or a missing file.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function local_path( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( ! in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::FILE_TYPES, true ) ) {
			return '';
		}
		$bases   = array( ARNSMESU_URL => ARNSMESU_PATH );
		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['error'] ) ) {
			$bases[ trailingslashit( $uploads['baseurl'] ) ] = trailingslashit( $uploads['basedir'] );
		}
		$address = self::without_scheme( strtok( $url, '?#' ) );
		foreach ( $bases as $base_url => $base_path ) {
			$base_url = self::without_scheme( $base_url );
			if ( '' === $base_url || 0 !== strpos( $address, $base_url ) ) {
				continue;
			}
			$relative = rawurldecode( substr( $address, strlen( $base_url ) ) );
			if ( false !== strpos( $relative, '..' ) || false !== strpos( $relative, "\0" ) ) {
				return '';
			}
			$file = $base_path . $relative;
			return is_file( $file ) ? $file : '';
		}
		return '';
	}

	/**
	 * The width and height an SVG file gives itself (in pixels or without a
	 * unit); null when it has none: the browser then has no size of its own for
	 * it, and an <img> keeps none.
	 *
	 * @param string $path File.
	 * @return int[]|null
	 */
	private static function svg_size( $path ) {
		$head = (string) file_get_contents( $path, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Start of a local file of the site.
		if ( ! preg_match( '/<svg\b[^>]*>/i', $head, $tag ) ) {
			return null;
		}
		$found = array();
		foreach ( array( 'width', 'height' ) as $name ) {
			if ( ! preg_match( '/\s' . $name . '\s*=\s*["\']\s*([0-9]*\.?[0-9]+)\s*(?:px)?\s*["\']/i', $tag[0], $match ) ) {
				return null;
			}
			$found[] = (int) round( (float) $match[1] );
		}
		return self::pair( $found[0], $found[1] );
	}

	/* Helpers ------------------------------------------------------------------ */

	/**
	 * @param mixed $width  Width.
	 * @param mixed $height Height.
	 * @return int[]|null
	 */
	private static function pair( $width, $height ) {
		$width  = (int) $width;
		$height = (int) $height;
		return $width > 0 && $height > 0 ? array( $width, $height ) : null;
	}

	/**
	 * @param array|int|string $media Media control value, attachment ID or address.
	 * @return int
	 */
	private static function media_id( $media ) {
		if ( is_array( $media ) ) {
			return isset( $media['id'] ) ? absint( $media['id'] ) : 0;
		}
		return is_int( $media ) ? absint( $media ) : 0;
	}

	/**
	 * The address of a media value: its own, else that of the attachment in the
	 * size asked for.
	 *
	 * @param array|int|string $media Media control value, attachment ID or address.
	 * @param string           $size  Image size.
	 * @return string
	 */
	private static function media_url( $media, $size ) {
		if ( is_string( $media ) ) {
			return $media;
		}
		if ( is_array( $media ) && ! empty( $media['url'] ) && is_string( $media['url'] ) ) {
			return $media['url'];
		}
		$id = self::media_id( $media );
		return $id > 0 ? (string) wp_get_attachment_image_url( $id, $size ) : '';
	}

	/**
	 * @param string $url Address.
	 * @return string The file name of its path.
	 */
	private static function file_name( $url ) {
		return wp_basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
	}

	/**
	 * @param string $url Address.
	 * @return string The address without http: or https:.
	 */
	private static function without_scheme( $url ) {
		return (string) preg_replace( '#^https?:#i', '', (string) $url );
	}
}
