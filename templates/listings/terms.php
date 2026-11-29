<?php
/**
 * Listings: term cards (categories, makes, locations …) with their number of published
 * listings. A theme replaces it with arn-smart-site-utilities-for-elementor/listings/terms.php.
 *
 * $arnsmesu_listing:
 *   taxonomy  taxonomy;
 *   heading   tag of the term names (h2 … h6);
 *   items     each array( 'name', 'url' ('' without a page), 'count', 'text' (the count as words) ).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_heading = $arnsmesu_listing['heading'];
?>
<ul class="arnsmesu-lst arnsmesu-lst-terms" role="list" data-taxonomy="<?php echo esc_attr( $arnsmesu_listing['taxonomy'] ); ?>">
	<?php foreach ( $arnsmesu_listing['items'] as $arnsmesu_item ) : ?>
		<li class="arnsmesu-lst-terms__item">
			<?php if ( '' !== $arnsmesu_item['url'] ) : ?>
				<a class="arnsmesu-lst-term" href="<?php echo esc_url( $arnsmesu_item['url'] ); ?>">
			<?php else : ?>
				<div class="arnsmesu-lst-term">
			<?php endif; ?>
				<<?php echo esc_html( $arnsmesu_heading ); ?> class="arnsmesu-lst-term__name"><?php echo esc_html( $arnsmesu_item['name'] ); ?></<?php echo esc_html( $arnsmesu_heading ); ?>>
				<span class="arnsmesu-lst-term__count"><?php echo esc_html( $arnsmesu_item['text'] ); ?></span>
			<?php if ( '' !== $arnsmesu_item['url'] ) : ?>
				</a>
			<?php else : ?>
				</div>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
