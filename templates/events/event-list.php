<?php
/**
 * Events: the event list and the month calendar (ARNSMESU_Events_Calendar::render()).
 *
 * $arnsmesu_tk: view (list|month), dates (rows), filters (bool), category and venue (slugs),
 * month (DateTimeImmutable, first day, site time zone), page, more (another list page),
 * categories and venues (terms).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_tk_month = $arnsmesu_tk['month'];
$arnsmesu_tk_zone  = wp_timezone();
$arnsmesu_tk_by    = array();
foreach ( $arnsmesu_tk['dates'] as $arnsmesu_tk_date ) {
	$arnsmesu_tk_by[ wp_date( 'Y-m-d', strtotime( $arnsmesu_tk_date['start_utc'] . ' UTC' ), $arnsmesu_tk_zone ) ][] = $arnsmesu_tk_date;
}
$arnsmesu_tk_link = static function ( $date ) {
	return (string) get_permalink( ARNSMESU_Multilingual::object_id( (int) $date['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE ) );
};
$arnsmesu_tk_name = static function ( $date ) {
	return wp_strip_all_tags( get_the_title( ARNSMESU_Multilingual::object_id( (int) $date['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE ) ) );
};
?>
<div class="arnsmesu-ev-list is-<?php echo esc_attr( $arnsmesu_tk['view'] ); ?>">
	<?php if ( $arnsmesu_tk['filters'] ) : ?>
		<form class="arnsmesu-ev-filters" method="get" role="search" aria-label="<?php esc_attr_e( 'Filter events', 'arn-smart-site-utilities-for-elementor' ); ?>">
			<?php if ( is_array( $arnsmesu_tk['categories'] ) && $arnsmesu_tk['categories'] ) : ?>
				<label><span><?php esc_html_e( 'Category', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="<?php echo esc_attr( ARNSMESU_Events_Calendar::ARG_CATEGORY ); ?>">
						<option value=""><?php esc_html_e( 'All', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( $arnsmesu_tk['categories'] as $arnsmesu_tk_term ) : ?>
							<option value="<?php echo esc_attr( $arnsmesu_tk_term->slug ); ?>" <?php selected( $arnsmesu_tk_term->slug, $arnsmesu_tk['category'] ); ?>><?php echo esc_html( $arnsmesu_tk_term->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<?php if ( is_array( $arnsmesu_tk['venues'] ) && $arnsmesu_tk['venues'] ) : ?>
				<label><span><?php esc_html_e( 'Venue', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="<?php echo esc_attr( ARNSMESU_Events_Calendar::ARG_VENUE ); ?>">
						<option value=""><?php esc_html_e( 'All', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( $arnsmesu_tk['venues'] as $arnsmesu_tk_term ) : ?>
							<option value="<?php echo esc_attr( $arnsmesu_tk_term->slug ); ?>" <?php selected( $arnsmesu_tk_term->slug, $arnsmesu_tk['venue'] ); ?>><?php echo esc_html( $arnsmesu_tk_term->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<?php if ( 'month' === $arnsmesu_tk['view'] ) : ?>
				<label><span><?php esc_html_e( 'Month', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="month" name="<?php echo esc_attr( ARNSMESU_Events_Calendar::ARG_MONTH ); ?>" value="<?php echo esc_attr( $arnsmesu_tk_month->format( 'Y-m' ) ); ?>">
				</label>
			<?php endif; ?>
			<button type="submit"><?php esc_html_e( 'Show', 'arn-smart-site-utilities-for-elementor' ); ?></button>
		</form>
	<?php endif; ?>

	<?php if ( 'month' === $arnsmesu_tk['view'] ) : ?>
		<?php
		$arnsmesu_tk_start = (int) get_option( 'start_of_week', 1 );
		$arnsmesu_tk_lead  = ( (int) $arnsmesu_tk_month->format( 'w' ) - $arnsmesu_tk_start + 7 ) % 7;
		$arnsmesu_tk_days  = (int) $arnsmesu_tk_month->format( 't' );
		$arnsmesu_tk_prev  = add_query_arg( ARNSMESU_Events_Calendar::ARG_MONTH, $arnsmesu_tk_month->modify( '-1 month' )->format( 'Y-m' ) );
		$arnsmesu_tk_next  = add_query_arg( ARNSMESU_Events_Calendar::ARG_MONTH, $arnsmesu_tk_month->modify( '+1 month' )->format( 'Y-m' ) );
		global $wp_locale;
		?>
		<div class="arnsmesu-ev-month-head">
			<a href="<?php echo esc_url( $arnsmesu_tk_prev ); ?>" rel="nofollow"><?php esc_html_e( 'Previous month', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			<h2><?php echo esc_html( wp_date( 'F Y', $arnsmesu_tk_month->getTimestamp(), $arnsmesu_tk_zone ) ); ?></h2>
			<a href="<?php echo esc_url( $arnsmesu_tk_next ); ?>" rel="nofollow"><?php esc_html_e( 'Next month', 'arn-smart-site-utilities-for-elementor' ); ?></a>
		</div>
		<table class="arnsmesu-ev-month">
			<thead>
				<tr>
					<?php for ( $arnsmesu_tk_i = 0; $arnsmesu_tk_i < 7; $arnsmesu_tk_i++ ) : ?>
						<?php $arnsmesu_tk_day = $wp_locale->get_weekday( ( $arnsmesu_tk_start + $arnsmesu_tk_i ) % 7 ); ?>
						<th scope="col"><abbr title="<?php echo esc_attr( $arnsmesu_tk_day ); ?>"><?php echo esc_html( $wp_locale->get_weekday_abbrev( $arnsmesu_tk_day ) ); ?></abbr></th>
					<?php endfor; ?>
				</tr>
			</thead>
			<tbody>
				<tr>
					<?php
					for ( $arnsmesu_tk_cell = 0; $arnsmesu_tk_cell < $arnsmesu_tk_lead + $arnsmesu_tk_days; $arnsmesu_tk_cell++ ) {
						if ( $arnsmesu_tk_cell > 0 && 0 === $arnsmesu_tk_cell % 7 ) {
							echo '</tr><tr>';
						}
						if ( $arnsmesu_tk_cell < $arnsmesu_tk_lead ) {
							echo '<td class="is-empty"></td>';
							continue;
						}
						$arnsmesu_tk_number = $arnsmesu_tk_cell - $arnsmesu_tk_lead + 1;
						$arnsmesu_tk_key    = $arnsmesu_tk_month->format( 'Y-m-' ) . str_pad( (string) $arnsmesu_tk_number, 2, '0', STR_PAD_LEFT );
						echo '<td><span class="arnsmesu-ev-day">' . (int) $arnsmesu_tk_number . '</span>';
						if ( isset( $arnsmesu_tk_by[ $arnsmesu_tk_key ] ) ) {
							echo '<ul>';
							foreach ( $arnsmesu_tk_by[ $arnsmesu_tk_key ] as $arnsmesu_tk_date ) {
								echo '<li><a href="' . esc_url( $arnsmesu_tk_link( $arnsmesu_tk_date ) ) . '">' . esc_html( $arnsmesu_tk_name( $arnsmesu_tk_date ) ) . '</a></li>';
							}
							echo '</ul>';
						}
						echo '</td>';
					}
					for ( $arnsmesu_tk_rest = ( $arnsmesu_tk_lead + $arnsmesu_tk_days ) % 7; $arnsmesu_tk_rest > 0 && $arnsmesu_tk_rest < 7; $arnsmesu_tk_rest++ ) {
						echo '<td class="is-empty"></td>';
					}
					?>
				</tr>
			</tbody>
		</table>
	<?php elseif ( ! $arnsmesu_tk['dates'] ) : ?>
		<p class="arnsmesu-ev-empty"><?php esc_html_e( 'No events are coming up.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php else : ?>
		<ul class="arnsmesu-ev-items">
			<?php foreach ( $arnsmesu_tk['dates'] as $arnsmesu_tk_date ) : ?>
				<?php $arnsmesu_tk_post = ARNSMESU_Multilingual::object_id( (int) $arnsmesu_tk_date['event_id'], ARNSMESU_Events_Post_Types::POST_TYPE ); ?>
				<li class="arnsmesu-ev-item">
					<span class="arnsmesu-ev-badge" aria-hidden="true">
						<span class="arnsmesu-ev-badge-day"><?php echo esc_html( wp_date( 'j', strtotime( $arnsmesu_tk_date['start_utc'] . ' UTC' ), ARNSMESU_Events_Occurrences::zone( $arnsmesu_tk_date ) ) ); ?></span>
						<span class="arnsmesu-ev-badge-month"><?php echo esc_html( wp_date( 'M', strtotime( $arnsmesu_tk_date['start_utc'] . ' UTC' ), ARNSMESU_Events_Occurrences::zone( $arnsmesu_tk_date ) ) ); ?></span>
					</span>
					<span class="arnsmesu-ev-text">
						<a class="arnsmesu-ev-title" href="<?php echo esc_url( $arnsmesu_tk_link( $arnsmesu_tk_date ) ); ?>"><?php echo esc_html( $arnsmesu_tk_name( $arnsmesu_tk_date ) ); ?></a>
						<span class="arnsmesu-ev-when"><?php echo esc_html( ARNSMESU_Events_Occurrences::label( $arnsmesu_tk_date ) ); ?></span>
						<?php $arnsmesu_tk_venue = ARNSMESU_Events_Post_Types::venue_line( ARNSMESU_Events_Post_Types::venue( $arnsmesu_tk_post ) ); ?>
						<?php if ( '' !== $arnsmesu_tk_venue ) : ?>
							<span class="arnsmesu-ev-venue"><?php echo esc_html( $arnsmesu_tk_venue ); ?></span>
						<?php endif; ?>
						<?php if ( 'scheduled' !== $arnsmesu_tk_date['status'] ) : ?>
							<span class="arnsmesu-ev-status"><?php echo esc_html( ARNSMESU_Events_Attendees::date_status_label( (string) $arnsmesu_tk_date['status'] ) ); ?></span>
						<?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $arnsmesu_tk['page'] > 1 || $arnsmesu_tk['more'] ) : ?>
			<nav class="arnsmesu-ev-pages" aria-label="<?php esc_attr_e( 'More events', 'arn-smart-site-utilities-for-elementor' ); ?>">
				<?php if ( $arnsmesu_tk['page'] > 1 ) : ?>
					<a href="<?php echo esc_url( add_query_arg( ARNSMESU_Events_Calendar::ARG_PAGE, $arnsmesu_tk['page'] - 1 ) ); ?>"><?php esc_html_e( 'Earlier', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php endif; ?>
				<?php if ( $arnsmesu_tk['more'] ) : ?>
					<a href="<?php echo esc_url( add_query_arg( ARNSMESU_Events_Calendar::ARG_PAGE, $arnsmesu_tk['page'] + 1 ) ); ?>"><?php esc_html_e( 'Later', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php endif; ?>
			</nav>
		<?php endif; ?>
	<?php endif; ?>
</div>
