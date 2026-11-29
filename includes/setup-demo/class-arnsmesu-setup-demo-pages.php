<?php
/**
 * Setup wizard demos (VDX-F-072 b): the pages of a demo, made from the pages of its install
 * data (ARNSMESU_Setup_Demo_Data) with the widgets of this plugin, as the wizard's sample
 * pages are (ARNSMESU_Setup_Wizard_Pages: boxed Elementor containers, "Elementor Full Width"
 * with the theme header and footer). The demo step "pages" (ARNSMESU_Setup_Demo) calls
 * run( $context ) after the records and media steps.
 *
 * - Each section names the widgets it is built with ("free_source"): one widget of this
 *   plugin or several joined by " + " (an image, a heading and a list, say), the writer's
 *   widgets for a "new:" part (writer "parts"; a part the writer does not give comes from a
 *   guest, ARNSMESU_Setup_Demo::guests()), ARN Form (ARNSMESU_Setup_Demo_Forms) or
 *   Elementor's text. The section's texts go into the widgets' own settings; a heading the
 *   widgets do not print themselves goes into an ARN Advanced Heading above them, and a button
 *   no widget takes becomes an ARN Button below them. Every intro heading a widget has of its
 *   own is set empty, so no sample text of a widget shows. The writer's "sections" may change
 *   each built section or add to it. The first title of a page is its only h1.
 * - A page whose "requires" the site does not meet (ARNSMESU_Setup_Demo::unmet(): WooCommerce
 *   off, a site module or its writer missing) is left out, and so are its menu items (one note
 *   names the pages of each first unmet key).
 * - A published page with the same slug that this demo did not make is used as it is. A page
 *   this demo made is found again by its key (meta _arnsmesu_demo_key =
 *   "<demo id>:page:<page key>") and is never written again: a second run makes nothing new
 *   and edits stay.
 * - Images: an image the media step has imported (ARNSMESU_Setup_Demo::image_for()) goes into
 *   its widget as an attachment (width, height and alternative text from WordPress). Without
 *   it the image slot stays empty: an ARN Responsive Image is hidden as well, a hero slide and
 *   a card show no image, so the heading of the hero is the largest element and no image is
 *   requested; refresh_images() puts the image in when the pack comes later, only where the
 *   slot is still empty.
 * - The "Example: edit before publishing" notice goes above the first section of a page whose
 *   text or form carries a sample promise named in the demo's user decisions.
 * - The page marked front_page becomes the front page while the site shows its latest posts
 *   there (as the wizard's Home), with the old values kept for Undo setup.
 * - Menus (ARNSMESU_Setup_Demo_Menus), then the writer's "after_pages" and its guests'
 *   "guest" ( 'pages', $context ).
 *
 * Every page is remembered as "demo_pages" (Undo setup moves it to the Trash).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Demo_Pages {

	/** Page meta: Elementor element ID => array( slot path => image ID ) of each image placeholder. */
	const IMAGES_META = '_arnsmesu_demo_images';

	/** Setting that names a widget's placeholders while a page is built (removed before saving). */
	const IMAGE_MARK = '_arnsmesu_demo_placeholder';

	/** Elementor's full width page template: the theme header and footer, no page title. */
	const PAGE_TEMPLATE = 'elementor_header_footer';

	/** Elementor's responsive visibility of a hidden placeholder. */
	const HIDDEN = array(
		'hide_desktop' => 'hidden-desktop',
		'hide_tablet'  => 'hidden-tablet',
		'hide_mobile'  => 'hidden-mobile',
	);

	/** Sample promises the user decisions name by topic (besides the quoted texts). */
	const NOTICE_TOPICS = array( 'calculator', 'refund', 'care plan' );

	/** Words a button text and a link name share without meaning the same place. */
	const STOP_WORDS = array( 'see', 'all', 'our', 'the', 'and', 'for', 'your', 'you', 'with', 'more', 'get', 'now', 'here', 'this', 'that', 'from', 'read', 'open', 'view', 'meet' );

	/** Widgets that print the section heading themselves (no ARN Advanced Heading above them). */
	const TITLED_WIDGETS = array( 'arnsmesu-hero-slider', 'arnsmesu-cta-container', 'arnsmesu-advanced-heading' );

	/** Filter of the query a link of the demo adds to its address (link_query()). */
	const LINK_QUERY_FILTER = 'arnsmesu/setup_demo/link_query';

	/** Widgets of this plugin a section is built with => their builder method. */
	const BUILDERS = array(
		'arnsmesu-advanced-heading'    => 'heading_widget',
		'arnsmesu-hero-slider'         => 'hero',
		'arnsmesu-feature-block'       => 'features',
		'arnsmesu-process-timeline'    => 'process',
		'arnsmesu-faq'                 => 'faq',
		'arnsmesu-cta-container'       => 'cta',
		'arnsmesu-contact-cards'       => 'contact_cards',
		'arnsmesu-content-grid'        => 'content_grid',
		'arnsmesu-team-members'        => 'team',
		'arnsmesu-pricing-table'       => 'pricing',
		'arnsmesu-get-in-touch'        => 'get_in_touch',
		'arnsmesu-business-hours'      => 'business_hours',
		'arnsmesu-company-information' => 'company_information',
		'arnsmesu-responsive-image'    => 'responsive_image',
		'arnsmesu-list-block'          => 'list_block',
		'arnsmesu-smart-text-editor'   => 'smart_text',
	);

	/** @var array<string,bool> Widget type => whether it has the sample content marker. */
	private static $sample_markers = array();

	/**
	 * Demo step "pages": the pages and menus of a demo.
	 *
	 * @param array $context ARNSMESU_Setup_Demo::context().
	 * @return array{label:string,notes:string[]}|WP_Error
	 */
	public static function run( array $context ) {
		$context['data']['pages'] = isset( $context['data']['pages'] ) && is_array( $context['data']['pages'] ) ? $context['data']['pages'] : array();
		$reason                   = ARNSMESU_Setup_Wizard_Pages::unavailable_reason();
		if ( '' !== $reason ) {
			return array(
				'label' => __( 'No demo pages were made.', 'arn-smart-site-utilities-for-elementor' ),
				'notes' => array( $reason ),
			);
		}
		// Every widget is registered before the first one is looked up (the module's widgets too).
		\Elementor\Plugin::$instance->widgets_manager->get_widget_types();

		$context = self::context( $context );
		$created = self::make_pages( $context );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		$context['links'] = self::link_targets( $context );
		self::fill_pages( $context );
		self::front_page( $context );
		ARNSMESU_Setup_Demo_Menus::run( $context );
		ARNSMESU_Setup_Demo::call( $context['writer'], 'after_pages', array( $context ) );
		$guests = ARNSMESU_Setup_Demo::call_guests( 'pages', $context );
		if ( is_wp_error( $guests ) ) {
			return $guests;
		}

		return array(
			/* translators: %d: number of pages. */
			'label' => sprintf( _n( '%d demo page made.', '%d demo pages made.', $created, 'arn-smart-site-utilities-for-elementor' ), $created ),
			'notes' => array_values( array_unique( $context['notes'] ) ),
		);
	}

	/**
	 * Put the images that arrived after the pages were made (a pack imported later) into their
	 * placeholders, where the slot is still empty. For the media import.
	 *
	 * @param string $demo_id Demo ID.
	 * @return int Images put in.
	 */
	public static function refresh_images( $demo_id ) {
		$data   = ARNSMESU_Setup_Demo_Data::get( $demo_id );
		$images = ARNSMESU_Setup_Demo_Data::images( $data );
		$filled = 0;
		foreach ( isset( $data['pages'] ) ? (array) $data['pages'] : array() as $page ) {
			if ( ! is_array( $page ) || empty( $page['key'] ) ) {
				continue;
			}
			$page_id = ARNSMESU_Setup_Demo::post_id_for( $demo_id, 'page:' . sanitize_key( (string) $page['key'] ) );
			$waiting = $page_id ? get_post_meta( $page_id, self::IMAGES_META, true ) : array();
			if ( ! $waiting || ! is_array( $waiting ) ) {
				continue;
			}
			$elements = json_decode( (string) get_post_meta( $page_id, '_elementor_data', true ), true );
			if ( ! is_array( $elements ) ) {
				continue;
			}
			$count    = 0;
			$elements = self::fill_placeholders( $elements, $waiting, $images, $count );
			if ( $count ) {
				$filled += $count;
				update_post_meta( $page_id, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
				delete_post_meta( $page_id, '_elementor_css' );
			}
			if ( $waiting ) {
				update_post_meta( $page_id, self::IMAGES_META, $waiting );
			} else {
				delete_post_meta( $page_id, self::IMAGES_META );
			}
		}
		return $filled;
	}

	/* Context ------------------------------------------------------------------------------ */

	/**
	 * What every part of a run needs: the step context (demo, install data), the data by ID
	 * and what was made. Writer callbacks of this step get it.
	 *
	 * @param array $context ARNSMESU_Setup_Demo::context().
	 * @return array
	 */
	private static function context( array $context ) {
		$data  = $context['data'];
		$types = array();
		foreach ( isset( $data['content_model']['types'] ) ? (array) $data['content_model']['types'] : array() as $type ) {
			if ( is_array( $type ) && ! empty( $type['key'] ) ) {
				$types[ (string) $type['key'] ] = $type;
			}
		}
		$taxonomies = array();
		foreach ( isset( $data['content_model']['taxonomies'] ) ? (array) $data['content_model']['taxonomies'] : array() as $taxonomy ) {
			if ( is_array( $taxonomy ) && ! empty( $taxonomy['key'] ) ) {
				$taxonomies[ (string) $taxonomy['key'] ] = $taxonomy;
			}
		}
		$forms = array();
		foreach ( isset( $data['forms'] ) ? (array) $data['forms'] : array() as $form ) {
			if ( is_array( $form ) && ! empty( $form['id'] ) ) {
				$forms[ (string) $form['id'] ] = $form;
			}
		}

		return array_merge(
			$context,
			array(
				'types'      => $types,
				'taxonomies' => $taxonomies,
				'forms'      => $forms,
				'images'     => ARNSMESU_Setup_Demo_Data::images( $data ),
				'notice'     => self::notice_rules( $data ),
				'anchors'    => ARNSMESU_Setup_Demo_Menus::anchors( $data ),
				'pages'      => array(),
				'made'       => array(),
				'titles'     => array(),
				'skipped'    => array(),
				'links'      => array(),
				'page'       => '',
				'first'      => false,
				'notes'      => array(),
			)
		);
	}

	/* Pages ---------------------------------------------------------------------------------- */

	/**
	 * Find or make the post of every page (the content comes later, when every page has its
	 * address); a page whose requirements the site does not meet goes into "skipped" (one note
	 * names the pages of each first unmet key). Returns the number of pages made.
	 *
	 * @param array $context Run context.
	 * @return int|WP_Error
	 */
	private static function make_pages( array &$context ) {
		$created = 0;
		$needs   = array();
		foreach ( $context['data']['pages'] as $page ) {
			if ( ! is_array( $page ) || empty( $page['key'] ) ) {
				continue;
			}
			$key   = sanitize_key( (string) $page['key'] );
			$title = isset( $page['title'] ) ? (string) $page['title'] : $key;
			$slug  = sanitize_title( isset( $page['slug'] ) ? (string) $page['slug'] : $key );
			$unmet = ARNSMESU_Setup_Demo::unmet( $page );
			if ( $unmet ) {
				$context['skipped'][ $key ] = $title;
				$needs[ $unmet[0] ][]       = $title;
				continue;
			}

			$context['titles'][ $key ] = $title;
			$own                       = ARNSMESU_Setup_Demo::post_id_for( $context['demo'], 'page:' . $key );
			if ( $own ) {
				$context['pages'][ $key ] = $own;
				// A page of a run that stopped before its content was written gets it now.
				if ( '' === (string) get_post_meta( $own, '_elementor_data', true ) ) {
					$context['made'][ $key ] = $own;
				}
				continue;
			}
			$existing = get_page_by_path( $slug, OBJECT, 'page' );
			if ( $existing instanceof WP_Post && 'publish' === $existing->post_status ) {
				$context['pages'][ $key ] = (int) $existing->ID;
				/* translators: %s: page title. */
				$context['notes'][] = sprintf( __( 'The site already has the page "%s"; it was used as it is.', 'arn-smart-site-utilities-for-elementor' ), get_the_title( $existing ) );
				continue;
			}
			$page_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => $title,
						'post_name'    => $slug,
						'post_content' => '',
					)
				),
				true
			);
			if ( is_wp_error( $page_id ) ) {
				return $page_id;
			}
			ARNSMESU_Setup_Demo::remember( ARNSMESU_Setup_Demo::KIND_PAGES, $page_id );
			ARNSMESU_Setup_Demo::set_key( $page_id, $context['demo'], 'page:' . $key );
			$context['pages'][ $key ] = (int) $page_id;
			$context['made'][ $key ]  = (int) $page_id;
			++$created;
		}
		foreach ( $needs as $need => $titles ) {
			if ( 'woocommerce' === $need ) {
				/* translators: %s: page titles. */
				$context['notes'][] = sprintf( __( 'WooCommerce is not active, so these shop pages and their menu items were left out: %s.', 'arn-smart-site-utilities-for-elementor' ), implode( ', ', $titles ) );
			} else {
				/* translators: 1: requirement of the pages in the demo data (a module key of the plugin such as "dining"), 2: page titles. */
				$context['notes'][] = sprintf( __( 'These pages need "%1$s", which this copy of the plugin does not have, so they and their menu items were left out: %2$s.', 'arn-smart-site-utilities-for-elementor' ), $need, implode( ', ', $titles ) );
			}
		}
		return $created;
	}

	/**
	 * Write the Elementor content of the pages made in this run.
	 *
	 * @param array $context Run context.
	 * @return void
	 */
	private static function fill_pages( array &$context ) {
		foreach ( $context['data']['pages'] as $page ) {
			$key = is_array( $page ) && ! empty( $page['key'] ) ? sanitize_key( (string) $page['key'] ) : '';
			if ( '' === $key || ! isset( $context['made'][ $key ] ) ) {
				continue;
			}
			$page_id  = $context['made'][ $key ];
			$images   = array();
			$elements = self::finalize( self::page_elements( $page, $key, $context ), $images );
			update_post_meta( $page_id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $page_id, '_elementor_template_type', 'wp-page' );
			update_post_meta( $page_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '' );
			update_post_meta( $page_id, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
			update_post_meta( $page_id, '_wp_page_template', self::PAGE_TEMPLATE );
			if ( $images ) {
				update_post_meta( $page_id, self::IMAGES_META, $images );
			}
		}
	}

	/**
	 * The sections of one page, with the example notice and the menu anchors, each through the
	 * writer's "sections", and one h1.
	 *
	 * @param array  $page    Plan page.
	 * @param string $key     Page key.
	 * @param array  $context Run context.
	 * @return array Elementor elements.
	 */
	private static function page_elements( array $page, $key, array &$context ) {
		$elements         = array();
		$notice           = false;
		$context['page']  = $key;
		$context['first'] = true;
		foreach ( isset( $page['sections'] ) ? (array) $page['sections'] : array() as $section ) {
			if ( ! is_array( $section ) || empty( $section['free_source'] ) || ! is_string( $section['free_source'] ) ) {
				continue;
			}
			$built = self::section( $section, $key, $context );
			if ( ! $built ) {
				continue;
			}
			$context['first'] = false;
			if ( ! $notice && self::needs_notice( $section, $context ) ) {
				array_unshift( $built[0]['elements'], self::notice() );
				$notice = true;
			}
			$heading = isset( $section['texts']['heading'] ) && is_string( $section['texts']['heading'] ) ? sanitize_title( $section['texts']['heading'] ) : '';
			if ( '' !== $heading && isset( $context['anchors'][ $key ] ) && in_array( $heading, $context['anchors'][ $key ], true ) ) {
				$built[0]['settings']['_element_id'] = $heading;
			}
			$own = ARNSMESU_Setup_Demo::call( $context['writer'], 'sections', array( $built, $section, $context ) );
			foreach ( is_array( $own ) ? $own : $built as $container ) {
				$elements[] = $container;
			}
		}
		return self::one_h1( $elements, $context['titles'][ $key ] );
	}

	/**
	 * The containers of one section, array() when it cannot be built here.
	 *
	 * @param array  $section Plan section.
	 * @param string $key     Page key.
	 * @param array  $context Run context.
	 * @return array[]
	 */
	private static function section( array $section, $key, array &$context ) {
		$source = trim( (string) $section['free_source'] );
		$texts  = isset( $section['texts'] ) && is_array( $section['texts'] ) ? $section['texts'] : array();
		if ( 0 === strpos( $source, 'new:' ) ) {
			return self::module_section( substr( $source, 4 ), $section, $texts, $key, $context );
		}
		$widgets = array();
		foreach ( explode( '+', $source ) as $part ) {
			$part = trim( $part );
			if ( 0 === strpos( $part, 'widget:' ) ) {
				$widgets[] = substr( $part, 7 );
			}
		}
		if ( array( 'arnsmesu-form' ) === $widgets ) {
			return self::form_section( $section, $texts, $context );
		}
		if ( array( 'text-editor' ) === $widgets ) {
			return self::text_section( $texts, $key, $context );
		}
		return self::widgets_section( $widgets, $section, $texts, $key, $context );
	}

	/**
	 * Home becomes the front page while the site shows its latest posts there; Undo setup puts
	 * the old values back.
	 *
	 * @param array $context Run context.
	 * @return void
	 */
	private static function front_page( array $context ) {
		foreach ( $context['data']['pages'] as $page ) {
			if ( ! is_array( $page ) || empty( $page['front_page'] ) || empty( $page['key'] ) ) {
				continue;
			}
			$key = sanitize_key( (string) $page['key'] );
			if ( empty( $context['pages'][ $key ] ) || 'page' === get_option( 'show_on_front' ) ) {
				return;
			}
			$backup = ARNSMESU_Setup_Wizard_Store::backup();
			if ( $backup ) {
				$backup['front'] = 1;
				ARNSMESU_Setup_Wizard_Store::save_backup( $backup );
			}
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $context['pages'][ $key ] );
			return;
		}
	}

	/* Sections of this plugin's widgets ---------------------------------------------------- */

	/**
	 * A section of widgets of this plugin (BUILDERS), in the order the data names them, with
	 * an ARN Advanced Heading above them when none of them prints the section heading and an
	 * ARN Button below them for a button no widget takes.
	 *
	 * @param string[] $widgets Widget names.
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string   $key     Page key.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function widgets_section( array $widgets, array $section, array $texts, $key, array &$context ) {
		$built = array();
		$used  = array();
		foreach ( $widgets as $name ) {
			if ( ! isset( self::BUILDERS[ $name ] ) || ! self::widget_exists( $name ) ) {
				/* translators: 1: page title, 2: Elementor widget name. */
				$context['notes'][] = sprintf( __( '%1$s: the widget "%2$s" is not available and was left out.', 'arn-smart-site-utilities-for-elementor' ), $context['titles'][ $key ], $name );
				continue;
			}
			$method = self::BUILDERS[ $name ];
			foreach ( self::$method( $section, $texts, $used, $context ) as $widget ) {
				$built[] = $widget;
			}
		}
		if ( ! $built ) {
			return array();
		}
		$elements = array();
		if ( ! array_intersect( $widgets, self::TITLED_WIDGETS ) ) {
			$heading = self::section_heading( $texts, $used );
			if ( $heading ) {
				$elements[] = $heading;
			}
		}
		$elements = array_merge( $elements, $built );
		if ( ! empty( $texts['button'] ) && ! in_array( 'button', $used, true ) ) {
			$url = self::link( (string) $texts['button'], $context );
			if ( '' !== $url ) {
				$elements[] = self::button( (string) $texts['button'], $url, 'outline' );
			}
		}
		return array( self::container( $elements ) );
	}

	/**
	 * The section heading as an ARN Advanced Heading (heading, eyebrow and description texts
	 * no widget took), null when there is none.
	 *
	 * @param array    $texts Plan texts.
	 * @param string[] $used  Text keys the widgets took.
	 * @return array|null
	 */
	private static function section_heading( array $texts, array $used ) {
		$heading     = isset( $texts['heading'] ) && ! in_array( 'heading', $used, true ) ? (string) $texts['heading'] : '';
		$eyebrow     = isset( $texts['eyebrow'] ) && ! in_array( 'eyebrow', $used, true ) ? (string) $texts['eyebrow'] : '';
		$description = isset( $texts['description'] ) && ! in_array( 'description', $used, true ) ? (string) $texts['description'] : '';
		if ( '' === $heading && '' === $eyebrow && '' === $description ) {
			return null;
		}
		return self::widget( 'arnsmesu-advanced-heading', self::heading_settings( $heading, $eyebrow, $description ) );
	}

	/**
	 * ARN Advanced Heading settings: the main line only, an optional eyebrow and description.
	 *
	 * @param string $title       Heading.
	 * @param string $eyebrow     Upper line, '' for none.
	 * @param string $description Description, '' for none.
	 * @return array
	 */
	private static function heading_settings( $title, $eyebrow = '', $description = '' ) {
		return array(
			'show_title'       => '' !== (string) $title ? 'yes' : '',
			'show_eyebrow'     => '' !== (string) $eyebrow ? 'yes' : '',
			'eyebrow'          => (string) $eyebrow,
			'before'           => (string) $title,
			'highlight'        => '',
			'after'            => '',
			'tag'              => 'h2',
			'show_description' => '' !== (string) $description ? 'yes' : '',
			'description'      => (string) $description,
			'align'            => 'center',
		);
	}

	/**
	 * ARN Advanced Heading of an image-and-text section: heading, eyebrow, description and the
	 * button.
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function heading_widget( array $section, array $texts, array &$used, array &$context ) {
		$settings          = self::heading_settings( self::text_of( $texts, 'heading' ), self::text_of( $texts, 'eyebrow' ), self::text_of( $texts, 'description' ) );
		$settings['align'] = 'left';
		$url               = isset( $texts['button'] ) ? self::link( (string) $texts['button'], $context ) : '';
		if ( '' !== $url ) {
			$settings['show_button'] = 'yes';
			$settings['button_text'] = (string) $texts['button'];
			$settings['button_link'] = self::url_control( $url );
		}
		$used = array_merge( $used, array( 'heading', 'eyebrow', 'description', 'button' ) );
		return array( self::widget( 'arnsmesu-advanced-heading', $settings ) );
	}

	/**
	 * ARN Hero Slider with one slide: the heading (h2 until one_h1() makes the page's first
	 * title the h1), the eyebrow, the description, two buttons and the image (a placeholder
	 * until the pack arrives).
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function hero( array $section, array $texts, array &$used, array &$context ) {
		$first      = self::text_of( $texts, 'button' );
		$second     = self::text_of( $texts, 'second_button' );
		$first_url  = self::link( $first, $context );
		$second_url = self::link( $second, $context );
		// A "Call" button without the owner's phone is left out.
		if ( '' === $first_url && self::is_call( $first ) ) {
			$first = '';
		}
		if ( '' === $second_url && self::is_call( $second ) ) {
			$second = '';
		}
		$slide = array(
			'_id'              => substr( md5( 'hero' . wp_json_encode( $texts ) ), 0, 7 ),
			'title'            => self::text_of( $texts, 'heading' ),
			'subtitle'         => self::text_of( $texts, 'eyebrow' ),
			'description'      => self::text_of( $texts, 'description' ),
			'button_show'      => '' !== $first ? 'yes' : '',
			'button_text'      => $first,
			'button_link'      => self::url_control( $first_url ),
			'button_2_show'    => '' !== $second ? 'yes' : '',
			'button_2_text'    => $second,
			'button_2_link'    => self::url_control( $second_url ),
			'content_position' => 'left',
			'desktop_image'    => self::empty_media(),
		);
		$marks  = array();
		$image  = self::text_of( $section, 'image' );
		$image  = '' !== $image ? $image : self::text_of( $section, 'background_image' );
		if ( '' !== $image ) {
			$attachment = self::attachment( $image );
			if ( $attachment ) {
				$slide['desktop_image'] = self::media( $attachment, $image, $context );
			} else {
				$marks['slides.0.desktop_image'] = $image;
			}
		}
		$used     = array_merge( $used, array( 'heading', 'eyebrow', 'description', 'button', 'second_button' ) );
		$settings = array(
			'slides'          => array( $slide ),
			'first_title_tag' => 'h2',
			'autoplay'        => '',
		);
		if ( $marks ) {
			$settings[ self::IMAGE_MARK ] = $marks;
		}
		return array( self::widget( 'arnsmesu-hero-slider', $settings ) );
	}

	/**
	 * ARN Feature Block: one numbered card per plan card or item; a card with a button that
	 * leads somewhere on the site links there.
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function features( array $section, array $texts, array &$used, array &$context ) {
		$items   = isset( $texts['cards'] ) && is_array( $texts['cards'] ) ? $texts['cards'] : ( isset( $texts['items'] ) && is_array( $texts['items'] ) ? $texts['items'] : array() );
		$buttons = false;
		$rows    = self::rows(
			$items,
			static function ( $item, $index ) use ( &$context, &$buttons ) {
				$button = self::item_text( $item, array( 'button' ) );
				$url    = '' !== $button ? self::link( $button, $context ) : '';
				$row    = array(
					'number'       => sprintf( '%02d', $index + 1 ),
					'title'        => self::item_text( $item, array( 'title', 'name' ) ),
					'description'  => self::item_text( $item, array( 'text', 'description' ) ),
					'link'         => self::url_control( $url ),
					'button_label' => '' !== $url ? $button : '',
				);
				$buttons = $buttons || '' !== $url;
				return $row;
			}
		);
		$count = count( $rows );
		return array(
			self::widget(
				'arnsmesu-feature-block',
				array(
					'items'       => $rows,
					'columns'     => 0 === $count % 2 && $count < 6 ? '2' : '3',
					'show_button' => $buttons ? 'yes' : '',
				)
			),
		);
	}

	/**
	 * ARN Process / Timeline with the plan's steps (its own intro heading empty).
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function process( array $section, array $texts, array &$used, array &$context ) {
		$steps = self::rows(
			isset( $texts['steps'] ) && is_array( $texts['steps'] ) ? $texts['steps'] : array(),
			static function ( $item, $index ) {
				return array(
					'title'       => self::item_text( $item, array( 'title', 'name' ) ),
					'subtitle'    => '',
					'label'       => sprintf( '%02d', $index + 1 ),
					'description' => self::item_text( $item, array( 'text', 'description' ) ),
				);
			}
		);
		return array( self::widget( 'arnsmesu-process-timeline', array_merge( self::no_intro(), array( 'steps' => $steps ) ) ) );
	}

	/**
	 * ARN FAQ with the plan's questions.
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function faq( array $section, array $texts, array &$used, array &$context ) {
		$items = self::rows(
			isset( $texts['items'] ) && is_array( $texts['items'] ) ? $texts['items'] : array(),
			static function ( $item ) {
				return array(
					'question' => self::item_text( $item, array( 'q', 'question', 'title' ) ),
					'answer'   => self::item_text( $item, array( 'a', 'answer', 'text' ) ),
				);
			}
		);
		return array( self::widget( 'arnsmesu-faq', array( 'items' => $items ) ) );
	}

	/**
	 * ARN CTA: badge, title, description and up to two buttons.
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function cta( array $section, array $texts, array &$used, array &$context ) {
		$title  = self::text_of( $texts, 'title' );
		$title  = '' !== $title ? $title : self::text_of( $texts, 'heading' );
		$button = self::text_of( $texts, 'button_text' );
		$button = '' !== $button ? $button : self::text_of( $texts, 'button' );
		$second = self::text_of( $texts, 'second_button_text' );
		$second = '' !== $second ? $second : self::text_of( $texts, 'second_button' );
		$url    = self::link( $button, $context );
		$url_2  = self::link( $second, $context );
		$used   = array_merge( $used, array( 'title', 'heading', 'description', 'badge', 'button', 'button_text', 'second_button', 'second_button_text' ) );
		return array(
			self::widget(
				'arnsmesu-cta-container',
				array(
					'badge'              => self::text_of( $texts, 'badge' ),
					'title'              => $title,
					'title_tag'          => 'h2',
					'description'        => self::text_of( $texts, 'description' ),
					'button_text'        => '' !== $url ? $button : '',
					'button_link'        => self::url_control( $url ),
					'second_button'      => '' !== $url_2 ? 'yes' : '',
					'second_button_text' => '' !== $url_2 ? $second : '',
					'second_button_link' => self::url_control( $url_2 ),
				)
			),
		);
	}

	/**
	 * ARN Contact Cards: one card per plan card, each with its own image slot (none of the
	 * widget's sample images).
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function contact_cards( array $section, array $texts, array &$used, array &$context ) {
		$cards = array_values( isset( $texts['cards'] ) && is_array( $texts['cards'] ) ? $texts['cards'] : array() );
		$marks = array();
		$rows  = array();
		foreach ( $cards as $index => $card ) {
			$row   = array(
				'_id'         => substr( md5( 'card' . $index . wp_json_encode( $card ) ), 0, 7 ),
				'title'       => self::item_text( $card, array( 'title', 'name' ) ),
				'subtitle'    => self::item_text( $card, array( 'subtitle', 'role' ) ),
				'description' => self::item_text( $card, array( 'description', 'text' ) ),
				'phone'       => self::item_text( $card, array( 'phone' ) ),
				'email'       => self::item_text( $card, array( 'email' ) ),
				'address'     => self::item_text( $card, array( 'address' ) ),
				'hours'       => self::item_text( $card, array( 'hours' ) ),
				'button_text' => '',
				'image'       => self::empty_media(),
			);
			$image = self::item_text( $card, array( 'image' ) );
			if ( '' !== $image ) {
				$attachment = self::attachment( $image );
				if ( $attachment ) {
					$row['image'] = self::media( $attachment, $image, $context );
				} else {
					$marks[ 'cards.' . $index . '.image' ] = $image;
				}
			}
			$rows[] = $row;
		}
		$settings = array_merge( self::no_intro(), array( 'cards' => $rows ) );
		if ( $marks ) {
			$settings[ self::IMAGE_MARK ] = $marks;
		}
		return array( self::widget( 'arnsmesu-contact-cards', $settings ) );
	}

	/**
	 * ARN Post / Content Grid of a content type of the demo (services, finished work).
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function content_grid( array $section, array $texts, array &$used, array &$context ) {
		$plan  = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
		$type  = self::post_type_of( $plan, $context );
		$count = ! empty( $plan['ids'] ) && is_array( $plan['ids'] ) ? count( $plan['ids'] ) : ( isset( $plan['per_page'] ) ? (int) $plan['per_page'] : 6 );
		return array(
			self::widget(
				'arnsmesu-content-grid',
				array_merge(
					self::no_intro(),
					array(
						'post_type' => $type,
						'count'     => max( 1, min( ARNSMESU_Elementor_Content_Grid::MAX_ITEMS, $count ) ),
						'layout'    => isset( $plan['layout'] ) && 'list' === $plan['layout'] ? 'list' : 'cards',
						'excerpt'   => 'yes',
						'columns'   => '3',
					)
				)
			),
		);
	}

	/**
	 * ARN Team Members: the demo's posts of a content type (the agents), each with its name,
	 * its role field and its photo slot.
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function team( array $section, array $texts, array &$used, array &$context ) {
		$plan    = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
		$type    = self::post_type_of( $plan, $context );
		$limit   = isset( $plan['per_page'] ) ? max( 1, (int) $plan['per_page'] ) : 12;
		$members = array();
		$marks   = array();
		foreach ( isset( $context['data']['profiles'] ) ? (array) $context['data']['profiles'] : array() as $profile ) {
			if ( count( $members ) >= $limit || ! is_array( $profile ) || ! isset( $profile['id'], $profile['storage'] ) || 'cpt:' . $type !== $profile['storage'] ) {
				continue;
			}
			$post_id = (int) ARNSMESU_Setup_Demo::post_id_for( $context['demo'], (string) $profile['id'] );
			if ( $post_id < 1 ) {
				continue;
			}
			$fields = isset( $profile['fields'] ) && is_array( $profile['fields'] ) ? $profile['fields'] : array();
			$role   = '';
			foreach ( $fields as $field_key => $value ) {
				if ( '_role' === substr( (string) $field_key, -5 ) && is_scalar( $value ) ) {
					$role = (string) $value;
				}
			}
			$row   = array(
				'_id'          => substr( md5( 'member' . $profile['id'] ), 0, 7 ),
				'name'         => get_the_title( $post_id ),
				'role'         => $role,
				'subtitle'     => '',
				'profile_link' => self::url_control( (string) get_permalink( $post_id ) ),
				'photo'        => self::empty_media(),
			);
			$photo = isset( $profile['photo'] ) && is_string( $profile['photo'] ) ? $profile['photo'] : '';
			if ( '' !== $photo ) {
				$attachment = self::attachment( $photo );
				if ( $attachment ) {
					$row['photo'] = self::media( $attachment, $photo, $context );
				} else {
					$marks[ 'members.' . count( $members ) . '.photo' ] = $photo;
				}
			}
			$members[] = $row;
		}
		if ( ! $members ) {
			return array();
		}
		$settings = array_merge( self::no_intro(), array( 'members' => $members ) );
		if ( $marks ) {
			$settings[ self::IMAGE_MARK ] = $marks;
		}
		return array( self::widget( 'arnsmesu-team-members', $settings ) );
	}

	/**
	 * ARN Pricing Table with the plan's plans (price, period, one feature per line, a button
	 * that leads to its page).
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function pricing( array $section, array $texts, array &$used, array &$context ) {
		$currency = isset( $context['data']['demo']['currency'] ) ? strtoupper( (string) $context['data']['demo']['currency'] ) : 'USD';
		$plans    = self::rows(
			isset( $texts['plans'] ) && is_array( $texts['plans'] ) ? $texts['plans'] : array(),
			static function ( $plan ) use ( &$context ) {
				$button   = self::item_text( $plan, array( 'button' ) );
				$price    = self::item_text( $plan, array( 'price' ) );
				$features = is_array( $plan ) && isset( $plan['features'] ) ? (array) $plan['features'] : array();
				return array(
					'name'        => self::item_text( $plan, array( 'name' ) ),
					'subtitle'    => '',
					'description' => '',
					'monthly'     => $price,
					'yearly'      => $price,
					'period'      => self::item_text( $plan, array( 'period' ) ),
					'features'    => implode( "\n", array_map( 'strval', array_filter( $features, 'is_scalar' ) ) ),
					'button'      => $button,
					'badge'       => '',
					'link'        => self::url_control( '' !== $button ? self::link( $button, $context ) : '' ),
					'featured'    => '',
				);
			}
		);
		return array(
			self::widget(
				'arnsmesu-pricing-table',
				array_merge(
					self::no_intro(),
					array(
						'plans'    => $plans,
						'currency' => 'USD' === $currency ? '$' : $currency,
						'toggle'   => '',
					)
				)
			),
		);
	}

	/**
	 * ARN Get in Touch with the company's details (Company Data).
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function get_in_touch( array $section, array $texts, array &$used, array &$context ) {
		return array(
			self::widget(
				'arnsmesu-get-in-touch',
				array(
					'source'      => 'company',
					'upper_title' => '',
					'title'       => '',
				)
			),
		);
	}

	/**
	 * ARN Business Hours with the company's hours (Company Data).
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function business_hours( array $section, array $texts, array &$used, array &$context ) {
		return array(
			self::widget(
				'arnsmesu-business-hours',
				array(
					'source'      => 'company',
					'upper_title' => '',
					'title'       => '',
				)
			),
		);
	}

	/**
	 * ARN Company Information with its own rows of Company Data.
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function company_information( array $section, array $texts, array &$used, array &$context ) {
		return array( self::widget( 'arnsmesu-company-information', array() ) );
	}

	/**
	 * ARN Responsive Image of the section's image: the attachment, or an empty and hidden
	 * placeholder until the pack arrives. The first image of a page loads at once.
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function responsive_image( array $section, array $texts, array &$used, array &$context ) {
		$image = self::text_of( $section, 'image' );
		$image = '' !== $image ? $image : self::text_of( $section, 'background_image' );
		if ( '' === $image ) {
			return array();
		}
		return array( self::image( $image, $context ) );
	}

	/**
	 * ARN List Block with the plan's items.
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function list_block( array $section, array $texts, array &$used, array &$context ) {
		$items = self::rows(
			isset( $texts['items'] ) && is_array( $texts['items'] ) ? $texts['items'] : array(),
			static function ( $item ) {
				return array(
					'title'       => self::item_text( $item, array( 'title', 'text' ) ),
					'description' => is_array( $item ) ? self::item_text( $item, array( 'description' ) ) : '',
				);
			}
		);
		$used[] = 'items';
		return array(
			self::widget(
				'arnsmesu-list-block',
				array(
					'content_source' => 'items',
					'items'          => $items,
				)
			),
		);
	}

	/**
	 * ARN Smart Text Editor with the plan's body text.
	 *
	 * @param array    $section Plan section.
	 * @param array    $texts   Plan texts.
	 * @param string[] $used    Text keys taken, added to.
	 * @param array    $context Run context.
	 * @return array[]
	 */
	private static function smart_text( array $section, array $texts, array &$used, array &$context ) {
		$body = self::text_of( $texts, 'body' );
		if ( '' === $body ) {
			return array();
		}
		$used[] = 'body';
		return array( self::widget( 'arnsmesu-smart-text-editor', array( 'content' => self::paragraphs( $body ) ) ) );
	}

	/**
	 * Intro settings of a widget that has its own section heading, all empty (the section's
	 * heading is an ARN Advanced Heading above it; no sample heading of the widget shows).
	 *
	 * @return array
	 */
	private static function no_intro() {
		return array(
			'section_eyebrow'     => '',
			'section_title'       => '',
			'section_subtitle'    => '',
			'section_description' => '',
		);
	}

	/* Module parts ----------------------------------------------------------------------------- */

	/**
	 * A "new:" part: the writer's elements for it (writer "parts") under the section's heading;
	 * when the writer does not give the part or gives null, the first guest that gives it builds
	 * it. A widget Elementor does not have is left out with a note; a part nobody builds is left
	 * out with a note, an empty list leaves it out without one.
	 *
	 * @param string $name    Part name.
	 * @param array  $section Plan section.
	 * @param array  $texts   Plan texts.
	 * @param string $key     Page key.
	 * @param array  $context Run context.
	 * @return array[]
	 */
	private static function module_section( $name, array $section, array $texts, $key, array &$context ) {
		$part  = 'new:' . $name;
		$built = null;
		$keys  = array_merge( array( $context['writer'] ), isset( $context['guests'] ) ? (array) $context['guests'] : array() );
		foreach ( $keys as $writer_key ) {
			$writer = ARNSMESU_Setup_Demo::writer( $writer_key );
			if ( $writer && isset( $writer['parts'][ $part ] ) ) {
				$built = call_user_func( $writer['parts'][ $part ], $section, $texts, $context );
			}
			if ( is_array( $built ) ) {
				break;
			}
		}
		if ( ! is_array( $built ) ) {
			/* translators: 1: page title, 2: part name in the demo data. */
			$context['notes'][] = sprintf( __( '%1$s: the part "%2$s" is not available and was left out.', 'arn-smart-site-utilities-for-elementor' ), $context['titles'][ $key ], $name );
			return array();
		}
		$elements = array();
		foreach ( $built as $element ) {
			if ( ! is_array( $element ) || empty( $element['elType'] ) ) {
				continue;
			}
			if ( 'widget' === $element['elType'] && ! self::widget_exists( isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '' ) ) {
				/* translators: 1: page title, 2: Elementor widget name. */
				$context['notes'][] = sprintf( __( '%1$s: the widget "%2$s" is not available and was left out.', 'arn-smart-site-utilities-for-elementor' ), $context['titles'][ $key ], isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '' );
				continue;
			}
			$elements[] = $element;
		}
		if ( ! $elements ) {
			return array();
		}
		$head    = array();
		$heading = self::section_heading( $texts, array() );
		if ( $heading ) {
			$head[] = $heading;
		}
		return array( self::container( array_merge( $head, $elements ) ) );
	}

	/**
	 * The content type of a part: its own, else the first type of the demo.
	 *
	 * @param array $settings Plan settings of the part.
	 * @param array $context  Run context.
	 * @return string
	 */
	public static function post_type_of( array $settings, array $context ) {
		if ( ! empty( $settings['post_type'] ) ) {
			return sanitize_key( (string) $settings['post_type'] );
		}
		$types = array_keys( $context['types'] );
		return $types ? (string) $types[0] : '';
	}

	/* ARN Form and text ------------------------------------------------------------------------ */

	/**
	 * A form section: the form's heading as the section heading, the plan's short intro and the
	 * form (ARNSMESU_Setup_Demo_Forms).
	 *
	 * @param array $section Plan section.
	 * @param array $texts   Plan texts.
	 * @param array $context Run context.
	 * @return array[]
	 */
	private static function form_section( array $section, array $texts, array &$context ) {
		$form_id = isset( $section['form'] ) ? (string) $section['form'] : '';
		$widgets = ARNSMESU_Setup_Demo_Forms::elements( $form_id, $context, 'page' );
		if ( ! $widgets ) {
			return array();
		}
		$form     = isset( $context['forms'][ $form_id ] ) ? $context['forms'][ $form_id ] : array();
		$elements = array();
		if ( ! empty( $form['heading'] ) ) {
			$elements[] = self::widget( 'arnsmesu-advanced-heading', self::heading_settings( (string) $form['heading'], '', isset( $form['description'] ) ? (string) $form['description'] : '' ) );
			// The form widget would print the same heading again.
			foreach ( $widgets as $index => $widget ) {
				if ( in_array( $widget['widgetType'], ARNSMESU_Forms_Definition::WIDGETS, true ) ) {
					$widgets[ $index ]['settings']['heading']     = '';
					$widgets[ $index ]['settings']['description'] = '';
				}
			}
		}
		if ( ! empty( $texts['intro'] ) ) {
			$elements[] = self::text( '<p>' . esc_html( (string) $texts['intro'] ) . '</p>' );
		}
		return array( self::container( array_merge( $elements, $widgets ) ) );
	}

	/**
	 * A text page (terms of use): the page title, the note to the site owner and the headings
	 * to write under.
	 *
	 * @param array  $texts   Plan texts.
	 * @param string $key     Page key.
	 * @param array  $context Run context.
	 * @return array[]
	 */
	private static function text_section( array $texts, $key, array $context ) {
		$html = '';
		if ( ! empty( $texts['editor_note'] ) ) {
			$html .= '<p><em>' . esc_html( (string) $texts['editor_note'] ) . '</em></p>';
		}
		foreach ( isset( $texts['body_outline'] ) ? (array) $texts['body_outline'] : array() as $heading ) {
			$html .= '<h2>' . esc_html( (string) $heading ) . '</h2>';
		}
		if ( ! empty( $texts['body'] ) ) {
			$html .= self::paragraphs( (string) $texts['body'] );
		}
		return array(
			self::container(
				array(
					self::widget( 'arnsmesu-advanced-heading', self::heading_settings( $context['titles'][ $key ] ) ),
					self::text( $html ),
				)
			),
		);
	}

	/* Example notice ---------------------------------------------------------------------- */

	/**
	 * What marks a sample promise in this demo: the quoted texts and the topics of the user
	 * decisions that ask for the "Example: edit before publishing" notice.
	 *
	 * @param array $data Install data.
	 * @return array{phrases:string[],topics:string[]}
	 */
	private static function notice_rules( array $data ) {
		$rules = array(
			'phrases' => array(),
			'topics'  => array(),
		);
		foreach ( isset( $data['user_decisions'] ) ? (array) $data['user_decisions'] : array() as $decision ) {
			$decision = (string) $decision;
			if ( false === stripos( $decision, 'edit before publishing' ) ) {
				continue;
			}
			preg_match_all( '/"([^"]{8,})"/u', $decision, $quoted );
			foreach ( $quoted[1] as $phrase ) {
				if ( false === stripos( $phrase, 'edit before publishing' ) ) {
					$rules['phrases'][] = strtolower( $phrase );
				}
			}
			foreach ( self::NOTICE_TOPICS as $topic ) {
				if ( false !== stripos( $decision, $topic ) ) {
					$rules['topics'][] = $topic;
				}
			}
		}
		return $rules;
	}

	/**
	 * Whether a section carries a sample promise: its own "example_notice" flag, a calculator
	 * when the decisions name calculators, or a text (its own or its form's) with a quoted
	 * decision text or a decision topic.
	 *
	 * @param array $section Plan section.
	 * @param array $context Run context.
	 * @return bool
	 */
	private static function needs_notice( array $section, array $context ) {
		if ( ! empty( $section['example_notice'] ) ) {
			return true;
		}
		$source = (string) $section['free_source'];
		if ( in_array( 'calculator', $context['notice']['topics'], true ) && '-calculator' === substr( $source, -11 ) ) {
			return true;
		}
		$text = (string) wp_json_encode( isset( $section['texts'] ) ? $section['texts'] : array() );
		if ( ! empty( $section['form'] ) && isset( $context['forms'][ (string) $section['form'] ] ) ) {
			$form  = $context['forms'][ (string) $section['form'] ];
			$text .= ' ' . wp_json_encode( $form );
			if ( ! empty( $form['example_notice'] ) ) {
				return true;
			}
		}
		$text = strtolower( $text );
		foreach ( $context['notice']['phrases'] as $phrase ) {
			if ( false !== strpos( $text, $phrase ) ) {
				return true;
			}
		}
		foreach ( $context['notice']['topics'] as $topic ) {
			if ( 'calculator' !== $topic && false !== strpos( $text, $topic ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The example notice: a line of text above the section.
	 *
	 * @return array
	 */
	public static function notice() {
		return self::text( '<p><strong>' . esc_html( ARNSMESU_Setup_Demo::example_notice() ) . '</strong></p>' );
	}

	/* Links -------------------------------------------------------------------------------- */

	/**
	 * Every place a button text may name: the archives of the content types (by plural name),
	 * the pages (by title) and the menu items (by label).
	 *
	 * @param array $context Run context.
	 * @return array[] array( name, url ) in that order.
	 */
	private static function link_targets( array $context ) {
		$targets = array();
		foreach ( array_keys( $context['types'] ) as $type ) {
			$archive = post_type_exists( $type ) ? get_post_type_archive_link( $type ) : false;
			if ( $archive && ! empty( $context['types'][ $type ]['plural'] ) ) {
				$targets[] = array( (string) $context['types'][ $type ]['plural'], (string) $archive );
			}
		}
		foreach ( $context['pages'] as $key => $page_id ) {
			$targets[] = array( $context['titles'][ $key ], (string) get_permalink( $page_id ) );
		}
		foreach ( ARNSMESU_Setup_Demo_Menus::labels( $context ) as $label => $url ) {
			$targets[] = array( (string) $label, $url );
		}
		return $targets;
	}

	/**
	 * Where a button leads: its link when the data gives one that is on the site (a page,
	 * record, anchor, phone … with its query: ARNSMESU_Setup_Demo_Menus::target()); else
	 * "Call …" the company phone ('' without one: a "Call" button leads nowhere else); else the
	 * page, archive or menu item of the same name, else the one whose name shares the most words
	 * with it (fewest other words first); '' when none fits or the button has no text.
	 *
	 * @param string $text      Button text.
	 * @param array  $context   Run context.
	 * @param array  $data_link Link of the button in the data ({"page": "book", "query": "service=…"}), array() for none.
	 * @return string
	 */
	public static function link( $text, array $context, array $data_link = array() ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return '';
		}
		$found = $data_link ? ARNSMESU_Setup_Demo_Menus::target( $data_link, $context ) : null;
		if ( $found ) {
			return $found['url'];
		}
		if ( self::is_call( $text ) ) {
			$phone = self::phone( $context );
			return '' !== $phone ? 'tel:' . $phone : '';
		}
		foreach ( $context['links'] as $target ) {
			if ( 0 === strcasecmp( $target[0], $text ) ) {
				return $target[1];
			}
		}
		$words = self::stems( $text );
		$best  = '';
		$score = 0;
		$size  = 0;
		foreach ( $context['links'] as $target ) {
			$stems  = self::stems( $target[0] );
			$shared = count( array_intersect( $words, $stems ) );
			if ( ! $shared || $shared * 2 < count( $words ) ) {
				continue;
			}
			if ( $shared > $score || ( $shared === $score && count( $stems ) < $size ) ) {
				$best  = $target[1];
				$score = $shared;
				$size  = count( $stems );
			}
		}
		return $best;
	}

	/**
	 * The company phone as a tel: address takes it (digits and +), '' without one: the site
	 * owner's from Company Data (ARNSMESU_Setup_Demo_Company puts it in the demo's place).
	 *
	 * @param array $context Run context.
	 * @return string
	 */
	public static function phone( array $context ) {
		return isset( $context['data']['company']['phone'] ) ? (string) preg_replace( '/[^0-9+]/', '', (string) $context['data']['company']['phone'] ) : '';
	}

	/**
	 * Whether a button text calls the company ("Call …"): without a phone it is left out.
	 *
	 * @param string $text Button text.
	 * @return bool
	 */
	public static function is_call( $text ) {
		return 0 === stripos( trim( (string) $text ), 'call ' );
	}

	/**
	 * An address with the query of a link of the demo ("query": "service=studio-intro", or the
	 * same as key => value): keys and values cleaned, then LINK_QUERY_FILTER, where a writer may
	 * change them (a service key into the ID of its record, say), then cleaned again and added.
	 *
	 * @param string       $url     Address.
	 * @param string|array $query   Query of the link.
	 * @param array        $context Run context.
	 * @return string
	 */
	public static function link_query( $url, $query, array $context ) {
		/**
		 * The query a link of a demo adds to its address, cleaned (key => value).
		 *
		 * @param array $args    Query arguments.
		 * @param array $context Run context of the demo's pages step.
		 */
		$args = self::query_args( apply_filters( self::LINK_QUERY_FILTER, self::query_args( $query ), $context ) );
		return $args ? add_query_arg( urlencode_deep( $args ), $url ) : (string) $url;
	}

	/**
	 * Query arguments from a query text or key => value: keys as sanitize_key() makes them,
	 * values as plain text; an empty key or a value that is not a text is left out.
	 *
	 * @param mixed $query Query.
	 * @return array<string,string>
	 */
	private static function query_args( $query ) {
		if ( is_string( $query ) ) {
			wp_parse_str( $query, $parsed );
			$query = $parsed;
		}
		$args = array();
		foreach ( is_array( $query ) ? $query : array() as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' !== $key && is_scalar( $value ) ) {
				$args[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $args;
	}

	/**
	 * The words of a name that mean something, each cut to its first four letters.
	 *
	 * @param string $text Name.
	 * @return string[]
	 */
	private static function stems( $text ) {
		$stems = array();
		foreach ( preg_split( '/[^\p{L}\p{N}]+/u', strtolower( (string) $text ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			if ( strlen( $word ) < 3 || in_array( $word, self::STOP_WORDS, true ) ) {
				continue;
			}
			$stems[] = substr( $word, 0, 4 );
		}
		return array_values( array_unique( $stems ) );
	}

	/* Images ------------------------------------------------------------------------------- */

	/**
	 * An ARN Responsive Image for a demo image: the attachment the media step imported, or an
	 * empty, hidden placeholder that names the image until refresh_images() fills it. The first
	 * section's image loads at once.
	 *
	 * @param string $image_id Image ID of the demo.
	 * @param array  $context  Run context.
	 * @return array
	 */
	public static function image( $image_id, array $context ) {
		$settings   = array(
			'desktop_image' => self::empty_media(),
			'loading'       => ! empty( $context['first'] ) ? 'eager' : 'lazy',
		);
		$attachment = self::attachment( $image_id );
		if ( $attachment ) {
			$settings['desktop_image'] = self::media( $attachment, $image_id, $context );
			$settings['alt_text']      = $settings['desktop_image']['alt'];
			return self::widget( 'arnsmesu-responsive-image', $settings );
		}
		$settings[ self::IMAGE_MARK ] = array( 'desktop_image' => (string) $image_id );
		return self::widget( 'arnsmesu-responsive-image', array_merge( $settings, self::HIDDEN ) );
	}

	/**
	 * The imported attachment of a demo image, 0 when none (or not an image).
	 *
	 * @param string $image_id Image ID of the demo.
	 * @return int
	 */
	private static function attachment( $image_id ) {
		$attachment = (int) ARNSMESU_Setup_Demo::image_for( $image_id );
		return $attachment > 0 && wp_attachment_is_image( $attachment ) ? $attachment : 0;
	}

	/**
	 * An Elementor media value of an attachment (the alternative text of the demo when the
	 * attachment has none).
	 *
	 * @param int    $attachment Attachment ID.
	 * @param string $image_id   Image ID of the demo.
	 * @param array  $context    Run context (images by ID).
	 * @return array
	 */
	private static function media( $attachment, $image_id, array $context ) {
		$alt = (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true );
		if ( '' === $alt && isset( $context['images'][ $image_id ]['alt'] ) ) {
			$alt = (string) $context['images'][ $image_id ]['alt'];
		}
		return array(
			'url' => (string) wp_get_attachment_image_url( $attachment, 'full' ),
			'id'  => (int) $attachment,
			'alt' => $alt,
		);
	}

	/**
	 * An empty Elementor media value (no sample image of the widget).
	 *
	 * @return array
	 */
	private static function empty_media() {
		return array(
			'url' => '',
			'id'  => '',
		);
	}

	/**
	 * Placeholders of refresh_images(): the slots still empty get their attachment, and an
	 * ARN Responsive Image is shown again.
	 *
	 * @param array $elements Elementor elements of a page.
	 * @param array $waiting  Element ID => slot path => image ID (filled ones are removed).
	 * @param array $images   Images of the demo by ID.
	 * @param int   $count    Images put in.
	 * @return array
	 */
	private static function fill_placeholders( array $elements, array &$waiting, array $images, &$count ) {
		foreach ( $elements as $index => $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$id = isset( $element['id'] ) ? (string) $element['id'] : '';
			if ( isset( $waiting[ $id ] ) && is_array( $waiting[ $id ] ) && isset( $element['settings'] ) && is_array( $element['settings'] ) ) {
				$settings = $element['settings'];
				foreach ( $waiting[ $id ] as $path => $image_id ) {
					$current    = self::get_path( $settings, (string) $path );
					$attachment = self::attachment( (string) $image_id );
					if ( is_array( $current ) && ! empty( $current['url'] ) ) {
						// The site owner put another image here: it stays.
						unset( $waiting[ $id ][ $path ] );
					} elseif ( $attachment ) {
						$settings = self::set_path( $settings, (string) $path, self::media( $attachment, (string) $image_id, array( 'images' => $images ) ) );
						if ( 'desktop_image' === $path ) {
							$settings             = array_diff_key( $settings, self::HIDDEN );
							$settings['alt_text'] = $settings['desktop_image']['alt'];
						}
						unset( $waiting[ $id ][ $path ] );
						++$count;
					}
				}
				$elements[ $index ]['settings'] = $settings;
				if ( ! $waiting[ $id ] ) {
					unset( $waiting[ $id ] );
				}
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$elements[ $index ]['elements'] = self::fill_placeholders( $element['elements'], $waiting, $images, $count );
			}
		}
		return $elements;
	}

	/**
	 * A value of nested settings by its path ("slides.0.desktop_image").
	 *
	 * @param array  $settings Settings.
	 * @param string $path     Keys joined by dots.
	 * @return mixed Null when the path is not there.
	 */
	private static function get_path( array $settings, $path ) {
		$value = $settings;
		foreach ( explode( '.', $path ) as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return null;
			}
			$value = $value[ $part ];
		}
		return $value;
	}

	/**
	 * Nested settings with a value set at a path.
	 *
	 * @param array  $settings Settings.
	 * @param string $path     Keys joined by dots.
	 * @param mixed  $value    Value.
	 * @return array
	 */
	private static function set_path( array $settings, $path, $value ) {
		$parts = explode( '.', $path );
		$first = array_shift( $parts );
		if ( ! $parts ) {
			$settings[ $first ] = $value;
			return $settings;
		}
		$inner              = isset( $settings[ $first ] ) && is_array( $settings[ $first ] ) ? $settings[ $first ] : array();
		$settings[ $first ] = self::set_path( $inner, implode( '.', $parts ), $value );
		return $settings;
	}

	/* Elements ------------------------------------------------------------------------------ */

	/**
	 * A boxed section container (ARNSMESU_Setup_Wizard_Pages::container()).
	 *
	 * @param array $elements Elements inside.
	 * @return array
	 */
	public static function container( array $elements ) {
		return ARNSMESU_Setup_Wizard_Pages::container( $elements );
	}

	/**
	 * A widget element.
	 *
	 * @param string $type     Widget name.
	 * @param array  $settings Settings.
	 * @return array
	 */
	public static function widget( $type, array $settings ) {
		return ARNSMESU_Setup_Wizard_Pages::widget( $type, $settings );
	}

	/**
	 * An Elementor text widget.
	 *
	 * @param string $html Escaped HTML.
	 * @return array
	 */
	public static function text( $html ) {
		return self::widget( 'text-editor', array( 'editor' => $html ) );
	}

	/**
	 * An ARN Button.
	 *
	 * @param string $text  Text.
	 * @param string $url   Address.
	 * @param string $style solid or outline.
	 * @return array
	 */
	public static function button( $text, $url, $style ) {
		return self::widget(
			'arnsmesu-button',
			array(
				'text'         => (string) $text,
				'link'         => self::url_control( $url ),
				'visual_style' => $style,
			)
		);
	}

	/**
	 * The value of an Elementor URL control.
	 *
	 * @param string $url Address ('' for none).
	 * @return array
	 */
	public static function url_control( $url ) {
		return ARNSMESU_Setup_Wizard_Pages::link( $url );
	}

	/**
	 * Whether Elementor has a widget of that name.
	 *
	 * @param string $name Widget name.
	 * @return bool
	 */
	public static function widget_exists( $name ) {
		if ( ! class_exists( '\Elementor\Plugin', false ) || ! isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
			return false;
		}
		return null !== \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $name );
	}

	/**
	 * Elements ready to save: new element IDs (as the editor inserts them), the sample content
	 * marker on the widgets that have it (as ARNSMESU_Setup_Wizard_Pages does), and the image
	 * placeholders listed for refresh_images().
	 *
	 * @param array $elements Elementor elements.
	 * @param array $images   Element ID => slot path => image ID of the placeholders (filled here).
	 * @return array
	 */
	public static function finalize( array $elements, array &$images ) {
		$out = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$element['id'] = \Elementor\Utils::generate_random_string();
			if ( isset( $element['elType'] ) && 'widget' === $element['elType'] ) {
				$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
				if ( isset( $settings[ self::IMAGE_MARK ] ) ) {
					$images[ $element['id'] ] = (array) $settings[ self::IMAGE_MARK ];
					unset( $settings[ self::IMAGE_MARK ] );
				}
				if ( self::has_sample_marker( (string) $element['widgetType'] ) && ! array_key_exists( 'sample_content', $settings ) ) {
					$settings['sample_content'] = 'yes';
				}
				$element['settings'] = $settings;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$element['elements'] = self::finalize( $element['elements'], $images );
			}
			$out[] = $element;
		}
		return $out;
	}

	/**
	 * Whether a widget has the sample content marker.
	 *
	 * @param string $widget_type Widget name.
	 * @return bool
	 */
	private static function has_sample_marker( $widget_type ) {
		if ( ! isset( self::$sample_markers[ $widget_type ] ) ) {
			$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget_type );

			self::$sample_markers[ $widget_type ] = $widget && null !== $widget->get_controls( 'sample_content' );
		}
		return self::$sample_markers[ $widget_type ];
	}

	/**
	 * Repeater rows from plan items, each with its row ID.
	 *
	 * @param array    $items    Plan items.
	 * @param callable $callback ( item, index ) => row fields.
	 * @return array
	 */
	private static function rows( array $items, callable $callback ) {
		$rows = array();
		foreach ( array_values( $items ) as $index => $item ) {
			$row        = $callback( $item, $index );
			$row['_id'] = substr( md5( $index . wp_json_encode( $item ) ), 0, 7 );
			$rows[]     = $row;
		}
		return $rows;
	}

	/**
	 * A text of a plan item: the item itself when it is a text, else its first key that is set.
	 *
	 * @param mixed    $item Plan item.
	 * @param string[] $keys Keys in order.
	 * @return string
	 */
	public static function item_text( $item, array $keys ) {
		if ( is_scalar( $item ) ) {
			return array_intersect( array( 'title', 'q', 'name' ), $keys ) ? (string) $item : '';
		}
		foreach ( $keys as $key ) {
			if ( is_array( $item ) && isset( $item[ $key ] ) && is_scalar( $item[ $key ] ) ) {
				return (string) $item[ $key ];
			}
		}
		return '';
	}

	/**
	 * A text of an array by its key, '' when it holds none.
	 *
	 * @param array  $values Array.
	 * @param string $key    Key.
	 * @return string
	 */
	private static function text_of( array $values, $key ) {
		return isset( $values[ $key ] ) && is_scalar( $values[ $key ] ) ? (string) $values[ $key ] : '';
	}

	/**
	 * Paragraphs of a plan text (blank lines between them).
	 *
	 * @param string $text Text.
	 * @return string Escaped HTML.
	 */
	private static function paragraphs( $text ) {
		$html = '';
		foreach ( preg_split( '/\n\s*\n/', trim( $text ) ) as $paragraph ) {
			if ( '' !== trim( $paragraph ) ) {
				$html .= '<p>' . esc_html( trim( $paragraph ) ) . '</p>';
			}
		}
		return $html;
	}

	/* One h1 ------------------------------------------------------------------------------------ */

	/**
	 * The first title of the page is its h1 (the page template prints no title), every other
	 * one a lower level; a page without any title starts with its name.
	 *
	 * @param array  $elements Elementor elements of the page.
	 * @param string $title    Page title.
	 * @return array
	 */
	private static function one_h1( array $elements, $title ) {
		$path = self::first_title( $elements );
		if ( null === $path ) {
			$heading                    = self::widget( 'arnsmesu-advanced-heading', self::heading_settings( $title ) );
			$heading['settings']['tag'] = 'h1';
			array_unshift( $elements, self::container( array( $heading ) ) );
			return $elements;
		}
		return self::promote( $elements, $path );
	}

	/**
	 * The index path of the first element that prints a title, null when none does.
	 *
	 * @param array $elements Elementor elements.
	 * @return int[]|null
	 */
	private static function first_title( array $elements ) {
		foreach ( $elements as $index => $element ) {
			$type = isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '';
			$s    = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
			$is   = ( 'arnsmesu-advanced-heading' === $type && '' !== trim( ( isset( $s['before'] ) ? $s['before'] : '' ) . ( isset( $s['highlight'] ) ? $s['highlight'] : '' ) ) )
				|| ( 'arnsmesu-hero-slider' === $type && ! empty( $s['slides'][0]['title'] ) )
				|| ( 'arnsmesu-cta-container' === $type && ! empty( $s['title'] ) );
			if ( $is ) {
				return array( $index );
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$inner = self::first_title( $element['elements'] );
				if ( null !== $inner ) {
					return array_merge( array( $index ), $inner );
				}
			}
		}
		return null;
	}

	/**
	 * Make the element at the path the h1.
	 *
	 * @param array $elements Elementor elements.
	 * @param int[] $path     Index path.
	 * @return array
	 */
	private static function promote( array $elements, array $path ) {
		$index = array_shift( $path );
		if ( $path ) {
			$elements[ $index ]['elements'] = self::promote( $elements[ $index ]['elements'], $path );
			return $elements;
		}
		$settings = array(
			'arnsmesu-advanced-heading' => 'tag',
			'arnsmesu-hero-slider'      => 'first_title_tag',
			'arnsmesu-cta-container'    => 'title_tag',
		);
		$elements[ $index ]['settings'][ $settings[ $elements[ $index ]['widgetType'] ] ] = 'h1';
		return $elements;
	}
}
