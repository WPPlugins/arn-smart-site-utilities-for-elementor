<?php
/**
 * Social Sharing Preview: a live card under the social title, description and
 * image fields of the Site Utilities SEO box, and a Media Library button for the image.
 *
 * The card shows what a link to the page looks like when shared, using the same
 * fallbacks the page output uses: the social fields first, then the SEO title and
 * meta description, then the featured image or the default social image.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Social_Preview {

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'arnsmesu-tools', ARNSMESU_URL . 'assets/css/tools.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( 'arnsmesu-social-preview', ARNSMESU_URL . 'assets/js/social-preview.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			'arnsmesu-social-preview',
			'arnsmesuSocial',
			array(
				'frameTitle'  => __( 'Choose the sharing image', 'arn-smart-site-utilities-for-elementor' ),
				'frameButton' => __( 'Use this image', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	/** True when ARN Contix writes the social tags of this page itself. */
	public static function contix_owns( $post_id ) {
		return 'contix' === get_post_meta( $post_id, '_contix_meta_owner', true );
	}

	/** The card and its buttons, printed inside the SEO box right after the social image field. */
	public static function render( $post ) {
		if ( self::contix_owns( $post->ID ) ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'ARN Contix writes the social sharing tags of this page, so the social fields above are not used here.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
			return;
		}
		$s            = ARNSMESU_Admin::get_settings();
		$thumbnail    = (string) get_the_post_thumbnail_url( $post->ID, 'large' );
		$fallback_img = '' !== $thumbnail ? $thumbnail : (string) $s['default_social_image'];
		$title        = (string) get_post_meta( $post->ID, '_arnsmesu_meta_title', true );
		$description  = (string) get_post_meta( $post->ID, '_arnsmesu_meta_description', true );
		?>
		<div class="arnsmesu-social" data-arnsmesu-social
			data-fallback-title="<?php echo esc_attr( '' !== $title ? $title : get_the_title( $post ) ); ?>"
			data-fallback-description="<?php echo esc_attr( '' !== $description ? $description : ARNSMESU_Meta::description( $post->ID, 28 ) ); ?>"
			data-fallback-image="<?php echo esc_url( $fallback_img ); ?>">
			<div class="arnsmesu-social__image" data-arnsmesu-social-image></div>
			<div class="arnsmesu-social__text">
				<p class="arnsmesu-social__site"><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></p>
				<p class="arnsmesu-social__title" data-arnsmesu-social-title></p>
				<p class="arnsmesu-social__description" data-arnsmesu-social-description></p>
			</div>
		</div>
		<div class="arnsmesu-social__actions">
			<button type="button" class="button" data-arnsmesu-social-pick><?php esc_html_e( 'Choose image from Media Library', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			<button type="button" class="button-link" data-arnsmesu-social-clear><?php esc_html_e( 'Use the featured image', 'arn-smart-site-utilities-for-elementor' ); ?></button>
		</div>
		<p class="description"><?php esc_html_e( 'Preview of a shared link. Empty fields fall back to the SEO title, the meta description and the featured image. Facebook, LinkedIn and X may show it a little differently.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
	}
}
