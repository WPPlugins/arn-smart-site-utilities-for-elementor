<?php
/**
 * Bookings: the Appointments screen (ARN Utilities → Appointments) and the
 * module's settings panel in Smart Features.
 *
 * The screen keeps the layout of the plugin's own screens: the orange product
 * header with the page title, notices right under it, a white tab box, then
 * rounded cards with the brand's buttons. Lists are rows of their own (no
 * WordPress list table), long lists are paged. Every change is a POST to
 * admin-post.php with its own nonce and the capability check; the result comes
 * back as a notice on the screen. The screen works while the module is off, so
 * services and hours can be set up first.
 *
 * Tabs: Appointments (list, confirm and cancel, an appointment staff enter;
 * a stay's or a transfer's row and its request are ARNSMESU_Bookings_Stay_Admin's),
 * Week, Services, Class timetable, Stays and rentals (ARNSMESU_Bookings_Stay_Admin),
 * Transfers (ARNSMESU_Bookings_Routes_Admin), Opening hours (and closing days),
 * Import (the simple CSV import,
 * ARNSMESU_Bookings_Import).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Admin {

	/** Admin page slug (under ARN Utilities). */
	const PAGE = 'arn-smart-site-utilities-for-elementor-bookings';

	/** admin-post action of every change on the screen. */
	const ACTION = 'arnsmesu_bk_admin';

	/** Who manages appointments. */
	const CAP = 'manage_options';

	/** Rows per page in the appointment list. */
	const PER_PAGE = 20;

	/** Settings key in arnsmesu_settings. */
	const TOOL = 'bookings';

	/** Hooks of the screen (admin only). */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * The Appointments page under ARN Utilities.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( 'arn-smart-site-utilities-for-elementor', __( 'Appointments', 'arn-smart-site-utilities-for-elementor' ), __( 'Appointments', 'arn-smart-site-utilities-for-elementor' ), self::CAP, self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	/**
	 * Tabs of the screen: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'appointments' => __( 'Appointments', 'arn-smart-site-utilities-for-elementor' ),
			'week'         => __( 'Week', 'arn-smart-site-utilities-for-elementor' ),
			'services'     => __( 'Services', 'arn-smart-site-utilities-for-elementor' ),
			'classes'      => __( 'Class timetable', 'arn-smart-site-utilities-for-elementor' ),
			'stays'        => __( 'Stays and rentals', 'arn-smart-site-utilities-for-elementor' ),
			'transfers'    => __( 'Transfers', 'arn-smart-site-utilities-for-elementor' ),
			'hours'        => __( 'Opening hours', 'arn-smart-site-utilities-for-elementor' ),
			'import'       => __( 'Import', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * Address of the screen.
	 *
	 * @param array $args Query arguments (tab, edit …).
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The plugin's admin styles and the screen's own parts, only on the screen.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'arnsmesu-admin', ARNSMESU_URL . 'assets/css/admin.css', array(), ARNSMESU_VERSION );
		wp_enqueue_style( 'arnsmesu-bookings-admin', ARNSMESU_URL . 'assets/css/bookings-admin.css', array( 'arnsmesu-admin' ), ARNSMESU_VERSION );
	}

	/* Settings panel (Smart Features → Appointments) ------------------------------ */

	/**
	 * Name of the module's tab in Smart Features (the site-type module loader).
	 *
	 * @return string
	 */
	public static function tab_label() {
		return __( 'Appointments', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Cleans the submitted bookings settings (the settings sanitizer calls it);
	 * without the panel's fields (null, or another screen's save) the saved values stay.
	 *
	 * @param mixed $input Submitted arnsmesu_settings[bookings], null when the save does not carry it.
	 * @param mixed $old   Saved arnsmesu_settings[bookings].
	 * @return array
	 */
	public static function sanitize( $input, $old ) {
		$defaults = ARNSMESU_Bookings::default_settings();
		$old      = is_array( $old ) ? array_intersect_key( wp_parse_args( $old, $defaults ), $defaults ) : $defaults;
		if ( ! is_array( $input ) || empty( $input['fields_present'] ) ) {
			return $old;
		}
		$days = isset( $input['retention_days'] ) && is_scalar( $input['retention_days'] ) ? absint( $input['retention_days'] ) : (int) $old['retention_days'];
		// Stays: a field the panel does not send keeps its value; the times change only to valid times with the check-out not later than the check-in.
		$checkin  = isset( $input['stay_checkin'] ) ? ARNSMESU_Bookings_Stay::clock( $input['stay_checkin'] ) : '';
		$checkout = isset( $input['stay_checkout'] ) ? ARNSMESU_Bookings_Stay::clock( $input['stay_checkout'] ) : '';
		$checkin  = '' !== $checkin ? $checkin : $old['stay_checkin'];
		$checkout = '' !== $checkout ? $checkout : $old['stay_checkout'];
		$valid    = strcmp( $checkout, $checkin ) <= 0;
		$mode     = isset( $input['stay_mode'] ) && in_array( $input['stay_mode'], ARNSMESU_Bookings_Stay::MODES, true ) ? $input['stay_mode'] : $old['stay_mode'];
		$hours    = isset( $input['request_hold_hours'] ) && is_numeric( $input['request_hold_hours'] ) ? (int) $input['request_hold_hours'] : (int) $old['request_hold_hours'];
		return array(
			'enabled'            => ARNSMESU_Tool_UI::flag( $input, 'enabled' ) ? true : false,
			'retention_days'     => min( 3650, $days ),
			'private_messages'   => ARNSMESU_Tool_UI::flag( $input, 'private_messages' ) ? true : false,
			'stay_checkin'       => $valid ? $checkin : $old['stay_checkin'],
			'stay_checkout'      => $valid ? $checkout : $old['stay_checkout'],
			'stay_mode'          => $mode,
			'request_hold_hours' => max( 1, min( 168, $hours ) ),
		);
	}

	/**
	 * The panel in Smart Features (tab "Appointments").
	 *
	 * @param array $settings Plugin settings.
	 * @return void
	 */
	public static function render_panel( array $settings ) {
		$s = ARNSMESU_Bookings::settings( $settings );
		ARNSMESU_Tool_UI::panel_open( 'smart-features-bookings', __( 'Appointments', 'arn-smart-site-utilities-for-elementor' ), __( 'Online appointments on one calendar with the site\'s opening hours: no double booking, group classes with places, a confirmation e-mail with a link to cancel.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<input type="hidden" name="' . esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'fields_present' ) ) . '" value="1">';
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Enable appointments', 'arn-smart-site-utilities-for-elementor' ), $s );
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'private_messages', __( 'Leave the service out of messages and the visitor\'s appointment page (health and legal services)', 'arn-smart-site-utilities-for-elementor' ), $s );
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-bk-retention"><strong><?php esc_html_e( 'Erase personal data this many days after an appointment', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
			<input id="arnsmesu-bk-retention" type="number" min="0" max="3650" step="1" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'retention_days' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['retention_days'] ); ?>" aria-describedby="arnsmesu-bk-retention-help">
			<p class="description" id="arnsmesu-bk-retention-help"><?php esc_html_e( '0 keeps it. Set the period your country and your profession require.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<?php ARNSMESU_Bookings_Stay_Admin::render_panel_fields( $s ); ?>
		<p><a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Manage appointments, services and hours', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
		<?php
		ARNSMESU_Tool_UI::panel_close();
	}

	/* Screen ------------------------------------------------------------------------ */

	/**
	 * The Appointments screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		ARNSMESU_Bookings_Schema::admin_upgrade();
		ARNSMESU_Bookings_Calendar::ensure();
		// This plugin keeps no job: stay requests whose hold ran out are closed when the screen opens.
		ARNSMESU_Bookings_Engine::expire_requests();
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'appointments'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'appointments';
		?>
		<div class="wrap arnsmesu-admin arnsmesu-admin--shell arnsmesu-bk-admin">
			<header class="arnsmesu-product-header">
				<div class="arnsmesu-product-header__brand">
					<img src="<?php echo esc_url( ARNSMESU_URL . 'assets/images/vendix-logo-white.png' ); ?>" alt="<?php esc_attr_e( 'Site Utilities by ARN Smart', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<div>
						<h1><?php esc_html_e( 'Appointments', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
						<p><?php esc_html_e( 'Bookings, services, classes and opening hours of your calendar in one place.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php self::render_notices(); ?>
			<nav class="arnsmesu-bk-tabs" aria-label="<?php esc_attr_e( 'Appointment sections', 'arn-smart-site-utilities-for-elementor' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( array( 'tab' => $key ) ) ); ?>" class="arnsmesu-bk-tabs__item"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="arnsmesu-settings-form arnsmesu-bk-body">
				<?php
				if ( ! ARNSMESU_Bookings_Schema::ready() || ! ARNSMESU_Bookings_Calendar::id() ) {
					echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>' . esc_html__( 'The appointment tables could not be created. Check that the database user may create tables, then open this screen again.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
				} elseif ( 'week' === $tab ) {
					self::render_week();
				} elseif ( 'services' === $tab ) {
					self::render_services();
				} elseif ( 'classes' === $tab ) {
					self::render_classes();
				} elseif ( ARNSMESU_Bookings_Stay_Admin::TAB === $tab ) {
					ARNSMESU_Bookings_Stay_Admin::render();
				} elseif ( ARNSMESU_Bookings_Routes_Admin::TAB === $tab ) {
					ARNSMESU_Bookings_Routes_Admin::render();
				} elseif ( 'hours' === $tab ) {
					self::render_hours();
				} elseif ( 'import' === $tab ) {
					self::render_import();
				} else {
					self::render_appointments();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Notices: the module switched off, the calendar-only note, and the result of the last change.
	 *
	 * @return void
	 */
	private static function render_notices() {
		if ( ! ARNSMESU_Bookings::enabled( ARNSMESU_Admin::get_settings() ) ) {
			echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>';
			printf(
				/* translators: %s: link to Smart Features. */
				esc_html__( 'Appointments are switched off: visitors cannot book. Switch them on in %s.', 'arn-smart-site-utilities-for-elementor' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=arn-smart-site-utilities-for-elementor-smart-features' ) ) . '">' . esc_html__( 'Smart Features → Appointments', 'arn-smart-site-utilities-for-elementor' ) . '</a>'
			);
			echo '</p></div>';
		}
		$others = ARNSMESU_Bookings_Calendar::others();
		if ( $others ) {
			echo '<div class="arnsmesu-notice"><p>';
			echo esc_html(
				sprintf(
					/* translators: %d: number of staff members, rooms and equipment. */
					_n(
						'The appointment data also holds %d staff member, room or piece of equipment from ARN Smart Vendix. This plugin offers and books times on its one Calendar only; the others and their appointments stay as they are for Vendix.',
						'The appointment data also holds %d staff members, rooms or pieces of equipment from ARN Smart Vendix. This plugin offers and books times on its one Calendar only; the others and their appointments stay as they are for Vendix.',
						$others,
						'arn-smart-site-utilities-for-elementor'
					),
					$others
				)
			);
			echo '</p></div>';
		}
		$key    = self::notice_key();
		$notice = get_transient( $key );
		if ( is_array( $notice ) && isset( $notice['type'], $notice['text'] ) ) {
			delete_transient( $key );
			$error = 'error' === $notice['type'];
			echo '<div class="' . esc_attr( $error ? 'arnsmesu-notice arnsmesu-notice--warning' : 'arnsmesu-notice' ) . '" role="' . ( $error ? 'alert' : 'status' ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>';
		}
	}

	/* Appointments ------------------------------------------------------------------ */

	/**
	 * The appointment list with its filters and the form for a new appointment.
	 *
	 * @return void
	 */
	private static function render_appointments() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$filters = array(
			'view'   => isset( $_GET['view'] ) && in_array( $_GET['view'], array( 'upcoming', 'past', 'all' ), true ) ? sanitize_key( $_GET['view'] ) : 'upcoming',
			'status' => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
		$result = self::appointments( $filters );
		self::render_new_appointment();
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<form class="arnsmesu-bk-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<input type="hidden" name="tab" value="appointments">
				<label><span><?php esc_html_e( 'Show', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="view">
						<option value="upcoming" <?php selected( $filters['view'], 'upcoming' ); ?>><?php esc_html_e( 'Upcoming', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="past" <?php selected( $filters['view'], 'past' ); ?>><?php esc_html_e( 'Past', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="all" <?php selected( $filters['view'], 'all' ); ?>><?php esc_html_e( 'All', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					</select>
				</label>
				<label><span><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="status">
						<option value=""><?php esc_html_e( 'Any', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( self::statuses() as $status => $label ) : ?>
							<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $filters['status'], $status ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</form>
			<?php if ( ! $result['rows'] ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'No appointments match.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<ul class="arnsmesu-bk-list">
					<?php foreach ( $result['rows'] as $row ) : ?>
						<li class="arnsmesu-bk-row">
							<?php self::render_appointment( $row ); ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php
				$pages = (int) ceil( $result['total'] / self::PER_PAGE );
				if ( $pages > 1 ) {
					echo '<nav class="arnsmesu-bk-pages" aria-label="' . esc_attr__( 'Pages', 'arn-smart-site-utilities-for-elementor' ) . '">';
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $filters['paged'],
								'total'   => $pages,
							)
						)
					);
					echo '</nav>';
				}
				?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * One appointment row: time, service, client, status and actions.
	 *
	 * @param array $row Row from appointments().
	 * @return void
	 */
	private static function render_appointment( array $row ) {
		// A stay, rental or transfer has a row of its own: its dates or pickup, guests and total, and Accept and Decline for a request.
		$stay = ARNSMESU_Bookings_Stay_Admin::row_stay( $row );
		if ( null === $stay && ARNSMESU_Bookings_Transfer::UNIT === (string) $row['service_unit'] ) {
			$stay = ARNSMESU_Bookings_Transfer::summary( (int) $row['attendee_id'] );
		}
		if ( null !== $stay ) {
			ARNSMESU_Bookings_Stay_Admin::render_row( $row, $stay );
			return;
		}
		$status   = 'cancelled' === $row['attendee_status'] ? 'cancelled' : $row['status'];
		$statuses = self::statuses();
		$client   = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$future   = strtotime( $row['start_utc'] . ' UTC' ) > time();
		?>
		<div class="arnsmesu-bk-row__when">
			<strong><?php echo esc_html( self::local_label( $row['start_local'] ) ); ?></strong>
			<span><?php echo esc_html( substr( $row['start_local'], 11, 5 ) . '–' . substr( $row['end_local'], 11, 5 ) ); ?></span>
		</div>
		<div class="arnsmesu-bk-row__what">
			<strong><?php echo esc_html( '' !== (string) $row['service_name'] ? $row['service_name'] : __( 'Blocked time', 'arn-smart-site-utilities-for-elementor' ) ); ?></strong>
			<span>
				<?php
				/* translators: %d: number of places. */
				echo esc_html( sprintf( _n( '%d place', '%d places', (int) $row['seats'], 'arn-smart-site-utilities-for-elementor' ), (int) $row['seats'] ) );
				?>
			</span>
		</div>
		<div class="arnsmesu-bk-row__who">
			<strong><?php echo esc_html( '' !== $client ? $client : __( 'No name', 'arn-smart-site-utilities-for-elementor' ) ); ?></strong>
			<span><?php echo esc_html( (string) $row['email'] ); ?></span>
		</div>
		<div class="arnsmesu-bk-row__state">
			<span class="arnsmesu-bk-badge arnsmesu-bk-badge--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status ); ?></span>
			<?php if ( (int) $row['conflict'] ) : ?>
				<span class="arnsmesu-bk-badge arnsmesu-bk-badge--conflict"><?php esc_html_e( 'Double booked: move one', 'arn-smart-site-utilities-for-elementor' ); ?></span>
			<?php endif; ?>
		</div>
		<div class="arnsmesu-bk-row__actions">
			<?php
			if ( 'pending' === $row['status'] && 'cancelled' !== $row['attendee_status'] ) {
				self::action_button( 'confirm', array( 'booking' => $row['booking_id'] ), __( 'Confirm', 'arn-smart-site-utilities-for-elementor' ), 'button-primary' );
			}
			if ( $future && 'cancelled' !== $status ) {
				self::action_button( 'cancel', array( 'attendee' => $row['attendee_id'] ), __( 'Cancel', 'arn-smart-site-utilities-for-elementor' ), '', __( 'Cancel this appointment? The client gets an e-mail.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The form for an appointment staff enter themselves (a phone call, a walk-in).
	 *
	 * @return void
	 */
	private static function render_new_appointment() {
		$services = self::calendar_services();
		?>
		<details class="arnsmesu-panel arnsmesu-bk-card arnsmesu-bk-new">
			<summary><?php esc_html_e( 'Add an appointment', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
			<?php if ( ! $services ) : ?>
				<p><?php esc_html_e( 'Add a service first.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
					<?php self::form_fields( 'book' ); ?>
					<?php self::select_field( 'service_id', __( 'Service', 'arn-smart-site-utilities-for-elementor' ), wp_list_pluck( $services, 'name', 'id' ), 0, true ); ?>
					<?php self::input_field( 'date', __( 'Day', 'arn-smart-site-utilities-for-elementor' ), '', 'date', true ); ?>
					<?php self::input_field( 'time', __( 'Time', 'arn-smart-site-utilities-for-elementor' ), '', 'time', true ); ?>
					<?php self::input_field( 'first_name', __( 'First name', 'arn-smart-site-utilities-for-elementor' ), '', 'text', true ); ?>
					<?php self::input_field( 'last_name', __( 'Last name', 'arn-smart-site-utilities-for-elementor' ), '' ); ?>
					<?php self::input_field( 'email', __( 'E-mail', 'arn-smart-site-utilities-for-elementor' ), '', 'email', true ); ?>
					<?php self::input_field( 'phone', __( 'Phone', 'arn-smart-site-utilities-for-elementor' ), '', 'tel' ); ?>
					<label class="arnsmesu-bk-check">
						<input type="checkbox" name="notify" value="1" checked>
						<span><?php esc_html_e( 'E-mail the confirmation to the client', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					</label>
					<p class="arnsmesu-bk-grid__end"><button type="submit" class="button button-primary"><?php esc_html_e( 'Add appointment', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</form>
			<?php endif; ?>
		</details>
		<?php
	}

	/**
	 * Appointments for the list: one row per place (attendee).
	 *
	 * @param array $filters view, status, paged; from_utc, to_utc and limit for the week.
	 * @return array rows and total.
	 */
	public static function appointments( array $filters ) {
		global $wpdb;
		$where  = array( '1 = 1' );
		$params = array(
			ARNSMESU_Bookings_Schema::table( 'bookings' ),
			ARNSMESU_Bookings_Schema::table( 'attendees' ),
			ARNSMESU_Bookings_Schema::table( 'clients' ),
			ARNSMESU_Bookings_Schema::table( 'services' ),
		);
		$now    = gmdate( 'Y-m-d H:i:s' );
		$view   = isset( $filters['view'] ) ? $filters['view'] : 'all';
		$status = isset( $filters['status'] ) ? $filters['status'] : '';
		if ( 'upcoming' === $view ) {
			$where[]  = 'b.end_utc >= %s';
			$params[] = $now;
		} elseif ( 'past' === $view ) {
			$where[]  = 'b.end_utc < %s';
			$params[] = $now;
		}
		if ( 'cancelled' === $status ) {
			$where[] = "( a.status = 'cancelled' OR b.status = 'cancelled' )";
		} elseif ( 'requested' === $status ) {
			$where[] = "b.status = 'pending' AND b.request = 1 AND a.status <> 'cancelled'";
		} elseif ( isset( self::statuses()[ $status ] ) ) {
			$where[]  = "b.status = %s AND a.status <> 'cancelled'";
			$params[] = $status;
		}
		if ( ! empty( $filters['from_utc'] ) && ! empty( $filters['to_utc'] ) ) {
			$where[]  = 'b.start_utc < %s AND b.end_utc > %s';
			$params[] = $filters['to_utc'];
			$params[] = $filters['from_utc'];
		}
		$order = 'past' === $view ? 'DESC' : 'ASC';
		$sql   = 'FROM %i b INNER JOIN %i a ON a.booking_id = b.id LEFT JOIN %i c ON c.id = a.client_id LEFT JOIN %i s ON s.id = b.service_id WHERE ' . implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) ' . $sql, $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Own tables; every value is a placeholder.
		$limit = isset( $filters['limit'] ) ? (int) $filters['limit'] : self::PER_PAGE;
		$page  = isset( $filters['paged'] ) ? max( 1, (int) $filters['paged'] ) : 1;
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				'SELECT b.id AS booking_id, a.id AS attendee_id, b.start_utc, b.end_utc, b.start_local, b.end_local, b.status, b.request, b.hold_until_utc, b.conflict, a.status AS attendee_status, a.seats, s.name AS service_name, s.unit AS service_unit, c.first_name, c.last_name, c.email '
				. $sql . ' ORDER BY b.start_utc ' . $order . ', a.id ASC LIMIT %d OFFSET %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Own tables; every value is a placeholder.
				array_merge( $params, array( $limit, ( $page - 1 ) * $limit ) )
			),
			ARRAY_A
		);
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * Statuses an appointment shows.
	 *
	 * @return array<string,string>
	 */
	public static function statuses() {
		return array(
			'pending'   => __( 'Waiting', 'arn-smart-site-utilities-for-elementor' ),
			'requested' => __( 'Request', 'arn-smart-site-utilities-for-elementor' ),
			'confirmed' => __( 'Confirmed', 'arn-smart-site-utilities-for-elementor' ),
			'completed' => __( 'Completed', 'arn-smart-site-utilities-for-elementor' ),
			'cancelled' => __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/* Week ---------------------------------------------------------------------------- */

	/**
	 * Seven days of appointments, Monday to Sunday, in the calendar's time zone.
	 *
	 * @return void
	 */
	private static function render_week() {
		$zone   = ARNSMESU_Bookings_Calendar::zone();
		$asked  = isset( $_GET['week'] ) ? sanitize_text_field( wp_unslash( $_GET['week'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$day    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $asked ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $asked, $zone ) : false;
		$day    = $day ? $day : new DateTimeImmutable( 'today', $zone );
		$monday = $day->modify( '-' . ( (int) $day->format( 'N' ) - 1 ) . ' days' );
		$next   = $monday->modify( '+7 days' );
		$result = self::appointments(
			array(
				'view'     => 'all',
				'from_utc' => $monday->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'to_utc'   => $next->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'limit'    => 500,
			)
		);
		$days   = array();
		foreach ( $result['rows'] as $row ) {
			if ( 'cancelled' !== $row['attendee_status'] && 'cancelled' !== $row['status'] ) {
				$days[ substr( $row['start_local'], 0, 10 ) ][] = $row;
			}
		}
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<a class="button" href="<?php echo esc_url( self::url( array( 'tab' => 'week', 'week' => $monday->modify( '-7 days' )->format( 'Y-m-d' ) ) ) ); ?>"><?php esc_html_e( 'Previous week', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<h2><?php echo esc_html( wp_date( get_option( 'date_format' ), $monday->getTimestamp(), $zone ) . ' – ' . wp_date( get_option( 'date_format' ), $next->modify( '-1 day' )->getTimestamp(), $zone ) ); ?></h2>
				<a class="button" href="<?php echo esc_url( self::url( array( 'tab' => 'week', 'week' => $next->format( 'Y-m-d' ) ) ) ); ?>"><?php esc_html_e( 'Next week', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</div>
			<div class="arnsmesu-bk-week">
				<?php for ( $i = 0; $i < 7; $i++ ) : ?>
					<?php
					$date = $monday->modify( '+' . $i . ' days' );
					$list = isset( $days[ $date->format( 'Y-m-d' ) ] ) ? $days[ $date->format( 'Y-m-d' ) ] : array();
					?>
					<div class="arnsmesu-bk-week__day">
						<h3><?php echo esc_html( wp_date( 'D j', $date->getTimestamp(), $zone ) ); ?></h3>
						<?php if ( ! $list ) : ?>
							<p class="arnsmesu-bk-empty"><?php esc_html_e( 'Free', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<?php endif; ?>
						<?php foreach ( $list as $row ) : ?>
							<p class="arnsmesu-bk-week__item<?php echo 'pending' === $row['status'] ? ' is-pending' : ''; ?>">
								<strong><?php echo esc_html( substr( $row['start_local'], 11, 5 ) ); ?></strong>
								<span><?php echo esc_html( (string) $row['service_name'] ); ?></span>
								<span><?php echo esc_html( trim( $row['first_name'] . ' ' . $row['last_name'] ) ); ?></span>
							</p>
						<?php endforeach; ?>
					</div>
				<?php endfor; ?>
			</div>
		</section>
		<?php
	}

	/* Services ------------------------------------------------------------------------ */

	/**
	 * Services: the list and the form of the one being added or changed.
	 *
	 * @return void
	 */
	private static function render_services() {
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		if ( '' !== $edit ) {
			$service = 'new' === $edit ? array() : ARNSMESU_Bookings_Catalog::service( (int) $edit );
			if ( null !== $service ) {
				self::render_service_form( $service );
				return;
			}
		}
		$services = ARNSMESU_Bookings_Catalog::services();
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php esc_html_e( 'Services', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<a class="button button-primary" href="<?php echo esc_url( self::url( array( 'tab' => 'services', 'edit' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add service', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</div>
			<?php if ( ! $services ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'No services yet. Add the first one, or choose a site type with appointments in the setup wizard.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<ul class="arnsmesu-bk-list">
					<?php foreach ( $services as $service ) : ?>
						<li class="arnsmesu-bk-row">
							<div class="arnsmesu-bk-row__what">
								<strong><?php echo esc_html( $service['name'] ); ?></strong>
								<span>
									<?php
									/* translators: %d: minutes. */
									echo esc_html( sprintf( _n( '%d minute', '%d minutes', (int) $service['duration'], 'arn-smart-site-utilities-for-elementor' ), (int) $service['duration'] ) );
									if ( (int) $service['capacity'] > 1 ) {
										/* translators: %d: number of places. */
										echo ' · ' . esc_html( sprintf( _n( '%d place', '%d places', (int) $service['capacity'], 'arn-smart-site-utilities-for-elementor' ), (int) $service['capacity'] ) );
									}
									?>
								</span>
							</div>
							<div class="arnsmesu-bk-row__state">
								<?php self::status_badge( $service['status'] ); ?>
								<?php if ( 'public' !== $service['visibility'] ) : ?>
									<span class="arnsmesu-bk-badge"><?php esc_html_e( 'Staff only', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<?php endif; ?>
								<?php if ( ! ARNSMESU_Bookings_Catalog::on_calendar( (int) $service['id'] ) ) : ?>
									<span class="arnsmesu-bk-badge arnsmesu-bk-badge--conflict"><?php esc_html_e( 'Not on the calendar: save it to offer it', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<?php endif; ?>
							</div>
							<div class="arnsmesu-bk-row__actions">
								<a class="button" href="<?php echo esc_url( self::url( array( 'tab' => 'services', 'edit' => $service['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'arn-smart-site-utilities-for-elementor' ); ?></a>
								<?php self::action_button( 'delete_service', array( 'id' => $service['id'] ), __( 'Delete', 'arn-smart-site-utilities-for-elementor' ), '', __( 'Delete this service? A service with appointments or classes is switched off instead.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The form of one service.
	 *
	 * @param array $service Saved row (empty for a new service).
	 * @return void
	 */
	private static function render_service_form( array $service ) {
		$id    = isset( $service['id'] ) ? (int) $service['id'] : 0;
		$value = static function ( $key, $default ) use ( $service ) {
			return isset( $service[ $key ] ) ? $service[ $key ] : $default;
		};
		// A members-only service of ARN Smart Vendix stays away from the public until staff choose.
		$visibility = 'public' === $value( 'visibility', 'public' ) ? 'public' : 'hidden';
		$departure  = $id ? ARNSMESU_Bookings_Classes::departure( $service ) : array(
			'days' => 1,
			'end'  => '',
		);
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php echo esc_html( $id ? __( 'Edit service', 'arn-smart-site-utilities-for-elementor' ) : __( 'New service', 'arn-smart-site-utilities-for-elementor' ) ); ?></h2>
				<a class="button" href="<?php echo esc_url( self::url( array( 'tab' => 'services' ) ) ); ?>"><?php esc_html_e( 'Back to services', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
				<?php self::form_fields( 'save_service', array( 'id' => $id ) ); ?>
				<?php self::input_field( 'name', __( 'Name', 'arn-smart-site-utilities-for-elementor' ), $value( 'name', '' ), 'text', true ); ?>
				<?php self::input_field( 'duration', __( 'Length (minutes)', 'arn-smart-site-utilities-for-elementor' ), $value( 'duration', 60 ), 'number', true ); ?>
				<?php self::input_field( 'buffer_before', __( 'Free time before (minutes)', 'arn-smart-site-utilities-for-elementor' ), $value( 'buffer_before', 0 ), 'number' ); ?>
				<?php self::input_field( 'buffer_after', __( 'Free time after (minutes)', 'arn-smart-site-utilities-for-elementor' ), $value( 'buffer_after', 0 ), 'number' ); ?>
				<?php self::input_field( 'capacity', __( 'Places per appointment (1 for one person, more for a class)', 'arn-smart-site-utilities-for-elementor' ), $value( 'capacity', 1 ), 'number' ); ?>
				<?php self::input_field( 'departure_days', __( 'Days a departure lasts (1: within the day)', 'arn-smart-site-utilities-for-elementor' ), $departure['days'], 'number' ); ?>
				<?php self::input_field( 'departure_end', __( 'A departure of several days ends on its last day at', 'arn-smart-site-utilities-for-elementor' ), $departure['end'], 'time' ); ?>
				<p class="arnsmesu-bk-grid__wide description"><?php esc_html_e( 'For a tour of several days: its places are booked in the departures of the class timetable (also one on a date), never at a free time; only its start must be within the opening hours, and the length above is not used.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php self::input_field( 'price', __( 'Price (0 for free; paid at the checkout when WooCommerce is active)', 'arn-smart-site-utilities-for-elementor' ), $value( 'price', 0 ), 'number' ); ?>
				<?php self::input_field( 'min_notice', __( 'Book at least this many minutes ahead', 'arn-smart-site-utilities-for-elementor' ), $value( 'min_notice', 0 ), 'number' ); ?>
				<?php self::input_field( 'max_ahead_days', __( 'Book at most this many days ahead (0 for no limit)', 'arn-smart-site-utilities-for-elementor' ), $value( 'max_ahead_days', 0 ), 'number' ); ?>
				<?php self::input_field( 'cancel_until', __( 'Visitors can cancel until this many minutes before', 'arn-smart-site-utilities-for-elementor' ), $value( 'cancel_until', 0 ), 'number' ); ?>
				<?php
				self::select_field(
					'visibility',
					__( 'Who can book', 'arn-smart-site-utilities-for-elementor' ),
					array(
						'public' => __( 'Everyone', 'arn-smart-site-utilities-for-elementor' ),
						'hidden' => __( 'Only staff (not on the site)', 'arn-smart-site-utilities-for-elementor' ),
					),
					$visibility
				);
				self::select_field( 'status', __( 'Status', 'arn-smart-site-utilities-for-elementor' ), self::active_labels(), $value( 'status', 'active' ) );
				?>
				<p class="arnsmesu-bk-grid__end"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save service', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/* Class timetable ------------------------------------------------------------------ */

	/**
	 * The weekly program of group classes on the calendar and the form for a new row.
	 *
	 * @return void
	 */
	private static function render_classes() {
		$services = array_filter(
			self::calendar_services(),
			static function ( $service ) {
				return (int) $service['capacity'] > 1;
			}
		);
		$days     = array();
		for ( $weekday = 1; $weekday <= 7; $weekday++ ) {
			$days[ $weekday ] = ARNSMESU_Bookings_Catalog::day_name( $weekday );
		}
		$programs = ARNSMESU_Bookings_Classes::programs();
		$others   = ARNSMESU_Bookings_Classes::others();
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<h2><?php esc_html_e( 'Class timetable', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<p class="description">
				<?php
				/* translators: %d: number of weeks. */
				echo esc_html( sprintf( __( 'Every row opens its sessions %d weeks ahead; visitors book a place in a session. A closing day cancels an empty session and marks one with bookings for you.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Classes::WEEKS ) );
				?>
			</p>
			<?php if ( $others ) : ?>
				<p class="description">
					<?php
					/* translators: %d: number of timetable rows. */
					echo esc_html( sprintf( _n( '%d timetable row of other calendars (ARN Smart Vendix) is kept but not run here.', '%d timetable rows of other calendars (ARN Smart Vendix) are kept but not run here.', $others, 'arn-smart-site-utilities-for-elementor' ), $others ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( ! $programs ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'No classes in the timetable yet.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<ul class="arnsmesu-bk-list">
					<?php foreach ( $programs as $program ) : ?>
						<li class="arnsmesu-bk-row">
							<div class="arnsmesu-bk-row__when">
								<strong><?php echo esc_html( ARNSMESU_Bookings_Catalog::day_name( (int) $program['weekday'] ) ); ?></strong>
								<span><?php echo esc_html( substr( $program['start_local'], 0, 5 ) ); ?></span>
							</div>
							<div class="arnsmesu-bk-row__what">
								<strong><?php echo esc_html( (string) $program['service_name'] ); ?></strong>
								<span><?php echo esc_html( null === $program['valid_from'] && null === $program['valid_to'] ? __( 'Every week', 'arn-smart-site-utilities-for-elementor' ) : trim( (string) $program['valid_from'] . ' – ' . (string) $program['valid_to'], ' –' ) ); ?></span>
							</div>
							<div class="arnsmesu-bk-row__state"><?php self::status_badge( $program['status'] ); ?></div>
							<div class="arnsmesu-bk-row__actions">
								<?php self::action_button( 'delete_program', array( 'id' => $program['id'] ), __( 'Delete', 'arn-smart-site-utilities-for-elementor' ), '', __( 'Delete this class from the timetable? Empty future sessions are cancelled; sessions with bookings stay.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<h2><?php esc_html_e( 'Add a class to the timetable', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<?php if ( ! $services ) : ?>
				<p><?php esc_html_e( 'Add the class as a service with more than one place first.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
					<?php self::form_fields( 'save_program' ); ?>
					<?php self::select_field( 'service_id', __( 'Class', 'arn-smart-site-utilities-for-elementor' ), wp_list_pluck( $services, 'name', 'id' ), 0, true ); ?>
					<?php self::select_field( 'weekday', __( 'Day', 'arn-smart-site-utilities-for-elementor' ), $days, 1 ); ?>
					<?php self::input_field( 'start', __( 'Start time', 'arn-smart-site-utilities-for-elementor' ), '', 'time', true ); ?>
					<?php self::input_field( 'valid_from', __( 'From (empty: now)', 'arn-smart-site-utilities-for-elementor' ), '', 'date' ); ?>
					<?php self::input_field( 'valid_to', __( 'Until (empty: no end)', 'arn-smart-site-utilities-for-elementor' ), '', 'date' ); ?>
					<p class="arnsmesu-bk-grid__end"><button type="submit" class="button button-primary"><?php esc_html_e( 'Add to the timetable', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</form>
			<?php endif; ?>
		</section>
		<?php if ( $services ) : ?>
			<section class="arnsmesu-panel arnsmesu-bk-card">
				<h2><?php esc_html_e( 'A departure on a date', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<p class="description"><?php esc_html_e( 'For a departure that is not weekly, such as a tour of several days. It becomes a timetable row of that date and opens at once, however far ahead; delete the row to cancel it while nobody has booked it.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
					<?php self::form_fields( 'save_program_date' ); ?>
					<p>
						<label for="arnsmesu-bk-departure-service"><?php esc_html_e( 'Class or tour', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<select id="arnsmesu-bk-departure-service" name="service_id" required>
							<option value=""><?php esc_html_e( 'Choose', 'arn-smart-site-utilities-for-elementor' ); ?></option>
							<?php foreach ( $services as $service ) : ?>
								<option value="<?php echo esc_attr( (string) (int) $service['id'] ); ?>"><?php echo esc_html( (string) $service['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label for="arnsmesu-bk-departure-date"><?php esc_html_e( 'Date', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<input id="arnsmesu-bk-departure-date" type="date" name="date" required>
					</p>
					<p>
						<label for="arnsmesu-bk-departure-start"><?php esc_html_e( 'Start time', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<input id="arnsmesu-bk-departure-start" type="time" name="start" required>
					</p>
					<p class="arnsmesu-bk-grid__end"><button type="submit" class="button"><?php esc_html_e( 'Add the departure', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</form>
			</section>
		<?php endif; ?>
		<?php
	}

	/* Opening hours and closing days ----------------------------------------------------- */

	/**
	 * The site's opening hours with the calendar's grid of start times, and its closing days.
	 *
	 * @return void
	 */
	private static function render_hours() {
		$step = ARNSMESU_Bookings_Calendar::step();
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<h2><?php esc_html_e( 'Opening hours', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Appointments can be booked inside these hours. A day without hours is closed.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php self::form_fields( 'save_hours' ); ?>
				<?php self::week_editor( ARNSMESU_Bookings_Catalog::site_hours() ); ?>
				<div class="arnsmesu-bk-grid">
					<?php self::input_field( 'step', __( 'Start times every (minutes)', 'arn-smart-site-utilities-for-elementor' ), $step ? $step : ARNSMESU_Bookings_Calendar::DEFAULT_STEP, 'number' ); ?>
				</div>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save opening hours', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<h2><?php esc_html_e( 'Closing days', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<?php $rows = ARNSMESU_Bookings_Catalog::closing_days(); ?>
			<?php if ( ! $rows ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'Nothing planned.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<ul class="arnsmesu-bk-list">
					<?php foreach ( $rows as $row ) : ?>
						<li class="arnsmesu-bk-row">
							<div class="arnsmesu-bk-row__when">
								<strong><?php echo esc_html( $row['date_from'] === $row['date_to'] ? $row['date_from'] : $row['date_from'] . ' – ' . $row['date_to'] ); ?></strong>
								<span><?php echo esc_html( null === $row['start_local'] ? __( 'Whole day', 'arn-smart-site-utilities-for-elementor' ) : substr( $row['start_local'], 0, 5 ) . '–' . ( '23:59:59' === $row['end_local'] ? '24:00' : substr( $row['end_local'], 0, 5 ) ) ); ?></span>
							</div>
							<div class="arnsmesu-bk-row__what">
								<strong><?php echo esc_html( ARNSMESU_Bookings_Stay_Admin::closing_label( $row['kind'] ) ); ?></strong>
								<span><?php echo esc_html( $row['label'] ); ?></span>
							</div>
							<div class="arnsmesu-bk-row__actions">
								<?php self::action_button( 'delete_closing', array( 'id' => $row['id'] ), __( 'Delete', 'arn-smart-site-utilities-for-elementor' ) ); ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
				<?php
				self::form_fields( 'add_closing' );
				self::input_field( 'date_from', __( 'First day', 'arn-smart-site-utilities-for-elementor' ), '', 'date', true );
				self::input_field( 'date_to', __( 'Last day', 'arn-smart-site-utilities-for-elementor' ), '', 'date' );
				self::input_field( 'start', __( 'From (empty: whole day)', 'arn-smart-site-utilities-for-elementor' ), '', 'time' );
				self::input_field( 'end', __( 'Until', 'arn-smart-site-utilities-for-elementor' ), '', 'time' );
				self::input_field( 'label', __( 'Note (staff only)', 'arn-smart-site-utilities-for-elementor' ), '' );
				?>
				<p class="arnsmesu-bk-grid__end"><button type="submit" class="button"><?php esc_html_e( 'Add closing day', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/**
	 * Weekly hours: two opening ranges and a break for every day.
	 *
	 * @param array[] $rows Saved rows (ARNSMESU_Bookings_Catalog::site_hours()).
	 * @return void
	 */
	private static function week_editor( array $rows ) {
		?>
		<div class="arnsmesu-bk-hours">
			<?php for ( $weekday = 1; $weekday <= 7; $weekday++ ) : ?>
				<?php
				$work  = array();
				$break = array();
				foreach ( $rows as $row ) {
					if ( $weekday === $row['weekday'] && 'break' === $row['kind'] ) {
						$break[] = $row;
					} elseif ( $weekday === $row['weekday'] ) {
						$work[] = $row;
					}
				}
				$slots = array(
					array( isset( $work[0] ) ? $work[0] : null, 'work', __( 'Open', 'arn-smart-site-utilities-for-elementor' ) ),
					array( isset( $work[1] ) ? $work[1] : null, 'work', __( 'And', 'arn-smart-site-utilities-for-elementor' ) ),
					array( isset( $break[0] ) ? $break[0] : null, 'break', __( 'Break', 'arn-smart-site-utilities-for-elementor' ) ),
				);
				$day   = ARNSMESU_Bookings_Catalog::day_name( $weekday );
				?>
				<div class="arnsmesu-bk-hours__day" role="group" aria-label="<?php echo esc_attr( $day ); ?>">
					<strong><?php echo esc_html( $day ); ?></strong>
					<?php foreach ( $slots as $index => $slot ) : ?>
						<?php
						/* translators: 1: day of the week, 2: Open, And or Break. */
						$from_label = sprintf( __( '%1$s, %2$s: from', 'arn-smart-site-utilities-for-elementor' ), $day, $slot[2] );
						/* translators: 1: day of the week, 2: Open, And or Break. */
						$until_label = sprintf( __( '%1$s, %2$s: until', 'arn-smart-site-utilities-for-elementor' ), $day, $slot[2] );
						?>
						<span class="arnsmesu-bk-hours__range">
							<span><?php echo esc_html( $slot[2] ); ?></span>
							<input type="hidden" name="<?php echo esc_attr( 'hours[' . $weekday . '][' . $index . '][kind]' ); ?>" value="<?php echo esc_attr( $slot[1] ); ?>">
							<input type="time" name="<?php echo esc_attr( 'hours[' . $weekday . '][' . $index . '][start]' ); ?>" value="<?php echo esc_attr( $slot[0] ? $slot[0]['start'] : '' ); ?>" aria-label="<?php echo esc_attr( $from_label ); ?>">
							<input type="time" name="<?php echo esc_attr( 'hours[' . $weekday . '][' . $index . '][end]' ); ?>" value="<?php echo esc_attr( $slot[0] ? ( '24:00' === $slot[0]['end'] ? '23:59' : $slot[0]['end'] ) : '' ); ?>" aria-label="<?php echo esc_attr( $until_label ); ?>">
						</span>
					<?php endforeach; ?>
				</div>
			<?php endfor; ?>
		</div>
		<?php
	}

	/* Import -------------------------------------------------------------------------- */

	/**
	 * The CSV import: the upload, then the dry run with the column map, then the import.
	 *
	 * @return void
	 */
	private static function render_import() {
		$state = ARNSMESU_Bookings_Import::state();
		$kinds = array(
			'appointments' => __( 'Appointments', 'arn-smart-site-utilities-for-elementor' ),
			'stays'        => __( 'Stays and rentals', 'arn-smart-site-utilities-for-elementor' ),
			'units'        => __( 'Units (room types, houses, vehicles, boats)', 'arn-smart-site-utilities-for-elementor' ),
		);
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<h2><?php esc_html_e( 'Import from a CSV file', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Adds the appointments of a CSV file to the calendar: past ones as history, future ones as bookings. Nothing is sent to the clients, nothing already imported is changed, and a time that is taken is still imported and marked for you. The file is checked first; nothing is written before you start the import.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<p class="description"><?php esc_html_e( 'A units file adds your room types, houses, vehicles or boats with their prices; a stays file adds their stays and rentals the same way. Import the units first. Stays that came from Airbnb, Booking.com or another sales channel are left out, and each unit of a booking becomes a booking of its own.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<p>
				<a href="<?php echo esc_url( ARNSMESU_URL . 'includes/bookings/appointments-template.csv' ); ?>" download><?php esc_html_e( 'Download the CSV template', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				· <a href="<?php echo esc_url( ARNSMESU_URL . 'includes/bookings/units-template.csv' ); ?>" download><?php esc_html_e( 'Units template', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				· <a href="<?php echo esc_url( ARNSMESU_URL . 'includes/bookings/stays-template.csv' ); ?>" download><?php esc_html_e( 'Stays template', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php
				/* translators: 1: largest file size, 2: most rows. */
				echo esc_html( ' · ' . sprintf( __( 'At most %1$s and %2$s rows per file.', 'arn-smart-site-utilities-for-elementor' ), size_format( ARNSMESU_Bookings_Import::MAX_BYTES ), number_format_i18n( ARNSMESU_Bookings_Import::MAX_ROWS ) ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="arnsmesu-bk-grid">
				<?php self::form_fields( 'import_upload' ); ?>
				<?php self::select_field( 'kind', __( 'The file holds', 'arn-smart-site-utilities-for-elementor' ), $kinds, $state && isset( $state['kind'] ) ? (string) $state['kind'] : 'appointments' ); ?>
				<p>
					<label for="arnsmesu-bk-csv"><?php esc_html_e( 'CSV file', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input id="arnsmesu-bk-csv" type="file" name="csv" accept=".csv,text/csv" required>
				</p>
				<p class="arnsmesu-bk-grid__end"><button type="submit" class="button"><?php esc_html_e( 'Check the file', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<?php
		if ( null === $state ) {
			return;
		}
		$report = $state['report'];
		$counts = $report['counts'];
		$kind   = isset( $state['kind'] ) ? (string) $state['kind'] : 'appointments';
		$lines  = self::import_facts( $kind, $counts );
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<h2>
				<?php
				/* translators: %s: file name. */
				echo esc_html( sprintf( __( 'Check of %s', 'arn-smart-site-utilities-for-elementor' ), $state['name'] ) );
				?>
			</h2>
			<?php if ( '' !== $report['blocked'] ) : ?>
				<div class="arnsmesu-notice arnsmesu-notice--warning"><p><?php echo esc_html( $report['blocked'] ); ?></p></div>
			<?php else : ?>
				<ul class="arnsmesu-bk-facts">
					<?php foreach ( $lines as $line ) : ?>
						<li><?php echo esc_html( $line ); ?></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $report['more'] ) : ?>
					<p class="description">
						<?php
						/* translators: %s: most rows. */
						echo esc_html( sprintf( __( 'Only the first %s rows are read; import the rest from a second file.', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( ARNSMESU_Bookings_Import::MAX_ROWS ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( $report['services'] ) : ?>
					<p>
						<?php
						echo esc_html(
							'stays' === $kind
								/* translators: %s: unit names. */
								? sprintf( __( 'New units (their plans are hidden until you show them on the site): %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', array_unique( $report['services'] ) ) )
								/* translators: %s: service names. */
								: sprintf( __( 'New services (only staff see them until you show them on the site): %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', array_unique( $report['services'] ) ) )
						);
						?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $report['pro_only'] ) ) : ?>
					<p class="description">
						<?php
						/* translators: %s: column names. */
						echo esc_html( sprintf( __( 'These columns are imported only by ARN Smart Vendix (rate plans, seasons, extras, taxes and fees, calendar addresses, notes); they were left out: %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $report['pro_only'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $report['notes'] ) ) : ?>
					<ul class="arnsmesu-bk-facts">
						<?php foreach ( $report['notes'] as $note ) : ?>
							<li><?php echo esc_html( $note ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( $report['problems'] ) : ?>
					<h3><?php esc_html_e( 'Skipped rows', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
					<ul class="arnsmesu-bk-facts">
						<?php foreach ( $report['problems'] as $problem ) : ?>
							<li>
								<?php
								/* translators: 1: row number, 2: reason. */
								echo esc_html( sprintf( __( 'Row %1$d: %2$s', 'arn-smart-site-utilities-for-elementor' ), $problem['line'], $problem['message'] ) );
								?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $report['unused'] ) : ?>
				<p class="description">
					<?php
					/* translators: %s: column names. */
					echo esc_html( sprintf( __( 'Columns not read: %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $report['unused'] ) ) );
					?>
				</p>
			<?php endif; ?>
			<details class="arnsmesu-bk-new"<?php echo '' !== $report['blocked'] ? ' open' : ''; ?>>
				<summary><?php esc_html_e( 'Columns of the file', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
					<?php
					self::form_fields( 'import_map' );
					$choices = array( '' => __( 'Not in the file', 'arn-smart-site-utilities-for-elementor' ) );
					foreach ( $state['columns'] as $index => $column ) {
						$choices[ (string) $index ] = '' !== $column ? $column : '#' . ( $index + 1 );
					}
					foreach ( ARNSMESU_Bookings_Import::fields( $kind ) as $field => $label ) {
						self::select_field( 'map[' . $field . ']', $label, $choices, isset( $state['map'][ $field ] ) ? (string) $state['map'][ $field ] : '' );
					}
					?>
					<p class="arnsmesu-bk-grid__end"><button type="submit" class="button"><?php esc_html_e( 'Check again', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</form>
			</details>
			<?php if ( '' === $report['blocked'] && $counts['new'] > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php self::form_fields( 'import_run', array( 'key' => $report['key'] ) ); ?>
					<p>
						<button type="submit" class="button button-primary">
							<?php
							if ( 'stays' === $kind ) {
								/* translators: %d: number of stays. */
								echo esc_html( sprintf( _n( 'Import %d stay', 'Import %d stays', $counts['new'], 'arn-smart-site-utilities-for-elementor' ), $counts['new'] ) );
							} elseif ( 'units' === $kind ) {
								/* translators: %d: number of units. */
								echo esc_html( sprintf( _n( 'Import %d unit', 'Import %d units', $counts['new'], 'arn-smart-site-utilities-for-elementor' ), $counts['new'] ) );
							} else {
								/* translators: %d: number of appointments. */
								echo esc_html( sprintf( _n( 'Import %d appointment', 'Import %d appointments', $counts['new'], 'arn-smart-site-utilities-for-elementor' ), $counts['new'] ) );
							}
							?>
						</button>
					</p>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The lines of a dry run's counts.
	 *
	 * @param string $kind   appointments, stays or units.
	 * @param array  $counts Counts of the report.
	 * @return string[]
	 */
	private static function import_facts( $kind, array $counts ) {
		/* translators: %d: number of rows. */
		$lines = array( sprintf( _n( '%d row read', '%d rows read', $counts['rows'], 'arn-smart-site-utilities-for-elementor' ), $counts['rows'] ) );
		if ( 'units' === $kind ) {
			/* translators: %d: number of units. */
			$lines[] = sprintf( _n( '%d unit will be added with its plan and prices', '%d units will be added with their plans and prices', $counts['new'], 'arn-smart-site-utilities-for-elementor' ), $counts['new'] );
			/* translators: %d: number of units. */
			$lines[] = sprintf( _n( '%d unit is already on the site (left as it is)', '%d units are already on the site (left as they are)', $counts['existing'], 'arn-smart-site-utilities-for-elementor' ), $counts['existing'] );
		} elseif ( 'stays' === $kind ) {
			/* translators: 1: number of stays, 2: past ones, 3: upcoming or going on now. */
			$lines[] = sprintf( __( '%1$d stays: %2$d past, %3$d upcoming or going on', 'arn-smart-site-utilities-for-elementor' ), $counts['stays'], $counts['past'], $counts['future'] );
			/* translators: %d: number of stays. */
			$lines[] = sprintf( _n( '%d stay will be added', '%d stays will be added', $counts['new'], 'arn-smart-site-utilities-for-elementor' ), $counts['new'] );
			/* translators: %d: number of stays. */
			$lines[] = sprintf( _n( '%d already imported (left as it is)', '%d already imported (left as they are)', $counts['existing'], 'arn-smart-site-utilities-for-elementor' ), $counts['existing'] );
			/* translators: %d: number of stays. */
			$lines[] = sprintf( _n( '%d upcoming stay overlaps a booking or has more guests than its unit takes and will be marked', '%d upcoming stays overlap a booking or have more guests than their unit takes and will be marked', $counts['conflicts'], 'arn-smart-site-utilities-for-elementor' ), $counts['conflicts'] );
			/* translators: %d: number of stays. */
			$lines[] = sprintf( _n( '%d stay came from a sales channel and is left out (its dates come with the channel\'s calendar in ARN Smart Vendix)', '%d stays came from a sales channel and are left out (their dates come with the channel\'s calendar in ARN Smart Vendix)', $counts['ota'], 'arn-smart-site-utilities-for-elementor' ), $counts['ota'] );
			/* translators: %d: number of bookings. */
			$lines[] = sprintf( _n( '%d booking of several units becomes one booking per unit', '%d bookings of several units become one booking per unit', $counts['split'], 'arn-smart-site-utilities-for-elementor' ), $counts['split'] );
		} else {
			/* translators: 1: number of appointments, 2: past ones, 3: future ones. */
			$lines[] = sprintf( __( '%1$d appointments: %2$d past, %3$d upcoming', 'arn-smart-site-utilities-for-elementor' ), $counts['appointments'], $counts['past'], $counts['future'] );
			/* translators: %d: number of appointments. */
			$lines[] = sprintf( _n( '%d appointment will be added', '%d appointments will be added', $counts['new'], 'arn-smart-site-utilities-for-elementor' ), $counts['new'] );
			/* translators: %d: number of appointments or people. */
			$lines[] = sprintf( _n( '%d already imported (left as it is)', '%d already imported (left as they are)', $counts['existing'], 'arn-smart-site-utilities-for-elementor' ), $counts['existing'] );
			/* translators: %d: number of appointments. */
			$lines[] = sprintf( _n( '%d upcoming appointment overlaps a booked time and will be marked', '%d upcoming appointments overlap a booked time and will be marked', $counts['conflicts'], 'arn-smart-site-utilities-for-elementor' ), $counts['conflicts'] );
		}
		/* translators: %d: number of rows. */
		$lines[] = sprintf( _n( '%d row skipped', '%d rows skipped', $counts['skipped'], 'arn-smart-site-utilities-for-elementor' ), $counts['skipped'] );
		return $lines;
	}

	/* Changes ----------------------------------------------------------------------------- */

	/**
	 * admin-post.php: one change of the screen, then back to it.
	 *
	 * @return void
	 */
	public static function handle() {
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( ! current_user_can( self::CAP ) || '' === $do || ! check_admin_referer( self::ACTION . '_' . $do ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		$upload = isset( $_FILES['csv'] ) && is_array( $_FILES['csv'] ) ? $_FILES['csv'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked in apply(): an uploaded file's path and name.
		$result = self::apply( $do, wp_unslash( $_POST ), $upload ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every field is cleaned in apply() and the catalog.
		self::notice( $result['message'] );
		wp_safe_redirect( self::url( $result['back'] ) );
		exit;
	}

	/**
	 * Keeps the result of a change for the next view of the screen.
	 *
	 * @param string|WP_Error $message Success text or the error.
	 * @return void
	 */
	public static function notice( $message ) {
		set_transient(
			self::notice_key(),
			array(
				'type' => is_wp_error( $message ) ? 'error' : 'success',
				'text' => is_wp_error( $message ) ? $message->get_error_message() : (string) $message,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Does one change: the message and where the screen goes back to.
	 *
	 * @param string $do     Change.
	 * @param array  $post   Submitted fields, unslashed.
	 * @param array  $upload The uploaded CSV file ($_FILES entry) of import_upload.
	 * @return array message (string or WP_Error) and back (query arguments).
	 */
	public static function apply( $do, array $post, array $upload = array() ) {
		if ( in_array( $do, ARNSMESU_Bookings_Stay_Admin::ACTIONS, true ) ) {
			return ARNSMESU_Bookings_Stay_Admin::apply( $do, $post );
		}
		if ( in_array( $do, ARNSMESU_Bookings_Routes_Admin::ACTIONS, true ) ) {
			return ARNSMESU_Bookings_Routes_Admin::apply( $do, $post );
		}
		$id      = isset( $post['id'] ) ? absint( $post['id'] ) : 0;
		$context = array(
			'source' => 'admin',
			'notify' => true,
		);
		switch ( $do ) {
			case 'save_service':
				$saved = ARNSMESU_Bookings_Catalog::save_service( wp_slash( $post ), $id );
				if ( is_wp_error( $saved ) ) {
					return self::back( $saved, 'services', array( 'edit' => $id ? $id : 'new' ) );
				}
				return self::back( __( 'Service saved.', 'arn-smart-site-utilities-for-elementor' ), 'services' );
			case 'delete_service':
				$state = ARNSMESU_Bookings_Catalog::delete_service( $id );
				return self::back( 'inactive' === $state ? __( 'It has appointments or classes, so it was switched off instead of deleted.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Deleted.', 'arn-smart-site-utilities-for-elementor' ), 'services' );
			case 'save_program':
				$saved = ARNSMESU_Bookings_Classes::save( $post );
				if ( is_wp_error( $saved ) ) {
					return self::back( $saved, 'classes' );
				}
				$counts = ARNSMESU_Bookings_Classes::generate();
				ARNSMESU_Bookings_Classes::schedule();
				/* translators: %d: number of sessions. */
				return self::back( sprintf( _n( 'Added to the timetable; %d session opened.', 'Added to the timetable; %d sessions opened.', $counts['opened'], 'arn-smart-site-utilities-for-elementor' ), $counts['opened'] ), 'classes' );
			case 'save_program_date':
				$saved = ARNSMESU_Bookings_Classes::save_date( $post );
				if ( is_wp_error( $saved ) ) {
					return self::back( $saved, 'classes' );
				}
				return self::back( $saved['session'] ? __( 'The departure is open for bookings.', 'arn-smart-site-utilities-for-elementor' ) : __( 'The departure was added to the timetable, but it could not open: its start is outside the opening hours, or the calendar is booked then.', 'arn-smart-site-utilities-for-elementor' ), 'classes' );
			case 'delete_program':
				$cancelled = ARNSMESU_Bookings_Classes::delete( $id );
				ARNSMESU_Bookings_Classes::schedule();
				/* translators: %d: number of sessions. */
				return self::back( sprintf( _n( 'Deleted; %d empty session cancelled.', 'Deleted; %d empty sessions cancelled.', $cancelled, 'arn-smart-site-utilities-for-elementor' ), $cancelled ), 'classes' );
			case 'save_hours':
				$saved = ARNSMESU_Bookings_Catalog::save_site_hours( isset( $post['hours'] ) && is_array( $post['hours'] ) ? $post['hours'] : array() );
				if ( is_wp_error( $saved ) ) {
					return self::back( $saved, 'hours' );
				}
				ARNSMESU_Bookings_Calendar::save_step( isset( $post['step'] ) && is_numeric( $post['step'] ) ? (int) $post['step'] : ARNSMESU_Bookings_Calendar::DEFAULT_STEP );
				return self::back( __( 'Opening hours saved.', 'arn-smart-site-utilities-for-elementor' ), 'hours' );
			case 'add_closing':
				$added = ARNSMESU_Bookings_Catalog::add_closing( wp_slash( $post ) );
				if ( ! is_wp_error( $added ) ) {
					// Class sessions on a day closed now stop at once (empty ones are cancelled, full ones marked), not at the daily job.
					ARNSMESU_Bookings_Classes::generate();
				}
				return self::back( is_wp_error( $added ) ? $added : __( 'Closing day added.', 'arn-smart-site-utilities-for-elementor' ), 'hours' );
			case 'delete_closing':
				ARNSMESU_Bookings_Catalog::delete_closing( $id );
				// A reopened day gets its class sessions back at once.
				ARNSMESU_Bookings_Classes::generate();
				return self::back( __( 'Deleted.', 'arn-smart-site-utilities-for-elementor' ), 'hours' );
			case 'confirm':
				$done = ARNSMESU_Bookings_Engine::confirm( isset( $post['booking'] ) ? absint( $post['booking'] ) : 0, $context );
				return self::back( is_wp_error( $done ) ? $done : __( 'Appointment confirmed.', 'arn-smart-site-utilities-for-elementor' ), 'appointments' );
			case 'cancel':
				$done = ARNSMESU_Bookings_Engine::cancel_attendee( isset( $post['attendee'] ) ? absint( $post['attendee'] ) : 0, $context );
				return self::back( $done ? __( 'Appointment cancelled.', 'arn-smart-site-utilities-for-elementor' ) : new WP_Error( 'arnsmesu_bk_cancel', __( 'This appointment could not be cancelled.', 'arn-smart-site-utilities-for-elementor' ) ), 'appointments' );
			case 'book':
				return self::back( self::book( $post ), 'appointments' );
			case 'import_upload':
				$path   = isset( $upload['tmp_name'] ) && is_string( $upload['tmp_name'] ) ? $upload['tmp_name'] : '';
				$name   = isset( $upload['name'] ) && is_string( $upload['name'] ) ? $upload['name'] : '';
				// The name counts only while WordPress finds the content fits a .csv file; load() refuses any other name.
				$type   = '' !== $path ? wp_check_filetype_and_ext( $path, $name, array( 'csv' => 'text/csv' ) ) : array( 'ext' => false );
				$kind   = isset( $post['kind'] ) && is_string( $post['kind'] ) ? sanitize_key( $post['kind'] ) : 'appointments';
				$loaded = '' !== $path && is_uploaded_file( $path ) && empty( $upload['error'] ) ? ARNSMESU_Bookings_Import::load( $path, 'csv' === $type['ext'] ? $name : '', $kind ) : new WP_Error( 'import_file_missing', __( 'The file could not be uploaded. Please choose it again.', 'arn-smart-site-utilities-for-elementor' ) );
				return self::back( is_wp_error( $loaded ) ? $loaded : __( 'The file was checked. Nothing has been imported yet.', 'arn-smart-site-utilities-for-elementor' ), 'import' );
			case 'import_map':
				$mapped = ARNSMESU_Bookings_Import::remap( isset( $post['map'] ) && is_array( $post['map'] ) ? $post['map'] : array() );
				return self::back( is_wp_error( $mapped ) ? $mapped : __( 'The file was checked again. Nothing has been imported yet.', 'arn-smart-site-utilities-for-elementor' ), 'import' );
			case 'import_run':
				$report = ARNSMESU_Bookings_Import::run( isset( $post['key'] ) && is_string( $post['key'] ) ? $post['key'] : '' );
				if ( is_wp_error( $report ) ) {
					return self::back( $report, 'import' );
				}
				$counts = $report['counts'];
				if ( isset( $counts['stays'] ) ) {
					/* translators: 1: stays added, 2: marked as overlapping, 3: rows skipped. */
					return self::back( sprintf( __( 'Import finished: %1$d stays added, %2$d marked, %3$d rows skipped.', 'arn-smart-site-utilities-for-elementor' ), $counts['new'], $counts['conflicts'], $counts['skipped'] ), 'import' );
				}
				if ( ! isset( $counts['conflicts'] ) ) {
					/* translators: 1: units added, 2: rows skipped. */
					return self::back( sprintf( __( 'Import finished: %1$d units added, %2$d rows skipped.', 'arn-smart-site-utilities-for-elementor' ), $counts['new'], $counts['skipped'] ), 'import' );
				}
				/* translators: 1: appointments added, 2: marked as overlapping, 3: rows skipped. */
				return self::back( sprintf( __( 'Import finished: %1$d appointments added, %2$d marked as overlapping, %3$d rows skipped.', 'arn-smart-site-utilities-for-elementor' ), $counts['new'], $counts['conflicts'], $counts['skipped'] ), 'appointments' );
		}
		return self::back( new WP_Error( 'arnsmesu_bk_unknown', __( 'Unknown action.', 'arn-smart-site-utilities-for-elementor' ) ), 'appointments' );
	}

	/**
	 * An appointment staff enter: any time they choose on the calendar (the engine
	 * still keeps it from being booked twice).
	 *
	 * @param array $post Submitted fields, unslashed.
	 * @return string|WP_Error Message.
	 */
	private static function book( array $post ) {
		$service = ARNSMESU_Bookings_Catalog::service( isset( $post['service_id'] ) ? absint( $post['service_id'] ) : 0 );
		$date    = isset( $post['date'] ) && is_scalar( $post['date'] ) ? (string) $post['date'] : '';
		$time    = isset( $post['time'] ) && is_scalar( $post['time'] ) ? (string) $post['time'] : '';
		$start   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && preg_match( '/^\d{2}:\d{2}$/', $time ) ? DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, ARNSMESU_Bookings_Calendar::zone() ) : false;
		if ( ! $service || ! $start || ! ARNSMESU_Bookings_Catalog::on_calendar( (int) $service['id'] ) ) {
			return new WP_Error( 'arnsmesu_bk_book', __( 'Choose a service, a day and a time.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$first = isset( $post['first_name'] ) && is_scalar( $post['first_name'] ) ? sanitize_text_field( (string) $post['first_name'] ) : '';
		if ( '' === $first ) {
			return new WP_Error( 'arnsmesu_bk_book', __( 'Enter the client\'s first name.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$context = array(
			'source' => 'admin',
			'notify' => ! empty( $post['notify'] ),
		);
		$client  = ARNSMESU_Bookings_Clients::find_or_create(
			array(
				'first_name' => $first,
				'last_name'  => isset( $post['last_name'] ) && is_scalar( $post['last_name'] ) ? sanitize_text_field( (string) $post['last_name'] ) : '',
				'email'      => isset( $post['email'] ) && is_scalar( $post['email'] ) ? sanitize_email( (string) $post['email'] ) : '',
				'phone'      => isset( $post['phone'] ) && is_scalar( $post['phone'] ) ? sanitize_text_field( (string) $post['phone'] ) : '',
			),
			$context
		);
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$made = ARNSMESU_Bookings_Engine::reserve(
			array(
				'service_id'   => (int) $service['id'],
				'resource_ids' => array( ARNSMESU_Bookings_Calendar::id() ),
				'start'        => $start->getTimestamp(),
				'client_id'    => (int) $client,
				'status'       => 'confirmed',
			),
			$context
		);
		return is_wp_error( $made ) ? $made : __( 'Appointment added.', 'arn-smart-site-utilities-for-elementor' );
	}

	/* Small helpers --------------------------------------------------------------------- */

	/**
	 * Result of a change: its message and the tab it goes back to.
	 *
	 * @param string|WP_Error $message Message.
	 * @param string          $tab     Tab.
	 * @param array           $extra   More query arguments.
	 * @return array
	 */
	private static function back( $message, $tab, array $extra = array() ) {
		return array(
			'message' => $message,
			'back'    => array_merge( array( 'tab' => $tab ), $extra ),
		);
	}

	/**
	 * Active services the calendar gives (the forms' choices).
	 *
	 * @return array[]
	 */
	private static function calendar_services() {
		return array_values(
			array_filter(
				ARNSMESU_Bookings_Catalog::services(),
				static function ( $service ) {
					return 'active' === $service['status'] && ARNSMESU_Bookings_Catalog::on_calendar( (int) $service['id'] );
				}
			)
		);
	}

	/**
	 * The hidden fields every form of the screen sends.
	 *
	 * @param string $do     Change.
	 * @param array  $hidden Extra hidden fields.
	 * @return void
	 */
	public static function form_fields( $do, array $hidden = array() ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		foreach ( $hidden as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		wp_nonce_field( self::ACTION . '_' . $do );
	}

	/**
	 * A one-button form for a row action.
	 *
	 * @param string $do      Change.
	 * @param array  $hidden  Its fields.
	 * @param string $label   Button text.
	 * @param string $class   Extra button class.
	 * @param string $confirm Question asked before (empty: none).
	 * @return void
	 */
	public static function action_button( $do, array $hidden, $label, $class = '', $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $confirm ? ' onsubmit="return window.confirm(\'' . esc_js( $confirm ) . '\');"' : '' ) . '>';
		self::form_fields( $do, $hidden );
		echo '<button type="submit" class="' . esc_attr( trim( 'button ' . $class ) ) . '">' . esc_html( $label ) . '</button>';
		echo '</form>';
	}

	/**
	 * A labelled input.
	 *
	 * @param string $name     Field name.
	 * @param string $label    Label.
	 * @param mixed  $value    Value.
	 * @param string $type     Input type.
	 * @param bool   $required Required.
	 * @return void
	 */
	private static function input_field( $name, $label, $value, $type = 'text', $required = false ) {
		$id = 'arnsmesu-bk-' . str_replace( '_', '-', $name );
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . ( 'number' === $type ? ' min="0" step="any"' : '' ) . ( $required ? ' required' : '' ) . '></p>';
	}

	/**
	 * A labelled select.
	 *
	 * @param string $name     Field name.
	 * @param string $label    Label.
	 * @param array  $options  Value => text.
	 * @param mixed  $selected Selected value.
	 * @param bool   $required Required (adds an empty first choice).
	 * @return void
	 */
	private static function select_field( $name, $label, array $options, $selected, $required = false ) {
		$id = 'arnsmesu-bk-' . sanitize_html_class( str_replace( array( '_', '[', ']' ), '-', $name ) );
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . ( $required ? ' required' : '' ) . '>';
		if ( $required ) {
			echo '<option value="">' . esc_html__( 'Choose', 'arn-smart-site-utilities-for-elementor' ) . '</option>';
		}
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Badge of an active or inactive row.
	 *
	 * @param string $status active|inactive.
	 * @return void
	 */
	public static function status_badge( $status ) {
		$labels = self::active_labels();
		echo '<span class="arnsmesu-bk-badge arnsmesu-bk-badge--' . esc_attr( $status ) . '">' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span>';
	}

	/**
	 * Labels of the active and inactive states.
	 *
	 * @return array<string,string>
	 */
	public static function active_labels() {
		return array(
			'active'   => __( 'Bookable', 'arn-smart-site-utilities-for-elementor' ),
			'inactive' => __( 'Switched off', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * A local date in the site's date format.
	 *
	 * @param string $local Y-m-d H:i:s.
	 * @return string
	 */
	public static function local_label( $local ) {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $local, 0, 10 ), new DateTimeZone( 'UTC' ) );
		return $date ? wp_date( 'D, ' . get_option( 'date_format' ), $date->getTimestamp(), new DateTimeZone( 'UTC' ) ) : $local;
	}

	/**
	 * Transient key of the current user's notice.
	 *
	 * @return string
	 */
	private static function notice_key() {
		return 'arnsmesu_bk_notice_' . get_current_user_id();
	}
}
