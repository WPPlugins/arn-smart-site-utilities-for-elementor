<?php
/**
 * Donations: receipts (bilet-e/ONERI.md K24).
 *
 * - The receipt e-mail (HTML, wp_mail()) goes to the donor once, when the donation is paid (a
 *   conditional UPDATE of receipt_sent_gmt claims it; a manager may send it again from the
 *   Donations screen). Its subject and text are editable (settings receipt_subject,
 *   receipt_body; placeholders {name}, {amount}, {total}, {date}, {campaign}, {receipt_no},
 *   {organization}, {address}, {link}, {site}); the default text names no tax rule and no
 *   country (the receipt is not tied to a country). Below the text: the receipt itself.
 * - The receipt page: the link of the e-mail (/?arnvx_don=<id>&arnvx_don_key=<token>; the token
 *   moves to a cookie on the first visit and the address loses it) shows the printable receipt;
 *   a fresh link replaces the previous one. The link and cookie names are ARN Smart Vendix's, so
 *   a receipt link keeps working when the site moves from one plugin to the other.
 * - The receipt shows the organization (the name and address of the receipt settings, else
 *   Company Data), the number, the date, the donor's name (also for an anonymous gift: only
 *   public places hide it), the campaign, the gift (and a fee covered with ARN Smart Vendix,
 *   apart), the payment method; below them the site's tax note and the signer (settings
 *   receipt_tax_note, receipt_signer; PZ2-ST02-02). A refunded donation keeps its number and
 *   says "Refunded".
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Receipts {

	/** Query argument of the donation. */
	const ARG_DONATION = 'arnvx_don';

	/** Query argument of the token (first visit only). */
	const ARG_KEY = 'arnvx_don_key';

	/** Cookie that keeps a link's token after its first visit ("<donation>:<token>"). */
	const COOKIE = 'arnvx_don_receipt';

	/** Seconds the cookie keeps the token. */
	const COOKIE_SECONDS = 3600;

	/**
	 * Hooks the receipt page (front end; also while the module is off, so a link in an e-mail keeps
	 * working).
	 *
	 * @return void
	 */
	public static function init_page() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
	}

	/* The e-mail ----------------------------------------------------------------------------------- */

	/**
	 * Sends the receipt e-mail of a paid donation: once, unless a manager sends it again.
	 *
	 * @param int  $id    Donation.
	 * @param bool $again A manager sends it again (also for a refunded donation).
	 * @return bool Whether wp_mail() took the message.
	 */
	public static function send( $id, $again = false ) {
		global $wpdb;
		$row   = ARNSMESU_Donations_Ledger::get( $id, true );
		$donor = $row ? ARNSMESU_Donations_Donors::get( (int) $row['donor_id'] ) : null;
		if ( ! $row || ! in_array( $row['status'], $again ? array( 'paid', 'refunded' ) : array( 'paid' ), true ) || ! $donor || empty( $donor['email'] ) ) {
			return false;
		}
		$table = ARNSMESU_Donations_Schema::table( 'donations' );
		if ( ! $again ) {
			$claimed = 1 === (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET receipt_sent_gmt = %s WHERE id = %d AND receipt_sent_gmt IS NULL', $table, gmdate( 'Y-m-d H:i:s' ), (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The conditional update is the lock.
			if ( ! $claimed ) {
				return false;
			}
		}
		$link = self::url( (int) $id, ARNSMESU_Donations_Ledger::new_token( (int) $id ) );
		$row  = ARNSMESU_Donations_Ledger::get( $id, true );
		$sent = (bool) ARNSMESU_Multilingual::in_language(
			(string) $row['lang'],
			static function () use ( $row, $donor, $link ) {
				$settings = ARNSMESU_Donations::settings();
				$values   = self::placeholders( $row, $link );
				$subject  = '' !== trim( (string) $settings['receipt_subject'] ) ? (string) $settings['receipt_subject'] : self::default_subject();
				$intro    = '' !== trim( (string) $settings['receipt_body'] ) ? (string) $settings['receipt_body'] : self::default_body();
				$body     = self::wrap(
					wpautop( esc_html( strtr( $intro, $values ) ) )
					. self::html( $row )
					. '<p style="margin:24px 0;"><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:12px 20px;background:#1d2327;color:#ffffff;text-decoration:none;border-radius:4px;">' . esc_html__( 'View and print your receipt', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>'
				);
				return wp_mail( (string) $donor['email'], wp_strip_all_tags( strtr( $subject, $values ) ), $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
			}
		);
		if ( ! $sent && ! $again ) {
			// Not sent: the next attempt (a manager's "Send again") may claim it.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET receipt_sent_gmt = NULL WHERE id = %d', $table, (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		} elseif ( $sent && $again ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET receipt_sent_gmt = %s WHERE id = %d', $table, gmdate( 'Y-m-d H:i:s' ), (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		}
		ARNSMESU_Donations_Ledger::forget( $id );
		return $sent;
	}

	/**
	 * The default subject of the receipt e-mail.
	 *
	 * @return string
	 */
	public static function default_subject() {
		return __( 'Donation receipt {receipt_no}', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The default text of the receipt e-mail (no tax rule, no country).
	 *
	 * @return string
	 */
	public static function default_body() {
		return __( "Dear {name},\n\nthank you for your donation of {amount} to {campaign}. Your receipt {receipt_no} is below; keep this e-mail for your records.\n\n{organization}", 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The placeholders of the texts.
	 *
	 * @param array  $row  Donation.
	 * @param string $link Receipt page address ('' when the message has none).
	 * @return string[]
	 */
	public static function placeholders( array $row, $link ) {
		return array(
			'{name}'         => ARNSMESU_Donations_Donors::full_name( $row ),
			'{amount}'       => ARNSMESU_Donations::money( (float) $row['amount'], (string) $row['currency'] ),
			'{total}'        => ARNSMESU_Donations::money( (float) $row['amount'] + (float) $row['fee_amount'], (string) $row['currency'] ),
			'{date}'         => self::date( (string) $row['paid_utc'] ),
			'{campaign}'     => ARNSMESU_Donations_Post_Types::title( (int) $row['campaign_id'] ),
			'{receipt_no}'   => (string) $row['receipt_no'],
			'{organization}' => self::organization(),
			'{address}'      => self::organization_address(),
			'{link}'         => (string) $link,
			'{site}'         => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * The organization's name (the receipt setting, else Company Data, else the site name).
	 *
	 * @return string
	 */
	public static function organization() {
		$own = trim( (string) ARNSMESU_Donations::settings()['receipt_org_name'] );
		if ( '' !== $own ) {
			return $own;
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		return class_exists( 'ARNSMESU_Global_Company_Information' ) ? ARNSMESU_Global_Company_Information::value( 'company_name', $site ) : $site;
	}

	/**
	 * The organization's address (the receipt setting, else Company Data; '' for none).
	 *
	 * @return string
	 */
	public static function organization_address() {
		$own = trim( (string) ARNSMESU_Donations::settings()['receipt_org_addr'] );
		if ( '' !== $own ) {
			return $own;
		}
		return class_exists( 'ARNSMESU_Global_Company_Information' ) ? ARNSMESU_Global_Company_Information::value( 'company_address', '' ) : '';
	}

	/**
	 * The end of a receipt: the site's tax note and the signer under a line for a handwritten
	 * signature on the printed copy ('' while both are empty).
	 *
	 * @return string HTML with inline styles.
	 */
	public static function footer_html() {
		$settings = ARNSMESU_Donations::settings();
		$note     = trim( (string) $settings['receipt_tax_note'] );
		$signer   = trim( (string) $settings['receipt_signer'] );
		$html     = '';
		if ( '' !== $note ) {
			$html .= '<p class="arnsmesu-don-receipt__note" style="margin:16px 0 0;font-size:13px;white-space:pre-line;">' . esc_html( $note ) . '</p>';
		}
		if ( '' !== $signer ) {
			$html .= '<div class="arnsmesu-don-receipt__signer" style="margin:40px 0 0;max-width:280px;">'
				. '<p style="margin:0;padding-top:6px;border-top:1px solid #8c8f94;white-space:pre-line;">' . esc_html( $signer ) . '</p>'
				. '<p style="margin:2px 0 0;font-size:12px;color:#50575e;">' . esc_html__( 'Authorized signature', 'arn-smart-site-utilities-for-elementor' ) . '</p>'
				. '</div>';
		}
		return $html;
	}

	/**
	 * A payment time as a date of the site.
	 *
	 * @param string $utc UTC time.
	 * @return string
	 */
	public static function date( $utc ) {
		$stamp = '' !== (string) $utc ? strtotime( $utc . ' UTC' ) : false;
		return false !== $stamp ? wp_date( get_option( 'date_format' ), $stamp ) : '';
	}

	/* The receipt ------------------------------------------------------------------------------------ */

	/**
	 * The receipt of a donation (HTML with inline styles: the e-mail and the page).
	 *
	 * @param array $row Donation.
	 * @return string
	 */
	public static function html( array $row ) {
		$money = static function ( $amount ) use ( $row ) {
			return ARNSMESU_Donations::money( (float) $amount, (string) $row['currency'] );
		};
		$lines = array(
			__( 'Receipt number', 'arn-smart-site-utilities-for-elementor' ) => (string) $row['receipt_no'],
			__( 'Date', 'arn-smart-site-utilities-for-elementor' )           => self::date( (string) $row['paid_utc'] ),
			__( 'Donor', 'arn-smart-site-utilities-for-elementor' )          => ARNSMESU_Donations_Donors::full_name( $row ),
			__( 'Campaign', 'arn-smart-site-utilities-for-elementor' )       => ARNSMESU_Donations_Post_Types::title( (int) $row['campaign_id'] ),
			__( 'Donation', 'arn-smart-site-utilities-for-elementor' )       => $money( $row['amount'] ),
		);
		if ( (float) $row['fee_amount'] > 0 ) {
			$lines[ __( 'Fees covered by the donor', 'arn-smart-site-utilities-for-elementor' ) ] = $money( $row['fee_amount'] );
			$lines[ __( 'Total paid', 'arn-smart-site-utilities-for-elementor' ) ]                = $money( (float) $row['amount'] + (float) $row['fee_amount'] );
		}
		$lines[ __( 'Payment method', 'arn-smart-site-utilities-for-elementor' ) ] = ARNSMESU_Donations_Ledger::method_label( (string) $row['method'] );

		$html  = '<div class="arnsmesu-don-receipt" style="border:1px solid #dcdcde;border-radius:6px;padding:16px;margin:16px 0;">';
		$html .= '<p style="margin:0;font-weight:600;">' . esc_html( self::organization() ) . '</p>';
		if ( '' !== self::organization_address() ) {
			$html .= '<p style="margin:0 0 12px;white-space:pre-line;">' . esc_html( self::organization_address() ) . '</p>';
		}
		$html .= '<h2 style="margin:12px 0;font-size:20px;">' . esc_html__( 'Donation receipt', 'arn-smart-site-utilities-for-elementor' ) . '</h2>';
		if ( 'refunded' === $row['status'] ) {
			$html .= '<p style="margin:0 0 12px;padding:8px;background:#fcf0f1;border-left:4px solid #d63638;">' . esc_html__( 'Refunded: this donation was given back.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		} elseif ( 'cancelled' === $row['status'] ) {
			$html .= '<p style="margin:0 0 12px;padding:8px;background:#fcf0f1;border-left:4px solid #d63638;">' . esc_html__( 'Cancelled: this donation does not count.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
		}
		$html .= '<table style="border-collapse:collapse;width:100%;" role="presentation">';
		foreach ( $lines as $label => $value ) {
			$html .= '<tr><th scope="row" style="text-align:start;padding:6px 12px 6px 0;border-bottom:1px solid #f0f0f1;font-weight:600;vertical-align:top;">' . esc_html( $label ) . '</th><td style="padding:6px 0;border-bottom:1px solid #f0f0f1;white-space:pre-line;">' . esc_html( $value ) . '</td></tr>';
		}
		$html .= '</table>' . self::footer_html() . '</div>';
		return $html;
	}

	/**
	 * The HTML document of a message.
	 *
	 * @param string $content HTML of the content.
	 * @return string
	 */
	private static function wrap( $content ) {
		$rtl = is_rtl() ? ' dir="rtl"' : '';
		return '<!DOCTYPE html><html' . $rtl . '><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"></head>'
			. '<body style="margin:0;padding:24px;background:#f6f7f7;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;color:#1d2327;">'
			. '<div style="max-width:600px;margin:0 auto;background:#ffffff;padding:24px;border-radius:8px;">' . $content . '</div>'
			. '</body></html>';
	}

	/* The page --------------------------------------------------------------------------------------- */

	/**
	 * The receipt page link of a donation and token.
	 *
	 * @param int    $id    Donation.
	 * @param string $token Raw token.
	 * @return string
	 */
	public static function url( $id, $token ) {
		return add_query_arg(
			array(
				self::ARG_DONATION => (int) $id,
				self::ARG_KEY      => rawurlencode( (string) $token ),
			),
			home_url( '/' )
		);
	}

	/**
	 * template_redirect: the receipt page for /?arnvx_don=<id> (the token from the link's first
	 * visit, kept in a cookie).
	 *
	 * @return void
	 */
	public static function maybe_render() {
		// The token is the authority of the page.
		if ( ! isset( $_GET[ self::ARG_DONATION ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$id = absint( wp_unslash( $_GET[ self::ARG_DONATION ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// No page cache keeps the page or its PDF, nor the first visit's redirect, which leaves the link's cookie.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( isset( $_GET[ self::ARG_KEY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token = sanitize_text_field( wp_unslash( $_GET[ self::ARG_KEY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( null !== ARNSMESU_Donations_Ledger::find_by_token( $id, $token ) ) {
				self::keep_token( $id, $token );
			}
			wp_safe_redirect( add_query_arg( self::ARG_DONATION, $id, home_url( '/' ) ) );
			exit;
		}
		$row  = ARNSMESU_Donations_Ledger::find_by_token( $id, self::cookie_token( $id ) );
		$show = $row && in_array( $row['status'], array( 'paid', 'refunded', 'cancelled' ), true );

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		if ( ! $show ) {
			status_header( 404 );
		}
		// The page is a document of its own: its template prints the registered stylesheet.
		ARNSMESU_Donations_Form::register_assets();
		ARNSMESU_Donations_Form::template(
			'receipt.php',
			array(
				'row'  => $show ? $row : null,
				'html' => $show ? self::html( $row ) : '',
			)
		);
		exit;
	}

	/**
	 * Keeps a link's token in a cookie for the page that follows the redirect.
	 *
	 * @param int    $id    Donation.
	 * @param string $token Raw token.
	 * @return void
	 */
	private static function keep_token( $id, $token ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			(int) $id . ':' . $token,
			array(
				'expires'  => time() + self::COOKIE_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * The token the cookie keeps for a donation ('' for none).
	 *
	 * @param int $id Donation.
	 * @return string
	 */
	private static function cookie_token( $id ) {
		$value = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		$parts = explode( ':', $value, 2 );
		return 2 === count( $parts ) && (int) $parts[0] === (int) $id ? $parts[1] : '';
	}
}
