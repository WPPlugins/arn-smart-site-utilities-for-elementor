<?php
/**
 * Listings CSV import (VDX-F-074): the import screen of a listing type
 * (ARNSMESU_Listings_Import_Admin::render_page()).
 *
 * $arnsmesu_import:
 *   post_type  listing type of the page;
 *   object     its WP_Post_Type;
 *   run        the import of the site (ARNSMESU_Listings_Import::run(); empty when none);
 *   notice     notice code of the last task ('' for none).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arnsmesu_post_type = $arnsmesu_import['post_type'];
$arnsmesu_object    = $arnsmesu_import['object'];
$arnsmesu_run       = $arnsmesu_import['run'];
$arnsmesu_finished  = $arnsmesu_run && in_array( $arnsmesu_run['phase'], array( 'done', 'cancelled' ), true );
$arnsmesu_elsewhere = $arnsmesu_run && $arnsmesu_run['post_type'] !== $arnsmesu_post_type;
$arnsmesu_action    = admin_url( 'admin-post.php' );
$arnsmesu_limits    = ARNSMESU_Listings_Import_Media::default_limits();
?>
<div class="wrap arnsmesu-lst-import">
	<h1>
		<?php
		/* translators: %s: plural name of the listing type. */
		echo esc_html( sprintf( __( 'Import %s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_object->labels->name ) );
		?>
	</h1>

	<?php if ( '' !== $arnsmesu_import['notice'] ) : ?>
		<div class="notice notice-info is-dismissible">
			<p><?php echo esc_html( ARNSMESU_Listings_Import_Admin::notice_text( $arnsmesu_import['notice'] ) ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $arnsmesu_elsewhere && ! $arnsmesu_finished ) : ?>
		<?php $arnsmesu_other = get_post_type_object( $arnsmesu_run['post_type'] ); ?>
		<div class="notice notice-warning">
			<p>
				<?php
				/* translators: %s: plural name of another listing type. */
				echo esc_html( sprintf( __( 'An import of %s is not finished. One import runs at a time; finish or cancel it first.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_other ? $arnsmesu_other->labels->name : $arnsmesu_run['post_type'] ) );
				?>
				<a href="<?php echo esc_url( ARNSMESU_Listings_Import_Admin::page_url( $arnsmesu_run['post_type'] ) ); ?>"><?php esc_html_e( 'Open that import', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</p>
		</div>

	<?php elseif ( ! $arnsmesu_run || ( $arnsmesu_finished && $arnsmesu_elsewhere ) ) : ?>
		<p><?php esc_html_e( 'Make new listings from a CSV file. A row whose import ID was imported before is left alone, so the same file can be imported again without copies. You map the columns and check the whole file before anything is written.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<p><?php esc_html_e( 'Images can be attachment IDs or addresses of this site\'s media library (linked, never copied) or web addresses (downloaded during the import: public addresses only, JPEG, PNG, GIF or WebP, never SVG). An "old address" column sends visitors of the old addresses to the new listings with a 301 redirect.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		<form method="post" action="<?php echo esc_url( $arnsmesu_action ); ?>" enctype="multipart/form-data">
			<?php ARNSMESU_Listings_Import_Admin::hidden_fields( 'upload', $arnsmesu_post_type, array() ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="arnsmesu-import-file"><?php esc_html_e( 'CSV file', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
					<td>
						<input type="file" id="arnsmesu-import-file" name="arnsmesu_import_file" accept=".csv,.txt,text/csv" required aria-describedby="arnsmesu-import-file-help">
						<p class="description" id="arnsmesu-import-file-help">
							<?php
							/* translators: %s: largest file size, e.g. 20 MB. */
							echo esc_html( sprintf( __( 'UTF-8 text with comma, semicolon or tab between cells; at most %s. The first row names the columns; each row needs an import ID and a title.', 'arn-smart-site-utilities-for-elementor' ), size_format( min( ARNSMESU_Listings_Import_Csv::MAX_BYTES, wp_max_upload_size() ) ) ) );
							?>
							<a href="<?php echo esc_url( ARNSMESU_Listings_Import_Admin::template_url( $arnsmesu_post_type ) ); ?>">
								<?php
								/* translators: %s: plural name of the listing type. */
								echo esc_html( sprintf( __( 'Download the column template of %s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_object->labels->name ) );
								?>
							</a>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Upload and map the columns', 'arn-smart-site-utilities-for-elementor' ) ); ?>
		</form>

	<?php elseif ( 'mapping' === $arnsmesu_run['phase'] ) : ?>
		<?php
		$arnsmesu_targets = ARNSMESU_Listings_Import_Records::targets( $arnsmesu_post_type );
		$arnsmesu_options = ARNSMESU_Listings_Import_Records::options( $arnsmesu_run );
		$arnsmesu_sep     = array_search( $arnsmesu_run['delimiter'], ARNSMESU_Listings_Import_Admin::SEPARATORS, true );
		?>
		<form method="post" action="<?php echo esc_url( $arnsmesu_action ); ?>">
			<?php ARNSMESU_Listings_Import_Admin::hidden_fields( 'map', $arnsmesu_post_type, $arnsmesu_run ); ?>
			<h2><?php esc_html_e( 'Columns', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<p>
				<?php
				/* translators: 1: file name, 2: number of columns. */
				echo esc_html( sprintf( _n( '%1$s: %2$s column.', '%1$s: %2$s columns.', count( $arnsmesu_run['columns'] ), 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_run['name'], number_format_i18n( count( $arnsmesu_run['columns'] ) ) ) );
				?>
				<label for="arnsmesu-import-delimiter"><?php esc_html_e( 'Separator between cells', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<select id="arnsmesu-import-delimiter" name="delimiter">
					<option value="comma" <?php selected( 'comma', $arnsmesu_sep ); ?>><?php esc_html_e( 'Comma', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					<option value="semicolon" <?php selected( 'semicolon', $arnsmesu_sep ); ?>><?php esc_html_e( 'Semicolon', 'arn-smart-site-utilities-for-elementor' ); ?></option>
					<option value="tab" <?php selected( 'tab', $arnsmesu_sep ); ?>><?php esc_html_e( 'Tab', 'arn-smart-site-utilities-for-elementor' ); ?></option>
				</select>
			</p>
			<table class="widefat striped arnsmesu-lst-import-map">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Column', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'First row', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Import into', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $arnsmesu_run['columns'] as $arnsmesu_index => $arnsmesu_column ) : ?>
						<?php $arnsmesu_chosen = isset( $arnsmesu_run['mapping'][ $arnsmesu_column ] ) ? $arnsmesu_run['mapping'][ $arnsmesu_column ] : 'skip'; ?>
						<tr>
							<th scope="row"><label for="arnsmesu-import-map-<?php echo esc_attr( (string) $arnsmesu_index ); ?>"><?php echo esc_html( (string) $arnsmesu_column ); ?></label></th>
							<td><?php echo esc_html( isset( $arnsmesu_run['sample'][ $arnsmesu_column ] ) ? (string) $arnsmesu_run['sample'][ $arnsmesu_column ] : '' ); ?></td>
							<td>
								<select id="arnsmesu-import-map-<?php echo esc_attr( (string) $arnsmesu_index ); ?>" name="arnsmesu_map[<?php echo esc_attr( (string) $arnsmesu_index ); ?>]">
									<option value="skip"><?php esc_html_e( 'Do not import', 'arn-smart-site-utilities-for-elementor' ); ?></option>
									<?php foreach ( $arnsmesu_targets as $arnsmesu_group => $arnsmesu_list ) : ?>
										<optgroup label="<?php echo esc_attr( $arnsmesu_group ); ?>">
											<?php foreach ( $arnsmesu_list as $arnsmesu_target => $arnsmesu_label ) : ?>
												<option value="<?php echo esc_attr( $arnsmesu_target ); ?>" <?php selected( $arnsmesu_target, $arnsmesu_chosen ); ?>><?php echo esc_html( $arnsmesu_label ); ?></option>
											<?php endforeach; ?>
										</optgroup>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Options', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="arnsmesu-import-status"><?php esc_html_e( 'Status of rows without one', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
					<td>
						<select id="arnsmesu-import-status" name="arnsmesu_options[status]">
							<option value="draft" <?php selected( 'draft', $arnsmesu_options['status'] ); ?>><?php esc_html_e( 'Draft', 'arn-smart-site-utilities-for-elementor' ); ?></option>
							<option value="pending" <?php selected( 'pending', $arnsmesu_options['status'] ); ?>><?php esc_html_e( 'Pending review', 'arn-smart-site-utilities-for-elementor' ); ?></option>
							<option value="publish" <?php selected( 'publish', $arnsmesu_options['status'] ); ?>><?php esc_html_e( 'Published', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="arnsmesu-import-owner"><?php esc_html_e( 'Owner of rows without a known user', 'arn-smart-site-utilities-for-elementor' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_users(
							array(
								'name'       => 'arnsmesu_options[owner]',
								'id'         => 'arnsmesu-import-owner',
								'selected'   => (int) $arnsmesu_options['owner'],
								'capability' => array( 'edit_posts' ),
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'An owner column names users by user name or e-mail. No user account is made: rows whose user is not found get this owner.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Rows without an expiry date', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Rows without an expiry date', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
							<label><input type="radio" name="arnsmesu_options[no_expiry]" value="profile" <?php checked( 'profile', $arnsmesu_options['no_expiry'] ); ?>> <?php esc_html_e( 'Expire like other listings of this type', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
							<label><input type="radio" name="arnsmesu_options[no_expiry]" value="never" <?php checked( 'never', $arnsmesu_options['no_expiry'] ); ?>> <?php esc_html_e( 'Never expire', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Numbers', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					<td>
						<label><input type="checkbox" name="arnsmesu_options[decimal_comma]" value="1" <?php checked( 1, (int) $arnsmesu_options['decimal_comma'] ); ?>> <?php esc_html_e( 'The file uses a decimal comma (1250000,50)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Old addresses', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					<td>
						<label><input type="checkbox" name="arnsmesu_options[redirects]" value="1" <?php checked( 1, (int) $arnsmesu_options['redirects'] ); ?>> <?php esc_html_e( 'Redirect old addresses to the new listings (301)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Images', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Images', 'arn-smart-site-utilities-for-elementor' ); ?></legend>
							<label><input type="checkbox" name="arnsmesu_options[images]" value="1" <?php checked( 1, (int) $arnsmesu_options['images'] ); ?>> <?php esc_html_e( 'Download images from web addresses', 'arn-smart-site-utilities-for-elementor' ); ?></label><br>
							<label><input type="checkbox" name="arnsmesu_options[first_as_featured]" value="1" <?php checked( 1, (int) $arnsmesu_options['first_as_featured'] ); ?>> <?php esc_html_e( 'Use the first photo as the featured image when a row has none', 'arn-smart-site-utilities-for-elementor' ); ?></label>
							<p>
								<label for="arnsmesu-import-image-mb"><?php esc_html_e( 'Largest image (MB)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
								<input type="number" class="small-text" id="arnsmesu-import-image-mb" name="arnsmesu_options[limits][image_mb]" min="1" max="50" value="<?php echo esc_attr( (string) $arnsmesu_options['limits']['image_mb'] ); ?>">
								<label for="arnsmesu-import-megapixels"><?php esc_html_e( 'Largest image (megapixels)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
								<input type="number" class="small-text" id="arnsmesu-import-megapixels" name="arnsmesu_options[limits][megapixels]" min="1" max="200" value="<?php echo esc_attr( (string) $arnsmesu_options['limits']['megapixels'] ); ?>">
								<label for="arnsmesu-import-per-listing"><?php esc_html_e( 'Images per listing', 'arn-smart-site-utilities-for-elementor' ); ?></label>
								<input type="number" class="small-text" id="arnsmesu-import-per-listing" name="arnsmesu_options[limits][per_listing]" min="1" max="100" value="<?php echo esc_attr( (string) $arnsmesu_options['limits']['per_listing'] ); ?>">
								<label for="arnsmesu-import-run-gb"><?php esc_html_e( 'Downloads per import (GB)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
								<input type="number" class="small-text" id="arnsmesu-import-run-gb" name="arnsmesu_options[limits][run_gb]" min="0.1" max="20" step="0.1" value="<?php echo esc_attr( (string) $arnsmesu_options['limits']['run_gb'] ); ?>">
							</p>
							<p class="description">
								<?php
								/* translators: 1: largest image in MB, 2: megapixels, 3: images per listing, 4: GB per import. */
								echo esc_html( sprintf( __( 'Defaults: %1$s MB, %2$s megapixels, %3$s images per listing, %4$s GB per import, 15 seconds per image. Local and private network addresses are never fetched.', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_limits['image_mb'], $arnsmesu_limits['megapixels'], $arnsmesu_limits['per_listing'], $arnsmesu_limits['run_gb'] ) );
								?>
							</p>
						</fieldset>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Check the file', 'arn-smart-site-utilities-for-elementor' ), 'primary', 'submit', false ); ?>
			<p class="description"><?php esc_html_e( 'The check reads the whole file and writes nothing; you see its report before the import starts.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</form>
		<form method="post" action="<?php echo esc_url( $arnsmesu_action ); ?>">
			<?php ARNSMESU_Listings_Import_Admin::hidden_fields( 'cancel', $arnsmesu_post_type, $arnsmesu_run ); ?>
			<?php submit_button( __( 'Cancel the import', 'arn-smart-site-utilities-for-elementor' ), 'secondary', 'submit', false ); ?>
		</form>

	<?php elseif ( in_array( $arnsmesu_run['phase'], ARNSMESU_Listings_Import::ACTIVE, true ) ) : ?>
		<?php $arnsmesu_progress = ARNSMESU_Listings_Import::progress( $arnsmesu_run ); ?>
		<div class="arnsmesu-lst-import-progress" data-arnsmesu-import data-run="<?php echo esc_attr( $arnsmesu_run['id'] ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( ARNSMESU_Listings_Import_Admin::NONCE ) ); ?>">
			<h2><?php echo esc_html( 'dry' === $arnsmesu_run['phase'] ? __( 'Checking the file', 'arn-smart-site-utilities-for-elementor' ) : __( 'Importing', 'arn-smart-site-utilities-for-elementor' ) ); ?></h2>
			<p>
				<label for="arnsmesu-import-progress"><?php esc_html_e( 'Progress', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<progress id="arnsmesu-import-progress" max="100" value="<?php echo esc_attr( (string) $arnsmesu_progress ); ?>"><?php echo esc_html( $arnsmesu_progress . '%' ); ?></progress>
			</p>
			<p class="arnsmesu-lst-import-status" role="status" aria-live="polite"><?php echo esc_html( ARNSMESU_Listings_Import_Admin::status_text( $arnsmesu_run ) ); ?></p>
			<p class="description"><?php esc_html_e( 'You can leave this screen: the import goes on in the background and you can come back to it.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<form method="post" action="<?php echo esc_url( $arnsmesu_action ); ?>" class="arnsmesu-lst-import-continue">
				<?php ARNSMESU_Listings_Import_Admin::hidden_fields( 'continue', $arnsmesu_post_type, $arnsmesu_run ); ?>
				<?php submit_button( __( 'Continue', 'arn-smart-site-utilities-for-elementor' ), 'primary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( $arnsmesu_action ); ?>">
				<?php ARNSMESU_Listings_Import_Admin::hidden_fields( 'cancel', $arnsmesu_post_type, $arnsmesu_run ); ?>
				<?php submit_button( __( 'Cancel the import', 'arn-smart-site-utilities-for-elementor' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>

	<?php elseif ( 'review' === $arnsmesu_run['phase'] ) : ?>
		<?php $arnsmesu_counts = $arnsmesu_run['counts']; ?>
		<h2><?php esc_html_e( 'Check complete: nothing was written yet', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
		<?php
		ARNSMESU_Listings_Import_Admin::print_counts(
			array(
				__( 'Rows read', 'arn-smart-site-utilities-for-elementor' )                              => $arnsmesu_counts['rows'],
				__( 'New listings to make', 'arn-smart-site-utilities-for-elementor' )                   => $arnsmesu_counts['new'],
				__( 'Imported before (left alone)', 'arn-smart-site-utilities-for-elementor' )           => $arnsmesu_counts['exists'],
				__( 'Rows of other listing types (left out)', 'arn-smart-site-utilities-for-elementor' ) => $arnsmesu_counts['other'],
				__( 'Rows left out (no import ID or title, not UTF-8)', 'arn-smart-site-utilities-for-elementor' ) => $arnsmesu_counts['invalid'],
				__( 'Import IDs repeated in the file (left out)', 'arn-smart-site-utilities-for-elementor' ) => $arnsmesu_counts['duplicates'],
				__( 'Owners not found (the chosen owner is used)', 'arn-smart-site-utilities-for-elementor' ) => $arnsmesu_counts['owners'],
				__( 'Images of this site to link', 'arn-smart-site-utilities-for-elementor' )            => $arnsmesu_counts['linked'],
				__( 'Images to download', 'arn-smart-site-utilities-for-elementor' )                     => $arnsmesu_counts['remote'],
				__( 'Old addresses to redirect', 'arn-smart-site-utilities-for-elementor' )              => $arnsmesu_counts['redirects'],
				__( 'Problems', 'arn-smart-site-utilities-for-elementor' )                               => $arnsmesu_counts['problems'],
			),
			__( 'Result of the check', 'arn-smart-site-utilities-for-elementor' )
		);
		ARNSMESU_Listings_Import_Admin::print_problems( $arnsmesu_run );
		?>
		<?php if ( $arnsmesu_run['hosts'] ) : ?>
			<p>
				<?php
				/* translators: %s: list of host names. */
				echo esc_html( sprintf( __( 'Images are downloaded from: %s.', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $arnsmesu_run['hosts'] ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php $arnsmesu_personal = ARNSMESU_Listings_Import_Admin::personal_columns( $arnsmesu_run ); ?>
		<?php if ( $arnsmesu_personal ) : ?>
			<p>
				<?php
				/* translators: %s: list of column names. */
				echo esc_html( sprintf( __( 'These columns hold personal data: %s. The values become part of the listings and of the site\'s personal data export and erasure tools.', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $arnsmesu_personal ) ) );
				?>
			</p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( $arnsmesu_action ); ?>">
			<?php ARNSMESU_Listings_Import_Admin::hidden_fields( 'confirm', $arnsmesu_post_type, $arnsmesu_run ); ?>
			<?php if ( $arnsmesu_run['terms'] ) : ?>
				<h3><?php esc_html_e( 'Terms that do not exist yet', 'arn-smart-site-utilities-for-elementor' ); ?></h3>
				<ul class="ul-disc">
					<?php foreach ( array_slice( $arnsmesu_run['terms'], 0, 20 ) as $arnsmesu_term ) : ?>
						<li><?php echo esc_html( $arnsmesu_term ); ?></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( count( $arnsmesu_run['terms'] ) > 20 || $arnsmesu_run['terms_more'] ) : ?>
					<p>
						<?php
						$arnsmesu_more = count( $arnsmesu_run['terms'] ) - 20;
						/* translators: %s: number of further term paths. */
						echo esc_html( $arnsmesu_run['terms_more'] ? __( 'And more.', 'arn-smart-site-utilities-for-elementor' ) : sprintf( _n( 'And %s more.', 'And %s more.', $arnsmesu_more, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $arnsmesu_more ) ) );
						?>
					</p>
				<?php endif; ?>
				<p>
					<label><input type="checkbox" name="create_terms" value="1" checked> <?php esc_html_e( 'Make these terms (names are compared as the database compares them; check the list for near-duplicates first)', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				</p>
			<?php else : ?>
				<input type="hidden" name="create_terms" value="1">
			<?php endif; ?>
			<?php if ( $arnsmesu_counts['new'] > 0 ) : ?>
				<?php
				/* translators: %s: number of listings. */
				submit_button( sprintf( _n( 'Import %s listing', 'Import %s listings', $arnsmesu_counts['new'], 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $arnsmesu_counts['new'] ) ), 'primary', 'submit', false );
				?>
			<?php else : ?>
				<p><?php esc_html_e( 'There is nothing new to import.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
		</form>
		<form method="post" action="<?php echo esc_url( $arnsmesu_action ); ?>">
			<?php ARNSMESU_Listings_Import_Admin::hidden_fields( 'back', $arnsmesu_post_type, $arnsmesu_run ); ?>
			<?php submit_button( __( 'Back to the columns', 'arn-smart-site-utilities-for-elementor' ), 'secondary', 'submit', false ); ?>
		</form>
		<form method="post" action="<?php echo esc_url( $arnsmesu_action ); ?>">
			<?php ARNSMESU_Listings_Import_Admin::hidden_fields( 'cancel', $arnsmesu_post_type, $arnsmesu_run ); ?>
			<?php submit_button( __( 'Cancel the import', 'arn-smart-site-utilities-for-elementor' ), 'secondary', 'submit', false ); ?>
		</form>

	<?php else : ?>
		<?php $arnsmesu_counts = $arnsmesu_run['counts']; ?>
		<h2><?php echo esc_html( 'done' === $arnsmesu_run['phase'] ? __( 'Import complete', 'arn-smart-site-utilities-for-elementor' ) : __( 'Import cancelled', 'arn-smart-site-utilities-for-elementor' ) ); ?></h2>
		<?php if ( isset( $arnsmesu_run['error'] ) && 'file' === $arnsmesu_run['error'] ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'The file of the import is missing, so the import stopped.', 'arn-smart-site-utilities-for-elementor' ); ?></p></div>
		<?php endif; ?>
		<?php
		ARNSMESU_Listings_Import_Admin::print_counts(
			array(
				__( 'Listings made', 'arn-smart-site-utilities-for-elementor' )                          => $arnsmesu_counts['created'],
				__( 'Imported before (left alone)', 'arn-smart-site-utilities-for-elementor' )           => $arnsmesu_counts['exists'],
				__( 'Rows of other listing types (left out)', 'arn-smart-site-utilities-for-elementor' ) => $arnsmesu_counts['other'],
				__( 'Rows left out (no import ID or title, not UTF-8)', 'arn-smart-site-utilities-for-elementor' ) => $arnsmesu_counts['invalid'],
				__( 'Import IDs repeated in the file (left out)', 'arn-smart-site-utilities-for-elementor' ) => $arnsmesu_counts['duplicates'],
				__( 'Rows that could not be saved', 'arn-smart-site-utilities-for-elementor' )           => $arnsmesu_counts['failed'],
				__( 'Owners not found (the chosen owner was used)', 'arn-smart-site-utilities-for-elementor' ) => $arnsmesu_counts['owners'],
				__( 'Terms made', 'arn-smart-site-utilities-for-elementor' )                             => $arnsmesu_counts['terms_made'],
				__( 'Images of this site linked', 'arn-smart-site-utilities-for-elementor' )             => $arnsmesu_counts['linked'],
				__( 'Images downloaded', 'arn-smart-site-utilities-for-elementor' )                      => $arnsmesu_counts['fetched'],
				__( 'Images that could not be downloaded', 'arn-smart-site-utilities-for-elementor' )    => $arnsmesu_counts['image_failed'],
				__( 'Old addresses redirected', 'arn-smart-site-utilities-for-elementor' )               => $arnsmesu_counts['redirects'],
				__( 'Problems', 'arn-smart-site-utilities-for-elementor' )                               => $arnsmesu_counts['problems'],
			),
			__( 'Result of the import', 'arn-smart-site-utilities-for-elementor' )
		);
		ARNSMESU_Listings_Import_Admin::print_problems( $arnsmesu_run );
		?>
		<p>
			<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $arnsmesu_post_type ) ); ?>">
				<?php
				/* translators: %s: plural name of the listing type. */
				echo esc_html( sprintf( __( 'See the %s', 'arn-smart-site-utilities-for-elementor' ), $arnsmesu_object->labels->name ) );
				?>
			</a>
		</p>
		<form method="post" action="<?php echo esc_url( $arnsmesu_action ); ?>">
			<?php ARNSMESU_Listings_Import_Admin::hidden_fields( 'clear', $arnsmesu_post_type, $arnsmesu_run ); ?>
			<?php submit_button( __( 'Start a new import', 'arn-smart-site-utilities-for-elementor' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php endif; ?>
</div>
