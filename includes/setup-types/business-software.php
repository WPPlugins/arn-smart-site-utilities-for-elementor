<?php
/**
 * Site type variant of the setup wizard: Business, Software & App (VDX-F-072 a;
 * ARNSMESU_Setup_Wizard_Types merges it into business.php, whose keys are
 * described in that class).
 *
 * The Vendix theme keeps the Business site type. Simple makes the four pages a
 * software site needs first (Home, Pricing, Changelog, FAQ) from the widgets of
 * this plugin, with the same sample product as Vendix Pro (Fernlog, a planner
 * for small teams): the product introduction with the app store buttons and a
 * product screen, the integrations, the feature grid, sample quotes, plans with a
 * monthly / yearly switch, a simple plan comparison, a demo and trial request
 * form, the changelog and the product questions (ARNSMESU_Setup_Wizard_Software).
 * The step "software_images" puts the product screens of those pages into the
 * Media Library, and Undo setup deletes them again. The Advanced level (more
 * pages, docs, the grouped comparison) is Vendix Pro's.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'extends'  => 'business',
	'variants' => array(
		'software' => array(
			'label'       => __( 'Software & App', 'arn-smart-site-utilities-for-elementor' ),
			'desc'        => __( 'A software product or a mobile app: features, plans, a changelog and questions.', 'arn-smart-site-utilities-for-elementor' ),
			'levels'      => array(
				'simple' => array(
					'pages' => array( 'home', 'pricing', 'changelog', 'faq' ),
				),
			),
			'page_titles' => array(
				'pricing'   => __( 'Pricing', 'arn-smart-site-utilities-for-elementor' ),
				'changelog' => __( 'Changelog', 'arn-smart-site-utilities-for-elementor' ),
			),
			'sections'    => array(
				'home'      => array(
					'ARNSMESU_Setup_Wizard_Software::hero',
					'ARNSMESU_Setup_Wizard_Software::logos',
					'ARNSMESU_Setup_Wizard_Software::features',
					'ARNSMESU_Setup_Wizard_Software::testimonials',
					'ARNSMESU_Setup_Wizard_Software::cta',
				),
				'pricing'   => array(
					'ARNSMESU_Setup_Wizard_Software::pricing',
					'ARNSMESU_Setup_Wizard_Software::compare',
					'ARNSMESU_Setup_Wizard_Software::trial',
				),
				'changelog' => array(
					'ARNSMESU_Setup_Wizard_Software::changelog',
					'ARNSMESU_Setup_Wizard_Software::cta',
				),
				'faq'       => array(
					'ARNSMESU_Setup_Wizard_Software::faq',
					'ARNSMESU_Setup_Wizard_Software::cta',
				),
			),
			'steps'       => array(
				'software_images' => array(
					'label'    => __( 'Product screens in the Media Library', 'arn-smart-site-utilities-for-elementor' ),
					'callback' => 'ARNSMESU_Setup_Wizard_Software::import_images',
				),
			),
		),
	),
);
