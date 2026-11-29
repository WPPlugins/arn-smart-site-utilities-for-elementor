<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): the schema.org data of the menu, once per page with a
 * menu block (ARNSMESU_Dining_Front::render()), as the block's own JSON-LD script: Menu →
 * hasMenuSection (MenuSection, a menu of several is a section with its sections) →
 * hasMenuItem (MenuItem: name, description, offers with price and currency, and
 * suitableForDiet for the diets schema.org has: vegan, vegetarian, gluten-free).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Schema {

	/** Diet keys with a schema.org RestrictedDiet. */
	const DIETS = array(
		'vegan'       => 'https://schema.org/VeganDiet',
		'vegetarian'  => 'https://schema.org/VegetarianDiet',
		'gluten-free' => 'https://schema.org/GlutenFreeDiet',
	);

	/** Longest description of a dish. */
	const DESCRIPTION_MAX = 300;

	/**
	 * The Menu of a block's menus.
	 *
	 * @param array[] $menus Menus (ARNSMESU_Dining_Front::menus()).
	 * @param string  $title Name of the page (the Menu's name when the block shows several menus).
	 * @return array
	 */
	public static function data( array $menus, $title ) {
		if ( 1 === count( $menus ) ) {
			$menu = self::section( $menus[0], 'Menu' );
		} else {
			$menu = array(
				'@type'          => 'Menu',
				'name'           => (string) $title,
				'hasMenuSection' => array_map(
					static function ( $item ) {
						return self::section( $item, 'MenuSection' );
					},
					$menus
				),
			);
		}
		return array( '@context' => 'https://schema.org' ) + $menu;
	}

	/**
	 * A menu or section with its dishes and sections.
	 *
	 * @param array  $section Menu or section (ARNSMESU_Dining_Front::menus()).
	 * @param string $type    Menu or MenuSection.
	 * @return array
	 */
	private static function section( array $section, $type ) {
		$data = array(
			'@type' => $type,
			'name'  => $section['title'],
		);
		if ( '' !== $section['note'] ) {
			$data['description'] = $section['note'];
		}
		if ( array() !== $section['items'] ) {
			$data['hasMenuItem'] = array_map( array( __CLASS__, 'item' ), $section['items'] );
		}
		if ( ! empty( $section['sections'] ) ) {
			$data['hasMenuSection'] = array_map(
				static function ( $child ) {
					return self::section( $child, 'MenuSection' );
				},
				$section['sections']
			);
		}
		return $data;
	}

	/**
	 * A dish.
	 *
	 * @param array $item Dish (ARNSMESU_Dining_Front::item()).
	 * @return array
	 */
	public static function item( array $item ) {
		$data        = array(
			'@type' => 'MenuItem',
			'name'  => $item['name'],
		);
		$description = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $item['description'] ) ) );
		if ( '' !== $description ) {
			$data['description'] = ARNSMESU_Dining::cut( $description, self::DESCRIPTION_MAX );
		}
		if ( $item['price'] > 0 ) {
			$data['offers'] = array(
				'@type'         => 'Offer',
				'price'         => wc_format_decimal( $item['price'], wc_get_price_decimals() ),
				'priceCurrency' => get_woocommerce_currency(),
				'availability'  => $item['sold_out'] ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock',
			);
		}
		$diets = array_values( array_intersect_key( self::DIETS, $item['diets'] ) );
		if ( array() !== $diets ) {
			$data['suitableForDiet'] = 1 === count( $diets ) ? $diets[0] : $diets;
		}
		return $data;
	}

	/**
	 * The JSON-LD script of a block's menus.
	 *
	 * @param array[] $menus Menus (ARNSMESU_Dining_Front::menus()).
	 * @param string  $title Name of the page.
	 * @return string
	 */
	public static function script( array $menus, $title ) {
		$json = wp_json_encode( self::data( $menus, $title ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
		if ( false === $json ) {
			return '';
		}
		// JSON_HEX_TAG escapes "<" and ">"; "</" is escaped once more as a second guard.
		return '<script type="application/ld+json">' . str_replace( '</', '<\/', $json ) . '</script>' . "\n";
	}
}
