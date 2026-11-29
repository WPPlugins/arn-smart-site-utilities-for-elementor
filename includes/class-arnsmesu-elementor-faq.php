<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_FAQ extends ARNSMESU_Elementor_Widget_Base {
	use ARNSMESU_Elementor_Section_Heading;

	public function get_style_depends() {
		return array_merge( array( 'arnsmesu-navigation' ), ARNSMESU_Icon_Library::style_handles() );
	}

	public function get_script_depends() {
		return array( 'arnsmesu-navigation-runtime' );
	}
	public function get_name() { return 'arnsmesu-faq'; }
	public function get_title() { return __( 'ARN FAQ', 'arn-smart-site-utilities-for-elementor' ); }
	public function get_icon() { return 'eicon-accordion'; }
	public function get_categories() { return array( 'arn-smart-site-utilities' ); }

	protected function register_controls() {
		$this->arnsmesu_register_section_heading_controls();
		$this->start_controls_section( 'items_section', array( 'label' => __( 'FAQ Items', 'arn-smart-site-utilities-for-elementor' ) ) );
		$repeater = new \Elementor\Repeater();
		$repeater->add_control( 'question', array( 'label' => __( 'Question', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Your question', 'arn-smart-site-utilities-for-elementor' ), 'label_block' => true, 'dynamic' => array( 'active' => true ) ) );
		$repeater->add_control( 'answer', array( 'label' => __( 'Answer', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::WYSIWYG, 'default' => __( 'Your answer', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'items', array( 'label' => __( 'Items', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'title_field' => '{{{ question }}}', 'default' => array( array( 'question' => __( 'What services do you provide?', 'arn-smart-site-utilities-for-elementor' ), 'answer' => __( 'We provide integrated solutions.', 'arn-smart-site-utilities-for-elementor' ) ), array( 'question' => __( 'How do we start?', 'arn-smart-site-utilities-for-elementor' ), 'answer' => __( 'Contact our team.', 'arn-smart-site-utilities-for-elementor' ) ) ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'behavior', array( 'label' => __( 'Behavior', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'first_open', array( 'label' => __( 'Initially open item', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'default' => 1, 'description' => __( 'Use 0 to start with every item closed.', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'multiple_open', array( 'label' => __( 'Allow multiple open', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '' ) );
		$this->add_control( 'show_toggle_all', array( 'label' => __( 'Show open/close all control', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '', 'condition' => array( 'multiple_open' => 'yes' ) ) );
		// Placeholders, not defaults: Elementor would save the English labels with every FAQ. Empty fields use the translated labels.
		$this->add_control( 'open_all_text', array( 'label' => __( 'Open all text', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'placeholder' => __( 'Open all', 'arn-smart-site-utilities-for-elementor' ), 'condition' => array( 'multiple_open' => 'yes', 'show_toggle_all' => 'yes' ) ) );
		$this->add_control( 'close_all_text', array( 'label' => __( 'Close all text', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'placeholder' => __( 'Close all', 'arn-smart-site-utilities-for-elementor' ), 'condition' => array( 'multiple_open' => 'yes', 'show_toggle_all' => 'yes' ) ) );
		$this->add_control( 'enable_deep_link', array( 'label' => __( 'Enable item URL hash', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '' ) );
		$this->add_control( 'enable_schema', array( 'label' => __( 'Enable FAQ schema', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'open_icon', array( 'label' => __( 'Open icon', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::ICONS, 'default' => array( 'value' => 'fas fa-plus', 'library' => 'fa-solid' ) ) );
		$this->add_control( 'close_icon', array( 'label' => __( 'Close icon', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::ICONS, 'default' => array( 'value' => 'fas fa-minus', 'library' => 'fa-solid' ) ) );
		$this->add_control( 'duration', array( 'label' => __( 'Animation duration (ms)', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'max' => 2000, 'default' => 300 ) );
		$this->end_controls_section();

		$this->start_controls_section( 'item_style', array( 'label' => __( 'Item', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'bg', array( 'label' => __( 'Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'default' => '#fff', 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__item' => 'background:{{VALUE}};' ) ) );
		$this->add_control( 'bg_open', array( 'label' => __( 'Open background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__item.is-open' => 'background:{{VALUE}};' ) ) );
		$this->add_responsive_control( 'gap', array( 'label' => __( 'Gap', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ), 'default' => array( 'unit' => 'px', 'size' => 14 ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq' => 'gap:{{SIZE}}{{UNIT}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Border::get_type(), array( 'name' => 'border', 'selector' => '{{WRAPPER}} .arnsmesu-faq__item' ) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name' => 'shadow', 'selector' => '{{WRAPPER}} .arnsmesu-faq__item' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'question_style', array( 'label' => __( 'Question', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'question_alignment', array( 'label' => __( 'Text Alignment', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE, 'default' => 'start', 'options' => array( 'start' => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' ) ), 'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ), 'end' => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' ) ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__question' => 'text-align:{{VALUE}};' ) ) );
		$this->add_control( 'q_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__question' => 'color:{{VALUE}};' ) ) );
		$this->add_control( 'q_open_color', array( 'label' => __( 'Open color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__item.is-open .arnsmesu-faq__question' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'q_typo', 'selector' => '{{WRAPPER}} .arnsmesu-faq__question' ) );
		$this->add_responsive_control( 'question_padding', array( 'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em', '%' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__button' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_control( 'icon_color', array( 'label' => __( 'Icon color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__icon' => 'color:{{VALUE}};' ) ) );
		$this->add_control( 'icon_open_color', array( 'label' => __( 'Open icon color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__item.is-open .arnsmesu-faq__icon' => 'color:{{VALUE}};' ) ) );
		$this->add_responsive_control( 'icon_size', array( 'label' => __( 'Icon size', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 8, 'max' => 80 ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__icon' => 'font-size:{{SIZE}}{{UNIT}};', '{{WRAPPER}} .arnsmesu-faq__icon svg' => 'width:{{SIZE}}{{UNIT}};height:{{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'answer_style', array( 'label' => __( 'Answer', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'answer_alignment', array( 'label' => __( 'Text Alignment', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::CHOOSE, 'default' => 'start', 'options' => array( 'start' => array( 'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'start' ) ), 'center' => array( 'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ), 'icon' => 'eicon-text-align-center' ), 'end' => array( 'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ), 'icon' => self::inline_side_icon( 'eicon-text-align-', 'end' ) ) ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__answer-inner' => 'text-align:{{VALUE}};' ) ) );
		$this->add_control( 'a_color', array( 'label' => __( 'Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__answer-inner' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'a_typo', 'selector' => '{{WRAPPER}} .arnsmesu-faq__answer-inner' ) );
		$this->add_responsive_control( 'answer_padding', array( 'label' => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em', '%' ), 'selectors' => array( '{{WRAPPER}} .arnsmesu-faq__answer-inner' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->end_controls_section();
		$this->arnsmesu_register_section_heading_style_controls();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$items    = ! empty( $settings['items'] ) && is_array( $settings['items'] ) ? $settings['items'] : array();
		if ( empty( $items ) ) {
			return;
		}

		$multiple       = isset( $settings['multiple_open'] ) && 'yes' === $settings['multiple_open'];
		$show_toggle    = $multiple && isset( $settings['show_toggle_all'] ) && 'yes' === $settings['show_toggle_all'];
		$deep_link      = isset( $settings['enable_deep_link'] ) && 'yes' === $settings['enable_deep_link'];
		$post_id        = get_queried_object_id();
		$schema_enabled = ( ! isset( $settings['enable_schema'] ) || 'yes' === $settings['enable_schema'] ) && ARNSMESU_Meta::should_output( 'schema', $post_id );
		$first_open     = isset( $settings['first_open'] ) ? absint( $settings['first_open'] ) : 1;
		$config         = array(
			'multiple' => $multiple,
			'duration' => isset( $settings['duration'] ) ? max( 0, absint( $settings['duration'] ) ) : 300,
			'deepLink' => $deep_link,
		);
		$schema         = array();
		$rendered       = array();

		foreach ( $items as $item ) {
			$question = isset( $item['question'] ) ? trim( wp_strip_all_tags( $item['question'] ) ) : '';
			$answer   = isset( $item['answer'] ) ? trim( $item['answer'] ) : '';
			if ( '' === $question || '' === wp_strip_all_tags( $answer ) ) {
				continue;
			}
			$rendered[] = array( 'question' => $question, 'answer' => $answer );
		}
		if ( empty( $rendered ) ) {
			return;
		}
		$open_all_text  = trim( (string) ( $settings['open_all_text'] ?? '' ) );
		$close_all_text = trim( (string) ( $settings['close_all_text'] ?? '' ) );
		$open_all_text  = '' !== $open_all_text ? $open_all_text : __( 'Open all', 'arn-smart-site-utilities-for-elementor' );
		$close_all_text = '' !== $close_all_text ? $close_all_text : __( 'Close all', 'arn-smart-site-utilities-for-elementor' );
		?>
		<div class="arnsmesu-faq-wrap">
			<?php $this->arnsmesu_render_section_heading( $settings ); ?>
			<?php if ( $show_toggle ) : ?>
				<button class="arnsmesu-faq__toggle-all" type="button" data-open-text="<?php echo esc_attr( $open_all_text ); ?>" data-close-text="<?php echo esc_attr( $close_all_text ); ?>"><?php echo esc_html( $open_all_text ); ?></button>
			<?php endif; ?>
			<div class="arnsmesu-faq" data-faq-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
				<?php foreach ( $rendered as $index => $item ) :
					$is_open   = $first_open === ( $index + 1 );
					$base_id   = 'arnsmesu-faq-' . $this->get_id() . '-' . ( $index + 1 );
					$button_id = $base_id . '-button';
					$panel_id  = $base_id . '-panel';
					$hash_id   = $deep_link ? $base_id : '';
				?>
					<div class="arnsmesu-faq__item<?php echo $is_open ? ' is-open' : ''; ?>"<?php echo $hash_id ? ' id="' . esc_attr( $hash_id ) . '"' : ''; ?>>
						<button id="<?php echo esc_attr( $button_id ); ?>" class="arnsmesu-faq__button" type="button" aria-expanded="<?php echo $is_open ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $panel_id ); ?>">
							<span class="arnsmesu-faq__question"><?php echo esc_html( $item['question'] ); ?></span>
							<span class="arnsmesu-faq__icon arnsmesu-faq__icon--open"><?php \Elementor\Icons_Manager::render_icon( $settings['open_icon'] ?? array(), array( 'aria-hidden' => 'true' ) ); ?></span>
							<span class="arnsmesu-faq__icon arnsmesu-faq__icon--close"><?php \Elementor\Icons_Manager::render_icon( $settings['close_icon'] ?? array(), array( 'aria-hidden' => 'true' ) ); ?></span>
						</button>
						<div id="<?php echo esc_attr( $panel_id ); ?>" class="arnsmesu-faq__answer" role="region" aria-labelledby="<?php echo esc_attr( $button_id ); ?>"<?php echo $is_open ? '' : ' hidden'; ?>>
							<div class="arnsmesu-faq__answer-inner"><?php echo wp_kses_post( $item['answer'] ); ?></div>
						</div>
					</div>
					<?php
					if ( $schema_enabled ) {
						$schema[] = array( '@type' => 'Question', 'name' => trim( html_entity_decode( wp_strip_all_tags( (string) $item['question'] ), ENT_QUOTES, 'UTF-8' ) ), 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => wp_strip_all_tags( $item['answer'] ) ) );
					}
				endforeach;
				?>
			</div>
		</div>
		<?php
		if ( ! empty( $schema ) ) {
			self::add_page_questions( $schema, $post_id );
		}
	}

	/** Questions of every FAQ widget on the page, for one FAQPage. */
	private static $page_questions = array();

	/** Page the questions belong to (its canonical address names the FAQPage). */
	private static $page_post_id = 0;

	/**
	 * Search engines expect one FAQPage per page: the FAQ widgets of a page add
	 * their questions here and the footer prints them once. A widget rendered
	 * after the footer has started (or without one) prints its own, as before.
	 *
	 * @param array $questions Question nodes.
	 * @param int   $post_id   Queried object ID.
	 * @return void
	 */
	private static function add_page_questions( array $questions, $post_id ) {
		if ( did_action( 'wp_footer' ) ) {
			self::print_schema( $questions, $post_id );
			return;
		}
		if ( ! self::$page_questions ) {
			self::$page_post_id = (int) $post_id;
			add_action( 'wp_footer', array( __CLASS__, 'print_page_schema' ), 20 );
		}
		foreach ( $questions as $question ) {
			// The same question in two widgets is listed once.
			self::$page_questions[ $question['name'] ] = $question;
		}
	}

	/** The page's FAQPage in the footer. */
	public static function print_page_schema() {
		if ( ! self::$page_questions ) {
			return;
		}
		self::print_schema( array_values( self::$page_questions ), self::$page_post_id );
		self::$page_questions = array();
	}

	private static function print_schema( array $questions, $post_id ) {
		$data = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'@id'        => ARNSMESU_Meta::canonical_url( $post_id ) . '#faq',
			'mainEntity' => $questions,
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & escaped, closing tags neutralized.
		echo '<script type="application/ld+json">' . str_replace( '</', '<\/', wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) ) . '</script>';
	}
}
