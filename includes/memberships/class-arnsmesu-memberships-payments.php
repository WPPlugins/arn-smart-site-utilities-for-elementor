<?php
/**
 * Memberships: the payment kind "membership" of this plugin's single-price sale service and its
 * events (temel-a/paket-F2.md; bilet-e/ONERI.md K26; user decision S3).
 *
 * - The kind takes the store's standard tax (S3), no discount, needs an account (members are
 *   accounts) and completes the order when paid.
 * - The member row is the object of its payment line ("full"); the price is the plan's price of
 *   now, read on the server, never the request's; it is paid by the row's own account only, for a
 *   published plan paid once with a price.
 * - Paid, the membership starts or is extended by the plan's length, once per order line
 *   (ARNSMESU_Memberships_Members::start_once()); the line keeps what it added (LINE_META, the same
 *   meta as ARN Smart Vendix's, so either plugin can take it back). A full refund or a
 *   cancellation of a paid line takes that time back once (the membership ends when its end is
 *   then past), and the line may apply again if its order is paid again; a partial refund changes
 *   nothing.
 *
 * ARN Smart Vendix sells memberships with the same kind, object and tables, so a membership bought
 * while the other plugin runs is finished there.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships_Payments {

	/** Payment kind of a membership. */
	const KIND = 'membership';

	/** Order line meta of a payment: what it added to its membership (member, seconds, forever, reverted). */
	const LINE_META = '_arnvx_ms_applied';

	/** @var bool Whether the module is on in this request. */
	private static $on = false;

	/**
	 * Hooks the payment kind and its events (WooCommerce sites; the module on, or its memberships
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
	}

	/**
	 * The register step (arnsmesu/payments/register): the kind while the module is on, or while
	 * the kind has a carrier product (memberships went through the sale service, so one may still
	 * wait for its payment). A store that never sold a membership gets no kind, and the service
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
	 * Registers the payment kind. Memberships take the store's standard tax (S3).
	 *
	 * @return void
	 */
	public static function register_kind() {
		ARNSMESU_Payments::register_kind(
			self::KIND,
			array(
				'label'          => __( 'Memberships', 'arn-smart-site-utilities-for-elementor' ),
				'description'    => __( 'A membership plan, paid once for a set time.', 'arn-smart-site-utilities-for-elementor' ),
				'object_type'    => '',
				'price'          => array( __CLASS__, 'price' ),
				'can_buy'        => array( __CLASS__, 'can_buy' ),
				'line_name'      => array( __CLASS__, 'line_name' ),
				'permalink'      => array( __CLASS__, 'permalink' ),
				'requires_login' => true,
				'taxable'        => true,
				'tax_class'      => '',
				'discounts'      => false,
				'complete'       => true,
			)
		);
	}

	/**
	 * Whether the sale service sells memberships on this site now (WooCommerce and the kind).
	 *
	 * @return bool
	 */
	public static function ready() {
		return class_exists( 'ARNSMESU_Payments', false ) && null !== ARNSMESU_Payments::kind( self::KIND );
	}

	/* The kind's questions ------------------------------------------------------------------------ */

	/**
	 * The price of a membership: its plan's price now.
	 *
	 * @param int $member_id Member row.
	 * @param int $user_id   Buyer.
	 * @return float|WP_Error
	 */
	public static function price( $member_id, $user_id ) {
		$found = self::payable( $member_id, $user_id );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		return (float) $found['plan']['price'];
	}

	/**
	 * Whether a membership can be paid now.
	 *
	 * @param int    $member_id Member row.
	 * @param int    $user_id   Buyer.
	 * @param string $mode      Payment mode (full).
	 * @return true|WP_Error
	 */
	public static function can_buy( $member_id, $user_id, $mode ) {
		$found = self::payable( $member_id, $user_id );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! self::$on ) {
			return new WP_Error( 'arnsmesu_ms_off', __( 'Memberships are closed on this site right now.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * A membership that may be paid: the row of the buyer's own account, of a published plan paid
	 * once with a price that is open to new members (a member who has the plan may extend it while
	 * sign-ups are closed).
	 *
	 * @param int $member_id Member row.
	 * @param int $user_id   Buyer.
	 * @return array|WP_Error array( 'row' => …, 'plan' => … ).
	 */
	private static function payable( $member_id, $user_id ) {
		$row  = ARNSMESU_Memberships_Members::get( $member_id );
		$plan = $row ? ARNSMESU_Memberships_Plans::get( (int) $row['plan_id'] ) : null;
		if ( ! $row || ! ARNSMESU_Memberships_Plans::sellable( $plan ) || $plan['price'] <= 0 ) {
			return new WP_Error( 'arnsmesu_ms_pay_gone', __( 'This membership can no longer be paid. Please join again from the sign-up page.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( (int) $row['user_id'] !== absint( $user_id ) ) {
			return new WP_Error( 'arnsmesu_ms_owner', __( 'Please log in with the account this membership belongs to.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! $plan['open'] && ! ARNSMESU_Memberships_Members::gives_access( $row ) ) {
			return new WP_Error( 'arnsmesu_ms_closed', __( 'This plan takes no new members right now.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'row'  => $row,
			'plan' => $plan,
		);
	}

	/**
	 * Cart and order line name: "Membership: <plan>", no personal data.
	 *
	 * @param int $member_id Member row.
	 * @return string
	 */
	public static function line_name( $member_id ) {
		$row  = ARNSMESU_Memberships_Members::get( $member_id );
		$plan = $row ? ARNSMESU_Memberships_Plans::read( (int) $row['plan_id'] ) : null;
		/* translators: %s: plan name. */
		return $plan && '' !== $plan['title'] ? sprintf( __( 'Membership: %s', 'arn-smart-site-utilities-for-elementor' ), $plan['title'] ) : __( 'Membership', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Where the line links to: the sign-up page, else the home page.
	 *
	 * @param int $member_id Member row.
	 * @return string
	 */
	public static function permalink( $member_id ) {
		$join = ARNSMESU_Memberships::join_url();
		return '' !== $join ? $join : home_url( '/' );
	}

	/* Payment events ------------------------------------------------------------------------------- */

	/**
	 * A membership line was paid (arnsmesu/payments/paid): the membership starts or is extended,
	 * once for this line, and the line keeps what it added (LINE_META). A line whose time was taken
	 * back (cancelled, refunded) may apply again when its order is paid again.
	 *
	 * @param WC_Order              $order     WooCommerce order.
	 * @param WC_Order_Item_Product $item      Order line.
	 * @param string                $kind      Payment kind.
	 * @param int                   $member_id Member row.
	 * @param string                $mode      Payment mode.
	 * @return void
	 */
	public static function on_paid( $order, $item, $kind, $member_id, $mode ) {
		if ( self::KIND !== $kind || ! ARNSMESU_Memberships_Schema::upgrade() ) {
			return;
		}
		$row     = ARNSMESU_Memberships_Members::get( $member_id, true );
		$plan    = $row ? ARNSMESU_Memberships_Plans::read( (int) $row['plan_id'] ) : null;
		$applied = self::applied( $item );
		if ( ! $row || ! $plan || ! is_object( $item ) || ( $applied && empty( $applied['reverted'] ) ) ) {
			return;
		}
		$before  = ARNSMESU_Memberships_Members::gives_access( $row ) && '' !== $row['expires_utc'] ? max( time(), strtotime( $row['expires_utc'] . ' UTC' ) ) : time();
		$started = ARNSMESU_Memberships_Members::start_once(
			(int) $row['id'],
			$plan,
			array(
				'source' => 'purchase',
				'order'  => is_object( $order ) && method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0,
				'item'   => self::item_id( $item ),
			)
		);
		if ( ! $started ) {
			return;
		}
		$fresh = ARNSMESU_Memberships_Members::get( (int) $row['id'], true );
		$until = $fresh ? (string) $fresh['expires_utc'] : '';
		$item->update_meta_data(
			self::LINE_META,
			array(
				'member'   => (int) $row['id'],
				'seconds'  => '' === $until ? 0 : max( 0, strtotime( $until . ' UTC' ) - $before ),
				'forever'  => '' === $until,
				'reverted' => false,
			)
		);
		$item->save();
		/* translators: %s: end date of the membership, or "no end". */
		self::note( $order, sprintf( __( 'Membership active until %s.', 'arn-smart-site-utilities-for-elementor' ), '' !== $until ? ARNSMESU_Memberships::date( $until ) : __( 'no end', 'arn-smart-site-utilities-for-elementor' ) ) );
	}

	/**
	 * What a payment line added to its membership (its line meta), null when it added nothing.
	 *
	 * @param WC_Order_Item_Product|null $item Order line.
	 * @return array|null member, seconds, forever, reverted.
	 */
	private static function applied( $item ) {
		$meta = is_object( $item ) && method_exists( $item, 'get_meta' ) ? $item->get_meta( self::LINE_META ) : null;
		return is_array( $meta ) && isset( $meta['member'] ) ? $meta : null;
	}

	/**
	 * Takes back what a paid line added (its order was cancelled or refunded in full), once: a line
	 * that started a membership without an end ends it; otherwise the end moves back by the line's
	 * time (ARNSMESU_Memberships_Members::shorten()).
	 *
	 * @param WC_Order_Item_Product|null $item Order line.
	 * @return bool Whether the membership changed.
	 */
	private static function revert( $item ) {
		$applied = self::applied( $item );
		if ( ! $applied || ! empty( $applied['reverted'] ) || ! ARNSMESU_Memberships_Schema::upgrade() ) {
			return false;
		}
		$applied['reverted'] = true;
		$item->update_meta_data( self::LINE_META, $applied );
		$item->save();
		if ( ! empty( $applied['forever'] ) ) {
			return ARNSMESU_Memberships_Members::end( (int) $applied['member'], 'cancelled' );
		}
		return ARNSMESU_Memberships_Members::shorten( (int) $applied['member'], (int) $applied['seconds'], (int) $item->get_id() );
	}

	/**
	 * A membership line's payment failed or its order was cancelled (arnsmesu/payments/cancelled):
	 * a paid line takes back the time it added, once; a waiting row stays (it can still be paid).
	 *
	 * @param WC_Order              $order     WooCommerce order.
	 * @param WC_Order_Item_Product $item      Order line.
	 * @param string                $kind      Payment kind.
	 * @param int                   $member_id Member row.
	 * @param string                $mode      Payment mode.
	 * @param bool                  $was_paid  Whether the line had been paid.
	 * @return void
	 */
	public static function on_cancelled( $order, $item, $kind, $member_id, $mode, $was_paid ) {
		if ( self::KIND !== $kind || ! $was_paid ) {
			return;
		}
		if ( self::revert( $item ) ) {
			self::note( $order, __( 'The membership time paid by this order was taken back.', 'arn-smart-site-utilities-for-elementor' ) );
		}
	}

	/**
	 * A membership line was refunded (arnsmesu/payments/refunded): a full refund takes back the
	 * time the line added, once (the membership ends when its end is then past); a partial refund
	 * changes nothing.
	 *
	 * @param WC_Order              $order     WooCommerce order.
	 * @param WC_Order_Item_Product $item      Order line.
	 * @param string                $kind      Payment kind.
	 * @param int                   $member_id Member row.
	 * @param string                $mode      Payment mode.
	 * @param float                 $amount    Refunded so far.
	 * @param bool                  $full      Whether the line is refunded in full.
	 * @return void
	 */
	public static function on_refunded( $order, $item, $kind, $member_id, $mode, $amount, $full ) {
		if ( self::KIND !== $kind || ! $full ) {
			return;
		}
		if ( self::revert( $item ) ) {
			self::note( $order, __( 'The membership time paid by this order was taken back after the refund.', 'arn-smart-site-utilities-for-elementor' ) );
		}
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
