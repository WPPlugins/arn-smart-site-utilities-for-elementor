<?php
/**
 * Listings: the owner's listings page. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/dashboard.php.
 *
 * $arnsmesu_listing:
 *   guest     whether the visitor has no account (sign-in link and new manage link form);
 *   notice    escaped notice HTML or '';
 *   login     sign-in address (guest);
 *   register  registration address or '' (guest);
 *   link_form new manage link form (guest): id, action, honeypot, hidden (name => value);
 *   rows      the user's listings, each: id, title, url ('' when not published), type,
 *             status, status_key, state, expires, note, actions (key => escaped HTML);
 *   pages     escaped page links or '';
 *   submit    address of the submission page or '';
 *   favorites address of the saved listings page or ''.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_page = $arnsmesu_listing;
?>
<div class="arnsmesu-lst arnsmesu-lst-owner arnsmesu-lst-dashboard">
	<h2 class="arnsmesu-lst-owner__title"><?php esc_html_e( 'My listings', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
	<?php echo $arnsmesu_page['notice']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped notice. ?>

	<?php if ( '' !== $arnsmesu_page['submit'] || '' !== $arnsmesu_page['favorites'] ) : ?>
		<p class="arnsmesu-lst-owner__links">
			<?php if ( '' !== $arnsmesu_page['submit'] ) : ?>
				<a class="arnsmesu-lst-button" href="<?php echo esc_url( $arnsmesu_page['submit'] ); ?>"><?php esc_html_e( 'Post a listing', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			<?php endif; ?>
			<?php if ( '' !== $arnsmesu_page['favorites'] ) : ?>
				<a class="arnsmesu-lst-button arnsmesu-lst-button--quiet" href="<?php echo esc_url( $arnsmesu_page['favorites'] ); ?>"><?php esc_html_e( 'Saved listings', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( $arnsmesu_page['guest'] ) : ?>
		<p class="arnsmesu-lst-login">
			<a class="arnsmesu-lst-button" href="<?php echo esc_url( $arnsmesu_page['login'] ); ?>"><?php esc_html_e( 'Sign in to see your listings', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			<?php if ( '' !== $arnsmesu_page['register'] ) : ?>
				<a class="arnsmesu-lst-button arnsmesu-lst-button--quiet" href="<?php echo esc_url( $arnsmesu_page['register'] ); ?>"><?php esc_html_e( 'Create an account', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
		$arnsmesu_manage = ARNSMESU_Listings_Frontend::template(
			'manage',
			array(
				'notice'    => '',
				'row'       => null,
				'link_form' => $arnsmesu_page['link_form'],
			)
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its output.
		echo $arnsmesu_manage;
		?>
	<?php elseif ( array() === $arnsmesu_page['rows'] ) : ?>
		<p class="arnsmesu-lst-empty"><?php esc_html_e( 'You have no listings yet.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php else : ?>
		<div class="arnsmesu-lst-table-wrap">
			<table class="arnsmesu-lst-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Listing', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Marked', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Expires', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $arnsmesu_page['rows'] as $arnsmesu_row ) : ?>
						<tr>
							<th scope="row" data-label="<?php esc_attr_e( 'Listing', 'arn-smart-site-utilities-for-elementor' ); ?>">
								<?php if ( '' !== $arnsmesu_row['url'] ) : ?>
									<a href="<?php echo esc_url( $arnsmesu_row['url'] ); ?>"><?php echo esc_html( $arnsmesu_row['title'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $arnsmesu_row['title'] ); ?>
								<?php endif; ?>
								<span class="arnsmesu-lst-table__type"><?php echo esc_html( $arnsmesu_row['type'] ); ?></span>
								<?php if ( '' !== $arnsmesu_row['note'] ) : ?>
									<span class="arnsmesu-lst-table__note"><?php echo esc_html( $arnsmesu_row['note'] ); ?></span>
								<?php endif; ?>
							</th>
							<td data-label="<?php esc_attr_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?>">
								<span class="arnsmesu-lst-status arnsmesu-lst-status--<?php echo esc_attr( $arnsmesu_row['status_key'] ); ?>"><?php echo esc_html( $arnsmesu_row['status'] ); ?></span>
							</td>
							<td data-label="<?php esc_attr_e( 'Marked', 'arn-smart-site-utilities-for-elementor' ); ?>"><?php echo esc_html( '' !== $arnsmesu_row['state'] ? $arnsmesu_row['state'] : '—' ); ?></td>
							<td data-label="<?php esc_attr_e( 'Expires', 'arn-smart-site-utilities-for-elementor' ); ?>"><?php echo esc_html( '' !== $arnsmesu_row['expires'] ? $arnsmesu_row['expires'] : '—' ); ?></td>
							<td data-label="<?php esc_attr_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?>">
								<div class="arnsmesu-lst-row-actions">
									<?php echo implode( '', $arnsmesu_row['actions'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped HTML of the row actions (arnsmesu/listings/dashboard_row_actions). ?>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php echo $arnsmesu_page['pages']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped page links. ?>
	<?php endif; ?>
</div>
