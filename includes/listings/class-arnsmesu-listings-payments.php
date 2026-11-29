<?php
/**
 * Listings (VDX-F-072 b): the paid listing — one listing fee per listing type, paid through
 * the plugin's single-price sale (ARNSMESU_Payments: WooCommerce's cart and checkout).
 *
 * One payment kind, KIND ("listing_fee"), registered on arnsmesu/payments/register while a
 * type of the running module has a fee (profile "submission.fee", set in Smart Features →
 * Listings):
 * - price: the fee of the listing's profile, never anything the request or the cart carries;
 * - who may pay: the member who owns the listing (listings posted without an account are not
 *   paid for: a type with a fee asks visitors to sign in), while the listing is a draft whose
 *   fee is not paid yet, or an expired listing that its type renews; not while the owner's
 *   posting is suspended;
 * - paid (the full price): the listing is marked paid (META_PAID = full); a draft goes to
 *   approval or online as its type's approval says (and its owner's role, as for a
 *   submission), an expired listing is renewed (ARNSMESU_Listings_Expiry::renew());
 * - refunded in full, or cancelled after it was paid: the mark goes, and a listing that
 *   waits for approval goes back to draft. A published listing stays published.
 * No deposit, no packages: the plugin takes the full price only.
 *
 * The submission keeps a new listing (or a draft sent again) of a type with a fee as a draft
 * until its fee is paid (filter arnsmesu/listings/submit_status) and sends the owner to the
 * checkout; the owner's listings page shows "Pay the listing fee" and, for an expired
 * listing, "Pay and renew" instead of the free renewal. Without WooCommerce (no payments
 * service, so no kind) a type with a fee takes listings without it.
 *
 * The order events are answered on every request (parts.php "always"), so a payment that
 * arrives while the module is off still marks its listing paid. The kind key, the order and
 * cart data and the carrier product are shared with ARN Smart Vendix's listing fee, so its
 * orders go on when Vendix takes the listings over.
 *
 * Where ARN Smart Vendix runs its own sale service ("payments") while this plugin keeps the
 * listings (the Vendix listings module is off), the sale service of this plugin does not
 * start. The kind is offered to Vendix then (ARNSMESU_Pro_Handover::offer_kinds(),
 * offer_kind()) on the same terms as it is registered here, with the callbacks of its paid,
 * cancelled and refunded events: Vendix sells the fee at its full price with these rules, on
 * the same carrier product and order data, so a listing of a type with a fee waits for its
 * payment there too (available(), purchase_url()) and the payment of an order this plugin's
 * service took before reaches paid(). A Vendix that does not sell the kind leaves the
 * listings without a fee, as without WooCommerce.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Payments {

	/** The payment kind. */
	const KIND = 'listing_fee';

	/** Listing meta: "full" when the listing fee is paid. */
	const META_PAID = '_arnsmesu_lst_paid';

	/**
	 * Every request (parts.php "always"): the kind, the order events and the hold of the
	 * submission; while ARN Smart Vendix runs the sale service ("payments"), the offer of the
	 * kind to it (see the file comment).
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'arnsmesu/payments/register', array( __CLASS__, 'register_kind' ) );
		add_action( 'arnsmesu/payments/paid', array( __CLASS__, 'paid' ), 10, 5 );
		add_action( 'arnsmesu/payments/refunded', array( __CLASS__, 'refunded' ), 10, 7 );
		add_action( 'arnsmesu/payments/cancelled', array( __CLASS__, 'cancelled' ), 10, 6 );
		add_filter( 'arnsmesu/listings/submit_status', array( __CLASS__, 'submit_status' ), 10, 3 );
		if ( ! ARNSMESU_Pro_Handover::handles( 'payments' ) ) {
			return;
		}
		// On init 5, where the sale services run their register step, once the types of this request are known;
		// at once when booted after init (a test, a late start).
		if ( did_action( 'init' ) && ! doing_action( 'init' ) ) {
			self::offer_kind();
			return;
		}
		add_action( 'init', array( __CLASS__, 'offer_kind' ), 5 );
	}

	/**
	 * arnsmesu/payments/register: the kind, while a type of the running module has a fee.
	 *
	 * @return void
	 */
	public static function register_kind() {
		if ( self::charged() ) {
			ARNSMESU_Payments::register_kind( self::KIND, self::kind_args() );
		}
	}

	/**
	 * init (priority 5), while ARN Smart Vendix runs the sale service ("payments"): the kind is
	 * offered to it on the terms of register_kind(), with the callbacks of its paid, cancelled
	 * and refunded events (ARNSMESU_Pro_Handover::offer_kinds()).
	 *
	 * @return void
	 */
	public static function offer_kind() {
		if ( ! self::charged() ) {
			return;
		}
		ARNSMESU_Pro_Handover::offer_kinds(
			array(
				self::KIND => array_merge(
					self::kind_args(),
					array(
						'paid'      => array( __CLASS__, 'paid' ),
						'cancelled' => array( __CLASS__, 'cancelled' ),
						'refunded'  => array( __CLASS__, 'refunded' ),
					)
				),
			)
		);
	}

	/**
	 * Whether a type of the running module has a fee (the kind is registered or offered then).
	 *
	 * @return bool
	 */
	private static function charged() {
		foreach ( array_keys( ARNSMESU_Listings::types() ) as $post_type ) {
			if ( self::fee( $post_type ) > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The arguments of the kind (ARNSMESU_Payments::register_kind()): registered with the sale
	 * service of this plugin (register_kind()), or offered to ARN Smart Vendix (offer_kind()).
	 *
	 * @return array
	 */
	private static function kind_args() {
		return array(
			'label'          => __( 'Listing fee', 'arn-smart-site-utilities-for-elementor' ),
			'description'    => __( 'Publishing a listing sent from the site, at the fee of its listing type.', 'arn-smart-site-utilities-for-elementor' ),
			'price'          => array( __CLASS__, 'price' ),
			'can_buy'        => array( __CLASS__, 'can_buy' ),
			'line_name'      => array( __CLASS__, 'line_name' ),
			'permalink'      => array( __CLASS__, 'permalink' ),
			'requires_login' => true,
		);
	}

	/* What a type charges --------------------------------------------------------------- */

	/**
	 * Whether listing fees can be paid now: the payments service of this plugin runs
	 * (WooCommerce) and the kind is registered, or ARN Smart Vendix sells the kind (see the
	 * file comment).
	 *
	 * @return bool
	 */
	public static function available() {
		return null !== ARNSMESU_Payments::kind( self::KIND ) || ARNSMESU_Pro_Handover::sells( self::KIND );
	}

	/**
	 * The listing fee of an active type (store currency).
	 *
	 * @param string $post_type Post type.
	 * @return float 0 when the type takes no fee or is not active.
	 */
	public static function fee( $post_type ) {
		$profile = ARNSMESU_Listings::profile( (string) $post_type );
		return null !== $profile ? max( 0.0, round( (float) $profile['submission']['fee'], 2 ) ) : 0.0;
	}

	/**
	 * Whether listings of a type are paid for now: a fee and the payments service.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function charges( $post_type ) {
		return self::fee( $post_type ) > 0 && self::available();
	}

	/**
	 * Whether a listing's fee is paid.
	 *
	 * @param int $post_id Listing.
	 * @return bool
	 */
	public static function is_paid( $post_id ) {
		return 'full' === get_post_meta( (int) $post_id, self::META_PAID, true );
	}

	/**
	 * Whether a listing waits for its fee: a draft of a type that charges, not paid yet.
	 *
	 * @param WP_Post|int $post Listing.
	 * @return bool
	 */
	public static function needs_payment( $post ) {
		$post = get_post( $post );
		return $post instanceof WP_Post && 'draft' === $post->post_status && self::charges( $post->post_type ) && ! self::is_paid( $post->ID );
	}

	/**
	 * Whether an expired listing can be renewed: its type renews and has an expiry.
	 *
	 * @param WP_Post $post Listing.
	 * @return bool
	 */
	public static function renewable( WP_Post $post ) {
		$profile = ARNSMESU_Listings::profile( $post->post_type );
		return null !== $profile && ! empty( $profile['expiry']['renew'] ) && (int) $profile['expiry']['days'] > 0;
	}

	/**
	 * The fee of a type as text, e.g. "€12.50" (the store's price format).
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	public static function fee_text( $post_type ) {
		return trim( html_entity_decode( wp_strip_all_tags( wc_price( self::fee( $post_type ) ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The purchase link of a listing's fee, of the sale service of this plugin or of ARN Smart
	 * Vendix's while it sells the kind; '' when it cannot be paid now.
	 *
	 * @param int $post_id Listing.
	 * @return string
	 */
	public static function purchase_url( $post_id ) {
		$url = ARNSMESU_Payments::purchase_url( self::KIND, (int) $post_id );
		return '' !== $url ? $url : ARNSMESU_Pro_Handover::purchase_url( self::KIND, (int) $post_id );
	}

	/**
	 * The payment link of the owner's listings page for the current user: a draft that waits
	 * for its fee or an expired listing to renew, while the user may pay for it now.
	 *
	 * @param WP_Post $post Listing.
	 * @return string '' when there is nothing to pay.
	 */
	public static function pay_url( WP_Post $post ) {
		if ( ! self::charges( $post->post_type ) || ! is_user_logged_in() ) {
			return '';
		}
		if ( ! self::needs_payment( $post ) && ARNSMESU_Listings_Status::STATUS_EXPIRED !== $post->post_status ) {
			return '';
		}
		// While ARN Smart Vendix sells the kind, the kind's own rules answer here; Vendix checks them again when the link is opened.
		$allowed = null !== ARNSMESU_Payments::kind( self::KIND )
			? ARNSMESU_Payments::can_buy( self::KIND, $post->ID )
			: self::can_buy( $post->ID, get_current_user_id(), ARNSMESU_Payments::MODE );
		return true === $allowed ? self::purchase_url( $post->ID ) : '';
	}

	/* The submission -------------------------------------------------------------------- */

	/**
	 * arnsmesu/listings/submit_status: a draft of a type that charges stays a draft until
	 * its fee is paid.
	 *
	 * @param string $status  Status the submission would give.
	 * @param int    $post_id Listing.
	 * @param array  $profile Profile of its type.
	 * @return string
	 */
	public static function submit_status( $status, $post_id, $profile ) {
		if ( ! in_array( $status, array( 'pending', 'publish' ), true ) ) {
			return $status;
		}
		return self::needs_payment( (int) $post_id ) ? 'draft' : $status;
	}

	/* The kind's callbacks -------------------------------------------------------------- */

	/**
	 * The price of a listing: the fee of its type's profile.
	 *
	 * @param int $object_id Listing.
	 * @param int $user_id   Buyer.
	 * @return float|WP_Error
	 */
	public static function price( $object_id, $user_id ) {
		$post = get_post( (int) $object_id );
		$fee  = $post instanceof WP_Post && ARNSMESU_Listings::is_listing( $post ) ? self::fee( $post->post_type ) : 0.0;
		if ( $fee <= 0 ) {
			return new WP_Error( 'arnsmesu_lst_fee_none', __( 'This listing has no fee.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $fee;
	}

	/**
	 * Whether a user may pay the fee of a listing now (see the file comment).
	 *
	 * @param int    $object_id Listing.
	 * @param int    $user_id   Buyer (0 for a visitor).
	 * @param string $mode      "full" (the only mode of the plugin).
	 * @return true|WP_Error
	 */
	public static function can_buy( $object_id, $user_id, $mode ) {
		$post = get_post( (int) $object_id );
		if ( ! $post instanceof WP_Post || ! ARNSMESU_Listings::is_listing( $post ) || self::fee( $post->post_type ) <= 0 || ARNSMESU_Payments::MODE !== $mode ) {
			return new WP_Error( 'arnsmesu_lst_fee_none', __( 'This listing has no fee.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$guest = '' !== (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_GUEST_EMAIL, true );
		if ( $guest || (int) $user_id < 1 || (int) $user_id !== (int) $post->post_author ) {
			return new WP_Error( 'arnsmesu_lst_fee_owner', __( 'Only the owner of the listing can pay its fee.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ARNSMESU_Listings_Submit::suspended( (int) $user_id ) ) {
			return new WP_Error( 'arnsmesu_lst_fee_suspended', __( 'Your posting is suspended for now.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$unpaid_draft = 'draft' === $post->post_status && ! self::is_paid( $post->ID );
		$renewal      = ARNSMESU_Listings_Status::STATUS_EXPIRED === $post->post_status && self::renewable( $post );
		if ( ! $unpaid_draft && ! $renewal ) {
			return new WP_Error( 'arnsmesu_lst_fee_status', __( 'This listing does not need a payment now.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * The cart and order line of a listing's fee.
	 *
	 * @param int $object_id Listing.
	 * @return string
	 */
	public static function line_name( $object_id ) {
		/* translators: %s: listing title. */
		return sprintf( __( 'Listing fee: %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Listings_Render::title_text( (int) $object_id ) );
	}

	/**
	 * Where the line links to: the published listing, else the owner's listings page, else
	 * the home page.
	 *
	 * @param int $object_id Listing.
	 * @return string
	 */
	public static function permalink( $object_id ) {
		if ( 'publish' === get_post_status( (int) $object_id ) ) {
			return (string) get_permalink( (int) $object_id );
		}
		$page = ARNSMESU_Listings_Dashboard::page_url( 'dashboard' );
		return '' !== $page ? $page : home_url( '/' );
	}

	/* Order events ---------------------------------------------------------------------- */

	/**
	 * arnsmesu/payments/paid: the fee of a listing was paid.
	 *
	 * @param WC_Order              $order     Order.
	 * @param WC_Order_Item_Product $item      Line.
	 * @param string                $kind      Kind.
	 * @param int                   $object_id Listing.
	 * @param string                $mode      Purchase mode of the line.
	 * @return void
	 */
	public static function paid( $order, $item, $kind, $object_id, $mode ) {
		$post = self::KIND === $kind && ARNSMESU_Payments::MODE === $mode ? self::listing( $object_id ) : null;
		if ( null === $post ) {
			return;
		}
		update_post_meta( $post->ID, self::META_PAID, 'full' );

		if ( 'draft' === $post->post_status ) {
			$status = self::approved_status( $post );
			delete_post_meta( $post->ID, ARNSMESU_Listings::META_REJECT_REASON );
			wp_update_post(
				array(
					'ID'          => $post->ID,
					'post_status' => $status,
				)
			);
			if ( 'pending' === $status ) {
				ARNSMESU_Listings_Submit::mail_moderators( $post->ID, true );
			}
			return;
		}
		if ( ARNSMESU_Listings_Status::STATUS_EXPIRED === $post->post_status ) {
			ARNSMESU_Listings_Expiry::renew( $post->ID );
		}
	}

	/**
	 * arnsmesu/payments/refunded: a full refund takes the payment back.
	 *
	 * @param WC_Order              $order     Order.
	 * @param WC_Order_Item_Product $item      Line.
	 * @param string                $kind      Kind.
	 * @param int                   $object_id Listing.
	 * @param string                $mode      Purchase mode of the line.
	 * @param float                 $amount    Refunded so far.
	 * @param bool                  $full      Whether the line is refunded in full.
	 * @return void
	 */
	public static function refunded( $order, $item, $kind, $object_id, $mode, $amount, $full ) {
		if ( self::KIND === $kind && $full ) {
			self::unpaid( (int) $object_id );
		}
	}

	/**
	 * arnsmesu/payments/cancelled: a cancelled payment that had been paid is taken back.
	 *
	 * @param WC_Order              $order     Order.
	 * @param WC_Order_Item_Product $item      Line.
	 * @param string                $kind      Kind.
	 * @param int                   $object_id Listing.
	 * @param string                $mode      Purchase mode of the line.
	 * @param bool                  $was_paid  Whether the line had been paid.
	 * @return void
	 */
	public static function cancelled( $order, $item, $kind, $object_id, $mode, $was_paid ) {
		if ( self::KIND === $kind && $was_paid ) {
			self::unpaid( (int) $object_id );
		}
	}

	/**
	 * A payment was taken back: the mark goes; a listing that waits for approval goes back
	 * to draft.
	 *
	 * @param int $post_id Listing.
	 * @return void
	 */
	private static function unpaid( $post_id ) {
		$post = self::listing( $post_id );
		if ( null === $post ) {
			return;
		}
		delete_post_meta( $post->ID, self::META_PAID );
		if ( 'pending' === $post->post_status ) {
			ARNSMESU_Listings_Status::set_post_status( $post->ID, 'draft' );
		}
	}

	/**
	 * A post of a built-in listing type (on or off: an order event can arrive while the
	 * module is off).
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Post|null
	 */
	private static function listing( $post_id ) {
		$post = get_post( (int) $post_id );
		return $post instanceof WP_Post && null !== ARNSMESU_Listings::definition( $post->post_type ) ? $post : null;
	}

	/**
	 * The status of a paid draft: "pending" when its type's approval is manual and its owner
	 * is no editor (as for a submission), else "publish".
	 *
	 * @param WP_Post $post Listing.
	 * @return string
	 */
	private static function approved_status( WP_Post $post ) {
		$profile = ARNSMESU_Listings::profile( $post->post_type );
		if ( null === $profile ) {
			$profile = ARNSMESU_Listings::profile_of( $post->post_type );
		}
		$manual = 'auto' !== $profile['submission']['approval'];
		return $manual && ! user_can( (int) $post->post_author, 'edit_others_posts' ) ? 'pending' : 'publish';
	}
}
