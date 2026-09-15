<?php
/** Shared Elementor widget compatibility foundation. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class ARNSMESU_Elementor_Widget_Base extends \Elementor\Widget_Base {
	/**
	 * Site Utilities widgets render against their own root markup and do not require
	 * Elementor's legacy inner .elementor-widget-container wrapper.
	 *
	 * @return bool
	 */
	public function has_widget_inner_wrapper(): bool {
		return false;
	}
}
