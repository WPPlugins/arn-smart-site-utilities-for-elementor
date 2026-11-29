<?php
/**
 * Site type of the setup wizard: Online Store (ARNSMESU_Setup_Wizard_Types reads
 * this file; the keys are described in that class).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'label'         => __( 'Online Store', 'arn-smart-site-utilities-for-elementor' ),
	'desc'          => __( 'WooCommerce shop with header cart and account.', 'arn-smart-site-utilities-for-elementor' ),
	'icon'          => 'dashicons-cart',
	'order'         => 30,
	'theme_type'    => 'store',
	'shop'          => true,
	'requires'      => array( 'woocommerce' => 'WooCommerce' ),
	'plugins_title' => __( 'Plugins for an online store', 'arn-smart-site-utilities-for-elementor' ),
	'levels'        => array(
		'simple'   => array(
			'label'    => __( 'Simple', 'arn-smart-site-utilities-for-elementor' ),
			'summary'  => __( 'Product fields for what you sell, product identifiers and SEO & schema.', 'arn-smart-site-utilities-for-elementor' ),
			// "What do you sell?" (store_type) is a choice of its own; the product identifiers are offered, off.
			'features' => array( 'store_type', 'seo' ),
			'offer'    => array( 'product_identifiers' ),
			'pages'    => array( 'home', 'about', 'faq', 'contact' ),
		),
		// Vendix Pro's levels: shown with a "Pro" badge, not a choice.
		'advanced' => array(
			'label' => __( 'Advanced', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
		'custom'   => array(
			'label' => __( 'Choose myself', 'arn-smart-site-utilities-for-elementor' ),
			'pro'   => 1,
		),
	),
);
