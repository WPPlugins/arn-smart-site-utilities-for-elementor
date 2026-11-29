<?php
/**
 * Events: the attendee list of a date and its CSV (bilet-e/ONERI.md K12), the Attendees tab
 * of the Events screen (ARNSMESU_Events_Admin).
 *
 * - The list: a date to choose (coming dates first), search by name or e-mail address,
 *   ticket type, checked in or not, ticket status; one row per ticket with its order;
 *   the places sold and held per type. Paged.
 * - Row actions (POST, own nonce, arnvx_manage_events): send the ticket e-mail again (a
 *   new page link, the same QR codes) and cancel a free registration (its places go
 *   back). A paid order is cancelled or refunded in WooCommerce, which lets its places go.
 * - The CSV (admin-post.php?action=arnsmesu_tk_csv, nonce, arnvx_manage_events): name,
 *   e-mail, ticket type, code, ticket status, check-in time, order and order status. A
 *   cell starting with =, +, -, @, a tab or a carriage return gets a leading apostrophe,
 *   so a spreadsheet does not run it as a formula.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Attendees {

	/** admin-post action of the CSV download. */
	const CSV_ACTION = 'arnsmesu_tk_csv';

	/** Rows per page. */
	const PER_PAGE = 50;

	/**
	 * The Attendees tab.
	 *
	 * @return void
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters of the list.
		$dates      = self::dates();
		$occurrence = isset( $_GET['occurrence'] ) ? absint( wp_unslash( $_GET['occurrence'] ) ) : ( $dates ? (int) $dates[0]['id'] : 0 );
		$filters    = array(
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'type'   => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '',
			'in'     => isset( $_GET['in'] ) ? sanitize_key( wp_unslash( $_GET['in'] ) ) : '',
			'status' => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'valid',
		);
		$page       = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $dates ) {
			echo '<div class="arnsmesu-panel arnsmesu-tk-card"><p>' . esc_html__( 'No event has a date yet. Add an event with a start date and tickets.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
			return;
		}
		$date  = ARNSMESU_Events_Occurrences::get( $occurrence );
		$date  = $date ? $date : ARNSMESU_Events_Occurrences::get( (int) $dates[0]['id'] );
		$found = self::query( (int) $date['id'], $filters, $page );
		$back  = ARNSMESU_Events_Admin::url( array_merge( array( 'tab' => 'attendees', 'occurrence' => (int) $date['id'], 'paged' => $page ), array_filter( $filters ) ) );
		$types = ARNSMESU_Events_Post_Types::stored_types( (int) $date['event_id'] );
		$rows  = ARNSMESU_Events_Stock::rows( (int) $date['id'] );
		?>
		<div class="arnsmesu-panel arnsmesu-tk-card arnsmesu-tk-filters">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( ARNSMESU_Events_Admin::PAGE ); ?>">
				<input type="hidden" name="tab" value="attendees">
				<label><span><?php esc_html_e( 'Date', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="occurrence">
						<?php foreach ( $dates as $option ) : ?>
							<option value="<?php echo esc_attr( (string) $option['id'] ); ?>" <?php selected( (int) $option['id'], (int) $date['id'] ); ?>><?php echo esc_html( self::date_name( $option ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><span><?php esc_html_e( 'Search', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Name or e-mail', 'arn-smart-site-utilities-for-elementor' ); ?>">
				</label>
				<label><span><?php esc_html_e( 'Ticket type', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="type">
						<option value=""><?php esc_html_e( 'All', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( $types as $key => $type ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $filters['type'] ); ?>><?php echo esc_html( $type['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><span><?php esc_html_e( 'Check-in', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="in">
						<option value=""><?php esc_html_e( 'All', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="yes" <?php selected( 'yes', $filters['in'] ); ?>><?php esc_html_e( 'Checked in', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="no" <?php selected( 'no', $filters['in'] ); ?>><?php esc_html_e( 'Not checked in', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					</select>
				</label>
				<label><span><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="status">
						<option value="valid" <?php selected( 'valid', $filters['status'] ); ?>><?php esc_html_e( 'Valid', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="cancelled" <?php selected( 'cancelled', $filters['status'] ); ?>><?php esc_html_e( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="all" <?php selected( 'all', $filters['status'] ); ?>><?php esc_html_e( 'All', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					</select>
				</label>
				<button type="submit" class="button"><?php esc_html_e( 'Show', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<a class="button" href="<?php echo esc_url( self::csv_url( (int) $date['id'] ) ); ?>"><?php esc_html_e( 'Download CSV', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</form>
			<p class="description">
				<?php
				echo esc_html( self::date_name( $date ) );
				foreach ( array_merge( array( '' => array( 'name' => __( 'All tickets', 'arn-smart-site-utilities-for-elementor' ) ) ), $types ) as $key => $type ) {
					if ( isset( $rows[ $key ] ) ) {
						$cap = null === $rows[ $key ]['cap'] ? __( 'no limit', 'arn-smart-site-utilities-for-elementor' ) : (string) $rows[ $key ]['cap'];
						/* translators: 1: ticket type, 2: places taken (sold and held), 3: places. */
						echo ' · ' . esc_html( sprintf( __( '%1$s: %2$d of %3$s taken', 'arn-smart-site-utilities-for-elementor' ), $type['name'], $rows[ $key ]['taken'], $cap ) );
					}
				}
				?>
			</p>
		</div>
		<div class="arnsmesu-panel arnsmesu-tk-card arnsmesu-tk-list">
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'E-mail', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Ticket type', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Code', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Checked in', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Order', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $found['rows'] ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'No tickets match.', 'arn-smart-site-utilities-for-elementor' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $found['rows'] as $ticket ) : ?>
						<tr>
							<td><?php echo esc_html( '' !== (string) $ticket['holder_name'] ? (string) $ticket['holder_name'] : __( '(erased)', 'arn-smart-site-utilities-for-elementor' ) ); ?></td>
							<td><?php echo esc_html( (string) $ticket['holder_email'] ); ?></td>
							<td><?php echo esc_html( (string) $ticket['type_name'] ); ?></td>
							<td><code><?php echo esc_html( ARNSMESU_Events_Tickets::code( $ticket ) ); ?></code></td>
							<td><?php echo esc_html( self::status_label( (string) $ticket['status'] ) ); ?></td>
							<td><?php echo esc_html( self::checked_in( $ticket, $date ) ); ?></td>
							<td>
								<?php
								/* translators: 1: ticket order number, 2: order status. */
								echo esc_html( sprintf( __( '#%1$d (%2$s)', 'arn-smart-site-utilities-for-elementor' ), (int) $ticket['order_id'], self::order_status_label( (string) $ticket['order_status'] ) ) );
								$wc = (int) $ticket['wc_order_id'] && function_exists( 'wc_get_order' ) ? wc_get_order( (int) $ticket['wc_order_id'] ) : null;
								if ( $wc ) {
									echo ' <a href="' . esc_url( $wc->get_edit_order_url() ) . '">' . esc_html__( 'WooCommerce order', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
								}
								?>
							</td>
							<td class="arnsmesu-tk-actions">
								<?php if ( 'valid' === $ticket['status'] && in_array( $ticket['order_status'], ARNSMESU_Events_Orders::ISSUED, true ) ) : ?>
									<?php self::action_button( 'resend', array( 'order' => (int) $ticket['order_id'] ), __( 'Send e-mail again', 'arn-smart-site-utilities-for-elementor' ), $back ); ?>
									<?php if ( 'free' === $ticket['order_status'] ) : ?>
										<?php self::action_button( 'cancel_order', array( 'order' => (int) $ticket['order_id'] ), __( 'Cancel registration', 'arn-smart-site-utilities-for-elementor' ), $back ); ?>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php self::pages( $found['total'], $page, $back ); ?>
		</div>
		<?php
	}

	/**
	 * A change of the tab (ARNSMESU_Events_Admin::handle(), nonce and capability checked).
	 *
	 * @param string $do    Action.
	 * @param array  $input Posted fields (unslashed).
	 * @return string|WP_Error The notice.
	 */
	public static function handle( $do, array $input ) {
		$order_id = isset( $input['order'] ) ? absint( $input['order'] ) : 0;
		switch ( $do ) {
			case 'resend':
				$row = ARNSMESU_Events_Orders::get( $order_id, true );
				if ( ! $row || ! in_array( $row['status'], ARNSMESU_Events_Orders::ISSUED, true ) ) {
					return new WP_Error( 'tickets_admin', __( 'This order has no tickets to send.', 'arn-smart-site-utilities-for-elementor' ) );
				}
				return ARNSMESU_Events_Emails::send_tickets( $order_id, ARNSMESU_Events_Page::new_link( $order_id ) )
					? __( 'The ticket e-mail was sent again.', 'arn-smart-site-utilities-for-elementor' )
					: new WP_Error( 'tickets_admin', __( 'The ticket e-mail could not be sent.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'cancel_order':
				return ARNSMESU_Events_Orders::cancel( $order_id, array( 'free' ) )
					? __( 'The registration was cancelled and its places are free again.', 'arn-smart-site-utilities-for-elementor' )
					: new WP_Error( 'tickets_admin', __( 'Only a free registration can be cancelled here. Cancel or refund a paid order in WooCommerce.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return new WP_Error( 'tickets_admin', __( 'Unknown action.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * admin-post: the CSV of a date's attendees (nonce, capability).
	 *
	 * @return void
	 */
	public static function download_csv() {
		$occurrence = isset( $_GET['occurrence'] ) ? absint( wp_unslash( $_GET['occurrence'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked on the next line.
		if ( ! ARNSMESU_Events::can_manage() || ! check_admin_referer( self::CSV_ACTION . '_' . $occurrence ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		$date = ARNSMESU_Events_Occurrences::get( $occurrence );
		if ( ! $date ) {
			wp_die( esc_html__( 'This date no longer exists.', 'arn-smart-site-utilities-for-elementor' ), 404 );
		}
		$slug = sanitize_title( get_post_field( 'post_name', (int) $date['event_id'] ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="attendees-' . ( '' !== $slug ? $slug : 'event' ) . '-' . gmdate( 'Y-m-d', strtotime( $date['start_local'] . ' UTC' ) ) . '.csv"' );
		echo self::csv( (int) $date['id'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, every cell passed through cell().
		exit;
	}

	/**
	 * The CSV text of a date (UTF-8 with its byte order mark, so spreadsheets read the letters).
	 *
	 * @param int $occurrence_id Date.
	 * @return string
	 */
	public static function csv( $occurrence_id ) {
		$date   = ARNSMESU_Events_Occurrences::get( $occurrence_id );
		$lines  = array(
			array(
				__( 'Name', 'arn-smart-site-utilities-for-elementor' ),
				__( 'E-mail', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Ticket type', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Code', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Status', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Checked in', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Order', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Order status', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		$page   = 1;
		$filter = array(
			'search' => '',
			'type'   => '',
			'in'     => '',
			'status' => 'all',
		);
		do {
			$found = self::query( (int) $occurrence_id, $filter, $page, 500 );
			foreach ( $found['rows'] as $ticket ) {
				$lines[] = array(
					(string) $ticket['holder_name'],
					(string) $ticket['holder_email'],
					(string) $ticket['type_name'],
					ARNSMESU_Events_Tickets::code( $ticket ),
					self::status_label( (string) $ticket['status'] ),
					$date ? self::checked_in( $ticket, $date ) : '',
					(string) (int) $ticket['order_id'],
					self::order_status_label( (string) $ticket['order_status'] ),
				);
			}
			++$page;
		} while ( count( $found['rows'] ) === 500 );

		$out = "\xEF\xBB\xBF";
		foreach ( $lines as $line ) {
			$out .= implode( ',', array_map( array( __CLASS__, 'cell' ), $line ) ) . "\r\n";
		}
		return $out;
	}

	/**
	 * One CSV cell: quoted, inner quotes doubled, a formula start defused with an apostrophe.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	public static function cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			$value = "'" . $value;
		}
		return '"' . str_replace( '"', '""', $value ) . '"';
	}

	/**
	 * The download address of a date's CSV.
	 *
	 * @param int $occurrence_id Date.
	 * @return string
	 */
	public static function csv_url( $occurrence_id ) {
		return wp_nonce_url( add_query_arg( array( 'action' => self::CSV_ACTION, 'occurrence' => (int) $occurrence_id ), admin_url( 'admin-post.php' ) ), self::CSV_ACTION . '_' . (int) $occurrence_id );
	}

	/**
	 * The dates to choose from: coming ones first (earliest first), then past ones (latest first).
	 *
	 * @return array[]
	 */
	public static function dates() {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY ( end_utc < %s ) ASC, CASE WHEN end_utc < %s THEN 0 ELSE UNIX_TIMESTAMP( start_utc ) END ASC, start_utc DESC LIMIT 200', ARNSMESU_Events_Schema::table( 'occurrences' ), $now, $now ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, admin screen.
	}

	/**
	 * A date as the list names it: the event and the date.
	 *
	 * @param array $date Date.
	 * @return string
	 */
	public static function date_name( array $date ) {
		$status = 'scheduled' === $date['status'] ? '' : ' (' . self::date_status_label( (string) $date['status'] ) . ')';
		return wp_strip_all_tags( get_the_title( (int) $date['event_id'] ) ) . ' · ' . ARNSMESU_Events_Occurrences::label( $date ) . $status;
	}

	/**
	 * The name of a date's status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function date_status_label( $status ) {
		$labels = array(
			'scheduled' => __( 'Scheduled', 'arn-smart-site-utilities-for-elementor' ),
			'cancelled' => __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ),
			'postponed' => __( 'Postponed', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * The tickets of a date with their orders.
	 *
	 * @param int   $occurrence_id Date.
	 * @param array $filters       search, type, in (yes|no|''), status (valid|cancelled|all).
	 * @param int   $page          Page (from 1).
	 * @param int   $per_page      Rows per page.
	 * @return array rows, total.
	 */
	private static function query( $occurrence_id, array $filters, $page, $per_page = self::PER_PAGE ) {
		global $wpdb;
		$where  = array( 't.occurrence_id = %d' );
		$values = array( (int) $occurrence_id );
		if ( '' !== $filters['search'] ) {
			$like     = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$where[]  = '( t.holder_name LIKE %s OR t.holder_email LIKE %s )';
			$values[] = $like;
			$values[] = $like;
		}
		if ( '' !== $filters['type'] ) {
			$where[]  = 't.type_key = %s';
			$values[] = $filters['type'];
		}
		if ( 'yes' === $filters['in'] ) {
			$where[] = 't.checked_in_utc IS NOT NULL';
		} elseif ( 'no' === $filters['in'] ) {
			$where[] = 't.checked_in_utc IS NULL';
		}
		if ( in_array( $filters['status'], ARNSMESU_Events_Tickets::STATUSES, true ) ) {
			$where[]  = 't.status = %s';
			$values[] = $filters['status'];
		}
		$tables = array( ARNSMESU_Events_Schema::table( 'tickets' ), ARNSMESU_Events_Schema::table( 'orders' ) );
		$sql    = 'FROM %i t INNER JOIN %i o ON o.id = t.order_id WHERE ' . implode( ' AND ', $where );
		$total  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) ' . $sql, array_merge( $tables, $values ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above; own tables.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT t.*, o.status AS order_status, o.wc_order_id ' . $sql . ' ORDER BY t.id ASC LIMIT %d OFFSET %d', array_merge( $tables, $values, array( (int) $per_page, ( max( 1, (int) $page ) - 1 ) * (int) $per_page ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above; own tables.
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * The check-in time of a ticket in the date's time zone, '' when not checked in.
	 *
	 * @param array $ticket Ticket.
	 * @param array $date   Date.
	 * @return string
	 */
	private static function checked_in( array $ticket, array $date ) {
		if ( empty( $ticket['checked_in_utc'] ) ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $ticket['checked_in_utc'] . ' UTC' ), ARNSMESU_Events_Occurrences::zone( $date ) );
	}

	/**
	 * The name of a ticket status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	private static function status_label( $status ) {
		return 'cancelled' === $status ? __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ) : __( 'Valid', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The name of an order status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	private static function order_status_label( $status ) {
		$labels = array(
			'pending'   => __( 'Held, waiting for payment', 'arn-smart-site-utilities-for-elementor' ),
			'paid'      => __( 'Paid', 'arn-smart-site-utilities-for-elementor' ),
			'free'      => __( 'Free registration', 'arn-smart-site-utilities-for-elementor' ),
			'cancelled' => __( 'Cancelled', 'arn-smart-site-utilities-for-elementor' ),
			'expired'   => __( 'Hold ran out', 'arn-smart-site-utilities-for-elementor' ),
			'refunded'  => __( 'Refunded', 'arn-smart-site-utilities-for-elementor' ),
			'oversold'  => __( 'Paid, no places left', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * One row action: a small POST form.
	 *
	 * @param string $do     Action.
	 * @param array  $fields Hidden fields.
	 * @param string $label  Button text.
	 * @param string $back   Address after the change.
	 * @return void
	 */
	private static function action_button( $do, array $fields, $label, $back ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		ARNSMESU_Events_Admin::form_fields( $do, $back );
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		echo '<button type="submit" class="button button-small">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * The page links of the list.
	 *
	 * @param int    $total Rows.
	 * @param int    $page  Current page.
	 * @param string $base  Address of the list.
	 * @return void
	 */
	private static function pages( $total, $page, $base ) {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages <= 1 ) {
			return;
		}
		echo '<nav class="arnsmesu-tk-pages" aria-label="' . esc_attr__( 'Pages', 'arn-smart-site-utilities-for-elementor' ) . '">';
		for ( $n = 1; $n <= $pages; $n++ ) {
			if ( $n === $page ) {
				echo '<span class="button button-small" aria-current="page">' . (int) $n . '</span> ';
			} else {
				echo '<a class="button button-small" href="' . esc_url( add_query_arg( 'paged', $n, $base ) ) . '">' . (int) $n . '</a> ';
			}
		}
		echo '</nav>';
	}
}
