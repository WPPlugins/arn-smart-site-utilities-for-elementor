<?php
/** Basic store settings panel. @package ARN_Smart_Elementor_Site_Utilities */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Admin {

	public static function tab_label() {
		return __( 'Store Extensions', 'arn-smart-site-utilities-for-elementor' );
	}

	public static function sanitize( $raw, $previous ) {
		$previous = is_array( $previous ) ? $previous : ARNSMESU_Commerce::default_settings();
		if ( ! is_array( $raw ) || empty( $raw['fields_present'] ) ) {
			return $previous;
		}
		$clean = $previous;
		foreach ( array( 'checkout_enabled', 'stock_bar', 'recent_searches', 'enabled', 'mobile_nav', 'age_gate', 'product_video', 'badges', 'google_enabled', 'portfolio_status', 'badge_sale', 'badge_new', 'badge_stock', 'swatches', 'wishlist', 'compare' ) as $key ) {
			$clean[ $key ] = ! empty( $raw[ $key ] );
		}
		$clean['checkout_fields'] = ARNSMESU_Commerce_Checkout::clean_fields( $raw['checkout_fields'] ?? ( $previous['checkout_fields'] ?? array() ) );
		$clean['badge_new_days'] = max( 1, min( 365, absint( $raw['badge_new_days'] ?? 30 ) ) );
		$clean['badge_stock_limit'] = max( 1, min( 1000, absint( $raw['badge_stock_limit'] ?? 5 ) ) );
		$clean['minimum_age'] = max( 1, min( 99, absint( $raw['minimum_age'] ?? 18 ) ) );
		$clean['age_hours'] = max( 1, min( 720, absint( $raw['age_hours'] ?? 24 ) ) );
		$menu = absint( $raw['navigation_menu'] ?? 0 );
		$term = $menu ? get_term( $menu, 'nav_menu' ) : null;
		$clean['navigation_menu'] = $term && ! is_wp_error( $term ) ? $menu : 0;
		foreach ( array( 'wishlist_page', 'compare_page' ) as $field ) {
			$page = absint( $raw[ $field ] ?? 0 );
			$clean[ $field ] = $page && 'page' === get_post_type( $page ) ? $page : 0;
		}
		return array_merge( $clean, ARNSMESU_Commerce_Google::sanitize( $raw ) );
	}

	/** Free's common tool helper has no numeric field; keep this module field local. */
	private static function number( $field, $label, array $values, $min, $max, $help = '' ) {
		$id = 'arnsmesu-commerce-' . sanitize_key( $field );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="number" step="1" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( 'commerce', $field ) ); ?>" value="<?php echo esc_attr( (string) ( $values[ $field ] ?? $min ) ); ?>" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>">
			<?php if ( $help ) : ?>
				<p class="description"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** List pages: the pages that show the [arnsmesu_wishlist] and [arnsmesu_compare] shortcodes. */
	private static function list_pages( array $values ) {
		$pages = array( 0 => __( 'No page selected', 'arn-smart-site-utilities-for-elementor' ) );
		foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $page ) {
			$pages[ $page->ID ] = '' !== $page->post_title ? $page->post_title : sprintf( /* translators: %d: page ID. */ __( 'Page #%d', 'arn-smart-site-utilities-for-elementor' ), $page->ID );
		}
		ARNSMESU_Tool_UI::select( 'commerce', 'wishlist_page', __( 'Wishlist page (add the [arnsmesu_wishlist] shortcode to it)', 'arn-smart-site-utilities-for-elementor' ), $values, $pages );
		ARNSMESU_Tool_UI::select( 'commerce', 'compare_page', __( 'Comparison page (add the [arnsmesu_compare] shortcode to it)', 'arn-smart-site-utilities-for-elementor' ), $values, $pages );
	}

	public static function render_panel( array $settings ) {
		$values = ARNSMESU_Commerce::settings( $settings );
		ARNSMESU_Tool_UI::panel_open( 'smart-features-commerce', self::tab_label(), __( 'Optional store navigation, product media and extra order information. Extensions start only when you enable them.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<input type="hidden" name="' . esc_attr( ARNSMESU_Tool_UI::name( 'commerce', 'fields_present' ) ) . '" value="1">';
		ARNSMESU_Commerce_Checkout::admin_fields( $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'stock_bar', __( 'Show real stock bars for simple products with an explicit stocking target', 'arn-smart-site-utilities-for-elementor' ), $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'recent_searches', __( 'Remember the last ten completed searches on this device for 30 days', 'arn-smart-site-utilities-for-elementor' ), $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'enabled', __( 'Enable store extensions', 'arn-smart-site-utilities-for-elementor' ), $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'mobile_nav', __( 'Show the mobile navigation bar', 'arn-smart-site-utilities-for-elementor' ), $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'product_video', __( 'Enable a local product video', 'arn-smart-site-utilities-for-elementor' ), $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'badges', __( 'Enable product labels', 'arn-smart-site-utilities-for-elementor' ), $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'badge_sale', __( 'Show the Sale label', 'arn-smart-site-utilities-for-elementor' ), $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'badge_new', __( 'Show the New label', 'arn-smart-site-utilities-for-elementor' ), $values );
		self::number( 'badge_new_days', __( 'New product age in days', 'arn-smart-site-utilities-for-elementor' ), $values, 1, 365 );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'badge_stock', __( 'Show the Low stock label', 'arn-smart-site-utilities-for-elementor' ), $values );
		self::number( 'badge_stock_limit', __( 'Low stock threshold', 'arn-smart-site-utilities-for-elementor' ), $values, 1, 1000 );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'swatches', __( 'Show colour and label swatches for product variations', 'arn-smart-site-utilities-for-elementor' ), $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'wishlist', __( 'Enable the wishlist', 'arn-smart-site-utilities-for-elementor' ), $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'compare', __( 'Enable product comparison (up to four products)', 'arn-smart-site-utilities-for-elementor' ), $values );
		self::list_pages( $values );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'portfolio_status', __( 'Enable Portfolio availability and build status', 'arn-smart-site-utilities-for-elementor' ), $values );
		$menus = array( 0 => __( 'No menu selected', 'arn-smart-site-utilities-for-elementor' ) );
		foreach ( wp_get_nav_menus() as $menu ) {
			$menus[ $menu->term_id ] = $menu->name;
		}
		ARNSMESU_Tool_UI::select( 'commerce', 'navigation_menu', __( 'Menu for More', 'arn-smart-site-utilities-for-elementor' ), $values, $menus );
		ARNSMESU_Tool_UI::toggle( 'commerce', 'age_gate', __( 'Ask visitors to confirm their age', 'arn-smart-site-utilities-for-elementor' ), $values );
		self::number( 'minimum_age', __( 'Minimum age', 'arn-smart-site-utilities-for-elementor' ), $values, 1, 99 );
		self::number( 'age_hours', __( 'Remember the declaration for this many hours', 'arn-smart-site-utilities-for-elementor' ), $values, 1, 720, __( 'Only an expiry time is stored in the visitor\'s browser.', 'arn-smart-site-utilities-for-elementor' ) );
		ARNSMESU_Commerce_Google::render_fields( $values );
		ARNSMESU_Tool_UI::panel_close();
	}
}
