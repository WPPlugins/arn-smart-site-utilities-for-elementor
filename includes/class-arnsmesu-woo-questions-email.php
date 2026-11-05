<?php
/**
 * Product Questions: the "Question answered" e-mail of WooCommerce.
 *
 * Sent once to the asker when the store publishes the first answer of a
 * question (ARNSMESU_Woo_Questions_Admin::handle_action()). Listed in
 * WooCommerce → Settings → Emails, where the store owner turns it on or off and
 * changes its subject, heading, extra text and format. It is drawn with
 * WooCommerce's own e-mail header and footer (their hooks), in HTML or plain
 * text: the question, the answer and a link to the product's questions. On a
 * multilingual site it is written in the language the question was asked in
 * (ARNSMESU_Woo_Email_Language).
 *
 * Loaded only while WooCommerce builds its mailer (ARNSMESU_Woo_Questions::email_classes()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-arnsmesu-woo-email-language.php';

class ARNSMESU_Woo_Questions_Email extends WC_Email {

	use ARNSMESU_Woo_Email_Language;

	/** @var object|null The answered question (a row of the questions table). */
	public $question = null;

	public function __construct() {
		$this->id             = 'arnsmesu_question_answered';
		$this->customer_email = true;
		$this->title          = __( 'Question answered', 'arn-smart-site-utilities-for-elementor' );
		$this->description    = __( 'Sent once to a customer who asked a question about a product, when the store publishes the first answer (Site Utilities → WooCommerce → Product Questions).', 'arn-smart-site-utilities-for-elementor' );
		$this->placeholders   = array(
			'{product_name}' => '',
		);

		parent::__construct();

		// WooCommerce's e-mail preview gives every e-mail a sample order; this one shows a sample question.
		add_filter( 'woocommerce_prepare_email_for_preview', array( $this, 'prepare_preview' ) );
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
			'question'    => __( 'Is it good for espresso?', 'arn-smart-site-utilities-for-elementor' ),
			'answer'      => __( 'Yes. We suggest a fine grind.', 'arn-smart-site-utilities-for-elementor' ),
			'author_name' => __( 'Sample customer', 'arn-smart-site-utilities-for-elementor' ),
		);
		$this->placeholders['{product_name}'] = $product->get_name();

		return $this;
	}

	public function get_default_subject() {
		return __( 'Your question about {product_name} was answered', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_default_heading() {
		return __( 'Your question was answered', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_default_additional_content() {
		return '';
	}

	/**
	 * Sends the answer of a question to its asker, in the question's language.
	 *
	 * @param object     $question The answered question.
	 * @param WC_Product $product  Its product.
	 * @return bool Whether it was sent.
	 */
	public function trigger( $question, $product ) {
		return $this->send_in_language(
			isset( $question->lang ) ? (string) $question->lang : '',
			function () use ( $question, $product ) {
				return $this->deliver( $question, $product );
			}
		);
	}

	/**
	 * @param object     $question The answered question.
	 * @param WC_Product $product  Its product.
	 * @return bool Whether it was sent.
	 */
	private function deliver( $question, $product ) {
		$this->setup_locale();

		$this->object                         = $product;
		$this->question                       = $question;
		$this->recipient                      = (string) $question->author_email;
		$this->placeholders['{product_name}'] = wp_strip_all_tags( $product->get_name() );

		$sent = false;
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		$this->restore_locale();

		return $sent;
	}

	/** @return string Address of the product's questions. */
	private function questions_url() {
		return $this->object instanceof WC_Product && $this->object->get_id() ? $this->object->get_permalink() . '#tab-arnsmesu_questions' : home_url( '/' );
	}

	/** The HTML e-mail, with WooCommerce's header and footer. */
	public function get_content_html() {
		$question = $this->question;

		ob_start();

		do_action( 'woocommerce_email_header', $this->get_heading(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.

		if ( $question ) {
			if ( '' !== (string) $question->author_name ) {
				/* translators: %s: Customer's name. */
				echo '<p>' . esc_html( sprintf( __( 'Hi %s,', 'arn-smart-site-utilities-for-elementor' ), $question->author_name ) ) . '</p>';
			}
			/* translators: %s: Product name. */
			echo '<p>' . esc_html( sprintf( __( 'You asked about %s:', 'arn-smart-site-utilities-for-elementor' ), $this->placeholders['{product_name}'] ) ) . '</p>';
			echo '<blockquote>' . wp_kses_post( wpautop( esc_html( $question->question ) ) ) . '</blockquote>';
			echo '<p><strong>' . esc_html__( 'Our answer:', 'arn-smart-site-utilities-for-elementor' ) . '</strong></p>';
			echo wp_kses_post( wpautop( esc_html( $question->answer ) ) );
			echo '<p><a href="' . esc_url( $this->questions_url() ) . '">' . esc_html__( 'See the product and its questions', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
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
		$question = $this->question;

		ob_start();

		echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
		echo esc_html( wp_strip_all_tags( $this->get_heading() ) );
		echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

		if ( $question ) {
			if ( '' !== (string) $question->author_name ) {
				/* translators: %s: Customer's name. */
				echo esc_html( sprintf( __( 'Hi %s,', 'arn-smart-site-utilities-for-elementor' ), $question->author_name ) ) . "\n\n";
			}
			/* translators: %s: Product name. */
			echo esc_html( sprintf( __( 'You asked about %s:', 'arn-smart-site-utilities-for-elementor' ), $this->placeholders['{product_name}'] ) ) . "\n\n";
			echo esc_html( $question->question ) . "\n\n";
			echo esc_html__( 'Our answer:', 'arn-smart-site-utilities-for-elementor' ) . "\n";
			echo esc_html( $question->answer ) . "\n\n";
			echo esc_html__( 'See the product and its questions', 'arn-smart-site-utilities-for-elementor' ) . ': ' . esc_url( $this->questions_url() ) . "\n\n";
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
}
