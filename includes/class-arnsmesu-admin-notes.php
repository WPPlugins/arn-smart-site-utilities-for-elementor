<?php
/**
 * Admin Notes: colorful notes between site administrators, shown as a box on
 * the WordPress Dashboard. A note can be for everyone or for one administrator
 * and is ticked off when it is done.
 *
 * Notes are a private post type (no screen, no REST, never public). Only users
 * who can manage options can read or change them.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Admin_Notes {

	const TOOL      = 'admin_notes';
	const POST_TYPE = 'arnsmesu_note';
	const NONCE     = 'arnsmesu_admin_notes';
	const MAX_CHARS = 500;
	const LIST_SIZE = 100;

	public static function default_settings() {
		return array( 'enabled' => 0 );
	}

	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		return array( 'enabled' => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ) );
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	public static function colors() {
		return array(
			'yellow' => __( 'Yellow', 'arn-smart-site-utilities-for-elementor' ),
			'orange' => __( 'Orange', 'arn-smart-site-utilities-for-elementor' ),
			'green'  => __( 'Green', 'arn-smart-site-utilities-for-elementor' ),
			'blue'   => __( 'Blue', 'arn-smart-site-utilities-for-elementor' ),
			'pink'   => __( 'Pink', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	public static function init() {
		if ( empty( self::settings()['enabled'] ) ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'add_dashboard_widget' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_arnsmesu_notes', array( __CLASS__, 'ajax' ) );
	}

	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'               => __( 'Admin notes', 'arn-smart-site-utilities-for-elementor' ),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'editor' ),
				// Notes do not inherit ordinary post capabilities (XML-RPC and other core paths):
				// every primitive capability of the type is the site settings capability.
				'capability_type'     => array( 'arnsmesu_note', 'arnsmesu_notes' ),
				'capabilities'        => array(
					'edit_posts'             => 'manage_options',
					'edit_others_posts'      => 'manage_options',
					'edit_private_posts'     => 'manage_options',
					'edit_published_posts'   => 'manage_options',
					'delete_posts'           => 'manage_options',
					'delete_others_posts'    => 'manage_options',
					'delete_private_posts'   => 'manage_options',
					'delete_published_posts' => 'manage_options',
					'read_private_posts'     => 'manage_options',
					'publish_posts'          => 'manage_options',
					'create_posts'           => 'manage_options',
				),
				'map_meta_cap'        => true,
			)
		);
	}

	public static function add_dashboard_widget() {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'arnsmesu_admin_notes', __( 'Admin notes', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_widget' ) );
		}
	}

	public static function enqueue( $hook ) {
		if ( 'index.php' !== $hook || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_style( 'arnsmesu-tools', ARNSMESU_URL . 'assets/css/tools.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( 'arnsmesu-admin-notes', ARNSMESU_URL . 'assets/js/admin-notes.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			'arnsmesu-admin-notes',
			'arnsmesuNotes',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'failed'  => __( 'The note could not be saved. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ),
				'confirm' => __( 'Delete this note?', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	/** Notes this administrator may see: for everyone, for them, or written by them. */
	private static function visible_notes() {
		$user_id = get_current_user_id();
		$posts   = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => self::LIST_SIZE,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$notes = array();
		foreach ( $posts as $post ) {
			$for = (int) get_post_meta( $post->ID, '_arnsmesu_note_for', true );
			if ( 0 === $for || $for === $user_id || (int) $post->post_author === $user_id ) {
				$notes[] = $post;
			}
		}
		usort(
			$notes,
			static function ( $a, $b ) {
				return (int) get_post_meta( $a->ID, '_arnsmesu_note_done', true ) <=> (int) get_post_meta( $b->ID, '_arnsmesu_note_done', true );
			}
		);
		return $notes;
	}

	private static function administrators() {
		return get_users(
			array(
				'role__in' => array( 'administrator' ),
				'fields'   => array( 'ID', 'display_name' ),
				'orderby'  => 'display_name',
			)
		);
	}

	public static function render_widget() {
		?>
		<div class="arnsmesu-notes" data-arnsmesu-notes>
			<form class="arnsmesu-notes__form" data-arnsmesu-note-form>
				<textarea name="text" rows="2" maxlength="<?php echo esc_attr( self::MAX_CHARS ); ?>" placeholder="<?php esc_attr_e( 'Write a note for the other administrators…', 'arn-smart-site-utilities-for-elementor' ); ?>" required></textarea>
				<div class="arnsmesu-notes__row">
					<select name="color" aria-label="<?php esc_attr_e( 'Note color', 'arn-smart-site-utilities-for-elementor' ); ?>">
						<?php foreach ( self::colors() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="for" aria-label="<?php esc_attr_e( 'Who is it for', 'arn-smart-site-utilities-for-elementor' ); ?>">
						<option value="0"><?php esc_html_e( 'Everyone', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( self::administrators() as $user ) : ?>
							<option value="<?php echo esc_attr( $user->ID ); ?>"><?php echo esc_html( $user->display_name ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Add note', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</div>
				<p class="arnsmesu-notes__error" data-arnsmesu-note-error role="alert" hidden></p>
			</form>
			<div class="arnsmesu-notes__list" data-arnsmesu-note-list><?php echo self::render_list(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts. ?></div>
		</div>
		<?php
	}

	/** The notes list as HTML. Every value is escaped here. */
	private static function render_list() {
		$notes = self::visible_notes();
		if ( ! $notes ) {
			return '<p class="arnsmesu-notes__empty">' . esc_html__( 'No notes yet.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		}
		$colors = self::colors();
		$html   = '';
		foreach ( $notes as $note ) {
			$color = (string) get_post_meta( $note->ID, '_arnsmesu_note_color', true );
			$color = isset( $colors[ $color ] ) ? $color : 'yellow';
			$done  = (int) get_post_meta( $note->ID, '_arnsmesu_note_done', true );
			$for   = (int) get_post_meta( $note->ID, '_arnsmesu_note_for', true );
			$to    = 0 === $for ? __( 'Everyone', 'arn-smart-site-utilities-for-elementor' ) : (string) get_the_author_meta( 'display_name', $for );
			$from  = (string) get_the_author_meta( 'display_name', (int) $note->post_author );
			$html .= '<article class="arnsmesu-note arnsmesu-note--' . esc_attr( $color ) . ( $done ? ' is-done' : '' ) . '" data-id="' . esc_attr( $note->ID ) . '">';
			$html .= '<label class="arnsmesu-note__check"><input type="checkbox" data-arnsmesu-note-toggle ' . checked( $done, 1, false ) . '> <span class="screen-reader-text">' . esc_html__( 'Done', 'arn-smart-site-utilities-for-elementor' ) . '</span></label>';
			$html .= '<div class="arnsmesu-note__body"><p>' . nl2br( esc_html( $note->post_content ) ) . '</p>';
			/* translators: 1: author name, 2: recipient name, 3: time ago. */
			$html .= '<small>' . esc_html( sprintf( __( '%1$s → %2$s · %3$s ago', 'arn-smart-site-utilities-for-elementor' ), $from, $to, human_time_diff( get_post_time( 'U', true, $note ), time() ) ) ) . '</small></div>';
			$html .= '<button type="button" class="arnsmesu-note__delete" data-arnsmesu-note-delete aria-label="' . esc_attr__( 'Delete note', 'arn-smart-site-utilities-for-elementor' ) . '">&times;</button>';
			$html .= '</article>';
		}
		return $html;
	}

	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'add' === $do ) {
			self::add_note();
		} elseif ( 'toggle' === $do || 'delete' === $do ) {
			$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
			$note = get_post( $id );
			if ( ! $note || self::POST_TYPE !== $note->post_type ) {
				wp_send_json_error( array( 'message' => __( 'This note no longer exists.', 'arn-smart-site-utilities-for-elementor' ) ), 404 );
			}
			if ( 'delete' === $do ) {
				wp_delete_post( $id, true );
			} else {
				update_post_meta( $id, '_arnsmesu_note_done', empty( $_POST['done'] ) ? 0 : 1 );
			}
		} else {
			wp_send_json_error( array( 'message' => __( 'Unknown request.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}
		wp_send_json_success( array( 'html' => self::render_list() ) );
	}

	/** Called only from ajax(), after its capability and nonce check. */
	private static function add_note() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked in ajax().
		$text = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : '';
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_CHARS, 'UTF-8' ) : substr( $text, 0, self::MAX_CHARS );
		if ( '' === trim( $text ) ) {
			wp_send_json_error( array( 'message' => __( 'Write the note first.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}
		$color = isset( $_POST['color'] ) ? sanitize_key( wp_unslash( $_POST['color'] ) ) : 'yellow';
		$color = isset( self::colors()[ $color ] ) ? $color : 'yellow';
		$for   = isset( $_POST['for'] ) ? absint( $_POST['for'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $for && ! user_can( $for, 'manage_options' ) ) {
			$for = 0;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'publish',
				// wp_insert_post() unslashes the content: wp_slash() keeps a backslash the note holds.
				'post_content' => wp_slash( $text ),
				'post_author'  => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_send_json_error( array( 'message' => $id->get_error_message() ), 500 );
		}
		update_post_meta( $id, '_arnsmesu_note_color', $color );
		update_post_meta( $id, '_arnsmesu_note_for', $for );
		update_post_meta( $id, '_arnsmesu_note_done', 0 );
	}

	public static function render_panel() {
		$s = self::settings();
		ARNSMESU_Tool_UI::panel_open( 'smart-features-admin-notes', __( 'Admin Notes', 'arn-smart-site-utilities-for-elementor' ), __( 'Colorful notes between administrators on the WordPress Dashboard, for everyone or for one person.', 'arn-smart-site-utilities-for-elementor' ) );
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Enable Admin Notes', 'arn-smart-site-utilities-for-elementor' ), $s );
		echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'Only users who can manage the site settings see the notes. Notes are never shown to visitors. Do not write passwords in notes.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		ARNSMESU_Tool_UI::panel_close();
	}
}
