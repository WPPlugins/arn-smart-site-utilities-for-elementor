<?php
/**
 * Draft Preview Links: a secret, expiring link that shows an unpublished post
 * to someone without a WordPress login (a client, a colleague).
 *
 * - The link holds a random token. Only a keyed hash of it is stored, so the
 *   full link is shown once, when it is created.
 * - Every link has an end time and can be revoked at once.
 * - The previewed page is sent with noindex, no caching and a "Draft preview"
 *   badge, and the Site Utilities SEO output is switched off for it.
 * - A wrong, revoked or expired link shows the normal 404 page.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Preview_Links {

	const TOOL      = 'preview_links';
	const META      = '_arnsmesu_preview_links';
	const QUERY_VAR = 'arnsmesu_preview';
	const NONCE     = 'arnsmesu_preview_links';
	const MAX_LINKS = 10;

	/** @var array{id:int,status:string}|null The post shown by a valid link on this request. */
	private static $active = null;

	public static function default_settings() {
		return array(
			'enabled'    => 0,
			'hours'      => 24,
			'watermark'  => 1,
			'post_types' => array( 'post', 'page' ),
		);
	}

	public static function sanitize_settings( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$hours = isset( $raw['hours'] ) ? absint( $raw['hours'] ) : 24;
		return array(
			'enabled'    => ARNSMESU_Tool_UI::flag( $raw, 'enabled' ),
			'hours'      => in_array( $hours, array( 1, 24, 168 ), true ) ? $hours : 24,
			'watermark'  => ARNSMESU_Tool_UI::flag( $raw, 'watermark' ),
			'post_types' => ARNSMESU_Tool_UI::clean_post_types( $raw, 'post_types' ),
		);
	}

	public static function settings() {
		return ARNSMESU_Tool_UI::settings( self::TOOL, self::default_settings() );
	}

	public static function init() {
		if ( empty( self::settings()['enabled'] ) ) {
			return;
		}
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_arnsmesu_preview_links', array( __CLASS__, 'ajax' ) );
		add_filter( 'request', array( __CLASS__, 'filter_request' ) );
	}

	/* Editing screen ---------------------------------------------------- */

	private static function statuses() {
		return array( 'draft', 'pending', 'future' );
	}

	/**
	 * Whether the user may open a post's draft to everyone: only someone who could publish it.
	 * A Contributor's own draft stays behind editorial approval.
	 */
	private static function can_share( $post_type ) {
		$object = get_post_type_object( $post_type );
		return $object && current_user_can( $object->cap->publish_posts );
	}

	public static function add_meta_box( $post_type ) {
		if ( in_array( $post_type, (array) self::settings()['post_types'], true ) && self::can_share( $post_type ) ) {
			add_meta_box( 'arnsmesu-preview-links', __( 'Draft preview link', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_meta_box' ), $post_type, 'side', 'default' );
		}
	}

	public static function enqueue( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'arnsmesu-tools', ARNSMESU_URL . 'assets/css/tools.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( 'arnsmesu-preview-links', ARNSMESU_URL . 'assets/js/preview-links.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			'arnsmesu-preview-links',
			'arnsmesuPreview',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'failed'  => __( 'The link could not be created. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ),
				'copied'  => __( 'Copied', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	public static function render_meta_box( $post ) {
		if ( ! in_array( $post->post_status, array_merge( self::statuses(), array( 'auto-draft' ) ), true ) ) {
			echo '<p class="description">' . esc_html__( 'This content is already public. A preview link is only needed for drafts, pending and scheduled content.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			return;
		}
		$default = (int) self::settings()['hours'];
		?>
		<div class="arnsmesu-preview" data-arnsmesu-preview data-post-id="<?php echo esc_attr( $post->ID ); ?>">
			<p class="description"><?php esc_html_e( 'Share this unpublished content without a login. The link ends by itself and can be revoked at any time.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<label for="arnsmesu-preview-hours"><?php esc_html_e( 'Link lasts', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<select id="arnsmesu-preview-hours" data-arnsmesu-preview-hours>
				<?php foreach ( array( 1 => __( '1 hour', 'arn-smart-site-utilities-for-elementor' ), 24 => __( '24 hours', 'arn-smart-site-utilities-for-elementor' ), 168 => __( '7 days', 'arn-smart-site-utilities-for-elementor' ) ) as $hours => $label ) : ?>
					<option value="<?php echo esc_attr( $hours ); ?>" <?php selected( $default, $hours ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="button" data-arnsmesu-preview-create><?php esc_html_e( 'Create link', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			<div class="arnsmesu-preview__new" data-arnsmesu-preview-new hidden>
				<input type="text" readonly data-arnsmesu-preview-url aria-label="<?php esc_attr_e( 'Preview link', 'arn-smart-site-utilities-for-elementor' ); ?>">
				<button type="button" class="button" data-arnsmesu-preview-copy><?php esc_html_e( 'Copy', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<p class="description"><?php esc_html_e( 'Copy it now: the full link is not shown again.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			</div>
			<p class="arnsmesu-preview__error" data-arnsmesu-preview-error role="alert" hidden></p>
			<div data-arnsmesu-preview-list><?php echo self::render_list( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts. ?></div>
		</div>
		<?php
	}

	/** Active links of a post as HTML. The token itself is never stored, so only the end time shows. */
	private static function render_list( $post_id ) {
		$links = self::active_links( $post_id );
		if ( ! $links ) {
			return '<p class="description">' . esc_html__( 'No active links.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		}
		$html = '<ul class="arnsmesu-preview__list">';
		foreach ( $links as $id => $link ) {
			$html .= '<li data-id="' . esc_attr( $id ) . '"><span>' . esc_html(
				sprintf(
					/* translators: %s: date and time the link ends. */
					__( 'Ends %s', 'arn-smart-site-utilities-for-elementor' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $link['expires'] )
				)
			) . '</span> <button type="button" class="button-link" data-arnsmesu-preview-revoke>' . esc_html__( 'Revoke', 'arn-smart-site-utilities-for-elementor' ) . '</button></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Links that have not ended. Reading never writes the list: ended links are dropped when
	 * the list is changed (change_links()), so no request writes back a link revoked (or drops
	 * one created) at the same moment.
	 */
	private static function active_links( $post_id ) {
		$links = get_post_meta( $post_id, self::META, true );
		$links = is_array( $links ) ? $links : array();
		$live  = array();
		foreach ( $links as $id => $link ) {
			if ( isset( $link['hash'], $link['expires'] ) && (int) $link['expires'] > time() ) {
				$live[ $id ] = $link;
			}
		}
		return $live;
	}

	/**
	 * Changes the links of a post under a short lock (ARNSMESU_Admin::take_row_lock()), from a
	 * fresh read of them, so two editors or two tabs creating and revoking at the same moment
	 * keep each other's change. Ended links go with the change.
	 *
	 * @param int      $post_id Post ID.
	 * @param callable $change  Takes the live links and returns them changed.
	 * @return bool Whether the change was written (false while another request kept the lock).
	 */
	private static function change_links( $post_id, callable $change ) {
		$lock = 'arnsmesu_preview_lock_' . (int) $post_id;
		if ( ! ARNSMESU_Admin::wait_row_lock( $lock, 30 ) ) {
			return false;
		}
		wp_cache_delete( $post_id, 'post_meta' );
		update_post_meta( $post_id, self::META, call_user_func( $change, self::active_links( $post_id ) ) );
		ARNSMESU_Admin::release_row_lock( $lock );
		return true;
	}

	private static function hash( $token ) {
		return ARNSMESU_Site_Key::hash( 'preview-link', $token );
	}

	public static function ajax() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! self::can_share( get_post_type( $post_id ) ) || ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, (array) self::settings()['post_types'], true ) ) {
			wp_send_json_error( array( 'message' => __( 'Preview links are not enabled for this content type.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}
		$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$url   = '';
		$saved = false;
		if ( 'create' === $do ) {
			$hours = isset( $_POST['hours'] ) ? absint( $_POST['hours'] ) : 24;
			$hours = in_array( $hours, array( 1, 24, 168 ), true ) ? $hours : 24;
			$url   = self::create( $post_id, $hours );
			$saved = '' !== $url;
		} elseif ( 'revoke' === $do ) {
			$id    = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
			$saved = self::change_links(
				$post_id,
				static function ( $links ) use ( $id ) {
					unset( $links[ $id ] );
					return $links;
				}
			);
		} else {
			wp_send_json_error( array( 'message' => __( 'Unknown request.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}
		if ( ! $saved ) {
			wp_send_json_error( array( 'message' => __( 'The links of this content are being changed in another window. Try again in a moment.', 'arn-smart-site-utilities-for-elementor' ) ), 409 );
		}
		wp_send_json_success(
			array(
				'url'  => $url,
				'html' => self::render_list( $post_id ),
			)
		);
	}

	/**
	 * Stores a new link (oldest ones make room) and returns its full address, '' when the
	 * list could not be changed. The link names its post ("post"), so a copy of the post's
	 * meta on another post (a duplicate, an import) does not open that post.
	 */
	private static function create( $post_id, $hours ) {
		$token = wp_generate_password( 32, false, false );
		$hash  = self::hash( $token );
		$saved = self::change_links(
			$post_id,
			static function ( $links ) use ( $post_id, $hash, $hours ) {
				while ( count( $links ) >= self::MAX_LINKS ) {
					array_shift( $links );
				}
				$links[ substr( $hash, 0, 12 ) ] = array(
					'hash'    => $hash,
					'expires' => time() + $hours * HOUR_IN_SECONDS,
					'post'    => (int) $post_id,
				);
				return $links;
			}
		);
		return $saved ? add_query_arg( self::QUERY_VAR, $post_id . '.' . $token, home_url( '/' ) ) : '';
	}

	/* Visitor request --------------------------------------------------- */

	/** Post id for a valid, unexpired link value ("id.token"), otherwise 0. */
	private static function validate( $value ) {
		if ( ! preg_match( '/^(\d+)\.([A-Za-z0-9]{32})$/', $value, $match ) ) {
			return 0;
		}
		$post_id = (int) $match[1];
		$post    = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_status, self::statuses(), true ) || ! in_array( $post->post_type, (array) self::settings()['post_types'], true ) ) {
			return 0;
		}
		$hash = self::hash( $match[2] );
		foreach ( self::active_links( $post_id ) as $link ) {
			// A link of another post (its meta copied here) does not open this one. Links made before
			// 3.1.0 name no post and keep working until they end (seven days at most).
			if ( isset( $link['post'] ) && (int) $link['post'] !== $post_id ) {
				continue;
			}
			if ( hash_equals( $link['hash'], $hash ) ) {
				return $post_id;
			}
		}
		return 0;
	}

	public static function filter_request( $query_vars ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The secret token in the link is the authorization.
		$value = isset( $_GET[ self::QUERY_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : '';
		if ( '' === $value ) {
			return $query_vars;
		}
		$post_id = self::validate( $value );
		if ( ! $post_id ) {
			return array( 'error' => '404' );
		}
		$post         = get_post( $post_id );
		self::$active = array(
			'id'     => $post_id,
			'status' => $post->post_status,
		);
		$vars = array(
			'post_type'   => $post->post_type,
			'post_status' => $post->post_status,
		);
		if ( 'page' === $post->post_type ) {
			$vars['page_id'] = $post_id;
		} else {
			$vars['p'] = $post_id;
		}
		add_filter( 'posts_results', array( __CLASS__, 'show_as_published' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'keep_address' ), 0 );
		add_action( 'send_headers', array( __CLASS__, 'send_headers' ) );
		// Runs after every other robots filter (this plugin's SEO included), so the page prints one robots tag.
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), PHP_INT_MAX );
		add_filter( 'show_admin_bar', '__return_false' );
		foreach ( array( 'arnsmesu_should_output_seo', 'arnsmesu_should_output_schema' ) as $hook ) {
			add_filter( $hook, '__return_false' );
		}
		if ( ! empty( self::settings()['watermark'] ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_badge' ) );
			add_action( 'wp_footer', array( __CLASS__, 'print_badge' ) );
		}
		return $vars;
	}

	/** The theme and builders treat the previewed post like a published one. */
	public static function show_as_published( $posts, $query ) {
		if ( self::$active && $query->is_main_query() && ! empty( $posts ) && (int) $posts[0]->ID === self::$active['id'] ) {
			$posts[0]->post_status = 'publish';
		}
		return $posts;
	}

	/** Stops WordPress from redirecting the secret address to the post's real permalink. */
	public static function keep_address() {
		remove_action( 'template_redirect', 'redirect_canonical' );
		remove_action( 'template_redirect', 'wp_old_slug_redirect' );
		// The unpublished post has no public address to point search engines to. WordPress
		// builds the tag from get_canonical_url(), so that answer is emptied as well.
		remove_action( 'wp_head', 'rel_canonical' );
		add_filter( 'get_canonical_url', '__return_false' );
	}

	public static function send_headers() {
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		// The token is in the address: it is not sent on to other sites as the referrer.
		header( 'Referrer-Policy: no-referrer' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant that page cache plugins read.
		}
	}

	/** The secret address is never indexed: these directives win over any index or follow. */
	public static function robots( $robots ) {
		$robots = is_array( $robots ) ? $robots : array();
		unset( $robots['index'], $robots['follow'] );
		$robots['noindex']   = true;
		$robots['nofollow']  = true;
		$robots['noarchive'] = true;
		return $robots;
	}

	public static function enqueue_badge() {
		wp_enqueue_style( 'arnsmesu-front-tools', ARNSMESU_URL . 'assets/css/front-tools.css', array(), ARNSMESU_VERSION );
	}

	public static function print_badge() {
		echo '<div class="arnsmesu-draft-badge" role="status">' . esc_html__( 'Draft preview', 'arn-smart-site-utilities-for-elementor' ) . '</div>';
	}

	/* Settings panel ---------------------------------------------------- */

	public static function render_panel() {
		$s = self::settings();
		ARNSMESU_Tool_UI::panel_open( 'smart-features-preview-links', __( 'Draft Preview Links', 'arn-smart-site-utilities-for-elementor' ), __( 'Share unpublished content with a secret link that ends by itself. No login needed.', 'arn-smart-site-utilities-for-elementor' ) );
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'enabled', __( 'Enable Draft Preview Links', 'arn-smart-site-utilities-for-elementor' ), $s );
		ARNSMESU_Tool_UI::select(
			self::TOOL,
			'hours',
			__( 'Default link lifetime', 'arn-smart-site-utilities-for-elementor' ),
			$s,
			array(
				1   => __( '1 hour', 'arn-smart-site-utilities-for-elementor' ),
				24  => __( '24 hours', 'arn-smart-site-utilities-for-elementor' ),
				168 => __( '7 days', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		ARNSMESU_Tool_UI::toggle( self::TOOL, 'watermark', __( 'Show a "Draft preview" badge on the previewed page', 'arn-smart-site-utilities-for-elementor' ), $s );
		ARNSMESU_Tool_UI::post_type_checks( self::TOOL, 'post_types', __( 'Content types with a preview link box', 'arn-smart-site-utilities-for-elementor' ), $s );
		echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'Previewed pages are sent with noindex and without caching. Anyone who holds a link can read that content until the link ends or is revoked, so share it only with people you trust.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
		ARNSMESU_Tool_UI::panel_close();
	}
}
