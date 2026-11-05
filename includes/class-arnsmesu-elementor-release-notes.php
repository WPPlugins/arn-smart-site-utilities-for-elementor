<?php
/**
 * ARN Release Notes Elementor widget (VDX-F-053, Pro VDX-P-199): versions with their date
 * and tagged changes (New, Improved, Fixed, Removed, Security), as a
 * timeline, cards or a compact list. Older versions are collapsed, the
 * changes can be filtered by tag and each version has its own link (#v3-0-0).
 *
 * The releases are typed in the widget, one change per line, starting with
 * its tag.
 *
 * @package ARN_Smart_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Elementor_Release_Notes extends ARNSMESU_Elementor_Widget_Base {

	/** Tags in display order. */
	const TAGS = array( 'new', 'improved', 'fixed', 'removed', 'security' );

	/** Words a change line may start with (as in readme changelogs), and their tag. */
	const TAG_WORDS = array(
		'new'         => 'new',
		'added'       => 'new',
		'add'         => 'new',
		'improved'    => 'improved',
		'improvement' => 'improved',
		'changed'     => 'improved',
		'fixed'       => 'fixed',
		'fix'         => 'fixed',
		'removed'     => 'removed',
		'deleted'     => 'removed',
		'security'    => 'security',
	);

	public function get_name() {
		return 'arnsmesu-release-notes';
	}

	public function get_title() {
		return __( 'ARN Release Notes', 'arn-smart-site-utilities-for-elementor' );
	}

	public function get_icon() {
		return 'eicon-history';
	}

	public function get_categories() {
		return array( 'arn-smart-site-utilities' );
	}

	public function get_keywords() {
		return array( 'changelog', 'release', 'notes', 'version', 'updates', 'arn' );
	}

	public function get_style_depends() {
		self::register_assets();
		return array( 'arnsmesu-release-notes' );
	}

	public function get_script_depends() {
		self::register_assets();
		return array( 'arnsmesu-release-notes-runtime' );
	}

	private static function register_assets() {
		if ( ! wp_style_is( 'arnsmesu-release-notes', 'registered' ) ) {
			wp_register_style( 'arnsmesu-release-notes', ARNSMESU_URL . 'assets/css/release-notes.css', array( 'arnsmesu-frontend' ), ARNSMESU_VERSION );
		}
		if ( ! wp_script_is( 'arnsmesu-release-notes-runtime', 'registered' ) ) {
			wp_register_script( 'arnsmesu-release-notes-runtime', ARNSMESU_URL . 'assets/js/release-notes.js', array( 'elementor-frontend', 'arnsmesu-frontend' ), ARNSMESU_VERSION, true );
		}
	}

	protected function register_controls() {
		$this->start_controls_section( 'releases_section', array( 'label' => __( 'Releases', 'arn-smart-site-utilities-for-elementor' ) ) );
		$release = new \Elementor\Repeater();
		$release->add_control( 'version', array( 'label' => __( 'Version', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '1.0.0' ) );
		$release->add_control( 'date', array( 'label' => __( 'Date', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::DATE_TIME, 'picker_options' => array( 'enableTime' => false ) ) );
		$release->add_control( 'title', array( 'label' => __( 'Title', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'label_block' => true ) );
		$release->add_control(
			'changes',
			array(
				'label'       => __( 'Changes — One Per Line', 'arn-smart-site-utilities-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'rows'        => 8,
				'description' => __( 'Start each line with new:, improved:, fixed:, removed: or security:. A line without one is listed as a plain item.', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
		$this->add_control(
			'releases',
			array(
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $release->get_controls(),
				'title_field' => '{{{ version }}}',
				// The tag words stay English in every language; only the change texts are translated.
				'default'     => array(
					array(
						'version' => '2.1.0',
						'date'    => '2026-11-20',
						'title'   => __( 'Faster checkout', 'arn-smart-site-utilities-for-elementor' ),
						'changes' => implode(
							"\n",
							array(
								'new: ' . __( 'One-page checkout for returning customers', 'arn-smart-site-utilities-for-elementor' ),
								'improved: ' . __( 'Product pages load twice as fast', 'arn-smart-site-utilities-for-elementor' ),
								'fixed: ' . __( 'Coupon codes with spaces are accepted', 'arn-smart-site-utilities-for-elementor' ),
							)
						),
					),
					array(
						'version' => '2.0.0',
						'date'    => '2026-10-25',
						'changes' => implode(
							"\n",
							array(
								'new: ' . __( 'PDF invoices and packing slips', 'arn-smart-site-utilities-for-elementor' ),
								'improved: ' . __( 'The setup wizard remembers your choices', 'arn-smart-site-utilities-for-elementor' ),
								'removed: ' . __( 'The old icon picker', 'arn-smart-site-utilities-for-elementor' ),
								'security: ' . __( 'Stricter checks on file uploads', 'arn-smart-site-utilities-for-elementor' ),
							)
						),
					),
					array(
						'version' => '1.9.0',
						'date'    => '2026-09-14',
						'changes' => implode(
							"\n",
							array(
								'new: ' . __( 'Wishlist sharing', 'arn-smart-site-utilities-for-elementor' ),
								'fixed: ' . __( 'Menu height on small phones', 'arn-smart-site-utilities-for-elementor' ),
							)
						),
					),
				),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section( 'display_section', array( 'label' => __( 'Display', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'arn-smart-site-utilities-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'timeline',
				'options' => array(
					'timeline' => __( 'Timeline', 'arn-smart-site-utilities-for-elementor' ),
					'cards'    => __( 'Cards', 'arn-smart-site-utilities-for-elementor' ),
					'compact'  => __( 'Compact', 'arn-smart-site-utilities-for-elementor' ),
				),
			)
		);
		$this->add_control( 'open_count', array( 'label' => __( 'Open Releases', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::NUMBER, 'default' => 2, 'min' => 0, 'description' => __( 'The rest are collapsed and open with a click. Compact starts with every release collapsed.', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'tag_filter', array( 'label' => __( 'Tag Filter', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'mark_latest', array( 'label' => __( 'Mark the First as Latest', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'version_links', array( 'label' => __( 'Link to Each Version', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'description' => __( 'Adds #v3-0-0 so a release can be linked, for example from a help centre.', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_item_title_tag_control( 'version_tag', __( 'Version HTML Tag', 'arn-smart-site-utilities-for-elementor' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'labels_section', array( 'label' => __( 'Labels', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'label_new', array( 'label' => __( 'New', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'New', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'label_improved', array( 'label' => __( 'Improved', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Improved', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'label_fixed', array( 'label' => __( 'Fixed', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Fixed', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'label_removed', array( 'label' => __( 'Removed', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Removed', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'label_security', array( 'label' => __( 'Security', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Security', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'label_all', array( 'label' => __( '"All" Filter', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'All', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->add_control( 'label_latest', array( 'label' => __( 'Latest', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => __( 'Latest', 'arn-smart-site-utilities-for-elementor' ) ) );
		$this->end_controls_section();

		$this->register_style_controls();
	}

	private function register_style_controls() {
		$this->start_controls_section( 'version_style', array( 'label' => __( 'Version and Date', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'version_color', array( 'label' => __( 'Version Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-release-notes__version' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'version_typography', 'selector' => '{{WRAPPER}} .arnsmesu-release-notes__version' ) );
		$this->add_control( 'date_color', array( 'label' => __( 'Date Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-release-notes__date, {{WRAPPER}} .arnsmesu-release-notes__count' => 'color:{{VALUE}};' ) ) );
		$this->add_control( 'latest_bg', array( 'label' => __( 'Latest Badge', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-release-notes__latest' => 'background-color:{{VALUE}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'changes_style', array( 'label' => __( 'Changes', 'arn-smart-site-utilities-for-elementor' ), 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'change_color', array( 'label' => __( 'Text Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-release-notes__change' => 'color:{{VALUE}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'change_typography', 'selector' => '{{WRAPPER}} .arnsmesu-release-notes__change' ) );
		$this->add_control( 'divider_color', array( 'label' => __( 'Divider Color', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-release-notes' => '--arnsmesu-release-line:{{VALUE}};' ) ) );
		$this->add_control( 'card_bg', array( 'label' => __( 'Card Background', 'arn-smart-site-utilities-for-elementor' ), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .arnsmesu-release-notes--cards .arnsmesu-release-notes__release' => 'background-color:{{VALUE}};' ), 'condition' => array( 'layout' => 'cards' ) ) );
		$this->end_controls_section();
	}

	/**
	 * The tag of a change line and its text without the tag word.
	 *
	 * @param string $line Change line.
	 * @return array Tag ('' for none) and text.
	 */
	private static function parse_change( $line ) {
		$line = trim( preg_replace( '/^[\s*\-•]+/u', '', (string) $line ) );
		if ( preg_match( '/^([a-z]+)\s*:\s*(.+)$/iu', $line, $match ) ) {
			$word = strtolower( $match[1] );
			if ( isset( self::TAG_WORDS[ $word ] ) ) {
				return array( self::TAG_WORDS[ $word ], trim( $match[2] ) );
			}
		}
		return array( '', $line );
	}

	/**
	 * The link ID of a version: "3.0.0" → "v3-0-0".
	 *
	 * @param string $version Version.
	 * @return string
	 */
	private static function version_id( $version ) {
		return 'v' . trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $version ) ), '-' );
	}

	/**
	 * The releases to show: version, date (Y-m-d), title and changes (tag, text).
	 *
	 * @param array $s Settings.
	 * @return array[]
	 */
	private function releases( $s ) {
		$rows     = is_array( $s['releases'] ?? null ) ? $s['releases'] : array();
		$releases = array();
		foreach ( $rows as $row ) {
			$version = trim( (string) ( $row['version'] ?? '' ) );
			if ( '' === $version ) {
				continue;
			}
			$changes = array();
			$lines   = preg_split( '/\R/u', (string) ( $row['changes'] ?? '' ) );
			foreach ( $lines as $line ) {
				list( $tag, $text ) = self::parse_change( $line );
				if ( '' !== $text ) {
					$changes[] = array( $tag, $text );
				}
			}
			$releases[] = array(
				'version' => $version,
				'date'    => substr( trim( (string) ( $row['date'] ?? '' ) ), 0, 10 ),
				'title'   => trim( (string) ( $row['title'] ?? '' ) ),
				'changes' => $changes,
			);
		}
		return $releases;
	}

	protected function render() {
		$s        = $this->get_settings_for_display();
		$releases = $this->releases( $s );
		if ( ! $releases ) {
			return;
		}
		$layout = in_array( $s['layout'] ?? 'timeline', array( 'timeline', 'cards', 'compact' ), true ) ? $s['layout'] : 'timeline';
		$open   = 'compact' === $layout ? 0 : max( 0, (int) ( $s['open_count'] ?? 2 ) );
		$labels = array();
		foreach ( self::TAGS as $tag ) {
			$label          = trim( (string) ( $s[ 'label_' . $tag ] ?? '' ) );
			$labels[ $tag ] = '' !== $label ? $label : ucfirst( $tag );
		}
		$tag_html = $this->item_title_tag( $s, 'version_tag' );
		echo '<div class="arnsmesu-release-notes arnsmesu-release-notes--' . esc_attr( $layout ) . '" data-arnsmesu-release-notes>';
		if ( 'yes' === ( $s['tag_filter'] ?? '' ) ) {
			$this->render_filter( $s, $releases, $labels );
		}
		foreach ( $releases as $index => $release ) {
			$id        = self::version_id( $release['version'] );
			$body_id   = $this->get_id() . '-' . $id;
			$collapsed = $index >= $open;
			echo '<section class="arnsmesu-release-notes__release' . ( $collapsed ? ' is-collapsed' : '' ) . '" id="' . esc_attr( $id ) . '" data-arnsmesu-release' . ( $collapsed ? ' data-collapsed' : '' ) . '>';
			echo '<div class="arnsmesu-release-notes__meta">';
			echo '<' . esc_attr( $tag_html ) . ' class="arnsmesu-release-notes__heading"><button type="button" class="arnsmesu-release-notes__toggle" aria-expanded="' . ( $collapsed ? 'false' : 'true' ) . '" aria-controls="' . esc_attr( $body_id ) . '">';
			echo '<span class="arnsmesu-release-notes__version"><bdi>' . esc_html( $release['version'] ) . '</bdi></span>';
			if ( '' !== $release['date'] && false !== strtotime( $release['date'] ) ) {
				echo '<time class="arnsmesu-release-notes__date" datetime="' . esc_attr( $release['date'] ) . '">' . esc_html( date_i18n( get_option( 'date_format' ), strtotime( $release['date'] ) ) ) . '</time>';
			}
			/* translators: %s: number of changes in a release. */
			echo '<span class="arnsmesu-release-notes__count">' . esc_html( sprintf( _n( '%s change', '%s changes', count( $release['changes'] ), 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( count( $release['changes'] ) ) ) ) . '</span>';
			echo '</button></' . esc_attr( $tag_html ) . '>';
			if ( 'yes' === ( $s['version_links'] ?? '' ) ) {
				/* translators: %s: version number. */
				echo '<a class="arnsmesu-release-notes__anchor" href="#' . esc_attr( $id ) . '" aria-label="' . esc_attr( sprintf( __( 'Link to version %s', 'arn-smart-site-utilities-for-elementor' ), $release['version'] ) ) . '">#</a>';
			}
			if ( 0 === $index && 'yes' === ( $s['mark_latest'] ?? '' ) ) {
				$latest = trim( (string) ( $s['label_latest'] ?? '' ) );
				echo '<span class="arnsmesu-release-notes__latest">' . esc_html( '' !== $latest ? $latest : __( 'Latest', 'arn-smart-site-utilities-for-elementor' ) ) . '</span>';
			}
			echo '</div>';
			echo '<div class="arnsmesu-release-notes__body" id="' . esc_attr( $body_id ) . '">';
			if ( '' !== $release['title'] ) {
				echo '<p class="arnsmesu-release-notes__title">' . esc_html( $release['title'] ) . '</p>';
			}
			if ( $release['changes'] ) {
				echo '<ul class="arnsmesu-release-notes__list">';
				foreach ( $release['changes'] as $change ) {
					echo '<li class="arnsmesu-release-notes__change"' . ( '' !== $change[0] ? ' data-tag="' . esc_attr( $change[0] ) . '"' : '' ) . '>';
					if ( '' !== $change[0] ) {
						echo '<span class="arnsmesu-release-notes__tag arnsmesu-release-notes__tag--' . esc_attr( $change[0] ) . '">' . esc_html( $labels[ $change[0] ] ) . '</span>';
					}
					echo '<span class="arnsmesu-release-notes__text">' . esc_html( $change[1] ) . '</span></li>';
				}
				echo '</ul>';
			}
			echo '</div></section>';
		}
		echo '</div>';
	}

	/**
	 * Tag filter: "All" and the tags the releases use, in tag order.
	 *
	 * @param array    $s        Settings.
	 * @param array[]  $releases Releases.
	 * @param string[] $labels   Tag labels.
	 * @return void
	 */
	private function render_filter( $s, array $releases, array $labels ) {
		$used = array();
		foreach ( $releases as $release ) {
			foreach ( $release['changes'] as $change ) {
				if ( '' !== $change[0] ) {
					$used[ $change[0] ] = true;
				}
			}
		}
		if ( ! $used ) {
			return;
		}
		$all = trim( (string) ( $s['label_all'] ?? '' ) );
		echo '<div class="arnsmesu-release-notes__filters" role="group" aria-label="' . esc_attr__( 'Show changes', 'arn-smart-site-utilities-for-elementor' ) . '">';
		echo '<button type="button" class="is-active" data-arnsmesu-tag="" aria-pressed="true">' . esc_html( '' !== $all ? $all : __( 'All', 'arn-smart-site-utilities-for-elementor' ) ) . '</button>';
		foreach ( self::TAGS as $tag ) {
			if ( isset( $used[ $tag ] ) ) {
				echo '<button type="button" data-arnsmesu-tag="' . esc_attr( $tag ) . '" aria-pressed="false">' . esc_html( $labels[ $tag ] ) . '</button>';
			}
		}
		echo '</div>';
	}
}
