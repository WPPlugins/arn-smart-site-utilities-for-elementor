<?php
/**
 * Education: the course catalogue (bilet-e/ONERI.md K30, K44).
 *
 * [arnsmesu_course_catalog limit="12" subject="<slug>" filters="yes"] and the Elementor widget
 * "ARN Course Catalog" (widgets/class-arnsmesu-elementor-course-catalog.php) list the published
 * courses as cards (image, title, duration, level, format, price, the next intake) with a filter
 * form of subject, level, format and age that the visitor sends as GET arguments (ed_subject,
 * ed_level, ed_format, ed_age, page ed_page; the same in ARN Smart Vendix, so a shared address
 * keeps working): the query runs on the server (WP_Query with the taxonomies and the age fields;
 * a course without an age limit matches every age), the address can be shared and cached.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Education_Catalog {

	/** Shortcode of the catalogue. */
	const SHORTCODE = 'arnsmesu_course_catalog';

	/** GET arguments of the filters and the page. */
	const ARG_SUBJECT = 'ed_subject';
	const ARG_LEVEL   = 'ed_level';
	const ARG_FORMAT  = 'ed_format';
	const ARG_AGE     = 'ed_age';
	const ARG_PAGE    = 'ed_page';

	/** Most courses per page. */
	const MAX_LIMIT = 48;

	/**
	 * Hooks the shortcode (front end, while the module is on).
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * [arnsmesu_course_catalog].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'limit'   => 12,
				'subject' => '',
				'filters' => 'yes',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		return self::render(
			array(
				'limit'   => (int) $atts['limit'],
				'subject' => sanitize_title( (string) $atts['subject'] ),
				'filters' => 'no' !== $atts['filters'],
			)
		);
	}

	/**
	 * The filters the visitor chose (GET), over the fixed subject of the shortcode or widget.
	 *
	 * @param string $subject Fixed subject slug ('' for none).
	 * @return array subject, level, format (slugs), age (int|null), page.
	 */
	public static function chosen( $subject = '' ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters of a public list.
		$age = isset( $_GET[ self::ARG_AGE ] ) ? ARNSMESU_Education_Post_Types::age( sanitize_text_field( wp_unslash( $_GET[ self::ARG_AGE ] ) ) ) : null;
		$chosen = array(
			'subject' => isset( $_GET[ self::ARG_SUBJECT ] ) ? sanitize_title( wp_unslash( $_GET[ self::ARG_SUBJECT ] ) ) : (string) $subject,
			'level'   => isset( $_GET[ self::ARG_LEVEL ] ) ? sanitize_title( wp_unslash( $_GET[ self::ARG_LEVEL ] ) ) : '',
			'format'  => isset( $_GET[ self::ARG_FORMAT ] ) ? sanitize_title( wp_unslash( $_GET[ self::ARG_FORMAT ] ) ) : '',
			'age'     => $age,
			'page'    => isset( $_GET[ self::ARG_PAGE ] ) ? max( 1, absint( wp_unslash( $_GET[ self::ARG_PAGE ] ) ) ) : 1,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $chosen;
	}

	/**
	 * The query arguments of a catalogue page.
	 *
	 * @param array $chosen chosen().
	 * @param int   $limit  Courses per page.
	 * @return array WP_Query arguments.
	 */
	public static function query_args( array $chosen, $limit ) {
		$args = array(
			'post_type'           => ARNSMESU_Education_Post_Types::COURSE,
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => max( 1, min( self::MAX_LIMIT, (int) $limit ) ),
			'paged'               => (int) $chosen['page'],
			'orderby'             => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
		);
		$tax  = array();
		foreach ( array( 'subject' => ARNSMESU_Education_Post_Types::SUBJECT, 'level' => ARNSMESU_Education_Post_Types::LEVEL, 'format' => ARNSMESU_Education_Post_Types::FORMAT ) as $key => $taxonomy ) {
			if ( '' !== $chosen[ $key ] ) {
				$tax[] = array(
					'taxonomy'         => $taxonomy,
					'field'            => 'slug',
					'terms'            => array( $chosen[ $key ] ),
					'include_children' => ARNSMESU_Education_Post_Types::SUBJECT === $taxonomy,
				);
			}
		}
		if ( $tax ) {
			$args['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The visitor's filters.
		}
		if ( null !== $chosen['age'] ) {
			// A missing age field is "no limit" (the course box keeps the ages only when given).
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The visitor's age filter.
				'relation' => 'AND',
				array(
					'relation' => 'OR',
					array(
						'key'     => ARNSMESU_Education_Post_Types::META_AGE_MIN,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => ARNSMESU_Education_Post_Types::META_AGE_MIN,
						'value'   => (int) $chosen['age'],
						'compare' => '<=',
						'type'    => 'NUMERIC',
					),
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => ARNSMESU_Education_Post_Types::META_AGE_MAX,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => ARNSMESU_Education_Post_Types::META_AGE_MAX,
						'value'   => (int) $chosen['age'],
						'compare' => '>=',
						'type'    => 'NUMERIC',
					),
				),
			);
		}
		return $args;
	}

	/**
	 * The catalogue: the filter form, the cards and the page links.
	 *
	 * @param array $args limit, subject (fixed slug), filters (bool).
	 * @return string HTML.
	 */
	public static function render( array $args ) {
		$args   = wp_parse_args(
			$args,
			array(
				'limit'   => 12,
				'subject' => '',
				'filters' => true,
			)
		);
		$chosen = self::chosen( (string) $args['subject'] );
		$query  = new WP_Query( self::query_args( $chosen, (int) $args['limit'] ) );
		$posts  = $query->posts;
		$next   = ARNSMESU_Education_Intakes::next_on_sale(
			array_map(
				static function ( $post ) {
					return ARNSMESU_Education_Post_Types::original_id( (int) $post->ID );
				},
				$posts
			)
		);
		ARNSMESU_Education_Front::enqueue();

		ob_start();
		?>
		<div class="arnsmesu-ed-catalog">
			<?php if ( ! empty( $args['filters'] ) ) : ?>
				<?php self::filters( $chosen ); ?>
			<?php endif; ?>
			<?php if ( ! $posts ) : ?>
				<p class="arnsmesu-ed-empty" role="status"><?php esc_html_e( 'No courses match your choice.', 'arn-smart-site-utilities-for-elementor' ); ?></p>
			<?php else : ?>
				<ul class="arnsmesu-ed-cards">
					<?php foreach ( $posts as $post ) : ?>
						<?php self::card( $post, $next ); ?>
					<?php endforeach; ?>
				</ul>
				<?php self::pages( (int) $chosen['page'], (int) $query->max_num_pages ); ?>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The filter form (GET). On plain addresses the page's own routing argument is kept.
	 *
	 * @param array $chosen chosen().
	 * @return void
	 */
	private static function filters( array $chosen ) {
		static $forms = 0;
		$forms++;
		$id      = 'arnsmesu-ed-filter-' . $forms;
		$selects = array(
			self::ARG_SUBJECT => array( __( 'Subject', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education_Post_Types::SUBJECT, $chosen['subject'] ),
			self::ARG_LEVEL   => array( __( 'Level', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education_Post_Types::LEVEL, $chosen['level'] ),
			self::ARG_FORMAT  => array( __( 'Format', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education_Post_Types::FORMAT, $chosen['format'] ),
		);
		?>
		<form class="arnsmesu-ed-filters" method="get" role="search" aria-label="<?php esc_attr_e( 'Filter courses', 'arn-smart-site-utilities-for-elementor' ); ?>">
			<?php self::routing_fields(); ?>
			<?php foreach ( $selects as $arg => $select ) : ?>
				<?php $terms = self::terms( $select[1] ); ?>
				<?php if ( $terms ) : ?>
					<div class="arnsmesu-ed-filters__field">
						<label for="<?php echo esc_attr( $id . '-' . $arg ); ?>"><?php echo esc_html( $select[0] ); ?></label>
						<select id="<?php echo esc_attr( $id . '-' . $arg ); ?>" name="<?php echo esc_attr( $arg ); ?>">
							<option value=""><?php esc_html_e( 'All', 'arn-smart-site-utilities-for-elementor' ); ?></option>
							<?php foreach ( $terms as $slug => $name ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, $select[2] ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>
			<div class="arnsmesu-ed-filters__field">
				<label for="<?php echo esc_attr( $id . '-age' ); ?>"><?php esc_html_e( 'Age', 'arn-smart-site-utilities-for-elementor' ); ?></label>
				<input type="number" id="<?php echo esc_attr( $id . '-age' ); ?>" name="<?php echo esc_attr( self::ARG_AGE ); ?>" min="0" max="<?php echo esc_attr( (string) ARNSMESU_Education_Post_Types::MAX_AGE ); ?>" step="1" inputmode="numeric" value="<?php echo esc_attr( null !== $chosen['age'] ? (string) $chosen['age'] : '' ); ?>">
			</div>
			<div class="arnsmesu-ed-filters__actions">
				<button type="submit" class="arnsmesu-ed-button"><?php esc_html_e( 'Show courses', 'arn-smart-site-utilities-for-elementor' ); ?></button>
				<a class="arnsmesu-ed-filters__reset" href="<?php echo esc_url( remove_query_arg( array( self::ARG_SUBJECT, self::ARG_LEVEL, self::ARG_FORMAT, self::ARG_AGE, self::ARG_PAGE ) ) ); ?>"><?php esc_html_e( 'Clear', 'arn-smart-site-utilities-for-elementor' ); ?></a>
			</div>
		</form>
		<?php
	}

	/**
	 * Hidden fields that keep the page itself when the form is sent: the routing argument of
	 * plain addresses (page_id, p, post_type) and a language argument.
	 *
	 * @return void
	 */
	private static function routing_fields() {
		$keys = array( 'lang' );
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$keys = array_merge( $keys, array( 'page_id', 'p', 'post_type' ) );
		}
		foreach ( $keys as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing of a public page.
			$value = isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : '';
			if ( '' !== $value ) {
				echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
			}
		}
	}

	/**
	 * The terms of a taxonomy that have courses, slug => name (subjects indented under their parent).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<string,string>
	 */
	private static function terms( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'orderby'    => 'name',
			)
		);
		if ( ! is_array( $terms ) || ! $terms ) {
			return array();
		}
		$by_parent = array();
		foreach ( $terms as $term ) {
			$by_parent[ (int) $term->parent ][] = $term;
		}
		$known = array_map( 'intval', wp_list_pluck( $terms, 'term_id' ) );
		$list  = array();
		$walk  = static function ( $parent, $depth ) use ( &$walk, &$list, $by_parent ) {
			foreach ( isset( $by_parent[ $parent ] ) ? $by_parent[ $parent ] : array() as $term ) {
				$list[ $term->slug ] = str_repeat( '— ', $depth ) . $term->name;
				$walk( (int) $term->term_id, $depth + 1 );
			}
		};
		foreach ( $by_parent as $parent => $children ) {
			// Roots, and children whose parent has no course (shown at the top level).
			if ( 0 === $parent || ! in_array( $parent, $known, true ) ) {
				foreach ( $children as $term ) {
					$list[ $term->slug ] = $term->name;
					$walk( (int) $term->term_id, 1 );
				}
			}
		}
		return $list;
	}

	/**
	 * One course card.
	 *
	 * @param WP_Post $post Course.
	 * @param array[] $next The next intake on sale by course (originals).
	 * @return void
	 */
	private static function card( $post, array $next ) {
		$course = ARNSMESU_Education_Post_Types::course( (int) $post->ID );
		if ( ! $course ) {
			return;
		}
		$intake = isset( $next[ $course['id'] ] ) ? $next[ $course['id'] ] : null;
		$price  = ARNSMESU_Education_Intakes::price( $intake, $course );
		$level  = implode( ', ', ARNSMESU_Education_Post_Types::term_names( (int) $post->ID, ARNSMESU_Education_Post_Types::LEVEL ) );
		$format = implode( ', ', ARNSMESU_Education_Post_Types::term_names( (int) $post->ID, ARNSMESU_Education_Post_Types::FORMAT ) );
		$url    = (string) get_permalink( $post );
		?>
		<li class="arnsmesu-ed-card">
			<?php if ( has_post_thumbnail( $post ) ) : ?>
				<a class="arnsmesu-ed-card__image" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true"><?php echo get_the_post_thumbnail( $post, 'medium_large', array( 'alt' => '' ) ); ?></a>
			<?php endif; ?>
			<div class="arnsmesu-ed-card__body">
				<h3 class="arnsmesu-ed-card__title"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( wp_strip_all_tags( get_the_title( $post ) ) ); ?></a></h3>
				<ul class="arnsmesu-ed-card__facts">
					<?php if ( '' !== $course['duration'] ) : ?>
						<li><span class="screen-reader-text"><?php esc_html_e( 'Duration:', 'arn-smart-site-utilities-for-elementor' ); ?> </span><?php echo esc_html( $course['duration'] ); ?></li>
					<?php endif; ?>
					<?php if ( '' !== $level ) : ?>
						<li><span class="screen-reader-text"><?php esc_html_e( 'Level:', 'arn-smart-site-utilities-for-elementor' ); ?> </span><?php echo esc_html( $level ); ?></li>
					<?php endif; ?>
					<?php if ( '' !== $format ) : ?>
						<li><span class="screen-reader-text"><?php esc_html_e( 'Format:', 'arn-smart-site-utilities-for-elementor' ); ?> </span><?php echo esc_html( $format ); ?></li>
					<?php endif; ?>
				</ul>
				<?php if ( $intake ) : ?>
					<p class="arnsmesu-ed-card__next">
						<?php
						/* translators: %s: intake name or dates. */
						echo esc_html( sprintf( __( 'Next intake: %s', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Education_Intakes::label( $intake ) ) );
						?>
					</p>
				<?php endif; ?>
				<p class="arnsmesu-ed-card__price">
					<?php
					if ( $course['apply'] ) {
						esc_html_e( 'By application', 'arn-smart-site-utilities-for-elementor' );
					} elseif ( null !== $price ) {
						echo esc_html( ARNSMESU_Education::money( $price ) );
					}
					?>
				</p>
			</div>
		</li>
		<?php
	}

	/**
	 * Previous and next page links.
	 *
	 * @param int $page  Current page.
	 * @param int $pages Number of pages.
	 * @return void
	 */
	private static function pages( $page, $pages ) {
		if ( $pages <= 1 ) {
			return;
		}
		echo '<nav class="arnsmesu-ed-pages" aria-label="' . esc_attr__( 'More courses', 'arn-smart-site-utilities-for-elementor' ) . '">';
		if ( $page > 1 ) {
			echo '<a href="' . esc_url( add_query_arg( self::ARG_PAGE, $page - 1 ) ) . '">' . esc_html__( 'Previous', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		/* translators: 1: current page, 2: number of pages. */
		echo '<span>' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'arn-smart-site-utilities-for-elementor' ), $page, $pages ) ) . '</span>';
		if ( $page < $pages ) {
			echo '<a href="' . esc_url( add_query_arg( self::ARG_PAGE, $page + 1 ) ) . '">' . esc_html__( 'Next', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		echo '</nav>';
	}
}
