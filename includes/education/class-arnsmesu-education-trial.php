<?php
/**
 * Education: the trial lesson on the one Calendar of the bookings module (VDX-F-083 e, wave e9;
 * bilet-e/ONERI.md K36, 12.3 C-5).
 *
 * The booking itself stays in the bookings module (its form, its free times and its engine on the
 * Calendar, ARNSMESU_Bookings_Calendar). This class keeps which service is the trial lesson and
 * where it is offered:
 * - the setup wizard's step "trial_lessons_setup" (apply()) writes the "Trial lesson" service
 *   through ARNSMESU_Bookings_Catalog (free, 30 minutes, one student, booked at least 12 hours and
 *   at most 30 days ahead; the Calendar gives it) and, on a site without opening hours, the hours
 *   of HOURS. Its ID is kept in the option arnvx_ed_trial_service, which ARN Smart Vendix reads
 *   too, so the trial lesson stays when the site changes edition. A second run writes no second
 *   service; a trial lesson the Calendar does not give yet (one of ARN Smart Vendix) is given by
 *   it from then on;
 * - Undo setup of that apply (the action arnsmesu/setup/undone with the time of its backup, kept
 *   in the option arnsmesu_ed_trial_setup) removes the service when nobody changed it (through
 *   ARNSMESU_Bookings_Catalog::delete_service(): one an appointment uses is switched off), clears
 *   the opening hours it wrote when they are still those, and puts the option back;
 * - a course page offers "Book a trial lesson" after the course box: the bookings module's form
 *   (ARNSMESU_Bookings_Front::render()) with the trial lesson chosen, while that module runs here
 *   and the service can be booked online. The course's "Trial lesson" box hides it on one course
 *   (course meta _arnvx_ed_no_trial, read on the course of the default language; ARN Smart Vendix
 *   reads the same meta).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Trial {

	/** Option (autoloaded, read on course pages; shared with ARN Smart Vendix): the trial lesson's service. */
	const OPTION = 'arnvx_ed_trial_service';

	/** Option (not autoloaded): what the setup step wrote in the apply of one backup, for Undo setup. */
	const SETUP_OPTION = 'arnsmesu_ed_trial_setup';

	/** Course meta (shared with ARN Smart Vendix): '1' when the course page does not offer the trial lesson. */
	const META_NO_TRIAL = '_arnvx_ed_no_trial';

	/** Nonce of the course box (its fields are posted as arnsmesu_ed_trial[…]). */
	const NONCE = 'arnsmesu_ed_trial_box';

	/** Opening hours the step writes on a site without any (weekday => rows). */
	const HOURS = array(
		1 => array(
			array(
				'start' => '10:00',
				'end'   => '18:00',
			),
		),
		2 => array(
			array(
				'start' => '10:00',
				'end'   => '18:00',
			),
		),
		3 => array(
			array(
				'start' => '10:00',
				'end'   => '18:00',
			),
		),
		4 => array(
			array(
				'start' => '10:00',
				'end'   => '18:00',
			),
		),
		5 => array(
			array(
				'start' => '10:00',
				'end'   => '18:00',
			),
		),
	);

	/** @var bool Whether this request drew the trial lesson of the course page. */
	private static $drawn = false;

	/**
	 * Hooks Undo setup (whether or not the module is on: an apply may switch it on).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'arnsmesu/setup/undone', array( __CLASS__, 'undone' ) );
	}

	/**
	 * Hooks the course page (front end, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'append' ), 21 );
	}

	/**
	 * Hooks the course's "Trial lesson" box (admin, while the module is on).
	 *
	 * @return void
	 */
	public static function admin_init() {
		add_action( 'add_meta_boxes_' . ARNSMESU_Education_Post_Types::COURSE, array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . ARNSMESU_Education_Post_Types::COURSE, array( __CLASS__, 'save_course' ), 20 );
	}

	/**
	 * The service of the trial lesson.
	 *
	 * @return int 0 for none.
	 */
	public static function service_id() {
		return absint( get_option( self::OPTION, 0 ) );
	}

	/**
	 * Whether a course page offers the trial lesson.
	 *
	 * @param int $course_id Course (any language).
	 * @return bool
	 */
	public static function offers_trial( $course_id ) {
		return '1' !== (string) get_post_meta( ARNSMESU_Education_Post_Types::original_id( (int) $course_id ), self::META_NO_TRIAL, true );
	}

	/**
	 * Whether the trial lesson can be booked online now: the bookings module runs here, its
	 * tables are there and the Calendar gives the service.
	 *
	 * @return bool
	 */
	public static function bookable() {
		$service = self::service_id();
		return $service > 0 && ARNSMESU_Bookings::runs_here() && ARNSMESU_Bookings_Schema::ready() && null !== ARNSMESU_Bookings_Availability::service( $service );
	}

	/* The setup step ---------------------------------------------------------------------------------- */

	/**
	 * The step "trial_lessons_setup" (ARNSMESU_Setup_Wizard_Apply runs it with the setup state).
	 *
	 * @param array $state Setup state.
	 * @return array|WP_Error array( 'label', 'notes' ).
	 */
	public static function apply( $state ) {
		ARNSMESU_Bookings_Schema::admin_upgrade();
		$calendar = ARNSMESU_Bookings_Calendar::ensure();
		if ( ! $calendar ) {
			return new WP_Error( 'arnsmesu_ed_trial_tables', __( 'The appointment tables could not be created. Check that the database user may create tables, then apply the setup again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$backup  = ARNSMESU_Setup_Wizard_Store::backup();
		$created = $backup ? (int) $backup['created'] : 0;
		$run     = get_option( self::SETUP_OPTION, null );
		if ( ! is_array( $run ) || ! isset( $run['backup'] ) || (int) $run['backup'] !== $created ) {
			$run = array(
				'backup'         => $created,
				'service_before' => self::service_id(),
				'service'        => 0,
				'service_stamp'  => '',
				'hours'          => '',
			);
		}
		$notes = array();
		if ( ! ARNSMESU_Bookings_Catalog::site_hours() ) {
			$hours = ARNSMESU_Bookings_Catalog::save_site_hours( self::HOURS );
			if ( is_wp_error( $hours ) ) {
				return $hours;
			}
			$run['hours'] = self::hours_stamp();
			$notes[]      = __( 'The Calendar had no opening hours: it is open Monday to Friday from 10:00 to 18:00. Change them on the Appointments screen.', 'arn-smart-site-utilities-for-elementor' );
		}

		$service = self::service_id();
		$kept    = $service && ARNSMESU_Bookings_Catalog::service( $service );
		if ( $kept ) {
			// The trial lesson of an earlier apply, or of ARN Smart Vendix: the Calendar gives it too.
			ARNSMESU_Bookings_Catalog::link( $service, $calendar );
		} else {
			$service = ARNSMESU_Bookings_Catalog::save_service(
				array(
					'name'           => wp_slash( __( 'Trial lesson', 'arn-smart-site-utilities-for-elementor' ) ),
					'duration'       => 30,
					'capacity'       => 1,
					'price'          => 0,
					'min_notice'     => 720,
					'max_ahead_days' => 30,
					'cancel_until'   => 720,
					'visibility'     => 'public',
					'status'         => 'active',
				)
			);
			if ( is_wp_error( $service ) ) {
				update_option( self::SETUP_OPTION, $run, false );
				return $service;
			}
			$run['service']       = (int) $service;
			$run['service_stamp'] = self::stamp( $service );
			update_option( self::OPTION, (int) $service, true );
			$notes[] = __( 'The trial lesson is free and lasts 30 minutes. Change it on the Appointments screen.', 'arn-smart-site-utilities-for-elementor' );
		}
		update_option( self::SETUP_OPTION, $run, false );
		$notes[] = __( 'Course pages offer the trial lesson; hide it on a course in its "Trial lesson" box.', 'arn-smart-site-utilities-for-elementor' );
		return array(
			'label' => __( 'Trial lessons set up on the Calendar', 'arn-smart-site-utilities-for-elementor' ),
			'notes' => $notes,
		);
	}

	/**
	 * After Undo setup: what the undone apply wrote goes when nobody changed it, the option comes back.
	 *
	 * @param array $summary ARNSMESU_Setup_Wizard_Apply::undo_summary() of the undone apply.
	 * @return void
	 */
	public static function undone( $summary ) {
		$created = is_array( $summary ) && isset( $summary['created'] ) ? (int) $summary['created'] : 0;
		$run     = get_option( self::SETUP_OPTION, null );
		if ( $created < 1 || ! is_array( $run ) || ! isset( $run['backup'] ) || $created !== (int) $run['backup'] || ! ARNSMESU_Bookings_Schema::ready() ) {
			return;
		}
		$service = isset( $run['service'] ) ? absint( $run['service'] ) : 0;
		$stamp   = isset( $run['service_stamp'] ) ? (string) $run['service_stamp'] : '';
		$hours   = isset( $run['hours'] ) ? (string) $run['hours'] : '';
		if ( $service && '' !== $stamp && self::stamp( $service ) === $stamp ) {
			ARNSMESU_Bookings_Catalog::delete_service( $service );
		}
		if ( '' !== $hours && self::hours_stamp() === $hours ) {
			ARNSMESU_Bookings_Catalog::save_site_hours( array() );
		}
		$row = $service ? ARNSMESU_Bookings_Catalog::service( $service ) : null;
		if ( $service && self::service_id() === $service && ( ! $row || 'active' !== $row['status'] ) ) {
			$before = isset( $run['service_before'] ) ? absint( $run['service_before'] ) : 0;
			if ( $before ) {
				update_option( self::OPTION, $before, true );
			} else {
				delete_option( self::OPTION );
			}
		}
		delete_option( self::SETUP_OPTION );
	}

	/**
	 * A hash of a service as it is now (its own fields, no ID, no times of writing).
	 *
	 * @param int $service_id Service.
	 * @return string '' for a service that is not there.
	 */
	private static function stamp( $service_id ) {
		$row = ARNSMESU_Bookings_Catalog::service( (int) $service_id );
		if ( ! $row ) {
			return '';
		}
		unset( $row['id'], $row['created_gmt'], $row['updated_gmt'] );
		return sha1( (string) wp_json_encode( $row ) );
	}

	/**
	 * A hash of the site's opening hours as they are now.
	 *
	 * @return string
	 */
	private static function hours_stamp() {
		return sha1( (string) wp_json_encode( ARNSMESU_Bookings_Catalog::site_hours() ) );
	}

	/* The course page ---------------------------------------------------------------------------------- */

	/**
	 * the_content of a single course: the trial lesson after the course box, once per request.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function append( $content ) {
		if ( self::$drawn || ! is_singular( ARNSMESU_Education_Post_Types::COURSE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		return $content . self::course_part( (int) get_the_ID() );
	}

	/**
	 * The trial lesson of a course page.
	 *
	 * @param int $post_id Course (any language).
	 * @return string HTML ('' when the course does not offer it or it cannot be booked).
	 */
	public static function course_part( $post_id ) {
		$post_id = (int) $post_id;
		if ( self::$drawn || ! ARNSMESU_Education_Post_Types::is_public( $post_id ) || ! self::offers_trial( $post_id ) || ! self::bookable() ) {
			return '';
		}
		self::$drawn = true;
		ARNSMESU_Education_Front::enqueue();
		$heading = 'arnsmesu-ed-booking-' . $post_id;
		// The form of the bookings module escapes every value it prints.
		$form = ARNSMESU_Bookings_Front::render(
			array(
				'service' => self::service_id(),
				'button'  => __( 'Book trial lesson', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		ob_start();
		?>
		<section class="arnsmesu-ed-box arnsmesu-ed-booking" aria-labelledby="<?php echo esc_attr( $heading ); ?>">
			<h2 class="arnsmesu-ed-box__title" id="<?php echo esc_attr( $heading ); ?>"><?php esc_html_e( 'Lesson booking', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<details class="arnsmesu-ed-booking__item">
				<summary class="arnsmesu-ed-booking__summary"><?php esc_html_e( 'Book a trial lesson', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
				<?php echo $form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The bookings module's form, escaped by its template. ?>
			</details>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/* The course box ------------------------------------------------------------------------------------ */

	/**
	 * Adds the course's "Trial lesson" box while the trial lesson exists.
	 *
	 * @return void
	 */
	public static function add_box() {
		if ( ! self::service_id() ) {
			return;
		}
		add_meta_box( 'arnsmesu-ed-trial', __( 'Trial lesson', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_box' ), ARNSMESU_Education_Post_Types::COURSE, 'side' );
	}

	/**
	 * The course's "Trial lesson" box.
	 *
	 * @param WP_Post $post Course.
	 * @return void
	 */
	public static function render_box( $post ) {
		$id = (int) $post->ID;
		if ( ARNSMESU_Education_Post_Types::original_id( $id ) !== $id ) {
			echo '<p class="description">' . esc_html__( 'This is a translation: the course in the default language decides whether its page offers the trial lesson.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			return;
		}
		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<input type="hidden" name="arnsmesu_ed_trial[shown]" value="1">';
		echo '<p><label><input type="checkbox" name="arnsmesu_ed_trial[offer]" value="1"' . checked( self::offers_trial( $id ), true, false ) . '> ' . esc_html__( 'Offer a trial lesson on this course page', 'arn-smart-site-utilities-for-elementor' ) . '</label></p>';
	}

	/**
	 * save_post_arnsmesu_course: the "Trial lesson" box (nonce, not an autosave or revision, the user
	 * may edit the course).
	 *
	 * @param int $post_id Course.
	 * @return void
	 */
	public static function save_course( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) || empty( $_POST['arnsmesu_ed_trial']['shown'] ) ) {
			return;
		}
		if ( empty( $_POST['arnsmesu_ed_trial']['offer'] ) ) {
			update_post_meta( $post_id, self::META_NO_TRIAL, '1' );
		} else {
			delete_post_meta( $post_id, self::META_NO_TRIAL );
		}
	}
}
