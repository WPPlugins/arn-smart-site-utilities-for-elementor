<?php
/**
 * Menu & Orders: one dish of the menu block.
 *
 * A theme replaces it with arn-smart-site-utilities-for-elementor/dining/item.php.
 * $arnsmesu_dining:
 *   uid     ID prefix of the block;
 *   item    the dish (ARNSMESU_Dining_Front::item());
 *   tag     tag of its name (h3–h6);
 *   hidden  whether the filters of the request hide it.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_dn_item = $arnsmesu_dining['item'];
$arnsmesu_dn_name = $arnsmesu_dining['uid'] . '-i' . $arnsmesu_dn_item['id'];
?>
<li class="arnsmesu-dn-item<?php echo $arnsmesu_dn_item['sold_out'] ? ' is-sold-out' : ''; ?>" data-arnsmesu-dn-item="<?php echo esc_attr( (string) $arnsmesu_dn_item['id'] ); ?>" data-diets="<?php echo esc_attr( implode( ' ', array_keys( $arnsmesu_dn_item['diets'] ) ) ); ?>" data-allergens="<?php echo esc_attr( implode( ' ', array_keys( $arnsmesu_dn_item['allergens'] ) ) ); ?>"<?php echo $arnsmesu_dining['hidden'] ? ' hidden' : ''; ?>>
	<article class="arnsmesu-dn-item-card" aria-labelledby="<?php echo esc_attr( $arnsmesu_dn_name ); ?>">
		<?php if ( $arnsmesu_dn_item['image'] > 0 ) : ?>
			<?php
			echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress builds and escapes the image tag.
				$arnsmesu_dn_item['image'],
				'woocommerce_thumbnail',
				false,
				array(
					'class'   => 'arnsmesu-dn-item-image',
					'loading' => 'lazy',
					'alt'     => '',
				)
			);
			?>
		<?php endif; ?>
		<div class="arnsmesu-dn-item-text">
			<div class="arnsmesu-dn-item-head">
				<<?php echo esc_html( $arnsmesu_dining['tag'] ); ?> class="arnsmesu-dn-item-name" id="<?php echo esc_attr( $arnsmesu_dn_name ); ?>"><?php echo esc_html( $arnsmesu_dn_item['name'] ); ?></<?php echo esc_html( $arnsmesu_dining['tag'] ); ?>>
				<span class="arnsmesu-dn-price"><?php echo wp_kses_post( $arnsmesu_dn_item['price_html'] ); ?></span>
			</div>
			<?php if ( '' !== trim( (string) $arnsmesu_dn_item['description'] ) ) : ?>
				<div class="arnsmesu-dn-description"><?php echo wp_kses_post( wpautop( $arnsmesu_dn_item['description'] ) ); ?></div>
			<?php endif; ?>
			<?php if ( array() !== $arnsmesu_dn_item['diets'] ) : ?>
				<ul class="arnsmesu-dn-diets" aria-label="<?php esc_attr_e( 'Diet', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<?php foreach ( $arnsmesu_dn_item['diets'] as $arnsmesu_dn_key => $arnsmesu_dn_diet ) : ?>
						<li class="arnsmesu-dn-diet arnsmesu-dn-diet--<?php echo esc_attr( $arnsmesu_dn_key ); ?>">
							<?php echo ARNSMESU_Dining_Front::icon( $arnsmesu_dn_diet['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with esc_attr(). ?>
							<span><?php echo esc_html( $arnsmesu_dn_diet['name'] ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( array() !== $arnsmesu_dn_item['allergens'] ) : ?>
				<p class="arnsmesu-dn-allergens">
					<?php
					/* translators: %s: allergens, comma separated. */
					echo esc_html( sprintf( __( 'Contains: %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $arnsmesu_dn_item['allergens'] ) ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( array() !== $arnsmesu_dn_item['may_contain'] ) : ?>
				<p class="arnsmesu-dn-may-contain">
					<?php
					/* translators: %s: allergens, comma separated. */
					echo esc_html( sprintf( __( 'May contain: %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $arnsmesu_dn_item['may_contain'] ) ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( $arnsmesu_dn_item['has_options'] ) : ?>
				<p class="arnsmesu-dn-has-options"><?php esc_html_e( 'Options available', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
			<?php if ( array() !== $arnsmesu_dn_item['option_allergens'] ) : ?>
				<p class="arnsmesu-dn-option-allergens">
					<?php
					/* translators: %s: allergens, comma separated. */
					echo esc_html( sprintf( __( 'Some options contain: %s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $arnsmesu_dn_item['option_allergens'] ) ) );
					?>
				</p>
			<?php endif; ?>
			<div class="arnsmesu-dn-item-actions">
				<?php if ( $arnsmesu_dn_item['sold_out'] ) : ?>
					<span class="arnsmesu-dn-badge"><?php esc_html_e( 'Sold out', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<button type="button" class="arnsmesu-dn-button arnsmesu-dn-add" disabled>
						<?php esc_html_e( 'Sold out', 'arn-smart-site-utilities-for-elementor' ); ?><span class="arnsmesu-dn-sr"> <?php echo esc_html( $arnsmesu_dn_item['name'] ); ?></span>
					</button>
				<?php elseif ( $arnsmesu_dn_item['orderable'] ) : ?>
					<a class="arnsmesu-dn-button arnsmesu-dn-add" href="<?php echo esc_url( $arnsmesu_dn_item['url'] ); ?>" data-arnsmesu-dn-add="<?php echo esc_attr( $arnsmesu_dining['uid'] . '-tpl-' . $arnsmesu_dn_item['id'] ); ?>" aria-haspopup="dialog">
						<?php esc_html_e( 'Add', 'arn-smart-site-utilities-for-elementor' ); ?><span class="arnsmesu-dn-sr"> <?php echo esc_html( $arnsmesu_dn_item['name'] ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		</div>
	</article>
</li>
