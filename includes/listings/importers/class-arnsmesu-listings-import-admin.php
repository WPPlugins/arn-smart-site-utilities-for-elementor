<?php
/**
 * Listings CSV import (VDX-F-074): the screens. "Import" under each listing type's menu
 * (edit.php?post_type=<type>&page=arnsmesu-lst-import-<type>) shows the step the import of
 * the site is in (views/import.php): upload, mapping, the dry run's progress and report,
 * the import's progress and its report.
 *
 * Every form posts to admin-post.php (ACTION, with a task) with a nonce and is checked
 * against ARNSMESU_Listings_Import::can_import() for the listing type of the page and of
 * the import; steps come from admin-ajax.php (AJAX) while the screen is open, or from the
 * "Continue" button without JavaScript. A notice code (never a text of the request) comes
 * back in the address after a task. The template download (TEMPLATE) gives a CSV with the
 * columns of the type.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Import_Admin {

	/** Start of the page slug; the post type follows. */
	const PAGE_PREFIX = 'arnsmesu-lst-import-';

	/** admin-post.php action of the forms. */
	const ACTION = 'arnsmesu_lst_import';

	/** admin-ajax.php action of a step. */
	const AJAX = 'arnsmesu_lst_import_step';

	/** admin-post.php action of the template download. */
	const TEMPLATE = 'arnsmesu_lst_import_template';

	/** Nonce action of the forms and the steps. */
	const NONCE = 'arnsmesu_lst_import';

	/** Address argument of a notice code. */
	const NOTICE_ARG = 'arnsmesu_lst_import_notice';

	/** Script handle of the screen. */
	const HANDLE = 'arnsmesu-listings-import';

	/** Tasks of the forms. */
	const TASKS = array( 'upload', 'map', 'confirm', 'back', 'cancel', 'clear', 'continue' );

	/** Separators of the mapping form: form value => separator. */
	const SEPARATORS = array(
		'comma'     => ',',
		'semicolon' => ';',
		'tab'       => "\t",
	);

	/**
	 * Hooks of the screens (wp-admin, while the module runs).
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_' . self::TEMPLATE, array( __CLASS__, 'template' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax_step' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/* Menu and addresses ----------------------------------------------------------------------- */

	/**
	 * "Import" under each listing type's menu, for users who may import that type.
	 *
	 * @return void
	 */
	public static function menu() {
		foreach ( array_keys( ARNSMESU_Listings::types() ) as $post_type ) {
			$object = get_post_type_object( $post_type );
			if ( ! $object || ! ARNSMESU_Listings_Import::can_import( $post_type ) ) {
				continue;
			}
			$parent = self::parent_slug( $object );
			/* translators: %s: plural name of the listing type. */
			$title = sprintf( __( 'Import: %s', 'arn-smart-site-utilities-for-elementor' ), $object->labels->name );
			$label = 'edit.php?post_type=' . $post_type === $parent ? __( 'Import', 'arn-smart-site-utilities-for-elementor' ) : $title;
			add_submenu_page( $parent, esc_html( $title ), esc_html( $label ), 'upload_files', self::PAGE_PREFIX . $post_type, array( __CLASS__, 'render_page' ) );
		}
	}

	/**
	 * The menu a type's screens are under: its own, or the menu of the type it is shown in.
	 *
	 * @param WP_Post_Type $object Post type.
	 * @return string
	 */
	private static function parent_slug( WP_Post_Type $object ) {
		return is_string( $object->show_in_menu ) && '' !== $object->show_in_menu ? $object->show_in_menu : 'edit.php?post_type=' . $object->name;
	}

	/**
	 * Address of the import screen of a type.
	 *
	 * @param string $post_type Post type.
	 * @param array  $args      Query arguments (the notice).
	 * @return string
	 */
	public static function page_url( $post_type, array $args = array() ) {
		$object = get_post_type_object( (string) $post_type );
		$parent = $object ? self::parent_slug( $object ) : 'edit.php?post_type=' . $post_type;

		return add_query_arg( array_merge( array( 'page' => self::PAGE_PREFIX . $post_type ), $args ), admin_url( $parent ) );
	}

	/**
	 * Address of the template download of a type.
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	public static function template_url( $post_type ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'    => self::TEMPLATE,
					'post_type' => $post_type,
				),
				admin_url( 'admin-post.php' )
			),
			self::TEMPLATE
		);
	}

	/**
	 * The listing type of the shown import screen.
	 *
	 * @return string '' when the page is not one of them.
	 */
	private static function current_type() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which screen to show.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 !== strpos( $page, self::PAGE_PREFIX ) ) {
			return '';
		}
		$post_type = substr( $page, strlen( self::PAGE_PREFIX ) );

		return null !== ARNSMESU_Listings::profile( $post_type ) ? $post_type : '';
	}

	/**
	 * admin_enqueue_scripts: the stylesheet and the step script on the import screens.
	 *
	 * @param string $hook_suffix Screen.
	 * @return void
	 */
	public static function assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, '_page_' . self::PAGE_PREFIX ) ) {
			return;
		}
		wp_enqueue_style( self::HANDLE, ARNSMESU_Listings::asset_url( 'css/listings-import.css' ), array(), ARNSMESU_VERSION );
		wp_enqueue_script( self::HANDLE, ARNSMESU_Listings::asset_url( 'js/listings-import.js' ), array(), ARNSMESU_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuListingsImport',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX,
				'text'    => array(
					'retry'   => __( 'The connection was interrupted; trying again …', 'arn-smart-site-utilities-for-elementor' ),
					'stopped' => __( 'The import paused. Use "Continue" to go on; it also goes on by itself in the background.', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
	}

	/* Screen ---------------------------------------------------------------------------------------- */

	/**
	 * The import screen of a listing type.
	 *
	 * @return void
	 */
	public static function render_page() {
		$post_type = self::current_type();
		if ( '' === $post_type || ! ARNSMESU_Listings_Import::can_import( $post_type ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import listings of this type.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		$run = ARNSMESU_Listings_Import::run();
		if ( $run && ! ARNSMESU_Listings_Import::can_import( $run['post_type'] ) && ! in_array( $run['phase'], array( 'done', 'cancelled' ), true ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to see the import that is in progress.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		$arnsmesu_import = array(
			'post_type' => $post_type,
			'object'    => get_post_type_object( $post_type ),
			'run'       => $run,
			'notice'    => self::notice_code(),
		);
		require __DIR__ . '/views/import.php';
	}

	/**
	 * The notice code of the address.
	 *
	 * @return string
	 */
	private static function notice_code() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A code of a fixed list.
		$code = isset( $_GET[ self::NOTICE_ARG ] ) && is_string( $_GET[ self::NOTICE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE_ARG ] ) ) : '';

		return '' !== self::notice_text( $code ) ? $code : '';
	}

	/**
	 * The text of a notice code.
	 *
	 * @param string $code Code.
	 * @return string '' for an unknown code.
	 */
	public static function notice_text( $code ) {
		$texts = array(
			'busy'             => __( 'Another step of the import is running or another import is not finished. Try again in a moment.', 'arn-smart-site-utilities-for-elementor' ),
			'stale'            => __( 'This form belongs to an import that has moved on. The current step is shown below.', 'arn-smart-site-utilities-for-elementor' ),
			'type'             => __( 'The listing type of this import is turned off. Turn it on again to go on.', 'arn-smart-site-utilities-for-elementor' ),
			'too_large'        => __( 'The file is too large. A CSV file may be at most 20 MB.', 'arn-smart-site-utilities-for-elementor' ),
			'no_file'          => __( 'No file arrived. Choose the CSV file again.', 'arn-smart-site-utilities-for-elementor' ),
			'file_type'        => __( 'Choose a CSV file (.csv or .txt).', 'arn-smart-site-utilities-for-elementor' ),
			'folder'           => __( 'The private folder for import files could not be made in the uploads folder.', 'arn-smart-site-utilities-for-elementor' ),
			'file'             => __( 'The file could not be read.', 'arn-smart-site-utilities-for-elementor' ),
			'encoding'         => __( 'The file is not UTF-8 text. In Excel choose "Save as" and the type "CSV UTF-8 (comma delimited)", then upload it again.', 'arn-smart-site-utilities-for-elementor' ),
			'header'           => __( 'The first row of the file must name the columns.', 'arn-smart-site-utilities-for-elementor' ),
			'uploaded'         => __( 'The file is ready. Check how its columns are imported.', 'arn-smart-site-utilities-for-elementor' ),
			'reread'           => __( 'The columns were read again with the new separator. Check the mapping.', 'arn-smart-site-utilities-for-elementor' ),
			'mapping_required' => __( 'Choose a column for "Import ID" and one for "Title".', 'arn-smart-site-utilities-for-elementor' ),
			'mapping_twice'    => __( 'Each field can take only one column. Choose "Do not import" for the extra ones.', 'arn-smart-site-utilities-for-elementor' ),
			'cancelled'        => __( 'The import was cancelled. The listings made so far stay.', 'arn-smart-site-utilities-for-elementor' ),
			'cleared'          => __( 'You can start a new import.', 'arn-smart-site-utilities-for-elementor' ),
		);

		return isset( $texts[ $code ] ) ? $texts[ $code ] : '';
	}

	/**
	 * The text of a problem code of a row.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function problem_text( $code ) {
		$texts = array(
			'invalid_utf8'   => __( 'The row is not UTF-8 text; it is left out.', 'arn-smart-site-utilities-for-elementor' ),
			'missing_key'    => __( 'No import ID; the row is left out.', 'arn-smart-site-utilities-for-elementor' ),
			'missing_title'  => __( 'No title; the row is left out.', 'arn-smart-site-utilities-for-elementor' ),
			'duplicate_key'  => __( 'The import ID appeared in an earlier row; this row is left out.', 'arn-smart-site-utilities-for-elementor' ),
			'write'          => __( 'The listing could not be saved.', 'arn-smart-site-utilities-for-elementor' ),
			'row_stopped'    => __( 'This row stopped the import several times (the server ran out of time or memory); it is left out.', 'arn-smart-site-utilities-for-elementor' ),
			'target'         => __( 'The column points to a field this listing type does not have.', 'arn-smart-site-utilities-for-elementor' ),
			'slug'           => __( 'The slug is empty after cleaning; one is made from the title.', 'arn-smart-site-utilities-for-elementor' ),
			'status'         => __( 'Unknown status (use publish, draft, pending, private or expired); the default status is used.', 'arn-smart-site-utilities-for-elementor' ),
			'date'           => __( 'Not a date; use YYYY-MM-DD or YYYY-MM-DD HH:MM:SS.', 'arn-smart-site-utilities-for-elementor' ),
			'expires'        => __( 'The expiry date is not a date (YYYY-MM-DD); the type\'s own expiry is used.', 'arn-smart-site-utilities-for-elementor' ),
			'owner'          => __( 'No user with this user name or e-mail; the owner chosen for the import is used.', 'arn-smart-site-utilities-for-elementor' ),
			'state'          => __( 'This listing type does not have this state; the listing is available.', 'arn-smart-site-utilities-for-elementor' ),
			'old_url'        => __( 'The old address has no path or is the listing\'s own address; no redirect is made.', 'arn-smart-site-utilities-for-elementor' ),
			'old_url_taken'  => __( 'Another listing already redirects from this old address.', 'arn-smart-site-utilities-for-elementor' ),
			'path'           => __( 'A taxonomy path has an empty level ("A > > B").', 'arn-smart-site-utilities-for-elementor' ),
			'term'           => __( 'A term could not be made.', 'arn-smart-site-utilities-for-elementor' ),
			'term_missing'   => __( 'A term does not exist and making terms is off.', 'arn-smart-site-utilities-for-elementor' ),
			'number'         => __( 'Not a number; use a decimal point and no thousands separator (1250000.50).', 'arn-smart-site-utilities-for-elementor' ),
			'coordinates'    => __( 'The latitude or longitude is out of range.', 'arn-smart-site-utilities-for-elementor' ),
			'url'            => __( 'Not a web address (http or https).', 'arn-smart-site-utilities-for-elementor' ),
			'email'          => __( 'Not an e-mail address.', 'arn-smart-site-utilities-for-elementor' ),
			'phone'          => __( 'Not a phone number.', 'arn-smart-site-utilities-for-elementor' ),
			'choice'         => __( 'Not one of the field\'s choices.', 'arn-smart-site-utilities-for-elementor' ),
			'toggle'         => __( 'Use 1 or 0, yes or no, true or false.', 'arn-smart-site-utilities-for-elementor' ),
			'relation'       => __( 'No such linked listing (use its ID or the import ID of an earlier import).', 'arn-smart-site-utilities-for-elementor' ),
			'image_count'    => __( 'More images than the limit per listing; the extra ones are left out.', 'arn-smart-site-utilities-for-elementor' ),
			'image_source'   => __( 'An image is neither an attachment ID nor a web address.', 'arn-smart-site-utilities-for-elementor' ),
			'image_missing'  => __( 'An image of this site was not found in the media library.', 'arn-smart-site-utilities-for-elementor' ),
			'image_address'  => __( 'An image address is not valid.', 'arn-smart-site-utilities-for-elementor' ),
			'image_scheme'   => __( 'An image address must start with http or https.', 'arn-smart-site-utilities-for-elementor' ),
			'image_port'     => __( 'An image address uses a port other than 80, 443 or 8080.', 'arn-smart-site-utilities-for-elementor' ),
			'image_svg'      => __( 'SVG images are never imported.', 'arn-smart-site-utilities-for-elementor' ),
			'image_host'     => __( 'An image host is not a public name.', 'arn-smart-site-utilities-for-elementor' ),
			'image_blocked'  => __( 'An image address points to a local or private network; it is not fetched.', 'arn-smart-site-utilities-for-elementor' ),
			'image_dns'      => __( 'The host of an image was not found.', 'arn-smart-site-utilities-for-elementor' ),
			'image_redirect' => __( 'An image address redirects too often or without a target.', 'arn-smart-site-utilities-for-elementor' ),
			'image_http'     => __( 'An image could not be downloaded.', 'arn-smart-site-utilities-for-elementor' ),
			'image_size'     => __( 'An image is larger than the size limit.', 'arn-smart-site-utilities-for-elementor' ),
			'image_pixels'   => __( 'An image has more pixels than the limit.', 'arn-smart-site-utilities-for-elementor' ),
			'image_type'     => __( 'A downloaded file is not a JPEG, PNG, GIF or WebP image.', 'arn-smart-site-utilities-for-elementor' ),
			'image_mismatch' => __( 'An image\'s content does not match the extension of its address.', 'arn-smart-site-utilities-for-elementor' ),
			'image_total'    => __( 'The import reached its total download limit; no more images are fetched.', 'arn-smart-site-utilities-for-elementor' ),
			'image_store'    => __( 'A downloaded image could not be saved in the media library.', 'arn-smart-site-utilities-for-elementor' ),
			'image_stopped'  => __( 'An image stopped the import several times (the server ran out of time or memory); it is left out.', 'arn-smart-site-utilities-for-elementor' ),
		);

		return isset( $texts[ $code ] ) ? $texts[ $code ] : __( 'The value could not be used.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * The status line of a running import.
	 *
	 * @param array $run Import.
	 * @return string
	 */
	public static function status_text( array $run ) {
		$counts = $run['counts'];
		switch ( $run['phase'] ) {
			case 'dry':
				/* translators: 1: number of rows read, 2: number of new listings, 3: number of rows imported before. */
				return sprintf( __( 'Checking: %1$s rows read, %2$s new, %3$s imported before. Nothing is written yet.', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $counts['rows'] ), number_format_i18n( $counts['new'] ), number_format_i18n( $counts['exists'] ) );
			case 'write':
				/* translators: 1: number of rows read, 2: number of listings made. */
				return sprintf( __( 'Importing: %1$s rows read, %2$s listings made.', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $counts['rows'] ), number_format_i18n( $counts['created'] ) );
			case 'media':
				/* translators: 1: number of images done, 2: number of images to download. */
				return sprintf( __( 'Downloading images: %1$s of %2$s.', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $counts['fetched'] + $counts['image_failed'] ), number_format_i18n( $counts['queued'] ) );
			case 'review':
				return __( 'The check is complete.', 'arn-smart-site-utilities-for-elementor' );
			case 'done':
				return __( 'The import is complete.', 'arn-smart-site-utilities-for-elementor' );
		}

		return '';
	}

	/**
	 * The problems of a report as list items.
	 *
	 * @param array $run Import.
	 * @return void
	 */
	public static function print_problems( array $run ) {
		if ( empty( $run['problems'] ) ) {
			return;
		}
		$targets = ARNSMESU_Listings_Import_Records::target_list( $run['post_type'] );
		echo '<h3>' . esc_html__( 'Problems', 'arn-smart-site-utilities-for-elementor' ) . '</h3>';
		echo '<ul class="ul-disc">';
		foreach ( $run['problems'] as $problem ) {
			list( $line, $column, $code, $host ) = array_pad( (array) $problem, 4, '' );
			$where = (string) $column;
			if ( isset( $targets[ $where ] ) ) {
				$where = $targets[ $where ];
			}
			$text = self::problem_text( (string) $code );
			if ( '' !== (string) $host ) {
				/* translators: 1: problem, 2: host name of the image address. */
				$text = sprintf( __( '%1$s (%2$s)', 'arn-smart-site-utilities-for-elementor' ), $text, $host );
			}
			if ( '' !== $where ) {
				/* translators: 1: row number, 2: column name, 3: problem. */
				$item = sprintf( __( 'Row %1$s, %2$s: %3$s', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( (int) $line ), $where, $text );
			} else {
				/* translators: 1: row number, 2: problem. */
				$item = sprintf( __( 'Row %1$s: %2$s', 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( (int) $line ), $text );
			}
			echo '<li>' . esc_html( $item ) . '</li>';
		}
		echo '</ul>';
		$more = (int) $run['counts']['problems'] - count( $run['problems'] );
		if ( $more > 0 ) {
			/* translators: %s: number of problems not listed. */
			echo '<p>' . esc_html( sprintf( _n( 'And %s more problem.', 'And %s more problems.', $more, 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $more ) ) ) . '</p>';
		}
	}

	/**
	 * A table of counts (label => number), rows with 0 left out except the first.
	 *
	 * @param array  $rows    Label => number.
	 * @param string $caption Caption of the table.
	 * @return void
	 */
	public static function print_counts( array $rows, $caption ) {
		echo '<table class="widefat striped arnsmesu-lst-import-counts"><caption class="screen-reader-text">' . esc_html( $caption ) . '</caption><tbody>';
		$first = true;
		foreach ( $rows as $label => $number ) {
			if ( ! $first && (int) $number < 1 ) {
				continue;
			}
			$first = false;
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( number_format_i18n( (int) $number ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Columns mapped to fields that hold personal data (e-mail and phone fields, owners).
	 *
	 * @param array $run Import.
	 * @return string[] Column names.
	 */
	public static function personal_columns( array $run ) {
		$columns = array();
		foreach ( (array) $run['mapping'] as $column => $target ) {
			$field = 0 === strpos( (string) $target, 'field:' ) ? ARNSMESU_Listings_Fields::definition( $run['post_type'], substr( (string) $target, 6 ) ) : null;
			if ( 'post_author' === $target || ( null !== $field && in_array( $field['type'], array( 'email', 'phone' ), true ) ) ) {
				$columns[] = (string) $column;
			}
		}

		return $columns;
	}

	/**
	 * The hidden fields of a form of the screen.
	 *
	 * @param string $task      Task.
	 * @param string $post_type Post type of the page.
	 * @param array  $run       Import ('' run ID without one).
	 * @return void
	 */
	public static function hidden_fields( $task, $post_type, array $run ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="task" value="' . esc_attr( $task ) . '">';
		echo '<input type="hidden" name="post_type" value="' . esc_attr( $post_type ) . '">';
		echo '<input type="hidden" name="run" value="' . esc_attr( isset( $run['id'] ) ? $run['id'] : '' ) . '">';
		wp_nonce_field( self::NONCE );
	}

	/* Handlers ------------------------------------------------------------------------------------- */

	/**
	 * admin-post.php: a task of a form.
	 *
	 * @return void
	 */
	public static function handle() {
		check_admin_referer( self::NONCE );
		$task      = isset( $_POST['task'] ) && is_string( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
		$post_type = isset( $_POST['post_type'] ) && is_string( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
		$run_id    = isset( $_POST['run'] ) && is_string( $_POST['run'] ) ? sanitize_key( wp_unslash( $_POST['run'] ) ) : '';
		if ( ! in_array( $task, self::TASKS, true ) || ! ARNSMESU_Listings_Import::can_import( $post_type ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import listings of this type.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		$run = ARNSMESU_Listings_Import::run();
		if ( 'upload' !== $task && $run && ! ARNSMESU_Listings_Import::can_import( $run['post_type'] ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change this import.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}

		switch ( $task ) {
			case 'upload':
				$result = self::upload( $post_type );
				$notice = is_wp_error( $result ) ? $result->get_error_code() : 'uploaded';
				break;
			case 'map':
				$result = self::map( $run_id, $run );
				$notice = is_wp_error( $result ) ? $result->get_error_code() : ( 'mapping' === $result['phase'] ? 'reread' : '' );
				break;
			case 'confirm':
				$result = ARNSMESU_Listings_Import::confirm( $run_id, ! empty( $_POST['create_terms'] ) );
				$notice = is_wp_error( $result ) ? $result->get_error_code() : '';
				break;
			case 'back':
				$result = ARNSMESU_Listings_Import::back( $run_id );
				$notice = is_wp_error( $result ) ? $result->get_error_code() : '';
				break;
			case 'cancel':
				$result = ARNSMESU_Listings_Import::cancel( $run_id );
				$notice = is_wp_error( $result ) ? $result->get_error_code() : 'cancelled';
				break;
			case 'clear':
				$result = ARNSMESU_Listings_Import::clear( $run_id );
				$notice = is_wp_error( $result ) ? $result->get_error_code() : 'cleared';
				break;
			default:
				$result = $run && $run['id'] === $run_id ? ARNSMESU_Listings_Import::step() : new WP_Error( 'stale' );
				$notice = is_wp_error( $result ) ? $result->get_error_code() : '';
		}

		$target = is_array( $result ) && isset( $result['post_type'] ) ? (string) $result['post_type'] : ( $run && 'clear' !== $task ? (string) $run['post_type'] : $post_type );
		$args   = '' !== self::notice_text( $notice ) ? array( self::NOTICE_ARG => $notice ) : array();
		wp_safe_redirect( self::page_url( ARNSMESU_Listings_Import::can_import( $target ) ? $target : $post_type, $args ) );
		exit;
	}

	/**
	 * The upload task: stores the file and starts the import.
	 *
	 * @param string $post_type Post type.
	 * @return array|WP_Error
	 */
	private static function upload( $post_type ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- handle() checked the nonce.
		if ( ! isset( $_FILES['arnsmesu_import_file'] ) || ! is_array( $_FILES['arnsmesu_import_file'] ) ) {
			return new WP_Error( 'no_file' );
		}
		$file = array();
		foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $part ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- handle() checked the nonce; each part is a scalar checked by store_upload().
			$file[ $part ] = isset( $_FILES['arnsmesu_import_file'][ $part ] ) && is_scalar( $_FILES['arnsmesu_import_file'][ $part ] ) ? $_FILES['arnsmesu_import_file'][ $part ] : '';
		}
		$file['name'] = sanitize_file_name( wp_unslash( (string) $file['name'] ) );
		$stored       = ARNSMESU_Listings_Import::store_upload( $file );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		return ARNSMESU_Listings_Import::begin( $stored, $file['name'], $post_type, get_current_user_id() );
	}

	/**
	 * The mapping task: the targets, options and separator of the form.
	 *
	 * @param string $run_id Import ID of the form.
	 * @param array  $run    Import.
	 * @return array|WP_Error
	 */
	private static function map( $run_id, array $run ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- handle() checked the nonce.
		$targets = isset( $_POST['arnsmesu_map'] ) && is_array( $_POST['arnsmesu_map'] ) ? map_deep( wp_unslash( $_POST['arnsmesu_map'] ), 'sanitize_text_field' ) : array();
		$options = isset( $_POST['arnsmesu_options'] ) && is_array( $_POST['arnsmesu_options'] ) ? map_deep( wp_unslash( $_POST['arnsmesu_options'] ), 'sanitize_text_field' ) : array();
		$sep     = isset( $_POST['delimiter'] ) && is_string( $_POST['delimiter'] ) ? sanitize_key( wp_unslash( $_POST['delimiter'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$delimiter = isset( self::SEPARATORS[ $sep ] ) ? self::SEPARATORS[ $sep ] : ( isset( $run['delimiter'] ) ? $run['delimiter'] : ',' );

		return ARNSMESU_Listings_Import::configure( $run_id, $targets, $options, $delimiter );
	}

	/**
	 * admin-ajax.php: one step of the running import.
	 *
	 * @return void
	 */
	public static function ajax_step() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$run = ARNSMESU_Listings_Import::run();
		if ( ! $run || ! ARNSMESU_Listings_Import::can_import( $run['post_type'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to run this import.', 'arn-smart-site-utilities-for-elementor' ) ), 403 );
		}
		$run_id = isset( $_POST['run'] ) && is_string( $_POST['run'] ) ? sanitize_key( wp_unslash( $_POST['run'] ) ) : '';
		if ( $run['id'] !== $run_id || ! in_array( $run['phase'], ARNSMESU_Listings_Import::ACTIVE, true ) ) {
			wp_send_json_success( array( 'reload' => true ) );
		}
		$result = ARNSMESU_Listings_Import::step();
		if ( is_wp_error( $result ) && 'type' === $result->get_error_code() ) {
			wp_send_json_error( array( 'message' => self::notice_text( 'type' ) ) );
		}
		$busy = is_wp_error( $result );
		$run  = $busy ? $run : $result;
		wp_send_json_success(
			array(
				'busy'     => $busy,
				'progress' => $run ? ARNSMESU_Listings_Import::progress( $run ) : 100,
				'status'   => $run ? self::status_text( $run ) : '',
				'reload'   => ! $run || ! in_array( $run['phase'], ARNSMESU_Listings_Import::ACTIVE, true ),
			)
		);
	}

	/* Template ------------------------------------------------------------------------------------- */

	/**
	 * The column names of the template of a type: the import ID and title first, then every
	 * target of the type under the name the automatic mapping knows.
	 *
	 * @param string $post_type Post type.
	 * @return string[]
	 */
	public static function template_columns( $post_type ) {
		$names   = array(
			'post_content' => 'content',
			'post_excerpt' => 'excerpt',
			'post_name'    => 'slug',
			'post_status'  => 'status',
			'post_date'    => 'date',
			'post_author'  => 'author',
			'state'        => 'listing_state',
		);
		$columns = array( 'import_id', 'title' );
		foreach ( array_keys( ARNSMESU_Listings_Import_Records::target_list( $post_type ) ) as $target ) {
			if ( in_array( $target, array( 'import_id', 'post_title', 'listing_type' ), true ) ) {
				continue;
			}
			$columns[] = isset( $names[ $target ] ) ? $names[ $target ] : (string) preg_replace( '/^(field|tax):/', '', $target );
		}

		return $columns;
	}

	/**
	 * admin-post.php: the template CSV of a type (UTF-8 with a byte order mark, so Excel
	 * reads it as UTF-8).
	 *
	 * @return void
	 */
	public static function template() {
		check_admin_referer( self::TEMPLATE );
		$post_type = isset( $_GET['post_type'] ) && is_string( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		if ( ! ARNSMESU_Listings_Import::can_import( $post_type ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import listings of this type.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $post_type . '-import-template.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		// The column names are keys of the plugin ([a-z0-9_]), so they need no quotes.
		echo ARNSMESU_Listings_Import_Csv::BOM . implode( ',', self::template_columns( $post_type ) ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A CSV file of fixed keys, not HTML.
		exit;
	}
}
