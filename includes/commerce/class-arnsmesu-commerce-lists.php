<?php
/**
 * Basic wishlist and comparison: one wishlist and one comparison per visitor,
 * buttons on product pages and product cards, and the [arnsmesu_wishlist] and
 * [arnsmesu_compare] shortcodes for the list pages.
 *
 * Visitors who are not logged in keep their lists in their own browser
 * (assets/js/commerce-lists.js, localStorage), so nothing is stored for them on
 * the site and cached pages stay the same for everyone. Logged-in customers keep
 * their lists in a user option of this site; only their own lists are read and
 * changed, through a nonce-checked endpoint. A browser list is added to the
 * account at the next login. The browser key, its form and the user options
 * (arnvx_wishlist, arnvx_compare) are the ones ARN Smart Vendix reads, so the
 * lists stay when Vendix takes over.
 *
 * WordPress's personal data tools export and erase the saved lists of a
 * customer (exporter and eraser "arnsmesu-lists"), also while the lists are off.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Lists {

	/** Lists and the most products each holds. */
	const LIMITS = array(
		'wishlist' => 100,
		'compare'  => 4,
	);

	const NONCE = 'arnsmesu_lists';

	/** Key of the personal data exporter and eraser of both lists. */
	const PRIVACY_KEY = 'arnsmesu-lists';

	public static function init() {
		add_action( 'wc_ajax_arnsmesu_lists', array( __CLASS__, 'ajax_update' ) );
		add_action( 'wc_ajax_arnsmesu_list_view', array( __CLASS__, 'ajax_view' ) );
		// Registered while either list is on, so a page keeps its shortcode out of sight when its list is turned off.
		add_shortcode( 'arnsmesu_wishlist', array( __CLASS__, 'wishlist_shortcode' ) );
		add_shortcode( 'arnsmesu_compare', array( __CLASS__, 'compare_shortcode' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_buttons' ), 35 );
		add_action( 'woocommerce_after_shop_loop_item', array( __CLASS__, 'product_buttons' ), 15 );
	}

	public static function init_privacy() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * @param string $list wishlist or compare.
	 * @return bool
	 */
	public static function enabled( $list ) {
		$settings = ARNSMESU_Commerce::settings();
		return isset( self::LIMITS[ $list ] ) && class_exists( 'WooCommerce' ) && ! empty( $settings['enabled'] ) && ! empty( $settings[ $list ] ) && ! ARNSMESU_Pro_Handover::handles( 'commerce' );
	}

	/**
	 * Address of a list page (its translation on a multilingual site), or an
	 * empty string when none is chosen.
	 *
	 * @param string $list wishlist or compare.
	 * @return string
	 */
	public static function page_url( $list ) {
		$settings = ARNSMESU_Commerce::settings();
		$page_id  = isset( $settings[ $list . '_page' ] ) ? absint( $settings[ $list . '_page' ] ) : 0;
		if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		return (string) get_permalink( ARNSMESU_Multilingual::object_id( $page_id, 'page' ) );
	}

	/**
	 * Product IDs as a clean list: positive whole numbers, each once, at most the
	 * list's limit (or the given number).
	 *
	 * @param mixed    $ids   IDs: an array or a comma separated string.
	 * @param string   $list  wishlist or compare.
	 * @param int|null $limit Most IDs kept; the list's limit when null.
	 * @return int[]
	 */
	public static function clean_ids( $ids, $list, $limit = null ) {
		$ids   = is_array( $ids ) ? $ids : explode( ',', (string) $ids );
		$clean = array();
		foreach ( $ids as $id ) {
			$id = is_scalar( $id ) ? (int) $id : 0;
			if ( $id > 0 && ! in_array( $id, $clean, true ) ) {
				$clean[] = $id;
			}
		}
		return array_slice( $clean, 0, null === $limit ? self::LIMITS[ $list ] : (int) $limit );
	}

	/**
	 * Saved list of a user on this site.
	 *
	 * @param string $list    wishlist or compare.
	 * @param int    $user_id User ID.
	 * @return int[]
	 */
	public static function user_list( $list, $user_id ) {
		if ( ! $user_id ) {
			return array();
		}
		return self::clean_ids( (array) get_user_option( 'arnvx_' . $list, $user_id ), $list );
	}

	/**
	 * A product visitors may see in a list: published, not hidden from the
	 * catalogue, not behind a password or restricted, not a variation, and in
	 * stock where the store hides products that are out of stock.
	 *
	 * @param int $product_id Product ID.
	 * @return WC_Product|null
	 */
	public static function visible_product( $product_id ) {
		$product = $product_id > 0 ? wc_get_product( $product_id ) : false;
		if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) ) {
			return null;
		}
		if ( 'publish' !== $product->get_status() || 'hidden' === $product->get_catalog_visibility() || post_password_required( $product->get_id() ) || ARNSMESU_Meta::content_restricted( $product->get_id() ) ) {
			return null;
		}
		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! $product->is_in_stock() ) {
			return null;
		}
		return $product;
	}

	/**
	 * Changes a list of the logged-in customer (POST list, op, product_id or ids,
	 * nonce). Only the current user's own list is read and written.
	 *
	 * op: add, remove, or merge (the browser list kept before logging in).
	 */
	public static function ajax_update() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'code' => 'login' ), 401 );
		}
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		$list = isset( $_POST['list'] ) ? sanitize_key( wp_unslash( $_POST['list'] ) ) : '';
		$op   = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( ! self::enabled( $list ) ) {
			wp_send_json_error( array( 'code' => 'list' ), 400 );
		}
		$user_id = get_current_user_id();
		$ids     = self::user_list( $list, $user_id );
		if ( 'add' === $op || 'remove' === $op ) {
			$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
			if ( 'remove' === $op ) {
				$ids = array_values( array_diff( $ids, array( $product_id ) ) );
			} elseif ( ! in_array( $product_id, $ids, true ) ) {
				if ( ! self::visible_product( $product_id ) ) {
					wp_send_json_error(
						array(
							'code' => 'product',
							'list' => $ids,
						),
						404
					);
				}
				if ( count( $ids ) >= self::LIMITS[ $list ] ) {
					wp_send_json_error(
						array(
							'code' => 'full',
							'list' => $ids,
						),
						409
					);
				}
				$ids[] = $product_id;
			}
		} elseif ( 'merge' === $op ) {
			// Products that are no longer visible drop out before the limit is applied.
			$incoming = self::clean_ids( isset( $_POST['ids'] ) ? sanitize_text_field( wp_unslash( $_POST['ids'] ) ) : '', $list, self::LIMITS['wishlist'] );
			$ids      = array_merge( $ids, array_values( array_filter( $incoming, array( __CLASS__, 'visible_product' ) ) ) );
		} else {
			wp_send_json_error( array( 'code' => 'op' ), 400 );
		}
		update_user_option( $user_id, 'arnvx_' . $list, self::clean_ids( $ids, $list ) );
		wp_send_json_success( array( 'list' => self::user_list( $list, $user_id ) ) );
	}

	/**
	 * The content of a list page (GET list, ids). Logged-in customers always get
	 * their saved list; visitors the IDs their browser sends.
	 */
	public static function ajax_view() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public product data; a customer's own list is read from the login.
		$list = isset( $_GET['list'] ) ? sanitize_key( wp_unslash( $_GET['list'] ) ) : '';
		$ids  = isset( $_GET['ids'] ) ? sanitize_text_field( wp_unslash( $_GET['ids'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! self::enabled( $list ) ) {
			wp_send_json_error( array( 'code' => 'list' ), 400 );
		}
		$ids = is_user_logged_in() ? self::user_list( $list, get_current_user_id() ) : self::clean_ids( $ids, $list, self::LIMITS['wishlist'] );
		wp_send_json_success( array( 'html' => self::render_view( $list, $ids ) ) );
	}

	/** The style and the script with its settings; once per page. */
	private static function enqueue() {
		if ( wp_script_is( 'arnsmesu-commerce-lists', 'enqueued' ) ) {
			return;
		}
		$logged_in = is_user_logged_in();
		$user_id   = get_current_user_id();
		wp_enqueue_style( 'arnsmesu-commerce-lists', ARNSMESU_URL . 'assets/css/commerce-lists.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( 'arnsmesu-commerce-lists', ARNSMESU_URL . 'assets/js/commerce-lists.js', array(), ARNSMESU_VERSION, true );
		// JSON keeps the types (wp_localize_script() would turn false into an empty string).
		$data = array(
			'endpoint'     => WC_AJAX::get_endpoint( 'arnsmesu_lists' ),
			'viewEndpoint' => WC_AJAX::get_endpoint( 'arnsmesu_list_view' ),
			// The sites of a network in folders share one origin, so each one but the main site has a key of its own.
			'storageKey'   => is_multisite() && ! is_main_site() ? 'arnvx_lists_' . get_current_blog_id() : 'arnvx_lists',
			'limits'       => self::LIMITS,
			'loggedIn'     => $logged_in,
			'nonce'        => $logged_in ? wp_create_nonce( self::NONCE ) : '',
			'saved'        => array(
				'wishlist' => $logged_in && self::enabled( 'wishlist' ) ? self::user_list( 'wishlist', $user_id ) : array(),
				'compare'  => $logged_in && self::enabled( 'compare' ) ? self::user_list( 'compare', $user_id ) : array(),
			),
			'pages'        => array(
				'wishlist' => self::enabled( 'wishlist' ) ? self::page_url( 'wishlist' ) : '',
				'compare'  => self::enabled( 'compare' ) ? self::page_url( 'compare' ) : '',
			),
			'i18n'         => array(
				'added'   => array(
					'wishlist' => __( 'Added to the wishlist.', 'arn-smart-site-utilities-for-elementor' ),
					'compare'  => __( 'Added to the comparison.', 'arn-smart-site-utilities-for-elementor' ),
				),
				'removed' => array(
					'wishlist' => __( 'Removed from the wishlist.', 'arn-smart-site-utilities-for-elementor' ),
					'compare'  => __( 'Removed from the comparison.', 'arn-smart-site-utilities-for-elementor' ),
				),
				'view'    => array(
					'wishlist' => __( 'View wishlist', 'arn-smart-site-utilities-for-elementor' ),
					'compare'  => __( 'View comparison', 'arn-smart-site-utilities-for-elementor' ),
				),
				'full'    => array(
					/* translators: %d: Most products in the wishlist. */
					'wishlist' => __( 'The wishlist holds up to %d products. Remove one first.', 'arn-smart-site-utilities-for-elementor' ),
					/* translators: %d: Most products in the comparison. */
					'compare'  => __( 'You can compare up to %d products. Remove one first.', 'arn-smart-site-utilities-for-elementor' ),
				),
				'error'   => __( 'The list could not be changed. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
				'storage' => __( 'This browser does not allow saving the list.', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		wp_add_inline_script( 'arnsmesu-commerce-lists', 'var arnsmesuLists = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Wishlist and compare buttons of a product: on product pages after the add
	 * to cart form, and on product cards after the add to cart button.
	 * commerce-lists.js sets aria-pressed from the list.
	 */
	public static function product_buttons() {
		$product = isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$lists = array_values( array_filter( array_keys( self::LIMITS ), array( __CLASS__, 'enabled' ) ) );
		if ( ! $lists ) {
			return;
		}
		self::enqueue();
		$name = wp_strip_all_tags( $product->get_name() );
		echo '<div class="arnsmesu-list-buttons">';
		foreach ( $lists as $list ) {
			if ( 'wishlist' === $list ) {
				$text = __( 'Wishlist', 'arn-smart-site-utilities-for-elementor' );
				/* translators: %s: Product name. */
				$label = sprintf( __( 'Wishlist: %s', 'arn-smart-site-utilities-for-elementor' ), $name );
			} else {
				$text = __( 'Compare', 'arn-smart-site-utilities-for-elementor' );
				/* translators: %s: Product name. */
				$label = sprintf( __( 'Compare: %s', 'arn-smart-site-utilities-for-elementor' ), $name );
			}
			printf(
				'<button type="button" class="arnsmesu-list-toggle arnsmesu-list-toggle--%1$s" data-arnsmesu-list-toggle="%1$s" data-product-id="%2$d" aria-pressed="false" aria-label="%3$s">%4$s</button>',
				esc_attr( $list ),
				(int) $product->get_id(),
				esc_attr( $label ),
				esc_html( $text )
			);
		}
		echo '</div>';
	}

	public static function wishlist_shortcode() {
		return self::shortcode( 'wishlist' );
	}

	public static function compare_shortcode() {
		return self::shortcode( 'compare' );
	}

	/**
	 * The box of a list page. A logged-in customer's list is drawn right away; a
	 * visitor's list is in the browser, so the lists script asks for it.
	 *
	 * @param string $list wishlist or compare.
	 * @return string
	 */
	private static function shortcode( $list ) {
		if ( ! self::enabled( $list ) ) {
			return '';
		}
		self::enqueue();
		if ( is_user_logged_in() ) {
			$inner = self::render_view( $list, self::user_list( $list, get_current_user_id() ) );
		} else {
			$inner = '<p>' . esc_html__( 'Loading the list.', 'arn-smart-site-utilities-for-elementor' ) . '</p>'
				. '<noscript><p>' . esc_html__( 'This list is kept in your browser: turn on JavaScript to see it.', 'arn-smart-site-utilities-for-elementor' ) . '</p></noscript>';
		}
		return '<div class="arnsmesu-list arnsmesu-list--' . esc_attr( $list ) . '" data-arnsmesu-list-view="' . esc_attr( $list ) . '">' . $inner . '</div>';
	}

	/**
	 * A list as HTML: the wishlist as product rows, the comparison as a table.
	 *
	 * @param string $list wishlist or compare.
	 * @param int[]  $ids  Product IDs in list order.
	 * @return string
	 */
	public static function render_view( $list, $ids ) {
		$products = array();
		// Products that are no longer visible are skipped and leave their place to the next ones.
		foreach ( self::clean_ids( $ids, $list, self::LIMITS['wishlist'] ) as $product_id ) {
			$product = self::visible_product( $product_id );
			if ( $product ) {
				$products[] = $product;
			}
			if ( count( $products ) >= self::LIMITS[ $list ] ) {
				break;
			}
		}
		if ( ! $products ) {
			$empty = 'wishlist' === $list ? __( 'Your wishlist is empty.', 'arn-smart-site-utilities-for-elementor' ) : __( 'No products to compare yet.', 'arn-smart-site-utilities-for-elementor' );
			return '<div class="arnsmesu-list__empty"><p>' . esc_html( $empty ) . '</p><p><a class="button" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Browse products', 'arn-smart-site-utilities-for-elementor' ) . '</a></p></div>';
		}
		$previous_product = isset( $GLOBALS['product'] ) ? $GLOBALS['product'] : null;
		ob_start();
		if ( 'wishlist' === $list ) {
			self::render_wishlist( $products );
		} else {
			self::render_compare( $products );
		}
		$html = (string) ob_get_clean();
		$GLOBALS['product'] = $previous_product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restoring WooCommerce's global product.
		return $html;
	}

	/**
	 * Stock text of a product: WooCommerce's availability, "In stock" when it has none.
	 *
	 * @param WC_Product $product Product.
	 * @return string HTML.
	 */
	private static function availability( $product ) {
		$availability = $product->get_availability();
		$text         = isset( $availability['availability'] ) ? (string) $availability['availability'] : '';
		$class        = isset( $availability['class'] ) ? (string) $availability['class'] : '';
		if ( '' === $text ) {
			$text = $product->is_in_stock() ? __( 'In stock', 'arn-smart-site-utilities-for-elementor' ) : __( 'Out of stock', 'arn-smart-site-utilities-for-elementor' );
		}
		return '<span class="stock ' . esc_attr( $class ) . '">' . esc_html( wp_strip_all_tags( $text ) ) . '</span>';
	}

	/** WooCommerce's add to cart button of product lists, for the given product. */
	private static function cart_button( $product ) {
		$GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's global product, read by its loop button; render_view() restores it.
		woocommerce_template_loop_add_to_cart();
	}

	private static function remove_button( $list, $product ) {
		$name = wp_strip_all_tags( $product->get_name() );
		/* translators: %s: Product name. */
		$label = 'wishlist' === $list ? sprintf( __( 'Remove %s from the wishlist', 'arn-smart-site-utilities-for-elementor' ), $name ) : sprintf( __( 'Remove %s from the comparison', 'arn-smart-site-utilities-for-elementor' ), $name );
		printf(
			'<button type="button" class="arnsmesu-list__remove" data-arnsmesu-list-remove="%1$s" data-product-id="%2$d" aria-label="%3$s">%4$s</button>',
			esc_attr( $list ),
			(int) $product->get_id(),
			esc_attr( $label ),
			esc_html__( 'Remove', 'arn-smart-site-utilities-for-elementor' )
		);
	}

	/** @param WC_Product[] $products Products of the wishlist. */
	private static function render_wishlist( $products ) {
		?>
		<ul class="arnsmesu-wishlist">
			<?php foreach ( $products as $product ) : ?>
				<li class="arnsmesu-wishlist__item">
					<a class="arnsmesu-wishlist__image" href="<?php echo esc_url( $product->get_permalink() ); ?>" tabindex="-1" aria-hidden="true">
						<?php echo $product->get_image( 'woocommerce_thumbnail', array( 'alt' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce image markup. ?>
					</a>
					<div class="arnsmesu-wishlist__info">
						<a class="arnsmesu-wishlist__name" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
						<span class="price"><?php echo wp_kses( $product->get_price_html(), ARNSMESU_Text_Support::price_allowed_html() ); ?></span>
						<?php echo self::availability( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in availability(). ?>
					</div>
					<div class="arnsmesu-wishlist__actions">
						<?php
						self::cart_button( $product );
						self::remove_button( 'wishlist', $product );
						?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Visible attributes of the products, one row each: label and value text per product.
	 *
	 * @param WC_Product[] $products Products of the comparison.
	 * @return array<string,array{label:string,values:array<int,string>}>
	 */
	private static function attribute_rows( $products ) {
		$rows = array();
		foreach ( $products as $product ) {
			foreach ( $product->get_attributes() as $attribute ) {
				if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_visible() ) {
					continue;
				}
				$name   = $attribute->get_name();
				$key    = sanitize_title( $name );
				$values = $attribute->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $name, array( 'fields' => 'names' ) ) : $attribute->get_options();
				if ( ! isset( $rows[ $key ] ) ) {
					$rows[ $key ] = array(
						'label'  => wc_attribute_label( $name, $product ),
						'values' => array(),
					);
				}
				$rows[ $key ]['values'][ $product->get_id() ] = implode( ', ', array_map( 'strval', (array) $values ) );
			}
		}
		return $rows;
	}

	/** @param WC_Product[] $products Products of the comparison. */
	private static function render_compare( $products ) {
		$missing = '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'Not specified', 'arn-smart-site-utilities-for-elementor' ) . '</span>';
		?>
		<div class="arnsmesu-compare" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'Product comparison', 'arn-smart-site-utilities-for-elementor' ); ?>">
			<table class="arnsmesu-compare__table">
				<thead>
					<tr>
						<td></td>
						<?php foreach ( $products as $product ) : ?>
							<th scope="col">
								<a class="arnsmesu-compare__image" href="<?php echo esc_url( $product->get_permalink() ); ?>" tabindex="-1" aria-hidden="true">
									<?php echo $product->get_image( 'woocommerce_thumbnail', array( 'alt' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce image markup. ?>
								</a>
								<a href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
								<?php self::remove_button( 'compare', $product ); ?>
							</th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Price', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<?php foreach ( $products as $product ) : ?>
							<td class="price"><?php echo wp_kses( $product->get_price_html(), ARNSMESU_Text_Support::price_allowed_html() ); ?></td>
						<?php endforeach; ?>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Availability', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<?php foreach ( $products as $product ) : ?>
							<td><?php echo self::availability( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in availability(). ?></td>
						<?php endforeach; ?>
					</tr>
					<?php foreach ( self::attribute_rows( $products ) as $row ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
							<?php foreach ( $products as $product ) : ?>
								<td><?php echo isset( $row['values'][ $product->get_id() ] ) && '' !== $row['values'][ $product->get_id() ] ? esc_html( $row['values'][ $product->get_id() ] ) : $missing; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $missing is escaped above. ?></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><span class="screen-reader-text"><?php esc_html_e( 'Add to cart', 'arn-smart-site-utilities-for-elementor' ); ?></span></th>
						<?php foreach ( $products as $product ) : ?>
							<td><?php self::cart_button( $product ); ?></td>
						<?php endforeach; ?>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * @param array $exporters Exporters (wp_privacy_personal_data_exporters).
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters[ self::PRIVACY_KEY ] = array(
			'exporter_friendly_name' => __( 'Wishlist and comparison', 'arn-smart-site-utilities-for-elementor' ),
			'callback'               => array( __CLASS__, 'privacy_export' ),
		);
		return $exporters;
	}

	/**
	 * @param array $erasers Erasers (wp_privacy_personal_data_erasers).
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers[ self::PRIVACY_KEY ] = array(
			'eraser_friendly_name' => __( 'Wishlist and comparison', 'arn-smart-site-utilities-for-elementor' ),
			'callback'             => array( __CLASS__, 'privacy_erase' ),
		);
		return $erasers;
	}

	/**
	 * The products of the customer's saved lists on this site, one item each, by
	 * name and (while it is published) address.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (both lists fit on the first).
	 * @return array
	 */
	public static function privacy_export( $email, $page = 1 ) {
		$user  = get_user_by( 'email', $email );
		$items = array();
		if ( $user ) {
			$groups = array(
				'wishlist' => __( 'Wishlist', 'arn-smart-site-utilities-for-elementor' ),
				'compare'  => __( 'Product comparison', 'arn-smart-site-utilities-for-elementor' ),
			);
			foreach ( $groups as $list => $label ) {
				foreach ( self::user_list( $list, $user->ID ) as $product_id ) {
					$name = get_the_title( $product_id );
					$data = array(
						array(
							'name'  => __( 'Product', 'arn-smart-site-utilities-for-elementor' ),
							/* translators: %d: Product ID. */
							'value' => '' !== $name ? $name : sprintf( __( 'Product #%d', 'arn-smart-site-utilities-for-elementor' ), $product_id ),
						),
					);
					if ( 'publish' === get_post_status( $product_id ) ) {
						$data[] = array(
							'name'  => __( 'Product address', 'arn-smart-site-utilities-for-elementor' ),
							'value' => (string) get_permalink( $product_id ),
						);
					}
					$items[] = array(
						'group_id'    => 'arnsmesu-' . $list,
						'group_label' => $label,
						'item_id'     => 'arnsmesu-' . $list . '-' . $product_id,
						'data'        => $data,
					);
				}
			}
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Removes the customer's saved lists on this site.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page (both lists go at once).
	 * @return array
	 */
	public static function privacy_erase( $email, $page = 1 ) {
		$user    = get_user_by( 'email', $email );
		$removed = false;
		if ( $user ) {
			foreach ( array_keys( self::LIMITS ) as $list ) {
				if ( false !== get_user_option( 'arnvx_' . $list, $user->ID ) ) {
					$removed = delete_user_option( $user->ID, 'arnvx_' . $list ) || $removed;
				}
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
