<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
( function () use ( $s ) {
?>
				<section id="arnsmesu-panel-icons" role="tabpanel" aria-labelledby="arnsmesu-tab-icons" class="arnsmesu-panel" data-panel="icons" hidden>
					<div class="arnsmesu-icon-manager" data-arnsmesu-icon-manager>
						<div class="arnsmesu-icon-manager__header">
							<div><h2><?php esc_html_e( 'ARN Smart Icon Manager', 'arn-smart-site-utilities-for-elementor' ); ?></h2><p class="description"><?php esc_html_e( 'Start with the curated default selection. Add only the individual icons or complete categories this website needs.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
							<div class="arnsmesu-icon-manager__total"><strong data-arnsmesu-active-count>0</strong><span><?php esc_html_e( 'active icons', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
						</div>
						<div class="arnsmesu-icon-manager__summary">
							<div><strong data-arnsmesu-default-count>0</strong><span><?php esc_html_e( 'Default icons', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
							<div><strong data-arnsmesu-my-count><?php echo esc_html( count( (array) $s['my_icons'] ) ); ?></strong><span><?php esc_html_e( 'My Icons', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
							<div><strong data-arnsmesu-category-count><?php echo esc_html( count( (array) $s['enabled_icon_categories'] ) ); ?></strong><span><?php esc_html_e( 'Enabled categories', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
						</div>
						<div data-arnsmesu-my-inputs><?php foreach ( (array) $s['my_icons'] as $icon_id ) : ?><input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[my_icons][]" value="<?php echo esc_attr( $icon_id ); ?>"><?php endforeach; ?></div>
						<div class="arnsmesu-icon-manager__tools">
							<input type="search" class="regular-text" placeholder="<?php esc_attr_e( 'Search categories or icons…', 'arn-smart-site-utilities-for-elementor' ); ?>" data-arnsmesu-icon-search>
							<select data-arnsmesu-category-select><option value=""><?php esc_html_e( 'Choose a category', 'arn-smart-site-utilities-for-elementor' ); ?></option></select>
							<button type="button" class="button" data-arnsmesu-clear-my><?php esc_html_e( 'Clear My Icons', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						</div>
						<div class="arnsmesu-icon-manager__body">
							<div class="arnsmesu-icon-categories" data-arnsmesu-categories aria-live="polite"></div>
							<div class="arnsmesu-icon-browser">
								<div class="arnsmesu-icon-browser__heading"><div><h3 data-arnsmesu-browser-title><?php esc_html_e( 'Select a category', 'arn-smart-site-utilities-for-elementor' ); ?></h3><p data-arnsmesu-browser-help><?php esc_html_e( 'Open a category to choose individual icons.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div><button type="button" class="button button-primary" data-arnsmesu-add-visible disabled><?php esc_html_e( 'Add Selected to My Icons', 'arn-smart-site-utilities-for-elementor' ); ?></button></div>
								<div class="arnsmesu-icon-grid" data-arnsmesu-icon-grid></div>
								<div class="arnsmesu-icon-pagination" data-arnsmesu-icon-pagination hidden><span data-arnsmesu-icon-page-status></span></div>
							</div>
						</div>
						<p class="description arnsmesu-icon-manager__footnote"><?php esc_html_e( 'Disabling a category only removes it from new selections. Icons already saved in Elementor content continue to render.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
				</section>
<?php
} )();
