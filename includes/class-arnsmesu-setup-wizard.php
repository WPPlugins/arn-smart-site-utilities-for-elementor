<?php
/**
 * Setup wizard (VDX-F-008): ARN Utilities → Setup. The screens of the steps and
 * their requests, the Apply progress, the undo window, the one-time redirect
 * after the first activation, the reminder notice, the "Guided Setup" row of the
 * dashboard and the setup address the Vendix theme asks for. The engine
 * (ARNSMESU_Setup_Wizard_Store, _Profiles, _Plugins, _Apply, _Pages) keeps the
 * choices and changes the site; its files load only for the wizard's requests.
 * The site types come from the registry ARNSMESU_Setup_Wizard_Types (VDX-F-072 a),
 * which the plugin loads on every request for the theme's site variant.
 *
 * While ARN Smart Vendix (Vendix Pro) is active, its own setup takes over: this
 * screen only points to it, and nothing here redirects, reminds or answers the
 * theme.
 *
 * Every step is a form drawn on the server and posted to admin-post.php, so the
 * steps work without JavaScript. setup-wizard.js adds the Apply progress, the
 * plugin buttons, the Media Library for the logo and the undo window.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard {

	/** The wizard screen under ARN Utilities. */
	const PAGE = 'arn-smart-site-utilities-for-elementor-setup';

	/** The ARN Utilities menu. */
	const PARENT = 'arn-smart-site-utilities-for-elementor';

	/** The setup screen of ARN Smart Vendix. */
	const PRO_PAGE = 'arn-vendix-setup';

	/** Name of the posted step fields; inside it the keys of the stored state. */
	const FIELD = 'arnsmesu_setup';

	/** Name of the parts ticked in the undo window (ARNSMESU_Setup_Wizard_Apply::PARTS); the form without it undoes every part. */
	const UNDO_FIELD = 'arnsmesu_setup_undo';

	/** Transient (per user, with the user ID) holding the message of a failed request for the next screen. */
	const ERROR_TRANSIENT = 'arnsmesu_setup_error_';

	/**
	 * Error codes of an Apply step that stopped for its time budget, not for a choice: the
	 * same step goes on where it stopped, so the script runs it again by itself (the sample
	 * records of a demo, ARNSMESU_Setup_Demo_Content).
	 */
	const RETRY_CODES = array( 'arnsmesu_setup_demo_more' );

	/** @var string Hook suffix of the wizard screen. */
	private static $hook = '';

	/** @var string|null Step shown on this screen (current_step(), once per request). */
	private static $screen_step = null;

	/**
	 * Hook the wizard into wp-admin (the main file loads it for wp-admin requests).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 11 );
		add_action( 'load-plugins.php', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_arnsmesu_setup_step', array( __CLASS__, 'handle_step' ) );
		add_action( 'admin_post_arnsmesu_setup_plugin', array( __CLASS__, 'handle_plugin' ) );
		add_action( 'wp_ajax_arnsmesu_setup_plugin', array( __CLASS__, 'handle_plugin' ) );
		add_action( 'admin_post_arnsmesu_setup_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'wp_ajax_arnsmesu_setup_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_arnsmesu_setup_undo', array( __CLASS__, 'handle_undo' ) );
		add_action( 'admin_post_arnsmesu_setup_restart', array( __CLASS__, 'handle_restart' ) );
		add_action( 'admin_post_arnsmesu_setup_dismiss', array( __CLASS__, 'handle_dismiss' ) );
		// The Vendix theme's welcome page asks where its "Start setup" goes and whether the setup is finished.
		add_filter( 'vendix_theme/setup_url', array( __CLASS__, 'theme_setup_url' ) );
		add_filter( 'vendix_theme/setup_complete', array( __CLASS__, 'theme_setup_complete' ) );
	}

	/**
	 * Load the engine classes the wizard uses.
	 *
	 * @param string[] $parts types, store, profiles, plugins, apply, pages.
	 * @return void
	 */
	private static function engine( array $parts = array( 'types', 'store', 'profiles', 'plugins' ) ) {
		foreach ( $parts as $part ) {
			if ( ! class_exists( 'ARNSMESU_Setup_Wizard_' . ucfirst( $part ), false ) ) {
				require_once ARNSMESU_PATH . 'includes/class-arnsmesu-setup-wizard-' . $part . '.php';
			}
		}
	}

	/**
	 * Whether ARN Smart Vendix (Vendix Pro) is active: its own setup takes over.
	 * It loads after this plugin, so this is asked from plugins_loaded on.
	 *
	 * @return bool
	 */
	private static function pro_active() {
		return defined( 'ARNMRTVNDX_VERSION' );
	}

	/**
	 * Address of the wizard, of one of its steps or screens.
	 *
	 * @param string $step Step or screen; empty for where the wizard left off.
	 * @param array  $args More query arguments.
	 * @return string
	 */
	public static function url( $step = '', array $args = array() ) {
		if ( '' !== $step ) {
			$args = array( 'step' => $step ) + $args;
		}

		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * ARN Utilities → Setup, right after the dashboard.
	 *
	 * @return void
	 */
	public static function add_page() {
		self::$hook = (string) add_submenu_page(
			self::PARENT,
			__( 'Site Setup', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Setup', 'arn-smart-site-utilities-for-elementor' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' ),
			1
		);
	}

	/**
	 * The wizard's stylesheet and script, only on its own screen.
	 *
	 * @param string $hook Hook suffix of the screen.
	 * @return void
	 */
	public static function enqueue( $hook ) {
		if ( '' === self::$hook || self::$hook !== $hook ) {
			return;
		}
		wp_enqueue_style( 'arnsmesu-setup-wizard', ARNSMESU_URL . 'assets/css/setup-wizard.css', array(), ARNSMESU_VERSION );
		if ( self::pro_active() ) {
			return;
		}
		self::engine();
		$step = self::current_step( ARNSMESU_Setup_Wizard_Store::state() );
		if ( 'company' === $step ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'arnsmesu-setup-wizard', ARNSMESU_URL . 'assets/js/setup-wizard.js', array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			'arnsmesu-setup-wizard',
			'arnsmesuSetup',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'working'     => __( 'Working…', 'arn-smart-site-utilities-for-elementor' ),
					'active'      => __( '✓ Active', 'arn-smart-site-utilities-for-elementor' ),
					'failed'      => __( 'Something went wrong. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
					'applying'    => __( 'Applying…', 'arn-smart-site-utilities-for-elementor' ),
					'stepDone'    => __( 'Done', 'arn-smart-site-utilities-for-elementor' ),
					'stepFailed'  => __( 'Failed', 'arn-smart-site-utilities-for-elementor' ),
					'stopped'     => __( 'The setup stopped here.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: 1: number of this try, 2: number of tries. */
					'retrying'    => __( 'Trying again (%1$d of %2$d)…', 'arn-smart-site-utilities-for-elementor' ),
					'replaceUndo' => __( 'Applying again replaces the undo point of the previous setup. Apply anyway?', 'arn-smart-site-utilities-for-elementor' ),
					'leave'       => __( 'The setup is still being applied. Leave this page?', 'arn-smart-site-utilities-for-elementor' ),
					'logoTitle'   => __( 'Choose your logo', 'arn-smart-site-utilities-for-elementor' ),
					'logoUse'     => __( 'Use this logo', 'arn-smart-site-utilities-for-elementor' ),
					'iconTitle'   => __( 'Choose your site icon', 'arn-smart-site-utilities-for-elementor' ),
					'iconUse'     => __( 'Use this icon', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
	}

	/* The Vendix theme ------------------------------------------------------------------ */

	/**
	 * vendix_theme/setup_url: the wizard's address for the theme's "Start setup",
	 * for an administrator and only while ARN Smart Vendix is not active (it gives
	 * its own address then).
	 *
	 * @param string $url Address so far.
	 * @return string
	 */
	public static function theme_setup_url( $url ) {
		if ( self::pro_active() || ! current_user_can( 'manage_options' ) ) {
			return $url;
		}
		return self::url();
	}

	/**
	 * vendix_theme/setup_complete: whether the setup was applied, only while ARN
	 * Smart Vendix is not active.
	 *
	 * @param bool $complete Answer so far.
	 * @return bool
	 */
	public static function theme_setup_complete( $complete ) {
		if ( self::pro_active() ) {
			return $complete;
		}
		self::engine( array( 'types', 'store', 'profiles' ) );
		return ! empty( ARNSMESU_Setup_Wizard_Store::state()['completed'] ) || (bool) $complete;
	}

	/* Screens ------------------------------------------------------------------------- */

	/**
	 * The step or screen this request shows: the one asked for, otherwise where the
	 * wizard left off (the step after the last saved one) or the done screen.
	 *
	 * @param array $state Stored state.
	 * @return string
	 */
	private static function current_step( array $state ) {
		if ( null !== self::$screen_step ) {
			return self::$screen_step;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$asked     = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		$completed = ! empty( $state['completed'] );
		if ( in_array( $asked, ARNSMESU_Setup_Wizard_Store::STEPS, true ) ) {
			$step = $asked;
		} elseif ( 'done' === $asked && $completed ) {
			$step = 'done';
		} elseif ( 'undo' === $asked && self::can_undo() ) {
			$step = 'undo';
		} elseif ( $completed ) {
			$step = 'done';
		} elseif ( empty( $state['done'] ) ) {
			$step = 'welcome';
		} else {
			$step = self::next( (string) $state['step'] );
		}
		self::$screen_step = $step;

		return $step;
	}

	/**
	 * The step after $step (the last step stays).
	 *
	 * @param string $step Step.
	 * @return string
	 */
	private static function next( $step ) {
		$steps = ARNSMESU_Setup_Wizard_Store::STEPS;
		$index = array_search( $step, $steps, true );

		return false === $index ? 'welcome' : $steps[ min( $index + 1, count( $steps ) - 1 ) ];
	}

	/**
	 * The step before $step (the first step stays).
	 *
	 * @param string $step Step.
	 * @return string
	 */
	private static function previous( $step ) {
		$steps = ARNSMESU_Setup_Wizard_Store::STEPS;
		$index = array_search( $step, $steps, true );

		return false === $index ? 'welcome' : $steps[ max( $index - 1, 0 ) ];
	}

	/**
	 * Whether the last setup can be undone: its backup is kept and ARN Smart Vendix
	 * is not active (its setup may use the pages this one made).
	 *
	 * @return bool
	 */
	private static function can_undo() {
		self::engine();

		return ! self::pro_active() && null !== ARNSMESU_Setup_Wizard_Store::backup();
	}

	/**
	 * Whether a finished setup is kept for Undo: applying again replaces that undo point.
	 *
	 * @return bool
	 */
	private static function replaces_undo_point() {
		if ( ! self::can_undo() ) {
			return false;
		}
		$backup = ARNSMESU_Setup_Wizard_Store::backup();

		return ! empty( $backup['finished'] );
	}

	/**
	 * Labels of the steps in the step list.
	 *
	 * @return array
	 */
	private static function step_labels() {
		return array(
			'welcome'  => __( 'Welcome', 'arn-smart-site-utilities-for-elementor' ),
			'type'     => __( 'Site type', 'arn-smart-site-utilities-for-elementor' ),
			'plugins'  => __( 'Plugins', 'arn-smart-site-utilities-for-elementor' ),
			'features' => __( 'Features', 'arn-smart-site-utilities-for-elementor' ),
			'look'     => __( 'Look', 'arn-smart-site-utilities-for-elementor' ),
			'company'  => __( 'Company', 'arn-smart-site-utilities-for-elementor' ),
			'apply'    => __( 'Apply', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The step list: label, state (done, current or empty) and, for a step
	 * already answered, its address.
	 *
	 * @param string $step  Step on screen.
	 * @param array  $state Stored state.
	 * @return array[]
	 */
	private static function step_list( $step, array $state ) {
		$after = in_array( $step, array( 'done', 'undo' ), true );
		$list  = array();
		foreach ( self::step_labels() as $id => $label ) {
			$status = '';
			if ( $after || ( in_array( $id, (array) $state['done'], true ) && $id !== $step ) ) {
				$status = 'done';
			}
			if ( $id === $step ) {
				$status = 'current';
			}
			$list[] = array(
				'label'  => $label,
				'status' => $status,
				'url'    => 'done' === $status && ! $after ? self::url( $id ) : '',
			);
		}

		return $list;
	}

	/**
	 * The notice a request back from a wizard request carries: [type, text] or null.
	 * A failed request leaves its own message (the engine's) for this screen once.
	 *
	 * @return array|null
	 */
	private static function message() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result code of a redirect.
		$code   = isset( $_GET['arnsmesu_setup_msg'] ) ? sanitize_key( wp_unslash( $_GET['arnsmesu_setup_msg'] ) ) : '';
		$detail = (string) get_transient( self::ERROR_TRANSIENT . get_current_user_id() );
		if ( '' !== $detail ) {
			delete_transient( self::ERROR_TRANSIENT . get_current_user_id() );
		}
		switch ( $code ) {
			case 'plugins':
				return array( 'warn', __( 'Install and activate the plugins below to continue.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'no_type':
				return array( 'warn', __( 'Choose what you are building first.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'plugin_failed':
				if ( '' === $detail ) {
					return array( 'error', __( 'The plugin could not be installed or activated. Try again, or install it in Plugins → Add New.', 'arn-smart-site-utilities-for-elementor' ) );
				}
				/* translators: %s: the reason WordPress gave. */
				return array( 'error', sprintf( __( 'The plugin could not be installed or activated: %s', 'arn-smart-site-utilities-for-elementor' ), $detail ) );
			case 'apply_failed':
				if ( '' === $detail ) {
					$text = __( 'The setup stopped before it finished.', 'arn-smart-site-utilities-for-elementor' );
				} else {
					/* translators: %s: the reason the setup gave. */
					$text = sprintf( __( 'The setup stopped before it finished: %s', 'arn-smart-site-utilities-for-elementor' ), $detail );
				}
				if ( self::can_undo() ) {
					$text .= ' ' . __( 'What was applied so far can be undone.', 'arn-smart-site-utilities-for-elementor' );
				}
				return array( 'error', $text );
			case 'undone':
				$text = __( 'The setup was undone. Your previous settings are back.', 'arn-smart-site-utilities-for-elementor' );
				// The detail names what stayed because you changed it after the setup.
				return array( 'ok', '' !== $detail ? $text . ' ' . $detail : $text );
			case 'undone_settings':
				$text = __( 'The settings and design of the setup were undone. The content it made stays; Undo setup can still remove it.', 'arn-smart-site-utilities-for-elementor' );
				return array( 'ok', '' !== $detail ? $text . ' ' . $detail : $text );
			case 'undone_content':
				$text = __( 'The content the setup made was removed. Its settings and design stay; Undo setup can still put your previous ones back.', 'arn-smart-site-utilities-for-elementor' );
				return array( 'ok', '' !== $detail ? $text . ' ' . $detail : $text );
			case 'undo_failed':
				if ( '' === $detail ) {
					return array( 'error', __( 'The setup could not be undone.', 'arn-smart-site-utilities-for-elementor' ) );
				}
				/* translators: %s: the reason the setup gave. */
				return array( 'error', sprintf( __( 'The setup could not be undone: %s', 'arn-smart-site-utilities-for-elementor' ), $detail ) );
			case 'restarted':
				$text = __( 'A new setup has started.', 'arn-smart-site-utilities-for-elementor' );
				if ( self::replaces_undo_point() ) {
					$text .= ' ' . __( 'Applying it replaces the undo point of the previous setup; undo that setup first if you want the site back as it was before it.', 'arn-smart-site-utilities-for-elementor' );
				}
				return array( 'info', $text );
		}

		return null;
	}

	/**
	 * ARN Utilities → Setup.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		if ( self::pro_active() ) {
			$pro_url = admin_url( 'admin.php?page=' . self::PRO_PAGE );
			include ARNSMESU_PATH . 'includes/admin/views/view-setup-wizard-pro.php';
			return;
		}
		self::engine();
		$state    = ARNSMESU_Setup_Wizard_Store::state();
		$step     = self::current_step( $state );
		$steps    = self::step_list( $step, $state );
		$labels   = self::step_labels();
		$position = array_search( $step, ARNSMESU_Setup_Wizard_Store::STEPS, true );
		$back     = self::url( self::previous( $step ) );
		$message  = self::message();
		$undo     = self::can_undo();
		$numbers  = $undo ? self::undo_numbers() : array();
		$data     = self::step_data( $step, $state, $numbers );
		// The undo window and the undo screen.
		$data['undo_lines'] = $undo ? self::undo_lines( $numbers ) : array();
		include ARNSMESU_PATH . 'includes/admin/views/view-setup-wizard.php';
	}

	/**
	 * What the view needs for one step.
	 *
	 * @param string $step    Step or screen.
	 * @param array  $state   Stored state.
	 * @param array  $numbers undo_numbers() of the last setup.
	 * @return array
	 */
	private static function step_data( $step, array $state, array $numbers ) {
		$types   = ARNSMESU_Setup_Wizard_Profiles::types();
		$type    = (string) $state['type'];
		$variant = (string) $state['variant'];
		$level   = (string) $state['level'];
		$data    = array(
			'type'          => $type,
			'type_label'    => isset( $types[ $type ]['label'] ) ? $types[ $type ]['label'] : '',
			'variant_label' => isset( $types[ $type ]['variants'][ $variant ]['label'] ) ? $types[ $type ]['variants'][ $variant ]['label'] : '',
			'level_label'   => isset( $types[ $type ]['levels'][ $level ]['label'] ) ? $types[ $type ]['levels'][ $level ]['label'] : '',
		);
		switch ( $step ) {
			case 'type':
				$data['types']   = $types;
				$data['pro_url'] = ARNSMESU_Setup_Wizard_Profiles::PRO_URL;
				// The saved choice, otherwise the Vendix theme's site type at its first level.
				$chosen           = '' !== $type ? $type : ARNSMESU_Setup_Wizard_Profiles::suggested_type();
				$levels           = ARNSMESU_Setup_Wizard_Profiles::free_levels( $chosen );
				$data['selected'] = $chosen . ':' . ( '' !== $level ? $level : (string) reset( $levels ) );
				// The saved sub-option of the saved type; every other type starts with its own choice ('').
				$data['variant'] = $variant;
				// The picture in the demo's colours, "View demo" and what each level and sub-option brings (10-06).
				$data['cards'] = self::type_cards( $types );
				break;
			case 'plugins':
				$definition            = ARNSMESU_Setup_Wizard_Types::get( $type );
				$data['plugins_title'] = $definition && '' !== $definition['plugins_title'] ? $definition['plugins_title'] : __( 'Plugins for your site', 'arn-smart-site-utilities-for-elementor' );
				$data['plugins']       = self::plugin_rows( $type, $variant );
				$data['ready']         = self::plugins_ready( $type, $variant );
				break;
			case 'features':
				$data['groups']     = self::feature_groups( $state );
				$data['modes']      = ARNSMESU_Setup_Wizard_Profiles::store_modes();
				$data['store_mode'] = (string) $state['store_mode'];
				break;
			case 'look':
				$data['look']    = ARNSMESU_Setup_Wizard_Profiles::look( $type, $variant );
				$data['choice']  = self::look_choice( $state );
				$data['layouts'] = ARNSMESU_Setup_Wizard_Profiles::site_wide_layouts();
				$data['vendix']  = 'vendix' === get_template();
				break;
			case 'company':
				$data['values'] = self::company_values( $state );
				// The site still has WordPress's default tagline: the empty tagline field removes it.
				$data['default_tagline'] = ARNSMESU_Setup_Wizard_Profiles::is_default_tagline( (string) get_option( 'blogdescription' ) );
				break;
			case 'apply':
				self::engine( array( 'apply' ) );
				$data['steps']    = ARNSMESU_Setup_Wizard_Apply::steps( $state );
				$data['summary']  = self::apply_summary( $state, $data['steps'] );
				$data['company']  = self::company_values( $state );
				$data['pages']    = ARNSMESU_Setup_Wizard_Profiles::sample_pages( $type, $level, $variant );
				$data['replaces'] = self::replaces_undo_point();
				// The company card says when Apply empties the administrator's address kept as the company e-mail.
				$data['admin_email'] = ARNSMESU_Setup_Wizard_Apply::admin_email_kept( $state );
				// And what it changes of the site title, tagline and site icon.
				$data['identity'] = ARNSMESU_Setup_Wizard_Apply::identity_changes( $state );
				// The parts of the demo content that can be left out, and what the server and plugins bring (PZ-TF-02).
				$data['demo_parts'] = ARNSMESU_Setup_Wizard_Apply::demo_parts( $state );
				$data['checks']     = ARNSMESU_Setup_Wizard_Plugins::system_check( $type, $variant );
				break;
			case 'done':
				$data['results']   = self::done_rows( $numbers );
				$data['translate'] = self::translate_note( $numbers );
				$data['notes']     = self::result_notes( $state );
				$data['next']      = self::next_cards( $type );
				break;
		}

		return $data;
	}

	/**
	 * What the site type cards show besides their label (10-06): the own colours of the
	 * type's demo for its picture (ARNSMESU_Setup_Wizard_Profiles::demo_look(); null shows
	 * the icon alone), the address of its live demo for "View demo" ('' shows no link) and
	 * what each level of Site Utilities brings with each sub-option ('' for the type's own
	 * choice; a Vendix Pro level is not a choice here).
	 *
	 * @param array $types ARNSMESU_Setup_Wizard_Profiles::types().
	 * @return array<string,array{look:array|null,demo_url:string,includes:array<string,array<string,string>>}>
	 */
	private static function type_cards( array $types ) {
		$cards = array();
		foreach ( $types as $type => $type_data ) {
			/**
			 * The address of a site type's live demo, for the "View demo" link of its card
			 * (none by default: the card shows the link only with an address).
			 *
			 * @param string $url  Address ('').
			 * @param string $type Site type.
			 */
			$url      = apply_filters( 'arnsmesu/setup/demo_url', '', (string) $type );
			$includes = array();
			foreach ( $type_data['levels'] as $level => $level_data ) {
				if ( ! empty( $level_data['pro'] ) ) {
					continue;
				}
				foreach ( array_merge( array( '' ), array_keys( $type_data['variants'] ) ) as $variant ) {
					$includes[ $level ][ $variant ] = self::type_includes( (string) $type, (string) $variant, (string) $level );
				}
			}
			$cards[ $type ] = array(
				'look'     => ARNSMESU_Setup_Wizard_Profiles::demo_look( (string) $type ),
				'demo_url' => is_string( $url ) ? esc_url_raw( $url, array( 'http', 'https' ) ) : '',
				'includes' => $includes,
			);
		}

		return $cards;
	}

	/**
	 * What a level of a site type brings with a sub-option, for the summary under the cards:
	 * the demo's pages, sample records and forms when it has a demo
	 * (ARNSMESU_Setup_Wizard_Profiles::demo_contents()), otherwise the sample pages it can
	 * add, then how many features it turns on.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant ('' for the type itself).
	 * @param string $level   Level.
	 * @return string '' when it brings nothing to name.
	 */
	private static function type_includes( $type, $variant, $level ) {
		$parts = array();
		$demo  = ARNSMESU_Setup_Wizard_Profiles::demo_contents( $type, $variant, $level );
		if ( $demo ) {
			if ( $demo['pages'] ) {
				/* translators: 1: number of pages, 2: their titles, for example "Home, Rooms, Dining, …". */
				$parts[] = sprintf( _n( '%1$d demo page (%2$s)', '%1$d demo pages (%2$s)', count( $demo['pages'] ), 'arn-smart-site-utilities-for-elementor' ), count( $demo['pages'] ), self::short_list( $demo['pages'] ) );
			}
			if ( $demo['records'] ) {
				/* translators: %d: number of sample records and profiles. */
				$parts[] = sprintf( _n( '%d sample record', '%d sample records', $demo['records'], 'arn-smart-site-utilities-for-elementor' ), $demo['records'] );
			}
			if ( $demo['forms'] ) {
				/* translators: %d: number of forms. */
				$parts[] = sprintf( _n( '%d form', '%d forms', $demo['forms'], 'arn-smart-site-utilities-for-elementor' ), $demo['forms'] );
			}
		} else {
			$pages = ARNSMESU_Setup_Wizard_Profiles::sample_pages( $type, $level, $variant );
			if ( $pages ) {
				/* translators: %s: page titles, for example "Home, About, Contact". */
				$parts[] = sprintf( __( 'sample pages if you want them (%s)', 'arn-smart-site-utilities-for-elementor' ), self::short_list( $pages ) );
			}
		}
		$on = 0;
		foreach ( ARNSMESU_Setup_Wizard_Profiles::features( $type, $level, $variant ) as $feature ) {
			$on += $feature['on'] ? 1 : 0;
		}
		if ( $on ) {
			/* translators: %d: number of features. */
			$parts[] = sprintf( _n( '%d feature turned on', '%d features turned on', $on, 'arn-smart-site-utilities-for-elementor' ), $on );
		}

		/* translators: %s: what the level brings, for example "6 demo pages (Home, Rooms, …), 24 sample records and 9 features turned on". */
		return $parts ? sprintf( __( 'Comes with %s.', 'arn-smart-site-utilities-for-elementor' ), wp_sprintf_l( '%l', $parts ) ) : '';
	}

	/**
	 * The first titles of a list, then an ellipsis when there are more.
	 *
	 * @param string[] $titles Titles.
	 * @return string
	 */
	private static function short_list( array $titles ) {
		$shown = implode( ', ', array_slice( $titles, 0, 4 ) );

		return count( $titles ) > 4 ? $shown . ', …' : $shown;
	}

	/**
	 * Rows of the Plugins step: the plugins the chosen site type and variant need.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant.
	 * @return array[]
	 */
	private static function plugin_rows( $type, $variant ) {
		$descriptions = array(
			'woocommerce' => __( 'Adds the shop, cart and checkout. Free, from WordPress.org.', 'arn-smart-site-utilities-for-elementor' ),
		);
		$rows         = array();
		foreach ( (array) ARNSMESU_Setup_Wizard_Profiles::required_plugins( $type, $variant ) as $slug => $label ) {
			$status = ARNSMESU_Setup_Wizard_Plugins::status( $slug );
			$rows[] = array(
				'slug'   => (string) $slug,
				'label'  => (string) $label,
				'desc'   => isset( $descriptions[ $slug ] ) ? $descriptions[ $slug ] : __( 'Free, from WordPress.org.', 'arn-smart-site-utilities-for-elementor' ),
				'status' => $status,
				'can'    => current_user_can( 'missing' === $status ? 'install_plugins' : 'activate_plugins' ),
			);
		}

		return $rows;
	}

	/**
	 * Whether every plugin the site type and variant need is active.
	 *
	 * @param string $type    Site type.
	 * @param string $variant Variant.
	 * @return bool
	 */
	private static function plugins_ready( $type, $variant ) {
		foreach ( array_keys( (array) ARNSMESU_Setup_Wizard_Profiles::required_plugins( $type, $variant ) ) as $slug ) {
			if ( 'active' !== ARNSMESU_Setup_Wizard_Plugins::status( $slug ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The features of the chosen profile by group (shop, site), each with whether
	 * it is on: the saved answer, otherwise the profile's default.
	 *
	 * @param array $state Stored state.
	 * @return array
	 */
	private static function feature_groups( array $state ) {
		$groups = array(
			'shop' => array(),
			'site' => array(),
		);
		foreach ( ARNSMESU_Setup_Wizard_Profiles::features( (string) $state['type'], (string) $state['level'], (string) $state['variant'] ) as $id => $feature ) {
			$missing = array();
			foreach ( (array) $feature['requires'] as $slug ) {
				if ( 'active' !== ARNSMESU_Setup_Wizard_Plugins::status( $slug ) ) {
					$missing[] = $slug;
				}
			}
			$groups[ $feature['group'] ][ $id ] = array(
				'label'   => (string) $feature['label'],
				'desc'    => (string) $feature['desc'],
				'kind'    => (string) $feature['kind'],
				'on'      => array_key_exists( $id, $state['features'] ) ? ! empty( $state['features'][ $id ] ) : ! empty( $feature['on'] ),
				'missing' => $missing,
			);
		}

		return array_filter( $groups );
	}

	/**
	 * The chosen colors and fonts and the header and footer box as the state keeps
	 * them; before the Look step is answered, the own colors and font pair of the
	 * site type's demo (ARNSMESU_Setup_Wizard_Profiles::demo_look()), the colors of a
	 * Design System that is on already over the demo's (the owner's own), and the box
	 * as hf_default() starts it.
	 *
	 * @param array $state Stored state.
	 * @return array
	 */
	private static function look_choice( array $state ) {
		$choice = (array) $state['look'];
		if ( ! in_array( 'look', (array) $state['done'], true ) ) {
			$demo = ARNSMESU_Setup_Wizard_Profiles::demo_look( (string) $state['type'], (string) $state['variant'] );
			if ( $demo ) {
				$choice['palette'] = 'demo';
				if ( '' !== $demo['fonts'] ) {
					$choice['fonts'] = $demo['fonts'];
				}
			}
			$current = ARNSMESU_Setup_Wizard_Profiles::current_colors();
			if ( $current ) {
				$choice['palette'] = $current['id'];
			}
			$choice['hf'] = ARNSMESU_Setup_Wizard_Profiles::hf_default() ? 1 : 0;
		}

		return $choice;
	}

	/**
	 * The company fields: the saved answer, otherwise Company Data. The e-mail
	 * field never starts with the administrator's address (an older default of
	 * the company e-mail): the administrator's address is not published. The site
	 * title, tagline and site icon start as WordPress has them (not its default
	 * tagline).
	 *
	 * @param array $state Stored state.
	 * @return array<string,string>
	 */
	private static function company_values( array $state ) {
		if ( in_array( 'company', (array) $state['done'], true ) ) {
			return array_map( 'strval', (array) $state['company'] );
		}
		self::engine( array( 'apply' ) );
		$settings = ARNSMESU_Admin::get_settings();
		$tagline  = (string) get_option( 'blogdescription' );
		$values   = array(
			'site_title' => (string) get_option( 'blogname' ),
			'tagline'    => ARNSMESU_Setup_Wizard_Profiles::is_default_tagline( $tagline ) ? '' : $tagline,
			'site_icon'  => get_option( 'site_icon' ) ? (string) absint( get_option( 'site_icon' ) ) : '',
		);
		foreach ( ARNSMESU_Setup_Wizard_Apply::COMPANY_KEYS as $field => $setting ) {
			$values[ $field ] = isset( $settings[ $setting ] ) ? trim( (string) $settings[ $setting ] ) : '';
		}
		if ( ARNSMESU_Setup_Wizard_Profiles::is_admin_email( $values['email'] ) ) {
			$values['email'] = '';
		}

		return $values;
	}

	/**
	 * Lines of the Apply summary: what the engine's steps (Apply::steps()) turn on.
	 *
	 * @param array $state Stored state.
	 * @param array $steps ARNSMESU_Setup_Wizard_Apply::steps() of the state.
	 * @return string[]
	 */
	private static function apply_summary( array $state, array $steps ) {
		$lines    = array();
		$features = ARNSMESU_Setup_Wizard_Profiles::features( $state['type'], $state['level'], $state['variant'] );
		$modes    = ARNSMESU_Setup_Wizard_Profiles::store_modes();
		$names    = array();
		foreach ( ARNSMESU_Setup_Wizard_Store::features_on( $state ) as $id ) {
			if ( 'choice' === $features[ $id ]['kind'] ) {
				/* translators: %s: what the store sells, for example "Physical products". */
				$names[] = sprintf( __( 'store type: %s', 'arn-smart-site-utilities-for-elementor' ), $modes[ $state['store_mode'] ] );
			} else {
				$names[] = $features[ $id ]['label'];
			}
		}
		if ( $names ) {
			$lines[] = sprintf(
				/* translators: 1: number of features, 2: their names. */
				_n( '%1$d feature: %2$s', '%1$d features: %2$s', count( $names ), 'arn-smart-site-utilities-for-elementor' ),
				count( $names ),
				wp_sprintf_l( '%l', $names )
			);
		}
		if ( isset( $steps['design'] ) ) {
			$offer   = ARNSMESU_Setup_Wizard_Profiles::look( $state['type'], $state['variant'] );
			$lines[] = sprintf(
				/* translators: 1: color palette, 2: font pair. */
				__( 'Design System: %1$s, %2$s', 'arn-smart-site-utilities-for-elementor' ),
				self::item_label( $offer, 'palettes', $state['look']['palette'] ),
				self::item_label( $offer, 'fonts', $state['look']['fonts'] )
			);
		}
		if ( isset( $steps['hf'] ) ) {
			$layouts = ARNSMESU_Setup_Wizard_Profiles::site_wide_layouts();
			if ( $layouts['header'] || $layouts['footer'] ) {
				$lines[] = __( 'A simple header and footer; they show instead of your current site-wide layout', 'arn-smart-site-utilities-for-elementor' );
			} else {
				$lines[] = __( 'A simple header and footer', 'arn-smart-site-utilities-for-elementor' );
			}
		}
		if ( isset( $steps['theme'] ) ) {
			/* translators: %s: site type, for example "Online Store". */
			$lines[] = sprintf( __( 'Vendix theme site type: %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Setup_Wizard_Profiles::theme_type_label( $state['type'], $state['variant'] ) );
		}

		return $lines;
	}

	/**
	 * Label of one look option.
	 *
	 * @param array  $look ARNSMESU_Setup_Wizard_Profiles::look().
	 * @param string $list palettes or fonts.
	 * @param string $id   Option ID.
	 * @return string
	 */
	private static function item_label( array $look, $list, $id ) {
		foreach ( $look[ $list ] as $item ) {
			if ( $id === $item['id'] ) {
				return (string) $item['label'];
			}
		}

		return (string) $id;
	}

	/**
	 * The numbers of the last setup (Apply::undo_summary()), or an empty array.
	 *
	 * @return array
	 */
	private static function undo_numbers() {
		self::engine( array( 'apply' ) );
		$summary = ARNSMESU_Setup_Wizard_Apply::undo_summary();

		return is_array( $summary ) ? $summary : array();
	}

	/**
	 * What the undo window and the undo screen say: the intro, the parts Undo setup can still
	 * undo (part => title and lines: what comes back, what goes to the Trash or is deleted,
	 * what stays because the site owner changed it), whether the parts can be chosen (a
	 * finished apply with both parts left; an apply that stopped half way goes back whole)
	 * and the closing line.
	 *
	 * @param array $numbers undo_numbers().
	 * @return array{intro:string,parts:array<string,array{title:string,lines:string[]}>,choose:bool,outro:string}|array Empty without a setup to undo.
	 */
	private static function undo_lines( array $numbers ) {
		if ( ! $numbers ) {
			return array();
		}
		$created = (int) $numbers['created'];
		if ( $created ) {
			$intro = sprintf(
				/* translators: 1: date, 2: time. */
				__( 'This brings your site back to how it was before the setup on %1$s, %2$s.', 'arn-smart-site-utilities-for-elementor' ),
				wp_date( get_option( 'date_format' ), $created ),
				wp_date( get_option( 'time_format' ), $created )
			);
		} else {
			$intro = __( 'This brings your site back to how it was before the setup.', 'arn-smart-site-utilities-for-elementor' );
		}
		$choose = ! empty( $numbers['finished'] ) && count( $numbers['left'] ) > 1;

		$settings = array( __( 'Site Utilities settings and company details are restored. Changes you made after the setup are lost.', 'arn-smart-site-utilities-for-elementor' ) );
		if ( ! empty( $numbers['identity'] ) ) {
			$settings[] = __( 'The site title, tagline and site icon are restored.', 'arn-smart-site-utilities-for-elementor' );
		}
		// Only when the setup changed it.
		if ( $numbers['theme'] ) {
			$settings[] = __( 'The theme site type is restored.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $choose ) {
			$settings[] = __( 'When the content stays, a feature it needs may be off until you turn it on again.', 'arn-smart-site-utilities-for-elementor' );
		}

		$content = array();
		// Only when the setup changed one of them.
		if ( $numbers['front'] || $numbers['locations'] ) {
			$content[] = __( 'The front page and menu locations are restored.', 'arn-smart-site-utilities-for-elementor' );
		}
		// What the setup made, by kind (pages, header & footer layouts, images, …) and what Undo does with it;
		// what the site owner changed since stays and is counted on its own, and so do the made posts Undo would
		// delete for good but keeps (sales, donations, enrollments since).
		$kinds  = ARNSMESU_Setup_Wizard_Apply::backup_kinds();
		$edited = (int) $numbers['edited_menus'];
		$menus  = (int) $numbers['menus'] - (int) $numbers['edited_menus'];
		$kept   = 0;
		foreach ( $numbers['kinds'] as $kind => $count ) {
			$changed = isset( $numbers['edited'][ $kind ] ) ? (int) $numbers['edited'][ $kind ] : 0;
			$records = isset( $numbers['kept'][ $kind ] ) ? (int) $numbers['kept'][ $kind ] : 0;
			$edited += $changed;
			$kept   += $records;
			if ( $count - $changed - $records > 0 ) {
				$content[] = self::undo_kind_line( $kinds, $kind, $count - $changed - $records );
			}
			// The menu lists the pages: its line comes right after theirs.
			if ( 'pages' === $kind && $menus > 0 ) {
				$content[] = sprintf(
					/* translators: %d: number of menus. */
					_n( '%d menu made by the setup is deleted.', '%d menus made by the setup are deleted.', $menus, 'arn-smart-site-utilities-for-elementor' ),
					$menus
				);
			}
		}
		if ( $edited ) {
			$content[] = sprintf(
				/* translators: %d: number of pages, records, layouts, images and menus. */
				_n( '%d item you changed after the setup stays, with the images it uses.', '%d items you changed after the setup stay, with the images they use.', $edited, 'arn-smart-site-utilities-for-elementor' ),
				$edited
			);
		}
		if ( $kept ) {
			$content[] = sprintf(
				/* translators: %d: number of sample items kept. */
				_n( '%d sample item stays because it has sales, donations or enrollments.', '%d sample items stay because they have sales, donations or enrollments.', $kept, 'arn-smart-site-utilities-for-elementor' ),
				$kept
			);
		}
		if ( ! $content ) {
			$content[] = __( 'The setup made no pages, layouts or menus to remove.', 'arn-smart-site-utilities-for-elementor' );
		}

		$parts = array(
			'settings' => array(
				'title' => __( 'Settings and design', 'arn-smart-site-utilities-for-elementor' ),
				'lines' => $settings,
			),
			'content'  => array(
				'title' => __( 'Content the setup made', 'arn-smart-site-utilities-for-elementor' ),
				'lines' => $content,
			),
		);

		return array(
			'intro'  => $intro,
			'parts'  => array_intersect_key( $parts, array_flip( $numbers['left'] ) ),
			'choose' => $choose,
			'outro'  => __( 'Plugins stay installed. Your posts, products and orders are not touched.', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The Undo line of one kind of made posts: the kind's own sentence, otherwise
	 * a general one by its policy (Trash or deleted).
	 *
	 * @param array  $kinds ARNSMESU_Setup_Wizard_Apply::backup_kinds().
	 * @param string $kind  Kind.
	 * @param int    $count How many the setup made.
	 * @return string
	 */
	private static function undo_kind_line( array $kinds, $kind, $count ) {
		if ( ! empty( $kinds[ $kind ]['undo'] ) ) {
			$sentence = $kinds[ $kind ]['undo'];
		} elseif ( isset( $kinds[ $kind ] ) && 'delete' === $kinds[ $kind ]['policy'] ) {
			/* translators: %d: number of items. */
			$sentence = _n_noop( '%d item made by the setup is deleted.', '%d items made by the setup are deleted.', 'arn-smart-site-utilities-for-elementor' );
		} else {
			/* translators: %d: number of items. */
			$sentence = _n_noop( '%d item made by the setup goes to the Trash.', '%d items made by the setup go to the Trash.', 'arn-smart-site-utilities-for-elementor' );
		}
		return sprintf( translate_nooped_plural( $sentence, $count, 'arn-smart-site-utilities-for-elementor' ), $count );
	}

	/**
	 * Rows of the done screen.
	 *
	 * @param array $numbers undo_numbers().
	 * @return array[] Each [label, status].
	 */
	private static function done_rows( array $numbers ) {
		$rows = array();
		// Undo setup may have put the settings back on their own (the content stays).
		if ( ! isset( $numbers['left'] ) || in_array( 'settings', $numbers['left'], true ) ) {
			$rows[] = array( __( 'Settings and features', 'arn-smart-site-utilities-for-elementor' ), __( '✓ Applied', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! empty( $numbers['hf'] ) ) {
			$rows[] = array( __( 'Header & footer', 'arn-smart-site-utilities-for-elementor' ), __( '✓ Applied', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! empty( $numbers['pages'] ) ) {
			if ( ! empty( $numbers['menus'] ) ) {
				/* translators: %d: number of pages. */
				$label = sprintf( _n( '%d page and Main menu', '%d pages and Main menu', $numbers['pages'], 'arn-smart-site-utilities-for-elementor' ), $numbers['pages'] );
			} else {
				/* translators: %d: number of pages. */
				$label = sprintf( _n( '%d page', '%d pages', $numbers['pages'], 'arn-smart-site-utilities-for-elementor' ), $numbers['pages'] );
			}
			$rows[] = array( $label, __( '✓ Created', 'arn-smart-site-utilities-for-elementor' ) );
		}
		// The other kinds the setup made (images, …), each with its own row text.
		$counts = isset( $numbers['kinds'] ) ? $numbers['kinds'] : array();
		$kinds  = $counts ? ARNSMESU_Setup_Wizard_Apply::backup_kinds() : array();
		foreach ( $counts as $kind => $count ) {
			if ( ! $count || in_array( $kind, array( 'pages', 'hf' ), true ) || empty( $kinds[ $kind ]['done'] ) ) {
				continue;
			}
			$rows[] = array(
				sprintf( translate_nooped_plural( $kinds[ $kind ]['done'], $count, 'arn-smart-site-utilities-for-elementor' ), $count ),
				__( '✓ Created', 'arn-smart-site-utilities-for-elementor' ),
			);
		}

		return $rows;
	}

	/**
	 * The note of the done screen on a site with WPML or Polylang (VDX-D-03, mock-up
	 * decision A): the setup made its pages, the Main menu and the header and footer
	 * in the default language; a line for each says where the plugin translates it,
	 * with a link to that screen when the user can open it. Null without a plugin,
	 * with one language, or when the setup made none of them.
	 *
	 * @param array $numbers undo_numbers().
	 * @return array|null title, text and lines (each [text, link label, address; '' without a link]).
	 */
	private static function translate_note( array $numbers ) {
		if ( ! class_exists( 'ARNSMESU_Multilingual' ) ) {
			return null;
		}
		$plugin    = ARNSMESU_Multilingual::plugin();
		$languages = ARNSMESU_Multilingual::languages();
		// The demo of a site type makes its pages as its own kind (demo_pages, includes/setup-demo/wizard-steps.php).
		$pages     = ! empty( $numbers['pages'] ) || ! empty( $numbers['kinds']['demo_pages'] );
		$menu      = $pages && ! empty( $numbers['menus'] );
		$hf        = ! empty( $numbers['hf'] );
		if ( '' === $plugin || count( $languages ) < 2 || ( ! $pages && ! $hf ) ) {
			return null;
		}
		$wpml    = 'wpml' === $plugin;
		$name    = self::default_language_name( $plugin );
		$context = ARNSMESU_Multilingual::CONTEXT;

		// Whole sentences for each set of what was made: pages (p), the Main menu (m), the header and footer (h).
		$made = array(
			/* translators: %s: name of the default language. */
			'pmh' => __( 'The pages, the Main menu and the header and footer were made in %s, the default language.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %s: name of the default language. */
			'pm'  => __( 'The pages and the Main menu were made in %s, the default language.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %s: name of the default language. */
			'ph'  => __( 'The pages and the header and footer were made in %s, the default language.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %s: name of the default language. */
			'p'   => __( 'The pages were made in %s, the default language.', 'arn-smart-site-utilities-for-elementor' ),
			/* translators: %s: name of the default language. */
			'h'   => __( 'The header and footer were made in %s, the default language.', 'arn-smart-site-utilities-for-elementor' ),
		);
		$key  = ( $pages ? 'p' : '' ) . ( $menu ? 'm' : '' ) . ( $hf ? 'h' : '' );
		$text = sprintf( $made[ $key ], $name );
		/* translators: %s: name of the default language. */
		$text .= ' ' . sprintf( __( 'Visitors of the other languages see them in %s until you translate them.', 'arn-smart-site-utilities-for-elementor' ), $name );

		$lines = array();
		if ( $pages ) {
			$lines[] = $wpml
				? self::translate_line( __( 'Translate the pages: in Translation Management, or with the + in a language column of the page list.', 'arn-smart-site-utilities-for-elementor' ), __( 'WPML → Translation Management', 'arn-smart-site-utilities-for-elementor' ), 'admin.php?page=tm/menu/main.php', 'wpml_manage_translation_management' )
				: self::translate_line( __( 'Translate the pages: in the page list, the + in a language column.', 'arn-smart-site-utilities-for-elementor' ), __( 'Pages', 'arn-smart-site-utilities-for-elementor' ), 'edit.php?post_type=page', 'edit_pages' );
		}
		if ( $menu ) {
			$lines[] = $wpml
				? self::translate_line( __( 'Translate the Main menu: sync it to the other languages.', 'arn-smart-site-utilities-for-elementor' ), __( 'WPML → WP Menus Sync', 'arn-smart-site-utilities-for-elementor' ), 'admin.php?page=sitepress-multilingual-cms/menu/menu-sync/menus-sync.php', 'wpml_manage_wp_menus_sync' )
				: self::translate_line( __( 'Give the Header menu location a menu in each language.', 'arn-smart-site-utilities-for-elementor' ), __( 'Menus → Manage Locations', 'arn-smart-site-utilities-for-elementor' ), 'nav-menus.php?action=locations', 'edit_theme_options' );
		}
		if ( $hf && $wpml ) {
			// The screen comes with WPML String Translation only.
			$lines[] = self::translate_line(
				/* translators: %s: string domain of the texts ("Vendix"). */
				sprintf( __( 'Translate the texts of the header and footer (domain "%s").', 'arn-smart-site-utilities-for-elementor' ), $context ),
				__( 'WPML → String Translation', 'arn-smart-site-utilities-for-elementor' ),
				defined( 'WPML_ST_VERSION' ) ? 'admin.php?page=wpml-string-translation/menu/string-translation.php&context=' . rawurlencode( $context ) : '',
				'wpml_manage_string_translation'
			);
		} elseif ( $hf ) {
			$lines[] = self::translate_line(
				/* translators: %s: string group of the texts ("Vendix"). */
				sprintf( __( 'Translate the texts of the header and footer (group "%s").', 'arn-smart-site-utilities-for-elementor' ), $context ),
				__( 'Languages → Translations', 'arn-smart-site-utilities-for-elementor' ),
				'admin.php?page=mlang_strings&group=' . rawurlencode( $context ),
				'manage_options'
			);
		}

		return array(
			/* translators: 1: number of languages, 2: name of the multilingual plugin (WPML, Polylang). */
			'title' => sprintf( _n( 'Your site has %1$d language (%2$s).', 'Your site has %1$d languages (%2$s).', count( $languages ), 'arn-smart-site-utilities-for-elementor' ), count( $languages ), $wpml ? 'WPML' : 'Polylang' ),
			'text'  => $text,
			'lines' => $lines,
		);
	}

	/**
	 * A line of the translation note: its link only when the screen exists and the user can open it.
	 *
	 * @param string $text       What to do.
	 * @param string $label      Name of the screen.
	 * @param string $page       Address of the screen under wp-admin; '' when it does not exist.
	 * @param string $capability Capability of the screen.
	 * @return string[] [text, link label, address; '' without a link].
	 */
	private static function translate_line( $text, $label, $page, $capability ) {
		return array( $text, $label, '' !== $page && current_user_can( $capability ) ? admin_url( $page ) : '' );
	}

	/**
	 * The name of the site's default language as the plugin shows it (Polylang: the name
	 * of the language; WPML: in the administrator's language), its code without one.
	 *
	 * @param string $plugin wpml or polylang.
	 * @return string
	 */
	private static function default_language_name( $plugin ) {
		$code = ARNSMESU_Multilingual::default_language();
		$name = '';
		if ( 'polylang' === $plugin && function_exists( 'pll_default_language' ) ) {
			$name = (string) pll_default_language( 'name' );
		} elseif ( 'wpml' === $plugin ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			$list = (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			$info = isset( $list[ $code ] ) ? (array) $list[ $code ] : array();
			$name = ! empty( $info['translated_name'] ) ? (string) $info['translated_name'] : ( isset( $info['native_name'] ) ? (string) $info['native_name'] : '' );
		}
		return '' !== $name ? $name : strtoupper( $code );
	}

	/**
	 * What the last apply could not do (Apply::run() notes), by step: the step's
	 * name in the progress list and its notes.
	 *
	 * @param array $state Stored state.
	 * @return array[] Each [label, notes].
	 */
	private static function result_notes( array $state ) {
		self::engine( array( 'apply' ) );
		$result = (array) $state['result'];
		$names  = ARNSMESU_Setup_Wizard_Apply::steps( $state );
		$notes  = array();
		foreach ( isset( $result['notes'] ) ? (array) $result['notes'] : array() as $step => $list ) {
			$list = array_filter( array_map( 'strval', (array) $list ) );
			if ( ! $list ) {
				continue;
			}
			if ( isset( $names[ $step ] ) ) {
				$label = $names[ $step ];
			} else {
				$label = isset( $result['labels'][ $step ] ) ? (string) $result['labels'][ $step ] : (string) $step;
			}
			$notes[] = array( $label, $list );
		}

		return $notes;
	}

	/**
	 * The "Next steps" cards of the done screen.
	 *
	 * @param string $type Site type.
	 * @return array[] Each [title, text, button, url].
	 */
	private static function next_cards( $type ) {
		$cards      = array();
		$definition = ARNSMESU_Setup_Wizard_Types::get( $type );
		if ( $definition && $definition['shop'] && post_type_exists( 'product' ) ) {
			$counts  = wp_count_posts( 'product' );
			$cards[] = array(
				__( 'Add products', 'arn-smart-site-utilities-for-elementor' ),
				empty( $counts->publish ) ? __( 'Your shop is empty.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Add or edit what you sell.', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Products → Add New', 'arn-smart-site-utilities-for-elementor' ),
				admin_url( 'post-new.php?post_type=product' ),
			);
		} else {
			$cards[] = array(
				__( 'Write a post', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Your first article or news story.', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Posts → Add New', 'arn-smart-site-utilities-for-elementor' ),
				admin_url( 'post-new.php' ),
			);
		}
		$home = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		if ( $home && current_user_can( 'edit_post', $home ) ) {
			$cards[] = array(
				__( 'Edit the home page', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Opens in Elementor.', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Edit with Elementor', 'arn-smart-site-utilities-for-elementor' ),
				add_query_arg(
					array(
						'post'   => $home,
						'action' => 'elementor',
					),
					admin_url( 'post.php' )
				),
			);
		} else {
			$cards[] = array(
				__( 'Edit your pages', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Open a page in Elementor.', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Pages', 'arn-smart-site-utilities-for-elementor' ),
				admin_url( 'edit.php?post_type=page' ),
			);
		}
		$cards[] = array(
			__( 'Review your settings', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Every feature in one place.', 'arn-smart-site-utilities-for-elementor' ),
			__( 'ARN Utilities', 'arn-smart-site-utilities-for-elementor' ),
			admin_url( 'admin.php?page=' . self::PARENT ),
		);

		return $cards;
	}

	/* Requests ------------------------------------------------------------------------ */

	/**
	 * Stop a request that is not a POST, lacks the nonce of its own action or the
	 * capability. While ARN Smart Vendix is active nothing here changes the site:
	 * the request goes back to this screen, which points to its setup.
	 *
	 * @param string $action     Nonce action: the request's own action name.
	 * @param string $capability Capability the request needs.
	 * @return void
	 */
	private static function verify( $action, $capability = 'manage_options' ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'POST' !== $method ) {
			self::refuse();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce is read here to be verified.
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			self::refuse();
		}
		if ( ! current_user_can( $capability ) ) {
			self::refuse();
		}
		if ( self::pro_active() ) {
			if ( wp_doing_ajax() ) {
				wp_send_json_error( array( 'message' => __( 'Vendix Pro is active: its own setup takes over.', 'arn-smart-site-utilities-for-elementor' ) ), 409 );
			}
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	/**
	 * Stop a request verify() does not allow: a JSON answer over admin-ajax, an error page otherwise.
	 *
	 * @return void
	 */
	private static function refuse() {
		if ( wp_doing_ajax() ) {
			wp_send_json_error( array( 'message' => __( 'This request is not allowed.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
		wp_die( esc_html__( 'This request is not allowed.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
	}

	/**
	 * Back to a step or screen of the wizard, with a result code and, for a failure,
	 * the reason for that screen.
	 *
	 * @param string $step    Step or screen.
	 * @param string $message Code of message().
	 * @param string $detail  The reason (a WP_Error message), shown once.
	 * @return void
	 */
	private static function go( $step, $message = '', $detail = '' ) {
		if ( '' !== $detail ) {
			set_transient( self::ERROR_TRANSIENT . get_current_user_id(), wp_strip_all_tags( $detail ), 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( self::url( $step, '' !== $message ? array( 'arnsmesu_setup_msg' => $message ) : array() ) );
		exit;
	}

	/**
	 * The posted fields of a step, unslashed; Store::save_step() cleans them.
	 *
	 * @return array
	 */
	private static function posted_fields() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() checked the nonce; ARNSMESU_Setup_Wizard_Store::save_step() sanitizes every field.
		return isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array();
	}

	/**
	 * A step form (admin-post.php, action arnsmesu_setup_step): save the answers and
	 * go to the next step. The Plugins step goes on only when the plugins the site
	 * type needs are active.
	 *
	 * @return void
	 */
	public static function handle_step() {
		self::verify( 'arnsmesu_setup_step' );
		self::engine();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() checked the nonce.
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$go   = isset( $_POST['go'] ) ? sanitize_key( wp_unslash( $_POST['go'] ) ) : 'next';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! in_array( $step, ARNSMESU_Setup_Wizard_Store::STEPS, true ) || 'apply' === $step ) {
			wp_die( esc_html__( 'Unknown setup step.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 400 ) );
		}
		$raw = self::posted_fields();
		switch ( $step ) {
			case 'type':
				// One choice of type and level: "store:simple". A Vendix Pro level is not on the list. Each type
				// card has its own sub-option group (variant[type]).
				$profile  = isset( $raw['profile'] ) && is_string( $raw['profile'] ) ? explode( ':', $raw['profile'], 2 ) : array();
				$type     = isset( $profile[0] ) ? $profile[0] : '';
				$variants = isset( $raw['variant'] ) && is_array( $raw['variant'] ) ? $raw['variant'] : array();
				$raw      = array(
					'type'    => $type,
					'variant' => isset( $variants[ $type ] ) && is_string( $variants[ $type ] ) ? $variants[ $type ] : '',
					'level'   => isset( $profile[1] ) ? $profile[1] : '',
				);
				break;
			case 'plugins':
				$state = ARNSMESU_Setup_Wizard_Store::state();
				if ( ! self::plugins_ready( $state['type'], $state['variant'] ) ) {
					self::go( 'plugins', 'plugins' );
				}
				$raw = array();
				break;
			case 'look':
				$raw = array( 'look' => isset( $raw['look'] ) ? (array) $raw['look'] : array() );
				if ( 'skip' === $go ) {
					$raw['look']['skip'] = 1;
				}
				break;
			case 'welcome':
				$raw = array();
				break;
		}
		ARNSMESU_Setup_Wizard_Store::save_step( $step, $raw );
		self::go( self::next( $step ) );
	}

	/**
	 * Install and activate, or activate, a plugin the chosen site type needs
	 * (admin-ajax or admin-post.php, action arnsmesu_setup_plugin).
	 *
	 * @return void
	 */
	public static function handle_plugin() {
		self::verify( 'arnsmesu_setup_plugin', 'activate_plugins' );
		self::engine();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checked the nonce.
		$slug     = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$state    = ARNSMESU_Setup_Wizard_Store::state();
		$required = (array) ARNSMESU_Setup_Wizard_Profiles::required_plugins( $state['type'], $state['variant'] );
		$ajax     = wp_doing_ajax();
		if ( ! isset( $required[ $slug ] ) ) {
			if ( $ajax ) {
				wp_send_json_error( array( 'message' => __( 'This plugin is not part of the setup.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
			}
			self::go( 'plugins', 'plugin_failed', __( 'This plugin is not part of the setup.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'missing' === ARNSMESU_Setup_Wizard_Plugins::status( $slug ) && ! current_user_can( 'install_plugins' ) ) {
			if ( $ajax ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to install plugins.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
			}
			wp_die( esc_html__( 'You are not allowed to install plugins.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		$result = ARNSMESU_Setup_Wizard_Plugins::install_activate( $slug );
		if ( $ajax ) {
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 500 );
			}
			wp_send_json_success(
				array(
					'status' => ARNSMESU_Setup_Wizard_Plugins::status( $slug ),
					'ready'  => self::plugins_ready( $state['type'], $state['variant'] ),
				)
			);
		}
		if ( is_wp_error( $result ) ) {
			self::go( 'plugins', 'plugin_failed', $result->get_error_message() );
		}
		self::go( 'plugins' );
	}

	/**
	 * Apply (admin-ajax or admin-post.php, action arnsmesu_setup_apply). Without
	 * "run" the choices of the Apply screen are saved first; over admin-ajax the
	 * answer lists the steps and the script then sends one request per step
	 * ("run" = step). Without JavaScript the steps run here one after another.
	 *
	 * @return void
	 */
	public static function handle_apply() {
		self::verify( 'arnsmesu_setup_apply' );
		self::engine( array( 'store', 'profiles', 'plugins', 'apply', 'pages' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checked the nonce.
		$run  = isset( $_POST['run'] ) ? sanitize_key( wp_unslash( $_POST['run'] ) ) : '';
		$ajax = wp_doing_ajax();
		// The memory of WordPress's own wp-admin screens for every Apply request (a large demo, PZ-TF-02).
		wp_raise_memory_limit( 'admin' );
		if ( '' === $run ) {
			$raw    = self::posted_fields();
			$fields = array(
				'sample_pages' => empty( $raw['sample_pages'] ) ? 0 : 1,
			);
			// The demo boxes come only for a site type with a demo; without them every part stays chosen.
			if ( isset( $raw['demo_scope'] ) && is_array( $raw['demo_scope'] ) ) {
				$fields['demo_scope'] = $raw['demo_scope'];
			}
			$state = ARNSMESU_Setup_Wizard_Store::save_step( 'apply', $fields );
			if ( ! ARNSMESU_Setup_Wizard_Apply::steps( $state ) ) {
				if ( $ajax ) {
					wp_send_json_error( array( 'message' => __( 'Choose what you are building first.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
				}
				self::go( 'type', 'no_type' );
			}
			if ( $ajax ) {
				$steps = array();
				foreach ( ARNSMESU_Setup_Wizard_Apply::steps( $state ) as $id => $label ) {
					$steps[] = array(
						'id'    => $id,
						'label' => $label,
					);
				}
				wp_send_json_success(
					array(
						'steps' => $steps,
						'done'  => self::url( 'done' ),
					)
				);
			}
		}
		if ( $ajax ) {
			$state = ARNSMESU_Setup_Wizard_Store::state();
			if ( ! array_key_exists( $run, ARNSMESU_Setup_Wizard_Apply::steps( $state ) ) ) {
				wp_send_json_error( array( 'message' => __( 'Unknown setup step.', 'arn-smart-site-utilities-for-elementor' ) ), 400 );
			}
			$result = ARNSMESU_Setup_Wizard_Apply::run( $run, $state );
			if ( is_wp_error( $result ) ) {
				// "retry": the step stopped for its time or resources, not for a choice; the script runs it again by itself.
				wp_send_json_error(
					array(
						'message' => $result->get_error_message(),
						'code'    => (string) $result->get_error_code(),
						'retry'   => in_array( $result->get_error_code(), self::RETRY_CODES, true ),
						'undo'    => self::can_undo(),
					),
					500
				);
			}
			wp_send_json_success( array( 'notes' => array_values( array_map( 'strval', (array) $result['notes'] ) ) ) );
		}
		foreach ( array_keys( ARNSMESU_Setup_Wizard_Apply::steps( ARNSMESU_Setup_Wizard_Store::state() ) ) as $id ) {
			$state = ARNSMESU_Setup_Wizard_Store::state();
			if ( ! empty( $state['progress'][ $id ] ) ) {
				continue;
			}
			$result = ARNSMESU_Setup_Wizard_Apply::run( $id, $state );
			if ( is_wp_error( $result ) ) {
				self::go( 'apply', 'apply_failed', $result->get_error_message() );
			}
		}
		self::go( 'done' );
	}

	/**
	 * Undo the last setup (admin-post.php, action arnsmesu_setup_undo): the parts ticked in
	 * the undo window (UNDO_FIELD; a form that offers no choice undoes every part left). The
	 * message names what stayed because the site owner changed it; after one part the wizard
	 * opens where it was, Undo setup offering the other part.
	 *
	 * @return void
	 */
	public static function handle_undo() {
		self::verify( 'arnsmesu_setup_undo' );
		self::engine( array( 'store', 'profiles', 'apply', 'pages' ) );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() checked the nonce.
		$chosen = isset( $_POST[ self::UNDO_FIELD . '_choice' ] );
		$posted = isset( $_POST[ self::UNDO_FIELD ] ) && is_array( $_POST[ self::UNDO_FIELD ] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST[ self::UNDO_FIELD ] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$parts  = $chosen ? array_values( array_intersect( ARNSMESU_Setup_Wizard_Apply::PARTS, $posted ) ) : ARNSMESU_Setup_Wizard_Apply::PARTS;
		$result = ARNSMESU_Setup_Wizard_Apply::undo( $parts );
		if ( is_wp_error( $result ) ) {
			self::go( 'arnsmesu_setup_undo_parts' === $result->get_error_code() ? 'undo' : 'done', 'undo_failed', $result->get_error_message() );
		}
		$notes = implode( ' ', $result['notes'] );
		if ( null !== ARNSMESU_Setup_Wizard_Store::backup() ) {
			self::go( '', in_array( 'settings', $result['undone'], true ) ? 'undone_settings' : 'undone_content', $notes );
		}
		self::go( 'welcome', 'undone', $notes );
	}

	/**
	 * Start the wizard again (admin-post.php, action arnsmesu_setup_restart); the backup
	 * of the last setup stays until the next Apply.
	 *
	 * @return void
	 */
	public static function handle_restart() {
		self::verify( 'arnsmesu_setup_restart' );
		self::engine();
		ARNSMESU_Setup_Wizard_Store::reset();
		// The state of the new run is kept at once: it marks that the plugin was activated before (flag_redirect()).
		ARNSMESU_Setup_Wizard_Store::update( array() );
		self::go( 'welcome', 'restarted' );
	}

	/**
	 * Close the reminder for this user (admin-post.php, action arnsmesu_setup_dismiss).
	 *
	 * @return void
	 */
	public static function handle_dismiss() {
		self::verify( 'arnsmesu_setup_dismiss' );
		self::engine( array( 'store' ) );
		// Per site (a user option): on a network, the reminder of each site is closed on its own.
		update_user_option( get_current_user_id(), ARNSMESU_Setup_Wizard_Store::NOTICE_META, 1 );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/* Entry points --------------------------------------------------------------------- */

	/**
	 * On the first activation (the plugin's activation hook): remember who activated
	 * it, so that user's next Plugins screen opens the wizard once. Only the first:
	 * the wizard's state does not exist yet, and writing it now marks every later
	 * activation, the setup finished or not. Not for an activation from the network
	 * admin or a bulk activation, WP-CLI, a user without manage_options, a user who
	 * closed the reminder, or while ARN Smart Vendix is active.
	 *
	 * @return void
	 */
	public static function flag_redirect() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only: whether WordPress activates several plugins at once.
		$actions = array(
			isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '',
			isset( $_REQUEST['action2'] ) && is_string( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$user_id = get_current_user_id();
		$bulk    = in_array( 'activate-selected', $actions, true );
		$cli     = defined( 'WP_CLI' ) && WP_CLI;
		if ( self::pro_active() || is_network_admin() || $bulk || $cli ) {
			return;
		}
		if ( ! $user_id || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::engine();
		if ( null !== get_option( ARNSMESU_Setup_Wizard_Store::OPTION, null ) ) {
			return;
		}
		ARNSMESU_Setup_Wizard_Store::update( array() );
		if ( get_user_option( ARNSMESU_Setup_Wizard_Store::NOTICE_META, $user_id ) ) {
			return;
		}
		update_option( ARNSMESU_Setup_Wizard_Store::REDIRECT_OPTION, $user_id, false );
	}

	/**
	 * The Plugins screen WordPress opens after an activation (load-plugins.php) opens
	 * the wizard instead, once, for the user who activated the plugin. Not in the
	 * network admin, for a form request or a Plugins screen request with an action
	 * (it would be lost); WordPress's bulk activation screen, a user who cannot
	 * manage options and an active ARN Smart Vendix drop it.
	 *
	 * @return void
	 */
	public static function maybe_redirect() {
		self::engine( array( 'store' ) );
		$user_id = (int) get_option( ARNSMESU_Setup_Wizard_Store::REDIRECT_OPTION, 0 );
		if ( ! $user_id ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: WordPress's own screen after a bulk activation.
		$bulk    = isset( $_GET['activate-multi'] );
		$dropped = $bulk || self::pro_active() || ! user_can( $user_id, 'manage_options' );
		if ( $dropped ) {
			delete_option( ARNSMESU_Setup_Wizard_Store::REDIRECT_OPTION );
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: a Plugins screen request with an action of its own.
		$own_screen = 'GET' === $method && ! isset( $_GET['action'] ) && get_current_user_id() === $user_id;
		if ( is_network_admin() || ! $own_screen ) {
			return;
		}
		delete_option( ARNSMESU_Setup_Wizard_Store::REDIRECT_OPTION );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * The reminder on the screens of this plugin while the setup is not finished,
	 * closed per user. None while ARN Smart Vendix is active.
	 *
	 * @return void
	 */
	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::$hook === $screen->id || self::pro_active() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( false === strpos( $screen->id, self::PARENT ) ) {
			return;
		}
		self::engine( array( 'store', 'profiles' ) );
		$completed = ! empty( ARNSMESU_Setup_Wizard_Store::state()['completed'] );
		$closed    = (bool) get_user_option( ARNSMESU_Setup_Wizard_Store::NOTICE_META, get_current_user_id() );
		if ( $completed || $closed ) {
			return;
		}
		// "inline": WordPress leaves it where it is printed instead of moving it under the first heading (the product header).
		// The close button sends a form, so the notice stays closed (WordPress's own button would only hide it).
		?>
		<div class="notice notice-info is-dismissible inline arnsmesu-setup-notice">
			<p><?php esc_html_e( 'Set up your site in a few steps: the setup turns on the right features for your kind of site.', 'arn-smart-site-utilities-for-elementor' ); ?> <a href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Start setup', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="arnsmesu_setup_dismiss">
				<?php wp_nonce_field( 'arnsmesu_setup_dismiss', '_wpnonce', true ); ?>
				<button type="submit" class="notice-dismiss"><span class="screen-reader-text"><?php esc_html_e( 'Dismiss this notice.', 'arn-smart-site-utilities-for-elementor' ); ?></span></button>
			</form>
		</div>
		<?php
	}

	/**
	 * The "Guided Setup" row of the dashboard's Site Foundation card: label, whether
	 * the setup was applied, and the wizard's address.
	 *
	 * @return array
	 */
	public static function foundation_item() {
		self::engine( array( 'store', 'profiles' ) );

		return array(
			__( 'Guided Setup', 'arn-smart-site-utilities-for-elementor' ),
			! empty( ARNSMESU_Setup_Wizard_Store::state()['completed'] ),
			self::url(),
		);
	}
}
