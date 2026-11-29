<?php
/**
 * Education: the course and instructor content types, the course taxonomies and the fields of
 * both (bilet-e/ONERI.md K30).
 *
 * - arnsmesu_course: the public course page (title, text, image, excerpt) at /course/<slug>/, the
 *   archive at /courses/. Its fields are post meta: duration (text), the youngest and oldest
 *   age (whole numbers, kept only when given), the language of teaching, the price (decimal
 *   text; empty: no enrolment here, only the application), the location, the instructors (a
 *   list of instructor IDs) and whether the course takes applications (then it has no
 *   enrolment button). The fields are read on the post of the default language
 *   (ARNSMESU_Multilingual::original_id()); titles and links come in the visitor's language.
 * - arnsmesu_instructor: the public instructor profile (photo as the featured image, biography as
 *   the text) with the job title and the expertise; listed under the courses menu.
 * - arnsmesu_course_subject (subjects, hierarchical), arnsmesu_course_level (levels) and
 *   arnsmesu_course_format (formats; the site adds its own terms, e.g. In person, Online, Hybrid).
 *
 * The names carry this plugin's prefix (WordPress.org's rule); ARN Smart Vendix keeps courses,
 * instructors and their terms under its own names and moves them over when it takes the module
 * over. Posts are content: uninstalling leaves them; the three taxonomies are in the shared
 * uninstall list.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Post_Types {

	const COURSE     = 'arnsmesu_course';
	const INSTRUCTOR = 'arnsmesu_instructor';
	const SUBJECT    = 'arnsmesu_course_subject';
	const LEVEL      = 'arnsmesu_course_level';
	const FORMAT     = 'arnsmesu_course_format';

	const META_DURATION    = '_arnvx_ed_duration';
	const META_AGE_MIN     = '_arnvx_ed_age_min';
	const META_AGE_MAX     = '_arnvx_ed_age_max';
	const META_LANGUAGE    = '_arnvx_ed_language';
	const META_PRICE       = '_arnvx_ed_price';
	const META_LOCATION    = '_arnvx_ed_location';
	const META_INSTRUCTORS = '_arnvx_ed_instructors';
	const META_APPLY       = '_arnvx_ed_apply';

	const META_JOB_TITLE = '_arnvx_ed_job_title';
	const META_EXPERTISE = '_arnvx_ed_expertise';

	/** Oldest age a course may name. */
	const MAX_AGE = 120;

	/** @var array[] Courses read in this request, by original ID. */
	private static $courses = array();

	/**
	 * Registers the types and the taxonomies (init, while the module is on).
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::COURSE,
			array(
				'labels'        => array(
					'name'          => __( 'Courses', 'arn-smart-site-utilities-for-elementor' ),
					'singular_name' => __( 'Course', 'arn-smart-site-utilities-for-elementor' ),
					'add_new_item'  => __( 'Add New Course', 'arn-smart-site-utilities-for-elementor' ),
					'edit_item'     => __( 'Edit Course', 'arn-smart-site-utilities-for-elementor' ),
					'new_item'      => __( 'New Course', 'arn-smart-site-utilities-for-elementor' ),
					'view_item'     => __( 'View Course', 'arn-smart-site-utilities-for-elementor' ),
					'search_items'  => __( 'Search Courses', 'arn-smart-site-utilities-for-elementor' ),
					'not_found'     => __( 'No courses found.', 'arn-smart-site-utilities-for-elementor' ),
					'all_items'     => __( 'All Courses', 'arn-smart-site-utilities-for-elementor' ),
					'menu_name'     => __( 'Courses', 'arn-smart-site-utilities-for-elementor' ),
				),
				'public'        => true,
				'has_archive'   => 'courses',
				'rewrite'       => array(
					'slug'       => 'course',
					'with_front' => false,
				),
				'menu_icon'     => 'dashicons-welcome-learn-more',
				'menu_position' => 28,
				'supports'      => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
				'show_in_rest'  => true,
				'taxonomies'    => array( self::SUBJECT, self::LEVEL, self::FORMAT ),
			)
		);
		register_post_type(
			self::INSTRUCTOR,
			array(
				'labels'       => array(
					'name'          => __( 'Instructors', 'arn-smart-site-utilities-for-elementor' ),
					'singular_name' => __( 'Instructor', 'arn-smart-site-utilities-for-elementor' ),
					'add_new_item'  => __( 'Add New Instructor', 'arn-smart-site-utilities-for-elementor' ),
					'edit_item'     => __( 'Edit Instructor', 'arn-smart-site-utilities-for-elementor' ),
					'new_item'      => __( 'New Instructor', 'arn-smart-site-utilities-for-elementor' ),
					'view_item'     => __( 'View Instructor', 'arn-smart-site-utilities-for-elementor' ),
					'search_items'  => __( 'Search Instructors', 'arn-smart-site-utilities-for-elementor' ),
					'not_found'     => __( 'No instructors found.', 'arn-smart-site-utilities-for-elementor' ),
					'all_items'     => __( 'Instructors', 'arn-smart-site-utilities-for-elementor' ),
				),
				'public'       => true,
				'has_archive'  => 'instructors',
				'rewrite'      => array(
					'slug'       => 'instructor',
					'with_front' => false,
				),
				'show_in_menu' => 'edit.php?post_type=' . self::COURSE,
				'supports'     => array( 'title', 'editor', 'thumbnail', 'revisions' ),
				'show_in_rest' => true,
			)
		);
		$taxonomies = array(
			self::SUBJECT => array(
				'name'         => __( 'Subjects', 'arn-smart-site-utilities-for-elementor' ),
				'singular'     => __( 'Subject', 'arn-smart-site-utilities-for-elementor' ),
				'slug'         => 'course-subject',
				'hierarchical' => true,
			),
			self::LEVEL   => array(
				'name'         => __( 'Levels', 'arn-smart-site-utilities-for-elementor' ),
				'singular'     => __( 'Level', 'arn-smart-site-utilities-for-elementor' ),
				'slug'         => 'course-level',
				'hierarchical' => false,
			),
			self::FORMAT  => array(
				'name'         => __( 'Formats', 'arn-smart-site-utilities-for-elementor' ),
				'singular'     => __( 'Format', 'arn-smart-site-utilities-for-elementor' ),
				'slug'         => 'course-format',
				'hierarchical' => false,
			),
		);
		foreach ( $taxonomies as $taxonomy => $args ) {
			register_taxonomy(
				$taxonomy,
				self::COURSE,
				array(
					'labels'            => array(
						'name'          => $args['name'],
						'singular_name' => $args['singular'],
						'menu_name'     => $args['name'],
					),
					'hierarchical'      => $args['hierarchical'],
					'public'            => true,
					'show_admin_column' => true,
					'show_in_rest'      => true,
					'rewrite'           => array(
						'slug'       => $args['slug'],
						'with_front' => false,
					),
				)
			);
		}
		// The addresses of the new types: once, for a manager, when they are missing from the stored rules.
		if ( is_admin() && current_user_can( 'manage_options' ) && ! self::rules_present() ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Whether the stored rewrite rules know the course addresses.
	 *
	 * @return bool
	 */
	private static function rules_present() {
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) || ! $rules ) {
			// Plain addresses (no rules at all) need no flush.
			return '' === (string) get_option( 'permalink_structure' );
		}
		foreach ( $rules as $query ) {
			if ( false !== strpos( (string) $query, self::COURSE . '=' ) ) {
				return true;
			}
		}
		return false;
	}

	/* Reading a course ------------------------------------------------------------------------- */

	/**
	 * The post of the default language of a course or an instructor.
	 *
	 * @param int    $post_id Post (any language).
	 * @param string $type    Post type (default: the course type).
	 * @return int
	 */
	public static function original_id( $post_id, $type = self::COURSE ) {
		return ARNSMESU_Multilingual::original_id( (int) $post_id, $type );
	}

	/**
	 * Whether a post is a published course or instructor others can see (no password).
	 *
	 * @param int    $post_id Post.
	 * @param string $type    Post type (default: the course type).
	 * @return bool
	 */
	public static function is_public( $post_id, $type = self::COURSE ) {
		$post = get_post( (int) $post_id );
		return $post instanceof WP_Post && $type === $post->post_type && 'publish' === $post->post_status && '' === (string) $post->post_password;
	}

	/**
	 * A course's fields as the page, the catalogue and the checks use them, read from the post of
	 * the default language (cached for the request).
	 *
	 * @param int  $post_id Course (any language).
	 * @param bool $fresh   Read past this request's copy.
	 * @return array|null id (original), title and url (in the current language), duration,
	 *                    age_min and age_max (int|null), language, price (float|null), location,
	 *                    instructors (int[], originals), apply (bool); null for a post that is not
	 *                    a course.
	 */
	public static function course( $post_id, $fresh = false ) {
		$post_id = (int) $post_id;
		if ( self::COURSE !== get_post_type( $post_id ) ) {
			return null;
		}
		$original = self::original_id( $post_id );
		if ( $fresh || ! isset( self::$courses[ $original ] ) ) {
			$meta  = static function ( $key ) use ( $original ) {
				return get_post_meta( $original, $key, true );
			};
			$price = (string) $meta( self::META_PRICE );

			self::$courses[ $original ] = array(
				'id'          => $original,
				'duration'    => (string) $meta( self::META_DURATION ),
				'age_min'     => self::age( $meta( self::META_AGE_MIN ) ),
				'age_max'     => self::age( $meta( self::META_AGE_MAX ) ),
				'language'    => (string) $meta( self::META_LANGUAGE ),
				'price'       => is_numeric( $price ) && (float) $price > 0 ? round( (float) $price, ARNSMESU_Education::decimals() ) : null,
				'location'    => (string) $meta( self::META_LOCATION ),
				'instructors' => self::ids( $meta( self::META_INSTRUCTORS ) ),
				'apply'       => '1' === (string) $meta( self::META_APPLY ),
			);
		}
		$course          = self::$courses[ $original ];
		$shown           = ARNSMESU_Multilingual::object_id( $original, self::COURSE );
		$course['title'] = wp_strip_all_tags( get_the_title( $shown ) );
		$course['url']   = (string) get_permalink( $shown );
		return $course;
	}

	/**
	 * Forgets this request's copies of the courses (after a save).
	 *
	 * @return void
	 */
	public static function forget() {
		self::$courses = array();
	}

	/**
	 * The course's title in the current language.
	 *
	 * @param int $course_id Course (original).
	 * @return string Plain text.
	 */
	public static function title( $course_id ) {
		$id = ARNSMESU_Multilingual::object_id( (int) $course_id, self::COURSE );
		return $id > 0 && self::COURSE === get_post_type( $id ) ? wp_strip_all_tags( get_the_title( $id ) ) : '';
	}

	/**
	 * The names of a course's terms of one taxonomy, in the current language.
	 *
	 * @param int    $post_id  Course (the post shown).
	 * @param string $taxonomy Taxonomy.
	 * @return string[]
	 */
	public static function term_names( $post_id, $taxonomy ) {
		$terms = get_the_terms( (int) $post_id, $taxonomy );
		return is_array( $terms ) ? wp_list_pluck( $terms, 'name' ) : array();
	}

	/**
	 * The age range of a course as text ("8–12 years", "From 16 years", "Up to 10 years"), '' for none.
	 *
	 * @param array $course course().
	 * @return string
	 */
	public static function age_text( array $course ) {
		if ( null !== $course['age_min'] && null !== $course['age_max'] ) {
			/* translators: 1: youngest age, 2: oldest age. */
			return sprintf( __( '%1$d–%2$d years', 'arn-smart-site-utilities-for-elementor' ), $course['age_min'], $course['age_max'] );
		}
		if ( null !== $course['age_min'] ) {
			/* translators: %d: youngest age. */
			return sprintf( __( 'From %d years', 'arn-smart-site-utilities-for-elementor' ), $course['age_min'] );
		}
		if ( null !== $course['age_max'] ) {
			/* translators: %d: oldest age. */
			return sprintf( __( 'Up to %d years', 'arn-smart-site-utilities-for-elementor' ), $course['age_max'] );
		}
		return '';
	}

	/**
	 * An age field as a whole number, null for none.
	 *
	 * @param mixed $value Stored or given value.
	 * @return int|null
	 */
	public static function age( $value ) {
		if ( ! is_scalar( $value ) || '' === trim( (string) $value ) || ! is_numeric( $value ) ) {
			return null;
		}
		return max( 0, min( self::MAX_AGE, (int) $value ) );
	}

	/**
	 * A list of post IDs, positive and unique.
	 *
	 * @param mixed $value Stored or given list.
	 * @return int[]
	 */
	public static function ids( $value ) {
		$ids = array();
		foreach ( is_array( $value ) ? $value : array() as $id ) {
			$id = is_scalar( $id ) ? absint( $id ) : 0;
			if ( $id > 0 && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/* Reading an instructor -------------------------------------------------------------------- */

	/**
	 * An instructor's profile: the fields of the given post, else of its post in the default language.
	 *
	 * @param int $post_id Instructor (any language).
	 * @return array|null id (original), title and url (current language), job_title, expertise,
	 *                    photo_id; null for a post that is not a public instructor.
	 */
	public static function instructor( $post_id ) {
		$original = self::original_id( (int) $post_id, self::INSTRUCTOR );
		$shown    = ARNSMESU_Multilingual::object_id( $original, self::INSTRUCTOR );
		if ( ! self::is_public( $shown, self::INSTRUCTOR ) ) {
			return null;
		}
		$field = static function ( $key ) use ( $shown, $original ) {
			$value = (string) get_post_meta( $shown, $key, true );
			return '' !== $value ? $value : (string) get_post_meta( $original, $key, true );
		};
		return array(
			'id'        => $original,
			'title'     => wp_strip_all_tags( get_the_title( $shown ) ),
			'url'       => (string) get_permalink( $shown ),
			'job_title' => $field( self::META_JOB_TITLE ),
			'expertise' => $field( self::META_EXPERTISE ),
			'photo_id'  => (int) get_post_thumbnail_id( $shown ),
		);
	}
}
