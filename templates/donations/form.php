<?php
/**
 * Donations: the donation form of a campaign (ARNSMESU_Donations_Form::form()).
 *
 * $arnsmesu_don: post_id, campaign (ARNSMESU_Donations_Post_Types::campaign()), title, open
 * (true|WP_Error), pay (online payment available), raised, donors, percent (null without a goal),
 * amounts (suggested), default, custom (free amount allowed), min, max, decimals, id (element
 * id), name, surname, email (signed-in visitor), honeypot.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_don_id       = $arnsmesu_don['id'];
$arnsmesu_don_campaign = $arnsmesu_don['campaign'];
$arnsmesu_don_closed   = is_wp_error( $arnsmesu_don['open'] );
$arnsmesu_don_step     = 0 === (int) $arnsmesu_don['decimals'] ? '1' : '0.' . str_repeat( '0', (int) $arnsmesu_don['decimals'] - 1 ) . '1';
?>
<section class="arnsmesu-don-box" id="<?php echo esc_attr( $arnsmesu_don_id ); ?>" aria-labelledby="<?php echo esc_attr( $arnsmesu_don_id . '-title' ); ?>">
	<h2 class="arnsmesu-don-title" id="<?php echo esc_attr( $arnsmesu_don_id . '-title' ); ?>"><?php echo esc_html( $arnsmesu_don['title'] ); ?></h2>

	<div class="arnsmesu-don-progress">
		<p class="arnsmesu-don-raised">
			<?php
			/* translators: %s: amount raised. */
			echo esc_html( sprintf( __( '%s raised', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations::money( $arnsmesu_don['raised'] ) ) );
			if ( $arnsmesu_don_campaign['goal'] > 0 ) {
				/* translators: %s: campaign goal. */
				echo ' <span class="arnsmesu-don-goal">' . esc_html( sprintf( __( 'of %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations::money( $arnsmesu_don_campaign['goal'] ) ) ) . '</span>';
			}
			?>
		</p>
		<?php if ( null !== $arnsmesu_don['percent'] ) : ?>
			<?php /* translators: %d: percent of the goal reached. */ ?>
			<div class="arnsmesu-don-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) min( 100, $arnsmesu_don['percent'] ) ); ?>" aria-valuetext="<?php echo esc_attr( sprintf( __( '%d percent of the goal', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_don['percent'] ) ); ?>">
				<span class="arnsmesu-don-bar-fill" style="width:<?php echo esc_attr( (string) min( 100, $arnsmesu_don['percent'] ) ); ?>%"></span>
			</div>
			<?php /* translators: %d: percent of the goal reached (may be above 100). */ ?>
			<p class="arnsmesu-don-percent"><?php echo esc_html( sprintf( __( '%d%% of the goal', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_don['percent'] ) ); ?></p>
		<?php endif; ?>
		<p class="arnsmesu-don-meta">
			<?php
			/* translators: %s: number of donors. */
			echo esc_html( sprintf( _n( '%s donor', '%s donors', (int) $arnsmesu_don['donors'], 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( (int) $arnsmesu_don['donors'] ) ) );
			if ( '' !== $arnsmesu_don_campaign['end_utc'] && ! $arnsmesu_don_closed ) {
				/* translators: %s: end date of the campaign. */
				echo ' · ' . esc_html( sprintf( __( 'Ends on %s', 'arn-smart-site-utilities-for-elementor' ), wp_date( get_option( 'date_format' ), strtotime( $arnsmesu_don_campaign['end_utc'] . ' UTC' ) ) ) );
			}
			?>
		</p>
	</div>

	<?php if ( $arnsmesu_don_closed ) : ?>
		<p class="arnsmesu-don-note"><?php echo esc_html( $arnsmesu_don['open']->get_error_message() ); ?></p>
	<?php elseif ( ! $arnsmesu_don['pay'] ) : ?>
		<p class="arnsmesu-don-note"><?php esc_html_e( 'Online donations are not available on this site right now.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php else : ?>
		<form class="arnsmesu-don-form" novalidate data-campaign="<?php echo esc_attr( (string) (int) $arnsmesu_don['post_id'] ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_don_id . '-errors' ); ?>">
			<fieldset class="arnsmesu-don-amounts">
				<legend><?php esc_html_e( 'Amount', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<?php foreach ( $arnsmesu_don['amounts'] as $arnsmesu_don_amount ) : ?>
					<label class="arnsmesu-don-amount">
						<input type="radio" name="amount_choice" value="<?php echo esc_attr( (string) $arnsmesu_don_amount ); ?>"<?php checked( abs( $arnsmesu_don_amount - (float) $arnsmesu_don['default'] ) < 0.00001 ); ?>>
						<span><?php echo esc_html( ARNSMESU_Donations::money( $arnsmesu_don_amount ) ); ?></span>
					</label>
				<?php endforeach; ?>
				<?php if ( $arnsmesu_don['custom'] ) : ?>
					<?php if ( $arnsmesu_don['amounts'] ) : ?>
						<label class="arnsmesu-don-amount">
							<input type="radio" name="amount_choice" value="other">
							<span><?php esc_html_e( 'Other', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						</label>
					<?php endif; ?>
					<label class="arnsmesu-don-other" for="<?php echo esc_attr( $arnsmesu_don_id . '-other' ); ?>"><?php esc_html_e( 'Your amount', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input type="number" class="arnsmesu-don-other-input" id="<?php echo esc_attr( $arnsmesu_don_id . '-other' ); ?>" name="amount_other" min="<?php echo esc_attr( (string) $arnsmesu_don['min'] ); ?>" max="<?php echo esc_attr( (string) $arnsmesu_don['max'] ); ?>" step="<?php echo esc_attr( $arnsmesu_don_step ); ?>" inputmode="decimal"<?php echo $arnsmesu_don['amounts'] ? ' disabled' : ''; ?>>
				<?php endif; ?>
				<?php /* translators: %s: least amount. */ ?>
				<p class="arnsmesu-don-hint"><?php echo esc_html( sprintf( __( 'The least amount is %s.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations::money( $arnsmesu_don['min'] ) ) ); ?></p>
			</fieldset>
			<p class="arnsmesu-don-total" aria-live="polite" hidden></p>

			<div class="arnsmesu-don-donor">
				<label for="<?php echo esc_attr( $arnsmesu_don_id . '-first' ); ?>"><?php esc_html_e( 'First name', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $arnsmesu_don_id . '-first' ); ?>" name="first_name" autocomplete="given-name" required value="<?php echo esc_attr( $arnsmesu_don['name'] ); ?>">
				<label for="<?php echo esc_attr( $arnsmesu_don_id . '-last' ); ?>"><?php esc_html_e( 'Last name', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $arnsmesu_don_id . '-last' ); ?>" name="last_name" autocomplete="family-name" value="<?php echo esc_attr( $arnsmesu_don['surname'] ); ?>">
				<label for="<?php echo esc_attr( $arnsmesu_don_id . '-email' ); ?>"><?php esc_html_e( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="email" id="<?php echo esc_attr( $arnsmesu_don_id . '-email' ); ?>" name="email" autocomplete="email" required value="<?php echo esc_attr( $arnsmesu_don['email'] ); ?>">
				<p class="arnsmesu-don-hint"><?php esc_html_e( 'Your receipt is sent to this address.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<label class="arnsmesu-don-check"><input type="checkbox" name="anonymous" value="1"> <span><?php esc_html_e( 'Give anonymously: my name is not shown anywhere in public', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
			</div>

			<div class="arnsmesu-don-trap" aria-hidden="true">
				<label for="<?php echo esc_attr( $arnsmesu_don_id . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $arnsmesu_don_id . '-hp' ); ?>" name="<?php echo esc_attr( $arnsmesu_don['honeypot'] ); ?>" tabindex="-1" autocomplete="off">
			</div>
			<div class="arnsmesu-don-errors" id="<?php echo esc_attr( $arnsmesu_don_id . '-errors' ); ?>" role="alert" aria-live="assertive"></div>
			<button type="submit" class="arnsmesu-don-submit"><?php esc_html_e( 'Continue to payment', 'arn-smart-site-utilities-for-elementor' ); ?></button>
		</form>
	<?php endif; ?>
</section>
