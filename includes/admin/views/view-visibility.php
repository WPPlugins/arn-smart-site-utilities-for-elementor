<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
( function () use ( $s ) {
?>
				<section id="arnsmesu-panel-visibility" class="arnsmesu-panel arnsmesu-engine<?php echo ! empty( $s['visibility_engine_enabled'] ) ? ' is-engine-enabled' : ''; ?>" data-arnsmesu-engine hidden>
					<div class="arnsmesu-engine__header">
						<div>
							<h2><?php esc_html_e( 'ARN Smart SEO & Visibility Engine', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'ARN produces no SEO metadata, Schema, analysis or sitemap changes until you explicitly enable this engine. AI Media has its own switch and can run independently.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						</div>
						<span class="arnsmesu-engine__status" data-arnsmesu-engine-status data-enabled-label="<?php esc_attr_e( 'Enabled', 'arn-smart-site-utilities-for-elementor' ); ?>" data-disabled-label="<?php esc_attr_e( 'Disabled', 'arn-smart-site-utilities-for-elementor' ); ?>"><?php echo ! empty( $s['visibility_engine_enabled'] ) ? esc_html__( 'Enabled', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Disabled', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					</div>
					<div class="arnsmesu-engine__master arnsmesu-toggle-field">
						<label for="arnsmesu-visibility-engine-enabled">
							<input id="arnsmesu-visibility-engine-enabled" type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[visibility_engine_enabled]" value="1" <?php checked( ! empty( $s['visibility_engine_enabled'] ) ); ?> data-arnsmesu-engine-toggle>
							<span><strong><?php esc_html_e( 'Enable ARN Smart SEO & Visibility Engine', 'arn-smart-site-utilities-for-elementor' ); ?></strong><small><?php esc_html_e( 'Turn this on only when ARN Smart Site Utilities for Elementor will manage the site’s visibility layer.', 'arn-smart-site-utilities-for-elementor' ); ?></small></span>
						</label>
					</div>
					<?php if ( ARNSMESU_Sitemap::external_seo_active() ) : ?>
						<div class="arnsmesu-notice arnsmesu-notice--warning"><p><strong><?php esc_html_e( 'Another SEO plugin is active.', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <?php esc_html_e( 'ARN will continue suppressing duplicate metadata, Schema and sitemap control even if this engine is enabled.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
					<?php endif; ?>
					<?php if ( ! get_option( 'blog_public' ) ) : ?>
						<div class="arnsmesu-notice arnsmesu-notice--warning">
							<p>
								<strong><?php esc_html_e( 'Search engines are discouraged on this site.', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
								<?php esc_html_e( 'In Settings → Reading, “Discourage search engines from indexing this site” is checked, so every page gets noindex, nofollow. The default robots below and the robots field of each page cannot change that.', 'arn-smart-site-utilities-for-elementor' ); ?>
								<a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>"><?php esc_html_e( 'Open Reading settings', 'arn-smart-site-utilities-for-elementor' ); ?></a>
							</p>
						</div>
					<?php endif; ?>

					<?php if (
						get_option( 'blog_public' )
						&& ! empty( $s['visibility_engine_enabled'] )
						&& ! empty( $s['seo_enabled'] )
						&& ! ARNSMESU_Sitemap::external_seo_active()
						&& in_array( 'noindex', array_map( 'trim', explode( ',', $s['default_robots'] ) ), true )
					) : ?>
						<div class="arnsmesu-notice arnsmesu-notice--warning">
							<p><strong><?php esc_html_e( 'Default robots request noindex.', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <?php esc_html_e( 'Pages without their own robots directive inherit this request. Review page overrides before changing the default. This is a saved-setting warning, not a live indexing check.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						</div>
					<?php endif; ?>

					<fieldset class="arnsmesu-engine__settings" data-arnsmesu-engine-settings>
						<legend class="screen-reader-text"><?php esc_html_e( 'SEO and visibility settings', 'arn-smart-site-utilities-for-elementor' ); ?></legend>

						<section id="arnsmesu-visibility-panel-seo" role="tabpanel" aria-labelledby="arnsmesu-section-tab-visibility-seo" class="arnsmesu-subpanel is-active">
					<h2><?php esc_html_e( 'SEO Settings', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<?php self::toggle( 'seo_enabled', __( 'Enable ARN SEO output', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'analysis_enabled', __( 'Enable SEO / GEO / AIO readiness scoring', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'social_meta_enabled', __( 'Output Open Graph and X/Twitter metadata', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php /* translators: 1: %title%, 2: %excerpt%, 3: %sitename%; template tokens the user types as they are. */ ?>
					<?php self::text_field( 'default_meta_title', __( 'Default title template', 'arn-smart-site-utilities-for-elementor' ), $s, sprintf( __( 'Use %1$s, %2$s and %3$s. Leave empty for WordPress defaults.', 'arn-smart-site-utilities-for-elementor' ), '%title%', '%excerpt%', '%sitename%' ) ); ?>
					<?php /* translators: 1: %excerpt%, 2: %title%, 3: %sitename%; template tokens the user types as they are. */ ?>
					<?php self::textarea_field( 'default_meta_description', __( 'Default meta description', 'arn-smart-site-utilities-for-elementor' ), $s, sprintf( __( 'Used where a page has no description or text of its own. With %1$s it is the template of every page without its own description; %2$s and %3$s also work.', 'arn-smart-site-utilities-for-elementor' ), '%excerpt%', '%title%', '%sitename%' ) ); ?>
					<?php self::media_field( 'default_social_image', __( 'Default social sharing image', 'arn-smart-site-utilities-for-elementor' ), $s, 'image' ); ?>
					<?php self::text_field( 'twitter_site', __( 'X/Twitter site account', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Example: @arnsmart', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<div class="arnsmesu-field">
						<label for="arnsmesu-default-robots"><?php esc_html_e( 'Default robots', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<select id="arnsmesu-default-robots" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_robots]">
							<?php foreach ( array( 'index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow' ) as $robots ) : ?>
								<option value="<?php echo esc_attr( $robots ); ?>" <?php selected( $s['default_robots'], $robots ); ?>><?php echo esc_html( $robots ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="arnsmesu-notice">
						<p><?php esc_html_e( 'Each page and post also receives an ARN SEO panel for custom title, description, canonical URL and robots directives.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
						</section>

						<section id="arnsmesu-visibility-panel-sitemap" role="tabpanel" aria-labelledby="arnsmesu-section-tab-visibility-sitemap" class="arnsmesu-subpanel" hidden>
					<h2><?php esc_html_e( 'Clean XML Sitemap', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Nothing enters the sitemap merely because a plugin registered a public post type. Select each real content source deliberately.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::toggle( 'sitemap_enabled', __( 'Enable ARN-controlled WordPress sitemap', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'sitemap_exclude_noindex', __( 'Automatically exclude noindex content', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'sitemap_users', __( 'Include author archives', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<div class="arnsmesu-field">
						<label><strong><?php esc_html_e( 'Content types included', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
						<div class="arnsmesu-check-grid">
						<?php $sitemap_types = ARNSMESU_Sitemap::selected_post_types(); // The types the sitemap lists now, a store's products included until the types are chosen. ?>
						<?php foreach ( ARNSMESU_Sitemap::eligible_post_types() as $type => $object ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[sitemap_post_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $sitemap_types, true ) ); ?>> <span><?php echo esc_html( $object->labels->name ); ?> <code><?php echo esc_html( $type ); ?></code></span></label>
						<?php endforeach; ?>
						</div>
					</div>
					<div class="arnsmesu-field">
						<label><strong><?php esc_html_e( 'Taxonomy archives included', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
						<div class="arnsmesu-check-grid">
						<?php foreach ( ARNSMESU_Sitemap::eligible_taxonomies() as $taxonomy => $object ) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[sitemap_taxonomies][]" value="<?php echo esc_attr( $taxonomy ); ?>" <?php checked( in_array( $taxonomy, (array) $s['sitemap_taxonomies'], true ) ); ?>> <span><?php echo esc_html( $object->labels->name ); ?> <code><?php echo esc_html( $taxonomy ); ?></code></span></label>
						<?php endforeach; ?>
						</div>
					</div>
					<?php self::text_field( 'sitemap_excluded_ids', __( 'Excluded content IDs', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Comma-separated IDs. Password-protected content and builder templates are always excluded.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<div class="arnsmesu-field"><label for="arnsmesu-sitemap-max-urls"><?php esc_html_e( 'Maximum URLs per sitemap part', 'arn-smart-site-utilities-for-elementor' ); ?></label><input id="arnsmesu-sitemap-max-urls" type="number" min="100" max="2000" step="100" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[sitemap_max_urls]" value="<?php echo esc_attr( $s['sitemap_max_urls'] ); ?>"></div>
					<div class="arnsmesu-notice"><p><strong><?php esc_html_e( 'Sitemap URL:', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <code><?php echo esc_html( home_url( '/wp-sitemap.xml' ) ); ?></code></p><?php if ( ARNSMESU_Sitemap::external_seo_active() ) : ?><p><?php esc_html_e( 'Another SEO system is active. ARN keeps its analyzer available but does not take over that plugin’s sitemap output.', 'arn-smart-site-utilities-for-elementor' ); ?></p><?php endif; ?></div>
						</section>

						<section id="arnsmesu-visibility-panel-schema" role="tabpanel" aria-labelledby="arnsmesu-section-tab-visibility-schema" class="arnsmesu-subpanel" hidden>
					<h2><?php esc_html_e( 'Schema Settings', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<?php self::toggle( 'schema_enabled', __( 'Enable JSON-LD schema', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'website_schema_enabled', __( 'Output WebSite schema', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::toggle( 'breadcrumb_schema_enabled', __( 'Output breadcrumb schema', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_name', __( 'Organization name', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use Global Company Information.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_legal_name', __( 'Legal name', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_url', __( 'Organization URL', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use the global site URL.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::media_field( 'organization_logo', __( 'Organization logo', 'arn-smart-site-utilities-for-elementor' ), $s, 'image' ); ?>
					<?php self::text_field( 'organization_type', __( 'Schema type', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Examples: Organization, LocalBusiness, Corporation.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_phone', __( 'Phone', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use Phone 1.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_email', __( 'Email', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use the global site email.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_address', __( 'Street address', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional Schema override. Leave empty to use the global company address.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_city', __( 'City', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_region', __( 'Region', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_postcode', __( 'Postcode', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_country', __( 'Country code', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Example: SA, TR, GB.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_founding_date', __( 'Founding date', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Use YYYY or YYYY-MM-DD.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_price_range', __( 'Price range', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Useful for LocalBusiness, for example $$ or SAR 500–5000.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'organization_languages', __( 'Languages', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'One language or code per line.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::textarea_field( 'organization_area_served', __( 'Areas served', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'One city, region or country per line.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'organization_contact_type', __( 'Contact point type', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					<?php self::text_field( 'organization_contact_url', __( 'Contact page URL', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
						</section>
							</fieldset>
					</section>
<?php
} )();
