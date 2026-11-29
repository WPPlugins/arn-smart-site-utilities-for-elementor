<?php
/**
 * Setup wizard demos (VDX-F-072 b): the one installer of the sample content of the site
 * types — the shared part. The same design as the demo installer of ARN Smart Vendix, at the
 * level this plugin sets up (Simple) and without Dynamic Content.
 *
 * A site type of the wizard runs four demo steps through ARNSMESU_Setup_Wizard_Demo, each in
 * its own request, in this order (includes/setup-demo/wizard-steps.php):
 *
 *   setup    the writer's content model and settings (the content types it turns on),
 *            ARNSMESU_Setup_Demo_Content::setup();
 *   records  terms and the sample records (ARNSMESU_Setup_Demo_Content::records());
 *   media    the demo images from a pack, or placeholders (ARNSMESU_Setup_Demo_Media);
 *   pages    pages, forms and menus (ARNSMESU_Setup_Demo_Pages).
 *
 * Writers. The demos come from writers, one per module that has demos (the listings module …).
 * A site module names its writer in includes/<module>/demo/writer.php (found while the module
 * is still off: its demo is what turns it on); others add one with the filter
 * "arnsmesu/setup_demo/writers". A writer is
 *
 *   'label'         its name;
 *   'data_dir'      the folder of its install data, <demo id>.json each (ARNSMESU_Setup_Demo_Data);
 *   'demos'         demo ID => array( 'type' => site type, 'variant' => variant or '' );
 *
 * and callables, each optional, all with the step context (context()) last:
 *
 *   'setup'         ( $context ): array|WP_Error         the writer's content model and settings;
 *                   it answers array( 'types' => post types, 'taxonomies' => taxonomies ) it set
 *                   up (registered in this request), a WP_Error stops the step (setup);
 *   'fields'        ( $post_type, $context ): array      field key => field definition (at least
 *                   'type': image, gallery, file, relation, date, toggle …) of a content type;
 *                   values of other keys are not written (records, media);
 *   'sanitize'      ( $field, $value, $context ): mixed  the stored form of a field value
 *                   (records; without it a text is kept as sanitize_text_field() leaves it);
 *   'owner'         ( $context ): int                    the user who owns the sample records
 *                   (records; without it the administrator who applies);
 *   'records'       ( $post_id, $record, $context )      after each sample post made, before its
 *                   demo key: a WP_Error stops the step (records);
 *   'parts'         array( 'new:<name>' => ( $section, $texts, $context ): array|null )  the
 *                   Elementor widgets of a "new:" page section; null: not available (pages);
 *   'forms'         ( $form, $where, $context ): array|null  the widgets of a plan form on a page;
 *                   null: an ARN Form is made (pages);
 *   'sections'      ( $containers, $section, $context ): array  every built page section, changed
 *                   or with more after it (pages);
 *   'after_pages'   ( $context ): mixed                  after the pages and menus (pages);
 *   'guest'         ( $step, $context ): mixed|WP_Error  for a demo of another writer whose pages
 *                   use a part of this writer (below): $step "setup", "records" or "pages", at
 *                   the end of that step, $context['guest'] this writer's key; $step "undo" with
 *                   the journal of the undone apply in place of the context;
 *   'undo'          ( $journal ): mixed                  Undo setup of an apply of its demo;
 *   'restored'      ( $journal ): mixed                  a later Undo setup put the settings of
 *                   that apply back ('undo' ran with the content, while they were in place);
 *   'kept_on'       ( $journal ): array                  Undo setup put the settings of that
 *                   apply back while its content stays: what it turned on again for that content
 *                   (the journal keeps it as "kept_on" for 'undo', which puts it back once the
 *                   content is gone); empty: nothing.
 *
 * A callback adds a line to its step's notes with note().
 *
 * Parts of another writer. A "new:" section of a page comes from the demo's own writer; when
 * that writer does not give the part (or gives null), the first other writer that gives it
 * builds it. Those other writers are the demo's guests (guests(), kept in the journal): each is
 * called with "guest" at the end of the setup, records and pages steps and at Undo setup, so it
 * writes and takes away the content its part needs (the Dining writer's menu for the room
 * service menu of a hotel demo). A guest makes nothing twice either.
 *
 * Requirements. A plan page with "requires" (a key or a list of keys) is made only when the site
 * has each: "woocommerce" an active WooCommerce, any other key a site module of this copy
 * (ARNSMESU_Admin::site_modules()) with its writer here ("dining": the Dining module and its
 * demo writer). Otherwise the page and its menu items are left out with one note (unmet()).
 *
 * What a step makes is found again by a key, so a step that runs again (an apply that stopped
 * half way, a second apply of the same demo) makes nothing twice: posts carry
 * _arnsmesu_demo_key = "<demo id>:<plan key>" (records and profiles by their plan ID, pages
 * "page:<key>"; post_id_for()), menus the same term meta ("menu:<main|footer>"); terms and
 * menus the demo made carry the term meta _arnsmesu_demo with the backup time of the apply
 * that made them. Existing content is never changed: an existing term or page with the same
 * slug is used as it is.
 *
 * Undo setup removes what the apply made: the wizard's engine puts the plugin settings back
 * as they were (the content types the demo turned on go off again; a writer's undo may keep a
 * type on that has posts the demo did not make), deletes the records
 * (backup kind demo_records) and the imported images, trashes the pages (demo_pages) and
 * deletes the menus; undone() — on "arnsmesu/setup/undone" — deletes the marked terms that no
 * post uses any more, runs the writer's undo and its guests' "guest" with "undo", and puts the
 * demo of the apply before back. When the content goes first and the settings stay, the backup
 * keeps the journal of the undone demo (UNDONE_KEY) and settings_undone() — on
 * "arnsmesu/setup/settings_undone" — runs the writer's "restored" once the settings went back
 * too. When the settings go first, settings_undone() runs the writer's "kept_on" and the
 * journal keeps what it turned on ("kept_on").
 * A record, page or menu the site owner changed after the apply
 * stays (ARNSMESU_Setup_Wizard_Apply::undo()) with its demo key, so a later apply of the demo uses
 * it as it is; its terms stay with it, and the writer's undo keeps its type on.
 *
 * The option arnsmesu_setup_demo (not autoloaded) is the journal of the demo of the last
 * apply: its backup time, writer, demo, level, its guests, the post types and taxonomies it set
 * up, the demo of the apply before it ("previous") and what the writer's "kept_on" turned on
 * while the content stayed ("kept_on").
 *
 * Runs only inside the wizard's Apply (ARNSMESU_Setup_Wizard_Apply: an administrator, ARN
 * Smart Vendix not active) and on the "Demo images" screen of an installed demo.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Demo {

	/** Filter of the writers: writer key => writer (class docblock). */
	const WRITERS_FILTER = 'arnsmesu/setup_demo/writers';

	/** Callables a writer may give (class docblock); "parts" is a list of them. */
	const CALLBACKS = array( 'setup', 'fields', 'sanitize', 'owner', 'records', 'forms', 'sections', 'after_pages', 'guest', 'undo', 'restored', 'kept_on' );

	/** Steps of a demo, in their order. */
	const STEPS = array( 'setup', 'records', 'media', 'pages' );

	/** Post meta and term meta (menus) of what a demo made: "<demo id>:<plan key>". */
	const KEY_META = '_arnsmesu_demo_key';

	/** Term meta (terms, menus) of what a demo made: the backup time of its apply. */
	const MARK = '_arnsmesu_demo';

	/** Post meta of a record: the images its slots expect and the values written for them (placeholders). */
	const MEDIA_META = '_arnsmesu_demo_media';

	/** Attachment meta of an imported demo image: its image ID in the demo data. */
	const IMAGE_META = '_arnsmesu_demo_image';

	/** Option (not autoloaded) of the journal of the last apply's demo. */
	const OPTION = 'arnsmesu_setup_demo';

	/** Key of the wizard's backup: the journal of a demo whose content was undone while its settings stay. */
	const UNDONE_KEY = 'demo_undone';

	/** Backup kind of sample records and profile posts (deleted for good by Undo setup). */
	const KIND_RECORDS = 'demo_records';

	/** Backup kind of demo pages (to the Trash). */
	const KIND_PAGES = 'demo_pages';

	/** @var array<string,array>|null Writer key => cleaned writer, for this request. */
	private static $writers = null;

	/** @var array<string,array<string,int>> Demo ID => plan key => post ID, for this request. */
	private static $keys = array();

	/** @var array<string,int>|null Image ID => attachment ID, for this request. */
	private static $images = null;

	/** @var string[] Notes the writers added in the running step. */
	private static $notes = array();

	/** @var int Backup time of the apply undone in this request. */
	private static $undone = 0;

	/* Start ------------------------------------------------------------------------------- */

	/**
	 * wp-admin hooks of the installer: Undo setup of a demo, the "Demo images" screen of an
	 * installed demo, the own design of the demos for the Look step (look()) and what they
	 * bring for the site type cards (contents()). Called by the modules that have demos (their
	 * part on every request).
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! is_admin() || has_action( 'arnsmesu/setup/undone', array( __CLASS__, 'undone' ) ) ) {
			return;
		}
		add_action( 'arnsmesu/setup/undone', array( __CLASS__, 'undone' ) );
		add_action( 'arnsmesu/setup/settings_undone', array( __CLASS__, 'settings_undone' ), 10, 2 );
		add_filter( 'arnsmesu/setup/demo_look', array( __CLASS__, 'look' ), 10, 3 );
		add_filter( 'arnsmesu/setup/demo_contents', array( __CLASS__, 'contents' ), 10, 4 );
		ARNSMESU_Setup_Demo_Media::register();
	}

	/**
	 * The own design of the demo of a site type and variant ("arnsmesu/setup/demo_look", ARNSMESU_Setup_Wizard_Profiles::demo_look()):
	 * the colors, font pair and other Design System colors of its data's "look" ("palette_custom",
	 * "font_pair", "design_tokens"); the Profiles class keeps what the Look step has.
	 *
	 * @param mixed  $look    Answer so far (another filter's is kept).
	 * @param string $type    Site type.
	 * @param string $variant Variant.
	 * @return mixed Null without a demo or a "look" in its data.
	 */
	public static function look( $look, $type, $variant ) {
		if ( null !== $look ) {
			return $look;
		}
		$found = ARNSMESU_Setup_Demo_Data::demo_for( (string) $type, (string) $variant );
		$data  = $found ? ARNSMESU_Setup_Demo_Data::get( $found['demo'] ) : array();
		if ( empty( $data['look'] ) || ! is_array( $data['look'] ) ) {
			return null;
		}
		$block  = $data['look'];
		$colors = isset( $block['palette_custom'] ) && is_array( $block['palette_custom'] ) ? $block['palette_custom'] : array();

		return array(
			'primary' => isset( $colors['primary'] ) ? (string) $colors['primary'] : '',
			'accent'  => isset( $colors['accent'] ) ? (string) $colors['accent'] : '',
			'fonts'   => array( isset( $block['font_pair'] ) ? (string) $block['font_pair'] : '' ),
			'tokens'  => isset( $block['design_tokens'] ) && is_array( $block['design_tokens'] ) ? $block['design_tokens'] : array(),
		);
	}

	/**
	 * What the demo of a site type and variant brings ("arnsmesu/setup/demo_contents",
	 * ARNSMESU_Setup_Wizard_Profiles::demo_contents()): the titles of the pages the site can
	 * have (unmet()), and how many sample records and profiles and how many forms it adds.
	 * The Free demos have one level.
	 *
	 * @param mixed  $contents Answer so far (another filter's is kept).
	 * @param string $type     Site type.
	 * @param string $variant  Variant.
	 * @param string $level    Level (the same data for every level).
	 * @return mixed Null without a demo.
	 */
	public static function contents( $contents, $type, $variant, $level ) {
		if ( null !== $contents ) {
			return $contents;
		}
		$found = ARNSMESU_Setup_Demo_Data::demo_for( (string) $type, (string) $variant );
		$data  = $found ? ARNSMESU_Setup_Demo_Data::get( $found['demo'] ) : array();
		if ( ! $data ) {
			return null;
		}
		$pages = array();
		foreach ( isset( $data['pages'] ) ? (array) $data['pages'] : array() as $page ) {
			if ( is_array( $page ) && ! empty( $page['title'] ) && is_string( $page['title'] ) && ! self::unmet( $page ) ) {
				$pages[] = $page['title'];
			}
		}

		return array(
			'pages'   => $pages,
			'records' => count( isset( $data['records'] ) ? (array) $data['records'] : array() ) + count( isset( $data['profiles'] ) ? (array) $data['profiles'] : array() ),
			'forms'   => count( isset( $data['forms'] ) ? (array) $data['forms'] : array() ),
		);
	}

	/**
	 * Load the setup wizard's engine classes the installer uses (the backup, the owner's details
	 * of context(), Apply's remember() and the page helpers) where the wizard has not loaded
	 * them: the "Demo images" screen.
	 *
	 * @return void
	 */
	public static function engine() {
		foreach ( array( 'store', 'profiles', 'apply', 'pages' ) as $part ) {
			if ( ! class_exists( 'ARNSMESU_Setup_Wizard_' . ucfirst( $part ), false ) ) {
				require_once ARNSMESU_PATH . 'includes/class-arnsmesu-setup-wizard-' . $part . '.php';
			}
		}
	}

	/* Writers ----------------------------------------------------------------------------- */

	/**
	 * The writers: those the site modules of this copy name (includes/<module>/demo/writer.php),
	 * then the filter WRITERS_FILTER. A writer without a readable data folder or demos is left
	 * out; a demo ID two writers name belongs to the first.
	 *
	 * @return array<string,array> Writer key => label, data_dir, demos, parts and its callables.
	 */
	public static function writers() {
		if ( null !== self::$writers ) {
			return self::$writers;
		}
		$found = array();
		foreach ( array_keys( ARNSMESU_Admin::site_modules() ) as $module ) {
			$file = dirname( __DIR__ ) . '/' . $module . '/demo/writer.php';
			if ( is_file( $file ) ) {
				$found[ $module ] = include $file;
			}
		}
		/**
		 * The writers of the setup wizard demos (ARNSMESU_Setup_Demo class docblock).
		 *
		 * @param array $writers Writer key => writer.
		 */
		$filtered      = apply_filters( self::WRITERS_FILTER, $found );
		self::$writers = array();
		$claimed       = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $writer ) {
			$writer = is_string( $key ) && sanitize_key( $key ) === $key ? self::clean_writer( $writer ) : null;
			if ( ! $writer ) {
				continue;
			}
			$writer['demos'] = array_diff_key( $writer['demos'], $claimed );
			if ( $writer['demos'] ) {
				$claimed              += $writer['demos'];
				self::$writers[ $key ] = $writer;
			}
		}

		return self::$writers;
	}

	/**
	 * A writer as the installer uses it: unknown keys and callbacks that cannot be called left out.
	 *
	 * @param mixed $writer Writer.
	 * @return array|null
	 */
	private static function clean_writer( $writer ) {
		if ( ! is_array( $writer ) || ! isset( $writer['data_dir'] ) || ! is_string( $writer['data_dir'] ) || ! is_dir( $writer['data_dir'] ) ) {
			return null;
		}
		$clean = array(
			'label'    => isset( $writer['label'] ) && is_string( $writer['label'] ) ? $writer['label'] : '',
			'data_dir' => untrailingslashit( wp_normalize_path( $writer['data_dir'] ) ),
			'demos'    => array(),
			'parts'    => array(),
		);
		foreach ( isset( $writer['demos'] ) && is_array( $writer['demos'] ) ? $writer['demos'] : array() as $demo_id => $site ) {
			if ( is_string( $demo_id ) && 1 === preg_match( '/^[a-z0-9-]+$/', $demo_id ) && is_array( $site ) && isset( $site['type'] ) && is_string( $site['type'] ) && '' !== $site['type'] ) {
				$clean['demos'][ $demo_id ] = array(
					'type'    => $site['type'],
					'variant' => isset( $site['variant'] ) && is_string( $site['variant'] ) ? $site['variant'] : '',
				);
			}
		}
		foreach ( self::CALLBACKS as $name ) {
			if ( isset( $writer[ $name ] ) && is_callable( $writer[ $name ] ) ) {
				$clean[ $name ] = $writer[ $name ];
			}
		}
		foreach ( isset( $writer['parts'] ) && is_array( $writer['parts'] ) ? $writer['parts'] : array() as $name => $callback ) {
			if ( is_string( $name ) && 0 === strpos( $name, 'new:' ) && is_callable( $callback ) ) {
				$clean['parts'][ $name ] = $callback;
			}
		}

		return $clean['demos'] ? $clean : null;
	}

	/**
	 * A writer by its key.
	 *
	 * @param string $key Writer key.
	 * @return array|null
	 */
	public static function writer( $key ) {
		$writers = self::writers();

		return isset( $writers[ (string) $key ] ) ? $writers[ (string) $key ] : null;
	}

	/**
	 * Call a writer's callback.
	 *
	 * @param string $key  Writer key.
	 * @param string $name Callback (CALLBACKS).
	 * @param array  $args Arguments.
	 * @return mixed What it returns; null when the writer has no such callback.
	 */
	public static function call( $key, $name, array $args ) {
		$writer = self::writer( $key );
		if ( ! $writer || ! isset( $writer[ $name ] ) ) {
			return null;
		}

		return call_user_func_array( $writer[ $name ], $args );
	}

	/**
	 * The guests of a demo: the other writers that give a "new:" part its pages use (the pages
	 * the site can have, unmet()), in the order of the writers.
	 *
	 * @param string $writer Writer key of the demo.
	 * @param array  $data   Install data.
	 * @return string[] Writer keys.
	 */
	public static function guests( $writer, array $data ) {
		$used = array();
		foreach ( isset( $data['pages'] ) && is_array( $data['pages'] ) ? $data['pages'] : array() as $page ) {
			if ( ! is_array( $page ) || ! isset( $page['sections'] ) || ! is_array( $page['sections'] ) || self::unmet( $page ) ) {
				continue;
			}
			foreach ( $page['sections'] as $section ) {
				// A section is built from its "free_source" (ARNSMESU_Setup_Demo_Pages).
				$source = is_array( $section ) && isset( $section['free_source'] ) && is_string( $section['free_source'] ) ? trim( $section['free_source'] ) : '';
				if ( 0 === strpos( $source, 'new:' ) ) {
					$used[ $source ] = true;
				}
			}
		}
		$guests = array();
		if ( ! $used ) {
			return $guests;
		}
		foreach ( self::writers() as $key => $other ) {
			if ( (string) $key !== (string) $writer && array_intersect_key( $other['parts'], $used ) ) {
				$guests[] = (string) $key;
			}
		}

		return $guests;
	}

	/**
	 * Call the "guest" callback of each guest of the running demo.
	 *
	 * @param string $step    setup, records or pages.
	 * @param array  $context Step context (context(), with what the step adds).
	 * @return true|WP_Error The first error of a guest stops the step.
	 */
	public static function call_guests( $step, array $context ) {
		foreach ( isset( $context['guests'] ) ? (array) $context['guests'] : array() as $key ) {
			$context['guest'] = (string) $key;
			$result           = self::call( $key, 'guest', array( (string) $step, $context ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		return true;
	}

	/**
	 * What a plan page needs and the site does not have ("requires": a key or a list of keys).
	 * "woocommerce": an active WooCommerce; any other key: a site module of this copy whose
	 * writer is here. A key that names neither is not met.
	 *
	 * @param mixed $page Plan page.
	 * @return string[] The keys not met, in the plan's order.
	 */
	public static function unmet( $page ) {
		if ( ! is_array( $page ) || ! isset( $page['requires'] ) ) {
			return array();
		}
		$unmet = array();
		foreach ( (array) $page['requires'] as $need ) {
			$need = is_string( $need ) ? sanitize_key( $need ) : '';
			if ( '' === $need || in_array( $need, $unmet, true ) ) {
				continue;
			}
			$met = 'woocommerce' === $need ? class_exists( 'WooCommerce', false ) : self::module_ready( $need );
			if ( ! $met ) {
				$unmet[] = $need;
			}
		}

		return $unmet;
	}

	/**
	 * Whether a site module is in this copy of the plugin and its demo writer is here.
	 *
	 * @param string $module Module key (ARNSMESU_Admin::SITE_MODULES).
	 * @return bool
	 */
	private static function module_ready( $module ) {
		$modules = ARNSMESU_Admin::site_modules();

		return isset( $modules[ $module ] ) && null !== self::writer( $module );
	}

	/**
	 * Add a line to the notes of the running step (writer callbacks).
	 *
	 * @param string $text Note.
	 * @return void
	 */
	public static function note( $text ) {
		if ( '' !== (string) $text ) {
			self::$notes[] = (string) $text;
		}
	}

	/* Steps ------------------------------------------------------------------------------- */

	/**
	 * Run one demo step of the setup wizard for the site type, variant and level of the state.
	 *
	 * @param string $step  setup, records, media or pages.
	 * @param array  $state Setup state.
	 * @return array{label:string,notes:string[]}|WP_Error
	 */
	public static function step( $step, array $state ) {
		$found = ARNSMESU_Setup_Demo_Data::demo_for( isset( $state['type'] ) ? $state['type'] : '', isset( $state['variant'] ) ? $state['variant'] : '' );
		$data  = $found ? ARNSMESU_Setup_Demo_Data::get( $found['demo'] ) : array();
		if ( ! $data ) {
			return new WP_Error( 'arnsmesu_setup_demo_data', __( 'The sample content of this site type is missing from this copy of the plugin. Install the plugin again, then apply again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$created = self::created();
		if ( ! $created ) {
			return new WP_Error( 'arnsmesu_setup_demo_backup', __( 'Start the setup again: the backup of this run is missing.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! in_array( $step, self::STEPS, true ) ) {
			return new WP_Error( 'arnsmesu_setup_step', __( 'This step is not part of the setup.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$install     = self::journal( $created, $found['writer'], $found['demo'], isset( $state['level'] ) ? (string) $state['level'] : '' );
		$context     = self::context( $state, $found['writer'], $found['demo'], $data );
		self::$notes = array();
		$guests      = array_values( array_unique( array_merge( $install['guests'], $context['guests'] ) ) );
		if ( $install['guests'] !== $guests ) {
			// Undo setup calls every guest a step of this apply called.
			$install['guests'] = $guests;
			self::save_install( $install );
		}

		if ( 'setup' === $step ) {
			$result = ARNSMESU_Setup_Demo_Content::setup( $context );
		} elseif ( ! $install['types'] && ! empty( $data['content_model']['types'] ) ) {
			$result = array(
				'label' => __( 'Skipped: no content type of the demo was set up.', 'arn-smart-site-utilities-for-elementor' ),
				'notes' => array(),
			);
		} elseif ( 'records' === $step ) {
			$result = ARNSMESU_Setup_Demo_Content::records( $context );
		} elseif ( 'media' === $step ) {
			$result = ARNSMESU_Setup_Demo_Media::run( $context );
		} else {
			$result = ARNSMESU_Setup_Demo_Pages::run( $context );
			// The pages show the owner's details: what Company Data did not have was left out.
			foreach ( $context['company_notes'] as $note ) {
				self::note( $note );
			}
			// The Apply screen left the sample records out (PZ-TF-02); a demo without sample records has no such box.
			if ( isset( $state['demo_scope']['records'] ) && ! $state['demo_scope']['records'] && in_array( 'records', ARNSMESU_Setup_Wizard_Apply::demo_parts( $state ), true ) ) {
				self::note( __( 'The sample records were left out: the lists on the demo pages stay empty until you add your own.', 'arn-smart-site-utilities-for-elementor' ) );
			}
		}
		if ( is_array( $result ) ) {
			$result['notes'] = array_values( array_unique( array_merge( $result['notes'], self::$notes ) ) );
		}
		self::$notes = array();

		return $result;
	}

	/**
	 * What every step and writer callback gets: the writer, the demo, the level, the install
	 * data with the owner's company details in place of the demo's (ARNSMESU_Setup_Demo_Company),
	 * the notes on the details Company Data does not have, and the demo's guests (guests()).
	 *
	 * @param array  $state   Setup state.
	 * @param string $writer  Writer key.
	 * @param string $demo_id Demo ID.
	 * @param array  $data    Install data of the demo.
	 * @return array{writer:string,demo:string,level:string,state:array,data:array,company_notes:string[],created:int,guests:string[]}
	 */
	public static function context( array $state, $writer, $demo_id, array $data ) {
		$own = ARNSMESU_Setup_Demo_Company::details();

		return array(
			'writer'        => (string) $writer,
			'demo'          => (string) $demo_id,
			'level'         => isset( $state['level'] ) ? (string) $state['level'] : '',
			'state'         => $state,
			'data'          => ARNSMESU_Setup_Demo_Company::apply( $data, $own ),
			'company_notes' => ARNSMESU_Setup_Demo_Company::notes( $data, $own ),
			'created'       => self::created(),
			'guests'        => self::guests( (string) $writer, $data ),
		);
	}

	/* The journal of the last apply's demo ----------------------------------------------- */

	/**
	 * The stored journal of the last apply's demo (OPTION), every key present.
	 *
	 * @return array{created:int,writer:string,demo:string,level:string,guests:string[],types:string[],taxonomies:string[],previous:array,kept_on:array}
	 */
	public static function install() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? array_intersect_key( $stored, self::blank() ) : array();
		$merged = array_merge( self::blank(), $stored );
		foreach ( array( 'guests', 'types', 'taxonomies', 'previous', 'kept_on' ) as $key ) {
			$merged[ $key ] = is_array( $merged[ $key ] ) ? $merged[ $key ] : array();
		}
		foreach ( array( 'writer', 'demo', 'level' ) as $key ) {
			$merged[ $key ] = (string) $merged[ $key ];
		}
		$merged['created'] = (int) $merged['created'];

		return $merged;
	}

	/**
	 * Keep the journal.
	 *
	 * @param array $install install() with changes.
	 * @return void
	 */
	public static function save_install( array $install ) {
		update_option( self::OPTION, array_merge( self::blank(), array_intersect_key( $install, self::blank() ) ), false );
	}

	/**
	 * The journal of a site without a demo.
	 *
	 * @return array
	 */
	private static function blank() {
		return array(
			'created'    => 0,
			'writer'     => '',
			'demo'       => '',
			'level'      => '',
			'guests'     => array(),
			'types'      => array(),
			'taxonomies' => array(),
			'previous'   => array(),
			// What the writer's "kept_on" turned on while the content stayed (settings_undone()).
			'kept_on'    => array(),
		);
	}

	/**
	 * The journal for the apply of a backup: kept while it belongs to that apply, otherwise
	 * started again with the demo installed before (its backup time, writer, demo, level, types
	 * and taxonomies) kept as "previous" for Undo setup.
	 *
	 * @param int    $created Backup time of the apply.
	 * @param string $writer  Writer key.
	 * @param string $demo_id Demo ID.
	 * @param string $level   Level.
	 * @return array install()
	 */
	private static function journal( $created, $writer, $demo_id, $level ) {
		$install = self::install();
		if ( (int) $created !== $install['created'] ) {
			$previous = $install['previous'];
			if ( $install['created'] > 0 && '' !== $install['demo'] ) {
				$previous = array_diff_key( $install, array_flip( array( 'previous', 'kept_on' ) ) );
			}
			$install = array_merge(
				self::blank(),
				array(
					'created'  => (int) $created,
					'writer'   => (string) $writer,
					'demo'     => (string) $demo_id,
					'level'    => (string) $level,
					'previous' => $previous,
				)
			);
			self::save_install( $install );
		}

		return $install;
	}

	/**
	 * The backup time of the last apply, 0 without a backup.
	 *
	 * @return int
	 */
	public static function created() {
		$backup = ARNSMESU_Setup_Wizard_Store::backup();

		return $backup ? (int) $backup['created'] : 0;
	}

	/**
	 * Whether the journal belongs to the apply Undo setup would undo now.
	 *
	 * @return bool
	 */
	public static function undoable() {
		$install = self::install();

		return $install['created'] > 0 && self::created() === $install['created'];
	}

	/* Shared helpers (the steps and the writers use them) --------------------------------- */

	/**
	 * Record a post the demo made for Undo setup (ARNSMESU_Setup_Wizard_Apply::remember()),
	 * only while the journal belongs to the apply that has the backup.
	 *
	 * @param string $kind    Backup kind (KIND_RECORDS, KIND_PAGES, attachments …).
	 * @param int    $post_id Post ID.
	 * @return bool Whether it was recorded.
	 */
	public static function remember( $kind, $post_id ) {
		if ( ! self::undoable() ) {
			return false;
		}

		return ARNSMESU_Setup_Wizard_Apply::remember( $kind, $post_id );
	}

	/**
	 * The key a made post or menu carries.
	 *
	 * @param string $demo_id  Demo ID.
	 * @param string $plan_key Plan key (record ID, "page:<key>", "menu:<which>").
	 * @return string
	 */
	public static function key( $demo_id, $plan_key ) {
		return (string) $demo_id . ':' . (string) $plan_key;
	}

	/**
	 * The post a demo made for a plan key (a record, a profile, a page), in any status but the
	 * Trash: a page Undo setup moved there is made again by the next apply.
	 *
	 * @param string $demo_id  Demo ID.
	 * @param string $plan_key Plan key.
	 * @return int Post ID, 0 when none.
	 */
	public static function post_id_for( $demo_id, $plan_key ) {
		$keys = self::keys( (string) $demo_id );

		return isset( $keys[ (string) $plan_key ] ) ? $keys[ (string) $plan_key ] : 0;
	}

	/**
	 * Mark a post as the one a demo made for a plan key. Written last, when the post is
	 * complete, so a post a stopped step left half made is not taken for it.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $demo_id  Demo ID.
	 * @param string $plan_key Plan key.
	 * @return void
	 */
	public static function set_key( $post_id, $demo_id, $plan_key ) {
		update_post_meta( (int) $post_id, self::KEY_META, self::key( $demo_id, $plan_key ) );
		self::keys( (string) $demo_id );
		self::$keys[ (string) $demo_id ][ (string) $plan_key ] = (int) $post_id;
	}

	/**
	 * Plan key => post ID of a demo's posts outside the Trash (one query per demo and request).
	 *
	 * @param string $demo_id Demo ID.
	 * @return array<string,int>
	 */
	private static function keys( $demo_id ) {
		global $wpdb;
		if ( isset( self::$keys[ $demo_id ] ) ) {
			return self::$keys[ $demo_id ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One read of the demo keys; posts deleted meanwhile are left out by the join.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value LIKE %s AND p.post_status <> 'trash' ORDER BY pm.post_id ASC",
				self::KEY_META,
				$wpdb->esc_like( $demo_id . ':' ) . '%'
			)
		);
		$keys = array();
		foreach ( (array) $rows as $row ) {
			$plan_key = substr( (string) $row->meta_value, strlen( $demo_id ) + 1 );
			if ( '' !== $plan_key && ! isset( $keys[ $plan_key ] ) ) {
				$keys[ $plan_key ] = (int) $row->post_id;
			}
		}
		self::$keys[ $demo_id ] = $keys;

		return $keys;
	}

	/**
	 * A term of a taxonomy by its slug.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Slug.
	 * @return int Term ID, 0 when none (or the taxonomy is not registered).
	 */
	public static function term_id_for( $taxonomy, $slug ) {
		$term = get_term_by( 'slug', (string) $slug, (string) $taxonomy );

		return $term instanceof WP_Term ? (int) $term->term_id : 0;
	}

	/**
	 * The attachment of a demo image (imported from a demo media pack).
	 *
	 * @param string $image_id Image ID in the demo data.
	 * @return int Attachment ID; 0 = placeholder (no pack imported, or the image was not in it).
	 */
	public static function image_for( $image_id ) {
		global $wpdb;
		if ( null === self::$images ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One read of the imported demo images per request.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = 'attachment' ORDER BY pm.post_id ASC",
					self::IMAGE_META
				)
			);
			self::$images = array();
			foreach ( (array) $rows as $row ) {
				if ( ! isset( self::$images[ (string) $row->meta_value ] ) ) {
					self::$images[ (string) $row->meta_value ] = (int) $row->post_id;
				}
			}
		}

		return isset( self::$images[ (string) $image_id ] ) ? self::$images[ (string) $image_id ] : 0;
	}

	/**
	 * Forget the writers, posts and images found in this request (after an import, tests).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$writers = null;
		self::$keys    = array();
		self::$images  = null;
		ARNSMESU_Setup_Demo_Data::flush();
	}

	/**
	 * The notice on sample texts that make promises for the site owner (answers, response
	 * times, sample rates; user decision 2026-11-23).
	 *
	 * @return string
	 */
	public static function example_notice() {
		return __( 'Example: edit before publishing', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Mark a term (or a menu) the demo made, for Undo setup.
	 *
	 * @param int $term_id Term ID.
	 * @return bool Whether it was marked.
	 */
	public static function mark_term( $term_id ) {
		$install = self::install();
		if ( $install['created'] < 1 || (int) $term_id < 1 ) {
			return false;
		}

		return (bool) update_term_meta( (int) $term_id, self::MARK, $install['created'] );
	}

	/* Undo setup ---------------------------------------------------------------------------- */

	/**
	 * "arnsmesu/setup/undone": what the undone apply's demo made besides posts and menus (the
	 * engine removed those). Marked terms that no post uses and that have no child left are
	 * deleted; for the journal of that apply the writer's undo and its guests' "guest"
	 * ( 'undo', $journal ) run and the demo installed before it becomes the journal again.
	 * Once per apply and request. A menu Undo setup kept because the site owner changed it stays.
	 * While the settings of that apply stay (only its content was undone), its backup keeps the
	 * journal for settings_undone(); when they went first, the journal gives the writer's undo
	 * what its "kept_on" turned on.
	 *
	 * @param array $summary ARNSMESU_Setup_Wizard_Apply::undo() of the undone apply ("kept": posts and menus that stay).
	 * @return void
	 */
	public static function undone( $summary ) {
		$created = is_array( $summary ) && isset( $summary['created'] ) ? (int) $summary['created'] : 0;
		if ( $created < 1 || self::$undone === $created ) {
			return;
		}
		self::$undone = $created;
		self::remove_terms( $created, isset( $summary['kept']['menus'] ) ? array_map( 'intval', (array) $summary['kept']['menus'] ) : array() );

		$install = self::install();
		if ( $created === $install['created'] ) {
			if ( '' !== $install['writer'] ) {
				self::call( $install['writer'], 'undo', array( $install ) );
			}
			foreach ( $install['guests'] as $guest ) {
				self::call( (string) $guest, 'guest', array( 'undo', $install ) );
			}
			// The backup is gone once both parts are undone; it stays while the settings do.
			$backup = ARNSMESU_Setup_Wizard_Store::backup();
			if ( $backup && $created === (int) $backup['created'] ) {
				$backup[ self::UNDONE_KEY ] = $install;
				ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
			}
			if ( $install['previous'] ) {
				self::save_install( $install['previous'] );
			} else {
				delete_option( self::OPTION );
			}
		}
		self::flush();
	}

	/**
	 * "arnsmesu/setup/settings_undone": the settings of an apply went back on their own. After
	 * its content (a later Undo setup), for the demo of that apply (the journal undone() kept in
	 * its backup) the writer's "restored" runs now that they are back: a content type the
	 * restored settings turn off may have to stay on for the site's own posts. Before it, the
	 * content stays and the writer's "kept_on" keeps its types on; the journal keeps what that
	 * turned on ("kept_on") for the writer's undo.
	 *
	 * @param array $summary ARNSMESU_Setup_Wizard_Apply::undo() of the apply.
	 * @param array $backup  Its backup before this undo.
	 * @return void
	 */
	public static function settings_undone( $summary, $backup = array() ) {
		$journal = is_array( $backup ) && isset( $backup[ self::UNDONE_KEY ] ) && is_array( $backup[ self::UNDONE_KEY ] ) ? $backup[ self::UNDONE_KEY ] : array();
		$created = is_array( $summary ) && isset( $summary['created'] ) ? (int) $summary['created'] : 0;
		if ( $created < 1 ) {
			return;
		}
		if ( isset( $journal['created'], $journal['writer'] ) && $created === (int) $journal['created'] && '' !== (string) $journal['writer'] ) {
			self::call( (string) $journal['writer'], 'restored', array( $journal ) );
			self::flush();
			return;
		}
		$install = self::install();
		if ( $created !== $install['created'] || '' === $install['writer'] ) {
			return;
		}
		$kept_on = self::call( $install['writer'], 'kept_on', array( $install ) );
		if ( is_array( $kept_on ) && $kept_on ) {
			$install['kept_on'] = $kept_on;
			self::save_install( $install );
		}
		self::flush();
	}

	/**
	 * Delete the marked menus an apply left (the engine deletes those of its backup) but the
	 * kept ones, and its marked terms that no post uses and that have no child left (deepest
	 * first: a pass deletes the leaves, the next their parents).
	 *
	 * @param int   $created Backup time of the apply.
	 * @param int[] $kept    Menus Undo setup kept.
	 * @return void
	 */
	private static function remove_terms( $created, array $kept ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Undo setup only.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tt.term_taxonomy_id, tt.taxonomy FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id WHERE tm.meta_key = %s AND tm.meta_value = %s",
				self::MARK,
				(string) $created
			)
		);
		$terms = array();
		foreach ( (array) $rows as $row ) {
			if ( 'nav_menu' === $row->taxonomy ) {
				if ( ! in_array( (int) $row->term_id, $kept, true ) ) {
					wp_delete_nav_menu( (int) $row->term_id );
				}
				continue;
			}
			$terms[] = $row;
		}
		do {
			$deleted = 0;
			foreach ( $terms as $index => $row ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Undo setup only.
				$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", (int) $row->term_taxonomy_id ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Undo setup only.
				$children = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE parent = %d AND taxonomy = %s", (int) $row->term_id, $row->taxonomy ) );
				if ( $used > 0 ) {
					// Used by a post of the site: it stays, with its parents.
					unset( $terms[ $index ] );
					continue;
				}
				if ( $children > 0 ) {
					continue;
				}
				// A taxonomy that is not registered in this request is registered for the delete only.
				$registered = taxonomy_exists( $row->taxonomy );
				if ( ! $registered ) {
					register_taxonomy(
						$row->taxonomy,
						array(),
						array(
							'public'       => false,
							'hierarchical' => true,
						)
					);
				}
				wp_delete_term( (int) $row->term_id, $row->taxonomy );
				if ( ! $registered ) {
					unregister_taxonomy( $row->taxonomy );
				}
				unset( $terms[ $index ] );
				++$deleted;
			}
		} while ( $deleted > 0 );
	}
}
