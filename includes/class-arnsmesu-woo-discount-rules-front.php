<?php
/**
 * Quantity discounts on product pages (VDX-F-038): the quantity tiers of the
 * product under its price, as a table ("Buy more, save more": quantity, price
 * per item, you save; the row of the quantity in the field and in the cart
 * stands out and "Add 4 more to pay €11.90 each." follows it) or as a short
 * view (one rounded label per tier, chosen in the panel).
 *
 * Prices are the product's own price after each tier, as the shop shows prices.
 * On a variable product the table starts with the lowest price; the chosen
 * variation brings its own prices (woocommerce_available_variation,
 * "arnsmesu_tier_prices"). assets/js/woo-discount-rules.js follows the quantity
 * field and the chosen variation. The stylesheet and the script load only on
 * product pages with tiers; the stylesheet also colours the line note and the
 * "You save" row of the cart and checkout pages.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Discount_Rules_Front {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_page_assets' ), 25 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_block' ), 11 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_data' ), 20, 3 );
	}

	/** The stylesheet and script on product pages with tiers, the stylesheet on cart pages (struck prices, line note, "You save"). */
	public static function enqueue_page_assets() {
		wp_register_style( ARNSMESU_Woo_Discount_Rules::STYLE, ARNSMESU_URL . 'assets/css/woo-discount-rules.css', array(), ARNSMESU_VERSION );
		wp_register_script(
			ARNSMESU_Woo_Discount_Rules::SCRIPT,
			ARNSMESU_URL . 'assets/js/woo-discount-rules.js',
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		if ( is_cart() || is_checkout() ) {
			wp_enqueue_style( ARNSMESU_Woo_Discount_Rules::STYLE );
		}

		if ( ! is_product() ) {
			return;
		}

		$product = wc_get_product( get_queried_object_id() );

		if ( $product instanceof WC_Product && ARNSMESU_Woo_Discount_Rules_Engine::product_tiers( ARNSMESU_Woo_Discount_Rules_Engine::owner_id( $product ) ) ) {
			wp_enqueue_style( ARNSMESU_Woo_Discount_Rules::STYLE );
			wp_enqueue_script( ARNSMESU_Woo_Discount_Rules::SCRIPT );
		}
	}

	/** The tiers under the price of the product page. */
	public static function product_block() {
		global $product;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$settings = ARNSMESU_Woo_Discount_Rules::settings();

		echo self::tiers_html( $product, $settings['display'], $settings['tier_title'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
	}

	/**
	 * The tiers of a product as a table or a short view; empty without tiers.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $display table or chips.
	 * @param string     $title   Title of the table, empty for the default one.
	 * @return string
	 */
	public static function tiers_html( $product, $display, $title = '' ) {
		$owner = ARNSMESU_Woo_Discount_Rules_Engine::owner_id( $product );
		$tiers = ARNSMESU_Woo_Discount_Rules_Engine::product_tiers( $owner );
		// The cart's base: the saved price, in a pricing zone the zone's price (VDX-D-04).
		$base = (float) ARNSMESU_Woo_Zones::base_price( $product );

		if ( ! $tiers || $base <= 0 ) {
			return '';
		}

		$rows    = ARNSMESU_Woo_Discount_Rules_Engine::tier_rows( $tiers, $base );
		$in_cart = self::in_cart( $owner );
		$qty     = max( 1, (float) $product->get_min_purchase_quantity() ) + $in_cart;
		$current = 0;

		foreach ( $rows as $index => $row ) {
			if ( $qty >= $row['min'] ) {
				$current = $index;
			}
		}

		/* translators: 1: Number of items still to add (in bold). 2: Price per item of the next tier. */
		$nudge  = __( 'Add %1$s more to pay %2$s each.', 'arn-smart-site-utilities-for-elementor' );
		$config = array(
			'inCart' => $in_cart,
			'nudge'  => $nudge,
		);
		$label  = __( 'Quantity discounts', 'arn-smart-site-utilities-for-elementor' );

		if ( 'chips' === $display ) {
			$html = '<ul class="arnsmesu-tier-chips" aria-label="' . esc_attr( $label ) . '" data-arnsmesu-tiers="' . esc_attr( wp_json_encode( $config ) ) . '">';

			foreach ( $rows as $index => $row ) {
				$range = 0 === $index ? self::range_text( $row ) : sprintf( '%s+', number_format_i18n( $row['min'] ) );
				$html .= '<li class="arnsmesu-tiers__row' . ( $index === $current ? ' is-current' : '' ) . '" data-min="' . esc_attr( $row['min'] ) . '">';
				$html .= '<span>' . esc_html( $range ) . '</span> · <span class="arnsmesu-tiers__price">' . wp_kses( wc_price( ARNSMESU_Woo_Discount_Rules_Engine::shop_price( $product, $row['price'] ) ), ARNSMESU_Text_Support::price_allowed_html() ) . '</span>';
				if ( $row['percent'] > 0 ) {
					/* translators: %s: Percentage saved, such as 10. */
					$html .= ' <span class="arnsmesu-tiers__save">' . esc_html( sprintf( __( '−%s%%', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $row['percent'] ) ) ) . '</span>';
				}
				$html .= '</li>';
			}

			return $html . '</ul>';
		}

		$html  = '<div class="arnsmesu-tiers" role="group" aria-label="' . esc_attr( $label ) . '" data-arnsmesu-tiers="' . esc_attr( wp_json_encode( $config ) ) . '">';
		$html .= '<p class="arnsmesu-tiers__title">' . esc_html( '' !== trim( (string) $title ) ? $title : ARNSMESU_Woo_Discount_Rules::default_title() ) . '</p>';
		$html .= '<table class="arnsmesu-tiers__table"><thead><tr>';
		$html .= '<th scope="col">' . esc_html__( 'Quantity', 'arn-smart-site-utilities-for-elementor' ) . '</th>';
		$html .= '<th scope="col">' . esc_html__( 'Price per item', 'arn-smart-site-utilities-for-elementor' ) . '</th>';
		$html .= '<th scope="col">' . esc_html__( 'You save', 'arn-smart-site-utilities-for-elementor' ) . '</th>';
		$html .= '</tr></thead><tbody>';

		foreach ( $rows as $index => $row ) {
			$html .= '<tr class="arnsmesu-tiers__row' . ( $index === $current ? ' is-current' : '' ) . '" data-min="' . esc_attr( $row['min'] ) . '">';
			$html .= '<td>' . esc_html( self::range_text( $row ) ) . '</td>';
			$html .= '<td class="arnsmesu-tiers__price">' . wp_kses( wc_price( ARNSMESU_Woo_Discount_Rules_Engine::shop_price( $product, $row['price'] ) ), ARNSMESU_Text_Support::price_allowed_html() ) . '</td>';
			if ( $row['percent'] > 0 ) {
				/* translators: %s: Percentage saved, such as 10. */
				$html .= '<td class="arnsmesu-tiers__save">' . esc_html( sprintf( __( '%s%%', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $row['percent'] ) ) ) . '</td>';
			} else {
				$html .= '<td class="arnsmesu-tiers__none">—</td>';
			}
			$html .= '</tr>';
		}

		$html .= '</tbody></table>';

		$next = isset( $rows[ $current + 1 ] ) ? $rows[ $current + 1 ] : null;
		if ( $next ) {
			$price = wc_price( ARNSMESU_Woo_Discount_Rules_Engine::shop_price( $product, $next['price'] ) );
			$html .= '<p class="arnsmesu-tiers__nudge" aria-live="polite">' . sprintf( esc_html( $nudge ), '<strong>' . esc_html( number_format_i18n( $next['min'] - $qty ) ) . '</strong>', wp_kses( $price, ARNSMESU_Text_Support::price_allowed_html() ) ) . '</p>';
		} else {
			$html .= '<p class="arnsmesu-tiers__nudge" aria-live="polite" hidden></p>';
		}

		return $html . '</div>';
	}

	/**
	 * The quantities of a tier row: "1–4", "5" or "10+".
	 *
	 * @param array $row Row of ARNSMESU_Woo_Discount_Rules_Engine::tier_rows().
	 * @return string
	 */
	private static function range_text( $row ) {
		if ( ! $row['max'] ) {
			return sprintf( '%s+', number_format_i18n( $row['min'] ) );
		}

		if ( $row['max'] === $row['min'] ) {
			return number_format_i18n( $row['min'] );
		}

		return number_format_i18n( $row['min'] ) . '–' . number_format_i18n( $row['max'] );
	}

	/**
	 * The quantity of a product already in the cart (its variations together).
	 *
	 * @param int $product_id Product ID.
	 * @return float
	 */
	private static function in_cart( $product_id ) {
		$quantity = 0.0;

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $quantity;
		}

		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ARNSMESU_Woo_Discount_Rules_Engine::counts_line( $item ) && (int) $item['product_id'] === (int) $product_id ) {
				$quantity += (float) $item['quantity'];
			}
		}

		return $quantity;
	}

	/**
	 * The tier prices of a variation for the table: one text per row.
	 *
	 * @param array      $data      Variation data.
	 * @param WC_Product $product   Variable product.
	 * @param WC_Product $variation Variation.
	 * @return array
	 */
	public static function variation_data( $data, $product, $variation ) {
		if ( ! is_array( $data ) || ! $variation instanceof WC_Product ) {
			return $data;
		}

		$tiers = ARNSMESU_Woo_Discount_Rules_Engine::product_tiers( ARNSMESU_Woo_Discount_Rules_Engine::owner_id( $variation ) );
		$base  = (float) ARNSMESU_Woo_Zones::base_price( $variation );

		if ( ! $tiers || $base <= 0 ) {
			return $data;
		}

		$data['arnsmesu_tier_prices'] = array();

		foreach ( ARNSMESU_Woo_Discount_Rules_Engine::tier_rows( $tiers, $base ) as $row ) {
			$data['arnsmesu_tier_prices'][] = html_entity_decode( wp_strip_all_tags( wc_price( ARNSMESU_Woo_Discount_Rules_Engine::shop_price( $variation, $row['price'] ) ) ), ENT_QUOTES, 'UTF-8' );
		}

		return $data;
	}
}
