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

function arnsmesu_uninstall_site_data() {
	$delete_all_data = (bool) get_option( 'arnsmesu_delete_data_on_uninstall', 0 );

	if ( $delete_all_data ) {
		foreach ( array( 'arnsmesu_settings', 'arnsmesu_version' ) as $option_name ) {
			delete_option( $option_name );
		}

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
		) as $meta_key ) {
			delete_post_meta_by_key( $meta_key );
		}
	}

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
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $arnsmesu_site_id ) {
		switch_to_blog( (int) $arnsmesu_site_id );
		arnsmesu_uninstall_site_data();
		restore_current_blog();
	}
} else {
	arnsmesu_uninstall_site_data();
}
