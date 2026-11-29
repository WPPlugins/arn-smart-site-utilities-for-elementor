<?php
/**
 * Donations: the "Campaign details" box of the campaign edit screen (bilet-e/ONERI.md K21).
 *
 * The goal, the end (local time) with the time zone, up to six suggested amounts, whether donors
 * may type an amount, the least, most and preselected amount, the thank-you text. There is no
 * field for a starting amount or a donor count: the totals come only from donations. Fields this
 * plugin does not show (set by ARN Smart Vendix) are kept as they are.
 *
 * Saving (nonce, edit_post) writes the fields on the post. A translation keeps its own thank-you
 * text; amounts, goal and end are the original's (ARNSMESU_Donations_Post_Types::campaign()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Editor {

	/** Nonce action and field of the box. */
	const NONCE = 'arnsmesu_don_campaign';

	/**
	 * Hooks of the box (admin, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes_' . ARNSMESU_Donations_Post_Types::POST_TYPE, array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . ARNSMESU_Donations_Post_Types::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * Adds the box.
	 *
	 * @return void
	 */
	public static function add_box() {
		add_meta_box( 'arnsmesu-don-campaign', __( 'Campaign details', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render' ), ARNSMESU_Donations_Post_Types::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * The box.
	 *
	 * @param WP_Post $post Campaign.
	 * @return void
	 */
	public static function render( $post ) {
		$id       = (int) $post->ID;
		$original = ARNSMESU_Donations_Post_Types::original_id( $id );
		$meta     = static function ( $key ) use ( $original ) {
			return get_post_meta( $original, $key, true );
		};
		$amounts  = array_values( array_pad( array_slice( (array) $meta( ARNSMESU_Donations_Post_Types::META_AMOUNTS ), 0, ARNSMESU_Donations_Post_Types::MAX_AMOUNTS ), ARNSMESU_Donations_Post_Types::MAX_AMOUNTS, '' ) );
		$zone     = (string) $meta( ARNSMESU_Donations_Post_Types::META_TIMEZONE );
		$custom   = (string) $meta( ARNSMESU_Donations_Post_Types::META_CUSTOM );
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		?>
		<div class="arnsmesu-don-editor">
			<?php if ( $original !== $id ) : ?>
				<p class="description"><?php esc_html_e( 'This is a translation: the goal, the amounts and the end come from the campaign in the default language. Here you translate the thank-you text.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<fieldset>
					<legend><?php esc_html_e( 'Goal and end', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
					<label><span><?php esc_html_e( 'Goal (empty: no goal)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						<input type="text" inputmode="decimal" name="arnsmesu_don[goal]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Donations_Post_Types::META_GOAL ) ); ?>"></label>
					<label><span><?php esc_html_e( 'Ends (empty: no end)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						<input type="datetime-local" name="arnsmesu_don[end]" value="<?php echo esc_attr( str_replace( ' ', 'T', (string) $meta( ARNSMESU_Donations_Post_Types::META_END ) ) ); ?>"></label>
					<label><span><?php esc_html_e( 'Time zone', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						<select name="arnsmesu_don[timezone]">
							<option value=""><?php esc_html_e( 'The site\'s time zone', 'arn-smart-site-utilities-for-elementor' ); ?></option>
							<?php foreach ( timezone_identifiers_list() as $name ) : ?>
								<option value="<?php echo esc_attr( $name ); ?>" <?php selected( $name, $zone ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select></label>
					<p class="description"><?php esc_html_e( 'When the campaign ends its form closes; the page stays. The progress counts only real donations.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				</fieldset>
				<fieldset>
					<legend><?php esc_html_e( 'Amounts', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
					<div class="arnsmesu-don-amounts">
						<?php foreach ( $amounts as $index => $amount ) : ?>
							<?php /* translators: %d: number of the suggested amount. */ ?>
							<label><span><?php echo esc_html( sprintf( __( 'Suggested amount %d', 'arn-smart-site-utilities-for-elementor' ), $index + 1 ) ); ?></span>
								<input type="text" inputmode="decimal" name="arnsmesu_don[amounts][]" value="<?php echo esc_attr( (string) $amount ); ?>"></label>
						<?php endforeach; ?>
					</div>
					<label class="arnsmesu-don-check"><input type="checkbox" name="arnsmesu_don[custom]" value="1" <?php checked( '' === $custom || '1' === $custom ); ?>> <span><?php esc_html_e( 'Donors may type their own amount', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
					<label><span><?php esc_html_e( 'Least amount (empty: the site setting)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						<input type="text" inputmode="decimal" name="arnsmesu_don[min]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Donations_Post_Types::META_MIN ) ); ?>"></label>
					<label><span><?php esc_html_e( 'Highest amount (empty: no limit)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						<input type="text" inputmode="decimal" name="arnsmesu_don[max]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Donations_Post_Types::META_MAX ) ); ?>"></label>
					<label><span><?php esc_html_e( 'Preselected amount', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						<input type="text" inputmode="decimal" name="arnsmesu_don[default]" value="<?php echo esc_attr( (string) $meta( ARNSMESU_Donations_Post_Types::META_DEFAULT ) ); ?>"></label>
				</fieldset>
			<?php endif; ?>
			<fieldset>
				<legend><?php esc_html_e( 'Thank-you text', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
				<label><span class="screen-reader-text"><?php esc_html_e( 'Thank-you text', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<textarea name="arnsmesu_don[thanks]" rows="3" class="large-text"><?php echo esc_textarea( (string) get_post_meta( $id, ARNSMESU_Donations_Post_Types::META_THANKS, true ) ); ?></textarea></label>
				<p class="description"><?php esc_html_e( 'Shown after the payment. Empty uses a short default.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * save_post: writes the box's fields (nonce, edit_post; not on autosaves and revisions).
	 *
	 * @param int     $post_id Campaign.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::NONCE . '_nonce' ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$fields = isset( $_POST['arnsmesu_don'] ) && is_array( $_POST['arnsmesu_don'] ) ? wp_unslash( $_POST['arnsmesu_don'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned by write().
		self::write( (int) $post_id, $fields );
	}

	/**
	 * Writes a campaign's fields (the box, tests, the demo installer).
	 *
	 * @param int   $post_id Campaign.
	 * @param array $fields  goal, end, timezone, amounts (list), custom, min, max, default, thanks.
	 * @return void
	 */
	public static function write( $post_id, array $fields ) {
		$post_id = (int) $post_id;
		update_post_meta( $post_id, ARNSMESU_Donations_Post_Types::META_THANKS, isset( $fields['thanks'] ) && is_scalar( $fields['thanks'] ) ? substr( sanitize_textarea_field( (string) $fields['thanks'] ), 0, 2000 ) : '' );
		if ( ARNSMESU_Donations_Post_Types::original_id( $post_id ) !== $post_id ) {
			ARNSMESU_Donations_Post_Types::forget();
			return;
		}
		$amounts = array();
		foreach ( isset( $fields['amounts'] ) ? (array) $fields['amounts'] : array() as $amount ) {
			$value = self::money( $amount );
			if ( $value > 0 && ! in_array( $value, $amounts, true ) && count( $amounts ) < ARNSMESU_Donations_Post_Types::MAX_AMOUNTS ) {
				$amounts[] = $value;
			}
		}
		sort( $amounts );
		$zone = isset( $fields['timezone'] ) && is_string( $fields['timezone'] ) && in_array( $fields['timezone'], timezone_identifiers_list(), true ) ? $fields['timezone'] : '';
		$end  = isset( $fields['end'] ) && is_string( $fields['end'] ) ? str_replace( 'T', ' ', trim( $fields['end'] ) ) : '';
		$end  = '' !== $end && DateTimeImmutable::createFromFormat( 'Y-m-d H:i', substr( $end, 0, 16 ) ) ? substr( $end, 0, 16 ) : '';

		update_post_meta( $post_id, ARNSMESU_Donations_Post_Types::META_GOAL, self::stored( isset( $fields['goal'] ) ? $fields['goal'] : '' ) );
		update_post_meta( $post_id, ARNSMESU_Donations_Post_Types::META_END, $end );
		update_post_meta( $post_id, ARNSMESU_Donations_Post_Types::META_TIMEZONE, $zone );
		update_post_meta( $post_id, ARNSMESU_Donations_Post_Types::META_AMOUNTS, $amounts );
		update_post_meta( $post_id, ARNSMESU_Donations_Post_Types::META_CUSTOM, empty( $fields['custom'] ) ? '0' : '1' );
		update_post_meta( $post_id, ARNSMESU_Donations_Post_Types::META_MIN, self::stored( isset( $fields['min'] ) ? $fields['min'] : '' ) );
		update_post_meta( $post_id, ARNSMESU_Donations_Post_Types::META_MAX, self::stored( isset( $fields['max'] ) ? $fields['max'] : '' ) );
		update_post_meta( $post_id, ARNSMESU_Donations_Post_Types::META_DEFAULT, self::stored( isset( $fields['default'] ) ? $fields['default'] : '' ) );
		ARNSMESU_Donations_Post_Types::forget();
	}

	/**
	 * An amount field as a number with the store's decimals (0 for empty or wrong).
	 *
	 * @param mixed $raw Given amount.
	 * @return float
	 */
	private static function money( $raw ) {
		$raw = is_scalar( $raw ) ? str_replace( ',', '.', trim( (string) $raw ) ) : '';
		return '' !== $raw && is_numeric( $raw ) ? max( 0.0, round( (float) $raw, ARNSMESU_Donations::decimals() ) ) : 0.0;
	}

	/**
	 * An amount field as it is kept: the number as text, '' for none.
	 *
	 * @param mixed $raw Given amount.
	 * @return string
	 */
	private static function stored( $raw ) {
		$value = self::money( $raw );
		return $value > 0 ? (string) $value : '';
	}
}
