<?php
/**
 * Site type variant of the setup wizard: Law → Solo lawyer (VDX-F-072 c;
 * ARNSMESU_Setup_Wizard_Types merges it into law.php).
 *
 * One lawyer handles every matter (the sample Quillan Law Office). It keeps the type's
 * features, steps and backup kinds; only the Simple level's summary differs.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'law',
	'variants' => array(
		'solo' => array(
			'label'  => __( 'Solo lawyer', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'One lawyer handles every matter.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary' => __( 'Consultation booking without double booking, practice areas and articles, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
		),
	),
);
