<?php
/**
 * Listings CSV import (VDX-F-074): from a CSV row to a new listing of one listing type.
 *
 * The import's mapping says which target each column fills:
 *
 *   listing       import_id (required, the row's stable key), listing_type (rows of another
 *                 type are left out), post_title (required), post_content, post_excerpt,
 *                 post_name, post_status, post_date, post_author (user name or e-mail of an
 *                 existing user; otherwise the owner chosen for the import, no account is
 *                 made), expires, state (sold, rented …), old_url (a 301 redirect from the
 *                 old address), featured_image, gallery (the profile's photos field)
 *   tax:<key>     a taxonomy of the type ("Parent > Child" paths, "|" between paths)
 *   field:<key>   a field of the type, cleaned by its field type
 *
 * build() turns a row into a record and lists its problems (row number, column, code;
 * never the value) without writing anything. write() makes a NEW listing of a record; an
 * import never changes a listing, term or attachment that is already there. A listing keeps
 * the key of its row (KEY_META "csv:<import ID>"), so the same file imported again makes no
 * second copy. Images an attachment of this site already holds are linked at once; remote
 * ones wait in MEDIA_META for the image step of the import (ARNSMESU_Listings_Import_Media).
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Import_Records {

	/** Post meta: the row's stable key, "csv:<import ID>". */
	const KEY_META = '_arnsmesu_lst_import_key';

	/** Post meta: the images of a new listing that wait for the image step. */
	const MEDIA_META = '_arnsmesu_lst_import_media';

	/** Post meta: MD5 of the old address (path, and query when it had one) that redirects here. */
	const OLD_PATH_META = '_arnsmesu_lst_old_path';

	/** Longest import ID kept in the key. */
	const KEY_MAX = 120;

	/** Targets that are not fields or taxonomies. */
	const CORE = array(
		'import_id',
		'listing_type',
		'post_title',
		'post_content',
		'post_excerpt',
		'post_name',
		'post_status',
		'post_date',
		'post_author',
		'expires',
		'state',
		'old_url',
		'featured_image',
		'gallery',
	);

	/** Values of the listing_type column => post type. */
	const LISTING_TYPES = array(
		'classified'  => 'cl_listing',
		'classifieds' => 'cl_listing',
		'real_estate' => 're_property',
		'property'    => 're_property',
		'agent'       => 're_agent',
		'project'     => 're_project',
		'unit'        => 're_unit',
		'work'        => 're_work',
		'vehicle'     => 'av_vehicle',
		'service'     => 'sv_service',
		'job'         => 'jb_job',
	);

	/** Field types a column can fill (a "file" field takes no CSV value). */
	const FIELD_TYPES = array( 'text', 'textarea', 'rich', 'number', 'url', 'email', 'phone', 'date', 'choice', 'choices', 'toggle', 'image', 'gallery', 'relation', 'lines' );

	/** @var array Terms found in this request: "<taxonomy>|<parent>|<name>" => term ID. */
	private static $terms = array();

	/** @var array Users found in this request: name or e-mail => user ID (0: none). */
	private static $users = array();

	/* Targets ------------------------------------------------------------------------------- */

	/**
	 * The targets of a listing type, grouped for the mapping screen.
	 *
	 * @param string $post_type Post type.
	 * @return array<string,array<string,string>> Group label => target => label.
	 */
	public static function targets( $post_type ) {
		$definition = ARNSMESU_Listings::definition( (string) $post_type );
		$profile    = ARNSMESU_Listings::profile( (string) $post_type );
		if ( null === $definition || null === $profile ) {
			return array();
		}
		$supports = $definition['post_type']['supports'];

		$listing = array(
			'import_id'    => __( 'Import ID (unique in the file)', 'arn-smart-site-utilities-for-elementor' ),
			'listing_type' => __( 'Listing type (rows of other types are left out)', 'arn-smart-site-utilities-for-elementor' ),
			'post_title'   => __( 'Title', 'arn-smart-site-utilities-for-elementor' ),
		);
		if ( in_array( 'editor', $supports, true ) ) {
			$listing['post_content'] = __( 'Description', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( in_array( 'excerpt', $supports, true ) ) {
			$listing['post_excerpt'] = __( 'Excerpt', 'arn-smart-site-utilities-for-elementor' );
		}
		$listing['post_name']   = __( 'Slug', 'arn-smart-site-utilities-for-elementor' );
		$listing['post_status'] = __( 'Status', 'arn-smart-site-utilities-for-elementor' );
		$listing['post_date']   = __( 'Publish date', 'arn-smart-site-utilities-for-elementor' );
		$listing['post_author'] = __( 'Owner (user name or e-mail)', 'arn-smart-site-utilities-for-elementor' );
		$listing['expires']     = __( 'Expiry date', 'arn-smart-site-utilities-for-elementor' );
		if ( array() !== $profile['states'] ) {
			$listing['state'] = __( 'Listing state (sold, rented …)', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( ! empty( $definition['post_type']['public'] ) ) {
			$listing['old_url'] = __( 'Old address (301 redirect)', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( in_array( 'thumbnail', $supports, true ) ) {
			$listing['featured_image'] = __( 'Featured image', 'arn-smart-site-utilities-for-elementor' );
		}
		$gallery = self::gallery_key( $post_type );
		if ( '' !== $gallery ) {
			$listing['gallery'] = __( 'Photos', 'arn-smart-site-utilities-for-elementor' );
		}
		$groups = array(
			__( 'Listing', 'arn-smart-site-utilities-for-elementor' ) => $listing,
		);

		$taxonomies = array();
		foreach ( $definition['taxonomies'] as $taxonomy => $taxonomy_definition ) {
			/* translators: 1: taxonomy name, 2: taxonomy key. */
			$taxonomies[ 'tax:' . $taxonomy ] = sprintf( __( '%1$s (%2$s)', 'arn-smart-site-utilities-for-elementor' ), $taxonomy_definition['plural'], $taxonomy );
		}
		if ( $taxonomies ) {
			$groups[ __( 'Taxonomies', 'arn-smart-site-utilities-for-elementor' ) ] = $taxonomies;
		}

		$fields = array();
		foreach ( $definition['fields'] as $key => $field ) {
			if ( $key === $gallery || ! in_array( $field['type'], self::FIELD_TYPES, true ) ) {
				continue;
			}
			/* translators: 1: field label, 2: field key. */
			$fields[ 'field:' . $key ] = sprintf( __( '%1$s (%2$s)', 'arn-smart-site-utilities-for-elementor' ), $field['label'], $key );
		}
		if ( $fields ) {
			$groups[ __( 'Fields', 'arn-smart-site-utilities-for-elementor' ) ] = $fields;
		}

		return $groups;
	}

	/**
	 * Every target of a listing type, without groups.
	 *
	 * @param string $post_type Post type.
	 * @return array<string,string> Target => label.
	 */
	public static function target_list( $post_type ) {
		$all = array();
		foreach ( self::targets( $post_type ) as $targets ) {
			$all = array_merge( $all, $targets );
		}

		return $all;
	}

	/**
	 * The key of the field that holds a type's photos (the profile's gallery role), when it
	 * is a gallery field.
	 *
	 * @param string $post_type Post type.
	 * @return string '' when the type has none.
	 */
	public static function gallery_key( $post_type ) {
		$field = self::role_field( $post_type, 'gallery' );

		return null !== $field && 'gallery' === $field['type'] ? $field['key'] : '';
	}

	/**
	 * The field that plays a role in the profile of a type, with its key.
	 *
	 * @param string $post_type Post type.
	 * @param string $role      Role.
	 * @return array|null
	 */
	private static function role_field( $post_type, $role ) {
		$profile = ARNSMESU_Listings::profile( (string) $post_type );
		$key     = null !== $profile && isset( $profile['roles'][ $role ] ) ? (string) $profile['roles'][ $role ] : '';
		$field   = '' !== $key ? ARNSMESU_Listings_Fields::definition( $post_type, $key ) : null;
		if ( null === $field ) {
			return null;
		}
		$field['key'] = $key;

		return $field;
	}

	/* Automatic mapping ------------------------------------------------------------------- */

	/**
	 * Targets for columns from their names: the names of the listing CSV template, field and
	 * taxonomy keys ("field:<key>" and "tax:<key>" too), role names (price, latitude, city …),
	 * taxonomy names (categories, locations, tags, make …) and a field whose key ends with
	 * the column name after a type prefix (vehicle_fuel → av_fuel). Each target goes to the
	 * first column that fits; the others are skipped.
	 *
	 * @param string[] $columns   Column names.
	 * @param string   $post_type Post type.
	 * @return array<string,string> Column => target ('skip' when none fits).
	 */
	public static function auto_map( array $columns, $post_type ) {
		$aliases = array(
			'import_id'      => array( 'import_id', 'id', 'external_id' ),
			'listing_type'   => array( 'listing_type' ),
			'post_title'     => array( 'title', 'post_title', 'name' ),
			'post_content'   => array( 'content', 'post_content', 'description' ),
			'post_excerpt'   => array( 'excerpt', 'post_excerpt', 'summary' ),
			'post_name'      => array( 'slug', 'post_name' ),
			'post_status'    => array( 'status', 'post_status' ),
			'post_date'      => array( 'date', 'post_date', 'published', 'date_posted' ),
			'post_author'    => array( 'author', 'post_author', 'owner' ),
			'expires'        => array( 'expires', 'expiry', 'expiry_date', 'expiration', 'expires_at' ),
			'state'          => array( 'listing_state', 'availability' ),
			'old_url'        => array( 'old_url', 'url', 'permalink', 'link' ),
			'featured_image' => array( 'featured_image', 'image', 'thumbnail', 'main_image' ),
			'gallery'        => array( 'gallery', 'images', 'photos' ),
		);
		$roles   = array(
			'price'        => array( 'price' ),
			'old_price'    => array( 'old_price' ),
			'price_period' => array( 'price_period' ),
			'lat'          => array( 'latitude', 'lat' ),
			'lng'          => array( 'longitude', 'lng', 'lon', 'long' ),
			'address'      => array( 'address', 'street' ),
			'city'         => array( 'city' ),
			'region'       => array( 'region', 'county', 'province' ),
			'postal'       => array( 'postal_code', 'postal', 'zip', 'zipcode', 'postcode' ),
			'video'        => array( 'video_url', 'video' ),
			'tour'         => array( 're_virtual_tour_url', 'virtual_tour_url', 'tour_url' ),
			'phone'        => array( 'contact_phone', 'phone' ),
			'email'        => array( 'contact_email', 'email' ),
			'ref'          => array( 'ref', 'reference', 'stock_number', 'vehicle_stock_number' ),
			'deadline'     => array( 'deadline', 'job_deadline', 'closing_date' ),
			'salary_min'   => array( 'job_salary_min', 'salary_min' ),
			'salary_max'   => array( 'job_salary_max', 'salary_max' ),
			'salary_unit'  => array( 'job_salary_unit', 'salary_unit' ),
			'workplace'    => array( 'job_remote', 'workplace', 'remote' ),
			'year'         => array( 'vehicle_year', 'year' ),
			'mileage'      => array( 'vehicle_mileage', 'mileage' ),
		);
		$valid   = self::target_list( $post_type );
		$map     = array();
		$used    = array();
		foreach ( $columns as $column ) {
			$column = (string) $column;
			$name   = ARNSMESU_Listings_Import_Csv::key( $column );
			$target = '';
			foreach ( $aliases as $core => $names ) {
				if ( in_array( $name, $names, true ) ) {
					$target = $core;
					break;
				}
			}
			if ( '' === $target ) {
				$plain = (string) preg_replace( '/^(field|tax):/', '', $name );
				if ( isset( $valid[ 'field:' . $plain ] ) ) {
					$target = 'field:' . $plain;
				} elseif ( isset( $valid[ 'tax:' . $plain ] ) ) {
					$target = 'tax:' . $plain;
				}
			}
			if ( '' === $target ) {
				foreach ( $roles as $role => $names ) {
					$field = in_array( $name, $names, true ) ? self::role_field( $post_type, $role ) : null;
					if ( null !== $field ) {
						$target = 'field:' . $field['key'];
						break;
					}
				}
			}
			if ( '' === $target ) {
				$target = self::taxonomy_by_name( $name, $post_type );
			}
			if ( '' === $target ) {
				$target = self::field_by_suffix( $name, $post_type );
			}
			if ( '' === $target || ! isset( $valid[ $target ] ) || isset( $used[ $target ] ) ) {
				$target = 'skip';
			} else {
				$used[ $target ] = true;
			}
			$map[ $column ] = $target;
		}

		return $map;
	}

	/**
	 * A taxonomy for the names of the template: "categories" (the type's main hierarchical
	 * taxonomy), "locations", "tags" and "features", the make of "vehicle_make_model", the
	 * job type of "job_employment_type", the body of "vehicle_body_type" …
	 *
	 * @param string $name      Column name (key()).
	 * @param string $post_type Post type.
	 * @return string 'tax:<key>' or ''.
	 */
	private static function taxonomy_by_name( $name, $post_type ) {
		$definition = ARNSMESU_Listings::definition( $post_type );
		$profile    = ARNSMESU_Listings::profile( $post_type );
		$taxonomies = null !== $definition ? $definition['taxonomies'] : array();
		$make       = null !== $profile ? (string) $profile['roles']['make_tax'] : '';

		if ( in_array( $name, array( 'categories', 'category' ), true ) ) {
			foreach ( $taxonomies as $taxonomy => $taxonomy_definition ) {
				if ( $taxonomy !== $make && ! empty( $taxonomy_definition['hierarchical'] ) && preg_match( '/(category|_type|department)$/', $taxonomy ) ) {
					return 'tax:' . $taxonomy;
				}
			}
			return '';
		}
		if ( in_array( $name, array( 'vehicle_make_model', 'make_model', 'make' ), true ) ) {
			return '' !== $make && isset( $taxonomies[ $make ] ) ? 'tax:' . $make : '';
		}
		$endings = array(
			'locations'           => '/location$/',
			'location'            => '/location$/',
			'tags'                => '/(tag|feature)$/',
			'features'            => '/(feature|amenity)$/',
			'job_employment_type' => '/job_type$/',
			'employment_type'     => '/job_type$/',
			'job_type'            => '/job_type$/',
			'department'          => '/department$/',
			'vehicle_body_type'   => '/body$/',
			'body_type'           => '/body$/',
		);
		if ( ! isset( $endings[ $name ] ) ) {
			return '';
		}
		foreach ( array_keys( $taxonomies ) as $taxonomy ) {
			if ( preg_match( $endings[ $name ], $taxonomy ) ) {
				return 'tax:' . $taxonomy;
			}
		}

		return '';
	}

	/**
	 * A field whose key is the column name or ends with "_<name without a type prefix>", when
	 * exactly one field of the type fits.
	 *
	 * @param string $name      Column name (key()).
	 * @param string $post_type Post type.
	 * @return string 'field:<key>' or ''.
	 */
	private static function field_by_suffix( $name, $post_type ) {
		$definition = ARNSMESU_Listings::definition( $post_type );
		$suffix     = (string) preg_replace( '/^(re|vehicle|job|boat|listing|av|cl|jb|sv)_/', '', $name );
		if ( null === $definition || '' === $suffix ) {
			return '';
		}
		$found = array();
		foreach ( array_keys( $definition['fields'] ) as $key ) {
			$key = (string) $key;
			if ( $key === $suffix || '_' . $suffix === substr( $key, -strlen( $suffix ) - 1 ) ) {
				$found[] = $key;
			}
		}

		return 1 === count( $found ) ? 'field:' . $found[0] : '';
	}

	/* Options -------------------------------------------------------------------------------- */

	/**
	 * The options of an import with their defaults.
	 *
	 * @param array $run Import (ARNSMESU_Listings_Import::run()).
	 * @return array status, owner, create_terms, images, first_as_featured, redirects,
	 *               decimal_comma, no_expiry (profile | never), limits.
	 */
	public static function options( array $run ) {
		$options = isset( $run['options'] ) && is_array( $run['options'] ) ? $run['options'] : array();
		$options = array_merge(
			array(
				'status'            => 'draft',
				'owner'             => isset( $run['user_id'] ) ? (int) $run['user_id'] : 0,
				'create_terms'      => 1,
				'images'            => 1,
				'first_as_featured' => 1,
				'redirects'         => 1,
				'decimal_comma'     => 0,
				'no_expiry'         => 'profile',
				'limits'            => array(),
			),
			$options
		);

		$options['limits'] = ARNSMESU_Listings_Import_Media::sanitize_limits( is_array( $options['limits'] ) ? $options['limits'] : array() );

		return $options;
	}

	/* Rows to records ------------------------------------------------------------------------ */

	/**
	 * Turns a CSV row into a record (reads only; nothing is written).
	 *
	 * @param array $run Import: post_type, mapping, options, user_id.
	 * @param array $row line, values (column => text).
	 * @return array record (null when the row is left out), skip ('' or other_type,
	 *               missing_key, missing_title), problems (list of array( column, code )).
	 */
	public static function build( array $run, array $row ) {
		$post_type = (string) $run['post_type'];
		$profile   = ARNSMESU_Listings::profile( $post_type );
		$options   = self::options( $run );
		$mapping   = isset( $run['mapping'] ) && is_array( $run['mapping'] ) ? $run['mapping'] : array();
		$values    = isset( $row['values'] ) && is_array( $row['values'] ) ? $row['values'] : array();
		$problems  = array();
		$record    = array(
			'key'           => '',
			'line'          => isset( $row['line'] ) ? (int) $row['line'] : 0,
			'post'          => array(),
			'author'        => 0,
			'owner_missing' => false,
			'fields'        => array(),
			'terms'         => array(),
			'images'        => array(
				'featured' => null,
				'gallery'  => array(),
				'fields'   => array(),
			),
			'expires'       => null,
			'state'         => null,
			'old_path'      => '',
		);
		if ( null === $profile ) {
			return array(
				'record'   => null,
				'skip'     => 'other_type',
				'problems' => array(),
			);
		}

		// Rows of another listing type are left out before any value is read.
		$type_column = array_search( 'listing_type', $mapping, true );
		$type        = false !== $type_column && isset( $values[ $type_column ] ) ? trim( (string) $values[ $type_column ] ) : '';
		if ( '' !== $type && ! self::type_matches( $post_type, $type ) ) {
			return array(
				'record'   => null,
				'skip'     => 'other_type',
				'problems' => array(),
			);
		}
		$key_column = array_search( 'import_id', $mapping, true );
		$import_id  = false !== $key_column && isset( $values[ $key_column ] ) ? sanitize_text_field( (string) $values[ $key_column ] ) : '';
		if ( '' === $import_id ) {
			return array(
				'record'   => null,
				'skip'     => 'missing_key',
				'problems' => array( array( false !== $key_column ? (string) $key_column : 'import_id', 'missing_key' ) ),
			);
		}
		$record['key'] = 'csv:' . mb_substr( $import_id, 0, self::KEY_MAX );

		foreach ( $mapping as $column => $target ) {
			$raw = isset( $values[ $column ] ) ? trim( (string) $values[ $column ] ) : '';
			if ( in_array( $target, array( 'skip', 'import_id', 'listing_type' ), true ) || '' === $raw ) {
				continue;
			}
			$code = self::apply( $record, $post_type, $profile, (string) $target, $raw, $options );
			if ( '' !== $code ) {
				$problems[] = array( (string) $column, $code );
			}
		}
		if ( ! isset( $record['post']['post_title'] ) || '' === $record['post']['post_title'] ) {
			return array(
				'record'   => null,
				'skip'     => 'missing_title',
				'problems' => array( array( self::column_of( $mapping, 'post_title' ), 'missing_title' ) ),
			);
		}
		self::limit_images( $record, (int) $options['limits']['per_listing'], $problems );

		return array(
			'record'   => $record,
			'skip'     => '',
			'problems' => $problems,
		);
	}

	/**
	 * The column mapped to a target.
	 *
	 * @param array  $mapping Column => target.
	 * @param string $target  Target.
	 * @return string The column; the target itself when no column has it.
	 */
	private static function column_of( array $mapping, $target ) {
		$column = array_search( $target, $mapping, true );

		return false !== $column ? (string) $column : $target;
	}

	/**
	 * Puts one mapped cell into a record.
	 *
	 * @param array  $record    Record.
	 * @param string $post_type Post type.
	 * @param array  $profile   Profile of the type.
	 * @param string $target    Target.
	 * @param string $raw       Cell (not empty).
	 * @param array  $options   Import options.
	 * @return string Problem code; '' when the value was taken.
	 */
	private static function apply( array &$record, $post_type, array $profile, $target, $raw, array $options ) {
		switch ( $target ) {
			case 'post_title':
				$title = sanitize_text_field( $raw );
				if ( '' === $title ) {
					return 'missing_title';
				}
				$record['post']['post_title'] = mb_substr( $title, 0, 255 );
				return '';
			case 'post_content':
				$record['post']['post_content'] = ARNSMESU_Listings_Fields::inert_shortcodes( wp_kses_post( $raw ) );
				return '';
			case 'post_excerpt':
				$record['post']['post_excerpt'] = sanitize_textarea_field( $raw );
				return '';
			case 'post_name':
				$slug = sanitize_title( $raw );
				if ( '' === $slug ) {
					return 'slug';
				}
				$record['post']['post_name'] = $slug;
				return '';
			case 'post_status':
				$status = self::status( $raw );
				if ( null === $status ) {
					return 'status';
				}
				$record['post']['post_status'] = $status;
				return '';
			case 'post_date':
				$date = ARNSMESU_Listings_Import_Csv::date( $raw );
				if ( null === $date ) {
					return 'date';
				}
				$moment                          = self::moment( $date, false );
				$record['post']['post_date']     = $moment->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
				$record['post']['post_date_gmt'] = $moment->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
				return '';
			case 'post_author':
				$record['author'] = self::user_by_ref( $raw );
				if ( 0 === $record['author'] ) {
					$record['owner_missing'] = true;
					return 'owner';
				}
				return '';
			case 'expires':
				$date = ARNSMESU_Listings_Import_Csv::date( $raw );
				if ( null === $date ) {
					return 'expires';
				}
				$record['expires'] = self::moment( $date, true )->getTimestamp();
				return '';
			case 'state':
				$state = self::state( $raw, $profile );
				if ( null === $state ) {
					return 'state';
				}
				$record['state'] = $state;
				return '';
			case 'old_url':
				$path = self::old_path( $raw );
				if ( '' === $path ) {
					return 'old_url';
				}
				$record['old_path'] = $path;
				return '';
			case 'featured_image':
				$sources = self::image_sources( array_slice( ARNSMESU_Listings_Import_Csv::split_list( $raw ), 0, 1 ) );
				if ( is_string( $sources ) ) {
					return $sources;
				}
				$record['images']['featured'] = $sources[0];
				return '';
			case 'gallery':
				$sources = self::image_sources( ARNSMESU_Listings_Import_Csv::split_list( $raw ) );
				if ( is_string( $sources ) ) {
					return $sources;
				}
				$record['images']['gallery'] = $sources;
				return '';
		}
		if ( 0 === strpos( $target, 'tax:' ) ) {
			return self::apply_terms( $record, $post_type, substr( $target, 4 ), $raw );
		}
		if ( 0 === strpos( $target, 'field:' ) ) {
			$key   = substr( $target, 6 );
			$field = ARNSMESU_Listings_Fields::definition( $post_type, $key );
			if ( null === $field || ! in_array( $field['type'], self::FIELD_TYPES, true ) ) {
				return 'target';
			}
			$field['key'] = $key;
			return self::apply_field( $record, $post_type, $profile, $field, $raw, $options );
		}

		return 'target';
	}

	/**
	 * Puts the paths of a taxonomy cell into a record.
	 *
	 * @param array  $record    Record.
	 * @param string $post_type Post type.
	 * @param string $taxonomy  Taxonomy.
	 * @param string $raw       Cell.
	 * @return string Problem code or ''.
	 */
	private static function apply_terms( array &$record, $post_type, $taxonomy, $raw ) {
		$definition = ARNSMESU_Listings::definition( $post_type );
		if ( null === $definition || ! isset( $definition['taxonomies'][ $taxonomy ] ) ) {
			return 'target';
		}
		$hierarchical = ! empty( $definition['taxonomies'][ $taxonomy ]['hierarchical'] );
		$code         = '';
		foreach ( ARNSMESU_Listings_Import_Csv::split_list( $raw ) as $path ) {
			// A flat taxonomy takes the whole name; a hierarchical one a "Parent > Child" path.
			$levels = $hierarchical ? ARNSMESU_Listings_Import_Csv::split_path( $path ) : array( sanitize_text_field( $path ) );
			$levels = array_map( 'sanitize_text_field', $levels );
			if ( array() === $levels || in_array( '', $levels, true ) ) {
				$code = 'path';
				continue;
			}
			$record['terms'][ $taxonomy ][] = $levels;
		}

		return $code;
	}

	/**
	 * Puts a cell of a field into a record, cleaned by the field type.
	 *
	 * @param array  $record    Record.
	 * @param string $post_type Post type.
	 * @param array  $profile   Profile.
	 * @param array  $field     Field definition with its key.
	 * @param string $raw       Cell.
	 * @param array  $options   Import options.
	 * @return string Problem code or ''.
	 */
	private static function apply_field( array &$record, $post_type, array $profile, array $field, $raw, array $options ) {
		$key = $field['key'];
		switch ( $field['type'] ) {
			case 'textarea':
				$record['fields'][ $key ] = sanitize_textarea_field( $raw );
				return '';
			case 'lines':
				$record['fields'][ $key ] = sanitize_textarea_field( implode( "\n", ARNSMESU_Listings_Import_Csv::split_list( str_replace( array( "\r\n", "\r", "\n" ), ARNSMESU_Listings_Import_Csv::LIST_SEPARATOR, $raw ) ) ) );
				return '';
			case 'rich':
				$record['fields'][ $key ] = ARNSMESU_Listings_Fields::inert_shortcodes( wp_kses_post( $raw ) );
				return '';
			case 'number':
				$number = ARNSMESU_Listings_Import_Csv::number( $raw, ! empty( $options['decimal_comma'] ) );
				if ( null === $number || '' === $number ) {
					return 'number';
				}
				$limit = $key === $profile['roles']['lat'] ? 90 : ( $key === $profile['roles']['lng'] ? 180 : 0 );
				if ( $limit > 0 && abs( (float) $number ) > $limit ) {
					return 'coordinates';
				}
				$record['fields'][ $key ] = $number;
				return '';
			case 'url':
				$url = esc_url_raw( $raw, array( 'http', 'https' ) );
				if ( '' === $url ) {
					return 'url';
				}
				$record['fields'][ $key ] = $url;
				return '';
			case 'email':
				$email = sanitize_email( $raw );
				if ( '' === $email || ! is_email( $email ) ) {
					return 'email';
				}
				$record['fields'][ $key ] = $email;
				return '';
			case 'phone':
				$phone = trim( (string) preg_replace( '/[^0-9+()\-.\s]/', '', ARNSMESU_Listings_Import_Csv::digits( $raw ) ) );
				if ( '' === $phone ) {
					return 'phone';
				}
				$record['fields'][ $key ] = $phone;
				return '';
			case 'date':
				$date = ARNSMESU_Listings_Import_Csv::date( $raw );
				if ( null === $date ) {
					return 'date';
				}
				$record['fields'][ $key ] = sprintf( '%04d-%02d-%02d', $date['year'], $date['month'], $date['day'] );
				return '';
			case 'choice':
				$choice = self::match_choice( $field, $raw );
				if ( null === $choice ) {
					return 'choice';
				}
				$record['fields'][ $key ] = $choice;
				return '';
			case 'choices':
				$chosen = array();
				$code   = '';
				foreach ( ARNSMESU_Listings_Import_Csv::split_list( $raw ) as $item ) {
					$choice = self::match_choice( $field, $item );
					if ( null === $choice ) {
						$code = 'choice';
					} elseif ( ! in_array( $choice, $chosen, true ) ) {
						$chosen[] = $choice;
					}
				}
				if ( $chosen ) {
					$record['fields'][ $key ] = $chosen;
				}
				return $code;
			case 'toggle':
				$on = ARNSMESU_Listings_Import_Csv::boolean( $raw );
				if ( null === $on ) {
					return 'toggle';
				}
				$record['fields'][ $key ] = $on ? '1' : '';
				return '';
			case 'image':
			case 'gallery':
				$sources = self::image_sources( 'image' === $field['type'] ? array( $raw ) : ARNSMESU_Listings_Import_Csv::split_list( $raw ) );
				if ( is_string( $sources ) ) {
					return $sources;
				}
				$record['images']['fields'][ $key ] = 'image' === $field['type'] ? array( $sources[0] ) : $sources;
				return '';
			case 'relation':
				return self::apply_relation( $record, $field, $raw );
		}
		$record['fields'][ $key ] = sanitize_text_field( $raw );

		return '';
	}

	/**
	 * Puts the linked records of a relation cell into a record: IDs of posts of the related
	 * type, or import IDs of listings an earlier import made.
	 *
	 * @param array  $record Record.
	 * @param array  $field  Relation field with its key.
	 * @param string $raw    Cell.
	 * @return string Problem code or ''.
	 */
	private static function apply_relation( array &$record, array $field, $raw ) {
		$related = isset( $field['related'] ) ? (string) $field['related'] : '';
		$ids     = array();
		$code    = '';
		foreach ( ARNSMESU_Listings_Import_Csv::split_list( $raw ) as $ref ) {
			$id = 0;
			if ( preg_match( '/^\d+$/', $ref ) ) {
				$post = get_post( (int) $ref );
				$id   = $post instanceof WP_Post && $related === $post->post_type && 'trash' !== $post->post_status ? (int) $post->ID : 0;
			} else {
				$found = self::find_existing( $related, array( 'csv:' . mb_substr( sanitize_text_field( $ref ), 0, self::KEY_MAX ) ) );
				$first = reset( $found );
				$id    = false !== $first ? (int) $first['id'] : 0;
			}
			if ( $id > 0 ) {
				$ids[] = $id;
			} else {
				$code = 'relation';
			}
		}
		$ids = array_values( array_unique( $ids ) );
		if ( $ids ) {
			$record['fields'][ $field['key'] ] = implode( ',', empty( $field['multiple'] ) ? array( $ids[0] ) : $ids );
		}

		return $code;
	}

	/**
	 * The image sources of a cell's items (ARNSMESU_Listings_Import_Media::classify()).
	 *
	 * @param string[] $items Attachment IDs or addresses.
	 * @return array|string The usable sources, or the problem code when one is not usable
	 *                      (the usable ones are kept only when every item is).
	 */
	private static function image_sources( array $items ) {
		$sources = array();
		foreach ( $items as $item ) {
			$source = ARNSMESU_Listings_Import_Media::classify( $item );
			if ( '' !== $source['code'] ) {
				return $source['code'];
			}
			$sources[] = $source;
		}

		return $sources ? $sources : 'image_source';
	}

	/**
	 * Drops the images over the per-listing limit (photos and image fields after the
	 * featured image, in this order).
	 *
	 * @param array $record   Record.
	 * @param int   $max      Most images.
	 * @param array $problems Problems of the row.
	 * @return void
	 */
	private static function limit_images( array &$record, $max, array &$problems ) {
		$left = max( 1, (int) $max ) - ( null !== $record['images']['featured'] ? 1 : 0 );
		$cut  = false;
		if ( count( $record['images']['gallery'] ) > $left ) {
			$record['images']['gallery'] = array_slice( $record['images']['gallery'], 0, max( 0, $left ) );
			$cut                         = true;
		}
		$left -= count( $record['images']['gallery'] );
		foreach ( $record['images']['fields'] as $key => $sources ) {
			if ( count( $sources ) > $left ) {
				$sources = array_slice( $sources, 0, max( 0, $left ) );
				$cut     = true;
			}
			if ( $sources ) {
				$record['images']['fields'][ $key ] = $sources;
			} else {
				unset( $record['images']['fields'][ $key ] );
			}
			$left -= count( $sources );
		}
		if ( $cut ) {
			$problems[] = array( '', 'image_count' );
		}
	}

	/* Values ----------------------------------------------------------------------------------- */

	/**
	 * The post status of a status cell.
	 *
	 * @param string $raw Cell.
	 * @return string|null Null for an unknown status.
	 */
	public static function status( $raw ) {
		$map = array(
			'publish'   => 'publish',
			'published' => 'publish',
			'draft'     => 'draft',
			'pending'   => 'pending',
			'private'   => 'private',
			'expired'   => ARNSMESU_Listings_Status::STATUS_EXPIRED,
		);
		$key = ARNSMESU_Listings_Import_Csv::key( $raw );

		return isset( $map[ $key ] ) ? $map[ $key ] : null;
	}

	/**
	 * The listing state of a cell: '' for available or open, else a state the profile allows.
	 *
	 * @param string $raw     Cell.
	 * @param array  $profile Profile.
	 * @return string|null Null for a state the type does not have.
	 */
	private static function state( $raw, array $profile ) {
		$key = ARNSMESU_Listings_Import_Csv::key( $raw );
		if ( in_array( $key, array( 'available', 'open', 'active' ), true ) ) {
			return '';
		}

		return in_array( $key, $profile['states'], true ) ? $key : null;
	}

	/**
	 * The value of a choice field for a cell: the stored value, or the value whose stored
	 * form or label matches the cell regardless of the case of ASCII letters, spaces and dashes.
	 *
	 * @param array  $field Field definition.
	 * @param string $raw   Cell.
	 * @return string|null Null when no choice matches.
	 */
	private static function match_choice( array $field, $raw ) {
		$raw     = trim( (string) $raw );
		$choices = isset( $field['choices'] ) && is_array( $field['choices'] ) ? $field['choices'] : array();
		foreach ( array_keys( $choices ) as $value ) {
			if ( (string) $value === $raw ) {
				return (string) $value;
			}
		}
		$wanted = ARNSMESU_Listings_Import_Csv::key( $raw );
		foreach ( $choices as $value => $label ) {
			if ( ARNSMESU_Listings_Import_Csv::key( (string) $value ) === $wanted || ARNSMESU_Listings_Import_Csv::key( (string) $label ) === $wanted ) {
				return (string) $value;
			}
		}

		return null;
	}

	/**
	 * A date cell as a moment: in its own zone when it gives one, else in the site's zone.
	 *
	 * @param array $date       ARNSMESU_Listings_Import_Csv::date().
	 * @param bool  $end_of_day Whether a date without a time means its last second.
	 * @return DateTimeImmutable
	 */
	private static function moment( array $date, $end_of_day ) {
		if ( null === $date['offset'] ) {
			$zone = wp_timezone();
		} else {
			$offset = abs( (int) $date['offset'] );
			$zone   = new DateTimeZone( sprintf( '%s%02d:%02d', $date['offset'] < 0 ? '-' : '+', intdiv( $offset, HOUR_IN_SECONDS ), intdiv( $offset % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ) ) );
		}
		$late = $end_of_day && ! $date['time'];

		return new DateTimeImmutable(
			sprintf(
				'%04d-%02d-%02d %02d:%02d:%02d',
				$date['year'],
				$date['month'],
				$date['day'],
				$late ? 23 : $date['hour'],
				$late ? 59 : $date['minute'],
				$late ? 59 : $date['second']
			),
			$zone
		);
	}

	/**
	 * An existing user by user name or e-mail.
	 *
	 * @param string $ref User name or e-mail.
	 * @return int 0 when there is none.
	 */
	private static function user_by_ref( $ref ) {
		$ref = trim( (string) $ref );
		if ( ! isset( self::$users[ $ref ] ) ) {
			$user = is_email( $ref ) ? get_user_by( 'email', $ref ) : false;
			if ( ! $user ) {
				$user = get_user_by( 'login', $ref );
			}
			self::$users[ $ref ] = $user ? (int) $user->ID : 0;
		}

		return self::$users[ $ref ];
	}

	/**
	 * Whether a listing_type cell names a post type.
	 *
	 * @param string $post_type Post type.
	 * @param string $raw       Cell.
	 * @return bool
	 */
	private static function type_matches( $post_type, $raw ) {
		$key = ARNSMESU_Listings_Import_Csv::key( $raw );

		return $key === $post_type || ( isset( self::LISTING_TYPES[ $key ] ) && self::LISTING_TYPES[ $key ] === $post_type );
	}

	/* Old addresses ----------------------------------------------------------------------------- */

	/**
	 * The comparable form of an old address: its path (decoded, one leading slash, no
	 * trailing one, ASCII letters in lower case) and its query when it has one. The host is
	 * left out, so the addresses of a site that moved to this domain still match.
	 *
	 * @param string $url Address or path.
	 * @return string '' when it has no path other than the home page.
	 */
	public static function old_path( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || strlen( $url ) > 2000 ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['path'] ) ) {
			return '';
		}
		$path = self::normal_path( (string) $parts['path'] );
		if ( '' === $path ) {
			return '';
		}

		return isset( $parts['query'] ) && '' !== $parts['query'] ? $path . '?' . $parts['query'] : $path;
	}

	/**
	 * A path decoded, with one leading slash, without a trailing one, ASCII letters in lower case.
	 *
	 * @param string $path Path.
	 * @return string '' for the home page.
	 */
	private static function normal_path( $path ) {
		$path = '/' . trim( rawurldecode( (string) $path ), '/' );
		if ( '/' === $path ) {
			return '';
		}

		return strtr( $path, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
	}

	/**
	 * The published listing an old address of a request points to.
	 *
	 * @param string $request_uri Address of the request (path and query).
	 * @return int 0 when none.
	 */
	public static function redirect_target( $request_uri ) {
		global $wpdb;
		$types = array_keys( ARNSMESU_Listings::types() );
		$parts = wp_parse_url( (string) $request_uri );
		$path  = is_array( $parts ) && isset( $parts['path'] ) ? self::normal_path( (string) $parts['path'] ) : '';
		if ( '' === $path || ! $types ) {
			return 0;
		}
		$exact  = isset( $parts['query'] ) && '' !== $parts['query'] ? md5( $path . '?' . $parts['query'] ) : md5( $path );
		$plain  = md5( $path );
		$in     = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$params = array_merge( array( self::OLD_PATH_META, $exact, $plain ), $types, array( $exact ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built above; one indexed lookup on a 404 only.
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value IN ( %s, %s ) AND p.post_status = 'publish' AND p.post_type IN ( {$in} ) ORDER BY m.meta_value = %s DESC, m.post_id ASC LIMIT 1", $params ) );

		return $id;
	}

	/* Existing listings --------------------------------------------------------------------------- */

	/**
	 * Listings of a type that an import made from these keys (not in the trash).
	 *
	 * @param string   $post_type Post type.
	 * @param string[] $keys      Keys ("csv:<import ID>").
	 * @return array<string,array> Key => array( id, source ) of the first listing with it.
	 */
	public static function find_existing( $post_type, array $keys ) {
		global $wpdb;
		$keys = array_values( array_unique( array_map( 'strval', $keys ) ) );
		if ( ! $keys || '' === (string) $post_type ) {
			return array();
		}
		$in     = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		$params = array_merge( array( ARNSMESU_Listings::META_SOURCE, self::KEY_META ), $keys, array( (string) $post_type ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built above; one query per step of an import.
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.post_id, k.meta_value AS import_key, s.meta_value AS source FROM {$wpdb->postmeta} k INNER JOIN {$wpdb->posts} p ON p.ID = k.post_id LEFT JOIN {$wpdb->postmeta} s ON s.post_id = k.post_id AND s.meta_key = %s WHERE k.meta_key = %s AND k.meta_value IN ( {$in} ) AND p.post_type = %s AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) ORDER BY k.post_id ASC", $params ) );
		$found = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $found[ $row->import_key ] ) ) {
				$found[ (string) $row->import_key ] = array(
					'id'     => (int) $row->post_id,
					'source' => (string) $row->source,
				);
			}
		}

		return $found;
	}

	/* Terms -------------------------------------------------------------------------------------- */

	/**
	 * The term at the end of a path, found level by level under its parent (by name, then by
	 * slug) and made when it is missing and $create allows it.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $levels   Names from the top level down.
	 * @param bool   $create   Whether missing levels are made.
	 * @param int    $made     Count of the terms made (increased).
	 * @return int|WP_Error Term ID; 0 when a level is missing and nothing is made.
	 */
	public static function term_path( $taxonomy, array $levels, $create, &$made ) {
		$parent = 0;
		foreach ( $levels as $name ) {
			$id = self::find_term( $taxonomy, (string) $name, $parent );
			if ( 0 === $id ) {
				if ( ! $create ) {
					return 0;
				}
				$result = wp_insert_term( wp_slash( (string) $name ), $taxonomy, array( 'parent' => $parent ) );
				if ( is_wp_error( $result ) ) {
					$existing = (int) $result->get_error_data( 'term_exists' );
					if ( $existing < 1 ) {
						return $result;
					}
					$id = $existing;
				} else {
					$id = (int) $result['term_id'];
					++$made;
				}
				self::$terms[ $taxonomy . '|' . $parent . '|' . $name ] = $id;
			}
			$parent = $id;
		}

		return $parent;
	}

	/**
	 * A term of a taxonomy under a parent, by name, then by the slug of the name.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $name     Name.
	 * @param int    $parent   Parent term ID (0: top level).
	 * @return int 0 when none.
	 */
	private static function find_term( $taxonomy, $name, $parent ) {
		$cache = $taxonomy . '|' . $parent . '|' . $name;
		if ( isset( self::$terms[ $cache ] ) ) {
			return self::$terms[ $cache ];
		}
		$args = array(
			'taxonomy'               => $taxonomy,
			'hide_empty'             => false,
			'number'                 => 1,
			'fields'                 => 'ids',
			'update_term_meta_cache' => false,
		);
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			$args['parent'] = (int) $parent;
		}
		$ids = get_terms( array_merge( $args, array( 'name' => $name ) ) );
		if ( ! is_array( $ids ) || ! $ids ) {
			$slugs = array_unique( array( sanitize_title( $name ), sanitize_title( str_replace( '_', '-', $name ) ) ) );
			$ids   = get_terms( array_merge( $args, array( 'slug' => array_values( array_filter( $slugs ) ) ) ) );
		}
		// A missing term is remembered too (term_path() notes the term it makes).
		self::$terms[ $cache ] = is_array( $ids ) && $ids ? (int) reset( $ids ) : 0;

		return self::$terms[ $cache ];
	}

	/* Writing ------------------------------------------------------------------------------------- */

	/**
	 * Makes a new listing of a record. Nothing that exists is changed: the caller made sure
	 * no listing of the type has the record's key.
	 *
	 * @param array $run    Import: id, post_type, user_id, options.
	 * @param array $record build() record.
	 * @return array|WP_Error id, problems (list of array( column, code )), queued (remote
	 *                        images waiting), linked (images of this site linked), terms
	 *                        (terms made), redirect (whether an old address was kept), owner
	 *                        (the chosen owner was used); WP_Error 'write' when the listing
	 *                        could not be saved.
	 */
	public static function write( array $run, array $record ) {
		$post_type = (string) $run['post_type'];
		$options   = self::options( $run );
		$profile   = ARNSMESU_Listings::profile( $post_type );
		if ( null === $profile ) {
			return new WP_Error( 'write' );
		}
		$result = array(
			'id'       => 0,
			'problems' => array(),
			'queued'   => 0,
			'linked'   => 0,
			'terms'    => 0,
			'redirect' => false,
			'owner'    => false,
		);

		$owner = (int) $record['author'];
		if ( $owner < 1 ) {
			$owner           = get_userdata( (int) $options['owner'] ) ? (int) $options['owner'] : (int) $run['user_id'];
			$result['owner'] = true;
		}
		$status = isset( $record['post']['post_status'] ) ? $record['post']['post_status'] : (string) $options['status'];
		// A listing whose expiry date has passed is imported as expired, never published.
		if ( 'publish' === $status && null !== $record['expires'] && $record['expires'] <= time() ) {
			$status = ARNSMESU_Listings_Status::STATUS_EXPIRED;
		}
		$postarr = array_merge(
			$record['post'],
			array(
				'post_type'      => $post_type,
				'post_status'    => $status,
				'post_author'    => $owner,
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'meta_input'     => array(
					self::KEY_META                => $record['key'],
					ARNSMESU_Listings::META_SOURCE => 'import:' . $run['id'],
				),
			)
		);
		$post_id = wp_insert_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $post_id ) || (int) $post_id < 1 ) {
			return new WP_Error( 'write' );
		}
		$post_id      = (int) $post_id;
		$result['id'] = $post_id;

		foreach ( $record['fields'] as $key => $value ) {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		$create = ! empty( $options['create_terms'] );
		foreach ( $record['terms'] as $taxonomy => $paths ) {
			$ids = array();
			foreach ( $paths as $levels ) {
				$id = self::term_path( $taxonomy, $levels, $create, $result['terms'] );
				if ( is_wp_error( $id ) ) {
					$result['problems'][] = array( 'tax:' . $taxonomy, 'term' );
				} elseif ( 0 === $id ) {
					$result['problems'][] = array( 'tax:' . $taxonomy, 'term_missing' );
				} else {
					$ids[] = $id;
				}
			}
			if ( $ids ) {
				wp_set_object_terms( $post_id, array_values( array_unique( $ids ) ), $taxonomy );
			}
		}

		if ( null !== $record['state'] ) {
			ARNSMESU_Listings_Status::set_state( $post_id, $record['state'] );
		} else {
			ARNSMESU_Listings_Status::sync_from_fields( $post_id );
		}
		if ( null !== $record['expires'] ) {
			ARNSMESU_Listings_Expiry::set_expiry( $post_id, $record['expires'] );
		} elseif ( 'never' === $options['no_expiry'] ) {
			delete_post_meta( $post_id, ARNSMESU_Listings_Expiry::META_EXPIRES );
			delete_post_meta( $post_id, ARNSMESU_Listings_Expiry::META_REMINDED );
		}
		if ( is_callable( array( 'ARNSMESU_Listings_Submit', 'ensure_ref' ) ) ) {
			ARNSMESU_Listings_Submit::ensure_ref( $post_id, $profile );
		}
		if ( ! empty( $options['redirects'] ) && '' !== $record['old_path'] ) {
			$code = self::keep_old_path( $post_id, $record['old_path'] );
			if ( '' === $code ) {
				$result['redirect'] = true;
			} else {
				$result['problems'][] = array( 'old_url', $code );
			}
		}

		$plan = self::image_plan( $record, ! empty( $options['images'] ) );
		foreach ( self::plan_slots( $plan ) as $slot ) {
			if ( isset( $slot['url'] ) ) {
				++$result['queued'];
			} else {
				++$result['linked'];
			}
		}
		if ( $result['queued'] > 0 ) {
			update_post_meta( $post_id, self::MEDIA_META, wp_slash( $plan ) );
		} else {
			self::apply_images( $post_id, $plan, $options );
		}

		return $result;
	}

	/**
	 * Keeps the old address of a new listing for the 301 redirect.
	 *
	 * @param int    $post_id Listing.
	 * @param string $path    old_path().
	 * @return string '' when kept; old_url (the listing's own address) or old_url_taken
	 *                (another listing has it).
	 */
	private static function keep_old_path( $post_id, $path ) {
		global $wpdb;
		$own = (string) wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH );
		if ( '' !== $own && self::normal_path( $own ) === $path ) {
			return 'old_url';
		}
		$hash = md5( $path );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One indexed lookup per imported listing with an old address.
		$taken = (int) $wpdb->get_var( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_status <> 'trash' LIMIT 1", self::OLD_PATH_META, $hash ) );
		if ( $taken > 0 ) {
			return 'old_url_taken';
		}
		add_post_meta( $post_id, self::OLD_PATH_META, $hash );

		return '';
	}

	/* Images -------------------------------------------------------------------------------------- */

	/**
	 * The images of a record as slots in their order: array( 'id' => attachment ) for an
	 * image the site has, array( 'url' => address ) for one that waits to be fetched.
	 * Remote images that are not fetched (images off) are left out.
	 *
	 * @param array $record Record.
	 * @param bool  $fetch  Whether remote images are fetched.
	 * @return array line, featured (slot or null), gallery (slots), fields (key => slots).
	 */
	private static function image_plan( array $record, $fetch ) {
		$slot = static function ( array $source ) use ( $fetch ) {
			if ( (int) $source['id'] > 0 ) {
				return array( 'id' => (int) $source['id'] );
			}
			return $fetch && 'remote' === $source['kind'] ? array( 'url' => (string) $source['url'] ) : null;
		};
		$plan = array(
			'line'     => (int) $record['line'],
			'featured' => null !== $record['images']['featured'] ? $slot( $record['images']['featured'] ) : null,
			'gallery'  => array_values( array_filter( array_map( $slot, $record['images']['gallery'] ) ) ),
			'fields'   => array(),
		);
		foreach ( $record['images']['fields'] as $key => $sources ) {
			$plan['fields'][ $key ] = array_values( array_filter( array_map( $slot, $sources ) ) );
		}

		return $plan;
	}

	/**
	 * Every slot of an image plan, by reference path: featured, gallery.<n>, fields.<key>.<n>.
	 *
	 * @param array $plan image_plan().
	 * @return array<string,array> Path => slot.
	 */
	public static function plan_slots( array $plan ) {
		$slots = array();
		if ( isset( $plan['featured'] ) && is_array( $plan['featured'] ) ) {
			$slots['featured'] = $plan['featured'];
		}
		foreach ( isset( $plan['gallery'] ) ? (array) $plan['gallery'] : array() as $index => $slot ) {
			$slots[ 'gallery.' . $index ] = $slot;
		}
		foreach ( isset( $plan['fields'] ) ? (array) $plan['fields'] : array() as $key => $list ) {
			foreach ( (array) $list as $index => $slot ) {
				$slots[ 'fields.' . $key . '.' . $index ] = $slot;
			}
		}

		return $slots;
	}

	/**
	 * Puts a slot into a plan at its path: the attachment of a fetched image
	 * (array( 'id' => … )), array( 'failed' => 1 ) for one that could not be fetched, or the
	 * address with the count of its tries (array( 'url' => …, 'try' => … )).
	 *
	 * @param array  $plan Plan.
	 * @param string $path plan_slots() path.
	 * @param array  $slot Slot.
	 * @return array The plan.
	 */
	public static function put_slot( array $plan, $path, array $slot ) {
		$parts = explode( '.', (string) $path );
		if ( 'featured' === $parts[0] ) {
			$plan['featured'] = $slot;
		} elseif ( 'gallery' === $parts[0] && isset( $parts[1] ) ) {
			$plan['gallery'][ (int) $parts[1] ] = $slot;
		} elseif ( 'fields' === $parts[0] && isset( $parts[2] ) ) {
			$plan['fields'][ $parts[1] ][ (int) $parts[2] ] = $slot;
		}

		return $plan;
	}

	/**
	 * Gives a listing the images of its plan (no slot waits any more): the featured image
	 * (or the first photo when the import says so), the photos field and the image fields.
	 * A value someone set in the meantime (the listing was edited while its images were
	 * fetched) is kept.
	 *
	 * @param int   $post_id Listing.
	 * @param array $plan    Plan.
	 * @param array $options Import options.
	 * @return void
	 */
	public static function apply_images( $post_id, array $plan, array $options ) {
		$ids = static function ( $slots ) {
			$list = array();
			foreach ( (array) $slots as $slot ) {
				if ( is_array( $slot ) && isset( $slot['id'] ) && (int) $slot['id'] > 0 ) {
					$list[] = (int) $slot['id'];
				}
			}
			return array_values( array_unique( $list ) );
		};
		$post_type = (string) get_post_type( $post_id );
		$gallery   = $ids( isset( $plan['gallery'] ) ? $plan['gallery'] : array() );
		$featured  = $ids( isset( $plan['featured'] ) ? array( $plan['featured'] ) : array() );
		if ( ! $featured && ! empty( $options['first_as_featured'] ) && $gallery ) {
			$featured = array( $gallery[0] );
		}
		if ( $featured && post_type_supports( $post_type, 'thumbnail' ) && ! has_post_thumbnail( $post_id ) ) {
			set_post_thumbnail( $post_id, $featured[0] );
		}
		$gallery_key = self::gallery_key( $post_type );
		if ( '' !== $gallery_key && $gallery && '' === (string) get_post_meta( $post_id, $gallery_key, true ) ) {
			update_post_meta( $post_id, $gallery_key, implode( ',', $gallery ) );
		}
		foreach ( isset( $plan['fields'] ) ? (array) $plan['fields'] : array() as $key => $slots ) {
			$field = ARNSMESU_Listings_Fields::definition( $post_type, (string) $key );
			$list  = $ids( $slots );
			if ( null === $field || ! $list || '' !== (string) get_post_meta( $post_id, (string) $key, true ) ) {
				continue;
			}
			update_post_meta( $post_id, (string) $key, 'image' === $field['type'] ? (string) $list[0] : implode( ',', $list ) );
		}
		delete_post_meta( $post_id, self::MEDIA_META );
	}
}
