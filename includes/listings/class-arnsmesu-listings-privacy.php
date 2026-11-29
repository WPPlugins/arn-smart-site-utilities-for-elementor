<?php
/**
 * Listings (VDX-F-072 b): the personal data tools of the module (Tools → Export and
 * Erase Personal Data) and the one "Listings" entry it suggests for the privacy policy, with
 * the paragraphs of every part of the module (while the module runs).
 *
 * A hub: every part of the module that keeps personal data registers its exporter and
 * eraser with add() while arnsmesu/listings/boot runs (or earlier); they are listed as
 * "arnsmesu-listings-<key>". The core part "listings" exports the listings a person
 * posted (as a member or with the e-mail of a visitor's listing) and erases the e-mail
 * and the manage key of a visitor's listings; the listings themselves stay, as content.
 *
 * It starts on every request (parts.php "always"), so the data stays reachable while the
 * module is off. The core part looks at every built-in listing type and every status.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Privacy {

	/** Listings one export or erase page handles. */
	const PAGE = 50;

	/** @var array<string,array> Registered parts: key => label, exporter, eraser. */
	private static $parts = array();

	/**
	 * Registers the hub and the core part.
	 *
	 * @return void
	 */
	public static function boot() {
		self::add( 'listings', __( 'Listings', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'export' ), array( __CLASS__, 'erase' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		if ( is_admin() && ! wp_doing_ajax() ) {
			add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		}
	}

	/**
	 * Adds a part of the module that keeps personal data.
	 *
	 * @param string   $key      Short key, e.g. reports.
	 * @param string   $label    Name shown with the exported data.
	 * @param callable $exporter function( $email, $page ): array( data, done ) of WordPress's exporters.
	 * @param callable $eraser   function( $email, $page ): array( items_removed, items_retained, messages, done ).
	 * @return void
	 */
	public static function add( $key, $label, $exporter, $eraser ) {
		self::$parts[ sanitize_key( $key ) ] = array(
			'label'    => (string) $label,
			'exporter' => $exporter,
			'eraser'   => $eraser,
		);
	}

	/**
	 * wp_privacy_personal_data_exporters.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function exporters( $exporters ) {
		foreach ( self::$parts as $key => $part ) {
			$exporters[ 'arnsmesu-listings-' . $key ] = array(
				'exporter_friendly_name' => $part['label'],
				'callback'               => $part['exporter'],
			);
		}
		return $exporters;
	}

	/**
	 * wp_privacy_personal_data_erasers.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function erasers( $erasers ) {
		foreach ( self::$parts as $key => $part ) {
			$erasers[ 'arnsmesu-listings-' . $key ] = array(
				'eraser_friendly_name' => $part['label'],
				'callback'             => $part['eraser'],
			);
		}
		return $erasers;
	}

	/**
	 * Listings of a person, oldest first: posted with this visitor e-mail, or by the user
	 * with this e-mail.
	 *
	 * @param string $email E-mail.
	 * @param bool   $guest Only the visitor's listings (not the member's).
	 * @return int[]
	 */
	private static function listing_ids( $email, $guest ) {
		$base = array(
			'post_type'              => ARNSMESU_Listings::post_types(),
			'post_status'            => array_keys( get_post_stati() ),
			'fields'                 => 'ids',
			'posts_per_page'         => -1,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		$ids  = get_posts(
			array_merge(
				$base,
				array(
					// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- The personal data tools, on request of an administrator.
					'meta_key'   => ARNSMESU_Listings::META_GUEST_EMAIL,
					'meta_value' => $email,
					// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			)
		);
		$user = get_user_by( 'email', $email );
		if ( ! $guest && $user ) {
			$ids = array_merge( $ids, get_posts( array_merge( $base, array( 'author' => $user->ID ) ) ) );
		}
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Exporter of the core part: the listings of a person with their status, expiry,
	 * the visitor e-mail and the phone and e-mail fields of their profile's roles.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page, from 1.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$email = sanitize_email( $email );
		$page  = max( 1, (int) $page );
		$ids   = '' !== $email ? self::listing_ids( $email, false ) : array();
		$slice = array_slice( $ids, ( $page - 1 ) * self::PAGE, self::PAGE );
		$items = array();
		foreach ( $slice as $post_id ) {
			$post    = get_post( $post_id );
			$status  = get_post_status_object( $post->post_status );
			$profile = ARNSMESU_Listings::profile_of( $post->post_type );
			$data    = array(
				array(
					'name'  => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
					'value' => get_the_title( $post ),
				),
				array(
					'name'  => __( 'Address', 'arn-smart-site-utilities-for-elementor' ),
					'value' => get_permalink( $post ),
				),
				array(
					'name'  => __( 'Status', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $status ? $status->label : $post->post_status,
				),
			);
			$guest = (string) get_post_meta( $post_id, ARNSMESU_Listings::META_GUEST_EMAIL, true );
			if ( '' !== $guest ) {
				$data[] = array(
					'name'  => __( 'Contact e-mail', 'arn-smart-site-utilities-for-elementor' ),
					'value' => $guest,
				);
			}
			foreach ( array( 'phone', 'email' ) as $role ) {
				$key = null !== $profile ? $profile['roles'][ $role ] : '';
				if ( '' === $key ) {
					continue;
				}
				$value = ARNSMESU_Listings_Fields::text( $post_id, $key );
				if ( '' !== $value ) {
					$field  = ARNSMESU_Listings_Fields::definition( $post->post_type, $key );
					$data[] = array(
						'name'  => $field['label'],
						'value' => $value,
					);
				}
			}
			$expires = ARNSMESU_Listings_Expiry::expires( $post_id );
			if ( $expires > 0 ) {
				$data[] = array(
					'name'  => __( 'Expires', 'arn-smart-site-utilities-for-elementor' ),
					'value' => wp_date( get_option( 'date_format' ), $expires ),
				);
			}
			$items[] = array(
				'group_id'    => 'arnsmesu-listings',
				'group_label' => __( 'Listings', 'arn-smart-site-utilities-for-elementor' ),
				'item_id'     => 'arnsmesu-listing-' . $post_id,
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => count( $ids ) <= $page * self::PAGE,
		);
	}

	/**
	 * Eraser of the core part: removes the e-mail and the manage key of the visitor's
	 * listings with this e-mail. The listings stay; a member's listings stay with their
	 * author (an administrator deletes or reassigns them).
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page, from 1 (every call takes the next ones: erased rows leave the list).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		$email    = sanitize_email( $email );
		$ids      = '' !== $email ? self::listing_ids( $email, true ) : array();
		$slice    = array_slice( $ids, 0, self::PAGE );
		$removed  = false;
		$messages = array();
		foreach ( $slice as $post_id ) {
			delete_post_meta( $post_id, ARNSMESU_Listings::META_GUEST_EMAIL );
			delete_post_meta( $post_id, ARNSMESU_Listings::META_GUEST_KEY );
			$removed = true;
		}
		$user     = '' !== $email ? get_user_by( 'email', $email ) : false;
		$retained = false;
		if ( $user && count( $ids ) <= self::PAGE ) {
			$own = get_posts(
				array(
					'post_type'      => ARNSMESU_Listings::post_types(),
					'post_status'    => array_keys( get_post_stati() ),
					'author'         => $user->ID,
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'no_found_rows'  => true,
				)
			);
			if ( $own ) {
				$retained   = true;
				$messages[] = __( 'Listings posted by this user stay on the site as its content. Delete them or assign them to another user by hand when needed.', 'arn-smart-site-utilities-for-elementor' );
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => count( $ids ) <= self::PAGE,
		);
	}

	/**
	 * Suggests the module's one entry for the site's privacy policy, "Listings" (Settings →
	 * Privacy → Policy Guide), while the module runs: posting, contacting owners, maps, saved
	 * listings, reports and decisions, job applications.
	 *
	 * @return void
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || ! ARNSMESU_Listings::enabled() ) {
			return;
		}
		$paragraphs = array(
			__( 'Posting listings: when you post a listing, it is stored with your account, or with your e-mail address when you post without an account; we use that address to send you a private link to manage the listing, which works until you ask for a new one. The listing, its photos and the contact details you choose to show (for example a phone number) are shown with the listing. Location and camera data (such as GPS coordinates) are removed from the photos you upload. We send you e-mails about your listing, such as a reminder before it expires. To limit misuse we keep, for up to a day, a keyed hash of your network address (never the address itself) and the times of your last submissions.', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Contacting owners: a message sent from a listing goes by e-mail to its owner (or to the site, where the site answers), with your name, e-mail address, optional phone number and message, so they can reply to you. The site does not keep a copy of the message; it keeps the same short-lived hash of your network address to limit misuse.', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Maps: when you open a map of listings, your browser loads map images from the map tile server named on the map (OpenStreetMap by default), which receives your IP address. Where the map waits for a click, nothing is loaded before you ask for it.', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Saved and compared listings: visitors without an account keep them in their browser (local storage, or a cookie named arnsmesu_listing_lists for 180 days when storage is not available); the lists of signed-in users are stored with their account.', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Reports of listings: when you report a listing, we keep your report with the name and e-mail address you give (needed for a report of illegal content), your account when you are signed in, and a hash of your network address for one day to limit abuse. We use them to confirm your report, to tell you our decision and to handle a complaint you send about it. The owner of the listing does not learn who reported it.', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Decisions on listings: when we remove a listing, we keep the decision, its reasons, any appeal and any complaint with the listing and its owner, also after an erasure request, as long as the law asks us to keep a record of such decisions. Repeated removals can suspend posting for a time; for listings posted without an account we keep a keyed hash of the e-mail address (never the address itself) with the dates of the removals for that purpose.', 'arn-smart-site-utilities-for-elementor' ),
			__( 'Job applications: when you apply for a job, we keep your name, e-mail address, phone number, cover letter and résumé, and your account when you are signed in. The résumé is stored privately and only the people who handle applications can open it; it is never sent by e-mail. We use your application to consider you for the job and to tell you about its progress. Applications are kept until we delete them, for example when the job is deleted, or until you ask us to erase your data.', 'arn-smart-site-utilities-for-elementor' ),
		);
		$text = '';
		foreach ( $paragraphs as $paragraph ) {
			$text .= '<p>' . esc_html( $paragraph ) . '</p>';
		}
		wp_add_privacy_policy_content( __( 'Listings', 'arn-smart-site-utilities-for-elementor' ), wp_kses_post( $text ) );
	}
}
