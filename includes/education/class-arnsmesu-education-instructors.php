<?php
/**
 * Education: the instructors (bilet-e/ONERI.md K30).
 *
 * [arnsmesu_instructors limit="12" course="<course ID>"] and the Elementor widget "ARN
 * Instructors" (widgets/class-arnsmesu-elementor-instructors.php) list the published instructors
 * (all of them, or a course's) as cards: photo, name, job title, expertise. After the text of a
 * single instructor (the_content, once) come the job title, the expertise and the published
 * courses the instructor teaches.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Instructors {

	/** Shortcode of the instructor list. */
	const SHORTCODE = 'arnsmesu_instructors';

	/** Most instructors listed. */
	const MAX_LIMIT = 48;

	/** Most courses read to find the courses of an instructor. */
	const MAX_COURSES = 200;

	/** @var bool Whether this request drew an instructor page's details. */
	private static $drawn = false;

	/**
	 * Hooks the shortcode and the instructor page (front end, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'append_profile' ), 20 );
	}

	/**
	 * [arnsmesu_instructors].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit'  => 12,
				'course' => 0,
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		return self::render(
			array(
				'limit'  => (int) $atts['limit'],
				'course' => absint( $atts['course'] ),
			)
		);
	}

	/**
	 * The instructor cards.
	 *
	 * @param array $args limit, course (0: every instructor).
	 * @return string HTML ('' when there is nobody to show).
	 */
	public static function render( array $args ) {
		$limit = max( 1, min( self::MAX_LIMIT, isset( $args['limit'] ) ? (int) $args['limit'] : 12 ) );
		$query = array(
			'post_type'        => ARNSMESU_Education_Post_Types::INSTRUCTOR,
			'post_status'      => 'publish',
			'has_password'     => false,
			'numberposts'      => $limit,
			'orderby'          => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'suppress_filters' => false,
		);
		if ( ! empty( $args['course'] ) ) {
			$course = ARNSMESU_Education_Post_Types::course( (int) $args['course'] );
			if ( ! $course || ! $course['instructors'] ) {
				return '';
			}
			$shown = array();
			foreach ( $course['instructors'] as $id ) {
				$shown[] = ARNSMESU_Multilingual::object_id( $id, ARNSMESU_Education_Post_Types::INSTRUCTOR );
			}
			$query['post__in'] = $shown;
			$query['orderby']  = 'post__in';
		}
		$people = array();
		foreach ( get_posts( $query ) as $post ) {
			$person = ARNSMESU_Education_Post_Types::instructor( (int) $post->ID );
			if ( $person ) {
				$people[] = $person;
			}
		}
		if ( ! $people ) {
			return '';
		}
		ARNSMESU_Education_Front::enqueue();
		ob_start();
		?>
		<ul class="arnsmesu-ed-people">
			<?php foreach ( $people as $person ) : ?>
				<li class="arnsmesu-ed-person">
					<?php if ( $person['photo_id'] > 0 ) : ?>
						<span class="arnsmesu-ed-person__photo"><?php echo wp_get_attachment_image( $person['photo_id'], 'medium', false, array( 'alt' => '' ) ); ?></span>
					<?php endif; ?>
					<span class="arnsmesu-ed-person__text">
						<a class="arnsmesu-ed-person__name" href="<?php echo esc_url( $person['url'] ); ?>"><?php echo esc_html( $person['title'] ); ?></a>
						<?php if ( '' !== $person['job_title'] ) : ?>
							<span class="arnsmesu-ed-person__job"><?php echo esc_html( $person['job_title'] ); ?></span>
						<?php endif; ?>
						<?php if ( '' !== $person['expertise'] ) : ?>
							<span class="arnsmesu-ed-person__expertise"><?php echo esc_html( $person['expertise'] ); ?></span>
						<?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * the_content of a single instructor: the job title, the expertise and the courses, once.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function append_profile( $content ) {
		if ( self::$drawn || ! is_singular( ARNSMESU_Education_Post_Types::INSTRUCTOR ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$person = ARNSMESU_Education_Post_Types::instructor( (int) get_the_ID() );
		if ( ! $person ) {
			return $content;
		}
		self::$drawn = true;
		ARNSMESU_Education_Front::enqueue();
		$courses = self::courses_of( $person['id'] );
		ob_start();
		?>
		<section class="arnsmesu-ed-profile" aria-label="<?php esc_attr_e( 'Instructor details', 'arn-smart-site-utilities-for-elementor' ); ?>">
			<?php if ( '' !== $person['job_title'] || '' !== $person['expertise'] ) : ?>
				<dl class="arnsmesu-ed-details">
					<?php if ( '' !== $person['job_title'] ) : ?>
						<div class="arnsmesu-ed-details__row"><dt><?php esc_html_e( 'Job title', 'arn-smart-site-utilities-for-elementor' ); ?></dt><dd><?php echo esc_html( $person['job_title'] ); ?></dd></div>
					<?php endif; ?>
					<?php if ( '' !== $person['expertise'] ) : ?>
						<div class="arnsmesu-ed-details__row"><dt><?php esc_html_e( 'Expertise', 'arn-smart-site-utilities-for-elementor' ); ?></dt><dd><?php echo esc_html( $person['expertise'] ); ?></dd></div>
					<?php endif; ?>
				</dl>
			<?php endif; ?>
			<?php if ( $courses ) : ?>
				<h2 class="arnsmesu-ed-box__subtitle"><?php esc_html_e( 'Courses', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<ul class="arnsmesu-ed-profile__courses">
					<?php foreach ( $courses as $course ) : ?>
						<li><a href="<?php echo esc_url( $course['url'] ); ?>"><?php echo esc_html( $course['title'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
		return $content . (string) ob_get_clean();
	}

	/**
	 * The published courses an instructor teaches, in the current language.
	 *
	 * @param int $instructor_id Instructor (original).
	 * @return array[] Courses (ARNSMESU_Education_Post_Types::course()).
	 */
	public static function courses_of( $instructor_id ) {
		$found = array();
		$ids   = get_posts(
			array(
				'post_type'        => ARNSMESU_Education_Post_Types::COURSE,
				'post_status'      => 'publish',
				'has_password'     => false,
				'numberposts'      => self::MAX_COURSES,
				'fields'           => 'ids',
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);
		foreach ( $ids as $id ) {
			$course = ARNSMESU_Education_Post_Types::course( (int) $id );
			if ( $course && in_array( (int) $instructor_id, $course['instructors'], true ) && ! isset( $found[ $course['id'] ] ) ) {
				$found[ $course['id'] ] = $course;
			}
		}
		return array_values( $found );
	}
}
