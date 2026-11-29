<?php
/**
 * Setup wizard demos (VDX-F-072 b): the "Demo images" screen.
 *
 * Data in $arnsmesu_demo_media (ARNSMESU_Setup_Demo_Media::render()):
 *   demo, name (demo title), pack_name (file name of its pack), used (images the installed
 *   demo uses), in (imported so far), pack (a kept pack holds this demo), other (a kept pack
 *   holds other demos only), notice (code), counts (n imported, r refused, l left), continue
 *   (an import round follows by itself), max (largest upload in bytes).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_media_class = 'ARNSMESU_Setup_Demo_Media';
$arnsmesu_post_to     = admin_url( 'admin-post.php' );
$arnsmesu_left        = max( 0, $arnsmesu_demo_media['used'] - $arnsmesu_demo_media['in'] );
$arnsmesu_counts      = $arnsmesu_demo_media['counts'];
?>
<div class="wrap arnsmesu-demo-media">
	<h1><?php esc_html_e( 'Demo images', 'arn-smart-site-utilities-for-elementor' ); ?></h1>

	<?php if ( '' !== $arnsmesu_demo_media['notice'] ) : ?>
		<div class="notice <?php echo esc_attr( in_array( $arnsmesu_demo_media['notice'], array( 'imported', 'continue', 'removed' ), true ) ? 'notice-success' : 'notice-error' ); ?>" role="status">
			<p><?php echo esc_html( $arnsmesu_media_class::notice_text( $arnsmesu_demo_media['notice'] ) ); ?></p>
			<?php if ( $arnsmesu_counts['n'] || $arnsmesu_counts['r'] ) : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of images imported, 2: number of files refused. */
							__( 'Imported in this round: %1$d. Refused: %2$d (checksum or content not as the manifest says).', 'arn-smart-site-utilities-for-elementor' ),
							$arnsmesu_counts['n'],
							$arnsmesu_counts['r']
						)
					);
					?>
				</p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<p>
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: demo name, 2: number of images imported, 3: number of images the demo uses. */
				__( '%1$s: %2$d of %3$d demo images are in the Media Library. The others show placeholders.', 'arn-smart-site-utilities-for-elementor' ),
				$arnsmesu_demo_media['name'],
				$arnsmesu_demo_media['in'],
				$arnsmesu_demo_media['used']
			)
		);
		?>
	</p>
	<p class="description">
		<?php esc_html_e( 'The demo images are not part of the plugin. They come in a demo image pack (a ZIP file). When the images arrive, each placeholder is replaced, except where you have already chosen another image.', 'arn-smart-site-utilities-for-elementor' ); ?>
	</p>

	<?php if ( $arnsmesu_demo_media['pack'] ) : ?>
		<form method="post" action="<?php echo esc_url( $arnsmesu_post_to ); ?>" id="arnsmesu-demo-media-continue">
			<input type="hidden" name="action" value="<?php echo esc_attr( $arnsmesu_media_class::ACTION ); ?>">
			<input type="hidden" name="op" value="import">
			<?php wp_nonce_field( $arnsmesu_media_class::ACTION ); ?>
			<p>
				<?php esc_html_e( 'A checked pack is kept on the site.', 'arn-smart-site-utilities-for-elementor' ); ?>
				<?php submit_button( $arnsmesu_demo_media['continue'] ? __( 'Continue importing', 'arn-smart-site-utilities-for-elementor' ) : __( 'Import the images', 'arn-smart-site-utilities-for-elementor' ), 'primary', 'submit', false ); ?>
			</p>
		</form>
		<?php if ( $arnsmesu_demo_media['continue'] ) : ?>
			<?php wp_print_inline_script_tag( 'document.getElementById( "arnsmesu-demo-media-continue" ).submit();' ); ?>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( $arnsmesu_left > 0 ) : ?>
		<h2><?php esc_html_e( 'Upload the pack', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
		<form method="post" action="<?php echo esc_url( $arnsmesu_post_to ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="<?php echo esc_attr( $arnsmesu_media_class::ACTION ); ?>">
			<input type="hidden" name="op" value="upload">
			<?php wp_nonce_field( $arnsmesu_media_class::ACTION ); ?>
			<p>
				<label for="arnsmesu-demo-media-pack"><?php esc_html_e( 'Demo image pack (ZIP)', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
				<input type="file" id="arnsmesu-demo-media-pack" name="pack" accept=".zip,application/zip" aria-describedby="arnsmesu-demo-media-pack-help">
			</p>
			<p class="description" id="arnsmesu-demo-media-pack-help">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: pack file name, 2: largest upload size, e.g. "64 MB". */
						__( 'The file is called %1$s. This server accepts uploads up to %2$s; a larger pack can come from a link below.', 'arn-smart-site-utilities-for-elementor' ),
						'' !== $arnsmesu_demo_media['pack_name'] ? $arnsmesu_demo_media['pack_name'] : 'vendix-demo-media-*.zip',
						size_format( $arnsmesu_demo_media['max'] )
					)
				);
				?>
			</p>
			<?php submit_button( __( 'Upload and check', 'arn-smart-site-utilities-for-elementor' ), 'secondary', 'submit', false ); ?>
		</form>

		<h2><?php esc_html_e( 'Or download it from a link', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
		<form method="post" action="<?php echo esc_url( $arnsmesu_post_to ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $arnsmesu_media_class::ACTION ); ?>">
			<input type="hidden" name="op" value="link">
			<?php wp_nonce_field( $arnsmesu_media_class::ACTION ); ?>
			<p>
				<label for="arnsmesu-demo-media-link"><?php esc_html_e( 'Address of the pack', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
				<input type="url" id="arnsmesu-demo-media-link" name="link" class="large-text" placeholder="https://" aria-describedby="arnsmesu-demo-media-link-help">
			</p>
			<p class="description" id="arnsmesu-demo-media-link-help">
				<?php esc_html_e( 'The site downloads the pack from this address only when you click Download: https only, at most 200 MB; addresses of private or local networks are refused.', 'arn-smart-site-utilities-for-elementor' ); ?>
			</p>
			<?php submit_button( __( 'Download', 'arn-smart-site-utilities-for-elementor' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php endif; ?>

	<?php if ( $arnsmesu_demo_media['pack'] || $arnsmesu_demo_media['other'] ) : ?>
		<form method="post" action="<?php echo esc_url( $arnsmesu_post_to ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $arnsmesu_media_class::ACTION ); ?>">
			<input type="hidden" name="op" value="remove">
			<?php wp_nonce_field( $arnsmesu_media_class::ACTION ); ?>
			<p><?php submit_button( __( 'Remove the kept pack', 'arn-smart-site-utilities-for-elementor' ), 'link-delete', 'submit', false ); ?></p>
		</form>
	<?php endif; ?>
</div>
