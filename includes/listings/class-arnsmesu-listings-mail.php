<?php
/**
 * Listings (VDX-F-072 b): the plain-text e-mails of the module and the owner's address.
 *
 * Every e-mail goes through the filter arnsmesu/listings/mail, which may change it or
 * return false to send nothing. The subject is one line and starts with the site name.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Mail {

	/**
	 * Sends a plain-text e-mail.
	 *
	 * @param string $to      One address.
	 * @param string $subject Subject without the site name.
	 * @param string $body    Text.
	 * @param string $context What the e-mail is about, e.g. expiry_reminder.
	 * @param array  $args    reply_to (the address an answer goes to), reply_name (its name).
	 * @return bool Whether wp_mail() accepted it.
	 */
	public static function send( $to, $subject, $body, $context = '', array $args = array() ) {
		$site    = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		$reply   = isset( $args['reply_to'] ) ? sanitize_email( (string) $args['reply_to'] ) : '';
		if ( '' !== $reply && is_email( $reply ) ) {
			// Quotes and backslashes would break the header: the name goes without them.
			$name      = isset( $args['reply_name'] ) ? trim( str_replace( array( '"', '\\' ), '', sanitize_text_field( (string) $args['reply_name'] ) ) ) : '';
			$headers[] = 'Reply-To: ' . ( '' !== $name ? '"' . $name . '" <' . $reply . '>' : $reply );
		}
		$mail = array(
			'to'      => (string) $to,
			/* translators: 1: site name, 2: subject. */
			'subject' => sprintf( __( '[%1$s] %2$s', 'arn-smart-site-utilities-for-elementor' ), $site, $subject ),
			'body'    => (string) $body,
			// The filter may add or change headers.
			'headers' => $headers,
		);

		/**
		 * An e-mail of the listings module before it is sent; false sends nothing.
		 *
		 * @param array|false $mail    to, subject, body, headers.
		 * @param string      $context What the e-mail is about.
		 */
		$mail = apply_filters( 'arnsmesu/listings/mail', $mail, (string) $context );
		if ( ! is_array( $mail ) || empty( $mail['to'] ) || ! is_email( $mail['to'] ) ) {
			return false;
		}
		// One line: no header can be added through a title.
		$subject = trim( (string) preg_replace( '/[\r\n]+/', ' ', (string) $mail['subject'] ) );
		$headers = array();
		foreach ( (array) $mail['headers'] as $header ) {
			if ( is_string( $header ) && ! preg_match( '/[\r\n]/', $header ) ) {
				$headers[] = $header;
			}
		}
		return (bool) wp_mail( $mail['to'], $subject, (string) $mail['body'], $headers );
	}

	/**
	 * The address of a listing's owner: the e-mail of the visitor who posted it without
	 * an account, else the e-mail of its author.
	 *
	 * @param int $post_id Post ID.
	 * @return string '' when none is known.
	 */
	public static function owner_email( $post_id ) {
		$guest = (string) get_post_meta( (int) $post_id, ARNSMESU_Listings::META_GUEST_EMAIL, true );
		if ( '' !== $guest && is_email( $guest ) ) {
			return $guest;
		}
		$user = get_userdata( ARNSMESU_Listings::owner_id( (int) $post_id ) );
		return $user && is_email( $user->user_email ) ? (string) $user->user_email : '';
	}
}
