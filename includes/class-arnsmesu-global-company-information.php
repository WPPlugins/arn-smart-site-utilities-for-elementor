<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Registers centrally managed site and company information shortcodes. */
final class ARNSMESU_Global_Company_Information {

	/** @var array<string,string> */
	private static $shortcodes = array(
		'arnsmesu_site_name'          => 'global_site_name',
		'arnsmesu_site_mail'          => 'global_site_email',
		'arnsmesu_site_link'          => 'global_site_url',
		'arnsmesu_company_name'       => 'global_company_name',
		'arnsmesu_company_name_short' => 'global_company_short_name',
		'arnsmesu_company_address'    => 'global_company_address',
		'arnsmesu_company_logo'       => 'global_company_logo',
		'arnsmesu_company_hours'      => 'global_company_hours',
		'arnsmesu_company_legal_name' => 'global_company_legal_name',
		'arnsmesu_company_trade_registry' => 'global_company_trade_registry',
		'arnsmesu_company_mersis'     => 'global_company_mersis_number',
		'arnsmesu_company_chamber'    => 'global_company_chamber_number',
	);

	/** Fields that read left to right (phone numbers), isolated so a right-to-left page keeps their order. */
	const LTR_FIELDS = array( 'company_phone_1', 'company_phone_2', 'company_whatsapp' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 20 );
	}

	public static function register_shortcodes() {
		foreach ( self::$shortcodes as $tag => $key ) {
			add_shortcode( $tag, static function () use ( $key ) {
				return self::plain_value( $key );
			} );
		}

		add_shortcode( 'arnsmesu_company_phone', array( __CLASS__, 'company_phone' ) );
		add_shortcode( 'arnsmesu_company_tax', array( __CLASS__, 'company_tax' ) );
		add_shortcode( 'arnsmesu_company_whatsapp', array( __CLASS__, 'company_whatsapp' ) );
		add_shortcode( 'arnsmesu_company_map', array( __CLASS__, 'company_map' ) );
		add_shortcode( 'arnsmesu_company_social', array( __CLASS__, 'company_social' ) );
		add_shortcode( 'arnsmesu_company_value', array( __CLASS__, 'company_value' ) );
		add_shortcode( 'arnsmesu_company', array( __CLASS__, 'arn_company' ) );
		add_shortcode( 'arnsmesu_company_link', array( __CLASS__, 'company_link' ) );
		add_shortcode( 'arnsmesu_current_date', array( __CLASS__, 'current_date' ) );
	}

	private static function plain_value( $key ) {
		$settings = ARNSMESU_Admin::get_settings();
		return isset( $settings[ $key ] ) ? esc_html( $settings[ $key ] ) : '';
	}

	public static function field_labels() {
		return array(
			'site_name' => __( 'Site Name', 'arn-smart-site-utilities-for-elementor' ), 'site_email' => __( 'Site Email', 'arn-smart-site-utilities-for-elementor' ), 'site_url' => __( 'Site URL', 'arn-smart-site-utilities-for-elementor' ),
			'company_name' => __( 'Company Name', 'arn-smart-site-utilities-for-elementor' ), 'company_short_name' => __( 'Company Short Name', 'arn-smart-site-utilities-for-elementor' ), 'company_legal_name' => __( 'Legal Company Name', 'arn-smart-site-utilities-for-elementor' ),
			'company_logo' => __( 'Company Logo', 'arn-smart-site-utilities-for-elementor' ), 'company_address' => __( 'Address', 'arn-smart-site-utilities-for-elementor' ), 'company_phone_1' => __( 'Phone 1', 'arn-smart-site-utilities-for-elementor' ), 'company_phone_2' => __( 'Phone 2', 'arn-smart-site-utilities-for-elementor' ),
			'company_whatsapp' => __( 'WhatsApp', 'arn-smart-site-utilities-for-elementor' ), 'company_hours' => __( 'Working Hours', 'arn-smart-site-utilities-for-elementor' ), 'company_map' => __( 'Map URL', 'arn-smart-site-utilities-for-elementor' ),
			'company_tax_office' => __( 'Tax Office', 'arn-smart-site-utilities-for-elementor' ), 'company_tax_number' => __( 'Tax Number', 'arn-smart-site-utilities-for-elementor' ), 'company_trade_registry' => __( 'Trade Registry', 'arn-smart-site-utilities-for-elementor' ), 'company_mersis' => __( 'MERSIS / Registry ID', 'arn-smart-site-utilities-for-elementor' ), 'company_chamber' => __( 'Chamber Number', 'arn-smart-site-utilities-for-elementor' ),
			'social_facebook' => 'Facebook', 'social_instagram' => 'Instagram', 'social_linkedin' => 'LinkedIn', 'social_x' => 'X', 'social_youtube' => 'YouTube', 'social_tiktok' => 'TikTok',
			'current_date' => __( 'Current Date', 'arn-smart-site-utilities-for-elementor' ), 'current_year' => __( 'Current Year', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	public static function field_groups() {
		return array(
			'website' => array( 'label' => __( 'Website', 'arn-smart-site-utilities-for-elementor' ), 'fields' => array( 'site_name', 'site_email', 'site_url' ) ),
			'company' => array( 'label' => __( 'Company', 'arn-smart-site-utilities-for-elementor' ), 'fields' => array( 'company_name', 'company_short_name', 'company_legal_name', 'company_logo', 'company_address', 'company_hours' ) ),
			'contact' => array( 'label' => __( 'Contact', 'arn-smart-site-utilities-for-elementor' ), 'fields' => array( 'company_phone_1', 'company_phone_2', 'company_whatsapp', 'company_map' ) ),
			'legal'   => array( 'label' => __( 'Legal & Registry', 'arn-smart-site-utilities-for-elementor' ), 'fields' => array( 'company_tax_office', 'company_tax_number', 'company_trade_registry', 'company_mersis', 'company_chamber' ) ),
			'social'  => array( 'label' => __( 'Social Media', 'arn-smart-site-utilities-for-elementor' ), 'fields' => array( 'social_facebook', 'social_instagram', 'social_linkedin', 'social_x', 'social_youtube', 'social_tiktok' ) ),
			'date'    => array( 'label' => __( 'Date', 'arn-smart-site-utilities-for-elementor' ), 'fields' => array( 'current_date', 'current_year' ) ),
		);
	}

	public static function field_map() {
		return array(
			'site_name'=>'global_site_name','site_email'=>'global_site_email','site_url'=>'global_site_url','company_name'=>'global_company_name','company_short_name'=>'global_company_short_name','company_legal_name'=>'global_company_legal_name','company_logo'=>'global_company_logo','company_address'=>'global_company_address','company_phone_1'=>'global_company_phone_1','company_phone_2'=>'global_company_phone_2','company_whatsapp'=>'global_company_whatsapp','company_hours'=>'global_company_hours','company_map'=>'global_company_map_url','company_tax_office'=>'global_company_tax_office','company_tax_number'=>'global_company_tax_number','company_trade_registry'=>'global_company_trade_registry','company_mersis'=>'global_company_mersis_number','company_chamber'=>'global_company_chamber_number','social_facebook'=>'global_social_facebook','social_instagram'=>'global_social_instagram','social_linkedin'=>'global_social_linkedin','social_x'=>'global_social_x','social_youtube'=>'global_social_youtube','social_tiktok'=>'global_social_tiktok',
		);
	}

	public static function value( $field, $fallback = '' ) {
		if ( 'current_date' === $field ) {
			return wp_date( get_option( 'date_format' ), current_time( 'timestamp', true ), wp_timezone() );
		}
		if ( 'current_year' === $field ) {
			return wp_date( 'Y', current_time( 'timestamp', true ), wp_timezone() );
		}
		$map = self::field_map(); $settings = ARNSMESU_Admin::get_settings();
		$value = isset( $map[ $field ], $settings[ $map[ $field ] ] ) ? trim( (string) $settings[ $map[ $field ] ] ) : '';
		return '' !== $value ? $value : (string) $fallback;
	}

	public static function link( $type, $fallback = '' ) {
		switch ( sanitize_key( $type ) ) {
			case 'phone': $v = self::value( 'company_phone_1' ); return $v ? 'tel:' . preg_replace( '/[^0-9+]/', '', $v ) : $fallback;
			case 'whatsapp': $v = self::whatsapp_url( self::value( 'company_whatsapp' ) ); return $v ? $v : $fallback;
			case 'email': $v = self::value( 'site_email' ); return $v ? 'mailto:' . sanitize_email( $v ) : $fallback;
			case 'map': return self::value( 'company_map', $fallback );
			case 'website': return self::value( 'site_url', $fallback );
			default: return self::value( 'social_' . sanitize_key( $type ), $fallback );
		}
	}

	/**
	 * The wa.me address of a WhatsApp number. wa.me takes the international number as
	 * digits only: "+90 532 …" and "0090 532 …" both give 90532…; '' without digits. A
	 * number without its country code cannot be reached there, so the field asks for the
	 * international format.
	 */
	public static function whatsapp_url( $number ) {
		$digits = preg_replace( '/\D/', '', (string) $number );
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}
		return '' !== $digits ? 'https://wa.me/' . $digits : '';
	}

	public static function field_link( $field, $fallback = '' ) {
		$links = array(
			'site_email'       => 'email',
			'site_url'         => 'website',
			'company_phone_1'  => 'phone',
			'company_whatsapp' => 'whatsapp',
			'company_map'      => 'map',
			'social_facebook'  => 'facebook',
			'social_instagram' => 'instagram',
			'social_linkedin'  => 'linkedin',
			'social_x'         => 'x',
			'social_youtube'   => 'youtube',
			'social_tiktok'    => 'tiktok',
		);
		if ( 'company_phone_2' === $field ) {
			$value = self::value( 'company_phone_2' );
			return $value ? 'tel:' . preg_replace( '/[^0-9+]/', '', $value ) : $fallback;
		}
		return isset( $links[ $field ] ) ? self::link( $links[ $field ], $fallback ) : $fallback;
	}

	public static function arn_company( $atts ) {
		$a = shortcode_atts(
			array(
				'field'     => 'company_name',
				'fallback'  => '',
				'format'    => 'text',
				'link'      => 'no',
				'label'     => '',
				'multiline' => 'yes',
				'target'    => '',
			),
			$atts,
			'arnsmesu_company'
		);
		return self::render_field( sanitize_key( $a['field'] ), $a );
	}

	public static function render_field( $field, $args = array() ) {
		$labels = self::field_labels();
		if ( ! isset( $labels[ $field ] ) ) {
			return '';
		}
		$args = wp_parse_args(
			$args,
			array( 'fallback' => '', 'format' => 'text', 'link' => 'no', 'label' => '', 'multiline' => 'yes', 'target' => '' )
		);
		$value = self::value( $field, $args['fallback'] );
		if ( '' === $value ) {
			return '';
		}
		if ( 'company_logo' === $field || 'image' === $args['format'] ) {
			return '<img class="arnsmesu-company-data__logo" src="' . esc_url( $value ) . '"' . ARNSMESU_Image_Loading::size_attributes( (string) $value, 'full', 'logo' ) . ' alt="' . esc_attr( self::value( 'company_name', get_bloginfo( 'name' ) ) ) . '">';
		}

		$display = '' !== (string) $args['label'] ? (string) $args['label'] : $value;
		if ( 'company_address' === $field && 'yes' === $args['multiline'] && '' === (string) $args['label'] ) {
			$output = nl2br( esc_html( $display ) );
		} elseif ( in_array( $field, self::LTR_FIELDS, true ) && '' === (string) $args['label'] ) {
			$output = '<span class="arnsmesu-ltr" dir="ltr">' . esc_html( $display ) . '</span>';
		} else {
			$output = esc_html( $display );
		}
		if ( 'yes' !== $args['link'] && 'auto' !== $args['link'] ) {
			return $output;
		}
		$url = self::field_link( $field );
		if ( ! $url ) {
			return $output;
		}
		$target = '_blank' === $args['target'] ? ' target="_blank" rel="noopener noreferrer"' : '';
		return '<a class="arnsmesu-company-data__link" href="' . esc_url( $url ) . '"' . $target . '>' . $output . '</a>';
	}

	public static function company_value( $atts ) {
		$a = shortcode_atts( array( 'field'=>'company_name', 'fallback'=>'', 'format'=>'text' ), $atts, 'arnsmesu_company_value' ); $value = self::value( sanitize_key( $a['field'] ), $a['fallback'] );
		if ( 'url' === $a['format'] ) return esc_url( $value );
		if ( 'html' === $a['format'] ) return wp_kses_post( nl2br( $value ) );
		return esc_html( $value );
	}

	public static function company_link( $atts ) {
		$a = shortcode_atts( array( 'type'=>'website', 'label'=>'', 'fallback'=>'', 'class'=>'arnsmesu-company-link', 'target'=>'' ), $atts, 'arnsmesu_company_link' ); $url = self::link( $a['type'], $a['fallback'] ); if ( ! $url ) return '';
		$label = $a['label'] ? $a['label'] : ucfirst( sanitize_key( $a['type'] ) ); $target = '_blank' === $a['target'] ? ' target="_blank" rel="noopener noreferrer"' : '';
		return '<a class="' . esc_attr( sanitize_html_class( $a['class'] ) ) . '" href="' . esc_url( $url ) . '"' . $target . '>' . esc_html( $label ) . '</a>';
	}

	public static function company_whatsapp( $atts ) {
		$a      = shortcode_atts( array( 'label' => '', 'fallback' => '' ), $atts, 'arnsmesu_company_whatsapp' );
		$number = self::value( 'company_whatsapp', $a['fallback'] );
		if ( ! $number ) {
			return '';
		}
		// The number itself reads left to right, also on right-to-left pages; a label follows the page.
		$direction = $a['label'] ? '' : ' dir="ltr"';
		// The link goes to the number shown, the fallback one too.
		$url = self::whatsapp_url( $number );
		if ( '' === $url ) {
			return '<span class="arnsmesu-company-whatsapp"' . $direction . '>' . esc_html( $a['label'] ? $a['label'] : $number ) . '</span>';
		}
		return '<a class="arnsmesu-company-whatsapp" href="' . esc_url( $url ) . '"' . $direction . '>' . esc_html( $a['label'] ? $a['label'] : $number ) . '</a>';
	}
	public static function company_map( $atts ) { $a = shortcode_atts( array( 'label'=>__( 'View on map', 'arn-smart-site-utilities-for-elementor' ), 'fallback'=>'' ), $atts, 'arnsmesu_company_map' ); $url = self::link( 'map', $a['fallback'] ); return $url ? '<a class="arnsmesu-company-map" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $a['label'] ) . '</a>' : ''; }
	public static function company_social( $atts ) { $a = shortcode_atts( array( 'network'=>'', 'label'=>'', 'fallback'=>'' ), $atts, 'arnsmesu_company_social' ); $network = sanitize_key( $a['network'] ); $url = self::link( $network, $a['fallback'] ); return $url ? '<a class="arnsmesu-company-social arnsmesu-company-social--' . esc_attr( $network ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $a['label'] ? $a['label'] : ucfirst( $network ) ) . '</a>' : ''; }

	public static function company_phone() {
		$settings = ARNSMESU_Admin::get_settings();
		$phones = array_filter( array( $settings['global_company_phone_1'], $settings['global_company_phone_2'] ) );
		$output = array();

		foreach ( $phones as $phone ) {
			$tel = preg_replace( '/[^0-9+]/', '', $phone );
			$output[] = sprintf(
				'<a class="arnsmesu-company-phone number_ltr_black" href="tel:%1$s" dir="ltr">%2$s</a>',
				esc_attr( $tel ),
				esc_html( $phone )
			);
		}

		return implode( '<br>', $output );
	}

	public static function company_tax() {
		$settings = ARNSMESU_Admin::get_settings();
		$parts = array_filter( array( $settings['global_company_tax_office'], $settings['global_company_tax_number'] ) );
		return esc_html( implode( ' / ', $parts ) );
	}

	public static function current_date() {
		return esc_html( wp_date( get_option( 'date_format' ), current_time( 'timestamp', true ), wp_timezone() ) );
	}
}
