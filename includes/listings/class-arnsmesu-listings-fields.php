<?php
/**
 * Listings (VDX-F-072 b): the field values of the listing types — cleaning a value for
 * its field type, reading it and showing it as text.
 *
 * Values are stored as ARN Smart Vendix stores the fields of the same keys: one post
 * meta value per field; image and file an attachment ID; gallery and relation comma
 * separated IDs; "Choices (many)" an array; Yes/No "1" or ""; date Y-m-d; line list plain
 * text, one item per line.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Fields {

	/** Types whose value is a list of attachment or post IDs. */
	const ID_TYPES = array( 'image', 'gallery', 'file', 'relation' );

	/**
	 * The definition of a field of a built-in type.
	 *
	 * @param string $post_type Post type.
	 * @param string $key       Field key.
	 * @return array|null
	 */
	public static function definition( $post_type, $key ) {
		$definition = ARNSMESU_Listings::definition( (string) $post_type );
		return null !== $definition && isset( $definition['fields'][ $key ] ) ? $definition['fields'][ $key ] : null;
	}

	/* Saving ---------------------------------------------------------------- */

	/**
	 * A value cleaned for its field type.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Submitted value.
	 * @return string|string[] An array only for "Choices (many)".
	 */
	public static function sanitize( array $field, $value ) {
		$type = isset( $field['type'] ) ? $field['type'] : 'text';

		if ( 'choices' === $type ) {
			$values  = is_array( $value ) ? $value : ( '' === (string) $value ? array() : array( $value ) );
			$allowed = self::choice_values( $field );
			$clean   = array();
			foreach ( $values as $item ) {
				$item = is_scalar( $item ) ? sanitize_text_field( (string) $item ) : '';
				if ( '' !== $item && in_array( $item, $allowed, true ) && ! in_array( $item, $clean, true ) ) {
					$clean[] = $item;
				}
			}
			return $clean;
		}

		if ( is_array( $value ) ) {
			$value = in_array( $type, array( 'gallery', 'relation' ), true ) ? implode( ',', array_filter( $value, 'is_scalar' ) ) : reset( $value );
		}
		$value = is_scalar( $value ) ? (string) $value : '';

		switch ( $type ) {
			case 'textarea':
			case 'lines':
				return sanitize_textarea_field( $value );
			case 'rich':
				return wp_kses_post( $value );
			case 'number':
				$value = trim( $value );
				return is_numeric( $value ) ? $value : '';
			case 'url':
				return esc_url_raw( trim( $value ) );
			case 'email':
				return sanitize_email( $value );
			case 'phone':
				return trim( (string) preg_replace( '/[^0-9+()\-.\s]/', '', $value ) );
			case 'date':
				return self::clean_date( $value );
			case 'choice':
				$value = sanitize_text_field( $value );
				return in_array( $value, self::choice_values( $field ), true ) ? $value : '';
			case 'toggle':
				return ( '' !== $value && '0' !== $value ) ? '1' : '';
			case 'image':
			case 'file':
				$id = absint( $value );
				return $id ? (string) $id : '';
			case 'gallery':
			case 'relation':
				return implode( ',', self::id_list( $value ) );
		}

		return sanitize_text_field( $value );
	}

	/**
	 * The callback of register_post_meta(): every write of a field's meta key on its post
	 * type is cleaned by the field's type (the meta box, imports, the setup wizard).
	 *
	 * @param mixed  $value       Meta value.
	 * @param string $meta_key    Meta key.
	 * @param string $object_type Object type (post).
	 * @param string $subtype     Post type.
	 * @return mixed
	 */
	public static function sanitize_meta( $value, $meta_key, $object_type = 'post', $subtype = '' ) {
		$field = self::definition( (string) $subtype, (string) $meta_key );
		return null !== $field ? self::sanitize( $field, $value ) : $value;
	}

	/**
	 * The auth callback of register_post_meta(): who may edit the post may edit its fields.
	 *
	 * @param bool   $allowed  Allowed so far.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post ID.
	 * @param int    $user_id  User ID.
	 * @return bool
	 */
	public static function can_edit_meta( $allowed, $meta_key, $post_id, $user_id ) {
		return user_can( (int) $user_id, 'edit_post', (int) $post_id );
	}

	/**
	 * A date as Y-m-d, '' when it is not a real date.
	 *
	 * @param string $value Date.
	 * @return string
	 */
	private static function clean_date( $value ) {
		$value = trim( $value );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts ) ) {
			return '';
		}
		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ? $value : '';
	}

	/**
	 * Positive, unique IDs from a comma separated list or an array.
	 *
	 * @param mixed $value IDs.
	 * @return int[]
	 */
	public static function id_list( $value ) {
		if ( is_array( $value ) ) {
			$value = implode( ',', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}
		$ids = array_filter( array_map( 'absint', explode( ',', is_scalar( $value ) ? (string) $value : '' ) ) );
		return array_values( array_unique( $ids ) );
	}

	/**
	 * The stored values of a choice field.
	 *
	 * @param array $field Field definition.
	 * @return string[]
	 */
	public static function choice_values( array $field ) {
		return isset( $field['choices'] ) && is_array( $field['choices'] ) ? array_map( 'strval', array_keys( $field['choices'] ) ) : array();
	}

	/**
	 * Square brackets as entities, so a shortcode in text that comes from outside (a CSV
	 * import, the submission form) is shown, never run; the page shows the same brackets.
	 *
	 * @param string $text Text or HTML.
	 * @return string
	 */
	public static function inert_shortcodes( $text ) {
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), (string) $text );
	}

	/* Reading --------------------------------------------------------------- */

	/**
	 * The value of a field of a listing: the stored value, or the field's default while
	 * the post has none stored (a new post, a post made by code).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Field key.
	 * @return string|string[] An array for "Choices (many)"; '' for an unknown field.
	 */
	public static function get( $post_id, $key ) {
		$post_type = get_post_type( $post_id );
		$field     = $post_type ? self::definition( $post_type, $key ) : null;
		if ( null === $field ) {
			return '';
		}
		$many = 'choices' === $field['type'];
		if ( ! metadata_exists( 'post', $post_id, $key ) ) {
			if ( isset( $field['default'] ) ) {
				return $many ? array( (string) $field['default'] ) : (string) $field['default'];
			}
			return $many ? array() : '';
		}
		$value = get_post_meta( $post_id, $key, true );
		if ( $many ) {
			if ( is_array( $value ) ) {
				return array_values( array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
			}
			return '' === $value ? array() : array( (string) $value );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * A field of a listing as plain text for people (not escaped): choice labels,
	 * Yes/No, numbers in the site's format with their unit, dates in the site's date
	 * format, addresses of attachments, titles of related posts.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Field key.
	 * @return string
	 */
	public static function text( $post_id, $key ) {
		$post_type = get_post_type( $post_id );
		$field     = $post_type ? self::definition( $post_type, $key ) : null;
		return null !== $field ? self::format( $field, self::get( $post_id, $key ) ) : '';
	}

	/**
	 * A value of a field as plain text (see text()).
	 *
	 * @param array           $field Field definition.
	 * @param string|string[] $value Stored value.
	 * @return string
	 */
	public static function format( array $field, $value ) {
		$choices = isset( $field['choices'] ) && is_array( $field['choices'] ) ? $field['choices'] : array();
		if ( 'choices' === $field['type'] ) {
			$labels = array();
			foreach ( (array) $value as $item ) {
				$labels[] = isset( $choices[ $item ] ) ? $choices[ $item ] : (string) $item;
			}
			return wp_sprintf( '%l', $labels );
		}
		$value = (string) $value;
		switch ( $field['type'] ) {
			case 'choice':
				return isset( $choices[ $value ] ) ? $choices[ $value ] : $value;
			case 'toggle':
				return '1' === $value ? __( 'Yes', 'arn-smart-site-utilities-for-elementor' ) : __( 'No', 'arn-smart-site-utilities-for-elementor' );
			case 'number':
				return '' === $value ? '' : self::format_number( $value, isset( $field['unit'] ) ? $field['unit'] : '' );
			case 'date':
				return '' === $value ? '' : (string) mysql2date( get_option( 'date_format' ), $value . ' 00:00:00' );
			case 'rich':
				return trim( wp_strip_all_tags( $value ) );
			case 'image':
			case 'gallery':
			case 'file':
				$urls = array_filter( array_map( 'wp_get_attachment_url', self::id_list( $value ) ) );
				return implode( ', ', $urls );
			case 'relation':
				$titles = array();
				foreach ( self::id_list( $value ) as $id ) {
					$titles[] = get_the_title( $id );
				}
				return wp_sprintf( '%l', $titles );
		}
		return $value;
	}

	/**
	 * A number in the site's format with its unit: prices in the listings currency, areas
	 * and distances in the units of the settings (the values are entered in those units).
	 *
	 * @param string $value Stored number.
	 * @param string $unit  Unit of the definition (USD, sq_ft, mi, ft, acres) or ''.
	 * @return string
	 */
	private static function format_number( $value, $unit ) {
		$fraction = strrchr( $value, '.' );
		$decimals = false !== $fraction ? min( 6, strlen( $fraction ) - 1 ) : 0;
		$number   = number_format_i18n( (float) $value, $decimals );
		if ( 'USD' === $unit ) {
			/* translators: 1: currency code, 2: amount. */
			return sprintf( _x( '%1$s %2$s', 'currency code and amount', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Listings::currency(), $number );
		}
		$label = self::unit_label( $unit );
		/* translators: 1: number, 2: unit. */
		return '' === $label ? $number : sprintf( _x( '%1$s %2$s', 'number and unit', 'arn-smart-site-utilities-for-elementor' ), $number, $label );
	}

	/**
	 * The short name of a unit of a field definition, by the settings for areas and
	 * distances; the currency code for prices.
	 *
	 * @param string $unit Unit of the definition.
	 * @return string
	 */
	public static function unit_label( $unit ) {
		$settings = ARNSMESU_Listings::settings();
		switch ( $unit ) {
			case 'USD':
				return ARNSMESU_Listings::currency();
			case 'sq_ft':
				return 'sqm' === $settings['area_unit'] ? _x( 'm²', 'area unit', 'arn-smart-site-utilities-for-elementor' ) : _x( 'sq ft', 'area unit', 'arn-smart-site-utilities-for-elementor' );
			case 'mi':
				return 'km' === $settings['distance_unit'] ? _x( 'km', 'distance unit', 'arn-smart-site-utilities-for-elementor' ) : _x( 'mi', 'distance unit', 'arn-smart-site-utilities-for-elementor' );
			case 'ft':
				return _x( 'ft', 'length unit', 'arn-smart-site-utilities-for-elementor' );
			case 'acres':
				return _x( 'acres', 'area unit', 'arn-smart-site-utilities-for-elementor' );
		}
		return '';
	}
}
