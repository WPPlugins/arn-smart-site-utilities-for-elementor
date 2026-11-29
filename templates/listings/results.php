<?php
/**
 * Listings: search results — the number found, the order, the cards and the page links. A
 * theme replaces it with arn-smart-site-utilities-for-elementor/listings/results.php.
 *
 * $arnsmesu_listing:
 *   type    post type;
 *   id      ID of the block;
 *   found   number of listings found;
 *   count   that number as a sentence;
 *   sorts   order => label;
 *   sort    current order;
 *   action  address of the order form (GET);
 *   hidden  the search as hidden fields, each array( 'name', 'value' );
 *   grid    the cards (escaped HTML; '' when none was found);
 *   pages   page links (escaped HTML or '').
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="arnsmesu-lst arnsmesu-lst-results" id="<?php echo esc_attr( $arnsmesu_listing['id'] ); ?>">
	<div class="arnsmesu-lst-results__bar">
		<p class="arnsmesu-lst-results__count" role="status"><?php echo esc_html( $arnsmesu_listing['count'] ); ?></p>
		<?php if ( count( $arnsmesu_listing['sorts'] ) > 1 && $arnsmesu_listing['found'] > 1 ) : ?>
			<form class="arnsmesu-lst-sort" method="get" action="<?php echo esc_url( $arnsmesu_listing['action'] ); ?>">
				<?php foreach ( $arnsmesu_listing['hidden'] as $arnsmesu_hidden ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $arnsmesu_hidden['name'] ); ?>" value="<?php echo esc_attr( $arnsmesu_hidden['value'] ); ?>">
				<?php endforeach; ?>
				<label class="arnsmesu-lst-sort__label" for="<?php echo esc_attr( $arnsmesu_listing['id'] . '-sort' ); ?>"><?php esc_html_e( 'Sort by', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<select class="arnsmesu-lst-select" id="<?php echo esc_attr( $arnsmesu_listing['id'] . '-sort' ); ?>" name="lf_sort">
					<?php foreach ( $arnsmesu_listing['sorts'] as $arnsmesu_sort => $arnsmesu_label ) : ?>
						<option value="<?php echo esc_attr( $arnsmesu_sort ); ?>"<?php selected( $arnsmesu_listing['sort'], $arnsmesu_sort ); ?>><?php echo esc_html( $arnsmesu_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="arnsmesu-lst-button arnsmesu-lst-button--quiet"><?php esc_html_e( 'Sort', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $arnsmesu_listing['grid'] ) : ?>
		<?php echo $arnsmesu_listing['grid']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped cards. ?>
	<?php else : ?>
		<p class="arnsmesu-lst-empty"><?php esc_html_e( 'No listings match your search. Try fewer filters.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
	<?php endif; ?>
	<?php echo $arnsmesu_listing['pages']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped page links. ?>
</div>
