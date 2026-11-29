<?php
/**
 * Donations (VDX-F-072 e): the callbacks of the donations writer (includes/donations/demo/writer.php),
 * the nonprofit demo. The campaigns are posts of the module's own post type, made in the writer's
 * "setup" with the helpers of the 4.0.0-e writers (ARNSMESU_Events_Demo: posts, dates) and the
 * campaign box's ARNSMESU_Donations_Editor::write():
 *   setup  the module's tables (made on this admin request when they are not there yet) and the
 *          campaigns with their goal, end date, suggested amounts and thank-you text. No donation
 *          is made: every total starts empty (no invented numbers);
 *   parts  "new:don-form" (ARN Donation Form of one sample campaign, "settings": {"campaign": id}).
 * The campaigns are deleted for good by Undo setup with the other sample records; a campaign
 * that received donations since is the site's: Undo setup keeps it (keep_post()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Demo {

	/** Install data key of the campaigns. */
	const CAMPAIGNS = 'campaigns';

	/** Fields of a data campaign the campaign box writes (ARNSMESU_Donations_Editor::write()). */
	const FIELDS = array( 'goal', 'amounts', 'custom', 'min', 'max', 'default', 'thanks' );

	/**
	 * Writer "setup": the campaigns, while the donations module is on.
	 *
	 * @param array $context ARNSMESU_Setup_Demo::context().
	 * @return array|WP_Error Post types of the demo (ARNSMESU_Setup_Demo_Content::setup()).
	 */
	public static function setup( array $context ) {
		$campaigns = isset( $context['data'][ self::CAMPAIGNS ] ) && is_array( $context['data'][ self::CAMPAIGNS ] ) ? $context['data'][ self::CAMPAIGNS ] : array();
		if ( ! $campaigns ) {
			return array();
		}
		if ( ! ARNSMESU_Donations::enabled( ARNSMESU_Admin::get_settings() ) ) {
			ARNSMESU_Setup_Demo::note( __( 'The sample campaigns were not added because Donations is off. Turn on "Campaigns and donations" and apply again to add them.', 'arn-smart-site-utilities-for-elementor' ) );
			return array();
		}
		ARNSMESU_Donations_Schema::admin_upgrade();
		if ( ! ARNSMESU_Donations_Schema::ready() ) {
			return new WP_Error( 'arnsmesu_don_demo_tables', __( 'The donation tables could not be created. Check that the database user may create tables, then apply the setup again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( ! post_type_exists( ARNSMESU_Donations_Post_Types::POST_TYPE ) ) {
			ARNSMESU_Donations_Post_Types::register();
		}

		$made = 0;
		foreach ( $campaigns as $campaign ) {
			if ( ! is_array( $campaign ) || empty( $campaign['id'] ) || empty( $campaign['title'] ) ) {
				continue;
			}
			$post_id = ARNSMESU_Events_Demo::post( ARNSMESU_Donations_Post_Types::POST_TYPE, $campaign, $context );
			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}
			if ( ! $post_id ) {
				continue;
			}
			$fields = array_intersect_key( $campaign, array_flip( self::FIELDS ) );
			if ( isset( $campaign['end_days'] ) ) {
				$fields['end'] = ARNSMESU_Events_Demo::local( (int) $campaign['end_days'], '23:59' );
			}
			ARNSMESU_Donations_Editor::write( $post_id, $fields );
			ARNSMESU_Setup_Demo::set_key( $post_id, $context['demo'], (string) $campaign['id'] );
			++$made;
		}
		if ( $made ) {
			/* translators: %d: number of sample campaigns. */
			ARNSMESU_Setup_Demo::note( sprintf( _n( '%d sample campaign was added. Its goal, amounts and texts are examples: edit them before publishing.', '%d sample campaigns were added. Their goals, amounts and texts are examples: edit them before publishing.', $made, 'arn-smart-site-utilities-for-elementor' ), $made ) );
		}
		return array(
			'types'      => array( ARNSMESU_Donations_Post_Types::POST_TYPE ),
			'taxonomies' => array(),
		);
	}

	/**
	 * Writer part "new:don-form": the donation form of a sample campaign.
	 *
	 * @param array $section Data section.
	 * @param array $texts   Data texts.
	 * @param array $context Pages context (ARNSMESU_Setup_Demo_Pages).
	 * @return array|null Elementor elements; null when the campaign is not on the site.
	 */
	public static function part( array $section, array $texts, array $context ) {
		$settings = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
		$campaign = isset( $settings['campaign'] ) ? ARNSMESU_Setup_Demo::post_id_for( $context['demo'], (string) $settings['campaign'] ) : 0;
		if ( ! $campaign ) {
			return null;
		}
		return array(
			ARNSMESU_Setup_Demo_Pages::widget(
				'arnsmesu-donation-form',
				array(
					'campaign' => (string) $campaign,
					'title'    => isset( $texts['title'] ) ? (string) $texts['title'] : __( 'Donate', 'arn-smart-site-utilities-for-elementor' ),
				)
			),
		);
	}

	/**
	 * Filter "arnsmesu/setup/keep_post" (ARNSMESU_Setup_Wizard_Apply::keeps()): Undo setup keeps
	 * a sample campaign that received a donation since the apply (any donation row).
	 *
	 * @param bool   $keep    Whether another module keeps the post.
	 * @param int    $post_id Post the setup made.
	 * @param string $kind    Backup kind.
	 * @return bool
	 */
	public static function keep_post( $keep, $post_id, $kind ) {
		global $wpdb;
		if ( $keep || ARNSMESU_Donations_Post_Types::POST_TYPE !== get_post_type( $post_id ) || ! ARNSMESU_Donations_Schema::ready() ) {
			return $keep;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; Undo setup only.
		$donation = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE campaign_id = %d LIMIT 1', ARNSMESU_Donations_Schema::table( 'donations' ), (int) $post_id ) );
		return null !== $donation;
	}
}
