<?php
/**
 * Listings (VDX-F-072 b, package LF4): the list of the applications of one job type (a
 * WP_List_Table on the "Applications" screen of the type).
 *
 * Views All and one per status with their counts; a filter by job (the jobs with
 * applications); new applications first. Columns: the candidate (the name opens the
 * application), the job, the status, the date and the résumé download. No bulk actions.
 *
 * Used only by ARNSMESU_Listings_Applications_Admin::render_page().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table', false ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class ARNSMESU_Listings_Applications_Table extends WP_List_Table {

	/** Rows per page. */
	const PER_PAGE = 20;

	/** @var string Job type. */
	private $post_type;

	/** @var int Only the jobs of this author (0 for all). */
	private $employer_id;

	/** @var int Job of the filter (0 for all). */
	private $job_id;

	/** @var string Status of the view ('' for all). */
	private $status;

	/**
	 * @param string $post_type   Job type.
	 * @param int    $employer_id Only the jobs of this author (0 for all).
	 */
	public function __construct( $post_type, $employer_id ) {
		$this->post_type   = (string) $post_type;
		$this->employer_id = (int) $employer_id;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The view and the filter of the list.
		$this->job_id = isset( $_GET['job'] ) && is_numeric( $_GET['job'] ) ? (int) $_GET['job'] : 0;
		$status       = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$this->status = in_array( $status, ARNSMESU_Listings_Applications::STATUSES, true ) ? $status : '';
		parent::__construct(
			array(
				'singular' => 'arnsmesu-lst-application',
				'plural'   => 'arnsmesu-lst-applications',
				'ajax'     => false,
				'screen'   => ARNSMESU_Listings_Applications_Admin::PAGE_PREFIX . $this->post_type,
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'candidate' => __( 'Candidate', 'arn-smart-site-utilities-for-elementor' ),
			'job'       => __( 'Job', 'arn-smart-site-utilities-for-elementor' ),
			'status'    => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
			'date'      => __( 'Sent on', 'arn-smart-site-utilities-for-elementor' ),
			'resume'    => __( 'Résumé', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * @return string
	 */
	protected function get_primary_column_name() {
		return 'candidate';
	}

	/**
	 * @return void
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'candidate' );

		$counts      = ARNSMESU_Listings_Applications::counts( $this->post_type, $this->job_id, $this->employer_id );
		$this->items = ARNSMESU_Listings_Applications::list_rows( $this->post_type, $this->job_id, $this->status, $this->employer_id, self::PER_PAGE, ( $this->get_pagenum() - 1 ) * self::PER_PAGE );
		// The jobs of the page in one query (their titles are printed per row).
		_prime_post_caches( array_unique( array_map( 'intval', wp_list_pluck( $this->items, 'job_id' ) ) ), false, false );

		$this->set_pagination_args(
			array(
				'total_items' => $counts[ $this->status ],
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No applications here.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * @return array<string,string>
	 */
	protected function get_views() {
		$counts = ARNSMESU_Listings_Applications::counts( $this->post_type, $this->job_id, $this->employer_id );
		$labels = array_merge( array( '' => __( 'All', 'arn-smart-site-utilities-for-elementor' ) ), ARNSMESU_Listings_Applications::statuses() );
		$views  = array();
		foreach ( $labels as $status => $label ) {
			$args = array();
			if ( $this->job_id > 0 ) {
				$args['job'] = $this->job_id;
			}
			if ( '' !== $status ) {
				$args['status'] = $status;
			}
			$views[ '' === $status ? 'all' : $status ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( ARNSMESU_Listings_Applications_Admin::page_url( $this->post_type, $args ) ),
				$status === $this->status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $counts[ $status ] ) )
			);
		}
		return $views;
	}

	/**
	 * The job filter above the list.
	 *
	 * @param string $which top or bottom.
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$jobs = ARNSMESU_Listings_Applications::jobs_with_applications( $this->post_type, $this->employer_id );
		if ( array() === $jobs ) {
			return;
		}
		echo '<div class="alignleft actions">';
		if ( '' !== $this->status ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $this->status ) . '">';
		}
		echo '<label class="screen-reader-text" for="arnsmesu-lst-applications-job">' . esc_html__( 'Show the applications of', 'arn-smart-site-utilities-for-elementor' ) . '</label>';
		echo '<select id="arnsmesu-lst-applications-job" name="job">';
		echo '<option value="0">' . esc_html__( 'All jobs', 'arn-smart-site-utilities-for-elementor' ) . '</option>';
		foreach ( $jobs as $job_id => $title ) {
			echo '<option value="' . esc_attr( (string) $job_id ) . '"' . selected( $this->job_id, $job_id, false ) . '>' . esc_html( $title ) . '</option>';
		}
		echo '</select>';
		echo '<button type="submit" class="button">' . esc_html__( 'Filter', 'arn-smart-site-utilities-for-elementor' ) . '</button>';
		echo '</div>';
	}

	/**
	 * @param object $item Application.
	 * @return string HTML.
	 */
	protected function column_candidate( $item ) {
		$url = ARNSMESU_Listings_Applications_Admin::page_url( $this->post_type, array( 'application' => (int) $item->id ) );
		return '<strong><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( $item->name ) . '</a></strong><br>' . esc_html( $item->email )
			. $this->row_actions(
				array(
					'view' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View and change the status', 'arn-smart-site-utilities-for-elementor' ) . '</a>',
				)
			);
	}

	/**
	 * @param object $item Application.
	 * @return string HTML.
	 */
	protected function column_job( $item ) {
		$title = get_the_title( (int) $item->job_id );
		return esc_html( '' !== $title ? $title : '#' . (int) $item->job_id );
	}

	/**
	 * @param object $item Application.
	 * @return string HTML.
	 */
	protected function column_status( $item ) {
		$label = esc_html( ARNSMESU_Listings_Applications::status_label( (string) $item->status ) );
		return 'new' === $item->status ? '<strong>' . $label . '</strong>' : $label;
	}

	/**
	 * @param object $item Application.
	 * @return string HTML.
	 */
	protected function column_date( $item ) {
		return esc_html( ARNSMESU_Listings_Applications_Admin::datetime( $item->created_at ) );
	}

	/**
	 * @param object $item Application.
	 * @return string HTML.
	 */
	protected function column_resume( $item ) {
		$url = ARNSMESU_Listings_Applications::file_url( $item );
		if ( '' === $url ) {
			return esc_html__( 'None', 'arn-smart-site-utilities-for-elementor' );
		}
		/* translators: %s: name of the candidate. */
		return '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Download', 'arn-smart-site-utilities-for-elementor' ) . '<span class="screen-reader-text"> ' . esc_html( sprintf( __( 'the résumé of %s', 'arn-smart-site-utilities-for-elementor' ), $item->name ) ) . '</span></a>';
	}
}
