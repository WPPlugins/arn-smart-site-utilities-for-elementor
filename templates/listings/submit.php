<?php
/**
 * Listings: the form that posts or edits a listing. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/submit.php; the field names, the hidden
 * fields and the honeypot are what the handler reads.
 *
 * $arnsmesu_listing:
 *   id        ID of the form block;
 *   type      post type;
 *   post      the listing being edited (WP_Post) or null;
 *   heading   heading of the form;
 *   notice    escaped notice HTML or '';
 *   summary   errors for the summary, each: id (field ID or ''), message (plain text);
 *   groups    fieldsets, each: legend, note (plain text or ''), controls;
 *   photos    the control of the gallery photos or null;
 *   location  null or array( lat, lng (controls), map (escaped map block or ''), help );
 *   closing   controls after the fields (visitor's e-mail, consent, terms);
 *   action    address of the handler;
 *   hidden    name => value of the hidden fields;
 *   honeypot  name of the field people leave empty;
 *   button    text of the send button;
 *   approval  note about approval or '';
 *   fee       note about the listing fee paid at the checkout or '';
 *   has_files whether the form sends files.
 * A control: key, kind (text | number | url | email | tel | date | textarea | select | checks
 * | toggle | file | consent), name, id, label (plain text; HTML with a link for consent),
 * label_text, help, required, value, options (value => label), multiple, attrs (name =>
 * value), current (stored photos: id, image, removed, name), error. Each control is printed
 * by the $arnsmesu_control closure below.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_form = $arnsmesu_listing;

/**
 * Prints one control of the form.
 *
 * @param array $control Control.
 * @return void
 */
$arnsmesu_control = static function ( array $control ) {
	$arnsmesu_help_id  = '' !== $control['help'] ? $control['id'] . '-help' : '';
	$arnsmesu_error_id = '' !== $control['error'] ? $control['id'] . '-error' : '';
	$arnsmesu_describe = trim( $arnsmesu_help_id . ' ' . $arnsmesu_error_id );
	$arnsmesu_attrs    = '';
	foreach ( $control['attrs'] as $arnsmesu_name => $arnsmesu_value ) {
		$arnsmesu_attrs .= ' ' . esc_attr( $arnsmesu_name ) . '="' . esc_attr( (string) $arnsmesu_value ) . '"';
	}
	if ( '' !== $arnsmesu_describe ) {
		$arnsmesu_attrs .= ' aria-describedby="' . esc_attr( $arnsmesu_describe ) . '"';
	}
	if ( '' !== $control['error'] ) {
		$arnsmesu_attrs .= ' aria-invalid="true"';
	}
	if ( $control['required'] && ! in_array( $control['kind'], array( 'checks', 'file' ), true ) ) {
		$arnsmesu_attrs .= ' required aria-required="true"';
	}
	$arnsmesu_required = $control['required'] ? '<span class="arnsmesu-lst-required" aria-hidden="true">*</span>' : '';
	$arnsmesu_classes  = 'arnsmesu-lst-field arnsmesu-lst-field--' . $control['kind'] . ( '' !== $control['error'] ? ' arnsmesu-lst-field--invalid' : '' );
	$arnsmesu_group    = in_array( $control['kind'], array( 'checks', 'file' ), true );
	?>
	<?php if ( $arnsmesu_group ) : ?>
		<fieldset class="<?php echo esc_attr( $arnsmesu_classes ); ?>"<?php echo '' !== $arnsmesu_describe ? ' aria-describedby="' . esc_attr( $arnsmesu_describe ) . '"' : ''; ?>>
			<legend class="arnsmesu-lst-field__label"><?php echo esc_html( $control['label'] ); ?><?php echo $arnsmesu_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></legend>
	<?php elseif ( in_array( $control['kind'], array( 'toggle', 'consent' ), true ) ) : ?>
		<div class="<?php echo esc_attr( $arnsmesu_classes ); ?>">
	<?php else : ?>
		<div class="<?php echo esc_attr( $arnsmesu_classes ); ?>">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $control['id'] ); ?>"><?php echo esc_html( $control['label'] ); ?><?php echo $arnsmesu_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup. ?></label>
	<?php endif; ?>

	<?php if ( 'textarea' === $control['kind'] ) : ?>
		<textarea class="arnsmesu-lst-input" id="<?php echo esc_attr( $control['id'] ); ?>" name="<?php echo esc_attr( $control['name'] ); ?>"<?php echo $arnsmesu_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attributes. ?>><?php echo esc_textarea( (string) $control['value'] ); ?></textarea>
	<?php elseif ( 'select' === $control['kind'] ) : ?>
		<?php $arnsmesu_chosen = array_map( 'strval', (array) $control['value'] ); ?>
		<select class="arnsmesu-lst-select" id="<?php echo esc_attr( $control['id'] ); ?>" name="<?php echo esc_attr( $control['name'] ); ?>"<?php echo $control['multiple'] ? ' multiple' : ''; ?><?php echo $arnsmesu_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attributes. ?>>
			<?php if ( ! $control['multiple'] ) : ?>
				<option value=""><?php esc_html_e( 'Choose…', 'arn-smart-site-utilities-for-elementor' ); ?></option>
			<?php endif; ?>
			<?php foreach ( $control['options'] as $arnsmesu_value => $arnsmesu_label ) : ?>
				<option value="<?php echo esc_attr( (string) $arnsmesu_value ); ?>"<?php echo in_array( (string) $arnsmesu_value, $arnsmesu_chosen, true ) ? ' selected' : ''; ?>><?php echo esc_html( $arnsmesu_label ); ?></option>
			<?php endforeach; ?>
		</select>
	<?php elseif ( 'checks' === $control['kind'] ) : ?>
		<?php $arnsmesu_chosen = array_map( 'strval', (array) $control['value'] ); ?>
		<div class="arnsmesu-lst-checks">
			<?php $arnsmesu_index = 0; ?>
			<?php foreach ( $control['options'] as $arnsmesu_value => $arnsmesu_label ) : ?>
				<label class="arnsmesu-lst-check">
					<input type="checkbox" name="<?php echo esc_attr( $control['name'] ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_value ); ?>"<?php echo 0 === $arnsmesu_index ? ' id="' . esc_attr( $control['id'] ) . '"' : ''; ?><?php echo in_array( (string) $arnsmesu_value, $arnsmesu_chosen, true ) ? ' checked' : ''; ?><?php echo '' !== $control['error'] ? ' aria-invalid="true"' : ''; ?>>
					<span><?php echo esc_html( $arnsmesu_label ); ?></span>
				</label>
				<?php ++$arnsmesu_index; ?>
			<?php endforeach; ?>
		</div>
	<?php elseif ( 'toggle' === $control['kind'] || 'consent' === $control['kind'] ) : ?>
		<label class="arnsmesu-lst-check" for="<?php echo esc_attr( $control['id'] ); ?>">
			<input type="checkbox" id="<?php echo esc_attr( $control['id'] ); ?>" name="<?php echo esc_attr( $control['name'] ); ?>" value="1"<?php echo '1' === (string) $control['value'] ? ' checked' : ''; ?><?php echo $arnsmesu_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attributes. ?>>
			<span>
				<?php
				if ( 'consent' === $control['kind'] ) {
					echo wp_kses( $control['label'], array( 'a' => array( 'href' => true ) ) );
				} else {
					echo esc_html( $control['label'] );
				}
				echo $arnsmesu_required; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup.
				?>
			</span>
		</label>
	<?php elseif ( 'file' === $control['kind'] ) : ?>
		<?php if ( array() !== $control['current'] ) : ?>
			<ul class="arnsmesu-lst-photos" role="list">
				<?php foreach ( $control['current'] as $arnsmesu_photo ) : ?>
					<li class="arnsmesu-lst-photos__item">
						<?php echo $arnsmesu_photo['image']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image(). ?>
						<label class="arnsmesu-lst-check">
							<input type="checkbox" name="<?php echo esc_attr( $arnsmesu_photo['name'] ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_photo['id'] ); ?>"<?php echo $arnsmesu_photo['removed'] ? ' checked' : ''; ?>>
							<span><?php esc_html_e( 'Remove', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<label class="arnsmesu-lst-sr" for="<?php echo esc_attr( $control['id'] ); ?>">
			<?php echo esc_html( $control['multiple'] ? __( 'Add photos', 'arn-smart-site-utilities-for-elementor' ) : __( 'Choose a photo', 'arn-smart-site-utilities-for-elementor' ) ); ?>
		</label>
		<input class="arnsmesu-lst-file" type="file" id="<?php echo esc_attr( $control['id'] ); ?>" name="<?php echo esc_attr( $control['name'] ); ?>"<?php echo $control['multiple'] ? ' multiple' : ''; ?><?php echo $arnsmesu_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attributes. ?>>
	<?php else : ?>
		<input class="arnsmesu-lst-input" type="<?php echo esc_attr( $control['kind'] ); ?>" id="<?php echo esc_attr( $control['id'] ); ?>" name="<?php echo esc_attr( $control['name'] ); ?>" value="<?php echo esc_attr( (string) $control['value'] ); ?>"<?php echo $arnsmesu_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attributes. ?>>
	<?php endif; ?>

	<?php if ( '' !== $control['help'] ) : ?>
		<p class="arnsmesu-lst-field__help" id="<?php echo esc_attr( $arnsmesu_help_id ); ?>"><?php echo esc_html( $control['help'] ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $control['error'] ) : ?>
		<p class="arnsmesu-lst-field__error" id="<?php echo esc_attr( $arnsmesu_error_id ); ?>"><?php echo esc_html( $control['error'] ); ?></p>
	<?php endif; ?>
	<?php echo $arnsmesu_group ? '</fieldset>' : '</div>'; ?>
	<?php
};
?>
<div class="arnsmesu-lst arnsmesu-lst-owner arnsmesu-lst-submit" id="<?php echo esc_attr( $arnsmesu_form['id'] ); ?>">
	<h2 class="arnsmesu-lst-owner__title"><?php echo esc_html( $arnsmesu_form['heading'] ); ?></h2>
	<?php echo $arnsmesu_form['notice']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped notice. ?>

	<?php if ( array() !== $arnsmesu_form['summary'] ) : ?>
		<div class="arnsmesu-lst-errors" role="alert" tabindex="-1" data-arnsmesu-errors aria-labelledby="<?php echo esc_attr( $arnsmesu_form['id'] . '-errors' ); ?>">
			<h3 class="arnsmesu-lst-errors__title" id="<?php echo esc_attr( $arnsmesu_form['id'] . '-errors' ); ?>"><?php esc_html_e( 'Please correct these fields:', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
			<ul class="arnsmesu-lst-errors__list">
				<?php foreach ( $arnsmesu_form['summary'] as $arnsmesu_item ) : ?>
					<li>
						<?php if ( '' !== $arnsmesu_item['id'] ) : ?>
							<a href="#<?php echo esc_attr( $arnsmesu_item['id'] ); ?>"><?php echo esc_html( $arnsmesu_item['message'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $arnsmesu_item['message'] ); ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $arnsmesu_form['approval'] ) : ?>
		<p class="arnsmesu-lst-owner__note"><?php echo esc_html( $arnsmesu_form['approval'] ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $arnsmesu_form['fee'] ) : ?>
		<p class="arnsmesu-lst-owner__note"><?php echo esc_html( $arnsmesu_form['fee'] ); ?></p>
	<?php endif; ?>
	<p class="arnsmesu-lst-owner__note"><?php esc_html_e( 'Fields marked * are required.', 'arn-smart-site-utilities-for-elementor' ); ?></p>

	<form class="arnsmesu-lst-form" method="post" action="<?php echo esc_url( $arnsmesu_form['action'] ); ?>"<?php echo $arnsmesu_form['has_files'] ? ' enctype="multipart/form-data"' : ''; ?> novalidate>
		<?php foreach ( $arnsmesu_form['hidden'] as $arnsmesu_name => $arnsmesu_value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $arnsmesu_name ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_value ); ?>">
		<?php endforeach; ?>
		<div class="arnsmesu-lst-hp" aria-hidden="true">
			<label for="<?php echo esc_attr( $arnsmesu_form['id'] . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $arnsmesu_form['id'] . '-hp' ); ?>" name="<?php echo esc_attr( $arnsmesu_form['honeypot'] ); ?>" value="" tabindex="-1" autocomplete="off">
		</div>

		<?php foreach ( $arnsmesu_form['groups'] as $arnsmesu_group_data ) : ?>
			<fieldset class="arnsmesu-lst-form__group">
				<legend class="arnsmesu-lst-form__legend"><?php echo esc_html( $arnsmesu_group_data['legend'] ); ?></legend>
				<?php if ( '' !== $arnsmesu_group_data['note'] ) : ?>
					<p class="arnsmesu-lst-field__help"><?php echo esc_html( $arnsmesu_group_data['note'] ); ?></p>
				<?php endif; ?>
				<div class="arnsmesu-lst-form__fields">
					<?php
					foreach ( $arnsmesu_group_data['controls'] as $arnsmesu_one ) {
						$arnsmesu_control( $arnsmesu_one );
					}
					?>
				</div>
			</fieldset>
		<?php endforeach; ?>

		<?php if ( null !== $arnsmesu_form['photos'] ) : ?>
			<div class="arnsmesu-lst-form__group arnsmesu-lst-form__group--photos">
				<?php $arnsmesu_control( $arnsmesu_form['photos'] ); ?>
			</div>
		<?php endif; ?>

		<?php if ( null !== $arnsmesu_form['location'] ) : ?>
			<fieldset class="arnsmesu-lst-form__group arnsmesu-lst-location">
				<legend class="arnsmesu-lst-form__legend"><?php esc_html_e( 'Location', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<p class="arnsmesu-lst-field__help"><?php echo esc_html( $arnsmesu_form['location']['help'] ); ?></p>
				<div class="arnsmesu-lst-form__fields arnsmesu-lst-location__inputs">
					<?php
					$arnsmesu_control( $arnsmesu_form['location']['lat'] );
					$arnsmesu_control( $arnsmesu_form['location']['lng'] );
					?>
				</div>
				<?php if ( '' !== $arnsmesu_form['location']['map'] ) : ?>
					<div class="arnsmesu-lst-location__map">
						<?php echo $arnsmesu_form['location']['map']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped map block. ?>
					</div>
				<?php endif; ?>
			</fieldset>
		<?php endif; ?>

		<div class="arnsmesu-lst-form__group arnsmesu-lst-form__group--closing">
			<?php
			foreach ( $arnsmesu_form['closing'] as $arnsmesu_one ) {
				$arnsmesu_control( $arnsmesu_one );
			}
			?>
		</div>

		<p class="arnsmesu-lst-form__actions">
			<button type="submit" class="arnsmesu-lst-button"><?php echo esc_html( $arnsmesu_form['button'] ); ?></button>
		</p>
	</form>
</div>
