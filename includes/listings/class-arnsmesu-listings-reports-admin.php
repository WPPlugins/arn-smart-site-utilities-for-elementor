<?php
/**
 * Listings (VDX-F-072 b, package LF4): the screens of the site team for reports and takedown.
 *
 * - "Reports" under the menu of each listing type (edit.php?post_type=<type>) for who can
 *   edit others' posts of the type, with a count of the reports and appeals waiting for a
 *   decision on the menu. The list (ARNSMESU_Listings_Reports_Table) has the views All,
 *   Open, Dismissed, Actioned and Appeals, the open ones first.
 * - The screen of a report: the listing and its status, every report about the listing,
 *   the decision (dismiss, optionally as manifestly unfounded, or remove on a ground with
 *   the facts and an optional reference), the appeal and its decision (upheld, reversed),
 *   and recording an appeal the owner sent by e-mail; a reporter's complaint about a
 *   dismissal and its decision (upheld, changed: the report opens again); for a listing sent
 *   without an account, the removals counted against its address and a suspension, which an
 *   administrator (edit_users) can lift. Every action posts to admin-post.php with a nonce
 *   per report and is checked against the capability of the listing's type.
 * - The user profile screen (edit_user_profile): the strikes of the user and a suspension
 *   of posting, which an administrator (edit_users) can lift.
 *
 * The decisions themselves are ARNSMESU_Listings_Reports. The texts are examples, not
 * legal advice.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Reports_Admin {

	/** Page slug of the reports of a type: the prefix and the post type. */
	const PAGE_PREFIX = 'arnsmesu-lst-reports-';

	/** admin-post.php action of the decisions. */
	const DECIDE_ACTION = 'arnsmesu_listing_report_decide';

	/** Nonce action (with the user ID) of lifting a suspension. */
	const LIFT_ACTION = 'arnsmesu_lst_lift_';

	/** Views of the list. */
	const VIEWS = array( '', 'open', 'dismissed', 'actioned', 'appeals', 'complaints' );

	/** @var array<string,array>|null Per post type: total reports and those waiting for a decision. */
	private static $counts = null;

	/**
	 * Hooks of the admin side (ARNSMESU_Listings_Reports::start() in wp-admin).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 20 );
		add_action( 'admin_post_' . self::DECIDE_ACTION, array( __CLASS__, 'handle_decide' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_section' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'profile_save' ) );
	}

	/* Menu ------------------------------------------------------------------------------ */

	/**
	 * Reports, appeals and complaints per listing type, read once per request.
	 *
	 * @return array<string,array> Post type => array( total, waiting ).
	 */
	public static function counts() {
		global $wpdb;
		if ( null !== self::$counts ) {
			return self::$counts;
		}
		self::$counts = array();
		if ( ! ARNSMESU_Listings_Reports::ready() ) {
			return self::$counts;
		}
		$table = ARNSMESU_Listings_Reports::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, one query per admin page.
		$rows = (array) $wpdb->get_results( "SELECT p.post_type, COUNT(*) AS total, SUM( r.status = 'open' OR r.appeal_status = 'open' OR r.complaint_status = 'open' ) AS waiting FROM {$table} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id GROUP BY p.post_type" );
		foreach ( $rows as $row ) {
			self::$counts[ (string) $row->post_type ] = array(
				'total'   => (int) $row->total,
				'waiting' => (int) $row->waiting,
			);
		}
		return self::$counts;
	}

	/**
	 * Listing types with a reports screen: those whose profile turns reports on, and those
	 * with reports from before.
	 *
	 * @return string[]
	 */
	public static function types() {
		$counts = self::counts();
		$types  = array();
		foreach ( ARNSMESU_Listings::types() as $post_type => $profile ) {
			if ( ! empty( $profile['report'] ) || isset( $counts[ $post_type ] ) ) {
				$types[] = (string) $post_type;
			}
		}
		return $types;
	}

	/**
	 * The menu a type's screens are under: its own, or the menu of the type it is shown in.
	 *
	 * @param WP_Post_Type $object Post type.
	 * @return string
	 */
	private static function parent_slug( WP_Post_Type $object ) {
		return is_string( $object->show_in_menu ) && '' !== $object->show_in_menu ? $object->show_in_menu : 'edit.php?post_type=' . $object->name;
	}

	/**
	 * Address of the reports screen of a type.
	 *
	 * @param string $post_type Post type.
	 * @param array  $args      Query arguments (report, view, notice …).
	 * @return string
	 */
	public static function page_url( $post_type, array $args = array() ) {
		$object = get_post_type_object( (string) $post_type );
		$parent = $object ? self::parent_slug( $object ) : 'edit.php?post_type=' . $post_type;
		return add_query_arg( array_merge( array( 'page' => self::PAGE_PREFIX . $post_type ), $args ), admin_url( $parent ) );
	}

	/**
	 * "Reports" under each listing type menu, with the count of what waits for a decision on
	 * it and on the type's menu.
	 *
	 * @return void
	 */
	public static function admin_menu() {
		global $menu;
		// An admin page: the reports table is made here when it is missing (admin_init runs later).
		if ( ! ARNSMESU_Listings_Reports::ensure_table() ) {
			return;
		}
		$counts = self::counts();
		foreach ( self::types() as $post_type ) {
			$object = get_post_type_object( $post_type );
			if ( ! $object || ! current_user_can( $object->cap->edit_others_posts ) ) {
				continue;
			}
			$parent  = self::parent_slug( $object );
			$waiting = isset( $counts[ $post_type ] ) ? $counts[ $post_type ]['waiting'] : 0;
			/* translators: %s: plural name of the listing type. */
			$title = sprintf( __( 'Reports: %s', 'arn-smart-site-utilities-for-elementor' ), $object->labels->name );
			$label = 'edit.php?post_type=' . $post_type === $parent ? __( 'Reports', 'arn-smart-site-utilities-for-elementor' ) : $title;
			add_submenu_page( $parent, esc_html( $title ), esc_html( $label ) . self::bubble( $waiting ), $object->cap->edit_others_posts, self::PAGE_PREFIX . $post_type, array( __CLASS__, 'render_page' ) );
			if ( $waiting < 1 || ! is_array( $menu ) ) {
				continue;
			}
			foreach ( $menu as $position => $item ) {
				if ( isset( $item[0], $item[2] ) && $parent === $item[2] ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The count on the type's menu, as WordPress does for comments.
					$menu[ $position ][0] .= self::bubble( $waiting );
				}
			}
		}
	}

	/**
	 * The count of a menu item.
	 *
	 * @param int $count Reports, appeals and complaints waiting for a decision.
	 * @return string HTML; '' for none.
	 */
	private static function bubble( $count ) {
		$count = (int) $count;
		if ( $count < 1 ) {
			return '';
		}
		/* translators: %s: number of reports, appeals and complaints. */
		$text = sprintf( _n( '%s report, appeal or complaint waits for a decision', '%s reports, appeals or complaints wait for a decision', $count, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $count ) );
		return ' <span class="awaiting-mod count-' . $count . ' arnsmesu-lst-reports-count"><span class="pending-count" aria-hidden="true">' . esc_html( number_format_i18n( $count ) ) . '</span><span class="screen-reader-text">' . esc_html( $text ) . '</span></span>';
	}

	/* Screens ---------------------------------------------------------------------------- */

	/**
	 * The listing type of the shown reports screen.
	 *
	 * @return string '' when the page is not one of them.
	 */
	private static function current_type() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which screen to show.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 !== strpos( $page, self::PAGE_PREFIX ) ) {
			return '';
		}
		$post_type = substr( $page, strlen( self::PAGE_PREFIX ) );
		return in_array( $post_type, self::types(), true ) ? $post_type : '';
	}

	/**
	 * A screen of reports: one report when "report" names one of the type, else the list.
	 *
	 * @return void
	 */
	public static function render_page() {
		$post_type = self::current_type();
		$object    = '' !== $post_type ? get_post_type_object( $post_type ) : null;
		if ( ! $object || ! current_user_can( $object->cap->edit_others_posts ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to see these reports.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which report to show.
		$report_id = isset( $_GET['report'] ) && is_numeric( $_GET['report'] ) ? (int) $_GET['report'] : 0;
		$row       = $report_id > 0 ? ARNSMESU_Listings_Reports::row( $report_id ) : null;
		if ( $row && get_post_type( (int) $row->post_id ) === $post_type ) {
			self::render_report( $row, $object );
			return;
		}
		self::render_list( $object );
	}

	/**
	 * The view of the list in the address.
	 *
	 * @return string
	 */
	private static function current_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which view to show.
		$view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		return in_array( $view, self::VIEWS, true ) ? $view : '';
	}

	/**
	 * The list of the reports of a type.
	 *
	 * @param WP_Post_Type $object Post type.
	 * @return void
	 */
	private static function render_list( WP_Post_Type $object ) {
		$table = new ARNSMESU_Listings_Reports_Table( $object->name, self::current_view() );
		$table->prepare_items();

		echo '<div class="wrap">';
		/* translators: %s: plural name of the listing type. */
		echo '<h1>' . esc_html( sprintf( __( 'Reports: %s', 'arn-smart-site-utilities-for-elementor' ), $object->labels->name ) ) . '</h1>';
		self::notice();
		self::help();
		$table->views();
		$table->display();
		echo '</div>';
	}

	/**
	 * The short guide above the screens: what the flow is and that the texts are examples.
	 *
	 * @return void
	 */
	private static function help() {
		echo '<p class="description">' . esc_html__( 'Visitors report listings they think are illegal or break the rules of the site (EU Digital Services Act notices). A person decides each report: dismiss it, or remove the listing with the ground and the facts. The owner gets a statement of reasons and can appeal; repeated removals suspend posting, also for listings sent without an account (by their e-mail address). Reporters are told the outcome and can complain about a dismissal with the link in that e-mail.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'The e-mails and texts are examples, not legal advice: check them and your process with your adviser.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
	}

	/**
	 * The notice a decision left after its redirect.
	 *
	 * @return void
	 */
	private static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks one of the fixed texts.
		$code    = isset( $_GET[ ARNSMESU_Listings_Reports::NOTICE_PARAM ] ) && is_string( $_GET[ ARNSMESU_Listings_Reports::NOTICE_PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ ARNSMESU_Listings_Reports::NOTICE_PARAM ] ) ) : '';
		$notices = self::notices();
		if ( ! isset( $notices[ $code ] ) ) {
			return;
		}
		$notice = $notices[ $code ];
		echo '<div class="notice notice-' . esc_attr( $notice[0] ) . '" role="' . ( 'error' === $notice[0] ? 'alert' : 'status' ) . '"><p>' . esc_html( $notice[1] ) . '</p></div>';
	}

	/**
	 * Notices of the decisions.
	 *
	 * @return array<string,array> Code => array( success|error, text ).
	 */
	private static function notices() {
		return array(
			'lst_report_dismissed'         => array( 'success', __( 'The report was dismissed. The reporter was told, if they gave an e-mail address.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_removed'           => array( 'success', __( 'The listing was removed. The owner received the statement of reasons and the reporters were told.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_upheld'            => array( 'success', __( 'The appeal was decided: the removal stays. The owner was told.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_reversed'          => array( 'success', __( 'The appeal was decided: the listing is published again and its strike was taken back. The owner was told.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_appeal_recorded'   => array( 'success', __( 'The appeal was recorded and the owner got a confirmation. Decide it below.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_complaint_upheld'  => array( 'success', __( 'The complaint was decided: the dismissal stays. The reporter was told.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_complaint_changed' => array( 'success', __( 'The complaint was decided: the report is open again. Decide it below; the reporter was told and gets the new decision.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_guest_lifted'      => array( 'success', __( 'The suspension of the e-mail address was lifted.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_complaint_moot'    => array( 'error', __( 'Nothing was changed: the listing was removed already. Uphold the decision and say so in the note.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_denied'            => array( 'error', __( 'Nothing was changed: only an administrator can lift a suspension.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_not_open'          => array( 'error', __( 'Nothing was changed: this report or appeal was decided already.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_decision_invalid'  => array( 'error', __( 'Nothing was changed: choose the ground or the outcome, describe the facts and circumstances, and keep the texts within their limits.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_no_listing'        => array( 'error', __( 'Nothing was changed: the listing no longer exists.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_appeal_closed'     => array( 'error', __( 'Nothing was changed: this removal cannot be appealed any more.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_appeal_short'      => array( 'error', __( 'Nothing was changed: an appeal needs 20 to 2000 characters.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_report_failed'            => array( 'error', __( 'Nothing was changed: the decision could not be saved.', 'arn-smart-site-utilities-for-elementor' ) ),
		);
	}

	/**
	 * The screen of one report.
	 *
	 * @param object       $row    Report.
	 * @param WP_Post_Type $object Post type.
	 * @return void
	 */
	private static function render_report( $row, WP_Post_Type $object ) {
		$post    = get_post( (int) $row->post_id );
		$removal = ARNSMESU_Listings_Reports::removal( (int) $row->post_id );
		// The appeal belongs to the removal this report was decided in.
		$appeal = $removal && 'removed' === $row->decision && (string) $removal->decided_at === (string) $row->decided_at ? $removal : null;

		echo '<div class="wrap">';
		/* translators: %d: report number. */
		echo '<h1>' . esc_html( sprintf( __( 'Report #%d', 'arn-smart-site-utilities-for-elementor' ), (int) $row->id ) ) . '</h1>';
		/* translators: %s: plural name of the listing type. */
		echo '<p><a href="' . esc_url( self::page_url( $object->name ) ) . '">' . esc_html( sprintf( __( '← All reports: %s', 'arn-smart-site-utilities-for-elementor' ), $object->labels->name ) ) . '</a></p>';
		self::notice();
		self::help();
		self::render_listing( $post, (int) $row->id );
		self::render_reports( $row );
		if ( 'open' === $row->status ) {
			self::render_decision_forms( $row );
		} else {
			self::render_decision( $row );
		}
		if ( '' !== (string) $row->complaint_status ) {
			self::render_complaint( $row );
		}
		if ( $appeal ) {
			self::render_appeal( $appeal );
		}
		echo '</div>';
	}

	/**
	 * The listing of a report: title, links, status and owner; for a listing sent without an
	 * account, the removals counted against its address and a suspension.
	 *
	 * @param WP_Post $post      Listing.
	 * @param int     $report_id Shown report (the lift form posts to it).
	 * @return void
	 */
	private static function render_listing( WP_Post $post, $report_id ) {
		$status = get_post_status_object( $post->post_status );
		$guest  = (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_GUEST_EMAIL, true );
		$owner  = get_userdata( (int) $post->post_author );
		if ( is_email( $guest ) ) {
			/* translators: %s: e-mail address of the visitor who posted the listing. */
			$owner_text = sprintf( __( 'Sent without an account by %s', 'arn-smart-site-utilities-for-elementor' ), $guest );
		} else {
			$owner_text = $owner ? $owner->display_name . ' <' . $owner->user_email . '>' : __( 'Unknown', 'arn-smart-site-utilities-for-elementor' );
		}

		echo '<h2>' . esc_html__( 'Listing', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Title', 'arn-smart-site-utilities-for-elementor' ) . '</th><td><strong>' . esc_html( get_the_title( $post ) ) . '</strong>';
		$edit = get_edit_post_link( $post->ID );
		if ( $edit ) {
			echo ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		if ( 'publish' === $post->post_status ) {
			echo ' <a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html__( 'View', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Status', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( $status ? $status->label : $post->post_status ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Owner', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( $owner_text ) . '</td></tr>';
		if ( is_email( $guest ) ) {
			self::render_guest_strikes( $guest, $report_id );
		}
		echo '</tbody></table>';
	}

	/**
	 * Rows of the listing table: the removals counted against the address of a listing sent
	 * without an account, and its suspension with the lift button for administrators.
	 *
	 * @param string $email     The address the listing was sent with.
	 * @param int    $report_id Shown report.
	 * @return void
	 */
	private static function render_guest_strikes( $email, $report_id ) {
		$strikes = ARNSMESU_Listings_Reports::guest_strikes( $email );
		$until   = ARNSMESU_Listings_Reports::guest_suspended_until( $email );
		$dates   = array();
		foreach ( $strikes as $time ) {
			$dates[] = self::date( $time );
		}
		echo '<tr><th scope="row">' . esc_html__( 'Removals counted against the address', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( array() !== $dates ? implode( ', ', $dates ) : __( 'None', 'arn-smart-site-utilities-for-elementor' ) ) . '</td></tr>';
		if ( $until <= time() ) {
			return;
		}
		echo '<tr><th scope="row">' . esc_html__( 'Posting suspended', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>';
		/* translators: %s: date the suspension ends. */
		echo '<p>' . esc_html( sprintf( __( 'Listings cannot be sent with this address until %s.', 'arn-smart-site-utilities-for-elementor' ), self::date( $until ) ) ) . '</p>';
		if ( current_user_can( 'edit_users' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			self::form_fields( (int) $report_id, 'lift_guest' );
			self::button( __( 'Lift the suspension now', 'arn-smart-site-utilities-for-elementor' ), false );
			echo '</form>';
		}
		echo '</td></tr>';
	}

	/**
	 * Every report about the listing of a report, the shown one marked.
	 *
	 * @param object $row Shown report.
	 * @return void
	 */
	private static function render_reports( $row ) {
		$rows     = ARNSMESU_Listings_Reports::rows_for_post( (int) $row->post_id );
		$headings = array(
			__( 'Report', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Sent on', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Reason', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Explanation', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Reporter', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Status', 'arn-smart-site-utilities-for-elementor' ),
		);

		echo '<h2>' . esc_html__( 'Reports about this listing', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( $headings as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $report ) {
			$current = (int) $report->id === (int) $row->id;
			echo '<tr' . ( $current ? ' aria-current="true"' : '' ) . '>';
			echo '<td>' . ( $current ? '<strong>' : '' ) . esc_html( '#' . (int) $report->id ) . ( $current ? '</strong>' : '' ) . '</td>';
			echo '<td>' . esc_html( self::datetime( $report->created_at ) ) . '</td>';
			echo '<td>' . esc_html( ARNSMESU_Listings_Reports::reason_label( $report->reason ) ) . '</td>';
			echo '<td>' . nl2br( esc_html( $report->details ) ) . '</td>';
			echo '<td>' . esc_html( self::reporter_text( $report ) ) . '</td>';
			echo '<td>' . esc_html( ARNSMESU_Listings_Reports::status_label( $report ) ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Name and e-mail address of a reporter for the site team.
	 *
	 * @param object $row Report.
	 * @return string
	 */
	public static function reporter_text( $row ) {
		$parts = array();
		if ( '' !== (string) $row->reporter_name ) {
			$parts[] = (string) $row->reporter_name;
		}
		if ( '' !== (string) $row->reporter_email ) {
			$parts[] = '<' . $row->reporter_email . '>';
		}
		if ( (int) $row->reporter_id > 0 ) {
			/* translators: %d: user ID. */
			$parts[] = sprintf( __( '(user #%d)', 'arn-smart-site-utilities-for-elementor' ), (int) $row->reporter_id );
		}
		return array() !== $parts ? implode( ' ', $parts ) : __( 'Not given', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The hidden fields of a decision form.
	 *
	 * @param int    $report_id Report the form posts to.
	 * @param string $action    dismiss, remove, appeal, record, complaint or lift_guest.
	 * @return void
	 */
	private static function form_fields( $report_id, $action ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( self::DECIDE_ACTION ) . '">';
		echo '<input type="hidden" name="report" value="' . esc_attr( (string) (int) $report_id ) . '">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $action ) . '">';
		wp_nonce_field( self::DECIDE_ACTION . '_' . (int) $report_id );
	}

	/**
	 * The two decisions on an open report.
	 *
	 * @param object $row Report.
	 * @return void
	 */
	private static function render_decision_forms( $row ) {
		$id     = 'arnsmesu-lst-report-' . (int) $row->id;
		$action = admin_url( 'admin-post.php' );

		echo '<h2>' . esc_html__( 'Decision', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<p>' . esc_html__( 'Decide as a person after reviewing the listing. Removing the listing decides the other open reports about it too.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';

		echo '<form method="post" action="' . esc_url( $action ) . '">';
		self::form_fields( (int) $row->id, 'dismiss' );
		echo '<h3>' . esc_html__( 'Dismiss the report', 'arn-smart-site-utilities-for-elementor' ) . '</h3>';
		echo '<p><label for="' . esc_attr( $id . '-note' ) . '">' . esc_html__( 'Note to the reporter (optional)', 'arn-smart-site-utilities-for-elementor' ) . '</label><br>';
		echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id . '-note' ) . '" name="note" maxlength="' . esc_attr( (string) ARNSMESU_Listings_Reports::MAX_DECISION ) . '"></textarea></p>';
		echo '<p><input type="checkbox" id="' . esc_attr( $id . '-unfounded' ) . '" name="unfounded" value="1"> <label for="' . esc_attr( $id . '-unfounded' ) . '">' . esc_html__( 'The report is manifestly unfounded (counts towards stopping the reports of this reporter, when that limit is set)', 'arn-smart-site-utilities-for-elementor' ) . '</label></p>';
		self::button( __( 'Dismiss the report', 'arn-smart-site-utilities-for-elementor' ), false );
		echo '</form>';

		echo '<form method="post" action="' . esc_url( $action ) . '">';
		self::form_fields( (int) $row->id, 'remove' );
		echo '<h3>' . esc_html__( 'Remove the listing', 'arn-smart-site-utilities-for-elementor' ) . '</h3>';
		echo '<fieldset><legend>' . esc_html__( 'Ground (required)', 'arn-smart-site-utilities-for-elementor' ) . '</legend>';
		foreach ( ARNSMESU_Listings_Reports::GROUNDS as $ground ) {
			echo '<p><input type="radio" required id="' . esc_attr( $id . '-ground-' . $ground ) . '" name="ground" value="' . esc_attr( $ground ) . '"> <label for="' . esc_attr( $id . '-ground-' . $ground ) . '">' . esc_html( ARNSMESU_Listings_Reports::ground_label( $ground ) ) . '</label></p>';
		}
		echo '</fieldset>';
		echo '<p><label for="' . esc_attr( $id . '-reference' ) . '">' . esc_html__( 'Reference (optional): the law, or the section of the terms, relied on', 'arn-smart-site-utilities-for-elementor' ) . '</label><br>';
		echo '<input type="text" class="regular-text" id="' . esc_attr( $id . '-reference' ) . '" name="reference" maxlength="' . esc_attr( (string) ARNSMESU_Listings_Reports::MAX_LINE ) . '"></p>';
		echo '<p><label for="' . esc_attr( $id . '-facts' ) . '">' . esc_html__( 'Facts and circumstances (required): what is wrong with the listing and why it is illegal or against the terms', 'arn-smart-site-utilities-for-elementor' ) . '</label><br>';
		echo '<textarea class="large-text" rows="5" required id="' . esc_attr( $id . '-facts' ) . '" name="facts" maxlength="' . esc_attr( (string) ARNSMESU_Listings_Reports::MAX_DECISION ) . '"></textarea></p>';
		echo '<p class="description">' . esc_html__( 'The owner receives these texts in the statement of reasons, with the note that a person decided and how to appeal. The owner never learns who reported the listing.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		self::button( __( 'Remove the listing', 'arn-smart-site-utilities-for-elementor' ), true );
		echo '</form>';
	}

	/**
	 * A decided report: the decision, its ground and who took it when.
	 *
	 * @param object $row Report.
	 * @return void
	 */
	private static function render_decision( $row ) {
		echo '<h2>' . esc_html__( 'Decision', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Decision', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( ARNSMESU_Listings_Reports::status_label( $row ) ) . '</td></tr>';
		if ( 'removed' === $row->decision ) {
			echo '<tr><th scope="row">' . esc_html__( 'Ground', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( ARNSMESU_Listings_Reports::ground_label( $row->ground ) ) . '</td></tr>';
			if ( '' !== (string) $row->ground_ref ) {
				echo '<tr><th scope="row">' . esc_html__( 'Reference', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( $row->ground_ref ) . '</td></tr>';
			}
			echo '<tr><th scope="row">' . esc_html__( 'Facts and circumstances', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . nl2br( esc_html( $row->decision_text ) ) . '</td></tr>';
		} elseif ( '' !== (string) $row->decision_text ) {
			echo '<tr><th scope="row">' . esc_html__( 'Note to the reporter', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . nl2br( esc_html( $row->decision_text ) ) . '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Decided by', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( self::person( (int) $row->decided_by ) . ', ' . self::datetime( $row->decided_at ) ) . '</td></tr>';
		echo '</tbody></table>';
	}

	/**
	 * The reporter's complaint about a dismissal: the decision form while it is open, its
	 * outcome after.
	 *
	 * @param object $row Report with a complaint.
	 * @return void
	 */
	private static function render_complaint( $row ) {
		$id = 'arnsmesu-lst-complaint-' . (int) $row->id;

		echo '<h2>' . esc_html__( 'Complaint of the reporter', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Decision complained about', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( ARNSMESU_Listings_Reports::decision_label( $row->complaint_decision ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Complaint', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . nl2br( esc_html( $row->complaint_text ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Sent on', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( self::datetime( $row->complaint_at ) ) . '</td></tr>';
		if ( 'open' !== $row->complaint_status ) {
			echo '<tr><th scope="row">' . esc_html__( 'Outcome', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( 'changed' === $row->complaint_status ? __( 'Changed: the report was opened again for a new decision', 'arn-smart-site-utilities-for-elementor' ) : __( 'Upheld: the dismissal stays', 'arn-smart-site-utilities-for-elementor' ) ) . '</td></tr>';
			if ( '' !== (string) $row->complaint_note ) {
				echo '<tr><th scope="row">' . esc_html__( 'Note to the reporter', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . nl2br( esc_html( $row->complaint_note ) ) . '</td></tr>';
			}
			echo '<tr><th scope="row">' . esc_html__( 'Decided by', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( self::person( (int) $row->complaint_by ) . ', ' . self::datetime( $row->complaint_decided_at ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( 'open' !== $row->complaint_status ) {
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		self::form_fields( (int) $row->id, 'complaint' );
		echo '<fieldset><legend>' . esc_html__( 'Decision on the complaint (required, taken by a person)', 'arn-smart-site-utilities-for-elementor' ) . '</legend>';
		$outcomes = array(
			'upheld'  => __( 'Uphold the decision: the report stays dismissed', 'arn-smart-site-utilities-for-elementor' ),
			'changed' => __( 'Change the decision: open the report again and decide it anew (for example remove the listing)', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( $outcomes as $outcome => $label ) {
			echo '<p><input type="radio" required id="' . esc_attr( $id . '-' . $outcome ) . '" name="outcome" value="' . esc_attr( $outcome ) . '"> <label for="' . esc_attr( $id . '-' . $outcome ) . '">' . esc_html( $label ) . '</label></p>';
		}
		echo '</fieldset>';
		echo '<p><label for="' . esc_attr( $id . '-note' ) . '">' . esc_html__( 'Note to the reporter (optional)', 'arn-smart-site-utilities-for-elementor' ) . '</label><br>';
		echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id . '-note' ) . '" name="note" maxlength="' . esc_attr( (string) ARNSMESU_Listings_Reports::MAX_DECISION ) . '"></textarea></p>';
		self::button( __( 'Decide the complaint', 'arn-smart-site-utilities-for-elementor' ), true );
		echo '</form>';
	}

	/**
	 * The appeal of a removal: the decision form while it is open, its outcome after, or the
	 * form to record an appeal the owner sent by e-mail while the period runs.
	 *
	 * @param object $removal Report that carries the removal.
	 * @return void
	 */
	private static function render_appeal( $removal ) {
		$id     = 'arnsmesu-lst-appeal-' . (int) $removal->id;
		$action = admin_url( 'admin-post.php' );

		echo '<h2>' . esc_html__( 'Appeal', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		if ( '' === (string) $removal->appeal_status ) {
			if ( ! ARNSMESU_Listings_Reports::can_appeal( $removal ) ) {
				echo '<p>' . esc_html__( 'The owner did not appeal, and the removal cannot be appealed any more.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
				return;
			}
			/* translators: %s: last day of the appeal period. */
			echo '<p>' . esc_html( sprintf( __( 'The owner can appeal until %s. When the owner appeals by e-mail, record the appeal here.', 'arn-smart-site-utilities-for-elementor' ), self::date( ARNSMESU_Listings_Reports::appeal_until( $removal ) ) ) ) . '</p>';
			echo '<form method="post" action="' . esc_url( $action ) . '">';
			self::form_fields( (int) $removal->id, 'record' );
			echo '<p><label for="' . esc_attr( $id . '-text' ) . '">' . esc_html__( 'Appeal of the owner (20 to 2000 characters)', 'arn-smart-site-utilities-for-elementor' ) . '</label><br>';
			echo '<textarea class="large-text" rows="4" required id="' . esc_attr( $id . '-text' ) . '" name="appeal" minlength="' . esc_attr( (string) ARNSMESU_Listings_Reports::MIN_TEXT ) . '" maxlength="' . esc_attr( (string) ARNSMESU_Listings_Reports::MAX_TEXT ) . '"></textarea></p>';
			self::button( __( 'Record the appeal', 'arn-smart-site-utilities-for-elementor' ), false );
			echo '</form>';
			return;
		}

		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Appeal of the owner', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . nl2br( esc_html( $removal->appeal_text ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Sent on', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( self::datetime( $removal->appeal_at ) ) . '</td></tr>';
		if ( 'open' !== $removal->appeal_status ) {
			echo '<tr><th scope="row">' . esc_html__( 'Outcome', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( 'reversed' === $removal->appeal_status ? __( 'Reversed: the listing was published again', 'arn-smart-site-utilities-for-elementor' ) : __( 'Upheld: the listing stays removed', 'arn-smart-site-utilities-for-elementor' ) ) . '</td></tr>';
			if ( '' !== (string) $removal->appeal_note ) {
				echo '<tr><th scope="row">' . esc_html__( 'Note to the owner', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . nl2br( esc_html( $removal->appeal_note ) ) . '</td></tr>';
			}
			echo '<tr><th scope="row">' . esc_html__( 'Decided by', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( self::person( (int) $removal->appeal_by ) . ', ' . self::datetime( $removal->appeal_decided_at ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( 'open' !== $removal->appeal_status ) {
			return;
		}

		echo '<form method="post" action="' . esc_url( $action ) . '">';
		self::form_fields( (int) $removal->id, 'appeal' );
		echo '<fieldset><legend>' . esc_html__( 'Decision on the appeal (required, taken by a person)', 'arn-smart-site-utilities-for-elementor' ) . '</legend>';
		$outcomes = array(
			'upheld'   => __( 'Uphold the removal: the listing stays removed', 'arn-smart-site-utilities-for-elementor' ),
			'reversed' => __( 'Reverse the removal: publish the listing again and take back the strike', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( $outcomes as $outcome => $label ) {
			echo '<p><input type="radio" required id="' . esc_attr( $id . '-' . $outcome ) . '" name="outcome" value="' . esc_attr( $outcome ) . '"> <label for="' . esc_attr( $id . '-' . $outcome ) . '">' . esc_html( $label ) . '</label></p>';
		}
		echo '</fieldset>';
		echo '<p><label for="' . esc_attr( $id . '-note' ) . '">' . esc_html__( 'Note to the owner (optional)', 'arn-smart-site-utilities-for-elementor' ) . '</label><br>';
		echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id . '-note' ) . '" name="note" maxlength="' . esc_attr( (string) ARNSMESU_Listings_Reports::MAX_DECISION ) . '"></textarea></p>';
		self::button( __( 'Decide the appeal', 'arn-smart-site-utilities-for-elementor' ), true );
		echo '</form>';
	}

	/**
	 * The submit button of a decision form (no ID: several forms share the screen).
	 *
	 * @param string $text    Text.
	 * @param bool   $primary Whether it is the main action.
	 * @return void
	 */
	private static function button( $text, $primary ) {
		echo '<p class="submit"><button type="submit" class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $text ) . '</button></p>';
	}

	/* Actions --------------------------------------------------------------------------- */

	/**
	 * A decision (admin-post.php): the nonce of the report, the capability of its type to
	 * edit others' posts and to edit the listing, then the decision and back to the report.
	 *
	 * @return void
	 */
	public static function handle_decide() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() follows with the report's own action.
		$report_id = isset( $_POST['report'] ) && is_numeric( $_POST['report'] ) ? (int) $_POST['report'] : 0;
		check_admin_referer( self::DECIDE_ACTION . '_' . $report_id );

		$row       = ARNSMESU_Listings_Reports::ready() ? ARNSMESU_Listings_Reports::row( $report_id ) : null;
		$post_type = $row ? get_post_type( (int) $row->post_id ) : false;
		$object    = $post_type ? get_post_type_object( $post_type ) : null;
		if ( ! $object || ! current_user_can( $object->cap->edit_others_posts ) || ! current_user_can( 'edit_post', (int) $row->post_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to decide this report.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}

		$user_id = get_current_user_id();
		switch ( self::posted( 'do' ) ) {
			case 'dismiss':
				$result = ARNSMESU_Listings_Reports::dismiss( $report_id, self::posted( 'note' ), '1' === self::posted( 'unfounded' ), $user_id );
				$done   = 'lst_report_dismissed';
				break;
			case 'remove':
				$result = ARNSMESU_Listings_Reports::remove( $report_id, self::posted( 'ground' ), self::posted( 'facts' ), self::posted( 'reference' ), $user_id );
				$done   = 'lst_report_removed';
				break;
			case 'appeal':
				$outcome = self::posted( 'outcome' );
				$result  = ARNSMESU_Listings_Reports::decide_appeal( $report_id, $outcome, self::posted( 'note' ), $user_id );
				$done    = 'reversed' === $outcome ? 'lst_report_reversed' : 'lst_report_upheld';
				break;
			case 'record':
				$result = ARNSMESU_Listings_Reports::appeal( $report_id, self::posted( 'appeal' ) );
				$done   = 'lst_report_appeal_recorded';
				break;
			case 'complaint':
				$outcome = self::posted( 'outcome' );
				$result  = ARNSMESU_Listings_Reports::decide_complaint( $report_id, $outcome, self::posted( 'note' ), $user_id );
				$done    = 'changed' === $outcome ? 'lst_report_complaint_changed' : 'lst_report_complaint_upheld';
				break;
			case 'lift_guest':
				$guest  = (string) get_post_meta( (int) $row->post_id, ARNSMESU_Listings::META_GUEST_EMAIL, true );
				$result = current_user_can( 'edit_users' ) && is_email( $guest ) ? ARNSMESU_Listings_Reports::lift_guest_suspension( $guest ) : new WP_Error( 'lst_report_denied' );
				$done   = 'lst_report_guest_lifted';
				break;
			default:
				$result = new WP_Error( 'lst_report_failed' );
				$done   = '';
		}
		$code = is_wp_error( $result ) ? $result->get_error_code() : $done;

		wp_safe_redirect(
			self::page_url(
				$post_type,
				array(
					'report'                                => $report_id,
					ARNSMESU_Listings_Reports::NOTICE_PARAM => $code,
				)
			)
		);
		exit;
	}

	/**
	 * A posted text (cleaned where it is used).
	 *
	 * @param string $key Field name.
	 * @return string
	 */
	private static function posted( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked in handle_decide(); each value is cleaned by the decision it is for.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
	}

	/* User profile -------------------------------------------------------------------------- */

	/**
	 * The strikes of a user and a suspension of posting, on another user's profile screen.
	 *
	 * @param WP_User $user User.
	 * @return void
	 */
	public static function profile_section( $user ) {
		if ( ! $user instanceof WP_User || ! current_user_can( 'edit_users' ) ) {
			return;
		}
		$strikes = ARNSMESU_Listings_Reports::strikes( $user->ID );
		$recent  = ARNSMESU_Listings_Reports::recent_strikes( $user->ID );
		$until   = ARNSMESU_Listings_Reports::suspended_until( $user->ID );
		if ( array() === $strikes && $until <= time() ) {
			return;
		}
		$dates = array();
		foreach ( $strikes as $time ) {
			$dates[] = self::date( $time );
		}

		echo '<h2>' . esc_html__( 'Listings: removals and suspension', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Removed listings', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>';
		if ( array() !== $dates ) {
			echo esc_html( implode( ', ', $dates ) );
			/* translators: %d: removals within the strike window. */
			echo '<p class="description">' . esc_html( sprintf( _n( '%d removal counts now (within the window of the Listings settings).', '%d removals count now (within the window of the Listings settings).', count( $recent ), 'arn-smart-site-utilities-for-elementor' ), count( $recent ) ) ) . '</p>';
		} else {
			esc_html_e( 'None', 'arn-smart-site-utilities-for-elementor' );
		}
		echo '</td></tr>';
		if ( $until > time() ) {
			echo '<tr><th scope="row">' . esc_html__( 'Posting suspended', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>';
			/* translators: %s: date the suspension ends. */
			echo '<p>' . esc_html( sprintf( __( 'This user cannot post listings until %s.', 'arn-smart-site-utilities-for-elementor' ), self::date( $until ) ) ) . '</p>';
			echo '<p><input type="checkbox" id="arnsmesu-lst-lift" name="arnsmesu_lst_lift" value="1"> <label for="arnsmesu-lst-lift">' . esc_html__( 'Lift the suspension now', 'arn-smart-site-utilities-for-elementor' ) . '</label></p>';
			wp_nonce_field( self::LIFT_ACTION . $user->ID, 'arnsmesu_lst_lift_nonce', false );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Lifts a suspension from the profile screen: administrators who can edit the user, with
	 * the nonce of the section.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public static function profile_save( $user_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce of the section is checked here.
		if ( empty( $_POST['arnsmesu_lst_lift'] ) || ! isset( $_POST['arnsmesu_lst_lift_nonce'] ) || ! is_string( $_POST['arnsmesu_lst_lift_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_key( wp_unslash( $_POST['arnsmesu_lst_lift_nonce'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! current_user_can( 'edit_users' ) || ! current_user_can( 'edit_user', (int) $user_id ) || ! wp_verify_nonce( $nonce, self::LIFT_ACTION . (int) $user_id ) ) {
			return;
		}
		ARNSMESU_Listings_Reports::lift_suspension( (int) $user_id );
	}

	/* Helpers ---------------------------------------------------------------------------- */

	/**
	 * Name of the person who decided.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function person( $user_id ) {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;
		/* translators: %d: user ID. */
		return $user ? $user->display_name : sprintf( __( 'User #%d', 'arn-smart-site-utilities-for-elementor' ), $user_id );
	}

	/**
	 * A date in the site's format.
	 *
	 * @param int $time Timestamp.
	 * @return string
	 */
	private static function date( $time ) {
		return (string) wp_date( (string) get_option( 'date_format' ), (int) $time );
	}

	/**
	 * A stored UTC time in the site's date and time format.
	 *
	 * @param string|null $datetime Y-m-d H:i:s (UTC).
	 * @return string
	 */
	public static function datetime( $datetime ) {
		$time = null !== $datetime && '' !== (string) $datetime ? strtotime( $datetime . ' UTC' ) : false;
		if ( false === $time ) {
			return '';
		}
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}
