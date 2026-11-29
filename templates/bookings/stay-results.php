<?php
/**
 * Bookings: the stay results list (ARNSMESU_Bookings_Stay_Front::results()).
 *
 * Every unit with its "from" price is drawn here (no availability, so a cached
 * page stays right). With dates in the address the list carries the search
 * (data-query) and the script asks the search route for the units free on
 * those dates, then draws them from the card template with the total for the
 * stay, "few left" and the button of a booking or a request. The status line
 * (aria-live) says what was found. Every value is escaped; the script writes
 * text only.
 *
 * @var array $arnsmesu_stay id, unit, cards (title, url, image, from), query, show_image, texts.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_texts = $arnsmesu_stay['texts'];
?>
<div class="arnsmesu-stay arnsmesu-stay-results" id="<?php echo esc_attr( $arnsmesu_stay['id'] ); ?>"<?php echo $arnsmesu_stay['query'] ? ' data-query="' . esc_attr( (string) wp_json_encode( $arnsmesu_stay['query'] ) ) . '"' : ''; ?> data-texts="<?php echo esc_attr( (string) wp_json_encode( $arnsmesu_texts ) ); ?>">
	<p class="arnsmesu-stay__status" role="status" aria-live="polite" data-status></p>

	<ul class="arnsmesu-stay-results__list" data-list<?php echo $arnsmesu_stay['query'] ? ' aria-busy="true"' : ''; ?>>
		<?php foreach ( $arnsmesu_stay['cards'] as $arnsmesu_card ) : ?>
			<li class="arnsmesu-stay-results__item">
				<article class="arnsmesu-stay-card">
					<?php if ( '' !== $arnsmesu_card['image'] ) : ?>
						<div class="arnsmesu-stay-card__media">
							<?php echo wp_kses_post( $arnsmesu_card['image'] ); ?>
						</div>
					<?php endif; ?>
					<div class="arnsmesu-stay-card__body">
						<h3 class="arnsmesu-stay-card__title">
							<?php if ( '' !== $arnsmesu_card['url'] ) : ?>
								<a href="<?php echo esc_url( $arnsmesu_card['url'] ); ?>"><?php echo esc_html( $arnsmesu_card['title'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $arnsmesu_card['title'] ); ?>
							<?php endif; ?>
						</h3>
						<?php if ( '' !== $arnsmesu_card['from'] ) : ?>
							<p class="arnsmesu-stay-card__price"><?php echo esc_html( $arnsmesu_card['from'] ); ?></p>
						<?php endif; ?>
					</div>
				</article>
			</li>
		<?php endforeach; ?>
	</ul>

	<p class="arnsmesu-stay-results__empty" data-empty hidden><?php echo esc_html( $arnsmesu_texts['empty'] ); ?></p>

	<template data-card>
		<li class="arnsmesu-stay-results__item">
			<article class="arnsmesu-stay-card">
				<?php if ( $arnsmesu_stay['show_image'] ) : ?>
					<div class="arnsmesu-stay-card__media" data-card-media hidden></div>
				<?php endif; ?>
				<div class="arnsmesu-stay-card__body">
					<h3 class="arnsmesu-stay-card__title" data-card-title></h3>
					<p class="arnsmesu-stay-card__few" data-card-few hidden></p>
					<p class="arnsmesu-stay-card__price" data-card-price></p>
					<a class="arnsmesu-stay__submit arnsmesu-stay-card__button" data-card-button hidden></a>
				</div>
			</article>
		</li>
	</template>
</div>
