<?php
/**
 * Listings (VDX-F-072 b, package LF4): careers mode — what makes a job open or closed, its
 * JobPosting structured data and the additions to the job feed.
 *
 * A job is a listing of an active type whose profile family is "job" (jb_job). It is open
 * while it is published, its state is not "filled" and neither its expiry (the module's
 * expiry closes it: status arnsmesu_expired) nor its "Apply By" date (role "deadline", the
 * end of that day in the site's time zone) has passed. Only open jobs take applications
 * (ARNSMESU_Listings_Applications) and print JobPosting.
 *
 * JobPosting (schema.org, Google job search): title, description (the content and the list
 * fields of the job), datePosted, validThrough (the earlier of the expiry and the deadline),
 * employmentType (from the slugs of the job type terms), hiringOrganization (the company
 * data of the site), jobLocation (city, region, postal code; the country of the company
 * data), jobLocationType TELECOMMUTE and applicantLocationRequirements for remote jobs (the
 * job's region; for a job without a place, the country of the company data, as Google needs
 * the country a fully remote job takes candidates from), baseSalary while the job shows its
 * pay, and directApply (whether the site's own form takes the applications; PZ2-ST12-04). It
 * joins the page's graph of the plugin's SEO
 * module (filter arnsmesu_schema_graph); when that graph is not printed (SEO output off,
 * another SEO plugin, ARN Contix), the module prints its own JSON-LD script after it in
 * wp_head, so the page has one JobPosting.
 *
 * Feed: WordPress's own feed of the job archive (/jobs/feed/) gets the closing date and the
 * place of each job in its item text.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Jobs {

	/** Profile family of job types. */
	const FAMILY = 'job';

	/** Taxonomy of the job types whose slugs give employmentType. */
	const JOB_TYPE_TAXONOMY = 'jb_job_type';

	/** Field with the region a remote job takes candidates from. */
	const REMOTE_REGION_FIELD = 'jb_remote_region';

	/** Yes/No field: whether a job shows its pay. */
	const SALARY_VISIBLE_FIELD = 'jb_salary_visible';

	/** Job type term slugs (letters only) => employmentType. Other slugs give OTHER. */
	const EMPLOYMENT_TYPES = array(
		'fulltime'   => 'FULL_TIME',
		'parttime'   => 'PART_TIME',
		'contract'   => 'CONTRACTOR',
		'contractor' => 'CONTRACTOR',
		'freelance'  => 'CONTRACTOR',
		'temporary'  => 'TEMPORARY',
		'temp'       => 'TEMPORARY',
		'seasonal'   => 'TEMPORARY',
		'intern'     => 'INTERN',
		'internship' => 'INTERN',
		'volunteer'  => 'VOLUNTEER',
		'perdiem'    => 'PER_DIEM',
	);

	/** Pay units JobPosting knows. */
	const SALARY_UNITS = array( 'HOUR', 'DAY', 'WEEK', 'MONTH', 'YEAR' );

	/** @var array<int,bool> Jobs whose JobPosting joined the page's graph in this request. */
	private static $in_graph = array();

	/**
	 * While the module runs (parts.php "active"): structured data and the feed.
	 *
	 * @return void
	 */
	public static function boot() {
		add_filter( 'arnsmesu_schema_graph', array( __CLASS__, 'schema_graph' ), 20, 2 );
		add_action( 'wp_head', array( __CLASS__, 'print_schema' ), 31 );
		add_filter( 'the_excerpt_rss', array( __CLASS__, 'feed_excerpt' ) );
		add_filter( 'the_content_feed', array( __CLASS__, 'feed_content' ) );
	}

	/* Open and closed ------------------------------------------------------------------- */

	/**
	 * Whether a post type is an active job type.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function is_job_type( $post_type ) {
		$profile = ARNSMESU_Listings::profile( (string) $post_type );
		return null !== $profile && self::FAMILY === $profile['family'];
	}

	/**
	 * The active job types.
	 *
	 * @return string[]
	 */
	public static function job_types() {
		$types = array();
		foreach ( ARNSMESU_Listings::types() as $post_type => $profile ) {
			if ( self::FAMILY === $profile['family'] ) {
				$types[] = (string) $post_type;
			}
		}
		return $types;
	}

	/**
	 * Whether a post is a job of an active job type.
	 *
	 * @param WP_Post|int $post Post or ID.
	 * @return bool
	 */
	public static function is_job( $post ) {
		$post = get_post( $post );
		return $post instanceof WP_Post && self::is_job_type( $post->post_type );
	}

	/**
	 * Whether the position of a job is filled.
	 *
	 * @param int $post_id Job ID.
	 * @return bool
	 */
	public static function is_filled( $post_id ) {
		return 'filled' === ARNSMESU_Listings_Status::state( (int) $post_id );
	}

	/**
	 * The end of the "Apply By" day of a job in the site's time zone.
	 *
	 * @param int $post_id Job ID.
	 * @return int Timestamp; 0 without a date.
	 */
	public static function deadline( $post_id ) {
		$date = (string) ARNSMESU_Listings::field( (int) $post_id, 'deadline' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return 0;
		}
		$end = DateTime::createFromFormat( 'Y-m-d H:i:s', $date . ' 23:59:59', wp_timezone() );
		return $end ? (int) $end->getTimestamp() : 0;
	}

	/**
	 * When a job stops taking applications: the earlier of its expiry and its deadline.
	 *
	 * @param int $post_id Job ID.
	 * @return int Timestamp; 0 when it has neither.
	 */
	public static function closes_at( $post_id ) {
		$times = array_filter(
			array(
				ARNSMESU_Listings_Expiry::expires( (int) $post_id ),
				self::deadline( (int) $post_id ),
			)
		);
		return array() !== $times ? (int) min( $times ) : 0;
	}

	/**
	 * Whether a job takes applications now: published, not filled, not past its expiry or
	 * deadline.
	 *
	 * @param WP_Post|int $post Job or ID.
	 * @return bool
	 */
	public static function is_open( $post ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || ! self::is_job_type( $post->post_type ) || self::is_filled( $post->ID ) ) {
			return false;
		}
		$closes = self::closes_at( $post->ID );
		return 0 === $closes || $closes > time();
	}

	/* JobPosting ------------------------------------------------------------------------- */

	/**
	 * The JobPosting node of an open job.
	 *
	 * @param WP_Post|int $post Job or ID.
	 * @return array|null Null when the job is not open.
	 */
	public static function posting( $post ) {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post || ! self::is_open( $post ) || post_password_required( $post ) ) {
			return null;
		}
		$url     = (string) get_permalink( $post );
		$closes  = self::closes_at( $post->ID );
		$posting = array(
			'@type'              => 'JobPosting',
			'@id'                => $url . '#jobposting',
			'url'                => $url,
			'title'              => self::plain( get_the_title( $post ) ),
			'description'        => self::description( $post ),
			'datePosted'         => (string) get_the_date( DATE_W3C, $post ),
			'validThrough'       => $closes > 0 ? (string) wp_date( DATE_W3C, $closes ) : '',
			'employmentType'     => self::employment_type( $post ),
			'hiringOrganization' => self::organization(),
		);
		$external               = ARNSMESU_Listings_Applications::external( $post->ID );
		$posting['directApply'] = '' === $external['url'] && '' === $external['email'];
		$place                  = self::place( $post->ID );
		if ( null !== $place ) {
			$posting['jobLocation'] = $place;
		}
		if ( 'remote' === (string) ARNSMESU_Listings::field( $post->ID, 'workplace' ) ) {
			$posting['jobLocationType'] = 'TELECOMMUTE';
			$region                     = self::own_field( $post, self::REMOTE_REGION_FIELD );
			if ( '' === $region && null === $place ) {
				$region = self::first_setting( ARNSMESU_Admin::get_settings(), array( 'organization_country' ) );
			}
			if ( '' !== $region ) {
				$posting['applicantLocationRequirements'] = array(
					'@type' => 'Country',
					'name'  => $region,
				);
			}
		}
		$salary = self::salary( $post );
		if ( null !== $salary ) {
			$posting['baseSalary'] = $salary;
		}
		$posting = array_filter(
			$posting,
			static function ( $value ) {
				return '' !== $value && array() !== $value;
			}
		);

		/**
		 * The JobPosting node of a job.
		 *
		 * @param array   $posting JobPosting.
		 * @param WP_Post $post    Job.
		 */
		return apply_filters( 'arnsmesu/listings/job_posting', $posting, $post );
	}

	/**
	 * The description: the job's text and its list fields (responsibilities, requirements,
	 * benefits …) as HTML with a few tags, no shortcodes.
	 *
	 * @param WP_Post $post Job.
	 * @return string
	 */
	private static function description( WP_Post $post ) {
		$allowed = array(
			'p'      => array(),
			'br'     => array(),
			'ul'     => array(),
			'ol'     => array(),
			'li'     => array(),
			'strong' => array(),
			'em'     => array(),
			'b'      => array(),
			'i'      => array(),
			'h2'     => array(),
			'h3'     => array(),
			'h4'     => array(),
		);
		$html       = trim( wpautop( wp_kses( strip_shortcodes( (string) $post->post_content ), $allowed ) ) );
		$definition = ARNSMESU_Listings::definition( $post->post_type );
		$fields     = null !== $definition ? $definition['fields'] : array();
		foreach ( $fields as $key => $field ) {
			if ( 'lines' !== $field['type'] ) {
				continue;
			}
			$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ARNSMESU_Listings_Fields::get( $post->ID, $key ) ) ) );
			if ( array() === $lines ) {
				continue;
			}
			$html .= '<p><strong>' . esc_html( $field['label'] ) . '</strong></p><ul>';
			foreach ( $lines as $line ) {
				$html .= '<li>' . esc_html( $line ) . '</li>';
			}
			$html .= '</ul>';
		}
		return '' !== $html ? $html : esc_html( self::plain( get_the_title( $post ) ) );
	}

	/**
	 * employmentType from the slugs of the job's job type terms.
	 *
	 * @param WP_Post $post Job.
	 * @return string|string[] '' without terms.
	 */
	private static function employment_type( WP_Post $post ) {
		if ( ! is_object_in_taxonomy( $post->post_type, self::JOB_TYPE_TAXONOMY ) ) {
			return '';
		}
		$terms = get_the_terms( $post, self::JOB_TYPE_TAXONOMY );
		$types = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$slug    = preg_replace( '/[^a-z]/', '', strtolower( rawurldecode( (string) $term->slug ) ) );
			$types[] = isset( self::EMPLOYMENT_TYPES[ $slug ] ) ? self::EMPLOYMENT_TYPES[ $slug ] : 'OTHER';
		}
		$types = array_values( array_unique( $types ) );
		if ( array() === $types ) {
			return '';
		}
		return 1 === count( $types ) ? $types[0] : $types;
	}

	/**
	 * hiringOrganization: the organization or company of the site's settings, else the site.
	 *
	 * @return array
	 */
	private static function organization() {
		$settings = ARNSMESU_Admin::get_settings();
		$name     = self::first_setting( $settings, array( 'organization_name', 'global_company_name', 'global_site_name' ) );
		$url      = self::first_setting( $settings, array( 'organization_url', 'global_site_url' ) );
		$logo     = self::first_setting( $settings, array( 'organization_logo', 'global_company_logo' ) );
		$node     = array(
			'@type'  => 'Organization',
			'name'   => '' !== $name ? $name : self::plain( (string) get_bloginfo( 'name' ) ),
			'sameAs' => '' !== $url ? $url : home_url( '/' ),
		);
		if ( '' !== $logo ) {
			$node['logo'] = $logo;
		}
		return $node;
	}

	/**
	 * jobLocation: a Place with the city, region and postal code of the job and the country
	 * of the company data; null without any of the job's parts.
	 *
	 * @param int $post_id Job ID.
	 * @return array|null
	 */
	private static function place( $post_id ) {
		$address = array_filter(
			array(
				'addressLocality' => self::plain( (string) ARNSMESU_Listings::field( $post_id, 'city' ) ),
				'addressRegion'   => self::plain( (string) ARNSMESU_Listings::field( $post_id, 'region' ) ),
				'postalCode'      => self::plain( (string) ARNSMESU_Listings::field( $post_id, 'postal' ) ),
			)
		);
		if ( array() === $address ) {
			return null;
		}
		$country = self::first_setting( ARNSMESU_Admin::get_settings(), array( 'organization_country' ) );
		if ( '' !== $country ) {
			$address['addressCountry'] = $country;
		}
		return array(
			'@type'   => 'Place',
			'address' => array( '@type' => 'PostalAddress' ) + $address,
		);
	}

	/**
	 * baseSalary while the job shows its pay: the range (or one amount) per unit in the
	 * module's currency.
	 *
	 * @param WP_Post $post Job.
	 * @return array|null
	 */
	private static function salary( WP_Post $post ) {
		$definition = ARNSMESU_Listings::definition( $post->post_type );
		if ( null !== $definition && isset( $definition['fields'][ self::SALARY_VISIBLE_FIELD ] ) && '1' !== (string) ARNSMESU_Listings_Fields::get( $post->ID, self::SALARY_VISIBLE_FIELD ) ) {
			return null;
		}
		$min = (string) ARNSMESU_Listings::field( $post->ID, 'salary_min' );
		$max = (string) ARNSMESU_Listings::field( $post->ID, 'salary_max' );
		if ( ! is_numeric( $min ) && ! is_numeric( $max ) ) {
			return null;
		}
		$value = array( '@type' => 'QuantitativeValue' );
		if ( is_numeric( $min ) && is_numeric( $max ) && (float) $max > (float) $min ) {
			$value['minValue'] = (float) $min;
			$value['maxValue'] = (float) $max;
		} else {
			$value['value'] = (float) ( is_numeric( $min ) ? $min : $max );
		}
		$unit = strtoupper( (string) ARNSMESU_Listings::field( $post->ID, 'salary_unit' ) );
		if ( in_array( $unit, self::SALARY_UNITS, true ) ) {
			$value['unitText'] = $unit;
		}
		return array(
			'@type'    => 'MonetaryAmount',
			'currency' => ARNSMESU_Listings::currency(),
			'value'    => $value,
		);
	}

	/**
	 * arnsmesu_schema_graph (the SEO module's graph in wp_head): the JobPosting of the job
	 * being shown.
	 *
	 * @param array $data    array( '@context', '@graph' ).
	 * @param int   $post_id Post of the page.
	 * @return array
	 */
	public static function schema_graph( $data, $post_id ) {
		if ( ! is_array( $data ) || ! isset( $data['@graph'] ) || ! is_array( $data['@graph'] ) || ! is_singular() || (int) $post_id !== (int) get_queried_object_id() ) {
			return $data;
		}
		$posting = self::posting( (int) $post_id );
		if ( null === $posting ) {
			return $data;
		}
		$data['@graph'][]                  = $posting;
		self::$in_graph[ (int) $post_id ] = true;
		return $data;
	}

	/**
	 * wp_head (priority 31, after the SEO module's graph): the job's own JSON-LD script when
	 * the graph did not take the JobPosting.
	 *
	 * @return void
	 */
	public static function print_schema() {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( isset( self::$in_graph[ $post_id ] ) ) {
			return;
		}
		$posting = self::posting( $post_id );
		if ( null === $posting ) {
			return;
		}
		$json = wp_json_encode( array( '@context' => 'https://schema.org' ) + $posting, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
		if ( false === $json ) {
			return;
		}
		// JSON_HEX_TAG escapes "<" and ">"; "</" is escaped once more as a second guard.
		echo '<script type="application/ld+json">' . str_replace( '</', '<\/', $json ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with <, > and & escaped.
	}

	/* Feed ----------------------------------------------------------------------------- */

	/**
	 * The closing date and the place of the job of the feed item being printed.
	 *
	 * @return string[] Plain text lines; none for other posts.
	 */
	private static function feed_lines() {
		$post = get_post();
		if ( ! is_feed() || ! $post instanceof WP_Post || ! self::is_job_type( $post->post_type ) ) {
			return array();
		}
		$lines  = array();
		$closes = self::closes_at( $post->ID );
		if ( $closes > 0 ) {
			/* translators: %s: date. */
			$lines[] = sprintf( __( 'Open until: %s', 'arn-smart-site-utilities-for-elementor' ), wp_date( (string) get_option( 'date_format' ), $closes ) );
		}
		$place = ARNSMESU_Listings_Render::location_text( $post->ID );
		if ( '' === $place && 'remote' === (string) ARNSMESU_Listings::field( $post->ID, 'workplace' ) ) {
			$place = __( 'Remote', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( '' !== $place ) {
			/* translators: %s: city, region or "Remote". */
			$lines[] = sprintf( __( 'Location: %s', 'arn-smart-site-utilities-for-elementor' ), $place );
		}
		return $lines;
	}

	/**
	 * the_excerpt_rss: the item's short text with the closing date and the place.
	 *
	 * @param string $excerpt Text of the item.
	 * @return string
	 */
	public static function feed_excerpt( $excerpt ) {
		$lines = self::feed_lines();
		if ( array() === $lines ) {
			return $excerpt;
		}
		return trim( (string) $excerpt . ' ' . esc_html( implode( ' · ', $lines ) ) );
	}

	/**
	 * the_content_feed: the item's full text with the closing date and the place.
	 *
	 * @param string $content HTML of the item.
	 * @return string
	 */
	public static function feed_content( $content ) {
		$lines = self::feed_lines();
		if ( array() === $lines ) {
			return $content;
		}
		$html = '';
		foreach ( $lines as $line ) {
			$html .= '<p>' . esc_html( $line ) . '</p>';
		}
		return (string) $content . $html;
	}

	/* Helpers ---------------------------------------------------------------------------- */

	/**
	 * The value of a field of the type's definition that has no role ('' when the type has
	 * no such field).
	 *
	 * @param WP_Post $post Job.
	 * @param string  $key  Field key.
	 * @return string
	 */
	private static function own_field( WP_Post $post, $key ) {
		$definition = ARNSMESU_Listings::definition( $post->post_type );
		if ( null === $definition || ! isset( $definition['fields'][ $key ] ) ) {
			return '';
		}
		return self::plain( (string) ARNSMESU_Listings_Fields::get( $post->ID, $key ) );
	}

	/**
	 * The first non-empty setting of a list.
	 *
	 * @param array    $settings Plugin settings.
	 * @param string[] $keys     Keys, in order.
	 * @return string
	 */
	private static function first_setting( array $settings, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) && '' !== trim( (string) $settings[ $key ] ) ) {
				return trim( (string) $settings[ $key ] );
			}
		}
		return '';
	}

	/**
	 * Plain text from a stored or titled text (entities decoded, tags removed).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
	}
}
