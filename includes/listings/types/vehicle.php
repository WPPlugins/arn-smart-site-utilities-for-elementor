<?php
/**
 * Listings (VDX-F-072 b): built-in type family "vehicle" (Vehicle dealer).
 * The content model of ARN Smart Vendix's Auto Dealer demo (demo-b/auto-dealer.json),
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
	'family'      => 'vehicle',
	'label'       => __( 'Vehicle dealer', 'arn-smart-site-utilities-for-elementor' ),
	'description' => __( 'Vehicle inventory with makes and models, body styles, sold and reserved labels and a side-by-side comparison.', 'arn-smart-site-utilities-for-elementor' ),
	'types'       => array(
		'av_vehicle' => array(
			'family'     => 'vehicle',
			'post_type'  => array(
				'key'      => 'av_vehicle',
				'plural'   => __( 'Inventory', 'arn-smart-site-utilities-for-elementor' ),
				'singular' => __( 'Vehicle', 'arn-smart-site-utilities-for-elementor' ),
				'slug'     => 'inventory',
				'public'   => 1,
				'archive'  => 1,
				'icon'     => 'dashicons-car',
				'menu'     => '',
				'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
			),
			'taxonomies' => array( 'av_make', 'av_body', 'av_feature' ),
			'groups'     => array(
				'av_vehicle_main' => array(
					'title' => __( 'Vehicle', 'arn-smart-site-utilities-for-elementor' ),
				),
				'av_car_specs' => array(
					'title'          => __( 'Car Specifications', 'arn-smart-site-utilities-for-elementor' ),
					'show_for_field' => array(
						'field'  => 'av_kind',
						'values' => array( 'car' ),
					),
				),
			),
			'fields'     => array(
				'av_kind' => array(
					'label'    => __( 'Kind', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'choice',
					'group'    => 'av_vehicle_main',
					'required' => 1,
					'default'  => 'car',
					'choices'  => array(
						'car'  => __( 'Car or truck', 'arn-smart-site-utilities-for-elementor' ),
						'boat' => __( 'Boat', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'av_stock_no' => array(
					'label' => __( 'Stock Number', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'av_vehicle_main',
				),
				'av_condition' => array(
					'label'   => __( 'Condition', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 'av_vehicle_main',
					'choices' => array(
						'new'  => __( 'New', 'arn-smart-site-utilities-for-elementor' ),
						'used' => __( 'Used', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'av_status' => array(
					'label'    => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'choice',
					'group'    => 'av_vehicle_main',
					'required' => 1,
					'choices'  => array(
						'available' => __( 'Available', 'arn-smart-site-utilities-for-elementor' ),
						'reserved'  => __( 'Reserved', 'arn-smart-site-utilities-for-elementor' ),
						'sold'      => __( 'Sold', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'av_year' => array(
					'label'    => __( 'Year', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'number',
					'group'    => 'av_vehicle_main',
					'required' => 1,
				),
				'av_trim' => array(
					'label' => __( 'Trim', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'av_vehicle_main',
				),
				'av_price' => array(
					'label' => __( 'Price', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'av_vehicle_main',
					'unit'  => 'USD',
				),
				'av_old_price' => array(
					'label' => __( 'Previous Price', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'av_vehicle_main',
					'help'  => __( 'Fill in when you lower the price; shows the Price drop label.', 'arn-smart-site-utilities-for-elementor' ),
					'unit'  => 'USD',
				),
				'av_price_on_request' => array(
					'label' => __( 'Price on Request', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'toggle',
					'group' => 'av_vehicle_main',
				),
				'av_gallery' => array(
					'label' => __( 'Photos', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'gallery',
					'group' => 'av_vehicle_main',
				),
				'av_video_url' => array(
					'label' => __( 'Video URL', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'url',
					'group' => 'av_vehicle_main',
				),
				'av_mileage' => array(
					'label' => __( 'Mileage', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'av_car_specs',
					'unit'  => 'mi',
				),
				'av_fuel' => array(
					'label'   => __( 'Fuel', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 'av_car_specs',
					'choices' => array(
						'gasoline' => __( 'Gasoline', 'arn-smart-site-utilities-for-elementor' ),
						'diesel'   => __( 'Diesel', 'arn-smart-site-utilities-for-elementor' ),
						'hybrid'   => __( 'Hybrid', 'arn-smart-site-utilities-for-elementor' ),
						'plugin'   => __( 'Plug-in hybrid', 'arn-smart-site-utilities-for-elementor' ),
						'electric' => __( 'Electric', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'av_transmission' => array(
					'label'   => __( 'Transmission', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 'av_car_specs',
					'choices' => array(
						'automatic' => __( 'Automatic', 'arn-smart-site-utilities-for-elementor' ),
						'manual'    => __( 'Manual', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'av_drivetrain' => array(
					'label'   => __( 'Drivetrain', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 'av_car_specs',
					'choices' => array(
						'fwd' => __( 'FWD', 'arn-smart-site-utilities-for-elementor' ),
						'rwd' => __( 'RWD', 'arn-smart-site-utilities-for-elementor' ),
						'awd' => __( 'AWD', 'arn-smart-site-utilities-for-elementor' ),
						'4wd' => __( '4WD', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'av_engine' => array(
					'label' => __( 'Engine', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'av_car_specs',
				),
				'av_ext_color' => array(
					'label' => __( 'Exterior Color', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'av_car_specs',
				),
				'av_int_color' => array(
					'label' => __( 'Interior', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'av_car_specs',
				),
				'av_seats' => array(
					'label' => __( 'Seats', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'av_car_specs',
				),
				'av_vin' => array(
					'label' => __( 'VIN', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'av_car_specs',
				),
			),
			'profile'    => array(
				'roles'      => array(
					'price'            => 'av_price',
					'old_price'        => 'av_old_price',
					'price_on_request' => 'av_price_on_request',
					'gallery'          => 'av_gallery',
					'video'            => 'av_video_url',
					'ref'              => 'av_stock_no',
					'state'            => 'av_status',
					'year'             => 'av_year',
					'mileage'          => 'av_mileage',
					'make_tax'         => 'av_make',
				),
				'card'       => array( 'av_year', 'av_mileage', 'av_fuel', 'av_transmission' ),
				'filters'    => array(
					array(
						'key'    => 'tax:av_make',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'tax:av_body',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'tax:av_feature',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_kind',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_stock_no',
						'mode'   => 'keyword',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_condition',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_status',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_year',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_price',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_mileage',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_fuel',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_transmission',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_drivetrain',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_ext_color',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'av_seats',
						'mode'   => 'range',
						'label'  => '',
						'parent' => '',
					),
				),
				'submission' => array(
					'taxonomies' => array( 'av_make', 'av_body', 'av_feature' ),
				),
				'states'     => array( 'reserved', 'sold' ),
				'sold_days'  => 14,
				'contact'    => 'site',
				'compare'    => 1,
				'schema'     => 'Vehicle',
			),
		),
	),
	'taxonomies'  => array(
		'av_make' => array(
			'plural'       => __( 'Makes and Models', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Make or Model', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'make',
			'column'       => 1,
		),
		'av_body' => array(
			'plural'       => __( 'Body Styles', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Body Style', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'body',
			'column'       => 1,
		),
		'av_feature' => array(
			'plural'       => __( 'Features', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Feature', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 0,
			'public'       => 0,
			'slug'         => 'vehicle-feature',
			'column'       => 0,
		),
	),
);
