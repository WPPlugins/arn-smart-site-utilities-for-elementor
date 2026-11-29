<?php
/**
 * Global design tokens: brand colors and the body and heading fonts.
 *
 * The same settings and the same CSS variables as the ARN Smart Vendix Design
 * System (--vendix-color-primary, --vendix-font-ltr and the others), so widgets,
 * the Header & Footer Builder and the Vendix theme read one palette and a site
 * that moves on to Vendix keeps its choice. This edition has one body and one
 * heading font for both reading directions: the left-to-right and right-to-left
 * settings always hold the same family. Google fonts are downloaded to the site
 * and served from it (ARNSMESU_Google_Fonts).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Design_System {

	/** Brand color settings, in screen order. */
	const COLOR_KEYS = array(
		'primary',
		'secondary',
		'accent',
		'heading',
		'text',
		'link',
		'link_hover',
		'muted',
		'border',
		'bg_light',
		'bg_dark',
	);

	/** Colors that stay empty while they follow the primary color. */
	const FOLLOW_PRIMARY = array( 'link', 'link_hover' );

	/** Colors the Vendix theme takes for its block editor palette (vendix_theme/palette). */
	const THEME_PALETTE_KEYS = array(
		'primary',
		'secondary',
		'accent',
		'heading',
		'text',
		'muted',
		'border',
		'bg_light',
		'bg_dark',
	);

	/** System fonts offered without a download. */
	const SYSTEM_FONTS = array(
		'system-ui'       => 'System UI',
		'Arial'           => 'Arial',
		'Helvetica'       => 'Helvetica',
		'Georgia'         => 'Georgia',
		'Times New Roman' => 'Times New Roman',
		'Verdana'         => 'Verdana',
		'Tahoma'          => 'Tahoma',
		'Trebuchet MS'    => 'Trebuchet MS',
		'Courier New'     => 'Courier New',
	);

	/** Defaults, the same as in ARN Smart Vendix. */
	public static function default_settings() {
		return array(
			'design_system_enabled'   => 0,
			'design_apply_scope'      => 'vendix',
			'design_font_ltr'         => '',
			'design_font_rtl'         => '',
			'design_heading_font_ltr' => '',
			'design_heading_font_rtl' => '',
			'design_font_fallback'    => 'system-ui, sans-serif',
			'design_body_weight'      => '400',
			'design_heading_weight'   => '700',
			'design_color_primary'    => '#d71920',
			'design_color_secondary'  => '#111827',
			'design_color_accent'     => '#d8b25b',
			'design_color_heading'    => '#111827',
			'design_color_text'       => '#374151',
			'design_color_link'       => '',
			'design_color_link_hover' => '',
			'design_color_muted'      => '#6b7280',
			'design_color_border'     => '#d9dde5',
			'design_color_bg_light'   => '#f7f8fa',
			'design_color_bg_dark'    => '#111827',
		);
	}

	/** Settings the Design System screen saves. */
	public static function setting_keys() {
		return array_keys( self::default_settings() );
	}

	/**
	 * Cleans the Design System part of a settings form.
	 *
	 * @param array $input Submitted values.
	 * @return array
	 */
	public static function sanitize_settings( array $input ) {
		$defaults = self::default_settings();
		$output   = array(
			'design_system_enabled' => empty( $input['design_system_enabled'] ) ? 0 : 1,
			'design_apply_scope'    => isset( $input['design_apply_scope'] ) && in_array( $input['design_apply_scope'], array( 'vendix', 'site' ), true ) ? $input['design_apply_scope'] : 'vendix',
			'design_font_fallback'  => isset( $input['design_font_fallback'] ) ? sanitize_text_field( self::single_value( $input['design_font_fallback'] ) ) : $defaults['design_font_fallback'],
			'design_body_weight'    => self::weight( $input['design_body_weight'] ?? $defaults['design_body_weight'] ),
			'design_heading_weight' => self::weight( $input['design_heading_weight'] ?? $defaults['design_heading_weight'] ),
		);

		// One family for both reading directions in this edition.
		// phpcs:disable PHPCompatibility.Extensions.RemovedExtensions.famRemoved -- self::family() is a method of this class, not the removed fam extension.
		$body    = self::family( self::single_value( $input['design_font_ltr'] ?? '' ) );
		$heading = self::family( self::single_value( $input['design_heading_font_ltr'] ?? '' ) );
		// phpcs:enable PHPCompatibility.Extensions.RemovedExtensions.famRemoved
		$output['design_font_ltr']         = $body;
		$output['design_font_rtl']         = $body;
		$output['design_heading_font_ltr'] = $heading;
		$output['design_heading_font_rtl'] = $heading;

		foreach ( self::COLOR_KEYS as $color ) {
			$key            = 'design_color_' . $color;
			$output[ $key ] = sanitize_hex_color( self::single_value( $input[ $key ] ?? '' ) ) ?: '';
			// A link color left on "Use primary color" is kept empty, so it follows the primary color.
			if ( in_array( $color, self::FOLLOW_PRIMARY, true ) && ! empty( $input[ $key . '_use_primary' ] ) ) {
				$output[ $key ] = '';
			}
		}

		return $output;
	}

	/** A font weight from 100 to 900. */
	private static function weight( $value ) {
		return (string) max( 100, min( 900, (int) $value ) );
	}

	/** A font family name: letters, digits, spaces, hyphens and underscores only. */
	private static function family( $value ) {
		return trim( (string) preg_replace( '/[^\p{L}\p{N} _\-]/u', '', sanitize_text_field( wp_unslash( (string) $value ) ) ) );
	}

	/** A submitted font or color as text: a list where the field has one value (only a hand-made request) counts as an empty field. */
	private static function single_value( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/** Front-end and editor output, and the font download after a save. */
	public static function init() {
		add_action( 'update_option_' . ARNSMESU_Admin::OPTION_KEY, array( 'ARNSMESU_Google_Fonts', 'after_save' ), 10, 2 );
		add_action( 'add_option_' . ARNSMESU_Admin::OPTION_KEY, array( 'ARNSMESU_Google_Fonts', 'after_save' ), 10, 2 );
		// The same settings saved again run no update_option_ hook; a waiting download is tried then.
		add_filter( 'pre_update_option_' . ARNSMESU_Admin::OPTION_KEY, array( 'ARNSMESU_Google_Fonts', 'retry_on_same_save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_font_faces' ), 20 );
		// Vendix Pro answers the same filter at priority 20, so its colors win when both plugins are active.
		add_filter( 'vendix_theme/palette', array( __CLASS__, 'theme_palette' ), 10 );
		// The settings carry translated defaults: they are read on init, not while the plugin loads.
		add_action( 'init', array( __CLASS__, 'init_output' ) );
	}

	/**
	 * The output of a Design System that is on: the tokens on the front end and in
	 * the Elementor editor, the mark class of this plugin's widgets, the site class
	 * of the body and the preload of the body font. Nothing while ARN Smart Vendix
	 * has taken the Design System over, since it prints the same tokens from its own
	 * settings.
	 *
	 * @return void
	 */
	public static function init_output() {
		if ( empty( ARNSMESU_Admin::get_settings()['design_system_enabled'] ) || ARNSMESU_Pro_Handover::handles( 'design' ) ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_tokens' ), 2 );
		add_filter( 'wp_preload_resources', array( __CLASS__, 'preload_font' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'enqueue_editor_tokens' ) );
		add_action( 'elementor/frontend/widget/before_render', array( __CLASS__, 'mark_widget' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
	}

	/** Applies the design tokens to every widget of this plugin. */
	public static function mark_widget( $widget ) {
		if ( $widget instanceof ARNSMESU_Elementor_Widget_Base ) {
			$widget->add_render_attribute( '_wrapper', 'class', 'arnsmesu-design-system' );
		}
	}

	/**
	 * The Design System colors for the Vendix theme's block editor palette:
	 * key => hex while the Design System is on. A color that is not a valid hex
	 * value is left out; while the Design System is off the palette stays as given.
	 *
	 * @param mixed $palette Colors given so far.
	 * @return array<string,string>
	 */
	public static function theme_palette( $palette ) {
		$palette  = is_array( $palette ) ? $palette : array();
		$settings = ARNSMESU_Admin::get_settings();
		if ( empty( $settings['design_system_enabled'] ) ) {
			return $palette;
		}
		foreach ( self::THEME_PALETTE_KEYS as $key ) {
			$color = sanitize_hex_color( (string) ( $settings[ 'design_color_' . $key ] ?? '' ) );
			if ( $color ) {
				$palette[ $key ] = $color;
			}
		}
		return $palette;
	}

	public static function body_class( $classes ) {
		if ( 'site' === ARNSMESU_Admin::get_settings()['design_apply_scope'] ) {
			$classes[] = 'arnsmesu-design-system-site';
		}
		return $classes;
	}

	/**
	 * wp_preload_resources: the one font file the first text of a page needs, so
	 * the browser asks for it with the page (VDX-P-230 proposal 3): the body font
	 * of the Design System in the body weight, from the file downloaded to this
	 * site (Latin; Arabic on a right-to-left page with its own font). Only while
	 * the Design System applies to the whole site: there every page draws its text
	 * with that font.
	 *
	 * @param array $resources Resources to preload.
	 * @return array
	 */
	public static function preload_font( $resources ) {
		$s = ARNSMESU_Admin::get_settings();
		if ( empty( $s['design_system_enabled'] ) || 'site' !== $s['design_apply_scope'] ) {
			return $resources;
		}
		$rtl    = is_rtl() && '' !== trim( (string) $s['design_font_rtl'] );
		$family = trim( (string) ( $rtl ? $s['design_font_rtl'] : $s['design_font_ltr'] ) );
		$url    = '' !== $family ? ARNSMESU_Google_Fonts::face_url( $family, (string) $s['design_body_weight'], $rtl ? 'arabic' : 'latin' ) : '';
		if ( '' !== $url ) {
			$resources   = is_array( $resources ) ? $resources : array();
			$resources[] = array(
				'href'        => $url,
				'as'          => 'font',
				'type'        => 'font/woff2',
				'crossorigin' => 'anonymous',
			);
		}
		return $resources;
	}

	public static function enqueue_frontend_tokens() {
		$css = self::css();
		if ( '' === $css ) {
			return;
		}
		wp_register_style( 'arnsmesu-design-system', false, array(), ARNSMESU_VERSION );
		wp_enqueue_style( 'arnsmesu-design-system' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS is assembled only from allowlisted, normalized design tokens.
		wp_add_inline_style( 'arnsmesu-design-system', wp_strip_all_tags( $css ) );
	}

	/** The downloaded Google fonts on the Design System screen, for its preview. */
	public static function enqueue_admin_font_faces() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing.
		$css  = 'arn-smart-site-utilities-for-elementor-design' === $page ? ARNSMESU_Google_Fonts::font_face_css() : '';
		if ( '' !== $css && wp_style_is( 'arnsmesu-admin', 'enqueued' ) ) {
			wp_add_inline_style( 'arnsmesu-admin', wp_strip_all_tags( $css ) );
		}
	}

	public static function enqueue_editor_tokens() {
		$css = self::css();
		if ( '' !== $css ) {
			wp_add_inline_style( 'elementor-editor', wp_strip_all_tags( $css ) );
		}
	}

	/**
	 * A CSS font stack: the family, then the fallback stack.
	 *
	 * @param string $value    Family.
	 * @param string $fallback Fallback stack, '' for none.
	 * @param string $empty    Value without a family.
	 * @return string
	 */
	private static function font_stack( $value, $fallback, $empty = '' ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return $empty;
		}
		$parts = array_filter( array_map( 'trim', explode( ',', $value ) ) );
		$parts = array_map(
			static function ( $part ) {
				$part = preg_replace( '/[^\p{L}\p{N} _\-"\']/u', '', $part );
				if ( preg_match( '/^(serif|sans-serif|monospace|system-ui|cursive|fantasy)$/', $part ) ) {
					return $part;
				}
				return '"' . trim( $part, '"\'' ) . '"';
			},
			$parts
		);
		return implode( ',', $parts ) . ( '' !== $fallback ? ',' . $fallback : '' );
	}

	/** The tokens and the base rules, '' while the Design System is off. */
	public static function css() {
		$s = ARNSMESU_Admin::get_settings();
		if ( empty( $s['design_system_enabled'] ) ) {
			return '';
		}
		$fallback    = self::font_stack( $s['design_font_fallback'], '', 'system-ui,sans-serif' );
		$ltr         = self::font_stack( $s['design_font_ltr'], $fallback, 'inherit' );
		$rtl         = self::font_stack( $s['design_font_rtl'], $fallback, 'inherit' );
		$heading_ltr = self::font_stack( $s['design_heading_font_ltr'], $fallback, $ltr );
		$heading_rtl = self::font_stack( $s['design_heading_font_rtl'], $fallback, $rtl );
		$tokens      = array(
			'--vendix-font-ltr'         => $ltr,
			'--vendix-font-rtl'         => $rtl,
			'--vendix-heading-font-ltr' => $heading_ltr,
			'--vendix-heading-font-rtl' => $heading_rtl,
			'--vendix-body-weight'      => self::weight( $s['design_body_weight'] ),
			'--vendix-heading-weight'   => self::weight( $s['design_heading_weight'] ),
			'--vendix-color-primary'    => $s['design_color_primary'],
			'--vendix-color-secondary'  => $s['design_color_secondary'],
			'--vendix-color-accent'     => $s['design_color_accent'],
			'--vendix-color-heading'    => $s['design_color_heading'],
			'--vendix-color-text'       => $s['design_color_text'],
			// A link color left empty follows the primary color.
			'--vendix-color-link'       => '' !== (string) $s['design_color_link'] ? $s['design_color_link'] : 'var(--vendix-color-primary)',
			'--vendix-color-link-hover' => '' !== (string) $s['design_color_link_hover'] ? $s['design_color_link_hover'] : 'var(--vendix-color-primary)',
			'--vendix-color-muted'      => $s['design_color_muted'],
			'--vendix-color-border'     => $s['design_color_border'],
			'--vendix-color-bg-light'   => $s['design_color_bg_light'],
			'--vendix-color-bg-dark'    => $s['design_color_bg_dark'],
		);
		$declarations = '';
		foreach ( $tokens as $name => $value ) {
			if ( '' !== trim( (string) $value ) ) {
				$declarations .= $name . ':' . $value . ';';
			}
		}
		$rules = array(
			ARNSMESU_Google_Fonts::font_face_css(),
			':root{' . $declarations . '--vendix-font-current:var(--vendix-font-ltr);--vendix-heading-font-current:var(--vendix-heading-font-ltr);}',
			'[dir="rtl"]{--vendix-font-current:var(--vendix-font-rtl);--vendix-heading-font-current:var(--vendix-heading-font-rtl);}',
			'.arnsmesu-design-system,.arnsmesu-design-system-site{font-family:var(--vendix-font-current,inherit);font-weight:var(--vendix-body-weight,inherit);color:var(--vendix-color-text,inherit);}',
			'.arnsmesu-design-system :is(h1,h2,h3,h4,h5,h6),.arnsmesu-design-system-site :is(h1,h2,h3,h4,h5,h6){font-family:var(--vendix-heading-font-current,var(--vendix-font-current,inherit));font-weight:var(--vendix-heading-weight,inherit);color:var(--vendix-color-heading,inherit);}',
			// Links at the weight of one class: above the theme's plain a rule, level with a
			// widget's own link class (printed later, so the widget keeps its colors).
			'.arnsmesu-design-system :where(a),.arnsmesu-design-system-site :where(a){color:var(--vendix-color-link);}',
			'.arnsmesu-design-system :where(a:hover,a:focus),.arnsmesu-design-system-site :where(a:hover,a:focus){color:var(--vendix-color-link-hover);}',
		);
		return implode( '', $rules );
	}

	/**
	 * Font choices for the screen: system fonts, then the Google fonts Elementor
	 * offers (only while Elementor is active), and the saved value if it is neither.
	 *
	 * @param string $value Saved family.
	 * @return array<string,array<string,string>> Group label => family => label.
	 */
	public static function font_options( $value ) {
		$groups = array( __( 'System fonts', 'arn-smart-site-utilities-for-elementor' ) => self::SYSTEM_FONTS );
		$google = ARNSMESU_Google_Fonts::font_families();
		if ( $google ) {
			$groups[ __( 'Google Fonts (served from this site)', 'arn-smart-site-utilities-for-elementor' ) ] = array_combine( $google, $google );
		}
		if ( '' !== $value && ! isset( self::SYSTEM_FONTS[ $value ] ) && ! in_array( $value, $google, true ) ) {
			/* translators: %s: font family name. */
			$groups[ __( 'Current', 'arn-smart-site-utilities-for-elementor' ) ] = array( $value => sprintf( __( '%s — Current', 'arn-smart-site-utilities-for-elementor' ), $value ) );
		}
		return $groups;
	}
}
