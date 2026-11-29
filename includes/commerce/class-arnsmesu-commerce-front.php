<?php
/** Free mobile navigation and age declaration. @package ARN_Smart_Elementor_Site_Utilities */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Front {

	public static function register() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 30 );
		add_action( 'wp_footer', array( __CLASS__, 'output' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_classes' ) );
	}

	private static function show_bar( array $values ) {
		return ! empty( $values['mobile_nav'] ) && ! ( function_exists( 'is_checkout' ) && is_checkout() );
	}

	public static function body_classes( $classes ) {
		if ( self::show_bar( ARNSMESU_Commerce::settings() ) ) {
			$classes[] = 'arnsmesu-commerce-mobile';
		}
		return $classes;
	}

	public static function assets() {
		$values = ARNSMESU_Commerce::settings();
		if ( ! self::show_bar( $values ) && empty( $values['age_gate'] ) ) {
			return;
		}
		wp_enqueue_style( 'arnsmesu-commerce-front', ARNSMESU_URL . 'assets/css/commerce-front.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( 'arnsmesu-commerce-front', ARNSMESU_URL . 'assets/js/commerce-front.js', array(), ARNSMESU_VERSION, true );
		if ( self::show_bar( $values ) && function_exists( 'WC' ) ) {
			ARNSMESU_HF_Front::enqueue_cart_count();
		}
	}

	public static function output() {
		$values = ARNSMESU_Commerce::settings();
		if ( self::show_bar( $values ) ) {
			self::navigation( $values );
		}
		if ( ! empty( $values['age_gate'] ) ) {
			self::declaration( $values );
		}
	}

	private static function navigation( array $values ) {
		$menu = ! empty( $values['navigation_menu'] ) ? wp_nav_menu( array(
			'menu' => (int) $values['navigation_menu'],
			'container' => false,
			'echo' => false,
			'fallback_cb' => false,
			'depth' => 3,
		) ) : '';
		?>
		<nav class="arnsmesu-commerce-bar" aria-label="<?php esc_attr_e( 'Mobile navigation', 'arn-smart-site-utilities-for-elementor' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			<?php if ( function_exists( 'wc_get_page_permalink' ) && wc_get_page_permalink( 'shop' ) ) : ?>
				<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Shop', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			<?php endif; ?>
			<?php if ( function_exists( 'wc_get_cart_url' ) ) : ?>
				<a href="<?php echo esc_url( wc_get_cart_url() ); ?>">
					<?php esc_html_e( 'Cart', 'arn-smart-site-utilities-for-elementor' ); ?>
					<span class="arnsmesu-hf-cart-count" hidden>0</span>
				</a>
			<?php endif; ?>
			<?php if ( $menu ) : ?>
				<button type="button" data-arnsmesu-commerce-menu aria-controls="arnsmesu-commerce-menu" aria-haspopup="dialog"><?php esc_html_e( 'More', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			<?php endif; ?>
		</nav>
		<?php if ( $menu ) : ?>
			<dialog id="arnsmesu-commerce-menu" class="arnsmesu-commerce-dialog" aria-labelledby="arnsmesu-commerce-menu-title">
				<h2 id="arnsmesu-commerce-menu-title"><?php esc_html_e( 'Explore', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<button type="button" data-arnsmesu-commerce-close><?php esc_html_e( 'Close', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<nav aria-label="<?php esc_attr_e( 'More navigation', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<?php echo $menu; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress wp_nav_menu output. ?>
				</nav>
			</dialog>
		<?php endif; ?>
		<?php
	}

	private static function declaration( array $values ) {
		?>
		<dialog class="arnsmesu-commerce-dialog" data-arnsmesu-commerce-age data-storage-key="<?php echo esc_attr( 'arnsmesu_age_' . get_current_blog_id() . '_' . (int) $values['minimum_age'] ); ?>" data-hours="<?php echo esc_attr( (string) $values['age_hours'] ); ?>" aria-labelledby="arnsmesu-commerce-age-title" aria-describedby="arnsmesu-commerce-age-help">
			<h2 id="arnsmesu-commerce-age-title"><?php esc_html_e( 'Confirm your age', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<p id="arnsmesu-commerce-age-help"><?php echo esc_html( sprintf( /* translators: %d: minimum age. */ __( 'You must be at least %d years old to continue. This is your declaration; no identity document or date of birth is collected.', 'arn-smart-site-utilities-for-elementor' ), (int) $values['minimum_age'] ) ); ?></p>
			<div class="arnsmesu-commerce-actions">
				<button type="button" data-arnsmesu-commerce-accept><?php esc_html_e( 'I meet the age requirement', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" data-arnsmesu-commerce-leave><?php esc_html_e( 'Leave this site', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</div>
		</dialog>
		<noscript><p><?php esc_html_e( 'Enable JavaScript to use the age declaration window.', 'arn-smart-site-utilities-for-elementor' ); ?></p></noscript>
		<?php
	}
}
