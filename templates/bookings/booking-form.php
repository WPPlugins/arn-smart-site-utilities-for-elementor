<?php
/**
 * Bookings: the visitor's booking form (ARNSMESU_Bookings_Front::render()).
 *
 * Steps: service, date, time, the visitor's details, then the confirmation. The
 * steps after the first are hidden until the one before is answered
 * (assets/js/bookings-front.js); the lists of days and times keep their height
 * while they load. Without JavaScript the <noscript> text says how to book instead.
 * A group service carries data-capacity: the details step asks how many people
 * come (1 to its capacity, at most the seats left of the chosen time). A tour and
 * its departures (data-kind "tour", ARNSMESU_Bookings_Rest::catalog()) are a
 * booking, not an appointment: a form of tours only says so; a list of both kinds
 * prints both texts (data-wording) and the tour's button (data-tour-label), and the
 * script shows the chosen service's. The heading is worded the same way
 * (tour_heading: the tour's words of the widget's default heading).
 * The dates are the days with free times, two weeks at a time, or (view "month")
 * a month calendar: a grid whose head names the weekdays from the site's first
 * day of the week (data-week-start); the script draws the days of a month into
 * its body.
 *
 * @var array $arnsmesu_booking id, services, fixed, heading, tour_heading, wording (appointment, tour or mixed), button,
 *                              tour_label, privacy, honeypot, view (days or month), weekdays (of the month calendar:
 *                              day, short, long).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_id    = $arnsmesu_booking['id'];
$arnsmesu_fixed = $arnsmesu_booking['fixed'];

/**
 * A service's name with its length and, while payments are active, its price.
 *
 * @param array $service Service from ARNSMESU_Bookings_Rest::catalog().
 * @return string Plain text.
 */
$arnsmesu_service_text = static function ( array $service ) {
	/* translators: %d: length of an appointment in minutes. */
	$text = $service['name'] . ' · ' . sprintf( _n( '%d minute', '%d minutes', $service['duration'], 'arn-smart-site-utilities-for-elementor' ), $service['duration'] );
	return '' === $service['price'] ? $text : $text . ' · ' . $service['price'];
};

/**
 * Prints a text in the words of the form's services: an appointment's, or a tour's (a
 * booking). A list of both kinds prints both, the tour's hidden; the script shows the
 * chosen service's. The same text for both is printed once.
 *
 * @param string $appointment Escaped HTML of an appointment.
 * @param string $tour        Escaped HTML of a tour.
 * @return void
 */
$arnsmesu_worded = static function ( $appointment, $tour ) use ( $arnsmesu_booking ) {
	if ( 'mixed' !== $arnsmesu_booking['wording'] || $appointment === $tour ) {
		echo 'tour' === $arnsmesu_booking['wording'] ? $tour : $appointment; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
		return;
	}
	echo '<span data-wording="appointment">' . $appointment . '</span><span data-wording="tour" hidden>' . $tour . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller.
};

$arnsmesu_groups = (bool) array_filter( wp_list_pluck( $arnsmesu_booking['services'], 'group' ) );
?>
<div class="arnsmesu-booking" id="<?php echo esc_attr( $arnsmesu_id ); ?>">
	<?php if ( '' !== trim( $arnsmesu_booking['heading'] ) ) : ?>
		<h2 class="arnsmesu-booking__heading"><?php $arnsmesu_worded( esc_html( $arnsmesu_booking['heading'] ), esc_html( $arnsmesu_booking['tour_heading'] ) ); ?></h2>
	<?php endif; ?>

	<noscript>
		<p class="arnsmesu-booking__noscript"><?php $arnsmesu_worded( esc_html__( 'Online booking needs JavaScript. Please turn it on in your browser, or contact us to book an appointment.', 'arn-smart-site-utilities-for-elementor' ), esc_html__( 'Online booking needs JavaScript. Please turn it on in your browser, or contact us to book.', 'arn-smart-site-utilities-for-elementor' ) ); ?></p>
	</noscript>

	<form class="arnsmesu-booking__form" novalidate>
		<fieldset class="arnsmesu-booking__step" data-step="service">
			<legend class="arnsmesu-booking__legend"><?php esc_html_e( 'Service', 'arn-smart-site-utilities-for-elementor' ); ?></legend>

			<?php if ( null === $arnsmesu_fixed ) : ?>
				<div class="arnsmesu-booking__field">
					<label class="arnsmesu-booking__label" for="<?php echo esc_attr( $arnsmesu_id . '-service' ); ?>"><?php esc_html_e( 'Service', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<select class="arnsmesu-booking__control" id="<?php echo esc_attr( $arnsmesu_id . '-service' ); ?>" name="service" data-service>
						<option value=""><?php esc_html_e( 'Choose a service', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( $arnsmesu_booking['services'] as $arnsmesu_service ) : ?>
							<option value="<?php echo esc_attr( (string) $arnsmesu_service['id'] ); ?>"<?php echo $arnsmesu_service['group'] ? ' data-capacity="' . esc_attr( (string) $arnsmesu_service['capacity'] ) . '"' : ''; ?><?php echo 'tour' === $arnsmesu_service['kind'] ? ' data-kind="tour"' : ''; ?>><?php echo esc_html( $arnsmesu_service_text( $arnsmesu_service ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			<?php else : ?>
				<p class="arnsmesu-booking__fixed"><?php echo esc_html( $arnsmesu_service_text( $arnsmesu_fixed ) ); ?></p>
				<input type="hidden" name="service" value="<?php echo esc_attr( (string) $arnsmesu_fixed['id'] ); ?>" data-service<?php echo $arnsmesu_fixed['group'] ? ' data-capacity="' . esc_attr( (string) $arnsmesu_fixed['capacity'] ) . '"' : ''; ?><?php echo 'tour' === $arnsmesu_fixed['kind'] ? ' data-kind="tour"' : ''; ?>>
			<?php endif; ?>
		</fieldset>

		<fieldset class="arnsmesu-booking__step" data-step="date" hidden>
			<legend class="arnsmesu-booking__legend"><?php esc_html_e( 'Date', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
			<?php if ( 'month' === $arnsmesu_booking['view'] ) : ?>
				<div class="arnsmesu-booking__month">
					<div class="arnsmesu-booking__month-head">
						<button type="button" class="arnsmesu-booking__link" data-month-previous aria-disabled="true"><?php esc_html_e( 'Previous month', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						<p class="arnsmesu-booking__month-title" id="<?php echo esc_attr( $arnsmesu_id . '-month' ); ?>" data-month-title></p>
						<button type="button" class="arnsmesu-booking__link" data-month-next aria-disabled="true"><?php esc_html_e( 'Next month', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					</div>
					<table class="arnsmesu-booking__calendar" role="grid" aria-labelledby="<?php echo esc_attr( $arnsmesu_id . '-month' ); ?>" data-calendar data-week-start="<?php echo esc_attr( (string) $arnsmesu_booking['weekdays'][0]['day'] ); ?>">
						<thead>
							<tr>
								<?php foreach ( $arnsmesu_booking['weekdays'] as $arnsmesu_weekday ) : ?>
									<th scope="col" abbr="<?php echo esc_attr( $arnsmesu_weekday['long'] ); ?>"><?php echo esc_html( $arnsmesu_weekday['short'] ); ?></th>
								<?php endforeach; ?>
							</tr>
						</thead>
						<tbody></tbody>
					</table>
				</div>
			<?php else : ?>
				<div class="arnsmesu-booking__choices arnsmesu-booking__choices--days" data-days></div>
			<?php endif; ?>
			<div class="arnsmesu-booking__pager">
				<?php /* Its text, with the day, comes from the free times (bookings-front.js). */ ?>
				<button type="button" class="arnsmesu-booking__link" data-first hidden></button>
				<?php if ( 'month' !== $arnsmesu_booking['view'] ) : ?>
					<button type="button" class="arnsmesu-booking__link" data-earlier hidden><?php esc_html_e( 'Earlier dates', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<button type="button" class="arnsmesu-booking__link" data-later hidden><?php esc_html_e( 'Later dates', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<?php endif; ?>
			</div>
		</fieldset>

		<fieldset class="arnsmesu-booking__step" data-step="time" hidden>
			<legend class="arnsmesu-booking__legend"><?php esc_html_e( 'Time', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
			<div class="arnsmesu-booking__parts" data-times></div>
		</fieldset>

		<fieldset class="arnsmesu-booking__step" data-step="details" hidden>
			<legend class="arnsmesu-booking__legend"><?php esc_html_e( 'Your details', 'arn-smart-site-utilities-for-elementor' ); ?></legend>

			<?php if ( $arnsmesu_groups ) : ?>
				<div class="arnsmesu-booking__field" data-field="seats" hidden>
					<label class="arnsmesu-booking__label" for="<?php echo esc_attr( $arnsmesu_id . '-seats' ); ?>"><?php esc_html_e( 'People', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input class="arnsmesu-booking__control" id="<?php echo esc_attr( $arnsmesu_id . '-seats' ); ?>" name="seats" type="number" inputmode="numeric" min="1" value="1" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-seats-error' ); ?>">
					<p class="arnsmesu-booking__error" id="<?php echo esc_attr( $arnsmesu_id . '-seats-error' ); ?>" hidden></p>
				</div>
			<?php endif; ?>

			<div class="arnsmesu-booking__field" data-field="name">
				<label class="arnsmesu-booking__label" for="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>"><?php esc_html_e( 'Name', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-booking__required" aria-hidden="true">*</span></label>
				<input class="arnsmesu-booking__control" id="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>" name="name" type="text" autocomplete="name" maxlength="190" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-name-error' ); ?>">
				<p class="arnsmesu-booking__error" id="<?php echo esc_attr( $arnsmesu_id . '-name-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-booking__field" data-field="email">
				<label class="arnsmesu-booking__label" for="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>"><?php esc_html_e( 'E-mail', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-booking__required" aria-hidden="true">*</span></label>
				<input class="arnsmesu-booking__control" id="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>" name="email" type="email" autocomplete="email" maxlength="190" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-email-error' ); ?>">
				<p class="arnsmesu-booking__error" id="<?php echo esc_attr( $arnsmesu_id . '-email-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-booking__field" data-field="phone">
				<label class="arnsmesu-booking__label" for="<?php echo esc_attr( $arnsmesu_id . '-phone' ); ?>"><?php esc_html_e( 'Phone', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input class="arnsmesu-booking__control" id="<?php echo esc_attr( $arnsmesu_id . '-phone' ); ?>" name="phone" type="tel" autocomplete="tel" maxlength="40" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-phone-error' ); ?>">
				<p class="arnsmesu-booking__error" id="<?php echo esc_attr( $arnsmesu_id . '-phone-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-booking__field arnsmesu-booking__field--check" data-field="consent">
				<input class="arnsmesu-booking__check" id="<?php echo esc_attr( $arnsmesu_id . '-consent' ); ?>" name="consent" type="checkbox" value="1" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-consent-error' ); ?>">
				<label for="<?php echo esc_attr( $arnsmesu_id . '-consent' ); ?>">
					<?php if ( '' !== $arnsmesu_booking['privacy'] ) : ?>
						<?php
						$arnsmesu_link = array(
							'a' => array(
								'href'   => true,
								'target' => true,
								'rel'    => true,
							),
						);
						$arnsmesu_worded(
							wp_kses(
								sprintf(
									/* translators: %s: address of the privacy policy page. */
									__( 'I agree that my details are used for this appointment, as the <a href="%s" target="_blank" rel="noopener">privacy policy</a> describes.', 'arn-smart-site-utilities-for-elementor' ),
									esc_url( $arnsmesu_booking['privacy'] )
								),
								$arnsmesu_link
							),
							wp_kses(
								sprintf(
									/* translators: %s: address of the privacy policy page. */
									__( 'I agree that my details are used for this booking, as the <a href="%s" target="_blank" rel="noopener">privacy policy</a> describes.', 'arn-smart-site-utilities-for-elementor' ),
									esc_url( $arnsmesu_booking['privacy'] )
								),
								$arnsmesu_link
							)
						);
						?>
					<?php else : ?>
						<?php $arnsmesu_worded( esc_html__( 'I agree that my details are used for this appointment.', 'arn-smart-site-utilities-for-elementor' ), esc_html__( 'I agree that my details are used for this booking.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php endif; ?>
					<?php if ( '' !== ARNSMESU_Bookings_Retention::consent_text( 'appointment' ) ) : ?>
						<?php $arnsmesu_worded( esc_html( ARNSMESU_Bookings_Retention::consent_text( 'appointment' ) ), esc_html( ARNSMESU_Bookings_Retention::consent_text( 'booking' ) ) ); ?>
					<?php endif; ?>
					<span class="arnsmesu-booking__required" aria-hidden="true">*</span>
				</label>
				<p class="arnsmesu-booking__error" id="<?php echo esc_attr( $arnsmesu_id . '-consent-error' ); ?>" hidden></p>
			</div>

			<div class="arnsmesu-booking__trap" aria-hidden="true">
				<label for="<?php echo esc_attr( $arnsmesu_id . '-trap' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input id="<?php echo esc_attr( $arnsmesu_id . '-trap' ); ?>" name="<?php echo esc_attr( $arnsmesu_booking['honeypot'] ); ?>" type="text" tabindex="-1" autocomplete="off" value="">
			</div>

			<button type="submit" class="arnsmesu-booking__submit"<?php echo '' !== $arnsmesu_booking['tour_label'] ? ' data-tour-label="' . esc_attr( $arnsmesu_booking['tour_label'] ) . '"' : ''; ?>><?php echo esc_html( $arnsmesu_booking['button'] ); ?></button>
		</fieldset>

		<p class="arnsmesu-booking__status" role="status" aria-live="polite" data-status></p>
	</form>

	<div class="arnsmesu-booking__done" tabindex="-1" data-done hidden>
		<p class="arnsmesu-booking__done-title" data-done-title></p>
		<p class="arnsmesu-booking__done-text" data-done-text></p>
		<p><a class="arnsmesu-booking__done-link" data-done-link hidden></a></p>
	</div>
</div>
