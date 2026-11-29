<?php
/**
 * Invoices & Tracking: numbered invoices.
 *
 * Numbers: the last number given is the option COUNTER (not autoloaded). A
 * request takes the lock row LOCK (ARNSMESU_Admin::wait_row_lock()), reads the
 * order and the counter again from the database, writes the next number to the
 * counter and then to the order, and gives the lock back: requests at the same
 * moment number one after the other, an order is numbered once, and a number is
 * never given twice. A request cut short between the two writes leaves a number
 * unused rather than given twice. The formatted number (prefix and the number
 * padded with zeros) is written with the date once and never changes; a change
 * of the settings affects new invoices only. "Next invoice number" of the
 * settings only raises the counter.
 *
 * The invoice is kept in the order meta META: number, seq, date (Unix time it
 * was given). It is a printable page of admin-post.php (ACTION) for logged-in
 * users with a nonce: the store's staff and the order's own customer open it.
 * Invoice numbers and the counter are business records: the full cleanup of
 * this plugin leaves them in place.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Tools_Invoice {

	/** Order meta of the invoice. */
	const META = '_arnsmesu_invoice';

	/** Option: the last invoice number given. */
	const COUNTER = 'arnsmesu_invoice_last';

	/** Lock row of the numbering and its life in seconds. */
	const LOCK         = 'arnsmesu_invoice_lock';
	const LOCK_SECONDS = 30;

	/** admin-post.php action of the invoice page; its nonce action is ACTION_<order ID>. */
	const ACTION = 'arnsmesu_order_invoice';

	/** Stylesheet handle of the invoice page. */
	const STYLE = 'arnsmesu-order-invoice';

	/** Order statuses that give an order with a total above zero its number. */
	const PAID_STATUSES = array( 'processing', 'completed' );

	/**
	 * The invoice of an order, or null.
	 *
	 * @param WC_Order $order Order.
	 * @return array{number:string,seq:int,date:int}|null
	 */
	public static function get( $order ) {
		$stored = $order->get_meta( self::META, true );
		if ( ! is_array( $stored ) || empty( $stored['number'] ) || empty( $stored['seq'] ) || empty( $stored['date'] ) ) {
			return null;
		}
		return array(
			'number' => (string) $stored['number'],
			'seq'    => (int) $stored['seq'],
			'date'   => (int) $stored['date'],
		);
	}

	/**
	 * The last number given, read from the database (another request may have
	 * given one since this request read its options).
	 *
	 * @return int
	 */
	public static function last() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The counter must come from the database, never from a cached copy.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM `$wpdb->options` WHERE option_name = %s", self::COUNTER ) );
	}

	/**
	 * @param int $seq Last number given.
	 */
	private static function write_last( $seq ) {
		// update_option() compares with the cached value; the cache may be older than the database.
		wp_cache_delete( self::COUNTER, 'options' );
		update_option( self::COUNTER, (string) (int) $seq, false );
	}

	/**
	 * Raises the counter so that the next invoice gets this number; a lower
	 * number changes nothing.
	 *
	 * @param int $next Next invoice number.
	 * @return void
	 */
	public static function raise_next( $next ) {
		$next = (int) $next;
		if ( $next < 2 || ! ARNSMESU_Admin::wait_row_lock( self::LOCK, self::LOCK_SECONDS ) ) {
			return;
		}
		try {
			if ( $next - 1 > self::last() ) {
				self::write_last( $next - 1 );
			}
		} finally {
			ARNSMESU_Admin::release_row_lock( self::LOCK );
		}
	}

	/**
	 * Gives an order the next invoice number, once.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error The invoice (also one the order had), or an error while another request holds the lock.
	 */
	public static function assign( $order ) {
		$invoice = self::get( $order );
		if ( $invoice ) {
			return $invoice;
		}
		if ( ! ARNSMESU_Admin::wait_row_lock( self::LOCK, self::LOCK_SECONDS ) ) {
			return new WP_Error( 'busy', __( 'Another invoice is being numbered. Try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		try {
			// Another request may have numbered the order while this one waited: its meta is read from the
			// database, not from the order object or WooCommerce's order cache.
			foreach ( $order->get_data_store()->read_meta( $order ) as $meta ) {
				if ( self::META === $meta->meta_key ) {
					$order->update_meta_data( self::META, maybe_unserialize( $meta->meta_value ) );
					$given = self::get( $order );
					if ( $given ) {
						return $given;
					}
				}
			}
			$settings = ARNSMESU_Woo_Order_Tools::settings();
			$seq      = self::last() + 1;
			$invoice  = array(
				'number' => $settings['invoice_prefix'] . str_pad( (string) $seq, (int) $settings['invoice_digits'], '0', STR_PAD_LEFT ),
				'seq'    => $seq,
				'date'   => time(),
			);
			// The counter first: a request cut short leaves a number unused, never one given twice.
			self::write_last( $seq );
			$order->update_meta_data( self::META, $invoice );
			$order->save();
			/* translators: %s: Invoice number. */
			$order->add_order_note( sprintf( __( 'Invoice number %s given.', 'arn-smart-site-utilities-for-elementor' ), $invoice['number'] ), 0, true );
			return $invoice;
		} finally {
			ARNSMESU_Admin::release_row_lock( self::LOCK );
		}
	}

	/**
	 * woocommerce_order_status_changed: a paid order with a total above zero gets its number.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ) {
		$settings = ARNSMESU_Woo_Order_Tools::settings();
		if ( empty( $settings['invoices'] ) || ! in_array( $to, self::PAID_STATUSES, true ) ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || (float) $order->get_total() <= 0 ) {
			return;
		}
		self::assign( $order );
	}

	/**
	 * Whether the current user may open the invoice of an order: the store's
	 * staff, and the logged-in customer of the order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function can_view( $order ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( current_user_can( 'edit_shop_orders' ) ) {
			return true;
		}
		return (int) $order->get_customer_id() === get_current_user_id();
	}

	/**
	 * The address of the invoice page of an order, for the current user.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function url( $order ) {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'order'    => $order->get_id(),
				'_wpnonce' => wp_create_nonce( self::ACTION . '_' . $order->get_id() ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * woocommerce_my_account_my_orders_actions: "Invoice" on the orders list and the order page of My Account.
	 *
	 * @param array    $actions WooCommerce's order actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function account_action( $actions, $order ) {
		if ( $order instanceof WC_Order && self::get( $order ) && self::can_view( $order ) ) {
			$actions['arnsmesu-invoice'] = array(
				'url'  => self::url( $order ),
				'name' => __( 'Invoice', 'arn-smart-site-utilities-for-elementor' ),
			);
		}
		return $actions;
	}

	/** admin_post_{ACTION}: the invoice page, for the store's staff and the order's customer. */
	public static function handle_page() {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! $order_id || ! wp_verify_nonce( $nonce, self::ACTION . '_' . $order_id ) ) {
			wp_die( esc_html__( 'This invoice link has expired. Open the invoice again from the order.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		$order   = wc_get_order( $order_id );
		$invoice = $order instanceof WC_Order ? self::get( $order ) : null;
		if ( ! $invoice || ! self::can_view( $order ) ) {
			wp_die( esc_html__( 'This invoice cannot be opened.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		nocache_headers();
		self::page( $order, $invoice );
		exit;
	}

	/**
	 * Prints the invoice page: a document of its own with the invoice and a print button.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $invoice Invoice.
	 */
	public static function page( $order, array $invoice ) {
		wp_register_style( self::STYLE, ARNSMESU_URL . 'assets/css/order-invoice.css', array(), ARNSMESU_VERSION );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: Invoice number. */ __( 'Invoice %s', 'arn-smart-site-utilities-for-elementor' ), $invoice['number'] ) ); ?></title>
		<?php wp_print_styles( self::STYLE ); ?>
</head>
<body class="arnsmesu-invoice-page">
<p class="arnsmesu-invoice-tools"><button type="button" class="arnsmesu-invoice-tools__print"><?php esc_html_e( 'Print', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
		<?php
		echo self::render( $order, $invoice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() escapes every value.
		wp_print_inline_script_tag( 'document.querySelector(".arnsmesu-invoice-tools__print").addEventListener("click",function(){window.print();});' );
		?>
</body>
</html>
		<?php
	}

	/**
	 * The invoice: the seller, the invoice and order details, the addresses, the
	 * items and the totals of the order.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $invoice Invoice.
	 * @return string Escaped HTML.
	 */
	public static function render( $order, array $invoice ) {
		$seller  = self::seller();
		$address = array( 'br' => array() );
		$details = array(
			__( 'Invoice number', 'arn-smart-site-utilities-for-elementor' ) => $invoice['number'],
			__( 'Invoice date', 'arn-smart-site-utilities-for-elementor' )   => wp_date( get_option( 'date_format' ), $invoice['date'] ),
			__( 'Order number', 'arn-smart-site-utilities-for-elementor' )   => $order->get_order_number(),
			__( 'Order date', 'arn-smart-site-utilities-for-elementor' )     => wc_format_datetime( $order->get_date_created() ),
		);
		if ( $order->get_payment_method_title() ) {
			$details[ __( 'Payment method', 'arn-smart-site-utilities-for-elementor' ) ] = $order->get_payment_method_title();
		}

		$html = '<article class="arnsmesu-invoice">'
			. '<header class="arnsmesu-invoice__header">'
			. '<div class="arnsmesu-invoice__seller"><strong>' . esc_html( $seller['name'] ) . '</strong>';
		if ( '' !== $seller['address'] ) {
			$html .= '<br>' . wp_kses( $seller['address'], $address );
		}
		foreach ( $seller['lines'] as $line ) {
			$html .= '<br>' . esc_html( $line );
		}
		$html .= '</div><h1 class="arnsmesu-invoice__title">' . esc_html__( 'Invoice', 'arn-smart-site-utilities-for-elementor' ) . '</h1></header>';

		$html .= '<dl class="arnsmesu-invoice__details">';
		foreach ( $details as $label => $value ) {
			$html .= '<div><dt>' . esc_html( $label ) . '</dt><dd><bdi>' . esc_html( $value ) . '</bdi></dd></div>';
		}
		$html .= '</dl>';

		$html .= '<div class="arnsmesu-invoice__addresses"><section><h2>' . esc_html__( 'Billing address', 'arn-smart-site-utilities-for-elementor' ) . '</h2><p>' . wp_kses( (string) $order->get_formatted_billing_address( esc_html__( 'N/A', 'arn-smart-site-utilities-for-elementor' ) ), $address );
		if ( $order->get_billing_email() ) {
			$html .= '<br>' . esc_html( $order->get_billing_email() );
		}
		$html .= '</p></section>';
		if ( $order->has_shipping_address() ) {
			$html .= '<section><h2>' . esc_html__( 'Shipping address', 'arn-smart-site-utilities-for-elementor' ) . '</h2><p>' . wp_kses( (string) $order->get_formatted_shipping_address(), $address ) . '</p></section>';
		}
		$html .= '</div>';

		$html .= '<table class="arnsmesu-invoice__items"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Product', 'arn-smart-site-utilities-for-elementor' ) . '</th>'
			. '<th scope="col" class="arnsmesu-invoice__number">' . esc_html__( 'Quantity', 'arn-smart-site-utilities-for-elementor' ) . '</th>'
			. '<th scope="col" class="arnsmesu-invoice__number">' . esc_html__( 'Total', 'arn-smart-site-utilities-for-elementor' ) . '</th>'
			. '</tr></thead><tbody>';
		foreach ( $order->get_items() as $item ) {
			$meta  = wc_display_item_meta(
				$item,
				array(
					'echo' => false,
				)
			);
			$html .= '<tr><td>' . esc_html( $item->get_name() ) . wp_kses_post( $meta ) . '</td>'
				. '<td class="arnsmesu-invoice__number">' . esc_html( number_format_i18n( (float) $item->get_quantity() ) ) . '</td>'
				. '<td class="arnsmesu-invoice__number">' . wp_kses_post( $order->get_formatted_line_subtotal( $item ) ) . '</td></tr>';
		}
		$html .= '</tbody><tfoot>';
		foreach ( $order->get_order_item_totals() as $total ) {
			$html .= '<tr><th scope="row" colspan="2">' . wp_kses_post( $total['label'] ) . '</th><td class="arnsmesu-invoice__number">' . wp_kses_post( $total['value'] ) . '</td></tr>';
		}
		$html .= '</tfoot></table>';

		return $html . '</article>';
	}

	/**
	 * The seller of the invoices: the legal or company name of Global Company
	 * Information (or the site title), its address (or the store address of
	 * WooCommerce) and its tax office and number.
	 *
	 * @return array{name:string,address:string,lines:string[]} The address is HTML with <br> line breaks.
	 */
	private static function seller() {
		$settings = ARNSMESU_Admin::get_settings();
		$text     = static function ( $key ) use ( $settings ) {
			return isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ? trim( $settings[ $key ] ) : '';
		};

		$name = $text( 'global_company_legal_name' );
		$name = '' !== $name ? $name : $text( 'global_company_name' );
		$name = '' !== $name ? $name : get_bloginfo( 'name' );

		$address = $text( 'global_company_address' );
		if ( '' !== $address ) {
			$address = nl2br( esc_html( $address ), false );
		} elseif ( function_exists( 'WC' ) && WC()->countries ) {
			$countries = WC()->countries;
			$address   = (string) $countries->get_formatted_address(
				array(
					'address_1' => $countries->get_base_address(),
					'address_2' => $countries->get_base_address_2(),
					'city'      => $countries->get_base_city(),
					'state'     => $countries->get_base_state(),
					'postcode'  => $countries->get_base_postcode(),
					'country'   => $countries->get_base_country(),
				)
			);
		}

		$lines = array();
		if ( '' !== $text( 'global_company_tax_office' ) ) {
			/* translators: %s: Tax office. */
			$lines[] = sprintf( __( 'Tax office: %s', 'arn-smart-site-utilities-for-elementor' ), $text( 'global_company_tax_office' ) );
		}
		if ( '' !== $text( 'global_company_tax_number' ) ) {
			/* translators: %s: Tax number. */
			$lines[] = sprintf( __( 'Tax number: %s', 'arn-smart-site-utilities-for-elementor' ), $text( 'global_company_tax_number' ) );
		}

		return array(
			'name'    => $name,
			'address' => $address,
			'lines'   => $lines,
		);
	}
}
