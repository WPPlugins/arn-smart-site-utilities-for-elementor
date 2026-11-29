<?php
/**
 * Listings: a visitor's manage link — the one listing with its actions — or, without a valid
 * link, the form that sends a new link. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/manage.php.
 *
 * $arnsmesu_listing:
 *   notice    escaped notice HTML or '';
 *   row       the listing (ARNSMESU_Listings_Dashboard::row()) or null;
 *   link_form the new link form (id, action, honeypot, hidden name => value) or array().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_manage = $arnsmesu_listing;
$arnsmesu_row    = $arnsmesu_manage['row'];
$arnsmesu_form   = $arnsmesu_manage['link_form'];
?>
<div class="arnsmesu-lst arnsmesu-lst-owner arnsmesu-lst-manage">
	<?php echo $arnsmesu_manage['notice']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped notice. ?>

	<?php if ( null !== $arnsmesu_row ) : ?>
		<h2 class="arnsmesu-lst-owner__title"><?php esc_html_e( 'Manage your listing', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
		<div class="arnsmesu-lst-manage__card">
			<h3 class="arnsmesu-lst-manage__name">
				<?php if ( '' !== $arnsmesu_row['url'] ) : ?>
					<a href="<?php echo esc_url( $arnsmesu_row['url'] ); ?>"><?php echo esc_html( $arnsmesu_row['title'] ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $arnsmesu_row['title'] ); ?>
				<?php endif; ?>
			</h3>
			<dl class="arnsmesu-lst-manage__facts">
				<div>
					<dt><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
					<dd><span class="arnsmesu-lst-status arnsmesu-lst-status--<?php echo esc_attr( $arnsmesu_row['status_key'] ); ?>"><?php echo esc_html( $arnsmesu_row['status'] ); ?></span></dd>
				</div>
				<?php if ( '' !== $arnsmesu_row['state'] ) : ?>
					<div>
						<dt><?php esc_html_e( 'Marked', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
						<dd><?php echo esc_html( $arnsmesu_row['state'] ); ?></dd>
					</div>
				<?php endif; ?>
				<?php if ( '' !== $arnsmesu_row['expires'] ) : ?>
					<div>
						<dt><?php esc_html_e( 'Expires', 'arn-smart-site-utilities-for-elementor' ); ?></dt>
						<dd><?php echo esc_html( $arnsmesu_row['expires'] ); ?></dd>
					</div>
				<?php endif; ?>
			</dl>
			<?php if ( '' !== $arnsmesu_row['note'] ) : ?>
				<p class="arnsmesu-lst-table__note"><?php echo esc_html( $arnsmesu_row['note'] ); ?></p>
			<?php endif; ?>
			<?php if ( array() !== $arnsmesu_row['actions'] ) : ?>
				<div class="arnsmesu-lst-row-actions">
					<?php echo implode( '', $arnsmesu_row['actions'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped HTML of the row actions (arnsmesu/listings/dashboard_row_actions). ?>
				</div>
			<?php endif; ?>
		</div>
		<p class="arnsmesu-lst-owner__note"><?php esc_html_e( 'Keep the link of your e-mail private: anyone who has it can manage this listing.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php endif; ?>

	<?php if ( array() !== $arnsmesu_form ) : ?>
		<form class="arnsmesu-lst-form arnsmesu-lst-link-form" method="post" action="<?php echo esc_url( $arnsmesu_form['action'] ); ?>" novalidate>
			<h3 class="arnsmesu-lst-form__legend"><?php esc_html_e( 'Posted without an account?', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
			<p class="arnsmesu-lst-field__help" id="<?php echo esc_attr( $arnsmesu_form['id'] . '-help' ); ?>"><?php esc_html_e( 'Enter the e-mail address you posted with. We send new links to manage those listings to that address.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php foreach ( $arnsmesu_form['hidden'] as $arnsmesu_name => $arnsmesu_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $arnsmesu_name ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_value ); ?>">
			<?php endforeach; ?>
			<div class="arnsmesu-lst-hp" aria-hidden="true">
				<label for="<?php echo esc_attr( $arnsmesu_form['id'] . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $arnsmesu_form['id'] . '-hp' ); ?>" name="<?php echo esc_attr( $arnsmesu_form['honeypot'] ); ?>" value="" tabindex="-1" autocomplete="off">
			</div>
			<div class="arnsmesu-lst-link-form__row">
				<div class="arnsmesu-lst-field">
					<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_form['id'] . '-email' ); ?>"><?php esc_html_e( 'E-mail address', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					<input class="arnsmesu-lst-input" type="email" id="<?php echo esc_attr( $arnsmesu_form['id'] . '-email' ); ?>" name="arnsmesu_lst_email" autocomplete="email" required aria-required="true" aria-describedby="<?php echo esc_attr( $arnsmesu_form['id'] . '-help' ); ?>">
				</div>
				<button type="submit" class="arnsmesu-lst-button"><?php esc_html_e( 'Send me a new link', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</div>
		</form>
	<?php endif; ?>
</div>
