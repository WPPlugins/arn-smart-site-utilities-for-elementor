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
 * Undo setup of a finished apply may put back its settings and design or remove
 * its content on their own (PARTS); the backup stays until both are undone. After
 * every step the posts and menus the apply made so far get a fingerprint
 * (PRINT_META, stamp()), and a post the site owner saves later is marked as theirs
 * (owner_saved(), hooked in every request); what the site owner changed since stays
 * when Undo setup removes the content, with the images such a post uses, and the
 * notes name it.
 *
 * Settings are written the way the settings screens write them: one
 * update_option() per screen (scope), with the scope's full current values and
 * the profile's changes over them, through ARNSMESU_Admin::sanitize_settings(),
 * so every tool cleans its own values. Lists are replaced as a whole. A catalog
 * feature of a site type may name its settings ('modules'); the "modules" step
 * writes them the same way, one write per scope.
 *
 * The site type registry (ARNSMESU_Setup_Wizard_Types, VDX-F-072 a) adds its own
 * steps (a "Class::method" callback each, run after the header and footer and
 * before the theme step) and its own kinds of made posts. A step records what it
 * makes with remember( $kind, $post_id ); Undo setup trashes or force-deletes each
 * kind by its policy (backup_kinds(); attachments are deleted, they have no Trash).
 * The finish step keeps the type and variant (arnsmesu_site_type), Undo setup puts
 * the one before back. The hooks: filter arnsmesu/setup/apply_steps ($steps,
 * $state), filter arnsmesu/setup/backup_kinds ($kinds), action arnsmesu/setup/applied
 * ($state, $backup) after the last step, filter arnsmesu/setup/keep_post ($keep,
 * $post_id, $kind) before Undo setup deletes a made post for good (keeps()), action
 * arnsmesu/setup/undone ($summary) after Undo setup (its listeners add what they
 * left in place to the notes with undone_note()) and action
 * arnsmesu/setup/settings_undone ($summary, $backup) when the settings go back on
 * their own (the content was undone on its own before, or it stays).
 *
 * Only for an administrator, in a wp-admin request, and only while ARN Smart
 * Vendix is not active (its own setup takes over then); owner_saved() only marks
 * a post.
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

	/** Post meta and term meta (menus) of what an apply made: its fingerprint after the step that last touched it (stamp()). */
	const PRINT_META = '_arnsmesu_setup_print';

	/** PRINT_META of a post the site owner saved after the apply made it (owner_saved()); no fingerprint is ever this. */
	const EDITED = 'edited';

	/** The parts Undo setup can undo on their own, for a finished apply: its settings and design, its content. */
	const PARTS = array( 'settings', 'content' );

	/** Most names of kept items a note lists. */
	const KEPT_NAMES = 5;

	/** The demo step of each part of the demo content (ARNSMESU_Setup_Wizard_Store::DEMO_PARTS, includes/setup-demo/wizard-steps.php). */
	const DEMO_STEPS = array(
		'pages'   => 'demo_pages',
		'records' => 'demo_records',
	);

	/** The demo steps both parts need: the content types and the demo images. */
	const DEMO_SHARED_STEPS = array( 'demo_setup', 'demo_media' );

	/** Company step field => Company Data key (the site title, tagline and site icon are WordPress options: IDENTITY_OPTIONS). */
	const COMPANY_KEYS = array(
		'name'             => 'global_company_name',
		'logo'             => 'global_company_logo',
		'phone'            => 'global_company_phone_1',
		'whatsapp'         => 'global_company_whatsapp',
		'email'            => 'global_site_email',
		'address'          => 'global_company_address',
		'hours'            => 'global_company_hours',
		'social_facebook'  => 'global_social_facebook',
		'social_instagram' => 'global_social_instagram',
		'social_linkedin'  => 'global_social_linkedin',
		'social_x'         => 'global_social_x',
		'social_youtube'   => 'global_social_youtube',
		'social_tiktok'    => 'global_social_tiktok',
	);

	/** Company step field => WordPress option of the site title, tagline and site icon (kept in the backup for Undo setup). */
	const IDENTITY_OPTIONS = array(
		'site_title' => 'blogname',
		'tagline'    => 'blogdescription',
		'site_icon'  => 'site_icon',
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

	/** @var bool Whether a step of the apply runs in this request (its own saves are not the site owner's). */
	private static $in_step = false;

	/** @var string[] Notes the listeners of arnsmesu/setup/undone added in the running Undo setup (undone_note()). */
	private static $undone_notes = array();

	/**
	 * The steps an apply of this state needs, in order: step => label for the
	 * progress list. The filter arnsmesu/setup/apply_steps may change the list; the
	 * backup stays first and the finish last, and a step it adds runs only when it
	 * is a step of the engine or of the site type (its callback).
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
		if ( array_filter( array_intersect_key( $state['company'], self::COMPANY_KEYS ), 'strlen' ) || self::admin_email_kept( $state ) || self::identity_changes( $state ) ) {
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
		if ( self::module_changes( $state ) ) {
			$steps['modules'] = __( 'Feature settings', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $state['sample_pages'] ) {
			$steps['pages'] = __( 'Pages', 'arn-smart-site-utilities-for-elementor' );
			$steps['menu']  = __( 'Main menu', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $look && $state['look']['hf'] ) {
			$steps['hf'] = __( 'Header & footer', 'arn-smart-site-utilities-for-elementor' );
		}
		foreach ( self::custom_steps( $state ) as $id => $step ) {
			$steps[ $id ] = $step['label'];
		}
		if ( 'vendix' === get_template() ) {
			$steps['theme'] = __( 'Vendix theme site type', 'arn-smart-site-utilities-for-elementor' );
		}
		$steps['finish'] = __( 'Finish', 'arn-smart-site-utilities-for-elementor' );

		$filtered = apply_filters( 'arnsmesu/setup/apply_steps', $steps, $state );
		if ( ! is_array( $filtered ) ) {
			return $steps;
		}
		$list = array( 'backup' => $steps['backup'] );
		foreach ( $filtered as $id => $label ) {
			if ( is_string( $id ) && '' !== $id && sanitize_key( $id ) === $id && is_string( $label ) && ! in_array( $id, array( 'backup', 'finish' ), true ) ) {
				$list[ $id ] = $label;
			}
		}
		$list['finish'] = $steps['finish'];
		return $list;
	}

	/**
	 * The site type's own steps this state runs: id => label, callback, feature
	 * (a step tied to a feature runs only while it is on). The demo steps of a part the
	 * Apply screen leaves out (demo_scope) do not run; without any part, neither do the
	 * content types and the demo images.
	 *
	 * @param array $state Setup state.
	 * @return array<string,array>
	 */
	private static function custom_steps( array $state ) {
		$definition = ARNSMESU_Setup_Wizard_Types::definition( $state['type'], $state['variant'] );
		$on         = ARNSMESU_Setup_Wizard_Store::features_on( $state );
		$parts      = self::demo_parts( $state );
		$left_out   = array();
		foreach ( $parts as $part ) {
			if ( empty( $state['demo_scope'][ $part ] ) ) {
				$left_out[] = self::DEMO_STEPS[ $part ];
			}
		}
		if ( $parts && count( $left_out ) === count( $parts ) ) {
			$left_out = array_merge( $left_out, self::DEMO_SHARED_STEPS );
		}
		$steps = array();
		foreach ( $definition ? $definition['steps'] : array() as $id => $step ) {
			if ( ( '' === $step['feature'] || in_array( $step['feature'], $on, true ) ) && ! in_array( $id, $left_out, true ) ) {
				$steps[ $id ] = $step;
			}
		}
		return $steps;
	}

	/**
	 * The parts of the demo content the site type of this state installs (DEMO_STEPS whose
	 * step it has and runs), for the boxes of the Apply screen (PZ-TF-02).
	 *
	 * @param array $state Setup state.
	 * @return string[] Of ARNSMESU_Setup_Wizard_Store::DEMO_PARTS.
	 */
	public static function demo_parts( array $state ) {
		$definition = ARNSMESU_Setup_Wizard_Types::definition( $state['type'], $state['variant'] );
		$on         = ARNSMESU_Setup_Wizard_Store::features_on( $state );
		$parts      = array();
		foreach ( self::DEMO_STEPS as $part => $id ) {
			$step = $definition && isset( $definition['steps'][ $id ] ) ? $definition['steps'][ $id ] : null;
			if ( $step && ( '' === $step['feature'] || in_array( $step['feature'], $on, true ) ) ) {
				$parts[] = $part;
			}
		}
		return $parts;
	}

	/**
	 * The settings the features that are on name ('modules'), by scope: scope =>
	 * key => value, in the catalog's order (a later feature wins a shared key).
	 *
	 * @param array $state Setup state.
	 * @return array<string,array>
	 */
	private static function module_changes( array $state ) {
		$features = ARNSMESU_Setup_Wizard_Profiles::features( $state['type'], $state['level'], $state['variant'] );
		$changes  = array();
		foreach ( ARNSMESU_Setup_Wizard_Store::features_on( $state ) as $id ) {
			if ( empty( $features[ $id ]['modules'] ) ) {
				continue;
			}
			foreach ( $features[ $id ]['modules'] as $scope => $values ) {
				$changes[ $scope ] = array_merge( isset( $changes[ $scope ] ) ? $changes[ $scope ] : array(), $values );
			}
		}
		return $changes;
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

		$method        = 'step_' . $step;
		self::$in_step = true;
		$result        = method_exists( __CLASS__, $method ) ? self::$method( $state ) : self::custom_step( $step, $state );
		self::$in_step = false;
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		// What the apply made so far, as it is now: Undo setup keeps what changes after this.
		self::stamp();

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
	 * the theme site type, the front page and the menu locations, identity the site
	 * title, tagline or site icon; 'kinds' counts the made posts of every kind (the
	 * pages and layouts too), in the order of backup_kinds(); 'left' lists the parts
	 * Undo setup can still undo (PARTS); 'edited' counts by kind the made posts the
	 * site owner changed since, 'edited_menus' the menus (edited()); 'kept' counts,
	 * of the kinds Undo setup deletes for good, the made posts it keeps for their
	 * records (keeps()), an edited post not among them.
	 *
	 * @return array{created:int,pages:int,menus:int,hf:int,theme:int,front:int,locations:int,identity:int,kinds:array<string,int>,finished:int,left:string[],edited:array<string,int>,edited_menus:int,kept:array<string,int>}|null
	 */
	public static function undo_summary() {
		$backup = ARNSMESU_Setup_Wizard_Store::backup();
		if ( ! $backup ) {
			return null;
		}
		$posts  = self::backup_posts( $backup );
		$edited = self::edited( $backup );
		$kinds  = self::backup_kinds();
		$kept   = array();
		foreach ( $posts as $kind => $ids ) {
			if ( ! isset( $kinds[ $kind ] ) || 'delete' !== $kinds[ $kind ]['policy'] ) {
				continue;
			}
			$kept[ $kind ] = 0;
			foreach ( $ids as $post_id ) {
				// An edited post stays as the owner's and is counted there (edited() primed the caches).
				if ( isset( $edited['posts'][ $kind ] ) && in_array( $post_id, $edited['posts'][ $kind ], true ) ) {
					continue;
				}
				if ( self::keeps( $post_id, $kind ) ) {
					++$kept[ $kind ];
				}
			}
		}
		return array(
			'created'      => (int) $backup['created'],
			'pages'        => count( $posts['pages'] ),
			'menus'        => count( isset( $backup['menus'] ) ? (array) $backup['menus'] : array() ),
			'hf'           => count( $posts['hf'] ),
			'theme'        => empty( $backup['theme'] ) ? 0 : 1,
			'front'        => empty( $backup['front'] ) ? 0 : 1,
			'locations'    => empty( $backup['locations'] ) ? 0 : 1,
			'identity'     => empty( $backup['identity'] ) ? 0 : 1,
			'kinds'        => array_map( 'count', $posts ),
			'finished'     => empty( $backup['finished'] ) ? 0 : 1,
			'left'         => self::parts_left( $backup ),
			'edited'       => array_map( 'count', $edited['posts'] ),
			'edited_menus' => count( $edited['menus'] ),
			'kept'         => $kept,
		);
	}

	/**
	 * Kinds of posts an apply makes: kind => policy (trash: Undo setup moves them
	 * to the Trash; delete: Undo setup deletes them for good, for posts without a
	 * Trash such as attachments), undo (the Undo line, an _n_noop() sentence with
	 * %d) and done (the done screen row, an _n_noop() with %d; null shows none).
	 * The engine's kinds come first, then those of the site types, then the filter
	 * arnsmesu/setup/backup_kinds. A kind in a backup that none lists is trashed.
	 *
	 * @return array<string,array{policy:string,undo:array|null,done:array|null}>
	 */
	public static function backup_kinds() {
		$kinds = array(
			'pages'       => array(
				'policy' => 'trash',
				/* translators: %d: number of pages. */
				'undo'   => _n_noop( '%d page made by the setup goes to the Trash.', '%d pages made by the setup go to the Trash.', 'arn-smart-site-utilities-for-elementor' ),
				'done'   => null,
			),
			'hf'          => array(
				'policy' => 'trash',
				/* translators: %d: number of header and footer layouts. */
				'undo'   => _n_noop( '%d header & footer layout made by the setup goes to the Trash.', '%d header & footer layouts made by the setup go to the Trash.', 'arn-smart-site-utilities-for-elementor' ),
				'done'   => null,
			),
			// The Media Library has no Trash unless MEDIA_TRASH is set: the images the setup imported are deleted.
			'attachments' => array(
				'policy' => 'delete',
				/* translators: %d: number of images. */
				'undo'   => _n_noop( '%d image the setup added to the Media Library is deleted.', '%d images the setup added to the Media Library are deleted.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: number of images. */
				'done'   => _n_noop( '%d image in the Media Library', '%d images in the Media Library', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		$kinds   += ARNSMESU_Setup_Wizard_Types::backup_kinds();
		$filtered = apply_filters( 'arnsmesu/setup/backup_kinds', $kinds );
		foreach ( is_array( $filtered ) ? $filtered : array() as $kind => $definition ) {
			if ( ! is_string( $kind ) || '' === $kind || sanitize_key( $kind ) !== $kind || ! is_array( $definition ) ) {
				continue;
			}
			$kinds[ $kind ] = array(
				'policy' => isset( $definition['policy'] ) && 'delete' === $definition['policy'] ? 'delete' : 'trash',
				'undo'   => ARNSMESU_Setup_Wizard_Types::noop( isset( $definition['undo'] ) ? $definition['undo'] : null ),
				'done'   => ARNSMESU_Setup_Wizard_Types::noop( isset( $definition['done'] ) ? $definition['done'] : null ),
			);
		}
		return $kinds;
	}

	/**
	 * Record a post a step of this apply made: it gets the setup marker and goes
	 * into the backup under its kind, so Undo setup removes it by the kind's policy
	 * (backup_kinds()), also when a later step fails. For the site type's own steps.
	 *
	 * @param string $kind    Kind (pages, hf, attachments or one of backup_kinds()).
	 * @param int    $post_id Post ID.
	 * @return bool Whether it was recorded (false without a backup or an existing post).
	 */
	public static function remember( $kind, $post_id ) {
		$kind    = sanitize_key( (string) $kind );
		$post_id = (int) $post_id;
		$backup  = ARNSMESU_Setup_Wizard_Store::backup();
		if ( '' === $kind || $post_id <= 0 || ! $backup || ! get_post( $post_id ) ) {
			return false;
		}
		update_post_meta( $post_id, ARNSMESU_Setup_Wizard_Pages::META, (int) $backup['created'] );
		$ids = isset( $backup['posts'][ $kind ] ) ? array_map( 'intval', (array) $backup['posts'][ $kind ] ) : array();
		if ( ! in_array( $post_id, $ids, true ) ) {
			$ids[]                    = $post_id;
			$backup['posts'][ $kind ] = $ids;
			ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
		}
		return true;
	}

	/**
	 * Whether Undo setup keeps a made post of a kind it deletes for good: the post is
	 * there with the setup marker and its module says it holds the site's own records
	 * since the apply (a sample campaign that received donations, a sample event with
	 * ticket orders, a sample course with enrollments …).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $kind    Backup kind.
	 * @return bool
	 */
	private static function keeps( $post_id, $kind ) {
		if ( ! get_post( $post_id ) || '' === (string) get_post_meta( $post_id, ARNSMESU_Setup_Wizard_Pages::META, true ) ) {
			return false;
		}
		/**
		 * Whether Undo setup keeps a post the setup made instead of deleting it for good.
		 * A module answers true for its post that has records of the site (sales,
		 * donations, enrollments); Undo setup then removes only the setup marker.
		 *
		 * @param bool   $keep    Whether to keep it (false).
		 * @param int    $post_id Post ID.
		 * @param string $kind    Backup kind (demo_records, attachments, …).
		 */
		return true === apply_filters( 'arnsmesu/setup/keep_post', false, (int) $post_id, (string) $kind );
	}

	/**
	 * Undo the last apply, or one part of a finished apply (PARTS):
	 *
	 *   settings  the plugin settings exactly as they were, the theme site type, the
	 *             site title, tagline and site icon and the kept site type;
	 *   content   the posts it made by their kind's policy (pages and layouts to the
	 *             Trash, imported images and sample records deleted), its menus
	 *             deleted, the front page and the menu locations it changed put back,
	 *             then the action arnsmesu/setup/undone (the content of the site types).
	 *
	 * Settings undone on their own end with the action arnsmesu/setup/settings_undone:
	 * after the content (a later Undo setup), arnsmesu/setup/undone ran while the settings
	 * of the apply were still in place; before it, the content stays with the settings of
	 * before the apply.
	 *
	 * A post or menu the site owner changed after the apply stays (edited()), and so do
	 * the images such a post uses; a note names them. A made post that holds the site's
	 * own records since the apply (keeps()) stays too, without the setup marker; a note
	 * counts it. An apply that stopped half way is undone whole. The backup is removed
	 * once both parts are undone. A backup of an older release (only pages and layouts)
	 * is undone the same way.
	 *
	 * @param string[] $parts Parts to undo (PARTS); a part undone before is left out.
	 * @return array|WP_Error undo_summary() of the apply, with notes, the parts undone now (undone) and what stayed (kept: posts, menus).
	 */
	public static function undo( array $parts = self::PARTS ) {
		if ( ! self::allowed() ) {
			return self::refused();
		}
		$backup = ARNSMESU_Setup_Wizard_Store::backup();
		if ( ! $backup ) {
			return new WP_Error( 'arnsmesu_setup_no_backup', __( 'There is no setup to undo.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$summary = self::undo_summary();
		$left    = self::parts_left( $backup );
		// The steps of an apply that stopped half way ran with both parts: it goes back whole.
		$parts = empty( $backup['finished'] ) ? $left : array_values( array_intersect( $left, $parts ) );
		if ( ! $parts ) {
			return new WP_Error( 'arnsmesu_setup_undo_parts', __( 'Choose what to undo: the settings and design, the content, or both.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$notes      = array();
		$kept       = array(
			'posts' => array(),
			'menus' => array(),
		);
		$same_theme = isset( $backup['stylesheet'] ) && get_stylesheet() === $backup['stylesheet'];
		$theme_note = __( 'The theme changed after the setup, so its site type and menu locations were left as they are.', 'arn-smart-site-utilities-for-elementor' );

		if ( in_array( 'settings', $parts, true ) ) {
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
			if ( ! empty( $backup['theme'] ) ) {
				if ( ! $same_theme ) {
					$notes[] = $theme_note;
				} elseif ( null === $backup['theme_site_type'] ) {
					remove_theme_mod( 'vendix_site_type' );
				} else {
					set_theme_mod( 'vendix_site_type', $backup['theme_site_type'] );
				}
			}
			// The site title, tagline and site icon the company step changed.
			if ( ! empty( $backup['identity'] ) && isset( $backup['identity_options'] ) && is_array( $backup['identity_options'] ) ) {
				self::write_identity( $backup['identity_options'] );
			}
			// The site type kept before this apply (a backup of an older release has none: the option stays).
			if ( array_key_exists( 'site_type', $backup ) ) {
				if ( is_array( $backup['site_type'] ) ) {
					update_option( ARNSMESU_Setup_Wizard_Types::OPTION, $backup['site_type'], false );
				} else {
					delete_option( ARNSMESU_Setup_Wizard_Types::OPTION );
				}
			}
		}

		if ( in_array( 'content', $parts, true ) ) {
			// What the site owner changed is found before anything goes: removing a record also takes its menu items.
			$edited = self::edited( $backup );
			$posts  = self::backup_posts( $backup );
			foreach ( $edited['posts'] as $ids ) {
				$kept['posts'] = array_merge( $kept['posts'], $ids );
			}
			$kept['menus'] = $edited['menus'];
			$images        = self::used_images( $kept['posts'], $posts['attachments'] );

			if ( ! empty( $backup['locations'] ) ) {
				if ( ! $same_theme ) {
					$notes[] = $theme_note;
				} else {
					set_theme_mod( 'nav_menu_locations', (array) $backup['nav_menu_locations'] );
				}
			}
			if ( ! empty( $backup['front'] ) ) {
				update_option( 'show_on_front', $backup['show_on_front'] );
				update_option( 'page_on_front', (int) $backup['page_on_front'] );
				update_option( 'page_for_posts', (int) $backup['page_for_posts'] );
			}

			$kinds   = self::backup_kinds();
			$records = 0;
			foreach ( $posts as $kind => $ids ) {
				$policy = isset( $kinds[ $kind ] ) ? $kinds[ $kind ]['policy'] : 'trash';
				foreach ( $ids as $post_id ) {
					$post = get_post( $post_id );
					if ( ! $post || in_array( $post_id, $kept['posts'], true ) || in_array( $post_id, $images, true ) ) {
						continue;
					}
					if ( 'delete' !== $policy ) {
						if ( 'trash' !== $post->post_status ) {
							wp_trash_post( $post_id );
						}
						continue;
					}
					// Deleted for good only when the setup marker says the setup made it.
					if ( '' === (string) get_post_meta( $post_id, ARNSMESU_Setup_Wizard_Pages::META, true ) ) {
						continue;
					}
					// A made post that holds the site's own records since stays, without the marker: a later Undo setup leaves it alone too.
					if ( self::keeps( $post_id, $kind ) ) {
						delete_post_meta( $post_id, ARNSMESU_Setup_Wizard_Pages::META );
						++$records;
						continue;
					}
					if ( 'attachment' === $post->post_type ) {
						wp_delete_attachment( $post_id, true );
					} else {
						wp_delete_post( $post_id, true );
					}
				}
			}
			foreach ( isset( $backup['menus'] ) ? (array) $backup['menus'] : array() as $menu_id ) {
				if ( ! in_array( (int) $menu_id, $kept['menus'], true ) && wp_get_nav_menu_object( (int) $menu_id ) ) {
					wp_delete_nav_menu( (int) $menu_id );
				}
			}
			$note = self::kept_note( $kept, count( $images ) );
			if ( '' !== $note ) {
				$notes[] = $note;
			}
			if ( $records ) {
				$notes[] = sprintf(
					/* translators: %d: number of sample items kept. */
					_n( '%d sample item was kept because it has sales, donations or enrollments. It is yours now: Undo setup no longer removes it.', '%d sample items were kept because they have sales, donations or enrollments. They are yours now: Undo setup no longer removes them.', $records, 'arn-smart-site-utilities-for-elementor' ),
					$records
				);
			}
		}
		ARNSMESU_HF::rebuild_index();
		// Pages cached with the setup's header, footer, front page, menus and settings would keep showing them.
		if ( class_exists( 'ARNSMESU_Search_Replace' ) ) {
			ARNSMESU_Search_Replace::purge_page_caches();
		}

		$left = array_values( array_diff( $left, $parts ) );
		if ( $left ) {
			// One part is undone: the backup stays for the other. The content is gone or stays as the owner's: the backup lists it no more.
			$backup['undone'] = array_values( array_diff( self::PARTS, $left ) );
			if ( in_array( 'content', $parts, true ) ) {
				$backup['posts']     = array_fill_keys( array_keys( self::backup_kinds() ), array() );
				$backup['menus']     = array();
				$backup['locations'] = 0;
				$backup['front']     = 0;
			}
			ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
		} else {
			ARNSMESU_Setup_Wizard_Store::delete_backup();
			ARNSMESU_Setup_Wizard_Store::update(
				array(
					'progress'   => array(),
					'result'     => array(),
					'completed'  => 0,
					'applied_at' => 0,
				)
			);
		}
		$summary['notes']  = array_values( array_unique( $notes ) );
		$summary['undone'] = $parts;
		$summary['kept']   = $kept;
		if ( in_array( 'content', $parts, true ) ) {
			self::$undone_notes = array();
			/**
			 * Undo setup removed the content of the last apply (its settings may stay, undone later on their own).
			 * A listener adds what it left in place for the site owner to the notes with undone_note().
			 *
			 * @param array $summary undo_summary() of the apply, with notes, the parts undone (undone) and what stayed (kept: posts, menus).
			 */
			do_action( 'arnsmesu/setup/undone', $summary );
			$summary['notes']   = array_values( array_unique( array_merge( $summary['notes'], self::$undone_notes ) ) );
			self::$undone_notes = array();
		}
		if ( in_array( 'settings', $parts, true ) && ! in_array( 'content', $parts, true ) ) {
			/**
			 * Undo setup put the settings of the last apply back on their own: after its content was
			 * undone on its own before (arnsmesu/setup/undone ran then, with the settings of the
			 * apply in place), or while its content stays (it may be undone later on its own).
			 *
			 * @param array $summary undo_summary() of the apply, with notes and the parts undone now (undone).
			 * @param array $backup  The backup of the apply as it was before this undo.
			 */
			do_action( 'arnsmesu/setup/settings_undone', $summary, $backup );
		}
		return $summary;
	}

	/**
	 * Add a line to the notes of the running Undo setup: a listener of arnsmesu/setup/undone says
	 * what it left in place for the site owner.
	 *
	 * @param string $text Note.
	 * @return void
	 */
	public static function undone_note( $text ) {
		if ( '' !== (string) $text ) {
			self::$undone_notes[] = (string) $text;
		}
	}

	/**
	 * The parts of an apply Undo setup has not undone yet.
	 *
	 * @param array $backup Backup.
	 * @return string[] Of PARTS, in their order.
	 */
	private static function parts_left( array $backup ) {
		$undone = isset( $backup['undone'] ) && is_array( $backup['undone'] ) ? $backup['undone'] : array();

		return array_values( array_diff( self::PARTS, $undone ) );
	}

	/**
	 * Keep the fingerprint of every post and menu the apply made so far, as they are now
	 * (after each step: a step may change what an earlier one made). A post the site owner
	 * saved meanwhile (EDITED) stays theirs.
	 *
	 * @return void
	 */
	private static function stamp() {
		$backup = ARNSMESU_Setup_Wizard_Store::backup();
		if ( ! $backup ) {
			return;
		}
		$ids = array();
		foreach ( self::backup_posts( $backup ) as $kind_ids ) {
			$ids = array_merge( $ids, $kind_ids );
		}
		if ( $ids ) {
			_prime_post_caches( $ids, false, true );
		}
		foreach ( $ids as $post_id ) {
			$post  = get_post( $post_id );
			$print = get_post_meta( $post_id, self::PRINT_META, true );
			if ( $post && self::EDITED !== $print && self::post_print( $post ) !== $print ) {
				update_post_meta( $post_id, self::PRINT_META, self::post_print( $post ) );
			}
		}
		foreach ( isset( $backup['menus'] ) ? array_map( 'intval', (array) $backup['menus'] ) : array() as $menu_id ) {
			if ( wp_get_nav_menu_object( $menu_id ) ) {
				update_term_meta( $menu_id, self::PRINT_META, self::menu_print( $menu_id ) );
			}
		}
	}

	/**
	 * What of an apply's posts and menus the site owner changed since it was made: those whose
	 * fingerprint (stamp()) is no longer theirs, and the posts the owner saved (owner_saved()).
	 * A post in the Trash, and a post or menu without a fingerprint (a backup of an older
	 * release, a step that stopped), count as unchanged.
	 *
	 * @param array $backup Backup.
	 * @return array{posts:array<string,int[]>,menus:int[]} Posts by kind, menu IDs.
	 */
	private static function edited( array $backup ) {
		$posts  = self::backup_posts( $backup );
		$edited = array(
			'posts' => array_fill_keys( array_keys( $posts ), array() ),
			'menus' => array(),
		);
		$ids    = array();
		foreach ( $posts as $kind_ids ) {
			$ids = array_merge( $ids, $kind_ids );
		}
		if ( $ids ) {
			_prime_post_caches( $ids, false, true );
		}
		foreach ( $posts as $kind => $kind_ids ) {
			foreach ( $kind_ids as $post_id ) {
				$post  = get_post( $post_id );
				$print = $post ? (string) get_post_meta( $post_id, self::PRINT_META, true ) : '';
				if ( '' !== $print && 'trash' !== $post->post_status && self::post_print( $post ) !== $print ) {
					$edited['posts'][ $kind ][] = $post_id;
				}
			}
		}
		foreach ( isset( $backup['menus'] ) ? array_map( 'intval', (array) $backup['menus'] ) : array() as $menu_id ) {
			$print = (string) get_term_meta( $menu_id, self::PRINT_META, true );
			if ( '' !== $print && wp_get_nav_menu_object( $menu_id ) && self::menu_print( $menu_id ) !== $print ) {
				$edited['menus'][] = $menu_id;
			}
		}

		return $edited;
	}

	/**
	 * The fingerprint of a post: its title, excerpt and content. Not the time it was last
	 * saved: scheduled work changes that too (a sample listing that expires, a product whose
	 * stock an order lowers). A save by the site owner is told by owner_saved(); the setup's
	 * own field and image updates (a demo image pack imported later) change neither.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function post_print( WP_Post $post ) {
		return md5( implode( "\n", array( $post->post_title, $post->post_excerpt, $post->post_content ) ) );
	}

	/**
	 * post_updated and attachment_updated, in every request (ARNSMESU_Plugin::setup_post_saved()):
	 * a post an apply made that a signed-in user who may edit it saves (the editor, Elementor,
	 * Quick Edit) is the site owner's from then on (EDITED), so Undo setup keeps it. The steps
	 * of the apply, scheduled events and a move to or from the Trash do not count.
	 *
	 * @param int     $post_id     Post ID.
	 * @param WP_Post $post_after  The post as saved.
	 * @param WP_Post $post_before The post before.
	 * @return void
	 */
	public static function owner_saved( $post_id, $post_after, $post_before ) {
		if ( self::$in_step || wp_doing_cron() || get_current_user_id() < 1 || ! $post_after instanceof WP_Post || ! $post_before instanceof WP_Post ) {
			return;
		}
		if ( 'trash' === $post_after->post_status || 'trash' === $post_before->post_status || ! current_user_can( 'edit_post', (int) $post_id ) ) {
			return;
		}
		$print = (string) get_post_meta( (int) $post_id, self::PRINT_META, true );
		if ( '' !== $print && self::EDITED !== $print ) {
			update_post_meta( (int) $post_id, self::PRINT_META, self::EDITED );
		}
	}

	/**
	 * The fingerprint of a menu: its name and items (each with its last save and order).
	 *
	 * @param int $menu_id Menu ID.
	 * @return string
	 */
	private static function menu_print( $menu_id ) {
		$menu  = wp_get_nav_menu_object( (int) $menu_id );
		$items = get_objects_in_term( (int) $menu_id, 'nav_menu' );
		$items = is_array( $items ) ? array_map( 'intval', $items ) : array();
		sort( $items );
		if ( $items ) {
			_prime_post_caches( $items, false, false );
		}
		$parts = array( $menu ? $menu->name : '' );
		foreach ( $items as $item_id ) {
			$item = get_post( $item_id );
			if ( $item ) {
				$parts[] = $item_id . ':' . $item->post_modified_gmt . ':' . $item->menu_order . ':' . $item->post_title;
			}
		}

		return md5( implode( "\n", $parts ) );
	}

	/**
	 * The images of the apply that kept posts use: an image a kept post is the parent of, or
	 * whose ID is in its Elementor layout ("id"), its content (wp-image-) or a field of its own
	 * (an ID, a list of IDs; the featured image too).
	 *
	 * @param int[] $kept        Kept post IDs.
	 * @param int[] $attachments The apply's images.
	 * @return int[]
	 */
	private static function used_images( array $kept, array $attachments ) {
		if ( ! $kept || ! $attachments ) {
			return array();
		}
		$used = array();
		foreach ( $kept as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				continue;
			}
			preg_match_all( '/wp-image-(\d+)/', $post->post_content, $found );
			$used = array_merge( $used, $found[1] );
			foreach ( (array) get_post_meta( $post_id ) as $key => $values ) {
				foreach ( (array) $values as $value ) {
					if ( '_elementor_data' === $key ) {
						preg_match_all( '/"id":"?(\d+)/', (string) $value, $found );
						$used = array_merge( $used, $found[1] );
					} else {
						$used = array_merge( $used, self::ids_in( maybe_unserialize( $value ) ) );
					}
				}
			}
		}
		$used = array_map( 'intval', $used );
		foreach ( $attachments as $attachment_id ) {
			if ( in_array( (int) wp_get_post_parent_id( $attachment_id ), $kept, true ) ) {
				$used[] = $attachment_id;
			}
		}

		return array_values( array_intersect( $attachments, $used ) );
	}

	/**
	 * The post IDs a field value may hold: a number, a comma-separated list of numbers, or a
	 * list of them.
	 *
	 * @param mixed $value Field value.
	 * @return int[]
	 */
	private static function ids_in( $value ) {
		if ( is_array( $value ) ) {
			$ids = array();
			foreach ( $value as $item ) {
				$ids = array_merge( $ids, self::ids_in( $item ) );
			}
			return $ids;
		}
		if ( ( is_string( $value ) || is_int( $value ) ) && 1 === preg_match( '/^\d+(,\s*\d+)*$/', (string) $value ) ) {
			return array_map( 'intval', explode( ',', (string) $value ) );
		}

		return array();
	}

	/**
	 * The note on what Undo setup kept: the posts and menus the site owner changed (the first
	 * names, then how many more) and the images they use; '' when nothing was kept.
	 *
	 * @param array $kept   Kept posts and menus.
	 * @param int   $images Number of images kept for them.
	 * @return string
	 */
	private static function kept_note( array $kept, $images ) {
		$names = array();
		foreach ( $kept['posts'] as $post_id ) {
			$title   = get_the_title( $post_id );
			$names[] = '' !== $title ? $title : '#' . $post_id;
		}
		foreach ( $kept['menus'] as $menu_id ) {
			$menu    = wp_get_nav_menu_object( $menu_id );
			$names[] = $menu ? $menu->name : '#' . $menu_id;
		}
		$count = count( $names );
		if ( ! $count ) {
			return '';
		}
		$shown = array_slice( $names, 0, self::KEPT_NAMES );
		if ( $count > self::KEPT_NAMES ) {
			/* translators: %d: number of other items. */
			$shown[] = sprintf( _n( '%d more', '%d more', $count - self::KEPT_NAMES, 'arn-smart-site-utilities-for-elementor' ), $count - self::KEPT_NAMES );
		}
		/* translators: 1: number of items, 2: their names, for example "Home, About and Main menu". */
		$note = sprintf( _n( '%1$d item you changed after the setup stays: %2$s.', '%1$d items you changed after the setup stay: %2$s.', $count, 'arn-smart-site-utilities-for-elementor' ), $count, wp_sprintf_l( '%l', $shown ) );
		if ( $images ) {
			/* translators: %d: number of images. */
			$note .= ' ' . sprintf( _n( '%d image they use stays too.', '%d images they use stay too.', $images, 'arn-smart-site-utilities-for-elementor' ), $images );
		}

		return $note;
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
				// The site title, tagline and site icon (option => value), put back only when the company step changed them.
				'identity'           => 0,
				'identity_options'   => self::identity_options(),
				// The type the last finished apply kept (null: none), written again by the finish step.
				'site_type'          => get_option( ARNSMESU_Setup_Wizard_Types::OPTION, null ),
				'posts'              => array_fill_keys( array_keys( self::backup_kinds() ), array() ),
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
	 * it is emptied, so the address is not published. Then the site title, tagline
	 * and site icon that differ from WordPress's (identity_changes(); WordPress's
	 * default tagline goes while the tagline field is empty). The backup keeps both
	 * for Undo.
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
		$identity = self::identity_changes( $state );
		if ( $identity ) {
			$backup             = ARNSMESU_Setup_Wizard_Store::backup();
			$backup['identity'] = 1;
			ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
			self::write_identity( $identity );
		}
		return self::done( __( 'Company details saved.', 'arn-smart-site-utilities-for-elementor' ), $notes );
	}

	/** Design System: on, with the chosen colors and fonts. */
	private static function step_design( array $state ) {
		$changes = array(
			'design_system_enabled' => 1,
		);
		$palette = ARNSMESU_Setup_Wizard_Profiles::palette( $state['look']['palette'], $state['type'], $state['variant'] );
		$fonts   = ARNSMESU_Setup_Wizard_Profiles::font_pair( $state['look']['fonts'] );
		if ( $palette ) {
			$changes['design_color_primary'] = $palette['primary'];
			$changes['design_color_accent']  = $palette['accent'];
			// The demo's palette also brings its other Design System colors (design_tokens, 10-01).
			foreach ( $palette['tokens'] as $key => $color ) {
				$changes[ $key ] = $color;
			}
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
		if ( self::is_shop( $state ) && post_type_exists( 'product' ) ) {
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

	/**
	 * The settings the features of the site type name ('modules', module_changes()),
	 * one write per scope through the settings sanitizer.
	 */
	private static function step_modules( array $state ) {
		foreach ( self::module_changes( $state ) as $scope => $changes ) {
			$written = self::write_scope( $scope, $changes );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
		}
		return self::done( __( 'Feature settings saved.', 'arn-smart-site-utilities-for-elementor' ) );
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
		// The Contact and Pricing pages first: the buttons of the other pages link to them.
		$keys = ARNSMESU_Setup_Wizard_Profiles::page_keys( $state['type'], $state['level'], $state['variant'] );
		$keys = array_values( array_unique( array_merge( array_intersect( array( 'contact', 'pricing' ), $keys ), $keys ) ) );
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
		foreach ( ARNSMESU_Setup_Wizard_Profiles::page_keys( $state['type'], $state['level'], $state['variant'] ) as $key ) {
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
						return 'header' === $type ? self::header_model( ARNSMESU_Setup_Wizard_Types::theme_type( $state['type'], $state['variant'] ), $pages, $menu ) : self::footer_model( $menu );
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

	/**
	 * The site type of the Vendix theme (Customizer → Vendix): the one the registry
	 * maps the choice onto (business, store or news; Software & App is business).
	 */
	private static function step_theme( array $state ) {
		$backup          = ARNSMESU_Setup_Wizard_Store::backup();
		$backup['theme'] = 1;
		ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
		set_theme_mod( 'vendix_site_type', ARNSMESU_Setup_Wizard_Types::theme_type( $state['type'], $state['variant'] ) );
		/* translators: %s: site type, e.g. Online Store. */
		return self::done( sprintf( __( 'Vendix theme site type: %s.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Setup_Wizard_Profiles::theme_type_label( $state['type'], $state['variant'] ) ) );
	}

	/**
	 * The apply is complete: its backup is marked finished, so a later apply takes
	 * a new one, and the site type and variant are kept (ARNSMESU_Setup_Wizard_Types::current()).
	 */
	private static function step_finish( array $state ) {
		$backup             = ARNSMESU_Setup_Wizard_Store::backup();
		$backup['finished'] = 1;
		ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
		update_option(
			ARNSMESU_Setup_Wizard_Types::OPTION,
			array(
				'type'    => $state['type'],
				'variant' => $state['variant'],
			),
			false
		);
		/**
		 * The setup was applied: every step ran.
		 *
		 * @param array $state  Setup state of the apply.
		 * @param array $backup Its backup (what Undo setup puts back and removes).
		 */
		do_action( 'arnsmesu/setup/applied', $state, $backup );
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

	/**
	 * What the company step changes of the site title, tagline and site icon: option =>
	 * new value, for a field that was filled in and differs from WordPress's. An empty
	 * tagline field removes WordPress's default tagline ("Just another WordPress site").
	 *
	 * @param array $state Setup state.
	 * @return array<string,string|int>
	 */
	public static function identity_changes( array $state ) {
		$current = self::identity_options();
		$changes = array();
		foreach ( self::IDENTITY_OPTIONS as $field => $option ) {
			$value = (string) $state['company'][ $field ];
			if ( 'site_icon' === $field ) {
				$value = (int) $value;
				if ( $value > 0 && $value !== (int) $current[ $option ] ) {
					$changes[ $option ] = $value;
				}
				continue;
			}
			// WordPress keeps the title and tagline with their HTML characters escaped: compared as it would keep them.
			if ( '' !== $value && sanitize_option( $option, $value ) !== (string) $current[ $option ] ) {
				$changes[ $option ] = $value;
			}
		}
		if ( '' === $state['company']['tagline'] && ARNSMESU_Setup_Wizard_Profiles::is_default_tagline( $current['blogdescription'] ) ) {
			$changes['blogdescription'] = '';
		}
		return $changes;
	}

	/**
	 * Write the site title, tagline and site icon (option => value of IDENTITY_OPTIONS),
	 * each option by its own name; other keys are not written.
	 *
	 * @param array $values Option => value.
	 * @return void
	 */
	private static function write_identity( array $values ) {
		if ( isset( $values['blogname'] ) ) {
			update_option( 'blogname', (string) $values['blogname'] );
		}
		if ( isset( $values['blogdescription'] ) ) {
			update_option( 'blogdescription', (string) $values['blogdescription'] );
		}
		if ( isset( $values['site_icon'] ) ) {
			update_option( 'site_icon', $values['site_icon'] );
		}
	}

	/**
	 * The site title, tagline and site icon as WordPress has them now: option => value.
	 *
	 * @return array<string,mixed>
	 */
	private static function identity_options() {
		$options = array();
		foreach ( self::IDENTITY_OPTIONS as $option ) {
			$options[ $option ] = get_option( $option, '' );
		}
		return $options;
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

	/** Whether the chosen site type is a WooCommerce store (registry 'shop'). */
	private static function is_shop( array $state ) {
		$definition = ARNSMESU_Setup_Wizard_Types::get( $state['type'] );
		return $definition && $definition['shop'];
	}

	/**
	 * Run a step of the site type: its "Class::method" callback with the state. The
	 * callback answers array( 'label' => …, 'notes' => array( … ) ) or a WP_Error.
	 *
	 * @param string $step  Step ID.
	 * @param array  $state Setup state.
	 * @return array|WP_Error
	 */
	private static function custom_step( $step, array $state ) {
		$steps = self::custom_steps( $state );
		if ( ! isset( $steps[ $step ] ) ) {
			return new WP_Error( 'arnsmesu_setup_step', __( 'This step is not part of the setup.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! ARNSMESU_Setup_Wizard_Types::load_class( $steps[ $step ]['callback'] ) ) {
			return new WP_Error( 'arnsmesu_setup_step_callback', __( 'This setup step is not available in this version of the plugin.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$result = call_user_func( $steps[ $step ]['callback'], $state );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_array( $result ) || ! isset( $result['label'] ) || ! is_scalar( $result['label'] ) ) {
			return new WP_Error( 'arnsmesu_setup_step_result', __( 'A setup step gave no result.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return self::done( $result['label'], isset( $result['notes'] ) ? array_filter( (array) $result['notes'], 'is_scalar' ) : array() );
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
	 * Posts a backup lists, by kind, as IDs: every kind of backup_kinds() (empty
	 * when the backup has none, as one of an older release), then the kinds only
	 * the backup names.
	 *
	 * @param array $backup Backup.
	 * @return array<string,int[]> pages, hf, attachments, …
	 */
	private static function backup_posts( array $backup ) {
		$posts = array_fill_keys( array_keys( self::backup_kinds() ), array() );
		foreach ( isset( $backup['posts'] ) && is_array( $backup['posts'] ) ? $backup['posts'] : array() as $kind => $ids ) {
			$kind = sanitize_key( (string) $kind );
			if ( '' !== $kind ) {
				$posts[ $kind ] = array_map( 'intval', (array) $ids );
			}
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
