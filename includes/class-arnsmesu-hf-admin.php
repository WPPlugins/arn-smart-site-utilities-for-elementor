<?php
/**
 * Header & Footer Builder: the ARN Utilities → Header & Footer screens.
 *
 *   list    headers and footers with their display rules; new, duplicate, delete
 *   editor  assets/js/hf-builder.js: structure tree, settings forms drawn from
 *           ARNSMESU_HF_Model schemas, display rules, live preview of the real
 *           site in a frame (the unsaved model is kept per user for a short time)
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_HF_Admin {

	const NONCE = 'arnsmesu_hf';
	const CAP   = 'edit_theme_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_arnsmesu_hf_action', array( __CLASS__, 'list_action' ) );
		add_action( 'wp_ajax_arnsmesu_hf_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_arnsmesu_hf_preview', array( __CLASS__, 'ajax_preview' ) );
	}

	public static function menu() {
		add_submenu_page( 'arn-smart-site-utilities-for-elementor', __( 'Header & Footer', 'arn-smart-site-utilities-for-elementor' ), __( 'Header & Footer', 'arn-smart-site-utilities-for-elementor' ), self::CAP, ARNSMESU_HF::ADMIN_PAGE, array( __CLASS__, 'render' ) );
	}

	private static function allowed() {
		return current_user_can( self::CAP );
	}

	/* Assets ------------------------------------------------------------- */

	/** The layout being edited: array( id, type, title, status, model, rules ) or null on the list. */
	private static function editing() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$id  = isset( $_GET['layout'] ) ? absint( $_GET['layout'] ) : 0;
		$new = isset( $_GET['new'] ) ? sanitize_key( wp_unslash( $_GET['new'] ) ) : '';
		// phpcs:enable
		if ( $id ) {
			$post = get_post( $id );
			if ( ! $post || ARNSMESU_HF::POST_TYPE !== $post->post_type ) {
				return null;
			}
			$type  = ARNSMESU_HF::type( $id );
			$model = ARNSMESU_HF::model( $id );
			return array(
				'id'     => $id,
				'type'   => $type,
				'title'  => $post->post_title,
				'status' => 'draft' === $post->post_status ? 'draft' : 'publish',
				'model'  => $model ? ARNSMESU_HF_Model::sanitize( $model, $type ) : ARNSMESU_HF_Model::starter( $type ),
				'rules'  => ARNSMESU_HF::rules( $id ),
			);
		}
		if ( in_array( $new, array( 'header', 'footer' ), true ) ) {
			return array(
				'id'     => 0,
				'type'   => $new,
				'title'  => 'footer' === $new ? __( 'New footer', 'arn-smart-site-utilities-for-elementor' ) : __( 'New header', 'arn-smart-site-utilities-for-elementor' ),
				'status' => 'draft',
				'model'  => ARNSMESU_HF_Model::starter( $new ),
				'rules'  => array(
					'include' => array( 'entire' ),
					'exclude' => array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Display rule list, not a query argument.
				),
			);
		}
		return null;
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, ARNSMESU_HF::ADMIN_PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'arnsmesu-admin', ARNSMESU_URL . 'assets/css/admin.css', array(), ARNSMESU_VERSION );
		wp_enqueue_style( 'arnsmesu-hf-builder', ARNSMESU_URL . 'assets/css/hf-builder.css', array(), ARNSMESU_VERSION );
		$editing = self::editing();
		if ( ! $editing || ! self::allowed() ) {
			return;
		}
		wp_enqueue_media();
		// The single pages and the terms of the display rules are searched in the condition picker.
		ARNSMESU_Condition_Picker::enqueue();
		wp_enqueue_script( 'arnsmesu-hf-builder', ARNSMESU_URL . 'assets/js/hf-builder.js', array( 'arnsmesu-condition-picker' ), ARNSMESU_VERSION, true );
		wp_localize_script( 'arnsmesu-hf-builder', 'arnsmesuHfBuilder', self::script_data( $editing ) );
	}

	private static function script_data( array $editing ) {
		$menus = array( '0' => __( 'Menu of the main location', 'arn-smart-site-utilities-for-elementor' ) );
		foreach ( wp_get_nav_menus() as $menu ) {
			$menus[ (string) $menu->term_id ] = $menu->name;
		}
		$types = array();
		foreach ( ARNSMESU_HF_Model::element_types() as $key => $type ) {
			$types[ $key ] = array(
				'label'  => $type['label'],
				'fields' => $type['fields'],
			);
		}
		// The pages, posts and terms the rules name, a query each, before their names (ruleNames).
		ARNSMESU_Condition_Picker::prime( array( $editing['rules'] ) );
		return array(
			'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( self::NONCE ),
			'listUrl'    => ARNSMESU_HF::list_url(),
			'editUrl'    => ARNSMESU_HF::edit_url( 0 ),
			'homeUrl'    => home_url( '/' ),
			'previewArg' => ARNSMESU_HF_Front::PREVIEW_ARG,
			'layout'     => $editing,
			'schema'     => array(
				'elements' => $types,
				'row'      => ARNSMESU_HF_Model::row_fields(),
				'column'   => ARNSMESU_HF_Model::column_fields(),
				'layout'   => ARNSMESU_HF_Model::layout_fields( $editing['type'] ),
			),
			'limits'     => array(
				'rows'     => ARNSMESU_HF_Model::MAX_ROWS,
				'columns'  => ARNSMESU_HF_Model::MAX_COLUMNS,
				'elements' => ARNSMESU_HF_Model::MAX_ELEMENTS,
			),
			'mobileHidden' => ARNSMESU_HF_Model::MOBILE_HIDDEN,
			'menus'      => $menus,
			'ruleChoices' => ARNSMESU_HF_Rules::choices(),
			// Names of the pages and terms the rules name (post:<ID>, term:<ID>): rule => label, context, missing.
			'ruleNames'  => (object) ARNSMESU_Condition_Picker::names( $editing['rules'] ),
			'tokens'     => array(
				'var(--vendix-color-primary)'   => __( 'Primary', 'arn-smart-site-utilities-for-elementor' ),
				'var(--vendix-color-secondary)' => __( 'Secondary', 'arn-smart-site-utilities-for-elementor' ),
				'var(--vendix-color-accent)'    => __( 'Accent', 'arn-smart-site-utilities-for-elementor' ),
				'var(--vendix-color-heading)'   => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'var(--vendix-color-text)'      => __( 'Text', 'arn-smart-site-utilities-for-elementor' ),
				'var(--vendix-color-muted)'     => __( 'Muted', 'arn-smart-site-utilities-for-elementor' ),
				'var(--vendix-color-border)'    => __( 'Border', 'arn-smart-site-utilities-for-elementor' ),
				'var(--vendix-color-bg-light)'  => __( 'Light background', 'arn-smart-site-utilities-for-elementor' ),
				'var(--vendix-color-bg-dark)'   => __( 'Dark background', 'arn-smart-site-utilities-for-elementor' ),
				'#ffffff'                       => __( 'White', 'arn-smart-site-utilities-for-elementor' ),
				'transparent'                   => __( 'Transparent', 'arn-smart-site-utilities-for-elementor' ),
			),
			'i18n'       => array(
				'structure'    => __( 'Structure', 'arn-smart-site-utilities-for-elementor' ),
				'layout'       => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'rules'        => __( 'Display rules', 'arn-smart-site-utilities-for-elementor' ),
				'row'          => __( 'Row', 'arn-smart-site-utilities-for-elementor' ),
				'column'       => __( 'Column', 'arn-smart-site-utilities-for-elementor' ),
				'aside'        => __( 'Logo block', 'arn-smart-site-utilities-for-elementor' ),
				'addRow'       => __( '+ Add row', 'arn-smart-site-utilities-for-elementor' ),
				'addColumn'    => __( '+ Column', 'arn-smart-site-utilities-for-elementor' ),
				'addElement'   => __( '+ Add element…', 'arn-smart-site-utilities-for-elementor' ),
				'settings'     => __( 'Settings', 'arn-smart-site-utilities-for-elementor' ),
				'moveUp'       => __( 'Move up', 'arn-smart-site-utilities-for-elementor' ),
				'moveDown'     => __( 'Move down', 'arn-smart-site-utilities-for-elementor' ),
				'duplicate'    => __( 'Duplicate', 'arn-smart-site-utilities-for-elementor' ),
				'remove'       => __( 'Remove', 'arn-smart-site-utilities-for-elementor' ),
				'back'         => __( '← Back to the structure', 'arn-smart-site-utilities-for-elementor' ),
				'hideOn'       => __( 'Hide on', 'arn-smart-site-utilities-for-elementor' ),
				'desktop'      => __( 'Desktop', 'arn-smart-site-utilities-for-elementor' ),
				'tablet'       => __( 'Tablet', 'arn-smart-site-utilities-for-elementor' ),
				'mobile'       => __( 'Mobile', 'arn-smart-site-utilities-for-elementor' ),
				'include'      => __( 'Show on', 'arn-smart-site-utilities-for-elementor' ),
				'exclude'      => __( 'Do not show on', 'arn-smart-site-utilities-for-elementor' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Labels of the rule lists, not a query argument.
				'ids'          => __( 'Single pages or posts', 'arn-smart-site-utilities-for-elementor' ),
				'terms'        => __( 'Categories or tags', 'arn-smart-site-utilities-for-elementor' ),
				'save'         => __( 'Save', 'arn-smart-site-utilities-for-elementor' ),
				'saving'       => __( 'Saving…', 'arn-smart-site-utilities-for-elementor' ),
				'saved'        => __( 'Saved.', 'arn-smart-site-utilities-for-elementor' ),
				'failed'       => __( 'The request failed. Reload the page and try again.', 'arn-smart-site-utilities-for-elementor' ),
				'published'    => __( 'Published', 'arn-smart-site-utilities-for-elementor' ),
				'draft'        => __( 'Draft', 'arn-smart-site-utilities-for-elementor' ),
				'title'        => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
				'chooseImage'  => __( 'Choose image', 'arn-smart-site-utilities-for-elementor' ),
				'removeImage'  => __( 'Remove image', 'arn-smart-site-utilities-for-elementor' ),
				'confirmRemove' => __( 'Remove this item?', 'arn-smart-site-utilities-for-elementor' ),
				'unsaved'      => __( 'You have unsaved changes.', 'arn-smart-site-utilities-for-elementor' ),
				'previewing'   => __( 'Updating the preview…', 'arn-smart-site-utilities-for-elementor' ),
				'empty'        => __( 'Empty column', 'arn-smart-site-utilities-for-elementor' ),
				'drag'         => __( 'Drag to move', 'arn-smart-site-utilities-for-elementor' ),
				'custom'       => __( 'Custom', 'arn-smart-site-utilities-for-elementor' ),
				'previewPage'  => __( 'Preview page', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
	}

	/* Screens ------------------------------------------------------------ */

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$editing = self::editing();
		if ( $editing ) {
			echo '<div class="wrap arnsmesu-hf-builder-wrap"><div id="arnsmesu-hf-builder" class="arnsmesu-hf-builder"><p>' . esc_html__( 'Loading the builder…', 'arn-smart-site-utilities-for-elementor' ) . '</p></div></div>';
			return;
		}
		self::render_list();
	}

	private static function render_list() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice after a redirect.
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		?>
		<div class="wrap arnsmesu-hf-list">
			<h1><?php esc_html_e( 'Header & Footer', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Build headers and footers that work with any theme. Each one can show on the whole site or only on chosen pages; the most specific rule wins. Phone, address, email and social links come from ARN Utilities → Company Data.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php if ( current_theme_supports( 'vendix-header-footer' ) ) : ?>
				<p class="description"><?php esc_html_e( 'Vendix theme: a plain checkout (Customizer → Vendix → Store) keeps the theme\'s plain header and footer there, unless a layout is set for "WooCommerce: Checkout" or for the checkout page. While the theme draws no header and footer of its own ("Draw the theme header and footer" off), a layout of a broad rule shows there in a plain form: the header with its logo, the footer with its copyright line.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
			<?php if ( 'deleted' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Deleted.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
			<?php elseif ( 'duplicated' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Duplicated as a draft.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
			<?php endif; ?>
			<?php self::conflict_notice(); ?>
			<?php foreach ( array( 'header' => __( 'Headers', 'arn-smart-site-utilities-for-elementor' ), 'footer' => __( 'Footers', 'arn-smart-site-utilities-for-elementor' ) ) as $type => $label ) : ?>
				<div class="arnsmesu-hf-list__head">
					<h2><?php echo esc_html( $label ); ?></h2>
					<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'new', $type, ARNSMESU_HF::list_url() ) ); ?>"><?php echo 'footer' === $type ? esc_html__( 'Add footer', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Add header', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				</div>
				<?php self::render_table( $type ); ?>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private static function render_table( $type ) {
		$posts = ARNSMESU_HF::layouts( $type );
		if ( ! $posts ) {
			echo '<p class="arnsmesu-hf-list__empty">' . esc_html__( 'None yet. Until one is published, the theme shows its own.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped arnsmesu-hf-list__table">
			<thead><tr><th><?php esc_html_e( 'Name', 'arn-smart-site-utilities-for-elementor' ); ?></th><th><?php esc_html_e( 'Shows on', 'arn-smart-site-utilities-for-elementor' ); ?></th><th><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></th><th><?php esc_html_e( 'Edited', 'arn-smart-site-utilities-for-elementor' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $posts as $post ) : ?>
				<?php $rules = ARNSMESU_HF::rules( $post->ID ); ?>
				<tr>
					<td><strong><a href="<?php echo esc_url( ARNSMESU_HF::edit_url( $post->ID ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a></strong></td>
					<td>
						<?php
						$labels = array_map( array( 'ARNSMESU_HF_Rules', 'label' ), $rules['include'] );
						echo esc_html( $labels ? implode( ', ', $labels ) : '—' );
						if ( $rules['exclude'] ) {
							echo '<br><small>' . esc_html__( 'Not on:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . esc_html( implode( ', ', array_map( array( 'ARNSMESU_HF_Rules', 'label' ), $rules['exclude'] ) ) ) . '</small>';
						}
						?>
					</td>
					<td><?php echo 'publish' === $post->post_status ? esc_html__( 'Published', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Draft', 'arn-smart-site-utilities-for-elementor' ); ?></td>
					<td><?php echo esc_html( get_the_modified_date( '', $post ) ); ?></td>
					<td class="arnsmesu-hf-list__actions">
						<a href="<?php echo esc_url( ARNSMESU_HF::edit_url( $post->ID ) ); ?>"><?php esc_html_e( 'Edit', 'arn-smart-site-utilities-for-elementor' ); ?></a>
						· <a href="<?php echo esc_url( self::action_url( 'duplicate', $post->ID ) ); ?>"><?php esc_html_e( 'Duplicate', 'arn-smart-site-utilities-for-elementor' ); ?></a>
						· <a class="arnsmesu-hf-list__delete" href="<?php echo esc_url( self::action_url( 'delete', $post->ID ) ); ?>" onclick="return window.confirm('<?php echo esc_js( __( 'Delete this layout? It goes to the trash.', 'arn-smart-site-utilities-for-elementor' ) ); ?>');"><?php esc_html_e( 'Delete', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** Other plugins that also replace headers and footers. */
	private static function conflict_notice() {
		$others = array();
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			$others[] = 'Elementor Pro Theme Builder';
		}
		if ( defined( 'HFE_VER' ) ) {
			$others[] = 'Elementor Header & Footer Builder';
		}
		if ( $others ) {
			echo '<div class="notice notice-warning"><p>' . esc_html(
				sprintf(
					/* translators: %s: plugin names. */
					__( 'Also active: %s. If it shows a header or footer on the same pages, the two compete; keep one of them for those pages.', 'arn-smart-site-utilities-for-elementor' ),
					implode( ', ', $others )
				)
			) . '</p></div>';
		}
	}

	private static function action_url( $action, $post_id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=arnsmesu_hf_action&do=' . $action . '&layout=' . (int) $post_id ), 'arnsmesu_hf_' . $action . '_' . (int) $post_id );
	}

	/** Duplicate and delete from the list. */
	public static function list_action() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Checked below with check_admin_referer().
		$action  = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$post_id = isset( $_GET['layout'] ) ? absint( $_GET['layout'] ) : 0;
		// phpcs:enable
		check_admin_referer( 'arnsmesu_hf_' . $action . '_' . $post_id );
		$post = get_post( $post_id );
		if ( ! self::allowed() || ! $post || ARNSMESU_HF::POST_TYPE !== $post->post_type ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		if ( 'delete' === $action ) {
			wp_trash_post( $post_id );
			wp_safe_redirect( add_query_arg( 'done', 'deleted', ARNSMESU_HF::list_url() ) );
			exit;
		}
		if ( 'duplicate' === $action && ARNSMESU_HF::model( $post_id ) ) {
			ARNSMESU_HF::save(
				0,
				/* translators: %s: layout name. */
				sprintf( __( '%s (copy)', 'arn-smart-site-utilities-for-elementor' ), $post->post_title ),
				ARNSMESU_HF::type( $post_id ),
				ARNSMESU_HF::model( $post_id ),
				ARNSMESU_HF::rules( $post_id ),
				'draft'
			);
			wp_safe_redirect( add_query_arg( 'done', 'duplicated', ARNSMESU_HF::list_url() ) );
			exit;
		}
		wp_safe_redirect( ARNSMESU_HF::list_url() );
		exit;
	}

	/* AJAX --------------------------------------------------------------- */

	private static function check_ajax() {
		if ( ! self::allowed() || ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
	}

	private static function posted_json( $field ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in check_ajax(); the model is sanitized against its schema.
		$raw     = isset( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : '';
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		return is_array( $decoded ) ? $decoded : array();
	}

	public static function ajax_save() {
		self::check_ajax();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked in check_ajax().
		$post_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$type    = isset( $_POST['type'] ) && 'footer' === $_POST['type'] ? 'footer' : 'header';
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$status  = isset( $_POST['status'] ) && 'draft' === $_POST['status'] ? 'draft' : 'publish';
		// phpcs:enable
		$was_published = false;
		if ( $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || ARNSMESU_HF::POST_TYPE !== $post->post_type ) {
				wp_send_json_error( array( 'message' => __( 'This layout no longer exists.', 'arn-smart-site-utilities-for-elementor' ) ), 404 );
			}
			$type          = ARNSMESU_HF::type( $post_id );
			$was_published = 'publish' === $post->post_status;
		}
		$result = ARNSMESU_HF::save( $post_id, $title, $type, self::posted_json( 'model' ), self::posted_json( 'rules' ), $status );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 500 );
		}
		// Pages cached with the old header would keep showing it. A draft that was
		// never published is not visible, so the whole site cache stays warm.
		if ( ( 'publish' === $status || $was_published ) && class_exists( 'ARNSMESU_Search_Replace' ) ) {
			ARNSMESU_Search_Replace::purge_page_caches();
		}
		wp_send_json_success(
			array(
				'id'    => $result,
				'model' => ARNSMESU_HF::model( $result ),
				'rules' => ARNSMESU_HF::rules( $result ),
			)
		);
	}

	/** Keep the unsaved model for the preview frame (one hour, this user only). */
	public static function ajax_preview() {
		self::check_ajax();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked in check_ajax().
		$key  = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$type = isset( $_POST['type'] ) && 'footer' === $_POST['type'] ? 'footer' : 'header';
		// phpcs:enable
		if ( ! preg_match( '/^[a-z0-9]{12,32}$/', $key ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown request.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
		}
		set_transient(
			ARNSMESU_HF_Front::preview_option( $key ),
			array(
				'type'  => $type,
				'model' => ARNSMESU_HF_Model::sanitize( self::posted_json( 'model' ), $type ),
			),
			HOUR_IN_SECONDS
		);
		wp_send_json_success();
	}
}
