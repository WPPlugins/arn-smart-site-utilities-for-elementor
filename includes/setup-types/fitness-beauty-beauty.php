<?php
/**
 * Site type variant of the setup wizard: Fitness & Beauty → Beauty salon, spa or barber
 * (VDX-F-072 c; ARNSMESU_Setup_Wizard_Types merges it into fitness-beauty.php).
 *
 * A salon and spa with a barber room (the sample Sorrelby Salon & Spa): services and prices, a
 * team page and online appointments. It keeps the type's features, steps and backup kinds; only
 * the Simple level's summary differs.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'fitness-beauty',
	'variants' => array(
		'beauty' => array(
			'label'  => __( 'Beauty salon, spa or barber', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'Services and prices, a team page and online appointments.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary' => __( 'Online appointments on one calendar without double booking, services with prices and your team, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
		),
	),
);
