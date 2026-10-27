<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Turns new comments off site-wide. This module never deletes or moderates
 * existing comments — it only prevents new ones and, optionally, hides
 * comment-related admin UI. Disabling the module instantly restores prior
 * behavior with nothing lost. (Free plan: site-wide only — per content-type
 * control is a Pro feature.)
 */
final class ARNSMESU_Comments {

	public static function init() {
		$settings = ARNSMESU_Admin::get_settings();
		if ( empty( $settings['comments_disable_enabled'] ) ) {
			return;
		}

		add_filter( 'comments_open', array( __CLASS__, 'filter_open' ), 20 );
		add_filter( 'pings_open', array( __CLASS__, 'filter_open' ), 20 );

		if ( ! empty( $settings['comments_hide_admin_menu'] ) ) {
			add_action( 'admin_menu', array( __CLASS__, 'remove_admin_menu' ), 999 );
			add_action( 'admin_bar_menu', array( __CLASS__, 'remove_admin_bar_node' ), 999 );
			add_action( 'admin_init', array( __CLASS__, 'redirect_from_comments_screen' ) );
		}

		if ( ! empty( $settings['comments_remove_dashboard_widgets'] ) ) {
			add_action( 'wp_dashboard_setup', array( __CLASS__, 'remove_dashboard_widgets' ), 999 );
			add_filter( 'dashboard_glance_items', array( __CLASS__, 'remove_glance_items' ) );
		}
	}

	public static function filter_open( $open ) {
		return $open ? false : $open;
	}

	public static function remove_admin_menu() {
		remove_menu_page( 'edit-comments.php' );
		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			remove_submenu_page( 'edit.php?post_type=' . $post_type, 'edit-comments.php' );
		}
	}

	public static function remove_admin_bar_node( $wp_admin_bar ) {
		$wp_admin_bar->remove_node( 'comments' );
	}

	/** A hidden menu item is still reachable by direct URL; send visitors back to the dashboard. */
	public static function redirect_from_comments_screen() {
		global $pagenow;
		if ( 'edit-comments.php' === $pagenow && ! wp_doing_ajax() ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
	}

	public static function remove_dashboard_widgets() {
		remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
	}

	public static function remove_glance_items( $items ) {
		foreach ( $items as $index => $item ) {
			if ( false !== stripos( wp_strip_all_tags( $item ), 'comment' ) ) {
				unset( $items[ $index ] );
			}
		}
		return $items;
	}
}
