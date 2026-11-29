<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
( function () use ( $s ) {
?>
				<section id="arnsmesu-panel-smart-features-comments" role="tabpanel" aria-labelledby="arnsmesu-section-tab-smart-features-comments" class="arnsmesu-panel" hidden>
					<h2><?php esc_html_e( 'Disable Comments', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Turn new comments off site-wide without ever deleting existing threads. Disable this module at any time to instantly restore normal behavior.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::toggle( 'comments_disable_enabled', __( 'Disable new comments site-wide', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<div class="arnsmesu-notice"><p><?php esc_html_e( 'Free plan: site-wide only. Per content-type control (e.g. allow comments on Posts but not Products) is a Pro feature.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
					<?php self::toggle( 'comments_hide_admin_menu', __( 'Hide the Comments menu and admin bar bubble', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'comments_remove_dashboard_widgets', __( 'Remove comment widgets from the Dashboard', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<div class="arnsmesu-notice"><p><?php esc_html_e( 'Existing comments are never deleted or hidden from the database by this module — only new submissions and, optionally, admin UI are affected.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
				</section>

				<section id="arnsmesu-panel-smart-features-quick-menu" role="tabpanel" aria-labelledby="arnsmesu-section-tab-smart-features-quick-menu" class="arnsmesu-panel" hidden>
					<h2><?php esc_html_e( 'Quick Menu', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Create admin menu shortcuts to filtered content lists without writing code. Links are rebuilt from this site\'s own address every time they are shown, so nothing breaks if the site moves domains.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<div data-arnsmesu-qm-rows>
					<?php
					$quick_menu_items = (array) $s['quick_menu_items'];
					foreach ( $quick_menu_items as $item ) {
						self::render_quick_menu_row( $item['id'], $item, false );
					}
					self::render_quick_menu_row( 'new_' . wp_generate_password( 8, false ), array(), true );
					?>
					</div>
					<template data-arnsmesu-qm-template>
						<?php self::render_quick_menu_row( '__INDEX__', array(), true ); ?>
					</template>
					<p><button type="button" class="button" data-arnsmesu-qm-add><?php esc_html_e( '+ Add another link', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</section>
<?php
ARNSMESU_Admin_Notes::render_panel();
ARNSMESU_Preview_Links::render_panel();
ARNSMESU_Site_Banner::render_panel();
ARNSMESU_News::render_panel();
ARNSMESU_Push::render_panel();
ARNSMESU_Search_Replace::render_panel();
// The site-type modules in this copy (ARNSMESU_Admin::SITE_MODULES): each draws its own tab panel.
foreach ( array_keys( ARNSMESU_Admin::site_modules() ) as $arnsmesu_site_module_key ) {
	require ARNSMESU_PATH . 'includes/' . $arnsmesu_site_module_key . '/views/panel.php';
}
} )();
