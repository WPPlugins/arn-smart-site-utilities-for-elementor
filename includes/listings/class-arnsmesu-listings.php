<?php
/**
 * Listings (VDX-F-072 b): listing types with their own fields, states, expiry and the
 * parts that later packages add (search, submission, reports, jobs).
 *
 * A listing type is a built-in content type of types/<family>.php (classifieds, real
 * estate agency, developer projects, vehicles, services, careers) plus its profile:
 * which field plays which role (price, latitude, gallery …), the visitor filters,
 * submission, expiry, states, report, contact, map, favorites, compare and schema.
 * Post type, taxonomy and field keys are the same as in ARN Smart Vendix's demos, so a
 * site that moves on keeps its listings and their values.
 *
 * Settings: arnsmesu_settings['listings'] (settings-defaults.php), saved from Smart
 * Features → Listings through ARNSMESU_Listings_Admin::sanitize(). A type is on when the
 * module is on and its profile is enabled; its profile is the definition's profile with
 * the saved values over it (profile_of()).
 *
 * Boot: the module is the "listings" site-type module of ARNSMESU_Admin::SITE_MODULES. The
 * plugin loads its classes from class-files.php (ARNSMESU_Admin::autoload_site_module())
 * and ARNSMESU_Plugin::init_conditional_modules() calls boot() on init priority 1.
 * boot() registers the post statuses (always, so expired and removed listings never
 * vanish) and the parts of parts.php:
 *   'always' parts on every request; 'active' parts while the module is on and ARN Smart
 *   Vendix does not run the listings ("listings" on arnsmesu_pro_takes_over); 'admin'
 *   parts like 'active' on wp-admin requests only. A part is a class with a public static
 *   boot(). Then the action arnsmesu/listings/boot fires.
 * A package lists its classes in class-files.php and its booting classes in parts.php
 * (one line each). boot() may be called again in the same request with new settings
 * (the setup wizard turning the module on): the 'active' and 'admin' parts then start
 * once, and the types are registered at once when init has passed.
 * The plugin also asks the module for its Elementor widgets (register_widgets(),
 * widget_count()); the settings tab comes from ARNSMESU_Listings_Admin (tab_label(),
 * sanitize(), views/panel.php) and uninstall reads uninstall-list.php.
 *
 * Hooks of the module (prefix arnsmesu/listings/): boot; state ( $post_id, $new, $old );
 * expired ( $post_id ); renewed ( $post_id ); filters profile ( $profile, $post_type ),
 * mail ( $mail, $context ), manage_url ( $url, $post_id ). Later packages add approved,
 * rejected, submitted, removed, restored, query_args and card_fields with the same names
 * as ARN Smart Vendix's arnmrtvndx/listings/ hooks.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings {

	/**
	 * Built-in type families (types/<family>.php) and their post types, in the order of
	 * the settings panel. The first type of a family is its main type.
	 */
	const FAMILIES = array(
		'classified' => array( 'cl_listing' ),
		'property'   => array( 're_property', 're_agent' ),
		'project'    => array( 're_project', 're_unit', 're_work' ),
		'vehicle'    => array( 'av_vehicle' ),
		'service'    => array( 'sv_service' ),
		'job'        => array( 'jb_job' ),
	);

	/** Roles a field of a type can play (profile "roles": role => field key; make_tax names a taxonomy). */
	const ROLES = array(
		'price',
		'price_period',
		'price_on_request',
		'old_price',
		'lat',
		'lng',
		'address',
		'city',
		'region',
		'postal',
		'show_address',
		'gallery',
		'video',
		'tour',
		'phone',
		'show_phone',
		'email',
		'ref',
		'state',
		'deadline',
		'salary_min',
		'salary_max',
		'salary_unit',
		'workplace',
		'apply_url',
		'apply_method',
		'company',
		'filled',
		'year',
		'mileage',
		'make_tax',
		'model_field',
	);

	/** Ordering meta: 1 featured, 0 normal (written for every listing, so ordering never drops one). */
	const META_RANK = '_arnsmesu_lst_rank';

	/** Ordering meta: UTC timestamp of the first publication (or the last bump). */
	const META_SORT = '_arnsmesu_lst_sort';

	/** Where a listing came from: submit, admin, import:<run id>, demo. */
	const META_SOURCE = '_arnsmesu_lst_source';

	/** E-mail of the visitor without an account who posted the listing. */
	const META_GUEST_EMAIL = '_arnsmesu_lst_guest_email';

	/** Hash (guest_key_hash()) of the manage key mailed to that visitor. */
	const META_GUEST_KEY = '_arnsmesu_lst_guest_key';

	/** Last rejection text shown to the owner. */
	const META_REJECT_REASON = '_arnsmesu_lst_reject_reason';

	/** Request argument of a guest's manage link: <post ID>.<key>. */
	const MANAGE_ARG = 'arnsmesu_manage';

	/** @var bool Whether boot() ran. */
	private static $booted = false;

	/** @var bool Whether the 'active' and 'admin' parts were started. */
	private static $parts_booted = false;

	/** @var array|null Settings of this request (settings()). */
	private static $settings = null;

	/** @var array|null Active types of this request (types()). */
	private static $types = null;

	/** @var array Family definitions read in this request, by family. */
	private static $families = array();

	/* Boot -------------------------------------------------------------------- */

	/**
	 * Starts the module (init priority 1). The statuses and the 'always' parts start on
	 * every request; the other parts only while the module is on.
	 *
	 * @param array $settings The plugin's settings (ARNSMESU_Admin::get_settings()).
	 * @return void
	 */
	public static function boot( array $settings ) {
		$saved          = isset( $settings['listings'] ) && is_array( $settings['listings'] ) ? $settings['listings'] : array();
		self::$settings = self::merge( self::default_settings(), $saved );
		self::$types    = null;

		if ( ! self::$booted ) {
			self::$booted = true;
			ARNSMESU_Listings_Status::register();
			// The event is answered also while the module is off, so an event left behind removes itself.
			add_action( ARNSMESU_Listings_Expiry::CRON, array( 'ARNSMESU_Listings_Expiry', 'run' ) );
			add_action( 'add_option_' . ARNSMESU_Admin::OPTION_KEY, array( __CLASS__, 'settings_saved' ) );
			add_action( 'update_option_' . ARNSMESU_Admin::OPTION_KEY, array( __CLASS__, 'settings_saved' ) );
			// Rewrite rules follow the set of types on the next admin request; never on a visitor's request.
			if ( is_admin() && ( self::enabled() || array() !== $saved ) ) {
				add_action( 'admin_init', array( 'ARNSMESU_Listings_Types', 'maybe_flush' ) );
			}
			self::boot_parts( 'always' );
		}

		if ( self::$parts_booted || ! self::enabled() ) {
			return;
		}
		self::$parts_booted = true;
		self::boot_parts( 'active' );
		if ( is_admin() ) {
			self::boot_parts( 'admin' );
		}

		/**
		 * The listings module runs: packages and other code add their hooks here.
		 */
		do_action( 'arnsmesu/listings/boot' );
	}

	/**
	 * Whether boot() ran in this request.
	 *
	 * @return bool
	 */
	public static function booted() {
		return self::$booted;
	}

	/**
	 * Calls boot() of the parts of parts.php that start in a context.
	 *
	 * @param string $context always, active or admin.
	 * @return void
	 */
	private static function boot_parts( $context ) {
		$parts = require __DIR__ . '/parts.php';
		foreach ( $parts as $class_name => $when ) {
			if ( $context === $when ) {
				$class_name::boot();
			}
		}
	}

	/* Elementor widgets -------------------------------------------------------- */

	/**
	 * Registers the module's Elementor widgets (ARNSMESU_Plugin::register_elementor_widgets(),
	 * after Elementor and the plugin's widget base are loaded). ARNSMESU_Listings_Widgets::register()
	 * registers nothing while the module is off or ARN Smart Vendix runs the listings.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public static function register_widgets( $widgets_manager ) {
		ARNSMESU_Listings_Widgets::register( $widgets_manager );
	}

	/**
	 * The number of widgets register_widgets() registers in this request (the dashboard's
	 * widget count), without loading a widget class.
	 *
	 * @return int
	 */
	public static function widget_count() {
		return self::enabled() ? count( ARNSMESU_Listings_Widgets::WIDGETS ) : 0;
	}

	/* Settings ---------------------------------------------------------------- */

	/**
	 * The default of arnsmesu_settings['listings'].
	 *
	 * @return array
	 */
	public static function default_settings() {
		return require __DIR__ . '/settings-defaults.php';
	}

	/**
	 * Settings of the module: the saved values over the defaults (memoised).
	 *
	 * @return array
	 */
	public static function settings() {
		if ( null === self::$settings ) {
			$all            = ARNSMESU_Admin::get_settings();
			$saved          = isset( $all['listings'] ) && is_array( $all['listings'] ) ? $all['listings'] : array();
			self::$settings = self::merge( self::default_settings(), $saved );
		}
		return self::$settings;
	}

	/**
	 * After the plugin's settings were saved: the next read takes the new values, and
	 * the expiry event is planned when the module is on and a listing has an expiry.
	 *
	 * @return void
	 */
	public static function settings_saved() {
		self::$settings = null;
		self::$types    = null;
		if ( self::enabled() ) {
			ARNSMESU_Listings_Expiry::ensure_schedule();
		}
	}

	/**
	 * Whether the module runs: its switch is on and ARN Smart Vendix does not run the listings.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$settings = self::settings();
		return ! empty( $settings['enabled'] ) && ! ARNSMESU_Pro_Handover::handles( 'listings' );
	}

	/**
	 * Saved values laid over a base: arrays with keys are merged key by key, lists and
	 * single values replace the base value.
	 *
	 * @param array $base Base values.
	 * @param array $over Values that win.
	 * @return array
	 */
	public static function merge( array $base, array $over ) {
		foreach ( $over as $key => $value ) {
			if ( isset( $base[ $key ] ) && is_array( $base[ $key ] ) && is_array( $value ) && self::is_map( $base[ $key ] ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Whether an array has keys of its own (not a list).
	 *
	 * @param array $values Array.
	 * @return bool
	 */
	private static function is_map( array $values ) {
		return array() !== $values && array_values( $values ) !== $values;
	}

	/* Types and profiles ------------------------------------------------------ */

	/**
	 * A family file (types/<family>.php), read once per request:
	 * array(
	 *   'family'      => family key,
	 *   'label'       => name in the settings panel,
	 *   'description' => one sentence for the panel,
	 *   'types'       => post type => array(
	 *     'family'     => family of the profile (classified, property, agent, project, unit, work, vehicle, service, job),
	 *     'post_type'  => array( key, plural, singular, slug, public, archive, icon, menu (parent post type or ''), supports ),
	 *     'taxonomies' => taxonomy keys of the type,
	 *     'groups'     => group id => array( 'title', optional 'show_for_terms' or 'show_for_field' ),
	 *     'fields'     => field key => array( 'label', 'type', 'group', optional 'help', 'required', 'default',
	 *                     'choices', 'unit', 'system', 'related', 'multiple' ),
	 *     'profile'    => profile values over profile_template(),
	 *   ),
	 *   'taxonomies'  => taxonomy key => array( plural, singular, hierarchical, public, slug, column ),
	 * )
	 *
	 * @param string $family Family key of FAMILIES.
	 * @return array|null
	 */
	public static function family( $family ) {
		if ( ! array_key_exists( $family, self::FAMILIES ) ) {
			return null;
		}
		if ( ! isset( self::$families[ $family ] ) ) {
			self::$families[ $family ] = require __DIR__ . '/types/' . $family . '.php';
		}
		return self::$families[ $family ];
	}

	/**
	 * Every built-in post type, on or off.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		return call_user_func_array( 'array_merge', array_values( self::FAMILIES ) );
	}

	/**
	 * Every family file, in the order of FAMILIES.
	 *
	 * @return array<string,array>
	 */
	public static function definitions() {
		$all = array();
		foreach ( array_keys( self::FAMILIES ) as $family ) {
			$all[ $family ] = self::family( $family );
		}
		return $all;
	}

	/**
	 * The definition of a built-in type (see family()), its taxonomy keys resolved to
	 * their definitions; null for any other post type.
	 *
	 * @param string $post_type Post type.
	 * @return array|null
	 */
	public static function definition( $post_type ) {
		foreach ( self::FAMILIES as $family => $post_types ) {
			if ( ! in_array( $post_type, $post_types, true ) ) {
				continue;
			}
			$file       = self::family( $family );
			$definition = $file['types'][ $post_type ];
			$taxonomies = array();
			foreach ( $definition['taxonomies'] as $taxonomy ) {
				$taxonomies[ $taxonomy ] = $file['taxonomies'][ $taxonomy ];
			}
			$definition['taxonomies'] = $taxonomies;
			return $definition;
		}
		return null;
	}

	/**
	 * Every key of a profile with its value when neither the definition nor the
	 * settings give one.
	 *
	 * @return array
	 */
	public static function profile_template() {
		return array(
			'family'     => '',
			'enabled'    => 0,
			'roles'      => array_fill_keys( self::ROLES, '' ),
			'card'       => array(),
			'facts'      => array(),
			'filters'    => array(),
			'submission' => array(
				'enabled'         => 0,
				'who'             => 'members',
				'approval'        => 'manual',
				'photos_max'      => 10,
				'photo_mb'        => 5,
				'fee'             => 0,
				'edit_moderation' => 1,
				'taxonomies'      => array(),
				'fields'          => array(),
				'terms_page'      => 0,
			),
			'expiry'     => array(
				'days'   => 0,
				'remind' => 3,
				'renew'  => 1,
			),
			'states'     => array(),
			'sold_days'  => 0,
			'report'     => 0,
			'contact'    => 'owner',
			'map'        => 0,
			'favorites'  => 1,
			'compare'    => 0,
			'schema'     => '',
		);
	}

	/**
	 * The profile of a built-in type, on or off: the template, the definition's profile
	 * and the saved values, in this order. Null for any other post type.
	 *
	 * @param string $post_type Post type.
	 * @return array|null
	 */
	public static function profile_of( $post_type ) {
		$definition = self::definition( $post_type );
		if ( null === $definition ) {
			return null;
		}
		$settings = self::settings();
		$saved    = isset( $settings['types'][ $post_type ] ) && is_array( $settings['types'][ $post_type ] ) ? $settings['types'][ $post_type ] : array();
		$profile  = self::merge( self::merge( self::profile_template(), $definition['profile'] ), $saved );

		$profile['family'] = $definition['family'];
		return $profile;
	}

	/**
	 * The active types: post type => profile, while the module runs and the type is on.
	 *
	 * @return array<string,array>
	 */
	public static function types() {
		if ( null !== self::$types ) {
			return self::$types;
		}
		$types = array();
		if ( self::enabled() ) {
			$settings = self::settings();
			foreach ( self::FAMILIES as $post_types ) {
				foreach ( $post_types as $post_type ) {
					if ( empty( $settings['types'][ $post_type ]['enabled'] ) ) {
						continue;
					}
					/**
					 * The profile of a listing type of this request.
					 *
					 * @param array  $profile   Profile.
					 * @param string $post_type Post type.
					 */
					$profile = apply_filters( 'arnsmesu/listings/profile', self::profile_of( $post_type ), $post_type );
					if ( is_array( $profile ) && ! empty( $profile['enabled'] ) ) {
						$types[ $post_type ] = $profile;
					}
				}
			}
		}
		self::$types = $types;
		return $types;
	}

	/**
	 * The profile of an active type.
	 *
	 * @param string $post_type Post type.
	 * @return array|null
	 */
	public static function profile( $post_type ) {
		$types = self::types();
		return isset( $types[ $post_type ] ) ? $types[ $post_type ] : null;
	}

	/**
	 * Whether a post is of an active listing type.
	 *
	 * @param WP_Post|int $post Post or ID.
	 * @return bool
	 */
	public static function is_listing( $post ) {
		$post = get_post( $post );
		return $post instanceof WP_Post && null !== self::profile( $post->post_type );
	}

	/**
	 * The stored value of the field that plays a role in the listing's profile; '' when
	 * the post is no listing or the role names no field.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $role    Role (ROLES).
	 * @return string|string[] An array for a "Choices (many)" field.
	 */
	public static function field( $post_id, $role ) {
		$post_type = get_post_type( $post_id );
		$profile   = $post_type ? self::profile( $post_type ) : null;
		if ( null === $profile || empty( $profile['roles'][ $role ] ) ) {
			return '';
		}
		return ARNSMESU_Listings_Fields::get( $post_id, $profile['roles'][ $role ] );
	}

	/* Owners ------------------------------------------------------------------ */

	/**
	 * The user who owns a listing (its author; the guest owner for a visitor's listing).
	 *
	 * @param WP_Post|int $post Post or ID.
	 * @return int
	 */
	public static function owner_id( $post ) {
		$post = get_post( $post );
		return $post instanceof WP_Post ? (int) $post->post_author : 0;
	}

	/**
	 * Whether a user may manage a listing: its owner, a user who may edit it, or — for the
	 * current visitor without an account — the manage link of a visitor's listing in this
	 * request (MANAGE_ARG).
	 *
	 * @param WP_Post|int $post    Post or ID.
	 * @param int|null    $user_id User; null for the current visitor.
	 * @return bool
	 */
	public static function can_manage( $post, $user_id = null ) {
		$post = get_post( $post );
		if ( ! self::is_listing( $post ) ) {
			return false;
		}
		$current = null === $user_id;
		$user_id = $current ? get_current_user_id() : (int) $user_id;
		if ( $user_id > 0 ) {
			return self::owner_id( $post ) === $user_id || user_can( $user_id, 'edit_post', $post->ID );
		}
		return $current && self::guest_key_valid( $post->ID );
	}

	/**
	 * Whether this request carries the manage key of a visitor's listing.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function guest_key_valid( $post_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The manage key is the credential of the link; it changes nothing by itself.
		$raw = isset( $_REQUEST[ self::MANAGE_ARG ] ) && is_string( $_REQUEST[ self::MANAGE_ARG ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ self::MANAGE_ARG ] ) ) : '';
		if ( ! preg_match( '/^(\d+)\.([a-f0-9]{64})$/', $raw, $parts ) || (int) $parts[1] !== (int) $post_id ) {
			return false;
		}
		$stored = (string) get_post_meta( $post_id, self::META_GUEST_KEY, true );
		return '' !== $stored && hash_equals( $stored, self::guest_key_hash( $parts[2] ) );
	}

	/**
	 * The stored form of a guest's manage key (64 hex characters).
	 *
	 * @param string $key The key mailed to the visitor.
	 * @return string
	 */
	public static function guest_key_hash( $key ) {
		return ARNSMESU_Site_Key::hash( 'listing-guest', (string) $key );
	}

	/* Shared values ------------------------------------------------------------ */

	/**
	 * The REST namespace of the module's routes (routes under /listings/…).
	 *
	 * @return string
	 */
	public static function rest_namespace() {
		return 'arnsmesu/v1';
	}

	/**
	 * The currency of prices: the setting, else WooCommerce's while it is active, else USD.
	 *
	 * @return string ISO 4217 code.
	 */
	public static function currency() {
		$settings = self::settings();
		if ( '' !== $settings['currency'] ) {
			return $settings['currency'];
		}
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
	}

	/**
	 * Address of a file of the plugin's assets folder.
	 *
	 * @param string $file Path inside assets/, e.g. js/listings-admin.js.
	 * @return string
	 */
	public static function asset_url( $file ) {
		return ARNSMESU_URL . 'assets/' . ltrim( $file, '/' );
	}
}
