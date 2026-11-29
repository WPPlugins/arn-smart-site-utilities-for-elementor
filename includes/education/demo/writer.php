<?php
/**
 * Education (VDX-F-072 e): the writer of the education demos for the demo installer of the setup
 * wizard (ARNSMESU_Setup_Demo, includes/setup-demo/; its class docblock describes the keys): the
 * course center (type "education"), the school or academy (variant "school") and the independent
 * instructor (variant "instructor"). Their data is the Simple level of Vendix Pro's demos of the
 * same IDs, with this plugin's widgets.
 *
 * The installer reads this file while the module may still be off (the setup wizard turns it
 * on), so the callbacks are "Class::method" strings, loaded only when it calls them:
 *   setup  the subjects, levels and formats, the instructors and the courses with their intakes
 *          (ARNSMESU_Education_Demo);
 *   parts  the course catalog and the instructors (ARNSMESU_Education_Demo::part());
 *   undo   the intakes of the deleted sample courses.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'    => __( 'Education', 'arn-smart-site-utilities-for-elementor' ),
	'data_dir' => __DIR__ . '/data',
	'demos'    => array(
		'education-center'     => array(
			'type'    => 'education',
			'variant' => '',
		),
		'education-school'     => array(
			'type'    => 'education',
			'variant' => 'school',
		),
		'education-instructor' => array(
			'type'    => 'education',
			'variant' => 'instructor',
		),
	),
	'setup'    => 'ARNSMESU_Education_Demo::setup',
	'parts'    => array(
		'new:ed-catalog'     => 'ARNSMESU_Education_Demo::part',
		'new:ed-instructors' => 'ARNSMESU_Education_Demo::part',
	),
	'undo'     => 'ARNSMESU_Education_Demo::undo',
);
