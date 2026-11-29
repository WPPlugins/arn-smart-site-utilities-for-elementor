<?php
/**
 * Forms (4.0.0): what ARN Smart Vendix stores encrypted, which this plugin can
 * neither encrypt nor open: the encrypted values Vendix may have left in the
 * entries table this plugin shares with it, and the forms whose fields Vendix
 * marked "Store encrypted".
 *
 * Vendix 4.0.0 can store a form field encrypted ("Store encrypted" on its ARN
 * Form). Such a stored field record carries 'sensitive' => true and its value is
 * sealed: "avf1:" followed by base64 (AES-256-GCM, a key that only Vendix has).
 * This plugin never encrypts and cannot open such a value. When the site runs
 * this plugin's forms again (Vendix is gone or stopped), the value is never
 * shown, e-mailed, exported or searched in its raw form: every reader gets
 * placeholder() in its place.
 *
 * - ARNSMESU_Forms_Entries::decode() (every entry the screens and the personal
 *   data tools read) replaces each sealed value with placeholder() and keeps the
 *   marker, so the raw value never leaves the entries layer;
 * - the entries list leaves such fields out of the sender's name and the message
 *   line and shows badge(); the entry screen shows placeholder() with badge();
 * - the notification e-mail writes placeholder() for such a field;
 * - the personal data export gives placeholder() as the field's value.
 *
 * A field counts as sealed only when its record carries the marker: Vendix
 * always writes it with a sealed value, and a visitor's own text that merely
 * starts with "avf1:" (stored as it is by this plugin) stays readable.
 *
 * A form with fields Vendix marked "Store encrypted" (the row's "sensitive",
 * ARNSMESU_Forms_Definition::sensitive_labels()) takes no message here, so such
 * a value is never stored or e-mailed in plain text:
 *
 * - ARNSMESU_Forms_Submit refuses the message before anything is checked,
 *   stored or sent, with the answer Vendix gives to a message it cannot
 *   encrypt, and note_refused() keeps the form in ARNSMESU_Forms::REFUSED_OPTION;
 * - refused_notice() tells the users who can edit the form's page why and how
 *   to fix it, until the form has no such field any more or is gone;
 * - the Elementor editor says the same inside the widget (ARNSMESU_Forms_Widget).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Sealed {

	/** At most this many refused forms are noted (note_refused()). */
	const REFUSED_MAX = 5;

	/**
	 * Whether a stored field is sealed: its record carries the marker. The value
	 * alone never decides (see the file comment).
	 *
	 * @param mixed $field Stored field.
	 * @return bool
	 */
	public static function is_sealed( $field ) {
		return is_array( $field ) && ! empty( $field['sensitive'] );
	}

	/**
	 * The fields of an entry with every sealed value replaced by placeholder(); a
	 * sealed field keeps the marker as 'sensitive' => true, so the readers still
	 * know it.
	 *
	 * @param array $fields Stored fields.
	 * @return array
	 */
	public static function mask( array $fields ) {
		foreach ( $fields as $index => $field ) {
			if ( ! self::is_sealed( $field ) ) {
				continue;
			}
			$fields[ $index ]['value']     = self::placeholder();
			$fields[ $index ]['sensitive'] = true;
		}
		return $fields;
	}

	/**
	 * Whether an entry has sealed fields.
	 *
	 * @param array $fields Stored fields.
	 * @return bool
	 */
	public static function has_sealed( array $fields ) {
		foreach ( $fields as $field ) {
			if ( self::is_sealed( $field ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What the screens, the e-mails and the personal data export show instead of
	 * a sealed value.
	 *
	 * @return string
	 */
	public static function placeholder() {
		return __( 'Encrypted (cannot be shown here)', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The badge of an entry or a field with a sealed value (entries list and entry screen).
	 *
	 * @return string HTML.
	 */
	public static function badge() {
		return '<span class="arnsmesu-forms-pill">' . esc_html__( 'Encrypted', 'arn-smart-site-utilities-for-elementor' ) . '</span>';
	}

	/* Forms with fields marked "Store encrypted" ------------------------------ */

	/**
	 * Notes a form that refused a message for its encrypted fields
	 * (ARNSMESU_Forms_Submit): its key and the time of its first refusal. The
	 * option is written only for a form that is not noted yet, while fewer than
	 * REFUSED_MAX are: more refused messages write nothing.
	 *
	 * @param array $form Form (ARNSMESU_Forms_Definition::find()).
	 * @return void
	 */
	public static function note_refused( array $form ) {
		$refused = self::refused();
		if ( isset( $refused[ $form['key'] ] ) || count( $refused ) >= self::REFUSED_MAX ) {
			return;
		}
		$refused[ $form['key'] ] = time();
		// Autoloaded: refused_notice() learns from the autoloaded options, without a query, whether any form is noted.
		update_option( ARNSMESU_Forms::REFUSED_OPTION, $refused, true );
	}

	/**
	 * admin_notices: for each noted form, a notice to the users who can edit
	 * its page. The form is read again first: one that has no encrypted field
	 * any more, or is gone (its page deleted or no longer published), is
	 * dropped from the note, and only then is the option written.
	 *
	 * @return void
	 */
	public static function refused_notice() {
		$options = wp_load_alloptions();
		if ( ! isset( $options[ ARNSMESU_Forms::REFUSED_OPTION ] ) ) {
			return;
		}
		$refused = self::refused();
		$kept    = array();
		foreach ( $refused as $key => $time ) {
			$form   = ARNSMESU_Forms_Definition::find( (string) $key );
			$labels = $form ? ARNSMESU_Forms_Definition::sensitive_labels( $form ) : array();
			if ( ! $labels ) {
				continue;
			}
			$kept[ $key ] = $time;
			if ( current_user_can( 'edit_post', $form['post_id'] ) ) {
				self::print_refused( $form['post_id'], $labels );
			}
		}
		if ( ! $kept ) {
			delete_option( ARNSMESU_Forms::REFUSED_OPTION );
		} elseif ( count( $kept ) !== count( $refused ) ) {
			update_option( ARNSMESU_Forms::REFUSED_OPTION, $kept, true );
		}
	}

	/**
	 * How to make a refused form take messages again (refused_notice() and the
	 * note of ARNSMESU_Forms_Widget in the Elementor editor).
	 *
	 * @return string
	 */
	public static function refused_fix() {
		return __( 'To fix it, turn the plugin that encrypts these fields back on, or delete the fields in Elementor and add them again: this plugin\'s form has no "Store encrypted" switch, so a field added again is a normal field.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The noted forms: form key => time of the first refused message.
	 *
	 * @return array<string,int>
	 */
	private static function refused() {
		$refused = get_option( ARNSMESU_Forms::REFUSED_OPTION, array() );
		return is_array( $refused ) ? $refused : array();
	}

	/**
	 * One notice of refused_notice(): the page with a link to it in Elementor,
	 * the encrypted fields and the fix.
	 *
	 * @param int      $post_id Post that holds the form.
	 * @param string[] $labels  Labels of its encrypted fields.
	 * @return void
	 */
	private static function print_refused( $post_id, array $labels ) {
		$title = get_the_title( $post_id );
		$link  = add_query_arg(
			array(
				'post'   => $post_id,
				'action' => 'elementor',
			),
			admin_url( 'post.php' )
		);
		$page  = '<a href="' . esc_url( $link ) . '">' . esc_html( '' !== $title ? $title : '#' . $post_id ) . '</a>';
		$text  = sprintf(
			/* translators: 1: Page title, linked to the page in Elementor. 2: Field labels, separated by commas. */
			esc_html__( 'The form on %1$s does not accept messages: it has fields marked "Store encrypted" (%2$s), and this plugin cannot encrypt.', 'arn-smart-site-utilities-for-elementor' ),
			$page,
			esc_html( implode( ', ', $labels ) )
		);
		echo '<div class="notice notice-error"><p>' . $text . ' ' . esc_html( self::refused_fix() ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $text is built from escaped parts above.
	}
}
