<?php
/**
 * Setup wizard demos (VDX-F-072 b): the Apply steps and backup kinds every site type with a
 * demo takes into its type file (ARNSMESU_Setup_Wizard_Types describes the keys).
 *
 *   steps         the four demo steps, in their order: the writer's content types and
 *                 settings, sample records, demo images (before the pages, so pages made after
 *                 a pack arrived get the images), pages, forms and menus. Each step runs only
 *                 while the feature its type file gives it is on.
 *   backup_kinds  sample records and profile posts (deleted for good by Undo setup, only those
 *                 carrying the setup marker), demo pages (to the Trash).
 *
 * A type file sets the feature of the steps, as includes/listings/demo/wizard-type.php does:
 *
 *   $demo = require dirname( __DIR__, 2 ) . '/setup-demo/wizard-steps.php';
 *   …
 *   'steps'        => array_map(
 *       static function ( $step ) {
 *           $step['feature'] = 'listings';
 *           return $step;
 *       },
 *       $demo['steps']
 *   ),
 *   'backup_kinds' => $demo['backup_kinds'],
 *
 * Plain data with WordPress functions only; a step callback is a "Class::method" string of a
 * setup wizard class that only Apply resolves (ARNSMESU_Setup_Wizard_Demo).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'steps'        => array(
		'demo_setup'   => array(
			'label'    => __( 'Sample content types and settings', 'arn-smart-site-utilities-for-elementor' ),
			'callback' => 'ARNSMESU_Setup_Wizard_Demo::setup',
			'feature'  => '',
		),
		'demo_records' => array(
			'label'    => __( 'Sample records', 'arn-smart-site-utilities-for-elementor' ),
			'callback' => 'ARNSMESU_Setup_Wizard_Demo::records',
			'feature'  => '',
		),
		'demo_media'   => array(
			'label'    => __( 'Demo images', 'arn-smart-site-utilities-for-elementor' ),
			'callback' => 'ARNSMESU_Setup_Wizard_Demo::media',
			'feature'  => '',
		),
		'demo_pages'   => array(
			'label'    => __( 'Demo pages and menus', 'arn-smart-site-utilities-for-elementor' ),
			'callback' => 'ARNSMESU_Setup_Wizard_Demo::pages',
			'feature'  => '',
		),
	),
	'backup_kinds' => array(
		'demo_records' => array(
			'policy' => 'delete',
			/* translators: %d: number of sample records and profiles. */
			'undo'   => _n_noop( '%d sample record or profile made by the setup is deleted.', '%d sample records and profiles made by the setup are deleted.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %d: number of sample records and profiles. */
			'done'   => _n_noop( '%d sample record or profile', '%d sample records and profiles', 'arn-smart-site-utilities-for-elementor' ),
		),
		'demo_pages'   => array(
			'policy' => 'trash',
			/* translators: %d: number of demo pages. */
			'undo'   => _n_noop( '%d demo page made by the setup goes to the Trash.', '%d demo pages made by the setup go to the Trash.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %d: number of demo pages. */
			'done'   => _n_noop( '%d demo page', '%d demo pages', 'arn-smart-site-utilities-for-elementor' ),
		),
	),
);
