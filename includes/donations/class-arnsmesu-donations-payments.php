<?php
/**
 * Donations: the payment kind "donation" of this plugin's single-price sale service and its
 * events (temel-a/paket-F2.md; bilet-e/ONERI.md K22; user decision S3).
 *
 * - The kind takes no tax (S3), no discount, completes the order when paid.
 * - A donation is the object of its payment line: the price is the stored row's amount while it
 *   waits for its payment (at most PENDING_HOURS), never the request's.
 * - Paid, failed, cancelled and refunded lines move the donation through
 *   ARNSMESU_Donations_Ledger (once each; a partial refund changes nothing). Only the WooCommerce
 *   line a donation is paid with may cancel or refund it: a second checkout of the same donation
 *   (two browser tabs), paid or abandoned, never takes the first payment off the totals; a second
 *   payment is noted on its order and the site is told to refund it.
 *
 * ARN Smart Vendix takes donations with the same kind, object and tables, so a donation started
 * while the other plugin runs is finished there.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Payments {

	/** Payment kind of a donation. */
	const KIND = 'donation';

	/** Hours a started donation can still be paid. */
	const PENDING_HOURS = 48;

	/** @var bool Whether the module is on in this request. */
	private static $on = false;

	/**
	 * Hooks the payment kind and its events (WooCommerce sites; the module on, or its donations
	 * still waiting for their payment).
	 *
	 * @param bool $on Whether the module is on.
	 * @return void
	 */
	public static function init( $on ) {
		self::$on = (bool) $on;
		add_action( 'arnsmesu/payments/register', array( __CLASS__, 'register_step' ) );
		add_action( 'arnsmesu/payments/paid', array( __CLASS__, 'on_paid' ), 10, 5 );
		add_action( 'arnsmesu/payments/cancelled', array( __CLASS__, 'on_cancelled' ), 10, 6 );
		add_action( 'arnsmesu/payments/refunded', array( __CLASS__, 'on_refunded' ), 10, 7 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thanks' ), 5 );
	}

	/**
	 * The register step (arnsmesu/payments/register): the kind while the module is on, or while
	 * the kind has a carrier product (donations went through the sale service, so one may still
	 * wait for its payment). A store that never took donations gets no kind, and the service
	 * adds no cart or order hook for it.
	 *
	 * @return void
	 */
	public static function register_step() {
		if ( self::$on || isset( ARNSMESU_Payments_Carrier::carriers()[ self::KIND ] ) ) {
			self::register_kind();
		}
	}

	/**
	 * Registers the payment kind. Donations take no tax (S3).
	 *
	 * @return void
	 */
	public static function register_kind() {
		ARNSMESU_Payments::register_kind(
			self::KIND,
			array(
				'label'       => __( 'Donations', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Gifts to a campaign.', 'arn-smart-site-utilities-for-elementor' ),
				'object_type' => '',
				'price'       => array( __CLASS__, 'price' ),
				'can_buy'     => array( __CLASS__, 'can_buy' ),
				'line_name'   => array( __CLASS__, 'line_name' ),
				'permalink'   => array( __CLASS__, 'permalink' ),
				'taxable'     => false,
				'discounts'   => false,
				'complete'    => true,
			)
		);
	}

	/**
	 * Whether the sale service takes donations on this site now (WooCommerce and the kind).
	 *
	 * @return bool
	 */
	public static function ready() {
		return class_exists( 'ARNSMESU_Payments', false ) && null !== ARNSMESU_Payments::kind( self::KIND );
	}

	/* The kind's questions ------------------------------------------------------------------------ */

	/**
	 * The price of a donation: its stored gift (and a fee ARN Smart Vendix stored) while it waits
	 * for its payment.
	 *
	 * @param int $donation_id Donation.
	 * @param int $user_id     Buyer.
	 * @return float|WP_Error
	 */
	public static function price( $donation_id, $user_id ) {
		$row = self::payable_row( $donation_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return round( (float) $row['amount'] + (float) $row['fee_amount'], ARNSMESU_Donations::decimals() );
	}

	/**
	 * Whether a donation can be paid now.
	 *
	 * @param int    $donation_id Donation.
	 * @param int    $user_id     Buyer.
	 * @param string $mode        Payment mode (full).
	 * @return true|WP_Error
	 */
	public static function can_buy( $donation_id, $user_id, $mode ) {
		$row = self::payable_row( $donation_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! self::$on ) {
			return new WP_Error( 'donations_off', __( 'Donations are closed on this site right now.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$open = ARNSMESU_Donations_Post_Types::open( (int) $row['campaign_id'] );
		return is_wp_error( $open ) ? $open : true;
	}

	/**
	 * A one-off donation that may be paid: waiting for its payment (or after a failed one) and
	 * started within PENDING_HOURS.
	 *
	 * @param int $donation_id Donation.
	 * @return array|WP_Error
	 */
	private static function payable_row( $donation_id ) {
		$row = ARNSMESU_Donations_Ledger::get( $donation_id );
		if ( ! $row || 'one_off' !== $row['type'] || ! in_array( $row['status'], array( 'pending', 'failed' ), true ) || (float) $row['amount'] <= 0 ) {
			return new WP_Error( 'donations_pay_gone', __( 'This donation can no longer be paid. Please start a new one.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( strtotime( $row['created_gmt'] . ' UTC' ) < time() - self::PENDING_HOURS * HOUR_IN_SECONDS ) {
			return new WP_Error( 'donations_pay_expired', __( 'This donation link has expired. Please start a new donation.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $row;
	}

	/**
	 * Cart and order line name: "Donation: <campaign>", no personal data.
	 *
	 * @param int $donation_id Donation.
	 * @return string
	 */
	public static function line_name( $donation_id ) {
		$row   = ARNSMESU_Donations_Ledger::get( $donation_id );
		$title = $row ? ARNSMESU_Donations_Post_Types::title( (int) $row['campaign_id'] ) : '';
		/* translators: %s: campaign title. */
		return '' !== $title ? sprintf( __( 'Donation: %s', 'arn-smart-site-utilities-for-elementor' ), $title ) : __( 'Donation', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Where the line links to: the campaign page.
	 *
	 * @param int $donation_id Donation.
	 * @return string
	 */
	public static function permalink( $donation_id ) {
		$row = ARNSMESU_Donations_Ledger::get( $donation_id );
		$url = $row ? get_permalink( ARNSMESU_Multilingual::object_id( (int) $row['campaign_id'], ARNSMESU_Donations_Post_Types::POST_TYPE ) ) : false;
		return $url ? $url : home_url( '/' );
	}

	/* Payment events ------------------------------------------------------------------------------- */

	/**
	 * A donation line was paid (arnsmesu/payments/paid): the donation becomes paid once, tied to
	 * this line. A payment of a donation already paid with another line is noted for a refund.
	 *
	 * @param WC_Order              $order       WooCommerce order.
	 * @param WC_Order_Item_Product $item        Order line.
	 * @param string                $kind        Payment kind.
	 * @param int                   $donation_id Donation.
	 * @param string                $mode        Payment mode.
	 * @return void
	 */
	public static function on_paid( $order, $item, $kind, $donation_id, $mode ) {
		if ( self::KIND !== $kind || ! ARNSMESU_Donations_Schema::upgrade() ) {
			return;
		}
		$paid = ARNSMESU_Donations_Ledger::mark_paid(
			(int) $donation_id,
			array(
				'wc_order_id' => is_object( $order ) && method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0,
				'wc_item_id'  => self::item_id( $item ),
			)
		);
		$row  = ARNSMESU_Donations_Ledger::get( $donation_id, true );
		if ( $paid ) {
			/* translators: %s: receipt number. */
			self::note( $order, sprintf( __( 'Donation recorded, receipt %s.', 'arn-smart-site-utilities-for-elementor' ), $row ? (string) $row['receipt_no'] : '' ) );
			return;
		}
		self::paid_twice( $row, $order, $item );
	}

	/**
	 * A donation line's payment failed or its order was cancelled (arnsmesu/payments/cancelled):
	 * a waiting donation becomes failed or cancelled (it can still be paid); a donation paid with
	 * this line is taken off the totals. Another order's line never touches a paid donation.
	 *
	 * @param WC_Order              $order       WooCommerce order.
	 * @param WC_Order_Item_Product $item        Order line.
	 * @param string                $kind        Payment kind.
	 * @param int                   $donation_id Donation.
	 * @param string                $mode        Payment mode.
	 * @param bool                  $was_paid    Whether the line had been paid.
	 * @return void
	 */
	public static function on_cancelled( $order, $item, $kind, $donation_id, $mode, $was_paid ) {
		if ( self::KIND !== $kind || ! ARNSMESU_Donations_Schema::upgrade() ) {
			return;
		}
		$row = ARNSMESU_Donations_Ledger::get( $donation_id, true );
		if ( ! $row ) {
			return;
		}
		if ( self::same_line( $row, $item ) ) {
			ARNSMESU_Donations_Ledger::end( (int) $row['id'], 'cancelled', array( 'paid' ) );
		}
		if ( in_array( $row['status'], array( 'pending', 'failed' ), true ) && ( 0 === (int) $row['wc_item_id'] || self::same_line( $row, $item ) ) ) {
			$failed = is_object( $order ) && method_exists( $order, 'has_status' ) && $order->has_status( 'failed' );
			ARNSMESU_Donations_Ledger::end( (int) $row['id'], $failed ? 'failed' : 'cancelled', array( 'pending', 'failed' ) );
		}
	}

	/**
	 * A donation line was refunded (arnsmesu/payments/refunded): a full refund of the line the
	 * donation is paid with takes it off the totals (its receipt then says "refunded"); a partial
	 * refund, and the refund of a second payment, change nothing.
	 *
	 * @param WC_Order              $order       WooCommerce order.
	 * @param WC_Order_Item_Product $item        Order line.
	 * @param string                $kind        Payment kind.
	 * @param int                   $donation_id Donation.
	 * @param string                $mode        Payment mode.
	 * @param float                 $amount      Refunded so far.
	 * @param bool                  $full        Whether the line is refunded in full.
	 * @return void
	 */
	public static function on_refunded( $order, $item, $kind, $donation_id, $mode, $amount, $full ) {
		if ( self::KIND !== $kind || ! $full || ! ARNSMESU_Donations_Schema::upgrade() ) {
			return;
		}
		$row = ARNSMESU_Donations_Ledger::get( $donation_id, true );
		if ( $row && self::same_line( $row, $item ) && ARNSMESU_Donations_Ledger::end( (int) $row['id'], 'refunded', array( 'paid' ) ) ) {
			/* translators: %s: receipt number. */
			self::note( $order, sprintf( __( 'Donation refunded; receipt %s now shows the refund.', 'arn-smart-site-utilities-for-elementor' ), (string) $row['receipt_no'] ) );
		}
	}

	/**
	 * Whether an order line is the one the donation is paid with.
	 *
	 * @param array                      $row  Donation.
	 * @param WC_Order_Item_Product|null $item Order line.
	 * @return bool
	 */
	private static function same_line( array $row, $item ) {
		$item_id = self::item_id( $item );
		return (int) $row['wc_item_id'] > 0 && $item_id === (int) $row['wc_item_id'];
	}

	/**
	 * The ID of an order line (0 for none).
	 *
	 * @param WC_Order_Item_Product|null $item Order line.
	 * @return int
	 */
	private static function item_id( $item ) {
		return is_object( $item ) && method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0;
	}

	/**
	 * A payment of a donation that is already paid (or refunded, cancelled by hand) with another
	 * line: nothing is counted twice; a note on this order and an e-mail to the site, so the
	 * second payment is refunded. The same line paid again (a repeated event) says nothing.
	 *
	 * @param array|null                 $row   Donation as it is now.
	 * @param WC_Order                   $order WooCommerce order of this payment.
	 * @param WC_Order_Item_Product|null $item  Its line.
	 * @return void
	 */
	private static function paid_twice( $row, $order, $item ) {
		if ( ! is_array( $row ) || ! in_array( $row['status'], array( 'paid', 'refunded' ), true ) || self::same_line( $row, $item ) || ! is_object( $item ) ) {
			return;
		}
		/* translators: %d: donation number. */
		self::note( $order, sprintf( __( 'Donation #%d was already paid with another order: this payment was not counted. Please refund it.', 'arn-smart-site-utilities-for-elementor' ), (int) $row['id'] ) );
		$admin = (string) get_option( 'admin_email' );
		if ( ! is_email( $admin ) || ! is_object( $order ) || ! method_exists( $order, 'get_edit_order_url' ) ) {
			return;
		}
		wp_mail(
			$admin,
			/* translators: %d: donation number. */
			sprintf( __( 'Donation #%d was paid twice', 'arn-smart-site-utilities-for-elementor' ), (int) $row['id'] ),
			implode(
				"\n\n",
				array(
					/* translators: 1: donation number, 2: WooCommerce order number. */
					sprintf( __( 'Donation #%1$d was already paid with another order, and order %2$s paid it again. The second payment was not counted.', 'arn-smart-site-utilities-for-elementor' ), (int) $row['id'], $order->get_order_number() ),
					__( 'Please refund this order in WooCommerce:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . $order->get_edit_order_url(),
				)
			)
		);
	}

	/**
	 * woocommerce_thankyou: the campaign's thank-you text above the order details of a donation.
	 *
	 * @param int $order_id WooCommerce order.
	 * @return void
	 */
	public static function thanks( $order_id ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
		if ( ! $order instanceof WC_Order || ! self::ready() ) {
			return;
		}
		$shown = array();
		foreach ( ARNSMESU_Payments_Orders::lines( $order ) as $item ) {
			if ( self::KIND !== (string) $item->get_meta( ARNSMESU_Payments::META_KIND ) ) {
				continue;
			}
			$row = ARNSMESU_Donations_Ledger::get( (int) $item->get_meta( ARNSMESU_Payments::META_OBJECT ) );
			if ( ! $row || isset( $shown[ (int) $row['campaign_id'] ] ) ) {
				continue;
			}
			$shown[ (int) $row['campaign_id'] ] = true;
			$campaign                           = ARNSMESU_Donations_Post_Types::campaign( ARNSMESU_Multilingual::object_id( (int) $row['campaign_id'], ARNSMESU_Donations_Post_Types::POST_TYPE ) );
			$text                               = '' !== trim( $campaign['thanks'] ) ? $campaign['thanks'] : __( 'Thank you for your donation. Your receipt is on its way to your e-mail.', 'arn-smart-site-utilities-for-elementor' );
			echo '<section class="arnsmesu-don-thanks" role="status">' . wp_kses_post( wpautop( esc_html( $text ) ) ) . '</section>';
		}
	}

	/**
	 * A private note on the WooCommerce order.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param string   $text  Note.
	 * @return void
	 */
	private static function note( $order, $text ) {
		if ( is_object( $order ) && method_exists( $order, 'add_order_note' ) ) {
			$order->add_order_note( $text );
		}
	}
}
