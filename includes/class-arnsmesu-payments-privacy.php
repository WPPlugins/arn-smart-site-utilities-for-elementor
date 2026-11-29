<?php
/**
 * Single-price sale (4.0.0): personal data.
 *
 * Payment lines are order lines: Tools → Export Personal Data lists, with each
 * order WooCommerce exports, what was paid for, the payment type and its state
 * (woocommerce_privacy_export_order_personal_data). The kind, the object and the
 * amount hold no personal data of their own; WooCommerce's order eraser
 * anonymises the order they belong to, and the lines stay as the store's record
 * of the sale. The privacy policy guide says so.
 *
 * Registered in wp-admin only (the personal data tools run through admin-ajax),
 * as the store modules do.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Payments_Privacy {

	/**
	 * The export lines and the policy text.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'woocommerce_privacy_export_order_personal_data', array( __CLASS__, 'export' ), 10, 2 );
		if ( ! wp_doing_ajax() ) {
			add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		}
	}

	/**
	 * woocommerce_privacy_export_order_personal_data: the payment lines of an order.
	 *
	 * @param array    $personal_data Name/value pairs of the order.
	 * @param WC_Order $order         Order.
	 * @return array
	 */
	public static function export( $personal_data, $order ) {
		$personal_data = is_array( $personal_data ) ? $personal_data : array();
		if ( ! $order instanceof WC_Order ) {
			return $personal_data;
		}

		$states = array(
			ARNSMESU_Payments_Orders::PENDING   => __( 'Waiting for payment', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Payments_Orders::PAID      => __( 'Paid', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Payments_Orders::CANCELLED => __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Payments_Orders::REFUNDED  => __( 'Refunded', 'arn-smart-site-utilities-for-elementor' ),
		);

		foreach ( ARNSMESU_Payments_Orders::lines( $order ) as $item_id => $item ) {
			$mode  = (string) $item->get_meta( ARNSMESU_Payments::META_MODE );
			$state = ARNSMESU_Payments_Orders::state( $item_id );

			$personal_data[] = array(
				'name'  => __( 'Paid for', 'arn-smart-site-utilities-for-elementor' ),
				'value' => $item->get_name(),
			);
			$personal_data[] = array(
				'name'  => __( 'Payment type', 'arn-smart-site-utilities-for-elementor' ),
				// An order that ARN Smart Vendix placed may name another mode; it is shown as stored.
				'value' => ARNSMESU_Payments::MODE === $mode ? __( 'Full price', 'arn-smart-site-utilities-for-elementor' ) : $mode,
			);
			$personal_data[] = array(
				'name'  => __( 'Payment status', 'arn-smart-site-utilities-for-elementor' ),
				'value' => isset( $states[ $state ] ) ? $states[ $state ] : $state,
			);
		}

		return $personal_data;
	}

	/**
	 * admin_init: the text for the privacy policy guide.
	 *
	 * @return void
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__( 'Some features of this site (such as paid listings, bookings or tickets) are paid through the store checkout. The order then records what was paid for and whether it was paid, cancelled or refunded. These records are part of the order: they are exported with it and kept with it as the store\'s record of the sale when the order\'s personal data is removed.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		wp_add_privacy_policy_content( __( 'ARN Smart Site Utilities payments', 'arn-smart-site-utilities-for-elementor' ), wp_kses_post( $text ) );
	}
}
