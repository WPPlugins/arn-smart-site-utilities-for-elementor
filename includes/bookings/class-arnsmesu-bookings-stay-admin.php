<?php
/**
 * Bookings: the "Stays and rentals" tab of the Appointments screen
 * (konaklama-d/PLAN.md d1–d3, d12 and section 9, decision 10; 4.0.0-d).
 *
 * The tab lists the units booked by the night or the day (rooms and rental
 * units, vehicles, boats: ARNSMESU_Bookings_Catalog::resource_kinds()), the
 * site's closed days with the days a stay may not start or end on, and staff
 * add a stay of their own there (ARNSMESU_Bookings_Stay::book() as staff: no
 * hold, no request, past the visitor's rules). A unit's page has three parts,
 * one at a time:
 * - Details: name, kind, identical units (quantity), public page and the unit's
 *   stay settings (check-in and check-out, buffer days, guests;
 *   ARNSMESU_Bookings_Stay::save_settings());
 * - Plans: the plans the unit is booked through (services of unit night or day);
 * - Prices: the base and weekend price (ARNSMESU_Bookings_Rates::save_prices())
 *   and a price check of chosen dates with its breakdown.
 * How visitors book (confirmed or paid, or a request staff accept or decline)
 * is one mode for the whole site, set in the module's panel with the check-in
 * and check-out times (render_panel_fields()).
 *
 * ARNSMESU_Bookings_Admin draws the tab, hands it the changes in ACTIONS (the
 * same admin-post action, nonce per change and capability) and lets it draw a
 * stay's row in the appointment list (row_stay(), render_row()): check-in and
 * check-out, the unit and plan, guests and total, and Accept and Decline for a
 * request. The screen closes the requests whose hold ran out when it opens
 * (this plugin keeps no job).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Stay_Admin {

	/** Tab key on the Appointments screen. */
	const TAB = 'stays';

	/** Changes of the tab and of a stay's row (ARNSMESU_Bookings_Admin::apply() hands them over). */
	const ACTIONS = array( 'save_unit', 'delete_unit', 'save_plan', 'delete_plan', 'save_prices', 'add_stay_closing', 'delete_stay_closing', 'book_stay', 'accept', 'decline' );

	/** Units per page in the list. */
	const PER_PAGE = 20;

	/* Kinds and labels -------------------------------------------------------------- */

	/**
	 * The kinds booked by the night or the day and not by time slots: the units of this tab.
	 *
	 * @return string[]
	 */
	public static function kinds() {
		$stay = array_merge( ARNSMESU_Bookings_Catalog::kinds_for_unit( 'night' ), ARNSMESU_Bookings_Catalog::kinds_for_unit( 'day' ) );
		return array_values( array_diff( array_unique( $stay ), ARNSMESU_Bookings_Catalog::kinds_for_unit( 'slot' ) ) );
	}

	/**
	 * Kinds of the site's closed days (ARNSMESU_Bookings_Catalog::CLOSING_KINDS).
	 *
	 * @return array<string,string> Kind => label.
	 */
	public static function closing_kinds() {
		return array(
			'off'         => __( 'Closed', 'arn-smart-site-utilities-for-elementor' ),
			'no_checkin'  => __( 'No check-in', 'arn-smart-site-utilities-for-elementor' ),
			'no_checkout' => __( 'No check-out', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * Label of a closing day's kind (the Opening hours tab's list too).
	 *
	 * @param string $kind Exception kind.
	 * @return string
	 */
	public static function closing_label( $kind ) {
		$kinds = self::closing_kinds();
		return isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : $kinds['off'];
	}

	/* Settings panel ------------------------------------------------------------------ */

	/**
	 * The site's check-in and check-out times, how visitors book stays and how long
	 * a request is held, in the module's panel (Smart Features → Appointments);
	 * ARNSMESU_Bookings_Admin::sanitize() keeps them valid.
	 *
	 * @param array $s Module settings.
	 * @return void
	 */
	public static function render_panel_fields( array $s ) {
		$times = array(
			'stay_checkin'  => __( 'Check-in from', 'arn-smart-site-utilities-for-elementor' ),
			'stay_checkout' => __( 'Check-out until', 'arn-smart-site-utilities-for-elementor' ),
		);
		?>
		<h3><?php esc_html_e( 'Stays and rentals', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<?php foreach ( $times as $key => $label ) : ?>
			<div class="arnsmesu-field">
				<label for="<?php echo esc_attr( 'arnsmesu-bk-' . str_replace( '_', '-', $key ) ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
				<input id="<?php echo esc_attr( 'arnsmesu-bk-' . str_replace( '_', '-', $key ) ); ?>" type="time" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( ARNSMESU_Bookings_Admin::TOOL, $key ) ); ?>" value="<?php echo esc_attr( (string) $s[ $key ] ); ?>">
			</div>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'For units without times of their own. The check-out time cannot be later than the check-in time, so one guest can leave and the next arrive on the same day.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
		ARNSMESU_Tool_UI::select(
			ARNSMESU_Bookings_Admin::TOOL,
			'stay_mode',
			__( 'How guests book stays and rentals', 'arn-smart-site-utilities-for-elementor' ),
			$s,
			array(
				'book'    => __( 'They book: confirmed at once, or paid in full first when online payments are on', 'arn-smart-site-utilities-for-elementor' ),
				'request' => __( 'They send a request: you accept or decline each one (not paid online)', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-bk-request-hold-hours"><strong><?php esc_html_e( 'Hours a request holds its dates for your answer', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
			<input id="arnsmesu-bk-request-hold-hours" type="number" min="1" max="168" step="1" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( ARNSMESU_Bookings_Admin::TOOL, 'request_hold_hours' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['request_hold_hours'] ); ?>" aria-describedby="arnsmesu-bk-request-hold-hours-help">
			<p class="description" id="arnsmesu-bk-request-hold-hours-help"><?php esc_html_e( 'When the time runs out, the request is closed the next time you open the Appointments screen and the dates are free again.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<p><a class="button" href="<?php echo esc_url( ARNSMESU_Bookings_Admin::url( array( 'tab' => self::TAB ) ) ); ?>"><?php esc_html_e( 'Manage units, prices and stays', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
		<?php
	}

	/* Tab ------------------------------------------------------------------------------- */

	/**
	 * The tab: the unit list, the site's closed days, or one unit's part or plan.
	 *
	 * @return void
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$asked = isset( $_GET['unit'] ) ? sanitize_key( wp_unslash( $_GET['unit'] ) ) : '';
		$part  = isset( $_GET['part'] ) ? sanitize_key( wp_unslash( $_GET['part'] ) ) : 'details';
		$plan  = isset( $_GET['plan'] ) ? sanitize_key( wp_unslash( $_GET['plan'] ) ) : '';
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		// phpcs:enable
		if ( 'closed' === $view ) {
			self::render_closed_days();
			return;
		}
		if ( 'new' === $asked ) {
			self::render_unit_form( array() );
			return;
		}
		$unit = '' !== $asked ? self::unit( (int) $asked ) : null;
		if ( null === $unit ) {
			self::render_units();
			return;
		}
		if ( '' !== $plan ) {
			$row = 'new' === $plan ? array() : self::plan_of( $unit, (int) $plan );
			if ( null !== $row ) {
				self::render_plan_form( $unit, $row );
				return;
			}
		}
		self::render_unit_head( $unit, $part );
		if ( 'plans' === $part ) {
			self::render_plans( $unit );
		} elseif ( 'prices' === $part ) {
			self::render_prices( $unit );
			self::render_price_check( $unit );
		} else {
			self::render_unit_form( $unit );
		}
	}

	/**
	 * The units with their plans, the requests waiting for an answer and the form for a stay staff enter.
	 *
	 * @return void
	 */
	private static function render_units() {
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only paging.
		$found   = self::units( $paged );
		$pages   = (int) ceil( $found['total'] / self::PER_PAGE );
		$plans   = self::plan_names();
		$waiting = self::waiting_requests();
		$module  = ARNSMESU_Bookings_Stay::module();
		if ( $waiting ) {
			echo '<div class="arnsmesu-notice arnsmesu-notice--warning" role="status"><p>';
			echo esc_html(
				sprintf(
					/* translators: %d: number of stay requests. */
					_n( '%d stay request waits for your answer.', '%d stay requests wait for your answer.', $waiting, 'arn-smart-site-utilities-for-elementor' ),
					$waiting
				)
			);
			echo ' <a href="' . esc_url(
				ARNSMESU_Bookings_Admin::url(
					array(
						'tab'    => 'appointments',
						'view'   => 'all',
						'status' => 'requested',
					)
				)
			) . '">' . esc_html__( 'Show the requests', 'arn-smart-site-utilities-for-elementor' ) . '</a></p></div>';
		}
		self::render_new_stay();
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php esc_html_e( 'Stays and rentals', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<div class="arnsmesu-bk-parts">
					<a class="button" href="<?php echo esc_url( self::url( array( 'view' => 'closed' ) ) ); ?>"><?php esc_html_e( 'Closed days', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					<a class="button button-primary" href="<?php echo esc_url( self::url( array( 'unit' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add unit', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				</div>
			</div>
			<p class="description">
				<?php
				if ( 'request' === ARNSMESU_Bookings_Stay::mode() ) {
					$mode = __( 'guests send requests you accept or decline', 'arn-smart-site-utilities-for-elementor' );
				} elseif ( ARNSMESU_Bookings_Payments::active() ) {
					$mode = __( 'guests book at once', 'arn-smart-site-utilities-for-elementor' );
				} else {
					// Without the sale service (WooCommerce) a booked stay is confirmed unpaid.
					$mode = __( 'guests book at once without paying online, since online payments need WooCommerce', 'arn-smart-site-utilities-for-elementor' );
				}
				/* translators: 1: check-in time, 2: check-out time, 3: how guests book. */
				echo esc_html( sprintf( __( 'Units without times of their own: check-in from %1$s, check-out until %2$s; %3$s (Smart Features → Appointments).', 'arn-smart-site-utilities-for-elementor' ), $module['stay_checkin'], $module['stay_checkout'], $mode ) );
				?>
			</p>
			<?php if ( ! $found['rows'] ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'No units yet. Add a room type, a rental unit, a vehicle or a boat, then the plan guests book it through.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<ul class="arnsmesu-bk-list">
					<?php foreach ( $found['rows'] as $unit ) : ?>
						<?php $names = isset( $plans[ (int) $unit['id'] ] ) ? $plans[ (int) $unit['id'] ] : array(); ?>
						<li class="arnsmesu-bk-row">
							<div class="arnsmesu-bk-row__what">
								<strong><?php echo esc_html( $unit['name'] ); ?></strong>
								<span>
									<?php
									/* translators: 1: kind of the unit, 2: number of identical units. */
									echo esc_html( sprintf( _n( '%1$s · %2$d unit', '%1$s · %2$d units', (int) $unit['quantity'], 'arn-smart-site-utilities-for-elementor' ), self::kind_label( $unit['kind'] ), (int) $unit['quantity'] ) );
									?>
								</span>
							</div>
							<div class="arnsmesu-bk-row__who">
								<span><?php echo esc_html( implode( ', ', $names ) ); ?></span>
							</div>
							<div class="arnsmesu-bk-row__state">
								<?php ARNSMESU_Bookings_Admin::status_badge( $unit['status'] ); ?>
								<?php if ( 'active' === $unit['status'] && ! $names ) : ?>
									<span class="arnsmesu-bk-badge arnsmesu-bk-badge--conflict"><?php esc_html_e( 'No plan: guests cannot book it', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<?php endif; ?>
							</div>
							<div class="arnsmesu-bk-row__actions">
								<a class="button" href="<?php echo esc_url( self::url( array( 'unit' => $unit['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'arn-smart-site-utilities-for-elementor' ); ?></a>
								<?php ARNSMESU_Bookings_Admin::action_button( 'delete_unit', array( 'id' => $unit['id'] ), __( 'Delete', 'arn-smart-site-utilities-for-elementor' ), '', __( 'Delete this unit with its plans\' links and prices? A unit with bookings is switched off instead.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php
				if ( $pages > 1 ) {
					echo '<nav class="arnsmesu-bk-pages" aria-label="' . esc_attr__( 'Pages', 'arn-smart-site-utilities-for-elementor' ) . '">';
					echo wp_kses_post(
						paginate_links(
							array(
								'base'    => add_query_arg( 'paged', '%#%' ),
								'format'  => '',
								'current' => $paged,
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
	 * The head of a unit's page: its name and the links to its parts.
	 *
	 * @param array  $unit Unit row.
	 * @param string $part Part shown.
	 * @return void
	 */
	private static function render_unit_head( array $unit, $part ) {
		$parts = array(
			'details' => __( 'Details', 'arn-smart-site-utilities-for-elementor' ),
			'plans'   => __( 'Plans', 'arn-smart-site-utilities-for-elementor' ),
			'prices'  => __( 'Prices', 'arn-smart-site-utilities-for-elementor' ),
		);
		$part  = isset( $parts[ $part ] ) ? $part : 'details';
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php echo esc_html( $unit['name'] ); ?></h2>
				<nav class="arnsmesu-bk-parts" aria-label="<?php esc_attr_e( 'Parts of the unit', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<?php foreach ( $parts as $key => $label ) : ?>
						<a class="<?php echo esc_attr( $key === $part ? 'button button-primary' : 'button' ); ?>" href="<?php echo esc_url( self::url( array( 'unit' => $unit['id'], 'part' => $key ) ) ); ?>"<?php echo $key === $part ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
					<a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Back to the list', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				</nav>
			</div>
		</section>
		<?php
	}

	/**
	 * The form of a unit and its stay settings.
	 *
	 * @param array $unit Saved row (empty for a new unit).
	 * @return void
	 */
	private static function render_unit_form( array $unit ) {
		$id     = isset( $unit['id'] ) ? (int) $unit['id'] : 0;
		$value  = static function ( $key, $default ) use ( $unit ) {
			return isset( $unit[ $key ] ) && null !== $unit[ $key ] ? $unit[ $key ] : $default;
		};
		$saved  = $id && $unit['settings'] ? json_decode( (string) $unit['settings'], true ) : array();
		$saved  = is_array( $saved ) ? $saved : array();
		$own    = static function ( $key ) use ( $saved ) {
			return isset( $saved[ $key ] ) && is_scalar( $saved[ $key ] ) ? (string) $saved[ $key ] : '';
		};
		$module = ARNSMESU_Bookings_Stay::module();
		$kinds  = array();
		foreach ( self::kinds() as $kind ) {
			$kinds[ $kind ] = self::kind_label( $kind );
		}
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<?php if ( ! $id ) : ?>
				<div class="arnsmesu-bk-card__head">
					<h2><?php esc_html_e( 'New unit', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Back to the list', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				</div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
				<?php ARNSMESU_Bookings_Admin::form_fields( 'save_unit', array( 'id' => $id ) ); ?>
				<?php self::input( 'unit', 'name', __( 'Name', 'arn-smart-site-utilities-for-elementor' ), $value( 'name', '' ), 'text', array( 'required' => true ) ); ?>
				<?php self::select( 'unit', 'kind', __( 'Kind', 'arn-smart-site-utilities-for-elementor' ), $kinds, $value( 'kind', 'unit' ) ); ?>
				<?php self::input( 'unit', 'quantity', __( 'Identical units (rooms of this type, cars of this model)', 'arn-smart-site-utilities-for-elementor' ), $value( 'quantity', 1 ), 'number', self::bounds( 1, 500 ) ); ?>
				<?php self::select( 'unit', 'post_id', __( 'Public page of the unit', 'arn-smart-site-utilities-for-elementor' ), self::pages( (int) $value( 'post_id', 0 ) ), (int) $value( 'post_id', 0 ) ); ?>
				<?php self::input( 'unit', 'sort', __( 'Order in lists (smaller first)', 'arn-smart-site-utilities-for-elementor' ), $value( 'sort', 0 ), 'number', self::bounds( -1000, 1000 ) ); ?>
				<?php self::select( 'unit', 'status', __( 'Status', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Admin::active_labels(), $value( 'status', 'active' ) ); ?>
				<fieldset class="arnsmesu-bk-grid__wide">
					<legend><?php esc_html_e( 'Check-in and check-out', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
					<?php self::input( 'unit', 'checkin', __( 'Check-in or pick-up from (empty: the site\'s)', 'arn-smart-site-utilities-for-elementor' ), $own( 'checkin' ), 'time', array( 'placeholder' => $module['stay_checkin'] ) ); ?>
					<?php self::input( 'unit', 'checkout', __( 'Check-out or return until (empty: the site\'s)', 'arn-smart-site-utilities-for-elementor' ), $own( 'checkout' ), 'time', array( 'placeholder' => $module['stay_checkout'] ) ); ?>
					<?php self::input( 'unit', 'buffer_days', __( 'Free days between two stays (cleaning)', 'arn-smart-site-utilities-for-elementor' ), $own( 'buffer_days' ), 'number', self::bounds( 0, 30, '0' ) ); ?>
					<?php self::input( 'unit', 'grace_minutes', __( 'Minutes a return may be late before another day counts (rentals by the day)', 'arn-smart-site-utilities-for-elementor' ), $own( 'grace_minutes' ), 'number', self::bounds( 0, 720, '60' ) ); ?>
				</fieldset>
				<fieldset class="arnsmesu-bk-grid__wide">
					<legend><?php esc_html_e( 'Guests (0 or empty: no limit)', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
					<?php self::input( 'unit', 'max_adults', __( 'Most adults', 'arn-smart-site-utilities-for-elementor' ), $own( 'max_adults' ), 'number', self::bounds( 0, 50, '0' ) ); ?>
					<?php self::input( 'unit', 'max_children', __( 'Most children', 'arn-smart-site-utilities-for-elementor' ), $own( 'max_children' ), 'number', self::bounds( 0, 50, '0' ) ); ?>
					<?php self::input( 'unit', 'max_guests', __( 'Most guests in all', 'arn-smart-site-utilities-for-elementor' ), $own( 'max_guests' ), 'number', self::bounds( 0, 100, '0' ) ); ?>
				</fieldset>
				<p class="arnsmesu-bk-grid__end"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save unit', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/**
	 * The plans of a unit.
	 *
	 * @param array $unit Unit row.
	 * @return void
	 */
	private static function render_plans( array $unit ) {
		$plans = self::plans_of( (int) $unit['id'] );
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php esc_html_e( 'Plans', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<a class="button button-primary" href="<?php echo esc_url( self::url( array( 'unit' => $unit['id'], 'plan' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add plan', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</div>
			<p class="description"><?php esc_html_e( 'Guests book the unit through a plan, such as "Flexible" or "Non-refundable". Each plan has its own booking rules; the unit\'s prices apply to each.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php if ( ! $plans ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'No plan yet: guests cannot book this unit.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<ul class="arnsmesu-bk-list">
					<?php foreach ( $plans as $plan ) : ?>
						<li class="arnsmesu-bk-row">
							<div class="arnsmesu-bk-row__what">
								<strong><?php echo esc_html( $plan['name'] ); ?></strong>
								<span><?php echo esc_html( self::plan_facts( $plan ) ); ?></span>
							</div>
							<div class="arnsmesu-bk-row__state">
								<?php ARNSMESU_Bookings_Admin::status_badge( $plan['status'] ); ?>
							</div>
							<div class="arnsmesu-bk-row__actions">
								<a class="button" href="<?php echo esc_url( self::url( array( 'unit' => $unit['id'], 'plan' => $plan['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'arn-smart-site-utilities-for-elementor' ); ?></a>
								<?php
								ARNSMESU_Bookings_Admin::action_button(
									'delete_plan',
									array(
										'id'   => $plan['id'],
										'unit' => $unit['id'],
									),
									__( 'Delete', 'arn-smart-site-utilities-for-elementor' ),
									'',
									__( 'Delete this plan? A plan with bookings is switched off instead.', 'arn-smart-site-utilities-for-elementor' )
								);
								?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The form of one plan of a unit.
	 *
	 * @param array $unit Unit row.
	 * @param array $plan Saved service row (empty for a new plan).
	 * @return void
	 */
	private static function render_plan_form( array $unit, array $plan ) {
		$id    = isset( $plan['id'] ) ? (int) $plan['id'] : 0;
		$value = static function ( $key, $default ) use ( $plan ) {
			return isset( $plan[ $key ] ) && null !== $plan[ $key ] ? $plan[ $key ] : $default;
		};
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2>
					<?php
					/* translators: %s: name of the unit. */
					echo esc_html( sprintf( $id ? __( 'Edit plan of %s', 'arn-smart-site-utilities-for-elementor' ) : __( 'New plan of %s', 'arn-smart-site-utilities-for-elementor' ), $unit['name'] ) );
					?>
				</h2>
				<a class="button" href="<?php echo esc_url( self::url( array( 'unit' => $unit['id'], 'part' => 'plans' ) ) ); ?>"><?php esc_html_e( 'Back to the plans', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
				<?php
				ARNSMESU_Bookings_Admin::form_fields(
					'save_plan',
					array(
						'id'   => $id,
						'unit' => $unit['id'],
					)
				);
				self::input( 'plan', 'name', __( 'Name', 'arn-smart-site-utilities-for-elementor' ), $value( 'name', '' ), 'text', array( 'required' => true ) );
				self::select( 'plan', 'booked_by', __( 'Booked by', 'arn-smart-site-utilities-for-elementor' ), self::booked_by( $unit ), $value( 'unit', 'night' ) );
				self::input( 'plan', 'price', __( 'Price of a night or day without a base price', 'arn-smart-site-utilities-for-elementor' ), $value( 'price', 0 ), 'number', self::bounds( 0, null ) );
				self::input( 'plan', 'min_notice', __( 'Book at least this many minutes before check-in or pick-up', 'arn-smart-site-utilities-for-elementor' ), $value( 'min_notice', 0 ), 'number', self::bounds( 0, 43200 ) );
				self::input( 'plan', 'max_ahead_days', __( 'Book at most this many days ahead (0: one year)', 'arn-smart-site-utilities-for-elementor' ), $value( 'max_ahead_days', 0 ), 'number', self::bounds( 0, 730 ) );
				self::input( 'plan', 'cancel_until', __( 'Guests can cancel until this many minutes before check-in', 'arn-smart-site-utilities-for-elementor' ), $value( 'cancel_until', 0 ), 'number', self::bounds( 0, 43200 ) );
				self::select(
					'plan',
					'visibility',
					__( 'Who can book', 'arn-smart-site-utilities-for-elementor' ),
					array(
						'public' => __( 'Everyone', 'arn-smart-site-utilities-for-elementor' ),
						'hidden' => __( 'Only staff (not on the site)', 'arn-smart-site-utilities-for-elementor' ),
					),
					'public' === $value( 'visibility', 'public' ) ? 'public' : 'hidden'
				);
				self::select( 'plan', 'status', __( 'Status', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Admin::active_labels(), $value( 'status', 'active' ) );
				?>
				<p class="description arnsmesu-bk-grid__wide"><?php esc_html_e( 'Whether guests book at once or send a request is one setting for the whole site (Smart Features → Appointments).', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<p class="arnsmesu-bk-grid__end"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save plan', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/**
	 * The unit's base and weekend price.
	 *
	 * @param array $unit Unit row.
	 * @return void
	 */
	private static function render_prices( array $unit ) {
		$prices  = ARNSMESU_Bookings_Rates::prices( (int) $unit['id'] );
		$weekend = array();
		foreach ( ARNSMESU_Bookings_Rates::weekend_days( self::price_unit( $unit ) ) as $day ) {
			$weekend[] = ARNSMESU_Bookings_Catalog::day_name( $day );
		}
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php esc_html_e( 'Prices', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
				<?php
				ARNSMESU_Bookings_Admin::form_fields( 'save_prices', array( 'unit' => $unit['id'] ) );
				self::input( 'prices', 'base', __( 'Price of a night or day (empty: the plan\'s price)', 'arn-smart-site-utilities-for-elementor' ), null === $prices['base'] ? '' : $prices['base'], 'number', self::bounds( 0, null ) );
				/* translators: %s: days of the week. */
				self::input( 'prices', 'weekend', sprintf( __( 'Weekend price: %s (empty: the price above)', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $weekend ) ), null === $prices['weekend'] ? '' : $prices['weekend'], 'number', self::bounds( 0, null ) );
				?>
				<p class="description arnsmesu-bk-grid__wide"><?php esc_html_e( 'For a night, the weekend is the day it starts on; for a rental day, the day itself. Bookings keep the price they were made with.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<p class="arnsmesu-bk-grid__end"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save prices', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/**
	 * A price check of chosen dates: the breakdown, the units free and the rules a
	 * visitor would meet (a read-only form on the same screen).
	 *
	 * @param array $unit Unit row.
	 * @return void
	 */
	private static function render_price_check( array $unit ) {
		$plans = self::plans_of( (int) $unit['id'] );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- A read-only price check.
		$asked = array(
			'plan'     => isset( $_GET['check_plan'] ) ? absint( $_GET['check_plan'] ) : 0,
			'from'     => isset( $_GET['check_from'] ) ? sanitize_text_field( wp_unslash( $_GET['check_from'] ) ) : '',
			'to'       => isset( $_GET['check_to'] ) ? sanitize_text_field( wp_unslash( $_GET['check_to'] ) ) : '',
			'pickup'   => isset( $_GET['check_pickup'] ) ? sanitize_text_field( wp_unslash( $_GET['check_pickup'] ) ) : '',
			'return'   => isset( $_GET['check_return'] ) ? sanitize_text_field( wp_unslash( $_GET['check_return'] ) ) : '',
			'adults'   => isset( $_GET['check_adults'] ) ? max( 1, absint( $_GET['check_adults'] ) ) : 2,
			'children' => isset( $_GET['check_children'] ) ? absint( $_GET['check_children'] ) : 0,
		);
		// phpcs:enable
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php esc_html_e( 'Price check', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			</div>
			<?php if ( ! $plans ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'Add a plan first.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="arnsmesu-bk-grid">
					<input type="hidden" name="page" value="<?php echo esc_attr( ARNSMESU_Bookings_Admin::PAGE ); ?>">
					<input type="hidden" name="tab" value="<?php echo esc_attr( self::TAB ); ?>">
					<input type="hidden" name="unit" value="<?php echo esc_attr( $unit['id'] ); ?>">
					<input type="hidden" name="part" value="prices">
					<?php
					self::select( 'check', 'check_plan', __( 'Plan', 'arn-smart-site-utilities-for-elementor' ), wp_list_pluck( $plans, 'name', 'id' ), $asked['plan'] );
					self::input( 'check', 'check_from', __( 'Check-in or pick-up day', 'arn-smart-site-utilities-for-elementor' ), $asked['from'], 'date', array( 'required' => true ) );
					self::input( 'check', 'check_to', __( 'Check-out or return day', 'arn-smart-site-utilities-for-elementor' ), $asked['to'], 'date', array( 'required' => true ) );
					self::input( 'check', 'check_pickup', __( 'Pick-up time (rentals by the day)', 'arn-smart-site-utilities-for-elementor' ), $asked['pickup'], 'time' );
					self::input( 'check', 'check_return', __( 'Return time (rentals by the day)', 'arn-smart-site-utilities-for-elementor' ), $asked['return'], 'time' );
					self::input( 'check', 'check_adults', __( 'Adults', 'arn-smart-site-utilities-for-elementor' ), $asked['adults'], 'number', self::bounds( 1, 100 ) );
					self::input( 'check', 'check_children', __( 'Children', 'arn-smart-site-utilities-for-elementor' ), $asked['children'], 'number', self::bounds( 0, 100 ) );
					?>
					<p class="arnsmesu-bk-grid__end"><button type="submit" class="button"><?php esc_html_e( 'Check the price', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</form>
				<?php
				if ( $asked['plan'] && '' !== $asked['from'] ) {
					self::render_check_result( $unit, $asked );
				}
				?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The answer of a price check.
	 *
	 * @param array $unit  Unit row.
	 * @param array $asked plan, from, to, pickup, return, adults, children.
	 * @return void
	 */
	private static function render_check_result( array $unit, array $asked ) {
		$plan = self::plan_of( $unit, $asked['plan'] );
		if ( null === $plan ) {
			echo '<div class="arnsmesu-notice arnsmesu-notice--warning" role="status"><p>' . esc_html__( 'Choose a plan of this unit.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
			return;
		}
		$quote = ARNSMESU_Bookings_Stay::quote(
			array_merge(
				self::dates( $plan, $asked ),
				array(
					'service_id'  => (int) $plan['id'],
					'resource_id' => (int) $unit['id'],
					'adults'      => $asked['adults'],
					'children'    => $asked['children'],
					'source'      => 'admin',
				)
			)
		);
		if ( is_wp_error( $quote ) ) {
			echo '<div class="arnsmesu-notice arnsmesu-notice--warning" role="status"><p>' . esc_html( $quote->get_error_message() ) . '</p></div>';
			return;
		}
		// What a visitor would meet on these dates: the dates' rules and the guests.
		$visitor = array();
		$dates   = ARNSMESU_Bookings_Stay_Availability::check( $plan, $unit, $quote['range'] );
		if ( true !== $dates ) {
			$visitor[] = $dates->get_error_message();
		}
		$guests = ARNSMESU_Bookings_Stay::check_guests( $unit, $asked['adults'], $asked['children'] );
		if ( true !== $guests ) {
			$visitor[] = $guests->get_error_message();
		}
		?>
		<div class="arnsmesu-bk-check-result" role="status">
			<?php if ( '' !== $quote['code'] ) : ?>
				<div class="arnsmesu-notice arnsmesu-notice--warning"><p><?php echo esc_html( $quote['message'] ); ?></p></div>
			<?php else : ?>
				<p>
					<?php
					/* translators: 1: units free, 2: identical units. */
					echo esc_html( sprintf( __( 'Free on these dates: %1$d of %2$d.', 'arn-smart-site-utilities-for-elementor' ), (int) $quote['free'], (int) $unit['quantity'] ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( $visitor ) : ?>
				<div class="arnsmesu-notice arnsmesu-notice--warning">
					<p><?php esc_html_e( 'Guests cannot book these dates online; staff can:', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<ul class="arnsmesu-bk-facts">
						<?php foreach ( $visitor as $message ) : ?>
							<li><?php echo esc_html( $message ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<table class="arnsmesu-bk-price">
				<tbody>
					<?php foreach ( self::breakdown( $quote['price'] ) as $line ) : ?>
						<tr>
							<td><?php echo esc_html( $line['label'] ); ?></td>
							<td><?php echo esc_html( $line['amount'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot>
					<tr>
						<th scope="row"><?php esc_html_e( 'Total', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<td><?php echo esc_html( ARNSMESU_Bookings_Stay_Rest::money( (float) $quote['price']['total'] ) ); ?></td>
					</tr>
				</tfoot>
			</table>
		</div>
		<?php
	}

	/**
	 * The site's closed days and its days without check-in or check-out (this
	 * plugin keeps one calendar: they apply to every unit, and a closed day to
	 * appointments too).
	 *
	 * @return void
	 */
	private static function render_closed_days() {
		$rows = ARNSMESU_Bookings_Catalog::closing_days();
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php esc_html_e( 'Closed days', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Back to the list', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</div>
			<p class="description"><?php esc_html_e( 'A closed day takes no stay over its night, and no appointment. On a day without check-in a stay cannot start, on a day without check-out it cannot end; stays across it are fine. These days are the site\'s, for every unit.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php if ( ! $rows ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'Nothing planned.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<ul class="arnsmesu-bk-list">
					<?php foreach ( $rows as $row ) : ?>
						<li class="arnsmesu-bk-row">
							<div class="arnsmesu-bk-row__when">
								<strong><?php echo esc_html( $row['date_from'] === $row['date_to'] ? $row['date_from'] : $row['date_from'] . ' – ' . $row['date_to'] ); ?></strong>
								<span><?php echo esc_html( null === $row['start_local'] ? __( 'Whole day', 'arn-smart-site-utilities-for-elementor' ) : substr( $row['start_local'], 0, 5 ) . '–' . substr( (string) $row['end_local'], 0, 5 ) ); ?></span>
							</div>
							<div class="arnsmesu-bk-row__what">
								<strong><?php echo esc_html( self::closing_label( $row['kind'] ) ); ?></strong>
								<span><?php echo esc_html( (string) $row['label'] ); ?></span>
							</div>
							<div class="arnsmesu-bk-row__actions">
								<?php ARNSMESU_Bookings_Admin::action_button( 'delete_stay_closing', array( 'id' => $row['id'] ), __( 'Delete', 'arn-smart-site-utilities-for-elementor' ) ); ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
				<?php
				ARNSMESU_Bookings_Admin::form_fields( 'add_stay_closing' );
				self::input( 'off', 'date_from', __( 'First day', 'arn-smart-site-utilities-for-elementor' ), '', 'date', array( 'required' => true ) );
				self::input( 'off', 'date_to', __( 'Last day', 'arn-smart-site-utilities-for-elementor' ), '', 'date' );
				self::select( 'off', 'kind', __( 'Kind', 'arn-smart-site-utilities-for-elementor' ), self::closing_kinds(), 'off' );
				self::input( 'off', 'label', __( 'Note (staff only)', 'arn-smart-site-utilities-for-elementor' ), '' );
				?>
				<p class="arnsmesu-bk-grid__end"><button type="submit" class="button"><?php esc_html_e( 'Add', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/**
	 * The form for a stay or rental staff enter themselves (a phone call, a channel's booking).
	 *
	 * @return void
	 */
	private static function render_new_stay() {
		$choices = self::bookable();
		?>
		<details class="arnsmesu-panel arnsmesu-bk-card arnsmesu-bk-new">
			<summary><?php esc_html_e( 'Add a stay or rental', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
			<?php if ( ! $choices ) : ?>
				<p><?php esc_html_e( 'Add a unit and its plan first.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
					<?php
					ARNSMESU_Bookings_Admin::form_fields( 'book_stay' );
					self::select( 'stay', 'stay', __( 'Unit and plan', 'arn-smart-site-utilities-for-elementor' ), $choices, '', array( 'required' => true ) );
					self::input( 'stay', 'date_from', __( 'Check-in or pick-up day', 'arn-smart-site-utilities-for-elementor' ), '', 'date', array( 'required' => true ) );
					self::input( 'stay', 'date_to', __( 'Check-out or return day', 'arn-smart-site-utilities-for-elementor' ), '', 'date', array( 'required' => true ) );
					self::input( 'stay', 'time_from', __( 'Pick-up time (rentals by the day)', 'arn-smart-site-utilities-for-elementor' ), '', 'time' );
					self::input( 'stay', 'time_to', __( 'Return time (rentals by the day)', 'arn-smart-site-utilities-for-elementor' ), '', 'time' );
					self::input( 'stay', 'adults', __( 'Adults', 'arn-smart-site-utilities-for-elementor' ), 2, 'number', self::bounds( 1, 100 ) );
					self::input( 'stay', 'children', __( 'Children', 'arn-smart-site-utilities-for-elementor' ), 0, 'number', self::bounds( 0, 100 ) );
					self::input( 'stay', 'first_name', __( 'First name', 'arn-smart-site-utilities-for-elementor' ), '', 'text', array( 'required' => true ) );
					self::input( 'stay', 'last_name', __( 'Last name', 'arn-smart-site-utilities-for-elementor' ), '' );
					self::input( 'stay', 'email', __( 'E-mail', 'arn-smart-site-utilities-for-elementor' ), '', 'email', array( 'required' => true ) );
					self::input( 'stay', 'phone', __( 'Phone', 'arn-smart-site-utilities-for-elementor' ), '', 'tel' );
					self::input( 'stay', 'unit_label', __( 'Room or unit number (optional)', 'arn-smart-site-utilities-for-elementor' ), '', 'text', array( 'maxlength' => 64 ) );
					self::select( 'stay', 'channel', __( 'Booked through', 'arn-smart-site-utilities-for-elementor' ), self::channels(), 'direct' );
					self::input( 'stay', 'external_ref', __( 'Booking number there (optional)', 'arn-smart-site-utilities-for-elementor' ), '', 'text', array( 'maxlength' => 64 ) );
					?>
					<label class="arnsmesu-bk-check">
						<input type="checkbox" name="notify" value="1" checked>
						<span><?php esc_html_e( 'E-mail the confirmation to the guest', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					</label>
					<p class="description arnsmesu-bk-grid__wide"><?php esc_html_e( 'Staff book past the online rules (closed days, guests); a unit that is taken on these dates is still refused.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<p class="arnsmesu-bk-grid__end"><button type="submit" class="button button-primary"><?php esc_html_e( 'Add stay', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</form>
			<?php endif; ?>
		</details>
		<?php
	}

	/* Appointment list --------------------------------------------------------------- */

	/**
	 * The stay of a row of the appointment list (ARNSMESU_Bookings_Admin::appointments()).
	 *
	 * @param array $row List row with service_unit.
	 * @return array|null ARNSMESU_Bookings_Stay::summary(); null for an appointment.
	 */
	public static function row_stay( array $row ) {
		if ( ! isset( $row['service_unit'] ) || ! in_array( (string) $row['service_unit'], ARNSMESU_Bookings_Stay::UNITS, true ) ) {
			return null;
		}
		return ARNSMESU_Bookings_Stay::summary( (int) $row['attendee_id'] );
	}

	/**
	 * A stay's or a trip's row in the appointment list: check-in and check-out with
	 * the nights or days, the unit and plan with the guests, the room and the total
	 * (a trip: ARNSMESU_Bookings_Routes_Admin::render_trip_cells()), the guest, the
	 * status (a request with its hold) and the actions (Accept and Decline a request,
	 * confirm a waiting booking, cancel).
	 *
	 * @param array $row  Row from ARNSMESU_Bookings_Admin::appointments().
	 * @param array $stay row_stay(), or ARNSMESU_Bookings_Transfer::summary() for a trip.
	 * @return void
	 */
	public static function render_row( array $row, array $stay ) {
		$request  = 'pending' === $row['status'] && 1 === (int) $row['request'] && 'cancelled' !== $row['attendee_status'];
		$status   = 'cancelled' === $row['attendee_status'] ? 'cancelled' : ( $request ? 'requested' : $row['status'] );
		$statuses = ARNSMESU_Bookings_Admin::statuses();
		$client   = trim( $row['first_name'] . ' ' . $row['last_name'] );
		$future   = strtotime( $row['start_utc'] . ' UTC' ) > time();
		$trip     = ARNSMESU_Bookings_Transfer::UNIT === $stay['unit'];
		if ( $trip ) {
			ARNSMESU_Bookings_Routes_Admin::render_trip_cells( $stay );
		} else {
			self::render_cells( $stay );
		}
		?>
		<div class="arnsmesu-bk-row__who">
			<strong><?php echo esc_html( '' !== $client ? $client : __( 'No name', 'arn-smart-site-utilities-for-elementor' ) ); ?></strong>
			<span><?php echo esc_html( (string) $row['email'] ); ?></span>
		</div>
		<div class="arnsmesu-bk-row__state">
			<span class="arnsmesu-bk-badge arnsmesu-bk-badge--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status ); ?></span>
			<?php if ( (int) $row['conflict'] ) : ?>
				<span class="arnsmesu-bk-badge arnsmesu-bk-badge--conflict"><?php esc_html_e( 'Double booked: move one', 'arn-smart-site-utilities-for-elementor' ); ?></span>
			<?php endif; ?>
			<?php if ( $request && null !== $row['hold_until_utc'] ) : ?>
				<span>
					<?php
					/* translators: %s: date and time until which requested dates are held. */
					echo esc_html( sprintf( __( 'Held until %s', 'arn-smart-site-utilities-for-elementor' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $row['hold_until_utc'] . ' UTC' ) ) ) );
					?>
				</span>
			<?php endif; ?>
		</div>
		<div class="arnsmesu-bk-row__actions">
			<?php
			if ( $request ) {
				if ( $trip && $stay['group'] ) {
					// A group's transfer request is accepted with the office's price.
					ARNSMESU_Bookings_Routes_Admin::render_accept( (int) $row['booking_id'] );
				} else {
					ARNSMESU_Bookings_Admin::action_button( 'accept', array( 'booking' => $row['booking_id'] ), __( 'Accept', 'arn-smart-site-utilities-for-elementor' ), 'button-primary' );
				}
				self::decline_form( (int) $row['booking_id'] );
			} elseif ( 'pending' === $row['status'] && 'cancelled' !== $row['attendee_status'] ) {
				ARNSMESU_Bookings_Admin::action_button( 'confirm', array( 'booking' => $row['booking_id'] ), __( 'Confirm', 'arn-smart-site-utilities-for-elementor' ), 'button-primary' );
			}
			if ( $future && ! $request && 'cancelled' !== $status ) {
				ARNSMESU_Bookings_Admin::action_button( 'cancel', array( 'attendee' => $row['attendee_id'] ), __( 'Cancel', 'arn-smart-site-utilities-for-elementor' ), '', $trip ? __( 'Cancel this transfer? The guest gets an e-mail.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Cancel this stay? The guest gets an e-mail.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The when and what cells of a stay: check-in and check-out with the nights or
	 * days, the unit and plan with the guests, the room and the total.
	 *
	 * @param array $stay row_stay().
	 * @return void
	 */
	private static function render_cells( array $stay ) {
		$what  = '' !== $stay['resource'] && $stay['resource'] !== $stay['service'] ? $stay['resource'] . ' – ' . $stay['service'] : $stay['service'];
		$facts = array( self::guests( $stay['adults'], $stay['children'] ), $stay['unit_label'], ARNSMESU_Bookings_Stay_Rest::money( $stay['total'] ) );
		?>
		<div class="arnsmesu-bk-row__when">
			<strong><?php echo esc_html( ARNSMESU_Bookings_Admin::local_label( $stay['checkin'] ) . ' – ' . ARNSMESU_Bookings_Admin::local_label( $stay['checkout'] ) ); ?></strong>
			<span><?php echo esc_html( ARNSMESU_Bookings_Stay_Rest::length( $stay['unit'], $stay['count'] ) . ' · ' . substr( $stay['checkin'], 11, 5 ) . '–' . substr( $stay['checkout'], 11, 5 ) ); ?></span>
		</div>
		<div class="arnsmesu-bk-row__what">
			<strong><?php echo esc_html( $what ); ?></strong>
			<span><?php echo esc_html( implode( ' · ', array_filter( $facts, 'strlen' ) ) ); ?></span>
		</div>
		<?php
	}

	/**
	 * The form that declines a request, with an optional message for the guest.
	 *
	 * @param int $booking_id Booking.
	 * @return void
	 */
	private static function decline_form( $booking_id ) {
		$field = 'arnsmesu-bk-reason-' . (int) $booking_id;
		?>
		<details class="arnsmesu-bk-decline">
			<summary class="button"><?php esc_html_e( 'Decline', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php ARNSMESU_Bookings_Admin::form_fields( 'decline', array( 'booking' => (int) $booking_id ) ); ?>
				<label for="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Message to the guest (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<textarea id="<?php echo esc_attr( $field ); ?>" name="reason" rows="3" maxlength="500"></textarea>
				<button type="submit" class="button"><?php esc_html_e( 'Decline the request', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</form>
		</details>
		<?php
	}

	/* Changes --------------------------------------------------------------------------- */

	/**
	 * Does one change of the tab or of a stay's row (the screen's admin-post handler
	 * checked the capability and the nonce).
	 *
	 * @param string $do   One of ACTIONS.
	 * @param array  $post Submitted fields, unslashed.
	 * @return array message (string or WP_Error) and back (query arguments).
	 */
	public static function apply( $do, array $post ) {
		$id      = isset( $post['id'] ) ? absint( $post['id'] ) : 0;
		$unit    = self::unit( isset( $post['unit'] ) ? absint( $post['unit'] ) : 0 );
		$gone    = new WP_Error( 'arnsmesu_bk_missing', __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
		$context = array(
			'source' => 'admin',
			'notify' => true,
		);
		switch ( $do ) {
			case 'save_unit':
				return self::save_unit( $post, $id );
			case 'delete_unit':
				$state = null !== self::unit( $id ) ? ARNSMESU_Bookings_Catalog::delete_unit( $id ) : 'missing';
				if ( 'missing' === $state ) {
					return self::back( $gone );
				}
				return self::back( 'inactive' === $state ? __( 'It has bookings, so it was switched off instead of deleted.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Deleted.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'save_plan':
				if ( null === $unit ) {
					return self::back( $gone );
				}
				$saved = self::save_plan( $post, $unit, $id );
				if ( is_wp_error( $saved ) ) {
					return self::back( $saved, $unit, array( 'plan' => $id ? $id : 'new' ) );
				}
				return self::back( __( 'Plan saved.', 'arn-smart-site-utilities-for-elementor' ), $unit, array( 'part' => 'plans' ) );
			case 'delete_plan':
				if ( null === $unit || null === self::plan_of( $unit, $id ) ) {
					return self::back( $gone, $unit, array( 'part' => 'plans' ) );
				}
				$state = ARNSMESU_Bookings_Catalog::delete_service( $id );
				return self::back( 'inactive' === $state ? __( 'It has bookings, so it was switched off instead of deleted.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Deleted.', 'arn-smart-site-utilities-for-elementor' ), $unit, array( 'part' => 'plans' ) );
			case 'save_prices':
				if ( null === $unit ) {
					return self::back( $gone );
				}
				$saved = ARNSMESU_Bookings_Rates::save_prices( (int) $unit['id'], isset( $post['base'] ) ? $post['base'] : '', isset( $post['weekend'] ) ? $post['weekend'] : '', self::price_unit( $unit ) );
				return self::back( is_wp_error( $saved ) ? $saved : __( 'Prices saved.', 'arn-smart-site-utilities-for-elementor' ), $unit, array( 'part' => 'prices' ) );
			case 'add_stay_closing':
				$added = ARNSMESU_Bookings_Catalog::add_closing(
					wp_slash(
						array(
							'date_from' => isset( $post['date_from'] ) ? $post['date_from'] : '',
							'date_to'   => isset( $post['date_to'] ) ? $post['date_to'] : '',
							'kind'      => isset( $post['kind'] ) ? $post['kind'] : 'off',
							'label'     => isset( $post['label'] ) ? $post['label'] : '',
						)
					)
				);
				if ( ! is_wp_error( $added ) ) {
					// Class sessions on a day closed now stop at once, as on the Opening hours tab.
					ARNSMESU_Bookings_Classes::generate();
				}
				return self::back( is_wp_error( $added ) ? $added : __( 'Added.', 'arn-smart-site-utilities-for-elementor' ), null, array(), 'closed' );
			case 'delete_stay_closing':
				ARNSMESU_Bookings_Catalog::delete_closing( $id );
				// A reopened day gets its class sessions back at once.
				ARNSMESU_Bookings_Classes::generate();
				return self::back( __( 'Deleted.', 'arn-smart-site-utilities-for-elementor' ), null, array(), 'closed' );
			case 'book_stay':
				return self::back( self::book( $post ) );
			case 'accept':
				$done = ARNSMESU_Bookings_Engine::accept( isset( $post['booking'] ) ? absint( $post['booking'] ) : 0, $context );
				return array(
					'message' => is_wp_error( $done ) ? $done : __( 'Request accepted: the stay is confirmed.', 'arn-smart-site-utilities-for-elementor' ),
					'back'    => array( 'tab' => 'appointments' ),
				);
			case 'decline':
				$done = ARNSMESU_Bookings_Engine::decline( isset( $post['booking'] ) ? absint( $post['booking'] ) : 0, isset( $post['reason'] ) && is_string( $post['reason'] ) ? $post['reason'] : '', $context );
				return array(
					'message' => is_wp_error( $done ) ? $done : __( 'Request declined: the dates are free again.', 'arn-smart-site-utilities-for-elementor' ),
					'back'    => array( 'tab' => 'appointments' ),
				);
		}
		return self::back( new WP_Error( 'arnsmesu_bk_unknown', __( 'Unknown action.', 'arn-smart-site-utilities-for-elementor' ) ) );
	}

	/**
	 * Saves a unit and its stay settings; a new unit goes on to its plans.
	 *
	 * @param array $post Submitted fields, unslashed.
	 * @param int   $id   Unit to change, 0 for a new one.
	 * @return array message and back.
	 */
	private static function save_unit( array $post, $id ) {
		$saved = ARNSMESU_Bookings_Catalog::save_unit( wp_slash( $post ), $id );
		if ( is_wp_error( $saved ) ) {
			return array(
				'message' => $saved,
				'back'    => array(
					'tab'  => self::TAB,
					'unit' => $id ? $id : 'new',
				),
			);
		}
		$settings = array();
		foreach ( array_keys( ARNSMESU_Bookings_Stay::DEFAULTS ) as $key ) {
			if ( isset( $post[ $key ] ) && is_scalar( $post[ $key ] ) ) {
				// An empty number goes back to "no limit" (0) or the default, as an empty time goes back to the site's.
				$settings[ $key ] = '' === trim( (string) $post[ $key ] ) && ! in_array( $key, array( 'checkin', 'checkout' ), true ) ? ARNSMESU_Bookings_Stay::DEFAULTS[ $key ] : $post[ $key ];
			}
		}
		$stay = ARNSMESU_Bookings_Stay::save_settings( $saved, $settings );
		$unit = ARNSMESU_Bookings_Catalog::resource( $saved );
		if ( is_wp_error( $stay ) ) {
			return self::back( $stay, $unit );
		}
		if ( ! $id ) {
			return self::back( __( 'Unit saved. Add the plan guests book it through.', 'arn-smart-site-utilities-for-elementor' ), $unit, array( 'part' => 'plans' ) );
		}
		return self::back( __( 'Unit saved.', 'arn-smart-site-utilities-for-elementor' ), $unit );
	}

	/**
	 * Saves a plan of a unit (a service of unit night or day linked to it).
	 *
	 * @param array $post Submitted fields, unslashed.
	 * @param array $unit Unit row.
	 * @param int   $id   Plan to change, 0 for a new one.
	 * @return int|WP_Error Service ID.
	 */
	private static function save_plan( array $post, array $unit, $id ) {
		$plan = $id ? self::plan_of( $unit, $id ) : null;
		if ( $id && null === $plan ) {
			return new WP_Error( 'arnsmesu_bk_missing', __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$units   = self::booked_by_units( $unit );
		$current = null !== $plan && in_array( $plan['unit'], $units, true ) ? $plan['unit'] : $units[0];
		// The form's "unit" is the unit whose page it is; the plan's own unit (night or day) comes as booked_by.
		$fields = array_merge(
			$post,
			array(
				'unit'        => isset( $post['booked_by'] ) && in_array( $post['booked_by'], $units, true ) ? $post['booked_by'] : $current,
				'resource_id' => (int) $unit['id'],
			)
		);
		return ARNSMESU_Bookings_Catalog::save_plan( wp_slash( $fields ), $id );
	}

	/**
	 * A stay staff enter: ARNSMESU_Bookings_Stay::book() as staff (no hold, no
	 * request, past the visitor's rules; the unit is still never booked twice).
	 *
	 * @param array $post Submitted fields, unslashed.
	 * @return string|WP_Error Message.
	 */
	private static function book( array $post ) {
		$pair = isset( $post['stay'] ) && is_string( $post['stay'] ) ? array_map( 'absint', explode( ':', $post['stay'] . ':' ) ) : array( 0, 0 );
		$unit = self::unit( $pair[0] );
		$plan = null !== $unit ? self::plan_of( $unit, $pair[1] ) : null;
		if ( null === $plan ) {
			return new WP_Error( 'arnsmesu_bk_book', __( 'Choose a unit and its plan.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$first = isset( $post['first_name'] ) && is_scalar( $post['first_name'] ) ? sanitize_text_field( (string) $post['first_name'] ) : '';
		if ( '' === $first ) {
			return new WP_Error( 'arnsmesu_bk_book', __( 'Enter the guest\'s first name.', 'arn-smart-site-utilities-for-elementor' ) );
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
		$asked   = array(
			'from'   => isset( $post['date_from'] ) && is_scalar( $post['date_from'] ) ? (string) $post['date_from'] : '',
			'to'     => isset( $post['date_to'] ) && is_scalar( $post['date_to'] ) ? (string) $post['date_to'] : '',
			'pickup' => isset( $post['time_from'] ) && is_scalar( $post['time_from'] ) ? (string) $post['time_from'] : '',
			'return' => isset( $post['time_to'] ) && is_scalar( $post['time_to'] ) ? (string) $post['time_to'] : '',
		);
		$channel = isset( $post['channel'] ) && in_array( $post['channel'], ARNSMESU_Bookings_Engine::CHANNELS, true ) ? $post['channel'] : 'direct';
		$made    = ARNSMESU_Bookings_Stay::book(
			array_merge(
				self::dates( $plan, $asked ),
				array(
					'service_id'   => (int) $plan['id'],
					'resource_id'  => (int) $unit['id'],
					'adults'       => isset( $post['adults'] ) ? $post['adults'] : 1,
					'children'     => isset( $post['children'] ) ? $post['children'] : 0,
					'client_id'    => (int) $client,
					'unit_label'   => isset( $post['unit_label'] ) && is_scalar( $post['unit_label'] ) ? mb_substr( sanitize_text_field( (string) $post['unit_label'] ), 0, 64 ) : '',
					'channel'      => $channel,
					'external_ref' => isset( $post['external_ref'] ) && is_scalar( $post['external_ref'] ) ? mb_substr( sanitize_text_field( (string) $post['external_ref'] ), 0, 64 ) : '',
				)
			),
			$context
		);
		return is_wp_error( $made ) ? $made : __( 'Stay added.', 'arn-smart-site-utilities-for-elementor' );
	}

	/* Reading ---------------------------------------------------------------------------- */

	/**
	 * One unit of the tab.
	 *
	 * @param int $id Resource ID.
	 * @return array|null Null when it is not a unit.
	 */
	private static function unit( $id ) {
		$unit = $id ? ARNSMESU_Bookings_Catalog::resource( $id ) : null;
		return null !== $unit && in_array( (string) $unit['kind'], self::kinds(), true ) ? $unit : null;
	}

	/**
	 * A page of the units, active first, then by order and name.
	 *
	 * @param int $paged Page (from 1).
	 * @return array rows (resource rows) and total.
	 */
	private static function units( $paged ) {
		global $wpdb;
		$kinds = self::kinds();
		if ( ! $kinds ) {
			return array(
				'rows'  => array(),
				'total' => 0,
			);
		}
		$marks = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		$table = ARNSMESU_Bookings_Schema::table( 'resources' );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE kind IN ( {$marks} )", array_merge( array( $table ), $kinds ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; placeholders only.
		$rows  = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$wpdb->prepare(
				"SELECT * FROM %i WHERE kind IN ( {$marks} ) ORDER BY status = 'active' DESC, sort ASC, name ASC, id ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge( array( $table ), $kinds, array( self::PER_PAGE, ( max( 1, (int) $paged ) - 1 ) * self::PER_PAGE ) )
			),
			ARRAY_A
		);
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * Stay requests that wait for staff's answer.
	 *
	 * @return int
	 */
	public static function waiting_requests() {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( ARNSMESU_Bookings_Stay::UNITS ), '%s' ) );
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables; the count must be fresh.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i b INNER JOIN %i s ON s.id = b.service_id WHERE b.status = %s AND b.request = 1 AND s.unit IN ( {$marks} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge( array( ARNSMESU_Bookings_Schema::table( 'bookings' ), ARNSMESU_Bookings_Schema::table( 'services' ), 'pending' ), ARNSMESU_Bookings_Stay::UNITS )
			)
		);
	}

	/**
	 * Every plan of a unit (active and switched off).
	 *
	 * @param int $unit_id Unit.
	 * @return array[] Service rows in their order.
	 */
	private static function plans_of( $unit_id ) {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( ARNSMESU_Bookings_Stay::UNITS ), '%s' ) );
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				"SELECT s.* FROM %i s INNER JOIN %i l ON l.service_id = s.id WHERE l.resource_id = %d AND s.unit IN ( {$marks} )
				ORDER BY s.status = 'active' DESC, s.sort ASC, s.name ASC, s.id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge( array( ARNSMESU_Bookings_Schema::table( 'services' ), ARNSMESU_Bookings_Schema::table( 'resource_services' ), (int) $unit_id ), ARNSMESU_Bookings_Stay::UNITS )
			),
			ARRAY_A
		);
	}

	/**
	 * One plan of a unit.
	 *
	 * @param array $unit    Unit row.
	 * @param int   $plan_id Service.
	 * @return array|null
	 */
	private static function plan_of( array $unit, $plan_id ) {
		foreach ( self::plans_of( (int) $unit['id'] ) as $plan ) {
			if ( (int) $plan['id'] === (int) $plan_id ) {
				return $plan;
			}
		}
		return null;
	}

	/**
	 * Names of the active plans of every unit, in one query.
	 *
	 * @return array<int,string[]> Unit ID => plan names.
	 */
	private static function plan_names() {
		global $wpdb;
		$marks = implode( ',', array_fill( 0, count( ARNSMESU_Bookings_Stay::UNITS ), '%s' ) );
		$rows  = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				"SELECT l.resource_id, s.name FROM %i l INNER JOIN %i s ON s.id = l.service_id WHERE s.status = %s AND s.unit IN ( {$marks} ) ORDER BY s.sort ASC, s.name ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge( array( ARNSMESU_Bookings_Schema::table( 'resource_services' ), ARNSMESU_Bookings_Schema::table( 'services' ), 'active' ), ARNSMESU_Bookings_Stay::UNITS )
			),
			ARRAY_A
		);
		$names = array();
		foreach ( $rows as $row ) {
			$names[ (int) $row['resource_id'] ][] = (string) $row['name'];
		}
		return $names;
	}

	/**
	 * The choices of the staff's stay form: active plans grouped by active unit, in one query.
	 *
	 * @return array<string,array<string,string>> Unit name => "unit:plan" => plan name.
	 */
	private static function bookable() {
		global $wpdb;
		$kinds = self::kinds();
		if ( ! $kinds ) {
			return array();
		}
		$k_marks = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		$u_marks = implode( ',', array_fill( 0, count( ARNSMESU_Bookings_Stay::UNITS ), '%s' ) );
		$rows    = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables.
			$wpdb->prepare(
				"SELECT r.id AS unit_id, r.name AS unit_name, s.id AS plan_id, s.name AS plan_name FROM %i r
				INNER JOIN %i l ON l.resource_id = r.id INNER JOIN %i s ON s.id = l.service_id
				WHERE r.status = %s AND r.kind IN ( {$k_marks} ) AND s.status = %s AND s.unit IN ( {$u_marks} )
				ORDER BY r.sort ASC, r.name ASC, r.id ASC, s.sort ASC, s.name ASC, s.id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders only.
				array_merge(
					array( ARNSMESU_Bookings_Schema::table( 'resources' ), ARNSMESU_Bookings_Schema::table( 'resource_services' ), ARNSMESU_Bookings_Schema::table( 'services' ), 'active' ),
					$kinds,
					array( 'active' ),
					ARNSMESU_Bookings_Stay::UNITS
				)
			),
			ARRAY_A
		);
		$choices = array();
		foreach ( $rows as $row ) {
			$choices[ $row['unit_name'] ][ $row['unit_id'] . ':' . $row['plan_id'] ] = $row['plan_name'];
		}
		return $choices;
	}

	/**
	 * The ways a unit's plans may be booked: night and day as its kind allows.
	 *
	 * @param array $unit Unit row.
	 * @return string[]
	 */
	private static function booked_by_units( array $unit ) {
		$kinds = ARNSMESU_Bookings_Catalog::resource_kinds();
		$units = isset( $kinds[ $unit['kind'] ] ) ? array_values( array_intersect( ARNSMESU_Bookings_Stay::UNITS, $kinds[ $unit['kind'] ]['units'] ) ) : array();
		return $units ? $units : array( 'night' );
	}

	/**
	 * The plan form's choices of booked_by_units().
	 *
	 * @param array $unit Unit row.
	 * @return array<string,string>
	 */
	private static function booked_by( array $unit ) {
		$labels = array(
			'night' => __( 'The night (stays)', 'arn-smart-site-utilities-for-elementor' ),
			'day'   => __( 'The day (rentals with pick-up and return)', 'arn-smart-site-utilities-for-elementor' ),
		);
		return array_intersect_key( $labels, array_flip( self::booked_by_units( $unit ) ) );
	}

	/**
	 * Whose weekend a unit's weekend price takes: its first plan's unit (night or
	 * day), else the first its kind allows.
	 *
	 * @param array $unit Unit row.
	 * @return string night or day.
	 */
	private static function price_unit( array $unit ) {
		$plans = self::plans_of( (int) $unit['id'] );
		return $plans ? (string) $plans[0]['unit'] : self::booked_by_units( $unit )[0];
	}

	/**
	 * Published pages a unit may link to: pages and the public content types, the chosen one always included.
	 *
	 * @param int $current Linked post.
	 * @return array<int,string> Post ID => title.
	 */
	private static function pages( $current ) {
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment', 'post', 'elementor_library', 'e-floating-buttons' ) );
		$posts = get_posts(
			array(
				'post_type'      => array_values( $types ),
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$pages = array( 0 => __( 'None', 'arn-smart-site-utilities-for-elementor' ) );
		foreach ( $posts as $post ) {
			$pages[ (int) $post->ID ] = get_the_title( $post );
		}
		if ( $current && ! isset( $pages[ $current ] ) && get_post( $current ) ) {
			$pages[ $current ] = get_the_title( $current );
		}
		return $pages;
	}

	/**
	 * Channels a stay may come through.
	 *
	 * @return array<string,string>
	 */
	private static function channels() {
		return array(
			'direct'      => __( 'Directly', 'arn-smart-site-utilities-for-elementor' ),
			'airbnb'      => __( 'Airbnb', 'arn-smart-site-utilities-for-elementor' ),
			'booking_com' => __( 'Booking.com', 'arn-smart-site-utilities-for-elementor' ),
			'other'       => __( 'Another channel', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/* Text ------------------------------------------------------------------------------- */

	/**
	 * Name of a resource kind.
	 *
	 * @param string $kind Kind.
	 * @return string
	 */
	private static function kind_label( $kind ) {
		$kinds = ARNSMESU_Bookings_Catalog::resource_kinds();
		return isset( $kinds[ $kind ] ) ? $kinds[ $kind ]['label'] : (string) $kind;
	}

	/**
	 * What a plan's row says: its unit, price and who books it.
	 *
	 * @param array $plan Service row.
	 * @return string
	 */
	private static function plan_facts( array $plan ) {
		return implode(
			' · ',
			array(
				'day' === $plan['unit'] ? __( 'By the day', 'arn-smart-site-utilities-for-elementor' ) : __( 'By the night', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %s: price of a night or day without a base price. */
				sprintf( __( 'otherwise %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Stay_Rest::money( (float) $plan['price'] ) ),
				'public' === $plan['visibility'] ? __( 'booked by everyone', 'arn-smart-site-utilities-for-elementor' ) : __( 'booked by staff only', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	/**
	 * The lines of a price for staff: nights of the same price and rule in one line,
	 * so the base and the weekend price show apart (guests see one line,
	 * ARNSMESU_Bookings_Stay_Rest::lines()).
	 *
	 * @param array $price ARNSMESU_Bookings_Stay::price().
	 * @return array[] label and amount (text with the currency).
	 */
	private static function breakdown( array $price ) {
		$groups = array();
		foreach ( $price['lines'] as $line ) {
			$last = count( $groups ) - 1;
			if ( $last >= 0 && $groups[ $last ]['name'] === (string) $line['name'] && $groups[ $last ]['each'] === (float) $line['amount'] ) {
				++$groups[ $last ]['count'];
				continue;
			}
			$groups[] = array(
				'name'  => (string) $line['name'],
				'each'  => (float) $line['amount'],
				'count' => 1,
			);
		}
		$rows = array();
		foreach ( $groups as $group ) {
			/* translators: 1: number of nights or days, 2: price of one. */
			$label = sprintf( __( '%1$s × %2$s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Stay_Rest::length( $price['unit'], $group['count'] ), ARNSMESU_Bookings_Stay_Rest::money( $group['each'] ) );
			if ( '' !== $group['name'] ) {
				/* translators: 1: name of the price (base or weekend price), 2: nights and the price of one. */
				$label = sprintf( __( '%1$s: %2$s', 'arn-smart-site-utilities-for-elementor' ), $group['name'], $label );
			}
			$rows[] = array(
				'label'  => $label,
				'amount' => ARNSMESU_Bookings_Stay_Rest::money( $group['each'] * $group['count'] ),
			);
		}
		return $rows;
	}

	/**
	 * Adults and children of a stay.
	 *
	 * @param int $adults   Adults.
	 * @param int $children Children.
	 * @return string
	 */
	private static function guests( $adults, $children ) {
		/* translators: %d: number of adults. */
		$text = sprintf( _n( '%d adult', '%d adults', (int) $adults, 'arn-smart-site-utilities-for-elementor' ), (int) $adults );
		if ( (int) $children ) {
			/* translators: %d: number of children. */
			$text .= ', ' . sprintf( _n( '%d child', '%d children', (int) $children, 'arn-smart-site-utilities-for-elementor' ), (int) $children );
		}
		return $text;
	}

	/* Helpers ---------------------------------------------------------------------------- */

	/**
	 * The dates of a stay request for a plan's unit: check-in and check-out days, or
	 * pick-up and return moments (Y-m-d H:i; a missing time is 10:00).
	 *
	 * @param array $plan  Service row.
	 * @param array $asked from, to (Y-m-d), pickup, return (H:i).
	 * @return array checkin and checkout, or pickup and return.
	 */
	private static function dates( array $plan, array $asked ) {
		if ( 'day' !== $plan['unit'] ) {
			return array(
				'checkin'  => $asked['from'],
				'checkout' => $asked['to'],
			);
		}
		return array(
			'pickup' => trim( $asked['from'] . ' ' . ( '' !== $asked['pickup'] ? $asked['pickup'] : '10:00' ) ),
			'return' => trim( $asked['to'] . ' ' . ( '' !== $asked['return'] ? $asked['return'] : '10:00' ) ),
		);
	}

	/**
	 * Address of the tab.
	 *
	 * @param array $args Query arguments (unit, part, plan, view).
	 * @return string
	 */
	private static function url( array $args = array() ) {
		return ARNSMESU_Bookings_Admin::url( array_merge( array( 'tab' => self::TAB ), $args ) );
	}

	/**
	 * Result of a change: its message and where the tab goes back to.
	 *
	 * @param string|WP_Error $message Message.
	 * @param array|null      $unit    Unit whose page it goes back to (null: the list).
	 * @param array           $extra   More query arguments of the unit's page (part, plan).
	 * @param string          $view    A view of the list (closed), '' for the list.
	 * @return array
	 */
	private static function back( $message, $unit = null, array $extra = array(), $view = '' ) {
		$back = array( 'tab' => self::TAB );
		if ( null !== $unit ) {
			$back = array_merge( $back, array( 'unit' => (int) $unit['id'] ), $extra );
		} elseif ( '' !== $view ) {
			$back['view'] = $view;
		}
		return array(
			'message' => $message,
			'back'    => $back,
		);
	}

	/**
	 * Bounds of a number field.
	 *
	 * @param int|null $min         Smallest value.
	 * @param int|null $max         Largest value (null: none).
	 * @param string   $placeholder Shown while it is empty.
	 * @return array
	 */
	private static function bounds( $min, $max, $placeholder = '' ) {
		$attributes = array(
			'min'  => $min,
			'max'  => $max,
			'step' => null === $max ? 'any' : '1',
		);
		if ( '' !== $placeholder ) {
			$attributes['placeholder'] = $placeholder;
		}
		return array_filter(
			$attributes,
			static function ( $value ) {
				return null !== $value;
			}
		);
	}

	/**
	 * A labelled input of one form; its id carries the form's name, so two forms on one view never share an id.
	 *
	 * @param string $form       Form key.
	 * @param string $name       Field name.
	 * @param string $label      Label.
	 * @param mixed  $value      Value.
	 * @param string $type       Input type.
	 * @param array  $attributes More attributes (true: present without a value).
	 * @return void
	 */
	private static function input( $form, $name, $label, $value, $type = 'text', array $attributes = array() ) {
		$id = 'arnsmesu-st-' . $form . '-' . str_replace( '_', '-', $name );
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"';
		self::print_attributes( $attributes );
		echo '></p>';
	}

	/**
	 * A labelled select of one form; an option list may hold groups (label => options).
	 *
	 * @param string $form       Form key.
	 * @param string $name       Field name.
	 * @param string $label      Label.
	 * @param array  $options    Value => text, or group label => (value => text).
	 * @param mixed  $selected   Selected value.
	 * @param array  $attributes More attributes; required adds an empty first choice.
	 * @return void
	 */
	private static function select( $form, $name, $label, array $options, $selected, array $attributes = array() ) {
		$id = 'arnsmesu-st-' . $form . '-' . str_replace( '_', '-', $name );
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"';
		self::print_attributes( $attributes );
		echo '>';
		if ( ! empty( $attributes['required'] ) ) {
			echo '<option value="">' . esc_html__( 'Choose', 'arn-smart-site-utilities-for-elementor' ) . '</option>';
		}
		foreach ( $options as $value => $text ) {
			if ( is_array( $text ) ) {
				echo '<optgroup label="' . esc_attr( $value ) . '">';
				foreach ( $text as $inner => $inner_text ) {
					echo '<option value="' . esc_attr( $inner ) . '"' . selected( (string) $selected, (string) $inner, false ) . '>' . esc_html( $inner_text ) . '</option>';
				}
				echo '</optgroup>';
				continue;
			}
			echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Prints HTML attributes from a list, each escaped (true: present without a value; false: left out).
	 *
	 * @param array $attributes Name => value.
	 * @return void
	 */
	private static function print_attributes( array $attributes ) {
		foreach ( $attributes as $name => $value ) {
			if ( true === $value ) {
				echo ' ' . esc_attr( $name );
			} elseif ( false !== $value ) {
				echo ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
			}
		}
	}
}
