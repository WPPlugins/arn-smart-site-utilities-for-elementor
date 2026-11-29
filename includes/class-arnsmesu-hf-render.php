<?php
/**
 * Header & Footer Builder: turns a layout model into HTML and its CSS.
 *
 * The HTML is plain markup (no page builder runtime). The CSS of a layout is
 * scoped to #arnsmesu-hf-<id>: row heights per device, backgrounds, column widths and
 * the look of each element. Shared rules live in assets/css/arnsmesu-hf.css, the
 * small behaviour script (sticky, panels, search layer) in assets/js/arnsmesu-hf.js.
 *
 * Contact details, social links and the company name come from Global Company
 * Information, so changing the phone number there changes every layout.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_HF_Render {

	/** Breakpoints of the device settings (row heights, "hide on"). */
	const TABLET = 1024;
	const MOBILE = 767;

	/** @var string[] CSS rules collected while the elements are drawn. */
	private static $css = array();

	/** @var string Scope selector of the layout being drawn. */
	private static $scope = '';

	/* Layout ------------------------------------------------------------- */

	/** HTML of a layout. $id makes the CSS scope; the matching CSS comes from css(). */
	public static function html( $id, array $model ) {
		$type     = 'footer' === $model['type'] ? 'footer' : 'header';
		$settings = $model['settings'];
		$classes  = array( 'arnsmesu-hf', 'arnsmesu-hf--' . $type );
		$attrs    = '';
		if ( 'header' === $type ) {
			if ( 'none' !== $settings['sticky'] ) {
				$classes[] = 'arnsmesu-hf--sticky';
				$attrs    .= ' data-arnsmesu-hf-sticky="' . esc_attr( $settings['sticky'] ) . '"';
			}
			if ( ! empty( $settings['transparent'] ) ) {
				$classes[] = 'arnsmesu-hf--transparent';
			}
			if ( ! empty( $settings['aside'] ) ) {
				$classes[] = 'arnsmesu-hf--aside';
			}
		}

		$rows = '';
		foreach ( $model['rows'] as $row ) {
			$rows .= self::row( $row );
		}
		$aside = '';
		if ( 'header' === $type && ! empty( $settings['aside'] ) ) {
			$aside = '<div class="arnsmesu-hf__aside">' . self::elements( isset( $model['aside'] ) ? $model['aside'] : array() ) . '</div>';
		}

		return '<' . $type . ' id="arnsmesu-hf-' . esc_attr( $id ) . '" class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $attrs . '>'
			. $aside
			. '<div class="arnsmesu-hf__rows">' . $rows . '</div>'
			. '</' . $type . '>';
	}

	private static function row( array $row ) {
		$s       = $row['settings'];
		$classes = array( 'arnsmesu-hf__row', 'arnsmesu-hf-r-' . $row['id'] );
		foreach ( $row['hide_on'] as $device ) {
			$classes[] = 'arnsmesu-hf-hide-' . $device;
		}
		$columns = '';
		foreach ( $row['columns'] as $column ) {
			$col_classes = array( 'arnsmesu-hf__col', 'arnsmesu-hf-c-' . $column['id'], 'is-' . $column['settings']['align'] );
			if ( ! empty( $column['settings']['stack'] ) ) {
				$col_classes[] = 'is-stack';
			}
			$columns .= '<div class="' . esc_attr( implode( ' ', $col_classes ) ) . '">' . self::elements( $column['elements'] ) . '</div>';
		}
		return '<div class="' . esc_attr( implode( ' ', $classes ) ) . '"><div class="arnsmesu-hf__inner' . ( 'boxed' === $s['width'] ? ' is-boxed' : '' ) . '">' . $columns . '</div></div>';
	}

	private static function elements( array $elements ) {
		$html = '';
		foreach ( $elements as $element ) {
			$method = 'element_' . $element['type'];
			if ( ! method_exists( __CLASS__, $method ) ) {
				continue;
			}
			$inner = self::$method( $element['settings'], $element['id'] );
			if ( '' === $inner ) {
				continue;
			}
			$classes = array( 'arnsmesu-hf-e', 'arnsmesu-hf-e--' . $element['type'], 'arnsmesu-hf-e-' . $element['id'] );
			foreach ( $element['hide_on'] as $device ) {
				$classes[] = 'arnsmesu-hf-hide-' . $device;
			}
			$html .= '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">' . $inner . '</div>';
		}
		return $html;
	}

	/* CSS ---------------------------------------------------------------- */

	/** The scoped CSS of a layout. Draws the elements once to collect their rules. */
	public static function css( $id, array $model ) {
		self::$scope = '#arnsmesu-hf-' . $id;
		self::$css   = array();
		self::html( $id, $model );

		$s     = $model['settings'];
		$scope = self::$scope;
		$out   = array();
		$out[] = $scope . '{' . self::decl( array( 'background' => $s['bg'], 'color' => $s['text'], '--arnsmesu-hf-hover' => $s['link_hover'], '--arnsmesu-hf-pad' => $s['padding_x'] . 'px', '--arnsmesu-hf-width' => $s['width'] . 'px' ) ) . '}';
		if ( 'header' === $model['type'] ) {
			if ( ! empty( $s['aside'] ) ) {
				$out[] = $scope . '{grid-template-columns:' . (int) $s['aside_width'] . 'px minmax(0,1fr)}';
				$out[] = $scope . ' .arnsmesu-hf__aside{' . self::decl( array( 'background' => $s['aside_bg'] ) ) . ( $s['aside_skew'] ? '--arnsmesu-hf-aside-skew:' . (int) $s['aside_skew'] . 'px;clip-path:var(--arnsmesu-hf-aside-clip);padding-inline-end:' . (int) $s['aside_skew'] . 'px;' : '' ) . '}';
			}
			if ( ! empty( $s['transparent'] ) ) {
				// Clear over the page top; the layout background comes back once the header sticks.
				$out[] = $scope . '{background:transparent}';
				$out[] = $scope . '.is-stuck{' . self::decl( array( 'background' => '' !== $s['scroll_bg'] ? $s['scroll_bg'] : $s['bg'] ) ) . '}';
			}
			$stuck = self::decl( array( 'background' => $s['scroll_bg'], 'color' => $s['scroll_text'] ) );
			if ( '' !== $stuck ) {
				$out[] = $scope . '.is-stuck{' . $stuck . '}';
			}
			if ( ! empty( $s['shadow'] ) ) {
				$out[] = $scope . '.is-stuck{box-shadow:0 6px 24px rgba(15,23,42,.08)}';
			}
		}

		$tablet = array();
		$mobile = array();
		foreach ( $model['rows'] as $row ) {
			$r   = $row['settings'];
			$sel = $scope . ' .arnsmesu-hf-r-' . $row['id'];
			$bg  = '';
			if ( 'solid' === $r['bg_type'] ) {
				$bg = $r['bg'];
			} elseif ( 'gradient' === $r['bg_type'] && '' !== $r['bg'] && '' !== $r['bg2'] ) {
				$bg = 'linear-gradient(' . (int) $r['bg_angle'] . 'deg,' . $r['bg'] . ',' . $r['bg2'] . ')';
			}
			$out[] = $sel . '{' . self::decl(
				array(
					'background'    => $bg,
					'color'         => $r['text'],
					'border-top'    => '' !== $r['border_top'] ? '1px solid ' . $r['border_top'] : '',
					'border-bottom' => '' !== $r['border_bottom'] ? '1px solid ' . $r['border_bottom'] : '',
				)
			) . '}';
			$out[] = $sel . ' .arnsmesu-hf__inner{' . self::decl(
				array(
					'min-height'     => $r['height_desktop'] ? $r['height_desktop'] . 'px' : '',
					'padding-block'  => $r['padding_y'] ? $r['padding_y'] . 'px' : '',
					'gap'            => $r['gap'] . 'px',
				)
			) . '}';
			if ( $r['height_tablet'] ) {
				$tablet[] = $sel . ' .arnsmesu-hf__inner{min-height:' . $r['height_tablet'] . 'px}';
			}
			if ( $r['height_mobile'] ) {
				$mobile[] = $sel . ' .arnsmesu-hf__inner{min-height:' . $r['height_mobile'] . 'px}';
			}
			if ( $r['height_sticky'] && 'header' === $model['type'] ) {
				$out[] = $scope . '.is-stuck .arnsmesu-hf-r-' . $row['id'] . ' .arnsmesu-hf__inner{min-height:' . $r['height_sticky'] . 'px}';
			}
			foreach ( $row['columns'] as $column ) {
				$c     = $column['settings'];
				$flex  = 'auto' === $c['width'] ? '0 0 auto' : ( 'fill' === $c['width'] ? '1 1 0' : '0 1 ' . (int) $c['width'] . '%' );
				$out[] = $scope . ' .arnsmesu-hf-c-' . $column['id'] . '{' . self::decl( array( 'flex' => $flex, 'gap' => $c['gap'] . 'px', 'background' => $c['bg'] ) ) . '}';
			}
		}

		if ( 'footer' === $model['type'] ) {
			// Phones: footer columns stack and take the full width.
			$mobile[] = $scope . ' .arnsmesu-hf__col{flex:1 1 auto}';
		} else {
			// Phones: header columns shrink instead of pushing the row wider than the screen.
			$mobile[] = $scope . ' .arnsmesu-hf__col{flex-shrink:1;min-width:0}';
			if ( ! empty( $s['aside'] ) ) {
				$mobile[] = $scope . '{grid-template-columns:auto minmax(0,1fr)}';
			}
		}

		$collapse = (int) $s['collapse_at'];
		$rules    = implode( '', $out ) . implode( '', self::$css );
		if ( $tablet ) {
			$rules .= '@media (max-width:' . self::TABLET . 'px){' . implode( '', $tablet ) . '}';
		}
		if ( $mobile ) {
			$rules .= '@media (max-width:' . self::MOBILE . 'px){' . implode( '', $mobile ) . '}';
		}
		if ( $collapse ) {
			// Below this width a collapsing menu shows its menu button instead of the links.
			$rules .= '@media (max-width:' . ( $collapse - 1 ) . 'px){' . $scope . ' .arnsmesu-hf-menu.is-collapsing .arnsmesu-hf-menu__list{display:none}' . $scope . ' .arnsmesu-hf-menu.is-collapsing .arnsmesu-hf-menu__toggle{display:inline-flex}}';
		}
		self::$css   = array();
		self::$scope = '';
		return $rules;
	}

	/** Colors used when no theme defines the --vendix-color-* tokens. */
	const TOKEN_FALLBACKS = array(
		'primary'   => '#2563eb',
		'secondary' => '#0f172a',
		'accent'    => '#f59e0b',
		'heading'   => '#111827',
		'text'      => '#1f2937',
		'muted'     => '#6b7280',
		'border'    => '#e5e7eb',
		'bg-light'  => '#f8fafc',
		'bg-dark'   => '#0f172a',
	);

	/** CSS declarations from a property => value list; empty values are left out. */
	private static function decl( array $properties ) {
		$out = '';
		foreach ( $properties as $property => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$value = preg_replace_callback(
				'/var\(--vendix-color-([a-z-]+)\)/',
				static function ( $match ) {
					return isset( self::TOKEN_FALLBACKS[ $match[1] ] ) ? 'var(--vendix-color-' . $match[1] . ',' . self::TOKEN_FALLBACKS[ $match[1] ] . ')' : $match[0];
				},
				(string) $value
			);
			$out .= $property . ':' . $value . ';';
		}
		return $out;
	}

	/** Collect a rule for the element being drawn (only while css() runs). */
	private static function rule( $id, $selector, array $properties ) {
		if ( '' === self::$scope ) {
			return;
		}
		$declarations = self::decl( $properties );
		if ( '' !== $declarations ) {
			self::$css[] = self::$scope . ' .arnsmesu-hf-e-' . $id . ( '' !== $selector ? ' ' . $selector : '' ) . '{' . $declarations . '}';
		}
	}

	/* Company data ------------------------------------------------------- */

	private static function company( $field ) {
		if ( ! class_exists( 'ARNSMESU_Global_Company_Information' ) ) {
			return '';
		}
		$map = array(
			'phone'    => 'company_phone_1',
			'phone2'   => 'company_phone_2',
			'email'    => 'site_email',
			'address'  => 'company_address',
			'whatsapp' => 'company_whatsapp',
			'hours'    => 'company_hours',
			'company'  => 'company_name',
		);
		return isset( $map[ $field ] ) ? ARNSMESU_Global_Company_Information::value( $map[ $field ] ) : '';
	}

	private static function company_link( $field ) {
		if ( ! class_exists( 'ARNSMESU_Global_Company_Information' ) ) {
			return '';
		}
		$map = array(
			'phone'    => 'company_phone_1',
			'phone2'   => 'company_phone_2',
			'email'    => 'site_email',
			'whatsapp' => 'company_whatsapp',
			'address'  => 'company_map',
		);
		return isset( $map[ $field ] ) ? ARNSMESU_Global_Company_Information::field_link( $map[ $field ] ) : '';
	}

	/**
	 * Escaped HTML of a company value. Phone numbers are isolated left to right:
	 * on a right-to-left page "+966 59 802 2523" would otherwise show its digit
	 * groups in reverse order, with the "+" at the end.
	 */
	private static function company_html( $field, $value ) {
		$html = esc_html( $value );
		return in_array( $field, array( 'phone', 'phone2', 'whatsapp' ), true ) ? '<bdi dir="ltr">' . $html . '</bdi>' : $html;
	}

	/** What an empty company field shows: a note for administrators, nothing for visitors. */
	private static function company_missing() {
		return current_user_can( 'manage_options' ) ? '<span class="arnsmesu-hf-empty">' . esc_html__( 'Fill this in ARN Utilities → Company Data.', 'arn-smart-site-utilities-for-elementor' ) . '</span>' : '';
	}

	/**
	 * {phone}, {phone2}, {email}, {address}, {company}, {site}, {year} filled in.
	 * $html is already safe HTML; the values are escaped here. An empty company
	 * field leaves nothing for visitors and a Company Data note for administrators.
	 */
	public static function placeholders( $html ) {
		$company = self::company( 'company' );
		$names   = array(
			'{company}' => '' !== $company ? $company : get_bloginfo( 'name' ),
			'{site}'    => get_bloginfo( 'name' ),
		);
		$html    = (string) $html;
		foreach ( $names as $placeholder => $name ) {
			// A name that ends with a full stop ("Example Ltd.") gets no second one from the end of a sentence ("© 2026 {company}.", VDX-P-231 #4).
			if ( '.' === substr( $name, -1 ) ) {
				$html = (string) preg_replace( '/' . preg_quote( $placeholder, '/' ) . '\.(?=\s|<|$)/', $placeholder, $html );
			}
		}
		$pairs = array(
			'{company}' => esc_html( $names['{company}'] ),
			'{site}'    => esc_html( $names['{site}'] ),
			'{year}'    => esc_html( wp_date( 'Y' ) ),
		);
		foreach ( array( 'phone', 'phone2', 'email', 'address' ) as $field ) {
			$value                       = self::company( $field );
			$pairs[ '{' . $field . '}' ] = '' !== $value ? self::company_html( $field, $value ) : self::company_missing();
		}
		return strtr( $html, $pairs );
	}

	/* Icons -------------------------------------------------------------- */

	/** Line icons (24×24, currentColor). */
	public static function icon( $name ) {
		$paths = array(
			'search'    => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
			'user'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
			'cart'      => '<path d="M3 4h2l2.4 11.2a1.5 1.5 0 0 0 1.5 1.3h8.7a1.5 1.5 0 0 0 1.5-1.2L21 8H6.2"/><circle cx="9.5" cy="20" r="1.3"/><circle cx="17.5" cy="20" r="1.3"/>',
			'bag'       => '<path d="M5 8h14l-1 13H6L5 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
			'heart'     => '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z"/>',
			'menu'      => '<path d="M4 7h16M4 12h16M4 17h16"/>',
			'close'     => '<path d="M6 6l12 12M18 6 6 18"/>',
			'phone'     => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1Z"/>',
			'phone2'    => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1Z"/>',
			'email'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/>',
			'address'   => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/>',
			'pin'       => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/>',
			'send'      => '<path d="M21 3 3 10.5l7 2.5 2.5 7L21 3Z"/><path d="m10 13 4-4"/>',
			'whatsapp'  => '<path d="M4 20l1.3-4A8 8 0 1 1 8.5 19L4 20Z"/><path d="M9 9.5c.5 2.5 2.5 4.5 5 5l1.2-1.2 2 1-.5 1.5c-3.5.5-8.5-4.5-8-8L10.2 7l1 2L9 9.5Z"/>',
			'hours'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'chevron'   => '<path d="m7 10 5 5 5-5"/>',
			'facebook'  => '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8Z"/>',
			'instagram' => '<rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.3" cy="6.7" r=".8"/>',
			'linkedin'  => '<path d="M5 9h3v11H5zM6.5 4.5a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3ZM11 9h3v1.6c.6-1 1.8-1.8 3.4-1.8 2.6 0 3.6 1.7 3.6 4.4V20h-3v-6.2c0-1.4-.4-2.4-1.8-2.4s-2.2 1-2.2 2.4V20h-3V9Z"/>',
			'x'         => '<path d="M4 4l16 16M20 4 4 20"/>',
			'youtube'   => '<rect x="2.5" y="5.5" width="19" height="13" rx="4"/><path d="m10 9 5 3-5 3V9Z"/>',
			'tiktok'    => '<path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.5 2.5 2.5 4.5 5 4.8"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="arnsmesu-hf-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/* Elements ----------------------------------------------------------- */

	private static function element_logo( array $s, $id ) {
		$name  = get_bloginfo( 'name' );
		$image = '';
		if ( 'site' === $s['source'] ) {
			$image = self::logo_image( (int) get_theme_mod( 'custom_logo' ), $s, $name );
		} elseif ( 'company' === $s['source'] ) {
			$logo = class_exists( 'ARNSMESU_Global_Company_Information' ) ? ARNSMESU_Global_Company_Information::value( 'company_logo' ) : '';
			if ( is_numeric( $logo ) ) {
				$image = self::logo_image( (int) $logo, $s, $name );
			} elseif ( '' !== $logo ) {
				// A logo given by its address is drawn from its Media Library file when it is one, with its size.
				$image = self::logo_image( self::upload_attachment( $logo ), $s, $name );
				if ( '' === $image ) {
					$image = '<img class="arnsmesu-hf-logo__img" src="' . esc_url( $logo ) . '" alt="' . esc_attr( $name ) . '" decoding="async">';
				}
			}
		} elseif ( 'custom' === $s['source'] && $s['image'] ) {
			$image = self::logo_image( (int) $s['image'], $s, $name );
		}
		self::rule( $id, '.arnsmesu-hf-logo__img', array( 'height' => $s['height'] . 'px' ) );
		self::rule( $id, '.arnsmesu-hf-logo__text', array( 'color' => $s['color'], 'font-size' => max( 16, (int) round( $s['height'] / 2 ) ) . 'px' ) );
		$inner = '' !== $image ? $image : '<span class="arnsmesu-hf-logo__text">' . esc_html( $name ) . '</span>';
		return '<a class="arnsmesu-hf-logo" href="' . esc_url( home_url( '/' ) ) . '" rel="home">' . $inner . '</a>';
	}

	/**
	 * The logo image of a Media Library file: its real width and height, "sizes"
	 * for the height it is shown at, so the browser takes a fitting file of its
	 * srcset instead of the full one, and no high fetch priority, which the main
	 * image of the page keeps (fetchpriority="auto", VDX-P-230 proposal 2).
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param array  $s             Element settings (height).
	 * @param string $name          Site name (alt text).
	 * @return string
	 */
	private static function logo_image( $attachment_id, array $s, $name ) {
		if ( ! $attachment_id ) {
			return '';
		}
		$attrs = array(
			'class'         => 'arnsmesu-hf-logo__img',
			'alt'           => $name,
			'fetchpriority' => 'auto',
			'decoding'      => 'async',
		);
		$meta  = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
			$attrs['sizes'] = (int) ceil( (int) $s['height'] * (int) $meta['width'] / (int) $meta['height'] ) . 'px';
		}
		return wp_get_attachment_image( $attachment_id, 'full', false, $attrs );
	}

	/**
	 * The Media Library file of an address under this site's uploads, 0 for
	 * another address. Kept in the object cache for an hour (a persistent object
	 * cache spares the query on later page views); no remote request.
	 *
	 * @param string $url Image address.
	 * @return int
	 */
	private static function upload_attachment( $url ) {
		$uploads = wp_get_upload_dir();
		$base    = preg_replace( '#^https?:#i', '', (string) $uploads['baseurl'] ) . '/';
		if ( 0 !== strpos( (string) preg_replace( '#^https?:#i', '', $url ), $base ) ) {
			return 0;
		}
		$key = 'logo_' . md5( $url );
		$id  = wp_cache_get( $key, 'arnsmesu_hf' );
		if ( false === $id ) {
			$id = (int) attachment_url_to_postid( $url );
			wp_cache_set( $key, $id, 'arnsmesu_hf', HOUR_IN_SECONDS );
		}
		return (int) $id;
	}

	/** The menu chosen in the element, or the first menu given to a theme location. */
	private static function menu_id( $menu ) {
		if ( $menu && wp_get_nav_menu_object( (int) $menu ) ) {
			return (int) $menu;
		}
		foreach ( (array) get_nav_menu_locations() as $assigned ) {
			if ( $assigned && wp_get_nav_menu_object( (int) $assigned ) ) {
				return (int) $assigned;
			}
		}
		$menus = wp_get_nav_menus();
		return $menus ? (int) $menus[0]->term_id : 0;
	}

	/**
	 * The theme menu location an element takes its menu from (VDX-D-03), '' when it
	 * takes a chosen menu. Layouts saved before have neither field: a chosen menu.
	 *
	 * @param array $s Element settings.
	 * @return string
	 */
	private static function chosen_location( array $s ) {
		return isset( $s['menu_source'], $s['menu_location'] ) && 'location' === $s['menu_source'] ? (string) $s['menu_location'] : '';
	}

	/**
	 * The menu that WPML or Polylang (or WordPress, on a single-language site) gives a theme
	 * menu location on this request, 0 for none: both plugins filter the locations to the
	 * menus of the request's language.
	 *
	 * @param string $location Theme menu location.
	 * @return int
	 */
	private static function language_menu( $location ) {
		$locations = get_nav_menu_locations();
		$menu      = isset( $locations[ $location ] ) ? (int) $locations[ $location ] : 0;
		return $menu > 0 && wp_get_nav_menu_object( $menu ) ? $menu : 0;
	}

	/**
	 * Where the menu of an element comes from, as wp_nav_menu() arguments: the chosen menu
	 * (menu_id()), or with "Theme menu location" the location itself, so WPML and Polylang give
	 * the menu of the visitor's language (VDX-D-03). A language without a menu in the location
	 * shows the menu saved for it, the default language's, so the header never goes empty.
	 * Empty when there is no menu.
	 *
	 * @param array $s Element settings: menu, and menu_source and menu_location when saved with them.
	 * @return array
	 */
	private static function menu_source( array $s ) {
		$location = self::chosen_location( $s );
		if ( '' === $location ) {
			$menu = self::menu_id( $s['menu'] );
			return $menu ? array( 'menu' => $menu ) : array();
		}
		if ( self::language_menu( $location ) ) {
			return array( 'theme_location' => $location );
		}
		$saved = ARNSMESU_HF::saved_location_menu( $location );
		return $saved ? array(
			'menu'           => $saved,
			'theme_location' => $location,
		) : array();
	}

	/**
	 * A WordPress menu. In the bar ($panel false) the top-level items with a
	 * sub-menu say so (popup_attributes()); the side panel keeps plain nested
	 * lists, which fold open there (arnsmesu-hf.js). $list_id is fixed per
	 * element: without it WordPress counts the menu's earlier copies in the
	 * request (menu-main, menu-main-2).
	 *
	 * @param array $s Element settings (menu_source()).
	 */
	private static function nav( array $s, $class, $list_id, $panel = false ) {
		$source = self::menu_source( $s );
		if ( ! $source ) {
			return '';
		}
		if ( ! $panel ) {
			add_filter( 'nav_menu_link_attributes', array( __CLASS__, 'popup_attributes' ), 10, 4 );
		}
		$html = (string) wp_nav_menu(
			$source + array(
				'menu_id'     => $list_id,
				'container'   => false,
				'menu_class'  => $class,
				'depth'       => 3,
				'fallback_cb' => false,
				'echo'        => false,
			)
		);
		if ( ! $panel ) {
			remove_filter( 'nav_menu_link_attributes', array( __CLASS__, 'popup_attributes' ), 10 );
		}
		return $html;
	}

	/**
	 * The link of a top-level bar item that opens a sub-menu: aria-haspopup, and
	 * aria-expanded kept up to date by arnsmesu-hf.js.
	 *
	 * @param array    $atts  Link attributes.
	 * @param WP_Post  $item  Menu item.
	 * @param stdClass $args  wp_nav_menu() arguments.
	 * @param int      $depth Depth of the item.
	 * @return array
	 */
	public static function popup_attributes( $atts, $item, $args, $depth ) {
		if ( 0 === (int) $depth && in_array( 'menu-item-has-children', (array) $item->classes, true ) ) {
			$atts['aria-haspopup'] = 'true';
			$atts['aria-expanded'] = 'false';
		}
		return $atts;
	}

	/** Side panel opened by a menu button: the menu of the element settings $s, with sub-menus that fold open. */
	private static function panel( $id, array $s, $side ) {
		return '<div class="arnsmesu-hf-panel is-' . esc_attr( $side ) . '" id="arnsmesu-hf-panel-' . esc_attr( $id ) . '" hidden>'
			. '<div class="arnsmesu-hf-panel__box" role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Menu', 'arn-smart-site-utilities-for-elementor' ) . '">'
			. '<button type="button" class="arnsmesu-hf-panel__close" data-arnsmesu-hf-close aria-label="' . esc_attr__( 'Close menu', 'arn-smart-site-utilities-for-elementor' ) . '">' . self::icon( 'close' ) . '</button>'
			. '<nav class="arnsmesu-hf-panel__nav">' . self::nav( $s, 'arnsmesu-hf-panel__list', 'arnsmesu-hf-panel-menu-' . $id, true ) . '</nav>'
			. '</div></div>';
	}

	private static function toggle_button( $id, $class, $label = '' ) {
		return '<button type="button" class="' . esc_attr( $class ) . '" data-arnsmesu-hf-open="arnsmesu-hf-panel-' . esc_attr( $id ) . '" aria-controls="arnsmesu-hf-panel-' . esc_attr( $id ) . '" aria-expanded="false" aria-label="' . esc_attr__( 'Open menu', 'arn-smart-site-utilities-for-elementor' ) . '">'
			. self::icon( 'menu' ) . ( '' !== $label ? '<span>' . esc_html( $label ) . '</span>' : '' ) . '</button>';
	}

	private static function element_menu( array $s, $id ) {
		// The rules come before the menu is known: the saved CSS keeps them for a menu added later.
		self::rule(
			$id,
			'.arnsmesu-hf-menu__list',
			array(
				'font-size'      => $s['size'] . 'px',
				'font-weight'    => $s['weight'],
				'text-transform' => $s['uppercase'] ? 'uppercase' : '',
				'gap'            => $s['gap'] . 'px',
				'color'          => $s['color'],
			)
		);
		self::rule( $id, '.arnsmesu-hf-menu__list > .current-menu-item > a, .arnsmesu-hf-menu__list > .current-menu-ancestor > a', array( 'color' => $s['active_color'] ) );
		self::rule( $id, '.arnsmesu-hf-menu__list .sub-menu', array( 'background' => $s['dropdown_bg'] ) );
		$list = self::nav( $s, 'arnsmesu-hf-menu__list', 'arnsmesu-hf-menu-' . $id );
		if ( '' === $list ) {
			if ( ! current_user_can( 'edit_theme_options' ) ) {
				return '';
			}
			$missing = '' !== self::chosen_location( $s ) ? __( 'Give this location a menu in Appearance → Menus → Manage Locations.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Create a menu in Appearance → Menus.', 'arn-smart-site-utilities-for-elementor' );
			return '<span class="arnsmesu-hf-empty">' . esc_html( $missing ) . '</span>';
		}
		$collapse = ! empty( $s['collapse'] );
		return '<nav class="arnsmesu-hf-menu' . ( $collapse ? ' is-collapsing' : '' ) . '" aria-label="' . esc_attr__( 'Main menu', 'arn-smart-site-utilities-for-elementor' ) . '">'
			. $list
			. ( $collapse ? self::toggle_button( $id, 'arnsmesu-hf-menu__toggle' ) . self::panel( $id, $s, is_rtl() ? 'left' : 'right' ) : '' )
			. '</nav>';
	}

	private static function element_hamburger( array $s, $id ) {
		self::rule( $id, '', array( 'color' => $s['color'] ) );
		return self::toggle_button( $id, 'arnsmesu-hf-burger', $s['label'] ) . self::panel( $id, $s, $s['side'] );
	}

	private static function search_form( array $s, $class ) {
		return '<form role="search" method="get" class="' . esc_attr( $class ) . '" action="' . esc_url( home_url( '/' ) ) . '">'
			. '<input type="search" name="s" value="' . esc_attr( get_search_query() ) . '" placeholder="' . esc_attr( $s['placeholder'] ) . '" aria-label="' . esc_attr__( 'Search', 'arn-smart-site-utilities-for-elementor' ) . '">'
			. ( ! empty( $s['products'] ) && class_exists( 'WooCommerce' ) ? '<input type="hidden" name="post_type" value="product">' : '' )
			. '<button type="submit" aria-label="' . esc_attr__( 'Search', 'arn-smart-site-utilities-for-elementor' ) . '">' . self::icon( 'search' ) . '</button>'
			. '</form>';
	}

	private static function element_search( array $s, $id ) {
		self::rule( $id, '', array( 'color' => $s['color'] ) );
		if ( 'field' === $s['style'] ) {
			self::rule( $id, '.arnsmesu-hf-search', array( 'width' => $s['width'] . 'px', 'border-radius' => $s['radius'] . 'px' ) );
			return self::search_form( $s, 'arnsmesu-hf-search' );
		}
		return '<button type="button" class="arnsmesu-hf-iconbtn" data-arnsmesu-hf-open="arnsmesu-hf-search-' . esc_attr( $id ) . '" aria-controls="arnsmesu-hf-search-' . esc_attr( $id ) . '" aria-expanded="false" aria-label="' . esc_attr__( 'Search', 'arn-smart-site-utilities-for-elementor' ) . '">' . self::icon( 'search' ) . '</button>'
			. '<div class="arnsmesu-hf-searchlayer" id="arnsmesu-hf-search-' . esc_attr( $id ) . '" hidden><div class="arnsmesu-hf-searchlayer__box" role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Search', 'arn-smart-site-utilities-for-elementor' ) . '">'
			. self::search_form( $s, 'arnsmesu-hf-search' )
			. '<button type="button" class="arnsmesu-hf-panel__close" data-arnsmesu-hf-close aria-label="' . esc_attr__( 'Close search', 'arn-smart-site-utilities-for-elementor' ) . '">' . self::icon( 'close' ) . '</button>'
			. '</div></div>';
	}

	private static function element_button( array $s, $id ) {
		$styles = array( 'border-radius' => $s['radius'] . 'px' );
		if ( 'filled' === $s['style'] ) {
			$styles['background'] = $s['color'];
			$styles['border-color'] = $s['color'];
			$styles['color']      = '' !== $s['text_color'] ? $s['text_color'] : '#ffffff';
		} elseif ( 'gradient' === $s['style'] ) {
			$styles['background'] = 'linear-gradient(90deg,' . ( '' !== $s['color'] ? $s['color'] : 'var(--vendix-color-primary)' ) . ',' . ( '' !== $s['color2'] ? $s['color2'] : 'var(--vendix-color-accent)' ) . ')';
			$styles['color']      = '' !== $s['text_color'] ? $s['text_color'] : '#ffffff';
		} else {
			$styles['border-color'] = 'outline' === $s['style'] ? $s['color'] : '';
			$styles['color']        = '' !== $s['text_color'] ? $s['text_color'] : $s['color'];
		}
		self::rule( $id, '.arnsmesu-hf-btn', $styles );
		$target = ! empty( $s['new_tab'] ) ? ' target="_blank" rel="noopener"' : '';
		return '<a class="arnsmesu-hf-btn is-' . esc_attr( $s['style'] ) . '" href="' . esc_url( $s['url'] ) . '"' . $target . '>' . esc_html( $s['text'] ) . '</a>';
	}

	private static function element_text( array $s, $id ) {
		// The rule comes before the text is known: its placeholders may be filled later (Company Data).
		self::rule( $id, '', array( 'font-size' => $s['size'] . 'px', 'font-weight' => $s['weight'], 'text-transform' => $s['uppercase'] ? 'uppercase' : '', 'color' => $s['color'] ) );
		$text = trim( self::placeholders( wp_kses_post( $s['content'] ) ) );
		if ( '' === $text ) {
			return '';
		}
		return '<div class="arnsmesu-hf-text">' . nl2br( $text ) . '</div>';
	}

	private static function element_contact( array $s, $id ) {
		// The rules come before the company data is known: the saved CSS keeps them for a value added later.
		self::rule( $id, '.arnsmesu-hf-contact__icon', array( 'color' => $s['icon_color'] ) );
		self::rule( $id, '.arnsmesu-hf-contact__icon.is-circle', array( 'border-color' => $s['icon_color'] ) );
		self::rule( $id, '', array( 'color' => $s['color'] ) );
		$value = self::company( $s['field'] );
		if ( '' === $value ) {
			return self::company_missing();
		}
		$link       = self::company_link( $s['field'] );
		$value_html = self::company_html( $s['field'], $value );
		$value_html = '' !== $link ? '<a href="' . esc_url( $link ) . '">' . $value_html . '</a>' : $value_html;
		$icon       = 'none' !== $s['icon_style'] ? '<span class="arnsmesu-hf-contact__icon is-' . esc_attr( $s['icon_style'] ) . '">' . self::icon( $s['field'] ) . '</span>' : '';
		$title      = '' !== $s['title'] ? '<strong class="arnsmesu-hf-contact__title">' . esc_html( $s['title'] ) . '</strong>' : '';
		return '<div class="arnsmesu-hf-contact">' . $icon . '<span class="arnsmesu-hf-contact__text">' . $title . '<span class="arnsmesu-hf-contact__value">' . $value_html . '</span></span></div>';
	}

	private static function element_social( array $s, $id ) {
		$names = array(
			'facebook'  => 'Facebook',
			'instagram' => 'Instagram',
			'linkedin'  => 'LinkedIn',
			'x'         => 'X',
			'youtube'   => 'YouTube',
			'tiktok'    => 'TikTok',
		);
		// The rules come before the links are known: the saved CSS keeps them for a link added later.
		self::rule( $id, '.arnsmesu-hf-icon', array( 'width' => $s['size'] . 'px', 'height' => $s['size'] . 'px' ) );
		self::rule( $id, '', array( 'color' => $s['color'] ) );
		$items = '';
		foreach ( array_map( 'trim', explode( ',', strtolower( $s['networks'] ) ) ) as $network ) {
			if ( ! isset( $names[ $network ] ) || ! class_exists( 'ARNSMESU_Global_Company_Information' ) ) {
				continue;
			}
			$url = ARNSMESU_Global_Company_Information::link( $network );
			if ( '' === $url ) {
				continue;
			}
			$items .= '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( $names[ $network ] ) . '">' . self::icon( $network ) . ( 'pill' === $s['style'] ? '<span>' . esc_html( $names[ $network ] ) . '</span>' : '' ) . '</a>';
		}
		if ( '' === $items ) {
			return current_user_can( 'manage_options' ) ? '<span class="arnsmesu-hf-empty">' . esc_html__( 'Add social links in ARN Utilities → Company Data.', 'arn-smart-site-utilities-for-elementor' ) . '</span>' : '';
		}
		return '<div class="arnsmesu-hf-social is-' . esc_attr( $s['style'] ) . '">' . $items . '</div>';
	}

	/**
	 * Languages from WPML or Polylang when active, otherwise the element's own list. Each:
	 * code (as printed: the plugin's code in capitals, or the listed label), url, active,
	 * name (the native name; the label in the element's own list), flag (the plugin's flag
	 * image, '' in the element's own list) and lang (the language code for the lang
	 * attribute, '' when unknown).
	 *
	 * @return array[]
	 */
	private static function languages( array $s ) {
		$out = array();
		if ( function_exists( 'pll_the_languages' ) ) {
			foreach ( (array) pll_the_languages( array( 'raw' => 1 ) ) as $language ) {
				$out[] = self::plugin_language(
					(string) $language['slug'],
					(string) $language['url'],
					! empty( $language['current_lang'] ),
					isset( $language['name'] ) ? (string) $language['name'] : '',
					isset( $language['flag'] ) ? (string) $language['flag'] : ''
				);
			}
			return $out;
		}
		if ( has_filter( 'wpml_active_languages' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $language ) {
				$out[] = self::plugin_language(
					(string) $language['language_code'],
					(string) $language['url'],
					! empty( $language['active'] ),
					isset( $language['native_name'] ) ? (string) $language['native_name'] : '',
					isset( $language['country_flag_url'] ) ? (string) $language['country_flag_url'] : ''
				);
			}
			return $out;
		}
		$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Path only, compared below.
		$best = -1;
		foreach ( preg_split( '/\r\n|\r|\n/', $s['items'] ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( '' === $parts[0] ) {
				continue;
			}
			$url   = isset( $parts[1] ) && '' !== $parts[1] ? $parts[1] : '/';
			$out[] = array(
				'code'   => $parts[0],
				'url'    => $url,
				'active' => false,
				'name'   => $parts[0],
				'flag'   => '',
				'lang'   => '',
			);
			// The longest language path the current page starts with is the active one.
			$lang_path = (string) wp_parse_url( $url, PHP_URL_PATH );
			if ( '' !== $lang_path && 0 === strpos( (string) $path, $lang_path ) && strlen( $lang_path ) > $best ) {
				$best = strlen( $lang_path );
				foreach ( $out as $index => $item ) {
					$out[ $index ]['active'] = false;
				}
				$out[ count( $out ) - 1 ]['active'] = true;
			}
		}
		return $out;
	}

	/**
	 * A language of WPML or Polylang for the switch (languages()).
	 *
	 * @param string $code   The plugin's language code (en, pt-br).
	 * @param string $url    Address of the page in that language.
	 * @param bool   $active Whether it is the language of the page.
	 * @param string $name   Native name, '' when the plugin gives none.
	 * @param string $flag   Address of the plugin's flag image, '' when none.
	 * @return array
	 */
	private static function plugin_language( $code, $url, $active, $name, $flag ) {
		return array(
			'code'   => strtoupper( $code ),
			'url'    => $url,
			'active' => $active,
			'name'   => '' !== $name ? $name : strtoupper( $code ),
			'flag'   => $flag,
			'lang'   => preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/i', $code ) ? strtolower( $code ) : '',
		);
	}

	/**
	 * The address of a flag of WPML or Polylang for an image: the plugin's own flag file on the
	 * site (http, https or a path) or an image inside a data: address (Polylang's built-in
	 * flags); '' for any other scheme. Escaped for an attribute.
	 *
	 * @param string $url Flag address from the plugin.
	 * @return string
	 */
	private static function flag_url( $url ) {
		$url = trim( (string) $url );
		if ( 0 === stripos( $url, 'data:' ) ) {
			return 0 === stripos( $url, 'data:image/' ) ? esc_url( $url, array( 'data' ) ) : '';
		}
		return esc_url( $url, array( 'http', 'https' ) );
	}

	/**
	 * The language switch; "Labels" other than codes are drawn by language_link() (VDX-D-03).
	 * Layouts saved before "Labels" print codes.
	 */
	private static function element_language( array $s, $id ) {
		// The rule comes before the languages are known: the saved CSS keeps it for a language plugin set up later.
		self::rule( $id, '.is-active', array( 'background' => 'pill' === $s['style'] ? $s['color'] : '', 'color' => 'pill' === $s['style'] ? '#ffffff' : $s['color'] ) );
		$labels = isset( $s['labels'] ) ? $s['labels'] : 'codes';
		$items  = '';
		foreach ( self::languages( $s ) as $language ) {
			if ( 'codes' === $labels ) {
				$items .= '<a href="' . esc_url( $language['url'] ) . '"' . ( $language['active'] ? ' class="is-active" aria-current="true"' : '' ) . '>' . esc_html( $language['code'] ) . '</a>';
			} else {
				$items .= self::language_link( $language, $labels );
			}
		}
		if ( '' === $items ) {
			return '';
		}
		$classes = 'arnsmesu-hf-lang is-' . $s['style'] . ( 'codes' === $labels ? '' : ' is-' . $labels );
		return '<div class="' . esc_attr( $classes ) . '">' . $items . '</div>';
	}

	/**
	 * A language of the switch with a label other than its code: its native name, its flag and
	 * name, or its flag only (named with the native name, which also shows on hover). The code
	 * follows a name for phones, where arnsmesu-hf.css shows it instead of the name; flags stay.
	 * A language without a usable flag has no image, and with "Flags only" shows its code.
	 *
	 * @param array  $language A language of languages().
	 * @param string $labels   names, flags-names or flags.
	 * @return string
	 */
	private static function language_link( array $language, $labels ) {
		$flag = 'names' === $labels ? '' : self::flag_url( $language['flag'] );
		if ( 'flags' === $labels ) {
			$inner = '' !== $flag ? '<img class="arnsmesu-hf-lang__flag" src="' . $flag . '" width="18" height="12" alt="' . esc_attr( $language['name'] ) . '">' : esc_html( $language['code'] );
		} else {
			$inner = ( '' !== $flag ? '<img class="arnsmesu-hf-lang__flag" src="' . $flag . '" width="18" height="12" alt="">' : '' )
				. '<span class="arnsmesu-hf-lang__name" dir="auto">' . esc_html( $language['name'] ) . '</span>'
				. '<span class="arnsmesu-hf-lang__code">' . esc_html( $language['code'] ) . '</span>';
		}
		$attributes = ' class="arnsmesu-hf-lang__item' . ( $language['active'] ? ' is-active' : '' ) . '"';
		if ( $language['active'] ) {
			$attributes .= ' aria-current="true"';
		}
		if ( '' !== $language['lang'] ) {
			$attributes .= ' lang="' . esc_attr( $language['lang'] ) . '" hreflang="' . esc_attr( $language['lang'] ) . '"';
		}
		if ( 'flags' === $labels ) {
			$attributes .= ' title="' . esc_attr( $language['name'] ) . '"';
		}
		return '<a href="' . esc_url( $language['url'] ) . '"' . $attributes . '>' . $inner . '</a>';
	}

	private static function element_location( array $s, $id ) {
		if ( '' === trim( $s['text'] ) ) {
			return '';
		}
		$inner = ( 'none' !== $s['icon'] ? self::icon( $s['icon'] ) : '' ) . '<span' . ( $s['uppercase'] ? ' class="is-upper"' : '' ) . '>' . esc_html( $s['text'] ) . '</span>';
		return '' !== $s['url'] ? '<a class="arnsmesu-hf-location" href="' . esc_url( $s['url'] ) . '">' . $inner . '</a>' : '<span class="arnsmesu-hf-location">' . $inner . '</span>';
	}

	private static function icon_link( $url, $icon, $label, $style, $badge = '' ) {
		return '<a class="arnsmesu-hf-iconbtn is-' . esc_attr( $style ) . '" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '">' . self::icon( $icon ) . $badge . '</a>';
	}

	private static function element_account( array $s, $id ) {
		self::rule( $id, '', array( 'color' => $s['color'] ) );
		$url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : ( is_user_logged_in() ? admin_url( 'profile.php' ) : wp_login_url() );
		return self::icon_link( $url, 'user', __( 'My account', 'arn-smart-site-utilities-for-elementor' ), $s['style'] );
	}

	private static function element_cart( array $s, $id ) {
		// The rule comes before WooCommerce is checked: the saved CSS keeps it for a store set up later.
		self::rule( $id, '', array( 'color' => $s['color'] ) );
		if ( ! function_exists( 'wc_get_cart_url' ) ) {
			return '';
		}
		$count = ( ! empty( $s['count'] ) && function_exists( 'WC' ) && WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0;
		$badge = ! empty( $s['count'] ) ? '<span class="arnsmesu-hf-badge arnsmesu-hf-cart-count"' . ( $count ? '' : ' hidden' ) . '>' . $count . '</span>' : '';
		// The cart count script brings the count up to date, also on a page served from a page cache, without
		// WooCommerce's cart fragments script, jQuery and the mini cart styles (4.0.0). Where WooCommerce sends
		// its fragments the count follows them too (ARNSMESU_HF_Front::cart_fragment()).
		if ( '' !== $badge && '' === self::$scope ) {
			ARNSMESU_HF_Front::enqueue_cart_count();
		}
		return self::icon_link( wc_get_cart_url(), $s['icon'], __( 'Cart', 'arn-smart-site-utilities-for-elementor' ), $s['style'], $badge );
	}

	private static function element_wishlist( array $s, $id ) {
		if ( '' === $s['url'] ) {
			return '';
		}
		self::rule( $id, '', array( 'color' => $s['color'] ) );
		return self::icon_link( $s['url'], 'heart', __( 'Wishlist', 'arn-smart-site-utilities-for-elementor' ), $s['style'] );
	}

	/**
	 * Links of a menu (top level) or of the element's own list. A theme menu
	 * location gives the menu of the visitor's language, else the default
	 * language's (menu_source()).
	 */
	private static function link_items( array $s ) {
		$items    = array();
		$location = self::chosen_location( $s );
		if ( '' !== $location ) {
			$menu = self::language_menu( $location );
			$menu = $menu ? $menu : ARNSMESU_HF::saved_location_menu( $location );
		} else {
			$menu = (int) $s['menu'];
		}
		if ( $menu && wp_get_nav_menu_object( $menu ) ) {
			foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
				if ( empty( $item->menu_item_parent ) ) {
					$items[] = array( $item->title, $item->url );
				}
			}
			return $items;
		}
		foreach ( preg_split( '/\r\n|\r|\n/', $s['items'] ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			if ( '' !== $parts[0] ) {
				$items[] = array( $parts[0], isset( $parts[1] ) && '' !== $parts[1] ? $parts[1] : '#' );
			}
		}
		return $items;
	}

	private static function element_links( array $s, $id ) {
		// The rules come before the links are known: the saved CSS keeps them for a menu added later.
		self::rule( $id, '.arnsmesu-hf-links__title', array( 'font-size' => $s['title_size'] . 'px', 'color' => $s['title_color'] ) );
		self::rule( $id, '.arnsmesu-hf-links__list', array( 'font-size' => $s['size'] . 'px', 'gap' => $s['gap'] . 'px', 'color' => $s['color'] ) );
		$list = '';
		foreach ( self::link_items( $s ) as $item ) {
			$list .= '<li><a href="' . esc_url( $item[1] ) . '">' . esc_html( $item[0] ) . '</a></li>';
		}
		if ( '' === $list && '' === $s['title'] ) {
			return '';
		}
		return '<div class="arnsmesu-hf-links' . ( $s['inline'] ? ' is-inline' : '' ) . '">'
			. ( '' !== $s['title'] ? '<p class="arnsmesu-hf-links__title">' . esc_html( $s['title'] ) . '</p>' : '' )
			. ( '' !== $list ? '<ul class="arnsmesu-hf-links__list">' . $list . '</ul>' : '' )
			. '</div>';
	}

	private static function element_copyright( array $s, $id ) {
		self::rule( $id, '', array( 'font-size' => $s['size'] . 'px', 'color' => $s['color'] ) );
		return '<p class="arnsmesu-hf-copyright">' . self::placeholders( esc_html( $s['content'] ) ) . '</p>';
	}

	private static function element_image( array $s, $id ) {
		if ( ! $s['image'] ) {
			return '';
		}
		self::rule( $id, 'img', array( 'width' => $s['width'] . 'px' ) );
		$image = wp_get_attachment_image( (int) $s['image'], 'full', false, array( 'class' => 'arnsmesu-hf-image' ) );
		return '' !== $s['url'] ? '<a href="' . esc_url( $s['url'] ) . '">' . $image . '</a>' : $image;
	}

	private static function element_html( array $s, $id ) {
		// Checked when it was saved: raw HTML only from users who may post it.
		return (string) $s['content'];
	}

	private static function element_spacer( array $s, $id ) {
		self::rule( $id, '', array( 'flex' => '0 0 ' . $s['size'] . 'px', 'width' => $s['size'] . 'px', 'height' => $s['size'] . 'px' ) );
		return '<span class="arnsmesu-hf-spacer" aria-hidden="true"></span>';
	}

	private static function element_divider( array $s, $id ) {
		$length = $s['length'] ? $s['length'] . 'px' : '100%';
		self::rule( $id, '.arnsmesu-hf-divider', 'vertical' === $s['direction'] ? array( 'width' => '1px', 'height' => $length, 'background' => $s['color'] ) : array( 'height' => '1px', 'width' => $length, 'background' => $s['color'] ) );
		return '<span class="arnsmesu-hf-divider" aria-hidden="true"></span>';
	}
}
