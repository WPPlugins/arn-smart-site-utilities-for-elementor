<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a, f2a): the module's REST routes (namespace
 * arnsmesu/v1), registered while the module runs.
 *
 *   POST dining/cart     The menu page's option window: puts a dish into WooCommerce's cart
 *                        (product, variation, quantity 1–99, choices group ID => choice IDs,
 *                        note). Anyone, with the REST nonce (wp_rest) of the page; no rate
 *                        limit, the cart is the visitor's WooCommerce session. The choices
 *                        are checked by ARNSMESU_Dining_Options::validate(); the price is the
 *                        cart's own (ARNSMESU_Dining_Cart::calculate()). Answers the number of
 *                        items in the cart and a message; the page refreshes WooCommerce's
 *                        cart fragments itself.
 *   POST dining/soldout  The Menu screen's "Sold out" switch: WooCommerce's stock status of a
 *                        dish (every variation of a variable dish). Users who may edit
 *                        products and that product.
 *   POST dining/move     The Menu screen's arrows: moves a dish up or down in its section
 *                        (menu_order; users who may edit others' products) or a menu or
 *                        section among its siblings (_arnvx_dn_order; users who may manage
 *                        product terms).
 *   GET  dining/orders   Products → Menu orders (ARNSMESU_Dining_Order_List::poll()): the
 *                        cards of the listed orders above the order ID since, the IDs of the
 *                        open orders the list looks at and the IDs above since without a dish
 *                        of the menu. Users who may edit shop orders.
 *   POST dining/orders/<id>/complete
 *                        The list's "Complete": WooCommerce's order becomes completed (a
 *                        processing or on-hold order; an order that is already completed
 *                        answers the same). Users who may edit shop orders.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Rest {

	/** Largest quantity of one add to cart. */
	const MAX_QUANTITY = 99;

	/**
	 * While the module runs: the routes.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( did_action( 'rest_api_init' ) ) {
			self::register();
		} else {
			add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
		}
	}

	/**
	 * rest_api_init: registers the routes.
	 *
	 * @return void
	 */
	public static function register() {
		$namespace = ARNSMESU_Dining::rest_namespace();
		register_rest_route(
			$namespace,
			'/dining/cart',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'add_to_cart' ),
				'permission_callback' => array( __CLASS__, 'check_nonce' ),
				'args'                => array(
					'product'   => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'variation' => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'quantity'  => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
						'maximum' => self::MAX_QUANTITY,
					),
					'choices'   => array(
						'type'    => 'object',
						'default' => array(),
					),
					'note'      => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			$namespace,
			'/dining/soldout',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'sold_out' ),
				'permission_callback' => array( __CLASS__, 'can_edit_product' ),
				'args'                => array(
					'product'  => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'sold_out' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			$namespace,
			'/dining/move',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'move' ),
				'permission_callback' => array( __CLASS__, 'can_move' ),
				'args'                => array(
					'type'      => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'item', 'term' ),
					),
					'id'        => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'section'   => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'direction' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'up', 'down' ),
					),
				),
			)
		);
		register_rest_route(
			$namespace,
			'/dining/orders',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'orders' ),
				'permission_callback' => array( __CLASS__, 'can_edit_orders' ),
				'args'                => array(
					'since' => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
				),
			)
		);
		register_rest_route(
			$namespace,
			'/dining/orders/(?P<id>\d+)/complete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'complete_order' ),
				'permission_callback' => array( __CLASS__, 'can_edit_orders' ),
				'args'                => array(
					'id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			)
		);
	}

	/* Permissions ------------------------------------------------------------------------ */

	/**
	 * The REST nonce of the page (X-WP-Nonce header or _wpnonce), for every visitor.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function check_nonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! is_string( $nonce ) || '' === $nonce ) {
			$nonce = $request->get_param( '_wpnonce' );
		}
		if ( is_string( $nonce ) && false !== wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return true;
		}
		return new WP_Error( 'arnsmesu_dn_nonce', __( 'This page has expired. Please reload it and try again.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 403 ) );
	}

	/**
	 * Users who may edit products and the product of the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_edit_product( WP_REST_Request $request ) {
		return current_user_can( 'edit_products' ) && current_user_can( 'edit_post', (int) $request['product'] );
	}

	/**
	 * Moving dishes: users who may edit others' products (a section's order changes several);
	 * moving menus and sections: users who may manage product terms.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_move( WP_REST_Request $request ) {
		return 'term' === $request['type'] ? current_user_can( 'manage_product_terms' ) : current_user_can( 'edit_others_products' );
	}

	/**
	 * Users who may edit shop orders (WooCommerce's capability of administrators and shop
	 * managers).
	 *
	 * @return bool
	 */
	public static function can_edit_orders() {
		return current_user_can( ARNSMESU_Dining_Order_List::CAP );
	}

	/* Cart -------------------------------------------------------------------------------- */

	/**
	 * POST dining/cart.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_to_cart( WP_REST_Request $request ) {
		if ( null === WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( null === WC()->cart ) {
			return self::error( 'arnsmesu_dn_cart', __( 'The cart is not available right now.', 'arn-smart-site-utilities-for-elementor' ), 503 );
		}

		$product = wc_get_product( (int) $request['product'] );
		$dish    = self::dish( $product, (int) $request['variation'] );
		if ( is_wp_error( $dish ) ) {
			return $dish;
		}

		$choices = ARNSMESU_Dining_Options::has_options( $product ) ? ARNSMESU_Dining_Options::validate( $product, $request['choices'] ) : array();
		if ( is_wp_error( $choices ) ) {
			return $choices;
		}
		$note = ARNSMESU_Dining_Options::clean_note( $request['note'] );

		$key = WC()->cart->add_to_cart(
			$product->get_id(),
			(int) $request['quantity'],
			$dish['variation_id'],
			$dish['attributes'],
			ARNSMESU_Dining_Cart::line_data( $choices, $note )
		);
		if ( false === $key ) {
			return self::error( 'arnsmesu_dn_cart', self::cart_errors(), 400 );
		}
		return rest_ensure_response(
			array(
				'count'   => (int) WC()->cart->get_cart_contents_count(),
				/* translators: %s: name of a dish. */
				'message' => sprintf( __( '%s was added to your cart.', 'arn-smart-site-utilities-for-elementor' ), $product->get_name() ),
			)
		);
	}

	/**
	 * Checks the dish of a request: a published dish that can be bought and is in stock; for a
	 * variable dish one of its variations with every attribute set.
	 *
	 * @param WC_Product|false|null $product      Product.
	 * @param int                   $variation_id Variation ID (0 for a dish without variations).
	 * @return array|WP_Error array( 'variation_id', 'attributes' ).
	 */
	private static function dish( $product, $variation_id ) {
		$unavailable = self::error( 'arnsmesu_dn_unavailable', __( 'This dish cannot be ordered right now.', 'arn-smart-site-utilities-for-elementor' ), 400 );
		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() ) {
			return $unavailable;
		}
		if ( ! $product->is_type( 'variable' ) ) {
			if ( $variation_id > 0 || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return $unavailable;
			}
			return array(
				'variation_id' => 0,
				'attributes'   => array(),
			);
		}
		$variation = $variation_id > 0 ? wc_get_product( $variation_id ) : null;
		if ( ! $variation instanceof WC_Product_Variation || $variation->get_parent_id() !== $product->get_id() ) {
			return self::error( 'arnsmesu_dn_variation', __( 'Please choose a size first.', 'arn-smart-site-utilities-for-elementor' ), 400 );
		}
		$attributes = $variation->get_variation_attributes();
		if ( ! $variation->is_purchasable() || ! $variation->is_in_stock() || in_array( '', $attributes, true ) ) {
			return $unavailable;
		}
		return array(
			'variation_id' => $variation->get_id(),
			'attributes'   => $attributes,
		);
	}

	/**
	 * The error notices WooCommerce added while refusing a line, as one text; they are taken
	 * out of the visitor's notices.
	 *
	 * @return string
	 */
	private static function cart_errors() {
		$all    = WC()->session ? wc_get_notices() : array();
		$texts  = array();
		$errors = isset( $all['error'] ) && is_array( $all['error'] ) ? $all['error'] : array();
		foreach ( $errors as $notice ) {
			$texts[] = wp_strip_all_tags( is_array( $notice ) && isset( $notice['notice'] ) ? (string) $notice['notice'] : (string) $notice );
		}
		if ( array() !== $errors ) {
			unset( $all['error'] );
			WC()->session->set( 'wc_notices', $all );
		}
		return array() !== $texts ? implode( ' ', $texts ) : __( 'This dish could not be added to your cart.', 'arn-smart-site-utilities-for-elementor' );
	}

	/* Menu screen ------------------------------------------------------------------------------ */

	/**
	 * POST dining/soldout.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function sold_out( WP_REST_Request $request ) {
		$product = wc_get_product( (int) $request['product'] );
		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) ) {
			return self::error( 'arnsmesu_dn_product', __( 'This dish was not found.', 'arn-smart-site-utilities-for-elementor' ), 404 );
		}
		$status = $request['sold_out'] ? 'outofstock' : 'instock';
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				wc_update_product_stock_status( (int) $child_id, $status );
			}
			// WooCommerce syncs the parent of a saved variation at shutdown; the answer needs it now.
			WC_Product_Variable::sync( $product->get_id() );
		} else {
			wc_update_product_stock_status( $product->get_id(), $status );
		}
		$fresh    = wc_get_product( $product->get_id() );
		$sold_out = ! $fresh->is_in_stock();
		if ( $sold_out !== (bool) $request['sold_out'] ) {
			$message = __( 'This dish counts its stock. Change its stock quantity on the product screen instead.', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$message = $sold_out
				/* translators: %s: name of a dish. */
				? sprintf( __( '%s is sold out.', 'arn-smart-site-utilities-for-elementor' ), $fresh->get_name() )
				/* translators: %s: name of a dish. */
				: sprintf( __( '%s is available again.', 'arn-smart-site-utilities-for-elementor' ), $fresh->get_name() );
		}
		return rest_ensure_response(
			array(
				'product'  => $fresh->get_id(),
				'sold_out' => $sold_out,
				'message'  => $message,
			)
		);
	}

	/**
	 * POST dining/move.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function move( WP_REST_Request $request ) {
		$step = 'up' === $request['direction'] ? -1 : 1;
		if ( 'term' === $request['type'] ) {
			$term = get_term( (int) $request['id'], ARNSMESU_Dining_Terms::MENU );
			if ( ! $term instanceof WP_Term ) {
				return self::error( 'arnsmesu_dn_term', __( 'This menu or section was not found.', 'arn-smart-site-utilities-for-elementor' ), 404 );
			}
			$ids = array();
			foreach ( ARNSMESU_Dining_Terms::children( (int) $term->parent ) as $sibling ) {
				$ids[] = (int) $sibling->term_id;
			}
			$ids = self::swap( $ids, (int) $term->term_id, $step );
			foreach ( $ids as $index => $id ) {
				update_term_meta( $id, ARNSMESU_Dining_Terms::META_ORDER, $index + 1 );
			}
			return rest_ensure_response( array( 'order' => $ids ) );
		}

		$section = get_term( (int) $request['section'], ARNSMESU_Dining_Terms::MENU );
		$ids     = $section instanceof WP_Term ? ARNSMESU_Dining_Front::item_ids( (int) $section->term_id, false ) : array();
		if ( ! in_array( (int) $request['id'], $ids, true ) ) {
			return self::error( 'arnsmesu_dn_product', __( 'This dish is not in that section.', 'arn-smart-site-utilities-for-elementor' ), 404 );
		}
		$ids = self::swap( $ids, (int) $request['id'], $step );
		foreach ( $ids as $index => $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product && $product->get_menu_order() !== $index + 1 ) {
				$product->set_menu_order( $index + 1 );
				$product->save();
			}
		}
		return rest_ensure_response( array( 'order' => $ids ) );
	}

	/**
	 * A list with one entry moved one place up (-1) or down (1); unchanged at an end.
	 *
	 * @param int[] $ids  IDs in order.
	 * @param int   $id   ID to move.
	 * @param int   $step -1 or 1.
	 * @return int[]
	 */
	private static function swap( array $ids, $id, $step ) {
		$index = array_search( $id, $ids, true );
		$other = false === $index ? -1 : $index + $step;
		if ( $other < 0 || $other >= count( $ids ) ) {
			return $ids;
		}
		$ids[ $index ] = $ids[ $other ];
		$ids[ $other ] = $id;
		return $ids;
	}

	/* Menu orders -------------------------------------------------------------------------------- */

	/**
	 * GET dining/orders.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function orders( WP_REST_Request $request ) {
		return rest_ensure_response( ARNSMESU_Dining_Order_List::poll( (int) $request['since'] ) );
	}

	/**
	 * POST dining/orders/<id>/complete.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function complete_order( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request['id'] );
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return self::error( 'arnsmesu_dn_order', __( 'This order was not found.', 'arn-smart-site-utilities-for-elementor' ), 404 );
		}
		if ( ! $order->has_status( 'completed' ) ) {
			if ( ! $order->has_status( ARNSMESU_Dining_Order_List::STATUSES ) ) {
				return self::error( 'arnsmesu_dn_order_status', __( 'Only processing and on-hold orders can be completed here.', 'arn-smart-site-utilities-for-elementor' ), 409 );
			}
			if ( ! $order->update_status( 'completed', __( 'Completed on the Menu orders screen.', 'arn-smart-site-utilities-for-elementor' ), true ) ) {
				return self::error( 'arnsmesu_dn_order_failed', __( 'This order could not be completed. Please try again.', 'arn-smart-site-utilities-for-elementor' ), 500 );
			}
		}
		return rest_ensure_response(
			array(
				'id'      => $order->get_id(),
				/* translators: %s: order number. */
				'message' => sprintf( __( 'Order #%s is completed.', 'arn-smart-site-utilities-for-elementor' ), $order->get_order_number() ),
			)
		);
	}

	/**
	 * A REST error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $status ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
