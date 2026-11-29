<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f2a): Products → Menu orders, the kitchen's list of the
 * orders with dishes of the menu — WooCommerce's processing and on-hold orders of the last 24
 * hours (wc_get_orders(), no table of its own), oldest first, each with its mode (pickup and
 * its time, or delivery), the guest's name and note, its lines with their options and notes,
 * the total and the payment method. Users who may edit shop orders (WooCommerce's own
 * capability).
 *
 * The screen (views/orders-page.php, dining-orders.js, no library) asks
 * ARNSMESU_Dining_Rest's GET dining/orders every 10 seconds and plays a short tone for a new
 * order once "Turn on sound" was pressed (WebAudio, no sound file). Every order prints alone
 * as an 80 mm receipt (dining-receipt.css) and "Complete" completes the WooCommerce order
 * (POST dining/orders/<id>/complete).
 *
 * Refreshing (poll()): the screen sends the highest order ID it has looked at (since). The
 * answer holds the cards of the listed orders above it, the IDs of every open order the list
 * looks at (open; the screen drops the cards of the others) and the IDs above since without a
 * dish of the menu (other). An order paid after a newer one has a lower ID than since: the
 * screen finds it in open and asks again from just below it.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Order_List {

	/** Page slug. */
	const PAGE = 'arnsmesu-dining-orders';

	/** Capability of the page and its routes. */
	const CAP = 'edit_shop_orders';

	/** Handle of the page's style and script. */
	const HANDLE = 'arnsmesu-dining-orders';

	/** WooCommerce statuses of the listed orders. */
	const STATUSES = array( 'processing', 'on-hold' );

	/** Most orders the list looks at (the newest). */
	const LIMIT = 100;

	/** Seconds between two refreshes of the screen. */
	const INTERVAL = 10;

	/** @var string Hook suffix of the page. */
	private static $hook = '';

	/**
	 * While the module runs, on wp-admin requests.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * admin_menu: Products → Menu orders.
	 *
	 * @return void
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page(
			'edit.php?post_type=product',
			__( 'Menu orders', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Menu orders', 'arn-smart-site-utilities-for-elementor' ),
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * admin_enqueue_scripts: the page's style and script.
	 *
	 * @param string $hook_suffix Screen.
	 * @return void
	 */
	public static function assets( $hook_suffix ) {
		if ( '' === self::$hook || self::$hook !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( self::HANDLE, ARNSMESU_Dining::asset_url( 'css/dining-orders.css' ), array(), ARNSMESU_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			ARNSMESU_Dining::asset_url( 'js/dining-orders.js' ),
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * The page; dining-orders.js fills the list.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to open this page.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		include __DIR__ . '/views/orders-page.php';
	}

	/* List -------------------------------------------------------------------------------- */

	/**
	 * The IDs of the open orders the list looks at: processing and on-hold orders created in
	 * the last 24 hours, the newest LIMIT, newest first.
	 *
	 * @return int[]
	 */
	public static function open_ids() {
		$statuses = array();
		foreach ( self::STATUSES as $status ) {
			$statuses[] = 'wc-' . $status;
		}
		$ids = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => $statuses,
				'date_created' => '>' . ( time() - DAY_IN_SECONDS ),
				'limit'        => self::LIMIT,
				'orderby'      => 'ID',
				'order'        => 'DESC',
				'return'       => 'ids',
			)
		);
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * The answer of GET dining/orders.
	 *
	 * @param int $since The highest order ID the screen has looked at (0 for none).
	 * @return array array( 'orders' => each: id, number, html (the card; oldest first),
	 *               'open' => int[], 'other' => int[] ).
	 */
	public static function poll( $since ) {
		$since  = max( 0, (int) $since );
		$open   = self::open_ids();
		$orders = array();
		$other  = array();
		foreach ( array_reverse( $open ) as $order_id ) {
			if ( $order_id <= $since ) {
				continue;
			}
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order || ! self::has_menu_items( $order ) ) {
				$other[] = $order_id;
				continue;
			}
			$orders[] = array(
				'id'     => $order_id,
				'number' => (string) $order->get_order_number(),
				'html'   => self::card( $order ),
			);
		}
		return array(
			'orders' => $orders,
			'open'   => $open,
			'other'  => $other,
		);
	}

	/**
	 * Whether an order holds a dish of the menu.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function has_menu_items( WC_Order $order ) {
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product && ARNSMESU_Dining_Orders::is_menu_item( $item->get_product_id() ) ) {
				return true;
			}
		}
		return false;
	}

	/* Card ------------------------------------------------------------------------------- */

	/**
	 * The card of an order, which is also its receipt (views/order-card.php).
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function card( WC_Order $order ) {
		$mode  = self::mode( $order );
		$lines = self::lines( $order );
		ob_start();
		include __DIR__ . '/views/order-card.php';
		return (string) ob_get_clean();
	}

	/**
	 * The mode of an order: "Pickup: …" with its pickup time, "Delivery: …" with its shipping
	 * method, '' for an order without shipping.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function mode( WC_Order $order ) {
		$methods = array();
		$titles  = array();
		foreach ( $order->get_shipping_methods() as $shipping ) {
			$methods[] = $shipping->get_method_id();
			$titles[]  = $shipping->get_name();
		}
		$pickup = (string) $order->get_meta( ARNSMESU_Dining_Pickup::META );
		if ( '' !== $pickup || ARNSMESU_Dining_Pickup::is_pickup( $methods ) ) {
			$time = ARNSMESU_Dining_Pickup::value_label( $pickup );
			return '' !== $time
				/* translators: %s: pickup time, e.g. "As soon as possible". */
				? sprintf( __( 'Pickup: %s', 'arn-smart-site-utilities-for-elementor' ), $time )
				: __( 'Pickup', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( array() !== $methods ) {
			/* translators: %s: shipping method, e.g. Flat rate. */
			return sprintf( __( 'Delivery: %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $titles ) );
		}
		return '';
	}

	/**
	 * The lines of an order with WooCommerce's visible line meta (options, notes, sizes).
	 *
	 * @param WC_Order $order Order.
	 * @return array[] Each: quantity, name, total (price HTML), extras (each: label, text).
	 */
	private static function lines( WC_Order $order ) {
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$extras = array();
			foreach ( $item->get_formatted_meta_data() as $meta ) {
				$extras[] = array(
					'label' => wp_strip_all_tags( (string) $meta->display_key ),
					'text'  => trim( wp_strip_all_tags( (string) $meta->display_value ) ),
				);
			}
			$lines[] = array(
				'quantity' => (int) $item->get_quantity(),
				'name'     => $item->get_name(),
				'total'    => $order->get_formatted_line_subtotal( $item ),
				'extras'   => $extras,
			);
		}
		return $lines;
	}
}
