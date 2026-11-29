<?php
/**
 * Listings (VDX-F-072 b, package LF3): posting and editing listings on the site — the form
 * [arnsmesu_listing_submit type=""] (also the "Listing Submission" widget) and its handler
 * admin-post.php?action=arnsmesu_listing_submit.
 *
 * The form is built from the type's definition: the fields the profile's
 * "submission.fields" allows (all when the list is empty) without system fields and file
 * fields, grouped by the definition's groups (fieldset and legend; a field that mirrors the
 * state, such as re_status, sets the state as in the field editor); title and
 * description; the taxonomies of "submission.taxonomies"; photos for image and gallery
 * fields (ARNSMESU_Listings_Uploads); the coordinates of the "lat" and "lng" roles with a map
 * to pick them; a visitor's e-mail; the consent box and, with a terms page, the terms box.
 *
 * The handler checks, in this order: the type takes submissions, the nonce, the honeypot,
 * the time the form was open (MIN_SECONDS, signed timer), who may post (members, or anyone
 * when the profile allows visitors; an edit only by who may manage the listing), a
 * suspension (ARNSMESU_Listings_Reports::is_suspended() when the report package runs), the
 * rate limits (RATE_IP_HOUR per address hash and hour, RATE_USER_DAY per user and day), a
 * visitor's suspended e-mail address (ARNSMESU_Listings_Reports::is_guest_suspended(): the
 * address given, or the one of the listing being edited) and then every value. On an error the values and messages wait for the form in a short-lived
 * transient whose random name is the only thing in the address; files must be chosen again.
 *
 * The description and rich text fields keep only CONTENT_TAGS; their square brackets are
 * stored as entities, so a shortcode a sender writes is shown on the page, never run.
 *
 * Saving: a new listing is stored as a draft first, then its fields, terms and photos; only
 * when every photo was stored does it get its status — "pending" for manual approval,
 * "publish" for automatic (filter arnsmesu/listings/submit_status). A photo that cannot be
 * stored leaves the listing a draft and removes the photos stored in that request. An edit
 * stores its photos first, so such a photo changes nothing of the listing. An edit by
 * the owner of a published listing sends it back to approval when the profile asks for it
 * ("edit_moderation" with manual approval). An empty "ref" role field gets a short unique
 * reference. A visitor's listing is owned by the guest owner of the settings (else the first
 * administrator) and its manage link is e-mailed to the visitor.
 *
 * Paid listing (ARNSMESU_Listings_Payments): a type with a listing fee takes listings from
 * members only; the form names the fee, a new listing (or a draft sent again) stays a draft
 * until the fee is paid, and the handler sends its owner to the checkout.
 *
 * Hooks: action arnsmesu/listings/submitted ( $post_id, $is_new ); filter
 * arnsmesu/listings/submit_status ( $status, $post_id, $profile ) before the status is written
 * (the extension point of paid listings).
 *
 * Shared with the other owner parts: the notices (notice_html()), the timer and honeypot,
 * the rate limits (rate_take()), the kept form values (save_state(), take_state()) and the
 * stylesheet and script (STYLE, SCRIPT).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Submit {

	/** admin-post action of the form. */
	const ACTION = 'arnsmesu_listing_submit';

	/** Shortcode. */
	const SHORTCODE = 'arnsmesu_listing_submit';

	/** Style handle of the owner forms (submission, listings page, contact). */
	const STYLE = 'arnsmesu-listings-forms';

	/** Script handle of the owner forms. */
	const SCRIPT = 'arnsmesu-listings-submit';

	/** Request argument: the listing to edit. */
	const EDIT_ARG = 'arnsmesu_edit';

	/** Request argument: the notice code after a redirect. */
	const NOTICE_ARG = 'arnsmesu_lst_notice';

	/** Request argument: the name of the kept form values after a redirect. */
	const STATE_ARG = 'arnsmesu_lst_form';

	/** Form field group of the type's fields. */
	const INPUT = 'arnsmesu_lst_field';

	/** File input group of the photos. */
	const FILES = 'arnsmesu_lst_files';

	/** Checkbox group of the stored photos to take off. */
	const REMOVE = 'arnsmesu_lst_remove';

	/** Honeypot: people leave it empty. */
	const HONEYPOT = 'arnsmesu_lst_website';

	/** Signed time when the form was printed. */
	const TIMER = 'arnsmesu_lst_t';

	/** Seconds a form must be open before it is sent. */
	const MIN_SECONDS = 3;

	/** Submissions per address and hour. */
	const RATE_IP_HOUR = 10;

	/** Submissions per user and day. */
	const RATE_USER_DAY = 30;

	/** Longest title. */
	const TITLE_MAX = 200;

	/** Longest description. */
	const CONTENT_MAX = 20000;

	/** Longest one-line text field. */
	const TEXT_MAX = 500;

	/** Longest multi-line field. */
	const AREA_MAX = 5000;

	/** Tags a description may keep. */
	const CONTENT_TAGS = array(
		'p'      => array(),
		'br'     => array(),
		'strong' => array(),
		'em'     => array(),
		'ul'     => array(),
		'ol'     => array(),
		'li'     => array(),
	);

	/** Notice codes of the owner parts: code => success | error. */
	const NOTICES = array(
		'lst_submit_published'       => 'success',
		'lst_submit_pending'         => 'success',
		'lst_submit_guest_published' => 'success',
		'lst_submit_guest_pending'   => 'success',
		'lst_submit_updated'         => 'success',
		'lst_submit_updated_pending' => 'success',
		'lst_submit_saved_draft'     => 'success',
		'lst_submit_payment'         => 'success',
		'lst_submit_draft'           => 'error',
		'lst_submit_photo_failed'    => 'error',
		'lst_submit_invalid'         => 'error',
		'lst_submit_expired'         => 'error',
		'lst_submit_fast'            => 'error',
		'lst_submit_spam'            => 'error',
		'lst_submit_rate'            => 'error',
		'lst_submit_login'           => 'error',
		'lst_submit_denied'          => 'error',
		'lst_submit_suspended'       => 'error',
		'lst_submit_closed'          => 'error',
		'lst_submit_failed'          => 'error',
		'lst_submit_deleted'         => 'success',
		'lst_submit_state'           => 'success',
		'lst_submit_renewed'         => 'success',
		'lst_submit_renew_failed'    => 'error',
		'lst_submit_renew_pay'       => 'error',
		'lst_submit_link_sent'       => 'success',
		'lst_submit_link_invalid'    => 'error',
	);

	/** Refusals after which the form shows the sent values again. */
	const KEEP_VALUES = array( 'lst_submit_invalid', 'lst_submit_expired', 'lst_submit_fast', 'lst_submit_rate', 'lst_submit_photo_failed' );

	/** @var array<string,array|null> Kept form values read in this request, by name. */
	private static $states = array();

	/**
	 * Every request: the shortcode (empty while the module is off); the handler, assets and
	 * owner links while the module runs (arnsmesu/listings/boot).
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
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		if ( self::guests_allowed() ) {
			add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		}
		add_action( 'arnsmesu/listings/details_actions', array( __CLASS__, 'owner_links' ), 5 );
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_early' ), 20 );
	}

	/**
	 * Whether an active type takes listings from visitors without an account.
	 *
	 * @return bool
	 */
	public static function guests_allowed() {
		foreach ( ARNSMESU_Listings::types() as $profile ) {
			if ( ! empty( $profile['submission']['enabled'] ) && 'anyone' === $profile['submission']['who'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether visitors without an account may post a new listing of a type: its profile
	 * allows them and the type takes no listing fee (only members can pay it).
	 *
	 * @param string $type    Post type.
	 * @param array  $profile Profile.
	 * @return bool
	 */
	private static function guests_may_post( $type, array $profile ) {
		return 'anyone' === $profile['submission']['who'] && ! ARNSMESU_Listings_Payments::charges( $type );
	}

	/* The form ---------------------------------------------------------------------------- */

	/**
	 * [arnsmesu_listing_submit].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		return self::render( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * The submission form: a new listing of a type, or the listing of the request's
	 * EDIT_ARG; a visitor's manage link (MANAGE_ARG) without EDIT_ARG shows that listing.
	 *
	 * @param array $atts type.
	 * @return string
	 */
	public static function render( array $atts ) {
		if ( ! ARNSMESU_Listings::enabled() || array() === ARNSMESU_Listings::types() ) {
			return '';
		}
		$edit_id = self::request_int( self::EDIT_ARG );
		if ( 0 === $edit_id && '' !== self::request_text( ARNSMESU_Listings::MANAGE_ARG ) ) {
			return ARNSMESU_Listings_Dashboard::manage_view();
		}
		self::enqueue();
		$state = self::take_state();
		if ( null !== $state && 'submit' !== $state['form'] ) {
			// Values kept for another form of the page (the contact form).
			$state = null;
		}
		$code   = null !== $state ? (string) $state['code'] : self::notice_code();
		$notice = self::notice_html( $code );

		$post = null;
		if ( $edit_id > 0 ) {
			$post = get_post( $edit_id );
			if ( ! $post instanceof WP_Post || ! self::editable( $post ) ) {
				return self::wrap( self::notice_html( 'lst_submit_denied' ) );
			}
			$type = $post->post_type;
		} else {
			$type = self::form_type( isset( $atts['type'] ) && is_scalar( $atts['type'] ) ? sanitize_key( (string) $atts['type'] ) : '' );
			if ( '' === $type ) {
				return '';
			}
		}
		$profile = ARNSMESU_Listings::profile( $type );
		if ( null === $profile || empty( $profile['submission']['enabled'] ) ) {
			return self::wrap( self::notice_html( 'lst_submit_closed' ) );
		}

		$user_id = get_current_user_id();
		if ( null === $post && $user_id < 1 && ! self::guests_may_post( $type, $profile ) ) {
			return self::wrap( $notice . self::login_prompt() );
		}
		if ( $user_id > 0 ? self::suspended( $user_id ) : ( null !== $post && self::guest_suspended( (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_GUEST_EMAIL, true ) ) ) ) {
			return self::wrap( self::notice_html( 'lst_submit_suspended' ) );
		}
		if ( null !== $state && ( $state['type'] !== $type || (int) $state['listing'] !== ( $post ? $post->ID : 0 ) ) ) {
			// Values kept for another listing's form.
			$state = null;
		}
		return ARNSMESU_Listings_Frontend::template( 'submit', self::form_data( $type, $profile, $post, $state, $notice ) );
	}

	/**
	 * The type of a new listing: the attribute when that type takes submissions, else the
	 * first active type that does.
	 *
	 * @param string $requested Attribute value.
	 * @return string '' when no type takes submissions.
	 */
	private static function form_type( $requested ) {
		$types = ARNSMESU_Listings::types();
		if ( isset( $types[ $requested ] ) && ! empty( $types[ $requested ]['submission']['enabled'] ) ) {
			return $requested;
		}
		foreach ( $types as $post_type => $profile ) {
			if ( ! empty( $profile['submission']['enabled'] ) ) {
				return $post_type;
			}
		}
		return '';
	}

	/**
	 * Whether the current visitor may edit a listing in the form: one who may manage it, while
	 * it is not in the trash and was not taken down.
	 *
	 * @param WP_Post $post Listing.
	 * @return bool
	 */
	private static function editable( WP_Post $post ) {
		if ( in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit', ARNSMESU_Listings_Status::STATUS_REMOVED ), true ) ) {
			return false;
		}
		return ARNSMESU_Listings::can_manage( $post );
	}

	/**
	 * The fields of a type that its form offers (see the file comment).
	 *
	 * @param string $post_type Post type.
	 * @param array  $profile   Profile.
	 * @return array<string,array> Field key => definition.
	 */
	public static function form_fields( $post_type, array $profile ) {
		$definition = ARNSMESU_Listings::definition( $post_type );
		if ( null === $definition ) {
			return array();
		}
		$allowed = isset( $profile['submission']['fields'] ) && is_array( $profile['submission']['fields'] ) ? $profile['submission']['fields'] : array();
		$fields  = array();
		foreach ( $definition['fields'] as $key => $field ) {
			if ( array() !== $allowed && ! in_array( $key, $allowed, true ) ) {
				continue;
			}
			if ( ! empty( $field['system'] ) || 'file' === $field['type'] ) {
				continue;
			}
			$fields[ $key ] = $field;
		}
		return $fields;
	}

	/**
	 * The taxonomies a type's form offers.
	 *
	 * @param string $post_type Post type.
	 * @param array  $profile   Profile.
	 * @return WP_Taxonomy[] By name.
	 */
	private static function form_taxonomies( $post_type, array $profile ) {
		$taxonomies = array();
		foreach ( (array) $profile['submission']['taxonomies'] as $name ) {
			$taxonomy = get_taxonomy( (string) $name );
			if ( $taxonomy && in_array( $post_type, (array) $taxonomy->object_type, true ) ) {
				$taxonomies[ $taxonomy->name ] = $taxonomy;
			}
		}
		return $taxonomies;
	}

	/**
	 * Whether the form shows the location block: the type has both coordinate roles and the
	 * form offers both fields.
	 *
	 * @param array $profile Profile.
	 * @param array $fields  form_fields().
	 * @return bool
	 */
	private static function has_location( array $profile, array $fields ) {
		$lat = $profile['roles']['lat'];
		$lng = $profile['roles']['lng'];
		return '' !== $lat && '' !== $lng && isset( $fields[ $lat ], $fields[ $lng ] );
	}

	/**
	 * Decimals a type's coordinates keep: two (about a kilometre) when the profile cannot hide
	 * the address, so the map never shows a visitor's exact place; six otherwise.
	 *
	 * @param array $profile Profile.
	 * @return int
	 */
	public static function coordinate_decimals( array $profile ) {
		return '' === $profile['roles']['show_address'] ? 2 : 6;
	}

	/**
	 * Data of templates/listings/submit.php.
	 *
	 * @param string       $type    Post type.
	 * @param array        $profile Profile.
	 * @param WP_Post|null $post    Listing being edited.
	 * @param array|null   $state   Kept values of a refused submission.
	 * @param string       $notice  Escaped notice HTML.
	 * @return array
	 */
	private static function form_data( $type, array $profile, $post, $state, $notice ) {
		$definition = ARNSMESU_Listings::definition( $type );
		$fields     = self::form_fields( $type, $profile );
		$values     = null !== $state ? $state['values'] : self::post_values( $post, $fields, $type, $profile );
		$errors     = null !== $state ? (array) $state['errors'] : array();
		$location   = self::has_location( $profile, $fields );
		$gallery    = $profile['roles']['gallery'];
		$chooser    = self::chooser( $post );
		$controls   = array();
		$groups     = array();

		// About: title, description, taxonomies.
		$about   = array();
		$about[] = self::control(
			'title',
			array(
				'kind'     => 'text',
				'name'     => 'arnsmesu_lst_title',
				'label'    => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'required' => true,
				'value'    => isset( $values['title'] ) ? (string) $values['title'] : '',
				'attrs'    => array(
					'maxlength' => self::TITLE_MAX,
				),
			),
			$errors
		);
		if ( post_type_supports( $type, 'editor' ) ) {
			$about[] = self::control(
				'content',
				array(
					'kind'  => 'textarea',
					'name'  => 'arnsmesu_lst_content',
					'label' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
					'help'  => __( 'Plain text; paragraphs are kept.', 'arn-smart-site-utilities-for-elementor' ),
					'value' => isset( $values['content'] ) ? (string) $values['content'] : '',
					'attrs' => array(
						'rows' => 8,
					),
				),
				$errors
			);
		}
		foreach ( self::form_taxonomies( $type, $profile ) as $taxonomy ) {
			$about[] = self::taxonomy_control( $taxonomy, isset( $values['tax'][ $taxonomy->name ] ) ? (array) $values['tax'][ $taxonomy->name ] : array(), $errors );
		}
		$groups[] = array(
			'legend'   => __( 'About the listing', 'arn-smart-site-utilities-for-elementor' ),
			'note'     => '',
			'controls' => $about,
		);

		// The type's groups.
		$grouped = array();
		foreach ( $fields as $key => $field ) {
			if ( $location && in_array( $key, array( $profile['roles']['lat'], $profile['roles']['lng'] ), true ) ) {
				continue;
			}
			if ( $key === $gallery ) {
				continue;
			}
			$group               = isset( $field['group'] ) ? (string) $field['group'] : '';
			$grouped[ $group ][] = self::field_control( $type, $key, $field, $values, $errors, $post, $chooser, $profile );
		}
		foreach ( $grouped as $group => $group_controls ) {
			$group_controls = array_values( array_filter( $group_controls ) );
			if ( array() === $group_controls ) {
				continue;
			}
			$about_group = isset( $definition['groups'][ $group ] ) ? $definition['groups'][ $group ] : array();
			$groups[]    = array(
				'legend'   => isset( $about_group['title'] ) ? (string) $about_group['title'] : __( 'Details', 'arn-smart-site-utilities-for-elementor' ),
				'note'     => self::group_note( $about_group ),
				'controls' => $group_controls,
			);
		}

		// Photos of the gallery role.
		$photos = null;
		if ( '' !== $gallery && isset( $fields[ $gallery ] ) ) {
			$photos = self::field_control( $type, $gallery, $fields[ $gallery ], $values, $errors, $post, $chooser, $profile );
		}

		// Location.
		$coordinates = null;
		if ( $location ) {
			$decimals    = self::coordinate_decimals( $profile );
			$lat         = self::field_control( $type, $profile['roles']['lat'], $fields[ $profile['roles']['lat'] ], $values, $errors, $post, $chooser, $profile );
			$lng         = self::field_control( $type, $profile['roles']['lng'], $fields[ $profile['roles']['lng'] ], $values, $errors, $post, $chooser, $profile );
			$map         = '';
			if ( ! empty( $profile['map'] ) ) {
				$map = ARNSMESU_Listings_Map::render( array(), __( 'Map to pick the location', 'arn-smart-site-utilities-for-elementor' ), $lat['id'] . ',' . $lng['id'] . ',' . $decimals );
			}
			$coordinates = array(
				'lat'  => $lat,
				'lng'  => $lng,
				'map'  => $map,
				'help' => 2 === $decimals
					? __( 'Choose a point on the map or type the coordinates. They are rounded to about a kilometre, so the map never shows your exact place.', 'arn-smart-site-utilities-for-elementor' )
					: __( 'Choose a point on the map or type the coordinates.', 'arn-smart-site-utilities-for-elementor' ),
			);
		}

		// Contact, consent and terms.
		$closing = array();
		$guest   = null === $post && get_current_user_id() < 1;
		if ( $guest ) {
			$closing[] = self::control(
				'email',
				array(
					'kind'     => 'email',
					'name'     => 'arnsmesu_lst_email',
					'label'    => __( 'Your e-mail address', 'arn-smart-site-utilities-for-elementor' ),
					'help'     => __( 'We send the link to manage your listing here. It is not shown on the listing.', 'arn-smart-site-utilities-for-elementor' ),
					'required' => true,
					'value'    => isset( $values['email'] ) ? (string) $values['email'] : '',
					'attrs'    => array(
						'autocomplete' => 'email',
					),
				),
				$errors
			);
		}
		$closing[] = self::control(
			'consent',
			array(
				'kind'     => 'consent',
				'name'     => 'arnsmesu_lst_consent',
				'label'    => self::consent_label(),
				'required' => true,
				'value'    => ! empty( $values['consent'] ) ? '1' : '',
			),
			$errors
		);
		$terms_url = self::terms_url( $profile );
		if ( '' !== $terms_url ) {
			$closing[] = self::control(
				'terms',
				array(
					'kind'     => 'consent',
					'name'     => 'arnsmesu_lst_terms',
					/* translators: %s: address of the terms page. */
					'label'    => sprintf( __( 'I accept the <a href="%s">terms for listings</a>.', 'arn-smart-site-utilities-for-elementor' ), esc_url( $terms_url ) ),
					'required' => true,
					'value'    => ! empty( $values['terms'] ) ? '1' : '',
				),
				$errors
			);
		}

		foreach ( $groups as $group ) {
			$controls = array_merge( $controls, $group['controls'] );
		}
		if ( null !== $photos ) {
			$controls[] = $photos;
		}
		if ( null !== $coordinates ) {
			$controls[] = $coordinates['lat'];
			$controls[] = $coordinates['lng'];
		}
		$controls = array_merge( $controls, $closing );

		$summary = array();
		foreach ( $controls as $control ) {
			if ( '' !== $control['error'] ) {
				// A consent box's long label stays out of the summary; its message names it.
				$summary[] = array(
					'id'      => $control['id'],
					'message' => 'consent' === $control['kind'] ? $control['error'] : $control['label_text'] . ': ' . $control['error'],
				);
			}
		}
		if ( isset( $errors['form'] ) ) {
			array_unshift(
				$summary,
				array(
					'id'      => '',
					'message' => (string) $errors['form'],
				)
			);
		}

		$return = self::clean_return_url( ARNSMESU_Listings_Frontend::current_url() );
		$hidden = array(
			'action'               => self::ACTION,
			'arnsmesu_lst_type'    => $type,
			'arnsmesu_lst_listing' => null !== $post ? (string) $post->ID : '0',
			'arnsmesu_lst_return'  => $return,
			self::TIMER            => self::timer_value(),
			'_wpnonce'             => wp_create_nonce( self::nonce_action( $type, null !== $post ? $post->ID : 0 ) ),
		);
		$manage = self::request_text( ARNSMESU_Listings::MANAGE_ARG );
		if ( null !== $post && '' !== $manage ) {
			$hidden[ ARNSMESU_Listings::MANAGE_ARG ] = $manage;
		}
		$type_object = get_post_type_object( $type );
		// A new listing, or a draft that waits for its fee, of a type that charges one.
		$charges = ARNSMESU_Listings_Payments::charges( $type ) && ( null === $post || ARNSMESU_Listings_Payments::needs_payment( $post ) );
		$button  = $charges ? __( 'Continue to payment', 'arn-smart-site-utilities-for-elementor' ) : __( 'Send listing', 'arn-smart-site-utilities-for-elementor' );

		return array(
			'id'          => ARNSMESU_Listings_Render::uid( 'arnsmesu-lst-submit' ),
			'type'        => $type,
			'post'        => $post,
			'heading'     => null !== $post
				/* translators: %s: title of the listing. */
				? sprintf( __( 'Edit “%s”', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Listings_Render::title_text( $post ) )
				/* translators: %s: singular name of a listing type, e.g. Listing. */
				: sprintf( __( 'New %s', 'arn-smart-site-utilities-for-elementor' ), $type_object ? $type_object->labels->singular_name : $type ),
			'notice'      => $notice,
			'summary'     => $summary,
			'groups'      => $groups,
			'photos'      => $photos,
			'location'    => $coordinates,
			'closing'     => $closing,
			'action'      => admin_url( 'admin-post.php' ),
			'hidden'      => $hidden,
			'honeypot'    => self::HONEYPOT,
			'button'      => null !== $post ? __( 'Save changes', 'arn-smart-site-utilities-for-elementor' ) : $button,
			'approval'    => null === $post && 'manual' === $profile['submission']['approval'] ? __( 'A moderator checks new listings before they appear.', 'arn-smart-site-utilities-for-elementor' ) : '',
			/* translators: %s: amount of the listing fee, e.g. €12.50. */
			'fee'         => $charges ? sprintf( __( 'Listing fee: %s. You pay it at the checkout after you send the listing.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Listings_Payments::fee_text( $type ) ) : '',
			'has_files'   => null !== $photos || self::has_file_controls( $groups ),
		);
	}

	/**
	 * Whether a group list has a photo input.
	 *
	 * @param array[] $groups Groups.
	 * @return bool
	 */
	private static function has_file_controls( array $groups ) {
		foreach ( $groups as $group ) {
			foreach ( $group['controls'] as $control ) {
				if ( 'file' === $control['kind'] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * A note for a group the definition shows only for some categories.
	 *
	 * @param array $group Group definition.
	 * @return string
	 */
	private static function group_note( array $group ) {
		if ( empty( $group['show_for_terms']['taxonomy'] ) || empty( $group['show_for_terms']['terms'] ) ) {
			return '';
		}
		$names = array();
		foreach ( (array) $group['show_for_terms']['terms'] as $slug ) {
			$term    = get_term_by( 'slug', (string) $slug, (string) $group['show_for_terms']['taxonomy'] );
			$names[] = $term instanceof WP_Term ? $term->name : (string) $slug;
		}
		/* translators: %s: list of category names. */
		return sprintf( __( 'Only for: %s', 'arn-smart-site-utilities-for-elementor' ), wp_sprintf( '%l', $names ) );
	}

	/**
	 * A form control with its ID, error and the texts the template prints.
	 *
	 * @param string $key    Error key.
	 * @param array  $args   kind, name, label, help, required, value, options, multiple, attrs, current.
	 * @param array  $errors Errors by key.
	 * @return array
	 */
	private static function control( $key, array $args, array $errors ) {
		$control = array_merge(
			array(
				'key'      => $key,
				'kind'     => 'text',
				'name'     => '',
				'id'       => ARNSMESU_Listings_Render::uid( 'arnsmesu-lst-sf' ),
				'label'    => '',
				'help'     => '',
				'required' => false,
				'value'    => '',
				'options'  => array(),
				'multiple' => false,
				'attrs'    => array(),
				'current'  => array(),
				'error'    => isset( $errors[ $key ] ) ? (string) $errors[ $key ] : '',
			),
			$args
		);
		// Labels of the consent boxes carry a link; the error summary needs plain text.
		$control['label_text'] = trim( wp_strip_all_tags( $control['label'] ) );
		return $control;
	}

	/**
	 * The control of a taxonomy: one choice for a hierarchical taxonomy (children indented),
	 * check boxes otherwise.
	 *
	 * @param WP_Taxonomy $taxonomy Taxonomy.
	 * @param int[]       $chosen   Chosen term IDs.
	 * @param array       $errors   Errors.
	 * @return array
	 */
	private static function taxonomy_control( WP_Taxonomy $taxonomy, array $chosen, array $errors ) {
		$terms   = get_terms(
			array(
				'taxonomy'   => $taxonomy->name,
				'hide_empty' => false,
				'orderby'    => 'name',
				'number'     => 500,
			)
		);
		$options = array();
		if ( is_array( $terms ) ) {
			$tree = array();
			foreach ( $terms as $term ) {
				$tree[ $taxonomy->hierarchical ? (int) $term->parent : 0 ][] = $term;
			}
			$add = static function ( $parent, $depth ) use ( &$add, &$options, $tree ) {
				foreach ( isset( $tree[ $parent ] ) ? $tree[ $parent ] : array() as $term ) {
					$options[ (string) $term->term_id ] = str_repeat( '– ', $depth ) . $term->name;
					$add( (int) $term->term_id, $depth + 1 );
				}
			};
			$add( 0, 0 );
		}
		$hierarchical = (bool) $taxonomy->hierarchical;
		return self::control(
			'tax:' . $taxonomy->name,
			array(
				'kind'    => $hierarchical ? 'select' : 'checks',
				'name'    => 'arnsmesu_lst_tax[' . $taxonomy->name . ']' . ( $hierarchical ? '' : '[]' ),
				'label'   => $taxonomy->labels->singular_name,
				'value'   => $hierarchical ? ( array() !== $chosen ? (string) reset( $chosen ) : '' ) : array_map( 'strval', $chosen ),
				'options' => $options,
			),
			$errors
		);
	}

	/**
	 * The control of a field of the type; null for a field the visitor cannot fill (a
	 * relation without own items to choose from for a visitor without an account).
	 *
	 * @param string       $type    Post type.
	 * @param string       $key     Field key.
	 * @param array        $field   Field definition.
	 * @param array        $values  Values of the form.
	 * @param array        $errors  Errors.
	 * @param WP_Post|null $post    Listing being edited.
	 * @param int          $chooser Whose published posts a relation may point to (chooser()).
	 * @param array        $profile Profile.
	 * @return array|null
	 */
	private static function field_control( $type, $key, array $field, array $values, array $errors, $post, $chooser, array $profile ) {
		$value = isset( $values['fields'][ $key ] ) ? $values['fields'][ $key ] : ( 'choices' === $field['type'] ? array() : '' );
		$args  = array(
			'name'     => self::INPUT . '[' . $key . ']',
			'label'    => (string) $field['label'],
			'help'     => isset( $field['help'] ) ? (string) $field['help'] : '',
			'required' => ! empty( $field['required'] ),
			'value'    => $value,
		);
		switch ( $field['type'] ) {
			case 'number':
				$args['kind']  = 'number';
				$args['attrs'] = array(
					'step'      => 'any',
					'inputmode' => 'decimal',
				);
				if ( $key === $profile['roles']['lat'] ) {
					$args['attrs']['min'] = '-90';
					$args['attrs']['max'] = '90';
				} elseif ( $key === $profile['roles']['lng'] ) {
					$args['attrs']['min'] = '-180';
					$args['attrs']['max'] = '180';
				}
				$unit = isset( $field['unit'] ) ? ARNSMESU_Listings_Fields::unit_label( $field['unit'] ) : '';
				if ( '' !== $unit && false === strpos( $args['label'], $unit ) ) {
					/* translators: 1: field name, 2: unit. */
					$args['label'] = sprintf( _x( '%1$s (%2$s)', 'field name and unit', 'arn-smart-site-utilities-for-elementor' ), $args['label'], $unit );
				}
				break;
			case 'url':
				$args['kind'] = 'url';
				break;
			case 'email':
				$args['kind'] = 'email';
				break;
			case 'phone':
				$args['kind']  = 'tel';
				$args['attrs'] = array(
					'autocomplete' => 'tel',
				);
				break;
			case 'date':
				$args['kind'] = 'date';
				break;
			case 'textarea':
			case 'lines':
			case 'rich':
				$args['kind']  = 'textarea';
				$args['attrs'] = array(
					'rows' => 4,
				);
				if ( 'lines' === $field['type'] && '' === $args['help'] ) {
					$args['help'] = __( 'One item per line.', 'arn-smart-site-utilities-for-elementor' );
				}
				break;
			case 'choice':
				$args['kind']    = 'select';
				$args['options'] = array_map( 'strval', (array) $field['choices'] );
				break;
			case 'choices':
				$args['kind']    = 'checks';
				$args['name']   .= '[]';
				$args['options'] = array_map( 'strval', (array) $field['choices'] );
				break;
			case 'toggle':
				$args['kind'] = 'toggle';
				break;
			case 'relation':
				$options = self::relation_options( $field, $chooser, $post ? ARNSMESU_Listings_Fields::id_list( ARNSMESU_Listings_Fields::get( $post->ID, $key ) ) : array() );
				if ( array() === $options && $chooser < 1 ) {
					return null;
				}
				$args['kind']     = 'select';
				$args['multiple'] = ! empty( $field['multiple'] );
				$args['options']  = $options;
				$args['value']    = $args['multiple'] ? array_map( 'strval', ARNSMESU_Listings_Fields::id_list( $value ) ) : implode( ',', array_slice( ARNSMESU_Listings_Fields::id_list( $value ), 0, 1 ) );
				if ( $args['multiple'] ) {
					$args['name'] .= '[]';
				}
				if ( array() === $options ) {
					$args['help'] = __( 'You have nothing to choose here yet.', 'arn-smart-site-utilities-for-elementor' );
				}
				break;
			case 'image':
			case 'gallery':
				$max              = 'gallery' === $field['type'] ? max( 1, (int) $profile['submission']['photos_max'] ) : 1;
				$args['kind']     = 'file';
				$args['name']     = self::FILES . '[' . $key . '][]';
				$args['multiple'] = 'gallery' === $field['type'];
				$args['attrs']    = array(
					'accept'   => 'image/jpeg,image/png,image/gif,image/webp',
					'data-max' => (string) $max,
				);
				$args['help']     = trim(
					$args['help'] . ' ' . sprintf(
						/* translators: 1: number of photos, 2: size in MB. */
						_n( 'JPEG, PNG, GIF or WebP; up to %1$d photo of at most %2$d MB.', 'JPEG, PNG, GIF or WebP; up to %1$d photos of at most %2$d MB each.', $max, 'arn-smart-site-utilities-for-elementor' ),
						$max,
						(int) $profile['submission']['photo_mb']
					)
				);
				$args['current']  = self::current_photos( $post, $key, isset( $values['remove'][ $key ] ) ? (array) $values['remove'][ $key ] : array() );
				$args['value']    = '';
				break;
			default:
				$args['kind']  = 'text';
				$args['attrs'] = array(
					'maxlength' => self::TEXT_MAX,
				);
		}
		return self::control( 'field:' . $key, $args, $errors );
	}

	/**
	 * The photos a field of the listing holds, for the form: ID, thumbnail and whether the
	 * owner chose to take it off.
	 *
	 * @param WP_Post|null $post    Listing.
	 * @param string       $key     Field key.
	 * @param string[]     $removed IDs chosen to take off.
	 * @return array[]
	 */
	private static function current_photos( $post, $key, array $removed ) {
		if ( null === $post ) {
			return array();
		}
		$photos = array();
		foreach ( ARNSMESU_Listings_Fields::id_list( ARNSMESU_Listings_Fields::get( $post->ID, $key ) ) as $id ) {
			if ( ! wp_attachment_is_image( $id ) ) {
				continue;
			}
			$photos[] = array(
				'id'      => $id,
				'image'   => wp_get_attachment_image(
					$id,
					'thumbnail',
					false,
					array(
						'loading' => 'lazy',
						'alt'     => '',
					)
				),
				'removed' => in_array( (string) $id, array_map( 'strval', $removed ), true ),
				'name'    => self::REMOVE . '[' . $key . '][]',
			);
		}
		return $photos;
	}

	/**
	 * Whose published posts a relation field of the form may point to: the member who posts
	 * a new listing or owns the listing; nobody for a visitor's listing (its owner for the
	 * site is the guest owner, whose posts a visitor must not link).
	 *
	 * @param WP_Post|null $post Listing being edited.
	 * @return int User ID; 0 for none.
	 */
	private static function chooser( $post ) {
		if ( null === $post ) {
			return get_current_user_id();
		}
		if ( '' !== (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_GUEST_EMAIL, true ) ) {
			return 0;
		}
		return ARNSMESU_Listings::owner_id( $post );
	}

	/**
	 * The posts a relation field may point to: the chooser's published posts of the related
	 * type, and what the listing points to already.
	 *
	 * @param array $field   Field definition.
	 * @param int   $owner   Author of the posts that may be chosen (0: none).
	 * @param int[] $current IDs stored now.
	 * @return array<string,string> ID => title.
	 */
	private static function relation_options( array $field, $owner, array $current ) {
		$related = isset( $field['related'] ) ? (string) $field['related'] : '';
		if ( '' === $related || ! post_type_exists( $related ) ) {
			return array();
		}
		$ids = array();
		if ( $owner > 0 ) {
			$ids = get_posts(
				array(
					'post_type'              => $related,
					'post_status'            => 'publish',
					'author'                 => (int) $owner,
					'fields'                 => 'ids',
					'posts_per_page'         => 200,
					'orderby'                => 'title',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
		}
		$options = array();
		foreach ( array_merge( array_map( 'intval', $ids ), $current ) as $id ) {
			if ( get_post_type( $id ) === $related ) {
				$options[ (string) $id ] = ARNSMESU_Listings_Render::title_text( $id );
			}
		}
		return $options;
	}

	/**
	 * The values of a listing for the edit form, or the defaults of a new one.
	 *
	 * @param WP_Post|null $post    Listing.
	 * @param array        $fields  form_fields().
	 * @param string       $type    Post type.
	 * @param array        $profile Profile.
	 * @return array
	 */
	private static function post_values( $post, array $fields, $type, array $profile ) {
		$values = array(
			'title'   => '',
			'content' => '',
			'fields'  => array(),
			'tax'     => array(),
			'remove'  => array(),
		);
		foreach ( $fields as $key => $field ) {
			if ( null !== $post ) {
				$values['fields'][ $key ] = ARNSMESU_Listings_Fields::get( $post->ID, $key );
			} elseif ( isset( $field['default'] ) ) {
				$values['fields'][ $key ] = 'choices' === $field['type'] ? array( (string) $field['default'] ) : (string) $field['default'];
			}
		}
		if ( null === $post ) {
			return $values;
		}
		$values['title']   = $post->post_title;
		$values['content'] = self::content_for_form( $post->post_content );
		foreach ( array_keys( self::form_taxonomies( $type, $profile ) ) as $taxonomy ) {
			$ids                        = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'ids' ) );
			$values['tax'][ $taxonomy ] = is_array( $ids ) ? array_map( 'intval', $ids ) : array();
		}
		return $values;
	}

	/**
	 * A stored description as the text of the form: paragraphs and line breaks as new lines,
	 * square brackets as the sender wrote them (a save makes them inert again; WordPress may
	 * have stored their entities as &#091; and &#093;).
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private static function content_for_form( $content ) {
		$text = preg_replace( '#<br\s*/?>#i', "\n", (string) $content );
		$text = preg_replace( '#</p>\s*<p>#i', "\n\n", (string) $text );
		$text = preg_replace( '#</?p>#i', '', (string) $text );
		return trim( (string) preg_replace( array( '/&#0*91;/', '/&#0*93;/' ), array( '[', ']' ), wp_kses( (string) $text, self::CONTENT_TAGS ) ) );
	}

	/**
	 * The label of the consent box, with the privacy policy link when the site has one.
	 *
	 * @return string HTML (escaped parts).
	 */
	private static function consent_label() {
		$policy = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
		if ( '' === $policy ) {
			return esc_html__( 'I agree that the site stores this listing and my contact details to publish it and to write to me about it.', 'arn-smart-site-utilities-for-elementor' );
		}
		return sprintf(
			/* translators: %s: address of the privacy policy. */
			__( 'I agree that the site stores this listing and my contact details to publish it and to write to me about it (<a href="%s">privacy policy</a>).', 'arn-smart-site-utilities-for-elementor' ),
			esc_url( $policy )
		);
	}

	/**
	 * The address of the profile's terms page while it is published; '' otherwise.
	 *
	 * @param array $profile Profile.
	 * @return string
	 */
	private static function terms_url( array $profile ) {
		$page = (int) $profile['submission']['terms_page'];
		return $page > 0 && 'publish' === get_post_status( $page ) ? (string) get_permalink( $page ) : '';
	}

	/**
	 * What a visitor without an account sees where only members may post.
	 *
	 * @return string
	 */
	private static function login_prompt() {
		$html  = '<p class="arnsmesu-lst-login">';
		$html .= '<a class="arnsmesu-lst-button" href="' . esc_url( wp_login_url( ARNSMESU_Listings_Frontend::current_url() ) ) . '">' . esc_html__( 'Sign in to post a listing', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		if ( get_option( 'users_can_register' ) ) {
			$html .= ' <a class="arnsmesu-lst-button arnsmesu-lst-button--quiet" href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'Create an account', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		return $html . '</p>';
	}

	/**
	 * Wraps a message block in the module's box.
	 *
	 * @param string $html Escaped HTML.
	 * @return string
	 */
	private static function wrap( $html ) {
		return '' === $html ? '' : '<div class="arnsmesu-lst arnsmesu-lst-owner">' . $html . '</div>';
	}

	/* The handler ------------------------------------------------------------------------- */

	/**
	 * admin-post.php?action=arnsmesu_listing_submit.
	 *
	 * @return void
	 */
	public static function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- process() checks the nonce first and cleans every value it uses.
		$input = wp_unslash( $_POST );
		$input = is_array( $input ) ? $input : array();
		$files = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only the keys of the file inputs; process() checks the nonce before a file is used.
		if ( isset( $_FILES[ self::FILES ]['name'] ) && is_array( $_FILES[ self::FILES ]['name'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- See above.
			foreach ( array_keys( $_FILES[ self::FILES ]['name'] ) as $key ) {
				$key           = sanitize_key( (string) $key );
				$files[ $key ] = ARNSMESU_Listings_Uploads::uploaded_files( self::FILES, $key );
			}
		}
		$result = self::process( $input, $files );
		$return = self::return_url( $input );

		if ( in_array( $result['code'], self::KEEP_VALUES, true ) ) {
			$token = self::save_state(
				array(
					'form'    => 'submit',
					'code'    => $result['code'],
					'type'    => $result['type'],
					'listing' => $result['listing'],
					'values'  => $result['values'],
					'errors'  => $result['errors'],
				)
			);
			wp_safe_redirect( add_query_arg( self::STATE_ARG, $token, $return ) );
			exit;
		}
		if ( 'lst_submit_payment' === $result['code'] ) {
			// The listing waits for its fee: the purchase link puts it into the cart and opens the checkout.
			$checkout = ARNSMESU_Listings_Payments::purchase_url( $result['post_id'] );
			if ( '' !== $checkout ) {
				wp_safe_redirect( $checkout );
				exit;
			}
		}
		$target = $return;
		if ( in_array( $result['code'], array( 'lst_submit_published', 'lst_submit_pending', 'lst_submit_updated', 'lst_submit_updated_pending', 'lst_submit_payment' ), true ) ) {
			// A member's listing was saved: the listings page when there is one, else the form without the edit.
			$dashboard = ARNSMESU_Listings_Dashboard::page_url( 'dashboard' );
			$target    = '' !== $dashboard && is_user_logged_in() ? $dashboard : remove_query_arg( self::EDIT_ARG, $return );
		}
		wp_safe_redirect( add_query_arg( self::NOTICE_ARG, $result['code'], $target ) );
		exit;
	}

	/**
	 * Checks and saves a submission (handle(); the tests call it directly).
	 *
	 * @param array $input Unslashed request fields.
	 * @param array $files Field key => list of uploads (ARNSMESU_Listings_Uploads::uploaded_files()).
	 * @return array code, post_id, type, listing (ID of an edit, 0 for new), values, errors.
	 */
	public static function process( array $input, array $files ) {
		$type    = self::input_key( $input, 'arnsmesu_lst_type' );
		$edit_id = isset( $input['arnsmesu_lst_listing'] ) && is_scalar( $input['arnsmesu_lst_listing'] ) ? absint( $input['arnsmesu_lst_listing'] ) : 0;
		$result  = array(
			'code'    => '',
			'post_id' => 0,
			'type'    => $type,
			'listing' => $edit_id,
			'values'  => array(),
			'errors'  => array(),
		);
		$post    = null;
		if ( $edit_id > 0 ) {
			$post = get_post( $edit_id );
			if ( ! $post instanceof WP_Post || ! ARNSMESU_Listings::is_listing( $post ) ) {
				$result['code'] = 'lst_submit_denied';
				return $result;
			}
			$type           = $post->post_type;
			$result['type'] = $type;
		}
		$profile = '' !== $type ? ARNSMESU_Listings::profile( $type ) : null;
		if ( null === $profile || empty( $profile['submission']['enabled'] ) ) {
			$result['code'] = 'lst_submit_closed';
			return $result;
		}
		$fields           = self::form_fields( $type, $profile );
		$result['values'] = self::kept_values( $input, $fields );

		$nonce = isset( $input['_wpnonce'] ) && is_string( $input['_wpnonce'] ) ? $input['_wpnonce'] : '';
		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $type, $edit_id ) ) ) {
			$result['code'] = 'lst_submit_expired';
			return $result;
		}
		if ( self::honeypot_filled( $input ) ) {
			$result['code'] = 'lst_submit_spam';
			return $result;
		}
		if ( ! self::timer_ok( isset( $input[ self::TIMER ] ) ? $input[ self::TIMER ] : '' ) ) {
			$result['code'] = 'lst_submit_fast';
			return $result;
		}
		$user_id = get_current_user_id();
		if ( null !== $post ) {
			if ( ! self::editable( $post ) ) {
				$result['code'] = 'lst_submit_denied';
				return $result;
			}
		} elseif ( $user_id < 1 && ! self::guests_may_post( $type, $profile ) ) {
			$result['code'] = 'lst_submit_login';
			return $result;
		}
		if ( $user_id > 0 && self::suspended( $user_id ) ) {
			$result['code'] = 'lst_submit_suspended';
			return $result;
		}
		if ( ! self::rate_take( 'submit-ip', self::ip_key(), self::RATE_IP_HOUR, HOUR_IN_SECONDS ) || ( $user_id > 0 && ! self::rate_take( 'submit-user', (string) $user_id, self::RATE_USER_DAY, DAY_IN_SECONDS ) ) ) {
			$result['code'] = 'lst_submit_rate';
			return $result;
		}
		// A visitor's address after the rate limit, so the answer cannot be asked for often.
		if ( $user_id < 1 && self::guest_suspended( null !== $post ? (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_GUEST_EMAIL, true ) : self::input_text( $input, 'arnsmesu_lst_email' ) ) ) {
			$result['code'] = 'lst_submit_suspended';
			return $result;
		}

		$owner = null !== $post ? ARNSMESU_Listings::owner_id( $post ) : ( $user_id > 0 ? $user_id : self::guest_owner() );
		$clean = self::validate( $type, $profile, $fields, $post, self::chooser( $post ), $input, $files );
		if ( array() !== $clean['errors'] ) {
			$result['code']   = 'lst_submit_invalid';
			$result['errors'] = $clean['errors'];
			return $result;
		}
		if ( $owner < 1 ) {
			$result['code'] = 'lst_submit_failed';
			return $result;
		}
		return self::save( $result, $type, $profile, $fields, $post, $owner, $clean );
	}

	/**
	 * The values of a submission kept for the form after a refusal (no files).
	 *
	 * @param array $input  Request fields.
	 * @param array $fields form_fields().
	 * @return array
	 */
	private static function kept_values( array $input, array $fields ) {
		$raw    = isset( $input[ self::INPUT ] ) && is_array( $input[ self::INPUT ] ) ? $input[ self::INPUT ] : array();
		$values = array(
			'title'   => sanitize_text_field( self::input_text( $input, 'arnsmesu_lst_title' ) ),
			'content' => sanitize_textarea_field( self::input_text( $input, 'arnsmesu_lst_content' ) ),
			'email'   => sanitize_text_field( self::input_text( $input, 'arnsmesu_lst_email' ) ),
			'consent' => '' !== self::input_text( $input, 'arnsmesu_lst_consent' ),
			'terms'   => '' !== self::input_text( $input, 'arnsmesu_lst_terms' ),
			'fields'  => array(),
			'tax'     => array(),
			'remove'  => array(),
		);
		foreach ( $fields as $key => $field ) {
			if ( ! isset( $raw[ $key ] ) ) {
				continue;
			}
			if ( is_array( $raw[ $key ] ) ) {
				$values['fields'][ $key ] = array_map( 'sanitize_text_field', array_filter( $raw[ $key ], 'is_scalar' ) );
			} elseif ( is_scalar( $raw[ $key ] ) ) {
				$values['fields'][ $key ] = in_array( $field['type'], array( 'textarea', 'lines', 'rich' ), true ) ? sanitize_textarea_field( (string) $raw[ $key ] ) : sanitize_text_field( (string) $raw[ $key ] );
			}
		}
		if ( isset( $input['arnsmesu_lst_tax'] ) && is_array( $input['arnsmesu_lst_tax'] ) ) {
			foreach ( $input['arnsmesu_lst_tax'] as $taxonomy => $ids ) {
				$values['tax'][ sanitize_key( (string) $taxonomy ) ] = ARNSMESU_Listings_Fields::id_list( $ids );
			}
		}
		if ( isset( $input[ self::REMOVE ] ) && is_array( $input[ self::REMOVE ] ) ) {
			foreach ( $input[ self::REMOVE ] as $key => $ids ) {
				$values['remove'][ sanitize_key( (string) $key ) ] = array_map( 'strval', ARNSMESU_Listings_Fields::id_list( $ids ) );
			}
		}
		return $values;
	}

	/**
	 * Checks every value of a submission.
	 *
	 * @param string       $type    Post type.
	 * @param array        $profile Profile.
	 * @param array        $fields  form_fields().
	 * @param WP_Post|null $post    Listing being edited.
	 * @param int          $chooser Whose published posts a relation may point to (chooser()).
	 * @param array        $input   Request fields.
	 * @param array        $files   Uploads by field key.
	 * @return array title, content, email, fields (key => value), terms (taxonomy => IDs),
	 *               photos (key => array( keep => IDs, new => uploads with their check )), errors.
	 */
	private static function validate( $type, array $profile, array $fields, $post, $chooser, array $input, array $files ) {
		$clean = array(
			'title'   => '',
			'content' => '',
			'email'   => '',
			'fields'  => array(),
			'terms'   => array(),
			'photos'  => array(),
			'errors'  => array(),
		);
		$errors   = array();
		$required = __( 'This field is required.', 'arn-smart-site-utilities-for-elementor' );

		$title = trim( sanitize_text_field( self::input_text( $input, 'arnsmesu_lst_title' ) ) );
		if ( '' === $title ) {
			$errors['title'] = $required;
		} elseif ( self::length( $title ) > self::TITLE_MAX ) {
			/* translators: %d: number of characters. */
			$errors['title'] = sprintf( __( 'Use at most %d characters.', 'arn-smart-site-utilities-for-elementor' ), self::TITLE_MAX );
		}
		$clean['title'] = $title;

		if ( post_type_supports( $type, 'editor' ) ) {
			$content = trim( self::input_text( $input, 'arnsmesu_lst_content' ) );
			if ( self::length( $content ) > self::CONTENT_MAX ) {
				/* translators: %d: number of characters. */
				$errors['content'] = sprintf( __( 'Use at most %d characters.', 'arn-smart-site-utilities-for-elementor' ), self::CONTENT_MAX );
			}
			// A shortcode a sender writes is shown, never run by the page (the_content runs shortcodes).
			$clean['content'] = ARNSMESU_Listings_Fields::inert_shortcodes( wpautop( wp_kses( $content, self::CONTENT_TAGS ) ) );
		}

		$raw      = isset( $input[ self::INPUT ] ) && is_array( $input[ self::INPUT ] ) ? $input[ self::INPUT ] : array();
		$location = self::has_location( $profile, $fields );
		foreach ( $fields as $key => $field ) {
			if ( in_array( $field['type'], array( 'image', 'gallery' ), true ) ) {
				$photos = self::check_photos( $key, $field, $profile, $post, $input, isset( $files[ $key ] ) ? $files[ $key ] : array() );
				if ( is_wp_error( $photos ) ) {
					$errors[ 'field:' . $key ] = $photos->get_error_message();
				} else {
					$clean['photos'][ $key ] = $photos;
					if ( ! empty( $field['required'] ) && array() === $photos['keep'] && array() === $photos['new'] ) {
						$errors[ 'field:' . $key ] = $required;
					}
				}
				continue;
			}
			$check = self::check_field( $key, $field, array_key_exists( $key, $raw ) ? $raw[ $key ] : null, $chooser, $post );
			if ( is_wp_error( $check ) ) {
				$errors[ 'field:' . $key ] = $check->get_error_message();
				continue;
			}
			if ( ! empty( $field['required'] ) && ( '' === $check || array() === $check ) ) {
				$errors[ 'field:' . $key ] = $required;
				continue;
			}
			$clean['fields'][ $key ] = $check;
		}

		if ( $location ) {
			$lat_key = $profile['roles']['lat'];
			$lng_key = $profile['roles']['lng'];
			$lat     = isset( $clean['fields'][ $lat_key ] ) ? (string) $clean['fields'][ $lat_key ] : '';
			$lng     = isset( $clean['fields'][ $lng_key ] ) ? (string) $clean['fields'][ $lng_key ] : '';
			if ( '' !== $lat && ( (float) $lat < -90 || (float) $lat > 90 ) ) {
				$errors[ 'field:' . $lat_key ] = __( 'Enter a latitude between -90 and 90.', 'arn-smart-site-utilities-for-elementor' );
			}
			if ( '' !== $lng && ( (float) $lng < -180 || (float) $lng > 180 ) ) {
				$errors[ 'field:' . $lng_key ] = __( 'Enter a longitude between -180 and 180.', 'arn-smart-site-utilities-for-elementor' );
			}
			if ( ( '' === $lat ) !== ( '' === $lng ) && ! isset( $errors[ 'field:' . $lat_key ] ) && ! isset( $errors[ 'field:' . $lng_key ] ) ) {
				$errors[ '' === $lat ? 'field:' . $lat_key : 'field:' . $lng_key ] = __( 'Enter both coordinates, or neither.', 'arn-smart-site-utilities-for-elementor' );
			}
			$decimals = self::coordinate_decimals( $profile );
			foreach ( array( $lat_key => $lat, $lng_key => $lng ) as $key => $value ) {
				if ( '' !== $value ) {
					$clean['fields'][ $key ] = (string) round( (float) $value, $decimals );
				}
			}
		}

		$taxonomy_input = isset( $input['arnsmesu_lst_tax'] ) && is_array( $input['arnsmesu_lst_tax'] ) ? $input['arnsmesu_lst_tax'] : array();
		foreach ( self::form_taxonomies( $type, $profile ) as $name => $taxonomy ) {
			$ids = isset( $taxonomy_input[ $name ] ) ? ARNSMESU_Listings_Fields::id_list( $taxonomy_input[ $name ] ) : array();
			if ( $taxonomy->hierarchical ) {
				$ids = array_slice( $ids, 0, 1 );
			}
			foreach ( $ids as $id ) {
				$term = get_term( $id, $name );
				if ( ! $term instanceof WP_Term ) {
					$errors[ 'tax:' . $name ] = __( 'Choose one of the listed options.', 'arn-smart-site-utilities-for-elementor' );
				}
			}
			$clean['terms'][ $name ] = $ids;
		}

		if ( null === $post && get_current_user_id() < 1 ) {
			$email = sanitize_email( self::input_text( $input, 'arnsmesu_lst_email' ) );
			if ( '' === $email || ! is_email( $email ) ) {
				$errors['email'] = __( 'Enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' );
			}
			$clean['email'] = $email;
		}
		if ( '' === self::input_text( $input, 'arnsmesu_lst_consent' ) ) {
			$errors['consent'] = __( 'Please agree to send the listing.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( '' !== self::terms_url( $profile ) && '' === self::input_text( $input, 'arnsmesu_lst_terms' ) ) {
			$errors['terms'] = __( 'Please accept the terms to send the listing.', 'arn-smart-site-utilities-for-elementor' );
		}

		$clean['errors'] = $errors;
		return $clean;
	}

	/**
	 * Checks the value of one field.
	 *
	 * @param string       $key     Field key.
	 * @param array        $field   Field definition.
	 * @param mixed        $raw     Submitted value (null when missing: an unticked box).
	 * @param int          $chooser Whose published posts a relation may point to (chooser()).
	 * @param WP_Post|null $post    Listing being edited.
	 * @return string|string[]|WP_Error Clean value, or why it is refused.
	 */
	private static function check_field( $key, array $field, $raw, $chooser, $post ) {
		$type = $field['type'];
		if ( 'choices' === $type ) {
			$items = is_array( $raw ) ? array_filter( $raw, 'is_scalar' ) : ( null === $raw || '' === $raw ? array() : array( $raw ) );
			$value = ARNSMESU_Listings_Fields::sanitize( $field, array_values( $items ) );
			return count( $value ) === count( array_unique( array_map( 'strval', $items ) ) ) ? $value : self::refusal( __( 'Choose from the listed options.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'relation' === $type ) {
			$ids     = ARNSMESU_Listings_Fields::id_list( null === $raw ? '' : $raw );
			$allowed = array_map( 'intval', array_keys( self::relation_options( $field, $chooser, $post ? ARNSMESU_Listings_Fields::id_list( ARNSMESU_Listings_Fields::get( $post->ID, $key ) ) : array() ) ) );
			if ( array() !== array_diff( $ids, $allowed ) ) {
				return self::refusal( __( 'Choose one of the listed items.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			return implode( ',', empty( $field['multiple'] ) ? array_slice( $ids, 0, 1 ) : $ids );
		}
		if ( 'toggle' === $type ) {
			return ARNSMESU_Listings_Fields::sanitize( $field, null === $raw ? '' : $raw );
		}
		if ( is_array( $raw ) ) {
			return self::refusal( __( 'Enter one value.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$text = null === $raw ? '' : trim( (string) $raw );
		if ( '' === $text ) {
			return '';
		}
		$limit = in_array( $type, array( 'textarea', 'lines', 'rich' ), true ) ? self::AREA_MAX : self::TEXT_MAX;
		if ( self::length( $text ) > $limit ) {
			/* translators: %d: number of characters. */
			return self::refusal( sprintf( __( 'Use at most %d characters.', 'arn-smart-site-utilities-for-elementor' ), $limit ) );
		}
		switch ( $type ) {
			case 'number':
				return is_numeric( $text ) ? ARNSMESU_Listings_Fields::sanitize( $field, $text ) : self::refusal( __( 'Enter a number.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'url':
				return wp_http_validate_url( $text ) ? ARNSMESU_Listings_Fields::sanitize( $field, $text ) : self::refusal( __( 'Enter a web address that starts with https://.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'email':
				return is_email( $text ) ? ARNSMESU_Listings_Fields::sanitize( $field, $text ) : self::refusal( __( 'Enter a valid e-mail address.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'date':
				$date = ARNSMESU_Listings_Fields::sanitize( $field, $text );
				return '' !== $date ? $date : self::refusal( __( 'Enter a date.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'choice':
				$choice = ARNSMESU_Listings_Fields::sanitize( $field, $text );
				return '' !== $choice ? $choice : self::refusal( __( 'Choose from the listed options.', 'arn-smart-site-utilities-for-elementor' ) );
			case 'rich':
				return ARNSMESU_Listings_Fields::inert_shortcodes( wpautop( wp_kses( $text, self::CONTENT_TAGS ) ) );
		}
		return ARNSMESU_Listings_Fields::sanitize( $field, $text );
	}

	/**
	 * Checks the photos of an image or gallery field: the stored ones the owner keeps and the
	 * new uploads, within the profile's count and size limits.
	 *
	 * @param string       $key     Field key.
	 * @param array        $field   Field definition.
	 * @param array        $profile Profile.
	 * @param WP_Post|null $post    Listing being edited.
	 * @param array        $input   Request fields.
	 * @param array[]      $uploads Uploads of the field.
	 * @return array|WP_Error array( keep => IDs, new => array( file, checked ) ).
	 */
	private static function check_photos( $key, array $field, array $profile, $post, array $input, array $uploads ) {
		$stored = null !== $post ? ARNSMESU_Listings_Fields::id_list( ARNSMESU_Listings_Fields::get( $post->ID, $key ) ) : array();
		$remove = isset( $input[ self::REMOVE ][ $key ] ) ? ARNSMESU_Listings_Fields::id_list( $input[ self::REMOVE ][ $key ] ) : array();
		$keep   = array_values( array_diff( $stored, $remove ) );
		$single = 'image' === $field['type'];
		$max    = $single ? 1 : max( 1, (int) $profile['submission']['photos_max'] );
		if ( $single && array() !== $uploads ) {
			// A new photo replaces the stored one.
			$keep = array();
		}
		if ( count( $keep ) + count( $uploads ) > $max ) {
			/* translators: %d: number of photos. */
			return self::refusal( sprintf( _n( 'You can add at most %d photo.', 'You can add at most %d photos.', $max, 'arn-smart-site-utilities-for-elementor' ), $max ) );
		}
		$new = array();
		foreach ( $uploads as $file ) {
			$checked = ARNSMESU_Listings_Uploads::check( $file, (int) $profile['submission']['photo_mb'] );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$new[] = array(
				'file'    => $file,
				'checked' => $checked,
			);
		}
		return array(
			'keep' => $keep,
			'new'  => $new,
		);
	}

	/**
	 * A refusal with a message for the field.
	 *
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function refusal( $message ) {
		return new WP_Error( 'arnsmesu_lst_invalid', $message );
	}

	/**
	 * Saves a checked submission (see the file comment).
	 *
	 * @param array        $result  process() result so far.
	 * @param string       $type    Post type.
	 * @param array        $profile Profile.
	 * @param array        $fields  form_fields().
	 * @param WP_Post|null $post    Listing being edited.
	 * @param int          $owner   Owner.
	 * @param array        $clean   validate() result.
	 * @return array
	 */
	private static function save( array $result, $type, array $profile, array $fields, $post, $owner, array $clean ) {
		$is_new = null === $post;
		$guest  = $is_new && get_current_user_id() < 1;
		$photos = array();
		if ( ! $is_new ) {
			// A change stores its photos first: when one cannot be stored, nothing of the listing
			// changes (a published listing must not show new text without its approval).
			$photos = self::store_photos( $post->ID, $owner, $clean['photos'] );
			if ( false === $photos ) {
				$result['code'] = 'lst_submit_photo_failed';
				return $result;
			}
		}
		$data = array(
			'post_title' => $clean['title'],
		);
		if ( post_type_supports( $type, 'editor' ) ) {
			$data['post_content'] = $clean['content'];
		}
		if ( $is_new ) {
			$data['post_type']   = $type;
			$data['post_status'] = 'draft';
			$data['post_author'] = $owner;
			$post_id             = wp_insert_post( wp_slash( $data ), true );
		} else {
			$data['ID'] = $post->ID;
			$post_id    = wp_update_post( wp_slash( $data ), true );
		}
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			$result['code'] = 'lst_submit_failed';
			return $result;
		}
		$post_id           = (int) $post_id;
		$result['post_id'] = $post_id;

		if ( $is_new ) {
			update_post_meta( $post_id, ARNSMESU_Listings::META_SOURCE, 'submit' );
		}
		foreach ( $fields as $key => $field ) {
			if ( ! array_key_exists( $key, $clean['fields'] ) ) {
				continue;
			}
			self::write_field( $post_id, $key, $field, $clean['fields'][ $key ] );
		}
		foreach ( $clean['terms'] as $taxonomy => $ids ) {
			wp_set_object_terms( $post_id, array_map( 'intval', $ids ), $taxonomy );
		}
		self::ensure_ref( $post_id, $profile );
		$key = '';
		if ( $guest ) {
			$key = bin2hex( random_bytes( 32 ) );
			update_post_meta( $post_id, ARNSMESU_Listings::META_GUEST_EMAIL, $clean['email'] );
			update_post_meta( $post_id, ARNSMESU_Listings::META_GUEST_KEY, ARNSMESU_Listings::guest_key_hash( $key ) );
		}

		if ( $is_new ) {
			$photos = self::store_photos( $post_id, $owner, $clean['photos'] );
		}
		$stored_all = false !== $photos;
		if ( $stored_all ) {
			foreach ( $photos as $field_key => $ids ) {
				self::write_field( $post_id, $field_key, $fields[ $field_key ], implode( ',', $ids ) );
			}
		}
		ARNSMESU_Listings_Status::sync_from_fields( $post_id );

		$current = (string) get_post_status( $post_id );
		if ( ! $stored_all ) {
			// Only a new listing gets here (a change returned above): it stays a draft.
			$result['code'] = 'lst_submit_draft';
			$status         = $current;
		} else {
			$status = self::target_status( $current, $profile, $is_new );
			/**
			 * The status a submitted listing gets, before it is written ("publish", "pending";
			 * "draft" keeps it as a draft, for example until a listing fee is paid).
			 *
			 * @param string $status  Status.
			 * @param int    $post_id Listing.
			 * @param array  $profile Profile of its type.
			 */
			$status = (string) apply_filters( 'arnsmesu/listings/submit_status', $status, $post_id, $profile );
			if ( ! in_array( $status, array( 'publish', 'pending', 'draft', $current ), true ) ) {
				$status = $current;
			}
			if ( $status !== $current ) {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => $status,
					)
				);
			}
			if ( 'pending' === $status && 'pending' !== $current ) {
				// A listing sent again after a rejection: the old reason no longer applies.
				delete_post_meta( $post_id, ARNSMESU_Listings::META_REJECT_REASON );
			}
			$result['code'] = self::saved_code( $status, $is_new, $guest, $post_id );
		}

		if ( $guest ) {
			self::mail_guest( $post_id, $clean['email'], $key, $status );
		}
		if ( 'pending' === $status && $status !== ( $is_new ? '' : $post->post_status ) ) {
			self::mail_moderators( $post_id, $is_new );
		}

		/**
		 * A listing was submitted or edited from the site.
		 *
		 * @param int  $post_id Listing.
		 * @param bool $is_new  Whether it is new.
		 */
		do_action( 'arnsmesu/listings/submitted', $post_id, $is_new );
		return $result;
	}

	/**
	 * The status after a complete submission: a new listing (or a draft sent again) gets
	 * "pending" or "publish" by the approval; a published listing goes back to approval when
	 * the profile asks for it and the editor is not a moderator; others keep their status.
	 *
	 * @param string $current Status now.
	 * @param array  $profile Profile.
	 * @param bool   $is_new  New listing.
	 * @return string
	 */
	private static function target_status( $current, array $profile, $is_new ) {
		$manual = 'auto' !== $profile['submission']['approval'];
		if ( $is_new || 'draft' === $current ) {
			return $manual && ! current_user_can( 'edit_others_posts' ) ? 'pending' : 'publish';
		}
		if ( 'publish' === $current && $manual && ! empty( $profile['submission']['edit_moderation'] ) && ! current_user_can( 'edit_others_posts' ) ) {
			return 'pending';
		}
		return $current;
	}

	/**
	 * The notice of a saved listing.
	 *
	 * @param string $status  Status now.
	 * @param bool   $is_new  New listing.
	 * @param bool   $guest   Posted by a visitor without an account.
	 * @param int    $post_id Listing.
	 * @return string
	 */
	private static function saved_code( $status, $is_new, $guest, $post_id ) {
		if ( 'draft' === $status ) {
			// Kept as a draft by arnsmesu/listings/submit_status: until its fee is paid (the checkout
			// follows when this user may pay it), or by another extension.
			return '' !== ARNSMESU_Listings_Payments::pay_url( get_post( $post_id ) ) ? 'lst_submit_payment' : 'lst_submit_saved_draft';
		}
		if ( $guest ) {
			return 'publish' === $status ? 'lst_submit_guest_published' : 'lst_submit_guest_pending';
		}
		if ( $is_new ) {
			return 'publish' === $status ? 'lst_submit_published' : 'lst_submit_pending';
		}
		return 'pending' === $status ? 'lst_submit_updated_pending' : 'lst_submit_updated';
	}

	/**
	 * Writes a field's value (an empty value without a default removes the meta).
	 *
	 * @param int             $post_id Listing.
	 * @param string          $key     Field key.
	 * @param array           $field   Field definition.
	 * @param string|string[] $value   Clean value.
	 * @return void
	 */
	private static function write_field( $post_id, $key, array $field, $value ) {
		$empty   = '' === $value || array() === $value;
		$default = isset( $field['default'] ) ? (string) $field['default'] : '';
		if ( $empty && '' === $default ) {
			delete_post_meta( $post_id, $key );
			return;
		}
		update_post_meta( $post_id, $key, wp_slash( $value ) );
	}

	/**
	 * Stores the new photos of each field (kept photos first); save() writes the fields. When
	 * one cannot be stored, every photo stored in this request is deleted.
	 *
	 * @param int   $post_id Listing.
	 * @param int   $owner   Owner.
	 * @param array $photos  validate() photos by field.
	 * @return array<string,int[]>|false Photo IDs by field key, or false when a photo could
	 *                                   not be stored.
	 */
	private static function store_photos( $post_id, $owner, array $photos ) {
		$created = array();
		$values  = array();
		foreach ( $photos as $key => $set ) {
			$ids = $set['keep'];
			foreach ( $set['new'] as $upload ) {
				$id = ARNSMESU_Listings_Uploads::store( $upload['file'], $upload['checked'], $post_id, $owner );
				if ( is_wp_error( $id ) ) {
					ARNSMESU_Listings_Uploads::discard( $created );
					return false;
				}
				$created[] = $id;
				$ids[]     = $id;
			}
			$values[ $key ] = $ids;
		}
		return $values;
	}

	/**
	 * Gives the "ref" role field a short unique reference when it is empty (e.g. L-7K3M9Q2P).
	 *
	 * @param int   $post_id Listing.
	 * @param array $profile Profile.
	 * @return void
	 */
	public static function ensure_ref( $post_id, array $profile ) {
		$key = $profile['roles']['ref'];
		if ( '' === $key || '' !== (string) ARNSMESU_Listings_Fields::get( $post_id, $key ) ) {
			return;
		}
		$alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$ref = 'L-';
			for ( $i = 0; $i < 8; $i++ ) {
				$ref .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
			}
			$taken = get_posts(
				array(
					'post_type'              => get_post_type( $post_id ),
					'post_status'            => 'any',
					'fields'                 => 'ids',
					'posts_per_page'         => 1,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One row, once per new listing.
					'meta_key'               => $key,
					'meta_value'             => $ref,
					// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
			if ( array() === $taken ) {
				update_post_meta( $post_id, $key, $ref );
				return;
			}
		}
	}

	/**
	 * The user who owns visitors' listings: the setting, else the first administrator.
	 *
	 * @return int 0 when the site has none.
	 */
	public static function guest_owner() {
		$settings = ARNSMESU_Listings::settings();
		$user_id  = (int) $settings['guest_owner'];
		if ( $user_id > 0 && get_userdata( $user_id ) ) {
			return $user_id;
		}
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'fields'  => 'ID',
			)
		);
		return array() !== $admins ? (int) $admins[0] : 0;
	}

	/**
	 * Whether a user's posting is suspended (the report package's repeat-infringer rule).
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	public static function suspended( $user_id ) {
		if ( ! class_exists( 'ARNSMESU_Listings_Reports' ) || ! method_exists( 'ARNSMESU_Listings_Reports', 'is_suspended' ) ) {
			return false;
		}
		return (bool) ARNSMESU_Listings_Reports::is_suspended( (int) $user_id );
	}

	/**
	 * Whether listings sent without an account with an e-mail address are refused (the same
	 * rule, counted by the address).
	 *
	 * @param string $email E-mail address the visitor gave, or the one of the listing.
	 * @return bool
	 */
	public static function guest_suspended( $email ) {
		if ( ! class_exists( 'ARNSMESU_Listings_Reports' ) || ! method_exists( 'ARNSMESU_Listings_Reports', 'is_guest_suspended' ) ) {
			return false;
		}
		return (bool) ARNSMESU_Listings_Reports::is_guest_suspended( (string) $email );
	}

	/**
	 * E-mails a visitor the manage link of the listing just posted.
	 *
	 * @param int    $post_id Listing.
	 * @param string $email   Visitor's address.
	 * @param string $key     Manage key.
	 * @param string $status  Status of the listing.
	 * @return void
	 */
	private static function mail_guest( $post_id, $email, $key, $status ) {
		$title = wp_specialchars_decode( ARNSMESU_Listings_Render::title_text( $post_id ), ENT_QUOTES );
		if ( 'publish' === $status ) {
			$state = __( 'It is published now.', 'arn-smart-site-utilities-for-elementor' );
		} elseif ( 'pending' === $status ) {
			$state = __( 'It will be published after it is approved.', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$state = __( 'It is saved as a draft and is not shown yet. Open the link below to finish it.', 'arn-smart-site-utilities-for-elementor' );
		}
		$lines = array(
			__( 'Hello,', 'arn-smart-site-utilities-for-elementor' ),
			'',
			/* translators: %s: listing title. */
			sprintf( __( 'Thank you for your listing "%s".', 'arn-smart-site-utilities-for-elementor' ), $title ),
			$state,
			'',
			__( 'Edit, renew, mark or delete your listing with this link:', 'arn-smart-site-utilities-for-elementor' ),
			ARNSMESU_Listings_Dashboard::manage_url( $post_id, $key ),
			'',
			__( 'Keep this e-mail: anyone who has the link can manage the listing. You can ask for a new link on the same page at any time; the old link then stops working.', 'arn-smart-site-utilities-for-elementor' ),
		);
		ARNSMESU_Listings_Mail::send(
			$email,
			/* translators: %s: listing title. */
			sprintf( __( 'Your listing "%s"', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'submit_guest'
		);
	}

	/**
	 * Tells the site's administrator that a listing waits for approval (also after its
	 * listing fee was paid, ARNSMESU_Listings_Payments::paid()).
	 *
	 * @param int  $post_id Listing.
	 * @param bool $is_new  New listing (else an edit sent back to approval).
	 * @return void
	 */
	public static function mail_moderators( $post_id, $is_new ) {
		$title = wp_specialchars_decode( ARNSMESU_Listings_Render::title_text( $post_id ), ENT_QUOTES );
		$lines = array(
			$is_new
				/* translators: %s: listing title. */
				? sprintf( __( 'A new listing waits for approval: "%s".', 'arn-smart-site-utilities-for-elementor' ), $title )
				/* translators: %s: listing title. */
				: sprintf( __( 'A changed listing waits for approval: "%s".', 'arn-smart-site-utilities-for-elementor' ), $title ),
			'',
			/* translators: %s: address of the list of listings that wait for approval. */
			sprintf( __( 'Approve or reject it here: %s', 'arn-smart-site-utilities-for-elementor' ), admin_url( 'edit.php?post_status=pending&post_type=' . get_post_type( $post_id ) ) ),
		);
		ARNSMESU_Listings_Mail::send(
			(string) get_option( 'admin_email' ),
			__( 'A listing waits for approval', 'arn-smart-site-utilities-for-elementor' ),
			implode( "\n", $lines ),
			'submit_moderation'
		);
	}

	/* Owner links in the details ----------------------------------------------------------- */

	/**
	 * arnsmesu/listings/details_actions: "Edit listing" and "My listings" for the listing's
	 * owner (a member who posted it, or a visitor with its manage link).
	 *
	 * @param WP_Post $post Listing.
	 * @return void
	 */
	public static function owner_links( $post ) {
		if ( ! $post instanceof WP_Post || ! self::is_owner_view( $post ) ) {
			return;
		}
		$edit = ARNSMESU_Listings_Dashboard::edit_url( $post->ID );
		if ( '' === $edit ) {
			return;
		}
		self::enqueue();
		echo '<a class="arnsmesu-lst-button arnsmesu-lst-button--quiet" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit listing', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		$dashboard = ARNSMESU_Listings_Dashboard::page_url( 'dashboard' );
		if ( '' !== $dashboard && is_user_logged_in() ) {
			echo '<a class="arnsmesu-lst-button arnsmesu-lst-button--quiet" href="' . esc_url( $dashboard ) . '">' . esc_html__( 'My listings', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
	}

	/**
	 * Whether the current visitor is the listing's owner (not an editor of others' posts).
	 *
	 * @param WP_Post $post Listing.
	 * @return bool
	 */
	public static function is_owner_view( WP_Post $post ) {
		$user_id = get_current_user_id();
		$guest   = '' !== (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_GUEST_EMAIL, true );
		if ( $user_id > 0 ) {
			return ! $guest && ARNSMESU_Listings::owner_id( $post ) === $user_id;
		}
		return $guest && ARNSMESU_Listings::can_manage( $post );
	}

	/* Shared parts of the owner forms ------------------------------------------------------- */

	/**
	 * The nonce action of a submission form.
	 *
	 * @param string $type    Post type.
	 * @param int    $post_id Listing being edited, 0 for new.
	 * @return string
	 */
	public static function nonce_action( $type, $post_id ) {
		return self::ACTION . '|' . $type . '|' . (int) $post_id;
	}

	/**
	 * The signed time of a form being printed (TIMER).
	 *
	 * @return string
	 */
	public static function timer_value() {
		$time = (string) time();
		return $time . '.' . substr( ARNSMESU_Site_Key::hash( 'listing-form-time', $time ), 0, 20 );
	}

	/**
	 * Whether a form was open long enough (MIN_SECONDS) and not longer than a day, by its
	 * signed time.
	 *
	 * @param mixed $value Submitted TIMER value.
	 * @return bool
	 */
	public static function timer_ok( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{9,11})\.([a-f0-9]{20})$/', $value, $parts ) ) {
			return false;
		}
		if ( ! hash_equals( substr( ARNSMESU_Site_Key::hash( 'listing-form-time', $parts[1] ), 0, 20 ), $parts[2] ) ) {
			return false;
		}
		$age = time() - (int) $parts[1];
		return $age >= self::MIN_SECONDS && $age <= DAY_IN_SECONDS;
	}

	/**
	 * Whether the honeypot was filled.
	 *
	 * @param array $input Request fields.
	 * @return bool
	 */
	public static function honeypot_filled( array $input ) {
		$trap = isset( $input[ self::HONEYPOT ] ) ? $input[ self::HONEYPOT ] : '';
		return is_array( $trap ) || '' !== trim( (string) $trap );
	}

	/**
	 * The rate limit key of the sender's network: a keyed hash (the address is never stored);
	 * '' without an address.
	 *
	 * @return string
	 */
	public static function ip_key() {
		$ip = class_exists( 'ARNSMESU_Forms' ) ? ARNSMESU_Forms::client_ip() : '';
		if ( '' === $ip ) {
			return '';
		}
		return ARNSMESU_Site_Key::hash( 'listing-rate', ARNSMESU_Forms::rate_network( $ip ) );
	}

	/**
	 * Takes one use of a rate limit: true while fewer than $limit uses of the key fell in the
	 * last $window seconds (the use is counted), false otherwise. The count is read and written
	 * under a lock, so requests sent at the same moment cannot pass it together.
	 *
	 * @param string $bucket What is limited, e.g. submit-ip.
	 * @param string $key    Whose use (an address hash, a user ID); '' is not limited.
	 * @param int    $limit  Uses allowed in the window.
	 * @param int    $window Seconds.
	 * @return bool
	 */
	public static function rate_take( $bucket, $key, $limit, $window ) {
		if ( '' === (string) $key ) {
			return true;
		}
		$id   = substr( md5( $bucket . '|' . $key ), 0, 24 );
		$name = 'arnsmesu_lst_rate_' . $id;
		$lock = 'arnsmesu_lst_lock_' . $id;
		if ( ! ARNSMESU_Admin::wait_row_lock( $lock, 10 ) ) {
			return false;
		}
		try {
			$now  = time();
			$hits = get_transient( $name );
			$kept = array();
			foreach ( is_array( $hits ) ? $hits : array() as $hit ) {
				if ( (int) $hit > $now - (int) $window ) {
					$kept[] = (int) $hit;
				}
			}
			if ( count( $kept ) >= (int) $limit ) {
				return false;
			}
			$kept[] = $now;
			set_transient( $name, $kept, (int) $window );
			return true;
		} finally {
			ARNSMESU_Admin::release_row_lock( $lock );
		}
	}

	/**
	 * Keeps the values and messages of a refused form for the page it returns to.
	 *
	 * @param array $state form, code, values, errors and what the form needs to match them.
	 * @return string Name of the kept values (32 hex characters).
	 */
	public static function save_state( array $state ) {
		$token         = bin2hex( random_bytes( 16 ) );
		$state['user'] = get_current_user_id();
		set_transient( 'arnsmesu_lst_form_' . $token, $state, 10 * MINUTE_IN_SECONDS );
		return $token;
	}

	/**
	 * The kept values named in this request (STATE_ARG), for the same user; read once and
	 * then removed (the same request reads them again from memory).
	 *
	 * @return array|null
	 */
	public static function take_state() {
		$token = strtolower( self::request_text( self::STATE_ARG ) );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		if ( ! array_key_exists( $token, self::$states ) ) {
			$name  = 'arnsmesu_lst_form_' . $token;
			$state = get_transient( $name );
			delete_transient( $name );
			self::$states[ $token ] = is_array( $state ) && isset( $state['user'] ) && (int) $state['user'] === get_current_user_id() ? $state : null;
		}
		return self::$states[ $token ];
	}

	/**
	 * The notice code of this request (NOTICE_ARG), '' when none or unknown.
	 *
	 * @return string
	 */
	public static function notice_code() {
		$code = sanitize_key( self::request_text( self::NOTICE_ARG ) );
		return isset( self::NOTICES[ $code ] ) ? $code : '';
	}

	/**
	 * The text of a notice.
	 *
	 * @param string $code Notice code.
	 * @return string
	 */
	public static function notice_text( $code ) {
		switch ( $code ) {
			case 'lst_submit_published':
				return __( 'Thank you. Your listing is published.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_pending':
				return __( 'Thank you. Your listing will be published after it is approved.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_guest_published':
				return __( 'Thank you. Your listing is published. We have sent you an e-mail with a link to manage it.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_guest_pending':
				return __( 'Thank you. Your listing will be published after it is approved. We have sent you an e-mail with a link to manage it.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_updated':
				return __( 'Your changes are saved.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_updated_pending':
				return __( 'Your changes are saved. The listing is shown again after it is approved.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_saved_draft':
				return __( 'Your listing is saved. It is not shown yet.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_payment':
				return __( 'Your listing is saved. It is sent once its listing fee is paid.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_draft':
				return __( 'Your listing is saved as a draft, but a photo could not be stored. Edit the listing and add the photos again to send it.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_photo_failed':
				return __( 'A photo could not be stored, so your changes are not saved. Please add the photos again and send the form.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_invalid':
				return __( 'Please correct the marked fields.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_expired':
				return __( 'The form has expired. Please check it and send it again.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_fast':
				return __( 'The form was sent too quickly. Please check it and send it again.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_spam':
				return __( 'The form could not be sent.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_rate':
				return __( 'Too many forms were sent in a short time. Please try again later.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_login':
				return __( 'Please sign in to post a listing.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_denied':
				return __( 'You cannot change this listing.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_suspended':
				return __( 'Your posting is suspended for now. You can still see and manage your listings.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_closed':
				return __( 'Listings of this kind cannot be posted here.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_failed':
				return __( 'Your listing could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_deleted':
				return __( 'The listing was deleted.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_state':
				return __( 'The listing is marked.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_renewed':
				return __( 'The listing is renewed.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_renew_failed':
				return __( 'The listing could not be renewed.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_renew_pay':
				return __( 'Listings of this kind are renewed with their listing fee once they have expired.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_link_sent':
				return __( 'If listings were posted with this address, we have sent a new link to manage them to it.', 'arn-smart-site-utilities-for-elementor' );
			case 'lst_submit_link_invalid':
				return __( 'This link is not valid any more. Ask for a new one below.', 'arn-smart-site-utilities-for-elementor' );
		}
		return '';
	}

	/**
	 * A notice box: role "status" for a result, "alert" for a refusal.
	 *
	 * @param string $code Notice code ('' prints nothing).
	 * @return string
	 */
	public static function notice_html( $code ) {
		if ( '' === $code || ! isset( self::NOTICES[ $code ] ) ) {
			return '';
		}
		$kind = self::NOTICES[ $code ];
		return '<div class="arnsmesu-lst-notice arnsmesu-lst-notice--' . esc_attr( $kind ) . '" role="' . ( 'error' === $kind ? 'alert' : 'status' ) . '"><p>' . esc_html( self::notice_text( $code ) ) . '</p></div>';
	}

	/**
	 * The address a form returns to: its "return" field when it is an address of this site
	 * (else the referring page, else the home page), without the notice and kept values of an
	 * earlier answer.
	 *
	 * @param array $input Request fields.
	 * @return string
	 */
	public static function return_url( array $input ) {
		$raw = isset( $input['arnsmesu_lst_return'] ) && is_string( $input['arnsmesu_lst_return'] ) ? esc_url_raw( $input['arnsmesu_lst_return'] ) : '';
		$url = '' !== $raw ? wp_validate_redirect( $raw, '' ) : '';
		if ( '' === $url ) {
			$url = (string) wp_get_referer();
		}
		if ( '' === $url ) {
			$url = home_url( '/' );
		}
		return self::clean_return_url( $url );
	}

	/**
	 * An address without the notice and kept values arguments.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function clean_return_url( $url ) {
		return remove_query_arg( array( self::NOTICE_ARG, self::STATE_ARG ), $url );
	}

	/**
	 * A text request argument of this request (GET or POST), '' when missing.
	 *
	 * @param string $name Argument.
	 * @return string
	 */
	public static function request_text( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A display argument; actions check their own nonce.
		return isset( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ) ) : '';
	}

	/**
	 * A whole-number request argument, 0 when missing.
	 *
	 * @param string $name Argument.
	 * @return int
	 */
	public static function request_int( $name ) {
		return absint( self::request_text( $name ) );
	}

	/**
	 * A text field of a request, '' when missing or not text.
	 *
	 * @param array  $input Request fields.
	 * @param string $name  Field.
	 * @return string
	 */
	public static function input_text( array $input, $name ) {
		return isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? (string) $input[ $name ] : '';
	}

	/**
	 * A key field of a request.
	 *
	 * @param array  $input Request fields.
	 * @param string $name  Field.
	 * @return string
	 */
	private static function input_key( array $input, $name ) {
		return sanitize_key( self::input_text( $input, $name ) );
	}

	/**
	 * Characters of a text (multibyte when available).
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/* Assets and privacy --------------------------------------------------------------------- */

	/**
	 * wp_enqueue_scripts (priority 5): the stylesheet and script of the owner forms.
	 *
	 * @return void
	 */
	public static function register_assets() {
		if ( ! wp_style_is( ARNSMESU_Listings_Frontend::HANDLE, 'registered' ) ) {
			ARNSMESU_Listings_Frontend::register_assets();
		}
		wp_register_style( self::STYLE, ARNSMESU_Listings::asset_url( 'css/listings-forms.css' ), array( ARNSMESU_Listings_Frontend::HANDLE ), ARNSMESU_VERSION );
		wp_register_script(
			self::SCRIPT,
			ARNSMESU_Listings::asset_url( 'js/listings-submit.js' ),
			array(),
			ARNSMESU_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$data = array(
			'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'text'  => array(
				'sending' => __( 'Sending…', 'arn-smart-site-utilities-for-elementor' ),
				'failed'  => __( 'The message could not be sent. Please try again.', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %d: number of photos. */
				'tooMany' => __( 'Choose at most %d photos.', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		wp_add_inline_script( self::SCRIPT, 'window.arnsmesuListingsForms = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';', 'before' );
	}

	/**
	 * Enqueues the owner forms' assets for a block printed in this request.
	 *
	 * @param bool $map Also the map script (the location picker).
	 * @return void
	 */
	public static function enqueue( $map = false ) {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			self::register_assets();
		}
		ARNSMESU_Listings_Frontend::enqueue( $map );
		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::SCRIPT );
	}

	/**
	 * wp_enqueue_scripts (priority 20): the stylesheet in the head of pages with an owner form
	 * in their content and of listings that show the contact form.
	 *
	 * @return void
	 */
	public static function enqueue_early() {
		if ( ! is_singular() ) {
			return;
		}
		$post   = get_queried_object();
		$needed = $post instanceof WP_Post && preg_match( '/\[arnsmesu_listing_(submit|dashboard|contact)/', $post->post_content );
		if ( ! $needed && $post instanceof WP_Post && ARNSMESU_Listings::is_listing( $post ) ) {
			$profile = ARNSMESU_Listings::profile( $post->post_type );
			$needed  = 'none' !== $profile['contact'];
		}
		if ( $needed ) {
			wp_enqueue_style( self::STYLE );
		}
	}
}
