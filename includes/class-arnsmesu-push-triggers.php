<?php
/**
 * Push Notifications (VDX-F-056): new posts and the post screen.
 *
 * - A post entering "publish" (not from "publish") becomes one message to
 *   every subscriber, sent one minute later (the send job reads the switch and
 *   the post again then). The message is made after the post and its meta are
 *   saved (wp_after_insert_post), so the choices of the post screen count.
 *   Nothing is sent for a post with a password, during an import, for a post
 *   dated more than a day ago (an old draft published late), with the switch
 *   off, or a second time. On multilingual sites (WPML, Polylang) only the
 *   subscribers of the post's language get it.
 * - The post screen: a "Push notification" panel in the block editor
 *   (assets/js/push-editor.js) and a box in the classic editor; after
 *   publishing they show the result.
 *
 * Who may send: the users who may publish the post. The meta keys are those of
 * ARN Smart Vendix (_arnvx_push_send, _arnvx_push_title, _arnvx_push_text,
 * _arnvx_push_message, _arnvx_push_note), so posts keep them after a move.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Push_Triggers {

	/** The post type that sends new posts. */
	const POST_TYPE = 'post';

	/** Why a post was not sent, shown on the post screen. */
	const NOTE = '_arnvx_push_note';

	/** Seconds between publishing and sending: time to fix a typo or unpublish. */
	const DELAY = 60;

	/** A post dated longer ago than this is not news any more. */
	const MAX_AGE = DAY_IN_SECONDS;

	/** Longest title and text of a notification (characters). */
	const TITLE_LENGTH = 80;
	const TEXT_LENGTH  = 180;

	const NONCE = 'arnsmesu_push_post';

	/** @var array<int,bool> Posts that entered "publish" in this request. */
	private static $published = array();

	/**
	 * Hooks while the module is on and ready.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
		add_action( 'transition_post_status', array( __CLASS__, 'transition' ), 10, 3 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'after_insert' ), 20, 2 );
		if ( is_admin() ) {
			add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
			add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
			add_action( 'save_post', array( __CLASS__, 'save_box' ), 10, 2 );
		}
	}

	/**
	 * The post meta of the post screen, in the REST API for the block editor.
	 *
	 * @return void
	 */
	public static function register_meta() {
		$s      = ARNSMESU_Push::settings();
		$fields = array(
			ARNSMESU_Push::META_SEND  => array(
				static function ( $value ) {
					return '1' === (string) $value ? '1' : '0';
				},
				! empty( $s['new_posts_default'] ) ? '1' : '0',
			),
			// Every write of the meta runs these (the box and the block editor's REST requests):
			// ARNSMESU_Admin::clean_text() keeps "%50" and, in the text, the line breaks.
			ARNSMESU_Push::META_TITLE => array(
				static function ( $value ) {
					return ARNSMESU_Admin::clean_text( $value );
				},
				'',
			),
			ARNSMESU_Push::META_TEXT  => array(
				static function ( $value ) {
					return ARNSMESU_Admin::clean_text( $value, true );
				},
				'',
			),
		);
		foreach ( $fields as $key => $field ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => $field[1],
					'show_in_rest'      => true,
					'sanitize_callback' => $field[0],
					'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'publish_post', $post_id );
					},
				)
			);
		}
	}

	/* New posts ------------------------------------------------------------------ */

	/**
	 * transition_post_status: remembers posts that enter "publish"; the message
	 * is made once their meta is saved (after_insert()).
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 * @return void
	 */
	public static function transition( $new_status, $old_status, $post ) {
		if ( 'publish' === $new_status && 'publish' !== $old_status && $post instanceof WP_Post && self::POST_TYPE === $post->post_type ) {
			self::$published[ (int) $post->ID ] = true;
		}
	}

	/**
	 * wp_after_insert_post: the post and its meta are saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function after_insert( $post_id, $post ) {
		if ( empty( self::$published[ (int) $post_id ] ) ) {
			return;
		}
		unset( self::$published[ (int) $post_id ] );
		self::new_post( $post );
	}

	/**
	 * Why a published post sends nothing, '' when it sends.
	 *
	 * @param WP_Post $post Post.
	 * @return string Reason code.
	 */
	public static function skip_reason( WP_Post $post ) {
		$s = ARNSMESU_Push::settings();
		if ( empty( $s['new_posts'] ) ) {
			return 'off';
		}
		if ( 'publish' !== $post->post_status || self::POST_TYPE !== $post->post_type ) {
			return 'type';
		}
		if ( '' !== $post->post_password ) {
			return 'password';
		}
		// Not every subscriber may read a members-only post (ARNSMESU_Meta::content_restricted()).
		if ( ARNSMESU_Meta::content_restricted( $post->ID ) ) {
			return 'members';
		}
		if ( defined( 'WP_IMPORTING' ) && WP_IMPORTING ) {
			return 'import';
		}
		if ( (int) get_post_meta( $post->ID, ARNSMESU_Push::META_MESSAGE, true ) ) {
			return 'sent';
		}
		if ( '0' === (string) get_post_meta( $post->ID, ARNSMESU_Push::META_SEND, true ) ) {
			return 'unticked';
		}
		$time = strtotime( $post->post_date_gmt . ' UTC' );
		if ( $time && time() - $time > self::MAX_AGE ) {
			return 'old';
		}
		return '';
	}

	/**
	 * Queues the message of a newly published post and keeps its ID on the
	 * post, or the queue's reason for not sending it.
	 *
	 * @param WP_Post $post Post.
	 * @return int|WP_Error|null Message ID, the queue's refusal, or null when nothing is sent.
	 */
	public static function new_post( WP_Post $post ) {
		if ( '' !== self::skip_reason( $post ) ) {
			return null;
		}
		ARNSMESU_Push::load( 'queue' );
		$id = ARNSMESU_Push_Queue::enqueue( self::post_message( $post ) );
		if ( is_wp_error( $id ) ) {
			update_post_meta( $post->ID, self::NOTE, $id->get_error_message() );
			return $id;
		}
		delete_post_meta( $post->ID, self::NOTE );
		update_post_meta( $post->ID, ARNSMESU_Push::META_MESSAGE, (int) $id );
		return (int) $id;
	}

	/**
	 * The message array of a post (ARNSMESU_Push_Queue::enqueue()).
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public static function post_message( WP_Post $post ) {
		$title    = trim( (string) get_post_meta( $post->ID, ARNSMESU_Push::META_TITLE, true ) );
		$text     = trim( (string) get_post_meta( $post->ID, ARNSMESU_Push::META_TEXT, true ) );
		$audience = array( 'all' => true );
		$language = self::post_language( $post->ID );
		if ( '' !== $language ) {
			$audience['lang'] = $language;
		}
		return array(
			'kind'          => 'post',
			'source_id'     => (int) $post->ID,
			'title'         => self::cut( '' !== $title ? $title : get_the_title( $post ), self::TITLE_LENGTH ),
			'body'          => self::cut( '' !== $text ? $text : self::summary( $post ), self::TEXT_LENGTH ),
			'url'           => (string) get_permalink( $post ),
			'image'         => self::image( $post ),
			'audience'      => $audience,
			'scheduled_gmt' => gmdate( 'Y-m-d H:i:s', time() + self::DELAY ),
			'created_by'    => get_current_user_id(),
		);
	}

	/**
	 * The post's language on a multilingual site (ARNSMESU_Multilingual:
	 * Polylang first, then WPML), as a language code; '' elsewhere.
	 *
	 * @param int $post_id Post.
	 * @return string
	 */
	public static function post_language( $post_id ) {
		return class_exists( 'ARNSMESU_Multilingual' ) ? ARNSMESU_Multilingual::post_language( $post_id ) : '';
	}

	/** Plain text of a title or excerpt. */
	private static function plain( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** Text cut to a length with an ellipsis. */
	private static function cut( $text, $length ) {
		$text = self::plain( $text );
		return mb_strlen( $text ) > $length ? rtrim( mb_substr( $text, 0, $length - 1 ) ) . '…' : $text;
	}

	/** The excerpt, else the start of the content. */
	private static function summary( WP_Post $post ) {
		if ( has_excerpt( $post ) ) {
			return $post->post_excerpt;
		}
		if ( ARNSMESU_Meta::content_restricted( $post->ID ) ) {
			return '';
		}
		return wp_trim_words( strip_shortcodes( $post->post_content ), 30, '' );
	}

	/** The featured image (https only: push services and browsers ask for it). */
	private static function image( WP_Post $post ) {
		$url = (string) get_the_post_thumbnail_url( $post, 'large' );
		return 0 === strpos( $url, 'https://' ) ? $url : '';
	}

	/* Post screen ------------------------------------------------------------------ */

	/**
	 * The result of a post's message for the post screen.
	 *
	 * @param int $post_id Post.
	 * @return array{sent:bool,status:string,accepted:int,clicks:int,note:string}
	 */
	public static function result( $post_id ) {
		$id     = (int) get_post_meta( $post_id, ARNSMESU_Push::META_MESSAGE, true );
		$result = array(
			'sent'     => false,
			'status'   => '',
			'accepted' => 0,
			'clicks'   => 0,
			'note'     => (string) get_post_meta( $post_id, self::NOTE, true ),
		);
		if ( ! $id ) {
			return $result;
		}
		ARNSMESU_Push::load( 'queue' );
		$row = ARNSMESU_Push_Queue::get( $id );
		if ( is_array( $row ) ) {
			$result['sent']     = true;
			$result['status']   = (string) $row['status'];
			$result['accepted'] = (int) $row['accepted'];
			$result['clicks']   = (int) $row['clicks'];
		}
		return $result;
	}

	/**
	 * The line of the result: "Sent to 1,301 subscribers · 143 clicks".
	 *
	 * @param array $result result().
	 * @return string
	 */
	public static function result_text( array $result ) {
		if ( ! $result['sent'] ) {
			return '';
		}
		if ( in_array( $result['status'], array( 'queued', 'scheduled', 'sending' ), true ) ) {
			return __( 'Sending to subscribers…', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( 'cancelled' === $result['status'] ) {
			return __( 'The notification was cancelled.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( 'failed' === $result['status'] ) {
			return __( 'The notification could not be sent.', 'arn-smart-site-utilities-for-elementor' );
		}
		return sprintf(
			/* translators: 1: Number of subscribers, 2: number of clicks. */
			_n( 'Sent to %1$s subscribers · %2$s click', 'Sent to %1$s subscribers · %2$s clicks', $result['clicks'], 'arn-smart-site-utilities-for-elementor' ),
			number_format_i18n( $result['accepted'] ),
			number_format_i18n( $result['clicks'] )
		);
	}

	/**
	 * enqueue_block_editor_assets: the "Push notification" panel.
	 *
	 * @return void
	 */
	public static function editor_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		if ( ! $screen || ! $post || self::POST_TYPE !== $screen->post_type || ! current_user_can( 'publish_post', $post->ID ) ) {
			return;
		}
		$s      = ARNSMESU_Push::settings();
		$result = self::result( $post->ID );
		wp_enqueue_script( 'arnsmesu-push-editor', ARNSMESU_URL . 'assets/js/push-editor.js', array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data' ), ARNSMESU_VERSION, true );
		wp_localize_script(
			'arnsmesu-push-editor',
			'arnsmesuPushEditor',
			array(
				'enabled'    => ! empty( $s['new_posts'] ),
				'result'     => $result,
				'resultText' => self::result_text( $result ),
				'i18n'       => array(
					'panel'     => __( 'Push notification', 'arn-smart-site-utilities-for-elementor' ),
					'send'      => __( 'Send to subscribers when published', 'arn-smart-site-utilities-for-elementor' ),
					'title'     => __( 'Title (optional)', 'arn-smart-site-utilities-for-elementor' ),
					'text'      => __( 'Text (optional)', 'arn-smart-site-utilities-for-elementor' ),
					'titleHelp' => __( 'Empty: the post title.', 'arn-smart-site-utilities-for-elementor' ),
					'textHelp'  => __( 'Empty: the excerpt.', 'arn-smart-site-utilities-for-elementor' ),
					'when'      => __( 'Sent one minute after publishing.', 'arn-smart-site-utilities-for-elementor' ),
					'after'     => __( 'After publishing', 'arn-smart-site-utilities-for-elementor' ),
					'notSent'   => __( 'This post was not sent to subscribers.', 'arn-smart-site-utilities-for-elementor' ),
					'off'       => __( 'New post notifications are off in Smart Features → Push Notifications.', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
	}

	/**
	 * add_meta_boxes: the box of the classic editor (the block editor shows the panel instead).
	 *
	 * @return void
	 */
	public static function add_box() {
		add_meta_box(
			'arnsmesu-push',
			__( 'Push notification', 'arn-smart-site-utilities-for-elementor' ),
			array( __CLASS__, 'render_box' ),
			self::POST_TYPE,
			'side',
			'default',
			array( '__back_compat_meta_box' => true )
		);
	}

	/**
	 * The classic editor box.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_box( WP_Post $post ) {
		if ( ! current_user_can( 'publish_post', $post->ID ) ) {
			echo '<p>' . esc_html__( 'Notifications are sent by the users who may publish this post.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			return;
		}
		$s      = ARNSMESU_Push::settings();
		$result = self::result( $post->ID );
		if ( empty( $s['new_posts'] ) ) {
			echo '<p class="description">' . esc_html__( 'New post notifications are off in Smart Features → Push Notifications.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		}
		if ( $result['sent'] ) {
			echo '<p><strong>' . esc_html__( 'After publishing', 'arn-smart-site-utilities-for-elementor' ) . '</strong><br>' . esc_html( self::result_text( $result ) ) . '</p>';
			return;
		}
		if ( '' !== $result['note'] ) {
			echo '<p class="description">' . esc_html( $result['note'] ) . '</p>';
		}
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		?>
		<p><label><input type="checkbox" name="arnsmesu_push_send" value="1" <?php checked( '1', (string) get_post_meta( $post->ID, ARNSMESU_Push::META_SEND, true ) ); ?>> <?php esc_html_e( 'Send to subscribers when published', 'arn-smart-site-utilities-for-elementor' ); ?></label></p>
		<p>
			<label for="arnsmesu-push-title"><?php esc_html_e( 'Title (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input type="text" class="widefat" id="arnsmesu-push-title" name="arnsmesu_push_title" maxlength="<?php echo esc_attr( (string) self::TITLE_LENGTH ); ?>" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, ARNSMESU_Push::META_TITLE, true ) ); ?>" placeholder="<?php esc_attr_e( 'Empty: the post title.', 'arn-smart-site-utilities-for-elementor' ); ?>">
		</p>
		<p>
			<label for="arnsmesu-push-text"><?php esc_html_e( 'Text (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<textarea class="widefat" id="arnsmesu-push-text" name="arnsmesu_push_text" rows="3" maxlength="<?php echo esc_attr( (string) self::TEXT_LENGTH ); ?>" placeholder="<?php esc_attr_e( 'Empty: the excerpt.', 'arn-smart-site-utilities-for-elementor' ); ?>"><?php echo esc_textarea( (string) get_post_meta( $post->ID, ARNSMESU_Push::META_TEXT, true ) ); ?></textarea>
		</p>
		<p class="description"><?php esc_html_e( 'Sent one minute after publishing.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
	}

	/**
	 * save_post: the classic box (runs before wp_after_insert_post, so a post
	 * published from the classic editor is sent with these choices).
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_box( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || self::POST_TYPE !== $post->post_type ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE . '_nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'publish_post', $post_id ) || (int) get_post_meta( $post_id, ARNSMESU_Push::META_MESSAGE, true ) ) {
			return;
		}
		update_post_meta( $post_id, ARNSMESU_Push::META_SEND, empty( $_POST['arnsmesu_push_send'] ) ? '0' : '1' );
		// ARNSMESU_Admin::clean_text() is sanitize_text_field() that keeps "%50"; wp_slash() because update_post_meta() unslashes.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by ARNSMESU_Admin::clean_text().
		update_post_meta( $post_id, ARNSMESU_Push::META_TITLE, isset( $_POST['arnsmesu_push_title'] ) ? wp_slash( self::cut( ARNSMESU_Admin::clean_text( wp_unslash( $_POST['arnsmesu_push_title'] ) ), self::TITLE_LENGTH ) ) : '' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by ARNSMESU_Admin::clean_text().
		update_post_meta( $post_id, ARNSMESU_Push::META_TEXT, isset( $_POST['arnsmesu_push_text'] ) ? wp_slash( self::cut( ARNSMESU_Admin::clean_text( wp_unslash( $_POST['arnsmesu_push_text'] ), true ), self::TEXT_LENGTH ) ) : '' );
	}
}
