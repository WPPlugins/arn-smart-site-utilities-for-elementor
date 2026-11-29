<?php
/**
 * Events: the ticket box of an event (bilet-e/ONERI.md K4, K5, K44).
 *
 * The box shows the event's current date (ARNSMESU_Events_Occurrences::current()), its
 * venue, and the ticket type on sale (ARNSMESU_Events_Post_Types::sale_types()) with its
 * price, the places left and a count field; the buyer's name and e-mail address; "Add to
 * calendar". It is drawn by:
 * - the event page itself (the_content of a single event, once, unless the content
 *   already holds the shortcode),
 * - the shortcode [arnsmesu_event_tickets id="<event>"] and the Elementor widget "ARN Event
 *   Tickets" (widgets/class-arnsmesu-elementor-event-tickets.php).
 * events-front.js sends the counts to tickets/register (free) or tickets/hold (paid, then
 * the payment page) of ARNSMESU_Events_Rest. Prices shown are the event's; the server
 * counts again. Without WooCommerce a paid type is shown but cannot be chosen.
 *
 * The form is accessible: labelled fields, the types in a fieldset with a legend, the total
 * read by screen readers when it changes, errors in an alert linked to the form.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Front {

	/** Shortcode of the ticket box. */
	const SHORTCODE = 'arnsmesu_event_tickets';

	/** Handle of the stylesheet and the script. */
	const HANDLE = 'arnsmesu-events';

	/** @var int[] Events whose box this request drew. */
	private static $drawn = array();

	/**
	 * Hooks the shortcode, the event page and the assets (front end, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'append_box' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_for_content' ), 20 );
	}

	/**
	 * Registers the stylesheet and the script (loaded only where a box or list is drawn).
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/events-front.css', array(), ARNSMESU_VERSION );
		wp_register_script( self::HANDLE, ARNSMESU_URL . 'assets/js/events-front.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuEvents',
			array(
				'hold'     => ARNSMESU_Forms::language_url( rest_url( ARNSMESU_Events_Rest::REST_NAMESPACE . ARNSMESU_Events_Rest::ROUTE_HOLD ) ),
				'register' => ARNSMESU_Forms::language_url( rest_url( ARNSMESU_Events_Rest::REST_NAMESPACE . ARNSMESU_Events_Rest::ROUTE_REGISTER ) ),
				// Only a signed-in visitor's page carries a nonce; guests' pages may be cached.
				'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'money'    => self::money_format(),
				'texts'    => array(
					'sending'  => __( 'Sending…', 'arn-smart-site-utilities-for-elementor' ),
					'failed'   => __( 'Something went wrong. Please check your connection and try again.', 'arn-smart-site-utilities-for-elementor' ),
					'none'     => __( 'Please choose at least one ticket.', 'arn-smart-site-utilities-for-elementor' ),
					'required' => __( 'Please enter your name and a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ),
					'register' => __( 'Register', 'arn-smart-site-utilities-for-elementor' ),
					'pay'      => __( 'Continue to payment', 'arn-smart-site-utilities-for-elementor' ),
					'free'     => __( 'Free', 'arn-smart-site-utilities-for-elementor' ),
					'done'     => __( 'You are registered. Your tickets are on their way to your e-mail.', 'arn-smart-site-utilities-for-elementor' ),
					'page'     => __( 'Open your tickets', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
	}

	/**
	 * wp_enqueue_scripts (late): an event page and a page whose content holds the shortcode
	 * get the assets in the head.
	 *
	 * @return void
	 */
	public static function enqueue_for_content() {
		$post = get_post();
		if ( is_singular( ARNSMESU_Events_Post_Types::POST_TYPE ) || ( is_singular() && $post && has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueues the assets (registered first when the request has not registered them yet).
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * [arnsmesu_event_tickets id="<event>"]: the box of an event (the current post when no id is given).
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'title' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		$post_id = (int) $atts['id'] ? (int) $atts['id'] : (int) get_the_ID();
		return self::box( $post_id, (string) $atts['title'] );
	}

	/**
	 * the_content of a single event: its box after the text, once per request.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function append_box( $content ) {
		if ( ! is_singular( ARNSMESU_Events_Post_Types::POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post_id = (int) get_the_ID();
		if ( isset( self::$drawn[ $post_id ] ) || has_shortcode( (string) $content, self::SHORTCODE ) ) {
			return $content;
		}
		return $content . self::box( $post_id, '' );
	}

	/**
	 * The ticket box of an event.
	 *
	 * @param int    $post_id Event post (any language).
	 * @param string $title   Heading ('' for "Tickets").
	 * @return string HTML ('' for a post that is not a public event).
	 */
	public static function box( $post_id, $title ) {
		$post_id = (int) $post_id;
		if ( ! ARNSMESU_Events_Post_Types::is_public_event( $post_id ) ) {
			return '';
		}
		self::$drawn[ $post_id ] = true;
		self::enqueue();

		$date  = ARNSMESU_Events_Occurrences::current( $post_id );
		$types = ARNSMESU_Events_Post_Types::sale_types( $post_id );
		$rows  = $date ? ARNSMESU_Events_Stock::rows( (int) $date['id'] ) : array();
		$zone  = $date ? ARNSMESU_Events_Occurrences::zone( $date ) : wp_timezone();
		$open  = ARNSMESU_Events_Post_Types::sells( $post_id ) ? ARNSMESU_Events_Orders::open_for_sale( $date ) : new WP_Error( 'tickets_off', '' );
		$pay   = ARNSMESU_Events_Orders::payments_ready();

		$offer = array();
		foreach ( $types as $key => $type ) {
			if ( ! ARNSMESU_Events_Orders::type_on_sale( $type, $zone ) ) {
				continue;
			}
			$left          = ARNSMESU_Events_Stock::left( $rows, $key );
			$offer[ $key ] = array_merge(
				$type,
				array(
					'left'      => $left,
					'price_txt' => self::price_text( (float) $type['price'] ),
					'payable'   => (float) $type['price'] <= 0 || $pay,
					'max_now'   => null === $left ? $type['max'] : min( $type['max'], $left ),
				)
			);
		}
		$user = wp_get_current_user();

		ob_start();
		self::template(
			'ticket-box.php',
			array(
				'post_id'  => $post_id,
				'title'    => '' !== trim( $title ) ? $title : __( 'Tickets', 'arn-smart-site-utilities-for-elementor' ),
				'date'     => $date,
				'venue'    => ARNSMESU_Events_Post_Types::venue_line( ARNSMESU_Events_Post_Types::venue( $post_id ) ),
				'types'    => $offer,
				'open'     => $open,
				'sold_out' => $date && ! is_wp_error( $open ) && ARNSMESU_Events_Stock::sold_out( $rows, $offer ),
				'pay'      => $pay,
				'id'       => 'arnsmesu-tk-' . $post_id . '-' . count( self::$drawn ),
				'name'     => $user->exists() ? $user->display_name : '',
				'email'    => $user->exists() ? $user->user_email : '',
				'honeypot' => ARNSMESU_Events_Rest::HONEYPOT,
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * A price as the store writes it; "Free" for 0.
	 *
	 * @param float $price Price.
	 * @return string Plain text.
	 */
	public static function price_text( $price ) {
		if ( $price <= 0 ) {
			return __( 'Free', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( function_exists( 'wc_price' ) ) {
			return html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES, 'UTF-8' );
		}
		return number_format_i18n( $price, 2 );
	}

	/**
	 * Includes a template of templates/events/ with its data.
	 *
	 * @param string $file Template file name.
	 * @param array  $data Variables of the template ($arnsmesu_tk).
	 * @return void
	 */
	public static function template( $file, array $data ) {
		$arnsmesu_tk = $data;
		include dirname( __DIR__, 2 ) . '/templates/events/' . basename( $file );
	}

	/**
	 * How the script writes the total: the store's currency symbol, its place, decimals and separators.
	 *
	 * @return array
	 */
	private static function money_format() {
		if ( ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
			return array(
				'symbol'   => '',
				'position' => 'left',
				'decimals' => 2,
				'decimal'  => '.',
				'thousand' => ',',
			);
		}
		return array(
			'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'position' => (string) get_option( 'woocommerce_currency_pos', 'left' ),
			'decimals' => wc_get_price_decimals(),
			'decimal'  => wc_get_price_decimal_separator(),
			'thousand' => wc_get_price_thousand_separator(),
		);
	}
}
