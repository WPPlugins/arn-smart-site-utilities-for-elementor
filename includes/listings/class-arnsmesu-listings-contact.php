<?php
/**
 * Listings (VDX-F-072 b, package LF3): writing to a listing's owner — the contact form under
 * a listing's details (a "Contact" button in the actions area that opens it in place), the
 * shortcode [arnsmesu_listing_contact id=""] and its "Listing Contact" widget.
 *
 * The form (name, e-mail, optional phone, message, consent, honeypot, signed timer, nonce)
 * goes to REST POST arnsmesu/v1/listings/contact (listings-submit.js); without the script to
 * admin-post.php?action=arnsmesu_listing_contact, which answers on the page. Both run
 * process(): a published listing of a type whose profile "contact" is "owner" or "site", the
 * checks, RATE_HOUR messages per address hash and hour, then one plain-text e-mail to the
 * owner (the visitor's address of a visitor's listing) — or to the site's address for
 * "site" — with Reply-To set to the sender. The sender never sees the owner's address and
 * the site keeps no copy of the message.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Contact {

	/** Shortcode. */
	const SHORTCODE = 'arnsmesu_listing_contact';

	/** REST route under ARNSMESU_Listings::rest_namespace(). */
	const ROUTE = '/listings/contact';

	/** admin-post action of the form without the script, and its nonce action. */
	const ACTION = 'arnsmesu_listing_contact';

	/**
	 * Form field of the nonce. Not _wpnonce: the REST API reads a _wpnonce of the request as
	 * its own cookie nonce and refuses the request when it is not one.
	 */
	const NONCE = 'arnsmesu_lst_nonce';

	/** Messages per address and hour. */
	const RATE_HOUR = 5;

	/** Longest name. */
	const NAME_MAX = 100;

	/** Shortest message. */
	const MESSAGE_MIN = 10;

	/** Longest message. */
	const MESSAGE_MAX = 3000;

	/**
	 * Every request: the shortcode; the rest while the module runs.
	 *
	 * @return void
	 */
	public static function boot() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'arnsmesu/listings/boot', array( __CLASS__, 'start' ) );
	}

	/**
	 * arnsmesu/listings/boot.
	 *
	 * @return void
	 */
	public static function start() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'arnsmesu/listings/details_actions', array( __CLASS__, 'details_button' ), 10 );
	}

	/**
	 * rest_api_init.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			ARNSMESU_Listings::rest_namespace(),
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_send' ),
				// Anyone may write to an owner; process() checks the nonce, timer, honeypot and rate.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Who gets the messages of a listing's form: "owner" or "site"; '' when the listing takes
	 * none (not published, not a listing, or "none").
	 *
	 * @param WP_Post $post Listing.
	 * @return string
	 */
	public static function mode( WP_Post $post ) {
		if ( 'publish' !== $post->post_status || post_password_required( $post ) ) {
			return '';
		}
		$profile = ARNSMESU_Listings::profile( $post->post_type );
		if ( null === $profile || ! in_array( $profile['contact'], array( 'owner', 'site' ), true ) ) {
			return '';
		}
		return $profile['contact'];
	}

	/* The form ---------------------------------------------------------------------------- */

	/**
	 * [arnsmesu_listing_contact id=""].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		return self::render( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * The open contact form of a listing: id="" or the listing being shown.
	 *
	 * @param array $atts id.
	 * @return string
	 */
	public static function render( array $atts ) {
		if ( ! ARNSMESU_Listings::enabled() || array() === ARNSMESU_Listings::types() ) {
			return '';
		}
		$id   = isset( $atts['id'] ) && is_scalar( $atts['id'] ) ? absint( $atts['id'] ) : 0;
		$post = $id > 0 ? get_post( $id ) : get_queried_object();
		if ( ! $post instanceof WP_Post || ! ARNSMESU_Listings::is_listing( $post ) || '' === self::mode( $post ) ) {
			return '';
		}
		return self::form_html( $post, false );
	}

	/**
	 * arnsmesu/listings/details_actions: the "Contact" button with the form it opens (not for
	 * the listing's own owner).
	 *
	 * @param WP_Post $post Listing.
	 * @return void
	 */
	public static function details_button( $post ) {
		if ( ! $post instanceof WP_Post || '' === self::mode( $post ) || ARNSMESU_Listings_Submit::is_owner_view( $post ) ) {
			return;
		}
		echo self::form_html( $post, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its output.
	}

	/**
	 * The contact form (templates/listings/contact.php).
	 *
	 * @param WP_Post $post      Listing.
	 * @param bool    $collapsed Behind a button that opens it (the details' actions area).
	 * @return string
	 */
	public static function form_html( WP_Post $post, $collapsed ) {
		ARNSMESU_Listings_Submit::enqueue();
		$state = ARNSMESU_Listings_Submit::take_state();
		if ( null !== $state && ( 'contact' !== $state['form'] || (int) $state['listing'] !== $post->ID ) ) {
			$state = null;
		}
		$code   = null !== $state ? (string) $state['code'] : self::request_code();
		$values = null !== $state ? (array) $state['values'] : array();
		$errors = null !== $state ? (array) $state['errors'] : array();
		$site   = 'site' === self::mode( $post );
		$id     = ARNSMESU_Listings_Render::uid( 'arnsmesu-lst-contact' );
		$fields = array();
		foreach ( self::fields() as $name => $field ) {
			$fields[ $name ] = array_merge(
				$field,
				array(
					'id'    => $id . '-' . $name,
					'name'  => 'arnsmesu_lst_' . $name,
					'value' => isset( $values[ $name ] ) && is_string( $values[ $name ] ) ? $values[ $name ] : '',
					'error' => isset( $errors[ $name ] ) ? (string) $errors[ $name ] : '',
				)
			);
		}
		$user = wp_get_current_user();
		if ( $user->exists() && null === $state ) {
			$fields['name']['value']  = (string) $user->display_name;
			$fields['email']['value'] = (string) $user->user_email;
		}
		$return = ARNSMESU_Listings_Submit::clean_return_url( ARNSMESU_Listings_Frontend::current_url() );
		return ARNSMESU_Listings_Frontend::template(
			'contact',
			array(
				'post'      => $post,
				'id'        => $id,
				'collapsed' => $collapsed && '' === $code,
				'heading'   => $site ? __( 'Ask about this listing', 'arn-smart-site-utilities-for-elementor' ) : __( 'Contact the owner', 'arn-smart-site-utilities-for-elementor' ),
				'intro'     => $site
					? __( 'Your message goes to the site’s team.', 'arn-smart-site-utilities-for-elementor' )
					: __( 'Your message goes to the owner of the listing by e-mail; the reply comes to your address.', 'arn-smart-site-utilities-for-elementor' ),
				'notice'    => self::notice_html( $code ),
				'fields'    => $fields,
				'consent'   => array(
					'id'      => $id . '-consent',
					'name'    => 'arnsmesu_lst_consent',
					'label'   => self::consent_label(),
					'checked' => ! empty( $values['consent'] ),
					'error'   => isset( $errors['consent'] ) ? (string) $errors['consent'] : '',
				),
				'action'    => admin_url( 'admin-post.php' ),
				'rest'      => rest_url( ARNSMESU_Listings::rest_namespace() . self::ROUTE ),
				'honeypot'  => ARNSMESU_Listings_Submit::HONEYPOT,
				'hidden'    => array(
					'action'                        => self::ACTION,
					'arnsmesu_lst_listing'          => (string) $post->ID,
					self::NONCE                     => wp_create_nonce( self::ACTION ),
					ARNSMESU_Listings_Submit::TIMER => ARNSMESU_Listings_Submit::timer_value(),
					'arnsmesu_lst_return'           => $return,
				),
			)
		);
	}

	/**
	 * The text fields of the form: name => label, type, required, autocomplete.
	 *
	 * @return array[]
	 */
	private static function fields() {
		return array(
			'name'    => array(
				'label'        => __( 'Your name', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => 'text',
				'required'     => true,
				'autocomplete' => 'name',
				'maxlength'    => self::NAME_MAX,
			),
			'email'   => array(
				'label'        => __( 'Your e-mail address', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => 'email',
				'required'     => true,
				'autocomplete' => 'email',
				'maxlength'    => 190,
			),
			'phone'   => array(
				'label'        => __( 'Your phone (optional)', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => 'tel',
				'required'     => false,
				'autocomplete' => 'tel',
				'maxlength'    => 40,
			),
			'message' => array(
				'label'        => __( 'Message', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => 'textarea',
				'required'     => true,
				'autocomplete' => 'off',
				'maxlength'    => self::MESSAGE_MAX,
			),
		);
	}

	/**
	 * The label of the consent box, with the privacy policy link when the site has one.
	 *
	 * @return string HTML (escaped parts).
	 */
	private static function consent_label() {
		$policy = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
		if ( '' === $policy ) {
			return esc_html__( 'I agree that my message and contact details are e-mailed to the recipient so they can answer me.', 'arn-smart-site-utilities-for-elementor' );
		}
		return sprintf(
			/* translators: %s: address of the privacy policy. */
			__( 'I agree that my message and contact details are e-mailed to the recipient so they can answer me (<a href="%s">privacy policy</a>).', 'arn-smart-site-utilities-for-elementor' ),
			esc_url( $policy )
		);
	}

	/**
	 * The contact notice code of this request, '' when none.
	 *
	 * @return string
	 */
	private static function request_code() {
		$code = sanitize_key( ARNSMESU_Listings_Submit::request_text( ARNSMESU_Listings_Submit::NOTICE_ARG ) );
		return 0 === strpos( $code, 'lst_contact_' ) && '' !== self::message( $code ) ? $code : '';
	}

	/**
	 * The text of a contact answer.
	 *
	 * @param string $code Answer code.
	 * @return string
	 */
	public static function message( $code ) {
		switch ( $code ) {
			case 'lst_contact_sent':
				return __( 'Thank you. Your message was sent.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_contact_invalid':
				return __( 'Please correct the marked fields.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_contact_closed':
				return __( 'Messages cannot be sent about this listing.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_contact_expired':
				return __( 'The form has expired. Please reload the page and send it again.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_contact_fast':
				return __( 'The form was sent too quickly. Please check it and send it again.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_contact_spam':
				return __( 'The message could not be sent.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_contact_rate':
				return __( 'Too many messages were sent in a short time. Please try again later.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_contact_failed':
				return __( 'The message could not be sent. Please try again later.', 'arn-smart-site-utilities-for-elementor' );
		}
		return '';
	}

	/**
	 * A contact notice box.
	 *
	 * @param string $code Answer code ('' prints nothing).
	 * @return string
	 */
	private static function notice_html( $code ) {
		$text = '' !== $code ? self::message( $code ) : '';
		if ( '' === $text ) {
			return '';
		}
		$error = 'lst_contact_sent' !== $code;
		return '<div class="arnsmesu-lst-notice arnsmesu-lst-notice--' . ( $error ? 'error' : 'success' ) . '" role="' . ( $error ? 'alert' : 'status' ) . '"><p>' . esc_html( $text ) . '</p></div>';
	}

	/* Sending ----------------------------------------------------------------------------- */

	/**
	 * REST POST arnsmesu/v1/listings/contact.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_send( WP_REST_Request $request ) {
		$params   = $request->get_params();
		$result   = self::process( is_array( $params ) ? $params : array() );
		$response = new WP_REST_Response(
			array(
				'code'    => $result['code'],
				'message' => self::message( $result['code'] ),
				'errors'  => (object) $result['errors'],
			),
			$result['status']
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * admin-post.php?action=arnsmesu_listing_contact (the form without the script).
	 *
	 * @return void
	 */
	public static function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- process() checks the nonce and cleans what it uses.
		$input  = wp_unslash( $_POST );
		$input  = is_array( $input ) ? $input : array();
		$result = self::process( $input );
		$return = ARNSMESU_Listings_Submit::return_url( $input );
		if ( 'lst_contact_invalid' === $result['code'] ) {
			$token = ARNSMESU_Listings_Submit::save_state(
				array(
					'form'    => 'contact',
					'code'    => $result['code'],
					'listing' => isset( $input['arnsmesu_lst_listing'] ) && is_scalar( $input['arnsmesu_lst_listing'] ) ? absint( $input['arnsmesu_lst_listing'] ) : 0,
					'values'  => $result['values'],
					'errors'  => $result['errors'],
				)
			);
			wp_safe_redirect( add_query_arg( ARNSMESU_Listings_Submit::STATE_ARG, $token, $return ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( ARNSMESU_Listings_Submit::NOTICE_ARG, $result['code'], $return ) );
		exit;
	}

	/**
	 * Checks and sends a message (both ways in; the tests call it directly).
	 *
	 * @param array $input arnsmesu_lst_listing, arnsmesu_lst_name, arnsmesu_lst_email,
	 *                     arnsmesu_lst_phone, arnsmesu_lst_message, arnsmesu_lst_consent,
	 *                     arnsmesu_lst_nonce (NONCE), timer, honeypot.
	 * @return array code, status (HTTP), errors (field => message), values (kept for the form).
	 */
	public static function process( array $input ) {
		$values = array(
			'name'    => trim( sanitize_text_field( ARNSMESU_Listings_Submit::input_text( $input, 'arnsmesu_lst_name' ) ) ),
			'email'   => trim( sanitize_email( ARNSMESU_Listings_Submit::input_text( $input, 'arnsmesu_lst_email' ) ) ),
			'phone'   => trim( (string) preg_replace( '/[^0-9+()\-.\s]/', '', ARNSMESU_Listings_Submit::input_text( $input, 'arnsmesu_lst_phone' ) ) ),
			'message' => trim( sanitize_textarea_field( ARNSMESU_Listings_Submit::input_text( $input, 'arnsmesu_lst_message' ) ) ),
			'consent' => '' !== ARNSMESU_Listings_Submit::input_text( $input, 'arnsmesu_lst_consent' ),
		);
		$answer = static function ( $code, $status, array $errors = array() ) use ( $values ) {
			return array(
				'code'   => $code,
				'status' => $status,
				'errors' => $errors,
				'values' => $values,
			);
		};

		$id   = isset( $input['arnsmesu_lst_listing'] ) && is_scalar( $input['arnsmesu_lst_listing'] ) ? absint( $input['arnsmesu_lst_listing'] ) : 0;
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof WP_Post || ! ARNSMESU_Listings::is_listing( $post ) || '' === self::mode( $post ) ) {
			return $answer( 'lst_contact_closed', 404 );
		}
		$nonce = isset( $input[ self::NONCE ] ) && is_string( $input[ self::NONCE ] ) ? $input[ self::NONCE ] : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			return $answer( 'lst_contact_expired', 403 );
		}
		if ( ARNSMESU_Listings_Submit::honeypot_filled( $input ) ) {
			return $answer( 'lst_contact_spam', 400 );
		}
		if ( ! ARNSMESU_Listings_Submit::timer_ok( isset( $input[ ARNSMESU_Listings_Submit::TIMER ] ) ? $input[ ARNSMESU_Listings_Submit::TIMER ] : '' ) ) {
			return $answer( 'lst_contact_fast', 400 );
		}

		$errors   = array();
		$required = __( 'This field is required.', 'arn-smart-site-utilities-for-elementor' );
		if ( '' === $values['name'] ) {
			$errors['name'] = $required;
		} elseif ( ARNSMESU_Listings_Submit::length( $values['name'] ) > self::NAME_MAX ) {
			/* translators: %d: number of characters. */
			$errors['name'] = sprintf( __( 'Use at most %d characters.', 'arn-smart-site-utilities-for-elementor' ), self::NAME_MAX );
		}
		if ( '' === $values['email'] || ! is_email( $values['email'] ) ) {
			$errors['email'] = __( 'Enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( strlen( $values['phone'] ) > 40 ) {
			$errors['phone'] = __( 'Enter a shorter phone number.', 'arn-smart-site-utilities-for-elementor' );
		}
		$length = ARNSMESU_Listings_Submit::length( $values['message'] );
		if ( '' === $values['message'] ) {
			$errors['message'] = $required;
		} elseif ( $length < self::MESSAGE_MIN || $length > self::MESSAGE_MAX ) {
			/* translators: 1: fewest characters, 2: most characters. */
			$errors['message'] = sprintf( __( 'Write between %1$d and %2$d characters.', 'arn-smart-site-utilities-for-elementor' ), self::MESSAGE_MIN, self::MESSAGE_MAX );
		}
		if ( ! $values['consent'] ) {
			$errors['consent'] = __( 'Please agree to send the message.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( array() !== $errors ) {
			return $answer( 'lst_contact_invalid', 400, $errors );
		}
		if ( ! ARNSMESU_Listings_Submit::rate_take( 'contact-ip', ARNSMESU_Listings_Submit::ip_key(), self::RATE_HOUR, HOUR_IN_SECONDS ) ) {
			return $answer( 'lst_contact_rate', 429 );
		}
		return self::send( $post, $values ) ? $answer( 'lst_contact_sent', 200 ) : $answer( 'lst_contact_failed', 500 );
	}

	/**
	 * E-mails a checked message to the listing's owner (or the site) with Reply-To set to the
	 * sender.
	 *
	 * @param WP_Post $post   Listing.
	 * @param array   $values name, email, phone, message.
	 * @return bool Whether wp_mail() accepted it.
	 */
	private static function send( WP_Post $post, array $values ) {
		$site = 'site' === self::mode( $post );
		$to   = $site ? (string) get_option( 'admin_email' ) : ARNSMESU_Listings_Mail::owner_email( $post->ID );
		if ( '' === $to || ! is_email( $to ) ) {
			return false;
		}
		$title = wp_specialchars_decode( ARNSMESU_Listings_Render::title_text( $post ), ENT_QUOTES );
		$lines = array(
			/* translators: 1: sender's name, 2: listing title. */
			sprintf( __( '%1$s wrote about the listing "%2$s":', 'arn-smart-site-utilities-for-elementor' ), $values['name'], $title ),
			'',
			$values['message'],
			'',
			/* translators: %s: sender's name. */
			sprintf( __( 'Name: %s', 'arn-smart-site-utilities-for-elementor' ), $values['name'] ),
			/* translators: %s: sender's e-mail address. */
			sprintf( __( 'E-mail: %s', 'arn-smart-site-utilities-for-elementor' ), $values['email'] ),
		);
		if ( '' !== $values['phone'] ) {
			/* translators: %s: sender's phone number. */
			$lines[] = sprintf( __( 'Phone: %s', 'arn-smart-site-utilities-for-elementor' ), $values['phone'] );
		}
		/* translators: %s: address of the listing. */
		$lines[] = sprintf( __( 'Listing: %s', 'arn-smart-site-utilities-for-elementor' ), get_permalink( $post ) );
		$lines[] = '';
		$lines[] = __( 'Answer by replying to this e-mail. The site sent this message from the contact form of the listing and keeps no copy of it.', 'arn-smart-site-utilities-for-elementor' );

		return ARNSMESU_Listings_Mail::send(
			$to,
			/* translators: %s: listing title. */
			sprintf( __( 'Message about the listing "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'contact',
			array(
				'reply_to'   => $values['email'],
				'reply_name' => $values['name'],
			)
		);
	}
}
