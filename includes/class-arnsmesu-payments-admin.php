<?php
/**
 * Single-price sale (4.0.0): the shop's tax choices per kind.
 *
 * The service has no settings screen of its own, so its taxes are chosen where
 * the shop keeps its taxes: WooCommerce → Settings → Tax → Tax options lists each
 * registered kind with a tax status (taxable or none) and a tax class. "As the
 * feature sets it" keeps the kind's registration (a donation registers none), and
 * only a choice is saved, which then wins (ARNSMESU_Payments::tax_status() and
 * tax_class()) in the option "arnsmesu_payments_taxes". A kind registered with
 * tax_class_locked shows a note instead of the class select, and no class is
 * saved for it. The choices of a kind whose feature is turned off now are kept
 * for when it comes back. WooCommerce shows the Tax tab while taxes are on.
 *
 * The fields use WooCommerce's own settings rows; they are not WooCommerce
 * options (is_option false), this class saves them after WooCommerce's save
 * (woocommerce_update_options_tax), which checked the nonce and the
 * manage_woocommerce capability first. Registered in wp-admin only.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Payments_Admin {

	/**
	 * The fields on the Tax options section and their save.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'woocommerce_tax_settings', array( __CLASS__, 'tax_settings' ) );
		add_action( 'woocommerce_update_options_tax', array( __CLASS__, 'save' ) );
	}

	/**
	 * woocommerce_tax_settings: a section with the tax status and tax class of
	 * each registered kind, after WooCommerce's tax options; none without a kind.
	 *
	 * @param array $settings Fields of the Tax options section.
	 * @return array
	 */
	public static function tax_settings( $settings ) {
		$settings = is_array( $settings ) ? $settings : array();
		$kinds    = ARNSMESU_Payments::kinds();
		if ( ! $kinds ) {
			return $settings;
		}

		$settings[] = array(
			'title' => __( 'Payments of site features', 'arn-smart-site-utilities-for-elementor' ),
			'type'  => 'title',
			'desc'  => __( 'Taxes of the order lines of features that take payments, such as paid listings, bookings or tickets. "As the feature sets it" follows the feature (donations, for example, are not taxed); a choice here wins for new orders.', 'arn-smart-site-utilities-for-elementor' ),
			'id'    => ARNSMESU_Payments::TAX_OPTION,
		);
		foreach ( $kinds as $kind => $args ) {
			$settings = array_merge( $settings, self::kind_fields( $kind, $args ) );
		}
		$settings[] = array(
			'type' => 'sectionend',
			'id'   => ARNSMESU_Payments::TAX_OPTION,
		);
		return $settings;
	}

	/**
	 * The tax status and tax class fields of one kind: "As the feature sets it"
	 * (nothing saved) names what the kind registered, or says that a callback sets
	 * the class for each item. A kind registered with tax_class_locked gets a note
	 * in place of the class select.
	 *
	 * @param string $kind Kind.
	 * @param array  $args Kind arguments.
	 * @return array[]
	 */
	private static function kind_fields( $kind, array $args ) {
		$saved    = ARNSMESU_Payments::shop_taxes( $kind );
		$name     = ARNSMESU_Payments::TAX_OPTION . '[' . $kind . ']';
		$statuses = array(
			'taxable' => __( 'Taxable', 'arn-smart-site-utilities-for-elementor' ),
			'none'    => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
		);
		// The shop's classes; WooCommerce's standard rate ('') is kept as "standard", '' is "As the feature sets it".
		$classes = array();
		foreach ( wc_get_product_tax_class_options() as $slug => $label ) {
			$classes[ '' === $slug ? 'standard' : $slug ] = $label;
		}
		$class_name = is_string( $args['tax_class'] ) && '' !== $args['tax_class'] && isset( $classes[ $args['tax_class'] ] ) ? $classes[ $args['tax_class'] ] : $classes['standard'];

		$fields = array(
			array(
				/* translators: %s: Name of the payment kind, such as "Paid listing". */
				'title'      => sprintf( __( '%s: tax status', 'arn-smart-site-utilities-for-elementor' ), $args['label'] ),
				'desc'       => $args['description'],
				'id'         => 'arnsmesu-payments-tax-status-' . $kind,
				'field_name' => $name . '[tax_status]',
				'type'       => 'select',
				'class'      => 'wc-enhanced-select',
				'is_option'  => false,
				'value'      => isset( $saved['tax_status'] ) ? (string) $saved['tax_status'] : '',
				'options'    => array_merge(
					/* translators: %s: What the feature sets, such as "None" or "Reduced rate". */
					array( '' => sprintf( __( 'As the feature sets it (%s)', 'arn-smart-site-utilities-for-elementor' ), $statuses[ $args['tax_status'] ] ) ),
					$statuses
				),
			),
		);

		/* translators: %s: Name of the payment kind, such as "Paid listing". */
		$class_title = sprintf( __( '%s: tax class', 'arn-smart-site-utilities-for-elementor' ), $args['label'] );
		if ( $args['tax_class_locked'] ) {
			if ( is_string( $args['tax_class'] ) ) {
				/* translators: %s: Tax class the feature sets, such as "Standard" or "Reduced rate". */
				$note = sprintf( __( 'The feature sets the tax class (%s), so it cannot be chosen here.', 'arn-smart-site-utilities-for-elementor' ), $class_name );
			} else {
				$note = __( 'The feature sets the tax class of each item, so it cannot be chosen here.', 'arn-smart-site-utilities-for-elementor' );
			}
			$fields[] = array(
				'title' => $class_title,
				'id'    => 'arnsmesu-payments-tax-class-' . $kind,
				'type'  => 'info',
				'text'  => $note,
			);
			return $fields;
		}

		if ( is_string( $args['tax_class'] ) ) {
			/* translators: %s: What the feature sets, such as "None" or "Reduced rate". */
			$registered = sprintf( __( 'As the feature sets it (%s)', 'arn-smart-site-utilities-for-elementor' ), $class_name );
		} else {
			// A callback: the class follows the object of each line.
			$registered = __( 'As the feature sets it for each item', 'arn-smart-site-utilities-for-elementor' );
		}
		$fields[] = array(
			'title'      => $class_title,
			'id'         => 'arnsmesu-payments-tax-class-' . $kind,
			'field_name' => $name . '[tax_class]',
			'type'       => 'select',
			'class'      => 'wc-enhanced-select',
			'is_option'  => false,
			'value'      => isset( $saved['tax_class'] ) ? (string) $saved['tax_class'] : '',
			'options'    => array_merge( array( '' => $registered ), $classes ),
		);
		return $fields;
	}

	/**
	 * woocommerce_update_options_tax: keeps the choices of the kinds the Tax
	 * options section showed; the other kinds keep what was saved. Nothing left
	 * to save removes the option.
	 *
	 * @return void
	 */
	public static function save() {
		global $current_section;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WC_Admin_Settings::save() checked the nonce and manage_woocommerce before this action.
		if ( ! empty( $current_section ) || ! isset( $_POST[ ARNSMESU_Payments::TAX_OPTION ] ) || ! is_array( $_POST[ ARNSMESU_Payments::TAX_OPTION ] ) ) {
			return;
		}
		$posted = wp_unslash( $_POST[ ARNSMESU_Payments::TAX_OPTION ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is checked against the allowed ones in clean_kind().
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$saved = get_option( ARNSMESU_Payments::TAX_OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		foreach ( ARNSMESU_Payments::kinds() as $kind => $args ) {
			if ( ! isset( $posted[ $kind ] ) || ! is_array( $posted[ $kind ] ) ) {
				continue;
			}
			$row = self::clean_kind( $posted[ $kind ], $args );
			if ( $row ) {
				$saved[ $kind ] = $row;
			} else {
				unset( $saved[ $kind ] );
			}
		}

		if ( $saved ) {
			update_option( ARNSMESU_Payments::TAX_OPTION, $saved, true );
		} else {
			delete_option( ARNSMESU_Payments::TAX_OPTION );
		}
	}

	/**
	 * The tax choices of one kind as they are kept: the tax status and class only
	 * when the shop chose them (without a choice the kind's registration applies);
	 * never a class for a kind registered with tax_class_locked.
	 *
	 * @param array $row  Submitted choices of the kind.
	 * @param array $args Kind arguments.
	 * @return array{tax_status?:string,tax_class?:string}
	 */
	public static function clean_kind( array $row, array $args ) {
		$clean = array();
		if ( isset( $row['tax_status'] ) && in_array( $row['tax_status'], ARNSMESU_Payments::TAX_STATUSES, true ) ) {
			$clean['tax_status'] = $row['tax_status'];
		}
		// "standard" is WooCommerce's name for the standard rate; a class the shop does not have is no choice; a locked kind takes none.
		$class = empty( $args['tax_class_locked'] ) && isset( $row['tax_class'] ) && is_string( $row['tax_class'] ) ? sanitize_title( $row['tax_class'] ) : '';
		if ( 'standard' === $class || ( '' !== $class && in_array( $class, WC_Tax::get_tax_class_slugs(), true ) ) ) {
			$clean['tax_class'] = $class;
		}
		return $clean;
	}
}
