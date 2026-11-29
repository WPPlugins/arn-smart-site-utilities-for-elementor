<?php
/**
 * Customer Order Changes (VDX-F-042): a logged-in customer changes the
 * delivery address of an order or cancels it from My Account, before it ships.
 *
 * Settings key "woo_order_edit" (Site Utilities → WooCommerce → Customer Order
 * Changes). The two changes have their own switch, time limit (hours after the
 * order, 0 for none) and order statuses, and both are off by default.
 * sanitize_settings() stores "_active" while one of the switches is on; the
 * plugin calls init() only then, with WooCommerce active, and not while ARN
 * Smart Vendix runs the WooCommerce tools (ARNSMESU_Pro_Handover, "woocommerce").
 * Vendix keeps the same settings under the same key.
 *
 * The changes are WooCommerce order actions ("Change address", "Cancel order")
 * on the orders list and the order page of My Account; each opens its form on
 * the order page. The server checks every request again: the nonce, that the
 * order belongs to the logged-in customer, the switch, the time limit, the
 * status, that the order is not completed and has no tracking number of
 * Invoices & Tracking, WooCommerce Shipment Tracking or Advanced Shipment Tracking
 * (ARNSMESU_Woo_Order_Edit_Rules). Guest orders are left out.
 *
 * The store hears of a change by e-mail: a new address through the "Delivery
 * address changed" e-mail of this module (listed in WooCommerce → Settings →
 * Emails while "Change address" is on), a cancellation through WooCommerce's
 * own "Cancelled order" e-mail, which then also says what happened to the
 * payment.
 *
 * The parts load only when a request needs them:
 * - class-arnsmesu-woo-order-edit-rules.php: who may change what, and when;
 * - class-arnsmesu-woo-order-edit-account.php: the buttons, the forms and the posted forms;
 * - class-arnsmesu-woo-order-edit-address.php: the new address, its shipping and taxes;
 * - class-arnsmesu-woo-order-edit-cancel.php: the cancellation and the refund;
 * - class-arnsmesu-woo-order-edit-email.php: the "Delivery address changed" e-mail,
 *   only while WooCommerce builds its mailer.
 * Nothing is stored apart from the order itself and its notes.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Edit {

	const TOOL = 'woo_order_edit';

	/** Longest time limit, in hours (30 days). */
	const MAX_HOURS = 720;

	/** What happens to the payment of a paid order that is cancelled, the default first. */
	const REFUND_MODES = array( 'manual', 'auto' );

	/** Files of the module parts, by part. */
	const PARTS = array(
		'rules'   => 'class-arnsmesu-woo-order-edit-rules.php',
		'account' => 'class-arnsmesu-woo-order-edit-account.php',
		'address' => 'class-arnsmesu-woo-order-edit-address.php',
		'cancel'  => 'class-arnsmesu-woo-order-edit-cancel.php',
		'email'   => 'class-arnsmesu-woo-order-edit-email.php',
	);

	/** WooCommerce's key of the "Delivery address changed" e-mail (WC_Emails::get_emails()). */
	const EMAIL_KEY = 'ARNSMESU_Woo_Order_Edit_Email';

	/** Query argument of the order page that opens a form: "address" or "cancel". */
	const QUERY_ARG = 'arnsmesu-order-edit';

	/** Field of a posted form that names the change. */
	const FIELD = 'arnsmesu_order_edit';

	public static function default_settings() {
		return array(
			'address'          => 0,
			'address_hours'    => 24,
			'address_statuses' => array( 'pending', 'on-hold', 'processing' ),
			'cancel'           => 0,
			'cancel_hours'     => 24,
			'cancel_statuses'  => array( 'pending', 'on-hold', 'processing' ),
			'refund'           => 'manual',
			'_active'          => 0,
		);
	}

	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		// The fields are not on the screen while WooCommerce is off: then the saved settings stay as they are.
		if ( empty( $raw['fields_present'] ) ) {
			return self::settings();
		}

		self::load( 'rules' );

		$defaults = self::default_settings();
		$settings = array();

		foreach ( ARNSMESU_Woo_Order_Edit_Rules::ACTIONS as $action ) {
			$hours = $action . '_hours';

			$settings[ $action ]               = ARNSMESU_Tool_UI::flag( $raw, $action );
			$settings[ $hours ]                = isset( $raw[ $hours ] ) ? min( self::MAX_HOURS, absint( $raw[ $hours ] ) ) : $defaults[ $hours ];
			$settings[ $action . '_statuses' ] = ARNSMESU_Woo_Order_Edit_Rules::clean_statuses( isset( $raw[ $action . '_statuses' ] ) ? $raw[ $action . '_statuses' ] : array(), $defaults[ $action . '_statuses' ] );
		}

		$settings['refund']  = isset( $raw['refund'] ) && in_array( $raw['refund'], self::REFUND_MODES, true ) ? $raw['refund'] : $defaults['refund'];
		$settings['_active'] = $settings['address'] || $settings['cancel'] ? 1 : 0;

		return $settings;
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	/** Loads one part of the module (see the file comment). */
	public static function load( $part ) {
		require_once __DIR__ . '/' . self::PARTS[ $part ];
	}

	/**
	 * The e-mail of a new address (also in wp-admin, for WooCommerce → Settings →
	 * Emails) and the hooks of the customer's pages; the parts load only when one
	 * of them runs. Nothing starts while ARN Smart Vendix runs the WooCommerce tools.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce', false ) || ARNSMESU_Pro_Handover::handles( 'woocommerce' ) ) {
			return;
		}

		$settings = self::settings();
		if ( ! empty( $settings['address'] ) ) {
			add_filter( 'woocommerce_email_classes', array( __CLASS__, 'email_classes' ) );
		}

		if ( is_admin() ) {
			return;
		}

		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'view_order' ), 5 );
		add_action( 'wp_loaded', array( __CLASS__, 'handle_form' ), 20 );
	}

	/**
	 * woocommerce_email_classes: the "Delivery address changed" e-mail, loaded while WooCommerce builds its mailer.
	 *
	 * @param WC_Email[] $emails WooCommerce's e-mails.
	 * @return WC_Email[]
	 */
	public static function email_classes( $emails ) {
		self::load( 'email' );
		$emails[ self::EMAIL_KEY ] = new ARNSMESU_Woo_Order_Edit_Email();
		return $emails;
	}

	/**
	 * woocommerce_my_account_my_orders_actions: the buttons of the orders list and the order page.
	 *
	 * @param array    $actions WooCommerce's order actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function order_actions( $actions, $order ) {
		self::load( 'rules' );
		self::load( 'account' );
		return ARNSMESU_Woo_Order_Edit_Account::order_actions( $actions, $order );
	}

	/**
	 * woocommerce_view_order: the form a button opened, above the order details.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function view_order( $order_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses which form to show; the form posts with its nonce.
		if ( ! isset( $_GET[ self::QUERY_ARG ] ) ) {
			return;
		}
		self::load( 'rules' );
		self::load( 'account' );
		ARNSMESU_Woo_Order_Edit_Account::render_form( $order_id );
	}

	/** wp_loaded: a posted form of the module; any other request returns at once. */
	public static function handle_form() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is checked by handle_form() of the part.
		if ( empty( $_POST[ self::FIELD ] ) ) {
			return;
		}
		self::load( 'rules' );
		self::load( 'account' );
		ARNSMESU_Woo_Order_Edit_Account::handle_form();
	}

	/* Settings panel ------------------------------------------------------------- */

	public static function render_panel() {
		ARNSMESU_Tool_UI::panel_open( 'woocommerce-order-edit', __( 'Customer Order Changes', 'arn-smart-site-utilities-for-elementor' ), __( 'Let logged-in customers change the delivery address of an order or cancel it from My Account, before it ships.', 'arn-smart-site-utilities-for-elementor' ) );

		if ( ! class_exists( 'WooCommerce', false ) ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'WooCommerce is not active: these features stay off until it is.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
			ARNSMESU_Tool_UI::panel_close();
			return;
		}

		self::load( 'rules' );

		$s = self::settings();
		?>
		<input type="hidden" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'fields_present' ) ); ?>" value="1">
		<h3><?php esc_html_e( 'Change address', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<?php
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'address', __( 'Customers can change the delivery address of an order ("Change address" in My Account)', 'arn-smart-site-utilities-for-elementor' ), $s );
		self::hours_field( 'address_hours', $s );
		self::status_checks( 'address_statuses', $s );
		echo '<p class="description">' . esc_html__( 'The form has WooCommerce\'s address fields. The new address must keep the order\'s taxes and be reached by the order\'s shipping method at the same price (WooCommerce shipping zones); otherwise nothing changes and the customer is asked to contact the store. Orders picked up in the store and orders with more than one shipment have no "Change address".', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		?>
		<h3><?php esc_html_e( 'Cancel order', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<?php
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'cancel', __( 'Customers can cancel an order ("Cancel order" in My Account)', 'arn-smart-site-utilities-for-elementor' ), $s );
		self::hours_field( 'cancel_hours', $s );
		self::status_checks( 'cancel_statuses', $s );
		ARNSMESU_Tool_UI::select(
			self::TOOL,
			'refund',
			__( 'Payment of a paid order', 'arn-smart-site-utilities-for-elementor' ),
			$s,
			array(
				'manual' => __( 'No automatic refund: the order note and the e-mail tell you what to refund', 'arn-smart-site-utilities-for-elementor' ),
				'auto'   => __( 'Refund through the payment method when it supports refunds (otherwise the note and the e-mail)', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		echo '<p class="description">' . esc_html__( 'Unpaid orders (pending payment, on hold) and cash on delivery need no refund. The stock goes back with WooCommerce\'s own cancellation.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'Completed orders and orders with a tracking number of Invoices & Tracking, WooCommerce Shipment Tracking or Advanced Shipment Tracking cannot be changed by the customer. Only logged-in customers change their own orders; guest orders are left out.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'Each change is written to the order notes. A new address is e-mailed to the store with the "Delivery address changed" e-mail (WooCommerce → Settings → Emails; by default to the recipients of the "New order" e-mail). A cancellation is e-mailed with WooCommerce\'s own "Cancelled order" e-mail, which then also says what happened to the payment.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';

		ARNSMESU_Tool_UI::panel_close();
	}

	/** The time limit of a change, in hours. */
	private static function hours_field( $field, $values ) {
		$id = 'arnsmesu-order-edit-' . str_replace( '_', '-', $field );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Time limit (hours after the order)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input id="<?php echo esc_attr( $id ); ?>" type="number" min="0" max="<?php echo esc_attr( self::MAX_HOURS ); ?>" step="1" class="small-text" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, $field ) ); ?>" value="<?php echo esc_attr( $values[ $field ] ); ?>">
			<p class="description"><?php esc_html_e( '0: no time limit.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<?php
	}

	/** Checkboxes of the order statuses a change may happen in. */
	private static function status_checks( $field, $values ) {
		?>
		<div class="arnsmesu-field">
			<label><strong><?php esc_html_e( 'Order statuses that allow it', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
			<div class="arnsmesu-check-grid">
				<?php foreach ( ARNSMESU_Woo_Order_Edit_Rules::status_options() as $status => $name ) : ?>
					<label><input type="checkbox" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, $field ) ); ?>[]" value="<?php echo esc_attr( $status ); ?>" <?php checked( in_array( $status, (array) $values[ $field ], true ) ); ?>> <span><?php echo esc_html( $name ); ?></span></label>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
