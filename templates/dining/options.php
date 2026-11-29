<?php
/**
 * Menu & Orders: the choices of a dish — in the menu's option window (inside a template the
 * script copies into the window) and in the add-to-cart form of the classic product page.
 *
 * A theme replaces it with arn-smart-site-utilities-for-elementor/dining/options.php.
 * $arnsmesu_dining:
 *   groups     its option groups (ARNSMESU_Dining_Options::groups()), empty when none are offered;
 *   variations  sizes of a variable dish (the window only; each: id, label, price, price_text);
 *   uid         unique ID prefix;
 *   note        whether a note field is shown; note_max its length;
 *   quantity    whether a quantity field is shown (the window; the product page has its own);
 *   marker      product ID of the classic form's hidden field (the product page only).
 *
 * Field names: arnsmesu_dn[<group ID>][] (choice IDs), arnsmesu_dn_note, quantity and
 * variation_id; the window's script reads the same names.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_dn_uid = $arnsmesu_dining['uid'];
?>
<div class="arnsmesu-dn-options" data-arnsmesu-dn-options>
	<?php if ( ! empty( $arnsmesu_dining['marker'] ) ) : ?>
		<input type="hidden" name="<?php echo esc_attr( ARNSMESU_Dining_Cart::FIELD_PRODUCT ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_dining['marker'] ); ?>">
	<?php endif; ?>

	<?php if ( ! empty( $arnsmesu_dining['variations'] ) ) : ?>
		<fieldset class="arnsmesu-dn-group" data-arnsmesu-dn-variations>
			<legend><?php esc_html_e( 'Size', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-dn-required"><?php esc_html_e( '(required)', 'arn-smart-site-utilities-for-elementor' ); ?></span></legend>
			<?php foreach ( $arnsmesu_dining['variations'] as $arnsmesu_dn_index => $arnsmesu_dn_variation ) : ?>
				<label class="arnsmesu-dn-choice">
					<input type="radio" name="variation_id" value="<?php echo esc_attr( (string) $arnsmesu_dn_variation['id'] ); ?>" data-price="<?php echo esc_attr( (string) $arnsmesu_dn_variation['price'] ); ?>" <?php checked( 0, $arnsmesu_dn_index ); ?>>
					<span class="arnsmesu-dn-choice-name"><?php echo esc_html( $arnsmesu_dn_variation['label'] ); ?></span>
					<span class="arnsmesu-dn-choice-price"><?php echo esc_html( $arnsmesu_dn_variation['price_text'] ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php endif; ?>

	<?php
	foreach ( $arnsmesu_dining['groups'] as $arnsmesu_dn_group ) :
		$arnsmesu_dn_rule_id = $arnsmesu_dn_uid . '-' . $arnsmesu_dn_group['id'] . '-rule';
		$arnsmesu_dn_single  = 'single' === $arnsmesu_dn_group['type'];
		$arnsmesu_dn_name    = ARNSMESU_Dining_Cart::FIELD_CHOICES . '[' . $arnsmesu_dn_group['id'] . '][]';
		$arnsmesu_dn_default = false;
		foreach ( $arnsmesu_dn_group['choices'] as $arnsmesu_dn_choice ) {
			$arnsmesu_dn_default = $arnsmesu_dn_default || ( $arnsmesu_dn_choice['default'] && ! $arnsmesu_dn_choice['sold_out'] );
		}
		?>
		<fieldset class="arnsmesu-dn-group" data-arnsmesu-dn-group="<?php echo esc_attr( $arnsmesu_dn_group['id'] ); ?>" data-min="<?php echo esc_attr( (string) $arnsmesu_dn_group['min'] ); ?>" data-max="<?php echo esc_attr( (string) $arnsmesu_dn_group['max'] ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_dn_rule_id ); ?>">
			<legend>
				<?php echo esc_html( $arnsmesu_dn_group['name'] ); ?>
				<?php if ( $arnsmesu_dn_group['min'] > 0 ) : ?>
					<span class="arnsmesu-dn-required"><?php esc_html_e( '(required)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
				<?php endif; ?>
			</legend>
			<p class="arnsmesu-dn-rule" id="<?php echo esc_attr( $arnsmesu_dn_rule_id ); ?>"><?php echo esc_html( ARNSMESU_Dining_Options::rule_text( $arnsmesu_dn_group ) ); ?></p>
			<?php if ( $arnsmesu_dn_single && 0 === $arnsmesu_dn_group['min'] ) : ?>
				<label class="arnsmesu-dn-choice">
					<input type="radio" name="<?php echo esc_attr( $arnsmesu_dn_name ); ?>" value="" data-price="0" <?php checked( ! $arnsmesu_dn_default ); ?>>
					<span class="arnsmesu-dn-choice-name"><?php esc_html_e( 'No, thanks', 'arn-smart-site-utilities-for-elementor' ); ?></span>
				</label>
			<?php endif; ?>
			<?php foreach ( $arnsmesu_dn_group['choices'] as $arnsmesu_dn_choice ) : ?>
				<label class="arnsmesu-dn-choice<?php echo $arnsmesu_dn_choice['sold_out'] ? ' is-sold-out' : ''; ?>">
					<input type="<?php echo $arnsmesu_dn_single ? 'radio' : 'checkbox'; ?>" name="<?php echo esc_attr( $arnsmesu_dn_name ); ?>" value="<?php echo esc_attr( $arnsmesu_dn_choice['id'] ); ?>" data-price="<?php echo esc_attr( $arnsmesu_dn_choice['price'] ); ?>" <?php checked( $arnsmesu_dn_choice['default'] && ! $arnsmesu_dn_choice['sold_out'] ); ?> <?php disabled( $arnsmesu_dn_choice['sold_out'] ); ?>>
					<span class="arnsmesu-dn-choice-name"><?php echo esc_html( $arnsmesu_dn_choice['name'] ); ?></span>
					<?php if ( (float) $arnsmesu_dn_choice['price'] > 0 ) : ?>
						<span class="arnsmesu-dn-choice-price">
							<?php
							/* translators: %s: extra price of a choice, e.g. $1.00. */
							echo esc_html( sprintf( __( '+%s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Dining_Options::plain_price( $arnsmesu_dn_choice['price'] ) ) );
							?>
						</span>
					<?php endif; ?>
					<?php if ( $arnsmesu_dn_choice['sold_out'] ) : ?>
						<span class="arnsmesu-dn-choice-sold-out"><?php esc_html_e( '(sold out)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<?php endif; ?>
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php endforeach; ?>

	<?php if ( ! empty( $arnsmesu_dining['note'] ) ) : ?>
		<p class="arnsmesu-dn-field">
			<label for="<?php echo esc_attr( $arnsmesu_dn_uid . '-note' ); ?>"><?php esc_html_e( 'Note for the kitchen (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<textarea id="<?php echo esc_attr( $arnsmesu_dn_uid . '-note' ); ?>" name="<?php echo esc_attr( ARNSMESU_Dining_Cart::FIELD_NOTE ); ?>" rows="2" maxlength="<?php echo esc_attr( (string) $arnsmesu_dining['note_max'] ); ?>"></textarea>
		</p>
	<?php endif; ?>

	<?php if ( ! empty( $arnsmesu_dining['quantity'] ) ) : ?>
		<p class="arnsmesu-dn-field arnsmesu-dn-quantity">
			<label for="<?php echo esc_attr( $arnsmesu_dn_uid . '-quantity' ); ?>"><?php esc_html_e( 'Quantity', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input type="number" id="<?php echo esc_attr( $arnsmesu_dn_uid . '-quantity' ); ?>" name="quantity" value="1" min="1" max="<?php echo esc_attr( (string) ARNSMESU_Dining_Rest::MAX_QUANTITY ); ?>" step="1" inputmode="numeric">
		</p>
	<?php endif; ?>
</div>
