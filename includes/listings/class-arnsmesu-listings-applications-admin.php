<?php
/**
 * Listings (VDX-F-072 b, package LF4): the "Applications" screens of careers mode.
 *
 * - "Applications" under the menu of each job type (edit.php?post_type=jb_job), with the
 *   number of new applications. Who may edit others' jobs of the type sees every
 *   application; while "jobs.resume_access" is "employer", the authors of jobs see the
 *   applications of their own jobs.
 * - The list (ARNSMESU_Listings_Applications_Table): views per status, a filter by job, the
 *   candidate, the job, the status, the date and the résumé download.
 * - The screen of an application: the candidate's details, the cover letter, the résumé
 *   download (admin-post.php?action=arnsmesu_application_file, never a file address) and
 *   the status form (new, reviewed, interview, rejected, hired), posted to admin-post.php
 *   with a nonce per application and checked with ARNSMESU_Listings_Applications::can_manage().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Applications_Admin {

	/** Page slug of the applications of a job type: the prefix and the post type. */
	const PAGE_PREFIX = 'arnsmesu-lst-applications-';

	/** admin-post.php action of a status change. */
	const STATUS_ACTION = 'arnsmesu_application_status';

	/**
	 * Hooks of the admin side (ARNSMESU_Listings_Applications::start() in wp-admin).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 20 );
		add_action( 'admin_post_' . self::STATUS_ACTION, array( __CLASS__, 'handle_status' ) );
	}

	/* Access ------------------------------------------------------------------------------ */

	/**
	 * The capability that opens the applications of a job type for a user: editing others'
	 * jobs, or — while authors may see the applications of their jobs — editing jobs.
	 *
	 * @param WP_Post_Type $object  Job type.
	 * @param int          $user_id User ID.
	 * @return string '' when the user may not open them.
	 */
	public static function capability( WP_Post_Type $object, $user_id ) {
		if ( user_can( $user_id, $object->cap->edit_others_posts ) ) {
			return $object->cap->edit_others_posts;
		}
		if ( ARNSMESU_Listings_Applications::employer_access() && user_can( $user_id, $object->cap->edit_posts ) ) {
			return $object->cap->edit_posts;
		}
		return '';
	}

	/**
	 * The author whose jobs a user sees: 0 (every job) for who may edit others' jobs, else
	 * the user.
	 *
	 * @param WP_Post_Type $object  Job type.
	 * @param int          $user_id User ID.
	 * @return int
	 */
	public static function employer_filter( WP_Post_Type $object, $user_id ) {
		return user_can( $user_id, 'manage_options' ) || user_can( $user_id, $object->cap->edit_others_posts ) ? 0 : (int) $user_id;
	}

	/* Menu ------------------------------------------------------------------------------ */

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
	 * Address of the applications screen of a job type.
	 *
	 * @param string $post_type Job type.
	 * @param array  $args      Query arguments (application, job, status …).
	 * @return string
	 */
	public static function page_url( $post_type, array $args = array() ) {
		$object = get_post_type_object( (string) $post_type );
		$parent = $object ? self::parent_slug( $object ) : 'edit.php?post_type=' . $post_type;
		return add_query_arg( array_merge( array( 'page' => self::PAGE_PREFIX . $post_type ), $args ), admin_url( $parent ) );
	}

	/**
	 * "Applications" under each job type menu, with the number of new applications.
	 *
	 * @return void
	 */
	public static function admin_menu() {
		// An admin page: the table is made here when it is missing (admin_init runs later).
		if ( ! ARNSMESU_Listings_Applications::ensure_table() ) {
			return;
		}
		$user_id = get_current_user_id();
		foreach ( ARNSMESU_Listings_Jobs::job_types() as $post_type ) {
			$object     = get_post_type_object( $post_type );
			$capability = $object ? self::capability( $object, $user_id ) : '';
			if ( '' === $capability ) {
				continue;
			}
			$counts = ARNSMESU_Listings_Applications::counts( $post_type, 0, self::employer_filter( $object, $user_id ) );
			add_submenu_page(
				self::parent_slug( $object ),
				esc_html__( 'Applications', 'arn-smart-site-utilities-for-elementor' ),
				esc_html__( 'Applications', 'arn-smart-site-utilities-for-elementor' ) . self::bubble( $counts['new'] ),
				$capability,
				self::PAGE_PREFIX . $post_type,
				array( __CLASS__, 'render_page' )
			);
		}
	}

	/**
	 * The count of new applications on the menu item.
	 *
	 * @param int $count New applications.
	 * @return string HTML; '' for none.
	 */
	private static function bubble( $count ) {
		$count = (int) $count;
		if ( $count < 1 ) {
			return '';
		}
		/* translators: %s: number of new applications. */
		$text = sprintf( _n( '%s new application', '%s new applications', $count, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $count ) );
		return ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count" aria-hidden="true">' . esc_html( number_format_i18n( $count ) ) . '</span><span class="screen-reader-text">' . esc_html( $text ) . '</span></span>';
	}

	/* Screens ---------------------------------------------------------------------------- */

	/**
	 * The job type of the shown screen.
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
		return in_array( $post_type, ARNSMESU_Listings_Jobs::job_types(), true ) ? $post_type : '';
	}

	/**
	 * A screen of applications: one application when "application" names one the user may
	 * handle, else the list.
	 *
	 * @return void
	 */
	public static function render_page() {
		$post_type = self::current_type();
		$object    = '' !== $post_type ? get_post_type_object( $post_type ) : null;
		$user_id   = get_current_user_id();
		if ( ! $object || '' === self::capability( $object, $user_id ) || ! ARNSMESU_Listings_Applications::ready() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to see these applications.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which application to show.
		$id  = isset( $_GET['application'] ) && is_numeric( $_GET['application'] ) ? (int) $_GET['application'] : 0;
		$row = $id > 0 ? ARNSMESU_Listings_Applications::row( $id ) : null;
		if ( $row ) {
			if ( get_post_type( (int) $row->job_id ) !== $post_type || ! ARNSMESU_Listings_Applications::can_manage( $row, $user_id ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to see this application.', 'arn-smart-site-utilities-for-elementor' ), 403 );
			}
			self::render_application( $row, $object );
			return;
		}
		self::render_list( $object, $user_id );
	}

	/**
	 * The list of the applications of a job type.
	 *
	 * @param WP_Post_Type $object  Job type.
	 * @param int          $user_id User ID.
	 * @return void
	 */
	private static function render_list( WP_Post_Type $object, $user_id ) {
		$table = new ARNSMESU_Listings_Applications_Table( $object->name, self::employer_filter( $object, $user_id ) );
		$table->prepare_items();
		$parts = wp_parse_url( self::page_url( $object->name ) );
		parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $hidden );

		echo '<div class="wrap">';
		/* translators: %s: plural name of the job type. */
		echo '<h1>' . esc_html( sprintf( __( 'Applications: %s', 'arn-smart-site-utilities-for-elementor' ), $object->labels->name ) ) . '</h1>';
		self::notice();
		echo '<p class="description">' . esc_html__( 'Applications sent from the job pages. Résumés are private files: they open only through the download links here, for the people who handle applications.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		$table->views();
		echo '<form method="get" action="' . esc_url( admin_url( isset( $parts['path'] ) ? basename( $parts['path'] ) : 'edit.php' ) ) . '">';
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( (string) $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		$table->display();
		echo '</form>';
		echo '</div>';
	}

	/**
	 * The notice a status change left after its redirect.
	 *
	 * @return void
	 */
	private static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks one of the fixed texts.
		$param   = ARNSMESU_Listings_Applications::NOTICE_PARAM;
		$code    = isset( $_GET[ $param ] ) && is_string( $_GET[ $param ] ) ? sanitize_key( wp_unslash( $_GET[ $param ] ) ) : '';
		$notices = array(
			'lst_apply_status_saved'   => array( 'success', __( 'The status was saved. The candidate was told by e-mail when that setting is on.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_apply_status_same'    => array( 'success', __( 'The application already had this status.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_apply_status_invalid' => array( 'error', __( 'Nothing was changed: choose a status.', 'arn-smart-site-utilities-for-elementor' ) ),
			'lst_apply_status_changed' => array( 'error', __( 'Nothing was changed: someone changed this application at the same time. Check its status and try again.', 'arn-smart-site-utilities-for-elementor' ) ),
		);
		if ( ! isset( $notices[ $code ] ) ) {
			return;
		}
		echo '<div class="notice notice-' . esc_attr( $notices[ $code ][0] ) . '" role="' . ( 'error' === $notices[ $code ][0] ? 'alert' : 'status' ) . '"><p>' . esc_html( $notices[ $code ][1] ) . '</p></div>';
	}

	/**
	 * The screen of one application.
	 *
	 * @param object       $row    Application.
	 * @param WP_Post_Type $object Job type.
	 * @return void
	 */
	private static function render_application( $row, WP_Post_Type $object ) {
		$job  = get_post( (int) $row->job_id );
		$file = ARNSMESU_Listings_Applications::file_url( $row );
		$id   = 'arnsmesu-lst-application-' . (int) $row->id;

		echo '<div class="wrap">';
		/* translators: %d: application number. */
		echo '<h1>' . esc_html( sprintf( __( 'Application #%d', 'arn-smart-site-utilities-for-elementor' ), (int) $row->id ) ) . '</h1>';
		/* translators: %s: plural name of the job type. */
		echo '<p><a href="' . esc_url( self::page_url( $object->name ) ) . '">' . esc_html( sprintf( __( '← All applications: %s', 'arn-smart-site-utilities-for-elementor' ), $object->labels->name ) ) . '</a></p>';
		self::notice();

		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Job', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>';
		if ( $job ) {
			echo '<strong>' . esc_html( get_the_title( $job ) ) . '</strong>';
			$edit = get_edit_post_link( $job->ID );
			if ( $edit ) {
				echo ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
			}
		} else {
			echo esc_html( '#' . (int) $row->job_id );
		}
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Name', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( $row->name ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ) . '</th><td><a href="' . esc_url( 'mailto:' . $row->email ) . '">' . esc_html( $row->email ) . '</a></td></tr>';
		if ( '' !== (string) $row->phone ) {
			echo '<tr><th scope="row">' . esc_html__( 'Phone', 'arn-smart-site-utilities-for-elementor' ) . '</th><td><span dir="ltr">' . esc_html( $row->phone ) . '</span></td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Cover letter', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . ( '' !== (string) $row->message ? nl2br( esc_html( $row->message ) ) : esc_html__( 'None', 'arn-smart-site-utilities-for-elementor' ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Résumé', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>';
		if ( '' !== $file && '' !== ARNSMESU_Listings_Applications::file_path( $row ) ) {
			/* translators: %s: file name of the résumé. */
			echo '<a class="button" href="' . esc_url( $file ) . '">' . esc_html( sprintf( __( 'Download %s', 'arn-smart-site-utilities-for-elementor' ), $row->file_name ) ) . '</a>';
		} else {
			esc_html_e( 'The file is missing.', 'arn-smart-site-utilities-for-elementor' );
		}
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Sent on', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( self::datetime( $row->created_at ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Account', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>';
		$candidate = (int) $row->user_id > 0 ? get_userdata( (int) $row->user_id ) : false;
		echo esc_html( $candidate ? $candidate->display_name : __( 'Sent without an account', 'arn-smart-site-utilities-for-elementor' ) );
		echo '</td></tr>';
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Status', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::STATUS_ACTION ) . '">';
		echo '<input type="hidden" name="application" value="' . esc_attr( (string) (int) $row->id ) . '">';
		wp_nonce_field( self::STATUS_ACTION . '_' . (int) $row->id );
		echo '<p><label for="' . esc_attr( $id . '-status' ) . '">' . esc_html__( 'Status of the application', 'arn-smart-site-utilities-for-elementor' ) . '</label><br>';
		echo '<select id="' . esc_attr( $id . '-status' ) . '" name="status" aria-describedby="' . esc_attr( $id . '-status-help' ) . '">';
		foreach ( ARNSMESU_Listings_Applications::statuses() as $status => $label ) {
			echo '<option value="' . esc_attr( $status ) . '"' . selected( (string) $row->status, $status, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<p class="description" id="' . esc_attr( $id . '-status-help' ) . '">' . esc_html__( 'The candidate gets an e-mail about a new status while "E-mail candidates when the status of their application changes" is on (Smart Features → Listings).', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__( 'Save the status', 'arn-smart-site-utilities-for-elementor' ) . '</button></p>';
		echo '</form>';
		echo '</div>';
	}

	/* Actions --------------------------------------------------------------------------- */

	/**
	 * A status change (admin-post.php): the nonce of the application and can_manage(), then
	 * back to the application.
	 *
	 * @return void
	 */
	public static function handle_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() follows with the application's own action.
		$id = isset( $_POST['application'] ) && is_numeric( $_POST['application'] ) ? (int) $_POST['application'] : 0;
		check_admin_referer( self::STATUS_ACTION . '_' . $id );
		$row = ARNSMESU_Listings_Applications::ready() ? ARNSMESU_Listings_Applications::row( $id ) : null;
		if ( ! $row || ! ARNSMESU_Listings_Applications::can_manage( $row, get_current_user_id() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change this application.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked above.
		$status = isset( $_POST['status'] ) && is_string( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$result = ARNSMESU_Listings_Applications::set_status( $id, $status );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
		} else {
			$code = $result ? 'lst_apply_status_saved' : 'lst_apply_status_same';
		}
		wp_safe_redirect(
			self::page_url(
				(string) get_post_type( (int) $row->job_id ),
				array(
					'application'                                => $id,
					ARNSMESU_Listings_Applications::NOTICE_PARAM => $code,
				)
			)
		);
		exit;
	}

	/* Helpers ---------------------------------------------------------------------------- */

	/**
	 * A stored UTC time in the site's date and time format.
	 *
	 * @param string|null $datetime Y-m-d H:i:s (UTC).
	 * @return string
	 */
	public static function datetime( $datetime ) {
		$time = ARNSMESU_Listings_Applications::time_of( $datetime );
		if ( $time < 1 ) {
			return '';
		}
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}
}
