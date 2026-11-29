<?php
/**
 * Memberships: the plan (bilet-e/ONERI.md K26): the post type arnsmesu_plan, not published on its own
 * (no single page, archive, search, feed or REST route), with its details box.
 *
 * A plan has a name (title), a description (the text), a price (0: free), how it is paid
 * (_arnvx_ms_billing: "once" here) and how long it lasts: a number of days, months or years, or
 * without an end (_arnvx_ms_length, _arnvx_ms_unit). The lines shown with it (_arnvx_ms_features)
 * and whether new members may join (_arnvx_ms_open).
 *
 * One plan at a time (one_plan()): while a plan is published, another one is saved as a draft and
 * its edit screen says why; a translation of the published plan is not a second plan, and a plan
 * already published (for example by ARN Smart Vendix, which takes many) is never unpublished. The
 * plan that this plugin sells is the first published plan paid once (the_plan()); a plan that
 * renews automatically in ARN Smart Vendix is kept as it is (its box keeps its payment) and is not
 * sold here.
 *
 * The name carries this plugin's prefix (WordPress.org's rule); ARN Smart Vendix keeps plans under
 * its own name and moves them over when it takes the module over. Plans hold prices: only managers of members (arnvx_manage_members;
 * administrators) edit them. Posts are content: uninstalling leaves them.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships_Plans {

	/** Post type of a plan. */
	const POST_TYPE = 'arnsmesu_plan';

	/** Nonce action and field of the details box. */
	const NONCE = 'arnsmesu_ms_plan';

	/** Units of a plan's length. */
	const UNITS = array( 'day', 'month', 'year', 'forever' );

	/** Longest length of a plan in its unit. */
	const MAX_LENGTH = 999;

	/** Most lines shown with the plan. */
	const MAX_FEATURES = 12;

	/** Highest price of a plan. */
	const MAX_PRICE = 100000;

	/** Transient prefix of the "saved as a draft" notice of a user. */
	const DRAFTED = 'arnsmesu_ms_drafted_';

	/** @var array<int,array|null> Plans read in this request. */
	private static $cache = array();

	/**
	 * init: the post type (while the module is on).
	 *
	 * @return void
	 */
	public static function register() {
		$cap = ARNSMESU_Memberships::CAP;
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Membership plans', 'arn-smart-site-utilities-for-elementor' ),
					'singular_name' => __( 'Membership plan', 'arn-smart-site-utilities-for-elementor' ),
					'add_new_item'  => __( 'Add New Plan', 'arn-smart-site-utilities-for-elementor' ),
					'edit_item'     => __( 'Edit Plan', 'arn-smart-site-utilities-for-elementor' ),
					'new_item'      => __( 'New Plan', 'arn-smart-site-utilities-for-elementor' ),
					'search_items'  => __( 'Search Plans', 'arn-smart-site-utilities-for-elementor' ),
					'not_found'     => __( 'No plans found.', 'arn-smart-site-utilities-for-elementor' ),
					'all_items'     => __( 'All Plans', 'arn-smart-site-utilities-for-elementor' ),
					'menu_name'     => __( 'Membership plans', 'arn-smart-site-utilities-for-elementor' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				// The Memberships screen (ARN Utilities → Memberships) links to the plan.
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'editor', 'page-attributes' ),
				'map_meta_cap'        => false,
				'capabilities'        => array(
					'edit_post'              => $cap,
					'read_post'              => $cap,
					'delete_post'            => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'delete_posts'           => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
					'delete_others_posts'    => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
					'create_posts'           => $cap,
				),
			)
		);
	}

	/**
	 * Hooks of the details box and the one-plan notice (admin, module on).
	 *
	 * @return void
	 */
	public static function admin_init() {
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'one_plan_notice' ) );
	}

	/**
	 * add_meta_boxes: the details box.
	 *
	 * @return void
	 */
	public static function add_box() {
		add_meta_box( 'arnsmesu-ms-plan', __( 'Plan details', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'render_box' ), self::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * The details box.
	 *
	 * @param WP_Post $post Plan.
	 * @return void
	 */
	public static function render_box( $post ) {
		$plan = self::read( (int) $post->ID );
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce' );
		?>
		<?php if ( 'once' !== $plan['billing'] ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'This plan renews automatically, which ARN Smart Vendix does. It is kept as it is and is not sold here; members who have it keep their access until it ends.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php endif; ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="arnsmesu-ms-price"><?php esc_html_e( 'Price', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
				<td>
					<input type="text" inputmode="decimal" id="arnsmesu-ms-price" name="arnsmesu_ms[price]" value="<?php echo esc_attr( (string) $plan['price'] ); ?>" class="small-text" aria-describedby="arnsmesu-ms-price-help">
					<p class="description" id="arnsmesu-ms-price-help"><?php esc_html_e( '0 makes the plan free: members join at once. A paid plan is paid once, for its length, through the WooCommerce checkout.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="arnsmesu-ms-length"><?php esc_html_e( 'Length', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
				<td>
					<input type="number" min="1" max="<?php echo esc_attr( (string) self::MAX_LENGTH ); ?>" id="arnsmesu-ms-length" name="arnsmesu_ms[length]" value="<?php echo esc_attr( (string) $plan['length'] ); ?>" class="small-text">
					<select name="arnsmesu_ms[unit]" aria-label="<?php esc_attr_e( 'Unit of the length', 'arn-smart-site-utilities-for-elementor' ); ?>">
						<?php foreach ( self::unit_labels() as $unit => $label ) : ?>
							<option value="<?php echo esc_attr( $unit ); ?>" <?php selected( $unit, $plan['unit'] ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'When the time is up the member keeps the account and joins again with the same button.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="arnsmesu-ms-features"><?php esc_html_e( 'What members get', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
				<td>
					<textarea id="arnsmesu-ms-features" name="arnsmesu_ms[features]" rows="5" class="large-text" aria-describedby="arnsmesu-ms-features-help"><?php echo esc_textarea( implode( "\n", $plan['features'] ) ); ?></textarea>
					<p class="description" id="arnsmesu-ms-features-help"><?php esc_html_e( 'One line each, at most 12. Shown with the sign-up.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Sign-ups', 'arn-smart-site-utilities-for-elementor' ); ?></th>
				<td><label><input type="checkbox" name="arnsmesu_ms[open]" value="1" <?php checked( $plan['open'] ); ?>> <?php esc_html_e( 'New members may join this plan', 'arn-smart-site-utilities-for-elementor' ); ?></label></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * save_post: writes the box's fields (nonce, the plan capability; not on autosaves and revisions).
	 *
	 * @param int     $post_id Plan.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::NONCE . '_nonce' ] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$fields = isset( $_POST['arnsmesu_ms'] ) && is_array( $_POST['arnsmesu_ms'] ) ? wp_unslash( $_POST['arnsmesu_ms'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned by write().
		self::write( (int) $post_id, $fields );
	}

	/**
	 * Writes a plan's fields, cleaned (the box and the tests). A plan is paid once; a plan that
	 * renews in ARN Smart Vendix keeps its payment and its period.
	 *
	 * @param int   $post_id Plan.
	 * @param array $fields  price, length, unit, features (text or list), open.
	 * @return void
	 */
	public static function write( $post_id, array $fields ) {
		$unit   = isset( $fields['unit'] ) && in_array( $fields['unit'], self::UNITS, true ) ? (string) $fields['unit'] : 'year';
		$length = isset( $fields['length'] ) && is_scalar( $fields['length'] ) ? max( 1, min( self::MAX_LENGTH, absint( $fields['length'] ) ) ) : 1;
		$lines  = isset( $fields['features'] ) ? $fields['features'] : '';
		$lines  = is_array( $lines ) ? $lines : explode( "\n", is_scalar( $lines ) ? (string) $lines : '' );
		$clean  = array();
		foreach ( $lines as $line ) {
			$line = is_scalar( $line ) ? trim( sanitize_text_field( (string) $line ) ) : '';
			if ( '' !== $line && count( $clean ) < self::MAX_FEATURES ) {
				$clean[] = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 120 ) : substr( $line, 0, 120 );
			}
		}
		update_post_meta( $post_id, '_arnvx_ms_price', self::price_value( isset( $fields['price'] ) ? $fields['price'] : 0 ) );
		if ( 'recurring' !== get_post_meta( $post_id, '_arnvx_ms_billing', true ) ) {
			update_post_meta( $post_id, '_arnvx_ms_billing', 'once' );
		}
		update_post_meta( $post_id, '_arnvx_ms_length', $length );
		update_post_meta( $post_id, '_arnvx_ms_unit', $unit );
		update_post_meta( $post_id, '_arnvx_ms_features', implode( "\n", $clean ) );
		update_post_meta( $post_id, '_arnvx_ms_open', ! empty( $fields['open'] ) ? '1' : '0' );
		unset( self::$cache[ (int) $post_id ] );
	}

	/**
	 * A price as stored: a decimal string within 0 and MAX_PRICE, in the store's decimals.
	 *
	 * @param mixed $raw Submitted price.
	 * @return string
	 */
	private static function price_value( $raw ) {
		$raw = is_scalar( $raw ) ? str_replace( ',', '.', trim( (string) $raw ) ) : '';
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return '0';
		}
		$decimals = function_exists( 'wc_get_price_decimals' ) ? max( 0, min( 4, (int) wc_get_price_decimals() ) ) : 2;
		return (string) round( max( 0, min( self::MAX_PRICE, (float) $raw ) ), $decimals );
	}

	/**
	 * A plan's fields (any post status; read() does not ask whether it may be sold).
	 *
	 * @param int $post_id Plan.
	 * @return array id, title, description, price, billing, length, unit, features, open, status.
	 */
	public static function read( $post_id ) {
		$post_id = (int) $post_id;
		$post    = $post_id > 0 ? get_post( $post_id ) : null;
		$meta    = static function ( $key, $default ) use ( $post_id ) {
			$value = $post_id > 0 ? get_post_meta( $post_id, $key, true ) : '';
			return '' === $value ? $default : $value;
		};
		$unit    = (string) $meta( '_arnvx_ms_unit', 'year' );
		$lines   = (string) $meta( '_arnvx_ms_features', '' );
		return array(
			'id'          => $post_id,
			'title'       => $post instanceof WP_Post ? wp_strip_all_tags( get_the_title( $post ) ) : '',
			'description' => $post instanceof WP_Post ? (string) $post->post_content : '',
			'price'       => (float) $meta( '_arnvx_ms_price', 0 ),
			'billing'     => 'recurring' === $meta( '_arnvx_ms_billing', 'once' ) ? 'recurring' : 'once',
			'length'      => max( 1, min( self::MAX_LENGTH, (int) $meta( '_arnvx_ms_length', 1 ) ) ),
			'unit'        => in_array( $unit, self::UNITS, true ) ? $unit : 'year',
			'features'    => '' === $lines ? array() : array_values( array_filter( array_map( 'trim', explode( "\n", $lines ) ) ) ),
			'open'        => '0' !== (string) $meta( '_arnvx_ms_open', '1' ),
			'status'      => $post instanceof WP_Post ? (string) $post->post_status : '',
		);
	}

	/**
	 * A published plan, cached for the request.
	 *
	 * @param int $post_id Plan.
	 * @return array|null
	 */
	public static function get( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return null;
		}
		if ( ! array_key_exists( $post_id, self::$cache ) ) {
			$post                    = get_post( $post_id );
			self::$cache[ $post_id ] = $post instanceof WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status ? self::read( $post_id ) : null;
		}
		return self::$cache[ $post_id ];
	}

	/**
	 * Whether this plugin sells a plan: published and paid once.
	 *
	 * @param array|null $plan Plan (get()).
	 * @return bool
	 */
	public static function sellable( $plan ) {
		return is_array( $plan ) && 'publish' === $plan['status'] && 'once' === $plan['billing'];
	}

	/**
	 * The plan this plugin sells: the first published plan paid once (in its order), of the
	 * default language.
	 *
	 * @return array|null
	 */
	public static function the_plan() {
		// get_posts() runs without query filters by default, so plans of every language count.
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$plan = self::get( self::original_id( (int) $id ) );
			if ( self::sellable( $plan ) ) {
				return $plan;
			}
		}
		return null;
	}

	/**
	 * The plan of the default language of a post: a membership belongs to it, whatever the
	 * language of the page it was bought on.
	 *
	 * @param int $post_id Plan (any language).
	 * @return int
	 */
	public static function original_id( $post_id ) {
		return ARNSMESU_Multilingual::original_id( (int) $post_id, self::POST_TYPE );
	}

	/* One plan at a time ---------------------------------------------------------------- */

	/**
	 * wp_insert_post_data: a plan that would be published (or scheduled) while another plan is
	 * published is saved as a draft (the editor and code alike).
	 *
	 * @param array $data    Post data about to be saved.
	 * @param array $postarr The data given to wp_insert_post().
	 * @return array
	 */
	public static function one_plan( $data, $postarr ) {
		if ( ! is_array( $data ) || ! isset( $data['post_type'], $data['post_status'] ) || self::POST_TYPE !== $data['post_type'] || ! in_array( $data['post_status'], array( 'publish', 'future' ), true ) ) {
			return $data;
		}
		$id = is_array( $postarr ) && isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		if ( self::other_published( $id ) > 0 ) {
			$data['post_status'] = 'draft';
			set_transient( self::DRAFTED . get_current_user_id(), 1, MINUTE_IN_SECONDS );
		}
		return $data;
	}

	/**
	 * Another published or scheduled plan than this one (and than its translations).
	 *
	 * @param int $post_id Plan (0 for a new one).
	 * @return int The other plan, 0 for none.
	 */
	public static function other_published( $post_id ) {
		$post_id  = (int) $post_id;
		$original = $post_id > 0 ? self::original_id( $post_id ) : 0;
		// get_posts() runs without query filters by default, so every language counts.
		$others = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => array( 'publish', 'future' ),
				'numberposts' => 50,
				'fields'      => 'ids',
				'exclude'     => $post_id > 0 ? array( $post_id ) : array(),
			)
		);
		foreach ( $others as $other ) {
			if ( $original > 0 && self::original_id( (int) $other ) === $original ) {
				continue;
			}
			return (int) $other;
		}
		return 0;
	}

	/**
	 * admin_notices: on a plan's edit screen, why it was saved as a draft, or that it cannot be
	 * published while another plan is.
	 *
	 * @return void
	 */
	public static function one_plan_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		$key     = self::DRAFTED . get_current_user_id();
		$drafted = (bool) get_transient( $key );
		$post    = get_post();
		$blocked = $post instanceof WP_Post && ! in_array( $post->post_status, array( 'publish', 'future' ), true ) && self::other_published( (int) $post->ID ) > 0;
		if ( ! $drafted && ! $blocked ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'This edition has one membership plan: while another plan is published, this one stays a draft. Unpublish the other plan first, then publish this one.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
	}

	/* Length and price ------------------------------------------------------------------------ */

	/**
	 * When a membership that starts (or is extended) at a time ends.
	 *
	 * @param array $plan Plan.
	 * @param int   $from Start (Unix time).
	 * @return string|null UTC "Y-m-d H:i:s"; null for a plan without an end.
	 */
	public static function end_after( array $plan, $from ) {
		if ( 'forever' === $plan['unit'] ) {
			return null;
		}
		$date = new DateTimeImmutable( '@' . (int) $from );
		$date = $date->modify( '+' . (int) $plan['length'] . ' ' . $plan['unit'] );
		return $date->format( 'Y-m-d H:i:s' );
	}

	/**
	 * The units of a plan's length, for people.
	 *
	 * @return array<string,string>
	 */
	public static function unit_labels() {
		return array(
			'day'     => __( 'days', 'arn-smart-site-utilities-for-elementor' ),
			'month'   => __( 'months', 'arn-smart-site-utilities-for-elementor' ),
			'year'    => __( 'years', 'arn-smart-site-utilities-for-elementor' ),
			'forever' => __( 'no end', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * What a plan costs and for how long, for people ("€30.00 for 3 months", "Free for 1 year", "Free").
	 *
	 * @param array $plan Plan.
	 * @return string Plain text.
	 */
	public static function price_label( array $plan ) {
		$money = $plan['price'] > 0 ? ARNSMESU_Memberships::money( $plan['price'] ) : __( 'Free', 'arn-smart-site-utilities-for-elementor' );
		if ( 'forever' === $plan['unit'] ) {
			return $money;
		}
		$units = array(
			/* translators: 1: price, 2: number of days. */
			'day'   => _n( '%1$s for %2$d day', '%1$s for %2$d days', (int) $plan['length'], 'arn-smart-site-utilities-for-elementor' ),
			/* translators: 1: price, 2: number of months. */
			'month' => _n( '%1$s for %2$d month', '%1$s for %2$d months', (int) $plan['length'], 'arn-smart-site-utilities-for-elementor' ),
			/* translators: 1: price, 2: number of years. */
			'year'  => _n( '%1$s for %2$d year', '%1$s for %2$d years', (int) $plan['length'], 'arn-smart-site-utilities-for-elementor' ),
		);
		return sprintf( $units[ $plan['unit'] ], $money, (int) $plan['length'] );
	}

	/**
	 * Forgets the plans read in this request (tests).
	 *
	 * @return void
	 */
	public static function forget() {
		self::$cache = array();
	}
}
