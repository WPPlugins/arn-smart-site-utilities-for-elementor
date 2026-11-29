<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1b): when the dishes of the menu can be ordered.
 *
 * Ordering stops while it is paused (option PAUSED: the time it was paused, 0 while it runs)
 * and while the store is closed with no pickup time ahead (ARNSMESU_Dining_Hours,
 * ARNSMESU_Dining_Pickup::choices()). Then the dishes of the menu (products with an arnvx_menu
 * term) cannot be bought (woocommerce_is_purchasable; other products stay as they are), dishes
 * already in a cart stay there but stop the checkout with a notice
 * (woocommerce_check_cart_items: classic cart and checkout, and the Store API), and the menu
 * page shows "Online ordering is paused right now." or "We are closed. Orders open at …" above
 * the menu, which stays visible.
 *
 * Delivery minimum (setting min_delivery, 0 for none): a cart with a dish of the menu and a
 * shipping method that is not a pickup cannot be ordered under that subtotal
 * (woocommerce_check_cart_items).
 *
 * Switch: "Pause orders" / "Resume orders" in the admin bar and on Products → Menu, a GET to
 * admin-post.php with a nonce, for users who may manage WooCommerce.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Orders {

	/**
	 * Option: the time the pause ends, 0 while ordering runs (the same name and meaning as in
	 * ARN Smart Vendix, which also pauses for a while; Free pauses until resumed).
	 */
	const PAUSED = 'arnvx_dn_paused';

	/** The end of a pause until resumed (the same value as ARN Smart Vendix). */
	const UNTIL_RESUMED = 253402300799;

	/** admin-post action and nonce action of the switch. */
	const ACTION = 'arnsmesu_dn_pause';

	/** Capability of the switch. */
	const CAP = 'manage_woocommerce';

	/** @var array Whether ordering is stopped, by minute and settings (stopped()). */
	private static $stopped = array();

	/** @var bool Whether WooCommerce is loading the cart from the session. */
	private static $loading = false;

	/**
	 * While the module runs.
	 *
	 * @return void
	 */
	public static function boot() {
		add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'purchasable' ), 10, 2 );
		add_filter( 'woocommerce_variation_is_purchasable', array( __CLASS__, 'purchasable' ), 10, 2 );
		add_action( 'woocommerce_load_cart_from_session', array( __CLASS__, 'loading_starts' ) );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'loading_ends' ) );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart_items' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 90 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'toggle' ) );
	}

	/* State ------------------------------------------------------------------------------- */

	/**
	 * Whether ordering is paused.
	 *
	 * @return bool
	 */
	public static function paused() {
		return (int) get_option( self::PAUSED, 0 ) > time();
	}

	/**
	 * Pauses or resumes ordering.
	 *
	 * @param bool $pause Pause (true) or resume.
	 * @return void
	 */
	public static function set_paused( $pause ) {
		update_option( self::PAUSED, $pause ? self::UNTIL_RESUMED : 0, true );
	}

	/**
	 * Whether ordering is stopped now: paused, or closed with no pickup time ahead.
	 *
	 * @return bool
	 */
	public static function stopped() {
		$key = (int) floor( time() / MINUTE_IN_SECONDS ) . '|' . ( self::paused() ? 1 : 0 ) . '|' . md5( (string) wp_json_encode( ARNSMESU_Dining::settings() ) );
		if ( ! isset( self::$stopped[ $key ] ) ) {
			self::$stopped = array( $key => self::paused() || array() === ARNSMESU_Dining_Pickup::choices() );
		}
		return self::$stopped[ $key ];
	}

	/**
	 * The line above the menu while ordering is stopped ('' while it runs).
	 *
	 * @return string
	 */
	public static function banner() {
		if ( ! self::stopped() ) {
			return '';
		}
		if ( self::paused() ) {
			return __( 'Online ordering is paused right now.', 'arn-smart-site-utilities-for-elementor' );
		}
		$next = ARNSMESU_Dining_Hours::next_open();
		if ( null === $next ) {
			return __( 'We are closed right now.', 'arn-smart-site-utilities-for-elementor' );
		}
		$today = ARNSMESU_Dining_Hours::today();
		$time  = wp_date( (string) get_option( 'time_format' ), $next->getTimestamp() );
		if ( $next->format( 'Y-m-d' ) === $today->format( 'Y-m-d' ) ) {
			/* translators: %s: a time, e.g. 17:00. */
			return sprintf( __( 'We are closed. Orders open at %s.', 'arn-smart-site-utilities-for-elementor' ), $time );
		}
		if ( $next->format( 'Y-m-d' ) === $today->modify( '+1 day' )->format( 'Y-m-d' ) ) {
			/* translators: %s: a time, e.g. 11:00. */
			return sprintf( __( 'We are closed. Orders open tomorrow at %s.', 'arn-smart-site-utilities-for-elementor' ), $time );
		}
		/* translators: 1: a date, 2: a time. */
		return sprintf( __( 'We are closed. Orders open on %1$s at %2$s.', 'arn-smart-site-utilities-for-elementor' ), wp_date( (string) get_option( 'date_format' ), $next->getTimestamp() ), $time );
	}

	/* Dishes of the menu ------------------------------------------------------------------------- */

	/**
	 * Whether a product is a dish of the menu (it has an arnvx_menu term).
	 *
	 * @param int $product_id Product ID (the parent of a variation).
	 * @return bool
	 */
	public static function is_menu_item( $product_id ) {
		return $product_id > 0 && has_term( '', ARNSMESU_Dining_Terms::MENU, (int) $product_id );
	}

	/**
	 * Whether the cart holds a dish of the menu.
	 *
	 * @return bool
	 */
	public static function cart_has_menu_items() {
		if ( ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item['product_id'] ) && self::is_menu_item( (int) $item['product_id'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * woocommerce_is_purchasable and woocommerce_variation_is_purchasable: a dish of the menu
	 * cannot be bought while ordering is stopped. While WooCommerce loads a cart from the
	 * session it can, so the dish stays in the cart and check_cart_items() says why it cannot
	 * be ordered.
	 *
	 * @param bool       $purchasable Whether it can be bought.
	 * @param WC_Product $product     Product.
	 * @return bool
	 */
	public static function purchasable( $purchasable, $product ) {
		if ( ! $purchasable || self::$loading || ! $product instanceof WC_Product ) {
			return $purchasable;
		}
		$id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		return ! ( self::is_menu_item( $id ) && self::stopped() );
	}

	/**
	 * woocommerce_load_cart_from_session.
	 *
	 * @return void
	 */
	public static function loading_starts() {
		self::$loading = true;
	}

	/**
	 * woocommerce_cart_loaded_from_session.
	 *
	 * @return void
	 */
	public static function loading_ends() {
		self::$loading = false;
	}

	/**
	 * woocommerce_check_cart_items: a cart with a dish of the menu cannot be ordered while
	 * ordering is stopped, nor delivered under the delivery minimum.
	 *
	 * @return void
	 */
	public static function check_cart_items() {
		if ( ! self::cart_has_menu_items() ) {
			return;
		}
		if ( self::stopped() ) {
			wc_add_notice( self::banner() . ' ' . __( 'The dishes of our menu in your cart cannot be ordered until then.', 'arn-smart-site-utilities-for-elementor' ), 'error' );
			return;
		}
		$minimum = (float) ARNSMESU_Dining::setting( 'min_delivery' );
		$rates   = ARNSMESU_Dining_Pickup::session_rates();
		// The classic checkout page itself is left open, so a guest can still choose a pickup there; placing the order checks again.
		if ( $minimum <= 0 || array() === $rates || ARNSMESU_Dining_Pickup::is_pickup( $rates ) || ( is_checkout() && ! wp_doing_ajax() ) ) {
			return;
		}
		if ( (float) WC()->cart->get_displayed_subtotal() < $minimum ) {
			wc_add_notice(
				/* translators: %s: the smallest subtotal of a delivery order. */
				sprintf( __( 'Delivery orders start at %s. Add more to your cart or choose pickup.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Dining_Options::plain_price( $minimum ) ),
				'error'
			);
		}
	}

	/* Switch ------------------------------------------------------------------------------------- */

	/**
	 * The address of the switch.
	 *
	 * @param bool $pause Pause (true) or resume.
	 * @return string
	 */
	public static function toggle_url( $pause ) {
		return wp_nonce_url( add_query_arg( 'pause', $pause ? '1' : '0', admin_url( 'admin-post.php?action=' . self::ACTION ) ), self::ACTION );
	}

	/**
	 * The label of the switch.
	 *
	 * @return string
	 */
	public static function toggle_label() {
		return self::paused() ? __( 'Resume orders', 'arn-smart-site-utilities-for-elementor' ) : __( 'Pause orders', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * admin_bar_menu: "Pause orders" or "Resume orders".
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 * @return void
	 */
	public static function admin_bar( $bar ) {
		if ( ! $bar instanceof WP_Admin_Bar || ! current_user_can( self::CAP ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'arnsmesu-dn-pause',
				'title' => esc_html( self::toggle_label() ),
				'href'  => self::toggle_url( ! self::paused() ),
			)
		);
	}

	/**
	 * admin-post.php?action=arnsmesu_dn_pause: pauses or resumes ordering and goes back.
	 *
	 * @return void
	 */
	public static function toggle() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		self::set_paused( isset( $_GET['pause'] ) && '1' === sanitize_key( wp_unslash( $_GET['pause'] ) ) );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'edit.php?post_type=product&page=' . ARNSMESU_Dining_Menu_Admin::PAGE ) );
		exit;
	}
}
