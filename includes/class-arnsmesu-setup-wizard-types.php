<?php
/**
 * Setup wizard: the registry of site types (VDX-F-072 a).
 *
 * Every site type of the wizard is a data file in includes/setup-types/: the
 * file <type>.php returns the definition of the type, and a file
 * <type>-<name>.php with 'extends' may add to a type without touching the
 * type's own file: sub-options (variants), catalog features, Apply steps and
 * rows of the levels' 'offer' lists:
 *
 *   return array(
 *       'extends'  => 'business',
 *       'variants' => array( 'software' => array( 'label' => …, … ) ),
 *       'catalog'  => array( 'members' => array( 'group' => 'site', … ) ),
 *       'steps'    => array( 'members_setup' => array( 'label' => …, … ) ),
 *       'levels'   => array( 'simple' => array( 'offer' => array( 'members' ) ) ),
 *   );
 *
 * An extension adds and never changes (extend()): a variant the type already
 * has keeps the type's definition; a catalog feature or a step whose ID the type
 * already has (in its own file or from an extension before it, in file order) is
 * left out with a _doing_it_wrong() notice; its 'offer' rows go to the levels
 * the type has, other keys of its levels are ignored. Its features and steps
 * come after the type's own, in file order, and are cleaned like them.
 *
 * The files are found by name (a later stage adds a type or a variant by adding
 * a file); the filter arnsmesu/setup/types gets them all, keyed by file name,
 * before the extensions are merged into their types, so it can add, change or
 * remove a type or an extension the same way. Every definition is then cleaned:
 * an entry that is not well formed is dropped, an unknown key is ignored. The
 * registry of Vendix Pro has the same shape and API; the keys of this edition
 * are those it sets up itself.
 *
 * A type definition (the keys a variant may set over its type are marked V):
 *
 *   'label'           Name of the type (required). V
 *   'desc'            One line under the name. V
 *   'icon'            Dashicon of the card (dashicons-…).
 *   'order'           Position among the types (lower first); in a variant, its
 *                     position among the variants of its type. V
 *   'theme_type'      Site type the Vendix theme gets: business, store or news. V
 *   'shop'            The type is a WooCommerce store (the store settings step,
 *                     products in the sitemap, the account and cart in the header,
 *                     "Add products").
 *   'requires'        Plugins the type needs besides Elementor: slug => name. V
 *   'plugins_title'   Title of the Plugins step.
 *   'variant_label'   Name of the type's own choice in its sub-option group.
 *   'variant_group'   Group of the type's own choice (as 'group' of a variant).
 *   'variants_legend' Legend of the sub-option group.
 *   'levels'          Levels (required, at least one): id => 'label', 'summary',
 *                     'features' (catalog IDs that are on), 'offer' (listed as a
 *                     switch, off), 'pages' (sample page keys in menu order) and
 *                     'pro' (a level of Vendix Pro: the type step shows it with a
 *                     "Pro" badge and it cannot be chosen; its other keys are not
 *                     used). A variant changes the keys of the levels the type
 *                     has; it adds no level and cannot make a level "pro". V
 *   'page_titles'     Titles of pages the built-in list lacks: key => title. V
 *   'sections'        Sections of a sample page: key => "Class::method" builders
 *                     (ARNSMESU_Setup_Wizard_Pages calls each with the setup state;
 *                     it answers one Elementor container or a list of them). A key
 *                     without sections is built by the built-in pages (home, about,
 *                     services, faq, contact). V
 *   'catalog'         Features the built-in catalog lacks: id => 'group' (shop or
 *                     site), 'label', 'desc', 'requires' (plugin slugs), 'modules'
 *                     (settings the feature writes at Apply: scope => key => value,
 *                     through the settings sanitizer). An extension may add more. V
 *   'steps'           Apply steps of the type: id => 'label', 'callback' (a
 *                     "Class::method" string, resolved only by Apply, called with
 *                     the setup state, returning array( 'label', 'notes' ) or a
 *                     WP_Error), 'feature' (runs only while that feature is on).
 *                     An extension may add more. V
 *   'backup_kinds'    Kinds of posts its steps make (ARNSMESU_Setup_Wizard_Apply::
 *                     remember()): kind => 'policy' (trash or delete on Undo), 'undo'
 *                     and 'done' (_n_noop() sentences with %d). V
 *   'variants'        Sub-options: id => the keys marked V, 'label' required, and
 *                     'group' (a short heading, translated in the file: the type step
 *                     lists the choices of one group together under it). They come
 *                     in their 'order'; those without one after them, in file order
 *                     (the type's own file, then the variant files by name).
 *
 * The builders and steps are strings: a class ARNSMESU_Setup_Wizard_<Part> they
 * name is loaded from includes/class-arnsmesu-setup-wizard-<part>.php when it is
 * not loaded yet (load_class()); a class of another module must be loaded by it.
 *
 * The type a finished Apply made is kept in the option arnsmesu_site_type (not
 * autoloaded, the same shape as the one of Vendix Pro; Undo setup puts it back):
 * current() reads it, and the Vendix theme asks for its variant through
 * vendix_theme/site_variant while Vendix Pro is not active. Vendix Pro copies it
 * when it takes over the data of this plugin.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard_Types {

	/** Filter of the raw definitions, keyed by file name. */
	const FILTER = 'arnsmesu/setup/types';

	/** Option (not autoloaded): array( 'type' => …, 'variant' => … ) of the last finished Apply. */
	const OPTION = 'arnsmesu_site_type';

	/** Site types the Vendix theme knows. */
	const THEME_TYPES = array( 'business', 'store', 'news' );

	/** Steps of the Apply engine itself: a type step cannot take their IDs. */
	const RESERVED_STEPS = array( 'backup', 'company', 'design', 'smart_features', 'visibility', 'woocommerce', 'modules', 'pages', 'menu', 'hf', 'theme', 'finish' );

	/** Keys a variant may set over its type. */
	const VARIANT_KEYS = array( 'label', 'desc', 'group', 'order', 'theme_type', 'requires', 'levels', 'page_titles', 'sections', 'catalog', 'steps', 'backup_kinds' );

	/** Pattern of a "Class::method" callback. */
	const CALLBACK = '/^[A-Za-z_][A-Za-z0-9_]*::[A-Za-z_][A-Za-z0-9_]*$/';

	/** @var array<string,array> Cleaned types per locale (their texts are translated when the files load). */
	private static $types = array();

	/**
	 * Every site type, cleaned, in their order: id => definition (the keys in the
	 * class docblock, each with its default; 'variants' holds the variants' own keys).
	 *
	 * @return array<string,array>
	 */
	public static function all() {
		$locale = get_locale() . '|' . determine_locale();
		if ( ! isset( self::$types[ $locale ] ) ) {
			self::$types[ $locale ] = self::build();
		}
		return self::$types[ $locale ];
	}

	/**
	 * Forget the types worked out in this request (a filter added later, tests).
	 *
	 * @return void
	 */
	public static function flush() {
		self::$types = array();
	}

	/**
	 * One site type, null when it does not exist.
	 *
	 * @param string $type Type ID.
	 * @return array|null
	 */
	public static function get( $type ) {
		$types = self::all();
		return is_string( $type ) && isset( $types[ $type ] ) ? $types[ $type ] : null;
	}

	/**
	 * The variants of a type: id => its own keys (label, desc, …); empty for a type
	 * without variants or an unknown type.
	 *
	 * @param string $type Type ID.
	 * @return array<string,array>
	 */
	public static function variants( $type ) {
		$definition = self::get( $type );
		return $definition ? $definition['variants'] : array();
	}

	/**
	 * A type with its variant's keys over it: what the wizard and Apply use. An
	 * unknown variant gives the type itself; null for an unknown type.
	 *
	 * @param string $type    Type ID.
	 * @param string $variant Variant ID ('' for the type itself).
	 * @return array|null
	 */
	public static function definition( $type, $variant = '' ) {
		$definition = self::get( $type );
		if ( ! $definition ) {
			return null;
		}
		$variant = (string) $variant;
		if ( '' === $variant || ! isset( $definition['variants'][ $variant ] ) ) {
			return $definition;
		}
		$own = $definition['variants'][ $variant ];
		if ( isset( $own['theme_type'] ) ) {
			$definition['theme_type'] = $own['theme_type'];
		}
		foreach ( array( 'requires', 'page_titles', 'sections', 'catalog', 'steps', 'backup_kinds' ) as $key ) {
			if ( isset( $own[ $key ] ) ) {
				$definition[ $key ] = array_merge( $definition[ $key ], $own[ $key ] );
			}
		}
		if ( isset( $own['levels'] ) ) {
			foreach ( $own['levels'] as $level => $keys ) {
				$definition['levels'][ $level ] = array_merge( $definition['levels'][ $level ], $keys );
			}
		}
		return $definition;
	}

	/**
	 * The site type of the Vendix theme for a type and variant: business, store or
	 * news (business for an unknown type).
	 *
	 * @param string $type    Type ID.
	 * @param string $variant Variant ID.
	 * @return string
	 */
	public static function theme_type( $type, $variant = '' ) {
		$definition = self::definition( $type, $variant );
		return $definition ? $definition['theme_type'] : 'business';
	}

	/**
	 * The levels of a type this plugin sets up (not those of Vendix Pro), in their
	 * order; empty for an unknown type.
	 *
	 * @param string $type Type ID.
	 * @return string[]
	 */
	public static function free_levels( $type ) {
		$definition = self::get( $type );
		$levels     = array();
		foreach ( $definition ? $definition['levels'] : array() as $level => $data ) {
			if ( ! $data['pro'] ) {
				$levels[] = (string) $level;
			}
		}
		return $levels;
	}

	/**
	 * The type and variant of the last finished Apply (option arnsmesu_site_type),
	 * '' each while none is kept. The values were checked against the registry when
	 * Apply wrote them; this read does not load the registry (it runs on visitor
	 * requests through the theme filter).
	 *
	 * @return array{type:string,variant:string}
	 */
	public static function current() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'type'    => isset( $stored['type'] ) && is_string( $stored['type'] ) ? sanitize_key( $stored['type'] ) : '',
			'variant' => isset( $stored['variant'] ) && is_string( $stored['variant'] ) ? sanitize_key( $stored['variant'] ) : '',
		);
	}

	/**
	 * vendix_theme/site_variant (hooked by the main file at priority 5, before ARN
	 * Smart Vendix, which keeps its own variant and passes this one on while it has
	 * none): the variant the Vendix theme marks on the page (a body class
	 * vt-variant-<variant>), the kept one, otherwise the value given.
	 *
	 * @param string $variant Value given so far ('' by default).
	 * @return string
	 */
	public static function theme_site_variant( $variant ) {
		$current = self::current();
		return '' !== $current['variant'] ? $current['variant'] : (string) $variant;
	}

	/**
	 * Backup kinds every type and variant declares: kind => policy, undo, done
	 * (ARNSMESU_Setup_Wizard_Apply adds its own and the filter).
	 *
	 * @return array<string,array>
	 */
	public static function backup_kinds() {
		$kinds = array();
		foreach ( self::all() as $definition ) {
			$kinds += $definition['backup_kinds'];
			foreach ( $definition['variants'] as $variant ) {
				if ( isset( $variant['backup_kinds'] ) ) {
					$kinds += $variant['backup_kinds'];
				}
			}
		}
		return $kinds;
	}

	/**
	 * Load the class of a "Class::method" builder or step when it is a class of the
	 * wizard (ARNSMESU_Setup_Wizard_<Part> in includes/class-arnsmesu-setup-wizard-<part>.php)
	 * that is not loaded yet. A class of another module must be loaded by it.
	 *
	 * @param string $callback "Class::method".
	 * @return bool Whether the callback can be called now.
	 */
	public static function load_class( $callback ) {
		if ( ! is_string( $callback ) || ! preg_match( self::CALLBACK, $callback ) ) {
			return false;
		}
		$class = strstr( $callback, '::', true );
		if ( ! class_exists( $class, false ) && 0 === strpos( $class, 'ARNSMESU_Setup_Wizard_' ) ) {
			$part = str_replace( '_', '-', strtolower( substr( $class, strlen( 'ARNSMESU_Setup_Wizard_' ) ) ) );
			$file = __DIR__ . '/class-arnsmesu-setup-wizard-' . $part . '.php';
			if ( '' !== $part && sanitize_key( $part ) === $part && is_file( $file ) ) {
				require_once $file;
			}
		}
		return is_callable( $callback );
	}

	/* Building ----------------------------------------------------------------- */

	/**
	 * The definitions of the files and the filter, the extensions merged into their
	 * types, cleaned and sorted.
	 *
	 * @return array<string,array>
	 */
	private static function build() {
		$files = self::files();
		$raw   = apply_filters( self::FILTER, $files );
		// A filter that answers no list leaves the data files as they are.
		$raw = is_array( $raw ) ? $raw : $files;

		$types      = array();
		$extensions = array();
		foreach ( $raw as $id => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			if ( isset( $entry['extends'] ) ) {
				$extensions[ (string) $id ] = $entry;
				continue;
			}
			$types[ (string) $id ] = $entry;
		}
		// The extension files go into their types in file order; one of an unknown type adds nothing.
		foreach ( $extensions as $file => $extension ) {
			$parent = is_string( $extension['extends'] ) ? $extension['extends'] : '';
			if ( isset( $types[ $parent ] ) ) {
				$types[ $parent ] = self::extend( $types[ $parent ], $extension, $file );
			}
		}

		$clean = array();
		foreach ( $types as $id => $type ) {
			$type = self::clean_type( $id, $type );
			if ( $type ) {
				$clean[ $id ] = $type;
			}
		}
		uksort(
			$clean,
			static function ( $first, $second ) use ( $clean ) {
				if ( $clean[ $first ]['order'] !== $clean[ $second ]['order'] ) {
					return $clean[ $first ]['order'] < $clean[ $second ]['order'] ? -1 : 1;
				}
				return strcmp( $first, $second );
			}
		);
		return $clean;
	}

	/**
	 * A raw type with the additions of one extension file (see the class docblock).
	 * The added entries are cleaned with the type's own in clean_type().
	 *
	 * @param array  $type      Raw type.
	 * @param array  $extension Raw extension ('extends' names the type).
	 * @param string $file      Key of the extension (its file name), for the notice.
	 * @return array
	 */
	private static function extend( array $type, array $extension, $file ) {
		// A variant of its own file goes into its type; a variant the type itself defines keeps the type's definition.
		if ( ! empty( $extension['variants'] ) && is_array( $extension['variants'] ) ) {
			$own              = isset( $type['variants'] ) && is_array( $type['variants'] ) ? $type['variants'] : array();
			$type['variants'] = $own + $extension['variants'];
		}
		// Features and steps come after the type's own; an ID the type already has is refused, never replaced.
		foreach ( array( 'catalog', 'steps' ) as $key ) {
			if ( empty( $extension[ $key ] ) || ! is_array( $extension[ $key ] ) ) {
				continue;
			}
			$own = isset( $type[ $key ] ) && is_array( $type[ $key ] ) ? $type[ $key ] : array();
			foreach ( $extension[ $key ] as $id => $entry ) {
				if ( array_key_exists( $id, $own ) ) {
					_doing_it_wrong(
						__METHOD__,
						sprintf(
							/* translators: 1: file name of a site type extension, 2: "catalog" or "steps", 3: ID of the entry, 4: ID of the site type. */
							esc_html__( 'The site type file %1$s cannot add the %2$s entry "%3$s" to the type "%4$s": the type already has an entry with this ID. The entry of the file is left out.', 'arn-smart-site-utilities-for-elementor' ),
							esc_html( $file ),
							esc_html( $key ),
							esc_html( (string) $id ),
							esc_html( $extension['extends'] )
						),
						'4.0.0'
					);
					continue;
				}
				$own[ $id ] = $entry;
			}
			$type[ $key ] = $own;
		}
		// Rows of the 'offer' lists of the levels the type has; a level it lacks and the other keys of a level are ignored.
		if ( ! empty( $extension['levels'] ) && is_array( $extension['levels'] ) && isset( $type['levels'] ) && is_array( $type['levels'] ) ) {
			foreach ( $extension['levels'] as $level => $keys ) {
				if ( ! isset( $type['levels'][ $level ] ) || ! is_array( $type['levels'][ $level ] ) ) {
					continue;
				}
				if ( ! is_array( $keys ) || ! isset( $keys['offer'] ) || ! is_array( $keys['offer'] ) ) {
					continue;
				}
				$offer                             = isset( $type['levels'][ $level ]['offer'] ) && is_array( $type['levels'][ $level ]['offer'] ) ? $type['levels'][ $level ]['offer'] : array();
				$type['levels'][ $level ]['offer'] = array_merge( $offer, array_values( $keys['offer'] ) );
			}
		}
		return $type;
	}

	/**
	 * The data files of includes/setup-types, keyed by file name.
	 *
	 * @return array<string,array>
	 */
	private static function files() {
		$files   = glob( __DIR__ . '/setup-types/*.php' );
		$entries = array();
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			$id = basename( $file, '.php' );
			if ( sanitize_key( $id ) !== $id ) {
				continue;
			}
			$data = include $file;
			if ( is_array( $data ) ) {
				$entries[ $id ] = $data;
			}
		}
		return $entries;
	}

	/* Cleaning ----------------------------------------------------------------- */

	/**
	 * A type definition in its allowed form, null when it is not well formed (no
	 * name, no level).
	 *
	 * @param string $id   Type ID.
	 * @param array  $type Raw definition.
	 * @return array|null
	 */
	private static function clean_type( $id, array $type ) {
		$id = (string) $id;
		if ( '' === $id || sanitize_key( $id ) !== $id || ! self::is_text( $type, 'label' ) ) {
			return null;
		}
		$levels = self::clean_levels( isset( $type['levels'] ) ? $type['levels'] : null );
		if ( ! $levels ) {
			return null;
		}
		$icon  = isset( $type['icon'] ) && is_string( $type['icon'] ) && preg_match( '/^dashicons-[a-z0-9-]+$/', $type['icon'] ) ? $type['icon'] : 'dashicons-admin-site';
		$clean = array(
			'id'              => $id,
			'label'           => trim( $type['label'] ),
			'desc'            => self::text( $type, 'desc' ),
			'icon'            => $icon,
			'order'           => isset( $type['order'] ) && is_numeric( $type['order'] ) ? (int) $type['order'] : 100,
			'theme_type'      => isset( $type['theme_type'] ) && in_array( $type['theme_type'], self::THEME_TYPES, true ) ? $type['theme_type'] : 'business',
			'shop'            => ! empty( $type['shop'] ),
			'requires'        => self::clean_names( isset( $type['requires'] ) ? $type['requires'] : null ),
			'plugins_title'   => self::text( $type, 'plugins_title' ),
			'variant_label'   => self::text( $type, 'variant_label' ),
			'variant_group'   => self::text( $type, 'variant_group' ),
			'variants_legend' => self::text( $type, 'variants_legend' ),
			'levels'          => $levels,
			'page_titles'     => self::clean_names( isset( $type['page_titles'] ) ? $type['page_titles'] : null ),
			'sections'        => self::clean_sections( isset( $type['sections'] ) ? $type['sections'] : null ),
			'catalog'         => self::clean_catalog( isset( $type['catalog'] ) ? $type['catalog'] : null ),
			'steps'           => self::clean_steps( isset( $type['steps'] ) ? $type['steps'] : null ),
			'backup_kinds'    => self::clean_kinds( isset( $type['backup_kinds'] ) ? $type['backup_kinds'] : null ),
			'variants'        => array(),
		);
		foreach ( isset( $type['variants'] ) && is_array( $type['variants'] ) ? $type['variants'] : array() as $variant_id => $variant ) {
			$variant = is_array( $variant ) ? self::clean_variant( (string) $variant_id, $variant, $clean ) : null;
			if ( $variant ) {
				$clean['variants'][ (string) $variant_id ] = $variant;
			}
		}
		$clean['variants'] = self::sort_variants( $clean['variants'] );
		return $clean;
	}

	/**
	 * Variants in their order: those with an 'order' first (lower first), the others
	 * after them. Variants of the same order, and those without one, keep the order
	 * they came in (the type's own file, then the variant files by name).
	 *
	 * @param array<string,array> $variants Cleaned variants in file order.
	 * @return array<string,array>
	 */
	private static function sort_variants( array $variants ) {
		$position = array_flip( array_keys( $variants ) );
		uksort(
			$variants,
			static function ( $first, $second ) use ( $variants, $position ) {
				$first_has  = isset( $variants[ $first ]['order'] );
				$second_has = isset( $variants[ $second ]['order'] );
				if ( $first_has !== $second_has ) {
					return $first_has ? -1 : 1;
				}
				if ( $first_has && $variants[ $first ]['order'] !== $variants[ $second ]['order'] ) {
					return $variants[ $first ]['order'] < $variants[ $second ]['order'] ? -1 : 1;
				}
				return $position[ $first ] - $position[ $second ];
			}
		);
		return $variants;
	}

	/**
	 * A variant's own keys in their allowed form, null when it is not well formed.
	 * Its label, description and group ('' when it has none) are always kept; of the
	 * other keys only those it sets (definition() puts them over the type).
	 *
	 * @param string $id      Variant ID.
	 * @param array  $variant Raw variant.
	 * @param array  $type    The cleaned type it belongs to.
	 * @return array|null
	 */
	private static function clean_variant( $id, array $variant, array $type ) {
		if ( '' === $id || sanitize_key( $id ) !== $id || ! self::is_text( $variant, 'label' ) ) {
			return null;
		}
		$variant = array_intersect_key( $variant, array_flip( self::VARIANT_KEYS ) );
		$clean   = array(
			'label' => trim( $variant['label'] ),
			'desc'  => self::text( $variant, 'desc' ),
			'group' => self::text( $variant, 'group' ),
		);
		if ( isset( $variant['order'] ) && is_numeric( $variant['order'] ) ) {
			$clean['order'] = (int) $variant['order'];
		}
		if ( isset( $variant['theme_type'] ) && in_array( $variant['theme_type'], self::THEME_TYPES, true ) ) {
			$clean['theme_type'] = $variant['theme_type'];
		}
		if ( isset( $variant['levels'] ) && is_array( $variant['levels'] ) ) {
			$levels = array();
			foreach ( $variant['levels'] as $level => $keys ) {
				if ( isset( $type['levels'][ $level ] ) && is_array( $keys ) ) {
					// The level stays a level of this plugin or of Vendix Pro, as the type has it.
					$levels[ $level ] = array_diff_key( self::clean_level_keys( $keys ), array( 'pro' => 0 ) );
				}
			}
			$clean['levels'] = $levels;
		}
		$lists = array(
			'requires'     => 'clean_names',
			'page_titles'  => 'clean_names',
			'sections'     => 'clean_sections',
			'catalog'      => 'clean_catalog',
			'steps'        => 'clean_steps',
			'backup_kinds' => 'clean_kinds',
		);
		foreach ( $lists as $key => $method ) {
			if ( isset( $variant[ $key ] ) ) {
				$clean[ $key ] = self::$method( $variant[ $key ] );
			}
		}
		return $clean;
	}

	/**
	 * Levels: id => label, summary, features, offer, pages, pro. A level without a
	 * label is dropped.
	 *
	 * @param mixed $raw Raw levels.
	 * @return array<string,array>
	 */
	private static function clean_levels( $raw ) {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $level ) {
			if ( ! self::is_id( $id ) || ! is_array( $level ) || ! self::is_text( $level, 'label' ) ) {
				continue;
			}
			$clean[ $id ] = array_merge(
				array(
					'label'    => '',
					'summary'  => '',
					'features' => array(),
					'offer'    => array(),
					'pages'    => array(),
					'pro'      => 0,
				),
				self::clean_level_keys( $level )
			);
		}
		return $clean;
	}

	/**
	 * The keys of one level that are set, in their allowed form.
	 *
	 * @param array $level Raw level.
	 * @return array
	 */
	private static function clean_level_keys( array $level ) {
		$clean = array();
		foreach ( array( 'label', 'summary' ) as $key ) {
			if ( self::is_text( $level, $key ) ) {
				$clean[ $key ] = trim( $level[ $key ] );
			}
		}
		foreach ( array( 'features', 'offer', 'pages' ) as $key ) {
			if ( isset( $level[ $key ] ) ) {
				$clean[ $key ] = self::id_list( $level[ $key ] );
			}
		}
		if ( isset( $level['pro'] ) ) {
			$clean['pro'] = empty( $level['pro'] ) ? 0 : 1;
		}
		return $clean;
	}

	/**
	 * Names by ID: plugins (slug => name) and page titles (key => title).
	 *
	 * @param mixed $raw Raw list.
	 * @return array<string,string>
	 */
	private static function clean_names( $raw ) {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $name ) {
			if ( self::is_id( $id ) && is_string( $name ) && '' !== trim( $name ) ) {
				$clean[ $id ] = trim( $name );
			}
		}
		return $clean;
	}

	/**
	 * Sections of sample pages: key => "Class::method" builders.
	 *
	 * @param mixed $raw Raw list.
	 * @return array<string,string[]>
	 */
	private static function clean_sections( $raw ) {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $key => $sections ) {
			if ( ! self::is_id( $key ) || ! is_array( $sections ) ) {
				continue;
			}
			$list = array();
			foreach ( $sections as $section ) {
				if ( is_string( $section ) && preg_match( self::CALLBACK, $section ) ) {
					$list[] = $section;
				}
			}
			if ( $list ) {
				$clean[ $key ] = $list;
			}
		}
		return $clean;
	}

	/**
	 * Catalog features: id => group, requires, label, desc, and modules when they
	 * are given. A feature without a label or a known group is dropped.
	 *
	 * @param mixed $raw Raw catalog.
	 * @return array<string,array>
	 */
	private static function clean_catalog( $raw ) {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $feature ) {
			if ( ! self::is_id( $id ) || ! is_array( $feature ) || ! self::is_text( $feature, 'label' ) || ! isset( $feature['group'] ) || ! in_array( $feature['group'], array( 'shop', 'site' ), true ) ) {
				continue;
			}
			$entry   = array(
				'group'    => $feature['group'],
				'requires' => self::id_list( isset( $feature['requires'] ) ? $feature['requires'] : array() ),
				'label'    => trim( $feature['label'] ),
				'desc'     => self::text( $feature, 'desc' ),
			);
			$modules = self::clean_modules( isset( $feature['modules'] ) ? $feature['modules'] : null );
			if ( $modules ) {
				$entry['modules'] = $modules;
			}
			$clean[ $id ] = $entry;
		}
		return $clean;
	}

	/**
	 * Settings a feature writes: scope => setting key => value (a scalar, or the
	 * array of a tool that keeps its settings under one key).
	 *
	 * @param mixed $raw Raw modules.
	 * @return array<string,array>
	 */
	private static function clean_modules( $raw ) {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $scope => $values ) {
			if ( ! is_string( $scope ) || ! preg_match( '/^[a-z0-9_]+$/', $scope ) || ! is_array( $values ) ) {
				continue;
			}
			foreach ( $values as $key => $value ) {
				if ( is_string( $key ) && preg_match( '/^[a-z0-9_]+$/', $key ) && ( is_scalar( $value ) || is_array( $value ) ) ) {
					$clean[ $scope ][ $key ] = $value;
				}
			}
		}
		return $clean;
	}

	/**
	 * Apply steps of a type: id => label, callback ("Class::method"), feature ('' =
	 * always). The engine's own step IDs are not taken.
	 *
	 * @param mixed $raw Raw steps.
	 * @return array<string,array>
	 */
	private static function clean_steps( $raw ) {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $step ) {
			if ( ! self::is_id( $id ) || in_array( $id, self::RESERVED_STEPS, true ) || ! is_array( $step ) || ! self::is_text( $step, 'label' ) ) {
				continue;
			}
			if ( ! isset( $step['callback'] ) || ! is_string( $step['callback'] ) || ! preg_match( self::CALLBACK, $step['callback'] ) ) {
				continue;
			}
			$clean[ $id ] = array(
				'label'    => trim( $step['label'] ),
				'callback' => $step['callback'],
				'feature'  => isset( $step['feature'] ) && self::is_id( $step['feature'] ) ? $step['feature'] : '',
			);
		}
		return $clean;
	}

	/**
	 * Backup kinds: kind => policy (trash or delete), undo and done (_n_noop()
	 * arrays, null when not given).
	 *
	 * @param mixed $raw Raw kinds.
	 * @return array<string,array>
	 */
	private static function clean_kinds( $raw ) {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $kind => $definition ) {
			if ( ! self::is_id( $kind ) || ! is_array( $definition ) ) {
				continue;
			}
			$clean[ $kind ] = array(
				'policy' => isset( $definition['policy'] ) && 'delete' === $definition['policy'] ? 'delete' : 'trash',
				'undo'   => self::noop( isset( $definition['undo'] ) ? $definition['undo'] : null ),
				'done'   => self::noop( isset( $definition['done'] ) ? $definition['done'] : null ),
			);
		}
		return $clean;
	}

	/**
	 * A plural sentence made with _n_noop(), null when it is not one.
	 *
	 * @param mixed $raw Raw value.
	 * @return array|null
	 */
	public static function noop( $raw ) {
		return is_array( $raw ) && isset( $raw['singular'], $raw['plural'] ) && is_string( $raw['singular'] ) && is_string( $raw['plural'] ) ? $raw : null;
	}

	/**
	 * A list of IDs (lowercase letters, digits, - and _), each once.
	 *
	 * @param mixed $raw Raw list.
	 * @return string[]
	 */
	private static function id_list( $raw ) {
		$clean = array();
		foreach ( is_array( $raw ) ? $raw : array() as $value ) {
			if ( self::is_id( $value ) && ! in_array( $value, $clean, true ) ) {
				$clean[] = $value;
			}
		}
		return $clean;
	}

	/**
	 * Whether a value is an ID: a non-empty string that sanitize_key() keeps as it is.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_id( $value ) {
		return is_string( $value ) && '' !== $value && sanitize_key( $value ) === $value;
	}

	/**
	 * Whether a key holds a non-empty text.
	 *
	 * @param array  $raw Array.
	 * @param string $key Key.
	 * @return bool
	 */
	private static function is_text( array $raw, $key ) {
		return isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) && '' !== trim( $raw[ $key ] );
	}

	/**
	 * The text of a key, '' when it holds none.
	 *
	 * @param array  $raw Array.
	 * @param string $key Key.
	 * @return string
	 */
	private static function text( array $raw, $key ) {
		return self::is_text( $raw, $key ) ? trim( $raw[ $key ] ) : '';
	}
}
