<?php
/**
 * Education: the payment kind "course" of this plugin's single-price sale service and its events
 * (temel-a/paket-F2.md; bilet-e/ONERI.md K30; user decision S3).
 *
 * - The kind's object is an enrolment (a row of arnvx_ed_enrollments); it is taxed like the store's
 *   standard products (S3), coupons may lower it, and an order of only such lines completes when
 *   paid.
 * - The price is the price stored on the enrolment when it started, while it may still be paid
 *   (ARNSMESU_Education_Enrollments::payable()), never the request's and never a later course or
 *   intake price.
 * - Paid → the enrolment is active, once; a failed or cancelled payment, and a full refund of the
 *   paying line, cancel it (a partial refund changes nothing). Only the WooCommerce line an
 *   enrolment is paid with may cancel it once it is paid: a second checkout of the same
 *   enrolment (two browser tabs), paid or abandoned, never takes the student's place away; a
 *   payment that is not recorded (paid twice, or after the enrolment closed) is noted on its
 *   order and the site is told to refund it.
 *
 * ARN Smart Vendix takes enrolments with the same kind, object and table, so an enrolment started
 * while the other plugin runs is finished there.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Payments {

	/** Payment kind of an enrolment. */
	const KIND = 'course';

	/** @var bool Whether the module is on in this request. */
	private static $on = false;

	/**
	 * Hooks the payment kind and its events (WooCommerce sites; the module on, or its enrolments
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
	 * the kind has a carrier product (enrolments went through the sale service, so one may still
	 * wait for its payment). A store that never sold a course gets no kind, and the service adds
	 * no cart or order hook for it.
	 *
	 * @return void
	 */
	public static function register_step() {
		if ( self::$on || isset( ARNSMESU_Payments_Carrier::carriers()[ self::KIND ] ) ) {
			self::register_kind();
		}
	}

	/**
	 * Registers the payment kind.
	 *
	 * @return void
	 */
	public static function register_kind() {
		ARNSMESU_Payments::register_kind(
			self::KIND,
			array(
				'label'       => __( 'Course', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Enrolment in a course or an intake.', 'arn-smart-site-utilities-for-elementor' ),
				'object_type' => '',
				'price'       => array( __CLASS__, 'price' ),
				'can_buy'     => array( __CLASS__, 'can_buy' ),
				'line_name'   => array( __CLASS__, 'line_name' ),
				'permalink'   => array( __CLASS__, 'permalink' ),
				'taxable'     => true,
				'discounts'   => true,
				'complete'    => true,
			)
		);
	}

	/**
	 * Whether the sale service takes enrolments on this site now (WooCommerce and the kind).
	 *
	 * @return bool
	 */
	public static function ready() {
		return class_exists( 'ARNSMESU_Payments', false ) && null !== ARNSMESU_Payments::kind( self::KIND );
	}

	/* The kind's questions ------------------------------------------------------------------------ */

	/**
	 * The price of an enrolment: the price stored when it started, while it may be paid.
	 *
	 * @param int $enrollment_id Enrolment.
	 * @param int $user_id       Buyer.
	 * @return float|WP_Error
	 */
	public static function price( $enrollment_id, $user_id ) {
		$row     = ARNSMESU_Education_Enrollments::get( $enrollment_id );
		$payable = ARNSMESU_Education_Enrollments::payable( $row );
		if ( is_wp_error( $payable ) ) {
			return $payable;
		}
		return round( $row['price'], ARNSMESU_Education::decimals() );
	}

	/**
	 * Whether an enrolment can be paid now: payable, the module on, its course public and its
	 * intake still on sale.
	 *
	 * @param int    $enrollment_id Enrolment.
	 * @param int    $user_id       Buyer.
	 * @param string $mode          Payment mode (full).
	 * @return true|WP_Error
	 */
	public static function can_buy( $enrollment_id, $user_id, $mode ) {
		$row     = ARNSMESU_Education_Enrollments::get( $enrollment_id );
		$payable = ARNSMESU_Education_Enrollments::payable( $row );
		if ( is_wp_error( $payable ) ) {
			return $payable;
		}
		if ( ! self::$on ) {
			return new WP_Error( 'education_off', __( 'Enrolment is closed on this site right now.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! ARNSMESU_Education_Post_Types::is_public( $row['course_id'] ) ) {
			return new WP_Error( 'education_course', __( 'This course does not take enrolments.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $row['intake_id'] > 0 && ! ARNSMESU_Education_Intakes::on_sale( ARNSMESU_Education_Intakes::get( $row['intake_id'] ) ) ) {
			return new WP_Error( 'education_intake', __( 'This intake does not take enrolments any more.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * Cart and order line name: "Course: <course> — <intake>", no personal data.
	 *
	 * @param int $enrollment_id Enrolment.
	 * @return string
	 */
	public static function line_name( $enrollment_id ) {
		$row = ARNSMESU_Education_Enrollments::get( $enrollment_id );
		/* translators: %s: course title and intake. */
		return $row ? sprintf( __( 'Course: %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education_Enrollments::subject( $row ) ) : __( 'Course', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Where the line links to: the course page in the current language.
	 *
	 * @param int $enrollment_id Enrolment.
	 * @return string
	 */
	public static function permalink( $enrollment_id ) {
		$row = ARNSMESU_Education_Enrollments::get( $enrollment_id );
		$url = $row ? get_permalink( ARNSMESU_Multilingual::object_id( $row['course_id'], ARNSMESU_Education_Post_Types::COURSE ) ) : false;
		return $url ? $url : home_url( '/' );
	}

	/* Payment events ------------------------------------------------------------------------------- */

	/**
	 * An enrolment line was paid (arnsmesu/payments/paid): the enrolment becomes active once, tied
	 * to this line. A payment that cannot be recorded is noted for a refund.
	 *
	 * @param WC_Order              $order         WooCommerce order.
	 * @param WC_Order_Item_Product $item          Order line.
	 * @param string                $kind          Payment kind.
	 * @param int                   $enrollment_id Enrolment.
	 * @param string                $mode          Payment mode.
	 * @return void
	 */
	public static function on_paid( $order, $item, $kind, $enrollment_id, $mode ) {
		if ( self::KIND !== $kind || ! ARNSMESU_Education_Schema::upgrade() ) {
			return;
		}
		$order_id = is_object( $order ) && method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
		if ( ARNSMESU_Education_Enrollments::activate( (int) $enrollment_id, $order_id, self::item_id( $item ) ) ) {
			ARNSMESU_Education_Enrollments::claim_account( (int) $enrollment_id, is_object( $order ) && method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0 );
			/* translators: %d: enrolment number. */
			self::note( $order, sprintf( __( 'Enrolment #%d is active.', 'arn-smart-site-utilities-for-elementor' ), (int) $enrollment_id ) );
			return;
		}
		self::not_recorded( ARNSMESU_Education_Enrollments::get( $enrollment_id, true ), (int) $enrollment_id, $order, $item );
	}

	/**
	 * An enrolment line's payment failed or its order was cancelled
	 * (arnsmesu/payments/cancelled): an enrolment waiting for its payment is cancelled (it can
	 * still be paid with the same order); an enrolment paid with this line is cancelled. Another
	 * order's line never touches a paid enrolment.
	 *
	 * @param WC_Order              $order         WooCommerce order.
	 * @param WC_Order_Item_Product $item          Order line.
	 * @param string                $kind          Payment kind.
	 * @param int                   $enrollment_id Enrolment.
	 * @param string                $mode          Payment mode.
	 * @param bool                  $was_paid      Whether the line had been paid.
	 * @return void
	 */
	public static function on_cancelled( $order, $item, $kind, $enrollment_id, $mode, $was_paid ) {
		if ( self::KIND !== $kind || ! ARNSMESU_Education_Schema::upgrade() ) {
			return;
		}
		if ( ARNSMESU_Education_Enrollments::cancel( (int) $enrollment_id, array( 'pending', 'active' ), self::item_id( $item ) ) && $was_paid ) {
			/* translators: %d: enrolment number. */
			self::note( $order, sprintf( __( 'Enrolment #%d was cancelled with this order.', 'arn-smart-site-utilities-for-elementor' ), (int) $enrollment_id ) );
		}
	}

	/**
	 * An enrolment line was refunded (arnsmesu/payments/refunded): a full refund of the line the
	 * enrolment is paid with cancels it; a partial refund, and the refund of a payment that was
	 * not recorded, change nothing.
	 *
	 * @param WC_Order              $order         WooCommerce order.
	 * @param WC_Order_Item_Product $item          Order line.
	 * @param string                $kind          Payment kind.
	 * @param int                   $enrollment_id Enrolment.
	 * @param string                $mode          Payment mode.
	 * @param float                 $amount        Refunded so far.
	 * @param bool                  $full          Whether the line is refunded in full.
	 * @return void
	 */
	public static function on_refunded( $order, $item, $kind, $enrollment_id, $mode, $amount, $full ) {
		if ( self::KIND !== $kind || ! $full || ! ARNSMESU_Education_Schema::upgrade() ) {
			return;
		}
		$item_id = self::item_id( $item );
		if ( $item_id > 0 && ARNSMESU_Education_Enrollments::cancel( (int) $enrollment_id, array( 'active' ), $item_id ) ) {
			/* translators: %d: enrolment number. */
			self::note( $order, sprintf( __( 'Enrolment #%d was cancelled: the payment was refunded in full.', 'arn-smart-site-utilities-for-elementor' ), (int) $enrollment_id ) );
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
	 * A payment that did not make the enrolment active: already active with another line, or the
	 * enrolment closed, refunded or erased since. A note on this order and an e-mail to the site,
	 * so the payment is refunded. The paying line told again (a repeated event) says nothing.
	 *
	 * @param array|null                 $row           Enrolment as it is now.
	 * @param int                        $enrollment_id Enrolment.
	 * @param WC_Order                   $order         WooCommerce order of this payment.
	 * @param WC_Order_Item_Product|null $item          Its line.
	 * @return void
	 */
	private static function not_recorded( $row, $enrollment_id, $order, $item ) {
		$item_id = self::item_id( $item );
		if ( ! is_object( $item ) || ( is_array( $row ) && $item_id > 0 && $item_id === $row['wc_item_id'] ) ) {
			return;
		}
		$twice = is_array( $row ) && 'active' === $row['status'];
		self::note(
			$order,
			$twice
				/* translators: %d: enrolment number. */
				? sprintf( __( 'Enrolment #%d was already paid with another order: this payment was not recorded. Please refund it.', 'arn-smart-site-utilities-for-elementor' ), $enrollment_id )
				/* translators: %d: enrolment number. */
				: sprintf( __( 'Enrolment #%d is no longer open: this payment was not recorded. Please refund it.', 'arn-smart-site-utilities-for-elementor' ), $enrollment_id )
		);
		$admin = (string) get_option( 'admin_email' );
		if ( ! is_email( $admin ) || ! is_object( $order ) || ! method_exists( $order, 'get_edit_order_url' ) ) {
			return;
		}
		wp_mail(
			$admin,
			/* translators: %d: enrolment number. */
			sprintf( __( 'A payment for enrolment #%d was not recorded', 'arn-smart-site-utilities-for-elementor' ), $enrollment_id ),
			implode(
				"\n\n",
				array(
					$twice
						/* translators: 1: enrolment number, 2: WooCommerce order number. */
						? sprintf( __( 'Enrolment #%1$d was already paid with another order, and order %2$s paid it again. The second payment was not recorded.', 'arn-smart-site-utilities-for-elementor' ), $enrollment_id, $order->get_order_number() )
						/* translators: 1: enrolment number, 2: WooCommerce order number. */
						: sprintf( __( 'Order %2$s paid enrolment #%1$d after it was closed. The payment was not recorded.', 'arn-smart-site-utilities-for-elementor' ), $enrollment_id, $order->get_order_number() ),
					__( 'Please refund this order in WooCommerce:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . $order->get_edit_order_url(),
				)
			)
		);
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
