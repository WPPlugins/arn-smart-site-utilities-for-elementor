<?php
/**
 * Menu & Orders: the menu block ([arnsmesu_menu] and the Menu widget).
 *
 * A theme replaces it with arn-smart-site-utilities-for-elementor/dining/menu.php.
 * $arnsmesu_dining:
 *   uid       unique ID prefix of the block;
 *   atts      attributes (ARNSMESU_Dining_Front::atts());
 *   menus     menus with sections and dishes (ARNSMESU_Dining_Front::menus());
 *   filters   array( 'diets' => key => name, 'allergens' => key => name ), empty without filters;
 *   selected  array( 'diets' => keys, 'free' => keys ) of the request;
 *   shown     product ID => true for the dishes that pass the filters;
 *   form      array( 'action', 'hidden' => name => value ) of the filter form;
 *   print     address of the print view ('' when it is off);
 *   notice    allergen notice ('' for none);
 *   note      whether a dish takes a note; note_max its length;
 *   banner    why the dishes cannot be ordered now ('' while ordering runs).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_dn_uid     = $arnsmesu_dining['uid'];
$arnsmesu_dn_atts    = $arnsmesu_dining['atts'];
$arnsmesu_dn_level   = (int) substr( $arnsmesu_dn_atts['title_tag'], 1 );
$arnsmesu_dn_tags    = array(
	'menu'    => 'h' . $arnsmesu_dn_level,
	'section' => 'h' . min( 6, $arnsmesu_dn_level + 1 ),
	'item'    => 'h' . min( 6, $arnsmesu_dn_level + 2 ),
);
$arnsmesu_dn_filters = $arnsmesu_dining['filters'];
$arnsmesu_dn_has_any = ! empty( $arnsmesu_dn_filters['diets'] ) || ! empty( $arnsmesu_dn_filters['allergens'] );
$arnsmesu_dn_visible = count( $arnsmesu_dining['shown'] );
$arnsmesu_dn_items   = array();
?>
<div class="arnsmesu-dn-menu arnsmesu-dn-layout-<?php echo esc_attr( $arnsmesu_dn_atts['layout'] ); ?>" id="<?php echo esc_attr( $arnsmesu_dn_uid ); ?>" data-arnsmesu-dn-menu>
	<p class="arnsmesu-dn-sr arnsmesu-dn-status" role="status" aria-live="polite"></p>

	<?php if ( '' !== $arnsmesu_dining['banner'] ) : ?>
		<p class="arnsmesu-dn-banner"><?php echo esc_html( $arnsmesu_dining['banner'] ); ?></p>
	<?php endif; ?>

	<?php if ( $arnsmesu_dn_has_any ) : ?>
		<form class="arnsmesu-dn-filters" method="get" action="<?php echo esc_url( $arnsmesu_dining['form']['action'] ); ?>" aria-label="<?php esc_attr_e( 'Filter the menu', 'arn-smart-site-utilities-for-elementor' ); ?>">
			<?php foreach ( $arnsmesu_dining['form']['hidden'] as $arnsmesu_dn_name => $arnsmesu_dn_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $arnsmesu_dn_name ); ?>" value="<?php echo esc_attr( $arnsmesu_dn_value ); ?>">
			<?php endforeach; ?>
			<?php if ( ! empty( $arnsmesu_dn_filters['diets'] ) ) : ?>
				<fieldset class="arnsmesu-dn-filter">
					<legend><?php esc_html_e( 'Show dishes that are', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
					<?php foreach ( $arnsmesu_dn_filters['diets'] as $arnsmesu_dn_key => $arnsmesu_dn_name ) : ?>
						<label class="arnsmesu-dn-check">
							<input type="checkbox" name="<?php echo esc_attr( ARNSMESU_Dining_Front::DIET_ARG ); ?>[]" value="<?php echo esc_attr( $arnsmesu_dn_key ); ?>" data-arnsmesu-dn-diet <?php checked( in_array( (string) $arnsmesu_dn_key, $arnsmesu_dining['selected']['diets'], true ) ); ?>>
							<span><?php echo esc_html( $arnsmesu_dn_name ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>
			<?php if ( ! empty( $arnsmesu_dn_filters['allergens'] ) ) : ?>
				<fieldset class="arnsmesu-dn-filter">
					<legend><?php esc_html_e( 'Leave out dishes that contain', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
					<?php foreach ( $arnsmesu_dn_filters['allergens'] as $arnsmesu_dn_key => $arnsmesu_dn_name ) : ?>
						<label class="arnsmesu-dn-check">
							<input type="checkbox" name="<?php echo esc_attr( ARNSMESU_Dining_Front::FREE_ARG ); ?>[]" value="<?php echo esc_attr( $arnsmesu_dn_key ); ?>" data-arnsmesu-dn-free <?php checked( in_array( (string) $arnsmesu_dn_key, $arnsmesu_dining['selected']['free'], true ) ); ?>>
							<span><?php echo esc_html( $arnsmesu_dn_name ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>
			<p class="arnsmesu-dn-filter-actions">
				<button type="submit" class="arnsmesu-dn-button arnsmesu-dn-apply"><?php esc_html_e( 'Apply filters', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</p>
			<p class="arnsmesu-dn-filter-help"><?php esc_html_e( 'Filters look at the ingredients of each dish, not at its options or at traces. Always tell our staff about allergies.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</form>
	<?php endif; ?>

	<?php if ( '' !== $arnsmesu_dining['print'] ) : ?>
		<p class="arnsmesu-dn-print-link"><a href="<?php echo esc_url( $arnsmesu_dining['print'] ); ?>" rel="nofollow"><?php esc_html_e( 'Print menu', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
	<?php endif; ?>

	<?php
	foreach ( $arnsmesu_dining['menus'] as $arnsmesu_dn_menu ) :
		$arnsmesu_dn_menu_id = $arnsmesu_dn_uid . '-m' . $arnsmesu_dn_menu['term']->term_id;
		$arnsmesu_dn_parts   = array_merge(
			array( $arnsmesu_dn_menu ),
			$arnsmesu_dn_menu['sections']
		);
		$arnsmesu_dn_menu_vis = false;
		foreach ( ARNSMESU_Dining_Front::all_items( array( $arnsmesu_dn_menu ) ) as $arnsmesu_dn_item ) {
			$arnsmesu_dn_menu_vis = $arnsmesu_dn_menu_vis || isset( $arnsmesu_dining['shown'][ $arnsmesu_dn_item['id'] ] );
		}
		?>
		<section class="arnsmesu-dn-menu-part" aria-labelledby="<?php echo esc_attr( $arnsmesu_dn_menu_id ); ?>" data-arnsmesu-dn-part<?php echo $arnsmesu_dn_menu_vis ? '' : ' hidden'; ?>>
			<?php
			foreach ( $arnsmesu_dn_parts as $arnsmesu_dn_index => $arnsmesu_dn_part ) :
				$arnsmesu_dn_is_menu  = 0 === $arnsmesu_dn_index;
				$arnsmesu_dn_part_id  = $arnsmesu_dn_is_menu ? $arnsmesu_dn_menu_id : $arnsmesu_dn_uid . '-s' . $arnsmesu_dn_part['term']->term_id;
				$arnsmesu_dn_tag      = $arnsmesu_dn_is_menu ? $arnsmesu_dn_tags['menu'] : $arnsmesu_dn_tags['section'];
				$arnsmesu_dn_part_vis = false;
				foreach ( $arnsmesu_dn_part['items'] as $arnsmesu_dn_item ) {
					$arnsmesu_dn_part_vis = $arnsmesu_dn_part_vis || isset( $arnsmesu_dining['shown'][ $arnsmesu_dn_item['id'] ] );
				}
				if ( ! $arnsmesu_dn_is_menu ) :
					?>
					<section class="arnsmesu-dn-section" aria-labelledby="<?php echo esc_attr( $arnsmesu_dn_part_id ); ?>" data-arnsmesu-dn-section<?php echo $arnsmesu_dn_part_vis ? '' : ' hidden'; ?>>
					<?php
				endif;
				?>
				<header class="<?php echo esc_attr( $arnsmesu_dn_is_menu ? 'arnsmesu-dn-menu-head' : 'arnsmesu-dn-section-head' ); ?>">
					<?php if ( $arnsmesu_dn_atts['images'] && $arnsmesu_dn_part['image'] > 0 ) : ?>
						<?php
						echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress builds and escapes the image tag.
							$arnsmesu_dn_part['image'],
							'medium',
							false,
							array(
								'class'   => 'arnsmesu-dn-part-image',
								'loading' => 'lazy',
								'alt'     => '',
							)
						);
						?>
					<?php endif; ?>
					<<?php echo esc_html( $arnsmesu_dn_tag ); ?> class="arnsmesu-dn-title" id="<?php echo esc_attr( $arnsmesu_dn_part_id ); ?>"><?php echo esc_html( $arnsmesu_dn_part['title'] ); ?></<?php echo esc_html( $arnsmesu_dn_tag ); ?>>
					<?php if ( '' !== $arnsmesu_dn_part['note'] ) : ?>
						<p class="arnsmesu-dn-part-note"><?php echo esc_html( $arnsmesu_dn_part['note'] ); ?></p>
					<?php endif; ?>
				</header>
				<?php if ( array() !== $arnsmesu_dn_part['items'] ) : ?>
					<ul class="arnsmesu-dn-items"<?php echo $arnsmesu_dn_is_menu ? ' data-arnsmesu-dn-section' : ''; ?><?php echo $arnsmesu_dn_is_menu && ! $arnsmesu_dn_part_vis ? ' hidden' : ''; ?>>
						<?php
						foreach ( $arnsmesu_dn_part['items'] as $arnsmesu_dn_item ) {
							$arnsmesu_dn_items[ $arnsmesu_dn_item['id'] ] = $arnsmesu_dn_item;
							ARNSMESU_Dining_Front::print_template(
								'item',
								array(
									'uid'    => $arnsmesu_dn_uid,
									'item'   => $arnsmesu_dn_item,
									'tag'    => $arnsmesu_dn_tags['item'],
									'hidden' => ! isset( $arnsmesu_dining['shown'][ $arnsmesu_dn_item['id'] ] ),
								)
							);
						}
						?>
					</ul>
				<?php endif; ?>
				<?php if ( ! $arnsmesu_dn_is_menu ) : ?>
					</section>
				<?php endif; ?>
			<?php endforeach; ?>
		</section>
	<?php endforeach; ?>

	<p class="arnsmesu-dn-no-match"<?php echo $arnsmesu_dn_visible > 0 ? ' hidden' : ''; ?>><?php esc_html_e( 'No dishes match your filters.', 'arn-smart-site-utilities-for-elementor' ); ?></p>

	<?php if ( '' !== trim( $arnsmesu_dining['notice'] ) ) : ?>
		<p class="arnsmesu-dn-allergen-notice"><?php echo esc_html( $arnsmesu_dining['notice'] ); ?></p>
	<?php endif; ?>

	<?php
	$arnsmesu_dn_orderable = array_filter(
		$arnsmesu_dn_items,
		static function ( $item ) {
			return $item['orderable'];
		}
	);
	if ( array() !== $arnsmesu_dn_orderable ) :
		?>
		<dialog class="arnsmesu-dn-dialog" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $arnsmesu_dn_uid . '-dialog-title' ); ?>" data-arnsmesu-dn-dialog>
			<form class="arnsmesu-dn-dialog-form" method="dialog" novalidate>
				<h2 class="arnsmesu-dn-dialog-title" id="<?php echo esc_attr( $arnsmesu_dn_uid . '-dialog-title' ); ?>"></h2>
				<div class="arnsmesu-dn-dialog-body" data-arnsmesu-dn-body></div>
				<p class="arnsmesu-dn-dialog-error" role="alert" data-arnsmesu-dn-error></p>
				<p class="arnsmesu-dn-total"><?php esc_html_e( 'Total', 'arn-smart-site-utilities-for-elementor' ); ?> <output data-arnsmesu-dn-total></output></p>
				<div class="arnsmesu-dn-dialog-actions">
					<button type="button" class="arnsmesu-dn-button arnsmesu-dn-button--secondary" data-arnsmesu-dn-close><?php esc_html_e( 'Cancel', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<button type="submit" class="arnsmesu-dn-button" value="add"><?php esc_html_e( 'Add to cart', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</div>
			</form>
		</dialog>
		<?php
		foreach ( $arnsmesu_dn_orderable as $arnsmesu_dn_item ) :
			?>
			<template id="<?php echo esc_attr( $arnsmesu_dn_uid . '-tpl-' . $arnsmesu_dn_item['id'] ); ?>" data-title="<?php echo esc_attr( $arnsmesu_dn_item['name'] ); ?>" data-product="<?php echo esc_attr( (string) $arnsmesu_dn_item['id'] ); ?>" data-price="<?php echo esc_attr( (string) $arnsmesu_dn_item['price'] ); ?>">
				<?php
				ARNSMESU_Dining_Front::print_template(
					'options',
					array(
						'groups'     => $arnsmesu_dn_item['groups'],
						'variations' => $arnsmesu_dn_item['variations'],
						'uid'        => $arnsmesu_dn_uid . '-o' . $arnsmesu_dn_item['id'],
						'note'       => $arnsmesu_dining['note'],
						'note_max'   => $arnsmesu_dining['note_max'],
						'quantity'   => true,
					)
				);
				?>
			</template>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
