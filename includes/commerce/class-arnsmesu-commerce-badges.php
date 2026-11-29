<?php
/** Basic product labels using real WooCommerce data. @package ARN_Smart_Elementor_Site_Utilities */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Badges {

	public static function init() {
		if ( is_admin() ) {
			add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'fields' ) );
			add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ) );
		}
		add_action( 'woocommerce_before_shop_loop_item_title', array( __CLASS__, 'loop_image' ), 15 );
		add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'gallery_image' ), 21 );
	}

	public static function icons() {
		return array( '' => '', 'star' => '★', 'check' => '✓', 'tag' => '◇', 'heart' => '♥', 'leaf' => '♧' );
	}

	public static function text( $value ) {
		$text = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 120 ) : wp_html_excerpt( $text, 120, '' );
	}

	public static function labels( $id ) {
		$settings = ARNSMESU_Commerce::settings();
		if ( empty( $settings['enabled'] ) || empty( $settings['badges'] ) || ! function_exists( 'wc_get_product' ) ) {
			return array();
		}
		$product = wc_get_product( $id );
		$overrides = get_post_meta( $id, '_arnvx_cx_badges', true );
		if ( ! $product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() || ! $product->is_visible() || post_password_required( $id ) || ( is_array( $overrides ) && ! empty( $overrides['off'] ) ) ) {
			return array();
		}
		$labels = array();
		if ( ! empty( $settings['badge_sale'] ) && $product->is_on_sale() ) {
			$labels[] = array( 'kind' => 'sale', 'text' => __( 'Sale', 'arn-smart-site-utilities-for-elementor' ), 'icon' => '' );
		}
		$created = $product->get_date_created();
		$days = max( 1, min( 365, absint( $settings['badge_new_days'] ) ) );
		if ( ! empty( $settings['badge_new'] ) && $created && $created->getTimestamp() <= time() && $created->getTimestamp() >= time() - $days * DAY_IN_SECONDS ) {
			$labels[] = array( 'kind' => 'new', 'text' => __( 'New', 'arn-smart-site-utilities-for-elementor' ), 'icon' => '' );
		}
		$stock = $product->get_stock_quantity();
		$threshold = max( 1, min( 1000, absint( $settings['badge_stock_limit'] ) ) );
		if ( ! empty( $settings['badge_stock'] ) && $product->managing_stock() && null !== $stock && $stock > 0 && $stock <= $threshold ) {
			$labels[] = array( 'kind' => 'low_stock', 'text' => __( 'Low stock', 'arn-smart-site-utilities-for-elementor' ), 'icon' => '' );
		}
		$custom = get_post_meta( $id, '_arnvx_cx_label', true );
		if ( is_array( $custom ) && ! empty( $custom['text'] ) ) {
			$icon = is_string( $custom['icon'] ?? null ) ? $custom['icon'] : '';
			$labels[] = array( 'kind' => 'custom', 'text' => self::text( $custom['text'] ), 'icon' => isset( self::icons()[ $icon ] ) ? $icon : '' );
		}
		foreach ( ARNSMESU_Commerce_Portfolio::states( $id ) as $key => $state ) {
			$labels[] = array( 'kind' => 'portfolio_' . $key, 'text' => $state['label'], 'icon' => '' );
		}
		return $labels;
	}

	public static function html( $id ) {
		$labels = self::labels( $id );
		if ( ! $labels ) {
			return '';
		}
		wp_enqueue_style( 'arnsmesu-commerce-badges', ARNSMESU_URL . 'assets/css/commerce-badges.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( 'arnsmesu-commerce-badges', ARNSMESU_URL . 'assets/js/commerce-badges.js', array(), ARNSMESU_VERSION, true );
		$icons = self::icons();
		ob_start();
		?>
		<span class="arnsmesu-commerce-badges">
			<?php foreach ( $labels as $label ) : ?>
				<span class="arnsmesu-commerce-badge" data-kind="<?php echo esc_attr( $label['kind'] ); ?>">
					<?php if ( $label['icon'] ) : ?>
						<span aria-hidden="true"><?php echo esc_html( $icons[ $label['icon'] ] ); ?></span>
					<?php endif; ?>
					<?php echo esc_html( $label['text'] ); ?>
				</span>
			<?php endforeach; ?>
		</span>
		<?php
		return ob_get_clean();
	}

	public static function loop_image() {
		self::image_template( 'data-arnsmesu-badge-loop' );
	}

	public static function gallery_image() {
		self::image_template( 'data-arnsmesu-badge-gallery' );
	}

	private static function image_template( $attribute ) {
		global $product;
		if ( $product instanceof WC_Product ) {
			$html = self::html( $product->get_id() );
			if ( $html ) {
				echo '<template ' . esc_attr( $attribute ) . '>' . $html . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html escapes each component.
			}
		}
	}

	public static function fields() {
		global $product_object;
		if ( ! $product_object instanceof WC_Product ) {
			return;
		}
		$id = $product_object->get_id();
		$custom = (array) $product_object->get_meta( '_arnvx_cx_label' );
		$overrides = (array) $product_object->get_meta( '_arnvx_cx_badges' );
		wp_nonce_field( 'arnsmesu_commerce_badges:' . $id, 'arnsmesu_commerce_badges_nonce' );
		woocommerce_wp_checkbox( array( 'id' => 'arnsmesu_commerce_badges_off', 'label' => __( 'Hide product labels', 'arn-smart-site-utilities-for-elementor' ), 'value' => ! empty( $overrides['off'] ) ? 'yes' : 'no' ) );
		woocommerce_wp_text_input( array( 'id' => 'arnsmesu_commerce_badge_text', 'label' => __( 'Product label', 'arn-smart-site-utilities-for-elementor' ), 'value' => $custom['text'] ?? '' ) );
		woocommerce_wp_select( array( 'id' => 'arnsmesu_commerce_badge_icon', 'label' => __( 'Label icon', 'arn-smart-site-utilities-for-elementor' ), 'value' => $custom['icon'] ?? '', 'options' => self::icons() ) );
	}

	public static function save( $id ) {
		$nonce = isset( $_POST['arnsmesu_commerce_badges_nonce'] ) ? wp_unslash( $_POST['arnsmesu_commerce_badges_nonce'] ) : '';
		if ( ! is_string( $nonce ) || ! current_user_can( 'edit_post', $id ) || ! wp_verify_nonce( $nonce, 'arnsmesu_commerce_badges:' . $id ) || 'product' !== get_post_type( $id ) ) {
			return;
		}
		$previous = get_post_meta( $id, '_arnvx_cx_badges', true );
		$previous = is_array( $previous ) ? $previous : array();
		$previous['off'] = ! empty( $_POST['arnsmesu_commerce_badges_off'] );
		update_post_meta( $id, '_arnvx_cx_badges', $previous );
		$icon = isset( $_POST['arnsmesu_commerce_badge_icon'] ) && is_string( $_POST['arnsmesu_commerce_badge_icon'] ) ? sanitize_key( wp_unslash( $_POST['arnsmesu_commerce_badge_icon'] ) ) : '';
		update_post_meta( $id, '_arnvx_cx_label', array(
			'text' => self::text( isset( $_POST['arnsmesu_commerce_badge_text'] ) ? wp_unslash( $_POST['arnsmesu_commerce_badge_text'] ) : '' ),
			'icon' => isset( self::icons()[ $icon ] ) ? $icon : '',
		) );
	}
}
