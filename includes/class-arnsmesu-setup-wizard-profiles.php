<?php
/**
 * Setup wizard: the site profiles and their lists.
 *
 * Site types and levels, the features each one turns on, the colors and font
 * pairs of the Look step, the plugins a type needs and the sample pages. Every
 * text the wizard shows for them comes from here and is translatable.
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

	/** Features listed for each site type, in their order. */
	const LISTED = array(
		'business' => array( 'seo' ),
		'news'     => array( 'newspaper', 'seo' ),
		'store'    => array( 'store_type', 'product_identifiers', 'seo' ),
	);

	/** Features of each site type that are on before the features step changes them. */
	const PROFILES = array(
		'business' => array( 'seo' ),
		'news'     => array( 'newspaper', 'seo' ),
		'store'    => array( 'store_type', 'seo' ),
	);

	/** Product identifier fields the "Product identifiers" feature turns on (they have a Product schema property). */
	const IDENTIFIERS = array( 'gtin', 'mpn', 'manufacturer' );

	/** Sample pages of each site type, in menu order (ARNSMESU_Setup_Wizard_Pages builds them). */
	const PAGES = array(
		'business' => array( 'home', 'about', 'services', 'contact' ),
		'news'     => array( 'home', 'about', 'contact' ),
		'store'    => array( 'home', 'about', 'faq', 'contact' ),
	);

	/** Address of ARN Smart Vendix, named once on the site type step. */
	const PRO_URL = 'https://arnsmart.com/vendix/';

	/**
	 * Site types with their levels. A level with "pro" is ARN Smart Vendix's: it is
	 * shown and cannot be chosen.
	 *
	 * @return array<string,array{label:string,desc:string,levels:array<string,array{label:string,summary:string,pro:int}>}>
	 */
	public static function types() {
		$advanced = array(
			'label'   => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'summary' => '',
			'pro'     => 1,
		);
		return array(
			'business' => array(
				'label'  => __( 'Business', 'arn-smart-site-utilities-for-elementor' ),
				'desc'   => __( 'Services, about us, contact.', 'arn-smart-site-utilities-for-elementor' ),
				'levels' => array(
					'simple'   => array(
						'label'   => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
						'summary' => __( 'SEO & schema, your colors and fonts, and sample pages if you want them.', 'arn-smart-site-utilities-for-elementor' ),
						'pro'     => 0,
					),
					'advanced' => $advanced,
				),
			),
			'news'     => array(
				'label'  => __( 'News & Magazine', 'arn-smart-site-utilities-for-elementor' ),
				'desc'   => __( 'News blocks and a breaking news ticker.', 'arn-smart-site-utilities-for-elementor' ),
				'levels' => array(
					'simple'   => array(
						'label'   => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
						'summary' => __( 'News widgets (news blocks, breaking news ticker, news header) and SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
						'pro'     => 0,
					),
					'advanced' => $advanced,
				),
			),
			'store'    => array(
				'label'  => __( 'Online Store', 'arn-smart-site-utilities-for-elementor' ),
				'desc'   => __( 'WooCommerce shop with header cart and account.', 'arn-smart-site-utilities-for-elementor' ),
				'levels' => array(
					'simple'   => array(
						'label'   => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
						'summary' => __( 'Product fields for what you sell, product identifiers and SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
						'pro'     => 0,
					),
					'advanced' => $advanced,
					'custom'   => array(
						'label'   => __( 'Choose myself', 'arn-smart-site-utilities-for-elementor' ),
						'summary' => '',
						'pro'     => 1,
					),
				),
			),
		);
	}

	/**
	 * The levels of a site type this plugin sets up (not the "pro" ones).
	 *
	 * @param string $type Site type.
	 * @return string[]
	 */
	public static function free_levels( $type ) {
		$types  = self::types();
		$levels = array();
		foreach ( isset( $types[ $type ] ) ? $types[ $type ]['levels'] : array() as $level => $data ) {
			if ( empty( $data['pro'] ) ) {
				$levels[] = $level;
			}
		}
		return $levels;
	}

	/**
	 * The site type of the Vendix theme when it is active ('business' otherwise),
	 * to start the site type step with.
	 *
	 * @return string
	 */
	public static function suggested_type() {
		if ( 'vendix' === get_template() ) {
			$type = (string) get_theme_mod( 'vendix_site_type', '' );
			if ( isset( self::LISTED[ $type ] ) ) {
				return $type;
			}
		}
		return 'business';
	}

	/**
	 * Features listed for a site type and level, in their order: label, desc,
	 * group (shop or site), kind (a switch, or a choice of its own: the store type),
	 * on (the profile's choice) and requires (plugin slugs the feature works only with).
	 *
	 * @param string $type  Site type.
	 * @param string $level Level.
	 * @return array<string,array{label:string,desc:string,group:string,kind:string,on:int,requires:string[]}>
	 */
	public static function features( $type, $level ) {
		if ( ! isset( self::LISTED[ $type ] ) || ! in_array( $level, self::free_levels( $type ), true ) ) {
			return array();
		}
		$all  = self::catalog();
		$list = array();
		foreach ( self::LISTED[ $type ] as $id ) {
			$list[ $id ]       = $all[ $id ];
			$list[ $id ]['on'] = in_array( $id, self::PROFILES[ $type ], true ) ? 1 : 0;
		}
		return $list;
	}

	/**
	 * Every feature the wizard knows (features() adds whether the profile turns it on).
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
	 * Choices of the Look step. Palettes: id, label, primary, accent; a seventh
	 * one, "current", holds the colors of a Design System that is already on when
	 * they are none of the six. Fonts: id, label, heading, body (families; '' is
	 * the system font).
	 *
	 * @return array{palettes:array,fonts:array}
	 */
	public static function look() {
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
	 * Colors of a palette: primary and accent, null for an unknown palette
	 * ("current" while the Design System has its own colors).
	 *
	 * @param string $id Palette ID.
	 * @return array{primary:string,accent:string}|null
	 */
	public static function palette( $id ) {
		if ( 'current' === $id ) {
			$current = self::current_colors();
			return $current && 'current' === $current['id'] ? array(
				'primary' => $current['primary'],
				'accent'  => $current['accent'],
			) : null;
		}
		return isset( self::PALETTES[ $id ] ) ? array(
			'primary' => self::PALETTES[ $id ][0],
			'accent'  => self::PALETTES[ $id ][1],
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
	 * Plugins a site type needs besides Elementor: slug => name.
	 *
	 * @param string $type Site type.
	 * @return array<string,string>
	 */
	public static function required_plugins( $type ) {
		return 'store' === $type ? array( 'woocommerce' => 'WooCommerce' ) : array();
	}

	/**
	 * Keys of the sample pages of a site type (their slugs), in menu order.
	 *
	 * @param string $type Site type.
	 * @return string[]
	 */
	public static function page_keys( $type ) {
		return isset( self::PAGES[ $type ] ) ? self::PAGES[ $type ] : array();
	}

	/**
	 * Titles of the sample pages of a site type, in menu order.
	 *
	 * @param string $type Site type.
	 * @return string[]
	 */
	public static function sample_pages( $type ) {
		$titles = self::page_titles();
		$pages  = array();
		foreach ( self::page_keys( $type ) as $key ) {
			$pages[] = $titles[ $key ];
		}
		return $pages;
	}

	/**
	 * Title of every page the wizard can make, by its key (slug).
	 *
	 * @return array<string,string>
	 */
	public static function page_titles() {
		return array(
			'home'     => __( 'Home', 'arn-smart-site-utilities-for-elementor' ),
			'about'    => __( 'About', 'arn-smart-site-utilities-for-elementor' ),
			'services' => __( 'Services', 'arn-smart-site-utilities-for-elementor' ),
			'faq'      => __( 'FAQ', 'arn-smart-site-utilities-for-elementor' ),
			'contact'  => __( 'Contact', 'arn-smart-site-utilities-for-elementor' ),
		);
	}
}
