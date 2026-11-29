<?php
/**
 * Listings: the application block of a job — the form (name, e-mail address, phone, cover
 * letter, résumé, consent), the way to apply on the employer's own address, or a note that
 * the job takes no applications. Printed after the job's details and by the shortcode
 * [arnsmesu_job_apply]. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/apply.php.
 *
 * The form posts (multipart) to admin-post.php and comes back to the page with a notice.
 * Keep the field names, the hidden fields (MAX_FILE_SIZE before the file field) and the
 * honeypot in a copy.
 *
 * $arnsmesu_listing:
 *   job_id      job ID;
 *   id          ID of the block (also the fragment the form returns to);
 *   mode        form, sent (the application was sent), external or closed;
 *   title       job title (plain text);
 *   action      address of admin-post.php;
 *   nonce       form nonce of a signed-in visitor ('' otherwise);
 *   token       signed form token;
 *   name        name of a signed-in visitor ('' otherwise);
 *   email       e-mail address of a signed-in visitor ('' otherwise);
 *   max_bytes   largest résumé in bytes;
 *   max_mb      largest résumé in MB;
 *   accept      extensions and types of the file field;
 *   max_message most characters of the cover letter;
 *   notice      array( text, type: success | error ) after the form was sent, or null;
 *   privacy_url address of the privacy policy ('' when the site has none);
 *   url         the employer's own application address ('' for none);
 *   apply_email the employer's application e-mail address ('' for none).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_id     = $arnsmesu_listing['id'];
$arnsmesu_mode   = $arnsmesu_listing['mode'];
$arnsmesu_notice = $arnsmesu_listing['notice'];
?>
<section class="arnsmesu-lst arnsmesu-lst-apply" id="<?php echo esc_attr( $arnsmesu_id ); ?>" aria-labelledby="<?php echo esc_attr( $arnsmesu_id . '-title' ); ?>">
	<h2 class="arnsmesu-lst-apply__title" id="<?php echo esc_attr( $arnsmesu_id . '-title' ); ?>"><?php esc_html_e( 'Apply for this job', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
	<?php if ( $arnsmesu_notice ) : ?>
		<p class="arnsmesu-lst-apply__notice arnsmesu-lst-apply__notice--<?php echo esc_attr( $arnsmesu_notice['type'] ); ?>" role="<?php echo 'error' === $arnsmesu_notice['type'] ? 'alert' : 'status'; ?>" tabindex="-1"><?php echo esc_html( $arnsmesu_notice['text'] ); ?></p>
	<?php endif; ?>

	<?php if ( 'closed' === $arnsmesu_mode ) : ?>
		<p class="arnsmesu-lst-apply__closed"><?php esc_html_e( 'This job no longer takes applications.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php elseif ( 'external' === $arnsmesu_mode ) : ?>
		<p class="arnsmesu-lst-apply__external">
			<?php if ( '' !== $arnsmesu_listing['url'] ) : ?>
				<a class="arnsmesu-lst-button" href="<?php echo esc_url( $arnsmesu_listing['url'] ); ?>" rel="noopener"><?php esc_html_e( 'Apply on the employer’s site', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			<?php else : ?>
				<a class="arnsmesu-lst-button" href="<?php echo esc_url( 'mailto:' . $arnsmesu_listing['apply_email'] . '?subject=' . rawurlencode( $arnsmesu_listing['title'] ) ); ?>">
					<?php
					/* translators: %s: e-mail address. */
					echo esc_html( sprintf( __( 'Apply by e-mail: %s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['apply_email'] ) );
					?>
				</a>
			<?php endif; ?>
		</p>
	<?php elseif ( 'form' === $arnsmesu_mode ) : ?>
		<p class="arnsmesu-lst-apply__intro"><?php esc_html_e( 'Send your details and your résumé. Fields marked (required) must be filled in.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<form class="arnsmesu-lst-apply__form" method="post" action="<?php echo esc_url( $arnsmesu_listing['action'] ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="<?php echo esc_attr( ARNSMESU_Listings_Applications::APPLY_ACTION ); ?>">
			<input type="hidden" name="job_id" value="<?php echo esc_attr( (string) $arnsmesu_listing['job_id'] ); ?>">
			<input type="hidden" name="token" value="<?php echo esc_attr( $arnsmesu_listing['token'] ); ?>">
			<?php if ( '' !== $arnsmesu_listing['nonce'] ) : ?>
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $arnsmesu_listing['nonce'] ); ?>">
			<?php endif; ?>
			<div class="arnsmesu-lst-field">
				<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>"><?php esc_html_e( 'Name (required)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input class="arnsmesu-lst-input" type="text" id="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>" name="name" value="<?php echo esc_attr( $arnsmesu_listing['name'] ); ?>" maxlength="190" autocomplete="name" required>
			</div>
			<div class="arnsmesu-lst-field">
				<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>"><?php esc_html_e( 'E-mail address (required)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input class="arnsmesu-lst-input" type="email" id="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>" name="email" value="<?php echo esc_attr( $arnsmesu_listing['email'] ); ?>" maxlength="190" autocomplete="email" required>
			</div>
			<div class="arnsmesu-lst-field">
				<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_id . '-phone' ); ?>"><?php esc_html_e( 'Phone', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input class="arnsmesu-lst-input" type="tel" id="<?php echo esc_attr( $arnsmesu_id . '-phone' ); ?>" name="phone" value="" maxlength="40" autocomplete="tel" dir="ltr">
			</div>
			<div class="arnsmesu-lst-field">
				<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_id . '-message' ); ?>"><?php esc_html_e( 'Cover letter', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<span class="arnsmesu-lst-field__help" id="<?php echo esc_attr( $arnsmesu_id . '-message-help' ); ?>">
					<?php
					/* translators: %d: most characters. */
					echo esc_html( sprintf( __( 'Optional, up to %d characters.', 'arn-smart-site-utilities-for-elementor' ), (int) $arnsmesu_listing['max_message'] ) );
					?>
				</span>
				<textarea class="arnsmesu-lst-input" id="<?php echo esc_attr( $arnsmesu_id . '-message' ); ?>" name="message" rows="6" maxlength="<?php echo esc_attr( (string) $arnsmesu_listing['max_message'] ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-message-help' ); ?>"></textarea>
			</div>
			<div class="arnsmesu-lst-field">
				<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) $arnsmesu_listing['max_bytes'] ); ?>">
				<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_id . '-resume' ); ?>"><?php esc_html_e( 'Résumé (required)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<span class="arnsmesu-lst-field__help" id="<?php echo esc_attr( $arnsmesu_id . '-resume-help' ); ?>">
					<?php
					/* translators: %d: largest file in MB. */
					echo esc_html( sprintf( __( 'A PDF, DOC, DOCX, ODT or RTF file of up to %d MB. It is kept privately.', 'arn-smart-site-utilities-for-elementor' ), (int) $arnsmesu_listing['max_mb'] ) );
					?>
				</span>
				<input type="file" id="<?php echo esc_attr( $arnsmesu_id . '-resume' ); ?>" name="resume" accept="<?php echo esc_attr( $arnsmesu_listing['accept'] ); ?>" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-resume-help' ); ?>">
			</div>
			<div class="arnsmesu-lst-apply__check">
				<input type="checkbox" id="<?php echo esc_attr( $arnsmesu_id . '-consent' ); ?>" name="consent" value="1" required>
				<label for="<?php echo esc_attr( $arnsmesu_id . '-consent' ); ?>">
					<?php esc_html_e( 'I agree that this site stores my application and résumé to consider me for this job and to contact me about it. (required)', 'arn-smart-site-utilities-for-elementor' ); ?>
					<?php if ( '' !== $arnsmesu_listing['privacy_url'] ) : ?>
						<a href="<?php echo esc_url( $arnsmesu_listing['privacy_url'] ); ?>"><?php esc_html_e( 'Privacy policy', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					<?php endif; ?>
				</label>
			</div>
			<div class="arnsmesu-lst-apply__hp" aria-hidden="true">
				<label for="<?php echo esc_attr( $arnsmesu_id . '-website' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $arnsmesu_id . '-website' ); ?>" name="website" value="" tabindex="-1" autocomplete="off">
			</div>
			<p class="arnsmesu-lst-apply__actions">
				<button type="submit" class="arnsmesu-lst-button"><?php esc_html_e( 'Send application', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</p>
		</form>
	<?php endif; ?>
</section>
