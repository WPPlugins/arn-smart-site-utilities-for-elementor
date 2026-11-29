<?php
/**
 * Setup wizard: the sample pages of the Software & App variant (VDX-F-072 a),
 * named by includes/setup-types/business-software.php.
 *
 * Each public method but import_images() is a section builder of the registry
 * ('sections', ARNSMESU_Setup_Wizard_Pages): it answers one Elementor container
 * built from the widgets of this plugin, with the sample product of Vendix Pro's
 * Software & App demo, Fernlog, a fictional planner for small teams (tasks,
 * timelines, reports, automations, iOS and Android apps). No real brand, rating
 * or user count; the quotes say they are samples. The texts are English and
 * translatable, written in the language of the site (the pages switch to it).
 *
 * Home: the product introduction with the app store buttons and a product screen,
 * the integrations, the feature grid, the sample quotes and a call to action.
 * Pricing: the plans with a monthly / yearly switch, the simple plan comparison
 * and the demo and trial request form (ARN Form with its own fields). Changelog:
 * the releases. FAQ: the product questions. The calls to action lead to the
 * Pricing page, where the request form is.
 *
 * import_images() is the Apply step "software_images": the product screens these
 * pages show (WebP files under assets/img/demo/software/, the same files as in
 * Vendix Pro) go into the Media Library once, each recorded with
 * ARNSMESU_Setup_Wizard_Apply::remember( 'attachments', … ) (Undo setup deletes it
 * for good, with its files), and the pages point at the attachments, so the images
 * get their width, height and sizes from WordPress and stay when the plugin is
 * removed. Pages the apply found and used as they were are not changed. A step
 * that runs again (an apply that stopped half way) uses the screens it imported
 * before. A screen WordPress does not take (an upload error, WebP not allowed)
 * stays in the plugin folder with a note; the apply goes on.
 *
 * Runs only inside the wizard's Apply (an administrator, Vendix Pro not active).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard_Software {

	/** Post meta of an imported product screen: its file under assets/img/demo/. */
	const META_FILE = '_arnsmesu_setup_demo_file';

	/** The product screens the pages show, under assets/img/demo/. */
	const SCREENS = array( 'software/dashboard.webp', 'software/planner.webp', 'software/reports.webp', 'software/automation.webp' );

	/* Home ---------------------------------------------------------------------- */

	/**
	 * The product introduction: the heading with the trial button, the app store
	 * buttons and the dashboard screen (the first image of the page: loaded at once).
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function hero( array $state ) {
		$heading = array(
			'show_eyebrow'     => 'yes',
			'eyebrow'          => __( 'Planner for small teams', 'arn-smart-site-utilities-for-elementor' ),
			'before'           => __( 'Plan the week and', 'arn-smart-site-utilities-for-elementor' ),
			'highlight'        => __( 'ship on time', 'arn-smart-site-utilities-for-elementor' ),
			'after'            => '',
			'tag'              => 'h1',
			'show_description' => 'yes',
			'description'      => __( 'Fernlog keeps tasks, timelines and team notes on one shared board, on the web and on your phone.', 'arn-smart-site-utilities-for-elementor' ),
			'align'            => 'center',
		);
		$pricing = ARNSMESU_Setup_Wizard_Pages::page_url( 'pricing' );
		if ( '' !== $pricing ) {
			$heading['show_button']  = 'yes';
			$heading['button_text']  = __( 'Start a free trial', 'arn-smart-site-utilities-for-elementor' );
			$heading['button_link']  = ARNSMESU_Setup_Wizard_Pages::link( $pricing );
			$heading['button_align'] = 'center';
		}
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget( 'arnsmesu-advanced-heading', $heading ),
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-app-buttons',
					array(
						'app_store_url'   => self::store_link(),
						'google_play_url' => self::store_link(),
						'badge_style'     => 'dark',
						'align'           => 'center',
					)
				),
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-responsive-image',
					array(
						'desktop_image' => ARNSMESU_Setup_Wizard_Pages::image( 'software/dashboard.webp' ),
						'alt_text'      => self::screen_alt( 'software/dashboard.webp' ),
						'loading'       => 'eager',
					)
				),
			)
		);
	}

	/**
	 * The integrations: the sample logos of this plugin in a grid.
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function logos( array $state ) {
		$logos = array();
		foreach ( array( 'Olven', 'Vanto', 'Telva', 'Arvik', 'Lomen', 'Kairn' ) as $name ) {
			$logos[] = array(
				'_id'  => \Elementor\Utils::generate_random_string(),
				'name' => $name,
				'logo' => ARNSMESU_Setup_Wizard_Pages::image( 'logo-carousel/' . strtolower( $name ) . '.svg' ),
			);
		}
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-logo-carousel',
					array(
						'section_title'     => __( 'Works with the tools your team already uses', 'arn-smart-site-utilities-for-elementor' ),
						'section_title_tag' => 'h2',
						'section_alignment' => 'center',
						'logos'             => $logos,
						'layout'            => 'grid',
						'columns'           => '6',
						'columns_tablet'    => '3',
						'columns_mobile'    => '2',
					)
				),
			)
		);
	}

	/**
	 * The feature grid: three features, each with its product screen.
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function features( array $state ) {
		$items = array(
			array( __( 'Boards that match how you work', 'arn-smart-site-utilities-for-elementor' ), __( 'Drag tasks between columns, add due dates and see who is on what at a glance.', 'arn-smart-site-utilities-for-elementor' ), 'software/planner.webp' ),
			array( __( 'Reports without spreadsheets', 'arn-smart-site-utilities-for-elementor' ), __( 'Weekly progress, workload and finished tasks update while your team works.', 'arn-smart-site-utilities-for-elementor' ), 'software/reports.webp' ),
			array( __( 'Automations for the busywork', 'arn-smart-site-utilities-for-elementor' ), __( 'Move a task, assign a reviewer or post a note when a step is done. Set it up once.', 'arn-smart-site-utilities-for-elementor' ), 'software/automation.webp' ),
		);
		$rows  = array();
		foreach ( $items as $item ) {
			$image        = ARNSMESU_Setup_Wizard_Pages::image( $item[2] );
			$image['alt'] = self::screen_alt( $item[2] );
			$rows[]       = array(
				'_id'         => \Elementor\Utils::generate_random_string(),
				'title'       => $item[0],
				'description' => $item[1],
				'image'       => $image,
			);
		}
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-advanced-heading',
					array(
						'show_eyebrow'     => 'yes',
						'eyebrow'          => __( 'Features', 'arn-smart-site-utilities-for-elementor' ),
						'before'           => __( 'Everything your team plans,', 'arn-smart-site-utilities-for-elementor' ),
						'highlight'        => __( 'in one place', 'arn-smart-site-utilities-for-elementor' ),
						'after'            => '',
						'tag'              => 'h2',
						'show_description' => 'yes',
						'description'      => __( 'Boards, reports and automations share the same tasks, so nobody copies work from one tool to another.', 'arn-smart-site-utilities-for-elementor' ),
						'align'            => 'center',
					)
				),
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-feature-block',
					array(
						'items'          => $rows,
						'layout'         => 'image-card',
						'media_type'     => 'image',
						'columns'        => '3',
						'columns_tablet' => '2',
						'columns_mobile' => '1',
					)
				),
			)
		);
	}

	/**
	 * Sample quotes: marked as samples, without stars.
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function testimonials( array $state ) {
		$quotes = array(
			array( __( 'Our Monday planning call got shorter once every task lived on one board.', 'arn-smart-site-utilities-for-elementor' ), __( 'Studio lead', 'arn-smart-site-utilities-for-elementor' ), __( 'Sample quote, design studio', 'arn-smart-site-utilities-for-elementor' ), 'avatar-h.svg' ),
			array( __( 'The phone app is where I tick off tasks between site visits.', 'arn-smart-site-utilities-for-elementor' ), __( 'Field coordinator', 'arn-smart-site-utilities-for-elementor' ), __( 'Sample quote, building services', 'arn-smart-site-utilities-for-elementor' ), 'avatar-d.svg' ),
			array( __( 'We replaced a weekly status e-mail with the reports page.', 'arn-smart-site-utilities-for-elementor' ), __( 'Operations manager', 'arn-smart-site-utilities-for-elementor' ), __( 'Sample quote, online shop', 'arn-smart-site-utilities-for-elementor' ), 'avatar-m.svg' ),
		);
		$rows   = array();
		foreach ( $quotes as $quote ) {
			$rows[] = array(
				'_id'    => \Elementor\Utils::generate_random_string(),
				'quote'  => $quote[0],
				'name'   => $quote[1],
				'role'   => $quote[2],
				'photo'  => ARNSMESU_Setup_Wizard_Pages::image( 'testimonials/' . $quote[3] ),
				'rating' => '0',
			);
		}
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-testimonials',
					array(
						'section_eyebrow'     => __( 'Sample quotes', 'arn-smart-site-utilities-for-elementor' ),
						'section_title'       => __( 'How teams describe Fernlog', 'arn-smart-site-utilities-for-elementor' ),
						'section_description' => __( 'These quotes are sample text. Replace them with words from your own customers.', 'arn-smart-site-utilities-for-elementor' ),
						'section_alignment'   => 'center',
						'items'               => $rows,
						'columns'             => '3',
						'columns_tablet'      => '2',
						'columns_mobile'      => '1',
					)
				),
			)
		);
	}

	/**
	 * The call to action of the Home, Changelog and FAQ pages: the trial, on the
	 * Pricing page (no button without that page).
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function cta( array $state ) {
		$pricing  = ARNSMESU_Setup_Wizard_Pages::page_url( 'pricing' );
		$settings = array(
			'badge'         => __( 'Free for 14 days', 'arn-smart-site-utilities-for-elementor' ),
			'title'         => __( 'Try Fernlog with your team', 'arn-smart-site-utilities-for-elementor' ),
			'description'   => __( 'Create a board, invite your team and plan next week in a few minutes. The trial needs no card.', 'arn-smart-site-utilities-for-elementor' ),
			'button_text'   => '',
			'second_button' => '',
		);
		if ( '' !== $pricing ) {
			$settings['button_text'] = __( 'Start a free trial', 'arn-smart-site-utilities-for-elementor' );
			$settings['button_link'] = ARNSMESU_Setup_Wizard_Pages::link( $pricing );
		}
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget( 'arnsmesu-cta-container', $settings ),
			)
		);
	}

	/* Pricing ------------------------------------------------------------------- */

	/**
	 * The plans with the monthly / yearly switch; the yearly price is the price a
	 * month with two months free.
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function pricing( array $state ) {
		$per_month = __( '/ user / month', 'arn-smart-site-utilities-for-elementor' );
		$yearly    = __( 'Two months free on yearly billing.', 'arn-smart-site-utilities-for-elementor' );
		$plans     = array(
			array(
				'name'        => __( 'Starter', 'arn-smart-site-utilities-for-elementor' ),
				'subtitle'    => __( 'For trying Fernlog with a small team', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Free for up to five members.', 'arn-smart-site-utilities-for-elementor' ),
				'monthly'     => '0',
				'yearly'      => '0',
				'period'      => $per_month,
				'features'    => __( "Up to 5 members\nUnlimited boards and tasks\nMobile apps for iOS and Android\n7 days of activity history", 'arn-smart-site-utilities-for-elementor' ),
				'button'      => __( 'Start for free', 'arn-smart-site-utilities-for-elementor' ),
			),
			array(
				'name'        => __( 'Team', 'arn-smart-site-utilities-for-elementor' ),
				'subtitle'    => __( 'For teams that plan every week in Fernlog', 'arn-smart-site-utilities-for-elementor' ),
				'description' => $yearly,
				'monthly'     => '8',
				'yearly'      => '6.67',
				'period'      => $per_month,
				'features'    => __( "Unlimited members\nTimeline and workload views\nReports and exports\n250 automation runs a month\nGuest access for clients", 'arn-smart-site-utilities-for-elementor' ),
				'button'      => __( 'Start a 14-day trial', 'arn-smart-site-utilities-for-elementor' ),
				'badge'       => __( 'Recommended', 'arn-smart-site-utilities-for-elementor' ),
				'featured'    => 'yes',
			),
			array(
				'name'        => __( 'Business', 'arn-smart-site-utilities-for-elementor' ),
				'subtitle'    => __( 'For companies with several teams', 'arn-smart-site-utilities-for-elementor' ),
				'description' => $yearly,
				'monthly'     => '14',
				'yearly'      => '11.67',
				'period'      => $per_month,
				'features'    => __( "Everything in Team\nUnlimited automation runs\nSingle sign-on (SAML)\nAdmin roles and audit log\nPriority support", 'arn-smart-site-utilities-for-elementor' ),
				'button'      => __( 'Talk to sales', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		foreach ( $plans as $index => $plan ) {
			$plans[ $index ] = array_merge(
				array( '_id' => \Elementor\Utils::generate_random_string() ),
				$plan,
				array( 'link' => self::form_link() )
			);
		}
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-pricing-table',
					array(
						'section_eyebrow'     => __( 'Pricing', 'arn-smart-site-utilities-for-elementor' ),
						'section_title'       => __( 'Plans that grow with your team', 'arn-smart-site-utilities-for-elementor' ),
						'section_title_tag'   => 'h1',
						'section_description' => __( 'Start free and move to a paid plan when your team needs more.', 'arn-smart-site-utilities-for-elementor' ),
						'section_align'       => 'center',
						'plans'               => $plans,
						'currency'            => '$',
						'toggle'              => 'yes',
						'monthly_label'       => __( 'Monthly', 'arn-smart-site-utilities-for-elementor' ),
						'yearly_label'        => __( 'Yearly', 'arn-smart-site-utilities-for-elementor' ),
						'layout'              => 'featured-plan',
					)
				),
			)
		);
	}

	/**
	 * The simple plan comparison: one row per feature, a value or a mark per plan.
	 * The feature names are translated once and used in both lists, so the values
	 * keep matching their rows in every language.
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function compare( array $state ) {
		$unlimited = __( 'Unlimited', 'arn-smart-site-utilities-for-elementor' );
		// Feature name, then the Starter, Team and Business values; a name alone is in every plan.
		$rows      = array(
			array( __( 'Members', 'arn-smart-site-utilities-for-elementor' ), __( 'Up to 5', 'arn-smart-site-utilities-for-elementor' ), $unlimited, $unlimited ),
			array( __( 'Boards and tasks', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Mobile apps for iOS and Android', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Activity history', 'arn-smart-site-utilities-for-elementor' ), __( '7 days', 'arn-smart-site-utilities-for-elementor' ), __( '1 year', 'arn-smart-site-utilities-for-elementor' ), $unlimited ),
			array( __( 'Timeline and workload views', 'arn-smart-site-utilities-for-elementor' ), '-', '+', '+' ),
			array( __( 'Reports and exports', 'arn-smart-site-utilities-for-elementor' ), '-', '+', '+' ),
			array( __( 'Automation runs each month', 'arn-smart-site-utilities-for-elementor' ), '-', '250', $unlimited ),
			array( __( 'Single sign-on (SAML)', 'arn-smart-site-utilities-for-elementor' ), '-', '-', '+' ),
			array( __( 'Support', 'arn-smart-site-utilities-for-elementor' ), __( 'Help centre', 'arn-smart-site-utilities-for-elementor' ), __( 'E-mail', 'arn-smart-site-utilities-for-elementor' ), __( 'E-mail and chat', 'arn-smart-site-utilities-for-elementor' ) ),
		);
		$features  = array();
		$overrides = array();
		foreach ( $rows as $row ) {
			$features[] = $row[0];
			if ( count( $row ) > 1 ) {
				$overrides[] = implode( ' | ', $row );
			}
		}
		$per_month = __( '/ user / month', 'arn-smart-site-utilities-for-elementor' );
		$plans     = array(
			array(
				'name'   => __( 'Starter', 'arn-smart-site-utilities-for-elementor' ),
				'price'  => '0',
				'button' => __( 'Start for free', 'arn-smart-site-utilities-for-elementor' ),
			),
			array(
				'name'     => __( 'Team', 'arn-smart-site-utilities-for-elementor' ),
				'price'    => '8',
				'button'   => __( 'Start a 14-day trial', 'arn-smart-site-utilities-for-elementor' ),
				'badge'    => __( 'Recommended', 'arn-smart-site-utilities-for-elementor' ),
				'featured' => 'yes',
			),
			array(
				'name'   => __( 'Business', 'arn-smart-site-utilities-for-elementor' ),
				'price'  => '14',
				'button' => __( 'Talk to sales', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		foreach ( $plans as $index => $plan ) {
			$plans[ $index ] = array_merge(
				array( '_id' => \Elementor\Utils::generate_random_string() ),
				$plan,
				array(
					'currency' => '$',
					'period'   => $per_month,
					'link'     => self::form_link(),
				)
			);
		}
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-plan-comparison',
					array(
						'section_eyebrow' => __( 'Compare plans', 'arn-smart-site-utilities-for-elementor' ),
						'section_title'   => __( 'Every feature, plan by plan', 'arn-smart-site-utilities-for-elementor' ),
						'section_align'   => 'center',
						'feature_label'   => __( 'Features', 'arn-smart-site-utilities-for-elementor' ),
						'plan_items'      => $plans,
						'all_features'    => implode( "\n", $features ),
						'overrides'       => implode( "\n", $overrides ),
					)
				),
			)
		);
	}

	/**
	 * The demo and trial request form: ARN Form with its own fields (no template of
	 * its own), in a container the plan buttons lead to (#trial).
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function trial( array $state ) {
		$fields = array(
			array( 'text', __( 'Your name', 'arn-smart-site-utilities-for-elementor' ), 'name', 'yes', '', '50' ),
			array( 'email', __( 'Work e-mail', 'arn-smart-site-utilities-for-elementor' ), 'email', 'yes', '', '50' ),
			array( 'text', __( 'Company', 'arn-smart-site-utilities-for-elementor' ), 'company', '', '', '50' ),
			array( 'select', __( 'Team size', 'arn-smart-site-utilities-for-elementor' ), 'team_size', '', __( "1 to 5\n6 to 20\n21 to 50\nMore than 50", 'arn-smart-site-utilities-for-elementor' ), '50' ),
			array( 'radio', __( 'What would you like?', 'arn-smart-site-utilities-for-elementor' ), 'request', 'yes', __( "A 14-day trial\nA 30-minute demo", 'arn-smart-site-utilities-for-elementor' ), '100' ),
			array( 'textarea', __( 'What will your team plan with Fernlog?', 'arn-smart-site-utilities-for-elementor' ), 'message', '', '', '100' ),
			array( 'acceptance', __( 'I agree that my details are kept to answer this request.', 'arn-smart-site-utilities-for-elementor' ), 'consent', '', '', '100' ),
		);
		$rows   = array();
		foreach ( $fields as $field ) {
			$rows[] = array(
				'_id'           => \Elementor\Utils::generate_random_string(),
				'field_type'    => $field[0],
				'field_label'   => $field[1],
				'field_name'    => $field[2],
				'required'      => $field[3],
				'field_options' => $field[4],
				'field_width'   => $field[5],
			);
		}
		$section                         = ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-form',
					array(
						'form_name'       => __( 'Demo and trial request', 'arn-smart-site-utilities-for-elementor' ),
						'heading'         => __( 'Ask for a trial or a demo', 'arn-smart-site-utilities-for-elementor' ),
						'description'     => __( 'Tell us about your team. We set up a 14-day trial workspace or book a 30-minute demo, as you prefer.', 'arn-smart-site-utilities-for-elementor' ),
						'fields_source'   => 'custom',
						'fields'          => $rows,
						'submit_text'     => __( 'Send request', 'arn-smart-site-utilities-for-elementor' ),
						'success_heading' => __( 'Thank you, your request has been sent.', 'arn-smart-site-utilities-for-elementor' ),
						'success_message' => __( 'We will write to you within one working day with your trial or a time for the demo.', 'arn-smart-site-utilities-for-elementor' ),
					)
				),
			)
		);
		$section['settings']['_element_id'] = 'trial';
		return $section;
	}

	/* Changelog and FAQ -------------------------------------------------------- */

	/**
	 * The releases: newest first, each with its changes tagged (new, improved, fixed,
	 * removed, security).
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function changelog( array $state ) {
		$releases = array(
			array( '3.2.0', '2026-11-12', __( 'Recurring tasks', 'arn-smart-site-utilities-for-elementor' ), __( "new: Tasks that repeat on the weekdays you choose\nimproved: Boards open faster on phones\nfixed: Due dates kept their time zone after a task moved", 'arn-smart-site-utilities-for-elementor' ) ),
			array( '3.1.0', '2026-10-15', __( 'Workload view', 'arn-smart-site-utilities-for-elementor' ), __( "new: Workload view that shows who has too much this week\nimproved: Reports can be filtered by board\nfixed: Guest invitations no longer expire a day early", 'arn-smart-site-utilities-for-elementor' ) ),
			array( '3.0.0', '2026-09-03', __( 'Automations', 'arn-smart-site-utilities-for-elementor' ), __( "new: Automations with a trigger, conditions and actions\nnew: Android home screen widget for today's tasks\nremoved: The old list export, replaced by CSV and PDF reports\nsecurity: Sign-in links expire after 15 minutes", 'arn-smart-site-utilities-for-elementor' ) ),
		);
		$rows     = array();
		foreach ( $releases as $release ) {
			$rows[] = array(
				'_id'     => \Elementor\Utils::generate_random_string(),
				'version' => $release[0],
				'date'    => $release[1],
				'title'   => $release[2],
				'changes' => $release[3],
			);
		}
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-advanced-heading',
					array(
						'show_eyebrow'     => 'yes',
						'eyebrow'          => __( 'Changelog', 'arn-smart-site-utilities-for-elementor' ),
						'before'           => __( 'What is new in', 'arn-smart-site-utilities-for-elementor' ),
						'highlight'        => 'Fernlog',
						'after'            => '',
						'tag'              => 'h1',
						'show_description' => 'yes',
						'description'      => __( 'Every release with its date and what changed.', 'arn-smart-site-utilities-for-elementor' ),
						'align'            => 'center',
					)
				),
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-release-notes',
					array(
						'releases'    => $rows,
						'layout'      => 'timeline',
						'open_count'  => 2,
						'tag_filter'  => 'yes',
						'mark_latest' => 'yes',
					)
				),
			)
		);
	}

	/**
	 * The product questions.
	 *
	 * @param array $state Setup state.
	 * @return array
	 */
	public static function faq( array $state ) {
		$questions = array(
			array( __( 'Is there a free plan?', 'arn-smart-site-utilities-for-elementor' ), __( 'Yes. Starter is free for up to five members and includes boards, tasks and the mobile apps.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Can we change plans later?', 'arn-smart-site-utilities-for-elementor' ), __( 'You can move between plans at any time. The new price applies from the next billing date.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Do the mobile apps work offline?', 'arn-smart-site-utilities-for-elementor' ), __( 'The iOS and Android apps keep your recent boards on the phone and send your changes when you are back online.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'How do we bring tasks from another tool?', 'arn-smart-site-utilities-for-elementor' ), __( 'Import a CSV file in the workspace settings. Columns, due dates and assignees are matched in a preview before anything is saved.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Where is our data stored?', 'arn-smart-site-utilities-for-elementor' ), __( 'Workspace data stays in the region you choose when you create the workspace, and you can export it at any time.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Do you offer discounts for non-profits?', 'arn-smart-site-utilities-for-elementor' ), __( 'Registered non-profits and schools can ask for a discount on the Team plan through the request form on the Pricing page.', 'arn-smart-site-utilities-for-elementor' ) ),
		);
		$rows      = array();
		foreach ( $questions as $question ) {
			$rows[] = array(
				'_id'      => \Elementor\Utils::generate_random_string(),
				'question' => $question[0],
				'answer'   => '<p>' . esc_html( $question[1] ) . '</p>',
			);
		}
		return ARNSMESU_Setup_Wizard_Pages::container(
			array(
				ARNSMESU_Setup_Wizard_Pages::widget(
					'arnsmesu-faq',
					array(
						'section_eyebrow'   => __( 'FAQ', 'arn-smart-site-utilities-for-elementor' ),
						'section_title'     => __( 'Questions about Fernlog', 'arn-smart-site-utilities-for-elementor' ),
						'section_title_tag' => 'h1',
						'section_alignment' => 'center',
						'items'             => $rows,
					)
				),
			)
		);
	}

	/* Apply step: the product screens in the Media Library ---------------------- */

	/**
	 * Apply step "software_images": the product screens of the sample pages this
	 * apply made, in the Media Library.
	 *
	 * @param array $state Setup state (the step needs only the backup of the apply).
	 * @return array{label:string,notes:string[]}
	 */
	public static function import_images( array $state ) {
		$backup = ARNSMESU_Setup_Wizard_Store::backup();
		$pages  = isset( $backup['posts']['pages'] ) ? array_map( 'intval', (array) $backup['posts']['pages'] ) : array();
		$urls   = array();
		foreach ( self::SCREENS as $file ) {
			$urls[ ARNSMESU_Setup_Wizard_Pages::image( $file )['url'] ] = $file;
		}
		$attachments = array();
		$failed      = array();
		foreach ( $pages as $page_id ) {
			$data = json_decode( (string) get_post_meta( $page_id, '_elementor_data', true ), true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$used = self::used_files( $data, $urls );
			if ( ! $used ) {
				continue;
			}
			foreach ( $used as $file ) {
				if ( isset( $attachments[ $file ] ) || isset( $failed[ $file ] ) ) {
					continue;
				}
				$attachment = self::attachment( $file, $backup );
				if ( is_wp_error( $attachment ) ) {
					// The page keeps the screen from the plugin folder; the apply goes on.
					$failed[ $file ] = $attachment->get_error_message();
					continue;
				}
				$attachments[ $file ] = $attachment;
			}
			update_post_meta( $page_id, '_elementor_data', wp_slash( wp_json_encode( self::with_attachments( $data, $urls, $attachments ) ) ) );
		}
		$notes = array();
		foreach ( array_unique( $failed ) as $message ) {
			/* translators: %s: why WordPress did not take the image (its upload error). */
			$notes[] = sprintf( __( 'A product screen stays in the plugin folder: %s', 'arn-smart-site-utilities-for-elementor' ), $message );
		}
		if ( ! $attachments ) {
			return array(
				'label' => $failed ? __( 'The product screens could not be added to the Media Library.', 'arn-smart-site-utilities-for-elementor' ) : __( 'No sample page needed a product screen.', 'arn-smart-site-utilities-for-elementor' ),
				'notes' => $notes,
			);
		}
		return array(
			/* translators: %d: number of images. */
			'label' => sprintf( _n( '%d product screen added to the Media Library.', '%d product screens added to the Media Library.', count( $attachments ), 'arn-smart-site-utilities-for-elementor' ), count( $attachments ) ),
			'notes' => $notes,
		);
	}

	/**
	 * The alternative text of a product screen (in the language the page is built in).
	 *
	 * @param string $file File under assets/img/demo/.
	 * @return string
	 */
	public static function screen_alt( $file ) {
		$texts = array(
			'software/dashboard.webp'  => __( 'Fernlog dashboard with the week\'s tasks, progress bars and a bar chart', 'arn-smart-site-utilities-for-elementor' ),
			'software/planner.webp'    => __( 'Fernlog board with task cards in three columns', 'arn-smart-site-utilities-for-elementor' ),
			'software/reports.webp'    => __( 'Fernlog reports with a donut chart, a trend line and team rows', 'arn-smart-site-utilities-for-elementor' ),
			'software/automation.webp' => __( 'Fernlog automation with a trigger, a condition and two actions', 'arn-smart-site-utilities-for-elementor' ),
		);
		return isset( $texts[ $file ] ) ? $texts[ $file ] : '';
	}

	/** The sample link of an app store button: the user puts the app's own address in. */
	private static function store_link() {
		return array(
			'url'         => '#',
			'is_external' => 'on',
			'nofollow'    => '',
		);
	}

	/** The link of the plan buttons: the request form below them on the Pricing page. */
	private static function form_link() {
		return ARNSMESU_Setup_Wizard_Pages::link( '#trial' );
	}

	/**
	 * The demo files a page uses: media settings whose address is one of them.
	 *
	 * @param array $value Elementor data, or a part of it.
	 * @param array $urls  Address => file.
	 * @return string[]
	 */
	private static function used_files( array $value, array $urls ) {
		$files = array();
		if ( isset( $value['url'] ) && is_string( $value['url'] ) && isset( $urls[ $value['url'] ] ) ) {
			$files[] = $urls[ $value['url'] ];
		}
		foreach ( $value as $item ) {
			if ( is_array( $item ) ) {
				$files = array_merge( $files, self::used_files( $item, $urls ) );
			}
		}
		return array_values( array_unique( $files ) );
	}

	/**
	 * Elementor data with each demo file's media setting pointing at its attachment.
	 *
	 * @param array $value       Elementor data, or a part of it.
	 * @param array $urls        Address => file.
	 * @param array $attachments File => attachment ID.
	 * @return array
	 */
	private static function with_attachments( array $value, array $urls, array $attachments ) {
		if ( isset( $value['url'] ) && is_string( $value['url'] ) && isset( $urls[ $value['url'] ], $attachments[ $urls[ $value['url'] ] ] ) ) {
			$attachment = $attachments[ $urls[ $value['url'] ] ];
			return array_merge(
				$value,
				array(
					'url'    => (string) wp_get_attachment_url( $attachment ),
					'id'     => $attachment,
					'source' => 'library',
				)
			);
		}
		foreach ( $value as $key => $item ) {
			if ( is_array( $item ) ) {
				$value[ $key ] = self::with_attachments( $item, $urls, $attachments );
			}
		}
		return $value;
	}

	/**
	 * The attachment of a demo file: the one this apply imported before, or a new
	 * one, recorded for Undo setup.
	 *
	 * @param string $file   File under assets/img/demo/.
	 * @param array  $backup Backup of the apply.
	 * @return int|WP_Error Attachment ID.
	 */
	private static function attachment( $file, array $backup ) {
		foreach ( isset( $backup['posts']['attachments'] ) ? (array) $backup['posts']['attachments'] : array() as $imported ) {
			if ( $file === get_post_meta( (int) $imported, self::META_FILE, true ) && get_post( (int) $imported ) ) {
				return (int) $imported;
			}
		}
		$source = ARNSMESU_PATH . 'assets/img/demo/' . $file;
		if ( ! is_readable( $source ) ) {
			/* translators: %s: file name of a demo image. */
			return new WP_Error( 'arnsmesu_setup_demo_image', sprintf( __( 'The demo image %s is missing. Install the plugin again from WordPress.org.', 'arn-smart-site-utilities-for-elementor' ), $file ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$upload = wp_upload_bits( 'fernlog-' . basename( $file ), null, (string) file_get_contents( $source ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A bundled file of the plugin.
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'arnsmesu_setup_demo_image', $upload['error'] );
		}
		$type       = wp_check_filetype( $upload['file'] );
		$alt        = self::in_site_language(
			static function () use ( $file ) {
				return self::screen_alt( $file );
			}
		);
		$attachment = wp_insert_attachment(
			array(
				'post_mime_type' => $type['type'],
				'post_title'     => $alt,
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			0,
			true
		);
		if ( is_wp_error( $attachment ) ) {
			wp_delete_file( $upload['file'] );
			return $attachment;
		}
		wp_update_attachment_metadata( $attachment, wp_generate_attachment_metadata( $attachment, $upload['file'] ) );
		update_post_meta( $attachment, '_wp_attachment_image_alt', $alt );
		update_post_meta( $attachment, self::META_FILE, $file );
		ARNSMESU_Setup_Wizard_Apply::remember( 'attachments', $attachment );
		return (int) $attachment;
	}

	/**
	 * A value worked out in the language of the site (the alternative text is page
	 * content), not in the administrator's language.
	 *
	 * @param callable $callback Returns the value.
	 * @return mixed
	 */
	private static function in_site_language( callable $callback ) {
		$switched = switch_to_locale( get_locale() );
		$value    = $callback();
		if ( $switched ) {
			restore_previous_locale();
		}
		return $value;
	}
}
