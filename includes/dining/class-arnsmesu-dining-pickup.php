<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1b): the pickup time of an order. While the cart holds a
 * dish of the menu (a product with an arnvx_menu term) and the chosen shipping method is a
 * pickup (PICKUP_METHODS), the checkout asks "Pickup time": "As soon as possible (about N
 * min)" while orders are taken now, then the pickup times of today and the next days_ahead
 * days (ARNSMESU_Dining_Hours::pickup_slots()).
 *
 * - Classic checkout: a row of the order review under the shipping methods
 *   (woocommerce_review_order_after_shipping), so it follows the shipping method the guest
 *   picks; the choice is kept in the session between two refreshes of the review. Checked on
 *   woocommerce_after_checkout_validation (with the shipping methods of the request).
 * - Checkout block: WooCommerce's additional checkout field BLOCK_FIELD (from WooCommerce
 *   9.9, which can show it only for a pickup); older versions have no choice there and the
 *   earliest pickup time is written.
 * The server checks the choice again: a time that has passed, or "as soon as possible" while
 * the store is closed, is refused. No choice is the earliest one.
 *
 * Order meta META (local "Y-m-d H:i" or "asap", the same key as ARN Smart Vendix); the order
 * shows the line "Pickup: …" in its totals (thank-you page, account, e-mails) and on the
 * order screen.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Pickup {

	/** Order meta: the pickup time, local "Y-m-d H:i" or ASAP. */
	const META = '_arnvx_dn_pickup';

	/** Value of "as soon as possible". */
	const ASAP = 'asap';

	/** Field of the classic checkout. */
	const FIELD = 'arnsmesu_dn_pickup';

	/** Session key of the classic checkout's choice. */
	const SESSION = 'arnsmesu_dn_pickup';

	/** Field of the Checkout block (namespace/name of WooCommerce's additional fields). */
	const BLOCK_FIELD = 'arnsmesu/pickup-time';

	/** WooCommerce version whose block fields can be shown for a pickup only. */
	const BLOCK_VERSION = '9.9.0';

	/** Shipping methods that are a pickup (the plugin's other WooCommerce modules use the same list). */
	const PICKUP_METHODS = array( 'local_pickup', 'pickup_location' );

	/**
	 * While the module runs.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'woocommerce_review_order_after_shipping', array( __CLASS__, 'classic_field' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'remember' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_classic' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'save_block' ), 10, 2 );
		add_filter( 'woocommerce_get_order_item_totals', array( __CLASS__, 'order_rows' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'admin_line' ) );
		if ( did_action( 'woocommerce_init' ) ) {
			self::register_block_field();
		} else {
			add_action( 'woocommerce_init', array( __CLASS__, 'register_block_field' ) );
		}
	}

	/* Choices ------------------------------------------------------------------------------- */

	/**
	 * The pickup times a guest may choose: value => label.
	 *
	 * @param int|null $now Unix time, null for now.
	 * @return array<string,string>
	 */
	public static function choices( $now = null ) {
		$now     = null === $now ? time() : (int) $now;
		$choices = array();
		if ( ARNSMESU_Dining_Hours::open_now( $now ) ) {
			/* translators: %d: minutes the kitchen needs. */
			$choices[ self::ASAP ] = sprintf( __( 'As soon as possible (about %d min)', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Dining_Hours::prep_minutes() );
		}
		$day = ARNSMESU_Dining_Hours::moment( $now )->setTime( 0, 0 );
		for ( $index = 0; $index <= ARNSMESU_Dining_Hours::days_ahead(); $index++ ) {
			$date = $day->format( 'Y-m-d' );
			foreach ( ARNSMESU_Dining_Hours::pickup_slots( $date, $now ) as $time ) {
				$value             = $date . ' ' . $time;
				$choices[ $value ] = ARNSMESU_Dining_Hours::label( self::parse( $value ), $now );
			}
			$day = $day->modify( '+1 day' );
		}
		return $choices;
	}

	/**
	 * The pickup time to keep for a choice: the choice while it is one of choices(), the
	 * earliest one for no choice, '' for a choice that is not (or no longer) possible.
	 *
	 * @param string   $value Choice ('' for none).
	 * @param int|null $now   Unix time, null for now.
	 * @return string
	 */
	public static function resolve( $value, $now = null ) {
		$choices = self::choices( $now );
		if ( '' === $value ) {
			$first = array_keys( $choices );
			return array() !== $first ? (string) $first[0] : '';
		}
		return isset( $choices[ $value ] ) ? $value : '';
	}

	/**
	 * A local "Y-m-d H:i" in the site's time zone; null when it is not one.
	 *
	 * @param string $value Value.
	 * @return DateTimeImmutable|null
	 */
	private static function parse( $value ) {
		$moment = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', (string) $value, wp_timezone() );
		return false !== $moment && $moment->format( 'Y-m-d H:i' ) === $value ? $moment : null;
	}

	/**
	 * The text of a kept pickup time ('' for none).
	 *
	 * @param string $value META value.
	 * @return string
	 */
	public static function value_label( $value ) {
		if ( self::ASAP === $value ) {
			return __( 'As soon as possible', 'arn-smart-site-utilities-for-elementor' );
		}
		$moment = self::parse( $value );
		if ( null === $moment ) {
			return '';
		}
		/* translators: 1: a date, 2: a time. */
		return sprintf( __( '%1$s, %2$s', 'arn-smart-site-utilities-for-elementor' ), wp_date( (string) get_option( 'date_format' ), $moment->getTimestamp() ), wp_date( (string) get_option( 'time_format' ), $moment->getTimestamp() ) );
	}

	/* When it is asked ------------------------------------------------------------------------ */

	/**
	 * Whether shipping rates (IDs such as local_pickup:3) hold a pickup.
	 *
	 * @param string[] $rate_ids Chosen rate IDs.
	 * @return bool
	 */
	public static function is_pickup( array $rate_ids ) {
		foreach ( $rate_ids as $rate_id ) {
			if ( in_array( strtok( (string) $rate_id, ':' ), self::PICKUP_METHODS, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The chosen shipping rates of the session.
	 *
	 * @return string[]
	 */
	public static function session_rates() {
		return WC()->session ? array_values( (array) WC()->session->get( 'chosen_shipping_methods', array() ) ) : array();
	}

	/**
	 * Whether the cart asks for a pickup time with these shipping rates.
	 *
	 * @param string[] $rate_ids Chosen rate IDs.
	 * @return bool
	 */
	private static function needed( array $rate_ids ) {
		return self::is_pickup( $rate_ids ) && ARNSMESU_Dining_Orders::cart_has_menu_items();
	}

	/**
	 * Whether an order of the Checkout block asks for a pickup time: a dish of the menu and a
	 * pickup.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function order_needs( WC_Order $order ) {
		$rates = array();
		foreach ( $order->get_shipping_methods() as $line ) {
			$rates[] = $line->get_method_id();
		}
		if ( ! self::is_pickup( $rates ) ) {
			return false;
		}
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product && ARNSMESU_Dining_Orders::is_menu_item( $item->get_product_id() ) ) {
				return true;
			}
		}
		return false;
	}

	/* Classic checkout ------------------------------------------------------------------------- */

	/**
	 * woocommerce_review_order_after_shipping: the "Pickup time" row.
	 *
	 * @return void
	 */
	public static function classic_field() {
		if ( ! self::needed( self::session_rates() ) ) {
			return;
		}
		$choices = self::choices();
		if ( array() === $choices ) {
			return;
		}
		$chosen = WC()->session ? (string) WC()->session->get( self::SESSION, '' ) : '';
		?>
		<tr class="arnsmesu-dn-pickup">
			<th><label for="arnsmesu-dn-pickup"><?php esc_html_e( 'Pickup time', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
			<td>
				<select name="<?php echo esc_attr( self::FIELD ); ?>" id="arnsmesu-dn-pickup">
					<?php foreach ( $choices as $value => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $chosen, (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<?php
	}

	/**
	 * woocommerce_checkout_update_order_review: keeps the choice for the refreshed review
	 * (WooCommerce checked the request's nonce).
	 *
	 * @param string $posted The checkout form, URL-encoded.
	 * @return void
	 */
	public static function remember( $posted ) {
		$fields = array();
		wp_parse_str( is_string( $posted ) ? $posted : '', $fields );
		if ( WC()->session && isset( $fields[ self::FIELD ] ) && is_string( $fields[ self::FIELD ] ) ) {
			WC()->session->set( self::SESSION, sanitize_text_field( $fields[ self::FIELD ] ) );
		}
	}

	/**
	 * The choice the classic checkout sent (WooCommerce checked its nonce before the hooks
	 * that read it).
	 *
	 * @return string
	 */
	private static function posted() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce's checkout checked its own nonce.
		return isset( $_POST[ self::FIELD ] ) && is_string( $_POST[ self::FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) : '';
	}

	/**
	 * woocommerce_after_checkout_validation: refuses a pickup time that is not possible.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Errors of the checkout.
	 * @return void
	 */
	public static function validate_classic( $data, $errors ) {
		$rates = is_array( $data ) && isset( $data['shipping_method'] ) ? (array) $data['shipping_method'] : array();
		if ( ! $errors instanceof WP_Error || ! self::needed( $rates ) ) {
			return;
		}
		if ( '' === self::resolve( self::posted() ) ) {
			$errors->add( 'arnsmesu_dn_pickup', self::unavailable() );
		}
	}

	/**
	 * woocommerce_checkout_create_order: the pickup time of a classic checkout.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $data  Posted checkout data.
	 * @return void
	 */
	public static function save_classic( $order, $data ) {
		$rates = is_array( $data ) && isset( $data['shipping_method'] ) ? (array) $data['shipping_method'] : array();
		if ( ! $order instanceof WC_Order || ! self::needed( $rates ) ) {
			return;
		}
		$value = self::resolve( self::posted() );
		if ( '' !== $value ) {
			$order->update_meta_data( self::META, $value );
		}
		if ( WC()->session ) {
			WC()->session->set( self::SESSION, null );
		}
	}

	/**
	 * The message of a pickup time that is not possible.
	 *
	 * @return string
	 */
	private static function unavailable() {
		return __( 'This pickup time is no longer available. Please choose another one.', 'arn-smart-site-utilities-for-elementor' );
	}

	/* Checkout block ----------------------------------------------------------------------------- */

	/**
	 * woocommerce_init: the block's "Pickup time" field, shown only for a pickup. Its options are
	 * the pickup times of this request; none while no pickup time is possible.
	 *
	 * @return void
	 */
	public static function register_block_field() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, self::BLOCK_VERSION, '<' ) ) {
			return;
		}
		$options = array();
		foreach ( self::choices() as $value => $label ) {
			$options[] = array(
				'value' => (string) $value,
				'label' => $label,
			);
		}
		if ( array() === $options ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'                         => self::BLOCK_FIELD,
				'label'                      => __( 'Pickup time', 'arn-smart-site-utilities-for-elementor' ),
				'optionalLabel'              => __( 'Pickup time', 'arn-smart-site-utilities-for-elementor' ),
				'location'                   => 'order',
				'type'                       => 'select',
				'options'                    => $options,
				'required'                   => false,
				'hidden'                     => array(
					'cart' => array(
						'properties' => array(
							'prefers_collection' => array( 'const' => false ),
						),
					),
				),
				// The order shows its own "Pickup: …" line (order_rows()).
				'show_in_order_confirmation' => false,
				'validate_callback'          => array( __CLASS__, 'validate_block' ),
			)
		);
	}

	/**
	 * The block field's check: no choice, or one of choices().
	 *
	 * @param mixed $value Field value.
	 * @return true|WP_Error
	 */
	public static function validate_block( $value ) {
		$value = is_string( $value ) ? $value : '';
		if ( '' === $value || '' !== self::resolve( $value ) ) {
			return true;
		}
		return new WP_Error( 'arnsmesu_dn_pickup', self::unavailable() );
	}

	/**
	 * woocommerce_store_api_checkout_update_order_from_request: the pickup time of a Checkout
	 * block order (the order is saved after this action).
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 * @return void
	 */
	public static function save_block( $order, $request ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( ! self::order_needs( $order ) ) {
			$order->delete_meta_data( self::META );
			return;
		}
		$fields = $request instanceof WP_REST_Request ? $request->get_param( 'additional_fields' ) : null;
		$value  = is_array( $fields ) && isset( $fields[ self::BLOCK_FIELD ] ) && is_string( $fields[ self::BLOCK_FIELD ] ) ? sanitize_text_field( $fields[ self::BLOCK_FIELD ] ) : '';
		$value  = self::resolve( $value );
		if ( '' !== $value ) {
			$order->update_meta_data( self::META, $value );
		}
	}

	/* Display ------------------------------------------------------------------------------------- */

	/**
	 * woocommerce_get_order_item_totals: "Pickup: …" after the shipping line.
	 *
	 * @param array    $rows  Rows: key => array( label, value ).
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function order_rows( $rows, $order ) {
		$rows  = is_array( $rows ) ? $rows : array();
		$label = $order instanceof WC_Order ? self::value_label( (string) $order->get_meta( self::META ) ) : '';
		if ( '' === $label ) {
			return $rows;
		}
		$row      = array(
			'arnsmesu_dn_pickup' => array(
				'label' => __( 'Pickup:', 'arn-smart-site-utilities-for-elementor' ),
				'value' => esc_html( $label ),
			),
		);
		$position = array_search( 'shipping', array_keys( $rows ), true );
		$position = false === $position ? count( $rows ) : $position + 1;
		return array_slice( $rows, 0, $position, true ) + $row + array_slice( $rows, $position, null, true );
	}

	/**
	 * woocommerce_admin_order_data_after_shipping_address: the pickup time on the order screen.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function admin_line( $order ) {
		$label = $order instanceof WC_Order ? self::value_label( (string) $order->get_meta( self::META ) ) : '';
		if ( '' !== $label ) {
			echo '<p class="arnsmesu-dn-pickup-line"><strong>' . esc_html__( 'Pickup:', 'arn-smart-site-utilities-for-elementor' ) . '</strong> ' . esc_html( $label ) . '</p>';
		}
	}
}
