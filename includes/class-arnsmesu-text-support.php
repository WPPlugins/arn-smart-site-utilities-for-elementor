<?php
/** Shared mixed-direction and controlled inline-markup support. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class ARNSMESU_Text_Support {
	public static function init() {
		add_action( 'elementor/editor/after_enqueue_scripts', array( __CLASS__, 'enqueue_editor_script' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'enqueue_editor_style' ) );
		add_filter( 'tiny_mce_before_init', array( __CLASS__, 'configure_tinymce_typography' ) );
		add_filter( 'mce_external_plugins', array( __CLASS__, 'register_tinymce_typography_plugin' ) );
		add_filter( 'mce_buttons_2', array( __CLASS__, 'register_tinymce_typography_button' ) );
	}

	/**
	 * Put a real inherited-font choice at the start of TinyMCE's font list.
	 * The companion plugin intercepts this value and removes inline font-family
	 * markup instead of leaving a misleading hard-coded family behind.
	 */
	public static function configure_tinymce_typography( $settings ) {
		$font_formats = isset( $settings['font_formats'] ) ? trim( (string) $settings['font_formats'] ) : '';
		if ( '' === $font_formats ) {
			$font_formats = 'Andale Mono=andale mono,times;Arial=arial,helvetica,sans-serif;Arial Black=arial black,avant garde;Book Antiqua=book antiqua,palatino;Comic Sans MS=comic sans ms,sans-serif;Courier New=courier new,courier;Georgia=georgia,palatino;Helvetica=helvetica;Impact=impact,chicago;Symbol=symbol;Tahoma=tahoma,arial,helvetica,sans-serif;Terminal=terminal,monaco;Times New Roman=times new roman,times;Trebuchet MS=trebuchet ms,geneva;Verdana=verdana,geneva;Webdings=webdings;Wingdings=wingdings,zapf dingbats';
		}
		$settings['font_formats'] = 'Default / Inherit=inherit;' . preg_replace( '/(?:^|;)Default \/ Inherit=[^;]*;?/i', '', $font_formats );
		return $settings;
	}

	public static function register_tinymce_typography_plugin( $plugins ) {
		$plugins['arnsmesu_typography_reset'] = ARNSMESU_URL . 'assets/js/tinymce-typography-reset.js';
		return $plugins;
	}

	public static function register_tinymce_typography_button( $buttons ) {
		if ( ! in_array( 'arnsmesu_reset_typography', $buttons, true ) ) {
			$buttons[] = 'arnsmesu_reset_typography';
		}
		return $buttons;
	}

	public static function enqueue_editor_style() {
		wp_enqueue_style( 'arnsmesu-elementor-editor', ARNSMESU_URL . 'assets/css/elementor-editor.css', array(), ARNSMESU_VERSION );
	}

	public static function enqueue_editor_script() {
		wp_enqueue_script( 'arnsmesu-elementor-editor', ARNSMESU_URL . 'assets/js/elementor-editor.js', array( 'jquery' ), ARNSMESU_VERSION, true );
		$labels = ARNSMESU_Global_Company_Information::field_labels();
		$groups = array();
		foreach ( ARNSMESU_Global_Company_Information::field_groups() as $key => $group ) {
			$fields = array();
			foreach ( $group['fields'] as $field ) {
				if ( isset( $labels[ $field ] ) ) {
					$fields[] = array(
						'key'       => $field,
						'label'     => $labels[ $field ],
						'shortcode' => '[arnsmesu_company field="' . $field . '"' . ( 'company_logo' === $field ? ' format="image"' : '' ) . ']',
					);
				}
			}
			$groups[] = array( 'key' => $key, 'label' => $group['label'], 'fields' => $fields );
		}
		wp_localize_script( 'arnsmesu-elementor-editor', 'arnsmesuEditorData', array(
			'groups' => $groups,
			'i18n' => array(
				'button' => __( 'Add Shortcode', 'arn-smart-site-utilities-for-elementor' ),
				'title' => __( 'Company Data Shortcodes', 'arn-smart-site-utilities-for-elementor' ),
				'search' => __( 'Search company shortcodes...', 'arn-smart-site-utilities-for-elementor' ),
				'close' => __( 'Close', 'arn-smart-site-utilities-for-elementor' ),
				'empty' => __( 'No matching fields found.', 'arn-smart-site-utilities-for-elementor' ),
			),
		) );
	}

	public static function direction_options() {
		return array( 'auto' => __( 'Auto / Inherit', 'arn-smart-site-utilities-for-elementor' ), 'ltr' => __( 'LTR', 'arn-smart-site-utilities-for-elementor' ), 'rtl' => __( 'RTL', 'arn-smart-site-utilities-for-elementor' ) );
	}

	public static function direction_attribute( $value ) {
		return in_array( $value, array( 'ltr', 'rtl' ), true ) ? ' dir="' . esc_attr( $value ) . '"' : '';
	}

	/**
	 * Direction of a short value built from digits, symbols and maybe words
	 * (a time range, a number with its prefix and suffix): "ltr" while it has no
	 * right-to-left letter, so "09:00 – 18:00" or "96%" keep their order on a
	 * right-to-left page, otherwise "auto" (the value follows its first letter).
	 *
	 * @param string $value Text as entered.
	 * @return string ltr or auto.
	 */
	public static function value_direction( $value ) {
		return preg_match( '/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', (string) $value ) ? 'auto' : 'ltr';
	}

	public static function isolate( $value, $direction = 'auto' ) {
		$direction = in_array( $direction, array( 'ltr', 'rtl' ), true ) ? $direction : 'auto';
		return '<bdi dir="' . esc_attr( $direction ) . '">' . esc_html( $value ) . '</bdi>';
	}

	/**
	 * The tags for printing WooCommerce's price HTML, or HTML with such prices in
	 * it, with wp_kses(): post HTML and the <bdi> WooCommerce puts around each
	 * amount, which wp_kses_post() leaves out. The currency symbol is an isolate
	 * of its own (dir="auto"); without the <bdi> around the amount a right-to-left
	 * page puts a symbol of the left side after the number ("25.40$").
	 *
	 * @return array[]
	 */
	public static function price_allowed_html() {
		return array_merge(
			wp_kses_allowed_html( 'post' ),
			array(
				'bdi' => array(),
			)
		);
	}

	/**
	 * woocommerce_kses_notice_allowed_tags: the <bdi> of each amount stays in
	 * WooCommerce's notices (wc_kses_notice() leaves it out otherwise), as
	 * price_allowed_html() keeps it for the prices this plugin prints.
	 *
	 * @param array $tags Allowed tags of a notice.
	 * @return array
	 */
	public static function notice_allowed_tags( $tags ) {
		$tags = is_array( $tags ) ? $tags : array();

		if ( ! isset( $tags['bdi'] ) ) {
			$tags['bdi'] = array();
		}

		return $tags;
	}

	/** Allow only our LTR/RTL span, with plain text inside. All other markup is escaped. */
	public static function controlled_inline_html( $value ) {
		$value = (string) $value;
		$pattern = '/<span\s+class=(?:"|\')arnsmesu-(ltr|rtl)(?:"|\')\s+dir=(?:"|\')\1(?:"|\')\s*>(.*?)<\/span>/isu';
		$output = '';
		$offset = 0;
		if ( preg_match_all( $pattern, $value, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $index => $match ) {
				$output .= esc_html( substr( $value, $offset, $match[1] - $offset ) );
				$direction = $matches[1][ $index ][0];
				$inner = wp_strip_all_tags( $matches[2][ $index ][0], true );
				$output .= '<span class="arnsmesu-' . esc_attr( $direction ) . '" dir="' . esc_attr( $direction ) . '">' . esc_html( $inner ) . '</span>';
				$offset = $match[1] + strlen( $match[0] );
			}
		}
		$output .= esc_html( substr( $value, $offset ) );
		return $output;
	}
}
