<?php
/** Shared Elementor widget compatibility foundation. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class ARNSMESU_Elementor_Widget_Base extends \Elementor\Widget_Base {
	/**
	 * Site Utilities widgets render against their own root markup and do not require
	 * Elementor's legacy inner .elementor-widget-container wrapper.
	 *
	 * @return bool
	 */
	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	/**
	 * Marker of a widget that comes with sample content, the same hidden setting ARN
	 * Smart Vendix saves for its copy of the widget. Elementor saves it even at its
	 * default value. Vendix applies its older defaults to an element without the
	 * marker, so every widget of this plugin that has sample content adds it: an
	 * element built here then keeps its look when Vendix draws it.
	 *
	 * @return void
	 */
	protected function add_sample_marker() {
		$this->add_control(
			'sample_content',
			array(
				'type'         => \Elementor\Controls_Manager::HIDDEN,
				'default'      => 'yes',
				'save_default' => true,
			)
		);
	}

	/**
	 * HTML tag choice for card and item titles, so the page keeps a correct
	 * H1–H6 outline. The default keeps the tag the widget always printed.
	 */
	protected function item_title_tag_options() {
		return array( 'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5', 'h6' => 'H6', 'div' => 'DIV', 'p' => 'P', 'span' => 'SPAN' );
	}

	protected function add_item_title_tag_control( $id, $label, $default = 'h3', $extra = array() ) {
		$this->add_control( $id, array_merge( array(
			'label'       => $label,
			'type'        => \Elementor\Controls_Manager::SELECT,
			'default'     => $default,
			'options'     => $this->item_title_tag_options(),
			'description' => __( 'Pick the level that fits the page outline: one H1 per page, then H2, H3…', 'arn-smart-site-utilities-for-elementor' ),
		), $extra ) );
	}

	protected function item_title_tag( $settings, $id, $default = 'h3' ) {
		$tag = isset( $settings[ $id ] ) ? (string) $settings[ $id ] : $default;
		return array_key_exists( $tag, $this->item_title_tag_options() ) ? $tag : $default;
	}

	/**
	 * Dynamic tag settings of a number field: number tags and text tags, since
	 * site type engines and meta field tags give numbers (a rating, a count) as
	 * text. number_setting() reads the value.
	 *
	 * @return array
	 */
	protected static function number_dynamic() {
		return array(
			'active'     => true,
			'categories' => array(
				\Elementor\Modules\DynamicTags\Module::NUMBER_CATEGORY,
				\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY,
			),
		);
	}

	/**
	 * A number field's value as a finite number. A dynamic tag can fill the field
	 * with any text (markup, words, "1e999"): the markup is dropped, the leading
	 * number is kept ("4.5 of 5" is 4.5) and anything else gives $fallback.
	 *
	 * @param mixed $value    Field value.
	 * @param float $fallback Value when the field holds no usable number.
	 * @return float
	 */
	protected static function number_setting( $value, $fallback = 0.0 ) {
		if ( ! is_scalar( $value ) ) {
			return $fallback;
		}
		$text = trim( wp_strip_all_tags( (string) $value ) );
		if ( ! preg_match( '/^[-+]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[-+]?\d+)?/i', $text, $match ) ) {
			return $fallback;
		}
		$number = (float) $match[0];
		return is_finite( $number ) ? $number : $fallback;
	}

	/**
	 * The "Custom Attributes" of an Elementor URL control (key|value pairs, comma
	 * separated) for a link the widget builds itself, as an attribute string. They
	 * are read the way Elementor's add_link_attributes() reads them (no event
	 * handlers, no href); the attributes the widget writes itself are left out, so
	 * none is printed twice.
	 *
	 * @param array    $link     Value of the URL control.
	 * @param string[] $reserved Attributes the widget writes on that link.
	 * @return string
	 */
	protected function link_custom_attributes( $link, array $reserved = array( 'href', 'target', 'rel', 'class' ) ) {
		if ( empty( $link['custom_attributes'] ) || ! is_string( $link['custom_attributes'] ) ) {
			return '';
		}
		$html = '';
		foreach ( \Elementor\Utils::parse_custom_attributes( $link['custom_attributes'] ) as $name => $value ) {
			if ( ! in_array( $name, $reserved, true ) ) {
				$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
			}
		}
		return $html;
	}

	/**
	 * Editor icon for a Start or End alignment option.
	 *
	 * Start and End follow the reading direction, so on an RTL site Start is
	 * the right side. Like Elementor's own alignment controls, the icon is
	 * swapped on RTL sites so it shows where the item will actually go.
	 *
	 * @param string $prefix Elementor icon prefix, e.g. "eicon-h-align-" or "eicon-text-align-".
	 * @param string $side   "start" or "end".
	 * @return string
	 */
	protected static function inline_side_icon( $prefix, $side ) {
		$left_is_start = ! is_rtl();
		$is_start      = 'start' === $side;
		return $prefix . ( $is_start === $left_is_start ? 'left' : 'right' );
	}
}
