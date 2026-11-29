<?php
/**
 * Listings: the search form (GET). A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/search.php.
 *
 * $arnsmesu_listing:
 *   type      post type;
 *   id        ID of the form;
 *   action    address the form is sent to;
 *   hidden    hidden fields, each array( 'name', 'value' );
 *   keyword   the keyword searched for;
 *   controls  filters shown at once (ARNSMESU_Listings_Frontend::controls()), each printed by
 *             the search-control template;
 *   more      the other filters, under "More filters";
 *   more_open whether one of the other filters is in use;
 *   reset     address of the search without filters.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form class="arnsmesu-lst arnsmesu-lst-search" id="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>" role="search" method="get" action="<?php echo esc_url( $arnsmesu_listing['action'] ); ?>" data-arnsmesu-search>
	<?php foreach ( $arnsmesu_listing['hidden'] as $arnsmesu_hidden ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $arnsmesu_hidden['name'] ); ?>" value="<?php echo esc_attr( $arnsmesu_hidden['value'] ); ?>">
	<?php endforeach; ?>
	<div class="arnsmesu-lst-search__fields">
		<div class="arnsmesu-lst-field arnsmesu-lst-field--keyword">
			<label class="arnsmesu-lst-field__label" for="<?php echo esc_attr( $arnsmesu_listing['id'] . '-q' ); ?>"><?php esc_html_e( 'Keyword', 'arn-smart-site-utilities-for-elementor' ); ?></label>
			<input class="arnsmesu-lst-input" type="search" id="<?php echo esc_attr( $arnsmesu_listing['id'] . '-q' ); ?>" name="lf_q" value="<?php echo esc_attr( $arnsmesu_listing['keyword'] ); ?>" maxlength="100">
		</div>
		<?php
		foreach ( $arnsmesu_listing['controls'] as $arnsmesu_control ) {
			echo ARNSMESU_Listings_Frontend::template( 'search-control', $arnsmesu_control ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its output.
		}
		?>
	</div>
	<?php if ( array() !== $arnsmesu_listing['more'] ) : ?>
		<details class="arnsmesu-lst-search__more"<?php echo $arnsmesu_listing['more_open'] ? ' open' : ''; ?>>
			<summary class="arnsmesu-lst-search__more-toggle"><?php esc_html_e( 'More filters', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
			<div class="arnsmesu-lst-search__fields">
				<?php
				foreach ( $arnsmesu_listing['more'] as $arnsmesu_control ) {
					echo ARNSMESU_Listings_Frontend::template( 'search-control', $arnsmesu_control ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes its output.
				}
				?>
			</div>
		</details>
	<?php endif; ?>
	<div class="arnsmesu-lst-search__actions">
		<button type="submit" class="arnsmesu-lst-button"><?php esc_html_e( 'Search', 'arn-smart-site-utilities-for-elementor' ); ?></button>
		<a class="arnsmesu-lst-search__reset" href="<?php echo esc_url( $arnsmesu_listing['reset'] ); ?>"><?php esc_html_e( 'Clear filters', 'arn-smart-site-utilities-for-elementor' ); ?></a>
	</div>
</form>
