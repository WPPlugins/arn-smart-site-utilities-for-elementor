<?php
/**
 * Site type variant of the setup wizard: Education → School or academy (PZ2-ST07-05, the Free
 * share of the type plan 07-education.md; ARNSMESU_Setup_Wizard_Types merges it into
 * education.php).
 *
 * A school or academy with classes and terms: the type's education module, students apply
 * through the course application form (an ARN Form page, no documents) and its demo
 * ("education-school") has a page for families. Its key is that of Vendix Pro's variant, so a setup made here
 * keeps its sub-option there.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'education',
	'variants' => array(
		'school' => array(
			'label'  => __( 'School or academy', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Classes and terms with an application form and a page of questions for parents.', 'arn-smart-site-utilities-for-elementor' ),
			'order'  => 10,
			'levels' => array(
				'simple' => array(
					'summary' => __( 'Classes and terms with one price, teachers, a filtered class catalogue, applications through your form and an FAQ page, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
		),
	),
);
