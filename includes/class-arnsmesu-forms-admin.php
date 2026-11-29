<?php
/**
 * Forms (VDX-F-050): ARN Utilities → Forms, with the tabs Entries and Settings.
 *
 * - Entries: the list (ARNSMESU_Forms_List_Table) with its filters and bulk
 *   actions; one entry with its fields, status and links (opening a new entry
 *   marks it read).
 * - Settings: the Forms settings, saved through options.php as the other
 *   settings of this plugin (settings group arnsmesu_settings_group, scope
 *   "forms", cleaned by ARNSMESU_Forms::sanitize_settings()).
 *
 * Everything needs ARNSMESU_Forms::CAP. Status changes and deletions go
 * through ARNSMESU_Forms_Actions (nonce), the bulk actions of the list through
 * load() (the list's nonce).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Admin {

	const PAGE  = 'arn-smart-site-utilities-for-elementor-forms';
	const STYLE = 'arnsmesu-forms-admin';
	const TABS  = array( 'entries', 'settings' );

	/**
	 * admin_menu: ARN Utilities → Forms.
	 *
	 * @return void
	 */
	public static function menu() {
		$hook = add_submenu_page( 'arn-smart-site-utilities-for-elementor', __( 'Forms', 'arn-smart-site-utilities-for-elementor' ), __( 'Forms', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Forms::CAP, self::PAGE, array( __CLASS__, 'render' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'load' ) );
		}
	}

	/**
	 * The address of a tab.
	 *
	 * @param string $tab  entries | settings.
	 * @param array  $args More query arguments.
	 * @return string
	 */
	public static function url( $tab = 'entries', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * The open tab.
	 *
	 * @return string
	 */
	private static function tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which tab is shown.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'entries';
		return in_array( $tab, self::TABS, true ) ? $tab : 'entries';
	}

	/**
	 * load- hook of the screen: its stylesheet, the bulk actions of the list,
	 * and the read mark of an opened entry.
	 *
	 * @return void
	 */
	public static function load() {
		wp_enqueue_style( self::STYLE, ARNSMESU_URL . 'assets/css/forms-admin.css', array(), ARNSMESU_VERSION );
		if ( ! current_user_can( ARNSMESU_Forms::CAP ) || 'entries' !== self::tab() || ! ARNSMESU_Forms_Schema::ready() ) {
			return;
		}
		$table = new ARNSMESU_Forms_List_Table();
		$do    = $table->current_action();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- check_admin_referer() below for the bulk action; the entry ID only opens an entry.
		if ( $do && isset( $_REQUEST['ids'] ) ) {
			check_admin_referer( 'bulk-entries' );
			$ids = array_map( 'absint', (array) wp_unslash( $_REQUEST['ids'] ) );
			if ( 'delete' === $do ) {
				$done = ARNSMESU_Forms_Entries::delete( $ids );
			} elseif ( in_array( $do, ARNSMESU_Forms_Entries::STATUSES, true ) ) {
				$done = ARNSMESU_Forms_Entries::set_status( $ids, $do );
			} else {
				$done = 0;
			}
			wp_safe_redirect( add_query_arg( ARNSMESU_Forms_Actions::DONE_ARG, $done, self::url( 'entries' ) ) );
			exit;
		}
		$id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$entry = $id ? ARNSMESU_Forms_Entries::get( $id ) : null;
		if ( $entry && 'new' === $entry['status'] ) {
			ARNSMESU_Forms_Entries::set_status( array( $id ), 'read' );
		}
	}

	/**
	 * The screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( ARNSMESU_Forms::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to manage form entries.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$tab   = self::tab();
		$ready = ARNSMESU_Forms_Schema::ready();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which entry is shown.
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		$entry    = $ready && 'entries' === $tab && $entry_id ? ARNSMESU_Forms_Entries::get( $entry_id ) : null;
		echo '<div class="wrap arnsmesu-forms">';
		if ( $entry ) {
			self::mail_notice();
			self::render_entry( $entry );
			echo '</div>';
			return;
		}
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'Forms', 'arn-smart-site-utilities-for-elementor' ) . '</h1>';
		echo '<hr class="wp-header-end">';
		self::notices( $ready );
		self::render_tabs( $tab, $ready );
		if ( 'settings' === $tab ) {
			self::render_settings();
		} elseif ( ! $ready ) {
			echo '<p>' . esc_html__( 'The table of the forms could not be made yet. Reload this page; if this message stays, check that the database user may create tables.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		} else {
			$table = new ARNSMESU_Forms_List_Table();
			$table->prepare_items();
			echo '<form method="get">';
			echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
			echo '<input type="hidden" name="tab" value="entries">';
			$table->search_box( __( 'Search entries', 'arn-smart-site-utilities-for-elementor' ), 'arnsmesu-forms-search' );
			$table->display();
			echo '</form>';
		}
		echo '</div>';
	}

	/**
	 * The message after a change.
	 *
	 * @param bool $ready Whether the table exists.
	 * @return void
	 */
	private static function notices( $ready ) {
		self::mail_notice();
		if ( $ready ) {
			self::failed_notice();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a count to show.
		if ( ! $ready || ! isset( $_GET[ ARNSMESU_Forms_Actions::DONE_ARG ] ) ) {
			return;
		}
		$done = absint( $_GET[ ARNSMESU_Forms_Actions::DONE_ARG ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a count to show.
		/* translators: %d: Number of entries. */
		$text = sprintf( _n( '%d entry changed.', '%d entries changed.', $done, 'arn-smart-site-utilities-for-elementor' ), $done );
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The result of a resend or of the test e-mail (ARNSMESU_Forms_Actions::MAIL_ARG), after the redirect.
	 *
	 * @return void
	 */
	private static function mail_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a result to show.
		$result = isset( $_GET[ ARNSMESU_Forms_Actions::MAIL_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ ARNSMESU_Forms_Actions::MAIL_ARG ] ) ) : '';
		if ( ! in_array( $result, ARNSMESU_Forms_Actions::MAIL_RESULTS, true ) ) {
			return;
		}
		$texts = array(
			'sent'        => __( 'The notification was sent again.', 'arn-smart-site-utilities-for-elementor' ),
			'failed'      => __( 'The notification could not be sent: WordPress could not hand the e-mail to the mail server. Send a test e-mail from the Settings tab, or set up an SMTP plugin.', 'arn-smart-site-utilities-for-elementor' ),
			'off'         => __( 'Nothing was sent: the form of this entry sends no notification.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %s: E-mail address. */
			'test-sent'   => sprintf( __( 'A test e-mail was handed to the mail server for %s. If it does not arrive, look in the spam folder or set up an SMTP plugin.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Forms_Notify::site_email() ),
			'test-failed' => __( 'The test e-mail could not be sent: WordPress could not hand it to the mail server. Set up an SMTP plugin or ask your host.', 'arn-smart-site-utilities-for-elementor' ),
		);
		$level = in_array( $result, array( 'sent', 'test-sent' ), true ) ? 'success' : ( 'off' === $result ? 'info' : 'error' );
		echo '<div class="notice notice-' . esc_attr( $level ) . ' is-dismissible"><p>' . esc_html( $texts[ $result ] ) . '</p></div>';
	}

	/**
	 * A warning while notifications of the last 7 days could not be sent (wp_mail() refused them).
	 *
	 * @return void
	 */
	private static function failed_notice() {
		$failed = ARNSMESU_Forms_Entries::failed_notifications( 7 );
		if ( ! $failed ) {
			return;
		}
		$text = sprintf(
			/* translators: %d: Number of entries. */
			_n( 'The notification of %d entry of the last 7 days could not be sent. The site may not be able to send e-mail.', 'The notifications of %d entries of the last 7 days could not be sent. The site may not be able to send e-mail.', $failed, 'arn-smart-site-utilities-for-elementor' ),
			$failed
		);
		echo '<div class="notice notice-warning"><p>' . esc_html( $text ) . ' <a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Send a test e-mail', 'arn-smart-site-utilities-for-elementor' ) . '</a></p></div>';
	}

	/**
	 * The tabs; Entries shows the number of new entries.
	 *
	 * @param string $tab   Open tab.
	 * @param bool   $ready Whether the table exists.
	 * @return void
	 */
	private static function render_tabs( $tab, $ready ) {
		$new    = $ready ? ARNSMESU_Forms_Entries::counts()['new'] : 0;
		$labels = array(
			'entries'  => __( 'Entries', 'arn-smart-site-utilities-for-elementor' ),
			'settings' => __( 'Settings', 'arn-smart-site-utilities-for-elementor' ),
		);
		echo '<nav class="nav-tab-wrapper arnsmesu-forms-tabs">';
		foreach ( $labels as $key => $label ) {
			$count = 'entries' === $key && $new ? ' <span class="arnsmesu-forms-count">' . esc_html( number_format_i18n( $new ) ) . '</span>' : '';
			echo '<a class="nav-tab' . ( $tab === $key ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $key ) ) . '"' . ( $tab === $key ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . $count . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $count is escaped above.
		}
		echo '</nav>';
	}

	/**
	 * One entry: its fields, and its status, date, page and links.
	 *
	 * @param array $entry Entry.
	 * @return void
	 */
	private static function render_entry( array $entry ) {
		/* translators: %d: Entry number. */
		echo '<h1>' . esc_html( sprintf( __( 'Entry #%d', 'arn-smart-site-utilities-for-elementor' ), $entry['id'] ) ) . '</h1>';
		// The arrow points back in the reading direction of the screen.
		echo '<p><a href="' . esc_url( self::url( 'entries' ) ) . '">' . ( is_rtl() ? '&rarr;' : '&larr;' ) . ' ' . esc_html__( 'All entries', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
		echo '<div class="arnsmesu-forms-entry">';
		// Addresses, paths and values in their own direction: right-to-left screens do not turn them around.
		$path = (string) wp_parse_url( (string) get_permalink( $entry['post_id'] ), PHP_URL_PATH );
		echo '<div class="postbox"><h2 class="arnsmesu-forms-box-title">' . esc_html( $entry['form_name'] ) . ( '' !== $path ? ' — <bdi dir="ltr">' . esc_html( $path ) . '</bdi>' : '' ) . '</h2><div class="inside"><table class="arnsmesu-forms-kv">';
		foreach ( $entry['fields'] as $field ) {
			// An encrypted value (4.0.0) is already the placeholder of ARNSMESU_Forms_Sealed here; it gets the badge.
			$sealed = ARNSMESU_Forms_Sealed::is_sealed( $field );
			$value  = is_array( $field['value'] ) ? implode( ', ', $field['value'] ) : (string) $field['value'];
			if ( ! $sealed && in_array( $field['type'], array( 'acceptance', 'checkbox' ), true ) && ! is_array( $field['value'] ) ) {
				$value = '1' === $value ? __( 'Agreed', 'arn-smart-site-utilities-for-elementor' ) : __( 'No', 'arn-smart-site-utilities-for-elementor' );
			}
			$badge = $sealed ? ' ' . ARNSMESU_Forms_Sealed::badge() : '';
			// A check box label shows its inline links as on the form (research item 01-30).
			$label = '' !== $field['label'] ? $field['label'] : $field['name'];
			$label = ARNSMESU_Forms_Definition::is_single_check( $field ) ? ARNSMESU_Forms_Definition::check_label_html( $label )['html'] : esc_html( $label );
			echo '<tr><th scope="row">' . $label . $badge . '</th><td><bdi>' . nl2br( esc_html( $value ) ) . '</bdi></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $label is escaped above (check_label_html() piece by piece), $badge is ARNSMESU_Forms_Sealed::badge(), which escapes.
		}
		echo '</table></div></div>';

		echo '<div class="postbox"><h2 class="arnsmesu-forms-box-title">' . esc_html__( 'Entry', 'arn-smart-site-utilities-for-elementor' ) . '</h2><div class="inside arnsmesu-forms-entry-meta">';
		echo '<p>' . esc_html__( 'Status:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . ARNSMESU_Forms_List_Table::status_pill( $entry['status'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- status_pill() escapes.
		if ( 'spam' === $entry['status'] && '' !== $entry['spam_reason'] ) {
			/* translators: %s: Why the entry was taken for spam (honeypot, too-fast, duplicate, manual). */
			echo '<p>' . esc_html( sprintf( __( 'Taken for spam: %s', 'arn-smart-site-utilities-for-elementor' ), $entry['spam_reason'] ) ) . '</p>';
		}
		/* translators: %s: Date and time. */
		echo '<p>' . esc_html( sprintf( __( 'Received: %s', 'arn-smart-site-utilities-for-elementor' ), get_date_from_gmt( $entry['created_gmt'], 'Y/m/d H:i' ) ) ) . '</p>';
		if ( '' !== $entry['expires_gmt'] ) {
			// A keeping time of its own, from its form (4.0.0): the entry is deleted then, not after the setting.
			/* translators: %s: Date and time. */
			echo '<p>' . esc_html( sprintf( __( 'Kept until: %s', 'arn-smart-site-utilities-for-elementor' ), get_date_from_gmt( $entry['expires_gmt'], 'Y/m/d H:i' ) ) ) . '</p>';
		}
		if ( '' !== $entry['page_url'] ) {
			echo '<p>' . esc_html__( 'Page:', 'arn-smart-site-utilities-for-elementor' ) . ' <a href="' . esc_url( $entry['page_url'] ) . '" dir="ltr">' . esc_html( (string) wp_parse_url( $entry['page_url'], PHP_URL_PATH ) ) . '</a></p>';
		}
		// The language of the page it came from, on a site with WPML or Polylang (VDX-D-03).
		$languages = '' !== $entry['lang'] ? ARNSMESU_Forms::languages() : array();
		if ( $languages ) {
			$name = isset( $languages[ $entry['lang'] ] ) ? $languages[ $entry['lang'] ]['name'] : $entry['lang'];
			echo '<p>' . esc_html__( 'Language:', 'arn-smart-site-utilities-for-elementor' ) . ' <bdi lang="' . esc_attr( $entry['lang'] ) . '">' . esc_html( $name ) . '</bdi> (' . esc_html( strtoupper( $entry['lang'] ) ) . ')</p>';
		}
		$notification = ARNSMESU_Forms_Entries::notification_text( $entry );
		if ( '' !== $notification ) {
			// The address keeps its own direction on right-to-left screens.
			$shown = '' !== $entry['notified_to'] ? str_replace( esc_html( $entry['notified_to'] ), '<bdi dir="ltr">' . esc_html( $entry['notified_to'] ) . '</bdi>', esc_html( $notification ) ) : esc_html( $notification );
			echo '<p>' . esc_html__( 'Notification:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . $shown . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
		}
		echo '<p class="arnsmesu-forms-entry-actions">';
		if ( '' !== $entry['email'] ) {
			echo '<a class="button" href="' . esc_url( 'mailto:' . $entry['email'] ) . '">' . esc_html__( 'Reply by email', 'arn-smart-site-utilities-for-elementor' ) . '</a> ';
		}
		if ( 'spam' === $entry['status'] ) {
			echo '<a class="button" href="' . esc_url( ARNSMESU_Forms_Actions::entry_url( 'new', $entry['id'] ) ) . '">' . esc_html__( 'Not spam', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		} else {
			// Spam is never e-mailed; the others can have their notification sent again (01-22).
			echo '<a class="button" href="' . esc_url( ARNSMESU_Forms_Actions::resend_url( $entry['id'] ) ) . '">' . esc_html__( 'Resend notification', 'arn-smart-site-utilities-for-elementor' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( ARNSMESU_Forms_Actions::entry_url( 'spam', $entry['id'] ) ) . '">' . esc_html__( 'Mark as spam', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		echo '</p>';
		echo '<p><a class="submitdelete" href="' . esc_url( ARNSMESU_Forms_Actions::entry_url( 'delete', $entry['id'] ) ) . '">' . esc_html__( 'Delete entry', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
		echo '</div></div>';
		echo '</div>';
	}

	/**
	 * The Settings tab: the Forms settings. The screen is not under Settings, so
	 * it prints the messages of a save itself (settings_errors()).
	 *
	 * @return void
	 */
	private static function render_settings() {
		$s    = ARNSMESU_Forms::settings();
		$name = static function ( $key ) {
			return ARNSMESU_Tool_UI::name( ARNSMESU_Forms::TOOL, $key );
		};
		settings_errors();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="arnsmesu-forms-settings">
			<?php settings_fields( 'arnsmesu_settings_group' ); ?>
			<input type="hidden" name="<?php echo esc_attr( ARNSMESU_Admin::OPTION_KEY . '[_settings_scope]' ); ?>" value="forms">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="arnsmesu-forms-recipient"><?php esc_html_e( 'Default recipient', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
					<td>
						<input type="email" class="regular-text" id="arnsmesu-forms-recipient" name="<?php echo esc_attr( $name( 'recipient' ) ); ?>" value="<?php echo esc_attr( $s['recipient'] ); ?>" placeholder="<?php echo esc_attr( ARNSMESU_Forms_Notify::site_email() ); ?>">
						<p class="description"><?php esc_html_e( 'For the forms that name no recipient. Empty: the Company Data email, else the site admin.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<?php // To the saved default recipient: a changed address is saved first. ?>
						<p><a class="button" href="<?php echo esc_url( ARNSMESU_Forms_Actions::test_mail_url() ); ?>"><?php esc_html_e( 'Send a test e-mail', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="arnsmesu-forms-retention"><?php esc_html_e( 'Keep entries', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
					<td>
						<input type="number" class="small-text" min="0" max="3650" id="arnsmesu-forms-retention" name="<?php echo esc_attr( $name( 'retention_days' ) ); ?>" value="<?php echo esc_attr( (string) $s['retention_days'] ); ?>"> <?php esc_html_e( 'days', 'arn-smart-site-utilities-for-elementor' ); ?>
						<p class="description"><?php esc_html_e( '0 keeps them until you delete them. Spam is always deleted after 7 days.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Network address', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $name( 'ip_hash' ) ); ?>" value="1" <?php checked( ! empty( $s['ip_hash'] ) ); ?>> <?php esc_html_e( 'Keep a coded form of the sender\'s address for the rate limit', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<p class="description"><?php esc_html_e( 'The address itself is never kept. Off: the limit counts the messages of each form instead.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="arnsmesu-forms-min"><?php esc_html_e( 'Shortest fill time', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
					<td><input type="number" class="small-text" min="0" max="60" id="arnsmesu-forms-min" name="<?php echo esc_attr( $name( 'min_seconds' ) ); ?>" value="<?php echo esc_attr( (string) $s['min_seconds'] ); ?>"> <?php esc_html_e( 'seconds', 'arn-smart-site-utilities-for-elementor' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="arnsmesu-forms-rate"><?php esc_html_e( 'Rate limit', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
					<td><input type="number" class="small-text" min="1" max="100" id="arnsmesu-forms-rate" name="<?php echo esc_attr( $name( 'rate_limit' ) ); ?>" value="<?php echo esc_attr( (string) $s['rate_limit'] ); ?>"> <?php esc_html_e( 'messages per sender in 10 minutes', 'arn-smart-site-utilities-for-elementor' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="arnsmesu-forms-duplicate"><?php esc_html_e( 'Same message again', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
					<td>
						<input type="number" class="small-text" min="0" max="86400" id="arnsmesu-forms-duplicate" name="<?php echo esc_attr( $name( 'duplicate_window' ) ); ?>" value="<?php echo esc_attr( (string) $s['duplicate_window'] ); ?>"> <?php esc_html_e( 'seconds', 'arn-smart-site-utilities-for-elementor' ); ?>
						<p class="description"><?php esc_html_e( 'The same values sent again within this time are kept as spam, without email. 0 turns it off.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}
}
