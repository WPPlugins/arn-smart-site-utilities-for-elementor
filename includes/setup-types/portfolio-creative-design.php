<?php
/**
 * Site type variant of the setup wizard: Portfolio & Creative → Design studio (VDX-F-072 c;
 * ARNSMESU_Setup_Wizard_Types merges it into portfolio-creative.php).
 *
 * A design studio (the sample Plumb & Kerning): case studies, services and a studio page. Online
 * booking is offered switched off; the type's steps and backup kinds stay (the booking step runs
 * only while it is on).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'portfolio-creative',
	'variants' => array(
		'design' => array(
			'label'  => __( 'Design studio', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Case studies, services and a studio page.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary'  => __( 'Your work, services and a project brief form, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
					'features' => array( 'seo' ),
					'offer'    => array( 'bookings' ),
				),
			),
		),
	),
);
