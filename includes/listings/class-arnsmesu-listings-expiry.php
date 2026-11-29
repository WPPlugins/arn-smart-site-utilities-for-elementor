<?php
/**
 * Listings (VDX-F-072 b): expiry of listings — the expiry date from the profile on the
 * first publication and on approval, the reminder before it, the move to the "Expired"
 * status, renewal and the daily cron batch.
 *
 * The daily event (CRON) exists only while a published listing has an expiry date:
 * set_expiry() plans it, run() removes it when nothing is left to do (also while the
 * module is off, so an event left behind goes). One run handles at most BATCH listings
 * within BUDGET seconds; when more are due, one follow-up run comes five minutes later.
 * The first visit of the page of a listing whose expiry has passed closes it, before the
 * daily event does (view(), VDX-F-099).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Expiry {

	/** UTC timestamp when the listing expires; absent: it never expires. */
	const META_EXPIRES = '_arnsmesu_lst_expires';

	/** UTC timestamp of the reminder of the current period. */
	const META_REMINDED = '_arnsmesu_lst_reminded';

	/** The daily cron event. */
	const CRON = 'arnsmesu_listings_expiry';

	/** Listings one run handles at most. */
	const BATCH = 100;

	/** Seconds one run may take. */
	const BUDGET = 20;

	/** Option (not autoloaded): UTC time of the last run, for the warning of the panel (stale()). */
	const LAST_RUN_OPTION = 'arnsmesu_listings_cron_last';

	/**
	 * Hooks while the module runs: the expiry on publication, in wp-admin the event
	 * planned again when a listing list is opened (after the plugin was turned off and on),
	 * on the front end the page of a listing past its expiry.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		if ( is_admin() ) {
			add_action( 'load-edit.php', array( __CLASS__, 'on_list_screen' ) );
		} else {
			add_action( 'template_redirect', array( __CLASS__, 'view' ) );
		}
	}

	/**
	 * template_redirect: the page of a published listing whose expiry has passed (WP-Cron did
	 * not run the daily event yet) closes it now (expire()), and the visitor is sent to the
	 * same address, where the expired listing is no longer public.
	 *
	 * @return void
	 */
	public static function view() {
		if ( ! is_singular() || is_preview() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || ! ARNSMESU_Listings::is_listing( $post ) ) {
			return;
		}
		$expires = self::expires( $post->ID );
		if ( $expires <= 0 || $expires > time() ) {
			return;
		}
		$url = (string) get_permalink( $post );
		if ( self::expire( $post->ID ) && wp_safe_redirect( $url, 302 ) ) {
			exit;
		}
	}

	/**
	 * transition_post_status: a listing that becomes published (first publication,
	 * approval, an editor publishing it again) gets an expiry date when it has none that
	 * lies ahead.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 * @return void
	 */
	public static function on_transition( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! ARNSMESU_Listings::is_listing( $post ) ) {
			return;
		}
		if ( self::expires( $post->ID ) <= time() ) {
			self::start( $post->ID );
		}
	}

	/**
	 * load-edit.php: the list of a listing type plans the event when it is missing and a
	 * listing has an expiry date.
	 *
	 * @return void
	 */
	public static function on_list_screen() {
		$screen = get_current_screen();
		if ( $screen && null !== ARNSMESU_Listings::profile( $screen->post_type ) ) {
			self::ensure_schedule();
		}
	}

	/**
	 * When a listing expires.
	 *
	 * @param int $post_id Post ID.
	 * @return int UTC timestamp; 0 when it never expires.
	 */
	public static function expires( $post_id ) {
		return (int) get_post_meta( (int) $post_id, self::META_EXPIRES, true );
	}

	/**
	 * Starts the expiry period of the listing's profile from now (none when the profile's
	 * "expiry days" is 0).
	 *
	 * @param int $post_id Post ID.
	 * @return int The new expiry; 0 when the listing never expires.
	 */
	public static function start( $post_id ) {
		$profile = ARNSMESU_Listings::profile( (string) get_post_type( $post_id ) );
		$days    = null !== $profile ? (int) $profile['expiry']['days'] : 0;
		if ( $days <= 0 ) {
			delete_post_meta( (int) $post_id, self::META_EXPIRES );
			delete_post_meta( (int) $post_id, self::META_REMINDED );
			return 0;
		}
		$expires = time() + $days * DAY_IN_SECONDS;
		self::set_expiry( $post_id, $expires );
		return $expires;
	}

	/**
	 * Sets the expiry date of a listing; a new period gets a new reminder. Plans the event.
	 *
	 * @param int $post_id Post ID.
	 * @param int $expires UTC timestamp.
	 * @return void
	 */
	public static function set_expiry( $post_id, $expires ) {
		update_post_meta( (int) $post_id, self::META_EXPIRES, (int) $expires );
		delete_post_meta( (int) $post_id, self::META_REMINDED );
		self::schedule();
	}

	/**
	 * Renews a listing by the profile's expiry days, from its expiry date or from now when
	 * that has passed; an expired listing is published again.
	 *
	 * @param int $post_id Post ID.
	 * @return true|WP_Error
	 */
	public static function renew( $post_id ) {
		$post    = get_post( (int) $post_id );
		$profile = $post instanceof WP_Post ? ARNSMESU_Listings::profile( $post->post_type ) : null;
		if ( null === $profile ) {
			return new WP_Error( 'arnsmesu_lst_not_listing', __( 'This is not a listing.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$days = (int) $profile['expiry']['days'];
		if ( empty( $profile['expiry']['renew'] ) || $days <= 0 ) {
			return new WP_Error( 'arnsmesu_lst_no_renew', __( 'Listings of this type cannot be renewed.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! in_array( $post->post_status, array( 'publish', ARNSMESU_Listings_Status::STATUS_EXPIRED ), true ) ) {
			return new WP_Error( 'arnsmesu_lst_not_live', __( 'Only published or expired listings can be renewed.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		self::set_expiry( $post->ID, max( time(), self::expires( $post->ID ) ) + $days * DAY_IN_SECONDS );
		if ( ARNSMESU_Listings_Status::STATUS_EXPIRED === $post->post_status ) {
			ARNSMESU_Listings_Status::set_post_status( $post->ID, 'publish' );
		}

		/**
		 * A listing was renewed.
		 *
		 * @param int $post_id Post ID.
		 */
		do_action( 'arnsmesu/listings/renewed', $post->ID );
		return true;
	}

	/* The cron event ----------------------------------------------------------- */

	/**
	 * Plans the daily event when it is not planned.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	/**
	 * Plans the event when it is missing and a published listing has an expiry date.
	 *
	 * @return void
	 */
	public static function ensure_schedule() {
		if ( ! wp_next_scheduled( self::CRON ) && self::has_work() ) {
			self::schedule();
		}
	}

	/**
	 * Whether WP-Cron has not run the planned daily event for more than 48 hours (listings
	 * then neither expire nor get their reminders).
	 *
	 * @return bool
	 */
	public static function stale() {
		$next = wp_next_scheduled( self::CRON );
		if ( ! $next ) {
			return false;
		}
		$last = (int) get_option( self::LAST_RUN_OPTION, 0 );
		// Never run: counted from the day before its first planned run.
		$since = $last > 0 ? $last : $next - DAY_IN_SECONDS;
		return time() - $since > 2 * DAY_IN_SECONDS;
	}

	/**
	 * Whether a published listing of an active type has an expiry date.
	 *
	 * @return bool
	 */
	public static function has_work() {
		$types = array_keys( ARNSMESU_Listings::types() );
		if ( ! $types ) {
			return false;
		}
		$ids = get_posts(
			array(
				'post_type'              => $types,
				'post_status'            => 'publish',
				'fields'                 => 'ids',
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One row, on the cron run and on admin screens only.
				'meta_key'               => self::META_EXPIRES,
			)
		);
		return array() !== $ids;
	}

	/**
	 * The cron batch: listings whose time ran out become "Expired", owners of listings
	 * that expire within the profile's reminder days get one e-mail per period. Listings
	 * with a state (sold …) get no reminder.
	 *
	 * @return void
	 */
	public static function run() {
		$types = ARNSMESU_Listings::types();
		if ( ! $types ) {
			wp_clear_scheduled_hook( self::CRON );
			return;
		}
		update_option( self::LAST_RUN_OPTION, time(), false );
		$started = microtime( true );
		$now     = time();
		$left    = self::BATCH;

		foreach ( self::due( array_keys( $types ), $now, $left ) as $post_id ) {
			if ( microtime( true ) - $started > self::BUDGET ) {
				break;
			}
			self::expire( $post_id );
			--$left;
		}
		foreach ( $types as $post_type => $profile ) {
			$days = (int) $profile['expiry']['remind'];
			if ( $left <= 0 || $days <= 0 || (int) $profile['expiry']['days'] <= 0 ) {
				continue;
			}
			foreach ( self::to_remind( $post_type, $now, $now + $days * DAY_IN_SECONDS, $left ) as $post_id ) {
				if ( microtime( true ) - $started > self::BUDGET ) {
					break;
				}
				self::remind( $post_id );
				--$left;
			}
		}

		if ( ! self::has_work() ) {
			wp_clear_scheduled_hook( self::CRON );
		} elseif ( $left <= 0 || microtime( true ) - $started > self::BUDGET ) {
			// More than one run can take: once more in five minutes.
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::CRON );
		}
	}

	/**
	 * Published listings whose expiry date has passed.
	 *
	 * @param string[] $types Post types.
	 * @param int      $now   UTC timestamp.
	 * @param int      $limit Most IDs.
	 * @return int[]
	 */
	private static function due( array $types, $now, $limit ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'              => $types,
					'post_status'            => 'publish',
					'fields'                 => 'ids',
					'posts_per_page'         => $limit,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The cron batch.
					'meta_query'             => array(
						array(
							'key'     => self::META_EXPIRES,
							'value'   => $now,
							'compare' => '<=',
							'type'    => 'NUMERIC',
						),
					),
				)
			)
		);
	}

	/**
	 * Published listings of a type that expire in the reminder window, without a reminder
	 * of this period and without a state.
	 *
	 * @param string $post_type Post type.
	 * @param int    $after     Expiry later than this (UTC).
	 * @param int    $before    Expiry not later than this (UTC).
	 * @param int    $limit     Most IDs.
	 * @return int[]
	 */
	private static function to_remind( $post_type, $after, $before, $limit ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'              => $post_type,
					'post_status'            => 'publish',
					'fields'                 => 'ids',
					'posts_per_page'         => $limit,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The cron batch.
					'meta_query'             => array(
						'relation' => 'AND',
						array(
							'key'     => self::META_EXPIRES,
							'value'   => array( $after + 1, $before ),
							'compare' => 'BETWEEN',
							'type'    => 'NUMERIC',
						),
						array(
							'key'     => self::META_REMINDED,
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => ARNSMESU_Listings_Status::META_STATE,
							'compare' => 'NOT EXISTS',
						),
					),
				)
			)
		);
	}

	/**
	 * Moves a listing to the "Expired" status.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether its status changed.
	 */
	private static function expire( $post_id ) {
		if ( ! ARNSMESU_Listings_Status::set_post_status( $post_id, ARNSMESU_Listings_Status::STATUS_EXPIRED ) ) {
			return false;
		}
		delete_post_meta( $post_id, self::META_REMINDED );

		/**
		 * A listing expired.
		 *
		 * @param int $post_id Post ID.
		 */
		do_action( 'arnsmesu/listings/expired', $post_id );
		return true;
	}

	/**
	 * E-mails the owner that the listing expires soon; marks the period as reminded
	 * also when no address is known, so the reminder is never tried again.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private static function remind( $post_id ) {
		update_post_meta( $post_id, self::META_REMINDED, time() );
		$to = ARNSMESU_Listings_Mail::owner_email( $post_id );
		if ( '' === $to ) {
			return;
		}
		$profile = ARNSMESU_Listings::profile( (string) get_post_type( $post_id ) );
		$title   = wp_specialchars_decode( get_the_title( $post_id ), ENT_QUOTES );
		$date    = wp_date( get_option( 'date_format' ), self::expires( $post_id ) );
		$lines   = array(
			__( 'Hello,', 'arn-smart-site-utilities-for-elementor' ),
			'',
			/* translators: 1: listing title, 2: date. */
			sprintf( __( 'Your listing "%1$s" expires on %2$s.', 'arn-smart-site-utilities-for-elementor' ), $title, $date ),
		);
		if ( ! empty( $profile['expiry']['renew'] ) ) {
			// A type with a listing fee renews an expired listing when its fee is paid again (ARNSMESU_Listings_Payments).
			$lines[] = ARNSMESU_Listings_Payments::charges( (string) get_post_type( $post_id ) )
				? __( 'Once it has expired, you can renew it from your listings page by paying its listing fee.', 'arn-smart-site-utilities-for-elementor' )
				: __( 'You can renew it from your listings page before then.', 'arn-smart-site-utilities-for-elementor' );
		}
		/**
		 * The address where the owner manages a listing (the owner's listings page); '' for none.
		 *
		 * @param string $url     Address.
		 * @param int    $post_id Post ID.
		 */
		$manage = (string) apply_filters( 'arnsmesu/listings/manage_url', '', $post_id );
		if ( '' !== $manage ) {
			$lines[] = '';
			/* translators: %s: address of the owner's listings page. */
			$lines[] = sprintf( __( 'Your listings: %s', 'arn-smart-site-utilities-for-elementor' ), esc_url_raw( $manage ) );
		}
		$lines[] = '';
		/* translators: %s: address of the listing. */
		$lines[] = sprintf( __( 'The listing: %s', 'arn-smart-site-utilities-for-elementor' ), get_permalink( $post_id ) );

		ARNSMESU_Listings_Mail::send(
			$to,
			/* translators: %s: listing title. */
			sprintf( __( 'Your listing "%s" expires soon', 'arn-smart-site-utilities-for-elementor' ), $title ),
			implode( "\n", $lines ),
			'expiry_reminder'
		);
	}
}
