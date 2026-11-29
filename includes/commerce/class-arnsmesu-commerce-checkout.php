<?php
/** Basic order-only fields share one validator across Woo classic and block checkout. @package ARN_Smart_Elementor_Site_Utilities */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
final class ARNSMESU_Commerce_Checkout {
	const CONTEXT = 'ARN Smart Site Utilities: order fields';
	const PREFIX = 'arnsmesu/cx-extra';
	const INVALID = "\0arnsmesu-invalid";

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_strings' ) );
		// Privacy follows saved orders even after fields are disabled or Pro takes over.
		add_filter( 'woocommerce_privacy_export_order_personal_data', array( __CLASS__, 'export' ), 10, 2 );
		add_action( 'woocommerce_privacy_before_remove_order_personal_data', array( __CLASS__, 'erase' ) );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'classic_fields' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'classic_save' ), 10, 2 );
		// WooCommerce lists the answers of Checkout block orders only: those of classic orders are listed here,
		// also after the fields are turned off.
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'order_screen_values' ) );
		add_action( 'woocommerce_email_customer_details', array( __CLASS__, 'email_values' ), 31, 3 );
		add_action( 'woocommerce_order_details_after_customer_details', array( __CLASS__, 'order_details_values' ), 11 );
		if ( did_action( 'woocommerce_init' ) ) {
			self::register();
		} else {
			add_action( 'woocommerce_init', array( __CLASS__, 'register' ) );
		}
	}

	public static function enabled() {
		$s = ARNSMESU_Commerce::settings();
		return function_exists( 'woocommerce_register_additional_checkout_field' ) && ! empty( $s['enabled'] ) && ! empty( $s['checkout_enabled'] ) && ! ARNSMESU_Pro_Handover::handles( 'commerce' );
	}

	/** Three stable slots; editing configuration never deletes historical order metadata. */
	public static function clean_fields( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		$clean = array();
		foreach ( array( 1, 2, 3 ) as $slot ) {
			$row = isset( $raw[ $slot ] ) && is_array( $raw[ $slot ] ) ? $raw[ $slot ] : array();
			$label = is_string( $row['label'] ?? null ) ? sanitize_text_field( mb_substr( $row['label'], 0, 80 ) ) : '';
			$type = in_array( $row['type'] ?? '', array( 'text', 'select', 'checkbox' ), true ) ? $row['type'] : 'text';
			$lines = is_string( $row['options'] ?? null ) ? preg_split( '/\r?\n/', mb_substr( $row['options'], 0, 2000 ) ) : array();
			$options = array();
			foreach ( array_slice( $lines, 0, 10 ) as $line ) {
				$parts = explode( '|', $line, 2 );
				$key = trim( $parts[0] );
				$text = isset( $parts[1] ) ? sanitize_text_field( mb_substr( trim( $parts[1] ), 0, 80 ) ) : '';
				if ( preg_match( '/^[a-z0-9_-]{1,24}$/D', $key ) && '' !== $text && ! isset( $options[ $key ] ) ) {
					$options[ $key ] = $text;
				}
			}
			$option_lines = array();
			foreach ( $options as $key => $text ) {
				$option_lines[] = $key . '|' . $text;
			}
			$clean[ $slot ] = array(
				'slot' => $slot,
				'enabled' => ! empty( $row['enabled'] ) && '' !== $label && ( 'select' !== $type || $options ),
				'label' => $label,
				'type' => $type,
				'required' => ! empty( $row['required'] ),
				'options' => implode( "\n", $option_lines ),
			);
		}
		return $clean;
	}

	public static function fields() {
		if ( ! self::enabled() ) {
			return array();
		}
		$s = ARNSMESU_Commerce::settings();
		$rows = self::clean_fields( $s['checkout_fields'] ?? array() );
		foreach ( $rows as $slot => &$row ) {
			$row['label'] = self::translate( $row['label'], 'checkout_fields/' . $slot . '/label' );
		}
		unset( $row );
		return array_filter( $rows, static function ( $row ) {
			return $row['enabled'];
		} );
	}

	public static function options( array $field ) {
		$options = array();
		foreach ( explode( "\n", $field['options'] ) as $line ) {
			$pair = explode( '|', $line, 2 );
			if ( 2 === count( $pair ) ) {
				$name = 'checkout_fields/' . (int) $field['slot'] . '/option/' . $pair[0];
				$options[ $pair[0] ] = self::translate( $pair[1], $name );
			}
		}
		return $options;
	}

	private static function translate( $text, $name ) {
		if ( function_exists( 'pll__' ) ) {
			$value = pll__( $text );
		} else {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's public translation API uses its own hook name.
			$value = apply_filters( 'wpml_translate_single_string', $text, self::CONTEXT, $name );
		}
		return is_string( $value ) ? sanitize_text_field( mb_substr( $value, 0, 80 ) ) : $text;
	}

	public static function register_strings() {
		if ( ! current_user_can( 'manage_options' ) || ARNSMESU_Pro_Handover::handles( 'commerce' ) ) {
			return;
		}
		$s = ARNSMESU_Commerce::settings();
		foreach ( self::clean_fields( $s['checkout_fields'] ?? array() ) as $slot => $row ) {
			$strings = array( 'checkout_fields/' . $slot . '/label' => $row['label'] );
			foreach ( explode( "\n", $row['options'] ) as $line ) {
				$pair = explode( '|', $line, 2 );
				if ( 2 === count( $pair ) ) {
					$strings[ 'checkout_fields/' . $slot . '/option/' . $pair[0] ] = $pair[1];
				}
			}
			foreach ( $strings as $name => $text ) {
				if ( '' === $text ) {
					continue;
				}
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Register with WPML's public string translation API.
				do_action( 'wpml_register_single_string', self::CONTEXT, $name, $text );
				if ( function_exists( 'pll_register_string' ) ) {
					pll_register_string( $name, $text, self::CONTEXT );
				}
			}
		}
	}

	public static function clean_value( $value, array $field ) {
		if ( null !== $value && ! is_scalar( $value ) ) {
			return self::INVALID;
		}
		if ( 'checkbox' === $field['type'] ) {
			if ( in_array( $value, array( true, 1, '1' ), true ) ) {
				return true;
			}
			return in_array( $value, array( null, false, 0, '0', '' ), true ) ? false : self::INVALID;
		}
		$text = (string) $value;
		if ( ! preg_match( '//u', $text ) || mb_strlen( $text ) > 200 ) {
			return self::INVALID;
		}
		if ( 'select' === $field['type'] ) {
			return '' === $text || array_key_exists( $text, self::options( $field ) ) ? $text : self::INVALID;
		}
		return sanitize_text_field( $text );
	}

	public static function validate_value( $value, array $field ) {
		if ( self::INVALID === $value || ( $field['required'] && ( '' === $value || false === $value ) ) ) {
			/* translators: %s: The merchant's plain-text additional order field label. */
			return new WP_Error( 'arnsmesu_cx_checkout', sprintf( __( 'Please check the additional order field: %s.', 'arn-smart-site-utilities-for-elementor' ), esc_html( $field['label'] ) ) );
		}
		return null;
	}

	public static function register() {
		foreach ( self::fields() as $slot => $field ) {
			$args = array(
				'id' => self::PREFIX . $slot,
				'label' => $field['label'],
				'location' => 'order',
				'type' => $field['type'],
				'required' => $field['required'],
				'sanitize_callback' => static function ( $value ) use ( $field ) {
					return self::clean_value( $value, $field );
				},
				'validate_callback' => static function ( $value ) use ( $field ) {
					return self::validate_value( $value, $field );
				},
			);
			if ( 'select' === $field['type'] ) {
				$args['options'] = array();
				foreach ( self::options( $field ) as $value => $label ) {
					$args['options'][] = array( 'value' => (string) $value, 'label' => $label );
				}
			}
			if ( 'text' === $field['type'] ) {
				$args['attributes'] = array( 'maxLength' => 200, 'autocomplete' => 'off' );
			}
			woocommerce_register_additional_checkout_field( $args );
		}
	}

	public static function classic_fields( $fields ) {
		foreach ( self::fields() as $slot => $row ) {
			$field = array( 'type' => $row['type'], 'label' => $row['label'], 'required' => $row['required'], 'priority' => 210 + $slot, 'class' => array( 'form-row-wide' ) );
			if ( 'select' === $row['type'] ) {
				$field['options'] = array( '' => __( 'Choose an option', 'arn-smart-site-utilities-for-elementor' ) ) + self::options( $row );
			} elseif ( 'text' === $row['type'] ) {
				$field['custom_attributes'] = array( 'maxlength' => 200, 'autocomplete' => 'off' );
			}
			$fields['order'][ 'arnsmesu_cx_extra' . $slot ] = $field;
		}
		return $fields;
	}

	public static function classic_validate( $data, $errors ) {
		foreach ( self::fields() as $slot => $field ) {
			$value = self::clean_value( $data[ 'arnsmesu_cx_extra' . $slot ] ?? '', $field );
			$error = self::validate_value( $value, $field );
			if ( is_wp_error( $error ) ) {
				$errors->add( 'arnsmesu_cx_extra' . $slot, $error->get_error_message() );
			}
		}
	}

	public static function classic_save( $order, $data ) {
		foreach ( self::fields() as $slot => $field ) {
			$value = self::clean_value( $data[ 'arnsmesu_cx_extra' . $slot ] ?? '', $field );
			if ( is_wp_error( self::validate_value( $value, $field ) ) ) {
				continue;
			}
			if ( '' === $value ) {
				// A resumed checkout must not keep an optional answer the customer cleared.
				$order->delete_meta_data( '_wc_other/' . self::PREFIX . $slot );
			} else {
				$stored = is_bool( $value ) ? ( $value ? '1' : '0' ) : $value;
				$order->update_meta_data( '_wc_other/' . self::PREFIX . $slot, $stored );
			}
		}
	}

	/**
	 * The answers of an order that did not come from the Checkout block, by field
	 * name: WooCommerce lists the additional fields of Checkout block orders (its
	 * Store API orders) on the order screen, in the e-mails and on the order details,
	 * and those of no other order. A checkbox as Yes or No, a choice by its name; a
	 * field turned off later keeps its name. Nothing while ARN Smart Vendix handles
	 * the store module (it lists them).
	 *
	 * @param mixed $order Order.
	 * @return array<string,string>
	 */
	private static function classic_values( $order ) {
		if ( ! $order instanceof WC_Order || 'store-api' === $order->get_created_via() || ARNSMESU_Pro_Handover::handles( 'commerce' ) ) {
			return array();
		}
		$settings = ARNSMESU_Commerce::settings();
		$values   = array();
		foreach ( self::clean_fields( $settings['checkout_fields'] ?? array() ) as $slot => $field ) {
			$value = $order->get_meta( '_wc_other/' . self::PREFIX . $slot );
			if ( '' === $field['label'] || ! is_scalar( $value ) || '' === (string) $value ) {
				continue;
			}
			$value = (string) $value;
			if ( 'checkbox' === $field['type'] ) {
				$value = '1' === $value ? __( 'Yes', 'arn-smart-site-utilities-for-elementor' ) : __( 'No', 'arn-smart-site-utilities-for-elementor' );
			} elseif ( 'select' === $field['type'] ) {
				$options = self::options( $field );
				$value   = isset( $options[ $value ] ) ? $options[ $value ] : $value;
			}
			$values[ self::translate( $field['label'], 'checkout_fields/' . $slot . '/label' ) ] = $value;
		}
		return $values;
	}

	/**
	 * Order screen of an order of the classic checkout: the answers under the
	 * shipping address, where WooCommerce shows those of the Checkout block.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_screen_values( $order ) {
		foreach ( self::classic_values( $order ) as $name => $value ) {
			echo '<p><strong>' . esc_html( $name ) . ':</strong> ' . esc_html( $value ) . '</p>';
		}
	}

	/**
	 * woocommerce_email_customer_details: the answers of an order of the classic
	 * checkout, as WooCommerce lists those of the Checkout block (after it, 30).
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether the e-mail goes to the store.
	 * @param bool     $plain_text    Whether the e-mail is plain text.
	 */
	public static function email_values( $order, $sent_to_admin = false, $plain_text = false ) {
		$values = self::classic_values( $order );
		if ( ! $values ) {
			return;
		}
		if ( $plain_text ) {
			// Plain text as WooCommerce writes it (wp_kses_post): esc_html()'s entities would be dropped by its plain text clean-up (an apostrophe lost).
			echo "\n" . wp_kses_post( wc_strtoupper( __( 'Additional information', 'arn-smart-site-utilities-for-elementor' ) ) ) . "\n\n";
			foreach ( $values as $name => $value ) {
				echo wp_kses_post( $name ) . ': ' . wp_kses_post( $value ) . "\n";
			}
			return;
		}
		echo '<h2>' . esc_html__( 'Additional information', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<ul class="additional-fields" style="margin-bottom: 40px;">';
		foreach ( $values as $name => $value ) {
			echo '<li><strong>' . esc_html( $name ) . '</strong>: ' . esc_html( $value ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * woocommerce_order_details_after_customer_details: the answers of an order of
	 * the classic checkout on the order received page and in My account, as
	 * WooCommerce lists those of the Checkout block.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_details_values( $order ) {
		$values = self::classic_values( $order );
		if ( ! $values ) {
			return;
		}
		echo '<section class="wc-block-order-confirmation-additional-fields-wrapper arnsmesu-classic-fields">';
		echo '<h2>' . esc_html__( 'Additional information', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<dl class="wc-block-components-additional-fields-list">';
		foreach ( $values as $name => $value ) {
			echo '<dt>' . esc_html( $name ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}
		echo '</dl>';
		echo '</section>';
	}

	public static function export( $data, $order ) {
		foreach ( array( 1, 2, 3 ) as $slot ) {
			$key = '_wc_other/' . self::PREFIX . $slot;
			if ( $order->meta_exists( $key ) ) {
				$name = self::PREFIX . $slot;
				if ( ! in_array( $name, array_column( $data, 'name' ), true ) ) {
					$value = $order->get_meta( $key );
					$data[] = array( 'name' => $name, 'value' => is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '' );
				}
			}
		}
		return $data;
	}

	public static function erase( $order ) {
		foreach ( array( 1, 2, 3 ) as $slot ) {
			$order->delete_meta_data( '_wc_other/' . self::PREFIX . $slot );
		}
		// Woo's privacy eraser saves the same order after this hook, with its own retention policy.
	}

	public static function admin_fields( array $settings ) {
		ARNSMESU_Tool_UI::toggle( 'commerce', 'checkout_enabled', __( 'Enable up to three additional order fields', 'arn-smart-site-utilities-for-elementor' ), $settings );
		echo '<p>' . esc_html__( 'Text, select or checkbox; order information only. Requires the WooCommerce Additional Checkout Fields API. Do not request passwords, payment card details or sensitive identity data.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		foreach ( self::clean_fields( $settings['checkout_fields'] ?? array() ) as $slot => $row ) {
			$base = ARNSMESU_Tool_UI::name( 'commerce', 'checkout_fields' ) . '[' . $slot . ']';
			$id = 'arnsmesu-cx-extra' . $slot;
			/* translators: %d: checkout field number. */
			$field_label = sprintf( __( 'Order field %d', 'arn-smart-site-utilities-for-elementor' ), $slot );
			?>
			<fieldset class="arnsmesu-field">
				<legend><?php echo esc_html( $field_label ); ?></legend>
				<label><input type="checkbox" name="<?php echo esc_attr( $base . '[enabled]' ); ?>" value="1" <?php checked( $row['enabled'] ); ?>><?php esc_html_e( 'Enabled', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Label', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input id="<?php echo esc_attr( $id ); ?>" type="text" maxlength="80" name="<?php echo esc_attr( $base . '[label]' ); ?>" value="<?php echo esc_attr( $row['label'] ); ?>">
				<label for="<?php echo esc_attr( $id . '-type' ); ?>"><?php esc_html_e( 'Type', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<select id="<?php echo esc_attr( $id . '-type' ); ?>" name="<?php echo esc_attr( $base . '[type]' ); ?>">
					<?php foreach ( array( 'text' => __( 'Text', 'arn-smart-site-utilities-for-elementor' ), 'select' => __( 'Select', 'arn-smart-site-utilities-for-elementor' ), 'checkbox' => __( 'Checkbox', 'arn-smart-site-utilities-for-elementor' ) ) as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $row['type'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<label><input type="checkbox" name="<?php echo esc_attr( $base . '[required]' ); ?>" value="1" <?php checked( $row['required'] ); ?>><?php esc_html_e( 'Required', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<label for="<?php echo esc_attr( $id . '-options' ); ?>"><?php esc_html_e( 'Select options: value|label, one per line (up to ten)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<textarea id="<?php echo esc_attr( $id . '-options' ); ?>" name="<?php echo esc_attr( $base . '[options]' ); ?>" rows="3"><?php echo esc_textarea( $row['options'] ); ?></textarea>
			</fieldset>
			<?php
		}
	}
}
