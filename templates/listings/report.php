<?php
/**
 * Listings: "Report this listing" and its form, a notice under the EU Digital Services Act
 * (Art. 16). Printed in the actions of a listing whose type turns reports on. A theme
 * replaces it with arn-smart-site-utilities-for-elementor/listings/report.php.
 *
 * Without JavaScript the form opens inline (<details>) and posts to admin-post.php. The
 * script listings-report.js shows it in a modal dialog where the browser has <dialog> (inline
 * elsewhere) and sends it to the REST route. Keep the field names, the hidden fields, the
 * class names and the data-* attributes in a copy.
 *
 * $arnsmesu_listing:
 *   post_id     listing ID;
 *   id          prefix of the element IDs;
 *   action      address of admin-post.php;
 *   rest        address of the REST route;
 *   rest_nonce  REST nonce of a signed-in visitor ('' for visitors without an account);
 *   nonce       form nonce of a signed-in visitor ('' for visitors without an account);
 *   token       signed form token;
 *   reasons     reason key => label;
 *   identity    reason keys that need the name and e-mail address;
 *   name        name of a signed-in visitor ('' otherwise);
 *   email       e-mail address of a signed-in visitor ('' otherwise);
 *   min         fewest characters of the explanation;
 *   max         most characters of the explanation;
 *   notice      array( text, type: success | error ) after a form sent without JavaScript, or null;
 *   privacy_url address of the privacy policy ('' when the site has none);
 *   texts       texts of the script: sending, failed.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_id     = $arnsmesu_listing['id'];
$arnsmesu_notice = $arnsmesu_listing['notice'];
$arnsmesu_failed = $arnsmesu_notice && 'error' === $arnsmesu_notice['type'];
?>
<div class="arnsmesu-lst-report" id="<?php echo esc_attr( $arnsmesu_id ); ?>" data-arnsmesu-lst-report>
	<?php if ( $arnsmesu_notice ) : ?>
		<p class="arnsmesu-lst-report__notice arnsmesu-lst-report__notice--<?php echo esc_attr( $arnsmesu_notice['type'] ); ?>" role="<?php echo $arnsmesu_failed ? 'alert' : 'status'; ?>"><?php echo esc_html( $arnsmesu_notice['text'] ); ?></p>
	<?php endif; ?>
	<details class="arnsmesu-lst-report__details"<?php echo $arnsmesu_failed ? ' open' : ''; ?>>
		<summary class="arnsmesu-lst-report__open"><?php esc_html_e( 'Report this listing', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
		<div class="arnsmesu-lst-report__panel" role="group" aria-labelledby="<?php echo esc_attr( $arnsmesu_id . '-title' ); ?>">
			<div class="arnsmesu-lst-report__head">
				<h2 class="arnsmesu-lst-report__title" id="<?php echo esc_attr( $arnsmesu_id . '-title' ); ?>"><?php esc_html_e( 'Report this listing', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<button type="button" class="arnsmesu-lst-report__close" hidden><?php esc_html_e( 'Close', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</div>
			<p class="arnsmesu-lst-report__intro"><?php esc_html_e( 'Tell us why this listing is illegal or breaks the rules of this site. A person reviews every report.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<form class="arnsmesu-lst-report__form" method="post" action="<?php echo esc_url( $arnsmesu_listing['action'] ); ?>" data-rest="<?php echo esc_url( $arnsmesu_listing['rest'] ); ?>" data-rest-nonce="<?php echo esc_attr( $arnsmesu_listing['rest_nonce'] ); ?>" data-identity="<?php echo esc_attr( implode( ',', $arnsmesu_listing['identity'] ) ); ?>" data-sending="<?php echo esc_attr( $arnsmesu_listing['texts']['sending'] ); ?>" data-failed="<?php echo esc_attr( $arnsmesu_listing['texts']['failed'] ); ?>">
				<div class="arnsmesu-lst-report__errors" role="alert" tabindex="-1" hidden></div>
				<input type="hidden" name="action" value="<?php echo esc_attr( ARNSMESU_Listings_Reports::REPORT_ACTION ); ?>">
				<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $arnsmesu_listing['post_id'] ); ?>">
				<input type="hidden" name="token" value="<?php echo esc_attr( $arnsmesu_listing['token'] ); ?>">
				<?php if ( '' !== $arnsmesu_listing['nonce'] ) : ?>
					<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $arnsmesu_listing['nonce'] ); ?>">
				<?php endif; ?>
				<div class="arnsmesu-lst-report__field">
					<label for="<?php echo esc_attr( $arnsmesu_id . '-reason' ); ?>"><?php esc_html_e( 'Reason (required)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<select id="<?php echo esc_attr( $arnsmesu_id . '-reason' ); ?>" name="reason" required>
						<option value=""><?php esc_html_e( 'Choose a reason', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( $arnsmesu_listing['reasons'] as $arnsmesu_key => $arnsmesu_label ) : ?>
							<option value="<?php echo esc_attr( $arnsmesu_key ); ?>"><?php echo esc_html( $arnsmesu_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="arnsmesu-lst-report__field">
					<label for="<?php echo esc_attr( $arnsmesu_id . '-details' ); ?>"><?php esc_html_e( 'Explanation (required)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<span class="arnsmesu-lst-report__hint" id="<?php echo esc_attr( $arnsmesu_id . '-details-hint' ); ?>">
						<?php
						printf(
							/* translators: 1: fewest characters, 2: most characters. */
							esc_html__( 'Explain why the listing is illegal or against the rules, and where in the listing the problem is. %1$d to %2$d characters.', 'arn-smart-site-utilities-for-elementor' ),
							(int) $arnsmesu_listing['min'],
							(int) $arnsmesu_listing['max']
						);
						?>
					</span>
					<textarea id="<?php echo esc_attr( $arnsmesu_id . '-details' ); ?>" name="details" rows="5" minlength="<?php echo esc_attr( (string) $arnsmesu_listing['min'] ); ?>" maxlength="<?php echo esc_attr( (string) $arnsmesu_listing['max'] ); ?>" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-details-hint' ); ?>"></textarea>
				</div>
				<fieldset class="arnsmesu-lst-report__identity">
					<legend><?php esc_html_e( 'Your name and e-mail address', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
					<p class="arnsmesu-lst-report__hint" id="<?php echo esc_attr( $arnsmesu_id . '-identity-hint' ); ?>"><?php esc_html_e( 'Required when you report illegal content, optional otherwise. We use them to confirm your report and to tell you our decision. The owner of the listing does not see them.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<div class="arnsmesu-lst-report__field">
						<label for="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>"><?php esc_html_e( 'Name', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $arnsmesu_id . '-name' ); ?>" name="name" value="<?php echo esc_attr( $arnsmesu_listing['name'] ); ?>" maxlength="190" autocomplete="name" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-identity-hint' ); ?>">
					</div>
					<div class="arnsmesu-lst-report__field">
						<label for="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>"><?php esc_html_e( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<input type="email" id="<?php echo esc_attr( $arnsmesu_id . '-email' ); ?>" name="email" value="<?php echo esc_attr( $arnsmesu_listing['email'] ); ?>" maxlength="190" autocomplete="email" aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-identity-hint' ); ?>">
					</div>
				</fieldset>
				<div class="arnsmesu-lst-report__field arnsmesu-lst-report__field--check">
					<input type="checkbox" id="<?php echo esc_attr( $arnsmesu_id . '-good-faith' ); ?>" name="good_faith" value="1" required>
					<label for="<?php echo esc_attr( $arnsmesu_id . '-good-faith' ); ?>"><?php esc_html_e( 'I confirm in good faith that the information and allegations in this report are accurate and complete. (required)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				</div>
				<div class="arnsmesu-lst-report__hp" aria-hidden="true">
					<label for="<?php echo esc_attr( $arnsmesu_id . '-website' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $arnsmesu_id . '-website' ); ?>" name="website" value="" tabindex="-1" autocomplete="off">
				</div>
				<?php if ( '' !== $arnsmesu_listing['privacy_url'] ) : ?>
					<p class="arnsmesu-lst-report__privacy"><a href="<?php echo esc_url( $arnsmesu_listing['privacy_url'] ); ?>"><?php esc_html_e( 'How we handle your data', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
				<?php endif; ?>
				<p class="arnsmesu-lst-report__actions">
					<button type="submit" class="arnsmesu-lst-report__submit"><?php esc_html_e( 'Send report', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</p>
				<p class="arnsmesu-lst-report__status" role="status"></p>
			</form>
		</div>
	</details>
</div>
