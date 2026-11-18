<?php
/**
 * Push Notifications (VDX-F-056): ARN Utilities → Smart Features → Push
 * Notifications.
 *
 * The section holds every setting of the module (saved with the Smart
 * Features page, arnsmesu_settings[push], ARNSMESU_Push::sanitize_settings()),
 * the status of the service worker and the background jobs with "Check setup"
 * (run in the administrator's browser, assets/js/push-admin.js), the
 * subscribers by browser, "Send a test to my browsers", "Subscribe this
 * browser" (assets/js/push-front.js without the box) and the last ten
 * notifications. Subscriptions are browsers, not accounts: there is no list of
 * people.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Admin {

	/** The Smart Features page. */
	const PAGE = 'arn-smart-site-utilities-for-elementor-smart-features';

	/** Notifications in the list of the section. */
	const RECENT = 10;

	/**
	 * Hooks in the admin (also while the module is off: the section and its switch).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * admin_enqueue_scripts: the script of "Check setup" and the test, on the
	 * Smart Features page while the module is ready.
	 *
	 * @return void
	 */
	public static function assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which admin page is open.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( self::PAGE !== $page || ! ARNSMESU_Push::enabled() || ! ARNSMESU_Push::ready() ) {
			return;
		}
		wp_enqueue_script( 'arnsmesu-push-admin', ARNSMESU_URL . 'assets/js/push-admin.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			'arnsmesu-push-admin',
			'arnsmesuPushAdmin',
			array(
				'sw'    => ARNSMESU_Push::sw_url(),
				'rest'  => ARNSMESU_Push::rest_base(),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'checking'  => __( 'Checking…', 'arn-smart-site-utilities-for-elementor' ),
					'swOk'      => __( 'The service worker answers as a script. Browsers can subscribe.', 'arn-smart-site-utilities-for-elementor' ),
					'swHtml'    => __( 'The service worker address answers with a page, not a script: a page cache that ignores query strings keeps it. Leave the address out of the page cache.', 'arn-smart-site-utilities-for-elementor' ),
					'swFailed'  => __( 'The service worker address could not be reached from this browser.', 'arn-smart-site-utilities-for-elementor' ),
					'testSent'  => __( 'Test notification queued. It arrives within a minute.', 'arn-smart-site-utilities-for-elementor' ),
					'testNone'  => __( 'This browser is not subscribed yet: click "Subscribe this browser" first.', 'arn-smart-site-utilities-for-elementor' ),
					'testError' => __( 'The test notification could not be queued.', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		// "Subscribe this browser": the script of the box with its configuration, without the box.
		ARNSMESU_Push::load( 'front' );
		$config           = ARNSMESU_Push_Front::config();
		$config['layout'] = 'none';
		wp_enqueue_script( ARNSMESU_Push_Front::HANDLE, ARNSMESU_URL . 'assets/js/push-front.js', array(), ARNSMESU_VERSION, true );
		wp_add_inline_script( ARNSMESU_Push_Front::HANDLE, 'window.arnsmesuPush = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/* Numbers -------------------------------------------------------------------- */

	/**
	 * Subscriptions, optionally under a condition.
	 *
	 * @param string $where SQL condition prepared by the caller, or ''.
	 * @return int
	 */
	public static function subscriber_count( $where = '' ) {
		global $wpdb;
		ARNSMESU_Push::load( 'schema' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A count of the section; $where is prepared by the caller.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', ARNSMESU_Push_Schema::subscriptions_table() ) . ( '' !== $where ? ' WHERE ' . $where : '' ) );
	}

	/**
	 * Subscriptions by browser, largest first.
	 *
	 * @return array<string,int>
	 */
	public static function browser_counts() {
		global $wpdb;
		ARNSMESU_Push::load( 'schema' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts of the section.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT browser, COUNT(*) AS total FROM %i GROUP BY browser ORDER BY total DESC', ARNSMESU_Push_Schema::subscriptions_table() ), ARRAY_A );
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (string) $row['browser'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * The last notifications, newest first.
	 *
	 * @return array[]
	 */
	public static function recent() {
		global $wpdb;
		ARNSMESU_Push::load( 'schema' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The list of the section.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, kind, title, status, created_gmt, started_gmt, accepted, failed, clicks FROM %i ORDER BY id DESC LIMIT %d', ARNSMESU_Push_Schema::messages_table(), self::RECENT ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/* The section ------------------------------------------------------------------ */

	/**
	 * A number field of the push settings.
	 *
	 * @param array  $s   Settings.
	 * @param string $key Key.
	 * @param int    $min Lowest value.
	 * @param int    $max Highest value.
	 * @return string HTML.
	 */
	private static function number( array $s, $key, $min, $max ) {
		return '<input type="number" class="small-text" name="' . esc_attr( ARNSMESU_Tool_UI::name( 'push', $key ) ) . '" min="' . esc_attr( (string) $min ) . '" max="' . esc_attr( (string) $max ) . '" value="' . esc_attr( (string) $s[ $key ] ) . '">';
	}

	/**
	 * A list of pages to pick (show_pages, hide_pages).
	 *
	 * @param array  $s     Settings.
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @return void
	 */
	private static function page_picker( array $s, $key, $label ) {
		$chosen = array_map( 'absint', (array) $s[ $key ] );
		$pages  = get_posts(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => 'publish',
				'posts_per_page' => ARNSMESU_Push::MAX_PAGES,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		// The pages already chosen stay in the list, so saving keeps them: also those the first
		// MAX_PAGES titles do not reach and those no longer published.
		$missing = array_values( array_diff( $chosen, array_map( 'intval', wp_list_pluck( $pages, 'ID' ) ) ) );
		if ( $missing ) {
			$pages = array_merge(
				get_posts(
					array(
						'post_type'      => array( 'page', 'post' ),
						'post_status'    => 'any',
						'post__in'       => $missing,
						'posts_per_page' => count( $missing ),
						'orderby'        => 'post__in',
						'no_found_rows'  => true,
					)
				),
				$pages
			);
		}
		echo '<p><label><strong>' . esc_html( $label ) . '</strong><br>';
		echo '<select multiple size="6" name="' . esc_attr( ARNSMESU_Tool_UI::name( 'push', $key ) ) . '[]">';
		foreach ( $pages as $page ) {
			echo '<option value="' . esc_attr( (string) $page->ID ) . '" ' . selected( in_array( (int) $page->ID, $chosen, true ), true, false ) . '>' . esc_html( get_the_title( $page ) ) . '</option>';
		}
		echo '</select></label></p>';
	}

	/**
	 * Smart Features → Push Notifications.
	 *
	 * @return void
	 */
	public static function render_panel() {
		$s     = ARNSMESU_Push::settings();
		$ready = ARNSMESU_Push::enabled() && ARNSMESU_Push::ready();
		ARNSMESU_Push::load( 'front' );
		$texts = ARNSMESU_Push_Front::default_texts();
		ARNSMESU_Tool_UI::panel_open( 'smart-features-push', __( 'Push Notifications', 'arn-smart-site-utilities-for-elementor' ), __( 'Visitors who agree get a browser notification when you publish a post. Your site sends them itself: no account or notification service to sign up for.', 'arn-smart-site-utilities-for-elementor' ) );
		// ARN Smart Vendix runs the module with the same subscribers and keys ("push"); the settings here wait for it to stop.
		if ( ARNSMESU_Pro_Handover::handles( 'push' ) ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'While ARN Smart Vendix runs the push notifications, they come from Vendix (ARN Vendix → Push), with the same subscribers; changes made here apply once Vendix is turned off.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		}
		ARNSMESU_Tool_UI::toggle( 'push', 'enabled', __( 'Enable Push Notifications', 'arn-smart-site-utilities-for-elementor' ), $s );
		if ( ! ARNSMESU_Push::enabled() ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'While this is off, nothing of it loads on your pages: no script, no service worker address, no box.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		} elseif ( $ready ) {
			self::render_status();
			self::render_subscribers();
		} else {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'The tables and the site key are made when this page is opened by an administrator. Reload the page; if this message stays, check that the database user may create tables and that PHP has the OpenSSL extension.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		}
		?>
		<h3><?php esc_html_e( 'Subscribe box', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<div class="arnsmesu-field">
			<strong><?php esc_html_e( 'Layout', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
			<?php foreach ( array( 'card' => __( 'Corner card', 'arn-smart-site-utilities-for-elementor' ), 'bar' => __( 'Top bar', 'arn-smart-site-utilities-for-elementor' ) ) as $value => $label ) : ?>
				<label><input type="radio" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( 'push', 'box_layout' ) ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $s['box_layout'], $value ); ?>> <?php echo esc_html( $label ); ?></label>
			<?php endforeach; ?>
		</div>
		<div class="arnsmesu-field">
			<strong><?php esc_html_e( 'Texts', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
			<?php foreach ( array( 'box_title' => 'large-text', 'box_text' => 'large-text', 'box_allow' => 'regular-text', 'box_later' => 'regular-text' ) as $key => $size ) : ?>
				<input type="text" class="<?php echo esc_attr( $size ); ?>" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( 'push', $key ) ); ?>" value="<?php echo esc_attr( (string) $s[ $key ] ); ?>" placeholder="<?php echo esc_attr( $texts[ $key ] ); ?>" aria-label="<?php echo esc_attr( $texts[ $key ] ); ?>">
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Empty fields use the texts shown in grey, in the language of each visitor.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<div class="arnsmesu-field">
			<strong><?php esc_html_e( 'When to show', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
			<p>
				<?php
				printf(
					/* translators: 1: seconds field, 2: page count field, 3: scroll percentage field. */
					esc_html__( 'After %1$s seconds, from page %2$s a visitor sees, after scrolling %3$s %% of the page.', 'arn-smart-site-utilities-for-elementor' ),
					self::number( $s, 'delay', 0, 600 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in number().
					self::number( $s, 'min_views', 1, 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in number().
					self::number( $s, 'scroll', 0, 100 ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in number().
				);
				?>
			</p>
		</div>
		<?php
		ARNSMESU_Tool_UI::select(
			'push',
			'show_on',
			__( 'Show on', 'arn-smart-site-utilities-for-elementor' ),
			$s,
			array(
				'all'         => __( 'All pages', 'arn-smart-site-utilities-for-elementor' ),
				'posts'       => __( 'Posts only', 'arn-smart-site-utilities-for-elementor' ),
				'posts_pages' => __( 'Posts and pages', 'arn-smart-site-utilities-for-elementor' ),
				'pages'       => __( 'Only these pages', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		?>
		<div class="arnsmesu-field">
			<?php self::page_picker( $s, 'show_pages', __( 'Only these pages (with "Only these pages")', 'arn-smart-site-utilities-for-elementor' ) ); ?>
			<?php self::page_picker( $s, 'hide_pages', __( 'Never on these pages', 'arn-smart-site-utilities-for-elementor' ) ); ?>
			<p class="description"><?php esc_html_e( 'Cart, checkout and account pages never show the box.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<div class="arnsmesu-field">
			<strong><?php esc_html_e( 'After "Not now"', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
			<p>
				<?php
				/* translators: %s: days field. */
				printf( esc_html__( 'Hide for %s days', 'arn-smart-site-utilities-for-elementor' ), self::number( $s, 'dismiss_days', 1, 365 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in number().
				?>
			</p>
			<p class="description"><?php esc_html_e( 'Kept in the visitor\'s browser, no cookie.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>

		<h3><?php esc_html_e( 'New posts', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<?php ARNSMESU_Tool_UI::toggle( 'push', 'new_posts', __( 'Send a notification when a post is published', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
		<?php ARNSMESU_Tool_UI::toggle( 'push', 'new_posts_default', __( 'Tick "Send to subscribers" on new posts by default', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
		<p class="description"><?php esc_html_e( 'Sent one minute after publishing. You can untick it on the post screen. On multilingual sites, only to readers of the post\'s language. Old drafts published later and imports send nothing.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<div class="arnsmesu-field">
			<label><strong><?php esc_html_e( 'Contact for push services', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
				<input type="text" class="regular-text" dir="ltr" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( 'push', 'subject' ) ); ?>" value="<?php echo esc_attr( (string) $s['subject'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'home' ) ); ?>">
			</label>
			<p class="description"><?php esc_html_e( 'Sent to browser push services with each notification. Your site address (https) or a mailto: address; empty: your site address.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>

		<h3><?php esc_html_e( 'iPhone and iPad', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<div class="arnsmesu-notice"><p><?php esc_html_e( 'On iPhone and iPad (iOS 16.4 or later), web push works only after the visitor adds your site to the Home Screen and opens it from there. The subscribe box shows these steps to iPhone visitors.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php ARNSMESU_Tool_UI::toggle( 'push', 'manifest', __( 'Add a web app manifest for iPhone and iPad', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
		<p class="description"><?php esc_html_e( 'Name, Site Icon and colours of your site. Not added while a PWA plugin is active.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
		if ( $ready ) {
			self::render_test();
		}
		ARNSMESU_Tool_UI::panel_close();
	}

	/**
	 * Status: the service worker address, OpenSSL, the background jobs; "Check setup".
	 *
	 * @return void
	 */
	private static function render_status() {
		$cron = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		echo '<div class="arnsmesu-field"><strong>' . esc_html__( 'Status', 'arn-smart-site-utilities-for-elementor' ) . '</strong><p>';
		echo '<span aria-hidden="true">✓</span> ' . esc_html__( 'Ready', 'arn-smart-site-utilities-for-elementor' );
		echo ' · <span aria-hidden="true">✓</span> ' . esc_html__( 'OpenSSL', 'arn-smart-site-utilities-for-elementor' );
		echo ' · <span aria-hidden="true">' . ( $cron || function_exists( 'as_schedule_single_action' ) ? '✓' : '!' ) . '</span> ' . esc_html( function_exists( 'as_schedule_single_action' ) ? __( 'Background jobs: Action Scheduler', 'arn-smart-site-utilities-for-elementor' ) : ( $cron ? __( 'Background jobs: server cron', 'arn-smart-site-utilities-for-elementor' ) : __( 'Background jobs run with WP-Cron (on visits)', 'arn-smart-site-utilities-for-elementor' ) ) );
		echo '</p><p><button type="button" class="button" data-arnsmesu-push-check>' . esc_html__( 'Check setup', 'arn-smart-site-utilities-for-elementor' ) . '</button> <span class="description">' . esc_html__( 'Checks the service worker address in this browser (a page cache that ignores query strings would break it).', 'arn-smart-site-utilities-for-elementor' ) . '</span></p>';
		echo '<p role="status" aria-live="polite" data-arnsmesu-push-check-result></p></div>';
	}

	/**
	 * Subscribers: total, new in the last 7 days, by browser.
	 *
	 * @return void
	 */
	private static function render_subscribers() {
		global $wpdb;
		$names = array(
			'chrome'  => __( 'Chrome', 'arn-smart-site-utilities-for-elementor' ),
			'firefox' => __( 'Firefox', 'arn-smart-site-utilities-for-elementor' ),
			'safari'  => __( 'Safari', 'arn-smart-site-utilities-for-elementor' ),
			'edge'    => __( 'Edge', 'arn-smart-site-utilities-for-elementor' ),
			'other'   => __( 'Other', 'arn-smart-site-utilities-for-elementor' ),
		);
		$total = self::subscriber_count();
		$new   = self::subscriber_count( $wpdb->prepare( 'created_gmt >= %s', gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ) ) );
		$parts = array();
		foreach ( self::browser_counts() as $browser => $count ) {
			$parts[] = esc_html( isset( $names[ $browser ] ) ? $names[ $browser ] : $browser ) . ' <bdi>' . esc_html( number_format_i18n( $count ) ) . '</bdi>';
		}
		echo '<div class="arnsmesu-field"><strong>' . esc_html__( 'Subscribers', 'arn-smart-site-utilities-for-elementor' ) . '</strong>';
		/* translators: 1: number of subscribers, 2: new subscribers in the last 7 days. */
		echo '<p>' . wp_kses( sprintf( __( '%1$s subscribers · %2$s in the last 7 days', 'arn-smart-site-utilities-for-elementor' ), '<bdi>' . esc_html( number_format_i18n( $total ) ) . '</bdi>', '<bdi>+' . esc_html( number_format_i18n( $new ) ) . '</bdi>' ), array( 'bdi' => array() ) ) . '</p>';
		if ( $parts ) {
			echo '<p class="description">' . wp_kses( implode( ' · ', $parts ), array( 'bdi' => array() ) ) . '</p>';
		}
		echo '<p class="description">' . esc_html__( 'There is no list of people: a subscription belongs to a browser, not to an account. No IP address or browser details are kept.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
	}

	/**
	 * "Send a test to my browsers" and the last notifications.
	 *
	 * @return void
	 */
	private static function render_test() {
		global $wpdb;
		$own = self::subscriber_count( $wpdb->prepare( 'user_id = %d', get_current_user_id() ) );
		echo '<h3>' . esc_html__( 'Test and recent notifications', 'arn-smart-site-utilities-for-elementor' ) . '</h3>';
		/* translators: %s: Number of browsers. */
		echo '<p><button type="button" class="button button-primary" data-arnsmesu-push-test>' . esc_html( sprintf( __( 'Send a test to my browsers (%s)', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $own ) ) ) . '</button> ';
		echo '<button type="button" class="button" data-arnsmesu-push-button data-label-on="' . esc_attr__( 'This browser is subscribed', 'arn-smart-site-utilities-for-elementor' ) . '">' . esc_html__( 'Subscribe this browser', 'arn-smart-site-utilities-for-elementor' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Goes only to the browsers you subscribed while signed in as this user.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		echo '<p role="status" aria-live="polite" data-arnsmesu-push-test-result></p>';
		$rows = self::recent();
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Notification', 'arn-smart-site-utilities-for-elementor' ), __( 'Sent', 'arn-smart-site-utilities-for-elementor' ), __( 'Delivered', 'arn-smart-site-utilities-for-elementor' ), __( 'Failed', 'arn-smart-site-utilities-for-elementor' ), __( 'Clicks', 'arn-smart-site-utilities-for-elementor' ) ) as $index => $heading ) {
			echo '<th scope="col"' . ( $index > 1 ? ' class="num"' : '' ) . '>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No notifications yet.', 'arn-smart-site-utilities-for-elementor' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$when    = '' !== (string) $row['started_gmt'] && '0000-00-00 00:00:00' !== (string) $row['started_gmt'] ? (string) $row['started_gmt'] : (string) $row['created_gmt'];
			$waiting = in_array( $row['status'], array( 'scheduled', 'queued', 'cancelled' ), true );
			echo '<tr><td>' . esc_html( (string) $row['title'] ) . '</td>';
			echo '<td><bdi>' . esc_html( get_date_from_gmt( $when, 'Y/m/d H:i' ) ) . '</bdi></td>';
			foreach ( array( 'accepted', 'failed', 'clicks' ) as $column ) {
				echo '<td class="num"><bdi>' . esc_html( $waiting ? '—' : number_format_i18n( (int) $row[ $column ] ) ) . '</bdi></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		/* translators: %d: Number of notifications. */
		echo '<p class="description">' . esc_html( sprintf( __( 'The last %d notifications. Delivered = accepted by the browsers\' push services.', 'arn-smart-site-utilities-for-elementor' ), self::RECENT ) ) . '</p>';
	}
}
