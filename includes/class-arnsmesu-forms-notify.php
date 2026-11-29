<?php
/**
 * Forms (VDX-F-050): the notification e-mail of a message.
 *
 * It goes to the widget's recipient (email_to), else the default recipient of
 * the Forms settings, else the Company Data e-mail address (global_site_email),
 * else the site admin's. Subject and body are
 * templates with placeholders (fill()); Reply-To is the sender's address. The
 * widget's "notify" setting can turn it off.
 *
 * It is plain text. The subject is one line without control characters, and
 * only checked e-mail addresses reach the headers, so a value cannot add a
 * header. Spam is never e-mailed (ARNSMESU_Forms_Submit).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Notify {

	/**
	 * The notification of a stored message. On a multilingual site it is written
	 * in the site's default language, for the site's owner (VDX-D-03); the
	 * request goes on in the page's language (the texts for the sender).
	 *
	 * @param array $entry Entry (with its ID).
	 * @param array $form  Form.
	 * @return array{status:string,to:string[]} off (the form sends none), sent or failed (wp_mail() refused it), and the recipient.
	 */
	public static function notify( array $entry, array $form ) {
		if ( 'no' === $form['settings']['notify'] ) {
			return array(
				'status' => 'off',
				'to'     => array(),
			);
		}
		if ( ! class_exists( 'ARNSMESU_Multilingual' ) ) {
			return self::send_notification( $entry, $form );
		}
		// The site's owner reads it in the site's default language; the request comes back to the page's language.
		return ARNSMESU_Multilingual::in_language(
			ARNSMESU_Multilingual::default_language(),
			static function () use ( $entry, $form ) {
				return self::send_notification( $entry, $form );
			}
		);
	}

	/**
	 * Writes and sends the notification of notify() in the current language.
	 *
	 * @param array $entry Entry (with its ID).
	 * @param array $form  Form.
	 * @return array{status:string,to:string[]}
	 */
	private static function send_notification( array $entry, array $form ) {
		$to = self::recipient( $form['settings']['email_to'] );
		if ( '' === $to ) {
			$to = self::site_email();
		}
		$subject = '' !== $form['settings']['email_subject'] ? $form['settings']['email_subject'] : __( 'New message from {form_name}', 'arn-smart-site-utilities-for-elementor' );
		/* translators: Default body of the form notification e-mail; keep the placeholders in braces. */
		$body = '' !== $form['settings']['email_body'] ? $form['settings']['email_body'] : __( "{all_fields}\n\n---\nSent from {page_url}", 'arn-smart-site-utilities-for-elementor' );

		$mail = array(
			'to'      => $to,
			'subject' => self::header_text( self::fill( $subject, $entry, $form ) ),
			'body'    => self::fill( $body, $entry, $form ),
			'headers' => self::headers( $entry['email'] ),
		);
		/**
		 * The notification e-mail of a form message, before it is sent.
		 *
		 * @param array $mail  to, subject, body, headers.
		 * @param array $entry Entry.
		 * @param array $form  Form.
		 */
		$mail = apply_filters( 'arnsmesu_forms_notification', $mail, $entry, $form );
		$sent = wp_mail( $mail['to'], $mail['subject'], $mail['body'], $mail['headers'] );
		return array(
			'status' => $sent ? 'sent' : 'failed',
			'to'     => is_array( $mail['to'] ) ? array_values( $mail['to'] ) : array_map( 'trim', explode( ',', (string) $mail['to'] ) ),
		);
	}

	/**
	 * The recipient of the widget: the first checked address of the field, or ''.
	 *
	 * @param string $raw Address (anything after the first one is left out).
	 * @return string
	 */
	public static function recipient( $raw ) {
		foreach ( preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY ) as $address ) {
			$address = sanitize_email( $address );
			if ( '' !== $address && is_email( $address ) ) {
				return $address;
			}
		}
		return '';
	}

	/**
	 * The default recipient: the Forms settings' address, else the Company Data
	 * e-mail address, else the site admin's.
	 *
	 * @return string
	 */
	public static function site_email() {
		$forms = ARNSMESU_Forms::settings();
		if ( '' !== $forms['recipient'] && is_email( $forms['recipient'] ) ) {
			return $forms['recipient'];
		}
		$settings = ARNSMESU_Admin::get_settings();
		$company  = isset( $settings['global_site_email'] ) ? sanitize_email( (string) $settings['global_site_email'] ) : '';
		return '' !== $company && is_email( $company ) ? $company : (string) get_option( 'admin_email' );
	}

	/**
	 * A template with its placeholders filled in one pass (a value that holds a
	 * placeholder stays as it is):
	 *
	 *   {field:<name>}  the value of a field (a check box group: the options, joined)
	 *   {all_fields}    every field with a value, "Label: value"
	 *   {form_name}, {page_url}, {site_name}, {entry_id}, {date}
	 *
	 * @param string $template Template.
	 * @param array  $entry    Entry.
	 * @param array  $form     Form.
	 * @return string
	 */
	public static function fill( $template, array $entry, array $form ) {
		$fields = array();
		foreach ( $entry['fields'] as $field ) {
			$fields[ $field['name'] ] = $field;
		}
		$date  = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $entry['created_gmt'] . ' UTC' ) );
		$fixed = array(
			'all_fields' => self::all_fields( $entry['fields'] ),
			'form_name'  => $form['name'],
			'page_url'   => $entry['page_url'],
			'site_name'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'entry_id'   => isset( $entry['id'] ) ? (string) $entry['id'] : '',
			'date'       => (string) $date,
		);
		return (string) preg_replace_callback(
			'/\{(field:[a-z0-9_]+|all_fields|form_name|page_url|site_name|entry_id|date)\}/',
			static function ( $match ) use ( $fields, $fixed ) {
				if ( 0 !== strpos( $match[1], 'field:' ) ) {
					return $fixed[ $match[1] ];
				}
				$name = substr( $match[1], 6 );
				return isset( $fields[ $name ] ) ? self::value_text( $fields[ $name ] ) : '';
			},
			(string) $template
		);
	}

	/**
	 * One line of text for a header: control characters (line breaks) become
	 * spaces, at most 200 characters.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function header_text( $text ) {
		$text = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', (string) $text );
		$text = trim( preg_replace( '/ {2,}/', ' ', (string) $text ) );
		return mb_substr( $text, 0, 200 );
	}

	/**
	 * Plain text headers, with Reply-To when the address is a checked one.
	 *
	 * @param string $reply_to Address.
	 * @return string[]
	 */
	private static function headers( $reply_to ) {
		$headers  = array( 'Content-Type: text/plain; charset=UTF-8' );
		$reply_to = sanitize_email( (string) $reply_to );
		if ( '' !== $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		return $headers;
	}

	/**
	 * "Label: value" for each field with a value; a long text starts on its own line;
	 * a check box label's inline links show as their text with the address in
	 * brackets (research item 01-30).
	 *
	 * @param array[] $fields Stored fields.
	 * @return string
	 */
	private static function all_fields( array $fields ) {
		$lines = array();
		foreach ( $fields as $field ) {
			$value = self::value_text( $field );
			if ( '' === $value ) {
				continue;
			}
			$label   = '' !== $field['label'] ? $field['label'] : $field['name'];
			$label   = self::line_label( ARNSMESU_Forms_Definition::is_single_check( $field ) ? ARNSMESU_Forms_Definition::check_label_text( $label ) : $label );
			$lines[] = 'textarea' === $field['type'] ? $label . "\n" . $value : $label . ' ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * A field label as the start of an e-mail line, "Name:". A label that ends with
	 * a full stop or a colon (a consent sentence) gets one colon in their place; one
	 * that ends with a question or exclamation mark is kept as it is.
	 *
	 * @param string $label Field label.
	 * @return string
	 */
	private static function line_label( $label ) {
		$label = rtrim( (string) $label );
		if ( in_array( mb_substr( $label, -1 ), array( '?', '!', '؟' ), true ) ) {
			return $label;
		}
		return rtrim( $label, " \t.:" ) . ':';
	}

	/**
	 * The text of a stored value: options joined, a ticked box as "Yes"; an
	 * encrypted value (4.0.0, ARNSMESU_Forms_Sealed) as the placeholder, never
	 * the value itself.
	 *
	 * @param array $field Stored field.
	 * @return string
	 */
	private static function value_text( array $field ) {
		if ( ARNSMESU_Forms_Sealed::is_sealed( $field ) ) {
			return ARNSMESU_Forms_Sealed::placeholder();
		}
		if ( is_array( $field['value'] ) ) {
			return implode( ', ', $field['value'] );
		}
		if ( in_array( $field['type'], array( 'acceptance', 'checkbox' ), true ) ) {
			return '1' === $field['value'] ? __( 'Yes', 'arn-smart-site-utilities-for-elementor' ) : '';
		}
		return (string) $field['value'];
	}
}
