<?php
/** Basic store extension defaults. @package ARN_Smart_Elementor_Site_Utilities */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'checkout_enabled' => false,
	'checkout_fields' => array(),
	'stock_bar' => false,
	'recent_searches' => false,
	'google_enabled' => false,
	'google_key' => '',
	'google_place' => '',
	'google_terms_page' => 0,
	'google_privacy_page' => 0,
	'portfolio_status' => false,
	'badges' => false,
	'badge_sale' => true,
	'badge_new' => true,
	'badge_stock' => true,
	'badge_new_days' => 30,
	'badge_stock_limit' => 5,
	'product_video' => false,
	'swatches' => false,
	'wishlist' => false,
	'compare' => false,
	'wishlist_page' => 0,
	'compare_page' => 0,
	'enabled'         => false,
	'mobile_nav'      => false,
	'navigation_menu' => 0,
	'age_gate'        => false,
	'minimum_age'     => 18,
	'age_hours'       => 24,
);
