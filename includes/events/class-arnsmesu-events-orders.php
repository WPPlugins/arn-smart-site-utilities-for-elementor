<?php
/**
 * Events: the buyer's order, its hold and the payment kind "ticket"
 * (arnvx_tk_orders; bilet-e/ONERI.md K4, K5; temel-a/paket-P2.md).
 *
 * An order is made by the ticket box (ARNSMESU_Events_Rest): one ticket type is on sale
 * (ARNSMESU_Events_Post_Types::sale_types()); its count is checked against the event (sale
 * window, least and most per order), the price is the event's (never the request's) and is
 * fixed on the order with its line, then the places are taken (ARNSMESU_Events_Stock::take()).
 * A free order ("free") gets its tickets at once. A paid order is "pending" and holds its
 * places for the setting "hold_minutes" (15) while the buyer pays through the single-price
 * sale service of this plugin (ARNSMESU_Payments, WooCommerce sites): its object is the
 * order, its price the stored total while the hold lasts.
 *
 * Every change of status is one conditional UPDATE (move()): of two requests at the same
 * moment only one changes it, and only that one gives places back or issues tickets.
 * - A hold that ran out goes "pending → expired" (on the next order of the same date and
 *   in the job arnsmesu_tk_holds, scheduled only while holds exist) and gives its places back.
 * - Paid: "pending → paid" issues the tickets. A payment that arrives after its hold ran
 *   out or after a failed payment let the places go ("expired" or "cancelled") takes the
 *   places again; when there is no room any more the order becomes "oversold": no ticket,
 *   an e-mail to the buyer and the site, a note on the WooCommerce order, the refund by
 *   hand in WooCommerce.
 * - A failed or cancelled payment of a pending order, a cancelled paid order and a full
 *   refund let the places go and cancel the tickets; a partial refund changes nothing.
 *
 * Rate limits of the ticket box: an address (a keyed hash, never the address) may make
 * RATE_LIMIT orders in RATE_WINDOW seconds, an e-mail address EMAIL_LIMIT in an hour.
 *
 * ARN Smart Vendix sells with the same kind, object and tables (ARNMRTVNDX_Events_Orders), so an
 * order paid while the other edition runs is finished there.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Orders {

	/** Payment kind of a ticket order. */
	const KIND = 'ticket';

	/** Statuses of an order. */
	const STATUSES = array( 'pending', 'paid', 'free', 'cancelled', 'expired', 'refunded', 'oversold' );

	/** Statuses whose tickets are valid. */
	const ISSUED = array( 'paid', 'free' );

	/** Most tickets in one order. */
	const MAX_TICKETS = 20;

	/** The job that lets holds that ran out go. */
	const HOLD_HOOK = 'arnsmesu_tk_holds';

	/** Orders one address may make within RATE_WINDOW seconds. */
	const RATE_LIMIT = 5;

	/** Seconds the address limit counts. */
	const RATE_WINDOW = 600;

	/** Without an address all visitors share one count: this many times the limit. */
	const SHARED_FACTOR = 10;

	/** Orders one e-mail address may make within an hour. */
	const EMAIL_LIMIT = 5;

	/** @var array[] Orders read in this request, by id. */
	private static $rows = array();

	/** @var bool Whether the module is on in this request (init_payments()). */
	private static $on = false;

	/**
	 * Hooks the payment kind and its events (WooCommerce sites; the module on, or its
	 * orders still waiting for their payment).
	 *
	 * @param bool $on Whether the module is on.
	 * @return void
	 */
	public static function init_payments( $on ) {
		self::$on = (bool) $on;
		add_action( 'arnsmesu/payments/register', array( __CLASS__, 'register_step' ) );
		add_action( 'arnsmesu/payments/paid', array( __CLASS__, 'on_paid' ), 10, 5 );
		add_action( 'arnsmesu/payments/cancelled', array( __CLASS__, 'on_cancelled' ), 10, 6 );
		add_action( 'arnsmesu/payments/refunded', array( __CLASS__, 'on_refunded' ), 10, 7 );
	}

	/**
	 * The register step (arnsmesu/payments/register): the kind while the module is on, or while
	 * the kind has a carrier product (tickets went through the sale service, so an order may
	 * still wait for its payment). A store that never sold tickets gets no kind, and the
	 * service adds no cart or order hook for it.
	 *
	 * @return void
	 */
	public static function register_step() {
		if ( self::$on || isset( ARNSMESU_Payments_Carrier::carriers()[ self::KIND ] ) ) {
			self::register_kind();
		}
	}

	/**
	 * Registers the payment kind. Tickets are taxed with the store's standard rate (S3).
	 *
	 * @return void
	 */
	public static function register_kind() {
		ARNSMESU_Payments::register_kind(
			self::KIND,
			array(
				'label'       => __( 'Event tickets', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Tickets of an event, held for the buyer while they pay.', 'arn-smart-site-utilities-for-elementor' ),
				'object_type' => '',
				'price'       => array( __CLASS__, 'price' ),
				'can_buy'     => array( __CLASS__, 'can_buy' ),
				'line_name'   => array( __CLASS__, 'line_name' ),
				'permalink'   => array( __CLASS__, 'permalink' ),
				'taxable'     => true,
				'discounts'   => false,
				'complete'    => true,
			)
		);
	}

	/* Making an order ------------------------------------------------------------------- */

	/**
	 * Makes an order of a date: checks, fixes the price, takes the places. A free order
	 * gets its tickets and its e-mail here.
	 *
	 * @param int   $occurrence_id Date.
	 * @param array $counts        Type key => tickets.
	 * @param array $buyer         name, email (phone optional).
	 * @param bool  $paid          True for the ticket box's paid path (tickets/hold), false
	 *                             for free registration (tickets/register).
	 * @return array|WP_Error order_id, status, and redirect (paid: the payment link) or page
	 *                        (free: the ticket page).
	 */
	public static function create( $occurrence_id, array $counts, array $buyer, $paid ) {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::upgrade() ) {
			return new WP_Error( 'tickets_unavailable', __( 'Tickets cannot be ordered right now. Please try again later.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$date = ARNSMESU_Events_Occurrences::get( $occurrence_id, true );
		$open = self::open_for_sale( $date );
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		$types = ARNSMESU_Events_Post_Types::sale_types( ARNSMESU_Multilingual::object_id( (int) $date['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE ) );
		$lines = self::lines_for( $counts, $types, ARNSMESU_Events_Occurrences::zone( $date ) );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$total = 0.0;
		$count = 0;
		foreach ( $lines as $line ) {
			$total += $line['qty'] * $line['price'];
			$count += $line['qty'];
		}
		$total = round( $total, 4 );
		if ( $paid && $total <= 0 ) {
			return new WP_Error( 'tickets_free', __( 'These tickets are free. Please register for them.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! $paid && $total > 0 ) {
			return new WP_Error( 'tickets_paid', __( 'These tickets have a price. Please go to the payment.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $paid && ! self::payments_ready() ) {
			return new WP_Error( 'tickets_no_payment', __( 'Online payment is not available on this site.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$buyer = self::clean_buyer( $buyer );
		if ( is_wp_error( $buyer ) ) {
			return $buyer;
		}
		if ( ! self::within_rate( $buyer['email'] ) ) {
			return new WP_Error( 'tickets_rate', __( 'Too many orders from your connection. Please wait a few minutes and try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		self::release_expired( (int) $date['id'], 20 );
		$taken = array();
		foreach ( $lines as $line ) {
			$taken[ $line['type'] ] = $line['qty'];
		}
		if ( ! ARNSMESU_Events_Stock::take( (int) $date['id'], $taken ) ) {
			return new WP_Error( 'tickets_sold_out', __( 'Not enough places are left for these tickets.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$now      = gmdate( 'Y-m-d H:i:s' );
		$settings = ARNSMESU_Events::settings();
		$hold     = $paid ? gmdate( 'Y-m-d H:i:s', time() + (int) $settings['hold_minutes'] * MINUTE_IN_SECONDS ) : null;
		$row      = array(
			'occurrence_id'  => (int) $date['id'],
			'event_id'       => (int) $date['event_id'],
			'status'         => $paid ? 'pending' : 'free',
			'order_lines'    => wp_json_encode( array_values( $lines ) ),
			'quantity'       => $count,
			'total'          => $total,
			'currency'       => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'buyer_name'     => $buyer['name'],
			'buyer_email'    => $buyer['email'],
			'buyer_phone'    => $buyer['phone'],
			'user_id'        => get_current_user_id(),
			'hold_until_utc' => $hold,
			'ip_hash'        => self::ip_hash(),
			'lang'           => ARNSMESU_Multilingual::current_language(),
			'created_gmt'    => $now,
			'updated_gmt'    => $now,
		);
		if ( ! $wpdb->insert( ARNSMESU_Events_Schema::table( 'orders' ), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			ARNSMESU_Events_Stock::give_back( (int) $date['id'], $taken );
			return new WP_Error( 'tickets_unavailable', __( 'Tickets cannot be ordered right now. Please try again later.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$order_id = (int) $wpdb->insert_id;

		if ( $paid ) {
			self::schedule_holds( strtotime( $hold . ' UTC' ) + MINUTE_IN_SECONDS );
			return array(
				'order_id' => $order_id,
				'status'   => 'pending',
				'redirect' => ARNSMESU_Payments::purchase_url( self::KIND, $order_id ),
			);
		}
		ARNSMESU_Events_Tickets::issue( $order_id );
		$page = ARNSMESU_Events_Page::new_link( $order_id );
		ARNSMESU_Events_Emails::send_tickets( $order_id, $page );
		return array(
			'order_id' => $order_id,
			'status'   => 'free',
			'page'     => $page,
		);
	}

	/**
	 * Whether a date takes orders now: it exists, is scheduled and has not started, and its
	 * event is public and takes tickets.
	 *
	 * @param array|null $date Date.
	 * @return true|WP_Error
	 */
	public static function open_for_sale( $date ) {
		if ( ! is_array( $date ) || ! ARNSMESU_Events_Post_Types::is_public_event( (int) $date['event_id'] ) || ! ARNSMESU_Events_Post_Types::sells( (int) $date['event_id'] ) ) {
			return new WP_Error( 'tickets_closed', __( 'Tickets are not available for this event.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'scheduled' !== $date['status'] || ARNSMESU_Events_Occurrences::started( $date ) ) {
			return new WP_Error( 'tickets_closed', __( 'Ticket sales for this date are closed.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * Whether a ticket type is on sale now (its sale window, local time of the date).
	 *
	 * @param array        $type Ticket type.
	 * @param DateTimeZone $zone Time zone of the date.
	 * @return bool
	 */
	public static function type_on_sale( array $type, DateTimeZone $zone ) {
		$now = new DateTimeImmutable( 'now', $zone );
		if ( '' !== $type['sale_start'] && $now < new DateTimeImmutable( $type['sale_start'], $zone ) ) {
			return false;
		}
		return '' === $type['sale_end'] || $now < new DateTimeImmutable( $type['sale_end'], $zone );
	}

	/**
	 * The lines of an order from the requested counts: known types on sale, the least and
	 * most per order, at least one ticket, at most MAX_TICKETS; the unit price is the type's.
	 *
	 * @param array        $counts Type key => tickets.
	 * @param array[]      $types  Ticket types of the event.
	 * @param DateTimeZone $zone   Time zone of the date.
	 * @return array[]|WP_Error Type key => line (type, name, qty, price).
	 */
	private static function lines_for( array $counts, array $types, DateTimeZone $zone ) {
		$lines = array();
		$total = 0;
		foreach ( $counts as $key => $qty ) {
			$key = is_scalar( $key ) ? (string) $key : '';
			$qty = is_numeric( $qty ) ? (int) $qty : 0;
			if ( $qty <= 0 ) {
				continue;
			}
			if ( ! isset( $types[ $key ] ) || ! self::type_on_sale( $types[ $key ], $zone ) ) {
				return new WP_Error( 'tickets_type', __( 'One of the chosen tickets is not on sale.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$type = $types[ $key ];
			if ( $qty < max( 1, $type['min'] ) || $qty > $type['max'] ) {
				/* translators: 1: ticket type, 2: least, 3: most tickets per order. */
				return new WP_Error( 'tickets_count', sprintf( __( '%1$s: choose between %2$d and %3$d tickets.', 'arn-smart-site-utilities-for-elementor' ), $type['name'], max( 1, $type['min'] ), $type['max'] ) );
			}
			$total        += $qty;
			$lines[ $key ] = array(
				'type'  => $key,
				'name'  => $type['name'],
				'qty'   => $qty,
				'price' => (float) $type['price'],
			);
		}
		if ( ! $lines ) {
			return new WP_Error( 'tickets_none', __( 'Please choose at least one ticket.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $total > self::MAX_TICKETS ) {
			/* translators: %d: most tickets per order. */
			return new WP_Error( 'tickets_count', sprintf( __( 'At most %d tickets can be ordered at once.', 'arn-smart-site-utilities-for-elementor' ), self::MAX_TICKETS ) );
		}
		return $lines;
	}

	/**
	 * The buyer's name, e-mail address and phone, cleaned.
	 *
	 * @param array $buyer Submitted fields.
	 * @return array|WP_Error
	 */
	private static function clean_buyer( array $buyer ) {
		$name  = isset( $buyer['name'] ) && is_scalar( $buyer['name'] ) ? substr( sanitize_text_field( (string) $buyer['name'] ), 0, 190 ) : '';
		$email = isset( $buyer['email'] ) && is_scalar( $buyer['email'] ) ? strtolower( sanitize_email( (string) $buyer['email'] ) ) : '';
		$phone = isset( $buyer['phone'] ) && is_scalar( $buyer['phone'] ) ? substr( preg_replace( '/[^0-9+\-\s().]/', '', (string) $buyer['phone'] ), 0, 40 ) : '';
		if ( '' === trim( $name ) ) {
			return new WP_Error( 'tickets_name', __( 'Please enter your name.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( '' === $email || ! is_email( $email ) || strlen( $email ) > 190 ) {
			return new WP_Error( 'tickets_email', __( 'Please enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return array(
			'name'  => trim( $name ),
			'email' => $email,
			'phone' => trim( $phone ),
		);
	}

	/* Holds ------------------------------------------------------------------------------- */

	/**
	 * Lets a hold that ran out go: "pending → expired" and its places back, once and in one
	 * statement (move()).
	 *
	 * @param int $order_id Order.
	 * @return bool Whether this request let it go.
	 */
	public static function expire( $order_id ) {
		$row = self::get( $order_id, true );
		if ( ! $row || 'pending' !== $row['status'] ) {
			return false;
		}
		return self::move( $order_id, array( 'pending' ), 'expired', array( 'hold_until_utc' => null ), true, ARNSMESU_Events_Stock::amounts( self::counts( $row ) ) );
	}

	/**
	 * Lets the holds that ran out go.
	 *
	 * @param int $occurrence_id Only this date (0 for every date).
	 * @param int $limit         Most orders.
	 * @return int Holds let go by this request.
	 */
	public static function release_expired( $occurrence_id = 0, $limit = 50 ) {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::ready() ) {
			return 0;
		}
		$table = ARNSMESU_Events_Schema::table( 'orders' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		if ( $occurrence_id > 0 ) {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE occurrence_id = %d AND status = %s AND hold_until_utc < %s ORDER BY id ASC LIMIT %d', $table, (int) $occurrence_id, 'pending', $now, (int) $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s AND hold_until_utc < %s ORDER BY id ASC LIMIT %d', $table, 'pending', $now, (int) $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		$released = 0;
		foreach ( (array) $ids as $id ) {
			$released += self::expire( (int) $id ) ? 1 : 0;
		}
		return $released;
	}

	/**
	 * The job arnsmesu_tk_holds: lets holds that ran out go and comes back for the next one.
	 *
	 * @return void
	 */
	public static function run_holds() {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::upgrade() ) {
			return;
		}
		self::release_expired( 0, 200 );
		$next = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN( hold_until_utc ) FROM %i WHERE status = %s', ARNSMESU_Events_Schema::table( 'orders' ), 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( null !== $next ) {
			self::schedule_holds( max( time() + MINUTE_IN_SECONDS, strtotime( $next . ' UTC' ) + MINUTE_IN_SECONDS ) );
		}
	}

	/**
	 * Schedules the hold job at a time unless it runs earlier already.
	 *
	 * @param int $at UTC timestamp.
	 * @return void
	 */
	private static function schedule_holds( $at ) {
		$next = wp_next_scheduled( self::HOLD_HOOK );
		if ( false === $next || $next > $at ) {
			wp_schedule_single_event( (int) $at, self::HOLD_HOOK );
		}
	}

	/* The payment kind --------------------------------------------------------------------- */

	/**
	 * Price of an order: its stored total while its hold lasts.
	 *
	 * @param int $order_id Order.
	 * @param int $user_id  Buyer.
	 * @return float|WP_Error
	 */
	public static function price( $order_id, $user_id ) {
		$row = self::get( $order_id );
		if ( ! $row || 'pending' !== $row['status'] || self::hold_over( $row ) || (float) $row['total'] <= 0 ) {
			return new WP_Error( 'tickets_pay_expired', __( 'The time held for these tickets has passed. Please choose your tickets again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return (float) $row['total'];
	}

	/**
	 * Whether an order can be paid now: pending, its hold lasts, its date still sells, and an
	 * order made by a signed-in buyer is paid by that buyer.
	 *
	 * @param int    $order_id Order.
	 * @param int    $user_id  Buyer.
	 * @param string $mode     Payment mode (full).
	 * @return true|WP_Error
	 */
	public static function can_buy( $order_id, $user_id, $mode ) {
		$row = self::get( $order_id );
		if ( ! $row || 'pending' !== $row['status'] ) {
			return new WP_Error( 'tickets_pay_gone', __( 'This ticket order can no longer be paid.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( self::hold_over( $row ) ) {
			return new WP_Error( 'tickets_pay_expired', __( 'The time held for these tickets has passed. Please choose your tickets again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$open = self::open_for_sale( ARNSMESU_Events_Occurrences::get( (int) $row['occurrence_id'] ) );
		if ( is_wp_error( $open ) ) {
			return $open;
		}
		if ( (int) $row['user_id'] > 0 && (int) $row['user_id'] !== (int) $user_id ) {
			return new WP_Error( 'tickets_pay_owner', __( 'Please sign in with the account these tickets were chosen with.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * Cart and order line name: the event, the date and the count, no personal data.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	public static function line_name( $order_id ) {
		$row  = self::get( $order_id );
		$date = $row ? ARNSMESU_Events_Occurrences::get( (int) $row['occurrence_id'] ) : null;
		if ( ! $row || ! $date ) {
			return __( 'Event tickets', 'arn-smart-site-utilities-for-elementor' );
		}
		$title = get_the_title( ARNSMESU_Multilingual::object_id( (int) $row['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE ) );
		/* translators: 1: event title, 2: date, 3: number of tickets. */
		return sprintf( _n( '%1$s, %2$s (%3$d ticket)', '%1$s, %2$s (%3$d tickets)', (int) $row['quantity'], 'arn-smart-site-utilities-for-elementor' ), wp_strip_all_tags( $title ), ARNSMESU_Events_Occurrences::label( $date ), (int) $row['quantity'] );
	}

	/**
	 * Where the line links to: the event page.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	public static function permalink( $order_id ) {
		$row = self::get( $order_id );
		$url = $row ? get_permalink( ARNSMESU_Multilingual::object_id( (int) $row['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE ) ) : false;
		return $url ? $url : home_url( '/' );
	}

	/**
	 * A ticket order was paid (arnsmesu/payments/paid): "pending → paid" issues the
	 * tickets; a late payment takes the places again or marks the order oversold.
	 *
	 * @param WC_Order              $order    WooCommerce order.
	 * @param WC_Order_Item_Product $item     Order line.
	 * @param string                $kind     Payment kind.
	 * @param int                   $order_id Ticket order.
	 * @param string                $mode     Payment mode.
	 * @return void
	 */
	public static function on_paid( $order, $item, $kind, $order_id, $mode ) {
		if ( self::KIND !== $kind || ! ARNSMESU_Events_Schema::upgrade() ) {
			return;
		}
		$row = self::get( $order_id, true );
		if ( ! $row ) {
			return;
		}
		$paid = array_merge(
			array(
				'paid_gmt'       => gmdate( 'Y-m-d H:i:s' ),
				'hold_until_utc' => null,
			),
			self::link_columns( $order, $item )
		);
		if ( 'pending' === $row['status'] ) {
			if ( self::move( $order_id, array( 'pending' ), 'paid', $paid ) ) {
				self::after_paid( $order_id, $order );
				return;
			}
			// The hold ran out in another request at this moment: the places are back in the pool.
			$row = self::get( $order_id, true );
		}
		if ( ! in_array( $row['status'], array( 'expired', 'cancelled' ), true ) ) {
			self::paid_twice( $row, $order, $item );
			return;
		}
		$from   = $row['status'];
		$date   = ARNSMESU_Events_Occurrences::get( (int) $row['occurrence_id'], true );
		$counts = self::counts( $row );
		if ( $date && 'cancelled' !== $date['status'] && ARNSMESU_Events_Stock::take( (int) $row['occurrence_id'], $counts ) ) {
			if ( self::move( $order_id, array( $from ), 'paid', $paid ) ) {
				self::note( $order, __( 'The ticket order was paid after its places were let go; the places were taken again.', 'arn-smart-site-utilities-for-elementor' ) );
				self::after_paid( $order_id, $order );
				return;
			}
			// Another payment of the same ticket order won this moment.
			ARNSMESU_Events_Stock::give_back( (int) $row['occurrence_id'], $counts );
			self::paid_twice( self::get( $order_id, true ), $order, $item );
			return;
		}
		if ( self::move( $order_id, array( $from ), 'oversold', $paid ) ) {
			self::note( $order, __( 'The ticket order was paid after its places were let go, and no places are left: no tickets were issued. Please refund the buyer.', 'arn-smart-site-utilities-for-elementor' ) );
			ARNSMESU_Events_Emails::send_oversold( $order_id );
		}
	}

	/**
	 * A ticket order's payment failed or its order was cancelled
	 * (arnsmesu/payments/cancelled): the places go back, issued tickets are cancelled.
	 * Only the WooCommerce line the ticket order is paid with may cancel a paid order; a
	 * pending order not paid with any line yet may be cancelled by any of its lines (a failed
	 * payment). Another order's line (an abandoned checkout of the same tickets, cancelled
	 * later by WooCommerce) never cancels tickets paid with a different order.
	 *
	 * @param WC_Order              $order    WooCommerce order.
	 * @param WC_Order_Item_Product $item     Order line.
	 * @param string                $kind     Payment kind.
	 * @param int                   $order_id Ticket order.
	 * @param string                $mode     Payment mode.
	 * @param bool                  $was_paid Whether the line had been paid.
	 * @return void
	 */
	public static function on_cancelled( $order, $item, $kind, $order_id, $mode, $was_paid ) {
		if ( self::KIND !== $kind || ! ARNSMESU_Events_Schema::upgrade() ) {
			return;
		}
		$row = self::get( $order_id, true );
		if ( ! $row ) {
			return;
		}
		if ( self::same_line( $row, $item ) ) {
			self::cancel( $order_id, array( 'pending', 'paid' ) );
		} elseif ( 0 === (int) $row['wc_item_id'] ) {
			self::cancel( $order_id, array( 'pending' ) );
		}
	}

	/**
	 * A ticket order was refunded (arnsmesu/payments/refunded): a full refund of the line
	 * the ticket order is paid with lets the places go and cancels the tickets; a partial
	 * refund, and the refund of a second payment of the same tickets, change nothing.
	 *
	 * @param WC_Order              $order    WooCommerce order.
	 * @param WC_Order_Item_Product $item     Order line.
	 * @param string                $kind     Payment kind.
	 * @param int                   $order_id Ticket order.
	 * @param string                $mode     Payment mode.
	 * @param float                 $amount   Refunded so far.
	 * @param bool                  $full     Whether the line is refunded in full.
	 * @return void
	 */
	public static function on_refunded( $order, $item, $kind, $order_id, $mode, $amount, $full ) {
		if ( self::KIND !== $kind || ! $full || ! ARNSMESU_Events_Schema::upgrade() ) {
			return;
		}
		$row = self::get( $order_id, true );
		if ( ! $row || ! self::same_line( $row, $item ) ) {
			return;
		}
		if ( 'oversold' === $row['status'] ) {
			self::move( $order_id, array( 'oversold' ), 'refunded' );
			return;
		}
		if ( 'paid' === $row['status'] && self::move( $order_id, array( 'paid' ), 'refunded' ) ) {
			ARNSMESU_Events_Tickets::cancel_order( $order_id );
			ARNSMESU_Events_Stock::give_back( (int) $row['occurrence_id'], self::counts( $row ) );
		}
	}

	/**
	 * Cancels an order of one of the given statuses, once: issued tickets are cancelled and
	 * the places go back. Staff cancel a free registration with it (ARNSMESU_Events_Attendees).
	 *
	 * @param int      $order_id Order.
	 * @param string[] $from     Statuses that may be cancelled.
	 * @return bool Whether this request cancelled it.
	 */
	public static function cancel( $order_id, array $from ) {
		$row = self::get( $order_id, true );
		if ( ! $row || ! in_array( $row['status'], $from, true ) ) {
			return false;
		}
		if ( ! in_array( $row['status'], self::ISSUED, true ) ) {
			// A held order lets its places go with the status change, in one statement.
			return self::move( $order_id, array( $row['status'] ), 'cancelled', array( 'hold_until_utc' => null ), false, ARNSMESU_Events_Stock::amounts( self::counts( $row ) ) );
		}
		if ( ! self::move( $order_id, array( $row['status'] ), 'cancelled', array( 'hold_until_utc' => null ) ) ) {
			return false;
		}
		ARNSMESU_Events_Tickets::cancel_order( $order_id );
		ARNSMESU_Events_Stock::give_back( (int) $row['occurrence_id'], self::counts( $row ) );
		return true;
	}

	/* Reading ----------------------------------------------------------------------------- */

	/**
	 * One order.
	 *
	 * @param int  $order_id Order.
	 * @param bool $fresh    Read past this request's copy.
	 * @return array|null
	 */
	public static function get( $order_id, $fresh = false ) {
		global $wpdb;
		$order_id = (int) $order_id;
		if ( $order_id <= 0 || ! ARNSMESU_Events_Schema::ready() ) {
			return null;
		}
		if ( $fresh || ! array_key_exists( $order_id, self::$rows ) ) {
			self::$rows[ $order_id ] = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', ARNSMESU_Events_Schema::table( 'orders' ), $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; statuses change with payments.
		}
		return self::$rows[ $order_id ] ? self::$rows[ $order_id ] : null;
	}

	/**
	 * The lines of an order.
	 *
	 * @param array $row Order.
	 * @return array[] type, name, qty, price.
	 */
	public static function lines( array $row ) {
		$lines = json_decode( (string) $row['order_lines'], true );
		$clean = array();
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			if ( is_array( $line ) && isset( $line['type'], $line['qty'] ) && (int) $line['qty'] > 0 ) {
				$clean[] = array(
					'type'  => (string) $line['type'],
					'name'  => isset( $line['name'] ) ? (string) $line['name'] : '',
					'qty'   => (int) $line['qty'],
					'price' => isset( $line['price'] ) ? (float) $line['price'] : 0.0,
				);
			}
		}
		return $clean;
	}

	/**
	 * Places of an order per type.
	 *
	 * @param array $row Order.
	 * @return int[] Type key => places.
	 */
	public static function counts( array $row ) {
		$counts = array();
		foreach ( self::lines( $row ) as $line ) {
			$counts[ $line['type'] ] = ( isset( $counts[ $line['type'] ] ) ? $counts[ $line['type'] ] : 0 ) + $line['qty'];
		}
		return $counts;
	}

	/**
	 * Whether the payments service sells tickets on this site (WooCommerce and the kind).
	 *
	 * @return bool
	 */
	public static function payments_ready() {
		return class_exists( 'ARNSMESU_Payments', false ) && null !== ARNSMESU_Payments::kind( self::KIND );
	}

	/**
	 * Forgets this request's copy of an order.
	 *
	 * @param int $order_id Order.
	 * @return void
	 */
	public static function forget( $order_id ) {
		unset( self::$rows[ (int) $order_id ] );
	}

	/* Inside ------------------------------------------------------------------------------- */

	/**
	 * Changes the status of an order with one conditional UPDATE. Places given back with it
	 * are counted off the date's stock rows by the same statement (a LEFT JOIN on the rows of
	 * the order's date; never below 0), so no request finds the order let go while its places
	 * are still counted.
	 *
	 * @param int      $order_id  Order.
	 * @param string[] $from      Statuses it may have now.
	 * @param string   $to        New status.
	 * @param array    $extra     Columns written with it (null writes NULL).
	 * @param bool     $hold_over Only when its hold has run out.
	 * @param int[]    $give_back Places given back with it: stock row key ('' for the pool) =>
	 *                            places (ARNSMESU_Events_Stock::amounts()).
	 * @return bool Whether this request changed it.
	 */
	private static function move( $order_id, array $from, $to, array $extra = array(), $hold_over = false, array $give_back = array() ) {
		global $wpdb;
		$now    = gmdate( 'Y-m-d H:i:s' );
		$values = array( ARNSMESU_Events_Schema::table( 'orders' ) );
		$join   = '';
		if ( $give_back ) {
			$join     = ' LEFT JOIN %i s ON s.occurrence_id = o.occurrence_id AND s.type_key IN (' . implode( ', ', array_fill( 0, count( $give_back ), '%s' ) ) . ')';
			$values[] = ARNSMESU_Events_Schema::table( 'stock' );
			foreach ( array_keys( $give_back ) as $key ) {
				$values[] = (string) $key;
			}
		}
		$sets     = array( 'o.status = %s', 'o.updated_gmt = %s' );
		$values[] = $to;
		$values[] = $now;
		foreach ( $extra as $column => $value ) {
			if ( null === $value ) {
				$sets[] = 'o.`' . preg_replace( '/[^a-z_]/', '', $column ) . '` = NULL';
			} else {
				$sets[]   = 'o.`' . preg_replace( '/[^a-z_]/', '', $column ) . '` = %s';
				$values[] = (string) $value;
			}
		}
		if ( $give_back ) {
			$cases = '';
			foreach ( $give_back as $key => $count ) {
				$cases   .= ' WHEN %s THEN IF( s.taken > %d, s.taken - %d, 0 )';
				$values[] = (string) $key;
				$values[] = (int) $count;
				$values[] = (int) $count;
			}
			$sets[]   = 's.taken = CASE s.type_key' . $cases . ' ELSE s.taken END';
			$sets[]   = 's.updated_gmt = %s';
			$values[] = $now;
		}
		$where    = 'o.id = %d AND o.status IN (' . implode( ', ', array_fill( 0, count( $from ), '%s' ) ) . ')';
		$values[] = (int) $order_id;
		foreach ( $from as $status ) {
			$values[] = (string) $status;
		}
		if ( $hold_over ) {
			$where   .= ' AND o.hold_until_utc < %s';
			$values[] = $now;
		}
		$sql = 'UPDATE %i o' . $join . ' SET ' . implode( ', ', $sets ) . ' WHERE ' . $where;
		// The rows changed: the order, and with places given back its date's stock rows.
		$moved = 0 < (int) $wpdb->query( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above; the conditional update is the lock.
		self::forget( $order_id );
		return $moved;
	}

	/**
	 * After "→ paid": the tickets and their e-mail, and a note on the WooCommerce order.
	 *
	 * @param int      $order_id Ticket order.
	 * @param WC_Order $order    WooCommerce order.
	 * @return void
	 */
	private static function after_paid( $order_id, $order ) {
		$issued = ARNSMESU_Events_Tickets::issue( $order_id );
		/* translators: %d: number of tickets. */
		self::note( $order, sprintf( _n( '%d event ticket issued.', '%d event tickets issued.', $issued, 'arn-smart-site-utilities-for-elementor' ), $issued ) );
		ARNSMESU_Events_Emails::send_tickets( $order_id, ARNSMESU_Events_Page::new_link( $order_id ) );
	}

	/**
	 * The WooCommerce order and line of a payment, written by the move that wins with it
	 * (→ paid, → oversold): the ticket order is linked to the payment that holds its places,
	 * also after an earlier payment was cancelled.
	 *
	 * @param WC_Order              $order WooCommerce order.
	 * @param WC_Order_Item_Product $item  Order line.
	 * @return array wc_order_id, wc_item_id.
	 */
	private static function link_columns( $order, $item ) {
		return array(
			'wc_order_id' => is_object( $order ) && method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0,
			'wc_item_id'  => is_object( $item ) && method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0,
		);
	}

	/**
	 * Whether a WooCommerce line is the one the ticket order is paid with.
	 *
	 * @param array                      $row  Ticket order.
	 * @param WC_Order_Item_Product|null $item Order line of the event.
	 * @return bool
	 */
	private static function same_line( array $row, $item ) {
		$item_id = is_object( $item ) && method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0;
		return (int) $row['wc_item_id'] > 0 && $item_id === (int) $row['wc_item_id'];
	}

	/**
	 * A payment for a ticket order that is already paid (or oversold, refunded) with another
	 * WooCommerce line: no second set of tickets; a note on this order and an e-mail to the
	 * site, so the second payment is refunded. The same line paid again (a repeated event)
	 * says nothing.
	 *
	 * @param array|null                 $row   Ticket order as it is now.
	 * @param WC_Order                   $order WooCommerce order of this payment.
	 * @param WC_Order_Item_Product|null $item  Its line.
	 * @return void
	 */
	private static function paid_twice( $row, $order, $item ) {
		if ( ! is_array( $row ) || ! in_array( $row['status'], array( 'paid', 'free', 'oversold', 'refunded' ), true ) || self::same_line( $row, $item ) || ! is_object( $item ) ) {
			return;
		}
		/* translators: %d: ticket order number. */
		self::note( $order, sprintf( __( 'Ticket order #%d was already paid with another order: no tickets were issued for this payment. Please refund it.', 'arn-smart-site-utilities-for-elementor' ), (int) $row['id'] ) );
		ARNSMESU_Events_Emails::send_paid_twice( (int) $row['id'], $order );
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

	/**
	 * Whether the hold of a pending order has run out.
	 *
	 * @param array $row Order.
	 * @return bool
	 */
	private static function hold_over( array $row ) {
		return null === $row['hold_until_utc'] || strtotime( $row['hold_until_utc'] . ' UTC' ) <= time();
	}

	/**
	 * Whether the visitor's address and the e-mail address may make another order.
	 *
	 * @param string $email Buyer's e-mail address.
	 * @return bool
	 */
	private static function within_rate( $email ) {
		global $wpdb;
		$table = ARNSMESU_Events_Schema::table( 'orders' );
		$hash  = self::ip_hash();
		$limit = 'shared' === $hash ? self::RATE_LIMIT * self::SHARED_FACTOR : self::RATE_LIMIT;
		$by_ip = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ip_hash = %s AND created_gmt >= %s', $table, $hash, gmdate( 'Y-m-d H:i:s', time() - self::RATE_WINDOW ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; counts change with every order.
		if ( $by_ip >= $limit ) {
			return false;
		}
		$by_email = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE buyer_email = %s AND created_gmt >= %s', $table, $email, gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		return $by_email < self::EMAIL_LIMIT;
	}

	/**
	 * A keyed hash of the visitor's address (an IPv6 address by its /64 network), never the
	 * address; "shared" without one.
	 *
	 * @return string
	 */
	private static function ip_hash() {
		$ip = ARNSMESU_Forms::client_ip();
		if ( '' === $ip ) {
			return 'shared';
		}
		return substr( ARNSMESU_Site_Key::hash( 'events-address', ARNSMESU_Forms::rate_network( $ip ) ), 0, 32 );
	}
}
