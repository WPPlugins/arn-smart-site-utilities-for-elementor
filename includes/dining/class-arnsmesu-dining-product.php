<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1a): the "Menu" tab of WooCommerce's product data box —
 * the option groups editor (add, remove and order groups and choices; dining-admin.js, no
 * library) and the "May contain" allergens of a dish.
 *
 * The editor's fields have no names: on submit the script writes the groups as JSON into
 * arnsmesu_dn_options_json, which holds the saved groups until then (so a page without the
 * script saves them unchanged). Saved on woocommerce_process_product_meta with the tab's own
 * nonce, for users who may edit the product; ARNSMESU_Dining_Options::sanitize() cleans the
 * groups, and groups it drops (no name, no choice, over the limit) are named in a notice after
 * the save (redirect_post_location adds arnsmesu_dn_dropped).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Product {

	/** Nonce action of the tab. */
	const NONCE = 'arnsmesu_dn_product';

	/** Field of the groups' JSON. */
	const FIELD_JSON = 'arnsmesu_dn_options_json';

	/** Field of the "May contain" allergens. */
	const FIELD_MAY_CONTAIN = 'arnsmesu_dn_may_contain';

	/** Request argument of the notice about dropped groups. */
	const DROPPED_ARG = 'arnsmesu_dn_dropped';

	/** Handle of the admin style and script. */
	const HANDLE = 'arnsmesu-dining-admin';

	/** @var int Groups the last save dropped (redirect()). */
	private static $dropped = 0;

	/**
	 * While the module runs, on wp-admin requests.
	 *
	 * @return void
	 */
	public static function boot() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * woocommerce_product_data_tabs: the "Menu" tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function tab( $tabs ) {
		$tabs = is_array( $tabs ) ? $tabs : array();

		$tabs['arnsmesu_dn'] = array(
			'label'    => __( 'Menu', 'arn-smart-site-utilities-for-elementor' ),
			'target'   => 'arnsmesu_dn_product_data',
			'class'    => array(),
			'priority' => 75,
		);
		return $tabs;
	}

	/**
	 * woocommerce_product_data_panels: the tab's panel.
	 *
	 * @return void
	 */
	public static function panel() {
		global $post;
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$clean       = ARNSMESU_Dining_Options::sanitize( (string) get_post_meta( $post->ID, ARNSMESU_Dining_Options::META, true ) );
		$groups      = $clean['groups'];
		$may_contain = get_post_meta( $post->ID, ARNSMESU_Dining_Options::META_MAY_CONTAIN, true );
		$may_contain = is_array( $may_contain ) ? array_map( 'absint', $may_contain ) : array();
		$allergens   = ARNSMESU_Dining_Terms::all_by_key( ARNSMESU_Dining_Terms::ALLERGEN );
		$options_on  = ! empty( ARNSMESU_Dining::setting( 'options' ) );
		include __DIR__ . '/views/product-tab.php';
	}

	/**
	 * One group of the editor.
	 *
	 * @param array|null             $group     Group (ARNSMESU_Dining_Options::sanitize()); null for the empty template.
	 * @param array<string,WP_Term> $allergens Allergen terms by key.
	 * @return void
	 */
	public static function group_row( $group, array $allergens ) {
		$group = is_array( $group ) ? $group : array(
			'id'       => '',
			'name'     => '',
			'type'     => 'single',
			'required' => false,
			'min'      => 0,
			'max'      => 0,
			'choices'  => array(),
		);
		?>
		<fieldset class="arnsmesu-dn-group-row" data-arnsmesu-dn-group>
			<legend><?php esc_html_e( 'Option group', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
			<input type="hidden" data-field="id" value="<?php echo esc_attr( $group['id'] ); ?>">
			<p class="arnsmesu-dn-row">
				<label><?php esc_html_e( 'Name', 'arn-smart-site-utilities-for-elementor' ); ?>
					<input type="text" data-field="name" maxlength="<?php echo esc_attr( (string) ARNSMESU_Dining_Options::NAME_MAX ); ?>" value="<?php echo esc_attr( $group['name'] ); ?>" placeholder="<?php esc_attr_e( 'Extras', 'arn-smart-site-utilities-for-elementor' ); ?>">
				</label>
				<label><?php esc_html_e( 'Guests choose', 'arn-smart-site-utilities-for-elementor' ); ?>
					<select data-field="type">
						<option value="single" <?php selected( 'single', $group['type'] ); ?>><?php esc_html_e( 'One', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<option value="multi" <?php selected( 'multi', $group['type'] ); ?>><?php esc_html_e( 'Several', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					</select>
				</label>
				<label><input type="checkbox" data-field="required" <?php checked( $group['required'] ); ?>> <?php esc_html_e( 'Required', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<label><?php esc_html_e( 'At least', 'arn-smart-site-utilities-for-elementor' ); ?>
					<input type="number" class="small-text" data-field="min" min="0" max="<?php echo esc_attr( (string) ARNSMESU_Dining_Options::MAX_CHOICES ); ?>" value="<?php echo esc_attr( (string) $group['min'] ); ?>">
				</label>
				<label><?php esc_html_e( 'At most (0: any)', 'arn-smart-site-utilities-for-elementor' ); ?>
					<input type="number" class="small-text" data-field="max" min="0" max="<?php echo esc_attr( (string) ARNSMESU_Dining_Options::MAX_CHOICES ); ?>" value="<?php echo esc_attr( (string) $group['max'] ); ?>">
				</label>
			</p>
			<table class="widefat striped arnsmesu-dn-choices">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Choice', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Extra price', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sold out', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Default', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Allergens', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?></span></th>
					</tr>
				</thead>
				<tbody data-arnsmesu-dn-choices>
					<?php
					foreach ( $group['choices'] as $choice ) {
						self::choice_row( $choice, $allergens );
					}
					?>
				</tbody>
			</table>
			<p class="arnsmesu-dn-row-actions">
				<button type="button" class="button" data-arnsmesu-dn-add-choice><?php esc_html_e( 'Add choice', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" class="button" data-arnsmesu-dn-move="up"><?php esc_html_e( 'Move group up', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" class="button" data-arnsmesu-dn-move="down"><?php esc_html_e( 'Move group down', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" class="button-link button-link-delete" data-arnsmesu-dn-remove><?php esc_html_e( 'Remove group', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * One choice of the editor.
	 *
	 * @param array|null             $choice    Choice; null for the empty template.
	 * @param array<string,WP_Term> $allergens Allergen terms by key.
	 * @return void
	 */
	public static function choice_row( $choice, array $allergens ) {
		$choice = is_array( $choice ) ? $choice : array(
			'id'        => '',
			'name'      => '',
			'price'     => '',
			'sold_out'  => false,
			'default'   => false,
			'allergens' => array(),
		);
		$price  = '' !== $choice['price'] && 0.0 !== (float) $choice['price'] ? wc_format_localized_price( $choice['price'] ) : '';
		?>
		<tr data-arnsmesu-dn-choice>
			<td>
				<input type="hidden" data-field="id" value="<?php echo esc_attr( $choice['id'] ); ?>">
				<input type="text" data-field="name" maxlength="<?php echo esc_attr( (string) ARNSMESU_Dining_Options::NAME_MAX ); ?>" value="<?php echo esc_attr( $choice['name'] ); ?>" aria-label="<?php esc_attr_e( 'Choice', 'arn-smart-site-utilities-for-elementor' ); ?>">
			</td>
			<td><input type="text" class="short wc_input_price" data-field="price" inputmode="decimal" value="<?php echo esc_attr( $price ); ?>" aria-label="<?php esc_attr_e( 'Extra price', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
			<td><input type="checkbox" data-field="sold_out" <?php checked( $choice['sold_out'] ); ?> aria-label="<?php esc_attr_e( 'Sold out', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
			<td><input type="checkbox" data-field="default" <?php checked( $choice['default'] ); ?> aria-label="<?php esc_attr_e( 'Chosen by default', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
			<td>
				<select multiple size="3" data-field="allergens" aria-label="<?php esc_attr_e( 'Allergens of this choice', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<?php foreach ( $allergens as $key => $term ) : ?>
						<option value="<?php echo esc_attr( (string) $key ); ?>" <?php selected( in_array( (string) $key, $choice['allergens'], true ) ); ?>><?php echo esc_html( $term->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td class="arnsmesu-dn-choice-actions">
				<button type="button" class="button-link" data-arnsmesu-dn-move="up"><?php esc_html_e( 'Up', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" class="button-link" data-arnsmesu-dn-move="down"><?php esc_html_e( 'Down', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<button type="button" class="button-link button-link-delete" data-arnsmesu-dn-remove><?php esc_html_e( 'Remove', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</td>
		</tr>
		<?php
	}

	/**
	 * woocommerce_process_product_meta: saves the groups and the "May contain" allergens.
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE . '_nonce' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST[ self::FIELD_JSON ] ) && is_string( $_POST[ self::FIELD_JSON ] ) ) {
			// JSON of the editor; ARNSMESU_Dining_Options::sanitize() cleans every value of it.
			$raw   = wp_unslash( $_POST[ self::FIELD_JSON ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$clean = ARNSMESU_Dining_Options::sanitize( $raw, self::$dropped );
			if ( array() === $clean['groups'] ) {
				delete_post_meta( $post_id, ARNSMESU_Dining_Options::META );
			} else {
				update_post_meta( $post_id, ARNSMESU_Dining_Options::META, wp_slash( (string) wp_json_encode( $clean, JSON_UNESCAPED_UNICODE ) ) );
			}
			if ( self::$dropped > 0 ) {
				add_filter( 'redirect_post_location', array( __CLASS__, 'redirect' ) );
			}
		}
		$may_contain = isset( $_POST[ self::FIELD_MAY_CONTAIN ] ) && is_array( $_POST[ self::FIELD_MAY_CONTAIN ] ) ? array_map( 'absint', wp_unslash( $_POST[ self::FIELD_MAY_CONTAIN ] ) ) : array();
		$may_contain = ARNSMESU_Dining_Options::sanitize_may_contain( $may_contain );
		if ( array() === $may_contain ) {
			delete_post_meta( $post_id, ARNSMESU_Dining_Options::META_MAY_CONTAIN );
		} else {
			update_post_meta( $post_id, ARNSMESU_Dining_Options::META_MAY_CONTAIN, $may_contain );
		}
	}

	/**
	 * redirect_post_location: the number of dropped groups for the notice.
	 *
	 * @param string $location Address after the save.
	 * @return string
	 */
	public static function redirect( $location ) {
		return add_query_arg( self::DROPPED_ARG, self::$dropped, $location );
	}

	/**
	 * admin_notices: the groups the last save dropped.
	 *
	 * @return void
	 */
	public static function notice() {
		$screen = get_current_screen();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a count for a notice.
		$dropped = isset( $_GET[ self::DROPPED_ARG ] ) ? absint( $_GET[ self::DROPPED_ARG ] ) : 0;
		if ( $dropped < 1 || ! $screen || 'product' !== $screen->id ) {
			return;
		}
		/* translators: %d: number of option groups. */
		$text = sprintf( _n( '%d option group was not saved: it needs a name and at least one choice, and a dish has at most 20 groups of 30 choices.', '%d option groups were not saved: each needs a name and at least one choice, and a dish has at most 20 groups of 30 choices.', $dropped, 'arn-smart-site-utilities-for-elementor' ), $dropped );
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * admin_enqueue_scripts: the editor's style and script on the product screen.
	 *
	 * @param string $hook_suffix Screen.
	 * @return void
	 */
	public static function assets( $hook_suffix ) {
		$screen = get_current_screen();
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || ! $screen || 'product' !== $screen->post_type ) {
			return;
		}
		self::enqueue();
	}

	/**
	 * Enqueues the module's admin style and script (the product screen and the Menu screen).
	 *
	 * @return void
	 */
	public static function enqueue() {
		wp_enqueue_style( self::HANDLE, ARNSMESU_Dining::asset_url( 'css/dining-admin.css' ), array(), ARNSMESU_VERSION );
		wp_enqueue_script(
			self::HANDLE,
			ARNSMESU_Dining::asset_url( 'js/dining-admin.js' ),
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}
}
