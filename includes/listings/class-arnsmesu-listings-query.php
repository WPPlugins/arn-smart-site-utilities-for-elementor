<?php
/**
 * Listings (VDX-F-072 b, package LF2): the visitor's search — the request parameters of
 * the search form turned into WP_Query arguments.
 *
 * Parameters (GET, all optional, only those the type's profile lists as filters):
 *   lf_type                     listing type (post type) of a results block without its own type;
 *   lf_q                        keyword: title, content, excerpt and the "ref" role field;
 *   lf_<field>                  select, toggle or keyword filter of a field;
 *   lf_<field>[]                multi filter of a field;
 *   lf_<field>_min, _max        range filter of a number field;
 *   lf_tax_<taxonomy>           term slug (select; children included) or slugs[] (multi);
 *   lf_tax_<taxonomy>_child     the model under the make: a child term of the chosen term of
 *                               the profile's "make_tax" taxonomy (dependent select);
 *   lf_state, lf_state[]        state filter (available or a state of the profile);
 *   lf_sort                     newest | price_asc | price_desc;
 *   lf_page                     page of a results block;
 *   lf_box                      map area "south,west,north,east" (ARNSMESU_Listings_Geo).
 * Unknown parameters and values that do not fit their field are ignored. Values are compared
 * with prepared meta and tax queries. Public results are always published listings only.
 *
 * Order: newest = rank (featured first), then the "newest" time, then ID, read through LEFT
 * JOINs on the two order meta keys, so a listing without them stays in the list; price sorts
 * put listings without a price last. The same parser filters the main query of a listing
 * type's archive and of its taxonomies' archives (pre_get_posts, front end), so a search
 * form can point at the archive. A listing whose expiry has passed is left out within a
 * minute, before the daily event closes it (ARNSMESU_Listings_Expiry); only the types whose
 * profile gives an expiry get that clause (EXPIRY_STEP, conditions()).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Query {

	/** Prefix of every request parameter. */
	const PREFIX = 'lf_';

	/** Most results on one page of a results block. */
	const PER_PAGE_MAX = 48;

	/** Most values of one multi filter. */
	const MAX_VALUES = 20;

	/** Most words of a keyword; each word must match. */
	const MAX_WORDS = 6;

	/** Longest keyword, in characters. */
	const MAX_KEYWORD = 100;

	/** Highest page number a visitor can ask for. */
	const MAX_PAGE = 1000;

	/** Most options of a select filter of a text or number field. */
	const MAX_DISTINCT = 100;

	/**
	 * Seconds the "past its expiry" clause is rounded down to, so its SQL stays the same for
	 * a minute and WordPress's query cache (with a persistent object cache, also across
	 * requests) can answer it. A listing stays in the results at most this long after its
	 * expiry.
	 */
	const EXPIRY_STEP = MINUTE_IN_SECONDS;

	/** Query variable that carries the keyword search to clauses(). */
	const VAR_KEYWORD = 'arnsmesu_lst_keyword';

	/** Query variable that carries the order to clauses(). */
	const VAR_ORDER = 'arnsmesu_lst_order';

	/** Field types a visitor filter may use, and the modes each allows. */
	const FIELD_MODES = array(
		'number'  => array( 'range', 'select' ),
		'choice'  => array( 'select', 'multi', 'toggle' ),
		'choices' => array( 'select', 'multi' ),
		'toggle'  => array( 'toggle' ),
		'text'    => array( 'select', 'keyword' ),
	);

	/**
	 * Active part: filters the main query of the listing archives.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'pre_get_posts', array( __CLASS__, 'main_query' ) );
		add_filter( 'posts_clauses', array( __CLASS__, 'clauses' ), 10, 2 );
	}

	/* Filters of a type ------------------------------------------------------------- */

	/**
	 * The visitor filters of an active type that can run: the profile's filters with their
	 * label, request name and what they compare.
	 *   type      post type;
	 *   key       field key, "tax:<taxonomy>" or "state";
	 *   mode      range | select | multi | toggle | keyword;
	 *   label     the profile's label, else the field's or taxonomy's name;
	 *   kind      field | tax | state;
	 *   name      request name without [] (lf_<field>, lf_tax_<taxonomy>, lf_state);
	 *   field     field definition (kind field);
	 *   taxonomy  taxonomy (kind tax);
	 *   dependent whether the select draws a make and a model select (the "make_tax" taxonomy).
	 * Filters on e-mail and phone fields, the coordinates and an address the profile can hide
	 * are left out: a search must not reveal what the listing does not show.
	 *
	 * @param string $post_type Post type.
	 * @return array[]
	 */
	public static function filters( $post_type ) {
		$profile = ARNSMESU_Listings::profile( $post_type );
		$filters = array();
		if ( null === $profile ) {
			return $filters;
		}
		$hidden = array( $profile['roles']['lat'], $profile['roles']['lng'] );
		if ( '' !== $profile['roles']['show_address'] ) {
			$hidden[] = $profile['roles']['address'];
		}
		foreach ( $profile['filters'] as $filter ) {
			if ( ! is_array( $filter ) || empty( $filter['key'] ) || empty( $filter['mode'] ) ) {
				continue;
			}
			$key   = (string) $filter['key'];
			$mode  = (string) $filter['mode'];
			$label = isset( $filter['label'] ) ? trim( (string) $filter['label'] ) : '';
			$clean = array(
				'type'      => $post_type,
				'key'       => $key,
				'mode'      => $mode,
				'label'     => $label,
				'kind'      => 'field',
				'name'      => self::PREFIX . $key,
				'field'     => null,
				'taxonomy'  => '',
				'dependent' => false,
			);
			if ( 'state' === $key ) {
				if ( array() === $profile['states'] || ! in_array( $mode, array( 'select', 'multi' ), true ) ) {
					continue;
				}
				$clean['kind']  = 'state';
				$clean['label'] = '' !== $label ? $label : __( 'Availability', 'arn-smart-site-utilities-for-elementor' );
			} elseif ( 0 === strpos( $key, 'tax:' ) ) {
				$taxonomy = substr( $key, 4 );
				$object   = get_taxonomy( $taxonomy );
				if ( ! $object || ! in_array( $mode, array( 'select', 'multi' ), true ) || ! in_array( $post_type, (array) $object->object_type, true ) ) {
					continue;
				}
				$clean['kind']      = 'tax';
				$clean['taxonomy']  = $taxonomy;
				$clean['name']      = self::PREFIX . 'tax_' . $taxonomy;
				$clean['label']     = '' !== $label ? $label : $object->labels->singular_name;
				$clean['dependent'] = 'select' === $mode && $object->hierarchical && $taxonomy === $profile['roles']['make_tax'];
			} else {
				$field = ARNSMESU_Listings_Fields::definition( $post_type, $key );
				$type  = null !== $field ? self::mode_type( $field['type'] ) : '';
				if ( '' === $type || in_array( $key, $hidden, true ) || ! in_array( $mode, self::FIELD_MODES[ $type ], true ) ) {
					continue;
				}
				$clean['field'] = $field;
				$clean['label'] = '' !== $label ? $label : $field['label'];
			}
			$filters[] = $clean;
		}
		return $filters;
	}

	/**
	 * The FIELD_MODES group of a field type; '' when visitors cannot filter by it.
	 *
	 * @param string $type Field type.
	 * @return string
	 */
	private static function mode_type( $type ) {
		if ( isset( self::FIELD_MODES[ $type ] ) ) {
			return $type;
		}
		return in_array( $type, array( 'textarea', 'lines' ), true ) ? 'text' : '';
	}

	/**
	 * The orders a type offers: newest always, the price orders when a field plays the price role.
	 *
	 * @param string $post_type Post type.
	 * @return array<string,string> Order => label.
	 */
	public static function sorts( $post_type ) {
		$profile = ARNSMESU_Listings::profile( $post_type );
		$sorts   = array(
			'newest' => __( 'Newest first', 'arn-smart-site-utilities-for-elementor' ),
		);
		if ( null !== $profile && '' !== $profile['roles']['price'] ) {
			$sorts['price_asc']  = __( 'Price: low to high', 'arn-smart-site-utilities-for-elementor' );
			$sorts['price_desc'] = __( 'Price: high to low', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( null !== $profile && isset( $profile['sort'] ) && is_array( $profile['sort'] ) && array() !== $profile['sort'] ) {
			$sorts = array_intersect_key( $sorts, array_flip( array_merge( array( 'newest' ), $profile['sort'] ) ) );
		}
		return $sorts;
	}

	/* Request parameters ------------------------------------------------------------ */

	/**
	 * The visitor's search for a type, cleaned:
	 *   type    post type;
	 *   q       keyword ('' none);
	 *   values  filter key => value: a string (select, toggle, keyword), a list (multi),
	 *           array( 'min', 'max' ) of numbers or '' (range), array( 'term', 'child' ) (dependent);
	 *   sort    an order of sorts();
	 *   page    page number from 1;
	 *   box     map area or null.
	 *
	 * @param string     $post_type Active listing type.
	 * @param array|null $input     Request values (unslashed); null: the GET request.
	 * @return array
	 */
	public static function params( $post_type, $input = null ) {
		if ( null === $input ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public search form (GET); it changes nothing.
			$input = wp_unslash( $_GET );
		}
		$input  = is_array( $input ) ? $input : array();
		$sorts  = self::sorts( $post_type );
		$sort   = self::scalar( $input, 'sort' );
		$page   = (int) self::scalar( $input, 'page' );
		$params = array(
			'type'   => (string) $post_type,
			'q'      => self::keyword( self::scalar( $input, 'q' ) ),
			'values' => array(),
			'sort'   => isset( $sorts[ $sort ] ) ? $sort : 'newest',
			'page'   => max( 1, min( self::MAX_PAGE, $page ) ),
			'box'    => null,
		);
		$box = self::scalar( $input, 'box' );
		if ( '' !== $box ) {
			$params['box'] = ARNSMESU_Listings_Geo::parse_box( $box );
		}
		foreach ( self::filters( $post_type ) as $filter ) {
			$value = self::filter_value( $filter, $input );
			if ( null !== $value ) {
				$params['values'][ $filter['key'] ] = $value;
			}
		}
		return $params;
	}

	/**
	 * A single text value of the request ('' when it is missing or not a single value).
	 *
	 * @param array  $input Request values.
	 * @param string $name  Name without the prefix.
	 * @return string
	 */
	private static function scalar( array $input, $name ) {
		$name = self::PREFIX . $name;
		return isset( $input[ $name ] ) && is_scalar( $input[ $name ] ) ? trim( (string) $input[ $name ] ) : '';
	}

	/**
	 * A keyword cut to MAX_KEYWORD characters.
	 *
	 * @param string $value Request value.
	 * @return string
	 */
	private static function keyword( $value ) {
		$value = sanitize_text_field( $value );
		return trim( mb_substr( $value, 0, self::MAX_KEYWORD ) );
	}

	/**
	 * The clean value of one filter from the request; null when it has none.
	 *
	 * @param array $filter Filter (filters()).
	 * @param array $input  Request values.
	 * @return string|array|null
	 */
	private static function filter_value( array $filter, array $input ) {
		$name = $filter['name'];
		$raw  = isset( $input[ $name ] ) ? $input[ $name ] : null;

		if ( 'tax' === $filter['kind'] ) {
			return self::term_value( $filter, $raw, isset( $input[ $name . '_child' ] ) ? $input[ $name . '_child' ] : null );
		}
		if ( 'state' === $filter['kind'] ) {
			$profile = ARNSMESU_Listings::profile( $filter['type'] );
			$allowed = array_merge( array( 'available' ), null !== $profile ? $profile['states'] : array() );
			$values  = self::list_of( $raw, $allowed );
			return array() !== $values ? $values : null;
		}

		$field = $filter['field'];
		switch ( $filter['mode'] ) {
			case 'range':
				$min = self::number( isset( $input[ $name . '_min' ] ) ? $input[ $name . '_min' ] : null );
				$max = self::number( isset( $input[ $name . '_max' ] ) ? $input[ $name . '_max' ] : null );
				if ( '' === $min && '' === $max ) {
					return null;
				}
				if ( '' !== $min && '' !== $max && (float) $min > (float) $max ) {
					list( $min, $max ) = array( $max, $min );
				}
				return array(
					'min' => $min,
					'max' => $max,
				);
			case 'multi':
				$values = self::list_of( $raw, ARNSMESU_Listings_Fields::choice_values( $field ) );
				return array() !== $values ? $values : null;
			case 'toggle':
				return is_scalar( $raw ) && '' !== (string) $raw && '0' !== (string) $raw ? '1' : null;
			case 'keyword':
				$value = is_scalar( $raw ) ? self::keyword( (string) $raw ) : '';
				return '' !== $value ? $value : null;
		}

		// Select.
		if ( ! is_scalar( $raw ) || '' === trim( (string) $raw ) ) {
			return null;
		}
		$value = sanitize_text_field( (string) $raw );
		if ( in_array( $field['type'], array( 'choice', 'choices' ), true ) ) {
			return in_array( $value, ARNSMESU_Listings_Fields::choice_values( $field ), true ) ? $value : null;
		}
		if ( 'number' === $field['type'] ) {
			$value = self::number( $value );
			return '' !== $value ? $value : null;
		}
		$value = trim( mb_substr( $value, 0, 190 ) );
		return '' !== $value ? $value : null;
	}

	/**
	 * Allowed values from a list (or a single value), at most MAX_VALUES, each once.
	 *
	 * @param mixed    $raw     Request value.
	 * @param string[] $allowed Allowed values.
	 * @return string[]
	 */
	private static function list_of( $raw, array $allowed ) {
		$raw   = is_array( $raw ) ? $raw : ( is_scalar( $raw ) && '' !== (string) $raw ? array( $raw ) : array() );
		$clean = array();
		foreach ( $raw as $item ) {
			$item = is_scalar( $item ) ? sanitize_text_field( (string) $item ) : '';
			if ( '' !== $item && in_array( $item, $allowed, true ) && ! in_array( $item, $clean, true ) ) {
				$clean[] = $item;
			}
			if ( count( $clean ) >= self::MAX_VALUES ) {
				break;
			}
		}
		return $clean;
	}

	/**
	 * A number of the request as a plain decimal string; '' when it is no number.
	 *
	 * @param mixed $raw Request value.
	 * @return string
	 */
	private static function number( $raw ) {
		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';
		if ( '' === $raw || ! is_numeric( $raw ) || ! is_finite( (float) $raw ) ) {
			return '';
		}
		return (string) round( (float) $raw, 4 );
	}

	/**
	 * The term value of a taxonomy filter: existing terms only. A dependent select gives
	 * array( 'term' => make slug or '', 'child' => model slug or '' ); the model counts only
	 * when it is a child of the make (or no make was chosen).
	 *
	 * @param array $filter Filter.
	 * @param mixed $raw    Request value.
	 * @param mixed $child  Request value of the child select.
	 * @return string|string[]|array|null
	 */
	private static function term_value( array $filter, $raw, $child ) {
		$taxonomy = $filter['taxonomy'];
		if ( 'multi' === $filter['mode'] ) {
			$raw   = is_array( $raw ) ? $raw : ( is_scalar( $raw ) && '' !== (string) $raw ? array( $raw ) : array() );
			$slugs = array();
			foreach ( array_slice( $raw, 0, self::MAX_VALUES ) as $slug ) {
				$term = is_scalar( $slug ) ? get_term_by( 'slug', sanitize_title( (string) $slug ), $taxonomy ) : false;
				if ( $term instanceof WP_Term && ! in_array( $term->slug, $slugs, true ) ) {
					$slugs[] = $term->slug;
				}
			}
			return array() !== $slugs ? $slugs : null;
		}
		$term = is_scalar( $raw ) && '' !== (string) $raw ? get_term_by( 'slug', sanitize_title( (string) $raw ), $taxonomy ) : false;
		$term = $term instanceof WP_Term ? $term : null;
		if ( ! $filter['dependent'] ) {
			return null !== $term ? $term->slug : null;
		}
		$model = is_scalar( $child ) && '' !== (string) $child ? get_term_by( 'slug', sanitize_title( (string) $child ), $taxonomy ) : false;
		$model = $model instanceof WP_Term && 0 !== (int) $model->parent && ( null === $term || (int) $model->parent === (int) $term->term_id ) ? $model : null;
		if ( null === $term && null === $model ) {
			return null;
		}
		if ( null === $term ) {
			$term = get_term( (int) $model->parent, $taxonomy );
			$term = $term instanceof WP_Term ? $term : null;
		}
		return array(
			'term'  => null !== $term ? $term->slug : '',
			'child' => null !== $model ? $model->slug : '',
		);
	}

	/**
	 * The request arguments of a search (for links and hidden fields): name => value (a list
	 * for a multi filter), without empty values; lf_type first.
	 *
	 * @param array $params    Search (params()).
	 * @param bool  $with_page Whether lf_page is kept.
	 * @param bool  $with_sort Whether lf_sort is kept.
	 * @return array<string,string|string[]>
	 */
	public static function request_args( array $params, $with_page = false, $with_sort = true ) {
		$args = array(
			self::PREFIX . 'type' => $params['type'],
		);
		if ( '' !== $params['q'] ) {
			$args[ self::PREFIX . 'q' ] = $params['q'];
		}
		foreach ( self::filters( $params['type'] ) as $filter ) {
			if ( ! isset( $params['values'][ $filter['key'] ] ) ) {
				continue;
			}
			$value = $params['values'][ $filter['key'] ];
			if ( 'range' === $filter['mode'] && 'field' === $filter['kind'] ) {
				foreach ( array( 'min', 'max' ) as $end ) {
					if ( '' !== $value[ $end ] ) {
						$args[ $filter['name'] . '_' . $end ] = $value[ $end ];
					}
				}
			} elseif ( $filter['dependent'] ) {
				if ( '' !== $value['term'] ) {
					$args[ $filter['name'] ] = $value['term'];
				}
				if ( '' !== $value['child'] ) {
					$args[ $filter['name'] . '_child' ] = $value['child'];
				}
			} else {
				$args[ $filter['name'] ] = $value;
			}
		}
		if ( null !== $params['box'] ) {
			$args[ self::PREFIX . 'box' ] = implode( ',', $params['box'] );
		}
		if ( $with_sort && 'newest' !== $params['sort'] ) {
			$args[ self::PREFIX . 'sort' ] = $params['sort'];
		}
		if ( $with_page && $params['page'] > 1 ) {
			$args[ self::PREFIX . 'page' ] = (string) $params['page'];
		}
		return $args;
	}

	/* Queries ------------------------------------------------------------------------ */

	/**
	 * WP_Query arguments of a search: published listings of the type, the filters as meta,
	 * tax and keyword conditions, the order and the page.
	 *
	 * @param string $post_type Active listing type.
	 * @param array  $params    Search (params()).
	 * @param int    $per_page  Results per page (1 … PER_PAGE_MAX).
	 * @return array
	 */
	public static function args( $post_type, array $params, $per_page = 12 ) {
		$profile = ARNSMESU_Listings::profile( $post_type );
		$args    = array(
			'post_type'           => $post_type,
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, min( self::PER_PAGE_MAX, (int) $per_page ) ),
			'paged'               => $params['page'],
			'ignore_sticky_posts' => true,
			'suppress_filters'    => false,
		);
		$args = array_merge( $args, self::conditions( $post_type, $params ) );
		if ( null !== $profile ) {
			$args[ self::VAR_ORDER ] = array(
				'sort'  => $params['sort'],
				'price' => $profile['roles']['price'],
			);
		}

		/**
		 * WP_Query arguments of a visitor's search of a listing type.
		 *
		 * @param array  $args      Arguments.
		 * @param array  $params    Clean search (ARNSMESU_Listings_Query::params()).
		 * @param string $post_type Post type.
		 */
		return apply_filters( 'arnsmesu/listings/query_args', $args, $params, $post_type );
	}

	/**
	 * The conditions of a search: meta_query, tax_query and the keyword variable.
	 *
	 * @param string $post_type Post type.
	 * @param array  $params    Search.
	 * @return array
	 */
	private static function conditions( $post_type, array $params ) {
		$profile = ARNSMESU_Listings::profile( $post_type );
		$meta    = array();
		$tax     = array();
		foreach ( self::filters( $post_type ) as $filter ) {
			if ( ! isset( $params['values'][ $filter['key'] ] ) ) {
				continue;
			}
			$value = $params['values'][ $filter['key'] ];
			if ( 'tax' === $filter['kind'] ) {
				$terms = $filter['dependent'] ? ( '' !== $value['child'] ? $value['child'] : $value['term'] ) : $value;
				$tax[] = array(
					'taxonomy'         => $filter['taxonomy'],
					'field'            => 'slug',
					'terms'            => (array) $terms,
					'include_children' => true,
					'operator'         => 'IN',
				);
			} elseif ( 'state' === $filter['kind'] ) {
				$meta[] = self::state_clause( $value );
			} else {
				$clause = self::field_clause( $filter, $value );
				if ( null !== $clause ) {
					$meta[] = $clause;
				}
			}
		}
		if ( null !== $params['box'] ) {
			$box = ARNSMESU_Listings_Geo::box_meta_query( $params['box'], $post_type );
			if ( array() !== $box ) {
				$meta[] = $box;
			}
		}
		// Past its expiry: out within EXPIRY_STEP, also while WP-Cron has not run the daily event
		// yet. Only where the profile gives an expiry, so other types get no postmeta join for it.
		if ( null !== $profile && ( (int) $profile['expiry']['days'] > 0 || (int) $profile['sold_days'] > 0 ) ) {
			$meta[] = array(
				'relation' => 'OR',
				array(
					'key'     => ARNSMESU_Listings_Expiry::META_EXPIRES,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => ARNSMESU_Listings_Expiry::META_EXPIRES,
					'value'   => (int) floor( time() / self::EXPIRY_STEP ) * self::EXPIRY_STEP,
					'compare' => '>',
					'type'    => 'UNSIGNED',
				),
			);
		}

		$conditions = array();
		if ( array() !== $meta ) {
			$conditions['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The visitor's filters; one indexed meta key per clause.
		}
		if ( array() !== $tax ) {
			$conditions['tax_query'] = array_merge( array( 'relation' => 'AND' ), $tax ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The visitor's term filters.
		}
		if ( '' !== $params['q'] ) {
			$words = preg_split( '/\s+/u', $params['q'], -1, PREG_SPLIT_NO_EMPTY );
			$conditions[ self::VAR_KEYWORD ] = array(
				'words' => array_slice( false !== $words ? $words : array(), 0, self::MAX_WORDS ),
				'ref'   => null !== $profile ? $profile['roles']['ref'] : '',
			);
		}
		return $conditions;
	}

	/**
	 * The meta clause of a field filter.
	 *
	 * @param array $filter Filter.
	 * @param mixed $value  Clean value.
	 * @return array|null
	 */
	private static function field_clause( array $filter, $value ) {
		$key  = $filter['key'];
		$type = $filter['field']['type'];
		switch ( $filter['mode'] ) {
			case 'range':
				$cast = 'DECIMAL(20,4)';
				if ( '' !== $value['min'] && '' !== $value['max'] ) {
					$range = array(
						'key'     => $key,
						'value'   => array( $value['min'], $value['max'] ),
						'compare' => 'BETWEEN',
						'type'    => $cast,
					);
				} else {
					$range = array(
						'key'     => $key,
						'value'   => '' !== $value['min'] ? $value['min'] : $value['max'],
						'compare' => '' !== $value['min'] ? '>=' : '<=',
						'type'    => $cast,
					);
				}
				// An empty value reads as 0: it may not pass "at most" or "from 0 or less".
				if ( '' === $value['min'] || (float) $value['min'] <= 0 ) {
					return array(
						'relation' => 'AND',
						$range,
						array(
							'key'     => $key,
							'value'   => '',
							'compare' => '!=',
						),
					);
				}
				return $range;
			case 'multi':
				if ( 'choices' === $type ) {
					return self::choices_clause( $key, $value );
				}
				return array(
					'key'     => $key,
					'value'   => $value,
					'compare' => 'IN',
				);
			case 'toggle':
				if ( 'toggle' === $type ) {
					return array(
						'key'   => $key,
						'value' => '1',
					);
				}
				return array(
					'key'     => $key,
					'value'   => '',
					'compare' => '!=',
				);
			case 'keyword':
				return array(
					'key'     => $key,
					'value'   => $value,
					'compare' => 'LIKE',
				);
		}
		if ( 'choices' === $type ) {
			return self::choices_clause( $key, array( $value ) );
		}
		if ( 'number' === $type ) {
			return array(
				'key'   => $key,
				'value' => $value,
				'type'  => 'DECIMAL(20,4)',
			);
		}
		return array(
			'key'   => $key,
			'value' => $value,
		);
	}

	/**
	 * Clause of a "Choices (many)" field (a serialized array): any of the values.
	 *
	 * @param string   $key    Meta key.
	 * @param string[] $values Values.
	 * @return array
	 */
	private static function choices_clause( $key, array $values ) {
		$clause = array( 'relation' => 'OR' );
		foreach ( $values as $value ) {
			// WP_Meta_Query wraps the value in % and escapes it for LIKE.
			$clause[] = array(
				'key'     => $key,
				'value'   => '"' . $value . '"',
				'compare' => 'LIKE',
			);
		}
		return $clause;
	}

	/**
	 * Clause of the state filter: "available" is a listing without a state.
	 *
	 * @param string[] $states Chosen states.
	 * @return array
	 */
	private static function state_clause( array $states ) {
		$named = array_values( array_diff( $states, array( 'available' ) ) );
		$none  = array(
			'key'     => ARNSMESU_Listings_Status::META_STATE,
			'compare' => 'NOT EXISTS',
		);
		$some  = array(
			'key'     => ARNSMESU_Listings_Status::META_STATE,
			'value'   => $named,
			'compare' => 'IN',
		);
		if ( array() === $named ) {
			return $none;
		}
		if ( ! in_array( 'available', $states, true ) ) {
			return $some;
		}
		return array(
			'relation' => 'OR',
			$some,
			$none,
		);
	}

	/**
	 * Runs a search.
	 *
	 * @param string $post_type Active listing type.
	 * @param array  $params    Search.
	 * @param int    $per_page  Results per page.
	 * @return WP_Query
	 */
	public static function run( $post_type, array $params, $per_page ) {
		return new WP_Query( self::args( $post_type, $params, $per_page ) );
	}

	/**
	 * IDs of the listings of a search that have coordinates, for the map (first page of
	 * $limit, in the search's order).
	 *
	 * @param string $post_type Active listing type.
	 * @param array  $params    Search.
	 * @param int    $limit     Most IDs.
	 * @return int[]
	 */
	public static function located_ids( $post_type, array $params, $limit = 200 ) {
		$profile = ARNSMESU_Listings::profile( $post_type );
		if ( null === $profile || '' === $profile['roles']['lat'] || '' === $profile['roles']['lng'] ) {
			return array();
		}
		$params['page'] = 1;
		$args           = self::args( $post_type, $params, self::PER_PAGE_MAX );
		$located        = array(
			'relation' => 'AND',
			array(
				'key'     => $profile['roles']['lat'],
				'value'   => '',
				'compare' => '!=',
			),
			array(
				'key'     => $profile['roles']['lng'],
				'value'   => '',
				'compare' => '!=',
			),
		);
		$args['meta_query']     = isset( $args['meta_query'] ) ? array( 'relation' => 'AND', $args['meta_query'], $located ) : $located; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only listings with coordinates.
		$args['posts_per_page'] = max( 1, (int) $limit );
		$args['fields']         = 'ids';
		$args['no_found_rows']  = true;
		$query                  = new WP_Query( $args );
		return array_map( 'intval', $query->posts );
	}

	/**
	 * The options of a select filter of a text or number field: the values of published
	 * listings (at most MAX_DISTINCT), cached until a post changes.
	 *
	 * @param string $post_type Post type.
	 * @param array  $filter    Filter.
	 * @return string[]
	 */
	public static function distinct_values( $post_type, array $filter ) {
		global $wpdb;
		$cache_key = 'distinct:' . md5( $post_type . '|' . $filter['key'] ) . ':' . wp_cache_get_last_changed( 'posts' );
		$values    = wp_cache_get( $cache_key, 'arnsmesu_listings' );
		if ( is_array( $values ) ) {
			return $values;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- One indexed lookup of the field's values; cached above.
		$values = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND p.post_status = 'publish' AND pm.meta_key = %s AND pm.meta_value <> '' LIMIT %d",
				$post_type,
				$filter['key'],
				self::MAX_DISTINCT
			)
		);
		$values = array_map( 'strval', (array) $values );
		if ( 'number' === $filter['field']['type'] ) {
			$values = array_values( array_filter( $values, 'is_numeric' ) );
			sort( $values, SORT_NUMERIC );
		} else {
			natcasesort( $values );
			$values = array_values( $values );
		}
		wp_cache_set( $cache_key, $values, 'arnsmesu_listings', HOUR_IN_SECONDS );
		return $values;
	}

	/* The archives' main query ------------------------------------------------------------ */

	/**
	 * The listing type of a query: its post type archive, or the archive of a taxonomy that
	 * belongs to one active type only; '' for any other query.
	 *
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public static function archive_type( $query ) {
		$types = ARNSMESU_Listings::types();
		if ( $query->is_post_type_archive() ) {
			$post_type = $query->get( 'post_type' );
			$post_type = is_array( $post_type ) && 1 === count( $post_type ) ? reset( $post_type ) : $post_type;
			return is_string( $post_type ) && isset( $types[ $post_type ] ) ? $post_type : '';
		}
		if ( ! $query->is_tax() ) {
			return '';
		}
		$found = '';
		foreach ( $query->tax_query instanceof WP_Tax_Query ? $query->tax_query->queries : array() as $clause ) {
			$object = is_array( $clause ) && isset( $clause['taxonomy'] ) ? get_taxonomy( $clause['taxonomy'] ) : false;
			if ( ! $object ) {
				continue;
			}
			$listing_types = array_values( array_intersect( (array) $object->object_type, array_keys( $types ) ) );
			if ( 1 !== count( $listing_types ) || ( '' !== $found && $found !== $listing_types[0] ) ) {
				return '';
			}
			$found = $listing_types[0];
		}
		return $found;
	}

	/**
	 * pre_get_posts: the visitor's filters and the listing order on the main query of a
	 * listing archive (front end only; the archive keeps its own paging).
	 *
	 * @param WP_Query $query Query.
	 * @return void
	 */
	public static function main_query( $query ) {
		if ( is_admin() || ! $query->is_main_query() || $query->is_feed() ) {
			return;
		}
		$post_type = self::archive_type( $query );
		if ( '' === $post_type ) {
			return;
		}
		$params = self::params( $post_type );
		$args   = self::args( $post_type, $params );
		foreach ( array( 'meta_query', 'tax_query' ) as $key ) {
			if ( ! isset( $args[ $key ] ) ) {
				continue;
			}
			$current = $query->get( $key );
			$query->set( $key, is_array( $current ) && array() !== $current ? array( 'relation' => 'AND', $current, $args[ $key ] ) : $args[ $key ] );
		}
		foreach ( array( self::VAR_KEYWORD, self::VAR_ORDER ) as $key ) {
			if ( isset( $args[ $key ] ) ) {
				$query->set( $key, $args[ $key ] );
			}
		}
	}

	/**
	 * posts_clauses: the keyword search and the listing order of a query that carries them.
	 *
	 * @param array    $clauses Clauses.
	 * @param WP_Query $query   Query.
	 * @return array
	 */
	public static function clauses( $clauses, $query ) {
		global $wpdb;
		$keyword = $query->get( self::VAR_KEYWORD );
		if ( is_array( $keyword ) && ! empty( $keyword['words'] ) ) {
			foreach ( $keyword['words'] as $word ) {
				$like   = '%' . $wpdb->esc_like( (string) $word ) . '%';
				$parts  = array(
					"{$wpdb->posts}.post_title LIKE %s",
					"{$wpdb->posts}.post_excerpt LIKE %s",
					"{$wpdb->posts}.post_content LIKE %s",
				);
				$values = array( $like, $like, $like );
				if ( ! empty( $keyword['ref'] ) ) {
					$parts[]  = "EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS arnsmesu_lst_ref WHERE arnsmesu_lst_ref.post_id = {$wpdb->posts}.ID AND arnsmesu_lst_ref.meta_key = %s AND arnsmesu_lst_ref.meta_value LIKE %s )";
					$values[] = (string) $keyword['ref'];
					$values[] = $like;
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The parts are fixed SQL with placeholders.
				$clauses['where'] .= $wpdb->prepare( ' AND ( ' . implode( ' OR ', $parts ) . ' )', $values );
			}
		}

		$order = $query->get( self::VAR_ORDER );
		if ( ! is_array( $order ) || empty( $order['sort'] ) ) {
			return $clauses;
		}
		$id = "{$wpdb->posts}.ID";
		if ( in_array( $order['sort'], array( 'price_asc', 'price_desc' ), true ) && ! empty( $order['price'] ) ) {
			$clauses['join']   .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS arnsmesu_lst_price ON ( arnsmesu_lst_price.post_id = {$id} AND arnsmesu_lst_price.meta_key = %s )", (string) $order['price'] );
			$direction          = 'price_asc' === $order['sort'] ? 'ASC' : 'DESC';
			$clauses['orderby'] = "( NULLIF( arnsmesu_lst_price.meta_value, '' ) IS NULL ) ASC, CAST( arnsmesu_lst_price.meta_value AS DECIMAL( 20, 4 ) ) {$direction}, {$id} DESC";
			return $clauses;
		}
		$clauses['join']   .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS arnsmesu_lst_rank ON ( arnsmesu_lst_rank.post_id = {$id} AND arnsmesu_lst_rank.meta_key = %s )", ARNSMESU_Listings::META_RANK );
		$clauses['join']   .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS arnsmesu_lst_sort ON ( arnsmesu_lst_sort.post_id = {$id} AND arnsmesu_lst_sort.meta_key = %s )", ARNSMESU_Listings::META_SORT );
		$clauses['orderby'] = "CAST( COALESCE( arnsmesu_lst_rank.meta_value, '0' ) AS SIGNED ) DESC, CAST( COALESCE( arnsmesu_lst_sort.meta_value, '0' ) AS UNSIGNED ) DESC, {$id} DESC";
		return $clauses;
	}
}
