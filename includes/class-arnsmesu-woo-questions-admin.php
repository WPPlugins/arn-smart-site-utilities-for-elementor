<?php
/**
 * Product Questions in wp-admin: Products → Questions, its actions and the
 * WordPress personal data tools for the askers' addresses.
 *
 * The screen (ARNSMESU_Woo_Questions_List) has the views All (waiting and
 * answered), Waiting, Answered, Spam and Trash with their counts; the menu shows
 * the number of waiting questions. Each waiting or answered question has an
 * answer field with "Publish answer" ("Update answer" once answered), "Spam" and
 * "Trash"; spam and trashed ones have "Not spam" / "Restore" and "Delete
 * permanently", and their views "Empty Spam" / "Empty Trash". Every action
 * (admin-post.php?action=arnsmesu_question) checks the capability, then its nonce.
 *
 * Publishing the first answer e-mails it to the asker once through WooCommerce
 * (ARNSMESU_Woo_Questions_Email); the question is marked first, so a second
 * request never sends it again, and a later change of the answer sends nothing.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Questions_Admin {

	const PAGE       = 'arnsmesu-questions';
	const CAPABILITY = 'manage_woocommerce';
	const ACTION     = 'arnsmesu_question';

	/** Nonce action of "Empty Spam" and "Empty Trash"; one question's actions use NONCE_PREFIX . its ID. */
	const EMPTY_NONCE  = 'arnsmesu_question_empty';
	const NONCE_PREFIX = 'arnsmesu_question_';

	/** @var string Hook suffix of the questions page (add_page()). */
	private static $page_hook = '';

	/** Requests of the personal data tools run through admin-ajax. */
	public static function init_privacy() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/** wp-admin pages (not admin-ajax). */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
	}

	/* Page --------------------------------------------------------------------- */

	public static function add_page() {
		$waiting = ARNSMESU_Woo_Questions_Store::counts()[ ARNSMESU_Woo_Questions_Store::WAITING ];
		$title   = __( 'Questions', 'arn-smart-site-utilities-for-elementor' );
		if ( $waiting > 0 ) {
			$title .= ' <span class="awaiting-mod count-' . absint( $waiting ) . '"><span class="pending-count">' . esc_html( number_format_i18n( $waiting ) ) . '</span></span>';
		}

		self::$page_hook = (string) add_submenu_page(
			'edit.php?post_type=product',
			__( 'Questions', 'arn-smart-site-utilities-for-elementor' ),
			$title,
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * The stylesheet of the questions page, on that page only.
	 *
	 * @param string $hook Hook suffix of the current admin page.
	 */
	public static function assets( $hook ) {
		if ( '' === self::$page_hook || self::$page_hook !== $hook ) {
			return;
		}
		wp_enqueue_style( 'arnsmesu-woo-questions-admin', ARNSMESU_URL . 'assets/css/woo-questions-admin.css', array(), ARNSMESU_VERSION );
	}

	/**
	 * Address of the questions page.
	 *
	 * @param array $args Query arguments (status, product, done).
	 * @return string
	 */
	public static function page_url( array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => 'product',
					'page'      => self::PAGE,
				),
				array_filter( $args )
			),
			admin_url( 'edit.php' )
		);
	}

	/** @return string[] Views of the page: '' (All) and the statuses. */
	public static function views() {
		return array( '', ARNSMESU_Woo_Questions_Store::WAITING, ARNSMESU_Woo_Questions_Store::ANSWERED, ARNSMESU_Woo_Questions_Store::SPAM, ARNSMESU_Woo_Questions_Store::TRASH );
	}

	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to see this page.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}

		ARNSMESU_Woo_Questions::load( 'list' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view, filter and the message of a finished action.
		$view       = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$product_id = isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0;
		$done       = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$view = in_array( $view, self::views(), true ) ? $view : '';

		$table = new ARNSMESU_Woo_Questions_List( $view, $product_id );
		$table->prepare_items();
		$message = self::done_message( $done );
		?>
		<div class="wrap arnsmesu-questions-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Questions', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
			<hr class="wp-header-end">
			<?php if ( '' !== $message ) : ?>
				<div class="notice notice-<?php echo 'error' === $done ? 'error' : 'success'; ?> is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'A question shows on its product page once you publish an answer; the first answer is emailed to the asker.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php if ( $product_id ) : ?>
				<p><a href="<?php echo esc_url( self::page_url( array( 'status' => $view ) ) ); ?>"><?php esc_html_e( '← All products', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
			<?php endif; ?>
			<?php $table->views(); ?>
			<?php $table->display(); ?>
		</div>
		<?php
	}

	/**
	 * Message of a finished action.
	 *
	 * @param string $done Code of the action.
	 * @return string
	 */
	private static function done_message( $done ) {
		$messages = array(
			'published' => __( 'The answer is published.', 'arn-smart-site-utilities-for-elementor' ),
			'emailed'   => __( 'The answer is published and emailed to the asker.', 'arn-smart-site-utilities-for-elementor' ),
			'updated'   => __( 'The answer is updated.', 'arn-smart-site-utilities-for-elementor' ),
			'spammed'   => __( 'The question is marked as spam.', 'arn-smart-site-utilities-for-elementor' ),
			'trashed'   => __( 'The question is in the trash.', 'arn-smart-site-utilities-for-elementor' ),
			'restored'  => __( 'The question is restored.', 'arn-smart-site-utilities-for-elementor' ),
			'deleted'   => __( 'The question is deleted.', 'arn-smart-site-utilities-for-elementor' ),
			'emptied'   => __( 'The questions are deleted.', 'arn-smart-site-utilities-for-elementor' ),
			'empty'     => __( 'Write an answer before you publish it.', 'arn-smart-site-utilities-for-elementor' ),
			'error'     => __( 'The question could not be changed. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $messages[ $done ] ) ? $messages[ $done ] : '';
	}

	/* Actions ------------------------------------------------------------------- */

	/**
	 * admin-post.php?action=arnsmesu_question: publish (or update) an answer, spam,
	 * unspam, trash, restore, delete one question; empty_spam, empty_trash. The
	 * capability, then the nonce; back to the questions page with a message.
	 */
	public static function handle_action() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change questions.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- check_admin_referer() follows for the chosen action.
		// Compared as sent: "DELETE" is no action (sanitize_key() would make it "delete").
		$do = isset( $_REQUEST['do'] ) && is_string( $_REQUEST['do'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['do'] ) ) : '';
		$do = in_array( $do, array( 'empty_spam', 'empty_trash', 'publish', 'spam', 'trash', 'unspam', 'restore', 'delete' ), true ) ? $do : '';
		$id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing

		if ( in_array( $do, array( 'empty_spam', 'empty_trash' ), true ) ) {
			check_admin_referer( self::EMPTY_NONCE );
			$status = 'empty_spam' === $do ? ARNSMESU_Woo_Questions_Store::SPAM : ARNSMESU_Woo_Questions_Store::TRASH;
			ARNSMESU_Woo_Questions_Store::empty_status( $status );
			self::back( 'emptied', $status );
		}

		check_admin_referer( self::NONCE_PREFIX . $id );

		$row = ARNSMESU_Woo_Questions_Store::get( $id );
		if ( ! $row ) {
			self::back( 'error', '' );
		}

		switch ( $do ) {
			case 'publish':
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified above; ARNSMESU_Admin::clean_text() is sanitize_textarea_field() that keeps "%50".
				$answer = isset( $_POST['answer'] ) ? trim( ARNSMESU_Admin::clean_text( wp_unslash( $_POST['answer'] ), true ) ) : '';
				if ( '' === $answer ) {
					self::back( 'empty', '' );
				}
				$first = ARNSMESU_Woo_Questions_Store::ANSWERED !== $row->status;
				if ( ! ARNSMESU_Woo_Questions_Store::answer( $row, $answer, get_current_user_id() ) ) {
					self::back( 'error', '' );
				}
				// Only the first answer is e-mailed: an answer published while the e-mail was off is not
				// sent later by "Update answer" once the e-mail is turned on.
				$emailed = $first && self::email_answer( $id );
				self::back( $emailed ? 'emailed' : ( $first ? 'published' : 'updated' ), '' );
				break;
			case 'spam':
				$changed = ARNSMESU_Woo_Questions_Store::set_status( $row, ARNSMESU_Woo_Questions_Store::SPAM );
				self::back( $changed ? 'spammed' : 'error', '' );
				break;
			case 'trash':
				$changed = ARNSMESU_Woo_Questions_Store::set_status( $row, ARNSMESU_Woo_Questions_Store::TRASH );
				self::back( $changed ? 'trashed' : 'error', '' );
				break;
			case 'unspam':
			case 'restore':
				// Back where it was: answered when it has an answer, waiting otherwise.
				$status  = '' !== (string) $row->answer ? ARNSMESU_Woo_Questions_Store::ANSWERED : ARNSMESU_Woo_Questions_Store::WAITING;
				$changed = ARNSMESU_Woo_Questions_Store::set_status( $row, $status );
				self::back( $changed ? 'restored' : 'error', $row->status );
				break;
			case 'delete':
				// Deleting for good is offered only in Spam and Trash; one question's nonce covers all its actions.
				if ( ! in_array( $row->status, array( ARNSMESU_Woo_Questions_Store::SPAM, ARNSMESU_Woo_Questions_Store::TRASH ), true ) ) {
					self::back( 'error', '' );
				}
				ARNSMESU_Woo_Questions_Store::delete( $row );
				self::back( 'deleted', $row->status );
				break;
			default:
				self::back( 'error', '' );
		}
	}

	/**
	 * E-mails the answer of a question to the asker once, while the e-mail is on.
	 *
	 * @param int $id Question ID.
	 * @return bool Whether it was sent now.
	 */
	private static function email_answer( $id ) {
		$email = ARNSMESU_Woo_Questions::email();
		$row   = ARNSMESU_Woo_Questions_Store::get( $id );
		if ( ! $email || ! $email->is_enabled() || ! $row || '' === (string) $row->author_email || null !== $row->notified_gmt ) {
			return false;
		}
		$product = wc_get_product( (int) $row->product_id );
		if ( ! $product instanceof WC_Product || ! ARNSMESU_Woo_Questions_Store::claim_notice( $id ) ) {
			return false;
		}
		return $email->trigger( $row, $product );
	}

	/**
	 * Back to the questions page with the message of an action.
	 *
	 * @param string $done Code of the message.
	 * @param string $view View to show.
	 */
	private static function back( $done, $view ) {
		wp_safe_redirect(
			self::page_url(
				array(
					'status' => $view,
					'done'   => $done,
				)
			)
		);
		exit;
	}

	/* Personal data ------------------------------------------------------------------- */

	public static function register_exporter( $exporters ) {
		$exporters['arn-smart-site-utilities-questions'] = array(
			'exporter_friendly_name' => __( 'Product questions (ARN Smart Site Utilities)', 'arn-smart-site-utilities-for-elementor' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['arn-smart-site-utilities-questions'] = array(
			'eraser_friendly_name' => __( 'Product questions (ARN Smart Site Utilities)', 'arn-smart-site-utilities-for-elementor' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/**
	 * @param string $email E-mail address.
	 * @param int    $page  Page of the export (one page holds every question).
	 * @return array
	 */
	public static function export_personal_data( $email, $page = 1 ) {
		$statuses = array(
			ARNSMESU_Woo_Questions_Store::WAITING  => __( 'Waiting for an answer', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Woo_Questions_Store::ANSWERED => __( 'Answered', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Woo_Questions_Store::SPAM     => __( 'Spam', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Woo_Questions_Store::TRASH    => __( 'Trash', 'arn-smart-site-utilities-for-elementor' ),
		);
		$items    = array();

		foreach ( ARNSMESU_Woo_Questions_Store::rows_for_email( $email ) as $row ) {
			$product = wc_get_product( (int) $row->product_id );
			$data    = array(
				array(
					'name'  => __( 'Product', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $product instanceof WC_Product ? wp_strip_all_tags( $product->get_name() ) : '#' . (int) $row->product_id,
				),
				array(
					'name'  => __( 'Question', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $row->question,
				),
				array(
					'name'  => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $row->author_name,
				),
				array(
					'name'  => __( 'Email address', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $row->author_email,
				),
				array(
					'name'  => __( 'Asked on', 'arn-smart-site-utilities-for-elementor' ),
					'value' => wp_date( 'Y-m-d H:i', strtotime( $row->created_gmt . ' UTC' ) ),
				),
				array(
					'name'  => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
					'value' => isset( $statuses[ $row->status ] ) ? $statuses[ $row->status ] : $row->status,
				),
			);
			if ( null !== $row->answer && '' !== (string) $row->answer ) {
				$data[] = array(
					'name'  => __( 'Answer', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $row->answer,
				);
			}

			$items[] = array(
				'group_id'    => 'arnsmesu-questions',
				'group_label' => __( 'Product questions', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-question-' . (int) $row->id,
				'data'        => $data,
			);
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * @param string $email E-mail address.
	 * @param int    $page  Page of the erasure (one page handles every question).
	 * @return array
	 */
	public static function erase_personal_data( $email, $page = 1 ) {
		$changed = ARNSMESU_Woo_Questions_Store::erase_email( $email );

		return array(
			'items_removed'  => $changed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/** Suggested text for the site's privacy policy (Settings → Privacy). */
	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'ARN Smart Site Utilities: product questions', 'arn-smart-site-utilities-for-elementor' ),
			wp_kses_post(
				wpautop(
					__( 'When you ask a question about a product, we keep your question, your name, your email address and the date. Your question and your name are shown on the product page once the store answers it; your email address is never shown and is used only to send you the answer once. When your personal data is erased, answered questions stay on the product without your name and email address, and the others are deleted.', 'arn-smart-site-utilities-for-elementor' )
				)
			)
		);
	}
}
