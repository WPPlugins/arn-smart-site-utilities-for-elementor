<?php
/**
 * Listings (VDX-F-072 b): built-in type family "service" (Service center).
 * The content model of ARN Smart Vendix's Auto Service demo (demo-b/auto-service.json),
 * Free fields only: the same post type, taxonomy and field keys, so a site keeps its data
 * when it moves on. The profile holds the values that differ from
 * ARNSMESU_Listings::profile_template(). Shape: ARNSMESU_Listings::family().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'family'      => 'service',
	'label'       => __( 'Service center', 'arn-smart-site-utilities-for-elementor' ),
	'description' => __( 'Services with starting prices and categories.', 'arn-smart-site-utilities-for-elementor' ),
	'types'       => array(
		'sv_service' => array(
			'family'     => 'service',
			'post_type'  => array(
				'key'      => 'sv_service',
				'plural'   => __( 'Services', 'arn-smart-site-utilities-for-elementor' ),
				'singular' => __( 'Service', 'arn-smart-site-utilities-for-elementor' ),
				'slug'     => 'service',
				'public'   => 1,
				'archive'  => 1,
				'icon'     => 'dashicons-admin-tools',
				'menu'     => '',
				'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'page-attributes', 'revisions' ),
			),
			'taxonomies' => array( 'sv_category' ),
			'groups'     => array(
				'sv_service_details' => array(
					'title' => __( 'Service Details', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'fields'     => array(
				'sv_price_from' => array(
					'label' => __( 'Price From', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'sv_service_details',
					'help'  => __( '0 shows Free.', 'arn-smart-site-utilities-for-elementor' ),
					'unit'  => 'USD',
				),
				'sv_price_note' => array(
					'label' => __( 'Price Note', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'sv_service_details',
					'help'  => __( 'For example: per axle, plus parts.', 'arn-smart-site-utilities-for-elementor' ),
				),
				'sv_duration' => array(
					'label' => __( 'Typical Time', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'sv_service_details',
				),
				'sv_included' => array(
					'label' => __( 'What Is Included', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 'sv_service_details',
				),
				'sv_bookable' => array(
					'label'   => __( 'Can Be Booked Online', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'toggle',
					'group'   => 'sv_service_details',
					'default' => '1',
				),
				'sv_icon' => array(
					'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'sv_service_details',
					'help'  => __( 'Icon Manager name.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'profile'    => array(
				'roles'      => array(
					'price' => 'sv_price_from',
				),
				'card'       => array( 'sv_duration', 'sv_price_note' ),
				'filters'    => array(
					array(
						'key'    => 'tax:sv_category',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
				),
				'submission' => array(
					'taxonomies' => array( 'sv_category' ),
				),
				'contact'    => 'site',
				'favorites'  => 0,
			),
		),
	),
	'taxonomies'  => array(
		'sv_category' => array(
			'plural'       => __( 'Service Categories', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Service Category', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'service-category',
			'column'       => 1,
		),
	),
);
