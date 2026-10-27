<?php
/**
 * Field helpers of the Site Utilities settings screens (VDX-F-019, as VDX-P-119 in
 * Vendix): toggles, radio, text, number, textarea and media fields.
 * ARNSMESU_Admin uses this trait; the views call the helpers as self::toggle() and so on.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ARNSMESU_Admin_Fields {

	private static function toggle( $key, $label, $settings ) {
		?>
		<div class="arnsmesu-field arnsmesu-toggle-field">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?>>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
		</div>
		<?php
	}

	private static function radio_field( $key, $label, $settings, $options, $help = '' ) {
		?>
		<div class="arnsmesu-field arnsmesu-radio-field">
			<span class="arnsmesu-field-label"><?php echo esc_html( $label ); ?></span>
			<?php foreach ( $options as $value => $option_label ) : ?>
				<label class="arnsmesu-radio-option">
					<input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings[ $key ], $value ); ?>>
					<span><?php echo esc_html( $option_label ); ?></span>
				</label>
			<?php endforeach; ?>
			<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
		</div>
		<?php
	}

	private static function text_field( $key, $label, $settings, $help = '' ) {
		$type = false !== strpos( $key, 'email' ) ? 'email' : ( false !== strpos( $key, 'url' ) ? 'url' : 'text' );
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input id="arnsmesu-<?php echo esc_attr( $key ); ?>" type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>">
			<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
		</div>
		<?php
	}

	private static function number_field( $key, $label, $settings, $min, $max ) {
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<input id="arnsmesu-<?php echo esc_attr( $key ); ?>" type="number" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>">
		</div>
		<?php
	}

	private static function textarea_field( $key, $label, $settings, $help = '' ) {
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<textarea id="arnsmesu-<?php echo esc_attr( $key ); ?>" rows="5" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( $settings[ $key ] ); ?></textarea>
			<?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
		</div>
		<?php
	}


	private static function media_field( $key, $label, $settings, $type ) {
		?>
		<div class="arnsmesu-field arnsmesu-media-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="arnsmesu-media-row">
				<input id="arnsmesu-<?php echo esc_attr( $key ); ?>" type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>">
				<button type="button" class="button arnsmesu-media-button" data-target="arnsmesu-<?php echo esc_attr( $key ); ?>" data-type="<?php echo esc_attr( $type ); ?>"><?php esc_html_e( 'Choose Media', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" class="button arnsmesu-media-clear" data-target="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Clear', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</div>
		</div>
		<?php
	}
}
