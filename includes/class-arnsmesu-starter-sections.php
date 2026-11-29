<?php
/**
 * Starter Sections: ready-made Elementor sections a site can start from
 * (ARN Utilities → Starter Sections, VDX-F-092, item 10-27).
 *
 *   catalog   a starter set with one section for each common part of a page
 *             (hero, services, about, team, process, questions, call to action,
 *             contact) and the sections of the Software & App site type. They
 *             are the sections the setup wizard builds its sample pages from
 *             (ARNSMESU_Setup_Wizard_Pages, ARNSMESU_Setup_Wizard_Software):
 *             Elementor containers with the widgets of this plugin, sample texts
 *             in the language of the site and images only from this plugin. No
 *             section holds customer quotes, ratings or made-up figures.
 *   screen    one group at a time, chosen with the links above its table; the
 *             group of the site type the setup kept comes first.
 *   add       "Add to My Templates" saves a section to Elementor's My Templates
 *             through Elementor's local template source, which writes the
 *             template type, edit mode, version and data. A section that is
 *             already there is shown instead of being added again; the editor
 *             inserts it from the template library.
 *
 * The form posts to admin-post.php with the nonce and the capability of the
 * screen. Nothing is loaded from outside the site. While ARN Smart Vendix draws
 * the widgets of this plugin (ARNSMESU_Pro_Handover, "widgets") the screen is
 * not added: Vendix has its own Section Library. Templates added before stay
 * in My Templates, and Vendix draws their widgets under the same names.
 *
 * Runs only in wp-admin.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Starter_Sections {

	const PAGE   = 'arn-smart-site-utilities-for-elementor-starter-sections';
	const ACTION = 'arnsmesu_starter_section';
	const NONCE  = 'arnsmesu_starter_section';
	const META   = '_arnsmesu_starter_section';

	/**
	 * Elementor's local template source publishes a template only for users
	 * with publish_posts and saves it as pending for everyone else, and the
	 * editor lists only published templates under My Templates. Sections are
	 * page content, so the editors who build the pages may add them.
	 */
	const CAP = 'publish_posts';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_add' ) );
	}

	public static function menu() {
		if ( ARNSMESU_Pro_Handover::handles( 'widgets' ) ) {
			return;
		}
		add_submenu_page( 'arn-smart-site-utilities-for-elementor', __( 'Starter Sections', 'arn-smart-site-utilities-for-elementor' ), __( 'Starter Sections', 'arn-smart-site-utilities-for-elementor' ), self::CAP, self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function url( array $args = array() ) {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	/* Catalog ---------------------------------------------------------------- */

	/**
	 * Groups in screen order: key => label, the site type and variant the group
	 * belongs to ('' for the starter set) and its sections: section key =>
	 * title, description and builder ("Class::method", called with the setup
	 * state of the group; it answers one Elementor container).
	 *
	 * @return array<string, array>
	 */
	public static function groups() {
		$groups  = array(
			'starter'  => array(
				'label'    => __( 'Starter set', 'arn-smart-site-utilities-for-elementor' ),
				'type'     => '',
				'variant'  => '',
				'sections' => array(
					'hero'     => array( __( 'Hero', 'arn-smart-site-utilities-for-elementor' ), __( 'Main heading, a short message and a button to the contact page.', 'arn-smart-site-utilities-for-elementor' ), __CLASS__ . '::hero' ),
					'services' => array( __( 'Services', 'arn-smart-site-utilities-for-elementor' ), __( 'Section heading and three numbered services.', 'arn-smart-site-utilities-for-elementor' ), __CLASS__ . '::services' ),
					'about'    => array( __( 'About', 'arn-smart-site-utilities-for-elementor' ), __( 'Heading and a short story text.', 'arn-smart-site-utilities-for-elementor' ), __CLASS__ . '::about' ),
					'team'     => array( __( 'Team', 'arn-smart-site-utilities-for-elementor' ), __( 'Section heading and three team members with sample portraits.', 'arn-smart-site-utilities-for-elementor' ), __CLASS__ . '::team' ),
					'process'  => array( __( 'Process', 'arn-smart-site-utilities-for-elementor' ), __( 'Section heading and three numbered steps.', 'arn-smart-site-utilities-for-elementor' ), __CLASS__ . '::process' ),
					'faq'      => array( __( 'FAQ', 'arn-smart-site-utilities-for-elementor' ), __( 'Section heading and three questions with answers.', 'arn-smart-site-utilities-for-elementor' ), __CLASS__ . '::faq' ),
					'cta'      => array( __( 'Call to action', 'arn-smart-site-utilities-for-elementor' ), __( 'Heading, short text and a button to the contact page.', 'arn-smart-site-utilities-for-elementor' ), __CLASS__ . '::cta' ),
					'contact'  => array( __( 'Contact', 'arn-smart-site-utilities-for-elementor' ), __( 'Heading and the contact details from ARN Utilities → Company Data.', 'arn-smart-site-utilities-for-elementor' ), __CLASS__ . '::contact' ),
				),
			),
			'software' => array(
				'label'    => __( 'Software & App', 'arn-smart-site-utilities-for-elementor' ),
				'type'     => 'business',
				'variant'  => 'software',
				'sections' => array(
					'hero'      => array( __( 'Product hero with app buttons', 'arn-smart-site-utilities-for-elementor' ), __( 'Heading, App Store and Google Play buttons and a product screen.', 'arn-smart-site-utilities-for-elementor' ), 'ARNSMESU_Setup_Wizard_Software::hero' ),
					'logos'     => array( __( 'Integrations', 'arn-smart-site-utilities-for-elementor' ), __( 'A grid of the tools the product works with.', 'arn-smart-site-utilities-for-elementor' ), 'ARNSMESU_Setup_Wizard_Software::logos' ),
					'features'  => array( __( 'Feature tour', 'arn-smart-site-utilities-for-elementor' ), __( 'Section heading and three feature cards with product screens.', 'arn-smart-site-utilities-for-elementor' ), 'ARNSMESU_Setup_Wizard_Software::features' ),
					'pricing'   => array( __( 'Plans', 'arn-smart-site-utilities-for-elementor' ), __( 'Three sample plans with a monthly and yearly switch. Their buttons lead to the request form on the same page.', 'arn-smart-site-utilities-for-elementor' ), 'ARNSMESU_Setup_Wizard_Software::pricing' ),
					'compare'   => array( __( 'Plan comparison', 'arn-smart-site-utilities-for-elementor' ), __( 'The features of the sample plans, row by row.', 'arn-smart-site-utilities-for-elementor' ), 'ARNSMESU_Setup_Wizard_Software::compare' ),
					'trial'     => array( __( 'Trial request form', 'arn-smart-site-utilities-for-elementor' ), __( 'ARN Form for trial and demo requests, the target of the plan buttons.', 'arn-smart-site-utilities-for-elementor' ), 'ARNSMESU_Setup_Wizard_Software::trial' ),
					'changelog' => array( __( 'Changelog', 'arn-smart-site-utilities-for-elementor' ), __( 'Heading and sample releases with their dates and tagged changes.', 'arn-smart-site-utilities-for-elementor' ), 'ARNSMESU_Setup_Wizard_Software::changelog' ),
					'faq'       => array( __( 'Product FAQ', 'arn-smart-site-utilities-for-elementor' ), __( 'Questions and answers about the product.', 'arn-smart-site-utilities-for-elementor' ), 'ARNSMESU_Setup_Wizard_Software::faq' ),
					'cta'       => array( __( 'Trial call to action', 'arn-smart-site-utilities-for-elementor' ), __( 'Badge, short text and a button to the Pricing page.', 'arn-smart-site-utilities-for-elementor' ), 'ARNSMESU_Setup_Wizard_Software::cta' ),
				),
			),
		);
		$current = ARNSMESU_Setup_Wizard_Types::current();
		foreach ( $groups as $key => $group ) {
			if ( '' !== $group['type'] && $current['type'] === $group['type'] && $current['variant'] === $group['variant'] ) {
				// The sections of the site type the setup kept come first.
				return array( $key => $group ) + $groups;
			}
		}
		return $groups;
	}

	/**
	 * One section of the catalog with its group, null when it does not exist.
	 *
	 * @param string $id Section ID: <group>-<section>.
	 * @return array|null array( 'group' => key, 'group_label', 'title', 'description', 'builder', 'state' )
	 */
	public static function section( $id ) {
		foreach ( self::groups() as $key => $group ) {
			foreach ( $group['sections'] as $section => $row ) {
				if ( $key . '-' . $section === $id ) {
					return array(
						'group'       => $key,
						'group_label' => $group['label'],
						'title'       => $row[0],
						'description' => $row[1],
						'builder'     => $row[2],
						'state'       => array(
							'type'    => $group['type'],
							'variant' => $group['variant'],
						),
					);
				}
			}
		}
		return null;
	}

	/**
	 * The Elementor elements of a section: one container with new element IDs,
	 * its sample texts in the language of the site (the language of the page
	 * content; an editor may use WordPress in another language).
	 *
	 * @param string $id Section ID.
	 * @return array|WP_Error
	 */
	public static function elements( $id ) {
		$section = self::section( $id );
		if ( ! $section ) {
			return new WP_Error( 'arnsmesu_starter_unknown', __( 'This section does not exist.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 404 ) );
		}
		if ( ! ARNSMESU_Setup_Wizard_Types::load_class( 'ARNSMESU_Setup_Wizard_Pages::prepared' ) || ! ARNSMESU_Setup_Wizard_Types::load_class( $section['builder'] ) ) {
			return new WP_Error( 'arnsmesu_starter_builder', __( 'This section could not be built. Restore the official plugin package.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 500 ) );
		}
		$switched  = switch_to_locale( get_locale() );
		$container = call_user_func( $section['builder'], $section['state'] );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( ! is_array( $container ) || ! isset( $container['elType'] ) || 'container' !== $container['elType'] ) {
			return new WP_Error( 'arnsmesu_starter_builder', __( 'This section could not be built. Restore the official plugin package.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 500 ) );
		}
		return ARNSMESU_Setup_Wizard_Pages::prepared( array( $container ) );
	}

	/*
	 * Sections of the starter set, with the texts of the setup wizard's sample
	 * pages. Public: elements() calls them as "Class::method" builders.
	 */

	public static function hero() {
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::heading(
					__( 'Clear solutions for your business', 'arn-smart-site-utilities-for-elementor' ),
					__( 'Introduce your company with a short and confident message.', 'arn-smart-site-utilities-for-elementor' ),
					'h1',
					array( __( 'Contact us', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Setup_Wizard_Pages::page_url( 'contact' ) )
				),
			)
		);
	}

	public static function services() {
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::heading( __( 'What we do', 'arn-smart-site-utilities-for-elementor' ), __( 'Services built around your goals.', 'arn-smart-site-utilities-for-elementor' ) ),
				ARNSMESU_Setup_Wizard_Pages::features( ARNSMESU_Setup_Wizard_Pages::service_items() ),
			)
		);
	}

	public static function about() {
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::heading( __( 'Our story', 'arn-smart-site-utilities-for-elementor' ) ),
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-smart-text-editor',
					array(
						'content' => '<p>' . esc_html__( 'Tell your visitors how you started, what you believe in and what makes your work different. A few honest sentences say more than a long list.', 'arn-smart-site-utilities-for-elementor' ) . '</p>',
					)
				),
			)
		);
	}

	public static function team() {
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::heading( __( 'Meet the team', 'arn-smart-site-utilities-for-elementor' ) ),
				ARNSMESU_Setup_Wizard_Pages::team(),
			)
		);
	}

	public static function process() {
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::heading( __( 'How we work', 'arn-smart-site-utilities-for-elementor' ) ),
				ARNSMESU_Setup_Wizard_Pages::process(),
			)
		);
	}

	public static function faq() {
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::heading( __( 'Frequently asked questions', 'arn-smart-site-utilities-for-elementor' ) ),
				ARNSMESU_Setup_Wizard_Pages::faq( ARNSMESU_Setup_Wizard_Pages::service_questions() ),
			)
		);
	}

	public static function cta() {
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-cta-container',
					array(
						'badge'       => '',
						'title'       => __( 'Ready to start your project?', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __( 'Tell us what you need and we will get back to you within one working day.', 'arn-smart-site-utilities-for-elementor' ),
						'button_text' => __( 'Contact us', 'arn-smart-site-utilities-for-elementor' ),
						'button_link' => ARNSMESU_Setup_Wizard_Pages::link( ARNSMESU_Setup_Wizard_Pages::page_url( 'contact' ) ),
					)
				),
			)
		);
	}

	public static function contact() {
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::heading( __( 'Get in touch', 'arn-smart-site-utilities-for-elementor' ), __( 'We are here to help. Call, write or visit us.', 'arn-smart-site-utilities-for-elementor' ) ),
				ARNSMESU_Setup_Wizard_Pages::widget( 'arnsmesu-company-information', array() ),
			)
		);
	}

	/**
	 * Why sections cannot be added now.
	 *
	 * @return string The explanation, or '' when Elementor can take them.
	 */
	public static function unavailable_reason() {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin', false ) ) {
			return __( 'Elementor is not active. Activate Elementor to add these sections to your Elementor templates.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( ! \Elementor\Plugin::$instance->documents->get_document_type( 'container', false ) ) {
			return __( 'These sections are built with Elementor containers. Turn on the Flexbox Container feature in the Elementor settings to add them.', 'arn-smart-site-utilities-for-elementor' );
		}
		return '';
	}

	/* Added templates -------------------------------------------------------- */

	/**
	 * Library posts that hold starter sections, oldest first.
	 *
	 * @param string $id One section, or '' for all of them.
	 * @return array<string, int> Section ID => Elementor template post ID.
	 */
	public static function added( $id = '' ) {
		$args = array(
			'post_type'              => 'elementor_library',
			'post_status'            => array( 'publish', 'pending', 'draft', 'future', 'private' ),
			'posts_per_page'         => '' === $id ? 100 : 1,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_key'               => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin screen and add request only.
		);
		if ( '' !== $id ) {
			$args['meta_value'] = $id; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin screen and add request only.
		}
		$ids = array();
		foreach ( get_posts( $args ) as $post ) {
			$key = (string) get_post_meta( $post->ID, self::META, true );
			if ( '' !== $key && ! isset( $ids[ $key ] ) ) {
				$ids[ $key ] = (int) $post->ID;
			}
		}
		return $ids;
	}

	/**
	 * Adds a section to Elementor's My Templates once.
	 *
	 * @param string $id Section ID.
	 * @return array|WP_Error array( 'id' => post ID, 'existed' => bool )
	 */
	public static function add( $id ) {
		$section = self::section( $id );
		if ( ! $section ) {
			return new WP_Error( 'arnsmesu_starter_unknown', __( 'This section does not exist.', 'arn-smart-site-utilities-for-elementor' ), array( 'status' => 404 ) );
		}
		$reason = self::unavailable_reason();
		if ( '' !== $reason ) {
			return new WP_Error( 'arnsmesu_starter_unavailable', $reason, array( 'status' => 409 ) );
		}
		$existing = self::added( $id );
		if ( isset( $existing[ $id ] ) ) {
			return array(
				'id'      => $existing[ $id ],
				'existed' => true,
			);
		}
		$elements = self::elements( $id );
		if ( is_wp_error( $elements ) ) {
			return $elements;
		}
		$post_id = \Elementor\Plugin::$instance->templates_manager->get_source( 'local' )->save_item(
			array(
				/* translators: 1: group of sections, e.g. Starter set; 2: section name. */
				'title'         => sprintf( __( 'ARN %1$s: %2$s', 'arn-smart-site-utilities-for-elementor' ), $section['group_label'], $section['title'] ),
				'type'          => 'container',
				'content'       => $elements,
				'page_settings' => array(),
			)
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		update_post_meta( (int) $post_id, self::META, $id );
		return array(
			'id'      => (int) $post_id,
			'existed' => false,
		);
	}

	/**
	 * Address that opens a library template in the Elementor editor.
	 *
	 * @param int $post_id Elementor template post ID.
	 * @return string
	 */
	public static function edit_url( $post_id ) {
		$document = \Elementor\Plugin::$instance->documents->get( (int) $post_id );
		return $document ? $document->get_edit_url() : (string) get_edit_post_link( (int) $post_id, 'raw' );
	}

	/* Request ---------------------------------------------------------------- */

	/** "Add to My Templates": the form of the screen, posted to admin-post.php. */
	public static function handle_add() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The nonce is verified right below.
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		$id    = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( self::CAP ) || ARNSMESU_Pro_Handover::handles( 'widgets' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'arn-smart-site-utilities-for-elementor' ), esc_html__( 'Starter Sections', 'arn-smart-site-utilities-for-elementor' ), array( 'response' => 403 ) );
		}
		$result = self::add( $id );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			wp_die(
				esc_html( $result->get_error_message() ),
				esc_html__( 'Starter Sections', 'arn-smart-site-utilities-for-elementor' ),
				array(
					'response'  => is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400,
					'back_link' => true,
				)
			);
		}
		$section = self::section( $id );
		wp_safe_redirect(
			self::url(
				array(
					'group'   => $section['group'],
					'added'   => $id,
					'existed' => $result['existed'] ? '1' : '0',
				)
			) . '#arnsmesu-starter-' . $id
		);
		exit;
	}

	/* Screen ----------------------------------------------------------------- */

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view and notice after a redirect.
		$view    = isset( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : '';
		$added   = isset( $_GET['added'] ) ? sanitize_key( wp_unslash( $_GET['added'] ) ) : '';
		$existed = isset( $_GET['existed'] ) && '1' === sanitize_key( wp_unslash( $_GET['existed'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$groups = self::groups();
		// One group at a time, the first one (the kept site type's) unless another is chosen.
		if ( ! isset( $groups[ $view ] ) ) {
			$view = (string) key( $groups );
		}
		$group    = $groups[ $view ];
		$reason   = self::unavailable_reason();
		$in_place = '' === $reason ? self::added() : array();
		$current  = ARNSMESU_Setup_Wizard_Types::current();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Starter Sections', 'arn-smart-site-utilities-for-elementor' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Ready-made sections built with the ARN widgets. Add a section to Elementor → Templates → My Templates, then insert it on any page from the template library of the Elementor editor. The sample texts are written in the language of the site; colors and fonts come from ARN Utilities → Design System.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php if ( '' !== $reason ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( $reason ); ?></p></div>
			<?php elseif ( '' !== $added && isset( $in_place[ $added ] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php
						if ( $existed ) {
							esc_html_e( 'This section was already in My Templates. Nothing was added again.', 'arn-smart-site-utilities-for-elementor' );
						} else {
							esc_html_e( 'Added to My Templates. Insert it in the Elementor editor from the template library.', 'arn-smart-site-utilities-for-elementor' );
						}
						?>
						<a href="<?php echo esc_url( \Elementor\TemplateLibrary\Source_Local::get_admin_url() ); ?>"><?php esc_html_e( 'Open My Templates', 'arn-smart-site-utilities-for-elementor' ); ?></a>
					</p>
				</div>
			<?php endif; ?>
			<ul class="subsubsub">
				<?php foreach ( $groups as $key => $data ) : ?>
					<li>
						<a href="<?php echo esc_url( self::url( array( 'group' => $key ) ) ); ?>"<?php echo $view === $key ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $data['label'] ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( count( $data['sections'] ) ) ); ?>)</span></a><?php echo array_key_last( $groups ) === $key ? '' : ' |'; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<div class="clear"></div>
			<h2>
				<?php
				echo esc_html( $group['label'] );
				if ( '' !== $group['type'] && $current['type'] === $group['type'] && $current['variant'] === $group['variant'] ) {
					echo ' <span class="description">' . esc_html__( '(your site type)', 'arn-smart-site-utilities-for-elementor' ) . '</span>';
				}
				?>
			</h2>
			<table class="widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'Section', 'arn-smart-site-utilities-for-elementor' ); ?></th><th scope="col"><?php esc_html_e( 'Elementor template', 'arn-smart-site-utilities-for-elementor' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $group['sections'] as $section => $row ) : ?>
					<?php
					$id = $view . '-' . $section;
					/* translators: %s: section name, e.g. Hero. */
					$add_label = sprintf( __( 'Add %s to My Templates', 'arn-smart-site-utilities-for-elementor' ), $row[0] );
					?>
					<tr id="<?php echo esc_attr( 'arnsmesu-starter-' . $id ); ?>">
						<td>
							<strong><?php echo esc_html( $row[0] ); ?></strong>
							<p class="description"><?php echo esc_html( $row[1] ); ?></p>
						</td>
						<td>
							<?php if ( isset( $in_place[ $id ] ) ) : ?>
								<?php esc_html_e( 'In My Templates', 'arn-smart-site-utilities-for-elementor' ); ?> ·
								<a href="<?php echo esc_url( self::edit_url( $in_place[ $id ] ) ); ?>"><?php esc_html_e( 'Edit with Elementor', 'arn-smart-site-utilities-for-elementor' ); ?></a>
							<?php elseif ( '' === $reason ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
									<input type="hidden" name="section" value="<?php echo esc_attr( $id ); ?>">
									<?php wp_nonce_field( self::NONCE, '_wpnonce', false ); ?>
									<button type="submit" class="button" aria-label="<?php echo esc_attr( $add_label ); ?>"><?php esc_html_e( 'Add to My Templates', 'arn-smart-site-utilities-for-elementor' ); ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
