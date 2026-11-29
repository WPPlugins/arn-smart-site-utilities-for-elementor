<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): Products → Menu, the menu at a glance — menus and
 * their sections in order, each with its dishes (name, price, allergens), a "Sold out" switch
 * per dish and arrows that move dishes, menus and sections (ARNSMESU_Dining_Rest's
 * dining/soldout and dining/move; dining-admin.js, no library). Menus, sections, allergens and
 * diets are added and edited on WordPress's term screens, which the page links to.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Menu_Admin {

	/** Page slug. */
	const PAGE = 'arnsmesu-dining-menu';

	/** Capability of the page. */
	const CAP = 'edit_products';

	/** @var string Hook suffix of the page. */
	private static $hook = '';

	/**
	 * While the module runs, on wp-admin requests.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * admin_menu: Products → Menu.
	 *
	 * @return void
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page(
			'edit.php?post_type=product',
			__( 'Menu', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Menu', 'arn-smart-site-utilities-for-elementor' ),
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * admin_enqueue_scripts: the module's admin assets on the page.
	 *
	 * @param string $hook_suffix Screen.
	 * @return void
	 */
	public static function assets( $hook_suffix ) {
		if ( '' !== self::$hook && self::$hook === $hook_suffix ) {
			ARNSMESU_Dining_Product::enqueue();
		}
	}

	/**
	 * The page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to open this page.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$menus     = array();
		$can_terms = current_user_can( 'manage_product_terms' );
		$can_items = current_user_can( 'edit_others_products' );
		foreach ( ARNSMESU_Dining_Terms::children( 0 ) as $menu ) {
			$sections = array();
			foreach ( ARNSMESU_Dining_Terms::children( (int) $menu->term_id ) as $section ) {
				$sections[] = array(
					'term'  => $section,
					'items' => self::rows( (int) $section->term_id ),
				);
			}
			$menus[] = array(
				'term'     => $menu,
				'items'    => self::rows( (int) $menu->term_id ),
				'sections' => $sections,
			);
		}
		$menu_page = (int) ARNSMESU_Dining::setting( 'menu_page' );
		include __DIR__ . '/views/menu-page.php';
	}

	/**
	 * The dishes of a menu or section for the page.
	 *
	 * @param int $term_id Menu term ID.
	 * @return array[] Each: product, allergens (names).
	 */
	private static function rows( $term_id ) {
		$rows = array();
		foreach ( ARNSMESU_Dining_Front::item_ids( $term_id, false ) as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product instanceof WC_Product ) {
				continue;
			}
			$rows[] = array(
				'product'   => $product,
				'allergens' => wp_list_pluck( ARNSMESU_Dining_Terms::of_product( $product_id, ARNSMESU_Dining_Terms::ALLERGEN ), 'name' ),
			);
		}
		return $rows;
	}

	/**
	 * The table of the dishes of a menu or section.
	 *
	 * @param array[] $rows      Dishes (rows()).
	 * @param int     $term_id   Menu term ID.
	 * @param bool    $can_order Whether the user may move dishes.
	 * @return void
	 */
	public static function items_table( array $rows, $term_id, $can_order ) {
		if ( array() === $rows ) {
			echo '<p class="description">' . esc_html__( 'No dishes here yet. Choose this menu or section in the Menus box of a product.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			return;
		}
		?>
		<div class="arnsmesu-dn-admin-scroll">
			<table class="widefat striped arnsmesu-dn-admin-items">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Dish', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Price', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Allergens', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sold out', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<?php if ( $can_order ) : ?>
							<th scope="col"><?php esc_html_e( 'Order', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<?php endif; ?>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $rows as $row ) :
						$product  = $row['product'];
						$sold_out = ! $product->is_in_stock();
						$editable = current_user_can( 'edit_post', $product->get_id() );
						$status   = get_post_status_object( $product->get_status() );
						?>
						<tr data-arnsmesu-dn-row>
							<td>
								<?php if ( $editable ) : ?>
									<a href="<?php echo esc_url( (string) get_edit_post_link( $product->get_id() ) ); ?>"><strong><?php echo esc_html( $product->get_name() ); ?></strong></a>
								<?php else : ?>
									<strong><?php echo esc_html( $product->get_name() ); ?></strong>
								<?php endif; ?>
								<?php if ( 'publish' !== $product->get_status() ) : ?>
									<span class="arnsmesu-dn-admin-status">&mdash; <?php echo esc_html( $status ? $status->label : $product->get_status() ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo wp_kses_post( $product->get_price_html() ); ?></td>
							<td><?php echo esc_html( array() !== $row['allergens'] ? implode( ', ', $row['allergens'] ) : '—' ); ?></td>
							<td>
								<?php if ( $editable ) : ?>
									<button type="button" class="button arnsmesu-dn-soldout" data-arnsmesu-dn-soldout="<?php echo esc_attr( (string) $product->get_id() ); ?>" aria-pressed="<?php echo $sold_out ? 'true' : 'false'; ?>">
										<?php esc_html_e( 'Sold out', 'arn-smart-site-utilities-for-elementor' ); ?><span class="screen-reader-text"> <?php echo esc_html( $product->get_name() ); ?></span>
									</button>
								<?php else : ?>
									<?php echo esc_html( $sold_out ? __( 'Yes', 'arn-smart-site-utilities-for-elementor' ) : __( 'No', 'arn-smart-site-utilities-for-elementor' ) ); ?>
								<?php endif; ?>
							</td>
							<?php if ( $can_order ) : ?>
								<td class="arnsmesu-dn-arrows"><?php self::arrows( 'item', $product->get_id(), $term_id, $product->get_name() ); ?></td>
							<?php endif; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * The arrows of a dish, menu or section.
	 *
	 * @param string $type    item or term.
	 * @param int    $id      Product or term ID.
	 * @param int    $section Section of a dish (0 for a term).
	 * @param string $name    Name for the buttons' labels.
	 * @return void
	 */
	public static function arrows( $type, $id, $section, $name ) {
		foreach ( array( 'up', 'down' ) as $direction ) {
			$label = 'up' === $direction
				/* translators: %s: name of a dish, menu or section. */
				? sprintf( __( 'Move %s up', 'arn-smart-site-utilities-for-elementor' ), $name )
				/* translators: %s: name of a dish, menu or section. */
				: sprintf( __( 'Move %s down', 'arn-smart-site-utilities-for-elementor' ), $name );
			?>
			<button type="button" class="button arnsmesu-dn-arrow" data-arnsmesu-dn-order="<?php echo esc_attr( $direction ); ?>" data-type="<?php echo esc_attr( $type ); ?>" data-id="<?php echo esc_attr( (string) $id ); ?>" data-section="<?php echo esc_attr( (string) $section ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
				<span aria-hidden="true"><?php echo 'up' === $direction ? '&uarr;' : '&darr;'; ?></span>
			</button>
			<?php
		}
	}
}
