<?php
/**
 * Customer Order Changes: who may change which order, and when.
 *
 * allows() answers for the buttons and again for every posted form: the
 * change is switched on, the order is a WooCommerce order of the logged-in
 * customer (guest orders never), WooCommerce lets the customer see it (cancel:
 * cancel it), its status is one the store chose and never completed,
 * cancelled or refunded, it is within the time limit and it has not shipped
 * (shipped()). A new address needs an order that is delivered: exactly one
 * shipping method, which is not a pickup.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Edit_Rules {

	/** The changes: the delivery address and the cancellation. */
	const ACTIONS = array( 'address', 'cancel' );

	/** Statuses no change happens in, whatever the settings say. */
	const NEVER = array( 'completed', 'cancelled', 'refunded', 'checkout-draft', 'trash' );

	/** Shipping methods where the customer picks the order up: no delivery address. */
	const PICKUP_METHODS = array( 'local_pickup', 'pickup_location' );

	/** Order meta of the tracking numbers of WooCommerce Shipment Tracking and Advanced Shipment Tracking. */
	const WC_TRACKING_META = '_wc_shipment_tracking_items';

	/**
	 * Order statuses a store can choose: WooCommerce's and those other plugins
	 * add, without "wc-", except NEVER.
	 *
	 * @return array<string,string> Status => name.
	 */
	public static function status_options() {
		$options = array();
		foreach ( wc_get_order_statuses() as $status => $name ) {
			$status = 0 === strpos( $status, 'wc-' ) ? substr( $status, 3 ) : $status;
			if ( ! in_array( $status, self::NEVER, true ) ) {
				$options[ $status ] = $name;
			}
		}
		return $options;
	}

	/**
	 * Submitted statuses reduced to status_options(); none: the defaults.
	 *
	 * @param mixed    $raw      Submitted or saved statuses.
	 * @param string[] $defaults Default statuses.
	 * @return string[]
	 */
	public static function clean_statuses( $raw, array $defaults ) {
		$statuses = array_values( array_intersect( array_keys( self::status_options() ), array_map( 'sanitize_key', (array) $raw ) ) );
		return $statuses ? $statuses : $defaults;
	}

	/**
	 * Whether the logged-in customer may make the change to the order now.
	 *
	 * @param WC_Order|mixed $order    Order.
	 * @param string         $action   address or cancel.
	 * @param array          $settings Module settings.
	 * @return bool
	 */
	public static function allows( $order, $action, array $settings ) {
		if ( ! in_array( $action, self::ACTIONS, true ) || empty( $settings[ $action ] ) ) {
			return false;
		}
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return false;
		}

		$user_id = get_current_user_id();
		if ( $user_id <= 0 || (int) $order->get_customer_id() !== $user_id ) {
			return false;
		}
		if ( ! current_user_can( 'cancel' === $action ? 'cancel_order' : 'view_order', $order->get_id() ) ) {
			return false;
		}

		if ( $order->has_status( self::NEVER ) || ! $order->has_status( (array) $settings[ $action . '_statuses' ] ) ) {
			return false;
		}
		if ( ! self::within_time( $order, (int) $settings[ $action . '_hours' ] ) ) {
			return false;
		}
		if ( self::shipped( $order ) ) {
			return false;
		}

		return 'address' !== $action || self::delivered( $order );
	}

	/**
	 * Whether the order has shipped: Invoices & Tracking keeps a shipment of it
	 * (also while its tracking is off), or WooCommerce Shipment Tracking or
	 * Advanced Shipment Tracking keep a tracking number on it.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private static function shipped( $order ) {
		if ( ! empty( $order->get_meta( self::WC_TRACKING_META, true ) ) ) {
			return true;
		}
		ARNSMESU_Woo_Order_Tools::load( 'tracking' );
		return null !== ARNSMESU_Woo_Order_Tools_Tracking::get( $order );
	}

	/**
	 * Whether the order is within the time limit, counted from the moment it was placed.
	 *
	 * @param WC_Order $order Order.
	 * @param int      $hours Time limit; 0 for none.
	 * @return bool
	 */
	private static function within_time( $order, $hours ) {
		if ( $hours <= 0 ) {
			return true;
		}
		$created = $order->get_date_created();
		return $created && time() - $created->getTimestamp() <= $hours * HOUR_IN_SECONDS;
	}

	/**
	 * Whether the order is delivered to an address by one shipping method.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function delivered( $order ) {
		$lines = $order->get_shipping_methods();
		if ( 1 !== count( $lines ) || ! $order->needs_shipping_address() ) {
			return false;
		}
		$line = reset( $lines );
		return ! in_array( $line->get_method_id(), self::PICKUP_METHODS, true );
	}
}
