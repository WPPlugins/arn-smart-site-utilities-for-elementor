<?php
/**
 * Events: the ticket e-mail, its resending, the oversold e-mails and the notice of a
 * cancelled or postponed date (bilet-e/ONERI.md K5, K11, K12).
 *
 * The ticket e-mail (HTML, wp_mail()) goes to the buyer in the language of the order. Every
 * valid ticket is in it with its type, holder, QR code and typed code:
 * - the QR code is an image embedded with "cid:" (added to this message only, on
 *   phpmailer_init, and taken off right after) and a PNG attachment
 *   (ARNSMESU_Gate_Qr::png()); mail programs rarely show SVG or data: addresses;
 * - a link to the ticket page (ARNSMESU_Events_Page: the QR codes as SVG, printable),
 *   and the calendar file (.ics) attached while the setting "attach_ics" is on.
 * Mail plugins that send through an API instead of PHPMailer may drop the embedded image;
 * the attachments and the link are always there. The subject and the text can be edited
 * (settings email_subject, email_body; placeholders {name}, {event}, {date}, {venue},
 * {count}, {link}, {site}).
 *
 * The buyer may have the e-mail sent again from the ticket page once every RESEND_MINUTES
 * (resend_to_buyer(): the same QR codes and the same page link); staff send it again from
 * the attendee list (a new page link). The QR codes never change by resending.
 *
 * Messages, logs and notes never name the buyer: only ids and counts.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Events_Emails {

	/** Minutes between two resends asked by the buyer. */
	const RESEND_MINUTES = 10;

	/** Prefix of the temporary folder of a message's QR images. */
	const DIR_PREFIX = 'arnsmesu-tk-qr-';

	/** @var array Images embedded in the message being sent: cid => array( bytes, name ). */
	private static $embed = array();

	/**
	 * Sends the ticket e-mail of a paid or free order.
	 *
	 * @param int    $order_id Order.
	 * @param string $page     Address of the ticket page (ARNSMESU_Events_Page::new_link()).
	 * @return bool Whether wp_mail() took the message.
	 */
	public static function send_tickets( $order_id, $page ) {
		$row = ARNSMESU_Events_Orders::get( $order_id, true );
		if ( ! $row || ! in_array( $row['status'], ARNSMESU_Events_Orders::ISSUED, true ) || '' === (string) $row['buyer_email'] ) {
			return false;
		}
		$tickets = array_values(
			array_filter(
				ARNSMESU_Events_Tickets::for_order( $order_id ),
				static function ( $ticket ) {
					return 'valid' === $ticket['status'];
				}
			)
		);
		$date = ARNSMESU_Events_Occurrences::get( (int) $row['occurrence_id'], true );
		if ( ! $tickets || ! $date ) {
			return false;
		}

		return (bool) ARNSMESU_Multilingual::in_language(
			(string) $row['lang'],
			static function () use ( $row, $tickets, $date, $page ) {
				$settings = ARNSMESU_Events::settings();
				$values   = self::placeholders( $row, $date, $page );
				$subject  = '' !== trim( (string) $settings['email_subject'] ) ? (string) $settings['email_subject'] : self::default_subject();
				$intro    = '' !== trim( (string) $settings['email_body'] ) ? (string) $settings['email_body'] : self::default_body();
				$subject  = wp_strip_all_tags( strtr( $subject, $values ) );

				$folder = self::folder();
				$files  = array();
				$blocks = '';
				foreach ( $tickets as $number => $ticket ) {
					$blocks .= self::ticket_block( $ticket, $number + 1, $folder, $files );
				}
				if ( ! empty( $settings['attach_ics'] ) ) {
					$ics = ARNSMESU_Events_Ics::write( ARNSMESU_Events_Ics::build( $date ) );
					if ( '' !== $ics ) {
						$files[] = $ics;
					}
				}
				$body = self::wrap(
					wpautop( esc_html( strtr( $intro, $values ) ) )
					. $blocks
					. '<p style="margin:24px 0;"><a href="' . esc_url( $page ) . '" style="display:inline-block;padding:12px 20px;background:#1d2327;color:#ffffff;text-decoration:none;border-radius:4px;">' . esc_html__( 'View and print your tickets', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>'
					. '<p style="font-size:13px;color:#50575e;">' . esc_html__( 'Add to your calendar:', 'arn-smart-site-utilities-for-elementor' ) . ' <a href="' . esc_url( ARNSMESU_Events_Ics::download_url( (int) $date['id'] ) ) . '">' . esc_html__( 'Calendar file (.ics)', 'arn-smart-site-utilities-for-elementor' ) . '</a> · <a href="' . esc_url( ARNSMESU_Events_Ics::google_url( $date ) ) . '">' . esc_html__( 'Google Calendar', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>'
				);

				add_action( 'phpmailer_init', array( __CLASS__, 'embed_images' ) );
				try {
					$sent = wp_mail( (string) $row['buyer_email'], $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ), $files );
				} finally {
					remove_action( 'phpmailer_init', array( __CLASS__, 'embed_images' ) );
					self::$embed = array();
					self::clean_up( $folder, $files );
				}
				return $sent;
			}
		);
	}

	/**
	 * Sends the ticket e-mail again for the buyer of the ticket page, at most once every
	 * RESEND_MINUTES (one conditional UPDATE of resent_gmt): the same page link.
	 *
	 * @param int    $order_id Order.
	 * @param string $token    The page token the buyer opened the page with.
	 * @return true|WP_Error
	 */
	public static function resend_to_buyer( $order_id, $token ) {
		global $wpdb;
		$row = ARNSMESU_Events_Page::find( $order_id, $token );
		if ( ! $row || ! in_array( $row['status'], ARNSMESU_Events_Orders::ISSUED, true ) ) {
			return new WP_Error( 'tickets_resend_gone', __( 'These tickets cannot be sent again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$now   = time();
		$taken = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; the conditional update is the rate limit.
			$wpdb->prepare(
				'UPDATE %i SET resent_gmt = %s WHERE id = %d AND ( resent_gmt IS NULL OR resent_gmt < %s )',
				ARNSMESU_Events_Schema::table( 'orders' ),
				gmdate( 'Y-m-d H:i:s', $now ),
				(int) $order_id,
				gmdate( 'Y-m-d H:i:s', $now - self::RESEND_MINUTES * MINUTE_IN_SECONDS )
			)
		);
		if ( 1 !== (int) $taken ) {
			/* translators: %d: minutes. */
			return new WP_Error( 'tickets_resend_rate', sprintf( __( 'The e-mail was sent a moment ago. You can send it again after %d minutes.', 'arn-smart-site-utilities-for-elementor' ), self::RESEND_MINUTES ) );
		}
		if ( ! self::send_tickets( $order_id, ARNSMESU_Events_Page::url( $order_id, $token ) ) ) {
			return new WP_Error( 'tickets_resend_failed', __( 'The e-mail could not be sent. Please try again later.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * The e-mails of an order paid after its places were let go with no places left: to the
	 * buyer (no tickets, a refund follows) and to the site.
	 *
	 * @param int $order_id Order.
	 * @return void
	 */
	public static function send_oversold( $order_id ) {
		$row  = ARNSMESU_Events_Orders::get( $order_id, true );
		$date = $row ? ARNSMESU_Events_Occurrences::get( (int) $row['occurrence_id'] ) : null;
		if ( ! $row || ! $date ) {
			return;
		}
		ARNSMESU_Multilingual::in_language(
			(string) $row['lang'],
			static function () use ( $row, $date ) {
				$title = self::title( $row );
				if ( '' !== (string) $row['buyer_email'] ) {
					/* translators: %s: event title. */
					$subject = sprintf( __( 'Your tickets for %s could not be issued', 'arn-smart-site-utilities-for-elementor' ), $title );
					$text    = array(
						/* translators: 1: event title, 2: date. */
						sprintf( __( 'We received your payment for %1$s on %2$s, but the last places were taken while your payment was on its way. No tickets could be issued.', 'arn-smart-site-utilities-for-elementor' ), $title, ARNSMESU_Events_Occurrences::label( $date ) ),
						__( 'We will refund your payment. We are sorry for the trouble.', 'arn-smart-site-utilities-for-elementor' ),
						get_bloginfo( 'name' ),
					);
					wp_mail( (string) $row['buyer_email'], wp_strip_all_tags( $subject ), implode( "\n\n", $text ) );
				}
			}
		);
		$admin = (string) get_option( 'admin_email' );
		if ( is_email( $admin ) ) {
			$link = (int) $row['wc_order_id'] > 0 && function_exists( 'wc_get_order' ) && wc_get_order( (int) $row['wc_order_id'] ) ? wc_get_order( (int) $row['wc_order_id'] )->get_edit_order_url() : admin_url();
			wp_mail(
				$admin,
				/* translators: %d: ticket order number. */
				sprintf( __( 'Ticket order #%d was paid but no places were left', 'arn-smart-site-utilities-for-elementor' ), (int) $row['id'] ),
				implode(
					"\n\n",
					array(
						/* translators: 1: ticket order number, 2: event title, 3: date. */
						sprintf( __( 'Ticket order #%1$d for %2$s on %3$s was paid after its hold ran out, and no places were left. No tickets were issued and the buyer was told that a refund follows.', 'arn-smart-site-utilities-for-elementor' ), (int) $row['id'], self::title( $row ), ARNSMESU_Events_Occurrences::label( $date ) ),
						__( 'Please refund the order in WooCommerce:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . $link,
					)
				)
			);
		}
	}

	/**
	 * The e-mail to the site about a second payment of a ticket order already paid with
	 * another order (no tickets for it; the payment is to be refunded).
	 *
	 * @param int      $order_id Ticket order.
	 * @param WC_Order $order    WooCommerce order of the second payment.
	 * @return void
	 */
	public static function send_paid_twice( $order_id, $order ) {
		$admin = (string) get_option( 'admin_email' );
		if ( ! is_email( $admin ) || ! is_object( $order ) || ! method_exists( $order, 'get_edit_order_url' ) ) {
			return;
		}
		wp_mail(
			$admin,
			/* translators: %d: ticket order number. */
			sprintf( __( 'Ticket order #%d was paid twice', 'arn-smart-site-utilities-for-elementor' ), (int) $order_id ),
			implode(
				"\n\n",
				array(
					/* translators: 1: ticket order number, 2: WooCommerce order number. */
					sprintf( __( 'Ticket order #%1$d was already paid with another order, and order %2$s paid it again. No second set of tickets was issued.', 'arn-smart-site-utilities-for-elementor' ), (int) $order_id, $order->get_order_number() ),
					__( 'Please refund this order in WooCommerce:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . $order->get_edit_order_url(),
				)
			)
		);
	}

	/**
	 * The notice of a cancelled or postponed date to one order's buyer (plain text, the
	 * text staff confirmed; ARNSMESU_Events_Status sends it in parts).
	 *
	 * @param int    $order_id Order.
	 * @param string $subject  Subject (placeholders allowed).
	 * @param string $text     Text (placeholders allowed).
	 * @return bool Whether wp_mail() took the message.
	 */
	public static function send_notice( $order_id, $subject, $text ) {
		$row  = ARNSMESU_Events_Orders::get( $order_id, true );
		$date = $row ? ARNSMESU_Events_Occurrences::get( (int) $row['occurrence_id'], true ) : null;
		if ( ! $row || ! $date || '' === (string) $row['buyer_email'] ) {
			return false;
		}
		return (bool) ARNSMESU_Multilingual::in_language(
			(string) $row['lang'],
			static function () use ( $row, $date, $subject, $text ) {
				$values = self::placeholders( $row, $date, '' );
				return wp_mail( (string) $row['buyer_email'], wp_strip_all_tags( strtr( (string) $subject, $values ) ), wp_strip_all_tags( strtr( (string) $text, $values ) ) );
			}
		);
	}

	/**
	 * phpmailer_init of the ticket e-mail: embeds its QR images.
	 *
	 * @param PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 * @return void
	 */
	public static function embed_images( $mailer ) {
		foreach ( self::$embed as $cid => $image ) {
			$mailer->addStringEmbeddedImage( $image[0], $cid, $image[1], 'base64', 'image/png' );
		}
	}

	/**
	 * The default subject of the ticket e-mail.
	 *
	 * @return string
	 */
	public static function default_subject() {
		return __( 'Your tickets for {event}', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The default text of the ticket e-mail.
	 *
	 * @return string
	 */
	public static function default_body() {
		return __( "Hello {name},\n\nhere are your tickets for {event} on {date}. Show the QR code of each ticket at the entrance, on your phone or printed. The tickets are also attached to this e-mail.", 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The placeholders of the texts.
	 *
	 * @param array  $row  Order.
	 * @param array  $date Date.
	 * @param string $page Ticket page address ('' when the message has none).
	 * @return string[]
	 */
	private static function placeholders( array $row, array $date, $page ) {
		$post_id = ARNSMESU_Multilingual::object_id( (int) $row['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE );
		return array(
			'{name}'  => (string) $row['buyer_name'],
			'{event}' => self::title( $row ),
			'{date}'  => ARNSMESU_Events_Occurrences::label( $date ),
			'{venue}' => ARNSMESU_Events_Post_Types::venue_line( ARNSMESU_Events_Post_Types::venue( $post_id ) ),
			'{count}' => (string) (int) $row['quantity'],
			'{link}'  => (string) $page,
			'{site}'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
	}

	/**
	 * The event title of an order, in the current language.
	 *
	 * @param array $row Order.
	 * @return string
	 */
	private static function title( array $row ) {
		return wp_strip_all_tags( get_the_title( ARNSMESU_Multilingual::object_id( (int) $row['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE ) ) );
	}

	/**
	 * One ticket of the e-mail: its type, holder, QR image (embedded and attached) and code.
	 *
	 * @param array  $ticket Ticket.
	 * @param int    $number Its number in the message.
	 * @param string $folder Temporary folder of the attachments ('' without one).
	 * @param array  $files  Attachments (the PNG is added).
	 * @return string HTML.
	 */
	private static function ticket_block( array $ticket, $number, $folder, array &$files ) {
		$token = ARNSMESU_Events_Tickets::token( $ticket );
		$png   = '' === $token ? '' : ARNSMESU_Gate_Qr::png( $token );
		$image = '';
		if ( '' !== $png ) {
			$cid                 = 'arnsmesu-tk-' . (int) $ticket['id'] . '@' . ( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'localhost' );
			$name                = 'ticket-' . (int) $number . '.png';
			self::$embed[ $cid ] = array( $png, $name );
			if ( '' !== $folder && false !== file_put_contents( $folder . '/' . $name, $png ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A private temporary file for wp_mail().
				$files[] = $folder . '/' . $name;
			}
			/* translators: %d: ticket number in the e-mail. */
			$image = '<img src="cid:' . esc_attr( $cid ) . '" width="220" height="220" alt="' . esc_attr( sprintf( __( 'QR code of ticket %d (also attached)', 'arn-smart-site-utilities-for-elementor' ), $number ) ) . '" style="display:block;margin:8px 0;">';
		}
		$code = ARNSMESU_Events_Tickets::code( $ticket );
		return '<div style="border:1px solid #dcdcde;border-radius:6px;padding:16px;margin:16px 0;">'
			/* translators: %d: ticket number in the e-mail. */
			. '<p style="margin:0 0 4px;font-weight:600;">' . esc_html( sprintf( __( 'Ticket %d', 'arn-smart-site-utilities-for-elementor' ), $number ) ) . ' · ' . esc_html( (string) $ticket['type_name'] ) . '</p>'
			. '<p style="margin:0;">' . esc_html( (string) $ticket['holder_name'] ) . '</p>'
			. $image
			. ( '' !== $code ? '<p style="margin:0;font-family:monospace;font-size:16px;">' . esc_html__( 'Code:', 'arn-smart-site-utilities-for-elementor' ) . ' ' . esc_html( $code ) . '</p>' : '' )
			. '</div>';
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

	/**
	 * A private temporary folder for the QR attachments of one message.
	 *
	 * @return string Path, '' when none could be made.
	 */
	private static function folder() {
		$dir = trailingslashit( get_temp_dir() ) . self::DIR_PREFIX . wp_generate_password( 20, false );
		return self::temp_files()->mkdir( $dir, 0700 ) ? $dir : '';
	}

	/**
	 * The WordPress filesystem's direct access for the private temporary files of a message
	 * (folders 0700, files 0600). They are this PHP process's own files in the temporary folder,
	 * whatever method the site uses for its own folders.
	 *
	 * @return WP_Filesystem_Direct
	 */
	public static function temp_files() {
		if ( ! class_exists( 'WP_Filesystem_Direct', false ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		}
		return new WP_Filesystem_Direct( null );
	}

	/**
	 * Removes the attachments of a message and their folders; other paths are left alone.
	 *
	 * @param string   $folder QR folder of the message.
	 * @param string[] $files  Attachments.
	 * @return void
	 */
	private static function clean_up( $folder, array $files ) {
		foreach ( $files as $file ) {
			if ( ARNSMESU_Events_Ics::FILE_NAME === basename( $file ) ) {
				ARNSMESU_Events_Ics::remove( $file );
			} elseif ( '' !== $folder && dirname( $file ) === $folder && is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		if ( '' !== $folder && 0 === strpos( basename( $folder ), self::DIR_PREFIX ) && is_dir( $folder ) ) {
			rmdir( $folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Own temporary folder.
		}
	}
}
