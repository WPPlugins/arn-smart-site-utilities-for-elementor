<?php
/** Consent-first Places JavaScript content; no review content is stored by WordPress. @package ARN_Smart_Elementor_Site_Utilities */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Google {

	public static function init() {
		add_shortcode( 'arnsmesu_google_rating', array( __CLASS__, 'shortcode' ) );
	}

	public static function public_page( $id ) {
		$ids = ARNSMESU_Multilingual_Ids::ids( array( absint( $id ) ), 'page' );
		$post = $ids[0] ? get_post( $ids[0] ) : null;
		return $post && 'page' === $post->post_type && is_post_publicly_viewable( $post ) && ! $post->post_password ? get_permalink( $post ) : '';
	}

	public static function legal_pages( array $settings ) {
		$terms = absint( $settings['google_terms_page'] ?? 0 ) ?: absint( get_option( 'woocommerce_terms_page_id', 0 ) );
		$privacy = absint( $settings['google_privacy_page'] ?? 0 ) ?: absint( get_option( 'wp_page_for_privacy_policy', 0 ) );
		return array( 'terms' => self::public_page( $terms ), 'privacy' => self::public_page( $privacy ) );
	}

	public static function sanitize( array $raw ) {
		$key = isset( $raw['google_key'] ) && is_string( $raw['google_key'] ) ? trim( $raw['google_key'] ) : '';
		$place = isset( $raw['google_place'] ) && is_string( $raw['google_place'] ) ? trim( $raw['google_place'] ) : '';
		if ( 0 === strpos( $place, 'places/' ) ) {
			$place = substr( $place, 7 );
		}
		$clean = array(
			'google_key' => preg_match( '/^[a-zA-Z0-9_-]{20,200}$/D', $key ) ? $key : '',
			'google_place' => preg_match( '/^[a-zA-Z0-9_-]{10,255}$/D', $place ) ? $place : '',
		);
		foreach ( array( 'google_terms_page', 'google_privacy_page' ) as $field ) {
			$id = isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) ? absint( $raw[ $field ] ) : 0;
			$clean[ $field ] = $id && self::public_page( $id ) ? $id : 0;
		}
		return $clean;
	}

	private static function text_field( $field, $label, array $settings ) {
		$id = 'arnsmesu-commerce-' . sanitize_key( $field );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( 'commerce', $field ) ); ?>" value="<?php echo esc_attr( $settings[ $field ] ); ?>" autocomplete="off">
		</div>
		<?php
	}

	public static function render_fields( array $settings ) {
		$pages = array( 0 => __( 'Use the existing WooCommerce / WordPress page', 'arn-smart-site-utilities-for-elementor' ) );
		foreach ( get_pages( array( 'post_status' => 'publish', 'number' => 200 ) ) as $page ) {
			if ( ! $page->post_password ) {
				$pages[ $page->ID ] = $page->post_title;
			}
		}
		foreach ( array( 'google_terms_page', 'google_privacy_page' ) as $field ) {
			$id = absint( $settings[ $field ] );
			if ( $id && self::public_page( $id ) ) {
				$pages[ $id ] = get_the_title( $id );
			}
		}
		?>
		<div class="arnsmesu-field">
			<h3><?php esc_html_e( 'Google Maps content', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
			<p><?php esc_html_e( 'Use your own Maps JavaScript API / Places API (New) key with website and API restrictions. The browser key is public. Visitors choose whether to connect to Google. No Google content is stored or added to review structured data.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php
			ARNSMESU_Tool_UI::toggle( 'commerce', 'google_enabled', __( 'Enable Google rating', 'arn-smart-site-utilities-for-elementor' ), $settings );
			self::text_field( 'google_key', __( 'Restricted browser API key', 'arn-smart-site-utilities-for-elementor' ), $settings );
			self::text_field( 'google_place', __( 'Google Place ID', 'arn-smart-site-utilities-for-elementor' ), $settings );
			ARNSMESU_Tool_UI::select( 'commerce', 'google_terms_page', __( 'Public Terms page', 'arn-smart-site-utilities-for-elementor' ), $settings, $pages );
			ARNSMESU_Tool_UI::select( 'commerce', 'google_privacy_page', __( 'Public Privacy page', 'arn-smart-site-utilities-for-elementor' ), $settings, $pages );
			?>
			<p><?php esc_html_e( 'Your published Terms and Privacy pages must include the disclosures required by Google. Private or password-protected pages cannot be used.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<p><code>[arnsmesu_google_rating]</code></p>
		</div>
		<?php
	}


	public static function shortcode( $attributes = array() ) {
		$settings = ARNSMESU_Commerce::settings();
		if ( empty( $settings['enabled'] ) || empty( $settings['google_enabled'] ) ) {
			return '';
		}
		$clean = self::sanitize( $settings );
		$legal = self::legal_pages( $settings );
		if ( ! $clean['google_key'] || ! $clean['google_place'] || ! $legal['terms'] || ! $legal['privacy'] ) {
			return current_user_can( 'manage_options' ) ? '<p>' . esc_html__( 'Google content needs a restricted browser key, Place ID, and public Terms and Privacy pages in Store Extensions.', 'arn-smart-site-utilities-for-elementor' ) . '</p>' : '';
		}

		$config = array(
			'key' => $clean['google_key'],
			'place' => $clean['google_place'],
			'locale' => str_replace( '_', '-', get_locale() ),
			'i18n' => array(
				'loading' => __( 'Loading Google content…', 'arn-smart-site-utilities-for-elementor' ),
				'failed' => __( 'Google content could not be loaded. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
				'retry' => __( 'Try again', 'arn-smart-site-utilities-for-elementor' ),
				'no_rating' => __( 'No Google rating is available.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %rating% is the rating and %count% is the review count; keep these named tokens. */
				'rating' => __( '%rating% / 5 · %count% reviews', 'arn-smart-site-utilities-for-elementor' ),
				'source' => __( 'View on Google Maps', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		wp_enqueue_style( 'arnsmesu-commerce-google', ARNSMESU_URL . 'assets/css/commerce-google.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( 'arnsmesu-commerce-google', ARNSMESU_URL . 'assets/js/commerce-google.js', array(), ARNSMESU_VERSION, true );
		ob_start();
		?>
		<section class="arnsmesu-commerce-google" data-google-config="<?php echo esc_attr( wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>">
			<p data-google-prompt><?php esc_html_e( 'Load content from Google Maps? Your browser will connect to Google.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<p class="arnsmesu-commerce-google__legal">
				<a href="<?php echo esc_url( $legal['privacy'] ); ?>"><?php esc_html_e( 'Privacy', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<a href="<?php echo esc_url( $legal['terms'] ); ?>"><?php esc_html_e( 'Terms', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</p>
			<button type="button" data-google-load><?php esc_html_e( 'Load Google rating', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			<p role="status" data-google-state></p>
			<div data-google-result></div>
			<p class="arnsmesu-commerce-google__attribution" data-google-brand hidden>
				<span class="notranslate" translate="no">Google Maps</span>
			</p>
		</section>
		<?php
		return ob_get_clean();
	}
}
