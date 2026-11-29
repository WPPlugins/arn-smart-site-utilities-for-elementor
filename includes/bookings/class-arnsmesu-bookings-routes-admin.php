<?php
/**
 * Bookings: the transfer routes of the bookings screen (konaklama-d/PLAN.md d10
 * and 7.2; 4.0.0-d2, Free), a part the screen draws in a tab of its own.
 *
 * - The routes list: each route with its vehicle, price, most passengers (a
 *   larger group sends a request), drive time and whether it runs both ways.
 *   Deleting a route a booking uses switches it off.
 * - The route form (ARNSMESU_Bookings_Routes::save()): one price per route.
 * - The transfer rules (ARNSMESU_Bookings_Transfer::save_rules()): notice, days
 *   ahead, buffers, cancellation and who can book, for every vehicle. Vehicles
 *   are units of the Stays and rentals tab (kind Vehicle). Whether visitors
 *   book or send requests is the site's stay mode.
 * - A group's request in the appointment list is accepted with the office's
 *   price (render_accept(), ARNSMESU_Bookings_Transfer::accept_quote()).
 *
 * ARNSMESU_Bookings_Admin draws the tab (render()) and hands it the changes in
 * ACTIONS (apply(): its admin-post handler checked the capability and the
 * nonce of each change).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Routes_Admin {

	/** Tab key on the bookings screen. */
	const TAB = 'transfers';

	/** Changes of the tab (ARNSMESU_Bookings_Admin::apply() hands them over). */
	const ACTIONS = array( 'save_route', 'delete_route', 'save_transfer_rules', 'accept_transfer' );

	/**
	 * The tab: the routes and the rules, or one route's form.
	 *
	 * @return void
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$asked = isset( $_GET['route'] ) ? sanitize_key( wp_unslash( $_GET['route'] ) ) : '';
		if ( 'new' === $asked ) {
			self::render_form( array() );
			return;
		}
		$route = '' !== $asked ? ARNSMESU_Bookings_Routes::get( (int) $asked ) : null;
		if ( null !== $route ) {
			self::render_form( $route );
			return;
		}
		self::render_list();
		self::render_rules();
	}

	/**
	 * The routes.
	 *
	 * @return void
	 */
	private static function render_list() {
		$routes   = ARNSMESU_Bookings_Routes::all();
		$names    = ARNSMESU_Bookings_Routes::location_names();
		$vehicles = self::vehicles();
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php esc_html_e( 'Transfer routes', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<?php if ( $vehicles ) : ?>
					<a class="button button-primary" href="<?php echo esc_url( self::url( array( 'route' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add route', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php endif; ?>
			</div>
			<p class="description"><?php esc_html_e( 'One price per trip on a route. A group larger than the route\'s most passengers sends a request, and you answer with the vehicle and the price. Prices by vehicle class are in ARN Smart Vendix.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php if ( ! $vehicles ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'Add a vehicle first: a unit of the kind Vehicle on the Stays and rentals tab, with the number of identical vehicles.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php elseif ( ! $routes ) : ?>
				<p class="arnsmesu-bk-empty"><?php esc_html_e( 'No route yet: guests cannot book a transfer.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<ul class="arnsmesu-bk-list">
					<?php foreach ( $routes as $route ) : ?>
						<li class="arnsmesu-bk-row">
							<div class="arnsmesu-bk-row__what">
								<strong><?php echo esc_html( '' !== $route['name'] ? $route['name'] : ARNSMESU_Bookings_Routes::label( $route, $names ) ); ?></strong>
								<span><?php echo esc_html( self::facts( $route, $vehicles ) ); ?></span>
							</div>
							<div class="arnsmesu-bk-row__state">
								<?php ARNSMESU_Bookings_Admin::status_badge( $route['status'] ); ?>
							</div>
							<div class="arnsmesu-bk-row__actions">
								<a class="button" href="<?php echo esc_url( self::url( array( 'route' => $route['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'arn-smart-site-utilities-for-elementor' ); ?></a>
								<?php ARNSMESU_Bookings_Admin::action_button( 'delete_route', array( 'id' => $route['id'] ), __( 'Delete', 'arn-smart-site-utilities-for-elementor' ), '', __( 'Delete this route? A route with bookings is switched off instead.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The form of one route.
	 *
	 * @param array $route Saved route row (empty for a new route).
	 * @return void
	 */
	private static function render_form( array $route ) {
		$id    = isset( $route['id'] ) ? (int) $route['id'] : 0;
		$value = static function ( $key, $default ) use ( $route ) {
			return isset( $route[ $key ] ) && null !== $route[ $key ] ? $route[ $key ] : $default;
		};
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php echo esc_html( $id ? __( 'Edit route', 'arn-smart-site-utilities-for-elementor' ) : __( 'New route', 'arn-smart-site-utilities-for-elementor' ) ); ?></h2>
				<a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Back to the routes', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
				<?php
				ARNSMESU_Bookings_Admin::form_fields( 'save_route', array( 'id' => $id ) );
				self::input( 'route', 'origin', __( 'From (for example Airport)', 'arn-smart-site-utilities-for-elementor' ), $value( 'origin', '' ), 'text', array( 'maxlength' => 190 ) );
				self::input( 'route', 'destination', __( 'To (for example Downtown)', 'arn-smart-site-utilities-for-elementor' ), $value( 'destination', '' ), 'text', array( 'maxlength' => 190 ) );
				self::select( 'route', 'resource_id', __( 'Vehicle', 'arn-smart-site-utilities-for-elementor' ), self::vehicles(), $value( 'resource_id', '' ), array( 'required' => true ) );
				self::input( 'route', 'price', __( 'Price of a trip', 'arn-smart-site-utilities-for-elementor' ), $value( 'price', 0 ), 'number', array( 'min' => 0, 'step' => 'any' ) );
				self::input( 'route', 'max_people', __( 'Most passengers at this price (0: no limit)', 'arn-smart-site-utilities-for-elementor' ), $value( 'max_people', 3 ), 'number', array( 'min' => 0, 'max' => ARNSMESU_Bookings_Routes::MAX_PEOPLE, 'step' => 1 ) );
				self::input( 'route', 'duration', __( 'Drive time in minutes (the vehicle is held this long)', 'arn-smart-site-utilities-for-elementor' ), $value( 'duration', 60 ), 'number', array( 'min' => 5, 'max' => ARNSMESU_Bookings_Routes::MAX_DURATION, 'step' => 1, 'required' => true ) );
				self::input( 'route', 'name', __( 'Name in the list (optional)', 'arn-smart-site-utilities-for-elementor' ), $value( 'name', '' ), 'text', array( 'maxlength' => 190 ) );
				self::input( 'route', 'sort', __( 'Order', 'arn-smart-site-utilities-for-elementor' ), $value( 'sort', 0 ), 'number', array( 'step' => 1 ) );
				self::select( 'route', 'status', __( 'Status', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Admin::active_labels(), $value( 'status', 'active' ) );
				?>
				<p class="arnsmesu-bk-grid__wide">
					<label>
						<input type="checkbox" name="both_ways" value="1" <?php checked( ! $id || ARNSMESU_Bookings_Routes::both_ways( $route ) ); ?>>
						<?php esc_html_e( 'Driven both ways at the same price', 'arn-smart-site-utilities-for-elementor' ); ?>
					</label>
				</p>
				<p class="arnsmesu-bk-grid__end"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save route', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/**
	 * The transfer rules: the trip service of the vehicles.
	 *
	 * @return void
	 */
	private static function render_rules() {
		$service = ARNSMESU_Bookings_Transfer::rules_service();
		$value   = static function ( $key, $default ) use ( $service ) {
			return null !== $service && isset( $service[ $key ] ) && null !== $service[ $key ] ? $service[ $key ] : $default;
		};
		?>
		<section class="arnsmesu-panel arnsmesu-bk-card">
			<div class="arnsmesu-bk-card__head">
				<h2><?php esc_html_e( 'Transfer booking rules', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			</div>
			<p class="description"><?php esc_html_e( 'These rules apply to every vehicle. Without them, saved and active, guests cannot book a transfer. Whether guests book at once or send requests is the mode of the Stays and rentals tab.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-bk-grid">
				<?php
				ARNSMESU_Bookings_Admin::form_fields( 'save_transfer_rules' );
				self::input( 'rules', 'name', __( 'Name', 'arn-smart-site-utilities-for-elementor' ), $value( 'name', __( 'Transfer', 'arn-smart-site-utilities-for-elementor' ) ), 'text', array( 'required' => true ) );
				self::input( 'rules', 'min_notice', __( 'Book at least this many minutes before pickup', 'arn-smart-site-utilities-for-elementor' ), $value( 'min_notice', 720 ), 'number', array( 'min' => 0, 'max' => 43200, 'step' => 1 ) );
				self::input( 'rules', 'max_ahead_days', __( 'Book at most this many days ahead (0: one year)', 'arn-smart-site-utilities-for-elementor' ), $value( 'max_ahead_days', 0 ), 'number', array( 'min' => 0, 'max' => 730, 'step' => 1 ) );
				self::input( 'rules', 'buffer_before', __( 'Minutes the vehicle is held before a pickup', 'arn-smart-site-utilities-for-elementor' ), $value( 'buffer_before', 0 ), 'number', array( 'min' => 0, 'max' => 240, 'step' => 1 ) );
				self::input( 'rules', 'buffer_after', __( 'Minutes the vehicle is held after a drop-off', 'arn-smart-site-utilities-for-elementor' ), $value( 'buffer_after', 25 ), 'number', array( 'min' => 0, 'max' => 240, 'step' => 1 ) );
				self::input( 'rules', 'cancel_until', __( 'Guests can cancel until this many minutes before pickup', 'arn-smart-site-utilities-for-elementor' ), $value( 'cancel_until', 1440 ), 'number', array( 'min' => 0, 'max' => 43200, 'step' => 1 ) );
				self::select(
					'rules',
					'visibility',
					__( 'Who can book', 'arn-smart-site-utilities-for-elementor' ),
					array(
						'public' => __( 'Everyone', 'arn-smart-site-utilities-for-elementor' ),
						'hidden' => __( 'Only staff (not on the site)', 'arn-smart-site-utilities-for-elementor' ),
					),
					$value( 'visibility', 'public' )
				);
				self::select( 'rules', 'status', __( 'Status', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Bookings_Admin::active_labels(), $value( 'status', 'active' ) );
				?>
				<p class="arnsmesu-bk-grid__end"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save rules', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
			</form>
		</section>
		<?php
	}

	/**
	 * Does one change of the tab (the screen's admin-post handler checked the capability and the nonce).
	 *
	 * @param string $do   One of ACTIONS.
	 * @param array  $post Submitted fields, unslashed.
	 * @return array message (string or WP_Error) and back (query arguments).
	 */
	public static function apply( $do, array $post ) {
		$id = isset( $post['id'] ) ? absint( $post['id'] ) : 0;
		switch ( $do ) {
			case 'save_route':
				$saved = ARNSMESU_Bookings_Routes::save( $post, $id );
				if ( is_wp_error( $saved ) ) {
					return self::back( $saved, array( 'route' => $id ? $id : 'new' ) );
				}
				return self::back( __( 'Route saved.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'delete_route':
				$state = ARNSMESU_Bookings_Routes::delete( $id );
				if ( 'missing' === $state ) {
					return self::back( new WP_Error( 'arnsmesu_bk_missing', __( 'This entry no longer exists.', 'arn-smart-site-utilities-for-elementor' ) ) );
				}
				return self::back( 'inactive' === $state ? __( 'It has bookings, so it was switched off instead of deleted.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Deleted.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'save_transfer_rules':
				$saved = ARNSMESU_Bookings_Transfer::save_rules( $post );
				return self::back( is_wp_error( $saved ) ? $saved : __( 'Rules saved.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'accept_transfer':
				$done = ARNSMESU_Bookings_Transfer::accept_quote(
					isset( $post['booking'] ) ? absint( $post['booking'] ) : 0,
					isset( $post['price'] ) ? $post['price'] : '',
					array(
						'source' => 'admin',
						'notify' => true,
					)
				);
				return array(
					'message' => is_wp_error( $done ) ? $done : __( 'Request accepted: the transfer is confirmed and the guest has the price.', 'arn-smart-site-utilities-for-elementor' ),
					'back'    => array( 'tab' => 'appointments' ),
				);
		}
		return self::back( new WP_Error( 'arnsmesu_bk_unknown', __( 'Unknown action.', 'arn-smart-site-utilities-for-elementor' ) ) );
	}

	/**
	 * The when and what cells of a trip in the appointment list (ARNSMESU_Bookings_Stay_Admin::render_row()):
	 * the pickup and drop-off, the route, the vehicle, the people and bags, and the total (a group's
	 * request has none yet).
	 *
	 * @param array $trip ARNSMESU_Bookings_Transfer::summary().
	 * @return void
	 */
	public static function render_trip_cells( array $trip ) {
		$what  = '' !== $trip['resource'] ? $trip['resource'] . ' – ' . $trip['service'] : $trip['service'];
		$facts = array(
			/* translators: %d: number of passengers. */
			sprintf( _n( '%d passenger', '%d passengers', (int) $trip['people'], 'arn-smart-site-utilities-for-elementor' ), (int) $trip['people'] ),
			/* translators: %d: number of bags. */
			(int) $trip['bags'] ? sprintf( _n( '%d bag', '%d bags', (int) $trip['bags'], 'arn-smart-site-utilities-for-elementor' ), (int) $trip['bags'] ) : '',
			$trip['group'] ? __( 'Group request, no price yet', 'arn-smart-site-utilities-for-elementor' ) : ARNSMESU_Bookings_Stay_Rest::money( (float) $trip['total'] ),
		);
		?>
		<div class="arnsmesu-bk-row__when">
			<strong><?php echo esc_html( ARNSMESU_Bookings_Admin::local_label( $trip['pickup'] ) ); ?></strong>
			<span><?php echo esc_html( substr( $trip['pickup'], 11, 5 ) . '–' . substr( $trip['dropoff'], 11, 5 ) ); ?></span>
		</div>
		<div class="arnsmesu-bk-row__what">
			<strong><?php echo esc_html( $trip['from'] . ' → ' . $trip['to'] ); ?></strong>
			<span><?php echo esc_html( implode( ' · ', array_filter( array_merge( array( $what ), $facts ), 'strlen' ) ) ); ?></span>
		</div>
		<?php
	}

	/**
	 * The answer to a group's transfer request in the appointment list
	 * (ARNSMESU_Bookings_Stay_Admin::render_row()): its price, then Accept
	 * (ARNSMESU_Bookings_Transfer::accept_quote()).
	 *
	 * @param int $booking_id Booking of the request.
	 * @return void
	 */
	public static function render_accept( $booking_id ) {
		$field = 'arnsmesu-rt-price-' . (int) $booking_id;
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php ARNSMESU_Bookings_Admin::form_fields( 'accept_transfer', array( 'booking' => (int) $booking_id ) ); ?>
			<label for="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Price of the transfer', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input id="<?php echo esc_attr( $field ); ?>" type="number" name="price" min="0" step="any" required>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Accept', 'arn-smart-site-utilities-for-elementor' ); ?></button>
		</form>
		<?php
	}

	/**
	 * The vehicles: units of a kind that may be booked by the trip, by name.
	 *
	 * @return array<int,string> Resource id => name.
	 */
	private static function vehicles() {
		global $wpdb;
		if ( ! ARNSMESU_Bookings_Schema::ready() ) {
			return array();
		}
		$kinds = ARNSMESU_Bookings_Catalog::kinds_for_unit( ARNSMESU_Bookings_Transfer::UNIT );
		$list  = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, kind, name FROM %i ORDER BY sort ASC, name ASC, id ASC', ARNSMESU_Bookings_Schema::table( 'resources' ) ), ARRAY_A ) as $resource ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			if ( in_array( (string) $resource['kind'], $kinds, true ) ) {
				$list[ (int) $resource['id'] ] = (string) $resource['name'];
			}
		}
		return $list;
	}

	/**
	 * A route's facts for the list: vehicle, price, most passengers, drive time and direction.
	 *
	 * @param array             $route    Route row.
	 * @param array<int,string> $vehicles vehicles().
	 * @return string
	 */
	private static function facts( array $route, array $vehicles ) {
		$facts   = array();
		$facts[] = isset( $vehicles[ (int) $route['resource_id'] ] ) ? $vehicles[ (int) $route['resource_id'] ] : __( 'No vehicle', 'arn-smart-site-utilities-for-elementor' );
		$facts[] = ARNSMESU_Bookings_Stay_Rest::money( (float) $route['price'] );
		if ( (int) $route['max_people'] ) {
			/* translators: %d: most passengers at the route's price. */
			$facts[] = sprintf( _n( 'up to %d passenger', 'up to %d passengers', (int) $route['max_people'], 'arn-smart-site-utilities-for-elementor' ), (int) $route['max_people'] );
		}
		/* translators: %d: drive time in minutes. */
		$facts[] = sprintf( _n( '%d minute', '%d minutes', (int) $route['duration'], 'arn-smart-site-utilities-for-elementor' ), (int) $route['duration'] );
		$facts[] = ARNSMESU_Bookings_Routes::both_ways( $route ) ? __( 'both ways', 'arn-smart-site-utilities-for-elementor' ) : __( 'one way', 'arn-smart-site-utilities-for-elementor' );
		return implode( ' · ', $facts );
	}

	/**
	 * Address of the tab.
	 *
	 * @param array $args Query arguments (route).
	 * @return string
	 */
	private static function url( array $args = array() ) {
		return ARNSMESU_Bookings_Admin::url( array_merge( array( 'tab' => self::TAB ), $args ) );
	}

	/**
	 * Result of a change: its message and where the tab goes back to.
	 *
	 * @param string|WP_Error $message Message.
	 * @param array           $extra   More query arguments (route).
	 * @return array
	 */
	private static function back( $message, array $extra = array() ) {
		return array(
			'message' => $message,
			'back'    => array_merge( array( 'tab' => self::TAB ), $extra ),
		);
	}

	/**
	 * A labelled input of one form; its id carries the form's name.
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
		$id = 'arnsmesu-rt-' . $form . '-' . str_replace( '_', '-', $name );
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<input id="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"';
		self::print_attributes( $attributes );
		echo '></p>';
	}

	/**
	 * A labelled select of one form.
	 *
	 * @param string $form       Form key.
	 * @param string $name       Field name.
	 * @param string $label      Label.
	 * @param array  $options    Value => text.
	 * @param mixed  $selected   Selected value.
	 * @param array  $attributes More attributes; required adds an empty first choice.
	 * @return void
	 */
	private static function select( $form, $name, $label, array $options, $selected, array $attributes = array() ) {
		$id = 'arnsmesu-rt-' . $form . '-' . str_replace( '_', '-', $name );
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"';
		self::print_attributes( $attributes );
		echo '>';
		if ( ! empty( $attributes['required'] ) ) {
			echo '<option value="">' . esc_html__( 'Choose', 'arn-smart-site-utilities-for-elementor' ) . '</option>';
		}
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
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
