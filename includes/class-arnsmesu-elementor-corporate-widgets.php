<?php
/**
 * Corporate widgets: the copies of the ARN Smart Vendix Team Members, Pricing Table,
 * Contact Cards and Process / Timeline widgets.
 *
 * The control IDs, repeater fields and defaults are the Vendix ones, so an element
 * built here keeps its look when ARN Smart Vendix draws it. The layouts and options
 * that stay in ARN Smart Vendix are left out.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class ARNSMESU_Elementor_Corporate_Base extends ARNSMESU_Elementor_Widget_Base {

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	/**
	 * The section heading styles are in frontend-core.css (every widget loads it), the widget
	 * styles in frontend-corporate.css, the Pricing Table's in frontend-pricing-table.css.
	 */
	public function get_style_depends() {
		$handle = 'arnsmesu-pricing-table' === $this->get_name() ? 'arnsmesu-pricing-table' : 'arnsmesu-corporate';
		return array_merge( array( $handle ), ARNSMESU_Icon_Library::style_handles() );
	}

	protected function safe_layout( $value, $allowed, $fallback ) {
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * A sample drawing of the default content, shipped with the plugin under the
	 * same name as in ARN Smart Vendix.
	 *
	 * @param string $folder Folder under assets/img/demo/.
	 * @param string $name   File name without .svg.
	 * @return array Elementor media value.
	 */
	protected static function demo_media( $folder, $name ) {
		return array( 'url' => ARNSMESU_URL . 'assets/img/demo/' . $folder . '/' . $name . '.svg' );
	}

	/**
	 * The script of the Pricing Table's monthly / yearly switch and the Plan
	 * Comparison's plan switcher (assets/js/frontend-interactions.js), registered the
	 * first time a page asks for one of them.
	 *
	 * @return string Script handle.
	 */
	protected static function interactions_runtime() {
		if ( ! wp_script_is( 'arnsmesu-interactions-runtime', 'registered' ) ) {
			wp_register_script( 'arnsmesu-interactions-runtime', ARNSMESU_URL . 'assets/js/frontend-interactions.js', array( 'elementor-frontend', 'arnsmesu-frontend' ), ARNSMESU_VERSION, true );
		}
		return 'arnsmesu-interactions-runtime';
	}

	protected function add_intro_controls( $default_title = '' ) {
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
				'default'     => $default_title,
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
				'default'   => 'start',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro' => 'text-align:{{VALUE}};' ),
			)
		);
	}

	protected function add_intro_style_controls() {
		$this->start_controls_section(
			'intro_style',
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
				'intro_' . $key . '_color',
				array(
					'label'     => $label,
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro__' . $key => 'color:{{VALUE}};' ),
				)
			);
			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				array(
					'name'     => 'intro_' . $key . '_typography',
					'selector' => '{{WRAPPER}} .arnsmesu-widget-intro__' . $key,
				)
			);
		}
		$this->add_responsive_control(
			'intro_spacing',
			array(
				'label'     => __( 'Bottom Spacing', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 160,
					),
				),
				'default'   => array( 'size' => 32 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-widget-intro' => 'margin-block-end:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'intro_max_width',
			array(
				'label'      => __( 'Maximum Width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 280,
						'max' => 1200,
					),
					'%'  => array(
						'min' => 20,
						'max' => 100,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-widget-intro' => 'max-width:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render_intro( $s ) {
		if ( empty( $s['section_eyebrow'] ) && empty( $s['section_title'] ) && empty( $s['section_subtitle'] ) && empty( $s['section_description'] ) ) {
			return;
		}
		$tag = in_array( $s['section_title_tag'], array( 'h1', 'h2', 'h3', 'h4', 'div' ), true ) ? $s['section_title_tag'] : 'h2';
		echo '<header class="arnsmesu-widget-intro">';
		if ( ! empty( $s['section_eyebrow'] ) ) {
			echo '<div class="arnsmesu-widget-intro__eyebrow">' . esc_html( $s['section_eyebrow'] ) . '</div>';
		}
		if ( ! empty( $s['section_title'] ) ) {
			echo '<'
				. esc_attr( $tag )
				. ' class="arnsmesu-widget-intro__title">'
				. esc_html( $s['section_title'] )
				. '</'
				. esc_attr( $tag )
				. '>';
		}
		if ( ! empty( $s['section_subtitle'] ) ) {
			echo '<div class="arnsmesu-widget-intro__subtitle">' . esc_html( $s['section_subtitle'] ) . '</div>';
		}
		if ( ! empty( $s['section_description'] ) ) {
			echo '<div class="arnsmesu-widget-intro__description">'
				. wp_kses_post( wpautop( $s['section_description'] ) )
				. '</div>';
		}
		echo '</header>';
	}

	protected function image( $item, $key, $class, $alt = '' ) {
		if ( empty( $item[ $key ]['url'] ) ) {
			return;
		}
		echo '<img class="'
			. esc_attr( $class )
			. '" src="'
			. esc_url( $item[ $key ]['url'] )
			. '"'
			. ARNSMESU_Image_Loading::size_attributes( $item[ $key ], 'full', 'lazy' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Whole numbers.
			. ' alt="'
			. esc_attr( $alt )
			. '" loading="lazy" decoding="async">';
	}

	protected function url_attrs( $link ) {
		if ( empty( $link['url'] ) ) {
			return '';
		}
		$attrs = ' href="' . esc_url( $link['url'] ) . '"';
		$rels  = array();
		if ( ! empty( $link['is_external'] ) ) {
			$attrs .= ' target="_blank"';
			$rels[] = 'noopener';
			$rels[] = 'noreferrer';
		}
		if ( ! empty( $link['nofollow'] ) ) {
			$rels[] = 'nofollow';
		}
		if ( $rels ) {
			$attrs .= ' rel="' . esc_attr( implode( ' ', array_unique( $rels ) ) ) . '"';
		}
		return $attrs . $this->link_custom_attributes( $link );
	}
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- This class uses escaped values plus url_attrs(), which returns only escaped allowlisted attributes.
final class ARNSMESU_Elementor_Team_Members extends ARNSMESU_Elementor_Corporate_Base {

	/** Layouts of this edition; ARN Smart Vendix also has Photo Overlay, Profile Carousel, Editorial Portrait, Social Profile and Minimal Directory. */
	const LAYOUTS = array( 'classic', 'compact' );

	public function get_name() {
		return 'arnsmesu-team-members';
	}

	public function get_title() {
		return __( 'ARN Team Members', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-person';
	}

	protected function register_controls() {
		$this->start_controls_section(
			'heading',
			array( 'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_intro_controls();
		$this->end_controls_section();
		$this->start_controls_section(
			'content',
			array( 'label' => __( 'Team', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$r = new \Elementor\Repeater();
		// No Department field: it drives the department filters of ARN Smart Vendix.
		$text_fields = array(
			'name'     => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
			'role'     => __( 'Role', 'arn-smart-site-utilities-for-elementor' ),
			'subtitle' => __( 'Short Subtitle', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( $text_fields as $key => $label ) {
			$r->add_control(
				$key,
				array(
					'label'       => $label,
					'type'        => \Elementor\Controls_Manager::TEXT,
					'label_block' => true,
				)
			);
		}
		$r->add_control(
			'photo',
			array(
				'label' => __( 'Photo', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);
		$r->add_control(
			'bio',
			array(
				'label' => __( 'Biography', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::TEXTAREA,
			)
		);
		$r->add_control(
			'email',
			array(
				'label' => __( 'Email', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::TEXT,
			)
		);
		$r->add_control(
			'linkedin',
			array(
				'label' => __( 'LinkedIn', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::URL,
			)
		);
		$r->add_control(
			'profile_link',
			array(
				'label' => __( 'Profile Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::URL,
			)
		);
		$this->add_control(
			'members',
			array(
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ name || "Member" }}}',
				// The physiotherapists of a clinic, with drawn portraits. Elementor saves the list
				// of every widget, so the list only fills new widgets.
				'default'     => array(
					array(
						'name'         => __( 'Nadia Brennan', 'arn-smart-site-utilities-for-elementor' ),
						'role' => __( 'Clinical Lead Physiotherapist', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle' => __(
							'MSc Physiotherapy · 14 years in practice',
							'arn-smart-site-utilities-for-elementor'
						),
						'photo'        => self::demo_media( 'team-members', 'nadia' ),
						'bio' => __(
							'Sees every new patient with back, neck or joint pain first, and writes the plan they follow at home.',
							'arn-smart-site-utilities-for-elementor'
						),
						'email'        => 'nadia@ambrelphysio.example',
						'profile_link' => array( 'url' => '#' ),
					),
					array(
						'name'         => __( 'Tomás Ferreira', 'arn-smart-site-utilities-for-elementor' ),
						'role'         => __( 'Sports Physiotherapist', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle' => __(
							'Former club physio · 9 years in practice',
							'arn-smart-site-utilities-for-elementor'
						),
						'photo'        => self::demo_media( 'team-members', 'tomas' ),
						'bio' => __(
							'Takes runners and weekend players from knee, ankle and shoulder injuries back to full training.',
							'arn-smart-site-utilities-for-elementor'
						),
						'email'        => 'tomas@ambrelphysio.example',
						'profile_link' => array( 'url' => '#' ),
					),
					array(
						'name'         => __( 'Priya Raman', 'arn-smart-site-utilities-for-elementor' ),
						'role' => __( 'Pelvic Health Physiotherapist', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle' => __(
							'Postnatal care · 11 years in practice',
							'arn-smart-site-utilities-for-elementor'
						),
						'photo'        => self::demo_media( 'team-members', 'priya' ),
						'bio' => __(
							'Runs the pregnancy clinic and the Thursday evening class for postnatal recovery.',
							'arn-smart-site-utilities-for-elementor'
						),
						'email'        => 'priya@ambrelphysio.example',
						'profile_link' => array( 'url' => '#' ),
					),
				),
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'classic',
				'options' => array(
					'classic' => __( 'Classic Cards', 'arn-smart-site-utilities-for-elementor' ),
					'compact' => __( 'Compact List', 'arn-smart-site-utilities-for-elementor' ),
				),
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
					'5' => '5',
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-team__grid' => 'grid-template-columns:repeat({{VALUE}},minmax(0,1fr));' ),
			)
		);
		// Empty keeps the ratio of the layout. "Image Height" (Cards style) still wins over a ratio.
		$this->add_responsive_control(
			'photo_ratio',
			array(
				'label'       => __( 'Photo Ratio', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''       => __( 'Layout default', 'arn-smart-site-utilities-for-elementor' ),
					'1 / 1'  => __( 'Square (1:1)', 'arn-smart-site-utilities-for-elementor' ),
					'4 / 5'  => __( 'Portrait (4:5)', 'arn-smart-site-utilities-for-elementor' ),
					'3 / 4'  => __( 'Portrait (3:4)', 'arn-smart-site-utilities-for-elementor' ),
					'2 / 3'  => __( 'Tall portrait (2:3)', 'arn-smart-site-utilities-for-elementor' ),
					'4 / 3'  => __( 'Landscape (4:3)', 'arn-smart-site-utilities-for-elementor' ),
					'16 / 9' => __( 'Wide (16:9)', 'arn-smart-site-utilities-for-elementor' ),
					'auto'   => __( 'Original photo (no cropping)', 'arn-smart-site-utilities-for-elementor' ),
				),
				'description' => __(
					'Layout default: 4:3, Compact List 1:1. Square portraits stay whole with Square or Original.',
					'arn-smart-site-utilities-for-elementor'
				),
				'selectors'   => array( '{{WRAPPER}} .arnsmesu-team__photo' => 'aspect-ratio: {{VALUE}};' ),
				'condition'   => array( 'layout' => array( 'classic', 'compact' ) ),
			)
		);
		// The width of the photo beside the text of the compact list (VDX-P-268).
		$this->add_responsive_control(
			'photo_size',
			array(
				'label'       => __( 'Photo Size', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array(
					'px' => array(
						'min' => 40,
						'max' => 320,
					),
				),
				'description' => __( 'Empty: 140px (112px on phones).', 'arn-smart-site-utilities-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .arnsmesu-team' => '--arnsmesu-team-photo-size: {{SIZE}}{{UNIT}};' ),
				'condition'   => array( 'layout' => array( 'compact' ) ),
			)
		);
		$this->add_item_title_tag_control(
			'name_tag',
			__( 'Name HTML Tag', 'arn-smart-site-utilities-for-elementor' )
		);
		$this->end_controls_section();
		$this->add_intro_style_controls();
		$this->start_controls_section(
			'team_style',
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
				'default'   => array( 'size' => 24 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-team__grid' => 'gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'card_bg',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-team__card' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .arnsmesu-team__card',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-team__card',
			)
		);
		$this->add_responsive_control(
			'card_radius',
			array(
				'label'     => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-team__card' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'content_padding',
			array(
				'label'     => __( 'Content Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-team__content' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'team_content_alignment',
			array(
				'label'     => __( 'Content Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'default'   => 'start',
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
				'selectors' => array( '{{WRAPPER}} .arnsmesu-team__content' => 'text-align:{{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'image_ratio',
			array(
				'label'     => __( 'Image Height', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 120,
						'max' => 700,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-team__photo' => 'height:{{SIZE}}{{UNIT}};aspect-ratio:auto;' ),
			)
		);
		$this->add_control(
			'name_color',
			array(
				'label'     => __( 'Name Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-team .arnsmesu-item-title' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'role_color',
			array(
				'label'     => __( 'Role Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-team__role' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'name_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-team .arnsmesu-item-title',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'role_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-team__role',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * The member photo. Without one, the compact list keeps its place with the
	 * initials of the name, so the row does not squeeze the text into the photo
	 * column. Classic cards stay text cards.
	 */
	private function member_photo( array $member, $layout ) {
		$name = isset( $member['name'] ) ? (string) $member['name'] : '';
		if ( ! empty( $member['photo']['url'] ) || 'compact' !== $layout ) {
			$this->image( $member, 'photo', 'arnsmesu-team__photo', $name );
			return;
		}
		$initials = '';
		foreach ( array_slice( (array) preg_split( '/\s+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY ), 0, 2 ) as $word ) {
			$initials .= function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 1 ) : substr( $word, 0, 1 );
		}
		$initials = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initials ) : strtoupper( $initials );
		echo '<div class="arnsmesu-team__photo arnsmesu-team__photo--initials" aria-hidden="true">'
			. esc_html( $initials )
			. '</div>';
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if ( empty( $s['members'] ) ) {
			return;
		}
		// A layout of ARN Smart Vendix that this edition does not have falls back to Classic Cards.
		$layout = $this->safe_layout( $s['layout'], self::LAYOUTS, 'classic' );
		$this->render_intro( $s );
		echo '<div class="arnsmesu-team arnsmesu-team--' . esc_attr( $layout ) . '">';
		echo '<div class="arnsmesu-team__grid">';
		foreach ( $s['members'] as $m ) {
			echo '<article class="arnsmesu-team__card">';
			$this->member_photo( $m, $layout );
			echo '<div class="arnsmesu-team__content">';
			$name_tag = $this->item_title_tag( $s, 'name_tag' );
			echo '<'
				. esc_attr( $name_tag )
				. ' class="arnsmesu-item-title">'
				. esc_html( isset( $m['name'] ) ? $m['name'] : '' )
				. '</'
				. esc_attr( $name_tag )
				. '>';
			echo '<div class="arnsmesu-team__role">' . esc_html( isset( $m['role'] ) ? $m['role'] : '' ) . '</div>';
			if ( ! empty( $m['subtitle'] ) ) {
				echo '<div class="arnsmesu-team__subtitle">' . esc_html( $m['subtitle'] ) . '</div>';
			}
			if ( ! empty( $m['bio'] ) ) {
				echo '<p>' . esc_html( $m['bio'] ) . '</p>';
			}
			echo '<div class="arnsmesu-team__links">';
			if ( is_email( isset( $m['email'] ) ? $m['email'] : '' ) ) {
				echo '<a href="mailto:'
					. esc_attr( antispambot( $m['email'] ) )
					. '">'
					. esc_html__( 'Email', 'arn-smart-site-utilities-for-elementor' )
					. '</a>';
			}
			if ( ! empty( $m['linkedin']['url'] ) ) {
				echo '<a' . $this->url_attrs( $m['linkedin'] ) . '>LinkedIn</a>';
			}
			if ( ! empty( $m['profile_link']['url'] ) ) {
				echo '<a'
					. $this->url_attrs( $m['profile_link'] )
					. '>'
					. esc_html__( 'View Profile', 'arn-smart-site-utilities-for-elementor' )
					. '</a>';
			}
			echo '</div>';
			echo '</div></article>';
		}
		echo '</div></div>';
	}
}
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- This class uses escaped values plus url_attrs(), which returns only escaped allowlisted attributes.
final class ARNSMESU_Elementor_Pricing_Table extends ARNSMESU_Elementor_Corporate_Base {

	/** Designs of this edition; ARN Smart Vendix also has four more designs and seven earlier ones. */
	const LAYOUTS = array( 'clean-split', 'featured-plan' );

	public function get_name() {
		return 'arnsmesu-pricing-table';
	}

	public function get_title() {
		return __( 'ARN Pricing Table', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-price-table';
	}

	/**
	 * The script of the monthly / yearly switch, only where a table shows it. The
	 * editor asks the type instance of the widget (no settings) and gets it for every
	 * table.
	 */
	public function get_script_depends() {
		if ( $this->is_type_instance() || 'yes' === $this->get_settings( 'toggle' ) ) {
			return array( self::interactions_runtime() );
		}
		return array();
	}

	protected function register_controls() {
		$this->start_controls_section(
			'heading',
			array( 'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_intro_controls();
		$this->end_controls_section();
		$this->start_controls_section(
			'content',
			array( 'label' => __( 'Plans', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$r = new \Elementor\Repeater();
		$text_fields = array(
			'name'        => __( 'Plan Name', 'arn-smart-site-utilities-for-elementor' ),
			'subtitle'    => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
			'monthly'     => __( 'Monthly Price', 'arn-smart-site-utilities-for-elementor' ),
			'yearly'      => __( 'Yearly Price', 'arn-smart-site-utilities-for-elementor' ),
			'period'      => __( 'Period Text', 'arn-smart-site-utilities-for-elementor' ),
			'features'    => __( 'Features (one per line)', 'arn-smart-site-utilities-for-elementor' ),
			'button'      => __( 'Button Text', 'arn-smart-site-utilities-for-elementor' ),
			'badge'       => __( 'Badge', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( $text_fields as $key => $label ) {
			$r->add_control(
				$key,
				array(
					'label' => $label,
					'type' => in_array(
						$key,
						array( 'features', 'description' ),
						true
					) ? \Elementor\Controls_Manager::TEXTAREA : \Elementor\Controls_Manager::TEXT,
				)
			);
		}
		$r->add_control(
			'image',
			array(
				'label' => __( 'Plan Image / Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);
		$r->add_control(
			'icon',
			array(
				'label' => __( 'Plan Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			)
		);
		$r->add_control(
			'link',
			array(
				'label' => __( 'Button Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::URL,
			)
		);
		$r->add_control(
			'featured',
			array(
				'label'        => __( 'Featured', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
			)
		);
		$this->add_control(
			'plans',
			array(
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ name || "Plan" }}}',
				// The monthly retainers of a marketing consultancy. The yearly price is the monthly
				// price with yearly billing (15% less), so the period text stays "/ month". Elementor
				// saves the list of every widget, so the list only fills new widgets.
				'default'     => array(
					array(
						'name'        => __( 'Foundations', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'    => __( 'For a first marketing plan', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __(
							'A clear plan your own team can run.',
							'arn-smart-site-utilities-for-elementor'
						),
						'monthly'     => '950',
						'yearly'      => '810',
						'period'      => __( '/ month', 'arn-smart-site-utilities-for-elementor' ),
						'features' => __(
							"Marketing audit every quarter\nA channel plan for the year\nMonthly strategy call\nEmail replies within two working days",
							'arn-smart-site-utilities-for-elementor'
						),
						'button'      => __( 'Book an intro call', 'arn-smart-site-utilities-for-elementor' ),
						'link'        => array( 'url' => '#' ),
					),
					array(
						'name'        => __( 'Growth', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'    => __( 'For teams ready to grow', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __(
							'We run your paid and email campaigns.',
							'arn-smart-site-utilities-for-elementor'
						),
						'monthly'     => '2,400',
						'yearly'      => '2,040',
						'period'      => __( '/ month', 'arn-smart-site-utilities-for-elementor' ),
						'features' => __(
							"Everything in Foundations\nPaid search and social ads managed\nTwo email campaigns a month\nMonthly results report\nStrategy call every two weeks",
							'arn-smart-site-utilities-for-elementor'
						),
						'button'      => __( 'Start with Growth', 'arn-smart-site-utilities-for-elementor' ),
						'link'        => array( 'url' => '#' ),
						'featured'    => 'yes',
						'badge'       => __( 'Most chosen', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'name'        => __( 'Partner', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'    => __( 'For a marketing team of one', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __(
							'A senior consultant inside your team.',
							'arn-smart-site-utilities-for-elementor'
						),
						'monthly'     => '4,800',
						'yearly'      => '4,080',
						'period'      => __( '/ month', 'arn-smart-site-utilities-for-elementor' ),
						'features' => __(
							"Everything in Growth\nSenior consultant two days a week\nContent calendar and copywriting\nQuarterly board report\nSame-day replies",
							'arn-smart-site-utilities-for-elementor'
						),
						'button'      => __( 'Talk to a consultant', 'arn-smart-site-utilities-for-elementor' ),
						'link'        => array( 'url' => '#' ),
					),
				),
			)
		);
		$this->add_control(
			'currency',
			array(
				'label'   => __( 'Currency', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '$',
			)
		);
		$this->add_control(
			'monthly_label',
			array(
				'label'   => __( 'Monthly Label', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Monthly', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'yearly_label',
			array(
				'label'   => __( 'Yearly Label', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Yearly', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		// On for a new table, as in ARN Smart Vendix. A table built before 4.0.0 saved the
		// switch as off (a hidden setting kept with every element) and keeps it off.
		$this->add_control(
			'toggle',
			array(
				'label'        => __( 'Monthly / Yearly Toggle', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Design Preset', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'clean-split',
				'options' => array(
					'clean-split'   => __( 'Clean Split', 'arn-smart-site-utilities-for-elementor' ),
					'featured-plan' => __( 'Featured Plan', 'arn-smart-site-utilities-for-elementor' ),
				),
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
				'description' => __(
					'The most plans in a row; a narrow column shows fewer.',
					'arn-smart-site-utilities-for-elementor'
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-pricing__grid' => '--arnsmesu-pricing-columns:{{VALUE}};' ),
			)
		);
		$this->add_item_title_tag_control(
			'plan_name_tag',
			__( 'Plan Name HTML Tag', 'arn-smart-site-utilities-for-elementor' )
		);
		$this->end_controls_section();
		$this->add_intro_style_controls();
		$this->start_controls_section(
			'pricing_style',
			array(
				'label' => __( 'Pricing Cards', 'arn-smart-site-utilities-for-elementor' ),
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
				'selectors' => array( '{{WRAPPER}} .arnsmesu-pricing__grid' => 'gap:{{SIZE}}{{UNIT}};--arnsmesu-pricing-gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'card_padding',
			array(
				'label'     => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'pricing_content_alignment',
			array(
				'label'     => __( 'Content Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'default'   => 'center',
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
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-price'         => 'text-align:{{VALUE}};',
					'{{WRAPPER}} .arnsmesu-price__amount' => 'justify-content:{{VALUE}};',
				),
			)
		);
		$this->add_control(
			'card_bg',
			array(
				'label'     => __( 'Card Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price' => 'background-color:{{VALUE}};' ),
			)
		);
		// No default: an empty color leaves the palette accent of the stylesheet.
		// A picked accent keeps the dark text of the badge on it (not the Vendix theme's text for its accent).
		$this->add_control(
			'accent',
			array(
				'label'     => __( 'Accent Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-pricing' => '--arnsmesu-price-accent:{{VALUE}};--arnsmesu-price-on-accent:var(--vendix-color-heading, #111827);' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .arnsmesu-price',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-price',
			)
		);
		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Plan Title Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price .arnsmesu-item-title' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'price_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-price__amount strong',
			)
		);
		$this->add_control(
			'button_bg',
			array(
				'label'     => __( 'Button Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price__button' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_color',
			array(
				'label'     => __( 'Button Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price__button' => 'color:{{VALUE}};' ),
			)
		);
		$this->end_controls_section();
		$this->start_controls_section(
			'pricing_feature_style',
			array(
				'label' => __( 'Features & Icons', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'feature_icon_color',
			array(
				'label'     => __( 'Feature Icon Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price li::before' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'feature_color',
			array(
				'label'     => __( 'Feature Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price li' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'feature_gap',
			array(
				'label'     => __( 'Feature Row Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price ul' => 'gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'feature_divider',
			array(
				'label'        => __( 'Feature Dividers', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'arnsmesu-pricing-dividers-',
			)
		);
		$this->end_controls_section();
		$this->start_controls_section(
			'pricing_button_style',
			array(
				'label' => __( 'Button States', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'button_hover_bg',
			array(
				'label'     => __( 'Hover Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price__button:hover, {{WRAPPER}} .arnsmesu-price__button:focus-visible' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_hover_color',
			array(
				'label'     => __( 'Hover Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price__button:hover, {{WRAPPER}} .arnsmesu-price__button:focus-visible' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'button_border',
				'selector' => '{{WRAPPER}} .arnsmesu-price__button',
			)
		);
		$this->add_responsive_control(
			'button_radius',
			array(
				'label'     => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price__button' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'button_padding',
			array(
				'label'     => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-price__button' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'button_full',
			array(
				'label'        => __( 'Full Width Button', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'arnsmesu-pricing-button-full-',
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if ( empty( $s['plans'] ) ) {
			return;
		}
		$this->render_intro( $s );
		// A design of ARN Smart Vendix that this edition does not have falls back to Clean Split.
		$layout = $this->safe_layout( $s['layout'], self::LAYOUTS, 'clean-split' );
		echo '<div class="arnsmesu-pricing arnsmesu-pricing--' . esc_attr( $layout ) . '" data-arnsmesu-pricing>';
		if ( 'yes' === $s['toggle'] ) {
			echo '<div class="arnsmesu-pricing__toggle" role="group" aria-label="'
				. esc_attr__( 'Billing period', 'arn-smart-site-utilities-for-elementor' )
				. '">';
			echo '<button class="is-active" type="button" data-period="monthly" aria-pressed="true">'
				. esc_html( $s['monthly_label'] )
				. '</button>';
			echo '<button type="button" data-period="yearly" aria-pressed="false">'
				. esc_html( $s['yearly_label'] )
				. '</button>';
			echo '</div>';
		}
		echo '<div class="arnsmesu-pricing__grid">';
		foreach ( $s['plans'] as $p ) {
			$featured = 'yes' === ( isset( $p['featured'] ) ? $p['featured'] : '' );
			echo '<article class="arnsmesu-price' . ( $featured ? ' is-featured' : '' ) . '">';
			if ( ! empty( $p['badge'] ) ) {
				echo '<span class="arnsmesu-price__badge">' . esc_html( $p['badge'] ) . '</span>';
			}
			if ( ! empty( $p['image']['url'] ) ) {
				echo '<img class="arnsmesu-price__image" src="'
					. esc_url( $p['image']['url'] )
					. '"'
					. ARNSMESU_Image_Loading::size_attributes( $p['image'], 'full', 'lazy' )
					. ' alt="" loading="lazy" decoding="async">';
			} elseif ( ! empty( $p['icon']['value'] ) ) {
				echo '<div class="arnsmesu-price__icon">';
				\Elementor\Icons_Manager::render_icon( $p['icon'], array( 'aria-hidden' => 'true' ) );
				echo '</div>';
			}
			$plan_tag = $this->item_title_tag( $s, 'plan_name_tag' );
			echo '<'
				. esc_attr( $plan_tag )
				. ' class="arnsmesu-item-title">'
				. esc_html( isset( $p['name'] ) ? $p['name'] : '' )
				. '</'
				. esc_attr( $plan_tag )
				. '>';
			if ( ! empty( $p['subtitle'] ) ) {
				echo '<div class="arnsmesu-price__subtitle">' . esc_html( $p['subtitle'] ) . '</div>';
			}
			if ( ! empty( $p['description'] ) ) {
				echo '<p>' . esc_html( $p['description'] ) . '</p>';
			}
			$monthly = isset( $p['monthly'] ) ? $p['monthly'] : '';
			$yearly  = isset( $p['yearly'] ) ? $p['yearly'] : '';
			echo '<div class="arnsmesu-price__amount">';
			echo '<span>' . esc_html( $s['currency'] ) . '</span>';
			echo '<strong data-monthly="'
				. esc_attr( $monthly )
				. '" data-yearly="'
				. esc_attr( $yearly )
				. '">'
				. esc_html( $monthly )
				. '</strong>';
			echo '<small>'
				. esc_html( ! empty( $p['period'] ) ? $p['period'] : __(
					'/ month',
					'arn-smart-site-utilities-for-elementor'
				) )
				. '</small>';
			echo '</div>';
			echo '<ul>';
			foreach ( preg_split( '/\r\n|\r|\n/', isset( $p['features'] ) ? $p['features'] : '' ) as $feature ) {
				if ( trim( $feature ) ) {
					echo '<li>' . esc_html( trim( $feature ) ) . '</li>';
				}
			}
			echo '</ul>';
			if ( ! empty( $p['button'] ) && ! empty( $p['link']['url'] ) ) {
				echo '<a class="arnsmesu-price__button"'
					. $this->url_attrs( $p['link'] )
					. '>'
					. esc_html( $p['button'] )
					. '</a>';
			}
			echo '</article>';
		}
		echo '</div></div>';
	}
}
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- This class uses escaped values plus url_attrs(), which returns only escaped allowlisted attributes.
final class ARNSMESU_Elementor_Contact_Cards extends ARNSMESU_Elementor_Corporate_Base {

	/** Layouts of this edition; ARN Smart Vendix also has Person Cards, Carousel, Map Focus, Glass Panel and Split Identity. */
	const LAYOUTS = array( 'branch', 'compact' );

	public function get_name() {
		return 'arnsmesu-contact-cards';
	}

	public function get_title() {
		return __( 'ARN Contact Cards', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-info-box';
	}

	protected function register_controls() {
		$this->start_controls_section(
			'heading',
			array( 'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_intro_controls();
		$this->end_controls_section();
		$this->start_controls_section(
			'content',
			array( 'label' => __( 'Contacts', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$r = new \Elementor\Repeater();
		$text_fields = array(
			'title'       => __( 'Name / Branch', 'arn-smart-site-utilities-for-elementor' ),
			'subtitle'    => __( 'Department / Role', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
			'phone'       => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
			'email'       => __( 'Email', 'arn-smart-site-utilities-for-elementor' ),
			'address'     => __( 'Address', 'arn-smart-site-utilities-for-elementor' ),
			'hours'       => __( 'Working Hours', 'arn-smart-site-utilities-for-elementor' ),
			'button_text' => __( 'Directions Button Text', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( $text_fields as $key => $label ) {
			$r->add_control(
				$key,
				array(
					'label' => $label,
					'type' => in_array(
						$key,
						array( 'description', 'address' ),
						true
					) ? \Elementor\Controls_Manager::TEXTAREA : \Elementor\Controls_Manager::TEXT,
				)
			);
		}
		$r->add_control(
			'image',
			array(
				'label' => __( 'Image', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);
		$r->add_control(
			'icon',
			array(
				'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			)
		);
		$r->add_control(
			'map',
			array(
				'label' => __( 'Map / Directions Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::URL,
			)
		);
		// A button with its own link (contact form, booking page…), separate from the map / directions link.
		$r->add_control(
			'cta_text',
			array(
				'label'       => __( 'Button Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'separator'   => 'before',
				'label_block' => true,
			)
		);
		$r->add_control(
			'cta_link',
			array(
				'label'       => __( 'Button Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'description' => __(
					'The button appears when it has a text and a link.',
					'arn-smart-site-utilities-for-elementor'
				),
			)
		);
		$this->add_control(
			'cards',
			array(
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title || "Contact" }}}',
				// The three offices of an estate agency, with drawn shopfronts. The phone numbers are
				// in the range kept for fiction. Elementor saves the list of every widget, so the list
				// only fills new widgets.
				'default'     => array(
					array(
						'title'       => __( 'Old Town Office', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'    => __( 'Sales and valuations', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __(
							'Free valuations within 48 hours and viewings six days a week.',
							'arn-smart-site-utilities-for-elementor'
						),
						'phone'       => '+44 20 7946 0321',
						'email'       => 'oldtown@brindlehart.example',
						'address' => __( "14 Market Row\nEllingham EL1 4RT", 'arn-smart-site-utilities-for-elementor' ),
						'hours'       => __( 'Mon–Sat 9:00–17:30', 'arn-smart-site-utilities-for-elementor' ),
						'image'       => self::demo_media( 'contact-cards', 'old-town' ),
						'map'         => array( 'url' => '#' ),
						'button_text' => __( 'Get directions', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'title'       => __( 'Riverside Office', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle' => __(
							'Lettings and property management',
							'arn-smart-site-utilities-for-elementor'
						),
						'description' => __(
							'Tenant find, rent collection and a 24-hour repairs line for landlords.',
							'arn-smart-site-utilities-for-elementor'
						),
						'phone'       => '+44 20 7946 0458',
						'email'       => 'lettings@brindlehart.example',
						'address' => __( "3 Quay Walk\nEllingham EL2 7QA", 'arn-smart-site-utilities-for-elementor' ),
						'hours'       => __( 'Mon–Fri 8:30–18:00', 'arn-smart-site-utilities-for-elementor' ),
						'image'       => self::demo_media( 'contact-cards', 'riverside' ),
						'map'         => array( 'url' => '#' ),
						'button_text' => __( 'Get directions', 'arn-smart-site-utilities-for-elementor' ),
					),
					array(
						'title'       => __( 'New Homes Desk', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'    => __( 'New builds and part exchange', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __(
							'Show homes at Station Square, open every weekend.',
							'arn-smart-site-utilities-for-elementor'
						),
						'phone'       => '+44 20 7946 0716',
						'email'       => 'newhomes@brindlehart.example',
						'address' => __(
							"Unit 6, Station Square\nEllingham EL1 2HS",
							'arn-smart-site-utilities-for-elementor'
						),
						'hours'       => __( 'Thu–Sun 10:00–16:00', 'arn-smart-site-utilities-for-elementor' ),
						'image'       => self::demo_media( 'contact-cards', 'new-homes' ),
						'map'         => array( 'url' => '#' ),
						'button_text' => __( 'Get directions', 'arn-smart-site-utilities-for-elementor' ),
					),
				),
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'branch',
				'options' => array(
					'branch'  => __( 'Branch Cards', 'arn-smart-site-utilities-for-elementor' ),
					'compact' => __( 'Compact Rows', 'arn-smart-site-utilities-for-elementor' ),
				),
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
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-cards__grid' => 'grid-template-columns:repeat({{VALUE}},minmax(0,1fr));' ),
			)
		);
		$this->add_item_title_tag_control(
			'contact_title_tag',
			__( 'Name / Branch HTML Tag', 'arn-smart-site-utilities-for-elementor' )
		);
		$this->end_controls_section();
		$this->add_intro_style_controls();
		$this->start_controls_section(
			'contact_style',
			array(
				'label' => __( 'Contact Cards', 'arn-smart-site-utilities-for-elementor' ),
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
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-cards__grid' => 'gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'padding',
			array(
				'label'     => __( 'Content Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card__body' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'contact_content_alignment',
			array(
				'label'     => __( 'Content Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'default'   => 'start',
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
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-contact-card__body' => 'text-align:{{VALUE}};',
					'{{WRAPPER}} .arnsmesu-contact-card'       => '--arnsmesu-contact-align:{{VALUE}};',
				),
			)
		);
		$this->add_control(
			'bg',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'border',
				'selector' => '{{WRAPPER}} .arnsmesu-contact-card',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-contact-card',
			)
		);
		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Title Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card .arnsmesu-item-title' => 'color:{{VALUE}};' ),
			)
		);
		// The button keeps its own text color on its background.
		$this->add_control(
			'link_color',
			array(
				'label'     => __( 'Link Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card a:not(.arnsmesu-contact-card__button)' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_bg',
			array(
				'label'     => __( 'Directions Button Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card__map' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->end_controls_section();
		$this->start_controls_section(
			'contact_button_style',
			array(
				'label' => __( 'Button', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'cta_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-contact-card__button',
			)
		);
		$this->add_responsive_control(
			'cta_padding',
			array(
				'label'      => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card__button' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'cta_radius',
			array(
				'label'      => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card__button' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		// Empty colors: the palette primary with white text, the secondary color on hover.
		$this->add_control(
			'cta_bg',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card__button' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'cta_color',
			array(
				'label'     => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card__button' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'cta_hover_bg',
			array(
				'label'     => __( 'Hover Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card__button:is(:hover, :focus-visible)' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'cta_hover_color',
			array(
				'label'     => __( 'Hover Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-contact-card__button:is(:hover, :focus-visible)' => 'color:{{VALUE}};' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if ( empty( $s['cards'] ) ) {
			return;
		}
		$this->render_intro( $s );
		// A layout of ARN Smart Vendix that this edition does not have falls back to Branch Cards.
		$layout      = $this->safe_layout( $s['layout'], self::LAYOUTS, 'branch' );
		$contact_tag = $this->item_title_tag( $s, 'contact_title_tag' );
		echo '<div class="arnsmesu-contact-cards arnsmesu-contact-cards--'
			. esc_attr( $layout )
			. '"><div class="arnsmesu-contact-cards__grid">';
		foreach ( $s['cards'] as $c ) {
			echo '<article class="arnsmesu-contact-card">';
			$this->image( $c, 'image', 'arnsmesu-contact-card__image', isset( $c['title'] ) ? $c['title'] : '' );
			if ( empty( $c['image']['url'] ) && ! empty( $c['icon']['value'] ) ) {
				echo '<div class="arnsmesu-contact-card__icon">';
				\Elementor\Icons_Manager::render_icon( $c['icon'], array( 'aria-hidden' => 'true' ) );
				echo '</div>';
			}
			echo '<div class="arnsmesu-contact-card__body">';
			echo '<'
				. esc_attr( $contact_tag )
				. ' class="arnsmesu-item-title">'
				. esc_html( isset( $c['title'] ) ? $c['title'] : '' )
				. '</'
				. esc_attr( $contact_tag )
				. '>';
			echo '<div class="arnsmesu-contact-card__subtitle">'
				. esc_html( isset( $c['subtitle'] ) ? $c['subtitle'] : '' )
				. '</div>';
			if ( ! empty( $c['description'] ) ) {
				// A textarea: its line breaks (P.O. box, extensions, fax, mobile numbers) stay on the page.
				echo '<p>' . nl2br( esc_html( $c['description'] ) ) . '</p>';
			}
			if ( ! empty( $c['phone'] ) ) {
				$this->render_phone( (string) $c['phone'] );
			}
			if ( is_email( isset( $c['email'] ) ? $c['email'] : '' ) ) {
				echo '<a href="mailto:'
					. esc_attr( antispambot( $c['email'] ) )
					. '">'
					. self::email_text( $c['email'] )
					. '</a>';
			}
			if ( ! empty( $c['address'] ) ) {
				echo '<address>' . nl2br( esc_html( $c['address'] ) ) . '</address>';
			}
			if ( ! empty( $c['hours'] ) ) {
				echo '<div class="arnsmesu-contact-card__hours">' . esc_html( $c['hours'] ) . '</div>';
			}
			if ( ! empty( $c['map']['url'] ) ) {
				$directions = ! empty( $c['button_text'] ) ? $c['button_text'] : __(
					'Get Directions',
					'arn-smart-site-utilities-for-elementor'
				);
				echo '<a class="arnsmesu-contact-card__map"'
					. $this->url_attrs( $c['map'] )
					. '>'
					. esc_html( $directions )
					. '</a>';
			}
			$cta = isset( $c['cta_link'] ) && is_array( $c['cta_link'] ) ? $c['cta_link'] : array();
			if ( ! empty( $c['cta_text'] ) && '' !== esc_url( isset( $cta['url'] ) ? (string) $cta['url'] : '' ) ) {
				// The wrapper follows the text alignment of the card, so the button lines up with the content.
				echo '<div class="arnsmesu-contact-card__button-wrap"><a class="arnsmesu-contact-card__button"'
					. $this->url_attrs( $cta )
					. '>'
					. esc_html( $c['cta_text'] )
					. '</a></div>';
			}
			echo '</div></article>';
		}
		echo '</div></div>';
	}

	/**
	 * Visible e-mail address that wraps before its "@" and dots in a narrow
	 * card instead of in the middle of a word. Each part keeps the antispambot()
	 * encoding.
	 *
	 * @param string $email E-mail address.
	 * @return string Escaped HTML.
	 */
	private static function email_text( $email ) {
		$parts = preg_split( '/(?=[@.])/', (string) $email );
		$parts = array_map(
			static function ( $part ) {
				return esc_html( antispambot( $part ) );
			},
			$parts
		);
		return implode( '<wbr>', $parts );
	}

	/**
	 * Phone as a tel: link; a value without digits stays plain text. The number
	 * is isolated left to right, so "+966 59 802 2523" keeps its order on an
	 * RTL page instead of showing "2523 802 59 966+".
	 *
	 * @param string $phone Phone as entered.
	 */
	private function render_phone( $phone ) {
		$number = '<span class="arnsmesu-ltr" dir="ltr">' . esc_html( $phone ) . '</span>';
		$dial   = preg_replace( '/[^0-9+]/', '', $phone );
		if ( ! preg_match( '/\d/', $dial ) ) {
			echo '<span class="arnsmesu-contact-card__phone">' . $number . '</span>';
			return;
		}
		echo '<a class="arnsmesu-contact-card__phone" href="tel:' . esc_attr( $dial ) . '">' . $number . '</a>';
	}
}
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- This class uses escaped values plus url_attrs(), which returns only escaped allowlisted attributes.
final class ARNSMESU_Elementor_Process_Timeline extends ARNSMESU_Elementor_Corporate_Base {

	/** Layouts of this edition; ARN Smart Vendix also has Alternating, Numbered Cards, Snake Flow, Milestone Rail and Arrow Journey. */
	const LAYOUTS = array( 'horizontal', 'vertical' );

	public function get_name() {
		return 'arnsmesu-process-timeline';
	}

	public function get_title() {
		return __( 'ARN Process / Timeline', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-time-line';
	}

	protected function register_controls() {
		$this->start_controls_section(
			'heading',
			array( 'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_intro_controls( __(
			'From the first call to the last guest home',
			'arn-smart-site-utilities-for-elementor'
		) );
		$this->end_controls_section();
		$this->start_controls_section(
			'content',
			array( 'label' => __( 'Steps', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$r = new \Elementor\Repeater();
		$r->add_control(
			'title',
			array(
				'label'       => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'label_block' => true,
			)
		);
		$r->add_control(
			'subtitle',
			array(
				'label'       => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'label_block' => true,
			)
		);
		$r->add_control(
			'label',
			array(
				'label' => __( 'Number / Date', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::TEXT,
			)
		);
		$r->add_control(
			'description',
			array(
				'label' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::TEXTAREA,
			)
		);
		$r->add_control(
			'icon',
			array(
				'label' => __( 'Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::ICONS,
			)
		);
		$r->add_control(
			'image',
			array(
				'label' => __( 'Image', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::MEDIA,
			)
		);
		$r->add_control(
			'button_text',
			array(
				'label' => __( 'Button Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::TEXT,
			)
		);
		$r->add_control(
			'button_link',
			array(
				'label' => __( 'Button Link', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::URL,
			)
		);
		$this->add_control(
			'steps',
			array(
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $r->get_controls(),
				'title_field' => '{{{ title || "Step" }}}',
				// How an event company plans a corporate event. Elementor saves the list of every
				// widget, so the list only fills new widgets.
				'default'     => array(
					array(
						'title'       => __( 'Brief and budget', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'    => __( 'Week 1', 'arn-smart-site-utilities-for-elementor' ),
						'label'       => '01',
						'description' => __(
							'A 45-minute call about your guests, dates and budget, then a written proposal with two venue options.',
							'arn-smart-site-utilities-for-elementor'
						),
					),
					array(
						'title' => __( 'Venue, suppliers and run sheet', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'    => __( 'Weeks 2–8', 'arn-smart-site-utilities-for-elementor' ),
						'label'       => '02',
						'description' => __(
							'We book the venue, catering, sound and transport, and send a minute-by-minute run sheet for your sign-off.',
							'arn-smart-site-utilities-for-elementor'
						),
					),
					array(
						'title'       => __( 'On the day', 'arn-smart-site-utilities-for-elementor' ),
						'subtitle'    => __( 'Event day', 'arn-smart-site-utilities-for-elementor' ),
						'label'       => '03',
						'description' => __(
							'Two coordinators stay on site from setup to the last taxi, so you can spend the evening with your guests.',
							'arn-smart-site-utilities-for-elementor'
						),
						'button_text' => __( 'Check your date', 'arn-smart-site-utilities-for-elementor' ),
						'button_link' => array( 'url' => '#' ),
					),
				),
			)
		);
		$this->add_item_title_tag_control(
			'step_title_tag',
			__( 'Step Title HTML Tag', 'arn-smart-site-utilities-for-elementor' )
		);
		$this->end_controls_section();
		$this->start_controls_section(
			'layout_settings',
			array( 'label' => __( 'Layout Settings', 'arn-smart-site-utilities-for-elementor' ) )
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'horizontal',
				'options' => array(
					'horizontal' => __( 'Horizontal Steps', 'arn-smart-site-utilities-for-elementor' ),
					'vertical'   => __( 'Vertical Timeline', 'arn-smart-site-utilities-for-elementor' ),
				),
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
					'5' => '5',
					'6' => '6',
				),
				'selectors'      => array( '{{WRAPPER}} .arnsmesu-process' => '--arnsmesu-process-columns:{{VALUE}};' ),
				'condition'      => array( 'layout' => array( 'horizontal' ) ),
			)
		);
		$this->add_control(
			'marker_content',
			array(
				'label'   => __( 'Marker Content', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'   => __( 'Icon or Number / Date', 'arn-smart-site-utilities-for-elementor' ),
					'number' => __( 'Automatic Number', 'arn-smart-site-utilities-for-elementor' ),
					'label'  => __( 'Number / Date Only', 'arn-smart-site-utilities-for-elementor' ),
					'icon'   => __( 'Icon Only', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'marker_shape',
			array(
				'label'        => __( 'Marker Shape', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SELECT,
				'default'      => 'circle',
				'options'      => array(
					'circle'  => __( 'Circle', 'arn-smart-site-utilities-for-elementor' ),
					'rounded' => __( 'Rounded Square', 'arn-smart-site-utilities-for-elementor' ),
					'square'  => __( 'Square', 'arn-smart-site-utilities-for-elementor' ),
					'diamond' => __( 'Diamond', 'arn-smart-site-utilities-for-elementor' ),
				),
				'prefix_class' => 'arnsmesu-process-marker--',
			)
		);
		// A solid connector; the dashed and dotted ones are in ARN Smart Vendix.
		$this->add_control(
			'show_connector',
			array(
				'label'        => __( 'Show Connector', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->add_responsive_control(
			'gap',
			array(
				'label'          => __( 'Step Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::SLIDER,
				'range'          => array(
					'px' => array(
						'min' => 0,
						'max' => 120,
					),
				),
				'default'        => array( 'size' => 28 ),
				'tablet_default' => array( 'size' => 22 ),
				'mobile_default' => array( 'size' => 18 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process' => '--arnsmesu-process-gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'row_gap',
			array(
				'label'     => __( 'Row Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 160,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process' => '--arnsmesu-process-row-gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'content_align',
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
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process__content' => 'text-align:{{VALUE}};' ),
			)
		);
		$this->end_controls_section();
		$this->add_intro_style_controls();
		$this->start_controls_section(
			'step_style',
			array(
				'label' => __( 'Step / Card', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'step_bg',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process__step' => '--arnsmesu-process-step-bg:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'step_border',
				'selector' => '{{WRAPPER}} .arnsmesu-process__step',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'step_shadow',
				'selector' => '{{WRAPPER}} .arnsmesu-process__step',
			)
		);
		$this->add_responsive_control(
			'step_radius',
			array(
				'label'     => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process__step' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
		$this->start_controls_section(
			'marker_style',
			array(
				'label' => __( 'Marker', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'marker_size',
			array(
				'label'     => __( 'Size', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 28,
						'max' => 120,
					),
				),
				'default'   => array( 'size' => 48 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process' => '--arnsmesu-process-marker-size:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'marker_icon_size',
			array(
				'label'     => __( 'Icon / Text Size', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 10,
						'max' => 60,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process' => '--arnsmesu-process-marker-font:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'marker_bg',
			array(
				'label'     => __( 'Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process' => '--arnsmesu-process-marker-bg:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'marker_color',
			array(
				'label'     => __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process' => '--arnsmesu-process-marker-color:{{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'marker_border',
				'selector' => '{{WRAPPER}} .arnsmesu-process__marker',
			)
		);
		$this->end_controls_section();
		$this->start_controls_section(
			'connector_style_section',
			array(
				'label' => __( 'Connector', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		// Connector color: no default, an empty color leaves the palette accent of the stylesheet.
		$this->add_control(
			'line_color',
			array(
				'label'     => __( 'Connector Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process' => '--arnsmesu-process-line:{{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'line_width',
			array(
				'label'     => __( 'Connector Width', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 1,
						'max' => 12,
					),
				),
				'default'   => array( 'size' => 2 ),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process' => '--arnsmesu-process-line-width:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
		$this->start_controls_section(
			'content_style',
			array(
				'label' => __( 'Content', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$text_parts = array(
			'label'       => __( 'Number / Date', 'arn-smart-site-utilities-for-elementor' ),
			'title'       => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
			'subtitle'    => __( 'Subtitle', 'arn-smart-site-utilities-for-elementor' ),
			'description' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
		);
		foreach ( $text_parts as $key => $label ) {
			$this->add_control(
				$key . '_color',
				array(
					'label'     => $label . ' ' . __( 'Color', 'arn-smart-site-utilities-for-elementor' ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-process__' . $key => 'color:{{VALUE}};' ),
				)
			);
			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				array(
					'name'     => $key . '_typography',
					'selector' => '{{WRAPPER}} .arnsmesu-process__' . $key,
				)
			);
		}
		$this->add_responsive_control(
			'image_height',
			array(
				'label'     => __( 'Image Height', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 80,
						'max' => 600,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process__image' => 'height:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'button_padding',
			array(
				'label'     => __( 'Button Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process__button' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'button_bg',
			array(
				'label'     => __( 'Button Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process__button' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_color',
			array(
				'label'     => __( 'Button Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-process__button' => 'color:{{VALUE}};' ),
			)
		);
		$this->end_controls_section();
	}

	private function marker( $step, $index, $mode ) {
		if ( 'number' === $mode ) {
			echo esc_html( $index + 1 );
			return;
		}
		if ( 'icon' === $mode ) {
			if ( ! empty( $step['icon']['value'] ) ) {
				\Elementor\Icons_Manager::render_icon( $step['icon'], array( 'aria-hidden' => 'true' ) );
			}
			return;
		}
		if ( 'label' === $mode ) {
			echo esc_html( ! empty( $step['label'] ) ? $step['label'] : $index + 1 );
			return;
		}
		if ( ! empty( $step['icon']['value'] ) ) {
			\Elementor\Icons_Manager::render_icon( $step['icon'], array( 'aria-hidden' => 'true' ) );
		} else {
			echo esc_html( ! empty( $step['label'] ) ? $step['label'] : $index + 1 );
		}
	}

	/** Whether marker() prints the step's Number / Date; the content then leaves it out, so it shows once. */
	private function marker_shows_label( $step, $mode ) {
		if ( empty( $step['label'] ) || in_array( $mode, array( 'number', 'icon' ), true ) ) {
			return false;
		}
		return 'label' === $mode || empty( $step['icon']['value'] );
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if ( empty( $s['steps'] ) ) {
			return;
		}
		// A layout of ARN Smart Vendix that this edition does not have falls back to Horizontal Steps.
		$layout  = $this->safe_layout( $s['layout'], self::LAYOUTS, 'horizontal' );
		$classes = 'arnsmesu-process arnsmesu-process--' . $layout;
		if ( 'yes' !== $s['show_connector'] ) {
			$classes .= ' arnsmesu-process--no-connector';
		}
		$this->render_intro( $s );
		echo '<ol class="' . esc_attr( $classes ) . '">';
		foreach ( $s['steps'] as $i => $step ) {
			echo '<li class="arnsmesu-process__step" style="--arnsmesu-process-index: '
				. esc_attr( (int) $i + 1 )
				. '">';
			echo '<div class="arnsmesu-process__marker">';
			$this->marker( $step, $i, $s['marker_content'] );
			echo '</div>';
			echo '<div class="arnsmesu-process__content">';
			if ( ! empty( $step['label'] ) && ! $this->marker_shows_label( $step, $s['marker_content'] ) ) {
				echo '<span class="arnsmesu-process__label">' . esc_html( $step['label'] ) . '</span>';
			}
			if ( ! empty( $step['image']['url'] ) ) {
				echo '<img class="arnsmesu-process__image" src="'
					. esc_url( $step['image']['url'] )
					. '"'
					. ARNSMESU_Image_Loading::size_attributes( $step['image'], 'full', 'lazy' )
					. ' alt="" loading="lazy" decoding="async">';
			}
			if ( ! empty( $step['title'] ) ) {
				$step_tag = $this->item_title_tag( $s, 'step_title_tag' );
				echo '<'
					. esc_attr( $step_tag )
					. ' class="arnsmesu-process__title arnsmesu-item-title">'
					. esc_html( $step['title'] )
					. '</'
					. esc_attr( $step_tag )
					. '>';
			}
			if ( ! empty( $step['subtitle'] ) ) {
				echo '<div class="arnsmesu-process__subtitle">' . esc_html( $step['subtitle'] ) . '</div>';
			}
			if ( ! empty( $step['description'] ) ) {
				echo '<p class="arnsmesu-process__description">' . esc_html( $step['description'] ) . '</p>';
			}
			if ( ! empty( $step['button_text'] ) && ! empty( $step['button_link']['url'] ) ) {
				echo '<a class="arnsmesu-process__button"'
					. $this->url_attrs( $step['button_link'] )
					. '>'
					. esc_html( $step['button_text'] )
					. '</a>';
			}
			echo '</div></li>';
		}
		echo '</ol>';
	}
}
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
