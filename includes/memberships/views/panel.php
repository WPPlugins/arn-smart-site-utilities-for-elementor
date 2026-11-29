<?php
/**
 * Memberships (4.0.0-e): the tab panel of the module in Smart Features
 * (arnsmesu-panel-smart-features-memberships), required by view-smart-features.php for every
 * site-type module; $s holds the plugin settings.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

ARNSMESU_Memberships_Admin::render_panel( $s );
