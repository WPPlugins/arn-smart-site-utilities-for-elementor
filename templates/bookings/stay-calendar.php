<?php
/**
 * Bookings: a unit's availability calendar (ARNSMESU_Bookings_Stay_Front::calendar()).
 *
 * The months come from the calendar route (never cached) and the script draws
 * each as a table: a day is a button in one grid, moved with the arrow keys
 * (Home and End: the week's first and last day). Its state is said in text
 * and shown by a pattern as well as a color (the legend below). With data-select
 * a check-in and then a check-out date fill the booking widget of the same
 * unit on the page; the status line (aria-live) says what was chosen. Every
 * value is escaped.
 *
 * @var array $arnsmesu_stay id, resource, service, unit, months, adults, children, select, heading, texts.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_texts = $arnsmesu_stay['texts'];
?>
<div class="arnsmesu-stay arnsmesu-stay-calendar" id="<?php echo esc_attr( $arnsmesu_stay['id'] ); ?>" data-resource="<?php echo esc_attr( (string) $arnsmesu_stay['resource'] ); ?>" data-service="<?php echo esc_attr( (string) $arnsmesu_stay['service'] ); ?>" data-unit="<?php echo esc_attr( $arnsmesu_stay['unit'] ); ?>" data-months="<?php echo esc_attr( (string) $arnsmesu_stay['months'] ); ?>" data-adults="<?php echo esc_attr( (string) $arnsmesu_stay['adults'] ); ?>" data-children="<?php echo esc_attr( (string) $arnsmesu_stay['children'] ); ?>"<?php echo $arnsmesu_stay['select'] ? ' data-select="1"' : ''; ?> data-texts="<?php echo esc_attr( (string) wp_json_encode( $arnsmesu_texts ) ); ?>">
	<?php if ( '' !== trim( $arnsmesu_stay['heading'] ) ) : ?>
		<h2 class="arnsmesu-stay__heading"><?php echo esc_html( $arnsmesu_stay['heading'] ); ?></h2>
	<?php endif; ?>

	<noscript>
		<p class="arnsmesu-stay__noscript"><?php esc_html_e( 'The availability calendar needs JavaScript. Please turn it on in your browser, or contact us.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	</noscript>

	<div class="arnsmesu-stay-calendar__pager">
		<button type="button" class="arnsmesu-stay__link" data-earlier hidden><?php echo esc_html( $arnsmesu_texts['previous'] ); ?></button>
		<button type="button" class="arnsmesu-stay__link" data-later hidden><?php echo esc_html( $arnsmesu_texts['next'] ); ?></button>
	</div>

	<div class="arnsmesu-stay-calendar__months" data-months-list aria-busy="true"></div>

	<p class="arnsmesu-stay__status" role="status" aria-live="polite" data-status></p>

	<ul class="arnsmesu-stay-calendar__legend">
		<?php foreach ( array( 'available', 'few', 'full', 'closed' ) as $arnsmesu_state ) : ?>
			<li><span class="arnsmesu-stay-calendar__swatch is-<?php echo esc_attr( $arnsmesu_state ); ?>" aria-hidden="true"></span><?php echo esc_html( $arnsmesu_texts[ $arnsmesu_state ] ); ?></li>
		<?php endforeach; ?>
	</ul>
</div>
