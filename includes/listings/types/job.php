<?php
/**
 * Listings (VDX-F-072 b): built-in type family "job" (Careers).
 * The content model of ARN Smart Vendix's Careers Page demo (demo-b/careers-page.json),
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
	'family'      => 'job',
	'label'       => __( 'Careers', 'arn-smart-site-utilities-for-elementor' ),
	'description' => __( 'Job openings with departments, job types and locations; they close on their own after the expiry days.', 'arn-smart-site-utilities-for-elementor' ),
	'types'       => array(
		'jb_job' => array(
			'family'     => 'job',
			'post_type'  => array(
				'key'      => 'jb_job',
				'plural'   => __( 'Jobs', 'arn-smart-site-utilities-for-elementor' ),
				'singular' => __( 'Job', 'arn-smart-site-utilities-for-elementor' ),
				'slug'     => 'jobs',
				'public'   => 1,
				'archive'  => 1,
				'icon'     => 'dashicons-id-alt',
				'menu'     => '',
				'supports' => array( 'title', 'editor', 'excerpt', 'revisions' ),
			),
			'taxonomies' => array( 'jb_department', 'jb_job_type', 'jb_location' ),
			'groups'     => array(
				'jb_job_details' => array(
					'title' => __( 'Job Details', 'arn-smart-site-utilities-for-elementor' ),
				),
			),
			'fields'     => array(
				'jb_workplace' => array(
					'label'    => __( 'Workplace', 'arn-smart-site-utilities-for-elementor' ),
					'type'     => 'choice',
					'group'    => 'jb_job_details',
					'required' => 1,
					'choices'  => array(
						'onsite' => __( 'On-site', 'arn-smart-site-utilities-for-elementor' ),
						'hybrid' => __( 'Hybrid', 'arn-smart-site-utilities-for-elementor' ),
						'remote' => __( 'Remote', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'jb_remote_region' => array(
					'label' => __( 'Remote From', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'jb_job_details',
				),
				'jb_salary_min' => array(
					'label' => __( 'Pay From', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'jb_job_details',
					'unit'  => 'USD',
				),
				'jb_salary_max' => array(
					'label' => __( 'Pay To', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'group' => 'jb_job_details',
					'unit'  => 'USD',
				),
				'jb_salary_unit' => array(
					'label'   => __( 'Pay Per', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'choice',
					'group'   => 'jb_job_details',
					'default' => 'YEAR',
					'choices' => array(
						'HOUR' => __( 'Hour', 'arn-smart-site-utilities-for-elementor' ),
						'YEAR' => __( 'Year', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
				'jb_salary_visible' => array(
					'label'   => __( 'Show Pay', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => 'toggle',
					'group'   => 'jb_job_details',
					'default' => '1',
				),
				'jb_deadline' => array(
					'label' => __( 'Apply By', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'date',
					'group' => 'jb_job_details',
				),
				'jb_responsibilities' => array(
					'label' => __( 'Responsibilities', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 'jb_job_details',
				),
				'jb_requirements' => array(
					'label' => __( 'Requirements', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 'jb_job_details',
				),
				'jb_benefits' => array(
					'label' => __( 'Benefits', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'lines',
					'group' => 'jb_job_details',
				),
				'jb_filled' => array(
					'label' => __( 'Position Filled', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'toggle',
					'group' => 'jb_job_details',
				),
				'jb_city' => array(
					'label' => __( 'City', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'jb_job_details',
				),
				'jb_region' => array(
					'label' => __( 'State', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'jb_job_details',
				),
				'jb_postal' => array(
					'label' => __( 'ZIP Code', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'text',
					'group' => 'jb_job_details',
				),
			),
			'profile'    => array(
				'roles'      => array(
					'deadline'    => 'jb_deadline',
					'salary_min'  => 'jb_salary_min',
					'salary_max'  => 'jb_salary_max',
					'salary_unit' => 'jb_salary_unit',
					'workplace'   => 'jb_workplace',
					'filled'      => 'jb_filled',
					'city'        => 'jb_city',
					'region'      => 'jb_region',
					'postal'      => 'jb_postal',
				),
				'card'       => array( 'jb_workplace', 'jb_city' ),
				'filters'    => array(
					array(
						'key'    => 'tax:jb_department',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'tax:jb_job_type',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'tax:jb_location',
						'mode'   => 'select',
						'label'  => '',
						'parent' => '',
					),
					array(
						'key'    => 'jb_workplace',
						'mode'   => 'multi',
						'label'  => '',
						'parent' => '',
					),
				),
				'submission' => array(
					'taxonomies' => array( 'jb_department', 'jb_job_type', 'jb_location' ),
				),
				'expiry'     => array(
					'days' => 45,
				),
				'states'     => array( 'filled' ),
				'contact'    => 'none',
				'favorites'  => 0,
				'schema'     => 'JobPosting',
			),
		),
	),
	'taxonomies'  => array(
		'jb_department' => array(
			'plural'       => __( 'Departments', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Department', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'department',
			'column'       => 1,
		),
		'jb_job_type' => array(
			'plural'       => __( 'Job Types', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Job Type', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 0,
			'public'       => 1,
			'slug'         => 'job-type',
			'column'       => 1,
		),
		'jb_location' => array(
			'plural'       => __( 'Job Locations', 'arn-smart-site-utilities-for-elementor' ),
			'singular'     => __( 'Job Location', 'arn-smart-site-utilities-for-elementor' ),
			'hierarchical' => 1,
			'public'       => 1,
			'slug'         => 'job-location',
			'column'       => 1,
		),
	),
);
