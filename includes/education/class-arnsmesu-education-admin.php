<?php
/**
 * Education: the module's tab in ARN Utilities → Smart Features (its settings,
 * arnsmesu_settings['education']) and the Education screen (ARN Utilities → Education).
 *
 * The screen has the plugin's product header and its notices, then the section tabs and the
 * tab's cards: Intakes (the intakes of a course with their dates, prices and statuses; adding,
 * changing and deleting one) and Enrolments (the list with its filters and the WooCommerce order
 * of each). Every change is a POST to admin-post.php with its own nonce and the capability
 * arnvx_manage_education (administrators have it, ARNSMESU_Education::grant_cap()); the result
 * comes back as a notice. The screen works while the module is off, so a site that closed its
 * courses still sees its enrolments.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Admin {

	/** Admin page slug (menu() adds it under ARN Utilities). */
	const PAGE = 'arn-smart-site-utilities-for-elementor-education';

	/** admin-post action of every change on the screen. */
	const ACTION = 'arnsmesu_ed_admin';

	/** Rows per page of the enrolment list. */
	const PER_PAGE = 50;

	/** Most courses offered in the selects. */
	const MAX_COURSES = 300;

	/**
	 * Hooks of the screen (admin only).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * The Education page under ARN Utilities.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( 'arn-smart-site-utilities-for-elementor', __( 'Education', 'arn-smart-site-utilities-for-elementor' ), __( 'Education', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education::CAP, self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	/**
	 * Address of the screen.
	 *
	 * @param array $args Query arguments (tab, filters …).
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The plugin's admin styles and the screen's own on the screen and on the course and
	 * instructor edit screens.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$editor = $screen && 'post' === $screen->base && in_array( $screen->post_type, array( ARNSMESU_Education_Post_Types::COURSE, ARNSMESU_Education_Post_Types::INSTRUCTOR ), true );
		if ( false === strpos( (string) $hook, self::PAGE ) && ! $editor ) {
			return;
		}
		if ( ! $editor ) {
			wp_enqueue_style( 'arnsmesu-admin', ARNSMESU_URL . 'assets/css/admin.css', array(), ARNSMESU_VERSION );
		}
		wp_enqueue_style( 'arnsmesu-education-admin', ARNSMESU_URL . 'assets/css/education-admin.css', $editor ? array() : array( 'arnsmesu-admin' ), ARNSMESU_VERSION );
	}

	/* Settings panel (Smart Features → Education) --------------------------------------------- */

	/**
	 * The name of the module's tab under Smart Features (smart-features-education) and the title of its panel.
	 *
	 * @return string
	 */
	public static function tab_label() {
		return __( 'Education', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Cleans the submitted settings (the settings sanitizer calls it). The panel's form
	 * (fields_present) sets every value; a write without the panel's fields (the setup wizard's
	 * feature) sets only the switch it carries ("enabled"); without any (null, or another screen's
	 * save) the saved values stay.
	 *
	 * @param array|null $input    The posted arnsmesu_settings['education'], null when the save did not carry it.
	 * @param array      $previous The stored arnsmesu_settings['education'].
	 * @return array
	 */
	public static function sanitize( $input, $previous ) {
		$defaults = ARNSMESU_Education::default_settings();
		$old      = is_array( $previous ) ? array_intersect_key( wp_parse_args( $previous, $defaults ), $defaults ) : $defaults;
		if ( ! is_array( $input ) ) {
			return $old;
		}
		if ( empty( $input['fields_present'] ) ) {
			if ( array_key_exists( 'enabled', $input ) ) {
				$old['enabled'] = ARNSMESU_Tool_UI::flag( $input, 'enabled' ) ? true : false;
			}
			return $old;
		}
		$given = isset( $input['retention_days'] ) && is_scalar( $input['retention_days'] ) && '' !== trim( (string) $input['retention_days'] );
		$page  = isset( $input['application_form'] ) && is_scalar( $input['application_form'] ) ? absint( $input['application_form'] ) : 0;

		$clean                     = $old;
		$clean['enabled']          = ARNSMESU_Tool_UI::flag( $input, 'enabled' ) ? true : false;
		$clean['retention_days']   = $given ? max( 0, min( 3650, absint( $input['retention_days'] ) ) ) : 0;
		$clean['application_form'] = $page > 0 && 'page' === get_post_type( $page ) ? $page : 0;
		return $clean;
	}

	/**
	 * The panel in Smart Features (tab "Education").
	 *
	 * @param array $settings Plugin settings.
	 * @return void
	 */
	public static function render_panel( array $settings ) {
		$s     = ARNSMESU_Education::settings( $settings );
		$tool  = ARNSMESU_Education::TOOL;
		$pages = get_pages(
			array(
				'post_status' => array( 'publish', 'draft', 'private' ),
				'sort_column' => 'post_title',
			)
		);
		ARNSMESU_Tool_UI::panel_open( 'smart-features-' . $tool, self::tab_label(), __( 'Courses with intakes and instructors, a filtered course catalogue, an "Apply" link to your course application form, and enrolment at one price per course or intake. Online enrolment needs WooCommerce.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<input type="hidden" name="' . esc_attr( ARNSMESU_Tool_UI::name( $tool, 'fields_present' ) ) . '" value="1">';
		ARNSMESU_Tool_UI::toggle( $tool, 'enabled', __( 'Enable courses and enrolment', 'arn-smart-site-utilities-for-elementor' ), $s );
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-ed-retention-days"><strong><?php esc_html_e( 'Erase student names and e-mail addresses this many days after an enrolment ended', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
			<input type="number" id="arnsmesu-ed-retention-days" min="0" max="3650" step="1" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( $tool, 'retention_days' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['retention_days'] ); ?>" aria-describedby="arnsmesu-ed-retention-days-help">
			<p class="description" id="arnsmesu-ed-retention-days-help"><?php esc_html_e( '0 keeps them. An enrolment ends when it is cancelled or when its intake ends; the enrolment stays as an anonymous record. Enrolments never paid lose them after 30 days.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<div class="arnsmesu-field">
			<label for="arnsmesu-ed-application-form"><strong><?php esc_html_e( 'Page of the course application form', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
			<select id="arnsmesu-ed-application-form" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( $tool, 'application_form' ) ); ?>" aria-describedby="arnsmesu-ed-application-form-help">
				<option value="0"><?php esc_html_e( 'None (no "Apply" link)', 'arn-smart-site-utilities-for-elementor' ); ?></option>
				<?php foreach ( is_array( $pages ) ? $pages : array() as $page ) : ?>
					<option value="<?php echo esc_attr( (string) (int) $page->ID ); ?>" <?php selected( (int) $s['application_form'], (int) $page->ID ); ?>><?php echo esc_html( wp_strip_all_tags( get_the_title( $page ) ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description" id="arnsmesu-ed-application-form-help"><?php esc_html_e( 'Courses that take applications link to this page. Put an ARN Form on it with your questions, and add two hidden fields with the source "Address parameter": ed_course (the course) and ed_intake (the intake). Do not ask for files.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<?php
		echo '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Intakes and enrolments', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
		ARNSMESU_Tool_UI::panel_close();
	}

	/* The Education screen ------------------------------------------------------------------- */

	/**
	 * Tabs of the screen: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'intakes'     => __( 'Intakes', 'arn-smart-site-utilities-for-elementor' ),
			'enrollments' => __( 'Enrolments', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The Education screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! ARNSMESU_Education::can_manage() ) {
			return;
		}
		ARNSMESU_Education_Schema::admin_upgrade();
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'intakes'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'intakes';
		?>
		<div class="wrap arnsmesu-admin arnsmesu-admin--shell arnsmesu-ed-admin">
			<header class="arnsmesu-product-header">
				<div class="arnsmesu-product-header__brand">
					<img src="<?php echo esc_url( ARNSMESU_URL . 'assets/images/vendix-logo-white.png' ); ?>" alt="<?php esc_attr_e( 'Site Utilities by ARN Smart', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<div>
						<h1><?php esc_html_e( 'Education', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
						<p><?php esc_html_e( 'The intakes of your courses and the students who enrolled.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php self::render_notices(); ?>
			<nav class="arnsmesu-ed-tabs" aria-label="<?php esc_attr_e( 'Education sections', 'arn-smart-site-utilities-for-elementor' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( array( 'tab' => $key ) ) ); ?>" class="arnsmesu-ed-tabs__item"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="arnsmesu-settings-form arnsmesu-ed-body">
				<?php
				if ( ! ARNSMESU_Education_Schema::ready() ) {
					echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>' . esc_html__( 'The education tables could not be created. Check that the database user may create tables, then open this screen again.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
				} elseif ( 'enrollments' === $tab ) {
					self::render_enrollments();
				} else {
					self::render_intakes();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * The courses for a select: original ID => title.
	 *
	 * @return array<int,string>
	 */
	public static function course_options() {
		$options = array();
		$posts   = get_posts(
			array(
				'post_type'        => ARNSMESU_Education_Post_Types::COURSE,
				'post_status'      => array( 'publish', 'draft', 'private', 'future', 'pending' ),
				'numberposts'      => self::MAX_COURSES,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);
		foreach ( $posts as $post ) {
			$original = ARNSMESU_Education_Post_Types::original_id( (int) $post->ID );
			if ( ! isset( $options[ $original ] ) ) {
				$options[ $original ] = wp_strip_all_tags( get_the_title( $original ) );
			}
		}
		return $options;
	}

	/**
	 * A select of the courses.
	 *
	 * @param string $id       Field ID.
	 * @param string $name     Field name.
	 * @param int    $selected Chosen course.
	 * @param string $empty    Text of the empty choice ('' for none).
	 * @param array  $courses  course_options().
	 * @return void
	 */
	private static function course_select( $id, $name, $selected, $empty, array $courses ) {
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		if ( '' !== $empty ) {
			echo '<option value="0">' . esc_html( $empty ) . '</option>';
		}
		foreach ( $courses as $course_id => $title ) {
			echo '<option value="' . esc_attr( (string) $course_id ) . '" ' . selected( (int) $selected, (int) $course_id, false ) . '>' . esc_html( $title ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * The Intakes tab: the course filter, the intake form (new or the one being changed) and the
	 * intakes of the course.
	 *
	 * @return void
	 */
	private static function render_intakes() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$course = isset( $_GET['course'] ) ? absint( wp_unslash( $_GET['course'] ) ) : 0;
		$edit   = isset( $_GET['edit'] ) ? ARNSMESU_Education_Intakes::get( absint( wp_unslash( $_GET['edit'] ) ) ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$courses = self::course_options();
		$course  = $edit ? $edit['course_id'] : $course;
		$back    = self::url( array_filter( array( 'tab' => 'intakes', 'course' => $course ) ) );
		if ( ! $courses ) {
			echo '<div class="arnsmesu-panel arnsmesu-ed-card"><p>' . esc_html__( 'No courses yet. Add a course under Courses first, then its intakes here.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
			return;
		}
		?>
		<div class="arnsmesu-panel arnsmesu-ed-card arnsmesu-ed-filters">
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<input type="hidden" name="tab" value="intakes">
				<label for="arnsmesu-ed-intake-course-filter"><span><?php esc_html_e( 'Course', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
				<?php self::course_select( 'arnsmesu-ed-intake-course-filter', 'course', $course, __( 'Choose a course', 'arn-smart-site-utilities-for-elementor' ), $courses ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Show intakes', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</form>
		</div>
		<div class="arnsmesu-panel arnsmesu-ed-card">
			<h2><?php echo esc_html( $edit ? __( 'Change the intake', 'arn-smart-site-utilities-for-elementor' ) : __( 'Add an intake', 'arn-smart-site-utilities-for-elementor' ) ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-ed-intake-form">
				<?php self::form_fields( 'save_intake', $back ); ?>
				<input type="hidden" name="intake" value="<?php echo esc_attr( (string) ( $edit ? $edit['id'] : 0 ) ); ?>">
				<label><span><?php esc_html_e( 'Course', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<?php self::course_select( 'arnsmesu-ed-intake-course', 'course_id', $course, '', $courses ); ?></label>
				<label><span><?php esc_html_e( 'Name (empty: the dates)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="text" maxlength="190" name="label" value="<?php echo esc_attr( $edit ? $edit['label'] : '' ); ?>"></label>
				<label><span><?php esc_html_e( 'Starts', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="date" name="start_date" required value="<?php echo esc_attr( $edit ? (string) $edit['start_date'] : '' ); ?>"></label>
				<label><span><?php esc_html_e( 'Ends (empty: no end date)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="date" name="end_date" value="<?php echo esc_attr( $edit ? (string) $edit['end_date'] : '' ); ?>"></label>
				<label><span><?php esc_html_e( 'Price (empty: the course\'s price)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="text" inputmode="decimal" name="price" value="<?php echo esc_attr( $edit && null !== $edit['price'] ? (string) $edit['price'] : '' ); ?>"></label>
				<label><span><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="status">
						<?php foreach ( ARNSMESU_Education_Intakes::STATUSES as $status ) : ?>
							<?php if ( in_array( $status, ARNSMESU_Education_Intakes::EDITABLE, true ) || ( $edit && $status === $edit['status'] ) ) : ?>
								<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $edit ? $edit['status'] : 'open', $status ); ?>><?php echo esc_html( ARNSMESU_Education_Intakes::status_label( $status ) ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select></label>
				<label class="arnsmesu-ed-wide"><span><?php esc_html_e( 'Schedule (days and times, shown on the course page)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<textarea name="schedule" rows="3" class="large-text" maxlength="<?php echo esc_attr( (string) ARNSMESU_Education_Intakes::MAX_SCHEDULE ); ?>"><?php echo esc_textarea( $edit ? $edit['schedule'] : '' ); ?></textarea></label>
				<p class="arnsmesu-ed-wide">
					<button type="submit" class="button button-primary"><?php echo esc_html( $edit ? __( 'Save the intake', 'arn-smart-site-utilities-for-elementor' ) : __( 'Add the intake', 'arn-smart-site-utilities-for-elementor' ) ); ?></button>
					<?php if ( $edit ) : ?>
						<a class="button" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Cancel', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					<?php endif; ?>
				</p>
			</form>
		</div>
		<?php if ( $course > 0 ) : ?>
			<?php $intakes = ARNSMESU_Education_Intakes::for_course( $course ); ?>
			<div class="arnsmesu-panel arnsmesu-ed-card">
				<h2>
					<?php
					/* translators: %s: course title. */
					echo esc_html( sprintf( __( 'Intakes of %s', 'arn-smart-site-utilities-for-elementor' ), isset( $courses[ $course ] ) ? $courses[ $course ] : '' ) );
					?>
				</h2>
				<?php if ( ! $intakes ) : ?>
					<p><?php esc_html_e( 'No intakes: the course is sold at its own price, without dates.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php else : ?>
					<div class="arnsmesu-ed-table-wrap">
						<table class="widefat striped arnsmesu-ed-list">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Intake', 'arn-smart-site-utilities-for-elementor' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Dates', 'arn-smart-site-utilities-for-elementor' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Price', 'arn-smart-site-utilities-for-elementor' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $intakes as $intake ) : ?>
									<tr>
										<td><?php echo esc_html( ARNSMESU_Education_Intakes::label( $intake ) ); ?></td>
										<td><?php echo esc_html( ARNSMESU_Education_Intakes::dates( $intake ) ); ?></td>
										<td><?php echo esc_html( null !== $intake['price'] ? ARNSMESU_Education::money( $intake['price'] ) : __( 'The course\'s price', 'arn-smart-site-utilities-for-elementor' ) ); ?></td>
										<td><?php echo esc_html( ARNSMESU_Education_Intakes::status_label( $intake['status'] ) ); ?></td>
										<td class="arnsmesu-ed-actions">
											<a class="button button-small" href="<?php echo esc_url( self::url( array( 'tab' => 'intakes', 'edit' => $intake['id'] ) ) ); ?>"><?php esc_html_e( 'Change', 'arn-smart-site-utilities-for-elementor' ); ?></a>
											<a class="button button-small" href="<?php echo esc_url( self::url( array( 'tab' => 'enrollments', 'course' => $course, 'intake' => $intake['id'] ) ) ); ?>"><?php esc_html_e( 'Enrolments', 'arn-smart-site-utilities-for-elementor' ); ?></a>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
												<?php self::form_fields( 'delete_intake', $back ); ?>
												<input type="hidden" name="intake" value="<?php echo esc_attr( (string) $intake['id'] ); ?>">
												<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'arn-smart-site-utilities-for-elementor' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * The filters of the enrolment list from the address.
	 *
	 * @return array course, intake, status, search, paged.
	 */
	private static function enrollment_filter() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters of the list.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$filter = array(
			'course' => isset( $_GET['course'] ) ? absint( wp_unslash( $_GET['course'] ) ) : 0,
			'intake' => isset( $_GET['intake'] ) ? absint( wp_unslash( $_GET['intake'] ) ) : 0,
			'status' => in_array( $status, ARNSMESU_Education_Enrollments::STATUSES, true ) ? $status : '',
			'search' => isset( $_GET['s'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['s'] ) ), 0, 190 ) : '',
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $filter;
	}

	/**
	 * The Enrolments tab: filters, the list and the order links.
	 *
	 * @return void
	 */
	private static function render_enrollments() {
		$filter  = self::enrollment_filter();
		$found   = ARNSMESU_Education_Enrollments::list_rows( array_merge( $filter, array( 'per_page' => self::PER_PAGE ) ) );
		$courses = self::course_options();
		$intakes = $filter['course'] > 0 ? ARNSMESU_Education_Intakes::for_course( $filter['course'] ) : array();
		?>
		<div class="arnsmesu-panel arnsmesu-ed-card arnsmesu-ed-filters">
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<input type="hidden" name="tab" value="enrollments">
				<label><span><?php esc_html_e( 'Course', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<?php self::course_select( 'arnsmesu-ed-enrollment-course', 'course', $filter['course'], __( 'All courses', 'arn-smart-site-utilities-for-elementor' ), $courses ); ?></label>
				<?php if ( $intakes ) : ?>
					<label><span><?php esc_html_e( 'Intake', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						<select name="intake">
							<option value="0"><?php esc_html_e( 'All intakes', 'arn-smart-site-utilities-for-elementor' ); ?></option>
							<?php foreach ( $intakes as $intake ) : ?>
								<option value="<?php echo esc_attr( (string) $intake['id'] ); ?>" <?php selected( $filter['intake'], $intake['id'] ); ?>><?php echo esc_html( ARNSMESU_Education_Intakes::label( $intake ) ); ?></option>
							<?php endforeach; ?>
						</select></label>
				<?php endif; ?>
				<label><span><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="status">
						<option value=""><?php esc_html_e( 'All statuses', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( ARNSMESU_Education_Enrollments::STATUSES as $status ) : ?>
							<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $filter['status'], $status ); ?>><?php echo esc_html( ARNSMESU_Education_Enrollments::status_label( $status ) ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label><span><?php esc_html_e( 'Name or e-mail', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="search" name="s" value="<?php echo esc_attr( $filter['search'] ); ?>"></label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</form>
		</div>
		<div class="arnsmesu-panel arnsmesu-ed-card">
			<?php if ( ! $found['rows'] ) : ?>
				<p><?php esc_html_e( 'No enrolments found.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<div class="arnsmesu-ed-table-wrap">
					<table class="widefat striped arnsmesu-ed-list">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Number', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Date', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Student', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Course', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Price', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Order', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $found['rows'] as $row ) : ?>
								<?php self::render_enrollment( $row ); ?>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php self::render_pages( $found['total'], $filter ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One row of the enrolment list.
	 *
	 * @param array $row Enrolment.
	 * @return void
	 */
	private static function render_enrollment( array $row ) {
		$date  = null !== $row['paid_utc'] ? $row['paid_utc'] : $row['created_gmt'];
		$order = $row['wc_order_id'] > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( $row['wc_order_id'] ) : null;
		?>
		<tr>
			<td><?php echo esc_html( '#' . $row['id'] ); ?></td>
			<td><?php echo esc_html( wp_date( (string) get_option( 'date_format', 'F j, Y' ), (int) strtotime( $date . ' UTC' ) ) ); ?></td>
			<td>
				<?php echo esc_html( '' !== (string) $row['student_name'] ? (string) $row['student_name'] : __( '(erased)', 'arn-smart-site-utilities-for-elementor' ) ); ?>
				<?php if ( '' !== (string) $row['email'] ) : ?>
					<br><span class="description"><?php echo esc_html( (string) $row['email'] ); ?></span>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( ARNSMESU_Education_Enrollments::subject( $row ) ); ?></td>
			<td><?php echo esc_html( ARNSMESU_Education::money( $row['price'], (string) $row['currency'] ) ); ?></td>
			<td><span class="arnsmesu-ed-badge is-<?php echo esc_attr( (string) $row['status'] ); ?>"><?php echo esc_html( ARNSMESU_Education_Enrollments::status_label( (string) $row['status'] ) ); ?></span></td>
			<td>
				<?php if ( $order ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">
						<?php
						/* translators: %s: WooCommerce order number. */
						echo esc_html( sprintf( __( 'Order %s', 'arn-smart-site-utilities-for-elementor' ), $order->get_order_number() ) );
						?>
					</a>
				<?php else : ?>
					—
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Previous and next page links of the enrolment list.
	 *
	 * @param int   $total  Enrolments found.
	 * @param array $filter enrollment_filter().
	 * @return void
	 */
	private static function render_pages( $total, array $filter ) {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages <= 1 ) {
			return;
		}
		$args = array_filter( array_merge( array( 'tab' => 'enrollments' ), $filter ) );
		echo '<nav class="arnsmesu-ed-pages" aria-label="' . esc_attr__( 'Pages of the list', 'arn-smart-site-utilities-for-elementor' ) . '">';
		if ( $filter['paged'] > 1 ) {
			echo '<a class="button" href="' . esc_url( self::url( array_merge( $args, array( 'paged' => $filter['paged'] - 1 ) ) ) ) . '">' . esc_html__( 'Previous', 'arn-smart-site-utilities-for-elementor' ) . '</a> ';
		}
		/* translators: 1: current page, 2: number of pages. */
		echo '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'arn-smart-site-utilities-for-elementor' ), $filter['paged'], $pages ) ) . '</span>';
		if ( $filter['paged'] < $pages ) {
			echo ' <a class="button" href="' . esc_url( self::url( array_merge( $args, array( 'paged' => $filter['paged'] + 1 ) ) ) ) . '">' . esc_html__( 'Next', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * admin-post: every change of the screen (nonce per action, capability).
	 *
	 * @return void
	 */
	public static function handle() {
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce of this action is checked on the next line.
		if ( ! ARNSMESU_Education::can_manage() || ! check_admin_referer( self::ACTION . '_' . $do ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		ARNSMESU_Education_Schema::admin_upgrade();
		$back   = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : self::url();
		$intake = isset( $_POST['intake'] ) ? absint( wp_unslash( $_POST['intake'] ) ) : 0;
		if ( 'save_intake' === $do ) {
			$result = ARNSMESU_Education_Intakes::save(
				array(
					'course_id'  => isset( $_POST['course_id'] ) ? absint( wp_unslash( $_POST['course_id'] ) ) : 0,
					'label'      => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
					'start_date' => isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '',
					'end_date'   => isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '',
					'schedule'   => isset( $_POST['schedule'] ) ? sanitize_textarea_field( wp_unslash( $_POST['schedule'] ) ) : '',
					'price'      => isset( $_POST['price'] ) ? sanitize_text_field( wp_unslash( $_POST['price'] ) ) : '',
					'status'     => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'open',
				),
				$intake
			);
			$message = $intake > 0 ? __( 'The intake was saved.', 'arn-smart-site-utilities-for-elementor' ) : __( 'The intake was added.', 'arn-smart-site-utilities-for-elementor' );
			if ( ! is_wp_error( $result ) ) {
				$saved = ARNSMESU_Education_Intakes::get( $result );
				$back  = self::url(
					array(
						'tab'    => 'intakes',
						'course' => $saved ? $saved['course_id'] : 0,
					)
				);
			}
		} elseif ( 'delete_intake' === $do ) {
			$result  = ARNSMESU_Education_Intakes::delete( $intake );
			$message = __( 'The intake was deleted.', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$result  = new WP_Error( 'education_action', __( 'Unknown action.', 'arn-smart-site-utilities-for-elementor' ) );
			$message = '';
		}
		self::notice( is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : $message );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * The fields of an action form: the action, its nonce and the address to come back to.
	 *
	 * @param string $do   Action.
	 * @param string $back Address after the change.
	 * @return void
	 */
	private static function form_fields( $do, $back ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		echo '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
		wp_nonce_field( self::ACTION . '_' . $do );
	}

	/**
	 * The screen's notices: the module switched off and the result of the last change.
	 *
	 * @return void
	 */
	private static function render_notices() {
		if ( ! ARNSMESU_Education::enabled( ARNSMESU_Admin::get_settings() ) ) {
			echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>';
			printf(
				/* translators: %s: link to Smart Features. */
				esc_html__( 'Education is switched off: the course pages, the catalogue and enrolment are not shown. Switch it on in %s.', 'arn-smart-site-utilities-for-elementor' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=arn-smart-site-utilities-for-elementor-smart-features' ) ) . '">' . esc_html__( 'Smart Features → Education', 'arn-smart-site-utilities-for-elementor' ) . '</a>'
			);
			echo '</p></div>';
		}
		$key    = self::notice_key();
		$notice = get_transient( $key );
		if ( is_array( $notice ) && isset( $notice['type'], $notice['text'] ) && '' !== $notice['text'] ) {
			delete_transient( $key );
			$error = 'error' === $notice['type'];
			echo '<div class="' . esc_attr( $error ? 'arnsmesu-notice arnsmesu-notice--warning' : 'arnsmesu-notice' ) . '" role="' . ( $error ? 'alert' : 'status' ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>';
		}
	}

	/**
	 * Keeps the result of a change for the next view of the screen.
	 *
	 * @param string $type success or error.
	 * @param string $text Message.
	 * @return void
	 */
	private static function notice( $type, $text ) {
		set_transient(
			self::notice_key(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Transient of the current user's notice.
	 *
	 * @return string
	 */
	private static function notice_key() {
		return 'arnsmesu_ed_notice_' . get_current_user_id();
	}
}
