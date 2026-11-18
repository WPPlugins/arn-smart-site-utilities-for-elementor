<?php
/**
 * Site Banner: one image banner with a link, placed with the [arnsmesu_banner]
 * shortcode (a page, a Header & Footer layout, the Shortcode widget of Elementor).
 *
 * One setting, not a list. The fields use the names of an image banner of the
 * ARN Smart Vendix banner module (image_desktop, link, alt, new_tab, rel), so the
 * banner can move over as one image banner. No script, no style sheet, no visit
 * counting; the settings come from the autoloaded plugin option, so a page with the
 * banner runs no extra query beyond the image's own data.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Site_Banner {

	const TOOL      = 'site_banner';
	const SHORTCODE = 'arnsmesu_banner';

	/** Link relations an administrator can add. */
	const RELATIONS = array( 'sponsored', 'nofollow' );

	public static function default_settings() {
		return array(
			'enabled'       => 0,
			'image_desktop' => 0,
			'link'          => '',
			'alt'           => '',
			'new_tab'       => 0,
			'rel'           => array(),
		);
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	/**
	 * Cleans the submitted fields. The image arrives as its address (the media
	 * picker of the screen) and is kept as the attachment ID of an image.
	 *
	 * @param mixed $raw Submitted values.
	 * @return array
	 */
	public static function sanitize_settings( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		// options.php has already unslashed the form; a list where one text belongs is ignored.
		$image = isset( $raw['image'] ) && is_string( $raw['image'] ) ? attachment_url_to_postid( esc_url_raw( $raw['image'] ) ) : 0;
		if ( $image && ! wp_attachment_is_image( $image ) ) {
			$image = 0;
		}
		$link = isset( $raw['link'] ) && is_string( $raw['link'] ) ? esc_url_raw( trim( $raw['link'] ), array( 'http', 'https' ) ) : '';
		$rel  = isset( $raw['rel'] ) ? array_map( 'sanitize_key', (array) $raw['rel'] ) : array();

		return array(
			'enabled'       => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
			'image_desktop' => $image,
			'link'          => $link,
			'alt'           => isset( $raw['alt'] ) && is_string( $raw['alt'] ) ? sanitize_text_field( $raw['alt'] ) : '',
			'new_tab'       => ARNSMESU_Tool_UI::flag( $raw, 'new_tab' ),
			'rel'           => array_values( array_intersect( self::RELATIONS, $rel ) ),
		);
	}

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * The banner, or nothing while it is off or has no image.
	 *
	 * @return string
	 */
	public static function shortcode() {
		$s     = self::settings();
		$image = (int) $s['image_desktop'];
		if ( empty( $s['enabled'] ) || ! $image || ! wp_attachment_is_image( $image ) ) {
			return '';
		}

		$alt = '' !== trim( (string) $s['alt'] ) ? (string) $s['alt'] : (string) get_post_meta( $image, '_wp_attachment_image_alt', true );
		// No loading attribute of its own: WordPress and Elementor's Optimized Image Loading decide it, and
		// Elementor adds a second one to an image that already has it.
		$img = wp_get_attachment_image(
			$image,
			'full',
			false,
			array(
				'class'    => 'arnsmesu-site-banner__image',
				'alt'      => $alt,
				'decoding' => 'async',
			)
		);
		if ( '' === $img ) {
			return '';
		}

		if ( '' === (string) $s['link'] ) {
			return '<div class="arnsmesu-site-banner">' . $img . '</div>';
		}

		$rel = array_values( array_intersect( self::RELATIONS, (array) $s['rel'] ) );
		if ( ! empty( $s['new_tab'] ) ) {
			$rel[] = 'noopener';
		}
		$attributes = ' class="arnsmesu-site-banner" href="' . esc_url( $s['link'] ) . '"';
		if ( ! empty( $s['new_tab'] ) ) {
			$attributes .= ' target="_blank"';
		}
		if ( $rel ) {
			$attributes .= ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"';
		}
		// A link needs a name: with no alternative text it takes the image title, else the address host.
		if ( '' === trim( $alt ) ) {
			$name        = trim( (string) get_the_title( $image ) );
			$name        = '' !== $name ? $name : (string) wp_parse_url( (string) $s['link'], PHP_URL_HOST );
			$attributes .= '' !== $name ? ' aria-label="' . esc_attr( $name ) . '"' : '';
		}
		return '<a' . $attributes . '>' . $img . '</a>';
	}

	/** The Smart Features → Site Banner tab. */
	public static function render_panel() {
		$s     = self::settings();
		$image = (int) $s['image_desktop'];
		$url   = $image ? (string) wp_get_attachment_url( $image ) : '';
		$field = 'arnsmesu-site-banner-image';

		ARNSMESU_Tool_UI::panel_open( 'smart-features-site-banner', __( 'Site Banner', 'arn-smart-site-utilities-for-elementor' ), __( 'One image banner with a link. Place it anywhere with the shortcode: in a page, a Header & Footer layout or the Shortcode widget of Elementor.', 'arn-smart-site-utilities-for-elementor' ) );
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Show the Site Banner', 'arn-smart-site-utilities-for-elementor' ), $s );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Image', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<?php if ( $image ) : ?>
				<div class="arnsmesu-site-banner-preview"><?php echo wp_get_attachment_image( $image, 'medium' ); ?></div>
			<?php endif; ?>
			<div class="arnsmesu-media-row">
				<input id="<?php echo esc_attr( $field ); ?>" type="url" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'image' ) ); ?>" value="<?php echo esc_attr( $url ); ?>">
				<button type="button" class="button arnsmesu-media-button" data-target="<?php echo esc_attr( $field ); ?>" data-type="image"><?php esc_html_e( 'Choose Media', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" class="button arnsmesu-media-clear" data-target="<?php echo esc_attr( $field ); ?>"><?php esc_html_e( 'Clear', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</div>
			<p class="description"><?php esc_html_e( 'An image of the Media Library. It keeps its sizes for phones and tablets.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<div class="arnsmesu-field">
			<label for="arnsmesu-site-banner-link"><?php esc_html_e( 'Link', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input id="arnsmesu-site-banner-link" type="url" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'link' ) ); ?>" value="<?php echo esc_attr( $s['link'] ); ?>">
			<p class="description"><?php esc_html_e( 'Leave empty for an image without a link.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<div class="arnsmesu-field">
			<label for="arnsmesu-site-banner-alt"><?php esc_html_e( 'Alternative text', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input id="arnsmesu-site-banner-alt" type="text" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'alt' ) ); ?>" value="<?php echo esc_attr( $s['alt'] ); ?>">
			<p class="description"><?php esc_html_e( 'Empty: the alternative text of the image in the Media Library. Describe where the link goes; without any alternative text, a linked banner is named after the image title.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<fieldset class="arnsmesu-field">
			<legend><strong><?php esc_html_e( 'Link options', 'arn-smart-site-utilities-for-elementor' ); ?></strong></legend>
			<label><input type="checkbox" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'new_tab' ) ); ?>" value="1" <?php checked( ! empty( $s['new_tab'] ) ); ?>> <?php esc_html_e( 'Open in a new tab', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
			<label><input type="checkbox" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'rel' ) ); ?>[]" value="sponsored" <?php checked( in_array( 'sponsored', (array) $s['rel'], true ) ); ?>> <?php esc_html_e( 'Sponsored link (rel="sponsored") — for ads and paid placements', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
			<label><input type="checkbox" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( self::TOOL, 'rel' ) ); ?>[]" value="nofollow" <?php checked( in_array( 'nofollow', (array) $s['rel'], true ) ); ?>> <?php esc_html_e( 'Do not follow (rel="nofollow")', 'arn-smart-site-utilities-for-elementor' ); ?></label>
		</fieldset>
		<div class="arnsmesu-field arnsmesu-site-banner-shortcode">
			<label for="arnsmesu-site-banner-shortcode"><?php esc_html_e( 'Shortcode', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input id="arnsmesu-site-banner-shortcode" type="text" readonly value="<?php echo esc_attr( '[' . self::SHORTCODE . ']' ); ?>">
			<button type="button" class="button" data-arnsmesu-copy="arnsmesu-site-banner-shortcode"><?php esc_html_e( 'Copy', 'arn-smart-site-utilities-for-elementor' ); ?></button>
		</div>
		<div class="arnsmesu-notice"><p><?php esc_html_e( 'The banner shows nothing while it is switched off or has no image. No script is loaded and no visits are counted.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php
		ARNSMESU_Tool_UI::panel_close();
	}
}
