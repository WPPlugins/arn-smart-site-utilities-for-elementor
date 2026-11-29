<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f5): the writer callbacks of the Restaurant & Cafe demos
 * (includes/dining/demo/writer.php) and of the room service menu of the hotel demo.
 *
 * A demo of this module has no content type: its dishes are WooCommerce products (woo_products),
 * its menus and sections the terms of arnvx_menu (terms.arnvx_menu), its settings
 * dining_settings, what it writes to WooCommerce woo_settings, each at its Free level
 * (tools/dining-demo-build-free.js). The hotel demo of the Bookings module carries the same three
 * under its "dining" key (settings, terms, products), written here as a guest
 * (ARNSMESU_Setup_Demo, "Parts of another writer").
 *
 *   setup        (own demo) the module settings, the menus and sections, the dishes, the pickup
 *                method and the delivery zones; it answers the product type. The module must run:
 *                the type's feature "dining" turned it on in the wizard's Smart Features step,
 *                and it needs WooCommerce.
 *   guest        (hotel demo) "setup": the module on with the menu's settings; "records": the
 *                menu and its dishes; "pages": the menu page while the module has none; "undo":
 *                as undo. Without WooCommerce the guest writes nothing and says so.
 *   part         ARNSMESU_Dining_Demo_Parts.
 *   after_pages  the demo's menu page (dining_settings.menu_page) in the module settings: the
 *                page of the menu's one QR code.
 *   undo         ARNSMESU_Dining_Demo_Store::undo().
 *
 * What is made is found again, so a step that runs again makes nothing twice: dishes by their
 * demo key (ARNSMESU_Setup_Demo::post_id_for()), terms by their slug, zones by their name, a
 * pickup method while a zone has none. Undo setup puts the whole settings option back from the
 * wizard's backup.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Demo {

	/** Day names of the plans, ISO weekday numbers. */
	const DAYS = array(
		'mon' => 1,
		'tue' => 2,
		'wed' => 3,
		'thu' => 4,
		'fri' => 5,
		'sat' => 6,
		'sun' => 7,
	);

	/* Writer callbacks -------------------------------------------------------------------- */

	/**
	 * Writer callback "setup" of a Restaurant & Cafe demo.
	 *
	 * @param array $context ARNSMESU_Setup_Demo::context().
	 * @return array|WP_Error The product type (types, taxonomies).
	 */
	public static function setup( array $context ) {
		$started = self::start();
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		$plan = self::plan( $context['data'] );
		ARNSMESU_Dining_Demo_Store::settings( $plan, false );
		$written = self::content( $plan, $context );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		return array(
			'types'      => array( 'product' ),
			'taxonomies' => array(),
		);
	}

	/**
	 * Writer callback "guest": the room service menu of a demo of another writer (the hotel).
	 *
	 * @param string $step    setup, records, pages or undo.
	 * @param array  $context Step context; for "undo" the journal of the undone apply.
	 * @return true|WP_Error
	 */
	public static function guest( $step, $context ) {
		if ( 'undo' === $step ) {
			ARNSMESU_Dining_Demo_Store::undo( $context );
			return true;
		}
		$plan = is_array( $context ) && isset( $context['data']['dining'] ) && is_array( $context['data']['dining'] ) ? self::plan( $context['data'] ) : array();
		if ( ! $plan ) {
			return true;
		}
		if ( ! ARNSMESU_Dining::woo_active() ) {
			if ( 'setup' === $step ) {
				ARNSMESU_Setup_Demo::note( __( 'WooCommerce is not active, so the in-room dining menu was not added: its dishes are WooCommerce products. Activate WooCommerce, then apply again.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			return true;
		}
		switch ( $step ) {
			case 'setup':
				ARNSMESU_Dining_Demo_Store::settings( $plan, true );
				return true;
			case 'records':
				$started = self::start();
				return is_wp_error( $started ) ? $started : self::content( $plan, $context );
			case 'pages':
				if ( ARNSMESU_Dining::enabled() && ! (int) ARNSMESU_Dining::setting( 'menu_page' ) ) {
					ARNSMESU_Dining_Demo_Store::menu_page( $plan, $context );
				}
				return true;
		}

		return true;
	}

	/**
	 * Writer callback "parts".
	 *
	 * @param array $section Section of the data.
	 * @param array $texts   Texts of the section.
	 * @param array $context Pages context.
	 * @return array|null
	 */
	public static function part( array $section, array $texts, array $context ) {
		return ARNSMESU_Dining_Demo_Parts::part( $section, $texts, $context );
	}

	/**
	 * Writer callback "after_pages": the menu page of the module.
	 *
	 * @param array $context Pages context.
	 * @return void
	 */
	public static function after_pages( array $context ) {
		ARNSMESU_Dining_Demo_Store::menu_page( self::plan( $context['data'] ), $context );
	}

	/**
	 * Writer callback "undo" (Undo setup of an apply of a Restaurant & Cafe demo).
	 *
	 * @param array $journal ARNSMESU_Setup_Demo::install() of the undone apply.
	 * @return void
	 */
	public static function undo( $journal ) {
		ARNSMESU_Dining_Demo_Store::undo( $journal );
	}

	/* The data ------------------------------------------------------------------------------- */

	/**
	 * What this writer installs from the data: a Restaurant & Cafe demo, or the room service
	 * part of the hotel demo (its "dining" key).
	 *
	 * @param array $data Install data.
	 * @return array{settings:array,menus:array,dishes:array,zones:array,company:array}
	 */
	public static function plan( array $data ) {
		$part = isset( $data['dining'] ) && is_array( $data['dining'] ) ? $data['dining'] : null;
		$list = static function ( $value ) {
			return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
		};
		if ( null !== $part ) {
			return array(
				'settings' => isset( $part['settings'] ) && is_array( $part['settings'] ) ? $part['settings'] : array(),
				'menus'    => $list( isset( $part['terms']['arnvx_menu'] ) ? $part['terms']['arnvx_menu'] : array() ),
				'dishes'   => $list( isset( $part['products'] ) ? $part['products'] : array() ),
				'zones'    => array(),
				'company'  => isset( $data['company'] ) && is_array( $data['company'] ) ? $data['company'] : array(),
			);
		}

		return array(
			'settings' => isset( $data['dining_settings'] ) && is_array( $data['dining_settings'] ) ? $data['dining_settings'] : array(),
			'menus'    => $list( isset( $data['terms']['arnvx_menu'] ) ? $data['terms']['arnvx_menu'] : array() ),
			'dishes'   => $list( isset( $data['woo_products'] ) ? $data['woo_products'] : array() ),
			'zones'    => $list( isset( $data['woo_settings']['shipping_zones'] ) ? $data['woo_settings']['shipping_zones'] : array() ),
			'company'  => isset( $data['company'] ) && is_array( $data['company'] ) ? $data['company'] : array(),
		);
	}

	/**
	 * The ISO weekdays of a day text of the data ("Mon", "Tue-Sat", "Sat-Sun", "Mon-Sun").
	 *
	 * @param mixed $text Day text.
	 * @return int[]
	 */
	public static function days( $text ) {
		$parts = explode( '-', strtolower( trim( is_scalar( $text ) ? (string) $text : '' ) ) );
		$from  = isset( self::DAYS[ substr( $parts[0], 0, 3 ) ] ) ? self::DAYS[ substr( $parts[0], 0, 3 ) ] : 0;
		$to    = isset( $parts[1] ) && isset( self::DAYS[ substr( $parts[1], 0, 3 ) ] ) ? self::DAYS[ substr( $parts[1], 0, 3 ) ] : $from;
		if ( ! $from || ! $to ) {
			return array();
		}
		$days = array();
		for ( $day = $from, $count = 0; $count < 7; $day = $day % 7 + 1, $count++ ) {
			$days[] = $day;
			if ( $day === $to ) {
				break;
			}
		}

		return $days;
	}

	/* Helpers ----------------------------------------------------------------------------- */

	/**
	 * The module running in this request with its taxonomies and default terms.
	 *
	 * @return true|WP_Error
	 */
	private static function start() {
		if ( ! ARNSMESU_Dining::woo_active() ) {
			return new WP_Error( 'arnsmesu_dn_demo_woo', __( 'The menu of the demo was not added: its dishes are WooCommerce products. Activate WooCommerce, then apply again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		ARNSMESU_Dining::settings_saved();
		ARNSMESU_Dining::boot( ARNSMESU_Admin::get_settings() );
		if ( ! ARNSMESU_Dining::enabled() ) {
			return new WP_Error( 'arnsmesu_dn_demo_off', __( 'The menu of the demo was not added: Menu & Orders is off. Turn it on in Smart Features, then apply again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		ARNSMESU_Dining_Terms::maybe_seed();

		return true;
	}

	/**
	 * The menus, dishes and shipping of the data.
	 *
	 * @param array $plan    plan().
	 * @param array $context Step context.
	 * @return true|WP_Error
	 */
	private static function content( array $plan, array $context ) {
		$terms  = ARNSMESU_Dining_Demo_Menu::terms( $plan );
		$dishes = ARNSMESU_Dining_Demo_Menu::dishes( $plan, $terms, $context );
		if ( is_wp_error( $dishes ) ) {
			return $dishes;
		}
		ARNSMESU_Dining_Demo_Store::shipping( $plan );

		return true;
	}
}
