<?php
/**
 * Customer Order Changes: the "Delivery address changed" e-mail of WooCommerce.
 *
 * Sent to the store when a customer changes the delivery address of an order
 * in My Account. Listed in WooCommerce → Settings → Emails, where the store
 * owner turns it on or off and changes its recipients (by default those of
 * WooCommerce's "New order" e-mail, else the site's administration address),
 * subject, heading, extra text and format. It is drawn with WooCommerce's own
 * e-mail header, order table and footer (their hooks), in HTML or plain text.
 * On a multilingual site it is written in the site's default language
 * (ARNSMESU_Woo_Email_Language).
 *
 * Loaded only while WooCommerce builds its mailer (ARNSMESU_Woo_Order_Edit::email_classes()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-arnsmesu-woo-email-language.php';

class ARNSMESU_Woo_Order_Edit_Email extends WC_Email {

	use ARNSMESU_Woo_Email_Language;

	/** @var string The address before the change, on one line. */
	public $old_address = '';

	/** @var string The new address, on one line. */
	public $new_address = '';

	/** @var string The shipping method the order took over with the new address; '' when it kept its own. */
	public $method_text = '';

	public function __construct() {
		$this->id             = 'arnsmesu_order_address_changed';
		$this->customer_email = false;
		$this->title          = __( 'Delivery address changed', 'arn-smart-site-utilities-for-elementor' );
		$this->description    = __( 'Sent to the store when a customer changes the delivery address of an order in My Account (Site Utilities → WooCommerce → Customer Order Changes).', 'arn-smart-site-utilities-for-elementor' );
		$this->placeholders   = array(
			'{order_date}'              => '',
			'{order_number}'            => '',
			'{order_billing_full_name}' => '',
		);
		if ( property_exists( $this, 'email_group' ) ) {
			$this->email_group = 'orders';
		}

		parent::__construct();

		$this->recipient = $this->get_option( 'recipient', self::default_recipient() );

		// WooCommerce's e-mail preview gives the e-mail a sample order; this one adds sample addresses.
		add_filter( 'woocommerce_prepare_email_for_preview', array( $this, 'prepare_preview' ) );
	}

	/**
	 * The recipients of WooCommerce's "New order" e-mail as saved, else the
	 * administration e-mail address (read from the setting: the mailer is
	 * still being built here).
	 *
	 * @return string
	 */
	private static function default_recipient() {
		$new_order = get_option( 'woocommerce_new_order_settings', array() );
		return is_array( $new_order ) && ! empty( $new_order['recipient'] ) ? (string) $new_order['recipient'] : (string) get_option( 'admin_email' );
	}

	/**
	 * @param WC_Email $email E-mail about to be previewed.
	 * @return WC_Email
	 */
	public function prepare_preview( $email ) {
		if ( $email !== $this ) {
			return $email;
		}

		$this->old_address = __( 'Sample Street 1, Sample City', 'arn-smart-site-utilities-for-elementor' );
		$this->new_address = __( 'Sample Avenue 2, Sample City', 'arn-smart-site-utilities-for-elementor' );
		$this->method_text = '';

		return $this;
	}

	public function get_default_subject() {
		return __( '[{site_title}]: Order #{order_number}: delivery address changed by the customer', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_default_heading() {
		return __( 'Delivery address changed: #{order_number}', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_default_additional_content() {
		return '';
	}

	/**
	 * Sends the e-mail of a new delivery address, in the site's default language.
	 *
	 * @param WC_Order $order       Order.
	 * @param string   $old_address The address before the change, on one line.
	 * @param string   $new_address The new address, on one line.
	 * @param string   $method_text The shipping method the order took over; '' for none.
	 * @return bool Whether it was sent.
	 */
	public function trigger( $order, $old_address, $new_address, $method_text = '' ) {
		return $this->send_in_language(
			'',
			function () use ( $order, $old_address, $new_address, $method_text ) {
				return $this->deliver( $order, $old_address, $new_address, $method_text );
			}
		);
	}

	/**
	 * @param WC_Order $order       Order.
	 * @param string   $old_address The address before the change, on one line.
	 * @param string   $new_address The new address, on one line.
	 * @param string   $method_text The shipping method the order took over; '' for none.
	 * @return bool Whether it was sent.
	 */
	private function deliver( $order, $old_address, $new_address, $method_text ) {
		$this->setup_locale();

		$this->object      = $order;
		$this->old_address = (string) $old_address;
		$this->new_address = (string) $new_address;
		$this->method_text = (string) $method_text;

		$this->placeholders['{order_date}']              = wc_format_datetime( $order->get_date_created() );
		$this->placeholders['{order_number}']            = $order->get_order_number();
		$this->placeholders['{order_billing_full_name}'] = $order->get_formatted_billing_full_name();

		$sent = false;
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		$this->restore_locale();

		return $sent;
	}

	/**
	 * The lines of the change: who changed which order, the old and the new
	 * address and the shipping method the order took over.
	 *
	 * @return string[]
	 */
	private function lines() {
		$order = $this->object instanceof WC_Order ? $this->object : null;
		$lines = array();

		if ( $order ) {
			/* translators: 1: Customer name, 2: Order number. */
			$lines[] = sprintf( __( '%1$s changed the delivery address of order #%2$s in My Account.', 'arn-smart-site-utilities-for-elementor' ), $order->get_formatted_billing_full_name(), $order->get_order_number() );
		}
		/* translators: %s: Old delivery address. */
		$lines[] = sprintf( __( 'Old address: %s', 'arn-smart-site-utilities-for-elementor' ), $this->old_address );
		/* translators: %s: New delivery address. */
		$lines[] = sprintf( __( 'New address: %s', 'arn-smart-site-utilities-for-elementor' ), $this->new_address );
		if ( '' !== $this->method_text ) {
			$lines[] = $this->method_text;
		}

		return $lines;
	}

	/** The HTML e-mail, with WooCommerce's header, order details and footer. */
	public function get_content_html() {
		$order = $this->object instanceof WC_Order ? $this->object : null;

		ob_start();

		do_action( 'woocommerce_email_header', $this->get_heading(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.

		foreach ( $this->lines() as $line ) {
			echo '<p>' . esc_html( $line ) . '</p>';
		}

		if ( $order ) {
			do_action( 'woocommerce_email_order_details', $order, true, false, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
			do_action( 'woocommerce_email_order_meta', $order, true, false, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
			do_action( 'woocommerce_email_customer_details', $order, true, false, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
		}

		$additional_content = $this->get_additional_content();
		if ( $additional_content ) {
			echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
		}

		do_action( 'woocommerce_email_footer', $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.

		return (string) ob_get_clean();
	}

	/** The plain text e-mail, in the layout of WooCommerce's plain text e-mails. */
	public function get_content_plain() {
		$order = $this->object instanceof WC_Order ? $this->object : null;

		ob_start();

		echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
		echo esc_html( wp_strip_all_tags( $this->get_heading() ) );
		echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

		foreach ( $this->lines() as $line ) {
			echo esc_html( $line ) . "\n\n";
		}

		if ( $order ) {
			echo "----------------------------------------\n\n";
			do_action( 'woocommerce_email_order_details', $order, true, true, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
			echo "\n----------------------------------------\n\n";
			do_action( 'woocommerce_email_order_meta', $order, true, true, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
			do_action( 'woocommerce_email_customer_details', $order, true, true, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
			echo "\n----------------------------------------\n\n";
		}

		$additional_content = $this->get_additional_content();
		if ( $additional_content ) {
			echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
			echo "\n\n----------------------------------------\n\n";
		}

		echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email filter.

		return (string) ob_get_clean();
	}

	/** WooCommerce's fields of an e-mail to the store, with its recipients after the switch. */
	public function init_form_fields() {
		parent::init_form_fields();

		$recipient = array(
			'recipient' => array(
				'title'       => __( 'Recipient(s)', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => 'text',
				/* translators: %s: Default recipients. */
				'description' => sprintf( __( 'Enter recipients (comma separated) for this email. Defaults to %s.', 'arn-smart-site-utilities-for-elementor' ), '<code>' . esc_html( self::default_recipient() ) . '</code>' ),
				'placeholder' => '',
				'default'     => '',
				'desc_tip'    => true,
			),
		);

		$position          = array_search( 'enabled', array_keys( $this->form_fields ), true );
		$position          = false === $position ? 0 : $position + 1;
		$this->form_fields = array_slice( $this->form_fields, 0, $position, true ) + $recipient + array_slice( $this->form_fields, $position, null, true );
	}
}
