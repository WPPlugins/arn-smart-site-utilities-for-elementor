<?php
/**
 * Events: the ticket box of an event (ARNSMESU_Events_Front::box()).
 *
 * $arnsmesu_tk: post_id, title, date (row or null), venue (line), types (on sale: key, name,
 * desc, price, price_txt, left, max_now, min, max, payable), open (true|WP_Error), sold_out,
 * pay (online payment available), id (element id), name, email (signed-in visitor), honeypot.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_tk_date   = $arnsmesu_tk['date'];
$arnsmesu_tk_closed = is_wp_error( $arnsmesu_tk['open'] );
$arnsmesu_tk_id     = $arnsmesu_tk['id'];
?>
<section class="arnsmesu-tk-box" id="<?php echo esc_attr( $arnsmesu_tk_id ); ?>" aria-labelledby="<?php echo esc_attr( $arnsmesu_tk_id . '-title' ); ?>">
	<h2 class="arnsmesu-tk-title" id="<?php echo esc_attr( $arnsmesu_tk_id . '-title' ); ?>"><?php echo esc_html( $arnsmesu_tk['title'] ); ?></h2>
	<?php if ( $arnsmesu_tk_date ) : ?>
		<p class="arnsmesu-tk-when">
			<span class="arnsmesu-tk-date"><?php echo esc_html( ARNSMESU_Events_Occurrences::label( $arnsmesu_tk_date ) ); ?></span>
			<?php if ( '' !== $arnsmesu_tk['venue'] ) : ?>
				<span class="arnsmesu-tk-venue"><?php echo esc_html( $arnsmesu_tk['venue'] ); ?></span>
			<?php endif; ?>
		</p>
		<?php if ( 'cancelled' === $arnsmesu_tk_date['status'] ) : ?>
			<p class="arnsmesu-tk-note is-cancelled"><?php esc_html_e( 'This date is cancelled.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php elseif ( 'postponed' === $arnsmesu_tk_date['status'] ) : ?>
			<p class="arnsmesu-tk-note"><?php esc_html_e( 'This event is postponed. The new date will be announced.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php endif; ?>
	<?php else : ?>
		<p class="arnsmesu-tk-note"><?php esc_html_e( 'The date of this event will be announced.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php endif; ?>

	<?php if ( $arnsmesu_tk_date && ! $arnsmesu_tk_closed && $arnsmesu_tk['sold_out'] ) : ?>
		<p class="arnsmesu-tk-note is-sold-out"><?php esc_html_e( 'Sold out', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php elseif ( $arnsmesu_tk_date && ! $arnsmesu_tk_closed && $arnsmesu_tk['types'] ) : ?>
		<form class="arnsmesu-tk-form" novalidate data-occurrence="<?php echo esc_attr( (string) (int) $arnsmesu_tk_date['id'] ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_tk_id . '-errors' ); ?>">
			<fieldset class="arnsmesu-tk-types">
				<legend><?php esc_html_e( 'Choose your tickets', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<?php foreach ( $arnsmesu_tk['types'] as $arnsmesu_tk_key => $arnsmesu_tk_type ) : ?>
					<?php
					$arnsmesu_tk_field = $arnsmesu_tk_id . '-qty-' . $arnsmesu_tk_key;
					$arnsmesu_tk_none  = 0 === $arnsmesu_tk_type['left'];
					$arnsmesu_tk_off   = $arnsmesu_tk_none || ! $arnsmesu_tk_type['payable'];
					?>
					<div class="arnsmesu-tk-type<?php echo $arnsmesu_tk_off ? ' is-off' : ''; ?>">
						<div class="arnsmesu-tk-type-text">
							<label for="<?php echo esc_attr( $arnsmesu_tk_field ); ?>" class="arnsmesu-tk-type-name"><?php echo esc_html( $arnsmesu_tk_type['name'] ); ?></label>
							<?php if ( '' !== $arnsmesu_tk_type['desc'] ) : ?>
								<span class="arnsmesu-tk-type-desc"><?php echo esc_html( $arnsmesu_tk_type['desc'] ); ?></span>
							<?php endif; ?>
							<span class="arnsmesu-tk-type-price"><?php echo esc_html( $arnsmesu_tk_type['price_txt'] ); ?></span>
							<?php if ( $arnsmesu_tk_none ) : ?>
								<span class="arnsmesu-tk-type-left"><?php esc_html_e( 'Sold out', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							<?php elseif ( ! $arnsmesu_tk_type['payable'] ) : ?>
								<span class="arnsmesu-tk-type-left"><?php esc_html_e( 'Online payment is not available.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							<?php elseif ( null !== $arnsmesu_tk_type['left'] && $arnsmesu_tk_type['left'] <= 10 ) : ?>
								<span class="arnsmesu-tk-type-left">
									<?php
									/* translators: %d: places left. */
									echo esc_html( sprintf( _n( '%d place left', '%d places left', (int) $arnsmesu_tk_type['left'], 'arn-smart-site-utilities-for-elementor' ), (int) $arnsmesu_tk_type['left'] ) );
									?>
								</span>
							<?php endif; ?>
						</div>
						<input type="number" class="arnsmesu-tk-qty" id="<?php echo esc_attr( $arnsmesu_tk_field ); ?>" name="<?php echo esc_attr( 'qty[' . $arnsmesu_tk_key . ']' ); ?>" data-type="<?php echo esc_attr( $arnsmesu_tk_key ); ?>" data-price="<?php echo esc_attr( (string) (float) $arnsmesu_tk_type['price'] ); ?>" min="0" max="<?php echo esc_attr( (string) (int) $arnsmesu_tk_type['max_now'] ); ?>" step="1" value="0" inputmode="numeric"<?php echo $arnsmesu_tk_off ? ' disabled' : ''; ?>>
					</div>
				<?php endforeach; ?>
			</fieldset>
			<p class="arnsmesu-tk-total" aria-live="polite" hidden></p>
			<div class="arnsmesu-tk-buyer">
				<label for="<?php echo esc_attr( $arnsmesu_tk_id . '-name' ); ?>"><?php esc_html_e( 'Your name', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $arnsmesu_tk_id . '-name' ); ?>" name="name" autocomplete="name" required value="<?php echo esc_attr( $arnsmesu_tk['name'] ); ?>">
				<label for="<?php echo esc_attr( $arnsmesu_tk_id . '-email' ); ?>"><?php esc_html_e( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="email" id="<?php echo esc_attr( $arnsmesu_tk_id . '-email' ); ?>" name="email" autocomplete="email" required value="<?php echo esc_attr( $arnsmesu_tk['email'] ); ?>">
				<p class="arnsmesu-tk-hint"><?php esc_html_e( 'Your tickets are sent to this address.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			</div>
			<div class="arnsmesu-tk-trap" aria-hidden="true">
				<label for="<?php echo esc_attr( $arnsmesu_tk_id . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $arnsmesu_tk_id . '-hp' ); ?>" name="<?php echo esc_attr( $arnsmesu_tk['honeypot'] ); ?>" tabindex="-1" autocomplete="off">
			</div>
			<div class="arnsmesu-tk-errors" id="<?php echo esc_attr( $arnsmesu_tk_id . '-errors' ); ?>" role="alert" aria-live="assertive"></div>
			<button type="submit" class="arnsmesu-tk-submit"><?php esc_html_e( 'Get tickets', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			<div class="arnsmesu-tk-done" role="status" aria-live="polite" hidden></div>
		</form>
	<?php elseif ( $arnsmesu_tk_date && $arnsmesu_tk_closed && '' !== $arnsmesu_tk['open']->get_error_message() && 'scheduled' === $arnsmesu_tk_date['status'] ) : ?>
		<p class="arnsmesu-tk-note"><?php echo esc_html( $arnsmesu_tk['open']->get_error_message() ); ?></p>
	<?php endif; ?>

	<?php if ( $arnsmesu_tk_date && 'cancelled' !== $arnsmesu_tk_date['status'] && ! ARNSMESU_Events_Occurrences::ended( $arnsmesu_tk_date ) ) : ?>
		<p class="arnsmesu-tk-calendar">
			<?php esc_html_e( 'Add to calendar:', 'arn-smart-site-utilities-for-elementor' ); ?>
			<a href="<?php echo esc_url( ARNSMESU_Events_Ics::download_url( (int) $arnsmesu_tk_date['id'] ) ); ?>" rel="nofollow"><?php esc_html_e( 'Calendar file (.ics)', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			<a href="<?php echo esc_url( ARNSMESU_Events_Ics::google_url( $arnsmesu_tk_date ) ); ?>" rel="nofollow noopener" target="_blank"><?php esc_html_e( 'Google Calendar', 'arn-smart-site-utilities-for-elementor' ); ?></a>
		</p>
	<?php endif; ?>
</section>
