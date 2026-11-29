<?php
/**
 * Forms (VDX-F-050): the entries list of ARN Utilities → Forms → Entries.
 *
 * Columns: from (name and address, row links), message (a short line of the
 * values), form (name and page), language, status, date. Filters: form, status,
 * language, month, search. The language column and filter are there only on a
 * site with WPML or Polylang (VDX-D-03). Bulk actions: mark as read, mark as
 * spam, not spam, delete; they are done by ARNSMESU_Forms_Admin::load() with
 * the list's nonce (bulk-entries). Encrypted values (4.0.0,
 * ARNSMESU_Forms_Sealed) never show here: the sender's name and the message
 * line leave them out, and a badge says the entry has them.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class ARNSMESU_Forms_List_Table extends WP_List_Table {

	/** Entries per page. */
	const PER_PAGE = 20;

	/**
	 * The languages of the site (ARNSMESU_Forms::languages()); empty without WPML or Polylang.
	 *
	 * @var array<string,array{name:string,flag:string}>
	 */
	private $languages;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'entry',
				'plural'   => 'entries',
				'ajax'     => false,
			)
		);
		$this->languages = ARNSMESU_Forms::languages();
	}

	/**
	 * The filters of the request: form_key, status, language, from, to, search.
	 * The language is a language of the site; its parameter is not "lang", which
	 * WPML and Polylang read on admin screens as their own language switch.
	 *
	 * @return array
	 */
	public static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters of a list.
		$filters = array(
			'form_key' => isset( $_GET['form_key'] ) ? sanitize_text_field( wp_unslash( $_GET['form_key'] ) ) : '',
			'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'language' => isset( $_GET['language'] ) ? sanitize_key( wp_unslash( $_GET['language'] ) ) : '',
			'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
		);
		$month   = isset( $_GET['m'] ) ? sanitize_text_field( wp_unslash( $_GET['m'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' !== $filters['language'] && ! isset( ARNSMESU_Forms::languages()[ $filters['language'] ] ) ) {
			$filters['language'] = '';
		}
		if ( preg_match( '/^([0-9]{4})-([0-9]{2})$/', $month, $parts ) && checkdate( (int) $parts[2], 1, (int) $parts[1] ) ) {
			$filters['from'] = $month . '-01';
			$filters['to']   = $month . '-' . gmdate( 't', gmmktime( 0, 0, 0, (int) $parts[2], 1, (int) $parts[1] ) );
		}
		return $filters;
	}

	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$result                = ARNSMESU_Forms_Entries::query(
			array_merge(
				self::filters(),
				array(
					'per_page' => self::PER_PAGE,
					'page'     => $this->get_pagenum(),
				)
			)
		);
		$this->items = $result['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	public function get_columns() {
		$columns = array(
			'cb'      => '<input type="checkbox">',
			'from'    => __( 'From', 'arn-smart-site-utilities-for-elementor' ),
			'message' => __( 'Message', 'arn-smart-site-utilities-for-elementor' ),
			'form'    => __( 'Form', 'arn-smart-site-utilities-for-elementor' ),
		);
		if ( $this->languages ) {
			$columns['language'] = __( 'Language', 'arn-smart-site-utilities-for-elementor' );
		}
		$columns['status'] = __( 'Status', 'arn-smart-site-utilities-for-elementor' );
		$columns['date']   = __( 'Date', 'arn-smart-site-utilities-for-elementor' );
		return $columns;
	}

	protected function get_bulk_actions() {
		return array(
			'read'   => __( 'Mark as read', 'arn-smart-site-utilities-for-elementor' ),
			'spam'   => __( 'Mark as spam', 'arn-smart-site-utilities-for-elementor' ),
			'new'    => __( 'Not spam (new)', 'arn-smart-site-utilities-for-elementor' ),
			'delete' => __( 'Delete', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	public function no_items() {
		esc_html_e( 'No form entries yet.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The filters above the list.
	 *
	 * @param string $which top | bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$filters = self::filters();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter of a list.
		$month = isset( $_GET['m'] ) ? sanitize_text_field( wp_unslash( $_GET['m'] ) ) : '';
		?>
		<div class="alignleft actions">
			<label class="screen-reader-text" for="arnsmesu-forms-filter-form"><?php esc_html_e( 'Form', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<select name="form_key" id="arnsmesu-forms-filter-form">
				<option value=""><?php esc_html_e( 'All forms', 'arn-smart-site-utilities-for-elementor' ); ?></option>
				<?php foreach ( ARNSMESU_Forms_Entries::forms() as $form ) : ?>
					<option value="<?php echo esc_attr( $form['form_key'] ); ?>" <?php selected( $filters['form_key'], $form['form_key'] ); ?>><?php echo esc_html( self::form_label( $form['form_name'], $form['post_id'] ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="arnsmesu-forms-filter-status"><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<select name="status" id="arnsmesu-forms-filter-status">
				<option value=""><?php esc_html_e( 'All but spam', 'arn-smart-site-utilities-for-elementor' ); ?></option>
				<?php foreach ( self::status_labels() as $status => $label ) : ?>
					<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $filters['status'], $status ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
				<option value="any" <?php selected( $filters['status'], 'any' ); ?>><?php esc_html_e( 'All, with spam', 'arn-smart-site-utilities-for-elementor' ); ?></option>
			</select>
			<?php if ( $this->languages ) : ?>
				<label class="screen-reader-text" for="arnsmesu-forms-filter-language"><?php esc_html_e( 'Language', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<select name="language" id="arnsmesu-forms-filter-language">
					<option value=""><?php esc_html_e( 'All languages', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					<?php foreach ( $this->languages as $code => $language ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $filters['language'], $code ); ?>><?php echo esc_html( $language['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<label class="screen-reader-text" for="arnsmesu-forms-filter-month"><?php esc_html_e( 'Month', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<select name="m" id="arnsmesu-forms-filter-month">
				<option value=""><?php esc_html_e( 'All dates', 'arn-smart-site-utilities-for-elementor' ); ?></option>
				<?php foreach ( ARNSMESU_Forms_Entries::months() as $entry_month ) : ?>
					<option value="<?php echo esc_attr( $entry_month ); ?>" <?php selected( $month, $entry_month ); ?>><?php echo esc_html( date_i18n( 'F Y', strtotime( $entry_month . '-01 00:00:00' ) ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'arn-smart-site-utilities-for-elementor' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . esc_attr( (string) $item['id'] ) . '">';
	}

	protected function column_from( $item ) {
		$name    = self::sender_name( $item );
		$view    = add_query_arg( 'entry', $item['id'], ARNSMESU_Forms_Admin::url( 'entries' ) );
		$actions = array(
			'view' => '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'arn-smart-site-utilities-for-elementor' ) . '</a>',
		);
		if ( 'spam' === $item['status'] ) {
			$actions['unspam'] = '<a href="' . esc_url( ARNSMESU_Forms_Actions::entry_url( 'new', $item['id'] ) ) . '">' . esc_html__( 'Not spam', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		} else {
			$actions['spam'] = '<a href="' . esc_url( ARNSMESU_Forms_Actions::entry_url( 'spam', $item['id'] ) ) . '">' . esc_html__( 'Mark as spam', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		$actions['delete'] = '<a class="submitdelete" href="' . esc_url( ARNSMESU_Forms_Actions::entry_url( 'delete', $item['id'] ) ) . '">' . esc_html__( 'Delete', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		// A message without a name is titled with its address. Addresses keep their own
		// direction on right-to-left screens.
		if ( '' === $name ) {
			$title = '' !== $item['email'] ? '<bdi dir="ltr">' . esc_html( $item['email'] ) . '</bdi>' : '—';
			return '<a class="row-title" href="' . esc_url( $view ) . '">' . $title . '</a>' . $this->row_actions( $actions );
		}
		return '<a class="row-title" href="' . esc_url( $view ) . '" dir="auto">' . esc_html( $name ) . '</a>'
			. ( '' !== $item['email'] ? '<br><span class="arnsmesu-forms-muted" dir="ltr">' . esc_html( $item['email'] ) . '</span>' : '' )
			. $this->row_actions( $actions );
	}

	protected function column_message( $item ) {
		$badge = ARNSMESU_Forms_Sealed::has_sealed( $item['fields'] ) ? ' ' . ARNSMESU_Forms_Sealed::badge() : '';
		return '<span dir="auto">' . esc_html( self::summary( $item ) ) . '</span>' . $badge;
	}

	protected function column_form( $item ) {
		$path = (string) wp_parse_url( $item['page_url'], PHP_URL_PATH );
		return esc_html( $item['form_name'] ) . ( '' !== $path ? '<br><span class="arnsmesu-forms-muted" dir="ltr">' . esc_html( $path ) . '</span>' : '' );
	}

	protected function column_language( $item ) {
		return self::language_chip( $item['lang'], $this->languages );
	}

	protected function column_status( $item ) {
		return self::status_pill( $item['status'] );
	}

	protected function column_date( $item ) {
		return esc_html( get_date_from_gmt( $item['created_gmt'], 'Y/m/d H:i' ) );
	}

	/* Shared with the entry screen ---------------------------------------------------- */

	/**
	 * @return array<string,string> Status => label.
	 */
	public static function status_labels() {
		return array(
			'new'  => __( 'New', 'arn-smart-site-utilities-for-elementor' ),
			'read' => __( 'Read', 'arn-smart-site-utilities-for-elementor' ),
			'spam' => __( 'Spam', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * @param string $status Status.
	 * @return string HTML.
	 */
	public static function status_pill( $status ) {
		$labels = self::status_labels();
		return '<span class="arnsmesu-forms-pill arnsmesu-forms-pill--' . esc_attr( $status ) . '">' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span>';
	}

	/**
	 * The language of an entry in the list: its flag and code, its name on hover;
	 * a dash for an entry without one (sent before the languages were kept).
	 *
	 * @param string $code      Language code of the entry.
	 * @param array  $languages The site's languages (ARNSMESU_Forms::languages()).
	 * @return string HTML.
	 */
	public static function language_chip( $code, array $languages ) {
		if ( '' === $code ) {
			return '<span class="arnsmesu-forms-muted" title="' . esc_attr__( 'Sent before languages were recorded', 'arn-smart-site-utilities-for-elementor' ) . '">—</span>';
		}
		$name = isset( $languages[ $code ] ) ? $languages[ $code ]['name'] : $code;
		$flag = isset( $languages[ $code ] ) && '' !== $languages[ $code ]['flag'] ? '<img class="arnsmesu-forms-flag" src="' . esc_url( $languages[ $code ]['flag'] ) . '" alt="" width="18" height="12"> ' : '';
		return '<span class="arnsmesu-forms-lang" title="' . esc_attr( $name ) . '">' . $flag . esc_html( strtoupper( $code ) ) . '</span>';
	}

	/**
	 * "Contact — /contact/": a form by its name and the address of its post.
	 *
	 * @param string $name    Form name.
	 * @param int    $post_id Post of the form.
	 * @return string
	 */
	public static function form_label( $name, $post_id ) {
		$path = (string) wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH );
		return '' !== $path ? $name . ' — ' . $path : $name;
	}

	/**
	 * The sender's name: a field named like a name, else the first text field;
	 * never an encrypted one.
	 *
	 * @param array $item Entry.
	 * @return string
	 */
	public static function sender_name( array $item ) {
		$first = '';
		foreach ( $item['fields'] as $field ) {
			if ( 'text' !== $field['type'] || ! is_string( $field['value'] ) || '' === $field['value'] || ARNSMESU_Forms_Sealed::is_sealed( $field ) ) {
				continue;
			}
			if ( in_array( $field['name'], array( 'name', 'full_name', 'your_name' ), true ) ) {
				return $field['value'];
			}
			$first = '' === $first ? $field['value'] : $first;
		}
		return $first;
	}

	/**
	 * A short line of the entry: the first long text, else its other values;
	 * encrypted fields are left out.
	 *
	 * @param array $item Entry.
	 * @return string
	 */
	public static function summary( array $item ) {
		$parts = array();
		foreach ( $item['fields'] as $field ) {
			if ( ARNSMESU_Forms_Sealed::is_sealed( $field ) ) {
				continue;
			}
			$value = is_array( $field['value'] ) ? implode( ', ', $field['value'] ) : (string) $field['value'];
			if ( 'textarea' === $field['type'] && '' !== $value ) {
				return wp_html_excerpt( $value, 70, '…' );
			}
			if ( '' !== $value && ! in_array( $field['type'], array( 'email', 'acceptance', 'hidden' ), true ) && $value !== self::sender_name( $item ) ) {
				$parts[] = $value;
			}
		}
		return wp_html_excerpt( implode( ' · ', $parts ), 70, '…' );
	}
}
