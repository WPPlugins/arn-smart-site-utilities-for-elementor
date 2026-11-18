<?php
/**
 * Setup wizard: applying the choices, step by step, and Undo setup.
 *
 * steps() lists the steps an apply needs; the screen calls run() once per step,
 * each in its own request, in that order. A step that is done is not done twice
 * (the state keeps the progress). The first step keeps a backup of everything
 * the apply changes (arnsmesu_setup_backup): the raw plugin settings, the theme
 * site type, the front page settings, the menu locations, and the pages, menu
 * and layouts the apply made. Only the last apply is kept; undo() puts it back.
 * An apply that stopped half way goes on from the step that failed; when it has
 * to start from its first step again (a choice changed, or the wizard was
 * started again), that step undoes it first, so the new backup is still the
 * site as it was before.
 *
 * Settings are written the way the settings screens write them: one
 * update_option() per screen (scope), with the scope's full current values and
 * the profile's changes over them, through ARNSMESU_Admin::sanitize_settings(),
 * so every tool cleans its own values. Lists are replaced as a whole.
 *
 * Only for an administrator, in a wp-admin request, and only while ARN Smart
 * Vendix is not active (its own setup takes over then).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard_Apply {

	/** The raw settings copy of a site that had no settings option. */
	const NO_OPTION = '__none__';

	/** Post meta of a layout made by the wizard: its layout type (header or footer). */
	const META_LAYOUT = '_arnsmesu_setup_layout';

	/** Company step field => Company Data key. */
	const COMPANY_KEYS = array(
		'name'     => 'global_company_name',
		'logo'     => 'global_company_logo',
		'phone'    => 'global_company_phone_1',
		'whatsapp' => 'global_company_whatsapp',
		'email'    => 'global_site_email',
		'address'  => 'global_company_address',
	);

	/** Switches the "SEO & schema" feature turns on (their defaults). */
	const SEO_SWITCHES = array(
		'visibility_engine_enabled',
		'seo_enabled',
		'analysis_enabled',
		'social_meta_enabled',
		'schema_enabled',
		'website_schema_enabled',
		'breadcrumb_schema_enabled',
		'sitemap_enabled',
		'sitemap_exclude_noindex',
	);

	/**
	 * The steps an apply of this state needs, in order: step => label for the
	 * progress list.
	 *
	 * @param array $state Setup state (ARNSMESU_Setup_Wizard_Store::state()).
	 * @return array<string,string> Empty while no site type and level are chosen.
	 */
	public static function steps( array $state ) {
		if ( '' === $state['type'] || '' === $state['level'] ) {
			return array();
		}
		$on    = ARNSMESU_Setup_Wizard_Store::features_on( $state );
		$look  = ! $state['look']['skip'];
		$steps = array(
			'backup' => __( 'Back up the current settings', 'arn-smart-site-utilities-for-elementor' ),
		);
		if ( array_filter( $state['company'], 'strlen' ) || self::admin_email_kept( $state ) ) {
			$steps['company'] = __( 'Company details', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $look ) {
			$steps['design'] = __( 'Design System colors and fonts', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( in_array( 'newspaper', $on, true ) ) {
			$steps['smart_features'] = __( 'News widgets', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( in_array( 'seo', $on, true ) ) {
			$steps['visibility'] = __( 'SEO & schema', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( array_intersect( array( 'store_type', 'product_identifiers' ), $on ) ) {
			$steps['woocommerce'] = __( 'Store settings', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $state['sample_pages'] ) {
			$steps['pages'] = __( 'Pages', 'arn-smart-site-utilities-for-elementor' );
			$steps['menu']  = __( 'Main menu', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $look && $state['look']['hf'] ) {
			$steps['hf'] = __( 'Header & footer', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( 'vendix' === get_template() ) {
			$steps['theme'] = __( 'Vendix theme site type', 'arn-smart-site-utilities-for-elementor' );
		}
		$steps['finish'] = __( 'Finish', 'arn-smart-site-utilities-for-elementor' );
		return $steps;
	}

	/**
	 * Run one step of the apply. A step already done in this apply is not done
	 * again; its result is given back.
	 *
	 * @param string $step  Step from steps().
	 * @param array  $state Setup state.
	 * @return array{label:string,notes:string[]}|WP_Error
	 */
	public static function run( $step, array $state ) {
		if ( ! self::allowed() ) {
			return self::refused();
		}
		$step = sanitize_key( (string) $step );
		if ( ! isset( self::steps( $state )[ $step ] ) ) {
			return new WP_Error( 'arnsmesu_setup_step', __( 'This step is not part of the setup.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'backup' !== $step && ( empty( $state['progress']['backup'] ) || ! ARNSMESU_Setup_Wizard_Store::backup() ) ) {
			return new WP_Error( 'arnsmesu_setup_no_backup', __( 'Start the setup again: the backup of this run is missing.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! empty( $state['progress'][ $step ] ) ) {
			return self::answer( $state, $step );
		}

		$method = 'step_' . $step;
		$result = self::$method( $state );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// The step may have written its own results into the state: read it again.
		$state                              = ARNSMESU_Setup_Wizard_Store::state();
		$state['result']['labels'][ $step ] = $result['label'];
		$state['result']['notes'][ $step ]  = $result['notes'];
		$changes                            = array( 'result' => $state['result'] );
		if ( 'finish' === $step ) {
			$changes['progress']   = array();
			$changes['completed']  = 1;
			$changes['applied_at'] = time();
			// The apply changed what every page shows (header and footer, front page, menus, settings):
			// pages cached before it would keep the old look.
			if ( class_exists( 'ARNSMESU_Search_Replace' ) ) {
				ARNSMESU_Search_Replace::purge_page_caches();
			}
		} else {
			$changes['progress']          = $state['progress'];
			$changes['progress'][ $step ] = 1;
		}
		return self::answer( ARNSMESU_Setup_Wizard_Store::update( $changes ), $step );
	}

	/**
	 * What Undo setup brings back and removes, for its confirmation; null when
	 * there is no backup. theme, front and locations say whether the apply changed
	 * the theme site type, the front page and the menu locations.
	 *
	 * @return array{created:int,pages:int,menus:int,hf:int,theme:int,front:int,locations:int}|null
	 */
	public static function undo_summary() {
		$backup = ARNSMESU_Setup_Wizard_Store::backup();
		if ( ! $backup ) {
			return null;
		}
		$posts = self::backup_posts( $backup );
		return array(
			'created'   => (int) $backup['created'],
			'pages'     => count( $posts['pages'] ),
			'menus'     => count( isset( $backup['menus'] ) ? (array) $backup['menus'] : array() ),
			'hf'        => count( $posts['hf'] ),
			'theme'     => empty( $backup['theme'] ) ? 0 : 1,
			'front'     => empty( $backup['front'] ) ? 0 : 1,
			'locations' => empty( $backup['locations'] ) ? 0 : 1,
		);
	}

	/**
	 * Undo the last apply: the plugin settings exactly as they were, the theme
	 * site type, the front page and the menu locations it changed; the pages and
	 * layouts it made go to the Trash, its menu is deleted. The backup is removed
	 * afterwards.
	 *
	 * @return array|WP_Error undo_summary() of what was undone, with notes.
	 */
	public static function undo() {
		if ( ! self::allowed() ) {
			return self::refused();
		}
		$backup = ARNSMESU_Setup_Wizard_Store::backup();
		if ( ! $backup ) {
			return new WP_Error( 'arnsmesu_setup_no_backup', __( 'There is no setup to undo.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$summary = self::undo_summary();
		$notes   = array();

		// The raw copy goes back as it was kept: through the settings sanitizer an older copy would
		// lose the keys of other screens it does not list and the switches that default to on.
		self::without_sanitize(
			static function () use ( $backup ) {
				if ( self::NO_OPTION === $backup['settings'] ) {
					delete_option( ARNSMESU_Admin::OPTION_KEY );
				} else {
					update_option( ARNSMESU_Admin::OPTION_KEY, $backup['settings'] );
				}
			}
		);

		$same_theme = isset( $backup['stylesheet'] ) && get_stylesheet() === $backup['stylesheet'];
		if ( ! empty( $backup['theme'] ) || ! empty( $backup['locations'] ) ) {
			if ( ! $same_theme ) {
				$notes[] = __( 'The theme changed after the setup, so its site type and menu locations were left as they are.', 'arn-smart-site-utilities-for-elementor' );
			} else {
				if ( ! empty( $backup['theme'] ) ) {
					if ( null === $backup['theme_site_type'] ) {
						remove_theme_mod( 'vendix_site_type' );
					} else {
						set_theme_mod( 'vendix_site_type', $backup['theme_site_type'] );
					}
				}
				if ( ! empty( $backup['locations'] ) ) {
					set_theme_mod( 'nav_menu_locations', (array) $backup['nav_menu_locations'] );
				}
			}
		}
		if ( ! empty( $backup['front'] ) ) {
			update_option( 'show_on_front', $backup['show_on_front'] );
			update_option( 'page_on_front', (int) $backup['page_on_front'] );
			update_option( 'page_for_posts', (int) $backup['page_for_posts'] );
		}

		foreach ( self::backup_posts( $backup ) as $ids ) {
			foreach ( $ids as $post_id ) {
				if ( get_post( $post_id ) && 'trash' !== get_post_status( $post_id ) ) {
					wp_trash_post( $post_id );
				}
			}
		}
		foreach ( isset( $backup['menus'] ) ? (array) $backup['menus'] : array() as $menu_id ) {
			if ( wp_get_nav_menu_object( (int) $menu_id ) ) {
				wp_delete_nav_menu( (int) $menu_id );
			}
		}
		ARNSMESU_HF::rebuild_index();
		// Pages cached with the setup's header, footer, front page and menus would keep showing them.
		if ( class_exists( 'ARNSMESU_Search_Replace' ) ) {
			ARNSMESU_Search_Replace::purge_page_caches();
		}

		ARNSMESU_Setup_Wizard_Store::delete_backup();
		ARNSMESU_Setup_Wizard_Store::update(
			array(
				'progress'   => array(),
				'result'     => array(),
				'completed'  => 0,
				'applied_at' => 0,
			)
		);
		$summary['notes'] = $notes;
		return $summary;
	}

	/* Steps --------------------------------------------------------------------- */

	/** A copy of everything the apply may change, before anything changes. */
	private static function step_backup( array $state ) {
		// A finished apply is over: this is a new one with a new backup.
		if ( $state['completed'] ) {
			ARNSMESU_Setup_Wizard_Store::update(
				array(
					'progress'   => array(),
					'result'     => array(),
					'completed'  => 0,
					'applied_at' => 0,
				)
			);
		}
		// An apply that stopped half way and starts again (with changed choices, or after the wizard
		// was started again) is undone first: the new backup is then the site as it was before it,
		// and every step runs from there. A backup of a completed apply is finished.
		$notes  = array();
		$kept   = ARNSMESU_Setup_Wizard_Store::backup();
		$undone = $kept && ! $state['completed'] && empty( $kept['finished'] );
		if ( $undone ) {
			$undo = self::undo();
			if ( is_wp_error( $undo ) ) {
				return $undo;
			}
			$notes = $undo['notes'];
		}

		$settings = get_option( ARNSMESU_Admin::OPTION_KEY, null );
		$vendix   = 'vendix' === get_template();
		ARNSMESU_Setup_Wizard_Store::save_backup(
			array(
				'created'            => time(),
				// Set by the last step: a backup without it belongs to an apply that stopped half way.
				'finished'           => 0,
				'settings'           => null === $settings ? self::NO_OPTION : $settings,
				'stylesheet'         => get_stylesheet(),
				'theme'              => 0,
				'theme_site_type'    => $vendix ? get_theme_mod( 'vendix_site_type', null ) : null,
				'front'              => 0,
				'show_on_front'      => (string) get_option( 'show_on_front' ),
				'page_on_front'      => (int) get_option( 'page_on_front' ),
				'page_for_posts'     => (int) get_option( 'page_for_posts' ),
				'locations'          => 0,
				'nav_menu_locations' => (array) get_theme_mod( 'nav_menu_locations', array() ),
				'posts'              => array(
					'pages' => array(),
					'hf'    => array(),
				),
				'menus'              => array(),
			)
		);
		// The settings are written by scope over the stored values; a site without the option gets an empty one first.
		if ( null === $settings ) {
			self::without_sanitize(
				static function () {
					add_option( ARNSMESU_Admin::OPTION_KEY, array() );
				}
			);
		}
		if ( $undone ) {
			return self::done( __( 'The setup that stopped half way was undone; your settings are saved for Undo setup.', 'arn-smart-site-utilities-for-elementor' ), $notes );
		}
		return self::done( __( 'Your current settings are saved for Undo setup.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * Company Data: the details that were filled in; an empty field changes nothing,
	 * except a company e-mail that is the administrator's address (admin_email_kept()):
	 * it is emptied, so the address is not published. The backup keeps it for Undo.
	 */
	private static function step_company( array $state ) {
		$changes = array();
		$notes   = array();
		foreach ( self::COMPANY_KEYS as $field => $key ) {
			if ( '' !== $state['company'][ $field ] ) {
				$changes[ $key ] = $state['company'][ $field ];
			}
		}
		if ( self::admin_email_kept( $state ) ) {
			$changes['global_site_email'] = '';
			$notes[]                      = __( "The administrator's e-mail address was removed from Company Data so it is not published.", 'arn-smart-site-utilities-for-elementor' );
		}
		$written = self::write_scope( 'company', $changes );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		return self::done( __( 'Company details saved.', 'arn-smart-site-utilities-for-elementor' ), $notes );
	}

	/** Design System: on, with the chosen colors and fonts. */
	private static function step_design( array $state ) {
		$changes = array(
			'design_system_enabled' => 1,
		);
		$palette = ARNSMESU_Setup_Wizard_Profiles::palette( $state['look']['palette'] );
		$fonts   = ARNSMESU_Setup_Wizard_Profiles::font_pair( $state['look']['fonts'] );
		if ( $palette ) {
			$changes['design_color_primary'] = $palette['primary'];
			$changes['design_color_accent']  = $palette['accent'];
		}
		if ( $fonts ) {
			$changes['design_font_ltr']         = $fonts['body'];
			$changes['design_heading_font_ltr'] = $fonts['heading'];
		}
		$written = self::write_scope( 'design', $changes );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		return self::done( __( 'Design System turned on with your colors and fonts.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/** Smart Features: the News Widgets switch. */
	private static function step_smart_features( array $state ) {
		$written = self::write_scope(
			'smart_features',
			array(
				'newspaper' => array( 'enabled' => 1 ),
			)
		);
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		return self::done( __( 'News widgets turned on.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/** SEO & Visibility with its default switches; left off while another SEO plugin is active. */
	private static function step_visibility( array $state ) {
		if ( ARNSMESU_Sitemap::external_seo_active() ) {
			$note = __( 'SEO & schema were not turned on because another SEO plugin is active.', 'arn-smart-site-utilities-for-elementor' );
			return self::done( $note, array( $note ) );
		}
		$changes = array_fill_keys( self::SEO_SWITCHES, 1 );
		$current = ARNSMESU_Admin::get_settings();
		$types   = isset( $current['sitemap_post_types'] ) && is_array( $current['sitemap_post_types'] ) ? $current['sitemap_post_types'] : array();
		$types[] = 'post';
		$types[] = 'page';
		if ( 'store' === $state['type'] && post_type_exists( 'product' ) ) {
			$types[] = 'product';
		}
		$changes['sitemap_post_types'] = array_values( array_unique( $types ) );
		$written                       = self::write_scope( 'visibility', $changes );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		return self::done( __( 'SEO & schema turned on.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/** WooCommerce: the Store Type of what the store sells, and the product identifiers. */
	private static function step_woocommerce( array $state ) {
		if ( ! class_exists( 'WooCommerce', false ) ) {
			$note = __( 'The store settings were not turned on because WooCommerce is not active.', 'arn-smart-site-utilities-for-elementor' );
			return self::done( $note, array( $note ) );
		}
		$on      = ARNSMESU_Setup_Wizard_Store::features_on( $state );
		$changes = array();
		if ( in_array( 'store_type', $on, true ) ) {
			$changes['store_type_enabled'] = 1;
			$changes['store_type_mode']    = $state['store_mode'];
		}
		if ( in_array( 'product_identifiers', $on, true ) ) {
			// The whole field list: the fields keep their labels and the switches the store set.
			$rows = (array) ARNSMESU_Admin::get_settings()['product_identifiers'];
			foreach ( ARNSMESU_Setup_Wizard_Profiles::IDENTIFIERS as $field ) {
				$row            = isset( $rows[ $field ] ) && is_array( $rows[ $field ] ) ? $rows[ $field ] : array();
				$row['enabled'] = 1;
				$row['schema']  = 1;
				$rows[ $field ] = $row;
			}
			$changes['product_identifiers'] = $rows;
		}
		$written = self::write_scope( 'woocommerce', $changes );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		return self::done( __( 'Store settings saved.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/** The sample pages; an existing page with the same slug is used. */
	private static function step_pages( array $state ) {
		$backup  = ARNSMESU_Setup_Wizard_Store::backup();
		$pages   = isset( $state['result']['pages'] ) ? (array) $state['result']['pages'] : array();
		$reason  = ARNSMESU_Setup_Wizard_Pages::unavailable_reason();
		$created = 0;
		$kept    = 0;
		if ( '' !== $reason ) {
			return self::done( $reason, array( $reason ) );
		}
		// The Contact page first: the buttons of the home page link to it.
		$keys = ARNSMESU_Setup_Wizard_Profiles::page_keys( $state['type'] );
		$keys = array_values( array_unique( array_merge( array_intersect( array( 'contact' ), $keys ), $keys ) ) );
		foreach ( $keys as $key ) {
			$existing = ARNSMESU_Setup_Wizard_Pages::existing( $key );
			if ( $existing ) {
				$pages[ $key ] = $existing;
				++$kept;
				continue;
			}
			$page_id = ARNSMESU_Setup_Wizard_Pages::create( $key, $state, $backup['created'] );
			if ( is_wp_error( $page_id ) ) {
				return $page_id;
			}
			$pages[ $key ]              = $page_id;
			$backup['posts']['pages'][] = $page_id;
			++$created;
			// Kept after every page: a failure later in this step still leaves the made pages undoable.
			ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
		}

		// Home becomes the front page only while the site shows its latest posts there.
		if ( ! empty( $pages['home'] ) && 'page' !== get_option( 'show_on_front' ) ) {
			$backup['front'] = 1;
			ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $pages['home'] );
		}

		$result          = $state['result'];
		$result['pages'] = $pages;
		ARNSMESU_Setup_Wizard_Store::update( array( 'result' => $result ) );

		/* translators: %d: number of pages. */
		$label = sprintf( _n( '%d page created.', '%d pages created.', $created, 'arn-smart-site-utilities-for-elementor' ), $created );
		if ( $kept ) {
			/* translators: %d: number of pages. */
			$label .= ' ' . sprintf( _n( '%d existing page used.', '%d existing pages used.', $kept, 'arn-smart-site-utilities-for-elementor' ), $kept );
		}
		return self::done( $label );
	}

	/** The Main menu with the sample pages, in the theme's header location. */
	private static function step_menu( array $state ) {
		$pages = isset( $state['result']['pages'] ) ? (array) $state['result']['pages'] : array();
		$items = array();
		foreach ( ARNSMESU_Setup_Wizard_Profiles::page_keys( $state['type'] ) as $key ) {
			if ( ! empty( $pages[ $key ] ) && 'publish' === get_post_status( (int) $pages[ $key ] ) ) {
				$items[] = (int) $pages[ $key ];
			}
		}
		if ( ! $items ) {
			return self::done( __( 'No menu was made: there are no sample pages.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$backup  = ARNSMESU_Setup_Wizard_Store::backup();
		$menu_id = self::setup_menu();
		if ( ! $menu_id ) {
			$names = self::menu_names();
			$name  = wp_get_nav_menu_object( $names[0] ) ? $names[1] : $names[0];
			if ( wp_get_nav_menu_object( $name ) ) {
				/* translators: 1: menu name ("Main menu"), 2: the second menu name ("Main menu (Vendix)"). */
				$note = sprintf( __( 'No menu was made: the site already has menus named "%1$s" and "%2$s".', 'arn-smart-site-utilities-for-elementor' ), $names[0], $names[1] );
				return self::done( $note, array( $note ) );
			}
			$made = wp_create_nav_menu( $name );
			if ( is_wp_error( $made ) ) {
				return $made;
			}
			$menu_id = (int) $made;
			add_term_meta( $menu_id, ARNSMESU_Setup_Wizard_Pages::META, (int) $backup['created'], true );
			$backup['menus'][] = $menu_id;
			ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
		}

		$listed = array();
		foreach ( (array) wp_get_nav_menu_items( $menu_id, array( 'post_status' => 'any' ) ) as $item ) {
			if ( isset( $item->object, $item->object_id ) && 'page' === $item->object ) {
				$listed[] = (int) $item->object_id;
			}
		}
		foreach ( $items as $page_id ) {
			if ( in_array( $page_id, $listed, true ) ) {
				continue;
			}
			$item = wp_update_nav_menu_item(
				$menu_id,
				0,
				array(
					'menu-item-object-id' => $page_id,
					'menu-item-object'    => 'page',
					'menu-item-type'      => 'post_type',
					'menu-item-status'    => 'publish',
				)
			);
			if ( is_wp_error( $item ) ) {
				return $item;
			}
		}

		$location  = self::menu_location();
		$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
		$placed    = false;
		if ( '' !== $location && ( 'vendix' === get_template() || empty( $locations[ $location ] ) ) ) {
			if ( ! isset( $locations[ $location ] ) || (int) $locations[ $location ] !== $menu_id ) {
				$backup['locations'] = 1;
				ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
				$locations[ $location ] = $menu_id;
				set_theme_mod( 'nav_menu_locations', $locations );
			}
			$placed = true;
		}

		$result         = $state['result'];
		$result['menu'] = $menu_id;
		ARNSMESU_Setup_Wizard_Store::update( array( 'result' => $result ) );
		if ( $placed ) {
			return self::done( __( 'Main menu made and placed in the header.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		// The menu shows nowhere yet: a note, so the progress list and the done screen say it.
		$note = __( 'Main menu made. Place it in Appearance → Menus.', 'arn-smart-site-utilities-for-elementor' );
		return self::done( $note, array( $note ) );
	}

	/**
	 * A simple header and footer of the site type as site-wide layouts. A layout an
	 * earlier apply made is used again, not made twice. A site-wide layout the site
	 * already has stays as it is; the new one shows instead (the newest wins).
	 */
	private static function step_hf( array $state ) {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return new WP_Error( 'arnsmesu_setup_forbidden', __( 'You are not allowed to add header and footer layouts.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$backup = ARNSMESU_Setup_Wizard_Store::backup();
		$made   = isset( $state['result']['hf'] ) ? (array) $state['result']['hf'] : array();
		$pages  = isset( $state['result']['pages'] ) ? (array) $state['result']['pages'] : array();
		$menu   = isset( $state['result']['menu'] ) ? (int) $state['result']['menu'] : 0;
		$titles = self::in_site_language(
			static function () {
				return array(
					'header' => __( 'Simple header (setup)', 'arn-smart-site-utilities-for-elementor' ),
					'footer' => __( 'Simple footer (setup)', 'arn-smart-site-utilities-for-elementor' ),
				);
			}
		);
		foreach ( array( 'header', 'footer' ) as $type ) {
			$layout_id = self::setup_layout( $type );
			if ( ! $layout_id ) {
				$model     = self::in_site_language(
					static function () use ( $type, $state, $pages, $menu ) {
						return 'header' === $type ? self::header_model( $state['type'], $pages, $menu ) : self::footer_model( $menu );
					}
				);
				$layout_id = ARNSMESU_HF::save(
					0,
					$titles[ $type ],
					$type,
					$model,
					array(
						'include' => array( 'entire' ),
						'exclude' => array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Display rule list, not a query argument.
					),
					'publish'
				);
				if ( is_wp_error( $layout_id ) ) {
					return $layout_id;
				}
				update_post_meta( $layout_id, ARNSMESU_Setup_Wizard_Pages::META, (int) $backup['created'] );
				update_post_meta( $layout_id, self::META_LAYOUT, $type );
				$backup['posts']['hf'][] = (int) $layout_id;
				ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
			}
			$made[ $type ] = (int) $layout_id;
		}

		$result       = $state['result'];
		$result['hf'] = $made;
		ARNSMESU_Setup_Wizard_Store::update( array( 'result' => $result ) );
		return self::done( __( 'Header and footer added.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/** The site type of the Vendix theme (Customizer → Vendix). */
	private static function step_theme( array $state ) {
		$backup          = ARNSMESU_Setup_Wizard_Store::backup();
		$backup['theme'] = 1;
		ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
		set_theme_mod( 'vendix_site_type', $state['type'] );
		$types = ARNSMESU_Setup_Wizard_Profiles::types();
		/* translators: %s: site type, e.g. Online Store. */
		return self::done( sprintf( __( 'Vendix theme site type: %s.', 'arn-smart-site-utilities-for-elementor' ), $types[ $state['type'] ]['label'] ) );
	}

	/** The apply is complete: its backup is marked finished, so a later apply takes a new one. */
	private static function step_finish( array $state ) {
		$backup             = ARNSMESU_Setup_Wizard_Store::backup();
		$backup['finished'] = 1;
		ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
		return self::done( __( 'Setup complete.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/* Header and footer --------------------------------------------------------- */

	/**
	 * The header of a site type: the logo, the menu and, at the end, a contact
	 * button (business, with a Contact page), the search (news) or the product
	 * search with the account and cart icons (store; the account icon is hidden on phones).
	 *
	 * @param string $type  Site type.
	 * @param array  $pages Page key => ID of the sample pages.
	 * @param int    $menu  The Main menu, 0 for the menu of the theme's location.
	 * @return array Header & Footer model.
	 */
	private static function header_model( $type, array $pages, $menu ) {
		$end = array();
		if ( 'business' === $type && ! empty( $pages['contact'] ) ) {
			$end[] = ARNSMESU_HF_Model::element(
				'button',
				array(
					'text' => __( 'Contact us', 'arn-smart-site-utilities-for-elementor' ),
					'url'  => (string) get_permalink( (int) $pages['contact'] ),
				),
				'header'
			);
		} elseif ( 'news' === $type ) {
			$end[] = ARNSMESU_HF_Model::element( 'search', array(), 'header' );
		} elseif ( 'store' === $type ) {
			$end[] = ARNSMESU_HF_Model::element( 'search', array( 'products' => 1 ), 'header' );
			// Phones keep the search and the cart next to the logo and the menu button: three icons
			// would wrap the cart under the others on a 375 px screen. "Hide on" shows the account again.
			$account            = ARNSMESU_HF_Model::element( 'account', array(), 'header' );
			$account['hide_on'] = array( 'mobile' );
			$end[]              = $account;
			$end[]              = ARNSMESU_HF_Model::element( 'cart', array(), 'header' );
		}
		$columns = array(
			ARNSMESU_HF_Model::column( array(), array( ARNSMESU_HF_Model::element( 'logo', array( 'source' => self::logo_source() ), 'header' ) ) ),
			ARNSMESU_HF_Model::column(
				array(
					'width' => 'fill',
					'align' => 'center',
				),
				array( ARNSMESU_HF_Model::element( 'menu', array( 'menu' => $menu ), 'header' ) )
			),
		);
		if ( $end ) {
			$columns[] = ARNSMESU_HF_Model::column( array( 'align' => 'end' ), $end );
		}
		return array(
			'version'  => ARNSMESU_HF_Model::VERSION,
			'type'     => 'header',
			'settings' => ARNSMESU_HF_Model::defaults( ARNSMESU_HF_Model::layout_fields( 'header' ) ),
			'rows'     => array(
				ARNSMESU_HF_Model::row(
					array(
						'height_desktop' => 84,
						'height_mobile'  => 64,
						'border_bottom'  => 'var(--vendix-color-border)',
					),
					$columns
				),
			),
		);
	}

	/**
	 * The footer: the logo, the company name and social links; the Main menu;
	 * the contact details Company Data holds; below, the copyright and a link to
	 * the published privacy policy page.
	 *
	 * @param int $menu The Main menu, 0 when the setup made none.
	 * @return array Header & Footer model.
	 */
	private static function footer_model( $menu ) {
		$columns = array(
			ARNSMESU_HF_Model::column(
				array(
					'width' => 'fill',
					'stack' => 1,
					'gap'   => 16,
				),
				array(
					ARNSMESU_HF_Model::element( 'logo', array( 'source' => self::logo_source() ) ),
					ARNSMESU_HF_Model::element( 'text', array( 'content' => '{company}' ) ),
					ARNSMESU_HF_Model::element( 'social' ),
				)
			),
		);
		if ( $menu ) {
			$columns[] = ARNSMESU_HF_Model::column(
				array(
					'width' => '20',
					'stack' => 1,
				),
				array(
					ARNSMESU_HF_Model::element(
						'links',
						array(
							'title' => __( 'Pages', 'arn-smart-site-utilities-for-elementor' ),
							'menu'  => $menu,
							'items' => '',
						)
					),
				)
			);
		}
		$contact = array();
		foreach ( array( 'phone' => 'company_phone_1', 'email' => 'site_email', 'address' => 'company_address' ) as $field => $company_field ) {
			$value = ARNSMESU_Global_Company_Information::value( $company_field );
			// The administrator's address (an older default of the company e-mail) is not published.
			if ( '' === $value || ( 'email' === $field && ARNSMESU_Setup_Wizard_Profiles::is_admin_email( $value ) ) ) {
				continue;
			}
			$contact[] = ARNSMESU_HF_Model::element( 'contact', array( 'field' => $field ) );
		}
		if ( $contact ) {
			$columns[] = ARNSMESU_HF_Model::column(
				array(
					'width' => '25',
					'stack' => 1,
					'gap'   => 10,
				),
				$contact
			);
		}

		$bottom  = array(
			ARNSMESU_HF_Model::column( array( 'width' => 'fill' ), array( ARNSMESU_HF_Model::element( 'copyright' ) ) ),
		);
		$privacy = get_privacy_policy_url();
		if ( '' !== $privacy ) {
			$bottom[] = ARNSMESU_HF_Model::column(
				array( 'align' => 'end' ),
				array(
					ARNSMESU_HF_Model::element(
						'links',
						array(
							'title'  => '',
							'inline' => 1,
							'size'   => 13,
							'items'  => __( 'Privacy Policy', 'arn-smart-site-utilities-for-elementor' ) . '|' . $privacy,
						)
					),
				)
			);
		}
		return array(
			'version'  => ARNSMESU_HF_Model::VERSION,
			'type'     => 'footer',
			'settings' => ARNSMESU_HF_Model::defaults( ARNSMESU_HF_Model::layout_fields( 'footer' ) ),
			'rows'     => array(
				ARNSMESU_HF_Model::row(
					array(
						'height_desktop' => 0,
						'padding_y'      => 56,
						'gap'            => 40,
					),
					$columns
				),
				ARNSMESU_HF_Model::row(
					array(
						'height_desktop' => 64,
						'border_top'     => 'var(--vendix-color-border)',
					),
					$bottom
				),
			),
		);
	}

	/** Where the logo comes from: the Company Data logo, the theme's site logo, or the site name. */
	private static function logo_source() {
		if ( '' !== ARNSMESU_Global_Company_Information::value( 'company_logo' ) ) {
			return 'company';
		}
		return get_theme_mod( 'custom_logo' ) ? 'site' : 'text';
	}

	/* Helpers ------------------------------------------------------------------- */

	/**
	 * Whether Company Data keeps the administrator's address as the company e-mail
	 * (an older default) while the company step left the e-mail empty: Apply empties
	 * it then, so the schema, widgets, shortcodes and layouts do not publish it.
	 *
	 * @param array $state Setup state.
	 * @return bool
	 */
	public static function admin_email_kept( array $state ) {
		if ( '' !== $state['company']['email'] ) {
			return false;
		}
		$settings = ARNSMESU_Admin::get_settings();
		return ARNSMESU_Setup_Wizard_Profiles::is_admin_email( isset( $settings['global_site_email'] ) ? (string) $settings['global_site_email'] : '' );
	}

	/** An administrator, while ARN Smart Vendix is not active (its own setup runs then). */
	private static function allowed() {
		return current_user_can( 'manage_options' ) && ! defined( 'ARNMRTVNDX_VERSION' );
	}

	/** The answer of a request allowed() refuses. */
	private static function refused() {
		if ( defined( 'ARNMRTVNDX_VERSION' ) ) {
			return new WP_Error( 'arnsmesu_setup_pro', __( 'Vendix Pro is active: its own setup takes over.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return new WP_Error( 'arnsmesu_setup_forbidden', __( 'Only an administrator can apply or undo the setup.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/** A step result. */
	private static function done( $label, array $notes = array() ) {
		return array(
			'label' => (string) $label,
			'notes' => array_values( array_map( 'strval', $notes ) ),
		);
	}

	/** The kept result of a step. */
	private static function answer( array $state, $step ) {
		return array(
			'label' => isset( $state['result']['labels'][ $step ] ) ? (string) $state['result']['labels'][ $step ] : '',
			'notes' => isset( $state['result']['notes'][ $step ] ) ? (array) $state['result']['notes'][ $step ] : array(),
		);
	}

	/**
	 * Write one settings scope the way its screen does: the scope's full current
	 * values, the changes over them (a tool array is merged one level deep, a
	 * list is replaced), one update_option() through the settings sanitizer.
	 *
	 * @param string $scope   Scope of ARNSMESU_Admin::settings_scope_keys().
	 * @param array  $changes Setting key => value.
	 * @return true|WP_Error
	 */
	private static function write_scope( $scope, array $changes ) {
		$keys = ARNSMESU_Admin::settings_scope_keys( $scope );
		if ( ! $keys ) {
			return new WP_Error( 'arnsmesu_setup_scope', __( 'The settings section could not be verified. No Site Utilities settings were changed.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$input = array_intersect_key( ARNSMESU_Admin::get_settings(), array_flip( $keys ) );
		if ( 'smart_features' === $scope ) {
			// The tools keep their settings under one key each: saved values over their defaults.
			$input['admin_notes']   = ARNSMESU_Admin_Notes::settings();
			$input['preview_links'] = ARNSMESU_Preview_Links::settings();
			$input['site_banner']   = self::banner_fields( ARNSMESU_Site_Banner::settings() );
			$input['newspaper']     = ARNSMESU_News::settings();
			if ( isset( $input['quick_menu_items'] ) && is_array( $input['quick_menu_items'] ) ) {
				$input['quick_menu_items'] = self::quick_menu_rows( $input['quick_menu_items'] );
			}
		}
		foreach ( $changes as $key => $value ) {
			if ( is_array( $value ) && ! wp_is_numeric_array( $value ) && isset( $input[ $key ] ) && is_array( $input[ $key ] ) ) {
				$input[ $key ] = array_merge( $input[ $key ], $value );
			} else {
				$input[ $key ] = $value;
			}
		}
		$input['_settings_scope'] = $scope;

		// The settings screens register the sanitizer on admin_init; a request without it registers it here.
		if ( false === has_filter( 'sanitize_option_' . ARNSMESU_Admin::OPTION_KEY, array( 'ARNSMESU_Admin', 'sanitize_settings' ) ) ) {
			ARNSMESU_Admin::register_settings();
		}
		update_option( ARNSMESU_Admin::OPTION_KEY, $input );
		return true;
	}

	/**
	 * Quick Menu rows as the Smart Features screen sends them: the extra filters
	 * as one "key=value&key=value" text, the only form the settings sanitizer
	 * reads (it keeps them as an array).
	 *
	 * @param array $rows Stored Quick Menu rows.
	 * @return array
	 */
	private static function quick_menu_rows( array $rows ) {
		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) || ! isset( $row['extra_query'] ) || ! is_array( $row['extra_query'] ) ) {
				continue;
			}
			$pairs = array();
			foreach ( $row['extra_query'] as $key => $value ) {
				$pairs[] = $key . '=' . $value;
			}
			$rows[ $index ]['extra_query'] = implode( '&', $pairs );
		}
		return $rows;
	}

	/**
	 * Site Banner fields as the Smart Features screen sends them: the image as its
	 * address (the sanitizer keeps it as the attachment ID, image_desktop).
	 *
	 * @param array $banner Stored Site Banner settings.
	 * @return array
	 */
	private static function banner_fields( array $banner ) {
		$image           = (int) $banner['image_desktop'];
		$banner['image'] = $image ? (string) wp_get_attachment_url( $image ) : '';
		return $banner;
	}

	/**
	 * Run a write without the settings sanitizer: the raw backup copy, and the
	 * empty option of a site that never saved the settings.
	 *
	 * @param callable $write Writes the option.
	 */
	private static function without_sanitize( callable $write ) {
		$hook     = 'sanitize_option_' . ARNSMESU_Admin::OPTION_KEY;
		$callback = array( 'ARNSMESU_Admin', 'sanitize_settings' );
		$priority = has_filter( $hook, $callback );
		if ( false !== $priority ) {
			remove_filter( $hook, $callback, $priority );
		}
		$write();
		if ( false !== $priority ) {
			add_filter( $hook, $callback, $priority );
		}
	}

	/** Names of the wizard's menu: "Main menu", and a second name when a menu of the site has the first. */
	private static function menu_names() {
		return self::in_site_language(
			static function () {
				$name = __( 'Main menu', 'arn-smart-site-utilities-for-elementor' );
				/* translators: %s: menu name ("Main menu"). */
				return array( $name, sprintf( __( '%s (Vendix)', 'arn-smart-site-utilities-for-elementor' ), $name ) );
			}
		);
	}

	/** The menu an earlier apply made (it carries the setup marker), 0 when there is none. */
	private static function setup_menu() {
		$menus = get_terms(
			array(
				'taxonomy'   => 'nav_menu',
				'hide_empty' => false,
				'meta_key'   => ARNSMESU_Setup_Wizard_Pages::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A few menus, setup request only.
				'fields'     => 'ids',
				'number'     => 1,
			)
		);
		return is_array( $menus ) && $menus ? (int) $menus[0] : 0;
	}

	/**
	 * The header menu location: menu-1 in the Vendix theme, the first location
	 * of another theme, '' for a theme without locations.
	 *
	 * @return string
	 */
	private static function menu_location() {
		$registered = get_registered_nav_menus();
		if ( 'vendix' === get_template() && isset( $registered['menu-1'] ) ) {
			return 'menu-1';
		}
		$keys = array_keys( $registered );
		return $keys ? (string) $keys[0] : '';
	}

	/** A published layout of this type an earlier apply made, 0 when there is none. */
	private static function setup_layout( $type ) {
		foreach ( ARNSMESU_HF::layouts( $type ) as $layout ) {
			if ( 'publish' === $layout->post_status && $type === get_post_meta( $layout->ID, self::META_LAYOUT, true ) ) {
				return (int) $layout->ID;
			}
		}
		return 0;
	}

	/**
	 * Posts a backup lists, by kind, as IDs.
	 *
	 * @param array $backup Backup.
	 * @return array{pages:int[],hf:int[]}
	 */
	private static function backup_posts( array $backup ) {
		$posts = array();
		foreach ( array( 'pages', 'hf' ) as $kind ) {
			$posts[ $kind ] = isset( $backup['posts'][ $kind ] ) ? array_map( 'intval', (array) $backup['posts'][ $kind ] ) : array();
		}
		return $posts;
	}

	/**
	 * A value worked out in the language of the site (page content, menu and
	 * layout names), not in the administrator's language.
	 *
	 * @param callable $callback Returns the value.
	 * @return mixed
	 */
	private static function in_site_language( callable $callback ) {
		$switched = switch_to_locale( get_locale() );
		$value    = $callback();
		if ( $switched ) {
			restore_previous_locale();
		}
		return $value;
	}
}
