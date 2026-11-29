<?php
/**
 * Listings (VDX-F-072 b, package LF4): the list of the reports of one listing type (a
 * WP_List_Table on the "Reports" screen of the type).
 *
 * Views All, Open, Dismissed, Actioned, Appeals and Complaints with their counts; open
 * reports, open appeals and open complaints first. Columns: the listing (its title opens the report), the reason, the
 * explanation, the reporter, the status and the date. No bulk actions: every decision is
 * taken on the screen of a report, by a person.
 *
 * Used only by ARNSMESU_Listings_Reports_Admin::render_page().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table', false ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class ARNSMESU_Listings_Reports_Table extends WP_List_Table {

	/** Rows per page. */
	const PER_PAGE = 20;

	/** @var string Listing type. */
	private $post_type;

	/** @var string '' (All) or a view of ARNSMESU_Listings_Reports_Admin::VIEWS. */
	private $view;

	/**
	 * @param string $post_type Listing type.
	 * @param string $view      View.
	 */
	public function __construct( $post_type, $view ) {
		$this->post_type = (string) $post_type;
		$this->view      = (string) $view;
		parent::__construct(
			array(
				'singular' => 'arnsmesu-lst-report',
				'plural'   => 'arnsmesu-lst-reports',
				'ajax'     => false,
				'screen'   => ARNSMESU_Listings_Reports_Admin::PAGE_PREFIX . $this->post_type,
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'listing'  => __( 'Listing', 'arn-smart-site-utilities-for-elementor' ),
			'reason'   => __( 'Reason', 'arn-smart-site-utilities-for-elementor' ),
			'details'  => __( 'Explanation', 'arn-smart-site-utilities-for-elementor' ),
			'reporter' => __( 'Reporter', 'arn-smart-site-utilities-for-elementor' ),
			'status'   => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
			'date'     => __( 'Sent on', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * @return string
	 */
	protected function get_primary_column_name() {
		return 'listing';
	}

	/**
	 * @return void
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'listing' );

		$counts      = ARNSMESU_Listings_Reports::view_counts( $this->post_type );
		$this->items = ARNSMESU_Listings_Reports::list_rows( $this->post_type, $this->view, self::PER_PAGE, ( $this->get_pagenum() - 1 ) * self::PER_PAGE );

		$this->set_pagination_args(
			array(
				'total_items' => $counts[ $this->view ],
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No reports here.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_views() {
		$counts = ARNSMESU_Listings_Reports::view_counts( $this->post_type );
		$labels = array(
			''           => __( 'All', 'arn-smart-site-utilities-for-elementor' ),
			'open'       => __( 'Open', 'arn-smart-site-utilities-for-elementor' ),
			'dismissed'  => __( 'Dismissed', 'arn-smart-site-utilities-for-elementor' ),
			'actioned'   => __( 'Actioned', 'arn-smart-site-utilities-for-elementor' ),
			'appeals'    => __( 'Appeals', 'arn-smart-site-utilities-for-elementor' ),
			'complaints' => __( 'Complaints', 'arn-smart-site-utilities-for-elementor' ),
		);
		$views  = array();
		foreach ( $labels as $view => $label ) {
			$views[ '' === $view ? 'all' : $view ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( ARNSMESU_Listings_Reports_Admin::page_url( $this->post_type, '' === $view ? array() : array( 'view' => $view ) ) ),
				$view === $this->view ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $counts[ $view ] ) )
			);
		}
		return $views;
	}

	/**
	 * @param object $item Report.
	 * @return string HTML.
	 */
	protected function column_listing( $item ) {
		$url   = ARNSMESU_Listings_Reports_Admin::page_url( $this->post_type, array( 'report' => (int) $item->id ) );
		$title = get_the_title( (int) $item->post_id );
		/* translators: %d: report number. */
		$name = sprintf( __( 'Report #%d', 'arn-smart-site-utilities-for-elementor' ), (int) $item->id );
		return '<strong><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( '' !== $title ? $title : '#' . (int) $item->post_id ) . '</a></strong> ' . esc_html( $name )
			. $this->row_actions(
				array(
					'review' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Review and decide', 'arn-smart-site-utilities-for-elementor' ) . '</a>',
				)
			);
	}

	/**
	 * @param object $item Report.
	 * @return string HTML.
	 */
	protected function column_reason( $item ) {
		return esc_html( ARNSMESU_Listings_Reports::reason_label( $item->reason ) );
	}

	/**
	 * @param object $item Report.
	 * @return string HTML.
	 */
	protected function column_details( $item ) {
		return esc_html( wp_html_excerpt( (string) $item->details, 140, '…' ) );
	}

	/**
	 * @param object $item Report.
	 * @return string HTML.
	 */
	protected function column_reporter( $item ) {
		return esc_html( ARNSMESU_Listings_Reports_Admin::reporter_text( $item ) );
	}

	/**
	 * @param object $item Report.
	 * @return string HTML.
	 */
	protected function column_status( $item ) {
		$label = esc_html( ARNSMESU_Listings_Reports::status_label( $item ) );
		return 'open' === $item->status || 'open' === $item->appeal_status || 'open' === $item->complaint_status ? '<strong>' . $label . '</strong>' : $label;
	}

	/**
	 * @param object $item Report.
	 * @return string HTML.
	 */
	protected function column_date( $item ) {
		return esc_html( ARNSMESU_Listings_Reports_Admin::datetime( $item->created_at ) );
	}
}
