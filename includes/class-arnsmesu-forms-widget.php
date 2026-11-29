<?php
/**
 * ARN Form Elementor widget (VDX-F-050): a contact form whose messages are kept
 * on the site (ARNSMESU_Forms).
 *
 * The controls use the defaults of the data contract
 * (ARNSMESU_Forms_Definition::default_settings()), and render() draws the form
 * the server reads (ARNSMESU_Forms_Definition::normalize()), so what the
 * visitor sees and what the server checks are the same fields. The labels are
 * above the fields; an error shows under its field and is tied to it with
 * aria-describedby. assets/js/forms-front.js sends the form as JSON to the
 * REST route and shows the answer.
 *
 * A form with fields ARN Smart Vendix stores encrypted ("Store encrypted",
 * 4.0.0) takes no message from this plugin; in the Elementor editor render()
 * says so above the form, with the fields and the fix (ARNSMESU_Forms_Sealed).
 *
 * Registered by ARNSMESU_Plugin::register_elementor_widgets() while the forms
 * module runs; the file loads through ARNSMESU_Forms::autoload().
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Forms_Widget extends ARNSMESU_Elementor_Widget_Base {

	public function get_name() {
		return 'arnsmesu-form';
	}

	public function get_title() {
		return __( 'ARN Form', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'form', 'contact', 'email', 'message', 'arn' );
	}

	public function get_style_depends() {
		return array( ARNSMESU_Forms::HANDLE );
	}

	public function get_script_depends() {
		return array( ARNSMESU_Forms::HANDLE );
	}

	/* Controls ----------------------------------------------------------------- */

	protected function register_controls() {
		$defaults = ARNSMESU_Forms_Definition::default_settings();

		$this->start_controls_section( 'form_section', array( 'label' => __( 'Form', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'form_name',
			array(
				'label'       => __( 'Form name', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => $defaults['form_name'],
				'description' => __( 'Shown in the entries list and the e-mails. Empty: the page title.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'heading',
			array(
				'label'   => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => $defaults['heading'],
			)
		);
		$this->add_control(
			'description',
			array(
				'label'   => __( 'Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => $defaults['description'],
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => $defaults['layout'],
				'options' => array(
					''       => __( 'Heading above the form', 'arn-smart-site-utilities-for-elementor' ),
					'inline' => __( 'Heading beside the form', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'fields_source',
			array(
				'label'   => __( 'Fields', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => $defaults['fields_source'],
				'options' => array(
					'template' => __( 'Contact form fields', 'arn-smart-site-utilities-for-elementor' ),
					'custom'   => __( 'My own fields', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'fields',
			array(
				'label'       => __( 'Form fields', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $this->field_controls(),
				'default'     => $defaults['fields'],
				'title_field' => '{{{ field_label }}}',
				'condition'   => array( 'fields_source' => 'custom' ),
			)
		);
		$this->add_control(
			'submit_text',
			array(
				'label'       => __( 'Button text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => $defaults['submit_text'],
				'placeholder' => __( 'Send message', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'after_section', array( 'label' => __( 'After sending', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'success_heading',
			array(
				'label'       => __( 'Success heading', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => $defaults['success_heading'],
				'placeholder' => __( 'Thank you, your message has been sent.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'success_message',
			array(
				'label'       => __( 'Thank-you text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'default'     => $defaults['success_message'],
				'placeholder' => __( 'We will get back to you as soon as we can.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'redirect_url',
			array(
				'label'       => __( 'Open this address instead', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'default'     => $defaults['redirect_url'],
				'options'     => false,
				'placeholder' => home_url( '/thank-you/' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'email_section', array( 'label' => __( 'E-mail', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'notify',
			array(
				'label'   => __( 'Notification e-mail', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => $defaults['notify'],
				'options' => array(
					''   => __( 'Send', 'arn-smart-site-utilities-for-elementor' ),
					'no' => __( 'Do not send', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control(
			'email_to',
			array(
				'label'       => __( 'Send to', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => $defaults['email_to'],
				'description' => __( 'One address. Empty: the default recipient of ARN Utilities → Forms → Settings.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'email_subject',
			array(
				'label'       => __( 'Subject', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => $defaults['email_subject'],
				'placeholder' => __( 'New message from {form_name}', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'email_body',
			array(
				'label'       => __( 'Message', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'default'     => $defaults['email_body'],
				'placeholder' => '{all_fields}',
			)
		);
		$this->add_control(
			'email_reply_to',
			array(
				'label'       => __( 'Reply-To field', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => $defaults['email_reply_to'],
				'description' => __( 'Name of an e-mail field. Empty: the first e-mail field.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'placeholders_note',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Placeholders: {field:name} (a field by its name), {all_fields}, {form_name}, {page_url}, {site_name}, {entry_id}, {date}.', 'arn-smart-site-utilities-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'style_section',
			array(
				'label' => __( 'Form', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'button_background',
			array(
				'label'     => __( 'Button color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-form' => '--arnsmesu-form-button: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_color',
			array(
				'label'     => __( 'Button text color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-form' => '--arnsmesu-form-button-text: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'field_radius',
			array(
				'label'      => __( 'Field corner radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 24,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-form' => '--arnsmesu-form-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * The controls of one repeater row (the row keys of the data contract).
	 *
	 * @return array[]
	 */
	private function field_controls() {
		$repeater = new \Elementor\Repeater();
		$repeater->add_control(
			'field_type',
			array(
				'label'   => __( 'Type', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'text',
				'options' => array(
					'text'       => __( 'Text', 'arn-smart-site-utilities-for-elementor' ),
					'email'      => __( 'Email', 'arn-smart-site-utilities-for-elementor' ),
					'tel'        => __( 'Phone', 'arn-smart-site-utilities-for-elementor' ),
					'url'        => __( 'Web address', 'arn-smart-site-utilities-for-elementor' ),
					'textarea'   => __( 'Long text', 'arn-smart-site-utilities-for-elementor' ),
					'number'     => __( 'Number', 'arn-smart-site-utilities-for-elementor' ),
					'select'     => __( 'Select', 'arn-smart-site-utilities-for-elementor' ),
					'checkbox'   => __( 'Check boxes', 'arn-smart-site-utilities-for-elementor' ),
					'radio'      => __( 'Radio buttons', 'arn-smart-site-utilities-for-elementor' ),
					'date'       => __( 'Date', 'arn-smart-site-utilities-for-elementor' ),
					'time'       => __( 'Time', 'arn-smart-site-utilities-for-elementor' ),
					'hidden'     => __( 'Hidden', 'arn-smart-site-utilities-for-elementor' ),
					'acceptance' => __( 'Consent box', 'arn-smart-site-utilities-for-elementor' ),
					'section'    => __( 'Section heading', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$repeater->add_control(
			'field_label',
			array(
				'label'       => __( 'Label', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Field', 'arn-smart-site-utilities-for-elementor' ),
				'description' => __( 'Check box and consent: [Privacy Policy](https://example.com/privacy) becomes a link that opens in a new tab. A consent label with its own link gets no second privacy policy link.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$repeater->add_control(
			'field_name',
			array(
				'label'       => __( 'Name', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'description' => __( 'Letters, digits and _; used in {field:name}. Empty: made from the row.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array( 'field_type!' => ARNSMESU_Forms_Definition::DISPLAY_TYPES ),
			)
		);
		$repeater->add_control(
			'section_text',
			array(
				'label'       => __( 'Text', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'default'     => '',
				'description' => __( 'Shown under the heading. A section takes no value: it is not sent or stored.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array( 'field_type' => 'section' ),
			)
		);
		$repeater->add_control(
			'required',
			array(
				'label'        => __( 'Required', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				'condition'    => array( 'field_type!' => array( 'hidden', 'acceptance', 'section' ) ),
			)
		);
		$repeater->add_control(
			'field_options',
			array(
				'label'       => __( 'Options', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'default'     => '',
				'description' => __( 'One per line; "Label|value" to send another value. Check boxes without options are one box.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array( 'field_type' => ARNSMESU_Forms_Definition::CHOICE_TYPES ),
			)
		);
		$repeater->add_control(
			'preselect_param',
			array(
				'label'       => __( 'Choose from the address', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => 'service',
				'description' => __( 'Name of an address parameter. A link such as /contact/?service=website chooses the option whose value is "website"; check boxes take several (?service=a&service=b). Other values are ignored.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array( 'field_type' => ARNSMESU_Forms_Definition::CHOICE_TYPES ),
			)
		);
		$repeater->add_control(
			'field_width',
			array(
				'label'     => __( 'Width', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => '100',
				'options'   => array(
					'100' => __( 'Full', 'arn-smart-site-utilities-for-elementor' ),
					'50'  => __( 'Half', 'arn-smart-site-utilities-for-elementor' ),
					'33'  => __( 'One third', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array( 'field_type!' => array( 'hidden', 'section' ) ),
			)
		);
		$repeater->add_control(
			'placeholder',
			array(
				'label'     => __( 'Placeholder', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'field_type' => array( 'text', 'email', 'tel', 'url', 'textarea', 'number', 'select' ) ),
			)
		);
		$repeater->add_control(
			'max_length',
			array(
				'label'     => __( 'Most characters', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => '',
				'min'       => 1,
				'condition' => array( 'field_type' => array( 'text', 'textarea', 'tel', 'url' ) ),
			)
		);
		$repeater->add_control(
			'min',
			array(
				'label'     => __( 'Smallest number', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => '',
				'condition' => array( 'field_type' => 'number' ),
			)
		);
		$repeater->add_control(
			'max',
			array(
				'label'     => __( 'Largest number', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => '',
				'condition' => array( 'field_type' => 'number' ),
			)
		);
		$repeater->add_control(
			'time_min',
			array(
				'label'       => __( 'Earliest time', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => '09:00',
				'description' => __( '24-hour time. A latest time before the earliest one is a range over midnight.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array( 'field_type' => 'time' ),
			)
		);
		$repeater->add_control(
			'time_max',
			array(
				'label'       => __( 'Latest time', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => '17:00',
				'condition'   => array( 'field_type' => 'time' ),
			)
		);
		$repeater->add_control(
			'time_step',
			array(
				'label'       => __( 'Minutes between times', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'default'     => '',
				'min'         => 1,
				'max'         => ARNSMESU_Forms_Definition::MAX_TIME_STEP,
				'description' => __( 'For example 30: every half hour from the earliest time (or from midnight). Empty: any minute.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array( 'field_type' => 'time' ),
			)
		);
		$repeater->add_control(
			'hidden_source',
			array(
				'label'     => __( 'Value', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'page_url',
				'options'   => array(
					'page_url'   => __( 'Page address', 'arn-smart-site-utilities-for-elementor' ),
					'page_title' => __( 'Page title', 'arn-smart-site-utilities-for-elementor' ),
					'referrer'   => __( 'Previous page (referrer)', 'arn-smart-site-utilities-for-elementor' ),
					'query'      => __( 'Address parameter', 'arn-smart-site-utilities-for-elementor' ),
					'custom'     => __( 'Fixed text', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array( 'field_type' => 'hidden' ),
			)
		);
		$repeater->add_control(
			'default_value',
			array(
				'label'       => __( 'Text or parameter name', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'description' => __( 'Fixed text: the value. Address parameter: its name, for example utm_source.', 'arn-smart-site-utilities-for-elementor' ),
				'condition'   => array(
					'field_type'    => 'hidden',
					'hidden_source' => array( 'query', 'custom' ),
				),
			)
		);
		return $repeater->get_controls();
	}

	/* Markup -------------------------------------------------------------------- */

	protected function render() {
		$document = \Elementor\Plugin::$instance->documents->get_current();
		$post_id  = $document ? (int) $document->get_main_id() : (int) get_the_ID();
		$form     = ARNSMESU_Forms_Definition::normalize( $this->get_settings_for_display(), $this->get_name(), $post_id );
		$base     = 'arnsmesu-form-' . $this->get_id();
		$settings = $form['settings'];

		if ( ! $form['fields'] ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="arnsmesu-form__empty">' . esc_html__( 'Add at least one field to the form.', 'arn-smart-site-utilities-for-elementor' ) . '</p>';
			}
			return;
		}

		$submit = '' !== $settings['submit_text'] ? $settings['submit_text'] : __( 'Send message', 'arn-smart-site-utilities-for-elementor' );
		// A section heading is one level under the heading of the form.
		$section_tag = '' !== $settings['heading'] ? 'h4' : 'h3';

		// Fields ARN Smart Vendix stores encrypted: the form takes no message here (ARNSMESU_Forms_Submit). The
		// Elementor editor says why; the page a visitor sees does not.
		$sensitive = ARNSMESU_Forms_Definition::sensitive_labels( $form );
		if ( $sensitive && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			$note = sprintf(
				/* translators: %s: Field labels, separated by commas. */
				__( 'This form does not accept messages: it has fields marked "Store encrypted" (%s), and this plugin cannot encrypt.', 'arn-smart-site-utilities-for-elementor' ),
				implode( ', ', $sensitive )
			);
			echo '<div class="arnsmesu-widget-notice">' . esc_html( $note . ' ' . ARNSMESU_Forms_Sealed::refused_fix() ) . '</div>';
		}
		?>
		<div class="arnsmesu-form-wrap arnsmesu-form-wrap--<?php echo esc_attr( $settings['layout'] ); ?> arnsmesu-form-wrap--<?php echo esc_attr( $form['template'] ); ?>">
			<?php if ( '' !== $settings['heading'] || '' !== $settings['description'] ) : ?>
				<div class="arnsmesu-form__intro">
					<?php if ( '' !== $settings['heading'] ) : ?>
						<h3 class="arnsmesu-form__heading"><?php echo esc_html( $settings['heading'] ); ?></h3>
					<?php endif; ?>
					<?php if ( '' !== $settings['description'] ) : ?>
						<p class="arnsmesu-form__description"><?php echo esc_html( $settings['description'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<form class="arnsmesu-form" method="post" action="<?php echo esc_url( ARNSMESU_Forms::language_url( rest_url( ARNSMESU_Forms_Submit::REST_NAMESPACE . ARNSMESU_Forms_Submit::ROUTE ) ) ); ?>" data-form="<?php echo esc_attr( ARNSMESU_Forms_Definition::key( $post_id, $this->get_id() ) ); ?>" novalidate>
				<div class="arnsmesu-form__fields">
					<?php
					foreach ( $form['fields'] as $field ) {
						if ( 'section' === $field['type'] ) {
							self::render_section( $field, $section_tag );
							continue;
						}
						$this->render_field( $field, $base );
					}
					?>
					<div class="arnsmesu-form__hp" aria-hidden="true">
						<label for="<?php echo esc_attr( $base . '-hp' ); ?>"><?php esc_html_e( 'Leave this field empty', 'arn-smart-site-utilities-for-elementor' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $base . '-hp' ); ?>" name="<?php echo esc_attr( ARNSMESU_Forms_Submit::HONEYPOT ); ?>" value="" tabindex="-1" autocomplete="off">
					</div>
					<div class="arnsmesu-form__actions">
						<button type="submit" class="arnsmesu-form__submit"><?php echo esc_html( $submit ); ?></button>
					</div>
				</div>
				<div class="arnsmesu-form__status" role="alert" hidden></div>
				<noscript><p class="arnsmesu-form__status"><?php esc_html_e( 'Please turn on JavaScript to send this form.', 'arn-smart-site-utilities-for-elementor' ); ?></p></noscript>
			</form>
		</div>
		<?php
	}

	/**
	 * One field: label above, the control, the error line under it.
	 *
	 * @param array  $field Normalized field.
	 * @param string $base  Element ID prefix.
	 * @return void
	 */
	private function render_field( array $field, $base ) {
		$id    = $base . '-' . $field['name'];
		$error = $id . '-error';
		$name  = 'fields[' . $field['name'] . ']';
		$type  = $field['type'];

		if ( 'hidden' === $type ) {
			// Only the referrer comes from the browser; every other hidden value is set by the server.
			if ( 'referrer' === $field['source'] ) {
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="" data-arnsmesu-referrer>';
			}
			return;
		}

		$classes = array( 'arnsmesu-form__field', 'arnsmesu-form__field--' . $type, 'arnsmesu-form__field--w' . $field['width'] );
		$group   = 'radio' === $type || ( 'checkbox' === $type && $field['options'] );
		$single  = 'acceptance' === $type || ( 'checkbox' === $type && ! $field['options'] );
		$wanted  = $field['required'] ? ' required aria-required="true"' : '';
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-field="<?php echo esc_attr( $field['name'] ); ?>"<?php echo $field['required'] ? ' data-required="' . esc_attr( 'acceptance' === $type ? 'acceptance' : 'yes' ) . '"' : ''; ?><?php echo '' !== $field['preselect'] ? ' data-preselect="' . esc_attr( $field['preselect'] ) . '"' : ''; ?>>
			<?php if ( $group ) : ?>
				<fieldset class="arnsmesu-form__choices<?php echo 'checkbox' === $type ? ' arnsmesu-form__choices--chips' : ''; ?>" aria-describedby="<?php echo esc_attr( $error ); ?>">
					<legend class="arnsmesu-form__label"><?php echo esc_html( $field['label'] ); ?><?php self::required_mark( $field ); ?></legend>
					<?php foreach ( $field['options'] as $index => $option ) : ?>
						<label class="arnsmesu-form__choice">
							<input type="<?php echo 'radio' === $type ? 'radio' : 'checkbox'; ?>" name="<?php echo esc_attr( 'radio' === $type ? $name : $name . '[]' ); ?>" value="<?php echo esc_attr( $option['value'] ); ?>"<?php echo 0 === $index && 'radio' === $type ? $wanted : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed attribute string. ?>>
							<span><?php echo esc_html( $option['label'] ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
			<?php elseif ( $single ) : ?>
				<div class="arnsmesu-form__check">
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" aria-describedby="<?php echo esc_attr( $error ); ?>"<?php echo $wanted; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed attribute string. ?>>
					<label for="<?php echo esc_attr( $id ); ?>">
						<?php
						$check_label = ARNSMESU_Forms_Definition::check_label_html( $field['label'] );
						echo $check_label['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped piece by piece in check_label_html().
						// A consent box whose label links a page itself gets no second privacy link.
						if ( 'acceptance' === $type && ! $check_label['links'] ) {
							echo wp_kses_post( get_the_privacy_policy_link() );
						}
						self::required_mark( $field );
						?>
					</label>
				</div>
			<?php else : ?>
				<label class="arnsmesu-form__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?><?php self::required_mark( $field ); ?></label>
				<?php $this->render_control( $field, $id, $name, $error, $wanted ); ?>
			<?php endif; ?>
			<p class="arnsmesu-form__error" id="<?php echo esc_attr( $error ); ?>" hidden></p>
		</div>
		<?php
	}

	/**
	 * A section between the fields: its heading and its text. It has no control
	 * and sends nothing.
	 *
	 * @param array  $field Normalized field of the type "section".
	 * @param string $tag   Heading element: h3, or h4 under the heading of the form.
	 * @return void
	 */
	private static function render_section( array $field, $tag ) {
		if ( '' === $field['label'] && '' === $field['text'] ) {
			return;
		}
		?>
		<div class="arnsmesu-form__section">
			<?php if ( '' !== $field['label'] ) : ?>
				<<?php echo tag_escape( $tag ); ?> class="arnsmesu-form__section-title"><?php echo esc_html( $field['label'] ); ?></<?php echo tag_escape( $tag ); ?>>
			<?php endif; ?>
			<?php if ( '' !== $field['text'] ) : ?>
				<p class="arnsmesu-form__section-text"><?php echo esc_html( $field['text'] ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The input, text area or select of a one-value field.
	 *
	 * @param array  $field  Field.
	 * @param string $id     Control ID.
	 * @param string $name   Control name.
	 * @param string $error  Error line ID.
	 * @param string $wanted The required attributes, or ''.
	 * @return void
	 */
	private function render_control( array $field, $id, $name, $error, $wanted ) {
		$common = ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" class="arnsmesu-form__input" aria-describedby="' . esc_attr( $error ) . '"' . $wanted;
		if ( 'select' === $field['type'] ) {
			echo '<select' . $common . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while built above.
			echo '<option value="">' . esc_html( '' !== $field['placeholder'] ? $field['placeholder'] : __( 'Choose…', 'arn-smart-site-utilities-for-elementor' ) ) . '</option>';
			foreach ( $field['options'] as $option ) {
				echo '<option value="' . esc_attr( $option['value'] ) . '">' . esc_html( $option['label'] ) . '</option>';
			}
			echo '</select>';
			return;
		}
		$extra = '' !== $field['placeholder'] ? ' placeholder="' . esc_attr( $field['placeholder'] ) . '"' : '';
		if ( in_array( $field['type'], array( 'text', 'textarea', 'tel', 'email', 'url' ), true ) ) {
			$extra .= ' maxlength="' . esc_attr( (string) $field['max_length'] ) . '"';
		}
		if ( 'textarea' === $field['type'] ) {
			echo '<textarea rows="5"' . $common . $extra . '></textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while built above.
			return;
		}
		$autocomplete = array(
			'email' => 'email',
			'tel'   => 'tel',
			'url'   => 'url',
		);
		if ( isset( $autocomplete[ $field['type'] ] ) ) {
			$extra .= ' autocomplete="' . esc_attr( $autocomplete[ $field['type'] ] ) . '"';
		}
		if ( 'number' === $field['type'] ) {
			$extra .= ' step="any"';
			$extra .= null !== $field['min'] ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : '';
			$extra .= null !== $field['max'] ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : '';
		}
		if ( 'time' === $field['type'] ) {
			// The browser's step is in seconds.
			$extra .= null !== $field['time_min'] ? ' min="' . esc_attr( $field['time_min'] ) . '"' : '';
			$extra .= null !== $field['time_max'] ? ' max="' . esc_attr( $field['time_max'] ) . '"' : '';
			$extra .= $field['time_step'] > 1 ? ' step="' . esc_attr( (string) ( $field['time_step'] * 60 ) ) . '"' : '';
		}
		echo '<input type="' . esc_attr( $field['type'] ) . '"' . $common . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while built above.
	}

	/**
	 * The star of a required field (the control says "required" to screen readers).
	 *
	 * @param array $field Field.
	 * @return void
	 */
	private static function required_mark( array $field ) {
		if ( $field['required'] ) {
			echo ' <span class="arnsmesu-form__req" aria-hidden="true">*</span>';
		}
	}
}
