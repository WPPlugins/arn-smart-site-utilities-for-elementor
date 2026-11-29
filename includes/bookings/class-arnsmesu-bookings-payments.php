<?php
/**
 * Bookings: paying for an appointment once, at its full price, through the
 * single-price sale service of this plugin (ARNSMESU_Payments, WooCommerce sites).
 *
 * The kind "booking" (the same kind, object and order data as ARN Smart Vendix)
 * sells one attendee place: the object id is the attendee row, the price is the
 * place's stored price (never taken from the request). A place can be paid while
 * it is booked, unpaid, in the future and, for a pending booking or a seat
 * waiting for its payment, while its hold lasts; a place of a client linked to
 * a user is paid by that user only. Payment confirms the booking through the
 * engine (under its lock), or, for a seat in a session that is confirmed
 * already, sends that place's own confirmation; an order that fails or is
 * cancelled before payment lets a place held for it go (a booking confirmed
 * before it, such as a transfer the office priced, stays booked and can be
 * paid again); a full refund only marks the place refunded (staff decide
 * about the time). There is no deposit in this plugin. Placing the order (the
 * classic checkout or the Checkout block) makes the hold of a booking or a seat
 * held for it last while the payment is made, once (order_placed(),
 * ARNSMESU_Bookings_Engine::extend_hold() and extend_seat_hold()).
 *
 * The payment is written on its place, unless another order paid the place
 * already (a second "Pay now" while the first order waited: staff are told to
 * refund it). A payment that arrives after its place was let go (a second try
 * after a failed payment, a late payment of a cancelled order) books the place
 * again through the engine (the same time while it is free, else marked as a
 * conflict for staff); that, a place that could not be confirmed or found, and
 * a payment for an appointment that has started are written as a note on the
 * order and e-mailed to the site's administrator, so no payment goes unnoticed.
 *
 * Stays, transfers and tours (4.0.0-d) are paid as a kind of their own,
 * "booking_stay" (KIND_STAY, the same key as in ARN Smart Vendix): the same
 * rules, a carrier product of its own (the sale service of this plugin has no
 * tax settings; ARN Smart Vendix lets the store choose its taxes apart from the
 * appointments'); kind_of() chooses it for a new payment link (purchase_url()).
 * An order line of the appointment kind made before still pays a stay as it
 * did (PLACE_KINDS: the events take both).
 *
 * Where ARN Smart Vendix runs its own sale service ("payments") while this plugin
 * keeps the appointments (the Vendix bookings module is off), the sale service of
 * this plugin does not start. The kinds are offered to Vendix then
 * (ARNSMESU_Pro_Handover::offer_kinds(), init()) with the callbacks of this class
 * and of their paid, cancelled and refunded events: Vendix sells the places at
 * their full price with these rules, on the same carrier products and order data,
 * so a priced appointment goes to the payment step there (active(), purchase_url())
 * and the payment of an order this plugin's service took before reaches paid().
 * A Vendix that does not sell them leaves the places without a payment step.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Payments {

	const KIND = 'booking';

	/** Payment kind of a stay, a transfer or a tour (4.0.0-d). */
	const KIND_STAY = 'booking_stay';

	/** The kinds whose line pays places: an appointment's, and a stay's since 4.0.0-d (older orders of a stay carry the first). */
	const PLACE_KINDS = array( self::KIND, self::KIND_STAY );

	/**
	 * Hooks the kind and the payment events (the service registers kinds only on WooCommerce sites); while
	 * ARN Smart Vendix runs the sale service ("payments"), the kinds are offered to it (see the class comment).
	 */
	public static function init() {
		add_action( 'arnsmesu/payments/register', array( __CLASS__, 'register' ) );
		add_action( 'arnsmesu/payments/paid', array( __CLASS__, 'paid' ), 10, 5 );
		add_action( 'arnsmesu/payments/cancelled', array( __CLASS__, 'cancelled' ), 10, 6 );
		add_action( 'arnsmesu/payments/refunded', array( __CLASS__, 'refunded' ), 10, 7 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'order_placed' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order_placed' ) );
		$offer = array();
		foreach ( self::kinds() as $kind => $args ) {
			$offer[ $kind ] = array_merge(
				$args,
				array(
					'paid'      => array( __CLASS__, 'paid' ),
					'cancelled' => array( __CLASS__, 'cancelled' ),
					'refunded'  => array( __CLASS__, 'refunded' ),
				)
			);
		}
		ARNSMESU_Pro_Handover::offer_kinds( $offer );
	}

	/**
	 * Whether appointments are paid through a sale service now: this plugin's (WooCommerce, the kind
	 * registered), or ARN Smart Vendix's while it sells the kind (see the class comment).
	 *
	 * @return bool
	 */
	public static function active() {
		if ( class_exists( 'ARNSMESU_Payments', false ) && null !== ARNSMESU_Payments::kind( self::KIND ) ) {
			return true;
		}
		return ARNSMESU_Pro_Handover::sells( self::KIND );
	}

	/** Registers the kinds. */
	public static function register() {
		foreach ( self::kinds() as $kind => $args ) {
			ARNSMESU_Payments::register_kind( $kind, $args );
		}
	}

	/**
	 * The kinds and their arguments (ARNSMESU_Payments::register_kind()): registered with the sale
	 * service of this plugin (register()), or offered to ARN Smart Vendix (init()).
	 *
	 * @return array<string,array> Kind => arguments.
	 */
	private static function kinds() {
		return array(
			self::KIND      => array(
				'label'       => __( 'Appointment', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Paying for a booked appointment.', 'arn-smart-site-utilities-for-elementor' ),
				'object_type' => '',
				'price'       => array( __CLASS__, 'price' ),
				'can_buy'     => array( __CLASS__, 'can_buy' ),
				'line_name'   => array( __CLASS__, 'line_name' ),
				'permalink'   => array( __CLASS__, 'permalink' ),
				'discounts'   => false,
				'complete'    => true,
			),
			self::KIND_STAY => array(
				'label'       => __( 'Stay, rental, transfer or tour', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Paying for a booked stay, rental, transfer or tour.', 'arn-smart-site-utilities-for-elementor' ),
				'object_type' => '',
				'price'       => array( __CLASS__, 'price' ),
				'can_buy'     => array( __CLASS__, 'can_buy' ),
				'line_name'   => array( __CLASS__, 'line_name' ),
				'permalink'   => array( __CLASS__, 'permalink' ),
				'discounts'   => false,
				'complete'    => true,
			),
		);
	}

	/**
	 * The payment kind of a new payment link of a place: KIND_STAY for a stay, a
	 * transfer or a tour (ARNSMESU_Bookings_Rest::kind()), KIND for an appointment.
	 *
	 * @param int $attendee_id Attendee.
	 * @return string
	 */
	public static function kind_of( $attendee_id ) {
		$row = self::row( $attendee_id );
		return null === $row ? self::KIND : self::row_kind( $row );
	}

	/**
	 * The payment kind of a place read by row() (kind_of()).
	 *
	 * @param array $row Place (unit, service_id).
	 * @return string
	 */
	private static function row_kind( array $row ) {
		if ( 'slot' !== (string) $row['unit'] ) {
			return self::KIND_STAY;
		}
		$service = ARNSMESU_Bookings_Catalog::service( (int) $row['service_id'] );
		return null !== $service && 'tour' === ARNSMESU_Bookings_Rest::kind( $service ) ? self::KIND_STAY : self::KIND;
	}

	/**
	 * The purchase link of a place, in its payment kind (kind_of()): of the sale service of this
	 * plugin, or of ARN Smart Vendix's while it sells the kind (see the class comment).
	 *
	 * @param int $attendee_id Attendee.
	 * @return string '' when no sale service gives one.
	 */
	public static function purchase_url( $attendee_id ) {
		$kind = self::kind_of( $attendee_id );
		$url  = ARNSMESU_Payments::purchase_url( $kind, $attendee_id );
		return '' !== $url ? $url : ARNSMESU_Pro_Handover::purchase_url( $kind, $attendee_id );
	}

	/**
	 * Price of a place.
	 *
	 * @param int $attendee_id Attendee.
	 * @param int $user_id     Buyer.
	 * @return float|WP_Error
	 */
	public static function price( $attendee_id, $user_id ) {
		$row = self::row( $attendee_id );
		if ( null === $row || (float) $row['price'] <= 0 ) {
			$booking = null !== $row && self::KIND_STAY === self::row_kind( $row );
			return new WP_Error( 'bookings_pay_none', $booking ? __( 'This booking has nothing to pay.', 'arn-smart-site-utilities-for-elementor' ) : __( 'This appointment has nothing to pay.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return (float) $row['price'];
	}

	/**
	 * Whether a place can be paid now. The answers of a stay, a rental, a transfer or a
	 * tour (row_kind()) speak of a booking.
	 *
	 * @param int    $attendee_id Attendee.
	 * @param int    $user_id     Buyer.
	 * @param string $mode        Always full here.
	 * @return true|WP_Error
	 */
	public static function can_buy( $attendee_id, $user_id, $mode ) {
		$row     = self::row( $attendee_id );
		$booking = null !== $row && self::KIND_STAY === self::row_kind( $row );
		// A stay request waits for staff and is never paid online.
		if ( null === $row || 'booked' !== $row['status'] || ! in_array( $row['booking_status'], array( 'pending', 'confirmed' ), true ) || ( 'pending' === $row['booking_status'] && 1 === (int) $row['request'] ) ) {
			return new WP_Error( 'bookings_pay_gone', $booking ? __( 'This booking can no longer be paid.', 'arn-smart-site-utilities-for-elementor' ) : __( 'This appointment can no longer be paid.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! empty( $row['client_user'] ) && (int) $row['client_user'] !== (int) $user_id ) {
			return new WP_Error( 'bookings_pay_owner', $booking ? __( 'Please sign in with the account this booking was made with.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Please sign in with the account this appointment was booked with.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( strtotime( $row['start_utc'] . ' UTC' ) <= time() ) {
			return new WP_Error( 'bookings_pay_past', $booking ? __( 'This booking has already started.', 'arn-smart-site-utilities-for-elementor' ) : __( 'This appointment has already started.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! in_array( $row['pay_state'], array( 'none', 'pending' ), true ) ) {
			return new WP_Error( 'bookings_pay_done', $booking ? __( 'This booking is already paid.', 'arn-smart-site-utilities-for-elementor' ) : __( 'This appointment is already paid.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$booking_held = 'pending' === $row['booking_status'] && null !== $row['hold_until_utc'] && strtotime( $row['hold_until_utc'] . ' UTC' ) <= time();
		$seat_held    = 'pending' === $row['pay_state'] && strtotime( $row['created_gmt'] . ' UTC' ) + ARNSMESU_Bookings_Engine::HOLD_MINUTES * MINUTE_IN_SECONDS <= time() && ( null === $row['seat_hold_utc'] || strtotime( $row['seat_hold_utc'] . ' UTC' ) <= time() );
		if ( $booking_held || $seat_held ) {
			return new WP_Error( 'bookings_pay_expired', $booking ? __( 'The time held for this booking has passed. Please book again.', 'arn-smart-site-utilities-for-elementor' ) : __( 'The time held for this appointment has passed. Please book again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * Cart and order line name: the service (unless messages leave it out) and the local time, no personal data;
	 * a stay or rental names its unit, plan and dates (ARNSMESU_Bookings_Stay::line_name()), a transfer
	 * its vehicle, route and pickup (ARNSMESU_Bookings_Transfer::line_name()).
	 *
	 * @param int $attendee_id Attendee.
	 * @return string
	 */
	public static function line_name( $attendee_id ) {
		$row = self::row( $attendee_id );
		if ( null === $row ) {
			return __( 'Appointment', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( 'slot' !== (string) $row['unit'] ) {
			$stay = ARNSMESU_Bookings_Transfer::UNIT === (string) $row['unit'] ? ARNSMESU_Bookings_Transfer::line_name( $attendee_id ) : ARNSMESU_Bookings_Stay::line_name( $attendee_id );
			if ( '' !== $stay ) {
				return $stay;
			}
		}
		$module = ARNSMESU_Bookings::settings( ARNSMESU_Admin::get_settings() );
		$name   = '' !== (string) $row['service'] && empty( $module['private_messages'] ) ? $row['service'] : __( 'Appointment', 'arn-smart-site-utilities-for-elementor' );
		/* translators: 1: service name (or "Appointment"), 2: date and time of the appointment. */
		return sprintf( __( '%1$s on %2$s', 'arn-smart-site-utilities-for-elementor' ), $name, mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['start_local'] ) );
	}

	/**
	 * Where the line links to.
	 *
	 * @param int $attendee_id Attendee.
	 * @return string
	 */
	public static function permalink( $attendee_id ) {
		return home_url( '/' );
	}

	/**
	 * A place was paid: its payment state is written first (a seat waiting for
	 * its payment can no longer be let go), then, on the place as it is now, its
	 * pending booking is confirmed, a seat in a confirmed session gets its own
	 * confirmation, and a place that was let go is booked again (restore()).
	 * What needs staff is written on the order and e-mailed (tell_staff()).
	 *
	 * @param WC_Order              $order       Order.
	 * @param WC_Order_Item_Product $item        Order line.
	 * @param string                $kind        Payment kind.
	 * @param int                   $attendee_id Attendee.
	 * @param string                $mode        Payment mode.
	 */
	public static function paid( $order, $item, $kind, $attendee_id, $mode ) {
		global $wpdb;
		if ( ! in_array( $kind, self::PLACE_KINDS, true ) ) {
			return;
		}
		$row = self::row( $attendee_id );
		if ( null === $row ) {
			self::tell_staff( $order, $attendee_id, 'missing' );
			return;
		}
		// Paid already through another order (a second "Pay now" while the first order waited):
		// the first payment stays the place's; staff refund this one.
		if ( 'paid' === $row['pay_state'] && (int) $row['pay_item_id'] !== (int) $item->get_id() ) {
			self::tell_staff( $order, $attendee_id, 'twice' );
			return;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Bookings_Schema::table( 'attendees' ),
			array(
				'pay_state'   => 'paid',
				'balance'     => 0,
				'pay_item_id' => (int) $item->get_id(),
				'updated_gmt' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $attendee_id )
		);

		$context = array( 'source' => 'front' );
		$now     = self::row( $attendee_id );
		if ( null === $now ) {
			self::tell_staff( $order, $attendee_id, 'missing' );
			return;
		}
		if ( 'booked' === $now['status'] && 'pending' === $now['booking_status'] ) {
			$done = ARNSMESU_Bookings_Engine::confirm( (int) $now['booking_id'], $context );
			if ( is_wp_error( $done ) ) {
				self::tell_staff( $order, $attendee_id, 'unconfirmed' );
			}
			return;
		}
		if ( 'booked' === $now['status'] && 'confirmed' === $now['booking_status'] ) {
			// A seat that waited for this payment in a session confirmed before it.
			if ( 'pending' === $row['pay_state'] ) {
				ARNSMESU_Bookings_Engine::confirm_place( $attendee_id, $context );
			}
			return;
		}
		if ( 'cancelled' !== $now['status'] && 'cancelled' !== $now['booking_status'] ) {
			// A completed appointment, or a place staff marked after it started: nothing waits for this payment.
			return;
		}
		// The place was let go before this payment came.
		$kept = ARNSMESU_Bookings_Engine::restore( $attendee_id, $context );
		self::tell_staff( $order, $attendee_id, is_wp_error( $kept ) ? 'gone' : $kept );
	}

	/**
	 * An order line was cancelled or failed: an unpaid place held for its payment
	 * is let go (held_for_payment()); a booking confirmed before it stays booked
	 * and can be paid again.
	 *
	 * @param WC_Order              $order       Order.
	 * @param WC_Order_Item_Product $item        Order line.
	 * @param string                $kind        Payment kind.
	 * @param int                   $attendee_id Attendee.
	 * @param string                $mode        Payment mode.
	 * @param bool                  $was_paid    Whether the line had been paid.
	 */
	public static function cancelled( $order, $item, $kind, $attendee_id, $mode, $was_paid ) {
		if ( ! in_array( $kind, self::PLACE_KINDS, true ) || $was_paid ) {
			return;
		}
		$row = self::row( $attendee_id );
		if ( null !== $row && self::held_for_payment( $row ) ) {
			ARNSMESU_Bookings_Engine::release_unpaid( (int) $attendee_id, array( 'source' => 'front' ) );
		}
	}

	/**
	 * Whether a place is held for its payment, so an order that fails or is
	 * cancelled lets it go: a pending booking that is not a request (a payment
	 * hold), or a seat waiting for its payment. A booking confirmed before its
	 * payment (a transfer the office priced) and a request waiting for staff are not.
	 *
	 * @param array $row The place (row()).
	 * @return bool
	 */
	private static function held_for_payment( array $row ) {
		return 'pending' === $row['pay_state'] || ( 'pending' === $row['booking_status'] && ! (int) $row['request'] );
	}

	/**
	 * woocommerce_checkout_order_created and woocommerce_store_api_checkout_order_processed:
	 * an order was placed. The pending bookings its lines were bought for and the seats
	 * waiting for their payment in a session keep their hold while the payment is made
	 * (ARNSMESU_Bookings_Engine::extend_hold() and extend_seat_hold(): once, never a
	 * hold that ran out); a payment that comes after it books the place again (restore()).
	 * Only while the places are sold (active()): by the sale service of this plugin, or by
	 * ARN Smart Vendix's while it sells them, when the order part of this plugin's service is
	 * not loaded; the lines are read from the order (the same order data in both).
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public static function order_placed( $order ) {
		if ( ! $order instanceof WC_Order || ! self::active() || ! ARNSMESU_Bookings_Schema::ready() ) {
			return;
		}
		foreach ( self::place_lines( $order ) as $item ) {
			$row = self::row( (int) $item->get_meta( ARNSMESU_Payments::META_OBJECT ) );
			if ( null !== $row && 'booked' === $row['status'] && 'pending' === $row['booking_status'] ) {
				ARNSMESU_Bookings_Engine::extend_hold( (int) $row['booking_id'] );
			}
			if ( null !== $row && 'booked' === $row['status'] && 'pending' === $row['pay_state'] ) {
				ARNSMESU_Bookings_Engine::extend_seat_hold( (int) $row['id'] );
			}
		}
	}

	/**
	 * The lines of an order that pay places (PLACE_KINDS), read from the order's own data (the
	 * order and line meta of the sale service, which ARN Smart Vendix writes under the same names).
	 *
	 * @param WC_Order $order Order.
	 * @return WC_Order_Item_Product[]
	 */
	private static function place_lines( WC_Order $order ) {
		$lines = array();
		if ( 'yes' !== $order->get_meta( ARNSMESU_Payments::ORDER_META ) ) {
			return $lines;
		}
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product && in_array( (string) $item->get_meta( ARNSMESU_Payments::META_KIND ), self::PLACE_KINDS, true ) ) {
				$lines[] = $item;
			}
		}
		return $lines;
	}

	/**
	 * A line was refunded in full: the place is marked refunded.
	 *
	 * @param WC_Order              $order       Order.
	 * @param WC_Order_Item_Product $item        Order line.
	 * @param string                $kind        Payment kind.
	 * @param int                   $attendee_id Attendee.
	 * @param string                $mode        Payment mode.
	 * @param float                 $amount      Refunded so far.
	 * @param bool                  $full        Whether the line is refunded in full.
	 */
	public static function refunded( $order, $item, $kind, $attendee_id, $mode, $amount, $full ) {
		global $wpdb;
		if ( ! in_array( $kind, self::PLACE_KINDS, true ) || ! $full ) {
			return;
		}
		$wpdb->update( ARNSMESU_Bookings_Schema::table( 'attendees' ), array( 'pay_state' => 'refunded', 'updated_gmt' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $attendee_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}

	/**
	 * Tells staff about a payment that needs them: a private note on the order
	 * and an e-mail to the site's administrator (the order number and links, no
	 * client details).
	 *
	 * @param WC_Order $order       Order.
	 * @param int      $attendee_id Attendee the payment is for.
	 * @param string   $why         booked (booked again), conflict (booked again, marked), gone
	 *                              (could not be booked again), twice (paid by another order already),
	 *                              unconfirmed or missing.
	 * @return void
	 */
	private static function tell_staff( $order, $attendee_id, $why ) {
		switch ( $why ) {
			case 'booked':
				$text = __( 'This payment came after its appointment had been let go. The appointment was booked again at the same time.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'conflict':
				$text = __( 'This payment came after its appointment had been let go, and its time was taken meanwhile. The appointment was booked again and marked as double booked: please move one of the appointments or refund this payment.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'gone':
				$text = __( 'This payment came after its appointment had been cancelled, and the appointment could not be booked again. Please refund the payment or contact the client.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'twice':
				$text = __( 'This appointment had already been paid by another order, so this payment was not written on it. Please refund this payment or contact the client.', 'arn-smart-site-utilities-for-elementor' );
				break;
			case 'unconfirmed':
				$text = __( 'This payment arrived, but its appointment could not be confirmed automatically. Please check it on the Appointments screen.', 'arn-smart-site-utilities-for-elementor' );
				break;
			default:
				$text = __( 'The appointment of this payment was not found. Please check the Appointments screen and refund the payment if needed.', 'arn-smart-site-utilities-for-elementor' );
		}
		/* translators: 1: what happened, 2: appointment place number. */
		$note = sprintf( __( '%1$s (Appointment place #%2$d)', 'arn-smart-site-utilities-for-elementor' ), $text, (int) $attendee_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$order->add_order_note( $note );

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$body = array(
			$note,
			'',
			/* translators: %s: order number. */
			sprintf( __( 'Order: #%s', 'arn-smart-site-utilities-for-elementor' ), $order->get_order_number() ),
			$order->get_edit_order_url(),
			'',
			__( 'Appointments:', 'arn-smart-site-utilities-for-elementor' ),
			admin_url( 'admin.php?page=' . ARNSMESU_Bookings_Admin::PAGE ),
		);
		/* translators: %s: site name. */
		wp_mail( get_option( 'admin_email' ), sprintf( __( '[%s] An appointment payment needs your attention', 'arn-smart-site-utilities-for-elementor' ), $site ), implode( "\n", $body ) );
	}

	/**
	 * A place with its booking, service and client user.
	 *
	 * @param int $attendee_id Attendee.
	 * @return array|null
	 */
	private static function row( $attendee_id ) {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return null;
		}
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; payment rules must not read a cache.
			$wpdb->prepare(
				'SELECT a.id, a.booking_id, a.status, a.price, a.pay_state, a.seat_hold_utc, a.pay_item_id, a.created_gmt, b.status AS booking_status, b.hold_until_utc, b.request, b.service_id, b.start_utc, b.start_local, s.name AS service, s.unit, c.user_id AS client_user
				FROM %i a INNER JOIN %i b ON b.id = a.booking_id LEFT JOIN %i s ON s.id = b.service_id LEFT JOIN %i c ON c.id = a.client_id
				WHERE a.id = %d',
				ARNSMESU_Bookings_Schema::table( 'attendees' ),
				ARNSMESU_Bookings_Schema::table( 'bookings' ),
				ARNSMESU_Bookings_Schema::table( 'services' ),
				ARNSMESU_Bookings_Schema::table( 'clients' ),
				(int) $attendee_id
			),
			ARRAY_A
		);
		return $row ? $row : null;
	}
}
