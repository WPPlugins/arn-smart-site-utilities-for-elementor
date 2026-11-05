<?php
/**
 * Customer Order Changes: the customer's side in My Account.
 *
 * - order_actions(): "Change address" and "Cancel order" among WooCommerce's
 *   order actions, so they show on the orders list and in the Actions row of
 *   the order page (and of the thank-you page, which prints the same table).
 *   Where our "Cancel order" shows, WooCommerce's own "Cancel" of a pending
 *   order gives way to it, so there is one cancel button.
 * - render_form(): the form a button opens on the order page, above the order
 *   details: WooCommerce's shipping address fields (filled with the order's
 *   address, the billing address when the order has none) or the confirmation
 *   of the cancellation. WooCommerce's notices, form fields and buttons; no
 *   stylesheet or script of its own.
 * - handle_form(): the posted form on wp_loaded. The nonce and every rule are
 *   checked again; a change done goes back to the order page with WooCommerce's
 *   success notice, a refused one shows the form again with an error notice.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Edit_Account {

	/** Keys of our order actions; WooCommerce prints them as button classes. */
	const ADDRESS_ACTION = 'arnsmesu-change-address';
	const CANCEL_ACTION  = 'arnsmesu-cancel-order';

	/** Posted fields: the order and the nonce. */
	const ORDER_FIELD = 'arnsmesu_order_id';
	const NONCE_FIELD = 'arnsmesu_order_edit_nonce';

	/**
	 * @param array    $actions WooCommerce's order actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function order_actions( $actions, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $actions;
		}

		$settings = ARNSMESU_Woo_Order_Edit::settings();
		$number   = $order->get_order_number();

		if ( ARNSMESU_Woo_Order_Edit_Rules::allows( $order, 'address', $settings ) ) {
			$actions[ self::ADDRESS_ACTION ] = array(
				'url'        => self::form_url( $order, 'address' ),
				'name'       => __( 'Change address', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %s: Order number. */
				'aria-label' => sprintf( __( 'Change the delivery address of order %s', 'arn-smart-site-utilities-for-elementor' ), $number ),
			);
		}

		if ( ARNSMESU_Woo_Order_Edit_Rules::allows( $order, 'cancel', $settings ) ) {
			unset( $actions['cancel'] );
			$actions[ self::CANCEL_ACTION ] = array(
				'url'        => self::form_url( $order, 'cancel' ),
				'name'       => __( 'Cancel order', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %s: Order number. */
				'aria-label' => sprintf( __( 'Cancel order %s', 'arn-smart-site-utilities-for-elementor' ), $number ),
			);
		}

		return $actions;
	}

	/**
	 * The order page with a form opened.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $action address or cancel.
	 * @return string
	 */
	public static function form_url( $order, $action ) {
		return add_query_arg( ARNSMESU_Woo_Order_Edit::QUERY_ARG, $action, $order->get_view_order_url() );
	}

	public static function nonce_action( $action, $order_id ) {
		return 'arnsmesu-order-edit-' . $action . '-' . (int) $order_id;
	}

	/** The message of a change that is not (or no longer) possible. */
	private static function refused_message() {
		return __( 'This order can no longer be changed here. Please contact us if you need assistance.', 'arn-smart-site-utilities-for-elementor' );
	}

	/* The form ------------------------------------------------------------------------ */

	/**
	 * Prints the form the order page was opened with.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function render_form( $order_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses which form to show.
		$action = self::request_key( $_GET, ARNSMESU_Woo_Order_Edit::QUERY_ARG );
		if ( ! in_array( $action, ARNSMESU_Woo_Order_Edit_Rules::ACTIONS, true ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! ARNSMESU_Woo_Order_Edit_Rules::allows( $order, $action, ARNSMESU_Woo_Order_Edit::settings() ) ) {
			wc_print_notice( self::refused_message(), 'error' );
			return;
		}

		$button_class = wc_wp_theme_get_element_class_name( 'button' );
		$button_class = 'button' . ( $button_class ? ' ' . $button_class : '' );
		?>
		<section class="arnsmesu-order-edit">
			<?php if ( 'address' === $action ) : ?>
				<?php self::address_fields( $order, $button_class ); ?>
			<?php else : ?>
				<?php self::cancel_fields( $order, $button_class ); ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The address form: WooCommerce's shipping address fields of the chosen country.
	 *
	 * @param WC_Order $order        Order.
	 * @param string   $button_class Classes of the theme's buttons.
	 */
	private static function address_fields( $order, $button_class ) {
		ARNSMESU_Woo_Order_Edit::load( 'address' );

		$values = self::posted( $order, 'address' ) ? ARNSMESU_Woo_Order_Edit_Address::posted_values( $order ) : ARNSMESU_Woo_Order_Edit_Address::current_values( $order );
		$fields = ARNSMESU_Woo_Order_Edit_Address::fields( isset( $values['shipping_country'] ) ? $values['shipping_country'] : '', $order );

		// WooCommerce's country and province script, as on its own address form.
		wp_enqueue_script( 'wc-country-select' );
		wp_enqueue_script( 'wc-address-i18n' );
		?>
		<h2><?php esc_html_e( 'Change the delivery address', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
		<p><?php esc_html_e( 'The order keeps its shipping method and price. If they do not apply to the new address, the address is not changed and we ask you to contact us.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<form method="post" action="<?php echo esc_url( self::form_url( $order, 'address' ) ); ?>">
			<div class="woocommerce-address-fields">
				<div class="woocommerce-address-fields__field-wrapper">
					<?php
					foreach ( $fields as $key => $field ) {
						woocommerce_form_field( $key, $field, isset( $values[ $key ] ) ? $values[ $key ] : '' );
					}
					?>
				</div>
				<p>
					<button type="submit" class="<?php echo esc_attr( $button_class ); ?>"><?php esc_html_e( 'Save address', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<a href="<?php echo esc_url( $order->get_view_order_url() ); ?>"><?php esc_html_e( 'Keep the current address', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				</p>
				<?php self::hidden_fields( $order, 'address' ); ?>
			</div>
		</form>
		<?php
	}

	/**
	 * The confirmation of the cancellation, with what happens to the payment.
	 *
	 * @param WC_Order $order        Order.
	 * @param string   $button_class Classes of the theme's buttons.
	 */
	private static function cancel_fields( $order, $button_class ) {
		ARNSMESU_Woo_Order_Edit::load( 'cancel' );

		$amount = ARNSMESU_Woo_Order_Edit_Cancel::refundable( $order );
		/* translators: %s: Order number. */
		$intro = sprintf( __( 'Order #%s will be cancelled.', 'arn-smart-site-utilities-for-elementor' ), $order->get_order_number() );
		?>
		<h2><?php esc_html_e( 'Cancel the order', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
		<p>
			<?php echo esc_html( $intro ); ?>
			<?php if ( $amount > 0 ) : ?>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: Amount paid, with the currency. */
						__( 'The payment of %s will be refunded.', 'arn-smart-site-utilities-for-elementor' ),
						wc_price( $amount, array( 'currency' => $order->get_currency() ) )
					),
					ARNSMESU_Text_Support::price_allowed_html()
				);
				?>
			<?php endif; ?>
		</p>
		<form method="post" action="<?php echo esc_url( self::form_url( $order, 'cancel' ) ); ?>">
			<p>
				<button type="submit" class="<?php echo esc_attr( $button_class ); ?>"><?php esc_html_e( 'Cancel order', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<a href="<?php echo esc_url( $order->get_view_order_url() ); ?>"><?php esc_html_e( 'Keep the order', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</p>
			<?php self::hidden_fields( $order, 'cancel' ); ?>
		</form>
		<?php
	}

	/**
	 * The change, the order and the nonce of a form.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $action address or cancel.
	 */
	private static function hidden_fields( $order, $action ) {
		?>
		<input type="hidden" name="<?php echo esc_attr( ARNSMESU_Woo_Order_Edit::FIELD ); ?>" value="<?php echo esc_attr( $action ); ?>">
		<input type="hidden" name="<?php echo esc_attr( self::ORDER_FIELD ); ?>" value="<?php echo esc_attr( $order->get_id() ); ?>">
		<?php
		wp_nonce_field( self::nonce_action( $action, $order->get_id() ), self::NONCE_FIELD, false );
	}

	/**
	 * Whether this request posted the form of the change for the order (shown again after an error).
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $action address or cancel.
	 * @return bool
	 */
	private static function posted( $order, $action ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The form is shown again with what was typed; handle_form() checked the nonce.
		$posted_action = self::request_key( $_POST, ARNSMESU_Woo_Order_Edit::FIELD );
		$posted_order  = isset( $_POST[ self::ORDER_FIELD ] ) ? absint( $_POST[ self::ORDER_FIELD ] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $action === $posted_action && $order->get_id() === $posted_order;
	}

	/**
	 * A key of the request (the change of a form or a link), '' when it is missing or not text.
	 *
	 * @param array  $request $_GET or $_POST.
	 * @param string $name    Field name.
	 * @return string
	 */
	private static function request_key( array $request, $name ) {
		return isset( $request[ $name ] ) && is_string( $request[ $name ] ) ? sanitize_key( wp_unslash( $request[ $name ] ) ) : '';
	}

	/* The posted form -------------------------------------------------------------------- */

	/** Makes the change of a posted form after checking the nonce and the rules again. */
	public static function handle_form() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Read to find the nonce action; verified below before anything changes.
		$action   = self::request_key( $_POST, ARNSMESU_Woo_Order_Edit::FIELD );
		$order_id = isset( $_POST[ self::ORDER_FIELD ] ) && is_scalar( $_POST[ self::ORDER_FIELD ] ) ? absint( $_POST[ self::ORDER_FIELD ] ) : 0;
		$nonce    = isset( $_POST[ self::NONCE_FIELD ] ) && is_string( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! in_array( $action, ARNSMESU_Woo_Order_Edit_Rules::ACTIONS, true ) || ! function_exists( 'wc_add_notice' ) ) {
			return;
		}

		wc_nocache_headers();

		if ( ! is_user_logged_in() || ! wp_verify_nonce( $nonce, self::nonce_action( $action, $order_id ) ) ) {
			wc_add_notice( __( 'This page has expired. Please open the order again and try once more.', 'arn-smart-site-utilities-for-elementor' ), 'error' );
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! ARNSMESU_Woo_Order_Edit_Rules::allows( $order, $action, ARNSMESU_Woo_Order_Edit::settings() ) ) {
			wc_add_notice( self::refused_message(), 'error' );
			return;
		}

		if ( 'address' === $action ) {
			ARNSMESU_Woo_Order_Edit::load( 'address' );
			if ( ! ARNSMESU_Woo_Order_Edit_Address::change( $order ) ) {
				return;
			}
		} else {
			ARNSMESU_Woo_Order_Edit::load( 'cancel' );
			ARNSMESU_Woo_Order_Edit_Cancel::cancel( $order );
		}

		wp_safe_redirect( $order->get_view_order_url() );
		exit;
	}
}
