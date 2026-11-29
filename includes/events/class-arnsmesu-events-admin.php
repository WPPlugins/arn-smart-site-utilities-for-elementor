<?php
/**
 * Events: the module's tab in ARN Utilities → Smart Features (its settings,
 * arnsmesu_settings['events']) and the Events screen (ARN Utilities → Events: the attendee
 * list and the dates).
 *
 * The screen has the plugin's product header and its notices, then the section tabs and
 * the tab's cards. Every change is a POST to admin-post.php with its own nonce and the
 * capability arnvx_manage_events (administrators have it, ARNSMESU_Events::grant_cap());
 * the result comes back as a notice. The tabs are drawn by ARNSMESU_Events_Attendees and
 * ARNSMESU_Events_Status. The screen works while the module is off, so a site that switched
 * sales off still sees and exports its attendees.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Admin {

	/** Admin page slug (menu() adds it under ARN Utilities). */
	const PAGE = 'arn-smart-site-utilities-for-elementor-events';

	/** admin-post action of every change on the screen. */
	const ACTION = 'arnsmesu_tk_admin';

	/**
	 * Hooks of the screen (admin only).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . ARNSMESU_Events_Attendees::CSV_ACTION, array( 'ARNSMESU_Events_Attendees', 'download_csv' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * The Events page under ARN Utilities.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( 'arn-smart-site-utilities-for-elementor', __( 'Events', 'arn-smart-site-utilities-for-elementor' ), __( 'Events', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Events::CAP, self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	/**
	 * Address of the screen.
	 *
	 * @param array $args Query arguments (tab, occurrence …).
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The plugin's admin styles and the screen's own on the screen and on the event edit screen.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$editor = $screen && ARNSMESU_Events_Post_Types::POST_TYPE === $screen->post_type && 'post' === $screen->base;
		if ( false === strpos( (string) $hook, self::PAGE ) && ! $editor ) {
			return;
		}
		if ( ! $editor ) {
			wp_enqueue_style( 'arnsmesu-admin', ARNSMESU_URL . 'assets/css/admin.css', array(), ARNSMESU_VERSION );
		}
		wp_enqueue_style( 'arnsmesu-events-admin', ARNSMESU_URL . 'assets/css/events-admin.css', $editor ? array() : array( 'arnsmesu-admin' ), ARNSMESU_VERSION );
	}

	/* Settings panel (Smart Features → Events) ------------------------------------------ */

	/**
	 * The name of the module's tab under Smart Features (smart-features-events) and the title of its panel.
	 *
	 * @return string
	 */
	public static function tab_label() {
		return __( 'Events', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Cleans the submitted settings (the settings sanitizer calls it). The panel's form
	 * (fields_present) sets every value; a write without the panel's fields (the setup
	 * wizard's feature) sets only the switch it carries ("enabled"); without any (null, or
	 * another screen's save) the saved values stay.
	 *
	 * @param array|null $input    The posted arnsmesu_settings['events'], null when the save did not carry it.
	 * @param array      $previous The stored arnsmesu_settings['events'].
	 * @return array
	 */
	public static function sanitize( $input, $previous ) {
		$defaults = ARNSMESU_Events::default_settings();
		$old      = is_array( $previous ) ? array_intersect_key( wp_parse_args( $previous, $defaults ), $defaults ) : $defaults;
		if ( ! is_array( $input ) ) {
			return $old;
		}
		if ( empty( $input['fields_present'] ) ) {
			if ( array_key_exists( 'enabled', $input ) ) {
				$old['enabled'] = ARNSMESU_Tool_UI::flag( $input, 'enabled' ) ? true : false;
			}
			return $old;
		}
		$clean                   = $old;
		$clean['enabled']        = ARNSMESU_Tool_UI::flag( $input, 'enabled' ) ? true : false;
		$clean['hold_minutes']   = self::bounded( $input, 'hold_minutes', 15, 5, 60 );
		$clean['retention_days'] = self::bounded( $input, 'retention_days', 0, 0, 3650 );
		$clean['early_minutes']  = self::bounded( $input, 'early_minutes', 120, 0, 1440 );
		$clean['email_subject']  = isset( $input['email_subject'] ) && is_scalar( $input['email_subject'] ) ? substr( sanitize_text_field( (string) $input['email_subject'] ), 0, 190 ) : '';
		$clean['email_body']     = isset( $input['email_body'] ) && is_scalar( $input['email_body'] ) ? substr( sanitize_textarea_field( (string) $input['email_body'] ), 0, 5000 ) : '';
		$clean['attach_ics']     = ARNSMESU_Tool_UI::flag( $input, 'attach_ics' ) ? true : false;
		return $clean;
	}

	/**
	 * The panel in Smart Features (tab "Events").
	 *
	 * @param array $settings Plugin settings.
	 * @return void
	 */
	public static function render_panel( array $settings ) {
		$s    = ARNSMESU_Events::settings( $settings );
		$tool = ARNSMESU_Events::TOOL;
		ARNSMESU_Tool_UI::panel_open( 'smart-features-' . $tool, self::tab_label(), __( 'Events with one ticket type, paid or free registration: places held while the buyer pays, a QR ticket by e-mail, a ticket page, the attendee list and the event schema.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<input type="hidden" name="' . esc_attr( ARNSMESU_Tool_UI::name( $tool, 'fields_present' ) ) . '" value="1">';
		ARNSMESU_Tool_UI::toggle( $tool, 'enabled', __( 'Enable events and tickets', 'arn-smart-site-utilities-for-elementor' ), $s );
		self::number( 'hold_minutes', __( 'Minutes tickets are held while the buyer pays', 'arn-smart-site-utilities-for-elementor' ), $s, 5, 60, __( 'When the time runs out before the payment, the places go back on sale.', 'arn-smart-site-utilities-for-elementor' ) );
		self::number( 'early_minutes', __( 'Minutes before the start when the door opens to ticket holders', 'arn-smart-site-utilities-for-elementor' ), $s, 0, 1440, '' );
		self::number( 'retention_days', __( 'Erase the names and e-mail addresses of tickets this many days after an event', 'arn-smart-site-utilities-for-elementor' ), $s, 0, 3650, __( '0 keeps them. The tickets stay as numbers for your counts.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Attendees and dates', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';

		echo '<h3>' . esc_html__( 'Ticket e-mail', 'arn-smart-site-utilities-for-elementor' ) . '</h3>';
		$subject = 'arnsmesu-tk-email-subject';
		$body    = 'arnsmesu-tk-email-body';
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $subject ); ?>"><strong><?php esc_html_e( 'Subject', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
			<input type="text" class="regular-text" id="<?php echo esc_attr( $subject ); ?>" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( $tool, 'email_subject' ) ); ?>" value="<?php echo esc_attr( (string) $s['email_subject'] ); ?>" aria-describedby="<?php echo esc_attr( $subject . '-help' ); ?>">
			<p class="description" id="<?php echo esc_attr( $subject . '-help' ); ?>"><?php echo esc_html( __( 'Empty uses: ', 'arn-smart-site-utilities-for-elementor' ) . ARNSMESU_Events_Emails::default_subject() ); ?></p>
		</div>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $body ); ?>"><strong><?php esc_html_e( 'Text before the tickets', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
			<textarea rows="4" class="large-text" id="<?php echo esc_attr( $body ); ?>" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( $tool, 'email_body' ) ); ?>" aria-describedby="<?php echo esc_attr( $body . '-help' ); ?>"><?php echo esc_textarea( (string) $s['email_body'] ); ?></textarea>
			<p class="description" id="<?php echo esc_attr( $body . '-help' ); ?>"><?php esc_html_e( 'Empty uses the default text. Placeholders: {name}, {event}, {date}, {venue}, {count}, {link}, {site}.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<?php
		ARNSMESU_Tool_UI::toggle( $tool, 'attach_ics', __( 'Attach a calendar file (.ics) to the ticket e-mail', 'arn-smart-site-utilities-for-elementor' ), $s );
		echo '<p class="description">' . esc_html( self::key_note() ) . '</p>';
		ARNSMESU_Tool_UI::panel_close();
	}

	/* The Events screen ------------------------------------------------------------------ */

	/**
	 * Tabs of the screen: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'attendees' => __( 'Attendees', 'arn-smart-site-utilities-for-elementor' ),
			'dates'     => __( 'Dates', 'arn-smart-site-utilities-for-elementor' ),
			'gate'      => __( 'Door', 'arn-smart-site-utilities-for-elementor' ),
			'import'    => __( 'Import', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The Events screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! ARNSMESU_Events::can_manage() ) {
			return;
		}
		ARNSMESU_Events_Schema::admin_upgrade();
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'attendees'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'attendees';
		?>
		<div class="wrap arnsmesu-admin arnsmesu-admin--shell arnsmesu-tk-admin">
			<header class="arnsmesu-product-header">
				<div class="arnsmesu-product-header__brand">
					<img src="<?php echo esc_url( ARNSMESU_URL . 'assets/images/vendix-logo-white.png' ); ?>" alt="<?php esc_attr_e( 'Site Utilities by ARN Smart', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<div>
						<h1><?php esc_html_e( 'Events', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
						<p><?php esc_html_e( 'Attendees, check-ins and the dates of your events.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php self::render_notices(); ?>
			<nav class="arnsmesu-tk-tabs" aria-label="<?php esc_attr_e( 'Event sections', 'arn-smart-site-utilities-for-elementor' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( array( 'tab' => $key ) ) ); ?>" class="arnsmesu-tk-tabs__item"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="arnsmesu-settings-form arnsmesu-tk-body">
				<?php
				if ( ! ARNSMESU_Events_Schema::ready() ) {
					echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>' . esc_html__( 'The ticket tables could not be created. Check that the database user may create tables, then open this screen again.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
				} elseif ( 'dates' === $tab ) {
					ARNSMESU_Events_Status::render();
				} elseif ( 'gate' === $tab ) {
					ARNSMESU_Gate_Admin::render();
				} elseif ( 'import' === $tab ) {
					ARNSMESU_Events_Import_File::render( 'events', array( __CLASS__, 'form_fields' ), self::url( array( 'tab' => 'import' ) ), __( 'Brings events with one ticket type, orders and attendees from a CSV file.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_URL . 'includes/events/events-template.csv', ARNSMESU_Events_Import::personal_fields() );
				} else {
					ARNSMESU_Events_Attendees::render();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * admin-post: every change of the screen (nonce per action, capability).
	 *
	 * @return void
	 */
	public static function handle() {
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce of this action is checked on the next line.
		if ( ! ARNSMESU_Events::can_manage() || ! check_admin_referer( self::ACTION . '_' . $do ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		ARNSMESU_Events_Schema::admin_upgrade();
		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : self::url();
		if ( in_array( $do, array( 'cancel_date', 'postpone_date' ), true ) ) {
			$result = ARNSMESU_Events_Status::handle( $do, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned by the handler.
		} elseif ( in_array( $do, ARNSMESU_Gate_Admin::ACTIONS, true ) ) {
			$result = ARNSMESU_Gate_Admin::handle( $do, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned by the handler.
		} elseif ( in_array( $do, ARNSMESU_Events_Import::ACTIONS, true ) ) {
			// The import checks manage_options itself.
			$result = ARNSMESU_Events_Import::handle( $do, wp_unslash( $_POST ), $_FILES ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Each field is cleaned by the handler; the file is checked by ARNSMESU_Protected_Files.
		} else {
			$result = ARNSMESU_Events_Attendees::handle( $do, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned by the handler.
		}
		self::notice( is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : (string) $result );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * The fields of an action form: the action, its nonce and the address to come back to.
	 *
	 * @param string $do   Action.
	 * @param string $back Address after the change.
	 * @return void
	 */
	public static function form_fields( $do, $back ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		echo '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
		wp_nonce_field( self::ACTION . '_' . $do );
	}

	/**
	 * The screen's notices: the module switched off and the result of the last change.
	 *
	 * @return void
	 */
	private static function render_notices() {
		if ( ! ARNSMESU_Events::enabled( ARNSMESU_Admin::get_settings() ) ) {
			echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>';
			printf(
				/* translators: %s: link to Smart Features. */
				esc_html__( 'Events are switched off: visitors cannot get tickets. Switch them on in %s.', 'arn-smart-site-utilities-for-elementor' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=arn-smart-site-utilities-for-elementor-smart-features' ) ) . '">' . esc_html__( 'Smart Features → Events', 'arn-smart-site-utilities-for-elementor' ) . '</a>'
			);
			echo '</p></div>';
		}
		$key    = self::notice_key();
		$notice = get_transient( $key );
		if ( is_array( $notice ) && isset( $notice['type'], $notice['text'] ) && '' !== $notice['text'] ) {
			delete_transient( $key );
			$error = 'error' === $notice['type'];
			echo '<div class="' . esc_attr( $error ? 'arnsmesu-notice arnsmesu-notice--warning' : 'arnsmesu-notice' ) . '" role="' . ( $error ? 'alert' : 'status' ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>';
		}
	}

	/**
	 * Keeps the result of a change for the next view of the screen.
	 *
	 * @param string $type success or error.
	 * @param string $text Message.
	 * @return void
	 */
	private static function notice( $type, $text ) {
		set_transient(
			self::notice_key(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Transient of the current user's notice.
	 *
	 * @return string
	 */
	private static function notice_key() {
		return 'arnsmesu_tk_notice_' . get_current_user_id();
	}

	/**
	 * A number field of the panel.
	 *
	 * @param string $field Setting.
	 * @param string $label Label.
	 * @param array  $s     Module settings.
	 * @param int    $min   Least.
	 * @param int    $max   Most.
	 * @param string $help  Help text ('' for none).
	 * @return void
	 */
	private static function number( $field, $label, array $s, $min, $max, $help ) {
		$id = 'arnsmesu-tk-' . str_replace( '_', '-', $field );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
			<input type="number" id="<?php echo esc_attr( $id ); ?>" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" step="1" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( ARNSMESU_Events::TOOL, $field ) ); ?>" value="<?php echo esc_attr( (string) (int) $s[ $field ] ); ?>"<?php echo '' !== $help ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : ''; ?>>
			<?php if ( '' !== $help ) : ?>
				<p class="description" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * A whole number of a submitted form within its limits; an empty or missing field takes the default.
	 *
	 * @param array  $raw     Submitted fields.
	 * @param string $field   Field.
	 * @param int    $default Default.
	 * @param int    $min     Least.
	 * @param int    $max     Most.
	 * @return int
	 */
	private static function bounded( array $raw, $field, $default, $min, $max ) {
		$given = isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) && '' !== trim( (string) $raw[ $field ] );
		return max( $min, min( $max, $given ? absint( $raw[ $field ] ) : $default ) );
	}

	/**
	 * Where the ticket key comes from, in one sentence.
	 *
	 * @return string
	 */
	private static function key_note() {
		switch ( ARNSMESU_Gate_Key::source() ) {
			case 'constant':
				return __( 'Tickets are signed with the key ARNVX_GATE_KEY of wp-config.php.', 'arn-smart-site-utilities-for-elementor' );
			case 'constant-invalid':
				return __( 'ARNVX_GATE_KEY in wp-config.php is not 64 hex characters or the base64 of 32 bytes: tickets cannot be signed.', 'arn-smart-site-utilities-for-elementor' );
			case 'option-invalid':
				return __( 'The stored ticket key has an unknown shape: tickets cannot be signed. Restore it from a backup.', 'arn-smart-site-utilities-for-elementor' );
		}
		return __( 'Tickets are signed with a key of this site, kept apart from the form key. Keep database backups: a lost key makes every ticket fail at the door.', 'arn-smart-site-utilities-for-elementor' );
	}
}
