<?php
/**
 * Query of the news widgets: builds the WP_Query from the widget settings and
 * turns posts into plain item arrays the renderer uses. Sample items are only
 * produced inside the Elementor editor.
 *
 * A copy of the ARN Smart Vendix news query with the latest posts only: Vendix
 * also lists featured, hand-picked and pinned posts, filters by tag, author and
 * date, sorts by views or comments and skips the posts shown above on the page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_News_Query {

	/** Featured image IDs of fetched items, loaded together by prime_images(). */
	private static $images = array();

	/** Only the query keys of a settings array, cleaned; the categories in the visitor's language. */
	public static function clean( array $s ) {
		$categories = isset( $s['query_categories'] ) ? (array) $s['query_categories'] : array();
		$categories = array_values( array_filter( array_map( 'absint', $categories ) ) );
		$offset     = isset( $s['query_offset'] ) ? $s['query_offset'] : 0;
		// A translated page keeps its original's settings (VDX-D-03).
		if ( class_exists( 'ARNSMESU_Multilingual_Ids' ) ) {
			$categories = ARNSMESU_Multilingual_Ids::ids( $categories, 'category' );
		}
		return array(
			'query_categories' => $categories,
			'query_offset'     => min( 50, absint( $offset ) ),
			'query_image_only' => isset( $s['query_image_only'] ) && 'yes' === $s['query_image_only'] ? 'yes' : '',
		);
	}

	/**
	 * WP_Query arguments: the latest published posts, newest first. The post being
	 * read is left out, as the news widgets of Vendix do by default.
	 *
	 * @param array $s     Widget settings (query keys).
	 * @param int   $count Number of posts.
	 */
	public static function args( array $s, $count ) {
		$q    = self::clean( $s );
		$args = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, min( 50, (int) $count ) ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'has_password'        => false,
			'orderby'             => 'date',
			'order'               => 'DESC',
		);
		if ( $q['query_categories'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The category filter is the purpose of the widget.
			$args['tax_query'] = array(
				array(
					'taxonomy'         => 'category',
					'field'            => 'term_id',
					'terms'            => $q['query_categories'],
					'include_children' => true,
				),
			);
		}
		if ( $q['query_offset'] ) {
			$args['offset'] = $q['query_offset'];
		}
		if ( is_singular() ) {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Only the post being read.
			$args['post__not_in'] = array( (int) get_queried_object_id() );
		}
		if ( 'yes' === $q['query_image_only'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- "Only posts with an image" is an editor option.
			$args['meta_query'] = array(
				array(
					'key'     => '_thumbnail_id',
					'compare' => 'EXISTS',
				),
			);
		}
		return $args;
	}

	/**
	 * Items for a widget.
	 *
	 * @param array $s     Widget settings (query keys).
	 * @param int   $count Number of posts.
	 * @return array[]
	 */
	public static function fetch( array $s, $count ) {
		$query = new WP_Query( self::args( $s, $count ) );
		$posts = $query->posts;
		self::prime_caches( $posts );
		$items = array();
		foreach ( $posts as $post ) {
			$items[] = self::item( $post );
		}
		return $items;
	}

	/**
	 * Loads what item() and the renderer read for every post in batch queries
	 * instead of one query per post. WP_Query already loads the meta (thumbnail
	 * ID) and the terms of the posts; the authors are loaded here. The featured
	 * images are only noted: not every item style shows an image, so they are
	 * loaded together when the first one is printed (prime_images()).
	 *
	 * @param WP_Post[] $posts The posts that become items.
	 */
	private static function prime_caches( array $posts ) {
		$authors = array();
		foreach ( $posts as $post ) {
			$authors[] = (int) $post->post_author;
			$image     = (int) get_post_thumbnail_id( $post );
			if ( $image ) {
				self::$images[ $image ] = true;
			}
		}
		$authors = array_values( array_unique( array_filter( $authors ) ) );
		if ( $authors ) {
			cache_users( $authors );
		}
	}

	/**
	 * Loads the featured images of the items fetched so far that are not
	 * loaded yet, in one batch. Called right before an item image is printed.
	 */
	public static function prime_images() {
		if ( ! self::$images ) {
			return;
		}
		$ids          = array_keys( self::$images );
		self::$images = array();
		_prime_post_caches( $ids, false, true );
	}

	/** Plain data of one post for the renderer. */
	public static function item( WP_Post $post ) {
		$category = null;
		$terms    = get_the_terms( $post, 'category' );
		if ( is_array( $terms ) && $terms ) {
			$link     = get_term_link( $terms[0] );
			$category = array(
				'name' => $terms[0]->name,
				'url'  => is_wp_error( $link ) ? '' : $link,
			);
		}
		$excerpt = has_excerpt( $post ) ? $post->post_excerpt : strip_shortcodes( $post->post_content );
		return array(
			'id'       => (int) $post->ID,
			'title'    => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ),
			'url'      => get_permalink( $post ),
			'image'    => (int) get_post_thumbnail_id( $post ),
			'category' => $category,
			'date'     => (int) get_post_time( 'U', true, $post ),
			'author'   => array(
				'name' => get_the_author_meta( 'display_name', (int) $post->post_author ),
				'url'  => get_author_posts_url( (int) $post->post_author ),
			),
			'comments' => (int) $post->comment_count,
			'excerpt'  => trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $excerpt ) ) ),
			'format'   => (string) get_post_format( $post ),
		);
	}

	/**
	 * Stories of the sample newsroom, newest first: the local paper of the
	 * fictional harbour town Port Ellery, the same stories ARN Smart Vendix shows.
	 * Each: title, category, writer, summary, bundled picture under
	 * assets/img/demo/, minutes since it was published and comments.
	 *
	 * @return array[]
	 */
	private static function sample_stories() {
		return array(
			array(
				'title'    => __( 'Harbour wall repairs finish a month early', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'City', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Elin Marsh', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'The new stone facing on the east pier should keep winter storms out of the old harbour for the next fifty years.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news/sea-wall.svg',
				'minutes'  => 40,
				'comments' => 14,
			),
			array(
				'title'    => __( 'Fish auction returns to the quay at dawn', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'Business', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Nadia Ferrow', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'Trawlers land their catch from five o’clock, and local restaurants can now place their bids online.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news/trawler.svg',
				'minutes'  => 125,
				'comments' => 6,
			),
			array(
				'title'    => __( 'Ellery United sign their youth team goalkeeper', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'Sport', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Tobias Krane', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'Nineteen-year-old Rafe Talbrook gets a two-year deal after a season of clean sheets for the under-21s.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news-slider/stadium.svg',
				'minutes'  => 190,
				'comments' => 37,
			),
			array(
				'title'    => __( 'Open-air cinema returns to Lighthouse Park', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'Culture', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Priya Lanford', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'Six free Friday screenings start in July. Bring a blanket and come before sunset.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news/cinema.svg',
				'minutes'  => 300,
				'comments' => 9,
			),
			array(
				'title'    => __( 'Council backs a second bus line to the hospital', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'Politics', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Owen Haddell', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'Line 7 will run every twenty minutes from Mill Street from September.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news-slider/town-hall.svg',
				'minutes'  => 430,
				'comments' => 28,
			),
			array(
				'title'    => __( 'Fog warning for the bay until Thursday morning', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'Weather', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Callum Vrey', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'Ferries keep to the timetable but slow down near the breakwater; the foghorn sounds every thirty seconds.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news-slider/harbour.svg',
				'minutes'  => 560,
				'comments' => 3,
			),
			array(
				'title'    => __( 'New cycle lane links the station and the beach', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'City', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Elin Marsh', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'The 2.4 km route along the promenade opens with a family ride on Saturday morning.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news/cycle-lane.svg',
				'minutes'  => 1500,
				'comments' => 19,
			),
			array(
				'title'    => __( 'Saturday market adds an evening street-food hour', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'Business', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Nadia Ferrow', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'Twelve stalls stay open until nine from May, with live music on the steps of the hall.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news-slider/market.svg',
				'minutes'  => 1900,
				'comments' => 7,
			),
			array(
				'title'    => __( 'Rowing club four win the coastal regatta', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'Sport', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Tobias Krane', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'The crew crossed the line eleven seconds ahead of last year’s champions.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news/regatta.svg',
				'minutes'  => 2900,
				'comments' => 5,
			),
			array(
				'title'    => __( 'Old customs house will reopen as a maritime museum', 'arn-smart-site-utilities-for-elementor' ),
				'category' => __( 'Culture', 'arn-smart-site-utilities-for-elementor' ),
				'writer'   => __( 'Priya Lanford', 'arn-smart-site-utilities-for-elementor' ),
				'excerpt'  => __( 'Ship models, harbour maps and a restored pilot boat go on show next spring.', 'arn-smart-site-utilities-for-elementor' ),
				'image'    => 'news/museum.svg',
				'minutes'  => 4300,
				'comments' => 11,
			),
		);
	}

	/**
	 * Sample items in the shape of item(), used only in the Elementor editor
	 * while no post matches: the stories of the sample newsroom, newest first.
	 * They link to "#" and carry a bundled picture in image_src (address, width,
	 * height) instead of an attachment ID. More items than stories repeat them.
	 *
	 * @param int $count Number of items.
	 * @return array[]
	 */
	public static function sample_items( $count ) {
		$stories = self::sample_stories();
		$items   = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$story   = $stories[ $i % count( $stories ) ];
			$items[] = array(
				'id'        => 0,
				'title'     => $story['title'],
				'url'       => '#',
				'image'     => 0,
				'image_src' => array( ARNSMESU_URL . 'assets/img/demo/' . $story['image'], 1600, 900 ),
				'category'  => array(
					'name' => $story['category'],
					'url'  => '#',
				),
				'date'      => time() - $story['minutes'] * MINUTE_IN_SECONDS,
				'author'    => array(
					'name' => $story['writer'],
					'url'  => '#',
				),
				'comments'  => $story['comments'],
				'excerpt'   => $story['excerpt'],
				'format'    => '',
			);
		}
		return $items;
	}

	public static function is_editor() {
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		$plugin = \Elementor\Plugin::$instance;
		return ( isset( $plugin->editor ) && $plugin->editor->is_edit_mode() )
			|| ( isset( $plugin->preview ) && $plugin->preview->is_preview_mode() );
	}
}
