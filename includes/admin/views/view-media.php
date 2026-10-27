<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/*
 * AI Media. One page for the media AI: while licensed ARN WebPix Pro owns media work it shows
 * only a link to WebPix; otherwise its tabs are General (the settings form, under a note with
 * a link to Vendix while ARN Smart Vendix has taken Media Intelligence over: ARNSMESU_Pro_Handover),
 * Media Library (the Media Intelligence list, or a note then) and AI Connection (the state of ARN Free AI, which holds the
 * provider, key, prices and limits under Settings → ARN Free AI). The library has its own
 * filter form, so it is drawn after the settings form, never inside it.
 */
( function () use ( $s ) {
	if ( ARNSMESU_AI_Media::webpix_owns_media() ) {
		?>
		<section class="arnsmesu-panel arnsmesu-media-links">
			<h2><?php esc_html_e( 'Media AI is managed by ARN WebPix', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<p class="description"><?php esc_html_e( 'ARN WebPix Pro is active and licensed on this site, so it writes alt text, suggests titles and file names and handles reversible renames. Changes made here earlier can be undone in WebPix too.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( ARNSMESU_AI_Media::webpix_media_url() ); ?>"><?php esc_html_e( 'Open WebPix Media AI', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
		</section>
		<?php
		return;
	}

	$arnsmesu_library = ARNSMESU_Media_Intelligence::library_requested();
	self::render_section_tabs( 'media', $arnsmesu_library ? 'media-library' : '' );
	?>
	<form method="post" action="options.php" class="arnsmesu-settings-form">
		<?php settings_fields( 'arnsmesu_settings_group' ); ?>
		<input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[_settings_scope]" value="media">
		<section id="arnsmesu-media-panel-general" role="tabpanel" aria-labelledby="arnsmesu-section-tab-media-general" class="arnsmesu-panel"<?php echo $arnsmesu_library ? ' hidden' : ''; ?>>
			<h2><?php esc_html_e( 'AI Media Intelligence', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<?php self::render_handover_note( 'media' ); ?>
			<p class="description"><?php esc_html_e( 'Generate contextual filename, title, slug and image alt previews. Physical file changes always use a reversible transaction.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php self::toggle( 'media_intelligence_enabled', __( 'Enable Media Intelligence admin and processing hooks', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
			<?php self::toggle( 'media_auto_alt_enabled', __( 'Automatically prepare missing alt text for new images', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
			<div class="arnsmesu-notice"><p><?php esc_html_e( 'Automatic alt remains review-first: decorative images are skipped and low-confidence suggestions stay in the review queue.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
			<?php submit_button( __( 'Save Site Utilities Settings', 'arn-smart-site-utilities-for-elementor' ), 'primary', 'submit', true, array( 'id' => 'arnsmesu-media-save-general' ) ); ?>
		</section>
	</form>
	<section id="arnsmesu-media-panel-library" role="tabpanel" aria-labelledby="arnsmesu-section-tab-media-library" class="arnsmesu-panel arnsmesu-media-links"<?php echo $arnsmesu_library ? '' : ' hidden'; ?>>
		<h2><?php esc_html_e( 'Media Library', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
		<?php if ( ARNSMESU_Pro_Handover::handles( 'media' ) ) : ?>
			<div class="arnsmesu-notice"><p><?php esc_html_e( 'ARN Smart Vendix runs Media Intelligence on this site. Review and apply media suggestions in ARN Vendix → AI Media.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php elseif ( ! empty( $s['media_intelligence_enabled'] ) ) : ?>
			<?php ARNSMESU_Media_Intelligence::render_library(); ?>
		<?php else : ?>
			<div class="arnsmesu-notice"><p><?php esc_html_e( 'Turn on "Enable Media Intelligence admin and processing hooks" in the General tab and save to review and apply media suggestions here.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php endif; ?>
	</section>
	<section id="arnsmesu-media-panel-provider" role="tabpanel" aria-labelledby="arnsmesu-section-tab-media-provider" class="arnsmesu-panel" hidden>
		<h2><?php esc_html_e( 'AI Connection', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Media suggestions use ARN Free AI, the AI connection shared by the ARN Free plugins on this site. The provider, your own API key, the model, prices and monthly limits are set there, and requests go only to the provider you choose.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<div class="arnsmesu-notice">
			<p><?php echo esc_html( ARNSMESU_AI_Media::connection_status() ); ?></p>
			<p><?php echo esc_html( ARNSMESU_AI_Media::month_usage_line() ); ?></p>
		</div>
		<p><a class="button button-primary" href="<?php echo esc_url( arn_free_ai_url() ); ?>"><?php esc_html_e( 'Open Settings → ARN Free AI', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
	</section>
	<?php
} )();
