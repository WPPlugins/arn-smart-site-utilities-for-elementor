<?php
/**
 * Bookings: the stay search (ARNSMESU_Bookings_Stay_Front::search()).
 *
 * A GET form to the results page: check-in and check-out (a rental: pickup and
 * return with their times), adults and children, and the kind when there are
 * several. It works without JavaScript; the script keeps the end date after
 * the start date, adds a range picker that fills both dates and moves the
 * adults and children into a guest window. Every value is escaped.
 *
 * @var array $arnsmesu_stay id, unit, action, hidden, heading, description, button, kinds, values, adults, today, stacked.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_id     = $arnsmesu_stay['id'];
$arnsmesu_values = $arnsmesu_stay['values'];
$arnsmesu_day    = 'day' === $arnsmesu_stay['unit'];
$arnsmesu_fields = $arnsmesu_day
	? array(
		array( ARNSMESU_Bookings_Stay_Front::ARG_PICKUP, __( 'Pickup date', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['pickup'], ARNSMESU_Bookings_Stay_Front::ARG_PICKUP_TIME, __( 'Pickup time', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['pickup_time'] ),
		array( ARNSMESU_Bookings_Stay_Front::ARG_RETURN, __( 'Return date', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['return'], ARNSMESU_Bookings_Stay_Front::ARG_RETURN_TIME, __( 'Return time', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['return_time'] ),
	)
	: array(
		array( ARNSMESU_Bookings_Stay_Front::ARG_CHECKIN, __( 'Check-in', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['checkin'], '', '', '' ),
		array( ARNSMESU_Bookings_Stay_Front::ARG_CHECKOUT, __( 'Check-out', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['checkout'], '', '', '' ),
	);
?>
<div class="arnsmesu-stay arnsmesu-stay-search<?php echo $arnsmesu_stay['stacked'] ? ' arnsmesu-stay-search--stacked' : ''; ?>" id="<?php echo esc_attr( $arnsmesu_id ); ?>">
	<?php if ( '' !== trim( $arnsmesu_stay['heading'] ) ) : ?>
		<h2 class="arnsmesu-stay__heading"><?php echo esc_html( $arnsmesu_stay['heading'] ); ?></h2>
	<?php endif; ?>
	<?php if ( '' !== trim( $arnsmesu_stay['description'] ) ) : ?>
		<p class="arnsmesu-stay__description"><?php echo esc_html( $arnsmesu_stay['description'] ); ?></p>
	<?php endif; ?>

	<form class="arnsmesu-stay-search__form" method="get" action="<?php echo esc_url( $arnsmesu_stay['action'] ); ?>" data-stay-search>
		<?php foreach ( $arnsmesu_stay['hidden'] as $arnsmesu_name => $arnsmesu_value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( (string) $arnsmesu_name ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_value ); ?>">
		<?php endforeach; ?>

		<?php foreach ( $arnsmesu_fields as $arnsmesu_index => $arnsmesu_field ) : ?>
			<div class="arnsmesu-stay__field">
				<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-date-' . $arnsmesu_index ); ?>"><?php echo esc_html( $arnsmesu_field[1] ); ?></label>
				<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-date-' . $arnsmesu_index ); ?>" type="date" name="<?php echo esc_attr( $arnsmesu_field[0] ); ?>" value="<?php echo esc_attr( $arnsmesu_field[2] ); ?>" min="<?php echo esc_attr( $arnsmesu_stay['today'] ); ?>" required data-stay-<?php echo 0 === $arnsmesu_index ? 'start' : 'end'; ?>>
			</div>
			<?php if ( '' !== $arnsmesu_field[3] ) : ?>
				<div class="arnsmesu-stay__field">
					<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-time-' . $arnsmesu_index ); ?>"><?php echo esc_html( $arnsmesu_field[4] ); ?></label>
					<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-time-' . $arnsmesu_index ); ?>" type="time" name="<?php echo esc_attr( $arnsmesu_field[3] ); ?>" value="<?php echo esc_attr( $arnsmesu_field[5] ); ?>" step="900" required>
				</div>
			<?php endif; ?>
		<?php endforeach; ?>

		<div class="arnsmesu-stay__field arnsmesu-stay__field--small">
			<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-adults' ); ?>"><?php esc_html_e( 'Adults', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-adults' ); ?>" type="number" inputmode="numeric" name="<?php echo esc_attr( ARNSMESU_Bookings_Stay_Front::ARG_ADULTS ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_stay['adults'] ); ?>" min="1" max="<?php echo esc_attr( (string) ARNSMESU_Bookings_Stay_Rest::MAX_GUESTS ); ?>" required data-stay-adults>
		</div>
		<div class="arnsmesu-stay__field arnsmesu-stay__field--small">
			<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-children' ); ?>"><?php esc_html_e( 'Children', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-children' ); ?>" type="number" inputmode="numeric" name="<?php echo esc_attr( ARNSMESU_Bookings_Stay_Front::ARG_CHILDREN ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_values['children'] ); ?>" min="0" max="<?php echo esc_attr( (string) ARNSMESU_Bookings_Stay_Rest::MAX_GUESTS ); ?>" data-stay-children>
		</div>

		<?php if ( $arnsmesu_stay['kinds'] ) : ?>
			<div class="arnsmesu-stay__field">
				<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-kind' ); ?>"><?php esc_html_e( 'Type', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<select class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-kind' ); ?>" name="<?php echo esc_attr( ARNSMESU_Bookings_Stay_Front::ARG_KIND ); ?>">
					<option value=""><?php esc_html_e( 'All', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					<?php foreach ( $arnsmesu_stay['kinds'] as $arnsmesu_kind => $arnsmesu_label ) : ?>
						<option value="<?php echo esc_attr( $arnsmesu_kind ); ?>"<?php selected( $arnsmesu_values['kind'], $arnsmesu_kind ); ?>><?php echo esc_html( $arnsmesu_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>

		<div class="arnsmesu-stay__actions">
			<button type="submit" class="arnsmesu-stay__submit"><?php echo esc_html( $arnsmesu_stay['button'] ); ?></button>
		</div>
	</form>
</div>
