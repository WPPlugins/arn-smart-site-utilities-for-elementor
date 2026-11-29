<?php
/** One local product video, with no Pro dependency. @package ARN_Smart_Elementor_Site_Utilities */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Video {

	// Shared product data survives either edition's removal. Free edits slot zero only.
	const META = '_arnvx_cx_videos';

	public static function init() {
		add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'output' ), 5 );
		if ( is_admin() ) {
			add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'field' ) );
			add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		}
	}

	public static function active() {
		$settings = ARNSMESU_Commerce::settings();
		return ! empty( $settings['enabled'] ) && ! empty( $settings['product_video'] );
	}

	public static function video_id( $value, $editing = false ) {
		$id = is_scalar( $value ) ? absint( $value ) : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'attachment' !== $post->post_type || ! in_array( $post->post_status, array( 'inherit', 'publish' ), true ) || $post->post_password || ! in_array( $post->post_mime_type, array( 'video/mp4', 'video/webm' ), true ) ) {
			return 0;
		}
		// Only local, existing uploads can become public product media.
		$uploads = wp_get_upload_dir();
		$base = realpath( $uploads['basedir'] );
		$path = realpath( get_attached_file( $id, true ) ?: '' );
		if ( ! $base || ! $path || ! is_file( $path ) || 0 !== strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $base ) ) ) ) {
			return 0;
		}
		if ( $post->post_parent ) {
			$parent = get_post( $post->post_parent );
			if ( $parent && ( 'publish' !== $parent->post_status || $parent->post_password ) ) {
				return 0;
			}
		}
		return $editing && ! current_user_can( 'edit_post', $id ) ? 0 : $id;
	}

	public static function html( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! self::active() || ! $product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() || ! $product->is_visible() || post_password_required( $product_id ) ) {
			return '';
		}
		$stored = get_post_meta( $product_id, self::META, true );
		$id = self::video_id( is_array( $stored ) ? ( $stored[0] ?? 0 ) : 0 );
		$url = $id ? wp_get_attachment_url( $id ) : '';
		if ( ! $url ) {
			return '';
		}
		ob_start();
		?>
		<figure class="arnsmesu-commerce-video">
			<video controls playsinline preload="none" style="display:block;width:100%;max-height:70vh" aria-label="<?php echo esc_attr( get_the_title( $id ) ); ?>">
				<source src="<?php echo esc_url( $url ); ?>" type="<?php echo esc_attr( get_post_mime_type( $id ) ); ?>">
				<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Open video', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</video>
			<?php if ( wp_get_attachment_caption( $id ) ) : ?>
				<figcaption><?php echo esc_html( wp_get_attachment_caption( $id ) ); ?></figcaption>
			<?php endif; ?>
		</figure>
		<?php
		return ob_get_clean();
	}

	public static function output() {
		global $product;
		if ( $product instanceof WC_Product ) {
			echo self::html( $product->get_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html escapes each component.
		}
	}

	public static function assets() {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'arnsmesu-commerce-video-admin', ARNSMESU_URL . 'assets/js/commerce-video-admin.js', array( 'media-views' ), ARNSMESU_VERSION, true );
	}

	public static function field() {
		global $product_object;
		if ( ! $product_object instanceof WC_Product || ! self::active() ) {
			return;
		}
		wp_nonce_field( 'arnsmesu_commerce_video:' . $product_object->get_id(), 'arnsmesu_commerce_video_nonce' );
		?>
		<p class="form-field arnsmesu-commerce-video-field">
			<label for="arnsmesu_commerce_video"><?php esc_html_e( 'Product video', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input type="text" id="arnsmesu_commerce_video" name="arnsmesu_commerce_video" value="<?php echo esc_attr( (string) ( ( (array) $product_object->get_meta( self::META ) )[0] ?? 0 ) ); ?>">
			<button type="button" data-arnsmesu-video-picker><?php esc_html_e( 'Choose video', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			<span class="description"><?php esc_html_e( 'One local MP4 or WebM attachment ID. Leave empty to remove the video.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
		</p>
		<?php
	}

	public static function save( $id ) {
		$nonce = isset( $_POST['arnsmesu_commerce_video_nonce'] ) ? wp_unslash( $_POST['arnsmesu_commerce_video_nonce'] ) : '';
		if ( ! self::active() || ! is_string( $nonce ) || ! current_user_can( 'edit_post', $id ) || ! wp_verify_nonce( $nonce, 'arnsmesu_commerce_video:' . $id ) || 'product' !== get_post_type( $id ) || ! isset( $_POST['arnsmesu_commerce_video'] ) ) {
			return;
		}
		$previous = get_post_meta( $id, self::META, true );
		$tail = is_array( $previous ) ? array_slice( $previous, 1, 4 ) : array();
		$first = self::video_id( wp_unslash( $_POST['arnsmesu_commerce_video'] ), true );
		update_post_meta( $id, self::META, array_merge( array( $first ), $tail ) );
	}
}
