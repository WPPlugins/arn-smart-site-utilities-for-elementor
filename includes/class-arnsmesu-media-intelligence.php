<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Media inventory, AI preview, batch application and restore controller.
 * The list is the "Media Library" tab of the AI Media page; it has no menu entry of its own.
 */
final class ARNSMESU_Media_Intelligence {
	const PAGE = 'arn-smart-site-utilities-for-elementor-media';

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_arnsmesu_media_suggest', array( __CLASS__, 'ajax_suggest' ) );
		add_action( 'wp_ajax_arnsmesu_media_apply', array( __CLASS__, 'ajax_apply' ) );
		add_action( 'wp_ajax_arnsmesu_media_rollback', array( __CLASS__, 'ajax_rollback' ) );
		add_action( 'add_attachment', array( __CLASS__, 'schedule_auto_alt' ) );
		add_action( 'arnsmesu_media_auto_alt', array( __CLASS__, 'run_auto_alt' ) );
	}

	public static function enqueue_assets( $hook ) {
		// The submenu hook starts with the menu title, so only the page part is compared.
		// While ARN WebPix Pro owns media work the AI Media page shows only a link to WebPix.
		$page_suffix = '_page_' . self::PAGE;
		if ( substr( (string) $hook, -strlen( $page_suffix ) ) !== $page_suffix || ARNSMESU_AI_Media::webpix_owns_media() ) { return; }
		wp_enqueue_style( 'arnsmesu-media-intelligence', ARNSMESU_URL . 'assets/css/media-intelligence.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( 'arnsmesu-media-intelligence', ARNSMESU_URL . 'assets/js/media-intelligence.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script( 'arnsmesu-media-intelligence', 'arnsmesuMedia', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'arnsmesu_media_intelligence' ),
			'i18n' => array( 'working' => __( 'Working…', 'arn-smart-site-utilities-for-elementor' ), 'previewed' => __( 'Preview ready', 'arn-smart-site-utilities-for-elementor' ), 'applied' => __( 'Applied', 'arn-smart-site-utilities-for-elementor' ), 'restored' => __( 'Original state restored', 'arn-smart-site-utilities-for-elementor' ), 'failed' => __( 'Operation failed.', 'arn-smart-site-utilities-for-elementor' ), 'select' => __( 'Select at least one media item.', 'arn-smart-site-utilities-for-elementor' ), 'confirmApply' => __( 'Apply the previewed changes to selected media?', 'arn-smart-site-utilities-for-elementor' ), 'confirmRestore' => __( 'Restore the original filename, title, slug and alt text recorded before Site Utilities changes?', 'arn-smart-site-utilities-for-elementor' ) ),
		) );
	}

	/** True when the page was opened from the library's own filters or pagination. */
	public static function library_requested() {
		foreach ( array( 'media_type', 'media_status', 's', 'paged' ) as $key ) {
			if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab choice.
				return true;
			}
		}
		return false;
	}

	/** The "Media Library" tab of the AI Media page. The caller handles the ARN WebPix case. */
	public static function render_library() {
		if ( ! current_user_can( 'upload_files' ) ) { return; }
		$type = isset( $_GET['media_type'] ) ? sanitize_key( wp_unslash( $_GET['media_type'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$status = isset( $_GET['media_status'] ) ? sanitize_key( wp_unslash( $_GET['media_status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$paged = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- These explicit admin filters are opt-in and the paginated result is limited to 40 attachments.
		$args = array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 40, 'paged' => $paged, 'orderby' => 'date', 'order' => 'DESC', 's' => $search );
		if ( in_array( $type, array( 'image', 'video', 'audio', 'application' ), true ) ) { $args['post_mime_type'] = $type; }
		if ( 'missing_alt' === $status ) { $args['post_mime_type'] = 'image'; $args['meta_query'] = array( 'relation' => 'OR', array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ), array( 'key' => '_wp_attachment_image_alt', 'value' => '', 'compare' => '=' ) ); }
		if ( 'generic_filename' === $status ) { $args['meta_query'] = array( array( 'key' => '_wp_attached_file', 'value' => '(^|/)(img|dsc|image|photo|screenshot|scan)[-_ ]?[0-9a-f-]*\\.[a-z0-9]+$', 'compare' => 'REGEXP' ) ); }
		if ( 'changed' === $status ) { $args['meta_query'] = array( array( 'key' => '_arnsmesu_media_last_change_id', 'compare' => 'EXISTS' ) ); }
		$query = new WP_Query( $args );
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		?>
		<div class="arnsmesu-media-admin" data-arnsmesu-media-screen>
			<p class="description"><?php esc_html_e( 'Preview filename, title, slug and image alt changes before applying them. Every physical rename is journaled and reversible.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<form method="get" class="arnsmesu-media-filters">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search media…', 'arn-smart-site-utilities-for-elementor' ); ?>">
				<select name="media_type"><option value="all"><?php esc_html_e( 'All file types', 'arn-smart-site-utilities-for-elementor' ); ?></option><?php foreach ( array( 'image' => __( 'Images', 'arn-smart-site-utilities-for-elementor' ), 'video' => __( 'Videos', 'arn-smart-site-utilities-for-elementor' ), 'audio' => __( 'Audio', 'arn-smart-site-utilities-for-elementor' ), 'application' => __( 'PDFs / documents', 'arn-smart-site-utilities-for-elementor' ) ) as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $type, $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
				<select name="media_status"><option value="all"><?php esc_html_e( 'All statuses', 'arn-smart-site-utilities-for-elementor' ); ?></option><option value="missing_alt" <?php selected( $status, 'missing_alt' ); ?>><?php esc_html_e( 'Missing alt', 'arn-smart-site-utilities-for-elementor' ); ?></option><option value="generic_filename" <?php selected( $status, 'generic_filename' ); ?>><?php esc_html_e( 'Generic filename', 'arn-smart-site-utilities-for-elementor' ); ?></option><option value="changed" <?php selected( $status, 'changed' ); ?>><?php esc_html_e( 'Changed by Site Utilities', 'arn-smart-site-utilities-for-elementor' ); ?></option></select>
				<button class="button"><?php esc_html_e( 'Filter', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</form>
			<div class="arnsmesu-media-tools">
				<button type="button" class="button" data-arnsmesu-batch-preview><?php esc_html_e( 'Generate Selected Previews', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" class="button button-primary" data-arnsmesu-batch-apply><?php esc_html_e( 'Apply Selected', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<label><?php esc_html_e( 'Replace words', 'arn-smart-site-utilities-for-elementor' ); ?> <input type="text" data-arnsmesu-replace-from placeholder="<?php esc_attr_e( 'Old text', 'arn-smart-site-utilities-for-elementor' ); ?>"> <input type="text" data-arnsmesu-replace-to placeholder="<?php esc_attr_e( 'New text', 'arn-smart-site-utilities-for-elementor' ); ?>"> <button type="button" class="button" data-arnsmesu-replace-preview><?php esc_html_e( 'Preview Replace', 'arn-smart-site-utilities-for-elementor' ); ?></button></label>
				<span data-arnsmesu-batch-status aria-live="polite"></span>
			</div>
			<div class="arnsmesu-media-table-wrap"><table class="widefat fixed striped arnsmesu-media-table"><thead><tr><td class="check-column"><input type="checkbox" data-arnsmesu-select-all></td><th><?php esc_html_e( 'Media', 'arn-smart-site-utilities-for-elementor' ); ?></th><th><?php esc_html_e( 'Current metadata', 'arn-smart-site-utilities-for-elementor' ); ?></th><th><?php esc_html_e( 'Preview / new values', 'arn-smart-site-utilities-for-elementor' ); ?></th><th><?php esc_html_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?></th></tr></thead><tbody>
			<?php if ( $query->have_posts() ) : while ( $query->have_posts() ) : $query->the_post(); $id = get_the_ID(); $post = get_post( $id ); $file = get_attached_file( $id ); $alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true ); $is_image = 0 === strpos( $post->post_mime_type, 'image/' ); $history = get_post_meta( $id, ARNSMESU_Media_Transaction::HISTORY_META, true ); ?>
			<tr data-arnsmesu-media-row data-id="<?php echo esc_attr( $id ); ?>">
				<th class="check-column"><input type="checkbox" value="<?php echo esc_attr( $id ); ?>" data-arnsmesu-select></th>
				<td><div class="arnsmesu-media-thumb"><?php echo $is_image ? wp_get_attachment_image( $id, array( 90, 90 ), true, array( 'alt' => '' ) ) : '<span>' . esc_html( strtoupper( pathinfo( $file, PATHINFO_EXTENSION ) ?: 'FILE' ) ) . '</span>'; ?></div><strong><?php echo esc_html( wp_basename( $file ) ); ?></strong><small>#<?php echo esc_html( $id ); ?> · <?php echo esc_html( $post->post_mime_type ); ?></small></td>
				<td><dl><dt><?php esc_html_e( 'Title', 'arn-smart-site-utilities-for-elementor' ); ?></dt><dd><?php echo esc_html( $post->post_title ); ?></dd><dt><?php esc_html_e( 'Slug', 'arn-smart-site-utilities-for-elementor' ); ?></dt><dd><?php echo esc_html( $post->post_name ); ?></dd><?php if ( $is_image ) : ?><dt><?php esc_html_e( 'Alt', 'arn-smart-site-utilities-for-elementor' ); ?></dt><dd class="<?php echo '' === $alt ? 'is-missing' : ''; ?>"><?php echo '' === $alt ? esc_html__( 'Missing', 'arn-smart-site-utilities-for-elementor' ) : esc_html( $alt ); ?></dd><?php endif; ?></dl></td>
				<td><div class="arnsmesu-media-preview-fields"><label><input type="checkbox" data-field-toggle="rename_file" checked> <?php esc_html_e( 'Filename', 'arn-smart-site-utilities-for-elementor' ); ?><input type="text" data-field="filename_base" value="<?php echo esc_attr( pathinfo( wp_basename( $file ), PATHINFO_FILENAME ) ); ?>"></label><label><input type="checkbox" data-field-toggle="update_title" checked> <?php esc_html_e( 'Title', 'arn-smart-site-utilities-for-elementor' ); ?><input type="text" data-field="title" value="<?php echo esc_attr( $post->post_title ); ?>"></label><label><input type="checkbox" data-field-toggle="update_slug" checked> <?php esc_html_e( 'Slug', 'arn-smart-site-utilities-for-elementor' ); ?><input type="text" data-field="slug" value="<?php echo esc_attr( $post->post_name ); ?>"></label><?php if ( $is_image ) : ?><label><input type="checkbox" data-field-toggle="update_alt" checked> <?php esc_html_e( 'Alt', 'arn-smart-site-utilities-for-elementor' ); ?><textarea data-field="alt_text" rows="2"><?php echo esc_textarea( $alt ); ?></textarea></label><?php endif; ?><small data-arnsmesu-row-note></small></div></td>
				<td><button type="button" class="button" data-arnsmesu-preview><?php esc_html_e( 'AI Preview', 'arn-smart-site-utilities-for-elementor' ); ?></button><button type="button" class="button button-primary" data-arnsmesu-apply><?php esc_html_e( 'Apply', 'arn-smart-site-utilities-for-elementor' ); ?></button><?php if ( is_array( $history ) && $history ) : ?><button type="button" class="button" data-arnsmesu-rollback><?php esc_html_e( 'Restore Original', 'arn-smart-site-utilities-for-elementor' ); ?></button><?php endif; ?></td>
			</tr>
			<?php endwhile; else : ?><tr><td colspan="5"><?php esc_html_e( 'No media matched these filters.', 'arn-smart-site-utilities-for-elementor' ); ?></td></tr><?php endif; wp_reset_postdata(); ?>
			</tbody></table></div>
			<?php $links = paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => max( 1, $query->max_num_pages ) ) ); if ( $links ) { echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>'; } ?>
		</div>
		<?php
	}

	private static function verify_ajax() {
		check_ajax_referer( 'arnsmesu_media_intelligence', 'nonce' ); $id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		// The list lives on the administrators' AI Media page: AI requests use the site's own AI key and a
		// rename rewrites references in other people's content, so both stay with administrators.
		if ( ! $id || ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $id ) ) { wp_send_json_error( array( 'message' => __( 'You cannot edit this media.', 'arn-smart-site-utilities-for-elementor' ) ), 403 ); }
		// Suggestions and file changes, including undo, belong to ARN WebPix Pro while it owns the media work.
		if ( ARNSMESU_AI_Media::webpix_owns_media() ) { wp_send_json_error( array( 'message' => __( 'ARN WebPix manages media AI on this site. Use WebPix → Media AI.', 'arn-smart-site-utilities-for-elementor' ) ), 409 ); }
		return $id;
	}

	public static function ajax_suggest() {
		$id = self::verify_ajax(); $suggestion = ARNSMESU_AI_Media::suggest( $id ); if ( is_wp_error( $suggestion ) ) { wp_send_json_error( array( 'message' => $suggestion->get_error_message() ) ); }
		update_post_meta( $id, '_arnsmesu_media_ai_suggestion', $suggestion ); update_post_meta( $id, '_arnsmesu_media_ai_provider', $suggestion['provider'] );
		wp_send_json_success( array( 'suggestion' => $suggestion, 'usage' => ARNSMESU_AI_Media::last_usage_line() ) );
	}

	public static function ajax_apply() {
		$id = self::verify_ajax();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify_ajax() validates nonce/capability; the transaction preview sanitizes every accepted field.
		$raw = isset( $_POST['changes'] ) && is_string( $_POST['changes'] ) ? json_decode( wp_unslash( $_POST['changes'] ), true ) : null;
		// The screen sends one JSON object of text values; anything else is refused before a file or reference changes.
		if ( ! is_array( $raw ) || array_filter( $raw, static function ( $value ) { return ! is_scalar( $value ) && null !== $value; } ) ) {
			wp_send_json_error( array( 'message' => __( 'The changes could not be read. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}
		$result = ARNSMESU_Media_Transaction::apply( $id, $raw ); if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ) ); }
		wp_send_json_success( array( 'result' => $result ) );
	}

	public static function ajax_rollback() {
		$id = self::verify_ajax(); $result = ARNSMESU_Media_Transaction::restore_original( $id ); if ( is_wp_error( $result ) ) { wp_send_json_error( array( 'message' => $result->get_error_message() ) ); }
		wp_send_json_success( array( 'result' => $result ) );
	}

	public static function schedule_auto_alt( $attachment_id ) {
		// While licensed ARN WebPix Pro owns the media work it writes the alt text of new uploads; doing it twice would only cost AI requests.
		if ( ARNSMESU_AI_Media::webpix_owns_media() ) { return; }
		// Without a ready ARN Free AI connection there is nothing to prepare: the suggestion would only repeat the file name.
		$settings = ARNSMESU_Admin::get_settings();
		if ( empty( $settings['media_auto_alt_enabled'] ) || 0 !== strpos( (string) get_post_mime_type( $attachment_id ), 'image/' ) || ! ARNSMESU_AI_Media::ai_ready() ) {
			return;
		}
		wp_schedule_single_event( time() + 20, 'arnsmesu_media_auto_alt', array( absint( $attachment_id ) ) );
	}

	public static function run_auto_alt( $attachment_id ) {
		if ( ARNSMESU_AI_Media::webpix_owns_media() || get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) || ! ARNSMESU_AI_Media::ai_ready() ) {
			return;
		}
		$suggestion = ARNSMESU_AI_Media::suggest( $attachment_id ); if ( is_wp_error( $suggestion ) || empty( $suggestion['alt_text'] ) || (float) $suggestion['confidence'] < 0.75 ) { update_post_meta( $attachment_id, '_arnsmesu_media_review_status', 'review' ); return; }
		$result = ARNSMESU_Media_Transaction::apply( $attachment_id, array( 'filename_base' => pathinfo( wp_basename( get_attached_file( $attachment_id ) ), PATHINFO_FILENAME ), 'title' => get_the_title( $attachment_id ), 'slug' => get_post_field( 'post_name', $attachment_id ), 'alt_text' => $suggestion['alt_text'], 'rename_file' => false, 'update_title' => false, 'update_slug' => false, 'update_alt' => true ) );
		update_post_meta( $attachment_id, '_arnsmesu_media_review_status', is_wp_error( $result ) ? 'error' : 'complete' );
	}
}
