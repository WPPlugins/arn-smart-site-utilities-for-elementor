<?php
/**
 * Small form helpers shared by the Smart Features tool panels (Admin Notes,
 * Draft Preview Links, Search & Replace).
 *
 * Every tool keeps its settings as one array inside the Site Utilities settings
 * option, so a panel field is always named arnsmesu_settings[<tool>][<field>].
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Tool_UI {

	/** Settings of one tool: saved values over the tool defaults. */
	public static function settings( $tool, $defaults ) {
		$all   = ARNSMESU_Admin::get_settings();
		$saved = isset( $all[ $tool ] ) && is_array( $all[ $tool ] ) ? $all[ $tool ] : array();
		return wp_parse_args( $saved, $defaults );
	}

	public static function name( $tool, $field ) {
		return ARNSMESU_Admin::OPTION_KEY . '[' . $tool . '][' . $field . ']';
	}

	/** Checkbox value from a raw submitted array. */
	public static function flag( $raw, $field ) {
		return empty( $raw[ $field ] ) ? 0 : 1;
	}

	/**
	 * Opens a Smart Features settings panel. The tab that shows the panel is
	 * declared in ARNSMESU_Admin::render_section_tabs() with the same slug.
	 */
	public static function panel_open( $slug, $title, $description ) {
		?>
		<section id="<?php echo esc_attr( 'arnsmesu-panel-' . $slug ); ?>" role="tabpanel" aria-labelledby="<?php echo esc_attr( 'arnsmesu-section-tab-' . $slug ); ?>" class="arnsmesu-panel" hidden>
			<h2><?php echo esc_html( $title ); ?></h2>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php
	}

	public static function panel_close() {
		echo '</section>';
	}

	public static function toggle( $tool, $field, $label, $values ) {
		?>
		<div class="arnsmesu-field arnsmesu-toggle-field">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( self::name( $tool, $field ) ); ?>" value="1" <?php checked( ! empty( $values[ $field ] ) ); ?>>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
		</div>
		<?php
	}

	public static function select( $tool, $field, $label, $values, $options ) {
		?>
		<div class="arnsmesu-field">
			<label><strong><?php echo esc_html( $label ); ?></strong>
				<select name="<?php echo esc_attr( self::name( $tool, $field ) ); ?>">
					<?php foreach ( $options as $value => $text ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $values[ $field ], (string) $value ); ?>><?php echo esc_html( $text ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
		<?php
	}

	/**
	 * Content types a tool may run on: public and searchable, like posts, pages and
	 * products. Media files and the internals of Elementor (templates, floating
	 * buttons) are public too, so they are left out by name.
	 */
	private static function content_types() {
		$types = get_post_types(
			array(
				'public'              => true,
				'exclude_from_search' => false,
			),
			'objects'
		);
		return array_diff_key( $types, array_flip( array( 'attachment', 'elementor_library', 'e-floating-buttons' ) ) );
	}

	/** Checkbox list of the content types the tool may run on. */
	public static function post_type_checks( $tool, $field, $label, $values ) {
		$types = self::content_types();
		?>
		<div class="arnsmesu-field">
			<label><strong><?php echo esc_html( $label ); ?></strong></label>
			<div class="arnsmesu-check-grid">
				<?php foreach ( $types as $type => $object ) : ?>
					<label><input type="checkbox" name="<?php echo esc_attr( self::name( $tool, $field ) ); ?>[]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, (array) $values[ $field ], true ) ); ?>> <span><?php echo esc_html( $object->labels->name ); ?> <code><?php echo esc_html( $type ); ?></code></span></label>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/** Submitted post type slugs reduced to existing public types. */
	public static function clean_post_types( $raw, $field ) {
		$submitted = isset( $raw[ $field ] ) ? array_map( 'sanitize_key', (array) $raw[ $field ] ) : array();
		return array_values( array_intersect( $submitted, array_keys( self::content_types() ) ) );
	}
}
