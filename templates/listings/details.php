<?php
/**
 * Listings: the details of a listing — gallery, head (title, badges, price, place, phone,
 * video and tour links, favorite and compare buttons), key facts, the content (in the
 * module's own page layout), map, the actions area and what follows. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/details.php.
 *
 * $arnsmesu_listing:
 *   post     the listing (WP_Post);
 *   id       ID of the block;
 *   title    whether the title is printed (h1; the module's own page layout);
 *   content  whether the post content is printed after the facts (the same layout);
 *   gallery  photos (ARNSMESU_Listings_Render::gallery()), each: id, main (tag of the first
 *            photo), thumb (thumbnail tag), full, src, srcset, sizes, width, height, alt;
 *   badges   escaped HTML or '';
 *   price    escaped HTML or '';
 *   location plain text or '';
 *   phone    phone number to show ('' when the listing does not show it);
 *   video    video address or '';
 *   tour     virtual tour address or '';
 *   buttons  escaped HTML or '';
 *   facts    field key => array( 'label', 'value' ) as plain text;
 *   map      the map block (escaped HTML) or ''.
 * Actions: arnsmesu/listings/details_actions ( $post ) inside the actions area (contact,
 * report, owner links), arnsmesu/listings/details_after ( $post ) at the end (job apply).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_post    = $arnsmesu_listing['post'];
$arnsmesu_gallery = $arnsmesu_listing['gallery'];
$arnsmesu_count   = count( $arnsmesu_gallery );
?>
<div class="arnsmesu-lst arnsmesu-lst-details" id="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>">
	<?php if ( $arnsmesu_count > 0 ) : ?>
		<div class="arnsmesu-lst-gallery" data-arnsmesu-gallery>
			<figure class="arnsmesu-lst-gallery__main">
				<?php echo $arnsmesu_gallery[0]['main']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image(). ?>
				<?php if ( $arnsmesu_count > 1 ) : ?>
					<button type="button" class="arnsmesu-lst-gallery__step arnsmesu-lst-gallery__step--prev" data-arnsmesu-step="-1" aria-label="<?php esc_attr_e( 'Previous photo', 'arn-smart-site-utilities-for-elementor' ); ?>" hidden><span aria-hidden="true">‹</span></button>
					<button type="button" class="arnsmesu-lst-gallery__step arnsmesu-lst-gallery__step--next" data-arnsmesu-step="1" aria-label="<?php esc_attr_e( 'Next photo', 'arn-smart-site-utilities-for-elementor' ); ?>" hidden><span aria-hidden="true">›</span></button>
				<?php endif; ?>
			</figure>
			<?php if ( $arnsmesu_count > 1 ) : ?>
				<p class="arnsmesu-lst-sr" aria-live="polite" data-arnsmesu-gallery-status></p>
				<ul class="arnsmesu-lst-gallery__thumbs" role="list" aria-label="<?php esc_attr_e( 'Photos', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<?php foreach ( $arnsmesu_gallery as $arnsmesu_index => $arnsmesu_photo ) : ?>
						<li class="arnsmesu-lst-gallery__item">
							<a class="arnsmesu-lst-gallery__thumb" href="<?php echo esc_url( $arnsmesu_photo['full'] ); ?>" data-src="<?php echo esc_url( $arnsmesu_photo['src'] ); ?>" data-srcset="<?php echo esc_attr( $arnsmesu_photo['srcset'] ); ?>" data-sizes="<?php echo esc_attr( $arnsmesu_photo['sizes'] ); ?>" data-width="<?php echo esc_attr( (string) $arnsmesu_photo['width'] ); ?>" data-height="<?php echo esc_attr( (string) $arnsmesu_photo['height'] ); ?>" data-alt="<?php echo esc_attr( $arnsmesu_photo['alt'] ); ?>"<?php echo 0 === $arnsmesu_index ? ' aria-current="true"' : ''; ?>>
								<?php echo $arnsmesu_photo['thumb']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image(). ?>
								<span class="arnsmesu-lst-sr">
									<?php
									/* translators: 1: number of the photo, 2: number of photos. */
									echo esc_html( sprintf( __( 'Photo %1$d of %2$d', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_index + 1, $arnsmesu_count ) );
									?>
								</span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="arnsmesu-lst-gallery arnsmesu-lst-gallery--empty">
			<span class="arnsmesu-lst-gallery__placeholder" aria-hidden="true"></span>
		</div>
	<?php endif; ?>

	<div class="arnsmesu-lst-details__head">
		<?php if ( $arnsmesu_listing['title'] ) : ?>
			<h1 class="arnsmesu-lst-details__title"><?php echo esc_html( get_the_title( $arnsmesu_post ) ); ?></h1>
		<?php endif; ?>
		<?php if ( '' !== $arnsmesu_listing['badges'] ) : ?>
			<div class="arnsmesu-lst-details__badges"><?php echo $arnsmesu_listing['badges']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped badges. ?></div>
		<?php endif; ?>
		<?php if ( '' !== $arnsmesu_listing['price'] ) : ?>
			<p class="arnsmesu-lst-details__price"><?php echo $arnsmesu_listing['price']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped price. ?></p>
		<?php endif; ?>
		<?php if ( '' !== $arnsmesu_listing['location'] ) : ?>
			<p class="arnsmesu-lst-details__location"><?php echo esc_html( $arnsmesu_listing['location'] ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $arnsmesu_listing['phone'] || '' !== $arnsmesu_listing['video'] || '' !== $arnsmesu_listing['tour'] ) : ?>
			<ul class="arnsmesu-lst-details__links" role="list">
				<?php if ( '' !== $arnsmesu_listing['phone'] ) : ?>
					<li>
						<a class="arnsmesu-lst-details__phone" href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $arnsmesu_listing['phone'] ) ); ?>">
							<span class="arnsmesu-lst-sr"><?php esc_html_e( 'Phone:', 'arn-smart-site-utilities-for-elementor' ); ?> </span><?php echo esc_html( $arnsmesu_listing['phone'] ); ?>
						</a>
					</li>
				<?php endif; ?>
				<?php if ( '' !== $arnsmesu_listing['video'] ) : ?>
					<li><a href="<?php echo esc_url( $arnsmesu_listing['video'] ); ?>" rel="noopener"><?php esc_html_e( 'Watch the video', 'arn-smart-site-utilities-for-elementor' ); ?></a></li>
				<?php endif; ?>
				<?php if ( '' !== $arnsmesu_listing['tour'] ) : ?>
					<li><a href="<?php echo esc_url( $arnsmesu_listing['tour'] ); ?>" rel="noopener"><?php esc_html_e( 'Open the virtual tour', 'arn-smart-site-utilities-for-elementor' ); ?></a></li>
				<?php endif; ?>
			</ul>
		<?php endif; ?>
		<?php if ( '' !== $arnsmesu_listing['buttons'] ) : ?>
			<div class="arnsmesu-lst-details__buttons"><?php echo $arnsmesu_listing['buttons']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped buttons. ?></div>
		<?php endif; ?>
	</div>

	<?php if ( array() !== $arnsmesu_listing['facts'] ) : ?>
		<div class="arnsmesu-lst-details__facts">
			<h2 class="arnsmesu-lst-details__heading"><?php esc_html_e( 'Key facts', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<table class="arnsmesu-lst-facts">
				<tbody>
					<?php foreach ( $arnsmesu_listing['facts'] as $arnsmesu_fact ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $arnsmesu_fact['label'] ); ?></th>
							<td><?php echo nl2br( esc_html( $arnsmesu_fact['value'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>

	<?php if ( $arnsmesu_listing['content'] ) : ?>
		<div class="arnsmesu-lst-details__content entry-content">
			<?php ARNSMESU_Listings_Frontend::print_content(); ?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $arnsmesu_listing['map'] ) : ?>
		<div class="arnsmesu-lst-details__map">
			<h2 class="arnsmesu-lst-details__heading"><?php esc_html_e( 'Location', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<?php echo $arnsmesu_listing['map']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped map block. ?>
		</div>
	<?php endif; ?>

	<?php
	ob_start();
	/**
	 * Inside the actions area of a listing's details (contact the owner, report, owner links).
	 *
	 * @param WP_Post $post Listing.
	 */
	do_action( 'arnsmesu/listings/details_actions', $arnsmesu_post );
	$arnsmesu_actions = trim( (string) ob_get_clean() );
	?>
	<?php if ( '' !== $arnsmesu_actions ) : ?>
		<div class="arnsmesu-lst-actions"><?php echo $arnsmesu_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output of the action's callbacks, which escape it. ?></div>
	<?php endif; ?>
	<?php
	/**
	 * At the end of a listing's details (the job apply form).
	 *
	 * @param WP_Post $post Listing.
	 */
	do_action( 'arnsmesu/listings/details_after', $arnsmesu_post );
	?>
</div>
