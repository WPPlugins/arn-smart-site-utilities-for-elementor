<?php
/**
 * Site type variant of the setup wizard: Auto & Marine → Service Center (VDX-F-072 b;
 * ARNSMESU_Setup_Wizard_Types merges it into auto-marine.php).
 *
 * A workshop (the sample workshop Quarrybrook Auto Care): a service menu with prices and a
 * request form. The demo claims no manufacturer's authorisation. It keeps the type's
 * features, steps and backup kinds; only the Simple level's summary and feature list differ.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'auto-marine',
	'variants' => array(
		'service' => array(
			'label'  => __( 'Service Center', 'arn-smart-site-utilities-for-elementor' ),
			'desc'   => __( 'A service menu with prices and a request form.', 'arn-smart-site-utilities-for-elementor' ),
			'levels' => array(
				'simple' => array(
					'summary'  => __( 'A service menu with prices and a service request form, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
					'features' => array( 'listings', 'seo' ),
				),
			),
		),
	),
);
