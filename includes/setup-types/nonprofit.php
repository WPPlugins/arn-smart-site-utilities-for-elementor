<?php
/**
 * Site type of the setup wizard: Nonprofit (VDX-F-072 e, wave e5; the keys are described in
 * ARNSMESU_Setup_Wizard_Types).
 *
 * The type itself is a charity or association that raises money: the feature "donations"
 * switches the donations module on (one campaign with a goal, one-off donations with suggested
 * and free amounts, numbered e-mail receipts, donations recorded by hand); the campaign itself
 * is at /campaigns/ (the archive of the campaign type). The feature "nonprofit_pages" runs the
 * four steps of the demo installer (includes/setup-demo/wizard-steps.php, writer
 * includes/donations/demo/writer.php, demo "nonprofit"): the sample campaign (no sample
 * donation), the pages, the contact form and the menus.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_demo_steps = require dirname( __DIR__ ) . '/setup-demo/wizard-steps.php';

return array(
	'label'           => __( 'Nonprofit', 'arn-smart-site-utilities-for-elementor' ),
	'desc'            => __( 'Charities and associations that raise donations for their campaigns.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'            => 'dashicons-heart',
	'order'           => 62,
	'theme_type'      => 'business',
	'plugins_title'   => __( 'Plugins for a nonprofit site', 'arn-smart-site-utilities-for-elementor' ),
	'variant_label'   => __( 'Charity or association', 'arn-smart-site-utilities-for-elementor' ),
	'variants_legend' => __( 'Kind of organization', 'arn-smart-site-utilities-for-elementor' ),
	'levels'          => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'One campaign with one-off donations, numbered e-mail receipts and donations recorded by hand, plus SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			'features' => array( 'donations', 'nonprofit_pages', 'seo' ),
		),
		// The other edition's level: shown with a badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
	'catalog'         => array(
		'donations'       => array(
			'group'   => 'site',
			'label'   => __( 'Campaign and donations', 'arn-smart-site-utilities-for-elementor' ),
			'desc'    => __( 'One campaign with a goal and progress bar, one-off donations with suggested and free amounts, numbered e-mail receipts and donations recorded by hand. Online donations need WooCommerce.', 'arn-smart-site-utilities-for-elementor' ),
			'modules' => array(
				'smart_features' => array(
					'donations' => array(
						'enabled' => true,
					),
				),
			),
		),
		'nonprofit_pages' => array(
			'group' => 'site',
			'label' => __( 'Sample campaign and pages', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'A sample campaign to edit (no sample donations), with the pages, form and menus of the demo. The campaign needs "Campaign and donations".', 'arn-smart-site-utilities-for-elementor' ),
		),
	),
	'steps'           => array_map(
		static function ( $step ) {
			$step['feature'] = 'nonprofit_pages';
			return $step;
		},
		$arnsmesu_demo_steps['steps']
	),
	'backup_kinds'    => $arnsmesu_demo_steps['backup_kinds'],
);
