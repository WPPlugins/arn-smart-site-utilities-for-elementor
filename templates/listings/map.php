<?php
/**
 * Listings: the map block that assets/js/listings-map.js draws. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/map.php; the class names and data-*
 * attributes are what the script reads.
 *
 * $arnsmesu_listing:
 *   tiles         tile address with {z}, {x} and {y};
 *   zoom          closest zoom when the map fits its markers;
 *   click_to_load whether the map waits for "Show map" (no tile request before);
 *   label         name of the map for assistive technology;
 *   host          host of the tile address (named in the note before loading);
 *   attribution   attribution text of the tiles (always visible);
 *   json          markers and texts as JSON, safe inside a script element;
 *   pick          '' or, for the location picker of the submission form, "<latitude input
 *                 ID>,<longitude input ID>,<decimals>" (data-pick).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_osm  = false !== stripos( $arnsmesu_listing['attribution'], 'OpenStreetMap' );
$arnsmesu_pick = isset( $arnsmesu_listing['pick'] ) ? (string) $arnsmesu_listing['pick'] : '';
?>
<div class="arnsmesu-lst arnsmesu-lst-map" data-tiles="<?php echo esc_attr( $arnsmesu_listing['tiles'] ); ?>" data-zoom="<?php echo esc_attr( (string) $arnsmesu_listing['zoom'] ); ?>" data-click-to-load="<?php echo $arnsmesu_listing['click_to_load'] ? '1' : '0'; ?>" data-label="<?php echo esc_attr( $arnsmesu_listing['label'] ); ?>"<?php echo '' !== $arnsmesu_pick ? ' data-pick="' . esc_attr( $arnsmesu_pick ) . '"' : ''; ?>>
	<?php if ( $arnsmesu_listing['click_to_load'] ) : ?>
		<div class="arnsmesu-lst-map__placeholder">
			<button type="button" class="arnsmesu-lst-button arnsmesu-lst-map__load"><?php esc_html_e( 'Show map', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			<p class="arnsmesu-lst-map__note">
				<?php
				/* translators: %s: host name of the map images, e.g. tile.openstreetmap.org. */
				echo esc_html( sprintf( __( 'The map images load from %s after you choose Show map.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_listing['host'] ) );
				?>
			</p>
		</div>
	<?php endif; ?>
	<p class="arnsmesu-lst-map__attribution">
		<?php if ( $arnsmesu_osm ) : ?>
			<a href="https://www.openstreetmap.org/copyright" rel="noopener"><?php echo esc_html( $arnsmesu_listing['attribution'] ); ?></a>
		<?php else : ?>
			<?php echo esc_html( $arnsmesu_listing['attribution'] ); ?>
		<?php endif; ?>
	</p>
	<script type="application/json" class="arnsmesu-lst-map__data"><?php echo $arnsmesu_listing['json']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & escaped (ARNSMESU_Listings_Map::json()). ?></script>
</div>
