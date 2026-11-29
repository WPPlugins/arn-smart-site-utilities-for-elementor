<?php
/**
 * Listings (VDX-F-072 b): built-in type family "classified" (Classifieds).
 * The content model of ARN Smart Vendix's Classifieds demo (demo-b/classifieds.json),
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
	'family'      => 'classified',
	'label'       => __( 'Classifieds', 'arn-smart-site-utilities-for-elementor' ),
	'description' => __( 'Listings that members post, with categories, locations, photos and a map.', 'arn-smart-site-utilities-for-elementor' ),
	'types'       => array(
		'cl_listing' => array(
			'family'     => 'classified',
			'post_type'  => array(
				'key'      => 'cl_listing',
				'plural'   => __( 'Listings', 'arn-smart-site-utilities-for-elementor' ),
				'singular' => __( 'Listing', 'arn-smart-site-utilities-for-elementor' ),
				'slug'     => 'listings',
				'public'   => 1,
				'archive'  => 1,
				'icon'     => 'dashicons-megaphone',
				'menu'     => '',
				'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
			),
			'taxonomies' => array( 'cl_category', 'cl_location' ),
			'groups'     => array(
				'cl_details' => array(
					'title' => __( 'Listing Details', 'arn-smart-site-utilities-for-elementor' ),
				),
				'cl_vehicle' => array(
					'title'          => __( 'Vehicle Details', 'arn-smart-site-utilities-for-elementor' ),
					'show_for_terms' => array(
						'taxonomy'         => 'cl_category',
						'terms'            => array( 'vehicles' ),
						'include_children' => 1,
					),
				),
				'cl_property' => array(
					'title'          => __( 'Property Details', 'arn-smart-site-utilities-for-elementor' ),
					'show_for_terms' => array(
						'taxonomy'         => 'cl_category',
						'terms'            => array( 'property' ),
						'include_children' => 1,
					),
				),
				'cl_service' => array(
					'title'          => __( 'Service Details', 'arn-smart-site-utilities-for-elementor' ),
					'show_for_terms' => array(
						'taxonomy'         => 'cl_category',
						'terms'            => array( 'local-services' ),
						'include_children' => 1,
					),
				),
				'cl_item' => array(
					'title'          => __( 'Item Details', 'arn-smart-site-utilities-for-elementor' ),
					'show_for_terms' => array(
						'taxonomy'         => 'cl_category',
						'terms'            => array( 'home-garden', 'electronics', 'sports-outdoors', 'kids-baby', 'free-stuff' ),
						'include_children' => 1,
					),
				),
			),
			'fields'     => array(
				'cl_price' => array(
					'label' => __( 'Price', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'cl_details',
					'help'  => __( 'Leave empty for Free or Contact for price.', 'arn-smart-site-utilities-for-elementor' ),
					'unit'  => 'USD',
				),
				'cl_price_type' => array(
					'label'    => __( 'Price Type', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'choice',
					'group'    => 'cl_details',
					'required' => 1,
					'default'  => 'fixed',
					'choices'  => array(
						'fixed'      => __( 'Fixed price', 'arn-smart-site-utilities-for-elementor' ),
						'negotiable' => __( 'Negotiable', 'arn-smart-site-utilities-for-elementor' ),
						'free'       => __( 'Free', 'arn-smart-site-utilities-for-elementor' ),
						'contact'    => __( 'Contact for price', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'cl_price_period' => array(
					'label'   => __( 'Price Per', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 'cl_details',
					'default' => 'once',
					'choices' => array(
						'once'  => __( 'One-off', 'arn-smart-site-utilities-for-elementor' ),
						'month' => __( 'Per month', 'arn-smart-site-utilities-for-elementor' ),
						'week'  => __( 'Per week', 'arn-smart-site-utilities-for-elementor' ),
						'hour'  => __( 'Per hour', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'cl_condition' => array(
					'label'   => __( 'Condition', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 'cl_details',
					'choices' => array(
						'new'      => __( 'New', 'arn-smart-site-utilities-for-elementor' ),
						'like_new' => __( 'Like new', 'arn-smart-site-utilities-for-elementor' ),
						'good'     => __( 'Good', 'arn-smart-site-utilities-for-elementor' ),
						'fair'     => __( 'Fair', 'arn-smart-site-utilities-for-elementor' ),
						'parts'    => __( 'For parts', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'cl_area_name' => array(
					'label' => __( 'Neighborhood', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'cl_details',
					'help'  => __( 'Shown instead of an exact address.', 'arn-smart-site-utilities-for-elementor' ),
				),
				'cl_lat' => array(
					'label' => __( 'Map Latitude', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'cl_details',
					'help'  => __( 'Approximate, rounded to 2 decimals.', 'arn-smart-site-utilities-for-elementor' ),
				),
				'cl_lng' => array(
					'label' => __( 'Map Longitude', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'cl_details',
					'help'  => __( 'Approximate, rounded to 2 decimals.', 'arn-smart-site-utilities-for-elementor' ),
				),
				'cl_show_phone' => array(
					'label'   => __( 'Show Phone Number', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'toggle',
					'group'   => 'cl_details',
					'default' => '',
				),
				'cl_phone' => array(
					'label' => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'phone',
					'group' => 'cl_details',
					'help'  => __( 'Shown only when Show Phone Number is on.', 'arn-smart-site-utilities-for-elementor' ),
				),
				'cl_gallery' => array(
					'label' => __( 'Photos', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'gallery',
					'group' => 'cl_details',
				),
				'cl_ref' => array(
					'label'  => __( 'Listing ID', 'arn-smart-site-utilities-for-elementor' ),
					'type'   => 'text',
					'group'  => 'cl_details',
					'help'   => __( 'Given by the listing module.', 'arn-smart-site-utilities-for-elementor' ),
					'system' => 1,
				),
				'cl_make' => array(
					'label' => __( 'Make', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'cl_vehicle',
				),
				'cl_model' => array(
					'label' => __( 'Model', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'cl_vehicle',
				),
				'cl_year' => array(
					'label' => __( 'Year', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'cl_vehicle',
				),
				'cl_mileage' => array(
					'label' => __( 'Mileage', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'cl_vehicle',
					'help'  => __( 'Miles (or km by the site setting).', 'arn-smart-site-utilities-for-elementor' ),
					'unit'  => 'mi',
				),
				'cl_fuel' => array(
					'label'   => __( 'Fuel', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 'cl_vehicle',
					'choices' => array(
						'gasoline' => __( 'Gasoline', 'arn-smart-site-utilities-for-elementor' ),
						'diesel'   => __( 'Diesel', 'arn-smart-site-utilities-for-elementor' ),
						'hybrid'   => __( 'Hybrid', 'arn-smart-site-utilities-for-elementor' ),
						'electric' => __( 'Electric', 'arn-smart-site-utilities-for-elementor' ),
						'other'    => __( 'Other', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'cl_transmission' => array(
					'label'   => __( 'Transmission', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 'cl_vehicle',
					'choices' => array(
						'automatic' => __( 'Automatic', 'arn-smart-site-utilities-for-elementor' ),
						'manual'    => __( 'Manual', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'cl_length_ft' => array(
					'label' => __( 'Length (ft)', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'cl_vehicle',
					'help'  => __( 'Boats only.', 'arn-smart-site-utilities-for-elementor' ),
					'unit'  => 'ft',
				),
				'cl_bedrooms' => array(
					'label' => __( 'Bedrooms', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'cl_property',
					'help'  => __( '0 for a studio.', 'arn-smart-site-utilities-for-elementor' ),
				),
				'cl_bathrooms' => array(
					'label' => __( 'Bathrooms', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'cl_property',
				),
				'cl_area' => array(
					'label' => __( 'Living Area', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'cl_property',
					'unit'  => 'sq_ft',
				),
				'cl_furnished' => array(
					'label' => __( 'Furnished', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'toggle',
					'group' => 'cl_property',
				),
				'cl_available_from' => array(
					'label' => __( 'Available From', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'date',
					'group' => 'cl_property',
				),
				'cl_service_area' => array(
					'label' => __( 'Service Area', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'cl_service',
				),
				'cl_hours' => array(
					'label' => __( 'Hours', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 'cl_service',
				),
				'cl_delivery' => array(
					'label'   => __( 'Handover', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choices',
					'group'   => 'cl_item',
					'choices' => array(
						'pickup'   => __( 'Pickup', 'arn-smart-site-utilities-for-elementor' ),
						'delivery' => __( 'Local delivery', 'arn-smart-site-utilities-for-elementor' ),
						'shipping' => __( 'Shipping', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
			),
			'profile'    => array(
				'roles'      => array(
					'price'        => 'cl_price',
					'price_period' => 'cl_price_period',
					'lat'          => 'cl_lat',
					'lng'          => 'cl_lng',
					'address'      => 'cl_area_name',
					'gallery'      => 'cl_gallery',
					'phone'        => 'cl_phone',
					'show_phone'   => 'cl_show_phone',
					'ref'          => 'cl_ref',
					'year'         => 'cl_year',
					'mileage'      => 'cl_mileage',
					'model_field'  => 'cl_model',
				),
				'card'       => array( 'cl_condition', 'cl_area_name', 'cl_year', 'cl_mileage' ),
				'filters'    => array(
					array(
						'key'    => 'tax:cl_category',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'tax:cl_location',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_price',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_price_type',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_condition',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_ref',
						'mode'   => 'keyword',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_make',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_model',
						'mode'   => 'keyword',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_year',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_mileage',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_fuel',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_transmission',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_length_ft',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_bedrooms',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_bathrooms',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_area',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_furnished',
						'mode'   => 'toggle',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'cl_delivery',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
				),
				'submission' => array(
					'enabled'    => 1,
					'photos_max' => 8,
					'taxonomies' => array( 'cl_category', 'cl_location' ),
				),
				'expiry'     => array(
					'days' => 30,
				),
				'states'     => array( 'sold' ),
				'report'     => 1,
				'map'        => 1,
			),
		),
	),
	'taxonomies'  => array(
		'cl_category' => array(
			'plural'       => __( 'Listing Categories', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Listing Category', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'listing-category',
			'column'       => 1,
		),
		'cl_location' => array(
			'plural'       => __( 'Locations', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Location', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'listing-location',
			'column'       => 1,
		),
	),
);
