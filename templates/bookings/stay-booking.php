<?php
/**
 * Bookings: a unit's booking form (ARNSMESU_Bookings_Stay_Front::booking()).
 *
 * The plan (when the unit has several), the dates (a rental: pickup and return
 * with their times), adults and children, then the price: the script asks the
 * quote route whenever one of them changes and writes the nights (or days)
 * and the total into a region read out politely (aria-live), or why the dates
 * cannot be booked. Then the guest's details, the privacy consent and the
 * booking button ("Send request" while the site takes requests). A booking
 * that needs a payment opens the checkout; a confirmed booking or a request
 * replaces the form with its confirmation (focused). The availability calendar
 * of the same unit on the page fills the dates (the event arnsmesu:stay-dates).
 * Without JavaScript the <noscript> text says how to book instead. Every value
 * is escaped.
 *
 * @var array $arnsmesu_stay id, resource, unit, plans, settings, values, adults, today, heading, button, request, privacy, honeypot.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_id       = $arnsmesu_stay['id'];
$arnsmesu_values   = $arnsmesu_stay['values'];
$arnsmesu_settings = $arnsmesu_stay['settings'];
$arnsmesu_day      = 'day' === $arnsmesu_stay['unit'];
$arnsmesu_first    = $arnsmesu_stay['plans'][0];
$arnsmesu_dates    = $arnsmesu_day
	? array(
		array( 'start', __( 'Pickup date', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['pickup'], __( 'Pickup time', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['pickup_time'] ),
		array( 'end', __( 'Return date', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['return'], __( 'Return time', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['return_time'] ),
	)
	: array(
		array( 'start', __( 'Check-in', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['checkin'], '', '' ),
		array( 'end', __( 'Check-out', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_values['checkout'], '', '' ),
	);
$arnsmesu_max      = static function ( $limit ) {
	return (string) ( $limit ? $limit : ARNSMESU_Bookings_Stay_Rest::MAX_GUESTS );
};
?>
<div class="arnsmesu-stay arnsmesu-stay-booking" id="<?php echo esc_attr( $arnsmesu_id ); ?>" data-resource="<?php echo esc_attr( (string) $arnsmesu_stay['resource'] ); ?>" data-unit="<?php echo esc_attr( $arnsmesu_stay['unit'] ); ?>" data-button="<?php echo esc_attr( $arnsmesu_stay['button'] ); ?>" data-request-button="<?php echo esc_attr( $arnsmesu_stay['request'] ); ?>">
	<?php if ( '' !== trim( $arnsmesu_stay['heading'] ) ) : ?>
		<h2 class="arnsmesu-stay__heading"><?php echo esc_html( $arnsmesu_stay['heading'] ); ?></h2>
	<?php endif; ?>

	<noscript>
		<p class="arnsmesu-stay__noscript"><?php esc_html_e( 'Online booking needs JavaScript. Please turn it on in your browser, or contact us to book.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	</noscript>

	<form class="arnsmesu-stay-booking__form" novalidate>
		<fieldset class="arnsmesu-stay__group">
			<legend class="arnsmesu-stay__legend"><?php echo esc_html( $arnsmesu_day ? __( 'Dates and times', 'arn-smart-site-utilities-for-elementor' ) : __( 'Your stay', 'arn-smart-site-utilities-for-elementor' ) ); ?></legend>

			<?php if ( count( $arnsmesu_stay['plans'] ) > 1 ) : ?>
				<div class="arnsmesu-stay__field">
					<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-plan' ); ?>"><?php esc_html_e( 'Rate', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<select class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-plan' ); ?>" name="service" data-plan>
						<?php foreach ( $arnsmesu_stay['plans'] as $arnsmesu_plan ) : ?>
							<option value="<?php echo esc_attr( (string) $arnsmesu_plan['id'] ); ?>"<?php echo $arnsmesu_plan['request'] ? ' data-request="1"' : ''; ?>><?php echo esc_html( $arnsmesu_plan['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php else : ?>
				<input type="hidden" name="service" value="<?php echo esc_attr( (string) $arnsmesu_first['id'] ); ?>" data-plan<?php echo $arnsmesu_first['request'] ? ' data-request="1"' : ''; ?>>
			<?php endif; ?>

			<div class="arnsmesu-stay-booking__dates" data-field="dates">
				<?php foreach ( $arnsmesu_dates as $arnsmesu_date ) : ?>
					<div class="arnsmesu-stay__field">
						<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-' . $arnsmesu_date[0] ); ?>"><?php echo esc_html( $arnsmesu_date[1] ); ?> <span class="arnsmesu-stay__required" aria-hidden="true">*</span></label>
						<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-' . $arnsmesu_date[0] ); ?>" type="date" value="<?php echo esc_attr( $arnsmesu_date[2] ); ?>" min="<?php echo esc_attr( $arnsmesu_stay['today'] ); ?>" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-dates-error' ); ?>" data-stay-<?php echo esc_attr( $arnsmesu_date[0] ); ?>>
					</div>
					<?php if ( $arnsmesu_day ) : ?>
						<div class="arnsmesu-stay__field">
							<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-' . $arnsmesu_date[0] . '-time' ); ?>"><?php echo esc_html( $arnsmesu_date[3] ); ?></label>
							<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-' . $arnsmesu_date[0] . '-time' ); ?>" type="time" value="<?php echo esc_attr( $arnsmesu_date[4] ); ?>" step="900" required data-stay-<?php echo esc_attr( $arnsmesu_date[0] ); ?>-time>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
				<p class="arnsmesu-stay__error" id="<?php echo esc_attr( $arnsmesu_id . '-dates-error' ); ?>" hidden></p>
			</div>
			<?php if ( ! $arnsmesu_day ) : ?>
				<p class="arnsmesu-stay__help">
					<?php
					/* translators: 1: check-in time, 2: check-out time. */
					echo esc_html( sprintf( __( 'Check-in from %1$s, check-out by %2$s.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_settings['checkin'], $arnsmesu_settings['checkout'] ) );
					?>
				</p>
			<?php endif; ?>

			<div class="arnsmesu-stay-booking__guests" data-field="guests">
				<div class="arnsmesu-stay__field arnsmesu-stay__field--small">
					<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-adults' ); ?>"><?php esc_html_e( 'Adults', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-adults' ); ?>" type="number" inputmode="numeric" name="adults" value="<?php echo esc_attr( (string) $arnsmesu_stay['adults'] ); ?>" min="1" max="<?php echo esc_attr( $arnsmesu_max( $arnsmesu_settings['max_adults'] ) ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-guests-error' ); ?>">
				</div>
				<div class="arnsmesu-stay__field arnsmesu-stay__field--small">
					<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-children' ); ?>"><?php esc_html_e( 'Children', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-children' ); ?>" type="number" inputmode="numeric" name="children" value="<?php echo esc_attr( (string) $arnsmesu_values['children'] ); ?>" min="0" max="<?php echo esc_attr( $arnsmesu_max( $arnsmesu_settings['max_children'] ) ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-guests-error' ); ?>">
				</div>
				<p class="arnsmesu-stay__error" id="<?php echo esc_attr( $arnsmesu_id . '-guests-error' ); ?>" hidden></p>
			</div>
		</fieldset>

		<div class="arnsmesu-stay-booking__price" aria-live="polite" aria-atomic="true" data-price>
			<p class="arnsmesu-stay-booking__price-note" data-price-note><?php esc_html_e( 'Choose your dates to see the price.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<dl class="arnsmesu-stay-booking__lines" data-price-lines hidden></dl>
			<p class="arnsmesu-stay-booking__total" data-price-total hidden></p>
		</div>

		<fieldset class="arnsmesu-stay__group">
			<legend class="arnsmesu-stay__legend"><?php esc_html_e( 'Your details', 'arn-smart-site-utilities-for-elementor' ); ?></legend>

			<div class="arnsmesu-stay__field" data-field="name">
				<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>"><?php esc_html_e( 'Name', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-stay__required" aria-hidden="true">*</span></label>
				<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>" name="name" type="text" autocomplete="name" maxlength="190" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-name-error' ); ?>">
				<p class="arnsmesu-stay__error" id="<?php echo esc_attr( $arnsmesu_id . '-name-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-stay__field" data-field="email">
				<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>"><?php esc_html_e( 'E-mail', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-stay__required" aria-hidden="true">*</span></label>
				<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>" name="email" type="email" autocomplete="email" maxlength="190" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-email-error' ); ?>">
				<p class="arnsmesu-stay__error" id="<?php echo esc_attr( $arnsmesu_id . '-email-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-stay__field" data-field="phone">
				<label class="arnsmesu-stay__label" for="<?php echo esc_attr( $arnsmesu_id . '-phone' ); ?>"><?php esc_html_e( 'Phone', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input class="arnsmesu-stay__control" id="<?php echo esc_attr( $arnsmesu_id . '-phone' ); ?>" name="phone" type="tel" autocomplete="tel" maxlength="40" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-phone-error' ); ?>">
				<p class="arnsmesu-stay__error" id="<?php echo esc_attr( $arnsmesu_id . '-phone-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-stay__field arnsmesu-stay__field--check" data-field="consent">
				<input class="arnsmesu-stay__check" id="<?php echo esc_attr( $arnsmesu_id . '-consent' ); ?>" name="consent" type="checkbox" value="1" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-consent-error' ); ?>">
				<label for="<?php echo esc_attr( $arnsmesu_id . '-consent' ); ?>">
					<?php if ( '' !== $arnsmesu_stay['privacy'] ) : ?>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: address of the privacy policy page. */
								__( 'I agree that my details are used for this booking, as the <a href="%s" target="_blank" rel="noopener">privacy policy</a> describes.', 'arn-smart-site-utilities-for-elementor' ),
								esc_url( $arnsmesu_stay['privacy'] )
							),
							array(
								'a' => array(
									'href'   => true,
									'target' => true,
									'rel'    => true,
								),
							)
						);
						?>
					<?php else : ?>
						<?php esc_html_e( 'I agree that my details are used for this booking.', 'arn-smart-site-utilities-for-elementor' ); ?>
					<?php endif; ?>
					<?php if ( '' !== ARNSMESU_Bookings_Retention::consent_text( 'booking' ) ) : ?>
						<?php echo esc_html( ARNSMESU_Bookings_Retention::consent_text( 'booking' ) ); ?>
					<?php endif; ?>
					<span class="arnsmesu-stay__required" aria-hidden="true">*</span>
				</label>
				<p class="arnsmesu-stay__error" id="<?php echo esc_attr( $arnsmesu_id . '-consent-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-stay__trap" aria-hidden="true">
				<label for="<?php echo esc_attr( $arnsmesu_id . '-trap' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input id="<?php echo esc_attr( $arnsmesu_id . '-trap' ); ?>" name="<?php echo esc_attr( $arnsmesu_stay['honeypot'] ); ?>" type="text" tabindex="-1" autocomplete="off" value="">
			</div>

			<button type="submit" class="arnsmesu-stay__submit" data-submit><?php echo esc_html( $arnsmesu_first['request'] ? $arnsmesu_stay['request'] : $arnsmesu_stay['button'] ); ?></button>
		</fieldset>

		<p class="arnsmesu-stay__status" role="status" aria-live="polite" data-status></p>
	</form>

	<div class="arnsmesu-stay__done" tabindex="-1" data-done hidden>
		<p class="arnsmesu-stay__done-title" data-done-title></p>
		<p class="arnsmesu-stay__done-text" data-done-text></p>
		<p><a class="arnsmesu-stay__done-link" data-done-link hidden></a></p>
	</div>
</div>
