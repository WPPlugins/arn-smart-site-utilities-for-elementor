<?php
/**
 * Basic variation swatches: colour and label buttons for the attributes of
 * variable products on the product page.
 *
 * Every global attribute term can get a colour (Products, Attributes, Configure
 * terms). Terms without a colour and the custom attributes of a product show as
 * labelled buttons. The colour is kept in the term meta arnvx_swatch_color, the
 * same key ARN Smart Vendix reads, so the colours stay when Vendix takes over.
 *
 * The buttons follow WooCommerce's own drop-down list, which stays in the form:
 * assets/js/commerce-swatches.js hides it once the buttons work, writes the
 * chosen value into it and sends its change event, so WooCommerce's variation
 * script finds the variation, price, stock and image as usual. A button is turned
 * off while WooCommerce disables or removes its value in the list.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Commerce_Swatches {

	const META_COLOR = 'arnvx_swatch_color';
	const NONCE      = 'arnsmesu_cx_swatch';
	const FIELD      = 'arnsmesu_cx_swatch_color';

	public static function init() {
		add_filter( 'woocommerce_dropdown_variation_attribute_options_html', array( __CLASS__, 'swatches_html' ), 20, 2 );
		add_action( 'admin_init', array( __CLASS__, 'register_term_fields' ) );
	}

	public static function register_term_fields() {
		foreach ( wc_get_attribute_taxonomy_names() as $taxonomy ) {
			add_action( $taxonomy . '_add_form_fields', array( __CLASS__, 'add_term_field' ) );
			add_action( $taxonomy . '_edit_form_fields', array( __CLASS__, 'edit_term_field' ) );
			add_action( 'created_' . $taxonomy, array( __CLASS__, 'save_term_field' ) );
			add_action( 'edited_' . $taxonomy, array( __CLASS__, 'save_term_field' ) );
		}
	}

	public static function add_term_field() {
		?>
		<div class="form-field">
			<label for="<?php echo esc_attr( self::FIELD ); ?>"><?php esc_html_e( 'Swatch colour', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<?php self::color_input( '' ); ?>
		</div>
		<?php
	}

	/**
	 * @param WP_Term $term Term being edited.
	 */
	public static function edit_term_field( $term ) {
		$color = (string) sanitize_hex_color( (string) get_term_meta( $term->term_id, self::META_COLOR, true ) );
		?>
		<tr class="form-field">
			<th scope="row"><label for="<?php echo esc_attr( self::FIELD ); ?>"><?php esc_html_e( 'Swatch colour', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
			<td><?php self::color_input( $color ); ?></td>
		</tr>
		<?php
	}

	/** A native colour field with a switch for "no colour", so a term can go back to a labelled button. */
	private static function color_input( $color ) {
		wp_nonce_field( self::NONCE, self::NONCE . '_nonce', false );
		?>
		<input type="color" id="<?php echo esc_attr( self::FIELD ); ?>" name="<?php echo esc_attr( self::FIELD ); ?>" value="<?php echo esc_attr( $color ? $color : '#000000' ); ?>">
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::FIELD ); ?>_on" value="1" <?php checked( '' !== $color ); ?>>
			<?php esc_html_e( 'Show this colour as the swatch', 'arn-smart-site-utilities-for-elementor' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Without a colour, the term shows as a button with its name.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php
	}

	/**
	 * Saves the colour of a term (created_{taxonomy} / edited_{taxonomy}).
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save_term_field( $term_id ) {
		$nonce = isset( $_POST[ self::NONCE . '_nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_nonce' ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$color = '';
		if ( ! empty( $_POST[ self::FIELD . '_on' ] ) && isset( $_POST[ self::FIELD ] ) ) {
			$color = (string) sanitize_hex_color( sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) );
		}
		if ( '' !== $color ) {
			update_term_meta( $term_id, self::META_COLOR, $color );
		} else {
			delete_term_meta( $term_id, self::META_COLOR );
		}
	}

	/**
	 * The swatch buttons of one attribute, after WooCommerce's drop-down list.
	 *
	 * @param string $html Drop-down list HTML.
	 * @param array  $args Arguments of wc_dropdown_variation_attribute_options().
	 * @return string
	 */
	public static function swatches_html( $html, $args ) {
		$items = self::items( $args );
		if ( ! $items ) {
			return $html;
		}
		$attribute = (string) $args['attribute'];
		$name      = ! empty( $args['name'] ) ? (string) $args['name'] : 'attribute_' . sanitize_title( $attribute );
		$selected  = isset( $args['selected'] ) ? (string) $args['selected'] : '';
		$values    = wp_list_pluck( $items, 'value' );
		$focus     = in_array( $selected, $values, true ) ? $selected : $values[0];
		$buttons   = '';
		foreach ( $items as $item ) {
			$buttons .= self::button( $item, $selected === $item['value'], $focus === $item['value'] );
		}
		wp_enqueue_style( 'arnsmesu-commerce-swatches', ARNSMESU_URL . 'assets/css/commerce-swatches.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( 'arnsmesu-commerce-swatches', ARNSMESU_URL . 'assets/js/commerce-swatches.js', array(), ARNSMESU_VERSION, true );
		return $html . sprintf(
			'<div class="arnsmesu-swatches" role="radiogroup" aria-label="%1$s" data-arnsmesu-swatches="%2$s">%3$s</div>',
			esc_attr( wc_attribute_label( $attribute, $args['product'] ) ),
			esc_attr( $name ),
			$buttons
		);
	}

	/**
	 * Values of the drop-down list with their labels and colours, in the order
	 * WooCommerce lists them.
	 *
	 * @param array $args Arguments of wc_dropdown_variation_attribute_options().
	 * @return array<int,array{value:string,label:string,color:string}>
	 */
	public static function items( $args ) {
		$product   = isset( $args['product'] ) ? $args['product'] : null;
		$attribute = isset( $args['attribute'] ) ? (string) $args['attribute'] : '';
		if ( ! $product instanceof WC_Product || '' === $attribute ) {
			return array();
		}
		// WooCommerce leaves options empty when the product's own values are meant.
		$options = ! empty( $args['options'] ) ? array_map( 'strval', (array) $args['options'] ) : array();
		if ( ! $options ) {
			$attributes = $product->get_variation_attributes();
			$options    = isset( $attributes[ $attribute ] ) ? array_map( 'strval', (array) $attributes[ $attribute ] ) : array();
		}
		$items = array();
		if ( taxonomy_exists( $attribute ) ) {
			foreach ( wc_get_product_terms( $product->get_id(), $attribute, array( 'fields' => 'all' ) ) as $term ) {
				if ( ! in_array( $term->slug, $options, true ) ) {
					continue;
				}
				$items[] = array(
					'value' => (string) $term->slug,
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
					'label' => (string) apply_filters( 'woocommerce_variation_option_name', $term->name, $term, $attribute, $product ),
					'color' => (string) sanitize_hex_color( (string) get_term_meta( $term->term_id, self::META_COLOR, true ) ),
				);
			}
			return $items;
		}
		foreach ( $options as $option ) {
			$items[] = array(
				'value' => $option,
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
				'label' => (string) apply_filters( 'woocommerce_variation_option_name', $option, null, $attribute, $product ),
				'color' => '',
			);
		}
		return $items;
	}

	/**
	 * One swatch: a radio button of the group, reached with Tab once (the chosen
	 * or first value) and moved within with the arrow keys.
	 *
	 * @param array $item     Value, label and colour.
	 * @param bool  $checked  Whether the value is chosen.
	 * @param bool  $tabbable Whether Tab reaches this swatch.
	 * @return string
	 */
	private static function button( $item, $checked, $tabbable ) {
		if ( '' !== $item['color'] ) {
			$type  = 'color';
			$inner = '<span class="arnsmesu-swatch__color" style="background-color:' . esc_attr( $item['color'] ) . '" aria-hidden="true"></span><span class="arnsmesu-swatch__text">' . esc_html( $item['label'] ) . '</span>';
		} else {
			$type  = 'label';
			$inner = esc_html( $item['label'] );
		}
		return sprintf(
			'<button type="button" role="radio" class="arnsmesu-swatch arnsmesu-swatch--%1$s" data-value="%2$s" aria-checked="%3$s" tabindex="%4$s"%5$s>%6$s</button>',
			esc_attr( $type ),
			esc_attr( $item['value'] ),
			$checked ? 'true' : 'false',
			$tabbable ? '0' : '-1',
			'color' === $type ? ' title="' . esc_attr( $item['label'] ) . '"' : '',
			$inner
		);
	}
}
