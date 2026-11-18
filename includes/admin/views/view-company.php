<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
( function () use ( $s ) {
?>
				<section id="arnsmesu-panel-company-information" role="tabpanel" aria-labelledby="arnsmesu-section-tab-company-information" class="arnsmesu-panel" data-panel="company-information" hidden>
					<h2><?php esc_html_e( 'Company Information', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Enter shared site and company details once, then reuse them anywhere with the listed shortcodes.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::text_field( 'global_site_name', __( 'Site name', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_site_name]' ); ?>
					<?php self::text_field( 'global_site_email', __( 'Company email', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Shown to visitors by [arnsmesu_site_mail], Header & Footer and Company Information. Leave empty to show no email address.', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'global_site_url', __( 'Site URL', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_site_link]' ); ?>
					<?php self::text_field( 'global_company_name', __( 'Company full name', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_name]' ); ?>
					<?php self::text_field( 'global_company_short_name', __( 'Company short name', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_name_short]' ); ?>
					<?php self::textarea_field( 'global_company_address', __( 'Company address', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_address]' ); ?>
					<?php self::text_field( 'global_company_phone_1', __( 'Phone 1', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_phone]' ); ?>
					<?php self::text_field( 'global_company_phone_2', __( 'Phone 2', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Optional. Both numbers are returned by [arnsmesu_company_phone].', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::media_field( 'global_company_logo', __( 'Company logo', 'arn-smart-site-utilities-for-elementor' ), $s, 'image' ); ?>
					<?php /* translators: %s: shortcode. */ self::text_field( 'global_company_whatsapp', __( 'WhatsApp number', 'arn-smart-site-utilities-for-elementor' ), $s, sprintf( __( 'International format with the country code, for example +44 20 7946 0958 (WhatsApp links need it). Shortcode: %s', 'arn-smart-site-utilities-for-elementor' ), '[arnsmesu_company_whatsapp]' ) ); ?>
					<?php self::textarea_field( 'global_company_hours', __( 'Working hours', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_hours]' ); ?>
					<?php self::text_field( 'global_company_map_url', __( 'Map URL', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_map]' ); ?>
					<div class="arnsmesu-notice">
						<p><strong><?php esc_html_e( 'Date shortcode:', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <code>[arnsmesu_current_date]</code> <?php esc_html_e( 'uses the WordPress timezone and date format.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<p><strong><?php esc_html_e( 'Universal value:', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <code>[arnsmesu_company_value field="company_name" fallback="Fallback" format="text"]</code></p>
						<p><strong><?php esc_html_e( 'Dynamic link:', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <code>[arnsmesu_company_link type="whatsapp" label="WhatsApp"]</code></p>
					</div>
				</section>

				<section id="arnsmesu-panel-company-legal" role="tabpanel" aria-labelledby="arnsmesu-section-tab-company-legal" class="arnsmesu-panel" data-panel="company-legal" hidden>
					<h2><?php esc_html_e( 'Legal Information', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Keep legal and commercial registration details available to footers, documents and dynamic content.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php self::text_field( 'global_company_legal_name', __( 'Legal company name', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_legal_name]' ); ?>
					<?php self::text_field( 'global_company_tax_office', __( 'Tax office', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_tax]' ); ?>
					<?php self::text_field( 'global_company_tax_number', __( 'Tax number', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Combined with the tax office in [arnsmesu_company_tax].', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php self::text_field( 'global_company_trade_registry', __( 'Trade registry number', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_trade_registry]' ); ?>
					<?php self::text_field( 'global_company_mersis_number', __( 'MERSIS / company registry ID', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_mersis]' ); ?>
					<?php self::text_field( 'global_company_chamber_number', __( 'Chamber registration number', 'arn-smart-site-utilities-for-elementor' ), $s, '[arnsmesu_company_chamber]' ); ?>
				</section>

				<section id="arnsmesu-panel-company-social" role="tabpanel" aria-labelledby="arnsmesu-section-tab-company-social" class="arnsmesu-panel" data-panel="company-social" hidden>
					<h2><?php esc_html_e( 'Social Media', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Manage the official social profile URLs reused by Site Utilities widgets, templates and structured company content.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php foreach ( array( 'facebook', 'instagram', 'linkedin', 'x', 'youtube', 'tiktok' ) as $network ) : ?>
						<?php self::text_field( 'global_social_' . $network, ucfirst( $network ), $s, '[arnsmesu_company_social network="' . $network . '"]' ); ?>
					<?php endforeach; ?>
				</section>
<?php
} )();
