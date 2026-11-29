<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f5): the "new:dn-*" parts of the demo pages
 * (ARNSMESU_Dining_Demo::part()). The installer puts the section's heading and description above
 * the widgets a part gives (ARNSMESU_Setup_Demo_Pages::module_section()).
 *
 * The module has one widget, the Menu (arnsmesu-dn-menu, [arnsmesu_menu]); the parts that have
 * no widget of their own are made of it, of the Calendar's booking widget, or of text and buttons:
 *   dn-menu                 the Menu widget: every menu of the demo or the one the data names,
 *                           its filters; on a home page ("highlights") the sections of the dishes
 *                           the data picks, as a grid without filters or "Add to cart" buttons,
 *                           and a button to the menu page; the data's line under the menu;
 *   dn-allergen-table       the Menu widget without images and "Add to cart" buttons, with its
 *                           filters: every dish with the allergens and diets it is marked with;
 *   dn-order-type           a line for each way the data takes orders (pickup, delivery): the time
 *                           and the address are chosen at checkout;
 *   dn-order-info           the data's rule blocks (title and text, the module's allergen notice,
 *                           the delivery zones and fees);
 *   dn-menu-print           a button to the print view of the menu on this page, as the menu's own
 *                           link has it;
 *   dn-reservation          the Calendar's booking widget with the demo's "Table reservation"
 *                           service (written by the step "bookings_setup") and the data's line for
 *                           large groups; null while the Calendar is off;
 *   dn-reservation-manage   the cancellation rule of the data (the link in the guest's e-mail opens
 *                           the booking); null while the Calendar is off;
 *   dn-map                  the address and a button to the map (OpenStreetMap, opened by the
 *                           visitor: nothing loads before the click).
 * A part returns null while the Menu & Orders module does not run (the installer leaves it out
 * with a note).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Demo_Parts {

	/** The menu widget. */
	const MENU_WIDGET = 'arnsmesu-dn-menu';

	/** The Calendar's booking widget. */
	const BOOKING_WIDGET = 'arnsmesu-booking';

	/** A map at the company's place (latitude, longitude). */
	const MAP_URL = 'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=16/%1$s/%2$s';

	/**
	 * The widgets of a part.
	 *
	 * @param array $section Section of the data.
	 * @param array $texts   Texts of the section.
	 * @param array $context Pages context.
	 * @return array|null
	 */
	public static function part( array $section, array $texts, array $context ) {
		if ( ! ARNSMESU_Dining::enabled() ) {
			return null;
		}
		$settings = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
		switch ( substr( (string) $section['free_source'], 4 ) ) {
			case 'dn-menu':
				return self::menu( $settings, $texts, $context );
			case 'dn-allergen-table':
				return array(
					self::menu_widget(
						array(
							'images'       => '',
							'order_button' => '',
						)
					),
				);
			case 'dn-order-type':
				return self::order_type( $settings );
			case 'dn-order-info':
				return self::order_info( $texts, $context );
			case 'dn-menu-print':
				return self::print_button( $context );
			case 'dn-reservation':
				return self::reservation( $texts, $context );
			case 'dn-reservation-manage':
				return self::manage( $context );
			case 'dn-map':
				return self::map( $context );
		}

		return null;
	}

	/* The menu ----------------------------------------------------------------------------- */

	/**
	 * The menu of a page, or the dishes of a home page.
	 *
	 * @param array $settings Settings of the part.
	 * @param array $texts    Texts of the section.
	 * @param array $context  Pages context.
	 * @return array
	 */
	private static function menu( array $settings, array $texts, array $context ) {
		$menus  = isset( $settings['menus'] ) ? array_values( array_filter( array_map( 'sanitize_title', (array) $settings['menus'] ) ) ) : array();
		$filter = isset( $settings['filter'] ) && is_array( $settings['filter'] ) && ( ! empty( $settings['filter']['allergens'] ) || ! empty( $settings['filter']['diets'] ) );
		if ( isset( $settings['layout'] ) && 'highlights' === $settings['layout'] ) {
			$elements = array(
				self::menu_widget(
					array(
						'sections'     => implode( ',', self::sections_of( isset( $settings['items'] ) ? (array) $settings['items'] : array(), $context ) ),
						'layout'       => 'grid',
						'filters'      => '',
						'order_button' => '',
					)
				),
			);
			$link     = isset( $settings['link'] ) ? self::page_url( (string) $settings['link'], $context ) : '';
			$button   = isset( $texts['button'] ) && is_string( $texts['button'] ) ? $texts['button'] : '';
			if ( '' !== $link && '' !== $button ) {
				$elements[] = ARNSMESU_Setup_Demo_Pages::button( $button, $link, 'outline' );
			}
			return $elements;
		}
		$elements = array(
			self::menu_widget(
				array(
					'menu'    => 1 === count( $menus ) ? $menus[0] : '',
					'filters' => $filter ? 'yes' : '',
				)
			),
		);
		if ( isset( $texts['drinks_note'] ) && is_string( $texts['drinks_note'] ) && '' !== $texts['drinks_note'] ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::text( '<p>' . esc_html( $texts['drinks_note'] ) . '</p>' );
		}

		return $elements;
	}

	/**
	 * The Menu widget with its defaults (every menu, a list with images, filters and "Add to
	 * cart" buttons, h2 titles) and the given settings.
	 *
	 * @param array $settings Widget settings to change.
	 * @return array
	 */
	private static function menu_widget( array $settings ) {
		return ARNSMESU_Setup_Demo_Pages::widget(
			self::MENU_WIDGET,
			array_merge(
				array(
					'menu'         => '',
					'sections'     => '',
					'layout'       => 'list',
					'title_tag'    => 'h2',
					'images'       => 'yes',
					'filters'      => 'yes',
					'order_button' => 'yes',
				),
				$settings
			)
		);
	}

	/**
	 * The sections of the data's dishes: the first section each is in, in the order of the dishes.
	 *
	 * @param string[] $items   Dish IDs of the data.
	 * @param array    $context Pages context.
	 * @return string[] Section slugs.
	 */
	private static function sections_of( array $items, array $context ) {
		$plan     = ARNSMESU_Dining_Demo::plan( $context['data'] );
		$sections = array();
		foreach ( $items as $item ) {
			foreach ( $plan['dishes'] as $dish ) {
				if ( isset( $dish['id'], $dish['menu'] ) && (string) $item === (string) $dish['id'] && (array) $dish['menu'] ) {
					$first              = sanitize_title( (string) array_values( (array) $dish['menu'] )[0] );
					$sections[ $first ] = $first;
				}
			}
		}

		return array_values( $sections );
	}

	/* Text parts ---------------------------------------------------------------------------- */

	/**
	 * The ways the data takes orders: a line for each.
	 *
	 * @param array $settings Settings of the part.
	 * @return array
	 */
	private static function order_type( array $settings ) {
		$lines = array(
			'pickup'   => __( 'Pickup: add dishes from the menu, then choose your pickup time at checkout.', 'arn-smart-site-utilities-for-elementor' ),
			'delivery' => __( 'Delivery: add dishes from the menu, then enter your address at checkout to see whether we deliver there and what it costs.', 'arn-smart-site-utilities-for-elementor' ),
		);
		$html  = '';
		foreach ( isset( $settings['modes'] ) ? (array) $settings['modes'] : array() as $mode ) {
			if ( is_string( $mode ) && isset( $lines[ $mode ] ) ) {
				$html .= '<p>' . esc_html( $lines[ $mode ] ) . '</p>';
			}
		}

		return '' !== $html ? array( ARNSMESU_Setup_Demo_Pages::text( $html ) ) : array();
	}

	/**
	 * The data's rule blocks: a title and its text each.
	 *
	 * @param array $texts   Texts of the section.
	 * @param array $context Pages context.
	 * @return array
	 */
	private static function order_info( array $texts, array $context ) {
		$html = '';
		foreach ( isset( $texts['blocks'] ) ? (array) $texts['blocks'] : array() as $block ) {
			if ( ! is_array( $block ) || empty( $block['title'] ) ) {
				continue;
			}
			$body = '';
			if ( isset( $block['source'] ) && 'dining_settings.allergen_notice' === $block['source'] ) {
				$body = '<p>' . esc_html( (string) ARNSMESU_Dining::setting( 'allergen_notice' ) ) . '</p>';
			} elseif ( isset( $block['source'] ) && 'woo_settings.shipping_zones' === $block['source'] ) {
				$body = self::zones( $context );
			} elseif ( isset( $block['text'] ) && is_string( $block['text'] ) && '' !== $block['text'] ) {
				$body = '<p>' . esc_html( $block['text'] ) . '</p>';
			}
			if ( '' !== $body ) {
				$html .= '<h3>' . esc_html( (string) $block['title'] ) . '</h3>' . $body;
			}
		}

		return '' !== $html ? array( ARNSMESU_Setup_Demo_Pages::text( $html ) ) : array();
	}

	/**
	 * The data's delivery zones as a list: their postcodes and delivery fee.
	 *
	 * @param array $context Pages context.
	 * @return string HTML.
	 */
	private static function zones( array $context ) {
		$items = '';
		foreach ( ARNSMESU_Dining_Demo::plan( $context['data'] )['zones'] as $zone ) {
			$postcodes = isset( $zone['postcodes'] ) ? array_filter( array_map( 'strval', (array) $zone['postcodes'] ) ) : array();
			$fee       = '';
			foreach ( isset( $zone['methods'] ) ? (array) $zone['methods'] : array() as $method ) {
				if ( is_array( $method ) && isset( $method['type'], $method['cost'] ) && 'flat_rate' === $method['type'] && is_numeric( $method['cost'] ) ) {
					$fee = wp_strip_all_tags( wc_price( (float) $method['cost'] ) );
				}
			}
			if ( $postcodes && '' !== $fee ) {
				/* translators: 1: postcodes, 2: delivery fee. */
				$items .= '<li>' . esc_html( sprintf( __( 'Postcodes %1$s: delivery %2$s', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $postcodes ), $fee ) ) . '</li>';
			}
		}

		return '' !== $items ? '<ul>' . $items . '</ul>' : '';
	}

	/**
	 * A button to the print view of the menu on this page.
	 *
	 * @param array $context Pages context.
	 * @return array
	 */
	private static function print_button( array $context ) {
		$page = isset( $context['pages'][ $context['page'] ] ) ? (string) get_permalink( (int) $context['pages'][ $context['page'] ] ) : '';
		if ( '' === $page || empty( ARNSMESU_Dining::setting( 'print' ) ) ) {
			return array();
		}

		return array( ARNSMESU_Setup_Demo_Pages::button( __( 'Print menu', 'arn-smart-site-utilities-for-elementor' ), add_query_arg( ARNSMESU_Dining_Front::PRINT_ARG, '1', $page ), 'outline' ) );
	}

	/* Table reservations --------------------------------------------------------------------- */

	/**
	 * Whether the Calendar's booking form is there (Appointments on).
	 *
	 * @return bool
	 */
	private static function bookings() {
		return ARNSMESU_Setup_Demo_Pages::widget_exists( self::BOOKING_WIDGET );
	}

	/**
	 * The booking widget with the "Table reservation" service and the line for large groups.
	 *
	 * @param array $texts   Texts of the section.
	 * @param array $context Pages context.
	 * @return array|null
	 */
	private static function reservation( array $texts, array $context ) {
		global $wpdb;
		if ( ! self::bookings() ) {
			return null;
		}
		$service = 0;
		if ( class_exists( 'ARNSMESU_Bookings_Schema' ) && ARNSMESU_Bookings_Schema::ready() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The service the step "bookings_setup" wrote, read once.
			$service = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE import_id = %s', ARNSMESU_Bookings_Schema::table( 'services' ), $context['demo'] . ':service:table-reservation' ) );
		}
		$elements = array(
			ARNSMESU_Setup_Demo_Pages::widget(
				self::BOOKING_WIDGET,
				array(
					'service'      => (string) $service,
					'from_address' => '',
					'heading'      => '',
					'button_text'  => '',
				)
			),
		);
		if ( isset( $texts['large_group'] ) && is_string( $texts['large_group'] ) && '' !== $texts['large_group'] ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::text( '<p>' . esc_html( $texts['large_group'] ) . '</p>' );
		}

		return $elements;
	}

	/**
	 * The page the e-mail's link opens: the cancellation rule of the data.
	 *
	 * @param array $context Pages context.
	 * @return array|null
	 */
	private static function manage( array $context ) {
		if ( ! self::bookings() ) {
			return null;
		}
		$rule = isset( $context['data']['booking_settings']['cancellation']['text'] ) ? (string) $context['data']['booking_settings']['cancellation']['text'] : '';

		return '' !== $rule ? array( ARNSMESU_Setup_Demo_Pages::text( '<p>' . esc_html( $rule ) . '</p>' ) ) : array();
	}

	/* Map ------------------------------------------------------------------------------------- */

	/**
	 * The company's address and a button to the map.
	 *
	 * @param array $context Pages context.
	 * @return array
	 */
	private static function map( array $context ) {
		$company  = isset( $context['data']['company'] ) && is_array( $context['data']['company'] ) ? $context['data']['company'] : array();
		$address  = isset( $company['address'] ) && is_array( $company['address'] ) ? $company['address'] : array();
		$region   = trim( ( isset( $address['region'] ) ? (string) $address['region'] : '' ) . ' ' . ( isset( $address['postal_code'] ) ? (string) $address['postal_code'] : '' ) );
		$line     = implode( ', ', array_filter( array( isset( $address['street'] ) ? (string) $address['street'] : '', isset( $address['city'] ) ? (string) $address['city'] : '', $region ), 'strlen' ) );
		$elements = array();
		if ( '' !== $line ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::text( '<p>' . esc_html( $line ) . '</p>' );
		}
		if ( isset( $company['map']['lat'], $company['map']['lng'] ) && is_numeric( $company['map']['lat'] ) && is_numeric( $company['map']['lng'] ) ) {
			$url        = sprintf( self::MAP_URL, rawurlencode( (string) (float) $company['map']['lat'] ), rawurlencode( (string) (float) $company['map']['lng'] ) );
			$elements[] = ARNSMESU_Setup_Demo_Pages::button( __( 'Open the map', 'arn-smart-site-utilities-for-elementor' ), $url, 'outline' );
		}

		return $elements;
	}

	/* Helpers ---------------------------------------------------------------------------------- */

	/**
	 * The address of a page of the demo.
	 *
	 * @param string $key     Page key.
	 * @param array  $context Pages context.
	 * @return string '' when the demo has no such page.
	 */
	private static function page_url( $key, array $context ) {
		$key = sanitize_key( $key );

		return isset( $context['pages'][ $key ] ) ? (string) get_permalink( (int) $context['pages'][ $key ] ) : '';
	}
}
