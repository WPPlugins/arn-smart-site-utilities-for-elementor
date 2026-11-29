<?php
/**
 * ARN Rating Badge Elementor widget (VDX-F-051, Pro VDX-P-197): an overall rating such as
 * "4.9/5 — 1,200 reviews" with stars, or one badge per review platform.
 *
 * The values are typed in the widget; nothing is fetched from the platforms.
 * Scores and counts follow the site's number format. The AggregateRating
 * structured data is off by default: Google shows no stars for ratings a
 * business publishes about itself, so it is meant for product or software
 * pages with ratings collected from customers.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Rating_Badge extends ARNSMESU_Elementor_Widget_Base {

	/** Platforms with a known name and the short mark shown without a logo. */
	const PLATFORMS = array(
		'wordpress'  => array( 'WordPress.org', 'WP' ),
		'g2'         => array( 'G2', 'G2' ),
		'trustpilot' => array( 'Trustpilot', 'TP' ),
		'google'     => array( 'Google', 'G' ),
		'capterra'   => array( 'Capterra', 'C' ),
	);

	public function get_name() {
		return 'arnsmesu-rating-badge';
	}

	public function get_title() {
		return __( 'ARN Rating Badge', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-rating';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'rating', 'reviews', 'stars', 'badge', 'trust', 'arn' );
	}

	/**
	 * Registered in ARNSMESU_Frontend::register_assets(): Elementor's Element
	 * Cache prints a cached badge without asking this method, so the handle has
	 * to exist before the content is drawn.
	 */
	public function get_style_depends() {
		return array( 'arnsmesu-rating-badge' );
	}

	/**
	 * The output depends only on the widget's own settings, except for the
	 * structured data: without a name it takes the page title, and on a product
	 * page with WooCommerce's own rating it is left out (store_rating_shown()).
	 */
	protected function is_dynamic_content(): bool {
		// Elementor also asks the type instance of the widget (its editor config), which has no settings.
		if ( $this->is_type_instance() ) {
			return false;
		}

		return 'yes' === $this->get_settings( 'schema' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'rating_section', array( 'label' => __( 'Rating', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'inline',
				'options' => array(
					'inline'    => __( 'Inline', 'arn-smart-site-utilities-for-elementor' ),
					'card'      => __( 'Card', 'arn-smart-site-utilities-for-elementor' ),
					'pill'      => __( 'Pill', 'arn-smart-site-utilities-for-elementor' ),
					'platforms' => __( 'Platforms', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control( 'score', array( 'label' => __( 'Score', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'default' => 4.9, 'min' => 0, 'step' => 0.1 ) );
		$this->add_control( 'scale', array( 'label' => __( 'Out of', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'default' => 5, 'min' => 1, 'step' => 1 ) );
		$this->add_control( 'count', array( 'label' => __( 'Review Count', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'default' => 1200, 'min' => 0, 'step' => 1 ) );
		$this->add_control(
			'review_text',
			array(
				'label'       => __( 'Review Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( '{count} reviews', 'arn-smart-site-utilities-for-elementor' ),
				'label_block' => true,
				'description' => __( '{count}, {score} and {scale} are filled in with the site\'s number format (4,9 and 1.200 on a Turkish site).', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control( 'show_stars', array( 'label' => __( 'Show Stars', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'show_scale', array( 'label' => __( 'Show "Out of"', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'condition' => array( 'layout!' => 'platforms' ) ) );
		$this->add_control( 'link', array( 'label' => __( 'Link', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::URL, 'placeholder' => 'https://', 'condition' => array( 'layout!' => 'platforms' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'platforms_section', array( 'label' => __( 'Platforms', 'arn-smart-site-utilities-for-elementor' ), 'condition' => array( 'layout' => 'platforms' ) ) );
		$platform = new \Elementor\Repeater();
		$platform->add_control(
			'platform',
			array(
				'label'   => __( 'Platform', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'custom',
				'options' => array(
					'wordpress'  => 'WordPress.org',
					'g2'         => 'G2',
					'trustpilot' => 'Trustpilot',
					'google'     => 'Google',
					'capterra'   => 'Capterra',
					'custom'     => __( 'Custom', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$platform->add_control( 'name', array( 'label' => __( 'Name', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'description' => __( 'Shown instead of the platform name; needed for Custom.', 'arn-smart-site-utilities-for-elementor' ) ) );
		$platform->add_control( 'logo', array( 'label' => __( 'Logo Image', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::MEDIA, 'description' => __( 'Optional. Without a logo the badge shows a short mark of the name.', 'arn-smart-site-utilities-for-elementor' ) ) );
		$platform->add_control( 'score', array( 'label' => __( 'Score', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'default' => 5, 'min' => 0, 'step' => 0.1 ) );
		$platform->add_control( 'count', array( 'label' => __( 'Review Count', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'step' => 1 ) );
		$platform->add_control( 'link', array( 'label' => __( 'Link', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::URL, 'placeholder' => 'https://' ) );
		$this->add_control(
			'platforms',
			array(
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $platform->get_controls(),
				'title_field' => '{{{ name || platform }}} — {{{ score }}}',
				'default'     => array(
					array(
						'platform' => 'wordpress',
						'score'    => 4.9,
						'count'    => 312,
					),
					array(
						'platform' => 'g2',
						'score'    => 4.7,
						'count'    => 86,
					),
					array(
						'platform' => 'trustpilot',
						'score'    => 4.8,
						'count'    => 1204,
					),
				),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'schema_section', array( 'label' => __( 'Structured Data', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'schema',
			array(
				'label'        => __( 'Add Rating Schema', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'description'  => __( 'Off by default. Google does not show stars for ratings a business publishes about itself on its own site; turn this on only on a product or software page, for ratings collected from customers. It uses Score, Out of and Review Count above. On a WooCommerce product page with rated reviews it is left out: the page keeps one rating, WooCommerce\'s own.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'schema_type',
			array(
				'label'     => __( 'Item Type', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'SoftwareApplication',
				'options'   => array(
					'SoftwareApplication' => __( 'Software application', 'arn-smart-site-utilities-for-elementor' ),
					'Product'             => __( 'Product', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array( 'schema' => 'yes' ),
			)
		);
		$this->add_control( 'schema_name', array( 'label' => __( 'Item Name', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'description' => __( 'Empty: the page title.', 'arn-smart-site-utilities-for-elementor' ), 'condition' => array( 'schema' => 'yes' ) ) );
		$this->end_controls_section();

		$this->register_style_controls();
	}

	private function register_style_controls() {
		$this->start_controls_section( 'badge_style', array( 'label' => __( 'Badge', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control(
			'align',
			array(
				'label'     => __( 'Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' ) ),
					'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'end'    => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' ) ),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge-wrap' => 'text-align:{{VALUE}};', '{{WRAPPER}} .arnsmesu-rating-badge__platforms' => 'justify-content:{{VALUE}};' ),
			)
		);
		$this->add_control( 'surface_bg', array( 'label' => __( 'Card Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge--card, {{WRAPPER}} .arnsmesu-rating-badge--pill, {{WRAPPER}} .arnsmesu-rating-badge__platform' => 'background-color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name' => 'surface_border', 'selector' => '{{WRAPPER}} .arnsmesu-rating-badge--card, {{WRAPPER}} .arnsmesu-rating-badge--pill, {{WRAPPER}} .arnsmesu-rating-badge__platform' ) );
		$this->add_responsive_control( 'surface_radius', array( 'label' => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', '%' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge--card, {{WRAPPER}} .arnsmesu-rating-badge--pill, {{WRAPPER}} .arnsmesu-rating-badge__platform' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'surface_padding', array( 'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge--card, {{WRAPPER}} .arnsmesu-rating-badge--pill, {{WRAPPER}} .arnsmesu-rating-badge__platform' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name' => 'surface_shadow', 'selector' => '{{WRAPPER}} .arnsmesu-rating-badge--card, {{WRAPPER}} .arnsmesu-rating-badge__platform' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'stars_style', array( 'label' => __( 'Stars', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE, 'condition' => array( 'show_stars' => 'yes' ) ) );
		$this->add_control( 'star_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge__stars-fill' => 'color:{{VALUE}};' ) ) );
		$this->add_control( 'star_empty_color', array( 'label' => __( 'Empty Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge__stars' => 'color:{{VALUE}};' ) ) );
		$this->add_responsive_control( 'star_size', array( 'label' => __( 'Size', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 8, 'max' => 48 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge__stars' => 'font-size:{{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'score_style', array( 'label' => __( 'Score', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'score_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge__score, {{WRAPPER}} .arnsmesu-rating-badge__value' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'score_typography', 'selector' => '{{WRAPPER}} .arnsmesu-rating-badge__score' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'text_style', array( 'label' => __( 'Text', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'text_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge__text, {{WRAPPER}} .arnsmesu-rating-badge__name' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'text_typography', 'selector' => '{{WRAPPER}} .arnsmesu-rating-badge__text' ) );
		$this->add_control( 'logo_bg', array( 'label' => __( 'Platform Mark Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-rating-badge__logo' => 'background-color:{{VALUE}};' ), 'condition' => array( 'layout' => 'platforms' ) ) );
		$this->end_controls_section();
	}

	/**
	 * A score or count in the site's number format, keeping up to $decimals
	 * decimals as typed; empty for a value that is not a number.
	 *
	 * @param mixed $value    Typed value.
	 * @param int   $decimals Most decimals kept.
	 * @return string
	 */
	private static function number( $value, $decimals ) {
		$value = str_replace( ',', '.', trim( (string) $value ) );
		if ( '' === $value || ! is_numeric( $value ) ) {
			return '';
		}
		$dot  = strpos( $value, '.' );
		$kept = false === $dot ? 0 : min( $decimals, strlen( rtrim( substr( $value, $dot + 1 ), '0' ) ) );
		return number_format_i18n( (float) $value, $kept );
	}

	/**
	 * Five stars filled up to the share of the score in the scale.
	 *
	 * @param mixed $score Score.
	 * @param mixed $scale Highest score.
	 * @return void
	 */
	private function render_stars( $score, $scale ) {
		$scale = max( 1, (float) $scale );
		$share = max( 0, min( 1, (float) $score / $scale ) );
		echo '<span class="arnsmesu-rating-badge__stars"><span class="arnsmesu-rating-badge__stars-fill" style="width:' . esc_attr( round( $share * 100, 1 ) ) . '%">★★★★★</span>★★★★★</span>';
	}

	/**
	 * The sentence screen readers hear instead of the stars and numbers.
	 *
	 * @param string $score    Formatted score.
	 * @param string $scale    Formatted scale.
	 * @param string $count    Formatted count; empty for none.
	 * @param string $platform Platform name; empty for the overall rating.
	 * @return string
	 */
	private static function spoken( $score, $scale, $count, $platform ) {
		if ( '' === $count ) {
			/* translators: 1: score, 2: highest score. */
			$text = sprintf( __( 'Rated %1$s out of %2$s', 'arn-smart-site-utilities-for-elementor' ), $score, $scale );
		} else {
			/* translators: 1: score, 2: highest score, 3: number of reviews. */
			$text = sprintf( __( 'Rated %1$s out of %2$s from %3$s reviews', 'arn-smart-site-utilities-for-elementor' ), $score, $scale, $count );
		}
		if ( '' !== $platform ) {
			/* translators: 1: "Rated 4.9 out of 5 from 312 reviews", 2: review platform name. */
			$text = sprintf( __( '%1$s on %2$s', 'arn-smart-site-utilities-for-elementor' ), $text, $platform );
		}
		return $text;
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		$layout = in_array( $s['layout'] ?? 'inline', array( 'inline', 'card', 'pill', 'platforms' ), true ) ? $s['layout'] : 'inline';
		echo '<div class="arnsmesu-rating-badge-wrap">';
		if ( 'platforms' === $layout ) {
			$this->render_platforms( $s );
		} else {
			$this->render_rating( $s, $layout );
		}
		echo '</div>';
		$this->render_schema( $s );
	}

	/**
	 * Inline, Card or Pill: stars, score and review text, as a link when one is set.
	 *
	 * @param array  $s      Settings.
	 * @param string $layout Layout.
	 * @return void
	 */
	private function render_rating( $s, $layout ) {
		$score = self::number( $s['score'] ?? '', 2 );
		$scale = self::number( $s['scale'] ?? '', 2 );
		$count = self::number( $s['count'] ?? '', 0 );
		if ( '' === $score ) {
			return;
		}
		$scale = '' !== $scale ? $scale : number_format_i18n( 5 );
		$tag   = 'div';
		$this->add_render_attribute( 'badge', 'class', array( 'arnsmesu-rating-badge', 'arnsmesu-rating-badge--' . $layout ) );
		if ( ! empty( $s['link']['url'] ) ) {
			$tag = 'a';
			$this->add_link_attributes( 'badge', $s['link'] );
		}
		$text = (string) ( $s['review_text'] ?? '' );
		// A text about the review count says nothing without a count.
		$text = '' === $count && false !== strpos( $text, '{count}' ) ? '' : strtr(
			$text,
			array(
				'{count}' => $count,
				'{score}' => $score,
				'{scale}' => $scale,
			)
		);
		echo '<' . esc_attr( $tag ) . ' ' . $this->get_render_attribute_string( 'badge' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes the render attributes.
		echo '<span class="elementor-screen-only">' . esc_html( self::spoken( $score, $scale, $count, '' ) ) . '</span>';
		echo '<span class="arnsmesu-rating-badge__body" aria-hidden="true">';
		$stars = 'yes' === ( $s['show_stars'] ?? '' );
		$value = '<span class="arnsmesu-rating-badge__score"><bdi>' . esc_html( $score ) . '</bdi>' . ( 'yes' === ( $s['show_scale'] ?? '' ) ? '<small>/' . esc_html( $scale ) . '</small>' : '' ) . '</span>';
		if ( 'card' === $layout ) {
			echo $value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}
		if ( $stars ) {
			$this->render_stars( $s['score'] ?? 0, $s['scale'] ?? 5 );
		}
		if ( 'card' !== $layout ) {
			echo $value; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		}
		if ( '' !== trim( $text ) ) {
			echo '<span class="arnsmesu-rating-badge__text">' . esc_html( $text ) . '</span>';
		}
		echo '</span></' . esc_attr( $tag ) . '>';
	}

	/**
	 * Platforms: one badge per review platform, each with its own score, count and link.
	 *
	 * @param array $s Settings.
	 * @return void
	 */
	private function render_platforms( $s ) {
		$rows = is_array( $s['platforms'] ?? null ) ? $s['platforms'] : array();
		if ( ! $rows ) {
			return;
		}
		$scale = self::number( $s['scale'] ?? '', 2 );
		$scale = '' !== $scale ? $scale : number_format_i18n( 5 );
		echo '<ul class="arnsmesu-rating-badge__platforms">';
		foreach ( $rows as $index => $row ) {
			$known = self::PLATFORMS[ $row['platform'] ?? '' ] ?? null;
			$name  = trim( (string) ( $row['name'] ?? '' ) );
			$name  = '' !== $name ? $name : ( $known ? $known[0] : '' );
			$score = self::number( $row['score'] ?? '', 2 );
			if ( '' === $score || '' === $name ) {
				continue;
			}
			$count = self::number( $row['count'] ?? '', 0 );
			$mark  = $known && '' === trim( (string) ( $row['name'] ?? '' ) ) ? $known[1] : self::mark( $name );
			$key   = 'platform-' . $index;
			$tag   = 'div';
			$this->add_render_attribute( $key, 'class', 'arnsmesu-rating-badge__platform' );
			if ( ! empty( $row['link']['url'] ) ) {
				$tag = 'a';
				$this->add_link_attributes( $key, $row['link'] );
			}
			echo '<li>';
			echo '<' . esc_attr( $tag ) . ' ' . $this->get_render_attribute_string( $key ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor escapes the render attributes.
			echo '<span class="arnsmesu-rating-badge__logo" aria-hidden="true">';
			if ( ! empty( $row['logo']['id'] ) ) {
				echo wp_get_attachment_image( (int) $row['logo']['id'], 'thumbnail', false, array( 'alt' => '' ) );
			} elseif ( ! empty( $row['logo']['url'] ) ) {
				echo '<img src="' . esc_url( $row['logo']['url'] ) . '" alt="">';
			} else {
				echo esc_html( $mark );
			}
			echo '</span>';
			echo '<span class="arnsmesu-rating-badge__name">' . esc_html( $name ) . '</span>';
			echo '<span class="elementor-screen-only">' . esc_html( self::spoken( $score, $scale, $count, $name ) ) . '</span>';
			echo '<span class="arnsmesu-rating-badge__line" aria-hidden="true"><span class="arnsmesu-rating-badge__value"><bdi>' . esc_html( $score ) . '</bdi></span>';
			if ( 'yes' === ( $s['show_stars'] ?? '' ) ) {
				$this->render_stars( $row['score'] ?? 0, $s['scale'] ?? 5 );
			}
			if ( '' !== $count ) {
				$text = strtr(
					(string) ( $s['review_text'] ?? '' ),
					array(
						'{count}' => $count,
						'{score}' => $score,
						'{scale}' => $scale,
					)
				);
				echo '<small class="arnsmesu-rating-badge__text">' . esc_html( $text ) . '</small>';
			}
			echo '</span></' . esc_attr( $tag ) . '>';
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * The short mark of a platform without a logo: the initials of its first two words.
	 *
	 * @param string $name Platform name.
	 * @return string
	 */
	private static function mark( $name ) {
		$words = preg_split( '/[\s.]+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		$mark  = '';
		foreach ( array_slice( $words, 0, 2 ) as $word ) {
			$mark .= function_exists( 'mb_substr' ) ? mb_substr( $word, 0, 1 ) : substr( $word, 0, 1 );
		}
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $mark ) : strtoupper( $mark );
	}

	/**
	 * Whether this is a WooCommerce product page whose own structured data has
	 * an AggregateRating (rated reviews, ratings on), as WooCommerce decides it.
	 *
	 * @return bool
	 */
	private static function store_rating_shown() {
		if ( ! function_exists( 'wc_get_product' ) || ! function_exists( 'wc_review_ratings_enabled' ) || ! is_singular( 'product' ) ) {
			return false;
		}
		$product = wc_get_product( get_queried_object_id() );

		return $product && $product->get_rating_count() > 0 && wc_review_ratings_enabled();
	}

	/**
	 * AggregateRating structured data, only when it is turned on, the score and
	 * count are numbers and the page has no rating of WooCommerce already.
	 *
	 * @param array $s Settings.
	 * @return void
	 */
	private function render_schema( $s ) {
		if ( 'yes' !== ( $s['schema'] ?? '' ) || self::store_rating_shown() ) {
			return;
		}
		// As in ARN FAQ: with the Visibility Engine on, its Schema settings decide too (the global switch,
		// the page's "Schema graph" choice, another SEO plugin, drafts and protected pages). Without it the
		// switch above decides, except next to another SEO plugin, which keeps the page's structured data.
		$allowed = ARNSMESU_Admin::visibility_engine_enabled() ? ARNSMESU_Meta::should_output( 'schema', get_queried_object_id() ) : ! ARNSMESU_Sitemap::external_seo_active();
		if ( ! $allowed ) {
			return;
		}
		$score = str_replace( ',', '.', trim( (string) ( $s['score'] ?? '' ) ) );
		$scale = str_replace( ',', '.', trim( (string) ( $s['scale'] ?? '' ) ) );
		$count = (int) ( $s['count'] ?? 0 );
		if ( ! is_numeric( $score ) || $count < 1 ) {
			return;
		}
		$name = trim( (string) ( $s['schema_name'] ?? '' ) );
		$data = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'Product' === ( $s['schema_type'] ?? '' ) ? 'Product' : 'SoftwareApplication',
			'name'            => '' !== $name ? $name : trim( html_entity_decode( wp_strip_all_tags( get_the_title() ), ENT_QUOTES, 'UTF-8' ) ),
			'aggregateRating' => array(
				'@type'       => 'AggregateRating',
				'ratingValue' => (string) ( 0 + $score ),
				'bestRating'  => (string) ( is_numeric( $scale ) ? 0 + $scale : 5 ),
				'ratingCount' => $count,
			),
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & escaped.
	}
}
