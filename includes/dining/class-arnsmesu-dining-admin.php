<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): the settings of the module — cleaning
 * arnsmesu_settings['dining'] and the Smart Features → Menu & Orders tab (tab_label();
 * views/panel.php draws views/settings.php through render_panel()).
 *
 * ARNSMESU_Admin::sanitize_settings() calls sanitize( $input, $old ) for the Smart Features
 * section and for a whole-option write (setup wizard): a missing section (null) keeps the
 * saved value; a key missing from the input keeps its saved value, so a writer may send only
 * what it changes. The panel sends a hidden "0" before each checkbox.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Admin {

	/** Panel slug (ARNSMESU_Tool_UI::panel_open(); the tab of the Smart Features screen). */
	const PANEL = 'smart-features-dining';

	/** Longest allergen notice. */
	const NOTICE_MAX = 500;

	/** Longest note limit of a dish. */
	const NOTE_MAX = 500;

	/**
	 * The name of the module's tab under Smart Features (ARNSMESU_Admin::SITE_MODULES).
	 *
	 * @return string
	 */
	public static function tab_label() {
		return __( 'Menu & Orders', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Cleans the submitted settings of the module.
	 *
	 * @param mixed $input Submitted arnsmesu_settings['dining']; null when the form had none.
	 * @param mixed $old   Saved value.
	 * @return array
	 */
	public static function sanitize( $input, $old ) {
		$old = is_array( $old ) ? $old : array();
		if ( null === $input ) {
			return $old;
		}
		$input    = is_array( $input ) ? $input : array();
		$defaults = ARNSMESU_Dining::default_settings();
		$current  = array_merge( $defaults, array_intersect_key( $old, $defaults ) );
		$clean    = array();

		foreach ( array_keys( $defaults ) as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				$clean[ $key ] = $current[ $key ];
				continue;
			}
			$value = $input[ $key ];
			switch ( $key ) {
				case 'allergen_notice':
					$clean[ $key ] = is_scalar( $value ) ? ARNSMESU_Dining::cut( trim( sanitize_textarea_field( (string) $value ) ), self::NOTICE_MAX ) : $current[ $key ];
					break;
				case 'note_max':
					$clean[ $key ] = is_scalar( $value ) && is_numeric( trim( (string) $value ) ) ? max( 1, min( self::NOTE_MAX, (int) $value ) ) : (int) $current[ $key ];
					break;
				case 'menu_page':
					$page_id       = is_scalar( $value ) ? absint( $value ) : 0;
					$clean[ $key ] = $page_id > 0 && 'page' === get_post_type( $page_id ) ? $page_id : 0;
					break;
				case 'hours':
					$clean[ $key ] = ARNSMESU_Dining_Hours::sanitize_hours( $value );
					break;
				case 'closed_dates':
					$clean[ $key ] = ARNSMESU_Dining_Hours::sanitize_closed_dates( $value );
					break;
				case 'prep_minutes':
					$clean[ $key ] = is_scalar( $value ) && is_numeric( trim( (string) $value ) ) ? max( ARNSMESU_Dining_Hours::PREP_MIN, min( ARNSMESU_Dining_Hours::PREP_MAX, (int) $value ) ) : (int) $current[ $key ];
					break;
				case 'days_ahead':
					$clean[ $key ] = is_scalar( $value ) && is_numeric( trim( (string) $value ) ) ? max( 0, min( ARNSMESU_Dining_Hours::DAYS_AHEAD_MAX, (int) $value ) ) : (int) $current[ $key ];
					break;
				case 'min_delivery':
					$clean[ $key ] = ARNSMESU_Dining_Options::clean_price( $value );
					break;
				default:
					// enabled, notes, options, print.
					$clean[ $key ] = is_scalar( $value ) && '' !== (string) $value && '0' !== (string) $value ? 1 : 0;
			}
		}
		return $clean;
	}

	/* Panel -------------------------------------------------------------------------- */

	/**
	 * Smart Features → Menu & Orders (views/panel.php, which the Smart Features screen
	 * requires inside its form): the panel of views/settings.php.
	 *
	 * @return void
	 */
	public static function render_panel() {
		$settings = ARNSMESU_Dining::settings();
		$taken    = ARNSMESU_Pro_Handover::handles( ARNSMESU_Dining::KEY );
		$woo      = ARNSMESU_Dining::woo_active();
		include __DIR__ . '/views/settings.php';
	}

	/**
	 * The form name of a setting.
	 *
	 * @param string $key Key of arnsmesu_settings[dining].
	 * @return string
	 */
	private static function name( $key ) {
		return ARNSMESU_Admin::OPTION_KEY . '[dining][' . $key . ']';
	}

	/**
	 * The element ID of a setting.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function id( $key ) {
		return 'arnsmesu-dn-' . str_replace( '_', '-', $key );
	}

	/**
	 * A checkbox; the hidden "0" before it is sent when it is not ticked.
	 *
	 * @param string $key     Key.
	 * @param mixed  $checked Saved value.
	 * @param string $label   Label.
	 * @return void
	 */
	private static function checkbox( $key, $checked, $label ) {
		?>
		<div class="arnsmesu-field arnsmesu-toggle-field">
			<input type="hidden" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="0">
			<label for="<?php echo esc_attr( self::id( $key ) ); ?>">
				<input type="checkbox" id="<?php echo esc_attr( self::id( $key ) ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="1" <?php checked( ! empty( $checked ) ); ?>>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
		</div>
		<?php
	}
}
