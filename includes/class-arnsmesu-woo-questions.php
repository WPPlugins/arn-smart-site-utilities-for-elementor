<?php
/**
 * Product Questions (VDX-F-043): customers ask about a product on its page,
 * the store answers in wp-admin, the answered questions show in a
 * "Questions (N)" tab of the product and the asker gets the answer by e-mail.
 *
 * - Product page: a tab among WooCommerce's product tabs
 *   (woocommerce_product_tabs) with the answered questions and the "Ask a
 *   question" form. A question shows only once the store answers it. Unwanted
 *   questions are kept out by a hidden bot field, the signed time the form was
 *   shown, a limit per network address, and spam for questions with a link or a
 *   word of WordPress's disallowed comment keys.
 * - wp-admin: Products → Questions (All / Waiting / Answered / Spam / Trash),
 *   an answer field on each question, Spam, Trash, Restore, Delete permanently.
 * - The first published answer is e-mailed once to the asker through
 *   WooCommerce ("Question answered", WooCommerce → Settings → Emails); a new
 *   question that waits for an answer is e-mailed once to the store ("New
 *   product question"; spam is not).
 *
 * The questions live in their own table {prefix}arnvx_questions, never in the
 * comments, so WooCommerce's review counts, ratings and review lists,
 * WordPress's Comments screen, comment counts and feeds never see them. The
 * table and its version (arnvx_questions_db) are the same in ARN Smart Vendix,
 * so the questions stay when a store moves on to it; Vendix keeps the module's
 * settings under the same key and in the same form.
 *
 * Settings key "woo_questions" (Site Utilities → WooCommerce → Product
 * Questions), off by default. sanitize_settings() stores "_active" while the
 * switch is on or questions are stored (their screen and the personal data
 * tools keep working). init() starts nothing without "_active", without
 * WooCommerce, or while ARN Smart Vendix runs the WooCommerce tools
 * (ARNSMESU_Pro_Handover, "woocommerce"); it loads the parts the request needs
 * (PARTS): the table, the product page while the switch is on, wp-admin, and
 * the e-mail while WooCommerce builds its mailer.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Questions {

	const TOOL = 'woo_questions';

	/** Main file of ARN Smart Vendix, which keeps using the same table while it is installed. */
	const VENDIX_FILE = 'arn-vendix/arn-vendix.php';

	/** Files of the module parts, by part. */
	const PARTS = array(
		'store'     => 'class-arnsmesu-woo-questions-store.php',
		'front'     => 'class-arnsmesu-woo-questions-front.php',
		'admin'     => 'class-arnsmesu-woo-questions-admin.php',
		'list'      => 'class-arnsmesu-woo-questions-list.php',
		'email'     => 'class-arnsmesu-woo-questions-email.php',
		'new_email' => 'class-arnsmesu-woo-questions-new-email.php',
	);

	/** WooCommerce's keys of the "Question answered" and "New product question" e-mails (WC_Emails::get_emails()). */
	const EMAIL_KEY     = 'ARNSMESU_Woo_Questions_Email';
	const NEW_EMAIL_KEY = 'ARNSMESU_Woo_Questions_New_Email';

	public static function default_settings() {
		return array(
			'enabled' => 0,
			'_active' => 0,
		);
	}

	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		self::load( 'store' );

		$clean = array(
			'enabled' => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
		);
		// The same "_active" as ARN Smart Vendix keeps, so the settings move on to it as they are.
		$clean['_active'] = $clean['enabled'] || ARNSMESU_Woo_Questions_Store::has_data() ? 1 : 0;

		return $clean;
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	/** Whether the product pages show the questions and take new ones. */
	public static function enabled() {
		$settings = self::settings();
		return ! empty( $settings['enabled'] );
	}

	/** @param string $part Key of PARTS. */
	public static function load( $part ) {
		require_once __DIR__ . '/' . self::PARTS[ $part ];
	}

	/** Starts the module while it is active, WooCommerce is active and ARN Smart Vendix does not run the WooCommerce tools. */
	public static function init() {
		if ( ! class_exists( 'WooCommerce', false ) || ARNSMESU_Pro_Handover::handles( 'woocommerce' ) ) {
			return;
		}

		$settings = self::settings();
		if ( empty( $settings['_active'] ) ) {
			return;
		}

		self::load( 'store' );

		// Answers are e-mailed from wp-admin; WooCommerce → Settings → Emails lists the e-mail.
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'email_classes' ) );
		add_action( 'deleted_post', array( __CLASS__, 'deleted_post' ), 10, 2 );

		if ( is_admin() ) {
			self::load( 'admin' );
			ARNSMESU_Woo_Questions_Admin::init_privacy();
			if ( ! wp_doing_ajax() ) {
				add_action( 'admin_init', array( 'ARNSMESU_Woo_Questions_Store', 'admin_upgrade' ) );
				ARNSMESU_Woo_Questions_Admin::init();
			}
			return;
		}

		if ( ! empty( $settings['enabled'] ) ) {
			self::load( 'front' );
			ARNSMESU_Woo_Questions_Front::init();
		}
	}

	/**
	 * A product was deleted for good: its questions go with it.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function deleted_post( $post_id, $post = null ) {
		if ( $post instanceof WP_Post && 'product' === $post->post_type ) {
			ARNSMESU_Woo_Questions_Store::delete_product( (int) $post_id );
		}
	}

	/**
	 * woocommerce_email_classes: the "Question answered" e-mail to the asker and
	 * the "New product question" e-mail to the store, loaded while WooCommerce
	 * builds its mailer.
	 *
	 * @param WC_Email[] $emails WooCommerce's e-mails.
	 * @return WC_Email[]
	 */
	public static function email_classes( $emails ) {
		self::load( 'email' );
		self::load( 'new_email' );
		$emails[ self::EMAIL_KEY ]     = new ARNSMESU_Woo_Questions_Email();
		$emails[ self::NEW_EMAIL_KEY ] = new ARNSMESU_Woo_Questions_New_Email();
		return $emails;
	}

	/** @return ARNSMESU_Woo_Questions_Email|null */
	public static function email() {
		$emails = WC()->mailer()->get_emails();
		return isset( $emails[ self::EMAIL_KEY ] ) ? $emails[ self::EMAIL_KEY ] : null;
	}

	/** @return ARNSMESU_Woo_Questions_New_Email|null */
	public static function new_question_email() {
		$emails = WC()->mailer()->get_emails();
		return isset( $emails[ self::NEW_EMAIL_KEY ] ) ? $emails[ self::NEW_EMAIL_KEY ] : null;
	}

	/**
	 * Uninstall: the short-lived limits of the form always; with the full
	 * cleanup the questions table, its version and the settings of the e-mail,
	 * unless ARN Smart Vendix is installed: it keeps using the same table.
	 *
	 * @param bool $delete_all_data Whether the administrator chose the full cleanup.
	 */
	public static function uninstall( $delete_all_data ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall removes the plugin's own transients and table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_arnsmesu_qa_rate_' ) . '%', $wpdb->esc_like( '_transient_timeout_arnsmesu_qa_rate_' ) . '%' ) );

		if ( ! $delete_all_data || is_file( WP_PLUGIN_DIR . '/' . self::VENDIX_FILE ) ) {
			return;
		}

		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'arnvx_questions' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		foreach ( array( 'arnvx_questions_db', 'arnvx_questions_lock', 'woocommerce_arnsmesu_question_answered_settings', 'woocommerce_arnsmesu_new_question_settings' ) as $option ) {
			delete_option( $option );
		}
	}

	/* Settings panel ------------------------------------------------------------- */

	public static function render_panel() {
		$s = self::settings();

		ARNSMESU_Tool_UI::panel_open( 'woocommerce-questions', __( 'Product Questions', 'arn-smart-site-utilities-for-elementor' ), __( 'Customers ask about a product on its page; you answer in Products → Questions and the answer shows in a "Questions" tab of the product.', 'arn-smart-site-utilities-for-elementor' ) );

		if ( ! class_exists( 'WooCommerce', false ) ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'WooCommerce is not active: these features stay off until it is.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		}

		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Show the "Questions" tab on product pages and take questions', 'arn-smart-site-utilities-for-elementor' ), $s );
		echo '<p class="description">' . esc_html__( 'The tab joins WooCommerce\'s product tabs. A question shows only after you answer it. The asker\'s email address is never published; the first answer you publish is emailed to them once ("Question answered" in WooCommerce → Settings → Emails).', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Unwanted questions are kept out by a hidden field for bots, a short wait before the form can be sent and a limit per visitor; questions with a link or a word of Settings → Discussion → Disallowed Comment Keys go to Spam.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Questions are not comments: they do not change the review count, the rating or the Comments screen. Askers\' questions are included in Tools → Export Personal Data; Erase Personal Data removes their name and address from answered questions and deletes the others. Deleting this plugin keeps the questions unless you chose to delete all of its data and ARN Smart Vendix, which uses them too, is not installed.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';

		if ( class_exists( 'WooCommerce', false ) && class_exists( 'ARNSMESU_Woo_Questions_Store', false ) && ARNSMESU_Woo_Questions_Store::ready() ) {
			$counts = ARNSMESU_Woo_Questions_Store::counts();
			echo '<div class="arnsmesu-notice"><p>';
			printf(
				/* translators: %s: Number of questions waiting for an answer. */
				esc_html( _n( '%s question is waiting for an answer.', '%s questions are waiting for an answer.', $counts[ ARNSMESU_Woo_Questions_Store::WAITING ], 'arn-smart-site-utilities-for-elementor' ) ),
				esc_html( number_format_i18n( $counts[ ARNSMESU_Woo_Questions_Store::WAITING ] ) )
			);
			echo ' <a href="' . esc_url( admin_url( 'edit.php?post_type=product&page=arnsmesu-questions' ) ) . '">' . esc_html__( 'Open Products → Questions', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
			echo '</p></div>';
		}

		ARNSMESU_Tool_UI::panel_close();
	}
}
