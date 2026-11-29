<?php
/**
 * Menu & Orders (Dining, VDX-F-080 f1b, PZ2-ST06-04): the one QR code of the menu.
 *
 * The free edition has no tables or rooms: the menu has one QR code, on Products → Menu as an
 * SVG with "Download SVG" and "Open to print" (ARNSMESU_Qr_Code, drawn on the server, no remote
 * service). The code holds a fixed address of the site, the home page with ?arnsmesu_menu=1
 * (address()), never the address of the menu page, of a dish or of a menu: a printed code keeps
 * working when the menu page, its slug, the dishes or the menus change. On template_redirect
 * that address sends the guest on (302, so no browser keeps the answer) to the menu page of the
 * settings while it is published, else to the shop page, else to the home page (target()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Dining_Qr {

	/** Query argument of the fixed address. */
	const ARG = 'arnsmesu_menu';

	/** admin-post action (and nonce action) of the SVG file. */
	const ACTION = 'arnsmesu_dn_qr';

	/** Capability of the SVG file: the capability of Products → Menu. */
	const CAP = 'edit_products';

	/** Pixels of the SVG: a code that prints at a good size. */
	const SIZE = 480;

	/**
	 * While the module runs (ARNSMESU_Dining::boot()).
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'template_redirect', array( __CLASS__, 'forward' ), 1 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'file' ) );
	}

	/**
	 * The fixed address the QR code holds.
	 *
	 * @return string
	 */
	public static function address() {
		return add_query_arg( self::ARG, '1', home_url( '/' ) );
	}

	/**
	 * Where the fixed address sends the guest now: the published menu page of the settings, else
	 * the shop page, else the home page.
	 *
	 * @return string
	 */
	public static function target() {
		$page = (int) ARNSMESU_Dining::setting( 'menu_page' );
		if ( $page > 0 && 'publish' === get_post_status( $page ) ) {
			$url = get_permalink( $page );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		$shop = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		if ( $shop > 0 && 'publish' === get_post_status( $shop ) ) {
			$url = get_permalink( $shop );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		return home_url( '/' );
	}

	/**
	 * template_redirect (priority 1, before WordPress's canonical redirect): the fixed address
	 * sends the guest on.
	 *
	 * @return void
	 */
	public static function forward() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public address printed in a QR code; it only sends the guest on.
		if ( ! isset( $_GET[ self::ARG ] ) ) {
			return;
		}
		wp_safe_redirect( self::target(), 302 );
		exit;
	}

	/**
	 * The SVG of the QR code; '' when no QR code can be made here.
	 *
	 * @return string
	 */
	public static function svg() {
		if ( ! ARNSMESU_Qr_Code::available() ) {
			return '';
		}

		return ARNSMESU_Qr_Code::svg(
			self::address(),
			array(
				'label' => __( 'QR code of the menu', 'arn-smart-site-utilities-for-elementor' ),
				'size'  => self::SIZE,
			)
		);
	}

	/**
	 * The address of the SVG file on admin-post (nonce).
	 *
	 * @param bool $download Whether the browser saves the file (else it opens it, to print).
	 * @return string
	 */
	public static function file_url( $download ) {
		return wp_nonce_url( add_query_arg( 'download', $download ? '1' : '0', admin_url( 'admin-post.php?action=' . self::ACTION ) ), self::ACTION );
	}

	/**
	 * admin-post: the SVG file (capability and nonce).
	 *
	 * @return void
	 */
	public static function file() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$svg = self::svg();
		if ( '' === $svg ) {
			wp_die( esc_html__( 'The QR code could not be made on this server.', 'arn-smart-site-utilities-for-elementor' ), '', array( 'response' => 500 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce was checked above.
		$download = isset( $_GET['download'] ) && '1' === sanitize_key( wp_unslash( $_GET['download'] ) );
		nocache_headers();
		header( 'Content-Type: image/svg+xml; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: ' . ( $download ? 'attachment' : 'inline' ) . '; filename="menu-qr-code.svg"' );
		echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ARNSMESU_Qr_Code::svg() escapes every value in it.
		exit;
	}
}
