<?php
/**
 * Listings (VDX-F-072 b, package LF3): approving submitted listings in wp-admin — the number
 * of waiting listings on each listing type's menu, the row actions Approve and Reject (with a
 * reason the owner reads) on waiting listings, and the owner's e-mails.
 *
 * Only users who may edit others' posts moderate (and only listings they may edit). Approve is
 * a link with a nonce (admin-post.php?action=arnsmesu_listing_approve); Reject opens a small
 * screen for the reason (a hidden page under the type's menu) that posts to
 * admin-post.php?action=arnsmesu_listing_reject. A rejected listing goes back to "Draft" with
 * the reason (ARNSMESU_Listings::META_REJECT_REASON), which the owner sees on the listings
 * page; the owner can change it and send it again.
 *
 * A listing that goes from "Pending" to "Published" — by Approve, the editor's Publish button
 * or any other way — fires arnsmesu/listings/approved ( $post_id ) and the owner gets an
 * e-mail; Reject fires arnsmesu/listings/rejected ( $post_id, $reason ).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Moderation {

	/** admin-post action of Approve. */
	const APPROVE = 'arnsmesu_listing_approve';

	/** admin-post action of Reject. */
	const REJECT = 'arnsmesu_listing_reject';

	/** Hidden admin page of the rejection reason. */
	const REJECT_PAGE = 'arnsmesu-lst-reject';

	/** Request argument of the result notice on the list. */
	const RESULT_ARG = 'arnsmesu_lst_moderated';

	/** Longest reason. */
	const REASON_MAX = 1000;

	/**
	 * Active part: the approval hook everywhere (the block editor saves through REST), the
	 * screens and handlers in wp-admin.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_post_' . self::APPROVE, array( __CLASS__, 'handle_approve' ) );
		add_action( 'admin_post_' . self::REJECT, array( __CLASS__, 'handle_reject' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * Whether the current user moderates a listing.
	 *
	 * @param WP_Post $post Listing.
	 * @return bool
	 */
	public static function can_moderate( WP_Post $post ) {
		return current_user_can( 'edit_others_posts' ) && current_user_can( 'edit_post', $post->ID );
	}

	/* Approval ------------------------------------------------------------------------------ */

	/**
	 * transition_post_status: a waiting listing was published.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 * @return void
	 */
	public static function on_transition( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'pending' !== $old_status || ! ARNSMESU_Listings::is_listing( $post ) ) {
			return;
		}
		delete_post_meta( $post->ID, ARNSMESU_Listings::META_REJECT_REASON );
		$title = wp_specialchars_decode( ARNSMESU_Listings_Render::title_text( $post ), ENT_QUOTES );
		self::mail_owner(
			$post->ID,
			/* translators: %s: listing title. */
			sprintf( __( 'Your listing "%s" is published', 'arn-smart-site-utilities-for-elementor' ), $title ),
			array(
				/* translators: %s: listing title. */
				sprintf( __( 'Your listing "%s" was approved and is published now.', 'arn-smart-site-utilities-for-elementor' ), $title ),
				'',
				/* translators: %s: address of the listing. */
				sprintf( __( 'See it here: %s', 'arn-smart-site-utilities-for-elementor' ), get_permalink( $post ) ),
			),
			'approved'
		);

		/**
		 * A waiting listing was approved (published).
		 *
		 * @param int $post_id Listing.
		 */
		do_action( 'arnsmesu/listings/approved', $post->ID );
	}

	/**
	 * Approves a waiting listing.
	 *
	 * @param int $post_id Listing.
	 * @return true|WP_Error
	 */
	public static function approve( $post_id ) {
		$post = self::waiting( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		wp_publish_post( $post );
		return 'publish' === get_post_status( $post->ID ) ? true : new WP_Error( 'arnsmesu_lst_moderation', __( 'The listing could not be published.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * Rejects a waiting listing: back to draft with the reason; the owner gets an e-mail.
	 *
	 * @param int    $post_id Listing.
	 * @param string $reason  Reason the owner reads.
	 * @return true|WP_Error
	 */
	public static function reject( $post_id, $reason ) {
		$post = self::waiting( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$reason = trim( sanitize_textarea_field( (string) $reason ) );
		if ( '' === $reason ) {
			return new WP_Error( 'arnsmesu_lst_reason', __( 'Write the reason the owner reads.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ARNSMESU_Listings_Submit::length( $reason ) > self::REASON_MAX ) {
			$reason = function_exists( 'mb_substr' ) ? mb_substr( $reason, 0, self::REASON_MAX, 'UTF-8' ) : substr( $reason, 0, self::REASON_MAX );
		}
		update_post_meta( $post->ID, ARNSMESU_Listings::META_REJECT_REASON, wp_slash( $reason ) );
		ARNSMESU_Listings_Status::set_post_status( $post->ID, 'draft' );

		$title = wp_specialchars_decode( ARNSMESU_Listings_Render::title_text( $post ), ENT_QUOTES );
		$lines = array(
			/* translators: %s: listing title. */
			sprintf( __( 'Your listing "%s" was not approved.', 'arn-smart-site-utilities-for-elementor' ), $title ),
			'',
			__( 'Reason:', 'arn-smart-site-utilities-for-elementor' ),
			$reason,
		);
		$page = ARNSMESU_Listings_Dashboard::page_url( 'dashboard' );
		if ( '' !== $page ) {
			$lines[] = '';
			/* translators: %s: address of the owner's listings page. */
			$lines[] = sprintf( __( 'You can change the listing and send it again from your listings: %s', 'arn-smart-site-utilities-for-elementor' ), $page );
		}
		self::mail_owner(
			$post->ID,
			/* translators: %s: listing title. */
			sprintf( __( 'Your listing "%s" was not approved', 'arn-smart-site-utilities-for-elementor' ), $title ),
			$lines,
			'rejected'
		);

		/**
		 * A waiting listing was rejected.
		 *
		 * @param int    $post_id Listing.
		 * @param string $reason  Reason.
		 */
		do_action( 'arnsmesu/listings/rejected', $post->ID, $reason );
		return true;
	}

	/**
	 * A waiting listing the current user may moderate.
	 *
	 * @param int $post_id Listing.
	 * @return WP_Post|WP_Error
	 */
	private static function waiting( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post || ! ARNSMESU_Listings::is_listing( $post ) || ! self::can_moderate( $post ) ) {
			return new WP_Error( 'arnsmesu_lst_moderation', __( 'You cannot moderate this listing.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'pending' !== $post->post_status ) {
			return new WP_Error( 'arnsmesu_lst_moderation', __( 'This listing is not waiting for approval.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return $post;
	}

	/**
	 * An e-mail to a listing's owner (the visitor's address for a visitor's listing).
	 *
	 * @param int      $post_id Listing.
	 * @param string   $subject Subject.
	 * @param string[] $lines   Lines of the text.
	 * @param string   $context approved | rejected.
	 * @return void
	 */
	private static function mail_owner( $post_id, $subject, array $lines, $context ) {
		$to = ARNSMESU_Listings_Mail::owner_email( $post_id );
		if ( '' === $to ) {
			return;
		}
		array_unshift( $lines, __( 'Hello,', 'arn-smart-site-utilities-for-elementor' ), '' );
		ARNSMESU_Listings_Mail::send( $to, $subject, implode( "\n", $lines ), 'moderation_' . $context );
	}

	/* Admin screens ---------------------------------------------------------------------------- */

	/**
	 * admin_menu (late): the number of waiting listings on each type's menu, and the hidden
	 * reason page under it.
	 *
	 * @return void
	 */
	public static function menu() {
		global $menu, $submenu;
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}
		$parents = array();
		foreach ( array_keys( ARNSMESU_Listings::types() ) as $post_type ) {
			$slug    = 'edit.php?post_type=' . $post_type;
			$counts  = wp_count_posts( $post_type );
			$pending = isset( $counts->pending ) ? (int) $counts->pending : 0;
			$parent  = self::menu_parent( $post_type );
			if ( $pending > 0 ) {
				$bubble = ' <span class="awaiting-mod count-' . $pending . '"><span class="pending-count" aria-hidden="true">' . number_format_i18n( $pending ) . '</span><span class="screen-reader-text">'
					/* translators: %s: number of listings. */
					. esc_html( sprintf( _n( '%s listing waiting for approval', '%s listings waiting for approval', $pending, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $pending ) ) )
					. '</span></span>';
				foreach ( (array) $menu as $index => $item ) {
					if ( isset( $item[2] ) && $slug === $item[2] ) {
						$menu[ $index ][0] .= $bubble; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The number beside the menu title, as WordPress does for comments.
					}
				}
				if ( $parent !== $slug && isset( $submenu[ $parent ] ) ) {
					foreach ( $submenu[ $parent ] as $index => $item ) {
						if ( isset( $item[2] ) && $slug === $item[2] ) {
							$submenu[ $parent ][ $index ][0] .= $bubble; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- See above.
						}
					}
				}
			}
			$parents[ $parent ] = true;
		}
		foreach ( array_keys( $parents ) as $parent ) {
			add_submenu_page( $parent, __( 'Reject listing', 'arn-smart-site-utilities-for-elementor' ), __( 'Reject listing', 'arn-smart-site-utilities-for-elementor' ), 'edit_others_posts', self::REJECT_PAGE, array( __CLASS__, 'reject_page' ) );
			remove_submenu_page( $parent, self::REJECT_PAGE );
		}
	}

	/**
	 * The menu a type's screens are under: its own, or the menu of the type it is listed
	 * under while that type is on (agents under properties).
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	private static function menu_parent( $post_type ) {
		$definition = ARNSMESU_Listings::definition( $post_type );
		$under      = null !== $definition ? (string) $definition['post_type']['menu'] : '';
		if ( '' !== $under && null !== ARNSMESU_Listings::profile( $under ) ) {
			return 'edit.php?post_type=' . $under;
		}
		return 'edit.php?post_type=' . $post_type;
	}

	/**
	 * post_row_actions: Approve and Reject on a waiting listing.
	 *
	 * @param string[] $actions Row actions.
	 * @param WP_Post  $post    Post.
	 * @return string[]
	 */
	public static function row_actions( $actions, $post ) {
		if ( ! $post instanceof WP_Post || 'pending' !== $post->post_status || ! ARNSMESU_Listings::is_listing( $post ) || ! self::can_moderate( $post ) ) {
			return $actions;
		}
		$title   = ARNSMESU_Listings_Render::title_text( $post );
		$approve = wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::APPROVE,
					'post'   => $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			self::APPROVE . '|' . $post->ID
		);
		$reject  = add_query_arg(
			array(
				'page' => self::REJECT_PAGE,
				'post' => $post->ID,
			),
			admin_url( self::menu_parent( $post->post_type ) )
		);
		/* translators: %s: listing title. */
		$actions['arnsmesu_approve'] = '<a href="' . esc_url( $approve ) . '" aria-label="' . esc_attr( sprintf( __( 'Approve “%s”', 'arn-smart-site-utilities-for-elementor' ), $title ) ) . '">' . esc_html__( 'Approve', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		/* translators: %s: listing title. */
		$actions['arnsmesu_reject'] = '<a href="' . esc_url( $reject ) . '" aria-label="' . esc_attr( sprintf( __( 'Reject “%s”', 'arn-smart-site-utilities-for-elementor' ), $title ) ) . '">' . esc_html__( 'Reject', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		return $actions;
	}

	/**
	 * The hidden page with the rejection reason form.
	 *
	 * @return void
	 */
	public static function reject_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shows a form; the form has its own nonce.
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		$post    = self::waiting( $post_id );
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Reject listing', 'arn-smart-site-utilities-for-elementor' ) . '</h1>';
		if ( is_wp_error( $post ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $post->get_error_message() ) . '</p></div></div>';
			return;
		}
		$back = admin_url( 'edit.php?post_status=pending&post_type=' . $post->post_type );
		echo '<p>';
		/* translators: %s: listing title. */
		echo esc_html( sprintf( __( 'The listing “%s” goes back to its owner as a draft. Its owner reads the reason below in an e-mail and on the listings page.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Listings_Render::title_text( $post ) ) );
		echo '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::REJECT ) . '">';
		echo '<input type="hidden" name="post" value="' . esc_attr( (string) $post->ID ) . '">';
		wp_nonce_field( self::REJECT . '|' . $post->ID );
		echo '<p><label for="arnsmesu-lst-reason"><strong>' . esc_html__( 'Reason', 'arn-smart-site-utilities-for-elementor' ) . '</strong></label></p>';
		echo '<p><textarea id="arnsmesu-lst-reason" name="reason" class="large-text" rows="5" maxlength="' . esc_attr( (string) self::REASON_MAX ) . '" required></textarea></p>';
		echo '<p>';
		submit_button( __( 'Reject listing', 'arn-smart-site-utilities-for-elementor' ), 'primary', 'submit', false );
		echo ' <a class="button" href="' . esc_url( $back ) . '">' . esc_html__( 'Cancel', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		echo '</p></form></div>';
	}

	/**
	 * admin-post.php?action=arnsmesu_listing_approve.
	 *
	 * @return void
	 */
	public static function handle_approve() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce of this listing is checked on the next line.
		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0;
		check_admin_referer( self::APPROVE . '|' . $post_id );
		$result = self::approve( $post_id );
		self::back( $post_id, true === $result ? 'approved' : 'failed' );
	}

	/**
	 * admin-post.php?action=arnsmesu_listing_reject.
	 *
	 * @return void
	 */
	public static function handle_reject() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce of this listing is checked on the next line.
		$post_id = isset( $_POST['post'] ) ? absint( wp_unslash( $_POST['post'] ) ) : 0;
		check_admin_referer( self::REJECT . '|' . $post_id );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reject() cleans the reason.
		$reason = isset( $_POST['reason'] ) && is_string( $_POST['reason'] ) ? wp_unslash( $_POST['reason'] ) : '';
		$result = self::reject( $post_id, $reason );
		self::back( $post_id, true === $result ? 'rejected' : 'failed' );
	}

	/**
	 * Back to the waiting listings of the type with the result.
	 *
	 * @param int    $post_id Listing.
	 * @param string $result  approved | rejected | failed.
	 * @return void
	 */
	private static function back( $post_id, $result ) {
		$post_type = (string) get_post_type( $post_id );
		$url       = admin_url( 'edit.php' );
		if ( '' !== $post_type ) {
			$url = add_query_arg(
				array(
					'post_type'   => $post_type,
					'post_status' => 'pending',
				),
				$url
			);
		}
		wp_safe_redirect( add_query_arg( self::RESULT_ARG, $result, $url ) );
		exit;
	}

	/**
	 * admin_notices: the result of Approve or Reject on the list.
	 *
	 * @return void
	 */
	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A display argument.
		$result = isset( $_GET[ self::RESULT_ARG ] ) && is_string( $_GET[ self::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::RESULT_ARG ] ) ) : '';
		$texts  = array(
			'approved' => __( 'The listing was approved and published. Its owner got an e-mail.', 'arn-smart-site-utilities-for-elementor' ),
			'rejected' => __( 'The listing was rejected and went back to its owner as a draft. Its owner got an e-mail with the reason.', 'arn-smart-site-utilities-for-elementor' ),
			'failed'   => __( 'The listing could not be changed. It may have been changed by someone else.', 'arn-smart-site-utilities-for-elementor' ),
		);
		if ( ! isset( $texts[ $result ] ) ) {
			return;
		}
		$class = 'failed' === $result ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $texts[ $result ] ) . '</p></div>';
	}
}
