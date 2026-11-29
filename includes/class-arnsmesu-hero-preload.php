<?php
/**
 * The first image of an ARN Hero Slider that opens an Elementor page: the
 * largest element of the first screen (LCP).
 *
 * Before the head is printed (template_redirect) the image takes the request's
 * high priority (ARNSMESU_Image_Loading::claim_priority()) and the head preloads
 * it for each device: the slide's mobile image for phones and its desktop image
 * for larger screens, each with the media query of the slider's <source>, so a
 * device fetches only the image it shows; an image of the media library comes
 * with the srcset and sizes the slider prints, so the preloaded file is the one
 * the slider uses. The slider then prints that image with fetchpriority="high"
 * (claimed()).
 *
 * Only a slider that is the first widget of the page's Elementor content, with a
 * first slide image chosen in the panel (not a dynamic tag), is preloaded; any
 * other page is left as it is.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Hero_Preload {

	/** Widget name of ARN Hero Slider. */
	const WIDGET = 'arnsmesu-hero-slider';

	/** Screens of the slide's mobile image: the media query of the slider's <source>. */
	const PHONE_MEDIA = '(max-width:767px)';

	/** Screens of the slide's desktop image: all the others. */
	const LARGER_MEDIA = '(min-width:768px)';

	/** The sizes attribute of a slide image whose shape is not known: the slider covers the width of the screen. */
	const IMAGE_SIZES = '100vw';

	/**
	 * The slider's Minimum height control: device => array( control ID, default size, default unit ).
	 * A device whose saved value is empty takes the one of the larger screens, as the page CSS does.
	 */
	const HEIGHTS = array(
		'desktop' => array( 'height', 100, 'vh' ),
		'tablet'  => array( 'height_tablet', 80, 'vh' ),
		'mobile'  => array( 'height_mobile', 640, 'px' ),
	);

	/** @var string Element ID of the slider whose first image took the request's high priority, '' for none. */
	private static $element = '';

	/** @var array[] The preload resources of that image (wp_preload_resources). */
	private static $resources = array();

	/** Forget the slider of the current request (tests run several requests in one process). */
	public static function reset() {
		self::$element   = '';
		self::$resources = array();
	}

	/**
	 * template_redirect (30): the first image of a Hero Slider that opens the page
	 * takes the high priority and its preload.
	 */
	public static function prepare() {
		if ( ! did_action( 'elementor/loaded' ) || ! is_singular() || is_preview() || self::in_editor_preview() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( ! $post_id || post_password_required( $post_id ) || 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return;
		}
		$data     = get_post_meta( $post_id, '_elementor_data', true );
		$elements = is_string( $data ) ? json_decode( $data, true ) : $data;
		$widget   = self::first_widget( is_array( $elements ) ? $elements : array() );
		if ( null === $widget || self::WIDGET !== $widget['widgetType'] || empty( $widget['id'] ) ) {
			return;
		}
		$resources = self::resources( isset( $widget['settings'] ) && is_array( $widget['settings'] ) ? $widget['settings'] : array() );
		if ( ! $resources || ! ARNSMESU_Image_Loading::claim_priority() ) {
			return;
		}
		self::$element   = (string) $widget['id'];
		self::$resources = $resources;
		add_filter( 'wp_preload_resources', array( __CLASS__, 'preload' ) );
	}

	/**
	 * Whether the first image of this slider took the request's high priority
	 * before the head (it prints fetchpriority="high" without asking again).
	 *
	 * @param string $element_id Elementor element ID of the slider.
	 * @return bool
	 */
	public static function claimed( $element_id ) {
		return '' !== self::$element && self::$element === (string) $element_id;
	}

	/**
	 * The sizes attribute of a slide image: how wide the slider shows it on
	 * phones, tablets and larger screens. The slider covers the screen width and
	 * fills its minimum height with the image (cover), so on a screen narrower
	 * than that height times the image's shape the image is shown wider than the
	 * screen: max(100vw, height × shape). The <source> and the <img> of a slide
	 * and the preload of the first one print the same value, so the file a screen
	 * preloads is the one it shows.
	 *
	 * @param array            $settings Slider settings (saved or for display).
	 * @param array|int|string $media    Media value of the image.
	 * @return string
	 */
	public static function image_sizes( array $settings, $media ) {
		$size = ARNSMESU_Image_Loading::size( $media );
		if ( null === $size ) {
			return self::IMAGE_SIZES;
		}
		$shape  = $size[0] / $size[1];
		$widths = array();
		$height = null;
		foreach ( self::HEIGHTS as $device => $control ) {
			$height            = self::height( $settings, $control, $height );
			$widths[ $device ] = 'max(100vw, ' . round( $height[0] * $shape, 2 ) . $height[1] . ')';
		}
		return '(max-width:767px) ' . $widths['mobile'] . ', (max-width:1024px) ' . $widths['tablet'] . ', ' . $widths['desktop'];
	}

	/**
	 * The minimum height of the slider on a device: its saved value, the default
	 * of the control when none is saved, the larger screen's when it was emptied.
	 *
	 * @param array      $settings Slider settings.
	 * @param array      $control  array( control ID, default size, default unit ) (HEIGHTS).
	 * @param array|null $larger   Height of the larger screens, null for the desktop.
	 * @return array array( size, 'px' | 'vh' )
	 */
	private static function height( array $settings, array $control, $larger ) {
		if ( ! isset( $settings[ $control[0] ] ) || ! is_array( $settings[ $control[0] ] ) ) {
			return array( (float) $control[1], $control[2] );
		}
		$value = $settings[ $control[0] ];
		$size  = isset( $value['size'] ) && is_numeric( $value['size'] ) ? (float) $value['size'] : 0.0;
		if ( $size <= 0 ) {
			return null !== $larger ? $larger : array( (float) $control[1], $control[2] );
		}
		$unit = isset( $value['unit'] ) && 'px' === $value['unit'] ? 'px' : 'vh';
		return array( $size, $unit );
	}

	/**
	 * wp_preload_resources: the first image of the slider, for each device.
	 *
	 * @param array $resources Preload resources.
	 * @return array
	 */
	public static function preload( $resources ) {
		$resources = is_array( $resources ) ? $resources : array();
		return array_merge( $resources, self::$resources );
	}

	/**
	 * The first widget of Elementor content (in the order the page prints it),
	 * null when there is none.
	 *
	 * @param array $elements Elementor elements.
	 * @return array|null
	 */
	private static function first_widget( array $elements ) {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( ! empty( $element['widgetType'] ) ) {
				return $element;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$found = self::first_widget( $element['elements'] );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * The preload resources of the first slide image: one for phones and one for
	 * larger screens, or one for all screens when the slide has no mobile image
	 * of its own. None for a dynamic image or a slide without an image.
	 *
	 * @param array $settings Saved slider settings.
	 * @return array[]
	 */
	private static function resources( array $settings ) {
		$slides = isset( $settings['slides'] ) && is_array( $settings['slides'] ) ? array_values( $settings['slides'] ) : array();
		$slide  = isset( $slides[0] ) && is_array( $slides[0] ) ? $slides[0] : array();
		if ( ! empty( $slide['__dynamic__'] ) ) {
			return array();
		}
		$desktop = self::image( $slide, 'desktop_image' );
		if ( null === $desktop ) {
			return array();
		}
		$mobile = self::image( $slide, 'mobile_image' );
		if ( null === $mobile || $mobile['url'] === $desktop['url'] ) {
			return array( self::resource( $settings, $desktop, '' ) );
		}
		return array(
			self::resource( $settings, $mobile, self::PHONE_MEDIA ),
			self::resource( $settings, $desktop, self::LARGER_MEDIA ),
		);
	}

	/**
	 * @param array  $slide Saved slide.
	 * @param string $key   Image control ID.
	 * @return array|null The media value of the image the slider prints, null for none.
	 */
	private static function image( array $slide, $key ) {
		return isset( $slide[ $key ]['url'] ) && is_string( $slide[ $key ]['url'] ) && '' !== $slide[ $key ]['url'] ? $slide[ $key ] : null;
	}

	/**
	 * @param array  $settings Saved slider settings.
	 * @param array  $image    Media value of the image.
	 * @param string $media    Media query, '' for all screens.
	 * @return array A preload resource of high priority, with the srcset and sizes the slider prints.
	 */
	private static function resource( array $settings, array $image, $media ) {
		$resource = array(
			'href'          => $image['url'],
			'as'            => 'image',
			'fetchpriority' => 'high',
		);
		$srcset = ARNSMESU_Image_Loading::srcset( $image );
		if ( '' !== $srcset ) {
			$resource['imagesrcset'] = $srcset;
			$resource['imagesizes']  = self::image_sizes( $settings, $image );
		}
		if ( '' !== $media ) {
			$resource['media'] = $media;
		}
		return $resource;
	}

	/** Whether this request is Elementor's editor preview (the slider is edited, not visited). */
	private static function in_editor_preview() {
		return class_exists( '\\Elementor\\Plugin', false )
			&& isset( \Elementor\Plugin::$instance->preview )
			&& \Elementor\Plugin::$instance->preview->is_preview_mode();
	}
}
