<?php
/**
 * Site type of the setup wizard: Education (VDX-F-072 e, wave e8; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * The type itself is a course center (language schools, training and tutoring centers); the
 * sub-options School (education-school.php) and Independent instructor (education-instructor.php)
 * are their own files, as in Vendix Pro. The feature "education" switches the education module on (courses with intakes and one price,
 * instructors, the filtered course catalogue, enrolment and an "Apply" link to an application
 * form); the courses themselves are at /courses/ (the archive of the course type). The feature
 * "education_pages" runs the four steps of the demo installer (includes/setup-demo/wizard-steps.php,
 * writer includes/education/demo/writer.php; demos "education-center", "education-school" and
 * "education-instructor"): the sample instructors and courses with their intakes, the pages, the
 * contact form and the menus, before the trial lesson step. News are posts and the timetable
 * can be the events calendar. The feature "trial_lessons" (wave e9, a switch in Simple)
 * switches the bookings module on too, as the bookings site types do
 * (bookings/demo/wizard-type.php): the step "trial_lessons_setup" (ARNSMESU_Education_Trial::apply)
 * writes the "Trial lesson" service on the one Calendar that course pages offer.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_bookings_type = require dirname( __DIR__ ) . '/bookings/demo/wizard-type.php';
$arnsmesu_demo_steps    = require dirname( __DIR__ ) . '/setup-demo/wizard-steps.php';

return array(
	'label'           => __( 'Education', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Course centers, schools and instructors with a course catalogue and enrolment.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-welcome-learn-more',
	'order'           => 64,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for an education site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Course center', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of education business', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Courses with intakes and one price, instructors, a filtered course catalogue and enrolment, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'education', 'education_pages', 'seo' ),
			'offer'    => array( 'trial_lessons' ),
		),
		// The other edition's level: shown with a badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
	'catalog'         => array(
		'education'       => array(
			'group'   => 'site',
			'label'   => __( 'Courses and enrolment', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'Courses with intakes and one price, instructors, a course catalogue filtered by subject, level, format and age, enrolment and an "Apply" link to your application form. Online enrolment needs WooCommerce.', 'arn-smart-site-utilities-for-elementor' ),
			'modules' => array(
				'smart_features' => array(
					'education' => array(
						'enabled' => true,
					),
				),
			),
		),
		'trial_lessons'   => array(
			'group'   => 'site',
			'label'   => __( 'Trial lessons', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'A free trial lesson booked online on your one appointment calendar, offered on every course page. Turns online booking on.', 'arn-smart-site-utilities-for-elementor' ),
			'modules' => array(
				'smart_features' => array(
					'bookings' => $arnsmesu_bookings_type['module'],
				),
			),
		),
		'education_pages' => array(
			'group' => 'site',
			'label' => __( 'Sample courses and pages', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'Sample instructors and courses with their intakes to edit (no sample enrolments), with the pages, form and menus of the demo. The courses need "Courses and enrolment".', 'arn-smart-site-utilities-for-elementor' ),
		),
	),
	'steps'           => array_merge(
		array_map(
			static function ( $step ) {
				$step['feature'] = 'education_pages';
				return $step;
			},
			$arnsmesu_demo_steps['steps']
		),
		array(
			'trial_lessons_setup' => array(
				'label'    => __( 'Trial lesson on the appointment calendar', 'arn-smart-site-utilities-for-elementor' ),
				'callback' => 'ARNSMESU_Education_Trial::apply',
				'feature'  => 'trial_lessons',
			),
		)
	),
	'backup_kinds'    => $arnsmesu_demo_steps['backup_kinds'],
);
