<?php
/**
 * Invoices & Tracking (4.0.0, market research 08-36): the basic order tools of
 * this edition, a simpler version of the Documents and Shipment Tracking
 * modules of ARN Smart Vendix.
 *
 * Settings key "woo_order_tools" (Site Utilities → WooCommerce → Invoices &
 * Tracking); both parts are off by default and sanitize_settings() stores
 * "_active" while one of them is on.
 * - Invoices (class-arnsmesu-woo-order-tools-invoice.php): an order that turns
 *   processing or completed with a total above zero gets the next invoice
 *   number (prefix and zero-padded number, no gaps, never given twice); an
 *   order of another status or total gets one from its order box. The invoice
 *   is a printable page without a designer, opened from the order box and from
 *   the customer's My Account.
 * - Tracking (class-arnsmesu-woo-order-tools-tracking.php): one carrier name,
 *   tracking number and optional tracking link per order, entered in the order
 *   box; the customer sees them on the order page of My Account, on the order
 *   received page and in WooCommerce's customer e-mails.
 * - ARN Checkout Steps (class-arnsmesu-elementor-checkout-steps.php): an
 *   Elementor widget that shows Cart → Checkout → Order received on those
 *   pages; it has no switch and is registered while WooCommerce is active.
 *
 * Invoices and shipments already on orders stay visible and printable while the
 * parts are off: only new numbers and the box fields follow the switches.
 * Nothing starts while ARN Smart Vendix names "order_tools"
 * (ARNSMESU_Pro_Handover). The shipment is kept in the order meta and form that
 * Vendix's Shipment Tracking reads (ARNSMESU_Woo_Order_Tools_Tracking::META).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Tools {

	const TOOL = 'woo_order_tools';

	/** Handover area of ARN Smart Vendix that stops these tools. */
	const AREA = 'order_tools';

	/** Files of the module parts, by part. */
	const PARTS = array(
		'invoice'  => 'class-arnsmesu-woo-order-tools-invoice.php',
		'tracking' => 'class-arnsmesu-woo-order-tools-tracking.php',
	);

	/** Field of the order box, its nonce field and nonce action prefix. */
	const BOX_FIELD = 'arnsmesu_order_tools';
	const BOX_NONCE = 'arnsmesu_order_tools_nonce';

	/** Longest invoice prefix and carrier name. */
	const MAX_PREFIX  = 20;
	const MAX_CARRIER = 80;

	public static function default_settings() {
		return array(
			'invoices'       => 0,
			'invoice_prefix' => 'INV-',
			'invoice_digits' => 4,
			'tracking'       => 0,
			'carrier'        => '',
			'tracking_link'  => '',
			'_active'        => 0,
		);
	}

	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		// The fields are not on the screen while WooCommerce is off: then the saved settings stay as they are.
		if ( empty( $raw['fields_present'] ) ) {
			return self::settings();
		}

		self::load( 'tracking' );

		$settings = array(
			'invoices'       => ARNSMESU_Tool_UI::flag( $raw, 'invoices' ),
			'invoice_prefix' => mb_substr( ARNSMESU_Admin::clean_text( isset( $raw['invoice_prefix'] ) ? $raw['invoice_prefix'] : '' ), 0, self::MAX_PREFIX ),
			'invoice_digits' => isset( $raw['invoice_digits'] ) ? max( 1, min( 10, absint( $raw['invoice_digits'] ) ) ) : 4,
			'tracking'       => ARNSMESU_Tool_UI::flag( $raw, 'tracking' ),
			'carrier'        => mb_substr( ARNSMESU_Admin::clean_text( isset( $raw['carrier'] ) ? $raw['carrier'] : '' ), 0, self::MAX_CARRIER ),
			'tracking_link'  => ARNSMESU_Woo_Order_Tools_Tracking::clean_pattern( isset( $raw['tracking_link'] ) ? $raw['tracking_link'] : '' ),
		);

		$settings['_active'] = $settings['invoices'] || $settings['tracking'] ? 1 : 0;

		// "Next invoice number" only moves forward: a number that was given is never given again.
		if ( isset( $raw['invoice_next'] ) && class_exists( 'WooCommerce', false ) ) {
			self::load( 'invoice' );
			ARNSMESU_Woo_Order_Tools_Invoice::raise_next( absint( $raw['invoice_next'] ) );
		}

		return $settings;
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	/** Loads one part of the module (see the file comment). */
	public static function load( $part ) {
		require_once __DIR__ . '/' . self::PARTS[ $part ];
	}

	/** Whether the tools run in this request: WooCommerce is active and ARN Smart Vendix does not run them. */
	public static function runs() {
		return class_exists( 'WooCommerce', false ) && ! ARNSMESU_Pro_Handover::handles( self::AREA );
	}

	/**
	 * The hooks of the order box, the customer's pages, the e-mails and the
	 * invoice page; numbering on a status change only while invoices are on.
	 */
	public static function init() {
		if ( ! self::runs() ) {
			return;
		}

		self::load( 'invoice' );
		self::load( 'tracking' );

		$settings = self::settings();
		if ( ! empty( $settings['invoices'] ) ) {
			add_action( 'woocommerce_order_status_changed', array( 'ARNSMESU_Woo_Order_Tools_Invoice', 'status_changed' ), 10, 4 );
		}

		add_action( 'admin_post_' . ARNSMESU_Woo_Order_Tools_Invoice::ACTION, array( 'ARNSMESU_Woo_Order_Tools_Invoice', 'handle_page' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ), 30 );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_box' ), 50 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'order_details' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( 'ARNSMESU_Woo_Order_Tools_Invoice', 'account_action' ), 10, 2 );
		add_action( 'woocommerce_email_order_meta', array( 'ARNSMESU_Woo_Order_Tools_Tracking', 'email' ), 20, 3 );
	}

	/**
	 * Whether the ARN Checkout Steps widget is registered in this request.
	 *
	 * @return bool
	 */
	public static function registers_widget() {
		return self::runs();
	}

	/* The order box ------------------------------------------------------------ */

	public static function add_meta_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'arnsmesu-order-tools', __( 'Invoice & tracking', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'default' );
	}

	/**
	 * The invoice of the order (number, date and its page, or the choice to give
	 * one) and the tracking fields.
	 *
	 * @param WP_Post|WC_Order $post_or_order The order of the screen.
	 */
	public static function render_box( $post_or_order ) {
		$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$settings = self::settings();
		$invoice  = ARNSMESU_Woo_Order_Tools_Invoice::get( $order );
		$shipment = ARNSMESU_Woo_Order_Tools_Tracking::get( $order );
		$field_id = 'arnsmesu-order-tools-' . $order->get_id();

		wp_nonce_field( self::BOX_FIELD . '_' . $order->get_id(), self::BOX_NONCE );
		?>
		<h4><?php esc_html_e( 'Invoice', 'arn-smart-site-utilities-for-elementor' ); ?></h4>
		<?php if ( $invoice ) : ?>
			<p>
				<strong><?php echo esc_html( $invoice['number'] ); ?></strong><br>
				<?php echo esc_html( wp_date( get_option( 'date_format' ), $invoice['date'] ) ); ?>
			</p>
			<p><a class="button" href="<?php echo esc_url( ARNSMESU_Woo_Order_Tools_Invoice::url( $order ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open invoice', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
		<?php elseif ( ! empty( $settings['invoices'] ) ) : ?>
			<p>
				<label><input type="checkbox" name="<?php echo esc_attr( self::BOX_FIELD ); ?>[invoice]" value="1"> <?php esc_html_e( 'Give this order the next invoice number when it is saved', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			</p>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No invoice. Invoices are off.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php endif; ?>

		<h4><?php esc_html_e( 'Tracking', 'arn-smart-site-utilities-for-elementor' ); ?></h4>
		<?php
		if ( empty( $settings['tracking'] ) ) {
			if ( $shipment ) {
				echo ARNSMESU_Woo_Order_Tools_Tracking::summary_html( $order, $shipment ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- summary_html() escapes every value.
			} else {
				echo '<p class="description">' . esc_html__( 'No tracking number. Tracking is off.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			}
			return;
		}
		$carrier = $shipment ? ARNSMESU_Woo_Order_Tools_Tracking::carrier_name( $shipment ) : $settings['carrier'];
		$link    = $shipment ? $shipment['link'] : $settings['tracking_link'];
		?>
		<p>
			<label for="<?php echo esc_attr( $field_id ); ?>-carrier"><?php esc_html_e( 'Carrier', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
			<input id="<?php echo esc_attr( $field_id ); ?>-carrier" class="widefat" type="text" maxlength="<?php echo esc_attr( self::MAX_CARRIER ); ?>" name="<?php echo esc_attr( self::BOX_FIELD ); ?>[carrier]" value="<?php echo esc_attr( $carrier ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $field_id ); ?>-number"><?php esc_html_e( 'Tracking number', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
			<input id="<?php echo esc_attr( $field_id ); ?>-number" class="widefat" type="text" maxlength="<?php echo esc_attr( ARNSMESU_Woo_Order_Tools_Tracking::MAX_NUMBER ); ?>" name="<?php echo esc_attr( self::BOX_FIELD ); ?>[number]" value="<?php echo esc_attr( $shipment ? $shipment['number'] : '' ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $field_id ); ?>-link"><?php esc_html_e( 'Tracking link', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
			<input id="<?php echo esc_attr( $field_id ); ?>-link" class="widefat" type="url" maxlength="<?php echo esc_attr( ARNSMESU_Woo_Order_Tools_Tracking::MAX_LINK ); ?>" placeholder="https://" name="<?php echo esc_attr( self::BOX_FIELD ); ?>[link]" value="<?php echo esc_attr( $link ); ?>">
			<span class="description"><?php esc_html_e( 'Optional. {tracking_number}, {postcode} and {country} are filled in.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
		</p>
		<p class="description"><?php esc_html_e( 'An empty tracking number removes the shipment. The customer sees it in My Account and in the order e-mails.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
		if ( count( ARNSMESU_Woo_Order_Tools_Tracking::all( $order ) ) > 1 ) {
			echo '<p class="description">' . esc_html__( 'This order has more shipments from ARN Smart Vendix; only the first one is edited here, the others are kept.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		}
	}

	/**
	 * woocommerce_process_shop_order_meta: the fields of the order box, after
	 * WooCommerce has saved the order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function save_box( $order_id ) {
		$order_id = absint( $order_id );
		if ( ! isset( $_POST[ self::BOX_NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::BOX_NONCE ] ) ), self::BOX_FIELD . '_' . $order_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$posted   = isset( $_POST[ self::BOX_FIELD ] ) && is_array( $_POST[ self::BOX_FIELD ] ) ? wp_unslash( $_POST[ self::BOX_FIELD ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned below.
		$settings = self::settings();

		if ( ! empty( $settings['tracking'] ) && isset( $posted['number'] ) ) {
			ARNSMESU_Woo_Order_Tools_Tracking::save(
				$order,
				isset( $posted['carrier'] ) ? $posted['carrier'] : '',
				$posted['number'],
				isset( $posted['link'] ) ? $posted['link'] : ''
			);
		}
		if ( ! empty( $settings['invoices'] ) && ! empty( $posted['invoice'] ) ) {
			ARNSMESU_Woo_Order_Tools_Invoice::assign( $order );
		}
	}

	/* The customer's pages ----------------------------------------------------- */

	/**
	 * woocommerce_order_details_after_order_table: the shipment and the invoice
	 * on the order page of My Account and on the order received page.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_details( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$shipment = ARNSMESU_Woo_Order_Tools_Tracking::get( $order );
		$invoice  = ARNSMESU_Woo_Order_Tools_Invoice::get( $order );
		$invoice  = $invoice && ARNSMESU_Woo_Order_Tools_Invoice::can_view( $order ) ? $invoice : null;
		if ( ! $shipment && ! $invoice ) {
			return;
		}
		?>
		<section class="woocommerce-order-tools">
			<?php if ( $shipment ) : ?>
				<h2 class="woocommerce-order-tools__title"><?php esc_html_e( 'Shipment', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<?php echo ARNSMESU_Woo_Order_Tools_Tracking::summary_html( $order, $shipment ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- summary_html() escapes every value. ?>
			<?php endif; ?>
			<?php if ( $invoice ) : ?>
				<h2 class="woocommerce-order-tools__title"><?php esc_html_e( 'Invoice', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<p>
					<?php
					/* translators: 1: Invoice number, 2: Invoice date. */
					echo esc_html( sprintf( __( 'Invoice %1$s of %2$s', 'arn-smart-site-utilities-for-elementor' ), $invoice['number'], wp_date( get_option( 'date_format' ), $invoice['date'] ) ) );
					?>
					<a class="woocommerce-button button" href="<?php echo esc_url( ARNSMESU_Woo_Order_Tools_Invoice::url( $order ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open invoice', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				</p>
			<?php endif; ?>
		</section>
		<?php
	}

	/* Settings panel ------------------------------------------------------------- */

	public static function render_panel() {
		ARNSMESU_Tool_UI::panel_open( 'woocommerce-order-tools', __( 'Invoices & Tracking', 'arn-smart-site-utilities-for-elementor' ), __( 'Numbered invoices customers can print, a tracking number per order, and the ARN Checkout Steps widget.', 'arn-smart-site-utilities-for-elementor' ) );

		if ( ! class_exists( 'WooCommerce', false ) ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'WooCommerce is not active: these features stay off until it is.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
			ARNSMESU_Tool_UI::panel_close();
			return;
		}

		self::load( 'invoice' );

		$s = self::settings();
		?>
		<input type="hidden" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'fields_present' ) ); ?>" value="1">
		<h3><?php esc_html_e( 'Invoices', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<?php
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'invoices', __( 'Give paid orders an invoice number (processing or completed, total above zero)', 'arn-smart-site-utilities-for-elementor' ), $s );
		self::text_field( 'invoice_prefix', __( 'Prefix', 'arn-smart-site-utilities-for-elementor' ), $s['invoice_prefix'], self::MAX_PREFIX );
		self::number_field( 'invoice_digits', __( 'Digits', 'arn-smart-site-utilities-for-elementor' ), $s['invoice_digits'], 1, 10, __( 'The number is padded with zeros to this length: 4 gives INV-0001.', 'arn-smart-site-utilities-for-elementor' ) );
		$next = ARNSMESU_Woo_Order_Tools_Invoice::last() + 1;
		self::number_field( 'invoice_next', __( 'Next invoice number', 'arn-smart-site-utilities-for-elementor' ), $next, $next, 999999999, __( 'It can only be raised, for example to go on from the numbers of another system.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<p class="description">' . esc_html__( 'Numbers follow each other without gaps and are never given twice; changing the prefix affects new invoices only. Other orders get a number from the "Invoice & tracking" box of the order. The invoice is a printable page with the company details of Global Company Information (or the store address of WooCommerce), the addresses, the items and the totals; customers open it from My Account.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		?>
		<h3><?php esc_html_e( 'Tracking', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<?php
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'tracking', __( 'Add a tracking number to orders ("Invoice & tracking" box of the order)', 'arn-smart-site-utilities-for-elementor' ), $s );
		self::text_field( 'carrier', __( 'Usual carrier', 'arn-smart-site-utilities-for-elementor' ), $s['carrier'], self::MAX_CARRIER );
		self::text_field( 'tracking_link', __( 'Tracking link of the usual carrier', 'arn-smart-site-utilities-for-elementor' ), $s['tracking_link'], ARNSMESU_Woo_Order_Tools_Tracking::MAX_LINK, __( 'Optional. An http or https address; {tracking_number}, {postcode} and {country} are filled in.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<p class="description">' . esc_html__( 'The usual carrier and link fill the box of an order without a shipment. The customer sees the carrier, the number and the link on the order page of My Account, on the order received page and in the order e-mails.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		?>
		<h3><?php esc_html_e( 'ARN Checkout Steps', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<p class="description"><?php esc_html_e( 'An Elementor widget for the cart, checkout and order received pages: Cart → Checkout → Order received, with the current step marked. It needs no switch.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
		ARNSMESU_Tool_UI::panel_close();
	}

	/** A text field of the panel. */
	private static function text_field( $field, $label, $value, $max, $help = '' ) {
		$id = 'arnsmesu-order-tools-' . str_replace( '_', '-', $field );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input id="<?php echo esc_attr( $id ); ?>" type="text" class="regular-text" maxlength="<?php echo esc_attr( $max ); ?>" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, $field ) ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php if ( $help ) : ?>
				<p class="description"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** A number field of the panel. */
	private static function number_field( $field, $label, $value, $min, $max, $help = '' ) {
		$id = 'arnsmesu-order-tools-' . str_replace( '_', '-', $field );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input id="<?php echo esc_attr( $id ); ?>" type="number" step="1" class="small-text" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, $field ) ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php if ( $help ) : ?>
				<p class="description"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
