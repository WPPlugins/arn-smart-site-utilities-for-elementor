<?php
/**
 * Site type variant of the setup wizard: Portfolio & Creative → Artist (VDX-F-072 c;
 * ARNSMESU_Setup_Wizard_Types merges it into portfolio-creative.php).
 *
 * An artist (the sample Kilnmark Studio): works, the artist's story and commissions. Online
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
		'artist' => array(
			'label'  => __( 'Artist', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Your works, your story and commissions.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary'  => __( 'Your works, your story and a commission form, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
					'features' => array( 'seo' ),
					'offer'    => array( 'bookings' ),
				),
			),
		),
	),
);
