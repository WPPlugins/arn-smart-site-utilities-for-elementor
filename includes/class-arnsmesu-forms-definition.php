<?php
/**
 * Forms (VDX-F-050): the form of a message, read from the saved settings of
 * its ARN Form widget, never from what the browser sends.
 *
 * Form key: "<post ID>:<Elementor element ID>". The post is the one whose
 * Elementor content holds the widget: a page, or a template (a Header & Footer
 * layout, a saved template) when the widget is drawn from it. ARN Smart Vendix
 * reads the same keys and settings.
 *
 * Widget settings (the data contract of the ARN Form widget; a control left at
 * its default is not saved, so normalize() applies default_settings()):
 *
 *   form_template      contact
 *   form_name          name in the entries list and the e-mails (default: post title)
 *   fields_source      template (default: the contact fields, default_fields()) | custom (the repeater)
 *   heading            title shown above the form ('' for none)
 *   description        text under the title ('' for none)
 *   layout             '' (stacked) | stacked | inline (the heading beside the form)
 *   fields             repeater (read when fields_source is "custom"), one row per field:
 *     _id              Elementor row ID
 *     field_type       text | email | tel | textarea | number | select | checkbox |
 *                      radio | date | hidden | acceptance
 *     field_label      label
 *     field_name       machine name (a–z, 0–9, _); default "field_<_id>"
 *     required         "yes" | ""  (acceptance is always required, hidden never)
 *     field_options    select, checkbox, radio: one option per line, "Label" or "Label|value";
 *                      a checkbox without options is a single box sending "1"
 *     field_width      100 | 50 | 33
 *     placeholder      placeholder text
 *     max_length       characters, at most the type's limit (MAX_LENGTH)
 *     min, max         number range
 *     hidden_source    hidden: page_url | page_title | referrer | query | custom
 *     default_value    hidden "custom": the value; hidden "query": the address parameter name
 *   submit_text        text of the button
 *   success_heading    bold first line after a sent message (default: a thank-you heading)
 *   success_message    the line under it (default: a thank-you text)
 *   redirect_url       Elementor URL control ( url ): address to open after a sent message
 *   notify             "" (yes) | yes | no
 *   email_to           recipient (default: the default recipient of the Forms settings,
 *                      else the Company Data e-mail, else the site admin)
 *   email_subject      subject template (default: DEFAULT_SUBJECT)
 *   email_body         body template (default: {all_fields} and the page)
 *   email_reply_to     name of the e-mail field for Reply-To (default: the first e-mail field)
 *
 * Templates of the e-mails: {field:<name>}, {all_fields}, {form_name},
 * {page_url}, {site_name}, {entry_id}, {date} (ARNSMESU_Forms_Notify::fill()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Definition {

	/** Widget name of the ARN Form widget. */
	const WIDGETS = array( 'arnsmesu-form' );

	const TEMPLATES = array( 'contact' );

	const TYPES = array( 'text', 'email', 'tel', 'textarea', 'number', 'select', 'checkbox', 'radio', 'date', 'hidden', 'acceptance' );

	/** Types whose value is one of the field's options. */
	const CHOICE_TYPES = array( 'select', 'checkbox', 'radio' );

	const WIDTHS = array( '100', '50', '33' );

	const HIDDEN_SOURCES = array( 'page_url', 'page_title', 'referrer', 'query', 'custom' );

	/** Longest value per field type, in characters (a check box group: per chosen option). */
	const MAX_LENGTH = array(
		'text'       => 200,
		'email'      => 190,
		'tel'        => 40,
		'textarea'   => 5000,
		'number'     => 30,
		'select'     => 200,
		'checkbox'   => 200,
		'radio'      => 200,
		'date'       => 10,
		'hidden'     => 500,
		'acceptance' => 1,
	);

	/** At most this many fields and options per field are read. */
	const MAX_FIELDS  = 50;
	const MAX_OPTIONS = 100;

	/* Form key ---------------------------------------------------------------- */

	/**
	 * @param int    $post_id    Post that holds the widget.
	 * @param string $element_id Elementor element ID.
	 * @return string
	 */
	public static function key( $post_id, $element_id ) {
		return (int) $post_id . ':' . $element_id;
	}

	/**
	 * @param string $key "<post ID>:<element ID>".
	 * @return array{0:int,1:string}|null
	 */
	public static function parse_key( $key ) {
		if ( ! is_string( $key ) || ! preg_match( '/^([1-9][0-9]{0,19}):([A-Za-z0-9]{1,32})$/', $key, $parts ) ) {
			return null;
		}
		return array( (int) $parts[1], $parts[2] );
	}

	/* Finding the form -------------------------------------------------------- */

	/**
	 * The form of a key: its widget in the published post.
	 *
	 * @param string $key Form key.
	 * @return array|null Normalized form (normalize()) with 'key', 'post_id' and 'element_id'.
	 */
	public static function find( $key ) {
		$parts = self::parse_key( $key );
		if ( ! $parts ) {
			return null;
		}
		$found = self::search( $parts[0], $parts[1] );
		if ( ! $found ) {
			return null;
		}
		$form = self::normalize( $found['settings'], $found['widget'], $found['post_id'] );
		// A widget whose rows are all empty or invalid takes no message.
		if ( ! $form['fields'] ) {
			return null;
		}
		$form['key']        = $key;
		$form['post_id']    = $found['post_id'];
		$form['element_id'] = $parts[1];
		return $form;
	}

	/**
	 * @param int    $post_id    Post to read.
	 * @param string $element_id Element ID.
	 * @return array{settings:array,widget:string,post_id:int}|null
	 */
	private static function search( $post_id, $element_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
			return null;
		}
		$data = get_post_meta( $post_id, '_elementor_data', true );
		$data = is_string( $data ) ? $data : (string) wp_json_encode( $data );
		// A content without the element ID is not decoded.
		if ( false === strpos( $data, '"' . $element_id . '"' ) ) {
			return null;
		}
		$elements = json_decode( $data, true );
		$element  = self::element( is_array( $elements ) ? $elements : array(), $element_id );
		if ( ! $element ) {
			return null;
		}
		return array(
			'settings' => isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array(),
			'widget'   => (string) $element['widgetType'],
			'post_id'  => (int) $post_id,
		);
	}

	/**
	 * The ARN Form widget with an element ID in an element list, at any depth.
	 *
	 * @param array  $elements   Elementor elements.
	 * @param string $element_id Element ID.
	 * @return array|null
	 */
	private static function element( array $elements, $element_id ) {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			$type = isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '';
			if ( isset( $element['id'] ) && $element_id === (string) $element['id'] && in_array( $type, self::WIDGETS, true ) ) {
				return $element;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$found = self::element( $element['elements'], $element_id );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/* Contract ----------------------------------------------------------------- */

	/**
	 * Widget settings that are not saved while left at their default. The ARN
	 * Form widget uses these values as the defaults of its controls.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'form_template'     => 'contact',
			'form_name'         => '',
			'fields_source'     => 'template',
			'heading'           => '',
			'description'       => '',
			'layout'            => '',
			'fields'            => self::default_fields(),
			'submit_text'       => '',
			'success_heading'   => '',
			'success_message'   => '',
			'redirect_url'      => array( 'url' => '' ),
			'notify'            => '',
			'email_to'          => '',
			'email_subject'     => '',
			'email_body'        => '',
			'email_reply_to'    => '',
		);
	}

	/**
	 * The contact fields: the form of a widget without its own fields, and the
	 * default rows of the fields repeater. The same rows, labels and names as
	 * the contact template of ARN Smart Vendix, which draws a moved widget with them.
	 *
	 * @return array[]
	 */
	public static function default_fields() {
		$subject                  = self::row( 'subject', 'select', __( 'Subject', 'arn-smart-site-utilities-for-elementor' ), false, '50' );
		$subject['field_options'] = implode( "\n", array( __( 'General question', 'arn-smart-site-utilities-for-elementor' ), __( 'Sales', 'arn-smart-site-utilities-for-elementor' ), __( 'Support', 'arn-smart-site-utilities-for-elementor' ) ) );
		return array(
			self::row( 'name', 'text', __( 'Name', 'arn-smart-site-utilities-for-elementor' ), true, '50' ),
			self::row( 'email', 'email', __( 'Email', 'arn-smart-site-utilities-for-elementor' ), true, '50' ),
			self::row( 'phone', 'tel', __( 'Phone', 'arn-smart-site-utilities-for-elementor' ), false, '50' ),
			$subject,
			self::row( 'message', 'textarea', __( 'Message', 'arn-smart-site-utilities-for-elementor' ), true, '100' ),
			self::row( 'consent', 'acceptance', __( 'I agree that my details are stored to answer my message.', 'arn-smart-site-utilities-for-elementor' ), true, '100' ),
		);
	}

	/**
	 * One repeater row of a template.
	 *
	 * @param string $name     Field name (also the row ID).
	 * @param string $type     Field type.
	 * @param string $label    Label.
	 * @param bool   $required Required.
	 * @param string $width    100, 50 or 33.
	 * @return array
	 */
	private static function row( $name, $type, $label, $required, $width ) {
		return array(
			'_id'         => $name,
			'field_type'  => $type,
			'field_label' => $label,
			'field_name'  => $name,
			'required'    => $required ? 'yes' : '',
			'field_width' => $width,
		);
	}

	/* Normalizing --------------------------------------------------------------- */

	/**
	 * The form as the server reads it: saved settings over the defaults, only
	 * known values, one field per valid row of the widget's own fields
	 * ("custom"), else of the contact fields.
	 *
	 * @param array  $settings Saved widget settings.
	 * @param string $widget   Widget name.
	 * @param int    $post_id  Post that holds the widget (its title is the default name).
	 * @return array{widget:string,template:string,name:string,fields:array[],settings:array}
	 */
	public static function normalize( array $settings, $widget, $post_id = 0 ) {
		$settings = array_merge( self::default_settings(), $settings );
		$template = in_array( $settings['form_template'], self::TEMPLATES, true ) ? $settings['form_template'] : 'contact';
		$name     = self::text( $settings['form_name'], 190 );
		if ( '' === $name && $post_id ) {
			$name = self::text( get_post_field( 'post_title', $post_id, 'raw' ), 190 );
		}

		$rows   = 'custom' === $settings['fields_source'] ? $settings['fields'] : self::default_fields();
		$fields = array();
		$used   = array();
		$rows   = is_array( $rows ) ? array_slice( array_values( $rows ), 0, self::MAX_FIELDS ) : array();
		foreach ( $rows as $index => $row ) {
			$field = is_array( $row ) ? self::field( $row, $index, $used ) : null;
			if ( $field ) {
				$fields[] = $field;
			}
		}

		$clean = array();
		foreach ( array( 'heading', 'submit_text', 'success_heading', 'email_subject' ) as $key ) {
			$clean[ $key ] = self::text( $settings[ $key ], 200 );
		}
		foreach ( array( 'description', 'success_message', 'email_body' ) as $key ) {
			$clean[ $key ] = is_string( $settings[ $key ] ) ? sanitize_textarea_field( $settings[ $key ] ) : '';
		}
		$clean['email_to']       = is_string( $settings['email_to'] ) ? sanitize_text_field( $settings['email_to'] ) : '';
		$clean['email_reply_to'] = is_string( $settings['email_reply_to'] ) ? sanitize_key( $settings['email_reply_to'] ) : '';
		$clean['notify']         = in_array( $settings['notify'], array( 'yes', 'no' ), true ) ? $settings['notify'] : '';
		$clean['redirect_url']   = self::redirect( $settings['redirect_url'] );
		$clean['layout']         = 'inline' === $settings['layout'] ? 'inline' : 'stacked';

		return array(
			'widget'   => (string) $widget,
			'template' => $template,
			'name'     => $name,
			'fields'   => $fields,
			'settings' => $clean,
		);
	}

	/**
	 * One field from a repeater row; null for a choice field without options.
	 *
	 * @param array             $row   Repeater row.
	 * @param int               $index Row position.
	 * @param array<string,int> $used  Names taken by the rows before.
	 * @return array|null
	 */
	private static function field( array $row, $index, array &$used ) {
		$row  = array_merge(
			array(
				'_id'           => '',
				'field_type'    => 'text',
				'field_label'   => '',
				'field_name'    => '',
				'required'      => '',
				'field_options' => '',
				'field_width'   => '100',
				'placeholder'   => '',
				'max_length'    => '',
				'min'           => '',
				'max'           => '',
				'hidden_source' => 'page_url',
				'default_value' => '',
			),
			$row
		);
		$type = in_array( $row['field_type'], self::TYPES, true ) ? $row['field_type'] : 'text';
		$id   = is_scalar( $row['_id'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $row['_id'] ) : '';

		$options = in_array( $type, self::CHOICE_TYPES, true ) ? self::parse_options( $row['field_options'] ) : array();
		if ( ! $options && in_array( $type, array( 'select', 'radio' ), true ) ) {
			return null;
		}

		$name = is_scalar( $row['field_name'] ) ? trim( preg_replace( '/[^a-z0-9_]+/', '_', strtolower( (string) $row['field_name'] ) ), '_' ) : '';
		$name = substr( $name, 0, 40 );
		if ( '' === $name ) {
			$name = 'field_' . ( '' !== $id ? strtolower( $id ) : (string) ( $index + 1 ) );
		}
		$base = $name;
		$step = 2;
		while ( isset( $used[ $name ] ) ) {
			$name = $base . '_' . $step;
			$step++;
		}
		$used[ $name ] = 1;

		$limit      = self::MAX_LENGTH[ $type ];
		$max_length = is_scalar( $row['max_length'] ) ? absint( $row['max_length'] ) : 0;
		$required   = 'yes' === $row['required'];
		if ( 'acceptance' === $type ) {
			$required = true;
		}
		if ( 'hidden' === $type ) {
			$required = false;
		}

		return array(
			'id'          => $id,
			'name'        => $name,
			'type'        => $type,
			'label'       => self::text( $row['field_label'], 200 ),
			'required'    => $required,
			'options'     => $options,
			'width'       => in_array( (string) $row['field_width'], self::WIDTHS, true ) ? (string) $row['field_width'] : '100',
			'placeholder' => self::text( $row['placeholder'], 200 ),
			'max_length'  => $max_length > 0 ? min( $limit, $max_length ) : $limit,
			'min'         => is_scalar( $row['min'] ) && is_numeric( $row['min'] ) ? (float) $row['min'] : null,
			'max'         => is_scalar( $row['max'] ) && is_numeric( $row['max'] ) ? (float) $row['max'] : null,
			'source'      => 'hidden' === $type && in_array( $row['hidden_source'], self::HIDDEN_SOURCES, true ) ? $row['hidden_source'] : 'page_url',
			'default'     => self::text( $row['default_value'], self::MAX_LENGTH['hidden'] ),
		);
	}

	/**
	 * Options of a choice field: one per line, "Label" or "Label|value"; blank
	 * lines and repeated values are left out.
	 *
	 * @param mixed $text Saved option text.
	 * @return array<int,array{label:string,value:string}>
	 */
	public static function parse_options( $text ) {
		$options = array();
		$seen    = array();
		foreach ( preg_split( '/\r\n|\r|\n/', is_string( $text ) ? $text : '' ) as $line ) {
			$parts = explode( '|', $line, 2 );
			$label = self::text( $parts[0], self::MAX_LENGTH['select'] );
			$value = isset( $parts[1] ) ? self::text( $parts[1], self::MAX_LENGTH['select'] ) : $label;
			if ( '' === $label || '' === $value || isset( $seen[ $value ] ) ) {
				continue;
			}
			$seen[ $value ] = true;
			$options[]      = array(
				'label' => $label,
				'value' => $value,
			);
			if ( count( $options ) >= self::MAX_OPTIONS ) {
				break;
			}
		}
		return $options;
	}

	/**
	 * The redirect address of the Elementor URL control: http(s) only.
	 *
	 * @param mixed $control Saved control value.
	 * @return string
	 */
	private static function redirect( $control ) {
		$url = is_array( $control ) && isset( $control['url'] ) && is_string( $control['url'] ) ? trim( $control['url'] ) : '';
		return '' !== $url ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
	}

	/**
	 * A one-line text of at most $length characters.
	 *
	 * @param mixed $value  Value.
	 * @param int   $length Characters.
	 * @return string
	 */
	private static function text( $value, $length ) {
		return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, $length ) : '';
	}
}
