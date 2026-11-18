<?php
/**
 * News widgets: the switch that loads the news widgets of this edition (Smart
 * Features → News Widgets, off by default) and the files they need, the reads
 * of posts (ARNSMESU_News_Reads) and the corrections and updates of posts
 * (ARNSMESU_News_Notes).
 *
 * The settings use the names of the ARN Smart Vendix newspaper module
 * (newspaper → enabled, count_views, stats_days). The widgets are copies of the
 * Vendix news widgets with the same control IDs and defaults; while Vendix runs
 * its newspaper module it draws them and runs the reads and the notes
 * (arnsmesu_pro_takes_over names "news").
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
			'enabled'     => 0,
			'count_views' => 1,
			'stats_days'  => 365,
		);
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	public static function sanitize_settings( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		// An empty or unsent field keeps the saved period: absint( '' ) saved 30 days and the next cleanup deleted older counts.
		$days = isset( $raw['stats_days'] ) && is_scalar( $raw['stats_days'] ) && '' !== trim( (string) $raw['stats_days'] ) ? absint( $raw['stats_days'] ) : (int) self::settings()['stats_days'];
		return array(
			'enabled'     => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
			'count_views' => ARNSMESU_Tool_UI::flag( $raw, 'count_views' ),
			'stats_days'  => max( 30, min( 1825, $days ) ),
		);
	}

	public static function enabled() {
		$s = self::settings();
		return ! empty( $s['enabled'] );
	}

	/**
	 * The parts outside the widgets, while the switch is on and ARN Smart Vendix
	 * does not run the news: the reads of posts (while "Count reads" is on) and
	 * the corrections and updates.
	 */
	public static function init() {
		$s = self::settings();
		if ( ! empty( $s['count_views'] ) ) {
			require_once __DIR__ . '/class-arnsmesu-news-reads.php';
			ARNSMESU_News_Reads::init();
		}
		require_once __DIR__ . '/class-arnsmesu-news-notes.php';
		ARNSMESU_News_Notes::init();
	}

	/** The Smart Features → News Widgets tab. */
	public static function render_panel() {
		$s = self::settings();
		ARNSMESU_Tool_UI::panel_open( 'smart-features-news', __( 'News Widgets', 'arn-smart-site-utilities-for-elementor' ), __( 'Widgets for news and magazine pages, the reads of posts and their corrections and updates. The widgets appear in Elementor next to the other ARN widgets while this is on.', 'arn-smart-site-utilities-for-elementor' ) );
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Enable News Widgets', 'arn-smart-site-utilities-for-elementor' ), $s );
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'count_views', __( 'Count reads of posts (reads and how many read to the end)', 'arn-smart-site-utilities-for-elementor' ), $s );
		?>
		<div class="arnsmesu-field">
			<label><strong><?php esc_html_e( 'Keep daily read counts for (days)', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
				<input type="number" min="30" max="1825" required name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'stats_days' ) ); ?>" value="<?php echo esc_attr( (string) $s['stats_days'] ); ?>">
			</label>
			<p class="description"><?php esc_html_e( 'Older days are removed in the background.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<div class="arnsmesu-notice"><p><?php esc_html_e( 'A read is counted once per browser session with a small request when the reader leaves the post, so cached pages are counted too. No cookies and no personal data are used; search engine bots and logged-in editors are not counted.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<div class="arnsmesu-notice"><p><?php esc_html_e( 'Corrections and updates: add them in the "Corrections and updates" box of the post screen. They show at the end of the post; [arnsmesu_corrections] lists them on a page.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<div class="arnsmesu-notice"><p><?php esc_html_e( 'While this is off, no news widget is offered and no news style sheet is loaded. Elements already on a page stay saved and show again when it is turned back on.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php
		ARNSMESU_Tool_UI::panel_close();
	}
}
