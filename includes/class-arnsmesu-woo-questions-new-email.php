<?php
/**
 * Product Questions: the "New product question" e-mail of WooCommerce.
 *
 * Sent once to the store when a customer's question is stored as waiting for
 * an answer (ARNSMESU_Woo_Questions_Front::process()); questions that go to
 * spam, are sent again or are refused send nothing. Listed in WooCommerce →
 * Settings → Emails, where the store owner turns it on or off and changes its
 * recipients (by default those of WooCommerce's "New order" e-mail, else the
 * site's administration address), subject, heading, extra text and format. It
 * is drawn with WooCommerce's own e-mail header and footer (their hooks), in
 * HTML or plain text: the product with its link, the question, the asker's
 * name and e-mail address (for the store only) and the link to the product's
 * waiting questions in Products → Questions. On a multilingual site it is
 * written in the site's default language (ARNSMESU_Woo_Email_Language).
 *
 * Loaded only while WooCommerce builds its mailer (ARNSMESU_Woo_Questions::email_classes()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-arnsmesu-woo-email-language.php';

class ARNSMESU_Woo_Questions_New_Email extends WC_Email {

	use ARNSMESU_Woo_Email_Language;

	/** @var object|null The new question (a row of the questions table). */
	public $question = null;

	public function __construct() {
		$this->id             = 'arnsmesu_new_question';
		$this->customer_email = false;
		$this->title          = __( 'New product question', 'arn-smart-site-utilities-for-elementor' );
		$this->description    = __( 'Sent to the store when a customer asks a question about a product (Site Utilities → WooCommerce → Product Questions). Questions that go to spam send nothing.', 'arn-smart-site-utilities-for-elementor' );
		$this->placeholders   = array(
			'{product_name}' => '',
		);

		parent::__construct();

		$this->recipient = $this->get_option( 'recipient', self::default_recipient() );

		// WooCommerce's e-mail preview gives every e-mail a sample order; this one shows a sample question.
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

		$product = new WC_Product_Simple();
		$product->set_name( __( 'Sample product', 'arn-smart-site-utilities-for-elementor' ) );

		$this->object                         = $product;
		$this->question                       = (object) array(
			'question'     => __( 'Is it good for espresso?', 'arn-smart-site-utilities-for-elementor' ),
			'author_name'  => __( 'Sample customer', 'arn-smart-site-utilities-for-elementor' ),
			'author_email' => 'customer@example.com',
		);
		$this->placeholders['{product_name}'] = $product->get_name();

		return $this;
	}

	public function get_default_subject() {
		return __( '[{site_title}]: New question about {product_name}', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_default_heading() {
		return __( 'New product question', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_default_additional_content() {
		return '';
	}

	/**
	 * Sends the e-mail of a new question to the store, in the site's default language.
	 *
	 * @param object     $question The question.
	 * @param WC_Product $product  Its product.
	 * @return bool Whether it was sent.
	 */
	public function trigger( $question, $product ) {
		return $this->send_in_language(
			'',
			function () use ( $question, $product ) {
				return $this->deliver( $question, $product );
			}
		);
	}

	/**
	 * @param object     $question The question.
	 * @param WC_Product $product  Its product.
	 * @return bool Whether it was sent.
	 */
	private function deliver( $question, $product ) {
		$this->setup_locale();

		$this->object                         = $product;
		$this->question                       = $question;
		$this->placeholders['{product_name}'] = wp_strip_all_tags( $product->get_name() );

		$sent = false;
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		$this->restore_locale();

		return $sent;
	}

	/** @return string Address of the product's waiting questions in Products → Questions. */
	private function answer_url() {
		ARNSMESU_Woo_Questions::load( 'admin' );
		return ARNSMESU_Woo_Questions_Admin::page_url(
			array(
				'status'  => ARNSMESU_Woo_Questions_Store::WAITING,
				'product' => $this->object instanceof WC_Product ? $this->object->get_id() : 0,
			)
		);
	}

	/** The HTML e-mail, with WooCommerce's header and footer. */
	public function get_content_html() {
		$product  = $this->object instanceof WC_Product ? $this->object : null;
		$question = $this->question;

		ob_start();

		do_action( 'woocommerce_email_header', $this->get_heading(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.

		if ( $product && $question ) {
			/* translators: %s: Product name with its link. */
			echo '<p>' . sprintf( esc_html__( 'A customer asked a question about %s:', 'arn-smart-site-utilities-for-elementor' ), '<a href="' . esc_url( $product->get_permalink() ) . '">' . esc_html( $product->get_name() ) . '</a>' ) . '</p>';
			echo '<blockquote>' . wp_kses_post( wpautop( esc_html( $question->question ) ) ) . '</blockquote>';
			/* translators: 1: Customer's name, 2: Customer's e-mail address. */
			echo '<p>' . sprintf( esc_html__( 'Asked by %1$s (%2$s). The email address is not published.', 'arn-smart-site-utilities-for-elementor' ), esc_html( $question->author_name ), '<a href="mailto:' . esc_attr( $question->author_email ) . '">' . esc_html( $question->author_email ) . '</a>' ) . '</p>';
			echo '<p><a href="' . esc_url( $this->answer_url() ) . '">' . esc_html__( 'Answer it in Products → Questions', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
			echo '<p>' . esc_html__( 'The question shows on the product page once you publish an answer, and the answer is emailed to the customer.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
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
		$product  = $this->object instanceof WC_Product ? $this->object : null;
		$question = $this->question;

		ob_start();

		echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
		echo esc_html( wp_strip_all_tags( $this->get_heading() ) );
		echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

		if ( $product && $question ) {
			/* translators: %s: Product name. */
			echo esc_html( sprintf( __( 'A customer asked a question about %s:', 'arn-smart-site-utilities-for-elementor' ), wp_strip_all_tags( $product->get_name() ) ) ) . "\n";
			echo esc_url( $product->get_permalink() ) . "\n\n";
			echo esc_html( $question->question ) . "\n\n";
			/* translators: 1: Customer's name, 2: Customer's e-mail address. */
			echo esc_html( sprintf( __( 'Asked by %1$s (%2$s). The email address is not published.', 'arn-smart-site-utilities-for-elementor' ), $question->author_name, $question->author_email ) ) . "\n\n";
			echo esc_html__( 'Answer it in Products → Questions', 'arn-smart-site-utilities-for-elementor' ) . ': ' . esc_url( $this->answer_url() ) . "\n\n";
			echo esc_html__( 'The question shows on the product page once you publish an answer, and the answer is emailed to the customer.', 'arn-smart-site-utilities-for-elementor' ) . "\n\n";
		}

		echo "----------------------------------------\n\n";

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
