<?php
/**
 * Listings (VDX-F-072 b): the listing demos of the setup wizard — the listings writer of the
 * demo installer (includes/listings/demo/writer.php; the installer is ARNSMESU_Setup_Demo).
 *
 * The listing site types (includes/setup-types/classifieds.php, real-estate.php,
 * auto-marine.php, jobs.php and their variants) run the installer's demo steps. The installer
 * makes the terms, records, images, pages and menus; this writer adds what belongs to the
 * listings module: the module and the demo's built-in types turned on with the switches of
 * the features the site owner chose, the fields of the types and their stored form, the
 * owner of the sample listings, the module meta of each record (here), the listings widgets
 * and forms of the pages (ARNSMESU_Listings_Demo_Pages) and the module's part of Undo setup.
 *
 * Settings are written like the settings screen writes them, through the module's own
 * sanitizer (ARNSMESU_Listings_Admin::sanitize()), in one write of arnsmesu_settings; Undo
 * setup puts the whole option back. A type the site has turned on already keeps its settings.
 * A type the demo turned on stays on after Undo setup while the site has posts of it that the
 * demo did not make (the owner's own listings would disappear with it); the administrator
 * who undid the setup is told once (KEPT_OPTION).
 *
 * As a part of the module (parts.php, 'always') it starts the installer's wp-admin hooks:
 * Undo setup of a demo and the "Demo images" screen of an installed demo.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Demo {

	/** Value of the source meta on a demo record. */
	const SOURCE = 'demo';

	/** Post types members post from the site (feature listing_submit), with reports. */
	const SUBMIT_TYPES = array( 'cl_listing' );

	/** Post types visitors save. */
	const MAIN_TYPES = array( 'cl_listing', 're_property', 're_unit', 'av_vehicle', 'jb_job' );

	/** User option: the listing types Undo setup kept on, for the notice to the user who undid it (shown once). */
	const KEPT_OPTION = 'arnsmesu_listing_demo_kept';

	/* Start --------------------------------------------------------------------------- */

	/**
	 * Part of the listings module (parts.php, 'always'): the installer's wp-admin hooks, also
	 * while the module is off (Undo setup may turn it off), and the notice of the types Undo
	 * setup kept on.
	 *
	 * @return void
	 */
	public static function boot() {
		ARNSMESU_Setup_Demo::register();
		if ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'kept_notice' ) );
		}
	}

	/* Writer callbacks ------------------------------------------------------------------- */

	/**
	 * Writer "setup": the module and the demo's built-in types on, each with the switches of
	 * the features that are on and the plan's listing settings.
	 *
	 * @param array $context Step context (ARNSMESU_Setup_Demo::context()).
	 * @return array|WP_Error types and taxonomies set up.
	 */
	public static function setup( array $context ) {
		$data     = $context['data'];
		$on       = ARNSMESU_Setup_Wizard_Store::features_on( $context['state'] );
		$settings = isset( $data['listing_settings'] ) && is_array( $data['listing_settings'] ) ? $data['listing_settings'] : array();
		$all      = get_option( ARNSMESU_Admin::OPTION_KEY, array() );
		$all      = is_array( $all ) ? $all : array();
		$old      = isset( $all['listings'] ) && is_array( $all['listings'] ) ? $all['listings'] : array();
		$current  = ARNSMESU_Listings::merge( ARNSMESU_Listings::default_settings(), $old );

		$types      = array();
		$taxonomies = array();
		$profiles   = array();
		foreach ( isset( $data['content_model']['types'] ) ? (array) $data['content_model']['types'] : array() as $type ) {
			$post_type  = is_array( $type ) && isset( $type['key'] ) ? (string) $type['key'] : '';
			$definition = '' !== $post_type ? ARNSMESU_Listings::definition( $post_type ) : null;
			if ( null === $definition ) {
				continue;
			}
			$types[]    = $post_type;
			$taxonomies = array_merge( $taxonomies, array_keys( $definition['taxonomies'] ) );
			if ( ! empty( $current['types'][ $post_type ]['enabled'] ) ) {
				/* translators: %s: content type name. */
				ARNSMESU_Setup_Demo::note( sprintf( __( 'The listing settings of "%s" were kept as the site has them.', 'arn-smart-site-utilities-for-elementor' ), $definition['post_type']['plural'] ) );
				continue;
			}
			$profiles[ $post_type ] = self::profile( $post_type, $definition, $settings, $on );
		}
		if ( ! $types ) {
			return array(
				'types'      => array(),
				'taxonomies' => array(),
			);
		}

		$input            = array(
			'enabled' => 1,
			'types'   => $profiles,
		);
		$input['reports'] = array( 'enabled' => in_array( 'listing_report', $on, true ) ? 1 : (int) $current['reports']['enabled'] );
		$all['listings']  = ARNSMESU_Listings_Admin::sanitize( $input, $old );
		self::save_settings( $all );

		// The module starts at once with the new settings: its types are registered in this request,
		// also those it did not run at the start of the request (it was on with other types).
		ARNSMESU_Listings::boot( ARNSMESU_Admin::get_settings() );
		foreach ( $types as $post_type ) {
			if ( ! post_type_exists( $post_type ) && ARNSMESU_Listings::enabled() ) {
				ARNSMESU_Listings_Types::register();
				break;
			}
		}
		if ( ! ARNSMESU_Listings::enabled() ) {
			return new WP_Error( 'arnsmesu_lst_demo_settings', __( 'The listings settings could not be saved. No sample content was added.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( $profiles ) {
			/* translators: %d: number of listing types. */
			ARNSMESU_Setup_Demo::note( sprintf( _n( '%d listing type turned on.', '%d listing types turned on.', count( $profiles ), 'arn-smart-site-utilities-for-elementor' ), count( $profiles ) ) );
		}

		return array(
			'types'      => $types,
			'taxonomies' => array_values( array_unique( $taxonomies ) ),
		);
	}

	/**
	 * Writes arnsmesu_settings whose "listings" key the module's own sanitizer cleaned. The
	 * whole-option sanitizer, which cleans every screen at once, is left out of this write.
	 *
	 * @param mixed $all The whole option (or the value it had without settings).
	 * @return void
	 */
	private static function save_settings( $all ) {
		$hook     = 'sanitize_option_' . ARNSMESU_Admin::OPTION_KEY;
		$callback = array( 'ARNSMESU_Admin', 'sanitize_settings' );
		$priority = has_filter( $hook, $callback );
		if ( false !== $priority ) {
			remove_filter( $hook, $callback, $priority );
		}
		update_option( ARNSMESU_Admin::OPTION_KEY, $all );
		if ( false !== $priority ) {
			add_filter( $hook, $callback, $priority );
		}
	}

	/**
	 * The saved profile values of a demo type: on, and the switches the features and the
	 * plan's listing settings give; the rest comes from the type's built-in profile.
	 *
	 * @param string   $post_type  Post type.
	 * @param array    $definition Built-in definition.
	 * @param array    $settings   The plan's listing settings.
	 * @param string[] $on         Features that are on.
	 * @return array
	 */
	private static function profile( $post_type, array $definition, array $settings, array $on ) {
		$roles   = isset( $definition['profile']['roles'] ) ? (array) $definition['profile']['roles'] : array();
		$submit  = in_array( $post_type, self::SUBMIT_TYPES, true );
		$members = ! empty( $settings['submission']['members'] );
		$profile = array(
			'enabled'    => 1,
			'submission' => array(
				'enabled' => $submit && $members && in_array( 'listing_submit', $on, true ) ? 1 : 0,
			),
			'report'     => $submit && in_array( 'listing_report', $on, true ) && isset( $settings['report_link'] ) && 'on' === $settings['report_link'] ? 1 : 0,
			'map'        => in_array( 'listing_map', $on, true ) && ! empty( $roles['lat'] ) && ! empty( $roles['lng'] ) ? 1 : 0,
			'favorites'  => in_array( $post_type, self::MAIN_TYPES, true ) && in_array( 'listing_favorites', $on, true ) ? 1 : 0,
			'compare'    => in_array( 'listing_compare', $on, true ) ? 1 : 0,
		);
		if ( isset( $settings['photos_max'] ) && is_numeric( $settings['photos_max'] ) ) {
			$profile['submission']['photos_max'] = (int) $settings['photos_max'];
		}
		$days = isset( $settings['expiry_days'] ) ? $settings['expiry_days'] : null;
		$days = is_array( $days ) && isset( $days['free_listing'] ) ? $days['free_listing'] : $days;
		if ( is_numeric( $days ) && ( $submit || 'job' === $definition['family'] ) ) {
			$profile['expiry'] = array(
				'days'   => (int) $days,
				'remind' => isset( $settings['expiry_reminder_days_before'] ) ? (int) $settings['expiry_reminder_days_before'] : 3,
				'renew'  => ! isset( $settings['renew'] ) || ! empty( $settings['renew'] ) ? 1 : 0,
			);
		}
		if ( 'av_vehicle' === $post_type && isset( $settings['sold_stays_visible_days'] ) ) {
			$profile['sold_days'] = (int) $settings['sold_stays_visible_days'];
		}

		return $profile;
	}

	/**
	 * Writer "fields": the fields of a built-in type.
	 *
	 * @param string $post_type Post type.
	 * @return array<string,array>
	 */
	public static function fields( $post_type ) {
		$definition = ARNSMESU_Listings::definition( (string) $post_type );

		return null !== $definition ? $definition['fields'] : array();
	}

	/**
	 * Writer "sanitize": the stored form of a field value (the field editor's own cleaning).
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Value.
	 * @return string|string[]
	 */
	public static function sanitize( array $field, $value ) {
		return ARNSMESU_Listings_Fields::sanitize( $field, $value );
	}

	/**
	 * Writer "owner": the user who owns the sample listings, the site's owner of visitors'
	 * listings (Smart Features → Listings; the first administrator by default). No demo user is
	 * made.
	 *
	 * @return int
	 */
	public static function owner() {
		return (int) ARNSMESU_Listings_Submit::guest_owner();
	}

	/**
	 * Writer "records": the module meta of a sample record: source "demo", the featured rank,
	 * the newest order from its date, the expiry relative to the install and the listing state.
	 *
	 * @param int   $post_id Post the installer made.
	 * @param array $record  Record (or profile).
	 * @return void
	 */
	public static function record( $post_id, array $record ) {
		$post_id = (int) $post_id;
		if ( ! ARNSMESU_Listings::is_listing( $post_id ) ) {
			return;
		}
		$dates = isset( $record['dates'] ) && is_array( $record['dates'] ) ? $record['dates'] : array();
		$flags = isset( $record['flags'] ) && is_array( $record['flags'] ) ? $record['flags'] : array();

		update_post_meta( $post_id, ARNSMESU_Listings::META_SOURCE, self::SOURCE );
		update_post_meta( $post_id, ARNSMESU_Listings::META_RANK, ! empty( $flags['featured'] ) ? 1 : 0 );
		update_post_meta( $post_id, ARNSMESU_Listings::META_SORT, (int) get_post_time( 'U', true, $post_id ) );
		if ( isset( $dates['expires_in_days'] ) ) {
			ARNSMESU_Listings_Expiry::set_expiry( $post_id, time() + (int) $dates['expires_in_days'] * DAY_IN_SECONDS );
		}
		if ( isset( $flags['status'] ) && is_string( $flags['status'] ) ) {
			ARNSMESU_Listings_Status::set_state( $post_id, $flags['status'] );
		} else {
			ARNSMESU_Listings_Status::sync_from_fields( $post_id );
		}
	}

	/**
	 * Writer "undo" and "restored": after Undo setup put the settings back and deleted the sample
	 * records, a type of the demo that the restored settings turn off stays on while the site has
	 * posts of it (keep_used_types(): the owner's own listings, or sample listings Undo setup kept
	 * because the owner changed them), and the user who undid the setup is told on the next
	 * screen; the daily expiry event stops when no listing has an expiry any more. When the
	 * records go first, "undo" finds the settings of the apply still in place and "restored" runs
	 * once a later Undo setup put them back. When the settings went first, keep_on() turned the
	 * demo's types on for the content that stayed (the journal's "kept_on"): put_back_types().
	 *
	 * @param array $install ARNSMESU_Setup_Demo::install() of the undone apply.
	 * @return void
	 */
	public static function undo( $install = array() ) {
		$types   = is_array( $install ) && isset( $install['types'] ) ? (array) $install['types'] : array();
		$kept_on = is_array( $install ) && isset( $install['kept_on'] ) && is_array( $install['kept_on'] ) ? $install['kept_on'] : array();
		$kept    = $kept_on ? self::put_back_types( $kept_on ) : self::keep_used_types( $types );
		$user_id = get_current_user_id();
		if ( $kept && $user_id > 0 ) {
			update_user_option( $user_id, self::KEPT_OPTION, $kept );
		}
		if ( ! ARNSMESU_Listings_Expiry::has_work() ) {
			wp_clear_scheduled_hook( ARNSMESU_Listings_Expiry::CRON );
		}
	}

	/**
	 * Writer "kept_on": Undo setup put the settings back while the content of the apply stays
	 * (its sample listings and the site's own). A type of the demo that the restored settings
	 * turn off goes on again with the module while it has posts (keep_used_types()), so those
	 * listings stay on the site and its screens as Undo setup keeps the content; the rest of the
	 * restored settings stays as it is. Nobody is told: the content stays as it was.
	 *
	 * @param array $install ARNSMESU_Setup_Demo::install() of the apply.
	 * @return array For put_back_types(): the types turned on ("types"), the listings settings
	 *               before ("before", null: none) and after ("after"), and the value of an option
	 *               that held no settings ("none", null: there was no option); empty when nothing
	 *               went on.
	 */
	public static function keep_on( $install = array() ) {
		$stored = get_option( ARNSMESU_Admin::OPTION_KEY, null );
		$types  = self::keep_used_types( is_array( $install ) && isset( $install['types'] ) ? (array) $install['types'] : array() );
		if ( ! $types ) {
			return array();
		}
		$all     = get_option( ARNSMESU_Admin::OPTION_KEY, array() );
		$kept_on = array(
			'types'  => $types,
			'before' => is_array( $stored ) && isset( $stored['listings'] ) ? $stored['listings'] : null,
			'after'  => is_array( $all ) && isset( $all['listings'] ) ? $all['listings'] : null,
		);
		if ( ! is_array( $stored ) ) {
			$kept_on['none'] = $stored;
		}

		return $kept_on;
	}

	/**
	 * Undo setup of the content after the settings: a type keep_on() turned on stays on while it
	 * still has posts (the site's own listings, or sample listings Undo setup kept because the
	 * owner changed them); with none left, the listings settings go back as the settings put
	 * back had them, so the plugin settings end as they were before the apply. Only while the
	 * listings settings are as keep_on() left them: a change the site owner made since stays.
	 *
	 * @param array $kept_on What keep_on() turned on (the journal's "kept_on").
	 * @return string[] The types kept on.
	 */
	private static function put_back_types( array $kept_on ) {
		$all = get_option( ARNSMESU_Admin::OPTION_KEY, array() );
		$all = is_array( $all ) ? $all : array();
		if ( ! isset( $kept_on['types'], $kept_on['after'], $all['listings'] ) || ! is_array( $kept_on['types'] ) || $kept_on['after'] !== $all['listings'] ) {
			return array();
		}
		$used = array_values( array_filter( array_map( 'strval', $kept_on['types'] ), array( __CLASS__, 'has_posts' ) ) );
		if ( $used ) {
			return $used;
		}
		if ( isset( $kept_on['before'] ) ) {
			$all['listings'] = $kept_on['before'];
		} else {
			unset( $all['listings'] );
		}
		// An option that held no settings (or none at all) before gets that back.
		if ( $all || ! array_key_exists( 'none', $kept_on ) ) {
			self::save_settings( $all );
		} elseif ( null === $kept_on['none'] ) {
			delete_option( ARNSMESU_Admin::OPTION_KEY );
		} else {
			self::save_settings( $kept_on['none'] );
		}

		return array();
	}

	/**
	 * The types of an undone demo that the restored settings turn off (the module or the type)
	 * but that still have posts: after Undo setup of the content the demo's records are deleted,
	 * so these are the site's own listings, which would disappear from the site and its screens
	 * with the type. They go on again with the module; the rest of the restored settings stays
	 * as it is.
	 *
	 * @param string[] $types Post types the demo set up (the journal's "types").
	 * @return string[] The types kept on.
	 */
	private static function keep_used_types( array $types ) {
		$all     = get_option( ARNSMESU_Admin::OPTION_KEY, array() );
		$all     = is_array( $all ) ? $all : array();
		$old     = isset( $all['listings'] ) && is_array( $all['listings'] ) ? $all['listings'] : array();
		$current = ARNSMESU_Listings::merge( ARNSMESU_Listings::default_settings(), $old );
		$keep    = array();
		foreach ( $types as $post_type ) {
			$post_type = (string) $post_type;
			if ( null === ARNSMESU_Listings::definition( $post_type ) || ( ! empty( $current['enabled'] ) && ! empty( $current['types'][ $post_type ]['enabled'] ) ) ) {
				continue;
			}
			if ( self::has_posts( $post_type ) ) {
				$keep[ $post_type ] = array( 'enabled' => 1 );
			}
		}
		if ( ! $keep ) {
			return array();
		}
		$all['listings'] = ARNSMESU_Listings_Admin::sanitize(
			array(
				'enabled' => 1,
				'types'   => $keep,
			),
			$old
		);
		self::save_settings( $all );

		return array_keys( $keep );
	}

	/**
	 * Whether the site has a post of a type, but in the Trash and auto-drafts.
	 *
	 * @param string $post_type Post type key.
	 * @return bool
	 */
	private static function has_posts( $post_type ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Undo setup only; one count per type of the demo.
		$posts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ( 'auto-draft', 'trash' )", (string) $post_type ) );

		return $posts > 0;
	}

	/**
	 * admin_notices: once, to the user who undid a demo, the listing types Undo setup kept on.
	 *
	 * @return void
	 */
	public static function kept_notice() {
		$user_id = get_current_user_id();
		$kept    = $user_id > 0 ? get_user_option( self::KEPT_OPTION, $user_id ) : false;
		if ( ! is_array( $kept ) || array() === $kept ) {
			return;
		}
		delete_user_option( $user_id, self::KEPT_OPTION );
		$names = array();
		foreach ( $kept as $post_type ) {
			$definition = ARNSMESU_Listings::definition( (string) $post_type );
			if ( null !== $definition ) {
				$names[] = (string) $definition['post_type']['plural'];
			}
		}
		if ( array() === $names ) {
			return;
		}
		/* translators: %s: names of listing types, comma separated. */
		$text = sprintf( __( 'Undo setup kept these listing types on because the site has listings of them, your own or sample listings you changed: %s. Turn them off under Smart Features → Listings when you no longer need them.', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $names ) );
		?>
		<div class="notice notice-info is-dismissible">
			<p><?php echo esc_html( $text ); ?></p>
		</div>
		<?php
	}
}
