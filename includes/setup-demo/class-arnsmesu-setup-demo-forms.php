<?php
/**
 * Setup wizard demos (VDX-F-072 b): the forms of a demo (forms[] of its install data) as
 * widgets.
 *
 * The writer decides first (callback "forms": a form of its own module, such as a contact
 * form to the owner of the record shown, becomes its widget or is left out of a page); every
 * other form is an ARN Form (ARNSMESU_Forms_Definition) with the form's fields, texts and
 * e-mail settings. A file field goes with a note (ARN Form takes no files); {company_email}
 * and other tags in the recipients leave the form's default recipient (Company Data).
 *
 * A widget that is not there is left out with a note.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Demo_Forms {

	/** Text settings of a form that ARN Form takes as they are. */
	const TEXTS = array( 'submit_text', 'success_heading', 'success_message', 'email_subject', 'email_body' );

	/**
	 * The widgets of a form of the demo, array() when the form is not made here (a form the
	 * writer keeps for another place, a missing widget).
	 *
	 * @param string $form_id Form ID in the demo data.
	 * @param array  $context Run context (ARNSMESU_Setup_Demo_Pages).
	 * @param string $where   page.
	 * @return array[] Elementor widgets.
	 */
	public static function elements( $form_id, array &$context, $where ) {
		if ( ! isset( $context['forms'][ $form_id ] ) ) {
			/* translators: %s: form ID in the demo data. */
			$context['notes'][] = sprintf( __( 'The demo form "%s" is missing from the demo data.', 'arn-smart-site-utilities-for-elementor' ), $form_id );
			return array();
		}
		$form = $context['forms'][ $form_id ];
		$name = isset( $form['form_name'] ) ? (string) $form['form_name'] : $form_id;
		$own  = ARNSMESU_Setup_Demo::call( $context['writer'], 'forms', array( $form, $where, $context ) );
		if ( is_array( $own ) ) {
			$widgets = array();
			foreach ( $own as $widget ) {
				$type = is_array( $widget ) && isset( $widget['widgetType'] ) ? (string) $widget['widgetType'] : '';
				if ( '' === $type ) {
					continue;
				}
				if ( ! ARNSMESU_Setup_Demo_Pages::widget_exists( $type ) ) {
					/* translators: 1: form name, 2: Elementor widget name. */
					$context['notes'][] = sprintf( __( 'The form "%1$s" was left out: the widget "%2$s" is not available.', 'arn-smart-site-utilities-for-elementor' ), $name, $type );
					continue;
				}
				$widgets[] = $widget;
			}
			return $widgets;
		}
		$widget = ARNSMESU_Forms_Definition::WIDGETS[0];
		if ( ! ARNSMESU_Setup_Demo_Pages::widget_exists( $widget ) ) {
			/* translators: %s: form name. */
			$context['notes'][] = sprintf( __( 'The form "%s" was left out: ARN Form is not available.', 'arn-smart-site-utilities-for-elementor' ), $name );
			return array();
		}
		return array( ARNSMESU_Setup_Demo_Pages::widget( $widget, self::settings( $form, $context ) ) );
	}

	/**
	 * ARN Form widget settings of a form of the demo (the data contract of
	 * ARNSMESU_Forms_Definition): the form's own fields ("custom"), texts and e-mail settings.
	 *
	 * @param array $form    Form of the demo.
	 * @param array $context Run context.
	 * @return array
	 */
	public static function settings( array $form, array &$context ) {
		$rows    = array();
		$dropped = array();
		foreach ( isset( $form['fields'] ) ? (array) $form['fields'] : array() as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$type = isset( $field['type'] ) ? (string) $field['type'] : 'text';
			if ( ! in_array( $type, ARNSMESU_Forms_Definition::TYPES, true ) ) {
				$dropped[] = isset( $field['label'] ) ? (string) $field['label'] : $type;
				continue;
			}
			$rows[] = self::row( $form, $field, $type );
		}
		if ( $dropped ) {
			$context['notes'][] = sprintf(
				/* translators: 1: form name, 2: field labels. */
				__( 'The form "%1$s" was made without the field %2$s: ARN Form takes no files.', 'arn-smart-site-utilities-for-elementor' ),
				isset( $form['form_name'] ) ? (string) $form['form_name'] : (string) $form['id'],
				'"' . implode( '", "', $dropped ) . '"'
			);
		}

		$settings = array(
			'form_name'     => isset( $form['form_name'] ) ? (string) $form['form_name'] : '',
			'fields_source' => 'custom',
			'fields'        => $rows,
			'heading'       => isset( $form['heading'] ) ? (string) $form['heading'] : '',
			'description'   => isset( $form['description'] ) ? (string) $form['description'] : '',
			'notify'        => isset( $form['notify'] ) && in_array( $form['notify'], array( 'yes', 'no' ), true ) ? $form['notify'] : '',
			'email_to'      => self::recipients( isset( $form['email_to'] ) ? (string) $form['email_to'] : '' ),
		);
		foreach ( self::TEXTS as $key ) {
			if ( isset( $form[ $key ] ) && is_scalar( $form[ $key ] ) ) {
				$settings[ $key ] = (string) $form[ $key ];
			}
		}
		return $settings;
	}

	/**
	 * One field row of the ARN Form repeater.
	 *
	 * @param array  $form  Form of the demo.
	 * @param array  $field Field.
	 * @param string $type  Field type.
	 * @return array
	 */
	private static function row( array $form, array $field, $type ) {
		$name  = isset( $field['name'] ) ? (string) $field['name'] : '';
		$width = isset( $field['width'] ) ? (string) $field['width'] : '100';
		$row   = array(
			'_id'         => substr( md5( (string) $form['id'] . ':' . $name ), 0, 7 ),
			'field_type'  => $type,
			'field_label' => isset( $field['label'] ) ? (string) $field['label'] : '',
			'field_name'  => $name,
			'required'    => ! empty( $field['required'] ) ? 'yes' : '',
			'field_width' => in_array( $width, ARNSMESU_Forms_Definition::WIDTHS, true ) ? $width : '100',
		);
		if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
			$row['field_options'] = implode( "\n", array_map( 'strval', array_filter( $field['options'], 'is_scalar' ) ) );
		}
		if ( isset( $field['placeholder'] ) && is_scalar( $field['placeholder'] ) ) {
			$row['placeholder'] = (string) $field['placeholder'];
		}
		if ( 'hidden' === $type ) {
			$row['hidden_source'] = isset( $field['hidden_source'] ) && in_array( $field['hidden_source'], ARNSMESU_Forms_Definition::HIDDEN_SOURCES, true ) ? $field['hidden_source'] : 'page_url';
		}
		return $row;
	}

	/**
	 * The fixed recipients of a form: e-mail addresses only ({company_email} and other tags
	 * leave the form's default, the Company Data address).
	 *
	 * @param string $to Recipients of the demo data.
	 * @return string
	 */
	private static function recipients( $to ) {
		$emails = array();
		foreach ( explode( ',', $to ) as $address ) {
			$address = sanitize_email( trim( $address ) );
			if ( '' !== $address && is_email( $address ) ) {
				$emails[] = $address;
			}
		}
		return implode( ', ', $emails );
	}
}
