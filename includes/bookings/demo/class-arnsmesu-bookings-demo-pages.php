<?php
/**
 * Bookings demo (VDX-F-072 c): the bookings writer's part of the demo step "pages" — the
 * "new:" parts of the bookings demos (ARNSMESU_Setup_Demo_Pages calls part() for each and puts
 * the section's heading above what it gives):
 *
 * - "hc-booking", "lf-booking", "booking": the ARN Appointment Booking widget, the visitor
 *   choosing the service (the services are those the step "bookings_setup" put on the one
 *   Calendar) or a link choosing it (from_address: the "Book this class" of the timetable);
 * - "timetable": the ARN Class Timetable widget, its today or week view, with the sessions the
 *   weekly programme opened; "Book this class" leads to the demo's booking page, the today
 *   view's link to the timetable page.
 *   While online booking is off these widgets are not there: they are left out of the page with
 *   a note that says how to add them;
 * - "record-cards": the plan's records as ARN Feature Block cards (departments, services,
 *   practice areas, classes, sessions and prices), each with its details line, in groups under
 *   their own heading where the plan groups them, with a "Book" button to the booking page where
 *   the plan has one;
 * - "profile-cards": the plan's profiles (clinicians, lawyers, coaches, a studio's team) as ARN
 *   Team Members with their portrait, without a profile page;
 * - "portfolio-grid": the plan's projects as image cards of ARN Feature Block (image, title,
 *   excerpt, category);
 * - "text-blocks": the headings, paragraphs and lists of a policy page in a text widget;
 * - "widget-arnsmesu-announcement-bar": ARN Announcement Bar with the plan's message, in the
 *   page and not closable (an emergency notice);
 * - "widget-image-gallery": Elementor's Image Gallery with the gallery's images, opening in
 *   Elementor's lightbox.
 * A button of the section ("button") becomes an ARN Button below the part when it leads to a
 * page of the site. An image the media step has not imported yet is an empty slot named for
 * ARNSMESU_Setup_Demo_Pages::refresh_images().
 *
 * The texts come from the install data as tools/bookings-demo-build-free.js wrote them.
 *
 * @package ARN_Smart_Elementor_Site_Utilities
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ARNSMESU_Bookings_Demo_Pages {

	/** The booking form's widget. */
	const BOOKING_WIDGET = 'arnsmesu-booking';

	/** The class timetable's widget. */
	const TIMETABLE_WIDGET = 'arnsmesu-booking-timetable';

	/** Texts of the class timetable widget the install data may give. */
	const TIMETABLE_TEXTS = array( 'this_week', 'next_week', 'class_filter_label', 'all_classes', 'spaces', 'full_text', 'dialog_button', 'dialog_payment', 'screen_reader_row', 'empty', 'empty_today', 'link_text' );

	/**
	 * Writer "parts": the elements of a "new:" part.
	 *
	 * @param array $section Plan section.
	 * @param array $texts   Plan texts.
	 * @param array $context Pages context (ARNSMESU_Setup_Demo_Pages).
	 * @return array|null Elementor elements, null when the part is not one of this writer.
	 */
	public static function part( array $section, array $texts, array $context ) {
		switch ( substr( (string) $section['free_source'], 4 ) ) {
			case 'hc-booking':
			case 'lf-booking':
			case 'booking':
				return self::booking( $texts, $context );
			case 'timetable':
				return self::timetable( $section, $texts, $context );
			case 'record-cards':
				return self::with_button( self::record_cards( $texts, $context ), $texts, $context );
			case 'profile-cards':
				return self::with_button( self::profile_cards( $texts, $context ), $texts, $context );
			case 'portfolio-grid':
				return self::with_button( self::portfolio_grid( $texts, $context ), $texts, $context );
			case 'text-blocks':
				return self::text_blocks( $texts );
			case 'widget-arnsmesu-announcement-bar':
				return self::announcement( $texts, $context );
			case 'widget-image-gallery':
				return self::gallery( $section, $context );
		}
		return null;
	}

	/* Parts --------------------------------------------------------------------------------- */

	/**
	 * The booking form: every service of the Calendar, or the one a link chooses (the
	 * timetable's "Book this class"); the plan's button text.
	 *
	 * @param array $texts   Plan texts.
	 * @param array $context Pages context.
	 * @return array[]
	 */
	private static function booking( array $texts, array $context ) {
		if ( ! ARNSMESU_Setup_Demo_Pages::widget_exists( self::BOOKING_WIDGET ) ) {
			ARNSMESU_Setup_Demo::note(
				/* translators: %s: page title. */
				sprintf( __( 'Online booking is off, so the booking form was left out of the page "%s". Turn Appointments on in Smart Features, then add the ARN Appointment Booking widget to the page.', 'arn-smart-site-utilities-for-elementor' ), self::page_title( $context ) )
			);
			return array();
		}
		return array(
			ARNSMESU_Setup_Demo_Pages::widget(
				self::BOOKING_WIDGET,
				array(
					'service'      => '0',
					'from_address' => 'yes',
					'heading'      => '',
					'button_text'  => self::text( $texts, 'button' ),
				)
			),
		);
	}

	/**
	 * The class timetable: its view, its texts, the demo's booking page for "Book this class"
	 * and, in the today view, the link to the timetable page.
	 *
	 * @param array $section Plan section (settings: view, max_rows, link_page, book_page).
	 * @param array $texts   Plan texts.
	 * @param array $context Pages context.
	 * @return array[]
	 */
	private static function timetable( array $section, array $texts, array $context ) {
		if ( ! ARNSMESU_Setup_Demo_Pages::widget_exists( self::TIMETABLE_WIDGET ) ) {
			ARNSMESU_Setup_Demo::note(
				/* translators: %s: page title. */
				sprintf( __( 'Online booking is off, so the class timetable was left out of the page "%s". Turn Appointments on in Smart Features, then add the ARN Class Timetable widget to the page.', 'arn-smart-site-utilities-for-elementor' ), self::page_title( $context ) )
			);
			return array();
		}
		$plan     = isset( $section['settings'] ) && is_array( $section['settings'] ) ? $section['settings'] : array();
		$view     = isset( $plan['view'] ) && 'today' === $plan['view'] ? 'today' : 'week';
		$settings = array(
			'view'      => $view,
			'book_page' => ARNSMESU_Setup_Demo_Pages::url_control( self::page_url( self::text( $plan, 'book_page' ), $context ) ),
		);
		if ( 'today' === $view ) {
			// The plan's timetable page, else the page the link text names.
			$url = self::page_url( self::text( $plan, 'link_page' ), $context );
			if ( '' === $url && '' !== self::text( $texts, 'link_text' ) ) {
				$url = ARNSMESU_Setup_Demo_Pages::link( self::text( $texts, 'link_text' ), $context );
			}
			$settings['max_rows'] = isset( $plan['max_rows'] ) ? max( 1, (int) $plan['max_rows'] ) : 6;
			$settings['link']     = ARNSMESU_Setup_Demo_Pages::url_control( $url );
		}
		foreach ( self::TIMETABLE_TEXTS as $key ) {
			if ( '' !== self::text( $texts, $key ) ) {
				$settings[ $key ] = self::text( $texts, $key );
			}
		}
		return array( ARNSMESU_Setup_Demo_Pages::widget( self::TIMETABLE_WIDGET, $settings ) );
	}

	/**
	 * Record cards: per group an ARN Advanced Heading (when the group has a title) and an ARN
	 * Feature Block of its cards (title, text, details line; a button to the booking page or to
	 * the card's own page).
	 *
	 * @param array $texts   Plan texts (groups, book).
	 * @param array $context Pages context.
	 * @return array[]
	 */
	private static function record_cards( array $texts, array $context ) {
		$book     = self::text( $texts, 'book' );
		$book_url = '' !== $book ? ARNSMESU_Setup_Demo_Pages::link( $book, $context ) : '';
		$elements = array();
		foreach ( isset( $texts['groups'] ) && is_array( $texts['groups'] ) ? $texts['groups'] : array() as $group ) {
			$cards = is_array( $group ) && isset( $group['cards'] ) && is_array( $group['cards'] ) ? array_values( $group['cards'] ) : array();
			if ( ! $cards ) {
				continue;
			}
			$title = self::text( $group, 'title' );
			if ( '' !== $title ) {
				$elements[] = ARNSMESU_Setup_Demo_Pages::widget( 'arnsmesu-advanced-heading', self::heading( $title, self::text( $group, 'text' ) ) );
			}
			$rows    = array();
			$buttons = false;
			foreach ( $cards as $index => $card ) {
				$own    = self::text( $card, 'button' );
				$label  = '' !== $own ? $own : $book;
				$url    = '' !== $own ? ARNSMESU_Setup_Demo_Pages::link( $own, $context ) : $book_url;
				$rows[] = array(
					'_id'          => self::row_id( 'card', $index, $card ),
					'number'       => '',
					'title'        => self::text( $card, 'title' ),
					'description'  => self::text( $card, 'text' ),
					'meta_line'    => self::text( $card, 'details' ),
					'link'         => ARNSMESU_Setup_Demo_Pages::url_control( $url ),
					'button_label' => '' !== $url ? $label : '',
				);
				$buttons = $buttons || '' !== $url;
			}
			$elements[] = ARNSMESU_Setup_Demo_Pages::widget(
				'arnsmesu-feature-block',
				array(
					'items'       => $rows,
					'columns'     => self::columns( count( $rows ) ),
					'show_number' => '',
					'show_button' => $buttons ? 'yes' : '',
				)
			);
		}
		return $elements;
	}

	/**
	 * Profile cards: ARN Team Members with each person's name, role, short biography and
	 * portrait; no profile page (this plugin has none).
	 *
	 * @param array $texts   Plan texts (members).
	 * @param array $context Pages context.
	 * @return array[]
	 */
	private static function profile_cards( array $texts, array $context ) {
		$members = isset( $texts['members'] ) && is_array( $texts['members'] ) ? array_values( $texts['members'] ) : array();
		$rows    = array();
		$marks   = array();
		foreach ( $members as $index => $member ) {
			$row   = array(
				'_id'          => self::row_id( 'member', $index, $member ),
				'name'         => self::text( $member, 'name' ),
				'role'         => self::text( $member, 'role' ),
				'subtitle'     => '',
				'bio'          => self::text( $member, 'bio' ),
				'profile_link' => ARNSMESU_Setup_Demo_Pages::url_control( '' ),
				'photo'        => self::empty_media(),
			);
			$photo = self::text( $member, 'photo' );
			if ( '' !== $photo ) {
				$media = self::media( $photo, $context );
				if ( $media ) {
					$row['photo'] = $media;
				} else {
					$marks[ 'members.' . $index . '.photo' ] = $photo;
				}
			}
			$rows[] = $row;
		}
		if ( ! $rows ) {
			return array();
		}
		$settings = array_merge(
			self::no_intro(),
			array(
				'members' => $rows,
				'columns' => self::columns( count( $rows ) ),
			)
		);
		if ( $marks ) {
			$settings[ ARNSMESU_Setup_Demo_Pages::IMAGE_MARK ] = $marks;
		}
		return array( ARNSMESU_Setup_Demo_Pages::widget( 'arnsmesu-team-members', $settings ) );
	}

	/**
	 * The projects of a portfolio as image cards of ARN Feature Block: image, title, excerpt and
	 * category.
	 *
	 * @param array $texts   Plan texts (projects).
	 * @param array $context Pages context.
	 * @return array[]
	 */
	private static function portfolio_grid( array $texts, array $context ) {
		$projects = isset( $texts['projects'] ) && is_array( $texts['projects'] ) ? array_values( $texts['projects'] ) : array();
		$rows     = array();
		$marks    = array();
		foreach ( $projects as $index => $project ) {
			$row   = array(
				'_id'          => self::row_id( 'project', $index, $project ),
				'number'       => '',
				'title'        => self::text( $project, 'title' ),
				'description'  => self::text( $project, 'text' ),
				'meta_line'    => self::text( $project, 'details' ),
				'link'         => ARNSMESU_Setup_Demo_Pages::url_control( '' ),
				'button_label' => '',
				'image'        => self::empty_media(),
			);
			$image = self::text( $project, 'image' );
			if ( '' !== $image ) {
				$media = self::media( $image, $context );
				if ( $media ) {
					$row['image'] = $media;
				} else {
					$marks[ 'items.' . $index . '.image' ] = $image;
				}
			}
			$rows[] = $row;
		}
		if ( ! $rows ) {
			return array();
		}
		$settings = array(
			'items'       => $rows,
			'layout'      => 'image-card',
			'media_type'  => 'image',
			'columns'     => self::columns( count( $rows ) ),
			'show_number' => '',
			'show_button' => '',
		);
		if ( $marks ) {
			$settings[ ARNSMESU_Setup_Demo_Pages::IMAGE_MARK ] = $marks;
		}
		return array( ARNSMESU_Setup_Demo_Pages::widget( 'arnsmesu-feature-block', $settings ) );
	}

	/**
	 * A policy page's blocks (heading, paragraphs, a list) in one text widget; the page title
	 * above them is the page's h1 (ARNSMESU_Setup_Demo_Pages).
	 *
	 * @param array $texts Plan texts (blocks).
	 * @return array[]
	 */
	private static function text_blocks( array $texts ) {
		$html = '';
		foreach ( isset( $texts['blocks'] ) && is_array( $texts['blocks'] ) ? $texts['blocks'] : array() as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$heading = self::text( $block, 'heading' );
			if ( '' !== $heading ) {
				$html .= '<h2>' . esc_html( $heading ) . '</h2>';
			}
			$html .= self::paragraphs( self::text( $block, 'text' ) );
			$items = isset( $block['items'] ) && is_array( $block['items'] ) ? array_filter( $block['items'], 'is_string' ) : array();
			if ( $items ) {
				$html .= '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $items ) ) . '</li></ul>';
			}
		}
		return '' !== $html ? array( ARNSMESU_Setup_Demo_Pages::text( $html ) ) : array();
	}

	/**
	 * ARN Announcement Bar with the plan's message in the page (not sticky, not closable: an
	 * emergency notice stays), its link when it leads to a page of the site.
	 *
	 * @param array $texts   Plan texts (text, link).
	 * @param array $context Pages context.
	 * @return array[]
	 */
	private static function announcement( array $texts, array $context ) {
		$message = self::text( $texts, 'text' );
		if ( '' === $message ) {
			return array();
		}
		$label = self::text( $texts, 'link' );
		$url   = '' !== $label ? ARNSMESU_Setup_Demo_Pages::link( $label, $context ) : '';
		return array(
			ARNSMESU_Setup_Demo_Pages::widget(
				'arnsmesu-announcement-bar',
				array(
					'message'      => esc_html( $message ),
					'button_label' => '' !== $url ? $label : '',
					'button_link'  => ARNSMESU_Setup_Demo_Pages::url_control( $url ),
					'position'     => 'inline',
					'allow_close'  => '',
				)
			),
		);
	}

	/**
	 * Elementor's Image Gallery with the gallery's images (each an empty slot until the pack
	 * arrives), opening in the lightbox.
	 *
	 * @param array $section Plan section (images).
	 * @param array $context Pages context.
	 * @return array[]
	 */
	private static function gallery( array $section, array $context ) {
		$images = isset( $section['images'] ) && is_array( $section['images'] ) ? array_values( array_filter( $section['images'], 'is_string' ) ) : array();
		if ( ! $images ) {
			return array();
		}
		$gallery = array();
		$marks   = array();
		foreach ( $images as $index => $image ) {
			$media = self::media( $image, $context );
			if ( $media ) {
				$gallery[ $index ] = array(
					'id'  => $media['id'],
					'url' => $media['url'],
				);
			} else {
				$marks[ 'wp_gallery.' . $index ] = $image;
			}
		}
		$settings = array(
			'wp_gallery'      => $gallery,
			'gallery_columns' => (string) min( 4, max( 2, count( $images ) ) ),
			'gallery_link'    => 'file',
			'open_lightbox'   => 'yes',
		);
		if ( $marks ) {
			$settings[ ARNSMESU_Setup_Demo_Pages::IMAGE_MARK ] = $marks;
		}
		return array( ARNSMESU_Setup_Demo_Pages::widget( 'image-gallery', $settings ) );
	}

	/* Helpers -------------------------------------------------------------------------------- */

	/**
	 * Elements of a part with an ARN Button below them for the section's button, when it leads
	 * to a page of the site.
	 *
	 * @param array[] $elements Elements of the part.
	 * @param array   $texts    Plan texts (button).
	 * @param array   $context  Pages context.
	 * @return array[]
	 */
	private static function with_button( array $elements, array $texts, array $context ) {
		$button = self::text( $texts, 'button' );
		$url    = $elements && '' !== $button ? ARNSMESU_Setup_Demo_Pages::link( $button, $context ) : '';
		if ( '' !== $url ) {
			$elements[] = ARNSMESU_Setup_Demo_Pages::button( $button, $url, 'outline' );
		}
		return $elements;
	}

	/**
	 * The address of a page of the demo by its key, '' when the run has no such page.
	 *
	 * @param string $key     Page key.
	 * @param array  $context Pages context (pages by key).
	 * @return string
	 */
	private static function page_url( $key, array $context ) {
		$key = sanitize_key( (string) $key );
		return '' !== $key && ! empty( $context['pages'][ $key ] ) ? (string) get_permalink( (int) $context['pages'][ $key ] ) : '';
	}

	/**
	 * The title of the page being built.
	 *
	 * @param array $context Pages context (titles, page).
	 * @return string
	 */
	private static function page_title( array $context ) {
		return isset( $context['page'], $context['titles'][ $context['page'] ] ) ? (string) $context['titles'][ $context['page'] ] : '';
	}

	/**
	 * ARN Advanced Heading settings of a group heading (h3, left) with its description.
	 *
	 * @param string $title       Heading.
	 * @param string $description Description, '' for none.
	 * @return array
	 */
	private static function heading( $title, $description ) {
		return array(
			'show_title'       => 'yes',
			'show_eyebrow'     => '',
			'eyebrow'          => '',
			'before'           => (string) $title,
			'highlight'        => '',
			'after'            => '',
			'tag'              => 'h3',
			'show_description' => '' !== (string) $description ? 'yes' : '',
			'description'      => (string) $description,
			'align'            => 'left',
		);
	}

	/**
	 * Intro settings of a widget with its own section heading, all empty (the section's heading
	 * is above it; no sample heading of the widget shows).
	 *
	 * @return array
	 */
	private static function no_intro() {
		return array(
			'section_eyebrow'     => '',
			'section_title'       => '',
			'section_subtitle'    => '',
			'section_description' => '',
		);
	}

	/**
	 * The Elementor media value of a demo image the media step imported, null while it is not
	 * there (the alternative text of the demo when the attachment has none).
	 *
	 * @param string $image_id Image ID of the demo.
	 * @param array  $context  Pages context (images by ID).
	 * @return array|null
	 */
	private static function media( $image_id, array $context ) {
		$attachment = (int) ARNSMESU_Setup_Demo::image_for( $image_id );
		if ( $attachment < 1 || ! wp_attachment_is_image( $attachment ) ) {
			return null;
		}
		$alt = (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true );
		if ( '' === $alt && isset( $context['images'][ $image_id ]['alt'] ) ) {
			$alt = (string) $context['images'][ $image_id ]['alt'];
		}
		return array(
			'url' => (string) wp_get_attachment_image_url( $attachment, 'full' ),
			'id'  => $attachment,
			'alt' => $alt,
		);
	}

	/**
	 * An empty Elementor media value (no sample image of the widget).
	 *
	 * @return array
	 */
	private static function empty_media() {
		return array(
			'url' => '',
			'id'  => '',
		);
	}

	/**
	 * Columns of a grid of cards: two for two or four, three otherwise (one for one).
	 *
	 * @param int $count Cards.
	 * @return string
	 */
	private static function columns( $count ) {
		if ( $count < 2 ) {
			return '1';
		}
		return 2 === $count || 4 === $count ? '2' : '3';
	}

	/**
	 * A repeater row ID from its place and content.
	 *
	 * @param string $kind  Kind of row.
	 * @param int    $index Place.
	 * @param mixed  $item  Plan item.
	 * @return string
	 */
	private static function row_id( $kind, $index, $item ) {
		return substr( md5( $kind . $index . wp_json_encode( $item ) ), 0, 7 );
	}

	/**
	 * Paragraphs of a plan text (blank lines between them).
	 *
	 * @param string $text Text.
	 * @return string Escaped HTML.
	 */
	private static function paragraphs( $text ) {
		$html = '';
		foreach ( preg_split( '/\n\s*\n/', trim( (string) $text ) ) as $paragraph ) {
			if ( '' !== trim( $paragraph ) ) {
				$html .= '<p>' . esc_html( trim( $paragraph ) ) . '</p>';
			}
		}
		return $html;
	}

	/**
	 * A text of an array by its key, '' when it holds none.
	 *
	 * @param mixed  $values Array.
	 * @param string $key    Key.
	 * @return string
	 */
	private static function text( $values, $key ) {
		return is_array( $values ) && isset( $values[ $key ] ) && is_scalar( $values[ $key ] ) ? trim( (string) $values[ $key ] ) : '';
	}
}
