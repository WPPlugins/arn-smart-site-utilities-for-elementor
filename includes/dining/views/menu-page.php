<?php
/**
 * Menu & Orders: Products → Menu, drawn by ARNSMESU_Dining_Menu_Admin::render().
 *
 * Variables: $menus (each: term, items, sections (each: term, items); items are rows of
 * ARNSMESU_Dining_Menu_Admin::rows()), $can_terms (the user may order menus and sections),
 * $can_items (the user may order dishes), $menu_page (page ID of the menu page, 0 for none).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_dn_terms_url = admin_url( 'edit-tags.php?taxonomy=' . ARNSMESU_Dining_Terms::MENU . '&post_type=product' );
?>
<div class="wrap arnsmesu-dn-admin" data-arnsmesu-dn-admin data-rest="<?php echo esc_url( rest_url( ARNSMESU_Dining::rest_namespace() . '/dining/' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-failed="<?php esc_attr_e( 'That did not work. Please reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ); ?>" data-moved="<?php esc_attr_e( 'Moved.', 'arn-smart-site-utilities-for-elementor' ); ?>">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Menu', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
	<?php if ( current_user_can( 'manage_product_terms' ) ) : ?>
		<a class="page-title-action" href="<?php echo esc_url( $arnsmesu_dn_terms_url ); ?>"><?php esc_html_e( 'Add menu or section', 'arn-smart-site-utilities-for-elementor' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<p class="arnsmesu-dn-admin-links">
		<?php if ( current_user_can( 'manage_product_terms' ) ) : ?>
			<a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . ARNSMESU_Dining_Terms::ALLERGEN . '&post_type=product' ) ); ?>"><?php esc_html_e( 'Allergens', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			&middot;
			<a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . ARNSMESU_Dining_Terms::DIET . '&post_type=product' ) ); ?>"><?php esc_html_e( 'Diets', 'arn-smart-site-utilities-for-elementor' ); ?></a>
		<?php endif; ?>
		<?php if ( $menu_page > 0 && get_permalink( $menu_page ) ) : ?>
			&middot;
			<a href="<?php echo esc_url( (string) get_permalink( $menu_page ) ); ?>"><?php esc_html_e( 'View the menu page', 'arn-smart-site-utilities-for-elementor' ); ?></a>
		<?php endif; ?>
	</p>
	<p class="screen-reader-text" role="status" aria-live="polite" data-arnsmesu-dn-status></p>

	<?php if ( current_user_can( ARNSMESU_Dining_Orders::CAP ) ) : ?>
		<p class="arnsmesu-dn-admin-pause">
			<?php if ( ARNSMESU_Dining_Orders::paused() ) : ?>
				<strong><?php esc_html_e( 'Online ordering is paused. Guests see the menu but cannot order its dishes.', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
			<?php else : ?>
				<?php esc_html_e( 'Online ordering is on during your ordering hours.', 'arn-smart-site-utilities-for-elementor' ); ?>
			<?php endif; ?>
			<a class="button" href="<?php echo esc_url( ARNSMESU_Dining_Orders::toggle_url( ! ARNSMESU_Dining_Orders::paused() ) ); ?>"><?php echo esc_html( ARNSMESU_Dining_Orders::toggle_label() ); ?></a>
		</p>
	<?php endif; ?>

	<?php $arnsmesu_dn_qr = ARNSMESU_Dining_Qr::svg(); ?>
	<?php if ( '' !== $arnsmesu_dn_qr ) : ?>
		<section class="arnsmesu-dn-admin-qr" aria-labelledby="arnsmesu-dn-qr-title">
			<h2 id="arnsmesu-dn-qr-title"><?php esc_html_e( 'QR code of the menu', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Print it for your tables, counter or window. It opens a fixed address of your site that sends guests to your menu page, so a printed code keeps working when you change the menu page, the menus or the dishes.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php echo $arnsmesu_dn_qr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ARNSMESU_Qr_Code::svg() escapes every value in it. ?>
			<p><code><?php echo esc_html( ARNSMESU_Dining_Qr::address() ); ?></code></p>
			<p>
				<a class="button" href="<?php echo esc_url( ARNSMESU_Dining_Qr::file_url( true ) ); ?>"><?php esc_html_e( 'Download SVG', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<a class="button" href="<?php echo esc_url( ARNSMESU_Dining_Qr::file_url( false ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open to print', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</p>
			<?php if ( $menu_page <= 0 || 'publish' !== get_post_status( $menu_page ) ) : ?>
				<p class="description"><?php esc_html_e( 'No published menu page is chosen in the Menu & Orders settings yet: until then the code opens your shop page.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ( array() === $menus ) : ?>
		<p><?php esc_html_e( 'No menus yet. Add a menu (for example Lunch), then its sections (Starters, Mains) with the menu as their parent.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php endif; ?>

	<div class="arnsmesu-dn-admin-menus" data-arnsmesu-dn-list>
		<?php foreach ( $menus as $arnsmesu_dn_menu ) : ?>
			<section class="arnsmesu-dn-admin-menu" data-arnsmesu-dn-row>
				<div class="arnsmesu-dn-admin-head">
					<h2><?php echo esc_html( $arnsmesu_dn_menu['term']->name ); ?></h2>
					<?php if ( $can_terms ) : ?>
						<?php self::arrows( 'term', (int) $arnsmesu_dn_menu['term']->term_id, 0, $arnsmesu_dn_menu['term']->name ); ?>
						<a href="<?php echo esc_url( (string) get_edit_term_link( $arnsmesu_dn_menu['term']->term_id, ARNSMESU_Dining_Terms::MENU, 'product' ) ); ?>"><?php esc_html_e( 'Edit', 'arn-smart-site-utilities-for-elementor' ); ?><span class="screen-reader-text"> <?php echo esc_html( $arnsmesu_dn_menu['term']->name ); ?></span></a>
					<?php endif; ?>
				</div>
				<?php
				if ( array() !== $arnsmesu_dn_menu['items'] || array() === $arnsmesu_dn_menu['sections'] ) {
					self::items_table( $arnsmesu_dn_menu['items'], (int) $arnsmesu_dn_menu['term']->term_id, $can_items );
				}
				?>
				<div class="arnsmesu-dn-admin-sections" data-arnsmesu-dn-list>
					<?php foreach ( $arnsmesu_dn_menu['sections'] as $arnsmesu_dn_section ) : ?>
						<section class="arnsmesu-dn-admin-section" data-arnsmesu-dn-row>
							<div class="arnsmesu-dn-admin-head">
								<h3><?php echo esc_html( $arnsmesu_dn_section['term']->name ); ?></h3>
								<?php if ( $can_terms ) : ?>
									<?php self::arrows( 'term', (int) $arnsmesu_dn_section['term']->term_id, 0, $arnsmesu_dn_section['term']->name ); ?>
									<a href="<?php echo esc_url( (string) get_edit_term_link( $arnsmesu_dn_section['term']->term_id, ARNSMESU_Dining_Terms::MENU, 'product' ) ); ?>"><?php esc_html_e( 'Edit', 'arn-smart-site-utilities-for-elementor' ); ?><span class="screen-reader-text"> <?php echo esc_html( $arnsmesu_dn_section['term']->name ); ?></span></a>
								<?php endif; ?>
							</div>
							<?php self::items_table( $arnsmesu_dn_section['items'], (int) $arnsmesu_dn_section['term']->term_id, $can_items ); ?>
						</section>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endforeach; ?>
	</div>
</div>
