<?php
/**
 * Smart Features → Listings: the panel, drawn by ARNSMESU_Listings_Admin::render_panel()
 * (views/panel.php) inside the Smart Features form; fields named arnsmesu_settings[listings][…].
 *
 * Variables: $settings (ARNSMESU_Listings::settings()), $families
 * (ARNSMESU_Listings::definitions()), $taken (another plugin runs the listings).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

ARNSMESU_Tool_UI::panel_open(
	self::PANEL,
	self::tab_label(),
	__( 'Content types with their own fields for classifieds, real estate, vehicles, services and job openings: expiry with a reminder, sold and reserved labels, and the settings their search, posting and report features share.', 'arn-smart-site-utilities-for-elementor' )
);

if ( $taken ) {
	echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'Another plugin runs the listings on this site right now, with the same content types and fields. Changes made here apply once it stops.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
} elseif ( ARNSMESU_Listings_Expiry::stale() ) {
	echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>' . esc_html__( 'WP-Cron has not run the daily listings task for more than 48 hours, so listings do not expire and owners get no reminders. Check that WP-Cron runs on this site (DISABLE_WP_CRON needs a server cron job instead).', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
}

self::checkbox( array( 'enabled' ), $settings['enabled'], __( 'Enable Listings', 'arn-smart-site-utilities-for-elementor' ) );
?>
<div class="arnsmesu-notice"><p><?php esc_html_e( 'Turn on the content types your site needs. Each one gets its own menu with its fields and categories. Their addresses (for example /listings/) start working after the next admin page loads.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>

<h3><?php esc_html_e( 'Content types', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
<?php
foreach ( $families as $family_key => $family ) :
	?>
	<fieldset class="arnsmesu-field">
		<legend><strong><?php echo esc_html( $family['label'] ); ?></strong></legend>
		<p class="description"><?php echo esc_html( $family['description'] ); ?></p>
		<?php
		foreach ( $family['types'] as $post_type => $definition ) :
			$profile = ARNSMESU_Listings::profile_of( $post_type );
			self::checkbox(
				array( 'types', $post_type, 'enabled' ),
				$profile['enabled'],
				/* translators: 1: plural name of a content type, e.g. Listings, 2: its key, e.g. cl_listing. */
				sprintf( _x( '%1$s (%2$s)', 'content type and its key', 'arn-smart-site-utilities-for-elementor' ), $definition['post_type']['plural'], $post_type )
			);
			// The family's own options belong to its main type (not to agents, units or completed work).
			if ( $definition['family'] !== $family_key ) {
				continue;
			}
			self::number_field(
				array( 'types', $post_type, 'expiry', 'days' ),
				$profile['expiry']['days'],
				0,
				365,
				__( 'Expire after (days)', 'arn-smart-site-utilities-for-elementor' ),
				__( 'A published item goes offline after this many days; its owner can renew it. 0: it never expires.', 'arn-smart-site-utilities-for-elementor' )
			);
			self::number_field(
				array( 'types', $post_type, 'expiry', 'remind' ),
				$profile['expiry']['remind'],
				0,
				30,
				__( 'Reminder e-mail (days before)', 'arn-smart-site-utilities-for-elementor' ),
				__( 'The owner gets one e-mail this many days before the item expires. 0: no reminder.', 'arn-smart-site-utilities-for-elementor' )
			);
			self::checkbox(
				array( 'types', $post_type, 'submission', 'enabled' ),
				$profile['submission']['enabled'],
				__( 'People can post them from the site', 'arn-smart-site-utilities-for-elementor' )
			);
			self::select_field(
				array( 'types', $post_type, 'submission', 'who' ),
				$profile['submission']['who'],
				array(
					'members' => __( 'Logged-in users', 'arn-smart-site-utilities-for-elementor' ),
					'anyone'  => __( 'Anyone, also visitors without an account', 'arn-smart-site-utilities-for-elementor' ),
				),
				__( 'Who can post', 'arn-smart-site-utilities-for-elementor' )
			);
			self::select_field(
				array( 'types', $post_type, 'submission', 'approval' ),
				$profile['submission']['approval'],
				array(
					'manual' => __( 'An editor approves each new item', 'arn-smart-site-utilities-for-elementor' ),
					'auto'   => __( 'New items go online at once', 'arn-smart-site-utilities-for-elementor' ),
				),
				__( 'Approval', 'arn-smart-site-utilities-for-elementor' )
			);
			self::number_field(
				array( 'types', $post_type, 'submission', 'fee' ),
				$profile['submission']['fee'],
				0,
				self::FEE_MAX,
				__( 'Listing fee', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Paid at the WooCommerce checkout, in the store currency, before a new item goes to approval or online; an expired item is renewed by paying it again. Only signed-in owners can pay, so visitors without an account are asked to sign in. Without WooCommerce, items are taken without a fee. 0: free.', 'arn-smart-site-utilities-for-elementor' ),
				'0.01'
			);
			self::number_field(
				array( 'types', $post_type, 'submission', 'photos_max' ),
				$profile['submission']['photos_max'],
				1,
				30,
				__( 'Photos per item (most)', 'arn-smart-site-utilities-for-elementor' )
			);
			self::checkbox(
				array( 'types', $post_type, 'report' ),
				$profile['report'],
				__( 'Visitors can report an item (notice and takedown)', 'arn-smart-site-utilities-for-elementor' )
			);
			if ( '' !== $profile['roles']['lat'] && '' !== $profile['roles']['lng'] ) {
				self::checkbox(
					array( 'types', $post_type, 'map' ),
					$profile['map'],
					__( 'Show items on a map', 'arn-smart-site-utilities-for-elementor' )
				);
			}
		endforeach;
		?>
	</fieldset>
	<?php
endforeach;
?>

<h3><?php esc_html_e( 'General', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
<?php
self::text_field(
	array( 'currency' ),
	$settings['currency'],
	__( 'Currency', 'arn-smart-site-utilities-for-elementor' ),
	__( 'Three-letter code such as USD or EUR. Empty: the WooCommerce currency while WooCommerce is active, else USD.', 'arn-smart-site-utilities-for-elementor' )
);
self::select_field(
	array( 'area_unit' ),
	$settings['area_unit'],
	array(
		'sqft' => __( 'Square feet', 'arn-smart-site-utilities-for-elementor' ),
		'sqm'  => __( 'Square meters', 'arn-smart-site-utilities-for-elementor' ),
	),
	__( 'Area unit', 'arn-smart-site-utilities-for-elementor' )
);
self::select_field(
	array( 'distance_unit' ),
	$settings['distance_unit'],
	array(
		'mi' => __( 'Miles', 'arn-smart-site-utilities-for-elementor' ),
		'km' => __( 'Kilometers', 'arn-smart-site-utilities-for-elementor' ),
	),
	__( 'Distance unit', 'arn-smart-site-utilities-for-elementor' )
);
?>
<div class="arnsmesu-field">
	<label for="<?php echo esc_attr( self::id( array( 'guest_owner' ) ) ); ?>"><strong><?php esc_html_e( 'Owner of items posted without an account', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
	<?php
	wp_dropdown_users(
		array(
			'name'              => self::name( array( 'guest_owner' ) ),
			'id'                => self::id( array( 'guest_owner' ) ),
			'selected'          => (int) $settings['guest_owner'],
			'role__in'          => array( 'administrator', 'editor' ),
			'show'              => 'display_name_with_login',
			'show_option_none'  => __( 'The first administrator', 'arn-smart-site-utilities-for-elementor' ),
			'option_none_value' => 0,
		)
	);
	?>
	<p class="description"><?php esc_html_e( 'Visitors who post without an account manage their item through a private link sent by e-mail.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
</div>

<h3><?php esc_html_e( 'Map', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
<?php
self::checkbox( array( 'map', 'click_to_load' ), $settings['map']['click_to_load'], __( 'Load the map after a click ("Show map")', 'arn-smart-site-utilities-for-elementor' ) );
?>
<p class="description"><?php esc_html_e( 'Map images come from the tile server below (OpenStreetMap by default), which receives the visitor\'s IP address. With this on, nothing is loaded before the visitor asks for the map.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
<?php
self::number_field( array( 'map', 'zoom' ), $settings['map']['zoom'], 1, 19, __( 'Zoom of a single item\'s map', 'arn-smart-site-utilities-for-elementor' ) );
self::text_field(
	array( 'map', 'tiles' ),
	$settings['map']['tiles'],
	__( 'Tile address', 'arn-smart-site-utilities-for-elementor' ),
	__( 'An https address with {z}, {x} and {y}. Check the usage policy of the tile server you use.', 'arn-smart-site-utilities-for-elementor' )
);
self::text_field( array( 'map', 'attribution' ), $settings['map']['attribution'], __( 'Map attribution', 'arn-smart-site-utilities-for-elementor' ) );
?>

<h3><?php esc_html_e( 'Favorites and compare', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
<?php
self::checkbox( array( 'favorites', 'guests' ), $settings['favorites']['guests'], __( 'Visitors without an account can save favorites (kept in their browser)', 'arn-smart-site-utilities-for-elementor' ) );
self::select_field(
	array( 'compare_max' ),
	(string) $settings['compare_max'],
	array(
		'2' => '2',
		'3' => '3',
		'4' => '4',
	),
	__( 'Vehicles side by side (most)', 'arn-smart-site-utilities-for-elementor' )
);
?>

<h3><?php esc_html_e( 'Reports', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
<?php
self::checkbox( array( 'reports', 'enabled' ), $settings['reports']['enabled'], __( 'Accept reports on the types where reporting is on', 'arn-smart-site-utilities-for-elementor' ) );
self::text_field(
	array( 'reports', 'notify' ),
	$settings['reports']['notify'],
	__( 'Send new reports to', 'arn-smart-site-utilities-for-elementor' ),
	__( 'Empty: the site\'s administration e-mail address.', 'arn-smart-site-utilities-for-elementor' ),
	'email'
);
self::number_field( array( 'reports', 'strikes' ), $settings['reports']['strikes'], 1, 10, __( 'Removals that suspend an owner', 'arn-smart-site-utilities-for-elementor' ) );
self::number_field( array( 'reports', 'strike_days' ), $settings['reports']['strike_days'], 30, 3650, __( 'Counted within (days)', 'arn-smart-site-utilities-for-elementor' ) );
self::number_field( array( 'reports', 'suspend_days' ), $settings['reports']['suspend_days'], 1, 3650, __( 'Suspension (days)', 'arn-smart-site-utilities-for-elementor' ) );
self::number_field(
	array( 'reports', 'appeal_days' ),
	$settings['reports']['appeal_days'],
	180,
	3650,
	__( 'Owners can appeal a removal for (days)', 'arn-smart-site-utilities-for-elementor' ),
	__( 'At least 180 days. The texts of this feature are examples to adapt; they are not legal advice.', 'arn-smart-site-utilities-for-elementor' )
);
self::number_field(
	array( 'reports', 'abuse_limit' ),
	$settings['reports']['abuse_limit'],
	0,
	20,
	__( 'Stop the reports of a sender after this many manifestly unfounded ones', 'arn-smart-site-utilities-for-elementor' ),
	__( 'Counted within the same days as removals. 0: never. The sender is told when a report is found manifestly unfounded.', 'arn-smart-site-utilities-for-elementor' )
);
$arnsmesu_reasons_id = self::id( array( 'reports', 'reasons' ) );
?>
<div class="arnsmesu-field">
	<label for="<?php echo esc_attr( $arnsmesu_reasons_id ); ?>"><strong><?php esc_html_e( 'Report reasons', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
	<textarea class="large-text" rows="5" id="<?php echo esc_attr( $arnsmesu_reasons_id ); ?>" name="<?php echo esc_attr( self::name( array( 'reports', 'reasons' ) ) ); ?>" aria-describedby="<?php echo esc_attr( $arnsmesu_reasons_id . '-help' ); ?>"><?php echo esc_textarea( implode( "\n", (array) $settings['reports']['reasons'] ) ); ?></textarea>
	<p class="description" id="<?php echo esc_attr( $arnsmesu_reasons_id . '-help' ); ?>"><?php esc_html_e( 'One reason per line, at most 20. Empty: the built-in list (illegal content, child sexual abuse material, fraud, counterfeit goods and more), which asks for the name and e-mail address of who reports illegal content.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
</div>

<h3><?php esc_html_e( 'Careers', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
<?php
self::select_field(
	array( 'jobs', 'resume_access' ),
	$settings['jobs']['resume_access'],
	array(
		'admin'    => __( 'Administrators and editors only', 'arn-smart-site-utilities-for-elementor' ),
		'employer' => __( 'Also the author of the job', 'arn-smart-site-utilities-for-elementor' ),
	),
	__( 'Who can open résumés', 'arn-smart-site-utilities-for-elementor' )
);
self::number_field( array( 'jobs', 'file_mb' ), $settings['jobs']['file_mb'], 1, 10, __( 'Largest résumé file (MB)', 'arn-smart-site-utilities-for-elementor' ) );
self::checkbox( array( 'jobs', 'notify_candidate' ), $settings['jobs']['notify_candidate'], __( 'E-mail candidates when the status of their application changes', 'arn-smart-site-utilities-for-elementor' ) );

ARNSMESU_Tool_UI::panel_close();
