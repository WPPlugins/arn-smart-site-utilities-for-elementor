<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Registers no-code admin menu shortcuts to filtered content lists.
 * Links are always rebuilt from admin_url() plus stored, allowlisted query
 * parameters — never a stored absolute URL — so they survive a domain move.
 */
final class ARNSMESU_Quick_Menu {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ), 20 );
		add_action( 'admin_footer', array( __CLASS__, 'print_new_tab_script' ) );
	}

	/**
	 * Group active items by their (optional) parent label and register the admin menus.
	 * A group lists only the links the user may open. Its top item is the first of them
	 * (that link's address and capability), so it opens that list instead of an empty
	 * page and WordPress adds no second copy of it to the submenu; a user who may open
	 * none of the links does not see the group.
	 */
	public static function register_menus() {
		foreach ( self::grouped_items() as $group ) {
			$links = array();
			foreach ( $group['items'] as $item ) {
				$url = self::build_url( $item );
				if ( $url && current_user_can( $item['capability'] ) ) {
					$links[] = array( $item, $url );
				}
			}
			if ( ! $links ) { continue; }
			$parent_slug = $links[0][1];
			add_menu_page( $group['label'], $group['label'], $links[0][0]['capability'], $parent_slug, '', $group['icon'], $group['position'] );
			foreach ( $links as $link ) {
				add_submenu_page( $parent_slug, $link[0]['label'], $link[0]['label'], $link[0]['capability'], $link[1] );
			}
		}
	}

	/** Active items grouped by parent menu, in save order. */
	public static function grouped_items() {
		$settings = ARNSMESU_Admin::get_settings();
		$items = isset( $settings['quick_menu_items'] ) ? (array) $settings['quick_menu_items'] : array();
		$groups = array();

		foreach ( $items as $item ) {
			if ( empty( $item['active'] ) || empty( $item['label'] ) ) { continue; }
			$group_label = '' !== trim( (string) ( $item['group_label'] ?? '' ) ) ? $item['group_label'] : $item['label'];
			$group_key = sanitize_title( $group_label );
			if ( '' === $group_key ) { continue; }
			if ( ! isset( $groups[ $group_key ] ) ) {
				$groups[ $group_key ] = array(
					'label'    => $group_label,
					'icon'     => ! empty( $item['group_icon'] ) ? $item['group_icon'] : 'dashicons-list-view',
					'position' => ( '' !== ( $item['group_position'] ?? '' ) ) ? (int) $item['group_position'] : null,
					'items'    => array(),
				);
			} elseif ( null === $groups[ $group_key ]['position'] && '' !== ( $item['group_position'] ?? '' ) ) {
				$groups[ $group_key ]['position'] = (int) $item['group_position'];
			}
			$groups[ $group_key ]['items'][] = $item;
		}

		return $groups;
	}

	/** Build an admin edit.php URL from allowlisted parts only — no stored domains. */
	public static function build_url( $item ) {
		$args = array();
		if ( ! empty( $item['post_type'] ) ) { $args['post_type'] = $item['post_type']; }
		if ( ! empty( $item['post_status'] ) && 'all' !== $item['post_status'] ) { $args['post_status'] = $item['post_status']; }
		if ( ! empty( $item['taxonomy'] ) && ! empty( $item['term'] ) ) { $args = array_merge( $args, self::term_query( $item['taxonomy'], $item['term'] ) ); }
		if ( ! empty( $item['stock_status'] ) ) { $args['stock_status'] = $item['stock_status']; }
		if ( ! empty( $item['product_type'] ) ) { $args['product_type'] = $item['product_type']; }
		if ( ! empty( $item['extra_query'] ) && is_array( $item['extra_query'] ) ) { $args = array_merge( $args, $item['extra_query'] ); }
		return add_query_arg( $args, admin_url( 'edit.php' ) );
	}

	/**
	 * The term filter of a list as WordPress's own list links write it: the
	 * taxonomy's query variable (category_name for categories, tag for tags,
	 * product_cat for product categories), or taxonomy and term for a taxonomy
	 * without one. The taxonomy name alone does not filter categories and tags:
	 * it is not their query variable.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param string $term     Term slug.
	 * @return array<string,string> Query arguments.
	 */
	private static function term_query( $taxonomy, $term ) {
		$object = get_taxonomy( $taxonomy );
		if ( $object && is_string( $object->query_var ) && '' !== $object->query_var ) {
			return array( $object->query_var => $term );
		}
		return array(
			'taxonomy' => $taxonomy,
			'term'     => $term,
		);
	}

	/** Items marked "open in new tab" get a target="_blank" added client-side, matched by href. */
	public static function print_new_tab_script() {
		$hrefs = array();
		foreach ( self::grouped_items() as $group ) {
			foreach ( $group['items'] as $item ) {
				if ( ! empty( $item['new_tab'] ) ) {
					$hrefs[] = self::build_url( $item );
				}
			}
		}
		if ( ! $hrefs ) { return; }
		?>
		<script>
		( function() {
			var links = <?php echo wp_json_encode( array_values( $hrefs ) ); ?>;
			links.forEach( function( href ) {
				document.querySelectorAll( '#adminmenu a[href="' + href.replace( /"/g, '\\"' ) + '"]' ).forEach( function( a ) {
					a.target = '_blank';
					a.rel = 'noopener';
				} );
			} );
		}() );
		</script>
		<?php
	}
}
