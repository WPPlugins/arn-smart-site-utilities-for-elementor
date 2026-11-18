<?php
/**
 * ARN Smart Site Utilities for Elementor uninstall cleanup.
 *
 * Deactivation preserves all data. Permanent uninstall removes plugin data only
 * when the administrator explicitly enabled full cleanup in Settings.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes this plugin's data on the current site.
 *
 * @return bool Whether the administrator chose full cleanup on this site.
 */
function arnsmesu_uninstall_site_data() {
	global $wpdb;
	$delete_all_data = (bool) get_option( 'arnsmesu_delete_data_on_uninstall', 0 );

	// Search & Replace lock and unfinished jobs are temporary state.
	delete_option( 'arnsmesu_replace_lock' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall lookup of temporary job options.
	$replace_jobs = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'arnsmesu_replace_job_' ) . '%' ) );
	foreach ( (array) $replace_jobs as $replace_job ) {
		delete_option( $replace_job );
	}
	// Short lock rows (ARNSMESU_Admin::take_row_lock()) a broken request can leave behind.
	foreach ( array( 'arnsmesu_forms_rate_', 'arnsmesu_qa_rate_lock_', 'arnsmesu_preview_lock_' ) as $lock_prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall removal of temporary lock rows.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $lock_prefix ) . '%' ) );
	}
	// Short-lived transients: the unsaved models of the Header & Footer preview and the setup wizard's error messages.
	foreach ( array( 'arnsmesu_hf_preview_', 'arnsmesu_setup_error_' ) as $transient_prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall removal of temporary transients.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_' . $transient_prefix ) . '%', $wpdb->esc_like( '_transient_timeout_' . $transient_prefix ) . '%' ) );
	}
	// The setup wizard's choices, the backup of its last apply and the one-time redirect.
	foreach ( array( 'arnsmesu_setup_state', 'arnsmesu_setup_backup', 'arnsmesu_setup_redirect' ) as $setup_option ) {
		delete_option( $setup_option );
	}
	// The closed setup reminder of this site (a user option: the users' meta under this site's table prefix).
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'arnsmesu_setup_notice_dismissed', '', true );

	if ( $delete_all_data ) {
		foreach ( array( 'arnsmesu_settings', 'arnsmesu_version', 'arnsmesu_site_report', 'arnsmesu_ai_usage', 'arnsmesu_replace_runs', 'arnsmesu_replace_db', 'arnsmesu_hf_index', 'arnsmesu_handover_seen', 'arnsmesu_ml_strings_hash' ) as $option_name ) {
			delete_option( $option_name );
		}
		// The Search & Replace change log (old values kept for undo).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin's own table, removed on uninstall only.
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $wpdb->prefix . 'arnsmesu_replace_log`' );

		// Google fonts the Design System downloaded to uploads/arnsmesu-fonts.
		require_once __DIR__ . '/includes/class-arnsmesu-google-fonts.php';
		ARNSMESU_Google_Fonts::remove_all();

		// Header & Footer layouts and Admin Notes; their meta goes with them. Every status is
		// listed: 'any' leaves out the trashed and auto-draft ones.
		do {
			$post_ids = get_posts(
				array(
					'post_type'              => array( 'arnsmesu_layout', 'arnsmesu_note' ),
					'post_status'            => array_keys( get_post_stati() ),
					'posts_per_page'         => 100,
					'fields'                 => 'ids',
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			foreach ( $post_ids as $post_id ) {
				wp_delete_post( (int) $post_id, true );
			}
		} while ( ! empty( $post_ids ) );

		foreach ( array(
			'_arnsmesu_aeo_mode',
			'_arnsmesu_answer_summary',
			'_arnsmesu_area_served',
			'_arnsmesu_author_name',
			'_arnsmesu_author_url',
			'_arnsmesu_canonical',
			'_arnsmesu_citations',
			'_arnsmesu_entity_mentions',
			'_arnsmesu_first_hand_experience',
			'_arnsmesu_focus_keyphrase',
			'_arnsmesu_last_reviewed',
			'_arnsmesu_readiness_score',
			'_arnsmesu_readiness_result',
			'_arnsmesu_readiness_hash',
			'_arnsmesu_meta_description',
			'_arnsmesu_meta_title',
			'_arnsmesu_primary_entity',
			'_arnsmesu_reviewer_name',
			'_arnsmesu_reviewer_url',
			'_arnsmesu_robots',
			'_arnsmesu_schema_mode',
			'_arnsmesu_schema_name',
			'_arnsmesu_schema_type',
			'_arnsmesu_search_intent',
			'_arnsmesu_secondary_phrases',
			'_arnsmesu_seo_mode',
			'_arnsmesu_service_type',
			'_arnsmesu_social_description',
			'_arnsmesu_social_image',
			'_arnsmesu_social_title',
			'_arnsmesu_supporting_topics',
			'_arnsmesu_target_audience',
			'_arnsmesu_media_ai_suggestion',
			'_arnsmesu_media_ai_provider',
			'_arnsmesu_media_review_status',
			'_arnsmesu_media_history',
			'_arnsmesu_media_original_state',
			'_arnsmesu_media_last_change_id',
			'_arnsmesu_ai_usage',
			'_arnsmesu_preview_links',
			// The marks of the setup wizard on the pages it made (the pages stay: they are content).
			'_arnsmesu_setup',
			'_arnsmesu_setup_page',
		) as $meta_key ) {
			delete_post_meta_by_key( $meta_key );
		}
		// The setup wizard's mark on the menu it made (the menu stays).
		delete_metadata( 'term', 0, '_arnsmesu_setup', '', true );

		// Reads of posts (VDX-F-040), corrections and updates (VDX-F-045) and product interest (VDX-F-041):
		// their tables and notes, unless ARN Smart Vendix is installed (it keeps the same data).
		require_once __DIR__ . '/includes/class-arnsmesu-news.php';
		require_once __DIR__ . '/includes/class-arnsmesu-news-reads.php';
		require_once __DIR__ . '/includes/class-arnsmesu-news-notes.php';
		require_once __DIR__ . '/includes/class-arnsmesu-shop-interest.php';
		ARNSMESU_News_Reads::uninstall();
		ARNSMESU_News_Notes::uninstall();
		ARNSMESU_Shop_Interest::uninstall();
	}

	// Order limits (VDX-F-039): with the full cleanup, the limits of products and categories.
	require_once __DIR__ . '/includes/class-arnsmesu-woo-order-limits.php';
	ARNSMESU_Woo_Order_Limits::uninstall( $delete_all_data );

	// Quantity discounts (VDX-F-038): with the full cleanup, the quantity tiers of products.
	require_once __DIR__ . '/includes/class-arnsmesu-woo-discount-rules.php';
	ARNSMESU_Woo_Discount_Rules::uninstall( $delete_all_data );

	// Forms: the cleanup event always goes; with full cleanup the schema options and the entries table go too,
	// unless ARN Smart Vendix still keeps the same table.
	require_once __DIR__ . '/includes/class-arnsmesu-forms.php';
	require_once __DIR__ . '/includes/class-arnsmesu-forms-schema.php';
	ARNSMESU_Forms_Schema::uninstall( $delete_all_data );

	// Push Notifications (VDX-F-056): the jobs always; with the full cleanup the schema options, and the shared tables,
	// the keys and the post meta unless ARN Smart Vendix still keeps them (arnvx_push_db).
	require_once __DIR__ . '/includes/class-arnsmesu-push.php';
	require_once __DIR__ . '/includes/class-arnsmesu-push-schema.php';
	ARNSMESU_Push_Schema::uninstall( $delete_all_data );

	// Product questions (VDX-F-043): the form's limits always; with the full cleanup the questions table, unless ARN Smart Vendix (same table) is installed.
	require_once __DIR__ . '/includes/class-arnsmesu-woo-questions.php';
	ARNSMESU_Woo_Questions::uninstall( $delete_all_data );

	delete_option( 'arnsmesu_delete_data_on_uninstall' );

	$cron = _get_cron_array();
	foreach ( $cron as $timestamp => $hooks ) {
		if ( empty( $hooks['arnsmesu_media_auto_alt'] ) ) {
			continue;
		}
		foreach ( $hooks['arnsmesu_media_auto_alt'] as $event ) {
			wp_unschedule_event( (int) $timestamp, 'arnsmesu_media_auto_alt', (array) ( $event['args'] ?? array() ) );
		}
	}
	// The cleanup events of the read and product interest counts; their tables follow the full cleanup above.
	wp_clear_scheduled_hook( 'arnsmesu_read_stats_cleanup' );
	wp_clear_scheduled_hook( 'arnsmesu_shop_stats_cleanup' );

	return $delete_all_data;
}

// Sites where full cleanup was chosen; the shared ARN Free AI data (settings, encrypted keys, usage) goes only there.
$arnsmesu_cleanup_sites = array();
if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $arnsmesu_site_id ) {
		switch_to_blog( (int) $arnsmesu_site_id );
		if ( arnsmesu_uninstall_site_data() ) {
			$arnsmesu_cleanup_sites[] = (int) $arnsmesu_site_id;
		}
		restore_current_blog();
	}
} elseif ( arnsmesu_uninstall_site_data() ) {
	$arnsmesu_cleanup_sites[] = get_current_blog_id();
}

// The closed setup reminder of every user as versions before 3.1.0 kept it, shared by the sites of a network.
delete_metadata( 'user', 0, 'arnsmesu_setup_notice_dismissed', '', true );

if ( $arnsmesu_cleanup_sites ) {
	// Called once; it does nothing while another installed plugin still bundles ARN Free AI.
	require_once __DIR__ . '/includes/arn-free-ai/uninstall.php';
	arn_free_ai_uninstall( __DIR__, $arnsmesu_cleanup_sites );
}
