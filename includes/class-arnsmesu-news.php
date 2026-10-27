<?php
/**
 * News widgets: the switch that loads the news widgets of this edition (Smart
 * Features → News Widgets, off by default) and the files they need.
 *
 * The setting uses the name of the ARN Smart Vendix newspaper module
 * (newspaper → enabled). The widgets are copies of the Vendix news widgets with
 * the same control IDs and defaults; while Vendix runs its newspaper module it
 * draws them (arnsmesu_pro_takes_over names "news").
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_News {

	const TOOL = 'newspaper';

	/** Files ARNSMESU_Plugin::register_elementor_widgets() loads for the widgets below, after the widget base. */
	const FILES = array(
		'class-arnsmesu-news-query.php',
		'class-arnsmesu-news-render.php',
		'class-arnsmesu-elementor-news-widgets.php',
	);

	/** Widget classes of the switch (class-arnsmesu-elementor-news-widgets.php). */
	const WIDGETS = array(
		'ARNSMESU_Elementor_News_Header',
		'ARNSMESU_Elementor_News_Blocks',
		'ARNSMESU_Elementor_News_Ticker',
	);

	public static function default_settings() {
		return array(
			'enabled' => 0,
		);
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'enabled' => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
		);
	}

	public static function enabled() {
		$s = self::settings();
		return ! empty( $s['enabled'] );
	}

	/** The Smart Features → News Widgets tab. */
	public static function render_panel() {
		$s = self::settings();
		ARNSMESU_Tool_UI::panel_open( 'smart-features-news', __( 'News Widgets', 'arn-smart-site-utilities-for-elementor' ), __( 'Widgets for news and magazine pages. They appear in Elementor next to the other ARN widgets while this is on.', 'arn-smart-site-utilities-for-elementor' ) );
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Enable News Widgets', 'arn-smart-site-utilities-for-elementor' ), $s );
		?>
		<div class="arnsmesu-notice"><p><?php esc_html_e( 'While this is off, no news widget is offered and no news style sheet is loaded. Elements already on a page stay saved and show again when it is turned back on.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php
		ARNSMESU_Tool_UI::panel_close();
	}
}
