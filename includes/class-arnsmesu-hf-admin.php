<?php
/**
 * Header & Footer Builder: the ARN Utilities → Header & Footer screens.
 *
 *   list    headers and footers with their display rules; new, duplicate, delete
 *   editor  assets/js/hf-builder.js: structure tree, settings forms drawn from
 *           ARNSMESU_HF_Model schemas, display rules, live preview of the real
 *           site in a frame (the unsaved model is kept per user for a short time)
 *   pages   the "Header & Footer" box of the edit screens and the same choice in
 *           Elementor's page settings: the header and footer of one page before
 *           the display rules (VDX-F-054; ARNSMESU_HF_Rules::PAGE_META)
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_HF_Admin {

	const NONCE = 'arnsmesu_hf';
	const CAP   = 'edit_theme_options';

	/** Nonce action of the box on the edit screens (with the post ID) and the fields of its form. */
	const PAGE_NONCE = 'arnsmesu_hf_page_choice';
	const PAGE_FIELD = 'arnsmesu_hf_page';

	/** Elementor page setting of a type: this prefix and header or footer. */
	const PAGE_SETTING = 'arnsmesu_hf_';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_arnsmesu_hf_action', array( __CLASS__, 'list_action' ) );
		add_action( 'wp_ajax_arnsmesu_hf_save', array( __CLASS__, 'ajax_save' ) );
		add_action( 'wp_ajax_arnsmesu_hf_preview', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'page_box_add' ) );
		add_action( 'save_post', array( __CLASS__, 'page_box_save' ) );
		add_action( 'elementor/documents/register_controls', array( __CLASS__, 'elementor_controls' ) );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'elementor_save' ), 10, 2 );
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
			// A layout in the Trash is not edited (saving it would publish it): its address shows the list.
			if ( ! $post || ARNSMESU_HF::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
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
		$languages = self::plugin_languages();
		$types     = self::multilingual_fields( $types, $languages );
		$locations = self::location_choices();
		// The pages, posts and terms the rules name, a query each, before their names (ruleNames).
		ARNSMESU_Condition_Picker::prime( array( $editing['rules'] ) );
		$data = array(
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
			// Appearance → Menus, for the link under the menu field (VDX-P-273).
			'menusUrl'   => admin_url( 'nav-menus.php' ),
			'locations'  => $locations,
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
				'editMenu'     => __( 'Edit this menu', 'arn-smart-site-utilities-for-elementor' ),
				'manageMenus'  => __( 'Manage menu locations', 'arn-smart-site-utilities-for-elementor' ),
				'newTab'       => __( '(opens in a new tab)', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		if ( $languages ) {
			// The menu of each location in each language, under the "Location" field.
			$data['locationMenus']          = self::location_menus( $locations, $languages );
			$data['i18n']['locationNow']    = sprintf(
				/* translators: %s: WPML or Polylang. */
				__( '%s gives this location a menu in each language (Appearance → Menus → Manage Locations). Now:', 'arn-smart-site-utilities-for-elementor' ),
				self::plugin_name()
			);
			$data['i18n']['locationNoMenu'] = sprintf(
				/* translators: %s: native name of the default language of the site, for example English. */
				__( 'no menu yet (the %s one shows)', 'arn-smart-site-utilities-for-elementor' ),
				reset( $languages )
			);
			$data['i18n']['locationEmpty']  = __( 'no menu yet', 'arn-smart-site-utilities-for-elementor' );
		}
		return $data;
	}

	/* Multilingual sites (VDX-D-03) -------------------------------------- */

	/** WPML or Polylang, as the notes of the builder name it. */
	private static function plugin_name() {
		return 'polylang' === ARNSMESU_Multilingual::plugin() ? 'Polylang' : 'WPML';
	}

	/**
	 * The languages of WPML or Polylang: code => native name, the default language first;
	 * empty without a multilingual plugin.
	 *
	 * @return array<string,string>
	 */
	private static function plugin_languages() {
		if ( ! class_exists( 'ARNSMESU_Multilingual' ) || ! ARNSMESU_Multilingual::active() ) {
			return array();
		}
		$names = array();
		if ( 'polylang' === ARNSMESU_Multilingual::plugin() ) {
			$slugs = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list( array( 'fields' => 'slug' ) ) : array();
			$found = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list( array( 'fields' => 'name' ) ) : array();
			if ( count( $slugs ) === count( $found ) ) {
				$names = array_combine( array_map( array( 'ARNSMESU_Multilingual', 'normalize' ), $slugs ), $found );
			}
		} else {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			foreach ( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) as $code => $language ) {
				$names[ ARNSMESU_Multilingual::normalize( $code ) ] = isset( $language['native_name'] ) ? (string) $language['native_name'] : '';
			}
		}
		$languages = array();
		foreach ( ARNSMESU_Multilingual::languages() as $code ) {
			$languages[ $code ] = ! empty( $names[ $code ] ) ? $names[ $code ] : strtoupper( $code );
		}
		return $languages;
	}

	/**
	 * The fields that follow the multilingual plugin (mock-up parts 5 and 6). With WPML or
	 * Polylang: "Labels" of the language switch says that names shorten on phones, the switch's
	 * own list is off and names the plugin's languages, and a new Menu element starts with the
	 * theme menu location (layouts keep the model's default, "A menu"). Without one: no "Labels"
	 * (the own list has no names or flags), and "Menu source" shows only to an element that uses
	 * a location already, so it can be switched back. A field's sixth part is a note for the
	 * builder: help text, and whether the field is off.
	 *
	 * @param array $types     Element types for the builder.
	 * @param array $languages plugin_languages().
	 * @return array
	 */
	private static function multilingual_fields( array $types, array $languages ) {
		if ( ! $languages ) {
			unset( $types['language']['fields']['labels'] );
			foreach ( $types as $type => $definition ) {
				if ( isset( $definition['fields']['menu_source'] ) ) {
					$types[ $type ]['fields']['menu_source'][4] = array( 'menu_source' => 'location' );
				}
			}
			return $types;
		}
		$types['language']['fields']['labels'] += array( 4 => null );
		$types['language']['fields']['labels'][5] = array( 'help' => __( 'On phones, names are shortened to codes so the header keeps one line.', 'arn-smart-site-utilities-for-elementor' ) );
		$types['language']['fields']['items']    += array(
			3 => array(),
			4 => null,
		);
		$types['language']['fields']['items'][5]  = array(
			'help'     => sprintf(
				/* translators: 1: WPML or Polylang, 2: native names of the languages of the site, for example "English, العربية". */
				__( '%1$s is active: its languages are used (%2$s).', 'arn-smart-site-utilities-for-elementor' ),
				self::plugin_name(),
				implode( ', ', $languages )
			),
			'disabled' => true,
		);
		$types['menu']['fields']['menu_source'][2] = 'location';
		return $types;
	}

	/**
	 * The theme menu locations for the "Location" field, as groups array( label, pairs of
	 * array( value, label ) ): the active theme's, then the plugin's own (registered while WPML
	 * or Polylang runs). Polylang's copies of a location for each language on its menu screen
	 * (location___ar) are left out.
	 *
	 * @return array
	 */
	private static function location_choices() {
		$own_keys = ARNSMESU_HF::menu_locations();
		$theme    = array();
		$own      = array();
		foreach ( get_registered_nav_menus() as $location => $label ) {
			if ( false !== strpos( $location, '___' ) ) {
				continue;
			}
			if ( isset( $own_keys[ $location ] ) ) {
				$own[] = array( (string) $location, $label );
			} else {
				$theme[] = array( (string) $location, $label );
			}
		}
		$groups = array();
		if ( $theme ) {
			/* translators: %s: name of the active theme. */
			$groups[] = array( sprintf( __( 'Theme (%s)', 'arn-smart-site-utilities-for-elementor' ), wp_get_theme()->get( 'Name' ) ), $theme );
		}
		if ( $own ) {
			$groups[] = array( __( 'ARN Utilities Header & Footer', 'arn-smart-site-utilities-for-elementor' ), $own );
		}
		return $groups;
	}

	/**
	 * The menu of each location in each language, for the note under the "Location" field:
	 * location => array( array( language name, code, menu ), … ). The menu is its name; '' for a
	 * language without a menu of its own in the location, where the default language's shows;
	 * false while the location has no menu in the default language either.
	 *
	 * @param array $locations location_choices().
	 * @param array $languages plugin_languages().
	 * @return array
	 */
	private static function location_menus( array $locations, array $languages ) {
		$default = ARNSMESU_Multilingual::default_language();
		$out     = array();
		foreach ( $locations as $group ) {
			foreach ( $group[1] as $pair ) {
				$saved = ARNSMESU_HF::saved_location_menu( $pair[0] );
				$rows  = array();
				foreach ( $languages as $code => $name ) {
					$menu   = $saved ? ARNSMESU_Multilingual::object_id( $saved, 'nav_menu', $code ) : 0;
					$object = $menu && ( $code === $default || $menu !== $saved ) ? wp_get_nav_menu_object( $menu ) : false;
					$rows[] = array( $name, $code, $object ? $object->name : ( $saved ? '' : false ) );
				}
				$out[ $pair[0] ] = $rows;
			}
		}
		return $out;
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
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only notice and view after a redirect.
		$done  = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$trash = isset( $_GET['arnsmesu_status'] ) && 'trash' === sanitize_key( wp_unslash( $_GET['arnsmesu_status'] ) );
		// phpcs:enable
		$in_trash = count( ARNSMESU_HF::layouts( '', 'trash' ) );
		?>
		<div class="wrap arnsmesu-hf-list">
			<h1><?php esc_html_e( 'Header & Footer', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Build headers and footers that work with any theme. Each one can show on the whole site or only on chosen pages; the most specific rule wins. Phone, address, email and social links come from ARN Utilities → Company Data.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php if ( current_theme_supports( 'vendix-header-footer' ) ) : ?>
				<p class="description"><?php esc_html_e( 'Vendix theme: a plain checkout (Customizer → Vendix → Store) keeps the theme\'s plain header and footer there, unless a layout is set for "WooCommerce: Checkout" or for the checkout page. While the theme draws no header and footer of its own ("Draw the theme header and footer" off), a layout of a broad rule shows there in a plain form: the header with its logo, the footer with its copyright line.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
			<?php if ( 'trashed' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Moved to the Trash. You can restore it from the Trash.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
			<?php elseif ( 'restored' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Restored as a draft. Publish it again to show it on the site.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
			<?php elseif ( 'deleted' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Deleted permanently.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
			<?php elseif ( 'duplicated' === $done ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Duplicated as a draft.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
			<?php endif; ?>
			<?php self::conflict_notice(); ?>
			<?php if ( $trash || $in_trash ) : ?>
				<?php // The Trash view (VDX-P-231 #5): deleted layouts, also those Undo setup moved there, can be restored or deleted for good. ?>
				<ul class="subsubsub">
					<li>
						<a href="<?php echo esc_url( ARNSMESU_HF::list_url() ); ?>"<?php echo $trash ? '' : ' class="current" aria-current="page"'; ?>><?php esc_html_e( 'All', 'arn-smart-site-utilities-for-elementor' ); ?></a> |
					</li>
					<li>
						<a href="<?php echo esc_url( add_query_arg( 'arnsmesu_status', 'trash', ARNSMESU_HF::list_url() ) ); ?>"<?php echo $trash ? ' class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'Trash', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( $in_trash ) ); ?>)</span></a>
					</li>
				</ul>
				<div class="clear"></div>
			<?php endif; ?>
			<?php foreach ( array( 'header' => __( 'Headers', 'arn-smart-site-utilities-for-elementor' ), 'footer' => __( 'Footers', 'arn-smart-site-utilities-for-elementor' ) ) as $type => $label ) : ?>
				<div class="arnsmesu-hf-list__head">
					<h2><?php echo esc_html( $label ); ?></h2>
					<?php if ( ! $trash ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'new', $type, ARNSMESU_HF::list_url() ) ); ?>"><?php echo 'footer' === $type ? esc_html__( 'Add footer', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Add header', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					<?php endif; ?>
				</div>
				<?php self::render_table( $type, $trash ); ?>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * The layouts of a type: published and drafts with their actions, or in the
	 * Trash view those in the Trash with Restore (as a draft) and Delete permanently.
	 *
	 * @param string $type  header or footer.
	 * @param bool   $trash Whether the Trash view is shown.
	 */
	private static function render_table( $type, $trash = false ) {
		if ( $trash ) {
			self::render_trash_table( $type );
			return;
		}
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
						· <a class="arnsmesu-hf-list__delete" href="<?php echo esc_url( self::action_url( 'trash', $post->ID ) ); ?>" onclick="return window.confirm('<?php echo esc_js( __( 'Move this layout to the Trash? You can restore it from the Trash.', 'arn-smart-site-utilities-for-elementor' ) ); ?>');"><?php esc_html_e( 'Move to Trash', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * The layouts of a type in the Trash: Restore brings one back as a draft (it
	 * shows again once it is published), Delete permanently removes it.
	 *
	 * @param string $type header or footer.
	 */
	private static function render_trash_table( $type ) {
		$posts = ARNSMESU_HF::layouts( $type, 'trash' );
		if ( ! $posts ) {
			echo '<p class="arnsmesu-hf-list__empty">' . esc_html__( 'The Trash is empty.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped arnsmesu-hf-list__table">
			<thead><tr><th><?php esc_html_e( 'Name', 'arn-smart-site-utilities-for-elementor' ); ?></th><th><?php esc_html_e( 'Moved to the Trash', 'arn-smart-site-utilities-for-elementor' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $posts as $post ) : ?>
				<tr>
					<td><strong><?php echo esc_html( '' !== $post->post_title ? $post->post_title : __( '(no title)', 'arn-smart-site-utilities-for-elementor' ) ); ?></strong></td>
					<td><?php echo esc_html( get_the_modified_date( '', $post ) ); ?></td>
					<td class="arnsmesu-hf-list__actions">
						<a href="<?php echo esc_url( self::action_url( 'restore', $post->ID ) ); ?>"><?php esc_html_e( 'Restore', 'arn-smart-site-utilities-for-elementor' ); ?></a>
						· <a class="arnsmesu-hf-list__delete" href="<?php echo esc_url( self::action_url( 'delete', $post->ID ) ); ?>" onclick="return window.confirm('<?php echo esc_js( __( 'Delete this layout permanently? This cannot be undone.', 'arn-smart-site-utilities-for-elementor' ) ); ?>');"><?php esc_html_e( 'Delete permanently', 'arn-smart-site-utilities-for-elementor' ); ?></a>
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

	/**
	 * Duplicate and move to the Trash from the list; restore (as a draft) and
	 * delete permanently from the Trash view. The front-end index follows the
	 * status change (ARNSMESU_HF::status_changed()).
	 */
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
		$trash_view = add_query_arg( 'arnsmesu_status', 'trash', ARNSMESU_HF::list_url() );
		if ( 'trash' === $action ) {
			wp_trash_post( $post_id );
			// Pages cached with a published layout would keep showing it (as after ajax_save()).
			if ( 'publish' === $post->post_status && class_exists( 'ARNSMESU_Search_Replace' ) ) {
				ARNSMESU_Search_Replace::purge_page_caches();
			}
			wp_safe_redirect( add_query_arg( 'done', 'trashed', ARNSMESU_HF::list_url() ) );
			exit;
		}
		// WordPress brings a post back from the Trash as a draft: the layout shows again once it is published.
		if ( 'restore' === $action && 'trash' === $post->post_status ) {
			wp_untrash_post( $post_id );
			wp_safe_redirect( add_query_arg( 'done', 'restored', $trash_view ) );
			exit;
		}
		// Only a layout in the Trash is deleted for good, as in the lists of WordPress.
		if ( 'delete' === $action && 'trash' === $post->post_status ) {
			wp_delete_post( $post_id, true );
			wp_safe_redirect( add_query_arg( 'done', 'deleted', $trash_view ) );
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

	/* The choice on a page (VDX-F-054) ----------------------------------- */

	/** Post types with the box: public ones with an edit screen, without media and Elementor templates. */
	public static function page_types() {
		$types = get_post_types(
			array(
				'public'  => true,
				'show_ui' => true,
			)
		);
		unset( $types['attachment'], $types['elementor_library'], $types['e-floating-buttons'] );
		return array_values( $types );
	}

	/**
	 * The choices of a type for a post, as value => label: the display rules
	 * (with the layout they choose for the post now), none, then the published
	 * layouts of the type by title.
	 *
	 * @param string  $type header or footer.
	 * @param WP_Post $post Post being edited.
	 * @return array<string,string>
	 */
	public static function page_choices( $type, WP_Post $post ) {
		$now    = ARNSMESU_HF_Rules::rules_choice_for( $post, $type );
		$choice = array(
			/* translators: %s: name of the header or footer the display rules show on this page, or "none". */
			''                          => sprintf( __( 'By display rules (now: %s)', 'arn-smart-site-utilities-for-elementor' ), $now ? self::layout_title( $now['id'] ) : __( 'none', 'arn-smart-site-utilities-for-elementor' ) ),
			ARNSMESU_HF_Rules::PAGE_NONE => 'footer' === $type ? __( 'None (the theme\'s own footer)', 'arn-smart-site-utilities-for-elementor' ) : __( 'None (the theme\'s own header)', 'arn-smart-site-utilities-for-elementor' ),
		);
		$ids    = array_map(
			static function ( $layout ) {
				return (int) $layout['id'];
			},
			ARNSMESU_HF::index( $type )
		);
		if ( ! $ids ) {
			return $choice;
		}
		$layouts = get_posts(
			array(
				'post_type'      => ARNSMESU_HF::POST_TYPE,
				'post_status'    => 'publish',
				'post__in'       => $ids,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'posts_per_page' => count( $ids ),
				'no_found_rows'  => true,
			)
		);
		foreach ( $layouts as $layout ) {
			$choice[ (string) $layout->ID ] = self::layout_title( $layout->ID );
		}
		return $choice;
	}

	/** Title of a layout for the lists; "#ID" without one. */
	private static function layout_title( $layout_id ) {
		$title = get_the_title( $layout_id );
		return '' !== $title ? $title : '#' . (int) $layout_id;
	}

	/**
	 * The value kept for a choice: '' (the display rules decide; the meta goes),
	 * ARNSMESU_HF_Rules::PAGE_NONE, or the ID of a published layout of the type.
	 *
	 * @param string $type header or footer.
	 * @param mixed  $raw  Value sent by the box or by Elementor.
	 * @return string
	 */
	public static function page_choice_value( $type, $raw ) {
		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		if ( ARNSMESU_HF_Rules::PAGE_NONE === $raw ) {
			return $raw;
		}
		if ( '' === $raw || ! ctype_digit( $raw ) ) {
			return '';
		}
		foreach ( ARNSMESU_HF::index( $type ) as $layout ) {
			if ( (int) $layout['id'] === (int) $raw ) {
				return (string) (int) $raw;
			}
		}
		return '';
	}

	/** Write one choice; "by display rules" and a value that is not a choice remove the meta. */
	private static function save_page_choice( $post_id, $type, $raw ) {
		$value = self::page_choice_value( $type, $raw );
		$key   = ARNSMESU_HF_Rules::PAGE_META[ $type ];
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}

	/**
	 * Whether the Page Layout box of the Vendix theme hides the header or the
	 * footer of the post: the theme keeps hiding it, whatever is chosen here.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,bool> header and footer.
	 */
	private static function theme_hides( $post_id ) {
		$options = function_exists( 'vendix_theme_page_options_of' ) ? (array) vendix_theme_page_options_of( $post_id ) : array();
		return array(
			'header' => 'hide' === ( $options['header'] ?? '' ),
			'footer' => 'hide' === ( $options['footer'] ?? '' ),
		);
	}

	/** The theme's note of a hidden part, for the box and the Elementor panel. */
	private static function theme_hides_note( $type ) {
		return 'footer' === $type ? __( 'The theme\'s Page Layout hides the footer on this page.', 'arn-smart-site-utilities-for-elementor' ) : __( 'The theme\'s Page Layout hides the header on this page.', 'arn-smart-site-utilities-for-elementor' );
	}

	public static function page_box_add() {
		foreach ( self::page_types() as $post_type ) {
			add_meta_box( 'arnsmesu-hf-page', __( 'Header & Footer', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'page_box' ), $post_type, 'side', 'default' );
		}
	}

	/** The box: a list per type, the saved choice selected. */
	public static function page_box( WP_Post $post ) {
		wp_nonce_field( self::PAGE_NONCE . '-' . $post->ID, self::PAGE_FIELD . '_nonce' );
		$hides = self::theme_hides( $post->ID );
		$names = array(
			'header' => __( 'Header', 'arn-smart-site-utilities-for-elementor' ),
			'footer' => __( 'Footer', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( ARNSMESU_HF_Rules::PAGE_META as $type => $key ) {
			$current = (string) get_post_meta( $post->ID, $key, true );
			$id      = 'arnsmesu-hf-page-' . $type;
			echo '<p class="post-attributes-label-wrapper"><label class="post-attributes-label" for="' . esc_attr( $id ) . '">' . esc_html( $names[ $type ] ) . '</label></p>';
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( self::PAGE_FIELD . '[' . $type . ']' ) . '" class="widefat">';
			foreach ( self::page_choices( $type, $post ) as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
			if ( $hides[ $type ] ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html( self::theme_hides_note( $type ) ) . '</p></div>';
			}
		}
		echo '<p class="description">' . esc_html__( 'The choice on this page comes before the display rules of the layouts.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
	}

	/** save_post: the box of the edit screen. */
	public static function page_box_save( $post_id ) {
		$nonce = isset( $_POST[ self::PAGE_FIELD . '_nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::PAGE_FIELD . '_nonce' ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::PAGE_NONCE . '-' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// Each value is checked against the choices in page_choice_value().
		$posted = isset( $_POST[ self::PAGE_FIELD ] ) && is_array( $_POST[ self::PAGE_FIELD ] ) ? wp_unslash( $_POST[ self::PAGE_FIELD ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		foreach ( array_keys( ARNSMESU_HF_Rules::PAGE_META ) as $type ) {
			self::save_page_choice( $post_id, $type, isset( $posted[ $type ] ) ? $posted[ $type ] : '' );
		}
	}

	/**
	 * The same choice in Elementor's page settings. The default of each list is
	 * the saved meta, and elementor_save() keeps no copy in the page settings,
	 * so the box of the edit screen and the panel always show the same value.
	 *
	 * @param \Elementor\Core\Base\Document $document Document whose controls are registered.
	 */
	public static function elementor_controls( $document ) {
		if ( ! $document instanceof \Elementor\Core\Base\Document ) {
			return;
		}
		$post = get_post( $document->get_main_id() );
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, self::page_types(), true ) ) {
			return;
		}
		$hides = self::theme_hides( $post->ID );
		$document->start_controls_section(
			'arnsmesu_hf_page_section',
			array(
				'label' => __( 'Header & Footer', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_SETTINGS,
			)
		);
		foreach ( ARNSMESU_HF_Rules::PAGE_META as $type => $key ) {
			$document->add_control(
				self::PAGE_SETTING . $type,
				array(
					'label'   => 'footer' === $type ? __( 'Footer', 'arn-smart-site-utilities-for-elementor' ) : __( 'Header', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => \Elementor\Controls_Manager::SELECT,
					'options' => self::page_choices( $type, $post ),
					'default' => self::page_choice_value( $type, get_post_meta( $post->ID, $key, true ) ),
				)
			);
			if ( $hides[ $type ] ) {
				$document->add_control(
					self::PAGE_SETTING . $type . '_theme_note',
					array(
						'type'            => \Elementor\Controls_Manager::RAW_HTML,
						'raw'             => esc_html( self::theme_hides_note( $type ) ),
						'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
					)
				);
			}
		}
		$document->add_control(
			'arnsmesu_hf_page_note',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'The same choice as the Header & Footer box of the edit screen. It comes before the display rules of the layouts.', 'arn-smart-site-utilities-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$document->end_controls_section();
	}

	/**
	 * elementor/document/after_save: the choice of the page settings goes to the
	 * post meta and leaves the page settings (see elementor_controls()).
	 *
	 * @param \Elementor\Core\Base\Document $document Saved document.
	 * @param array                         $data     Saved data.
	 */
	public static function elementor_save( $document, $data ) {
		if ( ! $document instanceof \Elementor\Core\Base\Document || empty( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return;
		}
		if ( method_exists( $document, 'is_autosave' ) && $document->is_autosave() ) {
			return;
		}
		$post_id = (int) $document->get_main_id();
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$found = false;
		foreach ( array_keys( ARNSMESU_HF_Rules::PAGE_META ) as $type ) {
			if ( array_key_exists( self::PAGE_SETTING . $type, $data['settings'] ) ) {
				self::save_page_choice( $post_id, $type, $data['settings'][ self::PAGE_SETTING . $type ] );
				$found = true;
			}
		}
		$settings = get_post_meta( $post_id, '_elementor_page_settings', true );
		if ( $found && is_array( $settings ) ) {
			foreach ( array_keys( ARNSMESU_HF_Rules::PAGE_META ) as $type ) {
				unset( $settings[ self::PAGE_SETTING . $type ] );
			}
			// Elementor writes these settings slashed; update_post_meta() unslashes, so the backslashes of page CSS stay.
			update_post_meta( $post_id, '_elementor_page_settings', wp_slash( $settings ) );
		}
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
			// A layout moved to the Trash meanwhile is not saved (it would come back published).
			if ( ! $post || ARNSMESU_HF::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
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
