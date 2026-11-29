<?php
/**
 * Smart Features → Menu & Orders: the panel, drawn by ARNSMESU_Dining_Admin::render_panel()
 * (views/panel.php) inside the Smart Features form; fields named arnsmesu_settings[dining][…].
 *
 * Variables: $settings (ARNSMESU_Dining::settings()), $taken (ARN Smart Vendix runs the
 * module), $woo (WooCommerce is active).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

ARNSMESU_Tool_UI::panel_open(
	self::PANEL,
	self::tab_label(),
	__( 'A restaurant or cafe menu made of your WooCommerce products: menus and sections, allergens and diets, options and extras with a note per dish, a menu page with filters and a print view.', 'arn-smart-site-utilities-for-elementor' )
);

if ( $taken ) {
	echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'Another plugin runs the menu on this site right now, with the same menus, allergens and options. Changes made here apply once it stops.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
}
if ( ! $woo ) {
	echo '<div class="arnsmesu-notice"><p>' . esc_html__( 'WooCommerce is required for Menu & Orders. Install and activate WooCommerce: the dishes of the menu are its products.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
}

self::checkbox( 'enabled', $settings['enabled'], __( 'Enable Menu & Orders', 'arn-smart-site-utilities-for-elementor' ) );
?>
<div class="arnsmesu-notice"><p><?php esc_html_e( 'Add dishes as WooCommerce products and put them in a menu and section. Then show the menu with the Menu widget or the [arnsmesu_menu] shortcode.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>

<?php if ( $woo && ! $taken && ! empty( $settings['enabled'] ) && taxonomy_exists( ARNSMESU_Dining_Terms::MENU ) ) : ?>
	<p class="arnsmesu-field">
		<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=' . ARNSMESU_Dining_Menu_Admin::PAGE ) ); ?>"><?php esc_html_e( 'Open the menu', 'arn-smart-site-utilities-for-elementor' ); ?></a>
		&middot;
		<a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . ARNSMESU_Dining_Terms::ALLERGEN . '&post_type=product' ) ); ?>"><?php esc_html_e( 'Allergens', 'arn-smart-site-utilities-for-elementor' ); ?></a>
		&middot;
		<a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . ARNSMESU_Dining_Terms::DIET . '&post_type=product' ) ); ?>"><?php esc_html_e( 'Diets', 'arn-smart-site-utilities-for-elementor' ); ?></a>
	</p>
<?php endif; ?>

<h3><?php esc_html_e( 'Menu page', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
<div class="arnsmesu-field">
	<label for="arnsmesu-dn-menu-page"><strong><?php esc_html_e( 'Page that shows the menu', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
	<?php
	wp_dropdown_pages(
		array(
			'name'              => esc_attr( self::name( 'menu_page' ) ),
			'id'                => 'arnsmesu-dn-menu-page',
			'selected'          => (int) $settings['menu_page'],
			'show_option_none'  => esc_html__( '— Choose a page —', 'arn-smart-site-utilities-for-elementor' ),
			'option_none_value' => '0',
		)
	);
	?>
</div>
<?php
self::checkbox( 'print', $settings['print'], __( 'Show a “Print menu” link with a print view', 'arn-smart-site-utilities-for-elementor' ) );
?>
<div class="arnsmesu-field">
	<label for="<?php echo esc_attr( self::id( 'allergen_notice' ) ); ?>"><strong><?php esc_html_e( 'Allergen notice', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
	<textarea class="large-text" rows="3" id="<?php echo esc_attr( self::id( 'allergen_notice' ) ); ?>" name="<?php echo esc_attr( self::name( 'allergen_notice' ) ); ?>" maxlength="<?php echo esc_attr( (string) self::NOTICE_MAX ); ?>" aria-describedby="<?php echo esc_attr( self::id( 'allergen_notice' ) . '-help' ); ?>"><?php echo esc_textarea( $settings['allergen_notice'] ); ?></textarea>
	<p class="description" id="<?php echo esc_attr( self::id( 'allergen_notice' ) . '-help' ); ?>"><?php esc_html_e( 'Shown under the menu and in the print view. Write what your kitchen needs your guests to know; you are responsible for the allergen information of your dishes. Empty: no notice.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
</div>

<h3><?php esc_html_e( 'Ordering', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
<?php
self::checkbox( 'options', $settings['options'], __( 'Options and extras (set per dish on the product screen, Menu tab)', 'arn-smart-site-utilities-for-elementor' ) );
self::checkbox( 'notes', $settings['notes'], __( 'Guests can add a note to a dish (for example “no onions”)', 'arn-smart-site-utilities-for-elementor' ) );
?>
<div class="arnsmesu-field">
	<label for="<?php echo esc_attr( self::id( 'note_max' ) ); ?>"><strong><?php esc_html_e( 'Longest note (characters)', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
	<input type="number" class="small-text" id="<?php echo esc_attr( self::id( 'note_max' ) ); ?>" name="<?php echo esc_attr( self::name( 'note_max' ) ); ?>" min="1" max="<?php echo esc_attr( (string) self::NOTE_MAX ); ?>" step="1" value="<?php echo esc_attr( (string) $settings['note_max'] ); ?>">
</div>

<h3><?php esc_html_e( 'Ordering hours and pickup', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
<p class="description" id="arnsmesu-dn-hours-help"><?php esc_html_e( 'Guests can order the dishes of your menu while you are open, and choose a pickup time at checkout. A day without hours is closed; a closing time before the opening time runs past midnight. No hours on any day: orders are taken at any time and the pickup time is “as soon as possible”. Pause orders at any time from the admin bar or from Products → Menu.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
<table class="widefat striped arnsmesu-dn-hours" aria-describedby="arnsmesu-dn-hours-help">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Day', 'arn-smart-site-utilities-for-elementor' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Open', 'arn-smart-site-utilities-for-elementor' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Open again (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php
		for ( $arnsmesu_dn_day = 1; $arnsmesu_dn_day <= 7; $arnsmesu_dn_day++ ) :
			$arnsmesu_dn_day_name = $GLOBALS['wp_locale']->get_weekday( $arnsmesu_dn_day % 7 );
			$arnsmesu_dn_ranges   = isset( $settings['hours'][ $arnsmesu_dn_day ] ) ? $settings['hours'][ $arnsmesu_dn_day ] : array();
			?>
			<tr>
				<th scope="row"><?php echo esc_html( $arnsmesu_dn_day_name ); ?></th>
				<?php
				for ( $arnsmesu_dn_index = 0; $arnsmesu_dn_index < ARNSMESU_Dining_Hours::RANGES; $arnsmesu_dn_index++ ) :
					$arnsmesu_dn_range = isset( $arnsmesu_dn_ranges[ $arnsmesu_dn_index ] ) ? $arnsmesu_dn_ranges[ $arnsmesu_dn_index ] : array(
						'from' => '',
						'to'   => '',
					);
					$arnsmesu_dn_field = self::name( 'hours' ) . '[' . $arnsmesu_dn_day . '][' . $arnsmesu_dn_index . ']';
					$arnsmesu_dn_id    = self::id( 'hours' ) . '-' . $arnsmesu_dn_day . '-' . $arnsmesu_dn_index;
					?>
					<td>
						<label class="screen-reader-text" for="<?php echo esc_attr( $arnsmesu_dn_id . '-from' ); ?>">
							<?php
							/* translators: 1: a weekday, 2: 1 or 2 (the first or second time the store opens that day). */
							echo esc_html( sprintf( __( '%1$s, opening %2$d: from', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_dn_day_name, $arnsmesu_dn_index + 1 ) );
							?>
						</label>
						<input type="time" id="<?php echo esc_attr( $arnsmesu_dn_id . '-from' ); ?>" name="<?php echo esc_attr( $arnsmesu_dn_field . '[from]' ); ?>" value="<?php echo esc_attr( $arnsmesu_dn_range['from'] ); ?>">
						&ndash;
						<label class="screen-reader-text" for="<?php echo esc_attr( $arnsmesu_dn_id . '-to' ); ?>">
							<?php
							/* translators: 1: a weekday, 2: 1 or 2 (the first or second time the store opens that day). */
							echo esc_html( sprintf( __( '%1$s, opening %2$d: to', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_dn_day_name, $arnsmesu_dn_index + 1 ) );
							?>
						</label>
						<input type="time" id="<?php echo esc_attr( $arnsmesu_dn_id . '-to' ); ?>" name="<?php echo esc_attr( $arnsmesu_dn_field . '[to]' ); ?>" value="<?php echo esc_attr( $arnsmesu_dn_range['to'] ); ?>">
					</td>
				<?php endfor; ?>
			</tr>
		<?php endfor; ?>
	</tbody>
</table>
<div class="arnsmesu-field">
	<label for="<?php echo esc_attr( self::id( 'closed_dates' ) ); ?>"><strong><?php esc_html_e( 'Closed dates', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
	<textarea class="large-text" rows="3" id="<?php echo esc_attr( self::id( 'closed_dates' ) ); ?>" name="<?php echo esc_attr( self::name( 'closed_dates' ) ); ?>" aria-describedby="<?php echo esc_attr( self::id( 'closed_dates' ) . '-help' ); ?>"><?php echo esc_textarea( implode( "\n", (array) $settings['closed_dates'] ) ); ?></textarea>
	<p class="description" id="<?php echo esc_attr( self::id( 'closed_dates' ) . '-help' ); ?>">
		<?php
		/* translators: %d: the most dates. */
		echo esc_html( sprintf( __( 'One date per line as YYYY-MM-DD, for example 2026-12-25; at most %d. Past dates are removed when you save.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Dining_Hours::MAX_CLOSED ) );
		?>
	</p>
</div>
<div class="arnsmesu-field">
	<label for="<?php echo esc_attr( self::id( 'prep_minutes' ) ); ?>"><strong><?php esc_html_e( 'Preparation time (minutes)', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
	<input type="number" class="small-text" id="<?php echo esc_attr( self::id( 'prep_minutes' ) ); ?>" name="<?php echo esc_attr( self::name( 'prep_minutes' ) ); ?>" min="<?php echo esc_attr( (string) ARNSMESU_Dining_Hours::PREP_MIN ); ?>" max="<?php echo esc_attr( (string) ARNSMESU_Dining_Hours::PREP_MAX ); ?>" step="1" value="<?php echo esc_attr( (string) $settings['prep_minutes'] ); ?>" aria-describedby="<?php echo esc_attr( self::id( 'prep_minutes' ) . '-help' ); ?>">
	<p class="description" id="<?php echo esc_attr( self::id( 'prep_minutes' ) . '-help' ); ?>"><?php esc_html_e( 'The first pickup time is the first quarter hour after it.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
</div>
<div class="arnsmesu-field">
	<label for="<?php echo esc_attr( self::id( 'days_ahead' ) ); ?>"><strong><?php esc_html_e( 'Pickup days ahead', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
	<input type="number" class="small-text" id="<?php echo esc_attr( self::id( 'days_ahead' ) ); ?>" name="<?php echo esc_attr( self::name( 'days_ahead' ) ); ?>" min="0" max="<?php echo esc_attr( (string) ARNSMESU_Dining_Hours::DAYS_AHEAD_MAX ); ?>" step="1" value="<?php echo esc_attr( (string) $settings['days_ahead'] ); ?>" aria-describedby="<?php echo esc_attr( self::id( 'days_ahead' ) . '-help' ); ?>">
	<p class="description" id="<?php echo esc_attr( self::id( 'days_ahead' ) . '-help' ); ?>"><?php esc_html_e( 'How many days after today guests can choose a pickup time for. 0: today only.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
</div>
<div class="arnsmesu-field">
	<label for="<?php echo esc_attr( self::id( 'min_delivery' ) ); ?>"><strong><?php esc_html_e( 'Delivery minimum', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
	<input type="text" inputmode="decimal" class="small-text" id="<?php echo esc_attr( self::id( 'min_delivery' ) ); ?>" name="<?php echo esc_attr( self::name( 'min_delivery' ) ); ?>" value="<?php echo esc_attr( (string) $settings['min_delivery'] ); ?>" aria-describedby="<?php echo esc_attr( self::id( 'min_delivery' ) . '-help' ); ?>">
	<p class="description" id="<?php echo esc_attr( self::id( 'min_delivery' ) . '-help' ); ?>"><?php esc_html_e( 'The smallest subtotal of an order with dishes of the menu that is not picked up, in your store’s currency. 0: no minimum.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
</div>
<?php
ARNSMESU_Tool_UI::panel_close();
