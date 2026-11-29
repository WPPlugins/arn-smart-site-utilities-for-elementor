<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): the option groups of a dish and their checks.
 *
 * Product meta (registered while the module runs; not in REST):
 *   _arnvx_dn_options      JSON {"groups":[{"id","name","type":"single|multi","required","min",
 *                          "max","choices":[{"id","name","price","sold_out","default",
 *                          "allergens":[allergen keys]}]}]} — at most 20 groups of at most 30
 *                          choices, names of at most 80 characters, prices of 0 or more in the
 *                          store's decimals, IDs of 1–20 lower-case letters, digits and "-"
 *                          that stay when the groups are edited;
 *   _arnvx_dn_may_contain  allergen term IDs of traces ("May contain").
 * A variation uses the groups of its parent product.
 *
 * Rules of a group: "single" is one choice (min 1 when required, else 0; max 1); "multi" is
 * min to max choices (max 0: any number); a group that is not required has min 0. A required
 * group without a default is chosen by the guest.
 *
 * validate() is the one check of a guest's choices (the menu page's REST route and the classic
 * product form): it returns the cleaned choices, group ID => choice IDs, or a WP_Error. Prices
 * are never read from a request: price_of() adds the current prices of the chosen options.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Options {

	/** Product meta: option groups (JSON). */
	const META = '_arnvx_dn_options';

	/** Product meta: allergen term IDs of traces. */
	const META_MAY_CONTAIN = '_arnvx_dn_may_contain';

	/** Most groups of a dish. */
	const MAX_GROUPS = 20;

	/** Most choices of a group. */
	const MAX_CHOICES = 30;

	/** Longest group or choice name. */
	const NAME_MAX = 80;

	/** Longest group or choice ID. */
	const ID_MAX = 20;

	/** @var array<int,array> Groups read in this request, by product ID (groups()). */
	private static $groups = array();

	/**
	 * While the module runs: the product meta.
	 *
	 * @return void
	 */
	public static function boot() {
		$auth = array( __CLASS__, 'can_edit_meta' );
		register_post_meta(
			'product',
			self::META,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_meta' ),
				'auth_callback'     => $auth,
			)
		);
		register_post_meta(
			'product',
			self::META_MAY_CONTAIN,
			array(
				'type'              => 'array',
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => array( __CLASS__, 'sanitize_may_contain' ),
				'auth_callback'     => $auth,
			)
		);
		add_action( 'updated_post_meta', array( __CLASS__, 'forget' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'forget' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'forget' ), 10, 3 );
	}

	/**
	 * auth_callback of the product meta: users who may edit the product.
	 *
	 * @param bool   $allowed  Whether the user may.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Product ID.
	 * @param int    $user_id  User ID.
	 * @return bool
	 */
	public static function can_edit_meta( $allowed, $meta_key, $post_id, $user_id ) {
		return user_can( (int) $user_id, 'edit_post', (int) $post_id );
	}

	/**
	 * Drops the groups read in this request when a product's groups change.
	 *
	 * @param int|int[] $meta_ids  Meta IDs.
	 * @param int       $object_id Product ID.
	 * @param string    $meta_key  Meta key.
	 * @return void
	 */
	public static function forget( $meta_ids, $object_id, $meta_key ) {
		if ( self::META === $meta_key ) {
			unset( self::$groups[ (int) $object_id ] );
		}
	}

	/* Cleaning ------------------------------------------------------------------- */

	/**
	 * sanitize_callback of _arnvx_dn_options: the cleaned groups as JSON.
	 *
	 * @param mixed $value JSON or array.
	 * @return string
	 */
	public static function sanitize_meta( $value ) {
		$clean = self::sanitize( $value );
		return (string) wp_json_encode( $clean, JSON_UNESCAPED_UNICODE );
	}

	/**
	 * sanitize_callback of _arnvx_dn_may_contain: existing allergen term IDs, once each.
	 *
	 * @param mixed $value Term IDs.
	 * @return int[]
	 */
	public static function sanitize_may_contain( $value ) {
		$ids = array();
		foreach ( is_array( $value ) ? $value : array() as $id ) {
			$id   = is_scalar( $id ) ? absint( $id ) : 0;
			$term = $id > 0 ? get_term( $id, ARNSMESU_Dining_Terms::ALLERGEN ) : null;
			if ( $term instanceof WP_Term && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Cleans option groups (the editor's JSON, the meta, an import). Groups without a name or
	 * without a choice are dropped, and so are groups and choices over the limits.
	 *
	 * @param mixed $raw     JSON or array.
	 * @param int   $dropped Set to the number of groups dropped.
	 * @return array array( 'groups' => list of groups ).
	 */
	public static function sanitize( $raw, &$dropped = 0 ) {
		$dropped = 0;
		if ( is_string( $raw ) ) {
			$raw = '' !== trim( $raw ) ? json_decode( $raw, true, 8 ) : array();
		}
		$raw_groups = is_array( $raw ) && isset( $raw['groups'] ) && is_array( $raw['groups'] ) ? array_values( $raw['groups'] ) : array();
		$groups     = array();
		$group_ids  = array();
		$choice_ids = array();

		foreach ( $raw_groups as $raw_group ) {
			$group = is_array( $raw_group ) && count( $groups ) < self::MAX_GROUPS ? self::sanitize_group( $raw_group, $group_ids, $choice_ids ) : null;
			if ( null === $group ) {
				$dropped++;
				continue;
			}
			$groups[] = $group;
		}
		return array( 'groups' => $groups );
	}

	/**
	 * Cleans one group; null when it has no name or no choice.
	 *
	 * @param array    $raw        Raw group.
	 * @param string[] $group_ids  Group IDs used so far (updated).
	 * @param string[] $choice_ids Choice IDs used so far (updated).
	 * @return array|null
	 */
	private static function sanitize_group( array $raw, array &$group_ids, array &$choice_ids ) {
		$name = self::clean_name( isset( $raw['name'] ) ? $raw['name'] : '' );
		if ( '' === $name ) {
			return null;
		}
		$choices = array();
		$used    = $choice_ids;
		foreach ( isset( $raw['choices'] ) && is_array( $raw['choices'] ) ? array_values( $raw['choices'] ) : array() as $raw_choice ) {
			if ( ! is_array( $raw_choice ) || count( $choices ) >= self::MAX_CHOICES ) {
				continue;
			}
			$choice_name = self::clean_name( isset( $raw_choice['name'] ) ? $raw_choice['name'] : '' );
			if ( '' === $choice_name ) {
				continue;
			}
			$id        = self::unique_id( isset( $raw_choice['id'] ) ? $raw_choice['id'] : '', $choice_name, 'c', $used );
			$used[]    = $id;
			$choices[] = array(
				'id'        => $id,
				'name'      => $choice_name,
				'price'     => self::clean_price( isset( $raw_choice['price'] ) ? $raw_choice['price'] : '0' ),
				'sold_out'  => ! empty( $raw_choice['sold_out'] ),
				'default'   => ! empty( $raw_choice['default'] ),
				'allergens' => self::clean_keys( isset( $raw_choice['allergens'] ) ? $raw_choice['allergens'] : array() ),
			);
		}
		if ( array() === $choices ) {
			return null;
		}
		$choice_ids = $used;

		$id          = self::unique_id( isset( $raw['id'] ) ? $raw['id'] : '', $name, 'g', $group_ids );
		$group_ids[] = $id;
		$type        = isset( $raw['type'] ) && 'multi' === $raw['type'] ? 'multi' : 'single';
		$required    = ! empty( $raw['required'] );
		$count       = count( $choices );
		if ( 'single' === $type ) {
			$min = $required ? 1 : 0;
			$max = 1;
		} else {
			$min = $required ? max( 1, min( $count, self::whole( isset( $raw['min'] ) ? $raw['min'] : 1 ) ) ) : 0;
			$max = min( $count, self::whole( isset( $raw['max'] ) ? $raw['max'] : 0 ) );
			if ( $max > 0 && $max < $min ) {
				$max = $min;
			}
		}

		// Defaults: one in a single group, at most max in a multi group.
		$defaults = 0;
		$limit    = $max > 0 ? $max : $count;
		foreach ( $choices as $index => $choice ) {
			if ( ! $choice['default'] ) {
				continue;
			}
			if ( $defaults >= $limit ) {
				$choices[ $index ]['default'] = false;
				continue;
			}
			$defaults++;
		}

		return array(
			'id'       => $id,
			'name'     => $name,
			'type'     => $type,
			'required' => $required,
			'min'      => $min,
			'max'      => $max,
			'choices'  => $choices,
		);
	}

	/**
	 * A group or choice name: plain text, at most NAME_MAX characters.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function clean_name( $value ) {
		return is_scalar( $value ) ? trim( ARNSMESU_Dining::cut( sanitize_text_field( (string) $value ), self::NAME_MAX ) ) : '';
	}

	/**
	 * A price of 0 or more in the store's decimals, as a decimal string ("1.50").
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_price( $value ) {
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		$number   = is_scalar( $value ) && function_exists( 'wc_format_decimal' ) ? wc_format_decimal( (string) $value ) : ( is_scalar( $value ) ? (string) $value : '' );
		$number   = is_numeric( $number ) ? max( 0, (float) $number ) : 0;
		return number_format( $number, $decimals, '.', '' );
	}

	/**
	 * Allergen keys of a choice, once each.
	 *
	 * @param mixed $value Keys (list or comma separated).
	 * @return string[]
	 */
	private static function clean_keys( $value ) {
		$keys = array();
		foreach ( is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' ) as $key ) {
			$key = ARNSMESU_Dining_Terms::clean_key( $key );
			if ( '' !== $key && ! in_array( $key, $keys, true ) ) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	/**
	 * A whole number of 0 or more.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	private static function whole( $value ) {
		return is_numeric( $value ) ? max( 0, (int) $value ) : 0;
	}

	/**
	 * An ID that is valid and not used yet: the given one, else one made from the name.
	 *
	 * @param mixed    $given  Submitted ID.
	 * @param string   $name   Name.
	 * @param string   $prefix Base when the name gives none.
	 * @param string[] $used   IDs used so far.
	 * @return string
	 */
	private static function unique_id( $given, $name, $prefix, array $used ) {
		$given = is_scalar( $given ) ? (string) $given : '';
		if ( 1 === preg_match( '/^[a-z0-9-]{1,' . self::ID_MAX . '}$/', $given ) && ! in_array( $given, $used, true ) ) {
			return $given;
		}
		$base = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $name ) ) ), '-' );
		$base = '' !== $base ? $base : $prefix;
		$id   = substr( $base, 0, self::ID_MAX );
		$n    = 2;
		while ( in_array( $id, $used, true ) ) {
			$suffix = '-' . $n;
			$id     = rtrim( substr( $base, 0, self::ID_MAX - strlen( $suffix ) ), '-' ) . $suffix;
			$n++;
		}
		return $id;
	}

	/* Reading --------------------------------------------------------------------- */

	/**
	 * The product whose groups a product uses: a variation's parent, else the product.
	 *
	 * @param WC_Product|int $product Product or ID.
	 * @return int
	 */
	public static function owner_id( $product ) {
		$product = is_numeric( $product ) ? wc_get_product( (int) $product ) : $product;
		if ( ! $product instanceof WC_Product ) {
			return 0;
		}
		return $product->get_parent_id() > 0 && $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
	}

	/**
	 * The option groups of a dish (its parent's for a variation), cleaned (memoised).
	 *
	 * @param WC_Product|int $product Product or ID.
	 * @return array[]
	 */
	public static function groups( $product ) {
		$id = self::owner_id( $product );
		if ( $id < 1 ) {
			return array();
		}
		if ( ! isset( self::$groups[ $id ] ) ) {
			$clean               = self::sanitize( (string) get_post_meta( $id, self::META, true ) );
			self::$groups[ $id ] = $clean['groups'];
		}
		return self::$groups[ $id ];
	}

	/**
	 * Whether the guest picks options for a dish: the setting is on and it has groups.
	 *
	 * @param WC_Product|int $product Product or ID.
	 * @return bool
	 */
	public static function has_options( $product ) {
		return ! empty( ARNSMESU_Dining::setting( 'options' ) ) && array() !== self::groups( $product );
	}

	/**
	 * Allergen keys of the choices of a dish, once each.
	 *
	 * @param WC_Product|int $product Product or ID.
	 * @return string[]
	 */
	public static function choice_allergens( $product ) {
		$keys = array();
		foreach ( self::groups( $product ) as $group ) {
			foreach ( $group['choices'] as $choice ) {
				$keys = array_merge( $keys, $choice['allergens'] );
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * Allergen terms of traces of a dish, in name order.
	 *
	 * @param int $product_id Product ID.
	 * @return WP_Term[]
	 */
	public static function may_contain( $product_id ) {
		$ids   = get_post_meta( $product_id, self::META_MAY_CONTAIN, true );
		$terms = array();
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$term = get_term( absint( $id ), ARNSMESU_Dining_Terms::ALLERGEN );
			if ( $term instanceof WP_Term ) {
				$terms[] = $term;
			}
		}
		usort(
			$terms,
			static function ( $a, $b ) {
				return strcasecmp( $a->name, $b->name );
			}
		);
		return $terms;
	}

	/* Checks ------------------------------------------------------------------------ */

	/**
	 * Checks a guest's choices for a dish. Every group's rules are applied; an unknown group or
	 * choice, a sold-out choice and too few or too many choices are refused.
	 *
	 * @param WC_Product|int $product Product (or its variation) or ID.
	 * @param mixed          $choices Group ID => choice ID or choice IDs.
	 * @return array|WP_Error Group ID => choice IDs (groups with a choice only, in the dish's order).
	 */
	public static function validate( $product, $choices ) {
		$groups  = self::groups( $product );
		$choices = is_array( $choices ) ? $choices : array();
		$by_id   = array();
		foreach ( $groups as $group ) {
			$by_id[ $group['id'] ] = $group;
		}
		foreach ( array_keys( $choices ) as $group_id ) {
			if ( ! isset( $by_id[ (string) $group_id ] ) ) {
				return new WP_Error( 'arnsmesu_dn_choice', __( 'One of your choices is no longer available. Please choose again.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 400 ) );
			}
		}

		$clean = array();
		foreach ( $groups as $group ) {
			$picked = isset( $choices[ $group['id'] ] ) ? (array) $choices[ $group['id'] ] : array();
			$ids    = array();
			foreach ( $picked as $choice_id ) {
				$choice_id = is_scalar( $choice_id ) ? (string) $choice_id : '';
				if ( '' === $choice_id ) {
					// "No thanks" of a single group that is not required.
					continue;
				}
				$choice = self::choice( $group, $choice_id );
				if ( null === $choice ) {
					return new WP_Error( 'arnsmesu_dn_choice', __( 'One of your choices is no longer available. Please choose again.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 400 ) );
				}
				if ( $choice['sold_out'] ) {
					return new WP_Error(
						'arnsmesu_dn_sold_out',
						/* translators: %s: name of a choice, e.g. Bacon. */
						sprintf( __( '%s is sold out. Please choose something else.', 'arn-smart-site-utilities-for-elementor' ), $choice['name'] ),
						array( 'status' => 400 )
					);
				}
				if ( ! in_array( $choice_id, $ids, true ) ) {
					$ids[] = $choice_id;
				}
			}
			$count = count( $ids );
			if ( $count < $group['min'] || ( $group['max'] > 0 && $count > $group['max'] ) ) {
				return new WP_Error( 'arnsmesu_dn_rule', self::rule_error( $group ), array( 'status' => 400 ) );
			}
			if ( $count > 0 ) {
				// The dish's order of choices, whatever order they came in.
				$ordered = array();
				foreach ( $group['choices'] as $choice ) {
					if ( in_array( $choice['id'], $ids, true ) ) {
						$ordered[] = $choice['id'];
					}
				}
				$clean[ $group['id'] ] = $ordered;
			}
		}
		return $clean;
	}

	/**
	 * A choice of a group by ID.
	 *
	 * @param array  $group     Group.
	 * @param string $choice_id Choice ID.
	 * @return array|null
	 */
	private static function choice( array $group, $choice_id ) {
		foreach ( $group['choices'] as $choice ) {
			if ( $choice['id'] === $choice_id ) {
				return $choice;
			}
		}
		return null;
	}

	/**
	 * The chosen options of cleaned choices with their current names and prices; null when a
	 * group or choice no longer exists or a choice is sold out.
	 *
	 * @param WC_Product|int $product Product or ID.
	 * @param array          $choices Group ID => choice IDs (validate()).
	 * @return array[]|null Each: group (ID), group_name, choices (each: id, name, price).
	 */
	public static function resolve( $product, array $choices ) {
		$lines = array();
		foreach ( self::groups( $product ) as $group ) {
			if ( empty( $choices[ $group['id'] ] ) ) {
				continue;
			}
			$picked = array();
			foreach ( (array) $choices[ $group['id'] ] as $choice_id ) {
				$choice = self::choice( $group, (string) $choice_id );
				if ( null === $choice || $choice['sold_out'] ) {
					return null;
				}
				$picked[] = array(
					'id'    => $choice['id'],
					'name'  => $choice['name'],
					'price' => $choice['price'],
				);
			}
			$lines[] = array(
				'group'      => $group['id'],
				'group_name' => $group['name'],
				'choices'    => $picked,
			);
			unset( $choices[ $group['id'] ] );
		}
		// A group that is no longer there.
		return array() === array_filter( $choices ) ? $lines : null;
	}

	/**
	 * The extra price of resolved choices (resolve()).
	 *
	 * @param array[] $lines Resolved choices.
	 * @return float
	 */
	public static function extras( array $lines ) {
		$total = 0.0;
		foreach ( $lines as $line ) {
			foreach ( $line['choices'] as $choice ) {
				$total += (float) $choice['price'];
			}
		}
		return $total;
	}

	/**
	 * The guest-facing rule of a group ("Choose 1.", "Choose up to 3.").
	 *
	 * @param array $group Group.
	 * @return string
	 */
	public static function rule_text( array $group ) {
		$min = (int) $group['min'];
		$max = (int) $group['max'];
		if ( 'single' === $group['type'] ) {
			return $min > 0 ? __( 'Choose 1.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Optional, choose 1.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $min > 0 && $min === $max ) {
			/* translators: %d: number of choices. */
			return sprintf( _n( 'Choose %d.', 'Choose %d.', $min, 'arn-smart-site-utilities-for-elementor' ), $min );
		}
		if ( $min > 0 && $max > 0 ) {
			/* translators: 1: fewest choices, 2: most choices. */
			return sprintf( __( 'Choose %1$d to %2$d.', 'arn-smart-site-utilities-for-elementor' ), $min, $max );
		}
		if ( $min > 0 ) {
			/* translators: %d: fewest choices. */
			return sprintf( _n( 'Choose at least %d.', 'Choose at least %d.', $min, 'arn-smart-site-utilities-for-elementor' ), $min );
		}
		if ( $max > 0 ) {
			/* translators: %d: most choices. */
			return sprintf( _n( 'Optional, choose up to %d.', 'Optional, choose up to %d.', $max, 'arn-smart-site-utilities-for-elementor' ), $max );
		}
		return __( 'Optional, choose any.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The message of a group whose rule was not kept.
	 *
	 * @param array $group Group.
	 * @return string
	 */
	public static function rule_error( array $group ) {
		/* translators: 1: group name, e.g. Extras, 2: its rule, e.g. Choose 1. */
		return sprintf( __( '%1$s: %2$s', 'arn-smart-site-utilities-for-elementor' ), $group['name'], self::rule_text( $group ) );
	}

	/* Note -------------------------------------------------------------------------- */

	/**
	 * A guest's note for a dish: plain text of at most note_max characters, with shortcode
	 * brackets made inert; '' while notes are off.
	 *
	 * @param mixed $raw Submitted note.
	 * @return string
	 */
	public static function clean_note( $raw ) {
		if ( empty( ARNSMESU_Dining::setting( 'notes' ) ) || ! is_scalar( $raw ) ) {
			return '';
		}
		$note = trim( sanitize_textarea_field( (string) $raw ) );
		$note = ARNSMESU_Dining::cut( $note, max( 1, (int) ARNSMESU_Dining::setting( 'note_max' ) ) );
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $note );
	}

	/* Prices ------------------------------------------------------------------------ */

	/**
	 * A price as plain text in the store's format ("$1.50").
	 *
	 * @param float|string $amount Amount.
	 * @return string
	 */
	public static function plain_price( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' );
	}
}
