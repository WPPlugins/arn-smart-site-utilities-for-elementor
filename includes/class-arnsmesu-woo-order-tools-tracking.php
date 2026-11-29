<?php
/**
 * Invoices & Tracking: the tracking number of an order.
 *
 * The shipment lives in the order meta META, read and written through the
 * WooCommerce order API (order tables and posts storage alike), in the form
 * Shipment Tracking of ARN Smart Vendix keeps its shipments, so a store that
 * moves on to Vendix keeps them:
 *   id       12 hex characters
 *   carrier  "custom" (this edition has no carrier list), or a carrier slug of
 *            Vendix on an order Vendix saved
 *   name     carrier name
 *   link     link pattern ('' for none)
 *   number   tracking number
 *   shipped  date it was entered, Y-m-d
 *   added    Unix time it was entered
 *   source   "manual"
 *   notified 0 (this edition sends no e-mail of its own)
 * This edition edits the first shipment of the list; others Vendix saved are kept.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Woo_Order_Tools_Tracking {

	/** Order meta of the shipments, shared with ARN Smart Vendix. */
	const META = '_arnvx_shipments';

	/** Longest tracking number and link pattern that are kept. */
	const MAX_NUMBER = 100;
	const MAX_LINK   = 500;

	/** Placeholders of a link pattern. */
	const PLACEHOLDERS = array( '{tracking_number}', '{postcode}', '{country}' );

	/**
	 * The well-formed shipments of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array[]
	 */
	public static function all( $order ) {
		$stored = $order->get_meta( self::META, true );
		$list   = array();
		foreach ( is_array( $stored ) ? $stored : array() as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['id'], $row['carrier'], $row['number'] ) ) {
				continue;
			}
			if ( ! preg_match( '/^[a-f0-9]{12}$/', (string) $row['id'] ) || '' === (string) $row['carrier'] || '' === (string) $row['number'] ) {
				continue;
			}
			$list[] = array(
				'id'      => (string) $row['id'],
				'carrier' => (string) $row['carrier'],
				'name'    => isset( $row['name'] ) ? (string) $row['name'] : '',
				'link'    => isset( $row['link'] ) ? (string) $row['link'] : '',
				'number'  => (string) $row['number'],
			);
		}
		return $list;
	}

	/**
	 * The shipment of an order (the first one), or null.
	 *
	 * @param WC_Order $order Order.
	 * @return array|null
	 */
	public static function get( $order ) {
		$list = self::all( $order );
		return $list ? $list[0] : null;
	}

	/**
	 * Saves the shipment of an order from the order box: an empty number
	 * removes it. A private order note records a change.
	 *
	 * @param WC_Order $order   Order.
	 * @param mixed    $carrier Carrier name.
	 * @param mixed    $number  Tracking number.
	 * @param mixed    $link    Link pattern.
	 * @return void
	 */
	public static function save( $order, $carrier, $number, $link ) {
		$carrier = mb_substr( ARNSMESU_Admin::clean_text( $carrier ), 0, ARNSMESU_Woo_Order_Tools::MAX_CARRIER );
		$number  = mb_substr( ARNSMESU_Admin::clean_text( $number ), 0, self::MAX_NUMBER );
		$link    = self::clean_pattern( $link );
		$stored  = $order->get_meta( self::META, true );
		$stored  = is_array( $stored ) ? array_values( $stored ) : array();
		$current = self::get( $order );
		// The first well-formed shipment is the one this box edits.
		$index = null;
		foreach ( $stored as $key => $row ) {
			if ( $current && is_array( $row ) && isset( $row['id'] ) && $row['id'] === $current['id'] ) {
				$index = $key;
				break;
			}
		}

		if ( '' === $number ) {
			if ( null === $index ) {
				return;
			}
			array_splice( $stored, $index, 1 );
			/* translators: 1: Carrier name, 2: Tracking number. */
			$order->add_order_note( sprintf( __( 'Shipment removed: %1$s %2$s', 'arn-smart-site-utilities-for-elementor' ), self::carrier_name( $current ), $current['number'] ), 0, true );
			self::store( $order, $stored );
			return;
		}

		if ( '' === $carrier ) {
			$settings = ARNSMESU_Woo_Order_Tools::settings();
			$carrier  = '' !== $settings['carrier'] ? $settings['carrier'] : __( 'Carrier', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( $current && 'custom' === $current['carrier'] && $carrier === $current['name'] && $number === $current['number'] && $link === $current['link'] ) {
			return;
		}
		$changed = array(
			'carrier' => 'custom',
			'name'    => $carrier,
			'link'    => $link,
			'number'  => $number,
		);
		if ( null === $index ) {
			array_unshift(
				$stored,
				array_merge(
					array( 'id' => bin2hex( random_bytes( 6 ) ) ),
					$changed,
					array(
						'shipped'  => wp_date( 'Y-m-d' ),
						'added'    => time(),
						'source'   => 'manual',
						'notified' => 0,
					)
				)
			);
		} else {
			// The date, the source and the e-mail mark of the shipment stay as they are.
			$stored[ $index ] = array_merge( $stored[ $index ], $changed );
		}
		/* translators: 1: Carrier name, 2: Tracking number. */
		$order->add_order_note( sprintf( __( 'Shipment saved: %1$s %2$s', 'arn-smart-site-utilities-for-elementor' ), $carrier, $number ), 0, true );
		self::store( $order, $stored );
	}

	/**
	 * @param WC_Order $order  Order.
	 * @param array    $stored Shipments as they are kept.
	 */
	private static function store( $order, array $stored ) {
		if ( $stored ) {
			$order->update_meta_data( self::META, array_values( $stored ) );
		} else {
			$order->delete_meta_data( self::META );
		}
		$order->save();
	}

	/**
	 * The name of a shipment's carrier: its own name, or for a carrier of ARN
	 * Smart Vendix's list (an order Vendix saved) a name made from its slug.
	 *
	 * @param array $shipment Shipment.
	 * @return string
	 */
	public static function carrier_name( array $shipment ) {
		if ( '' !== $shipment['name'] ) {
			return $shipment['name'];
		}
		return ucwords( str_replace( array( '-', '_' ), ' ', $shipment['carrier'] ) );
	}

	/**
	 * A link pattern as it is kept, or '' when it is not an http or https
	 * address. Only the known placeholders may stand in braces, and the address
	 * with sample values in their place must come out of esc_url_raw()
	 * unchanged, so nothing in it is silently dropped.
	 *
	 * @param mixed $pattern Submitted pattern.
	 * @return string
	 */
	public static function clean_pattern( $pattern ) {
		$pattern = is_string( $pattern ) ? trim( $pattern ) : '';
		if ( '' === $pattern || strlen( $pattern ) > self::MAX_LINK ) {
			return '';
		}
		$sample = str_replace( self::PLACEHOLDERS, array( 'ARNSMESU0', 'ARNSMESU1', 'ARNSMESU2' ), $pattern );
		if ( false !== strpbrk( $sample, '{}' ) ) {
			return '';
		}
		return '' !== self::safe_url( $sample ) && esc_url_raw( $sample, array( 'http', 'https' ) ) === $sample ? $pattern : '';
	}

	/**
	 * The tracking link of a shipment, or '' without one (or when the result is
	 * not a safe http or https address).
	 *
	 * @param WC_Order $order    Order.
	 * @param array    $shipment Shipment.
	 * @return string
	 */
	public static function link( $order, array $shipment ) {
		if ( '' === $shipment['link'] ) {
			return '';
		}
		$postcode = $order->get_shipping_postcode() ? $order->get_shipping_postcode() : $order->get_billing_postcode();
		$country  = $order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country();
		$url      = str_replace(
			self::PLACEHOLDERS,
			array(
				rawurlencode( $shipment['number'] ),
				rawurlencode( (string) $postcode ),
				rawurlencode( (string) $country ),
			),
			$shipment['link']
		);
		return self::safe_url( $url );
	}

	/**
	 * An address with the http or https scheme, a plain host name, no user name
	 * and no spaces, quotes or angle brackets; '' otherwise.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function safe_url( $url ) {
		if ( '' === $url || preg_match( '/[\s"\'<>\\\\\x00-\x1f\x7f]/', $url ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || ! preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i', $parts['host'] ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * The carrier, the number and the link of a shipment as a WooCommerce table.
	 *
	 * @param WC_Order $order    Order.
	 * @param array    $shipment Shipment.
	 * @return string Escaped HTML.
	 */
	public static function summary_html( $order, array $shipment ) {
		$link = self::link( $order, $shipment );
		$html = '<table class="woocommerce-table shop_table arnsmesu-order-shipment"><tbody>'
			. '<tr><th scope="row">' . esc_html__( 'Carrier', 'arn-smart-site-utilities-for-elementor' ) . '</th><td>' . esc_html( self::carrier_name( $shipment ) ) . '</td></tr>'
			. '<tr><th scope="row">' . esc_html__( 'Tracking number', 'arn-smart-site-utilities-for-elementor' ) . '</th><td><bdi>' . esc_html( $shipment['number'] ) . '</bdi></td></tr>';
		if ( '' !== $link ) {
			$html .= '<tr><th scope="row">' . esc_html__( 'Tracking', 'arn-smart-site-utilities-for-elementor' ) . '</th><td><a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Track the shipment', 'arn-smart-site-utilities-for-elementor' ) . '</a></td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * woocommerce_email_order_meta: the shipment in WooCommerce's e-mails to the customer.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether the e-mail goes to the store.
	 * @param bool     $plain_text    Whether the e-mail is plain text.
	 */
	public static function email( $order, $sent_to_admin = false, $plain_text = false ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order ) {
			return;
		}
		$shipment = self::get( $order );
		if ( ! $shipment ) {
			return;
		}
		$link = self::link( $order, $shipment );
		if ( $plain_text ) {
			echo "\n" . esc_html( wc_strtoupper( __( 'Shipment', 'arn-smart-site-utilities-for-elementor' ) ) ) . "\n";
			echo esc_html__( 'Carrier', 'arn-smart-site-utilities-for-elementor' ) . ': ' . esc_html( self::carrier_name( $shipment ) ) . "\n";
			echo esc_html__( 'Tracking number', 'arn-smart-site-utilities-for-elementor' ) . ': ' . esc_html( $shipment['number'] ) . "\n";
			if ( '' !== $link ) {
				echo esc_html__( 'Tracking', 'arn-smart-site-utilities-for-elementor' ) . ': ' . esc_url_raw( $link ) . "\n";
			}
			return;
		}
		echo '<h2>' . esc_html__( 'Shipment', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		echo '<p>' . esc_html( self::carrier_name( $shipment ) ) . ': <strong>' . esc_html( $shipment['number'] ) . '</strong>';
		if ( '' !== $link ) {
			echo '<br><a href="' . esc_url( $link ) . '">' . esc_html__( 'Track the shipment', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		echo '</p>';
	}
}
