<?php
/**
 * Listings (VDX-F-072 b, package LF2): what a listing shows — its card, price, badges,
 * location, card fields, key facts, gallery, the single details block and the comparison
 * table. The markup is in templates/listings/ (ARNSMESU_Listings_Frontend::template()).
 *
 * Privacy: a listing's e-mail is never printed; its phone only while the field that plays
 * the profile's "show_phone" role is on; its address only while the "show_address" role field
 * is on (a type without that role shows its address field as entered), else the map shows a
 * circle around coordinates rounded to two decimals and no street.
 *
 * Images: the first row of the first results block on a page loads at once (the first card
 * with fetchpriority="high"), the rest lazily; a listing without an image prints a CSS box
 * of the same aspect ratio, which makes no request.
 *
 * Hooks: filter arnsmesu/listings/card_fields ( $fields, $post_id, $profile ); actions
 * arnsmesu/listings/card_actions ( $post ) in the card, arnsmesu/listings/details_actions
 * ( $post ) and arnsmesu/listings/details_after ( $post ) in the details block.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Listings_Render {

	/** Cards whose image loads at once: the first row of the first results block. */
	const EAGER_CARDS = 3;

	/** Image size of the cards and the comparison table. */
	const CARD_SIZE = 'medium_large';

	/** sizes attribute of a card image (one to three columns). */
	const CARD_SIZES = '(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw';

	/** Image size of the gallery's main photo. */
	const MAIN_SIZE = 'large';

	/** Roles whose fields the facts table and the cards leave out (shown elsewhere or private). */
	const NOT_FACTS = array( 'price', 'price_period', 'price_on_request', 'old_price', 'lat', 'lng', 'show_address', 'gallery', 'video', 'tour', 'phone', 'show_phone', 'email', 'state', 'apply_url', 'apply_method', 'filled', 'salary_min', 'salary_max', 'salary_unit' );

	/** Field types never printed as a fact. */
	const NOT_FACT_TYPES = array( 'email', 'phone', 'image', 'gallery', 'file', 'url', 'rich' );

	/** @var int Cards that may still load their image at once in this request. */
	private static $eager_left = self::EAGER_CARDS;

	/** @var bool Whether an image of this request already has fetchpriority="high". */
	private static $priority_used = false;

	/** @var int Counter of element IDs of this request. */
	private static $counter = 0;

	/* Small values ------------------------------------------------------------------ */

	/**
	 * A new element ID, unique on the page.
	 *
	 * @param string $base Base, e.g. arnsmesu-lst-card.
	 * @return string
	 */
	public static function uid( $base ) {
		self::$counter++;
		return $base . '-' . self::$counter;
	}

	/**
	 * The title of a listing as plain text (entities decoded, no tags), for data and labels.
	 *
	 * @param WP_Post|int $post Post or ID.
	 * @return string
	 */
	public static function title_text( $post ) {
		return trim( html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * An amount in the listings currency: "USD 12,500" (two decimals only when there are cents).
	 *
	 * @param string|float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		$amount   = (float) $amount;
		$decimals = abs( $amount - round( $amount ) ) > 0.001 ? 2 : 0;
		/* translators: 1: currency code, 2: amount. */
		return sprintf( _x( '%1$s %2$s', 'currency code and amount', 'arn-smart-site-utilities-for-elementor' ), ARNSMESU_Listings::currency(), number_format_i18n( $amount, $decimals ) );
	}

	/* Price --------------------------------------------------------------------------- */

	/**
	 * The price of a listing in parts:
	 *   amount      formatted price or salary range, '' for none;
	 *   period      "Per month" and the like, '' for a one-off or total price;
	 *   old         previous price when it was higher, '' otherwise;
	 *   on_request  whether the profile's "Price on request" field is on.
	 *
	 * @param int $post_id Post ID.
	 * @return array{amount:string,period:string,old:string,on_request:bool}
	 */
	public static function price( $post_id ) {
		$parts   = array(
			'amount'     => '',
			'period'     => '',
			'old'        => '',
			'on_request' => false,
		);
		$profile = ARNSMESU_Listings::profile( (string) get_post_type( $post_id ) );
		if ( null === $profile ) {
			return $parts;
		}
		$roles = $profile['roles'];
		if ( '' !== $roles['price_on_request'] && '1' === ARNSMESU_Listings::field( $post_id, 'price_on_request' ) ) {
			$parts['on_request'] = true;
			return $parts;
		}
		$price = (string) ARNSMESU_Listings::field( $post_id, 'price' );
		if ( '' !== $price && is_numeric( $price ) ) {
			$parts['amount'] = self::money( $price );
			$old             = (string) ARNSMESU_Listings::field( $post_id, 'old_price' );
			if ( is_numeric( $old ) && (float) $old > (float) $price ) {
				$parts['old'] = self::money( $old );
			}
			$parts['period'] = self::period_text( $post_id, 'price_period' );
			return $parts;
		}
		$min = (string) ARNSMESU_Listings::field( $post_id, 'salary_min' );
		$max = (string) ARNSMESU_Listings::field( $post_id, 'salary_max' );
		if ( is_numeric( $min ) || is_numeric( $max ) ) {
			if ( is_numeric( $min ) && is_numeric( $max ) && (float) $max > (float) $min ) {
				/* translators: 1: lowest amount, 2: highest amount. */
				$parts['amount'] = sprintf( _x( '%1$s – %2$s', 'salary range', 'arn-smart-site-utilities-for-elementor' ), self::money( $min ), number_format_i18n( (float) $max ) );
			} else {
				$parts['amount'] = self::money( is_numeric( $min ) ? $min : $max );
			}
			$parts['period'] = self::period_text( $post_id, 'salary_unit' );
		}
		return $parts;
	}

	/**
	 * The label of a period role field, '' for a one-off or total price.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $role    price_period or salary_unit.
	 * @return string
	 */
	private static function period_text( $post_id, $role ) {
		$value = (string) ARNSMESU_Listings::field( $post_id, $role );
		if ( '' === $value || in_array( $value, array( 'once', 'total' ), true ) ) {
			return '';
		}
		$profile = ARNSMESU_Listings::profile( (string) get_post_type( $post_id ) );
		return ARNSMESU_Listings_Fields::text( $post_id, $profile['roles'][ $role ] );
	}

	/**
	 * The price as plain text: "USD 1,200 · Per month", "Price on request" or ''.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function price_text( $post_id ) {
		$price = self::price( $post_id );
		if ( $price['on_request'] ) {
			return __( 'Price on request', 'arn-smart-site-utilities-for-elementor' );
		}
		if ( '' === $price['amount'] ) {
			return '';
		}
		/* translators: 1: price, 2: period, e.g. Per month. */
		return '' === $price['period'] ? $price['amount'] : sprintf( _x( '%1$s · %2$s', 'price and period', 'arn-smart-site-utilities-for-elementor' ), $price['amount'], $price['period'] );
	}

	/**
	 * The price as HTML (escaped), '' when the listing has none.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function price_html( $post_id ) {
		$price = self::price( $post_id );
		if ( $price['on_request'] ) {
			return '<span class="arnsmesu-lst-price arnsmesu-lst-price--request">' . esc_html__( 'Price on request', 'arn-smart-site-utilities-for-elementor' ) . '</span>';
		}
		if ( '' === $price['amount'] ) {
			return '';
		}
		$html = '<span class="arnsmesu-lst-price"><span class="arnsmesu-lst-price__amount">' . esc_html( $price['amount'] ) . '</span>';
		if ( '' !== $price['period'] ) {
			$html .= ' <span class="arnsmesu-lst-price__period">' . esc_html( $price['period'] ) . '</span>';
		}
		if ( '' !== $price['old'] ) {
			$html .= ' <del class="arnsmesu-lst-price__old"><span class="arnsmesu-lst-sr">' . esc_html__( 'Previous price:', 'arn-smart-site-utilities-for-elementor' ) . ' </span>' . esc_html( $price['old'] ) . '</del>';
		}
		return $html . '</span>';
	}

	/**
	 * The badges of a listing: its state (or status) and "Price drop".
	 *
	 * @param int $post_id Post ID.
	 * @return string Escaped HTML.
	 */
	public static function badges( $post_id ) {
		$html  = ARNSMESU_Listings_Status::badge( $post_id );
		$price = self::price( $post_id );
		if ( '' !== $price['old'] && '' === ARNSMESU_Listings_Status::state( $post_id ) ) {
			$html .= '<span class="arnsmesu-lst-badge arnsmesu-lst-badge--drop">' . esc_html__( 'Price drop', 'arn-smart-site-utilities-for-elementor' ) . '</span>';
		}
		return $html;
	}

	/* Privacy and place ----------------------------------------------------------------- */

	/**
	 * Whether the listing's exact address may be shown: the "show_address" role field is on,
	 * or the type has no such role.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function address_public( $post_id ) {
		$profile = ARNSMESU_Listings::profile( (string) get_post_type( $post_id ) );
		if ( null === $profile ) {
			return false;
		}
		return '' === $profile['roles']['show_address'] || '1' === ARNSMESU_Listings::field( $post_id, 'show_address' );
	}

	/**
	 * The phone number to print, '' unless the "show_phone" role field is on.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function phone( $post_id ) {
		$profile = ARNSMESU_Listings::profile( (string) get_post_type( $post_id ) );
		if ( null === $profile || '' === $profile['roles']['show_phone'] || '1' !== ARNSMESU_Listings::field( $post_id, 'show_phone' ) ) {
			return '';
		}
		return trim( (string) ARNSMESU_Listings::field( $post_id, 'phone' ) );
	}

	/**
	 * Where the listing is, as plain text: the address (when public), the city and the region;
	 * without them the listing's term of the type's location taxonomy.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function location_text( $post_id ) {
		$parts = array();
		$roles = self::address_public( $post_id ) ? array( 'address', 'city', 'region' ) : array( 'city', 'region' );
		foreach ( $roles as $role ) {
			$value = trim( (string) ARNSMESU_Listings::field( $post_id, $role ) );
			if ( '' !== $value && ! in_array( $value, $parts, true ) ) {
				$parts[] = $value;
			}
		}
		if ( array() !== $parts ) {
			return implode( ', ', $parts );
		}
		foreach ( get_object_taxonomies( (string) get_post_type( $post_id ) ) as $taxonomy ) {
			if ( '_location' !== substr( $taxonomy, -9 ) ) {
				continue;
			}
			$terms = get_the_terms( $post_id, $taxonomy );
			if ( is_array( $terms ) && array() !== $terms ) {
				$term  = $terms[0];
				$names = array( $term->name );
				if ( $term->parent ) {
					$parent = get_term( $term->parent, $taxonomy );
					if ( $parent instanceof WP_Term ) {
						$names[] = $parent->name;
					}
				}
				return implode( ', ', $names );
			}
		}
		return '';
	}

	/**
	 * Whether a field of a listing may be printed as a card field or a fact. Fields the module
	 * fills are left out, except the listing's reference ("ref" role).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Field key.
	 * @return bool
	 */
	public static function public_field( $post_id, $key ) {
		$post_type = (string) get_post_type( $post_id );
		$profile   = ARNSMESU_Listings::profile( $post_type );
		$field     = ARNSMESU_Listings_Fields::definition( $post_type, $key );
		if ( null === $profile || null === $field || in_array( $field['type'], self::NOT_FACT_TYPES, true ) ) {
			return false;
		}
		if ( ! empty( $field['system'] ) && $key !== $profile['roles']['ref'] ) {
			return false;
		}
		foreach ( self::NOT_FACTS as $role ) {
			if ( $key === $profile['roles'][ $role ] ) {
				return false;
			}
		}
		return $key !== $profile['roles']['address'] || self::address_public( $post_id );
	}

	/* Fields ---------------------------------------------------------------------------- */

	/**
	 * The card fields of a listing: up to four of the profile's "card" fields that have a value.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,array{label:string,value:string}> Field key => label and text.
	 */
	public static function card_fields( $post_id ) {
		$post_type = (string) get_post_type( $post_id );
		$profile   = ARNSMESU_Listings::profile( $post_type );
		$fields    = array();
		if ( null === $profile ) {
			return $fields;
		}
		// The place fields are on the card's location line.
		$place = array( $profile['roles']['address'], $profile['roles']['city'], $profile['roles']['region'] );
		foreach ( array_slice( $profile['card'], 0, 4 ) as $key ) {
			$row = in_array( $key, $place, true ) ? null : self::fact_row( $post_id, $post_type, $key );
			if ( null !== $row ) {
				$fields[ $key ] = $row;
			}
		}

		/**
		 * The fields printed on a listing card.
		 *
		 * @param array $fields  Field key => array( label, value ) (plain text).
		 * @param int   $post_id Post ID.
		 * @param array $profile Profile of the listing's type.
		 */
		$fields = apply_filters( 'arnsmesu/listings/card_fields', $fields, $post_id, $profile );
		return is_array( $fields ) ? array_slice( $fields, 0, 4, true ) : array();
	}

	/**
	 * The key facts of a listing: the profile's "facts" fields, or every field of the type,
	 * that may be printed and have a value.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string,array{label:string,value:string}>
	 */
	public static function facts( $post_id ) {
		$post_type  = (string) get_post_type( $post_id );
		$profile    = ARNSMESU_Listings::profile( $post_type );
		$definition = ARNSMESU_Listings::definition( $post_type );
		if ( null === $profile || null === $definition ) {
			return array();
		}
		$keys  = array() !== $profile['facts'] ? $profile['facts'] : array_keys( $definition['fields'] );
		$facts = array();
		foreach ( $keys as $key ) {
			$row = self::fact_row( $post_id, $post_type, $key );
			if ( null !== $row ) {
				$facts[ $key ] = $row;
			}
		}
		return $facts;
	}

	/**
	 * One printable field of a listing; null when it may not be printed or is empty (a Yes/No
	 * field that is off counts as empty).
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type.
	 * @param string $key       Field key.
	 * @return array{label:string,value:string}|null
	 */
	private static function fact_row( $post_id, $post_type, $key ) {
		if ( ! self::public_field( $post_id, $key ) ) {
			return null;
		}
		$field   = ARNSMESU_Listings_Fields::definition( $post_type, $key );
		$profile = ARNSMESU_Listings::profile( $post_type );
		if ( 'toggle' === $field['type'] && '1' !== ARNSMESU_Listings_Fields::get( $post_id, $key ) ) {
			return null;
		}
		if ( $key === $profile['roles']['year'] ) {
			// A year without a thousands separator.
			$text = trim( (string) ARNSMESU_Listings_Fields::get( $post_id, $key ) );
		} else {
			$text = trim( ARNSMESU_Listings_Fields::text( $post_id, $key ) );
		}
		if ( '' === $text ) {
			return null;
		}
		return array(
			'label' => $field['label'],
			'value' => $text,
		);
	}

	/* Images ------------------------------------------------------------------------------- */

	/**
	 * The images of a listing: the featured image, then the gallery role field, each once.
	 *
	 * @param int $post_id Post ID.
	 * @return int[] Attachment IDs of images.
	 */
	public static function image_ids( $post_id ) {
		$ids   = array();
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb ) {
			$ids[] = $thumb;
		}
		$ids = array_merge( $ids, ARNSMESU_Listings_Fields::id_list( ARNSMESU_Listings::field( $post_id, 'gallery' ) ) );
		$ids = array_values( array_unique( $ids ) );
		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}
		return array_values( array_filter( $ids, 'wp_attachment_is_image' ) );
	}

	/**
	 * The first image of a listing (featured image, else the first image of the gallery), 0
	 * for none.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public static function first_image( $post_id ) {
		$thumb      = (int) get_post_thumbnail_id( $post_id );
		$candidates = array_merge( $thumb ? array( $thumb ) : array(), ARNSMESU_Listings_Fields::id_list( ARNSMESU_Listings::field( $post_id, 'gallery' ) ) );
		foreach ( $candidates as $id ) {
			if ( wp_attachment_is_image( $id ) ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/**
	 * Loads the posts and meta of the first image candidates of listings in one query each.
	 *
	 * @param int[] $post_ids Listings whose meta is cached.
	 * @return void
	 */
	private static function prime_images( array $post_ids ) {
		$ids = array();
		foreach ( $post_ids as $post_id ) {
			$thumb   = (int) get_post_thumbnail_id( $post_id );
			$gallery = ARNSMESU_Listings_Fields::id_list( ARNSMESU_Listings::field( $post_id, 'gallery' ) );
			$ids[]   = $thumb ? $thumb : ( array() !== $gallery ? $gallery[0] : 0 );
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( array() !== $ids ) {
			_prime_post_caches( $ids, false, true );
		}
	}

	/**
	 * An image tag with width, height and the loading hints.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $size          Image size.
	 * @param array  $attr          Attributes: class, sizes, alt, loading (eager | lazy), fetchpriority.
	 * @return string '' when the attachment has no image.
	 */
	public static function image( $attachment_id, $size, array $attr ) {
		$attr = array_merge(
			array(
				'decoding' => 'async',
				'loading'  => 'lazy',
			),
			$attr
		);
		if ( 'eager' === $attr['loading'] && ! isset( $attr['fetchpriority'] ) ) {
			// No automatic fetchpriority="high" by WordPress on the other eager images: the module chose its one image.
			$attr['fetchpriority'] = 'auto';
		}
		return (string) wp_get_attachment_image( (int) $attachment_id, $size, false, $attr );
	}

	/**
	 * The image of a card: eager for the first row of the page's first results block (the
	 * first one with fetchpriority="high"), lazy otherwise; a placeholder box without an image.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $lazy    Always lazy (lists built later, e.g. by REST).
	 * @return string Escaped HTML.
	 */
	public static function card_image( $post_id, $lazy = false ) {
		$image = self::first_image( $post_id );
		$html  = '';
		if ( $image ) {
			$attr = array(
				'class' => 'arnsmesu-lst-card__img',
				'sizes' => self::CARD_SIZES,
				'alt'   => '',
			);
			if ( ! $lazy && self::$eager_left > 0 ) {
				self::$eager_left--;
				$attr['loading'] = 'eager';
				if ( ! self::$priority_used ) {
					self::$priority_used   = true;
					$attr['fetchpriority'] = 'high';
				}
			}
			$html = self::image( $image, self::CARD_SIZE, $attr );
		} elseif ( ! $lazy && self::$eager_left > 0 ) {
			// A card without an image still takes its place in the first row.
			self::$eager_left--;
		}
		return '' !== $html ? $html : '<span class="arnsmesu-lst-card__placeholder" aria-hidden="true"></span>';
	}

	/**
	 * The gallery of a listing for the details template: per image the main tag (the first
	 * eager with fetchpriority="high"), the thumbnail tag and the data the script swaps in.
	 *
	 * @param int $post_id Post ID.
	 * @return array[] Each: id, main, thumb, full, src, srcset, sizes, width, height, alt.
	 */
	public static function gallery( $post_id ) {
		$items = array();
		$title = self::title_text( $post_id );
		foreach ( self::image_ids( $post_id ) as $index => $id ) {
			$src = wp_get_attachment_image_src( $id, self::MAIN_SIZE );
			if ( ! is_array( $src ) ) {
				continue;
			}
			$alt   = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
			$alt   = '' !== $alt ? $alt : $title;
			$sizes = '(min-width: 1024px) 66vw, 100vw';
			$attr  = array(
				'class' => 'arnsmesu-lst-gallery__img',
				'sizes' => $sizes,
				'alt'   => $alt,
			);
			if ( 0 === $index ) {
				$attr['loading'] = 'eager';
				if ( ! self::$priority_used ) {
					self::$priority_used   = true;
					$attr['fetchpriority'] = 'high';
				}
			}
			$full    = wp_get_attachment_image_src( $id, 'full' );
			$items[] = array(
				'id'     => $id,
				'main'   => 0 === $index ? self::image( $id, self::MAIN_SIZE, $attr ) : '',
				'thumb'  => self::image(
					$id,
					'thumbnail',
					array(
						'class' => 'arnsmesu-lst-gallery__thumb-img',
						'alt'   => '',
					)
				),
				'full'   => is_array( $full ) ? $full[0] : $src[0],
				'src'    => $src[0],
				'srcset' => (string) wp_get_attachment_image_srcset( $id, self::MAIN_SIZE ),
				'sizes'  => $sizes,
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'alt'    => $alt,
			);
		}
		return $items;
	}

	/* Blocks ----------------------------------------------------------------------------------- */

	/**
	 * The favorite and compare buttons of a listing (by its profile), pressed when the listing
	 * is in the signed-in user's list.
	 *
	 * @param WP_Post $post Listing.
	 * @return string Escaped HTML.
	 */
	public static function list_buttons( WP_Post $post ) {
		$profile = ARNSMESU_Listings::profile( $post->post_type );
		if ( null === $profile ) {
			return '';
		}
		$lists = ARNSMESU_Listings_Favorites::lists( get_current_user_id() );
		$title = self::title_text( $post );
		$html  = '';
		if ( ! empty( $profile['favorites'] ) ) {
			$pressed = in_array( $post->ID, $lists['favorites'], true ) ? 'true' : 'false';
			$html   .= '<button type="button" class="arnsmesu-lst-save" data-arnsmesu-list="favorites" data-id="' . esc_attr( (string) $post->ID ) . '" data-type="' . esc_attr( $post->post_type ) . '" aria-pressed="' . $pressed . '">'
				. '<svg class="arnsmesu-lst-save__icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M12 20.3 4.6 13a4.6 4.6 0 0 1 6.5-6.6l.9.9.9-.9a4.6 4.6 0 0 1 6.5 6.6Z"/></svg>'
				/* translators: %s: title of a listing. */
				. '<span class="arnsmesu-lst-sr">' . esc_html( sprintf( __( 'Save %s', 'arn-smart-site-utilities-for-elementor' ), $title ) ) . '</span>'
				. '</button>';
		}
		if ( ! empty( $profile['compare'] ) ) {
			$pressed = in_array( $post->ID, $lists['compare'], true ) ? 'true' : 'false';
			$html   .= '<button type="button" class="arnsmesu-lst-compare-toggle" data-arnsmesu-list="compare" data-id="' . esc_attr( (string) $post->ID ) . '" data-type="' . esc_attr( $post->post_type ) . '" aria-pressed="' . $pressed . '">'
				. esc_html__( 'Compare', 'arn-smart-site-utilities-for-elementor' )
				. '<span class="arnsmesu-lst-sr"> ' . esc_html( $title ) . '</span>'
				. '</button>';
		}
		return $html;
	}

	/**
	 * A listing card (templates/listings/card.php).
	 *
	 * @param WP_Post $post Listing.
	 * @param array   $args heading (h2 … h6), lazy (bool).
	 * @return string
	 */
	public static function card( WP_Post $post, array $args = array() ) {
		$args    = array_merge(
			array(
				'heading' => 'h3',
				'lazy'    => false,
			),
			$args
		);
		$heading = in_array( $args['heading'], array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $args['heading'] : 'h3';
		return ARNSMESU_Listings_Frontend::template(
			'card',
			array(
				'post'     => $post,
				'id'       => self::uid( 'arnsmesu-lst-card' ),
				'url'      => get_permalink( $post ),
				'heading'  => $heading,
				'image'    => self::card_image( $post->ID, (bool) $args['lazy'] ),
				'badges'   => self::badges( $post->ID ),
				'price'    => self::price_html( $post->ID ),
				'location' => self::location_text( $post->ID ),
				'fields'   => self::card_fields( $post->ID ),
				'buttons'  => self::list_buttons( $post ),
			)
		);
	}

	/**
	 * A grid of cards.
	 *
	 * @param WP_Post[] $posts Listings.
	 * @param array     $args  Card arguments (card()).
	 * @return string
	 */
	public static function grid( array $posts, array $args = array() ) {
		$ids = wp_list_pluck( $posts, 'ID' );
		if ( array() === $ids ) {
			return '';
		}
		update_postmeta_cache( $ids );
		self::prime_images( $ids );
		$html = '<ul class="arnsmesu-lst-grid" role="list">';
		foreach ( $posts as $post ) {
			$html .= '<li class="arnsmesu-lst-grid__item">' . self::card( $post, $args ) . '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Page links: previous, numbers around the current page, next.
	 *
	 * @param int      $current Current page.
	 * @param int      $total   Pages.
	 * @param callable $link    function( int $page ): string URL.
	 * @return string Escaped HTML, '' for one page.
	 */
	public static function pages( $current, $total, $link ) {
		$current = max( 1, (int) $current );
		$total   = (int) $total;
		if ( $total < 2 ) {
			return '';
		}
		$items = array();
		if ( $current > 1 ) {
			$items[] = '<a class="arnsmesu-lst-pages__link" rel="prev" href="' . esc_url( call_user_func( $link, $current - 1 ) ) . '">' . esc_html__( 'Previous', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		$from = max( 1, $current - 2 );
		$to   = min( $total, $current + 2 );
		if ( $from > 1 ) {
			$items[] = '<a class="arnsmesu-lst-pages__link" href="' . esc_url( call_user_func( $link, 1 ) ) . '">' . esc_html( number_format_i18n( 1 ) ) . '</a>';
			if ( $from > 2 ) {
				$items[] = '<span class="arnsmesu-lst-pages__gap" aria-hidden="true">…</span>';
			}
		}
		for ( $page = $from; $page <= $to; $page++ ) {
			if ( $page === $current ) {
				$items[] = '<span class="arnsmesu-lst-pages__link is-current" aria-current="page">' . esc_html( number_format_i18n( $page ) ) . '</span>';
			} else {
				$items[] = '<a class="arnsmesu-lst-pages__link" href="' . esc_url( call_user_func( $link, $page ) ) . '">' . esc_html( number_format_i18n( $page ) ) . '</a>';
			}
		}
		if ( $to < $total ) {
			if ( $to < $total - 1 ) {
				$items[] = '<span class="arnsmesu-lst-pages__gap" aria-hidden="true">…</span>';
			}
			$items[] = '<a class="arnsmesu-lst-pages__link" href="' . esc_url( call_user_func( $link, $total ) ) . '">' . esc_html( number_format_i18n( $total ) ) . '</a>';
		}
		if ( $current < $total ) {
			$items[] = '<a class="arnsmesu-lst-pages__link" rel="next" href="' . esc_url( call_user_func( $link, $current + 1 ) ) . '">' . esc_html__( 'Next', 'arn-smart-site-utilities-for-elementor' ) . '</a>';
		}
		return '<nav class="arnsmesu-lst-pages" aria-label="' . esc_attr__( 'Listing pages', 'arn-smart-site-utilities-for-elementor' ) . '">' . implode( '', $items ) . '</nav>';
	}

	/**
	 * The details block of a listing (templates/listings/details.php): gallery, head (title,
	 * badges, price, place, phone, video and tour links, list buttons), key facts, the post
	 * content when asked, map, the details_actions area and details_after.
	 *
	 * @param WP_Post $post Listing.
	 * @param array   $args title (print the title as h1), content (print the post content
	 *                      after the facts; the page's own layout).
	 * @return string '' for a password-protected listing.
	 */
	public static function details( WP_Post $post, array $args = array() ) {
		$profile = ARNSMESU_Listings::profile( $post->post_type );
		if ( null === $profile || post_password_required( $post ) ) {
			return '';
		}
		$args = array_merge(
			array(
				'title'   => false,
				'content' => false,
			),
			$args
		);
		$map  = '';
		if ( ! empty( $profile['map'] ) ) {
			$point = ARNSMESU_Listings_Map::point( $post->ID );
			if ( null !== $point ) {
				$map = ARNSMESU_Listings_Map::render( array( $point ), __( 'Map of the listing’s location', 'arn-smart-site-utilities-for-elementor' ) );
			}
		}
		$video = (string) ARNSMESU_Listings::field( $post->ID, 'video' );
		$tour  = (string) ARNSMESU_Listings::field( $post->ID, 'tour' );
		return ARNSMESU_Listings_Frontend::template(
			'details',
			array(
				'post'     => $post,
				'id'       => self::uid( 'arnsmesu-lst-details' ),
				'title'    => (bool) $args['title'],
				'content'  => (bool) $args['content'],
				'gallery'  => self::gallery( $post->ID ),
				'badges'   => self::badges( $post->ID ),
				'price'    => self::price_html( $post->ID ),
				'location' => self::location_text( $post->ID ),
				'phone'    => self::phone( $post->ID ),
				'video'    => wp_http_validate_url( $video ) ? $video : '',
				'tour'     => wp_http_validate_url( $tour ) ? $tour : '',
				'buttons'  => self::list_buttons( $post ),
				'facts'    => self::facts( $post->ID ),
				'map'      => $map,
			)
		);
	}

	/**
	 * The comparison table of published listings of one type (templates/listings/compare.php):
	 * a column per listing, a row per field that one of them has.
	 *
	 * @param WP_Post[] $posts Listings of one type, in order.
	 * @return string
	 */
	public static function compare_table( array $posts ) {
		if ( array() === $posts ) {
			return '';
		}
		$ids = wp_list_pluck( $posts, 'ID' );
		update_postmeta_cache( $ids );
		self::prime_images( $ids );
		$columns = array();
		$rows    = array(
			'price' => array(
				'label'  => __( 'Price', 'arn-smart-site-utilities-for-elementor' ),
				'values' => array(),
			),
		);
		foreach ( $posts as $post ) {
			$columns[ $post->ID ] = array(
				'post'  => $post,
				'url'   => get_permalink( $post ),
				'image' => self::card_image( $post->ID, true ),
			);

			$rows['price']['values'][ $post->ID ] = self::price_text( $post->ID );
			foreach ( self::facts( $post->ID ) as $key => $fact ) {
				if ( ! isset( $rows[ $key ] ) ) {
					$rows[ $key ] = array(
						'label'  => $fact['label'],
						'values' => array(),
					);
				}
				$rows[ $key ]['values'][ $post->ID ] = $fact['value'];
			}
		}
		if ( array() === array_filter( $rows['price']['values'] ) ) {
			unset( $rows['price'] );
		}
		return ARNSMESU_Listings_Frontend::template(
			'compare',
			array(
				'columns' => $columns,
				'rows'    => $rows,
			)
		);
	}
}
