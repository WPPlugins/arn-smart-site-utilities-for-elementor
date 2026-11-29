<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): the menu, allergen and diet taxonomies of products,
 * their term meta, the default allergens and diets, and the term fields of WordPress's term
 * screens.
 *
 * Taxonomies (init priority 9, after WooCommerce's product type; only while the module runs,
 * the terms stay in the database while it is off):
 *   arnvx_menu      hierarchical: a top term is a menu (Breakfast, Drinks), its children are
 *                   the sections (Starters, Mains);
 *   arnvx_allergen  what a dish contains (checkbox box on the product screen);
 *   arnvx_diet      vegan, vegetarian, gluten-free … (checkbox box).
 * Term meta: _arnvx_dn_key (allergens and diets: a fixed key that imports and the demos find
 * a term by, also after it was renamed or translated; a term added by the site owner takes
 * its slug, a name in another script such as Arabic "x-" and a short hash of its name),
 * _arnvx_dn_icon (an icon of the plugin's icon library; empty: no icon), and for
 * menu terms _arnvx_dn_order (order among its siblings), _arnvx_dn_image (attachment ID) and
 * _arnvx_dn_note (plain text under the section title, at most 200 characters).
 *
 * The default allergens (the 14 of EU regulation 1169/2011) and diets are added once, on the
 * first admin request of a user who may manage product terms after the module was turned on
 * (option arnvx_dn_seeded, with the version of the default list). A default term the owner
 * deleted is not added again.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Terms {

	/** Menus and their sections. */
	const MENU = 'arnvx_menu';

	/** Allergens. */
	const ALLERGEN = 'arnvx_allergen';

	/** Diets. */
	const DIET = 'arnvx_diet';

	/** Term meta: fixed key of an allergen or diet. */
	const META_KEY = '_arnvx_dn_key';

	/** Term meta: icon of an allergen or diet. */
	const META_ICON = '_arnvx_dn_icon';

	/** Term meta: order of a menu or section among its siblings. */
	const META_ORDER = '_arnvx_dn_order';

	/** Term meta: image (attachment ID) of a menu or section. */
	const META_IMAGE = '_arnvx_dn_image';

	/** Term meta: note under a menu or section title. */
	const META_NOTE = '_arnvx_dn_note';

	/** Option: version of the default terms already added. */
	const SEEDED = 'arnvx_dn_seeded';

	/** Version of the default term list (SEEDED). */
	const SEED_VERSION = 1;

	/** Longest note of a menu term. */
	const NOTE_MAX = 200;

	/** Nonce of the term fields. */
	const NONCE = 'arnsmesu_dn_term';

	/** @var array<string,array<string,WP_Term>> Allergen and diet terms by key, per taxonomy (by_key()). */
	private static $keys = array();

	/**
	 * While the module runs: the taxonomies, the term meta, the default terms and the term
	 * fields.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( did_action( 'init' ) ) {
			self::register();
		} else {
			add_action( 'init', array( __CLASS__, 'register' ), 9 );
		}
		add_action( 'created_term', array( __CLASS__, 'created' ), 10, 3 );
		add_action( 'created_term', array( __CLASS__, 'forget' ) );
		add_action( 'edited_term', array( __CLASS__, 'forget' ) );
		add_action( 'delete_term', array( __CLASS__, 'forget' ) );
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'maybe_seed' ) );
			foreach ( array( self::MENU, self::ALLERGEN, self::DIET ) as $taxonomy ) {
				add_action( $taxonomy . '_add_form_fields', array( __CLASS__, 'add_fields' ) );
				add_action( $taxonomy . '_edit_form_fields', array( __CLASS__, 'edit_fields' ), 10, 2 );
				add_action( 'created_' . $taxonomy, array( __CLASS__, 'save_fields' ) );
				add_action( 'edited_' . $taxonomy, array( __CLASS__, 'save_fields' ) );
			}
		}
	}

	/* Registration -------------------------------------------------------------- */

	/**
	 * Registers the taxonomies and their term meta (init priority 9).
	 *
	 * @return void
	 */
	public static function register() {
		if ( taxonomy_exists( self::MENU ) ) {
			return;
		}
		$common = array(
			'public'            => false,
			'show_ui'           => true,
			'show_in_menu'      => false,
			'show_in_nav_menus' => false,
			'show_tagcloud'     => false,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => false,
			'query_var'         => false,
			'capabilities'      => array(
				'manage_terms' => 'manage_product_terms',
				'edit_terms'   => 'edit_product_terms',
				'delete_terms' => 'delete_product_terms',
				'assign_terms' => 'assign_product_terms',
			),
		);
		register_taxonomy(
			self::MENU,
			array( 'product' ),
			array_merge(
				$common,
				array(
					'hierarchical' => true,
					'labels'       => array(
						'name'          => __( 'Menus', 'arn-smart-site-utilities-for-elementor' ),
						'singular_name' => __( 'Menu', 'arn-smart-site-utilities-for-elementor' ),
						'menu_name'     => __( 'Menus', 'arn-smart-site-utilities-for-elementor' ),
						'all_items'     => __( 'All menus and sections', 'arn-smart-site-utilities-for-elementor' ),
						'edit_item'     => __( 'Edit menu or section', 'arn-smart-site-utilities-for-elementor' ),
						'add_new_item'  => __( 'Add menu or section', 'arn-smart-site-utilities-for-elementor' ),
						'parent_item'   => __( 'Menu (leave empty for a new menu)', 'arn-smart-site-utilities-for-elementor' ),
						'search_items'  => __( 'Search menus and sections', 'arn-smart-site-utilities-for-elementor' ),
						'not_found'     => __( 'No menus yet.', 'arn-smart-site-utilities-for-elementor' ),
						'back_to_items' => __( 'Back to menus', 'arn-smart-site-utilities-for-elementor' ),
					),
				)
			)
		);
		register_taxonomy(
			self::ALLERGEN,
			array( 'product' ),
			array_merge(
				$common,
				array(
					'hierarchical' => false,
					'meta_box_cb'  => 'post_categories_meta_box',
					'labels'       => array(
						'name'          => __( 'Allergens', 'arn-smart-site-utilities-for-elementor' ),
						'singular_name' => __( 'Allergen', 'arn-smart-site-utilities-for-elementor' ),
						'menu_name'     => __( 'Allergens', 'arn-smart-site-utilities-for-elementor' ),
						'all_items'     => __( 'All allergens', 'arn-smart-site-utilities-for-elementor' ),
						'edit_item'     => __( 'Edit allergen', 'arn-smart-site-utilities-for-elementor' ),
						'add_new_item'  => __( 'Add allergen', 'arn-smart-site-utilities-for-elementor' ),
						'search_items'  => __( 'Search allergens', 'arn-smart-site-utilities-for-elementor' ),
						'not_found'     => __( 'No allergens yet.', 'arn-smart-site-utilities-for-elementor' ),
						'back_to_items' => __( 'Back to allergens', 'arn-smart-site-utilities-for-elementor' ),
					),
				)
			)
		);
		register_taxonomy(
			self::DIET,
			array( 'product' ),
			array_merge(
				$common,
				array(
					'hierarchical' => false,
					'meta_box_cb'  => 'post_categories_meta_box',
					'labels'       => array(
						'name'          => __( 'Diets', 'arn-smart-site-utilities-for-elementor' ),
						'singular_name' => __( 'Diet', 'arn-smart-site-utilities-for-elementor' ),
						'menu_name'     => __( 'Diets', 'arn-smart-site-utilities-for-elementor' ),
						'all_items'     => __( 'All diets', 'arn-smart-site-utilities-for-elementor' ),
						'edit_item'     => __( 'Edit diet', 'arn-smart-site-utilities-for-elementor' ),
						'add_new_item'  => __( 'Add diet', 'arn-smart-site-utilities-for-elementor' ),
						'search_items'  => __( 'Search diets', 'arn-smart-site-utilities-for-elementor' ),
						'not_found'     => __( 'No diets yet.', 'arn-smart-site-utilities-for-elementor' ),
						'back_to_items' => __( 'Back to diets', 'arn-smart-site-utilities-for-elementor' ),
					),
				)
			)
		);

		$auth = array( __CLASS__, 'can_edit_meta' );
		foreach ( array( self::ALLERGEN, self::DIET ) as $taxonomy ) {
			self::register_meta( $taxonomy, self::META_KEY, 'string', array( __CLASS__, 'clean_key' ), $auth );
			self::register_meta( $taxonomy, self::META_ICON, 'string', array( __CLASS__, 'clean_icon' ), $auth );
		}
		self::register_meta( self::MENU, self::META_ORDER, 'integer', array( __CLASS__, 'clean_order' ), $auth );
		self::register_meta( self::MENU, self::META_IMAGE, 'integer', array( __CLASS__, 'clean_image' ), $auth );
		self::register_meta( self::MENU, self::META_NOTE, 'string', array( __CLASS__, 'clean_note' ), $auth );
	}

	/**
	 * Registers one term meta key.
	 *
	 * @param string   $taxonomy Taxonomy.
	 * @param string   $key      Meta key.
	 * @param string   $type     string or integer.
	 * @param callable $clean    Sanitize callback.
	 * @param callable $auth     Auth callback.
	 * @return void
	 */
	private static function register_meta( $taxonomy, $key, $type, $clean, $auth ) {
		register_term_meta(
			$taxonomy,
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => $clean,
				'auth_callback'     => $auth,
			)
		);
	}

	/**
	 * auth_callback of the term meta: users who may manage product terms.
	 *
	 * @param bool   $allowed  Whether the user may.
	 * @param string $meta_key Meta key.
	 * @param int    $term_id  Term ID.
	 * @param int    $user_id  User ID.
	 * @return bool
	 */
	public static function can_edit_meta( $allowed, $meta_key, $term_id, $user_id ) {
		return user_can( (int) $user_id, 'manage_product_terms' );
	}

	/* Cleaning ------------------------------------------------------------------- */

	/**
	 * A key: lower-case letters, digits and "-", at most 40 characters; '' otherwise.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_key( $value ) {
		$key = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return 1 === preg_match( '/^[a-z0-9-]{1,40}$/', $key ) ? $key : '';
	}

	/**
	 * The key of a name that gives no key of its own (Arabic, Greek …): "x-" and the first 12
	 * characters of the MD5 of the name, the same for the same name.
	 *
	 * @param string $name Name (term name or imported value).
	 * @return string
	 */
	public static function name_key( $name ) {
		return 'x-' . substr( md5( strtolower( trim( wp_specialchars_decode( (string) $name, ENT_QUOTES ) ) ) ), 0, 12 );
	}

	/**
	 * An icon ID of the icon library ("pack-ecology-recycling-leaf-home-ecology"); '' for none.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_icon( $value ) {
		$icon = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';
		return 1 === preg_match( '/^[a-z0-9-]{1,100}$/', $icon ) ? $icon : '';
	}

	/**
	 * The order of a menu term.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function clean_order( $value ) {
		return is_numeric( $value ) ? max( -9999, min( 9999, (int) $value ) ) : 0;
	}

	/**
	 * An image attachment ID; 0 for anything else.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function clean_image( $value ) {
		$id = is_scalar( $value ) ? absint( $value ) : 0;
		return $id > 0 && wp_attachment_is_image( $id ) ? $id : 0;
	}

	/**
	 * The note of a menu term: plain text, at most NOTE_MAX characters.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_note( $value ) {
		return is_scalar( $value ) ? ARNSMESU_Dining::cut( sanitize_text_field( (string) $value ), self::NOTE_MAX ) : '';
	}

	/* Default terms ----------------------------------------------------------- */

	/**
	 * The default allergens: key => name.
	 *
	 * @return array<string,string>
	 */
	public static function default_allergens() {
		return array(
			'gluten'      => __( 'Cereals containing gluten', 'arn-smart-site-utilities-for-elementor' ),
			'crustaceans' => __( 'Crustaceans', 'arn-smart-site-utilities-for-elementor' ),
			'eggs'        => __( 'Eggs', 'arn-smart-site-utilities-for-elementor' ),
			'fish'        => __( 'Fish', 'arn-smart-site-utilities-for-elementor' ),
			'peanuts'     => __( 'Peanuts', 'arn-smart-site-utilities-for-elementor' ),
			'soybeans'    => __( 'Soybeans', 'arn-smart-site-utilities-for-elementor' ),
			'milk'        => __( 'Milk', 'arn-smart-site-utilities-for-elementor' ),
			'nuts'        => __( 'Tree nuts', 'arn-smart-site-utilities-for-elementor' ),
			'celery'      => __( 'Celery', 'arn-smart-site-utilities-for-elementor' ),
			'mustard'     => __( 'Mustard', 'arn-smart-site-utilities-for-elementor' ),
			'sesame'      => __( 'Sesame', 'arn-smart-site-utilities-for-elementor' ),
			'sulphites'   => __( 'Sulphur dioxide and sulphites', 'arn-smart-site-utilities-for-elementor' ),
			'lupin'       => __( 'Lupin', 'arn-smart-site-utilities-for-elementor' ),
			'molluscs'    => __( 'Molluscs', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The default diets: key => name.
	 *
	 * @return array<string,string>
	 */
	public static function default_diets() {
		return array(
			'vegan'       => __( 'Vegan', 'arn-smart-site-utilities-for-elementor' ),
			'vegetarian'  => __( 'Vegetarian', 'arn-smart-site-utilities-for-elementor' ),
			'gluten-free' => __( 'Gluten-free', 'arn-smart-site-utilities-for-elementor' ),
			'dairy-free'  => __( 'Dairy-free', 'arn-smart-site-utilities-for-elementor' ),
			'spicy'       => __( 'Spicy', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * admin_init: adds the default terms once, for a user who may manage product terms.
	 *
	 * @return void
	 */
	public static function maybe_seed() {
		if ( (int) get_option( self::SEEDED, 0 ) >= self::SEED_VERSION || ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}
		self::seed();
	}

	/**
	 * Adds the default allergens and diets that no term carries the key of yet, then marks the
	 * list as added.
	 *
	 * @return int Terms added.
	 */
	public static function seed() {
		self::register();
		$added = 0;
		$lists = array(
			self::ALLERGEN => self::default_allergens(),
			self::DIET     => self::default_diets(),
		);
		foreach ( $lists as $taxonomy => $terms ) {
			foreach ( $terms as $key => $name ) {
				if ( null !== self::by_key( $taxonomy, $key ) ) {
					continue;
				}
				$made = wp_insert_term( $name, $taxonomy, array( 'slug' => $key ) );
				if ( is_wp_error( $made ) ) {
					continue;
				}
				update_term_meta( (int) $made['term_id'], self::META_KEY, $key );
				self::forget();
				$added++;
			}
		}
		update_option( self::SEEDED, self::SEED_VERSION, false );
		return $added;
	}

	/* Reading --------------------------------------------------------------------- */

	/**
	 * created_term: an allergen or diet added without a key takes its slug as key, a name whose
	 * slug gives no key the key of its name (name_key()).
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public static function created( $term_id, $tt_id, $taxonomy ) {
		if ( ! in_array( $taxonomy, array( self::ALLERGEN, self::DIET ), true ) || '' !== (string) get_term_meta( $term_id, self::META_KEY, true ) ) {
			return;
		}
		$term = get_term( $term_id, $taxonomy );
		if ( $term instanceof WP_Term ) {
			$key = self::clean_key( self::cut_slug( $term->slug ) );
			update_term_meta( $term_id, self::META_KEY, '' !== $key ? $key : self::name_key( $term->name ) );
		}
	}

	/**
	 * A slug as a key candidate: its first 40 characters.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	private static function cut_slug( $slug ) {
		return substr( rawurldecode( (string) $slug ), 0, 40 );
	}

	/**
	 * Drops the terms read by key in this request (a term was added, changed or removed).
	 *
	 * @return void
	 */
	public static function forget() {
		self::$keys = array();
	}

	/**
	 * The key of an allergen or diet term: its key meta, else its slug, else the key of its name
	 * (name_key()), which is kept as its key meta so that a later rename does not change it (a
	 * term made before name keys, or while the module was off). Never ''.
	 *
	 * @param WP_Term $term Term.
	 * @return string
	 */
	public static function key_of( WP_Term $term ) {
		$key = self::clean_key( get_term_meta( $term->term_id, self::META_KEY, true ) );
		if ( '' !== $key ) {
			return $key;
		}
		$key = self::clean_key( self::cut_slug( $term->slug ) );
		if ( '' !== $key ) {
			return $key;
		}
		$key = self::name_key( $term->name );
		update_term_meta( $term->term_id, self::META_KEY, $key );
		return $key;
	}

	/**
	 * Every allergen or diet term by key, in name order (memoised per request).
	 *
	 * @param string $taxonomy ALLERGEN or DIET.
	 * @return array<string,WP_Term>
	 */
	public static function all_by_key( $taxonomy ) {
		if ( isset( self::$keys[ $taxonomy ] ) ) {
			return self::$keys[ $taxonomy ];
		}
		$map   = array();
		$terms = taxonomy_exists( $taxonomy ) ? get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		) : array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$key = self::key_of( $term );
			if ( ! isset( $map[ $key ] ) ) {
				$map[ $key ] = $term;
			}
		}
		self::$keys[ $taxonomy ] = $map;
		return $map;
	}

	/**
	 * The allergen or diet term of a key.
	 *
	 * @param string $taxonomy ALLERGEN or DIET.
	 * @param string $key      Key.
	 * @return WP_Term|null
	 */
	public static function by_key( $taxonomy, $key ) {
		$map = self::all_by_key( $taxonomy );
		return isset( $map[ $key ] ) ? $map[ $key ] : null;
	}

	/**
	 * The allergen or diet terms of a product: key => term, in name order.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $taxonomy   ALLERGEN or DIET.
	 * @return array<string,WP_Term>
	 */
	public static function of_product( $product_id, $taxonomy ) {
		$terms = get_the_terms( $product_id, $taxonomy );
		$map   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$map[ self::key_of( $term ) ] = $term;
		}
		uasort(
			$map,
			static function ( $a, $b ) {
				return strcasecmp( $a->name, $b->name );
			}
		);
		return $map;
	}

	/**
	 * The menu terms under a parent (0: the menus), by their order and then by name.
	 *
	 * @param int $parent_id Parent term ID.
	 * @return WP_Term[]
	 */
	public static function children( $parent_id ) {
		$terms = taxonomy_exists( self::MENU ) ? get_terms(
			array(
				'taxonomy'   => self::MENU,
				'hide_empty' => false,
				'parent'     => (int) $parent_id,
			)
		) : array();
		$terms = is_array( $terms ) ? $terms : array();
		usort(
			$terms,
			static function ( $a, $b ) {
				$order = (int) get_term_meta( $a->term_id, self::META_ORDER, true ) - (int) get_term_meta( $b->term_id, self::META_ORDER, true );
				return 0 !== $order ? $order : strcasecmp( $a->name, $b->name );
			}
		);
		return $terms;
	}

	/**
	 * A menu term by its slug or ID.
	 *
	 * @param string|int $value Slug or ID.
	 * @return WP_Term|null
	 */
	public static function menu_term( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || ! taxonomy_exists( self::MENU ) ) {
			return null;
		}
		$term = ctype_digit( $value ) ? get_term( (int) $value, self::MENU ) : get_term_by( 'slug', sanitize_title( $value ), self::MENU );
		return $term instanceof WP_Term ? $term : null;
	}

	/* Term screens --------------------------------------------------------------- */

	/**
	 * {taxonomy}_add_form_fields: the module's fields on the "Add" form of a term screen.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public static function add_fields( $taxonomy ) {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		foreach ( self::fields( $taxonomy, null ) as $field ) {
			?>
			<div class="form-field">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
				<?php self::field_input( $field ); ?>
				<p class="description" id="<?php echo esc_attr( $field['id'] . '-help' ); ?>"><?php echo esc_html( $field['help'] ); ?></p>
			</div>
			<?php
		}
	}

	/**
	 * {taxonomy}_edit_form_fields: the module's fields on a term's edit screen.
	 *
	 * @param WP_Term $term     Term.
	 * @param string  $taxonomy Taxonomy.
	 * @return void
	 */
	public static function edit_fields( $term, $taxonomy ) {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		foreach ( self::fields( $taxonomy, $term ) as $field ) {
			?>
			<tr class="form-field">
				<th scope="row"><label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
				<td>
					<?php self::field_input( $field ); ?>
					<p class="description" id="<?php echo esc_attr( $field['id'] . '-help' ); ?>"><?php echo esc_html( $field['help'] ); ?></p>
				</td>
			</tr>
			<?php
		}
	}

	/**
	 * The term fields of a taxonomy with their values.
	 *
	 * @param string       $taxonomy Taxonomy.
	 * @param WP_Term|null $term     Term being edited; null on the "Add" form.
	 * @return array[] Each: id, name, label, help, type (text, number, textarea, readonly), value.
	 */
	private static function fields( $taxonomy, $term ) {
		$value = static function ( $key ) use ( $term ) {
			return $term instanceof WP_Term ? (string) get_term_meta( $term->term_id, $key, true ) : '';
		};
		if ( self::MENU === $taxonomy ) {
			return array(
				array(
					'id'    => 'arnsmesu-dn-note',
					'name'  => 'arnsmesu_dn_note',
					'label' => __( 'Note under the title', 'arn-smart-site-utilities-for-elementor' ),
					'help'  => __( 'Plain text shown under the menu or section title, for example “All pizzas can be made gluten-free”. At most 200 characters.', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'textarea',
					'value' => $value( self::META_NOTE ),
				),
				array(
					'id'    => 'arnsmesu-dn-order',
					'name'  => 'arnsmesu_dn_order',
					'label' => __( 'Order', 'arn-smart-site-utilities-for-elementor' ),
					'help'  => __( 'Lower numbers come first. The Menu screen under Products changes it with its arrows.', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'value' => $value( self::META_ORDER ),
				),
				array(
					'id'    => 'arnsmesu-dn-image',
					'name'  => 'arnsmesu_dn_image',
					'label' => __( 'Image ID', 'arn-smart-site-utilities-for-elementor' ),
					'help'  => __( 'The ID of an image of the Media Library, shown with the title when the menu shows images. Empty: no image.', 'arn-smart-site-utilities-for-elementor' ),
					'type'  => 'number',
					'value' => '0' === $value( self::META_IMAGE ) ? '' : $value( self::META_IMAGE ),
				),
			);
		}
		$fields = array(
			array(
				'id'    => 'arnsmesu-dn-icon',
				'name'  => 'arnsmesu_dn_icon',
				'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
				'help'  => __( 'The ID of an icon of the ARN icon library: the part after “arn-icon-” in its class in the Elementor icon picker. It is shown next to the name, never instead of it. Empty: no icon.', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => 'text',
				'value' => $value( self::META_ICON ),
			),
		);
		if ( $term instanceof WP_Term ) {
			$fields[] = array(
				'id'    => 'arnsmesu-dn-key',
				'name'  => '',
				'label' => __( 'Key', 'arn-smart-site-utilities-for-elementor' ),
				'help'  => __( 'Imports and demo content find this term by its key, also after it is renamed or translated.', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => 'readonly',
				'value' => self::key_of( $term ),
			);
		}
		return $fields;
	}

	/**
	 * One term field input.
	 *
	 * @param array $field Field (fields()).
	 * @return void
	 */
	private static function field_input( array $field ) {
		$describedby = $field['id'] . '-help';
		switch ( $field['type'] ) {
			case 'textarea':
				?>
				<textarea id="<?php echo esc_attr( $field['id'] ); ?>" name="<?php echo esc_attr( $field['name'] ); ?>" rows="3" maxlength="<?php echo esc_attr( (string) self::NOTE_MAX ); ?>" aria-describedby="<?php echo esc_attr( $describedby ); ?>"><?php echo esc_textarea( $field['value'] ); ?></textarea>
				<?php
				break;
			case 'readonly':
				?>
				<input type="text" id="<?php echo esc_attr( $field['id'] ); ?>" value="<?php echo esc_attr( $field['value'] ); ?>" readonly dir="ltr" aria-describedby="<?php echo esc_attr( $describedby ); ?>">
				<?php
				break;
			default:
				?>
				<input type="<?php echo esc_attr( $field['type'] ); ?>" id="<?php echo esc_attr( $field['id'] ); ?>" name="<?php echo esc_attr( $field['name'] ); ?>" value="<?php echo esc_attr( $field['value'] ); ?>" dir="ltr" aria-describedby="<?php echo esc_attr( $describedby ); ?>">
				<?php
		}
	}

	/**
	 * created_{taxonomy} and edited_{taxonomy}: saves the term fields of the module's own form
	 * (its nonce, a user who may manage product terms).
	 *
	 * @param int $term_id Term ID.
	 * @return void
	 */
	public static function save_fields( $term_id ) {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) || ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}
		$term = get_term( (int) $term_id );
		if ( ! $term instanceof WP_Term ) {
			return;
		}
		$posted = array(
			'arnsmesu_dn_note'  => self::META_NOTE,
			'arnsmesu_dn_order' => self::META_ORDER,
			'arnsmesu_dn_image' => self::META_IMAGE,
			'arnsmesu_dn_icon'  => self::META_ICON,
		);
		$allowed = self::MENU === $term->taxonomy ? array( self::META_NOTE, self::META_ORDER, self::META_IMAGE ) : array( self::META_ICON );
		foreach ( $posted as $field => $meta_key ) {
			if ( ! in_array( $meta_key, $allowed, true ) || ! isset( $_POST[ $field ] ) ) {
				continue;
			}
			// The registered sanitize callback of the key cleans the value (clean_note(), clean_order(), clean_image(), clean_icon()).
			$raw = sanitize_textarea_field( wp_unslash( $_POST[ $field ] ) );
			if ( '' === trim( $raw ) ) {
				delete_term_meta( $term->term_id, $meta_key );
			} else {
				update_term_meta( $term->term_id, $meta_key, $raw );
			}
		}
	}
}
