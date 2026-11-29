<?php
/**
 * ARN Plan Comparison Elementor widget (4.0.0, Software & App): the simple
 * comparison table. The plans stand side by side, one row per feature; a feature
 * is included in every plan unless a value line says otherwise ("+", "-" or a
 * value of the plan). On phones a plan switcher shows one plan at a time, or the
 * table scrolls, or each feature becomes a card.
 *
 * A copy of the ARN Smart Vendix widget with the same controls and defaults. The
 * advanced table stays in Vendix: grouped rows (Category Headings), the sticky
 * header, the feature reveal button, the one- and two-plan modes and the plan
 * card layouts with their monthly / annual switch.
 *
 * The stylesheet (assets/css/frontend-plan-comparison.css) and the plan switcher
 * script (assets/js/frontend-interactions.js) are registered when a page uses the
 * widget and load only there.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- This class uses escaped values plus url_attrs(), which returns only escaped allowlisted attributes, and value_markup() / cell_plan_name(), which escape their texts.
final class ARNSMESU_Elementor_Plan_Comparison extends ARNSMESU_Elementor_Corporate_Base {

	public function get_name() {
		return 'arnsmesu-plan-comparison';
	}

	public function get_title() {
		return __( 'ARN Plan Comparison', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-table';
	}

	public function get_keywords() {
		return array( 'comparison', 'compare', 'plans', 'pricing', 'table', 'features', 'arn' );
	}

	public function get_style_depends() {
		if ( ! wp_style_is( 'arnsmesu-plan-comparison', 'registered' ) ) {
			wp_register_style( 'arnsmesu-plan-comparison', ARNSMESU_URL . 'assets/css/frontend-plan-comparison.css', array( 'arnsmesu-frontend' ), ARNSMESU_VERSION );
		}
		return array( 'arnsmesu-plan-comparison' );
	}

	public function get_script_depends() {
		return array( self::interactions_runtime() );
	}

	/**
	 * Sample comparison of a web hosting company's three plans: the feature list and
	 * the value of each plan. Every feature name is translated once, so the value
	 * lines keep matching the main list in every language.
	 *
	 * @return array{features: string, overrides: string}
	 */
	private static function demo_comparison() {
		$staging   = __( 'Staging copy of each site', 'arn-smart-site-utilities-for-elementor' );
		$domain    = __( 'Free domain for the first year', 'arn-smart-site-utilities-for-elementor' );
		$unlimited = __( 'Unlimited', 'arn-smart-site-utilities-for-elementor' );
		/* translators: %d: disk space in gigabytes. */
		$gigabytes = __( '%d GB', 'arn-smart-site-utilities-for-elementor' );
		// Feature name, then the Starter, Business and Agency values; a name alone is included in every plan.
		$rows = array(
			array( __( 'Websites', 'arn-smart-site-utilities-for-elementor' ), '1', '10', '50' ),
			array(
				__( 'SSD storage', 'arn-smart-site-utilities-for-elementor' ),
				sprintf( $gigabytes, 20 ),
				sprintf( $gigabytes, 100 ),
				sprintf( $gigabytes, 250 ),
			),
			array(
				__( 'Monthly visits', 'arn-smart-site-utilities-for-elementor' ),
				number_format_i18n( 25000 ),
				number_format_i18n( 150000 ),
				number_format_i18n( 500000 ),
			),
			array( __( 'Free SSL certificates', 'arn-smart-site-utilities-for-elementor' ) ),
			array( __( 'Email accounts', 'arn-smart-site-utilities-for-elementor' ), '5', '50', $unlimited ),
			array(
				__( 'Automatic backups', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Weekly', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Daily', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Twice a day', 'arn-smart-site-utilities-for-elementor' ),
			),
			array( $staging, '-', '+', '+' ),
			array( $domain, '-', '+', '+' ),
			array(
				__( 'Support', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Email', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Live chat', 'arn-smart-site-utilities-for-elementor' ),
				__( 'Priority phone', 'arn-smart-site-utilities-for-elementor' ),
			),
		);
		$features  = array();
		$overrides = array();
		foreach ( $rows as $row ) {
			$features[] = $row[0];
			if ( count( $row ) > 1 ) {
				$overrides[] = implode( ' | ', $row );
			}
		}
		return array(
			'features'  => implode( "\n", $features ),
			'overrides' => implode( "\n", $overrides ),
		);
	}

	protected function register_controls() {
		$demo = self::demo_comparison();
		$this->start_controls_section( 'heading', array( 'label' => __( 'Heading', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_intro_controls( __( 'Compare hosting plans', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'plans', array( 'label' => __( 'Plan Headers', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'feature_label',
			array(
				'label'   => __( 'Feature Column', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Features', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'plan_items',
			array(
				'label'       => __( 'Plans', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $this->plan_fields(),
				'title_field' => '{{{ name }}}',
				// The three plans of a web hosting company (see demo_comparison()). Elementor saves the
				// plan list of every widget, so the list only fills new widgets.
				'default'     => array(
					array(
						'name'        => __( 'Starter', 'arn-smart-site-utilities-for-elementor' ),
						'price'       => '4',
						'currency'    => '$',
						'period'      => __( '/ month', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __( 'A fast home for a portfolio, blog or small shop.', 'arn-smart-site-utilities-for-elementor' ),
						'button'      => __( 'Choose Starter', 'arn-smart-site-utilities-for-elementor' ),
						'link'        => array( 'url' => '#' ),
					),
					array(
						'name'        => __( 'Business', 'arn-smart-site-utilities-for-elementor' ),
						'price'       => '11',
						'currency'    => '$',
						'period'      => __( '/ month', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __( 'Room for ten sites, daily backups and a staging copy.', 'arn-smart-site-utilities-for-elementor' ),
						'featured'    => 'yes',
						'badge'       => __( 'Most popular', 'arn-smart-site-utilities-for-elementor' ),
						'button'      => __( 'Choose Business', 'arn-smart-site-utilities-for-elementor' ),
						'link'        => array( 'url' => '#' ),
					),
					array(
						'name'        => __( 'Agency', 'arn-smart-site-utilities-for-elementor' ),
						'price'       => '24',
						'currency'    => '$',
						'period'      => __( '/ month', 'arn-smart-site-utilities-for-elementor' ),
						'description' => __( 'Fifty sites, backups twice a day and a priority phone line.', 'arn-smart-site-utilities-for-elementor' ),
						'button'      => __( 'Choose Agency', 'arn-smart-site-utilities-for-elementor' ),
						'link'        => array( 'url' => '#' ),
					),
				),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'features', array( 'label' => __( 'Features', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'all_features',
			array(
				'label'       => __( 'All Features — one per line', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 14,
				'default'     => $demo['features'],
				'description' => __( 'Paste the complete feature list once. Features are included unless a value override marks them unavailable.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'highlighted_features',
			array(
				'label'       => __( 'Highlighted Features — one per line', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 8,
				'description' => __( 'Optional. Paste the exact feature names that should stand out. Names must match the main feature list.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'highlight_scope',
			array(
				'label'     => __( 'Highlight Area', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'row',
				'options'   => array(
					'row'     => __( 'Entire Row', 'arn-smart-site-utilities-for-elementor' ),
					'feature' => __( 'Feature Name Only', 'arn-smart-site-utilities-for-elementor' ),
				),
				'condition' => array( 'highlighted_features!' => '' ),
			)
		);
		$this->add_control(
			'overrides',
			array(
				'label'       => __( 'Value Overrides', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 7,
				'default'     => $demo['overrides'],
				'description' => __( 'One line per feature: Feature | Plan 1 value | Plan 2 value | Plan 3 value… Use + for included and - for unavailable.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'behavior', array( 'label' => __( 'Layout & Mobile', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'mobile_layout',
			array(
				'label'   => __( 'Mobile Design', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'switcher',
				'options' => array(
					'switcher' => __( 'Plan Switcher', 'arn-smart-site-utilities-for-elementor' ),
					'scroll'   => __( 'Horizontal Scroll', 'arn-smart-site-utilities-for-elementor' ),
					'cards'    => __( 'Feature Cards', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_responsive_control(
			'dynamic_header_alignment',
			array(
				'label'     => __( 'Plan Content Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'default'   => 'center',
				'options'   => $this->alignment_options( 'start', 'end' ),
				'selectors' => array(
					'{{WRAPPER}} .arnsmesu-plan-compare__plan' => '--arnsmesu-pc-plan-align:{{VALUE}};align-items:{{VALUE}};text-align:{{VALUE}};',
					'{{WRAPPER}} .arnsmesu-plan-compare__plan .arnsmesu-plan-compare__plan-name' => 'text-align:{{VALUE}};',
					'{{WRAPPER}} .arnsmesu-plan-compare__plan .arnsmesu-plan-compare__plan-overview, {{WRAPPER}} .arnsmesu-plan-compare__plan .arnsmesu-plan-compare__badge-slot, {{WRAPPER}} .arnsmesu-plan-compare__plan .arnsmesu-plan-compare__button-slot, {{WRAPPER}} .arnsmesu-plan-compare__footer-plan' => 'justify-content:{{VALUE}};',
				),
			)
		);
		$this->add_responsive_control(
			'feature_header_text_alignment',
			array(
				'label'                => __( 'Feature Header Text Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'                 => \Elementor\Controls_Manager::CHOOSE,
				'default'              => 'flex-start',
				'options'              => $this->alignment_options( 'flex-start', 'flex-end' ),
				'selectors_dictionary' => array(
					'flex-start' => 'start',
					'center'     => 'center',
					'flex-end'   => 'end',
				),
				'selectors'            => array( '{{WRAPPER}} .arnsmesu-plan-compare__feature-heading' => 'text-align:{{VALUE}};align-items:{{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'feature_header_alignment',
			array(
				'label'     => __( 'Feature Header Alignment', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'default'   => 'flex-end',
				'options'   => array(
					'flex-start' => array(
						'title' => __( 'Top', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-v-align-top',
					),
					'center'     => array(
						'title' => __( 'Middle', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-v-align-middle',
					),
					'flex-end'   => array(
						'title' => __( 'Bottom', 'arn-smart-site-utilities-for-elementor' ),
						'icon'  => 'eicon-v-align-bottom',
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__feature-heading' => 'justify-content:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'show_bottom_buttons',
			array(
				'label'        => __( 'Show Buttons Below Table', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Repeats the plan buttons after the final feature so visitors can choose a plan without scrolling back to the top.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'zebra',
			array(
				'label'        => __( 'Alternating Row Colors', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->end_controls_section();

		$this->add_intro_style_controls();
		$this->register_header_style_controls();
		$this->register_table_style_controls();
		$this->register_button_style_controls();
	}

	/**
	 * Fields of a plan: what the table's plan header and bottom button print.
	 *
	 * @return array
	 */
	private function plan_fields() {
		$plan = new \Elementor\Repeater();
		$plan->add_control(
			'name',
			array(
				'label'   => __( 'Plan name', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'rows'    => 2,
				'default' => __( 'Plan', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$plan->add_control(
			'price',
			array(
				'label'       => __( 'Price', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => '29',
			)
		);
		$plan->add_control(
			'currency',
			array(
				'label'       => __( 'Currency', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => '$',
			)
		);
		$plan->add_control(
			'period',
			array(
				'label'       => __( 'Billing period', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => __( '/ month', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$plan->add_control(
			'description',
			array(
				'label' => __( 'Description', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::TEXTAREA,
			)
		);
		$plan->add_control(
			'badge',
			array(
				'label' => __( 'Badge', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::TEXT,
			)
		);
		$plan->add_control(
			'featured',
			array(
				'label'        => __( 'Featured plan', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
			)
		);
		$plan->add_control(
			'button',
			array(
				'label' => __( 'Button label', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::TEXT,
			)
		);
		$plan->add_control(
			'link',
			array(
				'label' => __( 'Button link', 'arn-smart-site-utilities-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::URL,
			)
		);
		return $plan->get_controls();
	}

	/**
	 * Start, Center and End choices of an alignment control; Start and End follow
	 * the reading direction.
	 *
	 * @param string $start Value of Start.
	 * @param string $end   Value of End.
	 * @return array
	 */
	private function alignment_options( $start, $end ) {
		return array(
			$start   => array(
				'title' => __( 'Start', 'arn-smart-site-utilities-for-elementor' ),
				'icon'  => self::inline_side_icon( 'eicon-text-align-', 'start' ),
			),
			'center' => array(
				'title' => __( 'Center', 'arn-smart-site-utilities-for-elementor' ),
				'icon'  => 'eicon-text-align-center',
			),
			$end     => array(
				'title' => __( 'End', 'arn-smart-site-utilities-for-elementor' ),
				'icon'  => self::inline_side_icon( 'eicon-text-align-', 'end' ),
			),
		);
	}

	/** Style: the header row colors and the plan header texts. */
	private function register_header_style_controls() {
		$this->start_controls_section(
			'matrix_header_style',
			array(
				'label' => __( 'Header Row', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'matrix_feature_header_background',
			array(
				'label'     => __( 'Feature Header Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare--preset-matrix .arnsmesu-plan-compare__feature-heading' => 'background-color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'matrix_header_background',
			array(
				'label'     => __( 'All Plan Headers Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare--preset-matrix .arnsmesu-plan-compare__head .arnsmesu-plan-compare__plan' => 'background-color:{{VALUE}};' ),
			)
		);
		foreach ( range( 1, 5 ) as $plan_number ) {
			$this->add_control(
				'matrix_plan_header_background_' . $plan_number,
				array(
					/* translators: %d: plan position number. */
					'label'     => sprintf( __( 'Plan %d Header Background', 'arn-smart-site-utilities-for-elementor' ), $plan_number ),
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare--preset-matrix .arnsmesu-plan-compare__head .arnsmesu-plan-compare__plan:nth-child(' . ( $plan_number + 1 ) . ')' => 'background-color:{{VALUE}};' ),
				)
			);
		}
		$this->add_control(
			'matrix_header_border_color',
			array(
				'label'     => __( 'Header Divider Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare--preset-matrix .arnsmesu-plan-compare__head > div' => 'border-color:{{VALUE}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'plan_header_style',
			array(
				'label' => __( 'Plan Header', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'plan_header_padding',
			array(
				'label'     => __( 'Header Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 10,
						'max' => 60,
					),
				),
				'default'   => array(
					'size' => 22,
					'unit' => 'px',
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare' => '--arnsmesu-pc-head-pad:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'plan_header_gap',
			array(
				'label'     => __( 'Content Gap', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 36,
					),
				),
				'default'   => array(
					'size' => 10,
					'unit' => 'px',
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare' => '--arnsmesu-pc-head-gap:{{SIZE}}{{UNIT}};' ),
			)
		);
		$typographies = array(
			'plan_name_typography'        => array( __( 'Plan Name Typography', 'arn-smart-site-utilities-for-elementor' ), '{{WRAPPER}} .arnsmesu-plan-compare__plan-name' ),
			'plan_price_typography'       => array( __( 'Price Typography', 'arn-smart-site-utilities-for-elementor' ), '{{WRAPPER}} .arnsmesu-plan-compare__price b' ),
			'plan_price_meta_typography'  => array( __( 'Currency & Period Typography', 'arn-smart-site-utilities-for-elementor' ), '{{WRAPPER}} .arnsmesu-plan-compare__currency, {{WRAPPER}} .arnsmesu-plan-compare__period' ),
			'plan_description_typography' => array( __( 'Description Typography', 'arn-smart-site-utilities-for-elementor' ), '{{WRAPPER}} .arnsmesu-plan-compare__description' ),
		);
		foreach ( $typographies as $name => $typography ) {
			$this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				array(
					'name'     => $name,
					'label'    => $typography[0],
					'selector' => $typography[1],
				)
			);
		}
		$this->add_control(
			'plan_name_color',
			array(
				'label'     => __( 'Plan Name Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__plan-name' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'price_color',
			array(
				'label'     => __( 'Price Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__price' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'price_meta_color',
			array(
				'label'     => __( 'Currency & Period Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__currency, {{WRAPPER}} .arnsmesu-plan-compare__period' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'description_color',
			array(
				'label'     => __( 'Description Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__description' => 'color:{{VALUE}};opacity:1;' ),
			)
		);
		$this->end_controls_section();
	}

	/** Style: the table, the highlighted features, the values and the featured plan. */
	private function register_table_style_controls() {
		$this->start_controls_section(
			'table_style',
			array(
				'label' => __( 'Table & Rows', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$variables = array(
			'table_bg'   => array( __( 'Background', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-pc-bg' ),
			'row_alt'    => array( __( 'Alternate Row', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-pc-alt' ),
			'line_color' => array( __( 'Divider Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-pc-line' ),
			'text_color' => array( __( 'Feature Text', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-pc-text' ),
		);
		foreach ( $variables as $id => $variable ) {
			$this->add_control(
				$id,
				array(
					'label'     => $variable[0],
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare' => $variable[1] . ':{{VALUE}};' ),
				)
			);
		}
		$this->add_responsive_control(
			'row_padding',
			array(
				'label'     => __( 'Row Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 6,
						'max' => 48,
					),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare' => '--arnsmesu-pc-pad:{{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'table_border',
				'selector' => '{{WRAPPER}} .arnsmesu-plan-compare__table',
			)
		);
		$this->add_responsive_control(
			'radius',
			array(
				'label'     => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::DIMENSIONS,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__table' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'highlight_style',
			array(
				'label' => __( 'Highlighted Features', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$highlights = array(
			'highlight_background'    => array( __( 'Background', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-pc-highlight-bg' ),
			'highlight_feature_color' => array( __( 'Feature Text Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-pc-highlight-text' ),
			'highlight_value_color'   => array( __( 'Values & Icons Color', 'arn-smart-site-utilities-for-elementor' ), '--arnsmesu-pc-highlight-value' ),
		);
		foreach ( $highlights as $id => $variable ) {
			$this->add_control(
				$id,
				array(
					'label'     => $variable[0],
					'type'      => \Elementor\Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare' => $variable[1] . ':{{VALUE}};' ),
				)
			);
		}
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'highlight_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-plan-compare__row.is-highlighted .arnsmesu-plan-compare__feature',
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'highlight_border',
				'selector' => '{{WRAPPER}} .arnsmesu-plan-compare__row.is-highlighted',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'state_style',
			array(
				'label' => __( 'Values & Featured Plan', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'included_color',
			array(
				'label'     => __( 'Included Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__yes' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'excluded_color',
			array(
				'label'     => __( 'Unavailable Icon', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__no' => 'color:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'pro_bg',
			array(
				'label'     => __( 'Featured Plan Background', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare' => '--arnsmesu-pc-pro:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'accent',
			array(
				'label'     => __( 'Accent / Badge', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare' => '--arnsmesu-pc-accent:{{VALUE}};' ),
			)
		);
		$this->add_control(
			'badge_background_color',
			array(
				'label'     => __( 'Badge Background Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__badge' => 'background:{{VALUE}};' ),
			)
		);
		// The same rule as in ARN Smart Vendix, so a picked color looks the same in both.
		$this->add_control(
			'badge_text_color',
			array(
				'label'     => __( 'Badge Text Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare__badge' => 'color:{{VALUE}}!important;' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'badge_typography',
				'label'    => __( 'Badge Typography', 'arn-smart-site-utilities-for-elementor' ),
				'selector' => '{{WRAPPER}} .arnsmesu-plan-compare__badge',
			)
		);
		$this->add_control(
			'featured_border_heading',
			array(
				'label'     => __( 'Featured Column Continuity', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'featured_border_sides',
			array(
				'label'        => __( 'Continue Side Borders', 'arn-smart-site-utilities-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SELECT,
				'default'      => 'both',
				'options'      => array(
					'none'  => __( 'None', 'arn-smart-site-utilities-for-elementor' ),
					'left'  => __( 'Left', 'arn-smart-site-utilities-for-elementor' ),
					'right' => __( 'Right', 'arn-smart-site-utilities-for-elementor' ),
					'both'  => __( 'Left & Right', 'arn-smart-site-utilities-for-elementor' ),
				),
				'prefix_class' => 'arnsmesu-featured-border-',
				'description'  => __( 'Continues the featured plan borders from the header through every feature row and the bottom action row.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'featured_border_color',
			array(
				'label'     => __( 'Border Color', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare' => '--arnsmesu-pc-featured-border-color:{{VALUE}};' ),
				'condition' => array( 'featured_border_sides!' => 'none' ),
			)
		);
		$this->add_responsive_control(
			'featured_border_width',
			array(
				'label'      => __( 'Border Width', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 12,
						'step' => 1,
					),
				),
				'default'    => array(
					'size' => 2,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-plan-compare' => '--arnsmesu-pc-featured-border-width:{{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'featured_border_sides!' => 'none' ),
			)
		);
		$this->add_control(
			'featured_border_style',
			array(
				'label'     => __( 'Border Style', 'arn-smart-site-utilities-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'solid',
				'options'   => array(
					'solid'  => __( 'Solid', 'arn-smart-site-utilities-for-elementor' ),
					'dashed' => __( 'Dashed', 'arn-smart-site-utilities-for-elementor' ),
					'dotted' => __( 'Dotted', 'arn-smart-site-utilities-for-elementor' ),
					'double' => __( 'Double', 'arn-smart-site-utilities-for-elementor' ),
				),
				'selectors' => array( '{{WRAPPER}} .arnsmesu-plan-compare' => '--arnsmesu-pc-featured-border-style:{{VALUE}};' ),
				'condition' => array( 'featured_border_sides!' => 'none' ),
			)
		);
		$this->end_controls_section();
	}

	/** Style: the plan buttons, all of them and the featured plan's. */
	private function register_button_style_controls() {
		$this->start_controls_section(
			'button_style',
			array(
				'label' => __( 'Plan Buttons', 'arn-smart-site-utilities-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'button_typography',
				'selector' => '{{WRAPPER}} .arnsmesu-plan-compare__button',
			)
		);
		$this->add_responsive_control(
			'button_padding',
			array(
				'label'      => __( 'Padding', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-plan-compare__button' => 'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'button_radius',
			array(
				'label'      => __( 'Border Radius', 'arn-smart-site-utilities-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .arnsmesu-plan-compare__button' => 'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'button_border',
				'selector' => '{{WRAPPER}} .arnsmesu-plan-compare__button',
			)
		);
		// Colors with the same rules as in ARN Smart Vendix, so a picked color looks the same in both.
		$states = array(
			'normal' => array(
				'label'    => __( 'Normal', 'arn-smart-site-utilities-for-elementor' ),
				'all'      => '{{WRAPPER}} .arnsmesu-plan-compare__button',
				'featured' => '{{WRAPPER}} .arnsmesu-plan-compare__pro .arnsmesu-plan-compare__button',
				'ids'      => array( 'all_button_text_color', 'all_button_bg_color', 'pro_button_text_color', 'pro_button_bg_color' ),
			),
			'hover'  => array(
				'label'    => __( 'Hover', 'arn-smart-site-utilities-for-elementor' ),
				'all'      => '{{WRAPPER}} .arnsmesu-plan-compare__button:hover, {{WRAPPER}} .arnsmesu-plan-compare__button:focus',
				'featured' => '{{WRAPPER}} .arnsmesu-plan-compare__pro .arnsmesu-plan-compare__button:hover, {{WRAPPER}} .arnsmesu-plan-compare__pro .arnsmesu-plan-compare__button:focus',
				'ids'      => array( 'all_button_hover_text_color', 'all_button_hover_bg_color', 'pro_button_hover_text_color', 'pro_button_hover_bg_color' ),
			),
		);
		$this->start_controls_tabs( 'plan_button_color_tabs' );
		foreach ( $states as $state => $colors ) {
			$this->start_controls_tab( 'plan_button_' . $state, array( 'label' => $colors['label'] ) );
			$controls = array(
				$colors['ids'][0] => array( __( 'All Buttons Text', 'arn-smart-site-utilities-for-elementor' ), $colors['all'], 'color:{{VALUE}}!important;' ),
				$colors['ids'][1] => array( __( 'All Buttons Background', 'arn-smart-site-utilities-for-elementor' ), $colors['all'], 'background:{{VALUE}};' ),
				$colors['ids'][2] => array( __( 'Featured Plan Text', 'arn-smart-site-utilities-for-elementor' ), $colors['featured'], 'color:{{VALUE}}!important;' ),
				$colors['ids'][3] => array( __( 'Featured Plan Background', 'arn-smart-site-utilities-for-elementor' ), $colors['featured'], 'background:{{VALUE}};' ),
			);
			foreach ( $controls as $id => $control ) {
				$this->add_control(
					$id,
					array(
						'label'     => $control[0],
						'type'      => \Elementor\Controls_Manager::COLOR,
						'selectors' => array( $control[1] => $control[2] ),
					)
				);
			}
			$this->end_controls_tab();
		}
		$this->end_controls_tabs();
		$this->end_controls_section();
	}

	private function lines( $value ) {
		$value = is_string( $value ) ? $value : '';
		return array_values( array_filter( array_map( 'trim', preg_split( '/\R/u', $value ) ) ) );
	}

	private function key( $value ) {
		return strtolower( trim( wp_strip_all_tags( (string) $value ) ) );
	}

	/**
	 * The value lines: feature key => the values of the plans in their order.
	 *
	 * @param string $value Value Overrides.
	 * @return array<string,string[]>
	 */
	private function value_lines( $value ) {
		$map = array();
		foreach ( $this->lines( $value ) as $line ) {
			$columns = array_map( 'trim', explode( '|', $line ) );
			if ( count( $columns ) > 1 && '' !== $columns[0] ) {
				$map[ $this->key( array_shift( $columns ) ) ] = $columns;
			}
		}
		return $map;
	}

	private function value_markup( $value ) {
		$value = trim( (string) $value );
		// role="img": a plain span takes no aria-label, screen readers would read the glyph.
		if ( '+' === $value || '✓' === $value || '' === $value ) {
			return '<span class="arnsmesu-plan-compare__yes" role="img" aria-label="' . esc_attr__( 'Included', 'arn-smart-site-utilities-for-elementor' ) . '">✓</span>';
		}
		if ( '-' === $value || '—' === $value ) {
			return '<span class="arnsmesu-plan-compare__no" role="img" aria-label="' . esc_attr__( 'Unavailable', 'arn-smart-site-utilities-for-elementor' ) . '">—</span>';
		}
		return '<span class="arnsmesu-plan-compare__text">' . esc_html( $value ) . '</span>';
	}

	/**
	 * The plans with something to show, each with its column ID (plan-1, plan-2…,
	 * by its row in the list).
	 *
	 * @param array $s Settings.
	 * @return array[]
	 */
	private function plans( $s ) {
		$plans = array();
		$items = is_array( $s['plan_items'] ?? null ) ? array_values( $s['plan_items'] ) : array();
		foreach ( $items as $index => $item ) {
			$plan = array(
				'id'          => 'plan-' . ( $index + 1 ),
				'name'        => (string) ( $item['name'] ?? '' ),
				'price'       => (string) ( $item['price'] ?? '' ),
				'currency'    => (string) ( $item['currency'] ?? '' ),
				'period'      => (string) ( $item['period'] ?? '' ),
				'description' => (string) ( $item['description'] ?? '' ),
				'badge'       => (string) ( $item['badge'] ?? '' ),
				'featured'    => 'yes' === ( $item['featured'] ?? '' ),
				'button'      => (string) ( $item['button'] ?? '' ),
				'link'        => is_array( $item['link'] ?? null ) ? $item['link'] : array(),
			);
			if ( '' !== trim( $plan['name'] ) || '' !== trim( $plan['price'] ) || '' !== trim( $plan['description'] ) || '' !== trim( $plan['button'] ) ) {
				$plans[] = $plan;
			}
		}
		return $plans;
	}

	protected function render() {
		$s        = $this->get_settings_for_display();
		$features = $this->lines( $s['all_features'] ?? '' );
		$plans    = $features ? $this->plans( $s ) : array();
		if ( ! $plans ) {
			return;
		}
		$plan_count = count( $plans );
		$mobile     = $this->safe_layout( $s['mobile_layout'] ?? '', array( 'switcher', 'scroll', 'cards' ), 'switcher' );
		$classes    = 'arnsmesu-plan-compare arnsmesu-plan-compare--preset-matrix arnsmesu-plan-compare--mobile-' . $mobile;
		if ( 1 === $plan_count ) {
			$classes .= ' arnsmesu-plan-compare--single';
		}
		if ( $plan_count > 3 ) {
			$classes .= ' arnsmesu-plan-compare--many-plans';
		}
		if ( 'yes' === ( $s['zebra'] ?? '' ) ) {
			$classes .= ' arnsmesu-plan-compare--zebra';
		}
		$this->render_intro( $s );
		echo '<div class="' . esc_attr( $classes ) . '" style="--arnsmesu-pc-plans:' . esc_attr( $plan_count ) . '" data-arnsmesu-plan-compare data-active-plan="' . esc_attr( $plans[0]['id'] ) . '">';
		if ( $plan_count > 1 ) {
			echo '<div class="arnsmesu-plan-compare__switcher" role="tablist" aria-label="' . esc_attr__( 'Choose plan to compare', 'arn-smart-site-utilities-for-elementor' ) . '">';
			foreach ( $plans as $index => $plan ) {
				echo '<button type="button" role="tab" data-plan="' . esc_attr( $plan['id'] ) . '" aria-selected="' . ( 0 === $index ? 'true' : 'false' ) . '">' . esc_html( $plan['name'] ) . '</button>';
			}
			echo '</div>';
		}
		echo '<div class="arnsmesu-plan-compare__table" role="table">';
		echo '<div class="arnsmesu-plan-compare__row arnsmesu-plan-compare__head" role="row">';
		echo '<div class="arnsmesu-plan-compare__feature-heading" role="columnheader"><span>' . esc_html( $s['feature_label'] ?? '' ) . '</span></div>';
		foreach ( $plans as $index => $plan ) {
			$this->plan_header( $plan, 0 === $index );
		}
		echo '</div>';
		$this->render_rows( $s, $plans, $features );
		if ( 'yes' === ( $s['show_bottom_buttons'] ?? 'yes' ) && $this->has_footer_buttons( $plans ) ) {
			echo '<div class="arnsmesu-plan-compare__row arnsmesu-plan-compare__footer" role="row">';
			echo '<div class="arnsmesu-plan-compare__footer-label" role="rowheader">' . esc_html( $s['feature_label'] ?? '' ) . '</div>';
			foreach ( $plans as $index => $plan ) {
				$this->plan_footer_button( $plan, 0 === $index );
			}
			echo '</div>';
		}
		echo '</div></div>';
	}

	/**
	 * One row per feature: its name and the value of each plan. The cells of the
	 * first plan, chosen until the switcher script runs (data-active-plan), carry
	 * is-active-plan from the start, so the phone switcher layout shows its
	 * column without waiting for the script.
	 *
	 * @param array    $s        Settings.
	 * @param array[]  $plans    Plans.
	 * @param string[] $features Feature names.
	 * @return void
	 */
	private function render_rows( $s, array $plans, array $features ) {
		$values      = $this->value_lines( $s['overrides'] ?? '' );
		$highlighted = array_fill_keys( array_map( array( $this, 'key' ), $this->lines( $s['highlighted_features'] ?? '' ) ), true );
		$scope       = $this->safe_layout( $s['highlight_scope'] ?? '', array( 'row', 'feature' ), 'row' );
		foreach ( $features as $feature ) {
			$key   = $this->key( $feature );
			$class = 'arnsmesu-plan-compare__row';
			if ( isset( $highlighted[ $key ] ) ) {
				$class .= ' is-highlighted arnsmesu-plan-compare__row--highlight-' . $scope;
			}
			echo '<div class="' . esc_attr( $class ) . '" role="row">';
			echo '<div class="arnsmesu-plan-compare__feature" role="rowheader">' . esc_html( $feature ) . '</div>';
			foreach ( $plans as $index => $plan ) {
				// A feature without a value of the plan is included in it.
				$value = isset( $values[ $key ][ $index ] ) ? trim( (string) $values[ $key ][ $index ] ) : '+';
				echo '<div class="arnsmesu-plan-compare__value' . ( $plan['featured'] ? ' is-featured' : '' ) . ( 0 === $index ? ' is-active-plan' : '' ) . '" data-plan-cell="' . esc_attr( $plan['id'] ) . '" role="cell">' . $this->cell_plan_name( $plan ) . $this->value_markup( $value ) . '</div>';
			}
			echo '</div>';
		}
	}

	/**
	 * The header cell of a plan.
	 *
	 * @param array $plan   Plan.
	 * @param bool  $active The plan chosen until the switcher script runs (render_rows()).
	 * @return void
	 */
	private function plan_header( $plan, $active ) {
		$classes   = array( 'arnsmesu-plan-compare__plan', 'arnsmesu-plan-compare__' . sanitize_html_class( $plan['id'] ) );
		$classes[] = '' !== $plan['price'] ? 'has-price' : 'has-no-price';
		$classes[] = '' !== $plan['badge'] ? 'has-badge' : 'has-no-badge';
		if ( $plan['featured'] ) {
			$classes[] = 'is-featured';
			$classes[] = 'arnsmesu-plan-compare__pro';
		}
		if ( $active ) {
			$classes[] = 'is-active-plan';
		}
		echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-plan-cell="' . esc_attr( $plan['id'] ) . '" role="columnheader">';
		echo '<span class="arnsmesu-plan-compare__plan-overview">';
		echo '<strong class="arnsmesu-plan-compare__plan-name">' . esc_html( $plan['name'] ) . '</strong>';
		echo '<span class="arnsmesu-plan-compare__price-slot">';
		if ( '' !== $plan['price'] ) {
			echo '<span class="arnsmesu-plan-compare__price" dir="ltr">';
			if ( '' !== $plan['currency'] ) {
				echo '<span class="arnsmesu-plan-compare__currency"><bdi>' . esc_html( $plan['currency'] ) . '</bdi></span>';
			}
			echo '<b><bdi>' . esc_html( $plan['price'] ) . '</bdi></b>';
			if ( '' !== $plan['period'] ) {
				echo '<small class="arnsmesu-plan-compare__period"><bdi>' . esc_html( $plan['period'] ) . '</bdi></small>';
			}
			echo '</span>';
		}
		echo '</span>';
		echo '</span>';
		echo '<span class="arnsmesu-plan-compare__details">';
		echo '<span class="arnsmesu-plan-compare__badge-slot">';
		if ( '' !== $plan['badge'] ) {
			echo '<span class="arnsmesu-plan-compare__badge">' . esc_html( $plan['badge'] ) . '</span>';
		}
		echo '</span>';
		if ( '' !== $plan['description'] ) {
			echo '<small class="arnsmesu-plan-compare__description">' . esc_html( $plan['description'] ) . '</small>';
		}
		echo '</span>';
		echo '<span class="arnsmesu-plan-compare__button-slot">';
		// As in ARN Smart Vendix: a button text of "0" prints no button here.
		if ( $plan['button'] && ! empty( $plan['link']['url'] ) ) {
			echo '<a class="arnsmesu-plan-compare__button"' . $this->url_attrs( $plan['link'] ) . '>' . esc_html( $plan['button'] ) . '</a>';
		}
		echo '</span>';
		echo '</div>';
	}

	/**
	 * The bottom button cell of a plan.
	 *
	 * @param array $plan   Plan.
	 * @param bool  $active The plan chosen until the switcher script runs (render_rows()).
	 * @return void
	 */
	private function plan_footer_button( $plan, $active ) {
		$classes = array( 'arnsmesu-plan-compare__footer-plan', 'arnsmesu-plan-compare__' . sanitize_html_class( $plan['id'] ) );
		if ( $plan['featured'] ) {
			$classes[] = 'is-featured';
			$classes[] = 'arnsmesu-plan-compare__pro';
		}
		if ( $active ) {
			$classes[] = 'is-active-plan';
		}
		echo '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" data-plan-cell="' . esc_attr( $plan['id'] ) . '" role="cell">';
		if ( $this->has_footer_button( $plan ) ) {
			echo $this->cell_plan_name( $plan ) . '<a class="arnsmesu-plan-compare__button"' . $this->url_attrs( $plan['link'] ) . '>' . esc_html( $plan['button'] ) . '</a>';
		}
		echo '</div>';
	}

	private function has_footer_button( $plan ) {
		return '' !== $plan['button'] && ! empty( $plan['link']['url'] );
	}

	/** The bottom button row is printed only when at least one plan has a button. */
	private function has_footer_buttons( $plans ) {
		foreach ( $plans as $plan ) {
			if ( $this->has_footer_button( $plan ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Plan name inside a feature or button cell. Hidden while the plan header row is
	 * above the cells; the mobile card layout shows it on every line.
	 */
	private function cell_plan_name( $plan ) {
		return '<span class="arnsmesu-plan-compare__cell-plan">' . esc_html( $plan['name'] ) . '</span>';
	}
}
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
