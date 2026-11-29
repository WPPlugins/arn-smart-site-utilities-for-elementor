<?php
/**
 * ARN Utilities → Setup (VDX-F-008): the step list, the step on screen and its
 * buttons. Every step is a form to admin-post.php; the plugin buttons, the restart
 * button and the undo window have their own forms after the wizard.
 *
 * @var array      $state    ARNSMESU_Setup_Wizard_Store::state().
 * @var string     $step     Step or screen on screen (a step, done or undo).
 * @var array[]    $steps    The step list: label, status, url.
 * @var array      $labels   Labels of the steps.
 * @var int|false  $position Index of the step, false for done and undo.
 * @var string     $back     Address of the step before.
 * @var array|null $message  Result of the last request: [type, text].
 * @var bool       $undo     Whether the last setup can be undone.
 * @var array      $data     What the step shows (ARNSMESU_Setup_Wizard::step_data()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_is_step  = false !== $position;
$arnsmesu_post_url = admin_url( 'admin-post.php' );
$arnsmesu_field    = ARNSMESU_Setup_Wizard::FIELD;
$arnsmesu_exit_url = admin_url( 'admin.php?page=' . ARNSMESU_Setup_Wizard::PARENT );
$arnsmesu_profile  = '' !== $data['type_label'] ? implode( ' · ', array_filter( array( $data['type_label'], $data['level_label'], $data['variant_label'] ), 'strlen' ) ) : '';
// The Apply screen with a site type chosen: the engine has steps to run.
$arnsmesu_can_run = 'apply' === $step && ! empty( $data['steps'] );
?>
<div class="wrap arnsmesu-setup">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Site Setup', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
	<div class="arnsmesu-setup__wizard">
		<nav class="arnsmesu-setup__steps" aria-label="<?php esc_attr_e( 'Setup steps', 'arn-smart-site-utilities-for-elementor' ); ?>">
			<p class="arnsmesu-setup__brand">
				<?php
				/* translators: %s: the name Vendix, printed in the brand color. */
				echo wp_kses( sprintf( __( '%s Setup', 'arn-smart-site-utilities-for-elementor' ), '<span>Vendix</span>' ), array( 'span' => array() ) );
				?>
				<span class="arnsmesu-setup__badge"><?php esc_html_e( 'Free', 'arn-smart-site-utilities-for-elementor' ); ?></span>
			</p>
			<ol>
				<?php foreach ( $steps as $arnsmesu_item ) : ?>
					<li class="<?php echo esc_attr( '' !== $arnsmesu_item['status'] ? 'is-' . $arnsmesu_item['status'] : '' ); ?>"<?php echo 'current' === $arnsmesu_item['status'] ? ' aria-current="step"' : ''; ?>>
						<?php if ( '' !== $arnsmesu_item['url'] ) : ?>
							<a href="<?php echo esc_url( $arnsmesu_item['url'] ); ?>"><?php echo esc_html( $arnsmesu_item['label'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $arnsmesu_item['label'] ); ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<p class="arnsmesu-setup__exits">
				<a class="arnsmesu-setup__exit" href="<?php echo esc_url( $arnsmesu_exit_url ); ?>"><?php echo 'done' === $step ? esc_html__( 'Close', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Exit setup', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php if ( $undo && ! in_array( $step, array( 'done', 'undo' ), true ) ) : ?>
					<a class="arnsmesu-setup__exit" href="<?php echo esc_url( ARNSMESU_Setup_Wizard::url( 'undo' ) ); ?>" data-arnsmesu-setup-undo><?php esc_html_e( 'Undo the last setup', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php endif; ?>
			</p>
		</nav>

		<div class="arnsmesu-setup__main">
			<?php if ( $arnsmesu_is_step ) : ?>
				<div class="arnsmesu-setup__progress">
					<p>
						<strong><?php echo esc_html( $labels[ $step ] ); ?></strong>
						·
						<?php
						/* translators: 1: number of the step, 2: number of steps. */
						echo esc_html( sprintf( __( 'Step %1$d of %2$d', 'arn-smart-site-utilities-for-elementor' ), $position + 1, count( $labels ) ) );
						?>
					</p>
					<progress max="<?php echo esc_attr( (string) count( $labels ) ); ?>" value="<?php echo esc_attr( (string) ( $position + 1 ) ); ?>"><?php echo esc_html( ( $position + 1 ) . '/' . count( $labels ) ); ?></progress>
				</div>
				<?php $arnsmesu_action = 'apply' === $step ? 'arnsmesu_setup_apply' : 'arnsmesu_setup_step'; ?>
				<?php // The script runs Apply on this form; it asks first when Apply replaces the undo point of a finished setup. ?>
				<form
					class="arnsmesu-setup__form"
					method="post"
					action="<?php echo esc_url( $arnsmesu_post_url ); ?>"
					<?php if ( $arnsmesu_can_run ) : ?>
						data-arnsmesu-setup-apply
					<?php endif; ?>
					<?php if ( $arnsmesu_can_run && ! empty( $data['replaces'] ) ) : ?>
						data-arnsmesu-setup-replaces
					<?php endif; ?>
				>
					<input type="hidden" name="action" value="<?php echo esc_attr( $arnsmesu_action ); ?>">
					<input type="hidden" name="step" value="<?php echo esc_attr( $step ); ?>">
					<?php wp_nonce_field( $arnsmesu_action, '_wpnonce', false ); ?>
			<?php else : ?>
				<div class="arnsmesu-setup__form">
			<?php endif; ?>

			<div class="arnsmesu-setup__body">
				<?php if ( $message ) : ?>
					<div class="arnsmesu-setup__callout is-<?php echo esc_attr( $message[0] ); ?>" role="<?php echo 'error' === $message[0] ? 'alert' : 'status'; ?>"><?php echo esc_html( $message[1] ); ?></div>
				<?php endif; ?>

				<?php if ( 'welcome' === $step ) : ?>
					<h2><?php esc_html_e( "Let's set up your site", 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="arnsmesu-setup__lead"><?php esc_html_e( 'Answer a few questions and the setup turns on the right features, fills in your company details and, if you want, adds sample pages. About five minutes.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<div class="arnsmesu-setup__callout is-ok">
						<?php echo wp_kses( __( '<strong>Safe to try.</strong> Your current Site Utilities settings are saved before anything changes, and one click on <em>Undo setup</em> brings them back.', 'arn-smart-site-utilities-for-elementor' ), array( 'strong' => array(), 'em' => array() ) ); ?>
					</div>
					<div class="arnsmesu-setup__rows">
						<div class="arnsmesu-setup__row">
							<div>
								<strong><?php esc_html_e( 'What it changes', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
								<span class="arnsmesu-setup__desc"><?php esc_html_e( 'Site Utilities settings, company details, optional pages, a menu and a header & footer layout.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							</div>
						</div>
						<div class="arnsmesu-setup__row">
							<div>
								<strong><?php esc_html_e( 'What it never touches', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
								<span class="arnsmesu-setup__desc"><?php esc_html_e( 'Your posts, products, orders, existing pages and menus.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							</div>
						</div>
					</div>

				<?php elseif ( 'type' === $step ) : ?>
					<h2><?php esc_html_e( 'What are you building?', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="arnsmesu-setup__lead"><?php esc_html_e( 'Pick the closest match. You can change every feature later in ARN Utilities.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<div class="arnsmesu-setup__cards" role="group" aria-label="<?php esc_attr_e( 'Site type and level', 'arn-smart-site-utilities-for-elementor' ); ?>">
						<?php
						$arnsmesu_summary = array( '', '', '' );
						foreach ( $data['types'] as $arnsmesu_type => $arnsmesu_type_data ) :
							// The sub-option of this card: the saved one on the saved type, the type's own choice ('') on the others.
							$arnsmesu_variant = $arnsmesu_type === $data['type'] && isset( $arnsmesu_type_data['variants'][ $data['variant'] ] ) ? $data['variant'] : '';
							$arnsmesu_suffix  = '' !== $arnsmesu_variant ? ' · ' . $arnsmesu_type_data['variants'][ $arnsmesu_variant ]['label'] : '';
							$arnsmesu_card    = $data['cards'][ $arnsmesu_type ];
							?>
							<div class="arnsmesu-setup__card">
								<?php if ( $arnsmesu_card['look'] ) : ?>
									<?php // A sketch of the demo's home page in its own colours beside the icon (10-06). ?>
									<div class="arnsmesu-setup__thumb has-demo" aria-hidden="true">
										<svg class="arnsmesu-setup__sketch" viewBox="0 0 96 60" width="96" height="60" focusable="false">
											<rect x="0.5" y="0.5" width="95" height="59" rx="5" fill="#fff" stroke="#e4e1dc"></rect>
											<path d="M5 0.5h86a4.5 4.5 0 0 1 4.5 4.5v6h-95v-6A4.5 4.5 0 0 1 5 0.5z" fill="<?php echo esc_attr( $arnsmesu_card['look']['primary'] ); ?>"></path>
											<rect x="8" y="18" width="40" height="5" rx="2" fill="<?php echo esc_attr( $arnsmesu_card['look']['primary'] ); ?>"></rect>
											<rect x="8" y="27" width="30" height="3" rx="1.5" fill="#c3c4c7"></rect>
											<rect x="8" y="34" width="18" height="6" rx="3" fill="<?php echo esc_attr( $arnsmesu_card['look']['accent'] ); ?>"></rect>
											<rect x="56" y="16" width="32" height="24" rx="2" fill="<?php echo esc_attr( $arnsmesu_card['look']['accent'] ); ?>" fill-opacity="0.25"></rect>
											<rect x="8" y="46" width="24" height="8" rx="2" fill="<?php echo esc_attr( $arnsmesu_card['look']['primary'] ); ?>" fill-opacity="0.15"></rect>
											<rect x="36" y="46" width="24" height="8" rx="2" fill="<?php echo esc_attr( $arnsmesu_card['look']['primary'] ); ?>" fill-opacity="0.15"></rect>
											<rect x="64" y="46" width="24" height="8" rx="2" fill="<?php echo esc_attr( $arnsmesu_card['look']['primary'] ); ?>" fill-opacity="0.15"></rect>
										</svg>
										<span class="dashicons <?php echo esc_attr( $arnsmesu_type_data['icon'] ); ?>"></span>
									</div>
								<?php else : ?>
									<div class="arnsmesu-setup__thumb" aria-hidden="true"><span class="dashicons <?php echo esc_attr( $arnsmesu_type_data['icon'] ); ?>"></span></div>
								<?php endif; ?>
								<h3 id="arnsmesu-setup-type-<?php echo esc_attr( $arnsmesu_type ); ?>"><?php echo esc_html( $arnsmesu_type_data['label'] ); ?></h3>
								<p><?php echo esc_html( $arnsmesu_type_data['desc'] ); ?></p>
								<?php if ( '' !== $arnsmesu_card['demo_url'] ) : ?>
									<p><a href="<?php echo esc_url( $arnsmesu_card['demo_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View demo', 'arn-smart-site-utilities-for-elementor' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'arn-smart-site-utilities-for-elementor' ); ?></span></a></p>
								<?php endif; ?>
								<div class="arnsmesu-setup__levels" role="group" aria-labelledby="arnsmesu-setup-type-<?php echo esc_attr( $arnsmesu_type ); ?>">
									<?php
									foreach ( $arnsmesu_type_data['levels'] as $arnsmesu_level => $arnsmesu_level_data ) :
										$arnsmesu_value = $arnsmesu_type . ':' . $arnsmesu_level;
										$arnsmesu_title = $arnsmesu_type_data['label'] . ' · ' . $arnsmesu_level_data['label'];
										if ( $arnsmesu_level_data['pro'] ) :
											// A Vendix Pro level: shown, not a choice.
											?>
											<span class="arnsmesu-setup__level is-pro">
												<span><?php echo esc_html( $arnsmesu_level_data['label'] ); ?> <span class="arnsmesu-setup__badge is-pro"><?php esc_html_e( 'Pro', 'arn-smart-site-utilities-for-elementor' ); ?></span></span>
											</span>
											<?php
											continue;
										endif;
										$arnsmesu_includes = $arnsmesu_card['includes'][ $arnsmesu_level ];
										if ( $arnsmesu_value === $data['selected'] ) {
											$arnsmesu_summary = array( $arnsmesu_title . $arnsmesu_suffix, $arnsmesu_level_data['summary'], $arnsmesu_includes[ $arnsmesu_variant ] );
										}
										?>
										<label class="arnsmesu-setup__level">
											<?php // What the level brings with each sub-option of the card ('' its own choice), for the summary row. ?>
											<input class="screen-reader-text" type="radio" name="<?php echo esc_attr( $arnsmesu_field ); ?>[profile]" value="<?php echo esc_attr( $arnsmesu_value ); ?>" data-title="<?php echo esc_attr( $arnsmesu_title ); ?>" data-summary="<?php echo esc_attr( $arnsmesu_level_data['summary'] ); ?>" data-includes="<?php echo esc_attr( (string) wp_json_encode( $arnsmesu_includes ) ); ?>"<?php checked( $arnsmesu_value, $data['selected'] ); ?>>
											<span><?php echo esc_html( $arnsmesu_level_data['label'] ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
								<?php if ( $arnsmesu_type_data['variants'] ) : ?>
									<?php
									// The sub-options of the type (ARNSMESU_Setup_Wizard_Types): its own choice first, then each variant in its order.
									$arnsmesu_variants = array(
										'' => array(
											'label' => '' !== $arnsmesu_type_data['variant_label'] ? $arnsmesu_type_data['variant_label'] : __( 'General', 'arn-smart-site-utilities-for-elementor' ),
											'desc'  => '',
											'group' => $arnsmesu_type_data['variant_group'],
										),
									) + $arnsmesu_type_data['variants'];
									// The choices of one group go together under its heading, where the first of them comes; choices without a group ('') have no heading.
									$arnsmesu_groups = array();
									foreach ( $arnsmesu_variants as $arnsmesu_variant_id => $arnsmesu_variant_data ) {
										$arnsmesu_groups[ $arnsmesu_variant_data['group'] ][ $arnsmesu_variant_id ] = $arnsmesu_variant_data;
									}
									$arnsmesu_group_number = 0;
									?>
									<fieldset class="arnsmesu-setup__variants">
										<legend class="arnsmesu-setup__variants-title"><?php echo esc_html( '' !== $arnsmesu_type_data['variants_legend'] ? $arnsmesu_type_data['variants_legend'] : __( 'Kind of site', 'arn-smart-site-utilities-for-elementor' ) ); ?></legend>
										<?php foreach ( $arnsmesu_groups as $arnsmesu_group => $arnsmesu_group_variants ) : ?>
											<?php
											$arnsmesu_group_id = '';
											if ( '' !== (string) $arnsmesu_group ) {
												$arnsmesu_group_number++;
												$arnsmesu_group_id = 'arnsmesu-setup-variant-group-' . $arnsmesu_type . '-' . $arnsmesu_group_number;
											}
											?>
											<?php if ( '' !== $arnsmesu_group_id ) : ?>
												<h4 class="arnsmesu-setup__variants-title" id="<?php echo esc_attr( $arnsmesu_group_id ); ?>"><?php echo esc_html( $arnsmesu_group ); ?></h4>
											<?php endif; ?>
											<div class="arnsmesu-setup__variant-options"<?php echo '' !== $arnsmesu_group_id ? ' role="group" aria-labelledby="' . esc_attr( $arnsmesu_group_id ) . '"' : ''; ?>>
												<?php foreach ( $arnsmesu_group_variants as $arnsmesu_variant_id => $arnsmesu_variant_data ) : ?>
													<?php $arnsmesu_desc_id = 'arnsmesu-setup-variant-' . $arnsmesu_type . '-' . $arnsmesu_variant_id; ?>
													<label class="arnsmesu-setup__variant">
														<input class="screen-reader-text" type="radio" name="<?php echo esc_attr( $arnsmesu_field . '[variant][' . $arnsmesu_type . ']' ); ?>" value="<?php echo esc_attr( $arnsmesu_variant_id ); ?>" data-title="<?php echo esc_attr( '' !== $arnsmesu_variant_id ? $arnsmesu_variant_data['label'] : '' ); ?>"<?php echo '' !== $arnsmesu_variant_data['desc'] ? ' aria-describedby="' . esc_attr( $arnsmesu_desc_id ) . '"' : ''; ?><?php checked( (string) $arnsmesu_variant_id, $arnsmesu_variant ); ?>>
														<span><?php echo esc_html( $arnsmesu_variant_data['label'] ); ?></span>
													</label>
												<?php endforeach; ?>
											</div>
										<?php endforeach; ?>
										<?php foreach ( $arnsmesu_groups as $arnsmesu_group_variants ) : ?>
											<?php foreach ( $arnsmesu_group_variants as $arnsmesu_variant_id => $arnsmesu_variant_data ) : ?>
												<?php if ( '' !== $arnsmesu_variant_data['desc'] ) : ?>
													<span class="arnsmesu-setup__desc" id="<?php echo esc_attr( 'arnsmesu-setup-variant-' . $arnsmesu_type . '-' . $arnsmesu_variant_id ); ?>"><b><?php echo esc_html( $arnsmesu_variant_data['label'] ); ?>:</b> <?php echo esc_html( $arnsmesu_variant_data['desc'] ); ?></span>
												<?php endif; ?>
											<?php endforeach; ?>
										<?php endforeach; ?>
									</fieldset>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
					<div class="arnsmesu-setup__rows arnsmesu-setup__rows--spaced" aria-live="polite">
						<div class="arnsmesu-setup__row">
							<div>
								<strong data-arnsmesu-setup-summary-title><?php echo esc_html( $arnsmesu_summary[0] ); ?></strong>
								<span class="arnsmesu-setup__desc" data-arnsmesu-setup-summary><?php echo esc_html( $arnsmesu_summary[1] ); ?></span>
								<span class="arnsmesu-setup__desc" data-arnsmesu-setup-includes><?php echo esc_html( $arnsmesu_summary[2] ); ?></span>
							</div>
						</div>
					</div>
					<p class="arnsmesu-setup__note">
						<?php esc_html_e( 'Advanced levels are available in Vendix Pro.', 'arn-smart-site-utilities-for-elementor' ); ?>
						<a href="<?php echo esc_url( $data['pro_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'arn-smart-site-utilities-for-elementor' ); ?><span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'arn-smart-site-utilities-for-elementor' ); ?></span></a>
					</p>

				<?php elseif ( 'plugins' === $step ) : ?>
					<h2><?php echo esc_html( $data['plugins_title'] ); ?></h2>
					<p class="arnsmesu-setup__lead"><?php echo $data['plugins'] ? esc_html__( 'These are needed for the kind of site you picked.', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Nothing else is needed for this kind of site.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<div class="arnsmesu-setup__rows">
						<div class="arnsmesu-setup__row">
							<div>
								<strong>Elementor</strong>
								<span class="arnsmesu-setup__desc"><?php esc_html_e( 'Installed and active.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							</div>
							<span class="arnsmesu-setup__status is-ok"><?php esc_html_e( '✓ Active', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						</div>
						<?php foreach ( $data['plugins'] as $arnsmesu_plugin ) : ?>
							<div class="arnsmesu-setup__row">
								<div>
									<strong><?php echo esc_html( $arnsmesu_plugin['label'] ); ?></strong>
									<span class="arnsmesu-setup__desc"><?php echo esc_html( $arnsmesu_plugin['desc'] ); ?></span>
								</div>
								<?php if ( 'active' === $arnsmesu_plugin['status'] ) : ?>
									<span class="arnsmesu-setup__status is-ok"><?php esc_html_e( '✓ Active', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<?php elseif ( $arnsmesu_plugin['can'] ) : ?>
									<button type="submit" class="arnsmesu-setup__btn is-primary" form="arnsmesu-setup-plugin-<?php echo esc_attr( $arnsmesu_plugin['slug'] ); ?>"><?php echo 'missing' === $arnsmesu_plugin['status'] ? esc_html__( 'Install & activate', 'arn-smart-site-utilities-for-elementor' ) : esc_html__( 'Activate', 'arn-smart-site-utilities-for-elementor' ); ?></button>
								<?php else : ?>
									<span class="arnsmesu-setup__status is-warn"><?php esc_html_e( 'Ask an administrator who can install plugins', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
					<?php if ( isset( $data['plugins'][0] ) && 'woocommerce' === $data['plugins'][0]['slug'] ) : ?>
						<p class="arnsmesu-setup__note"><?php esc_html_e( 'After WooCommerce is installed, its own setup is skipped; this setup only turns on the features you picked. You can run the WooCommerce setup later.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php endif; ?>

				<?php elseif ( 'features' === $step ) : ?>
					<h2><?php esc_html_e( 'Features to turn on', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<?php if ( ! $data['groups'] ) : ?>
						<div class="arnsmesu-setup__callout is-warn">
							<?php esc_html_e( 'Choose what you are building first.', 'arn-smart-site-utilities-for-elementor' ); ?>
							<a href="<?php echo esc_url( ARNSMESU_Setup_Wizard::url( 'type' ) ); ?>"><?php esc_html_e( 'Site type', 'arn-smart-site-utilities-for-elementor' ); ?></a>
						</div>
					<?php else : ?>
						<p class="arnsmesu-setup__lead">
							<?php
							/* translators: %s: site type and level, for example "Online Store · Simple". */
							echo esc_html( sprintf( __( '%s. Untick anything you do not want.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_profile ) );
							?>
						</p>
						<?php
						$arnsmesu_group_titles = array(
							'shop' => __( 'Shop', 'arn-smart-site-utilities-for-elementor' ),
							'site' => __( 'Site', 'arn-smart-site-utilities-for-elementor' ),
						);
						foreach ( $data['groups'] as $arnsmesu_group => $arnsmesu_features ) :
							?>
							<h3 class="arnsmesu-setup__group-title"><?php echo esc_html( $arnsmesu_group_titles[ $arnsmesu_group ] ); ?></h3>
							<div class="arnsmesu-setup__rows">
								<?php foreach ( $arnsmesu_features as $arnsmesu_id => $arnsmesu_feature ) : ?>
									<?php
									$arnsmesu_needs = '';
									if ( $arnsmesu_feature['missing'] ) {
										/* translators: %s: plugin names, for example "WooCommerce". */
										$arnsmesu_needs = sprintf( __( 'Needs %s.', 'arn-smart-site-utilities-for-elementor' ), in_array( 'woocommerce', $arnsmesu_feature['missing'], true ) ? 'WooCommerce' : wp_sprintf_l( '%l', $arnsmesu_feature['missing'] ) );
									}
									?>
									<?php if ( 'choice' === $arnsmesu_feature['kind'] ) : ?>
										<fieldset class="arnsmesu-setup__row arnsmesu-setup__row--choice"<?php disabled( (bool) $arnsmesu_feature['missing'] ); ?>>
											<legend class="screen-reader-text"><?php echo esc_html( $arnsmesu_feature['label'] ); ?></legend>
											<div class="arnsmesu-setup__row-label">
												<strong aria-hidden="true"><?php echo esc_html( $arnsmesu_feature['label'] ); ?></strong>
												<span class="arnsmesu-setup__desc"><?php echo esc_html( trim( $arnsmesu_feature['desc'] . ' ' . $arnsmesu_needs ) ); ?></span>
											</div>
											<div class="arnsmesu-setup__levels">
												<?php foreach ( $data['modes'] as $arnsmesu_mode => $arnsmesu_mode_label ) : ?>
													<label class="arnsmesu-setup__level">
														<input class="screen-reader-text" type="radio" name="<?php echo esc_attr( $arnsmesu_field ); ?>[store_mode]" value="<?php echo esc_attr( $arnsmesu_mode ); ?>"<?php checked( $arnsmesu_mode, $data['store_mode'] ); ?>>
														<span><?php echo esc_html( $arnsmesu_mode_label ); ?></span>
													</label>
												<?php endforeach; ?>
											</div>
										</fieldset>
									<?php else : ?>
										<?php $arnsmesu_switch = 'arnsmesu-setup-feature-' . $arnsmesu_id; ?>
										<div class="arnsmesu-setup__row">
											<label class="arnsmesu-setup__row-label" for="<?php echo esc_attr( $arnsmesu_switch ); ?>">
												<strong><?php echo esc_html( $arnsmesu_feature['label'] ); ?></strong>
												<span class="arnsmesu-setup__desc"><?php echo esc_html( trim( $arnsmesu_feature['desc'] . ' ' . $arnsmesu_needs ) ); ?></span>
											</label>
											<input type="hidden" name="<?php echo esc_attr( $arnsmesu_field ); ?>[features][<?php echo esc_attr( $arnsmesu_id ); ?>]" value="0">
											<span class="arnsmesu-setup__toggle">
												<input class="screen-reader-text" id="<?php echo esc_attr( $arnsmesu_switch ); ?>" type="checkbox" role="switch" name="<?php echo esc_attr( $arnsmesu_field ); ?>[features][<?php echo esc_attr( $arnsmesu_id ); ?>]" value="1"<?php checked( $arnsmesu_feature['on'] && ! $arnsmesu_feature['missing'] ); ?><?php disabled( (bool) $arnsmesu_feature['missing'] ); ?>>
												<label class="arnsmesu-setup__track" for="<?php echo esc_attr( $arnsmesu_switch ); ?>" aria-hidden="true"></label>
											</span>
										</div>
									<?php endif; ?>
								<?php endforeach; ?>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>

				<?php elseif ( 'look' === $step ) : ?>
					<h2><?php esc_html_e( 'Colors, fonts, header & footer', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="arnsmesu-setup__lead"><?php esc_html_e( 'A starting point; fine-tune later in ARN Utilities → Design System and Header & Footer.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php $arnsmesu_look_name = $arnsmesu_field . '[look]'; ?>
					<fieldset class="arnsmesu-setup__choices">
						<legend class="arnsmesu-setup__group-title"><?php esc_html_e( 'Colors', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
						<div class="arnsmesu-setup__swatches">
							<?php foreach ( $data['look']['palettes'] as $arnsmesu_palette ) : ?>
								<label class="arnsmesu-setup__option">
									<input class="screen-reader-text" type="radio" name="<?php echo esc_attr( $arnsmesu_look_name ); ?>[palette]" value="<?php echo esc_attr( $arnsmesu_palette['id'] ); ?>"<?php checked( $arnsmesu_palette['id'], $data['choice']['palette'] ); ?>>
									<span class="arnsmesu-setup__swatch">
										<svg viewBox="0 0 60 26" width="60" height="26" aria-hidden="true" focusable="false">
											<circle cx="15" cy="13" r="13" fill="<?php echo esc_attr( $arnsmesu_palette['primary'] ); ?>"></circle>
											<circle cx="45" cy="13" r="13" fill="<?php echo esc_attr( $arnsmesu_palette['accent'] ); ?>"></circle>
										</svg>
										<span><?php echo esc_html( $arnsmesu_palette['label'] ); ?></span>
									</span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>
					<fieldset class="arnsmesu-setup__choices">
						<legend class="arnsmesu-setup__group-title"><?php esc_html_e( 'Fonts', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
						<div class="arnsmesu-setup__fonts">
							<?php foreach ( $data['look']['fonts'] as $arnsmesu_font ) : ?>
								<label class="arnsmesu-setup__option">
									<input class="screen-reader-text" type="radio" name="<?php echo esc_attr( $arnsmesu_look_name ); ?>[fonts]" value="<?php echo esc_attr( $arnsmesu_font['id'] ); ?>"<?php checked( $arnsmesu_font['id'], $data['choice']['fonts'] ); ?>>
									<span class="arnsmesu-setup__font">
										<b><?php echo esc_html( '' !== $arnsmesu_font['heading'] ? $arnsmesu_font['heading'] : __( 'Heading', 'arn-smart-site-utilities-for-elementor' ) ); ?></b>
										<?php echo esc_html( '' !== $arnsmesu_font['body'] ? $arnsmesu_font['body'] : __( 'Body text · System', 'arn-smart-site-utilities-for-elementor' ) ); ?>
									</span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>
					<?php
					if ( $data['layouts']['header'] || $data['layouts']['footer'] ) {
						$arnsmesu_hf_desc = __( 'A header with your logo and menu and a footer with your details. Your current site-wide layout stays as it is; the new one shows instead of it, and Undo setup removes the new one.', 'arn-smart-site-utilities-for-elementor' );
					} elseif ( $data['vendix'] ) {
						$arnsmesu_hf_desc = __( 'The Vendix theme already draws a header and footer for your kind of site. Tick this to use a Header & Footer layout instead; edit it later in ARN Utilities → Header & Footer.', 'arn-smart-site-utilities-for-elementor' );
					} else {
						$arnsmesu_hf_desc = __( 'A header with your logo and menu (in a store also the search, account and cart) and a footer with your details. Edit it later in ARN Utilities → Header & Footer.', 'arn-smart-site-utilities-for-elementor' );
					}
					?>
					<h3 class="arnsmesu-setup__group-title"><?php esc_html_e( 'Header & footer', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
					<input type="hidden" name="<?php echo esc_attr( $arnsmesu_look_name ); ?>[hf]" value="0">
					<label class="arnsmesu-setup__check">
						<input class="screen-reader-text" type="checkbox" name="<?php echo esc_attr( $arnsmesu_look_name ); ?>[hf]" value="1"<?php checked( ! empty( $data['choice']['hf'] ) ); ?>>
						<span class="arnsmesu-setup__box" aria-hidden="true"></span>
						<span>
							<?php esc_html_e( 'Add a simple header and footer', 'arn-smart-site-utilities-for-elementor' ); ?>
							<span class="arnsmesu-setup__desc"><?php echo esc_html( $arnsmesu_hf_desc ); ?></span>
						</span>
					</label>

				<?php elseif ( 'company' === $step ) : ?>
					<h2><?php esc_html_e( 'Your company details', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="arnsmesu-setup__lead"><?php esc_html_e( 'Used in the header, footer, widgets and search results. Edit any time in ARN Utilities → Company Data.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php
					$arnsmesu_company = $data['values'];
					$arnsmesu_name    = $arnsmesu_field . '[company]';
					?>
					<div class="arnsmesu-setup__fields">
						<div class="arnsmesu-setup__field is-wide">
							<label for="arnsmesu-setup-logo"><?php esc_html_e( 'Logo', 'arn-smart-site-utilities-for-elementor' ); ?></label>
							<div class="arnsmesu-setup__logo" data-arnsmesu-setup-logo>
								<span class="arnsmesu-setup__logo-preview">
									<img src="<?php echo esc_url( $arnsmesu_company['logo'] ); ?>" alt="" data-arnsmesu-setup-logo-image<?php echo '' === $arnsmesu_company['logo'] ? ' hidden' : ''; ?>>
								</span>
								<input id="arnsmesu-setup-logo" type="url" dir="ltr" name="<?php echo esc_attr( $arnsmesu_name ); ?>[logo]" value="<?php echo esc_attr( $arnsmesu_company['logo'] ); ?>" placeholder="https://" data-arnsmesu-setup-logo-url>
								<button type="button" class="arnsmesu-setup__btn" data-arnsmesu-setup-logo-choose hidden><?php esc_html_e( 'Choose from Media Library', 'arn-smart-site-utilities-for-elementor' ); ?></button>
							</div>
						</div>
						<div class="arnsmesu-setup__field">
							<label for="arnsmesu-setup-name"><?php esc_html_e( 'Company name', 'arn-smart-site-utilities-for-elementor' ); ?></label>
							<input id="arnsmesu-setup-name" type="text" name="<?php echo esc_attr( $arnsmesu_name ); ?>[name]" value="<?php echo esc_attr( $arnsmesu_company['name'] ); ?>" autocomplete="organization">
						</div>
						<div class="arnsmesu-setup__field">
							<label for="arnsmesu-setup-email"><?php esc_html_e( 'E-mail', 'arn-smart-site-utilities-for-elementor' ); ?></label>
							<input id="arnsmesu-setup-email" type="email" dir="ltr" name="<?php echo esc_attr( $arnsmesu_name ); ?>[email]" value="<?php echo esc_attr( $arnsmesu_company['email'] ); ?>" autocomplete="email">
						</div>
						<div class="arnsmesu-setup__field">
							<label for="arnsmesu-setup-phone"><?php esc_html_e( 'Phone', 'arn-smart-site-utilities-for-elementor' ); ?></label>
							<input id="arnsmesu-setup-phone" type="tel" dir="ltr" name="<?php echo esc_attr( $arnsmesu_name ); ?>[phone]" value="<?php echo esc_attr( $arnsmesu_company['phone'] ); ?>" autocomplete="tel">
						</div>
						<div class="arnsmesu-setup__field">
							<label for="arnsmesu-setup-whatsapp"><?php esc_html_e( 'WhatsApp', 'arn-smart-site-utilities-for-elementor' ); ?></label>
							<input id="arnsmesu-setup-whatsapp" type="tel" dir="ltr" name="<?php echo esc_attr( $arnsmesu_name ); ?>[whatsapp]" value="<?php echo esc_attr( $arnsmesu_company['whatsapp'] ); ?>" placeholder="+44 20 7946 0958" title="<?php esc_attr_e( 'International format with the country code (WhatsApp links need it).', 'arn-smart-site-utilities-for-elementor' ); ?>">
						</div>
						<div class="arnsmesu-setup__field is-wide">
							<label for="arnsmesu-setup-address"><?php esc_html_e( 'Address', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-setup__optional"><?php esc_html_e( '(optional)', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
							<textarea id="arnsmesu-setup-address" rows="2" name="<?php echo esc_attr( $arnsmesu_name ); ?>[address]" autocomplete="street-address"><?php echo esc_textarea( $arnsmesu_company['address'] ); ?></textarea>
						</div>
						<div class="arnsmesu-setup__field is-wide">
							<label for="arnsmesu-setup-hours"><?php esc_html_e( 'Working hours', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-setup__optional"><?php esc_html_e( '(optional)', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
							<textarea id="arnsmesu-setup-hours" rows="3" name="<?php echo esc_attr( $arnsmesu_name ); ?>[hours]" aria-describedby="arnsmesu-setup-hours-hint"><?php echo esc_textarea( $arnsmesu_company['hours'] ); ?></textarea>
							<span class="arnsmesu-setup__desc" id="arnsmesu-setup-hours-hint"><?php esc_html_e( 'One line per day or group of days, for example "Mon–Fri 9:00–18:00". Shown on the demo pages instead of their sample hours.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						</div>
					</div>
					<h3 class="arnsmesu-setup__group-title"><?php esc_html_e( 'Site title and icon', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
					<div class="arnsmesu-setup__fields">
						<div class="arnsmesu-setup__field">
							<label for="arnsmesu-setup-site-title"><?php esc_html_e( 'Site title', 'arn-smart-site-utilities-for-elementor' ); ?></label>
							<input id="arnsmesu-setup-site-title" type="text" name="<?php echo esc_attr( $arnsmesu_name ); ?>[site_title]" value="<?php echo esc_attr( $arnsmesu_company['site_title'] ); ?>">
						</div>
						<div class="arnsmesu-setup__field">
							<label for="arnsmesu-setup-tagline"><?php esc_html_e( 'Tagline', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-setup__optional"><?php esc_html_e( '(optional)', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
							<input id="arnsmesu-setup-tagline" type="text" name="<?php echo esc_attr( $arnsmesu_name ); ?>[tagline]" value="<?php echo esc_attr( $arnsmesu_company['tagline'] ); ?>"<?php echo $data['default_tagline'] ? ' aria-describedby="arnsmesu-setup-tagline-hint"' : ''; ?>>
							<?php if ( $data['default_tagline'] ) : ?>
								<span class="arnsmesu-setup__desc" id="arnsmesu-setup-tagline-hint"><?php esc_html_e( 'Left empty, WordPress\'s default tagline "Just another WordPress site" is removed.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							<?php endif; ?>
						</div>
						<div class="arnsmesu-setup__field is-wide">
							<label for="arnsmesu-setup-site-icon-choose"><?php esc_html_e( 'Site icon', 'arn-smart-site-utilities-for-elementor' ); ?> <span class="arnsmesu-setup__optional"><?php esc_html_e( '(optional)', 'arn-smart-site-utilities-for-elementor' ); ?></span></label>
							<?php $arnsmesu_icon = '' !== $arnsmesu_company['site_icon'] ? (string) wp_get_attachment_image_url( (int) $arnsmesu_company['site_icon'], 'thumbnail' ) : ''; ?>
							<div class="arnsmesu-setup__logo" data-arnsmesu-setup-icon>
								<span class="arnsmesu-setup__logo-preview">
									<img src="<?php echo esc_url( $arnsmesu_icon ); ?>" alt="" data-arnsmesu-setup-icon-image<?php echo '' === $arnsmesu_icon ? ' hidden' : ''; ?>>
								</span>
								<input type="hidden" name="<?php echo esc_attr( $arnsmesu_name ); ?>[site_icon]" value="<?php echo esc_attr( $arnsmesu_company['site_icon'] ); ?>" data-arnsmesu-setup-icon-id>
								<button type="button" id="arnsmesu-setup-site-icon-choose" class="arnsmesu-setup__btn" data-arnsmesu-setup-icon-choose hidden aria-describedby="arnsmesu-setup-site-icon-hint"><?php esc_html_e( 'Choose from Media Library', 'arn-smart-site-utilities-for-elementor' ); ?></button>
							</div>
							<span class="arnsmesu-setup__desc" id="arnsmesu-setup-site-icon-hint"><?php esc_html_e( 'The small image in browser tabs and on phone home screens; a square image of at least 512 × 512 pixels. You can also set it in Appearance → Customize → Site Identity.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						</div>
					</div>
					<h3 class="arnsmesu-setup__group-title"><?php esc_html_e( 'Social profiles', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
					<div class="arnsmesu-setup__fields">
						<?php
						$arnsmesu_networks = array(
							'facebook'  => 'Facebook',
							'instagram' => 'Instagram',
							'linkedin'  => 'LinkedIn',
							'x'         => 'X',
							'youtube'   => 'YouTube',
							'tiktok'    => 'TikTok',
						);
						foreach ( $arnsmesu_networks as $arnsmesu_network => $arnsmesu_network_label ) :
							?>
							<div class="arnsmesu-setup__field">
								<label for="arnsmesu-setup-social-<?php echo esc_attr( $arnsmesu_network ); ?>"><?php echo esc_html( $arnsmesu_network_label ); ?></label>
								<input id="arnsmesu-setup-social-<?php echo esc_attr( $arnsmesu_network ); ?>" type="url" dir="ltr" name="<?php echo esc_attr( $arnsmesu_name ); ?>[social_<?php echo esc_attr( $arnsmesu_network ); ?>]" value="<?php echo esc_attr( $arnsmesu_company[ 'social_' . $arnsmesu_network ] ); ?>" placeholder="https://">
							</div>
						<?php endforeach; ?>
					</div>

				<?php elseif ( 'apply' === $step && ! $arnsmesu_can_run ) : ?>
					<h2><?php esc_html_e( 'Ready to apply', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<div class="arnsmesu-setup__callout is-warn">
						<?php esc_html_e( 'Choose what you are building first.', 'arn-smart-site-utilities-for-elementor' ); ?>
						<a href="<?php echo esc_url( ARNSMESU_Setup_Wizard::url( 'type' ) ); ?>"><?php esc_html_e( 'Site type', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					</div>

				<?php elseif ( 'apply' === $step ) : ?>
					<h2><?php esc_html_e( 'Ready to apply', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="arnsmesu-setup__lead">
						<?php
						/* translators: %s: site type and level, for example "Online Store · Simple". */
						echo esc_html( sprintf( __( '%s. Your current settings are saved first.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_profile ) );
						?>
					</p>
					<?php if ( $data['replaces'] ) : ?>
						<div class="arnsmesu-setup__callout is-warn">
							<?php echo wp_kses( __( '<strong>Applying again replaces the undo point of the previous setup.</strong> To get the site back as it was before that setup, undo it first.', 'arn-smart-site-utilities-for-elementor' ), array( 'strong' => array() ) ); ?>
							<a href="<?php echo esc_url( ARNSMESU_Setup_Wizard::url( 'undo' ) ); ?>" data-arnsmesu-setup-undo><?php esc_html_e( 'Undo the last setup', 'arn-smart-site-utilities-for-elementor' ); ?></a>
						</div>
					<?php endif; ?>
					<div class="arnsmesu-setup__summary">
						<div class="arnsmesu-setup__card">
							<h3><?php esc_html_e( 'Will be turned on', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
							<?php if ( $data['summary'] ) : ?>
								<ul>
									<?php foreach ( $data['summary'] as $arnsmesu_line ) : ?>
										<li><?php echo esc_html( $arnsmesu_line ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php else : ?>
								<p><?php esc_html_e( 'No features were chosen.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
							<?php endif; ?>
						</div>
						<div class="arnsmesu-setup__card">
							<h3><?php esc_html_e( 'Company details', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
							<?php
							$arnsmesu_company    = $data['company'];
							$arnsmesu_name_line  = array( $arnsmesu_company['name'] );
							$arnsmesu_phone_line = array( $arnsmesu_company['phone'] );
							if ( '' !== $arnsmesu_company['logo'] ) {
								$arnsmesu_name_line[] = __( 'logo', 'arn-smart-site-utilities-for-elementor' );
							}
							if ( '' !== $arnsmesu_company['whatsapp'] ) {
								$arnsmesu_phone_line[] = __( 'WhatsApp', 'arn-smart-site-utilities-for-elementor' );
							}
							$arnsmesu_more = array();
							if ( '' !== $arnsmesu_company['hours'] ) {
								$arnsmesu_more[] = __( 'working hours', 'arn-smart-site-utilities-for-elementor' );
							}
							$arnsmesu_social = count( array_filter( array_intersect_key( $arnsmesu_company, array_flip( array( 'social_facebook', 'social_instagram', 'social_linkedin', 'social_x', 'social_youtube', 'social_tiktok' ) ) ), 'strlen' ) );
							if ( $arnsmesu_social ) {
								/* translators: %d: number of social profiles. */
								$arnsmesu_more[] = sprintf( _n( '%d social profile', '%d social profiles', $arnsmesu_social, 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_social );
							}
							$arnsmesu_lines = array_filter(
								array(
									implode( ' · ', array_filter( $arnsmesu_name_line ) ),
									implode( ' · ', array_filter( $arnsmesu_phone_line ) ),
									$arnsmesu_company['email'],
									implode( ' · ', $arnsmesu_more ),
								)
							);
							if ( isset( $data['identity']['blogname'] ) ) {
								/* translators: %s: the new site title. */
								$arnsmesu_lines[] = sprintf( __( 'Site title: %s', 'arn-smart-site-utilities-for-elementor' ), $data['identity']['blogname'] );
							}
							if ( isset( $data['identity']['blogdescription'] ) ) {
								$arnsmesu_lines[] = '' !== $data['identity']['blogdescription']
									/* translators: %s: the new tagline. */
									? sprintf( __( 'Tagline: %s', 'arn-smart-site-utilities-for-elementor' ), $data['identity']['blogdescription'] )
									: __( 'WordPress\'s default tagline is removed.', 'arn-smart-site-utilities-for-elementor' );
							}
							if ( isset( $data['identity']['site_icon'] ) ) {
								$arnsmesu_lines[] = __( 'New site icon', 'arn-smart-site-utilities-for-elementor' );
							}
							if ( $data['admin_email'] ) {
								$arnsmesu_lines[] = __( "The administrator's e-mail address is removed from Company Data so it is not published.", 'arn-smart-site-utilities-for-elementor' );
							}
							?>
							<?php if ( $arnsmesu_lines ) : ?>
								<ul>
									<?php foreach ( $arnsmesu_lines as $arnsmesu_line ) : ?>
										<li><bdi><?php echo esc_html( $arnsmesu_line ); ?></bdi></li>
									<?php endforeach; ?>
								</ul>
							<?php else : ?>
								<p><?php esc_html_e( 'Nothing filled in; Company Data stays as it is.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
							<?php endif; ?>
						</div>
					</div>
					<?php if ( $data['pages'] ) : ?>
						<label class="arnsmesu-setup__check">
							<input class="screen-reader-text" type="checkbox" name="<?php echo esc_attr( $arnsmesu_field ); ?>[sample_pages]" value="1"<?php checked( ! empty( $state['sample_pages'] ) ); ?>>
							<span class="arnsmesu-setup__box" aria-hidden="true"></span>
							<span>
								<strong><?php esc_html_e( 'Install sample pages', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
								<span class="arnsmesu-setup__desc">
									<?php
									/* translators: %s: page titles, for example "Home, About and Contact". */
									echo esc_html( sprintf( __( '%s, built with Site Utilities widgets, plus a "Main menu" in the header. Home becomes the front page only if the site has no static front page yet.', 'arn-smart-site-utilities-for-elementor' ), wp_sprintf_l( '%l', $data['pages'] ) ) );
									?>
								</span>
							</span>
						</label>
					<?php endif; ?>
					<?php if ( $data['demo_parts'] ) : ?>
						<?php
						// The parts of the site type's demo, each on its own (PZ-TF-02); the hidden field keeps the choice when none is ticked.
						$arnsmesu_demo_boxes = array(
							'pages'   => array( __( 'Install the demo pages', 'arn-smart-site-utilities-for-elementor' ), __( 'The demo\'s pages with their sections and its menus.', 'arn-smart-site-utilities-for-elementor' ) ),
							'records' => array( __( 'Install the sample records', 'arn-smart-site-utilities-for-elementor' ), __( 'The listings, profiles and other records the demo pages show. Without them the lists on those pages stay empty until you add your own.', 'arn-smart-site-utilities-for-elementor' ) ),
						);
						?>
						<input type="hidden" name="<?php echo esc_attr( $arnsmesu_field ); ?>[demo_scope][shown]" value="1">
						<?php foreach ( $data['demo_parts'] as $arnsmesu_part ) : ?>
							<label class="arnsmesu-setup__check">
								<input class="screen-reader-text" type="checkbox" name="<?php echo esc_attr( $arnsmesu_field . '[demo_scope][' . $arnsmesu_part . ']' ); ?>" value="1"<?php checked( ! empty( $state['demo_scope'][ $arnsmesu_part ] ) ); ?>>
								<span class="arnsmesu-setup__box" aria-hidden="true"></span>
								<span>
									<strong><?php echo esc_html( $arnsmesu_demo_boxes[ $arnsmesu_part ][0] ); ?></strong>
									<span class="arnsmesu-setup__desc"><?php echo esc_html( $arnsmesu_demo_boxes[ $arnsmesu_part ][1] ); ?></span>
								</span>
							</label>
						<?php endforeach; ?>
					<?php endif; ?>
					<?php $arnsmesu_warnings = array_filter( wp_list_pluck( $data['checks'], 'note' ), 'strlen' ); ?>
					<?php // What the server and plugins bring: open while something may stop the apply (PZ-TF-02). ?>
					<details class="arnsmesu-setup__checks"<?php echo $arnsmesu_warnings ? ' open' : ''; ?>>
						<summary>
							<?php
							/* translators: %d: number of warnings. */
							echo esc_html( $arnsmesu_warnings ? sprintf( _n( 'Before you apply: %d thing to check', 'Before you apply: %d things to check', count( $arnsmesu_warnings ), 'arn-smart-site-utilities-for-elementor' ), count( $arnsmesu_warnings ) ) : __( 'Before you apply: the server and plugins are ready', 'arn-smart-site-utilities-for-elementor' ) );
							?>
						</summary>
						<div class="arnsmesu-setup__rows">
							<?php foreach ( $data['checks'] as $arnsmesu_check ) : ?>
								<div class="arnsmesu-setup__row">
									<div>
										<strong><?php echo esc_html( $arnsmesu_check['label'] ); ?></strong>
										<?php if ( '' !== $arnsmesu_check['note'] ) : ?>
											<span class="arnsmesu-setup__desc"><?php echo esc_html( $arnsmesu_check['note'] ); ?></span>
										<?php endif; ?>
									</div>
									<span class="arnsmesu-setup__status is-<?php echo esc_attr( $arnsmesu_check['status'] ); ?>"><bdi><?php echo esc_html( $arnsmesu_check['value'] ); ?></bdi></span>
								</div>
							<?php endforeach; ?>
						</div>
					</details>
					<div class="arnsmesu-setup__callout">
						<?php echo wp_kses( __( 'A backup of your Site Utilities settings, theme site type, front page and menu locations is kept. <strong>Undo setup</strong> restores them and moves the pages and layouts created here to the Trash; pages, records and menus you change after the setup stay.', 'arn-smart-site-utilities-for-elementor' ), array( 'strong' => array() ) ); ?>
					</div>
					<ol class="arnsmesu-setup__run" data-arnsmesu-setup-run aria-live="polite" hidden></ol>
					<div class="arnsmesu-setup__callout is-error" role="alert" data-arnsmesu-setup-error hidden>
						<span data-arnsmesu-setup-error-text></span>
						<button type="button" class="arnsmesu-setup__btn arnsmesu-setup__retry" data-arnsmesu-setup-retry hidden><?php esc_html_e( 'Try this step again', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						<a href="<?php echo esc_url( ARNSMESU_Setup_Wizard::url( 'undo' ) ); ?>" data-arnsmesu-setup-error-undo hidden><?php esc_html_e( 'Undo what was applied', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					</div>
					<div class="arnsmesu-setup__callout is-warn" role="status" data-arnsmesu-setup-finished hidden>
						<?php esc_html_e( 'The setup is applied. Some choices need your attention: see the notes above.', 'arn-smart-site-utilities-for-elementor' ); ?>
					</div>

				<?php elseif ( 'done' === $step ) : ?>
					<h2><?php esc_html_e( 'Your site is ready', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="arnsmesu-setup__lead"><?php esc_html_e( 'Everything below is done.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<div class="arnsmesu-setup__rows">
						<?php foreach ( $data['results'] as $arnsmesu_result ) : ?>
							<div class="arnsmesu-setup__row">
								<div><strong><?php echo esc_html( $arnsmesu_result[0] ); ?></strong></div>
								<span class="arnsmesu-setup__status is-ok"><?php echo esc_html( $arnsmesu_result[1] ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
					<?php if ( $data['translate'] ) : ?>
						<?php // WPML or Polylang: what the setup made in the default language and where it is translated. ?>
						<div class="arnsmesu-setup__callout arnsmesu-setup__translate">
							<p><strong><?php echo esc_html( $data['translate']['title'] ); ?></strong> <?php echo esc_html( $data['translate']['text'] ); ?></p>
							<ul>
								<?php foreach ( $data['translate']['lines'] as $arnsmesu_line ) : ?>
									<li>
										<?php echo esc_html( $arnsmesu_line[0] ); ?>
										<?php if ( '' !== $arnsmesu_line[2] ) : ?>
											<a href="<?php echo esc_url( $arnsmesu_line[2] ); ?>"><?php echo esc_html( $arnsmesu_line[1] ); ?></a>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
					<?php if ( $data['notes'] ) : ?>
						<h3 class="arnsmesu-setup__group-title"><?php esc_html_e( 'Needs your attention', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
						<div class="arnsmesu-setup__rows arnsmesu-setup__rows--notes">
							<?php foreach ( $data['notes'] as $arnsmesu_note ) : ?>
								<div class="arnsmesu-setup__row">
									<div>
										<strong><?php echo esc_html( $arnsmesu_note[0] ); ?></strong>
										<?php foreach ( $arnsmesu_note[1] as $arnsmesu_text ) : ?>
											<span class="arnsmesu-setup__desc"><?php echo esc_html( $arnsmesu_text ); ?></span>
										<?php endforeach; ?>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					<h3 class="arnsmesu-setup__group-title"><?php esc_html_e( 'Next steps', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
					<div class="arnsmesu-setup__cards">
						<?php foreach ( $data['next'] as $arnsmesu_card ) : ?>
							<div class="arnsmesu-setup__card">
								<h3><?php echo esc_html( $arnsmesu_card[0] ); ?></h3>
								<p><?php echo esc_html( $arnsmesu_card[1] ); ?></p>
								<a class="arnsmesu-setup__btn" href="<?php echo esc_url( $arnsmesu_card[3] ); ?>"><?php echo esc_html( $arnsmesu_card[2] ); ?></a>
							</div>
						<?php endforeach; ?>
					</div>

				<?php elseif ( 'undo' === $step ) : ?>
					<h2><?php esc_html_e( 'Undo the setup?', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<?php
					$arnsmesu_undo_lines = $data['undo_lines'];
					include ARNSMESU_PATH . 'includes/admin/views/view-setup-wizard-undo.php';
					?>
				<?php endif; ?>
			</div>

			<div class="arnsmesu-setup__foot">
				<?php if ( 'welcome' === $step ) : ?>
					<a class="arnsmesu-setup__btn is-link" href="<?php echo esc_url( $arnsmesu_exit_url ); ?>"><?php esc_html_e( 'Not now', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php elseif ( 'done' === $step ) : ?>
					<?php if ( $undo ) : ?>
						<a class="arnsmesu-setup__btn is-danger" href="<?php echo esc_url( ARNSMESU_Setup_Wizard::url( 'undo' ) ); ?>" data-arnsmesu-setup-undo><?php esc_html_e( 'Undo setup', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					<?php else : ?>
						<span></span>
					<?php endif; ?>
				<?php elseif ( 'undo' === $step ) : ?>
					<a class="arnsmesu-setup__btn is-link" href="<?php echo esc_url( ARNSMESU_Setup_Wizard::url() ); ?>"><?php esc_html_e( 'Cancel', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php else : ?>
					<a class="arnsmesu-setup__btn is-link" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php endif; ?>
				<div class="arnsmesu-setup__foot-end">
					<?php if ( 'welcome' === $step ) : ?>
						<button type="submit" class="arnsmesu-setup__btn is-primary" name="go" value="next"><?php esc_html_e( 'Get started', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<?php elseif ( 'plugins' === $step ) : ?>
						<button type="submit" class="arnsmesu-setup__btn is-primary" name="go" value="next" data-arnsmesu-setup-continue<?php disabled( ! $data['ready'] ); ?>><?php esc_html_e( 'Continue', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<?php elseif ( 'look' === $step ) : ?>
						<button type="submit" class="arnsmesu-setup__btn is-link" name="go" value="skip"><?php esc_html_e( 'Skip', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						<button type="submit" class="arnsmesu-setup__btn is-primary" name="go" value="next"><?php esc_html_e( 'Continue', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<?php elseif ( 'apply' === $step ) : ?>
						<a class="arnsmesu-setup__btn is-primary" href="<?php echo esc_url( ARNSMESU_Setup_Wizard::url( 'done' ) ); ?>" data-arnsmesu-setup-done hidden><?php esc_html_e( 'Continue', 'arn-smart-site-utilities-for-elementor' ); ?></a>
						<button type="submit" class="arnsmesu-setup__btn is-primary" data-arnsmesu-setup-apply-button<?php disabled( ! $arnsmesu_can_run ); ?>><?php esc_html_e( 'Apply', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<?php elseif ( 'done' === $step ) : ?>
						<button type="submit" class="arnsmesu-setup__btn" form="arnsmesu-setup-restart"><?php esc_html_e( 'Run setup again', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						<a class="arnsmesu-setup__btn is-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'View site', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					<?php elseif ( 'undo' === $step ) : ?>
						<button type="submit" class="arnsmesu-setup__btn is-danger" form="arnsmesu-setup-undo-form"><?php esc_html_e( 'Undo setup', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<?php else : ?>
						<button type="submit" class="arnsmesu-setup__btn is-primary" name="go" value="next"><?php esc_html_e( 'Continue', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $arnsmesu_is_step ) : ?>
				</form>
			<?php else : ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( 'plugins' === $step ) : ?>
		<?php foreach ( $data['plugins'] as $arnsmesu_plugin ) : ?>
			<?php if ( 'active' !== $arnsmesu_plugin['status'] && $arnsmesu_plugin['can'] ) : ?>
				<form id="arnsmesu-setup-plugin-<?php echo esc_attr( $arnsmesu_plugin['slug'] ); ?>" method="post" action="<?php echo esc_url( $arnsmesu_post_url ); ?>" data-arnsmesu-setup-plugin>
					<input type="hidden" name="action" value="arnsmesu_setup_plugin">
					<input type="hidden" name="slug" value="<?php echo esc_attr( $arnsmesu_plugin['slug'] ); ?>">
					<?php wp_nonce_field( 'arnsmesu_setup_plugin', '_wpnonce', false ); ?>
				</form>
			<?php endif; ?>
		<?php endforeach; ?>
	<?php endif; ?>

	<?php if ( 'done' === $step ) : ?>
		<form id="arnsmesu-setup-restart" method="post" action="<?php echo esc_url( $arnsmesu_post_url ); ?>">
			<input type="hidden" name="action" value="arnsmesu_setup_restart">
			<?php wp_nonce_field( 'arnsmesu_setup_restart', '_wpnonce', false ); ?>
		</form>
	<?php endif; ?>

	<?php if ( $undo ) : ?>
		<form id="arnsmesu-setup-undo-form" method="post" action="<?php echo esc_url( $arnsmesu_post_url ); ?>" data-arnsmesu-setup-undo-form>
			<input type="hidden" name="action" value="arnsmesu_setup_undo">
			<?php wp_nonce_field( 'arnsmesu_setup_undo', '_wpnonce', false ); ?>
		</form>
		<?php if ( 'undo' !== $step ) : ?>
			<dialog class="arnsmesu-setup__dialog" id="arnsmesu-setup-undo" aria-labelledby="arnsmesu-setup-undo-title">
				<h3 id="arnsmesu-setup-undo-title"><?php esc_html_e( 'Undo the setup?', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
				<?php
				$arnsmesu_undo_lines = $data['undo_lines'];
				include ARNSMESU_PATH . 'includes/admin/views/view-setup-wizard-undo.php';
				?>
				<div class="arnsmesu-setup__dialog-actions">
					<button type="button" class="arnsmesu-setup__btn" data-arnsmesu-setup-close><?php esc_html_e( 'Cancel', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					<button type="submit" class="arnsmesu-setup__btn is-danger" form="arnsmesu-setup-undo-form"><?php esc_html_e( 'Undo setup', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				</div>
			</dialog>
		<?php endif; ?>
	<?php endif; ?>
</div>
