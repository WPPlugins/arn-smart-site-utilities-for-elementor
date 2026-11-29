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

	// The private-folder self-test is temporary state, removed on every uninstall.
	delete_option( 'arnsmesu_private_check' );
	wp_unschedule_hook( 'arnsmesu_private_check' );

	// Search & Replace lock and unfinished jobs are temporary state.
	delete_option( 'arnsmesu_replace_lock' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time uninstall lookup of temporary job options.
	$replace_jobs = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'arnsmesu_replace_job_' ) . '%' ) );
	foreach ( (array) $replace_jobs as $replace_job ) {
		delete_option( $replace_job );
	}
	// Short lock rows (ARNSMESU_Admin::take_row_lock()) a broken request can leave behind.
	foreach ( array( 'arnsmesu_forms_rate_', 'arnsmesu_qa_rate_lock_', 'arnsmesu_preview_lock_', 'arnsmesu_invoice_lock' ) as $lock_prefix ) {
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
		foreach ( array( 'arnsmesu_settings', 'arnsmesu_version', 'arnsmesu_site_report', 'arnsmesu_ai_usage', 'arnsmesu_replace_runs', 'arnsmesu_replace_db', 'arnsmesu_hf_index', 'arnsmesu_handover_seen', 'arnsmesu_ml_strings_hash', 'arnsmesu_site_key', 'arnsmesu_payments_taxes' ) as $option_name ) {
			delete_option( $option_name );
		}
		// The Search & Replace change log (old values kept for undo).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The plugin's own table, removed on uninstall only.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'arnsmesu_replace_log' ) );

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
			// The mark of the Starter Sections on the Elementor templates they added (the templates stay: they are content).
			'_arnsmesu_starter_section',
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

	// The site type the setup kept (VDX-F-072 a) and the file mark of the product screens it imported (the images stay: they are content).
	if ( $delete_all_data ) {
		delete_option( 'arnsmesu_site_type' );
		delete_post_meta_by_key( '_arnsmesu_setup_demo_file' );
	}
	// Single-price sale (4.0.0): the short lock of making a carrier product always; with the full cleanup the list of the
	// carrier products, unless ARN Smart Vendix (the same option) is installed. The carrier products and the payment data
	// of the orders stay: they are the store's record of the sales, and the list is found again from the products' meta.
	delete_option( 'arnvx_payments_lock' );
	if ( $delete_all_data && ! is_file( WP_PLUGIN_DIR . '/arn-vendix/arn-vendix.php' ) ) {
		delete_option( 'arnvx_payments_carriers' );
	}

	// Site-type modules and shared class folders (ARNSMESU_Admin::SITE_MODULES, CLASS_FOLDERS): what each lists in its
	// uninstall-list.php.
	require_once __DIR__ . '/includes/class-arnsmesu-admin.php';
	foreach ( array_merge( array_keys( ARNSMESU_Admin::site_modules() ), ARNSMESU_Admin::class_folders() ) as $module_folder ) {
		arnsmesu_uninstall_site_module( $module_folder, $delete_all_data );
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
	// The cleanup events of the read and product interest counts; their tables follow the full cleanup above.
	wp_clear_scheduled_hook( 'arnsmesu_read_stats_cleanup' );
	wp_clear_scheduled_hook( 'arnsmesu_shop_stats_cleanup' );

	return $delete_all_data;
}

/**
 * Removes what a site-type module or a shared class folder lists in includes/<key>/uninstall-list.php
 * (the same list format as ARN Smart Vendix). On every uninstall: "cron" (its jobs), "temp_options"
 * (locks and temporary state, with the transients of the same names) and "temp_option_prefixes"
 * (temporary state made at run time, such as one per user: the options and transients whose names
 * start with the prefix; only arnsmesu_ prefixes with at least three more characters, never one of
 * ARN Smart Vendix). With the full cleanup also:
 * "options", "tables" (names without the table prefix), "user_options" (per-site user options),
 * "user_meta", "order_meta" (exact checkout answer keys in CPT and HPOS), "post_meta", "taxonomies" (every term of those taxonomies, with its meta and its links
 * to posts), "roles" (the role, taken from every user who has it first) and "folders" (folders
 * directly under uploads, with everything in them); and the same groups under "shared" (data ARN
 * Smart Vendix keeps under the same names or takes over) only while ARN Smart Vendix is not installed. Only names with this plugin's prefixes (arnsmesu_, or arnvx_ for data shared with
 * Vendix; with or without a leading underscore; folders arnsmesu- or arnvx-) are removed.
 *
 * @param string $key             Module key (ARNSMESU_Admin::SITE_MODULES) or shared class folder (CLASS_FOLDERS).
 * @param bool   $delete_all_data Whether the administrator chose full cleanup.
 * @return void
 */
function arnsmesu_uninstall_site_module( $key, $delete_all_data ) {
	$list_file = __DIR__ . '/includes/' . $key . '/uninstall-list.php';
	if ( ! is_file( $list_file ) ) {
		return;
	}
	$list = include $list_file;
	$list = is_array( $list ) ? $list : array();

	foreach ( arnsmesu_uninstall_names( $list, 'cron' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	foreach ( arnsmesu_uninstall_names( $list, 'temp_options' ) as $option_name ) {
		delete_option( $option_name );
		delete_transient( $option_name );
	}
	arnsmesu_uninstall_temp_prefixes( $list );
	if ( ! $delete_all_data ) {
		return;
	}

	arnsmesu_uninstall_module_data( $list );
	if ( isset( $list['shared'] ) && is_array( $list['shared'] ) && ! is_file( WP_PLUGIN_DIR . '/arn-vendix/arn-vendix.php' ) ) {
		arnsmesu_uninstall_module_data( $list['shared'] );
	}
}

/**
 * Removes the options and transients (with their timeouts) whose names start with a prefix of the
 * "temp_option_prefixes" of a module's uninstall list. A prefix is used only when it is arnsmesu_
 * and at least three more characters, never as a wildcard of the list.
 *
 * @param array $list The list.
 * @return void
 */
function arnsmesu_uninstall_temp_prefixes( array $list ) {
	global $wpdb;

	foreach ( isset( $list['temp_option_prefixes'] ) && is_array( $list['temp_option_prefixes'] ) ? $list['temp_option_prefixes'] : array() as $prefix ) {
		if ( ! is_string( $prefix ) || 1 !== preg_match( '/^arnsmesu_[a-z0-9_]{3,}$/D', $prefix ) ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall removes the plugin's own temporary options by a validated prefix; there is no API for a prefix.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%', $wpdb->esc_like( '_transient_' . $prefix ) . '%', $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%' ) );
		wp_cache_delete( 'alloptions', 'options' );
	}
}

/**
 * The full cleanup groups of a module's uninstall list (arnsmesu_uninstall_site_module()).
 *
 * @param array $list The list, or its "shared" part.
 * @return void
 */
function arnsmesu_uninstall_module_data( array $list ) {
	global $wpdb;

	if ( ! empty( $list['order_meta'] ) && is_array( $list['order_meta'] ) ) {
		require_once __DIR__ . '/includes/uninstall-order-meta.php';
		arnsmesu_uninstall_order_meta( $list['order_meta'] );
	}

	foreach ( arnsmesu_uninstall_names( $list, 'options' ) as $option_name ) {
		delete_option( $option_name );
	}
	foreach ( arnsmesu_uninstall_names( $list, 'tables' ) as $table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The module's own table, removed on uninstall only.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
	}
	foreach ( arnsmesu_uninstall_names( $list, 'user_options' ) as $user_option ) {
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . $user_option, '', true );
	}
	foreach ( arnsmesu_uninstall_names( $list, 'user_meta' ) as $user_meta_key ) {
		delete_metadata( 'user', 0, $user_meta_key, '', true );
	}
	// The module's roles (kept in the site's roles option). remove_role() leaves the role in the capabilities of the
	// users who have it, where it would count again once a role of that name came back; so every user loses it first,
	// while it still exists (WP_User::remove_role() needs that). A user who had no other role keeps the account without
	// a role on this site. Users already done are left out of the next batch, so one that keeps it is not asked again.
	foreach ( arnsmesu_uninstall_names( $list, 'roles' ) as $role ) {
		if ( ! get_role( $role ) ) {
			continue;
		}
		$done = array();
		do {
			$user_ids = get_users(
				array(
					'role'    => $role,
					'exclude' => $done,
					'fields'  => 'ID',
					'orderby' => 'ID',
					'number'  => 100,
				)
			);
			foreach ( $user_ids as $user_id ) {
				$done[] = (int) $user_id;
				$user   = new WP_User( (int) $user_id );
				$user->remove_role( $role );
			}
		} while ( ! empty( $user_ids ) );
		remove_role( $role );
	}
	foreach ( arnsmesu_uninstall_names( $list, 'post_meta' ) as $post_meta_key ) {
		delete_post_meta_by_key( $post_meta_key );
	}
	// Terms of the module's own taxonomies: the taxonomy is not registered while the plugin uninstalls (wp_delete_term()
	// refuses it), so the rows are found in the tables. Each term loses its links to posts and its row of the taxonomy;
	// the term itself and its meta go only when no other taxonomy still uses it (a term shared before WordPress 4.2).
	// Each batch starts after the last row, so a row that cannot be deleted is not asked for again.
	foreach ( arnsmesu_uninstall_names( $list, 'taxonomies' ) as $taxonomy ) {
		$last_id = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The terms of the module's own taxonomy, removed on uninstall only.
			$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND term_taxonomy_id > %d ORDER BY term_taxonomy_id ASC LIMIT 100", $taxonomy, $last_id ) );
			$term_ids = array();
			foreach ( $rows as $row ) {
				$last_id = (int) $row->term_taxonomy_id;
				$term_id = (int) $row->term_id;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An unregistered taxonomy, removed on uninstall only.
				$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => $last_id ), array( '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An unregistered taxonomy, removed on uninstall only.
				$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => $last_id ), array( '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Whether another taxonomy still uses the term.
				if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $term_id ) ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An unregistered taxonomy, removed on uninstall only.
					$wpdb->delete( $wpdb->termmeta, array( 'term_id' => $term_id ), array( '%d' ) );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An unregistered taxonomy, removed on uninstall only.
					$wpdb->delete( $wpdb->terms, array( 'term_id' => $term_id ), array( '%d' ) );
					wp_cache_delete( $term_id, 'term_meta' );
				}
				$term_ids[] = $term_id;
			}
			if ( $term_ids ) {
				clean_term_cache( $term_ids, $taxonomy );
			}
		} while ( ! empty( $rows ) );
		// The kept hierarchy of the taxonomy (WordPress removes it only while the taxonomy is registered) and its default term.
		delete_option( $taxonomy . '_children' );
		delete_option( 'default_term_' . $taxonomy );
	}
	foreach ( arnsmesu_uninstall_folders( $list ) as $folder ) {
		arnsmesu_uninstall_remove_folder( $folder );
	}
}

/**
 * The "folders" of a module's uninstall list that exist on this site: names directly under the
 * uploads folder with this plugin's prefixes (arnsmesu-, or arnvx- for a folder shared with Vendix).
 *
 * @param array $list The list, or its "shared" part.
 * @return string[] Full paths.
 */
function arnsmesu_uninstall_folders( array $list ) {
	$uploads = wp_get_upload_dir();
	if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
		return array();
	}
	$folders = array();
	foreach ( isset( $list['folders'] ) && is_array( $list['folders'] ) ? $list['folders'] : array() as $name ) {
		if ( ! is_string( $name ) || 1 !== preg_match( '/^(?:arnsmesu|arnvx)-[a-z0-9\-]+$/', $name ) ) {
			continue;
		}
		$folder = untrailingslashit( $uploads['basedir'] ) . '/' . $name;
		if ( is_dir( $folder ) && ! is_link( $folder ) ) {
			$folders[] = $folder;
		}
	}
	return $folders;
}

/**
 * Removes a module's own folder with everything in it.
 *
 * @param string $folder Full path (arnsmesu_uninstall_folders()).
 * @return void
 */
function arnsmesu_uninstall_remove_folder( $folder ) {
	$root = realpath( $folder );
	if ( false === $root ) {
		return;
	}
	arnsmesu_uninstall_empty_folder( $root, $root );
	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The module's own folder, now empty.
	@rmdir( $root );
}

/**
 * Empties a folder of a module, child first. An entry whose real path is not inside the module's
 * folder (a link, or a Windows junction, which PHP does not report as a link) is removed as an
 * entry only and never followed, so nothing outside the folder is touched.
 *
 * @param string $dir  Folder to empty (a real path).
 * @param string $root The module's folder (a real path).
 * @return void
 */
function arnsmesu_uninstall_empty_folder( $dir, $root ) {
	$names = scandir( $dir );
	foreach ( is_array( $names ) ? $names : array() as $name ) {
		if ( '.' === $name || '..' === $name ) {
			continue;
		}
		$path = $dir . DIRECTORY_SEPARATOR . $name;
		$real = realpath( $path );
		if ( is_link( $path ) || false === $real || 0 !== strpos( $real, $root . DIRECTORY_SEPARATOR ) ) {
			// unlink() removes a link to a file, rmdir() a link or junction to a folder (not the folder it points to).
			wp_delete_file( $path );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removes the entry only.
			@rmdir( $path );
			continue;
		}
		if ( is_dir( $path ) ) {
			arnsmesu_uninstall_empty_folder( $path, $root );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- A folder inside the module's own folder, emptied first.
			@rmdir( $path );
		} else {
			wp_delete_file( $path );
		}
	}
}

/**
 * The names of one group of a module's uninstall list that carry this plugin's prefixes.
 *
 * @param array  $list  The list (uninstall-list.php).
 * @param string $group Group name.
 * @return string[]
 */
function arnsmesu_uninstall_names( array $list, $group ) {
	$names = array();
	foreach ( isset( $list[ $group ] ) && is_array( $list[ $group ] ) ? $list[ $group ] : array() as $name ) {
		if ( is_string( $name ) && 1 === preg_match( '/^_?(?:arnsmesu|arnvx)_[a-z0-9_]+$/', $name ) ) {
			$names[] = $name;
		}
	}
	return $names;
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
