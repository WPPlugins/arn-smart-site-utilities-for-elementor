<?php
/**
 * Listings (VDX-F-072 b, package LF3): the owner's listings page — [arnsmesu_listing_dashboard]
 * (also the "My Listings" widget), the owner actions and a visitor's manage link.
 *
 * Signed-in users see a table of their own listings (title, status with Expired and Removed,
 * state, expiry, actions), twenty per page; listings posted without an account are not in
 * the table of the user who owns them for the site (the guest owner). Row actions: edit (the
 * form of ARNSMESU_Listings_Submit on this page), pay the listing fee of a draft or pay to
 * renew an expired listing (types with a fee, ARNSMESU_Listings_Payments; a link to the
 * checkout), mark a state of the profile, renew (ARNSMESU_Listings_Expiry::renew(); types
 * without a fee) and delete (to the trash). Each action but the payment link is a POST form
 * to admin-post.php?action=arnsmesu_listing_action with a nonce for the action and the
 * listing; ARNSMESU_Listings::can_manage() decides before anything changes. The row actions
 * pass the filter arnsmesu/listings/dashboard_row_actions ( $actions, $post ): key => escaped
 * HTML, so other parts add their own (the report package's appeal).
 *
 * Visitors without an account see a sign-in link and the form that sends a new manage link
 * (admin-post.php?action=arnsmesu_listing_manage_link): the answer is the same whether the
 * address matched or not, and a new link replaces the old one. With a manage link
 * (ARNSMESU_Listings::MANAGE_ARG) the page shows that one listing with its actions; with a
 * reporter's complaint link (ARNSMESU_Listings_Reports::COMPLAINT_ARG) the complaint form.
 *
 * Pages: the listings page, the submission page and the saved listings page are found by
 * their shortcode or Elementor widget (published pages; remembered in PAGES_OPTION until a
 * page is saved or deleted); filter arnsmesu/listings/page_url ( $url, $kind ).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Dashboard {

	/** admin-post action of the owner actions. */
	const ACTION = 'arnsmesu_listing_action';

	/** admin-post action of the new manage link form. */
	const LINK_ACTION = 'arnsmesu_listing_manage_link';

	/** Shortcode. */
	const SHORTCODE = 'arnsmesu_listing_dashboard';

	/** Remembered page IDs: kind => ID (0: none). */
	const PAGES_OPTION = 'arnsmesu_listings_pages';

	/** Request argument of the table page. */
	const PAGE_ARG = 'arnsmesu_lst_page';

	/** Rows per page. */
	const PER_PAGE = 20;

	/** New manage link requests per address and hour. */
	const RATE_LINK_IP = 5;

	/** New manage link requests per e-mail and hour. */
	const RATE_LINK_EMAIL = 3;

	/** Most listings one new link e-mail lists. */
	const LINK_MAX = 20;

	/** Page kinds: shortcode and Elementor widget that mark the page. */
	const PAGE_MARKERS = array(
		'dashboard' => array( '[arnsmesu_listing_dashboard', 'arnsmesu-listing-dashboard' ),
		'submit'    => array( '[arnsmesu_listing_submit', 'arnsmesu-listing-submit' ),
		'favorites' => array( '[arnsmesu_listing_favorites', 'arnsmesu-listing-favorites' ),
	);

	/** Statuses shown in the table. */
	const STATUSES = array( 'publish', 'pending', 'draft', 'future', 'private', 'arnsmesu_expired', 'arnsmesu_removed' );

	/** @var array<string,int> Page IDs found in this request. */
	private static $pages = array();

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
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . self::LINK_ACTION, array( __CLASS__, 'handle_link' ) );
		add_action( 'admin_post_nopriv_' . self::LINK_ACTION, array( __CLASS__, 'handle_link' ) );
		add_filter( 'arnsmesu/listings/manage_url', array( __CLASS__, 'manage_url_filter' ), 10, 2 );
		add_action( 'save_post_page', array( __CLASS__, 'forget_pages' ), 10, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'forget_pages' ), 10, 2 );
	}

	/* Pages ------------------------------------------------------------------------------- */

	/**
	 * The address of a page of the owner parts.
	 *
	 * @param string $kind dashboard | submit | favorites.
	 * @return string '' when the site has none.
	 */
	public static function page_url( $kind ) {
		$id  = isset( self::PAGE_MARKERS[ $kind ] ) ? self::page_id( $kind ) : 0;
		$url = $id > 0 ? (string) get_permalink( $id ) : '';

		/**
		 * The address of a listings page: the owner's listings (dashboard), the submission
		 * form (submit) or the saved listings (favorites).
		 *
		 * @param string $url  Address ('' none).
		 * @param string $kind Page kind.
		 */
		return (string) apply_filters( 'arnsmesu/listings/page_url', $url, (string) $kind );
	}

	/**
	 * The ID of the published page of a kind (remembered; searched once after a page changed).
	 *
	 * @param string $kind Page kind.
	 * @return int
	 */
	private static function page_id( $kind ) {
		if ( ! isset( self::$pages[ $kind ] ) ) {
			$saved = get_option( self::PAGES_OPTION, array() );
			$saved = is_array( $saved ) ? $saved : array();
			if ( ! array_key_exists( $kind, $saved ) ) {
				$saved[ $kind ] = self::find_page( $kind );
				update_option( self::PAGES_OPTION, $saved, false );
			}
			$id                   = (int) $saved[ $kind ];
			self::$pages[ $kind ] = $id > 0 && 'publish' === get_post_status( $id ) ? $id : 0;
		}
		return self::$pages[ $kind ];
	}

	/**
	 * Searches the published page that holds a kind's shortcode or Elementor widget.
	 *
	 * @param string $kind Page kind.
	 * @return int 0 when none.
	 */
	private static function find_page( $kind ) {
		global $wpdb;
		$markers = self::PAGE_MARKERS[ $kind ];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Once after pages changed; the answer is remembered in PAGES_OPTION.
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1", '%' . $wpdb->esc_like( $markers[0] ) . '%' ) );
		if ( 0 === $id ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} AS p INNER JOIN {$wpdb->postmeta} AS m ON ( m.post_id = p.ID AND m.meta_key = '_elementor_data' ) WHERE p.post_type = 'page' AND p.post_status = 'publish' AND m.meta_value LIKE %s ORDER BY p.ID ASC LIMIT 1", '%' . $wpdb->esc_like( '"widgetType":"' . $markers[1] . '"' ) . '%' ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $id;
	}

	/**
	 * save_post_page, deleted_post (of a page): the pages are searched again on the next use.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post.
	 * @return void
	 */
	public static function forget_pages( $post_id, $post = null ) {
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
			return;
		}
		delete_option( self::PAGES_OPTION );
		self::$pages = array();
	}

	/**
	 * The address where a visitor manages a listing with its key: the listings page, else the
	 * submission page, else the fallback, else the home page.
	 *
	 * @param int    $post_id  Listing.
	 * @param string $key      Manage key (64 hex characters).
	 * @param string $fallback Address when the site has neither page.
	 * @return string
	 */
	public static function manage_url( $post_id, $key, $fallback = '' ) {
		$base = self::page_url( 'dashboard' );
		if ( '' === $base ) {
			$base = self::page_url( 'submit' );
		}
		if ( '' === $base ) {
			$base = '' !== $fallback ? $fallback : home_url( '/' );
		}
		return add_query_arg( ARNSMESU_Listings::MANAGE_ARG, (int) $post_id . '.' . $key, $base );
	}

	/**
	 * The address of the edit form of a listing for the current visitor (with the manage key
	 * of this request for a visitor without an account); '' when the site has no page for it.
	 *
	 * @param int $post_id Listing.
	 * @return string
	 */
	public static function edit_url( $post_id ) {
		$base = self::page_url( 'dashboard' );
		if ( '' === $base ) {
			$base = self::page_url( 'submit' );
		}
		if ( '' === $base ) {
			return '';
		}
		$args   = array(
			ARNSMESU_Listings_Submit::EDIT_ARG => (int) $post_id,
		);
		$manage = ARNSMESU_Listings_Submit::request_text( ARNSMESU_Listings::MANAGE_ARG );
		if ( get_current_user_id() < 1 && '' !== $manage ) {
			$args[ ARNSMESU_Listings::MANAGE_ARG ] = $manage;
		}
		return add_query_arg( $args, $base );
	}

	/**
	 * arnsmesu/listings/manage_url (the expiry reminder): the listings page.
	 *
	 * @param string $url     Address so far.
	 * @param int    $post_id Listing.
	 * @return string
	 */
	public static function manage_url_filter( $url, $post_id ) {
		if ( '' !== (string) $url ) {
			return $url;
		}
		$page = self::page_url( 'dashboard' );
		return '' !== $page ? $page : (string) $url;
	}

	/* The page ------------------------------------------------------------------------------- */

	/**
	 * [arnsmesu_listing_dashboard].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		return self::render( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * The listings page (see the file comment); with the edit argument, the edit form.
	 *
	 * @param array $atts Attributes (none yet).
	 * @return string
	 */
	public static function render( array $atts ) {
		if ( ! ARNSMESU_Listings::enabled() || array() === ARNSMESU_Listings::types() ) {
			return '';
		}
		if ( ARNSMESU_Listings_Reports::complaint_requested() ) {
			// A reporter's complaint link (the outcome e-mail of a report points here).
			return ARNSMESU_Listings_Reports::complaint_view();
		}
		if ( ARNSMESU_Listings_Submit::request_int( ARNSMESU_Listings_Submit::EDIT_ARG ) > 0 ) {
			return ARNSMESU_Listings_Submit::render( array() );
		}
		if ( '' !== ARNSMESU_Listings_Submit::request_text( ARNSMESU_Listings::MANAGE_ARG ) ) {
			return self::manage_view();
		}
		ARNSMESU_Listings_Submit::enqueue();
		$notice  = ARNSMESU_Listings_Submit::notice_html( ARNSMESU_Listings_Submit::notice_code() );
		$user_id = get_current_user_id();
		if ( $user_id < 1 ) {
			return ARNSMESU_Listings_Frontend::template(
				'dashboard',
				array(
					'guest'     => true,
					'notice'    => $notice,
					'login'     => wp_login_url( ARNSMESU_Listings_Frontend::current_url() ),
					'register'  => get_option( 'users_can_register' ) ? wp_registration_url() : '',
					'link_form' => self::link_form(),
					'rows'      => array(),
					'pages'     => '',
					'submit'    => self::page_url( 'submit' ),
					'favorites' => self::page_url( 'favorites' ),
				)
			);
		}

		$current = max( 1, ARNSMESU_Listings_Submit::request_int( self::PAGE_ARG ) );
		$query   = self::query( $user_id, $current );
		$return  = ARNSMESU_Listings_Submit::clean_return_url( ARNSMESU_Listings_Frontend::current_url() );
		$rows    = array();
		foreach ( $query->posts as $post ) {
			$rows[] = self::row( $post, $return );
		}
		$base  = remove_query_arg( self::PAGE_ARG, $return );
		$pages = (int) $query->max_num_pages > 1 ? ARNSMESU_Listings_Render::pages(
			$current,
			(int) $query->max_num_pages,
			static function ( $page ) use ( $base ) {
				return $page > 1 ? add_query_arg( self::PAGE_ARG, $page, $base ) : $base;
			}
		) : '';
		$submit = self::page_url( 'submit' );
		return ARNSMESU_Listings_Frontend::template(
			'dashboard',
			array(
				'guest'     => false,
				'notice'    => $notice,
				'login'     => '',
				'register'  => '',
				'link_form' => array(),
				'rows'      => $rows,
				'pages'     => $pages,
				'submit'    => $submit,
				'favorites' => self::page_url( 'favorites' ),
			)
		);
	}

	/**
	 * A user's own listings of the active types (not the visitors' listings the user owns
	 * for the site), newest first.
	 *
	 * @param int $user_id User.
	 * @param int $page    Page, from 1.
	 * @return WP_Query
	 */
	public static function query( $user_id, $page ) {
		return new WP_Query(
			array(
				'post_type'           => array_keys( ARNSMESU_Listings::types() ),
				'post_status'         => self::STATUSES,
				'author'              => (int) $user_id,
				'posts_per_page'      => self::PER_PAGE,
				'paged'               => max( 1, (int) $page ),
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The owner's own rows, on the listings page only.
				'meta_query'          => array(
					array(
						'key'     => ARNSMESU_Listings::META_GUEST_EMAIL,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
	}

	/**
	 * A row of the table (also the single listing of a manage link).
	 *
	 * @param WP_Post $post   Listing.
	 * @param string  $return Address the actions return to.
	 * @return array title, url, type, status, status_key, state, expires, note, actions (key => escaped HTML).
	 */
	public static function row( WP_Post $post, $return ) {
		$states  = ARNSMESU_Listings_Status::states();
		$state   = ARNSMESU_Listings_Status::state( $post->ID );
		$expires = ARNSMESU_Listings_Expiry::expires( $post->ID );
		$object  = get_post_type_object( $post->post_type );
		$note    = '';
		$reason  = (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_REJECT_REASON, true );
		if ( 'draft' === $post->post_status && '' !== $reason ) {
			/* translators: %s: reason a moderator gave. */
			$note = sprintf( __( 'Not approved: %s', 'arn-smart-site-utilities-for-elementor' ), $reason );
		}

		/**
		 * The actions of a row of the owner's listings page.
		 *
		 * @param array<string,string> $actions Key => escaped HTML.
		 * @param WP_Post              $post    Listing.
		 */
		$actions = apply_filters( 'arnsmesu/listings/dashboard_row_actions', self::actions( $post, $return ), $post );
		return array(
			'id'         => $post->ID,
			'title'      => ARNSMESU_Listings_Render::title_text( $post ),
			'url'        => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
			'type'       => $object ? $object->labels->singular_name : $post->post_type,
			'status'     => self::status_label( $post ),
			'status_key' => str_replace( 'arnsmesu_', '', $post->post_status ),
			'state'      => '' !== $state ? $states[ $state ] : '',
			'expires'    => $expires > 0 ? wp_date( (string) get_option( 'date_format' ), $expires ) : '',
			'note'       => $note,
			'actions'    => is_array( $actions ) ? array_filter( array_map( 'strval', $actions ) ) : array(),
		);
	}

	/**
	 * The status of a listing as its owner reads it.
	 *
	 * @param WP_Post $post Listing.
	 * @return string
	 */
	public static function status_label( WP_Post $post ) {
		switch ( $post->post_status ) {
			case 'publish':
				return __( 'Published', 'arn-smart-site-utilities-for-elementor' );
			case 'pending':
				return __( 'Waiting for approval', 'arn-smart-site-utilities-for-elementor' );
			case 'draft':
				if ( ARNSMESU_Listings_Payments::needs_payment( $post ) ) {
					return __( 'Waiting for payment', 'arn-smart-site-utilities-for-elementor' );
				}
				return '' !== (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_REJECT_REASON, true ) ? __( 'Not approved', 'arn-smart-site-utilities-for-elementor' ) : __( 'Draft', 'arn-smart-site-utilities-for-elementor' );
			case 'future':
				return __( 'Scheduled', 'arn-smart-site-utilities-for-elementor' );
			case 'private':
				return __( 'Private', 'arn-smart-site-utilities-for-elementor' );
			case ARNSMESU_Listings_Status::STATUS_EXPIRED:
				return _x( 'Expired', 'listing status', 'arn-smart-site-utilities-for-elementor' );
			case ARNSMESU_Listings_Status::STATUS_REMOVED:
				return _x( 'Removed', 'listing status', 'arn-smart-site-utilities-for-elementor' );
		}
		$object = get_post_status_object( $post->post_status );
		return $object ? (string) $object->label : $post->post_status;
	}

	/**
	 * The owner's actions of a listing: edit, pay, mark, renew, delete (each as allowed).
	 *
	 * @param WP_Post $post   Listing.
	 * @param string  $return Address the actions return to.
	 * @return array<string,string> Key => escaped HTML.
	 */
	private static function actions( WP_Post $post, $return ) {
		$profile = ARNSMESU_Listings::profile( $post->post_type );
		$removed = ARNSMESU_Listings_Status::STATUS_REMOVED === $post->post_status;
		$actions = array();
		if ( $removed || null === $profile ) {
			return $actions;
		}
		if ( ! empty( $profile['submission']['enabled'] ) ) {
			$edit = add_query_arg( ARNSMESU_Listings_Submit::EDIT_ARG, $post->ID, $return );
			if ( get_current_user_id() < 1 ) {
				$edit = add_query_arg( ARNSMESU_Listings::MANAGE_ARG, ARNSMESU_Listings_Submit::request_text( ARNSMESU_Listings::MANAGE_ARG ), $edit );
			}
			$actions['edit'] = '<a class="arnsmesu-lst-button arnsmesu-lst-button--quiet arnsmesu-lst-button--small" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'arn-smart-site-utilities-for-elementor' ) . '<span class="arnsmesu-lst-sr"> ' . esc_html( ARNSMESU_Listings_Render::title_text( $post ) ) . '</span></a>';
		}
		$pay = ARNSMESU_Listings_Payments::pay_url( $post );
		if ( '' !== $pay ) {
			$label          = ARNSMESU_Listings_Status::STATUS_EXPIRED === $post->post_status ? __( 'Pay and renew', 'arn-smart-site-utilities-for-elementor' ) : __( 'Pay the listing fee', 'arn-smart-site-utilities-for-elementor' );
			$actions['pay'] = '<a class="arnsmesu-lst-button arnsmesu-lst-button--small" href="' . esc_url( $pay ) . '">' . esc_html( $label ) . '<span class="arnsmesu-lst-sr"> ' . esc_html( ARNSMESU_Listings_Render::title_text( $post ) ) . '</span></a>';
		}
		if ( 'publish' === $post->post_status && array() !== $profile['states'] ) {
			$states  = ARNSMESU_Listings_Status::states();
			$current = ARNSMESU_Listings_Status::state( $post->ID );
			$id      = ARNSMESU_Listings_Render::uid( 'arnsmesu-lst-state' );
			$options = '<option value=""' . selected( $current, '', false ) . '>' . esc_html__( 'Available', 'arn-smart-site-utilities-for-elementor' ) . '</option>';
			foreach ( $profile['states'] as $state ) {
				$options .= '<option value="' . esc_attr( $state ) . '"' . selected( $current, $state, false ) . '>' . esc_html( $states[ $state ] ) . '</option>';
			}
			$fields           = '<label class="arnsmesu-lst-sr" for="' . esc_attr( $id ) . '">' . esc_html__( 'Mark as', 'arn-smart-site-utilities-for-elementor' ) . '</label>';
			$fields          .= '<select class="arnsmesu-lst-select arnsmesu-lst-select--small" id="' . esc_attr( $id ) . '" name="state">' . $options . '</select>';
			$fields          .= '<button type="submit" class="arnsmesu-lst-button arnsmesu-lst-button--quiet arnsmesu-lst-button--small">' . esc_html__( 'Mark', 'arn-smart-site-utilities-for-elementor' ) . '</button>';
			$actions['state'] = self::action_form( $post, 'state', $return, $fields );
		}
		if ( self::renewable( $post, $profile ) ) {
			$actions['renew'] = self::action_form( $post, 'renew', $return, '<button type="submit" class="arnsmesu-lst-button arnsmesu-lst-button--quiet arnsmesu-lst-button--small">' . esc_html__( 'Renew', 'arn-smart-site-utilities-for-elementor' ) . '</button>' );
		}
		$actions['delete'] = self::action_form( $post, 'delete', $return, '<button type="submit" class="arnsmesu-lst-button arnsmesu-lst-button--danger arnsmesu-lst-button--small">' . esc_html__( 'Delete', 'arn-smart-site-utilities-for-elementor' ) . '</button>', __( 'Delete this listing?', 'arn-smart-site-utilities-for-elementor' ) );
		return $actions;
	}

	/**
	 * Whether a listing can be renewed now without a payment: the profile renews, has an
	 * expiry, the type takes no listing fee (those are renewed by paying it), and the listing
	 * is published with an expiry date or expired.
	 *
	 * @param WP_Post $post    Listing.
	 * @param array   $profile Profile.
	 * @return bool
	 */
	private static function renewable( WP_Post $post, array $profile ) {
		if ( empty( $profile['expiry']['renew'] ) || (int) $profile['expiry']['days'] <= 0 || ARNSMESU_Listings_Payments::charges( $post->post_type ) ) {
			return false;
		}
		if ( ARNSMESU_Listings_Status::STATUS_EXPIRED === $post->post_status ) {
			return true;
		}
		return 'publish' === $post->post_status && ARNSMESU_Listings_Expiry::expires( $post->ID ) > 0;
	}

	/**
	 * A small POST form of one owner action.
	 *
	 * @param WP_Post $post    Listing.
	 * @param string  $action  delete | state | renew.
	 * @param string  $return  Address to return to.
	 * @param string  $fields  Escaped HTML of the visible controls.
	 * @param string  $confirm Question the script asks first ('' none).
	 * @return string
	 */
	private static function action_form( WP_Post $post, $action, $return, $fields, $confirm = '' ) {
		$hidden = array(
			'action'              => self::ACTION,
			'listing'             => (string) $post->ID,
			'do'                  => $action,
			'_wpnonce'            => wp_create_nonce( self::nonce_action( $action, $post->ID ) ),
			'arnsmesu_lst_return' => $return,
		);
		$manage = ARNSMESU_Listings_Submit::request_text( ARNSMESU_Listings::MANAGE_ARG );
		if ( get_current_user_id() < 1 && '' !== $manage ) {
			$hidden[ ARNSMESU_Listings::MANAGE_ARG ] = $manage;
		}
		$html = '<form class="arnsmesu-lst-row-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( '' !== $confirm ? ' data-arnsmesu-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
		foreach ( $hidden as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		return $html . $fields . '</form>';
	}

	/**
	 * The nonce action of an owner action on a listing.
	 *
	 * @param string $action  delete | state | renew.
	 * @param int    $post_id Listing.
	 * @return string
	 */
	public static function nonce_action( $action, $post_id ) {
		return self::ACTION . '|' . $action . '|' . (int) $post_id;
	}

	/**
	 * A visitor's manage link: that one listing with its actions, or the new link form when
	 * the link is not valid (any more).
	 *
	 * @return string
	 */
	public static function manage_view() {
		ARNSMESU_Listings_Submit::enqueue();
		$raw    = ARNSMESU_Listings_Submit::request_text( ARNSMESU_Listings::MANAGE_ARG );
		$id     = preg_match( '/^(\d+)\./', $raw, $parts ) ? (int) $parts[1] : 0;
		$post   = $id > 0 ? get_post( $id ) : null;
		$notice = ARNSMESU_Listings_Submit::notice_html( ARNSMESU_Listings_Submit::notice_code() );
		$valid  = $post instanceof WP_Post
			&& ! in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true )
			&& '' !== (string) get_post_meta( $post->ID, ARNSMESU_Listings::META_GUEST_EMAIL, true )
			&& ARNSMESU_Listings::can_manage( $post );
		if ( ! $valid ) {
			return ARNSMESU_Listings_Frontend::template(
				'manage',
				array(
					'notice'    => '' !== $notice ? $notice : ARNSMESU_Listings_Submit::notice_html( 'lst_submit_link_invalid' ),
					'row'       => null,
					'link_form' => self::link_form(),
				)
			);
		}
		return ARNSMESU_Listings_Frontend::template(
			'manage',
			array(
				'notice'    => $notice,
				'row'       => self::row( $post, ARNSMESU_Listings_Submit::clean_return_url( ARNSMESU_Listings_Frontend::current_url() ) ),
				'link_form' => array(),
			)
		);
	}

	/**
	 * The data of the new manage link form.
	 *
	 * @return array
	 */
	private static function link_form() {
		$return = remove_query_arg( ARNSMESU_Listings::MANAGE_ARG, ARNSMESU_Listings_Submit::clean_return_url( ARNSMESU_Listings_Frontend::current_url() ) );
		return array(
			'id'       => ARNSMESU_Listings_Render::uid( 'arnsmesu-lst-link' ),
			'action'   => admin_url( 'admin-post.php' ),
			'honeypot' => ARNSMESU_Listings_Submit::HONEYPOT,
			'hidden'   => array(
				'action'                        => self::LINK_ACTION,
				'_wpnonce'                      => wp_create_nonce( self::LINK_ACTION ),
				ARNSMESU_Listings_Submit::TIMER => ARNSMESU_Listings_Submit::timer_value(),
				'arnsmesu_lst_return'           => $return,
			),
		);
	}

	/* Handlers ---------------------------------------------------------------------------- */

	/**
	 * admin-post.php?action=arnsmesu_listing_action.
	 *
	 * @return void
	 */
	public static function handle() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- act() checks the nonce and cleans what it uses.
		$input  = wp_unslash( $_POST );
		$input  = is_array( $input ) ? $input : array();
		$code   = self::act( $input );
		$return = ARNSMESU_Listings_Submit::return_url( $input );
		if ( 'lst_submit_deleted' === $code ) {
			$return = remove_query_arg( array( ARNSMESU_Listings::MANAGE_ARG, ARNSMESU_Listings_Submit::EDIT_ARG ), $return );
		}
		wp_safe_redirect( add_query_arg( ARNSMESU_Listings_Submit::NOTICE_ARG, $code, $return ) );
		exit;
	}

	/**
	 * Runs an owner action (handle(); the tests call it directly).
	 *
	 * @param array $input listing, do, state, _wpnonce (and the manage key of a visitor).
	 * @return string Notice code.
	 */
	public static function act( array $input ) {
		$post   = get_post( isset( $input['listing'] ) && is_scalar( $input['listing'] ) ? absint( $input['listing'] ) : 0 );
		$action = sanitize_key( ARNSMESU_Listings_Submit::input_text( $input, 'do' ) );
		if ( ! $post instanceof WP_Post || ! in_array( $action, array( 'delete', 'state', 'renew' ), true ) ) {
			return 'lst_submit_denied';
		}
		$nonce = isset( $input['_wpnonce'] ) && is_string( $input['_wpnonce'] ) ? $input['_wpnonce'] : '';
		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $action, $post->ID ) ) ) {
			return 'lst_submit_expired';
		}
		if ( ! ARNSMESU_Listings::can_manage( $post ) || in_array( $post->post_status, array( 'trash', ARNSMESU_Listings_Status::STATUS_REMOVED ), true ) ) {
			return 'lst_submit_denied';
		}
		switch ( $action ) {
			case 'delete':
				return wp_trash_post( $post->ID ) ? 'lst_submit_deleted' : 'lst_submit_failed';
			case 'state':
				$state = sanitize_key( ARNSMESU_Listings_Submit::input_text( $input, 'state' ) );
				if ( 'publish' !== $post->post_status || ! ARNSMESU_Listings_Status::set_state( $post->ID, $state ) ) {
					return 'lst_submit_denied';
				}
				return 'lst_submit_state';
		}
		if ( ARNSMESU_Listings_Payments::charges( $post->post_type ) ) {
			// A type with a listing fee: renewed only through the payment (ARNSMESU_Listings_Payments::paid()).
			return 'lst_submit_renew_pay';
		}
		return true === ARNSMESU_Listings_Expiry::renew( $post->ID ) ? 'lst_submit_renewed' : 'lst_submit_renew_failed';
	}

	/**
	 * admin-post.php?action=arnsmesu_listing_manage_link.
	 *
	 * @return void
	 */
	public static function handle_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- request_link() checks the nonce and cleans what it uses.
		$input = wp_unslash( $_POST );
		$input = is_array( $input ) ? $input : array();
		$code  = self::request_link( $input );
		wp_safe_redirect( add_query_arg( ARNSMESU_Listings_Submit::NOTICE_ARG, $code, ARNSMESU_Listings_Submit::return_url( $input ) ) );
		exit;
	}

	/**
	 * Sends new manage links for the listings posted without an account with an address.
	 * The answer never tells whether the address matched.
	 *
	 * @param array $input arnsmesu_lst_email, _wpnonce, honeypot, timer, return.
	 * @return string Notice code.
	 */
	public static function request_link( array $input ) {
		$nonce = isset( $input['_wpnonce'] ) && is_string( $input['_wpnonce'] ) ? $input['_wpnonce'] : '';
		if ( ! wp_verify_nonce( $nonce, self::LINK_ACTION ) ) {
			return 'lst_submit_expired';
		}
		if ( ARNSMESU_Listings_Submit::honeypot_filled( $input ) ) {
			return 'lst_submit_spam';
		}
		if ( ! ARNSMESU_Listings_Submit::timer_ok( isset( $input[ ARNSMESU_Listings_Submit::TIMER ] ) ? $input[ ARNSMESU_Listings_Submit::TIMER ] : '' ) ) {
			return 'lst_submit_fast';
		}
		$email = sanitize_email( ARNSMESU_Listings_Submit::input_text( $input, 'arnsmesu_lst_email' ) );
		if ( '' === $email || ! is_email( $email ) ) {
			// The same answer as for an address without listings.
			return 'lst_submit_link_sent';
		}
		$email_key = ARNSMESU_Site_Key::hash( 'listing-link-email', strtolower( $email ) );
		if ( ! ARNSMESU_Listings_Submit::rate_take( 'link-ip', ARNSMESU_Listings_Submit::ip_key(), self::RATE_LINK_IP, HOUR_IN_SECONDS ) || ! ARNSMESU_Listings_Submit::rate_take( 'link-email', $email_key, self::RATE_LINK_EMAIL, HOUR_IN_SECONDS ) ) {
			return 'lst_submit_rate';
		}
		$ids = get_posts(
			array(
				'post_type'              => array_keys( ARNSMESU_Listings::types() ),
				'post_status'            => self::STATUSES,
				'fields'                 => 'ids',
				'posts_per_page'         => self::LINK_MAX,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A visitor's own request, rate limited.
				'meta_key'               => ARNSMESU_Listings::META_GUEST_EMAIL,
				'meta_value'             => $email,
				// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$lines = array();
		$to    = '';
		foreach ( $ids as $id ) {
			$stored = (string) get_post_meta( (int) $id, ARNSMESU_Listings::META_GUEST_EMAIL, true );
			if ( strtolower( $stored ) !== strtolower( $email ) ) {
				continue;
			}
			$to  = $stored;
			$key = bin2hex( random_bytes( 32 ) );
			update_post_meta( (int) $id, ARNSMESU_Listings::META_GUEST_KEY, ARNSMESU_Listings::guest_key_hash( $key ) );
			$lines[] = wp_specialchars_decode( ARNSMESU_Listings_Render::title_text( (int) $id ), ENT_QUOTES );
			$lines[] = self::manage_url( (int) $id, $key, ARNSMESU_Listings_Submit::return_url( $input ) );
			$lines[] = '';
		}
		if ( '' !== $to ) {
			$body = array_merge(
				array(
					__( 'Hello,', 'arn-smart-site-utilities-for-elementor' ),
					'',
					__( 'Here are new links to manage the listings you posted with this address. The old links no longer work.', 'arn-smart-site-utilities-for-elementor' ),
					'',
				),
				$lines,
				array(
					__( 'If you did not ask for these links, you can ignore this e-mail; the new links are only in it.', 'arn-smart-site-utilities-for-elementor' ),
				)
			);
			ARNSMESU_Listings_Mail::send( $to, __( 'Links to manage your listings', 'arn-smart-site-utilities-for-elementor' ), implode( "\n", $body ), 'manage_link' );
		}
		return 'lst_submit_link_sent';
	}
}
