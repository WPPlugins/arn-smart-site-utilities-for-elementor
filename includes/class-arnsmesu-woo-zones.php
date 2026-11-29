<?php
/**
 * Pricing zones (VDX-D-04): prices per group of countries, in the store
 * currency. A zone changes the prices by a percentage, with its own rounding;
 * customers still pay in the store currency. Design: ARN Doc/Urunler/Vendix/
 * Vendix-3.0.0-2026-11-04/TASARIM-bolge-fiyat.md.
 *
 * The zone of a visitor, the first that is known:
 * 1. the zone they picked in the zone selector (cookie arnvx_zone: a zone ID,
 *    or "0" for the store prices);
 * 2. the address they entered: the saved addresses of a customer account, or
 *    the shipping address calculated in the cart or at checkout;
 * 3. WooCommerce's location while "Default customer location" is Geolocate:
 *    WC_Geolocation with a CDN country header or WooCommerce's MaxMind
 *    integration. This plugin keeps no IP database and asks no outside service.
 * A country of no zone sees the store prices.
 *
 * Settings: "zones" of the settings key "woo_currency" (ARN Utilities →
 * WooCommerce → Pricing Zones), off by default. ARN Smart Vendix keeps the same
 * zones under the same key with the same zone IDs, the same cookies and the same
 * order meta, and adds prices per product and the zone's currency next to the
 * price; this edition writes only "zones" (enabled, note, list, last_id) and its
 * zones only the fields of Vendix it uses. Nothing starts while ARN Smart Vendix
 * runs the WooCommerce tools (ARNSMESU_Pro_Handover, "woocommerce").
 *
 * The prices change only on the store front (pages, wc-ajax, the Store API and
 * the live search answer of ARN Header Search), never in wp-admin, cron,
 * WP-CLI, feeds or other REST answers. The front parts
 * (selector, refresh of cached pages, the note, the order's zone) are in
 * class-arnsmesu-woo-zones-front.php, the panel in -admin.php; both load only
 * where they are used (load()). Quantity Discounts takes its base price from
 * base_price(), so its tiers start from the zone's price. The checkout refuses a
 * cart that the zone prices take to 0 (ARNSMESU_Woo_Zero_Total, PZ-CC-03);
 * saving a zone that takes the cheapest product to 0 shows a warning.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Zones {

	/** Settings key: the pricing zones are its "zones", as in ARN Smart Vendix's Multi-Currency. */
	const TOOL = 'woo_currency';

	/** Zones at most. */
	const MAX_ZONES = 10;

	/** Lowest and highest price change of a zone, in percent. */
	const MIN_PERCENT = -90;
	const MAX_PERCENT = 300;

	/** Rounding of a changed price: none, ends in .99, whole number, nearest 0.50. */
	const ROUNDING = array( 'none', '99', 'whole', 'half' );

	/** Cookie of the zone the visitor picked (shared with ARN Smart Vendix): a zone ID, or "0" for the store prices. */
	const COOKIE = 'arnvx_zone';

	/** Value of the cookie for "Other countries": the store prices. */
	const STORE = '0';

	/** Order meta (shared with ARN Smart Vendix): the zone the order was priced in, and its name at that time. */
	const ORDER_META      = '_arnvx_zone';
	const ORDER_META_NAME = '_arnvx_zone_name';

	/** @var array|null The zones settings of this request, null before they are read. */
	private static $settings = null;

	/** @var string|null Country of WooCommerce's location in this request, null before it is asked. */
	private static $located = null;

	/** @var bool Whether the price filters are on. */
	private static $filters = false;

	/** @var bool|null Whether the request is the store front, null before it is known. */
	private static $front = null;

	/** Defaults of the settings key: only "zones" in this edition. */
	public static function default_settings() {
		return array(
			'zones' => self::default_zones(),
		);
	}

	/** Defaults of the zones. */
	public static function default_zones() {
		return array(
			'enabled' => 0,
			'note'    => 1,
			'list'    => array(),
			'last_id' => 0,
		);
	}

	/**
	 * Cleans the zones of the panel. A zone needs a name and at least one country;
	 * a country belongs to the first zone that names it. A zone keeps its ID
	 * across renames (the orders and ARN Smart Vendix name it); a new zone never
	 * takes the ID of a removed one (last_id). Without WooCommerce the countries
	 * cannot be checked, so the saved zones stay as they are. After a save the
	 * settings screen warns of a country left out of a zone because an earlier
	 * zone has it, of a named zone left without a country of its own (not
	 * saved), and, while the zones are on, of a zone whose price change and
	 * rounding take the cheapest product to 0 (warn_zero_zones()); a row without
	 * a name is a removed zone and needs no warning.
	 *
	 * @param mixed $raw Submitted or saved settings of the key ("zones" in them).
	 * @return array
	 */
	public static function sanitize_settings( $raw ) {
		$saved = self::settings();
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array(
				'zones' => $saved,
			);
		}

		$raw   = is_array( $raw ) && isset( $raw['zones'] ) && is_array( $raw['zones'] ) ? $raw['zones'] : array();
		$clean = array(
			'enabled' => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
			'note'    => ARNSMESU_Tool_UI::flag( $raw, 'note' ),
			'list'    => array(),
		);

		$known   = WC()->countries->get_countries();
		$taken   = array();
		$ids     = array();
		$rows    = isset( $raw['list'] ) && is_array( $raw['list'] ) ? array_values( $raw['list'] ) : array();
		$highest = absint( $saved['last_id'] );

		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) && is_string( $row['id'] ) && preg_match( '/^z([0-9]{1,4})$/', $row['id'], $match ) ) {
				$highest = max( $highest, (int) $match[1] );
			}
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || count( $clean['list'] ) >= self::MAX_ZONES ) {
				continue;
			}

			$name = isset( $row['name'] ) && is_string( $row['name'] ) ? trim( sanitize_text_field( $row['name'] ) ) : '';
			$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 60 ) : substr( $name, 0, 60 );
			if ( '' === $name ) {
				continue;
			}

			$countries = array();
			$left_out  = array();
			foreach ( isset( $row['countries'] ) && is_array( $row['countries'] ) ? $row['countries'] : array() as $country ) {
				$country = is_string( $country ) ? strtoupper( trim( $country ) ) : '';
				if ( ! isset( $known[ $country ] ) || in_array( $country, $countries, true ) ) {
					continue;
				}
				if ( isset( $taken[ $country ] ) ) {
					$left_out[ $country ] = $taken[ $country ];
					continue;
				}
				$taken[ $country ] = $name;
				$countries[]       = $country;
			}
			if ( ! $countries ) {
				/* translators: %s: Zone name. */
				self::warn( sprintf( __( 'The zone %s has no country of its own and was not saved.', 'arn-smart-site-utilities-for-elementor' ), $name ) );
				continue;
			}
			foreach ( $left_out as $country => $holder ) {
				/* translators: 1: Country name. 2: Zone that has the country. 3: Zone the country was left out of. */
				self::warn( sprintf( __( '%1$s is already in the zone %2$s, so it was left out of %3$s.', 'arn-smart-site-utilities-for-elementor' ), html_entity_decode( $known[ $country ], ENT_QUOTES, 'UTF-8' ), $holder, $name ) );
			}

			$id = isset( $row['id'] ) && is_string( $row['id'] ) && preg_match( '/^z[0-9]{1,4}$/', $row['id'] ) && ! isset( $ids[ $row['id'] ] ) ? $row['id'] : '';
			if ( '' === $id ) {
				++$highest;
				$id = 'z' . $highest;
			}
			$ids[ $id ] = true;

			$percent = isset( $row['percent'] ) && is_scalar( $row['percent'] ) ? str_replace( ',', '.', trim( (string) $row['percent'] ) ) : '0';
			$percent = is_numeric( $percent ) ? round( (float) $percent, 2 ) : 0.0;
			$percent = max( self::MIN_PERCENT, min( self::MAX_PERCENT, $percent ) );

			$clean['list'][] = array(
				'id'        => $id,
				'name'      => $name,
				'countries' => $countries,
				'percent'   => $percent,
				'rounding'  => isset( $row['rounding'] ) && in_array( $row['rounding'], self::ROUNDING, true ) ? $row['rounding'] : 'none',
			);
		}

		$clean['last_id'] = $highest;

		if ( $clean['enabled'] ) {
			self::warn_zero_zones( $clean['list'] );
		}

		return array(
			'zones' => $clean,
		);
	}

	/**
	 * A warning of the settings screen after a save of the panel
	 * (add_settings_error(); options.php keeps it for the screen it goes back to).
	 *
	 * @param string $text Warning.
	 */
	private static function warn( $text ) {
		static $count = 0;

		if ( function_exists( 'add_settings_error' ) ) {
			++$count;
			add_settings_error( ARNSMESU_Admin::OPTION_KEY, 'arnsmesu_zones_' . $count, esc_html( $text ), 'warning' );
		}
	}

	/**
	 * After a save of the panel, a warning for each zone whose price change and
	 * rounding take the cheapest product of the store to 0: the checkout refuses a
	 * cart that the zone prices take to 0 (ARNSMESU_Woo_Zero_Total, PZ-CC-03). A
	 * zone price never falls as the store price rises, so the cheapest product is
	 * the first to reach 0. Once per zone in a request (WordPress may sanitize a
	 * save twice).
	 *
	 * @param array[] $zones Cleaned zones.
	 */
	private static function warn_zero_zones( array $zones ) {
		static $warned = array();

		if ( ! $zones || ! function_exists( 'add_settings_error' ) ) {
			return;
		}

		$cheapest = self::cheapest_product();
		if ( ! $cheapest ) {
			return;
		}

		$product = wc_get_product( $cheapest['id'] );
		$name    = $product instanceof WC_Product ? wp_strip_all_tags( $product->get_name() ) : '#' . $cheapest['id'];

		foreach ( $zones as $zone ) {
			if ( isset( $warned[ $zone['id'] ] ) || 0.0 !== (float) self::adjust( $cheapest['price'], $zone ) ) {
				continue;
			}

			$warned[ $zone['id'] ] = true;
			/* translators: 1: Zone name. 2: Product name. */
			self::warn( sprintf( __( 'In the zone %1$s, the price change and rounding take the price of %2$s to 0, and maybe of other cheap products too. The checkout refuses a cart that the zone prices take to 0.', 'arn-smart-site-utilities-for-elementor' ), $zone['name'], $name ) );
		}
	}

	/**
	 * The cheapest published product priced above zero (store prices), from
	 * WooCommerce's product lookup table: a variable product counts with its
	 * cheapest variation.
	 *
	 * @return array{id:int,price:float}|null
	 */
	private static function cheapest_product() {
		global $wpdb;

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read when the zones are saved; WooCommerce has no API for the lowest price of the store.
			$wpdb->prepare(
				'SELECT l.product_id, l.min_price FROM %i l INNER JOIN %i p ON p.ID = l.product_id WHERE p.post_type = %s AND p.post_status = %s AND l.min_price > 0 ORDER BY l.min_price ASC, l.product_id ASC LIMIT 1',
				$wpdb->prefix . 'wc_product_meta_lookup',
				$wpdb->posts,
				'product',
				'publish'
			),
			ARRAY_A
		);

		return $row ? array(
			'id'    => (int) $row['product_id'],
			'price' => (float) $row['min_price'],
		) : null;
	}

	/**
	 * The zones settings, with the defaults. Read once per request (the price
	 * filters ask for them many times); a change of the settings option reads
	 * them again.
	 *
	 * @return array
	 */
	public static function settings() {
		if ( null !== self::$settings ) {
			return self::$settings;
		}

		$all   = ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
		$zones = isset( $all['zones'] ) && is_array( $all['zones'] ) ? $all['zones'] : array();

		self::$settings = wp_parse_args( $zones, self::default_zones() );

		foreach ( array( 'add_option_', 'update_option_', 'delete_option_' ) as $hook ) {
			if ( ! has_action( $hook . ARNSMESU_Admin::OPTION_KEY, array( __CLASS__, 'reset' ) ) ) {
				add_action( $hook . ARNSMESU_Admin::OPTION_KEY, array( __CLASS__, 'reset' ) );
			}
		}

		return self::$settings;
	}

	/** @return array[] The zones of the panel, in their order. */
	public static function zones() {
		$settings = self::settings();

		return array_values( array_filter( (array) $settings['list'], 'is_array' ) );
	}

	/**
	 * A zone by its ID.
	 *
	 * @param string $id Zone ID.
	 * @return array|null
	 */
	public static function zone( $id ) {
		foreach ( self::zones() as $zone ) {
			if ( isset( $zone['id'] ) && $zone['id'] === $id ) {
				return $zone;
			}
		}

		return null;
	}

	/** Whether the zones are switched on and there is at least one zone. */
	public static function configured() {
		$settings = self::settings();

		return ! empty( $settings['enabled'] ) && self::zones();
	}

	/**
	 * Whether zone prices may apply in this request: the zones are on,
	 * WooCommerce runs, ARN Smart Vendix does not run the WooCommerce tools, no
	 * multi-currency plugin shows another currency than the store's (WooCommerce's
	 * currency filtered away from its setting: two plugins never change the same
	 * price), and the request is the store front.
	 */
	public static function applies() {
		return self::configured()
			&& class_exists( 'WooCommerce', false )
			&& ! ARNSMESU_Pro_Handover::handles( 'woocommerce' )
			&& get_woocommerce_currency() === (string) get_option( 'woocommerce_currency', '' )
			&& self::store_front();
	}

	/**
	 * A request of the store front: a page, a wc-ajax answer or the Store API.
	 * Not wp-admin (nor its admin-ajax), cron, WP-CLI, feeds or other REST answers.
	 */
	private static function store_front() {
		if ( null !== self::$front ) {
			return self::$front;
		}

		$front = true;
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			$front = false;
		} elseif ( is_admin() ) {
			// admin-ajax of a store page (a quick view, a theme's cart) counts; admin-ajax of wp-admin does not.
			$referer = wp_doing_ajax() ? (string) wp_get_referer() : '';
			$front   = '' !== $referer && 0 !== strpos( $referer, admin_url() );
		} elseif ( self::is_rest() ) {
			$front = function_exists( 'WC' ) && method_exists( WC(), 'is_store_api_request' ) && WC()->is_store_api_request();
		}

		// A feed is known once the query ran; until then this is not kept.
		if ( $front && did_action( 'parse_query' ) && is_feed() ) {
			$front = false;
		}
		if ( did_action( 'parse_query' ) || ! $front ) {
			self::$front = $front;
		}

		return $front;
	}

	/**
	 * The live results of ARN Header Search (arnsmesu/v1/live-search) show
	 * product prices as the store pages do: that answer counts as the store
	 * front, and WooCommerce's customer of the visitor's session is loaded
	 * (WooCommerce loads it for the Store API only), so an address they entered
	 * names the zone as on the pages.
	 */
	public static function live_search_answer() {
		self::$front = true;

		if ( self::applies() && function_exists( 'wc_load_cart' ) && ! WC()->customer instanceof WC_Customer ) {
			wc_load_cart();
		}
	}

	/** A REST answer, the Store API included. */
	private static function is_rest() {
		if ( function_exists( 'wp_is_serving_rest_request' ) ) {
			return wp_is_serving_rest_request();
		}

		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/** The store currency code, such as EUR. */
	public static function store_currency() {
		return (string) get_option( 'woocommerce_currency', '' );
	}

	/* The visitor's zone -------------------------------------------------------------- */

	/**
	 * The zone of this request, or null for the store prices.
	 *
	 * @return array|null
	 */
	public static function current() {
		if ( ! self::applies() ) {
			return null;
		}

		$choice = self::chosen();
		if ( self::STORE === $choice ) {
			return null;
		}
		if ( '' !== $choice ) {
			$zone = self::zone( $choice );
			if ( $zone ) {
				return $zone;
			}
		}

		$country = self::customer_country();
		if ( '' === $country ) {
			$country = self::located_country();
		}

		return self::zone_of_country( $country );
	}

	/**
	 * The zone the visitor picked in the selector: a zone ID, STORE, or '' when
	 * they picked none (or a zone that no longer exists).
	 *
	 * @return string
	 */
	public static function chosen() {
		$value = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated

		if ( self::STORE === $value || ( '' !== $value && self::zone( $value ) ) ) {
			return $value;
		}

		return '';
	}

	/**
	 * The country of an address the customer entered: the saved shipping, else
	 * billing country of an account, or the shipping country calculated in the
	 * cart or at checkout. WooCommerce fills an empty address with its default
	 * location, which is not the customer's: it is not taken here.
	 *
	 * @return string Country code, or ''.
	 */
	public static function customer_country() {
		$customer = function_exists( 'WC' ) && WC()->customer instanceof WC_Customer ? WC()->customer : null;

		if ( $customer && $customer->has_calculated_shipping() ) {
			$country = $customer->get_shipping_country();
			if ( '' === (string) $country ) {
				$country = $customer->get_billing_country();
			}
			return strtoupper( (string) $country );
		}

		$user_id = get_current_user_id();
		if ( $user_id ) {
			foreach ( array( 'shipping_country', 'billing_country' ) as $key ) {
				$country = (string) get_user_meta( $user_id, $key, true );
				if ( '' !== $country ) {
					return strtoupper( $country );
				}
			}
		}

		return '';
	}

	/**
	 * The country of WooCommerce's location while "Default customer location"
	 * is Geolocate: a CDN country header or WooCommerce's MaxMind integration,
	 * without asking an outside service. Once per request.
	 *
	 * @return string Country code, or ''.
	 */
	public static function located_country() {
		if ( null !== self::$located ) {
			return self::$located;
		}

		self::$located = '';
		if ( self::geolocation_on() && class_exists( 'WC_Geolocation' ) ) {
			$location      = WC_Geolocation::geolocate_ip( '', false, false );
			self::$located = isset( $location['country'] ) ? strtoupper( (string) $location['country'] ) : '';
		}

		return self::$located;
	}

	/** Whether WooCommerce's "Default customer location" is Geolocate (with or without page caching support). */
	public static function geolocation_on() {
		return in_array( get_option( 'woocommerce_default_customer_address', '' ), array( 'geolocation', 'geolocation_ajax' ), true );
	}

	/**
	 * The zone that names a country.
	 *
	 * @param string $country Country code.
	 * @return array|null
	 */
	public static function zone_of_country( $country ) {
		if ( '' === (string) $country ) {
			return null;
		}

		foreach ( self::zones() as $zone ) {
			if ( in_array( $country, (array) $zone['countries'], true ) ) {
				return $zone;
			}
		}

		return null;
	}

	/** Forgets the settings, the location and the request kind of this request (a change of the settings, tests). */
	public static function reset() {
		self::$settings = null;
		self::$located  = null;
		self::$front    = null;
	}

	/* Prices -------------------------------------------------------------------------- */

	/**
	 * A store-currency amount changed by a zone's percentage and rounded as the
	 * zone says.
	 *
	 * @param string|float $amount Amount.
	 * @param array        $zone   Zone.
	 * @return string The amount in WooCommerce's decimal format, '' for an empty amount.
	 */
	public static function adjust( $amount, array $zone ) {
		if ( '' === (string) $amount || ! is_numeric( $amount ) ) {
			return '';
		}

		$value = (float) $amount * ( 100 + (float) $zone['percent'] ) / 100;

		switch ( $zone['rounding'] ) {
			case '99':
				// 31.20 and 32.00 → 31.99, 32.50 → 32.99; a price below 1 stays as it is.
				$value = $value >= 1 ? ceil( round( $value, 6 ) ) - 0.01 : $value;
				break;
			case 'whole':
				$value = round( $value );
				break;
			case 'half':
				$value = round( $value * 2 ) / 2;
				break;
		}

		// Rounded to the store's price decimals, written as WooCommerce saves prices ("55", "39.99").
		return wc_format_decimal( round( max( 0, $value ), wc_get_price_decimals() ) );
	}

	/**
	 * The regular, sale and active price of a product in a zone, from the
	 * product's own regular and sale price ("edit" context, without the price
	 * filters). The zone's sale price follows the product's sale schedule and
	 * counts only below the zone's regular price.
	 *
	 * @param WC_Product $product Product or variation.
	 * @param array      $zone    Zone.
	 * @return array regular, sale and price (strings; '' for none).
	 */
	public static function prices( WC_Product $product, array $zone ) {
		$regular = self::adjust( $product->get_regular_price( 'edit' ), $zone );
		$sale    = self::adjust( $product->get_sale_price( 'edit' ), $zone );

		if ( '' !== $sale && ( ! self::sale_running( $product ) || '' === $regular || (float) $sale >= (float) $regular ) ) {
			$sale = '';
		}

		return array(
			'regular' => $regular,
			'sale'    => $sale,
			'price'   => '' !== $sale ? $sale : $regular,
		);
	}

	/**
	 * Whether the product's sale schedule allows a sale now: no dates, or now
	 * between them (as WC_Product::is_on_sale() checks them).
	 *
	 * @param WC_Product $product Product or variation.
	 */
	private static function sale_running( WC_Product $product ) {
		$from = $product->get_date_on_sale_from( 'edit' );
		$to   = $product->get_date_on_sale_to( 'edit' );
		$now  = time();

		if ( $from && $from->getTimestamp() > $now ) {
			return false;
		}

		return ! ( $to && $to->getTimestamp() < $now );
	}

	/**
	 * The price a module takes as its base (Quantity Discounts): the saved
	 * price outside a zone; in a zone the zone's price, the lowest price of its
	 * variations in the zone for a variable product, or the price other code set
	 * on the product (that code started from the zone's price, see filtered()).
	 *
	 * @param WC_Product $product Product or variation.
	 * @return string
	 */
	public static function base_price( WC_Product $product ) {
		if ( array_key_exists( 'price', $product->get_changes() ) ) {
			return (string) $product->get_price( 'edit' );
		}

		return self::saved_price( $product );
	}

	/**
	 * The price of a product from its saved prices, in the visitor's zone of
	 * this moment: the saved price outside a zone; in a zone the zone's price,
	 * the lowest price of its variations in the zone for a variable product. A
	 * price set on the object in this request is not taken (Quantity Discounts
	 * asks again when the zone changes during the request, such as a new country
	 * at checkout).
	 *
	 * @param WC_Product $product Product or variation.
	 * @return string
	 */
	public static function saved_price( WC_Product $product ) {
		$zone = self::current();

		if ( ! $zone ) {
			$data = $product->get_data();

			return isset( $data['price'] ) ? (string) $data['price'] : '';
		}

		if ( $product->is_type( 'variable' ) ) {
			return (string) $product->get_variation_price( 'min' );
		}

		$prices = self::prices( $product, $zone );

		return $prices['price'];
	}

	/* WooCommerce price filters ------------------------------------------------------- */

	/** Turns the price filters on (store front, zones on). */
	public static function add_filters() {
		if ( self::$filters ) {
			return;
		}
		self::$filters = true;

		foreach ( array( 'woocommerce_product_get_', 'woocommerce_product_variation_get_' ) as $prefix ) {
			add_filter( $prefix . 'price', array( __CLASS__, 'filter_price' ), 50, 2 );
			add_filter( $prefix . 'regular_price', array( __CLASS__, 'filter_regular_price' ), 50, 2 );
			add_filter( $prefix . 'sale_price', array( __CLASS__, 'filter_sale_price' ), 50, 2 );
		}

		add_filter( 'woocommerce_variation_prices_price', array( __CLASS__, 'variation_price' ), 50, 2 );
		add_filter( 'woocommerce_variation_prices_regular_price', array( __CLASS__, 'variation_regular_price' ), 50, 2 );
		add_filter( 'woocommerce_variation_prices_sale_price', array( __CLASS__, 'variation_sale_price' ), 50, 2 );
		add_filter( 'woocommerce_get_variation_prices_hash', array( __CLASS__, 'prices_hash' ), 50, 2 );
	}

	/**
	 * A price getter of WooCommerce, in the visitor's zone. A value other code
	 * set on the object (a discount, a bundle, a product add-on) is kept as it is:
	 * that code started from the zone's price already.
	 *
	 * @param string     $value   Price the getter gives.
	 * @param WC_Product $product Product or variation.
	 * @param string     $kind    price, regular or sale.
	 * @return string
	 */
	private static function filtered( $value, $product, $kind ) {
		$prop = 'price' === $kind ? 'price' : $kind . '_price';

		if ( ! $product instanceof WC_Product || array_key_exists( $prop, $product->get_changes() ) ) {
			return $value;
		}

		$zone = self::current();
		if ( ! $zone || $product->is_type( 'grouped' ) ) {
			return $value;
		}

		// A variable product has no prices of its own: its price is the lowest price of its variations in the zone.
		if ( $product->is_type( 'variable' ) ) {
			return 'price' === $kind && '' !== (string) $value ? (string) $product->get_variation_price( 'min' ) : $value;
		}

		$prices = self::prices( $product, $zone );

		return $prices[ $kind ];
	}

	/**
	 * @param string     $value   Price.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function filter_price( $value, $product ) {
		return self::filtered( $value, $product, 'price' );
	}

	/**
	 * @param string     $value   Regular price.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function filter_regular_price( $value, $product ) {
		return self::filtered( $value, $product, 'regular' );
	}

	/**
	 * @param string     $value   Sale price.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function filter_sale_price( $value, $product ) {
		return self::filtered( $value, $product, 'sale' );
	}

	/**
	 * The variation prices of a variable product (its price range and the cache of it).
	 *
	 * @param string               $value     Price.
	 * @param WC_Product_Variation $variation Variation.
	 * @param string               $kind      price, regular or sale.
	 * @return string
	 */
	private static function variation_prices( $value, $variation, $kind ) {
		$zone = $variation instanceof WC_Product ? self::current() : null;
		if ( ! $zone ) {
			return $value;
		}

		$prices = self::prices( $variation, $zone );

		return $prices[ $kind ];
	}

	/**
	 * @param string               $value     Price.
	 * @param WC_Product_Variation $variation Variation.
	 * @return string
	 */
	public static function variation_price( $value, $variation ) {
		return self::variation_prices( $value, $variation, 'price' );
	}

	/**
	 * @param string               $value     Regular price.
	 * @param WC_Product_Variation $variation Variation.
	 * @return string
	 */
	public static function variation_regular_price( $value, $variation ) {
		return self::variation_prices( $value, $variation, 'regular' );
	}

	/**
	 * @param string               $value     Sale price.
	 * @param WC_Product_Variation $variation Variation.
	 * @return string
	 */
	public static function variation_sale_price( $value, $variation ) {
		return self::variation_prices( $value, $variation, 'sale' );
	}

	/**
	 * The cache key of a variable product's prices names the zone and its
	 * settings, so every zone keeps its own price range.
	 *
	 * @param array $hash Parts of the cache key.
	 * @return array
	 */
	public static function prices_hash( $hash ) {
		$zone = self::current();

		if ( $zone ) {
			$hash   = (array) $hash;
			$hash[] = 'arnsmesu-zone-' . $zone['id'] . '-' . md5( wp_json_encode( $zone ) );
		}

		return $hash;
	}

	/* The module ---------------------------------------------------------------------- */

	/**
	 * Loads one part of the module.
	 *
	 * @param string $part front or admin.
	 */
	public static function load( $part ) {
		require_once __DIR__ . '/class-arnsmesu-woo-zones-' . $part . '.php';
	}

	/**
	 * Starts the store front parts while the zones are on with a zone, WooCommerce
	 * is active and ARN Smart Vendix does not run the WooCommerce tools. They load
	 * in wp-admin too: admin-ajax of a store page counts as the store front. With
	 * the zones or WooCommerce off only the selector shortcode stays, empty.
	 */
	public static function init() {
		if ( ARNSMESU_Pro_Handover::handles( 'woocommerce' ) ) {
			return;
		}
		if ( ! class_exists( 'WooCommerce', false ) || ! self::configured() ) {
			// A selector left on a page while WooCommerce or the zones are off prints nothing, not the shortcode as text.
			add_shortcode( 'arnsmesu_zone_selector', '__return_empty_string' );
			return;
		}

		self::load( 'front' );
		ARNSMESU_Woo_Zones_Front::init();
	}

	/** The Pricing Zones panel of ARN Utilities → WooCommerce (class-arnsmesu-woo-zones-admin.php). */
	public static function render_panel() {
		self::load( 'admin' );
		ARNSMESU_Woo_Zones_Admin::render_panel();
	}
}
