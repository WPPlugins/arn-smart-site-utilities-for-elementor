<?php
/**
 * Parts of this plugin that ARN Smart Vendix (the Pro edition) takes over.
 *
 * A site that moves on to Vendix keeps the pages it built with this plugin:
 * Vendix draws this plugin's widgets under their own names and prints the SEO
 * output from this plugin's fields, and where its Header & Footer Builder draws a
 * header or footer, the layout of this plugin gives way to it, so a page never
 * shows two; the design tokens come from its Design System alone. The company
 * data, the tools, the WooCommerce tools and Media Intelligence run in Vendix
 * with the settings it copied from this plugin, so they never run twice. Vendix
 * names the parts it has taken over on
 * the arnsmesu_pro_takes_over filter, and this plugin then leaves those parts
 * to it and keeps doing everything else. When Vendix does not run (it is
 * deactivated, or it stopped running) the filter stays empty and this plugin
 * does all of its work again, so the pages never lose their widgets.
 *
 * Nothing here checks a licence or loads code of the other edition: the filters
 * and the offer of payment kinds (offer_kinds()) are the only contact.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Pro_Handover {

	const FILTER = 'arnsmesu_pro_takes_over';

	/**
	 * Filter on which ARN Smart Vendix says, while a page is printed, whether its
	 * Header & Footer Builder draws its own layout of a location (header or
	 * footer) on this page. Asked only while Vendix names "header_footer".
	 */
	const DRAWS_FILTER = 'arnsmesu_pro_draws_header_footer';

	/**
	 * Action on which a module of this plugin that keeps running while ARN Smart
	 * Vendix runs the sale service ("payments") offers its payment kinds to Vendix
	 * (offer_kinds()): kind => the arguments of ARNSMESU_Payments::register_kind(),
	 * with the callbacks of the kind's paid, cancelled and refunded events ("paid",
	 * "cancelled", "refunded"; the arguments of the events of that service).
	 */
	const OFFER_ACTION = 'arnsmesu_pro_sell_kinds';

	/** Filter on which ARN Smart Vendix says whether it sells an offered kind (sells()). */
	const SELLS_FILTER = 'arnsmesu_pro_sells';

	/** Filter on which ARN Smart Vendix gives the purchase link of an object of a kind it sells (purchase_url()). */
	const PURCHASE_FILTER = 'arnsmesu_pro_purchase_url';

	/**
	 * Parts that can be taken over:
	 * - widgets: the Elementor widgets of this plugin are not registered;
	 * - news: nor are the news widgets, and the reads and the corrections of posts do
	 *   not start (Vendix names it while its newspaper module runs);
	 * - seo: SEO metadata, Schema, the sitemap and the page analysis stay off;
	 * - header_footer: Vendix answers, page by page and location by location, whether
	 *   its Header & Footer Builder draws there (draws_location()); where it does, the
	 *   layout of this plugin is not printed, elsewhere it is;
	 * - design: the Design System prints nothing (Vendix prints the same --vendix-*
	 *   tokens from its own Design System);
	 * - company: the company shortcodes and the Elementor dynamic tag group of the
	 *   company data are not registered;
	 * - features: Quick Menu, Admin Notes, Draft Preview Links, Disable Comments and
	 *   the Site Banner with its [arnsmesu_banner] shortcode do not start;
	 * - woocommerce: Store Type, Product Identifiers, Order Limits, Quantity Discounts,
	 *   Pricing Zones, Customer Order Changes, Shipping on the Product Page, Product
	 *   Interest and Product Questions do not start;
	 * - media: Media Intelligence does not start (its screen, AJAX, and the automatic
	 *   alt text with its cron hook arnsmesu_media_auto_alt); the Media Library tab
	 *   of the AI Media page says that Vendix runs it;
	 * - forms: the forms module does not start (the ARN Form widget, its REST route,
	 *   ARN Utilities → Forms, the cleanup event and the personal data tools); Vendix
	 *   draws the widget and keeps the entries in the same table;
	 * - push: the push notifications do not start (subscribers, messages, the service
	 *   worker and the jobs); Vendix keeps them in the same tables;
	 * - payments: the single-price sale service (4.0.0) does not start; Vendix runs its
	 *   own with the same carrier products and order data. A module that keeps running
	 *   here (the bookings or the listings while the Vendix module of the same name is
	 *   off) offers its kinds to Vendix, which sells them (offer_kinds(), sells(),
	 *   purchase_url());
	 * - widgets_400: the widgets that came with 4.0.0 are not registered; Vendix 4.0.0
	 *   draws them under the same names (an older Vendix names only "widgets", so this
	 *   plugin keeps drawing them there);
	 * - order_tools: Invoices & Tracking (4.0.0) does not start (numbering, the order box,
	 *   the invoice page, the shipment on the customer's pages and e-mails) and the ARN
	 *   Checkout Steps widget is not registered; Vendix names it once it reads the
	 *   invoices of this plugin and draws that widget (the shipments are already kept in
	 *   the order meta of its Shipment Tracking).
	 * The key of every site-type module (ARNSMESU_Admin::SITE_MODULES) is an area too:
	 * Vendix names it while its own module of that key runs, and the module's boot()
	 * then starts nothing of it.
	 * Vendix names its parts on init priority 0, so the last seven and the site-type
	 * modules are asked on init priority 1 (ARNSMESU_Plugin::init_conditional_modules())
	 * and later.
	 */
	const AREAS = array( 'widgets', 'news', 'seo', 'header_footer', 'design', 'company', 'features', 'woocommerce', 'media', 'forms', 'push', 'payments', 'widgets_400', 'order_tools' );

	/** Option: the parts taken over when an administrator last opened wp-admin. */
	const SEEN = 'arnsmesu_handover_seen';

	/** @var string[]|null Answer of this request, kept once all plugins have loaded. */
	private static $areas = null;

	public static function init() {
		if ( is_admin() && ! wp_doing_ajax() ) {
			add_action( 'admin_init', array( __CLASS__, 'note_change' ) );
		}
	}

	/**
	 * When ARN Smart Vendix starts or stops drawing this plugin's widgets, the
	 * element styles Elementor keeps belong to the other plugin's widgets: they are
	 * rebuilt once, on the next admin page of an administrator.
	 *
	 * @return void
	 */
	public static function note_change() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$now = implode( ',', self::areas() );
		if ( get_option( self::SEEN, '' ) === $now ) {
			return;
		}
		update_option( self::SEEN, $now, false );
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}

	/**
	 * Whether ARN Smart Vendix has taken over a part of this plugin in this request.
	 *
	 * @param string $area One of AREAS.
	 * @return bool
	 */
	public static function handles( $area ) {
		return in_array( $area, self::areas(), true );
	}

	/**
	 * Whether ARN Smart Vendix draws its own Header & Footer layout of a location
	 * on this page. Asked while the page is printed, once both plugins have chosen
	 * their layouts for it (template_redirect); the answer is no without asking
	 * while Vendix has not named "header_footer".
	 *
	 * @param string $location 'header' or 'footer'.
	 * @return bool
	 */
	public static function draws_location( $location ) {
		if ( ! self::handles( 'header_footer' ) ) {
			return false;
		}
		return (bool) apply_filters( self::DRAWS_FILTER, false, $location ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::DRAWS_FILTER is the prefixed arnsmesu_pro_draws_header_footer.
	}

	/**
	 * Offers payment kinds of a module of this plugin to ARN Smart Vendix, while
	 * Vendix runs the sale service ("payments") and the sale service of this plugin
	 * therefore does not start. Nothing is offered otherwise.
	 *
	 * @param array $kinds Kind => arguments (OFFER_ACTION).
	 * @return void
	 */
	public static function offer_kinds( array $kinds ) {
		if ( ! self::handles( 'payments' ) ) {
			return;
		}
		do_action( self::OFFER_ACTION, $kinds ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::OFFER_ACTION is the prefixed arnsmesu_pro_sell_kinds.
	}

	/**
	 * Whether ARN Smart Vendix sells a kind offered to it (offer_kinds()) in its
	 * sale service. No without asking while Vendix has not named "payments".
	 *
	 * @param string $kind Kind.
	 * @return bool
	 */
	public static function sells( $kind ) {
		if ( ! self::handles( 'payments' ) ) {
			return false;
		}
		return (bool) apply_filters( self::SELLS_FILTER, false, $kind ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::SELLS_FILTER is the prefixed arnsmesu_pro_sells.
	}

	/**
	 * The purchase link of an object of a kind ARN Smart Vendix sells (sells()).
	 *
	 * @param string $kind      Kind.
	 * @param int    $object_id Object.
	 * @return string '' when Vendix does not sell the kind or gives no link.
	 */
	public static function purchase_url( $kind, $object_id ) {
		if ( ! self::sells( $kind ) ) {
			return '';
		}
		$url = apply_filters( self::PURCHASE_FILTER, '', $kind, absint( $object_id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::PURCHASE_FILTER is the prefixed arnsmesu_pro_purchase_url.
		return is_string( $url ) ? $url : '';
	}

	/**
	 * The parts taken over in this request.
	 *
	 * @return string[]
	 */
	public static function areas() {
		if ( null !== self::$areas ) {
			return self::$areas;
		}

		$areas = apply_filters( self::FILTER, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::FILTER is the prefixed arnsmesu_pro_takes_over.
		$areas = is_array( $areas ) ? array_values( array_intersect( array_merge( self::AREAS, array_keys( ARNSMESU_Admin::SITE_MODULES ) ), array_map( 'strval', $areas ) ) ) : array();

		// Plugins that load after this one add the filter while they load; an answer
		// given before all plugins have loaded is not kept.
		if ( did_action( 'plugins_loaded' ) ) {
			self::$areas = $areas;
		}

		return $areas;
	}
}
