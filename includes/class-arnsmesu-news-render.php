<?php
/**
 * Markup of the news widgets: one news item in its item style, the section
 * header and the News Blocks layouts (zones of items).
 *
 * A layout decides where items sit (zones); an item style decides how one item
 * looks. Every layout lists the item styles that fit it. A copy of the ARN Smart
 * Vendix news renderer with three of its News Blocks layouts; Vendix also has
 * links, filter tabs and a count switch in the header and a view count.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_News_Render {

	/** Item styles: how one news item looks. */
	public static function item_styles() {
		return array(
			'overlay' => __( 'Overlay — title on the image', 'arn-smart-site-utilities-for-elementor' ),
			'card'    => __( 'Card — image, then title', 'arn-smart-site-utilities-for-elementor' ),
			'date'    => __( 'Card with date badge', 'arn-smart-site-utilities-for-elementor' ),
			'side'    => __( 'Small image beside the title', 'arn-smart-site-utilities-for-elementor' ),
			'text'    => __( 'Title and details only', 'arn-smart-site-utilities-for-elementor' ),
			'bullet'  => __( 'Bulleted title', 'arn-smart-site-utilities-for-elementor' ),
			'number'  => __( 'Numbered title', 'arn-smart-site-utilities-for-elementor' ),
		);
	}

	/**
	 * News Blocks layouts: the item styles their list zone accepts and the widget
	 * setting that holds the chosen style.
	 */
	public static function block_layouts() {
		return array(
			'lead-list' => array(
				'label'   => __( 'Lead beside a list', 'arn-smart-site-utilities-for-elementor' ),
				'control' => 'list_style',
				'list'    => array( 'side', 'text', 'bullet', 'number' ),
				'lead'    => true,
			),
			'lead-top'  => array(
				'label'   => __( 'Lead on top, grid below', 'arn-smart-site-utilities-for-elementor' ),
				'control' => 'list_style_top',
				'list'    => array( 'side', 'card', 'text' ),
				'lead'    => true,
			),
			'grid'      => array(
				'label'   => __( 'Grid of equal items', 'arn-smart-site-utilities-for-elementor' ),
				'control' => 'list_style_grid',
				'list'    => array( 'card', 'date', 'overlay', 'side', 'text' ),
				'lead'    => false,
			),
		);
	}

	/**
	 * Zones of a layout for $n items, in the order items fill them.
	 * Each zone: name, number of items, item style, lead flag.
	 */
	public static function zones( $layout, $n, $lead_style, $list_style ) {
		$n = max( 0, (int) $n );
		if ( 'grid' === $layout ) {
			return array(
				array( 'list', $n, $list_style, false ),
			);
		}
		return array(
			array( 'lead', min( 1, $n ), $lead_style, true ),
			array( 'list', max( 0, $n - 1 ), $list_style, false ),
		);
	}

	/** List style of a layout, falling back to the first style it accepts. */
	public static function list_style( $layout, $style ) {
		$layouts = self::block_layouts();
		$allowed = isset( $layouts[ $layout ] ) ? $layouts[ $layout ]['list'] : array();
		if ( ! $allowed ) {
			return 'side';
		}
		return in_array( $style, $allowed, true ) ? $style : $allowed[0];
	}

	/**
	 * The inner markup of a News Blocks widget: its zones.
	 *
	 * @param string $layout     Layout key.
	 * @param array  $items      Items in order.
	 * @param string $lead_style Item style of the leads.
	 * @param string $list_style Item style of the list zone.
	 * @param array  $o          Display options.
	 * @return string
	 */
	public static function blocks_body( $layout, array $items, $lead_style, $list_style, array $o ) {
		$html  = '';
		$index = 0;
		foreach ( self::zones( $layout, count( $items ), $lead_style, $list_style ) as $zone ) {
			list( $name, $count, $style, $lead ) = $zone;
			if ( $count < 1 ) {
				continue;
			}
			$html .= '<div class="arnsmesu-news-blocks__zone arnsmesu-news-blocks__zone--' . esc_attr( $name ) . '">';
			for ( $i = 0; $i < $count; $i++ ) {
				$html .= self::item(
					$items[ $index ],
					$style,
					$o,
					array(
						'lead'  => $lead,
						'index' => $index,
						'eager' => 0 === $index,
					)
				);
				$index++;
			}
			$html .= '</div>';
		}
		return $html;
	}

	/* One item ---------------------------------------------------------------- */

	/**
	 * @param array  $item  Item from ARNSMESU_News_Query::item().
	 * @param string $style Item style.
	 * @param array  $o     Display options (see ARNSMESU_Elementor_News_Base::item_options()).
	 * @param array  $ctx   lead (bool), index (int, position in the widget), eager (bool image loading).
	 */
	public static function item( array $item, $style, array $o, array $ctx = array() ) {
		$style = array_key_exists( $style, self::item_styles() ) ? $style : 'card';
		$lead  = ! empty( $ctx['lead'] );
		$index = isset( $ctx['index'] ) ? (int) $ctx['index'] : 0;

		$classes = array( 'arnsmesu-news-item', 'arnsmesu-news-item--' . $style );
		if ( $lead ) {
			$classes[] = 'arnsmesu-news-item--lead';
		}
		if ( '' !== $item['format'] ) {
			$classes[] = 'arnsmesu-news-item--format-' . sanitize_html_class( $item['format'] );
		}

		$words = $lead ? (int) ( $o['lead_excerpt'] ?? 0 ) : (int) ( $o['excerpt'] ?? 0 );
		$html  = '<article class="' . esc_attr( implode( ' ', $classes ) ) . '">';

		if ( 'number' === $style ) {
			$html .= '<span class="arnsmesu-news-item__number" aria-hidden="true">' . esc_html( number_format_i18n( $index + 1 ) ) . '</span>';
		}
		if ( in_array( $style, array( 'overlay', 'card', 'date', 'side' ), true ) ) {
			$html .= self::media( $item, $o, $lead, ! empty( $ctx['eager'] ) );
		}

		$html .= '<div class="arnsmesu-news-item__body">';
		if ( 'overlay' === $style || 'card' === $style ) {
			$html .= self::badge( $item, $o );
		}
		if ( 'date' === $style ) {
			$html .= '<div class="arnsmesu-news-item__dated">' . self::date_badge( $item ) . self::title( $item, $o, $lead ) . '</div>';
		} else {
			$html .= self::title( $item, $o, $lead );
		}
		if ( 'bullet' !== $style ) {
			$html .= self::meta( $item, $o, in_array( $style, array( 'side', 'text', 'number' ), true ) );
		}
		if ( $words > 0 && '' !== $item['excerpt'] && ! in_array( $style, array( 'bullet', 'number' ), true ) ) {
			$html .= '<p class="arnsmesu-news-item__excerpt">' . esc_html( wp_trim_words( $item['excerpt'], $words, '…' ) ) . '</p>';
		}
		$html .= '</div></article>';
		return $html;
	}

	private static function media( array $item, array $o, $lead, $eager ) {
		$size  = $lead ? ( $o['lead_image_size'] ?? 'large' ) : ( $o['image_size'] ?? 'medium_large' );
		$image = '';
		if ( $item['image'] ) {
			ARNSMESU_News_Query::prime_images();
			$image = wp_get_attachment_image(
				$item['image'],
				$size,
				false,
				array(
					'class'    => 'arnsmesu-news-item__image',
					'alt'      => '',
					'loading'  => $eager ? 'eager' : 'lazy',
					'decoding' => 'async',
				)
			);
		} elseif ( ! empty( $item['image_src'] ) ) {
			// Sample items of the editor carry a bundled picture instead of an attachment.
			list( $src, $width, $height ) = $item['image_src'];
			$image = '<img class="arnsmesu-news-item__image" src="' . esc_url( $src ) . '" alt="" width="' . esc_attr( (int) $width ) . '" height="' . esc_attr( (int) $height ) . '" loading="' . ( $eager ? 'eager' : 'lazy' ) . '" decoding="async">';
		}
		if ( '' === $image ) {
			$image = '<span class="arnsmesu-news-item__placeholder"></span>';
		}
		$format = '';
		if ( in_array( $item['format'], array( 'video', 'gallery', 'audio' ), true ) ) {
			$format = '<span class="arnsmesu-news-item__format" aria-hidden="true">' . self::icon( $item['format'] ) . '</span>';
		}
		// The title link carries the name; the image link is skipped by keyboard and screen readers.
		return '<a class="arnsmesu-news-item__media" href="' . esc_url( $item['url'] ) . '" tabindex="-1" aria-hidden="true">' . $image . $format . '</a>';
	}

	private static function badge( array $item, array $o ) {
		if ( empty( $o['meta']['category'] ) || empty( $item['category'] ) ) {
			return '';
		}
		$name = esc_html( $item['category']['name'] );
		if ( '' === $item['category']['url'] ) {
			return '<span class="arnsmesu-news-item__badge">' . $name . '</span>';
		}
		return '<a class="arnsmesu-news-item__badge" href="' . esc_url( $item['category']['url'] ) . '">' . $name . '</a>';
	}

	private static function title( array $item, array $o, $lead ) {
		$tag   = $lead ? ( $o['lead_tag'] ?? 'h3' ) : ( $o['tag'] ?? 'h3' );
		$tag   = in_array( $tag, array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), true ) ? $tag : 'h3';
		$title = $item['title'];
		$limit = (int) ( $o['title_chars'] ?? 0 );
		if ( $limit > 0 && ! $lead && mb_strlen( $title ) > $limit ) {
			$title = rtrim( mb_substr( $title, 0, $limit ) ) . '…';
		}
		return '<' . $tag . ' class="arnsmesu-news-item__title"><a href="' . esc_url( $item['url'] ) . '">' . esc_html( $title ) . '</a></' . $tag . '>';
	}

	private static function date_badge( array $item ) {
		$time  = (int) $item['date'];
		$day   ='<span class="arnsmesu-news-item__day">' . esc_html( wp_date( 'd', $time ) ) . '</span>';
		$month = '<span class="arnsmesu-news-item__month">' . esc_html( wp_date( 'M', $time ) ) . '<br>' . esc_html( wp_date( 'Y', $time ) ) . '</span>';
		return '<span class="arnsmesu-news-item__datebox" aria-hidden="true">' . $day . $month . '</span>';
	}

	/**
	 * The detail line: category (only in styles without a badge), date, author, comments.
	 */
	private static function meta( array $item, array $o, $with_category ) {
		$m     = isset( $o['meta'] ) ? (array) $o['meta'] : array();
		$parts = array();
		if ( $with_category && ! empty( $m['category'] ) && ! empty( $item['category'] ) ) {
			$parts[] = '<span class="arnsmesu-news-item__cat">' . esc_html( $item['category']['name'] ) . '</span>';
		}
		if ( ! empty( $m['date'] ) ) {
			$parts[] = '<time datetime="' . esc_attr( gmdate( 'c', (int) $item['date'] ) ) . '">' . self::icon( 'clock' ) . esc_html( self::date_text( (int) $item['date'], $o['date_format'] ?? 'relative' ) ) . '</time>';
		}
		if ( ! empty( $m['author'] ) && '' !== $item['author']['name'] ) {
			$parts[] = '<span>' . self::icon( 'user' ) . esc_html( $item['author']['name'] ) . '</span>';
		}
		if ( ! empty( $m['comments'] ) ) {
			/* translators: %s: number of comments */
			$label   = sprintf( _n( '%s comment', '%s comments', $item['comments'], 'arn-smart-site-utilities-for-elementor' ), number_format_i18n( $item['comments'] ) );
			$parts[] = '<span title="' . esc_attr( $label ) . '">' . self::icon( 'comment' ) . esc_html( number_format_i18n( $item['comments'] ) ) . '</span>';
		}
		if ( ! $parts ) {
			return '';
		}
		return '<div class="arnsmesu-news-item__meta">' . implode( '', $parts ) . '</div>';
	}

	/** "3 hours ago" for the last week, the site date format after that. */
	public static function date_text( $time, $format ) {
		if ( 'relative' === $format && time() - $time < WEEK_IN_SECONDS && time() >= $time ) {
			/* translators: %s: time difference, e.g. "3 hours" */
			return sprintf( __( '%s ago', 'arn-smart-site-utilities-for-elementor' ), human_time_diff( $time, time() ) );
		}
		return wp_date( get_option( 'date_format' ), $time );
	}

	public static function icon( $name ) {
		$paths = array(
			'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
			'comment' => '<path d="M4 5h16v11H9l-5 4z"/>',
			'video'   => '<path d="M8 5v14l11-7z"/>',
			'gallery' => '<rect x="3" y="6" width="18" height="13" rx="2"/><circle cx="12" cy="12.5" r="3.5"/><path d="M8 6l1.5-2h5L16 6"/>',
			'audio'   => '<path d="M9 18V6l11-2v12"/><circle cx="6" cy="18" r="3"/><circle cx="17" cy="16" r="3"/>',
			'prev'    => '<path d="M15 5l-7 7 7 7"/>',
			'next'    => '<path d="M9 5l7 7-7 7"/>',
			'more'    => '<path d="M9 5l7 7-7 7"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="arnsmesu-news-icon" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/* Section header --------------------------------------------------------- */

	/**
	 * The title bar of a news section.
	 *
	 * @param array $h style (line|band|underline|plain), title, subtitle, tag, url, more_text, more_url.
	 * @return string HTML, every value escaped.
	 */
	public static function header( array $h ) {
		$style = isset( $h['style'] ) && in_array( $h['style'], array( 'line', 'band', 'underline', 'plain' ), true ) ? $h['style'] : 'line';
		$tag   = isset( $h['tag'] ) && in_array( $h['tag'], array( 'h2', 'h3', 'h4', 'div' ), true ) ? $h['tag'] : 'h2';
		$title = isset( $h['title'] ) ? (string) $h['title'] : '';
		if ( '' === $title ) {
			return '';
		}

		$text  = ! empty( $h['url'] ) ? '<a href="' . esc_url( $h['url'] ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
		$html  = '<div class="arnsmesu-news-head arnsmesu-news-head--' . esc_attr( $style ) . '"><div class="arnsmesu-news-head__titles">';
		$html .= '<' . $tag . ' class="arnsmesu-news-head__title">' . $text . '</' . $tag . '>';
		if ( ! empty( $h['subtitle'] ) ) {
			$html .= '<p class="arnsmesu-news-head__subtitle">' . esc_html( $h['subtitle'] ) . '</p>';
		}
		$html .= '</div><div class="arnsmesu-news-head__tools">';
		if ( ! empty( $h['more_url'] ) ) {
			$html .= '<a class="arnsmesu-news-head__more" href="' . esc_url( $h['more_url'] ) . '">' . esc_html( $h['more_text'] ) . self::icon( 'more' ) . '</a>';
		}
		$html .= '</div></div>';
		return $html;
	}

	/** Display options of a widget, cleaned before use. */
	public static function clean_options( array $o ) {
		$sizes   = get_intermediate_image_sizes();
		$sizes[] = 'full';
		$size    = static function ( $value, $default ) use ( $sizes ) {
			return in_array( $value, $sizes, true ) ? $value : $default;
		};
		$tag     = static function ( $value ) {
			return in_array( $value, array( 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div' ), true ) ? $value : 'h3';
		};
		$meta    = array();
		foreach ( array( 'category', 'date', 'author', 'comments' ) as $key ) {
			$meta[ $key ] = ! empty( $o['meta'][ $key ] );
		}
		return array(
			'tag'             => $tag( $o['tag'] ?? 'h3' ),
			'lead_tag'        => $tag( $o['lead_tag'] ?? 'h3' ),
			'meta'            => $meta,
			'date_format'     => 'site' === ( $o['date_format'] ?? '' ) ? 'site' : 'relative',
			'excerpt'         => min( 80, absint( $o['excerpt'] ?? 0 ) ),
			'lead_excerpt'    => min( 120, absint( $o['lead_excerpt'] ?? 0 ) ),
			'title_chars'     => min( 300, absint( $o['title_chars'] ?? 0 ) ),
			'image_size'      => $size( $o['image_size'] ?? 'medium_large', 'medium_large' ),
			'lead_image_size' => $size( $o['lead_image_size'] ?? 'large', 'large' ),
		);
	}
}
