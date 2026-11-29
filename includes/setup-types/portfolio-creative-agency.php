<?php
/**
 * Site type variant of the setup wizard: Portfolio & Creative → Agency (VDX-F-072 c;
 * ARNSMESU_Setup_Wizard_Types merges it into portfolio-creative.php).
 *
 * An agency (the sample Tessary Agency): selected work, services and the team behind them.
 * Online booking is offered switched off; the type's steps and backup kinds stay (the booking
 * step runs only while it is on).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'portfolio-creative',
	'variants' => array(
		'agency' => array(
			'label'  => __( 'Agency', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Selected work, services and the team behind them.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary'  => __( 'Selected work, services, your team and a project brief form, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
					'features' => array( 'seo' ),
					'offer'    => array( 'bookings' ),
				),
			),
		),
	),
);
