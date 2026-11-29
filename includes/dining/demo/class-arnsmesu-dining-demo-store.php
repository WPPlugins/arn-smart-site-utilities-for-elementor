<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f5): what a demo writes besides its menu
 * (ARNSMESU_Dining_Demo): the module settings, the menu page, the pickup method and the delivery
 * zones, and their Undo setup.
 *
 * - Settings (dining_settings of the data, cleaned by the module's own sanitizer): the allergen
 *   notice, the length of a dish note, the ordering hours (the opening hours of the company until
 *   the last order, or the data's own ordering hours), the preparation time before the first
 *   pickup time. The guest (hotel demo) writes them only while the module is off, and turns it
 *   on. Payment methods, currency and taxes are never changed.
 * - Shipping: the data's delivery zones after the owner's (a zone with the same name is not added
 *   again) with their methods, and a pickup method for a demo that takes pickup orders while no
 *   zone has one (in "Locations not covered by your other zones"); the block checkout's pickup
 *   locations count as one.
 *
 * The option arnsmesu_dn_demo (not autoloaded) keeps the zones and methods the apply with that
 * backup time added, each with what Undo setup compares: a zone's name, locations and methods, a
 * method's settings. Undo setup of that apply removes what is still as the apply left it, and the
 * option. A zone the site owner changed stays, with their own methods and the demo's methods
 * they changed (the demo's unchanged methods go); a note counts what stayed. What a journal of an
 * earlier release names (no fingerprints) stays.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Demo_Store {

	/** Option: what the last apply added outside the posts and terms. */
	const OPTION = 'arnsmesu_dn_demo';

	/* Settings ---------------------------------------------------------------------------- */

	/**
	 * Write the module settings of the data.
	 *
	 * @param array $plan  ARNSMESU_Dining_Demo::plan().
	 * @param bool  $guest Whether the demo is another writer's (the hotel).
	 * @return void
	 */
	public static function settings( array $plan, $guest ) {
		if ( $guest && ARNSMESU_Dining::switched_on() ) {
			// A site that already runs its own menu keeps its settings.
			return;
		}
		$s       = $plan['settings'];
		$changes = $guest ? array( 'enabled' => 1 ) : array();
		if ( isset( $s['allergen_notice'] ) && is_string( $s['allergen_notice'] ) && '' !== $s['allergen_notice'] ) {
			$changes['allergen_notice'] = $s['allergen_notice'];
		}
		if ( isset( $s['item_note_max'] ) && is_numeric( $s['item_note_max'] ) ) {
			$changes['note_max'] = (int) $s['item_note_max'];
		}
		$hours = self::hours( $plan );
		if ( $hours ) {
			$changes['hours'] = $hours;
		} elseif ( isset( $plan['company']['hours'] ) && is_string( $plan['company']['hours'] ) ) {
			ARNSMESU_Setup_Demo::note( __( 'The ordering hours were not changed: your working hours in Company Data could not be read as days and times (such as "Mon-Fri 09:00-18:00"). Set them under Ordering hours and pickup in Smart Features → Menu & Orders.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( isset( $s['pickup']['lead_minutes'] ) && is_numeric( $s['pickup']['lead_minutes'] ) ) {
			$changes['prep_minutes'] = (int) $s['pickup']['lead_minutes'];
		}
		self::save( $changes );
	}

	/**
	 * The ordering hours of the data: its own (the room service part), or the company's opening
	 * hours until the last order (last_order_minutes_before_close): the demo's, or the owner's
	 * working hours of Company Data read as days and times (ARNSMESU_Setup_Demo_Company).
	 *
	 * @param array $plan ARNSMESU_Dining_Demo::plan().
	 * @return array Hours as the panel sends them: ISO weekday => ranges (from, to).
	 */
	private static function hours( array $plan ) {
		$s     = $plan['settings'];
		$rows  = array();
		$hours = array();
		if ( isset( $s['ordering_hours'] ) && is_array( $s['ordering_hours'] ) ) {
			foreach ( $s['ordering_hours'] as $row ) {
				if ( is_array( $row ) && isset( $row['days'], $row['from'], $row['to'] ) ) {
					$rows[] = array( $row['days'], (string) $row['from'], (string) $row['to'] );
				}
			}
		} else {
			$last = isset( $s['last_order_minutes_before_close'] ) && is_numeric( $s['last_order_minutes_before_close'] ) ? (int) $s['last_order_minutes_before_close'] : 0;
			foreach ( ARNSMESU_Setup_Demo_Company::hours_rows( $plan['company'] ) as $row ) {
				if ( is_array( $row ) && empty( $row['closed'] ) && isset( $row['days'], $row['open'], $row['close'] ) ) {
					$rows[] = array( $row['days'], (string) $row['open'], self::earlier( (string) $row['close'], $last ) );
				}
			}
		}
		foreach ( $rows as $row ) {
			foreach ( ARNSMESU_Dining_Demo::days( $row[0] ) as $day ) {
				$hours[ $day ][] = array(
					'from' => $row[1],
					'to'   => $row[2],
				);
			}
		}

		return ARNSMESU_Dining_Hours::sanitize_hours( $hours );
	}

	/**
	 * A time of day some minutes earlier ("14:30", 30 → "14:00"; past midnight back to the day).
	 *
	 * @param string $time    "HH:MM".
	 * @param int    $minutes Minutes.
	 * @return string '' when the time is not one.
	 */
	private static function earlier( $time, $minutes ) {
		if ( 1 !== preg_match( '/^(\d{1,2}):(\d{2})$/', $time, $match ) ) {
			return '';
		}
		$at = ( (int) $match[1] * 60 + (int) $match[2] - (int) $minutes + 1440 ) % 1440;

		return sprintf( '%02d:%02d', intdiv( $at, 60 ), $at % 60 );
	}

	/**
	 * The menu page of the module: the demo's page of dining_settings.menu_page.
	 *
	 * @param array $plan    ARNSMESU_Dining_Demo::plan().
	 * @param array $context Pages context.
	 * @return void
	 */
	public static function menu_page( array $plan, array $context ) {
		$key = isset( $plan['settings']['menu_page'] ) ? sanitize_key( (string) $plan['settings']['menu_page'] ) : '';
		if ( '' !== $key && ! empty( $context['pages'][ $key ] ) ) {
			self::save( array( 'menu_page' => (int) $context['pages'][ $key ] ) );
		}
	}

	/**
	 * Save changes of the module settings through its own sanitizer; the whole-option sanitizer,
	 * which cleans every screen at once, is left out of this write (as the listings demo does).
	 *
	 * @param array $changes Setting key => value.
	 * @return void
	 */
	private static function save( array $changes ) {
		if ( ! $changes ) {
			return;
		}
		$all      = get_option( ARNSMESU_Admin::OPTION_KEY, array() );
		$all      = is_array( $all ) ? $all : array();
		$old      = isset( $all[ ARNSMESU_Dining::KEY ] ) && is_array( $all[ ARNSMESU_Dining::KEY ] ) ? $all[ ARNSMESU_Dining::KEY ] : array();
		$hook     = 'sanitize_option_' . ARNSMESU_Admin::OPTION_KEY;
		$callback = array( 'ARNSMESU_Admin', 'sanitize_settings' );
		$priority = has_filter( $hook, $callback );

		$all[ ARNSMESU_Dining::KEY ] = ARNSMESU_Dining_Admin::sanitize( array_merge( ARNSMESU_Dining::settings(), $changes ), $old );
		if ( false !== $priority ) {
			remove_filter( $hook, $callback, $priority );
		}
		update_option( ARNSMESU_Admin::OPTION_KEY, $all );
		if ( false !== $priority ) {
			add_filter( $hook, $callback, $priority );
		}
		ARNSMESU_Dining::settings_saved();
	}

	/* Shipping ----------------------------------------------------------------------------- */

	/**
	 * The data's delivery zones and a pickup method.
	 *
	 * @param array $plan ARNSMESU_Dining_Demo::plan().
	 * @return void
	 */
	public static function shipping( array $plan ) {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return;
		}
		$journal = self::journal();
		$names   = array();
		foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
			$names[ strtolower( (string) $zone['zone_name'] ) ] = (int) $zone['zone_id'];
		}
		$zones  = 0;
		$pickup = '';
		foreach ( $plan['zones'] as $data_zone ) {
			$postcodes = isset( $data_zone['postcodes'] ) ? array_filter( array_map( 'wc_clean', (array) $data_zone['postcodes'] ) ) : array();
			$name      = isset( $data_zone['name'] ) ? trim( (string) $data_zone['name'] ) : '';
			if ( ! $postcodes ) {
				// The zone of the locations no other zone covers: only its pickup method's name.
				foreach ( isset( $data_zone['methods'] ) ? (array) $data_zone['methods'] : array() as $method ) {
					if ( is_array( $method ) && isset( $method['type'], $method['title'] ) && 'local_pickup' === $method['type'] ) {
						$pickup = (string) $method['title'];
					}
				}
				continue;
			}
			if ( '' === $name || isset( $names[ strtolower( $name ) ] ) ) {
				continue;
			}
			$zone = new WC_Shipping_Zone();
			$zone->set_zone_name( $name );
			$zone->set_zone_order( count( $names ) + 1 );
			foreach ( $postcodes as $postcode ) {
				$zone->add_location( $postcode, 'postcode' );
			}
			$zone_id = (int) $zone->save();
			if ( ! $zone_id ) {
				continue;
			}
			$journal['zones'][] = $zone_id;
			foreach ( isset( $data_zone['methods'] ) ? (array) $data_zone['methods'] : array() as $method ) {
				if ( is_array( $method ) && isset( $method['type'] ) && in_array( $method['type'], array( 'flat_rate', 'local_pickup' ), true ) ) {
					self::method( $zone, (string) $method['type'], $method );
				}
			}
			$journal['shapes'][ $zone_id ] = self::shape( $zone );
			$names[ strtolower( $name ) ]  = $zone_id;
			++$zones;
		}
		if ( isset( $plan['settings']['modes']['pickup'] ) && is_array( $plan['settings']['modes']['pickup'] ) && ! self::has_pickup() ) {
			$rest     = new WC_Shipping_Zone( 0 );
			$instance = self::method( $rest, 'local_pickup', '' !== $pickup ? array( 'title' => $pickup ) : array() );
			if ( $instance ) {
				$journal['methods'][]           = array( 0, $instance );
				$journal['prints'][ $instance ] = self::method_print( 'local_pickup', $instance );
				ARNSMESU_Setup_Demo::note( __( 'A local pickup method was added to "Locations not covered by your other zones" (WooCommerce → Settings → Shipping). If your shipping zones cover your customers, add it to them too.', 'arn-smart-site-utilities-for-elementor' ) );
			}
		}
		self::save_journal( $journal );
		if ( $zones ) {
			/* translators: %d: number of shipping zones. */
			ARNSMESU_Setup_Demo::note( sprintf( _n( '%d delivery zone with its postcodes and fee was added after your shipping zones. The postcodes and fees are examples: edit them before publishing.', '%d delivery zones with their postcodes and fees were added after your shipping zones. The postcodes and fees are examples: edit them before publishing.', $zones, 'arn-smart-site-utilities-for-elementor' ), $zones ) );
		}
	}

	/**
	 * Add a shipping method to a zone with the data's title and cost.
	 *
	 * @param WC_Shipping_Zone $zone   Zone.
	 * @param string           $type   flat_rate or local_pickup.
	 * @param array            $method Method of the data: title, cost.
	 * @return int Instance ID, 0 when it was not added.
	 */
	private static function method( WC_Shipping_Zone $zone, $type, array $method ) {
		$instance = (int) $zone->add_shipping_method( $type );
		if ( ! $instance ) {
			return 0;
		}
		$settings = array();
		if ( isset( $method['title'] ) && '' !== trim( (string) $method['title'] ) ) {
			$settings['title'] = sanitize_text_field( (string) $method['title'] );
		}
		if ( isset( $method['cost'] ) && is_numeric( $method['cost'] ) ) {
			$settings['cost']       = wc_format_decimal( (string) $method['cost'] );
			$settings['tax_status'] = 'taxable';
		}
		if ( $settings ) {
			update_option( 'woocommerce_' . $type . '_' . $instance . '_settings', $settings );
		}

		return $instance;
	}

	/**
	 * Whether the store has a pickup method: local pickup in a zone, or the pickup locations of
	 * the checkout block turned on.
	 *
	 * @return bool
	 */
	private static function has_pickup() {
		$block = get_option( 'woocommerce_pickup_location_settings', array() );
		if ( is_array( $block ) && isset( $block['enabled'] ) && 'yes' === $block['enabled'] ) {
			return true;
		}
		$zones   = WC_Shipping_Zones::get_zones();
		$zones[] = array( 'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods() );
		foreach ( $zones as $zone ) {
			foreach ( (array) $zone['shipping_methods'] as $method ) {
				if ( $method instanceof WC_Shipping_Method && 'local_pickup' === $method->id ) {
					return true;
				}
			}
		}

		return false;
	}

	/* Journal and Undo setup ------------------------------------------------------------- */

	/**
	 * What the apply of the current backup added so far: the zones with their shape (shapes,
	 * shape()), the methods of "Locations not covered by your other zones" with their fingerprint
	 * (prints, method_print()).
	 *
	 * @return array{created:int,zones:int[],shapes:array,methods:array,prints:array}
	 */
	private static function journal() {
		$created = ARNSMESU_Setup_Demo::created();
		$stored  = get_option( self::OPTION, array() );
		$blank   = array(
			'created' => $created,
			'zones'   => array(),
			'shapes'  => array(),
			'methods' => array(),
			'prints'  => array(),
		);
		if ( ! is_array( $stored ) || ! isset( $stored['created'] ) || (int) $stored['created'] !== $created ) {
			return $blank;
		}

		return array_merge( $blank, $stored );
	}

	/**
	 * What Undo setup compares of a zone: its name and locations, and its methods with their
	 * settings.
	 *
	 * @param WC_Shipping_Zone $zone Zone.
	 * @return array{zone:string,methods:array<int,string>} A fingerprint of the name and locations; instance ID => method_print().
	 */
	private static function shape( WC_Shipping_Zone $zone ) {
		$locations = array();
		foreach ( $zone->get_zone_locations() as $location ) {
			$locations[] = $location->type . ':' . $location->code;
		}
		sort( $locations );
		$methods = array();
		foreach ( $zone->get_shipping_methods() as $instance => $method ) {
			$methods[ (int) $instance ] = self::method_print( (string) $method->id, (int) $instance );
		}
		ksort( $methods );

		return array(
			'zone'    => md5( (string) wp_json_encode( array( $zone->get_zone_name(), $locations ) ) ),
			'methods' => $methods,
		);
	}

	/**
	 * A fingerprint of a shipping method: its type and the settings WooCommerce keeps for it.
	 *
	 * @param string $type     Method type (flat_rate, local_pickup …).
	 * @param int    $instance Instance ID.
	 * @return string
	 */
	private static function method_print( $type, $instance ) {
		return md5( (string) wp_json_encode( array( $type, get_option( 'woocommerce_' . $type . '_' . $instance . '_settings', null ) ) ) );
	}

	/**
	 * Undo setup of the demo's methods in a zone: one whose type and settings are as the apply left
	 * them goes; one the site owner changed since, or one without a fingerprint (null: a journal of an
	 * earlier release), stays.
	 *
	 * @param WC_Shipping_Zone $zone   Zone.
	 * @param array            $prints Instance ID => method_print() at the apply, or null.
	 * @return int How many of them stay.
	 */
	private static function remove_methods( WC_Shipping_Zone $zone, array $prints ) {
		$now  = self::shape( $zone )['methods'];
		$kept = 0;
		foreach ( $prints as $instance => $print ) {
			if ( ! isset( $now[ $instance ] ) ) {
				continue;
			}
			if ( null !== $print && $print === $now[ $instance ] ) {
				$zone->delete_shipping_method( (int) $instance );
			} else {
				++$kept;
			}
		}

		return $kept;
	}

	/**
	 * Keep the journal, only for an apply Undo setup can undo.
	 *
	 * @param array $journal journal() with additions.
	 * @return void
	 */
	private static function save_journal( array $journal ) {
		if ( ARNSMESU_Setup_Demo::undoable() && ( $journal['zones'] || $journal['methods'] ) ) {
			update_option( self::OPTION, $journal, false );
		}
	}

	/**
	 * Undo setup: the zones and methods the undone apply added and the site owner did not change
	 * since. A zone goes while its name, locations and methods are as the apply left them; otherwise
	 * it stays with the owner's methods and the demo's methods they changed, and only the demo's
	 * unchanged methods go. A method of "Locations not covered by your other zones" goes while its
	 * settings are as the apply left them. What a journal of an earlier release names (no
	 * fingerprint) stays. A note counts what stayed.
	 *
	 * @param mixed $install ARNSMESU_Setup_Demo::install() of the undone apply.
	 * @return void
	 */
	public static function undo( $install ) {
		$created = is_array( $install ) && isset( $install['created'] ) ? (int) $install['created'] : 0;
		$stored  = get_option( self::OPTION, array() );
		if ( $created < 1 || ! is_array( $stored ) || ! isset( $stored['created'] ) || (int) $stored['created'] !== $created ) {
			return;
		}
		$kept = 0;
		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			$prints = isset( $stored['prints'] ) && is_array( $stored['prints'] ) ? $stored['prints'] : array();
			foreach ( (array) $stored['methods'] as $method ) {
				$zone = is_array( $method ) && 2 === count( $method ) ? WC_Shipping_Zones::get_zone( (int) $method[0] ) : false;
				if ( $zone instanceof WC_Shipping_Zone ) {
					$kept += self::remove_methods( $zone, array( (int) $method[1] => isset( $prints[ (int) $method[1] ] ) ? (string) $prints[ (int) $method[1] ] : null ) );
				}
			}
			$shapes = isset( $stored['shapes'] ) && is_array( $stored['shapes'] ) ? $stored['shapes'] : array();
			foreach ( (array) $stored['zones'] as $zone_id ) {
				$zone = WC_Shipping_Zones::get_zone( (int) $zone_id );
				if ( ! $zone instanceof WC_Shipping_Zone ) {
					continue;
				}
				$shape = isset( $shapes[ (int) $zone_id ] ) && is_array( $shapes[ (int) $zone_id ] ) ? $shapes[ (int) $zone_id ] : null;
				if ( null !== $shape && self::shape( $zone ) === $shape ) {
					WC_Shipping_Zones::delete_zone( (int) $zone_id );
					continue;
				}
				self::remove_methods( $zone, null !== $shape && isset( $shape['methods'] ) ? (array) $shape['methods'] : array() );
				++$kept;
			}
		}
		delete_option( self::OPTION );
		if ( $kept ) {
			ARNSMESU_Setup_Wizard_Apply::undone_note(
				sprintf(
					/* translators: %d: number of shipping zones and methods. */
					_n( '%d shipping zone or method of the demo stayed because it was changed after the setup; the demo\'s methods you did not change were removed. Check it under WooCommerce → Settings → Shipping.', '%d shipping zones or methods of the demo stayed because they were changed after the setup; the demo\'s methods you did not change were removed. Check them under WooCommerce → Settings → Shipping.', $kept, 'arn-smart-site-utilities-for-elementor' ),
					$kept
				)
			);
		}
	}
}
