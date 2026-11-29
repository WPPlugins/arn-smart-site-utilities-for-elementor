<?php
/**
 * Site type variant of the setup wizard: Healthcare → Hospital (VDX-F-072 c;
 * ARNSMESU_Setup_Wizard_Types merges it into healthcare.php).
 *
 * A hospital (the sample Kestrelmoor Hospital): departments, outpatient clinics, imaging and an
 * emergency page. This plugin books on one calendar, so the hospital's appointments are made on
 * it too (no calendar per clinician). It keeps the type's features, steps and backup kinds; only
 * the Simple level's summary differs.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'healthcare',
	'variants' => array(
		'hospital' => array(
			'label'  => __( 'Hospital', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Departments, outpatient clinics, imaging and an emergency page.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary' => __( 'Outpatient appointments on one calendar without double booking, departments, doctors and an emergency page, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
		),
	),
);
