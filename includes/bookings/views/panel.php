<?php
/**
 * Bookings: its tab panel in Smart Features (required by view-smart-features.php for
 * every site-type module; $s holds the plugin settings).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

ARNSMESU_Bookings_Admin::render_panel( $s );
