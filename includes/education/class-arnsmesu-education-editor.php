<?php
/**
 * Education: the "Course details" box of the course edit screen and the "Instructor details" box
 * of the instructor edit screen (bilet-e/ONERI.md K30).
 *
 * The course box holds the duration, the age range, the language of teaching, the price, the
 * location, the instructors and whether the course takes applications; the intakes (dates and
 * their prices) are on the Education screen. A translation shows a note: the fields belong to the
 * course in the default language. Fields this plugin does not show (set by ARN Smart Vendix) are
 * kept as they are. The instructor box holds the job title and the expertise; a translation
 * keeps its own.
 *
 * Saving (nonce, edit_post) writes the fields on the post.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Editor {

	/** Nonce action and field of the course box. */
	const NONCE = 'arnsmesu_ed_course';

	/** Nonce action and field of the instructor box. */
	const NONCE_INSTRUCTOR = 'arnsmesu_ed_instructor';

	/** Most instructors listed in the course box. */
	const MAX_INSTRUCTORS = 200;

	/**
	 * Hooks of the boxes and of the edit screens' styles (admin, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes_' . ARNSMESU_Education_Post_Types::COURSE, array( __CLASS__, 'add_course_box' ) );
		add_action( 'add_meta_boxes_' . ARNSMESU_Education_Post_Types::INSTRUCTOR, array( __CLASS__, 'add_instructor_box' ) );
		add_action( 'save_post_' . ARNSMESU_Education_Post_Types::COURSE, array( __CLASS__, 'save_course' ), 10, 2 );
		add_action( 'save_post_' . ARNSMESU_Education_Post_Types::INSTRUCTOR, array( __CLASS__, 'save_instructor' ), 10, 2 );
	}

	/**
	 * Adds the course box.
	 *
	 * @return void
	 */
	public static function add_course_box() {
		add_meta_box( 'arnsmesu-ed-course', __( 'Course details', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_course' ), ARNSMESU_Education_Post_Types::COURSE, 'normal', 'high' );
	}

	/**
	 * Adds the instructor box.
	 *
	 * @return void
	 */
	public static function add_instructor_box() {
		add_meta_box( 'arnsmesu-ed-instructor', __( 'Instructor details', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_instructor' ), ARNSMESU_Education_Post_Types::INSTRUCTOR, 'normal', 'high' );
	}

	/**
	 * The course box.
	 *
	 * @param WP_Post $post Course.
	 * @return void
	 */
	public static function render_course( $post ) {
		$id       = (int) $post->ID;
		$original = ARNSMESU_Education_Post_Types::original_id( $id );
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		if ( $original !== $id ) {
			echo '<p class="description">' . esc_html__( 'This is a translation: the duration, ages, price, location, instructors and intakes come from the course in the default language. Here you translate the title and the text.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			return;
		}
		$meta     = static function ( $key ) use ( $original ) {
			return get_post_meta( $original, $key, true );
		};
		$chosen   = ARNSMESU_Education_Post_Types::ids( $meta( ARNSMESU_Education_Post_Types::META_INSTRUCTORS ) );
		$teachers = get_posts(
			array(
				'post_type'        => ARNSMESU_Education_Post_Types::INSTRUCTOR,
				'post_status'      => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'numberposts'      => self::MAX_INSTRUCTORS,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);
		?>
		<div class="arnsmesu-ed-editor">
			<fieldset>
				<legend><?php esc_html_e( 'About the course', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<label><span><?php esc_html_e( 'Duration (e.g. 12 weeks, 2 hours a week)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="text" class="regular-text" maxlength="190" name="arnsmesu_ed[duration]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Education_Post_Types::META_DURATION ) ); ?>"></label>
				<label><span><?php esc_html_e( 'Youngest age (empty: no limit)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="number" min="0" max="<?php echo esc_attr( (string) ARNSMESU_Education_Post_Types::MAX_AGE ); ?>" step="1" name="arnsmesu_ed[age_min]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Education_Post_Types::META_AGE_MIN ) ); ?>"></label>
				<label><span><?php esc_html_e( 'Oldest age (empty: no limit)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="number" min="0" max="<?php echo esc_attr( (string) ARNSMESU_Education_Post_Types::MAX_AGE ); ?>" step="1" name="arnsmesu_ed[age_max]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Education_Post_Types::META_AGE_MAX ) ); ?>"></label>
				<label><span><?php esc_html_e( 'Language of teaching', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="text" maxlength="100" name="arnsmesu_ed[language]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Education_Post_Types::META_LANGUAGE ) ); ?>"></label>
				<label><span><?php esc_html_e( 'Location (address, campus or "Online")', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="text" class="regular-text" maxlength="190" name="arnsmesu_ed[location]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Education_Post_Types::META_LOCATION ) ); ?>"></label>
				<p class="description"><?php esc_html_e( 'Subjects, levels and formats are the boxes at the side.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			</fieldset>
			<fieldset>
				<legend><?php esc_html_e( 'Price and enrolment', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<label><span><?php esc_html_e( 'Price (empty: no online enrolment)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="text" inputmode="decimal" name="arnsmesu_ed[price]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Education_Post_Types::META_PRICE ) ); ?>"></label>
				<label class="arnsmesu-ed-check"><input type="checkbox" name="arnsmesu_ed[apply]" value="1" <?php checked( '1' === (string) $meta( ARNSMESU_Education_Post_Types::META_APPLY ) ); ?>> <span><?php esc_html_e( 'Students apply first (the page shows "Apply" instead of "Enrol")', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
				<p class="description">
					<?php
					printf(
						/* translators: %s: link to the Education screen. */
						esc_html__( 'An intake can have its own price. Add intakes with their dates on the %s screen; a course without intakes is sold at this price.', 'arn-smart-site-utilities-for-elementor' ),
						'<a href="' . esc_url( ARNSMESU_Education_Admin::url( array( 'tab' => 'intakes', 'course' => $original ) ) ) . '">' . esc_html__( 'Education', 'arn-smart-site-utilities-for-elementor' ) . '</a>'
					);
					?>
				</p>
			</fieldset>
			<fieldset>
				<legend><?php esc_html_e( 'Instructors', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<?php if ( ! $teachers ) : ?>
					<p class="description"><?php esc_html_e( 'No instructors yet. Add them under Courses → Instructors.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php else : ?>
					<div class="arnsmesu-ed-checks">
						<?php foreach ( $teachers as $teacher ) : ?>
							<label class="arnsmesu-ed-check"><input type="checkbox" name="arnsmesu_ed[instructors][]" value="<?php echo esc_attr( (string) (int) $teacher->ID ); ?>" <?php checked( in_array( (int) $teacher->ID, $chosen, true ) ); ?>> <span><?php echo esc_html( wp_strip_all_tags( get_the_title( $teacher ) ) ); ?></span></label>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * The instructor box.
	 *
	 * @param WP_Post $post Instructor.
	 * @return void
	 */
	public static function render_instructor( $post ) {
		$id = (int) $post->ID;
		wp_nonce_field( self::NONCE_INSTRUCTOR, self::NONCE_INSTRUCTOR . '_nonce' );
		?>
		<div class="arnsmesu-ed-editor">
			<label><span><?php esc_html_e( 'Job title', 'arn-smart-site-utilities-for-elementor' ); ?></span>
				<input type="text" class="regular-text" maxlength="190" name="arnsmesu_ed_instructor[job_title]" value="<?php echo esc_attr( (string) get_post_meta( $id, ARNSMESU_Education_Post_Types::META_JOB_TITLE, true ) ); ?>"></label>
			<label><span><?php esc_html_e( 'Expertise', 'arn-smart-site-utilities-for-elementor' ); ?></span>
				<input type="text" class="regular-text" maxlength="190" name="arnsmesu_ed_instructor[expertise]" value="<?php echo esc_attr( (string) get_post_meta( $id, ARNSMESU_Education_Post_Types::META_EXPERTISE, true ) ); ?>"></label>
			<p class="description"><?php esc_html_e( 'The featured image is the photo and the text is the biography.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<?php
	}

	/**
	 * save_post of a course: writes the box's fields (nonce, edit_post; not on autosaves and revisions).
	 *
	 * @param int     $post_id Course.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_course( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::NONCE . '_nonce' ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$fields = isset( $_POST['arnsmesu_ed'] ) && is_array( $_POST['arnsmesu_ed'] ) ? wp_unslash( $_POST['arnsmesu_ed'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned by write_course().
		self::write_course( (int) $post_id, $fields );
	}

	/**
	 * save_post of an instructor: writes the box's fields (nonce, edit_post).
	 *
	 * @param int     $post_id Instructor.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_instructor( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::NONCE_INSTRUCTOR . '_nonce' ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_INSTRUCTOR . '_nonce' ] ) ), self::NONCE_INSTRUCTOR ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$fields = isset( $_POST['arnsmesu_ed_instructor'] ) && is_array( $_POST['arnsmesu_ed_instructor'] ) ? wp_unslash( $_POST['arnsmesu_ed_instructor'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned by write_instructor().
		self::write_instructor( (int) $post_id, $fields );
	}

	/**
	 * Writes a course's fields (the box, tests, the demo installer). A translation keeps none:
	 * its fields are the original's.
	 *
	 * @param int   $post_id Course.
	 * @param array $fields  duration, age_min, age_max, language, price, location, instructors (list), apply.
	 * @return void
	 */
	public static function write_course( $post_id, array $fields ) {
		$post_id = (int) $post_id;
		if ( ARNSMESU_Education_Post_Types::original_id( $post_id ) !== $post_id ) {
			return;
		}
		update_post_meta( $post_id, ARNSMESU_Education_Post_Types::META_DURATION, self::text( $fields, 'duration', 190 ) );
		update_post_meta( $post_id, ARNSMESU_Education_Post_Types::META_LANGUAGE, self::text( $fields, 'language', 100 ) );
		update_post_meta( $post_id, ARNSMESU_Education_Post_Types::META_LOCATION, self::text( $fields, 'location', 190 ) );
		update_post_meta( $post_id, ARNSMESU_Education_Post_Types::META_PRICE, self::price( isset( $fields['price'] ) ? $fields['price'] : '' ) );
		update_post_meta( $post_id, ARNSMESU_Education_Post_Types::META_APPLY, empty( $fields['apply'] ) ? '' : '1' );

		// The ages are kept only when given, so the catalogue's age filter reads a missing field as "no limit".
		$min = ARNSMESU_Education_Post_Types::age( isset( $fields['age_min'] ) ? $fields['age_min'] : '' );
		$max = ARNSMESU_Education_Post_Types::age( isset( $fields['age_max'] ) ? $fields['age_max'] : '' );
		if ( null !== $min && null !== $max && $min > $max ) {
			list( $min, $max ) = array( $max, $min );
		}
		foreach ( array( ARNSMESU_Education_Post_Types::META_AGE_MIN => $min, ARNSMESU_Education_Post_Types::META_AGE_MAX => $max ) as $key => $age ) {
			if ( null === $age ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $age );
			}
		}

		$instructors = array();
		foreach ( ARNSMESU_Education_Post_Types::ids( isset( $fields['instructors'] ) ? (array) $fields['instructors'] : array() ) as $instructor ) {
			if ( ARNSMESU_Education_Post_Types::INSTRUCTOR === get_post_type( $instructor ) ) {
				$instructors[] = ARNSMESU_Education_Post_Types::original_id( $instructor, ARNSMESU_Education_Post_Types::INSTRUCTOR );
			}
		}
		update_post_meta( $post_id, ARNSMESU_Education_Post_Types::META_INSTRUCTORS, array_values( array_unique( $instructors ) ) );
		ARNSMESU_Education_Post_Types::forget();
	}

	/**
	 * Writes an instructor's fields (the box, tests, the demo installer).
	 *
	 * @param int   $post_id Instructor.
	 * @param array $fields  job_title, expertise.
	 * @return void
	 */
	public static function write_instructor( $post_id, array $fields ) {
		update_post_meta( (int) $post_id, ARNSMESU_Education_Post_Types::META_JOB_TITLE, self::text( $fields, 'job_title', 190 ) );
		update_post_meta( (int) $post_id, ARNSMESU_Education_Post_Types::META_EXPERTISE, self::text( $fields, 'expertise', 190 ) );
	}

	/**
	 * A one-line text field, cleaned and cut to its length.
	 *
	 * @param array  $fields Given fields.
	 * @param string $key    Field.
	 * @param int    $length Most characters.
	 * @return string
	 */
	private static function text( array $fields, $key, $length ) {
		$value = isset( $fields[ $key ] ) && is_scalar( $fields[ $key ] ) ? sanitize_text_field( (string) $fields[ $key ] ) : '';
		return mb_substr( $value, 0, $length );
	}

	/**
	 * A price field as it is kept: the number as text with the store's decimals, '' for none.
	 *
	 * @param mixed $raw Given price.
	 * @return string
	 */
	public static function price( $raw ) {
		$raw = is_scalar( $raw ) ? str_replace( ',', '.', trim( (string) $raw ) ) : '';
		if ( '' === $raw || ! is_numeric( $raw ) || (float) $raw <= 0 ) {
			return '';
		}
		return (string) round( min( 1000000000.0, (float) $raw ), ARNSMESU_Education::decimals() );
	}
}
