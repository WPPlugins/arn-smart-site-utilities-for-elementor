<?php
/**
 * Donations: the module's tab in ARN Utilities → Smart Features (its settings,
 * arnsmesu_settings['donations']) and the Donations screen (ARN Utilities → Donations).
 *
 * The screen has the plugin's product header and its notices, then the section tabs and the
 * tab's cards: Donations (the list with its filters; sending a receipt again, correcting or
 * cancelling a donation recorded by hand), Record a donation (ARNSMESU_Donations_Manual) and
 * Campaigns (the totals and "Recalculate"). Every change is a POST to admin-post.php with its own
 * nonce and the capability arnvx_manage_donations (administrators have it,
 * ARNSMESU_Donations::grant_cap()); the result comes back as a notice. The screen works while the
 * module is off, so a site that closed its campaign still sees and records its donations.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Donations_Admin {

	/** Admin page slug (menu() adds it under ARN Utilities). */
	const PAGE = 'arn-smart-site-utilities-for-elementor-donations';

	/** admin-post action of every change on the screen. */
	const ACTION = 'arnsmesu_don_admin';

	/** Rows per page of the list. */
	const PER_PAGE = 50;

	/** The issuer texts of the receipts (PZ2-ST02-02): setting => array( most characters, several lines ). */
	const RECEIPT_TEXTS = array(
		'receipt_org_name' => array( 190, false ),
		'receipt_org_addr' => array( 500, true ),
		'receipt_tax_note' => array( 1000, true ),
		'receipt_signer'   => array( 300, true ),
	);

	/**
	 * Hooks of the screen (admin only).
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * The Donations page under ARN Utilities.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( 'arn-smart-site-utilities-for-elementor', __( 'Donations', 'arn-smart-site-utilities-for-elementor' ), __( 'Donations', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Donations::CAP, self::PAGE, array( __CLASS__, 'render_page' ) );
	}

	/**
	 * Address of the screen.
	 *
	 * @param array $args Query arguments (tab, filters …).
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The plugin's admin styles and the screen's own on the screen and on the campaign edit screen.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$editor = $screen && ARNSMESU_Donations_Post_Types::POST_TYPE === $screen->post_type && 'post' === $screen->base;
		if ( false === strpos( (string) $hook, self::PAGE ) && ! $editor ) {
			return;
		}
		if ( ! $editor ) {
			wp_enqueue_style( 'arnsmesu-admin', ARNSMESU_URL . 'assets/css/admin.css', array(), ARNSMESU_VERSION );
		}
		wp_enqueue_style( 'arnsmesu-donations-admin', ARNSMESU_URL . 'assets/css/donations-admin.css', $editor ? array() : array( 'arnsmesu-admin' ), ARNSMESU_VERSION );
	}

	/* Settings panel (Smart Features → Donations) --------------------------------------------- */

	/**
	 * The name of the module's tab under Smart Features (smart-features-donations) and the title of its panel.
	 *
	 * @return string
	 */
	public static function tab_label() {
		return __( 'Donations', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Cleans the submitted settings (the settings sanitizer calls it). The panel's form
	 * (fields_present) sets every value; a write without the panel's fields (the setup wizard's
	 * feature) sets only the switch it carries ("enabled"); without any (null, or another screen's
	 * save) the saved values stay.
	 *
	 * @param array|null $input    The posted arnsmesu_settings['donations'], null when the save did not carry it.
	 * @param array      $previous The stored arnsmesu_settings['donations'].
	 * @return array
	 */
	public static function sanitize( $input, $previous ) {
		$defaults = ARNSMESU_Donations::default_settings();
		$old      = is_array( $previous ) ? array_intersect_key( wp_parse_args( $previous, $defaults ), $defaults ) : $defaults;
		if ( ! is_array( $input ) ) {
			return $old;
		}
		if ( empty( $input['fields_present'] ) ) {
			if ( array_key_exists( 'enabled', $input ) ) {
				$old['enabled'] = ARNSMESU_Tool_UI::flag( $input, 'enabled' ) ? true : false;
			}
			return $old;
		}
		$clean                    = $old;
		$clean['enabled']         = ARNSMESU_Tool_UI::flag( $input, 'enabled' ) ? true : false;
		$clean['min_amount']      = self::money_setting( $input, 'min_amount', 5, 0.01, 10000 );
		$clean['receipt_prefix']  = isset( $input['receipt_prefix'] ) ? ARNSMESU_Donations_Sequences::clean_prefix( $input['receipt_prefix'] ) : 'DR';
		$clean['receipt_subject'] = isset( $input['receipt_subject'] ) && is_scalar( $input['receipt_subject'] ) ? substr( sanitize_text_field( (string) $input['receipt_subject'] ), 0, 190 ) : '';
		$clean['receipt_body']    = isset( $input['receipt_body'] ) && is_scalar( $input['receipt_body'] ) ? substr( sanitize_textarea_field( (string) $input['receipt_body'] ), 0, 5000 ) : '';
		$clean['retention_days']  = self::bounded( $input, 'retention_days', 0, 0, 3650 );
		foreach ( array_keys( self::RECEIPT_TEXTS ) as $field ) {
			$clean[ $field ] = self::clean_receipt_text( $field, isset( $input[ $field ] ) ? $input[ $field ] : '' );
		}
		return $clean;
	}

	/**
	 * One of the receipt's issuer texts (RECEIPT_TEXTS) as it is kept: plain text, one line or
	 * several, cut to its length ('' for anything else).
	 *
	 * @param string $field Setting.
	 * @param mixed  $value Submitted value.
	 * @return string
	 */
	private static function clean_receipt_text( $field, $value ) {
		if ( ! isset( self::RECEIPT_TEXTS[ $field ] ) || ! is_scalar( $value ) ) {
			return '';
		}
		list( $limit, $lines ) = self::RECEIPT_TEXTS[ $field ];
		$text                  = $lines ? sanitize_textarea_field( (string) $value ) : sanitize_text_field( (string) $value );
		return mb_substr( $text, 0, $limit );
	}

	/**
	 * A money setting of a submitted form within its limits (an empty field takes the default).
	 *
	 * @param array  $input   Submitted values.
	 * @param string $field   Field.
	 * @param float  $default Default.
	 * @param float  $min     Least.
	 * @param float  $max     Most.
	 * @return float
	 */
	private static function money_setting( array $input, $field, $default, $min, $max ) {
		$raw = isset( $input[ $field ] ) && is_scalar( $input[ $field ] ) ? str_replace( ',', '.', trim( (string) $input[ $field ] ) ) : '';
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return (float) $default;
		}
		return round( max( (float) $min, min( (float) $max, (float) $raw ) ), 4 );
	}

	/**
	 * A whole number of a submitted form within its limits; an empty or missing field takes the default.
	 *
	 * @param array  $raw     Submitted fields.
	 * @param string $field   Field.
	 * @param int    $default Default.
	 * @param int    $min     Least.
	 * @param int    $max     Most.
	 * @return int
	 */
	private static function bounded( array $raw, $field, $default, $min, $max ) {
		$given = isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) && '' !== trim( (string) $raw[ $field ] );
		return max( $min, min( $max, $given ? absint( $raw[ $field ] ) : $default ) );
	}

	/**
	 * The panel in Smart Features (tab "Donations").
	 *
	 * @param array $settings Plugin settings.
	 * @return void
	 */
	public static function render_panel( array $settings ) {
		$s    = ARNSMESU_Donations::settings( $settings );
		$tool = ARNSMESU_Donations::TOOL;
		ARNSMESU_Tool_UI::panel_open( 'smart-features-' . $tool, self::tab_label(), __( 'One campaign with a goal, one-off donations with suggested and free amounts, numbered e-mail receipts and donations recorded by hand. Online donations need WooCommerce.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<input type="hidden" name="' . esc_attr( ARNSMESU_Tool_UI::name( $tool, 'fields_present' ) ) . '" value="1">';
		ARNSMESU_Tool_UI::toggle( $tool, 'enabled', __( 'Enable the campaign and donations', 'arn-smart-site-utilities-for-elementor' ), $s );
		self::field( 'text', 'min_amount', __( 'Least amount of an online donation', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Required: very small donations made in bulk are how stolen cards are tried out. The campaign may ask for more.', 'arn-smart-site-utilities-for-elementor' ) );
		self::field( 'number', 'retention_days', __( 'Erase donor names and e-mail addresses this many days after their last donation', 'arn-smart-site-utilities-for-elementor' ), $s, __( '0 keeps them. The donations stay as anonymous financial records with their receipt numbers.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Donations and campaign', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';

		echo '<h3>' . esc_html__( 'Receipts', 'arn-smart-site-utilities-for-elementor' ) . '</h3>';
		self::field( 'text', 'receipt_prefix', __( 'Receipt number prefix', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Letters and digits. Numbers look like DR-2026-000123 and start again at 1 every year.', 'arn-smart-site-utilities-for-elementor' ) );
		self::field( 'text', 'receipt_subject', __( 'Receipt e-mail subject', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Empty uses: ', 'arn-smart-site-utilities-for-elementor' ) . ARNSMESU_Donations_Receipts::default_subject() );
		self::field( 'textarea', 'receipt_body', __( 'Text above the receipt', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Empty uses the default text. Placeholders: {name}, {amount}, {total}, {date}, {campaign}, {receipt_no}, {organization}, {address}, {link}, {site}. {organization} and {address} are the issuer below.', 'arn-smart-site-utilities-for-elementor' ) );
		self::field( 'text', 'receipt_org_name', __( 'Issuer name on receipts', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'The legal name of your organization. Empty uses the company name of Company Data, else the site title.', 'arn-smart-site-utilities-for-elementor' ) );
		self::field( 'textarea', 'receipt_org_addr', __( 'Issuer address on receipts', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Empty uses the address of Company Data.', 'arn-smart-site-utilities-for-elementor' ) );
		self::field( 'textarea', 'receipt_tax_note', __( 'Tax note', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Printed below every receipt, for example your registration or tax number and the wording your tax office asks for. The plugin adds no tax wording of its own.', 'arn-smart-site-utilities-for-elementor' ) );
		self::field( 'textarea', 'receipt_signer', __( 'Signed by', 'arn-smart-site-utilities-for-elementor' ), $s, __( 'Name and role of the person who signs the receipts, printed under a signature line. Empty leaves the signature out.', 'arn-smart-site-utilities-for-elementor' ) );
		ARNSMESU_Tool_UI::panel_close();
	}

	/**
	 * A field of the panel with its label and help text.
	 *
	 * @param string $type  text, number or textarea.
	 * @param string $field Setting.
	 * @param string $label Label.
	 * @param array  $s     Module settings.
	 * @param string $help  Help text.
	 * @return void
	 */
	private static function field( $type, $field, $label, array $s, $help ) {
		$id   = 'arnsmesu-don-' . str_replace( '_', '-', $field );
		$name = ARNSMESU_Tool_UI::name( ARNSMESU_Donations::TOOL, $field );
		?>
		<div class="arnsmesu-field">
			<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
			<?php if ( 'textarea' === $type ) : ?>
				<textarea rows="4" class="large-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo esc_textarea( (string) $s[ $field ] ); ?></textarea>
			<?php elseif ( 'number' === $type ) : ?>
				<input type="number" id="<?php echo esc_attr( $id ); ?>" min="0" max="3650" step="1" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) (int) $s[ $field ] ); ?>" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>">
			<?php else : ?>
				<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $s[ $field ] ); ?>" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>">
			<?php endif; ?>
			<p class="description" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo esc_html( $help ); ?></p>
		</div>
		<?php
	}

	/* The Donations screen ------------------------------------------------------------------- */

	/**
	 * Tabs of the screen: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'donations' => __( 'Donations', 'arn-smart-site-utilities-for-elementor' ),
			'record'    => __( 'Record a donation', 'arn-smart-site-utilities-for-elementor' ),
			'campaigns' => __( 'Campaign', 'arn-smart-site-utilities-for-elementor' ),
			'import'    => __( 'Import', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The Donations screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! ARNSMESU_Donations::can_manage() ) {
			return;
		}
		ARNSMESU_Donations_Schema::admin_upgrade();
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'donations'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'donations';
		?>
		<div class="wrap arnsmesu-admin arnsmesu-admin--shell arnsmesu-don-admin">
			<header class="arnsmesu-product-header">
				<div class="arnsmesu-product-header__brand">
					<img src="<?php echo esc_url( ARNSMESU_URL . 'assets/images/vendix-logo-white.png' ); ?>" alt="<?php esc_attr_e( 'Site Utilities by ARN Smart', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<div>
						<h1><?php esc_html_e( 'Donations', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
						<p><?php esc_html_e( 'Donations, receipts and the totals of your campaign.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php self::render_notices(); ?>
			<nav class="arnsmesu-don-tabs" aria-label="<?php esc_attr_e( 'Donation sections', 'arn-smart-site-utilities-for-elementor' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( array( 'tab' => $key ) ) ); ?>" class="arnsmesu-don-tabs__item"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="arnsmesu-settings-form arnsmesu-don-body">
				<?php
				if ( ! ARNSMESU_Donations_Schema::ready() ) {
					echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>' . esc_html__( 'The donation tables could not be created. Check that the database user may create tables, then open this screen again.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
				} elseif ( 'record' === $tab ) {
					ARNSMESU_Donations_Manual::render();
				} elseif ( 'campaigns' === $tab ) {
					self::render_campaigns();
				} elseif ( 'import' === $tab ) {
					ARNSMESU_Events_Import_File::render( 'donations', array( __CLASS__, 'form_fields' ), self::url( array( 'tab' => 'import' ) ), __( 'Brings donations, donors and campaigns from a CSV file (a bank statement or another service).', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_URL . 'includes/donations/donations-template.csv', ARNSMESU_Donations_Import::personal_fields() );
				} else {
					self::render_list();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * The filters of the list from the address.
	 *
	 * @return array campaign, status, search, paged.
	 */
	private static function list_filter() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters of the list.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$filter = array(
			'campaign' => isset( $_GET['campaign'] ) ? absint( wp_unslash( $_GET['campaign'] ) ) : 0,
			'status'   => in_array( $status, ARNSMESU_Donations_Ledger::STATUSES, true ) ? $status : '',
			'search'   => isset( $_GET['s'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['s'] ) ), 0, 190 ) : '',
			'paged'    => isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $filter;
	}

	/**
	 * The donations of a filter, newest first, and their number.
	 *
	 * @param array $filter list_filter().
	 * @return array rows, total.
	 */
	private static function list_rows( array $filter ) {
		global $wpdb;
		$donations = ARNSMESU_Donations_Schema::table( 'donations' );
		$donors    = ARNSMESU_Donations_Schema::table( 'donors' );
		$where     = array( '1=1' );
		$values    = array();
		if ( $filter['campaign'] > 0 ) {
			$where[]  = 'd.campaign_id = %d';
			$values[] = $filter['campaign'];
		}
		if ( '' !== $filter['status'] ) {
			$where[]  = 'd.status = %s';
			$values[] = $filter['status'];
		}
		if ( '' !== $filter['search'] ) {
			$where[]  = '( d.receipt_no = %s OR p.email = %s )';
			$values[] = $filter['search'];
			$values[] = strtolower( $filter['search'] );
		}
		$sql   = ' FROM %i AS d LEFT JOIN %i AS p ON p.id = d.donor_id WHERE ' . implode( ' AND ', $where );
		$args  = array_merge( array( $donations, $donors ), $values );
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above.
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT d.*, p.email AS donor_email' . $sql . ' ORDER BY d.id DESC LIMIT %d OFFSET %d', array_merge( $args, array( self::PER_PAGE, ( $filter['paged'] - 1 ) * self::PER_PAGE ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above.
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * The campaigns for a select: original ID => title.
	 *
	 * @return array<int,string>
	 */
	public static function campaign_options() {
		$options = array();
		$posts   = get_posts(
			array(
				'post_type'        => ARNSMESU_Donations_Post_Types::POST_TYPE,
				'post_status'      => array( 'publish', 'draft', 'private', 'future', 'pending' ),
				'numberposts'      => 200,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'suppress_filters' => false,
			)
		);
		foreach ( $posts as $post ) {
			$original = ARNSMESU_Donations_Post_Types::original_id( (int) $post->ID );
			if ( ! isset( $options[ $original ] ) ) {
				$options[ $original ] = wp_strip_all_tags( get_the_title( $original ) );
			}
		}
		return $options;
	}

	/**
	 * The Donations tab: filters, the list and its actions.
	 *
	 * @return void
	 */
	private static function render_list() {
		$filter    = self::list_filter();
		$found     = self::list_rows( $filter );
		$campaigns = self::campaign_options();
		$back      = self::url( array_filter( array_merge( array( 'tab' => 'donations' ), $filter ) ) );
		?>
		<div class="arnsmesu-panel arnsmesu-don-card arnsmesu-don-filters">
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<input type="hidden" name="tab" value="donations">
				<label><span><?php esc_html_e( 'Campaign', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="campaign">
						<option value="0"><?php esc_html_e( 'All campaigns', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( $campaigns as $id => $title ) : ?>
							<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $filter['campaign'], $id ); ?>><?php echo esc_html( $title ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label><span><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="status">
						<option value=""><?php esc_html_e( 'All statuses', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( ARNSMESU_Donations_Ledger::STATUSES as $status ) : ?>
							<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $filter['status'], $status ); ?>><?php echo esc_html( ARNSMESU_Donations_Ledger::status_label( $status ) ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label><span><?php esc_html_e( 'Receipt number or e-mail', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="search" name="s" value="<?php echo esc_attr( $filter['search'] ); ?>"></label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</form>
		</div>
		<div class="arnsmesu-panel arnsmesu-don-card">
			<?php if ( ! $found['rows'] ) : ?>
				<p><?php esc_html_e( 'No donations found.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<div class="arnsmesu-don-table-wrap">
					<table class="widefat striped arnsmesu-don-list">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Receipt', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Date', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Donor', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Campaign', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Amount', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $found['rows'] as $row ) : ?>
								<?php self::render_row( $row, $back ); ?>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php self::render_pages( $found['total'], $filter ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One row of the list.
	 *
	 * @param array  $row  Donation (with donor_email).
	 * @param string $back Address after a change.
	 * @return void
	 */
	private static function render_row( array $row, $back ) {
		$name = ARNSMESU_Donations_Donors::full_name( $row );
		$date = '' !== (string) $row['paid_utc'] ? ARNSMESU_Donations_Receipts::date( (string) $row['paid_utc'] ) : ARNSMESU_Donations_Receipts::date( (string) $row['created_gmt'] );
		?>
		<tr>
			<td><?php echo esc_html( '' !== (string) $row['receipt_no'] ? (string) $row['receipt_no'] : '—' ); ?></td>
			<td><?php echo esc_html( $date ); ?></td>
			<td>
				<?php echo esc_html( '' !== $name ? $name : __( '(erased)', 'arn-smart-site-utilities-for-elementor' ) ); ?>
				<?php if ( ! empty( $row['donor_email'] ) ) : ?>
					<br><span class="description"><?php echo esc_html( (string) $row['donor_email'] ); ?></span>
				<?php endif; ?>
				<?php if ( (int) $row['anonymous'] ) : ?>
					<br><span class="arnsmesu-don-badge"><?php esc_html_e( 'Anonymous in public', 'arn-smart-site-utilities-for-elementor' ); ?></span>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( ARNSMESU_Donations_Post_Types::title( (int) $row['campaign_id'] ) ); ?></td>
			<td>
				<?php echo esc_html( ARNSMESU_Donations::money( (float) $row['amount'], (string) $row['currency'] ) ); ?>
				<br><span class="description"><?php echo esc_html( ARNSMESU_Donations_Ledger::method_label( (string) $row['method'] ) ); ?></span>
			</td>
			<td><?php echo esc_html( ARNSMESU_Donations_Ledger::status_label( (string) $row['status'] ) ); ?></td>
			<td class="arnsmesu-don-actions">
				<?php if ( in_array( $row['status'], array( 'paid', 'refunded' ), true ) && ! empty( $row['donor_email'] ) ) : ?>
					<?php self::action_button( 'resend', (int) $row['id'], __( 'Send receipt again', 'arn-smart-site-utilities-for-elementor' ), $back ); ?>
				<?php endif; ?>
				<?php if ( 'manual' === $row['type'] && 'paid' === $row['status'] ) : ?>
					<a class="button button-small" href="<?php echo esc_url( self::url( array( 'tab' => 'record', 'edit' => (int) $row['id'] ) ) ); ?>"><?php esc_html_e( 'Correct', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<?php endif; ?>
				<?php if ( (int) $row['wc_order_id'] > 0 && function_exists( 'wc_get_order' ) ) : ?>
					<?php $arnsmesu_don_order = wc_get_order( (int) $row['wc_order_id'] ); ?>
					<?php if ( $arnsmesu_don_order ) : ?>
						<a class="button button-small" href="<?php echo esc_url( $arnsmesu_don_order->get_edit_order_url() ); ?>"><?php esc_html_e( 'Order (refunds)', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Previous and next page links of the list.
	 *
	 * @param int   $total  Donations found.
	 * @param array $filter list_filter().
	 * @return void
	 */
	private static function render_pages( $total, array $filter ) {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages <= 1 ) {
			return;
		}
		$args = array_filter( array_merge( array( 'tab' => 'donations' ), $filter ) );
		echo '<nav class="arnsmesu-don-pages" aria-label="' . esc_attr__( 'Pages of the list', 'arn-smart-site-utilities-for-elementor' ) . '">';
		if ( $filter['paged'] > 1 ) {
			echo '<a class="button" href="' . esc_url( self::url( array_merge( $args, array( 'paged' => $filter['paged'] - 1 ) ) ) ) . '">' . esc_html__( 'Previous', 'arn-smart-site-utilities-for-elementor' ) . '</a> ';
		}
		/* translators: 1: current page, 2: number of pages. */
		echo '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'arn-smart-site-utilities-for-elementor' ), $filter['paged'], $pages ) ) . '</span>';
		if ( $filter['paged'] < $pages ) {
			echo ' <a class="button" href="' . esc_url( self::url( array_merge( $args, array( 'paged' => $filter['paged'] + 1 ) ) ) ) . '">' . esc_html__( 'Next', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * A small form with one button that posts an action of a donation (or a campaign).
	 *
	 * @param string $do    Action.
	 * @param int    $id    Donation (campaign for recalculate).
	 * @param string $label Button text.
	 * @param string $back  Address after the change.
	 * @return void
	 */
	private static function action_button( $do, $id, $label, $back ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		self::form_fields( $do, $back );
		echo '<input type="hidden" name="donation" value="' . esc_attr( (string) (int) $id ) . '">';
		echo '<button type="submit" class="button button-small">' . esc_html( $label ) . '</button>';
		echo '</form>';
	}

	/**
	 * The Campaign tab: each campaign's totals, and "Recalculate".
	 *
	 * @return void
	 */
	private static function render_campaigns() {
		$back = self::url( array( 'tab' => 'campaigns' ) );
		?>
		<div class="arnsmesu-panel arnsmesu-don-card">
			<p><?php esc_html_e( 'The totals come only from paid donations: online and recorded by hand. Recalculate counts a campaign again from its donations.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Campaign', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Raised', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Goal', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Donations', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Donors', 'arn-smart-site-utilities-for-elementor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'arn-smart-site-utilities-for-elementor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( self::campaign_options() as $id => $title ) : ?>
						<?php
						$arnsmesu_don_totals   = ARNSMESU_Donations_Totals::get( $id );
						$arnsmesu_don_campaign = ARNSMESU_Donations_Post_Types::campaign( $id );
						$arnsmesu_don_percent  = ARNSMESU_Donations_Totals::percent( $arnsmesu_don_totals['raised'], $arnsmesu_don_campaign['goal'] );
						?>
						<tr>
							<td><a href="<?php echo esc_url( (string) get_edit_post_link( $id ) ); ?>"><?php echo esc_html( $title ); ?></a></td>
							<td><?php echo esc_html( ARNSMESU_Donations::money( $arnsmesu_don_totals['raised'] ) ); ?><?php echo null !== $arnsmesu_don_percent ? ' (' . esc_html( $arnsmesu_don_percent ) . '%)' : ''; ?></td>
							<td><?php echo esc_html( $arnsmesu_don_campaign['goal'] > 0 ? ARNSMESU_Donations::money( $arnsmesu_don_campaign['goal'] ) : '—' ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $arnsmesu_don_totals['donations'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $arnsmesu_don_totals['donors'] ) ); ?></td>
							<td class="arnsmesu-don-actions"><?php self::action_button( 'recalculate', $id, __( 'Recalculate', 'arn-smart-site-utilities-for-elementor' ), $back ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * admin-post: every change of the screen (nonce per action, capability).
	 *
	 * @return void
	 */
	public static function handle() {
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The nonce of this action is checked on the next line.
		if ( ! ARNSMESU_Donations::can_manage() || ! check_admin_referer( self::ACTION . '_' . $do ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		ARNSMESU_Donations_Schema::admin_upgrade();
		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : self::url();
		if ( in_array( $do, array( 'record', 'correct', 'cancel' ), true ) ) {
			$result = ARNSMESU_Donations_Manual::handle( $do, wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is cleaned by the handler.
		} elseif ( in_array( $do, ARNSMESU_Donations_Import::ACTIONS, true ) ) {
			// The import checks manage_options itself.
			$result = ARNSMESU_Donations_Import::handle( $do, wp_unslash( $_POST ), $_FILES ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Each field is cleaned by the handler; the file is checked by ARNSMESU_Protected_Files.
		} else {
			$result = self::handle_list( $do, isset( $_POST['donation'] ) ? absint( wp_unslash( $_POST['donation'] ) ) : 0 );
		}
		self::notice( is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : (string) $result );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * The actions of the list and the campaigns.
	 *
	 * @param string $do Action: resend, recalculate.
	 * @param int    $id Donation (campaign for recalculate).
	 * @return string|WP_Error Message.
	 */
	private static function handle_list( $do, $id ) {
		if ( 'recalculate' === $do ) {
			return ARNSMESU_Donations_Totals::rebuild( $id )
				? __( 'The campaign was counted again from its donations.', 'arn-smart-site-utilities-for-elementor' )
				: new WP_Error( 'donations_rebuild', __( 'The campaign could not be counted again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( 'resend' === $do ) {
			return ARNSMESU_Donations_Receipts::send( $id, true )
				? __( 'The receipt was sent again with a new link; the previous link no longer works.', 'arn-smart-site-utilities-for-elementor' )
				: new WP_Error( 'donations_resend', __( 'The receipt could not be sent.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		return new WP_Error( 'donations_action', __( 'Unknown action.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * The fields of an action form: the action, its nonce and the address to come back to.
	 *
	 * @param string $do   Action.
	 * @param string $back Address after the change.
	 * @return void
	 */
	public static function form_fields( $do, $back ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		echo '<input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
		wp_nonce_field( self::ACTION . '_' . $do );
	}

	/**
	 * The screen's notices: the module switched off and the result of the last change.
	 *
	 * @return void
	 */
	private static function render_notices() {
		if ( ! ARNSMESU_Donations::enabled( ARNSMESU_Admin::get_settings() ) ) {
			echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>';
			printf(
				/* translators: %s: link to Smart Features. */
				esc_html__( 'Donations are switched off: visitors cannot donate online. Switch them on in %s.', 'arn-smart-site-utilities-for-elementor' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=arn-smart-site-utilities-for-elementor-smart-features' ) ) . '">' . esc_html__( 'Smart Features → Donations', 'arn-smart-site-utilities-for-elementor' ) . '</a>'
			);
			echo '</p></div>';
		}
		$key    = self::notice_key();
		$notice = get_transient( $key );
		if ( is_array( $notice ) && isset( $notice['type'], $notice['text'] ) && '' !== $notice['text'] ) {
			delete_transient( $key );
			$error = 'error' === $notice['type'];
			echo '<div class="' . esc_attr( $error ? 'arnsmesu-notice arnsmesu-notice--warning' : 'arnsmesu-notice' ) . '" role="' . ( $error ? 'alert' : 'status' ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>';
		}
	}

	/**
	 * Keeps the result of a change for the next view of the screen.
	 *
	 * @param string $type success or error.
	 * @param string $text Message.
	 * @return void
	 */
	private static function notice( $type, $text ) {
		set_transient(
			self::notice_key(),
			array(
				'type' => $type,
				'text' => $text,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Transient of the current user's notice.
	 *
	 * @return string
	 */
	private static function notice_key() {
		return 'arnsmesu_don_notice_' . get_current_user_id();
	}
}
