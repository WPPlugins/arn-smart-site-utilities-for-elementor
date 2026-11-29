<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f5): the menus, sections and dishes of a demo
 * (ARNSMESU_Dining_Demo).
 *
 * - Menus and sections: the data's arnvx_menu terms (a top term is a menu, a child term its
 *   section). A term the site has with the same slug is used as it is; a term made here is
 *   marked for Undo setup (ARNSMESU_Setup_Demo::mark_term()) and gets its order and its note (the
 *   data's description: in this plugin the serving hours are words).
 * - Dishes: published WooCommerce products, simple or variable (one custom attribute, a
 *   variation for each value, the data's default chosen), in stock unless the data says sold out,
 *   in the data's order; their menus and sections, their allergens and diets by key (the
 *   module's default terms are assigned, never made; a key the site does not have is left out
 *   with a note), their option groups (a group named by key is copied from
 *   dining_settings.option_groups; a choice's "label" is its name, its allergen keys go with it).
 *   A dish carries its demo key ("<demo>:<data id>", written last) and is remembered as a sample
 *   record, and so are its variations (key "<demo>:<data id>:variation-<n>"): Undo setup deletes
 *   them. Its image waits for the demo
 *   media pack like a record's featured image (ARNSMESU_Setup_Demo::MEDIA_META,
 *   ARNSMESU_Setup_Demo_Media::swap()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Demo_Menu {

	/** Allergen keys of the demo plans that the module names otherwise. */
	const ALLERGEN_KEYS = array(
		'soy' => 'soybeans',
	);

	/* Menus and sections --------------------------------------------------------------- */

	/**
	 * The data's menus and sections: slug => term ID (made, or the site's own).
	 *
	 * @param array $plan ARNSMESU_Dining_Demo::plan().
	 * @return array<string,int>
	 */
	public static function terms( array $plan ) {
		$ids  = array();
		$made = 0;
		foreach ( $plan['menus'] as $term ) {
			$slug = isset( $term['slug'] ) ? sanitize_title( (string) $term['slug'] ) : '';
			$name = isset( $term['name'] ) ? trim( (string) $term['name'] ) : '';
			if ( '' === $slug || '' === $name ) {
				continue;
			}
			$found = ARNSMESU_Setup_Demo::term_id_for( ARNSMESU_Dining_Terms::MENU, $slug );
			if ( $found ) {
				$ids[ $slug ] = $found;
				continue;
			}
			$parent = isset( $term['parent'], $ids[ sanitize_title( (string) $term['parent'] ) ] ) ? $ids[ sanitize_title( (string) $term['parent'] ) ] : 0;
			$result = wp_insert_term(
				$name,
				ARNSMESU_Dining_Terms::MENU,
				array(
					'slug'   => $slug,
					'parent' => $parent,
				)
			);
			if ( is_wp_error( $result ) ) {
				/* translators: 1: menu or section name, 2: why it was not added. */
				ARNSMESU_Setup_Demo::note( sprintf( __( 'The menu "%1$s" was not added: %2$s', 'arn-smart-site-utilities-for-elementor' ), $name, $result->get_error_message() ) );
				continue;
			}
			$term_id = (int) $result['term_id'];
			ARNSMESU_Setup_Demo::mark_term( $term_id );
			update_term_meta( $term_id, ARNSMESU_Dining_Terms::META_ORDER, isset( $term['order'] ) ? (int) $term['order'] : 0 );
			if ( isset( $term['description'] ) && is_string( $term['description'] ) && '' !== $term['description'] ) {
				update_term_meta( $term_id, ARNSMESU_Dining_Terms::META_NOTE, $term['description'] );
			}
			$ids[ $slug ] = $term_id;
			++$made;
		}
		if ( $made ) {
			/* translators: %d: number of menus and sections. */
			ARNSMESU_Setup_Demo::note( sprintf( _n( '%d menu or section added.', '%d menus and sections added.', $made, 'arn-smart-site-utilities-for-elementor' ), $made ) );
		}

		return $ids;
	}

	/* Dishes ------------------------------------------------------------------------------ */

	/**
	 * The data's dishes: those the demo has not made yet are made.
	 *
	 * @param array $plan    ARNSMESU_Dining_Demo::plan().
	 * @param array $terms   Menu term IDs by slug (terms()).
	 * @param array $context Step context.
	 * @return int|WP_Error Dishes made.
	 */
	public static function dishes( array $plan, array $terms, array $context ) {
		$shared  = isset( $plan['settings']['option_groups'] ) && is_array( $plan['settings']['option_groups'] ) ? $plan['settings']['option_groups'] : array();
		$missing = array();
		$made    = 0;
		foreach ( $plan['dishes'] as $index => $dish ) {
			if ( empty( $dish['id'] ) || empty( $dish['name'] ) || ARNSMESU_Setup_Demo::post_id_for( $context['demo'], (string) $dish['id'] ) ) {
				continue;
			}
			$made_id = self::dish( $dish, $index, $context['demo'] );
			if ( is_wp_error( $made_id ) ) {
				return $made_id;
			}
			$menus = array();
			foreach ( isset( $dish['menu'] ) ? (array) $dish['menu'] : array() as $slug ) {
				if ( isset( $terms[ sanitize_title( (string) $slug ) ] ) ) {
					$menus[] = $terms[ sanitize_title( (string) $slug ) ];
				}
			}
			wp_set_object_terms( $made_id, $menus, ARNSMESU_Dining_Terms::MENU );
			foreach ( array(
				ARNSMESU_Dining_Terms::ALLERGEN => 'allergens',
				ARNSMESU_Dining_Terms::DIET     => 'diets',
			) as $taxonomy => $field ) {
				$ids = array();
				foreach ( self::keys( isset( $dish[ $field ] ) ? $dish[ $field ] : array() ) as $key ) {
					$term = ARNSMESU_Dining_Terms::by_key( $taxonomy, $key );
					if ( $term ) {
						$ids[] = (int) $term->term_id;
					} else {
						$missing[ $key ] = $key;
					}
				}
				wp_set_object_terms( $made_id, $ids, $taxonomy );
			}
			$groups = self::option_groups( isset( $dish['options'] ) ? $dish['options'] : array(), $shared );
			if ( $groups['groups'] ) {
				update_post_meta( $made_id, ARNSMESU_Dining_Options::META, wp_slash( (string) wp_json_encode( $groups, JSON_UNESCAPED_UNICODE ) ) );
			}
			// Last: the dish is complete.
			ARNSMESU_Setup_Demo::set_key( $made_id, $context['demo'], (string) $dish['id'] );
			++$made;
		}
		if ( $missing ) {
			/* translators: %s: allergen and diet keys. */
			ARNSMESU_Setup_Demo::note( sprintf( __( 'These allergens and diets are not on the site, so the dishes do not show them: %s. Add them in Menu & Orders, then mark the dishes.', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $missing ) ) );
		}
		if ( $made ) {
			/* translators: %d: number of dishes. */
			ARNSMESU_Setup_Demo::note( sprintf( _n( '%d dish added to the menu. Check its allergens against your own recipe before you publish it.', '%d dishes added to the menu. Check their allergens against your own recipes before you publish them.', $made, 'arn-smart-site-utilities-for-elementor' ), $made ) );
		}

		return $made;
	}

	/**
	 * One WooCommerce product of a dish of the data, remembered for Undo setup with its variations.
	 *
	 * @param array  $dish  Dish of the data.
	 * @param int    $index Its place in the data (menu order).
	 * @param string $demo  Demo ID.
	 * @return int|WP_Error Product ID.
	 */
	private static function dish( array $dish, $index, $demo ) {
		$variable = isset( $dish['type'] ) && 'variable' === $dish['type'] && ! empty( $dish['variations'] ) && is_array( $dish['variations'] );
		$product  = $variable ? new WC_Product_Variable() : new WC_Product_Simple();
		$id       = (string) $dish['id'];
		$slug     = false !== strpos( $id, '-' ) ? substr( $id, strpos( $id, '-' ) + 1 ) : $id;
		$product->set_name( (string) $dish['name'] );
		$product->set_slug( sanitize_title( $slug ) );
		$product->set_status( 'publish' );
		$product->set_short_description( isset( $dish['short_description'] ) ? (string) $dish['short_description'] : '' );
		$product->set_menu_order( (int) $index );
		if ( isset( $dish['stock'] ) && 'outofstock' === $dish['stock'] ) {
			$product->set_stock_status( 'outofstock' );
		}
		$attribute = '';
		if ( $variable ) {
			$attribute = isset( $dish['attribute'] ) && '' !== trim( (string) $dish['attribute'] ) ? trim( (string) $dish['attribute'] ) : __( 'Size', 'arn-smart-site-utilities-for-elementor' );
			$values    = array();
			foreach ( $dish['variations'] as $variation ) {
				if ( is_array( $variation ) && isset( $variation['value'] ) && '' !== trim( (string) $variation['value'] ) ) {
					$values[] = trim( (string) $variation['value'] );
				}
			}
			$item = new WC_Product_Attribute();
			$item->set_name( $attribute );
			$item->set_options( $values );
			$item->set_visible( true );
			$item->set_variation( true );
			$product->set_attributes( array( $item ) );
			if ( isset( $dish['default_variation'] ) && in_array( (string) $dish['default_variation'], $values, true ) ) {
				$product->set_default_attributes( array( sanitize_title( $attribute ) => (string) $dish['default_variation'] ) );
			}
		} else {
			$product->set_regular_price( wc_format_decimal( isset( $dish['price'] ) ? (string) $dish['price'] : '0' ) );
		}
		$image = isset( $dish['image'] ) && is_string( $dish['image'] ) ? $dish['image'] : '';
		$media = array(
			'thumbnail' => array(
				'images' => '' !== $image ? array( $image ) : array(),
				'value'  => '' !== $image ? ARNSMESU_Setup_Demo::image_for( $image ) : 0,
			),
			'fields'    => array(),
		);
		if ( $media['thumbnail']['value'] ) {
			$product->set_image_id( $media['thumbnail']['value'] );
		}
		$product_id = $product->save();
		if ( ! $product_id ) {
			/* translators: %s: dish name. */
			return new WP_Error( 'arnsmesu_dn_demo_dish', sprintf( __( 'The dish "%s" could not be added. Apply again; nothing is added twice.', 'arn-smart-site-utilities-for-elementor' ), (string) $dish['name'] ) );
		}
		ARNSMESU_Setup_Demo::remember( ARNSMESU_Setup_Demo::KIND_RECORDS, $product_id );
		update_post_meta( $product_id, ARNSMESU_Setup_Demo::MEDIA_META, $media );
		if ( $variable ) {
			foreach ( array_values( $dish['variations'] ) as $position => $row ) {
				if ( ! is_array( $row ) || ! isset( $row['value'] ) || '' === trim( (string) $row['value'] ) ) {
					continue;
				}
				$variation = new WC_Product_Variation();
				$variation->set_parent_id( $product_id );
				$variation->set_attributes( array( sanitize_title( $attribute ) => trim( (string) $row['value'] ) ) );
				$variation->set_regular_price( wc_format_decimal( isset( $row['price'] ) ? (string) $row['price'] : '0' ) );
				$variation->set_menu_order( $position );
				$variation->set_status( 'publish' );
				$variation_id = $variation->save();
				if ( $variation_id ) {
					ARNSMESU_Setup_Demo::remember( ARNSMESU_Setup_Demo::KIND_RECORDS, $variation_id );
					// A record without its key is taken for one a stopped run left half made.
					ARNSMESU_Setup_Demo::set_key( $variation_id, $demo, $id . ':variation-' . ( $position + 1 ) );
				}
			}
			WC_Product_Variable::sync( $product_id );
		}

		return (int) $product_id;
	}

	/**
	 * The allergen or diet keys of a list of the data in the module's names.
	 *
	 * @param mixed $keys Keys of the data.
	 * @return string[]
	 */
	public static function keys( $keys ) {
		$clean = array();
		foreach ( is_array( $keys ) ? $keys : array() as $key ) {
			$key = ARNSMESU_Dining_Terms::clean_key( $key );
			$key = isset( self::ALLERGEN_KEYS[ $key ] ) ? self::ALLERGEN_KEYS[ $key ] : $key;
			if ( '' !== $key ) {
				$clean[ $key ] = $key;
			}
		}

		return array_values( $clean );
	}

	/**
	 * The option groups of a dish as the module stores them (ARNSMESU_Dining_Options).
	 *
	 * @param mixed $options Options of the data: groups, or keys of shared groups.
	 * @param array $shared  dining_settings.option_groups: key => group.
	 * @return array{groups:array}
	 */
	private static function option_groups( $options, array $shared ) {
		$groups = array();
		foreach ( is_array( $options ) ? $options : array() as $group ) {
			if ( is_string( $group ) ) {
				$group = isset( $shared[ $group ] ) ? $shared[ $group ] : null;
			}
			if ( ! is_array( $group ) || empty( $group['choices'] ) || ! is_array( $group['choices'] ) ) {
				continue;
			}
			$choices = array();
			foreach ( $group['choices'] as $choice ) {
				if ( ! is_array( $choice ) ) {
					continue;
				}
				$choices[] = array(
					'name'      => isset( $choice['label'] ) ? $choice['label'] : ( isset( $choice['name'] ) ? $choice['name'] : '' ),
					'price'     => isset( $choice['price'] ) ? $choice['price'] : '0',
					'allergens' => self::keys( isset( $choice['allergens_proposal'] ) ? $choice['allergens_proposal'] : ( isset( $choice['allergens'] ) ? $choice['allergens'] : array() ) ),
				);
			}
			$groups[] = array(
				'name'     => isset( $group['name'] ) ? $group['name'] : '',
				'type'     => isset( $group['type'] ) ? $group['type'] : 'single',
				'required' => ! empty( $group['required'] ),
				'max'      => isset( $group['max'] ) ? (int) $group['max'] : 0,
				'choices'  => $choices,
			);
		}

		return ARNSMESU_Dining_Options::sanitize( array( 'groups' => $groups ) );
	}
}
