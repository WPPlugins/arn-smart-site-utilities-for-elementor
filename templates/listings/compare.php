<?php
/**
 * Listings: the comparison table, a column per listing. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/compare.php.
 *
 * $arnsmesu_listing:
 *   columns  listing ID => array( 'post' (WP_Post), 'url', 'image' (escaped HTML) );
 *   rows     key => array( 'label', 'values' => listing ID => plain text ).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="arnsmesu-lst-compare" role="region" aria-label="<?php esc_attr_e( 'Listings compared', 'arn-smart-site-utilities-for-elementor' ); ?>" tabindex="0">
	<table class="arnsmesu-lst-compare__table">
		<caption class="arnsmesu-lst-sr"><?php esc_html_e( 'Listings compared side by side', 'arn-smart-site-utilities-for-elementor' ); ?></caption>
		<thead>
			<tr>
				<td></td>
				<?php foreach ( $arnsmesu_listing['columns'] as $arnsmesu_id => $arnsmesu_column ) : ?>
					<th scope="col" class="arnsmesu-lst-compare__listing">
						<a class="arnsmesu-lst-compare__media" href="<?php echo esc_url( $arnsmesu_column['url'] ); ?>" tabindex="-1" aria-hidden="true"><?php echo $arnsmesu_column['image']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() or a fixed box. ?></a>
						<a class="arnsmesu-lst-compare__title" href="<?php echo esc_url( $arnsmesu_column['url'] ); ?>"><?php echo esc_html( get_the_title( $arnsmesu_column['post'] ) ); ?></a>
						<button type="button" class="arnsmesu-lst-compare-toggle" data-arnsmesu-list="compare" data-id="<?php echo esc_attr( (string) $arnsmesu_id ); ?>" data-type="<?php echo esc_attr( $arnsmesu_column['post']->post_type ); ?>" aria-pressed="true">
							<?php esc_html_e( 'Remove', 'arn-smart-site-utilities-for-elementor' ); ?><span class="arnsmesu-lst-sr"> <?php echo esc_html( ARNSMESU_Listings_Render::title_text( $arnsmesu_column['post'] ) ); ?></span>
						</button>
					</th>
				<?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $arnsmesu_listing['rows'] as $arnsmesu_row ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $arnsmesu_row['label'] ); ?></th>
					<?php foreach ( array_keys( $arnsmesu_listing['columns'] ) as $arnsmesu_id ) : ?>
						<?php if ( isset( $arnsmesu_row['values'][ $arnsmesu_id ] ) && '' !== $arnsmesu_row['values'][ $arnsmesu_id ] ) : ?>
							<td><?php echo nl2br( esc_html( $arnsmesu_row['values'][ $arnsmesu_id ] ) ); ?></td>
						<?php else : ?>
							<td><span aria-hidden="true">—</span><span class="arnsmesu-lst-sr"><?php esc_html_e( 'None', 'arn-smart-site-utilities-for-elementor' ); ?></span></td>
						<?php endif; ?>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
