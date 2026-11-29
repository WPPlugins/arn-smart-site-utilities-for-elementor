<?php
/**
 * Setup wizard demos (VDX-F-072 b): the main and footer menus of a demo (menus of its install
 * data).
 *
 * The wizard's menu step makes one flat menu of its sample pages; a demo needs its own: the
 * items with sub-items, linking pages, the archive of a content type, a term, a record, an
 * anchor on a page, the privacy policy page, an address of the site and the company phone
 * (tel:); a link's "query" is added to its address (ARNSMESU_Setup_Demo_Pages::link_query()).
 * An item whose target is not there goes (one note), and so does an item whose page was left
 * out for an unmet "requires" (the pages step's note); a menu none of whose items has its
 * target is not made. An item drawn as a button comes last in its menu.
 *
 * Each menu is made once (term meta _arnsmesu_demo_key = "<demo id>:menu:<main|footer>"; a
 * second run makes nothing new and never changes a menu the site owner edited), marked as the
 * demo's (ARNSMESU_Setup_Demo::mark_term()) and listed in the setup backup, so Undo setup
 * deletes it and counts it. The menus go into the theme's header and footer locations as the
 * wizard's menu does (the Vendix theme always; another theme only where the location is
 * empty); Undo setup puts the locations back.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Demo_Menus {

	/** The demo's menus: data key => location role. */
	const MENUS = array(
		'main'   => 'header',
		'footer' => 'footer',
	);

	/**
	 * The anchors the menus link to, by page key ("page_anchor" items), so the pages give the
	 * section with that heading its ID.
	 *
	 * @param array $data Install data.
	 * @return array<string,string[]>
	 */
	public static function anchors( array $data ) {
		$anchors = array();
		foreach ( self::items( $data ) as $item ) {
			$link = isset( $item['link'] ) && is_array( $item['link'] ) ? $item['link'] : array();
			if ( isset( $link['page_anchor'][0], $link['page_anchor'][1] ) ) {
				$anchors[ sanitize_key( (string) $link['page_anchor'][0] ) ][] = sanitize_title( (string) $link['page_anchor'][1] );
			}
		}
		return $anchors;
	}

	/**
	 * The menu items by label, with their address (for the links of the page buttons).
	 *
	 * @param array $context Run context (ARNSMESU_Setup_Demo_Pages).
	 * @return array<string,string>
	 */
	public static function labels( array $context ) {
		$labels = array();
		foreach ( self::items( $context['data'] ) as $item ) {
			if ( empty( $item['label'] ) ) {
				continue;
			}
			$target = self::target( isset( $item['link'] ) ? (array) $item['link'] : array(), $context );
			if ( $target && '' !== $target['url'] ) {
				$labels[ (string) $item['label'] ] = $target['url'];
			}
		}
		return $labels;
	}

	/**
	 * Every item of the demo's menus, sub-items too.
	 *
	 * @param array $data Install data.
	 * @return array[]
	 */
	private static function items( array $data ) {
		$items = array();
		foreach ( array_keys( self::MENUS ) as $which ) {
			$stack = isset( $data['menus'][ $which ] ) ? (array) $data['menus'][ $which ] : array();
			while ( $stack ) {
				$item = array_shift( $stack );
				if ( ! is_array( $item ) ) {
					continue;
				}
				$items[] = $item;
				foreach ( isset( $item['children'] ) ? (array) $item['children'] : array() as $child ) {
					$stack[] = $child;
				}
			}
		}
		return $items;
	}

	/**
	 * Make the menus and place them.
	 *
	 * @param array $context Run context.
	 * @return void
	 */
	public static function run( array &$context ) {
		$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
		$placed    = false;
		$skipped   = array();
		foreach ( self::MENUS as $which => $role ) {
			$items = isset( $context['data']['menus'][ $which ] ) ? (array) $context['data']['menus'][ $which ] : array();
			// A menu none of whose items has its target on the site is not made.
			if ( ! self::has_target( $items, $context ) ) {
				continue;
			}
			$key     = ARNSMESU_Setup_Demo::key( $context['demo'], 'menu:' . $which );
			$menu_id = self::find( $key );
			if ( ! $menu_id ) {
				$menu_id = self::make( $which, $key, $context );
				if ( ! $menu_id ) {
					continue;
				}
				self::add_items( $menu_id, self::buttons_last( $items ), 0, $context, $skipped );
			}
			$location = self::location( $role );
			if ( '' !== $location && ( 'vendix' === get_template() || empty( $locations[ $location ] ) ) && ( ! isset( $locations[ $location ] ) || (int) $locations[ $location ] !== $menu_id ) ) {
				$locations[ $location ] = $menu_id;
				$placed                 = true;
			}
		}
		if ( $placed ) {
			$backup = ARNSMESU_Setup_Wizard_Store::backup();
			if ( $backup ) {
				$backup['locations'] = 1;
				ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
			}
			set_theme_mod( 'nav_menu_locations', $locations );
		}
		if ( $skipped ) {
			/* translators: %s: menu item labels. */
			$context['notes'][] = sprintf( __( 'Menu items left out, their target is not on the site: %s.', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', array_unique( $skipped ) ) );
		}
	}

	/**
	 * Whether a top-level item has its target on the site.
	 *
	 * @param array $items   Items.
	 * @param array $context Run context.
	 * @return bool
	 */
	private static function has_target( array $items, array $context ) {
		foreach ( $items as $item ) {
			if ( is_array( $item ) && ! empty( $item['label'] ) && self::target( isset( $item['link'] ) ? (array) $item['link'] : array(), $context ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The demo menu with a key, 0 when there is none.
	 *
	 * @param string $key Menu key.
	 * @return int
	 */
	private static function find( $key ) {
		$menus = get_terms(
			array(
				'taxonomy'   => 'nav_menu',
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 1,
				'meta_key'   => ARNSMESU_Setup_Demo::KEY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A few menus, setup request only.
				'meta_value' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A few menus, setup request only.
			)
		);
		return is_array( $menus ) && $menus ? (int) $menus[0] : 0;
	}

	/**
	 * Make an empty demo menu named after the demo site, marked and kept in the backup.
	 *
	 * @param string $which   main or footer.
	 * @param string $key     Menu key.
	 * @param array  $context Run context.
	 * @return int Menu ID, 0 when the name is taken twice or the menu could not be made.
	 */
	private static function make( $which, $key, array &$context ) {
		$brand    = isset( $context['data']['demo']['brand'] ) ? (string) $context['data']['demo']['brand'] : $context['demo'];
		$switched = switch_to_locale( get_locale() );
		if ( 'main' === $which ) {
			/* translators: %s: name of the demo site, e.g. Brambleboard. */
			$name = sprintf( __( '%s main menu', 'arn-smart-site-utilities-for-elementor' ), $brand );
		} else {
			/* translators: %s: name of the demo site, e.g. Brambleboard. */
			$name = sprintf( __( '%s footer menu', 'arn-smart-site-utilities-for-elementor' ), $brand );
		}
		/* translators: %s: menu name. */
		$other = sprintf( __( '%s (Vendix)', 'arn-smart-site-utilities-for-elementor' ), $name );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( wp_get_nav_menu_object( $name ) ) {
			$name = $other;
		}
		if ( wp_get_nav_menu_object( $name ) ) {
			/* translators: %s: menu name. */
			$context['notes'][] = sprintf( __( 'No menu was made: the site already has a menu named "%s".', 'arn-smart-site-utilities-for-elementor' ), $name );
			return 0;
		}
		$menu_id = wp_create_nav_menu( $name );
		if ( is_wp_error( $menu_id ) ) {
			$context['notes'][] = $menu_id->get_error_message();
			return 0;
		}
		add_term_meta( $menu_id, ARNSMESU_Setup_Demo::KEY_META, $key, true );
		ARNSMESU_Setup_Demo::mark_term( $menu_id );
		$backup = ARNSMESU_Setup_Wizard_Store::backup();
		if ( $backup ) {
			$backup['menus'][] = (int) $menu_id;
			ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
		}
		return (int) $menu_id;
	}

	/**
	 * Top-level items with the items drawn as a button at the end, the order kept otherwise.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	private static function buttons_last( array $items ) {
		$links   = array();
		$buttons = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && isset( $item['style'] ) && 'button' === $item['style'] ) {
				$buttons[] = $item;
			} else {
				$links[] = $item;
			}
		}
		return array_merge( $links, $buttons );
	}

	/**
	 * Add items (and their sub-items) to a menu.
	 *
	 * @param int      $menu_id Menu ID.
	 * @param array    $items   Items.
	 * @param int      $parent  Parent menu item ID (0 at the top).
	 * @param array    $context Run context.
	 * @param string[] $skipped Labels of the items left out.
	 * @return void
	 */
	private static function add_items( $menu_id, array $items, $parent, array $context, array &$skipped ) {
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['label'] ) ) {
				continue;
			}
			$link   = isset( $item['link'] ) ? (array) $item['link'] : array();
			$target = self::target( $link, $context );
			if ( ! $target && self::to_skipped_page( $link, $context ) ) {
				// Its page needs what the site does not have: the pages step's note names it.
				continue;
			}
			if ( ! $target ) {
				$skipped[] = (string) $item['label'];
				continue;
			}
			$args = array(
				'menu-item-title'     => (string) $item['label'],
				'menu-item-status'    => 'publish',
				'menu-item-parent-id' => (int) $parent,
				'menu-item-type'      => $target['type'],
			);
			if ( 'custom' === $target['type'] ) {
				$args['menu-item-url'] = $target['url'];
			} else {
				$args['menu-item-object'] = $target['object'];
			}
			if ( $target['object_id'] ) {
				$args['menu-item-object-id'] = $target['object_id'];
			}
			$item_id = wp_update_nav_menu_item( $menu_id, 0, $args );
			if ( is_wp_error( $item_id ) ) {
				$skipped[] = (string) $item['label'];
				continue;
			}
			if ( ! empty( $item['children'] ) && is_array( $item['children'] ) ) {
				self::add_items( $menu_id, $item['children'], (int) $item_id, $context, $skipped );
			}
		}
	}

	/**
	 * What a link points at, null when it is not on the site. A link with a "query" points at
	 * its address with that query (an address item).
	 *
	 * @param array $link    Link (one key: page, archive, term, record, page_anchor, privacy_page, url, tel; and query).
	 * @param array $context Run context.
	 * @return array{type:string,object:string,object_id:int,url:string}|null
	 */
	public static function target( array $link, array $context ) {
		$target = self::link_target( $link, $context );
		if ( ! $target || ! isset( $link['query'] ) ) {
			return $target;
		}
		$url = ARNSMESU_Setup_Demo_Pages::link_query( $target['url'], $link['query'], $context );
		return $url === $target['url'] ? $target : self::custom_target( $url );
	}

	/**
	 * Whether a link leads to a page the pages step left out for an unmet "requires".
	 *
	 * @param array $link    Link.
	 * @param array $context Run context.
	 * @return bool
	 */
	private static function to_skipped_page( array $link, array $context ) {
		$page = isset( $link['page'] ) ? $link['page'] : ( isset( $link['page_anchor'][0] ) ? $link['page_anchor'][0] : '' );
		return is_scalar( $page ) && isset( $context['skipped'][ sanitize_key( (string) $page ) ] );
	}

	/**
	 * What a link points at without its query, null when it is not on the site.
	 *
	 * @param array $link    Link.
	 * @param array $context Run context.
	 * @return array|null
	 */
	private static function link_target( array $link, array $context ) {
		if ( isset( $link['page'] ) ) {
			$key = sanitize_key( (string) $link['page'] );
			return empty( $context['pages'][ $key ] ) ? null : self::post_target( (int) $context['pages'][ $key ] );
		}
		if ( isset( $link['record'] ) ) {
			return self::post_target( (int) ARNSMESU_Setup_Demo::post_id_for( $context['demo'], (string) $link['record'] ) );
		}
		if ( isset( $link['archive'] ) ) {
			$type = sanitize_key( (string) $link['archive'] );
			$url  = post_type_exists( $type ) ? get_post_type_archive_link( $type ) : false;
			return $url ? array(
				'type'      => 'post_type_archive',
				'object'    => $type,
				'object_id' => 0,
				'url'       => (string) $url,
			) : null;
		}
		if ( isset( $link['term'][0], $link['term'][1] ) ) {
			$taxonomy = sanitize_key( (string) $link['term'][0] );
			$term_id  = (int) ARNSMESU_Setup_Demo::term_id_for( $taxonomy, (string) $link['term'][1] );
			$url      = $term_id > 0 ? get_term_link( $term_id, $taxonomy ) : '';
			return $term_id > 0 && is_string( $url ) ? array(
				'type'      => 'taxonomy',
				'object'    => $taxonomy,
				'object_id' => $term_id,
				'url'       => $url,
			) : null;
		}
		if ( isset( $link['page_anchor'][0], $link['page_anchor'][1] ) ) {
			$key = sanitize_key( (string) $link['page_anchor'][0] );
			return empty( $context['pages'][ $key ] ) ? null : self::custom_target( get_permalink( (int) $context['pages'][ $key ] ) . '#' . sanitize_title( (string) $link['page_anchor'][1] ) );
		}
		if ( ! empty( $link['privacy_page'] ) ) {
			$page_id = (int) get_option( 'wp_page_for_privacy_policy' );
			return $page_id > 0 && 'publish' === get_post_status( $page_id ) ? self::post_target( $page_id ) : null;
		}
		if ( isset( $link['url'] ) ) {
			$url = (string) $link['url'];
			return self::custom_target( 0 === strpos( $url, '/' ) ? home_url( $url ) : esc_url_raw( $url, array( 'http', 'https' ) ) );
		}
		if ( isset( $link['tel'] ) ) {
			// "company:phone": the demo's phone, as the page buttons "Call …" take it.
			$phone = 'company:phone' === $link['tel'] ? ARNSMESU_Setup_Demo_Pages::phone( $context ) : '';
			return '' !== $phone ? self::custom_target( 'tel:' . $phone ) : null;
		}
		return null;
	}

	/**
	 * A menu target of a published post.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	private static function post_target( $post_id ) {
		if ( $post_id <= 0 || 'publish' !== get_post_status( $post_id ) ) {
			return null;
		}
		return array(
			'type'      => 'post_type',
			'object'    => (string) get_post_type( $post_id ),
			'object_id' => (int) $post_id,
			'url'       => (string) get_permalink( $post_id ),
		);
	}

	/**
	 * A menu target of an address.
	 *
	 * @param string $url Address.
	 * @return array|null
	 */
	private static function custom_target( $url ) {
		if ( '' === (string) $url ) {
			return null;
		}
		return array(
			'type'      => 'custom',
			'object'    => 'custom',
			'object_id' => 0,
			'url'       => (string) $url,
		);
	}

	/**
	 * The theme location of a menu role: the Vendix theme's Header (menu-1) and Footer
	 * (menu-2); another theme's first location for the header and its first footer location.
	 *
	 * @param string $role header or footer.
	 * @return string '' when the theme has none.
	 */
	private static function location( $role ) {
		$registered = get_registered_nav_menus();
		if ( 'vendix' === get_template() ) {
			$location = 'header' === $role ? 'menu-1' : 'menu-2';
			return isset( $registered[ $location ] ) ? $location : '';
		}
		foreach ( $registered as $location => $label ) {
			$footer = false !== stripos( $location . ' ' . $label, 'footer' );
			if ( ( 'footer' === $role ) === $footer ) {
				return (string) $location;
			}
		}
		return '';
	}
}
