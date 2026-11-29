<?php
/**
 * Listings: a removed listing in the owner's list of listings: the statement of reasons of
 * the removal and the appeal against it (EU Digital Services Act, Art. 17 and 20). Printed
 * as the "appeal" action of the listing's row. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/appeal.php.
 *
 * Modes: "form" (the appeal can be sent), "open" (an appeal waits for a decision), "upheld"
 * and "reversed" (the appeal was decided), "closed" (the appeal period has passed). The form
 * posts to admin-post.php; keep its hidden fields in a copy (the manage parameter lets the
 * owner of a listing sent without an account appeal).
 *
 * $arnsmesu_listing:
 *   post_id   listing ID;
 *   id        ID of the block (also the fragment the form returns to);
 *   mode      form, open, upheld, reversed or closed;
 *   decided   date of the removal;
 *   ground    ground of the removal;
 *   reference the law or the section of the terms relied on ('' for none);
 *   facts     facts and circumstances;
 *   until     last day of the appeal period;
 *   appealed  date of the appeal ('' for none);
 *   note      note of the decision on the appeal ('' for none);
 *   action    address of admin-post.php;
 *   nonce     nonce of the appeal of the listing;
 *   manage    manage parameter of a listing sent without an account ('' otherwise);
 *   min       fewest characters of the appeal;
 *   max       most characters of the appeal;
 *   notice    array( text, type: success | error ) after the form was sent, or null.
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
<details class="arnsmesu-lst-appeal" id="<?php echo esc_attr( $arnsmesu_id ); ?>"<?php echo $arnsmesu_notice ? ' open' : ''; ?>>
	<summary class="arnsmesu-lst-appeal__toggle"><?php echo 'form' === $arnsmesu_mode ? esc_html__( 'Appeal', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Why it was removed', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
	<div class="arnsmesu-lst-appeal__body">
		<?php if ( $arnsmesu_notice ) : ?>
			<p class="arnsmesu-lst-appeal__notice arnsmesu-lst-appeal__notice--<?php echo esc_attr( $arnsmesu_notice['type'] ); ?>" role="<?php echo 'error' === $arnsmesu_notice['type'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $arnsmesu_notice['text'] ); ?></p>
		<?php endif; ?>
		<dl class="arnsmesu-lst-appeal__reasons">
			<dt><?php esc_html_e( 'Removed on', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php echo esc_html( $arnsmesu_listing['decided'] ); ?></dd>
			<dt><?php esc_html_e( 'Ground', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php echo esc_html( $arnsmesu_listing['ground'] ); ?></dd>
			<?php if ( '' !== $arnsmesu_listing['reference'] ) : ?>
				<dt><?php esc_html_e( 'Reference', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
				<dd><?php echo esc_html( $arnsmesu_listing['reference'] ); ?></dd>
			<?php endif; ?>
			<dt><?php esc_html_e( 'Facts and circumstances', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php echo nl2br( esc_html( $arnsmesu_listing['facts'] ) ); ?></dd>
			<dt><?php esc_html_e( 'How it was decided', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php esc_html_e( 'By a person, not by automated means.', 'arn-smart-site-utilities-for-elementor' ); ?></dd>
		</dl>
		<?php if ( 'form' === $arnsmesu_mode ) : ?>
			<form class="arnsmesu-lst-appeal__form" method="post" action="<?php echo esc_url( $arnsmesu_listing['action'] ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( ARNSMESU_Listings_Reports::APPEAL_ACTION ); ?>">
				<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $arnsmesu_listing['post_id'] ); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $arnsmesu_listing['nonce'] ); ?>">
				<?php if ( '' !== $arnsmesu_listing['manage'] ) : ?>
					<input type="hidden" name="<?php echo esc_attr( ARNSMESU_Listings::MANAGE_ARG ); ?>" value="<?php echo esc_attr( $arnsmesu_listing['manage'] ); ?>">
				<?php endif; ?>
				<p class="arnsmesu-lst-appeal__field">
					<label for="<?php echo esc_attr( $arnsmesu_id . '-text' ); ?>"><?php esc_html_e( 'Why should the listing be restored? (required)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<span class="arnsmesu-lst-appeal__hint" id="<?php echo esc_attr( $arnsmesu_id . '-hint' ); ?>">
						<?php
						printf(
							/* translators: 1: last day of the appeal period, 2: fewest characters, 3: most characters. */
							esc_html__( 'You can appeal until %1$s. A person reviews every appeal. %2$d to %3$d characters.', 'arn-smart-site-utilities-for-elementor' ),
							esc_html( $arnsmesu_listing['until'] ),
							(int) $arnsmesu_listing['min'],
							(int) $arnsmesu_listing['max']
						);
						?>
					</span>
					<textarea id="<?php echo esc_attr( $arnsmesu_id . '-text' ); ?>" name="appeal" rows="4" minlength="<?php echo esc_attr( (string) $arnsmesu_listing['min'] ); ?>" maxlength="<?php echo esc_attr( (string) $arnsmesu_listing['max'] ); ?>" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-hint' ); ?>"></textarea>
				</p>
				<p class="arnsmesu-lst-appeal__actions">
					<button type="submit" class="arnsmesu-lst-appeal__submit"><?php esc_html_e( 'Send appeal', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</p>
			</form>
		<?php elseif ( 'open' === $arnsmesu_mode ) : ?>
			<p class="arnsmesu-lst-appeal__state">
				<?php
				/* translators: %s: date of the appeal. */
				echo esc_html( sprintf( __( 'You appealed on %s. A person will decide and tell you by e-mail.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['appealed'] ) );
				?>
			</p>
		<?php elseif ( 'upheld' === $arnsmesu_mode || 'reversed' === $arnsmesu_mode ) : ?>
			<p class="arnsmesu-lst-appeal__state">
				<?php echo 'upheld' === $arnsmesu_mode ? esc_html__( 'Your appeal was reviewed by a person: the removal was upheld.', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Your appeal was reviewed by a person: the removal was reversed.', 'arn-smart-site-utilities-for-elementor' ); ?>
			</p>
			<?php if ( '' !== $arnsmesu_listing['note'] ) : ?>
				<p class="arnsmesu-lst-appeal__state"><?php echo nl2br( esc_html( $arnsmesu_listing['note'] ) ); ?></p>
			<?php endif; ?>
		<?php else : ?>
			<p class="arnsmesu-lst-appeal__state">
				<?php
				/* translators: %s: last day of the appeal period. */
				echo esc_html( sprintf( __( 'The appeal period ended on %s.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['until'] ) );
				?>
			</p>
		<?php endif; ?>
		<p class="arnsmesu-lst-appeal__redress"><?php esc_html_e( 'You can also turn to a certified out-of-court dispute settlement body or to the courts.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	</div>
</details>
