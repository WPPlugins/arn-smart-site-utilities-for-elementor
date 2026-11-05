<?php
/**
 * Customer Order Changes: the cancellation of an order and its payment.
 *
 * The order is cancelled the way WooCommerce cancels an order the customer
 * cancels (WC_Form_Handler::cancel_order()): update_status( 'cancelled' ), which
 * gives the stock back through WooCommerce (wc_maybe_increase_stock_levels(),
 * once, while the order keeps its "stock reduced" mark), then the
 * woocommerce_cancelled_order action.
 *
 * A paid order (WooCommerce's paid statuses; cash on delivery is never paid
 * before it ships) keeps what it has not refunded yet. With the "manual"
 * setting (the default) the store refunds it: the order note and the e-mail to
 * the store say what to refund. With "auto" WooCommerce refunds it through the
 * payment method when the method supports refunds (wc_create_refund() with
 * refund_payment, without restocking, since the cancellation gave the stock
 * back); WooCommerce then marks the fully refunded order "Refunded". A method
 * without refunds, or a refund that fails, leaves it to the store as with
 * "manual".
 *
 * The store hears of it through WooCommerce's own "Cancelled order" e-mail,
 * sent once the payment is dealt with: the e-mail WooCommerce sends while the
 * status changes waits, and is sent afterwards with two more lines (the
 * customer cancelled it in My Account, and what happened to the payment)
 * before its order table, in HTML and in plain text. While WooCommerce defers
 * its e-mails to the background, its own e-mail goes as it is and the order
 * notes keep the payment line.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Edit_Cancel {

	/** WooCommerce's ID and key of its "Cancelled order" e-mail to the store. */
	const WC_EMAIL_ID  = 'cancelled_order';
	const WC_EMAIL_KEY = 'WC_Email_Cancelled_Order';

	/** @var array<int,string[]> Lines of the "Cancelled order" e-mail by order ID: the cancellations of this request. */
	private static $email_lines = array();

	/** @var bool Whether WooCommerce was about to send its "Cancelled order" e-mail while it was held. */
	private static $email_held = false;

	/**
	 * The paid amount a cancellation gives back: what is not refunded yet of a
	 * paid order; 0 for an unpaid order and for cash on delivery.
	 *
	 * @param WC_Order $order Order.
	 * @return float
	 */
	public static function refundable( $order ) {
		if ( ! $order->is_paid() || 'cod' === $order->get_payment_method() ) {
			return 0.0;
		}
		return max( 0.0, (float) $order->get_remaining_refund_amount() );
	}

	/**
	 * Cancels the order, deals with its payment and tells the store and the customer.
	 *
	 * @param WC_Order $order Order the customer may cancel (ARNSMESU_Woo_Order_Edit_Rules::allows()).
	 */
	public static function cancel( $order ) {
		$amount   = self::refundable( $order );
		$order_id = $order->get_id();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter: whether it sends its e-mails in the background.
		$deferred = (bool) apply_filters( 'woocommerce_defer_transactional_emails', false );

		if ( WC()->session && $order_id === absint( WC()->session->get( 'order_awaiting_payment' ) ) ) {
			WC()->session->set( 'order_awaiting_payment', false );
		}

		// WooCommerce's "Cancelled order" e-mail waits until the payment is dealt with.
		self::$email_held = false;
		if ( ! $deferred ) {
			add_filter( 'woocommerce_email_enabled_' . self::WC_EMAIL_ID, array( __CLASS__, 'hold_email' ), PHP_INT_MAX );
		}
		$order->update_status( 'cancelled', __( 'Cancelled by the customer in My Account.', 'arn-smart-site-utilities-for-elementor' ) );
		if ( ! $deferred ) {
			remove_filter( 'woocommerce_email_enabled_' . self::WC_EMAIL_ID, array( __CLASS__, 'hold_email' ), PHP_INT_MAX );
		}

		/** This action is documented in WooCommerce's WC_Form_Handler::cancel_order(). */
		do_action( 'woocommerce_cancelled_order', $order_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's action of an order the customer cancelled.

		$payment = self::payment( $order, $amount );
		if ( '' !== $payment['note'] ) {
			$order->add_order_note( $payment['note'] );
		}

		// Sent only when WooCommerce was about to send it (the status change and the e-mail settings allow it).
		if ( self::$email_held ) {
			self::$email_lines[ $order_id ] = array(
				esc_html__( 'The customer cancelled the order in My Account.', 'arn-smart-site-utilities-for-elementor' ),
				'' !== $payment['note'] ? $payment['note'] : esc_html__( 'The order was not paid: there is nothing to refund.', 'arn-smart-site-utilities-for-elementor' ),
			);
			add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'email_lines' ), 5, 4 );

			$emails = WC()->mailer()->get_emails();
			$fresh  = wc_get_order( $order_id );
			if ( isset( $emails[ self::WC_EMAIL_KEY ] ) && $fresh instanceof WC_Order ) {
				$emails[ self::WC_EMAIL_KEY ]->trigger( $order_id, $fresh );
			}
		}

		wc_add_notice( $payment['notice'], 'success' );
	}

	/**
	 * woocommerce_email_enabled_cancelled_order while the status changes: notes
	 * that WooCommerce would send its e-mail now and holds it back.
	 *
	 * @param bool $enabled Whether the e-mail is on.
	 * @return bool
	 */
	public static function hold_email( $enabled ) {
		self::$email_held = self::$email_held || (bool) $enabled;
		return false;
	}

	/**
	 * woocommerce_email_before_order_table: the lines of a cancellation of this
	 * request in WooCommerce's "Cancelled order" e-mail, and in no other e-mail.
	 *
	 * @param WC_Order|mixed $order         Order of the e-mail.
	 * @param bool           $sent_to_admin Whether it goes to the store.
	 * @param bool           $plain_text    Plain text e-mail.
	 * @param WC_Email|mixed $email         The e-mail.
	 */
	public static function email_lines( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( ! $email instanceof WC_Email || self::WC_EMAIL_ID !== $email->id || ! $order instanceof WC_Order || ! isset( self::$email_lines[ $order->get_id() ] ) ) {
			return;
		}

		foreach ( self::$email_lines[ $order->get_id() ] as $line ) {
			if ( $plain_text ) {
				echo esc_html( wp_strip_all_tags( html_entity_decode( $line, ENT_QUOTES, 'UTF-8' ) ) ) . "\n\n";
			} else {
				echo '<p>' . wp_kses( $line, ARNSMESU_Text_Support::price_allowed_html() ) . '</p>';
			}
		}
	}

	/**
	 * What happens to the payment: the order note (HTML, '' when nothing was
	 * paid) and the customer's notice (HTML).
	 *
	 * @param WC_Order $order  Cancelled order.
	 * @param float    $amount Amount to give back.
	 * @return array{note:string,notice:string}
	 */
	private static function payment( $order, $amount ) {
		$number = esc_html( $order->get_order_number() );

		if ( $amount <= 0 ) {
			return array(
				'note'   => '',
				/* translators: %s: Order number. */
				'notice' => sprintf( __( 'Order #%s was cancelled.', 'arn-smart-site-utilities-for-elementor' ), $number ),
			);
		}

		$price    = wc_price( $amount, array( 'currency' => $order->get_currency() ) );
		$method   = esc_html( '' !== $order->get_payment_method_title() ? $order->get_payment_method_title() : $order->get_payment_method() );
		$settings = ARNSMESU_Woo_Order_Edit::settings();
		/* translators: 1: Order number, 2: Amount paid, with the currency. */
		$store_refunds = sprintf( __( 'Order #%1$s was cancelled. We will refund your payment of %2$s.', 'arn-smart-site-utilities-for-elementor' ), $number, $price );

		if ( 'auto' !== $settings['refund'] ) {
			return array(
				/* translators: 1: Amount paid, with the currency, 2: Payment method. */
				'note'   => sprintf( __( 'Payment not refunded automatically: refund %1$s to the customer through %2$s.', 'arn-smart-site-utilities-for-elementor' ), $price, $method ),
				'notice' => $store_refunds,
			);
		}

		$gateway = wc_get_payment_gateway_by_order( $order );
		if ( ! $gateway || ! $gateway->can_refund_order( $order ) ) {
			return array(
				/* translators: 1: Payment method, 2: Amount paid, with the currency. */
				'note'   => sprintf( __( 'Payment not refunded automatically, %1$s cannot refund automatically: refund %2$s to the customer.', 'arn-smart-site-utilities-for-elementor' ), $method, $price ),
				'notice' => $store_refunds,
			);
		}

		$refund = wc_create_refund(
			array(
				'amount'         => $amount,
				'reason'         => __( 'Order cancelled by the customer in My Account.', 'arn-smart-site-utilities-for-elementor' ),
				'order_id'       => $order->get_id(),
				'refund_payment' => true,
				'restock_items'  => false,
			)
		);

		if ( is_wp_error( $refund ) ) {
			return array(
				/* translators: 1: Amount paid, with the currency, 2: Error of the payment method, 3: Payment method. */
				'note'   => sprintf( __( 'Automatic refund of %1$s failed (%2$s): refund it to the customer through %3$s.', 'arn-smart-site-utilities-for-elementor' ), $price, esc_html( $refund->get_error_message() ), $method ),
				'notice' => $store_refunds,
			);
		}

		return array(
			/* translators: 1: Amount refunded, with the currency, 2: Payment method. */
			'note'   => sprintf( __( 'Refunded %1$s automatically through %2$s.', 'arn-smart-site-utilities-for-elementor' ), $price, $method ),
			/* translators: 1: Order number, 2: Amount refunded, with the currency. */
			'notice' => sprintf( __( 'Order #%1$s was cancelled and %2$s was refunded to your payment method.', 'arn-smart-site-utilities-for-elementor' ), $number, $price ),
		);
	}
}
