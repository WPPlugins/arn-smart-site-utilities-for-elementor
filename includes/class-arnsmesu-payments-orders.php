<?php
/**
 * Single-price sale (4.0.0): the orders.
 *
 * Each payment line keeps its state in the order item meta "_arnvx_pay_state":
 * pending → paid → cancelled or refunded (a cancelled line, a failed payment for
 * example, may still become paid). A change of state is an UPDATE of that row
 * from the state it must be in, so of two hooks or two requests only the first
 * one changes it and fires the event: WooCommerce reports a payment through
 * payment_complete(), the Processing status and the Completed status, often in
 * the same request, and a gateway's notification and the customer's return can
 * come at the same moment. The order item tables are the same for HPOS and the
 * posts store. ARN Smart Vendix keeps the same state under the same name, so an
 * event never fires twice when one plugin goes on with the other's orders.
 *
 * Events (each once per line):
 * - "arnsmesu/payments/paid" ( $order, $item, $kind, $object_id, $mode ) on
 *   woocommerce_payment_complete, woocommerce_order_status_processing and
 *   woocommerce_order_status_completed. An order paid on delivery (cash on
 *   delivery, "arnsmesu/payments/pay_on_delivery_methods") is Processing before
 *   any money is taken: its lines are paid when it is Completed, or reported
 *   paid with payment_complete();
 * - "arnsmesu/payments/cancelled" ( $order, $item, $kind, $object_id, $mode,
 *   $was_paid ) on woocommerce_order_status_cancelled and _failed;
 * - "arnsmesu/payments/refunded" ( $order, $item, $kind, $object_id, $mode,
 *   $amount, $full ): with $full false for each refund that returns part of a
 *   paid line (its items listed in the refund), and once with $full true when
 *   the line is refunded in full (all its items listed in refunds, or the order
 *   refunded in full, also by an amount without items). $amount is what the
 *   line has had back so far, taxes included, in the order currency.
 * $mode is "full" for the lines of this plugin; an order that ARN Smart Vendix
 * placed keeps its own mode. A deposit of such an order cancelled or refunded in
 * full cancels its balance order while it still waits for payment, as Vendix does.
 *
 * An order that holds only lines of kinds with "complete" becomes Completed when
 * paid (woocommerce_payment_complete_order_status). Order pages link a payment
 * line to its object.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Payments_Orders {

	/** States of a payment line. */
	const PENDING   = 'pending';
	const PAID      = 'paid';
	const CANCELLED = 'cancelled';
	const REFUNDED  = 'refunded';

	/** Order meta of a deposit order ARN Smart Vendix placed: its balance order's ID. */
	const BALANCE_META = '_arnvx_pay_balance_order';

	/**
	 * The order hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'paid' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'paid' ), 10, 2 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'paid' ), 10, 2 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'cancelled' ), 10, 2 );
		add_action( 'woocommerce_order_status_failed', array( __CLASS__, 'cancelled' ), 10, 2 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'fully_refunded' ), 10, 2 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'refund_created' ), 10, 2 );
		add_filter( 'woocommerce_payment_complete_order_status', array( __CLASS__, 'complete_status' ), 10, 3 );
		add_filter( 'woocommerce_order_item_permalink', array( __CLASS__, 'item_permalink' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_meta' ) );
	}

	/**
	 * The order of a hook: the one it passed, else the one of its ID.
	 *
	 * @param int|mixed $order_id Order ID.
	 * @param mixed     $order    Order, when the hook passes it.
	 * @return WC_Order|null
	 */
	private static function order( $order_id, $order ) {
		if ( $order instanceof WC_Order ) {
			return $order;
		}
		$order = wc_get_order( absint( $order_id ) );
		return $order instanceof WC_Order ? $order : null;
	}

	/**
	 * The payment lines of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return WC_Order_Item_Product[] By item ID.
	 */
	public static function lines( WC_Order $order ) {
		$lines = array();
		if ( 'yes' !== $order->get_meta( ARNSMESU_Payments::ORDER_META ) ) {
			return $lines;
		}
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( $item instanceof WC_Order_Item_Product && '' !== (string) $item->get_meta( ARNSMESU_Payments::META_KIND ) ) {
				$lines[ (int) $item_id ] = $item;
			}
		}
		return $lines;
	}

	/**
	 * Kind, object and mode of a payment line.
	 *
	 * @param WC_Order_Item_Product $item Line.
	 * @return array{0:string,1:int,2:string}
	 */
	private static function line_data( WC_Order_Item_Product $item ) {
		return array(
			(string) $item->get_meta( ARNSMESU_Payments::META_KIND ),
			(int) $item->get_meta( ARNSMESU_Payments::META_OBJECT ),
			(string) $item->get_meta( ARNSMESU_Payments::META_MODE ),
		);
	}

	/**
	 * The stored state of a line, read past every cache.
	 *
	 * @param int $item_id Order item ID.
	 * @return string
	 */
	public static function state( $item_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The state another request may have changed a moment ago.
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE order_item_id = %d AND meta_key = %s LIMIT 1', $wpdb->prefix . 'woocommerce_order_itemmeta', absint( $item_id ), ARNSMESU_Payments::META_STATE ) );
	}

	/**
	 * Moves a line to a state when it is in one of the given states. Each try is
	 * one UPDATE from one state, so only one hook or request wins.
	 *
	 * @param WC_Order_Item_Product $item Line.
	 * @param string[]              $from States it may come from.
	 * @param string                $to   New state.
	 * @return bool Whether this call changed it.
	 */
	private static function claim( WC_Order_Item_Product $item, array $from, $to ) {
		global $wpdb;
		$item_id = (int) $item->get_id();
		if ( ! $item_id ) {
			return false;
		}

		$changed = 0;
		foreach ( $from as $state ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One atomic change of the line's state; the order item meta API cannot change a value only when it still is the old one.
			$changed = (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_value = %s WHERE order_item_id = %d AND meta_key = %s AND meta_value = %s', $wpdb->prefix . 'woocommerce_order_itemmeta', $to, $item_id, ARNSMESU_Payments::META_STATE, $state ) );
			if ( $changed > 0 ) {
				break;
			}
		}
		if ( $changed < 1 ) {
			return false;
		}

		// The caches of the line's meta, and the line in memory, follow without a save
		// (a later save of the order must not write the old state back).
		wp_cache_delete( $item_id, 'order_item_meta' );
		WC_Cache_Helper::invalidate_cache_group( 'object_' . $item_id );
		$item->update_meta_data( ARNSMESU_Payments::META_STATE, $to );
		foreach ( $item->get_meta_data() as $meta ) {
			if ( ARNSMESU_Payments::META_STATE === $meta->key ) {
				$meta->apply_changes();
			}
		}
		return true;
	}

	/**
	 * Whether the Processing status of an order is not a payment: an order paid on
	 * delivery is Processing until the shop takes the money.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function paid_on_delivery( WC_Order $order ) {
		if ( 'woocommerce_order_status_processing' !== current_filter() ) {
			return false;
		}

		/**
		 * Payment methods whose orders are Processing before the money is taken. Their
		 * payment lines are paid when the order is Completed, or reported paid with
		 * payment_complete(), not when it is Processing.
		 *
		 * @since 4.0.0
		 *
		 * @param string[] $methods Payment method IDs. Default: cash on delivery.
		 * @param WC_Order $order   Order.
		 */
		$methods = (array) apply_filters( 'arnsmesu/payments/pay_on_delivery_methods', array( 'cod' ), $order );
		return in_array( $order->get_payment_method(), $methods, true );
	}

	/**
	 * woocommerce_payment_complete, woocommerce_order_status_processing and
	 * woocommerce_order_status_completed: "paid" for each line not paid yet;
	 * Processing of an order paid on delivery is not a payment.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order (status hooks).
	 * @return void
	 */
	public static function paid( $order_id, $order = null ) {
		$order = self::order( $order_id, $order );
		if ( ! $order || self::paid_on_delivery( $order ) ) {
			return;
		}

		foreach ( self::lines( $order ) as $item ) {
			if ( ! self::claim( $item, array( self::PENDING, self::CANCELLED ), self::PAID ) ) {
				continue;
			}
			list( $kind, $object_id, $mode ) = self::line_data( $item );

			/**
			 * A payment line was paid (once per line).
			 *
			 * @since 4.0.0
			 *
			 * @param WC_Order              $order     Order.
			 * @param WC_Order_Item_Product $item      Line.
			 * @param string                $kind      Kind.
			 * @param int                   $object_id Object.
			 * @param string                $mode      "full" (an order of ARN Smart Vendix keeps its own mode).
			 */
			do_action( 'arnsmesu/payments/paid', $order, $item, $kind, $object_id, $mode );
		}
	}

	/**
	 * woocommerce_order_status_cancelled and _failed: "cancelled" for each line
	 * still pending or paid; the open balance order of a cancelled deposit goes too.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 * @return void
	 */
	public static function cancelled( $order_id, $order = null ) {
		$order = self::order( $order_id, $order );
		if ( ! $order ) {
			return;
		}

		foreach ( self::lines( $order ) as $item ) {
			$was_paid = self::claim( $item, array( self::PAID ), self::CANCELLED );
			if ( ! $was_paid && ! self::claim( $item, array( self::PENDING ), self::CANCELLED ) ) {
				continue;
			}
			list( $kind, $object_id, $mode ) = self::line_data( $item );

			/**
			 * A payment line was cancelled: the order was cancelled or its payment failed.
			 *
			 * @since 4.0.0
			 *
			 * @param WC_Order              $order     Order.
			 * @param WC_Order_Item_Product $item      Line.
			 * @param string                $kind      Kind.
			 * @param int                   $object_id Object.
			 * @param string                $mode      "full" (an order of ARN Smart Vendix keeps its own mode).
			 * @param bool                  $was_paid  Whether the line was paid before.
			 */
			do_action( 'arnsmesu/payments/cancelled', $order, $item, $kind, $object_id, $mode, $was_paid );

			if ( 'deposit' === $mode ) {
				/* translators: %s: Number of the deposit order. */
				self::drop_balance( $order, sprintf( __( 'The deposit order #%s was cancelled.', 'arn-smart-site-utilities-for-elementor' ), $order->get_order_number() ) );
			}
		}
	}

	/**
	 * woocommerce_order_status_refunded: the order was refunded in full; each paid
	 * line is refunded in full (also after a refund of an amount without items).
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 * @return void
	 */
	public static function fully_refunded( $order_id, $order = null ) {
		$order = self::order( $order_id, $order );
		if ( ! $order ) {
			return;
		}
		foreach ( self::lines( $order ) as $item ) {
			if ( self::claim( $item, array( self::PAID ), self::REFUNDED ) ) {
				self::fire_refunded( $order, $item, (float) $item->get_total() + (float) $item->get_total_tax(), true );
			}
		}
	}

	/**
	 * woocommerce_order_refunded: a refund that lists payment lines.
	 *
	 * @param int $order_id  Order ID.
	 * @param int $refund_id Refund ID.
	 * @return void
	 */
	public static function refund_created( $order_id, $refund_id ) {
		$order  = wc_get_order( absint( $order_id ) );
		$refund = wc_get_order( absint( $refund_id ) );
		if ( ! $order instanceof WC_Order || ! $refund instanceof WC_Order_Refund ) {
			return;
		}
		$lines = self::lines( $order );
		if ( ! $lines ) {
			return;
		}

		foreach ( $refund->get_items() as $refund_item ) {
			$item_id = (int) $refund_item->get_meta( '_refunded_item_id' );
			if ( ! isset( $lines[ $item_id ] ) || self::PAID !== self::state( $item_id ) ) {
				continue;
			}
			$item   = $lines[ $item_id ];
			$amount = self::refunded_amount( $order, $item );
			$full   = abs( (float) $order->get_qty_refunded_for_item( $item_id ) ) >= (float) $item->get_quantity()
				|| $amount >= round( (float) $item->get_total() + (float) $item->get_total_tax(), wc_get_price_decimals() );

			if ( ! $full ) {
				self::fire_refunded( $order, $item, $amount, false );
			} elseif ( self::claim( $item, array( self::PAID ), self::REFUNDED ) ) {
				self::fire_refunded( $order, $item, $amount, true );
			}
		}
	}

	/**
	 * What a line has had back so far, taxes included.
	 *
	 * @param WC_Order              $order Order.
	 * @param WC_Order_Item_Product $item  Line.
	 * @return float
	 */
	private static function refunded_amount( WC_Order $order, WC_Order_Item_Product $item ) {
		$item_id = (int) $item->get_id();
		$amount  = abs( (float) $order->get_total_refunded_for_item( $item_id ) );
		$taxes   = $item->get_taxes();
		foreach ( isset( $taxes['total'] ) ? array_keys( (array) $taxes['total'] ) : array() as $rate_id ) {
			$amount += abs( (float) $order->get_tax_refunded_for_item( $item_id, $rate_id ) );
		}
		return round( $amount, wc_get_price_decimals() );
	}

	/**
	 * Fires "refunded" for a line; a deposit refunded in full takes its open
	 * balance order with it.
	 *
	 * @param WC_Order              $order  Order.
	 * @param WC_Order_Item_Product $item   Line.
	 * @param float                 $amount What the line has had back so far.
	 * @param bool                  $full   Whether the line is refunded in full.
	 * @return void
	 */
	private static function fire_refunded( WC_Order $order, WC_Order_Item_Product $item, $amount, $full ) {
		list( $kind, $object_id, $mode ) = self::line_data( $item );

		/**
		 * A paid payment line was refunded, in part or in full.
		 *
		 * @since 4.0.0
		 *
		 * @param WC_Order              $order     Order.
		 * @param WC_Order_Item_Product $item      Line.
		 * @param string                $kind      Kind.
		 * @param int                   $object_id Object.
		 * @param string                $mode      "full" (an order of ARN Smart Vendix keeps its own mode).
		 * @param float                 $amount    Refunded for the line so far, taxes included (order currency).
		 * @param bool                  $full      Whether the line is refunded in full (once per line).
		 */
		do_action( 'arnsmesu/payments/refunded', $order, $item, $kind, $object_id, $mode, (float) $amount, (bool) $full );

		if ( $full && 'deposit' === $mode ) {
			/* translators: %s: Number of the deposit order. */
			self::drop_balance( $order, sprintf( __( 'The deposit of order #%s was refunded.', 'arn-smart-site-utilities-for-elementor' ), $order->get_order_number() ) );
		}
	}

	/**
	 * Cancels the balance order of a deposit order ARN Smart Vendix placed while it
	 * still waits for payment: nothing is left to pay once the deposit is cancelled
	 * or refunded in full.
	 *
	 * @param WC_Order $order  Deposit order.
	 * @param string   $reason Order note.
	 * @return void
	 */
	private static function drop_balance( WC_Order $order, $reason ) {
		$balance_id = (int) $order->get_meta( self::BALANCE_META );
		$balance    = $balance_id ? wc_get_order( $balance_id ) : null;
		if ( $balance instanceof WC_Order && $balance->needs_payment() ) {
			$balance->update_status( 'cancelled', $reason );
		}
	}

	/**
	 * woocommerce_payment_complete_order_status: Completed for an order that holds
	 * only payment lines of kinds that ask for it.
	 *
	 * @param string        $status   Status WooCommerce chose.
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 * @return string
	 */
	public static function complete_status( $status, $order_id, $order = null ) {
		$order = self::order( $order_id, $order );
		if ( ! $order ) {
			return $status;
		}
		$lines = self::lines( $order );
		if ( ! $lines || count( $lines ) !== count( $order->get_items() ) ) {
			return $status;
		}
		foreach ( $lines as $item ) {
			$args = ARNSMESU_Payments::kind( (string) $item->get_meta( ARNSMESU_Payments::META_KIND ) );
			if ( ! $args || ! $args['complete'] ) {
				return $status;
			}
		}
		return 'completed';
	}

	/**
	 * woocommerce_order_item_permalink: a payment line links to its object.
	 *
	 * @param string                $permalink Product link.
	 * @param WC_Order_Item_Product $item      Line.
	 * @return string
	 */
	public static function item_permalink( $permalink, $item ) {
		if ( ! $item instanceof WC_Order_Item_Product || '' === (string) $item->get_meta( ARNSMESU_Payments::META_KIND ) ) {
			return $permalink;
		}
		list( $kind, $object_id ) = self::line_data( $item );
		return ARNSMESU_Payments::object_url( $kind, $object_id );
	}

	/**
	 * woocommerce_hidden_order_itemmeta: the order screen neither lists nor offers to
	 * edit the meta of a payment line. Saving or recalculating the order's lines would
	 * otherwise write back the values the page was loaded with, the line's state too.
	 *
	 * @param string[] $keys Order item meta keys the order screen does not list.
	 * @return string[]
	 */
	public static function hidden_meta( $keys ) {
		return array_merge(
			(array) $keys,
			array(
				ARNSMESU_Payments::META_KIND,
				ARNSMESU_Payments::META_OBJECT,
				ARNSMESU_Payments::META_MODE,
				ARNSMESU_Payments::META_FULL,
				ARNSMESU_Payments::META_STATE,
			)
		);
	}
}
