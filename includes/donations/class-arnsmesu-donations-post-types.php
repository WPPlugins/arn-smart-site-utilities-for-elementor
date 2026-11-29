<?php
/**
 * Donations: the campaign content type and the campaign's fields (bilet-e/ONERI.md K21).
 *
 * - arnsmesu_campaign: the public campaign page (title, text, image, excerpt). Its fields are post
 *   meta (_arnvx_don_*): the goal, the end (local wall-clock time with the time zone; the form
 *   closes then, the page stays), up to six suggested amounts, whether the donor may type an
 *   amount, the least, most and preselected amount, the thank-you text.
 * - One campaign at a time (one_campaign()): while a campaign is published, another one is
 *   saved as a draft and its edit screen says why. A campaign already published (for example
 *   by ARN Smart Vendix, which takes many) is never unpublished.
 *
 * Totals and donations count on the campaign of the default language
 * (ARNSMESU_Multilingual::original_id()): a gift made on a translated page adds to the same goal,
 * and a translation is not a second campaign. Amounts, the goal and the end are read from that
 * post; the thank-you text from the translation.
 *
 * The name carries this plugin's prefix (WordPress.org's rule); ARN Smart Vendix keeps campaigns
 * under its own name and moves them over when it takes the module over. Posts are content:
 * uninstalling leaves them.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Post_Types {

	const POST_TYPE = 'arnsmesu_campaign';

	const META_GOAL     = '_arnvx_don_goal';
	const META_END      = '_arnvx_don_end';
	const META_TIMEZONE = '_arnvx_don_timezone';
	const META_AMOUNTS  = '_arnvx_don_amounts';
	const META_CUSTOM   = '_arnvx_don_custom';
	const META_MIN      = '_arnvx_don_min';
	const META_MAX      = '_arnvx_don_max';
	const META_DEFAULT  = '_arnvx_don_default';
	const META_THANKS   = '_arnvx_don_thanks';

	/** Most suggested amounts of a campaign. */
	const MAX_AMOUNTS = 6;

	/** The highest amount any donation may have (a typing mistake guard). */
	const HARD_MAX = 1000000;

	/** Transient prefix of the "saved as a draft" notice of a user. */
	const DRAFTED = 'arnsmesu_don_drafted_';

	/** @var array[] Campaigns read in this request, by original ID. */
	private static $campaigns = array();

	/**
	 * Registers the type (init, while the module is on).
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'        => array(
					'name'          => __( 'Campaigns', 'arn-smart-site-utilities-for-elementor' ),
					'singular_name' => __( 'Campaign', 'arn-smart-site-utilities-for-elementor' ),
					'add_new_item'  => __( 'Add New Campaign', 'arn-smart-site-utilities-for-elementor' ),
					'edit_item'     => __( 'Edit Campaign', 'arn-smart-site-utilities-for-elementor' ),
					'new_item'      => __( 'New Campaign', 'arn-smart-site-utilities-for-elementor' ),
					'view_item'     => __( 'View Campaign', 'arn-smart-site-utilities-for-elementor' ),
					'search_items'  => __( 'Search Campaigns', 'arn-smart-site-utilities-for-elementor' ),
					'not_found'     => __( 'No campaigns found.', 'arn-smart-site-utilities-for-elementor' ),
					'all_items'     => __( 'All Campaigns', 'arn-smart-site-utilities-for-elementor' ),
					'menu_name'     => __( 'Campaigns', 'arn-smart-site-utilities-for-elementor' ),
				),
				'public'        => true,
				'has_archive'   => 'campaigns',
				'rewrite'       => array(
					'slug'       => 'campaign',
					'with_front' => false,
				),
				'menu_icon'     => 'dashicons-heart',
				'menu_position' => 27,
				'supports'      => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions' ),
				'show_in_rest'  => true,
			)
		);
		// The addresses of the new type: once, for a manager, when they are missing from the stored rules.
		if ( is_admin() && current_user_can( 'manage_options' ) && ! self::rules_present() ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Admin hooks of the type (while the module is on).
	 *
	 * @return void
	 */
	public static function admin_init() {
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'one_campaign_notice' ) );
	}

	/**
	 * The "Raised" column of the campaign list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$columns['arnsmesu_don_raised'] = __( 'Raised', 'arn-smart-site-utilities-for-elementor' );
		return $columns;
	}

	/**
	 * A cell of the "Raised" column: raised of the goal, from the totals table.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Campaign.
	 * @return void
	 */
	public static function column( $column, $post_id ) {
		if ( 'arnsmesu_don_raised' !== $column ) {
			return;
		}
		$campaign = self::campaign( $post_id );
		$totals   = ARNSMESU_Donations_Totals::get( $campaign['id'] );
		echo esc_html( ARNSMESU_Donations::money( $totals['raised'] ) );
		if ( $campaign['goal'] > 0 ) {
			/* translators: %s: campaign goal. */
			echo '<br><span class="description">' . esc_html( sprintf( __( 'of %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations::money( $campaign['goal'] ) ) ) . '</span>';
		}
	}

	/**
	 * Whether the stored rewrite rules know the campaign addresses.
	 *
	 * @return bool
	 */
	private static function rules_present() {
		$rules = get_option( 'rewrite_rules' );
		if ( ! is_array( $rules ) ) {
			return true;
		}
		foreach ( $rules as $query ) {
			if ( false !== strpos( (string) $query, 'post_type=' . self::POST_TYPE ) || false !== strpos( (string) $query, self::POST_TYPE . '=' ) ) {
				return true;
			}
		}
		return false;
	}

	/* One campaign at a time ---------------------------------------------------------------- */

	/**
	 * wp_insert_post_data: a campaign that would be published (or scheduled) while another
	 * campaign is published is saved as a draft (the editor, the REST API and code alike).
	 *
	 * @param array $data    Post data about to be saved.
	 * @param array $postarr The data given to wp_insert_post().
	 * @return array
	 */
	public static function one_campaign( $data, $postarr ) {
		if ( ! is_array( $data ) || ! isset( $data['post_type'], $data['post_status'] ) || self::POST_TYPE !== $data['post_type'] || ! in_array( $data['post_status'], array( 'publish', 'future' ), true ) ) {
			return $data;
		}
		$id = is_array( $postarr ) && isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		if ( self::other_published( $id ) > 0 ) {
			$data['post_status'] = 'draft';
			set_transient( self::DRAFTED . get_current_user_id(), 1, MINUTE_IN_SECONDS );
		}
		return $data;
	}

	/**
	 * Another published or scheduled campaign than this one (and than its translations).
	 *
	 * @param int $post_id Campaign (0 for a new one).
	 * @return int The other campaign, 0 for none.
	 */
	public static function other_published( $post_id ) {
		$post_id  = (int) $post_id;
		$original = $post_id > 0 ? self::original_id( $post_id ) : 0;
		// get_posts() runs without query filters by default, so every language counts.
		$others = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => array( 'publish', 'future' ),
				'numberposts' => 50,
				'fields'      => 'ids',
				'exclude'     => $post_id > 0 ? array( $post_id ) : array(),
			)
		);
		foreach ( $others as $other ) {
			if ( $original > 0 && self::original_id( (int) $other ) === $original ) {
				continue;
			}
			return (int) $other;
		}
		return 0;
	}

	/**
	 * admin_notices: on a campaign's edit screen, why it was saved as a draft, or that it cannot
	 * be published while another campaign is.
	 *
	 * @return void
	 */
	public static function one_campaign_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		$key     = self::DRAFTED . get_current_user_id();
		$drafted = (bool) get_transient( $key );
		$post    = get_post();
		$blocked = $post instanceof WP_Post && ! in_array( $post->post_status, array( 'publish', 'future' ), true ) && self::other_published( (int) $post->ID ) > 0;
		if ( ! $drafted && ! $blocked ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'This edition takes donations for one campaign at a time: while another campaign is published, this one stays a draft. Unpublish or end the other campaign first, then publish this one.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
	}

	/* Reading a campaign -------------------------------------------------------------------- */

	/**
	 * The campaign of the default language of a post.
	 *
	 * @param int $post_id Campaign (any language).
	 * @return int
	 */
	public static function original_id( $post_id ) {
		return ARNSMESU_Multilingual::original_id( (int) $post_id, self::POST_TYPE );
	}

	/**
	 * A campaign's fields as the form and the checks use them, read from the post of the default
	 * language (cached for the request).
	 *
	 * @param int  $post_id Campaign (any language).
	 * @param bool $fresh   Read past this request's copy.
	 * @return array id (original), post (the given post), goal, end_utc ('' for none), amounts
	 *               (float[]), custom, min, max (0: none), default, thanks (from the given post).
	 */
	public static function campaign( $post_id, $fresh = false ) {
		$post_id  = (int) $post_id;
		$original = self::original_id( $post_id );
		if ( $fresh || ! isset( self::$campaigns[ $original ] ) ) {
			$meta     = static function ( $key ) use ( $original ) {
				return get_post_meta( $original, $key, true );
			};
			$decimals = ARNSMESU_Donations::decimals();
			$amounts  = array();
			foreach ( (array) $meta( self::META_AMOUNTS ) as $amount ) {
				if ( is_numeric( $amount ) && (float) $amount > 0 && count( $amounts ) < self::MAX_AMOUNTS ) {
					$amounts[] = round( (float) $amount, $decimals );
				}
			}
			$amounts = array_values( array_unique( $amounts, SORT_REGULAR ) );
			$custom  = '' === (string) $meta( self::META_CUSTOM ) ? true : '1' === (string) $meta( self::META_CUSTOM );

			self::$campaigns[ $original ] = array(
				'id'      => $original,
				'goal'    => max( 0.0, round( (float) $meta( self::META_GOAL ), $decimals ) ),
				'end_utc' => self::end_utc( (string) $meta( self::META_END ), (string) $meta( self::META_TIMEZONE ) ),
				'amounts' => $amounts,
				// Without suggested amounts the donor always types one.
				'custom'  => $custom || ! $amounts,
				'min'     => max( 0.0, round( (float) $meta( self::META_MIN ), $decimals ) ),
				'max'     => max( 0.0, round( (float) $meta( self::META_MAX ), $decimals ) ),
				'default' => max( 0.0, round( (float) $meta( self::META_DEFAULT ), $decimals ) ),
			);
		}
		$campaign           = self::$campaigns[ $original ];
		$campaign['post']   = $post_id;
		$campaign['thanks'] = (string) get_post_meta( $post_id, self::META_THANKS, true );
		return $campaign;
	}

	/**
	 * Forgets this request's copies of the campaigns (after a save).
	 *
	 * @return void
	 */
	public static function forget() {
		self::$campaigns = array();
	}

	/**
	 * Whether a post is a campaign others can see.
	 *
	 * @param int $post_id Post.
	 * @return bool
	 */
	public static function is_public( $post_id ) {
		$post = get_post( (int) $post_id );
		return $post instanceof WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status && '' === (string) $post->post_password;
	}

	/**
	 * Whether a campaign takes donations now: public and not ended.
	 *
	 * @param int $post_id Campaign (any language).
	 * @return true|WP_Error
	 */
	public static function open( $post_id ) {
		if ( ! self::is_public( $post_id ) || ! self::is_public( self::original_id( $post_id ) ) ) {
			return new WP_Error( 'donations_campaign', __( 'This campaign does not take donations.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$campaign = self::campaign( $post_id );
		if ( '' !== $campaign['end_utc'] && strtotime( $campaign['end_utc'] . ' UTC' ) <= time() ) {
			return new WP_Error( 'donations_ended', __( 'This campaign has ended. Thank you for your support.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return true;
	}

	/**
	 * The end of a campaign in UTC.
	 *
	 * @param string $local Local wall-clock time (Y-m-d H:i).
	 * @param string $zone  IANA time zone ('' for the site's).
	 * @return string Y-m-d H:i:s, '' for none.
	 */
	public static function end_utc( $local, $zone ) {
		$local = trim( str_replace( 'T', ' ', $local ) );
		if ( '' === $local ) {
			return '';
		}
		try {
			$tz   = '' !== $zone ? new DateTimeZone( $zone ) : wp_timezone();
			$date = new DateTimeImmutable( $local, $tz );
		} catch ( Exception $e ) {
			return '';
		}
		return $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * The campaign's title in the current language.
	 *
	 * @param int $campaign_id Campaign (original).
	 * @return string Plain text.
	 */
	public static function title( $campaign_id ) {
		$id = ARNSMESU_Multilingual::object_id( (int) $campaign_id, self::POST_TYPE );
		return $id > 0 ? wp_strip_all_tags( get_the_title( $id ) ) : '';
	}
}
