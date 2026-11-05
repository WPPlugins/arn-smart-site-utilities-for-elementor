<?php
/**
 * Header & Footer Builder: puts the chosen layouts on the page.
 *
 *   classic themes  get_header / get_footer print the builder markup; the theme's
 *                   header.php / footer.php then runs into a discarded buffer
 *                   (WordPress loads them with require_once, so they do not run
 *                   twice). wp_head / wp_footer still run exactly once.
 *   block themes    the header / footer template part is replaced. Elementor Full
 *                   Width calls get_header() / get_footer(), which a block theme
 *                   does not have: that page is drawn with Elementor Canvas and
 *                   the parts are printed around its content (block_full_width()).
 *   Vendix theme    the layouts are printed through its `vendix_theme/location`
 *                   filter (theme support `vendix-header-footer`).
 *   no layout       nothing changes; the theme draws its own header and footer.
 *
 * The builder preview (?arnsmesu_hf_preview=<key>) shows an unsaved model to the
 * user who is editing it.
 *
 * On the plain checkout of the Vendix theme a layout of a broad rule gives way
 * to the theme's plain header and footer, or shows in its plain form while the
 * theme draws none (plain_here(), theme_draws()).
 *
 * Where ARN Smart Vendix draws its own layout of a type on the page, the layout of
 * that type chosen here is not printed, so the page shows one header and one
 * footer (shows()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_HF_Front {

	const PREVIEW_ARG = 'arnsmesu_hf_preview';

	/** @var array<string,array{id:string,model:array,css:string,rule:string,post:int}> Layouts shown on this page. */
	private static $active = array();

	/** @var array<string,bool> Layout types already printed on this page. */
	private static $printed = array();

	/** @var string Type shown by the builder preview, '' outside the preview. */
	private static $preview_type = '';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'prepare' ), 20 );
		add_filter( 'woocommerce_add_to_cart_fragments', array( __CLASS__, 'cart_fragment' ) );
	}

	/** Preview key of the current request when the user may preview. */
	public static function preview_key() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The key is a random per-user token checked against stored data.
		$key = isset( $_GET[ self::PREVIEW_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::PREVIEW_ARG ] ) ) : '';
		return '' !== $key && current_user_can( 'edit_theme_options' ) ? $key : '';
	}

	public static function preview_option( $key ) {
		return 'arnsmesu_hf_preview_' . get_current_user_id() . '_' . $key;
	}

	/**
	 * Whether a layout chosen by a broad rule meets the plain checkout of the
	 * Vendix theme (Store site type) here, where the header shows only the logo
	 * and the footer only its text. A layout set for this page, a WooCommerce page
	 * rule such as Checkout or a page rule, shows as it is: the store owner chose
	 * it for the page.
	 *
	 * @param string $type 'header' or 'footer'.
	 * @param string $rule The rule that chose the layout.
	 * @return bool
	 */
	private static function plain_here( $type, $rule ) {
		$plain = 'footer' === $type ? ARNSMESU_Vendix_Theme::footer_minimal() : ARNSMESU_Vendix_Theme::header_minimal();
		return $plain && ! ARNSMESU_HF_Rules::names_page( $rule );
	}

	/**
	 * Whether the Vendix theme draws its own header or footer on this page, its
	 * plain one on a plain checkout. Not while "Draw the theme header and footer"
	 * is off, the page hides the part or an Elementor Pro layout replaces it.
	 *
	 * @param string $type 'header' or 'footer'.
	 * @return bool
	 */
	private static function theme_draws( $type ) {
		return 'footer' === $type ? ARNSMESU_Vendix_Theme::may_draw_footer() : ARNSMESU_Vendix_Theme::may_draw_header();
	}

	/**
	 * Whether the layout of a type chosen for this page is printed here. Not where
	 * ARN Smart Vendix draws its own layout of that type on this page: it is asked
	 * while the page is printed (ARNSMESU_Pro_Handover::draws_location()), once both
	 * plugins have chosen their layouts. The builder preview shows the edited layout.
	 *
	 * @param string $type 'header' or 'footer'.
	 * @return bool
	 */
	private static function shows( $type ) {
		if ( ! isset( self::$active[ $type ] ) ) {
			return false;
		}
		return 'preview' === self::$active[ $type ]['id'] || ! ARNSMESU_Pro_Handover::draws_location( $type );
	}

	public static function prepare() {
		if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$key    = self::preview_key();
		$preview = '' !== $key ? get_transient( self::preview_option( $key ) ) : false;
		if ( is_array( $preview ) && isset( $preview['type'], $preview['model'] ) ) {
			// The preview frame shows the edited layout on this page, whatever its rules say.
			$model                             = ARNSMESU_HF_Model::sanitize( $preview['model'], $preview['type'] );
			self::$active[ $model['type'] ] = array(
				'id'    => 'preview',
				'model' => $model,
				'css'   => ARNSMESU_HF_Render::css( 'preview', $model ),
				'rule'  => '',
				'post'  => 0,
			);
			self::$preview_type = $model['type'];
			nocache_headers();
			add_filter( 'show_admin_bar', '__return_false' );
			add_action( 'wp_footer', array( __CLASS__, 'preview_note' ), 99 );
		}
		foreach ( array( 'header', 'footer' ) as $type ) {
			if ( isset( self::$active[ $type ] ) ) {
				continue;
			}
			$chosen = ARNSMESU_HF_Rules::choose( $type );
			if ( ! $chosen ) {
				continue;
			}
			$plain = self::plain_here( $type, $chosen['rule'] );
			// On a plain checkout the theme's own plain part shows when the theme draws it.
			if ( $plain && self::theme_draws( $type ) ) {
				continue;
			}
			$model = ARNSMESU_HF::model( $chosen['id'] );
			if ( ! $model ) {
				continue;
			}
			// Otherwise the layout shows in its plain form, so the page keeps a header and a footer.
			// A layout without a logo (a footer without a copyright line) shows as it is.
			$plain_model = $plain ? ARNSMESU_HF_Model::plain( $model ) : null;
			$shown       = null !== $plain_model ? $plain_model : $model;
			self::$active[ $type ] = array(
				'id'    => (string) $chosen['id'],
				// The layout in the visitor's language on a multilingual site (VDX-D-03).
				'model' => ARNSMESU_HF::in_language( $chosen['id'], $shown ),
				'css'   => ARNSMESU_HF::css( $chosen['id'] ),
				'rule'  => $chosen['rule'],
				'post'  => $chosen['id'],
			);
		}
		if ( ! self::$active ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );
		// Blank page templates (Elementor Canvas and the like) skip the theme header and footer.
		add_action( 'wp_body_open', array( __CLASS__, 'canvas_header' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'canvas_footer' ), 1 );
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			add_filter( 'render_block_core/template-part', array( __CLASS__, 'template_part' ), 10, 2 );
			// After Elementor's own page templates (priority 11).
			add_filter( 'template_include', array( __CLASS__, 'block_full_width' ), 12 );
			return;
		}
		if ( current_theme_supports( 'vendix-header-footer' ) ) {
			add_filter( 'vendix_theme/location', array( __CLASS__, 'theme_location' ), 10, 2 );
			// With both parts printed here, the theme needs none of its header and footer styles and scripts.
			if ( isset( self::$active['header'], self::$active['footer'] ) ) {
				add_filter( 'vendix_theme/draw_header_footer', '__return_false' );
			}
			return;
		}
		if ( isset( self::$active['header'] ) ) {
			add_action( 'get_header', array( __CLASS__, 'header' ), 99 );
		}
		if ( isset( self::$active['footer'] ) ) {
			add_action( 'get_footer', array( __CLASS__, 'footer' ), 99 );
		}
	}

	public static function assets() {
		$css   = '';
		$shown = false;
		foreach ( self::$active as $type => $layout ) {
			// A part ARN Smart Vendix draws on this page brings none of this builder's styles.
			if ( ! self::shows( $type ) ) {
				continue;
			}
			$css  .= $layout['css'];
			$shown = true;
		}
		if ( ! $shown ) {
			return;
		}
		wp_enqueue_style( 'arnsmesu-hf', ARNSMESU_URL . 'assets/css/arnsmesu-hf.css', array(), ARNSMESU_VERSION );
		wp_add_inline_style( 'arnsmesu-hf', $css );
		wp_enqueue_script( 'arnsmesu-hf', ARNSMESU_URL . 'assets/js/arnsmesu-hf.js', array(), ARNSMESU_VERSION, true );
	}

	/** The markup of the active layout of a type (remembered as printed). */
	public static function markup( $type ) {
		if ( ! isset( self::$active[ $type ] ) ) {
			return '';
		}
		self::$printed[ $type ] = true;
		return ARNSMESU_HF_Render::html( self::$active[ $type ]['id'], self::$active[ $type ]['model'] );
	}

	/** Whether a layout of this type is set to show on blank page templates and has not been printed yet. */
	private static function canvas_due( $type ) {
		return self::shows( $type ) && empty( self::$printed[ $type ] ) && ! empty( self::$active[ $type ]['model']['settings']['on_canvas'] );
	}

	/**
	 * Blank templates call wp_body_open() without get_header(). Classic themes ran
	 * get_header() before it; block themes rendered their template parts before it.
	 */
	public static function canvas_header() {
		if ( ! did_action( 'get_header' ) && self::canvas_due( 'header' ) ) {
			echo self::markup( 'header' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in ARNSMESU_HF_Render.
		}
	}

	public static function canvas_footer() {
		if ( ! did_action( 'get_footer' ) && self::canvas_due( 'footer' ) ) {
			echo self::markup( 'footer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in ARNSMESU_HF_Render.
		}
	}

	/** Builder preview: say why the edited layout is missing from this page. */
	public static function preview_note() {
		if ( '' === self::$preview_type || ! empty( self::$printed[ self::$preview_type ] ) ) {
			return;
		}
		echo '<div class="arnsmesu-hf-preview-note" role="status">' . esc_html__( 'This page uses a blank template (for example Elementor Canvas) and shows no theme header or footer. Turn on "Also on blank page templates" in Layout, or preview another page.', 'arn-smart-site-utilities-for-elementor' ) . '</div>';
	}

	/** Theme template parts the theme loads after the header (get_header( $name ) → header-$name.php). */
	private static function theme_templates( $type, $name ) {
		$templates = array();
		if ( '' !== (string) $name ) {
			$templates[] = $type . '-' . $name . '.php';
		}
		$templates[] = $type . '.php';
		return $templates;
	}

	public static function header( $name ) {
		// ARN Smart Vendix prints the header of this page, and with it the document.
		if ( ! self::shows( 'header' ) ) {
			return;
		}
		?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'arnsmesu-hf-page' ); ?>>
<?php
		wp_body_open();
		echo self::markup( 'header' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in ARNSMESU_HF_Render.
		// The theme's own header.php runs into a discarded buffer; its head and body hooks already ran above.
		remove_all_actions( 'wp_head' );
		remove_all_actions( 'wp_body_open' );
		ob_start();
		locate_template( self::theme_templates( 'header', $name ), true, true );
		ob_end_clean();
	}

	public static function footer( $name ) {
		// ARN Smart Vendix prints the footer of this page, and with it the end of the document.
		if ( ! self::shows( 'footer' ) ) {
			return;
		}
		echo self::markup( 'footer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in ARNSMESU_HF_Render.
		wp_footer();
		echo "\n</body>\n</html>\n";
		remove_all_actions( 'wp_footer' );
		ob_start();
		locate_template( self::theme_templates( 'footer', $name ), true, true );
		ob_end_clean();
	}

	/**
	 * Vendix theme: it asks for its header and footer locations through
	 * `vendix_theme/location` and draws its own part when nothing is printed.
	 */
	public static function theme_location( $printed, $location ) {
		if ( $printed || ! in_array( $location, array( 'header', 'footer' ), true ) || ! empty( self::$printed[ $location ] ) || ! self::shows( $location ) ) {
			return $printed;
		}
		echo self::markup( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in ARNSMESU_HF_Render.
		return true;
	}

	/**
	 * Block themes: the header and footer template parts. A layout already printed on
	 * the page is not printed again: on an Elementor Full Width page drawn by ARN Smart
	 * Vendix, the type Vendix has no layout of comes through the theme's template part
	 * after wp_body_open, where "Also on blank page templates" may have printed it.
	 */
	public static function template_part( $content, $block ) {
		$slug = isset( $block['attrs']['slug'] ) ? (string) $block['attrs']['slug'] : '';
		$area = isset( $block['attrs']['area'] ) ? (string) $block['attrs']['area'] : '';
		foreach ( array( 'header', 'footer' ) as $type ) {
			if ( ( $type === $area || $type === $slug || 0 === strpos( $slug, $type . '-' ) ) && self::shows( $type ) ) {
				return empty( self::$printed[ $type ] ) ? self::markup( $type ) : '';
			}
		}
		return $content;
	}

	/**
	 * Block themes: Elementor Full Width calls get_header() and get_footer(). A block
	 * theme has no header.php or footer.php, so WordPress would print its deprecated
	 * stand-ins (wp-includes/theme-compat) and the template parts would not be drawn.
	 * While a layout shows on the page, it is drawn with Elementor Canvas, which
	 * calls neither, and the header and footer go around its content: the layouts,
	 * and the theme's own template part for a type without one.
	 *
	 * Where ARN Smart Vendix draws its own layout of a location on the page, the page
	 * is left to Vendix, which draws Full Width the same way and knows what it printed;
	 * the layout of the other type comes through the theme's template part
	 * (template_part()). The plugin loaded first would otherwise take the page.
	 *
	 * @param string $template Template file chosen so far.
	 * @return string
	 */
	public static function block_full_width( $template ) {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\\Elementor\\Modules\\PageTemplates\\Module' ) ) {
			return $template;
		}
		if ( ARNSMESU_Pro_Handover::draws_location( 'header' ) || ARNSMESU_Pro_Handover::draws_location( 'footer' ) ) {
			return $template;
		}
		$module = \Elementor\Plugin::$instance->modules_manager->get_modules( 'page-templates' );
		if ( ! $module ) {
			return $template;
		}
		$full_width = $module->get_template_path( \Elementor\Modules\PageTemplates\Module::TEMPLATE_HEADER_FOOTER );
		if ( wp_normalize_path( (string) $template ) !== wp_normalize_path( $full_width ) ) {
			return $template;
		}
		add_action( 'elementor/page_templates/canvas/before_content', array( __CLASS__, 'full_width_header' ) );
		add_action( 'elementor/page_templates/canvas/after_content', array( __CLASS__, 'full_width_footer' ) );
		return $module->get_template_path( \Elementor\Modules\PageTemplates\Module::TEMPLATE_CANVAS );
	}

	/** Elementor Full Width in a block theme (block_full_width()): the header above the content. */
	public static function full_width_header() {
		echo self::full_width_part( 'header' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in ARNSMESU_HF_Render, or rendered blocks of the theme.
	}

	/** Elementor Full Width in a block theme (block_full_width()): the footer below the content. */
	public static function full_width_footer() {
		echo self::full_width_part( 'footer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in ARNSMESU_HF_Render, or rendered blocks of the theme.
	}

	/**
	 * The layout of a type ('' once it is printed, for example at wp_body_open with
	 * "Also on blank page templates"), or else the block theme's own template part of
	 * that name, as its templates draw it.
	 *
	 * @param string $type 'header' or 'footer'.
	 * @return string
	 */
	private static function full_width_part( $type ) {
		if ( isset( self::$active[ $type ] ) ) {
			return empty( self::$printed[ $type ] ) ? self::markup( $type ) : '';
		}
		return do_blocks( '<!-- wp:template-part ' . wp_json_encode( array( 'slug' => $type ) ) . ' /-->' );
	}

	/**
	 * One "Utilities" item in the admin bar for administrators (it opens Header &
	 * Footer), with "Header: layout" and "Footer: layout" in the menu under it, each
	 * opening its layout. One short item keeps the bar on one line also in a narrow
	 * window. A long layout name is cut short in the menu, as WordPress cuts the site
	 * name, and the whole name with the rule that chose the layout shows on hover;
	 * the menu opens from the end edge of the item (arnsmesu-hf.css), so it stays in
	 * a narrow window too (Vendix 118-PHP74-03).
	 */
	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		foreach ( self::$active as $type => $layout ) {
			if ( ! $layout['post'] || ! self::shows( $type ) ) {
				continue;
			}
			if ( ! $bar->get_node( 'arnsmesu-hf' ) ) {
				$bar->add_node(
					array(
						'id'    => 'arnsmesu-hf',
						'title' => esc_html__( 'Utilities', 'arn-smart-site-utilities-for-elementor' ),
						'href'  => ARNSMESU_HF::list_url(),
					)
				);
			}
			$part = 'footer' === $type ? __( 'Footer', 'arn-smart-site-utilities-for-elementor' ) : __( 'Header', 'arn-smart-site-utilities-for-elementor' );
			$name = wp_strip_all_tags( get_the_title( $layout['post'] ) );
			/* translators: 1: "Header" or "Footer", 2: the layout name (cut short in the admin bar menu, with the rule that chose it on hover). */
			$line = __( '%1$s: %2$s', 'arn-smart-site-utilities-for-elementor' );
			$bar->add_node(
				array(
					'parent' => 'arnsmesu-hf',
					'id'     => 'arnsmesu-hf-' . $type,
					'title'  => esc_html( sprintf( $line, $part, wp_html_excerpt( $name, 30, '&hellip;' ) ) ),
					'href'   => ARNSMESU_HF::edit_url( $layout['post'] ),
					'meta'   => array(
						'title' => sprintf(
							$line,
							$part,
							sprintf(
								/* translators: 1: layout name, 2: rule that chose it. */
								__( '%1$s (%2$s)', 'arn-smart-site-utilities-for-elementor' ),
								$name,
								ARNSMESU_HF_Rules::label( $layout['rule'] )
							)
						),
					),
				)
			);
		}
	}

	/** Keep the cart count right after "add to cart" without a page reload. */
	public static function cart_fragment( $fragments ) {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			$count = (int) WC()->cart->get_cart_contents_count();
			$fragments['span.arnsmesu-hf-cart-count'] = '<span class="arnsmesu-hf-badge arnsmesu-hf-cart-count"' . ( $count ? '' : ' hidden' ) . '>' . $count . '</span>';
		}
		return $fragments;
	}
}
