<?php
/**
 * Single-price sale (4.0.0): the carrier products. WooCommerce sells products,
 * so each payment kind is carried by one product of its own; the cart line names
 * the object paid for and takes its price from the kind (ARNSMESU_Payments_Cart).
 *
 * A carrier is made the first time a kind is bought and kept in the option
 * "arnvx_payments_carriers" (kind => product ID; also found again by its
 * "_arnvx_pay_carrier" meta when the option is gone). ARN Smart Vendix keeps its
 * carriers under the same names, so both use the same products. A carrier is:
 * - private (no shop, search, feed or sitemap shows it; the Store API does not
 *   list it) and hidden from the catalog, so it stays hidden if its status is
 *   changed by hand; woocommerce_is_purchasable lets it be bought;
 * - virtual, sold one at a time, without stock management, reviews closed, price
 *   0 (the cart line sets the real one);
 * - taxed as the kind's lines (ARNSMESU_Payments::tax_status() and tax_class():
 *   the shop's choice in the settings, else the kind's; the standard rate when
 *   the kind's class follows the object of each line);
 * - a 404 on a direct visit (also for editors), left out of every front-end
 *   search query, the WordPress sitemaps and the schema graph of this plugin;
 * - never added to the cart outside the service (woocommerce_add_to_cart_validation:
 *   the add-to-cart link, the Store API, "Order again");
 * - left out of Order Limits (arnsmesu/woo_order_limits/counts_item) and the
 *   Quantity Discounts (arnsmesu/woo_discount_rules/counts_line, answered by
 *   ARNSMESU_Payments_Cart) where those modules ask.
 * The properties are set again when a sale finds one changed by hand or its
 * kind's taxes changed.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Payments_Carrier {

	/** Option: kind => carrier product ID (autoloaded: the hooks below read it on visitor requests). */
	const OPTION = 'arnvx_payments_carriers';

	/** Product meta: the kind a product carries. */
	const META = '_arnvx_pay_carrier';

	/** Option: short lock while a carrier is made (two first sales at the same moment make one). */
	const LOCK = 'arnvx_payments_lock';

	/**
	 * The hooks that keep the carriers out of the store's lists and pages.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'add_to_cart_validation' ), 1, 2 );
		add_filter( 'arnsmesu/woo_order_limits/counts_item', array( __CLASS__, 'counts_item' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_args' ), 30, 2 );
		add_filter( 'arnsmesu_schema_graph', array( __CLASS__, 'schema_graph' ), 30, 2 );

		if ( is_admin() ) {
			add_filter( 'display_post_states', array( __CLASS__, 'post_states' ), 10, 2 );
			return;
		}
		add_action( 'pre_get_posts', array( __CLASS__, 'search_query' ) );
		add_action( 'template_redirect', array( __CLASS__, 'no_page' ), 1 );
	}

	/**
	 * The carrier products. The option is autoloaded from the first carrier on, so
	 * it is read from the autoloaded options: a store that never sold through the
	 * service runs no query for it (the service asks on every request, see
	 * ARNSMESU_Payments::register_kinds(); get_option() would ask the database for
	 * the missing option each time).
	 *
	 * @return array<string,int> Kind => product ID.
	 */
	public static function carriers() {
		$options = wp_load_alloptions();
		if ( ! isset( $options[ self::OPTION ] ) ) {
			return array();
		}
		$map   = get_option( self::OPTION, array() );
		$clean = array();
		foreach ( is_array( $map ) ? $map : array() as $kind => $product_id ) {
			if ( is_string( $kind ) && absint( $product_id ) ) {
				$clean[ $kind ] = absint( $product_id );
			}
		}
		return $clean;
	}

	/**
	 * Whether a product is a carrier: listed in the option, or (a product object)
	 * marked with the carrier meta.
	 *
	 * @param WC_Product|int $product Product or its ID.
	 * @return bool
	 */
	public static function is_carrier( $product ) {
		if ( $product instanceof WC_Product ) {
			return in_array( (int) $product->get_id(), self::carriers(), true ) || '' !== (string) $product->get_meta( self::META );
		}
		return absint( $product ) > 0 && in_array( absint( $product ), self::carriers(), true );
	}

	/**
	 * The carrier of a kind, made or repaired as needed: called when an object of
	 * the kind goes into the cart.
	 *
	 * @param string $kind Registered kind.
	 * @return int|WP_Error Product ID.
	 */
	public static function ensure( $kind ) {
		$args = ARNSMESU_Payments::kind( $kind );
		if ( ! $args ) {
			return new WP_Error( 'arnvx_pay_kind', __( 'This payment is not available.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$product_id = self::find( $kind );
		if ( ! $product_id ) {
			// A lock older than a minute is left over from a failed request.
			if ( ! ARNSMESU_Admin::take_row_lock( self::LOCK, MINUTE_IN_SECONDS ) ) {
				return new WP_Error( 'arnvx_pay_busy', __( 'Please try again in a moment.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			// Another request may have made it while this one waited.
			$product_id = self::find( $kind );
			if ( ! $product_id ) {
				$product_id = self::create( $kind, $args );
			}
			ARNSMESU_Admin::release_row_lock( self::LOCK );
		}

		$product = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product instanceof WC_Product ) {
			return new WP_Error( 'arnvx_pay_carrier', __( 'The payment could not be prepared. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( self::needs_repair( $product, $kind ) ) {
			self::apply_props( $product, $kind );
			$product->save();
		}
		return (int) $product->get_id();
	}

	/**
	 * The carrier of a kind from the option, or the first product marked for the
	 * kind when the option lost it (a full uninstall removed the option; the
	 * products stay with the orders that name them). The option follows.
	 *
	 * @param string $kind Kind.
	 * @return int Product ID, 0 for none.
	 */
	private static function find( $kind ) {
		$map = self::carriers();
		if ( isset( $map[ $kind ] ) && self::marked( $map[ $kind ], $kind ) ) {
			return $map[ $kind ];
		}

		$found = get_posts(
			array(
				'post_type'   => 'product',
				'post_status' => array( 'private', 'publish', 'draft', 'pending', 'future' ),
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs only when the option has no carrier for the kind: once per kind.
				'meta_value'  => $kind, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'fields'      => 'ids',
				'numberposts' => 1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		$product_id = $found ? (int) $found[0] : 0;

		if ( $product_id ) {
			$map[ $kind ] = $product_id;
		} else {
			unset( $map[ $kind ] );
		}
		update_option( self::OPTION, $map, true );
		return $product_id;
	}

	/**
	 * Whether a product carries a kind and is not in the trash.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $kind       Kind.
	 * @return bool
	 */
	private static function marked( $product_id, $kind ) {
		return 'product' === get_post_type( $product_id )
			&& 'trash' !== get_post_status( $product_id )
			&& get_post_meta( $product_id, self::META, true ) === $kind;
	}

	/**
	 * Makes the carrier of a kind.
	 *
	 * @param string $kind Kind.
	 * @param array  $args Kind arguments.
	 * @return int Product ID, 0 when it could not be saved.
	 */
	private static function create( $kind, array $args ) {
		$product = new WC_Product_Simple();
		/* translators: %s: Name of the payment kind. */
		$product->set_name( sprintf( __( '%s (site payments)', 'arn-smart-site-utilities-for-elementor' ), $args['label'] ) );
		$product->set_slug( 'arnvx-payment-' . $kind );
		self::apply_props( $product, $kind );
		$product->update_meta_data( self::META, $kind );
		$product_id = (int) $product->save();

		if ( $product_id ) {
			$map          = self::carriers();
			$map[ $kind ] = $product_id;
			update_option( self::OPTION, $map, true );
		}
		return $product_id;
	}

	/**
	 * The properties of a carrier.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $kind    Kind.
	 * @return void
	 */
	private static function apply_props( WC_Product $product, $kind ) {
		$product->set_status( 'private' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_virtual( true );
		$product->set_downloadable( false );
		$product->set_sold_individually( true );
		$product->set_reviews_allowed( false );
		$product->set_manage_stock( false );
		$product->set_stock_status( 'instock' );
		$product->set_regular_price( '0' );
		$product->set_sale_price( '' );
		$product->set_tax_status( ARNSMESU_Payments::tax_status( $kind ) );
		$product->set_tax_class( ARNSMESU_Payments::tax_class( $kind ) );
	}

	/**
	 * Whether a carrier was changed by hand, or its kind's taxes changed.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $kind    Kind.
	 * @return bool
	 */
	private static function needs_repair( WC_Product $product, $kind ) {
		return 'private' !== $product->get_status()
			|| 'hidden' !== $product->get_catalog_visibility()
			|| ! $product->is_virtual()
			|| $product->is_downloadable()
			|| ! $product->is_sold_individually()
			|| $product->get_reviews_allowed()
			|| $product->get_manage_stock()
			|| 'instock' !== $product->get_stock_status()
			|| '0' !== (string) $product->get_regular_price()
			|| '' !== (string) $product->get_sale_price()
			|| ARNSMESU_Payments::tax_status( $kind ) !== $product->get_tax_status()
			|| ARNSMESU_Payments::tax_class( $kind ) !== $product->get_tax_class();
	}

	/* Store rules ---------------------------------------------------------------- */

	/**
	 * woocommerce_is_purchasable: a private carrier can be bought (WooCommerce
	 * sells only published products to customers).
	 *
	 * @param bool       $purchasable Whether WooCommerce sells the product.
	 * @param WC_Product $product     Product.
	 * @return bool
	 */
	public static function purchasable( $purchasable, $product ) {
		if ( $product instanceof WC_Product && 'private' === $product->get_status() && self::is_carrier( $product ) ) {
			return true;
		}
		return $purchasable;
	}

	/**
	 * woocommerce_add_to_cart_validation (priority 1): a carrier goes into the cart
	 * only through the service, which calls WC_Cart::add_to_cart() itself. The
	 * add-to-cart link, the Store API and "Order again" are refused.
	 *
	 * @param bool $passed     Whether the product may be added.
	 * @param int  $product_id Product ID.
	 * @return bool
	 */
	public static function add_to_cart_validation( $passed, $product_id ) {
		if ( ! self::is_carrier( (int) $product_id ) ) {
			return $passed;
		}
		wc_add_notice( __( 'This item can only be paid for from its own page.', 'arn-smart-site-utilities-for-elementor' ), 'error' );
		return false;
	}

	/**
	 * arnsmesu/woo_order_limits/counts_item: payment lines do not count for the
	 * order limits.
	 *
	 * @param bool  $counts Whether the line counts.
	 * @param array $item   Cart line.
	 * @return bool
	 */
	public static function counts_item( $counts, $item ) {
		return $counts && ! ( is_array( $item ) && ( isset( $item[ ARNSMESU_Payments_Cart::KEY ] ) || ( isset( $item['product_id'] ) && self::is_carrier( (int) $item['product_id'] ) ) ) );
	}

	/**
	 * wp_sitemaps_posts_query_args (priority 30, after the sitemap settings of this
	 * plugin at 20): carriers are left out of the product sitemap whatever their
	 * status.
	 *
	 * @param array  $args      WP_Query arguments.
	 * @param string $post_type Post type of the sitemap.
	 * @return array
	 */
	public static function sitemap_args( $args, $post_type ) {
		$carriers = self::carriers();
		if ( 'product' !== $post_type || ! $carriers || ! is_array( $args ) ) {
			return $args;
		}
		$args['post__not_in'] = array_values( array_unique( array_merge( isset( $args['post__not_in'] ) ? array_map( 'intval', (array) $args['post__not_in'] ) : array(), array_values( $carriers ) ) ) );
		return $args;
	}

	/**
	 * arnsmesu_schema_graph: no schema graph of this plugin describes a carrier.
	 *
	 * @param array $data    Graph.
	 * @param int   $post_id Post the graph describes, 0 on an archive.
	 * @return array
	 */
	public static function schema_graph( $data, $post_id ) {
		if ( $post_id && self::is_carrier( (int) $post_id ) && is_array( $data ) ) {
			$data['@graph'] = array();
		}
		return $data;
	}

	/**
	 * pre_get_posts: front-end searches never list a carrier (logged-in editors
	 * would otherwise find the private product).
	 *
	 * @param WP_Query $query Query.
	 * @return void
	 */
	public static function search_query( $query ) {
		$carriers = self::carriers();
		if ( ! $carriers || ! $query instanceof WP_Query || ! $query->is_search() ) {
			return;
		}
		$excluded = array_map( 'intval', (array) $query->get( 'post__not_in' ) );
		$query->set( 'post__not_in', array_values( array_unique( array_merge( $excluded, array_values( $carriers ) ) ) ) );
	}

	/**
	 * template_redirect (priority 1): the page of a carrier is a 404, also for editors.
	 *
	 * @return void
	 */
	public static function no_page() {
		if ( ! is_singular( 'product' ) || ! self::is_carrier( (int) get_queried_object_id() ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}

	/**
	 * display_post_states: the products list names a carrier.
	 *
	 * @param string[] $states Post states.
	 * @param WP_Post  $post   Post.
	 * @return string[]
	 */
	public static function post_states( $states, $post ) {
		if ( $post instanceof WP_Post && 'product' === $post->post_type && self::is_carrier( (int) $post->ID ) ) {
			$states['arnvx-payments'] = __( 'Carries site payments (keep it)', 'arn-smart-site-utilities-for-elementor' );
		}
		return $states;
	}
}
