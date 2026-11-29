<?php
/**
 * Bookings: the transfer booking form (ARNSMESU_Bookings_Transfer_Front::booking()).
 *
 * Where from and where to (the "to" list keeps only the places a route joins
 * to the chosen "from", data-links), the pickup date and time and the
 * passengers. Once they are given the script asks for the route's price and
 * writes it into a region read out politely (aria-live), or why the time
 * cannot be booked, or, for a group larger than the price covers, that the
 * office answers with the vehicle and the price. Then the guest's details,
 * the privacy consent and the booking button ("Send request" while the site
 * takes requests or for such a group). A booking that needs a payment opens
 * the checkout; a confirmed booking or a request replaces the form with its
 * confirmation (focused). Without JavaScript the <noscript> text says how to
 * book instead. Every value is escaped.
 *
 * @var array $arnsmesu_transfer id, places, links, values, people, today, heading, button, request,
 *                                mode, privacy, honeypot.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_id     = $arnsmesu_transfer['id'];
$arnsmesu_values = $arnsmesu_transfer['values'];
$arnsmesu_ends   = array(
	'from' => __( 'From', 'arn-smart-site-utilities-for-elementor' ),
	'to'   => __( 'To', 'arn-smart-site-utilities-for-elementor' ),
);
$arnsmesu_first  = 'request' === $arnsmesu_transfer['mode'] ? $arnsmesu_transfer['request'] : $arnsmesu_transfer['button'];
?>
<div class="arnsmesu-transfer" id="<?php echo esc_attr( $arnsmesu_id ); ?>" data-links="<?php echo esc_attr( (string) wp_json_encode( (object) $arnsmesu_transfer['links'] ) ); ?>" data-button="<?php echo esc_attr( $arnsmesu_transfer['button'] ); ?>" data-request-button="<?php echo esc_attr( $arnsmesu_transfer['request'] ); ?>">
	<?php if ( '' !== trim( $arnsmesu_transfer['heading'] ) ) : ?>
		<h2 class="arnsmesu-transfer__heading"><?php echo esc_html( $arnsmesu_transfer['heading'] ); ?></h2>
	<?php endif; ?>

	<noscript>
		<p class="arnsmesu-transfer__noscript"><?php esc_html_e( 'Online booking needs JavaScript. Please turn it on in your browser, or contact us to book.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	</noscript>

	<form class="arnsmesu-transfer__form" novalidate>
		<fieldset class="arnsmesu-transfer__group">
			<legend class="arnsmesu-transfer__legend"><?php esc_html_e( 'Your trip', 'arn-smart-site-utilities-for-elementor' ); ?></legend>

			<div class="arnsmesu-transfer__row" data-field="route">
				<?php foreach ( $arnsmesu_ends as $arnsmesu_end => $arnsmesu_label ) : ?>
					<div class="arnsmesu-transfer__field">
						<label class="arnsmesu-transfer__label" for="<?php echo esc_attr( $arnsmesu_id . '-' . $arnsmesu_end ); ?>"><?php echo esc_html( $arnsmesu_label ); ?> <span class="arnsmesu-transfer__required" aria-hidden="true">*</span></label>
						<select class="arnsmesu-transfer__control" id="<?php echo esc_attr( $arnsmesu_id . '-' . $arnsmesu_end ); ?>" name="<?php echo esc_attr( $arnsmesu_end ); ?>" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-route-error' ); ?>">
							<option value=""><?php esc_html_e( 'Choose a place', 'arn-smart-site-utilities-for-elementor' ); ?></option>
							<?php foreach ( $arnsmesu_transfer['places'] as $arnsmesu_key => $arnsmesu_place ) : ?>
								<option value="<?php echo esc_attr( (string) $arnsmesu_key ); ?>"<?php selected( $arnsmesu_values[ $arnsmesu_end ], (string) $arnsmesu_key ); ?>><?php echo esc_html( $arnsmesu_place ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endforeach; ?>
				<p class="arnsmesu-transfer__error" id="<?php echo esc_attr( $arnsmesu_id . '-route-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-transfer__row" data-field="date">
				<div class="arnsmesu-transfer__field">
					<label class="arnsmesu-transfer__label" for="<?php echo esc_attr( $arnsmesu_id . '-date' ); ?>"><?php esc_html_e( 'Pickup date', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-transfer__required" aria-hidden="true">*</span></label>
					<input class="arnsmesu-transfer__control" id="<?php echo esc_attr( $arnsmesu_id . '-date' ); ?>" name="date" type="date" value="<?php echo esc_attr( $arnsmesu_values['date'] ); ?>" min="<?php echo esc_attr( $arnsmesu_transfer['today'] ); ?>" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-date-error' ); ?>">
				</div>
				<div class="arnsmesu-transfer__field">
					<label class="arnsmesu-transfer__label" for="<?php echo esc_attr( $arnsmesu_id . '-time' ); ?>"><?php esc_html_e( 'Pickup time', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-transfer__required" aria-hidden="true">*</span></label>
					<input class="arnsmesu-transfer__control" id="<?php echo esc_attr( $arnsmesu_id . '-time' ); ?>" name="time" type="time" value="<?php echo esc_attr( $arnsmesu_values['time'] ); ?>" step="900" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-date-error' ); ?>">
				</div>
				<p class="arnsmesu-transfer__error" id="<?php echo esc_attr( $arnsmesu_id . '-date-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-transfer__field" data-field="people">
				<label class="arnsmesu-transfer__label" for="<?php echo esc_attr( $arnsmesu_id . '-people' ); ?>"><?php esc_html_e( 'Passengers', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input class="arnsmesu-transfer__control" id="<?php echo esc_attr( $arnsmesu_id . '-people' ); ?>" name="people" type="number" inputmode="numeric" min="1" max="<?php echo esc_attr( (string) ARNSMESU_Bookings_Transfer::MAX_PEOPLE ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_transfer['people'] ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-people-help ' . $arnsmesu_id . '-people-error' ); ?>">
				<p class="arnsmesu-transfer__help" id="<?php echo esc_attr( $arnsmesu_id . '-people-help' ); ?>"><?php esc_html_e( 'For the way back, book a second trip.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<p class="arnsmesu-transfer__error" id="<?php echo esc_attr( $arnsmesu_id . '-people-error' ); ?>" hidden></p>
			</div>
		</fieldset>

		<div class="arnsmesu-transfer__price" aria-live="polite" aria-atomic="true" data-field="vehicle">
			<p class="arnsmesu-transfer__note" data-price-note><?php esc_html_e( 'Choose where from and where to, the date and the time to see the price.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<dl class="arnsmesu-transfer__lines" data-price-lines hidden></dl>
			<p class="arnsmesu-transfer__total" data-price-total hidden></p>
			<p class="arnsmesu-transfer__error" id="<?php echo esc_attr( $arnsmesu_id . '-vehicle-error' ); ?>" hidden></p>
		</div>

		<fieldset class="arnsmesu-transfer__group">
			<legend class="arnsmesu-transfer__legend"><?php esc_html_e( 'Your details', 'arn-smart-site-utilities-for-elementor' ); ?></legend>

			<div class="arnsmesu-transfer__field" data-field="name">
				<label class="arnsmesu-transfer__label" for="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>"><?php esc_html_e( 'Name', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-transfer__required" aria-hidden="true">*</span></label>
				<input class="arnsmesu-transfer__control" id="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>" name="name" type="text" autocomplete="name" maxlength="190" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-name-error' ); ?>">
				<p class="arnsmesu-transfer__error" id="<?php echo esc_attr( $arnsmesu_id . '-name-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-transfer__field" data-field="email">
				<label class="arnsmesu-transfer__label" for="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>"><?php esc_html_e( 'E-mail', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-transfer__required" aria-hidden="true">*</span></label>
				<input class="arnsmesu-transfer__control" id="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>" name="email" type="email" autocomplete="email" maxlength="190" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-email-error' ); ?>">
				<p class="arnsmesu-transfer__error" id="<?php echo esc_attr( $arnsmesu_id . '-email-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-transfer__field" data-field="phone">
				<label class="arnsmesu-transfer__label" for="<?php echo esc_attr( $arnsmesu_id . '-phone' ); ?>"><?php esc_html_e( 'Phone', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input class="arnsmesu-transfer__control" id="<?php echo esc_attr( $arnsmesu_id . '-phone' ); ?>" name="phone" type="tel" autocomplete="tel" maxlength="40" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-phone-help ' . $arnsmesu_id . '-phone-error' ); ?>">
				<p class="arnsmesu-transfer__help" id="<?php echo esc_attr( $arnsmesu_id . '-phone-help' ); ?>"><?php esc_html_e( 'We ask for your addresses and flight number in our answer.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<p class="arnsmesu-transfer__error" id="<?php echo esc_attr( $arnsmesu_id . '-phone-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-transfer__field arnsmesu-transfer__field--check" data-field="consent">
				<input class="arnsmesu-transfer__check" id="<?php echo esc_attr( $arnsmesu_id . '-consent' ); ?>" name="consent" type="checkbox" value="1" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-consent-error' ); ?>">
				<label for="<?php echo esc_attr( $arnsmesu_id . '-consent' ); ?>">
					<?php if ( '' !== $arnsmesu_transfer['privacy'] ) : ?>
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: address of the privacy policy page. */
								__( 'I agree that my details are used for this booking, as the <a href="%s" target="_blank" rel="noopener">privacy policy</a> describes.', 'arn-smart-site-utilities-for-elementor' ),
								esc_url( $arnsmesu_transfer['privacy'] )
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
					<span class="arnsmesu-transfer__required" aria-hidden="true">*</span>
				</label>
				<p class="arnsmesu-transfer__error" id="<?php echo esc_attr( $arnsmesu_id . '-consent-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-transfer__trap" aria-hidden="true">
				<label for="<?php echo esc_attr( $arnsmesu_id . '-trap' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input id="<?php echo esc_attr( $arnsmesu_id . '-trap' ); ?>" name="<?php echo esc_attr( $arnsmesu_transfer['honeypot'] ); ?>" type="text" tabindex="-1" autocomplete="off" value="">
			</div>

			<button type="submit" class="arnsmesu-transfer__submit" data-submit><?php echo esc_html( $arnsmesu_first ); ?></button>
		</fieldset>

		<p class="arnsmesu-transfer__status" role="status" aria-live="polite" data-status></p>
	</form>

	<div class="arnsmesu-transfer__done" tabindex="-1" data-done hidden>
		<p class="arnsmesu-transfer__done-title" data-done-title></p>
		<p class="arnsmesu-transfer__done-text" data-done-text></p>
		<p><a class="arnsmesu-transfer__done-link" data-done-link hidden></a></p>
	</div>
</div>
