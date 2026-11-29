<?php
/**
 * Forms (VDX-F-050): the submission of an ARN Form.
 *
 * POST /wp-json/arnsmesu/v1/forms/submit (JSON or form fields):
 *
 *   form       "<post ID>:<element ID>" (ARNSMESU_Forms_Definition)
 *   fields     { "<field name>": "value" | ["value", …] }
 *   page_url   the address of the page (location.href); another site's address is
 *              replaced with the form's page
 *   elapsed    seconds from the moment the form was shown to the click
 *   arnsmesu_hp  the honeypot field, empty for people
 *
 * Answers (JSON):
 *
 *   200 { ok: true,  code: "sent", message, redirect }        also for spam (no hint to bots)
 *   400 { ok: false, code: "invalid", message, errors: { "<field name>": "message" } }
 *   404 { ok: false, code: "form", message }                  no such published form
 *   413 { ok: false, code: "too_large", message }             body above MAX_BODY
 *   429 { ok: false, code: "rate", message }                  rate limit, nothing stored
 *   503 { ok: false, code: "unavailable", message }           the table is not made yet, or the form
 *                                                             has fields ARN Smart Vendix stores encrypted
 *
 * A form with fields that ARN Smart Vendix stores encrypted ("Store encrypted",
 * 4.0.0; ARNSMESU_Forms_Definition::sensitive_labels()) takes no message: this
 * plugin cannot encrypt, and such a value is never stored or e-mailed in plain
 * text. process() refuses it before anything is checked, stored or sent, with
 * the answer Vendix gives to a message it cannot encrypt (503 "unavailable"),
 * and notes the form for the editors of its page (ARNSMESU_Forms_Sealed).
 *
 * The route takes no nonce: forms are on cached pages, where a printed nonce is
 * older than its life. What protects it: only a published form's own fields are
 * read and checked by their saved settings, a body limit, the honeypot, the
 * shortest fill time, a rate limit per hash of the sender's address and a
 * duplicate window (both read from the entries table, never an option or a
 * transient) and the length limits of the field types.
 * Spam is stored as "spam" (kept SPAM_DAYS days) and gets the answer of a sent
 * message, without e-mail.
 *
 * A form that got a keeping time of its own in ARN Smart Vendix (its widget's
 * "retention_days", 4.0.0) gives the entry its expires_gmt while the table has
 * that column (Vendix's schema 4); without the column the setting applies.
 *
 * The shortest fill time is measured in the browser (elapsed): a time stamp
 * printed by the server would be the time the page was cached, and a fresh
 * signed one would need a request per page view. A bot that posts without
 * running the page has no timer and is spam; one that fakes it still meets the
 * other checks.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Submit {

	const REST_NAMESPACE = 'arnsmesu/v1';
	const ROUTE          = '/forms/submit';

	/** Largest request body, in bytes. */
	const MAX_BODY = 65536;

	/** Name of the honeypot field: hidden from people, filled by bots. */
	const HONEYPOT = 'arnsmesu_hp';

	/** Without the address hash the rate limit counts the messages of the form: this many times the limit. */
	const PER_FORM_FACTOR = 10;

	/** Longest page address that is kept. */
	const MAX_PAGE_URL = 2000;

	/**
	 * rest_api_init.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_submit' ),
				// Public on purpose (see the file comment); process() does the checks.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The REST callback.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_submit( WP_REST_Request $request ) {
		// The request runs in the language of the page the form is on (the form's address carries it): its messages come in that language.
		ARNSMESU_Forms::use_request_language( $request );
		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY ) {
			$result = self::answer( 'too_large', 413 );
		} else {
			$result = self::process( $request->get_params() );
		}
		$response = new WP_REST_Response( $result['body'], $result['status'] );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Checks, validates and stores a message.
	 *
	 * @param array $input Request fields (see the file comment).
	 * @return array{status:int,body:array}
	 */
	public static function process( array $input ) {
		$form = ARNSMESU_Forms_Definition::find( isset( $input['form'] ) && is_string( $input['form'] ) ? $input['form'] : '' );
		if ( ! $form ) {
			return self::answer( 'form', 404 );
		}
		// Fields ARN Smart Vendix stores encrypted: this plugin cannot encrypt them, so the form takes no message (fail closed).
		if ( ARNSMESU_Forms_Definition::sensitive_labels( $form ) ) {
			ARNSMESU_Forms_Sealed::note_refused( $form );
			return self::answer( 'unavailable', 503 );
		}
		if ( ! ARNSMESU_Forms_Schema::ready() ) {
			return self::answer( 'unavailable', 503 );
		}

		$settings = ARNSMESU_Forms::settings();
		$ip_hash  = ARNSMESU_Forms::ip_hash();
		// The count and the new entry of one sender (or, without an address, of one form) go one request at a
		// time: requests sent at the same moment would all see a count below the limit and all be stored. A
		// request waits for the lock, so a second sender at the same moment is stored after the first one.
		$lock = 'arnsmesu_forms_rate_' . substr( '' !== $ip_hash ? $ip_hash : md5( $form['key'] ), 0, 32 );
		if ( ! ARNSMESU_Admin::wait_row_lock( $lock, 30 ) ) {
			return self::answer( 'rate', 429 );
		}
		try {
			$stored = self::store( $form, $input, $ip_hash, $settings );
		} finally {
			ARNSMESU_Admin::release_row_lock( $lock );
		}
		if ( isset( $stored['answer'] ) ) {
			return $stored['answer'];
		}
		$entry = $stored['entry'];
		$spam  = $entry['spam_reason'];

		if ( '' === $spam ) {
			$notification = ARNSMESU_Forms_Notify::notify( $entry, $form );
			ARNSMESU_Forms_Entries::set_notification( $entry['id'], $notification['status'], $notification['to'] );
			do_action( ARNSMESU_Forms::ENTRY_SAVED, $entry['id'], $entry, $form );
		}
		return self::success( $form );
	}

	/**
	 * The rate limit, the checks and the new entry of a message (process(), under its lock).
	 *
	 * @param array  $form     Form.
	 * @param array  $input    Request fields.
	 * @param string $ip_hash  Address hash or empty.
	 * @param array  $settings Module settings.
	 * @return array array( 'entry' => stored entry with its id ) or array( 'answer' => refusal of process() ).
	 */
	private static function store( array $form, array $input, $ip_hash, array $settings ) {
		if ( ! self::rate_ok( $form, $ip_hash, $settings ) ) {
			return array( 'answer' => self::answer( 'rate', 429 ) );
		}

		$raw    = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : array();
		$page   = self::page_url( $input, $form );
		$result = self::validate( $form, $raw, $page );
		$spam   = self::spam_reason( $input, $settings );
		if ( '' === $spam && $result['errors'] ) {
			return array( 'answer' => self::answer( 'invalid', 400, array( 'errors' => $result['errors'] ) ) );
		}

		$content_hash = self::content_hash( $form, $result['values'] );
		if ( '' === $spam && self::is_duplicate( $form, $content_hash, $settings ) ) {
			$spam = 'duplicate';
		}

		// The form's own keeping time from ARN Smart Vendix, while the table has its column (else the setting).
		$form_days = (int) $form['settings']['retention_days'];
		if ( $form_days > 0 && ! ARNSMESU_Forms_Entries::has_expiry() ) {
			$form_days = 0;
		}
		$entry = array(
			'form_key'     => $form['key'],
			'post_id'      => $form['post_id'],
			'form_type'    => $form['template'],
			'form_name'    => $form['name'],
			'status'       => '' === $spam ? 'new' : 'spam',
			'spam_reason'  => $spam,
			'email'        => self::sender_email( $form, $result['values'] ),
			'fields'       => self::stored_fields( $form, $result['values'] ),
			'page_url'     => $page,
			'ip_hash'      => $ip_hash,
			'content_hash' => $content_hash,
			'created_gmt'  => gmdate( 'Y-m-d H:i:s' ),
			// Spam is never e-mailed; the others get the result of the notification (process(), after the lock).
			'notify_status' => '' === $spam ? '' : 'spam',
			'lang'          => ARNSMESU_Forms::entry_language( $input, $form['post_id'] ),
			'expires_gmt'   => $form_days > 0 ? gmdate( 'Y-m-d H:i:s', time() + $form_days * DAY_IN_SECONDS ) : '',
		);
		$entry['id'] = ARNSMESU_Forms_Entries::insert( $entry );
		if ( ! $entry['id'] ) {
			return array( 'answer' => self::answer( 'error', 500 ) );
		}
		ARNSMESU_Forms_Entries::plan_cleanup( 'spam' === $entry['status'], $form_days );
		return array( 'entry' => $entry );
	}

	/* Checks ----------------------------------------------------------------- */

	/**
	 * Fewer messages than the limit in the last RATE_WINDOW seconds: from the
	 * sender's address hash, or, without one, to the form (PER_FORM_FACTOR times
	 * the limit). Spam counts too.
	 *
	 * @param array  $form     Form.
	 * @param string $ip_hash  Address hash or empty.
	 * @param array  $settings Module settings.
	 * @return bool
	 */
	private static function rate_ok( array $form, $ip_hash, array $settings ) {
		global $wpdb;
		$limit = max( 1, (int) $settings['rate_limit'] );
		$since = gmdate( 'Y-m-d H:i:s', time() - ARNSMESU_Forms::RATE_WINDOW );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The rate limit reads the own table on a submission (indexes ip_created, form_created).
		if ( '' !== $ip_hash ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ip_hash = %s AND created_gmt >= %s', ARNSMESU_Forms_Schema::entries_table(), $ip_hash, $since ) );
			return $count < $limit;
		}
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_key = %s AND created_gmt >= %s', ARNSMESU_Forms_Schema::entries_table(), $form['key'], $since ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $count < $limit * self::PER_FORM_FACTOR;
	}

	/**
	 * Why a message is spam before its content is looked at: the honeypot is
	 * filled, or it was sent faster than the shortest time (or without the timer).
	 *
	 * @param array $input    Request fields.
	 * @param array $settings Module settings.
	 * @return string '' | 'honeypot' | 'too-fast'
	 */
	private static function spam_reason( array $input, array $settings ) {
		$trap = isset( $input[ self::HONEYPOT ] ) ? $input[ self::HONEYPOT ] : '';
		if ( is_array( $trap ) || '' !== trim( (string) $trap ) ) {
			return 'honeypot';
		}
		$shortest = (int) $settings['min_seconds'];
		if ( $shortest > 0 ) {
			$elapsed = isset( $input['elapsed'] ) && is_numeric( $input['elapsed'] ) ? (float) $input['elapsed'] : -1;
			if ( $elapsed < $shortest ) {
				return 'too-fast';
			}
		}
		return '';
	}

	/**
	 * Whether the form took the same values within the duplicate window.
	 *
	 * @param array  $form         Form.
	 * @param string $content_hash content_hash().
	 * @param array  $settings     Module settings.
	 * @return bool
	 */
	private static function is_duplicate( array $form, $content_hash, array $settings ) {
		global $wpdb;
		$window = (int) $settings['duplicate_window'];
		if ( $window <= 0 ) {
			return false;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - $window );
		$found = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE content_hash = %s AND form_key = %s AND created_gmt >= %s LIMIT 1', ARNSMESU_Forms_Schema::entries_table(), $content_hash, $form['key'], $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The duplicate window reads the own table on a submission (index content_created).
		return null !== $found;
	}

	/**
	 * Hash of the form and its values; letter case and runs of spaces do not count.
	 *
	 * @param array $form   Form.
	 * @param array $values Values by field name.
	 * @return string
	 */
	private static function content_hash( array $form, array $values ) {
		$normal = array();
		foreach ( $values as $name => $value ) {
			$text            = is_array( $value ) ? implode( "\n", $value ) : (string) $value;
			$normal[ $name ] = trim( (string) preg_replace( '/\s+/u', ' ', mb_strtolower( $text ) ) );
		}
		ksort( $normal );
		return hash( 'sha256', $form['key'] . "\n" . wp_json_encode( $normal ) );
	}

	/* Validation ------------------------------------------------------------- */

	/**
	 * Each field's clean value and, for a wrong one, its message. Hidden values
	 * come from the server (the widget, the post, the page address); a section
	 * has none.
	 *
	 * @param array  $form Form.
	 * @param array  $raw  Sent values by field name.
	 * @param string $page Page address (page_url()).
	 * @return array{values:array,errors:array<string,string>}
	 */
	private static function validate( array $form, array $raw, $page ) {
		$values = array();
		$errors = array();
		foreach ( $form['fields'] as $field ) {
			$name = $field['name'];
			if ( in_array( $field['type'], ARNSMESU_Forms_Definition::DISPLAY_TYPES, true ) ) {
				continue;
			}
			if ( 'hidden' === $field['type'] ) {
				$values[ $name ] = self::hidden_value( $field, $raw, $form, $page );
				continue;
			}
			$checked         = self::check_field( $field, array_key_exists( $name, $raw ) ? $raw[ $name ] : '' );
			$values[ $name ] = $checked['value'];
			if ( '' !== $checked['error'] ) {
				$errors[ $name ] = $checked['error'];
			}
		}
		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * The clean value of one field and its message ('' when it is right).
	 *
	 * @param array $field Field (ARNSMESU_Forms_Definition).
	 * @param mixed $value Sent value.
	 * @return array{value:string|string[],error:string}
	 */
	private static function check_field( array $field, $value ) {
		$type = $field['type'];
		if ( 'checkbox' === $type && $field['options'] ) {
			return self::check_choices( $field, $value );
		}
		$text = is_scalar( $value ) ? (string) $value : '';
		$text = ARNSMESU_Admin::clean_text( $text, 'textarea' === $type );

		// A single check box and the consent box send "1".
		if ( 'checkbox' === $type || 'acceptance' === $type ) {
			if ( in_array( strtolower( $text ), array( '1', 'on', 'yes', 'true' ), true ) ) {
				return self::checked( '1' );
			}
			return self::checked( '', $field['required'] ? self::field_message( 'acceptance' === $type ? 'acceptance' : 'required' ) : '' );
		}

		if ( '' === $text ) {
			return self::checked( '', $field['required'] ? self::field_message( 'required' ) : '' );
		}
		if ( mb_strlen( $text ) > $field['max_length'] ) {
			/* translators: %d: Number of characters. */
			return self::checked( mb_substr( $text, 0, $field['max_length'] ), sprintf( __( 'Use at most %d characters.', 'arn-smart-site-utilities-for-elementor' ), $field['max_length'] ) );
		}

		switch ( $type ) {
			case 'email':
				$email = sanitize_email( $text );
				return is_email( $email ) && $email === $text ? self::checked( $email ) : self::checked( $text, self::field_message( 'email' ) );
			case 'tel':
				$valid = preg_match( '/^[0-9+()\-.\s\/]+$/', $text ) && preg_match_all( '/[0-9]/', $text ) >= 3;
				return self::checked( $text, $valid ? '' : self::field_message( 'tel' ) );
			case 'number':
				return self::check_number( $field, $text );
			case 'select':
			case 'radio':
				$valid = in_array( $text, wp_list_pluck( $field['options'], 'value' ), true );
				return self::checked( $text, $valid ? '' : self::field_message( 'choice' ) );
			case 'date':
				$valid = preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $text, $parts ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
				return self::checked( $text, $valid ? '' : self::field_message( 'date' ) );
			case 'url':
				$address = self::web_address( $text );
				return '' !== $address ? self::checked( $address ) : self::checked( $text, self::field_message( 'url' ) );
			case 'time':
				return self::check_time( $field, $text );
		}
		return self::checked( $text );
	}

	/**
	 * A sent web address as it is stored: http or https (written in lower case),
	 * a host, no spaces, and nothing that esc_url_raw() would take out or change;
	 * '' when the text is not one.
	 *
	 * @param string $text Sent text.
	 * @return string
	 */
	private static function web_address( $text ) {
		if ( 1 !== preg_match( '#^(https?)(://[^\s/?\#]+[^\s]*)$#iD', $text, $parts ) ) {
			return '';
		}
		$address = strtolower( $parts[1] ) . $parts[2];
		$host    = wp_parse_url( $address, PHP_URL_HOST );
		return is_string( $host ) && '' !== $host && esc_url_raw( $address, array( 'http', 'https' ) ) === $address ? $address : '';
	}

	/**
	 * A time of day inside the field's earliest and latest time and on its
	 * steps, counted from the earliest time (or midnight), as the browser
	 * checks them. A range whose start is after its end passes midnight.
	 *
	 * @param array  $field Field.
	 * @param string $text  Sent text.
	 * @return array{value:string,error:string}
	 */
	private static function check_time( array $field, $text ) {
		$minutes = ARNSMESU_Forms_Definition::time_minutes( $text );
		if ( null === $minutes ) {
			return self::checked( $text, self::field_message( 'time' ) );
		}
		$value = ARNSMESU_Forms_Definition::time_text( $minutes );
		$first = ARNSMESU_Forms_Definition::time_minutes( $field['time_min'] );
		$last  = ARNSMESU_Forms_Definition::time_minutes( $field['time_max'] );
		if ( null !== $first && null !== $last && $first > $last ) {
			$outside = $minutes < $first && $minutes > $last;
		} else {
			$outside = ( null !== $first && $minutes < $first ) || ( null !== $last && $minutes > $last );
		}
		if ( $outside ) {
			if ( null !== $first && null !== $last ) {
				/* translators: 1: The earliest time, 2: The latest time (both "HH:MM"). */
				return self::checked( $value, sprintf( __( 'Choose a time from %1$s to %2$s.', 'arn-smart-site-utilities-for-elementor' ), $field['time_min'], $field['time_max'] ) );
			}
			if ( null !== $first ) {
				/* translators: %s: The earliest time ("HH:MM"). */
				return self::checked( $value, sprintf( __( 'Choose a time of %s or later.', 'arn-smart-site-utilities-for-elementor' ), $field['time_min'] ) );
			}
			/* translators: %s: The latest time ("HH:MM"). */
			return self::checked( $value, sprintf( __( 'Choose a time of %s or earlier.', 'arn-smart-site-utilities-for-elementor' ), $field['time_max'] ) );
		}
		$step = (int) $field['time_step'];
		if ( $step > 1 && 0 !== ( $minutes - ( null !== $first ? $first : 0 ) ) % $step ) {
			/* translators: %d: Minutes between the times that may be chosen. */
			return self::checked( $value, sprintf( _n( 'Choose a time in steps of %d minute.', 'Choose a time in steps of %d minutes.', $step, 'arn-smart-site-utilities-for-elementor' ), $step ) );
		}
		return self::checked( $value );
	}

	/**
	 * A check box group: the chosen options, in the order of the options.
	 *
	 * @param array $field Field.
	 * @param mixed $value Sent value: a list, or one value.
	 * @return array{value:string[],error:string}
	 */
	private static function check_choices( array $field, $value ) {
		$sent    = is_array( $value ) ? array_values( $value ) : array( $value );
		$chosen  = array();
		$allowed = wp_list_pluck( $field['options'], 'value' );
		foreach ( $sent as $item ) {
			$item = is_scalar( $item ) ? sanitize_text_field( (string) $item ) : '';
			if ( '' !== $item ) {
				$chosen[ $item ] = true;
			}
		}
		$known = array_values( array_intersect( $allowed, array_keys( $chosen ) ) );
		if ( count( $known ) !== count( $chosen ) ) {
			return self::checked( $known, self::field_message( 'choice' ) );
		}
		if ( ! $known && $field['required'] ) {
			return self::checked( array(), self::field_message( 'required' ) );
		}
		return self::checked( $known );
	}

	/**
	 * A number inside the field's range.
	 *
	 * @param array  $field Field.
	 * @param string $text  Sent text.
	 * @return array{value:string,error:string}
	 */
	private static function check_number( array $field, $text ) {
		if ( ! is_numeric( $text ) ) {
			return self::checked( $text, self::field_message( 'number' ) );
		}
		$number = (float) $text;
		if ( null !== $field['min'] && $number < $field['min'] ) {
			/* translators: %s: The smallest number. */
			return self::checked( $text, sprintf( __( 'Enter a number of at least %s.', 'arn-smart-site-utilities-for-elementor' ), self::plain_number( $field['min'] ) ) );
		}
		if ( null !== $field['max'] && $number > $field['max'] ) {
			/* translators: %s: The largest number. */
			return self::checked( $text, sprintf( __( 'Enter a number of at most %s.', 'arn-smart-site-utilities-for-elementor' ), self::plain_number( $field['max'] ) ) );
		}
		return self::checked( $text );
	}

	/**
	 * @param string|string[] $value Clean value.
	 * @param string          $error Message or ''.
	 * @return array{value:string|string[],error:string}
	 */
	private static function checked( $value, $error = '' ) {
		return array(
			'value' => $value,
			'error' => $error,
		);
	}

	/**
	 * "2" for 2.0, "2.5" for 2.5.
	 *
	 * @param float $number Number.
	 * @return string
	 */
	private static function plain_number( $number ) {
		return floor( $number ) === $number ? (string) (int) $number : (string) $number;
	}

	/**
	 * The value of a hidden field, from the server whatever the browser sent,
	 * except the referrer (the browser's own).
	 *
	 * @param array  $field Field.
	 * @param array  $raw   Sent values.
	 * @param array  $form  Form.
	 * @param string $page  Page address.
	 * @return string
	 */
	private static function hidden_value( array $field, array $raw, array $form, $page ) {
		$limit = $field['max_length'];
		switch ( $field['source'] ) {
			case 'custom':
				return $field['default'];
			case 'page_title':
				$page_id = url_to_postid( $page );
				return mb_substr( sanitize_text_field( get_post_field( 'post_title', $page_id ? $page_id : $form['post_id'], 'raw' ) ), 0, $limit );
			case 'query':
				$args  = array();
				$query = (string) wp_parse_url( $page, PHP_URL_QUERY );
				wp_parse_str( $query, $args );
				$value = '' !== $field['default'] && isset( $args[ $field['default'] ] ) && is_scalar( $args[ $field['default'] ] ) ? (string) $args[ $field['default'] ] : '';
				return mb_substr( sanitize_text_field( $value ), 0, $limit );
			case 'referrer':
				$value = isset( $raw[ $field['name'] ] ) && is_string( $raw[ $field['name'] ] ) ? esc_url_raw( $raw[ $field['name'] ], array( 'http', 'https' ) ) : '';
				return strlen( $value ) <= $limit ? $value : '';
		}
		return strlen( $page ) <= $limit ? $page : '';
	}

	/**
	 * The page the form was sent from: the sent address when it is on this site,
	 * else the form's post.
	 *
	 * @param array $input Request fields.
	 * @param array $form  Form.
	 * @return string
	 */
	private static function page_url( array $input, array $form ) {
		$url  = isset( $input['page_url'] ) && is_string( $input['page_url'] ) ? esc_url_raw( trim( $input['page_url'] ), array( 'http', 'https' ) ) : '';
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $url || strlen( $url ) > self::MAX_PAGE_URL || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host ) {
			$url = (string) get_permalink( $form['post_id'] );
		}
		return $url;
	}

	/* Entry ------------------------------------------------------------------ */

	/**
	 * The sender's address in lower case: the field the widget names for
	 * Reply-To, else the first e-mail field with a valid value.
	 *
	 * @param array $form   Form.
	 * @param array $values Values by field name.
	 * @return string
	 */
	private static function sender_email( array $form, array $values ) {
		$names = array();
		foreach ( $form['fields'] as $field ) {
			if ( 'email' === $field['type'] ) {
				$names[] = $field['name'];
			}
		}
		$chosen = $form['settings']['email_reply_to'];
		if ( in_array( $chosen, $names, true ) ) {
			array_unshift( $names, $chosen );
		}
		foreach ( $names as $name ) {
			$value = isset( $values[ $name ] ) && is_string( $values[ $name ] ) ? $values[ $name ] : '';
			if ( '' !== $value && is_email( $value ) ) {
				return strtolower( $value );
			}
		}
		return '';
	}

	/**
	 * The fields as stored: name, label, type and value, in the order of the form;
	 * a section is not stored.
	 *
	 * @param array $form   Form.
	 * @param array $values Values by field name.
	 * @return array[]
	 */
	private static function stored_fields( array $form, array $values ) {
		$fields = array();
		foreach ( $form['fields'] as $field ) {
			if ( in_array( $field['type'], ARNSMESU_Forms_Definition::DISPLAY_TYPES, true ) ) {
				continue;
			}
			$fields[] = array(
				'name'  => $field['name'],
				'label' => $field['label'],
				'type'  => $field['type'],
				'value' => isset( $values[ $field['name'] ] ) ? $values[ $field['name'] ] : '',
			);
		}
		return $fields;
	}

	/* Answers ---------------------------------------------------------------- */

	/**
	 * The answer of a sent message (also of spam).
	 *
	 * @param array $form Form.
	 * @return array{status:int,body:array}
	 */
	private static function success( array $form ) {
		$heading = $form['settings']['success_heading'];
		$message = $form['settings']['success_message'];
		return array(
			'status' => 200,
			'body'   => array(
				'ok'       => true,
				'code'     => 'sent',
				'heading'  => '' !== $heading ? $heading : __( 'Thank you, your message has been sent.', 'arn-smart-site-utilities-for-elementor' ),
				'message'  => '' !== $message ? $message : __( 'We will get back to you as soon as we can.', 'arn-smart-site-utilities-for-elementor' ),
				'redirect' => $form['settings']['redirect_url'],
			),
		);
	}

	/**
	 * An answer without a stored message.
	 *
	 * @param string $code   Code.
	 * @param int    $status HTTP status.
	 * @param array  $extra  More body fields (errors).
	 * @return array{status:int,body:array}
	 */
	private static function answer( $code, $status, array $extra = array() ) {
		$messages = array(
			'form'        => __( 'This form is no longer available. Please reload the page.', 'arn-smart-site-utilities-for-elementor' ),
			'unavailable' => __( 'The form cannot take messages at the moment. Please try again later.', 'arn-smart-site-utilities-for-elementor' ),
			'rate'        => __( 'Too many messages in a short time. Please try again in a few minutes.', 'arn-smart-site-utilities-for-elementor' ),
			'invalid'     => __( 'Please check the marked fields.', 'arn-smart-site-utilities-for-elementor' ),
			'too_large'   => __( 'Your message is too long.', 'arn-smart-site-utilities-for-elementor' ),
			'error'       => __( 'Your message could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
		);
		return array(
			'status' => $status,
			'body'   => array_merge(
				array(
					'ok'      => false,
					'code'    => $code,
					'message' => $messages[ $code ],
				),
				$extra
			),
		);
	}

	/**
	 * The message of a wrong field.
	 *
	 * @param string $code required | acceptance | email | tel | number | choice | date | url | time.
	 * @return string
	 */
	private static function field_message( $code ) {
		$messages = array(
			'required'   => __( 'This field is required.', 'arn-smart-site-utilities-for-elementor' ),
			'acceptance' => __( 'Please tick this box to continue.', 'arn-smart-site-utilities-for-elementor' ),
			'email'      => __( 'Enter a valid email address.', 'arn-smart-site-utilities-for-elementor' ),
			'tel'        => __( 'Enter a valid phone number.', 'arn-smart-site-utilities-for-elementor' ),
			'number'     => __( 'Enter a number.', 'arn-smart-site-utilities-for-elementor' ),
			'choice'     => __( 'Choose one of the options.', 'arn-smart-site-utilities-for-elementor' ),
			'date'       => __( 'Enter a valid date.', 'arn-smart-site-utilities-for-elementor' ),
			'url'        => __( 'Enter a web address that starts with http:// or https://.', 'arn-smart-site-utilities-for-elementor' ),
			'time'       => __( 'Enter a valid time.', 'arn-smart-site-utilities-for-elementor' ),
		);
		return $messages[ $code ];
	}
}
