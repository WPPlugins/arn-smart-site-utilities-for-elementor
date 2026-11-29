<?php
/**
 * Listings: one filter of the search form. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/search-control.php.
 *
 * $arnsmesu_listing (ARNSMESU_Listings_Frontend::controls()):
 *   mode     select | multi | range | toggle | keyword | dependent;
 *   label    name of the filter;
 *   name     request name (lists add []; ranges add _min and _max);
 *   id       ID of the control;
 *   value    current value: text, list, array( 'min', 'max' ) or null;
 *   options  value => label (select, multi, dependent: the makes);
 *   unit     unit of a range ('' none);
 *   dependent only: child_name, child_id, child_label, child_value, child_options (the models
 *   of the chosen make) and tree (make slug => list of array( model slug, model name )).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_value = $arnsmesu_listing['value'];
$arnsmesu_any   = __( 'Any', 'arn-smart-site-utilities-for-elementor' );

switch ( $arnsmesu_listing['mode'] ) {
	case 'dependent':
		?>
		<div class="arnsmesu-lst-field">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>"><?php echo esc_html( $arnsmesu_listing['label'] ); ?></label>
			<select class="arnsmesu-lst-select" id="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>" name="<?php echo esc_attr( $arnsmesu_listing['name'] ); ?>">
				<option value=""><?php echo esc_html( $arnsmesu_any ); ?></option>
				<?php foreach ( $arnsmesu_listing['options'] as $arnsmesu_option => $arnsmesu_text ) : ?>
					<option value="<?php echo esc_attr( (string) $arnsmesu_option ); ?>"<?php selected( (string) $arnsmesu_value, (string) $arnsmesu_option ); ?>><?php echo esc_html( $arnsmesu_text ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="arnsmesu-lst-field">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_listing['child_id'] ); ?>"><?php echo esc_html( $arnsmesu_listing['child_label'] ); ?></label>
			<select class="arnsmesu-lst-select" id="<?php echo esc_attr( $arnsmesu_listing['child_id'] ); ?>" name="<?php echo esc_attr( $arnsmesu_listing['child_name'] ); ?>" data-arnsmesu-parent="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>" data-arnsmesu-tree="<?php echo esc_attr( (string) wp_json_encode( $arnsmesu_listing['tree'] ) ); ?>"<?php disabled( array() === $arnsmesu_listing['child_options'] ); ?>>
				<option value=""><?php echo esc_html( $arnsmesu_any ); ?></option>
				<?php foreach ( $arnsmesu_listing['child_options'] as $arnsmesu_option => $arnsmesu_text ) : ?>
					<option value="<?php echo esc_attr( (string) $arnsmesu_option ); ?>"<?php selected( (string) $arnsmesu_listing['child_value'], (string) $arnsmesu_option ); ?>><?php echo esc_html( $arnsmesu_text ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
		break;

	case 'select':
		?>
		<div class="arnsmesu-lst-field">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>"><?php echo esc_html( $arnsmesu_listing['label'] ); ?></label>
			<select class="arnsmesu-lst-select" id="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>" name="<?php echo esc_attr( $arnsmesu_listing['name'] ); ?>">
				<option value=""><?php echo esc_html( $arnsmesu_any ); ?></option>
				<?php foreach ( $arnsmesu_listing['options'] as $arnsmesu_option => $arnsmesu_text ) : ?>
					<option value="<?php echo esc_attr( (string) $arnsmesu_option ); ?>"<?php selected( is_scalar( $arnsmesu_value ) ? (string) $arnsmesu_value : '', (string) $arnsmesu_option ); ?>><?php echo esc_html( $arnsmesu_text ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
		break;

	case 'multi':
		$arnsmesu_values = is_array( $arnsmesu_value ) ? $arnsmesu_value : array();
		?>
		<fieldset class="arnsmesu-lst-field arnsmesu-lst-field--multi">
			<legend class="arnsmesu-lst-field__label"><?php echo esc_html( $arnsmesu_listing['label'] ); ?></legend>
			<div class="arnsmesu-lst-checks">
				<?php foreach ( $arnsmesu_listing['options'] as $arnsmesu_option => $arnsmesu_text ) : ?>
					<label class="arnsmesu-lst-check">
						<input type="checkbox" name="<?php echo esc_attr( $arnsmesu_listing['name'] . '[]' ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_option ); ?>"<?php checked( in_array( (string) $arnsmesu_option, $arnsmesu_values, true ) ); ?>>
						<span><?php echo esc_html( $arnsmesu_text ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<?php
		break;

	case 'range':
		$arnsmesu_range = is_array( $arnsmesu_value ) ? $arnsmesu_value : array(
			'min' => '',
			'max' => '',
		);
		$arnsmesu_label = '' !== $arnsmesu_listing['unit']
			/* translators: 1: name of a filter, 2: unit, e.g. USD or sq ft. */
			? sprintf( __( '%1$s (%2$s)', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['label'], $arnsmesu_listing['unit'] )
			: $arnsmesu_listing['label'];
		?>
		<fieldset class="arnsmesu-lst-field arnsmesu-lst-field--range">
			<legend class="arnsmesu-lst-field__label"><?php echo esc_html( $arnsmesu_label ); ?></legend>
			<div class="arnsmesu-lst-range">
				<label class="arnsmesu-lst-range__part" for="<?php echo esc_attr( $arnsmesu_listing['id'] . '-min' ); ?>">
					<span class="arnsmesu-lst-range__label"><?php esc_html_e( 'From', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input class="arnsmesu-lst-input" type="number" step="any" inputmode="decimal" id="<?php echo esc_attr( $arnsmesu_listing['id'] . '-min' ); ?>" name="<?php echo esc_attr( $arnsmesu_listing['name'] . '_min' ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_range['min'] ); ?>">
				</label>
				<label class="arnsmesu-lst-range__part" for="<?php echo esc_attr( $arnsmesu_listing['id'] . '-max' ); ?>">
					<span class="arnsmesu-lst-range__label"><?php esc_html_e( 'To', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input class="arnsmesu-lst-input" type="number" step="any" inputmode="decimal" id="<?php echo esc_attr( $arnsmesu_listing['id'] . '-max' ); ?>" name="<?php echo esc_attr( $arnsmesu_listing['name'] . '_max' ); ?>" value="<?php echo esc_attr( (string) $arnsmesu_range['max'] ); ?>">
				</label>
			</div>
		</fieldset>
		<?php
		break;

	case 'toggle':
		?>
		<div class="arnsmesu-lst-field arnsmesu-lst-field--toggle">
			<label class="arnsmesu-lst-check" for="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>">
				<input type="checkbox" id="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>" name="<?php echo esc_attr( $arnsmesu_listing['name'] ); ?>" value="1"<?php checked( '1', is_scalar( $arnsmesu_value ) ? (string) $arnsmesu_value : '' ); ?>>
				<span><?php echo esc_html( $arnsmesu_listing['label'] ); ?></span>
			</label>
		</div>
		<?php
		break;

	default:
		?>
		<div class="arnsmesu-lst-field">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>"><?php echo esc_html( $arnsmesu_listing['label'] ); ?></label>
			<input class="arnsmesu-lst-input" type="text" id="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>" name="<?php echo esc_attr( $arnsmesu_listing['name'] ); ?>" value="<?php echo esc_attr( is_scalar( $arnsmesu_value ) ? (string) $arnsmesu_value : '' ); ?>" maxlength="100">
		</div>
		<?php
}
