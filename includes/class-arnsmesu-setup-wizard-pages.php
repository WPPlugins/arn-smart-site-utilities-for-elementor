<?php
/**
 * Setup wizard: the sample pages.
 *
 * Sample pages are Elementor pages built here from the widgets of this plugin,
 * in sections of Elementor containers, with short sample texts in the language
 * of the site: a heading, the widget that fits the page, and on the home page a
 * call to action. The news home page shows the news widgets (Content Grid while
 * they are off) and the store home page the WooCommerce product grid. A site
 * type or its variant may build a page from its own sections instead (registry
 * key 'sections': "Class::method" builders, ARNSMESU_Setup_Wizard_Types), as the
 * Software & App pages do (ARNSMESU_Setup_Wizard_Software). A widget that has the
 * sample content marker gets it, as the editor would save it.
 *
 * A published page with the same slug, or the page an earlier apply made for
 * the same key, is used as it is; no second one is made. Every page made here
 * carries the setup marker (META) and its key (META_PAGE) so Undo setup and a
 * later run know it. Runs only inside ARNSMESU_Setup_Wizard_Apply.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Wizard_Pages {

	/** Post and term meta of everything the wizard made: the time of the apply that made it. */
	const META = '_arnsmesu_setup';

	/** Post meta of a page the wizard made: its page key (the slug may differ when another post held it). */
	const META_PAGE = '_arnsmesu_setup_page';

	/**
	 * The published page to use for a key: the page with the key as its slug, or
	 * the page an earlier apply made for it (a draft may hold the slug); 0 when
	 * there is none.
	 *
	 * @param string $key Page key.
	 * @return int
	 */
	public static function existing( $key ) {
		$page = get_page_by_path( $key, OBJECT, 'page' );
		if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
			return (int) $page->ID;
		}
		$made = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::META_PAGE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Setup request only.
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Setup request only.
			)
		);
		return $made ? (int) $made[0] : 0;
	}

	/**
	 * Why the sample pages cannot be built now, '' when they can.
	 *
	 * @return string
	 */
	public static function unavailable_reason() {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin', false ) ) {
			return __( 'The sample pages were not made: Elementor is not active.', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( ! \Elementor\Plugin::$instance->documents->get_document_type( 'container', false ) ) {
			return __( 'The sample pages were not made: they are built with Elementor containers. Turn on the Flexbox Container feature in the Elementor settings, then apply again.', 'arn-smart-site-utilities-for-elementor' );
		}
		return '';
	}

	/**
	 * Make one page: published, with its content, marked as made by this apply.
	 *
	 * @param string $key    Page key (its slug).
	 * @param array  $state  Setup state.
	 * @param int    $marker Time of the apply (the setup marker).
	 * @return int|WP_Error Page ID.
	 */
	public static function create( $key, array $state, $marker ) {
		// Titles and sample texts are page content: in the language of the site, not of the administrator.
		$switched = switch_to_locale( get_locale() );
		$titles   = ARNSMESU_Setup_Wizard_Profiles::page_titles( $state['type'], $state['variant'] );
		$elements = self::elements( $key, $state );
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( ! isset( $titles[ $key ] ) || ! $elements ) {
			return new WP_Error( 'arnsmesu_setup_page', __( 'This page is not part of the setup.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$page_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $titles[ $key ],
					'post_name'    => $key,
					'post_content' => '',
				)
			),
			true
		);
		if ( is_wp_error( $page_id ) ) {
			return $page_id;
		}
		update_post_meta( $page_id, self::META, (int) $marker );
		update_post_meta( $page_id, self::META_PAGE, $key );
		update_post_meta( $page_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $page_id, '_elementor_template_type', 'wp-page' );
		update_post_meta( $page_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '' );
		update_post_meta( $page_id, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
		// Elementor's full width page: the theme header and footer around the sections, no page title.
		update_post_meta( $page_id, '_wp_page_template', 'elementor_header_footer' );
		return (int) $page_id;
	}

	/**
	 * Elementor elements of a sample page, with new element IDs: the sections the
	 * site type gives for the key, otherwise the built-in page.
	 *
	 * @param string $key   Page key.
	 * @param array  $state Setup state.
	 * @return array Empty for an unknown key.
	 */
	private static function elements( $key, array $state ) {
		$builders = ARNSMESU_Setup_Wizard_Profiles::page_sections( $state['type'], $state['variant'] );
		if ( isset( $builders[ $key ] ) ) {
			$sections = self::type_sections( $builders[ $key ], $state );
		} else {
			$sections = self::builtin_sections( $key, $state );
		}
		if ( ! $sections ) {
			return array();
		}
		return self::prepared( $sections );
	}

	/**
	 * Sections ready to be saved: every element gets a new ID, and a widget that
	 * has the sample content marker gets it, as the editor would save it. The
	 * starter sections (ARNSMESU_Starter_Sections) are saved the same way.
	 *
	 * @param array[] $sections Elementor containers.
	 * @return array[]
	 */
	public static function prepared( array $sections ) {
		return \Elementor\Plugin::$instance->db->iterate_data(
			$sections,
			static function ( $element ) {
				$element['id'] = \Elementor\Utils::generate_random_string();
				$marked        = isset( $element['widgetType'] ) && self::has_sample_marker( $element['widgetType'] );
				if ( $marked && ! array_key_exists( 'sample_content', $element['settings'] ) ) {
					$element['settings']['sample_content'] = 'yes';
				}
				return $element;
			}
		);
	}

	/**
	 * The built-in sections of a page key.
	 *
	 * @param string $key   Page key.
	 * @param array  $state Setup state.
	 * @return array[] Empty for a key without a built-in page.
	 */
	private static function builtin_sections( $key, array $state ) {
		switch ( $key ) {
			case 'home':
				return self::home_sections( $state );
			case 'about':
				return self::about_sections();
			case 'services':
				return self::services_sections();
			case 'faq':
				return self::faq_sections();
			case 'contact':
				return self::contact_sections();
		}
		return array();
	}

	/**
	 * The sections of a page that the site type builds: each "Class::method"
	 * builder answers one Elementor container or a list of them for the state. A
	 * builder that cannot be called, or answers no container, adds nothing.
	 *
	 * @param string[] $builders "Class::method" builders.
	 * @param array    $state    Setup state.
	 * @return array[]
	 */
	private static function type_sections( array $builders, array $state ) {
		$sections = array();
		foreach ( $builders as $builder ) {
			if ( ! ARNSMESU_Setup_Wizard_Types::load_class( $builder ) ) {
				continue;
			}
			$built = call_user_func( $builder, $state );
			if ( ! is_array( $built ) ) {
				continue;
			}
			foreach ( isset( $built['elType'] ) ? array( $built ) : $built as $section ) {
				if ( is_array( $section ) && isset( $section['elType'], $section['elements'] ) && 'container' === $section['elType'] ) {
					$sections[] = $section;
				}
			}
		}
		return $sections;
	}

	/**
	 * Whether a widget has the sample content marker. Elementor saves it with a
	 * widget made in the editor; ARN Smart Vendix gives a widget without it the
	 * defaults of its older versions.
	 *
	 * @param string $widget_type Widget name.
	 * @return bool
	 */
	private static function has_sample_marker( $widget_type ) {
		$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget_type );
		return $widget && null !== $widget->get_controls( 'sample_content' );
	}

	/* Pages --------------------------------------------------------------------- */

	/**
	 * The home page of a site type.
	 *
	 * @param array $state Setup state.
	 * @return array[]
	 */
	private static function home_sections( array $state ) {
		if ( 'news' === $state['type'] ) {
			return self::news_sections( in_array( 'newspaper', ARNSMESU_Setup_Wizard_Store::features_on( $state ), true ) );
		}
		$store    = 'store' === $state['type'];
		$contact  = self::page_url( 'contact' );
		$shop     = $store && function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : '';
		$sections = array(
			self::container(
				array(
					self::heading(
						$store ? __( 'Welcome to our store', 'arn-smart-site-utilities-for-elementor' ) : __( 'Clear solutions for your business', 'arn-smart-site-utilities-for-elementor' ),
						$store ? __( 'Discover our latest products, chosen with care and delivered to your door.', 'arn-smart-site-utilities-for-elementor' ) : __( 'Introduce your company with a short and confident message.', 'arn-smart-site-utilities-for-elementor' ),
						'h1',
						$store ? array( __( 'Shop now', 'arn-smart-site-utilities-for-elementor' ), $shop ) : array( __( 'Contact us', 'arn-smart-site-utilities-for-elementor' ), $contact )
					),
				)
			),
		);
		if ( $store ) {
			$sections[] = self::container(
				array(
					self::heading( __( 'Featured products', 'arn-smart-site-utilities-for-elementor' ) ),
					self::widget(
						'shortcode',
						array(
							'shortcode' => '[products limit="8" columns="4" orderby="date" order="DESC"]',
						)
					),
				)
			);
			$sections[] = self::container(
				array(
					self::features(
						array(
							array( __( 'Fast delivery', 'arn-smart-site-utilities-for-elementor' ), __( 'Orders leave our store quickly and are tracked to your door.', 'arn-smart-site-utilities-for-elementor' ) ),
							array( __( 'Easy returns', 'arn-smart-site-utilities-for-elementor' ), __( 'Changed your mind? Send it back and we will sort it out.', 'arn-smart-site-utilities-for-elementor' ) ),
							array( __( 'Secure payment', 'arn-smart-site-utilities-for-elementor' ), __( 'Pay safely with the payment methods you trust.', 'arn-smart-site-utilities-for-elementor' ) ),
						)
					),
				)
			);
		} else {
			$sections[] = self::container(
				array(
					self::heading( __( 'What we do', 'arn-smart-site-utilities-for-elementor' ), __( 'Services built around your goals.', 'arn-smart-site-utilities-for-elementor' ) ),
					self::features( self::service_items() ),
				)
			);
		}
		$sections[] = self::container(
			array(
				self::heading( __( 'What our clients say', 'arn-smart-site-utilities-for-elementor' ) ),
				self::testimonials(),
			)
		);
		if ( ! $store ) {
			$sections[] = self::container(
				array(
					self::widget(
						'arnsmesu-cta-container',
						array(
							'badge'       => '',
							'title'       => __( 'Ready to start your project?', 'arn-smart-site-utilities-for-elementor' ),
							'description' => __( 'Tell us what you need and we will get back to you within one working day.', 'arn-smart-site-utilities-for-elementor' ),
							'button_text' => __( 'Contact us', 'arn-smart-site-utilities-for-elementor' ),
							'button_link' => self::link( $contact ),
						)
					),
				)
			);
		}
		return $sections;
	}

	/**
	 * The news home page: the breaking news ticker and three news blocks in
	 * different layouts; the Content Grid while the news widgets are off.
	 *
	 * @param bool $news Whether the news widgets are on.
	 * @return array[]
	 */
	private static function news_sections( $news ) {
		if ( ! $news ) {
			return array(
				self::container(
					array(
						self::heading( __( 'Latest News', 'arn-smart-site-utilities-for-elementor' ) ),
						self::widget( 'arnsmesu-content-grid', array() ),
					)
				),
			);
		}
		$blocks = array(
			'lead-list' => __( 'Latest News', 'arn-smart-site-utilities-for-elementor' ),
			'lead-top'  => __( 'Featured', 'arn-smart-site-utilities-for-elementor' ),
			'grid'      => __( 'More Stories', 'arn-smart-site-utilities-for-elementor' ),
		);
		$first  = array( self::widget( 'arnsmesu-news-ticker', array() ) );
		$rest   = array();
		foreach ( $blocks as $layout => $title ) {
			$block = self::widget(
				'arnsmesu-news-blocks',
				array(
					'layout'       => $layout,
					'header_style' => 'underline',
					'header_title' => $title,
				)
			);
			if ( 'lead-list' === $layout ) {
				$first[] = $block;
			} else {
				$rest[] = self::container( array( $block ) );
			}
		}
		return array_merge( array( self::container( $first ) ), $rest );
	}

	/** About: the story, the team and a few numbers. */
	private static function about_sections() {
		return array(
			self::container(
				array(
					self::heading( __( 'Our story', 'arn-smart-site-utilities-for-elementor' ), '', 'h1' ),
					self::widget(
						'arnsmesu-smart-text-editor',
						array(
							'content' => '<p>' . esc_html__( 'Tell your visitors how you started, what you believe in and what makes your work different. A few honest sentences say more than a long list.', 'arn-smart-site-utilities-for-elementor' ) . '</p>',
						)
					),
				)
			),
			self::container(
				array(
					self::heading( __( 'Meet the team', 'arn-smart-site-utilities-for-elementor' ) ),
					self::team(),
				)
			),
			self::container(
				array(
					self::counters(),
				)
			),
		);
	}

	/** Services: the services, how the work goes and the common questions. */
	private static function services_sections() {
		return array(
			self::container(
				array(
					self::heading( __( 'Our services', 'arn-smart-site-utilities-for-elementor' ), __( 'Everything you need, in one place.', 'arn-smart-site-utilities-for-elementor' ), 'h1' ),
					self::features( self::service_items() ),
				)
			),
			self::container(
				array(
					self::heading( __( 'How we work', 'arn-smart-site-utilities-for-elementor' ) ),
					self::process(),
				)
			),
			self::container(
				array(
					self::heading( __( 'Frequently asked questions', 'arn-smart-site-utilities-for-elementor' ) ),
					self::faq( self::service_questions() ),
				)
			),
		);
	}

	/** FAQ: the common questions of a store. */
	private static function faq_sections() {
		return array(
			self::container(
				array(
					self::heading( __( 'Frequently asked questions', 'arn-smart-site-utilities-for-elementor' ), '', 'h1' ),
					self::faq(
						array(
							array( __( 'How long does delivery take?', 'arn-smart-site-utilities-for-elementor' ), __( 'Most orders arrive within a few working days. You get a message when your order is on its way.', 'arn-smart-site-utilities-for-elementor' ) ),
							array( __( 'Can I return a product?', 'arn-smart-site-utilities-for-elementor' ), __( 'Yes. Contact us within the return period and we will tell you how to send it back.', 'arn-smart-site-utilities-for-elementor' ) ),
							array( __( 'Which payment methods can I use?', 'arn-smart-site-utilities-for-elementor' ), __( 'The payment methods you see at the checkout; your payment details are handled securely.', 'arn-smart-site-utilities-for-elementor' ) ),
							array( __( 'How can I reach you?', 'arn-smart-site-utilities-for-elementor' ), __( 'Use the details on our contact page; we answer on working days.', 'arn-smart-site-utilities-for-elementor' ) ),
						)
					),
				)
			),
		);
	}

	/** Contact: the company details from Company Data and the opening hours. */
	private static function contact_sections() {
		return array(
			self::container(
				array(
					self::heading( __( 'Get in touch', 'arn-smart-site-utilities-for-elementor' ), __( 'We are here to help. Call, write or visit us.', 'arn-smart-site-utilities-for-elementor' ), 'h1' ),
					self::widget( 'arnsmesu-company-information', array() ),
				)
			),
			self::container(
				array(
					self::heading( __( 'Opening hours', 'arn-smart-site-utilities-for-elementor' ) ),
					self::widget( 'arnsmesu-business-hours', array() ),
				)
			),
		);
	}

	/* Widgets (public: the starter sections use them too) ---------------------- */

	/**
	 * ARN Advanced Heading with its main line only, an optional description and button.
	 *
	 * @param string $title       Heading.
	 * @param string $description Description, '' for none.
	 * @param string $tag         Heading tag.
	 * @param array  $button      Button text and address; no button when empty or without an address.
	 * @return array
	 */
	public static function heading( $title, $description = '', $tag = 'h2', array $button = array() ) {
		$settings = array(
			'show_eyebrow'     => '',
			'eyebrow'          => '',
			'before'           => $title,
			'highlight'        => '',
			'after'            => '',
			'tag'              => $tag,
			'show_description' => '' !== $description ? 'yes' : '',
			'description'      => $description,
			'align'            => 'center',
		);
		if ( isset( $button[0], $button[1] ) && '' !== $button[1] ) {
			$settings['show_button']  = 'yes';
			$settings['button_text']  = $button[0];
			$settings['button_link']  = self::link( $button[1] );
			$settings['button_align'] = 'center';
		}
		return self::widget( 'arnsmesu-advanced-heading', $settings );
	}

	/**
	 * ARN Feature Block with numbered items.
	 *
	 * @param array[] $items Each [title, description].
	 * @return array
	 */
	public static function features( array $items ) {
		$rows = array();
		foreach ( array_values( $items ) as $index => $item ) {
			$rows[] = array(
				'_id'         => \Elementor\Utils::generate_random_string(),
				'number'      => sprintf( '%02d', $index + 1 ),
				'title'       => $item[0],
				'description' => $item[1],
			);
		}
		return self::widget(
			'arnsmesu-feature-block',
			array(
				'items'   => $rows,
				'columns' => '3',
			)
		);
	}

	/** Three services for the business pages. */
	public static function service_items() {
		return array(
			array( __( 'Consulting', 'arn-smart-site-utilities-for-elementor' ), __( 'We listen first, then show you the clearest way to your goal.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Delivery', 'arn-smart-site-utilities-for-elementor' ), __( 'A plan with dates, and work that is done when we said it would be.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Support', 'arn-smart-site-utilities-for-elementor' ), __( 'One team that stays with you after the work is done.', 'arn-smart-site-utilities-for-elementor' ) ),
		);
	}

	/** Questions of the services page. */
	public static function service_questions() {
		return array(
			array( __( 'How do we start?', 'arn-smart-site-utilities-for-elementor' ), __( 'Send us a message or call us. We arrange a short talk about what you need.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'How long does a project take?', 'arn-smart-site-utilities-for-elementor' ), __( 'It depends on the work; you get a plan with dates before we begin.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'What does it cost?', 'arn-smart-site-utilities-for-elementor' ), __( 'You get a clear offer after our first talk, with no hidden costs.', 'arn-smart-site-utilities-for-elementor' ) ),
		);
	}

	/**
	 * ARN FAQ with these questions.
	 *
	 * @param array[] $items Each [question, answer].
	 * @return array
	 */
	public static function faq( array $items ) {
		$rows = array();
		foreach ( $items as $item ) {
			$rows[] = array(
				'_id'      => \Elementor\Utils::generate_random_string(),
				'question' => $item[0],
				'answer'   => $item[1],
			);
		}
		return self::widget( 'arnsmesu-faq', array( 'items' => $rows ) );
	}

	/** ARN Testimonials with three sample quotes and the plugin's sample avatars. */
	private static function testimonials() {
		$quotes = array(
			array( __( 'Clear answers, fair prices and work that was finished on time. We would choose them again.', 'arn-smart-site-utilities-for-elementor' ), 'avatar-h.svg' ),
			array( __( 'They listened to what we needed and kept us informed at every step.', 'arn-smart-site-utilities-for-elementor' ), 'avatar-d.svg' ),
			array( __( 'Friendly people who know their work. Everything went smoothly.', 'arn-smart-site-utilities-for-elementor' ), 'avatar-m.svg' ),
		);
		$rows   = array();
		foreach ( $quotes as $quote ) {
			$rows[] = array(
				'_id'    => \Elementor\Utils::generate_random_string(),
				'quote'  => $quote[0],
				'name'   => __( 'Client Name', 'arn-smart-site-utilities-for-elementor' ),
				'role'   => __( 'Customer', 'arn-smart-site-utilities-for-elementor' ),
				'photo'  => self::image( 'testimonials/' . $quote[1] ),
				'rating' => '5',
			);
		}
		return self::widget( 'arnsmesu-testimonials', array( 'items' => $rows ) );
	}

	/** ARN Team Members with three sample members and the plugin's sample portraits. */
	public static function team() {
		$rows = array();
		foreach ( array( 'nadia.svg', 'tomas.svg', 'priya.svg' ) as $photo ) {
			$rows[] = array(
				'_id'      => \Elementor\Utils::generate_random_string(),
				'name'     => __( 'Team Member', 'arn-smart-site-utilities-for-elementor' ),
				'role'     => __( 'Role in the team', 'arn-smart-site-utilities-for-elementor' ),
				'subtitle' => '',
				'photo'    => self::image( 'team-members/' . $photo ),
			);
		}
		return self::widget( 'arnsmesu-team-members', array( 'members' => $rows ) );
	}

	/** ARN Counter with three sample numbers. */
	private static function counters() {
		$numbers = array(
			array( 120, __( 'Projects delivered', 'arn-smart-site-utilities-for-elementor' ) ),
			array( 98, __( 'Client satisfaction (%)', 'arn-smart-site-utilities-for-elementor' ) ),
			array( 10, __( 'Years of experience', 'arn-smart-site-utilities-for-elementor' ) ),
		);
		$rows    = array();
		foreach ( $numbers as $number ) {
			$rows[] = array(
				'_id'          => \Elementor\Utils::generate_random_string(),
				'display_type' => 'animated',
				'end_value'    => $number[0],
				'title'        => $number[1],
			);
		}
		return self::widget( 'arnsmesu-counter', array( 'items' => $rows ) );
	}

	/** ARN Process / Timeline with three sample steps. */
	public static function process() {
		$steps = array(
			array( __( 'Talk', 'arn-smart-site-utilities-for-elementor' ), __( 'We learn about your goals and answer your questions.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Plan', 'arn-smart-site-utilities-for-elementor' ), __( 'You get a clear plan with dates and a price.', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Deliver', 'arn-smart-site-utilities-for-elementor' ), __( 'We do the work and stay in touch until it is done.', 'arn-smart-site-utilities-for-elementor' ) ),
		);
		$rows  = array();
		foreach ( array_values( $steps ) as $index => $step ) {
			$rows[] = array(
				'_id'         => \Elementor\Utils::generate_random_string(),
				'title'       => $step[0],
				'subtitle'    => '',
				'label'       => sprintf( '%02d', $index + 1 ),
				'description' => $step[1],
			);
		}
		return self::widget(
			'arnsmesu-process-timeline',
			array(
				'section_title' => '',
				'steps'         => $rows,
			)
		);
	}

	/* Helpers (public: the section builders of a site type use them too) -------- */

	/** The address of a page an earlier step of this apply made or used, '' when there is none. */
	public static function page_url( $key ) {
		$page_id = self::existing( $key );
		return $page_id ? (string) get_permalink( $page_id ) : '';
	}

	/** An Elementor link setting. */
	public static function link( $url ) {
		return array(
			'url'         => (string) $url,
			'is_external' => '',
			'nofollow'    => '',
		);
	}

	/** An Elementor image setting for a sample image of this plugin (assets/img/demo). */
	public static function image( $file ) {
		return array(
			'url' => ARNSMESU_URL . 'assets/img/demo/' . $file,
			'id'  => '',
		);
	}

	/** A boxed section container. */
	public static function container( array $elements ) {
		return array(
			'id'       => '',
			'elType'   => 'container',
			'isInner'  => false,
			'settings' => array(
				'html_tag'       => 'section',
				'content_width'  => 'boxed',
				'flex_direction' => 'column',
				'flex_gap'       => array(
					'column'   => '32',
					'row'      => '32',
					'isLinked' => true,
					'unit'     => 'px',
				),
				'padding'        => array(
					'unit'     => 'px',
					'top'      => '64',
					'right'    => '24',
					'bottom'   => '64',
					'left'     => '24',
					'isLinked' => false,
				),
				'padding_mobile' => array(
					'unit'     => 'px',
					'top'      => '40',
					'right'    => '16',
					'bottom'   => '40',
					'left'     => '16',
					'isLinked' => false,
				),
			),
			'elements' => $elements,
		);
	}

	/** A widget element of this type with these settings (elements() gives it a new ID). */
	public static function widget( $type, array $settings ) {
		return array(
			'id'         => '',
			'elType'     => 'widget',
			'widgetType' => $type,
			'settings'   => $settings,
			'elements'   => array(),
		);
	}
}
