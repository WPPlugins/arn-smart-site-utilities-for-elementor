<?php
/**
 * Site type variant of the setup wizard: Healthcare → Private practice (VDX-F-072 c;
 * ARNSMESU_Setup_Wizard_Types merges it into healthcare.php).
 *
 * One physician (the sample Rowcastle Family Practice): services, a visit booking page and
 * patient information. It keeps the type's features, steps and backup kinds; only the Simple
 * level's summary differs.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'healthcare',
	'variants' => array(
		'practice' => array(
			'label'  => __( 'Private practice', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'One physician: services, a visit booking page and patient information.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary' => __( 'Online visit booking without double booking, services and patient information, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
		),
	),
);
