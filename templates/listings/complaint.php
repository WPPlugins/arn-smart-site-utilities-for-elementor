<?php
/**
 * Listings: a reporter's complaint about the decision on a report (EU Digital Services Act,
 * Art. 20), opened with the signed link of the outcome e-mail. Printed on the owners' listings
 * page, or in the actions of the listing. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/complaint.php.
 *
 * Modes: "form" (the complaint can be sent), "open" (a complaint waits for a decision),
 * "upheld" (the complaint was decided and the decision stays), "closed" (the link is not
 * valid any more, or the complaint period has passed). The form posts to admin-post.php;
 * keep its hidden fields in a copy (the signed value is the reporter's proof).
 *
 * $arnsmesu_listing:
 *   id       ID of the block (also the fragment the form returns to);
 *   mode     form, open, upheld or closed;
 *   listing  title of the reported listing ('' when closed);
 *   report   report number (0 when closed);
 *   decision the decision on the report;
 *   reasons  the note of the decision to the reporter ('' for none);
 *   decided  date of the decision;
 *   until    last day of the complaint period;
 *   sent     date of the complaint ('' for none);
 *   note     note of the decision on the complaint ('' for none);
 *   action   address of admin-post.php;
 *   value    signed value of the complaint link;
 *   nonce    nonce of the complaint;
 *   min      fewest characters of the complaint;
 *   max      most characters of the complaint;
 *   notice   array( text, type: success | error ) after the form was sent, or null.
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
<section class="arnsmesu-lst-complaint" id="<?php echo esc_attr( $arnsmesu_id ); ?>" aria-labelledby="<?php echo esc_attr( $arnsmesu_id . '-title' ); ?>">
	<h2 class="arnsmesu-lst-complaint__title" id="<?php echo esc_attr( $arnsmesu_id . '-title' ); ?>"><?php esc_html_e( 'Complaint about the decision on your report', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
	<?php if ( $arnsmesu_notice ) : ?>
		<p class="arnsmesu-lst-complaint__notice arnsmesu-lst-complaint__notice--<?php echo esc_attr( $arnsmesu_notice['type'] ); ?>" role="<?php echo 'error' === $arnsmesu_notice['type'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $arnsmesu_notice['text'] ); ?></p>
	<?php endif; ?>
	<?php if ( 'closed' === $arnsmesu_mode && 0 === (int) $arnsmesu_listing['report'] ) : ?>
		<p class="arnsmesu-lst-complaint__state"><?php esc_html_e( 'This link is not valid any more. If you still disagree with a decision, reply to its e-mail.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php else : ?>
		<dl class="arnsmesu-lst-complaint__reasons">
			<dt><?php esc_html_e( 'Listing', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php echo esc_html( $arnsmesu_listing['listing'] ); ?></dd>
			<dt><?php esc_html_e( 'Report', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php echo esc_html( '#' . (int) $arnsmesu_listing['report'] ); ?></dd>
			<dt><?php esc_html_e( 'Decision', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd>
				<?php
				/* translators: 1: the decision, 2: its date. */
				echo esc_html( sprintf( __( '%1$s on %2$s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['decision'], $arnsmesu_listing['decided'] ) );
				?>
			</dd>
			<?php if ( '' !== $arnsmesu_listing['reasons'] ) : ?>
				<dt><?php esc_html_e( 'Our note', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
				<dd><?php echo nl2br( esc_html( $arnsmesu_listing['reasons'] ) ); ?></dd>
			<?php endif; ?>
			<dt><?php esc_html_e( 'How it was decided', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
			<dd><?php esc_html_e( 'By a person, not by automated means.', 'arn-smart-site-utilities-for-elementor' ); ?></dd>
		</dl>
		<?php if ( 'form' === $arnsmesu_mode ) : ?>
			<form class="arnsmesu-lst-complaint__form" method="post" action="<?php echo esc_url( $arnsmesu_listing['action'] ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( ARNSMESU_Listings_Reports::COMPLAINT_ACTION ); ?>">
				<input type="hidden" name="<?php echo esc_attr( ARNSMESU_Listings_Reports::COMPLAINT_ARG ); ?>" value="<?php echo esc_attr( $arnsmesu_listing['value'] ); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $arnsmesu_listing['nonce'] ); ?>">
				<p class="arnsmesu-lst-complaint__field">
					<label for="<?php echo esc_attr( $arnsmesu_id . '-text' ); ?>"><?php esc_html_e( 'Why is the decision wrong? (required)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<span class="arnsmesu-lst-complaint__hint" id="<?php echo esc_attr( $arnsmesu_id . '-hint' ); ?>">
						<?php
						printf(
							/* translators: 1: last day of the complaint period, 2: fewest characters, 3: most characters. */
							esc_html__( 'You can complain once, until %1$s. A person reviews every complaint. %2$d to %3$d characters.', 'arn-smart-site-utilities-for-elementor' ),
							esc_html( $arnsmesu_listing['until'] ),
							(int) $arnsmesu_listing['min'],
							(int) $arnsmesu_listing['max']
						);
						?>
					</span>
					<textarea id="<?php echo esc_attr( $arnsmesu_id . '-text' ); ?>" name="complaint" rows="5" minlength="<?php echo esc_attr( (string) $arnsmesu_listing['min'] ); ?>" maxlength="<?php echo esc_attr( (string) $arnsmesu_listing['max'] ); ?>" required aria-describedby="<?php echo esc_attr( $arnsmesu_id . '-hint' ); ?>"></textarea>
				</p>
				<p class="arnsmesu-lst-complaint__actions">
					<button type="submit" class="arnsmesu-lst-complaint__submit"><?php esc_html_e( 'Send complaint', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</p>
			</form>
		<?php elseif ( 'open' === $arnsmesu_mode ) : ?>
			<p class="arnsmesu-lst-complaint__state">
				<?php
				/* translators: %s: date of the complaint. */
				echo esc_html( sprintf( __( 'You complained on %s. A person will decide and tell you by e-mail.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['sent'] ) );
				?>
			</p>
		<?php elseif ( 'upheld' === $arnsmesu_mode ) : ?>
			<p class="arnsmesu-lst-complaint__state"><?php esc_html_e( 'Your complaint was reviewed by a person: the decision stays.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php if ( '' !== $arnsmesu_listing['note'] ) : ?>
				<p class="arnsmesu-lst-complaint__state"><?php echo nl2br( esc_html( $arnsmesu_listing['note'] ) ); ?></p>
			<?php endif; ?>
		<?php else : ?>
			<p class="arnsmesu-lst-complaint__state">
				<?php
				/* translators: %s: last day of the complaint period. */
				echo esc_html( sprintf( __( 'The complaint period ended on %s.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['until'] ) );
				?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
	<p class="arnsmesu-lst-complaint__redress"><?php esc_html_e( 'You can also turn to a certified out-of-court dispute settlement body or to the courts.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
</section>
