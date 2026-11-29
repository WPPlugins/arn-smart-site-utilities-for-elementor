<?php
/** Portfolio states belong to a real page/project; linked Woo data remains authoritative. @package ARN_Smart_Elementor_Site_Utilities */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Portfolio {

	const SALE = '_arnvx_cx_sale_state';
	const BUILD = '_arnvx_cx_build_state';
	const PRODUCT = '_arnvx_cx_product';
	const ONE_OFF = '_arnvx_cx_one_off';
	const SHOW = '_arnvx_cx_status_show';

	public static function init() {
		add_shortcode( 'arnsmesu_portfolio_status', array( __CLASS__, 'status_shortcode' ) );
		add_shortcode( 'arnsmesu_portfolio_card', array( __CLASS__, 'card_shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'content' ), 20 );
		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
			add_action( 'save_post', array( __CLASS__, 'save' ), 20, 2 );
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	public static function types() {
		return array( 'page', 'product' );
	}

	private static function public_post( $id ) {
		$post = get_post( $id );
		if ( ! $post || ! in_array( $post->post_type, self::types(), true ) || ! is_post_publicly_viewable( $post ) || post_password_required( $post ) ) {
			return false;
		}
		return 'product' !== $post->post_type || (bool) self::linked_product( $id );
	}

	public static function translated_id( $id, $type ) {
		$ids = ARNSMESU_Multilingual_Ids::ids( array( absint( $id ) ), $type );
		return absint( $ids[0] );
	}

	private static function linked_product( $id ) {
		if ( ! $id || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}
		$product = wc_get_product( $id );
		if ( ! $product || $product->is_type( 'variation' ) || 'publish' !== $product->get_status() || ! $product->is_visible() || post_password_required( $id ) ) {
			return false;
		}
		return $product;
	}

	public static function states( $id ) {
		$settings = ARNSMESU_Commerce::settings();
		if ( empty( $settings['enabled'] ) || empty( $settings['portfolio_status'] ) || ! self::public_post( $id ) ) {
			return array();
		}
		$sale = get_post_meta( $id, self::SALE, true );
		$stored_product = get_post_meta( $id, self::PRODUCT, true );
		$product_id = is_scalar( $stored_product ) ? absint( $stored_product ) : 0;

		if ( 'product' === get_post_type( $id ) ) {
			$product_id = $id;
		}
		if ( $product_id ) {
			$product_id = self::translated_id( $product_id, 'product' );
			$product = self::linked_product( $product_id );
			$sale = '';
			if ( $product && $product->is_in_stock() ) {
				$sale = 'available';
			} elseif ( $product && get_post_meta( $id, self::ONE_OFF, true ) && $product->managing_stock() && null !== $product->get_stock_quantity() && $product->get_stock_quantity() <= 0 && ! $product->backorders_allowed() && $product->get_total_sales() > 0 ) {
				$sale = 'sold';
			}
		}
		$sales = array(
			'available' => __( 'Available', 'arn-smart-site-utilities-for-elementor' ),
			'sold' => __( 'Sold', 'arn-smart-site-utilities-for-elementor' ),
		);
		$builds = array(
			'planned' => __( 'Planned', 'arn-smart-site-utilities-for-elementor' ),
			'in_progress' => __( 'In progress', 'arn-smart-site-utilities-for-elementor' ),
			'completed' => __( 'Completed', 'arn-smart-site-utilities-for-elementor' ),
		);
		$result = array();
		if ( is_string( $sale ) && isset( $sales[ $sale ] ) ) {
			$result['sale'] = array( 'key' => $sale, 'label' => $sales[ $sale ] );
		}
		$build = get_post_meta( $id, self::BUILD, true );
		if ( is_string( $build ) && isset( $builds[ $build ] ) ) {
			$result['build'] = array( 'key' => $build, 'label' => $builds[ $build ] );
		}
		return $result;
	}

	private static function assets() {
		wp_enqueue_style( 'arnsmesu-commerce-portfolio', ARNSMESU_URL . 'assets/css/commerce-portfolio.css', array(), ARNSMESU_VERSION );
	}

	public static function html( $id ) {
		$states = self::states( $id );
		if ( ! $states ) {
			return '';
		}
		self::assets();
		ob_start();
		?>
		<span class="arnsmesu-commerce-status">
			<?php foreach ( $states as $state ) : ?>
				<span class="arnsmesu-commerce-status__item" data-state="<?php echo esc_attr( $state['key'] ); ?>"><?php echo esc_html( $state['label'] ); ?></span>
			<?php endforeach; ?>
		</span>
		<?php
		return ob_get_clean();
	}

	public static function status_shortcode( $attributes ) {
		$attributes = shortcode_atts( array( 'id' => 0 ), is_array( $attributes ) ? $attributes : array() );
		$id = absint( $attributes['id'] ) ?: get_the_ID();
		return self::html( $id );
	}

	/** A card always links to its public source, so changing its state updates every card. */
	public static function card_shortcode( $attributes ) {
		$attributes = shortcode_atts( array( 'id' => 0 ), is_array( $attributes ) ? $attributes : array() );
		$id = absint( $attributes['id'] );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post ) {
			return '';
		}
		$id = self::translated_id( $id, $post->post_type );
		if ( ! self::public_post( $id ) ) {
			return '';
		}
		self::assets();
		ob_start();
		?>
		<article class="arnsmesu-commerce-portfolio-card">
			<a href="<?php echo esc_url( get_permalink( $id ) ); ?>">
				<?php echo get_the_post_thumbnail( $id, 'medium_large' ); ?>
				<h3><?php echo esc_html( get_the_title( $id ) ); ?></h3>
			</a>
			<?php echo self::html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html escapes each state. ?>
			<?php if ( has_excerpt( $id ) ) : ?>
				<p><?php echo esc_html( get_the_excerpt( $id ) ); ?></p>
			<?php endif; ?>
		</article>
		<?php
		return ob_get_clean();
	}

	public static function content( $content ) {
		$id = get_the_ID();
		if ( ! is_singular( self::types() ) || ! in_the_loop() || ! is_main_query() || ! get_post_meta( $id, self::SHOW, true ) || false !== strpos( $content, 'commerce-status' ) ) {
			return $content;
		}
		return self::html( $id ) . $content;
	}

	public static function boxes() {
		foreach ( self::types() as $type ) {
			if ( post_type_exists( $type ) ) {
				add_meta_box( 'arnsmesu-commerce-status', __( 'Portfolio status', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'box' ), $type, 'side' );
			}
		}
	}

	public static function box( $post ) {
		wp_nonce_field( 'arnsmesu_commerce_status:' . $post->ID, 'arnsmesu_commerce_status_nonce' );
		$sale = get_post_meta( $post->ID, self::SALE, true );
		$build = get_post_meta( $post->ID, self::BUILD, true );
		?>
		<p>
			<label for="arnsmesu-commerce-sale"><?php esc_html_e( 'Availability', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<select id="arnsmesu-commerce-sale" name="arnsmesu_commerce_status[sale]">
				<?php foreach ( array( '' => __( 'Unspecified', 'arn-smart-site-utilities-for-elementor' ), 'available' => __( 'Available', 'arn-smart-site-utilities-for-elementor' ), 'sold' => __( 'Sold', 'arn-smart-site-utilities-for-elementor' ) ) as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $sale, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="arnsmesu-commerce-build"><?php esc_html_e( 'Build status', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<select id="arnsmesu-commerce-build" name="arnsmesu_commerce_status[build]">
				<?php foreach ( array( '' => __( 'Unspecified', 'arn-smart-site-utilities-for-elementor' ), 'planned' => __( 'Planned', 'arn-smart-site-utilities-for-elementor' ), 'in_progress' => __( 'In progress', 'arn-smart-site-utilities-for-elementor' ), 'completed' => __( 'Completed', 'arn-smart-site-utilities-for-elementor' ) ) as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $build, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p>
			<label for="arnsmesu-commerce-product"><?php esc_html_e( 'Linked WooCommerce product ID', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input type="number" min="0" id="arnsmesu-commerce-product" name="arnsmesu_commerce_status[product]" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, self::PRODUCT, true ) ); ?>">
		</p>
		<p>
			<label>
				<input type="checkbox" name="arnsmesu_commerce_status[one_off]" value="1" <?php checked( (bool) get_post_meta( $post->ID, self::ONE_OFF, true ) ); ?>>
				<?php esc_html_e( 'One-off work: use final stock and real sales for Sold', 'arn-smart-site-utilities-for-elementor' ); ?>
			</label>
		</p>
		<p>
			<label>
				<input type="checkbox" name="arnsmesu_commerce_status[show]" value="1" <?php checked( (bool) get_post_meta( $post->ID, self::SHOW, true ) ); ?>>
				<?php esc_html_e( 'Show status above this page content', 'arn-smart-site-utilities-for-elementor' ); ?>
			</label>
		</p>
		<p>
			<?php esc_html_e( 'With a linked product, WooCommerce availability wins. No stock, price or order is changed here. Enable Portfolio status in Store Extensions.', 'arn-smart-site-utilities-for-elementor' ); ?>
		</p>
		<p><code>[arnsmesu_portfolio_status id="<?php echo esc_html( (string) $post->ID ); ?>"]</code></p>
		<p><code>[arnsmesu_portfolio_card id="<?php echo esc_html( (string) $post->ID ); ?>"]</code></p>
		<?php
	}

	public static function update( $id, $raw, $nonce ) {
		if ( ! is_array( $raw ) || ! is_string( $nonce ) || ! in_array( get_post_type( $id ), self::types(), true ) || ! current_user_can( 'edit_post', $id ) || ! wp_verify_nonce( $nonce, 'arnsmesu_commerce_status:' . $id ) ) {
			return new WP_Error( 'status_access' );
		}
		$sale = is_string( $raw['sale'] ?? null ) ? $raw['sale'] : '';
		$build = is_string( $raw['build'] ?? null ) ? $raw['build'] : '';
		if ( ! in_array( $sale, array( '', 'available', 'sold' ), true ) || ! in_array( $build, array( '', 'planned', 'in_progress', 'completed' ), true ) ) {
			return new WP_Error( 'status_value' );
		}
		$product_id = isset( $raw['product'] ) && is_scalar( $raw['product'] ) ? absint( $raw['product'] ) : 0;
		if ( 'product' === get_post_type( $id ) && $product_id && $product_id !== (int) $id ) {
			return new WP_Error( 'status_product' );
		}
		if ( $product_id && ( ! self::linked_product( $product_id ) || ! current_user_can( 'edit_post', $product_id ) ) ) {
			return new WP_Error( 'status_product' );
		}
		if ( '' === $sale ) {
			delete_post_meta( $id, self::SALE );
		} else {
			update_post_meta( $id, self::SALE, $sale );
		}
		update_post_meta( $id, self::BUILD, $build );
		update_post_meta( $id, self::PRODUCT, $product_id );
		update_post_meta( $id, self::ONE_OFF, ! empty( $raw['one_off'] ) ? 1 : 0 );
		update_post_meta( $id, self::SHOW, ! empty( $raw['show'] ) ? 1 : 0 );
		return true;
	}

	public static function save( $id, $post ) {
		if ( wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! isset( $_POST['arnsmesu_commerce_status'] ) ) {
			return;
		}
		$raw = wp_unslash( $_POST['arnsmesu_commerce_status'] );
		$nonce = isset( $_POST['arnsmesu_commerce_status_nonce'] ) ? wp_unslash( $_POST['arnsmesu_commerce_status_nonce'] ) : '';
		$result = self::update( $id, $raw, $nonce );
		if ( is_wp_error( $result ) ) {
			add_filter( 'redirect_post_location', static function ( $url ) {
				return add_query_arg( 'arnsmesu_commerce_status_error', '1', $url );
			} );
		}
	}

	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Displays only a fixed result message.
		if ( isset( $_GET['arnsmesu_commerce_status_error'] ) && current_user_can( 'edit_posts' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Portfolio status was not saved. Check the selected values, product access and editing permission.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		}
	}
}
