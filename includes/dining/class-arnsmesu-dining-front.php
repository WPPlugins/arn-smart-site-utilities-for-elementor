<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): the menu on the site's pages — the shortcode (the
 * Elementor widget ARNSMESU_Dining_Widget_Menu prints the same), the filters, the option
 * window, the print view, the templates and the assets.
 *
 * Shortcode: [arnsmesu_menu menu="" sections="" images="yes" filters="yes" layout="list"
 * order_button="yes" title_tag="h2"]. menu: a menu's slug or ID (empty: every menu in its
 * order); sections: slugs or IDs of its sections, comma separated (empty: all); layout: list or
 * grid; title_tag: the tag of the menu titles (h2–h6), sections and dishes take the next
 * levels. Without WooCommerce it prints its empty state; while the module is off, nothing.
 *
 * The menu is drawn on the server: the menu title and note, its sections, and per dish its
 * name, short description, price (a range for a dish with sizes), image, diet marks (icon and
 * text), "Contains", "May contain", "Options available", "Some options contain" and the sold
 * out badge; the allergen notice of the settings closes it. While ordering is paused or the
 * store is closed (ARNSMESU_Dining_Orders) a line above the menu says so. Filters: diets the
 * dish has and allergens it does not contain (only its own allergens count), as checkboxes;
 * the script filters at once (data-diets, data-allergens), without it the form sends
 * arnsmesu_dn_diet[] and arnsmesu_dn_free[] and the server hides the other dishes.
 *
 * "Add" opens the option window (a native dialog: modal, focus kept inside, Escape closes it)
 * with the dish's template: sizes, option groups (fieldset and legend; radio buttons for one
 * choice, checkboxes for several; their rule), a running total (shown only; the cart prices
 * the line), the note and the quantity. It sends ARNSMESU_Dining_Rest's POST dining/cart.
 * Without the script "Add" is a link to the dish's product page, whose form has the same
 * fields (ARNSMESU_Dining_Cart::product_form()).
 *
 * Print view: "Print menu" links to the same page with ?arnsmesu_dn_print=1 (and the block's
 * menu and sections); template_redirect then answers a plain document without images, with
 * the allergen lines and the notice.
 *
 * Templates: templates/dining/<name>.php, which a theme replaces with
 * arn-smart-site-utilities-for-elementor/dining/<name>.php (the child theme first); each gets
 * its data in one array, $arnsmesu_dining. Assets: HANDLE (dining.css, dining.js) registered
 * on wp_enqueue_scripts priority 5 and enqueued by the blocks that print; the stylesheet goes
 * in the head of a page whose content has the shortcode.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Front {

	/** The menu shortcode. */
	const SHORTCODE = 'arnsmesu_menu';

	/** Style and script handle of the menu. */
	const HANDLE = 'arnsmesu-dining';

	/** Style handle of the print view. */
	const PRINT_HANDLE = 'arnsmesu-dining-print';

	/** Request argument of the print view. */
	const PRINT_ARG = 'arnsmesu_dn_print';

	/** Request argument of the print view: the block's menu. */
	const MENU_ARG = 'arnsmesu_dn_menu';

	/** Request argument of the print view: the block's sections. */
	const SECTIONS_ARG = 'arnsmesu_dn_sections';

	/** Filter argument: diets a dish has. */
	const DIET_ARG = 'arnsmesu_dn_diet';

	/** Filter argument: allergens a dish does not contain. */
	const FREE_ARG = 'arnsmesu_dn_free';

	/** Templates of templates/dining/. */
	const TEMPLATES = array( 'menu', 'item', 'options', 'print' );

	/** Most dishes of one menu or section. */
	const MAX_ITEMS = 200;

	/** Title tags a block may use. */
	const TITLE_TAGS = array( 'h2', 'h3', 'h4', 'h5', 'h6' );

	/** @var int Blocks printed in this request (unique element IDs). */
	private static $blocks = 0;

	/** @var bool Whether this request printed the menu's structured data. */
	private static $schema_printed = false;

	/**
	 * Every request while ARN Smart Vendix does not run the module: the shortcode, so it
	 * prints nothing (not its own text) while the module is off.
	 *
	 * @return void
	 */
	public static function boot() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * While the module runs: assets and the print view.
	 *
	 * @return void
	 */
	public static function start() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_early' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'print_view' ) );
	}

	/* Block -------------------------------------------------------------------------------- */

	/**
	 * [arnsmesu_menu].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		return self::render( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * The block's attributes with their defaults, cleaned.
	 *
	 * @param array $atts Attributes.
	 * @return array
	 */
	public static function atts( array $atts ) {
		$text = static function ( $name, $default ) use ( $atts ) {
			return isset( $atts[ $name ] ) && is_scalar( $atts[ $name ] ) ? trim( (string) $atts[ $name ] ) : $default;
		};
		$flag = static function ( $name ) use ( $text ) {
			return ! in_array( strtolower( $text( $name, 'yes' ) ), array( 'no', '0', 'false', 'off', '' ), true );
		};
		$tag = strtolower( $text( 'title_tag', 'h2' ) );
		return array(
			'menu'         => sanitize_text_field( $text( 'menu', '' ) ),
			'sections'     => sanitize_text_field( $text( 'sections', '' ) ),
			'images'       => $flag( 'images' ),
			'filters'      => $flag( 'filters' ),
			'layout'       => 'grid' === strtolower( $text( 'layout', 'list' ) ) ? 'grid' : 'list',
			'order_button' => $flag( 'order_button' ),
			'title_tag'    => in_array( $tag, self::TITLE_TAGS, true ) ? $tag : 'h2',
		);
	}

	/**
	 * The menu block (also the widget's output): '' while the module is off, the empty state
	 * without WooCommerce or without dishes.
	 *
	 * @param array $atts Attributes (atts()).
	 * @return string
	 */
	public static function render( array $atts ) {
		if ( ! ARNSMESU_Dining::switched_on() ) {
			return '';
		}
		if ( ! ARNSMESU_Dining::woo_active() ) {
			return self::empty_state( __( 'The menu is not available right now.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$atts  = self::atts( $atts );
		$menus = self::menus( $atts );
		if ( array() === $menus ) {
			return self::empty_state( __( 'There is nothing on the menu yet.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		self::$blocks++;
		$uid      = 'arnsmesu-dn-' . self::$blocks;
		$selected = $atts['filters'] ? self::selected_filters() : array(
			'diets' => array(),
			'free'  => array(),
		);
		$shown    = self::apply_filters( $menus, $selected );
		self::enqueue( true );

		$html = self::template(
			'menu',
			array(
				'uid'      => $uid,
				'atts'     => $atts,
				'menus'    => $menus,
				'filters'  => $atts['filters'] ? self::filter_terms( $menus ) : array(),
				'selected' => $selected,
				'shown'    => $shown,
				'form'     => self::form_target( self::page_url() ),
				'print'    => ! empty( ARNSMESU_Dining::setting( 'print' ) ) ? self::print_url( $atts ) : '',
				'notice'   => (string) ARNSMESU_Dining::setting( 'allergen_notice' ),
				'note'     => ! empty( ARNSMESU_Dining::setting( 'notes' ) ),
				'note_max' => (int) ARNSMESU_Dining::setting( 'note_max' ),
				'banner'   => ARNSMESU_Dining_Orders::banner(),
			)
		);
		if ( ! self::$schema_printed ) {
			self::$schema_printed = true;
			$html                .= ARNSMESU_Dining_Schema::script( $menus, self::page_title() );
		}
		return $html;
	}

	/**
	 * The paragraph of a block that has nothing to show.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function empty_state( $text ) {
		return '<div class="arnsmesu-dn-menu arnsmesu-dn-menu--empty"><p class="arnsmesu-dn-empty-state">' . esc_html( $text ) . '</p></div>';
	}

	/* Data --------------------------------------------------------------------------------- */

	/**
	 * The menus of a block with their sections and dishes; menus and sections without a dish
	 * are left out.
	 *
	 * @param array $atts Attributes (atts()).
	 * @return array[] Each: term, title, note, image (attachment ID), items, sections (each:
	 *                 term, title, note, image, items). Items are item() arrays.
	 */
	public static function menus( array $atts ) {
		if ( ! taxonomy_exists( ARNSMESU_Dining_Terms::MENU ) ) {
			return array();
		}
		if ( '' !== $atts['menu'] ) {
			$term  = ARNSMESU_Dining_Terms::menu_term( $atts['menu'] );
			$terms = null !== $term ? array( $term ) : array();
		} else {
			$terms = ARNSMESU_Dining_Terms::children( 0 );
		}
		$only = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $atts['sections'] ) ) ) as $value ) {
			$section = ARNSMESU_Dining_Terms::menu_term( $value );
			if ( null !== $section ) {
				$only[] = (int) $section->term_id;
			}
		}

		$menus = array();
		foreach ( $terms as $term ) {
			$sections = array();
			foreach ( ARNSMESU_Dining_Terms::children( (int) $term->term_id ) as $child ) {
				if ( array() !== $only && ! in_array( (int) $child->term_id, $only, true ) ) {
					continue;
				}
				$items = self::items( (int) $child->term_id, $atts );
				if ( array() !== $items ) {
					$sections[] = self::section( $child, $items );
				}
			}
			$items = array() === $only ? self::items( (int) $term->term_id, $atts ) : array();
			if ( array() === $items && array() === $sections ) {
				continue;
			}
			$menu             = self::section( $term, $items );
			$menu['sections'] = $sections;
			$menus[]          = $menu;
		}
		return $menus;
	}

	/**
	 * A menu or section with its dishes.
	 *
	 * @param WP_Term $term  Menu term.
	 * @param array[] $items Dishes (item()).
	 * @return array
	 */
	private static function section( WP_Term $term, array $items ) {
		return array(
			'term'  => $term,
			'title' => $term->name,
			'note'  => (string) get_term_meta( $term->term_id, ARNSMESU_Dining_Terms::META_NOTE, true ),
			'image' => (int) get_term_meta( $term->term_id, ARNSMESU_Dining_Terms::META_IMAGE, true ),
			'items' => $items,
		);
	}

	/**
	 * The product IDs of a menu or section (its own, not its children's), by menu order and
	 * then by name.
	 *
	 * @param int  $term_id   Menu term ID.
	 * @param bool $published Only published dishes (the site); else every dish but trashed ones (the Menu screen).
	 * @return int[]
	 */
	public static function item_ids( $term_id, $published ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'product',
				'post_status'            => $published ? 'publish' : array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'         => self::MAX_ITEMS,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'orderby'                => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The menu is a taxonomy; one query per section.
				'tax_query'              => array(
					array(
						'taxonomy'         => ARNSMESU_Dining_Terms::MENU,
						'field'            => 'term_id',
						'terms'            => (int) $term_id,
						'include_children' => false,
					),
				),
			)
		);
		return array_map( 'intval', $query->posts );
	}

	/**
	 * The dishes of a menu or section for the site.
	 *
	 * @param int   $term_id Menu term ID.
	 * @param array $atts    Attributes (atts()).
	 * @return array[] item() arrays.
	 */
	private static function items( $term_id, array $atts ) {
		$items = array();
		foreach ( self::item_ids( $term_id, true ) as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product instanceof WC_Product && 'hidden' !== $product->get_catalog_visibility() ) {
				$items[] = self::item( $product, $atts );
			}
		}
		return $items;
	}

	/**
	 * What the menu shows of a dish.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $atts    Attributes (atts()).
	 * @return array
	 */
	public static function item( WC_Product $product, array $atts ) {
		$id        = $product->get_id();
		$diets     = array();
		$allergens = ARNSMESU_Dining_Terms::of_product( $id, ARNSMESU_Dining_Terms::ALLERGEN );
		foreach ( ARNSMESU_Dining_Terms::of_product( $id, ARNSMESU_Dining_Terms::DIET ) as $key => $term ) {
			$diets[ $key ] = array(
				'name' => $term->name,
				'icon' => ARNSMESU_Dining_Terms::clean_icon( get_term_meta( $term->term_id, ARNSMESU_Dining_Terms::META_ICON, true ) ),
			);
		}
		$has_options      = ARNSMESU_Dining_Options::has_options( $product );
		$option_allergens = array();
		if ( $has_options ) {
			foreach ( ARNSMESU_Dining_Options::choice_allergens( $product ) as $key ) {
				$term = ARNSMESU_Dining_Terms::by_key( ARNSMESU_Dining_Terms::ALLERGEN, $key );
				if ( null !== $term && ! isset( $allergens[ $key ] ) ) {
					$option_allergens[ $key ] = $term->name;
				}
			}
			asort( $option_allergens );
		}
		$may_contain = array();
		foreach ( ARNSMESU_Dining_Options::may_contain( $id ) as $term ) {
			$may_contain[] = $term->name;
		}

		$sold_out   = ! $product->is_in_stock();
		$variations = $product->is_type( 'variable' ) ? self::variations( $product ) : array();
		$orderable  = $atts['order_button'] && ! $sold_out && $product->is_purchasable()
			&& ( $product->is_type( 'simple' ) || array() !== $variations );

		return array(
			'id'               => $id,
			'name'             => $product->get_name(),
			'url'              => $product->get_permalink(),
			'description'      => $product->get_short_description(),
			'price_html'       => $product->get_price_html(),
			'price_text'       => self::price_text( $product ),
			'price'            => array() !== $variations ? $variations[0]['price'] : (float) wc_get_price_to_display( $product ),
			'image'            => $atts['images'] ? (int) $product->get_image_id() : 0,
			'diets'            => $diets,
			'allergens'        => wp_list_pluck( $allergens, 'name' ),
			'may_contain'      => $may_contain,
			'has_options'      => $has_options,
			'option_allergens' => $option_allergens,
			'groups'           => $has_options ? ARNSMESU_Dining_Options::groups( $product ) : array(),
			'variations'       => $variations,
			'sold_out'         => $sold_out,
			'orderable'        => $orderable,
		);
	}

	/**
	 * The price of a dish as plain text: its price, or the range of its sizes.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private static function price_text( WC_Product $product ) {
		if ( $product instanceof WC_Product_Variable ) {
			$min = (float) $product->get_variation_price( 'min', true );
			$max = (float) $product->get_variation_price( 'max', true );
			if ( $min !== $max ) {
				/* translators: 1: lowest price, 2: highest price. */
				return sprintf( __( '%1$s – %2$s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Dining_Options::plain_price( $min ), ARNSMESU_Dining_Options::plain_price( $max ) );
			}
			return ARNSMESU_Dining_Options::plain_price( $min );
		}
		return '' === $product->get_price() ? '' : ARNSMESU_Dining_Options::plain_price( wc_get_price_to_display( $product ) );
	}

	/**
	 * The sizes of a variable dish the window offers: purchasable variations in stock with
	 * every attribute set.
	 *
	 * @param WC_Product $product Variable product.
	 * @return array[] Each: id, label, price (shown), price_text.
	 */
	private static function variations( WC_Product $product ) {
		$list = array();
		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation instanceof WC_Product_Variation || ! $variation->is_purchasable() || ! $variation->is_in_stock() || in_array( '', $variation->get_variation_attributes(), true ) ) {
				continue;
			}
			$price  = (float) wc_get_price_to_display( $variation );
			$list[] = array(
				'id'         => $variation->get_id(),
				'label'      => wc_get_formatted_variation( $variation, true, false ),
				'price'      => $price,
				'price_text' => ARNSMESU_Dining_Options::plain_price( $price ),
			);
		}
		return $list;
	}

	/* Filters -------------------------------------------------------------------------------- */

	/**
	 * The diets and allergens the dishes of a block carry, for its filters.
	 *
	 * @param array[] $menus Menus (menus()).
	 * @return array array( 'diets' => key => name, 'allergens' => key => name ).
	 */
	private static function filter_terms( array $menus ) {
		$diets     = array();
		$allergens = array();
		foreach ( self::all_items( $menus ) as $item ) {
			foreach ( $item['diets'] as $key => $diet ) {
				$diets[ $key ] = $diet['name'];
			}
			$allergens += $item['allergens'];
		}
		asort( $diets );
		asort( $allergens );
		return array(
			'diets'     => $diets,
			'allergens' => $allergens,
		);
	}

	/**
	 * Every dish of a block's menus.
	 *
	 * @param array[] $menus Menus (menus()).
	 * @return array[]
	 */
	public static function all_items( array $menus ) {
		$items = array();
		foreach ( $menus as $menu ) {
			$items = array_merge( $items, $menu['items'] );
			foreach ( $menu['sections'] as $section ) {
				$items = array_merge( $items, $section['items'] );
			}
		}
		return $items;
	}

	/**
	 * The filters of this request (the form sent without the script).
	 *
	 * @return array array( 'diets' => keys, 'free' => keys ).
	 */
	private static function selected_filters() {
		$read = static function ( $name ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public filter of the page.
			$raw  = isset( $_GET[ $name ] ) && is_array( $_GET[ $name ] ) ? wp_unslash( $_GET[ $name ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each key is cleaned below.
			$keys = array();
			foreach ( $raw as $value ) {
				$key = ARNSMESU_Dining_Terms::clean_key( $value );
				if ( '' !== $key && ! in_array( $key, $keys, true ) ) {
					$keys[] = $key;
				}
			}
			return $keys;
		};
		return array(
			'diets' => $read( self::DIET_ARG ),
			'free'  => $read( self::FREE_ARG ),
		);
	}

	/**
	 * Whether a dish passes the filters: it has every chosen diet and none of the chosen
	 * allergens (its own allergens only).
	 *
	 * @param array $item     Dish (item()).
	 * @param array $selected Filters (selected_filters()).
	 * @return bool
	 */
	public static function passes( array $item, array $selected ) {
		foreach ( $selected['diets'] as $key ) {
			if ( ! isset( $item['diets'][ $key ] ) ) {
				return false;
			}
		}
		foreach ( $selected['free'] as $key ) {
			if ( isset( $item['allergens'][ $key ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The dishes that pass the filters, by product ID.
	 *
	 * @param array[] $menus    Menus (menus()).
	 * @param array   $selected Filters (selected_filters()).
	 * @return array<int,bool>
	 */
	private static function apply_filters( array $menus, array $selected ) {
		$shown = array();
		foreach ( self::all_items( $menus ) as $item ) {
			if ( self::passes( $item, $selected ) ) {
				$shown[ $item['id'] ] = true;
			}
		}
		return $shown;
	}

	/* Addresses ------------------------------------------------------------------------------ */

	/**
	 * The address of the page being shown without the module's arguments.
	 *
	 * @return string
	 */
	private static function page_url() {
		$object = get_queried_object();
		if ( $object instanceof WP_Post ) {
			return (string) get_permalink( $object );
		}
		$home = wp_parse_url( home_url( '/' ) );
		$base = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return remove_query_arg( array( self::DIET_ARG, self::FREE_ARG, self::PRINT_ARG, self::MENU_ARG, self::SECTIONS_ARG ), $base . $uri );
	}

	/**
	 * The action of a GET form to an address and the hidden fields that keep its query
	 * arguments (a GET form drops them), e.g. page_id of plain permalinks.
	 *
	 * @param string $url Address.
	 * @return array array( 'action' => address without its query, 'hidden' => name => value ).
	 */
	private static function form_target( $url ) {
		$vars   = array();
		$hidden = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $vars );
		foreach ( $vars as $name => $value ) {
			if ( is_scalar( $value ) ) {
				$hidden[ (string) $name ] = (string) $value;
			}
		}
		return array(
			'action' => (string) preg_replace( '/[?#].*$/', '', $url ),
			'hidden' => $hidden,
		);
	}

	/**
	 * The address of a block's print view.
	 *
	 * @param array $atts Attributes (atts()).
	 * @return string
	 */
	private static function print_url( array $atts ) {
		$args = array( self::PRINT_ARG => 1 );
		if ( '' !== $atts['menu'] ) {
			$args[ self::MENU_ARG ] = $atts['menu'];
		}
		if ( '' !== $atts['sections'] ) {
			$args[ self::SECTIONS_ARG ] = $atts['sections'];
		}
		return add_query_arg( urlencode_deep( $args ), self::page_url() );
	}

	/**
	 * The title of the page being shown (the name of a menu of several).
	 *
	 * @return string
	 */
	private static function page_title() {
		$object = get_queried_object();
		return $object instanceof WP_Post ? get_the_title( $object ) : get_bloginfo( 'name' );
	}

	/* Print view ------------------------------------------------------------------------------- */

	/**
	 * template_redirect: the print view of a page that shows the menu.
	 *
	 * @return void
	 */
	public static function print_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public view of the page.
		if ( ! isset( $_GET[ self::PRINT_ARG ] ) || empty( ARNSMESU_Dining::setting( 'print' ) ) || ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! self::shows_menu( $post ) ) {
			return;
		}
		$read = static function ( $name ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public view of the page.
			return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
		};
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		self::print_document(
			array(
				'menu'     => $read( self::MENU_ARG ),
				'sections' => $read( self::SECTIONS_ARG ),
			),
			get_the_title( $post ),
			(string) get_permalink( $post )
		);
		exit;
	}

	/**
	 * Whether a page shows the menu (the shortcode or the Elementor widget).
	 *
	 * @param WP_Post $post Page.
	 * @return bool
	 */
	public static function shows_menu( WP_Post $post ) {
		return has_shortcode( $post->post_content, self::SHORTCODE )
			|| false !== strpos( (string) get_post_meta( $post->ID, '_elementor_data', true ), '"arnsmesu-dn-menu"' );
	}

	/**
	 * Prints the print view of a block: a plain document without images.
	 *
	 * @param array  $atts  Attributes (menu, sections).
	 * @param string $title Title of the page.
	 * @param string $back  Address of the page.
	 * @return void
	 */
	public static function print_document( array $atts, $title, $back ) {
		$atts           = self::atts( $atts );
		$atts['images'] = false;
		if ( ! wp_style_is( self::PRINT_HANDLE, 'registered' ) ) {
			wp_register_style( self::PRINT_HANDLE, ARNSMESU_Dining::asset_url( 'css/dining-print.css' ), array(), ARNSMESU_VERSION );
		}
		self::print_template(
			'print',
			array(
				'title'  => $title,
				'back'   => $back,
				'menus'  => self::menus( $atts ),
				'notice' => (string) ARNSMESU_Dining::setting( 'allergen_notice' ),
			)
		);
	}

	/* Icons -------------------------------------------------------------------------------------- */

	/**
	 * The icon of a diet (the plugin's icon library), hidden from screen readers: the diet's
	 * name is always printed next to it. '' for no icon or an unknown one.
	 *
	 * @param string $icon Icon ID.
	 * @return string
	 */
	public static function icon( $icon ) {
		if ( '' === $icon || ! class_exists( 'ARNSMESU_Icon_Library', false ) ) {
			return '';
		}
		$svg = ARNSMESU_Icon_Library::svg_url( $icon );
		if ( '' === $svg ) {
			return '';
		}
		if ( wp_style_is( ARNSMESU_Icon_Library::BASE_HANDLE, 'registered' ) ) {
			wp_enqueue_style( ARNSMESU_Icon_Library::BASE_HANDLE );
		}
		return '<span class="arnsmesu-dn-icon arn-icon arn-icon-' . esc_attr( $icon ) . '" style="' . esc_attr( '--arn-icon-svg: url("' . $svg . '")' ) . '" aria-hidden="true"></span>';
	}

	/* Templates and assets ------------------------------------------------------------------------ */

	/**
	 * A template of templates/dining/, or the theme's copy, as a string.
	 *
	 * @param string $name Template name (TEMPLATES).
	 * @param array  $data Data, given to the template as $arnsmesu_dining.
	 * @return string
	 */
	public static function template( $name, array $data ) {
		ob_start();
		self::print_template( $name, $data );
		return (string) ob_get_clean();
	}

	/**
	 * Prints a template of templates/dining/, or the theme's copy. The template escapes its
	 * output.
	 *
	 * @param string $name Template name (TEMPLATES).
	 * @param array  $data Data, given to the template as $arnsmesu_dining.
	 * @return void
	 */
	public static function print_template( $name, array $data ) {
		if ( ! in_array( $name, self::TEMPLATES, true ) ) {
			return;
		}
		$file = locate_template( array( 'arn-smart-site-utilities-for-elementor/dining/' . $name . '.php' ) );
		if ( '' === $file ) {
			$file = ARNSMESU_PATH . 'templates/dining/' . $name . '.php';
		}
		self::include_template( $file, $data );
	}

	/**
	 * Runs a template file with its data.
	 *
	 * @param string $arnsmesu_file   Template file.
	 * @param array  $arnsmesu_dining Data of the template.
	 * @return void
	 */
	private static function include_template( $arnsmesu_file, array $arnsmesu_dining ) {
		include $arnsmesu_file;
	}

	/**
	 * wp_enqueue_scripts (priority 5): registers the stylesheet and the script.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_Dining::asset_url( 'css/dining.css' ), array(), ARNSMESU_VERSION );
		wp_register_script(
			self::HANDLE,
			ARNSMESU_Dining::asset_url( 'js/dining.js' ),
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( self::HANDLE, 'window.arnsmesuDining = ' . wp_json_encode( self::script_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
	}

	/**
	 * Settings and texts of dining.js.
	 *
	 * @return array
	 */
	private static function script_data() {
		return array(
			'rest'  => esc_url_raw( rest_url( ARNSMESU_Dining::rest_namespace() . '/dining/cart' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'money' => array(
				'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'format'   => get_woocommerce_price_format(),
				'decimals' => wc_get_price_decimals(),
				'decimal'  => wc_get_price_decimal_separator(),
				'thousand' => wc_get_price_thousand_separator(),
			),
			'text'  => array(
				'added'   => __( 'Added to your cart.', 'arn-smart-site-utilities-for-elementor' ),
				'failed'  => __( 'That did not work. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
				'choose'  => __( 'Please check your choices.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: number of dishes. */
				'shown'   => __( '%d dishes shown.', 'arn-smart-site-utilities-for-elementor' ),
				'nothing' => __( 'No dishes match your filters.', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
	}

	/**
	 * Enqueues the menu's assets for a block printed in this request (registers them first
	 * when it prints before wp_enqueue_scripts, e.g. in Elementor's editor).
	 *
	 * @param bool $script Also the script (the menu block; the product form needs only the style).
	 * @return void
	 */
	public static function enqueue( $script ) {
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::HANDLE );
		if ( $script ) {
			wp_enqueue_script( self::HANDLE );
		}
	}

	/**
	 * wp_enqueue_scripts (priority 20): the stylesheet in the head of a page whose content
	 * has the shortcode, so the menu does not jump; the classic product page of a dish too.
	 *
	 * @return void
	 */
	public static function enqueue_early() {
		$post = get_queried_object();
		if ( $post instanceof WP_Post && ( has_shortcode( $post->post_content, self::SHORTCODE ) || ( 'product' === $post->post_type && ARNSMESU_Dining_Options::has_options( $post->ID ) ) ) ) {
			wp_enqueue_style( self::HANDLE );
		}
	}
}
