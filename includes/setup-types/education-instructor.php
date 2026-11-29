<?php
/**
 * Site type variant of the setup wizard: Education → Independent instructor (PZ2-ST07-05, the
 * Free share of the type plan 07-education.md; ARNSMESU_Setup_Wizard_Types merges it into
 * education.php).
 *
 * One teacher, tutor or coach with their own courses and workshops: the type's education module,
 * usually with direct enrollment rather than applications; the levels and pages are the type's.
 * Its key is that of Vendix Pro's variant, so a setup made here keeps its sub-option there.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'education',
	'variants' => array(
		'instructor' => array(
			'label' => __( 'Independent instructor', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'A teacher, tutor or coach with their own courses and workshops.', 'arn-smart-site-utilities-for-elementor' ),
			'order' => 20,
		),
	),
);
