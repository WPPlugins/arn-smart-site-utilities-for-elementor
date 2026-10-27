<?php
/**
 * Trail of the ARN Breadcrumbs widget: Home, the automatic page hierarchy (the
 * categories of a post, the parent pages of a page; WooCommerce's own trail on a
 * store page) and the current page. The same trail as the ARN Smart Vendix widget
 * without its custom steps.
 *
 * With the Vendix theme the theme prints its own trail above the content; a page
 * with an ARN Breadcrumbs widget shows the widget's trail only, and the SEO
 * engine's BreadcrumbList follows that trail, so the schema matches what visitors
 * see. The schema is built in wp_head, before Elementor loads its widgets, so the
 * trail lives outside the widget class.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Breadcrumb_Trail {

	const WIDGET = 'arnsmesu-breadcrumbs';

	/** Hooks of the trail: the theme's own trail and the schema follow the widget. */
	public static function init() {
		if ( 'vendix' === get_template() ) {
			add_action( 'template_redirect', array( __CLASS__, 'hide_theme_trail' ) );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- `arnsmesu_` is this plugin's established public hook prefix.
			add_filter( 'arnsmesu_schema_graph', array( __CLASS__, 'schema_graph' ), 10, 2 );
		}
	}

	/**
	 * Trail items for the current request.
	 *
	 * @param array $settings Breadcrumbs widget settings (defaults merged, or saved data).
	 * @return array<int,array{label:string,url:string,current:bool}>
	 */
	public static function items( array $settings ) {
		$home_label   = isset( $settings['home_text'] ) ? (string) $settings['home_text'] : __( 'Home', 'arn-smart-site-utilities-for-elementor' );
		$show_current = isset( $settings['show_current'] ) ? 'yes' === $settings['show_current'] : true;

		$items = array( self::item( $home_label, home_url( '/' ) ) );

		// Store pages (a product, the shop, product categories, a product search): WooCommerce's own trail.
		if ( function_exists( 'is_woocommerce' ) && is_woocommerce() && class_exists( 'WC_Breadcrumb' ) ) {
			return array_merge( $items, self::store_steps( $show_current ) );
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			foreach ( self::hierarchy( $post ) as $step ) {
				$items[] = $step;
			}
			if ( $show_current ) {
				$items[] = self::item( get_the_title( $post ), '', true );
			}
		} elseif ( is_archive() ) {
			$items[] = self::item( wp_strip_all_tags( get_the_archive_title() ), '', true );
		} elseif ( is_search() ) {
			/* translators: %s: current search query. */
			$items[] = self::item( sprintf( __( 'Search: %s', 'arn-smart-site-utilities-for-elementor' ), get_search_query() ), '', true );
		} else {
			$items[] = self::item( wp_get_document_title(), '', true );
		}

		return $items;
	}

	/**
	 * The Vendix theme leaves its own trail out on a page with an ARN Breadcrumbs
	 * widget (theme option vendix_breadcrumbs). Hooked to template_redirect while
	 * the Vendix theme is active.
	 */
	public static function hide_theme_trail() {
		if ( is_singular() && self::page_has_widget( get_queried_object_id() ) ) {
			add_filter( 'theme_mod_vendix_breadcrumbs', '__return_false' );
		}
	}

	/**
	 * Whether the post's own Elementor content has an ARN Breadcrumbs widget.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function page_has_widget( $post_id ) {
		return null !== self::page_widget_settings( (int) $post_id );
	}

	/**
	 * With the Vendix theme, the BreadcrumbList of a page with an ARN Breadcrumbs
	 * widget follows the widget's trail: it is the only trail on the page
	 * (hide_theme_trail()). Hooked to `arnsmesu_schema_graph`.
	 *
	 * @param mixed $data    JSON-LD document with an `@graph` list.
	 * @param int   $post_id Post the graph describes.
	 * @return mixed
	 */
	public static function schema_graph( $data, $post_id ) {
		$post_id = (int) $post_id;
		if ( ! is_array( $data ) || empty( $data['@graph'] ) || ! is_array( $data['@graph'] ) || ! $post_id || ! is_singular() ) {
			return $data;
		}

		$settings = self::page_widget_settings( $post_id );
		if ( null === $settings ) {
			return $data;
		}

		foreach ( $data['@graph'] as $index => $node ) {
			if ( is_array( $node ) && isset( $node['@type'] ) && 'BreadcrumbList' === $node['@type'] ) {
				$data['@graph'][ $index ]['itemListElement'] = self::list_items( $settings, $post_id );
			}
		}

		return $data;
	}

	/**
	 * ListItem entries of the trail. The schema always ends with the current page.
	 *
	 * @param array $settings Breadcrumbs widget settings.
	 * @param int   $post_id  Current post.
	 * @return array<int,array>
	 */
	private static function list_items( array $settings, $post_id ) {
		$settings['show_current'] = 'yes';
		$list                     = array();

		foreach ( self::items( $settings ) as $index => $item ) {
			$url = $item['current'] ? get_permalink( $post_id ) : esc_url_raw( $item['url'] );
			if ( ! $url ) {
				continue;
			}

			// Plain text: titles come with entities such as &#8217;.
			$name = trim( html_entity_decode( wp_strip_all_tags( $item['label'] ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' === $name && 0 === $index ) {
				$name = get_bloginfo( 'name' );
			}
			if ( '' === $name ) {
				continue;
			}

			$list[] = array(
				'@type'    => 'ListItem',
				'position' => count( $list ) + 1,
				'name'     => $name,
				'item'     => $url,
			);
		}

		return $list;
	}

	/**
	 * Saved settings of the first ARN Breadcrumbs widget in the post's own
	 * Elementor content, or null when it has none.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	private static function page_widget_settings( $post_id ) {
		if ( 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return null;
		}

		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $data ) ) {
			// Most pages have no breadcrumbs widget: they are skipped before decoding.
			if ( false === strpos( $data, self::WIDGET ) ) {
				return null;
			}
			$data = json_decode( $data, true );
		}

		return is_array( $data ) ? self::find_widget( $data ) : null;
	}

	/**
	 * Settings of the first breadcrumbs widget in a list of Elementor elements.
	 *
	 * @param array $elements Elementor elements.
	 * @return array|null
	 */
	private static function find_widget( array $elements ) {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( isset( $element['elType'], $element['widgetType'] ) && 'widget' === $element['elType'] && self::WIDGET === $element['widgetType'] ) {
				return isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$found = self::find_widget( $element['elements'] );
				if ( null !== $found ) {
					return $found;
				}
			}
		}

		return null;
	}

	/**
	 * Categories of a post, or the parent pages of a hierarchical post.
	 *
	 * @param WP_Post|null $post Current post.
	 * @return array<int,array>
	 */
	private static function hierarchy( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return array();
		}

		$steps = array();
		if ( is_singular( 'post' ) ) {
			foreach ( array_reverse( get_the_category( $post->ID ) ) as $category ) {
				$steps[] = self::item( $category->name, get_category_link( $category ) );
			}
		} elseif ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor_id ) {
				$steps[] = self::item( get_the_title( $ancestor_id ), get_permalink( $ancestor_id ) );
			}
		}

		return $steps;
	}

	/**
	 * The steps of a store page after Home, from WooCommerce's breadcrumb
	 * (WC_Breadcrumb and its woocommerce_get_breadcrumb filter), as the Vendix
	 * theme prints them: the shop, the product categories, the product.
	 *
	 * @param bool $show_current Whether the page being viewed is the last step.
	 * @return array[]
	 */
	private static function store_steps( $show_current ) {
		$crumbs = ( new WC_Breadcrumb() )->generate();
		$last   = count( $crumbs ) - 1;
		$steps  = array();
		foreach ( array_values( $crumbs ) as $index => $crumb ) {
			$label = wp_strip_all_tags( (string) $crumb[0] );
			if ( $index < $last ) {
				$steps[] = self::item( $label, isset( $crumb[1] ) ? (string) $crumb[1] : '' );
			} elseif ( $show_current ) {
				$steps[] = self::item( $label, '', true );
			}
		}
		return $steps;
	}

	/**
	 * One trail item.
	 *
	 * @param string $label   Visible label.
	 * @param string $url     Link, empty for plain text.
	 * @param bool   $current Whether the item is the page being viewed.
	 * @return array
	 */
	private static function item( $label, $url, $current = false ) {
		return array(
			'label'   => (string) $label,
			'url'     => (string) $url,
			'current' => $current,
		);
	}
}
