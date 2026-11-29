<?php
/**
 * Events: the event content type, its categories and venues, and the event's fields
 * (bilet-e/ONERI.md K2, K4).
 *
 * - arnsmesu_event: the public event page (title, text, image, excerpt). Its fields are post
 *   meta (_arnvx_tk_*): the start and end as local wall-clock time with the time zone,
 *   whole day, attendance (at the venue, online or both) and the online link, the
 *   organizer and the performers, whether tickets are taken, the event's whole pool
 *   of places and the ticket types.
 * - A ticket type is a row of _arnvx_tk_types: its permanent key, name, description,
 *   price, places, sale start and end (local time), and the least and most per order.
 *   The key never changes: sales and places are counted by it. This plugin sells one
 *   type, the first row (sale_types()).
 * - arnsmesu_event_cat (categories) and arnsmesu_event_venue (venues; term meta: address, city,
 *   country, latitude, longitude).
 *
 * Sales are counted on the post of the default language (ARNSMESU_Multilingual::original_id()):
 * a ticket bought on a translated page comes from the same places. Prices and places
 * are read from that post; names and descriptions of the types from the translation when
 * it has a type with the same key.
 *
 * The names carry this plugin's prefix (WordPress.org's rule); ARN Smart Vendix keeps events and
 * their terms under its own names and moves them over when it takes the module over. Posts are
 * content: uninstalling leaves them; the two taxonomies are in the shared uninstall list.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Post_Types {

	const POST_TYPE = 'arnsmesu_event';
	const CATEGORY  = 'arnsmesu_event_cat';
	const VENUE     = 'arnsmesu_event_venue';

	const META_START      = '_arnvx_tk_start';
	const META_END        = '_arnvx_tk_end';
	const META_TIMEZONE   = '_arnvx_tk_timezone';
	const META_ALL_DAY    = '_arnvx_tk_all_day';
	const META_MODE       = '_arnvx_tk_mode';
	const META_ONLINE_URL = '_arnvx_tk_online_url';
	const META_ORGANIZER  = '_arnvx_tk_organizer';
	const META_PERFORMERS = '_arnvx_tk_performers';
	const META_TICKETS    = '_arnvx_tk_tickets';
	const META_CAPACITY   = '_arnvx_tk_capacity';
	const META_TYPES      = '_arnvx_tk_types';

	/** Term meta of a venue. */
	const VENUE_FIELDS = array( '_arnvx_tk_address', '_arnvx_tk_city', '_arnvx_tk_country', '_arnvx_tk_lat', '_arnvx_tk_lng' );

	/** Most ticket types of an event. */
	const MAX_TYPES = 20;

	/** Most tickets of one type in one order. */
	const MAX_PER_ORDER = 20;

	/** Attendance modes. */
	const MODES = array( 'offline', 'online', 'mixed' );

	/**
	 * Registers the type and the taxonomies (init, while the module is on).
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'        => array(
					'name'          => __( 'Events', 'arn-smart-site-utilities-for-elementor' ),
					'singular_name' => __( 'Event', 'arn-smart-site-utilities-for-elementor' ),
					'add_new_item'  => __( 'Add New Event', 'arn-smart-site-utilities-for-elementor' ),
					'edit_item'     => __( 'Edit Event', 'arn-smart-site-utilities-for-elementor' ),
					'new_item'      => __( 'New Event', 'arn-smart-site-utilities-for-elementor' ),
					'view_item'     => __( 'View Event', 'arn-smart-site-utilities-for-elementor' ),
					'search_items'  => __( 'Search Events', 'arn-smart-site-utilities-for-elementor' ),
					'not_found'     => __( 'No events found.', 'arn-smart-site-utilities-for-elementor' ),
					'all_items'     => __( 'All Events', 'arn-smart-site-utilities-for-elementor' ),
					'menu_name'     => __( 'Events', 'arn-smart-site-utilities-for-elementor' ),
				),
				'public'        => true,
				'has_archive'   => 'events',
				'rewrite'       => array(
					'slug'       => 'event',
					'with_front' => false,
				),
				'menu_icon'     => 'dashicons-tickets-alt',
				'menu_position' => 26,
				'supports'      => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
				'show_in_rest'  => true,
				'taxonomies'    => array( self::CATEGORY, self::VENUE ),
			)
		);
		register_taxonomy(
			self::CATEGORY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Event Categories', 'arn-smart-site-utilities-for-elementor' ),
					'singular_name' => __( 'Event Category', 'arn-smart-site-utilities-for-elementor' ),
					'menu_name'     => __( 'Categories', 'arn-smart-site-utilities-for-elementor' ),
				),
				'hierarchical'      => true,
				'public'            => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'       => 'event-category',
					'with_front' => false,
				),
			)
		);
		register_taxonomy(
			self::VENUE,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Venues', 'arn-smart-site-utilities-for-elementor' ),
					'singular_name' => __( 'Venue', 'arn-smart-site-utilities-for-elementor' ),
					'menu_name'     => __( 'Venues', 'arn-smart-site-utilities-for-elementor' ),
					'add_new_item'  => __( 'Add New Venue', 'arn-smart-site-utilities-for-elementor' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'       => 'venue',
					'with_front' => false,
				),
			)
		);
		// The addresses of the new type: once, for a manager, when they are missing from the stored rules.
		if ( is_admin() && current_user_can( 'manage_options' ) && ! self::rules_present() ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Hooks of the venue fields on the venue screens (admin, while the module is on).
	 *
	 * @return void
	 */
	public static function admin_init() {
		add_action( self::VENUE . '_add_form_fields', array( __CLASS__, 'venue_add_fields' ) );
		add_action( self::VENUE . '_edit_form_fields', array( __CLASS__, 'venue_edit_fields' ) );
		add_action( 'created_' . self::VENUE, array( __CLASS__, 'save_venue' ) );
		add_action( 'edited_' . self::VENUE, array( __CLASS__, 'save_venue' ) );
	}

	/**
	 * The post a ticket is counted on: the event in the default language.
	 *
	 * @param int $post_id Event post (any language).
	 * @return int
	 */
	public static function original_id( $post_id ) {
		return ARNSMESU_Multilingual::original_id( (int) $post_id, self::POST_TYPE );
	}

	/**
	 * Whether a post is an event others can see.
	 *
	 * @param int $post_id Post.
	 * @return bool
	 */
	public static function is_public_event( $post_id ) {
		$post = get_post( (int) $post_id );
		return $post instanceof WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status && '' === (string) $post->post_password;
	}

	/**
	 * The ticket types of an event: prices and places of the original post, names and
	 * descriptions of the given post where it has the same key.
	 *
	 * @param int $post_id Event post (any language).
	 * @return array[] Key => type (key, name, desc, price, cap, sale_start, sale_end, min, max).
	 */
	public static function types( $post_id ) {
		$original = self::original_id( $post_id );
		$types    = self::stored_types( $original );
		if ( (int) $post_id !== $original ) {
			foreach ( self::stored_types( (int) $post_id ) as $key => $translated ) {
				if ( isset( $types[ $key ] ) ) {
					$types[ $key ]['name'] = '' !== $translated['name'] ? $translated['name'] : $types[ $key ]['name'];
					$types[ $key ]['desc'] = '' !== $translated['desc'] ? $translated['desc'] : $types[ $key ]['desc'];
				}
			}
		}
		return $types;
	}

	/**
	 * The ticket type this plugin sells: the first type of the event. An event that has more
	 * types (made with ARN Smart Vendix) keeps them and their tickets; only the first is on sale.
	 *
	 * @param int $post_id Event post (any language).
	 * @return array[] Key => type (none or one).
	 */
	public static function sale_types( $post_id ) {
		return array_slice( self::types( $post_id ), 0, 1, true );
	}

	/**
	 * Whether an event takes tickets or registrations (its switch, on the original post).
	 *
	 * @param int $post_id Event post.
	 * @return bool
	 */
	public static function sells( $post_id ) {
		return '1' === (string) get_post_meta( self::original_id( $post_id ), self::META_TICKETS, true );
	}

	/**
	 * The event's whole pool of places.
	 *
	 * @param int $post_id Event post.
	 * @return int|null Null for no limit.
	 */
	public static function capacity( $post_id ) {
		$value = get_post_meta( self::original_id( $post_id ), self::META_CAPACITY, true );
		return '' === (string) $value ? null : max( 0, (int) $value );
	}

	/**
	 * The stored types of one post, cleaned.
	 *
	 * @param int $post_id Post.
	 * @return array[]
	 */
	public static function stored_types( $post_id ) {
		$stored = get_post_meta( (int) $post_id, self::META_TYPES, true );
		return self::clean_types( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Cleans a list of ticket types (the edit screen and the stored value): known fields,
	 * unique keys, prices and counts within their limits. A row without a name is left out.
	 *
	 * @param array $rows Submitted or stored rows.
	 * @return array[] Key => type.
	 */
	public static function clean_types( array $rows ) {
		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || count( $clean ) >= self::MAX_TYPES ) {
				continue;
			}
			$name = isset( $row['name'] ) && is_scalar( $row['name'] ) ? sanitize_text_field( (string) $row['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$key = isset( $row['key'] ) && is_scalar( $row['key'] ) ? substr( sanitize_key( (string) $row['key'] ), 0, 64 ) : '';
			if ( '' === $key || isset( $clean[ $key ] ) ) {
				$key = 't' . strtolower( wp_generate_password( 8, false ) );
			}
			$price = isset( $row['price'] ) && is_scalar( $row['price'] ) ? (float) str_replace( ',', '.', (string) $row['price'] ) : 0.0;
			$cap   = isset( $row['cap'] ) && is_scalar( $row['cap'] ) && '' !== trim( (string) $row['cap'] ) ? max( 0, (int) $row['cap'] ) : null;
			$min   = isset( $row['min'] ) && is_scalar( $row['min'] ) ? max( 0, min( self::MAX_PER_ORDER, (int) $row['min'] ) ) : 0;
			$max   = isset( $row['max'] ) && is_scalar( $row['max'] ) && '' !== trim( (string) $row['max'] ) ? max( 1, min( self::MAX_PER_ORDER, (int) $row['max'] ) ) : 10;

			$clean[ $key ] = array(
				'key'        => $key,
				'name'       => substr( $name, 0, 190 ),
				'desc'       => isset( $row['desc'] ) && is_scalar( $row['desc'] ) ? substr( sanitize_text_field( (string) $row['desc'] ), 0, 500 ) : '',
				'price'      => round( max( 0.0, $price ), 4 ),
				'cap'        => $cap,
				'sale_start' => self::clean_local( isset( $row['sale_start'] ) ? $row['sale_start'] : '' ),
				'sale_end'   => self::clean_local( isset( $row['sale_end'] ) ? $row['sale_end'] : '' ),
				'min'        => $min,
				'max'        => max( $min, $max ),
			);
		}
		return $clean;
	}

	/**
	 * A local date and time as the fields store it ("Y-m-d H:i"), or ''.
	 *
	 * @param mixed $value Submitted value ("Y-m-d H:i", "Y-m-d\TH:i" or "Y-m-d").
	 * @return string
	 */
	public static function clean_local( $value ) {
		$value = is_scalar( $value ) ? trim( str_replace( 'T', ' ', (string) $value ) ) : '';
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) {
			$value .= ' 00:00';
		}
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$/D', $value, $parts ) || ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) || (int) $parts[4] > 23 || (int) $parts[5] > 59 ) {
			return '';
		}
		return $value;
	}

	/**
	 * The time zone of an event: its own, else the site's.
	 *
	 * @param int $post_id Event post.
	 * @return DateTimeZone
	 */
	public static function zone( $post_id ) {
		$name = (string) get_post_meta( self::original_id( $post_id ), self::META_TIMEZONE, true );
		if ( '' !== $name && in_array( $name, timezone_identifiers_list(), true ) ) {
			return new DateTimeZone( $name );
		}
		return wp_timezone();
	}

	/**
	 * The venue of an event: its first venue term with the term meta.
	 *
	 * @param int $post_id Event post (any language; the term of that language).
	 * @return array|null name, address, city, country, lat, lng; null without a venue.
	 */
	public static function venue( $post_id ) {
		$terms = get_the_terms( (int) $post_id, self::VENUE );
		if ( ! is_array( $terms ) || ! $terms ) {
			return null;
		}
		$term  = $terms[0];
		$venue = array( 'name' => $term->name );
		foreach ( self::VENUE_FIELDS as $key ) {
			$venue[ substr( $key, strlen( '_arnvx_tk_' ) ) ] = (string) get_term_meta( $term->term_id, $key, true );
		}
		return $venue;
	}

	/**
	 * A venue as one line of text (name, address, city, country).
	 *
	 * @param array|null $venue venue() result.
	 * @return string
	 */
	public static function venue_line( $venue ) {
		if ( ! is_array( $venue ) ) {
			return '';
		}
		return implode( ', ', array_filter( array( $venue['name'], $venue['address'], $venue['city'], $venue['country'] ), 'strlen' ) );
	}

	/**
	 * The fields of a new venue.
	 *
	 * @return void
	 */
	public static function venue_add_fields() {
		wp_nonce_field( 'arnsmesu_tk_venue', 'arnsmesu_tk_venue_nonce' );
		foreach ( self::venue_labels() as $key => $label ) {
			echo '<div class="form-field"><label for="' . esc_attr( 'arnvx-tk' . $key ) . '">' . esc_html( $label ) . '</label>';
			echo '<input type="text" id="' . esc_attr( 'arnvx-tk' . $key ) . '" name="' . esc_attr( 'arnsmesu_tk_venue[' . $key . ']' ) . '" value=""></div>';
		}
	}

	/**
	 * The fields of a venue on its edit screen.
	 *
	 * @param WP_Term $term Venue.
	 * @return void
	 */
	public static function venue_edit_fields( $term ) {
		wp_nonce_field( 'arnsmesu_tk_venue', 'arnsmesu_tk_venue_nonce' );
		foreach ( self::venue_labels() as $key => $label ) {
			echo '<tr class="form-field"><th scope="row"><label for="' . esc_attr( 'arnvx-tk' . $key ) . '">' . esc_html( $label ) . '</label></th>';
			echo '<td><input type="text" id="' . esc_attr( 'arnvx-tk' . $key ) . '" name="' . esc_attr( 'arnsmesu_tk_venue[' . $key . ']' ) . '" value="' . esc_attr( (string) get_term_meta( $term->term_id, $key, true ) ) . '"></td></tr>';
		}
	}

	/**
	 * Saves the venue fields (nonce and capability checked).
	 *
	 * @param int $term_id Venue.
	 * @return void
	 */
	public static function save_venue( $term_id ) {
		if ( ! isset( $_POST['arnsmesu_tk_venue_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['arnsmesu_tk_venue_nonce'] ) ), 'arnsmesu_tk_venue' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$input = isset( $_POST['arnsmesu_tk_venue'] ) && is_array( $_POST['arnsmesu_tk_venue'] ) ? wp_unslash( $_POST['arnsmesu_tk_venue'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned below.
		foreach ( self::VENUE_FIELDS as $key ) {
			$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : '';
			if ( in_array( $key, array( '_arnvx_tk_lat', '_arnvx_tk_lng' ), true ) ) {
				$limit = '_arnvx_tk_lat' === $key ? 90 : 180;
				$value = is_numeric( $value ) && abs( (float) $value ) <= $limit ? (string) round( (float) $value, 6 ) : '';
			}
			if ( '' === $value ) {
				delete_term_meta( $term_id, $key );
			} else {
				update_term_meta( $term_id, $key, $value );
			}
		}
	}

	/**
	 * Labels of the venue fields.
	 *
	 * @return string[]
	 */
	private static function venue_labels() {
		return array(
			'_arnvx_tk_address' => __( 'Street address', 'arn-smart-site-utilities-for-elementor' ),
			'_arnvx_tk_city'    => __( 'City', 'arn-smart-site-utilities-for-elementor' ),
			'_arnvx_tk_country' => __( 'Country', 'arn-smart-site-utilities-for-elementor' ),
			'_arnvx_tk_lat'     => __( 'Latitude', 'arn-smart-site-utilities-for-elementor' ),
			'_arnvx_tk_lng'     => __( 'Longitude', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * Whether the stored rewrite rules know the event addresses.
	 *
	 * @return bool
	 */
	private static function rules_present() {
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) || ! $rules ) {
			// Plain addresses (no rules at all) need no flush.
			return '' === (string) get_option( 'permalink_structure' );
		}
		foreach ( $rules as $query ) {
			if ( false !== strpos( (string) $query, self::POST_TYPE . '=' ) ) {
				return true;
			}
		}
		return false;
	}
}
