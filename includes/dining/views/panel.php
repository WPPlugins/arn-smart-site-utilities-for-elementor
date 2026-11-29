<?php
/**
 * Smart Features → Menu & Orders: the tab panel of the dining site-type module. The Smart
 * Features screen requires this file inside its form for every module of
 * ARNSMESU_Admin::SITE_MODULES; ARNSMESU_Dining_Admin::render_panel() draws the panel
 * (views/settings.php).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

ARNSMESU_Dining_Admin::render_panel();
