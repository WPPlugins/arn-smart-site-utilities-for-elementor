<?php
/**
 * Listings (VDX-F-072 b): built-in type family "project" (Real estate developer).
 * The content model of ARN Smart Vendix's Real Estate Developer demo (demo-b/real-estate-developer.json),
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
	'family'      => 'project',
	'label'       => __( 'Real estate developer', 'arn-smart-site-utilities-for-elementor' ),
	'description' => __( 'Projects with their units and a portfolio of completed work.', 'arn-smart-site-utilities-for-elementor' ),
	'types'       => array(
		're_project' => array(
			'family'     => 'project',
			'post_type'  => array(
				'key'      => 're_project',
				'plural'   => __( 'Projects', 'arn-smart-site-utilities-for-elementor' ),
				'singular' => __( 'Project', 'arn-smart-site-utilities-for-elementor' ),
				'slug'     => 'projects',
				'public'   => 1,
				'archive'  => 1,
				'icon'     => 'dashicons-building',
				'menu'     => '',
				'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
			),
			'taxonomies' => array( 're_location' ),
			'groups'     => array(
				're_project_details' => array(
					'title' => __( 'Project Details', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'fields'     => array(
				're_project_status' => array(
					'label'    => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'choice',
					'group'    => 're_project_details',
					'required' => 1,
					'choices'  => array(
						'upcoming'     => __( 'Upcoming', 'arn-smart-site-utilities-for-elementor' ),
						'construction' => __( 'Under construction', 'arn-smart-site-utilities-for-elementor' ),
						'completed'    => __( 'Completed', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				're_completion' => array(
					'label' => __( 'Completion', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_project_details',
					'help'  => __( 'For example Q4 2027 or Completed 2025.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_total_units' => array(
					'label' => __( 'Homes in the Project', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_project_details',
				),
				're_unit_types' => array(
					'label' => __( 'Home Types', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 're_project_details',
				),
				're_price_from' => array(
					'label' => __( 'Prices From', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_project_details',
					'unit'  => 'USD',
				),
				're_price_on_request' => array(
					'label' => __( 'Price on Request', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'toggle',
					'group' => 're_project_details',
				),
				're_amenities' => array(
					'label' => __( 'Amenities', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 're_project_details',
				),
				're_neighborhood' => array(
					'label' => __( 'Neighborhood', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_project_details',
				),
				're_lat' => array(
					'label' => __( 'Map Latitude', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_project_details',
					'help'  => __( 'Approximate, 2 decimals.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_lng' => array(
					'label' => __( 'Map Longitude', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_project_details',
					'help'  => __( 'Approximate, 2 decimals.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_gallery' => array(
					'label' => __( 'Photos and Renderings', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'gallery',
					'group' => 're_project_details',
				),
				're_video_url' => array(
					'label' => __( 'Video URL', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'url',
					'group' => 're_project_details',
				),
				're_tour_url' => array(
					'label' => __( '360 Tour URL', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'url',
					'group' => 're_project_details',
				),
				're_sales_contact' => array(
					'label' => __( 'Sales Contact', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_project_details',
				),
			),
			'profile'    => array(
				'roles'      => array(
					'price'            => 're_price_from',
					'price_on_request' => 're_price_on_request',
					'lat'              => 're_lat',
					'lng'              => 're_lng',
					'address'          => 're_neighborhood',
					'gallery'          => 're_gallery',
					'video'            => 're_video_url',
					'tour'             => 're_tour_url',
				),
				'card'       => array( 're_project_status', 're_completion', 're_neighborhood' ),
				'filters'    => array(
					array(
						'key'    => 'tax:re_location',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_project_status',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_price_from',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
				),
				'submission' => array(
					'taxonomies' => array( 're_location' ),
				),
				'contact'    => 'site',
				'map'        => 1,
			),
		),
		're_unit' => array(
			'family'     => 'unit',
			'post_type'  => array(
				'key'      => 're_unit',
				'plural'   => __( 'Units', 'arn-smart-site-utilities-for-elementor' ),
				'singular' => __( 'Unit', 'arn-smart-site-utilities-for-elementor' ),
				'slug'     => 'units',
				'public'   => 0,
				'archive'  => 0,
				'icon'     => 'dashicons-grid-view',
				'menu'     => 're_project',
				'supports' => array( 'title', 'revisions' ),
			),
			'taxonomies' => array(  ),
			'groups'     => array(
				're_unit_details' => array(
					'title' => __( 'Unit Details', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'fields'     => array(
				're_unit_project' => array(
					'label'    => __( 'Project', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'relation',
					'group'    => 're_unit_details',
					'required' => 1,
					'related'  => 're_project',
					'multiple' => 0,
				),
				're_unit_building' => array(
					'label' => __( 'Building', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_unit_details',
				),
				're_unit_floor' => array(
					'label' => __( 'Floor', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_unit_details',
				),
				're_unit_type' => array(
					'label'   => __( 'Type', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 're_unit_details',
					'choices' => array(
						'studio'    => __( 'Studio', 'arn-smart-site-utilities-for-elementor' ),
						'1bed'      => __( '1 bedroom', 'arn-smart-site-utilities-for-elementor' ),
						'2bed'      => __( '2 bedrooms', 'arn-smart-site-utilities-for-elementor' ),
						'2bed_den'  => __( '2 bedrooms + den', 'arn-smart-site-utilities-for-elementor' ),
						'3bed_town' => __( '3-bedroom townhome', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				're_unit_area' => array(
					'label' => __( 'Area', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_unit_details',
					'unit'  => 'sq_ft',
				),
				're_unit_bedrooms' => array(
					'label' => __( 'Bedrooms', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_unit_details',
				),
				're_unit_bathrooms' => array(
					'label' => __( 'Bathrooms', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_unit_details',
				),
				're_unit_facing' => array(
					'label'   => __( 'Facing', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 're_unit_details',
					'choices' => array(
						'n'  => __( 'North', 'arn-smart-site-utilities-for-elementor' ),
						'ne' => __( 'Northeast', 'arn-smart-site-utilities-for-elementor' ),
						'e'  => __( 'East', 'arn-smart-site-utilities-for-elementor' ),
						'se' => __( 'Southeast', 'arn-smart-site-utilities-for-elementor' ),
						's'  => __( 'South', 'arn-smart-site-utilities-for-elementor' ),
						'sw' => __( 'Southwest', 'arn-smart-site-utilities-for-elementor' ),
						'w'  => __( 'West', 'arn-smart-site-utilities-for-elementor' ),
						'nw' => __( 'Northwest', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				're_unit_price' => array(
					'label' => __( 'Price', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_unit_details',
					'help'  => __( 'Optional; empty shows Price on request.', 'arn-smart-site-utilities-for-elementor' ),
					'unit'  => 'USD',
				),
				're_unit_status' => array(
					'label'    => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'choice',
					'group'    => 're_unit_details',
					'required' => 1,
					'choices'  => array(
						'available' => __( 'Available', 'arn-smart-site-utilities-for-elementor' ),
						'reserved'  => __( 'Reserved', 'arn-smart-site-utilities-for-elementor' ),
						'sold'      => __( 'Sold', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
			),
			'profile'    => array(
				'roles'     => array(
					'price' => 're_unit_price',
					'state' => 're_unit_status',
				),
				'card'      => array( 're_unit_type', 're_unit_area', 're_unit_bedrooms' ),
				'filters'   => array(
					array(
						'key'    => 're_unit_building',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_unit_floor',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_unit_type',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_unit_area',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_unit_bedrooms',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_unit_facing',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_unit_price',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_unit_status',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
				),
				'states'    => array( 'reserved', 'sold' ),
				'contact'   => 'site',
				'favorites' => 0,
			),
		),
		're_work' => array(
			'family'     => 'work',
			'post_type'  => array(
				'key'      => 're_work',
				'plural'   => __( 'Our Work', 'arn-smart-site-utilities-for-elementor' ),
				'singular' => __( 'Work', 'arn-smart-site-utilities-for-elementor' ),
				'slug'     => 'our-work',
				'public'   => 1,
				'archive'  => 1,
				'icon'     => 'dashicons-hammer',
				'menu'     => '',
				'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
			),
			'taxonomies' => array( 're_location', 're_work_category' ),
			'groups'     => array(
				're_work_details' => array(
					'title' => __( 'Work Details', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'fields'     => array(
				're_work_year' => array(
					'label' => __( 'Year Completed', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_work_details',
				),
				're_work_scope' => array(
					'label' => __( 'Scope', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 're_work_details',
				),
				're_work_before' => array(
					'label' => __( 'Before Photo', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'image',
					'group' => 're_work_details',
				),
				're_work_after' => array(
					'label' => __( 'After Photo', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'image',
					'group' => 're_work_details',
				),
				're_work_gallery' => array(
					'label' => __( 'Photos', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'gallery',
					'group' => 're_work_details',
				),
			),
			'profile'    => array(
				'roles'      => array(
					'gallery' => 're_work_gallery',
					'year'    => 're_work_year',
				),
				'card'       => array( 're_work_year' ),
				'filters'    => array(
					array(
						'key'    => 'tax:re_location',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'tax:re_work_category',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
				),
				'submission' => array(
					'taxonomies' => array( 're_location', 're_work_category' ),
				),
				'contact'    => 'none',
				'favorites'  => 0,
			),
		),
	),
	'taxonomies'  => array(
		're_location' => array(
			'plural'       => __( 'Areas', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Area', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'area',
			'column'       => 1,
		),
		're_work_category' => array(
			'plural'       => __( 'Work Categories', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Work Category', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'work-category',
			'column'       => 1,
		),
	),
);
