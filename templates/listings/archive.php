<?php
/**
 * Listings: a listing archive in the Vendix theme's archive location (no other layout took
 * it) — title, search form, results of the archive's own query and the map. A theme replaces
 * it with arn-smart-site-utilities-for-elementor/listings/archive.php.
 *
 * $arnsmesu_listing:
 *   type         post type;
 *   title        archive title (HTML of get_the_archive_title());
 *   description  archive description (HTML) or '';
 *   search       search form (escaped HTML);
 *   results      results (escaped HTML);
 *   map          map block (escaped HTML) or ''.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="vt-content-area vt-container arnsmesu-lst-page">
	<main id="content" class="site-main">
		<header class="arnsmesu-lst-page__header">
			<h1 class="arnsmesu-lst-page__title"><?php echo wp_kses_post( $arnsmesu_listing['title'] ); ?></h1>
			<?php if ( '' !== trim( (string) $arnsmesu_listing['description'] ) ) : ?>
				<div class="arnsmesu-lst-page__description"><?php echo wp_kses_post( $arnsmesu_listing['description'] ); ?></div>
			<?php endif; ?>
		</header>
		<?php echo $arnsmesu_listing['search']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped search form. ?>
		<?php echo $arnsmesu_listing['results']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped results. ?>
		<?php echo $arnsmesu_listing['map']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped map block. ?>
	</main>
</div>
