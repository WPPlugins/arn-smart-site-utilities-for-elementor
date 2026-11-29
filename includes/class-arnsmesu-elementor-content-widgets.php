<?php
/** Content widgets: the copies of the ARN Smart Vendix content widgets. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class ARNSMESU_Elementor_Content_Base extends ARNSMESU_Elementor_Widget_Base {

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	protected function safe_layout( $value, $allowed, $fallback ) {
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/** Elementor editor or its preview frame. */
	protected function is_editor() {
		$plugin = \Elementor\Plugin::$instance;
		return ( isset( $plugin->editor ) && $plugin->editor->is_edit_mode() )
			|| ( isset( $plugin->preview ) && $plugin->preview->is_preview_mode() );
	}

	protected function add_header_controls() {
		$this->add_control(
			'section_eyebrow',
			array(
				'label'       => __( 'Upper Title', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'label_block' => true,
			)
		);
		$this->add_control(
			'section_title',
			array(
				'label'       => __( 'Section Title', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'label_block' => true,
			)
		);
		$this->add_control(
			'section_title_tag',
			array(
				'label'   => __( 'Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'h2',
				'options' => array(
					'h1'  => 'H1',
					'h2'  => 'H2',
					'h3'  => 'H3',
					'h4'  => 'H4',
					'div' => 'DIV',
				),
			)
		);
		$this->add_control(
			'section_subtitle',
			array(
				'label'       => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'label_block' => true,
			)
		);
		$this->add_control(
			'section_description',
			array(
				'label' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::TEXTAREA,
				'rows'  => 4,
			)
		);
		$this->add_responsive_control(
			'section_align',
			array(
				'label'     => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'start' ),
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'end'    => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'end' ),
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro' => 'text-align:{{VALUE}};' ),
			)
		);
	}

	protected function add_header_style() {
		$this->start_controls_section(
			'heading_style',
			array(
				'label' => __( 'Section Heading', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$color_labels = array(
			'eyebrow'     => __( 'Upper Title Color', 'arn-smart-site-utilities-for-elementor' ),
			'title'       => __( 'Title Color', 'arn-smart-site-utilities-for-elementor' ),
			'subtitle'    => __( 'Subtitle Color', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Description Color', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( $color_labels as $key => $label ) {
			$this->add_control(
				'section_' . $key . '_color',
				array(
					'label'     => $label,
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro__' . $key => 'color:{{VALUE}};' ),
				)
			);
			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				array(
					'name'     => 'section_' . $key . '_typography',
					'selector' => '{{WRAPPER}} .arnsmesu-widget-intro__' . $key,
				)
			);
		}
		$this->add_responsive_control(
			'heading_spacing',
			array(
				'label'     => __( 'Bottom Spacing', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 160,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro' => 'margin-block-end:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render_header( $s ) {
		if ( empty( $s['section_eyebrow'] ) && empty( $s['section_title'] ) && empty( $s['section_subtitle'] ) && empty( $s['section_description'] ) ) {
			return;
		}
		$tag = in_array( $s['section_title_tag'], array( 'h1', 'h2', 'h3', 'h4', 'div' ), true ) ? $s['section_title_tag'] : 'h2';

		echo '<header class="arnsmesu-widget-intro">';
		if ( ! empty( $s['section_eyebrow'] ) ) {
			echo '<div class="arnsmesu-widget-intro__eyebrow">' . esc_html( $s['section_eyebrow'] ) . '</div>';
		}
		if ( ! empty( $s['section_title'] ) ) {
			echo '<' . esc_attr( $tag ) . ' class="arnsmesu-widget-intro__title">' . esc_html( $s['section_title'] ) . '</' . esc_attr( $tag ) . '>';
		}
		if ( ! empty( $s['section_subtitle'] ) ) {
			echo '<div class="arnsmesu-widget-intro__subtitle">' . esc_html( $s['section_subtitle'] ) . '</div>';
		}
		if ( ! empty( $s['section_description'] ) ) {
			echo '<div class="arnsmesu-widget-intro__description">' . wp_kses_post( wpautop( $s['section_description'] ) ) . '</div>';
		}
		echo '</header>';
	}
}

final class ARNSMESU_Elementor_Content_Grid extends ARNSMESU_Elementor_Content_Base {

	/** Statuses an editor also sees in the Elementor editor and in previews; visitors only see published content. */
	const PREVIEW_STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/** Most cards the grid prints. */
	const MAX_ITEMS = 24;

	/** Layouts of this edition; ARN Smart Vendix also has Editorial Grid, Masonry and Carousel. */
	const LAYOUTS = array( 'cards', 'list' );

	public function get_name() {
		return 'arnsmesu-content-grid';
	}

	public function get_title() {
		return __( 'ARN Post / Content Grid', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-posts-grid';
	}

	public function get_style_depends() {
		return array( 'arnsmesu-content', 'arnsmesu-content-grid' );
	}

	/**
	 * Allow only genuinely viewable content types.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	private static function is_allowed_post_type( $post_type ) {
		$object  = get_post_type_object( $post_type );
		$blocked = array( 'attachment', 'elementor_library', 'e-landing-page', 'wp_template', 'wp_template_part' );

		return $object && ! in_array( $post_type, $blocked, true ) && is_post_type_viewable( $object );
	}

	private static function post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type => $object ) {
			if ( self::is_allowed_post_type( $type ) ) {
				$out[ $type ] = $object->labels->name;
			}
		}
		return $out;
	}

	/**
	 * Taxonomy of the topic label: categories for posts, otherwise the first
	 * public hierarchical taxonomy of the content type.
	 *
	 * @param string $post_type Post type name.
	 * @return string Taxonomy name, or '' when the type has none.
	 */
	private static function topic_taxonomy( $post_type ) {
		if ( 'post' === $post_type ) {
			return 'category';
		}
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
			if ( $taxonomy->public && $taxonomy->hierarchical ) {
				return $taxonomy->name;
			}
		}
		return '';
	}

	protected function register_controls() {
		$this->start_controls_section( 'heading', array( 'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_header_controls();
		$this->end_controls_section();

		$this->start_controls_section( 'query', array( 'label' => __( 'Content', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'post_type',
			array(
				'label'   => __( 'Post Type', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'post',
				'options' => self::post_types(),
			)
		);
		$this->add_control(
			'count',
			array(
				'label'   => __( 'Items', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => self::MAX_ITEMS,
				'default' => 6,
			)
		);
		$this->add_control(
			'category',
			array(
				'label'     => __( 'Category Slug', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'condition' => array( 'post_type' => 'post' ),
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'cards',
				'options' => array(
					'cards' => __( 'Clean Cards', 'arn-smart-site-utilities-for-elementor' ),
					'list'  => __( 'Horizontal List', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'excerpt',
			array(
				'label'        => __( 'Show Excerpt', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->add_control(
			'show_topic',
			array(
				'label'        => __( 'Show Topic Label', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'The card\'s category, linked to its archive. Other content types use their first category-like taxonomy.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_item_title_tag_control( 'card_title_tag', __( 'Card Title HTML Tag', 'arn-smart-site-utilities-for-elementor' ) );
		$this->add_control(
			'read_more',
			array(
				'label'       => __( 'Read More Label', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Read more', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Empty: the default label in the site language.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		// Off by default: Elementor keeps a setting at its default out of the saved data,
		// so a default of "on" would move the link on every grid built before.
		$this->add_control(
			'read_more_bottom',
			array(
				'label'        => __( 'Read More at Card Bottom', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Cards of one row are equally tall; this puts their Read More links on one line at the bottom.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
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
				),
				'selectors'      => array( '{{WRAPPER}} .arnsmesu-content-grid .arnsmesu-content-grid__items' => 'grid-template-columns:repeat({{VALUE}},minmax(0,1fr));' ),
			)
		);
		// ARN Smart Vendix pages the grid with "Load More" by default. Elementor saves this
		// value with every element, so a grid built here keeps its look when Vendix draws it.
		$this->add_control(
			'pagination',
			array(
				'type'         => \Elementor\Controls_Manager::HIDDEN,
				'default'      => 'none',
				'save_default' => true,
			)
		);
		$this->end_controls_section();

		$this->register_empty_controls();
		$this->add_header_style();
		$this->register_card_style_controls();
	}

	/** Message shown when there is nothing to list. */
	private function register_empty_controls() {
		$this->start_controls_section( 'empty_state', array( 'label' => __( 'When Empty', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'empty_message',
			array(
				'label'       => __( 'Message', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'default'     => '',
				'placeholder' => __( 'No content to show yet.', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Empty: the default message in the site language.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'empty_hide',
			array(
				'label'        => __( 'Hide for Visitors When Empty', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Visitors then see neither the grid nor its heading. The Elementor editor and previews always show the message.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	private function register_card_style_controls() {
		$this->start_controls_section(
			'card_style',
			array(
				'label' => __( 'Cards', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'gap',
			array(
				'label'     => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-content-grid__items' => 'gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'card_alignment',
			array(
				'label'     => __( 'Content Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array(
						'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'start' ),
					),
					'center' => array(
						'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'end'    => array(
						'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => self::inline_side_icon( 'eicon-text-align-', 'end' ),
					),
				),
				// The variable keeps the Read More link at the card bottom (read_more_bottom) on the same side.
				'selectors' => array( '{{WRAPPER}} .arnsmesu-content-card__body' => 'text-align:{{VALUE}};--arnsmesu-content-card-align:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'card_bg',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-content-card' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .arnsmesu-content-card',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-content-card',
			)
		);
		$this->add_responsive_control(
			'card_radius',
			array(
				'label'     => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-content-card' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'card_padding',
			array(
				'label'     => __( 'Content Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-content-card__body' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Title Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-content-card .arnsmesu-item-title' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-content-card .arnsmesu-item-title',
			)
		);
		$this->add_control(
			'topic_color',
			array(
				'label'     => __( 'Topic Label Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-content-card .arnsmesu-content-card__topic' => 'color:{{VALUE}};' ),
				'separator' => 'before',
				'condition' => array( 'show_topic' => 'yes' ),
			)
		);
		$this->add_control(
			'topic_background',
			array(
				'label'     => __( 'Topic Label Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-content-card .arnsmesu-content-card__topic' => 'background-color:{{VALUE}};' ),
				'condition' => array( 'show_topic' => 'yes' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$s        = $this->get_settings_for_display();
		$type     = self::is_allowed_post_type( $s['post_type'] ) ? $s['post_type'] : 'post';
		$count    = max( 1, min( self::MAX_ITEMS, (int) $s['count'] ) );
		$excerpt  = 'yes' === $s['excerpt'];
		$button   = (string) $s['read_more'];
		$tag      = $this->item_title_tag( $s, 'card_title_tag' );
		$topic    = 'yes' === ( isset( $s['show_topic'] ) ? $s['show_topic'] : '' );
		$category = 'post' === $type ? sanitize_title( (string) $s['category'] ) : '';
		// A translated page keeps its original's settings: the category of the slug in the visitor's language (VDX-D-03).
		if ( '' !== $category && class_exists( 'ARNSMESU_Multilingual_Ids' ) ) {
			$category = ARNSMESU_Multilingual_Ids::term_slug( $category, 'category' );
		}
		// Editors also see drafts and scheduled content in the Elementor editor and in previews, visitors never.
		$preview = ( $this->is_editor() || is_preview() ) && current_user_can( 'edit_posts' );

		$args = array(
			'post_type'              => $type,
			'post_status'            => $preview && $this->can_edit_others( $type ) ? self::PREVIEW_STATUSES : 'publish',
			'posts_per_page'         => $count,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			// Terms are read only for the topic label.
			'update_post_term_cache' => $topic,
		);
		if ( '' !== $category ) {
			$args['category_name'] = $category;
		}
		// Products as the shop lists them: none hidden from the catalog, none out of stock while the store hides those.
		if ( 'product' === $type && function_exists( 'wc_get_product_visibility_term_ids' ) ) {
			$hidden = wc_get_product_visibility_term_ids();
			$terms  = array( isset( $hidden['exclude-from-catalog'] ) ? $hidden['exclude-from-catalog'] : 0 );
			if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && isset( $hidden['outofstock'] ) ) {
				$terms[] = $hidden['outofstock'];
			}
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- WooCommerce's catalog visibility, as its own shop query applies it.
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => array_values( array_filter( array_map( 'intval', $terms ) ) ),
					'operator' => 'NOT IN',
				),
			);
		}
		$query = new \WP_Query( $args );

		$empty = ! $query->have_posts();
		// An empty grid leaves no empty section behind for visitors.
		if ( $empty && ! $preview && 'yes' === ( isset( $s['empty_hide'] ) ? $s['empty_hide'] : '' ) ) {
			return;
		}

		$layout = $this->safe_layout( $s['layout'], self::LAYOUTS, 'cards' );
		$this->render_header( $s );

		$classes = 'arnsmesu-content-grid arnsmesu-content-grid--' . $layout;
		if ( 'yes' === ( isset( $s['read_more_bottom'] ) ? $s['read_more_bottom'] : '' ) ) {
			$classes .= ' arnsmesu-content-grid--more-bottom';
		}
		echo '<div class="' . esc_attr( $classes ) . '">';
		echo '<div class="arnsmesu-content-grid__items">';
		while ( $query->have_posts() ) {
			$query->the_post();
			self::render_card( $excerpt, $button, $tag, $topic );
		}
		wp_reset_postdata();
		echo '</div>';

		if ( $empty ) {
			echo '<p class="arnsmesu-content-grid__empty">' . nl2br( esc_html( $this->empty_message( $s ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped before nl2br().
		}
		echo '</div>';
	}

	/**
	 * Whether the user may edit other people's content of this type, and so may
	 * see its drafts in the grid.
	 *
	 * @param string $type Post type.
	 * @return bool
	 */
	private function can_edit_others( $type ) {
		$object = get_post_type_object( $type );
		return $object && current_user_can( $object->cap->edit_others_posts );
	}

	private function empty_message( array $s ) {
		$message = isset( $s['empty_message'] ) ? trim( (string) $s['empty_message'] ) : '';
		return '' !== $message ? $message : __( 'No content to show yet.', 'arn-smart-site-utilities-for-elementor' );
	}

	/**
	 * One content card of the current loop item.
	 *
	 * @param bool   $show_excerpt Whether the card shows the excerpt.
	 * @param string $button_label "Read more" label; empty for the translated default.
	 * @param string $title_tag    Card title tag, already checked.
	 * @param bool   $show_topic   Whether the card shows its topic (category) label.
	 */
	private static function render_card( $show_excerpt, $button_label, $title_tag, $show_topic ) {
		$url   = get_permalink();
		$title = get_the_title();
		?>
		<article class="arnsmesu-content-card">
			<a class="arnsmesu-content-card__media" href="<?php echo esc_url( $url ); ?>">
				<?php
				if ( has_post_thumbnail() ) {
					the_post_thumbnail(
						'large',
						array(
							'loading'  => 'lazy',
							'decoding' => 'async',
							'alt'      => trim( wp_strip_all_tags( $title ) ),
						)
					);
				}
				?>
			</a>
			<div class="arnsmesu-content-card__body">
				<?php
				// The labels share one line, also when the body lays its parts out as a column (Read More at Card Bottom).
				$labels = self::card_labels( $show_topic );
				if ( '' !== $labels ) {
					echo '<div class="arnsmesu-content-card__labels">' . $labels . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- card_labels() escapes each label.
				}
				?>
				<div class="arnsmesu-content-card__meta"><?php echo esc_html( get_the_date() ); ?></div>
				<<?php echo esc_attr( $title_tag ); ?> class="arnsmesu-item-title"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $title ); ?></a></<?php echo esc_attr( $title_tag ); ?>>
				<?php if ( $show_excerpt ) : ?>
					<p><?php echo esc_html( wp_trim_words( get_the_excerpt(), 22 ) ); ?></p>
				<?php endif; ?>
				<a class="arnsmesu-content-card__more" href="<?php echo esc_url( $url ); ?>">
					<?php echo esc_html( '' !== $button_label ? $button_label : __( 'Read more', 'arn-smart-site-utilities-for-elementor' ) ); ?>
				</a>
			</div>
		</article>
		<?php
	}

	/**
	 * Status label of an unpublished card (only editors see those, in the
	 * Elementor editor and in previews) and the topic label.
	 *
	 * @param bool $show_topic Whether the card shows its topic label.
	 * @return string Escaped markup, empty for a card without labels.
	 */
	private static function card_labels( $show_topic ) {
		$labels = '';
		$status = (string) get_post_status();
		if ( 'publish' !== $status ) {
			$status_object = get_post_status_object( $status );
			$labels       .= '<span class="arnsmesu-content-card__status">' . esc_html( $status_object ? $status_object->label : $status ) . '</span>';
		}

		$term = $show_topic ? self::topic_term() : null;
		if ( $term ) {
			$link = get_term_link( $term );
			if ( is_wp_error( $link ) ) {
				$labels .= '<span class="arnsmesu-content-card__topic">' . esc_html( $term->name ) . '</span>';
			} else {
				$labels .= '<a class="arnsmesu-content-card__topic" href="' . esc_url( $link ) . '">' . esc_html( $term->name ) . '</a>';
			}
		}
		return $labels;
	}

	/**
	 * Topic of the current loop item: its first category, or the first term of
	 * its type's topic taxonomy. The default category ("Uncategorized") is used
	 * only when the post has no other category.
	 *
	 * @return WP_Term|null
	 */
	private static function topic_term() {
		$taxonomy = self::topic_taxonomy( (string) get_post_type() );
		if ( '' === $taxonomy ) {
			return null;
		}
		$terms = get_the_terms( get_the_ID(), $taxonomy );
		if ( ! is_array( $terms ) || ! $terms ) {
			return null;
		}
		if ( 'category' === $taxonomy && count( $terms ) > 1 ) {
			$default = (int) get_option( 'default_category' );
			foreach ( $terms as $term ) {
				if ( (int) $term->term_id !== $default ) {
					return $term;
				}
			}
		}
		return $terms[0];
	}
}

final class ARNSMESU_Elementor_Breadcrumbs extends ARNSMESU_Elementor_Content_Base {

	/** Layouts of this edition; ARN Smart Vendix also has Back + Path and Centered. */
	const LAYOUTS = array( 'minimal', 'rounded' );

	public function get_name() {
		return 'arnsmesu-breadcrumbs';
	}

	public function get_title() {
		return __( 'ARN Breadcrumbs', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-navigation-horizontal';
	}

	public function get_style_depends() {
		return array_merge( array( 'arnsmesu-breadcrumbs' ), ARNSMESU_Icon_Library::style_handles() );
	}

	protected function register_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Breadcrumbs', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'home_text',
			array(
				'label'   => __( 'Home Label', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Home', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'home_icon',
			array(
				'label' => __( 'Home Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			)
		);
		$this->add_control(
			'separator',
			array(
				'label'   => __( 'Separator', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '/',
			)
		);
		$this->add_control(
			'show_current',
			array(
				'label'        => __( 'Show Current Page', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'     => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'minimal',
				'options'   => array(
					'minimal' => __( 'Minimal', 'arn-smart-site-utilities-for-elementor' ),
					'rounded' => __( 'Rounded Trail', 'arn-smart-site-utilities-for-elementor' ),
				),
				'separator' => 'before',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style',
			array(
				'label' => __( 'Style', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'link_color',
			array(
				'label'     => __( 'Link Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-breadcrumbs a' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'current_color',
			array(
				'label'     => __( 'Current Page Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-breadcrumbs [aria-current="page"]' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'separator_color',
			array(
				'label'     => __( 'Separator Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-breadcrumbs b' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'typography',
				'selector' => '{{WRAPPER}} .arnsmesu-breadcrumbs',
			)
		);
		$this->add_responsive_control(
			'gap',
			array(
				'label'     => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-breadcrumbs ol,{{WRAPPER}} .arnsmesu-breadcrumbs li' => 'gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		if ( is_front_page() ) {
			return;
		}
		$s      = $this->get_settings_for_display();
		$items  = ARNSMESU_Breadcrumb_Trail::items( $s );
		$last   = count( $items ) - 1;
		$layout = $this->safe_layout( $s['layout'], self::LAYOUTS, 'minimal' );

		echo '<nav class="arnsmesu-breadcrumbs arnsmesu-breadcrumbs--' . esc_attr( $layout ) . '" aria-label="' . esc_attr__( 'Breadcrumb', 'arn-smart-site-utilities-for-elementor' ) . '"><ol>';
		foreach ( $items as $index => $item ) {
			echo '<li>';
			$this->render_item( $item, 0 === $index && is_array( $s['home_icon'] ) ? $s['home_icon'] : array() );
			// The separator follows the reading direction: the list is a flex row, and
			// mirrored characters such as › turn around on RTL pages by themselves.
			if ( $index < $last ) {
				echo '<b aria-hidden="true">' . esc_html( $s['separator'] ) . '</b>';
			}
			echo '</li>';
		}
		echo '</ol></nav>';
	}

	/**
	 * One step: the current page or a link.
	 *
	 * @param array $item Trail item from ARNSMESU_Breadcrumb_Trail::items().
	 * @param array $icon Home icon setting, empty for the other steps.
	 */
	private function render_item( array $item, array $icon ) {
		if ( $item['current'] ) {
			echo '<span aria-current="page">' . esc_html( $item['label'] ) . '</span>';
			return;
		}

		echo '<a href="' . esc_url( $item['url'] ) . '">';
		if ( ! empty( $icon['value'] ) ) {
			\Elementor\Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) );
		}
		echo '<span>' . esc_html( $item['label'] ) . '</span></a>';
	}
}
