<?php
/**
 * Setup wizard demos (VDX-F-072 b): the content of a demo — the content model (demo step
 * "setup") and the terms and sample records (demo step "records").
 *
 * Content model. This plugin has no Dynamic Content: the content types of a demo are the
 * built-in types of its module, which the writer turns on with its settings (writer callback
 * "setup"). The step keeps the post types and taxonomies the writer set up in the journal
 * (ARNSMESU_Setup_Demo::OPTION); the plugin settings it changed come back with Undo setup,
 * which restores the whole settings option.
 *
 * Records.
 * - Terms: a term whose slug the taxonomy has already is used as it is; a new one gets the term
 *   meta _arnsmesu_demo (Undo setup deletes it while no post uses it).
 * - Profile posts (profiles stored as "cpt:<type>") and records: published with their fields
 *   (only the fields the writer names for the type, each in its stored form), terms,
 *   relations (to records and profiles made before them), a date relative to the install and
 *   the writer's "records" callback; owned by the writer's owner (the site's owner of
 *   visitors' listings, say), else the administrator who applies. No demo user is made. A
 *   field of type image, gallery or file holds image IDs of the demo: it gets the imported
 *   demo images (ARNSMESU_Setup_Demo::image_for()), and so does the featured image; without
 *   them the slot stays empty and the record keeps what each slot expects (_arnsmesu_demo_media)
 *   for the demo images step.
 * Each post is recorded for Undo setup right after it is made (backup kind demo_records) and
 * gets its demo key last, when it is complete: a run that stopped half way finds its finished
 * posts by their key and deletes a post it left half made before it goes on. No mail leaves
 * the site while the step runs.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Setup_Demo_Content {

	/** Field types whose plan values are image IDs of the demo. */
	const MEDIA_TYPES = array( 'image', 'gallery', 'file' );

	/** Seconds the records step may take before it stops and asks for another run. */
	const BUDGET = 20;

	/* Step "setup" --------------------------------------------------------------------------- */

	/**
	 * Demo step "setup": the writer's content model and settings, then its guests'.
	 *
	 * @param array $context ARNSMESU_Setup_Demo::context().
	 * @return array{label:string,notes:string[]}|WP_Error
	 */
	public static function setup( array $context ) {
		$content = ARNSMESU_Setup_Demo::call( $context['writer'], 'setup', array( $context ) );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		$content = is_array( $content ) ? $content : array();
		$types   = array();
		foreach ( isset( $content['types'] ) ? (array) $content['types'] : array() as $post_type ) {
			if ( is_string( $post_type ) && post_type_exists( $post_type ) ) {
				$types[] = $post_type;
			}
		}
		$taxonomies = array();
		foreach ( isset( $content['taxonomies'] ) ? (array) $content['taxonomies'] : array() as $taxonomy ) {
			if ( is_string( $taxonomy ) && taxonomy_exists( $taxonomy ) ) {
				$taxonomies[] = $taxonomy;
			}
		}

		$install               = ARNSMESU_Setup_Demo::install();
		$install['types']      = array_values( array_unique( $types ) );
		$install['taxonomies'] = array_values( array_unique( $taxonomies ) );
		ARNSMESU_Setup_Demo::save_install( $install );
		$guests = ARNSMESU_Setup_Demo::call_guests( 'setup', $context );
		if ( is_wp_error( $guests ) ) {
			return $guests;
		}

		if ( ! $install['types'] ) {
			return array(
				'label' => __( 'No content type of the demo could be set up.', 'arn-smart-site-utilities-for-elementor' ),
				'notes' => array(),
			);
		}

		return array(
			/* translators: %d: number of content types. */
			'label' => sprintf( _n( 'Content types ready: %d content type.', 'Content types ready: %d content types.', count( $install['types'] ), 'arn-smart-site-utilities-for-elementor' ), count( $install['types'] ) ),
			'notes' => array(),
		);
	}

	/* Step "records" -------------------------------------------------------------------------- */

	/**
	 * Demo step "records": terms, profile posts and records of the set-up types, then the
	 * guests of the demo.
	 *
	 * @param array $context ARNSMESU_Setup_Demo::context().
	 * @return array{label:string,notes:string[]}|WP_Error
	 */
	public static function records( array $context ) {
		$start   = microtime( true );
		$data    = $context['data'];
		$install = ARNSMESU_Setup_Demo::install();
		$notes   = array();
		$counts  = array(
			'terms' => 0,
			'posts' => 0,
			'kept'  => 0,
		);

		// No mail leaves the site while the demo writes records.
		add_filter( 'pre_wp_mail', array( __CLASS__, 'no_mail' ), 999 );
		self::remove_unfinished();
		$counts['terms']     = self::terms( $data, $install['taxonomies'], $notes );
		$context['contacts'] = self::contacts( $data );
		$owner               = (int) ARNSMESU_Setup_Demo::call( $context['writer'], 'owner', array( $context ) );
		$owner               = $owner > 0 ? $owner : get_current_user_id();

		$items = array();
		foreach ( isset( $data['profiles'] ) ? (array) $data['profiles'] : array() as $profile ) {
			$item = is_array( $profile ) ? self::profile_item( $profile ) : null;
			if ( $item ) {
				$items[] = $item;
			}
		}
		foreach ( isset( $data['records'] ) ? (array) $data['records'] : array() as $record ) {
			if ( is_array( $record ) && isset( $record['id'], $record['type'] ) ) {
				$items[] = $record;
			}
		}

		$stopped = false;
		foreach ( $items as $item ) {
			if ( ! in_array( (string) $item['type'], $install['types'], true ) ) {
				continue;
			}
			if ( ARNSMESU_Setup_Demo::post_id_for( $context['demo'], $item['id'] ) ) {
				++$counts['kept'];
				continue;
			}
			if ( microtime( true ) - $start > self::BUDGET ) {
				$stopped = true;
				break;
			}
			$made = self::create( $item, $owner, $install['taxonomies'], $context );
			if ( is_wp_error( $made ) ) {
				remove_filter( 'pre_wp_mail', array( __CLASS__, 'no_mail' ), 999 );
				return $made;
			}
			++$counts['posts'];
		}
		// The guests write what their parts need once every record is there (no mail either).
		$guests = $stopped ? true : ARNSMESU_Setup_Demo::call_guests( 'records', $context );
		remove_filter( 'pre_wp_mail', array( __CLASS__, 'no_mail' ), 999 );

		if ( $stopped ) {
			return new WP_Error( 'arnsmesu_setup_demo_more', __( 'Part of the sample content was added before the time of this step ran out. Apply again to add the rest; nothing is added twice.', 'arn-smart-site-utilities-for-elementor' ) );
		}
		if ( is_wp_error( $guests ) ) {
			return $guests;
		}

		return array(
			'label' => sprintf(
				/* translators: 1: number of sample records and profiles, 2: number of terms, 3: number already on the site. */
				__( 'Sample content: %1$d records and profiles, %2$d terms added; %3$d already there.', 'arn-smart-site-utilities-for-elementor' ),
				$counts['posts'],
				$counts['terms'],
				$counts['kept']
			),
			'notes' => $notes,
		);
	}

	/**
	 * pre_wp_mail while the step runs: no mail is sent.
	 *
	 * @return bool
	 */
	public static function no_mail() {
		return false;
	}

	/**
	 * Delete the posts this apply recorded as sample records that never got their demo key (a
	 * run that stopped while it made them).
	 *
	 * @return void
	 */
	private static function remove_unfinished() {
		$backup = ARNSMESU_Setup_Wizard_Store::backup();
		if ( ! $backup || ! ARNSMESU_Setup_Demo::undoable() ) {
			return;
		}
		$kind = ARNSMESU_Setup_Demo::KIND_RECORDS;
		foreach ( isset( $backup['posts'][ $kind ] ) ? array_map( 'intval', (array) $backup['posts'][ $kind ] ) : array() as $post_id ) {
			if ( get_post( $post_id ) && '' === (string) get_post_meta( $post_id, ARNSMESU_Setup_Demo::KEY_META, true ) && (int) $backup['created'] === (int) get_post_meta( $post_id, ARNSMESU_Setup_Wizard_Pages::META, true ) ) {
				wp_delete_post( $post_id, true );
			}
		}
	}

	/**
	 * Make the demo terms the site lacks (parents first, as the plan lists them).
	 *
	 * @param array    $data       Install data.
	 * @param string[] $taxonomies Taxonomies the setup step set up.
	 * @param string[] $notes      Notes, added to.
	 * @return int Number of terms made.
	 */
	private static function terms( array $data, array $taxonomies, array &$notes ) {
		$made = 0;
		foreach ( isset( $data['terms'] ) ? (array) $data['terms'] : array() as $taxonomy => $terms ) {
			$taxonomy = (string) $taxonomy;
			if ( ! in_array( $taxonomy, $taxonomies, true ) || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			foreach ( (array) $terms as $term ) {
				if ( ! is_array( $term ) || ! isset( $term['name'], $term['slug'] ) || ARNSMESU_Setup_Demo::term_id_for( $taxonomy, $term['slug'] ) ) {
					continue;
				}
				$parent = isset( $term['parent'] ) ? ARNSMESU_Setup_Demo::term_id_for( $taxonomy, $term['parent'] ) : 0;
				$result = wp_insert_term(
					(string) $term['name'],
					$taxonomy,
					array(
						'slug'        => (string) $term['slug'],
						'parent'      => $parent,
						'description' => isset( $term['description'] ) ? (string) $term['description'] : '',
					)
				);
				if ( is_wp_error( $result ) ) {
					/* translators: 1: term name, 2: why it was not added. */
					$notes[] = sprintf( __( 'The term "%1$s" was not added: %2$s', 'arn-smart-site-utilities-for-elementor' ), $term['name'], $result->get_error_message() );
					continue;
				}
				ARNSMESU_Setup_Demo::mark_term( (int) $result['term_id'] );
				++$made;
			}
		}

		return $made;
	}

	/**
	 * A profile stored as a post ("cpt:<type>") in the form of a record.
	 *
	 * @param array $profile Plan profile.
	 * @return array|null
	 */
	private static function profile_item( array $profile ) {
		if ( ! isset( $profile['id'], $profile['storage'] ) || 0 !== strpos( (string) $profile['storage'], 'cpt:' ) ) {
			return null;
		}

		return array(
			'id'             => (string) $profile['id'],
			'type'           => substr( (string) $profile['storage'], 4 ),
			'title'          => isset( $profile['name'] ) ? (string) $profile['name'] : (string) $profile['id'],
			'content'        => isset( $profile['bio'] ) ? (string) $profile['bio'] : '',
			'fields'         => isset( $profile['fields'] ) && is_array( $profile['fields'] ) ? $profile['fields'] : array(),
			'featured_image' => isset( $profile['photo'] ) ? $profile['photo'] : null,
		);
	}

	/**
	 * Company contacts of the plan by ID: a text field whose value is one of them shows the
	 * contact's name and role.
	 *
	 * @param array $data Install data.
	 * @return array<string,string>
	 */
	private static function contacts( array $data ) {
		$contacts = array();
		foreach ( isset( $data['company']['contacts'] ) ? (array) $data['company']['contacts'] : array() as $contact ) {
			if ( is_array( $contact ) && isset( $contact['id'], $contact['name'] ) ) {
				$contacts[ (string) $contact['id'] ] = isset( $contact['role'] ) && '' !== (string) $contact['role'] ? $contact['name'] . ' (' . $contact['role'] . ')' : (string) $contact['name'];
			}
		}

		return $contacts;
	}

	/**
	 * The fields of a content type the writer names: field key => definition with a type.
	 *
	 * @param string $post_type Post type.
	 * @param array  $context   Step context.
	 * @return array<string,array>
	 */
	public static function fields( $post_type, array $context ) {
		$fields = ARNSMESU_Setup_Demo::call( $context['writer'], 'fields', array( (string) $post_type, $context ) );
		$clean  = array();
		foreach ( is_array( $fields ) ? $fields : array() as $key => $field ) {
			if ( is_string( $key ) && is_array( $field ) && isset( $field['type'] ) && is_string( $field['type'] ) ) {
				$clean[ $key ] = $field;
			}
		}

		return $clean;
	}

	/**
	 * Make one sample record or profile post.
	 *
	 * @param array    $item       Plan record (or profile_item()).
	 * @param int      $author     Owner.
	 * @param string[] $taxonomies Set-up taxonomies.
	 * @param array    $context    Step context with contacts.
	 * @return int|WP_Error Post ID.
	 */
	private static function create( array $item, $author, array $taxonomies, array $context ) {
		$post_type = (string) $item['type'];
		$fields    = self::fields( $post_type, $context );
		$now       = time();
		$dates     = isset( $item['dates'] ) && is_array( $item['dates'] ) ? $item['dates'] : array();
		$time      = $now - max( 0, isset( $dates['posted_days_ago'] ) ? (int) $dates['posted_days_ago'] : 0 ) * DAY_IN_SECONDS;
		$featured  = isset( $item['featured_image'] ) && is_string( $item['featured_image'] ) ? array( $item['featured_image'] ) : array();

		$meta  = array();
		$media = array(
			'thumbnail' => array(
				'images' => $featured,
				'value'  => $featured ? ARNSMESU_Setup_Demo::image_for( $featured[0] ) : 0,
			),
			'fields'    => array(),
		);
		foreach ( isset( $item['fields'] ) && is_array( $item['fields'] ) ? $item['fields'] : array() as $key => $value ) {
			if ( ! isset( $fields[ $key ] ) ) {
				continue;
			}
			if ( in_array( $fields[ $key ]['type'], self::MEDIA_TYPES, true ) ) {
				$images                  = array_values( array_filter( array_map( 'strval', (array) $value ) ) );
				$media['fields'][ $key ] = array(
					'images' => $images,
					'value'  => self::slot_value( $fields[ $key ], $images ),
				);
				if ( '' !== $media['fields'][ $key ]['value'] ) {
					$meta[ $key ] = $media['fields'][ $key ]['value'];
				}
				continue;
			}
			$stored = self::value( $fields[ $key ], $value, $now, $context );
			if ( array() !== $stored && '' !== $stored ) {
				$meta[ $key ] = $stored;
			}
		}
		$meta[ ARNSMESU_Setup_Demo::MEDIA_META ] = $media;

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'post_title'     => isset( $item['title'] ) ? (string) $item['title'] : (string) $item['id'],
					'post_name'      => isset( $item['slug'] ) ? sanitize_title( (string) $item['slug'] ) : '',
					'post_content'   => isset( $item['content'] ) ? (string) $item['content'] : '',
					'post_excerpt'   => isset( $item['excerpt'] ) ? (string) $item['excerpt'] : '',
					'post_author'    => (int) $author,
					'menu_order'     => isset( $item['menu_order'] ) ? (int) $item['menu_order'] : 0,
					'post_date'      => wp_date( 'Y-m-d H:i:s', $time ),
					'post_date_gmt'  => gmdate( 'Y-m-d H:i:s', $time ),
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
					'meta_input'     => $meta,
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$post_id = (int) $post_id;
		ARNSMESU_Setup_Demo::remember( ARNSMESU_Setup_Demo::KIND_RECORDS, $post_id );

		foreach ( isset( $item['terms'] ) && is_array( $item['terms'] ) ? $item['terms'] : array() as $taxonomy => $slugs ) {
			if ( ! in_array( (string) $taxonomy, $taxonomies, true ) || ! taxonomy_exists( (string) $taxonomy ) ) {
				continue;
			}
			$ids = array();
			foreach ( (array) $slugs as $slug ) {
				$term_id = ARNSMESU_Setup_Demo::term_id_for( $taxonomy, $slug );
				if ( $term_id ) {
					$ids[] = $term_id;
				}
			}
			if ( $ids ) {
				wp_set_object_terms( $post_id, $ids, (string) $taxonomy );
			}
		}
		if ( $media['thumbnail']['value'] ) {
			set_post_thumbnail( $post_id, $media['thumbnail']['value'] );
		}
		$own = ARNSMESU_Setup_Demo::call( $context['writer'], 'records', array( $post_id, $item, $context ) );
		if ( is_wp_error( $own ) ) {
			return $own;
		}

		// Last: the post is complete.
		ARNSMESU_Setup_Demo::set_key( $post_id, $context['demo'], (string) $item['id'] );

		return $post_id;
	}

	/**
	 * A plan value as the field stores it: a date relative to the install, a relation to a
	 * record or profile the demo made, a company contact, then the writer's cleaning.
	 *
	 * @param array $field   Field definition.
	 * @param mixed $value   Plan value.
	 * @param int   $now     Install time.
	 * @param array $context Step context (demo, contacts).
	 * @return string|string[]
	 */
	private static function value( array $field, $value, $now, array $context ) {
		if ( is_array( $value ) && isset( $value['days_from_install'] ) ) {
			$value = wp_date( 'Y-m-d', $now + (int) $value['days_from_install'] * DAY_IN_SECONDS );
		} elseif ( is_bool( $value ) ) {
			$value = $value ? '1' : '';
		} elseif ( 'relation' === $field['type'] ) {
			$ids = array();
			foreach ( is_array( $value ) ? $value : explode( ',', (string) $value ) as $plan_key ) {
				$post_id = ARNSMESU_Setup_Demo::post_id_for( $context['demo'], trim( (string) $plan_key ) );
				if ( $post_id ) {
					$ids[] = $post_id;
				}
			}
			$value = $ids;
		} elseif ( 'text' === $field['type'] && is_string( $value ) && isset( $context['contacts'][ $value ] ) ) {
			$value = $context['contacts'][ $value ];
		}
		$value = is_int( $value ) || is_float( $value ) ? (string) $value : $value;

		$writer = ARNSMESU_Setup_Demo::writer( $context['writer'] );
		if ( $writer && isset( $writer['sanitize'] ) ) {
			return call_user_func( $writer['sanitize'], $field, $value, $context );
		}
		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', array_filter( $value, 'is_scalar' ) );
		}

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * The value of an image, gallery or file field for demo images: the attachments of those
	 * imported so far ('' while none is).
	 *
	 * @param array    $field  Field definition (image, gallery or file).
	 * @param string[] $images Image IDs of the demo.
	 * @return string
	 */
	public static function slot_value( array $field, array $images ) {
		$ids = array();
		foreach ( $images as $image ) {
			$id = ARNSMESU_Setup_Demo::image_for( $image );
			if ( $id ) {
				$ids[] = $id;
			}
		}
		if ( ! $ids ) {
			return '';
		}

		return 'gallery' === $field['type'] ? implode( ',', $ids ) : (string) $ids[0];
	}
}
