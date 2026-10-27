<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Transactional attachment rename, reference update and rollback. */
final class ARNSMESU_Media_Transaction {
	const HISTORY_META = '_arnsmesu_media_history';
	const ORIGINAL_META = '_arnsmesu_media_original_state';

	/** Return the initialized WordPress filesystem abstraction. */
	private static function filesystem() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! WP_Filesystem() || ! is_object( $wp_filesystem ) ) {
			return new WP_Error( 'filesystem_unavailable', __( 'WordPress could not initialize the filesystem.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $wp_filesystem;
	}

	/** Move a local media file without bypassing the WordPress filesystem API. */
	private static function move_file( $from, $to ) {
		$filesystem = self::filesystem();
		return ! is_wp_error( $filesystem ) && $filesystem->move( $from, $to, false );
	}

	/** Determine whether WordPress can write to a media directory. */
	private static function directory_is_writable( $directory ) {
		$filesystem = self::filesystem();
		return ! is_wp_error( $filesystem ) && $filesystem->is_writable( $directory );
	}

	public static function preview( $attachment_id, $input ) {
		$post = get_post( $attachment_id ); if ( ! $post || 'attachment' !== $post->post_type ) { return new WP_Error( 'invalid_attachment', __( 'Invalid media attachment.', 'arn-smart-site-utilities-for-elementor' ) ); }
		$file = get_attached_file( $attachment_id ); $current_name = $file ? wp_basename( $file ) : '';
		$extension = strtolower( pathinfo( $current_name, PATHINFO_EXTENSION ) );
		$base = sanitize_title( $input['filename_base'] ?? pathinfo( $current_name, PATHINFO_FILENAME ) ); if ( ! $base ) { $base = 'media-' . $attachment_id; }
		$new_name = $extension ? $base . '.' . $extension : $base;
		$is_image = 0 === strpos( (string) $post->post_mime_type, 'image/' );
		return array(
			'attachment_id' => $attachment_id, 'current_filename' => $current_name, 'filename' => sanitize_file_name( $new_name ), 'filename_base' => $base,
			'title' => sanitize_text_field( $input['title'] ?? $post->post_title ), 'slug' => sanitize_title( $input['slug'] ?? $base ),
			'alt_text' => $is_image ? sanitize_text_field( $input['alt_text'] ?? get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) : '',
			'rename_file' => ! empty( $input['rename_file'] ), 'update_title' => ! empty( $input['update_title'] ), 'update_slug' => ! empty( $input['update_slug'] ), 'update_alt' => $is_image && ! empty( $input['update_alt'] ),
			'file_available' => $file && file_exists( $file ) && self::directory_is_writable( dirname( $file ) ), 'mime_type' => $post->post_mime_type,
		);
	}

	public static function apply( $attachment_id, $input ) {
		$preview = self::preview( $attachment_id, $input ); if ( is_wp_error( $preview ) ) { return $preview; }
		$post = get_post( $attachment_id ); $file = get_attached_file( $attachment_id ); $old_url = wp_get_attachment_url( $attachment_id ); $old_meta = wp_get_attachment_metadata( $attachment_id ); $old_backup = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );
		$state = array( 'title' => $post->post_title, 'slug' => $post->post_name, 'alt' => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ), 'file' => $file, 'url' => $old_url, 'metadata' => $old_meta, 'backup_sizes' => $old_backup );
		// update_post_meta() unslashes the value: without wp_slash() Windows paths and texts lose their backslashes.
		if ( ! get_post_meta( $attachment_id, self::ORIGINAL_META, true ) ) { update_post_meta( $attachment_id, self::ORIGINAL_META, wp_slash( $state ) ); }

		$file_map = array(); $url_map = array(); $new_meta = $old_meta; $new_backup = $old_backup; $new_file = $file;
		if ( $preview['rename_file'] && $preview['filename'] !== $preview['current_filename'] ) {
			if ( ! $preview['file_available'] ) { return new WP_Error( 'file_unavailable', __( 'The media file is missing or its directory is not writable.', 'arn-smart-site-utilities-for-elementor' ) ); }
			$directory = dirname( $file ); $unique = wp_unique_filename( $directory, $preview['filename'] ); $new_file = path_join( $directory, $unique );
			$file_map[ $file ] = $new_file; $old_stem = pathinfo( $file, PATHINFO_FILENAME ); $new_stem = pathinfo( $new_file, PATHINFO_FILENAME );
			if ( is_array( $old_meta ) && ! empty( $old_meta['sizes'] ) ) {
				foreach ( $old_meta['sizes'] as $size => $size_data ) {
					if ( empty( $size_data['file'] ) ) { continue; }
					$old_size = path_join( $directory, $size_data['file'] ); if ( ! file_exists( $old_size ) ) { continue; }
					$old_size_stem = pathinfo( $size_data['file'], PATHINFO_FILENAME ); $suffix = 0 === strpos( $old_size_stem, $old_stem ) ? substr( $old_size_stem, strlen( $old_stem ) ) : '-' . sanitize_key( $size );
					$size_ext = pathinfo( $size_data['file'], PATHINFO_EXTENSION ); $new_size_name = wp_unique_filename( $directory, $new_stem . $suffix . ( $size_ext ? '.' . $size_ext : '' ) );
					$file_map[ $old_size ] = path_join( $directory, $new_size_name ); $new_meta['sizes'][ $size ]['file'] = $new_size_name;
				}
			}
			if ( is_array( $old_meta ) && ! empty( $old_meta['original_image'] ) ) {
				$old_original = path_join( $directory, $old_meta['original_image'] );
				if ( file_exists( $old_original ) ) { $original_ext = pathinfo( $old_meta['original_image'], PATHINFO_EXTENSION ); $new_original_name = wp_unique_filename( $directory, $new_stem . '-original' . ( $original_ext ? '.' . $original_ext : '' ) ); $file_map[ $old_original ] = path_join( $directory, $new_original_name ); $new_meta['original_image'] = $new_original_name; }
			}
			if ( is_array( $old_backup ) ) {
				foreach ( $old_backup as $backup_key => $backup_data ) { if ( empty( $backup_data['file'] ) ) { continue; } $old_backup_file = path_join( $directory, $backup_data['file'] ); if ( ! file_exists( $old_backup_file ) || isset( $file_map[ $old_backup_file ] ) ) { continue; } $backup_ext = pathinfo( $backup_data['file'], PATHINFO_EXTENSION ); $new_backup_name = wp_unique_filename( $directory, $new_stem . '-' . sanitize_key( $backup_key ) . ( $backup_ext ? '.' . $backup_ext : '' ) ); $file_map[ $old_backup_file ] = path_join( $directory, $new_backup_name ); $new_backup[ $backup_key ]['file'] = $new_backup_name; }
			}
			$targets = array_values( $file_map );
			if ( count( $targets ) !== count( array_unique( $targets ) ) ) { return new WP_Error( 'rename_collision', __( 'Two generated media files resolved to the same target name.', 'arn-smart-site-utilities-for-elementor' ) ); }
			foreach ( $file_map as $from => $to ) {
				if ( ! file_exists( $from ) || ( file_exists( $to ) && $from !== $to ) ) {
					/* translators: %s: media filename. */
					return new WP_Error( 'rename_collision', sprintf( __( 'Cannot rename media because %s is missing or its target already exists.', 'arn-smart-site-utilities-for-elementor' ), wp_basename( $from ) ) );
				}
			}
			$moved = array();
			foreach ( $file_map as $from => $to ) {
				if ( ! self::move_file( $from, $to ) ) {
					foreach ( array_reverse( $moved, true ) as $moved_from => $moved_to ) { self::move_file( $moved_to, $moved_from ); }
					/* translators: %s: media filename. */
					return new WP_Error( 'rename_failed', sprintf( __( 'Could not rename %s.', 'arn-smart-site-utilities-for-elementor' ), wp_basename( $from ) ) );
				}
				$moved[ $from ] = $to;
			}
			if ( is_array( $new_meta ) && isset( $new_meta['file'] ) ) { $new_meta['file'] = _wp_relative_upload_path( $new_file ); }
			if ( false === update_attached_file( $attachment_id, $new_file ) || ( is_array( $new_meta ) && false === wp_update_attachment_metadata( $attachment_id, $new_meta ) ) ) {
				foreach ( array_reverse( $file_map, true ) as $from => $to ) { if ( file_exists( $to ) ) { self::move_file( $to, $from ); } }
				update_attached_file( $attachment_id, $file ); if ( is_array( $old_meta ) ) { wp_update_attachment_metadata( $attachment_id, $old_meta ); } if ( is_array( $old_backup ) ) { update_post_meta( $attachment_id, '_wp_attachment_backup_sizes', $old_backup ); }
				return new WP_Error( 'metadata_failed', __( 'WordPress attachment metadata could not be updated.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			if ( is_array( $new_backup ) ) { update_post_meta( $attachment_id, '_wp_attachment_backup_sizes', $new_backup ); }
			$new_url = wp_get_attachment_url( $attachment_id ); if ( $old_url && $new_url ) { $url_map[ $old_url ] = $new_url; }
			$old_url_dir = $old_url ? trailingslashit( dirname( $old_url ) ) : ''; $new_url_dir = $new_url ? trailingslashit( dirname( $new_url ) ) : '';
			foreach ( $file_map as $from => $to ) { if ( $old_url_dir && $new_url_dir ) { $url_map[ $old_url_dir . wp_basename( $from ) ] = $new_url_dir . wp_basename( $to ); } }
		}

		$post_update = array( 'ID' => $attachment_id ); if ( $preview['update_title'] ) { $post_update['post_title'] = $preview['title']; } if ( $preview['update_slug'] ) { $post_update['post_name'] = $preview['slug']; }
		if ( count( $post_update ) > 1 ) { $updated = wp_update_post( wp_slash( $post_update ), true ); if ( is_wp_error( $updated ) ) { self::rollback_files_only( $attachment_id, $file_map, $state ); return $updated; } }
		if ( $preview['update_alt'] ) { update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $preview['alt_text'] ) ); }
		$references = $url_map ? self::replace_references( $url_map, $attachment_id ) : array();
		if ( is_wp_error( $references ) ) { self::rollback_files_only( $attachment_id, $file_map, $state ); return $references; }
		$companions = array_merge( self::move_companion_variants( $file_map ), self::move_side_files( $file_map ) );

		$change = array( 'id' => wp_generate_uuid4(), 'time' => current_time( 'mysql', true ), 'user_id' => get_current_user_id(), 'before' => $state, 'after' => array( 'title' => get_the_title( $attachment_id ), 'slug' => get_post_field( 'post_name', $attachment_id ), 'alt' => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ), 'file' => $new_file, 'url' => wp_get_attachment_url( $attachment_id ), 'metadata' => wp_get_attachment_metadata( $attachment_id ), 'backup_sizes' => get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true ) ), 'file_map' => $file_map, 'url_map' => $url_map, 'references' => $references, 'companions' => $companions );
		$history = get_post_meta( $attachment_id, self::HISTORY_META, true ); $history = is_array( $history ) ? $history : array(); $history[] = $change; if ( count( $history ) > 20 ) { $history = array_slice( $history, -20 ); }
		update_post_meta( $attachment_id, self::HISTORY_META, wp_slash( $history ) ); update_post_meta( $attachment_id, '_arnsmesu_media_last_change_id', $change['id'] );
		do_action( 'arnsmesu_media_renamed', $attachment_id, $change );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WebPix owns this optional cross-plugin compatibility hook.
		if ( has_action( 'arn_webpix_attachment_renamed' ) ) { do_action( 'arn_webpix_attachment_renamed', $attachment_id, $change['url_map'], $change['file_map'] ); }
		return array( 'change_id' => $change['id'], 'filename' => wp_basename( $new_file ), 'url' => wp_get_attachment_url( $attachment_id ), 'references_updated' => count( $references ) );
	}

	public static function rollback( $attachment_id ) {
		$history = get_post_meta( $attachment_id, self::HISTORY_META, true ); if ( ! is_array( $history ) || ! $history ) { return new WP_Error( 'nothing_to_restore', __( 'No Site Utilities media change is available to restore.', 'arn-smart-site-utilities-for-elementor' ) ); }
		$change = end( $history ); $file_map = isset( $change['file_map'] ) ? (array) $change['file_map'] : array();
		foreach ( $file_map as $old => $new ) {
			if ( file_exists( $old ) ) {
				/* translators: %s: media filename. */
				return new WP_Error( 'restore_collision', sprintf( __( 'Cannot restore because %s already exists.', 'arn-smart-site-utilities-for-elementor' ), wp_basename( $old ) ) );
			}
			if ( ! file_exists( $new ) ) {
				/* translators: %s: media filename. */
				return new WP_Error( 'restore_missing', sprintf( __( 'Cannot restore because %s is missing.', 'arn-smart-site-utilities-for-elementor' ), wp_basename( $new ) ) );
			}
		}
		$restored = array();
		foreach ( array_reverse( $file_map, true ) as $old => $new ) {
			if ( ! self::move_file( $new, $old ) ) {
				foreach ( $restored as $restored_old => $restored_new ) { self::move_file( $restored_old, $restored_new ); }
				/* translators: %s: media filename. */
				return new WP_Error( 'restore_failed', sprintf( __( 'Could not restore %s.', 'arn-smart-site-utilities-for-elementor' ), wp_basename( $old ) ) );
			}
			$restored[ $old ] = $new;
		}
		$before = $change['before']; if ( ! empty( $before['file'] ) ) { update_attached_file( $attachment_id, $before['file'] ); } if ( is_array( $before['metadata'] ?? null ) ) { wp_update_attachment_metadata( $attachment_id, $before['metadata'] ); } if ( is_array( $before['backup_sizes'] ?? null ) ) { update_post_meta( $attachment_id, '_wp_attachment_backup_sizes', $before['backup_sizes'] ); }
		wp_update_post( wp_slash( array( 'ID' => $attachment_id, 'post_title' => $before['title'], 'post_name' => $before['slug'] ) ) ); update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $before['alt'] ) );
		if ( ! empty( $change['url_map'] ) ) { self::replace_references( array_flip( $change['url_map'] ), $attachment_id ); }
		self::restore_companion_variants( isset( $change['companions'] ) ? (array) $change['companions'] : array() );
		array_pop( $history ); update_post_meta( $attachment_id, self::HISTORY_META, wp_slash( $history ) ); if ( $history ) { $last = end( $history ); update_post_meta( $attachment_id, '_arnsmesu_media_last_change_id', $last['id'] ); } else { delete_post_meta( $attachment_id, '_arnsmesu_media_last_change_id' ); }
		do_action( 'arnsmesu_media_rollback', $attachment_id, $change );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WebPix owns this optional cross-plugin compatibility hook.
		if ( has_action( 'arn_webpix_attachment_renamed' ) ) { do_action( 'arn_webpix_attachment_renamed', $attachment_id, array_flip( (array) $change['url_map'] ), array_flip( (array) $change['file_map'] ) ); }
		return array( 'restored' => true, 'filename' => wp_basename( $before['file'] ) );
	}

	/** Restore every recorded Site Utilities transaction until the original state is reached. */
	public static function restore_original( $attachment_id ) {
		$steps = 0; $last = null;
		while ( $steps < 20 ) {
			$history = get_post_meta( $attachment_id, self::HISTORY_META, true );
			if ( ! is_array( $history ) || ! $history ) { break; }
			$last = self::rollback( $attachment_id );
			if ( is_wp_error( $last ) ) { return $last; }
			$steps++;
		}
		if ( 0 === $steps ) { return new WP_Error( 'nothing_to_restore', __( 'No Site Utilities media change is available to restore.', 'arn-smart-site-utilities-for-elementor' ) ); }
		delete_post_meta( $attachment_id, self::ORIGINAL_META );
		return array( 'restored' => true, 'steps' => $steps, 'filename' => $last['filename'] );
	}

	/**
	 * WebPix keeps WebP/AVIF copies named after each source file (for example
	 * uploads/arn-nextgen/webp/2026/09/photo-300x200.webp) and finds them by
	 * that name. When a media file is renamed, move those copies with it: they
	 * keep being served without reconversion, WebPix's "converted" flag stays
	 * true, and no orphan copies are left behind. WebPix's own path helper is
	 * used so every location it knows (arn-nextgen and legacy folders) is
	 * covered. Skipped when WebPix is not active, or when WebPix handles the
	 * rename itself through the arn_webpix_attachment_renamed hook.
	 *
	 * @return array<string,string> Moved copies, old path => new path (kept for rollback).
	 */
	private static function move_companion_variants( $file_map ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WebPix owns this optional cross-plugin compatibility hook.
		if ( ! $file_map || ! function_exists( 'arn_webpix_candidate_variant_paths' ) || has_action( 'arn_webpix_attachment_renamed' ) ) { return array(); }
		$moved = array();
		foreach ( $file_map as $from => $to ) {
			foreach ( array( 'webp', 'avif' ) as $format ) {
				// Both lists come from the same patterns in the same order, so index i of one matches index i of the other.
				$old_paths = array_values( (array) arn_webpix_candidate_variant_paths( (string) $from, $format ) );
				$new_paths = array_values( (array) arn_webpix_candidate_variant_paths( (string) $to, $format ) );
				if ( count( $old_paths ) !== count( $new_paths ) ) { continue; }
				foreach ( $old_paths as $index => $old_path ) {
					$new_path = $new_paths[ $index ];
					if ( ! is_string( $old_path ) || ! is_string( $new_path ) || ! file_exists( $old_path ) || file_exists( $new_path ) ) { continue; }
					if ( ! is_dir( dirname( $new_path ) ) ) { wp_mkdir_p( dirname( $new_path ) ); }
					if ( self::move_file( $old_path, $new_path ) ) { $moved[ $old_path ] = $new_path; }
				}
				delete_transient( 'arn_webpix_locate_' . md5( wp_normalize_path( (string) $from ) . '|' . $format ) );
				delete_transient( 'arn_webpix_locate_' . md5( wp_normalize_path( (string) $to ) . '|' . $format ) );
			}
		}
		self::update_companion_index( $moved );
		return $moved;
	}

	/**
	 * LiteSpeed Cache keeps its WebP and AVIF copies next to each image, named
	 * after the whole file name (photo.jpg.webp, photo-300x188.jpg.avif), and
	 * serves a copy only while the image has that name. When a media file is
	 * renamed, move those side files with it, so the copies keep being served
	 * and none is left behind under the old name. Nothing happens for a file
	 * without a side file, and a file already under the new name is never
	 * overwritten.
	 *
	 * @return array<string,string> Moved side files, old path => new path (kept for rollback).
	 */
	private static function move_side_files( $file_map ) {
		$moved = array();
		foreach ( $file_map as $from => $to ) {
			foreach ( array( 'webp', 'avif' ) as $format ) {
				$old_path = $from . '.' . $format;
				$new_path = $to . '.' . $format;
				if ( ! file_exists( $old_path ) || file_exists( $new_path ) ) {
					continue;
				}
				if ( self::move_file( $old_path, $new_path ) ) {
					$moved[ $old_path ] = $new_path;
				}
			}
		}
		return $moved;
	}

	/** Moves WebPix copies and LiteSpeed side files back when a rename is undone. */
	private static function restore_companion_variants( $companions ) {
		if ( ! $companions ) { return; }
		$restored = array();
		foreach ( $companions as $old_path => $new_path ) {
			if ( is_string( $old_path ) && is_string( $new_path ) && file_exists( $new_path ) && ! file_exists( $old_path ) && self::move_file( $new_path, $old_path ) ) { $restored[ $new_path ] = $old_path; }
		}
		foreach ( array_keys( $companions ) as $path ) {
			foreach ( array( 'webp', 'avif' ) as $format ) { delete_transient( 'arn_webpix_locate_' . md5( wp_normalize_path( (string) $path ) . '|' . $format ) ); }
		}
		self::update_companion_index( $restored );
	}

	/** Keeps WebPix's generated-files table pointing at the moved copies. */
	private static function update_companion_index( $moves ) {
		if ( ! $moves ) { return; }
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WebPix's own table; one prepared update per moved file.
		global $wpdb;
		$table = $wpdb->prefix . 'arn_webpix_files';
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) { return; }
		foreach ( $moves as $from => $to ) {
			$wpdb->update( $table, array( 'file_path' => (string) $to ), array( 'file_path' => (string) $from ), array( '%s' ), array( '%s' ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	private static function rollback_files_only( $attachment_id, $file_map, $state ) {
		foreach ( array_reverse( $file_map, true ) as $old => $new ) { if ( file_exists( $new ) && ! file_exists( $old ) ) { self::move_file( $new, $old ); } }
		if ( ! empty( $state['file'] ) ) { update_attached_file( $attachment_id, $state['file'] ); } if ( is_array( $state['metadata'] ?? null ) ) { wp_update_attachment_metadata( $attachment_id, $state['metadata'] ); } if ( is_array( $state['backup_sizes'] ?? null ) ) { update_post_meta( $attachment_id, '_wp_attachment_backup_sizes', $state['backup_sizes'] ); }
		wp_update_post( wp_slash( array( 'ID' => $attachment_id, 'post_title' => $state['title'], 'post_name' => $state['slug'] ) ) ); update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $state['alt'] ) );
	}

	private static function replace_references( $map, $attachment_id ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This user-triggered rename transaction must locate current URL references across content and serialized metadata. Every value is prepared and affected caches are explicitly invalidated or updated through WordPress APIs.
		global $wpdb; if ( ! $map ) { return array(); }
		$expanded_map = $map;
		foreach ( $map as $old => $new ) {
			$escaped_old = str_replace( '/', '\\/', $old );
			$escaped_new = str_replace( '/', '\\/', $new );
			if ( $escaped_old !== $old ) { $expanded_map[ $escaped_old ] = $escaped_new; }
		}
		$expanded_map = apply_filters( 'arnsmesu_media_reference_map', $expanded_map, $attachment_id );
		$changes = array(); $needles = array_keys( $expanded_map );
		$post_ids = array(); foreach ( $needles as $needle ) { $like = '%' . $wpdb->esc_like( $needle ) . '%'; $post_ids = array_merge( $post_ids, $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s", $like ) ) ); }
		foreach ( array_unique( array_map( 'absint', $post_ids ) ) as $post_id ) { $old = (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID=%d", $post_id ) ); $new = strtr( $old, $expanded_map ); if ( $new !== $old ) { $wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $post_id ), array( '%s' ), array( '%d' ) ); clean_post_cache( $post_id ); $changes[] = array( 'type' => 'post_content', 'id' => $post_id ); } }

		$meta_ids = array(); foreach ( $needles as $needle ) { $like = '%' . $wpdb->esc_like( $needle ) . '%'; $meta_ids = array_merge( $meta_ids, $wpdb->get_col( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like ) ) ); }
		$skip = array( '_wp_attached_file', '_wp_attachment_metadata', self::HISTORY_META, self::ORIGINAL_META );
		foreach ( array_unique( array_map( 'absint', $meta_ids ) ) as $meta_id ) { $row = $wpdb->get_row( $wpdb->prepare( "SELECT post_id,meta_key,meta_value FROM {$wpdb->postmeta} WHERE meta_id=%d", $meta_id ), ARRAY_A ); if ( ! $row || in_array( $row['meta_key'], $skip, true ) || (int) $row['post_id'] === (int) $attachment_id ) { continue; } $value = maybe_unserialize( $row['meta_value'] ); $new_value = self::replace_recursive( $value, $expanded_map ); if ( $new_value !== $value ) { update_metadata_by_mid( 'post', $meta_id, $new_value ); $changes[] = array( 'type' => 'postmeta', 'id' => $meta_id ); } }

		// Global options (widgets, theme mods, etc.) are site-wide configuration, not content
		// the current user necessarily owns, so only rewrite them for users who can manage options.
		if ( current_user_can( 'manage_options' ) ) {
			$option_names = apply_filters( 'arnsmesu_media_reference_option_names', array( 'sidebars_widgets', 'theme_mods_' . get_option( 'stylesheet' ) ), $map, $attachment_id );
			foreach ( array_unique( array_filter( array_map( 'sanitize_key', (array) $option_names ) ) ) as $name ) { $value = get_option( $name, null ); if ( null === $value ) { continue; } $new_value = self::replace_recursive( $value, $expanded_map ); if ( $new_value !== $value ) { update_option( $name, $new_value ); $changes[] = array( 'type' => 'option', 'id' => $name ); } }
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $changes;
	}

	private static function replace_recursive( $value, $map ) { if ( is_string( $value ) ) { return strtr( $value, $map ); } if ( is_array( $value ) ) { foreach ( $value as $key => $item ) { $value[ $key ] = self::replace_recursive( $item, $map ); } } elseif ( is_object( $value ) ) { foreach ( get_object_vars( $value ) as $key => $item ) { $value->{$key} = self::replace_recursive( $item, $map ); } } return $value; }
}
