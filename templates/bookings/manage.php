<?php
/**
 * The visitor's appointment page (ARNSMESU_Bookings_Manage::route()).
 *
 * $arnsmesu_booking: row (place or null), notice (cancelled, late, inactive,
 * invalid or empty), action (form address), nonce, cancel (whether the cancel
 * button is shown: it also withdraws a stay request), stay (a stay's or a
 * rental's summary, ARNSMESU_Bookings_Stay::summary(); null for an
 * appointment: its dates, length, guests and total are shown instead of the
 * time), booking (whether the texts speak of a booking: a stay, a rental, a
 * transfer or a tour), pay_url (the "Pay now" link, '' for none).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_row     = $arnsmesu_booking['row'];
$arnsmesu_stay    = isset( $arnsmesu_booking['stay'] ) ? $arnsmesu_booking['stay'] : null;
$arnsmesu_pay     = isset( $arnsmesu_booking['pay_url'] ) ? (string) $arnsmesu_booking['pay_url'] : '';
$arnsmesu_booked  = ! empty( $arnsmesu_booking['booking'] );
$arnsmesu_notices = array(
	'cancelled' => $arnsmesu_booked ? __( 'Your booking has been cancelled.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Your appointment has been cancelled.', 'arn-smart-site-utilities-for-elementor' ),
	'late'      => $arnsmesu_booked ? __( 'This booking can no longer be cancelled online. Please contact us.', 'arn-smart-site-utilities-for-elementor' ) : __( 'This appointment can no longer be cancelled online. Please contact us.', 'arn-smart-site-utilities-for-elementor' ),
	'inactive'  => $arnsmesu_booked ? __( 'This booking is no longer active.', 'arn-smart-site-utilities-for-elementor' ) : __( 'This appointment is no longer active.', 'arn-smart-site-utilities-for-elementor' ),
	'invalid'   => __( 'This link is not valid any more. Please use the link in your latest message.', 'arn-smart-site-utilities-for-elementor' ),
);
?>
<main id="content" class="site-main arnsmesu-booking arnsmesu-booking-manage">
	<h1 class="arnsmesu-booking__heading"><?php echo esc_html( $arnsmesu_booked ? __( 'Your booking', 'arn-smart-site-utilities-for-elementor' ) : __( 'Your appointment', 'arn-smart-site-utilities-for-elementor' ) ); ?></h1>

	<?php if ( isset( $arnsmesu_notices[ $arnsmesu_booking['notice'] ] ) ) : ?>
		<p class="arnsmesu-booking-manage__notice" role="<?php echo 'cancelled' === $arnsmesu_booking['notice'] ? 'status' : 'alert'; ?>">
			<?php echo esc_html( $arnsmesu_notices[ $arnsmesu_booking['notice'] ] ); ?>
		</p>
	<?php endif; ?>

	<?php if ( null !== $arnsmesu_row && null !== $arnsmesu_stay ) : ?>
		<?php
		$arnsmesu_night  = 'night' === $arnsmesu_stay['unit'];
		$arnsmesu_moment = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$arnsmesu_what   = '' !== $arnsmesu_stay['resource'] && $arnsmesu_stay['resource'] !== $arnsmesu_stay['service'] ? $arnsmesu_stay['resource'] . ' – ' . $arnsmesu_stay['service'] : $arnsmesu_stay['service'];
		?>
		<dl class="arnsmesu-booking-manage__details">
			<?php if ( '' !== $arnsmesu_what ) : ?>
				<dt><?php esc_html_e( 'Unit', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
				<dd><?php echo esc_html( $arnsmesu_what ); ?></dd>
			<?php endif; ?>
			<dt><?php echo esc_html( $arnsmesu_night ? __( 'Check-in', 'arn-smart-site-utilities-for-elementor' ) : __( 'Pickup', 'arn-smart-site-utilities-for-elementor' ) ); ?></dt>
			<dd><?php echo esc_html( mysql2date( $arnsmesu_moment, $arnsmesu_stay['checkin'] . ':00' ) ); ?></dd>
			<dt><?php echo esc_html( $arnsmesu_night ? __( 'Check-out', 'arn-smart-site-utilities-for-elementor' ) : __( 'Return', 'arn-smart-site-utilities-for-elementor' ) ); ?></dt>
			<dd><?php echo esc_html( mysql2date( $arnsmesu_moment, $arnsmesu_stay['checkout'] . ':00' ) ); ?></dd>
			<dt><?php esc_html_e( 'Length', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php echo esc_html( ARNSMESU_Bookings_Stay_Rest::length( $arnsmesu_stay['unit'], $arnsmesu_stay['count'] ) ); ?></dd>
			<dt><?php esc_html_e( 'Guests', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd>
				<?php
				/* translators: 1: number of adults, 2: number of children. */
				echo esc_html( sprintf( __( 'Adults: %1$d, children: %2$d', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_stay['adults'], $arnsmesu_stay['children'] ) );
				?>
			</dd>
			<dt><?php esc_html_e( 'Total', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php echo esc_html( ARNSMESU_Bookings_Stay_Rest::money( $arnsmesu_stay['total'] ) ); ?></dd>
			<dt><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php echo esc_html( ARNSMESU_Bookings_Manage::state_label( $arnsmesu_row ) ); ?></dd>
		</dl>
	<?php elseif ( null !== $arnsmesu_row ) : ?>
		<dl class="arnsmesu-booking-manage__details">
			<?php if ( '' !== (string) $arnsmesu_row['service'] ) : ?>
				<dt><?php esc_html_e( 'Service', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
				<dd><?php echo esc_html( $arnsmesu_row['service'] ); ?></dd>
			<?php endif; ?>
			<dt><?php esc_html_e( 'Date and time', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd>
				<?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $arnsmesu_row['start_local'] ) ); ?>
				<?php echo esc_html( '(' . $arnsmesu_row['timezone'] . ')' ); ?>
			</dd>
			<dt><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php echo esc_html( ARNSMESU_Bookings_Manage::state_label( $arnsmesu_row ) ); ?></dd>
		</dl>
	<?php endif; ?>

	<?php if ( null !== $arnsmesu_row && '' !== $arnsmesu_pay ) : ?>
		<p><a class="arnsmesu-booking__submit" href="<?php echo esc_url( $arnsmesu_pay ); ?>"><?php esc_html_e( 'Pay now', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
	<?php endif; ?>

	<?php if ( null !== $arnsmesu_row && $arnsmesu_booking['cancel'] ) : ?>
		<form method="post" action="<?php echo esc_url( $arnsmesu_booking['action'] ); ?>">
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $arnsmesu_booking['nonce'] ); ?>">
			<button type="submit" class="arnsmesu-booking__submit"><?php echo esc_html( ARNSMESU_Bookings_Manage::cancel_label( $arnsmesu_row, $arnsmesu_booked ) ); ?></button>
		</form>
	<?php endif; ?>
</main>
