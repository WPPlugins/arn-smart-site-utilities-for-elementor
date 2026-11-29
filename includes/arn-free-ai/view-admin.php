<?php
/**
 * Settings → ARN Free AI screen, and Network Admin → Settings → ARN Free AI (1.0.8).
 *
 * Returns the function that draws the screen; ARN_Free_AI_Admin::render() and render_network() call it with
 * the settings, providers, registered plugins, notice and scope. Every variable of the screen
 * stays inside that function. No saved key or ciphertext is ever printed.
 *
 * Scopes: "site" (the site's own connection), "shared" (a site that uses the network's connection: the connection,
 * prices and limits are read-only, only the "AI allowed" switches are saved) and "network" (the network's connection
 * and the sites it is given to; no usage and no plugin list, which stay per site).
 *
 * @package ARN_Free_AI
 */

defined( 'ABSPATH' ) || exit;

return static function ( $arn_free_ai_settings, $arn_free_ai_providers, $arn_free_ai_products, $arn_free_ai_notice, $arn_free_ai_scope = 'site' ) {
	$arn_free_ai_caps    = array(
		'yes'   => __( 'Text + Image', 'arn-smart-site-utilities-for-elementor' ),
		'no'    => __( 'Text only', 'arn-smart-site-utilities-for-elementor' ),
		'model' => __( 'Text + Image on some models', 'arn-smart-site-utilities-for-elementor' ),
	);
	$arn_free_ai_sources = array(
		'saved'      => __( 'Key saved', 'arn-smart-site-utilities-for-elementor' ),
		'none'       => __( 'No key yet', 'arn-smart-site-utilities-for-elementor' ),
		'constant'   => __( 'Key from wp-config.php', 'arn-smart-site-utilities-for-elementor' ),
		'unreadable' => __( 'Key cannot be read — enter it again', 'arn-smart-site-utilities-for-elementor' ),
	);
	$arn_free_ai_engine  = ARN_Free_AI::engine( $arn_free_ai_settings );
	$arn_free_ai_wp      = ARN_Free_AI_WordPress::available();
	$arn_free_ai_runner  = basename( dirname( __DIR__, 2 ) );
	$arn_free_ai_network = 'network' === $arn_free_ai_scope;
	$arn_free_ai_shared  = 'shared' === $arn_free_ai_scope;
	$arn_free_ai_action  = $arn_free_ai_network ? 'arn_free_ai_network_save' : 'arn_free_ai_save';

	$arn_free_ai_money = static function ( $usd ) {
		$usd = (float) $usd;

		return '$' . number_format_i18n( $usd, $usd > 0 && $usd < 0.01 ? 4 : 2 );
	};

	$arn_free_ai_features = array(
		'test'     => __( 'Connection tests', 'arn-smart-site-utilities-for-elementor' ),
		'imported' => __( 'Imported from the plugin', 'arn-smart-site-utilities-for-elementor' ),
		'other'    => __( 'Other', 'arn-smart-site-utilities-for-elementor' ),
	);
	foreach ( $arn_free_ai_products as $arn_free_ai_product ) {
		foreach ( $arn_free_ai_product['features'] as $arn_free_ai_feature => $arn_free_ai_label ) {
			$arn_free_ai_features[ sanitize_key( $arn_free_ai_feature ) ] = (string) $arn_free_ai_label;
		}
	}

	// A shared site lists only the prices the network entered; the network screen has no usage of its own to list.
	$arn_free_ai_pairs = array_keys( (array) $arn_free_ai_settings['prices'] );
	if ( ! $arn_free_ai_shared ) {
		foreach ( $arn_free_ai_providers as $arn_free_ai_id => $arn_free_ai_info ) {
			$arn_free_ai_config = (array) ( $arn_free_ai_settings['providers'][ $arn_free_ai_id ] ?? array() );
			$arn_free_ai_used   = 'none' !== ARN_Free_AI_Vault::key_source( $arn_free_ai_id, $arn_free_ai_settings )
				|| $arn_free_ai_id === $arn_free_ai_settings['text_provider']
				|| $arn_free_ai_id === $arn_free_ai_settings['image_provider'];
			foreach ( array( 'model', 'image_model' ) as $arn_free_ai_field ) {
				if ( $arn_free_ai_used && ! empty( $arn_free_ai_config[ $arn_free_ai_field ] ) ) {
					$arn_free_ai_pairs[] = $arn_free_ai_id . ':' . $arn_free_ai_config[ $arn_free_ai_field ];
				}
			}
		}
	}
	if ( 'site' === $arn_free_ai_scope ) {
		$arn_free_ai_pairs = array_merge( $arn_free_ai_pairs, ARN_Free_AI_Usage::recent_models() );
	}
	$arn_free_ai_pairs = array_unique( $arn_free_ai_pairs );
	sort( $arn_free_ai_pairs );

	// The monthly limit fields of the site screen and the network screen.
	$arn_free_ai_limit_fields = static function () use ( $arn_free_ai_settings ) {
		?>
		<p class="arn-free-ai__limits">
			<label>
				<?php esc_html_e( 'Tokens per month', 'arn-smart-site-utilities-for-elementor' ); ?>
				<input type="text" inputmode="numeric" class="small-text" name="arn_free_ai[limits][tokens]" value="<?php echo esc_attr( $arn_free_ai_settings['limits']['tokens'] ? (string) $arn_free_ai_settings['limits']['tokens'] : '' ); ?>" placeholder="500000">
			</label>
			<label>
				<?php esc_html_e( 'US dollars per month', 'arn-smart-site-utilities-for-elementor' ); ?>
				<input type="text" inputmode="decimal" class="small-text" name="arn_free_ai[limits][usd]" value="<?php echo esc_attr( $arn_free_ai_settings['limits']['usd'] ? (string) $arn_free_ai_settings['limits']['usd'] : '' ); ?>" placeholder="5">
			</label>
		</p>
		<?php
	};

	$arn_free_ai_table = static function ( array $rows, callable $name ) use ( $arn_free_ai_money ) {
		?>
		<table class="widefat striped arn-free-ai__table">
			<thead>
				<tr>
					<th scope="col"></th>
					<th scope="col"><?php esc_html_e( 'Requests', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Failed', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Input tokens', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Output tokens', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Cost', 'arn-smart-site-utilities-for-elementor' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $name( $row['label'] ) ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $row['requests'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['failed'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['input_tokens'] ) ); ?></td>
						<td>
							<?php echo esc_html( number_format_i18n( $row['output_tokens'] ) ); ?>
							<?php if ( $row['estimated'] ) : ?>
								<small><?php esc_html_e( '(part estimated)', 'arn-smart-site-utilities-for-elementor' ); ?></small>
							<?php endif; ?>
						</td>
						<td>
							<?php
							if ( ! $row['priced'] ) {
								echo '—';
							} else {
								echo esc_html( '≈' . $arn_free_ai_money( $row['cost'] ) . ( $row['priced'] < $row['requests'] ? ' *' : '' ) );
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	};
	?>
	<div class="wrap arn-free-ai">
		<h1>ARN Free AI</h1>
		<?php if ( $arn_free_ai_shared ) : ?>
			<div class="notice notice-info">
				<p><?php esc_html_e( 'This site uses the AI connection of the network administrator.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php if ( current_user_can( 'manage_network_options' ) ) : ?>
					<p><a href="<?php echo esc_url( ARN_Free_AI_Admin::network_url() ); ?>"><?php esc_html_e( 'Manage the network AI connection', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $arn_free_ai_network ) : ?>
			<p class="arn-free-ai__intro"><?php esc_html_e( 'One AI connection that you can give to chosen sites of this network. Those sites use it for their ARN Free plugins; their administrators see it read-only and never see the API keys. Other sites keep their own AI settings. Nothing is sent to ARN.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php else : ?>
			<p class="arn-free-ai__intro"><?php esc_html_e( 'One AI connection for the ARN Free plugins on this site. Requests go only to the AI provider you choose here, with your own API key. Nothing is sent to ARN.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<?php endif; ?>

		<?php $arn_free_ai_message = ARN_Free_AI_Admin::notice( $arn_free_ai_notice ); ?>
		<?php if ( $arn_free_ai_message ) : ?>
			<div class="notice notice-<?php echo esc_attr( $arn_free_ai_message[0] ); ?>"><p><?php echo esc_html( $arn_free_ai_message[1] ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! $arn_free_ai_shared && ! ARN_Free_AI_Vault::available() ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'This server cannot encrypt API keys (OpenSSL with AES-256-GCM is missing), so keys cannot be saved here. Put the key in wp-config.php instead, for example define( \'ARN_FREE_AI_OPENAI_KEY\', \'…\' );', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php endif; ?>

		<?php foreach ( $arn_free_ai_products as $arn_free_ai_product_id => $arn_free_ai_product ) : ?>
			<?php
			$arn_free_ai_migrated = (array) ( $arn_free_ai_settings['migrated'][ $arn_free_ai_product_id ] ?? array() );
			$arn_free_ai_state    = (string) ( $arn_free_ai_migrated['state'] ?? '' );
			?>
			<?php if ( 'conflict' === $arn_free_ai_state ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: plugin name, 2: provider names. */
								__( '%1$s had its own API key for %2$s, but ARN Free AI already had a different key saved, so the saved key was kept. The plugin still stores its old key. If you want to use that key, enter it below and save. Then remove the old settings of the plugin.', 'arn-smart-site-utilities-for-elementor' ),
								$arn_free_ai_product['label'],
								implode(
									', ',
									array_map(
										static function ( $provider ) use ( $arn_free_ai_providers ) {
											return $arn_free_ai_providers[ $provider ]['label'] ?? (string) $provider;
										},
										(array) ( $arn_free_ai_migrated['conflicts'] ?? array() )
									)
								)
							)
						);
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="arn_free_ai_cleanup">
						<input type="hidden" name="product" value="<?php echo esc_attr( $arn_free_ai_product_id ); ?>">
						<?php wp_nonce_field( 'arn_free_ai_cleanup' ); ?>
						<p><button type="submit" class="button"><?php esc_html_e( 'Remove the old settings of the plugin', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
					</form>
				</div>
			<?php elseif ( '' !== $arn_free_ai_state && 'done' !== $arn_free_ai_state ) : ?>
				<div class="notice notice-info">
					<p>
						<?php
						/* translators: %s: plugin name. */
						echo esc_html( sprintf( __( 'Moving the old AI settings of %s is not finished yet. It continues when you open another admin page.', 'arn-smart-site-utilities-for-elementor' ), $arn_free_ai_product['label'] ) );
						?>
					</p>
				</div>
			<?php endif; ?>
			<?php foreach ( ARN_Free_AI_Migration::old_constants( $arn_free_ai_product_id ) as $arn_free_ai_old => $arn_free_ai_new ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						/* translators: 1: old constant name, 2: new constant name. */
						echo esc_html( sprintf( __( 'wp-config.php still defines %1$s. ARN Free AI does not read it. Rename it to %2$s, or remove the line and save the key below.', 'arn-smart-site-utilities-for-elementor' ), $arn_free_ai_old, $arn_free_ai_new ) );
						?>
					</p>
				</div>
			<?php endforeach; ?>
		<?php endforeach; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arn-free-ai__form" data-arn-free-ai-form>
			<input type="hidden" name="action" value="<?php echo esc_attr( $arn_free_ai_action ); ?>">
			<input type="hidden" name="revision" value="<?php echo esc_attr( (string) $arn_free_ai_settings['revision'] ); ?>" data-arn-free-ai-revision>
			<?php wp_nonce_field( $arn_free_ai_action ); ?>

			<?php if ( $arn_free_ai_network ) : ?>
				<?php $arn_free_ai_record = ARN_Free_AI::network(); ?>
				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Sharing', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p>
						<label>
							<input type="checkbox" name="arn_free_ai[enabled]" value="1" <?php checked( $arn_free_ai_record['enabled'] ); ?>>
							<?php esc_html_e( 'Share this AI connection with the sites ticked below', 'arn-smart-site-utilities-for-elementor' ); ?>
						</label>
					</p>
					<fieldset class="arn-free-ai__sites">
						<legend><?php esc_html_e( 'Sites', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
						<?php foreach ( ARN_Free_AI_Admin::network_sites() as $arn_free_ai_site ) : ?>
							<label>
								<input type="checkbox" name="arn_free_ai[sites][]" value="<?php echo esc_attr( (string) $arn_free_ai_site->blog_id ); ?>" <?php checked( in_array( (int) $arn_free_ai_site->blog_id, $arn_free_ai_record['sites'], true ) ); ?>>
								<code><?php echo esc_html( $arn_free_ai_site->domain . $arn_free_ai_site->path ); ?></code>
							</label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Only ticked sites use this connection, and only while sharing is on. Their own AI settings are kept and used again when they leave the list. Monthly limits apply to each site\'s own usage.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				</section>
			<?php endif; ?>

			<?php if ( $arn_free_ai_shared ) : ?>
				<?php
				$arn_free_ai_engines = array(
					'wordpress' => __( 'WordPress AI', 'arn-smart-site-utilities-for-elementor' ),
					'direct'    => __( 'Direct provider', 'arn-smart-site-utilities-for-elementor' ),
					'off'       => __( 'Off', 'arn-smart-site-utilities-for-elementor' ),
					''          => __( 'Not set up yet', 'arn-smart-site-utilities-for-elementor' ),
				);
				$arn_free_ai_text_id  = (string) $arn_free_ai_settings['text_provider'];
				$arn_free_ai_image_id = in_array( (string) $arn_free_ai_settings['image_provider'], array( '', 'same' ), true ) ? '' : (string) $arn_free_ai_settings['image_provider'];

				// One provider of the shared connection: its name, model and where its key comes from, never the key.
				$arn_free_ai_summary = static function ( $id, $field ) use ( $arn_free_ai_settings, $arn_free_ai_providers, $arn_free_ai_sources ) {
					$config = (array) ( $arn_free_ai_settings['providers'][ $id ] ?? array() );
					$model  = (string) ( $config[ $field ] ?? '' );
					if ( '' === $model ) {
						$model = (string) ( $config['model'] ?? '' );
					}
					$source = 'constant' === ARN_Free_AI_Vault::key_source( $id, $arn_free_ai_settings ) ? $arn_free_ai_sources['constant'] : __( 'Key managed by the network', 'arn-smart-site-utilities-for-elementor' );
					?>
					<?php echo esc_html( $arn_free_ai_providers[ $id ]['label'] ?? __( 'None chosen', 'arn-smart-site-utilities-for-elementor' ) ); ?>
					<?php if ( '' !== $model ) : ?>
						<code><?php echo esc_html( $model ); ?></code>
					<?php endif; ?>
					<?php if ( isset( $arn_free_ai_providers[ $id ] ) ) : ?>
						<span class="arn-free-ai__badge"><?php echo esc_html( $source ); ?></span>
					<?php endif; ?>
					<?php
				};
				?>
				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Connection', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<table class="widefat striped arn-free-ai__table">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'AI engine', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<td><?php echo esc_html( $arn_free_ai_engines[ $arn_free_ai_engine ] ); ?></td>
							</tr>
							<?php if ( 'wordpress' === $arn_free_ai_engine ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Provider', 'arn-smart-site-utilities-for-elementor' ); ?></th>
									<td><?php esc_html_e( 'The provider connected under Settings → Connectors of this site', 'arn-smart-site-utilities-for-elementor' ); ?></td>
								</tr>
							<?php elseif ( 'direct' === $arn_free_ai_engine ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Provider for text', 'arn-smart-site-utilities-for-elementor' ); ?></th>
									<td><?php $arn_free_ai_summary( $arn_free_ai_text_id, 'model' ); ?></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Provider for images', 'arn-smart-site-utilities-for-elementor' ); ?></th>
									<td>
										<?php if ( '' === $arn_free_ai_image_id ) : ?>
											<?php esc_html_e( 'Same as text', 'arn-smart-site-utilities-for-elementor' ); ?>
											<?php if ( '' !== (string) ( $arn_free_ai_settings['providers'][ $arn_free_ai_text_id ]['image_model'] ?? '' ) ) : ?>
												<code><?php echo esc_html( (string) $arn_free_ai_settings['providers'][ $arn_free_ai_text_id ]['image_model'] ); ?></code>
											<?php endif; ?>
										<?php else : ?>
											<?php $arn_free_ai_summary( $arn_free_ai_image_id, 'image_model' ); ?>
										<?php endif; ?>
									</td>
								</tr>
							<?php endif; ?>
						</tbody>
					</table>
				</section>
			<?php else : ?>
				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Connection', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<fieldset class="arn-free-ai__engines">
						<legend class="screen-reader-text"><?php esc_html_e( 'AI engine', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
						<?php // 1.0.7 (AI-031): WordPress AI first and recommended, the default while no engine is chosen; a direct provider is optional. ?>
						<label>
							<input type="radio" name="arn_free_ai[engine]" value="wordpress" data-arn-free-ai-engine <?php checked( 'wordpress', $arn_free_ai_engine ); ?> <?php disabled( ! $arn_free_ai_wp ); ?>>
							<?php esc_html_e( 'WordPress AI — use the provider connected under Settings → Connectors', 'arn-smart-site-utilities-for-elementor' ); ?>
							<?php if ( $arn_free_ai_wp ) : ?>
								<strong><?php esc_html_e( '(recommended)', 'arn-smart-site-utilities-for-elementor' ); ?></strong>
							<?php else : ?>
								<span class="description"><?php esc_html_e( '(needs WordPress 7.0 or later)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
							<?php endif; ?>
						</label>
						<label>
							<input type="radio" name="arn_free_ai[engine]" value="direct" data-arn-free-ai-engine <?php checked( 'direct', $arn_free_ai_engine ); ?>>
							<?php esc_html_e( 'Direct provider — use your own API key with one of the providers below', 'arn-smart-site-utilities-for-elementor' ); ?>
							<span class="description"><?php esc_html_e( '(optional)', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						</label>
						<label>
							<input type="radio" name="arn_free_ai[engine]" value="off" data-arn-free-ai-engine <?php checked( 'off', $arn_free_ai_engine ); ?>>
							<?php esc_html_e( 'Off — no AI requests are sent', 'arn-smart-site-utilities-for-elementor' ); ?>
						</label>
					</fieldset>

					<div class="arn-free-ai__panel" data-arn-free-ai-panel="wordpress">
						<p class="description"><?php esc_html_e( 'WordPress keeps the provider key under Settings → Connectors; ARN Free AI does not ask for it or store it. Usage is counted here from what WordPress reports.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<p class="arn-free-ai__actions" data-arn-free-ai-card="wordpress">
							<button type="button" class="button button-primary" data-arn-free-ai-action="test" <?php disabled( ! $arn_free_ai_wp ); ?>><?php esc_html_e( 'Test connection', 'arn-smart-site-utilities-for-elementor' ); ?></button>
							<span class="arn-free-ai__status" role="status" aria-live="polite" data-arn-free-ai-status></span>
						</p>
					</div>

					<div class="arn-free-ai__panel" data-arn-free-ai-panel="direct">
						<p class="arn-free-ai__choice">
							<label for="arn-free-ai-text-provider"><strong><?php esc_html_e( 'Provider for text', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
							<select id="arn-free-ai-text-provider" name="arn_free_ai[text_provider]" data-arn-free-ai-text>
								<option value=""><?php esc_html_e( 'Choose a provider', 'arn-smart-site-utilities-for-elementor' ); ?></option>
								<?php foreach ( $arn_free_ai_providers as $arn_free_ai_id => $arn_free_ai_info ) : ?>
									<option value="<?php echo esc_attr( $arn_free_ai_id ); ?>" <?php selected( $arn_free_ai_id, $arn_free_ai_settings['text_provider'] ); ?>><?php echo esc_html( $arn_free_ai_info['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<p class="arn-free-ai__choice">
							<label for="arn-free-ai-image-provider"><strong><?php esc_html_e( 'Provider for images', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
							<select id="arn-free-ai-image-provider" name="arn_free_ai[image_provider]" data-arn-free-ai-image>
								<option value="same"><?php esc_html_e( 'Same as text', 'arn-smart-site-utilities-for-elementor' ); ?></option>
								<?php foreach ( $arn_free_ai_providers as $arn_free_ai_id => $arn_free_ai_info ) : ?>
									<?php if ( 'no' !== $arn_free_ai_info['image'] ) : ?>
										<option value="<?php echo esc_attr( $arn_free_ai_id ); ?>" <?php selected( $arn_free_ai_id, $arn_free_ai_settings['image_provider'] ); ?>><?php echo esc_html( $arn_free_ai_info['label'] ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
							<span class="description"><?php esc_html_e( 'Used by features that look at pictures, such as alt text. Each provider keeps its own key and model.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
						</p>

						<?php foreach ( $arn_free_ai_providers as $arn_free_ai_id => $arn_free_ai_info ) : ?>
							<?php
							$arn_free_ai_config = (array) ( $arn_free_ai_settings['providers'][ $arn_free_ai_id ] ?? array() );
							$arn_free_ai_source = ARN_Free_AI_Vault::key_source( $arn_free_ai_id, $arn_free_ai_settings );
							$arn_free_ai_name   = 'arn_free_ai[providers][' . $arn_free_ai_id . ']';
							$arn_free_ai_dom    = 'arn-free-ai-' . $arn_free_ai_id;
							?>
							<div class="arn-free-ai__card" data-arn-free-ai-card="<?php echo esc_attr( $arn_free_ai_id ); ?>">
								<h3>
									<?php echo esc_html( $arn_free_ai_info['label'] ); ?>
									<span class="arn-free-ai__badge"><?php echo esc_html( $arn_free_ai_caps[ $arn_free_ai_info['image'] ] ); ?></span>
									<span class="arn-free-ai__badge arn-free-ai__badge--<?php echo esc_attr( $arn_free_ai_source ); ?>" data-arn-free-ai-key-badge><?php echo esc_html( $arn_free_ai_sources[ $arn_free_ai_source ] ); ?></span>
								</h3>

								<p>
									<label for="<?php echo esc_attr( $arn_free_ai_dom ); ?>-key"><?php esc_html_e( 'API key', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
									<input type="password" class="regular-text" id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-key" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[key]" value="" autocomplete="new-password" data-arn-free-ai-field="key">
									<span class="description"><?php esc_html_e( 'Leave empty to keep the saved key.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
									<?php if ( '' !== $arn_free_ai_info['key_url'] ) : ?>
										<a href="<?php echo esc_url( $arn_free_ai_info['key_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Where do I get a key?', 'arn-smart-site-utilities-for-elementor' ); ?></a>
									<?php endif; ?>
								</p>

								<?php if ( 'compatible' === $arn_free_ai_id ) : ?>
									<p>
										<label for="<?php echo esc_attr( $arn_free_ai_dom ); ?>-endpoint"><?php esc_html_e( 'Endpoint', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
										<input type="url" class="regular-text" id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-endpoint" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[endpoint]" value="<?php echo esc_attr( (string) ( $arn_free_ai_config['endpoint'] ?? '' ) ); ?>" placeholder="https://example.com/v1/chat/completions" data-arn-free-ai-field="endpoint">
										<span class="description"><?php esc_html_e( 'The full HTTPS chat-completions address of your service.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
									</p>
								<?php endif; ?>

								<p>
									<label for="<?php echo esc_attr( $arn_free_ai_dom ); ?>-model"><?php esc_html_e( 'Model ID', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
									<input type="text" class="regular-text" id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-model" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[model]" value="<?php echo esc_attr( (string) ( $arn_free_ai_config['model'] ?? '' ) ); ?>" list="<?php echo esc_attr( $arn_free_ai_dom ); ?>-models" autocomplete="off" data-arn-free-ai-field="model">
									<datalist id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-models" data-arn-free-ai-models></datalist>
									<span class="description"><?php esc_html_e( 'Model names change often: click "Load models" to see the ones your key can use.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
								</p>

								<?php if ( 'no' !== $arn_free_ai_info['image'] ) : ?>
									<p>
										<label for="<?php echo esc_attr( $arn_free_ai_dom ); ?>-image-model"><?php esc_html_e( 'Image model ID (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
										<input type="text" class="regular-text" id="<?php echo esc_attr( $arn_free_ai_dom ); ?>-image-model" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[image_model]" value="<?php echo esc_attr( (string) ( $arn_free_ai_config['image_model'] ?? '' ) ); ?>" list="<?php echo esc_attr( $arn_free_ai_dom ); ?>-models" autocomplete="off">
										<span class="description"><?php esc_html_e( 'Leave empty to use the model above for images too.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
									</p>
								<?php endif; ?>

								<?php if ( 'model' === $arn_free_ai_info['image'] ) : ?>
									<p>
										<label>
											<input type="checkbox" name="<?php echo esc_attr( $arn_free_ai_name ); ?>[image_supported]" value="1" <?php checked( ! empty( $arn_free_ai_config['image_supported'] ) ); ?>>
											<?php esc_html_e( 'The image model I entered can read images', 'arn-smart-site-utilities-for-elementor' ); ?>
										</label>
									</p>
								<?php endif; ?>

								<p class="arn-free-ai__actions">
									<button type="button" class="button" data-arn-free-ai-action="models"><?php esc_html_e( 'Load models', 'arn-smart-site-utilities-for-elementor' ); ?></button>
									<button type="button" class="button button-primary" data-arn-free-ai-action="test"><?php esc_html_e( 'Test connection', 'arn-smart-site-utilities-for-elementor' ); ?></button>
									<?php if ( 'saved' === $arn_free_ai_source || 'unreadable' === $arn_free_ai_source ) : ?>
										<button type="button" class="button-link button-link-delete" data-arn-free-ai-action="remove_key"><?php esc_html_e( 'Remove saved key', 'arn-smart-site-utilities-for-elementor' ); ?></button>
									<?php endif; ?>
									<span class="arn-free-ai__status" role="status" aria-live="polite" data-arn-free-ai-status></span>
								</p>
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<section class="arn-free-ai__section">
				<h2><?php esc_html_e( 'Prices', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<?php if ( $arn_free_ai_shared ) : ?>
					<p class="description"><?php esc_html_e( 'Set by the network administrator (US dollars per 1 million tokens). The cost of this site\'s usage is estimated from them.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Optional. Copy the price of each model from the provider\'s pricing page (US dollars per 1 million tokens). Without a price, usage shows tokens only. 0 means free.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php endif; ?>
				<?php if ( $arn_free_ai_pairs ) : ?>
					<table class="widefat striped arn-free-ai__table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Provider and model', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Input $ per 1M tokens', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Output $ per 1M tokens', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $arn_free_ai_pairs as $arn_free_ai_pair ) : ?>
								<?php $arn_free_ai_price = (array) ( $arn_free_ai_settings['prices'][ $arn_free_ai_pair ] ?? array() ); ?>
								<tr>
									<th scope="row"><code><?php echo esc_html( $arn_free_ai_pair ); ?></code></th>
									<?php if ( $arn_free_ai_shared ) : ?>
										<td><?php echo esc_html( '' !== (string) ( $arn_free_ai_price['input'] ?? '' ) ? (string) $arn_free_ai_price['input'] : '—' ); ?></td>
										<td><?php echo esc_html( '' !== (string) ( $arn_free_ai_price['output'] ?? '' ) ? (string) $arn_free_ai_price['output'] : '—' ); ?></td>
									<?php else : ?>
										<td><input type="text" inputmode="decimal" class="small-text" name="arn_free_ai[prices][<?php echo esc_attr( $arn_free_ai_pair ); ?>][input]" value="<?php echo esc_attr( (string) ( $arn_free_ai_price['input'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Input price', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
										<td><input type="text" inputmode="decimal" class="small-text" name="arn_free_ai[prices][<?php echo esc_attr( $arn_free_ai_pair ); ?>][output]" value="<?php echo esc_attr( (string) ( $arn_free_ai_price['output'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Output price', 'arn-smart-site-utilities-for-elementor' ); ?>"></td>
									<?php endif; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php elseif ( $arn_free_ai_shared ) : ?>
					<p><?php esc_html_e( 'The network administrator has entered no prices.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Models appear here after you enter a model ID and save, or after the first requests.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
				<?php endif; ?>
			</section>

			<?php if ( $arn_free_ai_network ) : ?>
				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Monthly limit', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Optional. Each site that uses this connection gets this limit for its own usage of the month: when either limit is reached on a site, that site sends no new AI request until next month. Requests sent at the same moment can go slightly over. Leave empty for no limit.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<?php $arn_free_ai_limit_fields(); ?>
				</section>
			<?php else : ?>
				<?php
				// The site's own usage, also on a site that uses the network's connection; the limits may be the network's.
				$arn_free_ai_month = ARN_Free_AI_Usage::totals( wp_date( 'Y-m-01' ), wp_date( 'Y-m-t' ) );
				$arn_free_ai_limit = ARN_Free_AI_Usage::limit_error( $arn_free_ai_settings );
				?>
				<section class="arn-free-ai__section" data-arn-free-ai-usage>
					<h2><?php esc_html_e( 'Usage and limits', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Counted from every request the ARN Free plugins send. Token numbers come from the provider; when it reports none they are estimated from the text length. Cost is an estimate from the prices above; your provider bill is the final word.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					<div class="arn-free-ai__metrics">
						<div><strong data-arn-free-ai-empty="<?php echo esc_attr( number_format_i18n( 0 ) ); ?>"><?php echo esc_html( number_format_i18n( $arn_free_ai_month['requests'] ) ); ?></strong><span><?php esc_html_e( 'Requests this month', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
						<div><strong data-arn-free-ai-empty="<?php echo esc_attr( number_format_i18n( 0 ) ); ?>"><?php echo esc_html( number_format_i18n( $arn_free_ai_month['input_tokens'] + $arn_free_ai_month['output_tokens'] ) ); ?></strong><span><?php esc_html_e( 'Tokens this month', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
						<div><strong data-arn-free-ai-empty="—"><?php echo esc_html( $arn_free_ai_month['priced'] ? '≈' . $arn_free_ai_money( $arn_free_ai_month['cost'] ) : '—' ); ?></strong><span><?php esc_html_e( 'Cost this month', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
						<div><strong data-arn-free-ai-empty="<?php echo esc_attr( number_format_i18n( 0 ) ); ?>"><?php echo esc_html( number_format_i18n( $arn_free_ai_month['failed'] ) ); ?></strong><span><?php esc_html_e( 'Failed this month', 'arn-smart-site-utilities-for-elementor' ); ?></span></div>
					</div>
					<?php if ( $arn_free_ai_limit ) : ?>
						<div class="notice notice-warning inline" data-arn-free-ai-usage-report><p><?php esc_html_e( 'The monthly limit is reached: AI requests are paused until next month (connection tests still work).', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
					<?php endif; ?>

					<?php
					$arn_free_ai_from = wp_date( 'Y-m-01' );
					$arn_free_ai_to   = wp_date( 'Y-m-t' );
					$arn_free_ai_sets = array(
						'product'  => array(
							__( 'This month by plugin', 'arn-smart-site-utilities-for-elementor' ),
							static function ( $label ) use ( $arn_free_ai_products ) {
								if ( ARN_Free_AI::TEST_PRODUCT === $label ) {
									return __( 'Connection tests', 'arn-smart-site-utilities-for-elementor' );
								}

								return $arn_free_ai_products[ $label ]['label'] ?? $label;
							},
						),
						'feature'  => array(
							__( 'This month by feature', 'arn-smart-site-utilities-for-elementor' ),
							static function ( $label ) use ( $arn_free_ai_features ) {
								return $arn_free_ai_features[ $label ] ?? $label;
							},
						),
						'provider' => array(
							__( 'This month by model', 'arn-smart-site-utilities-for-elementor' ),
							static function ( $label ) {
								return $label;
							},
						),
					);
					?>
					<?php foreach ( $arn_free_ai_sets as $arn_free_ai_group => $arn_free_ai_set ) : ?>
						<?php
						$arn_free_ai_rows = ARN_Free_AI_Usage::report(
							array(
								'from'  => $arn_free_ai_from,
								'to'    => $arn_free_ai_to,
								'group' => $arn_free_ai_group,
							)
						);
						?>
						<?php if ( $arn_free_ai_rows ) : ?>
							<details class="arn-free-ai__fold" data-arn-free-ai-usage-report>
								<summary><?php echo esc_html( $arn_free_ai_set[0] ); ?></summary>
								<?php $arn_free_ai_table( $arn_free_ai_rows, $arn_free_ai_set[1] ); ?>
							</details>
						<?php endif; ?>
					<?php endforeach; ?>

					<?php
					$arn_free_ai_months = ARN_Free_AI_Usage::report(
						array(
							'from'  => wp_date( 'Y-m-01', strtotime( '-11 months' ) ),
							'group' => 'month',
						)
					);
					?>
					<?php if ( count( $arn_free_ai_months ) > 1 ) : ?>
						<details class="arn-free-ai__fold" data-arn-free-ai-usage-report>
							<summary><?php esc_html_e( 'Last 12 months', 'arn-smart-site-utilities-for-elementor' ); ?></summary>
							<?php
							$arn_free_ai_table(
								$arn_free_ai_months,
								static function ( $label ) {
									return $label;
								}
							);
							?>
						</details>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( '* Some requests in this row had no price, so the cost covers only part of them.', 'arn-smart-site-utilities-for-elementor' ); ?></p>

					<h3><?php esc_html_e( 'Monthly limit', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
					<?php if ( $arn_free_ai_shared ) : ?>
						<p class="description"><?php esc_html_e( 'Set by the network administrator; it applies to this site\'s own usage of the month.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<p>
							<?php esc_html_e( 'Tokens per month', 'arn-smart-site-utilities-for-elementor' ); ?>:
							<strong><?php echo esc_html( $arn_free_ai_settings['limits']['tokens'] ? number_format_i18n( $arn_free_ai_settings['limits']['tokens'] ) : __( 'No limit', 'arn-smart-site-utilities-for-elementor' ) ); ?></strong>
							<br>
							<?php esc_html_e( 'US dollars per month', 'arn-smart-site-utilities-for-elementor' ); ?>:
							<strong><?php echo esc_html( $arn_free_ai_settings['limits']['usd'] ? $arn_free_ai_money( $arn_free_ai_settings['limits']['usd'] ) : __( 'No limit', 'arn-smart-site-utilities-for-elementor' ) ); ?></strong>
						</p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Optional. When either limit is reached, no new AI request is sent until next month; connection tests still work. Requests sent at the same moment can go slightly over. Leave empty for no limit.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
						<?php $arn_free_ai_limit_fields(); ?>
					<?php endif; ?>
					<p class="arn-free-ai__actions" data-arn-free-ai-card="usage">
						<button type="button" class="button" data-arn-free-ai-action="clear_usage"><?php esc_html_e( 'Clear usage history', 'arn-smart-site-utilities-for-elementor' ); ?></button>
						<span class="arn-free-ai__status" role="status" aria-live="polite" data-arn-free-ai-status></span>
					</p>
				</section>

				<section class="arn-free-ai__section">
					<h2><?php esc_html_e( 'Plugins', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
					<?php if ( $arn_free_ai_products ) : ?>
						<table class="widefat striped arn-free-ai__table">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Plugin', 'arn-smart-site-utilities-for-elementor' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Version', 'arn-smart-site-utilities-for-elementor' ); ?></th>
									<th scope="col"><?php esc_html_e( 'AI allowed', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $arn_free_ai_products as $arn_free_ai_product_id => $arn_free_ai_product ) : ?>
									<?php $arn_free_ai_allowed = $arn_free_ai_settings['products'][ $arn_free_ai_product_id ]['allowed'] ?? true; ?>
									<tr>
										<th scope="row"><?php echo esc_html( $arn_free_ai_product['label'] ); ?></th>
										<td><?php echo esc_html( $arn_free_ai_product['version'] ); ?></td>
										<td>
											<label>
												<input type="checkbox" name="arn_free_ai[products][<?php echo esc_attr( $arn_free_ai_product_id ); ?>]" value="1" <?php checked( (bool) $arn_free_ai_allowed ); ?>>
												<span class="screen-reader-text"><?php echo esc_html( $arn_free_ai_product['label'] ); ?></span>
											</label>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
					<p class="description">
						<?php
						/* translators: 1: module version, 2: plugin folder name. */
						echo esc_html( sprintf( __( 'ARN Free AI %1$s is running from the "%2$s" plugin. When several ARN Free plugins are installed, the newest copy runs.', 'arn-smart-site-utilities-for-elementor' ), ARN_Free_AI::VERSION, $arn_free_ai_runner ) );
						?>
					</p>
				</section>
			<?php endif; ?>

			<?php submit_button( __( 'Save settings', 'arn-smart-site-utilities-for-elementor' ) ); ?>
		</form>

		<?php if ( $arn_free_ai_network ) : ?>
			<section class="arn-free-ai__section arn-free-ai__danger">
				<h2><?php esc_html_e( 'Delete network AI settings', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="arn_free_ai_network_delete">
					<?php wp_nonce_field( 'arn_free_ai_network_delete' ); ?>
					<p>
						<label>
							<input type="checkbox" name="confirm" value="1" required>
							<?php esc_html_e( 'Delete the network AI connection, its saved keys and the network key. The sites keep their own AI settings and use them again.', 'arn-smart-site-utilities-for-elementor' ); ?>
						</label>
					</p>
					<p><button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete network AI settings', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</form>
			</section>
		<?php else : ?>
			<section class="arn-free-ai__section arn-free-ai__danger">
				<h2><?php esc_html_e( 'Delete all data', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="arn_free_ai_delete_all">
					<?php wp_nonce_field( 'arn_free_ai_delete_all' ); ?>
					<p>
						<label>
							<input type="checkbox" name="confirm" value="1" required>
							<?php esc_html_e( 'Delete every ARN Free AI setting, saved key and usage row on this site.', 'arn-smart-site-utilities-for-elementor' ); ?>
						</label>
					</p>
					<p><button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete all ARN Free AI data', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</form>
			</section>
		<?php endif; ?>
	</div>
	<?php
};
