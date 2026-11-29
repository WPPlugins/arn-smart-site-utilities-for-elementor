<?php
/**
 * Listings (VDX-F-072 b): what the listing site types of the setup wizard share
 * (includes/setup-types/classifieds.php, real-estate.php, auto-marine.php and jobs.php take
 * these keys; ARNSMESU_Setup_Wizard_Types describes them):
 *
 *   catalog       the listing features. "listings" carries the demo: while it is off, the
 *                 demo steps do not run (its setup step turns the Listings module and the
 *                 demo's types on). The listings writer of the demo writes the others into
 *                 the profiles of the types. Each type lists the ones it turns on.
 *   steps         the four steps of the demo installer (includes/setup-demo/wizard-steps.php),
 *                 tied to the feature "listings".
 *   backup_kinds  the installer's: sample records and profile posts (deleted for good by Undo
 *                 setup, only those carrying the setup marker), demo pages (to the Trash).
 *
 * Plain data with WordPress functions only; a step callback is a "Class::method" string of a
 * setup wizard class that only Apply resolves.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_demo_steps = require dirname( __DIR__, 2 ) . '/setup-demo/wizard-steps.php';

return array(
	'catalog'      => array(
		'listings'          => array(
			'group' => 'site',
			'label' => __( 'Listings', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'Content types with their fields, search filters and sample listings to edit. Turns Listings on in Smart Features.', 'arn-smart-site-utilities-for-elementor' ),
		),
		'listing_submit'    => array(
			'group' => 'site',
			'label' => __( 'Posting from the site', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'Members post and manage their own listings on a page of the site; new listings wait for your approval.', 'arn-smart-site-utilities-for-elementor' ),
		),
		'listing_map'       => array(
			'group' => 'site',
			'label' => __( 'Listing map', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'An OpenStreetMap map on listings; it loads after a click. Exact addresses stay hidden unless a listing shows them.', 'arn-smart-site-utilities-for-elementor' ),
		),
		'listing_favorites' => array(
			'group' => 'site',
			'label' => __( 'Saved listings', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'Visitors save listings to a list on a page of the site.', 'arn-smart-site-utilities-for-elementor' ),
		),
		'listing_compare'   => array(
			'group' => 'site',
			'label' => __( 'Compare vehicles', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'Up to four vehicles side by side.', 'arn-smart-site-utilities-for-elementor' ),
		),
		'listing_report'    => array(
			'group' => 'site',
			'label' => __( 'Report a listing', 'arn-smart-site-utilities-for-elementor' ),
			'desc'  => __( 'Visitors report illegal or misleading listings; you decide, and the owner gets a statement of reasons and can appeal.', 'arn-smart-site-utilities-for-elementor' ),
		),
	),
	'steps'        => array_map(
		static function ( $step ) {
			$step['feature'] = 'listings';
			return $step;
		},
		$arnsmesu_demo_steps['steps']
	),
	'backup_kinds' => $arnsmesu_demo_steps['backup_kinds'],
);
