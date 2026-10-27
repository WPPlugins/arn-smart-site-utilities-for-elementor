<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( function () use ( $s ) {
	$option = ARNSMESU_Admin::OPTION_KEY;

	$font_select = static function ( $key, $label, $empty_label ) use ( $s, $option ) {
		$value = (string) ( $s[ $key ] ?? '' );
		?>
		<div class="arnsmesu-field arnsmesu-font-assignment">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<select id="arnsmesu-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $option ); ?>[<?php echo esc_attr( $key ); ?>]">
				<option value="" <?php selected( $value, '' ); ?>><?php echo esc_html( $empty_label ); ?></option>
				<?php foreach ( ARNSMESU_Design_System::font_options( $value ) as $group => $fonts ) : ?>
					<optgroup label="<?php echo esc_attr( $group ); ?>">
						<?php foreach ( $fonts as $font_value => $font_label ) : ?>
							<option value="<?php echo esc_attr( $font_value ); ?>" <?php selected( $value, (string) $font_value ); ?>><?php echo esc_html( $font_label ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	};

	$weight_select = static function ( $key, $label ) use ( $s, $option ) {
		$value = (string) ( $s[ $key ] ?? '400' );
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
			<select id="arnsmesu-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $option ); ?>[<?php echo esc_attr( $key ); ?>]">
				<?php foreach ( range( 100, 900, 100 ) as $weight ) : ?>
					<option value="<?php echo esc_attr( $weight ); ?>" <?php selected( $value, (string) $weight ); ?>><?php echo esc_html( $weight ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	};

	$color_labels = array(
		'primary'    => __( 'Primary', 'arn-smart-site-utilities-for-elementor' ),
		'secondary'  => __( 'Secondary', 'arn-smart-site-utilities-for-elementor' ),
		'accent'     => __( 'Accent', 'arn-smart-site-utilities-for-elementor' ),
		'heading'    => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
		'text'       => __( 'Text', 'arn-smart-site-utilities-for-elementor' ),
		'link'       => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
		'link_hover' => __( 'Link Hover', 'arn-smart-site-utilities-for-elementor' ),
		'muted'      => __( 'Muted', 'arn-smart-site-utilities-for-elementor' ),
		'border'     => __( 'Border', 'arn-smart-site-utilities-for-elementor' ),
		'bg_light'   => __( 'Light Background', 'arn-smart-site-utilities-for-elementor' ),
		'bg_dark'    => __( 'Dark Background', 'arn-smart-site-utilities-for-elementor' ),
	);

	// The preview shows the saved fonts: a family, then the fallback stack.
	$preview_font = static function ( $family, $weight ) use ( $s ) {
		$stack = '' !== (string) $family ? '"' . str_replace( '"', '', $family ) . '",' . $s['design_font_fallback'] : $s['design_font_fallback'];
		return 'font-family:' . $stack . ( '' !== (string) $weight ? ';font-weight:' . (int) $weight : '' );
	};
	$body_font    = (string) $s['design_font_ltr'];
	$heading_font = '' !== (string) $s['design_heading_font_ltr'] ? (string) $s['design_heading_font_ltr'] : $body_font;
	?>
				<section id="arnsmesu-panel-design" class="arnsmesu-panel arnsmesu-design">
					<div class="arnsmesu-design-header">
						<div>
							<h2><?php esc_html_e( 'Global Design System', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
							<p class="description"><?php esc_html_e( 'Set the brand colors and fonts once. ARN widgets, the Header & Footer Builder and, if you choose, the whole site use them.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						</div>
						<?php self::toggle( 'design_system_enabled', __( 'Enable Design System', 'arn-smart-site-utilities-for-elementor' ), $s ); ?>
					</div>

					<?php if ( empty( $s['design_system_enabled'] ) ) : ?>
						<div class="arnsmesu-notice arnsmesu-notice--warning"><p><strong><?php esc_html_e( 'The Design System is off.', 'arn-smart-site-utilities-for-elementor' ); ?></strong> <?php esc_html_e( 'Colors and typography are saved but not used on the site.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
					<?php endif; ?>

					<?php
					// Right after a save, settings_errors() has already printed that save's font warnings at the top.
					$reported_notices = wp_list_pluck( get_settings_errors( self::OPTION_KEY ), 'message' );
					?>
					<?php foreach ( array_diff( ARNSMESU_Google_Fonts::failure_notices( $s ), $reported_notices ) as $font_notice ) : ?>
						<div class="arnsmesu-notice arnsmesu-notice--warning">
							<p><?php echo esc_html( $font_notice ); ?></p>
						</div>
					<?php endforeach; ?>

					<div class="arnsmesu-design-scope">
						<div>
							<strong><?php esc_html_e( 'Application scope', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
							<span><?php esc_html_e( 'Typography set on an Elementor element always has priority.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						</div>
						<select id="arnsmesu-design-apply-scope" name="<?php echo esc_attr( $option ); ?>[design_apply_scope]" aria-label="<?php esc_attr_e( 'Application scope', 'arn-smart-site-utilities-for-elementor' ); ?>">
							<option value="vendix" <?php selected( $s['design_apply_scope'], 'vendix' ); ?>><?php esc_html_e( 'ARN widgets and layouts', 'arn-smart-site-utilities-for-elementor' ); ?></option>
							<option value="site" <?php selected( $s['design_apply_scope'], 'site' ); ?>><?php esc_html_e( 'Entire site', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						</select>
					</div>

					<div class="arnsmesu-design-grid">
						<section class="arnsmesu-design-card">
							<h3><?php esc_html_e( 'Typography', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
							<p><?php esc_html_e( 'System fonts, or a Google font that this site downloads once and serves itself: visitors never connect to Google.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
							<?php $font_select( 'design_font_ltr', __( 'Body font', 'arn-smart-site-utilities-for-elementor' ), __( 'Default / Inherit', 'arn-smart-site-utilities-for-elementor' ) ); ?>
							<?php $font_select( 'design_heading_font_ltr', __( 'Heading font', 'arn-smart-site-utilities-for-elementor' ), __( 'Use body font', 'arn-smart-site-utilities-for-elementor' ) ); ?>
							<div class="arnsmesu-weight-grid">
								<?php $weight_select( 'design_body_weight', __( 'Default body weight', 'arn-smart-site-utilities-for-elementor' ) ); ?>
								<?php $weight_select( 'design_heading_weight', __( 'Default heading weight', 'arn-smart-site-utilities-for-elementor' ) ); ?>
							</div>
							<div class="arnsmesu-font-preview">
								<small><?php esc_html_e( 'Preview of the saved fonts', 'arn-smart-site-utilities-for-elementor' ); ?></small>
								<h4 style="<?php echo esc_attr( $preview_font( $heading_font, $s['design_heading_weight'] ) ); ?>"><?php esc_html_e( 'Design with a consistent visual voice.', 'arn-smart-site-utilities-for-elementor' ); ?></h4>
								<p style="<?php echo esc_attr( $preview_font( $body_font, $s['design_body_weight'] ) ); ?>"><?php esc_html_e( 'Body text remains readable while headings establish a clear hierarchy.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
								<p dir="rtl" style="<?php echo esc_attr( $preview_font( $body_font, '' ) ); ?>"><?php esc_html_e( 'معاينة الخط العربي واتجاه الكتابة من اليمين إلى اليسار', 'arn-smart-site-utilities-for-elementor' ); ?></p>
							</div>
						</section>

						<section class="arnsmesu-design-card">
							<h3><?php esc_html_e( 'Brand Colors', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
							<p><?php esc_html_e( 'Shared colors become reusable CSS tokens for ARN widgets.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
							<div class="arnsmesu-color-grid">
								<?php foreach ( $color_labels as $color => $label ) : ?>
									<?php
									$key         = 'design_color_' . $color;
									$follows     = in_array( $color, ARNSMESU_Design_System::FOLLOW_PRIMARY, true );
									$use_primary = $follows && '' === (string) $s[ $key ];
									?>
									<div class="arnsmesu-field">
										<label for="arnsmesu-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
										<input id="arnsmesu-<?php echo esc_attr( $key ); ?>" type="color" name="<?php echo esc_attr( $option ); ?>[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $use_primary ? $s['design_color_primary'] : $s[ $key ] ); ?>">
										<?php if ( $follows ) : ?>
											<label class="arnsmesu-color-follow"><input type="checkbox" name="<?php echo esc_attr( $option ); ?>[<?php echo esc_attr( $key ); ?>_use_primary]" value="1" <?php checked( $use_primary ); ?>> <span><?php esc_html_e( 'Use primary color', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</div>
						</section>
					</div>

					<details class="arnsmesu-design-advanced">
						<summary><?php esc_html_e( 'Advanced: fallback fonts', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
						<div>
							<?php self::text_field( 'design_font_fallback', __( 'Fallback font stack', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Used when a chosen font is not available. Example: system-ui, Arial, sans-serif', 'arn-smart-site-utilities-for-elementor' ) ); ?>
						</div>
					</details>

					<p class="arnsmesu-design-more">
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s: ARN Smart Vendix product link. */
								esc_html__( 'Separate fonts for right-to-left languages, font uploads, status colors and applying the palette to the Elementor Kit are in %s.', 'arn-smart-site-utilities-for-elementor' ),
								'<a href="' . esc_url( 'https://arnsmart.com/vendix/' ) . '" target="_blank" rel="noopener">ARN Smart Vendix</a>'
							),
							array(
								'a' => array(
									'href'   => true,
									'target' => true,
									'rel'    => true,
								),
							)
						);
						?>
					</p>
				</section>
	<?php
} )();
