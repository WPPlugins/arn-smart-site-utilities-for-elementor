<?php
/**
 * Single-price sale (4.0.0): one way for the features of this plugin to take
 * money through WooCommerce for something that is not a store product, such as
 * a paid listing, a booking or a ticket. A feature registers a "kind" (what is
 * paid for and how its price is found); the customer pays the full price of one
 * object of that kind (a post, a booking...) in WooCommerce's own cart and
 * checkout, classic or block, with any payment method of the store.
 *
 * Kinds:
 * - registered with register_kind( $kind, $args ) during the action
 *   "arnsmesu/payments/register" (init, priority 5); register_kind() describes
 *   the arguments;
 * - each kind is carried by one product of its own (ARNSMESU_Payments_Carrier):
 *   private, hidden from the shop, virtual, sold one at a time, without stock or
 *   reviews, a 404 on a direct visit, and left out of search, sitemaps and schema;
 * - purchase_url( $kind, $object_id ) is the link that puts the object into the
 *   cart (with a nonce per kind and object) and opens the checkout.
 *
 * Price trust: the price never comes from the request or the session. The kind's
 * price callback is asked again whenever the cart is loaded or its totals are
 * calculated (woocommerce_before_calculate_totals at priority 10, before the
 * Quantity Discounts at 20), at checkout, and when the order line is written
 * (ARNSMESU_Payments_Cart).
 *
 * Orders (ARNSMESU_Payments_Orders): "arnsmesu/payments/paid" fires once per
 * order line, whether WooCommerce reports the payment through payment_complete(),
 * the Processing status (not for cash on delivery, paid when Completed) or the
 * Completed status (an atomic state on the line);
 * "cancelled" on Cancelled or Failed, "refunded" on refunds. Both order stores
 * (HPOS and posts) work the same way: the order API and the order item tables.
 * Personal data: ARNSMESU_Payments_Privacy.
 *
 * Taxes: a kind registers the tax status and class of its lines; the shop may
 * choose another status and class per kind under WooCommerce → Settings → Tax
 * (ARNSMESU_Payments_Admin, option "arnsmesu_payments_taxes"), and its choice
 * wins (tax_status(), tax_class()) for the carrier, the cart and the order lines.
 * The service has no other settings.
 *
 * Shared with ARN Smart Vendix: the carrier products, the option that lists them,
 * the cart line data, the order and order item meta and the purchase link have
 * the same names there, so Vendix goes on with the same carriers, carts and
 * orders when it takes over (it names "payments" on arnsmesu_pro_takes_over while
 * its own service runs, and this one then does not start), and this plugin goes
 * on with them when Vendix stops.
 *
 * Boot: ARNSMESU_Plugin::init_conditional_modules() calls init(), which starts
 * the service only with WooCommerce active and "payments" not taken over. With no
 * kind registered and no carrier product made, it adds no hook after the
 * register step. The other files of the service load only when it runs
 * (autoload()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Payments {

	/** The one purchase mode of this plugin: the full price. */
	const MODE = 'full';

	/** Tax statuses of a kind's lines (WooCommerce's product tax statuses without "shipping only"). */
	const TAX_STATUSES = array( 'taxable', 'none' );

	/** Option: the shop's tax choices, kind => tax_status and tax_class (only what it chose). */
	const TAX_OPTION = 'arnsmesu_payments_taxes';

	/** Order meta: "yes" on an order that holds payment lines. */
	const ORDER_META = '_arnvx_pay';

	/** Order item meta: the kind of a payment line. */
	const META_KIND = '_arnvx_pay_kind';

	/** Order item meta: the object paid for. */
	const META_OBJECT = '_arnvx_pay_object';

	/** Order item meta: the purchase mode of the line ("full" for the lines of this plugin). */
	const META_MODE = '_arnvx_pay_mode';

	/** Order item meta: the full price when the order was placed (store currency). */
	const META_FULL = '_arnvx_pay_full';

	/** Order item meta: pending, paid, cancelled or refunded (ARNSMESU_Payments_Orders). */
	const META_STATE = '_arnvx_pay_state';

	/** @var array<string,array> Registered kinds: kind => arguments (see register_kind()). */
	private static $kinds = array();

	/** @var bool Whether init() started the service. */
	private static $started = false;

	/** @var bool Whether the register step ran. */
	private static $registered = false;

	/** @var bool Whether the runtime hooks are added. */
	private static $hooked = false;

	/**
	 * Starts the service while WooCommerce is active and ARN Smart Vendix does not
	 * run its own ("payments"): the register step runs on init, priority 5, so
	 * features started on init before it can listen. Called after init (a test, a
	 * late start), it runs at once.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$started || ! class_exists( 'WooCommerce', false ) || ARNSMESU_Pro_Handover::handles( 'payments' ) ) {
			return;
		}
		self::$started = true;
		spl_autoload_register( array( __CLASS__, 'autoload' ) );

		if ( did_action( 'init' ) && ! doing_action( 'init' ) ) {
			self::register_kinds();
			return;
		}
		add_action( 'init', array( __CLASS__, 'register_kinds' ), 5 );
	}

	/**
	 * Loads a part of the service from its file (class-arnsmesu-payments-<part>.php).
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		if ( 0 !== strpos( $class_name, 'ARNSMESU_Payments_' ) ) {
			return;
		}
		$file = __DIR__ . '/class-' . str_replace( '_', '-', strtolower( $class_name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * init (priority 5): the features register their kinds; the runtime hooks are
	 * added while a kind is registered or a carrier product exists (its orders
	 * keep their paid, cancelled and refunded events after a feature is turned off).
	 *
	 * @return void
	 */
	public static function register_kinds() {
		/**
		 * Register payment kinds here with ARNSMESU_Payments::register_kind().
		 *
		 * @since 4.0.0
		 */
		do_action( 'arnsmesu/payments/register' );

		self::$registered = true;
		if ( self::$kinds || ARNSMESU_Payments_Carrier::carriers() ) {
			self::hooks();
		}
	}

	/**
	 * The hooks of the cart, the orders and the carrier products.
	 *
	 * @return void
	 */
	private static function hooks() {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;

		ARNSMESU_Payments_Carrier::hooks();
		ARNSMESU_Payments_Cart::hooks();
		ARNSMESU_Payments_Orders::hooks();
		if ( is_admin() ) {
			ARNSMESU_Payments_Privacy::hooks();
			ARNSMESU_Payments_Admin::hooks();
		}
	}

	/**
	 * Registers a kind of payment. Call it during "arnsmesu/payments/register";
	 * a later call works too (the hooks are added then). Registering a kind again
	 * replaces its arguments. The arguments have the same names as in ARN Smart
	 * Vendix, so one registration serves both. While the service does not run (no
	 * WooCommerce, or Vendix runs its own) no kind is kept: the call returns false
	 * and purchase_url() gives ''.
	 *
	 * Arguments:
	 * - label (string, required): the name of the kind (cart, order lines);
	 * - description (string): one sentence about the kind;
	 * - price (callable, required): function( int $object_id, int $user_id ) that
	 *   returns the full price in the store currency (a number above 0), or a
	 *   WP_Error. Asked again at every cart calculation and at checkout;
	 * - object_type (string): post type the object must be; '' for objects that
	 *   are not posts (the kind's can_buy checks them);
	 * - can_buy (callable): function( int $object_id, int $user_id, string $mode )
	 *   that returns true or a WP_Error (shown to the customer); $mode is "full";
	 * - line_name (callable): function( int $object_id ) that returns the plain-text
	 *   name of the cart and order line; default "<label>: <post title>";
	 * - permalink (callable): function( int $object_id ) that returns the address
	 *   the line links to; default the post's permalink;
	 * - requires_login (bool): guests are sent to log in first (default false);
	 * - tax_status (string): taxable or none, the default tax status of the kind's
	 *   lines (default taxable; taxable => false, the older form, means none);
	 * - tax_class (string|callable): the default tax class of the kind's lines: a
	 *   tax class slug of the shop ('' for the standard rate, the default), or a
	 *   callback function( int $object_id ): string that returns the slug for the
	 *   object of a line (a string is always a slug, never a function name). The
	 *   shop may choose another status and class per kind under WooCommerce →
	 *   Settings → Tax; its choice wins (tax_status(), tax_class());
	 * - tax_class_locked (bool): the shop may not choose the class of this kind's
	 *   lines (default false): the settings show no class select and a class saved
	 *   for the kind is never used, so tax_class always applies; the status stays
	 *   the shop's choice;
	 * - discounts (bool): whether coupons and the store's discounts may lower the
	 *   lines of this kind (default false);
	 * - complete (bool): an order that holds only lines of such kinds becomes
	 *   Completed when paid (default true);
	 * - redirect (string): checkout or cart, where the purchase link leads (default
	 *   checkout).
	 *
	 * @param string $kind Key: 1-32 lowercase letters, digits, "_" or "-".
	 * @param array  $args Arguments.
	 * @return bool Whether the kind is registered.
	 */
	public static function register_kind( $kind, $args ) {
		if ( ! is_string( $kind ) || ! preg_match( '/^[a-z0-9_-]{1,32}$/', $kind ) ) {
			_doing_it_wrong( __METHOD__, esc_html__( 'A payment kind is 1 to 32 lowercase letters, digits, "_" or "-".', 'arn-smart-site-utilities-for-elementor' ), '4.0.0' );
			return false;
		}

		$args = wp_parse_args( is_array( $args ) ? $args : array(), self::kind_defaults() );

		/**
		 * The arguments of a payment kind as it is registered (register_kind()
		 * describes them), with their defaults: a site may change one, such as the
		 * tax status or class of a feature's lines.
		 *
		 * @since 4.0.0
		 *
		 * @param array  $args Arguments.
		 * @param string $kind Kind.
		 */
		$filtered = apply_filters( 'arnsmesu/payments/kind_args', $args, $kind );
		if ( is_array( $filtered ) ) {
			$args = wp_parse_args( $filtered, self::kind_defaults() );
		}
		if ( ! is_callable( $args['price'] ) ) {
			_doing_it_wrong( __METHOD__, esc_html__( 'A payment kind needs a "price" callback.', 'arn-smart-site-utilities-for-elementor' ), '4.0.0' );
			return false;
		}
		if ( ! self::$started ) {
			return false;
		}

		$label = is_string( $args['label'] ) ? trim( wp_strip_all_tags( $args['label'] ) ) : '';

		self::$kinds[ $kind ] = array(
			'label'            => '' !== $label ? $label : $kind,
			'description'      => is_string( $args['description'] ) ? wp_strip_all_tags( $args['description'] ) : '',
			'price'            => $args['price'],
			'object_type'      => is_string( $args['object_type'] ) ? sanitize_key( $args['object_type'] ) : '',
			'can_buy'          => is_callable( $args['can_buy'] ) ? $args['can_buy'] : null,
			'line_name'        => is_callable( $args['line_name'] ) ? $args['line_name'] : null,
			'permalink'        => is_callable( $args['permalink'] ) ? $args['permalink'] : null,
			'requires_login'   => (bool) $args['requires_login'],
			'tax_status'       => in_array( $args['tax_status'], self::TAX_STATUSES, true ) ? $args['tax_status'] : ( $args['taxable'] ? 'taxable' : 'none' ),
			'tax_class'        => self::registered_tax_class( $args['tax_class'] ),
			'tax_class_locked' => (bool) $args['tax_class_locked'],
			'discounts'        => (bool) $args['discounts'],
			'complete'         => (bool) $args['complete'],
			'redirect'         => 'cart' === $args['redirect'] ? 'cart' : 'checkout',
		);

		if ( self::$registered ) {
			self::hooks();
		}
		return true;
	}

	/**
	 * The tax class a kind registers: a slug, or a callback that is not a string.
	 *
	 * @param mixed $tax_class Registered value.
	 * @return string|callable
	 */
	private static function registered_tax_class( $tax_class ) {
		if ( is_string( $tax_class ) ) {
			return sanitize_title( $tax_class );
		}
		return is_callable( $tax_class ) ? $tax_class : '';
	}

	/**
	 * Arguments of a kind that register_kind() did not get.
	 *
	 * @return array
	 */
	private static function kind_defaults() {
		return array(
			'label'            => '',
			'description'      => '',
			'price'            => null,
			'object_type'      => '',
			'can_buy'          => null,
			'line_name'        => null,
			'permalink'        => null,
			'requires_login'   => false,
			'tax_status'       => '',
			'taxable'          => true,
			'tax_class'        => '',
			'tax_class_locked' => false,
			'discounts'        => false,
			'complete'         => true,
			'redirect'         => 'checkout',
		);
	}

	/**
	 * The registered kinds.
	 *
	 * @return array<string,array> Kind => arguments.
	 */
	public static function kinds() {
		return self::$kinds;
	}

	/**
	 * The arguments of a registered kind.
	 *
	 * @param string $kind Kind.
	 * @return array|null
	 */
	public static function kind( $kind ) {
		return is_string( $kind ) && isset( self::$kinds[ $kind ] ) ? self::$kinds[ $kind ] : null;
	}

	/**
	 * The shop's tax choices for one kind (WooCommerce → Settings → Tax): the
	 * tax_status and tax_class it chose, nothing for what it left to the kind.
	 *
	 * @param string $kind Kind.
	 * @return array
	 */
	public static function shop_taxes( $kind ) {
		$all = get_option( self::TAX_OPTION, array() );
		return is_string( $kind ) && is_array( $all ) && isset( $all[ $kind ] ) && is_array( $all[ $kind ] ) ? $all[ $kind ] : array();
	}

	/**
	 * The tax status of a kind's lines and carrier: the shop's choice when it made
	 * one, else the kind's registration (tax_status), else taxable.
	 *
	 * @param string $kind Kind.
	 * @return string taxable or none.
	 */
	public static function tax_status( $kind ) {
		$saved = self::shop_taxes( $kind );
		if ( isset( $saved['tax_status'] ) && in_array( $saved['tax_status'], self::TAX_STATUSES, true ) ) {
			return $saved['tax_status'];
		}
		$args = self::kind( $kind );
		return $args ? $args['tax_status'] : 'taxable';
	}

	/**
	 * The tax class of a kind's line, in this order:
	 * 1. the shop's choice, saved only when it made one ("standard" is the
	 *    standard rate); never for a kind registered with tax_class_locked, also
	 *    when a class was saved before it locked it;
	 * 2. the kind's registration (tax_class): a slug, or the callback asked with
	 *    the line's object; the callback is not asked for the carrier (no object),
	 *    which then takes the standard rate;
	 * 3. the standard rate.
	 * A class the shop does not have (any more) is the standard rate.
	 *
	 * @param string $kind      Kind.
	 * @param int    $object_id Object of the line; 0 for the kind's carrier.
	 * @return string Tax class slug; '' for the standard rate.
	 */
	public static function tax_class( $kind, $object_id = 0 ) {
		$saved     = self::shop_taxes( $kind );
		$args      = self::kind( $kind );
		$object_id = absint( $object_id );
		$locked    = $args && $args['tax_class_locked'];
		if ( ! $locked && isset( $saved['tax_class'] ) && is_string( $saved['tax_class'] ) && '' !== $saved['tax_class'] ) {
			$class = $saved['tax_class'];
		} elseif ( ! $args ) {
			$class = '';
		} elseif ( is_string( $args['tax_class'] ) ) {
			$class = $args['tax_class'];
		} elseif ( $object_id ) {
			$class = call_user_func( $args['tax_class'], $object_id );
		} else {
			$class = '';
		}
		$class = is_string( $class ) ? sanitize_title( $class ) : '';
		return in_array( $class, WC_Tax::get_tax_class_slugs(), true ) ? $class : '';
	}

	/**
	 * The nonce action of the purchase link of one object (the same as in ARN
	 * Smart Vendix, so a link stays good when Vendix takes over).
	 *
	 * @param string $kind      Kind.
	 * @param int    $object_id Object.
	 * @return string
	 */
	public static function nonce_action( $kind, $object_id ) {
		return 'arnvx_pay_' . $kind . '_' . absint( $object_id );
	}

	/**
	 * The link that puts an object into the cart and opens the checkout (or the
	 * cart). Every rule is checked again when the link is opened.
	 *
	 * @param string $kind      Kind.
	 * @param int    $object_id Object.
	 * @return string '' for an unknown kind or object.
	 */
	public static function purchase_url( $kind, $object_id ) {
		$object_id = absint( $object_id );
		if ( ! self::kind( $kind ) || ! $object_id ) {
			return '';
		}
		return add_query_arg(
			array(
				ARNSMESU_Payments_Cart::ARG_KIND   => $kind,
				ARNSMESU_Payments_Cart::ARG_OBJECT => $object_id,
				ARNSMESU_Payments_Cart::ARG_NONCE  => wp_create_nonce( self::nonce_action( $kind, $object_id ) ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Whether an object of a registered kind exists for the kind: a post of its
	 * post type, or any ID when the kind names none.
	 *
	 * @param array $args      Kind arguments.
	 * @param int   $object_id Object.
	 * @return bool
	 */
	private static function object_fits( array $args, $object_id ) {
		return $object_id > 0 && ( '' === $args['object_type'] || get_post_type( $object_id ) === $args['object_type'] );
	}

	/**
	 * The full price of an object: the kind's price callback, then the filter
	 * "arnsmesu/payments/price"; rounded to the store's decimals.
	 *
	 * @param string   $kind      Kind.
	 * @param int      $object_id Object.
	 * @param int|null $user_id   Buyer; the current user when null.
	 * @return float|WP_Error Price in the store currency, above 0.
	 */
	public static function price( $kind, $object_id, $user_id = null ) {
		$args      = self::kind( $kind );
		$object_id = absint( $object_id );
		if ( ! $args ) {
			return new WP_Error( 'arnvx_pay_kind', __( 'This payment is not available.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! self::object_fits( $args, $object_id ) ) {
			return new WP_Error( 'arnvx_pay_object', __( 'This item cannot be paid for.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$user_id = null === $user_id ? get_current_user_id() : absint( $user_id );

		$price = call_user_func( $args['price'], $object_id, $user_id );

		/**
		 * The full price of an object in the store currency.
		 *
		 * @since 4.0.0
		 *
		 * @param float|WP_Error $price     Price from the kind's callback.
		 * @param string         $kind      Kind.
		 * @param int            $object_id Object.
		 * @param int            $user_id   Buyer (0 for a guest).
		 */
		$price = apply_filters( 'arnsmesu/payments/price', $price, $kind, $object_id, $user_id );
		if ( is_wp_error( $price ) ) {
			return $price;
		}
		$price = is_numeric( $price ) ? round( (float) $price, wc_get_price_decimals() ) : 0.0;
		if ( $price <= 0 ) {
			return new WP_Error( 'arnvx_pay_price', __( 'This item has no price.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $price;
	}

	/**
	 * Whether a buyer may pay for an object now: the kind and object exist, a
	 * guest is allowed (requires_login), the kind's can_buy callback and the
	 * filter "arnsmesu/payments/can_buy".
	 *
	 * @param string   $kind      Kind.
	 * @param int      $object_id Object.
	 * @param int|null $user_id   Buyer; the current user when null.
	 * @return true|WP_Error
	 */
	public static function can_buy( $kind, $object_id, $user_id = null ) {
		$args      = self::kind( $kind );
		$object_id = absint( $object_id );
		$user_id   = null === $user_id ? get_current_user_id() : absint( $user_id );
		if ( ! $args ) {
			return new WP_Error( 'arnvx_pay_kind', __( 'This payment is not available.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! self::object_fits( $args, $object_id ) ) {
			return new WP_Error( 'arnvx_pay_object', __( 'This item cannot be paid for.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $args['requires_login'] && ! $user_id ) {
			return new WP_Error( 'arnvx_pay_login', __( 'Please log in to pay for this item.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$result = $args['can_buy'] ? call_user_func( $args['can_buy'], $object_id, $user_id, self::MODE ) : true;

		/**
		 * Whether a buyer may pay for an object now.
		 *
		 * @since 4.0.0
		 *
		 * @param true|WP_Error $result    Answer of the kind's callback.
		 * @param string        $kind      Kind.
		 * @param int           $object_id Object.
		 * @param int           $user_id   Buyer (0 for a guest).
		 * @param string        $mode      "full" (the full price).
		 */
		$result = apply_filters( 'arnsmesu/payments/can_buy', $result, $kind, $object_id, $user_id, self::MODE );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $result ? true : new WP_Error( 'arnvx_pay_refused', __( 'This item cannot be paid for now.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * What a cart line of an object costs now: can_buy() and price().
	 *
	 * @param string   $kind      Kind.
	 * @param int      $object_id Object.
	 * @param int|null $user_id   Buyer; the current user when null.
	 * @return array{mode:string,price:float,full:float}|WP_Error Amounts in the store currency.
	 */
	public static function quote( $kind, $object_id, $user_id = null ) {
		$allowed = self::can_buy( $kind, $object_id, $user_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		$full = self::price( $kind, $object_id, $user_id );
		if ( is_wp_error( $full ) ) {
			return $full;
		}
		return array(
			'mode'  => self::MODE,
			'price' => $full,
			'full'  => $full,
		);
	}

	/**
	 * The plain-text name of the cart and order line of an object.
	 *
	 * @param string $kind      Kind.
	 * @param int    $object_id Object.
	 * @return string
	 */
	public static function line_name( $kind, $object_id ) {
		$args      = self::kind( $kind );
		$object_id = absint( $object_id );
		if ( $args && $args['line_name'] ) {
			$name = call_user_func( $args['line_name'], $object_id );
			if ( is_string( $name ) && '' !== trim( $name ) ) {
				return wp_strip_all_tags( $name );
			}
		}
		$title = $object_id ? (string) get_post_field( 'post_title', $object_id, 'raw' ) : '';
		/* translators: 1: Name of the payment kind, 2: Title of the item paid for. */
		return sprintf( __( '%1$s: %2$s', 'arn-smart-site-utilities-for-elementor' ), $args ? $args['label'] : $kind, '' !== $title ? wp_strip_all_tags( $title ) : '#' . $object_id );
	}

	/**
	 * The address a payment line links to: the kind's permalink callback, else the
	 * permalink of a viewable post; '' for none.
	 *
	 * @param string $kind      Kind.
	 * @param int    $object_id Object.
	 * @return string
	 */
	public static function object_url( $kind, $object_id ) {
		$args      = self::kind( $kind );
		$object_id = absint( $object_id );
		if ( $args && $args['permalink'] ) {
			$url = call_user_func( $args['permalink'], $object_id );
			return is_string( $url ) ? esc_url_raw( $url ) : '';
		}
		if ( ! $object_id || ! is_post_publicly_viewable( $object_id ) ) {
			return '';
		}
		return (string) get_permalink( $object_id );
	}
}
