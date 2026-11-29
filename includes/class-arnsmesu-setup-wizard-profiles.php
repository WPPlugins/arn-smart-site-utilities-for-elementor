<?php
/**
 * Setup wizard: the site profiles and their lists.
 *
 * The site types, their sub-options (variants) and levels come from the registry
 * (ARNSMESU_Setup_Wizard_Types, data files in includes/setup-types); this class
 * answers the wizard's questions about them: the features a choice lists and
 * turns on (the feature catalog is here), the colors and font pairs of the Look
 * step, the plugins a type needs and the sample pages. Every text the wizard
 * shows for them is translatable.
 *
 * The Simple level of each site type is set up here. The Advanced levels (and
 * Choose myself of a store) are ARN Smart Vendix's: the site type step shows
 * them marked "Pro", and they cannot be chosen.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard_Profiles {

	/** Colors of the Look step: id => primary, accent (the same as in ARN Smart Vendix). */
	const PALETTES = array(
		'vendix'   => array( '#d71920', '#d8b25b' ),
		'ocean'    => array( '#1f5eff', '#ffb020' ),
		'teal'     => array( '#0f766e', '#f59e0b' ),
		'violet'   => array( '#7c3aed', '#f472b6' ),
		'graphite' => array( '#111827', '#22c55e' ),
		'earth'    => array( '#b45309', '#1e3a8a' ),
	);

	/** Font pairs of the Look step: id => heading family, body family ('' is the system font stack). */
	const FONTS = array(
		'system'   => array( '', '' ),
		'inter'    => array( 'Inter', 'Inter' ),
		'playfair' => array( 'Playfair Display', 'Source Sans 3' ),
		'poppins'  => array( 'Poppins', 'Open Sans' ),
	);

	/** Social networks of the company step, as Company Data names them (global_social_<network>). */
	const SOCIAL = array( 'facebook', 'instagram', 'linkedin', 'x', 'youtube', 'tiktok' );

	/**
	 * Design System colors a demo's own design gives besides its primary and accent
	 * (the "design_tokens" of its look, 10-01). The two link colors may be empty:
	 * links then take the primary color.
	 */
	const DEMO_TOKENS = array(
		'design_color_secondary',
		'design_color_heading',
		'design_color_text',
		'design_color_link',
		'design_color_link_hover',
		'design_color_muted',
		'design_color_border',
		'design_color_bg_light',
		'design_color_bg_dark',
	);

	/** Product identifier fields the "Product identifiers" feature turns on (they have a Product schema property). */
	const IDENTIFIERS = array( 'gtin', 'mpn', 'manufacturer' );

	/** Address of ARN Smart Vendix, named once on the site type step. */
	const PRO_URL = 'https://arnsmart.com/vendix/';

	/**
	 * Site types with their levels and variants (ARNSMESU_Setup_Wizard_Types::all()).
	 * A level with "pro" is ARN Smart Vendix's: it is shown and cannot be chosen.
	 *
	 * @return array<string,array> Each with label, desc, icon, levels (label, summary, pro, …), variants, …
	 */
	public static function types() {
		return ARNSMESU_Setup_Wizard_Types::all();
	}

	/**
	 * The levels of a site type this plugin sets up (not the "pro" ones).
	 *
	 * @param string $type Site type.
	 * @return string[]
	 */
	public static function free_levels( $type ) {
		return ARNSMESU_Setup_Wizard_Types::free_levels( $type );
	}

	/**
	 * The site type to start the site type step with: the type of the Vendix
	 * theme's site type when the theme is active (the type of that ID, otherwise
	 * the first type mapped onto it), 'business' otherwise. Only a type with a
	 * level this plugin sets up.
	 *
	 * @return string
	 */
	public static function suggested_type() {
		if ( 'vendix' === get_template() ) {
			$theme_type = (string) get_theme_mod( 'vendix_site_type', '' );
			if ( self::free_levels( $theme_type ) ) {
				return $theme_type;
			}
			foreach ( self::types() as $id => $type ) {
				if ( $theme_type === $type['theme_type'] && self::free_levels( $id ) ) {
					return (string) $id;
				}
			}
		}
		return 'business';
	}

	/**
	 * Features listed for a site type, level and variant, in the catalog's order:
	 * label, desc, group (shop or site), kind (a switch, or a choice of its own: the
	 * store type), on (the profile's choice), requires (plugin slugs the feature
	 * works only with) and modules when the feature has them. The level lists the
	 * features it turns on and those it offers off; a level of Vendix Pro lists none.
	 *
	 * @param string $type    Site type.
	 * @param string $level   Level.
	 * @param string $variant Variant ('' for the type itself).
	 * @return array<string,array{label:string,desc:string,group:string,kind:string,on:int,requires:string[]}>
	 */
	public static function features( $type, $level, $variant = '' ) {
		$definition = ARNSMESU_Setup_Wizard_Types::definition( $type, $variant );
		if ( ! $definition || ! in_array( $level, ARNSMESU_Setup_Wizard_Types::free_levels( $type ), true ) ) {
			return array();
		}
		$level   = $definition['levels'][ $level ];
		$catalog = self::catalog();
		foreach ( $definition['catalog'] as $id => $feature ) {
			$catalog[ $id ] = array_merge( array( 'kind' => 'switch' ), $feature );
		}
		$listed = array_merge( $level['features'], $level['offer'] );
		$list   = array();
		foreach ( $catalog as $id => $feature ) {
			if ( in_array( $id, $listed, true ) ) {
				$list[ $id ]       = $feature;
				$list[ $id ]['on'] = in_array( $id, $level['features'], true ) ? 1 : 0;
			}
		}
		return $list;
	}

	/**
	 * Every feature the wizard knows (features() adds whether the profile turns it
	 * on; a site type may add its own, ARNSMESU_Setup_Wizard_Types, with 'modules':
	 * the settings Apply writes for it, scope => key => value, through the settings
	 * sanitizer).
	 *
	 * @return array<string,array{group:string,kind:string,requires:string[],label:string,desc:string}>
	 */
	private static function catalog() {
		$woo = array( 'woocommerce' );
		return array(
			'store_type'          => array(
				'group'    => 'shop',
				'kind'     => 'choice',
				'requires' => $woo,
				'label'    => __( 'What do you sell?', 'arn-smart-site-utilities-for-elementor' ),
				'desc'     => __( 'Physical products hide the virtual and downloadable options; new digital products start as virtual and downloadable. Both changes nothing.', 'arn-smart-site-utilities-for-elementor' ),
			),
			'product_identifiers' => array(
				'group'    => 'shop',
				'kind'     => 'switch',
				'requires' => $woo,
				'label'    => __( 'Product identifiers', 'arn-smart-site-utilities-for-elementor' ),
				'desc'     => __( 'Barcode (GTIN), MPN and manufacturer fields on products, added to their structured data.', 'arn-smart-site-utilities-for-elementor' ),
			),
			'newspaper'           => array(
				'group'    => 'site',
				'kind'     => 'switch',
				'requires' => array(),
				'label'    => __( 'News widgets', 'arn-smart-site-utilities-for-elementor' ),
				'desc'     => __( 'News blocks, a breaking news ticker and a news header in Elementor.', 'arn-smart-site-utilities-for-elementor' ),
			),
			'seo'                 => array(
				'group'    => 'site',
				'kind'     => 'switch',
				'requires' => array(),
				'label'    => __( 'SEO & schema', 'arn-smart-site-utilities-for-elementor' ),
				'desc'     => __( 'Titles, social previews, sitemap, structured data. Off when another SEO plugin is active.', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
	}

	/**
	 * The answers of "What do you sell?": mode => label. physical and digital are
	 * the Store Type modes; mixed leaves the Store Type off.
	 *
	 * @return array<string,string>
	 */
	public static function store_modes() {
		return array(
			'physical' => __( 'Physical products', 'arn-smart-site-utilities-for-elementor' ),
			'digital'  => __( 'Digital products', 'arn-smart-site-utilities-for-elementor' ),
			'mixed'    => __( 'Both', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * Choices of the Look step. Palettes: id, label, primary, accent; first "demo",
	 * the colors of the site type's demo when it has one (demo_look()), then the
	 * six, then "current", the colors of a Design System that is already on when
	 * they are none of the six. Fonts: id, label, heading, body (families; '' is
	 * the system font).
	 *
	 * @param string $type    Site type ('' gives no demo colors).
	 * @param string $variant Variant ('' for the type itself).
	 * @return array{palettes:array,fonts:array}
	 */
	public static function look( $type = '', $variant = '' ) {
		$palette_labels = array(
			'vendix'   => __( 'Vendix red', 'arn-smart-site-utilities-for-elementor' ),
			'ocean'    => __( 'Ocean', 'arn-smart-site-utilities-for-elementor' ),
			'teal'     => __( 'Teal', 'arn-smart-site-utilities-for-elementor' ),
			'violet'   => __( 'Violet', 'arn-smart-site-utilities-for-elementor' ),
			'graphite' => __( 'Graphite', 'arn-smart-site-utilities-for-elementor' ),
			'earth'    => __( 'Earth', 'arn-smart-site-utilities-for-elementor' ),
		);
		$font_labels    = array(
			'system'   => __( 'System fonts', 'arn-smart-site-utilities-for-elementor' ),
			'inter'    => 'Inter',
			'playfair' => 'Playfair Display & Source Sans 3',
			'poppins'  => 'Poppins & Open Sans',
		);

		$look = array(
			'palettes' => array(),
			'fonts'    => array(),
		);
		$demo = self::demo_look( $type, $variant );
		if ( $demo ) {
			$look['palettes'][] = array(
				'id'      => 'demo',
				'label'   => __( 'Demo colors', 'arn-smart-site-utilities-for-elementor' ),
				'primary' => $demo['primary'],
				'accent'  => $demo['accent'],
			);
		}
		foreach ( self::PALETTES as $id => $colors ) {
			$look['palettes'][] = array(
				'id'      => $id,
				'label'   => $palette_labels[ $id ],
				'primary' => $colors[0],
				'accent'  => $colors[1],
			);
		}
		$current = self::current_colors();
		if ( $current && 'current' === $current['id'] ) {
			$look['palettes'][] = array(
				'id'      => 'current',
				'label'   => __( 'Your current colors', 'arn-smart-site-utilities-for-elementor' ),
				'primary' => $current['primary'],
				'accent'  => $current['accent'],
			);
		}
		foreach ( self::FONTS as $id => $families ) {
			$look['fonts'][] = array(
				'id'      => $id,
				'label'   => $font_labels[ $id ],
				'heading' => $families[0],
				'body'    => $families[1],
			);
		}
		return $look;
	}

	/**
	 * The own design of a site type's demo: its primary and accent colors, the first
	 * of its font pairs the Look step has ('' for none) and its other Design System
	 * colors (tokens: setting key => color, the valid ones of DEMO_TOKENS). Null
	 * without a demo or valid colors. The filter "arnsmesu/setup/demo_look" ( null,
	 * $type, $variant ) gives them: null, or primary, accent, fonts (font pair IDs,
	 * the preferred first) and tokens (setting key => color); the demo installer
	 * answers it from its data.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant ('' for the type itself).
	 * @return array{primary:string,accent:string,fonts:string,tokens:array<string,string>}|null
	 */
	public static function demo_look( $type, $variant = '' ) {
		if ( '' === (string) $type ) {
			return null;
		}
		$raw     = apply_filters( 'arnsmesu/setup/demo_look', null, (string) $type, (string) $variant );
		$primary = isset( $raw['primary'] ) && is_string( $raw['primary'] ) ? sanitize_hex_color( $raw['primary'] ) : '';
		$accent  = isset( $raw['accent'] ) && is_string( $raw['accent'] ) ? sanitize_hex_color( $raw['accent'] ) : '';
		if ( ! $primary || ! $accent ) {
			return null;
		}
		$fonts = '';
		foreach ( isset( $raw['fonts'] ) ? (array) $raw['fonts'] : array() as $pair ) {
			if ( is_string( $pair ) && isset( self::FONTS[ $pair ] ) ) {
				$fonts = $pair;
				break;
			}
		}
		$look   = array(
			'primary' => strtolower( $primary ),
			'accent'  => strtolower( $accent ),
			'fonts'   => $fonts,
			'tokens'  => array(),
		);
		$tokens = isset( $raw['tokens'] ) && is_array( $raw['tokens'] ) ? $raw['tokens'] : array();
		foreach ( self::DEMO_TOKENS as $key ) {
			if ( ! isset( $tokens[ $key ] ) || ! is_string( $tokens[ $key ] ) ) {
				continue;
			}
			$color = sanitize_hex_color( $tokens[ $key ] );
			if ( $color ) {
				$look['tokens'][ $key ] = strtolower( $color );
			} elseif ( '' === $tokens[ $key ] && in_array( $key, array( 'design_color_link', 'design_color_link_hover' ), true ) ) {
				$look['tokens'][ $key ] = '';
			}
		}
		return $look;
	}

	/**
	 * What the demo of a site type and variant brings at a level, for the site type cards
	 * (10-06): the titles of its pages, how many sample records and profiles and how many
	 * forms. Null without a demo. The filter "arnsmesu/setup/demo_contents" ( null, $type,
	 * $variant, $level ) gives it; the demo installer answers it from its data.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant ('' for the type itself).
	 * @param string $level   Level.
	 * @return array{pages:string[],records:int,forms:int}|null
	 */
	public static function demo_contents( $type, $variant, $level ) {
		if ( '' === (string) $type ) {
			return null;
		}
		$raw = apply_filters( 'arnsmesu/setup/demo_contents', null, (string) $type, (string) $variant, (string) $level );
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$pages = array();
		foreach ( isset( $raw['pages'] ) ? (array) $raw['pages'] : array() as $title ) {
			if ( is_string( $title ) && '' !== trim( $title ) ) {
				$pages[] = sanitize_text_field( $title );
			}
		}
		return array(
			'pages'   => $pages,
			'records' => isset( $raw['records'] ) ? absint( $raw['records'] ) : 0,
			'forms'   => isset( $raw['forms'] ) ? absint( $raw['forms'] ) : 0,
		);
	}

	/**
	 * The primary and accent colors of a Design System that is already on, with
	 * the Look palette they are: the one of the six with the same colors, or
	 * "current"; null while the Design System is off.
	 *
	 * @return array{id:string,primary:string,accent:string}|null
	 */
	public static function current_colors() {
		$settings = ARNSMESU_Admin::get_settings();
		if ( empty( $settings['design_system_enabled'] ) ) {
			return null;
		}
		$primary = sanitize_hex_color( (string) $settings['design_color_primary'] );
		$accent  = sanitize_hex_color( (string) $settings['design_color_accent'] );
		if ( ! $primary || ! $accent ) {
			return null;
		}
		$colors = array( strtolower( $primary ), strtolower( $accent ) );
		$id     = array_search( $colors, self::PALETTES, true );
		return array(
			'id'      => false !== $id ? (string) $id : 'current',
			'primary' => $colors[0],
			'accent'  => $colors[1],
		);
	}

	/**
	 * Colors of a palette: primary and accent, and the other Design System colors
	 * it sets (tokens: setting key => color; only the "demo" palette has them, its
	 * demo's design_tokens), null for an unknown palette ("current" while the
	 * Design System has its own colors, "demo" while the site type and variant
	 * have a demo with its own colors).
	 *
	 * @param string $id      Palette ID.
	 * @param string $type    Site type (the "demo" palette's).
	 * @param string $variant Variant.
	 * @return array{primary:string,accent:string,tokens:array<string,string>}|null
	 */
	public static function palette( $id, $type = '', $variant = '' ) {
		if ( 'demo' === $id ) {
			$demo = self::demo_look( $type, $variant );
			return $demo ? array(
				'primary' => $demo['primary'],
				'accent'  => $demo['accent'],
				'tokens'  => $demo['tokens'],
			) : null;
		}
		if ( 'current' === $id ) {
			$current = self::current_colors();
			return $current && 'current' === $current['id'] ? array(
				'primary' => $current['primary'],
				'accent'  => $current['accent'],
				'tokens'  => array(),
			) : null;
		}
		return isset( self::PALETTES[ $id ] ) ? array(
			'primary' => self::PALETTES[ $id ][0],
			'accent'  => self::PALETTES[ $id ][1],
			'tokens'  => array(),
		) : null;
	}

	/**
	 * Families of a font pair: heading and body ('' is the system font), null
	 * for an unknown pair.
	 *
	 * @param string $id Font pair ID.
	 * @return array{heading:string,body:string}|null
	 */
	public static function font_pair( $id ) {
		return isset( self::FONTS[ $id ] ) ? array(
			'heading' => self::FONTS[ $id ][0],
			'body'    => self::FONTS[ $id ][1],
		) : null;
	}

	/**
	 * Whether a published Header & Footer layout already shows on the whole site,
	 * per layout type (from the layout index).
	 *
	 * @return array{header:bool,footer:bool}
	 */
	public static function site_wide_layouts() {
		$found = array(
			'header' => false,
			'footer' => false,
		);
		foreach ( array_keys( $found ) as $type ) {
			foreach ( ARNSMESU_HF::index( $type ) as $layout ) {
				$include = isset( $layout['rules']['include'] ) ? (array) $layout['rules']['include'] : array();
				if ( in_array( 'entire', $include, true ) ) {
					$found[ $type ] = true;
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * Whether the Look step starts with "Add a simple header and footer" ticked:
	 * not with the Vendix theme (its own header follows the site type) and not
	 * while a site-wide layout shows already.
	 *
	 * @return bool
	 */
	public static function hf_default() {
		$layouts = self::site_wide_layouts();
		return 'vendix' !== get_template() && ! $layouts['header'] && ! $layouts['footer'];
	}

	/**
	 * Whether an address is the site administrator's e-mail or that of the user
	 * who is logged in, in any letter case. The setup never offers it as the
	 * company e-mail nor shows it in the footer it makes: the administrator's
	 * address is not published on the site (an older default of the company
	 * e-mail may still hold it).
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	public static function is_admin_email( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$user  = wp_get_current_user();
		foreach ( array( (string) get_option( 'admin_email' ), $user->exists() ? (string) $user->user_email : '' ) as $own ) {
			if ( '' !== $own && strtolower( trim( $own ) ) === $email ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a tagline is the one WordPress gave a new site ("Just another
	 * WordPress site", in English or in the site's language): the company step
	 * does not offer it and Apply removes it.
	 *
	 * @param string $tagline Tagline.
	 * @return bool
	 */
	public static function is_default_tagline( $tagline ) {
		$tagline = trim( (string) $tagline );
		$default = 'Just another WordPress site';
		return '' !== $tagline && ( $default === $tagline || get_translations_for_domain( 'default' )->translate( $default ) === $tagline );
	}

	/**
	 * Plugins a site type and variant need besides Elementor: slug => name.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant.
	 * @return array<string,string>
	 */
	public static function required_plugins( $type, $variant = '' ) {
		$definition = ARNSMESU_Setup_Wizard_Types::definition( $type, $variant );
		return $definition ? $definition['requires'] : array();
	}

	/**
	 * Keys of the sample pages of a site type, level and variant (their slugs), in
	 * menu order: only pages the wizard has a title for; none for a level of Vendix Pro.
	 *
	 * @param string $type    Site type.
	 * @param string $level   Level.
	 * @param string $variant Variant.
	 * @return string[]
	 */
	public static function page_keys( $type, $level, $variant = '' ) {
		$definition = ARNSMESU_Setup_Wizard_Types::definition( $type, $variant );
		if ( ! $definition || ! in_array( $level, ARNSMESU_Setup_Wizard_Types::free_levels( $type ), true ) ) {
			return array();
		}
		return array_values( array_intersect( $definition['levels'][ $level ]['pages'], array_keys( self::page_titles( $type, $variant ) ) ) );
	}

	/**
	 * Titles of the sample pages of a site type, level and variant, in menu order.
	 *
	 * @param string $type    Site type.
	 * @param string $level   Level.
	 * @param string $variant Variant.
	 * @return string[]
	 */
	public static function sample_pages( $type, $level, $variant = '' ) {
		$titles = self::page_titles( $type, $variant );
		$pages  = array();
		foreach ( self::page_keys( $type, $level, $variant ) as $key ) {
			$pages[] = $titles[ $key ];
		}
		return $pages;
	}

	/**
	 * Title of every page the wizard can make, by its key (slug): the built-in
	 * pages, and those a site type or its variant names (ARNSMESU_Setup_Wizard_Types).
	 *
	 * @param string $type    Site type ('' for the built-in pages only).
	 * @param string $variant Variant.
	 * @return array<string,string>
	 */
	public static function page_titles( $type = '', $variant = '' ) {
		$titles     = array(
			'home'     => __( 'Home', 'arn-smart-site-utilities-for-elementor' ),
			'about'    => __( 'About', 'arn-smart-site-utilities-for-elementor' ),
			'services' => __( 'Services', 'arn-smart-site-utilities-for-elementor' ),
			'faq'      => __( 'FAQ', 'arn-smart-site-utilities-for-elementor' ),
			'contact'  => __( 'Contact', 'arn-smart-site-utilities-for-elementor' ),
		);
		$definition = '' !== $type ? ARNSMESU_Setup_Wizard_Types::definition( $type, $variant ) : null;
		return $definition ? array_merge( $titles, $definition['page_titles'] ) : $titles;
	}

	/**
	 * The section builders of each sample page a site type and variant give
	 * ("Class::method", ARNSMESU_Setup_Wizard_Types): key => builders. A page key
	 * without them is built by ARNSMESU_Setup_Wizard_Pages itself.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant.
	 * @return array<string,string[]>
	 */
	public static function page_sections( $type, $variant = '' ) {
		$definition = ARNSMESU_Setup_Wizard_Types::definition( $type, $variant );
		return $definition ? $definition['sections'] : array();
	}

	/**
	 * Name of the Vendix theme's site type a choice gets: the type of that ID (so
	 * Software & App says Business), otherwise the type itself.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant.
	 * @return string
	 */
	public static function theme_type_label( $type, $variant = '' ) {
		$theme_type = ARNSMESU_Setup_Wizard_Types::theme_type( $type, $variant );
		$definition = ARNSMESU_Setup_Wizard_Types::get( $theme_type );
		if ( ! $definition ) {
			$definition = ARNSMESU_Setup_Wizard_Types::get( $type );
		}
		return $definition ? $definition['label'] : $theme_type;
	}
}
