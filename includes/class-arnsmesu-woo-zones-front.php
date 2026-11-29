<?php
/**
 * Pricing zones on the store front (VDX-D-04).
 *
 * - The prices: ARNSMESU_Woo_Zones::add_filters() (WooCommerce's price getters
 *   and the variation price cache).
 * - Cached pages: every product price HTML sits in a <span data-arnsmesu-zp="ID">.
 *   A page cache keeps the prices of the zone the page was made for; when the
 *   visitor's zone is another one, assets/js/woo-zones.js asks for the prices
 *   of the products on the page in one wc-ajax request (no nonce: the answer is
 *   public prices, never cached) and swaps them in, the variations of the
 *   page's product too. A visitor whose zone is the page's sends nothing; the
 *   zone found last is kept in the cookie arnvx_zone_auto for that check only
 *   (prices always follow the server's zone).
 * - The note under the price of the page's product: "Prices for Türkiye.
 *   Payment is taken in Euro (EUR).", switch "note".
 * - The zone selector: [arnsmesu_zone_selector]. A choice is the cookie
 *   arnvx_zone (a zone ID, or "0" for the store prices); links ?arnvx_zone=…
 *   set it without JavaScript.
 * - The order keeps its zone (_arnvx_zone and its name), as in ARN Smart Vendix.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Zones_Front {

	/** Handle of the stylesheet and of the script. */
	const HANDLE = 'arnsmesu-woo-zones';

	/** wc-ajax action of the prices answer (WC_AJAX::get_endpoint()). */
	const AJAX = 'arnsmesu_zone_prices';

	/** Cookie of the zone found last (the script's check only), shared with ARN Smart Vendix. */
	const AUTO_COOKIE = 'arnvx_zone_auto';

	/** Query argument of a selector link without JavaScript, shared with ARN Smart Vendix. */
	const QUERY = 'arnvx_zone';

	/** Days a choice is kept. */
	const COOKIE_DAYS = 180;

	/** Products of one prices request at most. */
	const MAX_IDS = 60;

	/** @var bool Whether this page printed a wrapped price or a selector (the script then loads). */
	private static $needed = false;

	/** @var bool Whether the price of the page's own product got its note. */
	private static $note_shown = false;

	/** @var bool Whether the prices answer is being drawn (its prices are not wrapped again). */
	private static $answering = false;

	public static function init() {
		ARNSMESU_Woo_Zones::add_filters();

		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 100, 2 );
		add_action( 'wc_ajax_' . self::AJAX, array( __CLASS__, 'answer' ) );
		add_action( 'template_redirect', array( __CLASS__, 'choose_from_link' ), 1 );
		add_shortcode( 'arnsmesu_zone_selector', array( __CLASS__, 'selector_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 15 );
		add_action( 'wp_footer', array( __CLASS__, 'enqueue_assets' ), 5 );

		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'order_zone' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'order_zone' ) );

		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( __CLASS__, 'address_entered' ) );
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( __CLASS__, 'address_entered' ) );
	}

	/**
	 * The block cart and checkout (Store API) send the address the customer
	 * entered, but mark no shipping as calculated, as the classic checkout and the
	 * cart's shipping calculator do. The address then names the zone
	 * (ARNSMESU_Woo_Zones::customer_country()) before the cart is calculated.
	 *
	 * @param WC_Customer $customer Customer of the session.
	 */
	public static function address_entered( $customer ) {
		if ( ! $customer instanceof WC_Customer ) {
			return;
		}

		if ( '' !== (string) $customer->get_shipping_country() || '' !== (string) $customer->get_billing_country() ) {
			$customer->set_calculated_shipping( true );
		}
	}

	/* Prices on the page --------------------------------------------------------------- */

	/**
	 * woocommerce_get_price_html (late): the price in its refresh wrapper, and the
	 * note under the price of the page's own product.
	 *
	 * @param string     $html    Price HTML.
	 * @param WC_Product $product Product or variation.
	 * @return string
	 */
	public static function price_html( $html, $product ) {
		if ( '' === (string) $html || ! $product instanceof WC_Product || ! ARNSMESU_Woo_Zones::applies() ) {
			return $html;
		}

		if ( self::is_page_product( $product ) ) {
			$html .= self::note_html();
		}

		// Variations are swapped by the variation form (their price HTML is in its data), not by ID.
		if ( self::$answering || $product->is_type( 'variation' ) ) {
			return $html;
		}

		self::$needed = true;

		return '<span class="arnsmesu-zp" data-arnsmesu-zp="' . esc_attr( $product->get_id() ) . '">' . $html . '</span>';
	}

	/**
	 * Whether a price is the first price of the page's own product (its summary
	 * shows it first; later prices of it on the page get no note).
	 *
	 * @param WC_Product $product Product.
	 */
	private static function is_page_product( WC_Product $product ) {
		if ( self::$note_shown || $product->is_type( 'variation' ) || ! function_exists( 'is_product' ) || ! is_product() || $product->get_id() !== get_queried_object_id() ) {
			return false;
		}

		self::$note_shown = true;

		return true;
	}

	/** The note of the zone under the price of the page's product; '' outside a zone or with the switch off. */
	private static function note_html() {
		$settings = ARNSMESU_Woo_Zones::settings();
		$zone     = ARNSMESU_Woo_Zones::current();

		if ( ! $zone || empty( $settings['note'] ) ) {
			return '';
		}

		$code  = ARNSMESU_Woo_Zones::store_currency();
		$names = get_woocommerce_currencies();
		$name  = isset( $names[ $code ] ) ? $names[ $code ] . ' (' . $code . ')' : $code;

		/* translators: %s: Name of the pricing zone, such as "Türkiye". */
		$text = sprintf( __( 'Prices for %s.', 'arn-smart-site-utilities-for-elementor' ), $zone['name'] );
		/* translators: %s: Name and code of the store currency, such as "Euro (EUR)". */
		$text .= ' ' . sprintf( __( 'Payment is taken in %s.', 'arn-smart-site-utilities-for-elementor' ), $name );

		return '<span class="arnsmesu-zone-note">' . esc_html( $text ) . '</span>';
	}

	/* The prices answer ---------------------------------------------------------------- */

	/**
	 * wc-ajax arnsmesu_zone_prices: the zone of the visitor and the price HTML of
	 * the asked products in it; with "main", also the price HTML of that
	 * product's variations and its note.
	 */
	public static function answer() {
		wc_nocache_headers();

		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' ) ) {
			wp_send_json( array( 'error' => 'method' ), 405 );
		}

		wp_send_json( self::result() );
	}

	/**
	 * The answer of answer(), apart for tests.
	 *
	 * @return array zone, label, short, prices (by ID), variations (by ID).
	 */
	public static function result() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Public prices, the same for every visitor of a zone.
		$ids  = isset( $_POST['ids'] ) && is_string( $_POST['ids'] ) ? array_slice( array_unique( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) ) ), 0, self::MAX_IDS ) : array();
		$main = isset( $_POST['main'] ) ? absint( wp_unslash( $_POST['main'] ) ) : 0;
		// phpcs:enable

		$zone   = ARNSMESU_Woo_Zones::current();
		$result = array(
			'zone'       => $zone ? $zone['id'] : ARNSMESU_Woo_Zones::STORE,
			'label'      => self::label( $zone ),
			'short'      => self::short_label( $zone ),
			'prices'     => array(),
			'variations' => array(),
		);

		self::$answering = true;

		// The page's own product first, drawn as its page draws it: with the note.
		$product = $main ? self::public_product( $main ) : null;
		if ( $product ) {
			self::page_query( $main );
			if ( in_array( $main, $ids, true ) ) {
				$ids = array_merge( array( $main ), array_values( array_diff( $ids, array( $main ) ) ) );
			}
		}

		foreach ( $ids as $id ) {
			$item = self::public_product( $id );
			if ( $item ) {
				$result['prices'][ $id ] = (string) $item->get_price_html();
			}
		}

		if ( $product && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( $variation instanceof WC_Product_Variation && $variation->variation_is_visible() ) {
					$result['variations'][ $child_id ] = (string) $variation->get_price_html();
				}
			}
		}

		self::$answering = false;

		return $result;
	}

	/**
	 * Makes the answer's query the page of a product, so its price is drawn as
	 * on that page (is_product(), the queried product: the note of the page's
	 * product).
	 *
	 * @param int $id Product ID.
	 */
	private static function page_query( $id ) {
		$query = new WP_Query(
			array(
				'post_type'      => 'product',
				'p'              => $id,
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);

		$GLOBALS['wp_query']     = $query;
		$GLOBALS['wp_the_query'] = $query;
		if ( $query->post ) {
			$GLOBALS['post'] = $query->post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The answer draws the product's page.
		}
	}

	/**
	 * A product the public may see: published and without a password.
	 *
	 * @param int $id Product ID.
	 * @return WC_Product|null
	 */
	private static function public_product( $id ) {
		$product = wc_get_product( $id );

		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() || post_password_required( $id ) ) {
			return null;
		}

		return $product;
	}

	/* The zone selector ---------------------------------------------------------------- */

	/**
	 * The name the selector shows for a zone; "Other countries" for the store prices.
	 *
	 * @param array|null $zone Zone.
	 * @return string
	 */
	public static function label( $zone ) {
		return $zone ? (string) $zone['name'] : __( 'Other countries', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The short name of a zone on phones: its country code when it has one
	 * country, otherwise its name.
	 *
	 * @param array|null $zone Zone.
	 * @return string
	 */
	public static function short_label( $zone ) {
		if ( $zone && 1 === count( (array) $zone['countries'] ) ) {
			return (string) $zone['countries'][0];
		}

		return self::label( $zone );
	}

	/** [arnsmesu_zone_selector]: the zone selector; nothing outside the store front. */
	public static function selector_shortcode() {
		return self::selector_html();
	}

	/**
	 * The zone selector: a button with the visitor's zone and the list of zones
	 * ("Other countries" last). Each item is a link that works without
	 * JavaScript (?arnvx_zone=…); the script opens the list and sets the cookie.
	 *
	 * @return string
	 */
	public static function selector_html() {
		if ( ! ARNSMESU_Woo_Zones::applies() ) {
			return '';
		}

		$zone    = ARNSMESU_Woo_Zones::current();
		$current = $zone ? $zone['id'] : ARNSMESU_Woo_Zones::STORE;
		$list_id = wp_unique_id( 'arnsmesu-zone-list-' );
		$items   = ARNSMESU_Woo_Zones::zones();
		$items[] = null;

		self::$needed = true;

		ob_start();
		?>
		<div class="arnsmesu-zone-selector" data-arnsmesu-zone-selector>
			<button type="button" class="arnsmesu-zone-selector__button" aria-haspopup="true" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>">
				<svg class="arnsmesu-zone-selector__icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" d="M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm-9 9h18M12 3c2.5 2.5 3.8 5.5 3.8 9s-1.3 6.5-3.8 9c-2.5-2.5-3.8-5.5-3.8-9s1.3-6.5 3.8-9Z"/></svg>
				<span class="arnsmesu-zone-selector__sr"><?php esc_html_e( 'Prices for:', 'arn-smart-site-utilities-for-elementor' ); ?></span>
				<span class="arnsmesu-zone-selector__label" data-arnsmesu-zone-label><?php echo esc_html( self::label( $zone ) ); ?></span>
				<span class="arnsmesu-zone-selector__short" data-arnsmesu-zone-short aria-hidden="true"><?php echo esc_html( self::short_label( $zone ) ); ?></span>
			</button>
			<div class="arnsmesu-zone-selector__menu" id="<?php echo esc_attr( $list_id ); ?>" hidden>
				<ul>
					<?php foreach ( $items as $item ) : ?>
						<?php $value = $item ? $item['id'] : ARNSMESU_Woo_Zones::STORE; ?>
						<li>
							<a href="<?php echo esc_url( add_query_arg( self::QUERY, $value ) ); ?>" rel="nofollow" data-arnsmesu-zone="<?php echo esc_attr( $value ); ?>"<?php echo $value === $current ? ' aria-current="true"' : ''; ?>><?php echo esc_html( self::label( $item ) ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="arnsmesu-zone-selector__hint">
					<?php
					/* translators: %s: Store currency code, such as EUR. */
					echo esc_html( sprintf( __( 'Prices in %s. Your choice is kept in this browser.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Woo_Zones::store_currency() ) );
					?>
				</p>
			</div>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * template_redirect: a selector link without JavaScript (?arnvx_zone=…) keeps
	 * the choice in the cookie and opens the page again without the argument.
	 */
	public static function choose_from_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A display preference of the visitor, as a language switcher's link.
		if ( ! isset( $_GET[ self::QUERY ] ) || ! ARNSMESU_Woo_Zones::applies() ) {
			return;
		}

		$value = sanitize_key( wp_unslash( $_GET[ self::QUERY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ARNSMESU_Woo_Zones::STORE === $value || ARNSMESU_Woo_Zones::zone( $value ) ) {
			self::set_cookie( ARNSMESU_Woo_Zones::COOKIE, $value );
			self::set_cookie( self::AUTO_COOKIE, '' );
		}

		wc_nocache_headers();
		wp_safe_redirect( remove_query_arg( self::QUERY ) );
		exit;
	}

	/**
	 * Sets or (empty value) removes a cookie of the zones.
	 *
	 * @param string $name  Cookie name.
	 * @param string $value Value.
	 */
	private static function set_cookie( $name, $value ) {
		if ( headers_sent() ) {
			return;
		}

		$expires = '' === $value ? time() - YEAR_IN_SECONDS : time() + self::COOKIE_DAYS * DAY_IN_SECONDS;
		setcookie(
			$name,
			$value,
			array(
				'expires'  => $expires,
				'path'     => self::cookie_path(),
				// Host-only, as the script writes it.
				'domain'   => '',
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ $name ] = $value;
	}

	/**
	 * Path of the zone cookies: the path of the site's home address, so a site in a
	 * subfolder keeps its own choice.
	 *
	 * @return string
	 */
	private static function cookie_path() {
		$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return is_string( $path ) && '' !== $path ? $path : '/';
	}

	/* Assets --------------------------------------------------------------------------- */

	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/woo-zones.css', array(), ARNSMESU_VERSION );
		wp_register_script( self::HANDLE, ARNSMESU_URL . 'assets/js/woo-zones.js', array(), ARNSMESU_VERSION, true );
	}

	/**
	 * wp_footer (early): the script and its style, only on pages that printed a
	 * wrapped price or a selector.
	 */
	public static function enqueue_assets() {
		if ( ! self::$needed || ! wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}

		$zone = ARNSMESU_Woo_Zones::current();

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuZones',
			array(
				'url'      => WC_AJAX::get_endpoint( self::AJAX ),
				'rendered' => $zone ? $zone['id'] : ARNSMESU_Woo_Zones::STORE,
				// The cart, the checkout and the account pages are never cached: their zone is the visitor's.
				'fresh'    => ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ),
				'main'     => function_exists( 'is_product' ) && is_product() ? (int) get_queried_object_id() : 0,
				'cookie'   => ARNSMESU_Woo_Zones::COOKIE,
				'auto'     => self::AUTO_COOKIE,
				'path'     => self::cookie_path(),
				'days'     => self::COOKIE_DAYS,
			)
		);
	}

	/* The order ------------------------------------------------------------------------ */

	/**
	 * woocommerce_checkout_create_order and the Store API checkout: the order
	 * keeps the zone it was priced in.
	 *
	 * @param WC_Order $order Order being placed.
	 */
	public static function order_zone( $order ) {
		$zone = $order instanceof WC_Order ? ARNSMESU_Woo_Zones::current() : null;

		if ( $zone ) {
			$order->update_meta_data( ARNSMESU_Woo_Zones::ORDER_META, $zone['id'] );
			$order->update_meta_data( ARNSMESU_Woo_Zones::ORDER_META_NAME, $zone['name'] );
		}
	}
}
