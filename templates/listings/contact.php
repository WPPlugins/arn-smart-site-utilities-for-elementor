<?php
/**
 * Listings: the form that writes to a listing's owner (or to the site). Under a listing's
 * details it waits behind a button (<details>); the shortcode shows it open. A theme replaces
 * it with arn-smart-site-utilities-for-elementor/listings/contact.php; the field names, the
 * hidden fields, the honeypot and the data-* attributes are what the handler and
 * listings-submit.js read.
 *
 * $arnsmesu_listing:
 *   post      the listing (WP_Post);
 *   id        ID of the block (field IDs are <id>-<field>);
 *   collapsed whether the form waits behind its button;
 *   heading   button text and heading;
 *   intro     who gets the message;
 *   notice    escaped notice HTML or '';
 *   fields    name, email, phone, message: id, name, label, type, required, autocomplete,
 *             maxlength, value, error;
 *   consent   id, name, label (HTML with the privacy link), checked, error;
 *   action    address of the handler without the script;
 *   rest      address of the REST route;
 *   honeypot  name of the field people leave empty;
 *   hidden    name => value of the hidden fields.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_contact = $arnsmesu_listing;
$arnsmesu_consent = $arnsmesu_contact['consent'];
$arnsmesu_tag     = $arnsmesu_contact['collapsed'] ? 'details' : 'div';
?>
<<?php echo esc_attr( $arnsmesu_tag ); ?> class="arnsmesu-lst arnsmesu-lst-contact<?php echo $arnsmesu_contact['collapsed'] ? ' arnsmesu-lst-contact--inline' : ''; ?>" id="<?php echo esc_attr( $arnsmesu_contact['id'] ); ?>">
	<?php if ( $arnsmesu_contact['collapsed'] ) : ?>
		<summary class="arnsmesu-lst-button arnsmesu-lst-contact__toggle"><?php echo esc_html( $arnsmesu_contact['heading'] ); ?></summary>
	<?php else : ?>
		<h2 class="arnsmesu-lst-owner__title"><?php echo esc_html( $arnsmesu_contact['heading'] ); ?></h2>
	<?php endif; ?>
	<div class="arnsmesu-lst-contact__body">
		<p class="arnsmesu-lst-field__help"><?php echo esc_html( $arnsmesu_contact['intro'] ); ?></p>
		<div class="arnsmesu-lst-contact__status" data-arnsmesu-status>
			<?php echo $arnsmesu_contact['notice']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped notice. ?>
		</div>
		<form class="arnsmesu-lst-form arnsmesu-lst-contact__form" method="post" action="<?php echo esc_url( $arnsmesu_contact['action'] ); ?>" data-arnsmesu-contact="<?php echo esc_url( $arnsmesu_contact['rest'] ); ?>" novalidate>
			<?php foreach ( $arnsmesu_contact['hidden'] as $arnsmesu_name => $arnsmesu_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $arnsmesu_name ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_value ); ?>">
			<?php endforeach; ?>
			<div class="arnsmesu-lst-hp" aria-hidden="true">
				<label for="<?php echo esc_attr( $arnsmesu_contact['id'] . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $arnsmesu_contact['id'] . '-hp' ); ?>" name="<?php echo esc_attr( $arnsmesu_contact['honeypot'] ); ?>" value="" tabindex="-1" autocomplete="off">
			</div>
			<div class="arnsmesu-lst-form__fields">
				<?php foreach ( $arnsmesu_contact['fields'] as $arnsmesu_key => $arnsmesu_field ) : ?>
					<?php $arnsmesu_error_id = $arnsmesu_field['id'] . '-error'; ?>
					<div class="arnsmesu-lst-field arnsmesu-lst-field--<?php echo esc_attr( $arnsmesu_key ); ?><?php echo '' !== $arnsmesu_field['error'] ? ' arnsmesu-lst-field--invalid' : ''; ?>" data-arnsmesu-field="<?php echo esc_attr( $arnsmesu_key ); ?>">
						<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_field['id'] ); ?>">
							<?php echo esc_html( $arnsmesu_field['label'] ); ?>
							<?php if ( $arnsmesu_field['required'] ) : ?>
								<span class="arnsmesu-lst-required" aria-hidden="true">*</span>
							<?php endif; ?>
						</label>
						<?php if ( 'textarea' === $arnsmesu_field['type'] ) : ?>
							<textarea class="arnsmesu-lst-input" id="<?php echo esc_attr( $arnsmesu_field['id'] ); ?>" name="<?php echo esc_attr( $arnsmesu_field['name'] ); ?>" rows="5" maxlength="<?php echo esc_attr( (string) $arnsmesu_field['maxlength'] ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_error_id ); ?>"<?php echo $arnsmesu_field['required'] ? ' required aria-required="true"' : ''; ?><?php echo '' !== $arnsmesu_field['error'] ? ' aria-invalid="true"' : ''; ?>><?php echo esc_textarea( $arnsmesu_field['value'] ); ?></textarea>
						<?php else : ?>
							<input class="arnsmesu-lst-input" type="<?php echo esc_attr( $arnsmesu_field['type'] ); ?>" id="<?php echo esc_attr( $arnsmesu_field['id'] ); ?>" name="<?php echo esc_attr( $arnsmesu_field['name'] ); ?>" value="<?php echo esc_attr( $arnsmesu_field['value'] ); ?>" autocomplete="<?php echo esc_attr( $arnsmesu_field['autocomplete'] ); ?>" maxlength="<?php echo esc_attr( (string) $arnsmesu_field['maxlength'] ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_error_id ); ?>"<?php echo $arnsmesu_field['required'] ? ' required aria-required="true"' : ''; ?><?php echo '' !== $arnsmesu_field['error'] ? ' aria-invalid="true"' : ''; ?>>
						<?php endif; ?>
						<p class="arnsmesu-lst-field__error" id="<?php echo esc_attr( $arnsmesu_error_id ); ?>" data-arnsmesu-error<?php echo '' === $arnsmesu_field['error'] ? ' hidden' : ''; ?>><?php echo esc_html( $arnsmesu_field['error'] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="arnsmesu-lst-field arnsmesu-lst-field--consent<?php echo '' !== $arnsmesu_consent['error'] ? ' arnsmesu-lst-field--invalid' : ''; ?>" data-arnsmesu-field="consent">
				<label class="arnsmesu-lst-check" for="<?php echo esc_attr( $arnsmesu_consent['id'] ); ?>">
					<input type="checkbox" id="<?php echo esc_attr( $arnsmesu_consent['id'] ); ?>" name="<?php echo esc_attr( $arnsmesu_consent['name'] ); ?>" value="1" required aria-required="true" aria-describedby="<?php echo esc_attr( $arnsmesu_consent['id'] . '-error' ); ?>"<?php echo $arnsmesu_consent['checked'] ? ' checked' : ''; ?><?php echo '' !== $arnsmesu_consent['error'] ? ' aria-invalid="true"' : ''; ?>>
					<span><?php echo wp_kses( $arnsmesu_consent['label'], array( 'a' => array( 'href' => true ) ) ); ?><span class="arnsmesu-lst-required" aria-hidden="true">*</span></span>
				</label>
				<p class="arnsmesu-lst-field__error" id="<?php echo esc_attr( $arnsmesu_consent['id'] . '-error' ); ?>" data-arnsmesu-error<?php echo '' === $arnsmesu_consent['error'] ? ' hidden' : ''; ?>><?php echo esc_html( $arnsmesu_consent['error'] ); ?></p>
			</div>
			<p class="arnsmesu-lst-form__actions">
				<button type="submit" class="arnsmesu-lst-button"><?php esc_html_e( 'Send message', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</p>
		</form>
	</div>
</<?php echo esc_attr( $arnsmesu_tag ); ?>>
