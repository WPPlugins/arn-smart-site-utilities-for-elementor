<?php
/**
 * News widgets: the copies of the ARN Smart Vendix news widgets (Smart Features → News Widgets).
 *
 * The base holds the shared controls of the Vendix news widgets that this edition
 * keeps (the latest posts of chosen categories, details, a plain header, a link at
 * the end, small screens and the common style) and the helpers that turn the
 * settings into item options. The control IDs and defaults are the Vendix ones.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class ARNSMESU_Elementor_News_Base extends ARNSMESU_Elementor_Widget_Base {

	/** Lists read once per request and shared by every news widget and control. */
	private static $lists = array();

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_style_depends() {
		return array( 'arnsmesu-news' );
	}

	public function get_keywords() {
		return array( 'news', 'magazine', 'posts', 'blog', 'arn' );
	}

	/* Editor-only option lists ------------------------------------------------ */

	/**
	 * Option lists are only needed by the editor panel. On the front end
	 * Elementor drops them anyway, so no query runs there.
	 */
	protected static function editor_lists() {
		return is_admin();
	}

	/** Term ID => name, the first 300 terms (IDs and names only). */
	protected static function term_options( $taxonomy ) {
		if ( ! self::editor_lists() ) {
			return array();
		}
		$key = 'terms:' . $taxonomy;
		if ( ! isset( self::$lists[ $key ] ) ) {
			$terms               = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'number'     => 300,
					'fields'     => 'id=>name',
				)
			);
			self::$lists[ $key ] = is_array( $terms ) ? $terms : array();
		}
		return self::$lists[ $key ];
	}

	/* Query ----------------------------------------------------------------- */

	/**
	 * The Posts section: the latest posts. Featured, hand-picked and pinned posts,
	 * tag, author and date filters, the order and exclusions are in ARN Smart Vendix.
	 *
	 * @param int $default_count Default number of posts.
	 * @param int $max_count     Most posts.
	 */
	protected function register_query_controls( $default_count, $max_count = 30 ) {
		$this->start_controls_section( 'section_query', array( 'label' => __( 'Posts', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'count',
			array(
				'label'   => __( 'Number of Posts', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => $max_count,
				'default' => $default_count,
			)
		);
		$this->add_control(
			'query_categories',
			array(
				'label'       => __( 'Categories', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => self::term_options( 'category' ),
				'description' => __( 'Empty: every category. Sub categories are included.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'query_offset',
			array(
				'label'   => __( 'Skip the First Posts', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 50,
				'default' => 0,
			)
		);
		$this->add_control(
			'query_image_only',
			array(
				'label'        => __( 'Only Posts With an Image', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
			)
		);
		// ARN Smart Vendix leaves out the posts that news widgets higher on the page showed,
		// unless this is off. Elementor saves the value with every element, so a widget
		// built here keeps listing the same posts when Vendix draws it.
		$this->add_control(
			'query_exclude_shown',
			array(
				'type'         => \Elementor\Controls_Manager::HIDDEN,
				'default'      => '',
				'save_default' => true,
			)
		);
		$this->end_controls_section();
	}

	/* Display --------------------------------------------------------------- */

	protected function register_display_controls( $with_lead = true ) {
		$this->start_controls_section( 'section_display', array( 'label' => __( 'Details', 'arn-smart-site-utilities-for-elementor' ) ) );
		foreach (
			array(
				'show_category' => array( __( 'Category', 'arn-smart-site-utilities-for-elementor' ), 'yes' ),
				'show_date'     => array( __( 'Date', 'arn-smart-site-utilities-for-elementor' ), 'yes' ),
				'show_author'   => array( __( 'Author', 'arn-smart-site-utilities-for-elementor' ), '' ),
				'show_comments' => array( __( 'Comment Count', 'arn-smart-site-utilities-for-elementor' ), '' ),
			) as $id => $control
		) {
			$this->add_control(
				$id,
				array(
					'label'        => $control[0],
					'type'         => \Elementor\Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'default'      => $control[1],
				)
			);
		}
		$this->add_control(
			'date_format',
			array(
				'label'     => __( 'Date Format', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'relative',
				'options'   => array(
					'relative' => __( '"3 hours ago" for the last week', 'arn-smart-site-utilities-for-elementor' ),
					'site'     => __( 'Site date format', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array( 'show_date' => 'yes' ),
			)
		);
		if ( $with_lead ) {
			$this->add_control(
				'lead_excerpt',
				array(
					'label'     => __( 'Lead Summary Length (words)', 'arn-smart-site-utilities-for-elementor' ),
					'type'      => \Elementor\Controls_Manager::NUMBER,
					'min'       => 0,
					'max'       => 120,
					'default'   => 25,
					'separator' => 'before',
				)
			);
		}
		$this->add_control(
			'excerpt',
			array(
				'label'       => __( 'Summary Length (words)', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 80,
				'default'     => 0,
				'description' => __( '0 hides the summary.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'title_chars',
			array(
				'label'       => __( 'Shorten Titles To (characters)', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 300,
				'default'     => 0,
				'description' => __( '0 keeps full titles. Lead titles are never shortened.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_item_title_tag_control( 'title_tag', __( 'Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ), 'h3' );
		if ( $with_lead ) {
			$this->add_item_title_tag_control( 'lead_title_tag', __( 'Lead Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ), 'h3' );
		}
		$this->add_control(
			'image_size',
			array(
				'label'     => __( 'Image Size', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'medium_large',
				'options'   => self::image_size_options(),
				'separator' => 'before',
			)
		);
		if ( $with_lead ) {
			$this->add_control(
				'lead_image_size',
				array(
					'label'   => __( 'Lead Image Size', 'arn-smart-site-utilities-for-elementor' ),
					'type'    => \Elementor\Controls_Manager::SELECT,
					'default' => 'large',
					'options' => self::image_size_options(),
				)
			);
		}
		$this->add_control(
			'image_ratio',
			array(
				'label'     => __( 'Image Shape', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => '16/9',
				'options'   => array(
					'16/9' => '16:9',
					'3/2'  => '3:2',
					'4/3'  => '4:3',
					'1/1'  => '1:1',
					'3/4'  => '3:4',
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-news' => '--arnsmesu-news-ratio: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();
	}

	protected static function image_size_options() {
		$options = array();
		foreach ( get_intermediate_image_sizes() as $size ) {
			$options[ $size ] = ucwords( str_replace( array( '_', '-' ), ' ', $size ) );
		}
		$options['full'] = __( 'Full', 'arn-smart-site-utilities-for-elementor' );
		return $options;
	}

	/* Header ---------------------------------------------------------------- */

	/** A plain header; section links, filter tabs and the count switch are in ARN Smart Vendix. */
	protected function register_header_controls() {
		$this->start_controls_section( 'section_header', array( 'label' => __( 'Header', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'header_style',
			array(
				'label'   => __( 'Header Style', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'none',
				'options' => array(
					'none'      => __( 'No header', 'arn-smart-site-utilities-for-elementor' ),
					'line'      => __( 'Side line with subtitle', 'arn-smart-site-utilities-for-elementor' ),
					'band'      => __( 'Colored band', 'arn-smart-site-utilities-for-elementor' ),
					'underline' => __( 'Underlined title', 'arn-smart-site-utilities-for-elementor' ),
					'plain'     => __( 'Plain title', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$shown = array( 'header_style!' => 'none' );
		$this->add_control(
			'header_title',
			array(
				'label'       => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Latest News', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => $shown,
			)
		);
		$this->add_control(
			'header_subtitle',
			array(
				'label'       => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'label_block' => true,
				'condition'   => $shown,
			)
		);
		$this->add_control(
			'header_tag',
			array(
				'label'     => __( 'Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'h2',
				'options'   => array(
					'h2'  => 'H2',
					'h3'  => 'H3',
					'h4'  => 'H4',
					'div' => 'div',
				),
				'condition' => $shown,
			)
		);
		$this->add_control(
			'header_more',
			array(
				'label'     => __( '"More" Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'none',
				'options'   => array(
					'none'     => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
					'category' => __( 'First selected category', 'arn-smart-site-utilities-for-elementor' ),
					'custom'   => __( 'Custom link', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => $shown,
			)
		);
		$this->add_control(
			'header_more_text',
			array(
				'label'     => __( 'Link Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => __( 'More', 'arn-smart-site-utilities-for-elementor' ),
				'condition' => array(
					'header_style!' => 'none',
					'header_more!'  => 'none',
				),
			)
		);
		$this->add_control(
			'header_more_url',
			array(
				'label'     => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::URL,
				'dynamic'   => array( 'active' => true ),
				'condition' => array(
					'header_style!' => 'none',
					'header_more'   => 'custom',
				),
			)
		);
		$this->end_controls_section();
	}

	/** Header data for ARNSMESU_News_Render::header(); null without a header. */
	protected function header_data( array $s ) {
		$style = (string) ( $s['header_style'] ?? 'none' );
		if ( 'none' === $style ) {
			return null;
		}
		$query     = ARNSMESU_News_Query::clean( $s );
		$first_cat = $query['query_categories'] ? (int) $query['query_categories'][0] : 0;
		$h         = array(
			'style'     => $style,
			'title'     => (string) ( $s['header_title'] ?? '' ),
			'subtitle'  => (string) ( $s['header_subtitle'] ?? '' ),
			'tag'       => (string) ( $s['header_tag'] ?? 'h2' ),
			'more_text' => (string) ( $s['header_more_text'] ?? __( 'More', 'arn-smart-site-utilities-for-elementor' ) ),
			'more_url'  => '',
		);
		$more = (string) ( $s['header_more'] ?? 'none' );
		if ( 'category' === $more && $first_cat ) {
			$link = get_term_link( $first_cat, 'category' );
			if ( ! is_wp_error( $link ) ) {
				$h['more_url'] = $link;
				$h['url']      = $link;
			}
		} elseif ( 'custom' === $more && ! empty( $s['header_more_url']['url'] ) ) {
			$h['more_url'] = $s['header_more_url']['url'];
		}
		return $h;
	}

	/* More ------------------------------------------------------------------ */

	/** A link at the end; the "Load more" button of ARN Smart Vendix is not in this edition. */
	protected function register_more_controls() {
		$this->start_controls_section( 'section_more', array( 'label' => __( 'More Posts', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'more_mode',
			array(
				'label'   => __( 'At the End', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'none',
				'options' => array(
					'none' => __( 'Nothing', 'arn-smart-site-utilities-for-elementor' ),
					'link' => __( 'Link to the category or a page', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'more_text',
			array(
				'label'     => __( 'Button Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => __( 'More articles', 'arn-smart-site-utilities-for-elementor' ),
				'condition' => array( 'more_mode!' => 'none' ),
			)
		);
		$this->add_control(
			'more_url',
			array(
				'label'       => __( 'Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'dynamic'     => array( 'active' => true ),
				'description' => __( 'Empty: the first selected category.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array( 'more_mode' => 'link' ),
			)
		);
		$this->end_controls_section();
	}

	protected function more_link_url( array $s ) {
		if ( ! empty( $s['more_url']['url'] ) ) {
			return $s['more_url']['url'];
		}
		$query = ARNSMESU_News_Query::clean( $s );
		if ( $query['query_categories'] ) {
			$link = get_term_link( (int) $query['query_categories'][0], 'category' );
			return is_wp_error( $link ) ? '' : $link;
		}
		return '';
	}

	/* Small screens ------------------------------------------------------------ */

	/** Summaries and details on small screens; the item limit is in ARN Smart Vendix. */
	protected function register_mobile_controls() {
		$this->start_controls_section( 'section_mobile', array( 'label' => __( 'Small Screens', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'mobile_hide_excerpt',
			array(
				'label'        => __( 'Hide Summaries on Small Screens', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->add_control(
			'mobile_hide_meta',
			array(
				'label'        => __( 'Hide Details on Small Screens', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
			)
		);
		$this->end_controls_section();
	}

	/* Common style ------------------------------------------------------------- */

	protected function register_common_style_controls() {
		$this->start_controls_section(
			'style_news',
			array(
				'label' => __( 'Colors and Spacing', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$vars = array(
			'accent_color'  => array( __( 'Accent (badges, bands, active)', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-accent' ),
			'accent_text'   => array( __( 'Text on Accent', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-on-accent' ),
			'title_color'   => array( __( 'Title Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-title' ),
			'title_hover'   => array( __( 'Title Hover Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-title-hover' ),
			'text_color'    => array( __( 'Summary Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-text' ),
			'meta_color'    => array( __( 'Details Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-meta' ),
			'item_bg'       => array( __( 'Item Background', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-item-bg' ),
			'border_color'  => array( __( 'Lines and Borders', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-border' ),
			'overlay_color' => array( __( 'Overlay Shade', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-shade' ),
		);
		foreach ( $vars as $id => $control ) {
			$this->add_control(
				$id,
				array(
					'label'     => $control[0],
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-news' => $control[1] . ': {{VALUE}};' ),
				)
			);
		}
		$this->add_responsive_control(
			'gap',
			array(
				'label'     => __( 'Space Between Items', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-news' => '--arnsmesu-news-gap: {{SIZE}}{{UNIT}};' ),
				'separator' => 'before',
			)
		);
		$this->add_control(
			'radius',
			array(
				'label'     => __( 'Corner Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 24,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-news' => '--arnsmesu-news-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'item_border',
			array(
				'label'        => __( 'Frame Each Item', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'arnsmesu-news-framed-',
			)
		);
		$this->add_responsive_control(
			'thumb_width',
			array(
				'label'      => __( 'Small Image Width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 48,
						'max' => 260,
					),
					'%'  => array(
						'min' => 15,
						'max' => 50,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-news' => '--arnsmesu-news-thumb: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'      => 'lead_title_typography',
				'label'     => __( 'Lead Title', 'arn-smart-site-utilities-for-elementor' ),
				'selector'  => '{{WRAPPER}} .arnsmesu-news-item--lead .arnsmesu-news-item__title',
				'separator' => 'before',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'label'    => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-news-item:not(.arnsmesu-news-item--lead) .arnsmesu-news-item__title',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'meta_typography',
				'label'    => __( 'Details', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-news-item__meta, {{WRAPPER}} .arnsmesu-news-item__badge',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'header_typography',
				'label'    => __( 'Header Title', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-news-head__title',
			)
		);
		$this->end_controls_section();
	}

	/* Helpers ------------------------------------------------------------------ */

	/** Display options for the renderer. */
	protected function item_options( array $s ) {
		return ARNSMESU_News_Render::clean_options(
			array(
				'tag'             => $s['title_tag'] ?? 'h3',
				'lead_tag'        => $s['lead_title_tag'] ?? ( $s['title_tag'] ?? 'h3' ),
				'meta'            => array(
					'category' => 'yes' === ( $s['show_category'] ?? '' ),
					'date'     => 'yes' === ( $s['show_date'] ?? '' ),
					'author'   => 'yes' === ( $s['show_author'] ?? '' ),
					'comments' => 'yes' === ( $s['show_comments'] ?? '' ),
				),
				'date_format'     => $s['date_format'] ?? 'relative',
				'excerpt'         => $s['excerpt'] ?? 0,
				'lead_excerpt'    => $s['lead_excerpt'] ?? 0,
				'title_chars'     => $s['title_chars'] ?? 0,
				'image_size'      => $s['image_size'] ?? 'medium_large',
				'lead_image_size' => $s['lead_image_size'] ?? 'large',
			)
		);
	}

	/**
	 * Items of the widget; sample items only inside the editor when nothing matches.
	 *
	 * @return array{items: array, sample: bool}
	 */
	protected function fetch_items( array $s, $count ) {
		$items  = ARNSMESU_News_Query::fetch( $s, $count );
		$sample = false;
		if ( ! $items && ARNSMESU_News_Query::is_editor() ) {
			$items  = ARNSMESU_News_Query::sample_items( $count );
			$sample = true;
		}
		return array(
			'items'  => $items,
			'sample' => $sample,
		);
	}

	/** Root classes shared by every news widget. */
	protected function root_classes( array $s, array $extra ) {
		$classes = array_merge( array( 'arnsmesu-news' ), $extra );
		if ( 'yes' === ( $s['mobile_hide_excerpt'] ?? '' ) ) {
			$classes[] = 'arnsmesu-news--m-no-excerpt';
		}
		if ( 'yes' === ( $s['mobile_hide_meta'] ?? '' ) ) {
			$classes[] = 'arnsmesu-news--m-no-meta';
		}
		return implode( ' ', array_map( 'sanitize_html_class', $classes ) );
	}

	protected function editor_notice( $text ) {
		if ( ARNSMESU_News_Query::is_editor() ) {
			echo '<div class="arnsmesu-news-notice">' . esc_html( $text ) . '</div>';
		}
	}
}

final class ARNSMESU_Elementor_News_Header extends ARNSMESU_Elementor_News_Base {

	public function get_name() {
		return 'arnsmesu-news-header';
	}

	public function get_title() {
		return __( 'ARN Section Header', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-heading';
	}

	/** Links in the bar (sub categories or custom links) are in ARN Smart Vendix. */
	protected function register_controls() {
		$this->start_controls_section( 'section_content', array( 'label' => __( 'Header', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'style',
			array(
				'label'   => __( 'Style', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'line',
				'options' => array(
					'line'      => __( 'Side line with subtitle', 'arn-smart-site-utilities-for-elementor' ),
					'band'      => __( 'Colored band', 'arn-smart-site-utilities-for-elementor' ),
					'underline' => __( 'Underlined title', 'arn-smart-site-utilities-for-elementor' ),
					'plain'     => __( 'Plain title', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'title',
			array(
				'label'       => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Today in Port Ellery', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);
		$this->add_control(
			'subtitle',
			array(
				'label'       => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);
		$this->add_control(
			'tag',
			array(
				'label'   => __( 'Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'h2',
				'options' => array(
					'h2'  => 'H2',
					'h3'  => 'H3',
					'h4'  => 'H4',
					'div' => 'div',
				),
			)
		);
		$this->add_control(
			'link',
			array(
				'label'   => __( 'Title Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::URL,
				'dynamic' => array( 'active' => true ),
			)
		);
		$this->add_control(
			'more_text',
			array(
				'label'       => __( '"More" Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'description' => __( 'Shown at the end of the bar when the title has a link. Empty: no "More".', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style_header',
			array(
				'label' => __( 'Header', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$colors = array(
			'accent_color' => array( __( 'Accent (line, band)', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-accent' ),
			'accent_text'  => array( __( 'Text on the Band', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-on-accent' ),
			'title_color'  => array( __( 'Title Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-title' ),
			'meta_color'   => array( __( 'Subtitle and Links', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-meta' ),
			'bar_bg'       => array( __( 'Bar Background', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-head-bg' ),
			'border_color' => array( __( 'Underline Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-border' ),
		);
		foreach ( $colors as $id => $control ) {
			$this->add_control(
				$id,
				array(
					'label'     => $control[0],
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-news' => $control[1] . ': {{VALUE}};' ),
				)
			);
		}
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'label'    => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-news-head__title',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'subtitle_typography',
				'label'    => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-news-head__subtitle',
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$s    = $this->get_settings_for_display();
		$url  = ! empty( $s['link']['url'] ) ? $s['link']['url'] : '';
		$more = trim( (string) ( isset( $s['more_text'] ) ? $s['more_text'] : '' ) );
		$header = ARNSMESU_News_Render::header(
			array(
				'style'     => isset( $s['style'] ) ? $s['style'] : 'line',
				'title'     => (string) ( isset( $s['title'] ) ? $s['title'] : '' ),
				'subtitle'  => (string) ( isset( $s['subtitle'] ) ? $s['subtitle'] : '' ),
				'tag'       => isset( $s['tag'] ) ? $s['tag'] : 'h2',
				'url'       => $url,
				'more_text' => $more,
				'more_url'  => '' !== $more ? $url : '',
			)
		);
		echo '<div class="arnsmesu-news arnsmesu-news-header-widget">';
		echo $header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ARNSMESU_News_Render::header() escapes every value it prints.
		echo '</div>';
	}
}

/**
 * ARN News Blocks: posts in one of three newspaper layouts (lead and list, lead
 * and grid, grid), with an optional header and a link at the end. ARN Smart
 * Vendix adds eight layouts, filter tabs, a "show 5 - 10 - 15" switch, "Load
 * more", a small-screen limit, banners between items and the posts of the page.
 */
final class ARNSMESU_Elementor_News_Blocks extends ARNSMESU_Elementor_News_Base {

	public function get_name() {
		return 'arnsmesu-news-blocks';
	}

	public function get_title() {
		return __( 'ARN News Blocks', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-posts-masonry';
	}

	/** Layouts that use the lead style setting. */
	private static function lead_layouts() {
		$keys = array();
		foreach ( ARNSMESU_News_Render::block_layouts() as $key => $layout ) {
			if ( $layout['lead'] ) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	protected function register_controls() {
		$this->start_controls_section( 'section_layout', array( 'label' => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ) ) );
		$layouts = array();
		foreach ( ARNSMESU_News_Render::block_layouts() as $key => $layout ) {
			$layouts[ $key ] = $layout['label'];
		}
		$this->add_control(
			'layout',
			array(
				'label'       => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => 'lead-list',
				'options'     => $layouts,
				'description' => __( 'Changing the layout keeps the post settings.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'lead_style',
			array(
				'label'     => __( 'Lead Style', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'overlay',
				'options'   => array(
					'overlay' => __( 'Title on the image', 'arn-smart-site-utilities-for-elementor' ),
					'card'    => __( 'Image, then title', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array( 'layout' => self::lead_layouts() ),
			)
		);

		// One item style setting per layout, each offering only the styles that fit.
		$styles = ARNSMESU_News_Render::item_styles();
		foreach ( ARNSMESU_News_Render::block_layouts() as $key => $layout ) {
			$options = array();
			foreach ( $layout['list'] as $style ) {
				$options[ $style ] = $styles[ $style ];
			}
			$this->add_control(
				$layout['control'],
				array(
					'label'     => __( 'Item Style', 'arn-smart-site-utilities-for-elementor' ),
					'type'      => \Elementor\Controls_Manager::SELECT,
					'default'   => $layout['list'][0],
					'options'   => $options,
					'condition' => array( 'layout' => array( $key ) ),
				)
			);
		}
		$this->add_responsive_control(
			'columns',
			array(
				'label'          => __( 'Columns', 'arn-smart-site-utilities-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::SELECT,
				'default'        => '3',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'options'        => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'selectors'      => array( '{{WRAPPER}} .arnsmesu-news' => '--arnsmesu-news-columns: {{VALUE}};' ),
				'condition'      => array( 'layout' => array( 'grid', 'lead-top' ) ),
			)
		);
		$this->add_responsive_control(
			'lead_height',
			array(
				'label'       => __( 'Lead Height', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'range'       => array(
					'px' => array(
						'min' => 180,
						'max' => 800,
					),
				),
				'selectors'   => array( '{{WRAPPER}} .arnsmesu-news' => '--arnsmesu-news-lead-h: {{SIZE}}{{UNIT}};' ),
				'description' => __( 'Height of overlay leads. Empty: follows the image shape.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();

		$this->register_query_controls( 5, 30 );
		$this->register_header_controls();
		$this->register_display_controls( true );
		$this->register_more_controls();
		$this->register_mobile_controls();
		$this->register_common_style_controls();
	}

	/** The list style setting that belongs to the chosen layout. */
	private function chosen_list_style( array $s, $layout ) {
		$layouts = ARNSMESU_News_Render::block_layouts();
		$id      = $layouts[ $layout ]['control'];
		return ARNSMESU_News_Render::list_style( $layout, (string) ( $s[ $id ] ?? '' ) );
	}

	protected function render() {
		$s       = $this->get_settings_for_display();
		$layouts = ARNSMESU_News_Render::block_layouts();
		// A layout of ARN Smart Vendix that this edition does not have falls back to the first one.
		$layout  = isset( $layouts[ $s['layout'] ?? '' ] ) ? $s['layout'] : 'lead-list';
		$lead    = 'card' === ( $s['lead_style'] ?? '' ) ? 'card' : 'overlay';
		$list    = $this->chosen_list_style( $s, $layout );
		$header  = $this->header_data( $s );
		$count   = max( 1, min( 30, absint( $s['count'] ?? 5 ) ) );
		$options = $this->item_options( $s );
		$result  = $this->fetch_items( $s, $count );

		if ( ! $result['items'] ) {
			return;
		}
		if ( $result['sample'] ) {
			// Editor only: the stories of the sample newsroom fill the layout.
			$this->editor_notice( __( 'Sample stories: no published post matches these settings yet. Publish posts or change the Posts settings. Visitors see nothing until a post matches.', 'arn-smart-site-utilities-for-elementor' ) );
		}

		$classes = $this->root_classes( $s, array( 'arnsmesu-news-blocks', 'arnsmesu-news-blocks--' . $layout ) );
		echo '<div class="' . esc_attr( $classes ) . '">';
		if ( $header ) {
			echo ARNSMESU_News_Render::header( $header ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the renderer.
		}
		echo '<div class="arnsmesu-news-blocks__body">';
		echo ARNSMESU_News_Render::blocks_body( $layout, $result['items'], $lead, $list, $options ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the renderer.
		echo '</div>';

		if ( 'link' === ( $s['more_mode'] ?? 'none' ) ) {
			$url = $this->more_link_url( $s );
			if ( '' !== $url ) {
				echo '<div class="arnsmesu-news-more"><a class="arnsmesu-news-more__button" href="' . esc_url( $url ) . '">' . esc_html( (string) ( $s['more_text'] ?? '' ) ) . ARNSMESU_News_Render::icon( 'more' ) . '</a></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon.
			}
		}
		echo '</div>';
	}
}

/**
 * ARN News Ticker: a band with a label and the latest headlines scrolling in a
 * loop (frontend-news.js). ARN Smart Vendix adds headlines from a page written by
 * the editors, three more ticker types, four more layouts, one-at-a-time and
 * vertical motions and today's date.
 */
final class ARNSMESU_Elementor_News_Ticker extends ARNSMESU_Elementor_News_Base {

	public function get_name() {
		return 'arnsmesu-news-ticker';
	}

	public function get_title() {
		return __( 'ARN News Ticker', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-posts-ticker';
	}

	public function get_script_depends() {
		return array( 'arnsmesu-news-runtime' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'section_ticker', array( 'label' => __( 'Ticker', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'label',
			array(
				'label'   => __( 'Label', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Breaking News', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'speed',
			array(
				'label'   => __( 'Scroll Speed (pixels per second)', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 20,
				'max'     => 300,
				'default' => 60,
			)
		);
		$this->end_controls_section();

		$this->register_query_controls( 8, 30 );

		$this->start_controls_section(
			'style_ticker',
			array(
				'label' => __( 'Ticker', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		foreach (
			array(
				'accent_color' => array( __( 'Label Background', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-accent' ),
				'accent_text'  => array( __( 'Label Text', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-on-accent' ),
				'band_bg'      => array( __( 'Band Background', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-item-bg' ),
				'title_color'  => array( __( 'Headline Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-title' ),
				'title_hover'  => array( __( 'Headline Hover Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-title-hover' ),
				'border_color' => array( __( 'Border Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-news-border' ),
			) as $id => $control
		) {
			$this->add_control(
				$id,
				array(
					'label'     => $control[0],
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-news' => $control[1] . ': {{VALUE}};' ),
				)
			);
		}
		$this->add_responsive_control(
			'band_height',
			array(
				'label'     => __( 'Band Height', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 28,
						'max' => 90,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-news' => '--arnsmesu-news-ticker-h: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'headline_typography',
				'label'    => __( 'Headline', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-news-ticker__item',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'label'    => __( 'Label', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-news-ticker__label',
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$s      = $this->get_settings_for_display();
		$count  = max( 1, min( 30, absint( $s['count'] ?? 8 ) ) );
		$result = $this->fetch_items( $s, $count );
		if ( ! $result['items'] ) {
			return;
		}
		if ( $result['sample'] ) {
			// Editor only: the headlines of the sample newsroom run in the band.
			$this->editor_notice( __( 'Sample headlines: no published post matches this ticker yet. Publish posts or change the Posts settings. Visitors see nothing until a post matches.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		echo $this->band( $s, $result['items'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in band().
	}

	/**
	 * The band: the label, the headlines and the controls. The arrows step by hand
	 * only with reduced motion, when the runtime shows them; moving content must be
	 * pausable.
	 *
	 * @param array $s     Widget settings.
	 * @param array $items Items in the order they are shown; at least one.
	 * @return string
	 */
	private function band( array $s, array $items ) {
		$config = array(
			'speed' => max( 20, min( 300, absint( $s['speed'] ?? 60 ) ) ),
		);
		$label  = trim( (string) ( $s['label'] ?? '' ) );
		$root   = 'arnsmesu-news arnsmesu-news-ticker arnsmesu-news-ticker--breaking arnsmesu-news-ticker--scroll arnsmesu-news-ticker--layout-band arnsmesu-news-ticker--sep-dot';

		$html = '<div class="' . esc_attr( $root ) . '" data-arnsmesu-news="ticker" data-arnsmesu-news-ticker="' . esc_attr( wp_json_encode( $config ) ) . '">';
		if ( '' !== $label ) {
			$html .= '<span class="arnsmesu-news-ticker__label">' . esc_html( $label ) . '</span>';
		}
		$html .= '<div class="arnsmesu-news-ticker__viewport"><ul class="arnsmesu-news-ticker__list" data-arnsmesu-news-ticker-list aria-label="' . esc_attr( '' !== $label ? $label : __( 'Headlines', 'arn-smart-site-utilities-for-elementor' ) ) . '">';
		foreach ( $items as $i => $item ) {
			$html .= '<li class="arnsmesu-news-ticker__item' . ( 0 === $i ? ' is-active' : '' ) . '">';
			$html .= '<a class="arnsmesu-news-ticker__text" href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['title'] ) . '</a>';
			$html .= '</li>';
		}
		$html .= '</ul></div>';
		$html .= '<div class="arnsmesu-news-ticker__controls">';
		if ( count( $items ) > 1 ) {
			$html .= '<button type="button" class="arnsmesu-news-ticker__button" data-arnsmesu-news-prev aria-label="' . esc_attr__( 'Previous headline', 'arn-smart-site-utilities-for-elementor' ) . '" hidden>' . ARNSMESU_News_Render::icon( 'prev' ) . '</button>';
			$html .= '<button type="button" class="arnsmesu-news-ticker__button" data-arnsmesu-news-next aria-label="' . esc_attr__( 'Next headline', 'arn-smart-site-utilities-for-elementor' ) . '" hidden>' . ARNSMESU_News_Render::icon( 'next' ) . '</button>';
		}
		$html .= '<button type="button" class="arnsmesu-news-ticker__button arnsmesu-news-ticker__pause" data-arnsmesu-news-pause aria-pressed="false" aria-label="' . esc_attr__( 'Pause the ticker', 'arn-smart-site-utilities-for-elementor' ) . '"><span aria-hidden="true"></span></button>';
		$html .= '</div>';
		return $html . '</div>';
	}
}
