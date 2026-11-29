<?php
/**
 * Education: the course page (bilet-e/ONERI.md K30, K31, K44).
 *
 * After the text of a single course (the_content, once) comes the course box: the details
 * (duration, level, ages, format, language, location, instructors, price), the intakes with their
 * dates, schedule and price, and how to join:
 * - a course that takes applications shows "Apply": a link to the page of the course application
 *   form (the setting "application_form", an ARN Form) with the course and the intake in the
 *   address (ed_course, ed_intake; the form keeps them in hidden fields of the source "Address
 *   parameter"); no link while no page is chosen;
 * - a priced course shows an enrolment form per intake on sale (or one for the course without
 *   intakes): the student's name and e-mail, sent to admin-post.php (nonce, a honeypot field);
 *   the server takes the price (ARNSMESU_Education_Enrollments::start()) and sends the visitor
 *   to the payment page of the sale service. Without WooCommerce the price is shown and the form
 *   is not.
 * A refused enrolment comes back to the course page with a notice (a fixed message per code;
 * nothing the visitor typed is shown back).
 *
 * The form is accessible: labelled fields, the intake's name in the form's label, the notice in
 * a status or alert region.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Front {

	/** Handle of the stylesheet. */
	const HANDLE = 'arnsmesu-education';

	/** admin-post action and nonce action of the enrolment form. */
	const ACTION = 'arnsmesu_ed_enrol';

	/** The honeypot field (left empty by people). */
	const HONEYPOT = 'arnsmesu_ed_website';

	/** Query argument of the notice after a refused enrolment. */
	const NOTICE_ARG = 'arnsmesu_ed';

	/** Address arguments of the application form's hidden fields. */
	const ARG_COURSE = 'ed_course';
	const ARG_INTAKE = 'ed_intake';

	/** @var bool Whether this request drew the box. */
	private static $drawn = false;

	/** @var int Forms drawn in this request (for unique field IDs). */
	private static $forms = 0;

	/**
	 * Hooks the course page and the assets (front end, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'append_box' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_for_content' ), 20 );
	}

	/**
	 * Registers the stylesheet (loaded only where a box, a catalogue or instructors are drawn).
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( self::HANDLE, ARNSMESU_URL . 'assets/css/education-front.css', array(), ARNSMESU_VERSION );
	}

	/**
	 * wp_enqueue_scripts (late): course and instructor pages, and pages whose content holds a
	 * shortcode of the module, get the stylesheet in the head.
	 *
	 * @return void
	 */
	public static function enqueue_for_content() {
		$post    = get_post();
		$content = $post ? (string) $post->post_content : '';
		if ( is_singular( array( ARNSMESU_Education_Post_Types::COURSE, ARNSMESU_Education_Post_Types::INSTRUCTOR ) ) || ( is_singular() && ( has_shortcode( $content, ARNSMESU_Education_Catalog::SHORTCODE ) || has_shortcode( $content, ARNSMESU_Education_Instructors::SHORTCODE ) ) ) ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueues the stylesheet (registered first when the request has not registered it yet).
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::HANDLE );
	}

	/**
	 * the_content of a single course: its box after the text, once per request.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function append_box( $content ) {
		if ( self::$drawn || ! is_singular( ARNSMESU_Education_Post_Types::COURSE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		self::$drawn = true;
		return $content . self::box( (int) get_the_ID() );
	}

	/**
	 * The course box.
	 *
	 * @param int $post_id Course (any language).
	 * @return string HTML ('' for a post that is not a public course).
	 */
	public static function box( $post_id ) {
		$post_id = (int) $post_id;
		$course  = ARNSMESU_Education_Post_Types::is_public( $post_id ) ? ARNSMESU_Education_Post_Types::course( $post_id ) : null;
		if ( ! $course ) {
			return '';
		}
		self::enqueue();
		$intakes = ARNSMESU_Education_Intakes::for_course( $course['id'], array( 'open', 'closed', 'full' ) );
		$heading = 'arnsmesu-ed-box-' . $course['id'];

		ob_start();
		?>
		<section class="arnsmesu-ed-box" aria-labelledby="<?php echo esc_attr( $heading ); ?>">
			<h2 class="arnsmesu-ed-box__title" id="<?php echo esc_attr( $heading ); ?>"><?php esc_html_e( 'Course details', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<?php self::notice(); ?>
			<?php self::details( $post_id, $course ); ?>
			<?php if ( $intakes ) : ?>
				<h3 class="arnsmesu-ed-box__subtitle"><?php esc_html_e( 'Intakes', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
				<ul class="arnsmesu-ed-intakes">
					<?php foreach ( $intakes as $intake ) : ?>
						<?php self::intake( $course, $intake ); ?>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<?php self::join( $course, null ); ?>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The details list of a course.
	 *
	 * @param int   $post_id Course (the post shown).
	 * @param array $course  ARNSMESU_Education_Post_Types::course().
	 * @return void
	 */
	private static function details( $post_id, array $course ) {
		$names = array();
		foreach ( $course['instructors'] as $instructor_id ) {
			$instructor = ARNSMESU_Education_Post_Types::instructor( $instructor_id );
			if ( $instructor ) {
				$names[] = '<a href="' . esc_url( $instructor['url'] ) . '">' . esc_html( $instructor['title'] ) . '</a>';
			}
		}
		$rows = array(
			__( 'Duration', 'arn-smart-site-utilities-for-elementor' )   => esc_html( $course['duration'] ),
			__( 'Level', 'arn-smart-site-utilities-for-elementor' )      => esc_html( implode( ', ', ARNSMESU_Education_Post_Types::term_names( $post_id, ARNSMESU_Education_Post_Types::LEVEL ) ) ),
			__( 'Ages', 'arn-smart-site-utilities-for-elementor' )       => esc_html( ARNSMESU_Education_Post_Types::age_text( $course ) ),
			__( 'Format', 'arn-smart-site-utilities-for-elementor' )     => esc_html( implode( ', ', ARNSMESU_Education_Post_Types::term_names( $post_id, ARNSMESU_Education_Post_Types::FORMAT ) ) ),
			__( 'Language', 'arn-smart-site-utilities-for-elementor' )   => esc_html( $course['language'] ),
			__( 'Location', 'arn-smart-site-utilities-for-elementor' )   => esc_html( $course['location'] ),
			__( 'Instructors', 'arn-smart-site-utilities-for-elementor' ) => implode( ', ', $names ),
			__( 'Price', 'arn-smart-site-utilities-for-elementor' )      => null !== $course['price'] ? esc_html( ARNSMESU_Education::money( $course['price'] ) ) : '',
		);
		$rows = array_filter( $rows, 'strlen' );
		if ( ! $rows ) {
			return;
		}
		echo '<dl class="arnsmesu-ed-details">';
		foreach ( $rows as $label => $value ) {
			// Each value is escaped above; the instructors are links.
			echo '<div class="arnsmesu-ed-details__row"><dt>' . esc_html( $label ) . '</dt><dd>' . wp_kses( $value, array( 'a' => array( 'href' => array() ) ) ) . '</dd></div>';
		}
		echo '</dl>';
	}

	/**
	 * One intake of the list: its name, dates, schedule, price, status and how to join.
	 *
	 * @param array $course Course.
	 * @param array $intake Intake.
	 * @return void
	 */
	private static function intake( array $course, array $intake ) {
		$price = ARNSMESU_Education_Intakes::price( $intake, $course );
		$dates = ARNSMESU_Education_Intakes::dates( $intake );
		$label = ARNSMESU_Education_Intakes::label( $intake );
		?>
		<li class="arnsmesu-ed-intake">
			<div class="arnsmesu-ed-intake__text">
				<span class="arnsmesu-ed-intake__name"><?php echo esc_html( $label ); ?></span>
				<?php if ( '' !== $dates && $dates !== $label ) : ?>
					<span class="arnsmesu-ed-intake__dates"><?php echo esc_html( $dates ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $intake['schedule'] ) : ?>
					<span class="arnsmesu-ed-intake__schedule"><?php echo esc_html( $intake['schedule'] ); ?></span>
				<?php endif; ?>
				<?php if ( null !== $price && ! $course['apply'] ) : ?>
					<span class="arnsmesu-ed-intake__price"><?php echo esc_html( ARNSMESU_Education::money( $price ) ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( ARNSMESU_Education_Intakes::on_sale( $intake ) ) : ?>
				<?php self::join( $course, $intake ); ?>
			<?php else : ?>
				<span class="arnsmesu-ed-status is-<?php echo esc_attr( $intake['status'] ); ?>"><?php echo esc_html( 'open' === $intake['status'] ? __( 'Ended', 'arn-smart-site-utilities-for-elementor' ) : ARNSMESU_Education_Intakes::status_label( $intake['status'] ) ); ?></span>
			<?php endif; ?>
		</li>
		<?php
	}

	/**
	 * How to join a course or one of its intakes: the "Apply" link of a course that takes
	 * applications, else the enrolment form of a priced course.
	 *
	 * @param array      $course Course.
	 * @param array|null $intake Intake on sale (null: the course without intakes).
	 * @return void
	 */
	private static function join( array $course, $intake ) {
		if ( $course['apply'] ) {
			$url = self::apply_url( $course['id'], $intake ? $intake['id'] : 0 );
			if ( '' !== $url ) {
				echo '<p class="arnsmesu-ed-join"><a class="arnsmesu-ed-button" href="' . esc_url( $url ) . '">' . esc_html__( 'Apply', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
			}
			return;
		}
		$price = ARNSMESU_Education_Intakes::price( $intake, $course );
		if ( null === $price || ! ARNSMESU_Education_Payments::ready() ) {
			return;
		}
		self::enrol_form( $course, $intake, $price );
	}

	/**
	 * The address of the application form for a course and an intake ('' while no page is chosen).
	 *
	 * @param int $course_id Course (original).
	 * @param int $intake_id Intake (0 for none).
	 * @return string
	 */
	public static function apply_url( $course_id, $intake_id ) {
		$page = (int) ARNSMESU_Education::settings()['application_form'];
		$page = $page > 0 ? ARNSMESU_Multilingual::object_id( $page, 'page' ) : 0;
		if ( $page <= 0 || 'publish' !== get_post_status( $page ) ) {
			return '';
		}
		$args = array( self::ARG_COURSE => (int) $course_id );
		if ( $intake_id > 0 ) {
			$args[ self::ARG_INTAKE ] = (int) $intake_id;
		}
		return add_query_arg( $args, (string) get_permalink( $page ) );
	}

	/**
	 * The enrolment form of a course or an intake.
	 *
	 * @param array      $course Course.
	 * @param array|null $intake Intake (null: the course without intakes).
	 * @param float      $price  Price shown (the server takes it again).
	 * @return void
	 */
	private static function enrol_form( array $course, $intake, $price ) {
		self::$forms++;
		$id   = 'arnsmesu-ed-enrol-' . self::$forms;
		$user = wp_get_current_user();
		/* translators: %s: course title or intake name. */
		$legend = sprintf( __( 'Enrol in %s', 'arn-smart-site-utilities-for-elementor' ), $intake ? ARNSMESU_Education_Intakes::label( $intake ) : $course['title'] );
		?>
		<form class="arnsmesu-ed-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<fieldset>
				<legend><?php echo esc_html( $legend ); ?></legend>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="course" value="<?php echo esc_attr( (string) $course['id'] ); ?>">
				<input type="hidden" name="intake" value="<?php echo esc_attr( (string) ( $intake ? $intake['id'] : 0 ) ); ?>">
				<?php // A page may hold several of these forms: the nonce without wp_nonce_field()'s fixed ID (same name, same referer field). ?>
				<input type="hidden" name="_arnsmesu_ed_nonce" value="<?php echo esc_attr( wp_create_nonce( self::ACTION ) ); ?>">
				<?php wp_referer_field(); ?>
				<div class="arnsmesu-ed-form__row">
					<label for="<?php echo esc_attr( $id . '-name' ); ?>"><?php esc_html_e( 'Student\'s name', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id . '-name' ); ?>" name="student_name" maxlength="190" autocomplete="name" required value="<?php echo esc_attr( $user->exists() ? $user->display_name : '' ); ?>">
				</div>
				<div class="arnsmesu-ed-form__row">
					<label for="<?php echo esc_attr( $id . '-email' ); ?>"><?php esc_html_e( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input type="email" id="<?php echo esc_attr( $id . '-email' ); ?>" name="email" maxlength="190" autocomplete="email" required value="<?php echo esc_attr( $user->exists() ? $user->user_email : '' ); ?>">
				</div>
				<div class="arnsmesu-ed-hp" aria-hidden="true">
					<label for="<?php echo esc_attr( $id . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id . '-hp' ); ?>" name="<?php echo esc_attr( self::HONEYPOT ); ?>" value="" tabindex="-1" autocomplete="off">
				</div>
				<div class="arnsmesu-ed-form__actions">
					<button type="submit" class="arnsmesu-ed-button">
						<?php
						/* translators: %s: price. */
						echo esc_html( sprintf( __( 'Enrol and pay %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education::money( $price ) ) );
						?>
					</button>
				</div>
			</fieldset>
		</form>
		<?php
	}

	/**
	 * admin-post (signed in or not): an enrolment form was sent. The nonce and the honeypot are
	 * checked, the enrolment starts with the server's price, and the visitor goes to the payment
	 * page, or back to the course with a notice.
	 *
	 * @return void
	 */
	public static function handle_enrol() {
		$course = isset( $_POST['course'] ) ? absint( wp_unslash( $_POST['course'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only the address to come back to; the nonce is checked below.
		$back   = $course > 0 && ARNSMESU_Education_Post_Types::is_public( $course ) ? (string) get_permalink( ARNSMESU_Multilingual::object_id( $course, ARNSMESU_Education_Post_Types::COURSE ) ) : home_url( '/' );
		$nonce  = isset( $_POST['_arnsmesu_ed_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_arnsmesu_ed_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			self::back( $back, 'education_expired' );
		}
		if ( ! empty( $_POST[ self::HONEYPOT ] ) ) {
			self::back( $back, 'education_rejected' );
		}
		$result = ARNSMESU_Education_Enrollments::start(
			array(
				'course'       => $course,
				'intake'       => isset( $_POST['intake'] ) ? absint( wp_unslash( $_POST['intake'] ) ) : 0,
				'student_name' => isset( $_POST['student_name'] ) ? sanitize_text_field( wp_unslash( $_POST['student_name'] ) ) : '',
				'email'        => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
			)
		);
		if ( is_wp_error( $result ) ) {
			self::back( $back, $result->get_error_code() );
		}
		// The purchase link is this site's own address.
		wp_safe_redirect( $result['redirect'] );
		exit;
	}

	/**
	 * Sends the visitor back to the course with the code of a notice, and ends the request.
	 *
	 * @param string $url  Course page.
	 * @param string $code Notice code.
	 * @return void
	 */
	private static function back( $url, $code ) {
		nocache_headers();
		wp_safe_redirect( add_query_arg( self::NOTICE_ARG, sanitize_key( $code ), $url ) . '#arnsmesu-ed-notice' );
		exit;
	}

	/**
	 * The notice after a refused enrolment (a fixed message per code).
	 *
	 * @return void
	 */
	private static function notice() {
		$code = isset( $_GET[ self::NOTICE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_ARG ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The code only picks one of the fixed messages.
		if ( '' === $code ) {
			return;
		}
		$messages = self::messages();
		$text     = isset( $messages[ $code ] ) ? $messages[ $code ] : $messages['education_unavailable'];
		echo '<div class="arnsmesu-ed-notice is-error" id="arnsmesu-ed-notice" role="alert"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The messages of the notice, by code.
	 *
	 * @return string[]
	 */
	public static function messages() {
		return array(
			'education_expired'     => __( 'The form was open too long. Please send it again.', 'arn-smart-site-utilities-for-elementor' ),
			'education_rejected'    => __( 'The enrolment could not be sent. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
			'education_unavailable' => __( 'Online enrolment is not available right now. Please contact us.', 'arn-smart-site-utilities-for-elementor' ),
			'education_course'      => __( 'This course does not take enrolments.', 'arn-smart-site-utilities-for-elementor' ),
			'education_intake'      => __( 'This intake does not take enrolments any more. Please choose another one.', 'arn-smart-site-utilities-for-elementor' ),
			'education_price'       => __( 'This course has no price for online enrolment. Please contact us.', 'arn-smart-site-utilities-for-elementor' ),
			'education_student'     => __( 'Please enter the student\'s name and a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ),
			'education_rate'        => __( 'Too many enrolments were started with this e-mail address. Please try again in an hour.', 'arn-smart-site-utilities-for-elementor' ),
		);
	}
}
