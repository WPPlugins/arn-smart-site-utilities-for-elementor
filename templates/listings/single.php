<?php
/**
 * Listings: a listing in the Vendix theme's single location (no other layout took it) — the
 * details block with the title and the content. A password-protected listing shows its title
 * and the password form only. A theme replaces it with
 * arn-smart-site-utilities-for-elementor/listings/single.php.
 *
 * $arnsmesu_listing: no data; the template runs the main loop.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="vt-content-area vt-container arnsmesu-lst-page">
	<main id="content" class="site-main">
		<?php while ( have_posts() ) : ?>
			<?php the_post(); ?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'arnsmesu-lst-single' ); ?>>
				<?php if ( post_password_required() ) : ?>
					<h1 class="arnsmesu-lst-details__title"><?php echo esc_html( get_the_title() ); ?></h1>
					<?php echo get_the_password_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress's own form. ?>
				<?php else : ?>
					<?php
					echo ARNSMESU_Listings_Frontend::details_block( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The details template escapes its output.
						get_post(),
						array(
							'title'   => true,
							'content' => true,
						)
					);
					?>
				<?php endif; ?>
			</article>
		<?php endwhile; ?>
	</main>
</div>
