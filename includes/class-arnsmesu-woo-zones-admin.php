<?php
/**
 * Pricing zones in wp-admin (VDX-D-04): the "Pricing Zones" panel of ARN
 * Utilities → WooCommerce (ARNSMESU_Woo_Zones::render_panel()): the switch, the
 * note switch, how the country is found and the state of WooCommerce's
 * location, the zones (name, countries, price change, rounding) with "Add
 * zone" and "Remove" (assets/js/woo-zones-admin.js; without JavaScript an
 * empty name removes a zone and the empty last row adds one).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Zones_Admin {

	const HANDLE = 'arnsmesu-woo-zones-admin';

	/** The panel. */
	public static function render_panel() {
		$store = ARNSMESU_Woo_Zones::store_currency();

		/* translators: %s: Store currency code, such as EUR. */
		$description = sprintf( __( 'Prices per group of countries, in the store currency (%s): a zone changes the prices by a percentage. Customers still pay in the store currency.', 'arn-smart-site-utilities-for-elementor' ), '' !== $store ? $store : '—' );
		// This plugin's Header & Footer has no Elementor template item, and its HTML item runs no shortcodes.
		$description .= ' ' . __( 'Visitors choose their zone with the [arnsmesu_zone_selector] shortcode: put it in a page, or with Elementor\'s Shortcode widget in an Elementor page or template.', 'arn-smart-site-utilities-for-elementor' );

		ARNSMESU_Tool_UI::panel_open(
			'woocommerce-pricing-zones',
			__( 'Pricing Zones', 'arn-smart-site-utilities-for-elementor' ),
			$description
		);

		// Without WooCommerce the countries cannot be checked: saving this screen meanwhile keeps the zones as they are.
		if ( ! class_exists( 'WooCommerce', false ) || ! function_exists( 'WC' ) || ! WC()->countries ) {
			echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'WooCommerce is not active: these features stay off until it is.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
			ARNSMESU_Tool_UI::panel_close();
			return;
		}

		$zones = ARNSMESU_Woo_Zones::settings();
		$name  = ARNSMESU_Tool_UI::name( ARNSMESU_Woo_Zones::TOOL, 'zones' );
		$rows  = ARNSMESU_Woo_Zones::zones();

		if ( wp_script_is( 'wc-enhanced-select', 'registered' ) ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_style( 'woocommerce_admin_styles' );
		}
		wp_enqueue_style( self::HANDLE, ARNSMESU_URL . 'assets/css/woo-zones-admin.css', array(), ARNSMESU_VERSION );
		wp_enqueue_script( self::HANDLE, ARNSMESU_URL . 'assets/js/woo-zones-admin.js', array(), ARNSMESU_VERSION, true );
		?>
		<div class="arnsmesu-field arnsmesu-toggle-field">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( $name . '[enabled]' ); ?>" value="1" <?php checked( ! empty( $zones['enabled'] ) ); ?>>
				<span><?php esc_html_e( 'Use pricing zones', 'arn-smart-site-utilities-for-elementor' ); ?></span>
			</label>
		</div>
		<div class="arnsmesu-field arnsmesu-toggle-field">
			<label>
				<input type="checkbox" name="<?php echo esc_attr( $name . '[note]' ); ?>" value="1" <?php checked( ! empty( $zones['note'] ) ); ?>>
				<span><?php esc_html_e( 'Under the price of a product page: "Prices for …" with the zone, and where payment is taken', 'arn-smart-site-utilities-for-elementor' ); ?></span>
			</label>
		</div>
		<?php
		self::detection_notice();
		self::zone_rows( $name, $rows );
		?>
		<p class="description">
			<?php
			/* translators: %d: Number of zones at most. */
			echo esc_html( sprintf( __( 'Up to %d zones; a country belongs to one zone. ARN Smart Vendix keeps these zones and adds prices per product and the zone\'s currency next to the price.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Woo_Zones::MAX_ZONES ) );
			?>
		</p>
		<?php
		ARNSMESU_Tool_UI::panel_close();
	}

	/** How the country is found, with the state of WooCommerce's "Default customer location". */
	private static function detection_notice() {
		$on = ARNSMESU_Woo_Zones::geolocation_on();

		if ( $on ) {
			$location = __( 'WooCommerce\'s location: "Default customer location" is Geolocate (WooCommerce → Settings → General; a CDN country header or WooCommerce\'s MaxMind Geolocation integration).', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$location = __( 'WooCommerce\'s location: off. "Default customer location" is not Geolocate (WooCommerce → Settings → General), so a visitor without an address gets a zone only by choosing one.', 'arn-smart-site-utilities-for-elementor' );
		}
		?>
		<div class="arnsmesu-notice<?php echo $on ? '' : ' arnsmesu-notice--warning'; ?>">
			<p><strong><?php esc_html_e( 'How the country is found', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <?php esc_html_e( '(the first that is known):', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<ol>
				<li><?php esc_html_e( 'the zone the customer picked in the zone selector ([arnsmesu_zone_selector]);', 'arn-smart-site-utilities-for-elementor' ); ?></li>
				<li><?php esc_html_e( 'the address they entered (the saved addresses of their account, or the shipping calculated in the cart or at checkout);', 'arn-smart-site-utilities-for-elementor' ); ?></li>
				<li><?php echo esc_html( $location ); ?></li>
			</ol>
			<p><?php esc_html_e( 'A country of no zone sees the store prices. This plugin keeps no IP database and asks no outside service.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The zones table, its empty row template and "Add zone".
	 *
	 * @param string  $name Field name of the zones.
	 * @param array[] $rows Saved zones.
	 */
	private static function zone_rows( $name, array $rows ) {
		$countries = WC()->countries->get_countries();
		$max       = ARNSMESU_Woo_Zones::MAX_ZONES;
		?>
		<div class="arnsmesu-field arnsmesu-zones" data-arnsmesu-zones data-max="<?php echo esc_attr( $max ); ?>">
			<div class="arnsmesu-zones__scroll">
				<table class="widefat striped arnsmesu-zones__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Zone', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Countries', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Price change', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Rounding', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							<td></td>
						</tr>
					</thead>
					<tbody data-arnsmesu-zones-rows>
						<?php
						foreach ( $rows as $index => $row ) {
							self::zone_row( $name . '[list][' . $index . ']', $row, $countries );
						}
						// Without JavaScript the empty last row adds a zone.
						if ( count( $rows ) < $max ) {
							self::zone_row( $name . '[list][' . count( $rows ) . ']', array(), $countries );
						}
						?>
					</tbody>
				</table>
			</div>
			<template data-arnsmesu-zones-template>
				<?php self::zone_row( $name . '[list][__index__]', array(), $countries ); ?>
			</template>
			<button type="button" class="button" data-arnsmesu-zones-add><?php esc_html_e( 'Add zone', 'arn-smart-site-utilities-for-elementor' ); ?></button>
		</div>
		<?php
	}

	/**
	 * One zone row of the table.
	 *
	 * @param string $field     Field name of the row.
	 * @param array  $row       Zone (empty for a new one).
	 * @param array  $countries WooCommerce countries.
	 */
	private static function zone_row( $field, array $row, array $countries ) {
		$row = wp_parse_args(
			$row,
			array(
				'id'        => '',
				'name'      => '',
				'countries' => array(),
				'percent'   => 0,
				'rounding'  => 'none',
			)
		);

		$rounding = array(
			'none'  => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
			'99'    => __( 'Ends in .99', 'arn-smart-site-utilities-for-elementor' ),
			'whole' => __( 'Whole number', 'arn-smart-site-utilities-for-elementor' ),
			'half'  => __( 'Nearest 0.50', 'arn-smart-site-utilities-for-elementor' ),
		);
		?>
		<tr data-arnsmesu-zone-row>
			<td>
				<input type="hidden" name="<?php echo esc_attr( $field . '[id]' ); ?>" value="<?php echo esc_attr( $row['id'] ); ?>">
				<input type="text" class="regular-text arnsmesu-zones__name" maxlength="60" aria-label="<?php esc_attr_e( 'Zone', 'arn-smart-site-utilities-for-elementor' ); ?>" name="<?php echo esc_attr( $field . '[name]' ); ?>" value="<?php echo esc_attr( $row['name'] ); ?>" placeholder="<?php esc_attr_e( 'Zone name', 'arn-smart-site-utilities-for-elementor' ); ?>">
			</td>
			<td>
				<select multiple class="wc-enhanced-select arnsmesu-zones__countries" aria-label="<?php esc_attr_e( 'Countries', 'arn-smart-site-utilities-for-elementor' ); ?>" name="<?php echo esc_attr( $field . '[countries][]' ); ?>" data-placeholder="<?php esc_attr_e( 'Choose countries…', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<?php foreach ( $countries as $code => $country ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( in_array( $code, (array) $row['countries'], true ) ); ?>><?php echo esc_html( html_entity_decode( $country, ENT_QUOTES, 'UTF-8' ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td class="arnsmesu-zones__percent">
				<input type="number" class="small-text" step="0.01" min="<?php echo esc_attr( ARNSMESU_Woo_Zones::MIN_PERCENT ); ?>" max="<?php echo esc_attr( ARNSMESU_Woo_Zones::MAX_PERCENT ); ?>" aria-label="<?php esc_attr_e( 'Price change in percent', 'arn-smart-site-utilities-for-elementor' ); ?>" name="<?php echo esc_attr( $field . '[percent]' ); ?>" value="<?php echo esc_attr( (string) $row['percent'] ); ?>"> %
			</td>
			<td>
				<select class="arnsmesu-zones__choice" aria-label="<?php esc_attr_e( 'Rounding', 'arn-smart-site-utilities-for-elementor' ); ?>" name="<?php echo esc_attr( $field . '[rounding]' ); ?>">
					<?php foreach ( $rounding as $value => $text ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $row['rounding'], $value ); ?>><?php echo esc_html( $text ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td>
				<button type="button" class="button-link button-link-delete" data-arnsmesu-zone-remove><?php esc_html_e( 'Remove', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</td>
		</tr>
		<?php
	}
}
