<?php
/**
 * Memberships: the module's tab in ARN Utilities → Smart Features (its settings,
 * arnsmesu_settings['memberships']) and the Memberships screen (ARN Utilities → Memberships).
 *
 * The screen has the plugin's product header and its notices, the plan (with the link to edit it),
 * then the section tabs and the tab's cards: Members (the list with its filters; ending a
 * membership) and Add a member (an account, the plan and an optional end). Every change is a POST
 * to admin-post.php with its own nonce and the capability arnvx_manage_members (administrators
 * have it, ARNSMESU_Memberships::grant_cap()); the result comes back as a notice. The screen works
 * while the module is off, so a site that closed its sign-up still sees and manages its members.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Memberships_Admin {

	/** Admin page slug (menu() adds it under ARN Utilities). */
	const PAGE = 'arn-smart-site-utilities-for-elementor-memberships';

	/** admin-post action of every change on the screen. */
	const ACTION = 'arnsmesu_ms_admin';

	/** Rows per page of the list. */
	const PER_PAGE = 50;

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
	 * The Memberships page under ARN Utilities.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( 'arn-smart-site-utilities-for-elementor', __( 'Memberships', 'arn-smart-site-utilities-for-elementor' ), __( 'Memberships', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Memberships::CAP, self::PAGE, array( __CLASS__, 'render_page' ) );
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
	 * The plugin's admin styles and the screen's own on the screen.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'arnsmesu-admin', ARNSMESU_URL . 'assets/css/admin.css', array(), ARNSMESU_VERSION );
		wp_enqueue_style( 'arnsmesu-memberships-admin', ARNSMESU_URL . 'assets/css/memberships-admin.css', array( 'arnsmesu-admin' ), ARNSMESU_VERSION );
	}

	/* Settings panel (Smart Features → Memberships) --------------------------------------------- */

	/**
	 * The name of the module's tab under Smart Features (smart-features-memberships) and the title
	 * of its panel.
	 *
	 * @return string
	 */
	public static function tab_label() {
		return __( 'Memberships', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Cleans the submitted settings (the settings sanitizer calls it). The panel's form
	 * (fields_present) sets every value; a write without the panel's fields (the setup wizard's
	 * feature) sets only the switch it carries ("enabled"); without any (null, or another screen's
	 * save) the saved values stay.
	 *
	 * @param array|null $input    The posted arnsmesu_settings['memberships'], null when the save did not carry it.
	 * @param array      $previous The stored arnsmesu_settings['memberships'].
	 * @return array
	 */
	public static function sanitize( $input, $previous ) {
		$defaults = ARNSMESU_Memberships::default_settings();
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
		$page                    = isset( $input['join_page'] ) && is_scalar( $input['join_page'] ) ? absint( $input['join_page'] ) : 0;
		$clean                   = $old;
		$clean['enabled']        = ARNSMESU_Tool_UI::flag( $input, 'enabled' ) ? true : false;
		$clean['join_page']      = $page > 0 && 'page' === get_post_type( $page ) ? $page : 0;
		$clean['retention_days'] = self::bounded( $input, 'retention_days', 0, 0, 3650 );
		return $clean;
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
	 * The panel in Smart Features (tab "Memberships").
	 *
	 * @param array $settings Plugin settings.
	 * @return void
	 */
	public static function render_panel( array $settings ) {
		$s    = ARNSMESU_Memberships::settings( $settings );
		$tool = ARNSMESU_Memberships::TOOL;
		ARNSMESU_Tool_UI::panel_open( 'smart-features-' . $tool, self::tab_label(), __( 'Member sign-up with WordPress accounts, one plan paid once for a set time (or free), and pages only members read. Paid plans need WooCommerce.', 'arn-smart-site-utilities-for-elementor' ) );
		echo '<input type="hidden" name="' . esc_attr( ARNSMESU_Tool_UI::name( $tool, 'fields_present' ) ) . '" value="1">';
		ARNSMESU_Tool_UI::toggle( $tool, 'enabled', __( 'Enable memberships', 'arn-smart-site-utilities-for-elementor' ), $s );
		?>
		<div class="arnsmesu-field">
			<label for="arnsmesu-ms-join-page"><strong><?php esc_html_e( 'Sign-up page', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
			<?php
			wp_dropdown_pages(
				array(
					'name'              => esc_attr( ARNSMESU_Tool_UI::name( $tool, 'join_page' ) ),
					'id'                => 'arnsmesu-ms-join-page',
					'selected'          => (int) $s['join_page'],
					'show_option_none'  => esc_html__( '— None —', 'arn-smart-site-utilities-for-elementor' ),
					'option_none_value' => '0',
				)
			);
			?>
			<p class="description"><?php esc_html_e( 'The page with the ARN Member Sign-up widget or the [arnsmesu_member_signup] shortcode. Members-only pages link to it.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<div class="arnsmesu-field">
			<label for="arnsmesu-ms-retention-days"><strong><?php esc_html_e( 'Erase ended memberships after this many days', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
			<input type="number" id="arnsmesu-ms-retention-days" min="0" max="3650" step="1" name="<?php echo esc_attr( ARNSMESU_Tool_UI::name( $tool, 'retention_days' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['retention_days'] ); ?>" aria-describedby="arnsmesu-ms-retention-days-help">
			<p class="description" id="arnsmesu-ms-retention-days-help"><?php esc_html_e( '0 keeps them. An erased membership loses its account and stays only as an anonymous count of the plan; the account itself stays.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
		</div>
		<?php
		echo '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Members and plan', 'arn-smart-site-utilities-for-elementor' ) . '</a></p>';
		ARNSMESU_Tool_UI::panel_close();
	}

	/* The Memberships screen -------------------------------------------------------------------- */

	/**
	 * Tabs of the screen: key => label.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'members' => __( 'Members', 'arn-smart-site-utilities-for-elementor' ),
			'add'     => __( 'Add a member', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * The Memberships screen.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! ARNSMESU_Memberships::can_manage() ) {
			return;
		}
		ARNSMESU_Memberships_Schema::admin_upgrade();
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'members'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'members';
		?>
		<div class="wrap arnsmesu-admin arnsmesu-admin--shell arnsmesu-ms-admin">
			<header class="arnsmesu-product-header">
				<div class="arnsmesu-product-header__brand">
					<img src="<?php echo esc_url( ARNSMESU_URL . 'assets/images/vendix-logo-white.png' ); ?>" alt="<?php esc_attr_e( 'Site Utilities by ARN Smart', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<div>
						<h1><?php esc_html_e( 'Memberships', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
						<p><?php esc_html_e( 'Your members and your membership plan.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
					</div>
				</div>
			</header>
			<hr class="wp-header-end">
			<?php self::render_notices(); ?>
			<div class="arnsmesu-settings-form arnsmesu-ms-body">
				<?php self::render_plan(); ?>
				<nav class="arnsmesu-ms-tabs" aria-label="<?php esc_attr_e( 'Membership sections', 'arn-smart-site-utilities-for-elementor' ); ?>">
					<?php foreach ( $tabs as $key => $label ) : ?>
						<a href="<?php echo esc_url( self::url( array( 'tab' => $key ) ) ); ?>" class="arnsmesu-ms-tabs__item"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
				<?php
				if ( ! ARNSMESU_Memberships_Schema::ready() ) {
					echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>' . esc_html__( 'The membership tables could not be created. Check that the database user may create tables, then open this screen again.', 'arn-smart-site-utilities-for-elementor' ) . '</p></div>';
				} elseif ( 'add' === $tab ) {
					self::render_add();
				} else {
					self::render_list();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * The plan card: the plan this plugin sells, with the link to edit it (or to make it).
	 *
	 * @return void
	 */
	private static function render_plan() {
		$plan = ARNSMESU_Memberships_Plans::the_plan();
		?>
		<div class="arnsmesu-panel arnsmesu-ms-card">
			<h2><?php esc_html_e( 'Plan', 'arn-smart-site-utilities-for-elementor' ); ?></h2>
			<?php if ( $plan ) : ?>
				<p><strong><?php echo esc_html( $plan['title'] ); ?></strong> — <?php echo esc_html( ARNSMESU_Memberships_Plans::price_label( $plan ) ); ?><?php echo $plan['open'] ? '' : ' — ' . esc_html__( 'takes no new members', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'There is no published plan yet: visitors cannot join.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php endif; ?>
			<?php if ( ! post_type_exists( ARNSMESU_Memberships_Plans::POST_TYPE ) ) : ?>
				<p class="description"><?php esc_html_e( 'Switch memberships on in Smart Features to edit the plan.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php elseif ( $plan ) : ?>
				<p><a class="button" href="<?php echo esc_url( (string) get_edit_post_link( (int) $plan['id'] ) ); ?>"><?php esc_html_e( 'Edit the plan', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
			<?php else : ?>
				<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . ARNSMESU_Memberships_Plans::POST_TYPE ) ); ?>"><?php esc_html_e( 'Create the plan', 'arn-smart-site-utilities-for-elementor' ); ?></a>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . ARNSMESU_Memberships_Plans::POST_TYPE ) ); ?>"><?php esc_html_e( 'All plans', 'arn-smart-site-utilities-for-elementor' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The filters of the list from the address.
	 *
	 * @return array status, search, paged.
	 */
	private static function list_filter() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters of the list.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$filter = array(
			'status' => in_array( $status, ARNSMESU_Memberships_Members::STATUSES, true ) ? $status : '',
			'search' => isset( $_GET['s'] ) ? substr( sanitize_text_field( wp_unslash( $_GET['s'] ) ), 0, 100 ) : '',
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $filter;
	}

	/**
	 * The rows of a filter, newest first, with their accounts, and their number.
	 *
	 * @param array $filter list_filter().
	 * @return array rows, total.
	 */
	private static function list_rows( array $filter ) {
		global $wpdb;
		$where  = array( '1=1' );
		$values = array();
		if ( '' !== $filter['status'] ) {
			$where[]  = 'm.status = %s';
			$values[] = $filter['status'];
		}
		if ( '' !== $filter['search'] ) {
			$where[]  = '( m.member_no = %s OR u.user_login = %s OR u.user_email = %s )';
			$values[] = $filter['search'];
			$values[] = $filter['search'];
			$values[] = $filter['search'];
		}
		$sql   = ' FROM %i AS m LEFT JOIN %i AS u ON u.ID = m.user_id WHERE ' . implode( ' AND ', $where );
		$args  = array_merge( array( ARNSMESU_Memberships_Schema::table( 'members' ), $wpdb->users ), $values );
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above.
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT m.*, u.display_name AS account_name, u.user_email AS account_email' . $sql . ' ORDER BY m.id DESC LIMIT %d OFFSET %d', array_merge( $args, array( self::PER_PAGE, ( $filter['paged'] - 1 ) * self::PER_PAGE ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Placeholders built above.
		return array(
			'rows'  => (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * The Members tab: filters, the list and its actions.
	 *
	 * @return void
	 */
	private static function render_list() {
		$filter = self::list_filter();
		$found  = self::list_rows( $filter );
		$back   = self::url( array_filter( array_merge( array( 'tab' => 'members' ), $filter ) ) );
		?>
		<div class="arnsmesu-panel arnsmesu-ms-card arnsmesu-ms-filters">
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<input type="hidden" name="tab" value="members">
				<label><span><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<select name="status">
						<option value=""><?php esc_html_e( 'All statuses', 'arn-smart-site-utilities-for-elementor' ); ?></option>
						<?php foreach ( ARNSMESU_Memberships_Members::STATUSES as $status ) : ?>
							<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $filter['status'], $status ); ?>><?php echo esc_html( ARNSMESU_Memberships_Members::status_label( $status ) ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label><span><?php esc_html_e( 'Member number, username or e-mail', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					<input type="search" name="s" value="<?php echo esc_attr( $filter['search'] ); ?>"></label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'arn-smart-site-utilities-for-elementor' ); ?></button>
			</form>
		</div>
		<div class="arnsmesu-panel arnsmesu-ms-card">
			<?php if ( ! $found['rows'] ) : ?>
				<p><?php esc_html_e( 'No members found.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<div class="arnsmesu-ms-table-wrap">
					<table class="widefat striped arnsmesu-ms-list">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Member number', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Member', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Plan', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Started', 'arn-smart-site-utilities-for-elementor' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Ends', 'arn-smart-site-utilities-for-elementor' ); ?></th>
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
	 * @param array  $row  Member row (with account_name and account_email).
	 * @param string $back Address after a change.
	 * @return void
	 */
	private static function render_row( array $row, $back ) {
		$plan    = ARNSMESU_Memberships_Plans::read( (int) $row['plan_id'] );
		$status  = ARNSMESU_Memberships_Members::current_status(
			array(
				'status'      => (string) $row['status'],
				'expires_utc' => null === $row['expires_utc'] ? '' : (string) $row['expires_utc'],
			)
		);
		$account = (int) $row['user_id'] > 0 && '' !== (string) $row['account_name'] ? (string) $row['account_name'] : __( '(erased)', 'arn-smart-site-utilities-for-elementor' );
		?>
		<tr>
			<td><?php echo esc_html( '' !== (string) $row['member_no'] ? (string) $row['member_no'] : '—' ); ?></td>
			<td>
				<?php if ( (int) $row['user_id'] > 0 && '' !== (string) $row['account_name'] ) : ?>
					<a href="<?php echo esc_url( get_edit_user_link( (int) $row['user_id'] ) ); ?>"><?php echo esc_html( $account ); ?></a>
					<br><span class="description"><?php echo esc_html( (string) $row['account_email'] ); ?></span>
				<?php else : ?>
					<?php echo esc_html( $account ); ?>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( '' !== $plan['title'] ? $plan['title'] : '#' . (int) $row['plan_id'] ); ?></td>
			<td>
				<?php echo esc_html( ARNSMESU_Memberships_Members::status_label( $status ) ); ?>
				<br><span class="description"><?php echo esc_html( ARNSMESU_Memberships_Members::source_label( (string) $row['source'] ) ); ?></span>
			</td>
			<td><?php echo esc_html( ARNSMESU_Memberships::date( (string) $row['started_utc'] ) ); ?></td>
			<td><?php echo esc_html( null === $row['expires_utc'] ? ( 'active' === $status ? __( 'No end', 'arn-smart-site-utilities-for-elementor' ) : '' ) : ARNSMESU_Memberships::date( (string) $row['expires_utc'] ) ); ?></td>
			<td class="arnsmesu-ms-actions">
				<?php if ( in_array( $row['status'], ARNSMESU_Memberships_Members::LIVE, true ) && 'expired' !== $status ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php self::form_fields( 'end', $back ); ?>
						<input type="hidden" name="member" value="<?php echo esc_attr( (string) (int) $row['id'] ); ?>">
						<button type="submit" class="button button-small"><?php esc_html_e( 'End membership', 'arn-smart-site-utilities-for-elementor' ); ?></button>
					</form>
				<?php endif; ?>
				<?php if ( (int) $row['wc_order_id'] > 0 && function_exists( 'wc_get_order' ) ) : ?>
					<?php $arnsmesu_ms_order = wc_get_order( (int) $row['wc_order_id'] ); ?>
					<?php if ( $arnsmesu_ms_order ) : ?>
						<a class="button button-small" href="<?php echo esc_url( $arnsmesu_ms_order->get_edit_order_url() ); ?>"><?php esc_html_e( 'Order (refunds)', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Previous and next page links of the list.
	 *
	 * @param int   $total  Rows found.
	 * @param array $filter list_filter().
	 * @return void
	 */
	private static function render_pages( $total, array $filter ) {
		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages <= 1 ) {
			return;
		}
		$args = array_filter( array_merge( array( 'tab' => 'members' ), $filter ) );
		echo '<nav class="arnsmesu-ms-pages" aria-label="' . esc_attr__( 'Pages of the list', 'arn-smart-site-utilities-for-elementor' ) . '">';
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
	 * The published plans for the form: ID => title.
	 *
	 * @return array<int,string>
	 */
	private static function plan_options() {
		$options = array();
		// get_posts() runs without query filters by default, so plans of every language count.
		$ids = get_posts(
			array(
				'post_type'   => ARNSMESU_Memberships_Plans::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => 50,
				'orderby'     => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'fields'      => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$original = ARNSMESU_Memberships_Plans::original_id( (int) $id );
			if ( ! isset( $options[ $original ] ) ) {
				$options[ $original ] = ARNSMESU_Memberships_Plans::read( $original )['title'];
			}
		}
		return $options;
	}

	/**
	 * The Add a member tab: an account, the plan and an optional end.
	 *
	 * @return void
	 */
	private static function render_add() {
		$plans = self::plan_options();
		?>
		<div class="arnsmesu-panel arnsmesu-ms-card">
			<?php if ( ! $plans ) : ?>
				<p><?php esc_html_e( 'Publish a plan first: a member always has a plan.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="arnsmesu-ms-add">
					<?php self::form_fields( 'add', self::url( array( 'tab' => 'members' ) ) ); ?>
					<p class="arnsmesu-field">
						<label for="arnsmesu-ms-add-user"><strong><?php esc_html_e( 'Username or e-mail address of the account', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
						<input type="text" class="regular-text" id="arnsmesu-ms-add-user" name="user" required>
					</p>
					<p class="arnsmesu-field">
						<label for="arnsmesu-ms-add-plan"><strong><?php esc_html_e( 'Plan', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
						<select id="arnsmesu-ms-add-plan" name="plan">
							<?php foreach ( $plans as $id => $title ) : ?>
								<option value="<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( $title ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="arnsmesu-field">
						<label for="arnsmesu-ms-add-expires"><strong><?php esc_html_e( 'Ends on (optional)', 'arn-smart-site-utilities-for-elementor' ); ?></strong></label>
						<input type="date" id="arnsmesu-ms-add-expires" name="expires" aria-describedby="arnsmesu-ms-add-expires-help">
						<span class="description" id="arnsmesu-ms-add-expires-help"><?php esc_html_e( 'Empty uses the plan\'s length (added to a running membership). The membership ends at the end of that day.', 'arn-smart-site-utilities-for-elementor' ); ?></span>
					</p>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Add member', 'arn-smart-site-utilities-for-elementor' ); ?></button></p>
				</form>
			<?php endif; ?>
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
		if ( ! ARNSMESU_Memberships::can_manage() || ! check_admin_referer( self::ACTION . '_' . $do ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ), 403 );
		}
		ARNSMESU_Memberships_Schema::admin_upgrade();
		$back = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : self::url();
		if ( 'add' === $do ) {
			$result = self::add_member(
				isset( $_POST['user'] ) ? sanitize_text_field( wp_unslash( $_POST['user'] ) ) : '',
				isset( $_POST['plan'] ) ? absint( wp_unslash( $_POST['plan'] ) ) : 0,
				isset( $_POST['expires'] ) ? sanitize_text_field( wp_unslash( $_POST['expires'] ) ) : ''
			);
		} elseif ( 'end' === $do ) {
			$result = self::end_member( isset( $_POST['member'] ) ? absint( wp_unslash( $_POST['member'] ) ) : 0 );
		} else {
			$result = new WP_Error( 'arnsmesu_ms_action', __( 'Unknown action.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		self::notice( is_wp_error( $result ) ? 'error' : 'success', is_wp_error( $result ) ? $result->get_error_message() : (string) $result );
		wp_safe_redirect( wp_validate_redirect( $back, self::url() ) );
		exit;
	}

	/**
	 * Adds an account to a plan by hand (source "admin"): it starts now, or is extended by the
	 * plan's length, or runs until the given day.
	 *
	 * @param string $who     Username or e-mail address.
	 * @param int    $plan_id Plan.
	 * @param string $expires Last day "Y-m-d" in the site's time zone ('' for the plan's length).
	 * @return string|WP_Error Message.
	 */
	public static function add_member( $who, $plan_id, $expires ) {
		$who  = trim( (string) $who );
		$user = is_email( $who ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who );
		if ( ! $user ) {
			return new WP_Error( 'arnsmesu_ms_user', __( 'No account has this username or e-mail address.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$plan_id = ARNSMESU_Memberships_Plans::original_id( $plan_id );
		$plan    = ARNSMESU_Memberships_Plans::get( $plan_id );
		if ( ! $plan ) {
			return new WP_Error( 'arnsmesu_ms_plan', __( 'Choose a published plan.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$args = array( 'source' => 'admin' );
		if ( '' !== trim( (string) $expires ) ) {
			$day = DateTimeImmutable::createFromFormat( '!Y-m-d', trim( (string) $expires ), wp_timezone() );
			if ( ! $day || $day->format( 'Y-m-d' ) !== trim( (string) $expires ) ) {
				return new WP_Error( 'arnsmesu_ms_date', __( 'The end date is not a date.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$end = $day->setTime( 23, 59, 59 )->setTimezone( new DateTimeZone( 'UTC' ) );
			if ( $end->getTimestamp() <= time() ) {
				return new WP_Error( 'arnsmesu_ms_date_past', __( 'The end date has passed.', 'arn-smart-site-utilities-for-elementor' ) );
			}
			$args['expires'] = $end->format( 'Y-m-d H:i:s' );
		}
		$row = ARNSMESU_Memberships_Members::row_for( (int) $user->ID, (int) $plan['id'], 'admin' );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! ARNSMESU_Memberships_Members::start_once( (int) $row['id'], $plan, $args ) ) {
			return new WP_Error( 'arnsmesu_ms_add', __( 'The membership could not be saved. Please try again.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		$fresh = ARNSMESU_Memberships_Members::get( (int) $row['id'], true );
		return $fresh && '' !== $fresh['expires_utc']
			/* translators: %s: end date of the membership. */
			? sprintf( __( 'The member was added until %s.', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Memberships::date( $fresh['expires_utc'] ) )
			: __( 'The member was added without an end.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * Ends a membership by hand (cancelled).
	 *
	 * @param int $member_id Member row.
	 * @return string|WP_Error Message.
	 */
	public static function end_member( $member_id ) {
		return ARNSMESU_Memberships_Members::end( $member_id, 'cancelled' )
			? __( 'The membership was ended.', 'arn-smart-site-utilities-for-elementor' )
			: new WP_Error( 'arnsmesu_ms_end', __( 'The membership had ended already.', 'arn-smart-site-utilities-for-elementor' ) );
	}

	/**
	 * The fields of an action form: the action, its nonce and the address to come back to.
	 *
	 * @param string $do   Action.
	 * @param string $back Address after the change.
	 * @return void
	 */
	private static function form_fields( $do, $back ) {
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
		if ( ! ARNSMESU_Memberships::is_on() ) {
			echo '<div class="arnsmesu-notice arnsmesu-notice--warning"><p>';
			printf(
				/* translators: %s: link to Smart Features. */
				esc_html__( 'Memberships are switched off: visitors cannot join. Members-only pages stay closed. Switch memberships on in %s.', 'arn-smart-site-utilities-for-elementor' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=arn-smart-site-utilities-for-elementor-smart-features' ) ) . '">' . esc_html__( 'Smart Features → Memberships', 'arn-smart-site-utilities-for-elementor' ) . '</a>'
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
		return 'arnsmesu_ms_notice_' . get_current_user_id();
	}
}
