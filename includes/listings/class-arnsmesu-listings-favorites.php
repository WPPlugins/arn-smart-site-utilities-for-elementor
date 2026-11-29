<?php
/**
 * Listings (VDX-F-072 b, package LF2): saved listings (favorites, every listing type whose
 * profile has "favorites") and the comparison list (types whose profile has "compare"; one
 * type at a time, at most the "compare_max" setting).
 *
 * Storage: a signed-in visitor's lists are user options (update_user_option(), per site)
 * OPTION_FAVORITES (at most MAX_FAVORITES IDs) and OPTION_COMPARE. A visitor without an
 * account keeps them in the browser (assets/js/listings.js: localStorage key
 * "arnsmesu_listing_lists", a cookie of the same name when storage is not available);
 * after signing in the script merges them into the user's lists once. A write re-reads the
 * stored list without the object cache and replaces it only while it is still that list
 * (update_user_meta() with the previous value), so two tabs never lose each other's change.
 *
 * REST (namespace arnsmesu/v1):
 *   POST /listings/lists    op add | remove | clear | merge; signed-in users only, with the
 *                           REST nonce (X-WP-Nonce); answers the user's lists.
 *   GET  /listings/lists    ids=1,2,3: cards of the published listings among them (the
 *                           favorites page of a visitor without an account).
 *   GET  /listings/compare  ids=1,2,3: the comparison table of the published listings among
 *                           them of the first listing's type.
 *
 * The personal data tools export and erase both lists (ARNSMESU_Listings_Privacy, part
 * "lists"); this part starts on every request for that ('always' in parts.php) and adds its
 * routes when the module runs (arnsmesu/listings/boot).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Favorites {

	/** User option of the saved listings. */
	const OPTION_FAVORITES = 'arnsmesu_listing_favorites';

	/** User option of the comparison list. */
	const OPTION_COMPARE = 'arnsmesu_listing_compare';

	/** Most saved listings. */
	const MAX_FAVORITES = 200;

	/** Browser storage key (and cookie name) of a visitor without an account. */
	const STORAGE_KEY = 'arnsmesu_listing_lists';

	/** Tries of a write that another request changed at the same time. */
	const TRIES = 3;

	/**
	 * Every request: the personal data part; the routes while the module runs.
	 *
	 * @return void
	 */
	public static function boot() {
		ARNSMESU_Listings_Privacy::add( 'lists', __( 'Saved and compared listings', 'arn-smart-site-utilities-for-elementor' ), array( __CLASS__, 'export' ), array( __CLASS__, 'erase' ) );
		add_action( 'arnsmesu/listings/boot', array( __CLASS__, 'start' ) );
	}

	/**
	 * arnsmesu/listings/boot: the REST routes.
	 *
	 * @return void
	 */
	public static function start() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/* Lists ------------------------------------------------------------------------------ */

	/**
	 * The stored lists of a user (none for 0).
	 *
	 * @param int  $user_id User ID.
	 * @param bool $fresh   Read past the object cache.
	 * @return array{favorites:int[],compare:int[]}
	 */
	public static function lists( $user_id, $fresh = false ) {
		$user_id = (int) $user_id;
		$lists   = array(
			'favorites' => array(),
			'compare'   => array(),
		);
		if ( $user_id < 1 ) {
			return $lists;
		}
		if ( $fresh ) {
			wp_cache_delete( $user_id, 'user_meta' );
		}
		$lists['favorites'] = ARNSMESU_Listings_Fields::id_list( get_user_option( self::OPTION_FAVORITES, $user_id ) );
		$lists['compare']   = ARNSMESU_Listings_Fields::id_list( get_user_option( self::OPTION_COMPARE, $user_id ) );
		return $lists;
	}

	/**
	 * The most listings the comparison holds (setting compare_max).
	 *
	 * @return int
	 */
	public static function compare_max() {
		$settings = ARNSMESU_Listings::settings();
		return max( 2, min( 4, (int) $settings['compare_max'] ) );
	}

	/**
	 * Whether a listing may be in a list: published, of an active type whose profile has the
	 * list's feature.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $list    favorites | compare.
	 * @return bool
	 */
	public static function allowed( $post_id, $list ) {
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
			return false;
		}
		$profile = ARNSMESU_Listings::profile( $post->post_type );
		return null !== $profile && ! empty( $profile[ 'compare' === $list ? 'compare' : 'favorites' ] );
	}

	/**
	 * The listings of a list that may stay in it, in order: favorites any allowed listing (at
	 * most MAX_FAVORITES, the newest kept), compare the allowed listings of the first one's type
	 * (at most compare_max()).
	 *
	 * @param int[]  $ids  IDs, oldest first.
	 * @param string $list favorites | compare.
	 * @return int[]
	 */
	public static function clean_list( array $ids, $list ) {
		$clean = array();
		$type  = '';
		foreach ( ARNSMESU_Listings_Fields::id_list( $ids ) as $id ) {
			if ( ! self::allowed( $id, $list ) ) {
				continue;
			}
			if ( 'compare' === $list ) {
				$post_type = (string) get_post_type( $id );
				$type      = '' === $type ? $post_type : $type;
				if ( $post_type !== $type ) {
					continue;
				}
			}
			$clean[] = $id;
		}
		if ( 'compare' === $list ) {
			return array_slice( $clean, 0, self::compare_max() );
		}
		return array_slice( $clean, -self::MAX_FAVORITES );
	}

	/**
	 * Changes a user's list: read past the cache, change, write only over the value read
	 * (retried when another request wrote in between).
	 *
	 * @param int      $user_id User ID.
	 * @param string   $list    favorites | compare.
	 * @param callable $change  function( int[] $ids ): int[]|WP_Error.
	 * @return int[]|WP_Error The stored list.
	 */
	private static function change( $user_id, $list, $change ) {
		global $wpdb;
		$option = 'compare' === $list ? self::OPTION_COMPARE : self::OPTION_FAVORITES;
		$key    = $wpdb->get_blog_prefix() . $option;
		for ( $try = 0; $try < self::TRIES; $try++ ) {
			wp_cache_delete( $user_id, 'user_meta' );
			$exists = metadata_exists( 'user', $user_id, $key );
			$stored = $exists ? get_user_meta( $user_id, $key, true ) : array();
			$old    = ARNSMESU_Listings_Fields::id_list( $stored );
			$new    = call_user_func( $change, $old );
			if ( is_wp_error( $new ) ) {
				return $new;
			}
			$new = array_values( array_map( 'intval', $new ) );
			if ( $new === $old && $exists ) {
				return $new;
			}
			if ( ! $exists ) {
				$written = false !== add_user_meta( $user_id, $key, $new, true );
			} elseif ( array() === $new ) {
				$written = delete_user_meta( $user_id, $key, $stored );
			} else {
				$written = update_user_meta( $user_id, $key, $new, $stored );
			}
			if ( $written ) {
				return $new;
			}
		}
		return new WP_Error( 'arnsmesu_lst_busy', __( 'Your list changed at the same time. Please try again.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 409 ) );
	}

	/**
	 * Adds a listing to a user's list.
	 *
	 * @param int    $user_id User ID.
	 * @param string $list    favorites | compare.
	 * @param int    $post_id Listing.
	 * @return int[]|WP_Error
	 */
	public static function add( $user_id, $list, $post_id ) {
		$post_id = (int) $post_id;
		if ( ! self::allowed( $post_id, $list ) ) {
			return new WP_Error( 'arnsmesu_lst_not_allowed', __( 'This listing cannot be added.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 400 ) );
		}
		return self::change(
			$user_id,
			$list,
			static function ( array $ids ) use ( $list, $post_id ) {
				if ( in_array( $post_id, $ids, true ) ) {
					return $ids;
				}
				$ids = self::clean_list( $ids, $list );
				if ( 'compare' === $list ) {
					if ( array() !== $ids && get_post_type( $ids[0] ) !== get_post_type( $post_id ) ) {
						return new WP_Error( 'arnsmesu_lst_compare_type', __( 'You can compare listings of one kind at a time. Clear the comparison first.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 409 ) );
					}
					if ( count( $ids ) >= self::compare_max() ) {
						return new WP_Error( 'arnsmesu_lst_compare_full', __( 'The comparison is full. Remove a listing first.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 409 ) );
					}
				} elseif ( count( $ids ) >= self::MAX_FAVORITES ) {
					return new WP_Error( 'arnsmesu_lst_list_full', __( 'Your saved listings are full. Remove one first.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 409 ) );
				}
				$ids[] = $post_id;
				return $ids;
			}
		);
	}

	/**
	 * Removes a listing from a user's list.
	 *
	 * @param int    $user_id User ID.
	 * @param string $list    favorites | compare.
	 * @param int    $post_id Listing.
	 * @return int[]|WP_Error
	 */
	public static function remove( $user_id, $list, $post_id ) {
		$post_id = (int) $post_id;
		return self::change(
			$user_id,
			$list,
			static function ( array $ids ) use ( $post_id ) {
				return array_values( array_diff( $ids, array( $post_id ) ) );
			}
		);
	}

	/**
	 * Merges the lists a visitor kept in the browser into the user's lists (after signing in).
	 *
	 * @param int   $user_id   User ID.
	 * @param int[] $favorites Browser favorites, oldest first.
	 * @param int[] $compare   Browser comparison.
	 * @return array{favorites:int[],compare:int[]}|WP_Error
	 */
	public static function merge( $user_id, array $favorites, array $compare ) {
		$results = array();
		foreach ( array(
			'favorites' => $favorites,
			'compare'   => $compare,
		) as $list => $incoming ) {
			$incoming = array_slice( ARNSMESU_Listings_Fields::id_list( $incoming ), 0, self::MAX_FAVORITES );
			$result   = self::change(
				$user_id,
				$list,
				static function ( array $ids ) use ( $list, $incoming ) {
					return self::clean_list( array_merge( $ids, array_diff( $incoming, $ids ) ), $list );
				}
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$results[ $list ] = $result;
		}
		return $results;
	}

	/* REST ---------------------------------------------------------------------------------- */

	/**
	 * rest_api_init: the routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		$namespace = ARNSMESU_Listings::rest_namespace();
		register_rest_route(
			$namespace,
			'/listings/lists',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'rest_update' ),
					'permission_callback' => array( __CLASS__, 'rest_can_store' ),
					'args'                => array(
						'op'        => array(
							'type'     => 'string',
							'enum'     => array( 'add', 'remove', 'clear', 'merge' ),
							'required' => true,
						),
						'list'      => array(
							'type'    => 'string',
							'enum'    => array( 'favorites', 'compare' ),
							'default' => 'favorites',
						),
						'id'        => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
						'favorites' => array(
							'type'    => 'array',
							'items'   => array(
								'type' => 'integer',
							),
							'default' => array(),
						),
						'compare'   => array(
							'type'    => 'array',
							'items'   => array(
								'type' => 'integer',
							),
							'default' => array(),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'rest_cards' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'ids' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);
		register_rest_route(
			$namespace,
			'/listings/compare',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_compare' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'ids' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Permission of POST /listings/lists: a signed-in user (the REST nonce makes the cookie count).
	 *
	 * @return true|WP_Error
	 */
	public static function rest_can_store() {
		if ( is_user_logged_in() ) {
			return true;
		}
		return new WP_Error( 'arnsmesu_lst_login', __( 'Sign in to keep your lists on this site.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 401 ) );
	}

	/**
	 * POST /listings/lists.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_update( WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$list    = (string) $request['list'];
		switch ( (string) $request['op'] ) {
			case 'add':
				$result = self::add( $user_id, $list, (int) $request['id'] );
				break;
			case 'remove':
				$result = self::remove( $user_id, $list, (int) $request['id'] );
				break;
			case 'clear':
				$result = self::change(
					$user_id,
					$list,
					static function () {
						return array();
					}
				);
				break;
			default:
				$result = self::merge( $user_id, (array) $request['favorites'], (array) $request['compare'] );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( self::lists( $user_id, true ) );
	}

	/**
	 * GET /listings/lists: cards of the published listings among the IDs (favorites of a
	 * visitor without an account), in the given order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_cards( WP_REST_Request $request ) {
		$ids   = array_slice( ARNSMESU_Listings_Fields::id_list( (string) $request['ids'] ), 0, self::MAX_FAVORITES );
		$posts = self::posts( $ids, 'favorites' );
		return rest_ensure_response(
			array(
				'ids'  => wp_list_pluck( $posts, 'ID' ),
				'html' => ARNSMESU_Listings_Render::grid(
					$posts,
					array(
						'lazy' => true,
					)
				),
			)
		);
	}

	/**
	 * GET /listings/compare: the comparison table of the listings among the IDs that may be
	 * compared, of the first one's type.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_compare( WP_REST_Request $request ) {
		$ids   = self::clean_list( array_slice( ARNSMESU_Listings_Fields::id_list( (string) $request['ids'] ), 0, self::MAX_FAVORITES ), 'compare' );
		$posts = self::posts( $ids, 'compare' );
		return rest_ensure_response(
			array(
				'ids'  => wp_list_pluck( $posts, 'ID' ),
				'html' => ARNSMESU_Listings_Render::compare_table( $posts ),
			)
		);
	}

	/**
	 * The posts of IDs that may be in a list, in the given order.
	 *
	 * @param int[]  $ids  IDs.
	 * @param string $list favorites | compare.
	 * @return WP_Post[]
	 */
	public static function posts( array $ids, $list ) {
		if ( array() === $ids ) {
			return array();
		}
		_prime_post_caches( $ids, false, false );
		$posts = array();
		foreach ( $ids as $id ) {
			if ( self::allowed( $id, $list ) ) {
				$posts[] = get_post( $id );
			}
		}
		return $posts;
	}

	/* Personal data ------------------------------------------------------------------------------ */

	/**
	 * Exporter: the saved and compared listings of the user with this e-mail.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		$user = get_user_by( 'email', (string) $email );
		$data = array();
		if ( $user ) {
			$lists  = self::lists( $user->ID, true );
			$labels = array(
				'favorites' => __( 'Saved listings', 'arn-smart-site-utilities-for-elementor' ),
				'compare'   => __( 'Compared listings', 'arn-smart-site-utilities-for-elementor' ),
			);
			$items  = array();
			foreach ( $lists as $list => $ids ) {
				if ( array() === $ids ) {
					continue;
				}
				$titles = array();
				foreach ( $ids as $id ) {
					/* translators: 1: listing title, 2: listing ID. */
					$titles[] = sprintf( __( '%1$s (ID %2$d)', 'arn-smart-site-utilities-for-elementor' ), get_the_title( $id ), $id );
				}
				$items[] = array(
					'name'  => $labels[ $list ],
					'value' => implode( ', ', $titles ),
				);
			}
			if ( array() !== $items ) {
				$data[] = array(
					'group_id'    => 'arnsmesu-listings-lists',
					'group_label' => __( 'Saved and compared listings', 'arn-smart-site-utilities-for-elementor' ),
					'item_id'     => 'arnsmesu-listings-lists-' . $user->ID,
					'data'        => $items,
				);
			}
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Eraser: deletes both lists of the user with this e-mail.
	 *
	 * @param string $email E-mail.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		$user    = get_user_by( 'email', (string) $email );
		$removed = false;
		if ( $user ) {
			foreach ( array( self::OPTION_FAVORITES, self::OPTION_COMPARE ) as $option ) {
				if ( false !== get_user_option( $option, $user->ID ) ) {
					$removed = delete_user_option( $user->ID, $option ) || $removed;
				}
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
