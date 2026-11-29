<?php
/**
 * Listings (VDX-F-072 b): the field editor of a listing on its edit screen — one meta box
 * with the type's fields in their groups.
 *
 * Every control has a label; groups are fieldsets; choices (many) are a fieldset of
 * checkboxes. Image, gallery and file fields use the Media Library (wp.media, loaded only
 * on the edit screens of a type that has such a field; assets/js/listings-admin.js). A
 * relation lists the related type's published posts and the editor's own drafts (at most
 * RELATION_MAX) plus the posts already chosen.
 *
 * Saving checks the nonce of this post and edit_post, skips autosaves and revisions, and
 * keeps the value of a field that was not in the form. A value equal to an empty default is
 * deleted; a field with a default ("Show Pay": Yes) keeps an explicit empty value.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Meta_Box {

	/** Meta box ID. */
	const ID = 'arnsmesu-lst-fields';

	/** Form array of the field values: arnsmesu_lst[<field key>]. */
	const INPUT = 'arnsmesu_lst';

	/** Form field of the nonce (action nonce_action()). */
	const NONCE = 'arnsmesu_lst_fields_nonce';

	/** Script and style handle. */
	const HANDLE = 'arnsmesu-listings-admin';

	/** Most posts a relation lists besides the chosen ones. */
	const RELATION_MAX = 200;

	/**
	 * Hooks on wp-admin requests while the module runs.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ), 10, 2 );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * The nonce action of a post's fields.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function nonce_action( $post_id ) {
		return 'arnsmesu_lst_fields_' . (int) $post_id;
	}

	/**
	 * add_meta_boxes: the field editor on an active listing type.
	 *
	 * @param string  $post_type Post type.
	 * @param WP_Post $post      Post.
	 * @return void
	 */
	public static function add( $post_type, $post ) {
		$definition = null !== ARNSMESU_Listings::profile( (string) $post_type ) ? ARNSMESU_Listings::definition( $post_type ) : null;
		if ( null === $definition || ! $definition['fields'] ) {
			return;
		}
		add_meta_box(
			self::ID,
			/* translators: %s: singular name of a listing type, e.g. Listing. */
			sprintf( __( '%s details', 'arn-smart-site-utilities-for-elementor' ), $definition['post_type']['singular'] ),
			array( __CLASS__, 'render' ),
			$post_type,
			'normal',
			'high'
		);
	}

	/**
	 * admin_enqueue_scripts: the media pickers on the edit screens of an active type.
	 *
	 * @param string $hook_suffix Screen.
	 * @return void
	 */
	public static function assets( $hook_suffix ) {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}
		$screen     = get_current_screen();
		$definition = $screen && null !== ARNSMESU_Listings::profile( $screen->post_type ) ? ARNSMESU_Listings::definition( $screen->post_type ) : null;
		if ( null === $definition ) {
			return;
		}
		wp_enqueue_style( self::HANDLE, ARNSMESU_Listings::asset_url( 'css/listings-admin.css' ), array(), ARNSMESU_VERSION );
		$media = array_filter(
			$definition['fields'],
			static function ( $field ) {
				return in_array( $field['type'], array( 'image', 'gallery', 'file' ), true );
			}
		);
		if ( ! $media ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( self::HANDLE, ARNSMESU_Listings::asset_url( 'js/listings-admin.js' ), array( 'media-editor' ), ARNSMESU_VERSION, true );
		wp_localize_script(
			self::HANDLE,
			'arnsmesuListingsAdmin',
			array(
				'chooseImage'  => __( 'Choose an image', 'arn-smart-site-utilities-for-elementor' ),
				'chooseImages' => __( 'Choose photos', 'arn-smart-site-utilities-for-elementor' ),
				'chooseFile'   => __( 'Choose a file', 'arn-smart-site-utilities-for-elementor' ),
				'use'          => __( 'Use', 'arn-smart-site-utilities-for-elementor' ),
				/* translators: %s: file name or image title. */
				'remove'       => __( 'Remove %s', 'arn-smart-site-utilities-for-elementor' ),
			)
		);
	}

	/**
	 * Draws the field editor.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render( $post ) {
		$definition = ARNSMESU_Listings::definition( $post->post_type );
		wp_nonce_field( self::nonce_action( $post->ID ), self::NONCE );
		echo '<div class="arnsmesu-lst-box">';
		foreach ( $definition['groups'] as $group_id => $group ) {
			$fields = wp_list_filter( $definition['fields'], array( 'group' => $group_id ) );
			if ( ! $fields ) {
				continue;
			}
			$note = self::group_note( $group, $definition['fields'] );
			echo '<fieldset class="arnsmesu-lst-group">';
			echo '<legend class="arnsmesu-lst-group__title">' . esc_html( $group['title'] ) . '</legend>';
			if ( '' !== $note ) {
				echo '<p class="description">' . esc_html( $note ) . '</p>';
			}
			echo '<div class="arnsmesu-lst-grid">';
			foreach ( $fields as $key => $field ) {
				self::control( $post, $key, $field );
			}
			echo '</div></fieldset>';
		}
		echo '</div>';
	}

	/**
	 * Which items a group is for: the categories (by name) or the choices of the field it
	 * depends on; '' for a group of every item.
	 *
	 * @param array $group  Group definition.
	 * @param array $fields Field definitions of the type.
	 * @return string
	 */
	private static function group_note( array $group, array $fields ) {
		$names = array();
		if ( isset( $group['show_for_terms'] ) ) {
			foreach ( $group['show_for_terms']['terms'] as $slug ) {
				$term    = get_term_by( 'slug', $slug, $group['show_for_terms']['taxonomy'] );
				$names[] = $term instanceof WP_Term ? $term->name : $slug;
			}
		} elseif ( isset( $group['show_for_field'] ) && isset( $fields[ $group['show_for_field']['field'] ] ) ) {
			$choices = $fields[ $group['show_for_field']['field'] ]['choices'];
			foreach ( $group['show_for_field']['values'] as $value ) {
				$names[] = isset( $choices[ $value ] ) ? $choices[ $value ] : $value;
			}
		}
		/* translators: %s: list of categories or choices. */
		return $names ? sprintf( __( 'For: %s', 'arn-smart-site-utilities-for-elementor' ), wp_sprintf( '%l', $names ) ) : '';
	}

	/**
	 * Draws the control of one field.
	 *
	 * @param WP_Post $post  Post.
	 * @param string  $key   Field key.
	 * @param array   $field Field definition.
	 * @return void
	 */
	private static function control( $post, $key, array $field ) {
		$id    = 'arnsmesu-lst-' . str_replace( '_', '-', $key );
		$name  = self::INPUT . '[' . $key . ']';
		$value = ARNSMESU_Listings_Fields::get( $post->ID, $key );
		$help  = isset( $field['help'] ) ? $field['help'] : '';
		if ( 'lines' === $field['type'] && '' === $help ) {
			$help = __( 'One item per line.', 'arn-smart-site-utilities-for-elementor' );
		}
		$unit  = isset( $field['unit'] ) ? ARNSMESU_Listings_Fields::unit_label( $field['unit'] ) : '';
		$label = '' !== $unit
			/* translators: 1: field label, 2: unit. */
			? sprintf( _x( '%1$s (%2$s)', 'field label and unit', 'arn-smart-site-utilities-for-elementor' ), $field['label'], $unit )
			: $field['label'];
		$wide  = in_array( $field['type'], array( 'textarea', 'rich', 'lines', 'choices', 'gallery' ), true );
		$aria  = '' !== $help ? ' aria-describedby="' . esc_attr( $id . '-help' ) . '"' : '';

		echo '<div class="arnsmesu-lst-field' . ( $wide ? ' arnsmesu-lst-field--wide' : '' ) . '">';
		switch ( $field['type'] ) {
			case 'choices':
				echo '<fieldset' . $aria . '><legend class="arnsmesu-lst-field__label">' . esc_html( $label ) . '</legend>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria is escaped above.
				// Sent when no box is ticked, so the field is known to be empty.
				echo '<input type="hidden" name="' . esc_attr( $name ) . '[]" value="">';
				foreach ( $field['choices'] as $choice => $choice_label ) {
					echo '<label class="arnsmesu-lst-check"><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( (string) $choice ) . '" ' . checked( in_array( (string) $choice, (array) $value, true ), true, false ) . '> ' . esc_html( $choice_label ) . '</label>';
				}
				echo '</fieldset>';
				break;
			case 'toggle':
				echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="">';
				echo '<label class="arnsmesu-lst-check" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( '1', $value, false ) . $aria . '> ' . esc_html( $label ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria is escaped above.
				break;
			case 'choice':
				echo '<label class="arnsmesu-lst-field__label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $aria . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria is escaped above.
				echo '<option value="">—</option>';
				foreach ( $field['choices'] as $choice => $choice_label ) {
					echo '<option value="' . esc_attr( (string) $choice ) . '" ' . selected( (string) $value, (string) $choice, false ) . '>' . esc_html( $choice_label ) . '</option>';
				}
				echo '</select>';
				break;
			case 'textarea':
			case 'rich':
			case 'lines':
				echo '<label class="arnsmesu-lst-field__label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
				echo '<textarea class="widefat" rows="4" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $aria . '>' . esc_textarea( (string) $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria is escaped above.
				break;
			case 'image':
			case 'gallery':
			case 'file':
				self::media_control( $id, $name, $label, $field['type'], (string) $value, $aria );
				break;
			case 'relation':
				self::relation_control( $id, $name, $label, $field, (string) $value, $aria );
				break;
			default:
				$types = array(
					'number' => 'number',
					'url'    => 'url',
					'email'  => 'email',
					'phone'  => 'tel',
					'date'   => 'date',
				);
				$type  = isset( $types[ $field['type'] ] ) ? $types[ $field['type'] ] : 'text';
				echo '<label class="arnsmesu-lst-field__label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
				echo '<input type="' . esc_attr( $type ) . '" class="widefat" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '"' . ( 'number' === $type ? ' step="any"' : '' ) . $aria . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria is escaped above.
		}
		if ( '' !== $help ) {
			echo '<p class="description" id="' . esc_attr( $id . '-help' ) . '">' . esc_html( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * An image, gallery or file field: the chosen items, a button that opens the Media
	 * Library and the IDs in a hidden field.
	 *
	 * @param string $id    Element ID.
	 * @param string $name  Form name.
	 * @param string $label Label.
	 * @param string $type  image, gallery or file.
	 * @param string $value Stored IDs.
	 * @param string $aria  Escaped aria-describedby attribute or ''.
	 * @return void
	 */
	private static function media_control( $id, $name, $label, $type, $value, $aria ) {
		$ids = ARNSMESU_Listings_Fields::id_list( $value );
		if ( 'gallery' === $type ) {
			$button = __( 'Choose photos', 'arn-smart-site-utilities-for-elementor' );
		} elseif ( 'image' === $type ) {
			$button = __( 'Choose an image', 'arn-smart-site-utilities-for-elementor' );
		} else {
			$button = __( 'Choose a file', 'arn-smart-site-utilities-for-elementor' );
		}
		echo '<div class="arnsmesu-lst-media" data-arnsmesu-lst-media="' . esc_attr( $type ) . '">';
		echo '<span class="arnsmesu-lst-field__label" id="' . esc_attr( $id . '-label' ) . '">' . esc_html( $label ) . '</span>';
		echo '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( implode( ',', $ids ) ) . '" data-arnsmesu-lst-value>';
		echo '<ul class="arnsmesu-lst-media__list" aria-labelledby="' . esc_attr( $id . '-label' ) . '" data-arnsmesu-lst-list>';
		foreach ( $ids as $attachment_id ) {
			echo self::media_item( $attachment_id, $type ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in media_item().
		}
		echo '</ul>';
		echo '<button type="button" class="button" data-arnsmesu-lst-pick' . $aria . '>' . esc_html( $button ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria is escaped by the caller.
		echo '</div>';
	}

	/**
	 * One chosen attachment with its remove button.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $type          image, gallery or file.
	 * @return string Escaped HTML.
	 */
	private static function media_item( $attachment_id, $type ) {
		$title = get_the_title( $attachment_id );
		$name  = '' !== $title ? $title : basename( (string) get_attached_file( $attachment_id ) );
		$shown = 'file' === $type ? '<span class="arnsmesu-lst-media__file">' . esc_html( $name ) . '</span>' : wp_get_attachment_image( $attachment_id, 'thumbnail' );
		/* translators: %s: file name or image title. */
		$remove = sprintf( __( 'Remove %s', 'arn-smart-site-utilities-for-elementor' ), $name );
		return '<li class="arnsmesu-lst-media__item" data-id="' . esc_attr( (string) $attachment_id ) . '">' . $shown
			. '<button type="button" class="button-link arnsmesu-lst-media__remove" data-arnsmesu-lst-remove aria-label="' . esc_attr( $remove ) . '">&times;</button></li>';
	}

	/**
	 * A relation field: a list of the related type's posts.
	 *
	 * @param string $id    Element ID.
	 * @param string $name  Form name.
	 * @param string $label Label.
	 * @param array  $field Field definition.
	 * @param string $value Stored IDs.
	 * @param string $aria  Escaped aria-describedby attribute or ''.
	 * @return void
	 */
	private static function relation_control( $id, $name, $label, array $field, $value, $aria ) {
		$chosen   = ARNSMESU_Listings_Fields::id_list( $value );
		$multiple = ! empty( $field['multiple'] );
		$posts    = self::relation_posts( $field['related'], $chosen );
		echo '<label class="arnsmesu-lst-field__label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<select class="widefat" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . ( $multiple ? '[]' : '' ) ) . '"' . ( $multiple ? ' multiple size="6"' : '' ) . $aria . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria is escaped by the caller.
		if ( ! $multiple ) {
			echo '<option value="">—</option>';
		}
		foreach ( $posts as $related ) {
			$title = get_the_title( $related );
			if ( 'publish' !== $related->post_status ) {
				$status = get_post_status_object( $related->post_status );
				/* translators: 1: post title, 2: post status, e.g. Draft. */
				$title = sprintf( _x( '%1$s (%2$s)', 'post title and status', 'arn-smart-site-utilities-for-elementor' ), $title, $status ? $status->label : $related->post_status );
			}
			echo '<option value="' . esc_attr( (string) $related->ID ) . '" ' . selected( in_array( (int) $related->ID, $chosen, true ), true, false ) . '>' . esc_html( $title ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Posts a relation offers: the chosen ones, then the published posts of the related
	 * type and the editor's own drafts, by title, at most RELATION_MAX of those.
	 *
	 * @param string $post_type Related post type.
	 * @param int[]  $chosen    Chosen IDs.
	 * @return WP_Post[]
	 */
	private static function relation_posts( $post_type, array $chosen ) {
		$args  = array(
			'post_type'              => $post_type,
			'posts_per_page'         => self::RELATION_MAX,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		$posts = array();
		if ( $chosen ) {
			$found = get_posts(
				array_merge(
					$args,
					array(
						'post__in'    => $chosen,
						'post_status' => 'any',
						'orderby'     => 'post__in',
					)
				)
			);
			foreach ( $found as $post ) {
				$posts[ $post->ID ] = $post;
			}
		}
		$lists = array(
			array( 'post_status' => 'publish' ),
			array(
				'post_status' => array( 'draft', 'pending', 'future' ),
				'author'      => get_current_user_id(),
			),
		);
		$added = 0;
		foreach ( $lists as $list ) {
			foreach ( get_posts( array_merge( $args, $list ) ) as $post ) {
				if ( $added >= self::RELATION_MAX ) {
					break 2;
				}
				if ( ! isset( $posts[ $post->ID ] ) ) {
					$posts[ $post->ID ] = $post;
					++$added;
				}
			}
		}
		return array_values( $posts );
	}

	/**
	 * save_post: stores the submitted fields of a listing.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( null === ARNSMESU_Listings::profile( $post->post_type ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) );
		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $post_id ) ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is cleaned by its field type below.
		$input      = isset( $_POST[ self::INPUT ] ) && is_array( $_POST[ self::INPUT ] ) ? wp_unslash( $_POST[ self::INPUT ] ) : array();
		$definition = ARNSMESU_Listings::definition( $post->post_type );
		foreach ( $definition['fields'] as $key => $field ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = ARNSMESU_Listings_Fields::sanitize( $field, $input[ $key ] );
			if ( in_array( $field['type'], ARNSMESU_Listings_Fields::ID_TYPES, true ) ) {
				$value = implode( ',', self::allowed_ids( $field, ARNSMESU_Listings_Fields::id_list( $value ) ) );
			}
			$empty   = '' === $value || array() === $value;
			$default = isset( $field['default'] ) ? (string) $field['default'] : '';
			if ( $empty && '' === $default ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}
		ARNSMESU_Listings_Status::sync_from_fields( $post_id );
	}

	/**
	 * IDs a field may hold: images for image and gallery, attachments for file, posts of
	 * the related type for a relation.
	 *
	 * @param array $field Field definition.
	 * @param int[] $ids   IDs.
	 * @return int[]
	 */
	private static function allowed_ids( array $field, array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		_prime_post_caches( $ids, false, false );
		$allowed = array();
		foreach ( $ids as $id ) {
			$type = get_post_type( $id );
			if ( 'relation' === $field['type'] ) {
				$ok = $type === $field['related'];
			} elseif ( 'file' === $field['type'] ) {
				$ok = 'attachment' === $type;
			} else {
				$ok = 'attachment' === $type && wp_attachment_is_image( $id );
			}
			if ( $ok ) {
				$allowed[] = $id;
			}
		}
		$many = 'gallery' === $field['type'] || ( 'relation' === $field['type'] && ! empty( $field['multiple'] ) );
		return $many ? $allowed : array_slice( $allowed, 0, 1 );
	}
}
