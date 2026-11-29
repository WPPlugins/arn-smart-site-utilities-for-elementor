<?php
/**
 * Site type variant of the setup wizard: Real Estate & Construction → Developer (VDX-F-072 b;
 * ARNSMESU_Setup_Wizard_Types merges it into real-estate.php).
 *
 * A construction company or property developer (the sample company Corvane Developments):
 * projects with their units and finished work. It keeps the type's features, steps and backup
 * kinds; only the Simple level's summary and feature list differ.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'real-estate',
	'variants' => array(
		'developer' => array(
			'label'  => __( 'Developer', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Projects with their units and finished work.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary'  => __( 'Projects with their units, finished work and a map, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
					'features' => array( 'listings', 'listing_map', 'seo' ),
				),
			),
		),
	),
);
