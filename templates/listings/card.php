<?php
/**
 * Listings: a listing card. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/card.php.
 *
 * $arnsmesu_listing:
 *   post     the listing (WP_Post);
 *   id       ID of the card;
 *   url      address of the listing;
 *   heading  tag of the title (h2 … h6);
 *   image    image tag or the placeholder box (escaped HTML);
 *   badges   state and price drop badges (escaped HTML or '');
 *   price    price (escaped HTML or '');
 *   location place as plain text ('' none);
 *   fields   up to four fields, each array( 'label', 'value' ) as plain text;
 *   buttons  favorite and compare buttons (escaped HTML or '').
 * After the buttons the action arnsmesu/listings/card_actions ( $post ) runs.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_heading = $arnsmesu_listing['heading'];
?>
<article class="arnsmesu-lst-card" aria-labelledby="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>">
	<a class="arnsmesu-lst-card__media" href="<?php echo esc_url( $arnsmesu_listing['url'] ); ?>" tabindex="-1" aria-hidden="true">
		<?php echo $arnsmesu_listing['image']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() or a fixed box. ?>
	</a>
	<?php if ( '' !== $arnsmesu_listing['badges'] ) : ?>
		<div class="arnsmesu-lst-card__badges"><?php echo $arnsmesu_listing['badges']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped badges. ?></div>
	<?php endif; ?>
	<div class="arnsmesu-lst-card__body">
		<<?php echo esc_html( $arnsmesu_heading ); ?> class="arnsmesu-lst-card__title" id="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>">
			<a href="<?php echo esc_url( $arnsmesu_listing['url'] ); ?>"><?php echo esc_html( get_the_title( $arnsmesu_listing['post'] ) ); ?></a>
		</<?php echo esc_html( $arnsmesu_heading ); ?>>
		<?php if ( '' !== $arnsmesu_listing['price'] ) : ?>
			<p class="arnsmesu-lst-card__price"><?php echo $arnsmesu_listing['price']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped price. ?></p>
		<?php endif; ?>
		<?php if ( '' !== $arnsmesu_listing['location'] ) : ?>
			<p class="arnsmesu-lst-card__location"><?php echo esc_html( $arnsmesu_listing['location'] ); ?></p>
		<?php endif; ?>
		<?php if ( array() !== $arnsmesu_listing['fields'] ) : ?>
			<ul class="arnsmesu-lst-card__fields" role="list">
				<?php foreach ( $arnsmesu_listing['fields'] as $arnsmesu_field ) : ?>
					<li class="arnsmesu-lst-card__field">
						<span class="arnsmesu-lst-card__label"><?php echo esc_html( $arnsmesu_field['label'] ); ?></span>
						<span class="arnsmesu-lst-card__value"><?php echo esc_html( $arnsmesu_field['value'] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
	ob_start();
	/**
	 * After the favorite and compare buttons of a listing card.
	 *
	 * @param WP_Post $post Listing.
	 */
	do_action( 'arnsmesu/listings/card_actions', $arnsmesu_listing['post'] );
	$arnsmesu_actions = $arnsmesu_listing['buttons'] . trim( (string) ob_get_clean() );
	?>
	<?php if ( '' !== $arnsmesu_actions ) : ?>
		<div class="arnsmesu-lst-card__actions"><?php echo $arnsmesu_actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped buttons and the output of the action. ?></div>
	<?php endif; ?>
</article>
