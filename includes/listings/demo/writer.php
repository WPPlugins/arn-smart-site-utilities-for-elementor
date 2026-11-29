<?php
/**
 * Listings (VDX-F-072 b): the writer of the listing demos for the demo installer of the setup
 * wizard (ARNSMESU_Setup_Demo, includes/setup-demo/; its class docblock describes the keys).
 *
 * The installer reads this file while the module may still be off (the demo's setup step
 * turns it on), so the callbacks are "Class::method" strings, loaded only when it calls them:
 *   setup      the module on, the demo's built-in types on with their profile switches
 *              (ARNSMESU_Listings_Demo::setup);
 *   fields     the fields of a built-in type, sanitize their stored form;
 *   owner      the site's owner of visitors' listings (no demo user is made);
 *   records    the module meta of a listing: source, rank, newest order, expiry, state;
 *   parts      the listings widgets of the "new:" parts;
 *   forms      a form to the owner of a listing or a job application stays on the listing
 *              itself (the module prints them there);
 *   undo       a type with posts the demo did not make stays on (its owner is told once);
 *              the daily expiry event follows the restored settings; what kept_on turned
 *              on goes back when no listing of the demo's types is left;
 *   restored   the same when a later Undo setup put the settings back after the content;
 *   kept_on    Undo setup put the settings back while the content stays: a type of the
 *              demo with listings stays on with the module.
 *
 * This plugin has no job portal: the Jobs & Careers type is the careers page of one company.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'    => __( 'Listings', 'arn-smart-site-utilities-for-elementor' ),
	'data_dir' => __DIR__ . '/data',
	'demos'    => array(
		'classifieds'           => array(
			'type'    => 'classifieds',
			'variant' => '',
		),
		'real-estate-agency'    => array(
			'type'    => 'real-estate',
			'variant' => '',
		),
		'real-estate-developer' => array(
			'type'    => 'real-estate',
			'variant' => 'developer',
		),
		'auto-dealer'           => array(
			'type'    => 'auto-marine',
			'variant' => '',
		),
		'auto-service'          => array(
			'type'    => 'auto-marine',
			'variant' => 'service',
		),
		'careers-page'          => array(
			'type'    => 'jobs',
			'variant' => '',
		),
	),
	'setup'    => 'ARNSMESU_Listings_Demo::setup',
	'fields'   => 'ARNSMESU_Listings_Demo::fields',
	'sanitize' => 'ARNSMESU_Listings_Demo::sanitize',
	'owner'    => 'ARNSMESU_Listings_Demo::owner',
	'records'  => 'ARNSMESU_Listings_Demo::record',
	'parts'    => array_fill_keys(
		array(
			'new:listing-search',
			'new:listing-results',
			'new:term-cards',
			'new:listing-categories',
			'new:mortgage-calculator',
			'new:finance-calculator',
			'new:listing-submit',
			'new:listing-dashboard',
			'new:favorites',
			'new:listing-compare',
		),
		'ARNSMESU_Listings_Demo_Pages::part'
	),
	'forms'    => 'ARNSMESU_Listings_Demo_Pages::form',
	'undo'     => 'ARNSMESU_Listings_Demo::undo',
	'restored' => 'ARNSMESU_Listings_Demo::undo',
	'kept_on'  => 'ARNSMESU_Listings_Demo::keep_on',
);
