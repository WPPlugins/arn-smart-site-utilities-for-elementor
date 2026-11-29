<?php
/**
 * Events: cancelling and postponing a date and telling its ticket holders
 * (bilet-e/ONERI.md K12), the Dates tab of the Events screen.
 *
 * - Cancel: the date becomes "cancelled": sales close, the event schema says
 *   EventCancelled, the calendar file says CANCELLED and its tickets will get
 *   "event_cancelled" at the gate (wave e2). Refunds are made by staff in WooCommerce (the
 *   tab lists the paid orders); there is no automatic bulk refund.
 * - Postpone: with a new start the date moves (its tickets move with it), stays on sale
 *   and the schema says EventRescheduled with the previous start; without one it becomes
 *   "postponed" (sales closed, EventPostponed) until staff give it a new start.
 * - The notice e-mail (staff confirm and may edit the subject and the text) goes to the
 *   buyer of every paid or free order of the date, in parts of BATCH orders through the job
 *   arnsmesu_tk_notices (scheduled only while a notice waits); the date keeps the queue
 *   (notice_kind, notice_subject, notice_body, notice_after).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Status {

	/** The job that sends the notice e-mails. */
	const HOOK = 'arnsmesu_tk_notices';

	/** Orders per run of the job. */
	const BATCH = 50;

	/**
	 * The Dates tab: coming and recent dates with their status, sales and the two actions.
	 *
	 * @return void
	 */
	public static function render() {
		$dates = ARNSMESU_Events_Attendees::dates();
		if ( ! $dates ) {
			echo '<div class="arnsmesu-panel arnsmesu-tk-card"><p>' . esc_html__( 'No event has a date yet. Add an event with a start date and tickets.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
			return;
		}
		$back = ARNSMESU_Events_Admin::url( array( 'tab' => 'dates' ) );
		foreach ( $dates as $date ) {
			$paid = self::paid_orders( (int) $date['id'] );
			?>
			<div class="arnsmesu-panel arnsmesu-tk-card arnsmesu-tk-date">
				<h2><?php echo esc_html( ARNSMESU_Events_Attendees::date_name( $date ) ); ?></h2>
				<p>
					<?php
					/* translators: 1: date status, 2: number of valid tickets. */
					echo esc_html( sprintf( __( 'Status: %1$s · Valid tickets: %2$d', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Events_Attendees::date_status_label( (string) $date['status'] ), self::valid_tickets( (int) $date['id'] ) ) );
					if ( '' !== (string) $date['notice_kind'] ) {
						echo ' · ' . esc_html__( 'The notice e-mail is being sent.', 'arn-smart-site-utilities-for-elementor' );
					}
					?>
				</p>
				<?php if ( 'cancelled' === $date['status'] && $paid ) : ?>
					<p><?php esc_html_e( 'Paid orders to refund in WooCommerce:', 'arn-smart-site-utilities-for-elementor' ); ?>
						<?php foreach ( $paid as $order ) : ?>
							<?php $wc = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order['wc_order_id'] ) : null; ?>
							<?php if ( $wc ) : ?>
								<a href="<?php echo esc_url( $wc->get_edit_order_url() ); ?>"><?php echo esc_html( '#' . $wc->get_order_number() ); ?></a>
							<?php endif; ?>
						<?php endforeach; ?>
					</p>
				<?php endif; ?>
				<?php if ( 'cancelled' !== $date['status'] && ! ARNSMESU_Events_Occurrences::ended( $date ) ) : ?>
					<details>
						<summary><?php esc_html_e( 'Postpone', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-tk-status-form">
							<?php ARNSMESU_Events_Admin::form_fields( 'postpone_date', $back ); ?>
							<input type="hidden" name="occurrence" value="<?php echo esc_attr( (string) $date['id'] ); ?>">
							<label><span><?php esc_html_e( 'New start (empty: date to be announced)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<input type="datetime-local" name="start"></label>
							<label><span><?php esc_html_e( 'New end', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<input type="datetime-local" name="end"></label>
							<?php self::notice_fields( 'postponed' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Postpone the date', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						</form>
					</details>
					<details>
						<summary><?php esc_html_e( 'Cancel', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-tk-status-form">
							<?php ARNSMESU_Events_Admin::form_fields( 'cancel_date', $back ); ?>
							<input type="hidden" name="occurrence" value="<?php echo esc_attr( (string) $date['id'] ); ?>">
							<?php self::notice_fields( 'cancelled' ); ?>
							<label class="arnsmesu-toggle-field"><input type="checkbox" name="confirm" value="1" required> <span><?php esc_html_e( 'Yes, cancel this date and close its sales', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
							<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Cancel the date', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						</form>
					</details>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	/**
	 * A change of the tab (ARNSMESU_Events_Admin::handle(), nonce and capability checked).
	 *
	 * @param string $do    cancel_date or postpone_date.
	 * @param array  $input Posted fields (unslashed).
	 * @return string|WP_Error The notice.
	 */
	public static function handle( $do, array $input ) {
		$id      = isset( $input['occurrence'] ) ? absint( $input['occurrence'] ) : 0;
		$notify  = ! empty( $input['notify'] );
		$subject = isset( $input['subject'] ) && is_scalar( $input['subject'] ) ? substr( sanitize_text_field( (string) $input['subject'] ), 0, 190 ) : '';
		$text    = isset( $input['text'] ) && is_scalar( $input['text'] ) ? substr( sanitize_textarea_field( (string) $input['text'] ), 0, 5000 ) : '';
		if ( 'cancel_date' === $do ) {
			if ( empty( $input['confirm'] ) ) {
				return new WP_Error( 'tickets_status', __( 'Please confirm the cancellation.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$done = self::cancel( $id, $notify, $subject, $text );
			return is_wp_error( $done ) ? $done : __( 'The date is cancelled and its sales are closed.', 'arn-smart-site-utilities-for-elementor' ) . ( $notify ? ' ' . __( 'The ticket holders are being told.', 'arn-smart-site-utilities-for-elementor' ) : '' );
		}
		$start = ARNSMESU_Events_Post_Types::clean_local( isset( $input['start'] ) ? $input['start'] : '' );
		$end   = ARNSMESU_Events_Post_Types::clean_local( isset( $input['end'] ) ? $input['end'] : '' );
		$done  = self::postpone( $id, $start, $end, $notify, $subject, $text );
		return is_wp_error( $done ) ? $done : __( 'The date is postponed.', 'arn-smart-site-utilities-for-elementor' ) . ( $notify ? ' ' . __( 'The ticket holders are being told.', 'arn-smart-site-utilities-for-elementor' ) : '' );
	}

	/**
	 * Cancels a date.
	 *
	 * @param int    $id      Date.
	 * @param bool   $notify  Tell the ticket holders.
	 * @param string $subject Notice subject ('' for the default).
	 * @param string $text    Notice text ('' for the default).
	 * @return true|WP_Error
	 */
	public static function cancel( $id, $notify, $subject, $text ) {
		global $wpdb;
		$date = ARNSMESU_Events_Occurrences::get( $id, true );
		if ( ! $date || 'cancelled' === $date['status'] ) {
			return new WP_Error( 'tickets_status', __( 'This date cannot be cancelled.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_gmt = %s WHERE id = %d AND status <> %s', ARNSMESU_Events_Schema::table( 'occurrences' ), 'cancelled', gmdate( 'Y-m-d H:i:s' ), (int) $id, 'cancelled' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		ARNSMESU_Events_Occurrences::forget( $id );
		if ( 1 !== (int) $changed ) {
			return new WP_Error( 'tickets_status', __( 'This date cannot be cancelled.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $notify ) {
			self::queue( $id, 'cancelled', $subject, $text );
		}
		return true;
	}

	/**
	 * Postpones a date: to a new start, or to "to be announced".
	 *
	 * @param int    $id      Date.
	 * @param string $start   New local start "Y-m-d H:i" ('' for none).
	 * @param string $end     New local end ('' for none).
	 * @param bool   $notify  Tell the ticket holders.
	 * @param string $subject Notice subject ('' for the default).
	 * @param string $text    Notice text ('' for the default).
	 * @return true|WP_Error
	 */
	public static function postpone( $id, $start, $end, $notify, $subject, $text ) {
		global $wpdb;
		$date = ARNSMESU_Events_Occurrences::get( $id, true );
		if ( ! $date || 'cancelled' === $date['status'] ) {
			return new WP_Error( 'tickets_status', __( 'This date cannot be postponed.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$table = ARNSMESU_Events_Schema::table( 'occurrences' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		if ( '' === $start ) {
			$wpdb->update( $table, array( 'status' => 'postponed', 'updated_gmt' => $now ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} else {
			$zone  = ARNSMESU_Events_Occurrences::zone( $date );
			$times = ARNSMESU_Events_Occurrences::times( $start, $end, ! empty( $date['all_day'] ), $zone );
			if ( strtotime( $times['start_utc'] . ' UTC' ) <= time() ) {
				return new WP_Error( 'tickets_status', __( 'The new start must be in the future.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
				$table,
				array_merge(
					$times,
					array(
						'status'             => 'scheduled',
						'previous_start_utc' => $date['start_utc'],
						'updated_gmt'        => $now,
					)
				),
				array( 'id' => (int) $id )
			);
			// The event's fields follow the single date, so its next save does not move it back.
			if ( self::first_of_event( $date ) ) {
				update_post_meta( (int) $date['event_id'], ARNSMESU_Events_Post_Types::META_START, substr( $times['start_local'], 0, 16 ) );
				update_post_meta( (int) $date['event_id'], ARNSMESU_Events_Post_Types::META_END, substr( $times['end_local'], 0, 16 ) );
			}
			// Data marked for erasure after a date postponed without a new start waits for this end.
			ARNSMESU_Events_Retention::schedule_deferred();
		}
		ARNSMESU_Events_Occurrences::forget( $id );
		if ( $notify ) {
			self::queue( $id, 'postponed', $subject, $text );
		}
		return true;
	}

	/**
	 * The job arnsmesu_tk_notices: sends one part of a waiting notice and comes back while more wait.
	 *
	 * @return void
	 */
	public static function run() {
		global $wpdb;
		if ( ! ARNSMESU_Events_Schema::upgrade() ) {
			return;
		}
		$table = ARNSMESU_Events_Schema::table( 'occurrences' );
		$date  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE notice_kind <> %s ORDER BY id ASC LIMIT 1', $table, '' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( ! $date ) {
			return;
		}
		$orders = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE occurrence_id = %d AND status IN ( %s, %s ) AND id > %d ORDER BY id ASC LIMIT %d', ARNSMESU_Events_Schema::table( 'orders' ), (int) $date['id'], 'paid', 'free', (int) $date['notice_after'], self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$last   = (int) $date['notice_after'];
		foreach ( (array) $orders as $order_id ) {
			ARNSMESU_Events_Emails::send_notice( (int) $order_id, (string) $date['notice_subject'], (string) $date['notice_body'] );
			$last = (int) $order_id;
			// The cursor moves with every message, so a run that stops halfway sends nobody twice.
			$wpdb->update( $table, array( 'notice_after' => $last ), array( 'id' => (int) $date['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		if ( count( (array) $orders ) < self::BATCH ) {
			$wpdb->update( $table, array( 'notice_kind' => '', 'notice_subject' => null, 'notice_body' => null, 'notice_after' => 0 ), array( 'id' => (int) $date['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		ARNSMESU_Events_Occurrences::forget( (int) $date['id'] );
		$more = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE notice_kind <> %s', $table, '' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		if ( $more > 0 && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * The default subject and text of a notice.
	 *
	 * @param string $kind cancelled or postponed.
	 * @return string[] subject, text.
	 */
	public static function default_notice( $kind ) {
		if ( 'cancelled' === $kind ) {
			return array(
				__( '{event} on {date} is cancelled', 'arn-smart-site-utilities-for-elementor' ),
				__( "Hello {name},\n\nwe are sorry to tell you that {event} on {date} is cancelled. If you paid for your tickets, we will refund you.\n\n{site}", 'arn-smart-site-utilities-for-elementor' ),
			);
		}
		return array(
			__( '{event} has a new date', 'arn-smart-site-utilities-for-elementor' ),
			__( "Hello {name},\n\n{event} is postponed. The new date is {date}, or will be announced soon. Your tickets stay valid for the new date.\n\n{site}", 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * Queues the notice of a date and schedules the job.
	 *
	 * @param int    $id      Date.
	 * @param string $kind    cancelled or postponed.
	 * @param string $subject Subject ('' for the default).
	 * @param string $text    Text ('' for the default).
	 * @return void
	 */
	private static function queue( $id, $kind, $subject, $text ) {
		global $wpdb;
		$defaults = self::default_notice( $kind );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			ARNSMESU_Events_Schema::table( 'occurrences' ),
			array(
				'notice_kind'    => $kind,
				'notice_subject' => '' !== trim( $subject ) ? $subject : $defaults[0],
				'notice_body'    => '' !== trim( $text ) ? $text : $defaults[1],
				'notice_after'   => 0,
			),
			array( 'id' => (int) $id )
		);
		ARNSMESU_Events_Occurrences::forget( $id );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}
	}

	/**
	 * The notice fields of a form: send or not, subject and text with their defaults.
	 *
	 * @param string $kind cancelled or postponed.
	 * @return void
	 */
	private static function notice_fields( $kind ) {
		$defaults = self::default_notice( $kind );
		?>
		<label class="arnsmesu-toggle-field"><input type="checkbox" name="notify" value="1" checked> <span><?php esc_html_e( 'E-mail the ticket holders', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
		<label><span><?php esc_html_e( 'Subject', 'arn-smart-site-utilities-for-elementor' ); ?></span>
			<input type="text" class="regular-text" name="subject" value="<?php echo esc_attr( $defaults[0] ); ?>"></label>
		<label><span><?php esc_html_e( 'Text', 'arn-smart-site-utilities-for-elementor' ); ?></span>
			<textarea name="text" rows="5" class="large-text"><?php echo esc_textarea( $defaults[1] ); ?></textarea></label>
		<p class="description"><?php esc_html_e( 'Placeholders: {name}, {event}, {date}, {venue}, {site}.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
	}

	/**
	 * The paid orders of a date (for refunds after a cancellation).
	 *
	 * @param int $id Date.
	 * @return array[]
	 */
	private static function paid_orders( $id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, wc_order_id FROM %i WHERE occurrence_id = %d AND status = %s AND wc_order_id > 0 ORDER BY id ASC LIMIT 500', ARNSMESU_Events_Schema::table( 'orders' ), (int) $id, 'paid' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, admin screen.
	}

	/**
	 * Valid tickets of a date.
	 *
	 * @param int $id Date.
	 * @return int
	 */
	private static function valid_tickets( $id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE occurrence_id = %d AND status = %s', ARNSMESU_Events_Schema::table( 'tickets' ), (int) $id, 'valid' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, admin screen.
	}

	/**
	 * Whether a date is the first (single) date of its event.
	 *
	 * @param array $date Date.
	 * @return bool
	 */
	private static function first_of_event( array $date ) {
		global $wpdb;
		return (int) $date['id'] === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN( id ) FROM %i WHERE event_id = %d', ARNSMESU_Events_Schema::table( 'occurrences' ), (int) $date['event_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
	}
}
