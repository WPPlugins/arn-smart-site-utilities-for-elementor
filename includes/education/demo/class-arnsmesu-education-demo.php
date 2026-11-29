<?php
/**
 * Education (VDX-F-072 e): the callbacks of the education writer (includes/education/demo/writer.php),
 * the course center, school and independent instructor demos. The instructors and courses are
 * posts of the module's own post types, made in the writer's "setup" with the helpers of the
 * 4.0.0-e writers (ARNSMESU_Events_Demo: terms, posts, dates):
 *   setup  the module's tables (made on this admin request when they are not there yet), the
 *          subjects, levels and formats, the instructors (job title, expertise), the courses (the
 *          course box's fields: duration, language, place, price, ages, the instructors) and their
 *          intakes (ARNSMESU_Education_Intakes::save(): dates relative to the install, schedule).
 *          No enrollment is made;
 *   parts  "new:ed-catalog" (ARN Course Catalog) and "new:ed-instructors" (ARN Instructors);
 *   undo   the intakes of the deleted sample courses (prune_intakes()).
 * A sample course that people joined since (an application, an enrollment, a seat taken or a
 * waiting list entry) is the site's: Undo setup keeps it (keep_post()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Demo {

	/** Install data keys of the instructors and the courses. */
	const INSTRUCTORS = 'instructors';

	const COURSES = 'courses';

	/** Fields of a data course the course box writes (ARNSMESU_Education_Editor::write_course()). */
	const COURSE_FIELDS = array( 'duration', 'age_min', 'age_max', 'language', 'price', 'location' );

	/**
	 * Writer "setup": the terms, instructors and courses with their intakes, while the education
	 * module is on.
	 *
	 * @param array $context ARNSMESU_Setup_Demo::context().
	 * @return array|WP_Error Post types and taxonomies of the demo (ARNSMESU_Setup_Demo_Content::setup()).
	 */
	public static function setup( array $context ) {
		$data    = $context['data'];
		$courses = isset( $data[ self::COURSES ] ) && is_array( $data[ self::COURSES ] ) ? $data[ self::COURSES ] : array();
		if ( ! $courses ) {
			return array();
		}
		if ( ! ARNSMESU_Education::enabled( ARNSMESU_Admin::get_settings() ) ) {
			ARNSMESU_Setup_Demo::note( __( 'The sample courses were not added because Education is off. Turn on "Courses and enrollment" and apply again to add them.', 'arn-smart-site-utilities-for-elementor' ) );
			return array();
		}
		ARNSMESU_Education_Schema::admin_upgrade();
		if ( ! ARNSMESU_Education_Schema::ready() ) {
			return new WP_Error( 'arnsmesu_ed_demo_tables', __( 'The education tables could not be created. Check that the database user may create tables, then apply the setup again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! post_type_exists( ARNSMESU_Education_Post_Types::COURSE ) ) {
			ARNSMESU_Education_Post_Types::register();
		}
		ARNSMESU_Events_Demo::terms( $data );

		foreach ( isset( $data[ self::INSTRUCTORS ] ) && is_array( $data[ self::INSTRUCTORS ] ) ? $data[ self::INSTRUCTORS ] : array() as $instructor ) {
			if ( ! is_array( $instructor ) || empty( $instructor['id'] ) || empty( $instructor['title'] ) ) {
				continue;
			}
			$post_id = ARNSMESU_Events_Demo::post( ARNSMESU_Education_Post_Types::INSTRUCTOR, $instructor, $context );
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			if ( ! $post_id ) {
				continue;
			}
			ARNSMESU_Education_Editor::write_instructor( $post_id, $instructor );
			ARNSMESU_Setup_Demo::set_key( $post_id, $context['demo'], (string) $instructor['id'] );
		}

		$made = 0;
		foreach ( $courses as $course ) {
			if ( ! is_array( $course ) || empty( $course['id'] ) || empty( $course['title'] ) ) {
				continue;
			}
			$post_id = ARNSMESU_Events_Demo::post( ARNSMESU_Education_Post_Types::COURSE, $course, $context );
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			if ( ! $post_id ) {
				continue;
			}
			$fields                = array_intersect_key( $course, array_flip( self::COURSE_FIELDS ) );
			$fields['instructors'] = array();
			foreach ( isset( $course['instructors'] ) ? (array) $course['instructors'] : array() as $data_id ) {
				$fields['instructors'][] = ARNSMESU_Setup_Demo::post_id_for( $context['demo'], (string) $data_id );
			}
			ARNSMESU_Education_Editor::write_course( $post_id, $fields );
			foreach ( isset( $course['intakes'] ) && is_array( $course['intakes'] ) ? $course['intakes'] : array() as $intake ) {
				if ( ! is_array( $intake ) || ! isset( $intake['start_days'] ) ) {
					continue;
				}
				$saved = ARNSMESU_Education_Intakes::save(
					array(
						'course_id'  => $post_id,
						'label'      => isset( $intake['label'] ) ? (string) $intake['label'] : '',
						'start_date' => ARNSMESU_Events_Demo::local( (int) $intake['start_days'] ),
						'end_date'   => isset( $intake['end_days'] ) ? ARNSMESU_Events_Demo::local( (int) $intake['end_days'] ) : '',
						'schedule'   => isset( $intake['schedule'] ) ? (string) $intake['schedule'] : '',
						'price'      => isset( $intake['price'] ) ? $intake['price'] : '',
						'status'     => 'open',
					)
				);
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
			}
			ARNSMESU_Setup_Demo::set_key( $post_id, $context['demo'], (string) $course['id'] );
			++$made;
		}
		if ( $made ) {
			/* translators: %d: number of sample courses. */
			ARNSMESU_Setup_Demo::note( sprintf( _n( '%d sample course was added with its intakes. Its dates, places and prices are examples: edit them before publishing.', '%d sample courses were added with their intakes. Their dates, places and prices are examples: edit them before publishing.', $made, 'arn-smart-site-utilities-for-elementor' ), $made ) );
		}
		return array(
			'types'      => array( ARNSMESU_Education_Post_Types::COURSE, ARNSMESU_Education_Post_Types::INSTRUCTOR ),
			'taxonomies' => array( ARNSMESU_Education_Post_Types::SUBJECT, ARNSMESU_Education_Post_Types::LEVEL, ARNSMESU_Education_Post_Types::FORMAT ),
		);
	}

	/**
	 * Writer part: "new:ed-catalog" (ARN Course Catalog) and "new:ed-instructors" (ARN Instructors).
	 *
	 * @param array $section Data section.
	 * @param array $texts   Data texts.
	 * @param array $context Pages context (ARNSMESU_Setup_Demo_Pages).
	 * @return array|null Elementor elements; null when the part is not built here.
	 */
	public static function part( array $section, array $texts, array $context ) {
		$settings = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
		$limit    = isset( $settings['limit'] ) ? max( 1, min( 50, (int) $settings['limit'] ) ) : 12;
		switch ( substr( (string) $section['free_source'], 4 ) ) {
			case 'ed-catalog':
				return array(
					ARNSMESU_Setup_Demo_Pages::widget(
						'arnsmesu-course-catalog',
						array(
							'limit'   => $limit,
							'subject' => isset( $settings['subject'] ) ? sanitize_title( (string) $settings['subject'] ) : '',
							'filters' => empty( $settings['filters'] ) ? '' : 'yes',
						)
					),
				);
			case 'ed-instructors':
				$course = isset( $settings['course'] ) ? ARNSMESU_Setup_Demo::post_id_for( $context['demo'], (string) $settings['course'] ) : 0;
				return array(
					ARNSMESU_Setup_Demo_Pages::widget(
						'arnsmesu-instructors',
						array(
							'course' => (string) $course,
							'limit'  => $limit,
						)
					),
				);
		}
		return null;
	}

	/**
	 * Writer "undo": the intakes of the sample courses Undo setup deleted.
	 *
	 * @param array $journal The journal of the undone apply.
	 * @return void
	 */
	public static function undo( $journal ) {
		self::prune_intakes();
	}

	/**
	 * The intakes of courses that are gone and nobody joined: no seat taken, no application, no
	 * waiting list entry and no enrollment refers to the intake. A deleted course leaves its
	 * intakes behind (the module keeps the rows of what was applied for); Undo setup of a demo
	 * removes the intakes of its sample courses.
	 *
	 * @return int Intakes removed.
	 */
	public static function prune_intakes() {
		global $wpdb;
		if ( ! ARNSMESU_Education_Schema::ready() ) {
			return 0;
		}
		$intakes = ARNSMESU_Education_Schema::table( 'intakes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; Undo setup only.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT i.id FROM %i i LEFT JOIN %i p ON p.ID = i.course_id WHERE p.ID IS NULL AND i.taken = 0 AND NOT EXISTS ( SELECT 1 FROM %i a WHERE a.intake_id = i.id ) AND NOT EXISTS ( SELECT 1 FROM %i w WHERE w.intake_id = i.id ) AND NOT EXISTS ( SELECT 1 FROM %i e WHERE e.intake_id = i.id )',
				$intakes,
				$wpdb->posts,
				ARNSMESU_Education_Schema::table( 'applications' ),
				ARNSMESU_Education_Schema::table( 'waitlist' ),
				ARNSMESU_Education_Schema::table( 'enrollments' )
			)
		);
		$ids = array_map( 'intval', (array) $ids );
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; Undo setup only.
			$wpdb->delete( $intakes, array( 'id' => $id ) );
		}
		return count( $ids );
	}

	/**
	 * Filter "arnsmesu/setup/keep_post" (ARNSMESU_Setup_Wizard_Apply::keeps()): Undo setup keeps
	 * a sample course that people joined since the apply: an application or an enrollment of the
	 * course or of one of its intakes, a seat taken or a waiting list entry on one of its intakes.
	 * Its intakes stay with it.
	 *
	 * @param bool   $keep    Whether another module keeps the post.
	 * @param int    $post_id Post the setup made.
	 * @param string $kind    Backup kind.
	 * @return bool
	 */
	public static function keep_post( $keep, $post_id, $kind ) {
		global $wpdb;
		if ( $keep || ARNSMESU_Education_Post_Types::COURSE !== get_post_type( $post_id ) || ! ARNSMESU_Education_Schema::ready() ) {
			return $keep;
		}
		$intakes = ARNSMESU_Education_Schema::table( 'intakes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; Undo setup only.
		$seat = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT i.id FROM %i i WHERE i.course_id = %d AND ( i.taken > 0 OR EXISTS ( SELECT 1 FROM %i w WHERE w.intake_id = i.id ) ) LIMIT 1',
				$intakes,
				(int) $post_id,
				ARNSMESU_Education_Schema::table( 'waitlist' )
			)
		);
		if ( null !== $seat ) {
			return true;
		}
		foreach ( array( 'applications', 'enrollments' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; Undo setup only.
			$joined = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE course_id = %d OR intake_id IN ( SELECT id FROM %i WHERE course_id = %d ) LIMIT 1',
					ARNSMESU_Education_Schema::table( $table ),
					(int) $post_id,
					$intakes,
					(int) $post_id
				)
			);
			if ( null !== $joined ) {
				return true;
			}
		}
		return false;
	}
}
