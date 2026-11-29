<?php
/**
 * Menu & Orders: the "Menu" panel of WooCommerce's product data box, drawn by
 * ARNSMESU_Dining_Product::panel().
 *
 * Variables: $groups (the product's cleaned option groups), $may_contain (allergen
 * term IDs of traces), $allergens (allergen terms by key), $options_on (the options setting).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="arnsmesu_dn_product_data" class="panel woocommerce_options_panel hidden arnsmesu-dn-product">
	<?php wp_nonce_field( self::NONCE, self::NONCE . '_nonce' ); ?>
	<div class="options_group">
		<fieldset class="form-field arnsmesu-dn-may-contain">
			<legend><?php esc_html_e( 'May contain (traces)', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
			<?php if ( array() === $allergens ) : ?>
				<p class="description"><?php esc_html_e( 'No allergens yet.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $allergens as $arnsmesu_dn_term ) : ?>
				<label class="arnsmesu-dn-check">
					<input type="checkbox" name="<?php echo esc_attr( self::FIELD_MAY_CONTAIN ); ?>[]" value="<?php echo esc_attr( (string) $arnsmesu_dn_term->term_id ); ?>" <?php checked( in_array( (int) $arnsmesu_dn_term->term_id, $may_contain, true ) ); ?>>
					<?php echo esc_html( $arnsmesu_dn_term->name ); ?>
				</label>
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'The allergens the dish contains are ticked in the Allergens box, its diets in the Diets box. Its menu and section are chosen in the Menus box.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</fieldset>
	</div>
	<div class="options_group arnsmesu-dn-editor" data-arnsmesu-dn-editor>
		<h3 class="arnsmesu-dn-editor-title"><?php esc_html_e( 'Options and extras', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
		<?php if ( ! $options_on ) : ?>
			<p class="description"><?php esc_html_e( 'Options are turned off under ARN Utilities → Smart Features → Menu & Orders. They are kept, but guests do not see them.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'For example “Size” with one choice, or “Extras” with several. Prices are added to the dish’s price; sizes with their own price are better made as product variations.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<input type="hidden" name="<?php echo esc_attr( self::FIELD_JSON ); ?>" value="<?php echo esc_attr( (string) wp_json_encode( array( 'groups' => $groups ), JSON_UNESCAPED_UNICODE ) ); ?>" data-arnsmesu-dn-json>
		<div class="arnsmesu-dn-groups" data-arnsmesu-dn-groups>
			<?php
			foreach ( $groups as $arnsmesu_dn_group ) {
				self::group_row( $arnsmesu_dn_group, $allergens );
			}
			?>
		</div>
		<p><button type="button" class="button" data-arnsmesu-dn-add-group><?php esc_html_e( 'Add option group', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
		<template data-arnsmesu-dn-group-template><?php self::group_row( null, $allergens ); ?></template>
		<template data-arnsmesu-dn-choice-template><?php self::choice_row( null, $allergens ); ?></template>
	</div>
</div>
