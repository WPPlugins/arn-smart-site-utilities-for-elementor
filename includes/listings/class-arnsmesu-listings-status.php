<?php
/**
 * Listings (VDX-F-072 b): the post statuses of the module, the state of a listing
 * (sold, rented, reserved, under offer, filled) and its badge.
 *
 * The statuses are registered on every request, also while the module is off, so
 * expired and removed listings never vanish from the database's view. Their names
 * carry the plugin's prefix: WP Job Manager, Directorist and WPAdverts register a
 * bare "expired".
 *
 * A state is kept in its own meta (META_STATE). A type whose profile names a "state"
 * role field (re_status, av_status …) or a "filled" Yes/No field (jb_filled) keeps that
 * field in step: set_state() writes it, sync_from_fields() reads it after the field
 * editor saved.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Status {

	/** The listing's time ran out; it can be renewed. Not public. */
	const STATUS_EXPIRED = 'arnsmesu_expired';

	/** Taken down after a report; the owner sees the statement of reasons. Not public. */
	const STATUS_REMOVED = 'arnsmesu_removed';

	/** '' (available) or a state of STATES. */
	const META_STATE = '_arnsmesu_lst_state';

	/** UTC timestamp of the last change of the state. */
	const META_STATE_AT = '_arnsmesu_lst_state_at';

	/** The states a profile may allow. */
	const STATES = array( 'sold', 'rented', 'reserved', 'under_offer', 'filled' );

	/** States after which a listing goes offline after the profile's "sold_days". */
	const SALE_STATES = array( 'sold', 'rented' );

	/**
	 * Admin parts: the status and the state of a listing beside its title in the lists.
	 *
	 * @return void
	 */
	public static function boot() {
		add_filter( 'display_post_states', array( __CLASS__, 'post_states' ), 10, 2 );
	}

	/**
	 * Registers the statuses (ARNSMESU_Listings::boot(), every request).
	 *
	 * @return void
	 */
	public static function register() {
		register_post_status(
			self::STATUS_EXPIRED,
			array(
				'label'                     => _x( 'Expired', 'listing status', 'arn-smart-site-utilities-for-elementor' ),
				'public'                    => false,
				// Owners and editors may still preview it, like a draft.
				'protected'                 => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of listings. */
				'label_count'               => _n_noop( 'Expired <span class="count">(%s)</span>', 'Expired <span class="count">(%s)</span>', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		register_post_status(
			self::STATUS_REMOVED,
			array(
				'label'                     => _x( 'Removed', 'listing status', 'arn-smart-site-utilities-for-elementor' ),
				'public'                    => false,
				'protected'                 => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of listings. */
				'label_count'               => _n_noop( 'Removed <span class="count">(%s)</span>', 'Removed <span class="count">(%s)</span>', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	/**
	 * The states and their names.
	 *
	 * @return array<string,string>
	 */
	public static function states() {
		return array(
			'sold'        => __( 'Sold', 'arn-smart-site-utilities-for-elementor' ),
			'rented'      => __( 'Rented', 'arn-smart-site-utilities-for-elementor' ),
			'reserved'    => __( 'Reserved', 'arn-smart-site-utilities-for-elementor' ),
			'under_offer' => __( 'Under offer', 'arn-smart-site-utilities-for-elementor' ),
			'filled'      => __( 'Position filled', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The state of a listing.
	 *
	 * @param int $post_id Post ID.
	 * @return string '' (available) or a state of STATES.
	 */
	public static function state( $post_id ) {
		$state = (string) get_post_meta( (int) $post_id, self::META_STATE, true );
		return in_array( $state, self::STATES, true ) ? $state : '';
	}

	/**
	 * Changes the state of a listing: only to '' or a state its profile allows. Writes
	 * the mirror field of the profile, moves the expiry when the profile's "sold_days"
	 * takes a sold listing offline, and fires arnsmesu/listings/state.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $state   '' or a state.
	 * @return bool Whether the listing has this state now.
	 */
	public static function set_state( $post_id, $state ) {
		$post_id = (int) $post_id;
		$state   = (string) $state;
		$profile = ARNSMESU_Listings::profile( (string) get_post_type( $post_id ) );
		if ( null === $profile || ( '' !== $state && ! in_array( $state, $profile['states'], true ) ) ) {
			return false;
		}
		$old = self::state( $post_id );
		if ( $old === $state ) {
			return true;
		}

		if ( '' === $state ) {
			delete_post_meta( $post_id, self::META_STATE );
		} else {
			update_post_meta( $post_id, self::META_STATE, $state );
		}
		update_post_meta( $post_id, self::META_STATE_AT, time() );
		self::write_mirror( $post_id, $profile, $state );

		if ( $profile['sold_days'] > 0 ) {
			if ( in_array( $state, self::SALE_STATES, true ) ) {
				ARNSMESU_Listings_Expiry::set_expiry( $post_id, time() + (int) $profile['sold_days'] * DAY_IN_SECONDS );
			} elseif ( in_array( $old, self::SALE_STATES, true ) ) {
				// Back on sale: a new period of the profile's expiry (none when it never expires).
				ARNSMESU_Listings_Expiry::start( $post_id );
			}
		}

		/**
		 * The state of a listing changed.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $state   New state ('' available).
		 * @param string $old     Previous state.
		 */
		do_action( 'arnsmesu/listings/state', $post_id, $state, $old );
		return true;
	}

	/**
	 * Writes the profile's mirror fields for a state: the "state" role field takes the
	 * state when it is one of its choices ("available" for no state, when a sold-like
	 * value stood there); the "filled" Yes/No field is on while the state is "filled".
	 *
	 * @param int    $post_id Post ID.
	 * @param array  $profile Profile.
	 * @param string $state   New state.
	 * @return void
	 */
	private static function write_mirror( $post_id, array $profile, $state ) {
		$key   = $profile['roles']['state'];
		$field = '' !== $key ? ARNSMESU_Listings_Fields::definition( get_post_type( $post_id ), $key ) : null;
		if ( null !== $field ) {
			$choices = ARNSMESU_Listings_Fields::choice_values( $field );
			$current = (string) ARNSMESU_Listings_Fields::get( $post_id, $key );
			if ( '' !== $state && in_array( $state, $choices, true ) ) {
				update_post_meta( $post_id, $key, $state );
			} elseif ( '' === $state && in_array( $current, $profile['states'], true ) ) {
				update_post_meta( $post_id, $key, in_array( 'available', $choices, true ) ? 'available' : '' );
			}
		}
		$filled = $profile['roles']['filled'];
		if ( '' !== $filled && in_array( 'filled', $profile['states'], true ) ) {
			update_post_meta( $post_id, $filled, 'filled' === $state ? '1' : '' );
		}
	}

	/**
	 * Sets the state from the profile's mirror fields after they were edited (the field
	 * editor): a "state" role field value that is an allowed state, else no state; the
	 * "filled" Yes/No field for "filled".
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function sync_from_fields( $post_id ) {
		$profile = ARNSMESU_Listings::profile( (string) get_post_type( $post_id ) );
		if ( null === $profile ) {
			return;
		}
		$state = null;
		if ( '' !== $profile['roles']['filled'] && in_array( 'filled', $profile['states'], true ) ) {
			$state = '1' === ARNSMESU_Listings_Fields::get( $post_id, $profile['roles']['filled'] ) ? 'filled' : '';
		}
		if ( '' !== $profile['roles']['state'] ) {
			$value = (string) ARNSMESU_Listings_Fields::get( $post_id, $profile['roles']['state'] );
			$state = in_array( $value, $profile['states'], true ) ? $value : '';
		}
		if ( null !== $state && self::state( $post_id ) !== $state ) {
			self::set_state( $post_id, $state );
		}
	}

	/**
	 * The badge of a listing: its status when it is expired or removed, else its state.
	 *
	 * @param int $post_id Post ID.
	 * @return string Escaped HTML, '' for an available listing.
	 */
	public static function badge( $post_id ) {
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post ) {
			return '';
		}
		if ( self::STATUS_EXPIRED === $post->post_status ) {
			$key   = 'expired';
			$label = _x( 'Expired', 'listing status', 'arn-smart-site-utilities-for-elementor' );
		} elseif ( self::STATUS_REMOVED === $post->post_status ) {
			$key   = 'removed';
			$label = _x( 'Removed', 'listing status', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$key = self::state( $post->ID );
			if ( '' === $key ) {
				return '';
			}
			$states = self::states();
			$label  = $states[ $key ];
		}
		return '<span class="arnsmesu-lst-badge arnsmesu-lst-badge--' . esc_attr( str_replace( '_', '-', $key ) ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * display_post_states: "Expired", "Removed" and the state beside a listing's title in
	 * the admin lists (not in the list of that status itself).
	 *
	 * @param string[] $post_states States shown.
	 * @param WP_Post  $post        Post.
	 * @return string[]
	 */
	public static function post_states( $post_states, $post ) {
		if ( ! ARNSMESU_Listings::is_listing( $post ) ) {
			return $post_states;
		}
		$listed = get_query_var( 'post_status' );
		foreach ( array( self::STATUS_EXPIRED, self::STATUS_REMOVED ) as $status ) {
			if ( $status === $post->post_status && $status !== $listed ) {
				$post_states[ $status ] = get_post_status_object( $status )->label;
			}
		}
		$state = self::state( $post->ID );
		if ( '' !== $state ) {
			$states                            = self::states();
			$post_states['arnsmesu_lst_state'] = $states[ $state ];
		}
		return $post_states;
	}

	/**
	 * Changes the status of a listing without saving its other fields again (no content
	 * filter runs over the text an editor wrote), then fires the hooks WordPress fires
	 * for a saved post, as wp_publish_post() does.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $status  New status.
	 * @return bool Whether the status changed.
	 */
	public static function set_post_status( $post_id, $status ) {
		global $wpdb;
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post || $status === $post->post_status ) {
			return false;
		}
		$old = $post->post_status;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One column of one post; the cache is cleaned below.
		$wpdb->update( $wpdb->posts, array( 'post_status' => $status ), array( 'ID' => $post->ID ) );
		clean_post_cache( $post->ID );
		$post = get_post( $post->ID );

		wp_transition_post_status( $status, $old, $post );
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hooks of a saved post.
		do_action( "edit_post_{$post->post_type}", $post->ID, $post );
		do_action( 'edit_post', $post->ID, $post );
		do_action( "save_post_{$post->post_type}", $post->ID, $post, true );
		do_action( 'save_post', $post->ID, $post, true );
		do_action( 'wp_insert_post', $post->ID, $post, true );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		wp_after_insert_post( $post, true, null );
		return true;
	}
}
