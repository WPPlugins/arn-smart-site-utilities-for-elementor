<?php
/**
 * Listings (VDX-F-072 b): built-in type family "property" (Real estate agency).
 * The content model of ARN Smart Vendix's Real Estate Agency demo (demo-b/real-estate-agency.json),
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
	'family'      => 'property',
	'label'       => __( 'Real estate agency', 'arn-smart-site-utilities-for-elementor' ),
	'description' => __( 'Properties for sale or rent, with areas, a map and the agents who handle them.', 'arn-smart-site-utilities-for-elementor' ),
	'types'       => array(
		're_property' => array(
			'family'     => 'property',
			'post_type'  => array(
				'key'      => 're_property',
				'plural'   => __( 'Properties', 'arn-smart-site-utilities-for-elementor' ),
				'singular' => __( 'Property', 'arn-smart-site-utilities-for-elementor' ),
				'slug'     => 'properties',
				'public'   => 1,
				'archive'  => 1,
				'icon'     => 'dashicons-admin-home',
				'menu'     => '',
				'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
			),
			'taxonomies' => array( 're_type', 're_location' ),
			'groups'     => array(
				're_listing' => array(
					'title' => __( 'Listing', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_facts' => array(
					'title' => __( 'Property Facts', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_place' => array(
					'title' => __( 'Location', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_media' => array(
					'title' => __( 'Media', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'fields'     => array(
				're_offer' => array(
					'label'    => __( 'Offer', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'choice',
					'group'    => 're_listing',
					'required' => 1,
					'choices'  => array(
						'sale' => __( 'For sale', 'arn-smart-site-utilities-for-elementor' ),
						'rent' => __( 'For rent', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				're_status' => array(
					'label'    => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'choice',
					'group'    => 're_listing',
					'required' => 1,
					'choices'  => array(
						'available'   => __( 'Available', 'arn-smart-site-utilities-for-elementor' ),
						'coming_soon' => __( 'Coming soon', 'arn-smart-site-utilities-for-elementor' ),
						'under_offer' => __( 'Under offer', 'arn-smart-site-utilities-for-elementor' ),
						'sold'        => __( 'Sold', 'arn-smart-site-utilities-for-elementor' ),
						'rented'      => __( 'Rented', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				're_price' => array(
					'label' => __( 'Price', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_listing',
					'unit'  => 'USD',
				),
				're_price_period' => array(
					'label'   => __( 'Price Per', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 're_listing',
					'default' => 'total',
					'choices' => array(
						'total'     => __( 'Total', 'arn-smart-site-utilities-for-elementor' ),
						'month'     => __( 'Per month', 'arn-smart-site-utilities-for-elementor' ),
						'sqft_year' => __( 'Per sq ft per year', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				're_price_on_request' => array(
					'label' => __( 'Price on Request', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'toggle',
					'group' => 're_listing',
					'help'  => __( 'Hides the price and shows Price on request.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_hoa_fee' => array(
					'label' => __( 'HOA Fee (monthly)', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_listing',
					'unit'  => 'USD',
				),
				're_ref' => array(
					'label' => __( 'Listing ID', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_listing',
				),
				're_agent' => array(
					'label'    => __( 'Agent', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'relation',
					'group'    => 're_listing',
					'related'  => 're_agent',
					'multiple' => 0,
				),
				're_bedrooms' => array(
					'label' => __( 'Bedrooms', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_facts',
					'help'  => __( '0 for a studio.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_bathrooms' => array(
					'label' => __( 'Bathrooms', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_facts',
					'help'  => __( 'Half baths as .5', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_area' => array(
					'label' => __( 'Living Area', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_facts',
					'unit'  => 'sq_ft',
				),
				're_floor' => array(
					'label' => __( 'Floor', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_facts',
					'help'  => __( 'Apartments and condos.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_furnished' => array(
					'label' => __( 'Furnished', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'toggle',
					'group' => 're_facts',
				),
				're_pets' => array(
					'label'   => __( 'Pets', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 're_facts',
					'choices' => array(
						'allowed' => __( 'Allowed', 'arn-smart-site-utilities-for-elementor' ),
						'cats'    => __( 'Cats only', 'arn-smart-site-utilities-for-elementor' ),
						'case'    => __( 'Case by case', 'arn-smart-site-utilities-for-elementor' ),
						'no'      => __( 'Not allowed', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				're_available_from' => array(
					'label' => __( 'Available From', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'date',
					'group' => 're_facts',
					'help'  => __( 'Rentals.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_lease_term' => array(
					'label' => __( 'Lease Term', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_facts',
				),
				're_deposit' => array(
					'label' => __( 'Security Deposit', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_facts',
					'unit'  => 'USD',
				),
				're_street' => array(
					'label' => __( 'Street Address', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_place',
					'help'  => __( 'Hidden on the site when Show exact address is off.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_show_address' => array(
					'label'   => __( 'Show Exact Address', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'toggle',
					'group'   => 're_place',
					'default' => '',
				),
				're_neighborhood' => array(
					'label' => __( 'Neighborhood', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_place',
				),
				're_zip' => array(
					'label' => __( 'ZIP Code', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_place',
				),
				're_lat' => array(
					'label' => __( 'Map Latitude', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_place',
					'help'  => __( 'Approximate, rounded to 2 decimals.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_lng' => array(
					'label' => __( 'Map Longitude', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 're_place',
					'help'  => __( 'Approximate, rounded to 2 decimals.', 'arn-smart-site-utilities-for-elementor' ),
				),
				're_gallery' => array(
					'label' => __( 'Photos', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'gallery',
					'group' => 're_media',
				),
				're_video_url' => array(
					'label' => __( 'Video URL', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'url',
					'group' => 're_media',
				),
				're_tour_url' => array(
					'label' => __( '360 Tour URL', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'url',
					'group' => 're_media',
					'help'  => __( 'Embed link of a 360 tour service.', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'profile'    => array(
				'roles'      => array(
					'price'            => 're_price',
					'price_period'     => 're_price_period',
					'price_on_request' => 're_price_on_request',
					'lat'              => 're_lat',
					'lng'              => 're_lng',
					'address'          => 're_street',
					'postal'           => 're_zip',
					'show_address'     => 're_show_address',
					'gallery'          => 're_gallery',
					'video'            => 're_video_url',
					'tour'             => 're_tour_url',
					'ref'              => 're_ref',
					'state'            => 're_status',
				),
				'card'       => array( 're_offer', 're_bedrooms', 're_bathrooms', 're_area' ),
				'filters'    => array(
					array(
						'key'    => 'tax:re_type',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'tax:re_location',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_offer',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_status',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_price',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_ref',
						'mode'   => 'keyword',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_bedrooms',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_bathrooms',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_area',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_furnished',
						'mode'   => 'toggle',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_pets',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 're_zip',
						'mode'   => 'keyword',
						'label'  => '',
						'parent' => '',
					),
				),
				'submission' => array(
					'taxonomies' => array( 're_type', 're_location' ),
				),
				'states'     => array( 'under_offer', 'sold', 'rented' ),
				'contact'    => 'site',
				'map'        => 1,
			),
		),
		're_agent' => array(
			'family'     => 'agent',
			'post_type'  => array(
				'key'      => 're_agent',
				'plural'   => __( 'Agents', 'arn-smart-site-utilities-for-elementor' ),
				'singular' => __( 'Agent', 'arn-smart-site-utilities-for-elementor' ),
				'slug'     => 'agents',
				'public'   => 1,
				'archive'  => 1,
				'icon'     => 'dashicons-businessperson',
				'menu'     => 're_property',
				'supports' => array( 'title', 'editor', 'thumbnail', 'revisions' ),
			),
			'taxonomies' => array(  ),
			'groups'     => array(
				're_agent_details' => array(
					'title' => __( 'Agent Details', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'fields'     => array(
				're_agent_role' => array(
					'label' => __( 'Role', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_agent_details',
				),
				're_agent_email' => array(
					'label' => __( 'E-mail', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'email',
					'group' => 're_agent_details',
				),
				're_agent_phone' => array(
					'label' => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'phone',
					'group' => 're_agent_details',
				),
				're_agent_areas' => array(
					'label' => __( 'Areas', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 're_agent_details',
				),
				're_agent_languages' => array(
					'label' => __( 'Languages', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 're_agent_details',
				),
				're_agent_license' => array(
					'label' => __( 'License Number', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 're_agent_details',
				),
			),
			'profile'    => array(
				'roles'     => array(
					'phone' => 're_agent_phone',
					'email' => 're_agent_email',
				),
				'card'      => array( 're_agent_role' ),
				'contact'   => 'none',
				'favorites' => 0,
			),
		),
	),
	'taxonomies'  => array(
		're_type' => array(
			'plural'       => __( 'Property Types', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Property Type', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'property-type',
			'column'       => 1,
		),
		're_location' => array(
			'plural'       => __( 'Areas', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Area', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'area',
			'column'       => 1,
		),
	),
);
