<?php
/**
 * Product Questions: the list of Products → Questions (a WP_List_Table).
 *
 * Views All (waiting and answered), Waiting, Answered, Spam and Trash (shown
 * while it holds questions) with their counts. Columns: the question with its
 * asker, address and date (and the row actions of spam and trashed questions),
 * the product, and the answer with its own form: the answer field, "Publish
 * answer" ("Update answer" once answered), "Spam" and "Trash".
 * The table has no bulk actions and is not inside a form, so each row's form
 * stands on its own; "Empty Spam" and "Empty Trash" have theirs above the list.
 *
 * Loaded only by ARNSMESU_Woo_Questions_Admin::render_page().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table', false ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class ARNSMESU_Woo_Questions_List extends WP_List_Table {

	const PER_PAGE = 20;

	/** @var string '' (All) or a status. */
	private $view;

	/** @var int Only this product; 0 for all. */
	private $product_id;

	/**
	 * @param string $view       '' (All) or a status.
	 * @param int    $product_id Only this product; 0 for all.
	 */
	public function __construct( $view, $product_id ) {
		$this->view       = $view;
		$this->product_id = (int) $product_id;
		parent::__construct(
			array(
				'singular' => 'arnsmesu-question',
				'plural'   => 'arnsmesu-questions',
				'ajax'     => false,
				'screen'   => 'product_page_' . ARNSMESU_Woo_Questions_Admin::PAGE,
			)
		);
	}

	public function get_columns() {
		return array(
			'question' => __( 'Question', 'arn-smart-site-utilities-for-elementor' ),
			'product'  => __( 'Product', 'arn-smart-site-utilities-for-elementor' ),
			'answer'   => __( 'Answer', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	protected function get_primary_column_name() {
		return 'question';
	}

	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'question' );

		$total       = ARNSMESU_Woo_Questions_Store::count_rows( $this->view, $this->product_id );
		$this->items = ARNSMESU_Woo_Questions_Store::rows( $this->view, $this->product_id, self::PER_PAGE, ( $this->get_pagenum() - 1 ) * self::PER_PAGE );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No questions here.', 'arn-smart-site-utilities-for-elementor' );
	}

	protected function get_views() {
		$counts = ARNSMESU_Woo_Questions_Store::counts();
		$labels = array(
			''                                       => __( 'All', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Woo_Questions_Store::WAITING  => __( 'Waiting', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Woo_Questions_Store::ANSWERED => __( 'Answered', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Woo_Questions_Store::SPAM     => __( 'Spam', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Woo_Questions_Store::TRASH    => __( 'Trash', 'arn-smart-site-utilities-for-elementor' ),
		);
		$views  = array();

		foreach ( $labels as $view => $label ) {
			$count = '' === $view ? $counts[ ARNSMESU_Woo_Questions_Store::WAITING ] + $counts[ ARNSMESU_Woo_Questions_Store::ANSWERED ] : $counts[ $view ];
			if ( ARNSMESU_Woo_Questions_Store::TRASH === $view && ! $count && ARNSMESU_Woo_Questions_Store::TRASH !== $this->view ) {
				continue;
			}
			$current = $view === $this->view;
			$url     = ARNSMESU_Woo_Questions_Admin::page_url(
				array(
					'status'  => $view,
					'product' => $this->product_id,
				)
			);
			$views[ '' === $view ? 'all' : $view ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				$current ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $count ) )
			);
		}

		return $views;
	}

	/**
	 * "Empty Spam" or "Empty Trash" above the list of those views.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which || ! $this->has_items() || ! in_array( $this->view, array( ARNSMESU_Woo_Questions_Store::SPAM, ARNSMESU_Woo_Questions_Store::TRASH ), true ) ) {
			return;
		}
		?>
		<form class="alignleft actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( ARNSMESU_Woo_Questions_Admin::ACTION ); ?>">
			<input type="hidden" name="do" value="<?php echo esc_attr( 'empty_' . $this->view ); ?>">
			<?php wp_nonce_field( ARNSMESU_Woo_Questions_Admin::EMPTY_NONCE ); ?>
			<button type="submit" class="button apply"><?php echo esc_html( ARNSMESU_Woo_Questions_Store::SPAM === $this->view ? __( 'Empty Spam', 'arn-smart-site-utilities-for-elementor' ) : __( 'Empty Trash', 'arn-smart-site-utilities-for-elementor' ) ); ?></button>
		</form>
		<?php
	}

	/**
	 * Address of a one-click action of a question (with its nonce).
	 *
	 * @param object $item The question.
	 * @param string $do   Action.
	 * @return string
	 */
	private function action_url( $item, $do ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => ARNSMESU_Woo_Questions_Admin::ACTION,
					'do'     => $do,
					'id'     => (int) $item->id,
				),
				admin_url( 'admin-post.php' )
			),
			ARNSMESU_Woo_Questions_Admin::NONCE_PREFIX . (int) $item->id
		);
	}

	/**
	 * The question, its asker and date; "Not spam" / "Restore" and "Delete
	 * permanently" for spam and trashed questions.
	 *
	 * @param object $item The question.
	 * @return string HTML.
	 */
	protected function column_question( $item ) {
		$asked = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item->created_gmt . ' UTC' ) );
		$who   = '' !== (string) $item->author_name ? esc_html( $item->author_name ) : esc_html__( 'A customer', 'arn-smart-site-utilities-for-elementor' );
		if ( '' !== (string) $item->author_email ) {
			$who .= ' · <a href="mailto:' . esc_attr( $item->author_email ) . '">' . esc_html( $item->author_email ) . '</a>';
		}

		$html = '<strong class="arnsmesu-questions-admin__question">' . esc_html( $item->question ) . '</strong>'
			. '<p class="arnsmesu-questions-admin__asker">' . $who . ' · ' . esc_html( $asked ) . '</p>';

		$actions = array();
		if ( ARNSMESU_Woo_Questions_Store::SPAM === $item->status ) {
			$actions['unspam'] = '<a href="' . esc_url( $this->action_url( $item, 'unspam' ) ) . '">' . esc_html__( 'Not spam', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		} elseif ( ARNSMESU_Woo_Questions_Store::TRASH === $item->status ) {
			$actions['restore'] = '<a href="' . esc_url( $this->action_url( $item, 'restore' ) ) . '">' . esc_html__( 'Restore', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		if ( in_array( $item->status, array( ARNSMESU_Woo_Questions_Store::SPAM, ARNSMESU_Woo_Questions_Store::TRASH ), true ) ) {
			$actions['delete'] = '<a class="submitdelete" href="' . esc_url( $this->action_url( $item, 'delete' ) ) . '">' . esc_html__( 'Delete permanently', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}

		return $html . $this->row_actions( $actions, true );
	}

	/**
	 * The product, with links to edit it and to its questions only.
	 *
	 * @param object $item The question.
	 * @return string HTML.
	 */
	protected function column_product( $item ) {
		$product = wc_get_product( (int) $item->product_id );
		if ( ! $product instanceof WC_Product ) {
			return esc_html__( '(deleted product)', 'arn-smart-site-utilities-for-elementor' );
		}
		$name = esc_html( wp_strip_all_tags( $product->get_name() ) );
		$edit = get_edit_post_link( $product->get_id() );
		$html = $edit ? '<a href="' . esc_url( $edit ) . '">' . $name . '</a>' : $name;
		if ( ! $this->product_id ) {
			$url   = ARNSMESU_Woo_Questions_Admin::page_url(
				array(
					'status'  => $this->view,
					'product' => $product->get_id(),
				)
			);
			$html .= '<br><a class="arnsmesu-questions-admin__filter" href="' . esc_url( $url ) . '">' . esc_html__( 'Questions of this product', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		return $html;
	}

	/**
	 * The answer field with its buttons for waiting and answered questions; the
	 * answer as text for spam and trashed ones.
	 *
	 * @param object $item The question.
	 * @return string HTML.
	 */
	protected function column_answer( $item ) {
		if ( ! in_array( $item->status, array( ARNSMESU_Woo_Questions_Store::WAITING, ARNSMESU_Woo_Questions_Store::ANSWERED ), true ) ) {
			return '' !== (string) $item->answer ? wp_kses_post( wpautop( esc_html( $item->answer ) ) ) : '<span aria-hidden="true">—</span>';
		}

		$id       = 'arnsmesu-answer-' . (int) $item->id;
		$answered = ARNSMESU_Woo_Questions_Store::ANSWERED === $item->status;
		$nonce    = wp_create_nonce( ARNSMESU_Woo_Questions_Admin::NONCE_PREFIX . (int) $item->id );

		ob_start();
		?>
		<form class="arnsmesu-questions-admin__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( ARNSMESU_Woo_Questions_Admin::ACTION ); ?>">
			<input type="hidden" name="id" value="<?php echo esc_attr( $item->id ); ?>">
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>">
			<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Answer', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<textarea id="<?php echo esc_attr( $id ); ?>" name="answer" rows="3" class="large-text"><?php echo esc_textarea( (string) $item->answer ); ?></textarea>
			<p class="arnsmesu-questions-admin__buttons">
				<button type="submit" class="button button-primary" name="do" value="publish"><?php echo esc_html( $answered ? __( 'Update answer', 'arn-smart-site-utilities-for-elementor' ) : __( 'Publish answer', 'arn-smart-site-utilities-for-elementor' ) ); ?></button>
				<button type="submit" class="button" name="do" value="spam"><?php esc_html_e( 'Spam', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="submit" class="button" name="do" value="trash"><?php esc_html_e( 'Trash', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</p>
		</form>
		<?php
		return (string) ob_get_clean();
	}
}
