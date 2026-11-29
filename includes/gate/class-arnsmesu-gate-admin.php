<?php
/**
 * Gate: the "Door" tab of the Events screen (ARNSMESU_Events_Admin; bilet-e/ONERI.md K8, K10).
 *
 * - the scanner's address and what the camera needs;
 * - door staff: who has the role "Gate staff", add a user by login or e-mail (the role is
 *   written with the first one, only while the events module is on), take the role back (their
 *   open sessions end);
 * - the open session of the door: staff member, device, date, last contact; a manager ends it.
 * Every change goes through ARNSMESU_Events_Admin::handle() (its nonce per action and the
 * capability arnvx_manage_events).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Gate_Admin {

	/** Actions of the tab. */
	const ACTIONS = array( 'gate_add_staff', 'gate_remove_staff', 'gate_end_session' );

	/**
	 * The tab.
	 *
	 * @return void
	 */
	public static function render() {
		ARNSMESU_Gate_Schema::admin_upgrade();
		$back    = ARNSMESU_Events_Admin::url( array( 'tab' => 'gate' ) );
		$enabled = ARNSMESU_Events::enabled( ARNSMESU_Admin::get_settings() );
		?>
		<div class="arnsmesu-panel arnsmesu-tk-card">
			<h2><?php esc_html_e( 'Scanner', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<p><a href="<?php echo esc_url( ARNSMESU_Gate_Scanner::url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( ARNSMESU_Gate_Scanner::url() ); ?></a></p>
			<p class="description"><?php esc_html_e( 'Door staff open this address on a phone and log in. The camera needs an HTTPS address; without it they type the ticket code or use a USB or Bluetooth reader.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>

		<div class="arnsmesu-panel arnsmesu-tk-card">
			<h2><?php esc_html_e( 'Door staff', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Door staff log in, land on the scanner and cannot open the dashboard. Administrators and event managers can always scan.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php $staff = ARNSMESU_Gate_Roles::staff(); ?>
			<?php if ( $staff ) : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Name', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Login', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $staff as $user ) : ?>
							<tr>
								<td><?php echo esc_html( $user->display_name ); ?></td>
								<td><?php echo esc_html( $user->user_login ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<?php ARNSMESU_Events_Admin::form_fields( 'gate_remove_staff', $back ); ?>
										<input type="hidden" name="user" value="<?php echo (int) $user->ID; ?>">
										<button type="submit" class="button-link"><?php esc_html_e( 'Remove from door staff', 'arn-smart-site-utilities-for-elementor' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><?php esc_html_e( 'No door staff yet.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
			<?php if ( $enabled ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php ARNSMESU_Events_Admin::form_fields( 'gate_add_staff', $back ); ?>
					<p>
						<label for="arnvx-gate-user"><?php esc_html_e( 'Login or e-mail of an existing user', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
						<input type="text" id="arnvx-gate-user" name="login" class="regular-text" autocomplete="off" required>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Add to door staff', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					</p>
				</form>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Switch events on to add door staff.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="arnsmesu-panel arnsmesu-tk-card">
			<h2><?php esc_html_e( 'Open session', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<?php $open = ARNSMESU_Gate_Sessions::open_session(); ?>
			<?php $sessions = $open ? array( $open ) : array(); ?>
			<?php if ( ! $sessions ) : ?>
				<p><?php esc_html_e( 'No device is scanning now.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Staff', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Device', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Date', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last contact', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $sessions as $session ) : ?>
							<?php
							$who   = get_userdata( (int) $session['staff_id'] );
							$names = array();
							foreach ( ARNSMESU_Gate_Sessions::dates( $session ) as $date_id ) {
								$date    = ARNSMESU_Events_Occurrences::get( $date_id );
								$names[] = $date ? ARNSMESU_Events_Attendees::date_name( $date ) : '#' . (int) $date_id;
							}
							?>
							<tr>
								<td><?php echo esc_html( $who ? $who->display_name : '—' ); ?></td>
								<td><?php echo esc_html( (string) $session['device'] ); ?></td>
								<td><?php echo esc_html( implode( '; ', $names ) ); ?></td>
								<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $session['last_seen_utc'] . ' UTC' ) ) ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<?php ARNSMESU_Events_Admin::form_fields( 'gate_end_session', $back ); ?>
										<input type="hidden" name="session" value="<?php echo (int) $session['id']; ?>">
										<button type="submit" class="button-link"><?php esc_html_e( 'End session', 'arn-smart-site-utilities-for-elementor' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One change of the tab (ARNSMESU_Events_Admin::handle() checked the nonce and capability).
	 *
	 * @param string $do    Action.
	 * @param array  $input Posted fields (unslashed).
	 * @return string|WP_Error Message.
	 */
	public static function handle( $do, array $input ) {
		switch ( $do ) {
			case 'gate_add_staff':
				if ( ! ARNSMESU_Events::enabled( ARNSMESU_Admin::get_settings() ) ) {
					return new WP_Error( 'arnvx_gate_off', __( 'Switch events on to add door staff.', 'arn-smart-site-utilities-for-elementor' ) );
				}
				$login = isset( $input['login'] ) && is_scalar( $input['login'] ) ? trim( sanitize_text_field( (string) $input['login'] ) ) : '';
				$user  = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
				$added = ARNSMESU_Gate_Roles::add( $user ? (int) $user->ID : 0 );
				/* translators: %s: user name. */
				return is_wp_error( $added ) ? $added : sprintf( __( '%s is on the door staff now.', 'arn-smart-site-utilities-for-elementor' ), $user->display_name );
			case 'gate_remove_staff':
				$user_id = isset( $input['user'] ) ? absint( $input['user'] ) : 0;
				return ARNSMESU_Gate_Roles::remove( $user_id ) ? __( 'Removed from the door staff; their sessions ended.', 'arn-smart-site-utilities-for-elementor' ) : new WP_Error( 'arnvx_gate_user', __( 'This user is not on the door staff.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'gate_end_session':
				$session = isset( $input['session'] ) ? absint( $input['session'] ) : 0;
				return ARNSMESU_Gate_Sessions::end( $session, 'revoked' ) ? __( 'The session ended. The device shows it at its next scan.', 'arn-smart-site-utilities-for-elementor' ) : new WP_Error( 'arnvx_gate_session', __( 'This session had already ended.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return new WP_Error( 'arnvx_gate_action', __( 'Unknown action.', 'arn-smart-site-utilities-for-elementor' ) );
	}
}
